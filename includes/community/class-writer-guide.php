<?php
/**
 * Public writer guide page (`/panduan/`) and `[penalis_panduan]` shortcode.
 *
 * Renders an accessible, cache-friendly, server-side documentation landing page
 * for Penalis writers. Dynamic limits (password length, bio length, avatar
 * rules, submission requirements, OTP expiry, #KalimatHariIni settings) and links
 * are resolved live from `Penalis_Config` so the guide never drifts from the
 * active site configuration.
 *
 * @package Penalis_Platform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages the public writer guide shortcode, template routing, and assets.
 */
final class Penalis_Writer_Guide {

	public const SHORTCODE         = 'penalis_panduan';
	public const PAGE_SLUG         = 'panduan';
	public const OPTION_PAGE_ID    = 'penalis_guide_page_id';
	public const OPTION_PAGE_OWNED = 'penalis_guide_page_created_by_plugin';
	public const ASSET_HANDLE      = 'penalis-writer-guide';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'render_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue_assets' ) );
		add_filter( 'template_include', array( __CLASS__, 'maybe_use_template' ) );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
	}

	/**
	 * Stored writer guide page ID.
	 *
	 * @return int
	 */
	public static function page_id() {
		return (int) get_option( self::OPTION_PAGE_ID, 0 );
	}

	/**
	 * Resolve the public writer guide URL.
	 *
	 * @param array<string,mixed> $args     Optional query arguments.
	 * @param string              $fragment Optional section anchor without `#`.
	 * @return string
	 */
	public static function page_url( $args = array(), $fragment = '' ) {
		$page_id = self::page_id();
		$url     = $page_id > 0 ? get_permalink( $page_id ) : '';

		if ( ! is_string( $url ) || '' === $url ) {
			if ( function_exists( 'get_page_by_path' ) ) {
				$page = get_page_by_path( self::PAGE_SLUG );
				if ( $page instanceof WP_Post && 'publish' === $page->post_status ) {
					$permalink = get_permalink( $page );
					if ( is_string( $permalink ) && '' !== $permalink ) {
						$url = $permalink;
					}
				}
			}
		}

		if ( ! is_string( $url ) || '' === $url ) {
			$url = home_url( '/' . self::PAGE_SLUG . '/' );
		}

		if ( ! empty( $args ) ) {
			$url = add_query_arg( $args, $url );
		}

		$clean_fragment = ltrim( sanitize_key( (string) $fragment ), '#' );
		if ( '' !== $clean_fragment ) {
			$url .= '#' . $clean_fragment;
		}

		return $url;
	}

	/**
	 * Whether the current request renders the public writer guide page.
	 *
	 * @return bool
	 */
	public static function is_guide_request() {
		$page_id = self::page_id();

		if ( $page_id > 0 && is_page( $page_id ) ) {
			return true;
		}

		return is_page() && has_shortcode( (string) get_post_field( 'post_content', get_queried_object_id() ), self::SHORTCODE );
	}

	/**
	 * Add a body class on the public writer guide page.
	 *
	 * @param string[] $classes Body classes.
	 * @return string[]
	 */
	public static function body_class( $classes ) {
		if ( self::is_guide_request() ) {
			$classes[] = 'penalis-writer-guide-page';
		}

		return $classes;
	}

	/**
	 * Route writer guide pages to the minimal theme-wrapped bundled template.
	 *
	 * @param string $template Resolved template path.
	 * @return string
	 */
	public static function maybe_use_template( $template ) {
		if ( ! self::is_guide_request() ) {
			return $template;
		}

		/**
		 * Allow a site to opt out of the bundled writer guide template.
		 *
		 * @param bool $use_template Whether to use the bundled writer guide template.
		 */
		if ( ! apply_filters( 'penalis_use_guide_template', (bool) Penalis_Config::general()['use_guide_template'] ) ) {
			return $template;
		}

		return Penalis_Dashboard::resolve_bundled_template(
			$template,
			'penalis-writer-guide.php',
			'writer-guide.php'
		);
	}

	/**
	 * Enqueue the writer guide stylesheet and lightweight interactive script.
	 *
	 * @return void
	 */
	public static function enqueue_assets() {
		$css = Penalis_Admin::resolve_asset_meta( 'assets/css/writer-guide.css' );
		$js  = Penalis_Admin::resolve_asset_meta( 'assets/js/writer-guide.js' );

		wp_enqueue_style( self::ASSET_HANDLE, $css['url'], array(), $css['version'] );
		wp_enqueue_script( self::ASSET_HANDLE, $js['url'], array(), $js['version'], true );
	}

	/**
	 * Enqueue writer guide assets only when viewing a guide page.
	 *
	 * @return void
	 */
	public static function maybe_enqueue_assets() {
		if ( ! self::is_guide_request() ) {
			return;
		}

		self::enqueue_assets();
	}

	/**
	 * Resolve a configured site path or absolute URL into a safe public link.
	 *
	 * @param string $raw Configured path or URL.
	 * @return string
	 */
	public static function resolve_site_link( $raw ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return home_url( '/' );
		}

		if ( 0 === strpos( $raw, 'http://' ) || 0 === strpos( $raw, 'https://' ) ) {
			return $raw;
		}

		return home_url( '/' . ltrim( $raw, '/' ) );
	}

	/**
	 * Build the live configuration and link context consumed by the guide template.
	 *
	 * Kept pure and public so unit tests can assert that live `Penalis_Config`
	 * overrides and registration toggles flow into the guide copy accurately.
	 *
	 * @return array<string,mixed>
	 */
	public static function build_context() {
		$general   = Penalis_Config::general();
		$editorial = Penalis_Config::editorial();
		$account   = Penalis_Config::account();
		$security  = Penalis_Config::security();

		$dashboard_url = Penalis_Dashboard::dashboard_url();

		return array(
			'site_name'         => function_exists( 'get_bloginfo' )
				? wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES )
				: 'Penalis',
			'dashboard_url'     => $dashboard_url,
			'register_url'      => Penalis_Dashboard::dashboard_url( array( 'penalis_register' => '1' ) ),
			'activate_url'      => Penalis_Dashboard::dashboard_url( array( 'penalis_activate' => '1' ) ),
			'forgot_url'        => Penalis_Dashboard::dashboard_url( array( 'penalis_forgot' => '1' ) ),
			'authors_url'       => Penalis_Author_Archive::directory_url(),
			'daily_quotes_url'  => Penalis_Daily_Quotes::page_url(),
			'guide_url'         => self::page_url(),
			'contact_url'       => self::resolve_site_link( (string) $general['contact_url'] ),
			'terms_url'         => self::resolve_site_link( (string) $general['terms_url'] ),
			'privacy_url'       => self::resolve_site_link( (string) $general['privacy_url'] ),
			'registration_open' => Penalis_Registration::is_registration_enabled(),
			'min_password'      => (int) $account['min_password'],
			'max_bio'           => (int) $account['max_bio'],
			'avatar_max_mb'     => (int) $account['avatar_max_mb'],
			'avatar_min_edge'   => (int) $account['avatar_min_edge'],
			'require_thumbnail' => (bool) $editorial['require_thumbnail'],
			'require_category'  => (bool) $editorial['require_category'],
			'min_tags'          => (int) $editorial['min_tags'],
			'quote_enabled'     => (bool) $editorial['quote_enabled'],
			'quote_max_length'  => (int) $editorial['quote_max_length'],
			'quote_max_lines'   => (int) $editorial['quote_max_lines'],
			'quote_ttl_hours'   => (int) $editorial['quote_ttl_hours'],
			'quote_daily_limit' => (int) $editorial['quote_daily_limit'],
			'otp_ttl_minutes'   => (int) $security['otp_ttl_minutes'],
			'otp_max_attempts'  => (int) $security['otp_max_attempts'],
		);
	}

	/**
	 * Render the `[penalis_panduan]` shortcode.
	 *
	 * @return string
	 */
	public static function render_shortcode() {
		if ( function_exists( 'wp_enqueue_style' ) && function_exists( 'wp_enqueue_script' ) ) {
			self::enqueue_assets();
		}

		$penalis_guide = self::build_context();
		$template_file = PENALIS_PLATFORM_DIR . 'templates/writer-guide-content.php';

		if ( ! is_readable( $template_file ) ) {
			return '';
		}

		ob_start();
		include $template_file;
		return (string) ob_get_clean();
	}
}
