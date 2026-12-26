<?php
/**
 * Avatar storage, media usage guards, dashboard assets, username changes, and transactional email tests.
 *
 * @package Penalis_Platform
 */

/* -------------------------------------------------------------------------
 * Avatar validation
 * ---------------------------------------------------------------------- */

penalis_same( '', Penalis_Policy::validate_avatar( 'image/jpeg', 400, 400, true ), 'A JPEG avatar is accepted.' );
penalis_same( '', Penalis_Policy::validate_avatar( 'image/webp', 100, 100, true ), 'The minimum square size is accepted.' );
penalis_same( '', Penalis_Policy::validate_avatar( 'image/png', 0, 0, true ), 'Unknown dimensions do not block an avatar.' );
penalis_assert( '' !== Penalis_Policy::validate_avatar( 'image/svg+xml', 400, 400, true ), 'SVG avatars are rejected.' );
penalis_assert( '' !== Penalis_Policy::validate_avatar( 'application/pdf', 400, 400, true ), 'Non-image files are rejected.' );
penalis_assert( '' !== Penalis_Policy::validate_avatar( 'image/png', 80, 400, true ), 'Images below the minimum edge are rejected.' );
penalis_assert( '' !== Penalis_Policy::validate_avatar( 'image/png', 400, 400, false ), 'Images owned by another user are rejected.' );
penalis_same( array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' ), Penalis_Policy::avatar_mimes(), 'Avatar mime list matches the upload policy.' );

/* -------------------------------------------------------------------------
 * Avatar identifier resolution & standalone storage
 * ---------------------------------------------------------------------- */

penalis_reset();
$GLOBALS['penalis_test_users'][12] = new WP_User( 12, array( 'author' ) );

penalis_same( 12, Penalis_Avatar::resolve_user_id( 12 ), 'Numeric identifiers resolve.' );
penalis_same( 12, Penalis_Avatar::resolve_user_id( '12' ), 'Numeric strings resolve.' );
penalis_same( 12, Penalis_Avatar::resolve_user_id( new WP_User( 12 ) ), 'WP_User objects resolve.' );
penalis_same( 12, Penalis_Avatar::resolve_user_id( 'user12@example.com' ), 'Email addresses resolve.' );
penalis_same( 0, Penalis_Avatar::resolve_user_id( 'not-an-email' ), 'Unknown strings resolve to zero.' );
penalis_same( 0, Penalis_Avatar::resolve_user_id( 'nobody@example.com' ), 'Unknown emails resolve to zero.' );

$penalis_post              = new WP_Post();
$penalis_post->post_author = 12;
penalis_same( 12, Penalis_Avatar::resolve_user_id( $penalis_post ), 'Post authors resolve.' );

$penalis_comment          = new WP_Comment();
$penalis_comment->user_id = 12;
penalis_same( 12, Penalis_Avatar::resolve_user_id( $penalis_comment ), 'Comment authors resolve.' );

// Strict filename validation prevents traversal and arbitrary paths.
penalis_same( true, Penalis_Avatar::is_valid_filename( 'u42-0123456789ab.jpg' ), 'Server-generated avatar filename is valid.' );
penalis_same( false, Penalis_Avatar::is_valid_filename( '../u42-0123456789ab.jpg' ), 'Traversal filename is rejected.' );
penalis_same( false, Penalis_Avatar::is_valid_filename( 'avatar-profile.jpg' ), 'Legacy static filename is rejected.' );
penalis_same( false, Penalis_Avatar::is_valid_filename( 'u42-0123456789ab.php' ), 'Non-JPEG extension is rejected.' );
penalis_same( false, Penalis_Avatar::is_valid_filename( 'u42-0123456789AB.jpg' ), 'Uppercase hex token is rejected.' );

// Build a minimal valid GIF89a with configurable width/height (pure PHP, no GD required).
$penalis_make_gif = static function ( $width, $height ) {
	$path = tempnam( sys_get_temp_dir(), 'penalis-gif-' );
	$gif  = 'GIF89a'
		. pack( 'vv', (int) $width, (int) $height )
		. "\x80\x00\x00\x00\x00\x00\xff\xff\xff\x2c\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02\x44\x01\x00\x3b";
	file_put_contents( $path, $gif );
	return $path;
};

$penalis_upload_root                = sys_get_temp_dir() . '/penalis-avatar-test-' . uniqid( '', true );
$GLOBALS['penalis_test_upload_dir'] = array(
	'basedir' => $penalis_upload_root,
	'baseurl' => 'https://example.com/wp-content/uploads',
	'error'   => false,
);
$GLOBALS['penalis_test_image_editor_error']     = false;
$GLOBALS['penalis_test_image_editor_fail_save'] = false;

// Legacy attachment fallback works without migration.
$penalis_legacy_attachment                 = new WP_Post();
$penalis_legacy_attachment->ID             = 501;
$penalis_legacy_attachment->post_type      = 'attachment';
$penalis_legacy_attachment->post_mime_type = 'image/jpeg';
$penalis_legacy_attachment->post_author    = 12;
$GLOBALS['penalis_test_posts'][501]        = $penalis_legacy_attachment;
update_user_meta( 12, Penalis_Avatar::META_LEGACY_ID, 501 );

penalis_same( true, Penalis_Avatar::has_avatar( 12 ), 'Legacy attachment avatar reports has_avatar=true.' );
$penalis_legacy_avatar = Penalis_Avatar::filter_avatar_data( array( 'size' => 96, 'alt' => '' ), 12 );
penalis_same(
	'https://example.com/wp-content/uploads/attachment-501.jpg',
	$penalis_legacy_avatar['url'],
	'Legacy attachment avatar resolves via filter_avatar_data().'
);
penalis_same( true, $penalis_legacy_avatar['found_avatar'], 'Legacy attachment avatar marks found_avatar.' );

// Reject small images (< 100x100) and non-images.
$penalis_small_gif = $penalis_make_gif( 80, 80 );
$penalis_small_res = Penalis_Avatar::upload(
	12,
	array(
		'tmp_name' => $penalis_small_gif,
		'error'    => UPLOAD_ERR_OK,
		'size'     => filesize( $penalis_small_gif ),
	)
);
penalis_assert( is_wp_error( $penalis_small_res ), 'Images smaller than 100x100 are rejected.' );
unlink( $penalis_small_gif );

$penalis_not_image = tempnam( sys_get_temp_dir(), 'penalis-txt-' );
file_put_contents( $penalis_not_image, 'not an image at all' );
$penalis_txt_res = Penalis_Avatar::upload(
	12,
	array(
		'tmp_name' => $penalis_not_image,
		'error'    => UPLOAD_ERR_OK,
		'size'     => filesize( $penalis_not_image ),
	)
);
penalis_assert( is_wp_error( $penalis_txt_res ), 'Non-image uploads are rejected.' );
unlink( $penalis_not_image );

// Upload a valid 600x400 image: stored in penalis-avatars/, resized square, legacy meta detached (attachment untouched).
$penalis_gif_1  = $penalis_make_gif( 600, 400 );
$penalis_file_1 = Penalis_Avatar::upload(
	12,
	array(
		'tmp_name' => $penalis_gif_1,
		'error'    => UPLOAD_ERR_OK,
		'size'     => filesize( $penalis_gif_1 ),
	)
);
unlink( $penalis_gif_1 );

penalis_assert( is_string( $penalis_file_1 ) && Penalis_Avatar::is_valid_filename( $penalis_file_1 ), 'Valid upload stores a u{id}-{token}.jpg filename.' );
penalis_assert( 0 === strpos( (string) $penalis_file_1, 'u12-' ), 'Stored filename is prefixed with user ID.' );
penalis_assert( is_file( $penalis_upload_root . '/penalis-avatars/' . $penalis_file_1 ), 'Standalone avatar file exists on disk.' );
penalis_assert( is_file( $penalis_upload_root . '/penalis-avatars/index.php' ), 'Avatar subfolder has index.php guard.' );
penalis_assert( is_file( $penalis_upload_root . '/penalis-avatars/.htaccess' ), 'Avatar subfolder has .htaccess guard.' );
penalis_same( 1, count( $GLOBALS['penalis_test_last_editor']->resizes ), 'Non-square/oversized upload is resized square.' );
penalis_same( 256, $GLOBALS['penalis_test_last_editor']->resizes[0]['width'], 'Resize caps to min(OUTPUT_SIZE, width, height).' );
penalis_same( 85, $GLOBALS['penalis_test_last_editor']->quality, 'Avatar JPEG quality is 85.' );
penalis_same( 0, Penalis_Avatar::get_id( 12 ), 'Legacy attachment meta is detached after standalone upload.' );
penalis_assert( isset( $GLOBALS['penalis_test_posts'][501] ), 'Legacy Media Library attachment is never deleted.' );

$penalis_standalone_avatar = Penalis_Avatar::filter_avatar_data( array( 'size' => 96, 'alt' => '' ), 12 );
penalis_same(
	'https://example.com/wp-content/uploads/penalis-avatars/' . $penalis_file_1,
	$penalis_standalone_avatar['url'],
	'Standalone avatar URL resolves from penalis-avatars/.'
);
penalis_same( 'User 12', $penalis_standalone_avatar['alt'], 'Avatar alt falls back to display_name.' );

// Uploading a replacement immediately deletes the previous standalone file.
$penalis_gif_2  = $penalis_make_gif( 256, 256 );
$penalis_file_2 = Penalis_Avatar::upload(
	12,
	array(
		'tmp_name' => $penalis_gif_2,
		'error'    => UPLOAD_ERR_OK,
		'size'     => filesize( $penalis_gif_2 ),
	)
);
unlink( $penalis_gif_2 );

penalis_assert( is_string( $penalis_file_2 ) && $penalis_file_2 !== $penalis_file_1, 'Replacement upload gets a fresh unique token.' );
penalis_assert( is_file( $penalis_upload_root . '/penalis-avatars/' . $penalis_file_2 ), 'New standalone avatar file exists on disk.' );
penalis_assert( ! file_exists( $penalis_upload_root . '/penalis-avatars/' . $penalis_file_1 ), 'Superseded standalone avatar file is immediately deleted.' );
penalis_same( 0, count( $GLOBALS['penalis_test_last_editor']->resizes ), 'Exact 256x256 square upload skips unnecessary resize.' );

// A failed save keeps the existing standalone avatar intact.
$GLOBALS['penalis_test_image_editor_fail_save'] = true;
$penalis_gif_3                                  = $penalis_make_gif( 256, 256 );
$penalis_fail_res                               = Penalis_Avatar::upload(
	12,
	array(
		'tmp_name' => $penalis_gif_3,
		'error'    => UPLOAD_ERR_OK,
		'size'     => filesize( $penalis_gif_3 ),
	)
);
unlink( $penalis_gif_3 );
$GLOBALS['penalis_test_image_editor_fail_save'] = false;

penalis_assert( is_wp_error( $penalis_fail_res ), 'Failed image editor save returns WP_Error.' );
penalis_same( $penalis_file_2, Penalis_Avatar::get_file( 12 ), 'Failed replacement preserves existing avatar meta.' );
penalis_assert( is_file( $penalis_upload_root . '/penalis-avatars/' . $penalis_file_2 ), 'Failed replacement preserves existing avatar file on disk.' );

// A failed update_user_meta() keeps the existing avatar intact and cleans up the new orphan file.
$GLOBALS['penalis_test_fail_user_meta_keys'] = array( Penalis_Avatar::META_FILE );
$penalis_gif_4                               = $penalis_make_gif( 256, 256 );
$penalis_meta_fail_res                       = Penalis_Avatar::upload(
	12,
	array(
		'tmp_name' => $penalis_gif_4,
		'error'    => UPLOAD_ERR_OK,
		'size'     => filesize( $penalis_gif_4 ),
	)
);
unlink( $penalis_gif_4 );
unset( $GLOBALS['penalis_test_fail_user_meta_keys'] );

penalis_assert( is_wp_error( $penalis_meta_fail_res ), 'Failed update_user_meta() returns WP_Error.' );
penalis_same( 'penalis_avatar_save_failed', $penalis_meta_fail_res->get_error_code(), 'Failed update_user_meta() returns penalis_avatar_save_failed.' );
penalis_same( $penalis_file_2, Penalis_Avatar::get_file( 12 ), 'Failed meta write preserves existing avatar meta.' );
penalis_assert( is_file( $penalis_upload_root . '/penalis-avatars/' . $penalis_file_2 ), 'Failed meta write preserves existing avatar file on disk.' );
$penalis_remaining_jpgs = glob( $penalis_upload_root . '/penalis-avatars/u12-*.jpg' );
penalis_same( array( $penalis_upload_root . '/penalis-avatars/' . $penalis_file_2 ), $penalis_remaining_jpgs, 'Failed meta write cleans up the newly written orphan file.' );

// Transparent PNG uploaded directly is flattened onto white instead of black (when GD is available).
if ( function_exists( 'imagecreatetruecolor' ) && function_exists( 'imagepng' ) && function_exists( 'imagecreatefrompng' ) ) {
	$penalis_png_path = tempnam( sys_get_temp_dir(), 'penalis-alpha-' );
	$penalis_png_img  = imagecreatetruecolor( 120, 120 );
	imagesavealpha( $penalis_png_img, true );
	imagealphablending( $penalis_png_img, false );
	$penalis_transparent = imagecolorallocatealpha( $penalis_png_img, 0, 0, 0, 127 );
	imagefill( $penalis_png_img, 0, 0, $penalis_transparent );
	imagepng( $penalis_png_img, $penalis_png_path );
	imagedestroy( $penalis_png_img );

	$penalis_file_3 = Penalis_Avatar::upload(
		12,
		array(
			'tmp_name' => $penalis_png_path,
			'error'    => UPLOAD_ERR_OK,
			'size'     => filesize( $penalis_png_path ),
		)
	);
	unlink( $penalis_png_path );

	penalis_assert( is_string( $penalis_file_3 ) && Penalis_Avatar::is_valid_filename( $penalis_file_3 ), 'Transparent PNG upload succeeds.' );
	$penalis_saved_img = imagecreatefrompng( $penalis_upload_root . '/penalis-avatars/' . $penalis_file_3 );
	$penalis_rgb       = imagecolorat( $penalis_saved_img, 0, 0 );
	$penalis_r         = ( $penalis_rgb >> 16 ) & 0xFF;
	$penalis_g         = ( $penalis_rgb >> 8 ) & 0xFF;
	$penalis_b         = $penalis_rgb & 0xFF;
	imagedestroy( $penalis_saved_img );
	penalis_same( array( 255, 255, 255 ), array( $penalis_r, $penalis_g, $penalis_b ), 'Transparent PNG corner pixel is flattened to white.' );
	$penalis_file_2 = $penalis_file_3;
}

// Clearing removes the standalone file and meta.
Penalis_Avatar::clear( 12 );
penalis_same( '', Penalis_Avatar::get_file( 12 ), 'Clearing removes _penalis_avatar_file meta.' );
penalis_same( false, Penalis_Avatar::has_avatar( 12 ), 'Clearing sets has_avatar to false.' );
penalis_assert( ! file_exists( $penalis_upload_root . '/penalis-avatars/' . $penalis_file_2 ), 'Clearing immediately deletes standalone avatar file.' );

// Cleanup temporary test directory.
@unlink( $penalis_upload_root . '/penalis-avatars/index.php' );
@unlink( $penalis_upload_root . '/penalis-avatars/.htaccess' );
@rmdir( $penalis_upload_root . '/penalis-avatars' );
@rmdir( $penalis_upload_root );
unset( $GLOBALS['penalis_test_upload_dir'] );

/* -------------------------------------------------------------------------
 * Strict unused-only media deletion & usage protection
 * ---------------------------------------------------------------------- */

// Pure content matching rules (handles original, -scaled, intermediate sizes, wp-image-{id}, and avoids prefix collisions).
penalis_same(
	'2026/11/foto',
	Penalis_Media_Usage::content_search_needle( 701, '2026/11/foto-scaled.jpg' ),
	'Search needle strips extension and -scaled suffix.'
);
penalis_same(
	true,
	Penalis_Media_Usage::content_references_attachment(
		'<p><img src="https://penalis.com/wp-content/uploads/2026/11/foto.jpg" alt=""></p>',
		701,
		'2026/11/foto.jpg'
	),
	'Exact full URL reference matches.'
);
penalis_same(
	true,
	Penalis_Media_Usage::content_references_attachment(
		'<p><img src="https://penalis.com/wp-content/uploads/2026/11/foto-1024x683.jpg" alt=""></p>',
		701,
		'2026/11/foto-scaled.jpg'
	),
	'Intermediate size URL reference matches -scaled attachment.'
);
penalis_same(
	true,
	Penalis_Media_Usage::content_references_attachment(
		'<img class="alignnone wp-image-701" src="https://cdn.example.com/other.jpg">',
		701,
		'2026/11/foto.jpg'
	),
	'wp-image-{id} class reference matches.'
);
penalis_same(
	false,
	Penalis_Media_Usage::content_references_attachment(
		'<p><img src="https://penalis.com/wp-content/uploads/2026/11/foto-2.jpg"><img src="https://penalis.com/wp-content/uploads/2026/11/foto-liburan.jpg"></p>',
		701,
		'2026/11/foto.jpg'
	),
	'Similar filename prefixes (foto-2.jpg, foto-liburan.jpg) do not falsely match foto.jpg.'
);

penalis_reset();
$GLOBALS['penalis_test_deleted_attachments'] = array();

$penalis_writer_a = new WP_User( 41, array( Penalis_Roles::ROLE ) );
$penalis_writer_b = new WP_User( 42, array( Penalis_Roles::ROLE ) );
$GLOBALS['penalis_test_users'][41] = $penalis_writer_a;
$GLOBALS['penalis_test_users'][42] = $penalis_writer_b;
update_user_meta( 41, Penalis_Account_Status::META_STATUS, Penalis_Policy::STATUS_ACTIVE );
update_user_meta( 41, Penalis_Account_Status::META_ACCESS, '1' );
update_user_meta( 42, Penalis_Account_Status::META_STATUS, Penalis_Policy::STATUS_ACTIVE );
update_user_meta( 42, Penalis_Account_Status::META_ACCESS, '1' );

$penalis_make_att = static function ( $id, $author_id, $file ) {
	$att                 = new WP_Post();
	$att->ID             = $id;
	$att->post_type      = 'attachment';
	$att->post_status    = 'inherit';
	$att->post_mime_type = 'image/jpeg';
	$att->post_author    = $author_id;
	$att->post_title     = basename( $file );
	$GLOBALS['penalis_test_posts'][ $id ] = $att;
	update_post_meta( $id, '_wp_attached_file', $file );
	return $att;
};

$penalis_make_att( 801, 41, '2026/11/unused.jpg' );
$penalis_make_att( 802, 41, '2026/11/published-cover.jpg' );
$penalis_make_att( 803, 41, '2026/11/draft-inline.jpg' );
$penalis_make_att( 804, 41, '2026/11/pending-cover.jpg' );
$penalis_make_att( 805, 41, '2026/11/trashed-only.jpg' );
$penalis_make_att( 806, 41, '2026/11/legacy-avatar.jpg' );
$penalis_make_att( 807, 41, '2026/11/other-author-ref.jpg' );
$penalis_make_att( 808, 42, '2026/11/writer-b-file.jpg' );

// Published article using 802 as featured image.
$penalis_pub              = new WP_Post();
$penalis_pub->ID          = 901;
$penalis_pub->post_type   = 'post';
$penalis_pub->post_status = 'publish';
$penalis_pub->post_author = 41;
$penalis_pub->post_title  = 'Esai Senja';
$GLOBALS['penalis_test_posts'][901] = $penalis_pub;
update_post_meta( 901, '_thumbnail_id', 802 );

// Draft article embedding 803 inline in post_content.
$penalis_draft               = new WP_Post();
$penalis_draft->ID           = 902;
$penalis_draft->post_type    = 'post';
$penalis_draft->post_status  = 'draft';
$penalis_draft->post_author  = 41;
$penalis_draft->post_title   = 'Draft Puisi';
$penalis_draft->post_content = '<p>Teks</p><img src="https://example.com/wp-content/uploads/2026/11/draft-inline-1024x683.jpg" alt="" />';
$GLOBALS['penalis_test_posts'][902] = $penalis_draft;

// Pending review article using 804 as featured image.
$penalis_pending              = new WP_Post();
$penalis_pending->ID          = 903;
$penalis_pending->post_type   = 'post';
$penalis_pending->post_status = 'pending';
$penalis_pending->post_author = 41;
$penalis_pending->post_title  = 'Menunggu Kurasi';
$GLOBALS['penalis_test_posts'][903] = $penalis_pending;
update_post_meta( 903, '_thumbnail_id', 804 );

// Trashed article referencing 805 (must NOT block deletion).
$penalis_trashed              = new WP_Post();
$penalis_trashed->ID          = 904;
$penalis_trashed->post_type   = 'post';
$penalis_trashed->post_status = 'trash';
$penalis_trashed->post_author = 41;
$penalis_trashed->post_title  = 'Dibuang';
$GLOBALS['penalis_test_posts'][904] = $penalis_trashed;
update_post_meta( 904, '_thumbnail_id', 805 );

// Legacy avatar referencing 806.
update_user_meta( 42, Penalis_Avatar::META_LEGACY_ID, 806 );

// Another author's draft referencing 807 (must protect without leaking title to user 41).
$penalis_other_post               = new WP_Post();
$penalis_other_post->ID           = 905;
$penalis_other_post->post_type    = 'post';
$penalis_other_post->post_status  = 'draft';
$penalis_other_post->post_author  = 42;
$penalis_other_post->post_title   = 'Rahasia Penulis Lain';
$penalis_other_post->post_content = '<img src="https://example.com/wp-content/uploads/2026/11/other-author-ref.jpg">';
$GLOBALS['penalis_test_posts'][905] = $penalis_other_post;

penalis_same( false, Penalis_Media_Usage::inspect( 801, 41 )['inUse'], 'Unused attachment is marked deletable.' );
penalis_same( true, Penalis_Media_Usage::inspect( 802, 41 )['inUse'], 'Published featured image is protected.' );
penalis_same( true, Penalis_Media_Usage::inspect( 803, 41 )['inUse'], 'Draft inline image is strictly protected.' );
penalis_same( true, Penalis_Media_Usage::inspect( 804, 41 )['inUse'], 'Pending-review featured image is protected.' );
penalis_same( false, Penalis_Media_Usage::inspect( 805, 41 )['inUse'], 'Attachment referenced only by trashed post is deletable.' );
penalis_same( true, Penalis_Media_Usage::inspect( 806, 41 )['inUse'], 'Attachment used as legacy avatar is protected.' );

$penalis_cross_usage = Penalis_Media_Usage::inspect( 807, 41 );
penalis_same( true, $penalis_cross_usage['inUse'], 'Attachment referenced by another author post is protected.' );
penalis_same( array(), $penalis_cross_usage['usedIn'], 'Other author post title is never leaked in usedIn.' );
penalis_assert( false === strpos( $penalis_cross_usage['reason'], 'Rahasia Penulis Lain' ), 'Other author post title is never leaked in error reason.' );

// Capability layer (map_meta_cap) mirrors strict protection on attachments.
$penalis_caps_used = Penalis_Access_Control::map_meta_cap( array( 'delete_posts' ), 'delete_post', 41, array( 802 ) );
penalis_assert( in_array( 'do_not_allow', $penalis_caps_used, true ), 'map_meta_cap blocks delete_post on referenced attachment.' );
$penalis_caps_unused = Penalis_Access_Control::map_meta_cap( array( 'delete_posts' ), 'delete_post', 41, array( 801 ) );
penalis_assert( ! in_array( 'do_not_allow', $penalis_caps_unused, true ), 'map_meta_cap allows delete_post on unused own attachment.' );
$penalis_caps_remapped = Penalis_Access_Control::map_meta_cap( array( 'delete_published_posts' ), 'delete_post', 41, array( 801 ) );
penalis_same( array( 'delete_posts' ), $penalis_caps_remapped, 'map_meta_cap remaps delete_published_posts to delete_posts on unused own attachment.' );

// REST handler: Penalis_Rest_Api::delete_media().
$GLOBALS['penalis_test_current_user'] = 41;

$penalis_del_foreign = Penalis_Rest_Api::delete_media( new WP_REST_Request( 'DELETE', '/penalis/v1/media/808', array( 'id' => 808 ) ) );
penalis_assert( is_wp_error( $penalis_del_foreign ) && 'penalis_not_found' === $penalis_del_foreign->get_error_code(), 'Cannot delete another writer attachment (404).' );

$penalis_del_draft_used = Penalis_Rest_Api::delete_media( new WP_REST_Request( 'DELETE', '/penalis/v1/media/803', array( 'id' => 803 ) ) );
penalis_assert( is_wp_error( $penalis_del_draft_used ) && 'penalis_media_in_use' === $penalis_del_draft_used->get_error_code(), 'Cannot delete attachment referenced in a draft (409).' );
penalis_same( 409, $penalis_del_draft_used->get_error_data()['status'], 'In-use media deletion returns HTTP 409.' );

$penalis_del_ok = Penalis_Rest_Api::delete_media( new WP_REST_Request( 'DELETE', '/penalis/v1/media/801', array( 'id' => 801 ) ) );
penalis_assert( $penalis_del_ok instanceof WP_REST_Response && 200 === $penalis_del_ok->get_status(), 'Deleting unused own attachment returns HTTP 200.' );
penalis_assert( ! isset( $GLOBALS['penalis_test_posts'][801] ), 'Unused attachment is removed by delete_media().' );

// Batch summary used by GET /penalis/v1/media.
$penalis_batch = Penalis_Media_Usage::summarize_for_user( array( 802, 803, 805 ), 41 );
penalis_same( true, $penalis_batch[802]['inUse'], 'Batch summary flags published featured image.' );
penalis_same( true, $penalis_batch[803]['inUse'], 'Batch summary flags draft inline image.' );
penalis_same( false, $penalis_batch[805]['inUse'], 'Batch summary allows trashed-only attachment.' );

/* -------------------------------------------------------------------------
 * Dashboard script loading
 * ---------------------------------------------------------------------- */

/*
 * The dashboard bundle is an ES module. WordPress prints a classic <script>
 * tag, which cannot parse `import.meta`, so the dashboard renders an empty
 * page. These assertions guard the filter that adds `type="module"`.
 */

$penalis_other_tag = '<script src="https://example.com/theme.js"></script>';
penalis_same(
	$penalis_other_tag,
	Penalis_Dashboard::module_script_tag( $penalis_other_tag, 'theme-script', 'https://example.com/theme.js' ),
	'Scripts with another handle are returned untouched.'
);

$penalis_module_tag = Penalis_Dashboard::module_script_tag(
	'<script src="https://example.com/dashboard.js"></script>',
	'penalis-dashboard',
	'https://example.com/dashboard.js'
);

penalis_assert(
	false !== strpos( $penalis_module_tag, 'type="module"' ),
	'The dashboard bundle is loaded as an ES module.'
);
penalis_assert(
	false !== strpos( $penalis_module_tag, 'crossorigin="anonymous"' ),
	'The module tag includes crossorigin="anonymous" for CORS compatibility.'
);
penalis_assert(
	false !== strpos( $penalis_module_tag, 'src="https://example.com/dashboard.js"' ),
	'The module tag keeps the enqueued source when same origin.'
);
penalis_assert(
	false !== strpos( $penalis_module_tag, 'id="penalis-dashboard-js"' ),
	'The module tag keeps the handle id so dependent localisations still resolve.'
);

$penalis_cdn_module_tag = Penalis_Dashboard::module_script_tag(
	'<script src="https://cdn.example.com/wp-content/plugins/penalis-platform/build/assets/index.js?ver=1.0.0"></script>',
	'penalis-dashboard',
	'https://cdn.example.com/wp-content/plugins/penalis-platform/build/assets/index.js?ver=1.0.0'
);
penalis_assert(
	false !== strpos( $penalis_cdn_module_tag, 'src="https://example.com/wp-content/plugins/penalis-platform/build/assets/index.js?ver=1.0.0"' ),
	'The module tag normalizes cross-origin CDN host to site origin to prevent CORS blocks.'
);

/*
 * Browsers compare origins (`scheme://host[:port]`), not hosts. An off-site CDN
 * URL on a non-standard port or with an http/https mismatch is a different
 * origin even when the host matches, and a cross-origin ES module without CORS
 * headers leaves the dashboard and authors directory empty. These assertions
 * guard the origin comparison and the rebuilt origin.
 */

$penalis_default_home = isset( $GLOBALS['penalis_test_home_url'] ) ? $GLOBALS['penalis_test_home_url'] : null;
$penalis_default_ssl  = isset( $GLOBALS['penalis_test_is_ssl'] ) ? $GLOBALS['penalis_test_is_ssl'] : null;

$GLOBALS['penalis_test_is_ssl'] = true;

$GLOBALS['penalis_test_home_url'] = 'https://example.com';
penalis_same(
	'https://example.com/wp-content/plugins/penalis-platform/build/assets/index.js?ver=1.0.0',
	Penalis_Dashboard::ensure_same_origin_url( 'https://example.com/wp-content/plugins/penalis-platform/build/assets/index.js?ver=1.0.0' ),
	'A same-origin asset URL is returned untouched.'
);
penalis_same(
	'https://example.com/wp-content/plugins/penalis-platform/build/assets/index.js',
	Penalis_Dashboard::ensure_same_origin_url( 'https://cdn.example.com/wp-content/plugins/penalis-platform/build/assets/index.js' ),
	'A cross-origin CDN URL is rebuilt on the site origin.'
);
penalis_same(
	'https://example.com/wp-content/plugins/penalis-platform/build/assets/index.js#top',
	Penalis_Dashboard::ensure_same_origin_url( 'https://cdn.example.com/wp-content/plugins/penalis-platform/build/assets/index.js#top' ),
	'Rebuilding a cross-origin URL preserves its fragment.'
);
penalis_same(
	'/wp-content/plugins/penalis-platform/build/assets/index.js',
	Penalis_Dashboard::ensure_same_origin_url( '/wp-content/plugins/penalis-platform/build/assets/index.js' ),
	'A relative asset URL already resolves against the site origin and is untouched.'
);

// The production incident: off-site CDN URL while the site is on a non-default port.
$GLOBALS['penalis_test_home_url'] = 'https://penalis.com:8443';
penalis_same(
	'https://penalis.com:8443/wp-content/plugins/penalis-platform/build/assets/index.js?ver=1.0.0',
	Penalis_Dashboard::ensure_same_origin_url( 'https://cdn.penalis.com/wp-content/plugins/penalis-platform/build/assets/index.js?ver=1.0.0' ),
	'A rebuilt URL keeps the site port so non-standard-port installs still load their bundle.'
);
penalis_same(
	'https://penalis.com:8443/wp-content/plugins/penalis-platform/build/assets/index.js',
	Penalis_Dashboard::ensure_same_origin_url( 'https://penalis.com/wp-content/plugins/penalis-platform/build/assets/index.js' ),
	'A URL on the default port is a different origin than the site port and is rebuilt with it.'
);
penalis_same(
	'https://penalis.com:8443/wp-content/plugins/penalis-platform/build/assets/index.js',
	Penalis_Dashboard::ensure_same_origin_url( 'https://penalis.com:8443/wp-content/plugins/penalis-platform/build/assets/index.js' ),
	'A URL on the same host and port is returned untouched.'
);

$GLOBALS['penalis_test_home_url'] = 'https://example.com';
penalis_same(
	'https://example.com/wp-content/plugins/penalis-platform/build/assets/index.js',
	Penalis_Dashboard::ensure_same_origin_url( 'https://example.com:8443/wp-content/plugins/penalis-platform/build/assets/index.js' ),
	'A non-default port on the same host is a different origin and is dropped.'
);
penalis_same(
	'https://example.com/wp-content/plugins/penalis-platform/build/assets/index.js',
	Penalis_Dashboard::ensure_same_origin_url( 'http://example.com/wp-content/plugins/penalis-platform/build/assets/index.js' ),
	'An http asset on an https site is rebuilt over https to avoid mixed content.'
);
penalis_same(
	'https://EXAMPLE.com/wp-content/plugins/penalis-platform/build/assets/index.js',
	Penalis_Dashboard::ensure_same_origin_url( 'https://EXAMPLE.com/wp-content/plugins/penalis-platform/build/assets/index.js' ),
	'Host comparison is case-insensitive and the URL is kept untouched.'
);

$GLOBALS['penalis_test_home_url'] = 'https://example.com:443';
penalis_same(
	'https://example.com/wp-content/plugins/penalis-platform/build/assets/index.js',
	Penalis_Dashboard::ensure_same_origin_url( 'https://example.com/wp-content/plugins/penalis-platform/build/assets/index.js' ),
	'An explicit default https port compares equal to an omitted one.'
);

// A reverse proxy may terminate TLS while `home_url()` still reports http.
$GLOBALS['penalis_test_home_url'] = 'http://example.com';
penalis_same(
	'https://example.com/wp-content/plugins/penalis-platform/build/assets/index.js',
	Penalis_Dashboard::ensure_same_origin_url( 'http://cdn.example.com/wp-content/plugins/penalis-platform/build/assets/index.js' ),
	'A rebuilt URL is upgraded to https when the request is served over TLS.'
);

$GLOBALS['penalis_test_is_ssl'] = false;
$GLOBALS['penalis_test_home_url'] = 'http://example.com';
penalis_same(
	'http://example.com/wp-content/plugins/penalis-platform/build/assets/index.js',
	Penalis_Dashboard::ensure_same_origin_url( 'http://cdn.example.com/wp-content/plugins/penalis-platform/build/assets/index.js' ),
	'A plain http site keeps rebuilding over http.'
);

$GLOBALS['penalis_test_is_ssl'] = true;
$GLOBALS['penalis_test_home_url'] = 'https://example.com:8443';
$penalis_port_module_tag = Penalis_Dashboard::module_script_tag(
	'<script src="https://cdn.example.com/wp-content/plugins/penalis-platform/build/assets/index.js?ver=1.0.0"></script>',
	'penalis-dashboard',
	'https://cdn.example.com/wp-content/plugins/penalis-platform/build/assets/index.js?ver=1.0.0'
);
penalis_assert(
	false !== strpos( $penalis_port_module_tag, 'src="https://example.com:8443/wp-content/plugins/penalis-platform/build/assets/index.js?ver=1.0.0"' ),
	'The module tag keeps the site port when normalizing a CDN source.'
);

if ( null === $penalis_default_home ) {
	unset( $GLOBALS['penalis_test_home_url'] );
} else {
	$GLOBALS['penalis_test_home_url'] = $penalis_default_home;
}

if ( null === $penalis_default_ssl ) {
	unset( $GLOBALS['penalis_test_is_ssl'] );
} else {
	$GLOBALS['penalis_test_is_ssl'] = $penalis_default_ssl;
}

/* -------------------------------------------------------------------------
 * Username changes
 * ---------------------------------------------------------------------- */

// Validation is pure and must reject rather than rewrite.
penalis_same( '', Penalis_Policy::validate_username_change( 'penulis_baru-01' ), 'A plain login is valid.' );
penalis_same( '', Penalis_Policy::validate_username_change( 'a_b-c1' ), 'Underscores and hyphens are allowed.' );
penalis_assert( '' !== Penalis_Policy::validate_username_change( 'a.b_c-1' ), 'Dots are rejected.' );
penalis_assert( '' !== Penalis_Policy::validate_username_change( 'NamaBaru' ), 'Uppercase letters are rejected.' );
penalis_assert( '' !== Penalis_Policy::validate_username_change( '_nama' ), 'A leading underscore is rejected.' );
penalis_assert( '' !== Penalis_Policy::validate_username_change( 'nama-' ), 'A trailing hyphen is rejected.' );
penalis_assert( '' !== Penalis_Policy::validate_username_change( '' ), 'An empty login is rejected.' );
penalis_assert( '' !== Penalis_Policy::validate_username_change( 'bad name' ), 'Whitespace is rejected rather than stripped.' );
penalis_assert( '' !== Penalis_Policy::validate_username_change( ' nama' ), 'Leading whitespace is not trimmed away.' );
penalis_assert( '' !== Penalis_Policy::validate_username_change( 'nama@penalis' ), 'Characters removed by sanitization are rejected.' );
penalis_assert( '' !== Penalis_Policy::validate_username_change( 'nama!' ), 'Punctuation outside the allowed set is rejected.' );
penalis_assert( '' !== Penalis_Policy::validate_username_change( 'ab' ), 'Logins shorter than three characters are rejected.' );
penalis_assert( '' !== Penalis_Policy::validate_username_change( str_repeat( 'a', 51 ) ), 'Logins longer than 50 characters are rejected.' );
penalis_same( '', Penalis_Policy::validate_username_change( str_repeat( 'a', 50 ) ), 'A 50-character login is accepted.' );
penalis_assert( '' !== Penalis_Policy::validate_username_change( '...' ), 'A login with no letter or digit is rejected.' );
penalis_assert( '' !== Penalis_Policy::validate_username_change( 'user30', 'user30' ), 'The current login is rejected.' );
penalis_assert( '' !== Penalis_Policy::validate_username_change( 'USER30', 'user30' ), 'A case-only change is rejected.' );
penalis_same( '', Penalis_Policy::validate_username_change( 'user31', 'user30' ), 'A different login is accepted.' );

// Eligibility mirrors email changes.
penalis_assert( Penalis_Policy::can_change_username( Penalis_Policy::STATUS_ACTIVE, true ), 'Active accounts with access may rename.' );
penalis_assert( ! Penalis_Policy::can_change_username( Penalis_Policy::STATUS_ACTIVE, false ), 'Active accounts without access may not rename.' );
penalis_assert( ! Penalis_Policy::can_change_username( Penalis_Policy::STATUS_PENDING_VERIFICATION, true ), 'Unverified accounts may not rename.' );
penalis_assert( ! Penalis_Policy::can_change_username( Penalis_Policy::STATUS_SUSPENDED, true ), 'Suspended accounts may not rename.' );
penalis_assert( Penalis_Policy::can_change_username( '', true ), 'Legacy accounts with access may rename.' );
penalis_assert( ! Penalis_Policy::can_change_username( '', false ), 'Legacy accounts without access may not rename.' );

/**
 * Build an active writer for the username-change workflow tests.
 *
 * @param int    $user_id User ID.
 * @param string $mode    Display-name mode.
 * @return void
 */
function penalis_make_writer( $user_id, $mode = 'username' ) {
	$GLOBALS['penalis_test_users'][ $user_id ]              = new WP_User( $user_id );
	$GLOBALS['penalis_test_users'][ $user_id ]->user_pass   = 'hash:correct';
	update_user_meta( $user_id, Penalis_Account_Status::META_STATUS, Penalis_Policy::STATUS_ACTIVE );
	update_user_meta( $user_id, Penalis_Account_Status::META_ACCESS, '1' );
	update_user_meta( $user_id, Penalis_Account_Status::META_DISPLAY_NAME_MODE, $mode );
}

penalis_reset();
penalis_make_writer( 30 );
$GLOBALS['penalis_test_current_user'] = 30;
$GLOBALS['wpdb']                      = new Penalis_Test_WPDB();

$penalis_wrong_password = Penalis_Username_Change::change( 30, 'penulis_baru', 'wrong' );
penalis_same( 'penalis_password_invalid', $penalis_wrong_password->get_error_code(), 'A wrong current password is rejected.' );
penalis_same( 'user30', $GLOBALS['penalis_test_users'][30]->user_login, 'A rejected password leaves the login untouched.' );
$GLOBALS['penalis_test_transients'] = array();

$penalis_invalid = Penalis_Username_Change::change( 30, 'bad name', 'correct' );
penalis_same( 'penalis_username_invalid', $penalis_invalid->get_error_code(), 'An invalid login is rejected with a field error.' );
penalis_same( 'new_username', array_key_first( $penalis_invalid->get_error_data()['fields'] ), 'The validation error is attached to the field.' );
$GLOBALS['penalis_test_transients'] = array();

$penalis_same_login = Penalis_Username_Change::change( 30, 'user30', 'correct' );
penalis_same( 'penalis_username_invalid', $penalis_same_login->get_error_code(), 'Renaming to the current login is rejected.' );
$GLOBALS['penalis_test_transients'] = array();

$GLOBALS['penalis_test_duplicate_login'] = 99;
$penalis_duplicate                       = Penalis_Username_Change::change( 30, 'penulis_baru', 'correct' );
penalis_same( 'penalis_username_unavailable', $penalis_duplicate->get_error_code(), 'A duplicate login gets the generic unavailable error.' );
penalis_same( 'user30', $GLOBALS['penalis_test_users'][30]->user_login, 'A duplicate leaves the login untouched.' );
$GLOBALS['penalis_test_duplicate_login'] = null;
$GLOBALS['penalis_test_transients']   = array();

$GLOBALS['penalis_test_lock_available'] = false;
$penalis_no_lock                        = Penalis_Username_Change::change( 30, 'penulis_baru', 'correct' );
penalis_same( 'penalis_username_unavailable', $penalis_no_lock->get_error_code(), 'A missing advisory lock fails closed.' );
$GLOBALS['penalis_test_lock_available'] = true;
$GLOBALS['penalis_test_transients']   = array();

$GLOBALS['penalis_test_update_fails'] = true;
$penalis_update_failed                = Penalis_Username_Change::change( 30, 'penulis_baru', 'correct' );
penalis_same( 'penalis_username_unavailable', $penalis_update_failed->get_error_code(), 'A failed write reports the generic error.' );
$GLOBALS['penalis_test_update_fails'] = false;
$GLOBALS['penalis_test_transients']   = array();

$penalis_changed = Penalis_Username_Change::change( 30, 'penulis_baru', 'correct' );
penalis_assert( ! is_wp_error( $penalis_changed ), 'A valid change succeeds.' );
penalis_same( 'penulis_baru', $GLOBALS['penalis_test_users'][30]->user_login, 'The login is updated.' );
penalis_same( 'penulis_baru', $GLOBALS['penalis_test_users'][30]->user_nicename, 'The author nicename follows the new login.' );
penalis_same( 30, Penalis_Author_History::redirect_owner( 'user30' ), 'The old author slug still resolves to its owner.' );
penalis_same( 0, Penalis_Author_History::redirect_owner( 'penulis_baru' ), 'The current slug is not treated as historical.' );
penalis_same( 'penulis_baru', $GLOBALS['penalis_test_users'][30]->display_name, 'Username display-name mode follows the new login.' );
penalis_assert( ! empty( $GLOBALS['penalis_test_sessions_destroyed'] ), 'Old sessions are destroyed on username change.' );
penalis_assert( empty( $GLOBALS['penalis_test_auth_cookie_cleared'] ), 'The current browser is not signed out on username change.' );
penalis_same( 30, $GLOBALS['penalis_test_auth_cookie_set']['user_id'] ?? 0, 'A fresh auth cookie is re-issued for the active browser.' );
penalis_assert( ! empty( $penalis_changed['nonce'] ), 'Username change returns a fresh REST nonce for the active browser.' );
penalis_assert( ! empty( $penalis_changed['logoutUrl'] ), 'Username change returns a fresh logoutUrl bound to the new session.' );
penalis_assert( in_array( 'userlogins:user30', $GLOBALS['penalis_test_cache_deletes'], true ), 'The old login cache is invalidated.' );
penalis_assert( in_array( 'userlogins:penulis_baru', $GLOBALS['penalis_test_cache_deletes'], true ), 'The new login cache is invalidated.' );
penalis_assert( in_array( 30, $GLOBALS['penalis_test_cleaned_users'], true ), 'The user cache is cleaned.' );
penalis_same( 'user30@example.com', $GLOBALS['penalis_test_mail'][0][0], 'The security notice goes to the current email.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][0][2], 'penulis_baru' ), 'The notice names the new login.' );

// Password change rotates sessions: ends other devices, re-issues cookie preserving remember-me, and returns fresh nonce + logoutUrl.
penalis_reset();
penalis_make_writer( 37 );
$GLOBALS['penalis_test_current_user']   = 37;
$GLOBALS['penalis_test_session_token']  = 'pw-session-tok';
$GLOBALS['penalis_test_session_record'] = array(
	'login'      => 1700000000,
	'expiration' => 1700000000 + ( 14 * 86400 ),
);
$_COOKIE[ LOGGED_IN_COOKIE ]            = 'old_pw_cookie';
$penalis_pw_old_nonce                   = wp_create_nonce( 'wp_rest' );
$penalis_pw_res                         = Penalis_Rest_Api::update_password(
	new WP_REST_Request(
		'POST',
		'/penalis/v1/account/password',
		array(
			'current_password' => 'correct',
			'new_password'     => 'KaryaBaruPenalis#2026',
		)
	)
);
penalis_assert( $penalis_pw_res instanceof WP_REST_Response, 'Valid password change returns a REST response.' );
$penalis_pw_data = $penalis_pw_res->get_data();
penalis_assert( ! empty( $GLOBALS['penalis_test_sessions_destroyed'] ), 'Old sessions are destroyed on password change.' );
penalis_same( 37, $GLOBALS['penalis_test_auth_cookie_set']['user_id'] ?? 0, 'A fresh auth cookie is re-issued after password change.' );
penalis_same( true, $GLOBALS['penalis_test_auth_cookie_set']['remember'] ?? false, 'Re-issued auth cookie preserves prior remember-me duration.' );
penalis_assert( ! empty( $penalis_pw_data['nonce'] ), 'Password change returns a fresh REST nonce.' );
penalis_assert( $penalis_pw_old_nonce !== $penalis_pw_data['nonce'], 'Returned REST nonce is bound to the newly issued auth cookie.' );
penalis_assert( ! empty( $penalis_pw_data['logoutUrl'] ), 'Password change returns a fresh logoutUrl.' );
penalis_same( 1, count( $GLOBALS['penalis_test_mail'] ), 'Password change sends one security notification email.' );
penalis_same( 'user37@example.com', $GLOBALS['penalis_test_mail'][0][0], 'The password change notice goes to the writer email.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][0][1], 'Password Akun Kamu Telah Diubah' ), 'The password change notice uses the security subject.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][0][2], 'penalis_forgot=1' ), 'The password change notice links to the forgot-password screen.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][0][2], '>Reset Password</a>' ), 'The forgot-password link renders with an explicit Reset Password button.' );
penalis_assert( false === strpos( $GLOBALS['penalis_test_mail'][0][2], 'KaryaBaruPenalis#2026' ), 'The password change notice never leaks the new password.' );
penalis_assert( false === strpos( $GLOBALS['penalis_test_mail'][0][2], 'correct' ), 'The password change notice never leaks the current password.' );

// A custom pen name must survive a rename.
penalis_reset();
penalis_make_writer( 32, 'custom' );
$GLOBALS['penalis_test_users'][32]->display_name = 'Nama Pena';
$GLOBALS['penalis_test_current_user']            = 32;
$GLOBALS['wpdb']                                 = new Penalis_Test_WPDB();
$penalis_custom                                  = Penalis_Username_Change::change( 32, 'penulis_pena', 'correct' );
penalis_assert( ! is_wp_error( $penalis_custom ), 'A custom-name account can rename.' );
penalis_same( 'Nama Pena', $GLOBALS['penalis_test_users'][32]->display_name, 'A custom pen name is not overwritten.' );

// A first/last-name composition must survive a rename too.
penalis_reset();
penalis_make_writer( 33, 'auto' );
$GLOBALS['penalis_test_users'][33]->display_name = 'Depan Belakang';
$GLOBALS['penalis_test_current_user']            = 33;
$GLOBALS['wpdb']                                 = new Penalis_Test_WPDB();
Penalis_Username_Change::change( 33, 'penulis_auto', 'correct' );
penalis_same( 'Depan Belakang', $GLOBALS['penalis_test_users'][33]->display_name, 'A composed name is not overwritten.' );

// A rename from another browser must not re-issue a cookie for a different session.
penalis_reset();
penalis_make_writer( 34 );
$GLOBALS['penalis_test_current_user'] = 0;
$GLOBALS['wpdb']                      = new Penalis_Test_WPDB();
$penalis_other_browser                = Penalis_Username_Change::change( 34, 'penulis_lain', 'correct' );
penalis_assert( ! is_wp_error( $penalis_other_browser ), 'A rename outside the current session succeeds.' );
penalis_assert( empty( $GLOBALS['penalis_test_auth_cookie_set'] ), 'Another browser does not re-issue a session cookie.' );
penalis_assert( ! isset( $penalis_other_browser['nonce'] ), 'No nonce is returned when renamed outside the active session.' );
penalis_assert( ! empty( $GLOBALS['penalis_test_sessions_destroyed'] ), 'Sessions are still destroyed for the renamed account.' );

// Status gate.
penalis_reset();
$GLOBALS['penalis_test_users'][31]              = new WP_User( 31 );
$GLOBALS['penalis_test_users'][31]->user_pass   = 'hash:correct';
update_user_meta( 31, Penalis_Account_Status::META_STATUS, Penalis_Policy::STATUS_SUSPENDED );
$GLOBALS['wpdb'] = new Penalis_Test_WPDB();
$penalis_forbidden = Penalis_Username_Change::change( 31, 'penulis_lain', 'correct' );
penalis_same( 'penalis_username_forbidden', $penalis_forbidden->get_error_code(), 'Suspended accounts cannot change their login.' );

penalis_reset();
$GLOBALS['penalis_test_users'][35]            = new WP_User( 35 );
$GLOBALS['penalis_test_users'][35]->user_pass = 'hash:correct';
update_user_meta( 35, Penalis_Account_Status::META_STATUS, Penalis_Policy::STATUS_PENDING_VERIFICATION );
$GLOBALS['wpdb'] = new Penalis_Test_WPDB();
$penalis_pending = Penalis_Username_Change::change( 35, 'penulis_pending', 'correct' );
penalis_same( 'penalis_username_forbidden', $penalis_pending->get_error_code(), 'Unverified accounts cannot change their login.' );

// Throttling: the third attempt in the window is still allowed, the fourth is not.
penalis_reset();
penalis_make_writer( 36 );
$GLOBALS['penalis_test_current_user'] = 36;
$GLOBALS['wpdb']                      = new Penalis_Test_WPDB();
Penalis_Username_Change::change( 36, 'penulis_satu', 'correct' );
Penalis_Username_Change::change( 36, 'penulis_dua', 'correct' );
Penalis_Username_Change::change( 36, 'penulis_tiga', 'correct' );
$penalis_throttled = Penalis_Username_Change::change( 36, 'penulis_empat', 'correct' );
penalis_same( 'penalis_rate_limited', $penalis_throttled->get_error_code(), 'The per-user limit stops further attempts.' );

// An unknown account is not authenticated.
penalis_reset();
$GLOBALS['wpdb'] = new Penalis_Test_WPDB();
$penalis_missing = Penalis_Username_Change::change( 999, 'penulis_baru', 'correct' );
penalis_same( 'penalis_not_authenticated', $penalis_missing->get_error_code(), 'An unknown account is rejected.' );

/* -------------------------------------------------------------------------
 * Author history
 * ---------------------------------------------------------------------- */

penalis_reset();
$GLOBALS['penalis_test_users'][40] = new WP_User( 40 );
$GLOBALS['penalis_test_users'][41] = new WP_User( 41 );
$GLOBALS['wpdb']                   = new Penalis_Test_WPDB();

penalis_assert( ! Penalis_Author_History::unavailable( 'user40', 40 ), 'An owner may reuse its own identifier.' );
penalis_assert( Penalis_Author_History::unavailable( 'user40' ), 'A current login is unavailable to others.' );
penalis_assert( Penalis_Author_History::unavailable( 'user40', 41 ), 'A current login is unavailable to another owner.' );

penalis_assert( Penalis_Author_History::remember( 40, 'penulis_lama', true ), 'A historical slug is remembered.' );
penalis_assert( Penalis_Author_History::remember( 40, 'penulis_lama', true ), 'Remembering the same slug is idempotent.' );
penalis_same( 1, count( get_user_meta( 40, Penalis_Author_History::META_KEY, false ) ), 'Only one history row is stored.' );
penalis_same( 1, count( get_user_meta( 40, Penalis_Author_History::META_KEY . '_reserved', false ) ), 'Only one reservation row is stored.' );
penalis_assert( Penalis_Author_History::unavailable( 'penulis_lama', 41 ), 'A reserved slug is unavailable to another owner.' );
penalis_assert( ! Penalis_Author_History::unavailable( 'penulis_lama', 40 ), 'A reserved slug stays available to its owner.' );

penalis_assert( Penalis_Author_History::remember( 40, 'penulis_login', false ), 'A login-only reservation is remembered.' );
penalis_same( 0, Penalis_Author_History::redirect_owner( 'penulis_login' ), 'A login-only reservation does not redirect.' );
penalis_assert( Penalis_Author_History::remember( 40, 'penulis_login', true ), 'A login-only reservation can be upgraded.' );
penalis_same( 40, Penalis_Author_History::redirect_owner( 'penulis_login' ), 'An upgraded reservation redirects.' );
penalis_same( 2, count( get_user_meta( 40, Penalis_Author_History::META_KEY, false ) ), 'Upgrading does not duplicate the history row.' );
penalis_same( 40, Penalis_Author_History::redirect_owner( 'penulis_lama' ), 'A historical author slug resolves to its owner.' );
penalis_same( 0, Penalis_Author_History::redirect_owner( 'user41' ), 'A current slug is not historical.' );

penalis_assert( Penalis_Author_History::release( 40, 'penulis_lama' ), 'A reservation can be released.' );
penalis_same( 0, Penalis_Author_History::redirect_owner( 'penulis_lama' ), 'A released slug no longer redirects.' );
penalis_assert( ! Penalis_Author_History::unavailable( 'penulis_lama', 41 ), 'A released slug is available again.' );
penalis_same( 2, count( get_user_meta( 40, Penalis_Author_History::META_KEY, false ) ), 'Released history rows are kept as audit data.' );

// Native registration and profile validation use supported hooks.
$registration_errors = new WP_Error();
Penalis_Author_History::validate_registration( $registration_errors, 'user40' );
penalis_same( 'penalis_username_unavailable', $registration_errors->get_error_code(), 'Registration rejects a reserved login.' );

$registration_errors = new WP_Error();
Penalis_Author_History::validate_registration( $registration_errors, 'penulis_bebas' );
penalis_same( '', $registration_errors->get_error_code(), 'Registration accepts a free login.' );

$profile_errors = new WP_Error();
$profile_user   = clone $GLOBALS['penalis_test_users'][41];
$profile_user->user_login = 'penulis_login';
Penalis_Author_History::validate_profile( $profile_errors, true, $profile_user );
penalis_same( 'penalis_username_unavailable', $profile_errors->get_error_code(), 'A profile update rejects a reserved login.' );

$profile_errors = new WP_Error();
$profile_user   = clone $GLOBALS['penalis_test_users'][40];
Penalis_Author_History::validate_profile( $profile_errors, true, $profile_user );
penalis_same( '', $profile_errors->get_error_code(), 'A profile update may keep its own login.' );

$profile_errors = new WP_Error();
$profile_user   = clone $GLOBALS['penalis_test_users'][41];
$profile_user->user_email = 'baru@example.com';
Penalis_Author_History::validate_profile( $profile_errors, true, $profile_user );
penalis_same( '', $profile_errors->get_error_code(), 'An unrelated profile edit is not blocked.' );

/* -------------------------------------------------------------------------
 * Password reset request: email only
 * ---------------------------------------------------------------------- */

// Usernames are public on author archives, so the reset request must not
// resolve one. These tests pin that rule: a username is answered generically
// and never issues a key or sends mail.
penalis_reset();
$GLOBALS['penalis_test_users'][50] = new WP_User( 50, array( 'penalis_writer' ) );
$GLOBALS['penalis_test_users'][50]->user_email = 'penulis@example.com';
$GLOBALS['penalis_test_users'][50]->user_login = 'penulis_publik';

$result = Penalis_Password_Reset::request( array( 'user_login' => 'penulis_publik' ) );
penalis_same( Penalis_Password_Reset::GENERIC_MESSAGE, $result['message'], 'A username-only request answers generically.' );
penalis_same( array(), $GLOBALS['penalis_test_reset_key_users'], 'A username-only request issues no reset key.' );
penalis_same( array(), $GLOBALS['penalis_test_mail'], 'A username-only request sends no email.' );

penalis_reset();
$GLOBALS['penalis_test_users'][50] = new WP_User( 50, array( 'penalis_writer' ) );
$GLOBALS['penalis_test_users'][50]->user_email = 'penulis@example.com';
$GLOBALS['penalis_test_users'][50]->user_login = 'penulis_publik';

$result = Penalis_Password_Reset::request( array( 'user_email' => 'penulis_publik' ) );
penalis_same( Penalis_Password_Reset::GENERIC_MESSAGE, $result['message'], 'A username in the email field answers generically.' );
penalis_same( array(), $GLOBALS['penalis_test_reset_key_users'], 'A username in the email field issues no reset key.' );
penalis_same( array(), $GLOBALS['penalis_test_mail'], 'A username in the email field sends no email.' );

penalis_reset();
$GLOBALS['penalis_test_users'][50] = new WP_User( 50, array( 'penalis_writer' ) );
$GLOBALS['penalis_test_users'][50]->user_email = 'penulis@example.com';
$GLOBALS['penalis_test_users'][50]->user_login = 'penulis_publik';

$result = Penalis_Password_Reset::request( array( 'user_email' => 'penulis@example.com' ) );
penalis_same( Penalis_Password_Reset::GENERIC_MESSAGE, $result['message'], 'A registered email answers generically.' );
penalis_same( array( 50 ), $GLOBALS['penalis_test_reset_key_users'], 'A registered email issues a reset key for that account.' );
penalis_same( 1, count( $GLOBALS['penalis_test_mail'] ), 'A registered email sends one reset email.' );
penalis_same( 'penulis@example.com', $GLOBALS['penalis_test_mail'][0][0], 'The reset email goes to the address on file.' );

penalis_reset();
$GLOBALS['penalis_test_users'][50] = new WP_User( 50, array( 'penalis_writer' ) );
$GLOBALS['penalis_test_users'][50]->user_email = 'penulis@example.com';

$result = Penalis_Password_Reset::request( array( 'user_email' => 'tidak-terdaftar@example.com' ) );
penalis_same( Penalis_Password_Reset::GENERIC_MESSAGE, $result['message'], 'An unknown email answers generically.' );
penalis_same( array(), $GLOBALS['penalis_test_reset_key_users'], 'An unknown email issues no reset key.' );
penalis_same( array(), $GLOBALS['penalis_test_mail'], 'An unknown email sends no email.' );

penalis_reset();
Penalis_Access_Control::init();
penalis_make_writer( 51 );
$GLOBALS['penalis_test_users'][51]->user_login = 'penulis_reset_ok';
$GLOBALS['penalis_test_users'][51]->user_email = 'reset51@example.com';
$penalis_reset_res = Penalis_Password_Reset::reset(
	array(
		'key'      => 'test-reset-key',
		'login'    => 'penulis_reset_ok',
		'password' => 'ResetBaruPenalis#2026',
	)
);
penalis_assert( ! is_wp_error( $penalis_reset_res ), 'Completing a valid password reset succeeds.' );
penalis_assert( ! empty( $GLOBALS['penalis_test_sessions_destroyed'] ), 'Completing a password reset destroys existing sessions.' );
penalis_same( array(), $GLOBALS['penalis_test_password_notifications'], 'Core plain-text admin password notification is suppressed for writers.' );
penalis_same( 1, count( $GLOBALS['penalis_test_mail'] ), 'Completing a password reset sends one confirmation email to the writer only.' );
penalis_same( 'reset51@example.com', $GLOBALS['penalis_test_mail'][0][0], 'The reset confirmation goes to the account email.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][0][2], 'Password akun' ), 'The reset confirmation renders the password_change template.' );
penalis_assert( false === strpos( $GLOBALS['penalis_test_mail'][0][2], 'ResetBaruPenalis#2026' ), 'The reset confirmation never includes the new password.' );

// Staff (Editor / Administrator) password changes send the branded alert to admin_email instead of core plain-text mail.
penalis_reset();
Penalis_Access_Control::init();
update_option( 'admin_email', 'admin@example.com' );
$GLOBALS['penalis_test_users'][52]               = new WP_User( 52, array( 'editor' ) );
$GLOBALS['penalis_test_users'][52]->user_login   = 'senator_editor';
$GLOBALS['penalis_test_users'][52]->display_name = 'Senator Editor';
$GLOBALS['penalis_test_users'][52]->user_email   = 'editor@example.com';
$GLOBALS['penalis_test_users'][52]->user_pass    = 'hash:correct';
$GLOBALS['penalis_test_current_user']            = 52;
$penalis_editor_pw_res                           = Penalis_Rest_Api::update_password(
	new WP_REST_Request(
		'POST',
		'/penalis/v1/account/password',
		array(
			'current_password' => 'correct',
			'new_password'     => 'EditorBaru#2026',
		)
	)
);
penalis_assert( $penalis_editor_pw_res instanceof WP_REST_Response, 'An editor can change password via REST.' );
penalis_same( 2, count( $GLOBALS['penalis_test_mail'] ), 'Editor password change sends user confirmation and staff security alert to admin_email.' );
penalis_same( 'editor@example.com', $GLOBALS['penalis_test_mail'][0][0], 'First email goes to the editor.' );
penalis_same( 'admin@example.com', $GLOBALS['penalis_test_mail'][1][0], 'Second email goes to site admin_email.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][1][1], 'Editor' ), 'Admin alert subject names the staff role.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][1][2], 'Pengaturan Dashboard' ), 'Admin alert body states the change flow.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][1][2], 's=editor%40example.com' ), 'Admin alert includes pre-filtered Log Email link.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][1][2], '>Buka Log Email</a>' ), 'Admin alert renders the Buka Log Email CTA button.' );

