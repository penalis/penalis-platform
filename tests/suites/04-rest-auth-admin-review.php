<?php
/**
 * REST authorization, native REST hardening, administrator review surface, and writer REST endpoints.
 *
 * @package Penalis_Platform
 */

/* -------------------------------------------------------------------------
 * Authorization and native REST hardening (Phase 3)
 * ---------------------------------------------------------------------- */
/**
 * Register a post for the authorization tests.
 *
 * @param int    $id     Post ID.
 * @param int    $author Author ID.
 * @param string $status Post status.
 * @param string $type   Post type.
 * @return void
 */
function penalis_auth_post( $id, $author, $status = 'draft', $type = 'post' ) {
	$post              = new WP_Post();
	$post->ID          = (int) $id;
	$post->post_author = (int) $author;
	$post->post_status = $status;
	$post->post_type   = $type;
	$GLOBALS['penalis_test_posts'][ (int) $id ] = $post;
}

/**
 * Register an active writer for the authorization tests.
 *
 * @param int $id User ID.
 * @return void
 */
function penalis_auth_writer( $id ) {
	$user = new WP_User( (int) $id, array( 'penalis_writer' ) );
	$user->meta[ Penalis_Account_Status::META_STATUS ] = array( Penalis_Policy::STATUS_ACTIVE );
	$user->meta[ Penalis_Account_Status::META_ACCESS ] = array( '1' );
	$GLOBALS['penalis_test_users'][ (int) $id ] = $user;
}

/**
 * Register an account in a given status.
 *
 * @param int    $id     User ID.
 * @param string $status Account status.
 * @param string $role   Role.
 * @return void
 */
function penalis_auth_account( $id, $status, $role = 'subscriber' ) {
	$user = new WP_User( (int) $id, array( $role ) );
	$user->meta[ Penalis_Account_Status::META_STATUS ] = array( $status );
	$user->meta[ Penalis_Account_Status::META_ACCESS ] = array( '0' );
	$GLOBALS['penalis_test_users'][ (int) $id ] = $user;
}

/**
 * Run the REST dispatch guard as the given user.
 *
 * @param int                 $user_id Acting user.
 * @param string              $route   Route.
 * @param string              $method  HTTP method.
 * @return mixed
 */
function penalis_guard( $user_id, $route, $method ) {
	$GLOBALS['penalis_test_current_user'] = (int) $user_id;

	return Penalis_Access_Control::guard_rest_request( null, null, new WP_REST_Request( $method, $route ) );
}

// The retired writer publish endpoints are gone and refuse direct requests.
penalis_reset();
penalis_auth_writer( 10 );
penalis_auth_post( 100, 10, 'draft' );
$GLOBALS['penalis_test_current_user'] = 10;

penalis_assert( ! method_exists( 'Penalis_Rest_Api', 'publish_article' ), 'The writer publish handler no longer exists.' );
penalis_assert( ! method_exists( 'Penalis_Rest_Api', 'unpublish_article' ), 'The writer unpublish handler no longer exists.' );

$legacy_publish = Penalis_Rest_Api::reject_legacy_publish( new WP_REST_Request( 'POST', '/penalis/v1/articles/100/publish' ) );
penalis_assert( is_wp_error( $legacy_publish ), 'The retired publish endpoint answers with an error.' );
penalis_same( 'penalis_publish_forbidden', $legacy_publish->get_error_code(), 'The retired publish endpoint reports the publish error code.' );
penalis_same( 403, $legacy_publish->get_error_data()['status'], 'The retired publish endpoint answers 403.' );

$legacy_unpublish = Penalis_Rest_Api::reject_legacy_publish( new WP_REST_Request( 'POST', '/penalis/v1/articles/100/unpublish' ) );
penalis_same( 'penalis_publish_forbidden', $legacy_unpublish->get_error_code(), 'The retired unpublish endpoint reports the publish error code.' );

// A direct REST request to the retired route is refused before dispatch.
$direct_publish = penalis_guard( 10, '/penalis/v1/articles/100/publish', 'POST' );
penalis_assert( is_wp_error( $direct_publish ), 'A writer cannot reach the retired publish route.' );
penalis_same( 'penalis_rest_forbidden', $direct_publish->get_error_code(), 'The retired publish route is outside the write allowlist.' );

// Account self-service routes stay reachable for pending verification accounts.
penalis_auth_account( 12, Penalis_Policy::STATUS_PENDING_VERIFICATION );
penalis_assert( null === penalis_guard( 12, '/penalis/v1/account/profile', 'POST' ), 'An unverified account may update its own profile.' );
penalis_assert( null === penalis_guard( 12, '/penalis/v1/account/password', 'POST' ), 'An unverified account may change its own password.' );
penalis_same( 'penalis_account_inactive', penalis_guard( 12, '/wp/v2/posts', 'POST' )->get_error_code(), 'An unverified account cannot write posts.' );

// Anonymous requests are passed through so core can answer unauthenticated.
penalis_assert( null === penalis_guard( 0, '/wp/v2/posts', 'POST' ), 'The guard leaves anonymous requests to core.' );

// Taxonomies are readable but never writable for writers; the dashboard uses
// its own narrow tag endpoint instead of taxonomy administration.
penalis_reset();
penalis_auth_writer( 10 );
penalis_assert( null === penalis_guard( 10, '/wp/v2/categories', 'GET' ), 'A writer may read categories.' );
penalis_assert( null === penalis_guard( 10, '/wp/v2/tags', 'GET' ), 'A writer may read tags.' );
penalis_same( 'penalis_rest_forbidden', penalis_guard( 10, '/wp/v2/categories', 'POST' )->get_error_code(), 'A writer cannot create categories through core REST.' );
penalis_same( 'penalis_rest_forbidden', penalis_guard( 10, '/wp/v2/categories/5', 'DELETE' )->get_error_code(), 'A writer cannot delete categories through core REST.' );
penalis_same( 'penalis_rest_forbidden', penalis_guard( 10, '/wp/v2/tags/5', 'POST' )->get_error_code(), 'A writer cannot update tags through core REST.' );
penalis_assert( null === penalis_guard( 10, '/penalis/v1/tags', 'POST' ), 'A writer may use the narrow tag endpoint.' );

// Administrator and editor workflows are untouched by the guard.
$GLOBALS['penalis_test_users'][20] = new WP_User( 20, array( 'administrator' ) );
$GLOBALS['penalis_test_users'][21] = new WP_User( 21, array( 'editor' ) );
penalis_assert( null === penalis_guard( 20, '/wp/v2/posts', 'POST' ), 'An administrator may write posts through core REST.' );
penalis_assert( null === penalis_guard( 20, '/penalis/v1/articles/100/publish', 'POST' ), 'An administrator is not restricted by the writer allowlist.' );
penalis_assert( null === penalis_guard( 21, '/wp/v2/posts/100', 'POST' ), 'An editor is not restricted by the writer allowlist.' );

// Reviewers without a Penalis writer status may still open the dashboard API.
$GLOBALS['penalis_test_current_user'] = 21;
penalis_assert( true === Penalis_Rest_Api::require_logged_in(), 'An editor may reach the dashboard API without a writer status.' );

$editor_account = Penalis_Rest_Api::get_account();
penalis_assert( $editor_account instanceof WP_REST_Response, 'An editor receives an account payload.' );
$editor_data = $editor_account->get_data();
penalis_assert( true === $editor_data['isReviewer'], 'The account payload marks an editor as a reviewer.' );
penalis_assert( false === $editor_data['isAdministrator'], 'The account payload does not mark an editor as an administrator.' );
penalis_assert( false === $editor_data['canWrite'], 'An editor does not gain writer capabilities in the dashboard.' );
penalis_assert( true === $editor_data['canView'], 'An editor may view the dashboard.' );
penalis_same( 'Reviewer', $editor_data['statusLabel'], 'An editor without a writer status is labelled Reviewer.' );
penalis_same( 'editor', $editor_data['role'], 'The account payload resolves an editor to the staff role.' );

$GLOBALS['penalis_test_current_user'] = 20;
penalis_assert( true === Penalis_Rest_Api::require_logged_in(), 'An administrator may reach the dashboard API.' );
$admin_account = Penalis_Rest_Api::get_account()->get_data();
penalis_assert( true === $admin_account['isReviewer'], 'The account payload marks an administrator as a reviewer.' );
penalis_same( 'Administrator', $admin_account['statusLabel'], 'An administrator keeps the Administrator label.' );
penalis_same( 'administrator', $admin_account['role'], 'The account payload resolves an administrator to the staff role.' );

// A staff account that also holds writer access is still staff: Penalis policy
// forbids the hybrid case, so the dashboard must not open the writer UI.
penalis_same(
	'editor',
	Penalis_Policy::dashboard_role( false, true, Penalis_Policy::STATUS_ACTIVE, true ),
	'A reviewer with writer access still resolves to staff.'
);
penalis_same(
	'administrator',
	Penalis_Policy::dashboard_role( true, true, Penalis_Policy::STATUS_ACTIVE, true ),
	'An administrator with writer access still resolves to staff.'
);
penalis_same(
	'writer',
	Penalis_Policy::dashboard_role( false, false, Penalis_Policy::STATUS_ACTIVE, true ),
	'An active writer resolves to the writer role.'
);
penalis_same(
	'pending',
	Penalis_Policy::dashboard_role( false, false, Penalis_Policy::STATUS_PENDING_VERIFICATION, false ),
	'A published author without access resolves to pending.'
);
penalis_same(
	'suspended',
	Penalis_Policy::dashboard_role( false, false, Penalis_Policy::STATUS_SUSPENDED, false ),
	'A suspended account resolves to suspended.'
);

// A writer without an active status is still refused by the dashboard API.
penalis_auth_account( 13, Penalis_Policy::STATUS_SUSPENDED );
$GLOBALS['penalis_test_current_user'] = 13;
$suspended_check = Penalis_Rest_Api::require_logged_in();
penalis_assert( is_wp_error( $suspended_check ), 'A suspended account is refused by the dashboard API.' );
penalis_same( 'penalis_account_inactive', $suspended_check->get_error_code(), 'A suspended account reports the inactive error code.' );
unset( $GLOBALS['penalis_test_current_user'] );

// Single-item IDOR: another writer's draft, pending post, and media.
penalis_reset();
penalis_auth_writer( 10 );
penalis_auth_writer( 11 );
penalis_auth_post( 100, 10, 'publish' );
penalis_auth_post( 101, 10, 'pending' );
penalis_auth_post( 102, 10, 'draft' );
penalis_auth_post( 310, 10, 'inherit', 'attachment' );

