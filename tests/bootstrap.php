<?php
/**
 * Shared set-up for the standalone tests: a minimal WordPress (options, hooks, comments, HTTP,
 * a database on SQLite) and the plugin loaded on top of it. Nothing leaves the machine: every
 * HTTP request is answered by the test's own t_route() table, anything else is an error.
 *
 * Not a test itself. Each test file starts with: require __DIR__ . '/bootstrap.php';
 */
if ( PHP_SAPI !== 'cli' ) {
	exit;
}
error_reporting( -1 );
ini_set( 'display_errors', '1' );

define( 'ABSPATH', sys_get_temp_dir() . '/wbppc-test-wp/' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'EP_ROOT', 64 );
// A test constant, so the upgrade step can be run whatever version the plugin file declares.
define( 'WBPPC_VERSION', '9.9.9' );
define( 'WBPPC_TEST_UPLOADS', sys_get_temp_dir() . '/wbppc-test-uploads-' . getmypid() );

$GLOBALS['t_fail']     = 0;
$GLOBALS['t_opts']     = array();
$GLOBALS['t_trans']    = array();
$GLOBALS['t_hooks']    = array();
$GLOBALS['t_routes']   = array();
$GLOBALS['t_http']     = array();
$GLOBALS['t_http_log'] = array();
$GLOBALS['t_comments'] = array();
$GLOBALS['t_posts']    = array();
$GLOBALS['t_caps']     = array();
$GLOBALS['t_is_admin'] = false;
$GLOBALS['t_mail']     = array();
$GLOBALS['t_exit']     = null;
$GLOBALS['t_post_types'] = array( 'post' => 'post', 'page' => 'page' );

function t_ok( $name, $cond ) {
	echo ( $cond ? 'PASS ' : 'FAIL ' ) . $name . "\n";
	$GLOBALS['t_fail'] += $cond ? 0 : 1;
}
function t_done() {
	echo ( $GLOBALS['t_fail'] ? "\n" . $GLOBALS['t_fail'] . " FAILED\n" : "\nALL PASSED\n" );
	exit( $GLOBALS['t_fail'] ? 1 : 0 );
}

/** Thrown by the stubs of functions that end the request in WordPress (wp_send_json_*, wp_die). */
class T_Exit extends Exception {
	public $payload;
	public $status;
	public function __construct( $payload, $status ) {
		parent::__construct( 'exit' );
		$this->payload = $payload;
		$this->status  = $status;
	}
}

// ---------- options, transients ----------
function get_option( $k, $d = false ) {
	return array_key_exists( $k, $GLOBALS['t_opts'] ) ? $GLOBALS['t_opts'][ $k ] : $d;
}
function update_option( $k, $v, $a = null ) {
	$GLOBALS['t_opts'][ $k ] = $v;
	return true;
}
function add_option( $k, $v ) {
	if ( ! array_key_exists( $k, $GLOBALS['t_opts'] ) ) {
		$GLOBALS['t_opts'][ $k ] = $v;
	}
	return true;
}
function delete_option( $k ) {
	unset( $GLOBALS['t_opts'][ $k ] );
	return true;
}
function get_transient( $k ) {
	return $GLOBALS['t_trans'][ $k ] ?? false;
}
function set_transient( $k, $v, $e = 0 ) {
	$GLOBALS['t_trans'][ $k ] = $v;
	return true;
}
function delete_transient( $k ) {
	unset( $GLOBALS['t_trans'][ $k ] );
	return true;
}

