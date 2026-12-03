<?php
/**
 * The plugin on coinsnap-core 1.1.0 or later (bundled: 1.2.0): amounts, webhooks and the status poll.
 * Run: php tests/library-update-test.php
 *
 * - The checks below run on the bundled core 1.2.0, from vendor/coinsnap/coinsnap-core.
 * - A comment costs the configured number of sats (the library takes SATS as whole sats).
 * - A comment is published only when the payment server itself says the invoice is settled for
 *   the amount it was created for; the webhook body is never believed.
 * - Unsigned, wrongly signed and old webhooks are answered with 401 and change nothing.
 * - A webhook for an invoice this plugin did not create changes nothing and asks nothing.
 * - When the payment server cannot be asked the webhook is answered with 503, so it is sent again.
 * - An invoice opened by 1.0.0 that is still unpaid at the update can still be paid afterwards.
 */
require __DIR__ . '/bootstrap.php';

use WPBitcoinPayPerComment\Payment\PaymentRepository;

$plugin = t_configure();
do_action( 'rest_api_init' );
global $wpdb;

$core = coinsnap_core_active();
t_ok( 'the core that runs is the bundled 1.2.0', '1.2.0' === $core['version'] && false === $core['legacy'] && realpath( $core['dir'] ) === realpath( dirname( __DIR__ ) . '/vendor/coinsnap/coinsnap-core' ) );

// --- invoice creation
t_route( 'POST https://coinsnap.test/api/v1/stores/STORE/invoices', t_resp( 200, array( 'id' => 'INV1', 'checkoutLink' => 'https://coinsnap.test/i/INV1' ) ) );
$reply = t_submit_comment( 101 );
$sent  = t_requests( 'POST https://coinsnap.test/api/v1/stores/STORE/invoices' );
t_ok( 'the visitor gets the invoice', true === ( $reply['json']['success'] ?? null ) && 'INV1' === ( $reply['json']['data']['invoice_id'] ?? null ) );
t_ok( 'the invoice is for 21 SATS, not 2100', 1 === count( $sent ) && 21 === $sent[0]['body']['amount'] && 'SATS' === $sent[0]['body']['currency'] );
t_ok( 'the invoice names the comment as its order', 'comment-101' === ( $sent[0]['body']['orderId'] ?? null ) && 101 === ( $sent[0]['body']['metadata']['comment_id'] ?? null ) );
$row = PaymentRepository::get_by_invoice_id( 'INV1' );
t_ok( 'the payment is stored as pending with 21 sats', $row && 'pending' === $row['status'] && 21 === (int) $row['amount'] && 101 === (int) $row['comment_id'] );

// --- webhooks that must change nothing
t_invoice( 'INV1', 'Settled' );
$before = count( t_requests( 'GET ' ) );
t_ok( 'unsigned webhook: 401', 401 === t_deliver( t_webhook( 'INV1', 'Settled', 'whsecret', null, false ) ) );
t_ok( 'webhook signed with another secret: 401', 401 === t_deliver( t_webhook( 'INV1', 'Settled', 'guessed' ) ) );
t_ok( 'webhook signed ten minutes ago: 401', 401 === t_deliver( t_webhook( 'INV1', 'Settled', 'whsecret', time() - 600 ) ) );
$GLOBALS['t_opts']['wbppc_webhook'] = array();
t_ok( 'no webhook secret stored: 401 even for an HMAC with an empty key', 401 === t_deliver( t_webhook( 'INV1', 'Settled', '' ) ) );
$GLOBALS['t_opts']['wbppc_webhook'] = array( 'coinsnap' => array( 'id' => 'WH1', 'secret' => 'whsecret' ) );
t_ok( 'a Coinsnap-signed request on the BTCPay route: 401', 401 === t_deliver( t_webhook( 'INV1' ), 'btcpay' ) );
t_ok( 'none of them asked the payment server or published the comment', count( t_requests( 'GET ' ) ) === $before && '0' === get_comment( 101 )->comment_approved && 'pending' === $wpdb->t_status( 'INV1' ) );

t_ok( 'signed webhook for an invoice of another plugin: 200', 200 === t_deliver( t_webhook( 'OTHER1' ) ) );
t_ok( '... and the payment server is not asked about it', 0 === count( t_requests( 'invoices/OTHER1' ) ) );

t_invoice( 'INV1', 'New' );
t_ok( 'signed webhook claiming Settled while the server says New: 200', 200 === t_deliver( t_webhook( 'INV1', 'Settled' ) ) );
t_ok( '... the comment stays unpublished', '0' === get_comment( 101 )->comment_approved && 'paid' !== $wpdb->t_status( 'INV1' ) );

