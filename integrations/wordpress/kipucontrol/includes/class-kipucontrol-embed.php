<?php

defined( 'ABSPATH' ) || exit;

final class Kipucontrol_Embed {

	public static function build( array $input, array $data, $can_manage = false ) {
		if ( empty( $data['public_key'] ) || empty( $data['host'] ) ) {
			return array(
				'html'    => $can_manage ? self::notice( __( 'El widget todavía no está conectado. Pega la clave de conexión en Ajustes › Widget de reservas.', 'kipucontrol' ) ) : '',
				'scripts' => array(),
			);
		}

		$defaults = isset( $data['defaults'] ) && is_array( $data['defaults'] ) ? $data['defaults'] : array();
		$options  = Kipucontrol_Attributes::resolve( $input, $defaults );
		$catalog  = 'catalogo' === $options['mode'];
		$host     = rtrim( (string) $data['host'], '/' );

		if ( 'iframe' === $options['method'] ) {
			return array(
				'html'    => sprintf(
					'<div class="kipucontrol-widget"><iframe src="%1$s" title="%2$s" loading="lazy" allow="payment" data-kipucontrol-propagate style="width:100%%;min-height:%3$dpx;border:0;border-radius:%4$dpx"></iframe></div>',
					esc_url( self::url( $host, $options, (string) $data['public_key'] ) ),
					esc_attr( self::title( $options ) ),
					$catalog ? 520 : 760,
					(int) $options['radius']
				),
				'scripts' => array(),
			);
		}

		if ( 'link' === $options['method'] ) {
			return array(
				'html'    => sprintf(
					'<a class="wp-element-button kipucontrol-link" href="%1$s" target="_blank" rel="noopener" data-kipucontrol-propagate>%2$s</a>',
					esc_url( self::url( $host, $options, (string) $data['public_key'] ) ),
					esc_html( $options['buttonText'] )
				),
				'scripts' => array(),
			);
		}

		if ( 'script' === $options['method'] ) {
			return array(
				'html'    => sprintf( '<button type="button" class="wp-element-button kipucontrol-button" data-kipucontrol-open>%s</button>', esc_html( $options['buttonText'] ) ),
				'scripts' => array(
					array(
						'handle' => 'kipucontrol-button',
						'src'    => (string) $data['button_script'],
						'module' => false,
						'data'   => self::button_data( $options, (string) $data['public_key'], $host, (string) $data['button_script'] ),
					),
				),
			);
		}

		$tag   = $catalog ? 'kipucontrol-catalog' : 'kipucontrol-booking';
		$attrs = array( 'key' => (string) $data['public_key'] );

		if ( $catalog && '' !== $options['category'] ) {
			$attrs['category'] = $options['category'];
		}

		if ( ! $catalog ) {
			$attrs['product'] = $options['product'];
		}

		$attrs['lang']     = $options['lang'];
		$attrs['currency'] = $options['currency'];
		$attrs['theme']    = $options['theme'];
		$attrs['radius']   = (string) $options['radius'];

		if ( $options['reviews'] ) {
			$attrs['reviews'] = '1';
		}

		if ( self::origin( (string) $data['script'] ) !== self::origin( $host ) ) {
			$attrs['host'] = $host;
		}

		return array(
			'html'    => sprintf( '<div class="kipucontrol-widget"><%1$s%2$s></%1$s></div>', $tag, self::attributes( $attrs ) ),
			'scripts' => array(
				array(
					'handle' => 'kipucontrol-widget',
					'src'    => (string) $data['script'],
					'module' => true,
					'data'   => array(),
				),
			),
		);
	}

	public static function url( $host, array $options, $key ) {
		$query = array(
			'key'      => $key,
			'lang'     => $options['lang'],
			'currency' => $options['currency'],
			'theme'    => ltrim( $options['theme'], '#' ),
			'radius'   => (string) $options['radius'],
			'reviews'  => $options['reviews'] ? '1' : '0',
		);

		if ( 'catalogo' === $options['mode'] && '' !== $options['category'] ) {
			$query['category'] = $options['category'];
		}

		$path = 'catalogo' === $options['mode'] ? 'catalogo' : rawurlencode( $options['product'] );

		return rtrim( $host, '/' ) . '/widget/' . $path . '?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 );
	}

	private static function button_data( array $options, $key, $host, $script ) {
		$data = array(
			'key'      => $key,
			'lang'     => $options['lang'],
			'currency' => $options['currency'],
			'theme'    => $options['theme'],
			'radius'   => (string) $options['radius'],
		);

		if ( 'producto' === $options['mode'] ) {
			$data['product'] = $options['product'];
		}

		if ( $options['reviews'] ) {
			$data['reviews'] = '1';
		}

		if ( self::origin( $script ) !== self::origin( $host ) ) {
			$data['host'] = $host;
		}

		return $data;
	}

	private static function title( array $options ) {
		if ( 'en' === $options['lang'] ) {
			return 'catalogo' === $options['mode'] ? 'Tour catalog' : 'Online booking';
		}

		return 'catalogo' === $options['mode'] ? 'Catálogo de viajes' : 'Reserva en línea';
	}

	private static function attributes( array $attrs ) {
		$html = '';

		foreach ( $attrs as $name => $value ) {
			$html .= sprintf( ' %s="%s"', $name, esc_attr( $value ) );
		}

		return $html;
	}

	private static function origin( $url ) {
		$parts = wp_parse_url( $url );

		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return '';
		}

		return strtolower( ( isset( $parts['scheme'] ) ? $parts['scheme'] : 'https' ) . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' ) );
	}

	private static function notice( $message ) {
		return sprintf( '<p class="kipucontrol-notice" style="padding:12px 14px;border:1px dashed #c3c4c7;border-radius:8px;color:#50575e">%s</p>', esc_html( $message ) );
	}
}