penalis_reset();
Penalis_Access_Control::init();
update_option( 'admin_email', 'admin@example.com' );
$GLOBALS['penalis_test_users'][53]               = new WP_User( 53, array( 'editor' ) );
$GLOBALS['penalis_test_users'][53]->user_login   = 'editor_reset_ok';
$GLOBALS['penalis_test_users'][53]->display_name = 'Editor Reset';
$GLOBALS['penalis_test_users'][53]->user_email   = 'editor-reset@example.com';
$penalis_editor_reset                            = Penalis_Password_Reset::reset(
	array(
		'key'      => 'test-reset-key',
		'login'    => 'editor_reset_ok',
		'password' => 'EditorReset#2026',
	)
);
penalis_assert( ! is_wp_error( $penalis_editor_reset ), 'Editor password reset succeeds.' );
penalis_same( array(), $GLOBALS['penalis_test_password_notifications'], 'Core plain-text admin password notification stays suppressed on editor reset.' );
penalis_same( 2, count( $GLOBALS['penalis_test_mail'] ), 'Editor password reset sends branded admin alert and user confirmation.' );
penalis_same( 'admin@example.com', $GLOBALS['penalis_test_mail'][0][0], 'After-password-reset hook dispatches branded admin alert to admin_email.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][0][2], 'Reset Password' ), 'Admin alert on reset names Reset Password flow.' );
penalis_same( 'editor-reset@example.com', $GLOBALS['penalis_test_mail'][1][0], 'User confirmation still goes to the editor.' );

penalis_reset();
Penalis_Access_Control::init();
update_option( 'admin_email', 'admin@example.com' );
$GLOBALS['penalis_test_users'][54]               = new WP_User( 54, array( 'administrator' ) );
$GLOBALS['penalis_test_users'][54]->user_login   = 'main_admin';
$GLOBALS['penalis_test_users'][54]->display_name = 'Main Admin';
$GLOBALS['penalis_test_users'][54]->user_email   = 'admin@example.com';
$GLOBALS['penalis_test_users'][54]->user_pass    = 'hash:correct';
$GLOBALS['penalis_test_current_user']            = 54;
Penalis_Rest_Api::update_password(
	new WP_REST_Request(
		'POST',
		'/penalis/v1/account/password',
		array(
			'current_password' => 'correct',
			'new_password'     => 'AdminBaru#2026',
		)
	)
);
penalis_same( 1, count( $GLOBALS['penalis_test_mail'] ), 'An administrator whose address matches admin_email receives only one email.' );
penalis_reset();

/* -------------------------------------------------------------------------
 * Branded transactional emails
 * ---------------------------------------------------------------------- */

penalis_reset();
$GLOBALS['penalis_test_users'][90] = new WP_User( 90 );
$GLOBALS['penalis_test_users'][90]->user_email = 'writer@example.com';
$GLOBALS['penalis_test_users'][90]->display_name = 'Penulis Uji';
penalis_assert( Penalis_Emails::send_otp( 90, 'writer@example.com', '123456', 'registration' ), 'Verification code email is accepted.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][0][2], '<table' ), 'Transactional email uses the branded HTML layout.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][0][2], 'logo-penalis.png' ), 'Transactional email includes the Penalis logo.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][0][2], '123456' ), 'The verification code is present in the rendered email.' );
penalis_assert( false === strpos( $GLOBALS['penalis_test_mail'][0][2], 'penalis_verify=' ), 'The verification email contains no bearer link.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][0][2], 'Berlaku 10 menit' ), 'The email states the code lifetime.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][0][2], 'Jangan bagikan kode ini kepada siapa pun' ), 'The email warns against sharing the code.' );
penalis_assert( false === Penalis_Emails::send_otp( 90, 'writer@example.com', '123456', 'unknown' ), 'An unknown purpose is refused.' );
penalis_assert( false === strpos( Penalis_Email_Template::render( '<script>alert(1)</script>' ), '<script>' ), 'Message content is escaped before HTML output.' );
penalis_assert( false !== strpos( Penalis_Email_Template::render( 'A & B' ), 'A &amp; B' ), 'HTML special characters are escaped.' );
penalis_assert( false !== strpos( Penalis_Email_Template::render( 'Visit https://example.com/?a=1&b=2' ), 'href="https://example.com/?a=1&b=2"' ), 'Inline links retain their URL query string.' );
penalis_assert( in_array( 'Content-Type: text/html; charset=UTF-8', $GLOBALS['penalis_test_mail'][0][3] ?? array(), true ), 'HTML content type is passed per message.' );

