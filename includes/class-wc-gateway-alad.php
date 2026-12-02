<?php
/**
 * Alad payment gateway.
 *
 * @package Alad_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sends the customer to Alad hosted checkout and marks the order paid once
 * Alad has verified the payment at the bank or wallet.
 *
 * Flow:
 *  1. process_payment() creates an Alad checkout session and redirects to its pay_url.
 *  2. Alad POSTs a webhook to ?wc-api=alad_webhook when the session changes status.
 *  3. The customer returns to the order-received page.
 * Both 2 and 3 re-fetch the session from the Alad API (webhooks are unsigned)
 * and only then update the order, so a forged webhook cannot mark an order paid.
 */
class WC_Gateway_Alad extends WC_Payment_Gateway {

	const META_ORDER_ID = '_alad_order_id';
	const META_TOKEN    = '_alad_token';

	/**
	 * API key.
	 *
	 * @var string
	 */
	protected $api_key;

	/**
	 * API base URL.
	 *
	 * @var string
	 */
	protected $base_url;

	/**
	 * Debug logging enabled.
	 *
	 * @var bool
	 */
	protected $debug;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id                 = 'alad';
		$this->icon               = apply_filters( 'alad_wc_icon', ALAD_WC_URL . '/assets/images/alad.svg' );
		$this->has_fields         = false;
		$this->method_title       = __( 'Alad', 'alad-woocommerce' );
		$this->method_description = __( 'Accept Telebirr, CBE and other Ethiopian bank and wallet payments through Alad hosted checkout. Payments are verified with the institution before the order is marked paid.', 'alad-woocommerce' );
		$this->supports           = array( 'products' );

		$this->init_form_fields();
		$this->init_settings();

