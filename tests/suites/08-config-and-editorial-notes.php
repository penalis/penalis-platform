<?php
/**
 * Centralized Penalis_Config store and two-way editorial writer notes tests.
 *
 * @package Penalis_Platform
 */

/* -------------------------------------------------------------------------
 * Centralized configuration store (Penalis_Config — Phase 2 high-priority)
 * ---------------------------------------------------------------------- */

penalis_reset();

// 1. General & Pages sanitization and defaults.
$cfg_general_default = Penalis_Config::general();
penalis_same( '/ketentuan-layanan/', $cfg_general_default['terms_url'], 'General config defaults terms URL.' );
penalis_same( '/kebijakan-privasi/', $cfg_general_default['privacy_url'], 'General config defaults privacy URL.' );
penalis_same( '/kontak/', $cfg_general_default['contact_url'], 'General config defaults contact URL.' );
penalis_same( true, $cfg_general_default['use_author_archive_template'], 'Author archive template is enabled by default.' );

$cfg_general_clean = Penalis_Config::sanitize_general(
	array(
		'terms_url'                   => 'javascript:alert(1)',
		'privacy_url'                 => '/privasi-baru/',
		'contact_url'                 => '/hubungi-kami/',
		'authors_directory_url'       => '/kontributor/',
		'use_author_archive_template' => false,
	)
);
penalis_same( '/ketentuan-layanan/', $cfg_general_clean['terms_url'], 'Unsafe javascript: scheme in terms_url falls back to default.' );
penalis_same( '/privasi-baru/', $cfg_general_clean['privacy_url'], 'Relative site path is accepted for privacy_url.' );
penalis_same( '/hubungi-kami/', $cfg_general_clean['contact_url'], 'Relative site path is accepted for contact_url.' );
$cfg_contact_unsafe = Penalis_Config::sanitize_general( array( 'contact_url' => 'javascript:alert(1)' ) );
penalis_same( '/kontak/', $cfg_contact_unsafe['contact_url'], 'Unsafe javascript: scheme in contact_url falls back to default.' );
penalis_same( false, $cfg_general_clean['use_author_archive_template'], 'Bundled template toggle can be disabled.' );

update_option( Penalis_Config::OPTION_GENERAL, $cfg_general_clean, false );
penalis_same( '/hubungi-kami/', Penalis_Config::frontend_config()['contactUrl'], 'Configured contact_url is exported in frontend_config().' );
penalis_same( false, Penalis_Author_Archive::is_enabled(), 'Author archive template toggle drives Penalis_Author_Archive::is_enabled().' );
penalis_assert( false !== strpos( Penalis_Author_Archive::directory_url(), '/kontributor/' ), 'Configured authors_directory_url drives Penalis_Author_Archive::directory_url().' );

// 2. Email branding sanitization and HTML output.
$cfg_email_clean = Penalis_Config::sanitize_email_branding(
	array(
		'logo_url'      => 'https://penalis.com/logo-baru.png',
		'contact_email' => 'redaksi@penalis.com',
		'footer_text'   => 'Kontak kami di {email_kontak}.',
		'button_color'  => '#123456',
		'link_color'    => 'not-a-color',
	)
);
penalis_same( '#123456', $cfg_email_clean['button_color'], 'Valid hex color is accepted for email CTA buttons.' );
penalis_same( Penalis_Config::DEFAULT_LINK_COLOR, $cfg_email_clean['link_color'], 'Invalid hex color falls back to default link color.' );
update_option( Penalis_Config::OPTION_EMAIL_BRANDING, $cfg_email_clean, false );
$branded_email_html = Penalis_Email_Template::render( "Halo\n\nhttps://penalis.com/dashboard/" );
penalis_assert( false !== strpos( $branded_email_html, 'https://penalis.com/logo-baru.png' ), 'Rendered email uses configured logo URL.' );
penalis_assert( false !== strpos( $branded_email_html, 'background-color:#123456' ), 'Rendered email applies configured button color.' );
penalis_assert( false !== strpos( $branded_email_html, 'mailto:redaksi@penalis.com' ), 'Rendered email replaces {email_kontak} with configured contact email.' );

