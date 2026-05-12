<?php

namespace WPBitcoinPayPerComment;

defined( 'ABSPATH' ) || exit();

/**
 * Fired on plugin deactivation.
 *
 * Intentionally does NOT drop the database table or remove options so that
 * payment history is preserved across deactivation/reactivation cycles.
 * Table and options are only removed on full uninstall (uninstall.php).
 */
class Deactivator {

    /**
     * Run deactivation routines.
     *
     * @return void
     */
    public static function deactivate(): void {
        flush_rewrite_rules();
    }
}
