<?php
/**
 * Block checkout integration.
 *
 * @package Alad_WooCommerce
 */

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exposes the Alad gateway to the WooCommerce Cart & Checkout blocks.
 */
final class WC_Gateway_Alad_Blocks extends AbstractPaymentMethodType {

	/**
	 * Payment method id; matches WC_Gateway_Alad::$id.
	 *
	 * @var string
	 */
	protected $name = 'alad';

	/**
	 * Gateway instance.
	 *
	 * @var WC_Gateway_Alad|null
	 */
	private $gateway;

	/**
	 * Load settings and the gateway.
	 *
	 * @return void
	 */
	public function initialize() {
		$this->settings = get_option( 'woocommerce_alad_settings', array() );
		$gateways       = WC()->payment_gateways()->payment_gateways();
		$this->gateway  = isset( $gateways['alad'] ) ? $gateways['alad'] : null;
	}

	/**
	 * Whether the method should be offered.
	 *
	 * @return bool
	 */
	public function is_active() {
		return null !== $this->gateway && $this->gateway->is_available();
	}

	/**
	 * Script handles for the checkout block.
	 *
	 * @return string[]
	 */
	public function get_payment_method_script_handles() {
		$asset = require ALAD_WC_DIR . 'assets/js/blocks.asset.php';
		wp_register_script(
			'alad-wc-blocks',
			ALAD_WC_URL . '/assets/js/blocks.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);
		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( 'alad-wc-blocks', 'alad-woocommerce' );
		}
		return array( 'alad-wc-blocks' );
	}

	/**
	 * Data passed to the script as getSetting( 'alad_data' ).
	 *
	 * @return array<string,mixed>
	 */
	public function get_payment_method_data() {
		return array(
			'title'       => $this->get_setting( 'title' ),
			'description' => $this->get_setting( 'description' ),
			'icon'        => ALAD_WC_URL . '/assets/images/alad.svg',
			'supports'    => null !== $this->gateway ? array_values( array_filter( $this->gateway->supports, array( $this->gateway, 'supports' ) ) ) : array( 'products' ),
		);
	}
}
