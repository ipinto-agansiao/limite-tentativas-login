<?php
// Só em staging: wp eval-file - < teste.php    (com cache de objetos simulada: wp eval-file - cache < teste.php)
if ( 'staging' !== wp_get_environment_type() ) {
	exit( "so no staging\n" );
}
$cache = in_array( 'cache', $args ?? array(), true );
if ( $cache ) {
	wp_using_ext_object_cache( true ); // Cache em memória, só neste processo.
}
$ok = true;
$ver = function ( $nome, $cond ) use ( &$ok ) {
	$ok = $ok && $cond;
	echo $cond ? 'ok    ' : 'FALHA ', $nome, "\n";
};
$codigo = function ( $ip, $user, $pass ) {
	$_SERVER['REMOTE_ADDR'] = $ip;
	$r = wp_authenticate( $user, $pass );
	return is_wp_error( $r ) ? $r->get_error_code() : 'entrou';
};
$u = 'teste-limite-' . wp_generate_password( 6, false );
$p = wp_generate_password( 24 );
$id = wp_insert_user( array( 'user_login' => $u, 'user_pass' => $p, 'role' => 'subscriber' ) );
$ips = array( '203.0.113.1', '203.0.113.2', '2001:db8:1:1::1', '2001:db8:1:2::1' );
try {
	foreach ( range( 1, 4 ) as $i ) { $codigo( $ips[0], $u, 'errada' ); }
	$ver( '4 falhas: a palavra-passe certa entra', 'entrou' === $codigo( $ips[0], $u, $p ) );
	$ver( 'sem bloqueio, o aviso nao aparece', LTL_AVISO !== apply_filters( 'login_errors', 'x' ) );
	$c = $codigo( $ips[0], $u, 'errada' );
	$ver( 'a 5.a falha ainda da o erro normal', 'incorrect_password' === $c );
	$ver( 'depois de 5, a palavra-passe certa e recusada', 'ltl_bloqueado' === $codigo( $ips[0], $u, $p ) );
	$ver( 'bloqueado, o aviso aparece', LTL_AVISO === apply_filters( 'login_errors', 'x' ) );
	$codigo( $ips[0], $u, 'errada' );
	$ver( 'tentativas durante o bloqueio nao contam', 5 === (int) get_transient( ltl_chave( $ips[0] ) ) );
	if ( ! $cache ) {
		$t = (int) get_option( '_transient_timeout_' . ltl_chave( $ips[0] ) ) - time();
		$ver( "bloqueio de 15 minutos ($t s)", $t > 880 && $t <= 900 );
	}
	$ver( 'outro IP entra', 'entrou' === $codigo( $ips[1], $u, $p ) );
	$cache ? delete_transient( ltl_chave( $ips[0] ) ) : update_option( '_transient_timeout_' . ltl_chave( $ips[0] ), time() - 1 );
	$ver( 'passado o tempo, volta a entrar', 'entrou' === $codigo( $ips[0], $u, $p ) );
	foreach ( range( 1, 3 ) as $i ) { $codigo( $ips[1], 'nao-existe-' . $i, 'x' ); }
	do_action( 'wp_login', $u, get_user_by( 'id', $id ) );
	$ver( 'login certo limpa a contagem', false === get_transient( ltl_chave( $ips[1] ) ) );
	foreach ( range( 1, 5 ) as $i ) { $codigo( '2001:db8:1:1::' . $i, 'nao-existe', 'x' ); }
	$ver( 'IPv6: a mesma rede /64 fica bloqueada', 'ltl_bloqueado' === $codigo( $ips[2], $u, $p ) );
	$ver( 'IPv6: outra rede entra', 'entrou' === $codigo( $ips[3], $u, $p ) );
	$ver( 'campos vazios nao contam', 'empty_username' === $codigo( $ips[3], '', '' ) && false === get_transient( ltl_chave( $ips[3] ) ) );
	$ver( 'IP invalido: sem erro nem bloqueio', '' === ltl_chave( 'lixo' ) && 'entrou' === $codigo( '', $u, $p ) );
} finally {
	foreach ( $ips as $ip ) { delete_transient( ltl_chave( $ip ) ); }
	require_once ABSPATH . 'wp-admin/includes/user.php';
	wp_delete_user( $id );
}
echo $ok ? "TUDO OK\n" : "HA FALHAS\n";
