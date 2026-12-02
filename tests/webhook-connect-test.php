<?php
/**
 * Webhook registration on a new store, and refusals shown to the administrator.
 * Run: php tests/webhook-connect-test.php
 *
 * Coinsnap answers the webhook list of a store without webhooks with 400 "No webhooks found." and
 * refuses webhook URLs that are not HTTPS, not reachable, or over the store's webhook limit.
 * - A configured store gets its webhook when an administrator opens wp-admin; the secret is stored
 *   and a webhook signed with it is accepted.
 * - "Re-register Webhook" needs an administrator and a nonce, deletes the old webhook first and
 *   stores the new secret.
 * - A refusal is shown in wp-admin with the server's reason (plain text, at most 200 characters)
 *   and logged without key or store ID; it disappears once the webhook is registered.
 * - A wrong key or an unreachable server creates nothing and keeps a stored secret.
 */
require __DIR__ . '/bootstrap.php';

use WPBitcoinPayPerComment\Admin\WebhookConnection;

t_configure();
do_action( 'rest_api_init' );
unset( $GLOBALS['t_opts']['wbppc_webhook'] ); // a fresh installation: nothing registered yet
$GLOBALS['t_store']   = t_resp( 200, array( 'id' => 'STORE', 'name' => 'Store' ) );
$GLOBALS['t_list']    = array(); // webhooks on the store
$GLOBALS['t_create']  = null;    // null = accept; otherwise the answer
$GLOBALS['t_next_id'] = 1;
t_route( 'GET https://coinsnap.test/api/v1/stores/STORE', function () {
	return $GLOBALS['t_store'];
} );
t_route( 'GET https://coinsnap.test/api/v1/stores/STORE/webhooks', function () {
	return $GLOBALS['t_list'] ? t_resp( 200, array_values( $GLOBALS['t_list'] ) ) : t_resp( 400, array( 'message' => 'No webhooks found.' ) );
} );
t_route( 'POST https://coinsnap.test/api/v1/stores/STORE/webhooks', function ( $url, $args ) {
	if ( null !== $GLOBALS['t_create'] ) {
		return $GLOBALS['t_create'];
	}
	$body = json_decode( $args['body'], true );
	$id   = 'WH' . $GLOBALS['t_next_id']++;
	$GLOBALS['t_list'][ $id ] = array( 'id' => $id, 'url' => $body['url'] );
	return t_resp( 200, array( 'id' => $id, 'secret' => 'secret-of-' . $id, 'url' => $body['url'] ) );
} );
t_route( 'DELETE https://coinsnap.test/api/v1/stores/STORE/webhooks/', function ( $url ) {
	unset( $GLOBALS['t_list'][ basename( $url ) ] );
	return t_resp( 200, array() );
} );

$admin_page = function () {
	$GLOBALS['t_trans']    = array(); // the hourly check is due
	$GLOBALS['t_http_log'] = array();
	ob_start();
	do_action( 'admin_notices' );
	return (string) ob_get_clean();
};
$ajax = function ( $nonce ) {
	$_POST['apiNonce']     = $nonce;
	$GLOBALS['t_http_log'] = array();
	$GLOBALS['t_exit']     = null;
	try {
		do_action( 'wp_ajax_wbppc_reregister_webhook' );
	} catch ( T_Exit $e ) {
		return array( 'status' => $e->status, 'json' => $e->payload );
	} finally {
		$GLOBALS['t_exit'] = null;
	}
	return null;
};
$log_text = function () {
	$text = '';
	foreach ( glob( WBPPC_TEST_UPLOADS . '/*/*' ) ?: array() as $file ) {
		$text .= is_file( $file ) ? file_get_contents( $file ) : '';
	}
	return $text;
};
$secret = function () {
	return $GLOBALS['t_opts']['wbppc_webhook']['coinsnap']['secret'] ?? '';
};

// --- who may trigger it
$GLOBALS['t_caps'] = array( 'edit_posts' );
$admin_page();
t_ok( 'an editor opening wp-admin registers nothing', 0 === count( $GLOBALS['t_http_log'] ) && '' === $secret() );

// --- a new store
$GLOBALS['t_caps'] = array( 'manage_options' );
$html = $admin_page();
t_ok( 'new store: an administrator opening wp-admin registers the webhook', 1 === count( t_requests( 'POST https://coinsnap.test/api/v1/stores/STORE/webhooks' ) ) && 'secret-of-WH1' === $secret() );
t_ok( '... for this site\'s webhook route', 'https://site.test/wp-json/wbppc/v1/webhook/coinsnap' === t_requests( 'POST ' )[0]['body']['url'] );
t_ok( '... without an error notice, and the settings page says connected', '' === $html && WebhookConnection::is_connected() );
t_ok( '... and a webhook signed with the new secret is accepted', 200 === t_deliver( t_webhook( 'ANY', 'Settled', 'secret-of-WH1' ) ) && 401 === t_deliver( t_webhook( 'ANY', 'Settled', 'whsecret' ) ) );
$admin_page();
t_ok( 'the next check finds it and creates no second webhook', 0 === count( t_requests( 'POST ' ) ) && 1 === count( $GLOBALS['t_list'] ) );

