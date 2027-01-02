<?php
// Run by tests/run.sh inside a real WooCommerce store.
$failures = 0;
$check    = static function ( $name, $ok ) use ( &$failures ) {
	echo ( $ok ? '  ok    ' : '  FAIL  ' ) . $name . "\n";
	$failures += $ok ? 0 : 1;
};
$gateway  = WC()->payment_gateways()->payment_gateways()['paymish'];
$set      = static function ( $reference, $status, $amount = '0' ) {
	wp_remote_get( "http://api:8080/_set/$reference/$status/$amount" );
};
$order    = static function ( $email = 'ada@example.com' ) {
	$o = wc_create_order();
	$o->add_product( wc_get_product( wc_get_product_id_by_sku( 'cap' ) ) );
	$o->set_billing_email( $email );
	$o->set_payment_method( 'paymish' );
	$o->calculate_totals();
	$o->save();
	return $o;
};
$start    = static function ( $o ) use ( $gateway ) {
	$result = $gateway->process_payment( $o->get_id() );
	return array( $result, substr( strrchr( $result['redirect'] ?? '', '/' ), strlen( '/test-' ) ) );
};
$hook     = static function ( $event, $reference, $secret = 'whsec_test' ) use ( $gateway ) {
	$body     = wp_json_encode( array( 'event' => $event, 'data' => array( 'merchant_reference' => $reference ) ) );
	$response = wp_remote_post(
		'http://wp/wc-api/paymish_webhook/',
		array( 'body' => $body, 'headers' => array( 'Host' => 'localhost:8077', 'Content-Type' => 'application/json', 'x-paymish-signature' => hash_hmac( 'sha512', $body, $secret ) ) )
	);
	return wp_remote_retrieve_response_code( $response );
};
$return   = static function ( $o, $query = array(), $key = null ) {
	$args = array( 'order_id' => $o->get_id(), 'key' => $key ?? $o->get_order_key() ) + $query;
	$r    = wp_remote_get( add_query_arg( $args, 'http://wp/wc-api/paymish_return/' ), array( 'redirection' => 0, 'headers' => array( 'Host' => 'localhost:8077' ) ) );
	return (string) wp_remote_retrieve_header( $r, 'location' );
};
$fresh    = static function ( $o ) {
	wp_cache_flush();
	return wc_get_order( $o->get_id() );
};
$notes    = static fn( $o ) => implode( ' | ', wp_list_pluck( wc_get_order_notes( array( 'order_id' => $o->get_id() ) ), 'content' ) );

echo "Start a payment\n";
$a                     = $order();
list( $result, $refA ) = $start( $a );
$sent                  = json_decode( wp_remote_retrieve_body( wp_remote_get( 'http://api:8080/_started' ) ), true );
$sent                  = end( $sent );
$check( 'sends the customer to checkout', 'success' === $result['result'] && 0 === strpos( $result['redirect'], 'https://dashboard.paymish.com/checkout/' ) );
$check( 'sends naira', 5000.5 === (float) $sent['amount'] && 'NGN' === $sent['currency'] );
$check( 'uses a reference Paymish accepts', 1 === preg_match( '/^[A-Za-z0-9.=-]{1,100}$/', $sent['reference'] ) );
$check( 'names no webhook unless a code is set', ! isset( $sent['webhook'] ) );
$gateway->settings['webhook_code'] = ' shop ';
$start( $order() );
$gateway->settings['webhook_code'] = '';
$named = json_decode( wp_remote_retrieve_body( wp_remote_get( 'http://api:8080/_started' ) ), true );
$check( 'names the webhook in the settings', 'shop' === ( end( $named )['webhook'] ?? '' ) );
list( $bad ) = $start( $order( 'fail@example.com' ) );
$check( 'reports a refused payment', 'failure' === $bad['result'] );

echo "Customer comes back\n";
$check( 'a faked success does not pay the order', false !== strpos( $return( $a, array( 'status' => 'success' ) ), 'order-received' ) && ! $fresh( $a )->is_paid() );
$check( 'a cancel goes back to payment', false !== strpos( $return( $a, array( 'status' => 'cancelled' ) ), 'pay_for_order' ) );
$check( 'a wrong key shows nothing', false === strpos( $return( $a, array(), 'wc_order_nope' ), 'order' ) );
$set( $refA, 'completed', '5000.50' );
$return( $a, array( 'status' => 'success' ) );
$check( 'a real payment pays the order', $fresh( $a )->is_paid() && $refA === $fresh( $a )->get_transaction_id() );

