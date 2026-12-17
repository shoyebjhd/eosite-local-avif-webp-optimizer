<?php
/**
 * WordPress Site Health Integration, Core Web Vitals Image Auditor,
 * and WordPress 6.9+ Abilities API Bridge.
 *
 * @package EositeLocalImageOptimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Lio_Health {

	/**
	 * Wire Site Health tests, debug info, and WordPress Abilities API hooks.
	 */
	public static function init() {
		add_filter( 'site_status_tests', array( __CLASS__, 'register_site_health_tests' ) );
		add_filter( 'debug_information', array( __CLASS__, 'register_debug_info' ) );
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_ability_categories' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
	}

	/**
	 * Register Site Health codec & optimization status test.
	 *
	 * @param array<string, mixed> $tests Existing Site Health tests.
	 * @return array<string, mixed>
	 */
	public static function register_site_health_tests( $tests ) {
		if ( ! isset( $tests['direct'] ) || ! is_array( $tests['direct'] ) ) {
			$tests['direct'] = array();
		}
		$tests['direct']['eosite_lio_codecs'] = array(
			'label' => __( 'EOSITE Local Image Optimizer Codecs & Coverage', 'eosite-local-image-optimizer' ),
			'test'  => array( __CLASS__, 'run_site_health_test' ),
		);
		return $tests;
	}

	/**
	 * Evaluate server AVIF/WebP codecs and library coverage for Site Health.
	 *
	 * @return array<string, mixed>
	 */
	public static function run_site_health_test() {
		$codecs   = Eosite_Lio_Engine::probe_codecs();
		$has_avif = ! empty( $codecs['imagick_avif'] ) || ! empty( $codecs['gd_avif'] );
		$has_webp = ! empty( $codecs['imagick_webp'] ) || ! empty( $codecs['gd_webp'] );
		$counts   = Eosite_Lio_Engine::get_library_counts();
		$studio   = admin_url( 'upload.php?page=eosite-local-image-optimizer' );

		$result = array(
			'label'       => __( 'Local AVIF and WebP codecs are active', 'eosite-local-image-optimizer' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Performance', 'eosite-local-image-optimizer' ),
				'color' => 'green',
			),
			'description' => sprintf(
				'<p>%s</p>',
				esc_html(
					sprintf(
						/* translators: 1: coverage %, 2: optimized count, 3: total count */
						__( 'Both AVIF and WebP local encoding are ready on your server. Media Library coverage is %1$d%% (%2$d of %3$d attachments).', 'eosite-local-image-optimizer' ),
						$counts['cov_pct'],
						$counts['optimized'],
						$counts['total']
					)
				)
			),
			'actions'     => sprintf(
				'<a href="%s">%s</a>',
				esc_url( $studio ),
				esc_html__( 'Open Local Image Optimizer', 'eosite-local-image-optimizer' )
			),
			'test'        => 'eosite_lio_codecs',
		);

		if ( ! $has_avif && ! $has_webp ) {
			$result['label']          = __( 'No local AVIF or WebP PHP codec detected', 'eosite-local-image-optimizer' );
			$result['status']         = 'critical';
			$result['badge']['color'] = 'red';
			$result['description']    = sprintf(
				'<p>%s</p>',
				esc_html__( 'Neither PHP Imagick nor GD on this server reports WebP or AVIF encoding support. Ask your host to enable php-imagick with libwebp/libheif or PHP GD WebP/AVIF support.', 'eosite-local-image-optimizer' )
			);
			return $result;
		}

		if ( ! $has_avif || $counts['cov_pct'] < 50 ) {
			$result['status']         = 'recommended';
			$result['badge']['color'] = 'orange';
			$result['label']          = ! $has_avif
				? __( 'WebP codec ready; server AVIF encoding unavailable', 'eosite-local-image-optimizer' )
				: __( 'Media Library image optimization is below 50%', 'eosite-local-image-optimizer' );
			$result['description']    = sprintf(
				'<p>%s</p>',
				esc_html(
					sprintf(
						/* translators: 1: AVIF status, 2: WebP status, 3: coverage % */
						__( 'Codec status — AVIF: %1$s, WebP: %2$s. Current Media Library coverage: %3$d%%.', 'eosite-local-image-optimizer' ),
						$has_avif ? __( 'Available', 'eosite-local-image-optimizer' ) : __( 'Unavailable', 'eosite-local-image-optimizer' ),
						$has_webp ? __( 'Available', 'eosite-local-image-optimizer' ) : __( 'Unavailable', 'eosite-local-image-optimizer' ),
						$counts['cov_pct']
					)
				)
			);
		}

		return $result;
	}

	/**
	 * Register structured debug data under Tools -> Site Health -> Info.
	 *
	 * @param array<string, mixed> $info Existing Site Health debug sections.
	 * @return array<string, mixed>
	 */
	public static function register_debug_info( $info ) {
		$codecs   = Eosite_Lio_Engine::probe_codecs();
		$cfg      = Eosite_Lio_Engine::get_settings();
		$stats    = get_option( EOSITE_LIO_OPT_STATS, array( 'files' => 0, 'saved_bytes' => 0 ) );
		$folders  = get_option( EOSITE_LIO_OPT_FOLDERS, array( 'files' => 0, 'saved_bytes' => 0 ) );
		$counts   = Eosite_Lio_Engine::get_library_counts();
		$htaccess = Eosite_Lio_Engine::get_uploads_htaccess_status();

		$info['eosite-local-image-optimizer'] = array(
			'label'  => __( 'EOSITE Local Image Optimizer', 'eosite-local-image-optimizer' ),
			'fields' => array(
				'version'          => array(
					'label' => __( 'Plugin Version', 'eosite-local-image-optimizer' ),
					'value' => EOSITE_LIO_VERSION,
				),
				'codecs'           => array(
					'label' => __( 'Active Codecs', 'eosite-local-image-optimizer' ),
					'value' => sprintf(
						'Imagick AVIF:%s WebP:%s | GD AVIF:%s WebP:%s',
						$codecs['imagick_avif'] ? 'yes' : 'no',
						$codecs['imagick_webp'] ? 'yes' : 'no',
						$codecs['gd_avif'] ? 'yes' : 'no',
						$codecs['gd_webp'] ? 'yes' : 'no'
					),
				),
				'coverage'         => array(
					'label' => __( 'Library Coverage', 'eosite-local-image-optimizer' ),
					'value' => sprintf( '%d%% (%d / %d)', $counts['cov_pct'], $counts['optimized'], $counts['total'] ),
				),
				'reclaimed'        => array(
					'label' => __( 'Bandwidth Reclaimed', 'eosite-local-image-optimizer' ),
					'value' => sprintf( '%s MB (%d files)', round( ( (int) ( $stats['saved_bytes'] ?? 0 ) ) / 1048576, 2 ), (int) ( $stats['files'] ?? 0 ) ),
				),
				'folder_assets'    => array(
					'label' => __( 'Theme/Folder Variants', 'eosite-local-image-optimizer' ),
					'value' => sprintf( '%d files', (int) ( $folders['files'] ?? 0 ) ),
				),
				'delivery_mode'    => array(
					'label' => __( 'Delivery Mode', 'eosite-local-image-optimizer' ),
					'value' => ! empty( $cfg['picture_rewrite'] ) ? 'Native <picture> + FSE Blocks' : 'Server Rewrite Rules',
				),
				'uploads_htaccess' => array(
					'label' => __( 'Uploads .htaccess Rewrites', 'eosite-local-image-optimizer' ),
					'value' => ! empty( $htaccess['enabled'] ) ? 'Active' : 'Inactive',
				),
			),
		);

		return $info;
	}

	/**
	 * Audit the live front page (or latest published post fallback if loopback HTTP is unavailable)
	 * for Core Web Vitals LCP priority, hero lazy-load conflicts, CLS dimensions, and next-gen coverage.
	 *
	 * @return array<string, mixed>
	 */
	public static function audit_front_page() {
		$source = 'front_page';
		$html   = '';

		$res = wp_safe_remote_get(
			home_url( '/' ),
			array(
				'timeout' => 8,
			)
		);
		if ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) {
			$html = (string) wp_remote_retrieve_body( $res );
		}

		if ( '' === trim( $html ) ) {
			$source = 'latest_content';
			$q      = new WP_Query(
				array(
					'post_type'      => array( 'page', 'post' ),
					'post_status'    => 'publish',
					'posts_per_page' => 1,
					'orderby'        => 'modified',
					'order'          => 'DESC',
				)
			);
			if ( ! empty( $q->posts[0] ) && isset( $q->posts[0]->post_content ) ) {
				$raw_content = (string) $q->posts[0]->post_content;
				$html        = Eosite_Lio_Engine::rewrite_content_pictures( apply_filters( 'the_content', $raw_content ) );
			}
		}

		$report           = self::audit_html_images( $html );
		$report['source'] = $source;
		return $report;
	}

	/**
	 * Check whether an image tag looks like a small UI icon, avatar, or site logo rather than an LCP hero.
	 *
	 * @param string $img_tag HTML <img> tag.
	 * @return bool
	 */
	private static function is_small_ui_image( $img_tag ) {
		if ( preg_match( '/\bclass=["\'][^"\']*\b(?:custom-logo|site-logo|avatar|emoji|wp-smiley)\b/i', $img_tag ) ) {
			return true;
		}
		$w = 0;
		$h = 0;
		if ( preg_match( '/\bwidth=["\']?(\d+)/i', $img_tag, $wm ) ) {
			$w = (int) $wm[1];
		}
		if ( preg_match( '/\bheight=["\']?(\d+)/i', $img_tag, $hm ) ) {
			$h = (int) $hm[1];
		}
		return ( $w > 0 && $w < 250 ) || ( $h > 0 && $h < 180 );
	}

	/**
	 * Inspect rendered HTML markup and produce structured LCP/CLS & next-gen readiness telemetry.
	 *
	 * @param string $html Rendered HTML string.
	 * @return array<string, mixed>
	 */
	public static function audit_html_images( $html ) {
		$total         = 0;
		$nextgen_ready = 0;
		$missing_dims  = 0;
		$hero_checked  = false;
		$hero_lazy     = false;
		$hero_priority = false;
		$items         = array();

		if ( '' !== trim( (string) $html ) && preg_match_all( '/(<picture\b[^>]*>.*?<\/picture>)|(<img\b(?:[^>"\']+|"[^"]*"|\'[^\']*\')*>)/is', (string) $html, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $m ) {
				$in_picture = ! empty( $m[1] );
				$block      = $in_picture ? $m[1] : $m[2];
				if ( ! preg_match( '/<img\b(?:[^>"\']+|"[^"]*"|\'[^\']*\')*>/is', $block, $im ) ) {
					continue;
				}
				$img_tag = $im[0];
				$src     = '';
				if ( preg_match( '/\bsrc=["\']([^"\']+)["\']/i', $img_tag, $sm ) ) {
					$src = (string) preg_replace( '/\?.*$/', '', $sm[1] );
				}
				if ( '' === $src || 0 === strpos( $src, 'data:' ) ) {
					continue;
				}

				++$total;

				$has_w = false !== stripos( $img_tag, ' width=' );
				$has_h = false !== stripos( $img_tag, ' height=' );
				if ( ! $has_w || ! $has_h ) {
					++$missing_dims;
				}

				$is_lazy = (bool) preg_match( '/\bloading=["\']lazy["\']/i', $img_tag );
				$is_high = (bool) preg_match( '/\bfetchpriority=["\']high["\']/i', $img_tag );

				$is_hero = false;
				if ( ! $hero_checked && ( $is_high || ! self::is_small_ui_image( $img_tag ) ) ) {
					$hero_checked  = true;
					$is_hero       = true;
					$hero_lazy     = $is_lazy;
					$hero_priority = $is_high;
				}

				$has_ng_source = $in_picture && ( false !== stripos( $block, 'image/avif' ) || false !== stripos( $block, 'image/webp' ) );
				$is_ng_ext     = (bool) preg_match( '/\.(?:avif|webp)$/i', $src );
				$disk_ng       = false;
				$info          = Eosite_Lio_Engine::resolve_local_url_info( $src );
				$v_path        = isset( $info['variant_base_path'] ) ? (string) $info['variant_base_path'] : '';
				if ( '' !== $v_path ) {
					$disk_ng = file_exists( $v_path . '.avif' ) || file_exists( $v_path . '.webp' );
				}
				$is_nextgen = $has_ng_source || $is_ng_ext || $disk_ng;
				if ( $is_nextgen ) {
					++$nextgen_ready;
				}

				$notes = array();
				if ( $is_hero && $is_lazy ) {
					$notes[] = __( 'Hero image has loading="lazy"', 'eosite-local-image-optimizer' );
				}
				if ( $is_hero && ! $is_high ) {
					$notes[] = __( 'Missing fetchpriority="high" on hero image', 'eosite-local-image-optimizer' );
				}
				if ( ! $has_w || ! $has_h ) {
					$notes[] = __( 'Missing width/height (CLS risk)', 'eosite-local-image-optimizer' );
				}
				if ( ! $is_nextgen ) {
					$notes[] = __( 'Not yet served as AVIF/WebP', 'eosite-local-image-optimizer' );
				}

				if ( count( $items ) < 25 ) {
					$items[] = array(
						'src'      => basename( $src ),
						'full_src' => $src,
						'is_hero'  => $is_hero,
						'nextgen'  => $is_nextgen,
						'has_dims' => ( $has_w && $has_h ),
						'ok'       => empty( $notes ),
						'note'     => empty( $notes ) ? __( 'Optimal', 'eosite-local-image-optimizer' ) : implode( '; ', $notes ),
					);
				}
			}
		}

		$score = 100;
		if ( $total > 0 ) {
			if ( $hero_checked && $hero_lazy ) {
				$score -= 20;
			}
			if ( $hero_checked && ! $hero_priority ) {
				$score -= 10;
			}
			$ng_ratio   = $nextgen_ready / $total;
			$dims_ratio = ( $total - $missing_dims ) / $total;
			$score     -= (int) round( ( 1 - $ng_ratio ) * 45 );
			$score     -= (int) round( ( 1 - $dims_ratio ) * 25 );
		}
		$score = max( 0, min( 100, $score ) );

		return array(
			'total_images'           => $total,
			'nextgen_ready'          => $nextgen_ready,
			'missing_dimensions'     => $missing_dims,
			'hero_lazy_conflict'     => $hero_lazy,
			'hero_has_fetchpriority' => $hero_priority,
			'score'                  => $score,
			'items'                  => $items,
		);
	}

	/**
	 * Register WordPress 6.9+ Abilities API category prior to ability registration.
	 */
	public static function register_ability_categories() {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		wp_register_ability_category(
			'eosite-image-optimization',
			array(
				'label'       => __( 'Image Optimization', 'eosite-local-image-optimizer' ),
				'description' => __( 'Local AVIF and WebP image optimization, cleanup, and Core Web Vitals auditing.', 'eosite-local-image-optimizer' ),
			)
		);
	}

	/**
	 * Return structured capability definitions for WordPress 6.9+ Abilities API and MCP discovery.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_ability_definitions() {
		$abilities = array(
			'eosite-lio/status'              => array(
				'label'               => __( 'Get Local Image Optimizer Status', 'eosite-local-image-optimizer' ),
				'description'         => __( 'Returns local AVIF/WebP codec support, Media Library optimization coverage, and reclaimed megabytes.', 'eosite-local-image-optimizer' ),
				'category'            => 'eosite-image-optimization',
				'permission_callback' => array( __CLASS__, 'can_manage_ability' ),
				'execute_callback'    => array( __CLASS__, 'ability_status' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'meta'                => array( 'show_in_rest' => true ),
			),
			'eosite-lio/optimize-attachment' => array(
				'label'               => __( 'Optimize Attachment Locally', 'eosite-local-image-optimizer' ),
				'description'         => __( 'Converts a JPEG or PNG Media Library attachment and all thumbnails to local AVIF and WebP.', 'eosite-local-image-optimizer' ),
				'category'            => 'eosite-image-optimization',
				'permission_callback' => array( __CLASS__, 'can_manage_ability' ),
				'execute_callback'    => array( __CLASS__, 'ability_optimize_attachment' ),
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'attachment_id' ),
					'properties' => array(
						'attachment_id' => array( 'type' => 'integer' ),
						'force'         => array( 'type' => 'boolean' ),
					),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'meta'                => array( 'show_in_rest' => true ),
			),
			'eosite-lio/cleanup-orphans'     => array(
				'label'               => __( 'Cleanup Orphan Image Variants', 'eosite-local-image-optimizer' ),
				'description'         => __( 'Deletes orphaned .avif and .webp files in uploads whose source JPEG or PNG no longer exists.', 'eosite-local-image-optimizer' ),
				'category'            => 'eosite-image-optimization',
				'permission_callback' => array( __CLASS__, 'can_manage_ability' ),
				'execute_callback'    => array( __CLASS__, 'ability_cleanup_orphans' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'meta'                => array( 'show_in_rest' => true ),
			),
			'eosite-lio/audit-cwv'           => array(
				'label'               => __( 'Audit Front-Page Image Core Web Vitals', 'eosite-local-image-optimizer' ),
				'description'         => __( 'Audits rendered HTML images for AVIF/WebP readiness, LCP fetchpriority, hero lazy-load conflicts, and CLS dimensions.', 'eosite-local-image-optimizer' ),
				'category'            => 'eosite-image-optimization',
				'permission_callback' => array( __CLASS__, 'can_manage_ability' ),
				'execute_callback'    => array( __CLASS__, 'ability_audit_cwv' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'meta'                => array( 'show_in_rest' => true ),
			),
		);

		return apply_filters( 'eosite_lio_abilities', $abilities );
	}

	/**
	 * Register WordPress 6.9+ Abilities API endpoints cleanly when core supports it.
	 */
	public static function register_abilities() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		foreach ( self::get_ability_definitions() as $name => $args ) {
			wp_register_ability( $name, $args );
		}
	}

	/**
	 * Permission callback for registered WordPress abilities.
	 *
	 * @return bool
	 */
	public static function can_manage_ability() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Ability handler: eosite-lio/status.
	 *
	 * @return array<string, mixed>
	 */
	public static function ability_status() {
		$stats = get_option( EOSITE_LIO_OPT_STATS, array( 'files' => 0, 'saved_bytes' => 0 ) );
		return array(
			'version' => EOSITE_LIO_VERSION,
			'codecs'  => Eosite_Lio_Engine::probe_codecs(),
			'counts'  => Eosite_Lio_Engine::get_library_counts(),
			'stats'   => is_array( $stats ) ? $stats : array( 'files' => 0, 'saved_bytes' => 0 ),
		);
	}

	/**
	 * Ability handler: eosite-lio/optimize-attachment.
	 *
	 * @param array<string, mixed> $input Ability arguments.
	 * @return array<string, mixed>
	 */
	public static function ability_optimize_attachment( $input ) {
		$att_id = isset( $input['attachment_id'] ) ? absint( $input['attachment_id'] ) : 0;
		$force  = ! empty( $input['force'] );
		if ( $att_id <= 0 ) {
			return array( 'ok' => false, 'message' => 'Invalid attachment_id.' );
		}
		Eosite_Lio_Engine::optimize_attachment( $att_id, null, $force );
		return array(
			'ok'          => true,
			'attachment'  => $att_id,
			'saved_bytes' => (int) get_post_meta( $att_id, '_eosite_lio_saved_bytes', true ),
		);
	}

	/**
	 * Ability handler: eosite-lio/cleanup-orphans.
	 *
	 * @return array<string, int>
	 */
	public static function ability_cleanup_orphans() {
		return Eosite_Lio_Engine::cleanup_orphans();
	}

	/**
	 * Ability handler: eosite-lio/audit-cwv.
	 *
	 * @return array<string, mixed>
	 */
	public static function ability_audit_cwv() {
		return self::audit_front_page();
	}
}