penalis_assert( null === penalis_guard( 11, '/wp/v2/posts/100', 'GET' ), 'A writer may read another writer\'s published article.' );
penalis_same( 'penalis_rest_forbidden', penalis_guard( 11, '/wp/v2/posts/101', 'GET' )->get_error_code(), 'A writer cannot read another writer\'s pending submission.' );
penalis_same( 'penalis_rest_forbidden', penalis_guard( 11, '/wp/v2/posts/102', 'GET' )->get_error_code(), 'A writer cannot read another writer\'s draft.' );
penalis_same( 'penalis_rest_forbidden', penalis_guard( 11, '/wp/v2/media/310', 'GET' )->get_error_code(), 'A writer cannot read another writer\'s media.' );
penalis_assert( null === penalis_guard( 10, '/wp/v2/media/310', 'GET' ), 'A writer may read their own media.' );
penalis_assert( null === penalis_guard( 10, '/wp/v2/posts/102', 'GET' ), 'A writer may read their own draft.' );
penalis_assert( null === penalis_guard( 11, '/wp/v2/media/999', 'GET' ), 'A missing item is left to core for its own 404.' );
penalis_assert( null === penalis_guard( 11, '/wp/v2/posts', 'GET' ), 'The list endpoint is not affected by the single-item guard.' );

// An administrator reads every item.
$GLOBALS['penalis_test_users'][20] = new WP_User( 20, array( 'administrator' ) );
penalis_assert( null === penalis_guard( 20, '/wp/v2/posts/101', 'GET' ), 'An administrator may read any submission.' );
penalis_assert( null === penalis_guard( 20, '/wp/v2/media/310', 'GET' ), 'An administrator may read any media item.' );

// Core REST insert guard: status, author, ownership and editorial lock.
penalis_reset();
penalis_auth_writer( 10 );
penalis_auth_writer( 11 );
penalis_auth_post( 100, 10, 'draft' );
penalis_auth_post( 101, 10, 'publish' );
penalis_auth_post( 102, 10, 'pending' );
penalis_auth_post( 310, 10, 'inherit', 'attachment' );
penalis_auth_post( 311, 11, 'inherit', 'attachment' );
$GLOBALS['penalis_test_current_user'] = 10;

$prepared = new stdClass();
$created  = Penalis_Access_Control::enforce_post_insert(
	$prepared,
	new WP_REST_Request( 'POST', '/wp/v2/posts', array( 'status' => 'draft' ) )
);
penalis_assert( ! is_wp_error( $created ), 'A writer may create a draft.' );
penalis_same( 10, $created->post_author, 'The server derives the author of a new draft.' );

$publish = Penalis_Access_Control::enforce_post_insert(
	new stdClass(),
	new WP_REST_Request( 'POST', '/wp/v2/posts', array( 'status' => 'publish' ) )
);
penalis_assert( is_wp_error( $publish ), 'A writer cannot set a post status to publish.' );
penalis_same( 'penalis_publish_forbidden', $publish->get_error_code(), 'Publishing through core REST uses the publish error code.' );

$pending = Penalis_Access_Control::enforce_post_insert(
	new stdClass(),
	new WP_REST_Request( 'POST', '/wp/v2/posts', array( 'status' => 'pending' ) )
);
penalis_same( 'penalis_invalid_status', $pending->get_error_code(), 'A writer cannot park a post in pending.' );

$spoof = Penalis_Access_Control::enforce_post_insert(
	new stdClass(),
	new WP_REST_Request( 'POST', '/wp/v2/posts', array( 'author' => 11 ) )
);
penalis_same( 'penalis_invalid_author', $spoof->get_error_code(), 'A writer cannot assign another author.' );

$foreign = new stdClass();
$foreign->ID = 100;
$GLOBALS['penalis_test_current_user'] = 11;
penalis_same(
	'penalis_not_owner',
	Penalis_Access_Control::enforce_post_insert( $foreign, new WP_REST_Request( 'POST', '/wp/v2/posts/100', array( 'status' => 'draft' ) ) )->get_error_code(),
	'A writer cannot update another writer\'s draft.'
);

$GLOBALS['penalis_test_current_user'] = 10;
$published_update = new stdClass();
$published_update->ID = 101;
$published_result = Penalis_Access_Control::enforce_post_insert( $published_update, new WP_REST_Request( 'POST', '/wp/v2/posts/101' ) );
penalis_same( 'penalis_editorial_locked', $published_result->get_error_code(), 'A writer cannot update their own published article.' );

$review_update = new stdClass();
$review_update->ID = 102;
$review_result = Penalis_Access_Control::enforce_post_insert( $review_update, new WP_REST_Request( 'POST', '/wp/v2/posts/102' ) );
penalis_same( 'penalis_editorial_locked', $review_result->get_error_code(), 'A writer cannot update a submission under review.' );

$own_draft_update = new stdClass();
$own_draft_update->ID = 100;
penalis_assert(
	! is_wp_error( Penalis_Access_Control::enforce_post_insert( $own_draft_update, new WP_REST_Request( 'POST', '/wp/v2/posts/100', array( 'status' => 'draft' ) ) ) ),
	'A writer may update their own draft.'
);

$foreign_media = new stdClass();
$foreign_media_result = Penalis_Access_Control::enforce_post_insert(
	$foreign_media,
	new WP_REST_Request( 'POST', '/wp/v2/posts', array( 'status' => 'draft', 'featured_media' => 311 ) )
);
penalis_same( 'penalis_invalid_media', $foreign_media_result->get_error_code(), 'A writer cannot use another writer\'s media as a featured image.' );

$own_media = new stdClass();
penalis_assert(
	! is_wp_error(
		Penalis_Access_Control::enforce_post_insert(
			$own_media,
			new WP_REST_Request( 'POST', '/wp/v2/posts', array( 'status' => 'draft', 'featured_media' => 310 ) )
		)
	),
	'A writer may use their own media as a featured image.'
);

$privileged = Penalis_Access_Control::enforce_post_insert(
	new stdClass(),
	new WP_REST_Request( 'POST', '/wp/v2/posts', array( 'status' => 'draft', 'sticky' => true ) )
);
penalis_same( 'penalis_invalid_field', $privileged->get_error_code(), 'A writer cannot make a post sticky.' );

// Administrators keep native post behaviour, including publishing.
$GLOBALS['penalis_test_users'][20] = new WP_User( 20, array( 'administrator' ) );
$GLOBALS['penalis_test_current_user'] = 20;
$admin_prepared = new stdClass();
penalis_assert(
	! is_wp_error(
		Penalis_Access_Control::enforce_post_insert(
			$admin_prepared,
			new WP_REST_Request( 'POST', '/wp/v2/posts', array( 'status' => 'publish' ) )
		)
	),
	'An administrator may publish through core REST.'
);
$admin_update = new stdClass();
$admin_update->ID = 101;
penalis_assert(
	! is_wp_error( Penalis_Access_Control::enforce_post_insert( $admin_update, new WP_REST_Request( 'POST', '/wp/v2/posts/101' ) ) ),
	'An administrator may update a published article through core REST.'
);

// Attachment insert guard: ownership, parent, author and status.
penalis_reset();
penalis_auth_writer( 10 );
penalis_auth_writer( 11 );
penalis_auth_post( 100, 10, 'draft' );
penalis_auth_post( 101, 11, 'draft' );
penalis_auth_post( 310, 10, 'inherit', 'attachment' );
penalis_auth_post( 311, 11, 'inherit', 'attachment' );
$GLOBALS['penalis_test_current_user'] = 10;

$media_create = new stdClass();
penalis_assert(
	! is_wp_error( Penalis_Access_Control::enforce_attachment_insert( $media_create, new WP_REST_Request( 'POST', '/wp/v2/media' ) ) ),
	'A writer may upload media.'
);
penalis_same( 10, $media_create->post_author, 'The server derives the author of a new attachment.' );

$media_spoof = new stdClass();
penalis_same(
	'penalis_invalid_author',
	Penalis_Access_Control::enforce_attachment_insert( $media_spoof, new WP_REST_Request( 'POST', '/wp/v2/media', array( 'author' => 11 ) ) )->get_error_code(),
	'A writer cannot upload media for another account.'
);

$media_foreign_update = new stdClass();
$media_foreign_update->ID = 311;
penalis_same(
	'penalis_not_found',
	Penalis_Access_Control::enforce_attachment_insert( $media_foreign_update, new WP_REST_Request( 'POST', '/wp/v2/media/311' ) )->get_error_code(),
	'A writer cannot update another writer\'s media (404, not 403).'
);

$media_status = new stdClass();
penalis_same(
	'penalis_invalid_status',
	Penalis_Access_Control::enforce_attachment_insert( $media_status, new WP_REST_Request( 'POST', '/wp/v2/media', array( 'status' => 'publish' ) ) )->get_error_code(),
	'A writer cannot publish an attachment post.'
);

$media_parent_foreign = new stdClass();
penalis_same(
	'penalis_invalid_media_parent',
	Penalis_Access_Control::enforce_attachment_insert( $media_parent_foreign, new WP_REST_Request( 'POST', '/wp/v2/media', array( 'post' => 101 ) ) )->get_error_code(),
	'A writer cannot attach media to another writer\'s article.'
);

$media_parent_own = new stdClass();
penalis_assert(
	! is_wp_error( Penalis_Access_Control::enforce_attachment_insert( $media_parent_own, new WP_REST_Request( 'POST', '/wp/v2/media', array( 'post' => 100 ) ) ) ),
	'A writer may attach media to their own article.'
);

$media_own_update = new stdClass();
$media_own_update->ID = 310;
penalis_assert(
	! is_wp_error( Penalis_Access_Control::enforce_attachment_insert( $media_own_update, new WP_REST_Request( 'POST', '/wp/v2/media/310' ) ) ),
	'A writer may update their own media.'
);

$GLOBALS['penalis_test_users'][20] = new WP_User( 20, array( 'administrator' ) );
$GLOBALS['penalis_test_current_user'] = 20;
penalis_assert(
	! is_wp_error( Penalis_Access_Control::enforce_attachment_insert( new stdClass(), new WP_REST_Request( 'POST', '/wp/v2/media', array( 'post' => 101, 'author' => 11 ) ) ) ),
	'An administrator is unaffected by the attachment insert guard.'
);

// Media parameters are also refused before the upload is written: core's
// attachment controller casts the prepared object to an array without checking
// for WP_Error, so the filter alone would refuse only after the file exists.
penalis_reset();
penalis_auth_writer( 10 );
penalis_auth_writer( 11 );
penalis_auth_post( 100, 10, 'draft' );
penalis_auth_post( 101, 11, 'draft' );

penalis_assert(
	null === penalis_guard( 10, '/wp/v2/media', 'POST' ),
	'A writer may upload media through the dispatch guard: the author is derived server-side.'
);

