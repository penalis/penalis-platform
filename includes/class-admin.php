<?php
/**
 * Penalis curation shell, shared wp-admin primitives, and screen facade.
 *
 * Screen-specific logic lives in dedicated modules:
 * - `Penalis_Admin_Dashboard_Widget`
 * - `Penalis_Admin_Overview`
 * - `Penalis_Admin_Writers`
 *
 * @package Penalis_Platform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the unified Penalis Platform menu, enqueues shared assets, and
 * delegates screen rendering and writer actions to dedicated admin modules.
 */
final class Penalis_Admin {

	public const MENU_SLUG = 'penalis-platform';
	public const PAGE_SLUG = 'penalis-writers';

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
				wp_add_inline_style( 'dashboard', Penalis_Admin_Dashboard_Widget::css() );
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
		Penalis_Admin_Dashboard_Widget::register();
	}

	/**
	 * Render the Penalis Platform overview widget on `/wp-admin/index.php`.
	 *
	 * @return void
	 */
	public static function render_dashboard_widget() {
		Penalis_Admin_Dashboard_Widget::render();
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
	 * @return void
	 */
	public static function save_default_avatar() {
		Penalis_Admin_Writers::save_default_avatar();
	}

	/**
	 * Render the unified Penalis Platform overview page.
	 *
	 * @return void
	 */
	public static function render_overview_page() {
		Penalis_Admin_Overview::render_page();
	}

	/**
	 * Add a status column to the Users list.
	 *
	 * @param array<string,string> $columns Columns.
	 * @return array<string,string>
	 */
	public static function add_status_column( $columns ) {
		return Penalis_Admin_Writers::add_status_column( $columns );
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
		return Penalis_Admin_Writers::render_status_column( $output, $column_name, $user_id );
	}

	/**
	 * Render the Penulis Penalis management page.
	 *
	 * @return void
	 */
	public static function render_page() {
		Penalis_Admin_Writers::render_page();
	}

	/**
	 * Handle administrator actions on Penulis Penalis.
	 *
	 * @return void
	 */
	public static function handle_account_action() {
		Penalis_Admin_Writers::handle_account_action();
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
}
