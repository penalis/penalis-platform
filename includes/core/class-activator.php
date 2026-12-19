<?php
/**
 * Plugin activation.
 *
 * Activation is intentionally non-destructive: it registers the writer role,
 * stores the plugin version, and creates the dashboard page when one does not
 * already exist. It never migrates, deletes, or reassigns existing users,
 * posts, comments, media, or taxonomy terms.
 *
 * @package Penalis_Platform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Activation routine.
 */
final class Penalis_Activator {

	/**
	 * Preferred dashboard page slug.
	 */
	public const SLUG = 'dashboard';

	/**
	 * Slug used before 0.2.0.
	 */
	public const LEGACY_SLUG = 'penalis-dashboard';

	/**
	 * Preferred #KalimatHariIni page slug.
	 */
	public const DAILY_QUOTES_SLUG = Penalis_Daily_Quotes::PAGE_SLUG;

	/**
	 * Preferred writer guide page slug.
	 */
	public const WRITER_GUIDE_SLUG = Penalis_Writer_Guide::PAGE_SLUG;

	/**
	 * Run on activation.
	 *
	 * @return void
	 */
	public static function activate() {
		Penalis_Roles::register();

		update_option( 'penalis_platform_version', PENALIS_PLATFORM_VERSION, false );

		if ( false === get_option( 'penalis_registration_enabled', false ) ) {
			add_option( 'penalis_registration_enabled', '1', '', false );
		}

		if ( false === get_option( 'penalis_remove_data_on_uninstall', false ) ) {
			add_option( 'penalis_remove_data_on_uninstall', '0', '', false );
		}

		self::ensure_dashboard_page();
		self::ensure_daily_quotes_page();
		self::ensure_writer_guide_page();
		Penalis_Views::ensure_table();
		flush_rewrite_rules( false );

		set_transient( 'penalis_activation_notice', '1', 60 );

		/**
		 * Fires after Penalis Platform activation.
		 *
		 * @param string $version Plugin version.
		 */
		do_action( 'penalis_platform_activated', PENALIS_PLATFORM_VERSION );
	}

	/**
	 * Create the dashboard page if it does not exist.
	 *
	 * Existing pages are never modified. If the preferred slug is taken, the
	 * plugin creates a unique slug and stores the resulting page ID.
	 *
	 * @return int Page ID, or 0 on failure.
	 */
	public static function ensure_dashboard_page() {
		$existing_id = (int) get_option( 'penalis_dashboard_page_id', 0 );

		if ( $existing_id > 0 ) {
			$existing = get_post( $existing_id );
			if ( $existing && 'page' === $existing->post_type && 'trash' !== $existing->post_status ) {
				self::maybe_migrate_slug( $existing );
				return $existing_id;
			}
		}

		$page_id = wp_insert_post(
			array(
				'post_title'     => 'Dashboard Penulis',
				'post_name'      => self::SLUG,
				'post_content'   => '[penalis_dashboard]',
				'post_status'    => 'publish',
				'post_type'      => 'page',
				'comment_status' => 'closed',
				'ping_status'    => 'closed',
				'post_author'    => self::acting_admin_id(),
				'meta_input'     => array(
					'_penalis_dashboard_page' => '1',
				),
			),
			true
		);

		if ( is_wp_error( $page_id ) || ! $page_id ) {
			return 0;
		}

		update_option( 'penalis_dashboard_page_id', (int) $page_id, false );
		update_option( 'penalis_dashboard_page_created_by_plugin', '1', false );

		return (int) $page_id;
	}

	/**
	 * Create the public #KalimatHariIni page (`/kalimat-hari-ini/`) if it does not exist.
	 *
	 * Existing pages are never modified. If a page with the preferred slug
	 * already holds the shortcode, its ID is stored without marking it as
	 * plugin-created so opt-in uninstall leaves it alone.
	 *
	 * @return int Page ID, or 0 on failure.
	 */
	public static function ensure_daily_quotes_page() {
		$existing_id = (int) get_option( Penalis_Daily_Quotes::OPTION_PAGE_ID, 0 );

		if ( $existing_id > 0 ) {
			$existing = get_post( $existing_id );
			if ( $existing && 'page' === $existing->post_type && 'trash' !== $existing->post_status ) {
				return $existing_id;
			}
		}

		if ( function_exists( 'get_page_by_path' ) ) {
			$slug_match = get_page_by_path( self::DAILY_QUOTES_SLUG, OBJECT, 'page' );
			if (
				$slug_match instanceof WP_Post &&
				'trash' !== $slug_match->post_status &&
				false !== strpos( (string) $slug_match->post_content, '[' . Penalis_Daily_Quotes::SHORTCODE . ']' )
			) {
				update_option( Penalis_Daily_Quotes::OPTION_PAGE_ID, (int) $slug_match->ID, false );
				return (int) $slug_match->ID;
			}
		}

		$page_id = wp_insert_post(
			array(
				'post_title'     => 'Kalimat Hari Ini',
				'post_name'      => self::DAILY_QUOTES_SLUG,
				'post_content'   => '[' . Penalis_Daily_Quotes::SHORTCODE . ']',
				'post_status'    => 'publish',
				'post_type'      => 'page',
				'comment_status' => 'closed',
				'ping_status'    => 'closed',
				'post_author'    => self::acting_admin_id(),
				'meta_input'     => array(
					'_penalis_daily_quotes_page' => '1',
				),
			),
			true
		);

		if ( is_wp_error( $page_id ) || ! $page_id ) {
			return 0;
		}

		update_option( Penalis_Daily_Quotes::OPTION_PAGE_ID, (int) $page_id, false );
		update_option( Penalis_Daily_Quotes::OPTION_PAGE_OWNED, '1', false );

		return (int) $page_id;
	}

