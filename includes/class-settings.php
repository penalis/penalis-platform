<?php
/**
 * Centralized Penalis settings shell, shared helpers, and tab facade.
 *
 * Tab-specific rendering and form handlers live in dedicated modules:
 * - `Penalis_Settings_Account`
 * - `Penalis_Settings_Article_Display`
 * - `Penalis_Settings_Security`
 * - `Penalis_Settings_Data`
 * - `Penalis_Settings_Panels`
 *
 * @package Penalis_Platform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and renders the Penalis → Pengaturan screen and delegates tab handlers.
 */
final class Penalis_Settings {

	/**
	 * Admin page slug.
	 */
	public const PAGE_SLUG = 'penalis-settings';

	/**
	 * Option holding the dashboard CAPTCHA switch (`1` enabled, `0` disabled).
	 *
	 * The switch is deliberately Penalis-owned: the Simple Cloudflare Turnstile
	 * options (`cfturnstile_login`, `cfturnstile_register`, `cfturnstile_reset`)
	 * also drive the native WordPress forms, so writing them from here would
	 * strip protection from the rest of the site.
	 */
	public const OPTION_CAPTCHA_ENABLED = 'penalis_dashboard_captcha_enabled';

	/**
	 * Option recording who last changed the CAPTCHA switch and when.
	 */
	public const OPTION_CAPTCHA_AUDIT = 'penalis_dashboard_captcha_audit';

	/**
	 * Option holding the public registration switch (`1` open, `0` closed).
	 *
	 * The activator seeds it as `1` and `Penalis_Registration` is the only
	 * reader, so this screen writes the same option the signup flow already
	 * trusts. Closing registration never touches existing accounts.
	 */
	public const OPTION_REGISTRATION_ENABLED = 'penalis_registration_enabled';

	/**
	 * Option recording who last opened or closed registration.
	 */
	public const OPTION_REGISTRATION_AUDIT = 'penalis_registration_audit';

	/**
	 * Option holding the opt-in data removal flag (`1` remove, `0` keep).
	 *
	 * Read by `uninstall.php` only. A missing option means "keep everything",
	 * which is the documented default.
	 */
	public const OPTION_REMOVE_DATA = 'penalis_remove_data_on_uninstall';

	/**
	 * Option recording who last changed the uninstall opt-in.
	 */
	public const OPTION_REMOVE_DATA_AUDIT = 'penalis_remove_data_audit';

