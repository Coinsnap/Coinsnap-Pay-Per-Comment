<?php

namespace WPBitcoinPayPerComment\Rest;

use WP_REST_Request;
use WP_REST_Response;
use CoinsnapCore\Rest\WebhookHelper;
use WPBitcoinPayPerComment\Payment\PaymentRepository;
use WPBitcoinPayPerComment\Plugin;

defined( 'ABSPATH' ) || exit();

/**
 * Registers REST routes that receive incoming payment webhooks from
 * Coinsnap and BTCPay Server and dispatches them via a WP action.
 *
 * Routes (all POST, no auth cookie required — the signature is the permission check):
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
        foreach ( [ 'coinsnap', 'btcpay' ] as $provider ) {
            register_rest_route(
                WBPPC_REST_NAMESPACE,
                '/webhook/' . $provider,
                [
                    'methods'             => 'POST',
                    'callback'            => function ( WP_REST_Request $request ) use ( $provider ) {
                        return $this->handle( $provider, $request );
                    },
                    // The signature is checked before anything else runs; a missing, wrong or
                    // stale one is logged and answered with 401.
                    'permission_callback' => static function ( WP_REST_Request $request ) use ( $provider ) {
                        return self::signature_ok( $provider, $request );
                    },
                ]
            );
        }
    }

    // -----------------------------------------------------------------------
    // Handlers
    // -----------------------------------------------------------------------

    /**
     * Whether the request carries a valid signature made with this plugin's webhook secret.
     *
     * @param  string          $provider 'coinsnap' or 'btcpay'.
     * @param  WP_REST_Request $request  Incoming REST request.
     * @return bool
     */
    public static function signature_ok( string $provider, WP_REST_Request $request ): bool {
        if ( ! Plugin::core_ok() ) {
            return false;
        }

        return WebhookHelper::check_request( Plugin::instance()->get_plugin_instance(), $provider, $request );
    }

    /**
     * Handle a signed webhook.
     *
     * Only the invoice ID is taken from the body. It must be an invoice this plugin created for
     * a comment with this provider; whether it is paid is then asked from the payment server,
     * which also compares the amount with the one the invoice was created for.
     *
     * @param  string          $provider 'coinsnap' or 'btcpay'.
     * @param  WP_REST_Request $request  Incoming REST request.
     * @return WP_REST_Response
     */
    public function handle( string $provider, WP_REST_Request $request ): WP_REST_Response {
        $body       = json_decode( $request->get_body(), true );
        $invoice_id = ( is_array( $body ) && isset( $body['invoiceId'] ) && is_string( $body['invoiceId'] ) ) ? $body['invoiceId'] : '';

        // Nothing of ours (for example the test webhook of the Coinsnap dashboard): done.
        $record = '' !== $invoice_id ? PaymentRepository::get_by_invoice_id( $invoice_id ) : null;
        if ( ! $record || (string) $record['provider'] !== $provider ) {
            return new WP_REST_Response( [ 'ok' => true ], 200 );
        }

        $parsed = WebhookHelper::parse_webhook( $provider, $body, Plugin::instance()->get_plugin_instance() );

        // The payment server could not be asked: have it send the webhook again.
        if ( ! empty( $parsed['retry'] ) ) {
            return new WP_REST_Response( [ 'error' => 'Temporarily unavailable' ], 503 );
        }

        do_action( 'wbppc_webhook_received', $parsed );

        return new WP_REST_Response( [ 'ok' => true ], 200 );
    }
}
