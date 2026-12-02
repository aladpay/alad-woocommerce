<?php
/**
 * Remove plugin settings on uninstall. Order meta is kept for your records.
 *
 * @package Alad_WooCommerce
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'woocommerce_alad_settings' );
