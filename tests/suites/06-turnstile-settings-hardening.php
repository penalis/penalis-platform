<?php
/**
 * Turnstile adapter, settings screens, rate limiter, review queue endpoints, and analytics.
 *
 * @package Penalis_Platform
 */

/* -------------------------------------------------------------------------
 * Turnstile adapter (graceful degradation when plugin is inactive)
 * ---------------------------------------------------------------------- */

penalis_same( false, Penalis_Turnstile::is_available(), 'Turnstile is unavailable when Simple Cloudflare Turnstile is not loaded.' );
penalis_same( false, Penalis_Turnstile::is_enabled_for( 'login' ), 'Turnstile login check is disabled when plugin is inactive.' );
penalis_same( false, Penalis_Turnstile::is_enabled_for( 'unknown' ), 'Unknown Turnstile context is always disabled.' );
penalis_same( array( 'enabled' => false ), Penalis_Turnstile::frontend_config(), 'Frontend config disables Turnstile when plugin is inactive.' );
penalis_same( true, Penalis_Turnstile::verify( '', 'register' ), 'Turnstile verification passes through when plugin is inactive.' );

/* -------------------------------------------------------------------------
 * Settings screen: dashboard CAPTCHA switch
 * ---------------------------------------------------------------------- */

penalis_reset();

penalis_same( 'penalis-settings', Penalis_Settings::PAGE_SLUG, 'The settings screen uses the penalis-settings slug.' );
penalis_assert( isset( Penalis_Settings::tabs()['security'] ), 'The settings screen exposes a Keamanan & Batas tab.' );
penalis_same( 'general', (string) array_key_first( Penalis_Settings::tabs() ), 'The Umum & Halaman tab is the first and default tab.' );
penalis_same( true, Penalis_Settings::is_dashboard_captcha_enabled(), 'Dashboard CAPTCHA is enabled when the option has never been saved.' );
penalis_same( '1', Penalis_Settings::sanitize_state( '1' ), 'An explicit "1" keeps the switch enabled.' );
penalis_same( '0', Penalis_Settings::sanitize_state( '0' ), 'An explicit "0" disables the switch.' );
penalis_same( '1', Penalis_Settings::sanitize_state( 'garbage' ), 'A malformed value falls back to enabled.' );
penalis_same( '1', Penalis_Settings::sanitize_state( null ), 'A missing value falls back to enabled.' );

$GLOBALS['penalis_test_options'][ Penalis_Settings::OPTION_CAPTCHA_ENABLED ] = '0';
penalis_same( false, Penalis_Settings::is_dashboard_captcha_enabled(), 'The switch reports disabled when the stored option is "0".' );

$GLOBALS['penalis_test_options'][ Penalis_Settings::OPTION_CAPTCHA_ENABLED ] = '1';
penalis_same( true, Penalis_Settings::is_dashboard_captcha_enabled(), 'The switch reports enabled when the stored option is "1".' );

penalis_same( array(), Penalis_Settings::audit(), 'The audit trail is empty until the switch is changed.' );

/* -------------------------------------------------------------------------
 * Settings screen: tab registry and shared feedback
 * ---------------------------------------------------------------------- */

$penalis_settings_tabs = Penalis_Settings::tabs();

penalis_same(
	array( 'general', 'registration', 'editorial', 'article-display', 'email', 'security', 'data' ),
	array_keys( $penalis_settings_tabs ),
	'The settings screen exposes the 7 grouped tabs in order.'
);

foreach ( $penalis_settings_tabs as $penalis_tab_slug => $penalis_tab_meta ) {
	penalis_assert( '' !== (string) $penalis_tab_meta['label'], 'Tab "' . $penalis_tab_slug . '" has a menu label.' );
	penalis_assert( in_array( $penalis_tab_meta['group'], array( 'main', 'sensitive' ), true ), 'Tab "' . $penalis_tab_slug . '" declares a valid sidebar group.' );
	penalis_assert( is_callable( $penalis_tab_meta['render'] ), 'Tab "' . $penalis_tab_slug . '" points at a callable renderer.' );
}

penalis_same( 'sensitive', $penalis_settings_tabs['security']['group'], 'Security tab lives in the sensitive sidebar group.' );
penalis_same( 'sensitive', $penalis_settings_tabs['data']['group'], 'Data tab lives in the sensitive sidebar group.' );
penalis_same( 'security', Penalis_Settings::resolve_tab( 'captcha' ), 'Legacy captcha tab alias resolves to security.' );
penalis_same( 'security', Penalis_Settings::resolve_tab( 'rate-limit' ), 'Legacy rate-limit tab alias resolves to security.' );
penalis_same( 'registration', Penalis_Settings::resolve_tab( 'avatar' ), 'Legacy avatar tab alias resolves to registration.' );
penalis_same( 'article-display', Penalis_Settings::resolve_tab( 'thumbnail' ), 'Legacy thumbnail tab alias resolves to Tampilan Artikel.' );
penalis_same( 'article-display', Penalis_Settings::resolve_tab( 'views' ), 'Legacy views tab alias resolves to article-display.' );
penalis_same( 'article-display', Penalis_Settings::resolve_tab( 'toc' ), 'Legacy toc tab alias resolves to article-display.' );
penalis_same( 'general', Penalis_Settings::resolve_tab( 'unknown-tab' ), 'Unknown tab slug falls back to the first tab.' );

penalis_same(
	Penalis_Settings::url( array( 'tab' => 'email' ) ),
	Penalis_Email_Settings::tab_url(),
	'The email templates link back to the Email tab on the settings screen.'
);

penalis_same(
	Penalis_Settings::url( array( 'tab' => 'email', 'penalis_message' => 'saved' ) ),
	Penalis_Email_Settings::tab_url( array( 'penalis_message' => 'saved' ) ),
	'The email tab URL accepts extra query arguments.'
);

penalis_same( 'penalis-email-settings', Penalis_Email_Settings::PAGE_SLUG, 'The retired email settings slug is kept so old links can be redirected.' );

penalis_same( 'Pengaturan berhasil disimpan.', Penalis_Settings::message_for( 'saved' ), 'The shell reports a successful save.' );
penalis_same( 'Template email telah dikembalikan ke teks bawaan.', Penalis_Settings::message_for( 'reset_single' ), 'The shell reports a single template reset.' );
penalis_same( 'Semua template email telah dikembalikan ke teks bawaan.', Penalis_Settings::message_for( 'reset_all' ), 'The shell reports a full template reset.' );
penalis_same( 'Foto profil bawaan telah diperbarui.', Penalis_Settings::message_for( 'avatar_saved' ), 'The shell reports a saved default avatar.' );
penalis_same( 'Thumbnail bawaan karya tulis telah diperbarui.', Penalis_Settings::message_for( 'thumbnail_saved' ), 'The shell reports a saved default featured image.' );
penalis_same( 'Thumbnail bawaan karya tulis telah dihapus.', Penalis_Settings::message_for( 'thumbnail_cleared' ), 'The shell reports a cleared default featured image.' );
penalis_same( 'Pengaturan penghitung views berhasil disimpan.', Penalis_Settings::message_for( 'views_saved' ), 'The shell reports saved views settings.' );
penalis_same( 'Data total views dari Post Views Counter telah disinkronkan ke Penalis Platform.', Penalis_Settings::message_for( 'views_migrated' ), 'The shell reports synced PVC views.' );
penalis_same( 'Permintaan telah diselesaikan.', Penalis_Settings::message_for( 'unknown_key' ), 'An unknown message key falls back to a neutral notice.' );
penalis_same( 'Pilih gambar yang valid untuk foto profil bawaan.', Penalis_Settings::error_for( 'avatar_invalid' ), 'The shell explains an invalid avatar selection.' );
penalis_same( 'Pilih gambar yang valid untuk thumbnail bawaan karya tulis.', Penalis_Settings::error_for( 'thumbnail_invalid' ), 'The shell explains an invalid default featured image selection.' );
penalis_same(
	'Terjadi kesalahan saat memproses pengaturan. Silakan coba lagi.',
	Penalis_Settings::error_for( 'unknown_key' ),
	'An unknown error key falls back to a generic error notice.'
);

