<?php
/**
 * Uninstall cleanup for EOSITE Local Image Optimizer.
 *
 * @package EositeLocalImageOptimizer
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'eosite_lio_settings' );
delete_option( 'eosite_lio_stats' );
delete_option( 'eosite_lio_cron_cursor' );
delete_option( 'eosite_lio_folder_stats' );
delete_post_meta_by_key( '_eosite_lio_done' );
delete_post_meta_by_key( '_eosite_lio_saved_bytes' );
delete_post_meta_by_key( '_eosite_lio_formats' );
wp_clear_scheduled_hook( 'eosite_lio_cron_batch' );

$eosite_lio_uploads = wp_upload_dir();
$eosite_lio_basedir = isset( $eosite_lio_uploads['basedir'] ) ? (string) $eosite_lio_uploads['basedir'] : '';
if ( '' !== $eosite_lio_basedir ) {
	$eosite_lio_htaccess = trailingslashit( $eosite_lio_basedir ) . '.htaccess';
	if ( file_exists( $eosite_lio_htaccess ) && wp_is_writable( $eosite_lio_htaccess ) ) {
		if ( ! function_exists( 'insert_with_markers' ) && defined( 'ABSPATH' ) ) {
			$eosite_lio_misc = ABSPATH . 'wp-admin/includes/misc.php';
			if ( file_exists( $eosite_lio_misc ) ) {
				require_once $eosite_lio_misc;
			}
		}
		if ( function_exists( 'insert_with_markers' ) ) {
			insert_with_markers( $eosite_lio_htaccess, 'EOSITE Local Image Optimizer', array() );
		}
	}

	$eosite_lio_cache_dir = trailingslashit( $eosite_lio_basedir ) . 'eosite-lio-cache';
	if ( is_dir( $eosite_lio_cache_dir ) ) {
		try {
			$eosite_lio_it = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator( $eosite_lio_cache_dir, FilesystemIterator::SKIP_DOTS ),
				RecursiveIteratorIterator::CHILD_FIRST
			);
			foreach ( $eosite_lio_it as $eosite_lio_item ) {
				$eosite_lio_path = $eosite_lio_item->getPathname();
				if ( $eosite_lio_item->isFile() && preg_match( '/\.(?:avif|webp|tmp)$/i', $eosite_lio_path ) ) {
					wp_delete_file( $eosite_lio_path );
				}
			}
		} catch ( Exception $eosite_lio_err ) {
			// Ignore unreadable cache directory during uninstall.
		}
		if ( ! function_exists( 'WP_Filesystem' ) && defined( 'ABSPATH' ) ) {
			$eosite_lio_file_api = ABSPATH . 'wp-admin/includes/file.php';
			if ( file_exists( $eosite_lio_file_api ) ) {
				require_once $eosite_lio_file_api;
			}
		}
		if ( function_exists( 'WP_Filesystem' ) ) {
			WP_Filesystem( false, $eosite_lio_basedir, true );
			$eosite_lio_fs = isset( $GLOBALS['wp_filesystem'] ) ? $GLOBALS['wp_filesystem'] : null;
			if ( is_object( $eosite_lio_fs ) && method_exists( $eosite_lio_fs, 'rmdir' ) ) {
				$eosite_lio_fs->rmdir( $eosite_lio_cache_dir, true );
			}
		}
	}
}
