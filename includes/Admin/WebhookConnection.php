<?php

namespace WPBitcoinPayPerComment\Admin;

use CoinsnapCore\Admin\SettingsPage as CoreSettings;
use CoinsnapCore\Util\Logger;
use WPBitcoinPayPerComment\Plugin;

defined( 'ABSPATH' ) || exit();

/**
 * Registers this plugin's webhook at the payment server and keeps its secret.
 *
 * The webhook tells the site that an invoice was paid after the visitor closed the payment
 * window. It is registered when an administrator opens wp-admin (checked once an hour) and by
 * the "Re-register Webhook" button on the settings page. Each registration creates a new
 * secret; it is stored in this plugin's own option and never shown.
 *
 * When the payment server refuses the webhook, its reason (for example "Webhook URL must be a
 * valid HTTPS URL.") is logged and shown to administrators.
 */
class WebhookConnection {

    /** Why the last registration was refused; empty/absent when the webhook is registered. */
    public const ERROR_OPTION = 'wbppc_webhook_error';

    private const AJAX_ACTION = 'wbppc_reregister_webhook';

    // -----------------------------------------------------------------------
    // Boot
    // -----------------------------------------------------------------------

    public function register_hooks(): void {
        add_action( 'admin_notices', [ $this, 'maybe_register' ] );
        add_action( 'wp_ajax_' . self::AJAX_ACTION, [ $this, 'reregister_ajax' ] );
    }

    // -----------------------------------------------------------------------
    // Hook callbacks
    // -----------------------------------------------------------------------

    /**
     * Make sure the webhook exists, at most once an hour, and show why it was refused.
     *
     * Registering a webhook replaces its secret, so only an administrator's page view does it.
     *
     * @return void
     */
    public function maybe_register(): void {
        if ( ! current_user_can( 'manage_options' ) || ! Plugin::core_ok() ) {
            return;
        }

        $active = self::active_provider();
        if ( $active === null ) {
            return;
        }

        $transient = 'wbppc_wh_' . md5( implode( '|', $active ) );
        if ( false === get_transient( $transient ) ) {
            $next_check = 5 * MINUTE_IN_SECONDS;
            try {
                $provider = Plugin::instance()->get_provider();
                $store    = $provider->get_store();

                // Only when the store answers: a wrong key or a network error creates nothing.
                if ( isset( $store['code'] ) && 200 === (int) $store['code'] ) {
                    if ( $provider->check_webhook() ) {
                        self::remember_refusal( '' );
                    } else {
                        self::save_result( $active[0], $provider->register_webhook() );
                    }
                    $next_check = HOUR_IN_SECONDS;
                }
            } catch ( \Throwable $e ) {
                $next_check = 5 * MINUTE_IN_SECONDS;
            }
            set_transient( $transient, 'checked', $next_check );
        }

        $refusal = get_option( self::ERROR_OPTION );
        if ( is_string( $refusal ) && $refusal !== '' ) {
            echo '<div class="notice notice-error"><p>' . esc_html(
                sprintf(
                    /* translators: %s: the reason the payment server gave, e.g. "HTTP 400: Webhook URL must be a valid HTTPS URL." */
                    __( 'Coinsnap Comment Payments with Bitcoin: the payment server did not accept the webhook (%s). Until it does, a payment is only noticed while the visitor keeps the payment window open.', 'coinsnap-bitcoin-pay-per-comment' ),
                    $refusal
                )
            ) . '</p></div>';
        }
    }

    /**
     * "Re-register Webhook" button: delete this site's webhook at the payment server and
     * register a new one with a new secret.
     *
     * @return void
     */
    public function reregister_ajax(): void {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- sanitized below.
        $nonce = isset( $_POST['apiNonce'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['apiNonce'] ) ) : '';
        if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( $nonce, 'coinsnap-ajax-nonce' ) ) {
            wp_send_json_error( 'Unauthorized', 403 );
        }

        $failed = __( 'Webhook registration failed. Check the connection settings.', 'coinsnap-bitcoin-pay-per-comment' );
        $active = self::active_provider();
        if ( $active === null || ! Plugin::core_ok() ) {
            wp_send_json_error( $failed );
        }

        try {
            // Forget the stored webhook. With an empty ID check_webhook() deletes the webhook
            // registered for this site, so the old secret stops working before the new one exists.
            $stored               = self::stored();
            $stored[ $active[0] ] = [ 'id' => '', 'secret' => '' ];
            update_option( 'wbppc_webhook', $stored, false );

            $provider = Plugin::instance()->get_provider();
            $provider->check_webhook();
            $result = $provider->register_webhook();
        } catch ( \Throwable $e ) {
            wp_send_json_error( $failed );
        }

        if ( self::save_result( $active[0], $result ) ) {
            wp_send_json_success( [
                'message' => __( 'Webhook registered successfully', 'coinsnap-bitcoin-pay-per-comment' ),
                'id'      => (string) $result['result']['id'],
            ] );
        }

