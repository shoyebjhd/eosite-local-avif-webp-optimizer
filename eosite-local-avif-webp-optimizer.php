<?php
/**
 * Plugin Name:       EOSITE ImageForge - Unlimited Local AVIF & WebP Optimizer
 * Plugin URI:        https://eosite.com/open-source/
 * Description:       Unlimited zero-quota replacement for Imagify, ShortPixel & Smush. Automatically converts JPEG/PNG uploads and existing Media Library attachments to next-gen WebP and AVIF using local PHP 8.1+ GD/Imagick codecs—zero external SaaS APIs, zero monthly credits.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Tested up to:      6.7
 * Requires PHP:      7.4
 * Author:            Abdullah Al Shoyeb (EOSITE)
 * Author URI:        https://eosite.com/about/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       eosite-local-avif-webp-optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EOSITE_IF_VERSION', '1.0.0' );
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
				esc_html__( 'Bulk Optimizer', 'eosite-local-avif-webp-optimizer' )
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
 * @return array<string, int> Conversion byte stats.
 */
function eosite_if_convert_file( $abs_path ) {
	if ( ! file_exists( $abs_path ) || ! is_readable( $abs_path ) ) {
		return array( 'converted' => 0, 'saved_bytes' => 0 );
	}
	$mime = wp_check_filetype( $abs_path )['type'] ?? '';
	if ( ! in_array( $mime, array( 'image/jpeg', 'image/png' ), true ) ) {
		return array( 'converted' => 0, 'saved_bytes' => 0 );
	}

	$cfg      = eosite_if_get_settings();
	$codecs   = eosite_if_probe_codecs();
	$orig_sz  = (int) filesize( $abs_path );
	$made     = 0;
	$saved    = 0;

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
			$img = ( 'image/jpeg' === $mime ) ? @imagecreatefromjpeg( $abs_path ) : @imagecreatefrompng( $abs_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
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
			// Never serve larger next-gen files than the source file.
			if ( $new_sz >= $orig_sz ) {
				wp_delete_file( $dest );
			} else {
				$made++;
				$saved += ( $orig_sz - $new_sz );
			}
		}
	}

	return array( 'converted' => $made, 'saved_bytes' => $saved );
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
	$made  = $res['converted'];
	$saved = $res['saved_bytes'];

	if ( ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
		foreach ( $metadata['sizes'] as $size_meta ) {
			if ( ! empty( $size_meta['file'] ) ) {
				$sub = eosite_if_convert_file( $dir . basename( (string) $size_meta['file'] ) );
				$made  += $sub['converted'];
				$saved += $sub['saved_bytes'];
			}
		}
	}

	if ( $made > 0 ) {
		update_post_meta( $attachment_id, '_eosite_imageforge_done', 1 );
		$stats                = get_option( EOSITE_IF_OPT_STATS, array( 'files' => 0, 'saved_bytes' => 0 ) );
		$stats['files']       = (int) ( $stats['files'] ?? 0 ) + $made;
		$stats['saved_bytes'] = (int) ( $stats['saved_bytes'] ?? 0 ) + $saved;
		update_option( EOSITE_IF_OPT_STATS, $stats, false );
	}
	return $metadata;
}
add_filter( 'wp_generate_attachment_metadata', 'eosite_if_on_generate_metadata', 20, 2 );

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
 * Optionally wrap local content <img> tags in native <picture> tags when .avif/.webp exists on disk.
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

		return preg_replace_callback(
			'/<img\b([^>]*\bsrc=["\']([^"\']+\.(?:jpe?g|png))["\'][^>]*)>/i',
			static function ( $m ) use ( $baseurl, $basedir ) {
				$src = $m[2];
				if ( 0 !== strpos( $src, $baseurl ) ) {
					return $m[0];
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
				return '' !== $sources ? ( '<picture>' . $sources . $m[0] . '</picture>' ) : $m[0];
			},
			$content
		);
	},
	35
);

/**
 * Media -> EOSITE ImageForge Admin Page + AJAX Bulk Converter.
 */