// 3. Editorial rules & #KalimatHariIni sanitization and clamping.
$cfg_editorial = Penalis_Config::sanitize_editorial(
	array(
		'require_thumbnail'       => false,
		'min_tags'                => 99,
		'draft_revisions'         => 500,
		'allowed_image_types'     => array( 'jpeg', 'svg', 'webp' ),
		'quote_enabled'           => false,
		'quote_max_length'        => 10,
		'quote_max_lines'         => 12,
		'quote_ttl_hours'         => 999,
		'quote_daily_limit'       => 0,
		'quote_removal_presets'   => "Alasan Satu\n\n  Alasan   Dua  \nAlasan Satu",
	)
);
penalis_same( false, $cfg_editorial['require_thumbnail'], 'Editorial thumbnail requirement can be disabled.' );
penalis_same( 10, $cfg_editorial['min_tags'], 'min_tags is clamped at upper bound 10.' );
penalis_same( 100, $cfg_editorial['draft_revisions'], 'draft_revisions is clamped at upper bound 100.' );
penalis_same( array( 'jpeg', 'webp' ), $cfg_editorial['allowed_image_types'], 'Unsafe upload formats like svg are stripped.' );
penalis_same( 40, $cfg_editorial['quote_max_length'], 'quote_max_length is clamped at lower bound 40.' );
penalis_same( 6, $cfg_editorial['quote_max_lines'], 'quote_max_lines is clamped at upper bound 6.' );
penalis_same( 168, $cfg_editorial['quote_ttl_hours'], 'quote_ttl_hours is clamped at upper bound 168.' );
penalis_same( 1, $cfg_editorial['quote_daily_limit'], 'quote_daily_limit is clamped at lower bound 1.' );
penalis_same( array( 'Alasan Satu', 'Alasan Dua' ), $cfg_editorial['quote_removal_presets'], 'Quote removal presets are trimmed, normalized, and deduplicated.' );

update_option( Penalis_Config::OPTION_EDITORIAL, $cfg_editorial, false );
penalis_editorial_writer( 10 );
$disabled_quote_res = Penalis_Daily_Quotes::publish( 10, 'Halo dunia.' );
penalis_assert( is_wp_error( $disabled_quote_res ) && 'penalis_quote_disabled' === $disabled_quote_res->get_error_code(), 'Publishing #KalimatHariIni is blocked when quote_enabled is false.' );

// 4. Article display (Share bar, Selection Quote Share & Reactions modes).
$cfg_display = Penalis_Config::sanitize_article_display(
	array(
		'auto_append_share_bar'        => true,
		'enable_selection_quote_share' => false,
		'share_bar_title'              => 'Apresiasi Karya Ini',
		'reactions_mode'               => 'like_only',
		'reactions_cookie_days'        => 9999,
	)
);
penalis_same( false, $cfg_display['enable_selection_quote_share'], 'Selection quote share toggle sanitizes boolean overrides.' );
penalis_same( true, Penalis_Config::article_display_defaults()['enable_selection_quote_share'], 'Selection quote share defaults to enabled.' );
penalis_same( 'like_only', $cfg_display['reactions_mode'], 'Reactions mode accepts like_only.' );
penalis_same( 365, $cfg_display['reactions_cookie_days'], 'Reactions cookie days is clamped to 365.' );
update_option( Penalis_Config::OPTION_ARTICLE_DISPLAY, $cfg_display, false );

$react_post = penalis_editorial_post( 991, 10, 'publish', Penalis_Editorial_Policy::STATE_PUBLISHED );
$like_only_html = Penalis_Reactions::render_controls( $react_post, 'bar' );
penalis_assert( false !== strpos( $like_only_html, 'data-reaction="like"' ), 'like_only mode still renders the Like button.' );
penalis_assert( false === strpos( $like_only_html, 'data-reaction="dislike"' ), 'like_only mode omits the Dislike button.' );
$dislike_blocked = Penalis_Reactions::apply_reaction( 991, 'dislike', '' );
penalis_assert( is_wp_error( $dislike_blocked ) && 'penalis_invalid_reaction' === $dislike_blocked->get_error_code(), 'like_only mode rejects dislike requests server-side.' );

update_option( Penalis_Config::OPTION_ARTICLE_DISPLAY, array( 'reactions_mode' => 'off' ), false );
penalis_same( '', Penalis_Reactions::render_controls( $react_post, 'bar' ), 'off mode suppresses reaction controls completely.' );
$off_blocked = Penalis_Reactions::apply_reaction( 991, 'like', '' );
penalis_assert( is_wp_error( $off_blocked ) && 'penalis_reactions_disabled' === $off_blocked->get_error_code(), 'off mode rejects all reaction requests server-side.' );

