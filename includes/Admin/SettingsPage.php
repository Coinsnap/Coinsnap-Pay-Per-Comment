<?php

namespace WPBitcoinPayPerComment\Admin;

use WPBitcoinPayPerComment\Settings\PostTypeSettings;

defined( 'ABSPATH' ) || exit();

/**
 * Registers and renders the WP Admin settings page.
 *
 * Settings live in a single serialised option array under WBPPC_OPTION_KEY:
 *
 *  General tab
 *   payment_provider    – 'coinsnap' | 'btcpay'
 *   default_amount      – satoshi amount per comment
 *   coinsnap_store_id, coinsnap_api_key, coinsnap_api_base
 *   btcpay_host, btcpay_store_id, btcpay_api_key
 *
 *  Post Type Settings tab
 *   post_type_settings  – map of post_type_slug => [
 *       'enabled'              => bool,
 *       'auto_approve'         => bool,
 *       'confirmation_message' => string,
 *   ]
 *
 * Menu location : top-level menu "Coinsnap Pay-per-comment"
 */
class SettingsPage {

    private const MENU_SLUG    = 'wbppc-settings';
    private const OPTION_GROUP = 'wbppc_option_group';
    private const CAPABILITY   = 'manage_options';

    // -----------------------------------------------------------------------
    // Boot
    // -----------------------------------------------------------------------