/* -------------------------------------------------------------------------
 * Turnstile adapter with the plugin configured (site-wide vs dashboard)
 * ---------------------------------------------------------------------- */

if ( ! function_exists( 'cfturnstile_check' ) ) {
	/**
	 * Minimal Simple Cloudflare Turnstile verification double.
	 *
	 * @param string $token  Submitted token.
	 * @param string $action Turnstile action name.
	 * @return array<string,mixed>
	 */
	function cfturnstile_check( $token = '', $action = '' ) {
		return array( 'success' => 'token-ok' === (string) $token );
	}
}

penalis_reset();
$GLOBALS['penalis_test_options']['cfturnstile_key']      = 'site-key';
$GLOBALS['penalis_test_options']['cfturnstile_secret']   = 'secret-key';
$GLOBALS['penalis_test_options']['cfturnstile_tested']   = 'yes';
$GLOBALS['penalis_test_options']['cfturnstile_login']    = '1';
$GLOBALS['penalis_test_options']['cfturnstile_register'] = '1';
$GLOBALS['penalis_test_options']['cfturnstile_reset']    = '1';

penalis_same( true, Penalis_Turnstile::is_available(), 'Turnstile is available once the plugin is installed and configured.' );
penalis_same( true, Penalis_Turnstile::is_dashboard_enabled(), 'The dashboard switch defaults to enabled.' );
penalis_same( true, Penalis_Turnstile::is_enabled_for( 'login' ), 'Login CAPTCHA follows the site-wide Turnstile toggle by default.' );
penalis_same( true, Penalis_Turnstile::has_any_enabled_form(), 'At least one dashboard form uses Turnstile by default.' );
penalis_same( true, Penalis_Turnstile::verify( 'token-ok', 'login' ), 'A valid token passes verification.' );
penalis_assert( is_wp_error( Penalis_Turnstile::verify( '', 'login' ) ), 'A missing token is rejected while the CAPTCHA is active.' );

$enabled_config = Penalis_Turnstile::frontend_config();
penalis_same( true, $enabled_config['enabled'], 'The SPA bootstrap reports CAPTCHA as enabled.' );
penalis_same( 'site-key', $enabled_config['siteKey'], 'The SPA bootstrap carries the Turnstile site key.' );
penalis_same( true, $enabled_config['forms']['login'], 'The SPA bootstrap marks the login form as protected.' );

$GLOBALS['penalis_test_options'][ Penalis_Settings::OPTION_CAPTCHA_ENABLED ] = '0';

foreach ( array( 'login', 'register', 'activate', 'forgot', 'reset' ) as $penalis_turnstile_context ) {
	penalis_same(
		false,
		Penalis_Turnstile::is_enabled_for( $penalis_turnstile_context ),
		'The dashboard switch disables CAPTCHA for the "' . $penalis_turnstile_context . '" form.'
	);
}

penalis_same( false, Penalis_Turnstile::has_any_enabled_form(), 'No dashboard form uses Turnstile while the switch is off.' );
penalis_same( array( 'enabled' => false ), Penalis_Turnstile::frontend_config(), 'The SPA receives an explicit "disabled" bootstrap while the switch is off.' );
penalis_same( true, Penalis_Turnstile::verify( '', 'register' ), 'Verification passes through while the switch is off.' );
penalis_same( true, Penalis_Turnstile::is_available(), 'The Turnstile plugin itself stays available; only the dashboard is silenced.' );

penalis_same( '1', (string) $GLOBALS['penalis_test_options']['cfturnstile_login'], 'Disabling the dashboard CAPTCHA never rewrites the site-wide login toggle.' );
penalis_same( '1', (string) $GLOBALS['penalis_test_options']['cfturnstile_register'], 'Disabling the dashboard CAPTCHA never rewrites the site-wide registration toggle.' );
penalis_same( '1', (string) $GLOBALS['penalis_test_options']['cfturnstile_reset'], 'Disabling the dashboard CAPTCHA never rewrites the site-wide reset toggle.' );

$GLOBALS['penalis_test_options'][ Penalis_Settings::OPTION_CAPTCHA_ENABLED ] = '1';

penalis_same( true, Penalis_Turnstile::is_enabled_for( 'reset' ), 'Turning the switch back on restores the dashboard CAPTCHA immediately.' );

/* -------------------------------------------------------------------------
 * Turnstile availability reasons and the English status card
 * ---------------------------------------------------------------------- */

if ( ! function_exists( 'cfturnstile_whitelisted' ) ) {
	/**
	 * Whitelist double driven by a test flag.
	 *
	 * @return bool
	 */
	function cfturnstile_whitelisted() {
		return ! empty( $GLOBALS['penalis_test_turnstile_whitelisted'] );
	}
}

if ( ! function_exists( 'cfturnstile_is_cloudflare_down' ) ) {
	/**
	 * Outage double driven by a test flag.
	 *
	 * @return bool
	 */
	function cfturnstile_is_cloudflare_down() {
		return ! empty( $GLOBALS['penalis_test_turnstile_down'] );
	}
}

$GLOBALS['penalis_test_turnstile_whitelisted'] = false;
$GLOBALS['penalis_test_turnstile_down']        = false;

penalis_same( 'available', Penalis_Turnstile::availability()['reason'], 'A configured, untampered site reports the "available" reason.' );
penalis_same( true, Penalis_Turnstile::availability()['available'], 'The availability result carries the boolean and the reason together.' );

$penalis_status_rows = Penalis_Settings::turnstile_status_rows();
penalis_same(
	array( 'Plugin', 'Configuration', 'Site key', 'Secret key', 'Protected WordPress forms', 'Current status' ),
	array_column( $penalis_status_rows, 'label' ),
	'The status card labels are English.'
);
penalis_same(
	array( 'Active', 'Keys set and tested', 'Set', 'Set', 'Login, Registration, Password reset', 'Enforcing on this request' ),
	array_column( $penalis_status_rows, 'value' ),
	'The status card describes a fully configured site in English.'
);

// A whitelist match is a bypass, not a configuration problem: this is the case
// that used to read "Aktif, tetapi belum terkonfigurasi" on a protected site.
$GLOBALS['penalis_test_turnstile_whitelisted'] = true;

penalis_same( 'whitelisted', Penalis_Turnstile::availability()['reason'], 'A whitelist match is reported as its own reason.' );
penalis_same( false, Penalis_Turnstile::is_available(), 'Turnstile stays unavailable for the whitelisted request.' );

$penalis_whitelisted_rows = array_column( Penalis_Settings::turnstile_status_rows(), 'value' );

penalis_same( 'Keys set and tested', $penalis_whitelisted_rows[1], 'A whitelist bypass still reports the configuration as complete.' );
penalis_assert(
	false !== strpos( $penalis_whitelisted_rows[5], 'whitelist rule' ),
	'The current status names the whitelist rule instead of claiming the plugin is unconfigured.'
);

$GLOBALS['penalis_test_turnstile_whitelisted'] = false;

// Outage failover bypasses Turnstile only while Cloudflare is actually down.
$GLOBALS['penalis_test_options']['cfturnstile_failover']      = '1';
$GLOBALS['penalis_test_options']['cfturnstile_failsafe_type'] = 'allow';
$GLOBALS['penalis_test_turnstile_down']                       = true;

penalis_same( 'failover', Penalis_Turnstile::availability()['reason'], 'An allowed outage failover is reported as its own reason.' );

$GLOBALS['penalis_test_turnstile_down'] = false;

penalis_same( 'available', Penalis_Turnstile::availability()['reason'], 'A reachable Cloudflare keeps Turnstile enforcing while failover is configured.' );

unset( $GLOBALS['penalis_test_options']['cfturnstile_failover'], $GLOBALS['penalis_test_options']['cfturnstile_failsafe_type'] );

// Unsaved test flag: the keys exist but the third-party plugin refuses to load.
$GLOBALS['penalis_test_options']['cfturnstile_tested'] = 'no';

penalis_same( 'untested', Penalis_Turnstile::availability()['reason'], 'Keys that were never tested are reported as "untested".' );

$penalis_untested_rows = array_column( Penalis_Settings::turnstile_status_rows(), 'value' );

