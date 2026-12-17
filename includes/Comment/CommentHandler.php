<?php

namespace WPBitcoinPayPerComment\Comment;

use WP_Comment;
use WPBitcoinPayPerComment\Admin\InvoiceNotice;
use WPBitcoinPayPerComment\Payment\PaymentRepository;
use WPBitcoinPayPerComment\Plugin;
use WPBitcoinPayPerComment\Security\SpamGuard;
use WPBitcoinPayPerComment\Settings\PostTypeSettings;

defined( 'ABSPATH' ) || exit();

/**
 * Intercepts WordPress comment submissions that require a Lightning payment.
 *
 * Flow
 * ----
 * 1. output_nonce_field()       – adds a WBPPC nonce hidden field to the comment form.
 * 2. preprocess_comment()       – verifies the nonce, sanitizes comment data, and sets
 *                                 the static $payment_required flag when needed.
 * 3. hold_for_payment()         – forces comment_approved = 0 (hold) via pre_comment_approved.
 * 4. send_invoice_response()    – after the comment is inserted, creates a Lightning invoice
 *                                 via coinsnap-core, persists a payment record, and exits
 *                                 with a JSON payload instead of the normal redirect.
 */
class CommentHandler {

    /**
     * Whether the current in-flight comment requires a Lightning payment.
     *
     * Static so it can carry state across the separate filter/action callbacks
     * that WordPress calls sequentially during a single request.
     */
    private static bool $payment_required = false;

    // -----------------------------------------------------------------------
    // Boot
    // -----------------------------------------------------------------------

    public function register_hooks(): void {
        // Inject nonce field into the comment form (front-end only).
        add_action( 'comment_form', [ $this, 'output_nonce_field' ] );

        // Sanitize data and detect payment requirement before DB insertion.
        add_filter( 'preprocess_comment', [ $this, 'preprocess_comment' ] );

        // Force 'hold' status on the comment when payment is required.
        add_filter( 'pre_comment_approved', [ $this, 'hold_for_payment' ], 10, 2 );

        // Intercept the post-insertion redirect and return a JSON invoice instead.
        add_filter( 'comment_post_redirect', [ $this, 'send_invoice_response' ], 10, 2 );

        // The REST API creates comments without the hooks above: no unpaid comments that way.
        add_filter( 'rest_pre_insert_comment', [ $this, 'refuse_unpaid_rest_comment' ], 10, 2 );
    }

    // -----------------------------------------------------------------------
    // Hook callbacks
    // -----------------------------------------------------------------------

    /**
     * Output a hidden nonce field inside the comment form.
     *
     * Only added when the current post type requires payment, to avoid
     * injecting unnecessary nonces on posts that don't use WBPPC.
     *
     * @return void
     */
    public function output_nonce_field(): void {
        $post_id = (int) get_the_ID();

        if ( $post_id <= 0 || ! $this->is_payment_required_for_post( $post_id ) ) {
            return;
        }

        wp_nonce_field( 'wbppc_comment_' . $post_id, 'wbppc_nonce' );
    }

