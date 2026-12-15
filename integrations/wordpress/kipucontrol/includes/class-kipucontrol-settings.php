<?php

defined( 'ABSPATH' ) || exit;

final class Kipucontrol_Settings {

	const PAGE = 'kipucontrol';

	const NOTICE = 'kipucontrol_notice';

	public static function register() {
		add_options_page(
			sprintf( __( 'Widget de reservas · %s', 'kipucontrol' ), Kipucontrol_Connection::product() ),
			__( 'Widget de reservas', 'kipucontrol' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	public static function link( array $links ) {
		array_unshift( $links, sprintf( '<a href="%s">%s</a>', esc_url( self::url() ), esc_html__( 'Ajustes', 'kipucontrol' ) ) );

		return $links;
	}

	public static function url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'options-general.php' ) );
	}

	public static function handle_connect() {
		self::guard( 'kipucontrol_connect' );
		$code   = isset( $_POST['kipucontrol_code'] ) ? sanitize_text_field( wp_unslash( $_POST['kipucontrol_code'] ) ) : '';
		$result = Kipucontrol_Sync::connect( $code );
		self::finish( $result, __( 'Sitio conectado.', 'kipucontrol' ) );
	}

	public static function handle_sync() {
		self::guard( 'kipucontrol_sync' );
		$result = Kipucontrol_Sync::refresh();
		self::finish( null === $result ? new WP_Error( 'kipucontrol_not_connected', __( 'Primero conecta el sitio con su clave.', 'kipucontrol' ) ) : $result, __( 'Datos actualizados desde tu cuenta.', 'kipucontrol' ) );
	}

	public static function handle_disconnect() {
		self::guard( 'kipucontrol_disconnect' );
		Kipucontrol_Connection::forget();
		self::finish( array(), __( 'Sitio desconectado. Los bloques y shortcodes quedan en tus páginas, pero no muestran el widget hasta que vuelvas a conectar.', 'kipucontrol' ) );
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$data      = Kipucontrol_Connection::data();
		$connected = Kipucontrol_Connection::connected();
		$notice    = get_transient( self::NOTICE . '_' . get_current_user_id() );
		delete_transient( self::NOTICE . '_' . get_current_user_id() );

		echo '<div class="wrap">';
		printf( '<h1>%s</h1>', esc_html( sprintf( __( 'Widget de reservas · %s', 'kipucontrol' ), Kipucontrol_Connection::product() ) ) );

		if ( is_array( $notice ) && ! empty( $notice['message'] ) ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', 'error' === $notice['type'] ? 'error' : 'success', esc_html( $notice['message'] ) );
		}

		if ( $connected && Kipucontrol_Connection::update_available() ) {
			printf(
				'<div class="notice notice-warning"><p>%s</p></div>',
				esc_html( sprintf( __( 'Hay una versión nueva del plugin (%1$s). Descárgala en Canales › Integración web de %2$s y súbela en Plugins › Añadir nuevo.', 'kipucontrol' ), $data['latest_version'], Kipucontrol_Connection::product() ) )
			);
		}

		if ( $connected ) {
			self::render_connected( $data );
		} else {
			self::render_connect();
		}

		self::render_usage( $data );
		echo '</div>';
	}

	private static function render_connect() {
		echo '<div class="card" style="max-width:720px">';
		printf( '<h2>%s</h2>', esc_html__( 'Conecta tu sitio', 'kipucontrol' ) );
		printf( '<p>%s</p>', esc_html( sprintf( __( 'En %s ve a Canales › Integración web › Métodos, pulsa «Generar clave» en la tarjeta de WordPress y pégala aquí. El dominio se verifica solo: no tienes que tocar el DNS.', 'kipucontrol' ), Kipucontrol_Connection::product() ) ) );
		printf( '<form method="post" action="%s">', esc_url( admin_url( 'admin-post.php' ) ) );
		wp_nonce_field( 'kipucontrol_connect' );
		echo '<input type="hidden" name="action" value="kipucontrol_connect">';
		printf( '<p><label for="kipucontrol_code"><strong>%s</strong></label></p>', esc_html__( 'Clave de conexión', 'kipucontrol' ) );
		echo '<p><input type="password" id="kipucontrol_code" name="kipucontrol_code" class="large-text code" autocomplete="off" spellcheck="false" required></p>';
		submit_button( __( 'Conectar', 'kipucontrol' ) );
		echo '</form></div>';
	}

