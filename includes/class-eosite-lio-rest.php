<?php
/**
 * Authenticated REST API Endpoints for EOSITE ImageForge.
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
	 * Register ImageForge Studio REST routes.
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
	}

	/**
	 * Chunked Media Library optimization step.
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_bulk_step( WP_REST_Request $req ) {
		$body  = $req->get_json_params();
		$paged = max( 1, absint( is_array( $body ) ? ( $body['paged'] ?? 1 ) : 1 ) );

		$query = new WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => array( 'image/jpeg', 'image/png' ),
				'post_status'    => 'inherit',
				'posts_per_page' => 6,
				'paged'          => $paged,
				'fields'         => 'ids',
			)
		);

		$done_count = 0;
		$items      = array();

		foreach ( $query->posts as $att_id ) {
			$file         = get_attached_file( (int) $att_id );
			$meta         = wp_get_attachment_metadata( (int) $att_id );
			$before_bytes = (int) get_post_meta( (int) $att_id, '_eosite_lio_saved_bytes', true );
			if ( is_array( $meta ) ) {
				Eosite_Lio_Engine::on_generate_metadata( $meta, (int) $att_id );
				++$done_count;
			}
			$after_bytes = (int) get_post_meta( (int) $att_id, '_eosite_lio_saved_bytes', true );
			$items[]     = array(
				'id'       => (int) $att_id,
				'filename' => $file ? basename( $file ) : ( '#' . $att_id ),
				'orig_kb'  => ( $file && file_exists( $file ) ) ? round( (float) filesize( $file ) / 1024, 1 ) : 0,
				'saved_kb' => round( max( 0, $after_bytes ) / 1024, 1 ),
				'delta_kb' => round( max( 0, $after_bytes - $before_bytes ) / 1024, 1 ),
				'avif'     => (bool) ( $file && file_exists( $file . '.avif' ) ),
				'webp'     => (bool) ( $file && file_exists( $file . '.webp' ) ),
			);
		}

		$stats = get_option( EOSITE_LIO_OPT_STATS, array( 'files' => 0, 'saved_bytes' => 0 ) );
		return rest_ensure_response(
			array(
				'processed'   => $done_count,
				'total_pages' => max( 1, (int) $query->max_num_pages ),
				'has_more'    => $paged < (int) $query->max_num_pages,
				'items'       => $items,
				'total_files' => (int) ( $stats['files'] ?? 0 ),
				'total_mb'    => round( ( (int) ( $stats['saved_bytes'] ?? 0 ) ) / 1048576, 2 ),
			)
		);
	}

	/**
	 * Revert all generated .avif/.webp variants safely in chunks.
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_revert_all( WP_REST_Request $req ) {
		$body = $req->get_json_params();
		$page = max( 1, absint( is_array( $body ) ? ( $body['paged'] ?? 1 ) : 1 ) );
		$res  = Eosite_Lio_Engine::revert_all_batch( $page );
		return rest_ensure_response( $res );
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
		if ( $att_id <= 0 ) {
			return new WP_REST_Response( array( 'message' => __( 'Invalid attachment ID.', 'eosite-local-image-optimizer' ) ), 400 );
		}
		$meta = wp_get_attachment_metadata( $att_id );
		if ( is_array( $meta ) ) {
			Eosite_Lio_Engine::on_generate_metadata( $meta, $att_id );
		}
		return rest_ensure_response(
			array(
				'attachment_id' => $att_id,
				'saved_bytes'   => (int) get_post_meta( $att_id, '_eosite_lio_saved_bytes', true ),
			)
		);
	}

	/**
	 * Return Before/After byte & format comparison metrics for an attachment (or latest optimized upload).
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_preview_compare( WP_REST_Request $req ) {
		$body   = $req->get_json_params();
		$att_id = absint( is_array( $body ) ? ( $body['attachment_id'] ?? 0 ) : 0 );
		if ( $att_id <= 0 ) {
			$q = new WP_Query(
				array(
					'post_type'      => 'attachment',
					'post_mime_type' => array( 'image/jpeg', 'image/png' ),
					'post_status'    => 'inherit',
					'posts_per_page' => 1,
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
		$orig_bytes = (int) filesize( $file );
		$webp_bytes = file_exists( $file . '.webp' ) ? (int) filesize( $file . '.webp' ) : 0;
		$avif_bytes = file_exists( $file . '.avif' ) ? (int) filesize( $file . '.avif' ) : 0;
		$best_bytes = $avif_bytes > 0 ? $avif_bytes : ( $webp_bytes > 0 ? $webp_bytes : $orig_bytes );
		$pct_saved  = $orig_bytes > 0 ? max( 0, round( ( ( $orig_bytes - $best_bytes ) / $orig_bytes ) * 100, 1 ) ) : 0;

		return rest_ensure_response(
			array(
				'found'         => true,
				'attachment_id' => $att_id,
				'filename'      => basename( $file ),
				'orig_kb'       => round( $orig_bytes / 1024, 1 ),
				'webp_kb'       => $webp_bytes > 0 ? round( $webp_bytes / 1024, 1 ) : null,
				'avif_kb'       => $avif_bytes > 0 ? round( $avif_bytes / 1024, 1 ) : null,
				'pct_saved'     => $pct_saved,
			)
		);
	}
}