    public function register_hooks(): void {
        add_action( 'admin_menu',            [ $this, 'add_menu_page' ] );
        add_action( 'admin_init',            [ $this, 'register_settings' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
    }

    // -----------------------------------------------------------------------
    // Admin menu
    // -----------------------------------------------------------------------

    public function add_menu_page(): void {
        // Menu icon, source in assets/images/menu-icon.svg. WordPress recolours a menu icon by rewriting
        // double-quoted fill attributes only, so the outline sits in a mask and the painted rect takes the colour.
        $menu_icon = 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIyMCIgaGVpZ2h0PSIyMCIgdmlld0JveD0iMCAwIDI0IDI0Ij48bWFzayBpZD0ibSI+PGcgZmlsbD0nbm9uZScgc3Ryb2tlPScjZmZmJyBzdHJva2Utd2lkdGg9JzEuOScgc3Ryb2tlLWxpbmVjYXA9J3JvdW5kJyBzdHJva2UtbGluZWpvaW49J3JvdW5kJz48cGF0aCBkPSJNMjAgMTFhOCA4IDAgMCAxLTggOCA4IDggMCAwIDEtMy41LS44TDQgMjBsMS41LTRBOCA4IDAgMSAxIDIwIDExWiIvPjxwYXRoIGQ9Ik0xNC41IDguNWgtMy43YTEuNSAxLjUgMCAwIDAgMCAzaDIuNGExLjUgMS41IDAgMCAxIDAgM0g5LjVNMTIgN3Y5Ii8+PC9nPjwvbWFzaz48cmVjdCB3aWR0aD0iMjQiIGhlaWdodD0iMjQiIGZpbGw9IiNhN2FhYWQiIG1hc2s9InVybCgjbSkiLz48L3N2Zz4=';
        add_menu_page(
            __( 'Coinsnap Pay-per-comment', 'coinsnap-bitcoin-pay-per-comment' ),
            __( 'Coinsnap Pay-per-comment', 'coinsnap-bitcoin-pay-per-comment' ),
            self::CAPABILITY,
            self::MENU_SLUG,
            [ $this, 'render_page' ],
            $menu_icon,
            100.06 // One block for all Coinsnap plugins: Paywall .01, Donation .02, Invoice Form .03, Crowdfunding .04, Booking Form .05, Pay-per-comment .06, Voting .07.
        );
    }

    // -----------------------------------------------------------------------
    // Settings API registration
    // -----------------------------------------------------------------------

    public function register_settings(): void {
        register_setting(
            self::OPTION_GROUP,
            WBPPC_OPTION_KEY,
            [
                'type'              => 'array',
                'sanitize_callback' => [ $this, 'sanitize_settings' ],
                'default'           => $this->defaults(),
            ]
        );

        // ── General ────────────────────────────────────────────────────────
        add_settings_section(
            'wbppc_general',
            __( 'General', 'coinsnap-bitcoin-pay-per-comment' ),
            '__return_false',
            self::MENU_SLUG
        );

        add_settings_field(
            'payment_provider',
            __( 'Payment Provider', 'coinsnap-bitcoin-pay-per-comment' ),
            [ $this, 'field_provider' ],
            self::MENU_SLUG,
            'wbppc_general'
        );

        add_settings_field(
            'default_amount',
            __( 'Default Amount (sats)', 'coinsnap-bitcoin-pay-per-comment' ),
            [ $this, 'field_default_amount' ],
            self::MENU_SLUG,
            'wbppc_general'
        );

        // ── Email Notifications ────────────────────────────────────────────
        add_settings_section(
            'wbppc_notifications',
            __( 'Email Notifications', 'coinsnap-bitcoin-pay-per-comment' ),
            [ $this, 'section_notifications_description' ],
            self::MENU_SLUG
        );

        add_settings_field(
            'notify_admin',
            __( 'Notify Site Admin', 'coinsnap-bitcoin-pay-per-comment' ),
            [ $this, 'field_notify_admin' ],
            self::MENU_SLUG,
            'wbppc_notifications'
        );

        add_settings_field(
            'notify_admin_extra',
            __( 'Additional Recipients', 'coinsnap-bitcoin-pay-per-comment' ),
            [ $this, 'field_notify_admin_extra' ],
            self::MENU_SLUG,
            'wbppc_notifications'
        );

        add_settings_field(
            'notify_author',
            __( 'Confirm to Comment Author', 'coinsnap-bitcoin-pay-per-comment' ),
            [ $this, 'field_notify_author' ],
            self::MENU_SLUG,
            'wbppc_notifications'
        );

        // ── Anti-spam / Security ───────────────────────────────────────────
        add_settings_section(
            'wbppc_security',
            __( 'Anti-Spam &amp; Rate Limiting', 'coinsnap-bitcoin-pay-per-comment' ),
            [ $this, 'section_security_description' ],
            self::MENU_SLUG
        );

        add_settings_field(
            'rate_limit_max',
            __( 'Max Requests per Window', 'coinsnap-bitcoin-pay-per-comment' ),
            [ $this, 'field_rate_limit_max' ],
            self::MENU_SLUG,
            'wbppc_security'
        );

        add_settings_field(
            'rate_limit_window',
            __( 'Window Duration (seconds)', 'coinsnap-bitcoin-pay-per-comment' ),
            [ $this, 'field_rate_limit_window' ],
            self::MENU_SLUG,
            'wbppc_security'
        );

        // ── Coinsnap credentials ───────────────────────────────────────────
        add_settings_section(
            'wbppc_coinsnap',
            __( 'Coinsnap Credentials', 'coinsnap-bitcoin-pay-per-comment' ),
            [ $this, 'section_coinsnap_description' ],
            self::MENU_SLUG
        );

        add_settings_field(
            'coinsnap_store_id',
            __( 'Store ID', 'coinsnap-bitcoin-pay-per-comment' ),
            [ $this, 'field_coinsnap_store_id' ],
            self::MENU_SLUG,
            'wbppc_coinsnap'
        );

        add_settings_field(
            'coinsnap_api_key',
            __( 'API Key', 'coinsnap-bitcoin-pay-per-comment' ),
            [ $this, 'field_coinsnap_api_key' ],
            self::MENU_SLUG,
            'wbppc_coinsnap'
        );

        // ── BTCPay Server credentials ──────────────────────────────────────
        add_settings_section(
            'wbppc_btcpay',
            __( 'BTCPay Server Credentials', 'coinsnap-bitcoin-pay-per-comment' ),
            [ $this, 'section_btcpay_description' ],
            self::MENU_SLUG
        );

        add_settings_field(
            'btcpay_host',
            __( 'Server URL', 'coinsnap-bitcoin-pay-per-comment' ),
            [ $this, 'field_btcpay_host' ],
            self::MENU_SLUG,
            'wbppc_btcpay'
        );

        add_settings_field(
            'btcpay_store_id',
            __( 'Store ID', 'coinsnap-bitcoin-pay-per-comment' ),
            [ $this, 'field_btcpay_store_id' ],
            self::MENU_SLUG,
            'wbppc_btcpay'
        );

        add_settings_field(
            'btcpay_api_key',
            __( 'API Key', 'coinsnap-bitcoin-pay-per-comment' ),
            [ $this, 'field_btcpay_api_key' ],
            self::MENU_SLUG,
            'wbppc_btcpay'
        );
    }

    // -----------------------------------------------------------------------
    // Page renderer
    // -----------------------------------------------------------------------

    public function render_page(): void {
        if ( ! current_user_can( self::CAPABILITY ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'coinsnap-bitcoin-pay-per-comment' ) );
        }

        $s     = $this->get_settings();
        // Icons of the running copy of the core, which may be bundled by another Coinsnap plugin.
        $core_url = coinsnap_core_active()['url'];
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display flag set by WP options.php redirect, no state change.
        $saved = isset( $_GET['settings-updated'] ) && 'true' === sanitize_key( (string) $_GET['settings-updated'] );
        ?>
        <div class="wrap csc-admin csc-settings-page">

            <?php if ( $saved ) : ?>
            <div class="csc-toast" id="csc-save-toast">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg>
                <?php esc_html_e( 'Settings saved successfully', 'coinsnap-bitcoin-pay-per-comment' ); ?>
            </div>
            <?php endif; ?>

            <?php settings_errors( self::OPTION_GROUP ); ?>

            <form method="post" action="options.php">
                <?php settings_fields( self::OPTION_GROUP ); ?>

                <!-- Page Header -->
                <div class="csc-settings-header">
                    <div class="csc-settings-header-left">
                        <h1>
                            <span class="csc-header-icon">
                                <img src="<?php echo esc_url( $core_url . 'assets/img/coinsnap-icon.svg' ); ?>" alt="" />
                            </span>
                            <?php esc_html_e( 'Coinsnap Pay-per-comment', 'coinsnap-bitcoin-pay-per-comment' ); ?>
                        </h1>
                        <p class="csc-settings-subtitle"><?php esc_html_e( 'Accept Lightning payments before publishing comments.', 'coinsnap-bitcoin-pay-per-comment' ); ?></p>
                    </div>
                    <div class="csc-connection-badge" id="csc-connection-badge">
                        <span class="csc-status-dot"></span>
                        <span class="csc-connection-text"><?php esc_html_e( 'Checking…', 'coinsnap-bitcoin-pay-per-comment' ); ?></span>
                    </div>
                </div>

                <div class="coinsnapConnectionStatus" style="display:none;"></div>

                <!-- Payment Gateway Card -->
                <div class="csc-card">
                    <div class="csc-card-header">
                        <h2><?php esc_html_e( 'Payment Gateway', 'coinsnap-bitcoin-pay-per-comment' ); ?></h2>
                        <p class="description"><?php esc_html_e( 'Choose your Bitcoin payment provider and enter your credentials.', 'coinsnap-bitcoin-pay-per-comment' ); ?></p>
                    </div>
                    <div class="csc-card-body">

                        <!-- Provider Toggle -->
                        <div class="csc-provider-toggle" role="radiogroup" aria-label="<?php esc_attr_e( 'Payment provider', 'coinsnap-bitcoin-pay-per-comment' ); ?>">
                            <input type="radio"
                                name="<?php echo esc_attr( WBPPC_OPTION_KEY ); ?>[payment_provider]"
                                id="csc-provider-coinsnap"
                                value="coinsnap"
                                <?php checked( $s['payment_provider'], 'coinsnap' ); ?>
                            />
                            <label for="csc-provider-coinsnap">
                                <span class="csc-provider-icon">
                                    <img src="<?php echo esc_url( $core_url . 'assets/img/coinsnap-icon.svg' ); ?>" alt="" />
                                </span>
                                Coinsnap
                            </label>
                            <input type="radio"
                                name="<?php echo esc_attr( WBPPC_OPTION_KEY ); ?>[payment_provider]"
                                id="csc-provider-btcpay"
                                value="btcpay"
                                <?php checked( $s['payment_provider'], 'btcpay' ); ?>
                            />
                            <label for="csc-provider-btcpay">
                                <span class="csc-provider-icon">
                                    <img src="<?php echo esc_url( $core_url . 'assets/img/btcpay-icon.svg' ); ?>" alt="" />
                                </span>
                                BTCPay Server
                            </label>
                        </div>

                        <!-- Coinsnap Fields -->
                        <div class="csc-provider-panel" id="csc-panel-coinsnap" data-provider="coinsnap">
                            <div class="csc-field-row">
                                <label for="wbppc-coinsnap-store-id"><?php esc_html_e( 'Store ID', 'coinsnap-bitcoin-pay-per-comment' ); ?></label>
                                <input type="text"
                                    id="wbppc-coinsnap-store-id"
                                    name="<?php echo esc_attr( WBPPC_OPTION_KEY ); ?>[coinsnap_store_id]"
                                    value="<?php echo esc_attr( $s['coinsnap_store_id'] ); ?>"
                                    placeholder="<?php esc_attr_e( 'Enter your Coinsnap Store ID', 'coinsnap-bitcoin-pay-per-comment' ); ?>"
                                />
                                <p class="csc-field-description"><?php esc_html_e( 'Find this in your Coinsnap dashboard under Store Settings.', 'coinsnap-bitcoin-pay-per-comment' ); ?> <a href="https://app.coinsnap.io" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open dashboard →', 'coinsnap-bitcoin-pay-per-comment' ); ?></a></p>
                            </div>
                            <div class="csc-field-row">
                                <label for="wbppc-coinsnap-api-key"><?php esc_html_e( 'API Key', 'coinsnap-bitcoin-pay-per-comment' ); ?></label>
                                <input type="password"
                                    id="wbppc-coinsnap-api-key"
                                    name="<?php echo esc_attr( WBPPC_OPTION_KEY ); ?>[coinsnap_api_key]"
                                    value=""
                                    autocomplete="new-password"
                                    placeholder="<?php esc_attr_e( 'Enter your Coinsnap API Key', 'coinsnap-bitcoin-pay-per-comment' ); ?>"
                                />
                                <p class="csc-field-description"><?php esc_html_e( 'Your API key from the Coinsnap dashboard.', 'coinsnap-bitcoin-pay-per-comment' ); ?> <?php echo esc_html( $this->saved_key_hint( 'coinsnap_api_key' ) ); ?></p>
                            </div>
                        </div>

                        <!-- BTCPay Fields -->
                        <div class="csc-provider-panel" id="csc-panel-btcpay" data-provider="btcpay">
                            <div class="csc-field-row">
                                <label for="wbppc-btcpay-host"><?php esc_html_e( 'Server URL', 'coinsnap-bitcoin-pay-per-comment' ); ?></label>
                                <div class="csc-generate-key-wrapper">
                                    <input type="url"
                                        id="wbppc-btcpay-host"
                                        name="<?php echo esc_attr( WBPPC_OPTION_KEY ); ?>[btcpay_host]"
                                        value="<?php echo esc_attr( $s['btcpay_host'] ); ?>"
                                        placeholder="https://your-btcpay-instance.com"
                                    />
                                    <button type="button" class="csc-btn-generate">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 3h6v6M9 21H3v-6M21 3l-7 7M3 21l7-7"/></svg>
                                        <?php esc_html_e( 'Generate API Key', 'coinsnap-bitcoin-pay-per-comment' ); ?>
                                    </button>
                                </div>
                                <p class="csc-field-description"><?php esc_html_e( 'Enter your BTCPay Server URL, then click “Generate API Key” to authorize automatically.', 'coinsnap-bitcoin-pay-per-comment' ); ?></p>
                            </div>
                            <div class="csc-field-row">
                                <label for="wbppc-btcpay-api-key"><?php esc_html_e( 'API Key', 'coinsnap-bitcoin-pay-per-comment' ); ?></label>
                                <input type="password"
                                    id="wbppc-btcpay-api-key"
                                    name="<?php echo esc_attr( WBPPC_OPTION_KEY ); ?>[btcpay_api_key]"
                                    value=""
                                    autocomplete="new-password"
                                    placeholder="<?php esc_attr_e( 'Auto-filled after authorization', 'coinsnap-bitcoin-pay-per-comment' ); ?>"
                                />
                                <p class="csc-field-description"><?php esc_html_e( 'This field is populated automatically when you use the Generate API Key flow above.', 'coinsnap-bitcoin-pay-per-comment' ); ?> <?php echo esc_html( $this->saved_key_hint( 'btcpay_api_key' ) ); ?></p>
                            </div>
                            <div class="csc-field-row">
                                <label for="wbppc-btcpay-store-id"><?php esc_html_e( 'Store ID', 'coinsnap-bitcoin-pay-per-comment' ); ?></label>
                                <input type="text"
                                    id="wbppc-btcpay-store-id"
                                    name="<?php echo esc_attr( WBPPC_OPTION_KEY ); ?>[btcpay_store_id]"
                                    value="<?php echo esc_attr( $s['btcpay_store_id'] ); ?>"
                                    placeholder="<?php esc_attr_e( 'Auto-filled after authorization', 'coinsnap-bitcoin-pay-per-comment' ); ?>"
                                />
                            </div>
                        </div>

                        <!-- Webhook -->
                        <div class="csc-field-row">
                            <label><?php esc_html_e( 'Webhook', 'coinsnap-bitcoin-pay-per-comment' ); ?></label>
                            <div class="csc-field-input">
                                <?php $wbppc_webhook_error = (string) get_option( WebhookConnection::ERROR_OPTION, '' ); ?>
                                <?php if ( WebhookConnection::is_connected() ) : ?>
                                    <strong><?php esc_html_e( 'Connected', 'coinsnap-bitcoin-pay-per-comment' ); ?></strong>
                                <?php else : ?>
                                    <strong><?php esc_html_e( 'Not connected', 'coinsnap-bitcoin-pay-per-comment' ); ?></strong>
                                    <?php if ( $wbppc_webhook_error !== '' ) : ?>
                                        (<?php echo esc_html( $wbppc_webhook_error ); ?>)
                                    <?php endif; ?>
                                <?php endif; ?>
                                <button type="button" class="button" id="csc-reregister-webhook" style="margin-left:10px;"><?php esc_html_e( 'Re-register Webhook', 'coinsnap-bitcoin-pay-per-comment' ); ?></button>
                                <span id="csc-webhook-status" style="margin-left:10px;"></span>
                            </div>
                            <p class="csc-field-description"><?php esc_html_e( 'The payment server calls the webhook when an invoice is paid, so a comment is published even if the visitor closed the payment window. It is registered automatically once the credentials are saved; it needs a site that is reachable over HTTPS.', 'coinsnap-bitcoin-pay-per-comment' ); ?></p>
                        </div>

                    </div>
                </div>

                <!-- Comment Settings Card -->
                <div class="csc-card csc-card--compact">
                    <div class="csc-card-header">
                        <h2><?php esc_html_e( 'Comment Settings', 'coinsnap-bitcoin-pay-per-comment' ); ?></h2>
                    </div>
                    <div class="csc-card-body">
                        <div class="csc-field-row">
                            <label for="wbppc-default-amount"><?php esc_html_e( 'Default Amount', 'coinsnap-bitcoin-pay-per-comment' ); ?></label>
                            <div class="csc-field-input">
                                <input type="number"
                                    id="wbppc-default-amount"
                                    name="<?php echo esc_attr( WBPPC_OPTION_KEY ); ?>[default_amount]"
                                    value="<?php echo esc_attr( (string) $s['default_amount'] ); ?>"
                                    min="1"
                                    step="1"
                                    class="small-text"
                                />
                                <span class="csc-field-description"> <?php esc_html_e( 'sats', 'coinsnap-bitcoin-pay-per-comment' ); ?></span>
                            </div>
                            <p class="csc-field-description"><?php esc_html_e( 'Satoshis a reader must pay before their comment is published. Default: 21 sats.', 'coinsnap-bitcoin-pay-per-comment' ); ?></p>
                        </div>
                    </div>
                </div>

                <!-- Per-Post-Type Settings Card -->
                <div class="csc-card">
                    <div class="csc-card-header">
                        <h2><?php esc_html_e( 'Per-Post-Type Settings', 'coinsnap-bitcoin-pay-per-comment' ); ?></h2>
                        <p class="description"><?php esc_html_e( 'Configure the Lightning payment requirement separately for each content type. Leave “Require Payment” unchecked to allow free commenting on that type.', 'coinsnap-bitcoin-pay-per-comment' ); ?></p>
                    </div>
                    <div class="csc-card-body">
                        <?php $this->render_post_types_card(); ?>
                    </div>
                </div>

                <!-- Email Notifications Card -->
                <div class="csc-card csc-card--compact">
                    <div class="csc-card-header">
                        <h2><?php esc_html_e( 'Email Notifications', 'coinsnap-bitcoin-pay-per-comment' ); ?></h2>
                        <p class="description"><?php esc_html_e( 'Configure email alerts sent when Lightning payments are confirmed.', 'coinsnap-bitcoin-pay-per-comment' ); ?></p>
                    </div>
                    <div class="csc-card-body">
                        <div class="csc-field-row">
                            <label><?php esc_html_e( 'Notify Site Admin', 'coinsnap-bitcoin-pay-per-comment' ); ?></label>
                            <div class="csc-field-input">
                                <label>
                                    <input type="checkbox"
                                        name="<?php echo esc_attr( WBPPC_OPTION_KEY ); ?>[notify_admin]"
                                        value="1"
                                        <?php checked( ! empty( $s['notify_admin'] ) ); ?>
                                    />
                                    <?php esc_html_e( 'Send an email to the site administrator when a paid comment is confirmed', 'coinsnap-bitcoin-pay-per-comment' ); ?>
                                </label>
                            </div>
                        </div>
                        <div class="csc-field-row">
                            <label for="wbppc-notify-extra"><?php esc_html_e( 'Additional Recipients', 'coinsnap-bitcoin-pay-per-comment' ); ?></label>
                            <input type="text"
                                id="wbppc-notify-extra"
                                name="<?php echo esc_attr( WBPPC_OPTION_KEY ); ?>[notify_admin_extra]"
                                value="<?php echo esc_attr( (string) $s['notify_admin_extra'] ); ?>"
                                placeholder="editor@example.com, support@example.com"
                            />
                            <p class="csc-field-description"><?php esc_html_e( 'Comma-separated list of additional email addresses to notify. Leave empty to notify only the site admin.', 'coinsnap-bitcoin-pay-per-comment' ); ?></p>
                        </div>
                        <div class="csc-field-row">
                            <label><?php esc_html_e( 'Confirm to Author', 'coinsnap-bitcoin-pay-per-comment' ); ?></label>
                            <div class="csc-field-input">
                                <label>
                                    <input type="checkbox"
                                        name="<?php echo esc_attr( WBPPC_OPTION_KEY ); ?>[notify_author]"
                                        value="1"
                                        <?php checked( ! empty( $s['notify_author'] ) ); ?>
                                    />
                                    <?php esc_html_e( 'Send a payment-received confirmation to the comment author (requires author email)', 'coinsnap-bitcoin-pay-per-comment' ); ?>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Anti-Spam & Rate Limiting Card -->
                <div class="csc-card csc-card--compact">
                    <div class="csc-card-header">
                        <h2><?php esc_html_e( 'Anti-Spam &amp; Rate Limiting', 'coinsnap-bitcoin-pay-per-comment' ); ?></h2>
                        <p class="description"><?php esc_html_e( 'A honeypot field is always active. Rate limiting controls how many invoice requests a single IP can make per time window.', 'coinsnap-bitcoin-pay-per-comment' ); ?></p>
                    </div>
                    <div class="csc-card-body">
                        <div class="csc-field-row">
                            <label for="wbppc-rate-limit-max"><?php esc_html_e( 'Max Requests per Window', 'coinsnap-bitcoin-pay-per-comment' ); ?></label>
                            <div class="csc-field-input">
                                <input type="number"
                                    id="wbppc-rate-limit-max"
                                    name="<?php echo esc_attr( WBPPC_OPTION_KEY ); ?>[rate_limit_max]"
                                    value="<?php echo esc_attr( (string) max( 1, (int) $s['rate_limit_max'] ) ); ?>"
                                    min="1" max="100" step="1" class="small-text"
                                />
                            </div>
                            <p class="csc-field-description"><?php esc_html_e( 'Max number of invoice requests allowed per IP within the window. Default: 5.', 'coinsnap-bitcoin-pay-per-comment' ); ?></p>
                        </div>
                        <div class="csc-field-row">
                            <label for="wbppc-rate-limit-window"><?php esc_html_e( 'Window Duration', 'coinsnap-bitcoin-pay-per-comment' ); ?></label>
                            <div class="csc-field-input">
                                <input type="number"
                                    id="wbppc-rate-limit-window"
                                    name="<?php echo esc_attr( WBPPC_OPTION_KEY ); ?>[rate_limit_window]"
                                    value="<?php echo esc_attr( (string) max( 60, (int) $s['rate_limit_window'] ) ); ?>"
                                    min="60" step="60" class="small-text"
                                />
                                <span class="csc-field-description"> <?php esc_html_e( 'seconds. Default: 600 (10 minutes)', 'coinsnap-bitcoin-pay-per-comment' ); ?></span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Sticky Save Bar -->
                <div class="csc-save-bar">
                    <p class="csc-save-hint">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/></svg>
                        <?php esc_html_e( 'Changes are applied after saving', 'coinsnap-bitcoin-pay-per-comment' ); ?>
                    </p>
                    <?php submit_button( __( 'Save Changes', 'coinsnap-bitcoin-pay-per-comment' ), 'primary', 'submit', false ); ?>
                </div>

            </form>

            <div class="csc-footer-links">
                <a href="https://coinsnap.io" target="_blank" rel="noopener noreferrer">Coinsnap</a>
                <span class="csc-sep">&middot;</span>
                <a href="https://docs.btcpayserver.org" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'BTCPay Server Docs', 'coinsnap-bitcoin-pay-per-comment' ); ?></a>
            </div>

        </div>
        <?php
    }