	private static function render_connected( array $data ) {
		$domain   = isset( $data['domain'] ) && is_array( $data['domain'] ) ? $data['domain'] : array();
		$verified = isset( $domain['status'] ) && 'verificado' === $domain['status'];
		$rows     = array(
			__( 'Agencia', 'kipucontrol' )           => isset( $data['agency'] ) ? $data['agency'] : '',
			__( 'Dominio', 'kipucontrol' )           => isset( $domain['domain'] ) ? $domain['domain'] : '',
			__( 'Estado del dominio', 'kipucontrol' ) => $verified ? __( 'Verificado: el widget ya responde en este sitio', 'kipucontrol' ) : __( 'Pendiente de verificación', 'kipucontrol' ),
			__( 'Clave', 'kipucontrol' )             => isset( $data['hint'] ) ? '…' . $data['hint'] : '',
			__( 'Última sincronización', 'kipucontrol' ) => isset( $data['synced_at'] ) ? self::date( $data['synced_at'] ) : '',
		);

		echo '<div class="card" style="max-width:720px">';
		printf( '<h2>%s</h2>', esc_html__( 'Conexión', 'kipucontrol' ) );
		echo '<table class="form-table" role="presentation"><tbody>';

		foreach ( $rows as $label => $value ) {
			printf( '<tr><th scope="row">%1$s</th><td>%2$s</td></tr>', esc_html( $label ), esc_html( (string) $value ) );
		}

		echo '</tbody></table>';

		if ( ! $verified && ! empty( $data['last_note'] ) ) {
			printf( '<p class="description">%s</p>', esc_html( $data['last_note'] ) );
		}

		echo '<p style="display:flex;gap:8px">';
		self::button( 'kipucontrol_sync', $verified ? __( 'Sincronizar ahora', 'kipucontrol' ) : __( 'Verificar de nuevo', 'kipucontrol' ), 'secondary' );
		self::button( 'kipucontrol_disconnect', __( 'Desconectar', 'kipucontrol' ), 'delete' );
		echo '</p>';
		printf( '<p class="description">%s</p>', esc_html__( 'Cada día el plugin trae los cambios de tu cuenta, como una clave pública nueva o los productos publicados.', 'kipucontrol' ) );
		echo '</div>';
	}

	private static function render_usage( array $data ) {
		$products = isset( $data['products'] ) && is_array( $data['products'] ) ? $data['products'] : array();
		$example  = ! empty( $products[0]['code'] ) ? (string) $products[0]['code'] : 'CODIGO';

		echo '<div class="card" style="max-width:720px">';
		printf( '<h2>%s</h2>', esc_html__( 'Cómo mostrar el widget', 'kipucontrol' ) );
		printf( '<p>%s</p>', esc_html__( 'En el editor de bloques busca «Widget de reservas». En temas clásicos o constructores de páginas usa el shortcode:', 'kipucontrol' ) );
		echo '<p><code>[kipucontrol]</code></p>';
		printf( '<p><code>[kipucontrol producto="%s"]</code></p>', esc_html( $example ) );
		echo '<p><code>[kipucontrol modo="catalogo" categoria="Aventura"]</code></p>';
		echo '<p><code>[kipucontrol metodo="script" texto="Reservar ahora"]</code></p>';
		printf( '<p class="description">%s</p>', esc_html__( 'Sin atributos se usan los valores configurados en tu cuenta. Métodos: webcomponent, iframe, script (botón que abre el widget) y link (enlace directo).', 'kipucontrol' ) );
		echo '</div>';
	}

	private static function button( $action, $label, $tone ) {
		printf( '<form method="post" action="%s">', esc_url( admin_url( 'admin-post.php' ) ) );
		wp_nonce_field( $action );
		printf( '<input type="hidden" name="action" value="%s">', esc_attr( $action ) );
		printf( '<button type="submit" class="button %1$s">%2$s</button>', 'delete' === $tone ? 'button-link-delete' : 'button-secondary', esc_html( $label ) );
		echo '</form>';
	}

	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permiso para cambiar estos ajustes.', 'kipucontrol' ), 403 );
		}

		check_admin_referer( $action );
	}

	private static function finish( $result, $success ) {
		$error = is_wp_error( $result );
		set_transient(
			self::NOTICE . '_' . get_current_user_id(),
			array(
				'type'    => $error ? 'error' : 'success',
				'message' => $error ? $result->get_error_message() : $success,
			),
			60
		);
		wp_safe_redirect( self::url() );
		exit;
	}

	private static function date( $value ) {
		$time = strtotime( (string) $value );

		return false === $time ? '' : wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time );
	}
}