$GLOBALS['penalis_test_current_user'] = 10;
$media_dispatch_spoof = Penalis_Access_Control::guard_rest_request(
	null,
	null,
	new WP_REST_Request( 'POST', '/wp/v2/media', array( 'author' => 11 ) )
);
penalis_same( 'penalis_invalid_author', $media_dispatch_spoof->get_error_code(), 'A writer cannot spoof the media author before dispatch.' );

$media_dispatch_status = Penalis_Access_Control::guard_rest_request(
	null,
	null,
	new WP_REST_Request( 'POST', '/wp/v2/media', array( 'status' => 'publish' ) )
);
penalis_same( 'penalis_invalid_status', $media_dispatch_status->get_error_code(), 'A writer cannot publish an attachment before dispatch.' );

$media_dispatch_parent = Penalis_Access_Control::guard_rest_request(
	null,
	null,
	new WP_REST_Request( 'POST', '/wp/v2/media', array( 'post' => 101 ) )
);
penalis_same( 'penalis_invalid_media_parent', $media_dispatch_parent->get_error_code(), 'A writer cannot attach media to another writer\'s article before dispatch.' );

$media_dispatch_own = Penalis_Access_Control::guard_rest_request(
	null,
	null,
	new WP_REST_Request( 'POST', '/wp/v2/media', array( 'post' => 100, 'status' => 'inherit' ) )
);
penalis_assert( null === $media_dispatch_own, 'A writer may attach media to their own article before dispatch.' );

$media_dispatch_update = Penalis_Access_Control::guard_rest_request(
	null,
	null,
	new WP_REST_Request( 'POST', '/wp/v2/media/310' )
);
penalis_assert( null === $media_dispatch_update, 'The media dispatch guard leaves updates to the insert filter.' );

$GLOBALS['penalis_test_users'][20] = new WP_User( 20, array( 'administrator' ) );
$GLOBALS['penalis_test_current_user'] = 20;
$media_dispatch_admin = Penalis_Access_Control::guard_rest_request(
	null,
	null,
	new WP_REST_Request( 'POST', '/wp/v2/media', array( 'author' => 11, 'post' => 101, 'status' => 'publish' ) )
);
penalis_assert( null === $media_dispatch_admin, 'An administrator is unaffected by the media dispatch guard.' );

// Meta capability mapping for writers, editors and administrators.
penalis_reset();
penalis_auth_writer( 10 );
penalis_auth_writer( 11 );
penalis_auth_post( 100, 10, 'draft' );
penalis_auth_post( 101, 10, 'publish' );
penalis_auth_post( 102, 10, 'pending' );
penalis_auth_post( 103, 11, 'draft' );
penalis_auth_post( 310, 10, 'inherit', 'attachment' );
penalis_auth_post( 311, 11, 'inherit', 'attachment' );
penalis_auth_post( 400, 10, 'publish', 'page' );

/**
 * Whether a capability check ends with do_not_allow.
 *
 * @param string $cap     Capability.
 * @param int    $user_id User ID.
 * @param int    $post_id Post ID.
 * @return bool
 */
function penalis_cap_denied( $cap, $user_id, $post_id ) {
	$caps = Penalis_Access_Control::map_meta_cap( array( $cap ), $cap, (int) $user_id, array( (int) $post_id ) );

	return in_array( 'do_not_allow', $caps, true );
}

penalis_assert( ! penalis_cap_denied( 'edit_post', 10, 100 ), 'A writer may edit their own draft.' );
penalis_assert( penalis_cap_denied( 'edit_post', 10, 101 ), 'A writer may not edit their own published article.' );
penalis_assert( penalis_cap_denied( 'edit_post', 10, 102 ), 'A writer may not edit a submission under review.' );
penalis_assert( penalis_cap_denied( 'edit_post', 10, 103 ), 'A writer may not edit another writer\'s draft.' );
penalis_assert( penalis_cap_denied( 'publish_post', 10, 100 ), 'A writer never gets publish_post, even on their own draft.' );
penalis_assert( penalis_cap_denied( 'delete_post', 10, 101 ), 'A writer may not delete their own published article.' );
penalis_assert( ! penalis_cap_denied( 'delete_post', 10, 100 ), 'A writer may still delete their own draft.' );
penalis_assert( penalis_cap_denied( 'delete_post', 10, 103 ), 'A writer may not delete another writer\'s article.' );
penalis_assert( ! penalis_cap_denied( 'edit_post', 10, 310 ), 'A writer may edit their own attachment.' );
penalis_assert( penalis_cap_denied( 'edit_post', 10, 311 ), 'A writer may not edit another writer\'s attachment.' );
penalis_assert( penalis_cap_denied( 'edit_post', 10, 400 ), 'A writer may not reach a page through a meta capability.' );

$GLOBALS['penalis_test_users'][20] = new WP_User( 20, array( 'administrator' ) );
$GLOBALS['penalis_test_users'][21] = new WP_User( 21, array( 'editor' ) );
penalis_assert( ! penalis_cap_denied( 'edit_post', 20, 101 ), 'An administrator may edit a published article.' );
penalis_assert( ! penalis_cap_denied( 'delete_post', 20, 101 ), 'An administrator may take down a published article.' );
penalis_assert( ! penalis_cap_denied( 'publish_post', 20, 100 ), 'An administrator keeps publish_post.' );
penalis_assert( ! penalis_cap_denied( 'edit_post', 21, 101 ), 'An editor may edit a published article.' );
penalis_assert( ! penalis_cap_denied( 'edit_post', 21, 311 ), 'An editor may edit any media item.' );

// An inactive writer loses every meta capability.
$GLOBALS['penalis_test_users'][11]->meta[ Penalis_Account_Status::META_ACCESS ] = array( '0' );
penalis_assert( penalis_cap_denied( 'edit_post', 11, 103 ), 'A writer without access cannot edit their own draft.' );
penalis_assert( penalis_cap_denied( 'delete_post', 11, 103 ), 'A writer without access cannot delete their own draft.' );

// List queries stay narrowed for writers and wide for administrators.
penalis_reset();
penalis_auth_writer( 10 );
$GLOBALS['penalis_test_current_user'] = 10;
$writer_query = Penalis_Access_Control::force_own_post_query( array(), new WP_REST_Request( 'GET', '/wp/v2/posts' ) );
penalis_same( 10, $writer_query['author'], 'Post list queries are forced to the current writer.' );
$writer_media_query = Penalis_Access_Control::force_own_media_query( array(), new WP_REST_Request( 'GET', '/wp/v2/media' ) );
penalis_same( 10, $writer_media_query['author'], 'Media list queries are forced to the current writer.' );

$GLOBALS['penalis_test_users'][20] = new WP_User( 20, array( 'administrator' ) );
$GLOBALS['penalis_test_current_user'] = 20;
penalis_assert( ! isset( Penalis_Access_Control::force_own_post_query( array(), new WP_REST_Request( 'GET', '/wp/v2/posts' ) )['author'] ), 'An administrator\'s post query is not rewritten.' );
penalis_assert( ! isset( Penalis_Access_Control::force_own_media_query( array(), new WP_REST_Request( 'GET', '/wp/v2/media' ) )['author'] ), 'An administrator\'s media query is not rewritten.' );

// A tampered editorial state never reopens a published article.
penalis_reset();
penalis_auth_writer( 10 );
penalis_auth_post( 500, 10, 'publish' );
$GLOBALS['penalis_test_posts'][500]->meta[ Penalis_Editorial_Policy::META_STATE ] = array( Penalis_Editorial_Policy::STATE_DRAFT );
penalis_same( Penalis_Editorial_Policy::STATE_PUBLISHED, Penalis_Editorial_Workflow::get_state( 500 ), 'Stored draft metadata cannot override a published status.' );
penalis_assert( ! Penalis_Editorial_Workflow::can_writer_edit( 500, 10 ), 'A tampered state does not reopen a published article.' );

penalis_auth_post( 501, 10, 'pending' );
$GLOBALS['penalis_test_posts'][501]->meta[ Penalis_Editorial_Policy::META_STATE ] = array( Penalis_Editorial_Policy::STATE_DRAFT );
penalis_same( Penalis_Editorial_Policy::STATE_PENDING_REVIEW, Penalis_Editorial_Workflow::get_state( 501 ), 'Stored draft metadata cannot override a pending status.' );

// The insert-data guard is the last line of defence for any write path.
penalis_reset();
penalis_auth_writer( 10 );
penalis_auth_post( 100, 10, 'draft' );
penalis_auth_post( 101, 10, 'publish' );
$GLOBALS['penalis_test_current_user'] = 10;

$downgraded = Penalis_Access_Control::guard_writer_publish_status( array( 'post_status' => 'publish' ), array() );
penalis_same( 'draft', $downgraded['post_status'], 'A writer publish attempt is downgraded to draft.' );

$future = Penalis_Access_Control::guard_writer_publish_status( array( 'post_status' => 'future' ), array() );
penalis_same( 'draft', $future['post_status'], 'A writer scheduled post is downgraded to draft.' );

$private = Penalis_Access_Control::guard_writer_publish_status( array( 'post_status' => 'private' ), array() );
penalis_same( 'draft', $private['post_status'], 'A writer private post is downgraded to draft.' );

$draft_kept = Penalis_Access_Control::guard_writer_publish_status( array( 'post_status' => 'draft' ), array() );
penalis_same( 'draft', $draft_kept['post_status'], 'A writer draft is left alone.' );

$live_kept = Penalis_Access_Control::guard_writer_publish_status( array( 'post_status' => 'publish' ), array( 'ID' => 101 ) );
penalis_same( 'publish', $live_kept['post_status'], 'The guard never unpublishes an already published article.' );

$GLOBALS['penalis_test_users'][20] = new WP_User( 20, array( 'administrator' ) );
$GLOBALS['penalis_test_current_user'] = 20;
$admin_publish = Penalis_Access_Control::guard_writer_publish_status( array( 'post_status' => 'publish' ), array() );
penalis_same( 'publish', $admin_publish['post_status'], 'An administrator publish is untouched by the insert-data guard.' );

$GLOBALS['penalis_test_users'][21] = new WP_User( 21, array( 'editor' ) );
$GLOBALS['penalis_test_current_user'] = 21;
$editor_publish = Penalis_Access_Control::guard_writer_publish_status( array( 'post_status' => 'publish' ), array() );
penalis_same( 'publish', $editor_publish['post_status'], 'An editor publish is untouched by the insert-data guard.' );

$GLOBALS['penalis_test_current_user'] = 0;
$guest_publish = Penalis_Access_Control::guard_writer_publish_status( array( 'post_status' => 'publish' ), array() );
penalis_same( 'publish', $guest_publish['post_status'], 'An anonymous insert is left to core.' );