t_invoice( 'INV1', 'Settled', 1 );
t_ok( 'settled, but for 1 sat instead of 21: 200', 200 === t_deliver( t_webhook( 'INV1', 'Settled' ) ) );
t_ok( '... the comment stays unpublished', '0' === get_comment( 101 )->comment_approved && 'paid' !== $wpdb->t_status( 'INV1' ) );

t_invoice( 'INV1', 'Settled', 21, 'EUR' );
t_deliver( t_webhook( 'INV1', 'Settled' ) );
t_ok( 'settled, but in another currency: the comment stays unpublished', '0' === get_comment( 101 )->comment_approved );

t_route( 'GET https://coinsnap.test/api/v1/stores/STORE/invoices/INV1', 'down' );
t_ok( 'payment server unreachable: 503, so the webhook is sent again', 503 === t_deliver( t_webhook( 'INV1', 'Settled' ) ) );
t_ok( '... the comment stays unpublished', '0' === get_comment( 101 )->comment_approved );

// --- the real payment
t_invoice( 'INV1', 'Settled' );
t_ok( 'settled for 21 SATS: 200', 200 === t_deliver( t_webhook( 'INV1', 'Settled' ) ) );
t_ok( '... the comment is published and the payment is paid', '1' === get_comment( 101 )->comment_approved && 'paid' === $wpdb->t_status( 'INV1' ) );

// --- the status poll asks the payment server the same way
t_route( 'POST https://coinsnap.test/api/v1/stores/STORE/invoices', t_resp( 200, array( 'id' => 'INV2', 'checkoutLink' => 'https://coinsnap.test/i/INV2' ) ) );
t_submit_comment( 102 );
$poll = function ( $id ) {
	$route = $GLOBALS['t_routes']['wbppc/v1/payment-status/(?P<invoice_id>[\w\-]+)'];
	return call_user_func( $route['callback'], new WP_REST_Request( '', array(), array( 'invoice_id' => $id ) ) );
};
t_invoice( 'INV2', 'Settled', 2 );
$r = $poll( 'INV2' );
t_ok( 'poll: settled for the wrong amount is not paid', false === $r->data['paid'] && '0' === get_comment( 102 )->comment_approved );
t_invoice( 'INV2', 'Processing' );
$r = $poll( 'INV2' );
t_ok( 'poll: Processing is not paid', false === $r->data['paid'] && '0' === get_comment( 102 )->comment_approved );
t_ok( 'poll: an invoice that is not ours is 404', 404 === $poll( 'OTHER1' )->status );
t_invoice( 'INV2', 'Settled' );
$r = $poll( 'INV2' );
t_ok( 'poll: settled for 21 SATS is paid and published', true === $r->data['paid'] && '1' === get_comment( 102 )->comment_approved );
t_ok( 'poll: the reply holds only status, paid and the comment ID', array( 'status', 'paid', 'comment_id' ) === array_keys( $r->data ) );

// --- update from 1.0.0 with an invoice still open
t_comment( 103 );
PaymentRepository::insert( array( 'comment_id' => 103, 'invoice_id' => 'OLD1', 'amount' => 21, 'status' => 'pending', 'provider' => 'coinsnap' ) );
t_invoice( 'OLD1', 'Settled' );
t_deliver( t_webhook( 'OLD1' ) );
t_ok( 'before the upgrade step an invoice without an amount record is refused (records began long ago)', '0' === get_comment( 103 )->comment_approved );
$GLOBALS['t_opts']['wbppc_db_version'] = '1.0.0';
$plugin->maybe_upgrade_db();
t_deliver( t_webhook( 'OLD1' ) );
t_ok( 'after it, the open 1.0.0 invoice can be paid', '1' === get_comment( 103 )->comment_approved && 'paid' === $wpdb->t_status( 'OLD1' ) );

t_comment( 104 );
PaymentRepository::insert( array( 'comment_id' => 104, 'invoice_id' => 'OLD2', 'amount' => 21, 'status' => 'pending', 'provider' => 'coinsnap' ) );
$GLOBALS['t_opts']['wbppc_db_version'] = '1.0.0';
$plugin->maybe_upgrade_db();
t_invoice( 'OLD2', 'Settled', 1 );
t_deliver( t_webhook( 'OLD2' ) );
t_ok( '... but only for the amount 1.0.0 asked for', '0' === get_comment( 104 )->comment_approved );

t_done();
