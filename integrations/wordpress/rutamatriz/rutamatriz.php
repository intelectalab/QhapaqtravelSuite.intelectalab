<?php
/**
 * Plugin Name:       RutaMatriz
 * Plugin URI:        https://rutamatriz.com
 * Description:       Inserta el widget de reservas de tu agencia con un bloque o un shortcode, verifica el dominio sin tocar el DNS y conserva el origen de la campaña en cada lead.
 * Version:           1.0.0
 * Requires at least: 6.1
 * Requires PHP:      7.4
 * Author:            RutaMatriz
 * Author URI:        https://rutamatriz.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       rutamatriz
 */

defined( 'ABSPATH' ) || exit;

define( 'RUTAMATRIZ_VERSION', '1.0.0' );
define( 'RUTAMATRIZ_FILE', __FILE__ );
define( 'RUTAMATRIZ_DIR', plugin_dir_path( __FILE__ ) );
define( 'RUTAMATRIZ_URL', plugin_dir_url( __FILE__ ) );

require_once RUTAMATRIZ_DIR . 'includes/class-rutamatriz-connection.php';
require_once RUTAMATRIZ_DIR . 'includes/class-rutamatriz-api.php';
require_once RUTAMATRIZ_DIR . 'includes/class-rutamatriz-sync.php';
require_once RUTAMATRIZ_DIR . 'includes/class-rutamatriz-attributes.php';
require_once RUTAMATRIZ_DIR . 'includes/class-rutamatriz-embed.php';
require_once RUTAMATRIZ_DIR . 'includes/class-rutamatriz-verification.php';
require_once RUTAMATRIZ_DIR . 'includes/class-rutamatriz-settings.php';
require_once RUTAMATRIZ_DIR . 'includes/class-rutamatriz-plugin.php';

register_activation_hook( __FILE__, array( 'Rutamatriz_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Rutamatriz_Plugin', 'deactivate' ) );

Rutamatriz_Plugin::boot();
