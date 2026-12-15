<?php

defined( 'ABSPATH' ) || exit;

final class Kipucontrol_Attributes {

	const MODES = array( 'producto', 'catalogo' );

	const METHODS = array( 'webcomponent', 'iframe', 'script', 'link' );

	const SHORTCODE_ALIASES = array(
		'producto'    => 'product',
		'categoria'   => 'category',
		'modo'        => 'mode',
		'metodo'      => 'method',
		'texto'       => 'buttonText',
		'idioma'      => 'lang',
		'moneda'      => 'currency',
		'color'       => 'theme',
		'radio'       => 'radius',
		'resenas'     => 'reviews',
		'texto_boton' => 'buttonText',
	);

	public static function from_shortcode( $atts ) {
		$atts  = is_array( $atts ) ? $atts : array();
		$input = array();

		foreach ( $atts as $name => $value ) {
			$key           = isset( self::SHORTCODE_ALIASES[ $name ] ) ? self::SHORTCODE_ALIASES[ $name ] : $name;
			$input[ $key ] = $value;
		}

		return $input;
	}

	public static function resolve( array $input, array $defaults ) {
		$value = function ( $key ) use ( $input, $defaults ) {
			if ( isset( $input[ $key ] ) && '' !== trim( (string) $input[ $key ] ) ) {
				return trim( (string) $input[ $key ] );
			}

			return isset( $defaults[ $key ] ) && null !== $defaults[ $key ] ? trim( (string) $defaults[ $key ] ) : '';
		};

		$given = function ( $key ) use ( $input ) {
			return isset( $input[ $key ] ) && '' !== trim( (string) $input[ $key ] );
		};

		$mode   = in_array( $value( 'mode' ), self::MODES, true ) ? $value( 'mode' ) : 'producto';
		$method = in_array( $value( 'method' ), self::METHODS, true ) ? $value( 'method' ) : 'webcomponent';

		if ( $given( 'product' ) ) {
			$mode = 'producto';
		} elseif ( $given( 'category' ) ) {
			$mode = 'catalogo';
		}

		$product  = 'producto' === $mode ? self::code( $value( 'product' ) ) : '';
		$category = 'catalogo' === $mode ? self::text( $value( 'category' ), 120 ) : '';

		if ( 'producto' === $mode && '' === $product ) {
			$mode = 'catalogo';
		}

		$lang     = in_array( $value( 'lang' ), array( 'es', 'en' ), true ) ? $value( 'lang' ) : 'es';
		$currency = in_array( strtoupper( $value( 'currency' ) ), array( 'PEN', 'USD' ), true ) ? strtoupper( $value( 'currency' ) ) : 'PEN';
		$theme    = preg_match( '/^#?[0-9A-Fa-f]{6}$/', $value( 'theme' ) ) ? '#' . ltrim( $value( 'theme' ), '#' ) : '#0A3A73';
		$radius   = max( 0, min( 24, (int) ( '' === $value( 'radius' ) ? 10 : $value( 'radius' ) ) ) );
		$reviews  = in_array( strtolower( $value( 'reviews' ) ), array( '1', 'true', 'si', 'sí', 'yes' ), true );
		$button   = self::text( isset( $input['buttonText'] ) ? $input['buttonText'] : '', 60 );

		return array(
			'mode'       => $mode,
			'product'    => 'producto' === $mode ? $product : '',
			'category'   => 'catalogo' === $mode ? $category : '',
			'method'     => $method,
			'lang'       => $lang,
			'currency'   => $currency,
			'theme'      => strtoupper( $theme ),
			'radius'     => $radius,
			'reviews'    => $reviews,
			'buttonText' => '' !== $button ? $button : ( 'en' === $lang ? 'Book now' : 'Reservar' ),
		);
	}

	private static function code( $value ) {
		return substr( (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $value ), 0, 40 );
	}

	private static function text( $value, $max ) {
		$clean = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $value ) ) );

		return function_exists( 'mb_substr' ) ? mb_substr( $clean, 0, $max ) : substr( $clean, 0, $max );
	}
}
