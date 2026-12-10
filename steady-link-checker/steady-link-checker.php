<?php
/**
 * Plugin Name:       Steady Link Checker
 * Plugin URI:        https://kuraihinote.github.io/steady-link-checker/
 * Description:       Finds broken links and images in your content without false alarms, accounts or cloud services. Runs on your own server in small, gentle batches.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            kuraihinote
 * Author URI:        https://kuraihinote.github.io/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       steady-link-checker
 *
 * @package SteadyLinkChecker
 */

defined( 'ABSPATH' ) || exit;

define( 'STEADY_LC_VERSION', '1.0.0' );
define( 'STEADY_LC_FILE', __FILE__ );
define( 'STEADY_LC_DIR', plugin_dir_path( __FILE__ ) );
define( 'STEADY_LC_URL', plugin_dir_url( __FILE__ ) );

require_once STEADY_LC_DIR . 'includes/class-steady-lc-settings.php';
require_once STEADY_LC_DIR . 'includes/class-steady-lc-db.php';
require_once STEADY_LC_DIR . 'includes/class-steady-lc-html.php';
require_once STEADY_LC_DIR . 'includes/class-steady-lc-source.php';
require_once STEADY_LC_DIR . 'includes/class-steady-lc-source-posts.php';
require_once STEADY_LC_DIR . 'includes/class-steady-lc-checker.php';
require_once STEADY_LC_DIR . 'includes/class-steady-lc-scanner.php';
require_once STEADY_LC_DIR . 'includes/class-steady-lc-admin.php';
require_once STEADY_LC_DIR . 'includes/class-steady-lc-plugin.php';

register_activation_hook( __FILE__, array( 'Steady_LC_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Steady_LC_Plugin', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'Steady_LC_Plugin', 'instance' ) );
