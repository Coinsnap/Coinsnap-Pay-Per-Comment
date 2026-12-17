<?php
/**
 * Plugin Name:     Coinsnap Comment Payments with Bitcoin
 * Plugin URI:      https://coinsnap.io/modules/bitcoin-pay-per-comment/
 * Description:     Require a Bitcoin/Lightning micropayment before a comment is published. Supports Coinsnap and BTCPay Server.
 * Author:          Coinsnap
 * Author URI:      https://coinsnap.io/
 * Text Domain:        coinsnap-bitcoin-pay-per-comment
 * Domain Path:     /languages
 * Version:         1.0.1
 * Requires PHP:    7.4
 * Requires at least: 6.2
 * License:         GPL2
 * License URI:     https://www.gnu.org/licenses/gpl-2.0.html
 */

defined( 'ABSPATH' ) || exit();

// ---------------------------------------------------------------------------
// Constants
// ---------------------------------------------------------------------------
if ( ! defined( 'WBPPC_VERSION' ) )       { define( 'WBPPC_VERSION',       '1.0.1' ); }
// Coinsnap's code for this plugin: names it as the source of a payment ("Pay Per Comment (WP)").
if ( ! defined( 'WBPPC_REFERRAL_CODE' ) ) { define( 'WBPPC_REFERRAL_CODE', 'D2S27Z' ); }
if ( ! defined( 'WBPPC_PLUGIN_FILE' ) )   { define( 'WBPPC_PLUGIN_FILE',   __FILE__ ); }
if ( ! defined( 'WBPPC_PLUGIN_DIR' ) )    { define( 'WBPPC_PLUGIN_DIR',    plugin_dir_path( __FILE__ ) ); }
if ( ! defined( 'WBPPC_PLUGIN_URL' ) )    { define( 'WBPPC_PLUGIN_URL',    plugin_dir_url( __FILE__ ) ); }
if ( ! defined( 'WBPPC_PLUGIN_BASENAME' ) ) { define( 'WBPPC_PLUGIN_BASENAME', plugin_basename( __FILE__ ) ); }
if ( ! defined( 'WBPPC_TABLE_PAYMENTS' ) ) { define( 'WBPPC_TABLE_PAYMENTS', 'comment_payments' ); }
if ( ! defined( 'WBPPC_OPTION_KEY' ) )    { define( 'WBPPC_OPTION_KEY',    'wbppc_settings' ); }
if ( ! defined( 'WBPPC_REST_NAMESPACE' ) ) { define( 'WBPPC_REST_NAMESPACE', 'wbppc/v1' ); }
if ( ! defined( 'WBPPC_MIN_PHP' ) )       { define( 'WBPPC_MIN_PHP',       '7.4' ); }

// Add Settings link to plugin entry in Plugins list
add_filter(
    'plugin_action_links_' . WBPPC_PLUGIN_BASENAME,
    function ( $links ) {
        $settings_url = admin_url( 'options-general.php?page=wbppc-settings' );
        $settings_link = '<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'coinsnap-bitcoin-pay-per-comment' ) . '</a>';
        array_unshift( $links, $settings_link );
        return $links;
    }
);

// ---------------------------------------------------------------------------
// Shared vendor library (CoinsnapCore namespace + providers)
// ---------------------------------------------------------------------------
// Installed with Composer (coinsnap/coinsnap-core) and committed in vendor/. Only the core's own
// bootstrap is included, never Composer's autoloader: when several plugins bundle the core, the
// bootstrap runs the newest copy. Core classes and coinsnap_core_*() are used on plugins_loaded or
// later only, so that every plugin has registered its copy before the choice is made.
require_once WBPPC_PLUGIN_DIR . 'vendor/coinsnap/coinsnap-core/coinsnap-core.php';

/**
 * Whether the running copy of the shared core can take payments.
 *
 * Only one copy of the core runs per site: the newest copy bundled by the active Coinsnap plugins,
 * unless another plugin used an older copy before this one could register (the core then shows
 * administrators a notice naming that plugin). A copy older than 1.1.0 believes the webhook body,
 * so with it no invoice is created, no webhook is accepted and the status poll asks nothing
 * (see WPBitcoinPayPerComment\Plugin::core_ok()).
 * Call on plugins_loaded or later only: coinsnap_core_usable() fixes the running copy.
 *
 * @return bool
 */
function wbppc_core_ok(): bool {
    return function_exists( 'coinsnap_core_usable' )
        && coinsnap_core_usable()
        && method_exists( '\\CoinsnapCore\\Rest\\WebhookHelper', 'check_request' );
}

// ---------------------------------------------------------------------------
// Autoloader (WPBitcoinPayPerComment namespace)
// ---------------------------------------------------------------------------
spl_autoload_register( function ( string $class ): void {
    $prefix = 'WPBitcoinPayPerComment\\';
    $base   = WBPPC_PLUGIN_DIR . 'includes/';

    if ( strncmp( $prefix, $class, strlen( $prefix ) ) !== 0 ) {
        return;
    }

    $relative = substr( $class, strlen( $prefix ) );
    $file     = $base . str_replace( '\\', '/', $relative ) . '.php';

    if ( file_exists( $file ) ) {
        require $file;
    }
} );

// ---------------------------------------------------------------------------
// Activation / Deactivation hooks (run before Plugin class is initialised)
// ---------------------------------------------------------------------------
register_activation_hook(
    __FILE__,
    [ 'WPBitcoinPayPerComment\\Activator', 'activate' ]
);

register_deactivation_hook(
    __FILE__,
    [ 'WPBitcoinPayPerComment\\Deactivator', 'deactivate' ]
);

// ---------------------------------------------------------------------------
// Bootstrap
// ---------------------------------------------------------------------------
add_action( 'plugins_loaded', function (): void {
    if ( version_compare( PHP_VERSION, WBPPC_MIN_PHP, '<' ) ) {
        add_action( 'admin_notices', function (): void {
            printf(
                '<div class="notice notice-error"><p>%s</p></div>',
                esc_html(
                    sprintf(
                        /* translators: 1: required PHP version, 2: current PHP version */
                        __( 'Coinsnap Comment Payments with Bitcoin requires PHP %1$s or higher. Your server is running PHP %2$s.', 'coinsnap-bitcoin-pay-per-comment' ),
                        WBPPC_MIN_PHP,
                        PHP_VERSION
                    )
                )
            );
        } );
        return;
    }

    \WPBitcoinPayPerComment\Plugin::instance();
} );
