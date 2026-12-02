<?php

namespace WPBitcoinPayPerComment\Payment;

defined( 'ABSPATH' ) || exit();

/**
 * Data-access layer for the wp_comment_payments table.
 *
 * All public methods are static to keep call-sites terse; the table name is
 * derived from the WBPPC_TABLE_PAYMENTS constant (never from user input).
 */
class PaymentRepository {

    // -----------------------------------------------------------------------
    // Allowed status values
    // -----------------------------------------------------------------------

    public const STATUSES = [ 'pending', 'paid', 'expired', 'failed' ];

    // -----------------------------------------------------------------------
    // Write operations
    // -----------------------------------------------------------------------

    /**
     * Insert a new payment record.
     *
     * @param array{
     *     comment_id: int,
     *     invoice_id: string,
     *     amount:     int,
     *     status:     string,
     *     provider:   string
     * } $data
     * @return int Inserted row ID, or 0 on failure.
     */
    public static function insert( array $data ): int {
        global $wpdb;

        $now = current_time( 'mysql', true ); // UTC

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $result = $wpdb->insert(
            self::table(),
            [
                'comment_id' => (int) ( $data['comment_id'] ?? 0 ),
                'invoice_id' => sanitize_text_field( (string) ( $data['invoice_id'] ?? '' ) ),
                'amount'     => (int) ( $data['amount'] ?? 0 ),
                'status'     => self::safe_status( (string) ( $data['status'] ?? 'pending' ) ),
                'provider'   => sanitize_key( (string) ( $data['provider'] ?? 'coinsnap' ) ),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [ '%d', '%s', '%d', '%s', '%s', '%s', '%s' ]
        );

        return $result ? (int) $wpdb->insert_id : 0;
    }

    /**
     * Update the status of a payment record identified by invoice ID.
     *
     * @param  string $invoice_id Provider invoice identifier.
     * @param  string $status     One of: pending | paid | expired | failed.
     * @return bool   True on success, false on failure.
     */
    public static function update_status( string $invoice_id, string $status ): bool {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $result = $wpdb->update(
            self::table(),
            [
                'status'     => self::safe_status( $status ),
                'updated_at' => current_time( 'mysql', true ),
            ],
            [ 'invoice_id' => sanitize_text_field( $invoice_id ) ],
            [ '%s', '%s' ],
            [ '%s' ]
        );

        return $result !== false;
    }

    /**
     * Mark an invoice as paid and return the associated comment ID.
     *
     * Updates the DB record status to 'paid' without touching the comment's
     * approval state — callers decide whether to auto-approve based on settings.
     *
     * @param  string   $invoice_id Provider invoice identifier.
     * @return int|null Comment ID on success, null if invoice not found.
     */
    public static function mark_paid( string $invoice_id ): ?int {
        $record = self::get_by_invoice_id( $invoice_id );

        if ( ! $record ) {
            return null;
        }

        self::update_status( $invoice_id, 'paid' );

        return (int) $record['comment_id'];
    }

    /**
     * Mark an invoice paid, once.
     *
     * Only a payment that is not paid yet becomes paid: one that is waiting, or one that
     * expired or failed and was paid late. The database does the check, so of two webhooks (or a
     * webhook and a status poll) arriving at the same moment only one gets through. Act on the
     * payment (publish, notify) only when this returns true, and call it only after the payment
     * server confirmed the invoice.
     *
     * @param  string $invoice_id Provider invoice identifier.
     * @return bool   True only for the call that changed the payment to paid.
     */
    public static function mark_paid_once( string $invoice_id ): bool {
        global $wpdb;

        if ( $invoice_id === '' ) {
            return false;
        }

        $table = esc_sql( self::table() );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $changed = $wpdb->query(
            $wpdb->prepare(
                "UPDATE %i SET status = 'paid', updated_at = %s WHERE invoice_id = %s AND status IN ('pending', 'expired', 'failed')",
                $table,
                current_time( 'mysql', true ),
                sanitize_text_field( $invoice_id )
            )
        );

        return 1 === $changed;
    }

    /**
     * Close a payment that is still waiting as expired or failed. A paid payment never changes.
     *
     * @param  string $invoice_id Provider invoice identifier.
     * @param  string $status     'expired' or 'failed'.
     * @return void
     */
    public static function close_pending( string $invoice_id, string $status ): void {
        global $wpdb;

        if ( ! in_array( $status, [ 'expired', 'failed' ], true ) ) {
            return;
        }

        $table = esc_sql( self::table() );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query(
            $wpdb->prepare(
                "UPDATE %i SET status = %s, updated_at = %s WHERE invoice_id = %s AND status = 'pending'",
                $table,
                $status,
                current_time( 'mysql', true ),
                sanitize_text_field( $invoice_id )
            )
        );
    }

    /**
     * Approve the associated WordPress comment once the invoice is paid.
     *
     * Sets `comment_approved = 1` and updates our payment record to 'paid'.
     *
     * @param  string $invoice_id Provider invoice identifier.
     * @return bool
     */
    public static function approve_comment_for_invoice( string $invoice_id ): bool {
        $record = self::get_by_invoice_id( $invoice_id );

        if ( ! $record ) {
            return false;
        }

        self::update_status( $invoice_id, 'paid' );

        $comment_id = (int) $record['comment_id'];

        if ( $comment_id > 0 ) {
            wp_set_comment_status( $comment_id, 'approve' );
        }

        return true;
    }

    // -----------------------------------------------------------------------
    // Read operations
    // -----------------------------------------------------------------------

    /**
     * Fetch a payment record by invoice ID.
     *
     * @param  string     $invoice_id Provider invoice identifier.
     * @return array|null Row as associative array, or null if not found.
     */
    public static function get_by_invoice_id( string $invoice_id ): ?array {
        global $wpdb;

        $table = esc_sql( self::table() );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $row = $wpdb->get_row(
            $wpdb->prepare( 'SELECT * FROM %i WHERE invoice_id = %s LIMIT 1', $table, sanitize_text_field( $invoice_id ) ),
            ARRAY_A
        );

        return is_array( $row ) ? $row : null;
    }

    /**
     * Fetch a payment record by WordPress comment ID.
     *
     * @param  int        $comment_id WordPress comment ID.
     * @return array|null Row as associative array, or null if not found.
     */
    public static function get_by_comment_id( int $comment_id ): ?array {
        global $wpdb;

        $table = esc_sql( self::table() );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $row = $wpdb->get_row(
            $wpdb->prepare( 'SELECT * FROM %i WHERE comment_id = %d LIMIT 1', $table, $comment_id ),
            ARRAY_A
        );

        return is_array( $row ) ? $row : null;
    }

    /**
     * Payments still waiting for their invoice to be paid, created at or after the given time.
     *
     * @param  string $since_utc MySQL datetime (UTC).
     * @return array<int, array<string, mixed>>
     */
    public static function pending_since( string $since_utc ): array {
        global $wpdb;

        $table = esc_sql( self::table() );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results(
            $wpdb->prepare( "SELECT invoice_id, amount FROM %i WHERE status = 'pending' AND created_at >= %s", $table, $since_utc ),
            ARRAY_A
        );

        return is_array( $rows ) ? $rows : [];
    }

    // -----------------------------------------------------------------------
    // Private helpers
    // -----------------------------------------------------------------------

    /**
     * Return the full table name (prefix + suffix).
     *
     * @return string
     */
    private static function table(): string {
        global $wpdb;
        return $wpdb->prefix . WBPPC_TABLE_PAYMENTS;
    }

    /**
     * Return a validated status string, falling back to 'failed' for unknowns.
     *
     * @param  string $status Raw status value.
     * @return string
     */
    private static function safe_status( string $status ): string {
        return in_array( $status, self::STATUSES, true ) ? $status : 'failed';
    }
}