// ---------- hooks ----------
function add_action( $tag, $cb, $prio = 10, $args = 1 ) {
	$GLOBALS['t_hooks'][ $tag ][] = array( $cb, $args );
	return true;
}
function add_filter( $tag, $cb, $prio = 10, $args = 1 ) {
	return add_action( $tag, $cb, $prio, $args );
}
function do_action( $tag, ...$a ) {
	foreach ( $GLOBALS['t_hooks'][ $tag ] ?? array() as $h ) {
		call_user_func_array( $h[0], array_slice( $a, 0, $h[1] ) );
	}
}
function apply_filters( $tag, $value, ...$a ) {
	foreach ( $GLOBALS['t_hooks'][ $tag ] ?? array() as $h ) {
		$value = call_user_func_array( $h[0], array_slice( array_merge( array( $value ), $a ), 0, $h[1] ) );
	}
	return $value;
}
function register_activation_hook( ...$a ) {}
function register_deactivation_hook( ...$a ) {}
function register_rest_route( $ns, $route, $args ) {
	$GLOBALS['t_routes'][ $ns . $route ] = $args;
}
function register_setting( ...$a ) {}
function add_settings_section( ...$a ) {}
function add_settings_field( ...$a ) {}
function add_settings_error( ...$a ) {
	$GLOBALS['t_settings_errors'][] = $a;
}
function add_options_page( ...$a ) {}
function _doing_it_wrong( ...$a ) {
	$GLOBALS['t_doing_wrong'] = ( $GLOBALS['t_doing_wrong'] ?? 0 ) + 1;
}

// ---------- strings ----------
function __( $s, $d = null ) {
	return $s;
}
function esc_html__( $s, $d = null ) {
	return htmlspecialchars( $s, ENT_QUOTES );
}
function esc_attr__( $s, $d = null ) {
	return htmlspecialchars( $s, ENT_QUOTES );
}
function esc_html_e( $s, $d = null ) {
	echo htmlspecialchars( $s, ENT_QUOTES );
}
function esc_attr_e( $s, $d = null ) {
	echo htmlspecialchars( $s, ENT_QUOTES );
}
function esc_html( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES );
}
function esc_attr( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES );
}
function esc_url( $s ) {
	return (string) $s;
}
function esc_url_raw( $s ) {
	return trim( (string) $s );
}
function sanitize_url( $s ) {
	return trim( (string) $s );
}
function esc_sql( $s ) {
	return $s;
}
function sanitize_text_field( $s ) {
	return trim( (string) preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $s ) ) );
}
function wp_strip_all_tags( $s ) {
	return trim( strip_tags( (string) $s ) );
}
function sanitize_key( $s ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) );
}
function sanitize_email( $s ) {
	return filter_var( trim( (string) $s ), FILTER_VALIDATE_EMAIL ) ? trim( (string) $s ) : '';
}
function is_email( $s ) {
	return (bool) filter_var( trim( (string) $s ), FILTER_VALIDATE_EMAIL );
}
function wp_unslash( $s ) {
	return $s;
}
function wp_json_encode( $v ) {
	return json_encode( $v );
}
function wp_kses_post( $s ) {
	return $s;
}
function absint( $n ) {
	return abs( (int) $n );
}
function checked( $a, $b = true, $echo = true ) {
	$r = ( (string) $a === (string) $b ) ? " checked='checked'" : '';
	if ( $echo ) {
		echo $r;
	}
	return $r;
}
function selected( $a, $b = true, $echo = true ) {
	return '';
}
function wp_specialchars_decode( $s ) {
	return $s;
}
function wp_trim_words( $s ) {
	return $s;
}

