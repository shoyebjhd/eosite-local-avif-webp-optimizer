<?php
/**
 * Plugin Name:       EOSITE Local Image Optimizer
 * Plugin URI:        https://eosite.com/open-source/
 * Description:       Unlimited local AVIF and WebP image optimization via Imagick or PHP GD with content-aware PNG/photo encoding, ICC color profile preservation, full-site block & WooCommerce delivery, visual split-slider inspector, Core Web Vitals LCP/CLS auditor, and WordPress Abilities API integration.
 * Version:           3.1.1
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Abdullah Al Shoyeb
 * Author URI:        https://eosite.com/about/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       eosite-local-image-optimizer
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EOSITE_LIO_VERSION', '3.1.1' );
define( 'EOSITE_LIO_PATH', plugin_dir_path( __FILE__ ) );
define( 'EOSITE_LIO_URL', plugin_dir_url( __FILE__ ) );
define( 'EOSITE_LIO_BASENAME', plugin_basename( __FILE__ ) );
define( 'EOSITE_LIO_OPT_CFG', 'eosite_lio_settings' );
define( 'EOSITE_LIO_OPT_STATS', 'eosite_lio_stats' );
define( 'EOSITE_LIO_OPT_CURSOR', 'eosite_lio_cron_cursor' );
define( 'EOSITE_LIO_OPT_FOLDERS', 'eosite_lio_folder_stats' );

require_once EOSITE_LIO_PATH . 'includes/class-eosite-lio-engine.php';
require_once EOSITE_LIO_PATH . 'includes/class-eosite-lio-health.php';
require_once EOSITE_LIO_PATH . 'includes/class-eosite-lio-rest.php';
require_once EOSITE_LIO_PATH . 'includes/class-eosite-lio-admin.php';
require_once EOSITE_LIO_PATH . 'includes/class-eosite-lio-cli.php';

/**
 * Retrieve EOSITE Local Image Optimizer settings merged with defaults.
 *
 * @return array<string, mixed>
 */
function eosite_lio_get_settings() {
	return Eosite_Lio_Engine::get_settings();
}

/**
 * Activation hook: seed non-autoloaded defaults cleanly.
 */
function eosite_lio_activate() {
	if ( false === get_option( EOSITE_LIO_OPT_CFG, false ) ) {
		add_option( EOSITE_LIO_OPT_CFG, Eosite_Lio_Engine::get_default_settings(), '', false );
	}
	if ( false === get_option( EOSITE_LIO_OPT_STATS, false ) ) {
		add_option( EOSITE_LIO_OPT_STATS, array( 'files' => 0, 'saved_bytes' => 0 ), '', false );
	}
	if ( false === get_option( EOSITE_LIO_OPT_FOLDERS, false ) ) {
		add_option( EOSITE_LIO_OPT_FOLDERS, array( 'files' => 0, 'saved_bytes' => 0, 'scanned' => 0, 'last_run' => '' ), '', false );
	}
}
register_activation_hook( __FILE__, 'eosite_lio_activate' );

/**
 * Deactivation hook: clear scheduled background worker cleanly.
 */
function eosite_lio_deactivate() {
	wp_clear_scheduled_hook( 'eosite_lio_cron_batch' );
}
register_deactivation_hook( __FILE__, 'eosite_lio_deactivate' );

/**
 * Boot plugin modules.
 */
function eosite_lio_boot() {
	Eosite_Lio_Engine::init();
	Eosite_Lio_Health::init();
	Eosite_Lio_Rest::init();
	if ( is_admin() ) {
		Eosite_Lio_Admin::init();
	}
	Eosite_Lio_Cli::init();
}
add_action( 'plugins_loaded', 'eosite_lio_boot' );
