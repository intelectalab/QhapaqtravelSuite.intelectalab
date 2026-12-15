<?php

defined( 'ABSPATH' ) || exit;

final class Kipucontrol_Verification {

	const REST_NAMESPACE = 'kipucontrol/v1';

	const REST_ROUTE = '/verificacion';

	public static function register() {
		register_rest_route(
			self::REST_NAMESPACE,
			self::REST_ROUTE,
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'respond' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	public static function payload() {
		$data = Kipucontrol_Connection::data();

		if ( empty( $data['domain']['token'] ) || 'verificado' === ( isset( $data['domain']['status'] ) ? $data['domain']['status'] : '' ) ) {
			return null;
		}

		return array( 'token' => (string) $data['domain']['token'] );
	}

	public static function respond() {
		$payload = self::payload();

		if ( null === $payload ) {
			return new WP_Error( 'kipucontrol_no_token', 'No pending verification.', array( 'status' => 404 ) );
		}

		$response = new WP_REST_Response( $payload, 200 );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}
}