        // Say why (not HTTPS, not reachable, webhook limit); the page prints this as text.
        wp_send_json_error( $failed . ' (' . (string) get_option( self::ERROR_OPTION, '' ) . ')' );
    }

    // -----------------------------------------------------------------------
    // Public helpers
    // -----------------------------------------------------------------------

    /**
     * Whether a webhook with a secret is stored for the active provider.
     *
     * @return bool
     */
    public static function is_connected(): bool {
        $active = self::active_provider();
        $stored = self::stored();

        return $active !== null
            && ! empty( $stored[ $active[0] ]['id'] )
            && ! empty( $stored[ $active[0] ]['secret'] );
    }

    /**
     * Why the payment server refused the webhook, from register_webhook()'s result:
     * "HTTP 400: Webhook URL must be a valid HTTPS URL.", or a fixed text when the server could
     * not be reached. Plain text of at most 200 characters plus the status; never a key, a
     * secret or the store ID.
     *
     * @param  mixed $result Result of PaymentProviderInterface::register_webhook().
     * @return string
     */
    public static function refusal_text( $result ): string {
        $code = is_array( $result ) ? (int) ( $result['code'] ?? 0 ) : 0;
        if ( $code === 0 ) {
            return __( 'the payment server could not be reached', 'coinsnap-bitcoin-pay-per-comment' );
        }

        $body   = $result['result'] ?? null;
        $reason = is_array( $body ) ? ( $body['message'] ?? ( $body['errors'][0]['message'] ?? ( $body['error'] ?? ( $body[0]['message'] ?? '' ) ) ) ) : '';
        $reason = is_string( $reason ) ? trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $reason ) ) ) : '';
        $reason = function_exists( 'mb_substr' ) ? mb_substr( $reason, 0, 200 ) : substr( $reason, 0, 200 );

        return 'HTTP ' . $code . ( $reason !== '' ? ': ' . $reason : '' );
    }

    // -----------------------------------------------------------------------
    // Private helpers
    // -----------------------------------------------------------------------

    /**
     * Store the new webhook and its secret, or remember why it was refused.
     *
     * @param  string $provider_name 'coinsnap' or 'btcpay'.
     * @param  mixed  $result        Result of register_webhook().
     * @return bool   True if the webhook was registered.
     */
    private static function save_result( string $provider_name, $result ): bool {
        if ( is_array( $result ) && ! isset( $result['error'] ) && ! empty( $result['result']['id'] ) && ! empty( $result['result']['secret'] ) ) {
            $stored                   = self::stored();
            $stored[ $provider_name ] = [
                'id'     => (string) $result['result']['id'],
                'secret' => (string) $result['result']['secret'],
                'url'    => (string) ( $result['result']['url'] ?? '' ),
            ];
            // Not autoloaded: the secret is only needed when a webhook arrives.
            update_option( 'wbppc_webhook', $stored, false );
            self::remember_refusal( '' );

            return true;
        }

        self::remember_refusal( self::refusal_text( $result ) );

        return false;
    }

    /**
     * Remember the refusal for the notice in wp-admin and log it; '' forgets it.
     *
     * @param  string $refusal Output of refusal_text(), or ''.
     * @return void
     */
    private static function remember_refusal( string $refusal ): void {
        if ( $refusal === '' ) {
            delete_option( self::ERROR_OPTION );
            return;
        }

        update_option( self::ERROR_OPTION, $refusal, false );
        self::logger()->error( 'webhook registration refused: ' . $refusal );
    }

    /**
     * The plugin's log file. Errors are written at the default log level.
     *
     * @return Logger
     */
    public static function logger(): Logger {
        $core = Plugin::instance()->get_plugin_instance();

        return new Logger(
            (string) $core->get( 'log_dir_name' ),
            (string) $core->get( 'log_file_name' ),
            (string) ( CoreSettings::get_settings_for( $core )['log_level'] ?? 'error' )
        );
    }

    /**
     * The stored webhooks: [ provider => [ id, secret, url ] ].
     *
     * @return array<string, mixed>
     */
    private static function stored(): array {
        $stored = get_option( 'wbppc_webhook', [] );

        return is_array( $stored ) ? $stored : [];
    }

    /**
     * The active provider with its store ID and API key, or null when it is not configured.
     *
     * @return array{0: string, 1: string, 2: string}|null
     */
    private static function active_provider(): ?array {
        $settings = get_option( WBPPC_OPTION_KEY, [] );
        $settings = is_array( $settings ) ? $settings : [];
        $name     = ( $settings['payment_provider'] ?? 'coinsnap' ) === 'btcpay' ? 'btcpay' : 'coinsnap';
        $store_id = (string) ( $settings[ $name . '_store_id' ] ?? '' );
        $api_key  = (string) ( $settings[ $name . '_api_key' ] ?? '' );

        if ( $store_id === '' || $api_key === '' || ( $name === 'btcpay' && empty( $settings['btcpay_host'] ) ) ) {
            return null;
        }

        return [ $name, $store_id, $api_key ];
    }
}
