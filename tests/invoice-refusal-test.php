<?php
/**
 * When the payment server does not create an invoice.
 * Run: php tests/invoice-refusal-test.php
 *
 * - The visitor gets the same general message as before, never the server's reason and never the
 *   text of an internal error; the held comment is removed so they can try again.
 * - The administrator sees the server's status and message in wp-admin (plain text, at most 200
 *   characters) and it is logged without API key or store ID; the notice goes when an invoice
 *   is created again.
 */
require __DIR__ . '/bootstrap.php';

use WPBitcoinPayPerComment\Admin\InvoiceNotice;

t_configure();
global $wpdb;
$GLOBALS['t_answer'] = null;
t_route( 'POST https://coinsnap.test/api/v1/stores/STORE/invoices', function () {
	if ( $GLOBALS['t_answer'] instanceof Throwable ) {
		throw $GLOBALS['t_answer'];
	}
	return $GLOBALS['t_answer'];
} );
$notice = function ( $caps = array( 'manage_options' ) ) {
	$GLOBALS['t_caps']  = $caps;
	$GLOBALS['t_trans'] = array( 'wbppc_wh_' . md5( 'coinsnap|STORE|APIKEY-1234567890' ) => 'checked' ); // the webhook check is not due
	ob_start();
	do_action( 'admin_notices' );
	return (string) ob_get_clean();
};
$log_text = function () {
	$text = '';
	foreach ( glob( WBPPC_TEST_UPLOADS . '/*/*' ) ?: array() as $file ) {
		$text .= is_file( $file ) ? file_get_contents( $file ) : '';
	}
	return $text;
};
$generic = 'The payment provider returned an incomplete invoice response.';

// --- refused with a reason
$GLOBALS['t_answer'] = t_resp( 400, array( 'message' => 'Amount is below the on-chain dust threshold', 'field' => 'amount' ) );
$r                   = t_submit_comment( 301 );
t_ok( 'refused invoice: the visitor gets an error with the general message', 500 === $r['status'] && false === $r['json']['success'] && $generic === $r['json']['data']['message'] );
t_ok( '... not the payment server\'s reason', false === strpos( json_encode( $r['json'] ), 'dust' ) );
t_ok( '... the held comment is removed and no payment is stored', null === get_comment( 301 ) && 0 === count( $wpdb->get_results( 'SELECT id FROM wp_comment_payments' ) ) );
$html = $notice();
t_ok( '... the administrator sees status and reason', false !== strpos( $html, 'notice-error' ) && false !== strpos( $html, 'HTTP 400: Amount is below the on-chain dust threshold' ) );
t_ok( '... other users do not', '' === $notice( array( 'edit_posts' ) ) );
t_ok( '... it is logged, without API key or store ID', false !== strpos( $log_text(), 'invoice not created: HTTP 400: Amount is below the on-chain dust threshold' ) && false === strpos( $log_text(), 'APIKEY' ) && false === strpos( $log_text(), 'STORE' ) );

$GLOBALS['t_answer'] = t_resp( 422, array( 'message' => '<b onmouseover=alert(1)>Currency</b> not supported ' . str_repeat( 'y', 400 ) ) );
t_submit_comment( 302 );
$html = $notice();
t_ok( 'a reason with markup is shown as plain text, cut to 200 characters', false === strpos( $html, '<b' ) && false !== strpos( $html, 'HTTP 422: Currency not supported' ) && strlen( get_option( InvoiceNotice::OPTION )['text'] ) === strlen( 'HTTP 422: ' ) + 200 );

// --- no answer the plugin can show (wrong key, server error, network)
foreach ( array( 'wrong API key (401)' => t_resp( 401, array( 'message' => 'Unauthorized' ) ), 'network error' => 'down' ) as $name => $answer ) {
	$GLOBALS['t_answer'] = $answer;
	$r                   = t_submit_comment( 303 );
	t_ok( "$name: the visitor gets the general message", $generic === $r['json']['data']['message'] );
	t_ok( "$name: the administrator is pointed to the connection status", false !== strpos( $notice(), 'check the connection status' ) );
}

// --- an internal error
$GLOBALS['t_answer'] = new Error( 'Call to undefined method in /var/www/html/wp-content/plugins/x.php with key APIKEY-1234567890' );
$r                   = t_submit_comment( 304 );
t_ok( 'internal error: the visitor gets a general message', 500 === $r['status'] && 'An unexpected error occurred. Please try again.' === $r['json']['data']['message'] );
t_ok( '... without the error text, a path or the key', false === strpos( json_encode( $r['json'] ), '/var/www' ) && false === strpos( json_encode( $r['json'] ), 'APIKEY' ) );
t_ok( '... and the held comment is removed', null === get_comment( 304 ) );

// --- working again
$GLOBALS['t_answer'] = t_resp( 200, array( 'id' => 'INV9', 'checkoutLink' => 'https://coinsnap.test/i/INV9' ) );
$r                   = t_submit_comment( 305 );
t_ok( 'next invoice is created: the visitor gets it', true === $r['json']['success'] && 'INV9' === $r['json']['data']['invoice_id'] );
t_ok( '... and the notice is gone', '' === $notice() );

t_done();
