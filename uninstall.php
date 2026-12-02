<?php
/**
 * Uninstall script for Coinsnap Comment Payments with Bitcoin.
 *
 * WordPress calls this file when the plugin is deleted from the admin.
 * Removes the custom database table and all plugin options.
 */

// Bail if uninstall is not being called from WordPress.
defined( 'WP_UNINSTALL_PLUGIN' ) || exit();

// Bring in the plugin constants (WBPPC_OPTION_KEY, etc.) without bootstrapping
// the full plugin — WP_UNINSTALL_PLUGIN prevents any hooks from firing.
if ( ! defined( 'WBPPC_OPTION_KEY' ) ) {
    define( 'WBPPC_OPTION_KEY', 'wbppc_settings' );
}
if ( ! defined( 'WBPPC_TABLE_PAYMENTS' ) ) {
    define( 'WBPPC_TABLE_PAYMENTS', 'comment_payments' );
}

global $wpdb;

// Drop the payments table.
$wbppc_table = $wpdb->prefix . 'comment_payments';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall script must perform a schema change directly; caching is irrelevant here.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wbppc_table ) );

// Remove all plugin options.
$wbppc_options = [
    'wbppc_db_version',
    WBPPC_OPTION_KEY,    // single serialised settings array
    'wbppc_webhook',
    'wbppc_webhook_error',
    'wbppc_invoice_error',
];

foreach ( $wbppc_options as $wbppc_option ) {
    delete_option( $wbppc_option );
}