add_action(
	'admin_menu',
	static function () {
		add_media_page(
			__( 'EOSITE ImageForge', 'eosite-local-avif-webp-optimizer' ),
			__( 'EOSITE ImageForge', 'eosite-local-avif-webp-optimizer' ),
			'manage_options',
			'eosite-imageforge',
			'eosite_if_render_admin_page'
		);
	}
);

add_action(
	'wp_ajax_eosite_if_bulk_step',
	static function () {
		check_ajax_referer( 'eosite_if_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Unauthorized' ), 403 );
		}
		$paged = isset( $_POST['paged'] ) ? max( 1, absint( wp_unslash( $_POST['paged'] ) ) ) : 1;
		$query = new WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => array( 'image/jpeg', 'image/png' ),
				'post_status'    => 'inherit',
				'posts_per_page' => 10,
				'paged'          => $paged,
				'fields'         => 'ids',
			)
		);
		$done_count = 0;
		foreach ( $query->posts as $att_id ) {
			$meta = wp_get_attachment_metadata( $att_id );
			if ( is_array( $meta ) ) {
				eosite_if_on_generate_metadata( $meta, (int) $att_id );
				$done_count++;
			}
		}
		wp_send_json_success(
			array(
				'processed'   => $done_count,
				'total_pages' => (int) $query->max_num_pages,
				'has_more'    => $paged < (int) $query->max_num_pages,
			)
		);
	}
);