// wp-admin access restriction tests.
$GLOBALS['penalis_test_users'][30] = new WP_User( 30, array( 'penalis_writer' ) );
$GLOBALS['penalis_test_current_user'] = 30;
penalis_assert( true === Penalis_Access_Control::restrict_admin_access( false ), 'A writer is restricted from accessing wp-admin.' );
penalis_same( Penalis_Dashboard::dashboard_url(), $GLOBALS['penalis_test_redirect']['location'] ?? '', 'A restricted user is redirected to the dashboard.' );

$GLOBALS['penalis_test_doing_ajax'] = true;
penalis_assert( false === Penalis_Access_Control::restrict_admin_access( false ), 'An AJAX request is allowed through restrict_admin_access.' );
$GLOBALS['penalis_test_doing_ajax'] = false;

$GLOBALS['penalis_test_users'][31] = new WP_User( 31, array( 'editor' ) );
$GLOBALS['penalis_test_current_user'] = 31;
penalis_assert( false === Penalis_Access_Control::restrict_admin_access( false ), 'An editor is allowed in wp-admin.' );

$GLOBALS['penalis_test_users'][32] = new WP_User( 32, array( 'administrator' ) );
$GLOBALS['penalis_test_current_user'] = 32;
penalis_assert( false === Penalis_Access_Control::restrict_admin_access( false ), 'An administrator is allowed in wp-admin.' );

// login_redirect tests.
penalis_same( Penalis_Dashboard::dashboard_url(), Penalis_Access_Control::redirect_after_login( 'https://example.com/wp-admin/', 'https://example.com/wp-admin/', $GLOBALS['penalis_test_users'][30] ), 'Non-staff user is redirected to dashboard upon login.' );
penalis_same( 'https://example.com/wp-admin/', Penalis_Access_Control::redirect_after_login( 'https://example.com/wp-admin/', 'https://example.com/wp-admin/', $GLOBALS['penalis_test_users'][32] ), 'Administrator login redirect is untouched.' );

// Native wp-login.php authentication tests.
$GLOBALS['pagenow'] = 'wp-login.php';
$blocked_writer_login = Penalis_Access_Control::block_login( $GLOBALS['penalis_test_users'][30], 'user30', 'pass' );
penalis_assert( is_wp_error( $blocked_writer_login ) && 'penalis_staff_only_login' === $blocked_writer_login->get_error_code(), 'Non-staff account is blocked from authenticating via wp-login.php.' );
$allowed_admin_login = Penalis_Access_Control::block_login( $GLOBALS['penalis_test_users'][32], 'user32', 'pass' );
penalis_assert( $allowed_admin_login instanceof WP_User, 'Administrator is allowed to authenticate via wp-login.php.' );

$native_login_roles = array( 'author' => true, 'contributor' => false, 'subscriber' => false );
$native_admin_url   = 'https://example.com/wp-admin/';
$native_user_id     = 9000;
foreach ( $native_login_roles as $native_role => $can_enter_admin ) {
	++$native_user_id;
	$native_user                                     = new WP_User( $native_user_id, array( $native_role ) );
	$GLOBALS['penalis_test_users'][ $native_user_id ] = $native_user;
	$GLOBALS['penalis_test_current_user']             = $native_user_id;
	$native_login                                    = Penalis_Access_Control::block_login( $native_user, $native_user->user_login, 'pass' );
	penalis_same( $can_enter_admin, $native_login instanceof WP_User, "$native_role native login follows the wp-admin role policy." );
	penalis_same( ! $can_enter_admin, Penalis_Access_Control::restrict_admin_access( false ), "$native_role wp-admin access follows the role policy." );
	penalis_same( $can_enter_admin ? $native_admin_url : Penalis_Dashboard::dashboard_url(), Penalis_Access_Control::redirect_after_login( $native_admin_url, $native_admin_url, $native_user ), "$native_role is sent to the appropriate dashboard." );
	penalis_assert( ! Penalis_Admin::can_access(), "$native_role cannot open the Penalis curation console." );
	unset( $GLOBALS['penalis_test_users'][ $native_user_id ] );
}
$GLOBALS['penalis_test_current_user'] = 9000;
$GLOBALS['penalis_test_users'][9000]  = new WP_User( 9000, array( 'author' ) );
penalis_same( 'publish', Penalis_Access_Control::guard_writer_publish_status( array( 'post_status' => 'publish' ), array() )['post_status'], 'A native WordPress author can publish directly.' );
unset( $GLOBALS['penalis_test_users'][9000] );
$GLOBALS['penalis_test_current_user'] = 32;
$GLOBALS['pagenow'] = 'index.php';

// generic_login_error preservation tests.
penalis_assert( false !== strpos( Penalis_Access_Control::generic_login_error( $blocked_writer_login->get_error_message() ), 'dashboard' ), 'Native login denial pointing to the dashboard is preserved.' );
penalis_same( 'Username atau password salah.', Penalis_Access_Control::generic_login_error( 'Unknown error' ), 'Arbitrary error is replaced with generic message.' );

/* -------------------------------------------------------------------------
 * Administrator review surface (Phase 4)
 * ---------------------------------------------------------------------- */

// Labels are user-facing Indonesian copy, not internal state codes.
penalis_same( 'Draft', Penalis_Editorial_Policy::state_label( Penalis_Editorial_Policy::STATE_DRAFT ), 'Draft has an Indonesian label.' );
penalis_same( 'Menunggu review', Penalis_Editorial_Policy::state_label( Penalis_Editorial_Policy::STATE_PENDING_REVIEW ), 'Pending review has an Indonesian label.' );
penalis_same( 'Perlu revisi', Penalis_Editorial_Policy::state_label( Penalis_Editorial_Policy::STATE_CHANGES_REQUESTED ), 'Requested changes has an Indonesian label.' );
penalis_same( 'Ditolak', Penalis_Editorial_Policy::state_label( Penalis_Editorial_Policy::STATE_REJECTED ), 'Rejected has an Indonesian label.' );
penalis_same( 'Terbit', Penalis_Editorial_Policy::state_label( Penalis_Editorial_Policy::STATE_PUBLISHED ), 'Published has an Indonesian label.' );
penalis_same( 'Tidak diketahui', Penalis_Editorial_Policy::state_label( 'unknown' ), 'An unknown state has a safe label.' );

penalis_same( 'Disetujui dan diterbitkan', Penalis_Editorial_Policy::action_label( Penalis_Editorial_Policy::ACTION_APPROVE ), 'Approval has an Indonesian label.' );
penalis_same( 'Diminta revisi', Penalis_Editorial_Policy::action_label( Penalis_Editorial_Policy::ACTION_REQUEST_CHANGES ), 'Requested changes has an Indonesian label.' );
penalis_same( 'Ditolak', Penalis_Editorial_Policy::action_label( Penalis_Editorial_Policy::ACTION_REJECT ), 'Rejection has an Indonesian label.' );
penalis_same( 'Dibuka kembali', Penalis_Editorial_Policy::action_label( Penalis_Editorial_Policy::ACTION_REOPEN ), 'Reopen has an Indonesian label.' );
penalis_same( 'Di-submit penulis', Penalis_Editorial_Policy::action_label( Penalis_Editorial_Policy::ACTION_SUBMIT ), 'Submission has an Indonesian label.' );
penalis_same( 'Di-submit ulang penulis', Penalis_Editorial_Policy::action_label( Penalis_Editorial_Policy::ACTION_RESUBMIT ), 'Resubmission has an Indonesian label.' );

// The buttons shown must match the transitions the state machine accepts.
penalis_same(
	array(
		Penalis_Editorial_Policy::ACTION_APPROVE,
		Penalis_Editorial_Policy::ACTION_REQUEST_CHANGES,
		Penalis_Editorial_Policy::ACTION_REJECT,
	),
	Penalis_Editorial_Admin::actions_for_state( Penalis_Editorial_Policy::STATE_PENDING_REVIEW ),
	'A submission under review offers approve, request changes, and reject.'
);
penalis_same(
	array( Penalis_Editorial_Policy::ACTION_REOPEN ),
	Penalis_Editorial_Admin::actions_for_state( Penalis_Editorial_Policy::STATE_REJECTED ),
	'A rejected submission offers only reopen.'
);
penalis_same(
	array(),
	Penalis_Editorial_Admin::actions_for_state( Penalis_Editorial_Policy::STATE_PUBLISHED ),
	'A published article offers no reviewer action.'
);
penalis_same(
	array(),
	Penalis_Editorial_Admin::actions_for_state( Penalis_Editorial_Policy::STATE_DRAFT ),
	'A draft offers no reviewer action.'
);
penalis_same(
	array(),
	Penalis_Editorial_Admin::actions_for_state( Penalis_Editorial_Policy::STATE_CHANGES_REQUESTED ),
	'A submission waiting for the writer offers no reviewer action.'
);

// Every offered action is a reviewer action and is accepted by the policy.
foreach ( Penalis_Editorial_Policy::states() as $state ) {
	foreach ( Penalis_Editorial_Admin::actions_for_state( $state ) as $action ) {
		penalis_assert(
			Penalis_Editorial_Policy::is_reviewer_action( $action ),
			"The review screen never offers the writer action {$action}."
		);
		penalis_assert(
			Penalis_Editorial_Policy::can_transition( $state, $action ),
			"The review screen only offers transitions the policy accepts ({$state}:{$action})."
		);
	}
}

// Review queue filters are normalized once and shared by the screen and URLs.
penalis_same(
	array(
		's'       => '',
		'author'  => 0,
		'cat'     => 0,
		'from'    => '',
		'to'      => '',
		'cycle'   => 0,
		'orderby' => 'modified',
		'order'   => 'DESC',
	),
	Penalis_Editorial_Admin::parse_list_filters( array() ),
	'An empty filter request keeps the historical default sort.'
);
penalis_same(
	array(
		's'       => 'Hujan',
		'author'  => 12,
		'cat'     => 7,
		'from'    => '2026-11-01',
		'to'      => '2026-11-18',
		'cycle'   => 2,
		'orderby' => 'submitted',
		'order'   => 'ASC',
	),
	Penalis_Editorial_Admin::parse_list_filters(
		array(
			's'       => '  <b>Hujan</b>  ',
			'author'  => '12',
			'cat'     => '7',
			'from'    => '2026-11-18',
			'to'      => '2026-11-01',
			'cycle'   => '2',
			'orderby' => 'submitted',
			'order'   => 'asc',
		)
	),
	'Filters are sanitized, an inverted date range is swapped, and order is uppercased.'
);

