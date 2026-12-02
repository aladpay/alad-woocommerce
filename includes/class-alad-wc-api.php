<?php
/**
 * Minimal Alad API client built on the WordPress HTTP API.
 *
 * @package Alad_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Raised for non-2xx responses and transport failures.
 */
class Alad_WC_API_Exception extends Exception {

	/**
	 * HTTP status code, or 0 for transport failures.
	 *
	 * @var int
	 */
	public $status_code;

	/**
	 * Constructor.
	 *
	 * @param string $message     Error message.
	 * @param int    $status_code HTTP status.
	 */
	public function __construct( $message, $status_code = 0 ) {
		parent::__construct( $message, $status_code );
		$this->status_code = $status_code;
	}
}

/**
 * Talks to the Alad REST API.
 */
class Alad_WC_API {

	const DEFAULT_BASE_URL = 'https://api.alad.et';

	/**
	 * API key.
	 *
	 * @var string
	 */
	private $api_key;

	/**
	 * Base URL without trailing slash.
	 *
	 * @var string
	 */
	private $base_url;

	/**
	 * Constructor.
	 *
	 * @param string $api_key  API key.
	 * @param string $base_url Base URL.
	 */
	public function __construct( $api_key, $base_url = self::DEFAULT_BASE_URL ) {
		$this->api_key  = (string) $api_key;
		$this->base_url = untrailingslashit( '' !== (string) $base_url ? (string) $base_url : self::DEFAULT_BASE_URL );
	}

	/**
	 * Create a hosted checkout session.
	 *
	 * @param array<string,mixed> $params Body, keys as in the API (amount, success_url, ...).
	 * @return array<string,mixed> Normalised checkout (order_id, token, status, amount, currency, pay_url, ...).
	 * @throws Alad_WC_API_Exception On failure.
	 */
	public function create_checkout( array $params ) {
		$env  = $this->request( 'POST', '/api/v1/checkout/session', array_filter( $params, array( __CLASS__, 'not_empty' ) ) );
		$data = isset( $env['data'] ) && is_array( $env['data'] ) ? $env['data'] : array();
		foreach ( array( 'order_id', 'pay_url' ) as $key ) {
			if ( ! isset( $data[ $key ] ) && isset( $env[ $key ] ) ) {
				$data[ $key ] = $env[ $key ];
			}
		}
		return self::normalise_checkout( $data );
	}

	/**
	 * Fetch a checkout session by token or order id.
	 *
	 * @param string $token Token or order id.
	 * @return array<string,mixed>
	 * @throws Alad_WC_API_Exception On failure.
	 */
	public function get_checkout( $token ) {
		$env = $this->request( 'GET', '/api/v1/checkouts/' . rawurlencode( (string) $token ) );
		if ( isset( $env['checkout'] ) && is_array( $env['checkout'] ) ) {
			return self::normalise_checkout( $env['checkout'] );
		}
		return self::normalise_checkout( isset( $env['data'] ) && is_array( $env['data'] ) ? $env['data'] : array() );
	}

	/**
	 * Platform status; used to test the API key from settings.
	 *
	 * @return array<string,mixed>
	 * @throws Alad_WC_API_Exception On failure.
	 */
	public function get_status() {
		return $this->request( 'GET', '/api/v1/status' );
	}

	/**
	 * Map the different field spellings the API uses onto one shape.
	 *
	 * @param array<string,mixed> $m Raw object.
	 * @return array<string,mixed>
	 */
	public static function normalise_checkout( array $m ) {
		return array(
			'order_id'          => self::first_string( $m, array( 'order_id', 'sessionId', 'session_id' ) ),
			'token'             => self::first_string( $m, array( 'token' ) ),
			'status'            => self::first_string( $m, array( 'status' ) ),
			'amount'            => self::first_number( $m, array( 'amount', 'totalAmount', 'total_amount' ) ),
			'currency'          => self::first_string( $m, array( 'currency' ) ),
			'payment_method'    => self::first_string( $m, array( 'payment_method' ) ),
			'payment_reference' => self::first_string( $m, array( 'payment_reference' ) ),
			'pay_url'           => self::first_string( $m, array( 'pay_url', 'paymentUrl', 'payment_url' ) ),
			'raw'               => $m,
		);
	}

	/**
	 * True when a checkout status means the payment went through.
	 *
	 * @param string $status Status.
	 * @return bool
	 */
	public static function is_paid_status( $status ) {
		return in_array( $status, array( 'paid', 'completed' ), true );
	}

	/**
	 * Perform a request.
	 *
	 * @param string                   $method HTTP method.
	 * @param string                   $path   Path.
	 * @param array<string,mixed>|null $body   JSON body.
	 * @return array<string,mixed>
	 * @throws Alad_WC_API_Exception On failure.
	 */
	private function request( $method, $path, $body = null ) {
		$args = array(
			'method'  => $method,
			'timeout' => 30,
			'headers' => array(
				'Authorization' => 'Bearer ' . $this->api_key,
				'Accept'        => 'application/json',
				'User-Agent'    => 'alad-woocommerce/' . ( defined( 'ALAD_WC_VERSION' ) ? ALAD_WC_VERSION : 'dev' ),
			),
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}

		$res = wp_remote_request( $this->base_url . $path, $args );
		if ( is_wp_error( $res ) ) {
			throw new Alad_WC_API_Exception( 'Network error: ' . $res->get_error_message() );
		}

		$status  = (int) wp_remote_retrieve_response_code( $res );
		$decoded = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $decoded ) ) {
			$decoded = array();
		}

		if ( $status < 200 || $status >= 300 ) {
			$msg = self::first_string( $decoded, array( 'msg', 'error', 'message' ) );
			throw new Alad_WC_API_Exception( '' !== $msg ? $msg : 'HTTP ' . $status, $status );
		}
		return $decoded;
	}

	/**
	 * First non-empty string among keys.
	 *
	 * @param array<string,mixed> $m    Map.
	 * @param string[]            $keys Keys.
	 * @return string
	 */
	private static function first_string( array $m, array $keys ) {
		foreach ( $keys as $k ) {
			if ( isset( $m[ $k ] ) && is_string( $m[ $k ] ) && '' !== $m[ $k ] ) {
				return $m[ $k ];
			}
		}
		return '';
	}

	/**
	 * First numeric value among keys.
	 *
	 * @param array<string,mixed> $m    Map.
	 * @param string[]            $keys Keys.
	 * @return float
	 */
	private static function first_number( array $m, array $keys ) {
		foreach ( $keys as $k ) {
			if ( isset( $m[ $k ] ) && ( is_int( $m[ $k ] ) || is_float( $m[ $k ] ) ) ) {
				return (float) $m[ $k ];
			}
		}
		return 0.0;
	}

	/**
	 * Filter callback that drops null and empty-string values.
	 *
	 * @param mixed $v Value.
	 * @return bool
	 */
	public static function not_empty( $v ) {
		return null !== $v && '' !== $v && array() !== $v;
	}
}
