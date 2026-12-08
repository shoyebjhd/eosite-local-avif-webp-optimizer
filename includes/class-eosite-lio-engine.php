<?php
/**
 * Core Local AVIF/WebP Conversion Engine, Background WP-Cron Queue & Delivery Rules.
 *
 * @package EositeLocalImageOptimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Lio_Engine {

	/**
	 * Wire conversion, cleanup, cron, and <picture> delivery hooks.
	 */
	public static function init() {
		add_filter( 'cron_schedules', array( __CLASS__, 'register_cron_schedule' ) );
		add_filter( 'wp_generate_attachment_metadata', array( __CLASS__, 'on_generate_metadata' ), 20, 2 );
		add_action( 'delete_attachment', array( __CLASS__, 'delete_attachment_variants' ) );
		add_action( 'eosite_lio_cron_batch', array( __CLASS__, 'run_cron_batch' ) );

		if ( ! is_admin() ) {
			add_filter( 'the_content', array( __CLASS__, 'rewrite_content_pictures' ), 35 );
		}
	}

	/**
	 * Register 5-minute interval for background batch optimization.
	 *
	 * @param array<string, array<string, mixed>> $schedules Existing cron schedules.
	 * @return array<string, array<string, mixed>>
	 */
	public static function register_cron_schedule( $schedules ) {
		if ( ! isset( $schedules['eosite_lio_five_min'] ) ) {
			$schedules['eosite_lio_five_min'] = array(
				'interval' => 300,
				'display'  => __( 'Every 5 Minutes (EOSITE ImageForge)', 'eosite-local-image-optimizer' ),
			);
		}
		return $schedules;
	}

	/**
	 * Default plugin settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_default_settings() {
		return array(
			'auto_webp'       => 1,
			'auto_avif'       => 1,
			'webp_quality'    => 82,
			'avif_quality'    => 68,
			'max_width'       => 0,
			'picture_rewrite' => 1,
			'rewrite_css_bg'  => 1,
			'lcp_priority'    => 1,
			'cron_auto_bulk'  => 0,
			'skip_classes'    => 'no-imageforge, skip-avif',
		);
	}

	/**
	 * Sanitize and validate incoming ImageForge settings payload.
	 *
	 * @param array<string, mixed> $input Raw settings input.
	 * @return array<string, mixed>
	 */
	public static function sanitize_settings( $input ) {
		$in    = is_array( $input ) ? $input : array();
		$raw_w = isset( $in['max_width'] ) ? absint( $in['max_width'] ) : 0;
		$max_w = $raw_w > 0 ? max( 800, min( 4096, $raw_w ) ) : 0;

		return array(
			'auto_webp'       => ! empty( $in['auto_webp'] ) ? 1 : 0,
			'auto_avif'       => ! empty( $in['auto_avif'] ) ? 1 : 0,
			'webp_quality'    => isset( $in['webp_quality'] ) ? max( 40, min( 98, absint( $in['webp_quality'] ) ) ) : 82,
			'avif_quality'    => isset( $in['avif_quality'] ) ? max( 35, min( 95, absint( $in['avif_quality'] ) ) ) : 68,
			'max_width'       => $max_w,
			'picture_rewrite' => ! empty( $in['picture_rewrite'] ) ? 1 : 0,
			'rewrite_css_bg'  => ! empty( $in['rewrite_css_bg'] ) ? 1 : 0,
			'lcp_priority'    => ! empty( $in['lcp_priority'] ) ? 1 : 0,
			'cron_auto_bulk'  => ! empty( $in['cron_auto_bulk'] ) ? 1 : 0,
			'skip_classes'    => isset( $in['skip_classes'] ) ? sanitize_text_field( (string) $in['skip_classes'] ) : 'no-imageforge, skip-avif',
		);
	}

	/**
	 * Retrieve merged plugin settings safely.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_settings() {
		$saved = get_option( EOSITE_LIO_OPT_CFG, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, self::get_default_settings() );
	}

	/**
	 * Probe local server codec support (Imagick / GD WebP & AVIF).
	 *
	 * @return array<string, bool>
	 */
	public static function probe_codecs() {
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
	 * Convert a single local JPEG or PNG file to .avif and/or .webp siblings.
	 *
	 * @param string $abs_path Source image path.
	 * @return array<string, mixed>
	 */
	public static function convert_file( $abs_path ) {
		if ( ! file_exists( $abs_path ) || ! is_readable( $abs_path ) ) {
			return array( 'converted' => 0, 'saved_bytes' => 0, 'formats' => array(), 'orig_bytes' => 0 );
		}
		$mime = wp_check_filetype( $abs_path )['type'] ?? '';
		if ( ! in_array( $mime, array( 'image/jpeg', 'image/png' ), true ) ) {
			return array( 'converted' => 0, 'saved_bytes' => 0, 'formats' => array(), 'orig_bytes' => 0 );
		}

		$cfg     = self::get_settings();
		$codecs  = self::probe_codecs();
		$orig_sz = (int) filesize( $abs_path );
		$max_w   = ! empty( $cfg['max_width'] ) ? max( 800, min( 4096, absint( $cfg['max_width'] ) ) ) : 0;
		$made    = 0;
		$saved   = 0;
		$formats = array();

		$targets = array();
		if ( ! empty( $cfg['auto_avif'] ) && ( $codecs['imagick_avif'] || $codecs['gd_avif'] ) ) {
			$targets['avif'] = array(
				'ext' => '.avif',
				'q'   => max( 35, min( 95, (int) $cfg['avif_quality'] ) ),
			);
		}
		if ( ! empty( $cfg['auto_webp'] ) && ( $codecs['imagick_webp'] || $codecs['gd_webp'] ) ) {
			$targets['webp'] = array(
				'ext' => '.webp',
				'q'   => max( 40, min( 98, (int) $cfg['webp_quality'] ) ),
			);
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
					if ( method_exists( $im, 'autoOrient' ) ) {
						$im->autoOrient();
					}
					$im->stripImage();
					if ( $max_w > 0 && $im->getImageWidth() > $max_w ) {
						$im->resizeImage( $max_w, 0, \Imagick::FILTER_LANCZOS, 1 );
					}
					$im->setImageFormat( strtoupper( $fmt ) );
					$im->setImageCompressionQuality( $meta['q'] );
					$ok = $im->writeImage( $dest );
					$im->clear();
					$im->destroy();
				} catch ( \Exception $e ) {
					$ok = false;
				}
			}

			if ( ! $ok && ( function_exists( 'imagecreatefromjpeg' ) || function_exists( 'imagecreatefrompng' ) ) ) {
				$img = ( 'image/jpeg' === $mime )
					? ( function_exists( 'imagecreatefromjpeg' ) ? imagecreatefromjpeg( $abs_path ) : false )
					: ( function_exists( 'imagecreatefrompng' ) ? imagecreatefrompng( $abs_path ) : false );
				if ( $img ) {
					if ( function_exists( 'imagepalettetotruecolor' ) ) {
						imagepalettetotruecolor( $img );
					}
					if ( $max_w > 0 && imagesx( $img ) > $max_w && function_exists( 'imagescale' ) ) {
						$scaled = imagescale( $img, $max_w );
						if ( false !== $scaled ) {
							imagedestroy( $img );
							$img = $scaled;
						}
					}
					if ( 'image/png' === $mime && function_exists( 'imagealphablending' ) && function_exists( 'imagesavealpha' ) ) {
						imagealphablending( $img, false );
						imagesavealpha( $img, true );
					}
					if ( 'avif' === $fmt && function_exists( 'imageavif' ) ) {
						$ok = imageavif( $img, $dest, $meta['q'] );
					} elseif ( 'webp' === $fmt && function_exists( 'imagewebp' ) ) {
						$ok = imagewebp( $img, $dest, $meta['q'] );
					}
					imagedestroy( $img );
				}
			}

			if ( $ok && file_exists( $dest ) ) {
				$new_sz = (int) filesize( $dest );
				if ( $new_sz >= $orig_sz ) {
					wp_delete_file( $dest );
				} else {
					++$made;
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
	 * Convert full attachment image and all generated WordPress thumbnail sizes cleanly.
	 *
	 * @param array<string, mixed> $metadata      Attachment metadata.
	 * @param int                  $attachment_id Attachment post ID.
	 * @return array<string, mixed>
	 */
	public static function on_generate_metadata( $metadata, $attachment_id ) {
		$file = get_attached_file( $attachment_id );
		if ( ! $file || ! file_exists( $file ) ) {
			return $metadata;
		}
		$dir   = trailingslashit( dirname( $file ) );
		$res   = self::convert_file( $file );
		$made  = (int) $res['converted'];
		$saved = (int) $res['saved_bytes'];

		if ( ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
			foreach ( $metadata['sizes'] as $size_meta ) {
				if ( ! empty( $size_meta['file'] ) ) {
					$sub    = self::convert_file( $dir . basename( (string) $size_meta['file'] ) );
					$made  += (int) $sub['converted'];
					$saved += (int) $sub['saved_bytes'];
				}
			}
		}

		if ( $made > 0 ) {
			update_post_meta( $attachment_id, '_eosite_lio_done', 1 );
			$prev_saved = (int) get_post_meta( $attachment_id, '_eosite_lio_saved_bytes', true );
			update_post_meta( $attachment_id, '_eosite_lio_saved_bytes', $prev_saved + $saved );

			$stats                = get_option( EOSITE_LIO_OPT_STATS, array( 'files' => 0, 'saved_bytes' => 0 ) );
			$stats                = is_array( $stats ) ? $stats : array( 'files' => 0, 'saved_bytes' => 0 );
			$stats['files']       = (int) ( $stats['files'] ?? 0 ) + $made;
			$stats['saved_bytes'] = (int) ( $stats['saved_bytes'] ?? 0 ) + $saved;
			update_option( EOSITE_LIO_OPT_STATS, $stats, false );
		}

		return $metadata;
	}

	/**
	 * Collect all local file paths (full + thumbnails) belonging to an attachment.
	 *
	 * @param int $attachment_id Attachment post ID.
	 * @return array<int, string>
	 */
	public static function get_attachment_paths( $attachment_id ) {
		$file = get_attached_file( $attachment_id );
		if ( ! $file ) {
			return array();
		}
		$paths = array( $file );
		$dir   = trailingslashit( dirname( $file ) );
		$meta  = wp_get_attachment_metadata( $attachment_id );
		if ( is_array( $meta ) && ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
			foreach ( $meta['sizes'] as $size_meta ) {
				if ( ! empty( $size_meta['file'] ) ) {
					$paths[] = $dir . basename( (string) $size_meta['file'] );
				}
			}
		}
		return array_values( array_unique( $paths ) );
	}

	/**
	 * Remove generated .avif and .webp files for the full image and all thumbnail sizes on delete.
	 *
	 * @param int $attachment_id Attachment ID being deleted.
	 */
	public static function delete_attachment_variants( $attachment_id ) {
		foreach ( self::get_attachment_paths( $attachment_id ) as $path ) {
			foreach ( array( '.avif', '.webp' ) as $ext ) {
				if ( file_exists( $path . $ext ) ) {
					wp_delete_file( $path . $ext );
				}
			}
		}
	}

	/**
	 * Restore an attachment to original-only by removing .avif/.webp variants and resetting stats.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return int Number of variant files removed.
	 */
	public static function revert_attachment( $attachment_id ) {
		$removed = 0;
		foreach ( self::get_attachment_paths( $attachment_id ) as $path ) {
			foreach ( array( '.avif', '.webp' ) as $ext ) {
				if ( file_exists( $path . $ext ) ) {
					wp_delete_file( $path . $ext );
					++$removed;
				}
			}
		}
		$prev_saved = (int) get_post_meta( $attachment_id, '_eosite_lio_saved_bytes', true );
		delete_post_meta( $attachment_id, '_eosite_lio_done' );
		delete_post_meta( $attachment_id, '_eosite_lio_saved_bytes' );

		if ( $removed > 0 || $prev_saved > 0 ) {
			$stats                = get_option( EOSITE_LIO_OPT_STATS, array( 'files' => 0, 'saved_bytes' => 0 ) );
			$stats                = is_array( $stats ) ? $stats : array( 'files' => 0, 'saved_bytes' => 0 );
			$stats['files']       = max( 0, (int) ( $stats['files'] ?? 0 ) - $removed );
			$stats['saved_bytes'] = max( 0, (int) ( $stats['saved_bytes'] ?? 0 ) - $prev_saved );
			update_option( EOSITE_LIO_OPT_STATS, $stats, false );
		}
		return $removed;
	}

	/**
	 * Revert a batch of optimized attachments safely.
	 *
	 * @param int $paged Page index (1-based).
	 * @return array<string, mixed>
	 */
	public static function revert_all_batch( $paged = 1 ) {
		$query = new WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => array( 'image/jpeg', 'image/png' ),
				'post_status'    => 'inherit',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Admin batch revert query (LIMIT 10).
				'meta_key'       => '_eosite_lio_done',
				'posts_per_page' => 10,
				'paged'          => 1,
				'fields'         => 'ids',
			)
		);
		$reverted_files = 0;
		$reverted_posts = 0;
		foreach ( $query->posts as $att_id ) {
			$reverted_files += self::revert_attachment( (int) $att_id );
			++$reverted_posts;
		}
		$remaining = max( 0, (int) $query->found_posts - $reverted_posts );
		if ( 0 === $remaining ) {
			update_option( EOSITE_LIO_OPT_STATS, array( 'files' => 0, 'saved_bytes' => 0 ), false );
			delete_option( EOSITE_LIO_OPT_CURSOR );
		}
		return array(
			'reverted_posts' => $reverted_posts,
			'reverted_files' => $reverted_files,
			'has_more'       => $remaining > 0,
		);
	}

	/**
	 * Synchronize WP-Cron background optimization schedule with plugin settings.
	 *
	 * @param bool $enabled Whether background queue should run.
	 */
	public static function sync_cron_schedule( $enabled ) {
		wp_clear_scheduled_hook( 'eosite_lio_cron_batch' );
		if ( $enabled ) {
			wp_schedule_event( time() + 60, 'eosite_lio_five_min', 'eosite_lio_cron_batch' );
		}
	}

	/**
	 * WP-Cron callback: process up to 5 unoptimized attachments cleanly in the background.
	 */
	public static function run_cron_batch() {
		$cfg = self::get_settings();
		if ( empty( $cfg['cron_auto_bulk'] ) ) {
			self::sync_cron_schedule( false );
			return;
		}
		$cursor = get_option( EOSITE_LIO_OPT_CURSOR, array() );
		if ( is_array( $cursor ) && ! empty( $cursor['paused'] ) ) {
			return;
		}

		$query = new WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => array( 'image/jpeg', 'image/png' ),
				'post_status'    => 'inherit',
				'posts_per_page' => 5,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Background WP-Cron batch query (LIMIT 5).
				'meta_query'     => array(
					array(
						'key'     => '_eosite_lio_done',
						'compare' => 'NOT EXISTS',
					),
				),
				'fields'         => 'ids',
			)
		);

		if ( empty( $query->posts ) ) {
			update_option( EOSITE_LIO_OPT_CURSOR, array( 'last_run' => gmdate( 'Y-m-d H:i:s' ), 'remaining' => 0 ), false );
			return;
		}

		foreach ( $query->posts as $att_id ) {
			$meta = wp_get_attachment_metadata( (int) $att_id );
			if ( is_array( $meta ) ) {
				self::on_generate_metadata( $meta, (int) $att_id );
			}
			// Mark inspected even if original remained smaller to avoid infinite cron loops.
			if ( ! get_post_meta( (int) $att_id, '_eosite_lio_done', true ) ) {
				update_post_meta( (int) $att_id, '_eosite_lio_done', 1 );
			}
		}

		$remaining = max( 0, (int) $query->found_posts - count( $query->posts ) );
		update_option(
			EOSITE_LIO_OPT_CURSOR,
			array(
				'last_run'  => gmdate( 'Y-m-d H:i:s' ),
				'remaining' => $remaining,
			),
			false
		);
	}

	/**
	 * Remove orphaned .avif/.webp variants whose source .jpg/.jpeg/.png file no longer exists on disk.
	 *
	 * @return array<string, int>
	 */
	public static function cleanup_orphans() {
		$uploads = wp_upload_dir();
		$basedir = isset( $uploads['basedir'] ) ? (string) $uploads['basedir'] : '';
		$removed = 0;
		$bytes   = 0;
		$scanned = 0;

		if ( '' === $basedir || ! is_dir( $basedir ) ) {
			return array(
				'removed'         => 0,
				'reclaimed_bytes' => 0,
				'scanned'         => 0,
			);
		}

		try {
			$it = new \RecursiveIteratorIterator(
				new \RecursiveDirectoryIterator( $basedir, \FilesystemIterator::SKIP_DOTS )
			);
			foreach ( $it as $file ) {
				if ( ! $file->isFile() ) {
					continue;
				}
				$path = $file->getPathname();
				if ( ! preg_match( '/\.(?:avif|webp)$/i', $path ) ) {
					continue;
				}
				++$scanned;
				$source_candidate = substr( $path, 0, -5 );
				if ( ! preg_match( '/\.(?:jpe?g|png)$/i', $source_candidate ) ) {
					continue;
				}
				if ( ! file_exists( $source_candidate ) ) {
					$sz = (int) @filesize( $path );
					wp_delete_file( $path );
					if ( ! file_exists( $path ) ) {
						++$removed;
						$bytes += max( 0, $sz );
					}
				}
			}
		} catch ( \Exception $e ) {
			// Skip unreadable directories gracefully.
		}

		return array(
			'removed'         => $removed,
			'reclaimed_bytes' => $bytes,
			'scanned'         => $scanned,
		);
	}

	/**
	 * Wrap local content <img> tags in native <picture> elements (including responsive srcset) and apply LCP fetchpriority.
	 *
	 * @param string $content Post HTML content.
	 * @return string
	 */
	public static function rewrite_content_pictures( $content ) {
		if ( is_admin() || empty( $content ) ) {
			return $content;
		}
		$has_img = false !== stripos( $content, '<img' );
		$has_bg  = false !== stripos( $content, 'background' ) && false !== stripos( $content, 'url(' );
		if ( ! $has_img && ! $has_bg ) {
			return $content;
		}
		$cfg = self::get_settings();
		if ( empty( $cfg['picture_rewrite'] ) && empty( $cfg['rewrite_css_bg'] ) ) {
			return $content;
		}
		$uploads = wp_upload_dir();
		$baseurl = trailingslashit( (string) ( $uploads['baseurl'] ?? '' ) );
		$basedir = trailingslashit( (string) ( $uploads['basedir'] ?? '' ) );
		if ( '' === $baseurl || '' === $basedir ) {
			return $content;
		}
		$skip_tokens           = array_filter( array_map( 'trim', explode( ',', (string) ( $cfg['skip_classes'] ?? 'no-imageforge' ) ) ) );
		$has_existing_priority = ( false !== stripos( $content, 'fetchpriority=' ) )
			|| ( function_exists( 'eosite_opt' ) && function_exists( 'is_singular' ) && function_exists( 'has_post_thumbnail' ) && is_singular() && has_post_thumbnail() );
		$first_img             = ! empty( $cfg['lcp_priority'] ) && ! $has_existing_priority;

		$rewritten = (string) $content;
		if ( $has_img && ! empty( $cfg['picture_rewrite'] ) ) {
			$rewritten = (string) preg_replace_callback(
				'/(<picture\b[^>]*>.*?<\/picture>)|(<img\b[^>]*\bsrc=["\']([^"\']+\.(?:jpe?g|png)(?:\?[^"\']*)?)["\'][^>]*>)/is',
			static function ( $m ) use ( $baseurl, $basedir, $skip_tokens, &$first_img ) {
				if ( ! empty( $m[1] ) ) {
					return $m[1];
				}
				$img_tag = $m[2];
				foreach ( $skip_tokens as $tok ) {
					if ( '' !== $tok && false !== strpos( $img_tag, $tok ) ) {
						return $img_tag;
					}
				}
				if ( $first_img ) {
					$first_img = false;
					if ( false === stripos( $img_tag, 'fetchpriority' ) ) {
						$img_tag = str_ireplace( '<img', '<img fetchpriority="high"', $img_tag );
					}
					$img_tag = (string) preg_replace( '/\s*loading=["\']lazy["\']/i', '', $img_tag );
				}

				$src_raw = (string) ( $m[3] ?? '' );
				$src     = (string) preg_replace( '/\?.*$/', '', $src_raw );

				$srcset_raw = '';
				if ( preg_match( '/\bsrcset=["\']([^"\']+)["\']/i', $img_tag, $sm ) ) {
					$srcset_raw = trim( $sm[1] );
				}
				$sizes_val = '';
				if ( preg_match( '/\bsizes=["\']([^"\']+)["\']/i', $img_tag, $szm ) ) {
					$sizes_val = trim( $szm[1] );
				}

				$avif_entries = array();
				$webp_entries = array();

				if ( '' !== $srcset_raw ) {
					foreach ( explode( ',', $srcset_raw ) as $cand ) {
						$cand = trim( $cand );
						if ( '' === $cand ) {
							continue;
						}
						$parts    = preg_split( '/\s+/', $cand, 2 );
						$cand_url = (string) preg_replace( '/\?.*$/', '', (string) ( $parts[0] ?? '' ) );
						$desc     = isset( $parts[1] ) ? trim( (string) $parts[1] ) : '';
						if ( 0 !== strpos( $cand_url, $baseurl ) || ! preg_match( '/\.(?:jpe?g|png)$/i', $cand_url ) ) {
							continue;
						}
						$rel = ltrim( substr( $cand_url, strlen( $baseurl ) ), '/' );
						$abs = $basedir . $rel;
						$sfx = '' !== $desc ? ( ' ' . esc_attr( $desc ) ) : '';
						if ( file_exists( $abs . '.avif' ) ) {
							$avif_entries[] = esc_url( $cand_url . '.avif' ) . $sfx;
						}
						if ( file_exists( $abs . '.webp' ) ) {
							$webp_entries[] = esc_url( $cand_url . '.webp' ) . $sfx;
						}
					}
				}

				if ( empty( $avif_entries ) && empty( $webp_entries ) && 0 === strpos( $src, $baseurl ) ) {
					$rel = ltrim( substr( $src, strlen( $baseurl ) ), '/' );
					$abs = $basedir . $rel;
					if ( file_exists( $abs . '.avif' ) ) {
						$avif_entries[] = esc_url( $src . '.avif' );
					}
					if ( file_exists( $abs . '.webp' ) ) {
						$webp_entries[] = esc_url( $src . '.webp' );
					}
				}

				$sizes_attr = ( '' !== $sizes_val && '' !== $srcset_raw ) ? ( ' sizes="' . esc_attr( $sizes_val ) . '"' ) : '';
				$sources    = '';
				if ( ! empty( $avif_entries ) ) {
					$sources .= '<source srcset="' . implode( ', ', $avif_entries ) . '"' . $sizes_attr . ' type="image/avif">';
				}
				if ( ! empty( $webp_entries ) ) {
					$sources .= '<source srcset="' . implode( ', ', $webp_entries ) . '"' . $sizes_attr . ' type="image/webp">';
				}
				return '' !== $sources ? ( '<picture>' . $sources . $img_tag . '</picture>' ) : $img_tag;
			},
			$rewritten
		);
		}

		if ( $has_bg && ! empty( $cfg['rewrite_css_bg'] ) ) {
			$rewritten = self::rewrite_inline_css_backgrounds( $rewritten, $baseurl, $basedir );
		}
		return $rewritten;
	}

	/**
	 * Upgrade inline CSS background-image url(...) references to local WebP/AVIF siblings when present.
	 *
	 * @param string $html    Rendered HTML content.
	 * @param string $baseurl Uploads base URL (trailing slash).
	 * @param string $basedir Uploads base dir (trailing slash).
	 * @return string
	 */
	public static function rewrite_inline_css_backgrounds( $html, $baseurl, $basedir ) {
		if ( false === stripos( $html, 'background' ) || false === stripos( $html, 'url(' ) ) {
			return $html;
		}
		return (string) preg_replace_callback(
			'/url\(\s*(["\']?)([^"\')\s]+\.(?:jpe?g|png))(?:\?[^"\')\s]*)?\1\s*\)/i',
			static function ( $m ) use ( $baseurl, $basedir ) {
				$quote = $m[1];
				$url   = $m[2];
				if ( 0 !== strpos( $url, $baseurl ) ) {
					return $m[0];
				}
				$rel = ltrim( substr( $url, strlen( $baseurl ) ), '/' );
				$abs = $basedir . $rel;
				if ( file_exists( $abs . '.webp' ) ) {
					return 'url(' . $quote . esc_url( $url . '.webp' ) . $quote . ')';
				}
				if ( file_exists( $abs . '.avif' ) ) {
					return 'url(' . $quote . esc_url( $url . '.avif' ) . $quote . ')';
				}
				return $m[0];
			},
			$html
		);
	}

	/**
	 * Generate copy-ready Apache .htaccess rules for transparent AVIF/WebP serving.
	 *
	 * @return string
	 */
	public static function get_apache_rewrite_rules() {
		return "# BEGIN EOSITE ImageForge AVIF/WebP Rewrite\n"
			. "<IfModule mod_rewrite.c>\n"
			. "  RewriteEngine On\n"
			. "  RewriteCond %{HTTP_ACCEPT} image/avif\n"
			. "  RewriteCond %{REQUEST_FILENAME}.avif -f\n"
			. "  RewriteRule ^(.+)\\.(jpe?g|png)$ $1.$2.avif [T=image/avif,E=accept:1,L]\n\n"
			. "  RewriteCond %{HTTP_ACCEPT} image/webp\n"
			. "  RewriteCond %{REQUEST_FILENAME}.webp -f\n"
			. "  RewriteRule ^(.+)\\.(jpe?g|png)$ $1.$2.webp [T=image/webp,E=accept:1,L]\n"
			. "</IfModule>\n"
			. "<IfModule mod_headers.c>\n"
			. "  Header append Vary Accept env=REDIRECT_accept\n"
			. "</IfModule>\n"
			. "# END EOSITE ImageForge AVIF/WebP Rewrite";
	}

	/**
	 * Generate copy-ready Nginx configuration snippet for transparent AVIF/WebP serving.
	 *
	 * @return string
	 */
	public static function get_nginx_rewrite_rules() {
		return "# EOSITE ImageForge Nginx Next-Gen Image Delivery\n"
			. "# Place in http {} block:\n"
			. "map \$http_accept \$eosite_img_ext {\n"
			. "  default \"\";\n"
			. "  \"~*image/avif\" \".avif\";\n"
			. "  \"~*image/webp\" \".webp\";\n"
			. "}\n\n"
			. "# Place inside server {} block:\n"
			. "location ~* ^/wp-content/uploads/.+\\.(jpe?g|png)$ {\n"
			. "  add_header Vary Accept;\n"
			. "  try_files \$uri\$eosite_img_ext \$uri =404;\n"
			. "}";
	}
}