penalis_reset();
$GLOBALS['penalis_test_users'][91] = new WP_User( 91 );
$GLOBALS['penalis_test_users'][91]->user_email = 'writer@example.com';
$GLOBALS['penalis_test_users'][91]->display_name = 'Penulis Uji';
penalis_assert( Penalis_Emails::send_password_reset( 91, 'reset-key' ), 'Password reset email is accepted.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][0][2], 'penalis_user=' ), 'Password reset link uses penalis_user parameter.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][0][2], 'permintaan reset password' ), 'Password reset email has reset-specific footer copy.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][0][2], 'Jika kamu tidak meminta reset, abaikan email ini. Jangan bagikan isi email ini kepada siapapun.' ), 'Password reset footer uses the approved reset-denial and confidentiality copy.' );

penalis_reset();
$GLOBALS['penalis_test_users'][92] = new WP_User( 92 );
$GLOBALS['penalis_test_users'][92]->user_email = 'writer@example.com';
$GLOBALS['penalis_test_users'][92]->display_name = 'Penulis Uji';
penalis_assert( Penalis_Emails::send_otp( 92, 'new@example.com', '654321', 'email_change' ), 'Email change code email is accepted.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][0][2], '654321' ), 'The email change code is present in the rendered email.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][0][2], 'Konfirmasi email baru' ), 'Email change code email uses the purpose-specific subject.' );

