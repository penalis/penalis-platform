<?php
/**
 * Policy, roles, account status, display name, email change, and OTP verification tests.
 *
 * @package Penalis_Platform
 */

/* -------------------------------------------------------------------------
 * Policy: statuses and transitions
 * ---------------------------------------------------------------------- */

$statuses = Penalis_Policy::statuses();
penalis_same( 3, count( $statuses ), 'There are three account statuses.' );
penalis_assert( Penalis_Policy::is_valid_status( 'active' ), 'active is valid.' );
penalis_assert( Penalis_Policy::is_valid_status( 'pending_verification' ), 'pending_verification is valid.' );
penalis_assert( Penalis_Policy::is_valid_status( 'suspended' ), 'suspended is valid.' );
penalis_assert( ! Penalis_Policy::is_valid_status( 'pending_approval' ), 'pending_approval is not an account status.' );
penalis_assert( ! Penalis_Policy::is_valid_status( 'rejected' ), 'rejected is not an account status.' );
penalis_assert( ! Penalis_Policy::is_valid_status( 'administrator' ), 'administrator is not an account status.' );
penalis_assert( ! Penalis_Policy::is_valid_status( null ), 'null is not an account status.' );

penalis_assert(
	Penalis_Policy::can_transition( 'pending_verification', 'active' ),
	'Verification advances directly to active.'
);
penalis_assert(
	Penalis_Policy::can_transition( 'pending_verification', 'suspended' ),
	'Unverified spam accounts can be suspended.'
);
penalis_assert(
	Penalis_Policy::can_transition( 'active', 'suspended' ),
	'Active accounts can be suspended.'
);
penalis_assert(
	Penalis_Policy::can_transition( 'suspended', 'active' ),
	'Suspended accounts can be reactivated.'
);
penalis_assert(
	! Penalis_Policy::can_transition( 'active', 'pending_verification' ),
	'Active accounts cannot revert to pending verification.'
);
penalis_assert(
	! Penalis_Policy::can_transition( 'suspended', 'pending_verification' ),
	'Suspended accounts cannot revert to pending verification.'
);
penalis_assert(
	! Penalis_Policy::can_transition( 'active', 'active' ),
	'Same-state transitions are rejected.'
);

/* -------------------------------------------------------------------------
 * Policy: authorization decisions
 * ---------------------------------------------------------------------- */

penalis_assert( Penalis_Policy::can_login( 'pending_verification', false ), 'Unverified accounts may sign in to view status.' );
penalis_assert( Penalis_Policy::can_login( 'active', true ), 'Active accounts with access may sign in.' );
penalis_assert( ! Penalis_Policy::can_login( 'active', false ), 'Active accounts without access may not sign in.' );
penalis_assert( ! Penalis_Policy::can_login( 'suspended', true ), 'Suspended accounts may never sign in.' );
penalis_assert( Penalis_Policy::can_login( '', true ), 'Legacy account with explicit access may sign in.' );
penalis_assert( ! Penalis_Policy::can_login( '', false ), 'Legacy account without access may not sign in.' );

penalis_assert( Penalis_Policy::can_write( 'active', true ), 'Active writers may write.' );
penalis_assert( ! Penalis_Policy::can_write( 'pending_verification', true ), 'Unverified writers may not write.' );
penalis_assert( ! Penalis_Policy::can_write( 'suspended', true ), 'Suspended writers may not write.' );
penalis_assert( ! Penalis_Policy::can_write( 'active', false ), 'Writers without access may not write.' );

penalis_assert( Penalis_Policy::can_reset_password( 'pending_verification', false ), 'Unverified accounts may reset their password.' );
penalis_assert( Penalis_Policy::can_reset_password( 'active', true ), 'Active accounts with access may reset their password.' );
penalis_assert( ! Penalis_Policy::can_reset_password( 'active', false ), 'Active accounts without access may not reset their password.' );
penalis_assert( ! Penalis_Policy::can_reset_password( 'suspended', true ), 'Suspended accounts may not reset their password.' );
penalis_assert( Penalis_Policy::can_reset_password( '', true ), 'Legacy account with explicit access may reset its password.' );
penalis_assert( ! Penalis_Policy::can_reset_password( '', false ), 'Legacy account without access may not reset its password.' );

penalis_assert(
	Penalis_Policy::can_edit_article( 7, 7, 'active', true ),
	'Owners may edit their own article.'
);
penalis_assert(
	! Penalis_Policy::can_edit_article( 7, 8, 'active', true ),
	'Writers may not edit another author\'s article.'
);
penalis_assert(
	! Penalis_Policy::can_edit_article( 7, 7, 'suspended', true ),
	'Suspended writers may not edit their own article.'
);

$author = Penalis_Policy::resolve_author( null, 12 );
penalis_same( 12, $author['author'], 'Missing author resolves to the current user.' );

$author = Penalis_Policy::resolve_author( '12', 12 );
penalis_same( 12, $author['author'], 'Matching author is accepted.' );

$author = Penalis_Policy::resolve_author( '13', 12 );
penalis_assert( isset( $author['error'] ), 'Assigning another author is rejected.' );

$author = Penalis_Policy::resolve_author( 'abc', 12 );
penalis_assert( isset( $author['error'] ), 'Non-numeric author is rejected.' );

$author = Penalis_Policy::resolve_author( null, 0 );
penalis_assert( isset( $author['error'] ), 'Anonymous author assignment is rejected.' );

/* -------------------------------------------------------------------------
 * Policy: validation
 * ---------------------------------------------------------------------- */

$valid_registration = array(
	'display_name'    => 'Ada Lovelace',
	'user_login'      => 'ada_lovelace',
	'user_email'      => 'ada@example.com',
	'password'        => 'correct horse battery',
	'penalis_consent' => '1',
);

penalis_same( array(), Penalis_Policy::validate_registration( $valid_registration ), 'Valid registration passes.' );

$errors = Penalis_Policy::validate_registration( array_merge( $valid_registration, array( 'password' => 'short' ) ) );
penalis_assert( isset( $errors['password'] ), 'Short password is rejected.' );

$errors = Penalis_Policy::validate_registration( array_merge( $valid_registration, array( 'user_email' => 'nope' ) ) );
penalis_assert( isset( $errors['user_email'] ), 'Invalid email is rejected.' );

$errors = Penalis_Policy::validate_registration( array_merge( $valid_registration, array( 'user_login' => 'bad name' ) ) );
penalis_assert( isset( $errors['user_login'] ), 'Invalid username is rejected.' );

$errors = Penalis_Policy::validate_registration( array_merge( $valid_registration, array( 'penalis_consent' => '' ) ) );
penalis_assert( isset( $errors['penalis_consent'] ), 'Consent is required.' );

