<?php
/**
 * Plugin Name: Limite de Tentativas de Login
 * Description: Ao fim de 5 logins falhados em 15 minutos, bloqueia o login desse IP durante 15 minutos. Sem definições.
 * Version: 1.1.1
 * Requires at least: 6.0
 * Requires PHP: 8.0
 * Update URI: https://github.com/ipinto-agansiao/limite-tentativas-login
 *
 * Desbloquear já (WP-CLI): wp transient delete "$(wp eval 'echo ltl_chave( "IP" );')"
 *
 * @package limite-tentativas-login
 */

defined( 'ABSPATH' ) || exit;

const LTL_MAX   = 5;
const LTL_TEMPO = 15 * MINUTE_IN_SECONDS;
const LTL_AVISO = 'Demasiadas tentativas falhadas. Tente de novo dentro de 15 minutos.';

// Atualizações a partir das releases do GitHub, como no ig-feed-sync.
require_once __DIR__ . '/lib/plugin-update-checker/plugin-update-checker.php';
\YahnisElsts\PluginUpdateChecker\v6\PucFactory::buildUpdateChecker( 'https://github.com/ipinto-agansiao/limite-tentativas-login/', __FILE__, 'limite-tentativas-login' )
	->getVcsApi()->enableReleaseAssets();

/**
 * Nome do transient de um IP, ou '' se não houver IP válido (ex.: WP-CLI). O IP fica só em hash.
 *
 * shortcut: usa o REMOTE_ADDR; num site atrás de um proxy (ex.: Cloudflare), confirmar antes que o servidor repõe o IP do visitante.
 */
function ltl_chave( string $ip ): string {
	$bin = filter_var( $ip, FILTER_VALIDATE_IP ) ? inet_pton( $ip ) : '';
	if ( ! $bin ) {
		return '';
	}
	// Em IPv6 cada ligação tem uma rede /64 inteira: conta-se a rede e não o endereço.
	return 'ltl_' . substr( wp_hash( 16 === strlen( $bin ) ? substr( $bin, 0, 8 ) : $bin ), 0, 32 );
}

/**
 * Chave do pedido atual.
 */
function ltl_chave_atual(): string {
	return ltl_chave( (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validado em ltl_chave().
}

/**
 * O IP deste pedido está bloqueado?
 */
function ltl_bloqueado(): bool {
	$chave = ltl_chave_atual();
	return '' !== $chave && (int) get_transient( $chave ) >= LTL_MAX;
}

/**
 * Recusa o login de um IP bloqueado, mesmo com a palavra-passe certa.
 *
 * Prioridade 100: o WordPress ignora um WP_Error devolvido antes da verificação da palavra-passe (20).
 */
function ltl_recusar( $user, $username ) {
	if ( '' === (string) $username || ! ltl_bloqueado() ) {
		return $user;
	}
	return new WP_Error( 'ltl_bloqueado', LTL_AVISO );
}
add_filter( 'authenticate', 'ltl_recusar', 100, 2 );

/**
 * Mostra o aviso mesmo nos sites que trocam os erros de login por uma mensagem genérica.
 */
function ltl_mostrar_aviso( $erros ) {
	return ltl_bloqueado() ? LTL_AVISO : $erros;
}
add_filter( 'login_errors', 'ltl_mostrar_aviso', PHP_INT_MAX );

/**
 * Conta uma falha. As tentativas feitas durante o bloqueio não contam, por isso não o prolongam.
 */
function ltl_contar( $username, $error = null ): void {
	global $wpdb;

	$chave = ltl_chave_atual();
	if ( '' === $chave || ( is_wp_error( $error ) && 'ltl_bloqueado' === $error->get_error_code() ) ) {
		return;
	}
	if ( false === get_transient( $chave ) ) {
		set_transient( $chave, 1, LTL_TEMPO );
		return;
	}
	if ( wp_using_ext_object_cache() ) {
		$falhas = (int) wp_cache_incr( $chave, 1, 'transient' );
	} else {
		// Soma na própria base de dados: pedidos simultâneos não se anulam.
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = option_value + 1 WHERE option_name = %s", '_transient_' . $chave ) );
		wp_cache_delete( '_transient_' . $chave, 'options' );
		$falhas = (int) get_transient( $chave );
	}
	if ( LTL_MAX === $falhas ) {
		set_transient( $chave, $falhas, LTL_TEMPO ); // Os 15 minutos contam a partir da última falha.
	}
}
add_action( 'wp_login_failed', 'ltl_contar', 10, 2 );

/**
 * Um login certo limpa as falhas anteriores.
 */
function ltl_limpar(): void {
	$chave = ltl_chave_atual();
	if ( '' !== $chave ) {
		delete_transient( $chave );
	}
}
add_action( 'wp_login', 'ltl_limpar' );