    public function section_notifications_description(): void {
        echo '<p>' . esc_html__( 'Configure email alerts sent when Lightning payments are confirmed.', 'coinsnap-bitcoin-pay-per-comment' ) . '</p>';
    }

    public function section_security_description(): void {
        echo '<p>' . esc_html__( 'A honeypot field is always active. Rate limiting controls how many invoice requests a single IP can make per time window.', 'coinsnap-bitcoin-pay-per-comment' ) . '</p>';
    }

    public function section_coinsnap_description(): void {
        echo '<p>'
            . esc_html__( 'Enter your Coinsnap credentials. Used only when "Coinsnap" is the active provider.', 'coinsnap-bitcoin-pay-per-comment' )
            . ' <a href="https://app.coinsnap.io" target="_blank" rel="noopener noreferrer">'
            . esc_html__( 'Get your credentials →', 'coinsnap-bitcoin-pay-per-comment' )
            . '</a></p>';
    }

    public function section_btcpay_description(): void {
        echo '<p>'
            . esc_html__( 'Enter your BTCPay Server credentials. Used only when "BTCPay Server" is the active provider.', 'coinsnap-bitcoin-pay-per-comment' )
            . ' <a href="https://docs.btcpayserver.org" target="_blank" rel="noopener noreferrer">'
            . esc_html__( 'BTCPay docs →', 'coinsnap-bitcoin-pay-per-comment' )
            . '</a></p>';
    }

