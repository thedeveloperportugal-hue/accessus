<?php
/**
 * Plugin Name:       Accessus – European Accessibility Act & WCAG Toolkit
 * Description:       Privacy-first accessibility scanning, fixes and EAA tooling for WordPress. All scans run on your site.
 * Version:           1.0.0
 * Requires at least: 6.9
 * Requires PHP:      7.4
 * Author:            Accessus
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       accessus
 * Domain Path:       /languages
 *
 * @package Accessus
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ACCESSUS_VERSION', '1.0.0' );
define( 'ACCESSUS_PLUGIN_FILE', __FILE__ );
define( 'ACCESSUS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ACCESSUS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

if ( ! file_exists( ACCESSUS_PLUGIN_DIR . 'vendor/autoload.php' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>';
			esc_html_e( 'Accessus is missing its dependencies. Run "composer install" in the plugin folder.', 'accessus' );
			echo '</p></div>';
		}
	);
	return;
}

require_once ACCESSUS_PLUGIN_DIR . 'vendor/autoload.php';

// Background jobs (M2-07). Loaded at file load: Action Scheduler picks the
// newest copy among the plugins that bundle it on plugins_loaded.
require_once ACCESSUS_PLUGIN_DIR . 'vendor/woocommerce/action-scheduler/action-scheduler.php';

// Booted at file load, before plugins_loaded, so it sees the current user being determined.
// Does nothing unless the request carries ?a11y_scan=.
\Accessus\Scan\ScanMode::from_globals()->boot();

register_activation_hook( __FILE__, array( \Accessus\Lifecycle\Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \Accessus\Lifecycle\Deactivator::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( \Accessus\Plugin::instance(), 'init' ) );
