<?php
/**
 * Plugin Name:       ImageForge
 * Plugin URI:        https://eosite.com/open-source/
 * Description:       Unlimited zero-quota replacement for Imagify, ShortPixel & Smush. Automatically converts JPEG/PNG uploads and existing Media Library attachments to next-gen WebP and AVIF using local PHP GD/Imagick codecs with real-time batch progress, EXIF stripping, Media Library badges, and native <picture> delivery.
 * Version:           2.3.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Abdullah Al Shoyeb
 * Author URI:        https://eosite.com/about/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       imageforge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EOSITE_IF_VERSION', '2.3.0' );
define( 'EOSITE_IF_URL', plugin_dir_url( __FILE__ ) );
define( 'EOSITE_IF_OPT_CFG', 'eosite_imageforge_settings' );
define( 'EOSITE_IF_OPT_STATS', 'eosite_imageforge_stats' );

/**
 * Retrieve ImageForge settings cleanly.
 *
 * @return array<string, mixed>
 */
function eosite_if_get_settings() {
	$defaults = array(
		'auto_webp'       => 1,
		'auto_avif'       => 1,
		'webp_quality'    => 82,
		'avif_quality'    => 68,
		'picture_rewrite' => 1,
		'lcp_priority'    => 1,
		'skip_classes'    => 'no-imageforge, skip-avif',
	);
	$saved = get_option( EOSITE_IF_OPT_CFG, array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	return wp_parse_args( $saved, $defaults );
}

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	static function ( $links ) {
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'upload.php?page=eosite-imageforge' ) ),
				esc_html__( 'ImageForge Studio', 'imageforge' )
			)
		);
		return $links;
	}
);

/**
 * Probe local server codec support (Imagick / GD WebP & AVIF).
 *
 * @return array<string, bool>
 */
function eosite_if_probe_codecs() {
	$imagick_formats = array();
	if ( class_exists( 'Imagick' ) ) {
		try {
			$imagick_formats = array_map( 'strtoupper', (array) \Imagick::queryFormats() );
		} catch ( \Exception $e ) {
			$imagick_formats = array();
		}
	}
	return array(
		'imagick_webp' => in_array( 'WEBP', $imagick_formats, true ),
		'imagick_avif' => in_array( 'AVIF', $imagick_formats, true ),
		'gd_webp'      => function_exists( 'imagewebp' ),
		'gd_avif'      => function_exists( 'imageavif' ),
	);
}

/**
 * Convert an image file cleanly to local .webp and/or .avif sibling files.
 *
 * @param string $abs_path Source JPG/PNG file path.
 * @return array<string, mixed> Conversion stats.
 */
