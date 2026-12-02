<?php

namespace WPBitcoinPayPerComment\Payment;

use WPBitcoinPayPerComment\Settings\PostTypeSettings;

defined( 'ABSPATH' ) || exit();

/**
 * Listens for the 'wbppc_webhook_received' action and applies business logic:
 *   1. If paid: marks the wp_comment_payments record paid, once.
 *   2. Optionally auto-approves the comment (per admin setting).
 *   3. Fires comment_post so notification and moderation plugins can react.
 *   4. If not paid: closes a record that is still waiting (expired / failed).
 *
 * The status poll uses the same confirm_paid(), so a payment is acted on once.
 */
class WebhookProcessor {

    // -----------------------------------------------------------------------
    // Boot
    // -----------------------------------------------------------------------

    public function register_hooks(): void {
        add_action( 'wbppc_webhook_received', [ self::class, 'process' ] );
    }

    // -----------------------------------------------------------------------
    // Core processor
    // -----------------------------------------------------------------------

    /**
     * Process a parsed webhook payload.
     *
     * @param  array<string, mixed> $parsed Output from WebhookHelper::parse_webhook().
     *                                      Keys: invoice_id, paid (bool), type (string), metadata.
     * @return void
     */
    public static function process( array $parsed ): void {
        $invoice_id = isset( $parsed['invoice_id'] ) ? (string) $parsed['invoice_id'] : '';
        $paid       = isset( $parsed['paid'] ) ? (bool) $parsed['paid'] : false;
        $type       = isset( $parsed['type'] ) ? (string) $parsed['type'] : '';

        if ( $invoice_id === '' ) {
            return;
        }

        if ( $paid ) {
            self::confirm_paid( $invoice_id );
            return;
        }

        // Not paid: an invoice that is still waiting may close. A paid one never changes.
        PaymentRepository::close_pending( $invoice_id, self::resolve_status( $type, false ) );
    }

    /**
     * Act on a payment the payment server confirmed: once, whoever sees it first (the webhook
     * or the status poll).
     *
     * @param  string $invoice_id Provider invoice identifier.
     * @return bool   True if this call recorded the payment.
     */
    public static function confirm_paid( string $invoice_id ): bool {
        // The database lets exactly one caller through, so a repeated or replayed webhook does
        // not publish the comment again or send a second e-mail.
        if ( ! PaymentRepository::mark_paid_once( $invoice_id ) ) {
            return false;
        }

        $record     = PaymentRepository::get_by_invoice_id( $invoice_id );
        $comment_id = $record ? (int) $record['comment_id'] : 0;
        if ( $comment_id <= 0 ) {
            return true;
        }

        $comment = get_comment( $comment_id );
        if ( $comment === null ) {
            return true;
        }

        // Determine approval mode per post type.
        $post_type    = get_post_type( (int) $comment->comment_post_ID ) ?: 'post';
        $auto_approve = (bool) PostTypeSettings::get( $post_type, 'auto_approve', true );

        // Only a comment still held for payment is published. One the merchant has marked as
        // spam or moved to the trash in the meantime stays where the merchant put it.
        if ( $auto_approve && (string) $comment->comment_approved === '0' ) {
            wp_set_comment_status( $comment_id, 'approve' );
            $comment_approved = 1;
        } else {
            // Comment stays in the moderation queue. Payment is recorded;
            // the admin can manually approve after review.
            $comment_approved = 0;
        }

        // ── Notify the ecosystem ─────────────────────────────────────────
        // Fire comment_post so Akismet, subscription plugins, etc. can react.
        $comment_data = get_comment( $comment_id, ARRAY_A );
        if ( is_array( $comment_data ) ) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- intentionally re-firing the WP core comment_post action so third-party plugins (Akismet, subscriptions, etc.) can react to the delayed approval.
            do_action( 'comment_post', $comment_id, $comment_approved, $comment_data );
        }

        // Fire WBPPC-specific action so Mailer and other extensions can react.
        do_action( 'wbppc_payment_confirmed', $comment_id, $comment );

        return true;
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    /**
     * Map a provider event type + paid flag to our internal status string.
     *
     * @param  string $type Provider event type string (e.g. 'InvoiceSettled').
     * @param  bool   $paid Whether the provider reports the invoice as paid.
     * @return string One of: 'paid' | 'expired' | 'failed' | 'pending'
     */
    private static function resolve_status( string $type, bool $paid ): string {
        if ( $paid ) {
            return 'paid';
        }

        $type_lower = strtolower( $type );

        if ( strpos( $type_lower, 'expired' ) !== false || strpos( $type_lower, 'expire' ) !== false ) {
            return 'expired';
        }

        if (
            strpos( $type_lower, 'void' ) !== false
            || strpos( $type_lower, 'invalid' ) !== false
            || strpos( $type_lower, 'refund' ) !== false
        ) {
            return 'failed';
        }

        return 'pending';
    }
}
