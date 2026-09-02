<?php

namespace WPBitcoinPayPerComment;

use WPBitcoinPayPerComment\Admin\SettingsPage;
use WPBitcoinPayPerComment\Comment\CommentHandler;
use WPBitcoinPayPerComment\Frontend\FrontendAssets;
use WPBitcoinPayPerComment\Notification\Mailer;
use WPBitcoinPayPerComment\Rest\PaymentStatusEndpoint;
use WPBitcoinPayPerComment\Rest\WebhookEndpoint;
use WPBitcoinPayPerComment\Payment\WebhookProcessor;
use WPBitcoinPayPerComment\Security\SpamGuard;
use WPBitcoinPayPerComment\WooCommerce\ReviewIntegration;
use CoinsnapCore\PluginInstance;
use CoinsnapCore\Admin\AjaxHandlers;
use CoinsnapCore\Interfaces\PaymentProviderInterface;
use CoinsnapCore\Util\ProviderFactory;

defined( 'ABSPATH' ) || exit();

/**
 * Central plugin controller.
 *
 * Instantiated once via Plugin::instance() and stored as a singleton.
 * Responsible for wiring all sub-components together.
 */
final class Plugin {

    /** @var self|null Singleton instance. */
    private static ?self $instance = null;

    /** @var SettingsPage */
    private SettingsPage $settings_page;

    /** @var CommentHandler */
    private CommentHandler $comment_handler;

    /** @var FrontendAssets */
    private FrontendAssets $frontend_assets;

    /** @var PaymentStatusEndpoint */
    private PaymentStatusEndpoint $payment_status_endpoint;

    /** @var WebhookEndpoint */
    private WebhookEndpoint $webhook_endpoint;

    /** @var WebhookProcessor */
    private WebhookProcessor $webhook_processor;

    /** @var ReviewIntegration */
    private ReviewIntegration $review_integration;

    /** @var Mailer */
    private Mailer $mailer;

    /** @var SpamGuard */
    private SpamGuard $spam_guard;

    /** @var PluginInstance Shared-library configuration container. */
    private PluginInstance $plugin_instance;

    // -----------------------------------------------------------------------
    // Singleton
    // -----------------------------------------------------------------------

    /**
     * Return (and create if needed) the single plugin instance.
     *
     * @return self
     */
    public static function instance(): self {
        if ( self::$instance === null ) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    /** Prevent direct instantiation. */
    private function __construct() {
        $this->plugin_instance = new PluginInstance( [
            'plugin_name'    => 'Coinsnap Comment Payments with Bitcoin',
            'option_key'     => WBPPC_OPTION_KEY,
            'webhook_key'    => 'wbppc_webhook',
            'table_suffix'   => WBPPC_TABLE_PAYMENTS,
            'rest_namespace' => 'wbppc/v1',
            'text_domain'    => 'coinsnap-bitcoin-pay-per-comment',
            'plugin_url'     => WBPPC_PLUGIN_URL,
            'plugin_dir'     => WBPPC_PLUGIN_DIR,
        ] );

        $this->settings_page           = new SettingsPage();
        $this->comment_handler          = new CommentHandler();
        $this->frontend_assets          = new FrontendAssets();
        $this->payment_status_endpoint  = new PaymentStatusEndpoint();
        $this->webhook_endpoint         = new WebhookEndpoint();
        $this->webhook_processor        = new WebhookProcessor();
        $this->review_integration       = new ReviewIntegration();
        $this->mailer                   = new Mailer();
        $this->spam_guard               = new SpamGuard();
        $this->register_hooks();
    }

    /** Prevent cloning. */
    private function __clone() {}

    // -----------------------------------------------------------------------
    // Hook registration
    // -----------------------------------------------------------------------

    private function register_hooks(): void {
        // Admin settings page.
        $this->settings_page->register_hooks();

        // AJAX handlers for the settings page (connection badge + BTCPay wizard).
        $inst = $this->plugin_instance;
        add_action( 'wp_ajax_wbppc_connection_handler', static function () use ( $inst ) {
            AjaxHandlers::handle_connection_check( $inst );
        } );
        add_action( 'wp_ajax_wbppc_btcpay_url_handler', static function () use ( $inst ) {
            AjaxHandlers::handle_btcpay_url( $inst );
        } );

        // REST API — registered unconditionally so it works from any request context.
        $this->payment_status_endpoint->register_hooks();
        $this->webhook_endpoint->register_hooks();
        $this->webhook_processor->register_hooks();
        $this->review_integration->register_hooks();
        $this->mailer->register_hooks();
        $this->spam_guard->register_hooks();

        // Front-end only hooks.
        if ( ! is_admin() ) {
            $this->comment_handler->register_hooks();
            $this->frontend_assets->register_hooks();
        }

        // Run DB migrations on every load in case the plugin was updated manually.
        add_action( 'admin_init', [ $this, 'maybe_upgrade_db' ] );

    }

    // -----------------------------------------------------------------------
    // Public actions
    // -----------------------------------------------------------------------

    /**
     * Upgrade the database schema if the stored version is older than the
     * current plugin version.
     *
     * @return void
     */
    public function maybe_upgrade_db(): void {
        $stored = get_option( 'wbppc_db_version', '0.0.0' );

        if ( version_compare( $stored, WBPPC_VERSION, '<' ) ) {
            Activator::activate();
        }
    }

    // -----------------------------------------------------------------------
    // Public accessors
    // -----------------------------------------------------------------------

    /**
     * Return the shared-library plugin configuration container.
     *
     * @return PluginInstance
     */
    public function get_plugin_instance(): PluginInstance {
        return $this->plugin_instance;
    }

    /**
     * Build and return the currently-configured payment provider.
     *
     * The active provider is determined by the `payment_provider` key inside
     * the `wbppc_settings` option array (read by the vendor's ProviderFactory).
     *
     * @return PaymentProviderInterface
     */
    public function get_provider(): PaymentProviderInterface {
        return ProviderFactory::create( $this->plugin_instance );
    }
}
