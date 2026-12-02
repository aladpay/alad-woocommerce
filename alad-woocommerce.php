<?php
/**
 * Plugin Name:          Alad Payment Gateway for WooCommerce
 * Plugin URI:           https://github.com/aladpay/alad-woocommerce
 * Description:          Accept Ethiopian bank and wallet payments in WooCommerce through Alad hosted checkout. Every payment is verified at the source.
 * Version:              0.1.0
 * Author:               Alad
 * Author URI:           https://alad.et
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          alad-woocommerce
 * Domain Path:          /languages
 * Requires at least:    6.0
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 7.0
 * WC tested up to:      11.3
 *
 * @package Alad_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ALAD_WC_VERSION', '0.1.0' );
define( 'ALAD_WC_FILE', __FILE__ );
define( 'ALAD_WC_DIR', plugin_dir_path( __FILE__ ) );
define( 'ALAD_WC_URL', untrailingslashit( plugins_url( '/', __FILE__ ) ) );

require_once ALAD_WC_DIR . 'includes/class-alad-wc-api.php';

/**
 * Plugin bootstrap.
 */
final class Alad_WC_Plugin {

	/**
	 * Wire up hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'before_woocommerce_init', array( __CLASS__, 'declare_compatibility' ) );
		add_action( 'plugins_loaded', array( __CLASS__, 'load_gateway' ), 11 );
		add_action( 'woocommerce_blocks_loaded', array( __CLASS__, 'register_blocks_support' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Declare support for High-Performance Order Storage and the block checkout.
	 *
	 * @return void
	 */
	public static function declare_compatibility() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}

	/**
	 * Load the gateway once WooCommerce is available.
	 *
	 * @return void
	 */
	public static function load_gateway() {
		if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'missing_woocommerce_notice' ) );
			return;
		}
		load_plugin_textdomain( 'alad-woocommerce', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
		require_once ALAD_WC_DIR . 'includes/class-wc-gateway-alad.php';
		add_filter( 'woocommerce_payment_gateways', array( __CLASS__, 'add_gateway' ) );
	}

	/**
	 * Register the gateway with WooCommerce.
	 *
	 * @param string[] $gateways Gateway class names.
	 * @return string[]
	 */
	public static function add_gateway( $gateways ) {
		$gateways[] = 'WC_Gateway_Alad';
		return $gateways;
	}

	/**
	 * Register the block checkout integration.
	 *
	 * @return void
	 */
	public static function register_blocks_support() {
		if ( ! class_exists( '\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
			return;
		}
		require_once ALAD_WC_DIR . 'includes/blocks/class-wc-gateway-alad-blocks.php';
		add_action(
			'woocommerce_blocks_payment_method_type_registration',
			function ( $registry ) {
				$registry->register( new WC_Gateway_Alad_Blocks() );
			}
		);
	}

	/**
	 * Add a Settings link on the Plugins screen.
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		$url = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=alad' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'alad-woocommerce' ) . '</a>' );
		return $links;
	}

	/**
	 * Shown when WooCommerce is not active.
	 *
	 * @return void
	 */
	public static function missing_woocommerce_notice() {
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Alad Payment Gateway requires WooCommerce to be installed and active.', 'alad-woocommerce' ) . '</p></div>';
	}
}

Alad_WC_Plugin::init();
