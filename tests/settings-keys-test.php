<?php
/**
 * API keys on the settings page.
 * Run: php tests/settings-keys-test.php
 *
 * - A saved Coinsnap or BTCPay API key is never printed into the page; the page only says that
 *   one is saved and shows its last four characters.
 * - Saving with an empty key field keeps the saved key; a new key replaces it.
 * - A BTCPay key is not kept when the server URL changes.
 * - Keys of another Coinsnap plugin on the site are still taken over when this plugin has none,
 *   but without being printed: the page names them by their last four characters.
 */
require __DIR__ . '/bootstrap.php';

use WPBitcoinPayPerComment\Admin\SettingsPage;

t_configure( array(
	'coinsnap_api_key' => 'cs-key-SECRETPART-9f3a',
	'btcpay_host'      => 'https://btcpay.example.test',
	'btcpay_store_id'  => 'BPSTORE',
	'btcpay_api_key'   => 'bp-key-SECRETPART-77c1',
) );
$GLOBALS['t_caps'] = array( 'manage_options' );
$page              = new SettingsPage();
$render            = function () use ( $page ) {
	ob_start();
	$page->render_page();
	foreach ( array( 'field_coinsnap_api_key', 'field_btcpay_api_key' ) as $field ) {
		$page->$field();
	}
	return (string) ob_get_clean();
};
$saved = function () {
	return $GLOBALS['t_opts'][ WBPPC_OPTION_KEY ];
};
$save = function ( array $form ) use ( $page ) {
	$GLOBALS['t_opts'][ WBPPC_OPTION_KEY ] = $page->sanitize_settings( $form );
};
$form = function ( array $over = array() ) use ( $saved ) {
	return array_merge(
		array(
			'payment_provider'  => 'coinsnap',
			'default_amount'    => '21',
			'coinsnap_store_id' => $saved()['coinsnap_store_id'],
			'coinsnap_api_key'  => '',
			'btcpay_host'       => $saved()['btcpay_host'],
			'btcpay_store_id'   => $saved()['btcpay_store_id'],
			'btcpay_api_key'    => '',
		),
		$over
	);
};

// --- the page
$html = $render();
t_ok( 'the page does not contain the saved Coinsnap key', false === strpos( $html, 'SECRETPART-9f3a' ) && false === strpos( $html, 'cs-key' ) );
t_ok( 'the page does not contain the saved BTCPay key', false === strpos( $html, 'SECRETPART-77c1' ) && false === strpos( $html, 'bp-key' ) );
t_ok( 'it says a key is saved, with the last four characters', false !== strpos( $html, 'A key ending in 9f3a is saved' ) && false !== strpos( $html, 'A key ending in 77c1 is saved' ) );
t_ok( 'both key fields are empty password fields', 2 === preg_match_all( '/<input type="password"\s+id="wbppc-(coinsnap|btcpay)-api-key"[^>]*value=""/', $html ) );
t_ok( 'the store ID is still shown', false !== strpos( $html, 'value="STORE"' ) );

// --- saving
$save( $form() );
t_ok( 'saving with empty key fields keeps both keys', 'cs-key-SECRETPART-9f3a' === $saved()['coinsnap_api_key'] && 'bp-key-SECRETPART-77c1' === $saved()['btcpay_api_key'] );
$save( $form( array( 'coinsnap_api_key' => 'new-cs-key-0001', 'btcpay_api_key' => 'new-bp-key-0002' ) ) );
t_ok( 'entered keys replace the saved ones', 'new-cs-key-0001' === $saved()['coinsnap_api_key'] && 'new-bp-key-0002' === $saved()['btcpay_api_key'] );
$save( $form( array( 'btcpay_host' => 'https://other-server.example.test' ) ) );
t_ok( 'BTCPay server URL changed, key field empty: the key is not kept for the new server', '' === $saved()['btcpay_api_key'] && 'https://other-server.example.test' === $saved()['btcpay_host'] );
t_ok( '... the Coinsnap key is untouched', 'new-cs-key-0001' === $saved()['coinsnap_api_key'] );
$save( $form( array( 'btcpay_host' => 'https://third.example.test', 'btcpay_api_key' => 'bp-key-for-third' ) ) );
t_ok( 'BTCPay server URL changed together with a key: both saved', 'bp-key-for-third' === $saved()['btcpay_api_key'] && 'https://third.example.test' === $saved()['btcpay_host'] );

// --- another Coinsnap plugin on the site
$GLOBALS['t_opts'][ WBPPC_OPTION_KEY ] = array( 'payment_provider' => 'coinsnap' );
$GLOBALS['t_opts']['coinsnap_bitcoin_donation_options'] = array(
	'coinsnap_store_id' => 'SIBLINGSTORE',
	'coinsnap_api_key'  => 'sibling-cs-key-aaaa',
	'btcpay_host'       => 'https://sibling-btcpay.example.test',
	'btcpay_api_key'    => 'sibling-bp-key-bbbb',
	'btcpay_store_id'   => 'SIBLINGBP',
);
$html = $render();
t_ok( 'keys of another Coinsnap plugin are not printed', false === strpos( $html, 'sibling-cs-key' ) && false === strpos( $html, 'sibling-bp-key' ) );
t_ok( 'the page says they will be used, by their last four characters', false !== strpos( $html, 'another Coinsnap plugin on this site (ending in aaaa)' ) && false !== strpos( $html, 'another Coinsnap plugin on this site (ending in bbbb)' ) );
t_ok( 'its store ID is still pre-filled', false !== strpos( $html, 'value="SIBLINGSTORE"' ) );
$sibling_form = array( 'payment_provider' => 'coinsnap', 'default_amount' => '21', 'coinsnap_store_id' => 'SIBLINGSTORE', 'coinsnap_api_key' => '', 'btcpay_host' => 'https://sibling-btcpay.example.test', 'btcpay_store_id' => 'SIBLINGBP', 'btcpay_api_key' => '' );
$save( array_merge( $sibling_form, array( 'btcpay_host' => 'https://elsewhere.example.test' ) ) );
t_ok( 'saving with another BTCPay server URL does not take its BTCPay key there', '' === $saved()['btcpay_api_key'] );
$GLOBALS['t_opts'][ WBPPC_OPTION_KEY ] = array( 'payment_provider' => 'coinsnap' );
$save( $sibling_form );
t_ok( 'saving with empty key fields takes its keys over, as before', 'sibling-cs-key-aaaa' === $saved()['coinsnap_api_key'] && 'sibling-bp-key-bbbb' === $saved()['btcpay_api_key'] );
$save( array_merge( $sibling_form, array( 'coinsnap_api_key' => 'own-cs-key-cccc' ) ) );
t_ok( 'an entered key wins over the inherited one', 'own-cs-key-cccc' === $saved()['coinsnap_api_key'] );

t_done();