// 5. Phase 3: Account policy clamping & enforcement.
$cfg_account = Penalis_Config::sanitize_account(
	array(
		'min_password'          => 3,
		'max_bio'               => 5000,
		'avatar_max_mb'         => 50,
		'avatar_output_size'    => 999,
		'avatar_output_quality' => 10,
		'avatar_min_edge'       => 10,
	)
);
penalis_same( 8, $cfg_account['min_password'], 'min_password hard-clamps at lower bound 8.' );
penalis_same( 1000, $cfg_account['max_bio'], 'max_bio hard-clamps at upper bound 1000.' );
penalis_same( 10, $cfg_account['avatar_max_mb'], 'avatar_max_mb hard-clamps at upper bound 10.' );
penalis_same( 512, $cfg_account['avatar_output_size'], 'avatar_output_size hard-clamps at upper bound 512.' );
penalis_same( 60, $cfg_account['avatar_output_quality'], 'avatar_output_quality hard-clamps at lower bound 60.' );
penalis_same( 50, $cfg_account['avatar_min_edge'], 'avatar_min_edge hard-clamps at lower bound 50.' );

update_option( Penalis_Config::OPTION_ACCOUNT, array( 'min_password' => 10, 'max_bio' => 120 ), false );
penalis_same( '', Penalis_Policy::validate_password( '1234567890' ), 'Configured min_password=10 accepts a 10-char password.' );
penalis_assert( '' !== Penalis_Policy::validate_password( '123456789' ), 'Configured min_password=10 rejects a 9-char password.' );
$bio_err = Penalis_Policy::validate_profile( array( 'description' => str_repeat( 'a', 121 ) ) );
penalis_assert( isset( $bio_err['description'] ), 'Configured max_bio=120 enforces the 120-char bio limit.' );

// 6. Phase 3: Security (Turnstile per-form, OTP, CDN override) clamping & runtime wiring.
$cfg_security = Penalis_Config::sanitize_security(
	array(
		'turnstile_forms'  => array( 'login' => true, 'register' => false ),
		'otp_ttl_minutes'  => 1,
		'otp_resend_wait'  => 5,
		'otp_max_attempts' => 99,
		'otp_max_issues'   => 12,
		'otp_daily_issues' => 5,
		'asset_base_url'   => 'https://cdn.penalis.com/build/',
	)
);
penalis_same( true, $cfg_security['turnstile_forms']['login'], 'Turnstile per-form preserves enabled login form.' );
penalis_same( false, $cfg_security['turnstile_forms']['register'], 'Turnstile per-form allows disabling register form.' );
penalis_same( 3, $cfg_security['otp_ttl_minutes'], 'otp_ttl_minutes hard-clamps at lower bound 3.' );
penalis_same( 30, $cfg_security['otp_resend_wait'], 'otp_resend_wait hard-clamps at lower bound 30.' );
penalis_same( 10, $cfg_security['otp_max_attempts'], 'otp_max_attempts hard-clamps at upper bound 10.' );
penalis_same( 12, $cfg_security['otp_daily_issues'], 'otp_daily_issues never drops below otp_max_issues.' );
penalis_same( 'https://cdn.penalis.com/build', $cfg_security['asset_base_url'], 'asset_base_url trims trailing slash.' );

update_option( Penalis_Config::OPTION_SECURITY, $cfg_security, false );
$otp_resp = Penalis_Otp::response( 'test-id' );
penalis_same( 180, $otp_resp['expires_in'], 'OTP response reflects configured otp_ttl_minutes (3 min = 180s).' );
penalis_same( 30, $otp_resp['resend_after'], 'OTP response reflects configured otp_resend_wait.' );
penalis_same( 10, $otp_resp['max_attempts'], 'OTP response reflects configured otp_max_attempts.' );
penalis_same( 'https://cdn.penalis.com/build/', Penalis_Dashboard::asset_base_url(), 'Configured asset_base_url overrides dashboard asset base URL.' );

// 7. Phase 3: Performance (cache TTLs, log retention, analytics) clamping & defaults.
$cfg_perf = Penalis_Config::sanitize_performance(
	array(
		'authors_cache_ttl'     => 99999,
		'authors_per_page'      => 5,
		'quotes_cache_ttl'      => 0,
		'email_log_limit'       => 5,
		'notification_limit'    => 999,
		'review_history_limit'  => 999,
		'account_log_limit'     => 5,
		'analytics_weeks'       => 50,
		'analytics_top_authors' => 1,
	)
);
penalis_same( 3600, $cfg_perf['authors_cache_ttl'], 'authors_cache_ttl clamps at 3600.' );
penalis_same( 12, $cfg_perf['authors_per_page'], 'authors_per_page clamps at 12.' );
penalis_same( 0, $cfg_perf['quotes_cache_ttl'], 'quotes_cache_ttl allows 0 to disable caching.' );
penalis_same( 20, $cfg_perf['email_log_limit'], 'email_log_limit clamps at 20.' );
penalis_same( 200, $cfg_perf['notification_limit'], 'notification_limit clamps at 200.' );
penalis_same( 200, $cfg_perf['review_history_limit'], 'review_history_limit clamps at 200.' );
penalis_same( 10, $cfg_perf['account_log_limit'], 'account_log_limit clamps at 10.' );
penalis_same( 26, $cfg_perf['analytics_weeks'], 'analytics_weeks clamps at 26.' );
penalis_same( 3, $cfg_perf['analytics_top_authors'], 'analytics_top_authors clamps at 3.' );
penalis_assert( count( Penalis_Config::all_option_names() ) === 14, 'Penalis_Config exports all 7 option groups plus 7 audit keys for uninstall.' );