function eosite_if_render_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( isset( $_POST['eosite_if_save'] ) && check_admin_referer( 'eosite_if_save_nonce' ) ) {
		update_option(
			EOSITE_IF_OPT_CFG,
			array(
				'auto_webp'       => isset( $_POST['auto_webp'] ) ? 1 : 0,
				'auto_avif'       => isset( $_POST['auto_avif'] ) ? 1 : 0,
				'webp_quality'    => isset( $_POST['webp_quality'] ) ? max( 40, min( 98, absint( wp_unslash( $_POST['webp_quality'] ) ) ) ) : 82,
				'avif_quality'    => isset( $_POST['avif_quality'] ) ? max( 35, min( 95, absint( wp_unslash( $_POST['avif_quality'] ) ) ) ) : 68,
				'picture_rewrite' => isset( $_POST['picture_rewrite'] ) ? 1 : 0,
			),
			false
		);
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'ImageForge codec settings updated.', 'eosite-local-avif-webp-optimizer' ) . '</p></div>';
	}

	$cfg    = eosite_if_get_settings();
	$codecs = eosite_if_probe_codecs();
	$stats  = get_option( EOSITE_IF_OPT_STATS, array( 'files' => 0, 'saved_bytes' => 0 ) );
	$nonce  = wp_create_nonce( 'eosite_if_ajax' );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'EOSITE ImageForge — Unlimited Local AVIF & WebP Optimizer', 'eosite-local-avif-webp-optimizer' ); ?></h1>
		<p>
			<?php esc_html_e( 'Convert unlimited images locally with PHP GD / Imagick — zero API keys, zero credit quotas.', 'eosite-local-avif-webp-optimizer' ); ?>
			<a href="https://eosite.com/tools/speed-audit/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Check Page Weight & CWV ->', 'eosite-local-avif-webp-optimizer' ); ?></a>
		</p>

		<div class="card" style="max-width:860px;padding:16px 20px;margin-bottom:20px;">
			<h2><?php esc_html_e( 'Server Codec Capabilities & Savings', 'eosite-local-avif-webp-optimizer' ); ?></h2>
			<p>
				<strong>PHP:</strong> <?php echo esc_html( PHP_VERSION ); ?> &middot;
				<strong>Imagick WebP:</strong> <?php echo $codecs['imagick_webp'] ? 'YES' : 'NO'; ?> &middot;
				<strong>Imagick AVIF:</strong> <?php echo $codecs['imagick_avif'] ? 'YES' : 'NO'; ?> &middot;
				<strong>GD WebP:</strong> <?php echo $codecs['gd_webp'] ? 'YES' : 'NO'; ?> &middot;
				<strong>GD AVIF:</strong> <?php echo $codecs['gd_avif'] ? 'YES' : 'NO'; ?>
			</p>
			<p>
				<strong><?php esc_html_e( 'Next-Gen Files Created:', 'eosite-local-avif-webp-optimizer' ); ?></strong> <?php echo esc_html( (string) ( $stats['files'] ?? 0 ) ); ?> &middot;
				<strong><?php esc_html_e( 'Cumulative Payload Saved:', 'eosite-local-avif-webp-optimizer' ); ?></strong> <?php echo esc_html( size_format( (int) ( $stats['saved_bytes'] ?? 0 ) ) ); ?>
			</p>
			<button type="button" id="eosite-if-bulk-btn" class="button button-primary"><?php esc_html_e( 'Bulk Optimize Existing JPEG & PNG Media Library', 'eosite-local-avif-webp-optimizer' ); ?></button>
			<span id="eosite-if-bulk-status" style="margin-left:12px;font-weight:600;"></span>
		</div>

		<form method="post" action="">
			<?php wp_nonce_field( 'eosite_if_save_nonce' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Formats & Markup', 'eosite-local-avif-webp-optimizer' ); ?></th>
					<td>
						<label><input type="checkbox" name="auto_avif" value="1" <?php checked( 1, (int) $cfg['auto_avif'] ); ?>> <?php esc_html_e( 'Generate AVIF copies on upload / bulk convert', 'eosite-local-avif-webp-optimizer' ); ?></label><br>
						<label><input type="checkbox" name="auto_webp" value="1" <?php checked( 1, (int) $cfg['auto_webp'] ); ?>> <?php esc_html_e( 'Generate WebP copies on upload / bulk convert', 'eosite-local-avif-webp-optimizer' ); ?></label><br>
						<label><input type="checkbox" name="picture_rewrite" value="1" <?php checked( 1, (int) $cfg['picture_rewrite'] ); ?>> <?php esc_html_e( 'Wrap content <img> tags in <picture> (AVIF -> WebP -> fallback)', 'eosite-local-avif-webp-optimizer' ); ?></label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="avif_quality"><?php esc_html_e( 'AVIF / WebP Quality', 'eosite-local-avif-webp-optimizer' ); ?></label></th>
					<td>
						AVIF: <input type="number" id="avif_quality" name="avif_quality" min="35" max="95" value="<?php echo esc_attr( (string) $cfg['avif_quality'] ); ?>" class="small-text">
						WebP: <input type="number" name="webp_quality" min="40" max="98" value="<?php echo esc_attr( (string) $cfg['webp_quality'] ); ?>" class="small-text">
					</td>
				</tr>
			</table>
			<?php submit_button( __( 'Save Codec Settings', 'eosite-local-avif-webp-optimizer' ), 'primary', 'eosite_if_save' ); ?>
		</form>
	</div>
	<script>
	(function(){
		var btn = document.getElementById('eosite-if-bulk-btn');
		var st = document.getElementById('eosite-if-bulk-status');
		var nonce = <?php echo wp_json_encode( $nonce ); ?>;
		if (!btn) return;
		btn.addEventListener('click', async function() {
			btn.disabled = true;
			var paged = 1;
			while (true) {
				st.textContent = 'Converting batch page ' + paged + '...';
				var fd = new FormData();
				fd.append('action', 'eosite_if_bulk_step');
				fd.append('nonce', nonce);
				fd.append('paged', paged);
				var r = await fetch(ajaxurl, { method: 'POST', body: fd });
				var res = await r.json();
				if (!res.success) { st.textContent = 'Error during conversion.'; break; }
				if (!res.data.has_more) { st.textContent = 'Bulk local AVIF/WebP conversion complete!'; break; }
				paged++;
			}
			btn.disabled = false;
		});
	})();
	</script>
	<?php
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command(
		'eosite-images',
		static function () {
			$ids = get_posts(
				array(
					'post_type'      => 'attachment',
					'post_mime_type' => array( 'image/jpeg', 'image/png' ),
					'post_status'    => 'inherit',
					'posts_per_page' => -1,
					'fields'         => 'ids',
				)
			);
			foreach ( $ids as $id ) {
				$meta = wp_get_attachment_metadata( $id );
				if ( is_array( $meta ) ) {
					eosite_if_on_generate_metadata( $meta, (int) $id );
				}
			}
			WP_CLI::success( sprintf( 'Processed %d Media Library images locally.', count( $ids ) ) );
		}
	);
}