    // -----------------------------------------------------------------------
    // Field renderers – Notifications tab
    // -----------------------------------------------------------------------

    public function field_notify_admin(): void {
        $opts    = $this->get_settings();
        $checked = isset( $opts['notify_admin'] ) ? (bool) $opts['notify_admin'] : true;
        printf(
            '<label><input type="checkbox" name="%s" value="1"%s> %s</label>',
            esc_attr( WBPPC_OPTION_KEY . '[notify_admin]' ),
            checked( $checked, true, false ),
            esc_html__( 'Send an email to the site administrator when a paid comment is confirmed', 'coinsnap-bitcoin-pay-per-comment' )
        );
    }

    public function field_notify_admin_extra(): void {
        $opts  = $this->get_settings();
        $value = (string) ( $opts['notify_admin_extra'] ?? '' );
        printf(
            '<input type="text" name="%s" id="wbppc_notify_admin_extra" value="%s" class="large-text" placeholder="editor@example.com, support@example.com" />',
            esc_attr( WBPPC_OPTION_KEY . '[notify_admin_extra]' ),
            esc_attr( $value )
        );
        echo '<p class="description">' . esc_html__( 'Comma-separated list of additional email addresses to notify. Leave empty to notify only the site admin.', 'coinsnap-bitcoin-pay-per-comment' ) . '</p>';
    }