// ---------- site, users ----------
function plugin_dir_path( $f ) {
	return dirname( $f ) . '/';
}
function plugin_dir_url( $f ) {
	return 'https://site.test/wp-content/plugins/' . basename( dirname( $f ) ) . '/';
}
function plugin_basename( $f ) {
	return basename( dirname( $f ) ) . '/' . basename( $f );
}
function get_home_url() {
	return 'https://site.test';
}
function home_url( $p = '' ) {
	return 'https://site.test/' . ltrim( $p, '/' );
}
function site_url( $p = '' ) {
	return 'https://site.test/' . ltrim( $p, '/' );
}
function admin_url( $p = '' ) {
	return 'https://site.test/wp-admin/' . ltrim( $p, '/' );
}
function rest_url( $p = '' ) {
	return 'https://site.test/wp-json/' . ltrim( $p, '/' );
}
function is_admin() {
	return $GLOBALS['t_is_admin'];
}
function current_user_can( $cap, ...$a ) {
	return in_array( $cap, $GLOBALS['t_caps'], true );
}
function wp_verify_nonce( $nonce, $action ) {
	return 'nonce-' . $action === $nonce;
}
function wp_create_nonce( $action ) {
	return 'nonce-' . $action;
}
function wp_nonce_field( ...$a ) {}
function settings_fields( ...$a ) {}
function settings_errors( ...$a ) {}
function submit_button( ...$a ) {}
function get_post_types( $args = array(), $output = 'names' ) {
	if ( 'objects' === $output ) {
		$out = array();
		foreach ( $GLOBALS['t_post_types'] as $slug ) {
			$out[ $slug ] = (object) array( 'name' => $slug, 'labels' => (object) array( 'singular_name' => ucfirst( $slug ) ) );
		}
		return $out;
	}
	return $GLOBALS['t_post_types'];
}
function flush_rewrite_rules() {}
function current_time( $f, $gmt = false ) {
	return gmdate( 'Y-m-d H:i:s' );
}
function wp_upload_dir() {
	return array( 'basedir' => WBPPC_TEST_UPLOADS, 'baseurl' => 'https://site.test/wp-content/uploads' );
}
function wp_mkdir_p( $d ) {
	return is_dir( $d ) || mkdir( $d, 0777, true );
}
function wp_hash( $s ) {
	return hash_hmac( 'md5', $s, 'site-salt' );
}
function wp_generate_password( $n = 12 ) {
	return substr( bin2hex( random_bytes( $n ) ), 0, $n );
}
function wp_mail( ...$a ) {
	$GLOBALS['t_mail'][] = $a;
	return true;
}
function wp_date( $format, $ts = null ) {
	return gmdate( 'Y-m-d H:i', (int) $ts );
}
function get_the_title( $p ) {
	return 'Post';
}
// In WordPress these end the request. Here the first one is remembered in $GLOBALS['t_exit'] and
// thrown; code that catches it and carries on does nothing more (see wp_delete_comment()).
function t_exit( $payload, $status ) {
	if ( null === $GLOBALS['t_exit'] ) {
		$GLOBALS['t_exit'] = new T_Exit( $payload, $status );
	}
	throw $GLOBALS['t_exit'];
}
function wp_send_json_success( $data = null, $status = 200 ) {
	t_exit( array( 'success' => true, 'data' => $data ), $status );
}
function wp_send_json_error( $data = null, $status = 200 ) {
	t_exit( array( 'success' => false, 'data' => $data ), $status );
}
function wp_die( $message = '', $title = '', $args = array() ) {
	t_exit( $message, is_array( $args ) ? ( $args['response'] ?? 500 ) : 500 );
}

// ---------- posts, comments ----------
class WP_Comment {
	public $comment_ID;
	public $comment_post_ID;
	public $comment_approved = '0';
	public $comment_author = 'Visitor';
	public $comment_author_email = 'visitor@example.test';
	public $comment_content = 'Hello';
}
function t_comment( $id, $post_id = 1, $approved = '0' ) {
	$c                  = new WP_Comment();
	$c->comment_ID      = (string) $id;
	$c->comment_post_ID = (string) $post_id;
	$c->comment_approved = $approved;
	$GLOBALS['t_comments'][ $id ] = $c;
	return $c;
}
function get_comment( $id, $output = null ) {
	$c = $GLOBALS['t_comments'][ (int) $id ] ?? null;
	return ( $c && ARRAY_A === $output ) ? get_object_vars( $c ) : $c;
}
function get_comment_field( $field, $id ) {
	$c = get_comment( $id );
	return $c ? $c->$field : '';
}
function wp_set_comment_status( $id, $status ) {
	$map = array( 'approve' => '1', 'hold' => '0', 'spam' => 'spam', 'trash' => 'trash' );
	if ( isset( $GLOBALS['t_comments'][ (int) $id ] ) ) {
		$GLOBALS['t_comments'][ (int) $id ]->comment_approved = $map[ $status ] ?? $status;
		return true;
	}
	return false;
}
function wp_delete_comment( $id, $force = false ) {
	if ( null !== $GLOBALS['t_exit'] ) {
		return false; // the request already ended
	}
	unset( $GLOBALS['t_comments'][ (int) $id ] );
	return true;
}
function get_post( $id ) {
	return isset( $GLOBALS['t_posts'][ (int) $id ] ) ? (object) array( 'ID' => (int) $id, 'post_type' => $GLOBALS['t_posts'][ (int) $id ] ) : null;
}
function get_post_type( $id ) {
	return $GLOBALS['t_posts'][ (int) $id ] ?? false;
}
function get_permalink( $id ) {
	return 'https://site.test/?p=' . (int) ( is_object( $id ) ? $id->ID : $id );
}

