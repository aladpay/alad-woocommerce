<?php
/**
 * Minimal WordPress / WooCommerce fakes so the gateway can be unit tested
 * without a WordPress install. Only what the plugin touches is implemented.
 *
 * @package Alad_WooCommerce
 */

// phpcs:disable

define( 'ABSPATH', __DIR__ . '/' );
define( 'ALAD_WC_VERSION', '0.1.0' );
define( 'ALAD_WC_DIR', dirname( __DIR__ ) . '/' );
define( 'ALAD_WC_URL', 'https://shop.test/wp-content/plugins/alad-woocommerce' );

/** Shared fake state, reset by each test. */
final class Fake {
	/** @var array<int,array{method:string,url:string,args:array}> */
	public static $requests = array();
	/** @var array<int,array{0:int,1:string}|WP_Error> */
	public static $responses = array();
	/** @var array<string,mixed> */
	public static $options = array();
	/** @var array<int,WC_Order> */
	public static $orders = array();
	/** @var string[] */
	public static $notices = array();
	/** @var string */
	public static $currency = 'ETB';

	public static function reset() {
		self::$requests  = array();
		self::$responses = array();
		self::$options   = array();
		self::$orders    = array();
		self::$notices   = array();
		self::$currency  = 'ETB';
	}

	/** Queue a JSON response for the next wp_remote_request(). */
	public static function respond( $status, array $body ) {
		self::$responses[] = array( $status, json_encode( $body ) );
	}
}

class WP_Error {
	private $message;
	public function __construct( $code = '', $message = '' ) { $this->message = $message; }
	public function get_error_message() { return $this->message; }
}

function __( $s, $d = null ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_url( $s ) { return (string) $s; }
function apply_filters( $hook, $value ) { return $value; }
function add_action() {}
function add_filter() {}
function untrailingslashit( $s ) { return rtrim( (string) $s, '/\\' ); }
function wp_json_encode( $v ) { return json_encode( $v ); }
function absint( $v ) { return abs( (int) $v ); }
function home_url() { return 'https://shop.test'; }
function admin_url( $p = '' ) { return 'https://shop.test/wp-admin/' . $p; }
function current_user_can() { return true; }
function wp_generate_password( $len = 12 ) { return str_repeat( 'x', $len ); }
function get_option( $k, $default = false ) { return Fake::$options[ $k ] ?? $default; }
function get_woocommerce_currency() { return Fake::$currency; }
function wc_add_notice( $msg ) { Fake::$notices[] = $msg; }
function wc_format_decimal( $n, $dp = 2 ) { return number_format( (float) $n, $dp, '.', '' ); }
function wc_get_order( $id ) { return Fake::$orders[ (int) $id ] ?? false; }
function wc_get_orders( array $q ) {
	$want = $q['meta_query'][0]['value'] ?? null;
	foreach ( Fake::$orders as $o ) {
		if ( $o->get_meta( '_alad_order_id' ) === $want ) {
			return array( $o );
		}
	}
	return array();
}
function wc_get_logger() {
	return new class() {
		public function log( $level, $message, $context = array() ) {}
	};
}
function WC() {
	return new class() {
		public function api_request_url( $name ) { return 'https://shop.test/?wc-api=' . $name; }
	};
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function wp_remote_request( $url, $args ) {
	Fake::$requests[] = array( 'method' => $args['method'], 'url' => $url, 'args' => $args );
	$next = array_shift( Fake::$responses );
	if ( null === $next ) {
		throw new RuntimeException( 'Unexpected HTTP request: ' . $args['method'] . ' ' . $url );
	}
	return $next;
}
function wp_remote_retrieve_response_code( $res ) { return $res[0]; }
function wp_remote_retrieve_body( $res ) { return $res[1]; }

class WC_Admin_Settings {
	public static function add_error( $m ) { Fake::$notices[] = $m; }
}

class WC_Payment_Gateway {
	public $id;
	public $icon;
	public $has_fields;
	public $method_title;
	public $method_description;
	public $supports = array();
	public $form_fields = array();
	public $settings = array();
	public $title;
	public $description;
	public $enabled;

	public function init_settings() {
		$this->settings = get_option( 'woocommerce_' . $this->id . '_settings', array() );
	}
	public function get_option( $key, $empty_value = null ) {
		if ( array_key_exists( $key, $this->settings ) ) {
			return $this->settings[ $key ];
		}
		return $this->form_fields[ $key ]['default'] ?? $empty_value;
	}
	public function is_available() { return 'yes' === $this->enabled; }
	public function get_return_url( $order = null ) { return 'https://shop.test/checkout/order-received/' . $order->get_id() . '/'; }
	public function process_admin_options() { return true; }
}

class WC_Order {
	public $status = 'pending';
	public $notes = array();
	public $meta = array();
	public $transaction_id = '';
	public $payment_completed_with = null;
	private $id;
	private $total;
	private $currency;

	public function __construct( $id, $total, $currency = 'ETB' ) {
		$this->id       = $id;
		$this->total    = $total;
		$this->currency = $currency;
		Fake::$orders[ $id ] = $this;
	}
	public function get_id() { return $this->id; }
	public function get_total() { return $this->total; }
	public function get_currency() { return $this->currency; }
	public function get_order_number() { return (string) $this->id; }
	public function get_order_key() { return 'wc_order_key' . $this->id; }
	public function get_payment_method() { return 'alad'; }
	public function get_billing_first_name() { return 'Abebe'; }
	public function get_billing_last_name() { return 'Kebede'; }
	public function get_billing_phone() { return '0911000000'; }
	public function get_billing_email() { return 'abebe@example.com'; }
	public function get_checkout_payment_url() { return 'https://shop.test/checkout/order-pay/' . $this->id . '/'; }
	public function get_cancel_order_url_raw() { return 'https://shop.test/cart/?cancel_order=' . $this->id; }
	public function get_meta( $k ) { return $this->meta[ $k ] ?? ''; }
	public function update_meta_data( $k, $v ) { $this->meta[ $k ] = $v; }
	public function set_transaction_id( $v ) { $this->transaction_id = $v; }
	public function add_order_note( $n ) { $this->notes[] = $n; }
	public function save() {}
	public function is_paid() { return in_array( $this->status, array( 'processing', 'completed' ), true ); }
	public function needs_payment() { return in_array( $this->status, array( 'pending', 'failed' ), true ); }
	public function has_status( $s ) { return $this->status === $s; }
	public function update_status( $s, $note = '' ) {
		$this->status = $s;
		if ( '' !== $note ) {
			$this->notes[] = $note;
		}
	}
	public function payment_complete( $txn = '' ) {
		$this->payment_completed_with = $txn;
		$this->transaction_id         = $txn;
		$this->status                 = 'processing';
		return true;
	}
}

require_once ALAD_WC_DIR . 'includes/class-alad-wc-api.php';
require_once ALAD_WC_DIR . 'includes/class-wc-gateway-alad.php';