function eosite_if_convert_file( $abs_path ) {
	if ( ! file_exists( $abs_path ) || ! is_readable( $abs_path ) ) {
		return array( 'converted' => 0, 'saved_bytes' => 0, 'formats' => array(), 'orig_bytes' => 0 );
	}
	$mime = wp_check_filetype( $abs_path )['type'] ?? '';
	if ( ! in_array( $mime, array( 'image/jpeg', 'image/png' ), true ) ) {
		return array( 'converted' => 0, 'saved_bytes' => 0, 'formats' => array(), 'orig_bytes' => 0 );
	}

	$cfg     = eosite_if_get_settings();
	$codecs  = eosite_if_probe_codecs();
	$orig_sz = (int) filesize( $abs_path );
	$made    = 0;
	$saved   = 0;
	$formats = array();

	$targets = array();
	if ( ! empty( $cfg['auto_avif'] ) && ( $codecs['imagick_avif'] || $codecs['gd_avif'] ) ) {
		$targets['avif'] = array( 'ext' => '.avif', 'q' => max( 35, min( 95, (int) $cfg['avif_quality'] ) ) );
	}
	if ( ! empty( $cfg['auto_webp'] ) && ( $codecs['imagick_webp'] || $codecs['gd_webp'] ) ) {
		$targets['webp'] = array( 'ext' => '.webp', 'q' => max( 40, min( 98, (int) $cfg['webp_quality'] ) ) );
	}

	foreach ( $targets as $fmt => $meta ) {
		$dest = $abs_path . $meta['ext'];
		if ( file_exists( $dest ) ) {
			$formats[] = strtoupper( $fmt );
			continue;
		}
		$ok = false;
		if ( class_exists( 'Imagick' ) && ( ( 'avif' === $fmt && $codecs['imagick_avif'] ) || ( 'webp' === $fmt && $codecs['imagick_webp'] ) ) ) {
			try {
				$im = new \Imagick( $abs_path );
				$im->stripImage();
				$im->setImageFormat( strtoupper( $fmt ) );
				$im->setImageCompressionQuality( $meta['q'] );
				$ok = $im->writeImage( $dest );
				$im->clear();
				$im->destroy();
			} catch ( \Exception $e ) {
				$ok = false;
			}
		}

		if ( ! $ok && function_exists( 'imagecreatefromjpeg' ) ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$img = ( 'image/jpeg' === $mime ) ? @imagecreatefromjpeg( $abs_path ) : @imagecreatefrompng( $abs_path );
			if ( $img ) {
				if ( function_exists( 'imagepalettetotruecolor' ) ) {
					@imagepalettetotruecolor( $img ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				}
				if ( 'avif' === $fmt && function_exists( 'imageavif' ) ) {
					$ok = @imageavif( $img, $dest, $meta['q'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				} elseif ( 'webp' === $fmt && function_exists( 'imagewebp' ) ) {
					$ok = @imagewebp( $img, $dest, $meta['q'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				}
				imagedestroy( $img );
			}
		}

		if ( $ok && file_exists( $dest ) ) {
			$new_sz = (int) filesize( $dest );
			if ( $new_sz >= $orig_sz ) {
				wp_delete_file( $dest );
			} else {
				$made++;
				$saved    += ( $orig_sz - $new_sz );
				$formats[] = strtoupper( $fmt );
			}
		}
	}

	return array(
		'converted'   => $made,
		'saved_bytes' => $saved,
		'formats'     => $formats,
		'orig_bytes'  => $orig_sz,
	);
}

/**
 * Convert full image + generated WordPress thumbnail sizes cleanly on upload.
 *
 * @param array<string, mixed> $metadata Attachment metadata.
 * @param int $attachment_id Attachment post ID.
 * @return array<string, mixed>
 */
function eosite_if_on_generate_metadata( $metadata, $attachment_id ) {
	$file = get_attached_file( $attachment_id );
	if ( ! $file || ! file_exists( $file ) ) {
		return $metadata;
	}
	$dir   = trailingslashit( dirname( $file ) );
	$res   = eosite_if_convert_file( $file );
	$made  = (int) $res['converted'];
	$saved = (int) $res['saved_bytes'];

	if ( ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
		foreach ( $metadata['sizes'] as $size_meta ) {
			if ( ! empty( $size_meta['file'] ) ) {
				$sub    = eosite_if_convert_file( $dir . basename( (string) $size_meta['file'] ) );
				$made  += (int) $sub['converted'];
				$saved += (int) $sub['saved_bytes'];
			}
		}
	}

	if ( $made > 0 ) {
		update_post_meta( $attachment_id, '_eosite_imageforge_done', 1 );
		update_post_meta( $attachment_id, '_iforge_saved_bytes', (int) get_post_meta( $attachment_id, '_iforge_saved_bytes', true ) + $saved );
		$stats                = get_option( EOSITE_IF_OPT_STATS, array( 'files' => 0, 'saved_bytes' => 0 ) );
		$stats['files']       = (int) ( $stats['files'] ?? 0 ) + $made;
		$stats['saved_bytes'] = (int) ( $stats['saved_bytes'] ?? 0 ) + $saved;
		update_option( EOSITE_IF_OPT_STATS, $stats, false );
	}
	return $metadata;
}
add_filter( 'wp_generate_attachment_metadata', 'eosite_if_on_generate_metadata', 20, 2 );

add_filter(
	'media_row_actions',
	static function ( $actions, $post ) {
		if ( current_user_can( 'manage_options' ) && in_array( $post->post_mime_type, array( 'image/jpeg', 'image/png' ), true ) ) {
			$url = wp_nonce_url( admin_url( 'admin-post.php?action=iforge_convert_single&id=' . (int) $post->ID ), 'iforge_single_' . (int) $post->ID );
			$actions['imageforge_forge'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Forge AVIF/WebP', 'imageforge' ) . '</a>';
		}
		return $actions;
	},
	10,
	2
);

add_action(
	'admin_post_iforge_convert_single',
	static function () {
		$att_id = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
		check_admin_referer( 'iforge_single_' . $att_id );
		if ( $att_id > 0 && current_user_can( 'manage_options' ) ) {
			$meta = wp_get_attachment_metadata( $att_id );
			if ( is_array( $meta ) ) {
				eosite_if_on_generate_metadata( $meta, $att_id );
			}
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'upload.php' ) );
		exit;
	}
);

/**
 * Clean up generated .avif/.webp siblings when attachment is permanently deleted.
 */
add_action(
	'delete_attachment',
	static function ( $attachment_id ) {
		$file = get_attached_file( $attachment_id );
		if ( ! $file ) {
			return;
		}
		foreach ( array( '.avif', '.webp' ) as $ext ) {
			if ( file_exists( $file . $ext ) ) {
				wp_delete_file( $file . $ext );
			}
		}
	}
);

/**
 * Add Media Library List Column showing ImageForge optimization status & byte savings.
 */
add_filter(
	'manage_media_columns',
	static function ( $columns ) {
		$columns['imageforge'] = __( 'ImageForge', 'imageforge' );
		return $columns;
	}
);

add_action(
	'manage_media_custom_column',
	static function ( $column_name, $post_id ) {
		if ( 'imageforge' !== $column_name ) {
			return;
		}
		$file = get_attached_file( $post_id );
		if ( ! $file || ! file_exists( $file ) ) {
			echo '—';
			return;
		}
		$badges = array();
		if ( file_exists( $file . '.avif' ) ) {
			$badges[] = 'AVIF';
		}
		if ( file_exists( $file . '.webp' ) ) {
			$badges[] = 'WebP';
		}
		if ( empty( $badges ) ) {
			echo '<span style="color:#64748b;">' . esc_html__( 'Original Only', 'imageforge' ) . '</span>';
			return;
		}
		$saved_b = (int) get_post_meta( $post_id, '_iforge_saved_bytes', true );
		$label   = implode( ' + ', $badges );
		if ( $saved_b > 0 ) {
			$label .= ' (-' . round( $saved_b / 1024, 1 ) . ' KB)';
		}
		echo '<span style="display:inline-block;padding:2px 8px;border-radius:99px;background:#dcfce7;color:#166534;font-weight:600;font-size:11px;">' . esc_html( $label ) . '</span>';
	},
	10,
	2
);

/**
 * Wrap local content <img> tags in native <picture> tags when .avif/.webp siblings exist.
 */
add_filter(
	'the_content',
	static function ( $content ) {
		if ( is_admin() || empty( $content ) || false === stripos( $content, '<img' ) ) {
			return $content;
		}
		$cfg = eosite_if_get_settings();
		if ( empty( $cfg['picture_rewrite'] ) ) {
			return $content;
		}
		$uploads = wp_upload_dir();
		$baseurl = trailingslashit( (string) ( $uploads['baseurl'] ?? '' ) );
		$basedir = trailingslashit( (string) ( $uploads['basedir'] ?? '' ) );
		if ( '' === $baseurl || '' === $basedir ) {
			return $content;
		}
		$skip_tokens = array_filter( array_map( 'trim', explode( ',', (string) ( $cfg['skip_classes'] ?? 'no-imageforge' ) ) ) );
		$first_img   = ! empty( $cfg['lcp_priority'] );

		return preg_replace_callback(
			'/<img\b([^>]*\bsrc=["\']([^"\']+\.(?:jpe?g|png))["\'][^>]*)>/i',
			static function ( $m ) use ( $baseurl, $basedir, $skip_tokens, &$first_img ) {
				foreach ( $skip_tokens as $tok ) {
					if ( '' !== $tok && false !== strpos( $m[0], $tok ) ) {
						return $m[0];
					}
				}
				$img_tag = $m[0];
				if ( $first_img ) {
					$first_img = false;
					if ( false === stripos( $img_tag, 'fetchpriority' ) ) {
						$img_tag = str_ireplace( '<img', '<img fetchpriority="high"', $img_tag );
					}
					$img_tag = preg_replace( '/\s*loading=["\']lazy["\']/i', '', $img_tag );
				}
				$src = $m[2];
				if ( 0 !== strpos( $src, $baseurl ) ) {
					return $img_tag;
				}
				$rel     = ltrim( substr( $src, strlen( $baseurl ) ), '/' );
				$abs     = $basedir . $rel;
				$sources = '';
				if ( file_exists( $abs . '.avif' ) ) {
					$sources .= '<source srcset="' . esc_url( $src . '.avif' ) . '" type="image/avif">';
				}
				if ( file_exists( $abs . '.webp' ) ) {
					$sources .= '<source srcset="' . esc_url( $src . '.webp' ) . '" type="image/webp">';
				}
				return '' !== $sources ? ( '<picture>' . $sources . $img_tag . '</picture>' ) : $img_tag;
			},
			$content
		);
	},
	35
);

/**
 * Register Media -> ImageForge screen & enqueue Studio assets strictly there.
 */
add_action(
	'admin_menu',
	static function () {
		add_media_page(
			__( 'ImageForge Studio', 'imageforge' ),
			__( 'ImageForge', 'imageforge' ),
			'manage_options',
			'eosite-imageforge',
			'eosite_if_render_admin_page'
		);
	}
);

add_action(
	'admin_enqueue_scripts',
	static function ( $hook ) {
		if ( 'media_page_eosite-imageforge' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'iforge-admin', EOSITE_IF_URL . 'assets/admin.css', array(), EOSITE_IF_VERSION );
		wp_enqueue_script( 'iforge-admin', EOSITE_IF_URL . 'assets/admin.js', array(), EOSITE_IF_VERSION, true );
		wp_localize_script(
			'iforge-admin',
			'IFORGE_DATA',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'eosite_if_ajax' ),
				'i18n'    => array(
					'running' => __( 'Converting batch cleanly with local codecs...', 'imageforge' ),
					'done'    => __( 'All queued JPEG/PNG attachments and thumbnails processed!', 'imageforge' ),
				),
			)
		);
	}
);

/**
 * AJAX: Chunked Media Library batch conversion with per-file savings breakdown.
 */
add_action(
	'wp_ajax_eosite_if_bulk_step',
	static function () {
		check_ajax_referer( 'eosite_if_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized', 'imageforge' ) ), 403 );
		}
		$paged = isset( $_POST['paged'] ) ? max( 1, absint( wp_unslash( $_POST['paged'] ) ) ) : 1;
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
			$file = get_attached_file( (int) $att_id );
			$meta = wp_get_attachment_metadata( (int) $att_id );
			$before_bytes = (int) get_post_meta( (int) $att_id, '_iforge_saved_bytes', true );
			if ( is_array( $meta ) ) {
				eosite_if_on_generate_metadata( $meta, (int) $att_id );
				$done_count++;
			}
			$after_bytes = (int) get_post_meta( (int) $att_id, '_iforge_saved_bytes', true );
			$items[]     = array(
				'id'       => (int) $att_id,
				'filename' => $file ? basename( $file ) : ( '#' . $att_id ),
				'orig_kb'  => ( $file && file_exists( $file ) ) ? round( (float) filesize( $file ) / 1024, 1 ) : 0,
				'saved_kb' => round( max( 0, $after_bytes ) / 1024, 1 ),
				'delta_kb' => round( max( 0, $after_bytes - $before_bytes ) / 1024, 1 ),
				'avif'     => ( $file && file_exists( $file . '.avif' ) ),
				'webp'     => ( $file && file_exists( $file . '.webp' ) ),
			);
		}
		$stats = get_option( EOSITE_IF_OPT_STATS, array( 'files' => 0, 'saved_bytes' => 0 ) );
		wp_send_json_success(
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
);

/**
 * Render Media -> ImageForge Visual Compression Studio.
 */
function eosite_if_render_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$notice_msg = '';
	if ( isset( $_POST['eosite_if_save'] ) && check_admin_referer( 'eosite_if_save_nonce' ) ) {
		$next = array(
			'auto_webp'       => isset( $_POST['auto_webp'] ) ? 1 : 0,
			'auto_avif'       => isset( $_POST['auto_avif'] ) ? 1 : 0,
			'webp_quality'    => isset( $_POST['webp_quality'] ) ? max( 40, min( 98, absint( wp_unslash( $_POST['webp_quality'] ) ) ) ) : 82,
			'avif_quality'    => isset( $_POST['avif_quality'] ) ? max( 35, min( 95, absint( wp_unslash( $_POST['avif_quality'] ) ) ) ) : 68,
			'picture_rewrite' => isset( $_POST['picture_rewrite'] ) ? 1 : 0,
			'skip_classes'    => isset( $_POST['skip_classes'] ) ? sanitize_text_field( wp_unslash( $_POST['skip_classes'] ) ) : 'no-imageforge',
		);
		update_option( EOSITE_IF_OPT_CFG, $next, false );
		$notice_msg = __( 'ImageForge compression settings saved.', 'imageforge' );
	}

	$cfg    = eosite_if_get_settings();
	$codecs = eosite_if_probe_codecs();
	$stats  = get_option( EOSITE_IF_OPT_STATS, array( 'files' => 0, 'saved_bytes' => 0 ) );
	$saved_mb = round( ( (int) ( $stats['saved_bytes'] ?? 0 ) ) / 1048576, 2 );

	$total_imgs = new WP_Query(
		array(
			'post_type'      => 'attachment',
			'post_mime_type' => array( 'image/jpeg', 'image/png' ),
			'post_status'    => 'inherit',
			'posts_per_page' => 1,
			'fields'         => 'ids',
		)
	);
	$opt_imgs = new WP_Query(
		array(
			'post_type'      => 'attachment',
			'post_mime_type' => array( 'image/jpeg', 'image/png' ),
			'post_status'    => 'inherit',
			'posts_per_page' => 1,
			'meta_key'       => '_eosite_imageforge_done',
			'fields'         => 'ids',
		)
	);
	$lib_total = (int) $total_imgs->found_posts;
	$lib_opt   = (int) $opt_imgs->found_posts;
	$cov_pct   = $lib_total > 0 ? min( 100, (int) round( ( $lib_opt / $lib_total ) * 100 ) ) : 100;
	$ring_dash = round( ( $cov_pct / 100 ) * 251.3, 1 );
	?>
	<div class="wrap if-studio">
		<div class="if-toast <?php echo '' !== $notice_msg ? 'is-visible' : ''; ?>" id="if-toast" role="status"><?php echo esc_html( $notice_msg ); ?></div>

		<div class="if-hero">
			<div class="if-hero-left">
				<div class="if-kicker">
					<span class="if-dot"></span>
					<?php esc_html_e( 'ZERO-QUOTA LOCAL AVIF & WEBP LAB', 'imageforge' ); ?>
					<span class="if-ver">v<?php echo esc_html( EOSITE_IF_VERSION ); ?></span>
				</div>
				<h1><?php esc_html_e( 'ImageForge Optimizer Studio', 'imageforge' ); ?></h1>
				<p><?php esc_html_e( 'Convert every JPEG/PNG upload and thumbnail cleanly on your own PHP 8+ server using Imagick/GD — unlimited images, EXIF stripped, zero monthly API fees.', 'imageforge' ); ?></p>
			</div>
			<div class="if-hero-actions">
				<button type="button" id="eosite-if-bulk-btn" class="if-btn if-btn-primary">
					<?php esc_html_e( 'Run Bulk Library Optimization', 'imageforge' ); ?>
				</button>
			</div>
		</div>

		<div class="if-kpi-grid">
			<div class="if-card if-gauge-card">
				<svg class="if-ring" viewBox="0 0 100 100" aria-hidden="true">
					<circle class="if-ring-bg" cx="50" cy="50" r="40"></circle>
					<circle class="if-ring-fg" cx="50" cy="50" r="40" stroke-dasharray="<?php echo esc_attr( $ring_dash . ' 251.3' ); ?>"></circle>
				</svg>
				<div>
					<div class="if-kpi-lbl"><?php esc_html_e( 'Library Coverage', 'imageforge' ); ?></div>
					<div class="if-kpi-val"><?php echo esc_html( (string) $cov_pct ); ?><span>%</span></div>
					<div class="if-kpi-sub"><?php echo esc_html( $lib_opt . ' / ' . $lib_total . ' ' . __( 'attachments', 'imageforge' ) ); ?></div>
				</div>
			</div>
			<div class="if-card">
				<div class="if-kpi-lbl"><?php esc_html_e( 'Bandwidth Reclaimed', 'imageforge' ); ?></div>
				<div class="if-kpi-val" id="if-total-mb"><?php echo esc_html( (string) $saved_mb ); ?> <small>MB</small></div>
				<div class="if-kpi-sub"><?php esc_html_e( 'Net bytes saved vs originals', 'imageforge' ); ?></div>
			</div>
			<div class="if-card">
				<div class="if-kpi-lbl"><?php esc_html_e( 'Next-Gen Files Built', 'imageforge' ); ?></div>
				<div class="if-kpi-val" id="if-total-files"><?php echo esc_html( (string) ( $stats['files'] ?? 0 ) ); ?></div>
				<div class="if-kpi-sub"><?php esc_html_e( 'Full-size + thumbnail variants', 'imageforge' ); ?></div>
			</div>
			<div class="if-card">
				<div class="if-kpi-lbl"><?php esc_html_e( 'Server Codec Status', 'imageforge' ); ?></div>
				<div class="if-codec-pills">
					<span class="if-codec <?php echo ( $codecs['imagick_avif'] || $codecs['gd_avif'] ) ? 'is-on' : 'is-off'; ?>">AVIF</span>
					<span class="if-codec <?php echo ( $codecs['imagick_webp'] || $codecs['gd_webp'] ) ? 'is-on' : 'is-off'; ?>">WebP</span>
					<span class="if-codec is-on">EXIF Strip</span>
				</div>
				<div class="if-kpi-sub"><?php echo ( $codecs['imagick_webp'] || $codecs['imagick_avif'] ) ? esc_html__( 'Engine: Imagick Hardware', 'imageforge' ) : esc_html__( 'Engine: PHP GD', 'imageforge' ); ?></div>
			</div>
		</div>

		<div class="if-panel">
			<div class="if-panel-head">
				<strong id="eosite-if-progress"><?php esc_html_e( 'Bulk Optimizer Idle — click "Run Bulk Library Optimization" to forge missing AVIF/WebP variants.', 'imageforge' ); ?></strong>
				<span id="if-progress-pct">0%</span>
			</div>
			<div class="if-progress-track"><div class="if-progress-fill" id="if-progress-fill" style="width:0%;"></div></div>
			<div class="if-stream" id="if-conversion-stream" hidden></div>
		</div>

		<div class="if-panel">
			<div class="if-panel-head">
				<h2><?php esc_html_e( 'Compression Profiles & Delivery Rules', 'imageforge' ); ?></h2>
				<div class="if-presets">
					<button type="button" class="if-preset-btn" data-webp="72" data-avif="58"><?php esc_html_e( 'Ultra Slim (72 / 58)', 'imageforge' ); ?></button>
					<button type="button" class="if-preset-btn" data-webp="82" data-avif="68"><?php esc_html_e( 'Balanced (82 / 68)', 'imageforge' ); ?></button>
					<button type="button" class="if-preset-btn" data-webp="90" data-avif="78"><?php esc_html_e( 'Studio Crisp (90 / 78)', 'imageforge' ); ?></button>
				</div>
			</div>
			<form method="post" action="">
				<?php wp_nonce_field( 'eosite_if_save_nonce' ); ?>
				<div class="if-toggle-grid">
					<label class="if-toggle-card"><input type="checkbox" name="auto_avif" value="1" <?php checked( 1, (int) $cfg['auto_avif'] ); ?>><div><strong><?php esc_html_e( 'Auto-Forge AVIF on Upload', 'imageforge' ); ?></strong><span><?php esc_html_e( 'Generates .avif files alongside every upload & thumbnail.', 'imageforge' ); ?></span></div></label>
					<label class="if-toggle-card"><input type="checkbox" name="auto_webp" value="1" <?php checked( 1, (int) $cfg['auto_webp'] ); ?>><div><strong><?php esc_html_e( 'Auto-Forge WebP on Upload', 'imageforge' ); ?></strong><span><?php esc_html_e( 'Broad compatibility fallback when AVIF is unsupported.', 'imageforge' ); ?></span></div></label>
					<label class="if-toggle-card"><input type="checkbox" name="picture_rewrite" value="1" <?php checked( 1, (int) $cfg['picture_rewrite'] ); ?>><div><strong><?php esc_html_e( 'Wrap Post Images in <picture>', 'imageforge' ); ?></strong><span><?php esc_html_e( 'Serves <source type="image/avif"> then WebP automatically.', 'imageforge' ); ?></span></div></label>
					<label class="if-toggle-card"><input type="checkbox" name="lcp_priority" value="1" <?php checked( 1, (int) $cfg['lcp_priority'] ); ?>><div><strong><?php esc_html_e( 'Auto FetchPriority High (LCP Hero)', 'imageforge' ); ?></strong><span><?php esc_html_e( 'Adds fetchpriority="high" to the first content image.', 'imageforge' ); ?></span></div></label>
					<div class="if-toggle-card">
						<div>
							<strong><?php esc_html_e( 'Quality Controls & Exclusions', 'imageforge' ); ?></strong>
							<div class="if-num-inline">
								<label>WebP <input type="number" id="if-webp-q" name="webp_quality" min="40" max="98" value="<?php echo esc_attr( (string) $cfg['webp_quality'] ); ?>" class="small-text"></label>
								<label>AVIF <input type="number" id="if-avif-q" name="avif_quality" min="35" max="95" value="<?php echo esc_attr( (string) $cfg['avif_quality'] ); ?>" class="small-text"></label>
							</div>
							<input type="text" name="skip_classes" class="regular-text" style="margin-top:6px;" value="<?php echo esc_attr( (string) $cfg['skip_classes'] ); ?>" placeholder="no-imageforge, skip-avif">
						</div>
					</div>
				</div>
				<p><button type="submit" name="eosite_if_save" class="if-btn if-btn-primary"><?php esc_html_e( 'Save Compression Profile', 'imageforge' ); ?></button></p>
			</form>
		</div>
	</div>
	<?php
}