	/**
	 * Create the public writer guide page (`/panduan/`) if it does not exist.
	 *
	 * Existing pages are never modified. If a page with the preferred slug
	 * already holds the shortcode, its ID is stored without marking it as
	 * plugin-created so opt-in uninstall leaves it alone.
	 *
	 * @return int Page ID, or 0 on failure.
	 */
	public static function ensure_writer_guide_page() {
		$existing_id = (int) get_option( Penalis_Writer_Guide::OPTION_PAGE_ID, 0 );

		if ( $existing_id > 0 ) {
			$existing = get_post( $existing_id );
			if ( $existing && 'page' === $existing->post_type && 'trash' !== $existing->post_status ) {
				return $existing_id;
			}
		}

		if ( function_exists( 'get_page_by_path' ) ) {
			$slug_match = get_page_by_path( self::WRITER_GUIDE_SLUG, OBJECT, 'page' );
			if (
				$slug_match instanceof WP_Post &&
				'trash' !== $slug_match->post_status &&
				false !== strpos( (string) $slug_match->post_content, '[' . Penalis_Writer_Guide::SHORTCODE . ']' )
			) {
				update_option( Penalis_Writer_Guide::OPTION_PAGE_ID, (int) $slug_match->ID, false );
				return (int) $slug_match->ID;
			}
		}

		$page_id = wp_insert_post(
			array(
				'post_title'     => 'Panduan Penulis',
				'post_name'      => self::WRITER_GUIDE_SLUG,
				'post_content'   => '[' . Penalis_Writer_Guide::SHORTCODE . ']',
				'post_status'    => 'publish',
				'post_type'      => 'page',
				'comment_status' => 'closed',
				'ping_status'    => 'closed',
				'post_author'    => self::acting_admin_id(),
				'meta_input'     => array(
					'_penalis_guide_page' => '1',
				),
			),
			true
		);

		if ( is_wp_error( $page_id ) || ! $page_id ) {
			return 0;
		}

		update_option( Penalis_Writer_Guide::OPTION_PAGE_ID, (int) $page_id, false );
		update_option( Penalis_Writer_Guide::OPTION_PAGE_OWNED, '1', false );

		return (int) $page_id;
	}

	/**
	 * Rename a plugin-managed dashboard page created under the legacy slug.
	 *
	 * Only pages this plugin created are touched, and only when the preferred
	 * slug is free; anything else is left alone.
	 *
	 * @param WP_Post $page Dashboard page.
	 * @return void
	 */
	private static function maybe_migrate_slug( $page ) {
		if ( self::SLUG === $page->post_name || self::LEGACY_SLUG !== $page->post_name ) {
			return;
		}

		if ( '1' !== (string) get_option( 'penalis_dashboard_page_created_by_plugin', '0' ) ) {
			return;
		}

		$conflict = get_page_by_path( self::SLUG, OBJECT, 'page' );

		if ( $conflict && (int) $conflict->ID !== (int) $page->ID ) {
			return;
		}

		wp_update_post(
			array(
				'ID'        => (int) $page->ID,
				'post_name' => self::SLUG,
			)
		);
	}

	/**
	 * Current administrator ID, falling back to the first administrator.
	 *
	 * @return int
	 */
	private static function acting_admin_id() {
		$current = get_current_user_id();
		if ( $current > 0 && user_can( $current, 'manage_options' ) ) {
			return $current;
		}

		$admins = get_users(
			array(
				'role'   => 'administrator',
				'number' => 1,
				'fields' => 'ID',
			)
		);

		return ! empty( $admins ) ? (int) $admins[0] : 0;
	}
}