// 8. SPA mount point includes notranslate protections against browser auto-translate DOM mutations.
$spa_mount_html = Penalis_Dashboard::render_spa_mount(
	'penalis-dashboard-root',
	'Aset dashboard Penalis tidak ditemukan.',
	'Dashboard Penulis memerlukan JavaScript.'
);
penalis_assert(
	false !== strpos( $spa_mount_html, 'class="penalis-dashboard-root notranslate"' ),
	'render_spa_mount() adds the notranslate class to the SPA root.'
);
penalis_assert(
	false !== strpos( $spa_mount_html, 'translate="no"' ),
	'render_spa_mount() adds translate="no" to the SPA root.'
);

// 9. Penalis Event open-registration announcement bridge on the writer dashboard.
penalis_same(
	null,
	Penalis_Dashboard::open_event_announcement(),
	'open_event_announcement() returns null gracefully when penalis-event is not loaded.'
);

$penalis_event_sanitized = Penalis_Dashboard::sanitize_open_event_payload(
	array(
		'id'             => 7,
		'seriesName'     => '  Hari Raya Tulisan  ',
		'name'           => 'Fragmen 2',
		'dateLabel'      => 'Minggu, 15 Des 2026',
		'timeLabel'      => '13:00 – 17:00 WIB',
		'venue'          => 'Kedai Buku Bandung',
		'remainingSeats' => -3,
		'capacity'       => 40,
		'thumbnailUrl'   => 'https://media.penalis.com/wp-content/uploads/2026/12/fragmen-2.jpg',
		'url'            => 'https://penalis.com/event/hari-raya-tulisan/fragmen-2/',
	)
);
penalis_assert( is_array( $penalis_event_sanitized ), 'sanitize_open_event_payload() accepts a valid open event.' );
penalis_same( 'Hari Raya Tulisan', $penalis_event_sanitized['seriesName'], 'Series name is trimmed and sanitized.' );
penalis_same( 0, $penalis_event_sanitized['remainingSeats'], 'Negative remainingSeats clamps to 0.' );
penalis_same(
	'https://media.penalis.com/wp-content/uploads/2026/12/fragmen-2.jpg',
	$penalis_event_sanitized['thumbnailUrl'],
	'sanitize_open_event_payload() preserves offloaded cross-origin R2 thumbnail URLs.'
);
penalis_same(
	null,
	Penalis_Dashboard::sanitize_open_event_payload( array( 'id' => 7, 'name' => '', 'url' => 'https://penalis.com/event/' ) ),
	'sanitize_open_event_payload() rejects payloads with an empty edition name.'
);

$penalis_event_filter_cb = static function () {
	return array(
		'id'             => 9,
		'seriesName'     => 'Bahas Karya',
		'name'           => 'Fragmen 4',
		'dateLabel'      => 'Sabtu, 21 Des 2026',
		'timeLabel'      => '14:00 – 16:30 WIB',
		'venue'          => 'Perpustakaan Kota',
		'remainingSeats' => 8,
		'capacity'       => 30,
		'url'            => 'https://penalis.com/event/bahas-karya/fragmen-4/',
	);
};
add_filter( 'penalis_platform_open_event', $penalis_event_filter_cb );
$penalis_event_via_filter = Penalis_Dashboard::open_event_announcement();
penalis_assert( is_array( $penalis_event_via_filter ), 'open_event_announcement() honors penalis_platform_open_event filter overrides.' );
penalis_same( 8, $penalis_event_via_filter['remainingSeats'], 'Filtered open event preserves remainingSeats.' );
remove_filter( 'penalis_platform_open_event', $penalis_event_filter_cb );

$penalis_event_suppress_cb = static function () {
	return false;
};
add_filter( 'penalis_platform_open_event', $penalis_event_suppress_cb );
penalis_same(
	null,
	Penalis_Dashboard::open_event_announcement(),
	'Returning false from penalis_platform_open_event suppresses the banner.'
);
remove_filter( 'penalis_platform_open_event', $penalis_event_suppress_cb );

