<?php
/**
 * Authenticated REST API Endpoints for EOSITE Local Image Optimizer.
 *
 * @package EositeLocalImageOptimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Lio_Rest {

	/**
	 * Register REST routes.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Capability check for all admin optimization actions.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Register Local Image Optimizer REST routes.
	 */
	public static function register_routes() {
		register_rest_route(
			'eosite-lio/v1',
			'/bulk-step',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'callback'            => array( __CLASS__, 'handle_bulk_step' ),
			)
		);

		register_rest_route(
			'eosite-lio/v1',
			'/revert-all',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'callback'            => array( __CLASS__, 'handle_revert_all' ),
			)
		);

		register_rest_route(
			'eosite-lio/v1',
			'/recount-stats',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'callback'            => array( __CLASS__, 'handle_recount_stats' ),
			)
		);

		register_rest_route(
			'eosite-lio/v1',
			'/toggle-cron',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'callback'            => array( __CLASS__, 'handle_toggle_cron' ),
			)
		);

		register_rest_route(
			'eosite-lio/v1',
			'/convert-single',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'callback'            => array( __CLASS__, 'handle_convert_single' ),
			)
		);

		register_rest_route(
			'eosite-lio/v1',
			'/preview-compare',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'callback'            => array( __CLASS__, 'handle_preview_compare' ),
			)
		);

		register_rest_route(
			'eosite-lio/v1',
			'/cleanup-orphans',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'callback'            => array( __CLASS__, 'handle_cleanup_orphans' ),
			)
		);

		register_rest_route(
			'eosite-lio/v1',
			'/bulk-pause',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'callback'            => array( __CLASS__, 'handle_bulk_pause' ),
			)
		);

		register_rest_route(
			'eosite-lio/v1',
			'/optimize-folders',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'callback'            => array( __CLASS__, 'handle_optimize_folders' ),
			)
		);

		register_rest_route(
			'eosite-lio/v1',
			'/audit-cwv',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'callback'            => array( __CLASS__, 'handle_audit_cwv' ),
			)
		);

		register_rest_route(
			'eosite-lio/v1',
			'/htaccess-toggle',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'callback'            => array( __CLASS__, 'handle_htaccess_toggle' ),
			)
		);

		register_rest_route(
			'eosite-lio/v1',
			'/blueprint',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'permission_callback' => array( __CLASS__, 'can_manage' ),
					'callback'            => array( __CLASS__, 'handle_export_blueprint' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'permission_callback' => array( __CLASS__, 'can_manage' ),
					'callback'            => array( __CLASS__, 'handle_import_blueprint' ),
				),
			)
		);
	}

	/**
	 * Chunked Media Library optimization step with ID cursor and force re-encode mode.
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_bulk_step( WP_REST_Request $req ) {
		$body    = $req->get_json_params();
		$body    = is_array( $body ) ? $body : array();
		$mode    = ( isset( $body['mode'] ) && 'force' === $body['mode'] ) ? 'force' : 'unoptimized';
		$last_id = absint( $body['last_id'] ?? 0 );
		$limit   = isset( $body['batch_size'] ) ? max( 1, min( 12, absint( $body['batch_size'] ) ) ) : 6;
		$force   = ( 'force' === $mode );

		$args = array(
			'post_type'      => 'attachment',
			'post_mime_type' => array( 'image/jpeg', 'image/png' ),
			'post_status'    => 'inherit',
			'posts_per_page' => $limit,
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'fields'         => 'ids',
		);

		if ( 'unoptimized' === $mode ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin bulk optimization query (LIMIT 6).
			$args['meta_query'] = array(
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
		$query = new WP_Query( $args );
		remove_filter( 'posts_where', $where_filter );

		$done_count = 0;
		$items      = array();
		$next_id    = $last_id;

		foreach ( $query->posts as $att_id ) {
			$att_id       = (int) $att_id;
			$next_id      = max( $next_id, $att_id );
			$file         = get_attached_file( $att_id );
			$meta         = wp_get_attachment_metadata( $att_id );
			$before_bytes = (int) get_post_meta( $att_id, '_eosite_lio_saved_bytes', true );
			if ( is_array( $meta ) ) {
				Eosite_Lio_Engine::optimize_attachment( $att_id, $meta, $force );
			} else {
				update_post_meta( $att_id, '_eosite_lio_done', 1 );
			}
			++$done_count;
			$after_bytes = (int) get_post_meta( $att_id, '_eosite_lio_saved_bytes', true );
			$items[]     = array(
				'id'       => $att_id,
				'filename' => $file ? basename( $file ) : ( '#' . $att_id ),
				'orig_kb'  => ( $file && file_exists( $file ) ) ? round( (float) filesize( $file ) / 1024, 1 ) : 0,
				'saved_kb' => round( max( 0, $after_bytes ) / 1024, 1 ),
				'delta_kb' => round( ( $after_bytes - $before_bytes ) / 1024, 1 ),
				'avif'     => (bool) ( $file && file_exists( $file . '.avif' ) ),
				'webp'     => (bool) ( $file && file_exists( $file . '.webp' ) ),
			);
		}

		$counts    = Eosite_Lio_Engine::get_library_counts();
		$stats     = get_option( EOSITE_LIO_OPT_STATS, array( 'files' => 0, 'saved_bytes' => 0 ) );
		$remaining = max( 0, (int) $query->found_posts - count( $query->posts ) );

		return rest_ensure_response(
			array(
				'mode'              => $mode,
				'processed'         => $done_count,
				'remaining'         => $remaining,
				'has_more'          => $remaining > 0 && $done_count > 0,
				'next_cursor'       => $next_id,
				'total_library'     => $counts['total'],
				'optimized_library' => $counts['optimized'],
				'coverage_pct'      => $counts['cov_pct'],
				'items'             => $items,
				'total_files'       => (int) ( $stats['files'] ?? 0 ),
				'total_mb'          => round( ( (int) ( $stats['saved_bytes'] ?? 0 ) ) / 1048576, 2 ),
			)
		);
	}

	/**
	 * Revert all generated .avif/.webp variants safely in chunks and return refreshed KPIs.
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_revert_all( WP_REST_Request $req ) {
		$body   = $req->get_json_params();
		$page   = max( 1, absint( is_array( $body ) ? ( $body['paged'] ?? 1 ) : 1 ) );
		$res    = Eosite_Lio_Engine::revert_all_batch( $page );
		$counts = Eosite_Lio_Engine::get_library_counts();
		$stats  = get_option( EOSITE_LIO_OPT_STATS, array( 'files' => 0, 'saved_bytes' => 0 ) );

		$res['total_files']       = (int) ( $stats['files'] ?? 0 );
		$res['total_mb']          = round( ( (int) ( $stats['saved_bytes'] ?? 0 ) ) / 1048576, 2 );
		$res['total_library']     = $counts['total'];
		$res['optimized_library'] = $counts['optimized'];
		$res['coverage_pct']      = $counts['cov_pct'];

		return rest_ensure_response( $res );
	}

	/**
	 * Recalculate global and per-attachment statistics strictly from disk files.
	 *
	 * @return WP_REST_Response
	 */
	public static function handle_recount_stats() {
		$res    = Eosite_Lio_Engine::recalculate_all_stats();
		$counts = Eosite_Lio_Engine::get_library_counts();

		return rest_ensure_response(
			array(
				'total_files'       => (int) $res['files'],
				'total_mb'          => round( ( (int) $res['saved_bytes'] ) / 1048576, 2 ),
				'attachments'       => (int) $res['attachments'],
				'total_library'     => $counts['total'],
				'optimized_library' => $counts['optimized'],
				'coverage_pct'      => $counts['cov_pct'],
				'message'           => sprintf(
					/* translators: 1: files count, 2: MB saved, 3: attachment count */
					__( 'Recounted %1$d next-gen files (%2$s MB reclaimed) across %3$d attachments.', 'eosite-local-image-optimizer' ),
					(int) $res['files'],
					(string) round( ( (int) $res['saved_bytes'] ) / 1048576, 2 ),
					(int) $res['attachments']
				),
			)
		);
	}

	/**
	 * Toggle WP-Cron background optimization queue cleanly.
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_toggle_cron( WP_REST_Request $req ) {
		$body    = $req->get_json_params();
		$enabled = ! empty( is_array( $body ) ? ( $body['enabled'] ?? 0 ) : 0 ) ? 1 : 0;
		$cfg     = Eosite_Lio_Engine::get_settings();

		$cfg['cron_auto_bulk'] = $enabled;
		update_option( EOSITE_LIO_OPT_CFG, $cfg, false );
		Eosite_Lio_Engine::sync_cron_schedule( (bool) $enabled );

		return rest_ensure_response(
			array(
				'enabled' => (bool) $enabled,
				'message' => $enabled
					? __( 'Background WP-Cron optimization queue enabled.', 'eosite-local-image-optimizer' )
					: __( 'Background WP-Cron optimization queue paused.', 'eosite-local-image-optimizer' ),
			)
		);
	}

	/**
	 * Convert a single attachment ID on demand.
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_convert_single( WP_REST_Request $req ) {
		$body   = $req->get_json_params();
		$att_id = absint( is_array( $body ) ? ( $body['attachment_id'] ?? 0 ) : 0 );
		$force  = ! empty( is_array( $body ) ? ( $body['force'] ?? false ) : false );
		if ( $att_id <= 0 ) {
			return new WP_REST_Response( array( 'message' => __( 'Invalid attachment ID.', 'eosite-local-image-optimizer' ) ), 400 );
		}
		Eosite_Lio_Engine::optimize_attachment( $att_id, null, $force );
		return rest_ensure_response(
			array(
				'attachment_id' => $att_id,
				'saved_bytes'   => (int) get_post_meta( $att_id, '_eosite_lio_saved_bytes', true ),
			)
		);
	}

	/**
	 * Return Before/After byte metrics and visual URLs for Split-Slider comparison.
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_preview_compare( WP_REST_Request $req ) {
		$body         = $req->get_json_params();
		$body         = is_array( $body ) ? $body : array();
		$att_id       = absint( $body['attachment_id'] ?? 0 );
		$optimize_now = ! empty( $body['optimize_now'] );

		if ( $att_id <= 0 ) {
			$q = new WP_Query(
				array(
					'post_type'      => 'attachment',
					'post_mime_type' => array( 'image/jpeg', 'image/png' ),
					'post_status'    => 'inherit',
					'posts_per_page' => 1,
					'orderby'        => 'ID',
					'order'          => 'DESC',
					'fields'         => 'ids',
				)
			);
			$att_id = ! empty( $q->posts[0] ) ? (int) $q->posts[0] : 0;
		}
		if ( $att_id <= 0 ) {
			return rest_ensure_response( array( 'found' => false ) );
		}

		$file = get_attached_file( $att_id );
		if ( ! $file || ! file_exists( $file ) ) {
			return rest_ensure_response( array( 'found' => false ) );
		}

		$meta = wp_get_attachment_metadata( $att_id );
		if ( $optimize_now ) {
			Eosite_Lio_Engine::optimize_attachment( $att_id, is_array( $meta ) ? $meta : null, true );
			$meta = wp_get_attachment_metadata( $att_id );
		}

		$orig_url   = wp_get_attachment_url( $att_id );
		$orig_bytes = (int) filesize( $file );
		$webp_bytes = file_exists( $file . '.webp' ) ? (int) filesize( $file . '.webp' ) : 0;
		$avif_bytes = file_exists( $file . '.avif' ) ? (int) filesize( $file . '.avif' ) : 0;
		$best_bytes = $avif_bytes > 0 ? $avif_bytes : ( $webp_bytes > 0 ? $webp_bytes : $orig_bytes );

		$pct_saved = $orig_bytes > 0 ? max( 0, round( ( ( $orig_bytes - $best_bytes ) / $orig_bytes ) * 100, 1 ) ) : 0;
		$webp_pct  = ( $orig_bytes > 0 && $webp_bytes > 0 ) ? max( 0, round( ( ( $orig_bytes - $webp_bytes ) / $orig_bytes ) * 100, 1 ) ) : null;
		$avif_pct  = ( $orig_bytes > 0 && $avif_bytes > 0 ) ? max( 0, round( ( ( $orig_bytes - $avif_bytes ) / $orig_bytes ) * 100, 1 ) ) : null;

		$thumbs_count = ( is_array( $meta ) && ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) ? count( $meta['sizes'] ) : 0;
		$att_saved_kb = round( ( (int) get_post_meta( $att_id, '_eosite_lio_saved_bytes', true ) ) / 1024, 1 );
		$width        = ( is_array( $meta ) && ! empty( $meta['width'] ) ) ? (int) $meta['width'] : 0;
		$height       = ( is_array( $meta ) && ! empty( $meta['height'] ) ) ? (int) $meta['height'] : 0;
		$cache_bust   = '?ver=' . time();

		return rest_ensure_response(
			array(
				'found'              => true,
				'attachment_id'      => $att_id,
				'filename'           => basename( $file ),
				'width'              => $width,
				'height'             => $height,
				'orig_url'           => $orig_url ? esc_url_raw( $orig_url ) : '',
				'webp_url'           => ( $orig_url && $webp_bytes > 0 ) ? esc_url_raw( $orig_url . '.webp' . $cache_bust ) : '',
				'avif_url'           => ( $orig_url && $avif_bytes > 0 ) ? esc_url_raw( $orig_url . '.avif' . $cache_bust ) : '',
				'orig_kb'            => round( $orig_bytes / 1024, 1 ),
				'webp_kb'            => $webp_bytes > 0 ? round( $webp_bytes / 1024, 1 ) : null,
				'avif_kb'            => $avif_bytes > 0 ? round( $avif_bytes / 1024, 1 ) : null,
				'webp_pct'           => $webp_pct,
				'avif_pct'           => $avif_pct,
				'pct_saved'          => $pct_saved,
				'thumbs_count'       => $thumbs_count,
				'total_att_saved_kb' => $att_saved_kb,
			)
		);
	}

	/**
	 * Optimize active theme and approved uploads subfolders (theme variants stored in uploads/eosite-lio-cache/).
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_optimize_folders( WP_REST_Request $req ) {
		$body  = (array) $req->get_json_params();
		$force = ! empty( $body['force'] );
		$res   = Eosite_Lio_Engine::optimize_custom_folders( $force );

		$res['message'] = sprintf(
			/* translators: 1: built variant count, 2: scanned file count, 3: KB reclaimed */
			__( 'Built %1$d theme/folder variants across %2$d scanned images (%3$s KB saved).', 'eosite-local-image-optimizer' ),
			(int) $res['converted'],
			(int) $res['scanned'],
			(string) $res['reclaimed_kb']
		);

		return rest_ensure_response( $res );
	}

	/**
	 * Run front-page Core Web Vitals LCP & CLS image readiness audit.
	 *
	 * @return WP_REST_Response
	 */
	public static function handle_audit_cwv() {
		return rest_ensure_response( Eosite_Lio_Health::audit_front_page() );
	}

	/**
	 * Safely install or remove Apache/LiteSpeed rewrite markers in uploads/.htaccess.
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_htaccess_toggle( WP_REST_Request $req ) {
		$body    = (array) $req->get_json_params();
		$enabled = ! empty( $body['enabled'] );
		$res     = Eosite_Lio_Engine::toggle_uploads_htaccess( $enabled );
		$status  = ! empty( $res['ok'] ) ? 200 : 400;
		return new WP_REST_Response( $res, $status );
	}

	/**
	 * Remove orphaned .avif/.webp variants whose source .jpg/.png no longer exists.
	 *
	 * @return WP_REST_Response
	 */
	public static function handle_cleanup_orphans() {
		$res = Eosite_Lio_Engine::cleanup_orphans();
		return rest_ensure_response(
			array(
				'removed'      => (int) $res['removed'],
				'scanned'      => (int) $res['scanned'],
				'reclaimed_kb' => round( ( (int) $res['reclaimed_bytes'] ) / 1024, 1 ),
				'message'      => sprintf(
					/* translators: 1: removed file count, 2: scanned variant count */
					__( 'Removed %1$d orphaned variants across %2$d scanned next-gen files.', 'eosite-local-image-optimizer' ),
					(int) $res['removed'],
					(int) $res['scanned']
				),
			)
		);
	}

	/**
	 * Export optimizer settings blueprint JSON.
	 *
	 * @return WP_REST_Response
	 */
	public static function handle_export_blueprint() {
		return rest_ensure_response(
			array(
				'plugin'      => 'eosite-local-image-optimizer',
				'version'     => EOSITE_LIO_VERSION,
				'exported_at' => gmdate( 'c' ),
				'settings'    => Eosite_Lio_Engine::get_settings(),
			)
		);
	}

	/**
	 * Import optimizer settings blueprint JSON cleanly.
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_import_blueprint( WP_REST_Request $req ) {
		$body = $req->get_json_params();
		if ( ! is_array( $body ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Invalid JSON blueprint payload.', 'eosite-local-image-optimizer' ) ), 400 );
		}
		$raw_settings = ( isset( $body['settings'] ) && is_array( $body['settings'] ) ) ? $body['settings'] : $body;
		$clean        = Eosite_Lio_Engine::sanitize_settings( $raw_settings );
		update_option( EOSITE_LIO_OPT_CFG, $clean, false );
		Eosite_Lio_Engine::sync_cron_schedule( ! empty( $clean['cron_auto_bulk'] ) );

		return rest_ensure_response(
			array(
				'imported' => true,
				'settings' => $clean,
				'message'  => __( 'Settings blueprint imported and applied.', 'eosite-local-image-optimizer' ),
			)
		);
	}

	/**
	 * Pause or resume background WP-Cron & interactive bulk optimization cleanly.
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_bulk_pause( WP_REST_Request $req ) {
		$body   = (array) $req->get_json_params();
		$paused = ! empty( $body['paused'] );
		$cursor = get_option( EOSITE_LIO_OPT_CURSOR, array() );
		if ( ! is_array( $cursor ) ) {
			$cursor = array();
		}
		$cursor['paused'] = $paused;
		update_option( EOSITE_LIO_OPT_CURSOR, $cursor, false );

		return rest_ensure_response(
			array(
				'paused'  => $paused,
				'message' => $paused
					? __( 'Bulk optimization paused.', 'eosite-local-image-optimizer' )
					: __( 'Bulk optimization resumed.', 'eosite-local-image-optimizer' ),
			)
		);
	}
}