penalis_same( 'Keys saved but not tested yet', $penalis_untested_rows[1], 'The configuration row names the missing test.' );
penalis_same( 'Inactive, the keys have not been tested yet', $penalis_untested_rows[5], 'The current status explains why Turnstile is not loading.' );

$GLOBALS['penalis_test_options']['cfturnstile_tested'] = 'yes';

// Missing key: the one case that really is a configuration problem.
unset( $GLOBALS['penalis_test_options']['cfturnstile_key'] );

penalis_same( 'keys_missing', Penalis_Turnstile::availability()['reason'], 'A missing site key is reported as "keys_missing".' );

$penalis_missing_key_rows = array_column( Penalis_Settings::turnstile_status_rows(), 'value' );

penalis_same( 'Incomplete, the site key or secret key is missing', $penalis_missing_key_rows[1], 'The configuration row names the missing key.' );
penalis_same( 'Missing', $penalis_missing_key_rows[2], 'The site key row reports the key as missing.' );

$GLOBALS['penalis_test_options']['cfturnstile_key'] = 'site-key';

/* -------------------------------------------------------------------------
 * Settings screen: registration switch and uninstall opt-in
 * ---------------------------------------------------------------------- */

penalis_reset();

penalis_same(
	'penalis_registration_enabled',
	Penalis_Settings::OPTION_REGISTRATION_ENABLED,
	'The registration switch writes the option the signup workflow already reads.'
);
penalis_same(
	'penalis_remove_data_on_uninstall',
	Penalis_Settings::OPTION_REMOVE_DATA,
	'The data opt-in writes the option uninstall.php reads.'
);

penalis_same( true, Penalis_Settings::is_registration_enabled(), 'Registration is open by default, matching the activator.' );
penalis_same( false, Penalis_Settings::should_remove_data(), 'Data removal stays off until an administrator opts in.' );
penalis_same( array(), Penalis_Settings::registration_audit(), 'The registration audit trail is empty until the switch is changed.' );
penalis_same( array(), Penalis_Settings::remove_data_audit(), 'The opt-in audit trail is empty until the switch is changed.' );

$GLOBALS['penalis_test_options']['penalis_registration_enabled'] = '0';

penalis_same( false, Penalis_Settings::is_registration_enabled(), 'The settings reader follows a closed registration switch.' );

$penalis_closed_signup = Penalis_Registration::register(
	array(
		'display_name'    => 'Calon Penulis',
		'user_login'      => 'calon_penulis',
		'user_email'      => 'calon@example.com',
		'password'        => 'P@ssw0rdKuat1234!',
		'penalis_consent' => '1',
		'penalis_website' => '',
	)
);

penalis_same(
	'penalis_registration_closed',
	$penalis_closed_signup->get_error_code(),
	'A closed registration rejects signups on the server, not only in the interface.'
);
penalis_same(
	403,
	$penalis_closed_signup->get_error_data()['status'],
	'The closed registration error keeps the 403 status the SPA expects.'
);

$GLOBALS['penalis_test_options']['penalis_registration_enabled'] = '1';

penalis_same( true, Penalis_Settings::is_registration_enabled(), 'Reopening registration restores signups.' );

penalis_same( '0', Penalis_Settings::sanitize_opt_in( '' ), 'A missing opt-in value keeps the data.' );
penalis_same( '0', Penalis_Settings::sanitize_opt_in( 'garbage' ), 'A malformed opt-in value keeps the data.' );
penalis_same( '1', Penalis_Settings::sanitize_opt_in( '1' ), 'An explicit 1 opts in to data removal.' );

$GLOBALS['penalis_test_options']['penalis_remove_data_on_uninstall'] = '1';

penalis_same( true, Penalis_Settings::should_remove_data(), 'The opt-in reader follows a stored 1.' );

penalis_same(
	'Ketik HAPUS pada kolom konfirmasi untuk mengaktifkan penghapusan data.',
	Penalis_Settings::error_for( 'data_confirm' ),
	'The data tab explains the typed confirmation when it is missing.'
);

penalis_same( true, Penalis_Settings::is_data_confirmation_valid( 'HAPUS' ), 'The exact confirmation word is accepted.' );
penalis_same( true, Penalis_Settings::is_data_confirmation_valid( ' hapus ' ), 'Case and surrounding whitespace are ignored.' );
penalis_same( false, Penalis_Settings::is_data_confirmation_valid( '' ), 'An empty confirmation is rejected.' );
penalis_same( false, Penalis_Settings::is_data_confirmation_valid( 'HAPUSKAN' ), 'A longer word is not mistaken for the confirmation.' );

/* -------------------------------------------------------------------------
 * Draft revision limits
 * ---------------------------------------------------------------------- */

$GLOBALS['penalis_test_filters'] = array();

$draft_post              = new WP_Post();
$draft_post->ID          = 501;
$draft_post->post_type   = 'post';
$draft_post->post_status = 'draft';

penalis_same(
	Penalis_Revisions::DRAFT_LIMIT,
	Penalis_Revisions::limit_draft_revisions( -1, $draft_post ),
	'An unlimited site is capped for drafts.'
);
penalis_same(
	Penalis_Revisions::DRAFT_LIMIT,
	Penalis_Revisions::limit_draft_revisions( 500, $draft_post ),
	'A very loose site limit is tightened for drafts.'
);
penalis_same( 5, Penalis_Revisions::limit_draft_revisions( 5, $draft_post ), 'A stricter site limit is kept.' );
penalis_same( 0, Penalis_Revisions::limit_draft_revisions( 0, $draft_post ), 'A site that disabled revisions keeps them disabled.' );

$published_post              = new WP_Post();
$published_post->post_type   = 'post';
$published_post->post_status = 'publish';

penalis_same(
	-1,
	Penalis_Revisions::limit_draft_revisions( -1, $published_post ),
	'Published articles keep the site limit.'
);

$page_post              = new WP_Post();
$page_post->post_type   = 'page';
$page_post->post_status = 'draft';

penalis_same(
	-1,
	Penalis_Revisions::limit_draft_revisions( -1, $page_post ),
	'Other post types keep the site limit.'
);
penalis_same( -1, Penalis_Revisions::limit_draft_revisions( -1, null ), 'A missing post is left alone.' );

Penalis_Revisions::init();

penalis_assert(
	isset( $GLOBALS['penalis_test_filters']['wp_revisions_to_keep'] ),
	'init() hooks the limit to the core revision filter.'
);

add_filter(
	'penalis_draft_revisions',
	static function () {
		return 7;
	}
);

penalis_same( 7, Penalis_Revisions::limit_draft_revisions( -1, $draft_post ), 'The filter can change the draft limit.' );
penalis_same( 5, Penalis_Revisions::limit_draft_revisions( 5, $draft_post ), 'A stricter site limit still wins over the filter.' );

$GLOBALS['penalis_test_filters'] = array();

add_filter(
	'penalis_draft_revisions',
	static function () {
		return 0;
	}
);

penalis_same(
	-1,
	Penalis_Revisions::limit_draft_revisions( -1, $draft_post ),
	'Returning 0 from the filter opts out of the plugin cap instead of disabling revisions.'
);

$GLOBALS['penalis_test_filters'] = array();

/* -------------------------------------------------------------------------
 * Single editorial notification dispatch (hardening)
 * ---------------------------------------------------------------------- */

penalis_reset();
penalis_editorial_writer( 10 );
penalis_editorial_admin( 20 );
penalis_editorial_post( 900, 10, 'draft' );

$GLOBALS['penalis_test_hook_calls'] = 0;
add_action(
	'penalis_editorial_action',
	static function () {
		++$GLOBALS['penalis_test_hook_calls'];
	},
	20,
	6
);

$mails_before = count( $GLOBALS['penalis_test_mail'] );
Penalis_Editorial_Workflow::apply( 900, Penalis_Editorial_Policy::ACTION_SUBMIT, array( 'actor_id' => 10 ) );
penalis_same( 1, $GLOBALS['penalis_test_hook_calls'], 'A workflow action fires the editorial hook exactly once.' );
penalis_assert( count( $GLOBALS['penalis_test_mail'] ) > $mails_before, 'The default listener sends mail through the hook.' );