    public function field_notify_author(): void {
        $opts    = $this->get_settings();
        $checked = isset( $opts['notify_author'] ) ? (bool) $opts['notify_author'] : false;
        printf(
            '<label><input type="checkbox" name="%s" value="1"%s> %s</label>',
            esc_attr( WBPPC_OPTION_KEY . '[notify_author]' ),
            checked( $checked, true, false ),
            esc_html__( 'Send a payment-received confirmation to the comment author (requires author email)', 'coinsnap-bitcoin-pay-per-comment' )
        );
    }

    // -----------------------------------------------------------------------
    // Field renderers – Security tab
    // -----------------------------------------------------------------------

    public function field_rate_limit_max(): void {
        $opts  = $this->get_settings();
        $value = max( 1, (int) ( $opts['rate_limit_max'] ?? 5 ) );
        printf(
            '<input type="number" name="%s" id="wbppc_rate_limit_max" value="%d" min="1" max="100" step="1" class="small-text" />',
            esc_attr( WBPPC_OPTION_KEY . '[rate_limit_max]' ),
            absint( $value )
        );
        echo '<p class="description">' . esc_html__( 'Max number of invoice requests allowed per IP within the window below. Default: 5.', 'coinsnap-bitcoin-pay-per-comment' ) . '</p>';
    }

    public function field_rate_limit_window(): void {
        $opts  = $this->get_settings();
        $value = max( 60, (int) ( $opts['rate_limit_window'] ?? 600 ) );
        printf(
            '<input type="number" name="%s" id="wbppc_rate_limit_window" value="%d" min="60" step="60" class="small-text" />',
            esc_attr( WBPPC_OPTION_KEY . '[rate_limit_window]' ),
            absint( $value )
        );
        echo '<span class="description"> ' . esc_html__( 'seconds', 'coinsnap-bitcoin-pay-per-comment' ) . '</span>';
        echo '<p class="description">' . esc_html__( 'Sliding window duration in seconds. Default: 600 (10 minutes).', 'coinsnap-bitcoin-pay-per-comment' ) . '</p>';
    }

    // -----------------------------------------------------------------------
    // Field renderers – General tab
    // -----------------------------------------------------------------------

    public function field_provider(): void {
        $opts    = $this->get_settings();
        $current = $opts['payment_provider'];
        $choices = [
            'coinsnap' => __( 'Coinsnap', 'coinsnap-bitcoin-pay-per-comment' ),
            'btcpay'   => __( 'BTCPay Server', 'coinsnap-bitcoin-pay-per-comment' ),
        ];

        echo '<select name="' . esc_attr( WBPPC_OPTION_KEY . '[payment_provider]' ) . '" id="wbppc_payment_provider" class="wbppc-provider-select">';
        foreach ( $choices as $value => $label ) {
            printf(
                '<option value="%s"%s>%s</option>',
                esc_attr( $value ),
                selected( $current, $value, false ),
                esc_html( $label )
            );
        }
        echo '</select>';
        echo '<p class="description">' . esc_html__( 'Select which payment backend generates invoices.', 'coinsnap-bitcoin-pay-per-comment' ) . '</p>';
    }

    public function field_default_amount(): void {
        $opts  = $this->get_settings();
        $value = (int) $opts['default_amount'];
        printf(
            '<input type="number" name="%s" id="wbppc_default_amount" value="%d" min="1" step="1" class="small-text" />',
            esc_attr( WBPPC_OPTION_KEY . '[default_amount]' ),
            absint( $value )
        );
        echo '<span class="description"> ' . esc_html__( 'sats', 'coinsnap-bitcoin-pay-per-comment' ) . '</span>';
        echo '<p class="description">' . esc_html__( 'Satoshis a reader must pay before their comment is published. Default: 21 sats.', 'coinsnap-bitcoin-pay-per-comment' ) . '</p>';
    }

    public function field_coinsnap_store_id(): void {
        $opts = $this->get_settings();
        printf(
            '<input type="text" name="%s" id="wbppc_coinsnap_store_id" value="%s" class="regular-text" autocomplete="off" />',
            esc_attr( WBPPC_OPTION_KEY . '[coinsnap_store_id]' ),
            esc_attr( $opts['coinsnap_store_id'] )
        );
    }

    public function field_coinsnap_api_key(): void {
        printf(
            '<input type="password" name="%s" id="wbppc_coinsnap_api_key" value="" class="regular-text" autocomplete="new-password" />',
            esc_attr( WBPPC_OPTION_KEY . '[coinsnap_api_key]' )
        );
        echo '<p class="description">' . esc_html__( 'Your Coinsnap API key.', 'coinsnap-bitcoin-pay-per-comment' ) . ' ' . esc_html( $this->saved_key_hint( 'coinsnap_api_key' ) ) . '</p>';
    }

