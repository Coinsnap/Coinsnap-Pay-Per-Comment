<?php
/**
 * No comment payment on a running core older than 1.1.0.
 * Run: php tests/core-guard-test.php
 *
 * Several Coinsnap plugins may each bundle the shared core; the newest copy runs, unless another
 * plugin used an older one first. coinsnap_core_usable() is false when the running copy is older
 * than 1.1.0, whose paid check cannot be trusted. Then this plugin starts no payment.
 *
 * coinsnap_core_active() and coinsnap_core_usable() are stubbed here (defined before the plugin
 * includes the core's bootstrap, which then leaves them alone), so the test can make the running
 * core unusable; inside WordPress the choice is fixed before a test could change it. The classes
 * come from the bundled copy, through a loader that notes every CoinsnapCore\ class asked for.
 *
 * - Including the main file uses no CoinsnapCore\ class and calls no coinsnap_core_*() function
 *   (the copy is chosen on plugins_loaded or later, after every plugin registered its copy).
 * - The bundled copy registers itself from vendor/coinsnap/coinsnap-core.
 * - With an unusable core a paid comment gets no invoice request; the visitor gets the same reply
 *   as when the payment provider is not configured, and the held comment is removed.
 * - With an unusable core a correctly signed webhook is refused (401) and the status poll stays
 *   pending; neither asks the payment server or publishes the comment.
 * - The settings page loads the core's CSS, JS and icons from the running copy's URL with its
 *   version, also when that copy is bundled by another plugin.
 */
$GLOBALS['t_usable']       = false;
$GLOBALS['t_core_fn']      = 0;       // calls of coinsnap_core_active() / coinsnap_core_usable()
$GLOBALS['t_core_classes'] = array(); // CoinsnapCore\ classes asked for
$GLOBALS['t_core_url']     = 'https://site.test/wp-content/plugins/coinsnap-bitcoin-pay-per-comment/vendor/coinsnap/coinsnap-core/';
$GLOBALS['t_core_version'] = '1.3.0';
$GLOBALS['t_assets']       = array(); // handle => array( url, version ), registered styles and scripts

// The core's functions, controlled by the test.
function coinsnap_core_active(): array {
	$GLOBALS['t_core_fn']++;
	return $GLOBALS['t_usable']
		? array( 'version' => $GLOBALS['t_core_version'], 'dir' => '/running/', 'url' => $GLOBALS['t_core_url'], 'legacy' => false )
		: array( 'version' => '1.0.0', 'dir' => '/old/', 'url' => 'https://site.test/wp-content/plugins/aaa-old-core/', 'legacy' => true );
}
function coinsnap_core_usable(): bool {
	$GLOBALS['t_core_fn']++;
	return (bool) $GLOBALS['t_usable'];
}

// The core's bootstrap defines its shared constants together with the functions above, so here too.
define( 'COINSNAP_SERVER_URL', 'https://app.coinsnap.io' );
define( 'COINSNAP_API_PATH', '/api/v1/' );
define( 'COINSNAP_SERVER_PATH', 'stores' );
define( 'COINSNAP_CURRENCIES', array( 'EUR', 'USD', 'SATS', 'BTC', 'CAD', 'JPY', 'GBP', 'CHF', 'RUB' ) );

// Asset registration, as far as the settings page uses it.
function wp_register_style( $handle, $src, $deps = array(), $ver = false ) {
	$GLOBALS['t_assets'][ 'style:' . $handle ] = array( $src, $ver );
}
function wp_register_script( $handle, $src, $deps = array(), $ver = false, $footer = false ) {
	$GLOBALS['t_assets'][ 'script:' . $handle ] = array( $src, $ver );
}
function wp_localize_script( ...$a ) {
}
function wp_enqueue_style( $handle, $src = '', $deps = array(), $ver = false ) {
	if ( '' !== $src ) {
		wp_register_style( $handle, $src, $deps, $ver );
	}
}
function wp_enqueue_script( ...$a ) {
}

// Stands in for the running copy's class loader: the bundled classes, each request noted.
spl_autoload_register( function ( $class ) {
	if ( 0 !== strncmp( $class, 'CoinsnapCore\\', 13 ) ) {
		return;
	}
	$GLOBALS['t_core_classes'][] = $class;
	static $map = null;
	$src = dirname( __DIR__ ) . '/vendor/coinsnap/coinsnap-core/src/';
	if ( null === $map ) {
		$map = require $src . 'class-map.php';
	}
	$relative = substr( $class, 13 );
	$file     = $src . ( $map[ $relative ] ?? str_replace( '\\', '/', $relative ) ) . '.php';
	if ( is_file( $file ) ) {
		require_once $file;
	}
} );

require __DIR__ . '/bootstrap.php';

use WPBitcoinPayPerComment\Payment\PaymentRepository;