$invalid_filters = Penalis_Editorial_Admin::parse_list_filters(
	array(
		's'       => str_repeat( 'a', 120 ),
		'author'  => '-4',
		'cat'     => 'not-a-number',
		'from'    => '2026-02-30',
		'to'      => '18-11-2026',
		'cycle'   => '-2',
		'orderby' => 'drop table',
		'order'   => 'sideways',
	)
);
penalis_assert( 100 === strlen( $invalid_filters['s'] ), 'A long search string is capped.' );
penalis_same( 0, $invalid_filters['author'], 'A negative author ID is rejected.' );
penalis_same( 0, $invalid_filters['cat'], 'A non-numeric category is rejected.' );
penalis_same( '', $invalid_filters['from'], 'An impossible calendar date is rejected.' );
penalis_same( '', $invalid_filters['to'], 'A date in the wrong format is rejected.' );
penalis_same( 0, $invalid_filters['cycle'], 'A negative review cycle is rejected.' );
penalis_same( 'modified', $invalid_filters['orderby'], 'An unknown sort field falls back to modified.' );
penalis_same( 'DESC', $invalid_filters['order'], 'An unknown sort direction falls back to DESC.' );

$plain_args = Penalis_Editorial_Admin::query_args( Penalis_Editorial_Policy::STATE_PENDING_REVIEW, 1, 20 );
penalis_same( 'modified', $plain_args['orderby'], 'The unfiltered queue keeps its original sort.' );
penalis_assert( ! isset( $plain_args['meta_query'] ), 'The unfiltered pending queue needs no extra meta clauses.' );

$filtered_args = Penalis_Editorial_Admin::query_args(
	Penalis_Editorial_Policy::STATE_PENDING_REVIEW,
	1,
	20,
	array(
		's'      => 'Hujan',
		'author' => 12,
		'cat'    => 7,
		'cycle'  => 2,
		'from'   => '2026-11-01',
		'to'     => '2026-11-18',
	)
);
penalis_same( array( 'pending' ), $filtered_args['post_status'], 'Filters never change the editorial state clause.' );
penalis_same( 'Hujan', $filtered_args['s'], 'Search text reaches WP_Query.' );
penalis_same( 12, $filtered_args['author'], 'Author reaches WP_Query.' );
penalis_same( 7, $filtered_args['cat'], 'Category reaches WP_Query.' );
penalis_same( Penalis_Editorial_Policy::META_REVIEW_CYCLE, $filtered_args['meta_query'][0]['key'], 'A cycle filter becomes a meta clause.' );
penalis_same( 2, $filtered_args['meta_query'][0]['value'], 'The requested cycle is used as the meta value.' );
penalis_same( Penalis_Editorial_Policy::META_SUBMITTED_AT, $filtered_args['meta_query'][1]['key'], 'The lower date bound uses the submitted timestamp.' );
penalis_same( '>=', $filtered_args['meta_query'][1]['compare'], 'The from date is an inclusive lower bound.' );
penalis_same( Penalis_Editorial_Policy::META_SUBMITTED_AT, $filtered_args['meta_query'][2]['key'], 'The upper date bound uses the submitted timestamp.' );
penalis_same( '<=', $filtered_args['meta_query'][2]['compare'], 'The to date is an inclusive upper bound.' );
penalis_assert( $filtered_args['meta_query'][2]['value'] > $filtered_args['meta_query'][1]['value'], 'The upper timestamp is later than the lower one.' );

$merged_args = Penalis_Editorial_Admin::query_args(
	Penalis_Editorial_Policy::STATE_CHANGES_REQUESTED,
	1,
	20,
	array( 'cycle' => 2 )
);
penalis_same( Penalis_Editorial_Policy::META_STATE, $merged_args['meta_query'][0]['key'], 'The state meta clause is preserved.' );
penalis_same( Penalis_Editorial_Policy::STATE_CHANGES_REQUESTED, $merged_args['meta_query'][0]['value'], 'The state value is preserved.' );
penalis_same( Penalis_Editorial_Policy::META_REVIEW_CYCLE, $merged_args['meta_query'][1]['key'], 'The cycle clause is appended to the state clause.' );

$wrapped_args = Penalis_Editorial_Admin::query_args( Penalis_Editorial_Policy::STATE_DRAFT, 1, 20, array( 'cycle' => 1 ) );
penalis_same( 'AND', $wrapped_args['meta_query']['relation'], 'An OR state clause is wrapped in AND before filtering.' );
penalis_same( 'OR', $wrapped_args['meta_query'][0]['relation'], 'The original OR group is kept intact.' );
penalis_same( Penalis_Editorial_Policy::META_REVIEW_CYCLE, $wrapped_args['meta_query'][1]['key'], 'The filter applies outside the OR group.' );

$sorted_args = Penalis_Editorial_Admin::query_args(
	Penalis_Editorial_Policy::STATE_PENDING_REVIEW,
	1,
	20,
	array(
		'orderby' => 'submitted',
		'order'   => 'asc',
	)
);
penalis_same( array( 'penalis_sort' => 'ASC' ), $sorted_args['orderby'], 'Sorting by submitted uses the named meta clause.' );
penalis_same( Penalis_Editorial_Policy::META_SUBMITTED_AT, $sorted_args['meta_query']['penalis_sort']['key'], 'The submitted timestamp drives the sort.' );
penalis_same( 'EXISTS', $sorted_args['meta_query']['penalis_sort']['compare'], 'The sort clause does not add a value restriction.' );

penalis_reset();
penalis_editorial_post( 700, 10, 'pending' );
penalis_editorial_post( 701, 11, 'pending' );
penalis_same(
	2,
	Penalis_Editorial_Workflow::count_matching_posts( Penalis_Editorial_Admin::query_args( Penalis_Editorial_Policy::STATE_PENDING_REVIEW, 1, 20 ) ),
	'Both pending submissions are counted without a filter.'
);
penalis_same(
	1,
	Penalis_Editorial_Workflow::count_matching_posts( Penalis_Editorial_Admin::query_args( Penalis_Editorial_Policy::STATE_PENDING_REVIEW, 1, 20, array( 'author' => 11 ) ) ),
	'The author filter narrows the submission count.'
);

$filtered_list_url = Penalis_Editorial_Admin::list_url(
	Penalis_Editorial_Policy::STATE_REJECTED,
	array(
		's'       => 'Hujan',
		'orderby' => 'title',
	)
);
penalis_assert( false !== strpos( $filtered_list_url, 'state=rejected' ), 'State is kept in filtered list URLs.' );
penalis_assert( false !== strpos( $filtered_list_url, 's=Hujan' ), 'Search is kept in filtered list URLs.' );
penalis_assert( false !== strpos( $filtered_list_url, 'orderby=title' ), 'Sort is kept in filtered list URLs.' );
penalis_assert( false === strpos( $filtered_list_url, 'order=DESC' ), 'Default filter values are omitted from URLs.' );

$return_args = Penalis_Editorial_Admin::return_args(
	Penalis_Editorial_Policy::STATE_REJECTED,
	array( 's' => 'Hujan' )
);
$filtered_detail_url = Penalis_Editorial_Admin::detail_url( 700, $return_args );
penalis_assert( false !== strpos( $filtered_detail_url, 'post_id=700' ), 'Detail URLs still identify the post.' );
penalis_assert( false !== strpos( $filtered_detail_url, 'state=rejected' ), 'Detail URLs carry the state for the back link.' );
penalis_assert( false !== strpos( $filtered_detail_url, 's=Hujan' ), 'Detail URLs carry the active filters.' );

// Published review tab defaults to publish date (`date DESC`) and displays
// `post_date` instead of falling back to `post_modified` on admin edits.
penalis_same( 'date', Penalis_Editorial_Admin::default_orderby_for_state( Penalis_Editorial_Policy::STATE_PUBLISHED ), 'Published review tab defaults to publish-date sort.' );
penalis_same( 'modified', Penalis_Editorial_Admin::default_orderby_for_state( Penalis_Editorial_Policy::STATE_PENDING_REVIEW ), 'Pending review tab keeps modified sort by default.' );

$pub_default_filters = Penalis_Editorial_Admin::parse_list_filters( array(), Penalis_Editorial_Policy::STATE_PUBLISHED );
penalis_same( 'date', $pub_default_filters['orderby'], 'Empty filters on the Published tab default to date sort.' );

$pub_default_args = Penalis_Editorial_Admin::query_args( Penalis_Editorial_Policy::STATE_PUBLISHED, 1, 20 );
penalis_same( 'date', $pub_default_args['orderby'], 'Published review tab queries sort by publish date by default.' );
penalis_same( 'DESC', $pub_default_args['order'], 'Published review tab queries sort descending by default.' );

$pub_modified_args = Penalis_Editorial_Admin::query_args(
	Penalis_Editorial_Policy::STATE_PUBLISHED,
	1,
	20,
	array( 'orderby' => 'modified' )
);
penalis_same( 'modified', $pub_modified_args['orderby'], 'Reviewers can still explicitly sort the Published tab by last modified.' );

$pub_default_url = Penalis_Editorial_Admin::list_url( Penalis_Editorial_Policy::STATE_PUBLISHED, $pub_default_filters );
penalis_assert( false === strpos( $pub_default_url, 'orderby=' ), 'Default publish-date sort is omitted from Published tab URLs.' );

$pub_modified_url = Penalis_Editorial_Admin::list_url( Penalis_Editorial_Policy::STATE_PUBLISHED, array( 'orderby' => 'modified' ) );
penalis_assert( false !== strpos( $pub_modified_url, 'orderby=modified' ), 'Explicit modified sort is preserved on Published tab URLs.' );

penalis_reset();
$admin_edited_pub                    = penalis_editorial_post( 790, 10, 'publish', Penalis_Editorial_Policy::STATE_PUBLISHED );
$admin_edited_pub->post_date         = '2022-05-10 14:30:00';
$admin_edited_pub->post_date_gmt     = '2022-05-10 07:30:00';
$admin_edited_pub->post_modified     = '2026-11-26 10:03:00';
$admin_edited_pub->post_modified_gmt = '2026-11-26 03:03:00';
penalis_same(
	Penalis_Datetime::format_local( '2022-05-10 14:30:00', 'j M Y H:i' ),
	Penalis_Editorial_Admin::format_list_date( $admin_edited_pub, Penalis_Editorial_Policy::STATE_PUBLISHED ),
	'Published review tab formats post_date even when an older published article was modified later in wp-admin.'
);

$pending_with_submit                    = penalis_editorial_post( 791, 10, 'pending', Penalis_Editorial_Policy::STATE_PENDING_REVIEW );
$pending_with_submit->post_date         = '2026-11-01 08:00:00';
$pending_with_submit->post_modified     = '2026-11-26 10:03:00';
$pending_submit_ts                      = 1795410000;
update_post_meta( 791, Penalis_Editorial_Policy::META_SUBMITTED_AT, $pending_submit_ts );
penalis_same(
	Penalis_Datetime::format( $pending_submit_ts, 'j M Y H:i' ),
	Penalis_Editorial_Admin::format_list_date( $pending_with_submit, Penalis_Editorial_Policy::STATE_PENDING_REVIEW ),
	'Pending review tab continues to display the submission timestamp.'
);

