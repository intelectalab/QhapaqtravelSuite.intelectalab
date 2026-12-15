<?php

defined( 'ABSPATH' ) || exit;

final class Kipucontrol_Plugin {

	private static $button = null;

	public static function boot() {
		add_action( 'init', array( __CLASS__, 'init' ) );
		add_action( 'rest_api_init', array( 'Kipucontrol_Verification', 'register' ) );
		add_action( 'admin_menu', array( 'Kipucontrol_Settings', 'register' ) );
		add_action( 'admin_post_kipucontrol_connect', array( 'Kipucontrol_Settings', 'handle_connect' ) );
		add_action( 'admin_post_kipucontrol_sync', array( 'Kipucontrol_Settings', 'handle_sync' ) );
		add_action( 'admin_post_kipucontrol_disconnect', array( 'Kipucontrol_Settings', 'handle_disconnect' ) );
		add_action( Kipucontrol_Sync::CRON_HOOK, array( 'Kipucontrol_Sync', 'refresh' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_attribution' ) );
		add_filter( 'script_loader_tag', array( __CLASS__, 'script_tag' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( KIPUCONTROL_FILE ), array( 'Kipucontrol_Settings', 'link' ) );
	}

	public static function init() {
		add_shortcode( 'kipucontrol', array( __CLASS__, 'shortcode' ) );
		register_block_type( KIPUCONTROL_DIR . 'blocks/widget', array( 'render_callback' => array( __CLASS__, 'block' ) ) );
		wp_add_inline_script( 'kipucontrol-widget-editor-script', 'window.kipucontrolBlock = ' . wp_json_encode( self::editor_data() ) . ';', 'before' );
	}

	public static function activate() {
		if ( ! wp_next_scheduled( Kipucontrol_Sync::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', Kipucontrol_Sync::CRON_HOOK );
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( Kipucontrol_Sync::CRON_HOOK );
	}

	public static function shortcode( $atts ) {
		return self::output( Kipucontrol_Attributes::from_shortcode( $atts ) );
	}

	public static function block( $attributes ) {
		return self::output( is_array( $attributes ) ? $attributes : array() );
	}

	public static function enqueue_attribution() {
		wp_enqueue_script( 'kipucontrol-attribution', KIPUCONTROL_URL . 'assets/attribution.js', array(), KIPUCONTROL_VERSION, true );
	}

	public static function script_tag( $tag, $handle ) {
		if ( 'kipucontrol-widget' === $handle ) {
			return str_replace( '<script ', '<script type="module" ', $tag );
		}

		if ( 'kipucontrol-button' === $handle && is_array( self::$button ) ) {
			$attributes = '';

			foreach ( self::$button as $name => $value ) {
				$attributes .= sprintf( ' data-%s="%s"', sanitize_key( $name ), esc_attr( $value ) );
			}

			return str_replace( '<script ', '<script' . $attributes . ' ', $tag );
		}

		return $tag;
	}

	private static function output( array $input ) {
		$embed = Kipucontrol_Embed::build( $input, Kipucontrol_Connection::data(), current_user_can( 'manage_options' ) );

		foreach ( $embed['scripts'] as $script ) {
			if ( 'kipucontrol-button' === $script['handle'] ) {
				if ( null !== self::$button ) {
					continue;
				}

				self::$button = $script['data'];
			}

			wp_enqueue_script( $script['handle'], $script['src'], array(), null, true );
		}

		return $embed['html'];
	}

	private static function editor_data() {
		$data = Kipucontrol_Connection::data();

		return array(
			'connected'   => Kipucontrol_Connection::connected(),
			'product'     => Kipucontrol_Connection::product(),
			'products'    => isset( $data['products'] ) && is_array( $data['products'] ) ? array_values( $data['products'] ) : array(),
			'categories'  => isset( $data['categories'] ) && is_array( $data['categories'] ) ? array_values( $data['categories'] ) : array(),
			'defaults'    => isset( $data['defaults'] ) && is_array( $data['defaults'] ) ? $data['defaults'] : array(),
			'settingsUrl' => Kipucontrol_Settings::url(),
		);
	}
}
