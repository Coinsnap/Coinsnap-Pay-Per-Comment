<?php

namespace WPBitcoinPayPerComment;

defined( 'ABSPATH' ) || exit();

/**
 * Fired on plugin activation.
 *
 * Creates the custom database table and seeds default options.
 */
class Activator {

    /**
     * Run activation routines.
     *
     * @return void
     */
    public static function activate(): void {
        self::create_tables();
        self::seed_defaults();
        flush_rewrite_rules();
    }

    // -----------------------------------------------------------------------
    // Private helpers
    // -----------------------------------------------------------------------

    /**
     * Create or upgrade the wp_comment_payments table.
     *
     * Uses dbDelta so it is safe to call on every update.
     *
     * Schema
     * ------
     * id          – auto-increment primary key
     * comment_id  – FK to wp_comments.comment_ID (0 while invoice is pending)
     * invoice_id  – invoice identifier returned by the payment provider
     * amount      – amount in satoshis
     * status      – pending | paid | expired | failed
     * provider    – coinsnap | btcpay
     * created_at  – UTC timestamp when the record was inserted
     * updated_at  – UTC timestamp of the last status change
     *
     * @return void
     */
    private static function create_tables(): void {
        global $wpdb;

        $table   = $wpdb->prefix . WBPPC_TABLE_PAYMENTS;
        $charset = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table} (
            id          BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            comment_id  BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            invoice_id  VARCHAR(255)        NOT NULL DEFAULT '',
            amount      BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            status      VARCHAR(20)         NOT NULL DEFAULT 'pending',
            provider    VARCHAR(20)         NOT NULL DEFAULT 'coinsnap',
            created_at  DATETIME            NOT NULL DEFAULT '0000-00-00 00:00:00',
            updated_at  DATETIME            NOT NULL DEFAULT '0000-00-00 00:00:00',
            PRIMARY KEY  (id),
            KEY idx_comment_id (comment_id),
            KEY idx_invoice_id (invoice_id(191)),
            KEY idx_status     (status)
        ) {$charset};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );

        // Store the current DB schema version for future migrations.
        update_option( 'wbppc_db_version', WBPPC_VERSION );
    }

    /**
     * Seed option defaults only if they have not been set before.
     *
     * All settings live in a single serialised array under WBPPC_OPTION_KEY.
     * Field names match what the vendor CoinsnapCore providers expect.
     *
     * @return void
     */
    private static function seed_defaults(): void {
        if ( false === get_option( WBPPC_OPTION_KEY ) ) {
            add_option( WBPPC_OPTION_KEY, [
                'payment_provider'   => 'coinsnap',
                'default_amount'     => 21,
                'post_type_settings' => [
                    'post' => [
                        'enabled'              => true,
                        'auto_approve'         => true,
                        'confirmation_message' => '',
                    ],
                    'page' => [
                        'enabled'              => false,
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
            ] );
        }
    }
}
