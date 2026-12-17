<?php

namespace WPBitcoinPayPerComment;

use WPBitcoinPayPerComment\Admin\InvoiceNotice;
use WPBitcoinPayPerComment\Admin\SettingsPage;
use WPBitcoinPayPerComment\Admin\WebhookConnection;
use WPBitcoinPayPerComment\Comment\CommentHandler;
use WPBitcoinPayPerComment\Frontend\FrontendAssets;
use WPBitcoinPayPerComment\Notification\Mailer;
use WPBitcoinPayPerComment\Rest\PaymentStatusEndpoint;
use WPBitcoinPayPerComment\Rest\WebhookEndpoint;
use WPBitcoinPayPerComment\Payment\PaymentRepository;
use WPBitcoinPayPerComment\Payment\WebhookProcessor;
use WPBitcoinPayPerComment\Security\SpamGuard;
use WPBitcoinPayPerComment\WooCommerce\ReviewIntegration;
use CoinsnapCore\PluginInstance;
use CoinsnapCore\Admin\AjaxHandlers;
use CoinsnapCore\Interfaces\PaymentProviderInterface;
use CoinsnapCore\Util\ProviderFactory;
use CoinsnapCore\Webhook\InvoiceCheck;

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
            // Not WBPPC_TABLE_PAYMENTS: that table has this plugin's own columns, and the library's
            // "was this invoice created here" query on it would fail and refuse every payment. With a
            // table that does not exist the library relies on its amount record, and this plugin
            // checks its own table before it asks (WebhookEndpoint, PaymentStatusEndpoint).
            'table_suffix'   => 'wbppc_core_payments',
            'menu_slug'      => 'wbppc',
            'log_file_name'  => 'comment-payments.log',
            'rest_namespace' => 'wbppc/v1',
            'text_domain'    => 'coinsnap-bitcoin-pay-per-comment',
            'plugin_url'     => WBPPC_PLUGIN_URL,
            'plugin_dir'     => WBPPC_PLUGIN_DIR,
            'referral_code'  => WBPPC_REFERRAL_CODE,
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

        // Webhook registration at the payment server (wp-admin page views and the settings page button).
        ( new WebhookConnection() )->register_hooks();

        // Why the payment server did not create the last invoice, for administrators.
        ( new InvoiceNotice() )->register_hooks();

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

        add_action( 'admin_notices', [ $this, 'core_notice' ] );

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
            if ( '0.0.0' !== $stored && version_compare( $stored, '1.0.1', '<' ) ) {
                $this->record_open_invoices();
            }
            Activator::activate();
        }
    }

    /**
     * Once, when updating from 1.0.0: give the invoices that are still waiting for payment the
     * amount record the library now checks a settled invoice against. 1.0.0 created every invoice
     * in SATS for the amount stored with the payment, so that is what is recorded. Without it a
     * visitor who was paying during the update could be refused.
     *
     * @return void
     */
    private function record_open_invoices(): void {
        if ( ! self::core_ok() ) {
            return;
        }
        foreach ( PaymentRepository::pending_since( gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) as $row ) {
            $amount = (int) $row['amount'];
            if ( $amount > 0 && '' !== (string) $row['invoice_id'] ) {
                InvoiceCheck::record( $this->plugin_instance, (string) $row['invoice_id'], number_format( $amount, 8, '.', '' ), 'SATS' );
            }
        }
    }

    /**
     * Whether the loaded coinsnap-core has the payment checks this plugin relies on.
     *
     * Only one copy of the library runs per site. If another plugin loaded an older one, amounts
     * would be sent in other units and a webhook body would be believed, so payments are refused
     * instead. The running copy is asked through wbppc_core_ok() (coinsnap_core_usable()), so this
     * is called on plugins_loaded or later only.
     *
     * @return bool
     */
    public static function core_ok(): bool {
        return \wbppc_core_ok()
            && method_exists( '\\CoinsnapCore\\Webhook\\InvoiceCheck', 'record' );
    }

    /**
     * Tell administrators why comment payments are switched off (see core_ok()).
     *
     * @return void
     */
    public function core_notice(): void {
        if ( self::core_ok() || ! current_user_can( 'manage_options' ) ) {
            return;
        }
        echo '<div class="notice notice-error"><p>' . esc_html__( 'Coinsnap Comment Payments with Bitcoin: another plugin loaded an older Coinsnap library. Comment payments are switched off until all Coinsnap plugins are updated.', 'coinsnap-bitcoin-pay-per-comment' ) . '</p></div>';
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
