<?php

defined( 'ABSPATH' ) || exit;

final class Kipucontrol_Sync {

	const CRON_HOOK = 'kipucontrol_daily_sync';

	public static function connect( $code, $client = null ) {
		$parsed = Kipucontrol_Connection::parse( $code );

		if ( null === $parsed ) {
			return new WP_Error( 'kipucontrol_code_invalid', __( 'La clave no tiene el formato esperado. Cópiala completa desde Canales › Integración web.', 'kipucontrol' ) );
		}

		$client = $client ? $client : new Kipucontrol_Api( $code, $parsed['api'] );
		$site   = self::site_url();
		$data   = $client->connect( $site );

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$data['api']       = $parsed['api'];
		$data['hint']      = $parsed['hint'];
		$data['site_url']  = $site;
		$data['last_note'] = '';
		Kipucontrol_Connection::save( $code, $data );

		if ( isset( $data['domain']['status'] ) && 'verificado' !== $data['domain']['status'] ) {
			$verified = $client->verify( $site );

			if ( is_wp_error( $verified ) ) {
				$data['last_note'] = $verified->get_error_message();
			} else {
				$data['domain']['status']      = isset( $verified['status'] ) ? (string) $verified['status'] : $data['domain']['status'];
				$data['domain']['verified_at'] = isset( $verified['verified_at'] ) ? $verified['verified_at'] : null;
				$data['last_note']             = isset( $verified['message'] ) ? (string) $verified['message'] : '';
			}

			Kipucontrol_Connection::save( $code, $data );
		}

		return $data;
	}

	public static function refresh() {
		$code = Kipucontrol_Connection::code();

		if ( '' === $code ) {
			return null;
		}

		$result = self::connect( $code );

		if ( is_wp_error( $result ) ) {
			$data              = Kipucontrol_Connection::data();
			$data['last_note'] = $result->get_error_message();
			$data['failed_at'] = gmdate( 'c' );
			update_option( Kipucontrol_Connection::OPTION_DATA, $data, false );
		}

		return $result;
	}

	public static function site_url() {
		return untrailingslashit( home_url( '/' ) );
	}
}