$errors = Penalis_Policy::validate_registration( array_merge( $valid_registration, array( 'penalis_website' => 'bot' ) ) );
penalis_assert( isset( $errors['_honeypot'] ), 'Filled honeypot is rejected.' );

penalis_same( '', Penalis_Policy::validate_password( 'twelve chars' ), 'Twelve-character password passes.' );
penalis_assert( '' !== Penalis_Policy::validate_password( 'short' ), 'Short password fails.' );
penalis_assert( '' !== Penalis_Policy::validate_password( str_repeat( 'a', 201 ) ), 'Overlong password fails.' );

penalis_same( array(), Penalis_Policy::validate_profile( array( 'display_name' => 'Ada', 'description' => 'Writer.' ) ), 'Valid profile passes.' );
penalis_same( array(), Penalis_Policy::validate_profile( array( 'description' => str_repeat( 'a', Penalis_Policy::MAX_BIO ) ) ), 'Bio at the 250-character maximum passes.' );
$errors = Penalis_Policy::validate_profile( array( 'description' => str_repeat( 'a', Penalis_Policy::MAX_BIO + 1 ) ) );
penalis_assert( isset( $errors['description'] ), 'Overlong bio (> 250 chars) is rejected.' );
penalis_same( "Baris 1\nBaris 2", Penalis_Policy::normalize_bio( "  Baris 1  \r\n\r\n \n\nBaris 2\n\n  " ), 'Bio normalization collapses blank lines to a single newline.' );
penalis_same( 250, Penalis_Policy::bio_length( "  " . str_repeat( 'a', 240 ) . "\n\n\n" . str_repeat( 'b', 9 ) . "  " ), 'Bio length counts normalized characters and single newlines.' );

penalis_same( 'penalis_id', Penalis_Policy::normalize_instagram( '  @penalis_id  ' ), 'Instagram normalization strips leading @ and trims whitespace.' );
penalis_same( 'penalis', Penalis_Policy::normalize_instagram( 'https://www.instagram.com/penalis/' ), 'Instagram profile URL normalizes to the bare handle.' );
penalis_same( '', Penalis_Policy::normalize_instagram( '   ' ), 'Blank Instagram normalizes to empty string.' );
penalis_same( '', Penalis_Policy::validate_instagram( '' ), 'Empty Instagram is valid because the field is optional.' );
penalis_same( '', Penalis_Policy::validate_instagram( '@penalis.seni_01' ), 'Instagram with letters, digits, dots, and underscores is valid.' );
penalis_same( '', Penalis_Policy::validate_instagram( 'https://instagram.com/penalis' ), 'Instagram profile URL with a valid handle passes validation.' );
penalis_assert( '' !== Penalis_Policy::validate_instagram( str_repeat( 'a', 31 ) ), 'Instagram longer than 30 characters is rejected.' );
penalis_assert( '' !== Penalis_Policy::validate_instagram( 'https://example.com/penalis' ), 'Non-Instagram URL is rejected.' );
penalis_assert( '' !== Penalis_Policy::validate_instagram( 'penalis-seni' ), 'Instagram with hyphens is rejected.' );

penalis_same(
	array(),
	Penalis_Policy::validate_registration( array_merge( $valid_registration, array( 'instagram' => '@penalis.id' ) ) ),
	'Registration with valid optional Instagram passes.'
);
$errors = Penalis_Policy::validate_registration( array_merge( $valid_registration, array( 'instagram' => 'bad handle!' ) ) );
penalis_assert( isset( $errors['instagram'] ), 'Registration with invalid Instagram is rejected.' );
$errors = Penalis_Policy::validate_profile( array( 'instagram' => 'bad handle!' ) );
penalis_assert( isset( $errors['instagram'] ), 'Profile with invalid Instagram is rejected.' );

$tags = Penalis_Policy::validate_tag_names( array( 'Poetry', 'poetry', '  Essays  ' ) );
penalis_same( array( 'Poetry', 'Essays' ), $tags['names'], 'Tags are trimmed and deduplicated.' );

$too_many = array();
for ( $i = 0; $i < 11; $i++ ) {
	$too_many[] = 'tag-' . $i;
}
penalis_assert( isset( Penalis_Policy::validate_tag_names( $too_many )['error'] ), 'More than ten tags is rejected.' );

penalis_assert( isset( Penalis_Policy::validate_tag_names( array( str_repeat( 'a', 51 ) ) )['error'] ), 'Overlong tag is rejected.' );

penalis_assert( Penalis_Policy::is_allowed_post_status( 'draft' ), 'Draft is allowed.' );
penalis_assert( Penalis_Policy::is_allowed_post_status( 'publish' ), 'Publish is allowed.' );
penalis_assert( ! Penalis_Policy::is_allowed_post_status( 'pending' ), 'Pending review is not offered by the dashboard.' );
penalis_assert( ! Penalis_Policy::is_allowed_post_status( 'private' ), 'Private is not allowed for writers.' );
penalis_assert( ! Penalis_Policy::is_allowed_post_status( 'future' ), 'Future is not allowed for writers.' );

/* -------------------------------------------------------------------------
 * Policy: tokens
 * ---------------------------------------------------------------------- */

$token = Penalis_Policy::generate_token();
penalis_assert( Penalis_Policy::is_token_format_valid( $token ), 'Generated challenge ID format is valid.' );
penalis_assert( strlen( $token ) >= 40 && strlen( $token ) <= 64, 'Generated challenge ID length is in range.' );
penalis_assert( $token !== Penalis_Policy::generate_token(), 'Challenge IDs are unique.' );
penalis_assert( ! Penalis_Policy::is_token_format_valid( 'short' ), 'Short challenge ID is rejected.' );
penalis_assert( ! Penalis_Policy::is_token_format_valid( str_repeat( '!', 50 ) ), 'Invalid characters are rejected.' );
penalis_assert( ! Penalis_Policy::is_token_format_valid( '123456' ), 'A six-digit code is never a valid challenge ID.' );

penalis_same( 600, Penalis_Policy::OTP_TTL, 'Verification codes expire after ten minutes.' );
penalis_same( 5, Penalis_Policy::OTP_MAX_ATTEMPTS, 'A challenge allows five attempts.' );
penalis_same( 6, Penalis_Policy::OTP_CODE_LENGTH, 'Verification codes are six digits.' );

/* -------------------------------------------------------------------------
 * Roles
 * ---------------------------------------------------------------------- */