    /**
     * `preprocess_comment` filter.
     *
     * Runs before the comment is inserted into the database.
     * Responsibilities:
     *  - Sanitize all free-text comment fields.
     *  - Skip logic when running from wp-admin (manual insertion).
     *  - Verify the WBPPC nonce when the post type requires payment.
     *  - Set self::$payment_required so the later filters can act.
     *
     * @param  array $comment_data Raw comment data assembled by WordPress.
     * @return array               Sanitized comment data.
     */
    public function preprocess_comment( array $comment_data ): array {
        // Back-end (admin) comment insertions skip payment logic.
        if ( is_admin() ) {
            return $comment_data;
        }

        // Sanitize all free-text fields first, regardless of payment requirement.
        $comment_data = $this->sanitize_comment_data( $comment_data );

        $post_id = (int) ( $comment_data['comment_post_ID'] ?? 0 );

        if ( $post_id <= 0 || ! $this->is_payment_required_for_post( $post_id ) ) {
            return $comment_data;
        }

        // Honeypot check — bots that fill in the hidden field are rejected silently.
        if ( ! SpamGuard::honeypot_passes() ) {
            wp_die(
                esc_html__( 'Submission rejected. Please refresh the page and try again.', 'coinsnap-bitcoin-pay-per-comment' ),
                esc_html__( 'Submission Error', 'coinsnap-bitcoin-pay-per-comment' ),
                [ 'response' => 403, 'back_link' => true ]
            );
        }

        // Rate limit check — too many invoice requests from this IP.
        if ( ! SpamGuard::rate_limit_passes() ) {
            SpamGuard::reject_rate_limited();
        }

        // Verify WBPPC nonce – access $_POST directly since WordPress doesn't
        // include our custom field in $comment_data.
        $raw_nonce = isset( $_POST['wbppc_nonce'] )
            ? sanitize_text_field( wp_unslash( (string) $_POST['wbppc_nonce'] ) )
            : '';

        if ( ! wp_verify_nonce( $raw_nonce, 'wbppc_comment_' . $post_id ) ) {
            wp_die(
                esc_html__(
                    'Security check failed. Please refresh the page and try again.',
                    'coinsnap-bitcoin-pay-per-comment'
                ),
                esc_html__( 'Security Error', 'coinsnap-bitcoin-pay-per-comment' ),
                [ 'response' => 403, 'back_link' => true ]
            );
        }

        // Flag that this comment needs a Lightning payment before approval.
        self::$payment_required = true;

        return $comment_data;
    }

    /**
     * `rest_pre_insert_comment` filter.
     *
     * POST /wp/v2/comments inserts a comment without `preprocess_comment` and without the
     * redirect this plugin turns into an invoice, so a logged-in user could comment on content
     * that requires payment without paying. Such a comment is refused; the comment form is the
     * way to pay. Users who moderate comments can publish any comment anyway and are let through,
     * like replies written in wp-admin.
     *
     * @param  array|\WP_Error $prepared_comment Comment data prepared by the REST controller.
     * @param  mixed           $request          The REST request (unused).
     * @return array|\WP_Error
     */
    public function refuse_unpaid_rest_comment( $prepared_comment, $request = null ) {
        if ( ! is_array( $prepared_comment ) ) {
            return $prepared_comment;
        }

        $post_id = (int) ( $prepared_comment['comment_post_ID'] ?? 0 );

        if ( $post_id <= 0 || ! $this->is_payment_required_for_post( $post_id ) || current_user_can( 'moderate_comments' ) ) {
            return $prepared_comment;
        }

        return new \WP_Error(
            'wbppc_payment_required',
            __( 'Comments here require a payment. Please use the comment form on the page.', 'coinsnap-bitcoin-pay-per-comment' ),
            [ 'status' => 403 ]
        );
    }

    /**
     * `pre_comment_approved` filter.
     *
     * Forces the comment into moderation hold (status = 0 / "hold") so it
     * is not visible until payment is confirmed.
     *
     * @param  int|string $approved     Current approval value computed by WordPress.
     * @param  array      $comment_data Comment data array.
     * @return int|string               '0' (hold) when payment is required; unchanged otherwise.
     */
    public function hold_for_payment( $approved, array $comment_data ) {
        if ( self::$payment_required ) {
            return '0'; // hold / pending moderation
        }

        return $approved;
    }

    /**
     * What the invoice is for, in words: the post the comment is on.
     *
     * @param  int $post_id Post the comment belongs to.
     * @return string
     */
    private function invoice_description( int $post_id ): string {
        $title = trim( wp_strip_all_tags( (string) get_the_title( $post_id ) ) );

        return '' !== $title
            /* translators: %s: post title */
            ? sprintf( __( 'Comment on: %s', 'coinsnap-bitcoin-pay-per-comment' ), $title )
            : __( 'Paid comment', 'coinsnap-bitcoin-pay-per-comment' );
    }

