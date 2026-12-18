<?php
/**
 * Repository-contained PHP unit tests.
 *
 * These tests exercise pure policy rules and the account-status workflow using
 * lightweight WordPress function stubs. They do not require a WordPress
 * installation and do not touch any external site or database.
 *
 * Run with: php tests/run-tests.php
 *
 * @package Penalis_Platform
 */

require_once __DIR__ . '/wp-stubs.php';

// The real bootstrap defines these; the unit tests include class files directly.
if ( ! defined( 'PENALIS_PLATFORM_VERSION' ) ) {
	define( 'PENALIS_PLATFORM_VERSION', '1.6.0' );
}
if ( ! defined( 'PENALIS_PLATFORM_DIR' ) ) {
	define( 'PENALIS_PLATFORM_DIR', dirname( __DIR__ ) . '/' );
}
if ( ! defined( 'PENALIS_PLATFORM_URL' ) ) {
	define( 'PENALIS_PLATFORM_URL', 'https://example.com/wp-content/plugins/penalis-platform/' );
}

require_once __DIR__ . '/../includes/class-policy.php';
require_once __DIR__ . '/../includes/class-config.php';
require_once __DIR__ . '/../includes/class-datetime.php';
require_once __DIR__ . '/../includes/class-editorial-policy.php';
require_once __DIR__ . '/../includes/class-roles.php';
require_once __DIR__ . '/../includes/class-account-status.php';
require_once __DIR__ . '/../includes/class-editorial-workflow.php';
require_once __DIR__ . '/../includes/class-editorial-links.php';
require_once __DIR__ . '/../includes/class-editorial-notifications.php';
require_once __DIR__ . '/../includes/class-article-takedown.php';
require_once __DIR__ . '/../includes/class-admin.php';
require_once __DIR__ . '/../includes/class-admin-dashboard-widget.php';
require_once __DIR__ . '/../includes/class-admin-overview.php';
require_once __DIR__ . '/../includes/class-admin-writers.php';
require_once __DIR__ . '/../includes/class-editorial-admin.php';
require_once __DIR__ . '/../includes/class-access-control.php';
require_once __DIR__ . '/../includes/class-rest-api.php';
require_once __DIR__ . '/../includes/class-rest-serializers.php';
require_once __DIR__ . '/../includes/class-rest-auth-controller.php';
require_once __DIR__ . '/../includes/class-rest-account-controller.php';
require_once __DIR__ . '/../includes/class-rest-articles-controller.php';
require_once __DIR__ . '/../includes/class-rest-media-controller.php';
require_once __DIR__ . '/../includes/class-rest-community-controller.php';
require_once __DIR__ . '/../includes/class-avatar.php';
require_once __DIR__ . '/../includes/class-default-thumbnail.php';
require_once __DIR__ . '/../includes/class-media-usage.php';
require_once __DIR__ . '/../includes/class-dashboard.php';
require_once __DIR__ . '/../includes/class-rate-limiter.php';
require_once __DIR__ . '/../includes/class-analytics.php';
require_once __DIR__ . '/../includes/class-activator.php';
require_once __DIR__ . '/../includes/class-email-template.php';
require_once __DIR__ . '/../includes/class-email-settings.php';
require_once __DIR__ . '/../includes/class-settings.php';
require_once __DIR__ . '/../includes/class-settings-account.php';
require_once __DIR__ . '/../includes/class-settings-article-display.php';
require_once __DIR__ . '/../includes/class-settings-security.php';
require_once __DIR__ . '/../includes/class-settings-data.php';
require_once __DIR__ . '/../includes/class-settings-panels.php';
require_once __DIR__ . '/../includes/class-emails.php';
require_once __DIR__ . '/../includes/class-email-log.php';
require_once __DIR__ . '/../includes/class-email-log-admin.php';
require_once __DIR__ . '/../includes/class-author-history.php';
require_once __DIR__ . '/../includes/class-username-change.php';
require_once __DIR__ . '/../includes/class-password-reset.php';
require_once __DIR__ . '/../includes/class-registration.php';
require_once __DIR__ . '/../includes/class-legacy-activation.php';
require_once __DIR__ . '/../includes/class-otp.php';
require_once __DIR__ . '/../includes/class-email-change.php';
require_once __DIR__ . '/../includes/class-turnstile.php';
require_once __DIR__ . '/../includes/class-revisions.php';
require_once __DIR__ . '/../includes/class-authors.php';
require_once __DIR__ . '/../includes/class-daily-quotes.php';
require_once __DIR__ . '/../includes/class-writer-guide.php';
require_once __DIR__ . '/../includes/class-daily-quotes-admin.php';
require_once __DIR__ . '/../includes/class-reactions.php';
require_once __DIR__ . '/../includes/class-views.php';
require_once __DIR__ . '/../includes/class-toc.php';
require_once __DIR__ . '/../includes/class-article-share.php';
require_once __DIR__ . '/../includes/class-author-archive.php';

$GLOBALS['penalis_failures'] = 0;
$GLOBALS['penalis_assertions'] = 0;