// ---------- HTTP: answered only from the test's route table ----------
class WP_Error {
	public $code;
	public $message;
	public $data;
	public function __construct( $code = '', $message = '', $data = null ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}
	public function get_error_code() {
		return $this->code;
	}
	public function get_error_message() {
		return $this->message;
	}
	public function get_error_data() {
		return $this->data;
	}
}
function is_wp_error( $x ) {
	return $x instanceof WP_Error;
}
/** Answer requests whose "METHOD url" contains $match with ( $code, $body ), a callable, or 'down'. */
function t_route( $match, $answer ) {
	array_unshift( $GLOBALS['t_http'], array( $match, $answer ) );
}
function t_resp( $code, $body ) {
	return array( 'code' => $code, 'body' => is_string( $body ) ? $body : json_encode( $body ) );
}
function wp_remote_request( $url, $args = array() ) {
	$line                    = strtoupper( $args['method'] ?? 'GET' ) . ' ' . $url;
	$GLOBALS['t_http_log'][] = array( 'line' => $line, 'body' => isset( $args['body'] ) ? json_decode( (string) $args['body'], true ) : null );
	foreach ( $GLOBALS['t_http'] as $route ) {
		if ( false !== strpos( $line, $route[0] ) ) {
			$answer = is_callable( $route[1] ) ? call_user_func( $route[1], $url, $args ) : $route[1];
			return 'down' === $answer ? new WP_Error( 'http_request_failed', 'cURL error 28' ) : $answer;
		}
	}
	return new WP_Error( 'http_request_failed', 'not routed by the test: ' . $line );
}
function wp_remote_get( $url, $args = array() ) {
	return wp_remote_request( $url, array_merge( $args, array( 'method' => 'GET' ) ) );
}
function wp_remote_post( $url, $args = array() ) {
	return wp_remote_request( $url, array_merge( $args, array( 'method' => 'POST' ) ) );
}
function wp_remote_retrieve_response_code( $r ) {
	return is_array( $r ) ? ( $r['code'] ?? 0 ) : '';
}
function wp_remote_retrieve_body( $r ) {
	return is_array( $r ) ? ( $r['body'] ?? '' ) : '';
}
function t_requests( $match ) {
	return array_values( array_filter( $GLOBALS['t_http_log'], function ( $r ) use ( $match ) {
		return false !== strpos( $r['line'], $match );
	} ) );
}

// ---------- REST ----------
class WP_REST_Request {
	private $body;
	private $headers = array();
	private $params  = array();
	public function __construct( $body = '', $headers = array(), $params = array() ) {
		$this->body = $body;
		foreach ( $headers as $k => $v ) {
			$this->headers[ strtolower( $k ) ] = $v;
		}
		$this->params = $params;
	}
	public function get_body() {
		return $this->body;
	}
	public function get_header( $k ) {
		return $this->headers[ strtolower( $k ) ] ?? null;
	}
	public function get_param( $k ) {
		return $this->params[ $k ] ?? null;
	}
}
class WP_REST_Response {
	public $data;
	public $status;
	public function __construct( $data = null, $status = 200 ) {
		$this->data   = $data;
		$this->status = $status;
	}
}