$caps = Penalis_Roles::capabilities();
penalis_assert( ! empty( $caps['read'] ), 'Writer role can read.' );
penalis_assert( ! empty( $caps['upload_files'] ), 'Writer role can upload files.' );
penalis_assert( ! empty( $caps['edit_posts'] ), 'Writer role can edit own drafts.' );
penalis_assert( ! empty( $caps['delete_posts'] ), 'Writer role can delete own drafts.' );
penalis_assert( empty( $caps['publish_posts'] ), 'Writer role cannot publish posts nominally.' );
penalis_assert( empty( $caps['edit_published_posts'] ), 'Writer role cannot edit published posts nominally.' );
penalis_assert( empty( $caps['delete_published_posts'] ), 'Writer role cannot delete published posts nominally.' );
penalis_assert( empty( $caps['edit_others_posts'] ), 'Writer role cannot edit others\' posts.' );
penalis_assert( empty( $caps['delete_others_posts'] ), 'Writer role cannot delete others\' posts.' );
penalis_assert( empty( $caps['manage_options'] ), 'Writer role cannot manage options.' );
penalis_assert( empty( $caps['list_users'] ), 'Writer role cannot list users.' );
penalis_assert( empty( $caps['promote_users'] ), 'Writer role cannot promote users.' );
penalis_assert( empty( $caps['install_plugins'] ), 'Writer role cannot install plugins.' );
penalis_assert( empty( $caps['switch_themes'] ), 'Writer role cannot switch themes.' );
penalis_assert( empty( $caps['unfiltered_html'] ), 'Writer role cannot post unfiltered HTML.' );

// Registering the role strips legacy publish/edit-published/delete-published caps.
penalis_reset();
$GLOBALS['penalis_test_roles'][ Penalis_Roles::ROLE ] = new WP_Role(
	Penalis_Roles::ROLE,
	array(
		'read'                   => true,
		'edit_posts'             => true,
		'publish_posts'          => true,
		'edit_published_posts'   => true,
		'delete_published_posts' => true,
	)
);
Penalis_Roles::register();
$updated_writer_role = get_role( Penalis_Roles::ROLE );
penalis_assert( ! empty( $updated_writer_role->capabilities['edit_posts'] ), 'Penalis_Roles::register() preserves edit_posts.' );
penalis_assert( ! isset( $updated_writer_role->capabilities['publish_posts'] ), 'Penalis_Roles::register() removes publish_posts.' );
penalis_assert( ! isset( $updated_writer_role->capabilities['edit_published_posts'] ), 'Penalis_Roles::register() removes edit_published_posts.' );
penalis_assert( ! isset( $updated_writer_role->capabilities['delete_published_posts'] ), 'Penalis_Roles::register() removes delete_published_posts.' );

// Role escalation guard blocks unauthorized promotions to editor and author too.
$GLOBALS['penalis_test_users'][15] = new WP_User( 15, array( 'subscriber' ) );
$GLOBALS['penalis_test_users'][16] = new WP_User( 16, array( Penalis_Roles::ROLE ) );
$GLOBALS['penalis_test_current_user'] = 15;
Penalis_Access_Control::prevent_role_escalation( 16, 'editor', array( Penalis_Roles::ROLE ) );
penalis_same( array( Penalis_Roles::ROLE ), $GLOBALS['penalis_test_users'][16]->roles, 'Unauthorized promotion to editor is reverted.' );
Penalis_Access_Control::prevent_role_escalation( 16, 'author', array( Penalis_Roles::ROLE ) );
penalis_same( array( Penalis_Roles::ROLE ), $GLOBALS['penalis_test_users'][16]->roles, 'Unauthorized promotion to author is reverted.' );
Penalis_Access_Control::prevent_role_escalation( 16, 'administrator', array( Penalis_Roles::ROLE ) );
penalis_same( array( Penalis_Roles::ROLE ), $GLOBALS['penalis_test_users'][16]->roles, 'Unauthorized promotion to administrator is reverted.' );

/* -------------------------------------------------------------------------
 * Account status workflow
 * ---------------------------------------------------------------------- */

penalis_reset();
$GLOBALS['penalis_test_users'][1] = new WP_User( 1, array( 'subscriber' ) );

penalis_assert( Penalis_Account_Status::initialize_pending( 1 ), 'Pending account initializes.' );
penalis_same( 'pending_verification', Penalis_Account_Status::get_status( 1 ), 'New account starts unverified.' );
penalis_assert( ! Penalis_Account_Status::is_access_enabled( 1 ), 'New account has no access.' );
penalis_assert( ! Penalis_Account_Status::can_write( 1 ), 'New account cannot write.' );
penalis_assert( Penalis_Account_Status::is_managed_account( 1 ), 'New account is plugin-managed.' );
penalis_assert( Penalis_Account_Status::can_login( 1 ), 'Unverified account may sign in to view status.' );

// Verification now uses a six-digit code bound to the account, not a bearer
// token. The code itself is never stored; only an HMAC digest is.
$GLOBALS['wpdb'] = new Penalis_Test_WPDB();
$challenge       = Penalis_Otp::issue( 'registration', 1, 'user1@example.com' );
penalis_assert( ! is_wp_error( $challenge ), 'A registration challenge is issued.' );
penalis_assert( Penalis_Policy::is_token_format_valid( $challenge['challenge_id'] ), 'The challenge ID has the opaque token shape.' );
penalis_same( Penalis_Policy::OTP_RESEND_WAIT, $challenge['resend_after'], 'The response advertises the resend cooldown.' );
penalis_same( 1, count( $GLOBALS['penalis_test_mail'] ), 'Issuing a challenge sends exactly one email.' );
penalis_assert( 1 === preg_match( '/Kode verifikasi kamu:<\/p><p[^>]*>[0-9]{6}<\/p>/', $GLOBALS['penalis_test_mail'][0][2] ), 'The email contains a six-digit code.' );

$stored = get_user_meta( 1, '_penalis_otp_registration', true );
penalis_assert( is_array( $stored ), 'The challenge state is stored in user meta.' );
penalis_assert( ! isset( $stored['code'] ), 'The raw code is never stored.' );
penalis_same( 64, strlen( (string) $stored['hash'] ), 'Only a SHA-256 HMAC digest is stored.' );
penalis_same( 0, (int) $stored['attempts'], 'A new challenge starts with zero attempts.' );

// A wrong code is rejected and consumes an attempt.
$wrong = Penalis_Otp::consume( 'registration', $challenge['challenge_id'], '000000', static function () {
	return 'applied';
} );
penalis_assert( is_wp_error( $wrong ), 'A wrong code is rejected.' );
$stored = get_user_meta( 1, '_penalis_otp_registration', true );
penalis_same( 1, (int) $stored['attempts'], 'A failed attempt is counted.' );

// A code issued for another purpose cannot be consumed here.
$cross = Penalis_Otp::consume( 'email_change', $challenge['challenge_id'], '000000', static function () {
	return 'applied';
} );
penalis_assert( is_wp_error( $cross ), 'A challenge cannot be consumed under another purpose.' );

