<?php
/**
 * WP-CLI Commands for EOSITE ImageForge.
 *
 * @package EositeLocalImageOptimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Lio_Cli {

	/**
	 * Register WP-CLI commands when available.
	 */
	public static function init() {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
			return;
		}
		WP_CLI::add_command( 'eosite-lio status', array( __CLASS__, 'cmd_status' ) );
		WP_CLI::add_command( 'eosite-lio optimize', array( __CLASS__, 'cmd_optimize' ) );
	}

	/**
	 * Display codec support and optimization statistics.
	 */
	public static function cmd_status() {
		$codecs = Eosite_Lio_Engine::probe_codecs();
		$stats  = get_option( EOSITE_LIO_OPT_STATS, array( 'files' => 0, 'saved_bytes' => 0 ) );
		WP_CLI::line( 'EOSITE ImageForge v' . EOSITE_LIO_VERSION );
		WP_CLI::line( 'AVIF Support: ' . ( ( $codecs['imagick_avif'] || $codecs['gd_avif'] ) ? 'YES' : 'NO' ) );
		WP_CLI::line( 'WebP Support: ' . ( ( $codecs['imagick_webp'] || $codecs['gd_webp'] ) ? 'YES' : 'NO' ) );
		WP_CLI::line( sprintf( 'Variants Built: %d | Reclaimed: %.2f MB', (int) ( $stats['files'] ?? 0 ), ( (int) ( $stats['saved_bytes'] ?? 0 ) ) / 1048576 ) );
	}

	/**
	 * Optimize all unoptimized JPEG/PNG attachments in batches.
	 */
	public static function cmd_optimize() {
		$query = new WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => array( 'image/jpeg', 'image/png' ),
				'post_status'    => 'inherit',
				'posts_per_page' => 250,
				'fields'         => 'ids',
			)
		);
		$count = 0;
		foreach ( $query->posts as $att_id ) {
			$meta = wp_get_attachment_metadata( (int) $att_id );
			if ( is_array( $meta ) ) {
				Eosite_Lio_Engine::on_generate_metadata( $meta, (int) $att_id );
				++$count;
			}
		}
		WP_CLI::success( sprintf( 'Processed %d Media Library attachments.', $count ) );
	}
}