// Removing the default listener must actually silence notifications: a hidden
// direct call used to re-send them and made the result depend on hook state.
remove_action( 'penalis_editorial_action', array( 'Penalis_Editorial_Notifications', 'handle_editorial_action' ), 10 );
penalis_editorial_post( 901, 10, 'draft' );
$GLOBALS['penalis_test_hook_calls'] = 0;
$mails_before = count( $GLOBALS['penalis_test_mail'] );
Penalis_Editorial_Workflow::apply( 901, Penalis_Editorial_Policy::ACTION_SUBMIT, array( 'actor_id' => 10 ) );
penalis_same( 1, $GLOBALS['penalis_test_hook_calls'], 'The hook still fires after the listener is removed.' );
penalis_same( $mails_before, count( $GLOBALS['penalis_test_mail'] ), 'No direct dispatch bypasses the removed listener.' );

/* -------------------------------------------------------------------------
 * OTP lock partitioning (hardening)
 * ---------------------------------------------------------------------- */

$registration_lock = Penalis_Otp::lock_key( 'registration', 10, 'wp_users' );
penalis_same(
	$registration_lock,
	Penalis_Otp::lock_key( 'email_change', 10, 'wp_users' ),
	'One account keeps a single lock because failure counters and budgets are shared.'
);
penalis_assert(
	false !== strpos( $registration_lock, '_user_10' ),
	'The OTP lock name identifies the account.'
);
penalis_assert(
	$registration_lock !== Penalis_Otp::lock_key( 'registration', 11, 'wp_users' ),
	'Different accounts no longer serialize on one site-wide OTP lock.'
);
penalis_assert(
	$registration_lock !== Penalis_Otp::lock_key( 'registration', 10, 'wp_2_users' ),
	'Different users tables remain isolated.'
);
penalis_assert(
	false !== strpos( Penalis_Otp::lock_key( 'unknown_purpose', 0, 'wp_users' ), '_unknown_anonymous' ),
	'An unresolved user gets a purpose-scoped anonymous lock.'
);

penalis_reset();
$GLOBALS['wpdb'] = new Penalis_Test_WPDB();
penalis_auth_account( 70, Penalis_Policy::STATUS_PENDING_VERIFICATION );
penalis_auth_account( 71, Penalis_Policy::STATUS_PENDING_VERIFICATION );

$GLOBALS['penalis_test_lock_queries'] = array();
$issued_70 = Penalis_Otp::issue( 'registration', 70, 'user70@example.com' );
$code_70   = penalis_last_code();
$query_70  = isset( $GLOBALS['penalis_test_lock_queries'][0] ) ? (string) $GLOBALS['penalis_test_lock_queries'][0] : '';
penalis_assert( false !== strpos( $query_70, '_user_70' ), 'Issuing a code takes the account-scoped lock.' );

$GLOBALS['penalis_test_lock_queries'] = array();
$issued_71 = Penalis_Otp::issue( 'registration', 71, 'user71@example.com' );
$query_71  = isset( $GLOBALS['penalis_test_lock_queries'][0] ) ? (string) $GLOBALS['penalis_test_lock_queries'][0] : '';
penalis_assert( '' !== $query_70 && $query_70 !== $query_71, 'Two concurrent registrations take different advisory locks.' );

$GLOBALS['penalis_test_lock_queries'] = array();
Penalis_Otp::consume(
	'registration',
	(string) $issued_70['challenge_id'],
	$code_70,
	static function () {
		return true;
	}
);
$consume_query = isset( $GLOBALS['penalis_test_lock_queries'][0] ) ? (string) $GLOBALS['penalis_test_lock_queries'][0] : '';
penalis_same( $query_70, $consume_query, 'Consume reuses the same account lock resolved from the challenge locator.' );
unset( $GLOBALS['penalis_test_lock_queries'] );

/* -------------------------------------------------------------------------
 * Notification channel preferences (hardening)
 * ---------------------------------------------------------------------- */

$defaults = Penalis_Editorial_Notifications::normalize_preferences( array() );
penalis_same( true, $defaults['dashboard']['submit'], 'Preferences are opt-out: an absent action stays enabled.' );
penalis_same( true, $defaults['email']['approve'], 'Email notifications are enabled by default.' );
penalis_same(
	6,
	count( $defaults['email'] ),
	'Both channels expose every editorial action.'
);

$normalized = Penalis_Editorial_Notifications::normalize_preferences(
	array(
		'dashboard' => array(
			'submit' => false,
			'reject' => '0',
		),
		'email'     => array(
			'approve'     => 'off',
			'request_changes' => 'false',
		),
	)
);
penalis_same( false, $normalized['dashboard']['submit'], 'An explicit boolean false disables a channel.' );
penalis_same( false, $normalized['dashboard']['reject'], 'The string zero disables a channel.' );
penalis_same( false, $normalized['email']['approve'], 'The string off disables a channel.' );
penalis_same( false, $normalized['email']['request_changes'], 'The string false disables a channel.' );
penalis_same( true, $normalized['email']['submit'], 'An omitted action remains enabled.' );

penalis_reset();
penalis_editorial_writer( 10 );
penalis_editorial_admin( 20 );
penalis_editorial_post( 950, 10, 'draft' );
Penalis_Editorial_Notifications::update_preferences(
	20,
	array(
		'dashboard' => array( 'submit' => false ),
	)
);
penalis_assert( ! Penalis_Editorial_Notifications::wants( 20, 'submit', 'dashboard' ), 'A disabled dashboard action is refused.' );
penalis_assert( Penalis_Editorial_Notifications::wants( 20, 'submit', 'email' ), 'A partial save does not disable the other channel.' );
penalis_same(
	false,
	Penalis_Editorial_Notifications::record_for_user( 20, get_post( 950 ), Penalis_Editorial_Policy::ACTION_SUBMIT ),
	'No dashboard notification is stored for an opted-out action.'
);

Penalis_Editorial_Notifications::update_preferences( 10, array( 'email' => array( 'approve' => false ) ) );
$mails_before = count( $GLOBALS['penalis_test_mail'] );
Penalis_Emails::send_editorial_decision_notification( 950, Penalis_Editorial_Policy::ACTION_APPROVE, 'Catatan.' );
penalis_same( $mails_before, count( $GLOBALS['penalis_test_mail'] ), 'A decision email is skipped when the author opted out.' );

$GLOBALS['penalis_test_current_user'] = 10;
$preferences_request = new WP_REST_Request(
	'POST',
	'/penalis/v1/notifications/preferences',
	array(
		'dashboard' => array( 'submit' => false ),
		'email'     => array( 'reject' => '0' ),
	)
);
$preferences_response = Penalis_Rest_Api::save_notification_preferences( $preferences_request );
$preferences_data     = $preferences_response->get_data();
penalis_same( false, $preferences_data['preferences']['dashboard']['submit'], 'The REST endpoint persists dashboard opt-outs.' );
penalis_same( false, $preferences_data['preferences']['email']['reject'], 'The REST endpoint persists email opt-outs.' );
penalis_same( true, $preferences_data['preferences']['email']['submit'], 'The REST endpoint keeps unsent actions enabled.' );

// Email delivery log: every attempt is kept, newest first, capped, and never
// stores a one-time secret.
Penalis_Email_Log::clear();

$log_sent = Penalis_Email_Log::record(
	array(
		'to'       => 'penulis@example.com',
		'template' => 'editorial_approve',
		'subject'  => 'Karya tulis kamu disetujui',
		'status'   => Penalis_Email_Log::STATUS_SENT,
		'vars'     => array(
			'{judul_karya}'  => 'Puisi Senja',
			'{nama_penulis}' => 'Siti',
		),
		'user_id'  => 10,
		'post_id'  => 500,
	)
);
penalis_same( Penalis_Email_Log::STATUS_SENT, $log_sent['status'], 'A successful attempt is stored as sent.' );
penalis_assert( ! empty( $log_sent['resendable'] ), 'An entry without a secret can be resent.' );
penalis_same( 'penulis@example.com', $log_sent['to'], 'The recipient is stored.' );