$result = Penalis_Account_Status::transition( 1, 'active', 'email_verified', 0 );
penalis_assert( true === $result, 'Verification transitions directly to active.' );
penalis_same( 'active', Penalis_Account_Status::get_status( 1 ), 'Status is active after email verification.' );
penalis_same( '', (string) get_user_meta( 1, '_penalis_otp_registration', true ), 'The challenge is cleared after the status change.' );
penalis_assert( Penalis_Account_Status::is_access_enabled( 1 ), 'Verified account has access.' );
penalis_assert( in_array( 'penalis_writer', $GLOBALS['penalis_test_users'][1]->roles, true ), 'Verified account receives the writer role.' );
penalis_same( 0, (int) get_user_meta( 1, Penalis_Account_Status::META_APPROVED_BY, true ), 'Self-service verification records actor 0.' );
$result = Penalis_Account_Status::transition( 1, 'suspended', 'admin_suspended', 2 );
penalis_assert( true === $result, 'Active account can be suspended.' );
penalis_assert( ! Penalis_Account_Status::is_access_enabled( 1 ), 'Suspended account loses access.' );
penalis_assert( ! Penalis_Account_Status::can_write( 1 ), 'Suspended account cannot write.' );
penalis_assert( ! Penalis_Account_Status::can_login( 1 ), 'Suspended account cannot sign in.' );
penalis_assert( in_array( 'subscriber', $GLOBALS['penalis_test_users'][1]->roles, true ), 'Suspended account loses the writer role.' );

$result = Penalis_Account_Status::transition( 1, 'active', 'admin_reactivated', 2 );
penalis_assert( true === $result, 'Suspended account can be reactivated.' );
penalis_assert( Penalis_Account_Status::can_write( 1 ), 'Reactivated account can write.' );
penalis_same( 2, (int) get_user_meta( 1, Penalis_Account_Status::META_APPROVED_BY, true ), 'Reactivation records administrator actor.' );

$result = Penalis_Account_Status::transition( 1, 'pending_verification', 'invalid', 2 );
penalis_assert( is_wp_error( $result ), 'Active account cannot return to unverified.' );

$log = Penalis_Account_Status::get_log( 1 );
penalis_assert( count( $log ) > 0, 'Status changes are audited.' );
penalis_assert( count( $log ) <= Penalis_Account_Status::LOG_LIMIT, 'Audit log is bounded.' );

// Instagram storage on account status.
Penalis_Account_Status::set_instagram( 1, '  @penalis.seni  ' );
penalis_same( 'penalis.seni', Penalis_Account_Status::get_instagram( 1 ), 'Instagram handle is normalized and stored.' );
Penalis_Account_Status::set_instagram( 1, '' );
penalis_same( '', Penalis_Account_Status::get_instagram( 1 ), 'Clearing Instagram removes the stored handle.' );

// Legacy account: no metadata, contributor role.
penalis_reset();
$GLOBALS['penalis_test_users'][5] = new WP_User( 5, array( 'contributor' ) );
penalis_same( '', Penalis_Account_Status::get_status( 5 ), 'Legacy account has no status.' );
penalis_assert( ! Penalis_Account_Status::is_access_enabled( 5 ), 'Legacy account is not enabled.' );
penalis_assert( ! Penalis_Account_Status::can_login( 5 ), 'Legacy account cannot sign in by default.' );
penalis_assert( ! Penalis_Account_Status::can_write( 5 ), 'Legacy account cannot write through the dashboard.' );
penalis_assert( ! Penalis_Account_Status::is_managed_account( 5 ), 'Legacy account is not plugin-managed.' );
penalis_assert( Penalis_Account_Status::is_legacy_account( 5 ), 'Contributor without metadata is a legacy account.' );

// Legacy conversion rules.
penalis_assert( Penalis_Policy::can_convert_legacy( 'pending_verification' ), 'Legacy accounts may start at email verification.' );
penalis_assert( Penalis_Policy::can_convert_legacy( 'active' ), 'Legacy accounts may convert directly to active.' );
penalis_assert( ! Penalis_Policy::can_convert_legacy( 'suspended' ), 'Legacy accounts cannot be converted to suspended.' );

// Role promotion rules.
penalis_assert( Penalis_Policy::can_promote_roles( array( 'subscriber' ) ), 'Subscribers may be promoted.' );
penalis_assert( Penalis_Policy::can_promote_roles( array( 'contributor' ) ), 'Legacy contributors may be promoted.' );
penalis_assert( Penalis_Policy::can_promote_roles( array( 'penalis_writer' ) ), 'Existing writers may be re-approved.' );
penalis_assert( Penalis_Policy::can_promote_roles( array() ), 'Accounts without a role may be promoted.' );
penalis_assert( ! Penalis_Policy::can_promote_roles( array( 'editor' ) ), 'Editors are never promoted by the workflow.' );
penalis_assert( ! Penalis_Policy::can_promote_roles( array( 'administrator' ) ), 'Administrators are never promoted by the workflow.' );
penalis_assert( ! Penalis_Policy::can_promote_roles( array( 'author' ) ), 'Authors are never promoted by the workflow.' );

// Conversion keeps the user ID and never touches posts.
$result = Penalis_Account_Status::convert_legacy( 5, 'active', 'admin_vouched', 2, true );
penalis_assert( true === $result, 'A legacy account can be converted directly to active.' );
penalis_same( 'active', Penalis_Account_Status::get_status( 5 ), 'Converted account is active.' );
penalis_assert( Penalis_Account_Status::is_access_enabled( 5 ), 'Converted account has dashboard access.' );
penalis_assert( Penalis_Account_Status::can_write( 5 ), 'Converted account can write immediately.' );
penalis_assert( Penalis_Account_Status::is_managed_account( 5 ), 'Converted account is now plugin-managed.' );
penalis_assert( ! Penalis_Account_Status::is_legacy_account( 5 ), 'Converted account is no longer legacy.' );
penalis_same( '1', (string) get_user_meta( 5, Penalis_Account_Status::META_VERIFIED, true ), 'Vouched conversion marks the email verified.' );
penalis_assert( Penalis_Account_Status::needs_password( 5 ), 'A vouched legacy account still needs a password.' );
penalis_assert( in_array( 'penalis_writer', $GLOBALS['penalis_test_users'][5]->roles, true ), 'Converted legacy account receives the writer role.' );

Penalis_Account_Status::clear_needs_password( 5 );
penalis_assert( ! Penalis_Account_Status::needs_password( 5 ), 'Setting a password clears the flag.' );

$result = Penalis_Account_Status::convert_legacy( 5, 'active', 'again', 2 );
penalis_assert( is_wp_error( $result ), 'A converted account cannot be converted twice.' );

