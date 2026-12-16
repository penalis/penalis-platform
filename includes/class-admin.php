<?php
/**
 * Penalis curation screens.
 *
 * @package Penalis_Platform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the unified Penalis Platform menu, the overview dashboard, and the
 * Penalis Writers management screen.
 */
final class Penalis_Admin {

	public const MENU_SLUG = 'penalis-platform';
	public const PAGE_SLUG = 'penalis-writers';

	private const FILTER_SENATOR = 'senator';

	public const CAP_ACCESS          = 'edit_others_posts';
	public const CAP_MANAGE_WRITERS  = 'list_users';
	public const CAP_MANAGE_SETTINGS = 'manage_options';

	/**
	 * Whether the current user may open the Penalis curation screens.
	 *
	 * Editors and administrators both have `edit_others_posts`; writers do not.
	 *
	 * @return bool
	 */
	public static function can_access() {
		return current_user_can( self::CAP_ACCESS );
	}

	/**
	 * Whether the current user may manage writer accounts.
	 *
	 * Account actions (suspend, reactivate, resend codes, legacy vouching) are
	 * administrator-only. Editors get a read-only writers screen.
	 *
	 * @return bool
	 */
	public static function can_manage_writers() {
		return current_user_can( self::CAP_MANAGE_WRITERS );
	}

