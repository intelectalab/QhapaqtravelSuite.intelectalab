<?php
/**
 * Plugin Name:       KipuControl
 * Plugin URI:        https://kipucontrol.com
 * Description:       Inserta el widget de reservas de tu agencia con un bloque o un shortcode, verifica el dominio sin tocar el DNS y conserva el origen de la campaña en cada lead.
 * Version:           1.0.0
 * Requires at least: 6.1
 * Requires PHP:      7.4
 * Author:            KipuControl
 * Author URI:        https://kipucontrol.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kipucontrol
 */

defined( 'ABSPATH' ) || exit;

define( 'KIPUCONTROL_VERSION', '1.0.0' );
define( 'KIPUCONTROL_FILE', __FILE__ );
define( 'KIPUCONTROL_DIR', plugin_dir_path( __FILE__ ) );
define( 'KIPUCONTROL_URL', plugin_dir_url( __FILE__ ) );

require_once KIPUCONTROL_DIR . 'includes/class-kipucontrol-connection.php';
require_once KIPUCONTROL_DIR . 'includes/class-kipucontrol-api.php';
require_once KIPUCONTROL_DIR . 'includes/class-kipucontrol-sync.php';
require_once KIPUCONTROL_DIR . 'includes/class-kipucontrol-attributes.php';
require_once KIPUCONTROL_DIR . 'includes/class-kipucontrol-embed.php';
require_once KIPUCONTROL_DIR . 'includes/class-kipucontrol-verification.php';
require_once KIPUCONTROL_DIR . 'includes/class-kipucontrol-settings.php';
require_once KIPUCONTROL_DIR . 'includes/class-kipucontrol-plugin.php';

register_activation_hook( __FILE__, array( 'Kipucontrol_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Kipucontrol_Plugin', 'deactivate' ) );

Kipucontrol_Plugin::boot();