// 10. Writer dashboard onboarding checklist dismissal persistence and REST endpoint.
penalis_reset();
$GLOBALS['wpdb'] = new Penalis_Test_WPDB();
penalis_auth_writer( 88 );
$GLOBALS['penalis_test_current_user'] = 88;

penalis_same(
	false,
	Penalis_Account_Status::is_onboarding_dismissed( 88 ),
	'Writer onboarding dismissal defaults to false.'
);
$onboarding_before = Penalis_Rest_Api::get_account()->get_data();
penalis_same(
	false,
	$onboarding_before['onboardingDismissed'],
	'Account payload reports onboardingDismissed=false before dismissal.'
);
penalis_assert(
	null === penalis_guard( 88, '/penalis/v1/account/onboarding/dismiss', 'POST' ),
	'An active writer is allowed to POST /penalis/v1/account/onboarding/dismiss.'
);

$onboarding_response = Penalis_Rest_Api::dismiss_onboarding();
penalis_assert( $onboarding_response instanceof WP_REST_Response, 'dismiss_onboarding() returns a REST response.' );
$onboarding_after = $onboarding_response->get_data();
penalis_same(
	true,
	$onboarding_after['onboardingDismissed'],
	'dismiss_onboarding() returns updated account payload with onboardingDismissed=true.'
);
penalis_same(
	true,
	Penalis_Account_Status::is_onboarding_dismissed( 88 ),
	'dismiss_onboarding() persists _penalis_onboarding_dismissed user meta.'
);

Penalis_Account_Status::set_onboarding_dismissed( 88, false );
penalis_same(
	false,
	Penalis_Account_Status::is_onboarding_dismissed( 88 ),
	'set_onboarding_dismissed( ..., false ) clears the dismissal flag.'
);

$GLOBALS['penalis_test_users'][89] = new WP_User( 89, array( 'subscriber' ) );
Penalis_Account_Status::initialize_pending( 89 );
$pending_dismiss_guard = penalis_guard( 89, '/penalis/v1/account/onboarding/dismiss', 'POST' );
penalis_assert( is_wp_error( $pending_dismiss_guard ), 'A pending account cannot dismiss writer onboarding.' );
penalis_same( 'penalis_account_inactive', $pending_dismiss_guard->get_error_code(), 'Pending onboarding dismissal returns penalis_account_inactive.' );

// 11. Public writer guide (/panduan/, [penalis_panduan]), live config sync, and page setup.
penalis_reset();
$guide_defaults = Penalis_Config::general_defaults();
penalis_same( true, $guide_defaults['use_guide_template'], 'use_guide_template defaults to true.' );
$guide_sanitized = Penalis_Config::sanitize_general( array( 'use_guide_template' => false ) );
penalis_same( false, $guide_sanitized['use_guide_template'], 'sanitize_general() persists use_guide_template=false.' );

penalis_same(
	'https://example.com/panduan/',
	Penalis_Writer_Guide::page_url(),
	'page_url() falls back to /panduan/ when no guide page option is set.'
);
penalis_same(
	'https://example.com/panduan/#ubah-password',
	Penalis_Writer_Guide::page_url( array(), 'ubah-password' ),
	'page_url() appends sanitized section anchors.'
);
penalis_same(
	'https://example.com/kontak/',
	Penalis_Writer_Guide::resolve_site_link( '/kontak/' ),
	'resolve_site_link() expands relative paths against home_url().'
);
penalis_same(
	'https://help.penalis.com/kontak',
	Penalis_Writer_Guide::resolve_site_link( 'https://help.penalis.com/kontak' ),
	'resolve_site_link() preserves absolute HTTPS URLs.'
);

update_option(
	Penalis_Config::OPTION_ACCOUNT,
	Penalis_Config::sanitize_account(
		array(
			'min_password' => 14,
			'max_bio'      => 240,
		)
	)
);
update_option(
	Penalis_Config::OPTION_EDITORIAL,
	Penalis_Config::sanitize_editorial(
		array(
			'require_thumbnail' => true,
			'min_tags'          => 3,
			'quote_enabled'     => true,
			'quote_max_length'  => 180,
		)
	)
);
update_option( 'penalis_registration_enabled', '1' );

$guide_ctx = Penalis_Writer_Guide::build_context();
penalis_same( 14, $guide_ctx['min_password'], 'Guide context reflects live min_password config.' );
penalis_same( 240, $guide_ctx['max_bio'], 'Guide context reflects live max_bio config.' );
penalis_same( true, $guide_ctx['require_thumbnail'], 'Guide context reflects live require_thumbnail config.' );
penalis_same( 3, $guide_ctx['min_tags'], 'Guide context reflects live min_tags config.' );
penalis_same( true, $guide_ctx['quote_enabled'], 'Guide context reflects live quote_enabled config.' );

