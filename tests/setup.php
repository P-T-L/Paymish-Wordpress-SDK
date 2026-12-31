<?php
update_option( 'woocommerce_currency', 'NGN' );
update_option( 'woocommerce_coming_soon', 'no' );
update_option( 'woocommerce_default_country', 'NG:LA' );
update_option( 'woocommerce_calc_taxes', 'no' );
update_option( 'woocommerce_custom_orders_table_enabled', 'yes' );
update_option(
	'woocommerce_paymish_settings',
	array(
		'enabled'             => 'yes',
		'title'               => 'Paymish',
		'description'         => 'You will pay on the Paymish page.',
		'test_mode'           => 'yes',
		'test_secret_key'     => 'sk_test_abc',
		'live_secret_key'     => '',
		'test_webhook_secret' => 'whsec_test',
		'live_webhook_secret' => 'whsec_live',
	)
);
WC_Install::create_pages();
if ( ! wc_get_product_id_by_sku( 'cap' ) ) {
	$product = new WC_Product_Simple();
	$product->set_name( 'Cap' );
	$product->set_sku( 'cap' );
	$product->set_regular_price( '5000.50' );
	$product->set_virtual( true );
	$product->save();
}