$log_secret = Penalis_Email_Log::record(
	array(
		'to'       => 'baru@example.com',
		'template' => 'otp_registration',
		'subject'  => 'Kode verifikasi',
		'status'   => Penalis_Email_Log::STATUS_SENT,
		'vars'     => array( '{kode_otp}' => '123456' ),
	)
);
penalis_same( array(), $log_secret['vars'], 'A payload containing an OTP is not stored.' );
penalis_assert( empty( $log_secret['resendable'] ), 'An entry carrying a secret cannot be resent.' );
penalis_assert( Penalis_Email_Log::has_secret( array( '{link_reset_password}' => 'https://example.com/reset' ) ), 'Reset links are treated as secrets.' );
penalis_assert( ! Penalis_Email_Log::has_secret( array( '{judul_karya}' => 'Puisi' ) ), 'Ordinary placeholders are not secrets.' );

$log_test = Penalis_Email_Log::record(
	array(
		'to'       => 'admin@example.com',
		'template' => 'editorial_approve',
		'status'   => Penalis_Email_Log::STATUS_SENT,
		'vars'     => array( '{judul_karya}' => 'Contoh' ),
		'test'     => true,
	)
);
penalis_assert( empty( $log_test['resendable'] ), 'A test send cannot be resent.' );

$log_failed = Penalis_Email_Log::record(
	array(
		'to'       => 'gagal@example.com',
		'template' => 'editorial_reject',
		'status'   => Penalis_Email_Log::STATUS_FAILED,
		'error'    => 'Could not instantiate mail function.',
	)
);
penalis_same( 'Could not instantiate mail function.', $log_failed['error'], 'The failure reason is kept for the log.' );

$log_entries = Penalis_Email_Log::entries();
penalis_same( 4, count( $log_entries ), 'Every attempt is stored.' );
penalis_same( $log_failed['id'], $log_entries[0]['id'], 'The newest attempt is first.' );
penalis_same( 1, count( Penalis_Email_Log::filter( $log_entries, Penalis_Email_Log::STATUS_FAILED, '' ) ), 'Filtering by status returns only failures.' );
penalis_same( 2, count( Penalis_Email_Log::filter( $log_entries, '', 'editorial_approve' ) ), 'Filtering by template returns only that template.' );
penalis_same( 1, count( Penalis_Email_Log::filter( $log_entries, '', '', 'GAGAL@example.com' ) ), 'Filtering by recipient matches case-insensitively.' );
penalis_assert(
	false !== strpos( Penalis_Email_Log_Admin::recipient_url( 'writer@example.com' ), 'page=penalis-email-log' )
	&& false !== strpos( Penalis_Email_Log_Admin::recipient_url( 'writer@example.com' ), 'tab=history' )
	&& false !== strpos( Penalis_Email_Log_Admin::recipient_url( 'writer@example.com' ), 's=writer%40example.com' ),
	'recipient_url() builds a pre-filtered Log Email history URL.'
);
penalis_same( $log_sent['id'], Penalis_Email_Log::find( $log_sent['id'] )['id'], 'An entry can be found by identifier.' );
penalis_same( null, Penalis_Email_Log::find( 'e_missing' ), 'An unknown identifier returns nothing.' );

for ( $i = 0; $i < Penalis_Email_Log::MAX_ENTRIES + 5; $i++ ) {
	Penalis_Email_Log::record(
		array(
			'to'     => 'bulk@example.com',
			'status' => Penalis_Email_Log::STATUS_SENT,
		)
	);
}
penalis_same( Penalis_Email_Log::MAX_ENTRIES, count( Penalis_Email_Log::entries() ), 'The log is capped at the configured length.' );

Penalis_Email_Log::clear();
penalis_same( 0, count( Penalis_Email_Log::entries() ), 'Clearing removes every entry.' );

// A real send through the mailer writes a log entry with the template context.
$GLOBALS['penalis_test_mail'] = array();
Penalis_Emails::send_mail(
	'penulis@example.com',
	'Subjek uji',
	'Isi uji',
	'Footer uji',
	array(
		'template' => 'editorial_approve',
		'vars'     => array( '{judul_karya}' => 'Puisi Senja' ),
	)
);
$mailer_entries = Penalis_Email_Log::entries();
penalis_same( 1, count( $mailer_entries ), 'Sending an email records exactly one attempt.' );
penalis_same( 'editorial_approve', $mailer_entries[0]['template'], 'The log keeps the template key from the caller.' );
penalis_same( Penalis_Email_Log::STATUS_SENT, $mailer_entries[0]['status'], 'A send accepted by wp_mail is logged as sent.' );
Penalis_Email_Log::clear();

penalis_assert(
	Penalis_Admin::is_penalis_screen( 'penalis_page_penalis-email-log' ),
	'The email log screen is recognized so shared admin styles load.'
);
penalis_same(
	array( 'history', 'tools' ),
	array_keys( Penalis_Email_Log_Admin::tabs() ),
	'The email log exposes history and tools tabs in order.'
);
penalis_same(
	'history',
	Penalis_Email_Log_Admin::current_tab(),
	'History is the default email log tab.'
);
$email_log_samples = Penalis_Email_Log_Admin::sample_variables( 'otp_registration' );
penalis_same(
	'123456',
	$email_log_samples['{kode_otp}'],
	'Test previews populate OTP placeholders with sample data.'
);

$account_payload = Penalis_Rest_Api::get_account()->get_data();
penalis_same(
	false,
	$account_payload['notificationPreferences']['dashboard']['submit'],
	'The account payload exposes saved preferences to the dashboard.'
);

/* -------------------------------------------------------------------------
 * Rate limiter: proxy-aware client IP and configurable rules
 * ---------------------------------------------------------------------- */

penalis_same( true, Penalis_Rate_Limiter::ip_in_range( '203.0.113.10', '203.0.113.10' ), 'An address matches itself.' );
penalis_same( true, Penalis_Rate_Limiter::ip_in_range( '203.0.113.10', '203.0.113.0/24' ), 'An address matches its IPv4 range.' );
penalis_same( false, Penalis_Rate_Limiter::ip_in_range( '203.0.114.10', '203.0.113.0/24' ), 'A neighbouring range does not match.' );
penalis_same( true, Penalis_Rate_Limiter::ip_in_range( '203.0.113.10', '0.0.0.0/0' ), 'A /0 range matches every IPv4 address.' );
penalis_same( true, Penalis_Rate_Limiter::ip_in_range( '2001:db8::1', '2001:db8::/32' ), 'An address matches its IPv6 range.' );
penalis_same( false, Penalis_Rate_Limiter::ip_in_range( '2001:db9::1', '2001:db8::/32' ), 'A neighbouring IPv6 range does not match.' );
penalis_same( false, Penalis_Rate_Limiter::ip_in_range( '203.0.113.10', '2001:db8::/32' ), 'An IPv4 address never matches an IPv6 range.' );
penalis_same( false, Penalis_Rate_Limiter::ip_in_range( 'bukan-ip', '203.0.113.0/24' ), 'A malformed address matches nothing.' );

penalis_same( true, Penalis_Rate_Limiter::is_valid_proxy_entry( '10.0.0.1' ), 'A plain address is a valid proxy entry.' );
penalis_same( true, Penalis_Rate_Limiter::is_valid_proxy_entry( '10.0.0.0/8' ), 'A CIDR range is a valid proxy entry.' );
penalis_same( false, Penalis_Rate_Limiter::is_valid_proxy_entry( '10.0.0.0/33' ), 'A prefix longer than the address is rejected.' );
penalis_same( false, Penalis_Rate_Limiter::is_valid_proxy_entry( 'proxy.internal' ), 'A hostname is not a proxy entry.' );
penalis_same( false, Penalis_Rate_Limiter::is_valid_proxy_entry( '' ), 'An empty entry is rejected.' );

$penalis_original_server = isset( $_SERVER ) ? $_SERVER : array();

$GLOBALS['penalis_test_options']['penalis_trusted_proxies'] = '';
$_SERVER = array(
	'REMOTE_ADDR'          => '198.51.100.7',
	'HTTP_X_FORWARDED_FOR' => '9.9.9.9',
);
penalis_same( '198.51.100.7', Penalis_Rate_Limiter::client_ip(), 'Without a trusted proxy the forwarded header is ignored.' );

