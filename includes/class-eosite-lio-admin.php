<?php
/**
 * Admin Studio v2 UI & Media Library Integration for EOSITE ImageForge.
 *
 * @package EositeLocalImageOptimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Lio_Admin {

	/**
	 * Wire admin hooks, Media Library columns, and row actions.
	 */
	public static function init() {
		add_filter( 'plugin_action_links_' . EOSITE_LIO_BASENAME, array( __CLASS__, 'action_links' ) );
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );

		add_filter( 'media_row_actions', array( __CLASS__, 'media_row_actions' ), 10, 2 );
		add_action( 'admin_post_eosite_lio_convert_single', array( __CLASS__, 'handle_single_convert' ) );
		add_action( 'admin_post_eosite_lio_revert_single', array( __CLASS__, 'handle_single_revert' ) );

		add_filter( 'manage_media_columns', array( __CLASS__, 'add_media_column' ) );
		add_action( 'manage_media_custom_column', array( __CLASS__, 'render_media_column' ), 10, 2 );
		add_filter( 'attachment_fields_to_edit', array( __CLASS__, 'add_attachment_savings_field' ), 10, 2 );
	}

	/**
	 * Display Original vs WebP vs AVIF KB savings card inside Media Library Grid modal.
	 *
	 * @param array<string, mixed> $form_fields Existing modal fields.
	 * @param WP_Post              $post        Attachment post object.
	 * @return array<string, mixed>
	 */
	public static function add_attachment_savings_field( $form_fields, $post ) {
		if ( ! is_object( $post ) || empty( $post->ID ) ) {
			return $form_fields;
		}
		$mime = (string) ( $post->post_mime_type ?? '' );
		if ( ! in_array( $mime, array( 'image/jpeg', 'image/png' ), true ) ) {
			return $form_fields;
		}
		$file = get_attached_file( (int) $post->ID );
		if ( ! is_string( $file ) || '' === $file || ! file_exists( $file ) ) {
			return $form_fields;
		}
		$orig = (int) filesize( $file );
		$webp = file_exists( $file . '.webp' ) ? (int) filesize( $file . '.webp' ) : 0;
		$avif = file_exists( $file . '.avif' ) ? (int) filesize( $file . '.avif' ) : 0;
		$best = $avif > 0 ? $avif : ( $webp > 0 ? $webp : $orig );
		$pct  = $orig > 0 ? max( 0, round( ( ( $orig - $best ) / $orig ) * 100, 1 ) ) : 0;

		$summary = sprintf(
			'Original: %s KB | WebP: %s | AVIF: %s | Saved: %s%%',
			round( $orig / 1024, 1 ),
			$webp > 0 ? ( round( $webp / 1024, 1 ) . ' KB' ) : '—',
			$avif > 0 ? ( round( $avif / 1024, 1 ) . ' KB' ) : '—',
			$pct
		);
		$form_fields['eosite_lio_savings'] = array(
			'label' => __( 'ImageForge Savings', 'eosite-local-image-optimizer' ),
			'input' => 'html',
			'html'  => '<span style="display:inline-block;padding:4px 8px;border-radius:6px;background:#eef2ff;color:#312e81;font-family:monospace;font-size:12px;">' . esc_html( $summary ) . '</span>',
		);
		return $form_fields;
	}

	/**
	 * Add direct Studio link on Plugins screen.
	 *
	 * @param array<int, string> $links Existing plugin action links.
	 * @return array<int, string>
	 */
	public static function action_links( $links ) {
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'upload.php?page=eosite-local-image-optimizer' ) ),
				esc_html__( 'ImageForge Studio', 'eosite-local-image-optimizer' )
			)
		);
		return $links;
	}

	/**
	 * Register Media -> ImageForge Studio menu page.
	 */
	public static function register_menu() {
		add_media_page(
			__( 'EOSITE ImageForge Studio', 'eosite-local-image-optimizer' ),
			__( 'ImageForge', 'eosite-local-image-optimizer' ),
			'manage_options',
			'eosite-local-image-optimizer',
			array( __CLASS__, 'render_admin_page' )
		);
	}

	/**
	 * Enqueue Studio CSS & JS strictly on this plugin's screen.
	 *
	 * @param string $hook Current admin hook suffix.
	 */
	public static function enqueue_assets( $hook ) {
		if ( 'media_page_eosite-local-image-optimizer' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'eosite-lio-admin', EOSITE_LIO_URL . 'assets/admin.css', array(), EOSITE_LIO_VERSION );
		wp_enqueue_script( 'eosite-lio-admin', EOSITE_LIO_URL . 'assets/admin.js', array(), EOSITE_LIO_VERSION, true );
		wp_localize_script(
			'eosite-lio-admin',
			'EOSITE_LIO_ADMIN',
			array(
				'restRoot' => esc_url_raw( rest_url( 'eosite-lio/v1/' ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'i18n'     => array(
					'running'       => __( 'Optimizing Media Library batch with local codecs...', 'eosite-local-image-optimizer' ),
					'done'          => __( 'Bulk local AVIF/WebP optimization complete.', 'eosite-local-image-optimizer' ),
					'reverting'     => __( 'Removing generated AVIF/WebP siblings safely...', 'eosite-local-image-optimizer' ),
					'reverted'      => __( 'All generated AVIF/WebP variants removed. Originals intact.', 'eosite-local-image-optimizer' ),
					'copied'        => __( 'Copied to clipboard.', 'eosite-local-image-optimizer' ),
					'confirmRevert' => __( 'Delete all generated .avif and .webp files and restore original-only delivery? Your original JPEG/PNG files will NOT be touched.', 'eosite-local-image-optimizer' ),
					'cleaning'      => __( 'Scanning uploads for orphaned AVIF/WebP files...', 'eosite-local-image-optimizer' ),
					'blueprintErr'  => __( 'Invalid JSON blueprint payload.', 'eosite-local-image-optimizer' ),
				),
			)
		);
	}

	/**
	 * Add row actions in Media Library list view.
	 *
	 * @param array<string, string> $actions Existing actions.
	 * @param WP_Post               $post    Attachment post.
	 * @return array<string, string>
	 */
	public static function media_row_actions( $actions, $post ) {
		if ( current_user_can( 'manage_options' ) && in_array( $post->post_mime_type, array( 'image/jpeg', 'image/png' ), true ) ) {
			$opt_url = wp_nonce_url(
				admin_url( 'admin-post.php?action=eosite_lio_convert_single&id=' . (int) $post->ID ),
				'eosite_lio_single_' . (int) $post->ID
			);
			$actions['eosite_lio_forge'] = '<a href="' . esc_url( $opt_url ) . '">' . esc_html__( 'Optimize AVIF/WebP', 'eosite-local-image-optimizer' ) . '</a>';

			if ( get_post_meta( $post->ID, '_eosite_lio_done', true ) ) {
				$rev_url = wp_nonce_url(
					admin_url( 'admin-post.php?action=eosite_lio_revert_single&id=' . (int) $post->ID ),
					'eosite_lio_revert_' . (int) $post->ID
				);
				$actions['eosite_lio_revert'] = '<a href="' . esc_url( $rev_url ) . '">' . esc_html__( 'Restore Original', 'eosite-local-image-optimizer' ) . '</a>';
			}
		}
		return $actions;
	}

	/**
	 * Handle single-attachment optimization action.
	 */
	public static function handle_single_convert() {
		$att_id = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
		check_admin_referer( 'eosite_lio_single_' . $att_id );
		if ( $att_id > 0 && current_user_can( 'manage_options' ) ) {
			$meta = wp_get_attachment_metadata( $att_id );
			if ( is_array( $meta ) ) {
				Eosite_Lio_Engine::on_generate_metadata( $meta, $att_id );
			}
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'upload.php' ) );
		exit;
	}

	/**
	 * Handle single-attachment restore action.
	 */
	public static function handle_single_revert() {
		$att_id = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
		check_admin_referer( 'eosite_lio_revert_' . $att_id );
		if ( $att_id > 0 && current_user_can( 'manage_options' ) ) {
			Eosite_Lio_Engine::revert_attachment( $att_id );
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'upload.php' ) );
		exit;
	}

	/**
	 * Add optimization status column to Media Library.
	 *
	 * @param array<string, string> $columns Existing columns.
	 * @return array<string, string>
	 */
	public static function add_media_column( $columns ) {
		$columns['eosite_lio'] = __( 'ImageForge', 'eosite-local-image-optimizer' );
		return $columns;
	}

	/**
	 * Render Media Library column badges cleanly.
	 *
	 * @param string $column_name Column identifier.
	 * @param int    $post_id     Attachment ID.
	 */
	public static function render_media_column( $column_name, $post_id ) {
		if ( 'eosite_lio' !== $column_name ) {
			return;
		}
		$file = get_attached_file( $post_id );
		if ( ! $file || ! file_exists( $file ) ) {
			echo '&mdash;';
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
			echo '<span class="eosite-lio-col-orig">' . esc_html__( 'Original Only', 'eosite-local-image-optimizer' ) . '</span>';
			return;
		}
		$saved_b = (int) get_post_meta( $post_id, '_eosite_lio_saved_bytes', true );
		$label   = implode( ' + ', $badges );
		if ( $saved_b > 0 ) {
			$label .= ' (-' . round( $saved_b / 1024, 1 ) . ' KB)';
		}
		echo '<span style="display:inline-block;padding:2px 8px;border-radius:99px;background:#dcfce7;color:#166534;font-weight:600;font-size:11px;">' . esc_html( $label ) . '</span>';
	}

	/**
	 * Save Studio settings safely (including lcp_priority and cron_auto_bulk).
	 *
	 * @return string Notice text if saved.
	 */
	private static function maybe_save_settings() {
		if ( ! isset( $_POST['eosite_lio_save'] ) || ! current_user_can( 'manage_options' ) ) {
			return '';
		}
		check_admin_referer( 'eosite_lio_save_nonce' );

		$raw  = wp_unslash( $_POST );
		$next = Eosite_Lio_Engine::sanitize_settings( is_array( $raw ) ? $raw : array() );
		update_option( EOSITE_LIO_OPT_CFG, $next, false );
		Eosite_Lio_Engine::sync_cron_schedule( ! empty( $next['cron_auto_bulk'] ) );

		return __( 'Compression profile and delivery rules saved.', 'eosite-local-image-optimizer' );
	}

	/**
	 * Render Studio v2 Admin Dashboard.
	 */
	public static function render_admin_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$notice_msg = self::maybe_save_settings();
		$cfg        = Eosite_Lio_Engine::get_settings();
		$codecs     = Eosite_Lio_Engine::probe_codecs();
		$stats      = get_option( EOSITE_LIO_OPT_STATS, array( 'files' => 0, 'saved_bytes' => 0 ) );
		$stats      = is_array( $stats ) ? $stats : array( 'files' => 0, 'saved_bytes' => 0 );
		$saved_mb   = round( ( (int) ( $stats['saved_bytes'] ?? 0 ) ) / 1048576, 2 );
		$cursor     = get_option( EOSITE_LIO_OPT_CURSOR, array() );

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
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Admin Studio coverage counter (LIMIT 1).
				'meta_key'       => '_eosite_lio_done',
				'fields'         => 'ids',
			)
		);
		$lib_total  = (int) $total_imgs->found_posts;
		$lib_opt    = (int) $opt_imgs->found_posts;
		$cov_pct    = $lib_total > 0 ? min( 100, (int) round( ( $lib_opt / $lib_total ) * 100 ) ) : 100;
		$ring_dash  = round( ( $cov_pct / 100 ) * 251.3, 1 );
		$has_avif   = $codecs['imagick_avif'] || $codecs['gd_avif'];
		$has_webp   = $codecs['imagick_webp'] || $codecs['gd_webp'];
		$apache_txt = Eosite_Lio_Engine::get_apache_rewrite_rules();
		$nginx_txt  = Eosite_Lio_Engine::get_nginx_rewrite_rules();
		?>
		<div class="wrap eosite-lio-studio">
			<div class="eosite-lio-toast <?php echo '' !== $notice_msg ? 'is-visible' : ''; ?>" id="eosite-lio-toast" role="status" aria-live="polite"><?php echo esc_html( $notice_msg ); ?></div>

			<div class="eosite-lio-hero">
				<div>
					<div class="eosite-lio-kicker">
						<span class="eosite-lio-dot" aria-hidden="true"></span>
						<?php esc_html_e( 'ZERO-QUOTA LOCAL AVIF & WEBP STUDIO', 'eosite-local-image-optimizer' ); ?>
						<span class="eosite-lio-ver">v<?php echo esc_html( EOSITE_LIO_VERSION ); ?></span>
					</div>
					<h1><?php esc_html_e( 'EOSITE ImageForge Optimizer', 'eosite-local-image-optimizer' ); ?></h1>
					<p><?php esc_html_e( 'Unlimited server-side AVIF & WebP conversion via Imagick or PHP GD with EXIF stripping, background WP-Cron queuing, native <picture> tags, and zero external API limits.', 'eosite-local-image-optimizer' ); ?></p>
				</div>
				<div class="eosite-lio-hero-actions">
					<button type="button" id="eosite-lio-bulk-btn" class="eosite-lio-btn eosite-lio-btn-primary">
						<?php esc_html_e( 'Run Bulk Library Optimization', 'eosite-local-image-optimizer' ); ?>
					</button>
					<button type="button" id="eosite-lio-pause-btn" class="eosite-lio-btn eosite-lio-btn-ghost" data-paused="<?php echo ! empty( $cursor['paused'] ) ? '1' : '0'; ?>">
						<?php echo ! empty( $cursor['paused'] ) ? esc_html__( 'Resume Bulk Queue', 'eosite-local-image-optimizer' ) : esc_html__( 'Pause Queue', 'eosite-local-image-optimizer' ); ?>
					</button>
				</div>
			</div>

			<div class="eosite-lio-checklist" aria-label="<?php esc_attr_e( 'Optimization Readiness Checklist', 'eosite-local-image-optimizer' ); ?>">
				<div class="eosite-lio-step <?php echo ( $has_avif || $has_webp ) ? 'is-done' : ''; ?>">
					<span class="eosite-lio-step-num">1</span>
					<div>
						<strong><?php esc_html_e( 'Local Codecs Detected', 'eosite-local-image-optimizer' ); ?></strong>
						<span><?php echo ( $has_avif ? 'AVIF + ' : '' ) . ( $has_webp ? 'WebP Ready' : 'No Codec Found' ); ?></span>
					</div>
				</div>
				<div class="eosite-lio-step <?php echo ! empty( $cfg['picture_rewrite'] ) ? 'is-done' : ''; ?>">
					<span class="eosite-lio-step-num">2</span>
					<div>
						<strong><?php esc_html_e( 'Next-Gen Delivery Active', 'eosite-local-image-optimizer' ); ?></strong>
						<span><?php echo ! empty( $cfg['picture_rewrite'] ) ? esc_html__( '<picture> tags & LCP priority active', 'eosite-local-image-optimizer' ) : esc_html__( 'Server rewrite rules ready', 'eosite-local-image-optimizer' ); ?></span>
					</div>
				</div>
				<div class="eosite-lio-step <?php echo ( $cov_pct >= 80 || ! empty( $cfg['cron_auto_bulk'] ) ) ? 'is-done' : ''; ?>">
					<span class="eosite-lio-step-num">3</span>
					<div>
						<strong><?php esc_html_e( 'Library Coverage & Queue', 'eosite-local-image-optimizer' ); ?></strong>
						<span><?php echo ! empty( $cfg['cron_auto_bulk'] ) ? esc_html__( 'Background WP-Cron queue running', 'eosite-local-image-optimizer' ) : esc_html__( 'On-upload auto conversion active', 'eosite-local-image-optimizer' ); ?></span>
					</div>
				</div>
			</div>

			<div class="eosite-lio-kpi-grid">
				<div class="eosite-lio-card eosite-lio-gauge-card">
					<svg class="eosite-lio-ring" viewBox="0 0 100 100" aria-hidden="true">
						<circle class="eosite-lio-ring-bg" cx="50" cy="50" r="40"></circle>
						<circle class="eosite-lio-ring-fg" cx="50" cy="50" r="40" stroke-dasharray="<?php echo esc_attr( $ring_dash . ' 251.3' ); ?>"></circle>
					</svg>
					<div>
						<div class="eosite-lio-kpi-lbl"><?php esc_html_e( 'Library Coverage', 'eosite-local-image-optimizer' ); ?></div>
						<div class="eosite-lio-kpi-val" id="eosite-lio-cov-pct"><?php echo esc_html( (string) $cov_pct ); ?><span>%</span></div>
						<div class="eosite-lio-kpi-sub"><?php echo esc_html( $lib_opt . ' / ' . $lib_total . ' ' . __( 'attachments', 'eosite-local-image-optimizer' ) ); ?></div>
					</div>
				</div>
				<div class="eosite-lio-card">
					<div class="eosite-lio-kpi-lbl"><?php esc_html_e( 'Bandwidth Reclaimed', 'eosite-local-image-optimizer' ); ?></div>
					<div class="eosite-lio-kpi-val" id="eosite-lio-total-mb"><?php echo esc_html( (string) $saved_mb ); ?><span> MB</span></div>
					<div class="eosite-lio-kpi-sub"><?php esc_html_e( 'Net bytes saved vs originals', 'eosite-local-image-optimizer' ); ?></div>
				</div>
				<div class="eosite-lio-card">
					<div class="eosite-lio-kpi-lbl"><?php esc_html_e( 'Next-Gen Files Built', 'eosite-local-image-optimizer' ); ?></div>
					<div class="eosite-lio-kpi-val" id="eosite-lio-total-files"><?php echo esc_html( number_format_i18n( (int) ( $stats['files'] ?? 0 ) ) ); ?></div>
					<div class="eosite-lio-kpi-sub"><?php esc_html_e( 'Full-size + thumbnail variants', 'eosite-local-image-optimizer' ); ?></div>
				</div>
				<div class="eosite-lio-card">
					<div class="eosite-lio-kpi-lbl"><?php esc_html_e( 'Server Codecs', 'eosite-local-image-optimizer' ); ?></div>
					<div class="eosite-lio-codec-pills">
						<span class="eosite-lio-codec <?php echo $has_avif ? 'is-on' : 'is-off'; ?>">AVIF</span>
						<span class="eosite-lio-codec <?php echo $has_webp ? 'is-on' : 'is-off'; ?>">WebP</span>
						<span class="eosite-lio-codec is-on">EXIF</span>
					</div>
					<div class="eosite-lio-kpi-sub"><?php echo ( $codecs['imagick_webp'] || $codecs['imagick_avif'] ) ? esc_html__( 'Engine: Imagick', 'eosite-local-image-optimizer' ) : esc_html__( 'Engine: PHP GD', 'eosite-local-image-optimizer' ); ?></div>
				</div>
			</div>

			<div class="eosite-lio-tabs" role="tablist" aria-label="<?php esc_attr_e( 'ImageForge Sections', 'eosite-local-image-optimizer' ); ?>">
				<button type="button" role="tab" aria-selected="true" class="eosite-lio-tab is-active" data-tab="bulk"><?php esc_html_e( 'Bulk Studio & Live Stream', 'eosite-local-image-optimizer' ); ?></button>
				<button type="button" role="tab" aria-selected="false" class="eosite-lio-tab" data-tab="settings"><?php esc_html_e( 'Compression & Delivery', 'eosite-local-image-optimizer' ); ?></button>
				<button type="button" role="tab" aria-selected="false" class="eosite-lio-tab" data-tab="rewrites"><?php esc_html_e( 'Server Rewrite Rules', 'eosite-local-image-optimizer' ); ?></button>
				<button type="button" role="tab" aria-selected="false" class="eosite-lio-tab" data-tab="maintenance"><?php esc_html_e( 'Maintenance & Diagnostics', 'eosite-local-image-optimizer' ); ?></button>
			</div>

			<div class="eosite-lio-tab-pane is-active" role="tabpanel" data-pane="bulk">
				<div class="eosite-lio-panel">
					<div class="eosite-lio-panel-head">
						<strong id="eosite-lio-progress"><?php esc_html_e( 'Bulk Optimizer Ready — click "Run Bulk Library Optimization" or enable background WP-Cron queuing.', 'eosite-local-image-optimizer' ); ?></strong>
						<span class="eosite-lio-badge" id="eosite-lio-progress-pct">0%</span>
					</div>
					<div class="eosite-lio-progress-track"><div class="eosite-lio-progress-fill" id="eosite-lio-progress-fill" style="width:0%;"></div></div>
					<div class="eosite-lio-cron-bar">
						<label class="eosite-lio-inline-toggle">
							<input type="checkbox" id="eosite-lio-cron-toggle" <?php checked( 1, (int) $cfg['cron_auto_bulk'] ); ?>>
							<span><?php esc_html_e( 'Background WP-Cron Queue (processes 5 unoptimized attachments every 5 minutes automatically)', 'eosite-local-image-optimizer' ); ?></span>
						</label>
						<?php if ( ! empty( $cursor['last_run'] ) ) : ?>
							<span class="eosite-lio-muted"><?php echo esc_html( sprintf( /* translators: %s: UTC timestamp */ __( 'Last background run: %s UTC', 'eosite-local-image-optimizer' ), (string) $cursor['last_run'] ) ); ?></span>
						<?php endif; ?>
					</div>
					<div class="eosite-lio-stream" id="eosite-lio-stream" hidden></div>
				</div>

				<div class="eosite-lio-panel" style="margin-top:16px;">
					<div class="eosite-lio-panel-head">
						<h2><?php esc_html_e( 'Before / After Compression Inspector', 'eosite-local-image-optimizer' ); ?></h2>
						<div style="display:flex;gap:8px;align-items:center;">
							<input type="number" id="eosite-lio-compare-id" min="1" placeholder="<?php esc_attr_e( 'Attachment ID (blank = latest)', 'eosite-local-image-optimizer' ); ?>" style="width:210px;">
							<button type="button" class="eosite-lio-btn-sm" id="eosite-lio-compare-btn"><?php esc_html_e( 'Compare Formats', 'eosite-local-image-optimizer' ); ?></button>
						</div>
					</div>
					<p class="eosite-lio-muted" id="eosite-lio-compare-result"><?php esc_html_e( 'Click "Compare Formats" to inspect exact Original vs WebP vs AVIF byte savings for an attachment.', 'eosite-local-image-optimizer' ); ?></p>
				</div>
			</div>

			<div class="eosite-lio-tab-pane" role="tabpanel" data-pane="settings">
				<div class="eosite-lio-panel">
					<div class="eosite-lio-panel-head">
						<h2><?php esc_html_e( 'Compression Profiles & Delivery Rules', 'eosite-local-image-optimizer' ); ?></h2>
						<div class="eosite-lio-presets">
							<button type="button" class="eosite-lio-btn-sm eosite-lio-preset-btn" data-webp="72" data-avif="58"><?php esc_html_e( 'Ultra Slim (72 / 58)', 'eosite-local-image-optimizer' ); ?></button>
							<button type="button" class="eosite-lio-btn-sm eosite-lio-preset-btn" data-webp="82" data-avif="68"><?php esc_html_e( 'Balanced (82 / 68)', 'eosite-local-image-optimizer' ); ?></button>
							<button type="button" class="eosite-lio-btn-sm eosite-lio-preset-btn" data-webp="90" data-avif="78"><?php esc_html_e( 'Studio Crisp (90 / 78)', 'eosite-local-image-optimizer' ); ?></button>
						</div>
					</div>
					<form method="post" action="">
						<?php wp_nonce_field( 'eosite_lio_save_nonce' ); ?>
						<div class="eosite-lio-two-col">
							<div class="eosite-lio-slider-card">
								<div class="eosite-lio-slider-head">
									<label for="eosite-lio-webp-q"><strong><?php esc_html_e( 'WebP Quality', 'eosite-local-image-optimizer' ); ?></strong></label>
									<span class="eosite-lio-badge" id="eosite-lio-webp-val"><?php echo esc_html( (string) $cfg['webp_quality'] ); ?></span>
								</div>
								<input type="range" id="eosite-lio-webp-q" name="webp_quality" min="40" max="98" value="<?php echo esc_attr( (string) $cfg['webp_quality'] ); ?>">
								<span class="eosite-lio-muted" id="eosite-lio-webp-est"></span>
							</div>
							<div class="eosite-lio-slider-card">
								<div class="eosite-lio-slider-head">
									<label for="eosite-lio-avif-q"><strong><?php esc_html_e( 'AVIF Quality', 'eosite-local-image-optimizer' ); ?></strong></label>
									<span class="eosite-lio-badge" id="eosite-lio-avif-val"><?php echo esc_html( (string) $cfg['avif_quality'] ); ?></span>
								</div>
								<input type="range" id="eosite-lio-avif-q" name="avif_quality" min="35" max="95" value="<?php echo esc_attr( (string) $cfg['avif_quality'] ); ?>">
								<span class="eosite-lio-muted" id="eosite-lio-avif-est"></span>
							</div>
						</div>

						<div class="eosite-lio-toggle-grid">
							<label class="eosite-lio-toggle-card"><input type="checkbox" name="auto_avif" value="1" <?php checked( 1, (int) $cfg['auto_avif'] ); ?>><div><strong><?php esc_html_e( 'Auto-Optimize AVIF on Upload', 'eosite-local-image-optimizer' ); ?></strong><span><?php esc_html_e( 'Generates .avif siblings for full image & thumbnails.', 'eosite-local-image-optimizer' ); ?></span></div></label>
							<label class="eosite-lio-toggle-card"><input type="checkbox" name="auto_webp" value="1" <?php checked( 1, (int) $cfg['auto_webp'] ); ?>><div><strong><?php esc_html_e( 'Auto-Optimize WebP on Upload', 'eosite-local-image-optimizer' ); ?></strong><span><?php esc_html_e( 'Universal fallback when AVIF is unsupported.', 'eosite-local-image-optimizer' ); ?></span></div></label>
							<label class="eosite-lio-toggle-card"><input type="checkbox" name="picture_rewrite" value="1" <?php checked( 1, (int) $cfg['picture_rewrite'] ); ?>><div><strong><?php esc_html_e( 'Native <picture> Content Delivery', 'eosite-local-image-optimizer' ); ?></strong><span><?php esc_html_e( 'Serves AVIF then WebP via standard HTML <picture>.', 'eosite-local-image-optimizer' ); ?></span></div></label>
							<label class="eosite-lio-toggle-card"><input type="checkbox" name="rewrite_css_bg" value="1" <?php checked( 1, (int) ( $cfg['rewrite_css_bg'] ?? 1 ) ); ?>><div><strong><?php esc_html_e( 'Inline CSS background-image WebP/AVIF', 'eosite-local-image-optimizer' ); ?></strong><span><?php esc_html_e( 'Upgrades inline style url(...) backgrounds when converted files exist.', 'eosite-local-image-optimizer' ); ?></span></div></label>
							<label class="eosite-lio-toggle-card"><input type="checkbox" name="lcp_priority" value="1" <?php checked( 1, (int) $cfg['lcp_priority'] ); ?>><div><strong><?php esc_html_e( 'LCP Hero fetchpriority="high"', 'eosite-local-image-optimizer' ); ?></strong><span><?php esc_html_e( 'Removes lazy-load and boosts priority on first content image.', 'eosite-local-image-optimizer' ); ?></span></div></label>
							<label class="eosite-lio-toggle-card"><input type="checkbox" name="cron_auto_bulk" value="1" <?php checked( 1, (int) $cfg['cron_auto_bulk'] ); ?>><div><strong><?php esc_html_e( 'Background WP-Cron Auto Queue', 'eosite-local-image-optimizer' ); ?></strong><span><?php esc_html_e( 'Automatically optimizes existing library in small 5-item batches.', 'eosite-local-image-optimizer' ); ?></span></div></label>
							<div class="eosite-lio-toggle-card">
								<div>
									<strong><label for="eosite-lio-max-width"><?php esc_html_e( 'Max Variant Width (px, 0 = off)', 'eosite-local-image-optimizer' ); ?></label></strong>
									<input type="number" id="eosite-lio-max-width" name="max_width" min="0" max="4096" step="10" class="small-text" value="<?php echo esc_attr( (string) ( $cfg['max_width'] ?? 0 ) ); ?>">
									<span><?php esc_html_e( 'Pre-conversion downscale (800–4096, e.g. 2048). Original file stays untouched.', 'eosite-local-image-optimizer' ); ?></span>
								</div>
							</div>
							<div class="eosite-lio-toggle-card">
								<div>
									<strong><label for="eosite-lio-skip"><?php esc_html_e( 'Skip CSS Classes', 'eosite-local-image-optimizer' ); ?></label></strong>
									<input type="text" id="eosite-lio-skip" name="skip_classes" class="regular-text" value="<?php echo esc_attr( (string) $cfg['skip_classes'] ); ?>" placeholder="no-imageforge, skip-avif">
								</div>
							</div>
						</div>
						<p><button type="submit" name="eosite_lio_save" class="eosite-lio-btn eosite-lio-btn-primary"><?php esc_html_e( 'Save Compression Profile', 'eosite-local-image-optimizer' ); ?></button></p>
					</form>
				</div>
			</div>

			<div class="eosite-lio-tab-pane" role="tabpanel" data-pane="rewrites">
				<div class="eosite-lio-two-col">
					<div class="eosite-lio-panel">
						<div class="eosite-lio-panel-head">
							<h2><?php esc_html_e( 'Apache / LiteSpeed (.htaccess)', 'eosite-local-image-optimizer' ); ?></h2>
							<button type="button" class="eosite-lio-btn-sm eosite-lio-copy-btn" data-copy-target="eosite-lio-apache"><?php esc_html_e( 'Copy Rules', 'eosite-local-image-optimizer' ); ?></button>
						</div>
						<p class="eosite-lio-muted"><?php esc_html_e( 'Optional zero-PHP serving: serves .avif/.webp with Vary: Accept directly from disk.', 'eosite-local-image-optimizer' ); ?></p>
						<pre class="eosite-lio-code" id="eosite-lio-apache"><?php echo esc_html( $apache_txt ); ?></pre>
					</div>
					<div class="eosite-lio-panel">
						<div class="eosite-lio-panel-head">
							<h2><?php esc_html_e( 'Nginx Configuration', 'eosite-local-image-optimizer' ); ?></h2>
							<button type="button" class="eosite-lio-btn-sm eosite-lio-copy-btn" data-copy-target="eosite-lio-nginx"><?php esc_html_e( 'Copy Rules', 'eosite-local-image-optimizer' ); ?></button>
						</div>
						<p class="eosite-lio-muted"><?php esc_html_e( 'Serve next-gen variants transparently via Accept header negotiation without changing URLs.', 'eosite-local-image-optimizer' ); ?></p>
						<pre class="eosite-lio-code" id="eosite-lio-nginx"><?php echo esc_html( $nginx_txt ); ?></pre>
					</div>
				</div>
			</div>

			<div class="eosite-lio-tab-pane" role="tabpanel" data-pane="maintenance">
				<div class="eosite-lio-two-col">
					<div class="eosite-lio-panel">
						<h2><?php esc_html_e( 'Server Codec & WP-CLI Matrix', 'eosite-local-image-optimizer' ); ?></h2>
						<table class="eosite-lio-table">
							<tbody>
								<tr><td><strong>Imagick AVIF</strong></td><td><?php echo $codecs['imagick_avif'] ? esc_html__( 'Available', 'eosite-local-image-optimizer' ) : esc_html__( 'Unavailable', 'eosite-local-image-optimizer' ); ?></td></tr>
								<tr><td><strong>Imagick WebP</strong></td><td><?php echo $codecs['imagick_webp'] ? esc_html__( 'Available', 'eosite-local-image-optimizer' ) : esc_html__( 'Unavailable', 'eosite-local-image-optimizer' ); ?></td></tr>
								<tr><td><strong>PHP GD AVIF</strong></td><td><?php echo $codecs['gd_avif'] ? esc_html__( 'Available', 'eosite-local-image-optimizer' ) : esc_html__( 'Unavailable', 'eosite-local-image-optimizer' ); ?></td></tr>
								<tr><td><strong>PHP GD WebP</strong></td><td><?php echo $codecs['gd_webp'] ? esc_html__( 'Available', 'eosite-local-image-optimizer' ) : esc_html__( 'Unavailable', 'eosite-local-image-optimizer' ); ?></td></tr>
								<tr><td><strong>WP-CLI</strong></td><td><code>wp eosite-lio status</code> &bull; <code>wp eosite-lio optimize</code> &bull; <code>wp eosite-lio cleanup-orphans</code></td></tr>
							</tbody>
						</table>
					</div>
					<div class="eosite-lio-panel">
						<h2><?php esc_html_e( 'Restore Originals & Clean Next-Gen Files', 'eosite-local-image-optimizer' ); ?></h2>
						<p class="eosite-lio-muted"><?php esc_html_e( 'Safely removes orphan .avif/.webp files whose original JPEG/PNG is missing, or removes all generated variants without touching originals.', 'eosite-local-image-optimizer' ); ?></p>
						<div style="display:flex;gap:8px;flex-wrap:wrap;">
							<button type="button" class="eosite-lio-btn eosite-lio-btn-primary" id="eosite-lio-cleanup-orphans-btn">
								<?php esc_html_e( 'Cleanup Orphan Variants', 'eosite-local-image-optimizer' ); ?>
							</button>
							<button type="button" class="eosite-lio-btn eosite-lio-btn-danger" id="eosite-lio-revert-btn">
								<?php esc_html_e( 'Remove All AVIF/WebP Variants', 'eosite-local-image-optimizer' ); ?>
							</button>
						</div>
						<p class="eosite-lio-muted" id="eosite-lio-orphan-status" style="margin-top:10px;"></p>
						<p class="eosite-lio-muted" id="eosite-lio-revert-status" style="margin-top:6px;"></p>
					</div>
				</div>
				<div class="eosite-lio-panel">
					<div class="eosite-lio-panel-head">
						<h2><?php esc_html_e( 'Settings Blueprint (JSON Export / Import)', 'eosite-local-image-optimizer' ); ?></h2>
						<button type="button" class="eosite-lio-btn-sm" id="eosite-lio-export-btn"><?php esc_html_e( 'Download Blueprint JSON', 'eosite-local-image-optimizer' ); ?></button>
					</div>
					<p class="eosite-lio-muted"><?php esc_html_e( 'Export your quality & delivery profile to JSON or paste a saved blueprint below to apply across client sites.', 'eosite-local-image-optimizer' ); ?></p>
					<textarea id="eosite-lio-import-json" rows="4" style="width:100%;font-family:monospace;font-size:12px;" placeholder="{ &quot;settings&quot;: { &quot;webp_quality&quot;: 82, &quot;avif_quality&quot;: 68 } }"></textarea>
					<p style="margin-top:8px;">
						<button type="button" class="eosite-lio-btn eosite-lio-btn-primary" id="eosite-lio-import-btn"><?php esc_html_e( 'Import Blueprint JSON', 'eosite-local-image-optimizer' ); ?></button>
						<span class="eosite-lio-muted" id="eosite-lio-blueprint-status" style="display:inline-block;margin-left:10px;"></span>
					</p>
				</div>
			</div>
		</div>
		<?php
	}
}
