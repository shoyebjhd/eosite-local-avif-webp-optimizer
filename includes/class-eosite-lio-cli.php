<?php
/**
 * WP-CLI Commands for EOSITE Local Image Optimizer.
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
		WP_CLI::add_command( 'eosite-lio optimize-folders', array( __CLASS__, 'cmd_optimize_folders' ) );
		WP_CLI::add_command( 'eosite-lio cleanup-orphans', array( __CLASS__, 'cmd_cleanup_orphans' ) );
		WP_CLI::add_command( 'eosite-lio recount', array( __CLASS__, 'cmd_recount' ) );
		WP_CLI::add_command( 'eosite-lio revert', array( __CLASS__, 'cmd_revert' ) );
		WP_CLI::add_command( 'eosite-lio audit', array( __CLASS__, 'cmd_audit' ) );
	}

	/**
	 * Display codec support, coverage, and optimization statistics.
	 */
	public static function cmd_status() {
		$codecs  = Eosite_Lio_Engine::probe_codecs();
		$stats   = get_option( EOSITE_LIO_OPT_STATS, array( 'files' => 0, 'saved_bytes' => 0 ) );
		$folders = get_option( EOSITE_LIO_OPT_FOLDERS, array( 'files' => 0, 'saved_bytes' => 0 ) );
		$counts  = Eosite_Lio_Engine::get_library_counts();

		WP_CLI::line( 'EOSITE Local Image Optimizer v' . EOSITE_LIO_VERSION );
		WP_CLI::line( 'AVIF Support: ' . ( ( $codecs['imagick_avif'] || $codecs['gd_avif'] ) ? 'YES' : 'NO' ) );
		WP_CLI::line( 'WebP Support: ' . ( ( $codecs['imagick_webp'] || $codecs['gd_webp'] ) ? 'YES' : 'NO' ) );
		WP_CLI::line( sprintf( 'Library Coverage: %d%% (%d / %d attachments)', $counts['cov_pct'], $counts['optimized'], $counts['total'] ) );
		WP_CLI::line( sprintf( 'Variants Built: %d | Reclaimed: %.2f MB', (int) ( $stats['files'] ?? 0 ), ( (int) ( $stats['saved_bytes'] ?? 0 ) ) / 1048576 ) );
		WP_CLI::line( sprintf( 'Theme/Folder Variants: %d', (int) ( $folders['files'] ?? 0 ) ) );
	}

	/**
	 * Optimize all JPEG/PNG attachments across the entire Media Library using ID cursor pagination.
	 *
	 * ## OPTIONS
	 *
	 * [--force]
	 * : Re-encode existing AVIF/WebP variants with current quality settings.
	 *
	 * [--batch=<number>]
	 * : Attachments to process per query batch (default 100).
	 *
	 * @param array<int, string>   $args       Positional args.
	 * @param array<string, mixed> $assoc_args Flag args.
	 */
	public static function cmd_optimize( $args, $assoc_args ) {
		unset( $args );
		$force      = isset( $assoc_args['force'] );
		$batch_size = isset( $assoc_args['batch'] ) ? max( 10, min( 500, absint( $assoc_args['batch'] ) ) ) : 100;
		$last_id    = 0;
		$count      = 0;

		do {
			$q_args = array(
				'post_type'      => 'attachment',
				'post_mime_type' => array( 'image/jpeg', 'image/png' ),
				'post_status'    => 'inherit',
				'posts_per_page' => $batch_size,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'fields'         => 'ids',
			);
			if ( ! $force ) {
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- WP-CLI unoptimized scan.
				$q_args['meta_query'] = array(
					array(
						'key'     => '_eosite_lio_done',
						'compare' => 'NOT EXISTS',
					),
				);
			}
			$where_filter = static function ( $where ) use ( $last_id ) {
				global $wpdb;
				if ( $last_id > 0 && isset( $wpdb->posts ) ) {
					$where .= $wpdb->prepare( ' AND %i.ID > %d', $wpdb->posts, $last_id );
				}
				return $where;
			};
			add_filter( 'posts_where', $where_filter );
			$query = new WP_Query( $q_args );
			remove_filter( 'posts_where', $where_filter );

			if ( empty( $query->posts ) ) {
				break;
			}

			foreach ( $query->posts as $att_id ) {
				$att_id  = (int) $att_id;
				$last_id = max( $last_id, $att_id );
				$meta    = wp_get_attachment_metadata( $att_id );
				if ( is_array( $meta ) ) {
					Eosite_Lio_Engine::optimize_attachment( $att_id, $meta, $force );
				} else {
					update_post_meta( $att_id, '_eosite_lio_done', 1 );
				}
				++$count;
			}
		} while ( count( $query->posts ) >= $batch_size );

		WP_CLI::success( sprintf( 'Processed %d Media Library attachments.', $count ) );
	}

	/**
	 * Optimize static images inside active theme and approved uploads subfolders (theme variants stored in uploads/eosite-lio-cache/).
	 *
	 * ## OPTIONS
	 *
	 * [--force]
	 * : Re-encode existing AVIF/WebP variants.
	 *
	 * @param array<int, string>   $args       Positional args.
	 * @param array<string, mixed> $assoc_args Flag args.
	 */
	public static function cmd_optimize_folders( $args, $assoc_args ) {
		unset( $args );
		$force = isset( $assoc_args['force'] );
		$res   = Eosite_Lio_Engine::optimize_custom_folders( $force, 1000 );
		WP_CLI::success(
			sprintf(
				'Built %d variants across %d scanned theme/folder images (%.1f KB reclaimed).',
				$res['converted'],
				$res['scanned'],
				$res['reclaimed_kb']
			)
		);
	}

	/**
	 * Remove orphaned .avif/.webp variants whose source JPEG/PNG no longer exists.
	 */
	public static function cmd_cleanup_orphans() {
		$res = Eosite_Lio_Engine::cleanup_orphans();
		WP_CLI::success(
			sprintf(
				'Removed %d orphaned variants (%.1f KB reclaimed across %d scanned files).',
				$res['removed'],
				$res['reclaimed_bytes'] / 1024,
				$res['scanned']
			)
		);
	}

	/**
	 * Recalculate global and attachment statistics directly from disk files.
	 */
	public static function cmd_recount() {
		$res = Eosite_Lio_Engine::recalculate_all_stats();
		WP_CLI::success(
			sprintf(
				'Recounted %d next-gen files (%.2f MB reclaimed) across %d attachments.',
				$res['files'],
				$res['saved_bytes'] / 1048576,
				$res['attachments']
			)
		);
	}

	/**
	 * Remove all generated AVIF/WebP variants while preserving original uploads.
	 */
	public static function cmd_revert() {
		$total_files = 0;
		$total_posts = 0;
		do {
			$res          = Eosite_Lio_Engine::revert_all_batch( 1 );
			$total_files += (int) $res['reverted_files'];
			$total_posts += (int) $res['reverted_posts'];
		} while ( ! empty( $res['has_more'] ) );

		WP_CLI::success( sprintf( 'Reverted %d attachments (%d AVIF/WebP files deleted). Originals intact.', $total_posts, $total_files ) );
	}

	/**
	 * Audit rendered front-page HTML for Core Web Vitals LCP/CLS image readiness.
	 */
	public static function cmd_audit() {
		$res = Eosite_Lio_Health::audit_front_page();
		WP_CLI::line( sprintf( 'CWV Image Score: %d/100 (source: %s)', $res['score'], $res['source'] ) );
		WP_CLI::line( sprintf( 'Images: %d | Next-Gen Ready: %d | Missing Dimensions: %d', $res['total_images'], $res['nextgen_ready'], $res['missing_dimensions'] ) );
		WP_CLI::line( sprintf( 'Hero fetchpriority="high": %s | Hero lazy-load conflict: %s', $res['hero_has_fetchpriority'] ? 'YES' : 'NO', $res['hero_lazy_conflict'] ? 'YES' : 'NO' ) );
		if ( ! empty( $res['items'] ) ) {
			foreach ( $res['items'] as $item ) {
				WP_CLI::line( sprintf( ' - [%s] %s: %s', $item['ok'] ? 'OK' : 'WARN', $item['src'], $item['note'] ) );
			}
		}
	}
}