$GLOBALS['penalis_test_options']['penalis_trusted_proxies'] = "10.0.0.1\n10.0.0.2";
$_SERVER = array(
	'REMOTE_ADDR'          => '10.0.0.1',
	'HTTP_X_FORWARDED_FOR' => '9.9.9.9, 203.0.113.10',
);
penalis_same( '203.0.113.10', Penalis_Rate_Limiter::client_ip(), 'The chain is read from the right, so a spoofed left entry is ignored.' );

$_SERVER = array(
	'REMOTE_ADDR'          => '10.0.0.2',
	'HTTP_X_FORWARDED_FOR' => '203.0.113.10, 10.0.0.1',
);
penalis_same( '203.0.113.10', Penalis_Rate_Limiter::client_ip(), 'Trusted hops are skipped while walking the chain.' );

$_SERVER = array(
	'REMOTE_ADDR'          => '198.51.100.7',
	'HTTP_X_FORWARDED_FOR' => '203.0.113.10',
);
penalis_same( '198.51.100.7', Penalis_Rate_Limiter::client_ip(), 'A request from an untrusted peer keeps its own address.' );

$_SERVER = array(
	'REMOTE_ADDR'            => '10.0.0.1',
	'HTTP_CF_CONNECTING_IP'  => '203.0.113.99',
	'HTTP_X_FORWARDED_FOR'   => '9.9.9.9',
);
penalis_same( '203.0.113.99', Penalis_Rate_Limiter::client_ip(), 'The Cloudflare header wins when the peer is trusted.' );

$_SERVER = array( 'REMOTE_ADDR' => 'bukan-ip' );
penalis_same( 'unknown', Penalis_Rate_Limiter::client_ip(), 'An unusable connection address falls back to unknown.' );

$_SERVER = $penalis_original_server;

$penalis_defaults = Penalis_Rate_Limiter::defaults();
penalis_same( 5, $penalis_defaults['registration_ip']['limit'], 'Registration allows five attempts by default.' );
penalis_same( HOUR_IN_SECONDS, $penalis_defaults['registration_ip']['window'], 'Default windows are one hour.' );
penalis_same( 17, count( $penalis_defaults ), 'Every throttled action has a rule.' );

$GLOBALS['penalis_test_options']['penalis_rate_limits'] = array(
	'registration_ip' => array(
		'limit'  => 2,
		'window' => 120,
	),
);
$penalis_rule = Penalis_Rate_Limiter::rule( 'registration_ip' );
penalis_same( 2, $penalis_rule['limit'], 'A stored limit overrides the default.' );
penalis_same( 120, $penalis_rule['window'], 'A stored window overrides the default.' );

$GLOBALS['penalis_test_options']['penalis_rate_limits'] = array(
	'registration_ip' => array(
		'limit'  => 0,
		'window' => 5,
	),
);
$penalis_fallback = Penalis_Rate_Limiter::rule( 'registration_ip' );
penalis_same( 5, $penalis_fallback['limit'], 'A zero limit falls back to the default.' );
penalis_same( HOUR_IN_SECONDS, $penalis_fallback['window'], 'A window under a minute falls back to the default.' );

// "Kembalikan ke Default" deletes the option; the rules must snap back to the
// built-in values with no second copy to keep in sync.
delete_option( Penalis_Rate_Limiter::OPTION_LIMITS );
$penalis_after_reset = Penalis_Rate_Limiter::rule( 'registration_ip' );
penalis_same( $penalis_defaults['registration_ip'], $penalis_after_reset, 'Deleting the option restores the defaults.' );

// The audit stores only what moved, so the record reads as a sentence.
$penalis_before_diff = array(
	'registration_ip' => array(
		'limit'  => 5,
		'window' => HOUR_IN_SECONDS,
	),
	'tag_create'      => array(
		'limit'  => 30,
		'window' => HOUR_IN_SECONDS,
	),
);
$penalis_after_diff  = array(
	'registration_ip' => array(
		'limit'  => 8,
		'window' => HOUR_IN_SECONDS,
	),
	'tag_create'      => array(
		'limit'  => 30,
		'window' => 1800,
	),
);
$penalis_diff        = Penalis_Rate_Limiter::diff( $penalis_before_diff, $penalis_after_diff );
penalis_same( 2, count( $penalis_diff ), 'Only the actions that moved appear in the audit.' );
penalis_same( 5, $penalis_diff['registration_ip']['from']['limit'], 'The audit keeps the previous limit.' );
penalis_same( 8, $penalis_diff['registration_ip']['to']['limit'], 'The audit keeps the new limit.' );
penalis_same( 1800, $penalis_diff['tag_create']['to']['window'], 'A window-only change is recorded too.' );
penalis_same( array(), Penalis_Rate_Limiter::diff( $penalis_before_diff, $penalis_before_diff ), 'Saving without changes writes no audit entry.' );

$GLOBALS['penalis_test_options']['penalis_rate_limits'] = array(
	'tag_create' => array(
		'limit'  => 2,
		'window' => 60,
	),
);
Penalis_Rate_Limiter::clear( 'tag_create', 'writer-1' );
penalis_same( true, Penalis_Rate_Limiter::guard( 'tag_create', 'writer-1' ), 'A fresh subject is allowed.' );
Penalis_Rate_Limiter::register( 'tag_create', 'writer-1' );
Penalis_Rate_Limiter::register( 'tag_create', 'writer-1' );
penalis_same( false, Penalis_Rate_Limiter::guard( 'tag_create', 'writer-1' ), 'The configured limit blocks the third attempt.' );
penalis_same( true, Penalis_Rate_Limiter::guard( 'tag_create', 'writer-2' ), 'A different subject keeps its own quota.' );

// Transient fallback preserves fixed-window until timestamp and does not extend TTL.
$GLOBALS['wpdb'] = new Penalis_Test_WPDB();
Penalis_Rate_Limiter::clear( 'tag_create', 'writer-ttl' );
Penalis_Rate_Limiter::hit( 'tag_create', 60, 'writer-ttl' );
$penalis_rl_key = 'penalis_rl_' . md5( 'tag_create|writer-ttl' );
$penalis_rl_row = get_transient( $penalis_rl_key );
$penalis_rl_row['until'] = time() + 12;
set_transient( $penalis_rl_key, $penalis_rl_row, 12 );
Penalis_Rate_Limiter::hit( 'tag_create', 60, 'writer-ttl' );
$penalis_rl_after = get_transient( $penalis_rl_key );
penalis_same( 2, (int) $penalis_rl_after['count'], 'Fixed-window hit increments count.' );
penalis_same( (int) $penalis_rl_row['until'], (int) $penalis_rl_after['until'], 'Fixed-window hit preserves original until timestamp.' );
penalis_assert( (int) $GLOBALS['penalis_test_transient_expirations'][ $penalis_rl_key ] <= 12, 'Fixed-window hit does not extend transient TTL.' );

// Atomic consume() on transient fallback stops at limit.
Penalis_Rate_Limiter::clear( 'tag_create', 'writer-consume' );
penalis_same( true, Penalis_Rate_Limiter::consume( 'tag_create', 2, 60, 'writer-consume' ), 'First consume succeeds.' );
penalis_same( true, Penalis_Rate_Limiter::consume( 'tag_create', 2, 60, 'writer-consume' ), 'Second consume succeeds.' );
penalis_same( false, Penalis_Rate_Limiter::consume( 'tag_create', 2, 60, 'writer-consume' ), 'Third consume is blocked.' );

// External object cache path (Redis) uses atomic add+incr and clears cleanly.
$GLOBALS['penalis_test_ext_object_cache'] = true;
Penalis_Rate_Limiter::clear( 'tag_create', 'writer-redis', 60 );
penalis_same( true, Penalis_Rate_Limiter::is_allowed( 'tag_create', 2, 60, 'writer-redis' ), 'Redis rate limit allows fresh subject.' );
penalis_same( true, Penalis_Rate_Limiter::consume( 'tag_create', 2, 60, 'writer-redis' ), 'Redis first consume succeeds.' );
penalis_same( true, Penalis_Rate_Limiter::consume( 'tag_create', 2, 60, 'writer-redis' ), 'Redis second consume succeeds.' );
penalis_same( false, Penalis_Rate_Limiter::consume( 'tag_create', 2, 60, 'writer-redis' ), 'Redis third consume is blocked.' );
penalis_same( false, Penalis_Rate_Limiter::is_allowed( 'tag_create', 2, 60, 'writer-redis' ), 'Redis is_allowed reflects blocked state.' );
Penalis_Rate_Limiter::clear( 'tag_create', 'writer-redis', 60 );
penalis_same( true, Penalis_Rate_Limiter::is_allowed( 'tag_create', 2, 60, 'writer-redis' ), 'Redis clear resets the current fixed-window bucket.' );
unset( $GLOBALS['penalis_test_ext_object_cache'] );

