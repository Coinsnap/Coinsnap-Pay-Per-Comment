<?php
/**
 * No unpaid comments through the REST API.
 * Run: php tests/rest-comment-test.php
 *
 * POST /wp/v2/comments does not run the hooks that hold a comment for payment. On content that
 * requires payment such a comment is refused, except for users who moderate comments; content
 * that does not require payment is untouched.
 */
require __DIR__ . '/bootstrap.php';

t_configure();
$GLOBALS['t_posts'][2] = 'page'; // payment is not required for pages
$insert = function ( $post_id ) {
	return apply_filters( 'rest_pre_insert_comment', array( 'comment_post_ID' => $post_id, 'comment_content' => 'free?' ), new WP_REST_Request() );
};

$GLOBALS['t_caps'] = array( 'read' );
$r                 = $insert( 1 );
t_ok( 'a subscriber commenting through the REST API where payment is required: refused', $r instanceof WP_Error && 'wbppc_payment_required' === $r->get_error_code() && 403 === $r->get_error_data()['status'] );
t_ok( '... where no payment is required: untouched', is_array( $insert( 2 ) ) );
t_ok( '... on an unknown post: untouched', is_array( $insert( 99 ) ) );

$GLOBALS['t_caps'] = array( 'read', 'moderate_comments' );
t_ok( 'a user who moderates comments is let through', is_array( $insert( 1 ) ) );

$GLOBALS['t_caps'] = array( 'read' );
$earlier           = new WP_Error( 'rest_comment_content_invalid', 'Invalid comment content.' );
t_ok( 'an error from an earlier filter is passed on', $earlier === apply_filters( 'rest_pre_insert_comment', $earlier, new WP_REST_Request() ) );

t_done();