// --- include time
t_ok( 'including the plugin calls no coinsnap_core_*() function', 0 === $GLOBALS['t_core_fn'] );
t_ok( 'including the plugin uses no CoinsnapCore\\ class', array() === $GLOBALS['t_core_classes'] );
$registered = $GLOBALS['coinsnap_core_copies']['1.3.0'] ?? '';
t_ok( 'the bundled core 1.3.0 registered itself from vendor/coinsnap/coinsnap-core', '' !== $registered && realpath( $registered ) === realpath( dirname( __DIR__ ) . '/vendor/coinsnap/coinsnap-core' ) );
t_ok( 'the plugin defines wbppc_core_ok()', function_exists( 'wbppc_core_ok' ) );

$plugin = t_configure();
do_action( 'rest_api_init' );
global $wpdb;
$generic  = 'The payment provider returned an incomplete invoice response.';
$invoices = 'POST https://coinsnap.test/api/v1/stores/STORE/invoices';
t_route( $invoices, t_resp( 200, array( 'id' => 'INV1', 'checkoutLink' => 'https://coinsnap.test/i/INV1' ) ) );

// --- a usable core: the guard lets the payment through
$GLOBALS['t_usable'] = true;
t_ok( 'usable core: wbppc_core_ok() is true', true === wbppc_core_ok() );
$r = t_submit_comment( 100 );
t_ok( '... and a paid comment gets its invoice', true === ( $r['json']['success'] ?? null ) && 1 === count( t_requests( $invoices ) ) );

// --- the reply when the provider is not configured, for comparison
t_configure( array( 'coinsnap_store_id' => '', 'coinsnap_api_key' => '' ) );
$not_configured = t_submit_comment( 101 );
t_ok( 'provider not configured: the visitor gets the general message, the comment is removed', 500 === $not_configured['status'] && $generic === ( $not_configured['json']['data']['message'] ?? null ) && null === get_comment( 101 ) );

// --- an unusable core
t_configure();
$GLOBALS['t_usable'] = false;
t_ok( 'unusable core: wbppc_core_ok() is false', false === wbppc_core_ok() );
$before = count( t_requests( $invoices ) );
$r      = t_submit_comment( 102 );
t_ok( '... a paid comment sends no invoice request', count( t_requests( $invoices ) ) === $before );
t_ok( '... the visitor gets the same reply as when the provider is not configured', $r['status'] === $not_configured['status'] && $r['json'] === $not_configured['json'] );
t_ok( '... the held comment is removed and no payment is stored for it', null === get_comment( 102 ) && 0 === count( $wpdb->get_results( 'SELECT id FROM wp_comment_payments WHERE comment_id = 102' ) ) );

// A payment that was open before, with the amount record a usable core would settle it by:
// neither the webhook nor the poll may settle it now.
t_comment( 103 );
PaymentRepository::insert( array( 'comment_id' => 103, 'invoice_id' => 'INV3', 'amount' => 21, 'status' => 'pending', 'provider' => 'coinsnap' ) );
\CoinsnapCore\Webhook\InvoiceCheck::record( $plugin->get_plugin_instance(), 'INV3', '21.00000000', 'SATS' );
t_invoice( 'INV3', 'Settled' );
$asked = count( t_requests( 'GET ' ) );
t_ok( '... a correctly signed Settled webhook is refused: 401', 401 === t_deliver( t_webhook( 'INV3' ) ) );
$route = $GLOBALS['t_routes']['wbppc/v1/payment-status/(?P<invoice_id>[\w\-]+)'];
$poll  = call_user_func( $route['callback'], new WP_REST_Request( '', array(), array( 'invoice_id' => 'INV3' ) ) );
t_ok( '... the status poll answers pending, not paid', 'pending' === $poll->data['status'] && false === $poll->data['paid'] );
t_ok( '... neither asked the payment server nor published the comment', count( t_requests( 'GET ' ) ) === $asked && '0' === get_comment( 103 )->comment_approved && 'pending' === $wpdb->t_status( 'INV3' ) );

// --- the settings page uses the running copy, here one bundled by another plugin
$GLOBALS['t_usable']       = true;
$GLOBALS['t_core_url']     = 'https://site.test/wp-content/plugins/other-coinsnap-plugin/vendor/coinsnap/coinsnap-core/';
$GLOBALS['t_core_version'] = '1.3.0';
$GLOBALS['t_caps']         = array( 'manage_options' );
$page                      = new \WPBitcoinPayPerComment\Admin\SettingsPage();
$page->enqueue_assets( 'toplevel_page_wbppc-settings' );
t_ok( 'settings page: the core CSS comes from the running copy, with its version', array( $GLOBALS['t_core_url'] . 'assets/css/admin.css', '1.3.0' ) === ( $GLOBALS['t_assets']['style:coinsnap-core-admin'] ?? null ) );
t_ok( '... and so does the core JS', array( $GLOBALS['t_core_url'] . 'assets/js/admin.js', '1.3.0' ) === ( $GLOBALS['t_assets']['script:coinsnap-core-admin'] ?? null ) );
ob_start();
$page->render_page();
$html = (string) ob_get_clean();
preg_match_all( '/<img src="([^"]+)"/', $html, $m );
t_ok( '... and the provider icons (' . count( $m[1] ) . ')', 3 === count( $m[1] ) && array() === array_filter( $m[1], function ( $src ) {
	return 0 !== strpos( $src, $GLOBALS['t_core_url'] . 'assets/img/' );
} ) );

t_done();