    /**
     * The standard invoice fields (BTCPay/Coinsnap names) the payment server's dashboard shows:
     * which post and page the comment is on and which plugin sent the invoice. The library adds
     * orderId, orderNumber, buyerName, customerName, buyerEmail and itemDesc, and leaves out empty
     * values. The comment's text is not sent.
     *
     * @param  int $comment_id  Comment ID.
     * @param  int $post_id     Post the comment belongs to.
     * @param  int $amount_sats Price of the comment in satoshis.
     * @return array
     */
    private function standard_metadata( int $comment_id, int $post_id, int $amount_sats ): array {
        $title = trim( wp_strip_all_tags( (string) get_the_title( $post_id ) ) );
        $url   = (string) get_permalink( $post_id );

        return [
            'type'          => 'Pay per Comment',
            'commentId'     => (string) $comment_id,
            'postId'        => (string) $post_id,
            'postTitle'     => $title,
            'itemCode'      => 'comment-post-' . $post_id,
            'lineItems'     => [
                [
                    'name'     => $this->invoice_description( $post_id ),
                    'sku'      => 'comment-post-' . $post_id,
                    'quantity' => 1,
                    'price'    => $amount_sats,
                    'total'    => $amount_sats,
                    'currency' => 'SATS',
                ],
            ],
            'pageUrl'       => $url,
            'platform'      => 'wordpress',
            'plugin'        => 'coinsnap-bitcoin-pay-per-comment',
            'pluginVersion' => defined( 'WBPPC_VERSION' ) ? WBPPC_VERSION : '',
            'language'      => (string) get_locale(),
        ];
    }

    /**
     * `comment_post_redirect` filter.
     *
     * Intercepts the redirect that WordPress sends after `wp_new_comment()`.
     * When payment is required:
     *  1. Creates a Lightning invoice via the configured provider.
     *  2. Persists a payment record to wp_comment_payments.
     *  3. Calls wp_send_json_success() — which outputs JSON + exits — so the
     *     browser redirect never happens.
     *
     * On error the held comment is deleted and a JSON error is returned.
     *
     * @param  string     $location Redirect URL that WordPress would use.
     * @param  WP_Comment $comment  Newly inserted comment object.
     * @return string               Never actually returned; wp_send_json_* exits.
     */
    public function send_invoice_response( string $location, WP_Comment $comment ): string {
        if ( ! self::$payment_required ) {
            return $location;
        }

        $comment_id = (int) $comment->comment_ID;
        $post_id    = (int) $comment->comment_post_ID;

        try {
            $opts        = get_option( WBPPC_OPTION_KEY, [] );
            $amount_sats = max( 1, (int) ( $opts['default_amount'] ?? 21 ) );
            $slug        = sanitize_key( (string) ( $opts['payment_provider'] ?? 'coinsnap' ) );

            if ( ! Plugin::core_ok() ) {
                // An older Coinsnap library is loaded: it reads the amount in other units.
                throw new PaymentUnavailable(
                    esc_html__(
                        'The payment provider returned an incomplete invoice response.',
                        'coinsnap-bitcoin-pay-per-comment'
                    )
                );
            }

            $provider = Plugin::instance()->get_provider();

            // The library sends SATS as whole satoshis (only fiat amounts are in minor units).
            $invoice = $provider->create_invoice(
                $post_id,
                $amount_sats,
                'SATS',
                [
                    'order_id'    => 'comment-' . $comment_id,
                    'name'        => sanitize_text_field( (string) $comment->comment_author ),
                    'email'       => sanitize_email( (string) $comment->comment_author_email ),
                    'description' => $this->invoice_description( $post_id ),
                    'metadata'    => [ 'comment_id' => $comment_id ] + $this->standard_metadata( $comment_id, $post_id, $amount_sats ),
                ]
            );

            if ( empty( $invoice['invoice_id'] ) || empty( $invoice['payment_url'] ) ) {
                // Keep the payment server's reason for the administrator; the visitor gets the
                // general message below.
                if ( ( $invoice['error'] ?? '' ) === 'invoice_refused' ) {
                    InvoiceNotice::remember( (int) ( $invoice['status'] ?? 0 ), (string) ( $invoice['message'] ?? '' ) );
                } else {
                    InvoiceNotice::remember( 0, '' );
                }

                throw new PaymentUnavailable(
                    esc_html__(
                        'The payment provider returned an incomplete invoice response.',
                        'coinsnap-bitcoin-pay-per-comment'
                    )
                );
            }

            // Persist the payment record.
            $row_id = PaymentRepository::insert( [
                'comment_id' => $comment_id,
                'invoice_id' => $invoice['invoice_id'],
                'amount'     => $amount_sats,
                'status'     => 'pending',
                'provider'   => $slug,
            ] );

            if ( $row_id === 0 ) {
                throw new PaymentUnavailable(
                    esc_html__( 'Could not save the payment record. Please try again.', 'coinsnap-bitcoin-pay-per-comment' )
                );
            }

            InvoiceNotice::forget();

            wp_send_json_success( [
                'comment_id'  => $comment_id,
                'invoice_id'  => $invoice['invoice_id'],
                'payment_url' => $invoice['payment_url'],
                'amount_sats' => $amount_sats,
                'message'     => esc_html__(
                    'Please complete the Lightning payment to publish your comment.',
                    'coinsnap-bitcoin-pay-per-comment'
                ),
            ] );

        } catch ( \Throwable $e ) {
            // Clean up the held comment so the user can try again cleanly.
            wp_delete_comment( $comment_id, true );

            // Only this plugin's own messages reach the visitor; anything else that was thrown
            // (it may name files, hosts or settings) is replaced by a general one.
            $message = $e instanceof PaymentUnavailable
                ? $e->getMessage()
                : __( 'An unexpected error occurred. Please try again.', 'coinsnap-bitcoin-pay-per-comment' );

            wp_send_json_error(
                [ 'message' => esc_html( $message ) ],
                500
            );
        }

        // Unreachable – wp_send_json_* calls wp_die() – but satisfies the
        // filter return type requirement.
        return $location;
    }

