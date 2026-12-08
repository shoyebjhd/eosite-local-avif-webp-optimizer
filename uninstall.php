<?php
/**
 * Uninstall cleanup for EOSITE ImageForge – Local AVIF & WebP Optimizer.
 *
 * @package EositeLocalImageOptimizer
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'eosite_lio_settings' );
delete_option( 'eosite_lio_stats' );
delete_option( 'eosite_lio_cron_cursor' );
delete_post_meta_by_key( '_eosite_lio_done' );
delete_post_meta_by_key( '_eosite_lio_saved_bytes' );
wp_clear_scheduled_hook( 'eosite_lio_cron_batch' );