// ---------- database: wpdb on SQLite, so the SQL really runs ----------
class T_Wpdb {
	public $prefix    = 'wp_';
	public $insert_id = 0;
	public $last_error = '';
	private $pdo;
	public function __construct() {
		$this->pdo = new PDO( 'sqlite::memory:' );
		$this->pdo->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );
		$this->pdo->exec(
			"CREATE TABLE wp_comment_payments (
				id INTEGER PRIMARY KEY AUTOINCREMENT, comment_id INTEGER NOT NULL DEFAULT 0, invoice_id TEXT NOT NULL DEFAULT '',
				amount INTEGER NOT NULL DEFAULT 0, status TEXT NOT NULL DEFAULT 'pending', provider TEXT NOT NULL DEFAULT 'coinsnap',
				created_at TEXT NOT NULL DEFAULT '', updated_at TEXT NOT NULL DEFAULT '' )"
		);
	}
	public function get_charset_collate() {
		return '';
	}
	public function prepare( $sql, ...$args ) {
		if ( isset( $args[0] ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$i = 0;
		return preg_replace_callback( '/%[sdi]/', function ( $m ) use ( &$i, $args ) {
			$v = $args[ $i++ ];
			if ( '%d' === $m[0] ) {
				return (string) (int) $v;
			}
			if ( '%i' === $m[0] ) {
				return '"' . str_replace( '"', '""', (string) $v ) . '"';
			}
			return $this->pdo->quote( (string) $v );
		}, $sql );
	}
	private function run( $sql ) {
		$this->last_error = '';
		// MySQL's SHOW TABLES LIKE 'name'.
		if ( preg_match( "/^SHOW TABLES LIKE '(.+)'$/", $sql, $m ) ) {
			$sql = "SELECT name FROM sqlite_master WHERE type = 'table' AND name = " . $this->pdo->quote( $m[1] );
		}
		try {
			return $this->pdo->query( $sql );
		} catch ( PDOException $e ) {
			$this->last_error = $e->getMessage();
			return false;
		}
	}
	public function query( $sql ) {
		$st = $this->run( $sql );
		return $st ? $st->rowCount() : false;
	}
	public function get_row( $sql, $output = null ) {
		$st  = $this->run( $sql );
		$row = $st ? $st->fetch( PDO::FETCH_ASSOC ) : false;
		return $row ? $row : null;
	}
	public function get_results( $sql, $output = null ) {
		$st = $this->run( $sql );
		return $st ? $st->fetchAll( PDO::FETCH_ASSOC ) : array();
	}
	public function get_var( $sql ) {
		$st  = $this->run( $sql );
		$row = $st ? $st->fetch( PDO::FETCH_NUM ) : false;
		return $row ? $row[0] : null;
	}
	public function insert( $table, $data, $format = null ) {
		$cols = implode( ',', array_keys( $data ) );
		$vals = implode( ',', array_map( array( $this->pdo, 'quote' ), array_map( 'strval', array_values( $data ) ) ) );
		$n    = $this->query( "INSERT INTO \"$table\" ($cols) VALUES ($vals)" );
		$this->insert_id = (int) $this->pdo->lastInsertId();
		return $n;
	}
	public function update( $table, $data, $where, $f = null, $wf = null ) {
		$set = array();
		foreach ( $data as $k => $v ) {
			$set[] = $k . ' = ' . $this->pdo->quote( (string) $v );
		}
		$cond = array();
		foreach ( $where as $k => $v ) {
			$cond[] = $k . ' = ' . $this->pdo->quote( (string) $v );
		}
		return $this->query( "UPDATE \"$table\" SET " . implode( ', ', $set ) . ' WHERE ' . implode( ' AND ', $cond ) );
	}
	public function t_status( $invoice_id ) {
		return $this->get_var( 'SELECT status FROM wp_comment_payments WHERE invoice_id = ' . $this->pdo->quote( $invoice_id ) );
	}
}
$GLOBALS['wpdb'] = new T_Wpdb();

// dbDelta() for the activation routine; the table above already exists.
if ( ! is_dir( ABSPATH . 'wp-admin/includes' ) ) {
	mkdir( ABSPATH . 'wp-admin/includes', 0777, true );
}
file_put_contents( ABSPATH . 'wp-admin/includes/upgrade.php', '<?php if ( ! function_exists( "dbDelta" ) ) { function dbDelta( $sql ) { return array(); } }' );

// ---------- the plugin ----------
require dirname( __DIR__ ) . '/coinsnap-bitcoin-pay-per-comment.php';

/** A configured Coinsnap store, a registered webhook secret, and one post that requires payment. */
function t_configure( array $settings = array() ) {
	$GLOBALS['t_opts'][ WBPPC_OPTION_KEY ] = array_merge(
		array(
			'payment_provider'   => 'coinsnap',
			'default_amount'     => 21,
			'post_type_settings' => array( 'post' => array( 'enabled' => true, 'auto_approve' => true, 'confirmation_message' => '' ) ),
			'coinsnap_store_id'  => 'STORE',
			'coinsnap_api_key'   => 'APIKEY-1234567890',
			'coinsnap_api_base'  => 'https://coinsnap.test',
			'btcpay_host'        => '',
			'btcpay_store_id'    => '',
			'btcpay_api_key'     => '',
			'notify_admin'       => false,
			'notify_author'      => false,
			'notify_admin_extra' => '',
			'rate_limit_max'     => 5,
			'rate_limit_window'  => 600,
		),
		$settings
	);
	$GLOBALS['t_opts']['wbppc_webhook'] = array( 'coinsnap' => array( 'id' => 'WH1', 'secret' => 'whsecret', 'url' => 'https://site.test/wp-json/wbppc/v1/webhook/coinsnap' ) );
	$GLOBALS['t_opts']['coinsnap_core_records_since'] = time() - 30 * DAY_IN_SECONDS;
	$GLOBALS['t_posts'][1] = 'post';
	return \WPBitcoinPayPerComment\Plugin::instance();
}

/** Submit a comment that requires payment, as wp-comments-post.php does after inserting it. */
function t_submit_comment( $comment_id ) {
	$comment = t_comment( $comment_id );
	$flag    = new ReflectionProperty( \WPBitcoinPayPerComment\Comment\CommentHandler::class, 'payment_required' );
	if ( PHP_VERSION_ID < 80100 ) {
		$flag->setAccessible( true );
	}
	$flag->setValue( null, true );
	$GLOBALS['t_exit'] = null;
	try {
		( new \WPBitcoinPayPerComment\Comment\CommentHandler() )->send_invoice_response( 'https://site.test/?p=1', $comment );
	} catch ( T_Exit $e ) {
		return array( 'status' => $e->status, 'json' => $e->payload );
	}
	finally {
		$GLOBALS['t_exit'] = null;
	}
	return array( 'status' => 0, 'json' => null );
}

/** A Coinsnap webhook request for an invoice, signed with $secret at time $t. */
function t_webhook( $invoice_id, $type = 'Settled', $secret = 'whsecret', $t = null, $signed = true ) {
	$t       = null === $t ? time() : $t;
	$body    = json_encode( array( 'type' => $type, 'invoiceId' => $invoice_id, 'storeId' => 'STORE' ) );
	$headers = $signed ? array( 'X-Coinsnap-Signature' => 't=' . $t . ',v1=' . hash_hmac( 'sha256', $t . '.' . $body, $secret ) ) : array();
	return new WP_REST_Request( $body, $headers );
}

/** Send a request through the registered webhook route the way WordPress does: permission first. */
function t_deliver( WP_REST_Request $request, $provider = 'coinsnap' ) {
	$route = $GLOBALS['t_routes'][ 'wbppc/v1/webhook/' . $provider ];
	if ( true !== call_user_func( $route['permission_callback'], $request ) ) {
		return 401;
	}
	return call_user_func( $route['callback'], $request )->status;
}

/** What the Coinsnap API answers for an invoice. */
function t_invoice( $id, $status, $amount = 21, $currency = 'SATS' ) {
	t_route( 'GET https://coinsnap.test/api/v1/stores/STORE/invoices/' . $id, t_resp( 200, array( 'id' => $id, 'status' => $status, 'amount' => $amount, 'invoiceAmount' => $amount, 'currency' => $currency ) ) );
}
