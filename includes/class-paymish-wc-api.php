<?php
defined( 'ABSPATH' ) || exit;

/** The two Paymish API calls the store needs. */
class Paymish_WC_Api {
	const PATH = '/api/transaction-service/external/v1';

	/** @var string */
	private $secret_key;

	public function __construct( $secret_key ) {
		$this->secret_key = $secret_key;
	}

	/** @return array|WP_Error `data` of the answer. Sent once: a failed answer does not say if Paymish acted on it. */
	public function start_payment( array $payment ) {
		return $this->request( 'POST', '/transaction-initialize', $payment );
	}

	/** @return array|WP_Error `data` of the answer. */
	public function verify( $reference ) {
		return $this->request( 'GET', '/verify/' . rawurlencode( $reference ) );
	}

	private function request( $method, $path, $body = null ) {
		$base = untrailingslashit( apply_filters( 'paymish_wc_api_url', 'https://api.paymish.com' ) );
		$args = array(
			'method'  => $method,
			'timeout' => 30,
			'headers' => array(
				'Authorization' => 'Bearer ' . $this->secret_key,
				'Content-Type'  => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}

		$response = wp_remote_request( $base . self::PATH . $path, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$status = wp_remote_retrieve_response_code( $response );
		$answer = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $status < 200 || $status > 299 || ! is_array( $answer ) || ! isset( $answer['data'] ) || ! is_array( $answer['data'] ) ) {
			$message = is_array( $answer ) && isset( $answer['error'] ) && is_string( $answer['error'] ) ? $answer['error'] : 'HTTP ' . $status;
			return new WP_Error( 'paymish_' . $status, $message );
		}
		return $answer['data'];
	}
}
