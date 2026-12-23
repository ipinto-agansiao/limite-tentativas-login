# Limite de Tentativas de Login

Plugin de WordPress: ao fim de 5 logins falhados em 15 minutos, bloqueia o login desse IP durante 15 minutos. Não tem definições nem cria tabelas.

- Durante o bloqueio, nem a palavra-passe certa entra. Tentar outra vez não prolonga o bloqueio.
- Um login certo limpa a contagem. Quem já tem sessão iniciada não é afetado.
- O IP é guardado só em hash e expira sozinho. Em IPv6 conta-se a rede /64.

## Instalar

Descarregar `limite-tentativas-login.zip` da [última release](https://github.com/ipinto-agansiao/limite-tentativas-login/releases/latest) e, no site, ir a **Plugins > Adicionar > Carregar plugin**.

**Sites atrás de um proxy (ex.: Cloudflare com a nuvem laranja):** confirmar antes que o servidor repõe o IP do visitante no `REMOTE_ADDR`. Senão, várias pessoas partilham o mesmo IP e uma pode bloquear as outras.

## Desbloquear

- Esperar 15 minutos ou entrar por outra ligação.
- WP-CLI: `wp transient delete "$(wp eval 'echo ltl_chave( "IP" );')"`.
- Sem acesso ao WordPress: mudar o nome da pasta do plugin em `wp-content/plugins/`.

## Limites

Não trava ataques lentos ou vindos de muitos IPs (para isso, 2FA) e não cobre as application passwords da REST API.

## Publicar uma versão

1. Subir o número em `Version:`, no `limite-tentativas-login.php`.
2. Correr os testes num staging (`WP_ENVIRONMENT_TYPE=staging`): `wp eval-file - < testes/teste.php` e `wp eval-file - cache < testes/teste.php`.
3. Commit e push. No GitHub, publicar uma release com a tag igual à versão (ex.: `v1.2.0`). A Action confirma a versão, gera o zip e junta-o à release.
4. Nos sites, a atualização aparece em **Plugins**. Com as atualizações automáticas ligadas nesse plugin, atualizam-se sozinhos.