// Regression: self-service activation sets a password before converting, so
// the account must not be flagged as still needing one.
penalis_reset();
$GLOBALS['penalis_test_users'][10] = new WP_User( 10, array( 'contributor' ) );
$result = Penalis_Account_Status::convert_legacy( 10, 'active', 'legacy_self_activated', 0, false );
penalis_assert( true === $result, 'Self-service activation converts directly to active.' );
penalis_assert( ! Penalis_Account_Status::needs_password( 10 ), 'Self-service activation does not flag the account as needing a password.' );
penalis_same( '1', (string) get_user_meta( 10, Penalis_Account_Status::META_VERIFIED, true ), 'Self-service activation marks the email verified.' );
penalis_assert( Penalis_Account_Status::can_write( 10 ), 'Self-service activated legacy account can write immediately.' );
penalis_assert( in_array( 'penalis_writer', $GLOBALS['penalis_test_users'][10]->roles, true ), 'Self-service activated legacy account receives the writer role.' );

// A stale flag from an earlier state is cleared by a self-service conversion.
penalis_reset();
$GLOBALS['penalis_test_users'][11] = new WP_User( 11, array( 'contributor' ) );
update_user_meta( 11, Penalis_Account_Status::META_NEEDS_PASSWORD, '1' );
$result = Penalis_Account_Status::convert_legacy( 11, 'active', 'legacy_self_activated', 0, false );
penalis_assert( true === $result, 'Conversion succeeds with a stale flag present.' );
penalis_assert( ! Penalis_Account_Status::needs_password( 11 ), 'Self-service conversion clears a stale needs-password flag.' );

// A legacy account converted through email verification starts unverified.
penalis_reset();
$GLOBALS['penalis_test_users'][7] = new WP_User( 7, array( 'contributor' ) );
$result = Penalis_Account_Status::convert_legacy( 7, 'pending_verification', 'legacy_self_activated', 0 );
penalis_assert( true === $result, 'A legacy account can start at email verification.' );
penalis_same( '0', (string) get_user_meta( 7, Penalis_Account_Status::META_VERIFIED, true ), 'Email-verification conversion leaves the email unverified.' );
penalis_assert( ! Penalis_Account_Status::can_write( 7 ), 'Unverified converted account cannot write.' );
penalis_assert( ! Penalis_Account_Status::needs_password( 7 ), 'Email-verification conversion does not flag a missing password.' );

// Non-legacy accounts cannot be converted.
penalis_reset();
$GLOBALS['penalis_test_users'][8] = new WP_User( 8, array( 'subscriber' ) );
penalis_assert( ! Penalis_Account_Status::is_legacy_account( 8 ), 'A subscriber is not a legacy account.' );
$result = Penalis_Account_Status::convert_legacy( 8, 'active', 'nope', 2 );
penalis_assert( is_wp_error( $result ), 'A non-legacy account cannot be converted.' );

// Editors and administrators are never treated as legacy accounts.
penalis_reset();
$GLOBALS['penalis_test_users'][9] = new WP_User( 9, array( 'editor' ) );
penalis_assert( ! Penalis_Account_Status::is_legacy_account( 9 ), 'An editor is not a legacy account.' );

// Unverified spam accounts can be suspended directly by an administrator, which
// also invalidates any pending verification code.
penalis_reset();
$GLOBALS['wpdb'] = new Penalis_Test_WPDB();
$GLOBALS['penalis_test_users'][6] = new WP_User( 6, array( 'subscriber' ) );
Penalis_Account_Status::initialize_pending( 6 );
$spam_challenge = Penalis_Otp::issue( 'registration', 6, 'user6@example.com' );
penalis_assert( ! is_wp_error( $spam_challenge ), 'Unverified account receives a verification challenge.' );
penalis_assert( true === Penalis_Account_Status::transition( 6, 'suspended', 'admin_suspended', 2 ), 'Unverified account can be suspended.' );
penalis_assert( ! Penalis_Account_Status::can_login( 6 ), 'Suspended unverified account cannot sign in.' );
penalis_assert( ! Penalis_Account_Status::can_write( 6 ), 'Suspended unverified account cannot write.' );
penalis_same( '', (string) get_user_meta( 6, '_penalis_otp_registration', true ), 'Suspending an unverified account invalidates its verification code.' );
penalis_assert( true === Penalis_Account_Status::transition( 6, 'active', 'admin_reactivated', 2 ), 'Suspended account can be activated by an administrator.' );
penalis_assert( Penalis_Account_Status::can_write( 6 ), 'Activated account can write.' );

/* -------------------------------------------------------------------------
 * Public display name
 * ---------------------------------------------------------------------- */

penalis_same(
	'Siti Sukentari',
	Penalis_Policy::resolve_display_name( 'auto', 'Siti', 'Sukentari', 'sukentari' ),
	'Automatic mode uses first and last name.'
);
penalis_same(
	'Siti',
	Penalis_Policy::resolve_display_name( 'auto', 'Siti', '', 'sukentari' ),
	'Automatic mode falls back to the first name.'
);
penalis_same(
	'Sukentari',
	Penalis_Policy::resolve_display_name( 'auto', '', 'Sukentari', 'sukentari' ),
	'Automatic mode falls back to the last name.'
);
penalis_same(
	'sukentari',
	Penalis_Policy::resolve_display_name( 'auto', '', '', 'sukentari' ),
	'Automatic mode falls back to the username.'
);
penalis_same(
	'Siti',
	Penalis_Policy::resolve_display_name( 'first', 'Siti', 'Sukentari', 'sukentari' ),
	'First-name mode ignores the last name.'
);
penalis_same(
	'Sukentari',
	Penalis_Policy::resolve_display_name( 'last', 'Siti', 'Sukentari', 'sukentari' ),
	'Last-name mode ignores the first name.'
);
penalis_same(
	'sukentari',
	Penalis_Policy::resolve_display_name( 'username', 'Siti', 'Sukentari', 'sukentari' ),
	'Username mode uses the login.'
);
penalis_same(
	'Sang Pujangga',
	Penalis_Policy::resolve_display_name( 'custom', 'Siti', 'Sukentari', 'sukentari', '  Sang   Pujangga ' ),
	'Custom names are normalised.'
);
penalis_same(
	'Siti Sukentari',
	Penalis_Policy::normalize_person_name( "  Siti \t Sukentari  " ),
	'Person names are trimmed and collapsed.'
);

$errors = Penalis_Policy::validate_profile(
	array(
		'display_name_mode' => 'first',
		'first_name'        => '',
		'last_name'         => 'Sukentari',
	)
);
penalis_assert( isset( $errors['first_name'] ), 'First-name mode requires a first name.' );

$errors = Penalis_Policy::validate_profile(
	array(
		'display_name_mode' => 'last',
		'first_name'        => 'Siti',
		'last_name'         => '',
	)
);
penalis_assert( isset( $errors['last_name'] ), 'Last-name mode requires a last name.' );