unset( $GLOBALS['penalis_test_options']['penalis_rate_limits'] );

/* -------------------------------------------------------------------------
 * Review queue REST endpoints
 * ---------------------------------------------------------------------- */

penalis_reset();
penalis_editorial_writer( 10 );
penalis_editorial_admin( 20 );

$penalis_queue_post               = penalis_editorial_post( 900, 10, 'draft' );
$penalis_queue_post->post_title   = 'Puisi Senja';
$penalis_queue_post->post_content = '<p>Bait pertama puisi senja.</p><p>Bait kedua.</p>';
$penalis_queue_post->post_excerpt = 'Baris pertama puisi.';

$GLOBALS['penalis_test_current_user'] = 10;
penalis_assert(
	! is_wp_error( Penalis_Editorial_Workflow::apply( 900, Penalis_Editorial_Policy::ACTION_SUBMIT, array( 'actor_id' => 10 ) ) ),
	'The writer can submit the article for review.'
);

// A writer is refused before any query runs.
$penalis_denied = Penalis_Rest_Api::require_reviewer();
penalis_assert( is_wp_error( $penalis_denied ), 'A writer is refused by the reviewer guard.' );
penalis_same( 'penalis_review_forbidden', $penalis_denied->get_error_code(), 'The reviewer guard returns a specific error.' );

$GLOBALS['penalis_test_current_user'] = 20;
penalis_same( true, Penalis_Rest_Api::require_reviewer(), 'An administrator passes the reviewer guard.' );

$penalis_queue      = Penalis_Rest_Api::list_review_queue(
	new WP_REST_Request( 'GET', '/penalis/v1/review/queue', array( 'page' => 1, 'per_page' => 10 ) )
);
$penalis_queue_data = $penalis_queue->get_data();
penalis_same( 1, count( $penalis_queue_data['items'] ), 'The queue lists the pending article.' );
penalis_same( 1, $penalis_queue_data['total'], 'The queue reports the pending total.' );
penalis_same( 900, $penalis_queue_data['items'][0]['id'], 'The queue row carries the article ID.' );
penalis_same( 'Puisi Senja', $penalis_queue_data['items'][0]['title'], 'The queue row carries the title.' );
penalis_same( 'User 10', $penalis_queue_data['items'][0]['authorName'], 'The queue row carries the author name.' );
penalis_same( 'user10', $penalis_queue_data['items'][0]['authorLogin'], 'The queue row carries the author login.' );
penalis_same( '', $penalis_queue_data['items'][0]['authorInstagram'], 'The queue row returns an empty Instagram handle when unset.' );
penalis_same( '', $penalis_queue_data['items'][0]['authorInstagramUrl'], 'The queue row returns an empty Instagram URL when unset.' );
penalis_same( 1, $penalis_queue_data['items'][0]['reviewCycle'], 'The queue row carries the review cycle.' );
penalis_same( Penalis_Editorial_Policy::STATE_PENDING_REVIEW, $penalis_queue_data['items'][0]['editorialState'], 'The queue row carries the editorial state.' );
penalis_assert( '' !== $penalis_queue_data['items'][0]['submittedAt'], 'The queue row carries the submission time.' );

$penalis_reader_resp = Penalis_Rest_Api::get_article(
	new WP_REST_Request( 'GET', '/penalis/v1/articles/900', array( 'id' => 900 ) )
);
penalis_assert( $penalis_reader_resp instanceof WP_REST_Response, 'A reviewer can read the full submission before deciding.' );
$penalis_reader_data = $penalis_reader_resp->get_data();
penalis_same( '<p>Bait pertama puisi senja.</p><p>Bait kedua.</p>', $penalis_reader_data['content'], 'The article detail returns the complete content.' );
penalis_same( 'User 10', $penalis_reader_data['authorName'], 'The article detail includes the author display name.' );
penalis_same( 'user10', $penalis_reader_data['authorLogin'], 'The article detail includes the author login.' );
penalis_same( 'https://example.com/author/user10/', $penalis_reader_data['authorUrl'], 'The article detail includes the public author archive URL.' );
penalis_same( '', $penalis_reader_data['authorInstagram'], 'The article detail omits the Instagram handle when unset.' );
penalis_same( '', $penalis_reader_data['authorInstagramUrl'], 'The article detail omits the Instagram URL when unset.' );
penalis_assert( array_key_exists( 'thumbnail', $penalis_reader_data ), 'The article detail includes the thumbnail field.' );
penalis_assert( is_array( $penalis_reader_data['categories'] ), 'The article detail includes categories.' );
penalis_assert( is_array( $penalis_reader_data['tags'] ), 'The article detail includes tags.' );
penalis_assert( is_array( $penalis_reader_data['reviewHistory'] ), 'The article detail includes review history.' );

// Instagram URL helper and reviewer-only exposure in queue and article reader payloads.
penalis_same( 'https://www.instagram.com/penulis.senja/', Penalis_Account_Status::instagram_url( 'penulis.senja' ), 'instagram_url() builds the public profile URL from a bare handle.' );
penalis_same( 'https://www.instagram.com/penulis.senja/', Penalis_Account_Status::instagram_url( '@penulis.senja' ), 'instagram_url() strips a leading @ sign.' );
penalis_same( 'https://www.instagram.com/penulis.senja/', Penalis_Account_Status::instagram_url( 'https://instagram.com/penulis.senja/?igsh=1' ), 'instagram_url() normalizes a full Instagram URL.' );
penalis_same( '', Penalis_Account_Status::instagram_url( '   ' ), 'instagram_url() returns empty string when blank.' );

Penalis_Account_Status::set_instagram( 10, '@penulis.senja' );

$penalis_ig_queue      = Penalis_Rest_Api::list_review_queue(
	new WP_REST_Request( 'GET', '/penalis/v1/review/queue', array( 'page' => 1, 'per_page' => 10 ) )
);
$penalis_ig_queue_data = $penalis_ig_queue->get_data();
penalis_same( 'penulis.senja', $penalis_ig_queue_data['items'][0]['authorInstagram'], 'The review queue exposes the normalized Instagram handle to reviewers.' );
penalis_same( 'https://www.instagram.com/penulis.senja/', $penalis_ig_queue_data['items'][0]['authorInstagramUrl'], 'The review queue exposes the clickable Instagram profile URL to reviewers.' );

$penalis_ig_reader      = Penalis_Rest_Api::get_article(
	new WP_REST_Request( 'GET', '/penalis/v1/articles/900', array( 'id' => 900 ) )
);
$penalis_ig_reader_data = $penalis_ig_reader->get_data();
penalis_same( 'penulis.senja', $penalis_ig_reader_data['authorInstagram'], 'The article detail exposes the normalized Instagram handle to reviewers.' );
penalis_same( 'https://www.instagram.com/penulis.senja/', $penalis_ig_reader_data['authorInstagramUrl'], 'The article detail exposes the clickable Instagram profile URL to reviewers.' );

$GLOBALS['penalis_test_current_user'] = 10;
$penalis_owner_reader                 = Penalis_Rest_Api::get_article(
	new WP_REST_Request( 'GET', '/penalis/v1/articles/900', array( 'id' => 900 ) )
);
$penalis_owner_reader_data            = $penalis_owner_reader->get_data();
penalis_same( '', $penalis_owner_reader_data['authorInstagram'], 'The article detail withholds reviewer Instagram metadata from non-reviewer owners.' );
penalis_same( '', $penalis_owner_reader_data['authorInstagramUrl'], 'The article detail withholds reviewer Instagram URL from non-reviewer owners.' );

Penalis_Account_Status::set_instagram( 10, '' );
$GLOBALS['penalis_test_current_user'] = 20;