	/**
	 * Whether the current user may change site-wide Penalis settings.
	 *
	 * The default profile photo is stored in a WordPress option, so changing it
	 * requires `manage_options`.
	 *
	 * @return bool
	 */
	public static function can_manage_settings() {
		return current_user_can( self::CAP_MANAGE_SETTINGS );
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 10 );
		add_action( 'admin_menu', array( __CLASS__, 'register_writers_submenu' ), 12 );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'register_dashboard_widget' ) );
		add_action( 'admin_post_penalis_account_action', array( __CLASS__, 'handle_account_action' ) );
		add_filter( 'manage_users_columns', array( __CLASS__, 'add_status_column' ) );
		add_filter( 'manage_users_custom_column', array( __CLASS__, 'render_status_column' ), 10, 3 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_styles' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_scripts' ) );
		add_action( 'admin_post_penalis_save_default_avatar', array( __CLASS__, 'save_default_avatar' ) );
	}

	/**
	 * Register the top-level Penalis Platform menu and its Ringkasan submenu.
	 *
	 * @return void
	 */
	public static function register_menu() {
		$pending_reviews = class_exists( 'Penalis_Editorial_Admin' ) ? Penalis_Editorial_Admin::pending_review_count() : 0;
		$menu_title      = self::format_menu_dot_label( 'Penalis Platform', $pending_reviews );

		add_menu_page(
			'Penalis Platform',
			$menu_title,
			self::CAP_ACCESS,
			self::MENU_SLUG,
			array( __CLASS__, 'render_overview_page' ),
			'dashicons-edit',
			26
		);

		add_submenu_page(
			self::MENU_SLUG,
			'Ringkasan — Penalis Platform',
			'Ringkasan',
			self::CAP_ACCESS,
			self::MENU_SLUG,
			array( __CLASS__, 'render_overview_page' )
		);
	}

	/**
	 * Register the Penulis Penalis submenu under Penalis Platform.
	 *
	 * Registered at priority 12 so the submenu order is:
	 * 1. Ringkasan (priority 10)
	 * 2. Review Karya Tulis (priority 11)
	 * 3. Penulis Penalis (priority 12)
	 *
	 * @return void
	 */
	public static function register_writers_submenu() {
		add_submenu_page(
			self::MENU_SLUG,
			'Penulis Penalis — Penalis Platform',
			'Penulis Penalis',
			self::CAP_ACCESS,
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Whether the current admin request belongs to a Penalis Platform screen.
	 *
	 * Checks both the `$hook` suffix and the `page` query parameter so the
	 * check stays reliable even if a plugin or translation alters menu titles.
	 *
	 * @param string $hook Current admin page hook.
	 * @return bool
	 */
	public static function is_penalis_screen( $hook = '' ) {
		$hook  = (string) $hook;
		$slugs = array(
			self::MENU_SLUG,
			self::PAGE_SLUG,
			Penalis_Editorial_Admin::PAGE_SLUG,
			Penalis_Editorial_Admin::TRASHED_PAGE_SLUG,
			Penalis_Daily_Quotes_Admin::PAGE_SLUG,
			Penalis_Settings::PAGE_SLUG,
			Penalis_Email_Log_Admin::PAGE_SLUG,
		);

		foreach ( $slugs as $slug ) {
			if ( false !== strpos( $hook, $slug ) ) {
				return true;
			}
		}

		if ( isset( $_GET['page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$page = sanitize_key( wp_unslash( $_GET['page'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( in_array( $page, $slugs, true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Enqueue the shared wp-admin stylesheet (`assets/css/admin.css`).
	 *
	 * The status pill is also used by the Users list column, so the stylesheet
	 * loads on `users.php` as well as all Penalis Platform screens.
	 *
	 * @param string $hook Current admin page.
	 * @return void
	 */
	public static function admin_styles( $hook ) {
		if ( function_exists( 'wp_add_inline_style' ) ) {
			wp_add_inline_style(
				'admin-menu',
				'#adminmenu #toplevel_page_penalis-platform .wp-menu-name{white-space:nowrap;}' .
				'#adminmenu .awaiting-mod.penalis-menu-dot{display:inline-block;width:7px;min-width:7px;height:7px;margin:0 0 0 5px;padding:0;border-radius:50%;vertical-align:middle;line-height:1;}'
			);

			if ( 'index.php' === $hook && self::can_access() ) {
				wp_add_inline_style( 'dashboard', self::dashboard_widget_css() );
			}
		}

		if ( 'users.php' !== $hook && ! self::is_penalis_screen( $hook ) ) {
			return;
		}

		self::enqueue_stylesheet();
	}

	/**
	 * Register the Penalis Platform overview widget on the main WP Dashboard.
	 *
	 * @return void
	 */
	public static function register_dashboard_widget() {
		if ( ! self::can_access() || ! function_exists( 'wp_add_dashboard_widget' ) ) {
			return;
		}

		wp_add_dashboard_widget(
			'penalis_platform_overview_widget',
			'Penalis Platform — Ringkasan Editorial',
			array( __CLASS__, 'render_dashboard_widget' )
		);
	}

	/**
	 * Scoped CSS for the Penalis Platform WP Dashboard widget.
	 *
	 * @return string
	 */
	private static function dashboard_widget_css() {
		return '.pn-dw-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;margin-bottom:14px;}' .
			'.pn-dw-kpi{display:flex;flex-direction:column;gap:2px;padding:10px 12px;border:1px solid #dcdcde;border-radius:6px;background:#f6f7f7;text-decoration:none;color:#1d2327;transition:border-color .15s,background .15s;}' .
			'.pn-dw-kpi:hover{border-color:#7c3aed;background:#faf5ff;color:#1d2327;}' .
			'.pn-dw-kpi--warn{border-color:#f59e0b;background:#fffbeb;}' .
			'.pn-dw-kpi--warn:hover{border-color:#d97706;background:#fef3c7;}' .
			'.pn-dw-kpi__label{font-size:11px;font-weight:600;color:#646970;text-transform:uppercase;letter-spacing:.02em;}' .
			'.pn-dw-kpi__val{font-size:20px;font-weight:700;line-height:1.2;color:#1d2327;}' .
			'.pn-dw-kpi--warn .pn-dw-kpi__val{color:#b45309;}' .
			'.pn-dw-kpi__sub{font-size:11px;color:#646970;}' .
			'.pn-dw-head{display:flex;align-items:center;justify-content:space-between;margin:0 0 8px;font-size:12px;font-weight:600;color:#1d2327;}' .
			'.pn-dw-list{margin:0;padding:0;list-style:none;border-top:1px solid #f0f0f1;}' .
			'.pn-dw-item{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:8px 0;border-bottom:1px solid #f0f0f1;}' .
			'.pn-dw-item:last-child{border-bottom:0;}' .
			'.pn-dw-item__main{min-width:0;display:flex;flex-direction:column;gap:2px;}' .
			'.pn-dw-item__title{font-weight:600;color:#1d2327;text-decoration:none;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}' .
			'.pn-dw-item__title:hover{color:#7c3aed;}' .
			'.pn-dw-item__meta{font-size:11.5px;color:#646970;}' .
			'.pn-dw-empty{margin:6px 0 0;padding:10px 12px;border-radius:6px;background:#f0fdf4;border:1px solid #bbf7d0;color:#166534;font-size:12.5px;}' .
			'.pn-dw-foot{display:flex;flex-wrap:wrap;gap:12px;margin-top:12px;padding-top:10px;border-top:1px solid #f0f0f1;font-size:12px;}' .
			'.pn-dw-foot a{text-decoration:none;font-weight:500;}';
	}

	/**
	 * Render the Penalis Platform overview widget on `/wp-admin/index.php`.
	 *
	 * @return void
	 */
	public static function render_dashboard_widget() {
		$user_counts    = self::status_counts();
		$article_counts = class_exists( 'Penalis_Editorial_Admin' ) ? Penalis_Editorial_Admin::state_counts() : array();
		$pending_posts  = class_exists( 'Penalis_Editorial_Admin' ) ? Penalis_Editorial_Admin::recent_pending_submissions( 5 ) : array();
		$active_quotes  = class_exists( 'Penalis_Daily_Quotes_Admin' ) ? (int) Penalis_Daily_Quotes_Admin::active_count() : 0;

		$pending_review_count       = isset( $article_counts[ Penalis_Editorial_Policy::STATE_PENDING_REVIEW ] ) ? (int) $article_counts[ Penalis_Editorial_Policy::STATE_PENDING_REVIEW ] : 0;
		$changes_requested_count    = isset( $article_counts[ Penalis_Editorial_Policy::STATE_CHANGES_REQUESTED ] ) ? (int) $article_counts[ Penalis_Editorial_Policy::STATE_CHANGES_REQUESTED ] : 0;
		$active_writer_count        = isset( $user_counts[ Penalis_Policy::STATUS_ACTIVE ] ) ? (int) $user_counts[ Penalis_Policy::STATUS_ACTIVE ] : 0;
		$pending_verification_count = isset( $user_counts[ Penalis_Policy::STATUS_PENDING_VERIFICATION ] ) ? (int) $user_counts[ Penalis_Policy::STATUS_PENDING_VERIFICATION ] : 0;

		$quotes_url = class_exists( 'Penalis_Daily_Quotes_Admin' )
			? admin_url( 'admin.php?page=' . Penalis_Daily_Quotes_Admin::PAGE_SLUG )
			: admin_url( 'admin.php?page=' . self::MENU_SLUG );
		?>
		<div class="pn-dw-grid">
			<a
				href="<?php echo esc_url( Penalis_Editorial_Admin::list_url( Penalis_Editorial_Policy::STATE_PENDING_REVIEW ) ); ?>"
				class="pn-dw-kpi <?php echo $pending_review_count > 0 ? 'pn-dw-kpi--warn' : ''; ?>"
			>
				<span class="pn-dw-kpi__label">Menunggu Review</span>
				<span class="pn-dw-kpi__val"><?php echo esc_html( number_format_i18n( $pending_review_count ) ); ?></span>
			</a>

			<a
				href="<?php echo esc_url( Penalis_Editorial_Admin::list_url( Penalis_Editorial_Policy::STATE_CHANGES_REQUESTED ) ); ?>"
				class="pn-dw-kpi"
			>
				<span class="pn-dw-kpi__label">Perlu Revisi</span>
				<span class="pn-dw-kpi__val"><?php echo esc_html( number_format_i18n( $changes_requested_count ) ); ?></span>
			</a>

			<a
				href="<?php echo esc_url( self::writers_url( array( 'status' => Penalis_Policy::STATUS_ACTIVE ) ) ); ?>"
				class="pn-dw-kpi"
			>
				<span class="pn-dw-kpi__label">Penulis Aktif</span>
				<span class="pn-dw-kpi__val"><?php echo esc_html( number_format_i18n( $active_writer_count ) ); ?></span>
				<?php if ( $pending_verification_count > 0 ) : ?>
					<span class="pn-dw-kpi__sub"><?php echo esc_html( number_format_i18n( $pending_verification_count ) ); ?> belum verifikasi</span>
				<?php endif; ?>
			</a>

			<a href="<?php echo esc_url( $quotes_url ); ?>" class="pn-dw-kpi">
				<span class="pn-dw-kpi__label">#KalimatHariIni</span>
				<span class="pn-dw-kpi__val"><?php echo esc_html( number_format_i18n( $active_quotes ) ); ?></span>
				<span class="pn-dw-kpi__sub">Aktif 24 jam</span>
			</a>
		</div>

		<p class="pn-dw-head">
			<span>Antrean Review Terbaru</span>
			<?php if ( $pending_review_count > 0 ) : ?>
				<a href="<?php echo esc_url( Penalis_Editorial_Admin::list_url() ); ?>">Lihat semua &rarr;</a>
			<?php endif; ?>
		</p>

		<?php if ( empty( $pending_posts ) ) : ?>
			<p class="pn-dw-empty">Semua karya tulis sudah direview. Tidak ada antrean saat ini.</p>
		<?php else : ?>
			<ul class="pn-dw-list">
				<?php foreach ( $pending_posts as $post ) : ?>
					<?php
					$author     = get_userdata( (int) $post->post_author );
					$submitted  = Penalis_Editorial_Workflow::get_submitted_at( $post );
					$detail_url = Penalis_Editorial_Admin::detail_url( (int) $post->ID );
					?>
					<li class="pn-dw-item">
						<div class="pn-dw-item__main">
							<a class="pn-dw-item__title" href="<?php echo esc_url( $detail_url ); ?>">
								<?php echo esc_html( '' !== $post->post_title ? $post->post_title : '(tanpa judul)' ); ?>
							</a>
							<span class="pn-dw-item__meta">
								<?php
								echo esc_html(
									sprintf(
										'%1$s · %2$s',
										$author ? $author->display_name : 'Penulis tidak ditemukan',
										$submitted > 0
											? Penalis_Datetime::format( $submitted, 'j M Y H:i' )
											: Penalis_Datetime::format_local( $post->post_modified, 'j M Y H:i' )
									)
								);
								?>
							</span>
						</div>
						<a class="button button-small" href="<?php echo esc_url( $detail_url ); ?>">Review</a>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>

		<div class="pn-dw-foot">
			<a href="<?php echo esc_url( Penalis_Editorial_Admin::list_url() ); ?>">Review Karya Tulis</a>
			<a href="<?php echo esc_url( self::writers_url() ); ?>">Penulis Penalis</a>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG ) ); ?>">Ringkasan Lengkap &rarr;</a>
		</div>
		<?php
	}

	/**
	 * Format a top-level admin menu label with a compact notification dot so longer
	 * titles (like "Penalis Platform") never wrap onto a second line.
	 *
	 * @param string $label Menu label.
	 * @param int    $count Pending count.
	 * @return string
	 */
	public static function format_menu_dot_label( $label, $count ) {
		$label = (string) $label;
		$count = (int) $count;

		if ( $count > 0 ) {
			$label .= sprintf(
				' <span class="awaiting-mod penalis-menu-dot" aria-hidden="true"></span><span class="screen-reader-text"> (%s menunggu review)</span>',
				number_format_i18n( $count )
			);
		}

		return $label;
	}

	/**
	 * Format an admin menu label with an optional WordPress count bubble.
	 *
	 * @param string $label Menu label.
	 * @param int    $count Pending count.
	 * @return string
	 */
	public static function format_menu_label( $label, $count ) {
		$label = (string) $label;
		$count = (int) $count;

		if ( $count > 0 ) {
			$label .= sprintf(
				' <span class="awaiting-mod update-plugins count-%1$d"><span class="pending-count" aria-hidden="true">%2$s</span></span>',
				$count,
				number_format_i18n( $count )
			);
		}

		return $label;
	}

	/**
	 * Resolve the asset URL and cache-busting version for a bundled relative path.
	 *
	 * @param string $rel_path Path relative to the plugin root.
	 * @return array{url:string,version:string}
	 */
	public static function resolve_asset_meta( $rel_path ) {
		$rel_path = ltrim( (string) $rel_path, '/' );
		$abs_path = defined( 'PENALIS_PLATFORM_DIR' ) ? PENALIS_PLATFORM_DIR . $rel_path : '';
		$url      = defined( 'PENALIS_PLATFORM_URL' ) ? PENALIS_PLATFORM_URL . $rel_path : '';
		$version  = ( '' !== $abs_path && file_exists( $abs_path ) )
			? (string) filemtime( $abs_path )
			: ( defined( 'PENALIS_PLATFORM_VERSION' ) ? PENALIS_PLATFORM_VERSION : '1.0.0' );

		return array(
			'url'     => $url,
			'version' => $version,
		);
	}

	/**
	 * Register and enqueue `assets/css/admin.css`.
	 *
	 * @return void
	 */
	public static function enqueue_stylesheet() {
		$asset = self::resolve_asset_meta( 'assets/css/admin.css' );

		wp_enqueue_style( 'penalis-admin', $asset['url'], array(), $asset['version'] );
	}

	/**
	 * Register and enqueue `assets/js/admin-review.js` for confirmation modals.
	 *
	 * @return void
	 */
	public static function enqueue_confirmation_script() {
		if ( ! function_exists( 'wp_enqueue_script' ) ) {
			return;
		}

		$asset = self::resolve_asset_meta( 'assets/js/admin-review.js' );

		wp_enqueue_script( 'penalis-admin-review', $asset['url'], array(), $asset['version'], true );
	}

	/**
	 * Enqueue the confirmation dialog on the writers screen.
	 *
	 * The default profile photo picker moved to Penalis → Pengaturan → Foto
	 * Profil, so the media frame is enqueued by `Penalis_Settings` instead.
	 *
	 * @param string $hook Current admin page.
	 * @return void
	 */
	public static function admin_scripts( $hook ) {
		$page      = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$is_writer = false !== strpos( (string) $hook, self::PAGE_SLUG ) || self::PAGE_SLUG === $page;

		if ( ! $is_writer || ! self::can_manage_writers() ) {
			return;
		}

		self::enqueue_confirmation_script();
	}

	/**
	 * Save the default profile photo.
	 *
	 * The success and validation redirects return to the photo panel under
	 * Penalis → Pengaturan → Akun & Pendaftaran.
	 *
	 * @return void
	 */
	public static function save_default_avatar() {
		if ( ! self::can_manage_settings() ) {
			wp_die( 'Kamu tidak memiliki izin untuk mengubah pengaturan ini.', '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'penalis_default_avatar' );

		$clear  = isset( $_POST['penalis_clear_default_avatar'] );
		$avatar = isset( $_POST['penalis_default_avatar_id'] ) ? absint( wp_unslash( $_POST['penalis_default_avatar_id'] ) ) : 0;

		if ( ! $clear && ( $avatar <= 0 || ! wp_attachment_is_image( $avatar ) ) ) {
			Penalis_Settings::redirect(
				'registration',
				'',
				array(
					'penalis_error'   => 'avatar_invalid',
					'penalis_section' => 'avatar',
				)
			);
		}

		if ( $clear ) {
			update_option( Penalis_Avatar::OPTION_DEFAULT_AVATAR_ID, '0', false );
			update_option( 'avatar_default_wp_user_avatar', '' );
			update_option( 'avatar_default', 'mystery' );
		} else {
			update_option( Penalis_Avatar::OPTION_DEFAULT_AVATAR_ID, $avatar, false );
			update_option( 'avatar_default_wp_user_avatar', $avatar );
			update_option( 'avatar_default', 'wp_user_avatar' );
		}

		Penalis_Settings::redirect( 'registration', 'avatar_saved', array( 'penalis_section' => 'avatar' ) );
	}

	/**
	 * Render the unified Penalis Platform overview page.
	 *
	 * @return void
	 */
	public static function render_overview_page() {
		if ( ! self::can_access() ) {
			wp_die( 'Kamu tidak memiliki izin untuk melihat halaman ini.', '', array( 'response' => 403 ) );
		}

		$user_counts    = self::status_counts();
		$article_counts = class_exists( 'Penalis_Editorial_Admin' ) ? Penalis_Editorial_Admin::state_counts() : array();
		$pending_posts  = class_exists( 'Penalis_Editorial_Admin' ) ? Penalis_Editorial_Admin::recent_pending_submissions( 5 ) : array();
		$recent_users   = self::recent_registered_writers( 5 );

		$pending_review_count    = isset( $article_counts[ Penalis_Editorial_Policy::STATE_PENDING_REVIEW ] ) ? (int) $article_counts[ Penalis_Editorial_Policy::STATE_PENDING_REVIEW ] : 0;
		$changes_requested_count = isset( $article_counts[ Penalis_Editorial_Policy::STATE_CHANGES_REQUESTED ] ) ? (int) $article_counts[ Penalis_Editorial_Policy::STATE_CHANGES_REQUESTED ] : 0;
		$rejected_article_count  = isset( $article_counts[ Penalis_Editorial_Policy::STATE_REJECTED ] ) ? (int) $article_counts[ Penalis_Editorial_Policy::STATE_REJECTED ] : 0;
		$published_article_count = isset( $article_counts[ Penalis_Editorial_Policy::STATE_PUBLISHED ] ) ? (int) $article_counts[ Penalis_Editorial_Policy::STATE_PUBLISHED ] : 0;

		$active_writer_count        = isset( $user_counts[ Penalis_Policy::STATUS_ACTIVE ] ) ? (int) $user_counts[ Penalis_Policy::STATUS_ACTIVE ] : 0;
		$pending_verification_count = isset( $user_counts[ Penalis_Policy::STATUS_PENDING_VERIFICATION ] ) ? (int) $user_counts[ Penalis_Policy::STATUS_PENDING_VERIFICATION ] : 0;
		$suspended_writer_count     = isset( $user_counts[ Penalis_Policy::STATUS_SUSPENDED ] ) ? (int) $user_counts[ Penalis_Policy::STATUS_SUSPENDED ] : 0;
		$legacy_writer_count        = isset( $user_counts['legacy'] ) ? (int) $user_counts['legacy'] : 0;
		?>
		<div class="wrap penalis-overview">
			<h1 class="wp-heading-inline">Penalis Platform</h1>
			<a href="<?php echo esc_url( Penalis_Editorial_Admin::list_url() ); ?>" class="page-title-action">Review Karya Tulis</a>
			<a href="<?php echo esc_url( self::writers_url() ); ?>" class="page-title-action">Penulis Penalis</a>
			<a href="<?php echo esc_url( Penalis_Dashboard::dashboard_url() ); ?>" class="page-title-action" target="_blank" rel="noopener noreferrer">Buka Dashboard &nearr;</a>
			<hr class="wp-header-end">

			<p class="penalis-intro">
				Pusat kurasi Penalis. Pantau antrean karya tulis yang menunggu review dan
				kelola akun penulis di satu tempat.
			</p>

			<div class="penalis-overview__section">
				<h2 class="penalis-overview__section-title">Antrean Karya Tulis</h2>
				<div class="penalis-overview__stats">
					<a
						href="<?php echo esc_url( Penalis_Editorial_Admin::list_url( Penalis_Editorial_Policy::STATE_PENDING_REVIEW ) ); ?>"
						class="penalis-overview__stat <?php echo $pending_review_count > 0 ? 'penalis-overview__stat--attention' : ''; ?>"
					>
						<span class="penalis-overview__stat-label">Menunggu review</span>
						<span class="penalis-overview__stat-value"><?php echo esc_html( number_format_i18n( $pending_review_count ) ); ?></span>
						<span class="penalis-overview__stat-hint">Review submit &rarr;</span>
					</a>

					<a
						href="<?php echo esc_url( Penalis_Editorial_Admin::list_url( Penalis_Editorial_Policy::STATE_CHANGES_REQUESTED ) ); ?>"
						class="penalis-overview__stat"
					>
						<span class="penalis-overview__stat-label">Perlu revisi</span>
						<span class="penalis-overview__stat-value"><?php echo esc_html( number_format_i18n( $changes_requested_count ) ); ?></span>
						<span class="penalis-overview__stat-hint">Lihat daftar &rarr;</span>
					</a>

					<a
						href="<?php echo esc_url( Penalis_Editorial_Admin::list_url( Penalis_Editorial_Policy::STATE_REJECTED ) ); ?>"
						class="penalis-overview__stat"
					>
						<span class="penalis-overview__stat-label">Ditolak</span>
						<span class="penalis-overview__stat-value"><?php echo esc_html( number_format_i18n( $rejected_article_count ) ); ?></span>
						<span class="penalis-overview__stat-hint">Lihat daftar &rarr;</span>
					</a>

					<a
						href="<?php echo esc_url( Penalis_Editorial_Admin::list_url( Penalis_Editorial_Policy::STATE_PUBLISHED ) ); ?>"
						class="penalis-overview__stat"
					>
						<span class="penalis-overview__stat-label">Terbit</span>
						<span class="penalis-overview__stat-value"><?php echo esc_html( number_format_i18n( $published_article_count ) ); ?></span>
						<span class="penalis-overview__stat-hint">Lihat karya tulis terbit &rarr;</span>
					</a>
				</div>
			</div>

			<div class="penalis-overview__section">
				<h2 class="penalis-overview__section-title">Status Akun Penulis</h2>
				<div class="penalis-overview__stats">
					<a
						href="<?php echo esc_url( self::writers_url( array( 'status' => Penalis_Policy::STATUS_ACTIVE ) ) ); ?>"
						class="penalis-overview__stat"
					>
						<span class="penalis-overview__stat-label">Penulis aktif</span>
						<span class="penalis-overview__stat-value"><?php echo esc_html( number_format_i18n( $active_writer_count ) ); ?></span>
						<span class="penalis-overview__stat-hint">Kelola penulis &rarr;</span>
					</a>

					<a
						href="<?php echo esc_url( self::writers_url( array( 'status' => Penalis_Policy::STATUS_PENDING_VERIFICATION ) ) ); ?>"
						class="penalis-overview__stat"
					>
						<span class="penalis-overview__stat-label">Menunggu verifikasi email</span>
						<span class="penalis-overview__stat-value"><?php echo esc_html( number_format_i18n( $pending_verification_count ) ); ?></span>
						<span class="penalis-overview__stat-hint">Lihat akun &rarr;</span>
					</a>

					<a
						href="<?php echo esc_url( self::writers_url( array( 'status' => Penalis_Policy::STATUS_SUSPENDED ) ) ); ?>"
						class="penalis-overview__stat"
					>
						<span class="penalis-overview__stat-label">Akun ditangguhkan</span>
						<span class="penalis-overview__stat-value"><?php echo esc_html( number_format_i18n( $suspended_writer_count ) ); ?></span>
						<span class="penalis-overview__stat-hint">Lihat akun &rarr;</span>
					</a>

					<a
						href="<?php echo esc_url( self::writers_url( array( 'status' => 'legacy' ) ) ); ?>"
						class="penalis-overview__stat"
					>
						<span class="penalis-overview__stat-label">Akun lama (belum aktif)</span>
						<span class="penalis-overview__stat-value"><?php echo esc_html( number_format_i18n( $legacy_writer_count ) ); ?></span>
						<span class="penalis-overview__stat-hint">Lihat akun lama &rarr;</span>
					</a>
				</div>
			</div>

			<?php
			$perf_cfg     = Penalis_Config::performance();
			$trend_weeks  = (int) $perf_cfg['analytics_weeks'];
			$trend_bounds = Penalis_Analytics::week_boundaries( $trend_weeks );
			$trend_series = Penalis_Analytics::weekly_submissions( $trend_weeks );
			$trend_since  = (int) $trend_bounds[0];
			$trend_rate   = Penalis_Analytics::approval_rate( $trend_since );
			$trend_ttp    = Penalis_Analytics::time_to_publish( $trend_since );
			$trend_top    = Penalis_Analytics::top_authors( $trend_since, (int) $perf_cfg['analytics_top_authors'] );
			$trend_counts = array_column( $trend_series, 'count' );
			$trend_peak   = max( 1, $trend_counts ? (int) max( $trend_counts ) : 0 );
			$trend_total  = (int) array_sum( $trend_counts );
			?>
			<div class="penalis-overview__section">
				<h2 class="penalis-overview__section-title">Tren <?php echo esc_html( (string) $trend_weeks ); ?> Minggu Terakhir</h2>

				<div class="penalis-trend">
					<div class="penalis-trend__card penalis-trend__card--chart">
						<h3 class="penalis-trend__card-title">Karya tulis disubmit per minggu</h3>

						<?php if ( 0 === $trend_total ) : ?>
							<p class="penalis-overview__empty">
								Belum ada karya tulis yang disubmit dalam <?php echo esc_html( (string) $trend_weeks ); ?> minggu terakhir.
							</p>
						<?php else : ?>
							<ul class="penalis-trend__bars">
								<?php foreach ( $trend_series as $trend_bucket ) : ?>
									<?php
									$trend_height = (int) round( ( (int) $trend_bucket['count'] / $trend_peak ) * 100 );
									?>
									<li class="penalis-trend__bar-item">
										<span class="penalis-trend__bar-value"><?php echo esc_html( number_format_i18n( (int) $trend_bucket['count'] ) ); ?></span>
										<span class="penalis-trend__bar-track">
											<span class="penalis-trend__bar <?php echo 0 === (int) $trend_bucket['count'] ? 'is-empty' : ''; ?>" style="height: <?php echo esc_attr( (string) max( 3, $trend_height ) ); ?>%"></span>
										</span>
										<span class="penalis-trend__bar-label"><?php echo esc_html( Penalis_Datetime::format( (int) $trend_bucket['start'], 'j M' ) ); ?></span>
									</li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
					</div>

					<div class="penalis-trend__card">
						<h3 class="penalis-trend__card-title">Rata-rata waktu terbit</h3>
						<?php
						$trend_duration = Penalis_Analytics::duration( $trend_ttp['median_days'] );
						$trend_decimals = ( null !== $trend_duration && floor( (float) $trend_duration['value'] ) !== (float) $trend_duration['value'] ) ? 1 : 0;
						?>
						<p class="penalis-trend__value">
							<?php if ( null === $trend_duration ) : ?>
								&mdash;
							<?php else : ?>
								<?php echo esc_html( number_format_i18n( (float) $trend_duration['value'], $trend_decimals ) ); ?>
								<span class="penalis-trend__unit"><?php echo esc_html( (string) $trend_duration['unit'] ); ?></span>
							<?php endif; ?>
						</p>
						<p class="penalis-trend__hint">
							<?php
							echo esc_html(
								0 === (int) $trend_ttp['sample']
									? 'Belum ada karya yang terbit pada rentang ini.'
									: sprintf( 'Median dari %s karya yang terbit.', number_format_i18n( (int) $trend_ttp['sample'] ) )
							);
							?>
						</p>

						<h3 class="penalis-trend__card-title penalis-trend__card-title--spaced">Tingkat persetujuan</h3>
						<p class="penalis-trend__value">
							<?php if ( null === $trend_rate['rate'] ) : ?>
								&mdash;
							<?php else : ?>
								<?php echo esc_html( number_format_i18n( (float) $trend_rate['rate'], 1 ) ); ?><span class="penalis-trend__unit">%</span>
							<?php endif; ?>
						</p>
						<p class="penalis-trend__hint">
							<?php
							echo esc_html(
								null === $trend_rate['rate']
									? 'Belum ada keputusan review pada rentang ini.'
									: sprintf(
										'%s disetujui, %s ditolak.',
										number_format_i18n( (int) $trend_rate['approved'] ),
										number_format_i18n( (int) $trend_rate['rejected'] )
									)
							);
							?>
						</p>
					</div>

					<div class="penalis-trend__card penalis-trend__card--authors">
						<h3 class="penalis-trend__card-title">Penulis teratas</h3>
						<?php if ( empty( $trend_top ) ) : ?>
							<p class="penalis-trend__hint">Belum ada karya yang terbit pada rentang ini.</p>
						<?php else : ?>
							<ol class="penalis-trend__authors">
								<?php foreach ( $trend_top as $trend_author ) : ?>
									<li class="penalis-trend__author">
										<span class="penalis-trend__author-name"><?php echo esc_html( (string) $trend_author['name'] ); ?></span>
										<span class="penalis-trend__author-count">
											<?php echo esc_html( sprintf( '%s karya', number_format_i18n( (int) $trend_author['count'] ) ) ); ?>
										</span>
									</li>
								<?php endforeach; ?>
							</ol>
						<?php endif; ?>
					</div>
				</div>

				<p class="penalis-overview__note">
					Angka dihitung dari metadata alur review. Waktu terbit diukur dari submit terakhir sampai
					persetujuan, dan tingkat persetujuan hanya membandingkan karya yang disetujui dengan yang
					ditolak pada rentang ini.
				</p>
			</div>

			<div class="penalis-overview__panels">
				<div class="penalis-overview__card">
					<div class="penalis-overview__card-header">
						<h2>Karya Tulis Menunggu Review</h2>
						<a class="penalis-overview__card-link" href="<?php echo esc_url( Penalis_Editorial_Admin::list_url() ); ?>">
							Lihat semua &rarr;
						</a>
					</div>
					<?php if ( empty( $pending_posts ) ) : ?>
						<p class="penalis-overview__empty">Tidak ada karya tulis yang menunggu review saat ini.</p>
					<?php else : ?>
						<ul class="penalis-overview__list">
							<?php foreach ( $pending_posts as $post ) : ?>
								<?php
								$author     = get_userdata( (int) $post->post_author );
								$submitted  = Penalis_Editorial_Workflow::get_submitted_at( $post );
								$cycle      = max( 1, Penalis_Editorial_Workflow::get_review_cycle( $post ) );
								$detail_url = Penalis_Editorial_Admin::detail_url( (int) $post->ID );
								?>
								<li class="penalis-overview__item">
									<div class="penalis-overview__item-main">
										<a class="penalis-overview__item-title" href="<?php echo esc_url( $detail_url ); ?>">
											<?php echo esc_html( '' !== $post->post_title ? $post->post_title : '(tanpa judul)' ); ?>
										</a>
										<span class="penalis-overview__item-meta">
											<?php
											echo esc_html(
												sprintf(
													'%1$s · Review Cycle #%2$d · %3$s',
													$author ? $author->display_name : 'Penulis tidak ditemukan',
													$cycle,
													$submitted > 0
														? Penalis_Datetime::format( $submitted, 'j M Y H:i' )
														: Penalis_Datetime::format_local( $post->post_modified, 'j M Y H:i' )
												)
											);
											?>
										</span>
									</div>
									<a class="button button-small button-primary" href="<?php echo esc_url( $detail_url ); ?>">
										Review
									</a>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>

				<div class="penalis-overview__card">
					<div class="penalis-overview__card-header">
						<h2>Penulis Terdaftar Terbaru</h2>
						<a class="penalis-overview__card-link" href="<?php echo esc_url( self::writers_url() ); ?>">
							Kelola semua penulis &rarr;
						</a>
					</div>
					<?php if ( empty( $recent_users ) ) : ?>
						<p class="penalis-overview__empty">Belum ada penulis terdaftar yang dikelola.</p>
					<?php else : ?>
						<ul class="penalis-overview__list">
							<?php foreach ( $recent_users as $user ) : ?>
								<?php
								$user_id         = (int) $user->ID;
								$user_status     = Penalis_Account_Status::get_status( $user_id );
								$instagram       = Penalis_Account_Status::get_instagram( $user_id );
								$manage_user_url = self::writers_url(
									array(
										's' => $user->user_login,
									)
								);
								?>
								<li class="penalis-overview__item">
									<div class="penalis-overview__user">
										<?php
										$avatar = function_exists( 'get_avatar' ) ? get_avatar( $user_id, 34, '', '', array( 'class' => 'penalis-overview__avatar' ) ) : '';
										if ( $avatar ) {
											echo wp_kses_post( $avatar );
										} else {
											echo '<span class="penalis-overview__avatar" aria-hidden="true"></span>';
										}
										?>
										<div class="penalis-overview__item-main">
											<a class="penalis-overview__item-title" href="<?php echo esc_url( $manage_user_url ); ?>">
												<?php echo esc_html( $user->display_name ); ?>
											</a>
											<span class="penalis-overview__item-meta">
												<?php
												$meta_parts = array(
													$user->user_login,
													$user->user_email,
												);
												if ( '' !== $instagram ) {
													$meta_parts[] = '@' . $instagram;
												}
												$meta_parts[] = Penalis_Datetime::format_gmt( $user->user_registered, Penalis_Datetime::date_format() );
												echo esc_html( implode( ' · ', $meta_parts ) );
												?>
											</span>
										</div>
									</div>
									<span class="penalis-status penalis-status--<?php echo esc_attr( '' === $user_status ? 'legacy' : $user_status ); ?>">
										<span class="penalis-status__dot" aria-hidden="true"></span>
										<?php echo esc_html( '' === $user_status ? 'Akun lama' : Penalis_Policy::status_label( $user_status ) ); ?>
									</span>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Add a status column to the Users list.
	 *
	 * @param array<string,string> $columns Columns.
	 * @return array<string,string>
	 */
	public static function add_status_column( $columns ) {
		$columns['penalis_status'] = 'Status Penalis';
		return $columns;
	}

	/**
	 * Render the status column.
	 *
	 * @param string $output      Output.
	 * @param string $column_name Column.
	 * @param int    $user_id     User ID.
	 * @return string
	 */
	public static function render_status_column( $output, $column_name, $user_id ) {
		if ( 'penalis_status' !== $column_name ) {
			return $output;
		}

		$status = Penalis_Account_Status::get_status( $user_id );

		if ( '' === $status ) {
			return '<span class="penalis-status penalis-status--legacy"><span class="penalis-status__dot" aria-hidden="true"></span>Akun lama</span>';
		}

		return sprintf(
			'<span class="penalis-status penalis-status--%1$s"><span class="penalis-status__dot" aria-hidden="true"></span>%2$s</span>',
			esc_attr( $status ),
			esc_html( Penalis_Policy::status_label( $status ) )
		);
	}

	/**
	 * Render the management page.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! self::can_access() ) {
			wp_die( 'Kamu tidak memiliki izin untuk melihat halaman ini.', '', array( 'response' => 403 ) );
		}

		$can_manage = self::can_manage_writers();
		$status     = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$paged      = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$search     = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		// An unknown filter value would silently fall back to the default query
		// while leaving no tab highlighted, so normalise it up front.
		if ( 'legacy' !== $status && self::FILTER_SENATOR !== $status && ! Penalis_Policy::is_valid_status( $status ) ) {
			$status = '';
		}

		// The legacy tab lists contributor profiles that predate this plugin.
		// They have no Penalis metadata, so they are queried by role instead.
		$is_legacy_view  = 'legacy' === $status;
		$is_senator_view = self::FILTER_SENATOR === $status;
		$senator_filter  = array(
			'meta_key'   => Penalis_Account_Status::META_SENATOR, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value' => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		);

		$per_page = 25;
		$args     = array(
			'number'  => $per_page,
			'offset'  => ( $paged - 1 ) * $per_page,
			'fields'  => 'all',
			'orderby' => 'registered',
			'order'   => 'DESC',
		);

		if ( $is_legacy_view ) {
			$args['role']       = 'contributor';
			$args['meta_query'] = self::legacy_contributor_meta_query(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		} elseif ( $is_senator_view ) {
			$args += $senator_filter;
		} elseif ( '' !== $status && Penalis_Policy::is_valid_status( $status ) ) {
			$args['meta_key']   = Penalis_Account_Status::META_STATUS; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			$args['meta_value'] = $status; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		} else {
			// "All managed" excludes legacy accounts, which intentionally have
			// no Penalis status metadata.
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'     => Penalis_Account_Status::META_STATUS,
					'compare' => 'EXISTS',
				),
			);
		}

		if ( '' !== $search ) {
			$args['search']         = '*' . $search . '*';
			$args['search_columns'] = array( 'user_login', 'user_email', 'display_name' );
		}

		$query = new WP_User_Query( $args );
		$users = $query->get_results();
		$total = (int) $query->get_total();

		$tabs = array(
			''                                          => 'Semua yang dikelola',
			Penalis_Policy::STATUS_ACTIVE               => 'Aktif',
			Penalis_Policy::STATUS_PENDING_VERIFICATION => 'Menunggu verifikasi',
			Penalis_Policy::STATUS_SUSPENDED            => 'Ditangguhkan',
			self::FILTER_SENATOR                        => 'Senator',
			'legacy'                                    => 'Akun lama (belum diaktifkan)',
		);

		$counts = self::status_counts();
		if ( $is_senator_view && '' === $search ) {
			$counts[ self::FILTER_SENATOR ] = $total;
		} else {
			$senators                       = new WP_User_Query(
				$senator_filter + array(
					'fields'      => 'ID',
					'number'      => 1,
					'count_total' => true,
				)
			);
			$counts[ self::FILTER_SENATOR ] = (int) $senators->get_total();
		}

		?>
		<div class="wrap penalis-writers">
			<h1 class="wp-heading-inline">Penulis Penalis</h1>
			<?php if ( $can_manage ) : ?>
				<a href="<?php echo esc_url( admin_url( 'users.php' ) ); ?>" class="page-title-action">Semua pengguna</a>
			<?php endif; ?>
			<hr class="wp-header-end">

			<?php if ( isset( $_GET['penalis_message'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( self::message_for( sanitize_key( wp_unslash( $_GET['penalis_message'] ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?></p></div>
			<?php endif; ?>

			<?php if ( isset( $_GET['penalis_error'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-error is-dismissible"><p><?php echo esc_html( self::message_for( sanitize_key( wp_unslash( $_GET['penalis_error'] ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?></p></div>
			<?php endif; ?>

			<?php if ( $can_manage ) : ?>
				<p class="penalis-intro">
					Kelola akun penulis komunitas Penalis di sini. Pendaftar yang telah memverifikasi alamat
					email otomatis menjadi penulis aktif; kamu dapat mengirim ulang email verifikasi,
					mengaktifkan akun kontributor lama, atau menangguhkan akun jika ditemukan pelanggaran
					atau indikasi spam.
				</p>
			<?php else : ?>
				<p class="penalis-intro">
					Lihat status akun penulis komunitas Penalis. Tindakan akun hanya dapat dilakukan administrator.
				</p>
			<?php endif; ?>

			<?php if ( self::can_manage_settings() ) : ?>
				<p class="penalis-intro">
					Foto profil bawaan situs diatur di
					<a href="<?php echo esc_url( Penalis_Settings::url( array( 'tab' => 'registration' ) ) ); ?>">Pengaturan → Akun &amp; Pendaftaran</a>.
				</p>
			<?php endif; ?>

			<ul class="subsubsub">
				<?php foreach ( $tabs as $value => $label ) : ?>
					<?php
					$tab_args   = array( 'status' => $value );
					$is_current = $status === $value;
					if ( '' !== $search ) {
						$tab_args['s'] = $search;
					}
					$tab_url = self::writers_url( $tab_args );
					?>
					<li>
						<a
							href="<?php echo esc_url( $tab_url ); ?>"
							class="<?php echo esc_attr( $is_current ? 'current' : '' ); ?>"
							<?php echo $is_current ? 'aria-current="page"' : ''; ?>
						>
							<?php echo esc_html( $label ); ?>
							<span class="count">(<?php echo esc_html( (string) ( $counts[ $value ] ?? 0 ) ); ?>)</span>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>

			<form method="get" class="penalis-toolbar">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE_SLUG ); ?>">
				<input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>">
				<label for="penalis-search" class="screen-reader-text">Cari penulis</label>
				<input
					type="search"
					id="penalis-search"
					name="s"
					value="<?php echo esc_attr( $search ); ?>"
					placeholder="Cari nama, username, atau email"
				>
				<button type="submit" class="button">Cari</button>
				<?php $clear_url = self::writers_url( array( 'status' => $status ) ); ?>
				<?php if ( '' !== $search ) : ?>
					<a class="button button-link" href="<?php echo esc_url( $clear_url ); ?>">Hapus pencarian</a>
				<?php endif; ?>
				<span class="penalis-toolbar__count">
					<?php echo esc_html( number_format_i18n( $total ) ); ?> akun
				</span>
			</form>

			<div class="penalis-table-wrap">
				<table class="wp-list-table widefat fixed striped penalis-table">
					<thead>
						<tr>
							<th scope="col" class="penalis-col-writer">Penulis</th>
							<th scope="col" class="penalis-col-email">Email</th>
							<th scope="col" class="penalis-col-instagram">Instagram</th>
							<th scope="col" class="penalis-col-status">Status</th>
							<th scope="col" class="penalis-col-date">Terdaftar</th>
							<th scope="col" class="penalis-col-actions"><?php echo esc_html( $can_manage ? 'Tindakan' : 'Riwayat' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php if ( empty( $users ) ) : ?>
						<tr>
							<td colspan="6">
								<div class="penalis-empty__inner">
									<p class="penalis-empty__title">
										<?php echo '' !== $search ? 'Tidak ada akun yang cocok' : 'Belum ada akun di tampilan ini'; ?>
									</p>
									<p class="penalis-empty__text">
										<?php if ( '' !== $search ) : ?>
											Coba kata kunci lain, atau <a href="<?php echo esc_url( $clear_url ); ?>">hapus pencarian</a>.
										<?php elseif ( $is_legacy_view ) : ?>
											Semua akun kontributor lama sudah diaktifkan.
										<?php else : ?>
											Pilih tab lain untuk melihat akun dengan status berbeda.
										<?php endif; ?>
									</p>
								</div>
							</td>
						</tr>
					<?php else : ?>
						<?php foreach ( $users as $user ) : ?>
							<?php
							$user_id          = (int) $user->ID;
							$user_status      = Penalis_Account_Status::get_status( $user_id );
							$access           = Penalis_Account_Status::is_access_enabled( $user_id );
							$instagram        = Penalis_Account_Status::get_instagram( $user_id );
							$is_senator       = Penalis_Account_Status::is_senator( $user_id );
							$can_mark_senator = ! $is_senator && Penalis_Policy::can_mark_senator( (array) $user->roles, $user_status );
							$can_suspend      = Penalis_Policy::can_transition( $user_status, Penalis_Policy::STATUS_SUSPENDED );
							$can_reactivate   = Penalis_Policy::can_transition( $user_status, Penalis_Policy::STATUS_ACTIVE );
							$needs_password   = Penalis_Account_Status::needs_password( $user_id );
							$mail_failed      = Penalis_Account_Status::has_recent_email_failure( $user_id );
							$is_protected     = user_can( $user, 'manage_options' );
							$senator_context  = array(
								'status' => $status,
								's'      => $search,
								'paged'  => $paged,
							);
							?>
							<tr>
								<td>
									<div class="penalis-writer">
										<?php
										// get_avatar() returns false when avatars are
										// disabled site-wide; keep the row aligned anyway.
										$avatar = get_avatar( $user_id, 36, '', '', array( 'class' => 'penalis-writer__avatar' ) );
										if ( $avatar ) {
											echo wp_kses_post( $avatar );
										} else {
											echo '<span class="penalis-writer__avatar" aria-hidden="true"></span>';
										}
										?>
										<div>
											<strong class="penalis-writer__name">
												<a
													href="<?php echo esc_url( get_author_posts_url( $user_id ) ); ?>"
													target="_blank"
													rel="noopener noreferrer"
												>
													<?php echo esc_html( $user->display_name ); ?>
												</a>
											</strong>
											<span class="penalis-writer__login"><?php echo esc_html( $user->user_login ); ?></span>
										</div>
									</div>
								</td>
								<td>
									<a href="<?php echo esc_url( 'mailto:' . $user->user_email ); ?>"><?php echo esc_html( $user->user_email ); ?></a>
								</td>
								<td>
									<?php if ( '' !== $instagram ) : ?>
										<a
											class="penalis-writer__instagram"
											href="<?php echo esc_url( Penalis_Account_Status::instagram_url( $instagram ) ); ?>"
											target="_blank"
											rel="noopener noreferrer"
										>
											@<?php echo esc_html( $instagram ); ?>
										</a>
									<?php else : ?>
										<span class="penalis-muted">&mdash;</span>
									<?php endif; ?>
								</td>
								<td>
									<span class="penalis-status penalis-status--<?php echo esc_attr( '' === $user_status ? 'legacy' : $user_status ); ?>">
										<span class="penalis-status__dot" aria-hidden="true"></span>
										<?php echo esc_html( '' === $user_status ? 'Akun lama' : Penalis_Policy::status_label( $user_status ) ); ?>
									</span>
									<?php if ( $access || $needs_password || $mail_failed || $is_senator ) : ?>
										<div class="penalis-flags">
											<?php if ( $is_senator ) : ?>
												<span class="penalis-flag penalis-flag--senator">Senator Penalis</span>
											<?php endif; ?>
											<?php if ( $access ) : ?>
												<span class="penalis-flag penalis-flag--ok">Akses dashboard aktif</span>
											<?php endif; ?>
											<?php if ( $needs_password ) : ?>
												<span class="penalis-flag">Belum punya password</span>
											<?php endif; ?>
											<?php if ( $mail_failed ) : ?>
												<span class="penalis-flag penalis-flag--warn">Email terakhir gagal</span>
											<?php endif; ?>
										</div>
									<?php endif; ?>
								</td>
								<td>
									<span class="penalis-date"><?php echo esc_html( Penalis_Datetime::format_gmt( $user->user_registered, Penalis_Datetime::date_format() ) ); ?></span>
									<span class="penalis-muted"><?php echo esc_html( Penalis_Datetime::format_gmt( $user->user_registered, Penalis_Datetime::time_format() ) ); ?></span>
								</td>
								<td>
									<?php if ( ! $can_manage ) : ?>
										<p class="penalis-hint">Read-only mode. Tindakan akun hanya dapat dilakukan administrator.</p>
									<?php elseif ( $is_protected ) : ?>
										<p class="penalis-hint">Akun administrator tidak dapat diubah dari layar ini.</p>
									<?php else : ?>
										<div class="penalis-actions">
											<?php if ( $is_legacy_view ) : ?>
												<?php self::action_button( $user_id, 'legacy_send_activation', 'Kirim kode aktivasi' ); ?>
												<?php self::action_button( $user_id, 'legacy_vouch', 'Aktifkan langsung', false, true ); ?>
											<?php endif; ?>

											<?php if ( Penalis_Policy::STATUS_PENDING_VERIFICATION === $user_status ) : ?>
												<?php self::action_button( $user_id, 'resend_verification', 'Kirim ulang kode verifikasi' ); ?>
											<?php endif; ?>

											<?php if ( $can_reactivate && Penalis_Policy::STATUS_SUSPENDED === $user_status ) : ?>
												<?php self::action_button( $user_id, 'reactivate', 'Aktifkan kembali', false, true ); ?>
											<?php endif; ?>

											<?php if ( $is_senator ) : ?>
												<?php self::action_button( $user_id, 'unmark_senator', 'Hapus tanda Senator', false, false, $senator_context ); ?>
											<?php elseif ( $can_mark_senator ) : ?>
												<?php self::action_button( $user_id, 'mark_senator', 'Tandai sebagai Senator', false, false, $senator_context ); ?>
											<?php endif; ?>

											<?php if ( $can_suspend ) : ?>
												<?php self::action_button( $user_id, 'suspend', 'Tangguhkan', true ); ?>
											<?php endif; ?>
										</div>

										<?php if ( $is_legacy_view ) : ?>
											<p class="penalis-hint">
												Akun lama belum punya password. &ldquo;Aktifkan langsung&rdquo; melewati
												verifikasi email, mengaktifkan akun penulis, dan mengirim link atur password.
											</p>
										<?php endif; ?>
									<?php endif; ?>

									<?php
									$log = Penalis_Account_Status::get_log( $user_id );
									if ( ! empty( $log ) ) :
										$entries = array_slice( array_reverse( $log ), 0, 3 );
										?>
										<details class="penalis-history">
											<summary>Riwayat (<?php echo esc_html( (string) count( $log ) ); ?>)</summary>
											<ul class="penalis-history__list">
												<?php foreach ( $entries as $entry ) : ?>
													<li class="penalis-history__item">
														<span class="penalis-history__time"><?php echo esc_html( Penalis_Datetime::format( (int) $entry['time'], 'j M Y H:i' ) ); ?></span>
														<span class="penalis-history__flow">
															<?php
															echo esc_html(
																sprintf(
																	'%1$s → %2$s',
																	self::status_short_label( (string) $entry['from'] ),
																	self::status_short_label( (string) $entry['to'] )
																)
															);
															?>
														</span>
														<span class="penalis-history__reason"><?php echo esc_html( self::reason_label( (string) $entry['reason'] ) ); ?></span>
													</li>
												<?php endforeach; ?>
											</ul>
										</details>
									<?php endif; ?>

									<?php if ( $can_manage && is_email( $user->user_email ) ) : ?>
										<p class="penalis-writer__log-link">
											<a href="<?php echo esc_url( Penalis_Email_Log_Admin::recipient_url( $user->user_email ) ); ?>">
												Log Email &rarr;
											</a>
										</p>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
				</table>
			</div>

			<?php
			$pagination_base = add_query_arg(
				array_filter(
					array(
						'page'   => self::PAGE_SLUG,
						'status' => $status,
						's'      => $search,
					),
					static fn( $value ) => '' !== $value
				),
				admin_url( 'admin.php' )
			);
			self::render_pagination( $total, $per_page, $paged, $pagination_base );
			?>

			<?php
			if ( $can_manage ) {
				self::render_confirm_modal(
					'penalis-writer-confirm',
					'Konfirmasi Tindakan Akun',
					'Akun penulis:',
					'penalis-writer-confirm-account',
					'penalis-writer-confirm-account-text'
				);
			}
			?>
		</div>
		<?php
	}

	/**
	 * Render a shared accessible confirmation modal dialog for wp-admin actions.
	 *
	 * @param string $prefix          ID and data-attribute prefix (`penalis-confirm` or `penalis-writer-confirm`).
	 * @param string $title           Default modal heading.
	 * @param string $context_label   Label for the context summary box.
	 * @param string $context_box_id  DOM ID for the context summary wrapper.
	 * @param string $context_text_id DOM ID for the context summary text container.
	 * @return void
	 */
	public static function render_confirm_modal( $prefix, $title, $context_label, $context_box_id, $context_text_id ) {
		$modal_id   = $prefix . '-modal';
		$close_attr = 'data-' . $prefix . '-close';
		$badge_id   = $prefix . '-badge';
		$title_id   = $prefix . '-title';
		$desc_id    = $prefix . '-desc';
		$cancel_id  = $prefix . '-cancel';
		$submit_id  = $prefix . '-submit';
		?>
		<div id="<?php echo esc_attr( $modal_id ); ?>" class="penalis-confirm-modal" hidden>
			<div class="penalis-confirm-modal__backdrop" <?php echo esc_attr( $close_attr ); ?>></div>
			<div
				class="penalis-confirm-modal__dialog"
				role="dialog"
				aria-modal="true"
				aria-labelledby="<?php echo esc_attr( $title_id ); ?>"
				aria-describedby="<?php echo esc_attr( $desc_id ); ?>"
			>
				<div class="penalis-confirm-modal__head">
					<span id="<?php echo esc_attr( $badge_id ); ?>" class="penalis-badge">Konfirmasi</span>
					<h4 id="<?php echo esc_attr( $title_id ); ?>" class="penalis-confirm-modal__title"><?php echo esc_html( $title ); ?></h4>
				</div>
				<p id="<?php echo esc_attr( $desc_id ); ?>" class="penalis-confirm-modal__desc"></p>
				<div id="<?php echo esc_attr( $context_box_id ); ?>" class="penalis-confirm-modal__feedback">
					<span class="penalis-confirm-modal__feedback-label"><?php echo esc_html( $context_label ); ?></span>
					<div id="<?php echo esc_attr( $context_text_id ); ?>" class="penalis-confirm-modal__feedback-text"></div>
				</div>
				<div class="penalis-confirm-modal__actions">
					<button type="button" id="<?php echo esc_attr( $cancel_id ); ?>" class="button">
						Batal
					</button>
					<button type="button" id="<?php echo esc_attr( $submit_id ); ?>" class="button button-primary">
						Ya, Lanjutkan
					</button>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Count accounts per status for the filter tabs.
	 *
	 * Six small queries on an admin screen is cheaper than loading every user
	 * just to count them, and the numbers stay correct without a cache.
	 *
	 * @return array<string,int>
	 */
	private static function status_counts() {
		$counts = array( '' => 0 );

		foreach ( Penalis_Policy::statuses() as $status ) {
			$counts[ $status ] = Penalis_Account_Status::count_by_status( $status );
			$counts['']       += $counts[ $status ];
		}

		$legacy = new WP_User_Query(
			array(
				'fields'      => 'ID',
				'number'      => 1,
				'count_total' => true,
				'role'        => 'contributor',
				'meta_query'  => self::legacy_contributor_meta_query(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			)
		);

		$counts['legacy'] = (int) $legacy->get_total();

		return $counts;
	}

	/**
	 * Build the user meta query matching unmanaged pre-plugin contributor accounts.
	 *
	 * @return array<int|string,mixed>
	 */
	private static function legacy_contributor_meta_query() {
		return array(
			'relation' => 'AND',
			array(
				'key'     => Penalis_Account_Status::META_STATUS,
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => Penalis_Account_Status::META_ACCESS,
				'compare' => 'NOT EXISTS',
			),
		);
	}

	/**
	 * Short status label for the audit log.
	 *
	 * The full labels are written for writers; the log needs something that fits
	 * on one line.
	 *
	 * @param string $status Status value.
	 * @return string
	 */
	private static function status_short_label( $status ) {
		$labels = array(
			''                                          => 'Baru',
			Penalis_Policy::STATUS_PENDING_VERIFICATION => 'Menunggu verifikasi',
			Penalis_Policy::STATUS_ACTIVE               => 'Aktif',
			Penalis_Policy::STATUS_SUSPENDED            => 'Ditangguhkan',
		);

		return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
	}

	/**
	 * Human label for an audit log reason code.
	 *
	 * @param string $reason Reason code.
	 * @return string
	 */
	private static function reason_label( $reason ) {
		$labels = array(
			'registration'          => 'Pendaftaran mandiri',
			'email_verified'        => 'Email diverifikasi',
			'legacy_self_activated' => 'Aktivasi mandiri akun kontributor',
			'legacy_converted'      => 'Konversi akun kontributor',
			'admin_vouched'         => 'Diaktifkan langsung oleh Senator',
			'admin_reactivated'     => 'Diaktifkan kembali oleh Senator',
			'admin_suspended'       => 'Ditangguhkan oleh Senator',
		);

		return isset( $labels[ $reason ] ) ? $labels[ $reason ] : ( '' === $reason ? 'Tanpa keterangan' : $reason );
	}

	/**
	 * Render a nonce-protected action button.
	 *
	 * @param int                 $user_id User ID.
	 * @param string              $action  Action.
	 * @param string              $label   Label.
	 * @param bool                $danger  Whether the action is destructive.
	 * @param bool                $primary Whether the action is the recommended next step.
	 * @param array<string,mixed> $context Optional filter/pagination state to preserve on redirect.
	 * @return void
	 */
	private static function action_button( $user_id, $action, $label, $danger = false, $primary = false, $context = array() ) {
		$classes = 'button';

		if ( $danger ) {
			$classes .= ' penalis-button--danger';
		} elseif ( $primary ) {
			$classes .= ' button-primary';
		} else {
			$classes .= ' button-secondary';
		}

		$user         = get_userdata( (int) $user_id );
		$display_name = $user ? (string) $user->display_name : '';
		$user_login   = $user ? (string) $user->user_login : '';
		$user_email   = $user ? (string) $user->user_email : '';
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="penalis_account_action">
			<input type="hidden" name="user_id" value="<?php echo esc_attr( (string) $user_id ); ?>">
			<input type="hidden" name="penalis_action" value="<?php echo esc_attr( $action ); ?>">
			<?php if ( ! empty( $context['status'] ) ) : ?>
				<input type="hidden" name="redirect_status" value="<?php echo esc_attr( (string) $context['status'] ); ?>">
			<?php endif; ?>
			<?php if ( isset( $context['s'] ) && '' !== $context['s'] ) : ?>
				<input type="hidden" name="redirect_s" value="<?php echo esc_attr( (string) $context['s'] ); ?>">
			<?php endif; ?>
			<?php if ( ! empty( $context['paged'] ) && (int) $context['paged'] > 1 ) : ?>
				<input type="hidden" name="redirect_paged" value="<?php echo esc_attr( (string) (int) $context['paged'] ); ?>">
			<?php endif; ?>
			<?php wp_nonce_field( 'penalis_account_' . $action . '_' . $user_id ); ?>
			<button
				type="submit"
				class="<?php echo esc_attr( $classes ); ?>"
				data-penalis-writer-action="<?php echo esc_attr( $action ); ?>"
				data-penalis-writer-name="<?php echo esc_attr( $display_name ); ?>"
				data-penalis-writer-login="<?php echo esc_attr( $user_login ); ?>"
				data-penalis-writer-email="<?php echo esc_attr( $user_email ); ?>"
			>
				<?php echo esc_html( $label ); ?>
			</button>
		</form>
		<?php
	}

	/**
	 * Render standard WordPress admin pagination bar.
	 *
	 * Matches the visual design of WP_List_Table pagination with total item count,
	 * navigation chevrons, and current/total page indicator.
	 *
	 * @param int    $total    Total number of items.
	 * @param int    $per_page Number of items per page.
	 * @param int    $paged    Current page number.
	 * @param string $base_url Optional base URL for pagination links.
	 * @return void
	 */
	public static function render_pagination( $total, $per_page, $paged, $base_url = '' ) {
		$total    = max( 0, (int) $total );
		$per_page = max( 1, (int) $per_page );
		$pages    = (int) ceil( $total / $per_page );

		if ( $pages <= 1 && $total <= 0 ) {
			return;
		}

		$paged = max( 1, min( $pages > 0 ? $pages : 1, (int) $paged ) );

		$first_url = self::get_page_link_url( 1, $base_url );
		$prev_url  = self::get_page_link_url( max( 1, $paged - 1 ), $base_url );
		$next_url  = self::get_page_link_url( min( $pages, $paged + 1 ), $base_url );
		$last_url  = self::get_page_link_url( $pages, $base_url );

		?>
		<div class="tablenav bottom">
			<div class="tablenav-pages<?php echo $pages <= 1 ? ' one-page' : ''; ?>">
				<span class="displaying-num">
					<?php echo esc_html( sprintf( '%s item', number_format_i18n( $total ) ) ); ?>
				</span>
				<?php if ( $pages > 1 ) : ?>
					<span class="pagination-links">
						<?php if ( $paged <= 1 ) : ?>
							<span class="tablenav-pages-navspan button disabled" aria-hidden="true">&laquo;</span>
							<span class="tablenav-pages-navspan button disabled" aria-hidden="true">&lsaquo;</span>
						<?php else : ?>
							<a class="first-page button" href="<?php echo esc_url( $first_url ); ?>">
								<span class="screen-reader-text">Halaman pertama</span>
								<span aria-hidden="true">&laquo;</span>
							</a>
							<a class="prev-page button" href="<?php echo esc_url( $prev_url ); ?>">
								<span class="screen-reader-text">Halaman sebelumnya</span>
								<span aria-hidden="true">&lsaquo;</span>
							</a>
						<?php endif; ?>

						<span class="paging-input">
							<span class="tablenav-paging-text">
								<span class="current-page"><?php echo esc_html( (string) $paged ); ?></span>
								dari
								<span class="total-pages"><?php echo esc_html( (string) $pages ); ?></span>
							</span>
						</span>

						<?php if ( $paged >= $pages ) : ?>
							<span class="tablenav-pages-navspan button disabled" aria-hidden="true">&rsaquo;</span>
							<span class="tablenav-pages-navspan button disabled" aria-hidden="true">&raquo;</span>
						<?php else : ?>
							<a class="next-page button" href="<?php echo esc_url( $next_url ); ?>">
								<span class="screen-reader-text">Halaman berikutnya</span>
								<span aria-hidden="true">&rsaquo;</span>
							</a>
							<a class="last-page button" href="<?php echo esc_url( $last_url ); ?>">
								<span class="screen-reader-text">Halaman terakhir</span>
								<span aria-hidden="true">&raquo;</span>
							</a>
						<?php endif; ?>
					</span>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Build URL for a specific page in pagination.
	 *
	 * @param int    $page_num Target page number.
	 * @param string $base_url Optional base URL.
	 * @return string
	 */
	public static function get_page_link_url( $page_num, $base_url = '' ) {
		$page_num = max( 1, (int) $page_num );

		if ( '' !== $base_url ) {
			return 1 === $page_num
				? remove_query_arg( 'paged', $base_url )
				: add_query_arg( 'paged', $page_num, $base_url );
		}

		return 1 === $page_num
			? remove_query_arg( 'paged' )
			: add_query_arg( 'paged', $page_num );
	}

	/**
	 * Handle administrator actions.
	 *
	 * @return void
	 */
	public static function handle_account_action() {
		if ( ! self::can_manage_writers() ) {
			wp_die( 'Kamu tidak memiliki izin untuk melakukan tindakan ini.', '', array( 'response' => 403 ) );
		}

		$user_id = isset( $_POST['user_id'] ) ? (int) $_POST['user_id'] : 0;
		$action  = isset( $_POST['penalis_action'] ) ? sanitize_key( wp_unslash( $_POST['penalis_action'] ) ) : '';

		check_admin_referer( 'penalis_account_' . $action . '_' . $user_id );

		if ( $user_id <= 0 ) {
			self::redirect( 'invalid_user' );
		}

		$allowed_actions = array(
			'suspend',
			'reactivate',
			'resend_verification',
			'legacy_send_activation',
			'legacy_vouch',
			'mark_senator',
			'unmark_senator',
		);
		if ( ! in_array( $action, $allowed_actions, true ) ) {
			self::redirect( 'invalid_action' );
		}

		$user = get_userdata( $user_id );
		if ( ! $user ) {
			self::redirect( 'invalid_user' );
		}

		// Never allow an administrator to be suspended here.
		if ( user_can( $user, 'manage_options' ) ) {
			self::redirect( 'protected_account' );
		}

		$actor = get_current_user_id();

		switch ( $action ) {
			case 'reactivate':
				$result = Penalis_Account_Status::transition( $user_id, Penalis_Policy::STATUS_ACTIVE, 'admin_reactivated', $actor );
				break;

			case 'suspend':
				$result = Penalis_Account_Status::transition( $user_id, Penalis_Policy::STATUS_SUSPENDED, 'admin_suspended', $actor );
				break;

			case 'resend_verification':
				$result = self::resend_verification( $user_id );
				break;

			case 'legacy_send_activation':
				$result = self::legacy_send_activation( $user_id );
				break;

			case 'legacy_vouch':
				$result = Penalis_Account_Status::convert_legacy(
					$user_id,
					Penalis_Policy::STATUS_ACTIVE,
					'admin_vouched',
					$actor,
					true
				);

				// The account still has no password. Send a reset link so the
				// owner can set one; without it they could not sign in at all.
				if ( ! is_wp_error( $result ) ) {
					$key = get_password_reset_key( $user );
					if ( ! is_wp_error( $key ) ) {
						Penalis_Emails::send_password_reset( $user_id, $key );
					}
				}
				break;

			case 'mark_senator':
				$current_status = Penalis_Account_Status::get_status( $user_id );
				if ( ! Penalis_Policy::can_mark_senator( (array) $user->roles, $current_status ) ) {
					$result = new WP_Error(
						'penalis_invalid_senator_target',
						'Hanya akun penulis aktif atau akun lama yang dapat ditandai sebagai Senator.',
						array( 'status' => 409 )
					);
				} else {
					Penalis_Account_Status::set_senator( $user_id, true );
					$result = true;
				}
				break;

			case 'unmark_senator':
				Penalis_Account_Status::set_senator( $user_id, false );
				$result = true;
				break;

			default:
				$result = new WP_Error( 'penalis_invalid_action', 'Tindakan tidak valid.', array( 'status' => 400 ) );
		}

		$redirect_args = array();
		if ( in_array( $action, array( 'mark_senator', 'unmark_senator' ), true ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce already verified above via check_admin_referer().
			$redirect_status = isset( $_POST['redirect_status'] ) ? sanitize_key( wp_unslash( $_POST['redirect_status'] ) ) : '';
			if ( 'legacy' === $redirect_status || self::FILTER_SENATOR === $redirect_status || Penalis_Policy::is_valid_status( $redirect_status ) ) {
				$redirect_args['status'] = $redirect_status;
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce already verified above via check_admin_referer().
			$redirect_search = isset( $_POST['redirect_s'] ) ? sanitize_text_field( wp_unslash( $_POST['redirect_s'] ) ) : '';
			if ( '' !== $redirect_search ) {
				$redirect_args['s'] = $redirect_search;
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce already verified above via check_admin_referer().
			$redirect_paged = isset( $_POST['redirect_paged'] ) ? (int) $_POST['redirect_paged'] : 0;
			// Removing a result may empty the current page of the Senator list.
			if ( $redirect_paged > 1 && ! ( self::FILTER_SENATOR === $redirect_status && 'unmark_senator' === $action ) ) {
				$redirect_args['paged'] = $redirect_paged;
			}
		}

		if ( is_wp_error( $result ) ) {
			self::redirect( 'error', $result->get_error_code(), $redirect_args );
		}

		$new_status = Penalis_Account_Status::get_status( $user_id );

		if ( in_array( $action, array( 'reactivate', 'suspend' ), true ) ) {
			Penalis_Emails::send_status_notification( $user_id, $new_status );
		}

		$success_key = 'done';
		if ( 'mark_senator' === $action ) {
			$success_key = 'senator_marked';
		} elseif ( 'unmark_senator' === $action ) {
			$success_key = 'senator_unmarked';
		}

		self::redirect( 'success', $success_key, $redirect_args );
	}

	/**
	 * Send an activation code for a legacy account.
	 *
	 * @param int $user_id User ID.
	 * @return true|WP_Error
	 */
	private static function legacy_send_activation( $user_id ) {
		if ( ! Penalis_Account_Status::is_legacy_account( $user_id ) ) {
			return new WP_Error( 'penalis_not_legacy', 'Akun ini bukan akun kontributor lama.', array( 'status' => 409 ) );
		}

		$user = get_userdata( $user_id );

		if ( ! $user ) {
			return new WP_Error( 'penalis_user_not_found', 'Akun tidak ditemukan.', array( 'status' => 404 ) );
		}

		Penalis_Otp::unlock( $user_id );
		$challenge = Penalis_Otp::issue( 'legacy', $user_id, $user->user_email, false );

		if ( is_wp_error( $challenge ) ) {
			return $challenge;
		}

		return true;
	}

	/**
	 * Resend a verification email for an administrator.
	 *
	 * @param int $user_id User ID.
	 * @return true|WP_Error
	 */
	private static function resend_verification( $user_id ) {
		$status = Penalis_Account_Status::get_status( $user_id );

		if ( Penalis_Policy::STATUS_PENDING_VERIFICATION !== $status ) {
			return new WP_Error( 'penalis_invalid_transition', 'Akun ini tidak sedang menunggu verifikasi.', array( 'status' => 409 ) );
		}

		$user = get_userdata( $user_id );

		if ( ! $user ) {
			return new WP_Error( 'penalis_user_not_found', 'Akun tidak ditemukan.', array( 'status' => 404 ) );
		}

		Penalis_Otp::unlock( $user_id );
		$challenge = Penalis_Otp::issue( 'registration', $user_id, $user->user_email, false );

		if ( is_wp_error( $challenge ) ) {
			return $challenge;
		}

		return true;
	}

	/**
	 * Redirect back to the management page.
	 *
	 * @param string              $type       Message type.
	 * @param string              $value      Message key.
	 * @param array<string,mixed> $extra_args Optional query arguments to preserve.
	 * @return void
	 */
	private static function redirect( $type, $value = '1', $extra_args = array() ) {
		$args = is_array( $extra_args ) ? $extra_args : array();

		if ( 'success' === $type ) {
			$args['penalis_message'] = $value;
		} else {
			$args['penalis_error'] = $value;
		}

		wp_safe_redirect( self::writers_url( $args ) );
		exit;
	}

	/**
	 * Map message keys to human text.
	 *
	 * @param string $key Message key.
	 * @return string
	 */
	private static function message_for( $key ) {
		$messages = array(
			'done'                           => 'Status akun telah diperbarui.',
			'senator_marked'                 => 'Akun telah ditandai sebagai Senator Penalis.',
			'senator_unmarked'               => 'Tanda Senator telah dihapus dari akun ini.',
			'error'                          => 'Status akun tidak dapat diperbarui.',
			'invalid_user'                   => 'Akun yang dipilih tidak ditemukan.',
			'invalid_action'                 => 'Tindakan tersebut tidak diizinkan.',
			'protected_account'              => 'Akun administrator tidak dapat diubah di sini.',
			'penalis_invalid_transition'     => 'Perubahan status tersebut tidak diizinkan untuk akun ini.',
			'penalis_invalid_senator_target' => 'Hanya akun penulis aktif atau akun lama yang dapat ditandai sebagai Senator.',
			'penalis_email_failed'           => 'Email verifikasi tidak dapat dikirim. Status akun tidak diubah.',
			'penalis_rate_limited'           => 'Terlalu banyak permintaan kode. Silakan coba lagi nanti.',
			'penalis_not_legacy'             => 'Akun ini bukan akun kontributor lama yang dapat diaktifkan.',
			'penalis_role_conflict'          => 'Akun ini memiliki peran yang tidak dapat disetujui melalui alur kerja penulis.',
			'avatar_saved'                   => 'Foto profil bawaan telah diperbarui.',
			'avatar_invalid'                 => 'Pilih gambar yang valid untuk foto profil bawaan.',
		);

		return isset( $messages[ $key ] ) ? $messages[ $key ] : 'Permintaan telah diselesaikan.';
	}

	/**
	 * URL of the unified Penalis Platform overview page.
	 *
	 * @return string
	 */
	public static function overview_url() {
		return add_query_arg(
			array(
				'page' => self::MENU_SLUG,
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * URL of the Penalis Writers management page.
	 *
	 * @param array<string,mixed> $args Optional query arguments.
	 * @return string
	 */
	public static function writers_url( $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'page' => self::PAGE_SLUG,
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Recent managed writer accounts ordered by registration date.
	 *
	 * @param int $limit Max items.
	 * @return WP_User[]
	 */
	private static function recent_registered_writers( $limit = 5 ) {
		$query = new WP_User_Query(
			array(
				'number'     => max( 1, (int) $limit ),
				'fields'     => 'all',
				'orderby'    => 'registered',
				'order'      => 'DESC',
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => Penalis_Account_Status::META_STATUS,
						'compare' => 'EXISTS',
					),
				),
			)
		);

		$users = $query->get_results();

		return is_array( $users ) ? $users : array();
	}
}
