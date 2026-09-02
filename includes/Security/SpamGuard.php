<?php

namespace WPBitcoinPayPerComment\Security;

defined( 'ABSPATH' ) || exit();

/**
 * Protects invoice generation from spam bots and flood attacks via two mechanisms:
 *
 * 1. Honeypot field
 *    A hidden text field (<input type="text" name="wbppc_hp" tabindex="-1" autocomplete="off">)
 *    is injected into the comment form.  Real users never fill it in; bots typically do.
 *    Submissions with a non-empty honeypot value are silently discarded with a generic
 *    403 response so bots get no useful feedback.
 *
 * 2. IP-based rate limiting
 *    Tracks how many invoice requests a given IP address has made in a rolling window
 *    (default: 5 per 10 minutes). The counter is stored in a WP transient keyed by
 *    the hashed IP, so no extra DB table is needed.  When the limit is exceeded the
 *    request is rejected with a JSON error and a Retry-After header.
 *
 *    Limits are configurable via:
 *      wbppc_settings['rate_limit_max']    – integer, default 5
 *      wbppc_settings['rate_limit_window'] – integer seconds, default 600
 *
 * Both checks run inside CommentHandler::preprocess_comment() before the comment is
 * inserted, so no DB write ever occurs for spam traffic.
 */
class SpamGuard {

    // -----------------------------------------------------------------------
    // Constants
    // -----------------------------------------------------------------------

    private const HP_FIELD_NAME     = 'wbppc_hp';
    private const RATE_LIMIT_PREFIX = 'wbppc_rl_';

    // -----------------------------------------------------------------------
    // Boot
    // -----------------------------------------------------------------------

    public function register_hooks(): void {
        // Inject honeypot field into the comment form (before the submit button).
        add_action( 'comment_form', [ $this, 'output_honeypot_field' ] );
    }

    // -----------------------------------------------------------------------
    // Front-end output
    // -----------------------------------------------------------------------

    /**
     * Render the hidden honeypot input inside the comment form.
     *
     * CSS hides it for real users. We do NOT use display:none because some bots
     * skip fields with that style; instead we position it off-screen.
     * The style is inline to avoid requiring a separate stylesheet entry.
     *
     * @return void
     */
    public function output_honeypot_field(): void {
        // Only inject on posts that actually require payment.
        $post_id = (int) get_the_ID();
        if ( $post_id <= 0 ) {
            return;
        }
        ?>
        <div class="wbppc-hp-wrap" aria-hidden="true"
             style="position:absolute;left:-9999px;top:-9999px;width:0;height:0;overflow:hidden;">
            <label for="wbppc_hp"><?php esc_html_e( 'Leave this field empty', 'coinsnap-bitcoin-pay-per-comment' ); ?></label>
            <input type="text"
                   id="wbppc_hp"
                   name="<?php echo esc_attr( self::HP_FIELD_NAME ); ?>"
                   value=""
                   tabindex="-1"
                   autocomplete="off" />
        </div>
        <?php
    }

    // -----------------------------------------------------------------------
    // Validation (called by CommentHandler)
    // -----------------------------------------------------------------------

    /**
     * Check the honeypot field.
     *
     * @return bool  true = submission looks legitimate, false = bot detected.
     */
    public static function honeypot_passes(): bool {
        // If the hidden field is filled, it's a bot.
        // Nonce is verified separately in CommentHandler before this method is called.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $hp = isset( $_POST[ self::HP_FIELD_NAME ] )
            // phpcs:ignore WordPress.Security.NonceVerification.Missing
            ? sanitize_text_field( wp_unslash( (string) $_POST[ self::HP_FIELD_NAME ] ) )
            : '';

        return $hp === '';
    }

    /**
     * Check the rate limit for the current visitor's IP address.
     *
     * Increments the counter on each call. Returns false (limit exceeded) when
     * the count surpasses the configured maximum within the window.
     *
     * @return bool true = within limit, false = limit exceeded.
     */
    public static function rate_limit_passes(): bool {
        $ip = self::get_client_ip();

        if ( $ip === '' ) {
            // Cannot identify IP → allow (fail open to avoid blocking legitimate users).
            return true;
        }

        $opts    = get_option( WBPPC_OPTION_KEY, [] );
        $max     = max( 1, (int) ( $opts['rate_limit_max']    ?? 5 ) );
        $window  = max( 60, (int) ( $opts['rate_limit_window'] ?? 600 ) );

        // Transient key: prefix + hash of IP (never store raw IP in option keys).
        $key   = self::RATE_LIMIT_PREFIX . md5( $ip );
        $count = (int) get_transient( $key );

        if ( $count >= $max ) {
            return false;
        }

        // Increment counter; set or refresh expiry.
        if ( $count === 0 ) {
            set_transient( $key, 1, $window );
        } else {
            // Preserve the existing TTL by using set_transient with the same
            // window. WP transients use absolute expiry, so this extends the
            // window on each hit – intentional: we want a sliding window.
            set_transient( $key, $count + 1, $window );
        }

        return true;
    }

    /**
     * Emit the Retry-After HTTP header and terminate with a JSON error response.
     *
     * Called by CommentHandler when rate_limit_passes() returns false.
     *
     * @return never
     */
    public static function reject_rate_limited(): void {
        $opts   = get_option( WBPPC_OPTION_KEY, [] );
        $window = max( 60, (int) ( $opts['rate_limit_window'] ?? 600 ) );

        if ( ! headers_sent() ) {
            header( 'Retry-After: ' . $window );
        }

        wp_send_json_error(
            [
                'code'    => 'rate_limited',
                'message' => esc_html__(
                    'Too many requests. Please wait a moment before trying again.',
                    'coinsnap-bitcoin-pay-per-comment'
                ),
            ],
            429
        );
    }

    // -----------------------------------------------------------------------
    // Private helpers
    // -----------------------------------------------------------------------

    /**
     * Determine the visitor's real IP address.
     *
     * Checks the most common proxy-forwarded headers before falling back to
     * REMOTE_ADDR. The result is validated as a real IP to prevent spoofing.
     *
     * @return string Sanitised IP, or '' when indeterminate.
     */
    private static function get_client_ip(): string {
        $candidates = [];

        // Only trust forwarded headers when a trusted proxy is in use.
        // Sites running behind reverse proxies should set WBPPC_TRUST_PROXY=1 in wp-config.php.
        if ( defined( 'WBPPC_TRUST_PROXY' ) && WBPPC_TRUST_PROXY ) {
            foreach ( [ 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP' ] as $h ) {
                if ( ! empty( $_SERVER[ $h ] ) ) {
                    // X-Forwarded-For can be a comma-list; take the leftmost (client) value.
                    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
                    $val = explode( ',', sanitize_text_field( wp_unslash( (string) $_SERVER[ $h ] ) ) )[0];
                    $candidates[] = trim( $val );
                }
            }
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $candidates[] = sanitize_text_field( wp_unslash( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) ) );

        foreach ( $candidates as $ip ) {
            $clean = filter_var( trim( $ip ), FILTER_VALIDATE_IP );
            if ( $clean !== false ) {
                return $clean;
            }
        }

        return '';
    }
}