    public function field_btcpay_host(): void {
        $opts = $this->get_settings();
        printf(
            '<input type="url" name="%s" id="wbppc_btcpay_host" value="%s" class="regular-text" placeholder="https://yourbtcpay.example.com" autocomplete="off" />',
            esc_attr( WBPPC_OPTION_KEY . '[btcpay_host]' ),
            esc_attr( $opts['btcpay_host'] )
        );
        echo '<p class="description">' . esc_html__( 'Full URL of your BTCPay Server instance (no trailing slash).', 'coinsnap-bitcoin-pay-per-comment' ) . '</p>';
    }

    public function field_btcpay_store_id(): void {
        $opts = $this->get_settings();
        printf(
            '<input type="text" name="%s" id="wbppc_btcpay_store_id" value="%s" class="regular-text" autocomplete="off" />',
            esc_attr( WBPPC_OPTION_KEY . '[btcpay_store_id]' ),
            esc_attr( $opts['btcpay_store_id'] )
        );
    }

    public function field_btcpay_api_key(): void {
        printf(
            '<input type="password" name="%s" id="wbppc_btcpay_api_key" value="" class="regular-text" autocomplete="new-password" />',
            esc_attr( WBPPC_OPTION_KEY . '[btcpay_api_key]' )
        );
        echo '<p class="description">' . esc_html( $this->saved_key_hint( 'btcpay_api_key' ) ) . '</p>';
    }

    /**
     * A saved API key is never printed. This says that one is saved, with its last four
     * characters, and that an empty field keeps it.
     *
     * @param  string $field 'coinsnap_api_key' or 'btcpay_api_key'.
     * @return string        The hint, or '' when no key is saved.
     */
    private function saved_key_hint( string $field ): string {
        $key = self::saved_key( $field );
        if ( $key !== '' ) {
            return sprintf(
                /* translators: %s: last characters of the saved API key */
                __( 'A key ending in %s is saved. Leave the field empty to keep it.', 'coinsnap-bitcoin-pay-per-comment' ),
                substr( $key, -4 )
            );
        }

        // None saved here, but another Coinsnap plugin on this site has one (see get_settings()).
        $inherited = (string) ( $this->get_settings()[ $field ] ?? '' );
        if ( $inherited !== '' ) {
            return sprintf(
                /* translators: %s: last characters of the API key of another Coinsnap plugin */
                __( 'The key of another Coinsnap plugin on this site (ending in %s) is used when you save with this field empty.', 'coinsnap-bitcoin-pay-per-comment' ),
                substr( $inherited, -4 )
            );
        }

        return '';
    }

    /**
     * A value saved in this plugin's own settings ('' if none), without inheritance.
     *
     * @param  string $field Settings key, e.g. 'coinsnap_api_key'.
     * @return string
     */
    private static function saved_key( string $field ): string {
        $saved = get_option( WBPPC_OPTION_KEY, [] );

        return is_array( $saved ) ? (string) ( $saved[ $field ] ?? '' ) : '';
    }

    // -----------------------------------------------------------------------
    // Post Type Settings tab renderer
    // -----------------------------------------------------------------------

    /**
     * Render the full Post Type Settings tab content.
     *
     * Each public post type gets one row with:
     *   - Enabled checkbox
     *   - Auto-approve checkbox
     *   - Custom confirmation message text input
     *
     * @return void
     */
    private function render_post_types_card(): void {
        $opts       = $this->get_settings();
        $pts        = isset( $opts['post_type_settings'] ) && is_array( $opts['post_type_settings'] )
            ? $opts['post_type_settings']
            : [];
        $def        = PostTypeSettings::type_defaults();
        $post_types = get_post_types( [ 'public' => true ], 'objects' );

        ?>
        <table class="wp-list-table widefat fixed striped wbppc-post-types-table">
            <thead>
                <tr>
                    <th class="column-post-type"><?php esc_html_e( 'Post Type', 'coinsnap-bitcoin-pay-per-comment' ); ?></th>
                    <th class="column-enabled wbppc-center"><?php esc_html_e( 'Require Payment', 'coinsnap-bitcoin-pay-per-comment' ); ?></th>
                    <th class="column-auto-approve wbppc-center"><?php esc_html_e( 'Auto-approve After Payment', 'coinsnap-bitcoin-pay-per-comment' ); ?></th>
                    <th class="column-message"><?php esc_html_e( 'Confirmation Message', 'coinsnap-bitcoin-pay-per-comment' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $post_types as $pt ) : ?>
                    <?php
                    $slug     = $pt->name;
                    $row      = isset( $pts[ $slug ] ) && is_array( $pts[ $slug ] )
                        ? array_merge( $def, $pts[ $slug ] )
                        : $def;
                    $prefix   = WBPPC_OPTION_KEY . '[post_type_settings][' . $slug . ']';
                    ?>
                    <tr>
                        <td class="column-post-type">
                            <strong><?php echo esc_html( $pt->labels->singular_name ); ?></strong>
                            <code class="wbppc-slug"><?php echo esc_html( $slug ); ?></code>
                            <?php if ( $slug === 'product' && class_exists( 'WooCommerce' ) ) : ?>
                                <span class="wbppc-badge wbppc-badge-woo">WooCommerce</span>
                            <?php endif; ?>
                        </td>
                        <td class="column-enabled wbppc-center">
                            <input type="checkbox"
                                   name="<?php echo esc_attr( $prefix . '[enabled]' ); ?>"
                                   value="1"
                                   <?php checked( (bool) $row['enabled'], true ); ?> />
                        </td>
                        <td class="column-auto-approve wbppc-center">
                            <input type="checkbox"
                                   name="<?php echo esc_attr( $prefix . '[auto_approve]' ); ?>"
                                   value="1"
                                   <?php checked( (bool) $row['auto_approve'], true ); ?> />
                        </td>
                        <td class="column-message">
                            <input type="text"
                                   name="<?php echo esc_attr( $prefix . '[confirmation_message]' ); ?>"
                                   value="<?php echo esc_attr( (string) $row['confirmation_message'] ); ?>"
                                   placeholder="<?php esc_attr_e( 'Payment confirmed! Your comment will appear shortly.', 'coinsnap-bitcoin-pay-per-comment' ); ?>"
                                   class="large-text" />
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <p class="description" style="margin-top:10px;">
            <?php esc_html_e( '"Auto-approve" publishes paid comments immediately. When unchecked, the comment stays in the moderation queue for manual review even after payment.', 'coinsnap-bitcoin-pay-per-comment' ); ?><br />
            <?php esc_html_e( 'Leave "Confirmation Message" empty to use the default success text.', 'coinsnap-bitcoin-pay-per-comment' ); ?>
        </p>
        <?php
    }