$errors = Penalis_Policy::validate_profile( array( 'display_name_mode' => 'nickname' ) );
penalis_assert( isset( $errors['display_name_mode'] ), 'Unknown modes are rejected.' );

$errors = Penalis_Policy::validate_profile(
	array(
		'display_name_mode' => 'custom',
		'display_name'      => 'A',
	)
);
penalis_assert( isset( $errors['display_name'] ), 'Short custom display names are rejected.' );

$errors = Penalis_Policy::validate_profile(
	array(
		'display_name_mode' => 'auto',
		'first_name'        => str_repeat( 'a', 45 ),
		'last_name'         => str_repeat( 'b', 45 ),
	)
);
penalis_assert( isset( $errors['display_name_mode'] ), 'Derived names longer than 80 characters are rejected.' );

$errors = Penalis_Policy::validate_profile( array( 'first_name' => str_repeat( 'a', 51 ) ) );
penalis_assert( isset( $errors['first_name'] ), 'Overlong first names are rejected.' );

penalis_assert(
	empty(
		Penalis_Policy::validate_profile(
			array(
				'display_name_mode' => 'auto',
				'first_name'        => 'Siti',
				'last_name'         => 'Sukentari',
			)
		)
	),
	'Valid name fields pass validation.'
);

penalis_assert(
	empty( Penalis_Policy::validate_profile( array( 'first_name' => '', 'last_name' => '' ) ) ),
	'Empty optional name fields pass validation.'
);

penalis_reset();
$GLOBALS['penalis_test_users'][7] = new WP_User( 7, array( 'subscriber' ) );
penalis_same( 'custom', Penalis_Account_Status::get_display_name_mode( 7 ), 'Missing preference defaults to a custom name.' );
update_user_meta( 7, Penalis_Account_Status::META_DISPLAY_NAME_MODE, 'auto' );
penalis_same( 'auto', Penalis_Account_Status::get_display_name_mode( 7 ), 'Stored preference is returned.' );
update_user_meta( 7, Penalis_Account_Status::META_DISPLAY_NAME_MODE, 'bogus' );
penalis_same( 'custom', Penalis_Account_Status::get_display_name_mode( 7 ), 'Unknown stored preferences fall back to custom.' );

/* -------------------------------------------------------------------------
 * Policy: email change authorization and validation
 * ---------------------------------------------------------------------- */

penalis_assert(
	Penalis_Policy::can_change_email( 'active', true ),
	'Active accounts with access may change their email address.'
);
penalis_assert(
	! Penalis_Policy::can_change_email( 'active', false ),
	'Active accounts without access may not change their email address.'
);
penalis_assert(
	! Penalis_Policy::can_change_email( 'pending_verification', true ),
	'Unverified accounts may not change their email address.'
);
penalis_assert(
	! Penalis_Policy::can_change_email( 'suspended', true ),
	'Suspended accounts may not change their email address.'
);
penalis_assert(
	Penalis_Policy::can_change_email( '', true ),
	'Legacy accounts with explicit access may change their email address.'
);

penalis_same( '', Penalis_Policy::validate_email_change( 'baru@example.com', 'lama@example.com' ), 'A new valid address passes.' );
penalis_same( '', Penalis_Policy::validate_email_change( 'baru@example.com' ), 'A valid address passes without a current address.' );
penalis_assert( '' !== Penalis_Policy::validate_email_change( '', 'lama@example.com' ), 'An empty address is rejected.' );
penalis_assert( '' !== Penalis_Policy::validate_email_change( 'bukan-email', 'lama@example.com' ), 'A malformed address is rejected.' );
penalis_assert(
	'' !== Penalis_Policy::validate_email_change( 'Lama@Example.com', 'lama@example.com' ),
	'Reusing the current address is rejected regardless of case.'
);
penalis_assert(
	'' !== Penalis_Policy::validate_email_change( str_repeat( 'a', 250 ) . '@example.com', 'lama@example.com' ),
	'Overlong addresses are rejected.'
);

/* -------------------------------------------------------------------------
 * Verification code hardening
 * ---------------------------------------------------------------------- */

// Five wrong attempts exhaust the challenge, even if the real code follows.
penalis_reset();
$GLOBALS['wpdb'] = new Penalis_Test_WPDB();
$GLOBALS['penalis_test_users'][30] = new WP_User( 30, array( 'subscriber' ) );
Penalis_Account_Status::initialize_pending( 30 );
$exhaust = Penalis_Otp::issue( 'registration', 30, 'user30@example.com' );
$real    = penalis_last_code();

for ( $i = 0; $i < Penalis_Policy::OTP_MAX_ATTEMPTS; $i++ ) {
	$attempt = Penalis_Otp::consume( 'registration', $exhaust['challenge_id'], '000000', static function () {
		return 'applied';
	} );
	penalis_assert( is_wp_error( $attempt ), 'A wrong code is rejected on attempt ' . ( $i + 1 ) . '.' );
}

$after_exhaust = Penalis_Otp::consume( 'registration', $exhaust['challenge_id'], $real, static function () {
	return 'applied';
} );
penalis_assert( is_wp_error( $after_exhaust ), 'The real code is refused after the attempt budget is spent.' );

// An expired challenge is refused even with the correct code.
penalis_reset();
$GLOBALS['wpdb'] = new Penalis_Test_WPDB();
$GLOBALS['penalis_test_users'][31] = new WP_User( 31, array( 'subscriber' ) );
Penalis_Account_Status::initialize_pending( 31 );
$expiring = Penalis_Otp::issue( 'registration', 31, 'user31@example.com' );
$expired  = get_user_meta( 31, '_penalis_otp_registration', true );
$expired['expires'] = time() - 1;
update_user_meta( 31, '_penalis_otp_registration', $expired );

$expired_result = Penalis_Otp::consume( 'registration', $expiring['challenge_id'], penalis_last_code(), static function () {
	return 'applied';
} );
penalis_assert( is_wp_error( $expired_result ), 'An expired challenge is refused.' );

// A second issue inside the cooldown is rate limited.
penalis_reset();
$GLOBALS['wpdb'] = new Penalis_Test_WPDB();
$GLOBALS['penalis_test_users'][32] = new WP_User( 32, array( 'subscriber' ) );
Penalis_Account_Status::initialize_pending( 32 );
$first_issue  = Penalis_Otp::issue( 'registration', 32, 'user32@example.com' );
$second_issue = Penalis_Otp::issue( 'registration', 32, 'user32@example.com' );
penalis_assert( ! is_wp_error( $first_issue ), 'The first issue succeeds.' );
penalis_assert( is_wp_error( $second_issue ), 'A resend inside the cooldown is rate limited.' );
penalis_same( 'penalis_rate_limited', $second_issue->get_error_code(), 'The cooldown reports a rate limit.' );

