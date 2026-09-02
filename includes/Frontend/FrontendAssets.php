<?php

namespace WPBitcoinPayPerComment\Frontend;

use WPBitcoinPayPerComment\Settings\PostTypeSettings;

defined( 'ABSPATH' ) || exit();

/**
 * Enqueues front-end CSS and JavaScript for the payment modal.
 *
 * Scripts and styles are only loaded on singular posts/pages where:
 *   - the post type is in the plugin's `enabled_post_types` list, AND
 *   - comments are open for the post.
 *
 * This keeps the plugin invisible on all other pages.
 */
class FrontendAssets {

    // -----------------------------------------------------------------------
    // Boot
    // -----------------------------------------------------------------------

    public function register_hooks(): void {
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue' ] );
    }

    // -----------------------------------------------------------------------
    // Enqueue
    // -----------------------------------------------------------------------

    public function enqueue(): void {
        if ( ! is_singular() ) {
            return;
        }

        $post_id = (int) get_the_ID();

        if ( $post_id <= 0
            || ! $this->is_payment_required( $post_id )
            || ! comments_open( $post_id )
        ) {
            return;
        }

        // ── Modal styles ─────────────────────────────────────────────────────
        wp_enqueue_style(
            'wbppc-frontend',
            WBPPC_PLUGIN_URL . 'assets/css/frontend.css',
            [],
            WBPPC_VERSION
        );

        // ── Main frontend script ─────────────────────────────────────────────
        wp_enqueue_script(
            'wbppc-frontend',
            WBPPC_PLUGIN_URL . 'assets/js/frontend.js',
            [],
            WBPPC_VERSION,
            true
        );

        // ── Localised data ───────────────────────────────────────────────────
        $post      = get_post( $post_id );
        $post_type = $post ? $post->post_type : 'post';
        $custom_msg = (string) PostTypeSettings::get( $post_type, 'confirmation_message', '' );

        wp_localize_script(
            'wbppc-frontend',
            'wbppcData',
            [
                // Native WP comment submission endpoint.
                'commentsPostUrl' => site_url( '/wp-comments-post.php' ),

                // REST polling endpoint base URL — invoice_id is appended by JS.
                'statusUrl'       => rest_url( WBPPC_REST_NAMESPACE . '/payment-status/' ),

                // WP REST API nonce for authenticated polling requests.
                'restNonce'       => wp_create_nonce( 'wp_rest' ),

                // Optional per-post-type custom confirmation message (null → use i18n default).
                'confirmationMessage' => $custom_msg !== '' ? esc_html( $custom_msg ) : null,

                // UI strings (all translated, escaped server-side).
                'i18n'            => [
                    'awaitingPayment'  => esc_html__( 'Awaiting Lightning Payment', 'coinsnap-bitcoin-pay-per-comment' ),
                    'scanOrClick'      => esc_html__( 'Scan with your Lightning wallet, or tap the button below.', 'coinsnap-bitcoin-pay-per-comment' ),
                    'openWallet'       => esc_html__( 'Open Lightning Wallet', 'coinsnap-bitcoin-pay-per-comment' ),
                    'copyLink'         => esc_html__( 'Copy Payment Link', 'coinsnap-bitcoin-pay-per-comment' ),
                    'copied'           => esc_html__( 'Copied!', 'coinsnap-bitcoin-pay-per-comment' ),
                    'waitingPayment'   => esc_html__( 'Waiting for payment…', 'coinsnap-bitcoin-pay-per-comment' ),
                    'paymentConfirmed' => esc_html__( 'Payment confirmed! Your comment will appear shortly.', 'coinsnap-bitcoin-pay-per-comment' ),
                    'paymentExpired'   => esc_html__( 'Payment expired. Please submit your comment again.', 'coinsnap-bitcoin-pay-per-comment' ),
                    'paymentFailed'    => esc_html__( 'Payment failed. Please try again.', 'coinsnap-bitcoin-pay-per-comment' ),
                    'close'            => esc_html__( 'Close', 'coinsnap-bitcoin-pay-per-comment' ),
                    'posting'          => esc_html__( 'Processing…', 'coinsnap-bitcoin-pay-per-comment' ),
                    'sats'             => esc_html__( 'sats', 'coinsnap-bitcoin-pay-per-comment' ),
                    'unexpectedError'  => esc_html__( 'An unexpected error occurred. Please try again.', 'coinsnap-bitcoin-pay-per-comment' ),
                ],
            ]
        );
    }

    // -----------------------------------------------------------------------
    // Private helpers
    // -----------------------------------------------------------------------

    /**
     * Determine whether a Lightning payment is required for the given post.
     *
     * Mirrors the logic in CommentHandler to decide whether to load scripts.
     *
     * @param  int  $post_id WordPress post ID.
     * @return bool
     */
    private function is_payment_required( int $post_id ): bool {
        return PostTypeSettings::is_required( $post_id );
    }
}
