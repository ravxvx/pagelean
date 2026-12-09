<?php
/**
 * Plugin Name:       PageLean – Elementor Speed Optimizer & Cleanup
 * Description:       Find out what slows down your Elementor pages, unload Elementor CSS & JS where it is not used, disable unused widgets and clean old revisions and leftover data – safely, with backups.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  elementor
 * Author:            SmartSite.ie
 * Author URI:        https://smartsite.ie/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       pagelean
 * Domain Path:       /languages
 *
 * @package PageLean
 */

defined( 'ABSPATH' ) || exit;

define( 'PAGELEAN_VERSION', '1.0.0' );
define( 'PAGELEAN_FILE', __FILE__ );
define( 'PAGELEAN_DIR', plugin_dir_path( __FILE__ ) );
define( 'PAGELEAN_URL', plugin_dir_url( __FILE__ ) );

require_once PAGELEAN_DIR . 'includes/class-pagelean-plugin.php';
require_once PAGELEAN_DIR . 'includes/class-pagelean-elementor.php';
require_once PAGELEAN_DIR . 'includes/class-pagelean-audit.php';
require_once PAGELEAN_DIR . 'includes/class-pagelean-health.php';
require_once PAGELEAN_DIR . 'includes/class-pagelean-backups.php';
require_once PAGELEAN_DIR . 'includes/class-pagelean-cleanup.php';
require_once PAGELEAN_DIR . 'includes/class-pagelean-optimizer.php';
require_once PAGELEAN_DIR . 'includes/class-pagelean-widgets.php';
require_once PAGELEAN_DIR . 'includes/class-pagelean-admin.php';

register_activation_hook( __FILE__, array( 'PageLean_Plugin', 'activate' ) );

add_action( 'plugins_loaded', array( 'PageLean_Plugin', 'init' ) );

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once PAGELEAN_DIR . 'includes/class-pagelean-cli.php';
	WP_CLI::add_command( 'pagelean', 'PageLean_CLI' );
}