		$this->title       = $this->get_option( 'title' );
		$this->description = $this->get_option( 'description' );
		$this->enabled     = $this->get_option( 'enabled' );
		$this->api_key     = trim( (string) $this->get_option( 'api_key' ) );
		$this->base_url    = trim( (string) $this->get_option( 'base_url', Alad_WC_API::DEFAULT_BASE_URL ) );
		$this->debug       = 'yes' === $this->get_option( 'debug' );

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'woocommerce_api_alad_webhook', array( $this, 'handle_webhook' ) );
		add_action( 'woocommerce_thankyou_' . $this->id, array( $this, 'handle_return' ) );
		add_action( 'admin_notices', array( $this, 'admin_notices' ) );
	}

	/**
	 * Settings fields.
	 *
	 * @return void
	 */
	public function init_form_fields() {
		$this->form_fields = array(
			'enabled'         => array(
				'title'   => __( 'Enable/Disable', 'alad-woocommerce' ),
				'label'   => __( 'Enable Alad', 'alad-woocommerce' ),
				'type'    => 'checkbox',
				'default' => 'no',
			),
			'title'           => array(
				'title'       => __( 'Title', 'alad-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'Shown to customers at checkout.', 'alad-woocommerce' ),
				'default'     => __( 'Pay with Telebirr, CBE or bank transfer', 'alad-woocommerce' ),
				'desc_tip'    => true,
			),
			'description'     => array(
				'title'       => __( 'Description', 'alad-woocommerce' ),
				'type'        => 'textarea',
				'description' => __( 'Shown under the title at checkout.', 'alad-woocommerce' ),
				'default'     => __( 'You will be redirected to Alad to pay securely with your bank or wallet.', 'alad-woocommerce' ),
				'desc_tip'    => true,
			),
			'api_key'         => array(
				'title'       => __( 'API key', 'alad-woocommerce' ),
				'type'        => 'password',
				'description' => sprintf(
					/* translators: %s: dashboard URL */
					__( 'Create an API key in your Alad dashboard: %s', 'alad-woocommerce' ),
					'https://dashboard.alad.et'
				),
				'default'     => '',
			),
			'webhook'         => array(
				'title'       => __( 'Webhook URL', 'alad-woocommerce' ),
				'type'        => 'title',
				'description' => sprintf(
					/* translators: %s: webhook URL */
					__( 'Sent automatically with every checkout: %s', 'alad-woocommerce' ),
					'<code>' . esc_html( WC()->api_request_url( 'alad_webhook' ) ) . '</code>'
				),
			),
			'advanced'        => array(
				'title' => __( 'Advanced', 'alad-woocommerce' ),
				'type'  => 'title',
			),
			'expires_minutes' => array(
				'title'             => __( 'Checkout lifetime (minutes)', 'alad-woocommerce' ),
				'type'              => 'number',
				'description'       => __( 'How long the payment page stays open. Leave empty for the Alad default.', 'alad-woocommerce' ),
				'default'           => '',
				'desc_tip'          => true,
				'custom_attributes' => array(
					'min'  => '5',
					'step' => '1',
				),
			),
			'base_url'        => array(
				'title'       => __( 'API base URL', 'alad-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'Change only to use a sandbox.', 'alad-woocommerce' ),
				'default'     => Alad_WC_API::DEFAULT_BASE_URL,
				'desc_tip'    => true,
			),
			'debug'           => array(
				'title'       => __( 'Debug log', 'alad-woocommerce' ),
				'label'       => __( 'Log Alad events', 'alad-woocommerce' ),
				'type'        => 'checkbox',
				'default'     => 'no',
				'description' => __( 'Logs to WooCommerce > Status > Logs (source: alad).', 'alad-woocommerce' ),
			),
		);
	}

	/**
	 * Available only with an API key and an ETB store currency.
	 *
	 * @return bool
	 */
	public function is_available() {
		if ( '' === $this->api_key || 'ETB' !== get_woocommerce_currency() ) {
			return false;
		}
		return parent::is_available();
	}

	/**
	 * Warn admins about configuration problems.
	 *
	 * @return void
	 */
	public function admin_notices() {
		if ( 'yes' !== $this->enabled || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		if ( '' === $this->api_key ) {
			$msg = __( 'Alad is enabled but has no API key, so it is hidden at checkout.', 'alad-woocommerce' );
		} elseif ( 'ETB' !== get_woocommerce_currency() ) {
			$msg = __( 'Alad only accepts payments in Ethiopian Birr (ETB). Set the store currency to ETB to offer it at checkout.', 'alad-woocommerce' );
		} else {
			return;
		}
		$url = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=alad' );
		echo '<div class="notice notice-warning"><p>' . esc_html( $msg ) . ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Alad settings', 'alad-woocommerce' ) . '</a></p></div>';
	}

	/**
	 * Check the API key when settings are saved.
	 *
	 * @return bool
	 */
	public function process_admin_options() {
		$saved = parent::process_admin_options();
		$this->init_settings();
		$key = trim( (string) $this->get_option( 'api_key' ) );
		if ( '' !== $key ) {
			try {
				( new Alad_WC_API( $key, (string) $this->get_option( 'base_url' ) ) )->get_status();
			} catch ( Alad_WC_API_Exception $e ) {
				WC_Admin_Settings::add_error(
					sprintf(
						/* translators: %s: error message */
						__( 'Alad: could not reach the API with this key (%s).', 'alad-woocommerce' ),
						$e->getMessage()
					)
				);
			}
		}
		return $saved;
	}

	/**
	 * Create an Alad checkout and send the customer to it.
	 *
	 * @param int $order_id Order ID.
	 * @return array<string,string>
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return array( 'result' => 'failure' );
		}

		$total   = (float) $order->get_total();
		$expires = absint( $this->get_option( 'expires_minutes' ) );
		$params  = array(
			'amount'          => $total,
			'items'           => array(
				array(
					/* translators: %s: order number */
					'name'     => sprintf( __( 'Order #%s', 'alad-woocommerce' ), $order->get_order_number() ),
					'quantity' => 1,
					'price'    => $total,
				),
			),
			'success_url'     => $this->get_return_url( $order ),
			'failure_url'     => $order->get_checkout_payment_url(),
			'cancel_url'      => $order->get_cancel_order_url_raw(),
			'callback_url'    => WC()->api_request_url( 'alad_webhook' ),
			'nonce'           => 'wc_' . $order->get_id() . '_' . wp_generate_password( 12, false ),
			'expires_minutes' => $expires > 0 ? $expires : null,
			'name'            => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
			'phone'           => $order->get_billing_phone(),
			'email'           => $order->get_billing_email(),
			'metadata'        => array(
				'source'       => 'woocommerce',
				'wc_order_id'  => (string) $order->get_id(),
				'wc_order_key' => $order->get_order_key(),
				'site'         => home_url(),
			),
		);

		try {
			$checkout = $this->api()->create_checkout( apply_filters( 'alad_wc_checkout_params', $params, $order ) );
		} catch ( Alad_WC_API_Exception $e ) {
			$this->log( 'error', 'create_checkout failed for order ' . $order->get_id() . ': ' . $e->getMessage() );
			wc_add_notice( __( 'We could not start the payment. Please try again or choose another payment method.', 'alad-woocommerce' ), 'error' );
			return array( 'result' => 'failure' );
		}

		if ( '' === $checkout['pay_url'] ) {
			$this->log( 'error', 'create_checkout returned no pay_url for order ' . $order->get_id() );
			wc_add_notice( __( 'We could not start the payment. Please try again.', 'alad-woocommerce' ), 'error' );
			return array( 'result' => 'failure' );
		}

		$order->update_meta_data( self::META_ORDER_ID, $checkout['order_id'] );
		$order->update_meta_data( self::META_TOKEN, $checkout['token'] );
		$order->set_transaction_id( $checkout['order_id'] );
		$order->add_order_note(
			/* translators: %s: Alad order id */
			sprintf( __( 'Alad checkout %s created; waiting for payment.', 'alad-woocommerce' ), $checkout['order_id'] )
		);
		$order->save();
		$this->log( 'info', 'Order ' . $order->get_id() . ' -> Alad ' . $checkout['order_id'] );

		return array(
			'result'   => 'success',
			'redirect' => $checkout['pay_url'],
		);
	}

	/**
	 * Webhook endpoint: ?wc-api=alad_webhook.
	 *
	 * @return void
	 */
	public function handle_webhook() {
		list( $status, $body ) = $this->process_webhook( (string) file_get_contents( 'php://input' ) );
		wp_send_json( $body, $status );
	}

	/**
	 * Handle a webhook body. Never trusts the payload: the order is updated from
	 * a fresh API lookup in sync_order().
	 *
	 * @param string $raw Request body.
	 * @return array{0:int,1:array<string,mixed>} HTTP status and JSON body.
	 */
	public function process_webhook( $raw ) {
		$event = json_decode( $raw, true );
		if ( ! is_array( $event ) ) {
			return array( 400, array( 'error' => 'invalid payload' ) );
		}

		$order = $this->find_order_for_event( $event );
		if ( ! $order ) {
			$this->log( 'warning', 'Webhook for unknown order: ' . (string) wp_json_encode( $event ) );
			// 200 so Alad does not keep retrying an order this store does not own.
			return array( 200, array( 'received' => true ) );
		}

		try {
			$this->sync_order( $order );
		} catch ( Alad_WC_API_Exception $e ) {
			$this->log( 'error', 'Webhook sync failed for order ' . $order->get_id() . ': ' . $e->getMessage() );
			// Non-2xx so Alad retries later.
			return array( 503, array( 'error' => 'temporary failure' ) );
		}
		return array( 200, array( 'received' => true ) );
	}

	/**
	 * Order-received page: confirm the payment in case the webhook has not arrived
	 * (or cannot reach this site, e.g. on localhost).
	 *
	 * @param int $order_id Order ID.
	 *
	 * @return void
	 */
	public function handle_return( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || ! $order->needs_payment() ) {
			return;
		}
		try {
			$this->sync_order( $order );
		} catch ( Alad_WC_API_Exception $e ) {
			$this->log( 'error', 'Return sync failed for order ' . $order->get_id() . ': ' . $e->getMessage() );
		}
	}

	/**
	 * Re-fetch the Alad session and update the order to match.
	 *
	 * @param WC_Order $order Order.
	 * @throws Alad_WC_API_Exception When the API cannot be reached.
	 *
	 * @return void
	 */
	public function sync_order( WC_Order $order ) {
		if ( $order->is_paid() ) {
			return;
		}
		$alad_id = (string) $order->get_meta( self::META_ORDER_ID );
		$token   = (string) $order->get_meta( self::META_TOKEN );
		if ( '' === $token ) {
			$token = $alad_id;
		}
		if ( '' === $token ) {
			return;
		}

		$checkout = $this->api()->get_checkout( $token );
		if ( '' !== $alad_id && '' !== $checkout['order_id'] && $checkout['order_id'] !== $alad_id ) {
			$this->log( 'error', 'Alad session mismatch for order ' . $order->get_id() );
			return;
		}

		$status = $checkout['status'];
		if ( Alad_WC_API::is_paid_status( $status ) ) {
			$expected = round( (float) $order->get_total(), 2 );
			$paid     = round( (float) $checkout['amount'], 2 );
			$currency = $checkout['currency'];
			if ( $paid + 0.009 < $expected || ( '' !== $currency && strtoupper( $currency ) !== $order->get_currency() ) ) {
				$order->update_status(
					'on-hold',
					sprintf(
						/* translators: 1: paid amount, 2: currency, 3: expected amount */
						__( 'Alad reported a payment of %1$s %2$s but the order total is %3$s. Check before fulfilling.', 'alad-woocommerce' ),
						wc_format_decimal( $paid, 2 ),
						$currency,
						wc_format_decimal( $expected, 2 )
					)
				);
				return;
			}

			$reference = '' !== $checkout['payment_reference'] ? $checkout['payment_reference'] : $checkout['order_id'];
			$order->payment_complete( $reference );
			$order->add_order_note(
				sprintf(
					/* translators: 1: payment method, 2: reference */
					__( 'Payment verified by Alad via %1$s (reference %2$s).', 'alad-woocommerce' ),
					'' !== $checkout['payment_method'] ? $checkout['payment_method'] : 'Alad',
					$reference
				)
			);
			$this->log( 'info', 'Order ' . $order->get_id() . ' paid, reference ' . $reference );
			return;
		}

		if ( ! $order->has_status( 'pending' ) ) {
			return;
		}
		if ( 'failed' === $status || 'expired' === $status ) {
			/* translators: %s: Alad status */
			$order->update_status( 'failed', sprintf( __( 'Alad checkout %s.', 'alad-woocommerce' ), $status ) );
		} elseif ( 'cancelled' === $status || 'canceled' === $status ) {
			$order->update_status( 'cancelled', __( 'Customer cancelled the Alad checkout.', 'alad-woocommerce' ) );
		}
	}

	/**
	 * Locate the WooCommerce order a webhook refers to.
	 *
	 * @param array<string,mixed> $event Webhook payload.
	 * @return WC_Order|null
	 */
	protected function find_order_for_event( array $event ) {
		$alad_id = '';
		foreach ( array( 'order_id', 'sessionId', 'order_number' ) as $key ) {
			if ( ! empty( $event[ $key ] ) && is_string( $event[ $key ] ) ) {
				$alad_id = $event[ $key ];
				break;
			}
		}

		$meta = isset( $event['metadata'] ) && is_array( $event['metadata'] ) ? $event['metadata'] : array();
		if ( ! empty( $meta['wc_order_id'] ) ) {
			$order = wc_get_order( absint( $meta['wc_order_id'] ) );
			if ( $order instanceof WC_Order && $order->get_payment_method() === $this->id
				&& ( '' === $alad_id || $order->get_meta( self::META_ORDER_ID ) === $alad_id ) ) {
				return $order;
			}
		}

		if ( '' === $alad_id ) {
			return null;
		}
		$orders = wc_get_orders(
			array(
				'limit'      => 1,
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'   => self::META_ORDER_ID,
						'value' => $alad_id,
					),
				),
			)
		);
		return ( is_array( $orders ) && isset( $orders[0] ) && $orders[0] instanceof WC_Order ) ? $orders[0] : null;
	}

	/**
	 * API client.
	 *
	 * @return Alad_WC_API
	 */
	protected function api() {
		return new Alad_WC_API( $this->api_key, $this->base_url );
	}

	/**
	 * Write to the WooCommerce log when debug is on (errors are always logged).
	 *
	 * @param string $level   Level.
	 * @param string $message Message.
	 *
	 * @return void
	 */
	protected function log( $level, $message ) {
		if ( $this->debug || 'error' === $level ) {
			wc_get_logger()->log( $level, $message, array( 'source' => 'alad' ) );
		}
	}
}