$guide_html = Penalis_Writer_Guide::render_shortcode();
penalis_assert( false !== strpos( $guide_html, 'class="penalis-guide-root"' ), 'render_shortcode() renders the scoped guide root.' );
penalis_assert( false !== strpos( $guide_html, '14 karakter' ), 'Rendered guide reflects live min_password value.' );
penalis_assert( false !== strpos( $guide_html, '240 karakter' ), 'Rendered guide reflects live max_bio value.' );
penalis_assert( false !== strpos( $guide_html, 'Wajib menambahkan minimal 3 tag.' ), 'Rendered guide reflects live min_tags rule.' );
penalis_assert( false !== strpos( $guide_html, 'id="kalimat-hari-ini"' ), 'Rendered guide includes #KalimatHariIni section when enabled.' );
penalis_assert( false !== strpos( $guide_html, 'Daftar Jadi Penulis' ), 'Rendered guide shows registration CTA when registration is open.' );

update_option(
	Penalis_Config::OPTION_EDITORIAL,
	Penalis_Config::sanitize_editorial( array( 'quote_enabled' => false ) )
);
update_option( 'penalis_registration_enabled', '0' );
$guide_html_restricted = Penalis_Writer_Guide::render_shortcode();
penalis_assert( false === strpos( $guide_html_restricted, 'id="kalimat-hari-ini"' ), 'Rendered guide hides #KalimatHariIni section when disabled.' );
penalis_assert( false !== strpos( $guide_html_restricted, 'Pendaftaran penulis baru sedang ditutup sementara' ), 'Rendered guide shows closed-registration notice when registration is disabled.' );

$created_guide_id = Penalis_Activator::ensure_writer_guide_page();
penalis_assert( $created_guide_id > 0, 'ensure_writer_guide_page() creates the /panduan/ page.' );
penalis_same( $created_guide_id, Penalis_Writer_Guide::page_id(), 'ensure_writer_guide_page() stores penalis_guide_page_id.' );
penalis_same( $created_guide_id, Penalis_Activator::ensure_writer_guide_page(), 'ensure_writer_guide_page() is idempotent.' );

// 12. Pending email-change 1-hour TTL expiration, legacy cleanup, and explicit cancel.
penalis_reset();
$GLOBALS['wpdb'] = new Penalis_Test_WPDB();
penalis_auth_writer( 90 );
$GLOBALS['penalis_test_users'][90]->user_email = 'lama90@example.com';
$GLOBALS['penalis_test_users'][90]->user_pass  = 'hash:PasswordKuat90!';
$GLOBALS['penalis_test_current_user']          = 90;

$cancel_req_result = Penalis_Email_Change::request( 90, 'baru90@example.com', 'PasswordKuat90!' );
penalis_assert( is_array( $cancel_req_result ), 'Email change request issues a challenge.' );
$cancel_challenge_id = (string) $cancel_req_result['challenge_id'];
$cancel_code         = penalis_last_code();
penalis_same( 'baru90@example.com', Penalis_Account_Status::get_pending_email( 90 ), 'Pending email is visible before cancellation.' );
penalis_assert(
	(int) get_user_meta( 90, Penalis_Account_Status::META_EMAIL_CHANGE_EXPIRES, true ) > time(),
	'set_pending_email() stores a future expiration timestamp.'
);
penalis_assert(
	null === penalis_guard( 90, '/penalis/v1/account/email', 'DELETE' ),
	'DELETE /penalis/v1/account/email is permitted by the REST access guard.'
);

$cancel_resp = Penalis_Rest_Api::cancel_email_change();
penalis_assert( $cancel_resp instanceof WP_REST_Response, 'cancel_email_change() returns a REST response.' );
penalis_same( '', $cancel_resp->get_data()['pendingEmail'], 'cancel_email_change() clears pendingEmail in the account payload.' );
penalis_same( '', Penalis_Account_Status::get_pending_email( 90 ), 'Pending email meta is removed after cancellation.' );
penalis_same( '', Penalis_Otp::current( 'email_change', 90 ), 'Active email_change OTP is invalidated after cancellation.' );

$confirm_after_cancel = Penalis_Email_Change::confirm( 90, $cancel_challenge_id, $cancel_code );
penalis_assert( is_wp_error( $confirm_after_cancel ), 'A previously issued OTP code cannot be confirmed after cancellation.' );
penalis_same( 'lama90@example.com', $GLOBALS['penalis_test_users'][90]->user_email, 'Account email stays unchanged after cancelled confirmation attempt.' );

