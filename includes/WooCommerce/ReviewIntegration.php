<?php

namespace WPBitcoinPayPerComment\WooCommerce;

use WPBitcoinPayPerComment\Settings\PostTypeSettings;

defined( 'ABSPATH' ) || exit();

/**
 * WooCommerce product review integration.
 *
 * WooCommerce reviews are standard WordPress comments with comment_type='review'
 * on posts of type 'product'. The existing CommentHandler hooks already intercept
 * them because WooCommerce calls wp_new_comment() via wp-comments-post.php and
 * uses comment_form() internally (which fires our nonce hook).
 *
 * This class handles:
 *   - A payment-required notice shown above the WC review form.
 *   - An admin notice guiding admins to enable the 'product' post type.
 *   - A compatibility warning when WooCommerce Blocks reviews are detected.
 */
class ReviewIntegration {

    // -----------------------------------------------------------------------
    // Boot
    // -----------------------------------------------------------------------

    public function register_hooks(): void {
        if ( ! class_exists( 'WooCommerce' ) ) {
            return;
        }

        // Front-end: inform buyers that a payment is required before submitting.
        add_action( 'woocommerce_review_before_comment_form', [ $this, 'output_payment_notice' ] );

        // Admin: show a one-time info notice on the plugin settings page.
        add_action( 'admin_notices', [ $this, 'maybe_show_product_notice' ] );
    }

    // -----------------------------------------------------------------------
    // Front-end hooks
    // -----------------------------------------------------------------------

    /**
     * Display a short payment-required notice above the WooCommerce review form.
     *
     * Only renders when the product post type has payment enabled.
     *
     * @return void
     */
    public function output_payment_notice(): void {
        $post_id = (int) get_the_ID();

        if ( $post_id <= 0 || ! PostTypeSettings::is_required( $post_id ) ) {
            return;
        }

        $opts   = get_option( WBPPC_OPTION_KEY, [] );
        $amount = max( 1, (int) ( $opts['default_amount'] ?? 21 ) );

        echo '<p class="wbppc-review-notice">';
        printf(
            /* translators: %d: satoshi amount */
            esc_html__( 'A Lightning payment of %d sats is required to publish your review.', 'coinsnap-bitcoin-pay-per-comment' ),
            absint( $amount )
        );
        echo '</p>';
    }

    // -----------------------------------------------------------------------
    // Admin hooks
    // -----------------------------------------------------------------------

    /**
     * Display an info notice on the WBPPC settings page when WooCommerce is
     * active but the 'product' post type does not yet have payment enabled.
     *
     * @return void
     */
    public function maybe_show_product_notice(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $screen = get_current_screen();
        if ( ! $screen || $screen->id !== 'settings_page_wbppc-settings' ) {
            return;
        }

        $pts = (array) ( get_option( WBPPC_OPTION_KEY, [] )['post_type_settings'] ?? [] );

        // Bail silently when product type is already configured.
        if ( ! empty( $pts['product']['enabled'] ) ) {
            return;
        }

        $link = '<a href="' . esc_url( admin_url( 'options-general.php?page=wbppc-settings&tab=post-types' ) ) . '">'
            . esc_html__( 'Post Type Settings', 'coinsnap-bitcoin-pay-per-comment' )
            . '</a>';

        echo '<div class="notice notice-info is-dismissible"><p>';
        printf(
            /* translators: %s: link to Post Type Settings tab */
            esc_html__( 'WooCommerce is active. To require a Lightning payment for product reviews, enable the "product" type in the %s tab.', 'coinsnap-bitcoin-pay-per-comment' ),
            wp_kses_post( $link )
        );
        echo '</p></div>';
    }
}