$penalis_decision      = Penalis_Rest_Api::decide_article(
	new WP_REST_Request(
		'POST',
		'/penalis/v1/articles/900/decision',
		array(
			'id'             => 900,
			'action'         => Penalis_Editorial_Policy::ACTION_APPROVE,
			'feedback'       => '',
			'expected_cycle' => 1,
		)
	)
);
$penalis_decision_data = $penalis_decision->get_data();
penalis_same( 'publish', get_post( 900 )->post_status, 'Approving through REST publishes the article.' );
penalis_same( Penalis_Editorial_Policy::STATE_PUBLISHED, $penalis_decision_data['review']['editorialState'], 'The response carries the new editorial state.' );
penalis_same( 'Karya tulis disetujui dan sudah terbit.', $penalis_decision_data['message'], 'The response explains what happened.' );

$penalis_bad_action = Penalis_Rest_Api::decide_article(
	new WP_REST_Request(
		'POST',
		'/penalis/v1/articles/900/decision',
		array(
			'id'             => 900,
			'action'         => 'publish',
			'expected_cycle' => 1,
		)
	)
);
penalis_assert( is_wp_error( $penalis_bad_action ), 'A writer action is refused by the decision endpoint.' );
penalis_same( 'penalis_invalid_action', $penalis_bad_action->get_error_code(), 'An unknown action reports the invalid-action code.' );

$penalis_reopen_action = Penalis_Rest_Api::decide_article(
	new WP_REST_Request(
		'POST',
		'/penalis/v1/articles/900/decision',
		array(
			'id'             => 900,
			'action'         => Penalis_Editorial_Policy::ACTION_REOPEN,
			'expected_cycle' => 1,
		)
	)
);
penalis_assert( is_wp_error( $penalis_reopen_action ), 'Reopen remains wp-admin only and is refused by the decision endpoint.' );
penalis_same( 'penalis_invalid_action', $penalis_reopen_action->get_error_code(), 'Reopen reports the invalid-action code on REST.' );

// A decision without the cycle the reviewer saw is stale by definition.
penalis_editorial_post( 901, 10, 'draft' );
$GLOBALS['penalis_test_current_user'] = 10;
Penalis_Editorial_Workflow::apply( 901, Penalis_Editorial_Policy::ACTION_SUBMIT, array( 'actor_id' => 10 ) );
$GLOBALS['penalis_test_current_user'] = 20;

$penalis_stale = Penalis_Rest_Api::decide_article(
	new WP_REST_Request(
		'POST',
		'/penalis/v1/articles/901/decision',
		array(
			'id'             => 901,
			'action'         => Penalis_Editorial_Policy::ACTION_REQUEST_CHANGES,
			'feedback'       => 'Perbaiki paragraf kedua.',
			'expected_cycle' => 0,
		)
	)
);
penalis_assert( is_wp_error( $penalis_stale ), 'A decision without the reviewed cycle is refused.' );
penalis_same( 'penalis_editorial_denied', $penalis_stale->get_error_code(), 'The stale decision reports the editorial denial.' );

// Requesting changes needs feedback, and the rule lives in the workflow, not here.
$penalis_no_feedback = Penalis_Rest_Api::decide_article(
	new WP_REST_Request(
		'POST',
		'/penalis/v1/articles/901/decision',
		array(
			'id'             => 901,
			'action'         => Penalis_Editorial_Policy::ACTION_REQUEST_CHANGES,
			'feedback'       => '   ',
			'expected_cycle' => 1,
		)
	)
);
penalis_assert( is_wp_error( $penalis_no_feedback ), 'Requesting changes without feedback is refused.' );

$penalis_changes = Penalis_Rest_Api::decide_article(
	new WP_REST_Request(
		'POST',
		'/penalis/v1/articles/901/decision',
		array(
			'id'             => 901,
			'action'         => Penalis_Editorial_Policy::ACTION_REQUEST_CHANGES,
			'feedback'       => 'Perbaiki paragraf kedua.',
			'expected_cycle' => 1,
		)
	)
);
penalis_same( 'draft', get_post( 901 )->post_status, 'Requesting changes returns the article to draft.' );
penalis_same( 'Catatan revisi dikirim ke penulis.', $penalis_changes->get_data()['message'], 'The response names the outcome.' );

// A writer cannot decide even by calling the handler directly.
$GLOBALS['penalis_test_current_user'] = 10;
$penalis_writer_decision = Penalis_Rest_Api::decide_article(
	new WP_REST_Request(
		'POST',
		'/penalis/v1/articles/901/decision',
		array(
			'id'             => 901,
			'action'         => Penalis_Editorial_Policy::ACTION_APPROVE,
			'expected_cycle' => 1,
		)
	)
);
penalis_assert( is_wp_error( $penalis_writer_decision ), 'The workflow refuses a decision from a writer even when the guard is bypassed.' );

/* -------------------------------------------------------------------------
 * Analytics: week buckets, median, approval rate
 * ---------------------------------------------------------------------- */

penalis_same( null, Penalis_Analytics::median( array() ), 'The median of nothing is null, not zero.' );
penalis_same( 3.0, Penalis_Analytics::median( array( 5, 1, 3 ) ), 'An odd sample returns the middle value.' );
penalis_same( 2.5, Penalis_Analytics::median( array( 4, 1, 3, 2 ) ), 'An even sample averages the two middle values.' );
penalis_same( 7.0, Penalis_Analytics::median( array( 7, 7, 7 ) ), 'Identical values return that value.' );

$penalis_duration = Penalis_Analytics::duration( 0.00087 );
penalis_same( 'menit', $penalis_duration['unit'], 'A sub-hour turnaround is shown in minutes.' );
penalis_same( 1.0, $penalis_duration['value'], 'A minute and a quarter rounds to one minute.' );
penalis_same( array( 'value' => 12.0, 'unit' => 'jam' ), Penalis_Analytics::duration( 0.5 ), 'Half a day is twelve hours.' );
penalis_same( array( 'value' => 3.4, 'unit' => 'hari' ), Penalis_Analytics::duration( 3.44 ), 'Days keep one decimal.' );
penalis_same( null, Penalis_Analytics::duration( null ), 'No data yields no duration.' );

penalis_same( null, Penalis_Analytics::rate( 0, 0 ), 'No decisions means no percentage.' );
penalis_same( 100.0, Penalis_Analytics::rate( 3, 0 ), 'All approvals is 100%.' );
penalis_same( 75.0, Penalis_Analytics::rate( 3, 1 ), 'Three of four is 75%.' );
penalis_same( 66.7, Penalis_Analytics::rate( 2, 1 ), 'The rate is rounded to one decimal.' );

$penalis_bounds = array( 1000, 2000, 3000 );
penalis_same( array( 1, 1 ), Penalis_Analytics::bucket_timestamps( array( 1000, 2500 ), $penalis_bounds ), 'Each timestamp lands in its own week.' );
penalis_same( array( 2, 0 ), Penalis_Analytics::bucket_timestamps( array( 1000, 1999 ), $penalis_bounds ), 'The upper bound of a week is exclusive.' );
penalis_same( array( 0, 0 ), Penalis_Analytics::bucket_timestamps( array( 999, 3000 ), $penalis_bounds ), 'Timestamps outside the window are ignored.' );
penalis_same( array(), Penalis_Analytics::bucket_timestamps( array( 1000 ), array( 1000 ) ), 'A window without weeks yields no buckets.' );

$penalis_week_bounds = Penalis_Analytics::week_boundaries( 8, strtotime( '2026-11-19 10:00:00' ) );
penalis_same( 9, count( $penalis_week_bounds ), 'Eight weeks produce nine boundaries.' );

$penalis_first_week = ( new DateTimeImmutable( '@' . $penalis_week_bounds[0] ) )->setTimezone( Penalis_Datetime::site_timezone() );
penalis_same( '1', $penalis_first_week->format( 'N' ), 'Weeks start on Monday.' );
penalis_same( '00:00', $penalis_first_week->format( 'H:i' ), 'Weeks start at midnight.' );
penalis_assert( $penalis_week_bounds[8] > strtotime( '2026-11-19 10:00:00' ), 'The window ends after the reference date.' );
penalis_same( 8, count( Penalis_Analytics::bucket_timestamps( array(), $penalis_week_bounds ) ), 'Buckets match the requested week count.' );

