<?php

defined( 'ABSPATH' ) || exit;

final class Kipucontrol_Api {

	private $code;

	private $base;

	public function __construct( $code, $base ) {
		$this->code = (string) $code;
		$this->base = rtrim( (string) $base, '/' );
	}

	public function connect( $site_url ) {
		return $this->post(
			'/public/wordpress/connect',
			array(
				'site_url'       => $site_url,
				'plugin_version' => KIPUCONTROL_VERSION,
			)
		);
	}

	public function verify( $site_url ) {
		return $this->post( '/public/wordpress/verify', array( 'site_url' => $site_url ) );
	}

	private function post( $path, array $body ) {
		$response = wp_remote_post(
			$this->base . $path,
			array(
				'timeout' => 20,
				'headers' => array(
					'Accept'        => 'application/json',
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . $this->code,
				),
				'body'    => wp_json_encode( $body ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'kipucontrol_unreachable', __( 'No pudimos comunicarnos con el servidor. Revisa la conexión a internet del sitio e inténtalo de nuevo.', 'kipucontrol' ) );
		}

		$status  = (int) wp_remote_retrieve_response_code( $response );
		$payload = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( $status >= 200 && $status < 300 && is_array( $payload ) && isset( $payload['data'] ) && is_array( $payload['data'] ) ) {
			return $payload['data'];
		}

		$message = is_array( $payload ) ? self::message( $payload ) : '';
		$code    = is_array( $payload ) && ! empty( $payload['code'] ) ? (string) $payload['code'] : 'kipucontrol_http_' . $status;

		return new WP_Error( $code, '' !== $message ? $message : __( 'El servidor no aceptó la solicitud. Inténtalo de nuevo en unos minutos.', 'kipucontrol' ), array( 'status' => $status ) );
	}

	private static function message( array $payload ) {
		if ( ! empty( $payload['message'] ) && is_string( $payload['message'] ) ) {
			return $payload['message'];
		}

		if ( ! empty( $payload['error']['message'] ) && is_string( $payload['error']['message'] ) ) {
			return $payload['error']['message'];
		}

		return '';
	}
}
