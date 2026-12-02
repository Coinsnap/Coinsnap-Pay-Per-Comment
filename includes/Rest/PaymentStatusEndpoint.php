<?php

namespace WPBitcoinPayPerComment\Rest;

use WP_REST_Request;
use WP_REST_Response;
use WPBitcoinPayPerComment\Payment\PaymentRepository;
use WPBitcoinPayPerComment\Plugin;
use WPBitcoinPayPerComment\Settings\PostTypeSettings;

defined( 'ABSPATH' ) || exit();

/**
 * REST endpoint for polling Lightning payment status.
 *
 * Route : GET /wp-json/wbppc/v1/payment-status/{invoice_id}
 * Auth  : Public (no capability required). The invoice_id is an opaque token
 *         returned by the provider — not a sequential integer — so enumeration
 *         is infeasible. We additionally verify it exists in our DB before
 *         calling the provider, preventing probing of arbitrary IDs.
 *
 * Response shape:
 *   { status: 'pending'|'paid'|'expired'|'failed', paid: bool, comment_id: int }
 */
class PaymentStatusEndpoint {

    // -----------------------------------------------------------------------
    // Boot
    // -----------------------------------------------------------------------

    public function register_hooks(): void {
        add_action( 'rest_api_init', [ $this, 'register_routes' ] );
    }

    // -----------------------------------------------------------------------
    // Route registration
    // -----------------------------------------------------------------------

    public function register_routes(): void {
        register_rest_route(
            WBPPC_REST_NAMESPACE,
            '/payment-status/(?P<invoice_id>[\w\-]+)',
            [
                'methods'             => 'GET',
                'callback'            => [ $this, 'get_status' ],
                'permission_callback' => '__return_true',
                'args'                => [
                    'invoice_id' => [
                        'required'          => true,
                        'sanitize_callback' => 'sanitize_text_field',
                        'validate_callback' => static function ( $param ) {
                            return is_string( $param )
                                && strlen( $param ) >= 1
                                && strlen( $param ) <= 255;
                        },
                    ],
                ],
            ]
        );
    }

    // -----------------------------------------------------------------------
    // Callback
    // -----------------------------------------------------------------------

    /**
     * Check and return the current payment status.
     *
     * Strategy:
     *  1. Look up the invoice in our DB — return 404 if unknown (prevents probing).
     *  2. If already in a terminal state (paid / expired / failed), return cached value.
     *  3. Otherwise ask the provider for a fresh status, update our DB, and return.
     *
     * @param  WP_REST_Request $request Incoming REST request.
     * @return WP_REST_Response
     */
    public function get_status( WP_REST_Request $request ): WP_REST_Response {
        $invoice_id = sanitize_text_field( (string) $request->get_param( 'invoice_id' ) );

        // ── Step 1: verify the invoice exists in our records ────────────────
        $record = PaymentRepository::get_by_invoice_id( $invoice_id );

        if ( ! $record ) {
            return new WP_REST_Response(
                [ 'code' => 'not_found', 'message' => 'Invoice not found.' ],
                404
            );
        }

        // ── Step 2: short-circuit on terminal statuses ───────────────────────
        $cached_status = (string) $record['status'];

        if ( in_array( $cached_status, [ 'paid', 'expired', 'failed' ], true ) ) {
            return new WP_REST_Response( [
                'status'     => $cached_status,
                'paid'       => $cached_status === 'paid',
                'comment_id' => (int) $record['comment_id'],
            ] );
        }

        // An older Coinsnap library is loaded (see Plugin::core_ok()): its answer is not relied on.
        if ( ! Plugin::core_ok() ) {
            return new WP_REST_Response( [
                'status'     => 'pending',
                'paid'       => false,
                'comment_id' => (int) $record['comment_id'],
            ] );
        }

        // ── Step 3: ask the live provider ────────────────────────────────────
        try {
            $provider = Plugin::instance()->get_provider();
            $result   = $provider->check_invoice_status( $invoice_id );

            $paid    = (bool) ( $result['paid'] ?? false );
            $raw_status = (string) ( $result['status'] ?? 'pending' );
            $status  = $paid ? 'paid' : $this->normalise_status( $raw_status );

            if ( $paid ) {
                $comment_id = PaymentRepository::mark_paid( $invoice_id );
                if ( $comment_id && $comment_id > 0 ) {
                    $post_type    = get_post_type( (int) get_comment_field( 'comment_post_ID', $comment_id ) ) ?: 'post';
                    $auto_approve = (bool) PostTypeSettings::get( $post_type, 'auto_approve', true );
                    if ( $auto_approve ) {
                        wp_set_comment_status( $comment_id, 'approve' );
                    }
                }
            } elseif ( in_array( $status, [ 'expired', 'failed' ], true ) ) {
                PaymentRepository::update_status( $invoice_id, $status );
            }

            return new WP_REST_Response( [
                'status'     => $status,
                'paid'       => $paid,
                'comment_id' => (int) $record['comment_id'],
            ] );

        } catch ( \Throwable $e ) {
            // Do not expose internal error details — return 500 with a generic message.
            return new WP_REST_Response(
                [ 'code' => 'provider_error', 'message' => 'Could not check payment status.' ],
                500
            );
        }
    }

    // -----------------------------------------------------------------------
    // Private helpers
    // -----------------------------------------------------------------------

    /**
     * Map a raw provider status string to one of our internal status slugs.
     *
     * The providers already compute the `paid` boolean; this method is a safety
     * net for intermediate/terminal states that are not `paid`.
     *
     * @param  string $raw Raw status from the provider (e.g. 'Expired', 'Invalid').
     * @return string      One of: pending | expired | failed
     */
    private function normalise_status( string $raw ): string {
        $lower = strtolower( $raw );

        if ( strpos( $lower, 'expir' ) !== false ) {
            return 'expired';
        }

        if ( strpos( $lower, 'fail' ) !== false
            || strpos( $lower, 'invalid' ) !== false
            || strpos( $lower, 'cancelled' ) !== false
        ) {
            return 'failed';
        }

        // 'new', 'processing', 'pending', anything else → still pending.
        return 'pending';
    }
}
