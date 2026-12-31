<?php
/**
 * Plugin Name: Paymish for WooCommerce
 * Plugin URI: https://docs.paymish.com
 * Description: Take payments in your WooCommerce store with Paymish.
 * Version: 0.1.0
 * Author: Paymish
 * Author URI: https://paymish.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: paymish-for-woocommerce
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 8.3
 */

defined( 'ABSPATH' ) || exit;

define( 'PAYMISH_WC_VERSION', '0.1.0' );
define( 'PAYMISH_WC_FILE', __FILE__ );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
			return;
		}
		require_once __DIR__ . '/includes/class-paymish-wc-api.php';
		require_once __DIR__ . '/includes/class-paymish-wc-gateway.php';

		add_filter(
			'woocommerce_payment_gateways',
			static function ( $gateways ) {
				$gateways[] = 'Paymish_WC_Gateway';
				return $gateways;
			}
		);
	}
);

add_action(
	'woocommerce_blocks_payment_method_type_registration',
	static function ( $registry ) {
		require_once __DIR__ . '/includes/class-paymish-wc-blocks.php';
		$registry->register( new Paymish_WC_Blocks() );
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	static function ( $links ) {
		$url = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=paymish' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'paymish-for-woocommerce' ) . '</a>' );
		return $links;
	}
);