penalis_reset();
$GLOBALS['penalis_test_users'][93] = new WP_User( 93 );
$GLOBALS['penalis_test_users'][93]->user_email = 'writer@example.com';
$GLOBALS['penalis_test_users'][93]->display_name = 'Penulis Uji';
penalis_assert( Penalis_Emails::send_username_change_notice( 93, 'writer@example.com', 'oldname', 'newname' ), 'Username change notice is accepted.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][0][2], 'Username akun Penalis kamu baru saja diubah' ), 'Username notification has security-specific footer copy.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][0][2], 'segera reset password akun Penalis kamu.' ), 'Username notification uses the approved security response copy.' );

penalis_reset();
$GLOBALS['penalis_test_users'][94] = new WP_User( 94 );
$GLOBALS['penalis_test_users'][94]->user_email = 'writer@example.com';
$GLOBALS['penalis_test_users'][94]->display_name = 'Penulis Uji';
penalis_assert( Penalis_Emails::send_otp( 94, 'writer@example.com', '111222', 'legacy' ), 'Legacy activation code email is accepted.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][0][2], '111222' ), 'The legacy activation code is present in the rendered email.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][0][2], 'Aktivasi akun lama' ), 'Legacy activation email uses the purpose-specific subject.' );

penalis_reset();
$GLOBALS['penalis_test_users'][95] = new WP_User( 95 );
$GLOBALS['penalis_test_users'][95]->user_email = 'old@example.com';
$GLOBALS['penalis_test_users'][95]->display_name = 'Penulis Uji';
penalis_assert( Penalis_Emails::send_email_change_notice( 95, 'old@example.com', 'new@example.com' ), 'Email change security notice is accepted.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][0][2], 'Alamat email akun Penalis kamu baru saja diubah' ), 'Email change notice has security-specific footer copy.' );

penalis_reset();
$GLOBALS['penalis_test_users'][97] = new WP_User( 97 );
$GLOBALS['penalis_test_users'][97]->user_email = 'writer@example.com';
$GLOBALS['penalis_test_users'][97]->display_name = 'Penulis Uji';
penalis_assert( Penalis_Emails::send_password_change_notice( 97, 1765850400 ), 'Password change security notice is accepted.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][0][2], 'password akun Penalis kamu baru saja diubah' ), 'Password change notice has security-specific footer copy.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][0][2], '>Reset Password</a>' ), 'Password change notice renders the Reset Password CTA button.' );