    // -----------------------------------------------------------------------
    // Private helpers
    // -----------------------------------------------------------------------

    /**
     * Determine whether a Lightning payment is required for the given post.
     *
     * Reads the `enabled_post_types` key from the plugin settings array.
     * Defaults to `['post']` if the setting has never been saved.
     *
     * @param  int  $post_id WordPress post ID.
     * @return bool
     */
    private function is_payment_required_for_post( int $post_id ): bool {
        $post = get_post( $post_id );

        if ( ! $post ) {
            return false;
        }

        return PostTypeSettings::is_required( $post_id );
    }

    /**
     * Sanitize all free-text fields in the WordPress comment data array.
     *
     * `comment_content` is filtered with wp_kses_post() to allow safe HTML
     * while stripping anything potentially dangerous. All other string fields
     * use sanitize_text_field() or the appropriate stricter variant.
     *
     * @param  array $data Raw comment data assembled by WordPress.
     * @return array       Sanitized comment data.
     */
    private function sanitize_comment_data( array $data ): array {
        $text_fields = [
            'comment_author',
            'comment_author_IP',
            'comment_agent',
        ];

        foreach ( $text_fields as $field ) {
            if ( isset( $data[ $field ] ) ) {
                $data[ $field ] = sanitize_text_field( (string) $data[ $field ] );
            }
        }

        if ( isset( $data['comment_author_email'] ) ) {
            $data['comment_author_email'] = sanitize_email( (string) $data['comment_author_email'] );
        }

        if ( isset( $data['comment_author_url'] ) ) {
            $data['comment_author_url'] = esc_url_raw( (string) $data['comment_author_url'] );
        }

        if ( isset( $data['comment_content'] ) ) {
            // Allow the same HTML subset WordPress allows in post content.
            $data['comment_content'] = wp_kses_post( (string) $data['comment_content'] );
        }

        return $data;
    }
}