// A throttled resend keeps the code the writer already received usable.
$throttled_resend = Penalis_Registration::resend_verification( 'user32@example.com' );
penalis_same( $first_issue['challenge_id'], $throttled_resend['challenge_id'], 'A throttled resend returns the existing challenge ID.' );
penalis_same( 1, count( $GLOBALS['penalis_test_mail'] ), 'A throttled resend sends no additional email.' );

// A replacement challenge invalidates the previous code.
penalis_reset();
$GLOBALS['wpdb'] = new Penalis_Test_WPDB();
$GLOBALS['penalis_test_users'][33] = new WP_User( 33, array( 'subscriber' ) );
Penalis_Account_Status::initialize_pending( 33 );
$old_challenge = Penalis_Otp::issue( 'registration', 33, 'user33@example.com' );
$old_code      = penalis_last_code();

// Clear the cooldown budget so a replacement can be issued immediately.
$GLOBALS['penalis_test_transients'] = array();
$new_challenge = Penalis_Otp::issue( 'registration', 33, 'user33@example.com' );
penalis_assert( ! is_wp_error( $new_challenge ), 'A replacement challenge is issued after the cooldown.' );

$old_result = Penalis_Otp::consume( 'registration', $old_challenge['challenge_id'], $old_code, static function () {
	return 'applied';
} );
penalis_assert( is_wp_error( $old_result ), 'The previous code stops working after a replacement is issued.' );

// A failed delivery discards the challenge instead of leaving a usable code.
penalis_reset();
$GLOBALS['wpdb'] = new Penalis_Test_WPDB();
$GLOBALS['penalis_test_users'][34] = new WP_User( 34, array( 'subscriber' ) );
Penalis_Account_Status::initialize_pending( 34 );
$GLOBALS['penalis_test_mail_fails'] = true;
$failed_issue = Penalis_Otp::issue( 'registration', 34, 'user34@example.com' );
unset( $GLOBALS['penalis_test_mail_fails'] );
penalis_assert( is_wp_error( $failed_issue ), 'A failed delivery reports an error.' );
penalis_same( 'penalis_email_failed', $failed_issue->get_error_code(), 'The failure is reported as a mail failure.' );
penalis_same( '', (string) get_user_meta( 34, '_penalis_otp_registration', true ), 'A failed delivery leaves no usable challenge.' );

// A failed replacement restores the challenge from the earlier email.
penalis_reset();
$GLOBALS['wpdb'] = new Penalis_Test_WPDB();
$GLOBALS['penalis_test_users'][35] = new WP_User( 35, array( 'subscriber' ) );
Penalis_Account_Status::initialize_pending( 35 );
$delivered = Penalis_Otp::issue( 'registration', 35, 'user35@example.com' );
$delivered_code = penalis_last_code();

// Clear only the issuance budgets so a replacement can be attempted at once;
// the locator for the delivered challenge must survive.
foreach ( array_keys( $GLOBALS['penalis_test_transients'] ) as $transient_key ) {
	if ( 0 === strpos( (string) $transient_key, 'penalis_otp_budget_' ) ) {
		unset( $GLOBALS['penalis_test_transients'][ $transient_key ] );
	}
}

$GLOBALS['penalis_test_mail_fails'] = true;
$failed_replacement = Penalis_Otp::issue( 'registration', 35, 'user35@example.com' );
unset( $GLOBALS['penalis_test_mail_fails'] );
penalis_assert( is_wp_error( $failed_replacement ), 'A failed replacement reports an error.' );
penalis_same( $delivered['challenge_id'], (string) get_user_meta( 35, '_penalis_otp_registration', true )['id'], 'The earlier challenge is restored.' );

$restored = Penalis_Otp::consume( 'registration', $delivered['challenge_id'], $delivered_code, static function () {
	return 'applied';
} );
penalis_same( 'applied', $restored, 'The code from the earlier email still works after a failed replacement.' );

// The cumulative failure counter locks the account for every purpose.
penalis_reset();
$GLOBALS['wpdb'] = new Penalis_Test_WPDB();
$GLOBALS['penalis_test_users'][36] = new WP_User( 36, array( 'subscriber' ) );
Penalis_Account_Status::initialize_pending( 36 );
$locked_challenge = Penalis_Otp::issue( 'registration', 36, 'user36@example.com' );
$locked_code      = penalis_last_code();
update_user_meta( 36, '_penalis_otp_failures', Penalis_Policy::OTP_MAX_FAILURES );

$locked_consume = Penalis_Otp::consume( 'registration', $locked_challenge['challenge_id'], $locked_code, static function () {
	return 'applied';
} );
penalis_assert( is_wp_error( $locked_consume ), 'A locked account cannot confirm even the correct code.' );

$GLOBALS['penalis_test_transients'] = array();
$locked_issue = Penalis_Otp::issue( 'registration', 36, 'user36@example.com' );
penalis_assert( is_wp_error( $locked_issue ), 'A locked account cannot request a new code.' );

Penalis_Otp::unlock( 36 );
penalis_same( '', (string) get_user_meta( 36, '_penalis_otp_failures', true ), 'An administrator unlock clears the counter.' );
$unlocked_issue = Penalis_Otp::issue( 'registration', 36, 'user36@example.com' );
penalis_assert( ! is_wp_error( $unlocked_issue ), 'An unlocked account can request a code again.' );

// The wrong owner is rejected before any attempt is counted.
penalis_reset();
$GLOBALS['wpdb'] = new Penalis_Test_WPDB();
$GLOBALS['penalis_test_users'][37] = new WP_User( 37, array( 'penalis_writer' ) );
update_user_meta( 37, Penalis_Account_Status::META_STATUS, Penalis_Policy::STATUS_ACTIVE );
update_user_meta( 37, Penalis_Account_Status::META_ACCESS, '1' );
Penalis_Account_Status::set_pending_email( 37, 'baru37@example.com' );
$owner_challenge = Penalis_Otp::issue( 'email_change', 37, 'baru37@example.com' );
$owner_state     = get_user_meta( 37, '_penalis_otp_email_change', true );

$other_owner = Penalis_Otp::consume( 'email_change', $owner_challenge['challenge_id'], '000000', static function () {
	return 'applied';
}, 999 );
penalis_assert( is_wp_error( $other_owner ), 'A challenge cannot be consumed by another account.' );
penalis_same( (int) $owner_state['attempts'], (int) get_user_meta( 37, '_penalis_otp_email_change', true )['attempts'], 'A foreign owner consumes no attempt.' );
penalis_assert( is_array( get_user_meta( 37, '_penalis_otp_email_change', true ) ), 'A foreign owner leaves the challenge in place.' );