	/**
	 * Option recording who last changed a rate limit, and which values moved.
	 */
	public const OPTION_RATE_AUDIT = 'penalis_rate_limits_audit';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 14 );
		add_action( 'admin_init', array( __CLASS__, 'redirect_legacy_thumbnail' ) );
		add_action( 'admin_notices', array( __CLASS__, 'render_captcha_warning' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_scripts' ) );
		add_action( 'admin_post_penalis_save_captcha', array( __CLASS__, 'handle_save_captcha' ) );
		add_action( 'admin_post_penalis_save_registration', array( __CLASS__, 'handle_save_registration' ) );
		add_action( 'admin_post_penalis_save_rate_limits', array( __CLASS__, 'handle_save_rate_limits' ) );
		add_action( 'admin_post_penalis_reset_rate_limits', array( __CLASS__, 'handle_reset_rate_limits' ) );
		add_action( 'admin_post_penalis_migrate_legacy_avatars', array( __CLASS__, 'handle_migrate_legacy_avatars' ) );
		add_action( 'admin_post_penalis_save_default_thumbnail', array( __CLASS__, 'handle_save_default_thumbnail' ) );
		add_action( 'admin_post_penalis_save_views', array( __CLASS__, 'handle_save_views' ) );
		add_action( 'admin_post_penalis_migrate_pvc_views', array( __CLASS__, 'handle_migrate_pvc_views' ) );
		add_action( 'admin_post_penalis_save_toc', array( __CLASS__, 'handle_save_toc' ) );
		add_action( 'admin_post_penalis_save_data', array( __CLASS__, 'handle_save_data' ) );
		Penalis_Settings_Panels::init();
	}

	/**
	 * Register the Pengaturan submenu under Penalis Platform.
	 *
	 * Registered at priority 14 so it lands after Ringkasan (10), Review Karya
	 * Tulis (11), and Penulis Penalis (12).
	 *
	 * @return void
	 */
	public static function register_menu() {
		add_submenu_page(
			Penalis_Admin::MENU_SLUG,
			'Pengaturan — Penalis Platform',
			'Pengaturan',
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Whether the current admin request is the settings screen.
	 *
	 * Checks both the page hook and the `page` query argument, matching the
	 * approach used for the other Penalis screens.
	 *
	 * @param string $hook Current admin page hook.
	 * @return bool
	 */
	public static function is_current_screen( $hook = '' ) {
		if ( false !== strpos( (string) $hook, self::PAGE_SLUG ) ) {
			return true;
		}

		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen detection.

		return self::PAGE_SLUG === $page;
	}

	/**
	 * Enqueue the settings controls and load the media frame on image-picker tabs.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public static function admin_scripts( $hook ) {
		if ( ! self::is_current_screen( $hook ) || ! self::can_manage() ) {
			return;
		}

		Penalis_Admin::enqueue_stylesheet();

		$asset = Penalis_Admin::resolve_asset_meta( 'assets/js/admin-settings.js' );
		wp_enqueue_script( 'penalis-admin-settings', $asset['url'], array(), $asset['version'], true );

		$tab     = self::current_tab();
		$pickers = array(
			'general'         => array(
				array(
					'trigger' => '#penalis-brand-logo-choose',
					'input'   => '#penalis-brand-logo-id',
					'preview' => '#penalis-brand-logo-preview',
					'title'   => 'Logo Share Card',
				),
				array(
					'trigger' => '#penalis-brand-icon-choose',
					'input'   => '#penalis-brand-icon-id',
					'preview' => '#penalis-brand-icon-preview',
					'title'   => 'Ikon Share Card',
				),
			),
			'registration'    => array(
				array(
					'trigger' => '#penalis-default-avatar-choose',
					'input'   => '#penalis-default-avatar-id',
					'preview' => '#penalis-default-avatar-preview',
					'title'   => 'Foto profil bawaan',
				),
			),
			'article-display' => array(
				array(
					'trigger' => '#penalis-default-thumbnail-choose',
					'input'   => '#penalis-default-thumbnail-id',
					'preview' => '#penalis-default-thumbnail-preview',
					'title'   => 'Thumbnail bawaan karya tulis',
				),
			),
			'email'           => array(
				array(
					'trigger'  => '#penalis-email-logo-choose',
					'input'    => '#penalis-email-logo-id',
					'urlInput' => '#penalis-email-logo-url',
					'preview'  => '#penalis-email-logo-preview',
					'title'    => 'Logo Header Email',
				),
			),
		);

		if ( empty( $pickers[ $tab ] ) ) {
			return;
		}

		wp_enqueue_media();

		$handle = 'penalis-admin-media-picker';
		wp_register_script( $handle, '', array( 'jquery' ), PENALIS_PLATFORM_VERSION, true );
		wp_enqueue_script( $handle );

		$config = wp_json_encode( $pickers[ $tab ] );

		$script = sprintf(
			'jQuery( function ( $ ) {
	var list = %s;
	$.each( list, function ( _, cfg ) {
		var frame;
		$( cfg.trigger ).on( "click", function ( event ) {
			event.preventDefault();

			if ( ! frame ) {
				frame = wp.media( {
					title: cfg.title,
					button: { text: "Gunakan gambar ini" },
					library: { type: "image" },
					multiple: false
				} );

				frame.on( "select", function () {
					var attachment = frame.state().get( "selection" ).first().toJSON();
					var url = ( attachment.sizes && attachment.sizes.medium && attachment.sizes.medium.url ) ? attachment.sizes.medium.url : attachment.url;
					var input = $( cfg.input ).val( attachment.id ).get( 0 );
					input.dispatchEvent( new Event( "change", { bubbles: true } ) );
					if ( cfg.urlInput ) {
						$( cfg.urlInput ).val( attachment.url );
					}
					if ( cfg.preview ) {
						$( cfg.preview ).attr( "src", url ).show();
					}
				} );
			}

			frame.open();
		} );
	} );
} );',
			$config
		);

		wp_add_inline_script( $handle, $script );
	}

	/**
	 * Whether the current user may change site-wide Penalis settings.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Legacy tab slugs mapped to their consolidated tab.
	 *
	 * Keeps old bookmarks, admin notices, and email links working cleanly after
	 * consolidating the settings layout into two vertical sidebar groups.
	 *
	 * @return array<string,string>
	 */
	public static function tab_aliases() {
		return array(
			'captcha'    => 'security',
			'rate-limit' => 'security',
			'avatar'     => 'registration',
			'thumbnail'  => 'article-display',
			'views'      => 'article-display',
			'toc'        => 'article-display',
		);
	}

	/**
	 * Send bookmarked thumbnail URLs directly to the image panel.
	 *
	 * @return void
	 */
	public static function redirect_legacy_thumbnail() {
		Penalis_Settings_Article_Display::redirect_legacy_thumbnail();
	}

	/**
	 * Resolve a requested tab slug (including retired aliases) to a valid tab.
	 *
	 * @param string $requested Raw tab slug.
	 * @return string Canonical tab slug.
	 */
	public static function resolve_tab( $requested ) {
		$requested = sanitize_key( (string) $requested );
		$tabs      = self::tabs();

		if ( isset( $tabs[ $requested ] ) ) {
			return $requested;
		}

		$aliases = self::tab_aliases();
		if ( isset( $aliases[ $requested ] ) && isset( $tabs[ $aliases[ $requested ] ] ) ) {
			return $aliases[ $requested ];
		}

		$slugs = array_keys( $tabs );

		return (string) reset( $slugs );
	}

	/**
	 * Settings tabs, in display order, grouped into Pengaturan Utama (`main`)
	 * and Sensitif & Sistem (`sensitive`).
	 *
	 * Each entry carries the short menu label, sidebar group, and callable that
	 * renders the tab body.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function tabs() {
		return array(
			'general'         => array(
				'label'       => 'Umum & Halaman',
				'description' => 'Atur halaman publik, tautan legal, dan aset Penalis.',
				'icon'        => 'dashicons-admin-page',
				'group'       => 'main',
				'render'      => array( __CLASS__, 'render_general_tab' ),
			),
			'registration'    => array(
				'label'       => 'Akun & Pendaftaran',
				'description' => 'Kelola pendaftaran penulis dan kebijakan akun serta profil.',
				'icon'        => 'dashicons-groups',
				'group'       => 'main',
				'render'      => array( __CLASS__, 'render_account_tab' ),
			),
			'editorial'       => array(
				'label'       => 'Editorial & Komunitas',
				'description' => 'Atur pengiriman karya dan moderasi #KalimatHariIni.',
				'icon'        => 'dashicons-edit',
				'group'       => 'main',
				'render'      => array( __CLASS__, 'render_editorial_tab' ),
			),
			'article-display' => array(
				'label'       => 'Tampilan Artikel',
				'description' => 'Atur komponen artikel, thumbnail bawaan, dan penghitungan views.',
				'icon'        => 'dashicons-media-document',
				'group'       => 'main',
				'render'      => array( __CLASS__, 'render_article_display_tab' ),
			),
			'email'           => array(
				'label'       => 'Email',
				'description' => 'Kelola identitas email dan pesan otomatis yang dikirim oleh Penalis.',
				'icon'        => 'dashicons-email-alt',
				'group'       => 'main',
				'render'      => array( __CLASS__, 'render_email_tab' ),
			),
			'security'        => array(
				'label'       => 'Keamanan & Batas',
				'description' => 'Kelola CAPTCHA, kode verifikasi, dan batas percobaan.',
				'icon'        => 'dashicons-shield',
				'group'       => 'sensitive',
				'render'      => array( __CLASS__, 'render_security_tab' ),
			),
			'data'            => array(
				'label'       => 'Data, Cache & Log',
				'description' => 'Kelola cache, retensi log, analitik, dan data saat plugin dihapus.',
				'icon'        => 'dashicons-database',
				'group'       => 'sensitive',
				'render'      => array( __CLASS__, 'render_data_system_tab' ),
			),
		);
	}

	/**
	 * URL of the settings screen.
	 *
	 * @param array<string,mixed> $args Optional extra query arguments.
	 * @return string
	 */
	public static function url( array $args = array() ) {
		return add_query_arg(
			array_merge( array( 'page' => self::PAGE_SLUG ), $args ),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Whether the dashboard CAPTCHA switch is on.
	 *
	 * A missing option means enabled, so existing sites keep their current
	 * behaviour without a migration step.
	 *
	 * @return bool
	 */
	public static function is_dashboard_captcha_enabled() {
		return '0' !== (string) get_option( self::OPTION_CAPTCHA_ENABLED, '1' );
	}

	/**
	 * Normalize a submitted CAPTCHA switch value.
	 *
	 * Only an explicit `0` disables the switch; anything else falls back to
	 * enabled so a malformed request can never silently remove protection.
	 *
	 * @param mixed $value Raw submitted value.
	 * @return string `1` or `0`.
	 */
	public static function sanitize_state( $value ) {
		$value = is_scalar( $value ) ? sanitize_key( (string) $value ) : '';

		return '0' === $value ? '0' : '1';
	}

	/**
	 * Audit entry for the most recent CAPTCHA switch change.
	 *
	 * @return array<string,mixed> Empty when the switch has never been changed.
	 */
	public static function audit() {
		$audit = get_option( self::OPTION_CAPTCHA_AUDIT, array() );

		return is_array( $audit ) && isset( $audit['time'] ) ? $audit : array();
	}

	/**
	 * Audit entry for the most recent registration switch change.
	 *
	 * @return array<string,mixed> Empty when the switch has never been changed.
	 */
	public static function registration_audit() {
		$audit = get_option( self::OPTION_REGISTRATION_AUDIT, array() );

		return is_array( $audit ) && isset( $audit['time'] ) ? $audit : array();
	}

	/**
	 * Audit entry for the most recent rate-limit change.
	 *
	 * @return array<string,mixed> Empty when the limits have never been changed.
	 */
	public static function rate_audit() {
		$audit = get_option( self::OPTION_RATE_AUDIT, array() );

		return is_array( $audit ) && isset( $audit['time'] ) ? $audit : array();
	}

	/**
	 * Whether public registration is open.
	 *
	 * Delegates to the workflow class so the settings screen and the signup
	 * endpoint can never disagree about the state of the switch.
	 *
	 * @return bool
	 */
	public static function is_registration_enabled() {
		return Penalis_Registration::is_registration_enabled();
	}

	/**
	 * Normalize the uninstall opt-in.
	 *
	 * The opposite default to `sanitize_state()`: data removal is destructive,
	 * so only an explicit `1` opts in and anything malformed keeps the data.
	 *
	 * @param mixed $value Raw submitted value.
	 * @return string `1` or `0`.
	 */
	public static function sanitize_opt_in( $value ) {
		$value = is_scalar( $value ) ? sanitize_key( (string) $value ) : '';

		return '1' === $value ? '1' : '0';
	}

	/**
	 * Whether the site opted in to data removal on uninstall.
	 *
	 * @return bool
	 */
	public static function should_remove_data() {
		return '1' === (string) get_option( self::OPTION_REMOVE_DATA, '0' );
	}

	/**
	 * Audit entry for the most recent uninstall opt-in change.
	 *
	 * @return array<string,mixed> Empty when the opt-in has never been changed.
	 */
	public static function remove_data_audit() {
		$audit = get_option( self::OPTION_REMOVE_DATA_AUDIT, array() );

		return is_array( $audit ) && isset( $audit['time'] ) ? $audit : array();
	}

	/**
	 * Audit entry for the most recent default featured image change.
	 *
	 * @return array<string,mixed> Empty when never changed.
	 */
	public static function default_thumbnail_audit() {
		$audit = get_option( Penalis_Default_Thumbnail::OPTION_AUDIT, array() );

		return is_array( $audit ) && isset( $audit['time'] ) ? $audit : array();
	}

	/**
	 * Resolve the tab to render from the `tab` query argument.
	 *
	 * @return string Registered tab slug.
	 */
	private static function current_tab() {
		$requested = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab selection.

		return self::resolve_tab( $requested );
	}

	/**
	 * Render the settings screen with a 2-column vertical sidebar layout.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! self::can_manage() ) {
			wp_die( 'Kamu tidak memiliki izin untuk melihat halaman ini.', '', array( 'response' => 403 ) );
		}

		$tabs   = self::tabs();
		$tab    = self::current_tab();
		$groups = array(
			'main'      => 'Pengaturan Utama',
			'sensitive' => 'Sensitif & Sistem',
		);
		?>
		<div class="wrap penalis-settings">
			<div class="penalis-settings__header">
				<h1 class="wp-heading-inline">Pengaturan Penalis</h1>
				<hr class="wp-header-end">
			</div>

			<div class="penalis-settings__layout">
				<nav class="penalis-settings__sidebar" aria-label="Kategori pengaturan Penalis">
					<?php foreach ( $groups as $group => $label ) : ?>
						<div class="penalis-settings__nav-group">
							<p class="penalis-settings__nav-heading"><?php echo esc_html( $label ); ?></p>
							<ul class="penalis-settings__nav-list">
								<?php foreach ( $tabs as $slug => $meta ) : ?>
									<?php if ( $group === $meta['group'] ) : ?>
										<li>
											<a class="penalis-settings__nav-item" href="<?php echo esc_url( self::url( array( 'tab' => $slug ) ) ); ?>" <?php echo $slug === $tab ? 'aria-current="page"' : ''; ?>>
												<span class="dashicons <?php echo esc_attr( $meta['icon'] ); ?>" aria-hidden="true"></span>
												<?php echo esc_html( $meta['label'] ); ?>
											</a>
										</li>
									<?php endif; ?>
								<?php endforeach; ?>
							</ul>
						</div>
					<?php endforeach; ?>
				</nav>

				<form class="penalis-settings__mobile-nav" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
					<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE_SLUG ); ?>">
					<label for="penalis-settings-category">Kategori pengaturan</label>
					<div>
						<select id="penalis-settings-category" name="tab">
							<?php foreach ( $groups as $group => $label ) : ?>
								<optgroup label="<?php echo esc_attr( $label ); ?>">
									<?php foreach ( $tabs as $slug => $meta ) : ?>
										<?php if ( $group === $meta['group'] ) : ?>
											<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $slug, $tab ); ?>><?php echo esc_html( $meta['label'] ); ?></option>
										<?php endif; ?>
									<?php endforeach; ?>
								</optgroup>
							<?php endforeach; ?>
						</select>
						<button type="submit" class="button">Tampilkan</button>
					</div>
				</form>

				<section class="penalis-settings__content" aria-labelledby="penalis-settings-tab-title">
					<header class="penalis-settings__tab-header">
						<h2 id="penalis-settings-tab-title"><?php echo esc_html( $tabs[ $tab ]['label'] ); ?></h2>
						<p><?php echo esc_html( $tabs[ $tab ]['description'] ); ?></p>
					</header>
					<?php self::render_notices(); ?>

					<?php
					if ( isset( $tabs[ $tab ]['render'] ) && is_callable( $tabs[ $tab ]['render'] ) ) {
						call_user_func( $tabs[ $tab ]['render'] );
					}
					?>
				</section>
			</div>
		</div>
		<?php
	}

	/**
	 * Render a shared amber warning banner at the top of sensitive tabs.
	 *
	 * @param string $message Warning copy.
	 * @return void
	 */
	private static function render_sensitive_banner( $message ) {
		?>
		<div class="penalis-settings__warning penalis-settings__warning--hero" role="note">
			<p><strong>Perhatian — Pengaturan Sensitif:</strong> <?php echo esc_html( $message ); ?></p>
		</div>
		<?php
	}

	/**
	 * Render the Umum & Halaman tab.
	 *
	 * @return void
	 */
	public static function render_general_tab() {
		Penalis_Settings_Panels::render_general_panels();
	}

	/**
	 * Render the Akun & Pendaftaran consolidated tab.
	 *
	 * @return void
	 */
	public static function render_account_tab() {
		self::render_registration_tab();
		Penalis_Settings_Panels::render_account_policy_panel();
		self::render_avatar_tab();
	}

	/**
	 * Render the Editorial & Komunitas consolidated tab.
	 *
	 * @return void
	 */
	public static function render_editorial_tab() {
		Penalis_Settings_Panels::render_editorial_panels();
		?>
		<p class="penalis-settings__link">
			<a href="<?php echo esc_url( self::url( array( 'tab' => 'article-display' ) ) . '#penalis-thumbnail' ); ?>">Atur thumbnail bawaan di Tampilan Artikel</a>
		</p>
		<?php
	}

	/**
	 * Render the Tampilan Artikel consolidated tab.
	 *
	 * @return void
	 */
	public static function render_article_display_tab() {
		Penalis_Settings_Panels::render_article_display_panel();
		self::render_toc_tab();
		self::render_views_tab();
		self::render_thumbnail_tab();
	}

	/**
	 * Render the Email tab.
	 *
	 * @return void
	 */
	public static function render_email_tab() {
		Penalis_Email_Settings::render_tab();
		Penalis_Settings_Panels::render_email_branding_panel();
	}

	/**
	 * Render the Keamanan & Batas consolidated sensitive tab.
	 *
	 * @return void
	 */
	public static function render_security_tab() {
		self::render_sensitive_banner(
			'Pengaturan di tab ini berpengaruh langsung pada keamanan login, proteksi spam/bot, dan batas percobaan. Jika ragu, biarkan nilai bawaan atau gunakan tombol Kembalikan ke Default pada masing-masing bagian.'
		);
		self::render_captcha_tab();
		Penalis_Settings_Panels::render_security_advanced_panels();
		self::render_rate_limit_tab();
	}

	/**
	 * Render the Data, Cache & Log consolidated sensitive tab.
	 *
	 * @return void
	 */
	public static function render_data_system_tab() {
		self::render_sensitive_banner(
			'Pengaturan di tab ini memengaruhi penyimpanan data, cache, retensi log, dan perilaku saat uninstall plugin. Pastikan kamu memahami dampaknya sebelum menyimpan perubahan.'
		);
		Penalis_Settings_Panels::render_performance_panel();
		self::render_data_tab();
	}

	/**
	 * Map a success message key to its user-facing text.
	 *
	 * Every settings handler redirects back here with `penalis_message`, so the
	 * feedback lives in one place instead of one notice block per tab.
	 *
	 * @param string $key Message key.
	 * @return string
	 */
	public static function message_for( $key ) {
		$messages = array(
			'saved'                   => 'Pengaturan berhasil disimpan.',
			'reset_single'            => 'Template email telah dikembalikan ke teks bawaan.',
			'reset_all'               => 'Semua template email telah dikembalikan ke teks bawaan.',
			'avatar_saved'            => 'Foto profil bawaan telah diperbarui.',
			'legacy_avatars_migrated' => 'Foto profil lama dari One User Avatar telah diamankan ke Penalis Platform.',
			'thumbnail_saved'         => 'Thumbnail bawaan karya tulis telah diperbarui.',
			'thumbnail_cleared'       => 'Thumbnail bawaan karya tulis telah dihapus.',
			'views_saved'             => 'Pengaturan penghitung views berhasil disimpan.',
			'views_migrated'          => 'Data total views dari Post Views Counter telah disinkronkan ke Penalis Platform.',
			'toc_saved'               => 'Pengaturan Table of Contents berhasil disimpan.',
			'rate_limits_reset'       => 'Batas percobaan dikembalikan ke nilai bawaan. Daftar proxy tepercaya tidak diubah.',
			'email_branding_saved'    => 'Identitas & tampilan email berhasil disimpan.',
			'email_branding_reset'    => 'Identitas & tampilan email dikembalikan ke nilai bawaan.',
			'security_reset'          => 'Pengaturan keamanan & OTP dikembalikan ke nilai bawaan.',
			'performance_reset'       => 'Pengaturan cache, retensi log & analitik dikembalikan ke nilai bawaan.',
			'caches_cleared'          => 'Cache direktori kontributor dan #KalimatHariIni telah dibersihkan.',
		);

		$key = sanitize_key( (string) $key );

		return isset( $messages[ $key ] ) ? $messages[ $key ] : 'Permintaan telah diselesaikan.';
	}

	/**
	 * Map an error key to its user-facing text.
	 *
	 * @param string $key Error key.
	 * @return string
	 */
	public static function error_for( $key ) {
		$errors = array(
			'avatar_invalid'       => 'Pilih gambar yang valid untuk foto profil bawaan.',
			'thumbnail_invalid'    => 'Pilih gambar yang valid untuk thumbnail bawaan karya tulis.',
			'data_confirm'         => 'Ketik HAPUS pada kolom konfirmasi untuk mengaktifkan penghapusan data.',
			'email_templates_busy' => 'Template sedang diperbarui. Coba simpan lagi.',
			'email_templates_save' => 'Perubahan template email gagal disimpan. Coba lagi.',
			'proxy_invalid'        => 'Sebagian entri proxy tidak valid dan diabaikan. Gunakan format alamat IP (mis. 203.0.113.10) atau CIDR (mis. 10.0.0.0/8).',
		);

		$key = sanitize_key( (string) $key );

		return isset( $errors[ $key ] ) ? $errors[ $key ] : 'Terjadi kesalahan saat memproses pengaturan. Silakan coba lagi.';
	}

	/**
	 * Render the success or error feedback for the selected tab.
	 *
	 * @return void
	 */
	private static function render_notices() {
		$message = isset( $_GET['penalis_message'] ) ? sanitize_key( wp_unslash( $_GET['penalis_message'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice flag.
		$error   = isset( $_GET['penalis_error'] ) ? sanitize_key( wp_unslash( $_GET['penalis_error'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice flag.
		$section = isset( $_GET['penalis_section'] ) ? sanitize_key( wp_unslash( $_GET['penalis_section'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice target.
		if ( '' === $message && '' === $error ) {
			return;
		}
		?>
		<div class="penalis-settings__feedback" data-penalis-feedback="<?php echo esc_attr( $section ); ?>" tabindex="-1">
			<?php if ( '' !== $message ) : ?>
				<div class="notice notice-success inline" role="status"><p><?php echo esc_html( self::message_for( $message ) ); ?></p></div>
			<?php endif; ?>
			<?php if ( '' !== $error ) : ?>
				<div class="notice notice-error inline" role="alert"><p><?php echo esc_html( self::error_for( $error ) ); ?></p></div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render the primary save action and unsaved-change status for a form.
	 *
	 * @param string $label Button text.
	 * @return void
	 */
	public static function render_save_action( $label ) {
		?>
		<div class="penalis-settings__actions">
			<span data-penalis-save-state role="status"></span>
			<button type="submit" class="button button-primary" name="submit"><?php echo esc_html( $label ); ?></button>
		</div>
		<?php
	}

	/**
	 * Warn on every Penalis screen while the dashboard CAPTCHA is off.
	 *
	 * @return void
	 */
	public static function render_captcha_warning() {
		Penalis_Settings_Security::render_captcha_warning();
	}

	/**
	 * Render the Keamanan (CAPTCHA) tab.
	 *
	 * @return void
	 */
	public static function render_captcha_tab() {
		Penalis_Settings_Security::render_captcha_tab();
	}

	/**
	 * Render the Pendaftaran tab.
	 *
	 * @return void
	 */
	public static function render_registration_tab() {
		Penalis_Settings_Account::render_registration_tab();
	}

	/**
	 * Render the Batas Percobaan tab.
	 *
	 * @return void
	 */
	public static function render_rate_limit_tab() {
		Penalis_Settings_Security::render_rate_limit_tab();
	}

	/**
	 * Render the Foto Profil tab.
	 *
	 * @return void
	 */
	public static function render_avatar_tab() {
		Penalis_Settings_Account::render_avatar_tab();
	}

	/**
	 * Render the Thumbnail tab.
	 *
	 * @return void
	 */
	public static function render_thumbnail_tab() {
		Penalis_Settings_Article_Display::render_thumbnail_tab();
	}

	/**
	 * Render the Views tab.
	 *
	 * @return void
	 */
	public static function render_views_tab() {
		Penalis_Settings_Article_Display::render_views_tab();
	}

	/**
	 * Render the Table of Contents tab.
	 *
	 * @return void
	 */
	public static function render_toc_tab() {
		Penalis_Settings_Article_Display::render_toc_tab();
	}

	/**
	 * Render the Data tab.
	 *
	 * @return void
	 */
	public static function render_data_tab() {
		Penalis_Settings_Data::render_data_tab();
	}

	/**
	 * Status rows for the Simple Cloudflare Turnstile card.
	 *
	 * @return array<int,array{label:string,value:string}>
	 */
	public static function turnstile_status_rows() {
		return Penalis_Settings_Security::turnstile_status_rows();
	}

	/**
	 * Handle the CAPTCHA switch submission.
	 *
	 * @return void
	 */
	public static function handle_save_captcha() {
		Penalis_Settings_Security::handle_save_captcha();
	}

	/**
	 * Handle the registration switch submission.
	 *
	 * @return void
	 */
	public static function handle_save_registration() {
		Penalis_Settings_Account::handle_save_registration();
	}

	/**
	 * Handle the rate-limit and trusted-proxy submission.
	 *
	 * @return void
	 */
	public static function handle_save_rate_limits() {
		Penalis_Settings_Security::handle_save_rate_limits();
	}

	/**
	 * Restore every rate limit to its built-in default.
	 *
	 * @return void
	 */
	public static function handle_reset_rate_limits() {
		Penalis_Settings_Security::handle_reset_rate_limits();
	}

	/**
	 * Handle manual re-sync of legacy One User Avatar metadata into Penalis keys.
	 *
	 * @return void
	 */
	public static function handle_migrate_legacy_avatars() {
		Penalis_Settings_Account::handle_migrate_legacy_avatars();
	}

	/**
	 * Handle the default featured image submission.
	 *
	 * @return void
	 */
	public static function handle_save_default_thumbnail() {
		Penalis_Settings_Article_Display::handle_save_default_thumbnail();
	}

	/**
	 * Handle the Views settings submission.
	 *
	 * @return void
	 */
	public static function handle_save_views() {
		Penalis_Settings_Article_Display::handle_save_views();
	}

	/**
	 * Handle manual sync of lifetime views from Post Views Counter.
	 *
	 * @return void
	 */
	public static function handle_migrate_pvc_views() {
		Penalis_Settings_Article_Display::handle_migrate_pvc_views();
	}

	/**
	 * Handle the Table of Contents settings submission.
	 *
	 * @return void
	 */
	public static function handle_save_toc() {
		Penalis_Settings_Article_Display::handle_save_toc();
	}

	/**
	 * Handle the uninstall opt-in submission.
	 *
	 * @return void
	 */
	public static function handle_save_data() {
		Penalis_Settings_Data::handle_save_data();
	}

	/**
	 * Whether a submitted confirmation matches the word the screen asks for.
	 *
	 * @param string $value Raw submitted value.
	 * @return bool
	 */
	public static function is_data_confirmation_valid( $value ) {
		return Penalis_Settings_Data::is_data_confirmation_valid( $value );
	}

	/**
	 * Redirect back to a settings tab with feedback (shared with settings modules).
	 *
	 * @param string               $tab     Tab slug.
	 * @param string               $message Success message key; empty for none.
	 * @param array<string,string> $args    Extra query arguments.
	 * @return void
	 */
	public static function redirect( $tab, $message = 'saved', array $args = array() ) {
		self::redirect_to_tab( $tab, $message, $args );
	}

	/**
	 * Redirect back to a settings tab with feedback.
	 *
	 * @param string               $tab     Tab slug.
	 * @param string               $message Success message key; empty for none.
	 * @param array<string,string> $args    Extra query arguments.
	 * @return void
	 */
	private static function redirect_to_tab( $tab, $message = 'saved', array $args = array() ) {
		$query = array_merge( array( 'tab' => $tab ), $args );

		if ( '' !== $message ) {
			$query['penalis_message'] = $message;
		}

		$section = isset( $query['penalis_section'] ) ? sanitize_key( $query['penalis_section'] ) : '';
		wp_safe_redirect( self::url( $query ) . ( '' !== $section ? '#penalis-' . $section : '' ) );
		exit;
	}

	/**
	 * Record who changed a switch and when.
	 *
	 * @param string $option Audit option name.
	 * @param string $state  New state (`1` or `0`).
	 * @return void
	 */
	public static function record_audit( $option, $state ) {
		$user = wp_get_current_user();

		update_option(
			$option,
			array(
				'state'      => (string) $state,
				'user_id'    => $user ? (int) $user->ID : 0,
				'user_login' => $user ? (string) $user->user_login : '',
				'time'       => time(),
			),
			false
		);
	}

	/**
	 * Human sentence describing who last changed a switch and when.
	 *
	 * @param array<string,mixed> $audit Audit entry.
	 * @param string              $verb  Past-tense verb, e.g. "Ditutup".
	 * @return string Empty when there is no audit entry.
	 */
	public static function audit_sentence( $audit, $verb ) {
		if ( empty( $audit ) || ! isset( $audit['time'] ) ) {
			return '';
		}

		$who = isset( $audit['user_login'] ) && '' !== (string) $audit['user_login'] ? (string) $audit['user_login'] : 'administrator';

		return sprintf(
			' %s pada %s oleh %s.',
			$verb,
			Penalis_Datetime::format( (int) $audit['time'], 'j M Y H:i' ),
			$who
		);
	}
}
