<?php
/**
 * Admin Studio UI, Dashboard Widget & Media Library Integration for EOSITE Local Image Optimizer.
 *
 * @package EositeLocalImageOptimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Lio_Admin {

	/**
	 * Wire admin hooks, Dashboard Widget, Media Library columns, bulk actions, and row actions.
	 */
	public static function init() {
		add_filter( 'plugin_action_links_' . EOSITE_LIO_BASENAME, array( __CLASS__, 'action_links' ) );
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'register_dashboard_widget' ) );

		add_filter( 'media_row_actions', array( __CLASS__, 'media_row_actions' ), 10, 2 );
		add_action( 'admin_post_eosite_lio_convert_single', array( __CLASS__, 'handle_single_convert' ) );
		add_action( 'admin_post_eosite_lio_revert_single', array( __CLASS__, 'handle_single_revert' ) );

		add_filter( 'bulk_actions-upload', array( __CLASS__, 'register_bulk_actions' ) );
		add_filter( 'handle_bulk_actions-upload', array( __CLASS__, 'handle_bulk_actions' ), 10, 3 );
		add_action( 'admin_notices', array( __CLASS__, 'render_bulk_notices' ) );

		add_filter( 'manage_media_columns', array( __CLASS__, 'add_media_column' ) );
		add_action( 'manage_media_custom_column', array( __CLASS__, 'render_media_column' ), 10, 2 );
		add_filter( 'attachment_fields_to_edit', array( __CLASS__, 'add_attachment_savings_field' ), 10, 2 );
	}

	/**
	 * Register native Media Library Bulk Actions for batch optimization and restore.
	 *
	 * @param array<string, string> $bulk_actions Existing bulk actions.
	 * @return array<string, string>
	 */
	public static function register_bulk_actions( $bulk_actions ) {
		if ( current_user_can( 'manage_options' ) ) {
			$bulk_actions['eosite_lio_bulk_optimize'] = __( 'Optimize AVIF/WebP (EOSITE)', 'eosite-local-image-optimizer' );
			$bulk_actions['eosite_lio_bulk_revert']   = __( 'Restore Originals (EOSITE)', 'eosite-local-image-optimizer' );
		}
		return $bulk_actions;
	}

	/**
	 * Handle Media Library Bulk Actions securely.
	 *
	 * @param string           $redirect_to Redirect URL.
	 * @param string           $doaction    Selected bulk action key.
	 * @param array<int, int>  $post_ids    Selected attachment IDs.
	 * @return string
	 */
	public static function handle_bulk_actions( $redirect_to, $doaction, $post_ids ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return $redirect_to;
		}
		if ( 'eosite_lio_bulk_optimize' !== $doaction && 'eosite_lio_bulk_revert' !== $doaction ) {
			return $redirect_to;
		}
		$redirect_to = remove_query_arg( array( 'eosite_lio_bulk_opt', 'eosite_lio_bulk_rev', 'eosite_lio_notice_nonce' ), $redirect_to );
		$count       = 0;

		foreach ( (array) $post_ids as $att_id ) {
			$att_id = absint( $att_id );
			if ( $att_id <= 0 ) {
				continue;
			}
			$mime = get_post_mime_type( $att_id );
			if ( ! in_array( $mime, array( 'image/jpeg', 'image/png' ), true ) ) {
				continue;
			}
			if ( 'eosite_lio_bulk_optimize' === $doaction ) {
				Eosite_Lio_Engine::optimize_attachment( $att_id, null, true );
				++$count;
			} else {
				Eosite_Lio_Engine::revert_attachment( $att_id );
				++$count;
			}
		}

		$param = ( 'eosite_lio_bulk_optimize' === $doaction ) ? 'eosite_lio_bulk_opt' : 'eosite_lio_bulk_rev';
		return add_query_arg(
			array(
				$param                    => $count,
				'eosite_lio_notice_nonce' => wp_create_nonce( 'eosite_lio_bulk_notice' ),
			),
			$redirect_to
		);
	}

	/**
	 * Display dismissible admin notice after Media Library Bulk Actions complete.
	 */
	public static function render_bulk_notices() {
		if ( ! current_user_can( 'manage_options' ) || empty( $_GET['eosite_lio_notice_nonce'] ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_GET['eosite_lio_notice_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'eosite_lio_bulk_notice' ) ) {
			return;
		}
		if ( isset( $_GET['eosite_lio_bulk_opt'] ) ) {
			$n = absint( wp_unslash( $_GET['eosite_lio_bulk_opt'] ) );
			printf(
				'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: %d: optimized attachment count */
						_n( 'EOSITE Local Image Optimizer processed %d attachment.', 'EOSITE Local Image Optimizer processed %d attachments.', $n, 'eosite-local-image-optimizer' ),
						$n
					)
				)
			);
		} elseif ( isset( $_GET['eosite_lio_bulk_rev'] ) ) {
			$n = absint( wp_unslash( $_GET['eosite_lio_bulk_rev'] ) );
			printf(
				'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: %d: restored attachment count */
						_n( 'Restored original-only delivery for %d attachment.', 'Restored original-only delivery for %d attachments.', $n, 'eosite-local-image-optimizer' ),
						$n
					)
				)
			);
		}
	}

	/**
	 * Register compact WP-Admin Dashboard Widget for quick telemetry.
	 */
	public static function register_dashboard_widget() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_add_dashboard_widget(
			'eosite_lio_dashboard_widget',
			__( 'EOSITE Local Image Optimizer', 'eosite-local-image-optimizer' ),
			array( __CLASS__, 'render_dashboard_widget' )
		);
	}

	/**
	 * Render WP-Admin Dashboard Widget contents.
	 */
	public static function render_dashboard_widget() {
		$codecs   = Eosite_Lio_Engine::probe_codecs();
		$counts   = Eosite_Lio_Engine::get_library_counts();
		$stats    = get_option( EOSITE_LIO_OPT_STATS, array( 'files' => 0, 'saved_bytes' => 0 ) );
		$saved_mb = round( ( (int) ( $stats['saved_bytes'] ?? 0 ) ) / 1048576, 2 );
		$has_avif = $codecs['imagick_avif'] || $codecs['gd_avif'];
		$has_webp = $codecs['imagick_webp'] || $codecs['gd_webp'];
		$url      = admin_url( 'upload.php?page=eosite-local-image-optimizer' );
		?>
		<div class="eosite-lio-widget">
			<p>
				<strong><?php echo esc_html( $counts['cov_pct'] . '%' ); ?></strong>
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: optimized count, 2: total count */
						__( 'library coverage (%1$d / %2$d attachments)', 'eosite-local-image-optimizer' ),
						$counts['optimized'],
						$counts['total']
					)
				);
				?>
			</p>
			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: MB reclaimed, 2: variant count */
						__( 'Bandwidth reclaimed: %1$s MB across %2$d next-gen files.', 'eosite-local-image-optimizer' ),
						(string) $saved_mb,
						(int) ( $stats['files'] ?? 0 )
					)
				);
				?>
			</p>
			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: AVIF status, 2: WebP status */
						__( 'Local codecs — AVIF: %1$s | WebP: %2$s', 'eosite-local-image-optimizer' ),
						$has_avif ? __( 'Active', 'eosite-local-image-optimizer' ) : __( 'Unavailable', 'eosite-local-image-optimizer' ),
						$has_webp ? __( 'Active', 'eosite-local-image-optimizer' ) : __( 'Unavailable', 'eosite-local-image-optimizer' )
					)
				);
				?>
			</p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Open Local Image Optimizer', 'eosite-local-image-optimizer' ); ?></a>
			</p>
		</div>
		<?php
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
		$orig   = (int) filesize( $file );
		$webp   = file_exists( $file . '.webp' ) ? (int) filesize( $file . '.webp' ) : 0;
		$avif   = file_exists( $file . '.avif' ) ? (int) filesize( $file . '.avif' ) : 0;
		$best   = $avif > 0 ? $avif : ( $webp > 0 ? $webp : $orig );
		$pct    = $orig > 0 ? max( 0, round( ( ( $orig - $best ) / $orig ) * 100, 1 ) ) : 0;
		$state  = Eosite_Lio_Engine::recompute_attachment_savings( (int) $post->ID );
		$thumbs = max( 0, count( Eosite_Lio_Engine::get_attachment_paths( (int) $post->ID ) ) - 1 );

		$summary = sprintf(
			/* translators: 1: original KB, 2: WebP KB, 3: AVIF KB, 4: percentage saved, 5: total variant files, 6: thumbnail count */
			__( 'Original: %1$s KB | WebP: %2$s | AVIF: %3$s | Saved: %4$s%% (%5$d variants across %6$d sizes)', 'eosite-local-image-optimizer' ),
			round( $orig / 1024, 1 ),
			$webp > 0 ? ( round( $webp / 1024, 1 ) . ' KB' ) : '—',
			$avif > 0 ? ( round( $avif / 1024, 1 ) . ' KB' ) : '—',
			$pct,
			(int) $state['files_built'],
			$thumbs
		);
		$form_fields['eosite_lio_savings'] = array(
			'label' => __( 'Local Optimizer', 'eosite-local-image-optimizer' ),
			'input' => 'html',
			'html'  => '<span class="eosite-lio-modal-badge">' . esc_html( $summary ) . '</span>',
		);
		return $form_fields;
	}

	/**
	 * Add direct settings link on Plugins screen.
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
				esc_html__( 'Optimizer Studio', 'eosite-local-image-optimizer' )
			)
		);
		return $links;
	}

	/**
	 * Register Media -> Local Optimizer menu page.
	 */
	public static function register_menu() {
		add_media_page(
			__( 'EOSITE Local Image Optimizer', 'eosite-local-image-optimizer' ),
			__( 'Local Optimizer', 'eosite-local-image-optimizer' ),
			'manage_options',
			'eosite-local-image-optimizer',
			array( __CLASS__, 'render_admin_page' )
		);
	}

	/**
	 * Enqueue Studio CSS & JS on this plugin's screen, and minimal badge styles on Media & Editor screens.
	 *
	 * @param string $hook Current admin hook suffix.
	 */
	public static function enqueue_assets( $hook ) {
		if ( in_array( $hook, array( 'upload.php', 'post.php', 'post-new.php', 'site-editor.php' ), true ) ) {
			wp_register_style( 'eosite-lio-media', false, array(), EOSITE_LIO_VERSION );
			wp_enqueue_style( 'eosite-lio-media' );
			wp_add_inline_style(
				'eosite-lio-media',
				'.eosite-lio-col-badge{display:inline-block;padding:2px 8px;border-radius:99px;background:#ecfdf5;color:#065f46;border:1px solid #a7f3d0;font-weight:600;font-size:11px;font-variant-numeric:tabular-nums;}'
				. '.eosite-lio-col-orig{color:#64748b;font-size:12px;}'
				. '.eosite-lio-modal-badge{display:inline-block;padding:5px 9px;border-radius:6px;background:#f8fafc;border:1px solid #cbd5e1;color:#0f172a;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:12px;}'
			);
			return;
		}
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
					'running'         => __( 'Optimizing Media Library batch with local codecs…', 'eosite-local-image-optimizer' ),
					'done'            => __( 'Bulk local AVIF/WebP optimization complete.', 'eosite-local-image-optimizer' ),
					'reverting'       => __( 'Removing generated AVIF/WebP siblings safely…', 'eosite-local-image-optimizer' ),
					'reverted'        => __( 'All generated AVIF/WebP variants removed. Originals intact.', 'eosite-local-image-optimizer' ),
					'copied'          => __( 'Copied to clipboard.', 'eosite-local-image-optimizer' ),
					'cleaning'        => __( 'Scanning uploads for orphaned AVIF/WebP files…', 'eosite-local-image-optimizer' ),
					'recounting'      => __( 'Recalculating exact disk-verified statistics…', 'eosite-local-image-optimizer' ),
					'auditing'        => __( 'Auditing front-page HTML for Core Web Vitals…', 'eosite-local-image-optimizer' ),
					'foldersRun'      => __( 'Optimizing active theme and custom upload image folders…', 'eosite-local-image-optimizer' ),
					'comparing'       => __( 'Inspecting attachment variants…', 'eosite-local-image-optimizer' ),
					'blueprintErr'    => __( 'Invalid JSON blueprint payload.', 'eosite-local-image-optimizer' ),
					'blueprintSaved'  => __( 'Blueprint exported.', 'eosite-local-image-optimizer' ),
					'blueprintLoaded' => __( 'Blueprint imported.', 'eosite-local-image-optimizer' ),
					'pauseQueue'      => __( 'Pause Queue', 'eosite-local-image-optimizer' ),
					'resumeQueue'     => __( 'Resume Queue', 'eosite-local-image-optimizer' ),
					'pausedMsg'       => __( 'Paused.', 'eosite-local-image-optimizer' ),
					'resumedMsg'      => __( 'Resumed.', 'eosite-local-image-optimizer' ),
					'pauseErr'        => __( 'Error updating pause state.', 'eosite-local-image-optimizer' ),
					'originalKept'    => __( 'Original kept', 'eosite-local-image-optimizer' ),
					'savedPrefix'     => __( 'Saved', 'eosite-local-image-optimizer' ),
					'attachmentsUnit' => __( 'attachments', 'eosite-local-image-optimizer' ),
					'folderVariants'  => __( 'Plus %d theme/folder variants', 'eosite-local-image-optimizer' ),
					'pausedAfter'     => __( 'Paused after %d attachments. Click Resume Queue to continue.', 'eosite-local-image-optimizer' ),
					'batchProgress'   => __( '%1$d attachments inspected (%2$d remaining)…', 'eosite-local-image-optimizer' ),
					'estVsJpeg'       => __( 'Estimated savings vs JPEG: ~%d%%', 'eosite-local-image-optimizer' ),
					'noAttachments'   => __( 'No JPEG/PNG attachment found in the Media Library yet.', 'eosite-local-image-optimizer' ),
					'unoptimizedHint' => __( 'No AVIF or WebP variants built yet for this attachment — click "Optimize & Compare" to generate them.', 'eosite-local-image-optimizer' ),
					'originalLbl'     => __( 'Original', 'eosite-local-image-optimizer' ),
					'notBuilt'        => __( 'Not built', 'eosite-local-image-optimizer' ),
					'cwvScore'        => __( 'CWV Image Readiness Score', 'eosite-local-image-optimizer' ),
					'imagesLbl'       => __( 'Images', 'eosite-local-image-optimizer' ),
					'nextGenLbl'      => __( 'Next-Gen Ready', 'eosite-local-image-optimizer' ),
					'missingDimsLbl'  => __( 'Missing Dimensions', 'eosite-local-image-optimizer' ),
					'heroPriorityLbl' => __( 'Hero fetchpriority="high"', 'eosite-local-image-optimizer' ),
					'yesLbl'          => __( 'Yes', 'eosite-local-image-optimizer' ),
					'noLbl'           => __( 'No', 'eosite-local-image-optimizer' ),
					'setLbl'          => __( 'Set', 'eosite-local-image-optimizer' ),
					'missingLbl'      => __( 'Missing', 'eosite-local-image-optimizer' ),
					'enableHtaccess'  => __( 'Enable Uploads .htaccess Rules', 'eosite-local-image-optimizer' ),
					'disableHtaccess' => __( 'Disable Uploads .htaccess Rules', 'eosite-local-image-optimizer' ),
					'activeLbl'       => __( 'Active', 'eosite-local-image-optimizer' ),
					'inactiveLbl'     => __( 'Inactive', 'eosite-local-image-optimizer' ),
					'filesDeleted'    => __( 'files deleted', 'eosite-local-image-optimizer' ),
					'freedKb'         => __( 'KB freed', 'eosite-local-image-optimizer' ),
					'errorPrefix'     => __( 'Error:', 'eosite-local-image-optimizer' ),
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
			$actions['eosite_lio_opt'] = '<a href="' . esc_url( $opt_url ) . '">' . esc_html__( 'Optimize AVIF/WebP', 'eosite-local-image-optimizer' ) . '</a>';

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
			Eosite_Lio_Engine::optimize_attachment( $att_id, null, true );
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
		$columns['eosite_lio'] = __( 'Local Optimizer', 'eosite-local-image-optimizer' );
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
		echo '<span class="eosite-lio-col-badge">' . esc_html( $label ) . '</span>';
	}

	/**
	 * Save Studio settings safely.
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
	 * Fetch up to 20 recent JPEG/PNG attachments for the Visual Inspector quick picker.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function get_recent_attachments_for_picker() {
		$q = new WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => array( 'image/jpeg', 'image/png' ),
				'post_status'    => 'inherit',
				'posts_per_page' => 20,
				'orderby'        => 'ID',
				'order'          => 'DESC',
				'fields'         => 'ids',
			)
		);
		$list = array();
		foreach ( $q->posts as $att_id ) {
			$att_id = (int) $att_id;
			$file   = get_attached_file( $att_id );
			$label  = $file ? basename( $file ) : ( '#' . $att_id );
			$list[] = array(
				'id'    => $att_id,
				'label' => sprintf( '#%d — %s', $att_id, $label ),
			);
		}
		return $list;
	}

	/**
	 * Render Studio Admin Dashboard.
	 */
	public static function render_admin_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$notice_msg   = self::maybe_save_settings();
		$cfg          = Eosite_Lio_Engine::get_settings();
		$codecs       = Eosite_Lio_Engine::probe_codecs();
		$stats        = get_option( EOSITE_LIO_OPT_STATS, array( 'files' => 0, 'saved_bytes' => 0 ) );
		$stats        = is_array( $stats ) ? $stats : array( 'files' => 0, 'saved_bytes' => 0 );
		$folder_stats = get_option( EOSITE_LIO_OPT_FOLDERS, array( 'files' => 0, 'saved_bytes' => 0, 'scanned' => 0, 'last_run' => '' ) );
		$folder_stats = is_array( $folder_stats ) ? $folder_stats : array( 'files' => 0, 'saved_bytes' => 0, 'scanned' => 0, 'last_run' => '' );
		$saved_mb     = round( ( (int) ( $stats['saved_bytes'] ?? 0 ) ) / 1048576, 2 );
		$cursor       = get_option( EOSITE_LIO_OPT_CURSOR, array() );
		$counts       = Eosite_Lio_Engine::get_library_counts();
		$recent_imgs  = self::get_recent_attachments_for_picker();

		$cov_pct       = $counts['cov_pct'];
		$ring_dash     = round( ( $cov_pct / 100 ) * 251.3, 1 );
		$has_avif      = $codecs['imagick_avif'] || $codecs['gd_avif'];
		$has_webp      = $codecs['imagick_webp'] || $codecs['gd_webp'];
		$active_codecs = array();
		if ( $has_avif ) {
			$active_codecs[] = 'AVIF';
		}
		if ( $has_webp ) {
			$active_codecs[] = 'WebP';
		}
		$codec_summary = ! empty( $active_codecs )
			? sprintf( '%s %s', implode( ' + ', $active_codecs ), __( 'ready', 'eosite-local-image-optimizer' ) )
			: __( 'No local codec found', 'eosite-local-image-optimizer' );

		$htaccess       = Eosite_Lio_Engine::get_uploads_htaccess_status();
		$apache_txt     = Eosite_Lio_Engine::get_apache_rewrite_rules();
		$nginx_txt      = Eosite_Lio_Engine::get_nginx_rewrite_rules();
		$caddy_txt      = Eosite_Lio_Engine::get_caddy_rewrite_rules();
		$cloudflare_txt = Eosite_Lio_Engine::get_cloudflare_guidance();
		?>
		<div class="wrap eosite-lio-studio">
			<div class="eosite-lio-toast <?php echo '' !== $notice_msg ? 'is-visible' : ''; ?>" id="eosite-lio-toast" role="status" aria-live="polite"><?php echo esc_html( $notice_msg ); ?></div>

			<header class="eosite-lio-hero">
				<div class="eosite-lio-hero-copy">
					<div class="eosite-lio-meta-row">
						<span class="eosite-lio-status-dot" aria-hidden="true"></span>
						<span><?php esc_html_e( 'Local server encoding • Zero credits or API limits', 'eosite-local-image-optimizer' ); ?></span>
						<span class="eosite-lio-ver">v<?php echo esc_html( EOSITE_LIO_VERSION ); ?></span>
					</div>
					<h1><?php esc_html_e( 'EOSITE Local Image Optimizer', 'eosite-local-image-optimizer' ); ?></h1>
					<p><?php esc_html_e( 'Convert JPEG and PNG libraries locally to AVIF and WebP with content-aware PNG protection, ICC color preservation, Lightbox-safe FSE block delivery, and Core Web Vitals auditing.', 'eosite-local-image-optimizer' ); ?></p>
				</div>
				<div class="eosite-lio-hero-actions">
					<button type="button" id="eosite-lio-bulk-btn" class="eosite-lio-btn eosite-lio-btn-primary">
						<?php esc_html_e( 'Run Bulk Optimization', 'eosite-local-image-optimizer' ); ?>
					</button>
					<button type="button" id="eosite-lio-pause-btn" class="eosite-lio-btn eosite-lio-btn-ghost" data-paused="<?php echo ! empty( $cursor['paused'] ) ? '1' : '0'; ?>">
						<?php echo ! empty( $cursor['paused'] ) ? esc_html__( 'Resume Queue', 'eosite-local-image-optimizer' ) : esc_html__( 'Pause Queue', 'eosite-local-image-optimizer' ); ?>
					</button>
				</div>
			</header>

			<div class="eosite-lio-checklist" aria-label="<?php esc_attr_e( 'Optimization Readiness Checklist', 'eosite-local-image-optimizer' ); ?>">
				<div class="eosite-lio-step <?php echo ( $has_avif || $has_webp ) ? 'is-done' : ''; ?>">
					<span class="eosite-lio-step-num" aria-hidden="true">1</span>
					<div>
						<strong><?php esc_html_e( 'Local Codecs Active', 'eosite-local-image-optimizer' ); ?></strong>
						<span><?php echo esc_html( $codec_summary ); ?></span>
					</div>
				</div>
				<div class="eosite-lio-step <?php echo ( ! empty( $cfg['picture_rewrite'] ) || ! empty( $htaccess['enabled'] ) ) ? 'is-done' : ''; ?>">
					<span class="eosite-lio-step-num" aria-hidden="true">2</span>
					<div>
						<strong><?php esc_html_e( 'Front-End Delivery Mode', 'eosite-local-image-optimizer' ); ?></strong>
						<span>
							<?php
							if ( ! empty( $htaccess['enabled'] ) ) {
								esc_html_e( 'Zero-PHP uploads/.htaccess active', 'eosite-local-image-optimizer' );
							} elseif ( ! empty( $cfg['picture_rewrite'] ) ) {
								esc_html_e( 'FSE blocks, <picture> tags & LCP hints active', 'eosite-local-image-optimizer' );
							} else {
								esc_html_e( 'Configure delivery or server rules', 'eosite-local-image-optimizer' );
							}
							?>
						</span>
					</div>
				</div>
				<div class="eosite-lio-step <?php echo ( $cov_pct >= 80 || ! empty( $cfg['cron_auto_bulk'] ) ) ? 'is-done' : ''; ?>">
					<span class="eosite-lio-step-num" aria-hidden="true">3</span>
					<div>
						<strong><?php esc_html_e( 'Library Automation', 'eosite-local-image-optimizer' ); ?></strong>
						<span><?php echo ! empty( $cfg['cron_auto_bulk'] ) ? esc_html__( 'WP-Cron background queue running', 'eosite-local-image-optimizer' ) : esc_html__( 'On-upload auto conversion active', 'eosite-local-image-optimizer' ); ?></span>
					</div>
				</div>
			</div>

			<div class="eosite-lio-kpi-grid">
				<div class="eosite-lio-card eosite-lio-gauge-card">
					<svg class="eosite-lio-ring" viewBox="0 0 100 100" aria-hidden="true">
						<circle class="eosite-lio-ring-bg" cx="50" cy="50" r="40"></circle>
						<circle class="eosite-lio-ring-fg" id="eosite-lio-ring-fg" cx="50" cy="50" r="40" stroke-dasharray="<?php echo esc_attr( $ring_dash . ' 251.3' ); ?>"></circle>
					</svg>
					<div>
						<div class="eosite-lio-kpi-lbl"><?php esc_html_e( 'Library Coverage', 'eosite-local-image-optimizer' ); ?></div>
						<div class="eosite-lio-kpi-val" id="eosite-lio-cov-pct"><?php echo esc_html( (string) $cov_pct ); ?><span>%</span></div>
						<div class="eosite-lio-kpi-sub" id="eosite-lio-cov-sub"><?php echo esc_html( $counts['optimized'] . ' / ' . $counts['total'] . ' ' . __( 'attachments', 'eosite-local-image-optimizer' ) ); ?></div>
					</div>
				</div>
				<div class="eosite-lio-card">
					<div class="eosite-lio-kpi-lbl"><?php esc_html_e( 'Bandwidth Reclaimed', 'eosite-local-image-optimizer' ); ?></div>
					<div class="eosite-lio-kpi-val" id="eosite-lio-total-mb"><?php echo esc_html( (string) $saved_mb ); ?><span>&nbsp;MB</span></div>
					<div class="eosite-lio-kpi-sub"><?php esc_html_e( 'Net bytes saved vs originals', 'eosite-local-image-optimizer' ); ?></div>
				</div>
				<div class="eosite-lio-card">
					<div class="eosite-lio-kpi-lbl"><?php esc_html_e( 'Next-Gen Variants Built', 'eosite-local-image-optimizer' ); ?></div>
					<div class="eosite-lio-kpi-val" id="eosite-lio-total-files"><?php echo esc_html( number_format_i18n( (int) ( $stats['files'] ?? 0 ) ) ); ?></div>
					<div class="eosite-lio-kpi-sub" id="eosite-lio-folder-files-sub"><?php echo esc_html( sprintf( /* translators: %d: theme folder variants */ __( 'Plus %d theme/folder variants', 'eosite-local-image-optimizer' ), (int) ( $folder_stats['files'] ?? 0 ) ) ); ?></div>
				</div>
				<div class="eosite-lio-card">
					<div class="eosite-lio-kpi-lbl"><?php esc_html_e( 'Server Codecs', 'eosite-local-image-optimizer' ); ?></div>
					<div class="eosite-lio-codec-pills">
						<span class="eosite-lio-codec <?php echo $has_avif ? 'is-on' : 'is-off'; ?>">AVIF</span>
						<span class="eosite-lio-codec <?php echo $has_webp ? 'is-on' : 'is-off'; ?>">WebP</span>
						<span class="eosite-lio-codec <?php echo ! empty( $cfg['preserve_icc'] ) ? 'is-on' : 'is-off'; ?>">ICC</span>
					</div>
					<div class="eosite-lio-kpi-sub"><?php echo ( $codecs['imagick_webp'] || $codecs['imagick_avif'] ) ? esc_html__( 'Engine: Imagick', 'eosite-local-image-optimizer' ) : esc_html__( 'Engine: PHP GD', 'eosite-local-image-optimizer' ); ?></div>
				</div>
			</div>

			<div class="eosite-lio-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Optimizer Workspace Sections', 'eosite-local-image-optimizer' ); ?>">
				<button type="button" role="tab" id="eosite-tab-bulk" aria-controls="eosite-pane-bulk" aria-selected="true" tabindex="0" class="eosite-lio-tab is-active" data-tab="bulk"><?php esc_html_e( 'Bulk Queue & Folders', 'eosite-local-image-optimizer' ); ?></button>
				<button type="button" role="tab" id="eosite-tab-inspector" aria-controls="eosite-pane-inspector" aria-selected="false" tabindex="-1" class="eosite-lio-tab" data-tab="inspector"><?php esc_html_e( 'Visual Inspector & CWV Audit', 'eosite-local-image-optimizer' ); ?></button>
				<button type="button" role="tab" id="eosite-tab-settings" aria-controls="eosite-pane-settings" aria-selected="false" tabindex="-1" class="eosite-lio-tab" data-tab="settings"><?php esc_html_e( 'Compression & Delivery', 'eosite-local-image-optimizer' ); ?></button>
				<button type="button" role="tab" id="eosite-tab-delivery" aria-controls="eosite-pane-delivery" aria-selected="false" tabindex="-1" class="eosite-lio-tab" data-tab="delivery"><?php esc_html_e( 'Zero-PHP Server Rules', 'eosite-local-image-optimizer' ); ?></button>
				<button type="button" role="tab" id="eosite-tab-diagnostics" aria-controls="eosite-pane-diagnostics" aria-selected="false" tabindex="-1" class="eosite-lio-tab" data-tab="diagnostics"><?php esc_html_e( 'Diagnostics, CLI & Blueprint', 'eosite-local-image-optimizer' ); ?></button>
			</div>

			<div class="eosite-lio-tab-pane is-active" role="tabpanel" id="eosite-pane-bulk" aria-labelledby="eosite-tab-bulk" data-pane="bulk">
				<div class="eosite-lio-panel">
					<div class="eosite-lio-panel-head">
						<div>
							<strong id="eosite-lio-progress"><?php esc_html_e( 'Media Library bulk queue ready.', 'eosite-local-image-optimizer' ); ?></strong>
							<span class="eosite-lio-muted"><?php esc_html_e( 'Processes full images, intermediate WordPress/WooCommerce sizes, and unscaled originals in safe batches.', 'eosite-local-image-optimizer' ); ?></span>
						</div>
						<div class="eosite-lio-inline-controls">
							<label for="eosite-lio-bulk-mode" class="screen-reader-text"><?php esc_html_e( 'Bulk optimization mode', 'eosite-local-image-optimizer' ); ?></label>
							<select id="eosite-lio-bulk-mode">
								<option value="unoptimized"><?php esc_html_e( 'Unoptimized attachments only', 'eosite-local-image-optimizer' ); ?></option>
								<option value="force"><?php esc_html_e( 'Force re-encode all with current quality', 'eosite-local-image-optimizer' ); ?></option>
							</select>
							<span class="eosite-lio-badge" id="eosite-lio-progress-pct">0%</span>
						</div>
					</div>
					<div class="eosite-lio-progress-track"><div class="eosite-lio-progress-fill" id="eosite-lio-progress-fill"></div></div>
					<div class="eosite-lio-cron-bar">
						<label class="eosite-lio-inline-toggle">
							<input type="checkbox" id="eosite-lio-cron-toggle" <?php checked( 1, (int) $cfg['cron_auto_bulk'] ); ?>>
							<span><?php esc_html_e( 'Background WP-Cron queue (optimizes 5 unoptimized attachments every 5 minutes)', 'eosite-local-image-optimizer' ); ?></span>
						</label>
						<?php if ( ! empty( $cursor['last_run'] ) ) : ?>
							<span class="eosite-lio-muted"><?php echo esc_html( sprintf( /* translators: %s: UTC timestamp */ __( 'Last background run: %s UTC', 'eosite-local-image-optimizer' ), (string) $cursor['last_run'] ) ); ?></span>
						<?php endif; ?>
					</div>
					<div class="eosite-lio-stream" id="eosite-lio-stream" hidden></div>
				</div>

				<div class="eosite-lio-panel eosite-lio-mt">
					<div class="eosite-lio-panel-head">
						<div>
							<h2><?php esc_html_e( 'Theme & Custom Folder Optimizer', 'eosite-local-image-optimizer' ); ?></h2>
							<span class="eosite-lio-muted"><?php echo esc_html( sprintf( /* translators: %s: configured folders */ __( 'Optimizes static theme and custom upload assets (%s); theme variants are stored safely inside uploads/eosite-lio-cache/.', 'eosite-local-image-optimizer' ), (string) ( $cfg['custom_folders'] ?? 'themes' ) ) ); ?></span>
						</div>
						<div class="eosite-lio-inline-controls">
							<label class="eosite-lio-inline-toggle">
								<input type="checkbox" id="eosite-lio-folders-force">
								<span><?php esc_html_e( 'Force re-encode', 'eosite-local-image-optimizer' ); ?></span>
							</label>
							<button type="button" class="eosite-lio-btn eosite-lio-btn-secondary" id="eosite-lio-folders-btn">
								<?php esc_html_e( 'Optimize Theme & Folders', 'eosite-local-image-optimizer' ); ?>
							</button>
						</div>
					</div>
					<p class="eosite-lio-muted" id="eosite-lio-folders-status">
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: files built, 2: KB saved */
								__( 'Total theme/folder variants built: %1$d (%2$s KB reclaimed).', 'eosite-local-image-optimizer' ),
								(int) ( $folder_stats['files'] ?? 0 ),
								(string) round( ( (int) ( $folder_stats['saved_bytes'] ?? 0 ) ) / 1024, 1 )
							)
						);
						?>
					</p>
				</div>
			</div>

			<div class="eosite-lio-tab-pane" role="tabpanel" id="eosite-pane-inspector" aria-labelledby="eosite-tab-inspector" data-pane="inspector" hidden>
				<div class="eosite-lio-panel">
					<div class="eosite-lio-panel-head">
						<div>
							<h2><?php esc_html_e( 'Visual Before / After Split-Slider Inspector', 'eosite-local-image-optimizer' ); ?></h2>
							<span class="eosite-lio-muted"><?php esc_html_e( 'Drag or use Left/Right arrow keys on the divider to inspect Original vs. AVIF or WebP quality side-by-side.', 'eosite-local-image-optimizer' ); ?></span>
						</div>
						<div class="eosite-lio-inline-controls">
							<?php if ( ! empty( $recent_imgs ) ) : ?>
								<label for="eosite-lio-compare-select" class="screen-reader-text"><?php esc_html_e( 'Recent JPEG or PNG attachments', 'eosite-local-image-optimizer' ); ?></label>
								<select id="eosite-lio-compare-select">
									<option value=""><?php esc_html_e( 'Recent attachments…', 'eosite-local-image-optimizer' ); ?></option>
									<?php foreach ( $recent_imgs as $item ) : ?>
										<option value="<?php echo esc_attr( (string) $item['id'] ); ?>"><?php echo esc_html( (string) $item['label'] ); ?></option>
									<?php endforeach; ?>
								</select>
							<?php endif; ?>
							<label for="eosite-lio-compare-id" class="screen-reader-text"><?php esc_html_e( 'Attachment ID', 'eosite-local-image-optimizer' ); ?></label>
							<input type="number" id="eosite-lio-compare-id" min="1" autocomplete="off" placeholder="<?php esc_attr_e( 'ID (blank = latest)…', 'eosite-local-image-optimizer' ); ?>">
							<button type="button" class="eosite-lio-btn-sm" id="eosite-lio-compare-btn"><?php esc_html_e( 'Load Comparison', 'eosite-local-image-optimizer' ); ?></button>
							<button type="button" class="eosite-lio-btn-sm eosite-lio-btn-sm-primary" id="eosite-lio-compare-opt-btn"><?php esc_html_e( 'Optimize & Compare', 'eosite-local-image-optimizer' ); ?></button>
						</div>
					</div>

					<div class="eosite-lio-compare-meta" id="eosite-lio-compare-result"><?php esc_html_e( 'Click "Load Comparison" to inspect any attachment visually.', 'eosite-local-image-optimizer' ); ?></div>

					<div id="eosite-lio-split-wrap" class="eosite-lio-split-wrap" hidden>
						<div class="eosite-lio-split-toolbar">
							<div class="eosite-lio-format-switch" role="group" aria-label="<?php esc_attr_e( 'Comparison target format', 'eosite-local-image-optimizer' ); ?>">
								<button type="button" class="eosite-lio-btn-sm is-active" data-compare-fmt="avif" id="eosite-lio-fmt-avif">AVIF</button>
								<button type="button" class="eosite-lio-btn-sm" data-compare-fmt="webp" id="eosite-lio-fmt-webp">WebP</button>
							</div>
							<span class="eosite-lio-muted" id="eosite-lio-split-dims"></span>
						</div>

						<div class="eosite-lio-split-stage" id="eosite-lio-split-stage">
							<img id="eosite-lio-img-after" src="" alt="<?php esc_attr_e( 'Optimized next-gen variant preview', 'eosite-local-image-optimizer' ); ?>">
							<div class="eosite-lio-split-before" id="eosite-lio-split-before">
								<img id="eosite-lio-img-before" src="" alt="<?php esc_attr_e( 'Original JPEG or PNG preview', 'eosite-local-image-optimizer' ); ?>">
							</div>
							<div class="eosite-lio-split-label is-left" id="eosite-lio-lbl-before"><?php esc_html_e( 'Original', 'eosite-local-image-optimizer' ); ?></div>
							<div class="eosite-lio-split-label is-right" id="eosite-lio-lbl-after">AVIF</div>
							<div class="eosite-lio-split-handle" id="eosite-lio-split-handle" role="slider" tabindex="0" aria-label="<?php esc_attr_e( 'Before and after image divider', 'eosite-local-image-optimizer' ); ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="50">
								<span class="eosite-lio-split-grip" aria-hidden="true">&#8596;</span>
							</div>
						</div>

						<div class="eosite-lio-bars" id="eosite-lio-compare-bars"></div>
					</div>
				</div>

				<div class="eosite-lio-panel eosite-lio-mt">
					<div class="eosite-lio-panel-head">
						<div>
							<h2><?php esc_html_e( 'Core Web Vitals (LCP & CLS) Image Auditor', 'eosite-local-image-optimizer' ); ?></h2>
							<span class="eosite-lio-muted"><?php esc_html_e( 'Scans rendered front-page markup for AVIF/WebP delivery, hero fetchpriority="high", lazy-load conflicts, and missing width/height dimensions.', 'eosite-local-image-optimizer' ); ?></span>
						</div>
						<button type="button" class="eosite-lio-btn eosite-lio-btn-secondary" id="eosite-lio-audit-btn"><?php esc_html_e( 'Run Front-Page Image Audit', 'eosite-local-image-optimizer' ); ?></button>
					</div>
					<div id="eosite-lio-audit-summary" class="eosite-lio-muted"><?php esc_html_e( 'Run an audit to score your front-page Core Web Vitals image readiness.', 'eosite-local-image-optimizer' ); ?></div>
					<div id="eosite-lio-audit-table-wrap" hidden>
						<table class="eosite-lio-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Image', 'eosite-local-image-optimizer' ); ?></th>
									<th><?php esc_html_e( 'Next-Gen', 'eosite-local-image-optimizer' ); ?></th>
									<th><?php esc_html_e( 'Dimensions', 'eosite-local-image-optimizer' ); ?></th>
									<th><?php esc_html_e( 'Finding', 'eosite-local-image-optimizer' ); ?></th>
								</tr>
							</thead>
							<tbody id="eosite-lio-audit-tbody"></tbody>
						</table>
					</div>
				</div>
			</div>

			<div class="eosite-lio-tab-pane" role="tabpanel" id="eosite-pane-settings" aria-labelledby="eosite-tab-settings" data-pane="settings" hidden>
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
							<label class="eosite-lio-toggle-card"><input type="checkbox" name="auto_avif" value="1" <?php checked( 1, (int) $cfg['auto_avif'] ); ?>><div><strong><?php esc_html_e( 'Auto-Optimize AVIF on Upload', 'eosite-local-image-optimizer' ); ?></strong><span><?php esc_html_e( 'Generates .avif siblings for full image, scaled, and thumbnail sizes.', 'eosite-local-image-optimizer' ); ?></span></div></label>
							<label class="eosite-lio-toggle-card"><input type="checkbox" name="auto_webp" value="1" <?php checked( 1, (int) $cfg['auto_webp'] ); ?>><div><strong><?php esc_html_e( 'Auto-Optimize WebP on Upload', 'eosite-local-image-optimizer' ); ?></strong><span><?php esc_html_e( 'Universal next-gen fallback for older Safari and legacy clients.', 'eosite-local-image-optimizer' ); ?></span></div></label>
							<label class="eosite-lio-toggle-card"><input type="checkbox" name="smart_png_mode" value="1" <?php checked( 1, (int) ( $cfg['smart_png_mode'] ?? 1 ) ); ?>><div><strong><?php esc_html_e( 'Content-Aware Graphic PNG Boost', 'eosite-local-image-optimizer' ); ?></strong><span><?php esc_html_e( 'Automatically lifts quality on transparent/palette PNG logos and UI graphics.', 'eosite-local-image-optimizer' ); ?></span></div></label>
							<label class="eosite-lio-toggle-card"><input type="checkbox" name="preserve_icc" value="1" <?php checked( 1, (int) ( $cfg['preserve_icc'] ?? 1 ) ); ?>><div><strong><?php esc_html_e( 'Preserve ICC Color Profiles', 'eosite-local-image-optimizer' ); ?></strong><span><?php esc_html_e( 'Strips EXIF/GPS metadata while retaining Display-P3/sRGB color accuracy.', 'eosite-local-image-optimizer' ); ?></span></div></label>
							<label class="eosite-lio-toggle-card"><input type="checkbox" name="picture_rewrite" value="1" <?php checked( 1, (int) $cfg['picture_rewrite'] ); ?>><div><strong><?php esc_html_e( 'Native <picture> Delivery', 'eosite-local-image-optimizer' ); ?></strong><span><?php esc_html_e( 'Serves AVIF then WebP with responsive srcset and sizes attributes.', 'eosite-local-image-optimizer' ); ?></span></div></label>
							<label class="eosite-lio-toggle-card"><input type="checkbox" name="full_site_delivery" value="1" <?php checked( 1, (int) ( $cfg['full_site_delivery'] ?? 1 ) ); ?>><div><strong><?php esc_html_e( 'Full-Site FSE Blocks & WooCommerce', 'eosite-local-image-optimizer' ); ?></strong><span><?php esc_html_e( 'Covers Block Theme headers, featured images, and galleries while keeping Core Lightbox safe.', 'eosite-local-image-optimizer' ); ?></span></div></label>
							<label class="eosite-lio-toggle-card"><input type="checkbox" name="rewrite_css_bg" value="1" <?php checked( 1, (int) ( $cfg['rewrite_css_bg'] ?? 1 ) ); ?>><div><strong><?php esc_html_e( 'Progressive CSS image-set() Backgrounds', 'eosite-local-image-optimizer' ); ?></strong><span><?php esc_html_e( 'Upgrades inline style background-image url(...) with AVIF/WebP image-set() fallback.', 'eosite-local-image-optimizer' ); ?></span></div></label>
							<label class="eosite-lio-toggle-card"><input type="checkbox" name="lcp_priority" value="1" <?php checked( 1, (int) $cfg['lcp_priority'] ); ?>><div><strong><?php esc_html_e( 'LCP Hero fetchpriority="high"', 'eosite-local-image-optimizer' ); ?></strong><span><?php esc_html_e( 'Removes lazy-load and promotes the first above-the-fold hero image.', 'eosite-local-image-optimizer' ); ?></span></div></label>
							<label class="eosite-lio-toggle-card"><input type="checkbox" name="cls_dimensions" value="1" <?php checked( 1, (int) ( $cfg['cls_dimensions'] ?? 1 ) ); ?>><div><strong><?php esc_html_e( 'Auto CLS Dimensions & Async Decoding', 'eosite-local-image-optimizer' ); ?></strong><span><?php esc_html_e( 'Injects missing width/height attributes and decoding="async" to prevent layout shift.', 'eosite-local-image-optimizer' ); ?></span></div></label>
							<label class="eosite-lio-toggle-card"><input type="checkbox" name="cron_auto_bulk" value="1" <?php checked( 1, (int) $cfg['cron_auto_bulk'] ); ?>><div><strong><?php esc_html_e( 'Background WP-Cron Auto Queue', 'eosite-local-image-optimizer' ); ?></strong><span><?php esc_html_e( 'Automatically optimizes existing library in 5-attachment batches.', 'eosite-local-image-optimizer' ); ?></span></div></label>
							<div class="eosite-lio-toggle-card">
								<div>
									<strong><label for="eosite-lio-max-width"><?php esc_html_e( 'Max Variant Width (px, 0 = off)', 'eosite-local-image-optimizer' ); ?></label></strong>
									<input type="number" id="eosite-lio-max-width" name="max_width" min="0" max="4096" step="10" class="small-text" value="<?php echo esc_attr( (string) ( $cfg['max_width'] ?? 0 ) ); ?>">
									<span><?php esc_html_e( 'Optional downscale (800–4096). Originals are never altered.', 'eosite-local-image-optimizer' ); ?></span>
								</div>
							</div>
							<div class="eosite-lio-toggle-card">
								<div>
									<strong><label for="eosite-lio-folders"><?php esc_html_e( 'Theme & Custom Asset Folders', 'eosite-local-image-optimizer' ); ?></label></strong>
									<input type="text" id="eosite-lio-folders" name="custom_folders" class="regular-text" autocomplete="off" value="<?php echo esc_attr( (string) ( $cfg['custom_folders'] ?? 'themes' ) ); ?>" placeholder="themes, custom-assets…">
									<span><?php esc_html_e( 'Use "themes" (active theme), "themes/slug/subpath", or uploads subfolders. Theme variants are stored in uploads/eosite-lio-cache/.', 'eosite-local-image-optimizer' ); ?></span>
								</div>
							</div>
							<div class="eosite-lio-toggle-card">
								<div>
									<strong><label for="eosite-lio-skip"><?php esc_html_e( 'Skip CSS Classes', 'eosite-local-image-optimizer' ); ?></label></strong>
									<input type="text" id="eosite-lio-skip" name="skip_classes" class="regular-text" autocomplete="off" value="<?php echo esc_attr( (string) $cfg['skip_classes'] ); ?>" placeholder="no-local-opt, skip-avif, skip-webp…">
									<span><?php esc_html_e( 'Use skip-avif or skip-webp for per-format exclusions.', 'eosite-local-image-optimizer' ); ?></span>
								</div>
							</div>
						</div>
						<p><button type="submit" name="eosite_lio_save" class="eosite-lio-btn eosite-lio-btn-primary"><?php esc_html_e( 'Save Compression Settings', 'eosite-local-image-optimizer' ); ?></button></p>
					</form>
				</div>
			</div>

			<div class="eosite-lio-tab-pane" role="tabpanel" id="eosite-pane-delivery" aria-labelledby="eosite-tab-delivery" data-pane="delivery" hidden>
				<div class="eosite-lio-panel eosite-lio-mb">
					<div class="eosite-lio-panel-head">
						<div>
							<h2><?php esc_html_e( '1-Click Zero-PHP Apache / LiteSpeed Uploads Rewrite', 'eosite-local-image-optimizer' ); ?></h2>
							<span class="eosite-lio-muted"><?php esc_html_e( 'Safely inserts or removes rewrite markers in your uploads .htaccess file using WordPress insert_with_markers().', 'eosite-local-image-optimizer' ); ?></span>
						</div>
						<div class="eosite-lio-inline-controls">
							<span class="eosite-lio-codec <?php echo ! empty( $htaccess['enabled'] ) ? 'is-on' : 'is-off'; ?>" id="eosite-lio-htaccess-badge">
								<?php echo ! empty( $htaccess['enabled'] ) ? esc_html__( 'Active', 'eosite-local-image-optimizer' ) : esc_html__( 'Inactive', 'eosite-local-image-optimizer' ); ?>
							</span>
							<button type="button" class="eosite-lio-btn eosite-lio-btn-secondary" id="eosite-lio-htaccess-btn" data-enabled="<?php echo ! empty( $htaccess['enabled'] ) ? '1' : '0'; ?>" <?php disabled( empty( $htaccess['writable'] ) ); ?>>
								<?php echo ! empty( $htaccess['enabled'] ) ? esc_html__( 'Disable Uploads .htaccess Rules', 'eosite-local-image-optimizer' ) : esc_html__( 'Enable Uploads .htaccess Rules', 'eosite-local-image-optimizer' ); ?>
							</button>
						</div>
					</div>
					<p class="eosite-lio-muted" id="eosite-lio-htaccess-status">
						<?php
						echo ! empty( $htaccess['writable'] )
							? esc_html( sprintf( /* translators: %s: file path */ __( 'Target file: %s', 'eosite-local-image-optimizer' ), (string) $htaccess['path'] ) )
							: esc_html__( 'Uploads directory is not writable for automatic .htaccess updates; copy the snippet below manually.', 'eosite-local-image-optimizer' );
						?>
					</p>
				</div>

				<div class="eosite-lio-two-col">
					<div class="eosite-lio-panel">
						<div class="eosite-lio-panel-head">
							<h2><?php esc_html_e( 'Apache / LiteSpeed (.htaccess)', 'eosite-local-image-optimizer' ); ?></h2>
							<button type="button" class="eosite-lio-btn-sm eosite-lio-copy-btn" data-copy-target="eosite-lio-apache"><?php esc_html_e( 'Copy Rules', 'eosite-local-image-optimizer' ); ?></button>
						</div>
						<pre class="eosite-lio-code" id="eosite-lio-apache"><?php echo esc_html( $apache_txt ); ?></pre>
					</div>
					<div class="eosite-lio-panel">
						<div class="eosite-lio-panel-head">
							<h2><?php esc_html_e( 'Nginx Configuration', 'eosite-local-image-optimizer' ); ?></h2>
							<button type="button" class="eosite-lio-btn-sm eosite-lio-copy-btn" data-copy-target="eosite-lio-nginx"><?php esc_html_e( 'Copy Rules', 'eosite-local-image-optimizer' ); ?></button>
						</div>
						<pre class="eosite-lio-code" id="eosite-lio-nginx"><?php echo esc_html( $nginx_txt ); ?></pre>
					</div>
					<div class="eosite-lio-panel">
						<div class="eosite-lio-panel-head">
							<h2><?php esc_html_e( 'Caddy v2 Configuration', 'eosite-local-image-optimizer' ); ?></h2>
							<button type="button" class="eosite-lio-btn-sm eosite-lio-copy-btn" data-copy-target="eosite-lio-caddy"><?php esc_html_e( 'Copy Rules', 'eosite-local-image-optimizer' ); ?></button>
						</div>
						<pre class="eosite-lio-code" id="eosite-lio-caddy"><?php echo esc_html( $caddy_txt ); ?></pre>
					</div>
					<div class="eosite-lio-panel">
						<div class="eosite-lio-panel-head">
							<h2><?php esc_html_e( 'Cloudflare CDN & Edge Vary: Accept', 'eosite-local-image-optimizer' ); ?></h2>
							<button type="button" class="eosite-lio-btn-sm eosite-lio-copy-btn" data-copy-target="eosite-lio-cf"><?php esc_html_e( 'Copy Notes', 'eosite-local-image-optimizer' ); ?></button>
						</div>
						<pre class="eosite-lio-code" id="eosite-lio-cf"><?php echo esc_html( $cloudflare_txt ); ?></pre>
					</div>
				</div>
			</div>

			<div class="eosite-lio-tab-pane" role="tabpanel" id="eosite-pane-diagnostics" aria-labelledby="eosite-tab-diagnostics" data-pane="diagnostics" hidden>
				<div class="eosite-lio-two-col">
					<div class="eosite-lio-panel">
						<h2><?php esc_html_e( 'Server Codec, Site Health & WP-CLI Matrix', 'eosite-local-image-optimizer' ); ?></h2>
						<table class="eosite-lio-table">
							<tbody>
								<tr><td><strong>Imagick AVIF</strong></td><td><?php echo $codecs['imagick_avif'] ? esc_html__( 'Available', 'eosite-local-image-optimizer' ) : esc_html__( 'Unavailable', 'eosite-local-image-optimizer' ); ?></td></tr>
								<tr><td><strong>Imagick WebP</strong></td><td><?php echo $codecs['imagick_webp'] ? esc_html__( 'Available', 'eosite-local-image-optimizer' ) : esc_html__( 'Unavailable', 'eosite-local-image-optimizer' ); ?></td></tr>
								<tr><td><strong>PHP GD AVIF</strong></td><td><?php echo $codecs['gd_avif'] ? esc_html__( 'Available', 'eosite-local-image-optimizer' ) : esc_html__( 'Unavailable', 'eosite-local-image-optimizer' ); ?></td></tr>
								<tr><td><strong>PHP GD WebP</strong></td><td><?php echo $codecs['gd_webp'] ? esc_html__( 'Available', 'eosite-local-image-optimizer' ) : esc_html__( 'Unavailable', 'eosite-local-image-optimizer' ); ?></td></tr>
								<tr><td><strong><?php esc_html_e( 'WordPress Abilities API', 'eosite-local-image-optimizer' ); ?></strong></td><td><?php echo function_exists( 'wp_register_ability' ) ? esc_html__( 'Registered (4 abilities)', 'eosite-local-image-optimizer' ) : esc_html__( 'Ready (activates on WordPress 6.9+)', 'eosite-local-image-optimizer' ); ?></td></tr>
								<tr><td><strong>WP-CLI</strong></td><td><code>wp eosite-lio status</code> &bull; <code>optimize [--force]</code> &bull; <code>optimize-folders</code> &bull; <code>cleanup-orphans</code> &bull; <code>recount</code> &bull; <code>audit</code> &bull; <code>revert</code></td></tr>
							</tbody>
						</table>
					</div>
					<div class="eosite-lio-panel">
						<h2><?php esc_html_e( 'Restore Originals & Clean Next-Gen Files', 'eosite-local-image-optimizer' ); ?></h2>
						<p class="eosite-lio-muted"><?php esc_html_e( 'Recalculate stats from disk, remove orphaned .avif/.webp files whose original JPEG/PNG is missing, or delete all generated variants without altering originals.', 'eosite-local-image-optimizer' ); ?></p>
						<div class="eosite-lio-inline-controls">
							<button type="button" class="eosite-lio-btn eosite-lio-btn-secondary" id="eosite-lio-recount-btn">
								<?php esc_html_e( 'Recalculate Stats from Disk', 'eosite-local-image-optimizer' ); ?>
							</button>
							<button type="button" class="eosite-lio-btn eosite-lio-btn-secondary" id="eosite-lio-cleanup-orphans-btn">
								<?php esc_html_e( 'Cleanup Orphan Variants', 'eosite-local-image-optimizer' ); ?>
							</button>
							<button type="button" class="eosite-lio-btn eosite-lio-btn-danger" id="eosite-lio-revert-btn">
								<?php esc_html_e( 'Remove All AVIF/WebP Variants', 'eosite-local-image-optimizer' ); ?>
							</button>
						</div>
						<div class="eosite-lio-confirm-bar" id="eosite-lio-revert-confirm" hidden>
							<span><?php esc_html_e( 'Delete all generated .avif and .webp files? Originals stay untouched.', 'eosite-local-image-optimizer' ); ?></span>
							<div class="eosite-lio-inline-controls">
								<button type="button" class="eosite-lio-btn-sm eosite-lio-btn-sm-danger" id="eosite-lio-revert-yes"><?php esc_html_e( 'Confirm Variant Removal', 'eosite-local-image-optimizer' ); ?></button>
								<button type="button" class="eosite-lio-btn-sm" id="eosite-lio-revert-no"><?php esc_html_e( 'Cancel', 'eosite-local-image-optimizer' ); ?></button>
							</div>
						</div>
						<p class="eosite-lio-muted eosite-lio-mt-sm" id="eosite-lio-recount-status"></p>
						<p class="eosite-lio-muted" id="eosite-lio-orphan-status"></p>
						<p class="eosite-lio-muted" id="eosite-lio-revert-status"></p>
					</div>
				</div>
				<div class="eosite-lio-panel">
					<div class="eosite-lio-panel-head">
						<h2><?php esc_html_e( 'Settings Blueprint (JSON Export / Import)', 'eosite-local-image-optimizer' ); ?></h2>
						<button type="button" class="eosite-lio-btn-sm" id="eosite-lio-export-btn"><?php esc_html_e( 'Download Blueprint JSON', 'eosite-local-image-optimizer' ); ?></button>
					</div>
					<p class="eosite-lio-muted"><?php esc_html_e( 'Export your quality and delivery profile to JSON or paste a saved blueprint below to apply across sites.', 'eosite-local-image-optimizer' ); ?></p>
					<label for="eosite-lio-import-json" class="screen-reader-text"><?php esc_html_e( 'Blueprint JSON payload', 'eosite-local-image-optimizer' ); ?></label>
					<textarea id="eosite-lio-import-json" rows="4" spellcheck="false" placeholder="{ &quot;settings&quot;: { &quot;webp_quality&quot;: 82, &quot;avif_quality&quot;: 68 } }…"></textarea>
					<p class="eosite-lio-mt-sm">
						<button type="button" class="eosite-lio-btn eosite-lio-btn-primary" id="eosite-lio-import-btn"><?php esc_html_e( 'Import Blueprint JSON', 'eosite-local-image-optimizer' ); ?></button>
						<span class="eosite-lio-muted eosite-lio-inline-msg" id="eosite-lio-blueprint-status"></span>
					</p>
				</div>
			</div>
		</div>
		<?php
	}
}