// --- the webhook was deleted at Coinsnap: the list answers 400 "No webhooks found."
$GLOBALS['t_list'] = array();
$html              = $admin_page();
t_ok( 'store without webhooks (400 "No webhooks found."): registered again, new secret stored', 'secret-of-WH2' === $secret() && '' === $html );

// --- Re-register Webhook
$GLOBALS['t_caps'] = array( 'edit_posts' );
$r                 = $ajax( 'nonce-coinsnap-ajax-nonce' );
t_ok( 're-register as an editor: refused, nothing sent', 403 === $r['status'] && false === $r['json']['success'] && 0 === count( $GLOBALS['t_http_log'] ) && 'secret-of-WH2' === $secret() );
$GLOBALS['t_caps'] = array( 'manage_options' );
$r                 = $ajax( 'wrong' );
t_ok( 're-register without a valid nonce: refused, nothing sent', 403 === $r['status'] && 0 === count( $GLOBALS['t_http_log'] ) && 'secret-of-WH2' === $secret() );
$r     = $ajax( 'nonce-coinsnap-ajax-nonce' );
$lines = array_column( $GLOBALS['t_http_log'], 'line' );
$del   = array_search( 'DELETE https://coinsnap.test/api/v1/stores/STORE/webhooks/WH2', $lines, true );
$post  = array_search( 'POST https://coinsnap.test/api/v1/stores/STORE/webhooks', $lines, true );
t_ok( 're-register as an administrator: the old webhook is deleted before the new one is created', false !== $del && false !== $post && $del < $post && array( 'WH3' ) === array_keys( $GLOBALS['t_list'] ) );
t_ok( '... the new secret is stored and the reply does not contain it', true === $r['json']['success'] && 'secret-of-WH3' === $secret() && false === strpos( json_encode( $r['json'] ), 'secret-of' ) );

// --- refusals
$GLOBALS['t_list']   = array();
$GLOBALS['t_create'] = t_resp( 400, array( 'message' => 'Webhook URL must be a valid HTTPS URL.', 'field' => 'url' ) );
$r                   = $ajax( 'nonce-coinsnap-ajax-nonce' );
t_ok( 'refused webhook: the button reply gives the reason', false === $r['json']['success'] && false !== strpos( $r['json']['data'], 'HTTP 400: Webhook URL must be a valid HTTPS URL.' ) );
t_ok( '... no secret is stored and the settings page says not connected', '' === $secret() && ! WebhookConnection::is_connected() );
$html = $admin_page();
t_ok( '... wp-admin shows a notice with the reason', false !== strpos( $html, 'notice-error' ) && false !== strpos( $html, 'HTTP 400: Webhook URL must be a valid HTTPS URL.' ) );
t_ok( '... it is logged, without API key or store ID', false !== strpos( $log_text(), 'webhook registration refused: HTTP 400: Webhook URL must be a valid HTTPS URL.' ) && false === strpos( $log_text(), 'APIKEY' ) && false === strpos( $log_text(), 'STORE' ) );

$GLOBALS['t_create'] = t_resp( 403, array( 'message' => '<script>alert(1)</script>This store has reached its webhook limit. ' . str_repeat( 'x', 400 ) ) );
$html                = $admin_page();
t_ok( 'a reason with markup is shown as plain text', false === strpos( $html, '<script' ) && false !== strpos( $html, 'HTTP 403: alert(1)This store has reached its webhook limit.' ) );
t_ok( '... and cut to 200 characters', strlen( (string) get_option( WebhookConnection::ERROR_OPTION ) ) === strlen( 'HTTP 403: ' ) + 200 );

$GLOBALS['t_create'] = 'down';
$admin_page();
t_ok( 'server unreachable on create: a fixed text, no status', 'the payment server could not be reached' === get_option( WebhookConnection::ERROR_OPTION ) );

$GLOBALS['t_create'] = null;
$html                = $admin_page();
t_ok( 'once the webhook is accepted the notice is gone', '' === $html && false === get_option( WebhookConnection::ERROR_OPTION ) && '' !== $secret() );

// --- errors that must create nothing
$kept = $secret();
foreach ( array( 'wrong API key (401)' => t_resp( 401, array( 'message' => 'Unauthorized' ) ), 'server error (500)' => t_resp( 500, 'oops' ), 'network error' => 'down' ) as $name => $answer ) {
	$GLOBALS['t_store'] = $answer;
	$admin_page();
	t_ok( "$name on the store check: nothing is created and the stored secret stays", 0 === count( t_requests( 'POST ' ) ) && 0 === count( t_requests( 'DELETE ' ) ) && $kept === $secret() );
}
$GLOBALS['t_store'] = t_resp( 200, array( 'id' => 'STORE' ) );
t_route( 'GET https://coinsnap.test/api/v1/stores/STORE/webhooks', t_resp( 503, 'busy' ) );
$admin_page();
t_ok( 'webhook list unavailable (503): the stored webhook and secret are kept', 0 === count( t_requests( 'POST ' ) ) && $kept === $secret() );

// --- not configured
$GLOBALS['t_opts'][ WBPPC_OPTION_KEY ]['coinsnap_api_key'] = '';
$admin_page();
t_ok( 'without credentials no request is made', 0 === count( $GLOBALS['t_http_log'] ) );

t_done();
