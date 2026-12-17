<?php
/**
 * Core Local AVIF/WebP Conversion Engine, Background WP-Cron Queue,
 * Theme Folder Optimizer & Full-Site Delivery Rules.
 *
 * @package EositeLocalImageOptimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Lio_Engine {

	/**
	 * Request-level cached codec capability probe.
	 *
	 * @var array<string, bool>|null
	 */
	private static $codecs_cache = null;

	/**
	 * Tracks whether the front-end LCP hero priority hint has already been emitted on this request.
	 *
	 * @var bool
	 */
	private static $lcp_applied = false;

	/**
	 * Guards against recursive metadata updates during Media Editor crop/rotate flows.
	 *
	 * @var array<int, bool>
	 */
	private static $updating_ids = array();

	/**
	 * Wire conversion, cleanup, cron, and full-site delivery hooks.
	 */
	public static function init() {
		add_filter( 'cron_schedules', array( __CLASS__, 'register_cron_schedule' ) );
		add_filter( 'wp_generate_attachment_metadata', array( __CLASS__, 'on_generate_metadata' ), 20, 2 );
		add_filter( 'wp_update_attachment_metadata', array( __CLASS__, 'on_update_metadata' ), 20, 2 );
		add_action( 'delete_attachment', array( __CLASS__, 'delete_attachment_variants' ) );
		add_action( 'eosite_lio_cron_batch', array( __CLASS__, 'run_cron_batch' ) );

		if ( ! is_admin() ) {
			add_filter( 'the_content', array( __CLASS__, 'rewrite_content_pictures' ), 35 );
			$cfg = self::get_settings();
			if ( ! empty( $cfg['full_site_delivery'] ) ) {
				add_filter( 'post_thumbnail_html', array( __CLASS__, 'rewrite_fragment_pictures' ), 35 );
				add_filter( 'wp_get_attachment_image', array( __CLASS__, 'rewrite_fragment_pictures' ), 35 );
				add_filter( 'render_block', array( __CLASS__, 'rewrite_block_pictures' ), 35, 2 );
				add_filter( 'woocommerce_single_product_image_thumbnail_html', array( __CLASS__, 'rewrite_fragment_pictures' ), 35 );
				add_filter( 'elementor/widget/render_content', array( __CLASS__, 'rewrite_fragment_pictures' ), 35 );
			}
		}
	}

	/**
	 * Reset per-request state (useful in CLI/tests).
	 */
	public static function reset_runtime_state() {
		self::$codecs_cache = null;
		self::$lcp_applied  = false;
		self::$updating_ids = array();
	}

	/**
	 * Initialize and return the WordPress Filesystem instance when available.
	 *
	 * @param string $context Optional filesystem path context (defaults to uploads basedir).
	 * @return WP_Filesystem_Base|null
	 */
	private static function get_filesystem( $context = '' ) {
		global $wp_filesystem;
		if ( is_object( $wp_filesystem ) && method_exists( $wp_filesystem, 'move' ) ) {
			return $wp_filesystem;
		}
		if ( ! function_exists( 'WP_Filesystem' ) && defined( 'ABSPATH' ) ) {
			$file_api = ABSPATH . 'wp-admin/includes/file.php';
			if ( file_exists( $file_api ) ) {
				require_once $file_api;
			}
		}
		if ( '' === $context ) {
			$uploads = wp_upload_dir();
			$context = isset( $uploads['basedir'] ) ? (string) $uploads['basedir'] : '';
		}
		if ( function_exists( 'WP_Filesystem' ) ) {
			WP_Filesystem( false, '' !== $context ? $context : false, true );
			if ( is_object( $wp_filesystem ) && method_exists( $wp_filesystem, 'move' ) ) {
				return $wp_filesystem;
			}
		}
		return null;
	}

	/**
	 * Return the dedicated uploads cache subfolder path and URL for non-library theme variants.
	 *
	 * @return array<string, string>
	 */
	public static function get_cache_dir_info() {
		$uploads = wp_upload_dir();
		if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) || empty( $uploads['baseurl'] ) ) {
			return array(
				'basedir' => '',
				'baseurl' => '',
			);
		}
		return array(
			'basedir' => trailingslashit( (string) $uploads['basedir'] ) . 'eosite-lio-cache',
			'baseurl' => trailingslashit( (string) $uploads['baseurl'] ) . 'eosite-lio-cache',
		);
	}

	/**
	 * Verify that a target file path resolves strictly inside wp_upload_dir()['basedir'].
	 *
	 * @param string $abs_path Candidate filesystem path.
	 * @return bool
	 */
	public static function is_path_inside_uploads( $abs_path ) {
		$uploads      = wp_upload_dir();
		$uploads_real = ! empty( $uploads['basedir'] ) ? realpath( (string) $uploads['basedir'] ) : false;
		if ( false === $uploads_real || ! is_dir( $uploads_real ) ) {
			return false;
		}
		$uploads_prefix = trailingslashit( str_replace( '\\', '/', $uploads_real ) );
		$norm           = str_replace( '\\', '/', trim( (string) $abs_path ) );
		if ( '' === $norm || preg_match( '#(^|/)\.\.(?:/|$)#', $norm ) ) {
			return false;
		}
		if ( file_exists( $abs_path ) ) {
			$target_real = realpath( $abs_path );
			if ( false === $target_real ) {
				return false;
			}
			$target_norm = str_replace( '\\', '/', $target_real );
			return 0 === strpos( trailingslashit( $target_norm ), $uploads_prefix ) && $target_norm !== rtrim( $uploads_prefix, '/' );
		}
		$cursor = dirname( $abs_path );
		while ( '' !== $cursor && $cursor !== dirname( $cursor ) && ! is_dir( $cursor ) ) {
			$cursor = dirname( $cursor );
		}
		$dir_real = is_dir( $cursor ) ? realpath( $cursor ) : false;
		if ( false === $dir_real ) {
			return false;
		}
		$dir_norm = trailingslashit( str_replace( '\\', '/', $dir_real ) );
		return 0 === strpos( $dir_norm, $uploads_prefix );
	}

	/**
	 * Collect official WordPress theme directories and URLs mapped to uploads/eosite-lio-cache buckets.
	 *
	 * @return array<int, array<string, string>>
	 */
	private static function get_theme_source_roots() {
		$roots = array();

		$add_root = static function ( $dir, $url, $bucket ) use ( &$roots ) {
			$real = realpath( (string) $dir );
			if ( false === $real || ! is_dir( $real ) || '' === trim( (string) $url ) ) {
				return;
			}
			$real_norm   = str_replace( '\\', '/', $real );
			$real_prefix = trailingslashit( $real_norm );
			foreach ( $roots as $existing ) {
				if ( 0 === strpos( $real_prefix, trailingslashit( $existing['dir'] ) ) ) {
					return;
				}
			}
			$roots[] = array(
				'dir'    => $real_norm,
				'url'    => trailingslashit( (string) $url ),
				'bucket' => $bucket,
			);
		};

		if ( function_exists( 'get_theme_root' ) && function_exists( 'get_theme_root_uri' ) ) {
			$add_root( get_theme_root(), get_theme_root_uri(), 'themes' );
		}

		$sanitize_slug = static function ( $raw_dir ) {
			$base = basename( (string) $raw_dir );
			$slug = function_exists( 'sanitize_file_name' ) ? sanitize_file_name( $base ) : $base;
			$slug = (string) preg_replace( '/[^a-zA-Z0-9._-]/', '', $slug );
			return '' !== $slug ? $slug : 'theme';
		};

		if ( function_exists( 'get_stylesheet_directory' ) && function_exists( 'get_stylesheet_directory_uri' ) ) {
			$style_dir = get_stylesheet_directory();
			$add_root( $style_dir, get_stylesheet_directory_uri(), 'theme-child/' . $sanitize_slug( $style_dir ) );
		}
		if ( function_exists( 'get_template_directory' ) && function_exists( 'get_template_directory_uri' ) ) {
			$tpl_dir = get_template_directory();
			$add_root( $tpl_dir, get_template_directory_uri(), 'theme-parent/' . $sanitize_slug( $tpl_dir ) );
		}

		return $roots;
	}

	/**
	 * Map an eligible source image (inside uploads or active themes) to a write-safe variant base path inside uploads.
	 *
	 * @param string $abs_path Source image filesystem path.
	 * @return string Write-safe destination base path (without .avif/.webp extension), or empty string if disallowed.
	 */
	public static function get_variant_base_path_for_source( $abs_path ) {
		$real = realpath( (string) $abs_path );
		if ( false === $real || ! is_file( $real ) ) {
			return '';
		}
		$real_norm    = str_replace( '\\', '/', $real );
		$uploads      = wp_upload_dir();
		$uploads_real = ! empty( $uploads['basedir'] ) ? realpath( (string) $uploads['basedir'] ) : false;
		$cache        = self::get_cache_dir_info();

		if ( '' !== $cache['basedir'] ) {
			$cache_real = realpath( $cache['basedir'] );
			if ( false !== $cache_real && 0 === strpos( $real_norm, trailingslashit( str_replace( '\\', '/', $cache_real ) ) ) ) {
				return '';
			}
		}

		if ( false !== $uploads_real ) {
			$uploads_prefix = trailingslashit( str_replace( '\\', '/', $uploads_real ) );
			if ( 0 === strpos( $real_norm, $uploads_prefix ) ) {
				return $real_norm;
			}
		}

		if ( '' === $cache['basedir'] ) {
			return '';
		}

		foreach ( self::get_theme_source_roots() as $entry ) {
			$prefix = trailingslashit( $entry['dir'] );
			if ( 0 === strpos( $real_norm, $prefix ) ) {
				$rel = ltrim( substr( $real_norm, strlen( $prefix ) ), '/' );
				if ( '' !== $rel && ! preg_match( '#(^|/)\.\.(?:/|$)#', $rel ) ) {
					return trailingslashit( $cache['basedir'] ) . $entry['bucket'] . '/' . $rel;
				}
			}
		}

		return '';
	}

	/**
	 * Read leading bytes from a local file safely using SplFileObject.
	 *
	 * @param string $abs_path Local file path.
	 * @param int    $bytes    Maximum bytes to read.
	 * @return string
	 */
	private static function read_file_head( $abs_path, $bytes ) {
		if ( ! is_readable( $abs_path ) ) {
			return '';
		}
		try {
			$sf = new \SplFileObject( $abs_path, 'rb' );
			$data = $sf->fread( max( 1, (int) $bytes ) );
			return is_string( $data ) ? $data : '';
		} catch ( \Exception $e ) {
			return '';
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
				'display'  => __( 'Every 5 Minutes (EOSITE Local Image Optimizer)', 'eosite-local-image-optimizer' ),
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
			'auto_webp'          => 1,
			'auto_avif'          => 1,
			'webp_quality'       => 82,
			'avif_quality'       => 68,
			'max_width'          => 0,
			'smart_png_mode'     => 1,
			'preserve_icc'       => 1,
			'picture_rewrite'    => 1,
			'full_site_delivery' => 1,
			'rewrite_css_bg'     => 1,
			'lcp_priority'       => 1,
			'cls_dimensions'     => 1,
			'cron_auto_bulk'     => 0,
			'custom_folders'     => 'themes',
			'skip_classes'       => 'no-local-opt, skip-avif, skip-webp',
		);
	}

	/**
	 * Sanitize and validate incoming settings payload.
	 *
	 * @param array<string, mixed> $input Raw settings input.
	 * @return array<string, mixed>
	 */
	public static function sanitize_settings( $input ) {
		$in    = is_array( $input ) ? $input : array();
		$raw_w = isset( $in['max_width'] ) ? absint( $in['max_width'] ) : 0;
		$max_w = $raw_w > 0 ? max( 800, min( 4096, $raw_w ) ) : 0;

		$folders_raw = isset( $in['custom_folders'] ) ? sanitize_text_field( (string) $in['custom_folders'] ) : 'themes';

		return array(
			'auto_webp'          => ! empty( $in['auto_webp'] ) ? 1 : 0,
			'auto_avif'          => ! empty( $in['auto_avif'] ) ? 1 : 0,
			'webp_quality'       => isset( $in['webp_quality'] ) ? max( 40, min( 98, absint( $in['webp_quality'] ) ) ) : 82,
			'avif_quality'       => isset( $in['avif_quality'] ) ? max( 35, min( 95, absint( $in['avif_quality'] ) ) ) : 68,
			'max_width'          => $max_w,
			'smart_png_mode'     => ! empty( $in['smart_png_mode'] ) ? 1 : 0,
			'preserve_icc'       => ! empty( $in['preserve_icc'] ) ? 1 : 0,
			'picture_rewrite'    => ! empty( $in['picture_rewrite'] ) ? 1 : 0,
			'full_site_delivery' => ! empty( $in['full_site_delivery'] ) ? 1 : 0,
			'rewrite_css_bg'     => ! empty( $in['rewrite_css_bg'] ) ? 1 : 0,
			'lcp_priority'       => ! empty( $in['lcp_priority'] ) ? 1 : 0,
			'cls_dimensions'     => ! empty( $in['cls_dimensions'] ) ? 1 : 0,
			'cron_auto_bulk'     => ! empty( $in['cron_auto_bulk'] ) ? 1 : 0,
			'custom_folders'     => '' !== trim( $folders_raw ) ? $folders_raw : 'themes',
			'skip_classes'       => isset( $in['skip_classes'] ) ? sanitize_text_field( (string) $in['skip_classes'] ) : 'no-local-opt, skip-avif, skip-webp',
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
	 * Probe local server codec support (Imagick / GD WebP & AVIF) with per-request caching.
	 *
	 * @return array<string, bool>
	 */
	public static function probe_codecs() {
		if ( null !== self::$codecs_cache ) {
			return self::$codecs_cache;
		}
		$imagick_formats = array();
		if ( class_exists( 'Imagick' ) ) {
			try {
				$imagick_formats = array_map( 'strtoupper', (array) \Imagick::queryFormats() );
			} catch ( \Exception $e ) {
				$imagick_formats = array();
			}
		}
		self::$codecs_cache = array(
			'imagick_webp' => in_array( 'WEBP', $imagick_formats, true ),
			'imagick_avif' => in_array( 'AVIF', $imagick_formats, true ),
			'gd_webp'      => function_exists( 'imagewebp' ),
			'gd_avif'      => function_exists( 'imageavif' ),
		);
		return self::$codecs_cache;
	}

	/**
	 * Detect whether a PNG is animated (APNG acTL chunk) to avoid flattening animations.
	 *
	 * @param string $abs_path File path.
	 * @param string $mime     Detected MIME type.
	 * @return bool
	 */
	public static function is_animated_image( $abs_path, $mime ) {
		if ( 'image/png' !== $mime ) {
			return false;
		}
		$chunk = self::read_file_head( $abs_path, 4096 );
		return '' !== $chunk && false !== strpos( $chunk, 'acTL' );
	}

	/**
	 * Detect whether a PNG represents a graphic/logo/UI asset with transparency or crisp palette
	 * so smart PNG mode can preserve sharp edges without banding.
	 *
	 * @param string $abs_path File path.
	 * @param string $mime     Detected MIME type.
	 * @return bool
	 */
	public static function detect_graphic_png( $abs_path, $mime ) {
		if ( 'image/png' !== $mime ) {
			return false;
		}
		$header = self::read_file_head( $abs_path, 32 );
		if ( strlen( $header ) < 26 ) {
			return false;
		}
		// PNG IHDR byte 25 is color type: 3 = indexed palette, 4 = grayscale+alpha, 6 = RGBA.
		$color_type = ord( $header[25] );
		return in_array( $color_type, array( 3, 4, 6 ), true );
	}

	/**
	 * Auto-orient a GD JPEG resource from its EXIF Orientation tag before encoding.
	 *
	 * @param \GdImage|resource $img      GD image resource/object.
	 * @param string            $abs_path Source JPEG path.
	 * @return \GdImage|resource
	 */
	private static function gd_auto_orient_jpeg( $img, $abs_path ) {
		if ( ! function_exists( 'exif_read_data' ) || ! function_exists( 'imagerotate' ) ) {
			return $img;
		}
		$exif = exif_read_data( $abs_path );
		if ( ! is_array( $exif ) || empty( $exif['Orientation'] ) ) {
			return $img;
		}
		$angle = 0;
		switch ( (int) $exif['Orientation'] ) {
			case 3:
				$angle = 180;
				break;
			case 6:
				$angle = -90;
				break;
			case 8:
				$angle = 90;
				break;
		}
		if ( 0 !== $angle ) {
			$rotated = imagerotate( $img, $angle, 0 );
			if ( false !== $rotated ) {
				imagedestroy( $img );
				return $rotated;
			}
		}
		return $img;
	}

	/**
	 * Move temporary encoded file to final destination inside uploads using WP_Filesystem::move().
	 *
	 * @param string $tmp  Temporary path inside uploads.
	 * @param string $dest Destination path inside uploads.
	 * @return bool
	 */
	private static function move_temp_to_dest( $tmp, $dest ) {
		if ( ! self::is_path_inside_uploads( $tmp ) || ! self::is_path_inside_uploads( $dest ) ) {
			return false;
		}
		$fs = self::get_filesystem( dirname( $dest ) );
		if ( $fs && method_exists( $fs, 'move' ) ) {
			return (bool) $fs->move( $tmp, $dest, true );
		}
		return false;
	}

	/**
	 * Convert a single local JPEG or PNG file to .avif and/or .webp atomically inside wp_upload_dir().
	 *
	 * @param string $abs_path       Source image path.
	 * @param bool   $force          Re-encode even if variant files already exist.
	 * @param string $dest_base_path Optional pre-validated variant base path inside uploads.
	 * @return array<string, mixed>
	 */
	public static function convert_file( $abs_path, $force = false, $dest_base_path = '' ) {
		if ( ! file_exists( $abs_path ) || ! is_readable( $abs_path ) ) {
			return array( 'converted' => 0, 'saved_bytes' => 0, 'formats' => array(), 'orig_bytes' => 0 );
		}
		$ft   = wp_check_filetype( $abs_path );
		$mime = isset( $ft['type'] ) ? (string) $ft['type'] : '';
		if ( ! in_array( $mime, array( 'image/jpeg', 'image/png' ), true ) ) {
			return array( 'converted' => 0, 'saved_bytes' => 0, 'formats' => array(), 'orig_bytes' => 0 );
		}
		$orig_sz = (int) filesize( $abs_path );
		if ( $orig_sz < 1024 ) {
			return array( 'converted' => 0, 'saved_bytes' => 0, 'formats' => array(), 'orig_bytes' => $orig_sz );
		}
		if ( self::is_animated_image( $abs_path, $mime ) ) {
			return array( 'converted' => 0, 'saved_bytes' => 0, 'formats' => array(), 'orig_bytes' => $orig_sz );
		}

		$target_base = '' !== (string) $dest_base_path ? (string) $dest_base_path : self::get_variant_base_path_for_source( $abs_path );
		if ( '' === $target_base || ! self::is_path_inside_uploads( $target_base ) ) {
			return array( 'converted' => 0, 'saved_bytes' => 0, 'formats' => array(), 'orig_bytes' => $orig_sz );
		}
		$dest_dir = dirname( $target_base );
		if ( ! is_dir( $dest_dir ) ) {
			wp_mkdir_p( $dest_dir );
		}
		if ( ! is_dir( $dest_dir ) || ! wp_is_writable( $dest_dir ) ) {
			return array( 'converted' => 0, 'saved_bytes' => 0, 'formats' => array(), 'orig_bytes' => $orig_sz );
		}

		$cfg        = self::get_settings();
		$codecs     = self::probe_codecs();
		$max_w      = ! empty( $cfg['max_width'] ) ? max( 800, min( 4096, absint( $cfg['max_width'] ) ) ) : 0;
		$is_graphic = ! empty( $cfg['smart_png_mode'] ) && self::detect_graphic_png( $abs_path, $mime );
		$keep_icc   = ! empty( $cfg['preserve_icc'] );

		$made    = 0;
		$saved   = 0;
		$formats = array();

		$targets = array();
		if ( ! empty( $cfg['auto_avif'] ) && ( $codecs['imagick_avif'] || $codecs['gd_avif'] ) ) {
			$aq = max( 35, min( 95, (int) $cfg['avif_quality'] ) );
			if ( $is_graphic ) {
				$aq = max( $aq, 84 );
			}
			$targets['avif'] = array(
				'ext' => '.avif',
				'q'   => $aq,
			);
		}
		if ( ! empty( $cfg['auto_webp'] ) && ( $codecs['imagick_webp'] || $codecs['gd_webp'] ) ) {
			$wq = max( 40, min( 98, (int) $cfg['webp_quality'] ) );
			if ( $is_graphic ) {
				$wq = max( $wq, 90 );
			}
			$targets['webp'] = array(
				'ext' => '.webp',
				'q'   => $wq,
			);
		}

		foreach ( $targets as $fmt => $meta ) {
			$dest = $target_base . $meta['ext'];
			if ( ! $force && file_exists( $dest ) ) {
				$formats[] = strtoupper( $fmt );
				continue;
			}

			$tmp = $dest . '.tmp';
			if ( file_exists( $tmp ) ) {
				wp_delete_file( $tmp );
			}

			$ok = false;

			if ( class_exists( 'Imagick' ) && ( ( 'avif' === $fmt && $codecs['imagick_avif'] ) || ( 'webp' === $fmt && $codecs['imagick_webp'] ) ) ) {
				try {
					$im = new \Imagick( $abs_path );
					if ( $im->getNumberImages() > 1 ) {
						$im->clear();
						$im->destroy();
						continue;
					}
					if ( method_exists( $im, 'autoOrient' ) ) {
						$im->autoOrient();
					}
					$icc_profile = '';
					if ( $keep_icc && method_exists( $im, 'getImageProfile' ) ) {
						try {
							$icc_profile = (string) $im->getImageProfile( 'icc' );
						} catch ( \Exception $icc_err ) {
							$icc_profile = '';
						}
					}
					$im->stripImage();
					if ( '' !== $icc_profile && method_exists( $im, 'profileImage' ) ) {
						try {
							$im->profileImage( 'icc', $icc_profile );
						} catch ( \Exception $restore_err ) {
							// Ignore unsupported ICC restoration on exotic profiles.
						}
					}
					if ( $max_w > 0 && $im->getImageWidth() > $max_w ) {
						$im->resizeImage( $max_w, 0, \Imagick::FILTER_LANCZOS, 1 );
					}
					$im->setImageFormat( strtoupper( $fmt ) );
					$im->setImageCompressionQuality( $meta['q'] );
					if ( 'avif' === $fmt && method_exists( $im, 'setOption' ) ) {
						$im->setOption( 'heic:speed', '6' );
					}
					if ( 'webp' === $fmt && $is_graphic && method_exists( $im, 'setOption' ) ) {
						$im->setOption( 'webp:near-lossless', '60' );
						$im->setOption( 'webp:alpha-quality', '100' );
						$im->setOption( 'webp:auto-filter', 'true' );
						$im->setOption( 'webp:method', '6' );
					}
					$ok = $im->writeImage( $tmp );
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
					if ( 'image/jpeg' === $mime ) {
						$img = self::gd_auto_orient_jpeg( $img, $abs_path );
					}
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
						$ok = imageavif( $img, $tmp, $meta['q'], 6 );
					} elseif ( 'webp' === $fmt && function_exists( 'imagewebp' ) ) {
						$ok = imagewebp( $img, $tmp, $meta['q'] );
					}
					imagedestroy( $img );
				}
			}

			if ( $ok && file_exists( $tmp ) ) {
				clearstatcache( true, $tmp );
				$new_sz = (int) filesize( $tmp );
				if ( $new_sz > 0 && $new_sz < $orig_sz ) {
					if ( self::move_temp_to_dest( $tmp, $dest ) ) {
						++$made;
						$saved    += ( $orig_sz - $new_sz );
						$formats[] = strtoupper( $fmt );
					} else {
						wp_delete_file( $tmp );
					}
				} else {
					wp_delete_file( $tmp );
					if ( $force && file_exists( $dest ) ) {
						wp_delete_file( $dest );
					}
				}
			} elseif ( file_exists( $tmp ) ) {
				wp_delete_file( $tmp );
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
	 * Recalculate exact disk-verified next-gen variant counts and net byte savings for an attachment.
	 *
	 * @param int $attachment_id Attachment post ID.
	 * @return array<string, mixed>
	 */
	public static function recompute_attachment_savings( $attachment_id ) {
		$paths       = self::get_attachment_paths( $attachment_id );
		$files_built = 0;
		$net_saved   = 0;
		$formats     = array();

		foreach ( $paths as $path ) {
			if ( ! file_exists( $path ) || ! is_readable( $path ) ) {
				continue;
			}
			$orig_sz = (int) filesize( $path );
			if ( $orig_sz <= 0 ) {
				continue;
			}
			$best_sz = $orig_sz;
			if ( file_exists( $path . '.avif' ) ) {
				++$files_built;
				$formats['AVIF'] = true;
				$avif_sz         = (int) filesize( $path . '.avif' );
				if ( $avif_sz > 0 && $avif_sz < $best_sz ) {
					$best_sz = $avif_sz;
				}
			}
			if ( file_exists( $path . '.webp' ) ) {
				++$files_built;
				$formats['WebP'] = true;
				$webp_sz         = (int) filesize( $path . '.webp' );
				if ( $webp_sz > 0 && $webp_sz < $best_sz ) {
					$best_sz = $webp_sz;
				}
			}
			if ( $best_sz < $orig_sz ) {
				$net_saved += ( $orig_sz - $best_sz );
			}
		}

		return array(
			'files_built' => $files_built,
			'saved_bytes' => $net_saved,
			'formats'     => array_keys( $formats ),
		);
	}

	/**
	 * WordPress filter callback for wp_generate_attachment_metadata (strictly 2 args).
	 *
	 * @param array<string, mixed> $metadata      Attachment metadata.
	 * @param int                  $attachment_id Attachment post ID.
	 * @return array<string, mixed>
	 */
	public static function on_generate_metadata( $metadata, $attachment_id ) {
		return self::optimize_attachment( (int) $attachment_id, is_array( $metadata ) ? $metadata : null, false );
	}

	/**
	 * WordPress filter callback for wp_update_attachment_metadata (e.g., Media Editor crop/rotate).
	 *
	 * @param array<string, mixed> $metadata      Updated attachment metadata.
	 * @param int                  $attachment_id Attachment post ID.
	 * @return array<string, mixed>
	 */
	public static function on_update_metadata( $metadata, $attachment_id ) {
		$att_id = (int) $attachment_id;
		if ( isset( self::$updating_ids[ $att_id ] ) || ! is_array( $metadata ) || empty( $metadata['file'] ) ) {
			return $metadata;
		}
		$file = get_attached_file( $att_id );
		if ( ! $file || ! file_exists( $file ) ) {
			return $metadata;
		}
		$cfg    = self::get_settings();
		$codecs = self::probe_codecs();
		$need   = ( ! empty( $cfg['auto_avif'] ) && ( $codecs['imagick_avif'] || $codecs['gd_avif'] ) && ! file_exists( $file . '.avif' ) )
			|| ( ! empty( $cfg['auto_webp'] ) && ( $codecs['imagick_webp'] || $codecs['gd_webp'] ) && ! file_exists( $file . '.webp' ) );

		if ( $need ) {
			self::$updating_ids[ $att_id ] = true;
			self::optimize_attachment( $att_id, $metadata, false );
			unset( self::$updating_ids[ $att_id ] );
		}
		return $metadata;
	}

	/**
	 * Convert full attachment image, thumbnails, and unscaled original cleanly and update disk-truth stats.
	 *
	 * @param int                       $attachment_id Attachment post ID.
	 * @param array<string, mixed>|null $metadata      Optional attachment metadata.
	 * @param bool                      $force         Re-encode existing siblings when true.
	 * @return array<string, mixed>
	 */
	public static function optimize_attachment( $attachment_id, $metadata = null, $force = false ) {
		$att_id = (int) $attachment_id;
		if ( null === $metadata ) {
			$loaded   = wp_get_attachment_metadata( $att_id );
			$metadata = is_array( $loaded ) ? $loaded : array();
		}

		$file = get_attached_file( $att_id );
		if ( ! $file || ! file_exists( $file ) ) {
			return is_array( $metadata ) ? $metadata : array();
		}

		$was_done   = (bool) get_post_meta( $att_id, '_eosite_lio_done', true );
		$prev_saved = $was_done ? (int) get_post_meta( $att_id, '_eosite_lio_saved_bytes', true ) : 0;
		$prev_files = $was_done ? (int) self::recompute_attachment_savings( $att_id )['files_built'] : 0;

		$dir = trailingslashit( dirname( $file ) );
		self::convert_file( $file, $force );

		if ( ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
			foreach ( $metadata['sizes'] as $size_meta ) {
				if ( ! empty( $size_meta['file'] ) ) {
					self::convert_file( $dir . basename( (string) $size_meta['file'] ), $force );
				}
			}
		}

		if ( function_exists( 'wp_get_original_image_path' ) ) {
			$orig_unscaled = wp_get_original_image_path( $att_id );
			if ( is_string( $orig_unscaled ) && '' !== $orig_unscaled && $orig_unscaled !== $file && file_exists( $orig_unscaled ) ) {
				self::convert_file( $orig_unscaled, $force );
			}
		}

		$next_state = self::recompute_attachment_savings( $att_id );
		$next_files = (int) $next_state['files_built'];
		$next_saved = (int) $next_state['saved_bytes'];

		update_post_meta( $att_id, '_eosite_lio_done', 1 );
		update_post_meta( $att_id, '_eosite_lio_saved_bytes', $next_saved );
		if ( ! empty( $next_state['formats'] ) ) {
			update_post_meta( $att_id, '_eosite_lio_formats', implode( ',', $next_state['formats'] ) );
		} else {
			delete_post_meta( $att_id, '_eosite_lio_formats' );
		}

		$stats                = get_option( EOSITE_LIO_OPT_STATS, array( 'files' => 0, 'saved_bytes' => 0 ) );
		$stats                = is_array( $stats ) ? $stats : array( 'files' => 0, 'saved_bytes' => 0 );
		$stats['files']       = max( 0, (int) ( $stats['files'] ?? 0 ) + ( $next_files - $prev_files ) );
		$stats['saved_bytes'] = max( 0, (int) ( $stats['saved_bytes'] ?? 0 ) + ( $next_saved - $prev_saved ) );
		update_option( EOSITE_LIO_OPT_STATS, $stats, false );

		return is_array( $metadata ) ? $metadata : array();
	}

	/**
	 * Rebuild global statistics strictly from verified files on disk across all Media Library attachments.
	 *
	 * @return array<string, int>
	 */
	public static function recalculate_all_stats() {
		$total_files = 0;
		$total_saved = 0;
		$scanned     = 0;
		$optimized   = 0;
		$last_id     = 0;
		$batch_size  = 100;

		do {
			$where_filter = static function ( $where ) use ( $last_id ) {
				global $wpdb;
				if ( $last_id > 0 && isset( $wpdb->posts ) ) {
					$where .= $wpdb->prepare( ' AND %i.ID > %d', $wpdb->posts, $last_id );
				}
				return $where;
			};
			add_filter( 'posts_where', $where_filter );
			$query = new WP_Query(
				array(
					'post_type'      => 'attachment',
					'post_mime_type' => array( 'image/jpeg', 'image/png' ),
					'post_status'    => 'inherit',
					'posts_per_page' => $batch_size,
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'fields'         => 'ids',
				)
			);
			remove_filter( 'posts_where', $where_filter );

			if ( empty( $query->posts ) ) {
				break;
			}

			foreach ( $query->posts as $att_id ) {
				$att_id  = (int) $att_id;
				$last_id = max( $last_id, $att_id );
				++$scanned;

				$state        = self::recompute_attachment_savings( $att_id );
				$total_files += (int) $state['files_built'];
				$total_saved += (int) $state['saved_bytes'];

				if ( (int) $state['files_built'] > 0 ) {
					++$optimized;
					update_post_meta( $att_id, '_eosite_lio_done', 1 );
					update_post_meta( $att_id, '_eosite_lio_saved_bytes', (int) $state['saved_bytes'] );
					update_post_meta( $att_id, '_eosite_lio_formats', implode( ',', $state['formats'] ) );
				} else {
					delete_post_meta( $att_id, '_eosite_lio_saved_bytes' );
					delete_post_meta( $att_id, '_eosite_lio_formats' );
					if ( get_post_meta( $att_id, '_eosite_lio_done', true ) ) {
						++$optimized;
					}
				}
			}
		} while ( count( $query->posts ) >= $batch_size );

		update_option(
			EOSITE_LIO_OPT_STATS,
			array(
				'files'       => $total_files,
				'saved_bytes' => $total_saved,
			),
			false
		);

		return array(
			'files'       => $total_files,
			'saved_bytes' => $total_saved,
			'attachments' => $scanned,
			'optimized'   => $optimized,
		);
	}

	/**
	 * Collect all local file paths (full + thumbnails + unscaled original) belonging to an attachment.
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
		if ( function_exists( 'wp_get_original_image_path' ) ) {
			$orig_unscaled = wp_get_original_image_path( $attachment_id );
			if ( is_string( $orig_unscaled ) && '' !== $orig_unscaled && $orig_unscaled !== $file ) {
				$paths[] = $orig_unscaled;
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
		$prev_state = self::recompute_attachment_savings( $attachment_id );
		$prev_saved = (int) get_post_meta( $attachment_id, '_eosite_lio_saved_bytes', true );
		$removed    = 0;

		foreach ( self::get_attachment_paths( $attachment_id ) as $path ) {
			foreach ( array( '.avif', '.webp' ) as $ext ) {
				if ( file_exists( $path . $ext ) ) {
					wp_delete_file( $path . $ext );
					++$removed;
				}
			}
		}

		$files_delta = max( $removed, (int) $prev_state['files_built'] );
		if ( $files_delta > 0 || $prev_saved > 0 ) {
			$stats                = get_option( EOSITE_LIO_OPT_STATS, array( 'files' => 0, 'saved_bytes' => 0 ) );
			$stats                = is_array( $stats ) ? $stats : array( 'files' => 0, 'saved_bytes' => 0 );
			$stats['files']       = max( 0, (int) ( $stats['files'] ?? 0 ) - $files_delta );
			$stats['saved_bytes'] = max( 0, (int) ( $stats['saved_bytes'] ?? 0 ) - $prev_saved );
			update_option( EOSITE_LIO_OPT_STATS, $stats, false );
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
		delete_post_meta( $attachment_id, '_eosite_lio_formats' );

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
		unset( $paged );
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
			$reverted_files += self::clear_folder_cache();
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
	 * Remove all theme and custom-folder variants stored in uploads/eosite-lio-cache/ and reset folder stats.
	 *
	 * @return int Number of cached variant files removed.
	 */
	public static function clear_folder_cache() {
		$cache     = self::get_cache_dir_info();
		$cache_dir = (string) ( $cache['basedir'] ?? '' );
		$removed   = 0;

		if ( '' !== $cache_dir && is_dir( $cache_dir ) && self::is_path_inside_uploads( $cache_dir . '/probe' ) ) {
			try {
				$it = new \RecursiveIteratorIterator(
					new \RecursiveDirectoryIterator( $cache_dir, \FilesystemIterator::SKIP_DOTS ),
					\RecursiveIteratorIterator::CHILD_FIRST
				);
				foreach ( $it as $item ) {
					$path = $item->getPathname();
					if ( $item->isFile() && preg_match( '/\.(?:avif|webp|tmp)$/i', $path ) ) {
						wp_delete_file( $path );
						if ( ! file_exists( $path ) ) {
							++$removed;
						}
					}
				}
			} catch ( \Exception $e ) {
				// Ignore partial cleanup errors gracefully.
			}
			$fs = self::get_filesystem( dirname( $cache_dir ) );
			if ( $fs && method_exists( $fs, 'rmdir' ) ) {
				$fs->rmdir( $cache_dir, true );
			}
		}

		update_option(
			EOSITE_LIO_OPT_FOLDERS,
			array(
				'files'       => 0,
				'saved_bytes' => 0,
				'scanned'     => 0,
				'last_run'    => '',
			),
			false
		);

		return $removed;
	}

	/**
	 * Return Media Library total, optimized count, and coverage percentage.
	 *
	 * @return array<string, int>
	 */
	public static function get_library_counts() {
		$total_imgs = new WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => array( 'image/jpeg', 'image/png' ),
				'post_status'    => 'inherit',
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		$opt_imgs   = new WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => array( 'image/jpeg', 'image/png' ),
				'post_status'    => 'inherit',
				'posts_per_page' => 1,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Studio coverage counter (LIMIT 1).
				'meta_key'       => '_eosite_lio_done',
				'fields'         => 'ids',
			)
		);
		$total     = (int) $total_imgs->found_posts;
		$optimized = (int) $opt_imgs->found_posts;
		$cov_pct   = $total > 0 ? min( 100, (int) round( ( $optimized / $total ) * 100 ) ) : 100;

		return array(
			'total'     => $total,
			'optimized' => $optimized,
			'remaining' => max( 0, $total - $optimized ),
			'cov_pct'   => $cov_pct,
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
			self::optimize_attachment( (int) $att_id, null, false );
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
	 * Resolve safe source directories (active themes or approved uploads subfolders) for non-library scanning.
	 * Theme variants are always written inside wp_upload_dir()['basedir']/eosite-lio-cache/ instead of theme folders.
	 *
	 * @return array<int, string>
	 */
	public static function resolve_custom_folder_paths() {
		$cfg            = self::get_settings();
		$uploads        = wp_upload_dir();
		$uploads_real   = ! empty( $uploads['basedir'] ) ? realpath( (string) $uploads['basedir'] ) : false;
		$uploads_prefix = false !== $uploads_real ? trailingslashit( str_replace( '\\', '/', $uploads_real ) ) : '';
		$cache_prefix   = '' !== $uploads_prefix ? $uploads_prefix . 'eosite-lio-cache/' : '';
		$theme_root     = function_exists( 'get_theme_root' ) ? realpath( (string) get_theme_root() ) : false;
		$theme_prefix   = false !== $theme_root ? trailingslashit( str_replace( '\\', '/', $theme_root ) ) : '';

		$tokens = preg_split( '/[\r\n,]+/', (string) ( $cfg['custom_folders'] ?? 'themes' ) );
		$dirs   = array();

		if ( is_array( $tokens ) ) {
			foreach ( $tokens as $tok ) {
				$tok = trim( str_replace( '\\', '/', $tok ) );
				if ( '' === $tok || false !== strpos( $tok, '..' ) ) {
					continue;
				}
				$lower = strtolower( trim( $tok, '/' ) );
				if (
					'' === $lower
					|| 'uploads' === $lower
					|| 'plugins' === $lower
					|| 0 === strpos( $lower, 'plugins/' )
					|| 'mu-plugins' === $lower
					|| 0 === strpos( $lower, 'mu-plugins/' )
					|| 'eosite-lio-cache' === $lower
					|| 0 === strpos( $lower, 'eosite-lio-cache/' )
					|| 0 === strpos( $lower, 'uploads/eosite-lio-cache' )
				) {
					continue;
				}

				if ( 'themes' === $lower ) {
					$candidates = array();
					if ( function_exists( 'get_stylesheet_directory' ) ) {
						$candidates[] = get_stylesheet_directory();
					}
					if ( function_exists( 'get_template_directory' ) ) {
						$candidates[] = get_template_directory();
					}
					foreach ( $candidates as $cand ) {
						$real = realpath( (string) $cand );
						if ( false !== $real && is_dir( $real ) ) {
							$dirs[] = str_replace( '\\', '/', $real );
						}
					}
					continue;
				}

				if ( 0 === strpos( $lower, 'themes/' ) ) {
					if ( '' === $theme_prefix ) {
						continue;
					}
					$sub  = ltrim( substr( ltrim( $tok, '/' ), strlen( 'themes/' ) ), '/' );
					$real = '' !== $sub ? realpath( $theme_prefix . $sub ) : false;
					if ( false !== $real && is_dir( $real ) ) {
						$real_norm = str_replace( '\\', '/', $real );
						if ( 0 === strpos( trailingslashit( $real_norm ), $theme_prefix ) ) {
							$dirs[] = $real_norm;
						}
					}
					continue;
				}

				if ( '' === $uploads_prefix ) {
					continue;
				}
				$sub = ltrim( $tok, '/' );
				if ( 0 === strpos( $lower, 'uploads/' ) ) {
					$sub = ltrim( substr( $sub, strlen( 'uploads/' ) ), '/' );
				}
				$real = '' !== $sub ? realpath( $uploads_prefix . $sub ) : false;
				if ( false === $real || ! is_dir( $real ) ) {
					continue;
				}
				$real_norm   = str_replace( '\\', '/', $real );
				$real_prefix = trailingslashit( $real_norm );
				if ( 0 !== strpos( $real_prefix, $uploads_prefix ) || $real_norm === rtrim( $uploads_prefix, '/' ) ) {
					continue;
				}
				if ( '' !== $cache_prefix && ( 0 === strpos( $real_prefix, $cache_prefix ) || $real_norm === rtrim( $cache_prefix, '/' ) ) ) {
					continue;
				}
				$dirs[] = $real_norm;
			}
		}

		return array_values( array_unique( $dirs ) );
	}

	/**
	 * Optimize static JPEG/PNG assets inside active themes and approved upload subfolders,
	 * storing all theme variants inside wp_upload_dir()['basedir']/eosite-lio-cache/.
	 *
	 * @param bool $force Re-encode existing variants when true.
	 * @param int  $limit Max source images processed per run.
	 * @return array<string, mixed>
	 */
	public static function optimize_custom_folders( $force = false, $limit = 150 ) {
		$dirs        = self::resolve_custom_folder_paths();
		$scanned     = 0;
		$converted   = 0;
		$added_files = 0;
		$saved_bytes = 0;

		foreach ( $dirs as $dir ) {
			if ( ! is_dir( $dir ) ) {
				continue;
			}
			try {
				$it = new \RecursiveIteratorIterator(
					new \RecursiveCallbackFilterIterator(
						new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ),
						static function ( $current ) {
							if ( $current->isDir() ) {
								$name = $current->getFilename();
								return ! in_array( $name, array( '.git', 'node_modules', 'vendor', 'eosite-lio-cache' ), true );
							}
							return true;
						}
					)
				);
				foreach ( $it as $file ) {
					if ( $scanned >= $limit ) {
						break 2;
					}
					if ( ! $file->isFile() ) {
						continue;
					}
					$path = $file->getPathname();
					if ( ! preg_match( '/\.(?:jpe?g|png)$/i', $path ) ) {
						continue;
					}
					$dest_base = self::get_variant_base_path_for_source( $path );
					if ( '' === $dest_base ) {
						continue;
					}
					++$scanned;
					$before = ( file_exists( $dest_base . '.avif' ) ? 1 : 0 ) + ( file_exists( $dest_base . '.webp' ) ? 1 : 0 );
					$res    = self::convert_file( $path, $force, $dest_base );
					$after  = ( file_exists( $dest_base . '.avif' ) ? 1 : 0 ) + ( file_exists( $dest_base . '.webp' ) ? 1 : 0 );
					if ( ! empty( $res['converted'] ) ) {
						$converted   += (int) $res['converted'];
						$saved_bytes += (int) $res['saved_bytes'];
						$added_files += max( 0, $after - $before );
					}
				}
			} catch ( \Exception $e ) {
				// Skip unreadable folders gracefully.
			}
		}

		$prev = get_option( EOSITE_LIO_OPT_FOLDERS, array( 'files' => 0, 'saved_bytes' => 0, 'scanned' => 0, 'last_run' => '' ) );
		$prev = is_array( $prev ) ? $prev : array( 'files' => 0, 'saved_bytes' => 0, 'scanned' => 0, 'last_run' => '' );

		$updated = array(
			'files'       => (int) ( $prev['files'] ?? 0 ) + $added_files,
			'saved_bytes' => (int) ( $prev['saved_bytes'] ?? 0 ) + $saved_bytes,
			'scanned'     => $scanned,
			'last_run'    => gmdate( 'Y-m-d H:i:s' ),
		);
		update_option( EOSITE_LIO_OPT_FOLDERS, $updated, false );

		return array(
			'dirs'         => count( $dirs ),
			'scanned'      => $scanned,
			'converted'    => $converted,
			'saved_bytes'  => $saved_bytes,
			'reclaimed_kb' => round( $saved_bytes / 1024, 1 ),
			'total_files'  => $updated['files'],
		);
	}

	/**
	 * Map a cached theme variant path inside uploads/eosite-lio-cache/ back to its original source file.
	 *
	 * @param string $variant_path Variant .avif or .webp path inside eosite-lio-cache.
	 * @return string Expected original source path, or empty string if unmapped.
	 */
	private static function resolve_cache_variant_source_path( $variant_path ) {
		$cache      = self::get_cache_dir_info();
		$cache_real = '' !== $cache['basedir'] ? realpath( $cache['basedir'] ) : false;
		if ( false === $cache_real ) {
			return '';
		}
		$cache_prefix = trailingslashit( str_replace( '\\', '/', $cache_real ) );
		$norm_path    = str_replace( '\\', '/', (string) $variant_path );
		if ( 0 !== strpos( $norm_path, $cache_prefix ) ) {
			return '';
		}
		$rel_variant = substr( $norm_path, strlen( $cache_prefix ) );
		$rel_source  = substr( $rel_variant, 0, -5 );
		if ( ! preg_match( '/\.(?:jpe?g|png)$/i', $rel_source ) ) {
			return '';
		}
		foreach ( self::get_theme_source_roots() as $entry ) {
			$bucket_prefix = $entry['bucket'] . '/';
			if ( 0 === strpos( $rel_source, $bucket_prefix ) ) {
				$inner_rel = substr( $rel_source, strlen( $bucket_prefix ) );
				if ( '' !== $inner_rel && ! preg_match( '#(^|/)\.\.(?:/|$)#', $inner_rel ) ) {
					return trailingslashit( $entry['dir'] ) . $inner_rel;
				}
			}
		}
		return '';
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

		$cache        = self::get_cache_dir_info();
		$cache_real   = '' !== $cache['basedir'] ? realpath( $cache['basedir'] ) : false;
		$cache_prefix = false !== $cache_real ? trailingslashit( str_replace( '\\', '/', $cache_real ) ) : '';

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
				$real_path        = realpath( $path );
				$norm_real        = false !== $real_path ? str_replace( '\\', '/', $real_path ) : '';
				$in_cache         = '' !== $cache_prefix && '' !== $norm_real && 0 === strpos( $norm_real, $cache_prefix );
				$source_candidate = $in_cache
					? self::resolve_cache_variant_source_path( $norm_real )
					: substr( $path, 0, -5 );

				if ( ! $in_cache && ! preg_match( '/\.(?:jpe?g|png)$/i', $source_candidate ) ) {
					continue;
				}
				if ( '' === $source_candidate || ! file_exists( $source_candidate ) ) {
					$sz = is_readable( $path ) ? (int) filesize( $path ) : 0;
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
	 * Resolve a local upload or active-theme image URL (including http/https mismatch, root-relative,
	 * and percent-encoded filenames) to its verified source path plus uploads-safe variant base path/URL.
	 *
	 * @param string $url Source image URL.
	 * @return array<string, string>
	 */
	public static function resolve_local_url_info( $url ) {
		$empty = array(
			'source_path'       => '',
			'variant_base_path' => '',
			'variant_base_url'  => '',
			'scope'             => '',
		);
		$clean = (string) preg_replace( '/[?#].*$/', '', trim( (string) $url ) );
		if ( '' === $clean || 0 === strpos( $clean, 'data:' ) ) {
			return $empty;
		}

		$roots   = array();
		$uploads = wp_upload_dir();
		if ( ! empty( $uploads['baseurl'] ) && ! empty( $uploads['basedir'] ) ) {
			$roots[] = array(
				'url'    => trailingslashit( (string) $uploads['baseurl'] ),
				'dir'    => trailingslashit( (string) $uploads['basedir'] ),
				'scope'  => 'uploads',
				'bucket' => '',
			);
		}
		foreach ( self::get_theme_source_roots() as $theme_root ) {
			$roots[] = array(
				'url'    => $theme_root['url'],
				'dir'    => trailingslashit( $theme_root['dir'] ),
				'scope'  => 'theme',
				'bucket' => $theme_root['bucket'],
			);
		}

		$norm_clean = (string) preg_replace( '#^https?://#i', '//', $clean );
		$cache      = self::get_cache_dir_info();

		foreach ( $roots as $root ) {
			$norm_base = (string) preg_replace( '#^https?://#i', '//', $root['url'] );
			$url_path  = (string) wp_parse_url( $root['url'], PHP_URL_PATH );
			$rel       = '';

			if ( 0 === strpos( $norm_clean, $norm_base ) ) {
				$rel = substr( $norm_clean, strlen( $norm_base ) );
			} elseif ( '' !== $url_path && 0 === strpos( $clean, $url_path ) ) {
				$rel = substr( $clean, strlen( $url_path ) );
			} else {
				continue;
			}

			$rel = rawurldecode( ltrim( str_replace( '\\', '/', $rel ), '/' ) );
			if ( '' === $rel || preg_match( '#(^|/)\.\.(?:/|$)#', $rel ) ) {
				continue;
			}

			$base_real = realpath( rtrim( $root['dir'], '/\\' ) );
			$file_real = realpath( $root['dir'] . $rel );
			if ( false === $base_real || false === $file_real || ! is_file( $file_real ) ) {
				continue;
			}
			$base_norm = trailingslashit( str_replace( '\\', '/', $base_real ) );
			$file_norm = str_replace( '\\', '/', $file_real );
			if ( 0 !== strpos( $file_norm, $base_norm ) ) {
				continue;
			}

			if ( 'uploads' === $root['scope'] ) {
				return array(
					'source_path'       => $file_norm,
					'variant_base_path' => $file_norm,
					'variant_base_url'  => $clean,
					'scope'             => 'uploads',
				);
			}

			$encoded_rel = implode( '/', array_map( 'rawurlencode', explode( '/', $rel ) ) );
			return array(
				'source_path'       => $file_norm,
				'variant_base_path' => '' !== $cache['basedir'] ? ( trailingslashit( $cache['basedir'] ) . $root['bucket'] . '/' . $rel ) : '',
				'variant_base_url'  => '' !== $cache['baseurl'] ? ( trailingslashit( $cache['baseurl'] ) . $root['bucket'] . '/' . $encoded_rel ) : '',
				'scope'             => 'theme',
			);
		}

		return $empty;
	}

	/**
	 * Resolve a local upload or active-theme URL to a verified disk path.
	 *
	 * @param string $url Source image URL.
	 * @return string Verified absolute file path, or empty string if external/unsafe.
	 */
	public static function resolve_local_url_to_path( $url ) {
		$info = self::resolve_local_url_info( $url );
		return isset( $info['source_path'] ) ? (string) $info['source_path'] : '';
	}

	/**
	 * Determine whether an <img> tag represents a small logo, icon, or avatar that must not receive LCP priority.
	 *
	 * @param string $img_tag HTML <img> tag.
	 * @return bool
	 */
	private static function is_non_hero_image( $img_tag ) {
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
		if ( ( $w > 0 && $w < 300 ) || ( $h > 0 && $h < 180 ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Filter FSE render_block output for image-bearing core blocks safely.
	 * Preserves WordPress Core Interactivity API Lightbox containers and avoids promoting site logos as LCP hero.
	 *
	 * @param string               $block_content Rendered block HTML.
	 * @param array<string, mixed> $block         Parsed block array.
	 * @return string
	 */
	public static function rewrite_block_pictures( $block_content, $block ) {
		if ( is_admin() || empty( $block_content ) ) {
			return $block_content;
		}
		$name    = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
		$allowed = array( 'core/image', 'core/cover', 'core/media-text', 'core/gallery', 'core/site-logo', 'core/post-featured-image' );
		if ( '' !== $name && ! in_array( $name, $allowed, true ) ) {
			return $block_content;
		}
		$is_lightbox = ( false !== strpos( $block_content, 'data-wp-interactive="core/image"' ) )
			|| ( false !== strpos( $block_content, 'wp-lightbox-container' ) );

		return self::rewrite_markup_images(
			$block_content,
			array(
				'wrap_picture' => ! $is_lightbox,
				'allow_lcp'    => ( 'core/site-logo' !== $name ),
			)
		);
	}

	/**
	 * Filter HTML fragments (featured images, WooCommerce thumbnails, Elementor widgets).
	 *
	 * @param string $html Fragment HTML.
	 * @return string
	 */
	public static function rewrite_fragment_pictures( $html ) {
		return self::rewrite_markup_images( $html, array( 'wrap_picture' => true ) );
	}

	/**
	 * Wrap local content <img> tags in native <picture> elements, inject CLS dimensions,
	 * apply LCP fetchpriority, and upgrade inline CSS backgrounds with image-set().
	 *
	 * @param string $content Post HTML content.
	 * @return string
	 */
	public static function rewrite_content_pictures( $content ) {
		return self::rewrite_markup_images( $content, array( 'wrap_picture' => true ) );
	}

	/**
	 * Core HTML rewriter shared by content, fragment, and block filters.
	 *
	 * @param string               $content HTML markup.
	 * @param array<string, mixed> $opts    Delivery options (wrap_picture, allow_lcp).
	 * @return string
	 */
	public static function rewrite_markup_images( $content, $opts = array() ) {
		if ( is_admin() || empty( $content ) ) {
			return $content;
		}
		$has_img = false !== stripos( $content, '<img' );
		$has_bg  = false !== stripos( $content, 'background-image' ) && false !== stripos( $content, 'url(' );
		if ( ! $has_img && ! $has_bg ) {
			return $content;
		}
		$cfg = self::get_settings();
		if ( empty( $cfg['picture_rewrite'] ) && empty( $cfg['rewrite_css_bg'] ) && empty( $cfg['cls_dimensions'] ) && empty( $cfg['lcp_priority'] ) ) {
			return $content;
		}

		$masked    = array();
		$rewritten = (string) preg_replace_callback(
			'/<(script|style|code|pre|textarea)\b[^>]*>.*?<\/\1>/is',
			static function ( $m ) use ( &$masked ) {
				$key            = '<!--EOSITE_LIO_MASK_' . count( $masked ) . '-->';
				$masked[ $key ] = $m[0];
				return $key;
			},
			(string) $content
		);

		$skip_tokens  = array_filter( array_map( 'trim', explode( ',', (string) ( $cfg['skip_classes'] ?? 'no-local-opt' ) ) ) );
		$wrap_picture = ! empty( $cfg['picture_rewrite'] ) && ( ! isset( $opts['wrap_picture'] ) || ! empty( $opts['wrap_picture'] ) );
		$allow_lcp    = ! isset( $opts['allow_lcp'] ) || ! empty( $opts['allow_lcp'] );
		$add_cls      = ! empty( $cfg['cls_dimensions'] );
		$want_lcp     = $allow_lcp && ! empty( $cfg['lcp_priority'] ) && ! self::$lcp_applied && ( false === stripos( $rewritten, 'fetchpriority=' ) );

		if ( false !== stripos( $rewritten, '<img' ) ) {
			$rewritten = (string) preg_replace_callback(
				'/(<picture\b[^>]*>.*?<\/picture>)|(<img\b(?:[^>"\']+|"[^"]*"|\'[^\']*\')*>)/is',
				static function ( $m ) use ( $skip_tokens, $wrap_picture, $add_cls, &$want_lcp ) {
					if ( ! empty( $m[1] ) ) {
						return $m[1];
					}
					$img_tag = $m[2];
					if ( ! preg_match( '/\bsrc=["\']([^"\']+\.(?:jpe?g|png)(?:\?[^"\']*)?)["\']/i', $img_tag, $src_m ) ) {
						return $img_tag;
					}
					$skip_avif = false !== strpos( $img_tag, 'skip-avif' );
					$skip_webp = false !== strpos( $img_tag, 'skip-webp' );

					foreach ( $skip_tokens as $tok ) {
						if ( '' === $tok || 'skip-avif' === $tok || 'skip-webp' === $tok ) {
							continue;
						}
						if ( false !== strpos( $img_tag, $tok ) ) {
							return $img_tag;
						}
					}

					$is_lightbox_img = ( false !== strpos( $img_tag, 'data-wp-init' ) ) || ( false !== strpos( $img_tag, 'data-wp-on--click' ) );

					$src_raw  = (string) ( $src_m[1] ?? '' );
					$src      = (string) preg_replace( '/\?.*$/', '', $src_raw );
					$src_info = self::resolve_local_url_info( $src );
					$src_path = isset( $src_info['source_path'] ) ? (string) $src_info['source_path'] : '';

					if ( $add_cls && '' !== $src_path ) {
						$has_w = false !== stripos( $img_tag, ' width=' );
						$has_h = false !== stripos( $img_tag, ' height=' );
						if ( ! $has_w || ! $has_h ) {
							$dims = function_exists( 'wp_getimagesize' ) ? wp_getimagesize( $src_path ) : getimagesize( $src_path );
							if ( is_array( $dims ) && ! empty( $dims[0] ) && ! empty( $dims[1] ) ) {
								$inject = '';
								if ( ! $has_w ) {
									$inject .= ' width="' . (int) $dims[0] . '"';
								}
								if ( ! $has_h ) {
									$inject .= ' height="' . (int) $dims[1] . '"';
								}
								if ( '' !== $inject ) {
									$img_tag = (string) preg_replace( '/^<img\b/i', '<img' . $inject, $img_tag, 1 );
								}
							}
						}
						if ( false === stripos( $img_tag, 'decoding=' ) ) {
							$img_tag = (string) preg_replace( '/^<img\b/i', '<img decoding="async"', $img_tag, 1 );
						}
					}

					if ( $want_lcp && ! self::is_non_hero_image( $img_tag ) ) {
						$want_lcp          = false;
						self::$lcp_applied = true;
						if ( false === stripos( $img_tag, 'fetchpriority' ) ) {
							$img_tag = (string) preg_replace( '/^<img\b/i', '<img fetchpriority="high"', $img_tag, 1 );
						}
						$img_tag = (string) preg_replace( '/\s*loading=["\']lazy["\']/i', '', $img_tag );
					}

					if ( ! $wrap_picture || $is_lightbox_img ) {
						return $img_tag;
					}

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
							if ( ! preg_match( '/\.(?:jpe?g|png)$/i', $cand_url ) ) {
								continue;
							}
							$c_info = self::resolve_local_url_info( $cand_url );
							$v_path = (string) ( $c_info['variant_base_path'] ?? '' );
							$v_url  = (string) ( $c_info['variant_base_url'] ?? '' );
							if ( '' === $v_path || '' === $v_url ) {
								continue;
							}
							$sfx = '' !== $desc ? ( ' ' . esc_attr( $desc ) ) : '';
							if ( ! $skip_avif && file_exists( $v_path . '.avif' ) ) {
								$avif_entries[] = esc_url( $v_url . '.avif' ) . $sfx;
							}
							if ( ! $skip_webp && file_exists( $v_path . '.webp' ) ) {
								$webp_entries[] = esc_url( $v_url . '.webp' ) . $sfx;
							}
						}
					}

					if ( empty( $avif_entries ) && empty( $webp_entries ) && '' !== $src_path ) {
						$v_path = (string) ( $src_info['variant_base_path'] ?? '' );
						$v_url  = (string) ( $src_info['variant_base_url'] ?? '' );
						if ( '' !== $v_path && '' !== $v_url ) {
							if ( ! $skip_avif && file_exists( $v_path . '.avif' ) ) {
								$avif_entries[] = esc_url( $v_url . '.avif' );
							}
							if ( ! $skip_webp && file_exists( $v_path . '.webp' ) ) {
								$webp_entries[] = esc_url( $v_url . '.webp' );
							}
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
			$rewritten = self::rewrite_inline_css_backgrounds( $rewritten, '', '' );
		}

		if ( ! empty( $masked ) ) {
			$rewritten = strtr( $rewritten, $masked );
		}
		return $rewritten;
	}

	/**
	 * Upgrade inline style="...background-image: url(...)..." attributes using progressive CSS image-set()
	 * while protecting <script>, <style>, <code>, <pre>, <textarea> blocks and respecting outer attribute quotes.
	 *
	 * @param string $html    Rendered HTML content.
	 * @param string $baseurl Optional legacy arg (unused; resolved dynamically via resolve_local_url_to_path).
	 * @param string $basedir Optional legacy arg (unused; resolved dynamically via resolve_local_url_to_path).
	 * @return string
	 */
	public static function rewrite_inline_css_backgrounds( $html, $baseurl = '', $basedir = '' ) {
		unset( $baseurl, $basedir );
		if ( false === stripos( $html, 'background-image' ) || false === stripos( $html, 'url(' ) ) {
			return $html;
		}

		$masked = array();
		$safe   = (string) preg_replace_callback(
			'/<(script|style|code|pre|textarea)\b[^>]*>.*?<\/\1>/is',
			static function ( $m ) use ( &$masked ) {
				$key            = '<!--EOSITE_LIO_CSS_MASK_' . count( $masked ) . '-->';
				$masked[ $key ] = $m[0];
				return $key;
			},
			$html
		);

		$safe = (string) preg_replace_callback(
			'/\bstyle=(["\'])(.*?)\1/is',
			static function ( $attr_m ) {
				$outer_q = $attr_m[1];
				$style   = $attr_m[2];
				if ( false === stripos( $style, 'background-image' ) || false === stripos( $style, 'url(' ) || false !== stripos( $style, 'image-set(' ) ) {
					return $attr_m[0];
				}
				$inner_q = ( '"' === $outer_q ) ? "'" : '"';

				$updated = (string) preg_replace_callback(
					'/\b(background-image\s*:\s*)url\(\s*(["\']?)([^"\')\s]+\.(?:jpe?g|png))(?:\?[^"\')\s]*)?\2\s*\)/i',
					static function ( $m ) use ( $inner_q ) {
						$prop   = $m[1];
						$url    = $m[3];
						$info   = self::resolve_local_url_info( $url );
						$v_path = (string) ( $info['variant_base_path'] ?? '' );
						$v_url  = (string) ( $info['variant_base_url'] ?? '' );
						if ( '' === $v_path || '' === $v_url ) {
							return $m[0];
						}
						$has_avif = file_exists( $v_path . '.avif' );
						$has_webp = file_exists( $v_path . '.webp' );
						if ( ! $has_avif && ! $has_webp ) {
							return $m[0];
						}
						$candidates = array();
						if ( $has_avif ) {
							$candidates[] = 'url(' . $inner_q . esc_url( $v_url . '.avif' ) . $inner_q . ') type(' . $inner_q . 'image/avif' . $inner_q . ')';
						}
						if ( $has_webp ) {
							$candidates[] = 'url(' . $inner_q . esc_url( $v_url . '.webp' ) . $inner_q . ') type(' . $inner_q . 'image/webp' . $inner_q . ')';
						}
						$candidates[] = 'url(' . $inner_q . esc_url( $url ) . $inner_q . ') 1x';

						return $prop . 'url(' . $inner_q . esc_url( $url ) . $inner_q . '); ' . $prop . 'image-set(' . implode( ', ', $candidates ) . ')';
					},
					$style
				);

				return 'style=' . $outer_q . $updated . $outer_q;
			},
			$safe
		);

		if ( ! empty( $masked ) ) {
			$safe = strtr( $safe, $masked );
		}
		return $safe;
	}

	/**
	 * Check whether the uploads/.htaccess marker block is currently active.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_uploads_htaccess_status() {
		$uploads = wp_upload_dir();
		$basedir = isset( $uploads['basedir'] ) ? (string) $uploads['basedir'] : '';
		if ( '' === $basedir || ! is_dir( $basedir ) ) {
			return array( 'enabled' => false, 'writable' => false, 'path' => '' );
		}
		$file     = trailingslashit( $basedir ) . '.htaccess';
		$writable = file_exists( $file ) ? wp_is_writable( $file ) : wp_is_writable( $basedir );
		$enabled  = false;
		if ( file_exists( $file ) && is_readable( $file ) ) {
			$fs  = self::get_filesystem();
			$raw = ( $fs && method_exists( $fs, 'get_contents' ) ) ? (string) $fs->get_contents( $file ) : '';
			if ( '' === $raw ) {
				$sz  = (int) filesize( $file );
				$raw = $sz > 0 ? self::read_file_head( $file, $sz ) : '';
			}
			$enabled = false !== strpos( $raw, '# BEGIN EOSITE Local Image Optimizer' )
				&& false !== strpos( $raw, 'RewriteRule ^(.+)\.(jpe?g|png)$' );
		}
		return array(
			'enabled'  => $enabled,
			'writable' => $writable,
			'path'     => $file,
		);
	}

	/**
	 * Safely install or remove Apache/LiteSpeed rewrite markers inside wp-content/uploads/.htaccess.
	 *
	 * @param bool $enable True to insert markers, false to clear.
	 * @return array<string, mixed>
	 */
	public static function toggle_uploads_htaccess( $enable ) {
		$status = self::get_uploads_htaccess_status();
		$file   = (string) $status['path'];
		if ( '' === $file || ! $status['writable'] ) {
			return array(
				'ok'      => false,
				'enabled' => (bool) $status['enabled'],
				'message' => __( 'Uploads directory or .htaccess is not writable on this server.', 'eosite-local-image-optimizer' ),
			);
		}
		if ( ! function_exists( 'insert_with_markers' ) && defined( 'ABSPATH' ) ) {
			$misc_file = ABSPATH . 'wp-admin/includes/misc.php';
			if ( file_exists( $misc_file ) ) {
				require_once $misc_file;
			}
		}
		if ( ! function_exists( 'insert_with_markers' ) ) {
			return array(
				'ok'      => false,
				'enabled' => (bool) $status['enabled'],
				'message' => __( 'WordPress insert_with_markers helper is unavailable.', 'eosite-local-image-optimizer' ),
			);
		}

		$lines = $enable ? self::get_apache_marker_lines() : array();
		$ok    = insert_with_markers( $file, 'EOSITE Local Image Optimizer', $lines );

		return array(
			'ok'      => (bool) $ok,
			'enabled' => $ok ? (bool) $enable : (bool) $status['enabled'],
			'message' => $ok
				? ( $enable
					? __( 'Zero-PHP Apache/LiteSpeed rewrite rules enabled in uploads/.htaccess.', 'eosite-local-image-optimizer' )
					: __( 'Zero-PHP Apache/LiteSpeed rewrite rules removed from uploads/.htaccess.', 'eosite-local-image-optimizer' ) )
				: __( 'Could not update uploads/.htaccess.', 'eosite-local-image-optimizer' ),
		);
	}

	/**
	 * Determine the public URL path prefix for wp_upload_dir() cleanly using wp_parse_url().
	 *
	 * @return string
	 */
	private static function get_uploads_url_path() {
		$uploads  = wp_upload_dir();
		$baseurl  = isset( $uploads['baseurl'] ) ? (string) $uploads['baseurl'] : '';
		$url_path = '' !== $baseurl ? (string) wp_parse_url( $baseurl, PHP_URL_PATH ) : '';
		$trimmed  = trim( $url_path, '/' );
		return '' !== $trimmed ? '/' . $trimmed : '/wp-content/uploads';
	}

	/**
	 * Apache .htaccess rule lines (without BEGIN/END markers) for insert_with_markers().
	 *
	 * @return array<int, string>
	 */
	public static function get_apache_marker_lines() {
		return array(
			'<IfModule mod_mime.c>',
			'  AddType image/avif .avif',
			'  AddType image/webp .webp',
			'</IfModule>',
			'<IfModule mod_rewrite.c>',
			'  RewriteEngine On',
			'  RewriteCond %{HTTP_ACCEPT} image/avif',
			'  RewriteCond %{REQUEST_FILENAME}.avif -f',
			'  RewriteRule ^(.+)\.(jpe?g|png)$ $1.$2.avif [T=image/avif,E=accept:1,L]',
			'  RewriteCond %{HTTP_ACCEPT} image/webp',
			'  RewriteCond %{REQUEST_FILENAME}.webp -f',
			'  RewriteRule ^(.+)\.(jpe?g|png)$ $1.$2.webp [T=image/webp,E=accept:1,L]',
			'</IfModule>',
			'<IfModule mod_headers.c>',
			'  <FilesMatch "\.(jpe?g|png)$">',
			'    Header append Vary Accept',
			'  </FilesMatch>',
			'</IfModule>',
		);
	}

	/**
	 * Generate copy-ready Apache .htaccess rules for transparent AVIF/WebP serving.
	 *
	 * @return string
	 */
	public static function get_apache_rewrite_rules() {
		return "# BEGIN EOSITE Local Image Optimizer\n"
			. implode( "\n", self::get_apache_marker_lines() ) . "\n"
			. '# END EOSITE Local Image Optimizer';
	}

	/**
	 * Generate copy-ready Nginx configuration snippet for transparent AVIF/WebP serving.
	 *
	 * @return string
	 */
	public static function get_nginx_rewrite_rules() {
		$uploads_path = self::get_uploads_url_path();
		return "# EOSITE Local Image Optimizer — Nginx Next-Gen Image Delivery\n"
			. "# Ensure mime.types includes: image/avif avif; image/webp webp;\n"
			. "# Note: Theme folder variants stored in eosite-lio-cache/ are served via <picture> & image-set().\n"
			. "# Place in http {} block:\n"
			. "map \$http_accept \$eosite_img_ext {\n"
			. "  default \"\";\n"
			. "  \"~*image/avif\" \".avif\";\n"
			. "  \"~*image/webp\" \".webp\";\n"
			. "}\n\n"
			. "# Place inside server {} block:\n"
			. 'location ~* ^' . preg_quote( $uploads_path, '~' ) . "/.+\\.(jpe?g|png)$ {\n"
			. "  add_header Vary Accept;\n"
			. "  try_files \$uri\$eosite_img_ext \$uri =404;\n"
			. '}';
	}

	/**
	 * Generate copy-ready Caddy v2 configuration snippet for transparent AVIF/WebP serving.
	 *
	 * @return string
	 */
	public static function get_caddy_rewrite_rules() {
		$uploads_path = self::get_uploads_url_path();
		return "# EOSITE Local Image Optimizer — Caddy v2\n"
			. "# Note: Theme folder variants stored in eosite-lio-cache/ are served via <picture> & image-set().\n"
			. "@eosite_avif {\n"
			. '  path_regexp img ^' . $uploads_path . "/.+\\.(jpe?g|png)$\n"
			. "  header Accept *image/avif*\n"
			. "  file {path}.avif\n"
			. "}\n"
			. "rewrite @eosite_avif {path}.avif\n\n"
			. "@eosite_webp {\n"
			. '  path_regexp img ^' . $uploads_path . "/.+\\.(jpe?g|png)$\n"
			. "  header Accept *image/webp*\n"
			. "  file {path}.webp\n"
			. "}\n"
			. "rewrite @eosite_webp {path}.webp\n"
			. 'header ' . $uploads_path . '/* Vary Accept';
	}

	/**
	 * Generate Cloudflare CDN / Edge Cache guidance for Vary: Accept image delivery.
	 *
	 * @return string
	 */
	public static function get_cloudflare_guidance() {
		$uploads_path = self::get_uploads_url_path();
		return "# Cloudflare CDN Setup (when using Server Rewrite Rules instead of <picture>)\n"
			. "1. If using <picture> delivery (default): works automatically on all Cloudflare plans.\n"
			. "2. If using Server Rewrite Rules (.htaccess / Nginx / Caddy):\n"
			. "   - Enable Cloudflare 'Vary for Images' (Pro/Business) OR add a Cache Rule\n"
			. '     to respect Vary: Accept on ' . $uploads_path . "/*.jpg|jpeg|png.\n"
			. "   - Disable Cloudflare Polish if you want 100% deterministic local AVIF/WebP.";
	}
}