// Automatic expiration after the 1-hour pending TTL clears stale state and blocks passwordless resend.
Penalis_Account_Status::set_pending_email( 90, 'kadaluarsa@example.com' );
update_user_meta( 90, Penalis_Account_Status::META_EMAIL_CHANGE_EXPIRES, time() - 5 );
penalis_same( '', Penalis_Account_Status::get_pending_email( 90 ), 'Expired pending email is automatically cleared on read.' );
penalis_same( '', (string) get_user_meta( 90, Penalis_Account_Status::META_EMAIL_CHANGE_NEW, true ), 'Expired pending email meta is deleted.' );
$resend_after_expiry = Penalis_Email_Change::resend( 90 );
penalis_assert( is_wp_error( $resend_after_expiry ), 'Resend refuses an expired pending email change.' );
penalis_same( 'penalis_email_change_missing', $resend_after_expiry->get_error_code(), 'Resend returns penalis_email_change_missing after TTL expiry.' );

// Legacy pre-TTL pending email without an active OTP is automatically cleaned up.
update_user_meta( 90, Penalis_Account_Status::META_EMAIL_CHANGE_NEW, 'legacy_stale@example.com' );
delete_user_meta( 90, Penalis_Account_Status::META_EMAIL_CHANGE_EXPIRES );
penalis_same( '', Penalis_Account_Status::get_pending_email( 90 ), 'Legacy pre-TTL pending email with no active OTP is cleaned up automatically.' );

penalis_reset();

/* -------------------------------------------------------------------------
 * Two-way editorial notes (writer message on submit/resubmit)
 * ---------------------------------------------------------------------- */

// Policy validation for optional writer note length (max 1,000 UTF-8 characters).
penalis_assert(
	Penalis_Editorial_Policy::is_valid_writer_note( '' ),
	'Empty writer note is valid (optional).'
);
penalis_assert(
	Penalis_Editorial_Policy::is_valid_writer_note( str_repeat( 'a', Penalis_Editorial_Policy::WRITER_NOTE_MAX_LENGTH ) ),
	'Writer note at exact 1,000-character limit is valid.'
);
penalis_assert(
	! Penalis_Editorial_Policy::is_valid_writer_note( str_repeat( 'a', Penalis_Editorial_Policy::WRITER_NOTE_MAX_LENGTH + 1 ) ),
	'Writer note exceeding 1,000 characters is rejected by policy.'
);

$over_limit_verdict = Penalis_Editorial_Policy::evaluate_action(
	array(
		'state'    => Penalis_Editorial_Policy::STATE_DRAFT,
		'action'   => Penalis_Editorial_Policy::ACTION_SUBMIT,
		'is_owner' => true,
		'feedback' => str_repeat( 'b', Penalis_Editorial_Policy::WRITER_NOTE_MAX_LENGTH + 1 ),
	)
);
penalis_assert( ! $over_limit_verdict['allowed'], 'evaluate_action() blocks submit when writer note exceeds 1,000 characters.' );

// Full 2-way workflow cycle: submit with note -> Senator sees note in meta, notification, and email ->
// Senator requests changes (clears active writer note, keeps history) -> writer resubmits with revision note.
penalis_auth_writer( 95 );
$GLOBALS['penalis_test_users'][95]->display_name = 'Penulis Dua Arah';
$GLOBALS['penalis_test_users'][95]->user_email   = 'penulis95@example.com';

$GLOBALS['penalis_test_users'][96]               = new WP_User( 96, array( 'administrator' ) );
$GLOBALS['penalis_test_users'][96]->user_login   = 'senator96';
$GLOBALS['penalis_test_users'][96]->display_name = 'Senator Kurator';
$GLOBALS['penalis_test_users'][96]->user_email   = 'senator96@example.com';

penalis_editorial_post( 950, 95, 'draft' );
$GLOBALS['penalis_test_posts'][950]->post_title   = 'Esai Senja di Pelabuhan';
$GLOBALS['penalis_test_posts'][950]->post_content = '<p>Isi karya tulis lengkap untuk pengujian komunikasi dua arah.</p>';
$GLOBALS['penalis_test_mail']                     = array();

$submit_note_result = Penalis_Editorial_Workflow::apply(
	950,
	Penalis_Editorial_Policy::ACTION_SUBMIT,
	array(
		'actor_id' => 95,
		'feedback' => 'Halo Senator, tulisan ini terinspirasi dari perjalanan laut kemarin.',
	)
);
penalis_assert( ! is_wp_error( $submit_note_result ), 'Submitting with an optional writer note succeeds.' );
penalis_same(
	'Halo Senator, tulisan ini terinspirasi dari perjalanan laut kemarin.',
	Penalis_Editorial_Workflow::get_writer_note( 950 ),
	'Active writer note meta is persisted on submit.'
);