echo "Webhook\n";
$b                = $order();
list( , $refB )   = $start( $b );
$check( 'a wrong signature is refused', 401 === $hook( 'charge.success', $refB, 'guess' ) && ! $fresh( $b )->is_paid() );
$check( 'an empty secret is refused', 401 === $hook( 'charge.success', $refB, '' ) );
$check( 'a signed message without a payment pays nothing', 200 === $hook( 'charge.success', $refB ) && ! $fresh( $b )->is_paid() );
$set( $refB, 'completed', '5000.50' );
$check( 'the live secret works too', 200 === $hook( 'webhook.test', '', 'whsec_live' ) );
$check( 'a real payment pays the order', 200 === $hook( 'charge.success', $refB ) && $fresh( $b )->is_paid() );
$hook( 'charge.success', $refB );
$return( $b, array( 'status' => 'success' ) );
$check( 'a repeat changes nothing', 1 === substr_count( $notes( $b ), 'Paid ' ) && false === strpos( $notes( $b ), 'second' ) );
$check( 'other events are accepted', 200 === $hook( 'transfer.success', 'X' ) && 200 === $hook( 'charge.success', 'ORDER-1' ) && 200 === $hook( 'charge.success', 'WC-999999-0123456789' ) );

echo "Unusual payments\n";
$c              = $order();
list( , $refC ) = $start( $c );
$set( $refC, 'completed', '100.00' );
$hook( 'charge.success', $refC );
$check( 'too little puts the order on hold', $fresh( $c )->has_status( 'on-hold' ) );

$d               = $order();
list( , $refD1 ) = $start( $d );
list( , $refD2 ) = $start( $d );
$set( $refD1, 'completed', '5000.50' );
$set( $refD2, 'completed', '5000.50' );
$hook( 'charge.success', $refD1 );
$hook( 'charge.success', $refD2 );
$hook( 'charge.success', $refD2 );
$check( 'a second payment is noted once', $fresh( $d )->is_paid() && 1 === substr_count( $notes( $d ), 'A second Paymish payment' ) );

$e              = $order();
list( , $refE ) = $start( $e );
$e              = $fresh( $e );
$e->update_status( 'cancelled' );
$set( $refE, 'completed', '5000.50' );
$hook( 'charge.success', $refE );
$check( 'a late payment revives a cancelled order', $fresh( $e )->is_paid() );

$f = $order();
$f->add_meta_data( '_paymish_attempt', 'test:WC-' . $f->get_id() . '-000000dead' );
$f->save();
$check( 'asks for a retry when Paymish cannot be reached', 500 === $hook( 'charge.success', 'WC-' . $f->get_id() . '-000000dead' ) );

$g              = $order();
list( , $refG ) = $start( $g );
$set( $refG, 'completed', '5000.50' );
$multi = array();
$body  = wp_json_encode( array( 'event' => 'charge.success', 'data' => array( 'merchant_reference' => $refG ) ) );
for ( $i = 0; $i < 8; $i++ ) {
	$multi[] = array( 'url' => 'http://wp/wc-api/paymish_webhook/', 'type' => 'POST', 'data' => $body, 'headers' => array( 'Host' => 'localhost:8077', 'Content-Type' => 'application/json', 'x-paymish-signature' => hash_hmac( 'sha512', $body, 'whsec_test' ) ) );
}
\WpOrg\Requests\Requests::request_multiple( $multi, array( 'timeout' => 30 ) );
$check( 'eight messages at once record one payment', 1 === substr_count( $notes( $fresh( $g ) ), 'Paid ' ) );

echo "Checkout\n";
$check( 'offered in naira', $gateway->is_available() );
add_filter( 'woocommerce_currency', $usd = static fn() => 'USD' );
$check( 'not offered in other currencies', ! $gateway->is_available() );
remove_filter( 'woocommerce_currency', $usd );

if ( $failures ) {
	WP_CLI::error( "$failures failed" );
}
WP_CLI::success( 'All passed' );