    // -----------------------------------------------------------------------
    // Sanitization
    // -----------------------------------------------------------------------

    /**
     * Sanitize the full settings array on each form save.
     *
     * Handles both tabs: preserves keys not submitted by the active tab by
     * merging against the current persisted values first.
     *
     * @param  mixed $raw Raw $_POST value (should be an array).
     * @return array<string, mixed> Sanitized settings.
     */
    public function sanitize_settings( $raw ): array {
        if ( ! is_array( $raw ) ) {
            $raw = [];
        }

        $current           = $this->get_settings();
        $allowed_providers = [ 'coinsnap', 'btcpay' ];

        // ── General fields ─────────────────────────────────────────────────
        $provider = sanitize_text_field( (string) ( $raw['payment_provider'] ?? $current['payment_provider'] ) );
        if ( ! in_array( $provider, $allowed_providers, true ) ) {
            add_settings_error(
                self::OPTION_GROUP,
                'invalid_provider',
                esc_html__( 'Invalid payment provider selected.', 'coinsnap-bitcoin-pay-per-comment' )
            );
            $provider = $current['payment_provider'];
        }

        $amount = (int) ( $raw['default_amount'] ?? $current['default_amount'] );
        if ( $amount < 1 ) {
            add_settings_error(
                self::OPTION_GROUP,
                'invalid_amount',
                esc_html__( 'Default amount must be at least 1 sat.', 'coinsnap-bitcoin-pay-per-comment' )
            );
            $amount = $current['default_amount'];
        }

        // ── Post Type Settings ─────────────────────────────────────────────
        $all_public_types = array_keys( get_post_types( [ 'public' => true ] ) );
        $raw_pts          = isset( $raw['post_type_settings'] ) && is_array( $raw['post_type_settings'] )
            ? $raw['post_type_settings']
            : $current['post_type_settings'];

        $post_type_settings = [];
        foreach ( $all_public_types as $slug ) {
            $raw_row     = isset( $raw_pts[ $slug ] ) && is_array( $raw_pts[ $slug ] ) ? $raw_pts[ $slug ] : [];
            $current_row = isset( $current['post_type_settings'][ $slug ] ) && is_array( $current['post_type_settings'][ $slug ] )
                ? $current['post_type_settings'][ $slug ]
                : PostTypeSettings::type_defaults();

            $post_type_settings[ $slug ] = [
                'enabled'              => ! empty( $raw_row['enabled'] ),
                'auto_approve'         => ! empty( $raw_row['auto_approve'] ),
                'confirmation_message' => sanitize_text_field(
                    (string) ( $raw_row['confirmation_message'] ?? $current_row['confirmation_message'] )
                ),
            ];
        }

        // Validate extra notification emails
        $notify_admin_extra = '';
        if ( ! empty( $raw['notify_admin_extra'] ) ) {
            $emails = array_map( 'trim', explode( ',', (string) $raw['notify_admin_extra'] ) );
            $valid  = array_filter( $emails, static fn( $e ) => is_email( $e ) );
            if ( count( $valid ) !== count( $emails ) ) {
                add_settings_error(
                    self::OPTION_GROUP,
                    'invalid_extra_emails',
                    esc_html__( 'One or more extra notification email addresses are invalid and were removed.', 'coinsnap-bitcoin-pay-per-comment' )
                );
            }
            $notify_admin_extra = implode( ', ', $valid );
        }

        // API keys: the form never shows a key, so an empty field keeps the saved one, or takes
        // over the one inherited from another Coinsnap plugin ($current, see get_settings()).
        // A BTCPay key belongs to one server and is not kept when the server URL changes.
        $btcpay_host  = esc_url_raw( (string) ( $raw['btcpay_host'] ?? $current['btcpay_host'] ) );
        $coinsnap_key = sanitize_text_field( (string) ( $raw['coinsnap_api_key'] ?? '' ) );
        if ( $coinsnap_key === '' ) {
            $coinsnap_key = (string) $current['coinsnap_api_key'];
        }
        $btcpay_key = sanitize_text_field( (string) ( $raw['btcpay_api_key'] ?? '' ) );
        if ( $btcpay_key === '' && $btcpay_host === (string) $current['btcpay_host'] ) {
            $btcpay_key = (string) $current['btcpay_api_key'];
        }

        return [
            'payment_provider'    => $provider,
            'default_amount'      => $amount,
            'post_type_settings'  => $post_type_settings,
            'coinsnap_store_id'   => sanitize_text_field( (string) ( $raw['coinsnap_store_id']  ?? $current['coinsnap_store_id'] ) ),
            'coinsnap_api_key'    => $coinsnap_key,
            'coinsnap_api_base'   => esc_url_raw( (string) ( $raw['coinsnap_api_base']          ?? $current['coinsnap_api_base'] ) ),
            'btcpay_host'         => $btcpay_host,
            'btcpay_store_id'     => sanitize_text_field( (string) ( $raw['btcpay_store_id']    ?? $current['btcpay_store_id'] ) ),
            'btcpay_api_key'      => $btcpay_key,
            'notify_admin'        => ! empty( $raw['notify_admin'] ),
            'notify_author'       => ! empty( $raw['notify_author'] ),
            'notify_admin_extra'  => $notify_admin_extra,
            'rate_limit_max'      => max( 1, (int) ( $raw['rate_limit_max']    ?? $current['rate_limit_max'] ) ),
            'rate_limit_window'   => max( 60, (int) ( $raw['rate_limit_window'] ?? $current['rate_limit_window'] ) ),
        ];
    }

    // -----------------------------------------------------------------------
    // Assets
    // -----------------------------------------------------------------------

    /**
     * Output a settings section's fields wrapped in the standard WP <table>.
     */
    private function render_section_fields( string $section ): void {
        echo '<table class="form-table" role="presentation">';
        do_settings_fields( self::MENU_SLUG, $section );
        echo '</table>';
    }