penalis_assert( Penalis_Editorial_Admin::should_show_pending_notice( 'dashboard' ), 'Pending review notice renders on the WordPress Dashboard screen.' );
penalis_assert( Penalis_Editorial_Admin::should_show_pending_notice( 'edit-post' ), 'Pending review notice renders on the Posts list screen.' );
penalis_assert( ! Penalis_Editorial_Admin::should_show_pending_notice( 'toplevel_page_penalis-event' ), 'Pending review notice stays hidden on Penalis Event screens.' );
penalis_assert( ! Penalis_Editorial_Admin::should_show_pending_notice( 'toplevel_page_penalis-platform' ), 'Pending review notice stays hidden on Penalis Platform screens.' );
penalis_assert( ! Penalis_Editorial_Admin::should_show_pending_notice( 'plugins' ), 'Pending review notice stays hidden on unrelated admin screens like Plugins.' );
penalis_assert( ! Penalis_Editorial_Admin::should_show_pending_notice( '' ), 'Pending review notice stays hidden when no screen ID is available.' );

// Published-article takedown is audited and recoverable; drafts stay disposable.
penalis_reset();
penalis_editorial_writer( 10 );
penalis_editorial_admin( 20 );
penalis_editorial_post( 800, 10, 'publish' );
penalis_editorial_post( 801, 10, 'draft' );

penalis_assert( Penalis_Article_Takedown::is_protected_post( get_post( 800 ) ), 'A published article is protected from writer deletion.' );
penalis_assert( ! Penalis_Article_Takedown::is_protected_post( get_post( 801 ) ), 'A draft is not protected from writer deletion.' );
penalis_assert( penalis_cap_denied( 'delete_post', 10, 800 ), 'The capability layer refuses a writer deleting a published article.' );
penalis_assert( ! penalis_cap_denied( 'delete_post', 10, 801 ), 'The capability layer still allows a writer deleting a draft.' );
penalis_assert( ! penalis_cap_denied( 'delete_post', 20, 800 ), 'A reviewer keeps the ability to take down a published article.' );

$GLOBALS['penalis_test_current_user'] = 10;
$delete_published = Penalis_Access_Control::guard_rest_request(
	null,
	null,
	new WP_REST_Request( 'DELETE', '/wp/v2/posts/800' )
);
penalis_assert( is_wp_error( $delete_published ), 'REST refuses a writer deleting a published article.' );
penalis_same( 'penalis_published_delete_denied', $delete_published->get_error_code(), 'REST explains why the deletion was refused.' );
penalis_same(
	null,
	Penalis_Access_Control::guard_rest_request( null, null, new WP_REST_Request( 'DELETE', '/wp/v2/posts/801' ) ),
	'REST leaves draft deletion untouched.'
);

$GLOBALS['penalis_test_current_user'] = 20;
$mails_before = count( $GLOBALS['penalis_test_mail'] );
Penalis_Article_Takedown::handle_status_transition( 'trash', 'publish', get_post( 800 ) );
penalis_assert( Penalis_Article_Takedown::has_takedown_record( get_post( 800 ) ), 'A published article entering trash is recorded.' );
penalis_same( 20, (int) get_post_meta( 800, Penalis_Article_Takedown::META_TRASHED_BY, true ), 'The acting reviewer is recorded.' );
penalis_same( Penalis_Editorial_Policy::STATE_PUBLISHED, (string) get_post_meta( 800, Penalis_Article_Takedown::META_TRASHED_STATE, true ), 'The pre-takedown editorial state is recorded.' );
penalis_assert( count( $GLOBALS['penalis_test_mail'] ) > $mails_before, 'Reviewers are emailed about the takedown.' );

$trashed_at = (int) get_post_meta( 800, Penalis_Article_Takedown::META_TRASHED_AT, true );
Penalis_Article_Takedown::handle_status_transition( 'trash', 'publish', get_post( 800 ) );
penalis_same( $trashed_at, (int) get_post_meta( 800, Penalis_Article_Takedown::META_TRASHED_AT, true ), 'A repeated transition does not duplicate the record.' );

$GLOBALS['penalis_test_posts'][800]->post_status = 'trash';
update_post_meta( 800, '_wp_trash_meta_status', 'publish' );
penalis_editorial_post( 802, 10, 'draft' );
$GLOBALS['penalis_test_posts'][802]->post_status = 'trash';
penalis_same( 1, Penalis_Article_Takedown::trashed_count(), 'Only recorded published articles appear in recovery.' );
penalis_same( 800, (int) Penalis_Article_Takedown::trashed_posts()[0]->ID, 'Recovery lists the recorded article.' );

penalis_assert( true === Penalis_Article_Takedown::restore( 800, 20 ), 'A reviewer can restore a recorded article.' );
penalis_same( 'publish', get_post( 800 )->post_status, 'Restoring returns the article to its published status.' );
penalis_assert( ! Penalis_Article_Takedown::has_takedown_record( get_post( 800 ) ), 'Restoring clears the active takedown record.' );
penalis_same( 20, (int) get_post_meta( 800, Penalis_Article_Takedown::META_RESTORED_BY, true ), 'The restoring reviewer is recorded.' );
penalis_same( 0, Penalis_Article_Takedown::trashed_count(), 'A restored article leaves the recovery list.' );
penalis_assert( is_wp_error( Penalis_Article_Takedown::restore( 802, 20 ) ), 'A draft without a takedown record cannot be restored here.' );

$trashed_template = Penalis_Email_Settings::get_template( 'editorial_trashed' );
penalis_assert( false !== strpos( $trashed_template['body'], '{link_trash_admin}' ), 'The takedown email exposes the recovery link placeholder.' );

// Decisions are serialized per post.
penalis_reset();
penalis_editorial_writer( 10 );
penalis_editorial_admin( 20 );
penalis_editorial_post( 400, 10, 'draft' );
Penalis_Editorial_Workflow::apply( 400, Penalis_Editorial_Policy::ACTION_SUBMIT, array( 'actor_id' => 10 ) );

$GLOBALS['wpdb'] = new Penalis_Test_WPDB();

$locked = Penalis_Editorial_Workflow::apply(
	400,
	Penalis_Editorial_Policy::ACTION_APPROVE,
	array( 'actor_id' => 20, 'expected_cycle' => 1 )
);
penalis_assert( ! is_wp_error( $locked ), 'A decision is applied while the lock is available.' );
penalis_same( 'publish', $GLOBALS['penalis_test_posts'][400]->post_status, 'The locked decision publishes the article.' );

// A lock that cannot be acquired fails closed.
penalis_editorial_post( 401, 10, 'draft' );
Penalis_Editorial_Workflow::apply( 401, Penalis_Editorial_Policy::ACTION_SUBMIT, array( 'actor_id' => 10 ) );
$GLOBALS['penalis_test_lock_available'] = false;

$busy = Penalis_Editorial_Workflow::apply(
	401,
	Penalis_Editorial_Policy::ACTION_APPROVE,
	array( 'actor_id' => 20, 'expected_cycle' => 1 )
);
penalis_assert( is_wp_error( $busy ), 'A decision is refused when the lock cannot be acquired.' );
penalis_same( 'penalis_editorial_busy', $busy->get_error_code(), 'A busy submission reports the busy error code.' );
penalis_same( 'pending', $GLOBALS['penalis_test_posts'][401]->post_status, 'A refused decision leaves the post pending.' );
penalis_same( Penalis_Editorial_Policy::STATE_PENDING_REVIEW, Penalis_Editorial_Workflow::get_state( 401 ), 'A refused decision leaves the editorial state untouched.' );

unset( $GLOBALS['penalis_test_lock_available'] );
unset( $GLOBALS['wpdb'] );

// Without a database handle the workflow still works (unit-test bootstrap).
penalis_editorial_post( 402, 10, 'draft' );
Penalis_Editorial_Workflow::apply( 402, Penalis_Editorial_Policy::ACTION_SUBMIT, array( 'actor_id' => 10 ) );
$no_db = Penalis_Editorial_Workflow::apply(
	402,
	Penalis_Editorial_Policy::ACTION_APPROVE,
	array( 'actor_id' => 20, 'expected_cycle' => 1 )
);
penalis_assert( ! is_wp_error( $no_db ), 'A missing database handle does not block the workflow.' );

// Two administrators deciding the same round: the second decision is refused
// because the post is re-read inside the lock.
penalis_editorial_admin( 22 );
penalis_editorial_post( 403, 10, 'draft' );
Penalis_Editorial_Workflow::apply( 403, Penalis_Editorial_Policy::ACTION_SUBMIT, array( 'actor_id' => 10 ) );

$first = Penalis_Editorial_Workflow::apply(
	403,
	Penalis_Editorial_Policy::ACTION_REQUEST_CHANGES,
	array(
		'actor_id'       => 20,
		'feedback'       => 'Perbaiki paragraf pembuka.',
		'expected_cycle' => 1,
	)
);
penalis_assert( ! is_wp_error( $first ), 'The first reviewer decision is applied.' );

$second = Penalis_Editorial_Workflow::apply(
	403,
	Penalis_Editorial_Policy::ACTION_APPROVE,
	array( 'actor_id' => 22, 'expected_cycle' => 1 )
);
penalis_assert( is_wp_error( $second ), 'The second reviewer decision on the same round is refused.' );
penalis_same( 'draft', $GLOBALS['penalis_test_posts'][403]->post_status, 'A refused second decision leaves the post status untouched.' );
penalis_same( Penalis_Editorial_Policy::STATE_CHANGES_REQUESTED, Penalis_Editorial_Workflow::get_state( 403 ), 'A refused second decision leaves the first decision intact.' );
penalis_same( 'Perbaiki paragraf pembuka.', Penalis_Editorial_Workflow::get_feedback( 403 ), 'A refused second decision does not overwrite the first feedback.' );

/* -------------------------------------------------------------------------
 * Writer dashboard workflow and REST surface (Phase 5)
 * ---------------------------------------------------------------------- */

// Dispatch guard allows writer submission and resubmission routes while keeping
// the retired publish/unpublish routes blocked.
penalis_reset();
penalis_auth_writer( 10 );
penalis_auth_writer( 11 );
penalis_auth_account( 12, Penalis_Policy::STATUS_PENDING_VERIFICATION );

