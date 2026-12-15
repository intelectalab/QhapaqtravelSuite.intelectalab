<?php

defined( 'ABSPATH' ) || exit;

final class Kipucontrol_Connection {

	const OPTION_CODE = 'kipucontrol_code';

	const OPTION_DATA = 'kipucontrol_connection';

	const PREFIX = 'wpk1';

	const DEFAULT_PRODUCT = 'KipuControl';

	public static function parse( $code ) {
		$parts = explode( '.', trim( (string) $code ) );

		if ( 3 !== count( $parts ) || self::PREFIX !== $parts[0] || ! preg_match( '/^[A-Za-z0-9]{40}$/', $parts[2] ) ) {
			return null;
		}

		$api = base64_decode( strtr( $parts[1], '-_', '+/' ), true );

		if ( ! is_string( $api ) || ! self::valid_api( $api ) ) {
			return null;
		}

		return array(
			'api'    => rtrim( $api, '/' ),
			'secret' => $parts[2],
			'hint'   => substr( $parts[2], -4 ),
		);
	}

	public static function valid_api( $url ) {
		$parts = wp_parse_url( $url );

		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) ) {
			return false;
		}

		if ( 'https' === $parts['scheme'] ) {
			return true;
		}

		$host = strtolower( $parts['host'] );

		return 'http' === $parts['scheme'] && ( 'localhost' === $host || '127.0.0.1' === $host || self::ends_with( $host, '.localhost' ) || self::ends_with( $host, '.test' ) );
	}

	public static function code() {
		return (string) get_option( self::OPTION_CODE, '' );
	}

	public static function data() {
		$data = get_option( self::OPTION_DATA, array() );

		return is_array( $data ) ? $data : array();
	}

	public static function connected() {
		$data = self::data();

		return '' !== self::code() && ! empty( $data['public_key'] );
	}

	public static function product() {
		$data = self::data();

		return ! empty( $data['product'] ) ? (string) $data['product'] : self::DEFAULT_PRODUCT;
	}

	public static function save( $code, array $data ) {
		update_option( self::OPTION_CODE, (string) $code, false );
		update_option( self::OPTION_DATA, $data, false );
	}

	public static function forget() {
		delete_option( self::OPTION_CODE );
		delete_option( self::OPTION_DATA );
	}

	public static function update_available() {
		$data = self::data();

		return ! empty( $data['latest_version'] ) && version_compare( KIPUCONTROL_VERSION, (string) $data['latest_version'], '<' );
	}

	private static function ends_with( $haystack, $needle ) {
		return substr( $haystack, -strlen( $needle ) ) === $needle;
	}
}