penalis_reset();
$GLOBALS['penalis_test_users'][96] = new WP_User( 96 );
$GLOBALS['penalis_test_users'][96]->user_email = 'writer@example.com';
$GLOBALS['penalis_test_users'][96]->display_name = 'Penulis Uji';
penalis_assert( Penalis_Emails::send_status_notification( 96, Penalis_Policy::STATUS_ACTIVE ), 'Account status notification is accepted.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][0][2], 'perlu mengirim pemberitahuan tentang status akun Penalis kamu yang terhubung ke email ini.' ), 'Status notification uses the approved status explanation.' );
penalis_assert( false !== strpos( Penalis_Email_Template::render( 'Body', 'Subject', 'Footer kontekstual.' ), 'Footer kontekstual.' ), 'Email layout renders the caller-provided contextual footer.' );
penalis_assert( false !== strpos( Penalis_Email_Template::render( 'Body' ), 'kamu terdaftar sebagai penulis di platform Penalis' ), 'Fallback footer uses the approved writer-account copy.' );
penalis_assert( false !== strpos( Penalis_Email_Template::render( 'Body' ), 'hubungi <a href="mailto:admin@penalis.com" style="color:#2873c8;">admin@penalis.com</a>.' ), 'Fallback footer renders the approved clickable support contact.' );

/* ----------------------------------------------------------------------
 * Dashboard logout URLs and global logout/profile URL filters.
 * ---------------------------------------------------------------------- */

penalis_reset();
$GLOBALS['penalis_test_home_url'] = 'https://example.com';

$penalis_logout_plain = Penalis_Dashboard::logout_url();
penalis_assert( false !== strpos( $penalis_logout_plain, 'penalis_logout=1' ), 'Default dashboard logout URL includes penalis_logout flag.' );
penalis_assert( false !== strpos( $penalis_logout_plain, '_wpnonce=' ), 'Default dashboard logout URL includes nonce.' );
penalis_assert( false === strpos( $penalis_logout_plain, 'redirect_to=' ), 'Default dashboard logout URL omits redirect_to when no redirect is given.' );

$penalis_logout_post = Penalis_Dashboard::logout_url( 'https://example.com/8582/bahasa-bagi-yang-membisu/' );
penalis_assert( false !== strpos( $penalis_logout_post, 'redirect_to=' ), 'Dashboard logout URL retains same-host redirect_to.' );
$penalis_logout_query = array();
parse_str( (string) wp_parse_url( $penalis_logout_post, PHP_URL_QUERY ), $penalis_logout_query );
// Note: test stub `add_query_arg()` uses `http_build_query()`, which encodes once more than WP core.
penalis_same( 'https://example.com/8582/bahasa-bagi-yang-membisu/', rawurldecode( (string) ( $penalis_logout_query['redirect_to'] ?? '' ) ), 'Same-host redirect_to round-trips cleanly.' );

$penalis_logout_evil = Penalis_Dashboard::logout_url( 'https://evil.example/phish' );
penalis_assert( false === strpos( $penalis_logout_evil, 'redirect_to=' ), 'Dashboard logout URL drops external redirect hosts.' );

$penalis_logout_proto_rel = Penalis_Dashboard::logout_url( '//evil.example/phish' );
penalis_assert( false === strpos( $penalis_logout_proto_rel, 'redirect_to=' ), 'Dashboard logout URL drops protocol-relative redirects.' );

$penalis_logout_js = Penalis_Dashboard::logout_url( 'javascript:alert(1)' );
penalis_assert( false === strpos( $penalis_logout_js, 'redirect_to=' ), 'Dashboard logout URL drops non-http redirect schemes.' );

// Filter logout_url: frontend always uses dashboard logout, even for staff.
penalis_reset();
$GLOBALS['penalis_test_home_url']     = 'https://example.com';
$GLOBALS['penalis_test_is_admin']     = false;
$GLOBALS['penalis_test_users'][201]   = new WP_User( 201, array( 'administrator' ) );
$GLOBALS['penalis_test_users'][202]   = new WP_User( 202, array( Penalis_Roles::ROLE ) );
$GLOBALS['penalis_test_users'][203]   = new WP_User( 203, array( 'subscriber' ) );
$penalis_staff_logout_url             = 'https://example.com/sandikala/?action=logout&_wpnonce=abc';

$GLOBALS['penalis_test_current_user'] = 201;
$penalis_filtered_admin_front         = Penalis_Dashboard::filter_logout_url( $penalis_staff_logout_url, 'https://example.com/post/' );
penalis_assert( false === strpos( $penalis_filtered_admin_front, 'sandikala' ), 'Frontend logout_url hides custom login slug even for administrators.' );
penalis_assert( false !== strpos( $penalis_filtered_admin_front, 'penalis_logout=1' ), 'Frontend logout_url uses dashboard logout for administrators.' );

$GLOBALS['penalis_test_current_user'] = 202;
$penalis_filtered_writer_front        = Penalis_Dashboard::filter_logout_url( $penalis_staff_logout_url, 'https://example.com/post/' );
penalis_assert( false === strpos( $penalis_filtered_writer_front, 'sandikala' ), 'Frontend logout_url hides custom login slug for writers.' );

// Filter logout_url inside wp-admin: staff keeps original, writer/subscriber uses dashboard logout.
$GLOBALS['penalis_test_is_admin']     = true;
$GLOBALS['penalis_test_current_user'] = 201;
penalis_same( $penalis_staff_logout_url, Penalis_Dashboard::filter_logout_url( $penalis_staff_logout_url ), 'wp-admin logout_url stays unchanged for administrators.' );

$GLOBALS['penalis_test_current_user'] = 202;
penalis_assert( false !== strpos( Penalis_Dashboard::filter_logout_url( $penalis_staff_logout_url ), 'penalis_logout=1' ), 'wp-admin logout_url routes writers through dashboard logout.' );

$GLOBALS['penalis_test_current_user'] = 203;
penalis_assert( false !== strpos( Penalis_Dashboard::filter_logout_url( $penalis_staff_logout_url ), 'penalis_logout=1' ), 'wp-admin logout_url routes subscribers through dashboard logout.' );

// Filter edit_profile_url: non-staff routes to dashboard profile view; staff keeps wp-admin profile.
$penalis_wp_profile_url = 'https://example.com/wp-admin/profile.php';
penalis_same( $penalis_wp_profile_url, Penalis_Dashboard::filter_edit_profile_url( $penalis_wp_profile_url, 201 ), 'Administrator keeps wp-admin profile URL.' );
penalis_assert( false !== strpos( Penalis_Dashboard::filter_edit_profile_url( $penalis_wp_profile_url, 202 ), 'view=profile' ), 'Writer edit_profile_url routes to dashboard profile view.' );
penalis_assert( false !== strpos( Penalis_Dashboard::filter_edit_profile_url( $penalis_wp_profile_url, 203 ), 'view=profile' ), 'Subscriber edit_profile_url routes to dashboard profile view.' );
$GLOBALS['penalis_test_current_user'] = 202;
penalis_assert( false !== strpos( Penalis_Dashboard::filter_edit_profile_url( $penalis_wp_profile_url, 0 ), 'view=profile' ), 'edit_profile_url falls back to current user ID when user_id is 0.' );
$GLOBALS['penalis_test_is_admin'] = false;


