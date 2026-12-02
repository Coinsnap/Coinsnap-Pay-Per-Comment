<?php
/**
 * A payment is acted on once, and never undone.
 * Run: php tests/act-once-test.php
 *
 * - A webhook that is sent again (a retry, or a replay within the signature window) does not
 *   publish a comment the merchant has unpublished since, and sends no second e-mail.
 * - An Expired or Invalid webhook for a paid invoice leaves the payment paid.
 * - Whether the status poll or the webhook sees the payment first, the result is the same:
 *   the comment is published and the notifications go out, once.
 * - A comment the merchant marked as spam before the payment arrived is not published by it.
 * - An invoice paid after it expired still counts.
 */
require __DIR__ . '/bootstrap.php';

use WPBitcoinPayPerComment\Payment\PaymentRepository;

t_configure( array( 'notify_admin' => true ) );
$GLOBALS['t_opts']['admin_email'] = 'admin@site.test';
do_action( 'rest_api_init' );
global $wpdb;
$GLOBALS['t_confirmed'] = array();
add_action( 'wbppc_payment_confirmed', function ( $comment_id ) {
	$GLOBALS['t_confirmed'][] = (int) $comment_id;
} );
$new_payment = function ( $comment_id, $invoice_id ) {
	t_comment( $comment_id );
	PaymentRepository::insert( array( 'comment_id' => $comment_id, 'invoice_id' => $invoice_id, 'amount' => 21, 'status' => 'pending', 'provider' => 'coinsnap' ) );
	\CoinsnapCore\Webhook\InvoiceCheck::record( \WPBitcoinPayPerComment\Plugin::instance()->get_plugin_instance(), $invoice_id, '21.00000000', 'SATS' );
	t_invoice( $invoice_id, 'Settled' );
};
$poll = function ( $id ) {
	$route = $GLOBALS['t_routes']['wbppc/v1/payment-status/(?P<invoice_id>[\w\-]+)'];
	return call_user_func( $route['callback'], new WP_REST_Request( '', array(), array( 'invoice_id' => $id ) ) );
};
$confirmed = function ( $comment_id ) {
	return count( array_keys( $GLOBALS['t_confirmed'], $comment_id, true ) );
};

// --- the same webhook again
$new_payment( 201, 'A1' );
t_deliver( t_webhook( 'A1' ) );
t_ok( 'first webhook: published, one notification', '1' === get_comment( 201 )->comment_approved && 1 === $confirmed( 201 ) && 1 === count( $GLOBALS['t_mail'] ) );
wp_set_comment_status( 201, 'hold' ); // the merchant unpublishes it
$GLOBALS['t_trans'] = array();        // ... and more than an hour passes
t_ok( 'the webhook again: 200', 200 === t_deliver( t_webhook( 'A1' ) ) );
t_ok( '... the comment the merchant unpublished stays unpublished', '0' === get_comment( 201 )->comment_approved );
t_ok( '... and no second notification is sent', 1 === $confirmed( 201 ) && 1 === count( $GLOBALS['t_mail'] ) );

// --- a paid invoice is never moved back
foreach ( array( 'Expired', 'Invalid' ) as $type ) {
	t_invoice( 'A1', $type );
	t_deliver( t_webhook( 'A1', $type ) );
	t_ok( "$type webhook for a paid invoice: the payment stays paid", 'paid' === $wpdb->t_status( 'A1' ) );
}

// --- poll first, webhook second
$new_payment( 202, 'A2' );
$r = $poll( 'A2' );
t_ok( 'poll sees the payment first: published, and the notification is sent', true === $r->data['paid'] && '1' === get_comment( 202 )->comment_approved && 1 === $confirmed( 202 ) );
t_deliver( t_webhook( 'A2' ) );
t_ok( 'the webhook after it changes nothing more', 1 === $confirmed( 202 ) && 2 === count( $GLOBALS['t_mail'] ) );

// --- webhook first, poll second
$new_payment( 203, 'A3' );
t_deliver( t_webhook( 'A3' ) );
wp_set_comment_status( 203, 'spam' );
$r = $poll( 'A3' );
t_ok( 'the poll after the webhook reports paid and changes nothing', true === $r->data['paid'] && 'spam' === get_comment( 203 )->comment_approved && 1 === $confirmed( 203 ) );

// --- the merchant decided before the payment arrived
$new_payment( 204, 'A4' );
wp_set_comment_status( 204, 'spam' );
t_deliver( t_webhook( 'A4' ) );
t_ok( 'a comment marked as spam is not published by its payment; the payment is recorded', 'spam' === get_comment( 204 )->comment_approved && 'paid' === $wpdb->t_status( 'A4' ) );

// --- expired, then paid late
$new_payment( 205, 'A5' );
t_invoice( 'A5', 'Expired' );
t_deliver( t_webhook( 'A5', 'Expired' ) );
t_ok( 'Expired webhook for an open invoice: expired', 'expired' === $wpdb->t_status( 'A5' ) && '0' === get_comment( 205 )->comment_approved );
t_invoice( 'A5', 'Settled' );
t_deliver( t_webhook( 'A5' ) );
t_ok( 'paid after it expired: paid and published', 'paid' === $wpdb->t_status( 'A5' ) && '1' === get_comment( 205 )->comment_approved && 1 === $confirmed( 205 ) );

// --- two deliveries at the same moment: the database lets one through
$new_payment( 206, 'A6' );
t_ok( 'marking paid succeeds once', true === PaymentRepository::mark_paid_once( 'A6' ) && false === PaymentRepository::mark_paid_once( 'A6' ) );
t_ok( 'an unknown invoice is never marked paid', false === PaymentRepository::mark_paid_once( 'NOPE' ) );

t_done();