penalis_assert(
	null === penalis_guard( 10, '/penalis/v1/articles/500/submit', 'POST' ),
	'An active writer may reach the article submit route.'
);
penalis_assert(
	null === penalis_guard( 10, '/penalis/v1/articles/500/resubmit', 'POST' ),
	'An active writer may reach the article resubmit route.'
);
penalis_assert(
	null === penalis_guard( 10, '/penalis/v1/articles/500/review', 'GET' ),
	'An active writer may reach the article review route.'
);
penalis_same(
	'penalis_rest_forbidden',
	penalis_guard( 10, '/penalis/v1/articles/500/publish', 'POST' )->get_error_code(),
	'The publish route stays blocked by the dispatch guard.'
);
penalis_same(
	'penalis_rest_forbidden',
	penalis_guard( 10, '/penalis/v1/articles/500/unpublish', 'POST' )->get_error_code(),
	'The unpublish route stays blocked by the dispatch guard.'
);
penalis_same(
	'penalis_account_inactive',
	penalis_guard( 12, '/penalis/v1/articles/500/submit', 'POST' )->get_error_code(),
	'A pending account cannot submit an article.'
);

// Query filtering by editorial state separates draft, changes_requested,
// rejected, pending_review, and published.
$all_args = Penalis_Rest_Api::editorial_query_args( 10, 'all', 1, 10 );
penalis_same( array( 'publish', 'draft', 'pending', 'future' ), $all_args['post_status'], 'The all filter includes all dashboard post statuses.' );
penalis_assert( ! isset( $all_args['meta_query'] ), 'The all filter does not add a meta query.' );
penalis_same( true, ! empty( $all_args['penalis_effective_order'] ), 'The all filter enables effective publish/modified ordering.' );

$draft_args = Penalis_Rest_Api::editorial_query_args( 10, Penalis_Editorial_Policy::STATE_DRAFT, 1, 10 );
penalis_same( array( 'draft' ), $draft_args['post_status'], 'The draft filter queries draft posts.' );
penalis_same( 'OR', $draft_args['meta_query']['relation'], 'The draft filter matches both legacy drafts without meta and explicit draft state.' );
penalis_same( 'modified', $draft_args['orderby'], 'The draft filter orders by last modified time.' );
penalis_assert( empty( $draft_args['penalis_effective_order'] ), 'The draft filter does not set effective ordering.' );

$changes_args = Penalis_Rest_Api::editorial_query_args( 10, Penalis_Editorial_Policy::STATE_CHANGES_REQUESTED, 1, 10 );
penalis_same( array( 'draft' ), $changes_args['post_status'], 'Requested changes use the draft post status.' );
penalis_same( Penalis_Editorial_Policy::STATE_CHANGES_REQUESTED, $changes_args['meta_query'][0]['value'], 'Requested changes filter by editorial state meta.' );
penalis_same( 'modified', $changes_args['orderby'], 'Requested changes order by last modified time.' );

$rejected_args = Penalis_Rest_Api::editorial_query_args( 10, Penalis_Editorial_Policy::STATE_REJECTED, 1, 10 );
penalis_same( array( 'draft' ), $rejected_args['post_status'], 'Rejected submissions use the draft post status.' );
penalis_same( Penalis_Editorial_Policy::STATE_REJECTED, $rejected_args['meta_query'][0]['value'], 'Rejected submissions filter by editorial state meta.' );
penalis_same( 'modified', $rejected_args['orderby'], 'Rejected submissions order by last modified time.' );

$pending_args = Penalis_Rest_Api::editorial_query_args( 10, Penalis_Editorial_Policy::STATE_PENDING_REVIEW, 1, 10 );
penalis_same( array( 'pending' ), $pending_args['post_status'], 'Pending review queries pending posts.' );
penalis_same( 'modified', $pending_args['orderby'], 'Pending review orders by last modified time.' );

$published_args = Penalis_Rest_Api::editorial_query_args( 10, Penalis_Editorial_Policy::STATE_PUBLISHED, 1, 10 );
penalis_same( array( 'publish' ), $published_args['post_status'], 'Published queries publish posts.' );
penalis_same( 'date', $published_args['orderby'], 'Published queries order by publish date, not last modified time.' );
penalis_assert( empty( $published_args['penalis_effective_order'] ), 'Published queries rely on native date ordering without effective-order SQL.' );

// Effective ORDER BY filter only rewrites queries explicitly marked with
// `penalis_effective_order` and keeps published posts anchored to post_date.
$unrelated_query = new WP_Query( array( 'orderby' => 'modified' ) );
penalis_same(
	'wp_posts.post_modified DESC',
	Penalis_Rest_Api::filter_effective_article_orderby( 'wp_posts.post_modified DESC', $unrelated_query ),
	'Effective orderby filter leaves unrelated queries untouched.'
);
$effective_query = new WP_Query( $all_args );
$effective_sql   = Penalis_Rest_Api::filter_effective_article_orderby( 'wp_posts.post_modified DESC', $effective_query );
penalis_assert(
	false !== strpos( $effective_sql, "CASE WHEN wp_posts.post_status = 'publish' AND wp_posts.post_date <> '0000-00-00 00:00:00' THEN wp_posts.post_date ELSE wp_posts.post_modified END DESC, wp_posts.ID DESC" ),
	'Effective orderby SQL sorts published posts by post_date and unpublished posts by post_modified.'
);

// End-to-end writer article listing: a wp-admin SEO/tag edit on an older
// published article must not bump it above newer published articles or active
// drafts, AND a brand-new draft with zeroed `post_modified_gmt` (WP core
// behavior on initial wp_insert_post) must still appear at the top with a
// non-zero `modified` fallback timestamp.
penalis_reset();
penalis_editorial_writer( 10 );
$GLOBALS['penalis_test_current_user'] = 10;

$old_published                    = penalis_editorial_post( 801, 10, 'publish', Penalis_Editorial_Policy::STATE_PUBLISHED );
$old_published->post_title        = 'Karya Lama Dirapikan Admin';
$old_published->post_date         = '2026-08-14 15:00:00';
$old_published->post_date_gmt     = '2026-08-14 08:00:00';
$old_published->post_modified     = '2026-11-26 17:00:00';
$old_published->post_modified_gmt = '2026-11-26 10:00:00';

$newer_published                    = penalis_editorial_post( 802, 10, 'publish', Penalis_Editorial_Policy::STATE_PUBLISHED );
$newer_published->post_title        = 'Karya Baru Terbit';
$newer_published->post_date         = '2026-11-20 15:00:00';
$newer_published->post_date_gmt     = '2026-11-20 08:00:00';
$newer_published->post_modified     = '2026-11-20 15:00:00';
$newer_published->post_modified_gmt = '2026-11-20 08:00:00';

$recent_draft                    = penalis_editorial_post( 803, 10, 'draft', Penalis_Editorial_Policy::STATE_DRAFT );
$recent_draft->post_title        = 'Draft Hari Ini';
$recent_draft->post_date         = '2026-11-26 16:00:00';
$recent_draft->post_date_gmt     = '0000-00-00 00:00:00';
$recent_draft->post_modified     = '2026-11-26 16:00:00';
$recent_draft->post_modified_gmt = '0000-00-00 00:00:00';

$all_order_resp  = Penalis_Rest_Api::list_articles(
	new WP_REST_Request( 'GET', '/penalis/v1/articles', array( 'status' => 'all' ) )
);
$all_order_items = $all_order_resp->get_data()['items'];
$all_order_ids   = array_map(
	static function ( $item ) {
		return $item['id'];
	},
	$all_order_items
);
penalis_same(
	array( 803, 802, 801 ),
	$all_order_ids,
	'GET /articles?status=all places today\'s new draft (even with zeroed post_modified_gmt) first, then newer published, keeping an older admin-edited published post anchored to its publish date.'
);
penalis_same(
	'2026-11-26 16:00:00',
	$all_order_items[0]['modified'],
	'GET /articles falls back to post_modified when a brand-new draft has a zeroed post_modified_gmt.'
);
penalis_assert(
	empty( $GLOBALS['penalis_test_filters']['posts_orderby'] ),
	'GET /articles removes its scoped posts_orderby filter after running WP_Query.'
);

$pub_order_resp = Penalis_Rest_Api::list_articles(
	new WP_REST_Request( 'GET', '/penalis/v1/articles', array( 'status' => 'published' ) )
);
$pub_order_ids  = array_map(
	static function ( $item ) {
		return $item['id'];
	},
	$pub_order_resp->get_data()['items']
);
penalis_same(
	array( 802, 801 ),
	$pub_order_ids,
	'GET /articles?status=published sorts strictly by publish date even when an older post was modified later in wp-admin.'
);

// Incomplete drafts (missing title or content) cannot be submitted for review.
penalis_reset();
penalis_editorial_writer( 10 );
penalis_editorial_writer( 11 );
penalis_editorial_admin( 20 );
penalis_editorial_post( 500, 10, 'draft' );
$GLOBALS['penalis_test_current_user'] = 10;

$empty_submit = Penalis_Rest_Api::submit_article( new WP_REST_Request( 'POST', '/penalis/v1/articles/500/submit', array( 'id' => 500 ) ) );
penalis_assert( is_wp_error( $empty_submit ), 'An empty draft cannot be submitted.' );
penalis_same( 'penalis_editorial_incomplete', $empty_submit->get_error_code(), 'Submitting an empty draft returns the incomplete error code.' );
penalis_same( 'draft', $GLOBALS['penalis_test_posts'][500]->post_status, 'A refused incomplete submission leaves the post in draft.' );

$GLOBALS['penalis_test_posts'][500]->post_title   = 'Senja di Pelabuhan';
$GLOBALS['penalis_test_posts'][500]->post_content = '<p>Puisi tentang laut dan pulang.</p>';

// Title + content alone is still incomplete without thumbnail, category, and tag.
$missing_meta_submit = Penalis_Rest_Api::submit_article( new WP_REST_Request( 'POST', '/penalis/v1/articles/500/submit', array( 'id' => 500 ) ) );
penalis_assert( is_wp_error( $missing_meta_submit ), 'Draft without thumbnail, category, and tag cannot be submitted.' );
penalis_same( 'penalis_editorial_incomplete', $missing_meta_submit->get_error_code(), 'Missing media/taxonomy returns the incomplete error code.' );
$missing_fields = $missing_meta_submit->get_error_data()['fieldErrors'];
penalis_assert( isset( $missing_fields['featuredMedia'], $missing_fields['categories'], $missing_fields['tags'] ), 'Incomplete error reports missing featuredMedia, categories, and tags.' );

// Uncategorized alone does not satisfy the category requirement.
$GLOBALS['penalis_test_post_meta'][500]['_thumbnail_id'] = 901;
$GLOBALS['penalis_test_post_terms'][500] = array(
	'category' => array(
		(object) array(
			'term_id'  => 1,
			'name'     => 'Uncategorized',
			'slug'     => 'uncategorized',
			'taxonomy' => 'category',
		),
	),
	'post_tag' => array(
		(object) array(
			'term_id'  => 20,
			'name'     => 'Puisi',
			'slug'     => 'puisi',
			'taxonomy' => 'post_tag',
		),
	),
);

