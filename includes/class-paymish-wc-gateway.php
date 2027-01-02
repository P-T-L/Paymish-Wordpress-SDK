<?php
defined( 'ABSPATH' ) || exit;

class Paymish_WC_Gateway extends WC_Payment_Gateway {
	/** One row for every payment started for an order, as "live:WC-12-ab12cd34ef". */
	const ATTEMPT = '_paymish_attempt';
	const PAID_BY = '_paymish_paid_reference';
	const EXTRA   = '_paymish_extra_payment';

	public function __construct() {
		$this->id                 = 'paymish';
		$this->method_title       = __( 'Paymish', 'paymish-for-woocommerce' );
		$this->method_description = __( 'Customers pay on the Paymish page, then come back to your store.', 'paymish-for-woocommerce' );
		$this->has_fields         = false;
		$this->supports           = array( 'products' );

		$this->init_form_fields();
		$this->init_settings();
		$this->title             = $this->get_option( 'title' );
		$this->description       = $this->get_option( 'description' );
		$this->order_button_text = __( 'Continue to payment', 'paymish-for-woocommerce' );

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'woocommerce_api_paymish_return', array( $this, 'handle_return' ) );
		add_action( 'woocommerce_api_paymish_webhook', array( $this, 'handle_webhook' ) );
	}

	public function init_form_fields() {
		$secret            = static function ( $title, $description = '' ) {
			return array(
				'title'             => $title,
				'type'              => 'password',
				'description'       => $description,
				'default'           => '',
				'custom_attributes' => array( 'autocomplete' => 'new-password' ),
			);
		};
		$this->form_fields = array(
			'enabled'             => array(
				'title'   => __( 'Turn on', 'paymish-for-woocommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Take payments with Paymish', 'paymish-for-woocommerce' ),
				'default' => 'no',
			),
			'title'               => array(
				'title'   => __( 'Name at checkout', 'paymish-for-woocommerce' ),
				'type'    => 'text',
				'default' => __( 'Paymish', 'paymish-for-woocommerce' ),
			),
			'description'         => array(
				'title'   => __( 'Text at checkout', 'paymish-for-woocommerce' ),
				'type'    => 'textarea',
				'default' => __( 'You will pay on the Paymish page, then come back here.', 'paymish-for-woocommerce' ),
			),
			'test_mode'           => array(
				'title'       => __( 'Test mode', 'paymish-for-woocommerce' ),
				'type'        => 'checkbox',
				'label'       => __( 'Use the test key. No real money moves.', 'paymish-for-woocommerce' ),
				'default'     => 'yes',
				'description' => __( 'Turn this off before you sell. A test payment marks an order as paid.', 'paymish-for-woocommerce' ),
			),
			'test_secret_key'     => $secret( __( 'Test secret key', 'paymish-for-woocommerce' ), __( 'Starts with sk_test_.', 'paymish-for-woocommerce' ) ),
			'live_secret_key'     => $secret( __( 'Live secret key', 'paymish-for-woocommerce' ), __( 'Starts with sk_live_.', 'paymish-for-woocommerce' ) ),
			'webhook'             => array(
				'title'       => __( 'Webhook', 'paymish-for-woocommerce' ),
				'type'        => 'title',
				/* translators: %s: webhook address */
				'description' => sprintf( __( 'Save this address in your Paymish dashboard, in test and in live mode, so an order is marked as paid even when the customer does not come back: %s', 'paymish-for-woocommerce' ), '<br><code>' . esc_html( WC()->api_request_url( 'paymish_webhook' ) ) . '</code>' ),
			),
			'test_webhook_secret' => $secret( __( 'Test webhook secret', 'paymish-for-woocommerce' ) ),
			'live_webhook_secret' => $secret( __( 'Live webhook secret', 'paymish-for-woocommerce' ) ),
			'webhook_code'        => array(
				'title'       => __( 'Webhook code', 'paymish-for-woocommerce' ),
				'type'        => 'text',
				'default'     => '',
				'placeholder' => 'shop',
				'description' => __( 'Only if your business has several webhooks. Paste the code of this shop\'s webhook from your Paymish dashboard. Without it, only your default webhook is told about shop orders. A wrong code stops payments.', 'paymish-for-woocommerce' ),
			),
		);
	}

	private function mode() {
		return 'yes' === $this->get_option( 'test_mode' ) ? 'test' : 'live';
	}

	private function api( $mode ) {
		return new Paymish_WC_Api( trim( $this->get_option( $mode . '_secret_key' ) ) );
	}

	public function is_available() {
		return parent::is_available()
			&& 'NGN' === get_woocommerce_currency()
			&& '' !== trim( $this->get_option( $this->mode() . '_secret_key' ) );
	}

	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		$mode  = $this->mode();
		// Paymish takes a reference once, so every try gets a new one. Underscores are not allowed.
		$reference = 'WC-' . $order->get_id() . '-' . bin2hex( random_bytes( 5 ) );

		// Saved first, so a payment can always be matched to its order.
		$order->add_meta_data( self::ATTEMPT, $mode . ':' . $reference );
		$order->save();

		$webhook = trim( (string) $this->get_option( 'webhook_code' ) );
		$payment = $this->api( $mode )->start_payment(
			array(
				'email'        => $order->get_billing_email(),
				'amount'       => $order->get_total( 'edit' ),
				'currency'     => 'NGN',
				'reference'    => $reference,
				'callback_url' => add_query_arg(
					array(
						'order_id' => $order->get_id(),
						'key'      => $order->get_order_key(),
					),
					WC()->api_request_url( 'paymish_return' )
				),
				'extraFields'  => array( 'metadata' => array( 'order_id' => $order->get_id() ) ),
			) + ( '' === $webhook ? array() : array( 'webhook' => $webhook ) )
		);

		$url = is_wp_error( $payment ) ? '' : (string) ( $payment['authorization_url'] ?? '' );
		if ( 0 !== strpos( $url, 'https://' ) ) {
			$reason = is_wp_error( $payment ) ? $payment->get_error_message() : 'no checkout address';
			wc_get_logger()->error( 'Payment not started for order ' . $order->get_id() . ': ' . $reason, array( 'source' => 'paymish' ) );
			wc_add_notice( __( 'We could not start your payment. Please try again.', 'paymish-for-woocommerce' ), 'error' );
			return array( 'result' => 'failure' );
		}
		return array(
			'result'   => 'success',
			'redirect' => $url,
		);
	}

	/** The customer comes back. The status in the address is not proof, so Paymish is asked. */
	public function handle_return() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the order key is the check.
		$order = wc_get_order( absint( $_GET['order_id'] ?? 0 ) );
		$key   = sanitize_text_field( wp_unslash( $_GET['key'] ?? '' ) );
		if ( ! $order instanceof WC_Order || ! $order->key_is_valid( $key ) ) {
			wp_safe_redirect( wc_get_page_permalink( 'shop' ) );
			exit;
		}

		$this->settle( $order );
		$order = wc_get_order( $order->get_id() );

		if ( $order->needs_payment() && 'cancelled' === ( $_GET['status'] ?? '' ) ) {
			wc_add_notice( __( 'You cancelled the payment. You can try again.', 'paymish-for-woocommerce' ), 'notice' );
			wp_safe_redirect( $order->get_checkout_payment_url() );
			exit;
		}
		// phpcs:enable
		wp_safe_redirect( $this->get_return_url( $order ) );
		exit;
	}

	public function handle_webhook() {
		$body      = (string) file_get_contents( 'php://input' );
		$signature = isset( $_SERVER['HTTP_X_PAYMISH_SIGNATURE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_PAYMISH_SIGNATURE'] ) ) : '';
		status_header( $this->receive_webhook( $body, $signature ) );
		exit;
	}

	/** @return int The HTTP status to answer. */
	public function receive_webhook( $body, $signature ) {
		if ( ! $this->is_signed( $body, $signature ) ) {
			return 401;
		}
		$payload = json_decode( $body, true );
		if ( ! is_array( $payload ) || 'charge.success' !== ( $payload['event'] ?? '' ) ) {
			return 200;
		}
		$reference = $payload['data']['merchant_reference'] ?? '';
		if ( ! is_string( $reference ) || ! preg_match( '/^WC-(\d+)-[0-9a-f]{10}$/', $reference, $match ) ) {
			return 200; // A payment made outside this store.
		}
		$order = wc_get_order( (int) $match[1] );
		if ( ! $order instanceof WC_Order || ! isset( $this->attempts( $order )[ $reference ] ) ) {
			return 200;
		}
		// 500 asks Paymish to send the event again later.
		return $this->settle( $order, $reference ) ? 200 : 500;
	}

	private function is_signed( $body, $signature ) {
		foreach ( array( 'live', 'test' ) as $mode ) {
			$secret = trim( $this->get_option( $mode . '_webhook_secret' ) );
			if ( '' !== $secret && hash_equals( hash_hmac( 'sha512', $body, $secret ), $signature ) ) {
				return true;
			}
		}
		return false;
	}

	/** @return array<string,string> Reference to mode. */
	private function attempts( WC_Order $order ) {
		$attempts = array();
		foreach ( $order->get_meta( self::ATTEMPT, false ) as $meta ) {
			list( $mode, $reference ) = explode( ':', (string) $meta->value, 2 ) + array( '', '' );
			if ( '' !== $reference ) {
				$attempts[ $reference ] = $mode;
			}
		}
		return $attempts;
	}

	/**
	 * Asks Paymish about the payments of an order and records the paid ones.
	 *
	 * @return bool False when Paymish could not be asked.
	 */
	private function settle( WC_Order $order, $only = null ) {
		$asked = true;
		foreach ( $this->attempts( $order ) as $reference => $mode ) {
			if ( null !== $only && $only !== $reference ) {
				continue;
			}
			$payment = $this->api( $mode )->verify( $reference );
			if ( is_wp_error( $payment ) ) {
				if ( 'paymish_404' !== $payment->get_error_code() ) {
					wc_get_logger()->error( 'Payment ' . $reference . ' not checked: ' . $payment->get_error_message(), array( 'source' => 'paymish' ) );
					$asked = false;
				}
				continue;
			}
			if ( 'completed' === ( $payment['status'] ?? '' ) ) {
				$this->record_once( $order->get_id(), $reference, (float) ( $payment['amount'] ?? 0 ) );
			}
		}
		return $asked;
	}

	/** The webhook and the returning customer often arrive together, so only one may record at a time. */
	private function record_once( $order_id, $reference, $amount ) {
		global $wpdb;
		$lock = $wpdb->prefix . 'paymish_' . $order_id;
		$wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $lock ) );
		try {
			$order = wc_get_order( $order_id );
			$order->read_meta_data( true );
			$this->record( $order, $reference, $amount );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	private function record( WC_Order $order, $reference, $amount ) {
		$paid_by = $order->get_meta( self::PAID_BY );
		if ( $paid_by === $reference || in_array( $reference, wp_list_pluck( $order->get_meta( self::EXTRA, false ), 'value' ), true ) ) {
			return; // Already recorded.
		}

		$shown = wp_strip_all_tags( wc_price( $amount, array( 'currency' => 'NGN' ) ) );
		if ( $paid_by || ! $order->needs_payment() && ! $order->has_status( array( 'cancelled', 'on-hold' ) ) ) {
			$order->add_meta_data( self::EXTRA, $reference );
			$order->save();
			/* translators: 1: amount, 2: reference */
			$order->add_order_note( sprintf( __( 'A second Paymish payment of %1$s arrived for this order (%2$s). You may need to refund it.', 'paymish-for-woocommerce' ), $shown, $reference ) );
			return;
		}

		$order->update_meta_data( self::PAID_BY, $reference );
		if ( round( $amount, 2 ) < round( (float) $order->get_total( 'edit' ), 2 ) ) {
			$order->set_transaction_id( $reference );
			/* translators: 1: amount, 2: reference */
			$order->update_status( 'on-hold', sprintf( __( 'Paymish received %1$s, less than the order total (%2$s).', 'paymish-for-woocommerce' ), $shown, $reference ) );
			return;
		}
		/* translators: 1: amount, 2: reference */
		$order->add_order_note( sprintf( __( 'Paid %1$s with Paymish (%2$s).', 'paymish-for-woocommerce' ), $shown, $reference ) );
		$order->payment_complete( $reference );
	}
}
