<?php

namespace WPBitcoinPayPerComment\Notification;

defined( 'ABSPATH' ) || exit();

/**
 * Sends email notifications when a Lightning payment is confirmed.
 *
 * Two notifications are dispatched (independently, each gated by its own flag):
 *
 *   1. Admin notification  – sent to get_option('admin_email') when any paid
 *                            comment is confirmed, regardless of auto-approve.
 *
 *   2. Author confirmation – sent to the comment author's address (if non-empty)
 *                            to acknowledge that payment was received. Useful for
 *                            authors waiting to know their comment will appear.
 *
 * All settings live in the WBPPC_OPTION_KEY array:
 *   notify_admin          – bool (default true)
 *   notify_author         – bool (default false)
 *   notify_admin_extra    – string  extra To: addresses, comma-separated (optional)
 *
 * wp_mail() is used so site-wide SMTP plugins (WP Mail SMTP etc.) transparently apply.
 */
class Mailer {

    // -----------------------------------------------------------------------
    // Boot
    // -----------------------------------------------------------------------

    public function register_hooks(): void {
        add_action( 'wbppc_payment_confirmed', [ self::class, 'on_payment_confirmed' ], 10, 2 );
    }

    // -----------------------------------------------------------------------
    // Public handler
    // -----------------------------------------------------------------------

    /**
     * Dispatch notifications after a payment is confirmed.
     *
     * Fired by WebhookProcessor after the comment status has been updated.
     *
     * @param  int        $comment_id  WordPress comment ID.
     * @param  \WP_Comment $comment     Full comment object.
     * @return void
     */
    public static function on_payment_confirmed( int $comment_id, \WP_Comment $comment ): void {
        $opts = get_option( WBPPC_OPTION_KEY, [] );

        $notify_admin  = isset( $opts['notify_admin'] )  ? (bool) $opts['notify_admin']  : true;
        $notify_author = isset( $opts['notify_author'] ) ? (bool) $opts['notify_author'] : false;

        if ( $notify_admin ) {
            self::send_admin_notification( $comment, $opts );
        }

        if ( $notify_author ) {
            self::send_author_confirmation( $comment );
        }
    }

    // -----------------------------------------------------------------------
    // Private mailers
    // -----------------------------------------------------------------------

    /**
     * Notify the site administrator (and any extra recipients) of a new paid comment.
     *
     * @param  \WP_Comment      $comment  Confirmed comment object.
     * @param  array<string, mixed> $opts Plugin settings array.
     * @return void
     */
    private static function send_admin_notification( \WP_Comment $comment, array $opts ): void {
        $post    = get_post( (int) $comment->comment_post_ID );
        $post_title = $post ? get_the_title( $post ) : __( '(unknown post)', 'coinsnap-bitcoin-pay-per-comment' );
        $post_url   = $post ? get_permalink( $post ) : '';

        // Build recipient list: admin email + any extras configured in settings.
        $to = [ (string) get_option( 'admin_email', '' ) ];

        $extra_raw = (string) ( $opts['notify_admin_extra'] ?? '' );
        foreach ( explode( ',', $extra_raw ) as $addr ) {
            $addr = sanitize_email( trim( $addr ) );
            if ( $addr !== '' ) {
                $to[] = $addr;
            }
        }

        $to = array_filter( array_unique( $to ) );
        if ( empty( $to ) ) {
            return;
        }

        $site_name = wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );

        $subject = sprintf(
            // translators: %s: site name
            __( '[%s] New paid comment awaiting review', 'coinsnap-bitcoin-pay-per-comment' ),
            $site_name
        );

        $comment_url  = admin_url( 'comment.php?action=editcomment&c=' . (int) $comment->comment_ID );
        $approve_url  = admin_url(
            sprintf(
                'comment.php?action=approvecomment&c=%d&_wpnonce=%s',
                (int) $comment->comment_ID,
                wp_create_nonce( 'approve-comment_' . (int) $comment->comment_ID )
            )
        );

        /* translators: do not translate variable names */
        $body = sprintf(
            // translators: 1: author name, 2: post title, 3: comment excerpt, 4: edit URL, 5: approve URL, 6: post URL
            __( "A Lightning payment has been confirmed for a new comment.\n\nAuthor : %1\$s\nPost   : %2\$s\nExcerpt: %3\$s\n\nEdit comment  : %4\$s\nQuick approve : %5\$s\nView post     : %6\$s\n", 'coinsnap-bitcoin-pay-per-comment' ),
            sanitize_text_field( (string) $comment->comment_author ),
            esc_html( $post_title ),
            wp_trim_words( wp_strip_all_tags( (string) $comment->comment_content ), 20, '…' ),
            esc_url( $comment_url ),
            esc_url( $approve_url ),
            esc_url( $post_url )
        );

        $headers = [
            'Content-Type: text/plain; charset=UTF-8',
            'From: ' . $site_name . ' <' . (string) get_option( 'admin_email', '' ) . '>',
        ];

        wp_mail( array_values( $to ), $subject, $body, $headers );
    }

    /**
     * Send a payment-received confirmation to the comment author.
     *
     * Skipped when the author has no email address (e.g. anonymous/no-email forms).
     *
     * @param  \WP_Comment $comment Confirmed comment object.
     * @return void
     */
    private static function send_author_confirmation( \WP_Comment $comment ): void {
        $author_email = sanitize_email( (string) $comment->comment_author_email );

        if ( $author_email === '' ) {
            return;
        }

        $post       = get_post( (int) $comment->comment_post_ID );
        $post_title = $post ? get_the_title( $post ) : '';
        $post_url   = $post ? get_permalink( $post ) . '#comment-' . (int) $comment->comment_ID : '';
        $site_name  = wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );

        $subject = sprintf(
            // translators: %s: site name
            __( '[%s] Your comment payment was received', 'coinsnap-bitcoin-pay-per-comment' ),
            $site_name
        );

        // translators: 1: author first name, 2: post title, 3: comment URL, 4: site name
        $body = sprintf(
            __( "Hi %1\$s,\n\nYour Lightning payment was confirmed and your comment on \"%2\$s\" has been received.\n\nView it here: %3\$s\n\nThank you,\n%4\$s", 'coinsnap-bitcoin-pay-per-comment' ),
            sanitize_text_field( (string) $comment->comment_author ),
            esc_html( $post_title ),
            esc_url( $post_url ),
            esc_html( $site_name )
        );

        $headers = [
            'Content-Type: text/plain; charset=UTF-8',
            'From: ' . $site_name . ' <' . (string) get_option( 'admin_email', '' ) . '>',
        ];

        wp_mail( $author_email, $subject, $body, $headers );
    }
}
