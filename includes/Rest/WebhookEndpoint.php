<?php

namespace WPBitcoinPayPerComment\Rest;

use WP_REST_Request;
use WP_REST_Response;
use CoinsnapCore\Rest\WebhookHelper;
use WPBitcoinPayPerComment\Plugin;

defined( 'ABSPATH' ) || exit();

/**
 * Registers REST routes that receive incoming payment webhooks from
 * Coinsnap and BTCPay Server and dispatches them via a WP action.
 *
 * Routes (all POST, no auth cookie required — signatures verified instead):
 *   POST /wp-json/wbppc/v1/webhook/coinsnap
 *   POST /wp-json/wbppc/v1/webhook/btcpay
 */
class WebhookEndpoint {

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
            '/webhook/coinsnap',
            [
                'methods'             => 'POST',
                'callback'            => [ $this, 'handle_coinsnap' ],
                // Authentication is handled inside the callback via HMAC signature.
                'permission_callback' => '__return_true',
            ]
        );

        register_rest_route(
            WBPPC_REST_NAMESPACE,
            '/webhook/btcpay',
            [
                'methods'             => 'POST',
                'callback'            => [ $this, 'handle_btcpay' ],
                'permission_callback' => '__return_true',
            ]
        );
    }

    // -----------------------------------------------------------------------
    // Handlers
    // -----------------------------------------------------------------------

    /**
     * Handle an incoming Coinsnap webhook.
     *
     * @param  WP_REST_Request $request Incoming REST request.
     * @return WP_REST_Response
     */
    public function handle_coinsnap( WP_REST_Request $request ): WP_REST_Response {
        $instance = Plugin::instance()->get_plugin_instance();

        if ( ! WebhookHelper::verify_coinsnap_signature( $instance ) ) {
            return new WP_REST_Response( [ 'error' => 'Invalid signature' ], 401 );
        }

        $body = json_decode( $request->get_body(), true );
        if ( ! is_array( $body ) ) {
            return new WP_REST_Response( [ 'error' => 'Invalid payload' ], 400 );
        }

        $parsed = WebhookHelper::parse_webhook( 'coinsnap', $body );

        do_action( 'wbppc_webhook_received', $parsed );

        return new WP_REST_Response( [ 'ok' => true ], 200 );
    }

    /**
     * Handle an incoming BTCPay Server webhook.
     *
     * @param  WP_REST_Request $request Incoming REST request.
     * @return WP_REST_Response
     */
    public function handle_btcpay( WP_REST_Request $request ): WP_REST_Response {
        $instance = Plugin::instance()->get_plugin_instance();

        if ( ! WebhookHelper::verify_btcpay_signature( $instance ) ) {
            return new WP_REST_Response( [ 'error' => 'Invalid signature' ], 401 );
        }

        $body = json_decode( $request->get_body(), true );
        if ( ! is_array( $body ) ) {
            return new WP_REST_Response( [ 'error' => 'Invalid payload' ], 400 );
        }

        $parsed = WebhookHelper::parse_webhook( 'btcpay', $body );

        do_action( 'wbppc_webhook_received', $parsed );

        return new WP_REST_Response( [ 'ok' => true ], 200 );
    }
}