// A lock that cannot be acquired reports a busy server, not a wrong code.
penalis_reset();
$GLOBALS['wpdb'] = new Penalis_Test_WPDB();
$GLOBALS['penalis_test_users'][38] = new WP_User( 38, array( 'subscriber' ) );
Penalis_Account_Status::initialize_pending( 38 );
$GLOBALS['penalis_test_lock_available'] = false;
$busy_issue = Penalis_Otp::issue( 'registration', 38, 'user38@example.com' );
unset( $GLOBALS['penalis_test_lock_available'] );
penalis_assert( is_wp_error( $busy_issue ), 'A failed lock reports an error.' );
penalis_same( 'penalis_busy', $busy_issue->get_error_code(), 'A failed lock reports the busy code.' );
penalis_same( 503, $busy_issue->get_error_data()['status'], 'A failed lock reports HTTP 503.' );

// A daily issuance budget caps cumulative guessing per account.
penalis_reset();
$GLOBALS['wpdb'] = new Penalis_Test_WPDB();
$GLOBALS['penalis_test_users'][39] = new WP_User( 39, array( 'subscriber' ) );
Penalis_Account_Status::initialize_pending( 39 );

$day_key = 'penalis_otp_budget_' . hash_hmac( 'sha256', 'day_user:39', wp_salt( 'auth' ) );
set_transient(
	$day_key,
	array(
		'count' => Penalis_Policy::OTP_DAILY_ISSUES,
		'last'  => 0,
		'until' => time() + DAY_IN_SECONDS,
	),
	DAY_IN_SECONDS
);

$daily_capped = Penalis_Otp::issue( 'registration', 39, 'user39@example.com' );
penalis_assert( is_wp_error( $daily_capped ), 'The daily issue budget stops further codes.' );
penalis_same( 'penalis_rate_limited', $daily_capped->get_error_code(), 'The daily cap reports a rate limit.' );

// The daily budget is separate from the hourly one: a fresh hourly window does
// not reset it.
$GLOBALS['penalis_test_transients'] = array( $day_key => get_transient( $day_key ) );
$still_capped = Penalis_Otp::issue( 'registration', 39, 'user39@example.com' );
penalis_assert( is_wp_error( $still_capped ), 'Clearing hourly budgets does not reset the daily cap.' );

/* -------------------------------------------------------------------------
 * Email change challenge storage
 * ---------------------------------------------------------------------- */

penalis_reset();
$GLOBALS['wpdb'] = new Penalis_Test_WPDB();
$GLOBALS['penalis_test_users'][21] = new WP_User( 21, array( 'penalis_writer' ) );
update_user_meta( 21, Penalis_Account_Status::META_STATUS, Penalis_Policy::STATUS_ACTIVE );
update_user_meta( 21, Penalis_Account_Status::META_ACCESS, '1' );

Penalis_Account_Status::set_pending_email( 21, 'baru@example.com' );
penalis_same( 'baru@example.com', Penalis_Account_Status::get_pending_email( 21 ), 'The pending address is stored.' );

$penalis_email_challenge = Penalis_Otp::issue( 'email_change', 21, 'baru@example.com' );
penalis_assert( ! is_wp_error( $penalis_email_challenge ), 'An email change challenge is issued.' );
penalis_assert( Penalis_Policy::is_token_format_valid( $penalis_email_challenge['challenge_id'] ), 'The challenge ID has the opaque token shape.' );
penalis_same( 'baru@example.com', $GLOBALS['penalis_test_mail'][0][0], 'The code is sent to the candidate address, not the current one.' );

$penalis_email_state = get_user_meta( 21, '_penalis_otp_email_change', true );
penalis_assert( is_array( $penalis_email_state ), 'The email change challenge is stored.' );
penalis_same( 'baru@example.com', $penalis_email_state['email'], 'The challenge stores the candidate address.' );
penalis_assert( ! isset( $penalis_email_state['code'] ), 'The raw email change code is never stored.' );

// A registration challenge cannot confirm an email change.
$penalis_registration_challenge = Penalis_Otp::issue( 'registration', 21, 'user21@example.com' );
penalis_assert( is_wp_error( $penalis_registration_challenge ), 'A registration challenge is refused for an active account.' );

// Confirming the emailed code applies the new address and ends sessions on other devices only.
$GLOBALS['penalis_test_current_user']  = 21;
$GLOBALS['penalis_test_session_token'] = 'email-session-tok';
$penalis_change_result = Penalis_Email_Change::confirm(
	21,
	$penalis_email_challenge['challenge_id'],
	penalis_last_code()
);
penalis_assert( ! is_wp_error( $penalis_change_result ), 'A correct email change code is accepted.' );
penalis_same( 'baru@example.com', $GLOBALS['penalis_test_users'][21]->user_email, 'The account address is updated only after confirmation.' );
penalis_same( '', Penalis_Account_Status::get_pending_email( 21 ), 'The pending address is cleared after confirmation.' );
penalis_same( 'user21@example.com', $GLOBALS['penalis_test_mail'][1][0], 'The previous address receives the security notice.' );
penalis_same( 'email-session-tok', $GLOBALS['penalis_test_other_sessions_destroyed'] ?? '', 'Confirming an email change ends sessions on other devices while keeping the current session.' );
penalis_assert( empty( $GLOBALS['penalis_test_sessions_destroyed'] ), 'Confirming an email change does not destroy the current browser session.' );

// The consumed code cannot be replayed.
$penalis_replay = Penalis_Email_Change::confirm(
	21,
	$penalis_email_challenge['challenge_id'],
	penalis_last_code()
);
penalis_assert( is_wp_error( $penalis_replay ), 'A consumed email change code cannot be reused.' );

// A resend reissues for the stored candidate, not a browser-supplied address.
penalis_reset();
$GLOBALS['wpdb'] = new Penalis_Test_WPDB();
$GLOBALS['penalis_test_users'][22] = new WP_User( 22, array( 'penalis_writer' ) );
update_user_meta( 22, Penalis_Account_Status::META_STATUS, Penalis_Policy::STATUS_ACTIVE );
update_user_meta( 22, Penalis_Account_Status::META_ACCESS, '1' );

$penalis_missing_resend = Penalis_Email_Change::resend( 22 );
penalis_assert( is_wp_error( $penalis_missing_resend ), 'A resend without a pending change is refused.' );

Penalis_Account_Status::set_pending_email( 22, 'calon@example.com' );
$penalis_resend_result = Penalis_Email_Change::resend( 22 );
penalis_assert( ! is_wp_error( $penalis_resend_result ), 'A resend reissues the challenge.' );
penalis_same( 'calon@example.com', $penalis_resend_result['pendingEmail'], 'The resend uses the stored candidate address.' );
penalis_same( 'calon@example.com', $GLOBALS['penalis_test_mail'][0][0], 'The resent code goes to the stored candidate address.' );

Penalis_Account_Status::clear_email_change( 21 );
penalis_same( '', Penalis_Account_Status::get_pending_email( 21 ), 'Clearing removes the pending address.' );