$history_after_submit = Penalis_Editorial_Workflow::get_history( 950 );
penalis_same(
	'Halo Senator, tulisan ini terinspirasi dari perjalanan laut kemarin.',
	$history_after_submit[0]['feedback'],
	'Writer note is recorded in review history on submit.'
);

// Senator dashboard notification includes writer note, while writer confirmation stays clean.
$senator_notifs = Penalis_Editorial_Notifications::get_for_user( 96 );
$writer_notifs  = Penalis_Editorial_Notifications::get_for_user( 95 );
penalis_same(
	'Halo Senator, tulisan ini terinspirasi dari perjalanan laut kemarin.',
	$senator_notifs[0]['feedback'],
	'Senator dashboard notification carries the writer note.'
);
penalis_assert(
	false !== strpos( $senator_notifs[0]['message'], 'Pesan penulis:' ),
	'Senator dashboard notification message includes the writer note preview.'
);
penalis_same(
	'',
	$writer_notifs[0]['feedback'],
	'Writer own submission confirmation notification does not echo their own note.'
);

// Senator email includes the formatted writer note block.
penalis_assert( ! empty( $GLOBALS['penalis_test_mail'] ), 'Submission email is dispatched to Senator.' );
$submit_mail_body = (string) $GLOBALS['penalis_test_mail'][0][2];
penalis_assert(
	false !== strpos( $submit_mail_body, 'Pesan penulis:' ) && false !== strpos( $submit_mail_body, 'terinspirasi dari perjalanan laut kemarin' ),
	'Submission email body includes Pesan penulis block when provided.'
);

// Reviewer decision clears active writer note while keeping it in history.
$req_changes_res = Penalis_Editorial_Workflow::apply(
	950,
	Penalis_Editorial_Policy::ACTION_REQUEST_CHANGES,
	array(
		'actor_id'       => 96,
		'expected_cycle' => 1,
		'feedback'       => 'Mohon rapikan paragraf penutup ya.',
	)
);
penalis_assert( ! is_wp_error( $req_changes_res ), 'Senator request_changes succeeds.' );
penalis_same( '', Penalis_Editorial_Workflow::get_writer_note( 950 ), 'Active writer note is cleared after reviewer decision.' );
penalis_same( 'Mohon rapikan paragraf penutup ya.', Penalis_Editorial_Workflow::get_feedback( 950 ), 'Reviewer feedback is stored.' );

// Resubmit without a note: active writer note stays empty and email omits Pesan penulis heading.
$GLOBALS['penalis_test_mail'] = array();
$resubmit_empty               = Penalis_Editorial_Workflow::apply(
	950,
	Penalis_Editorial_Policy::ACTION_RESUBMIT,
	array(
		'actor_id' => 95,
		'feedback' => '',
	)
);
penalis_assert( ! is_wp_error( $resubmit_empty ), 'Resubmitting without a writer note succeeds.' );
penalis_same( '', Penalis_Editorial_Workflow::get_writer_note( 950 ), 'Empty resubmit note keeps writer note meta empty.' );
$resubmit_mail_body = (string) $GLOBALS['penalis_test_mail'][0][2];
penalis_assert(
	false === strpos( $resubmit_mail_body, 'Pesan penulis:' ),
	'Resubmit email omits Pesan penulis heading when writer leaves note empty.'
);

// REST endpoint rejects an over-limit writer note with 422 validation error.
$GLOBALS['penalis_test_current_user'] = 95;
penalis_editorial_post( 951, 95, 'draft' );
$GLOBALS['penalis_test_posts'][951]->post_title   = 'Draft Terlalu Panjang';
$GLOBALS['penalis_test_posts'][951]->post_content = '<p>Isi draft.</p>';
$over_req = new WP_REST_Request( 'POST', '/penalis/v1/articles/951/submit' );
$over_req->set_param( 'id', 951 );
$over_req->set_param( 'note', str_repeat( 'x', Penalis_Editorial_Policy::WRITER_NOTE_MAX_LENGTH + 5 ) );
$over_resp = Penalis_Rest_Api::submit_article( $over_req );
penalis_assert( is_wp_error( $over_resp ), 'REST submit rejects over-limit writer note.' );
penalis_same( 'penalis_validation_error', $over_resp->get_error_code(), 'Over-limit writer note returns penalis_validation_error.' );

penalis_reset();

