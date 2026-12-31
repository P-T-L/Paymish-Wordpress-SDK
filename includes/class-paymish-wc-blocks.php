<?php
defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

/** Shows Paymish in the block checkout. */
final class Paymish_WC_Blocks extends AbstractPaymentMethodType {
	protected $name = 'paymish';

	public function initialize() {
		$this->settings = get_option( 'woocommerce_paymish_settings', array() );
	}

	private function gateway() {
		return WC()->payment_gateways()->payment_gateways()['paymish'] ?? null;
	}

	public function is_active() {
		$gateway = $this->gateway();
		return $gateway && $gateway->is_available();
	}

	public function get_payment_method_script_handles() {
		wp_register_script(
			'paymish-wc-blocks',
			plugins_url( 'assets/blocks.js', PAYMISH_WC_FILE ),
			array( 'wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities' ),
			PAYMISH_WC_VERSION,
			true
		);
		return array( 'paymish-wc-blocks' );
	}

	public function get_payment_method_data() {
		$gateway = $this->gateway();
		return array(
			'title'       => $gateway ? $gateway->title : '',
			'description' => $gateway ? $gateway->description : '',
			'button'      => $gateway ? $gateway->order_button_text : '',
			'supports'    => $gateway ? array_values( $gateway->supports ) : array(),
		);
	}
}
