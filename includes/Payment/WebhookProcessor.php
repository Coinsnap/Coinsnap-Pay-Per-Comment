<?php

namespace WPBitcoinPayPerComment\Payment;

use WPBitcoinPayPerComment\Settings\PostTypeSettings;

defined( 'ABSPATH' ) || exit();

/**
 * Listens for the 'wbppc_webhook_received' action and applies business logic:
 *   1. Resolves the internal status from the provider event.
 *   2. Updates the wp_comment_payments record.
 *   3. If paid: optionally auto-approves the comment (per admin setting).
 *   4. Fires comment_post so notification and moderation plugins can react.
 *
 * An idempotency transient prevents double-processing the same invoice.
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

        $status = self::resolve_status( $type, $paid );

        // Persist the new status.
        PaymentRepository::update_status( $invoice_id, $status );

        if ( $status !== 'paid' ) {
            return;
        }

        // ── Idempotency guard ─────────────────────────────────────────────
        $transient_key = 'wbppc_approved_' . md5( $invoice_id );
        if ( get_transient( $transient_key ) ) {
            return;
        }
        set_transient( $transient_key, 1, HOUR_IN_SECONDS );

        // Mark the invoice paid and get the linked comment ID.
        $comment_id = PaymentRepository::mark_paid( $invoice_id );
        if ( ! $comment_id || $comment_id <= 0 ) {
            return;
        }

        $comment = get_comment( $comment_id );
        if ( $comment === null ) {
            return;
        }

        // Determine approval mode per post type.
        $post_type    = get_post_type( (int) $comment->comment_post_ID ) ?: 'post';
        $auto_approve = (bool) PostTypeSettings::get( $post_type, 'auto_approve', true );

        if ( $auto_approve ) {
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