    public function enqueue_assets( string $hook_suffix ): void {
        if ( $hook_suffix !== 'toplevel_page_' . self::MENU_SLUG ) {
            return;
        }

        // Vendor shared UI (card layout, provider toggle, connection badge, BTCPay wizard), from
        // the running copy of the core, which may be bundled by another Coinsnap plugin.
        $core = coinsnap_core_active();
        wp_register_style(
            'coinsnap-core-admin',
            $core['url'] . 'assets/css/admin.css',
            [],
            $core['version']
        );
        wp_register_script(
            'coinsnap-core-admin',
            $core['url'] . 'assets/js/admin.js',
            [ 'jquery' ],
            $core['version'],
            true
        );
        wp_localize_script( 'coinsnap-core-admin', 'CoinsnapCoreAdmin', [
            'option_key'        => WBPPC_OPTION_KEY,
            'ajax_url'          => admin_url( 'admin-ajax.php' ),
            'nonce'             => wp_create_nonce( 'coinsnap-ajax-nonce' ),
            'connection_action' => 'wbppc_connection_handler',
            'btcpay_action'     => 'wbppc_btcpay_url_handler',
            'webhook_action'    => 'wbppc_reregister_webhook',
        ] );
        wp_enqueue_style( 'coinsnap-core-admin' );
        wp_enqueue_script( 'coinsnap-core-admin' );

        // Plugin-specific supplemental styles (post type table, badges, etc.).
        wp_enqueue_style(
            'wbppc-admin',
            WBPPC_PLUGIN_URL . 'assets/css/admin.css',
            [ 'coinsnap-core-admin' ],
            WBPPC_VERSION
        );
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    /**
     * Default values for the full settings array.
     *
     * post_type_settings is intentionally sparse here (only 'post' enabled by
     * default). Additional types are added with their defaults in
     * sanitize_settings() when they first appear in the form submission.
     *
     * @return array<string, mixed>
     */
    public function defaults(): array {
        return [
            'payment_provider'   => 'coinsnap',
            'default_amount'     => 21,
            'post_type_settings' => [
                'post' => [
                    'enabled'              => true,
                    'auto_approve'         => true,
                    'confirmation_message' => '',
                ],
            ],
            'coinsnap_store_id'  => '',
            'coinsnap_api_key'   => '',
            'coinsnap_api_base'  => '',
            'btcpay_host'        => '',
            'btcpay_store_id'    => '',
            'btcpay_api_key'     => '',
            'notify_admin'       => true,
            'notify_author'      => false,
            'notify_admin_extra' => '',
            'rate_limit_max'     => 5,
            'rate_limit_window'  => 600,
        ];
    }

    /**
     * Return current settings merged with defaults (never returns false/null).
     *
     * If the site admin has not yet entered credentials, we transparently inherit
     * them from any sibling Coinsnap plugin that is already configured, so the
     * user doesn't have to type them twice. An inherited API key is never printed:
     * the page names it by its last characters and saving with the field empty
     * takes it over (see saved_key_hint() and sanitize_settings()).
     *
     * @return array<string, mixed>
     */
    private function get_settings(): array {
        $saved = get_option( WBPPC_OPTION_KEY, [] );
        if ( ! is_array( $saved ) ) {
            $saved = [];
        }

        $merged = array_merge( $this->defaults(), $saved );

        // If credentials are missing, try to inherit from a sibling plugin.
        $needs_coinsnap = empty( $merged['coinsnap_store_id'] ) || empty( $merged['coinsnap_api_key'] );
        $needs_btcpay   = empty( $merged['btcpay_host'] ) || empty( $merged['btcpay_api_key'] ) || empty( $merged['btcpay_store_id'] );

        if ( $needs_coinsnap || $needs_btcpay ) {
            $sibling = self::find_sibling_credentials();
            if ( $needs_coinsnap ) {
                if ( ! empty( $sibling['coinsnap_store_id'] ) ) {
                    $merged['coinsnap_store_id'] = $sibling['coinsnap_store_id'];
                }
                if ( ! empty( $sibling['coinsnap_api_key'] ) ) {
                    $merged['coinsnap_api_key'] = $sibling['coinsnap_api_key'];
                }
            }
            if ( $needs_btcpay ) {
                if ( ! empty( $sibling['btcpay_host'] ) ) {
                    $merged['btcpay_host'] = $sibling['btcpay_host'];
                }
                if ( ! empty( $sibling['btcpay_api_key'] ) ) {
                    $merged['btcpay_api_key'] = $sibling['btcpay_api_key'];
                }
                if ( ! empty( $sibling['btcpay_store_id'] ) ) {
                    $merged['btcpay_store_id'] = $sibling['btcpay_store_id'];
                }
            }
        }

        return $merged;
    }

    /**
     * Scan known sibling Coinsnap plugin options and return the first set of
     * payment credentials found.
     *
     * Supports two storage formats used by other Coinsnap plugins:
     *   1. Array option (booking form, invoice form, donation): one serialized
     *      array stored under a single option key.
     *   2. Flat options (WooCommerce plugin): individual get_option() keys.
     *
     * @return array{
     *   coinsnap_store_id: string,
     *   coinsnap_api_key: string,
     *   btcpay_host: string,
     *   btcpay_api_key: string,
     *   btcpay_store_id: string,
     * }
     */
    private static function find_sibling_credentials(): array {
        $empty = [
            'coinsnap_store_id' => '',
            'coinsnap_api_key'  => '',
            'btcpay_host'       => '',
            'btcpay_api_key'    => '',
            'btcpay_store_id'   => '',
        ];

        // ── 1. Array-style options (coinsnap-core-based plugins) ─────────
        $array_option_keys = [
            'coinsnapbbf_settings',               // Booking Form
            'bif_settings',                       // Invoice Form
            'coinsnap_bitcoin_donation_options',  // Donation
        ];

        foreach ( $array_option_keys as $option_key ) {
            $data = get_option( $option_key, [] );
            if ( ! is_array( $data ) || empty( $data ) ) {
                continue;
            }

            $candidate = [
                'coinsnap_store_id' => (string) ( $data['coinsnap_store_id'] ?? '' ),
                'coinsnap_api_key'  => (string) ( $data['coinsnap_api_key']  ?? '' ),
                'btcpay_host'       => (string) ( $data['btcpay_host']       ?? '' ),
                'btcpay_api_key'    => (string) ( $data['btcpay_api_key']    ?? '' ),
                'btcpay_store_id'   => (string) ( $data['btcpay_store_id']   ?? '' ),
            ];

            if ( ! empty( $candidate['coinsnap_store_id'] ) || ! empty( $candidate['btcpay_host'] ) ) {
                return $candidate;
            }
        }

        // ── 2. Flat options (WooCommerce plugin) ─────────────────────────
        $cs_key   = (string) get_option( 'coinsnap_api_key', '' );
        $cs_store = (string) get_option( 'coinsnap_store_id', '' );
        $bp_host  = (string) get_option( 'btcpay_server_url', '' );
        $bp_key   = (string) get_option( 'btcpay_api_key', '' );
        $bp_store = (string) get_option( 'btcpay_store_id', '' );

        if ( ! empty( $cs_key ) || ! empty( $bp_host ) ) {
            return [
                'coinsnap_store_id' => $cs_store,
                'coinsnap_api_key'  => $cs_key,
                'btcpay_host'       => $bp_host,
                'btcpay_api_key'    => $bp_key,
                'btcpay_store_id'   => $bp_store,
            ];
        }

        return $empty;
    }
}