/**
 * Assert a condition.
 *
 * @param bool   $condition Condition.
 * @param string $message   Message.
 * @return void
 */
function penalis_assert( $condition, $message ) {
	$GLOBALS['penalis_assertions']++;

	if ( $condition ) {
		return;
	}

	$GLOBALS['penalis_failures']++;
	fwrite( STDERR, "FAIL: {$message}\n" );
}

/**
 * Assert two values are identical.
 *
 * @param mixed  $expected Expected.
 * @param mixed  $actual   Actual.
 * @param string $message  Message.
 * @return void
 */
function penalis_same( $expected, $actual, $message ) {
	penalis_assert(
		$expected === $actual,
		$message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')'
	);
}

/**
 * Extract the six-digit code from the most recently captured email.
 *
 * The code is never stored, so tests read it from the delivered message the
 * same way a writer would. The email also contains six-digit CSS colours, so
 * the code is matched by its position after the "Kode verifikasi kamu:" line.
 *
 * @return string
 */
function penalis_last_code() {
	$mail = $GLOBALS['penalis_test_mail'];
	$last = end( $mail );

	if ( ! is_array( $last ) || ! isset( $last[2] ) ) {
		return '';
	}

	if ( 1 !== preg_match( '/Kode verifikasi kamu:<\/p><p[^>]*>([0-9]{6})<\/p>/', (string) $last[2], $matches ) ) {
		return '';
	}

	return $matches[1];
}

/**
 * Reset test state.
 *
 * @return void
 */
function penalis_reset() {
	$GLOBALS['penalis_test_roles']                     = array();
	$GLOBALS['penalis_test_users']                     = array();
	$GLOBALS['penalis_test_role_changes']              = array();
	$GLOBALS['penalis_test_options']                   = array();
	$GLOBALS['penalis_test_transients']                = array();
	$GLOBALS['penalis_test_transient_expirations']     = array();
	$GLOBALS['penalis_test_object_cache']              = array();
	$GLOBALS['penalis_test_object_cache_expirations']  = array();
	$GLOBALS['penalis_test_mail']                      = array();
	$GLOBALS['penalis_test_cache_deletes']             = array();
	$GLOBALS['penalis_test_cleaned_users'] = array();
	$GLOBALS['penalis_test_reset_key_users'] = array();
	$GLOBALS['penalis_test_password_resets'] = array();
	$GLOBALS['penalis_test_posts']           = array();
	$GLOBALS['penalis_test_post_terms']      = array();
	$GLOBALS['penalis_test_post_views']      = array();
	$GLOBALS['penalis_test_post_updates']    = array();
	$GLOBALS['penalis_test_password_notifications'] = array();
	$GLOBALS['penalis_test_filters']         = array();
	$GLOBALS['penalis_test_actions']         = array(
		'after_password_reset' => array( 10 => array( 'wp_password_change_notification' ) ),
	);
	unset(
		$GLOBALS['penalis_test_sessions_destroyed'],
		$GLOBALS['penalis_test_other_sessions_destroyed'],
		$GLOBALS['penalis_test_auth_cookie_cleared'],
		$GLOBALS['penalis_test_auth_cookie_set'],
		$GLOBALS['penalis_test_session_token'],
		$GLOBALS['penalis_test_session_record'],
		$GLOBALS['penalis_test_duplicate_login'],
		$GLOBALS['penalis_test_lock_available'],
		$GLOBALS['penalis_test_update_fails'],
		$GLOBALS['penalis_test_verified_user'],
		$GLOBALS['penalis_test_updated_login'],
		$GLOBALS['penalis_test_post_update_fails'],
		$GLOBALS['penalis_test_current_user'],
		$GLOBALS['penalis_test_mail_fails'],
		$GLOBALS['penalis_test_db_events'],
		$GLOBALS['penalis_test_lock_queries'],
		$GLOBALS['penalis_test_on_lock'],
		$GLOBALS['penalis_test_ext_object_cache']
	);
	if ( defined( 'LOGGED_IN_COOKIE' ) ) {
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
	}

	// Mirror the production bootstrap: editorial notifications are driven by
	// the hook, not by a second direct call from the workflow service.
	Penalis_Editorial_Notifications::init();
}

$penalis_test_suites = array(
	'01-policy-roles-account.php',
	'02-media-dashboard-profile.php',
	'03-editorial-workflow.php',
	'04-rest-auth-admin-review.php',
	'05-notifications-registration.php',
	'06-turnstile-settings-hardening.php',
	'07-community-content-features.php',
	'08-config-and-editorial-notes.php',
);

foreach ( $penalis_test_suites as $penalis_test_suite ) {
	require __DIR__ . '/suites/' . $penalis_test_suite;
}

/* -------------------------------------------------------------------------
 * Report
 * ---------------------------------------------------------------------- */

$assertions = (int) $GLOBALS['penalis_assertions'];
$failures   = (int) $GLOBALS['penalis_failures'];

if ( $failures > 0 ) {
	fwrite( STDERR, "\n{$failures} of {$assertions} assertions failed.\n" );
	exit( 1 );
}

echo "OK: {$assertions} assertions passed.\n";
exit( 0 );
