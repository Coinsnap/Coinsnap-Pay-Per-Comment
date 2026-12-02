<?php

namespace WPBitcoinPayPerComment\Admin;

defined( 'ABSPATH' ) || exit();

/**
 * Tells administrators why the payment server did not create the last invoice.
 *
 * The visitor only gets a general error. The server's own reason (for example "Amount is below
 * the on-chain dust threshold") is logged and shown here, as plain text, until an invoice is
 * created again.
 */
class InvoiceNotice {

    public const OPTION = 'wbppc_invoice_error';

    public function register_hooks(): void {
        add_action( 'admin_notices', [ $this, 'render' ] );
    }

    /**
     * Remember and log why an invoice was not created.
     *
     * @param  int    $status  HTTP status of the refusal, or 0 when there is none.
     * @param  string $message The payment server's message, or ''.
     * @return void
     */
    public static function remember( int $status, string $message ): void {
        $message = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $message ) ) );
        $message = function_exists( 'mb_substr' ) ? mb_substr( $message, 0, 200 ) : substr( $message, 0, 200 );

        if ( $status > 0 ) {
            $text = 'HTTP ' . $status . ( $message !== '' ? ': ' . $message : '' );
        } else {
            $text = __( 'the payment server gave no invoice; check the connection status on the settings page', 'coinsnap-bitcoin-pay-per-comment' );
        }

        update_option( self::OPTION, [ 'time' => time(), 'text' => $text ], false );
        // Status and message only: never the key, the store ID or the request.
        WebhookConnection::logger()->error( 'invoice not created: ' . $text );
    }

    /**
     * An invoice was created: the problem is over.
     *
     * @return void
     */
    public static function forget(): void {
        if ( false !== get_option( self::OPTION ) ) {
            delete_option( self::OPTION );
        }
    }

    /**
     * Print the notice for administrators.
     *
     * @return void
     */
    public function render(): void {
        $problem = get_option( self::OPTION );
        if ( ! is_array( $problem ) || empty( $problem['text'] ) || ! current_user_can( 'manage_options' ) ) {
            return;
        }

        echo '<div class="notice notice-error"><p>' . esc_html(
            sprintf(
                /* translators: 1: date and time, 2: the reason the payment server gave, e.g. "HTTP 400: Amount is below the on-chain dust threshold" */
                __( 'Coinsnap Comment Payments with Bitcoin: a visitor could not pay for a comment on %1$s because the payment server did not create the invoice (%2$s).', 'coinsnap-bitcoin-pay-per-comment' ),
                wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) ( $problem['time'] ?? 0 ) ),
                (string) $problem['text']
            )
        ) . '</p></div>';
    }
}