$uncat_submit = Penalis_Rest_Api::submit_article( new WP_REST_Request( 'POST', '/penalis/v1/articles/500/submit', array( 'id' => 500 ) ) );
penalis_assert( is_wp_error( $uncat_submit ), 'Uncategorized alone is rejected on submit.' );
penalis_same( 'penalis_editorial_incomplete', $uncat_submit->get_error_code(), 'Uncategorized-only submission returns incomplete error.' );
penalis_assert( isset( $uncat_submit->get_error_data()['fieldErrors']['categories'] ), 'Uncategorized-only submission flags the categories field.' );

// Adding a real category makes the draft complete for submission.
$GLOBALS['penalis_test_post_terms'][500]['category'][] = (object) array(
	'term_id'  => 2,
	'name'     => 'Sastra',
	'slug'     => 'sastra',
	'taxonomy' => 'category',
);

// Full REST lifecycle: draft -> submit -> admin request changes -> resubmit -> admin approve.
$initial_article = Penalis_Rest_Api::get_article( new WP_REST_Request( 'GET', '/penalis/v1/articles/500', array( 'id' => 500 ) ) );
penalis_assert( $initial_article instanceof WP_REST_Response, 'The owner may fetch their draft article.' );
$initial_data = $initial_article->get_data();
penalis_same( Penalis_Editorial_Policy::STATE_DRAFT, $initial_data['editorialState'], 'A new draft reports the draft editorial state.' );
penalis_same( 'Draft', $initial_data['editorialStateLabel'], 'A new draft reports the Indonesian state label.' );
penalis_assert( true === $initial_data['canEdit'], 'A draft is editable by its owner.' );
penalis_assert( true === $initial_data['canSubmit'], 'A draft can be submitted by its owner.' );
penalis_assert( false === $initial_data['canResubmit'], 'A draft cannot be resubmitted before a review.' );

$submit_resp = Penalis_Rest_Api::submit_article( new WP_REST_Request( 'POST', '/penalis/v1/articles/500/submit', array( 'id' => 500 ) ) );
penalis_assert( $submit_resp instanceof WP_REST_Response, 'A complete draft is accepted for review.' );
$submit_data = $submit_resp->get_data();
penalis_same( Penalis_Editorial_Policy::STATE_PENDING_REVIEW, $submit_data['editorialState'], 'Submission moves the article to pending review.' );
penalis_same( 'Menunggu review', $submit_data['editorialStateLabel'], 'Submission reports the pending review label.' );
penalis_assert( false === $submit_data['canEdit'], 'A submission under review is locked from writer edits.' );
penalis_assert( false === $submit_data['canSubmit'], 'A submission under review cannot be submitted again.' );
penalis_assert( false === $submit_data['canResubmit'], 'A submission under review cannot be resubmitted.' );
penalis_same( 1, $submit_data['reviewCycle'], 'Submission starts review cycle 1.' );
penalis_same( 1, count( $submit_data['reviewHistory'] ), 'Submission records one review history entry.' );

// Another writer cannot read or submit the pending submission (404, no existence leak).
$GLOBALS['penalis_test_current_user'] = 11;
$foreign_read = Penalis_Rest_Api::get_article( new WP_REST_Request( 'GET', '/penalis/v1/articles/500', array( 'id' => 500 ) ) );
penalis_assert( is_wp_error( $foreign_read ), 'Another writer cannot read the pending submission.' );
penalis_same( 'penalis_not_found', $foreign_read->get_error_code(), 'Cross-writer article read answers 404.' );

$foreign_review = Penalis_Rest_Api::get_article_review( new WP_REST_Request( 'GET', '/penalis/v1/articles/500/review', array( 'id' => 500 ) ) );
penalis_assert( is_wp_error( $foreign_review ), 'Another writer cannot read the review history.' );
penalis_same( 'penalis_not_found', $foreign_review->get_error_code(), 'Cross-writer review read answers 404.' );

$foreign_submit = Penalis_Rest_Api::submit_article( new WP_REST_Request( 'POST', '/penalis/v1/articles/500/submit', array( 'id' => 500 ) ) );
penalis_same( 'penalis_not_found', $foreign_submit->get_error_code(), 'Cross-writer submit attempt answers 404.' );

// An administrator may read the pending submission and its review state.
$GLOBALS['penalis_test_current_user'] = 20;
penalis_assert( true === Penalis_Rest_Api::require_active_writer_or_reviewer(), 'A reviewer without writer status passes the read-only article/review permission callback.' );
$admin_writer_check = Penalis_Rest_Api::require_active_writer();
penalis_assert( is_wp_error( $admin_writer_check ) && 'penalis_account_inactive' === $admin_writer_check->get_error_code(), 'A reviewer without writer status is still blocked from active-writer routes.' );

$admin_article = Penalis_Rest_Api::get_article( new WP_REST_Request( 'GET', '/penalis/v1/articles/500', array( 'id' => 500 ) ) );
penalis_assert( $admin_article instanceof WP_REST_Response, 'An administrator may read a pending submission detail.' );

$admin_review = Penalis_Rest_Api::get_article_review( new WP_REST_Request( 'GET', '/penalis/v1/articles/500/review', array( 'id' => 500 ) ) );
penalis_assert( $admin_review instanceof WP_REST_Response, 'An administrator may read a pending submission review.' );
penalis_assert( false === $admin_review->get_data()['canSubmit'], 'A non-owner administrator does not get writer submit flags.' );

// Active writers pass the combined permission callback, while pending and logged-out users are rejected.
$GLOBALS['penalis_test_current_user'] = 10;
penalis_assert( true === Penalis_Rest_Api::require_active_writer_or_reviewer(), 'An active writer passes the read-only article/review permission callback.' );

$GLOBALS['penalis_test_current_user'] = 12;
$pending_read_check = Penalis_Rest_Api::require_active_writer_or_reviewer();
penalis_assert( is_wp_error( $pending_read_check ) && 'penalis_account_inactive' === $pending_read_check->get_error_code(), 'A pending writer fails the read-only article/review permission callback.' );

$GLOBALS['penalis_test_current_user'] = 0;
$anon_read_check = Penalis_Rest_Api::require_active_writer_or_reviewer();
penalis_assert( is_wp_error( $anon_read_check ) && 'penalis_not_authenticated' === $anon_read_check->get_error_code(), 'A logged-out user fails the read-only article/review permission callback.' );

$GLOBALS['penalis_test_current_user'] = 20;

// Administrator requests changes; writer sees feedback and can edit + resubmit.
Penalis_Editorial_Workflow::apply(
	500,
	Penalis_Editorial_Policy::ACTION_REQUEST_CHANGES,
	array(
		'actor_id'       => 20,
		'feedback'       => 'Perkuat bait ketiga sebelum diterbitkan.',
		'expected_cycle' => 1,
	)
);

$GLOBALS['penalis_test_current_user'] = 10;
$changes_review = Penalis_Rest_Api::get_article_review( new WP_REST_Request( 'GET', '/penalis/v1/articles/500/review', array( 'id' => 500 ) ) );
$changes_data   = $changes_review->get_data();
penalis_same( Penalis_Editorial_Policy::STATE_CHANGES_REQUESTED, $changes_data['editorialState'], 'Writer sees the requested-changes state.' );
penalis_same( 'Perlu revisi', $changes_data['editorialStateLabel'], 'Writer sees the requested-changes label.' );
penalis_same( 'Perkuat bait ketiga sebelum diterbitkan.', $changes_data['feedback'], 'Writer receives the reviewer feedback.' );
penalis_assert( true === $changes_data['canEdit'], 'Writer may edit the article after requested changes.' );
penalis_assert( false === $changes_data['canSubmit'], 'First-time submit is disabled on requested changes.' );
penalis_assert( true === $changes_data['canResubmit'], 'Resubmit is enabled on requested changes.' );
penalis_same( 2, count( $changes_data['reviewHistory'] ), 'Review history contains both submission and decision.' );
penalis_same( Penalis_Editorial_Policy::ACTION_REQUEST_CHANGES, $changes_data['reviewHistory'][0]['action'], 'Review history is ordered newest first.' );

// Calling initial submit on a changes_requested article is refused with 409.
$wrong_action = Penalis_Rest_Api::submit_article( new WP_REST_Request( 'POST', '/penalis/v1/articles/500/submit', array( 'id' => 500 ) ) );
penalis_assert( is_wp_error( $wrong_action ), 'Initial submit is refused when changes were requested.' );
penalis_same( 'penalis_editorial_denied', $wrong_action->get_error_code(), 'Wrong action returns editorial denied.' );
penalis_same( 409, $wrong_action->get_error_data()['status'], 'Wrong action answers 409 Conflict for stale-state handling.' );

// Writer resubmits; feedback is cleared and cycle increments to 2.
$resubmit_resp = Penalis_Rest_Api::resubmit_article( new WP_REST_Request( 'POST', '/penalis/v1/articles/500/resubmit', array( 'id' => 500 ) ) );
penalis_assert( $resubmit_resp instanceof WP_REST_Response, 'The writer may resubmit after addressing feedback.' );
$resubmit_data = $resubmit_resp->get_data();
penalis_same( Penalis_Editorial_Policy::STATE_PENDING_REVIEW, $resubmit_data['editorialState'], 'Resubmission moves back to pending review.' );
penalis_same( 2, $resubmit_data['reviewCycle'], 'Resubmission increments the review cycle to 2.' );
penalis_same( '', $resubmit_data['feedback'], 'Resubmission clears active feedback.' );

// Administrator approves; published article becomes read-only to the writer.
Penalis_Editorial_Workflow::apply(
	500,
	Penalis_Editorial_Policy::ACTION_APPROVE,
	array(
		'actor_id'       => 20,
		'expected_cycle' => 2,
	)
);

$published_review = Penalis_Rest_Api::get_article( new WP_REST_Request( 'GET', '/penalis/v1/articles/500', array( 'id' => 500 ) ) );
$published_data   = $published_review->get_data();
penalis_same( Penalis_Editorial_Policy::STATE_PUBLISHED, $published_data['editorialState'], 'Approved article reports the published state.' );
penalis_same( 'Terbit', $published_data['editorialStateLabel'], 'Approved article reports the Terbit label.' );
penalis_assert( false === $published_data['canEdit'], 'Published article is read-only to its writer.' );
penalis_assert( false === $published_data['canSubmit'], 'Published article cannot be submitted.' );
penalis_assert( false === $published_data['canResubmit'], 'Published article cannot be resubmitted.' );
penalis_assert( '' !== $published_data['link'], 'Published article exposes its public permalink.' );

