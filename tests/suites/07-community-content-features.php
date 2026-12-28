<?php
/**
 * #KalimatHariIni, default thumbnail, post reactions, legacy avatar migration, views, and TOC.
 *
 * @package Penalis_Platform
 */

/* -------------------------------------------------------------------------
 * #KalimatHariIni: pure policy, 24h expiry, 3x/24h quota, public feed, page
 * ---------------------------------------------------------------------- */

penalis_same(
	"Baris satu\nBaris dua",
	Penalis_Policy::normalize_daily_quote( "  <b>Baris   satu</b> \r\n\r\n   Baris\tdua  \n " ),
	'Daily quote normalization strips HTML, collapses spaces, and removes blank lines.'
);
penalis_assert(
	'' !== Penalis_Policy::validate_daily_quote( '   ' ),
	'Empty #KalimatHariIni is rejected.'
);
penalis_assert(
	'' !== Penalis_Policy::validate_daily_quote( "Satu\nDua\nTiga\nEmpat" ),
	'#KalimatHariIni with more than 3 lines is rejected.'
);
penalis_same(
	'',
	Penalis_Policy::validate_daily_quote( str_repeat( 'a', 200 ) ),
	'#KalimatHariIni at exactly 200 characters is accepted.'
);
penalis_assert(
	'' !== Penalis_Policy::validate_daily_quote( str_repeat( 'a', 201 ) ),
	'#KalimatHariIni above 200 characters is rejected.'
);
penalis_same(
	'newest',
	Penalis_Policy::normalize_daily_quotes_sort( 'invalid' ),
	'Unknown daily quotes sort falls back to newest.'
);

$penalis_q_now   = 1800000000;
$penalis_q_quota = Penalis_Policy::daily_quote_rate_state(
	array( $penalis_q_now - 90000, $penalis_q_now - 1000, $penalis_q_now - 500 ),
	$penalis_q_now
);
penalis_same( 2, $penalis_q_quota['used'], 'Timestamps older than 24 hours roll out of the quota window.' );
penalis_same( 1, $penalis_q_quota['remaining'], 'One publish slot remains when two occurred within 24 hours.' );
penalis_same( 0, $penalis_q_quota['reset_at'], 'Reset timestamp is zero while quota remains.' );

penalis_same(
	'Spam atau promosi tidak relevan',
	Penalis_Policy::normalize_daily_quote_removal_reason( "  <b>Spam</b>   atau\npromosi\ttidak relevan  " ),
	'Removal reason normalization strips HTML and collapses whitespace.'
);
penalis_assert(
	'' !== Penalis_Policy::validate_daily_quote_removal_reason( '   ' ),
	'Empty removal reason is rejected.'
);
penalis_same(
	'',
	Penalis_Policy::validate_daily_quote_removal_reason( str_repeat( 'a', Penalis_Policy::DAILY_QUOTE_REASON_MAX_LENGTH ) ),
	'Removal reason at max length is accepted.'
);
penalis_assert(
	'' !== Penalis_Policy::validate_daily_quote_removal_reason( str_repeat( 'a', Penalis_Policy::DAILY_QUOTE_REASON_MAX_LENGTH + 1 ) ),
	'Removal reason above max length is rejected.'
);
penalis_assert(
	count( Penalis_Policy::daily_quote_removal_presets() ) >= 3,
	'Quick-reason presets are provided for Senator moderation.'
);
penalis_same(
	'#KalimatHariIni dihapus',
	Penalis_Editorial_Policy::action_label( Penalis_Editorial_Policy::NOTIFICATION_QUOTE_REMOVED ),
	'quote_removed notification type has an Indonesian label.'
);
penalis_assert(
	! Penalis_Editorial_Policy::is_valid_action( Penalis_Editorial_Policy::NOTIFICATION_QUOTE_REMOVED ),
	'quote_removed stays outside the article workflow action list.'
);
penalis_assert(
	Penalis_Editorial_Policy::is_valid_notification_type( Penalis_Editorial_Policy::NOTIFICATION_QUOTE_REMOVED ),
	'quote_removed is accepted as a valid dashboard notification type.'
);
penalis_assert(
	! Penalis_Editorial_Policy::is_valid_notification(
		array(
			'id'         => 'n_bad_article',
			'type'       => Penalis_Editorial_Policy::ACTION_APPROVE,
			'article_id' => 0,
			'message'    => 'Harus ditolak',
			'created_at' => $penalis_q_now,
			'read_at'    => 0,
		)
	),
	'Editorial article notifications still require article_id > 0.'
);

// Setup active writers and a non-writer for #KalimatHariIni workflow tests.
$GLOBALS['penalis_test_users'][501]                = new WP_User( 501, array( Penalis_Roles::ROLE ) );
$GLOBALS['penalis_test_users'][501]->display_name  = 'Erland Ramdhani';
$GLOBALS['penalis_test_users'][501]->user_nicename = 'erland';
update_user_meta( 501, Penalis_Account_Status::META_STATUS, Penalis_Policy::STATUS_ACTIVE );
update_user_meta( 501, Penalis_Account_Status::META_ACCESS, '1' );

$GLOBALS['penalis_test_users'][502]                = new WP_User( 502, array( Penalis_Roles::ROLE ) );
$GLOBALS['penalis_test_users'][502]->display_name  = 'Nadia Aksara';
$GLOBALS['penalis_test_users'][502]->user_nicename = 'nadia';
update_user_meta( 502, Penalis_Account_Status::META_STATUS, Penalis_Policy::STATUS_ACTIVE );
update_user_meta( 502, Penalis_Account_Status::META_ACCESS, '1' );

$GLOBALS['penalis_test_users'][503]                = new WP_User( 503, array( 'subscriber' ) );
$GLOBALS['penalis_test_users'][503]->display_name  = 'Pending User';
update_user_meta( 503, Penalis_Account_Status::META_STATUS, Penalis_Policy::STATUS_PENDING_VERIFICATION );
update_user_meta( 503, Penalis_Account_Status::META_ACCESS, '0' );

$penalis_q_pending = Penalis_Daily_Quotes::publish( 503, 'Halo dunia', $penalis_q_now );
penalis_assert( is_wp_error( $penalis_q_pending ), 'Pending accounts cannot publish #KalimatHariIni.' );

$penalis_q_1 = Penalis_Daily_Quotes::publish( 501, 'Kita gak punya apa-apa selain semangat', $penalis_q_now );
penalis_assert( is_array( $penalis_q_1 ), 'Active writer can publish #KalimatHariIni.' );
penalis_same( 'Kita gak punya apa-apa selain semangat', $penalis_q_1['quote']['text'], 'Published quote text is stored.' );
penalis_same( $penalis_q_now + 86400, $penalis_q_1['quote']['expiresAt'], 'Published quote expires in exactly 24 hours.' );
penalis_same( 2, $penalis_q_1['quota']['remaining'], 'Publishing once leaves 2 remaining slots in 24 hours.' );
penalis_same( false, $penalis_q_1['canPublish'], 'Writer cannot publish a second quote while one is active.' );

$penalis_q_dup = Penalis_Daily_Quotes::publish( 501, 'Kalimat kedua tanpa hapus', $penalis_q_now + 10 );
penalis_assert( is_wp_error( $penalis_q_dup ), 'Publishing while a quote is still active returns an error.' );
penalis_same( 'penalis_quote_already_active', $penalis_q_dup->get_error_code(), 'Duplicate active quote uses penalis_quote_already_active code.' );

// Delete and publish 2nd & 3rd quotes within 24 hours; 4th must be rate-limited.
Penalis_Daily_Quotes::delete_for_user( 501, $penalis_q_now + 60 );
penalis_same( null, Penalis_Daily_Quotes::get_active_for_user( 501, $penalis_q_now + 60 ), 'Deleted quote disappears immediately.' );

$penalis_q_2 = Penalis_Daily_Quotes::publish( 501, 'Kalimat kedua hari ini', $penalis_q_now + 120 );
penalis_assert( is_array( $penalis_q_2 ), 'Writer can republish after deleting (2nd of 3).' );
penalis_same( 1, $penalis_q_2['quota']['remaining'], 'Second publish leaves 1 slot remaining.' );

Penalis_Daily_Quotes::delete_for_user( 501, $penalis_q_now + 180 );
$penalis_q_3 = Penalis_Daily_Quotes::publish( 501, 'Kalimat ketiga hari ini', $penalis_q_now + 240 );
penalis_assert( is_array( $penalis_q_3 ), 'Writer can publish 3rd quote within 24 hours.' );
penalis_same( 0, $penalis_q_3['quota']['remaining'], 'Third publish exhausts the 24-hour quota.' );
penalis_same( $penalis_q_now + 86400, $penalis_q_3['quota']['resetAt'], 'Reset time matches 24 hours after oldest publish in window.' );

Penalis_Daily_Quotes::delete_for_user( 501, $penalis_q_now + 300 );
$penalis_q_4 = Penalis_Daily_Quotes::publish( 501, 'Kalimat keempat harus ditolak', $penalis_q_now + 360 );
penalis_assert( is_wp_error( $penalis_q_4 ), 'Fourth publish within 24 hours is blocked.' );
penalis_same( 'penalis_quote_limit_reached', $penalis_q_4->get_error_code(), '4th publish returns penalis_quote_limit_reached.' );

// After 24 hours have passed since the first publish, one slot opens up again.
$penalis_q_after_24h = Penalis_Daily_Quotes::publish( 501, 'Kalimat esok hari', $penalis_q_now + 86401 );
penalis_assert( is_array( $penalis_q_after_24h ), 'Writer can publish again once oldest publish rolls past 24 hours.' );

// Second writer publishes later so newest/oldest sort and search can be verified.
Penalis_Daily_Quotes::publish( 502, 'Menulis adalah cara paling sunyi untuk bicara', $penalis_q_now + 86500 );

$penalis_feed_newest = Penalis_Daily_Quotes::query_quotes( array( 'sort' => 'newest' ), $penalis_q_now + 86600 );
penalis_same( 2, $penalis_feed_newest['total'], 'Public feed returns both active quotes.' );
penalis_same( 502, $penalis_feed_newest['items'][0]['authorId'], 'Newest sort puts latest quote first.' );

$penalis_feed_oldest = Penalis_Daily_Quotes::query_quotes( array( 'sort' => 'oldest' ), $penalis_q_now + 86600 );
penalis_same( 501, $penalis_feed_oldest['items'][0]['authorId'], 'Oldest sort puts earliest quote first.' );

$penalis_feed_search = Penalis_Daily_Quotes::query_quotes( array( 'search' => 'sunyi' ), $penalis_q_now + 86600 );
penalis_same( 1, $penalis_feed_search['total'], 'Search matches quote content.' );
penalis_same( 502, $penalis_feed_search['items'][0]['authorId'], 'Search returns the matching author.' );

// Editing an active quote preserves createdAt/expiresAt, does not bump feed position, and shares the 24h rate limit.
$penalis_edit_now = $penalis_q_now + 86700;
$penalis_q_edit_1 = Penalis_Daily_Quotes::update( 501, 'Kalimat esok hari (revisi 1)', $penalis_edit_now );
penalis_assert( is_array( $penalis_q_edit_1 ), 'Active writer can edit their active #KalimatHariIni.' );
penalis_same( 'Kalimat esok hari (revisi 1)', $penalis_q_edit_1['quote']['text'], 'Edited quote text is updated.' );
penalis_same( $penalis_q_now + 86401, $penalis_q_edit_1['quote']['createdAt'], 'Editing preserves original createdAt timestamp.' );
penalis_same( $penalis_q_now + 86401 + 86400, $penalis_q_edit_1['quote']['expiresAt'], 'Editing does not reset 24-hour expiresAt timer.' );
penalis_same( 1, $penalis_q_edit_1['quota']['remaining'], 'Editing consumes one slot from the rolling 24-hour limit.' );
penalis_same( true, $penalis_q_edit_1['canEdit'], 'canEdit stays true while rolling quota remains.' );

// Editing with identical normalized text is a no-op and does not burn quota.
$penalis_q_edit_noop = Penalis_Daily_Quotes::update( 501, '  Kalimat esok hari (revisi 1)  ', $penalis_edit_now + 5 );
penalis_assert( is_array( $penalis_q_edit_noop ), 'Unchanged edit succeeds as a no-op.' );
penalis_same( 1, $penalis_q_edit_noop['quota']['remaining'], 'Unchanged edit does not consume rolling 24-hour quota.' );

// Editing does not bump writer 501 above writer 502 in the newest feed.
$penalis_feed_after_edit = Penalis_Daily_Quotes::query_quotes( array( 'sort' => 'newest' ), $penalis_edit_now + 10 );
penalis_same( 502, $penalis_feed_after_edit['items'][0]['authorId'], 'Editing an older quote does not bump it above newer quotes in the public feed.' );
penalis_same( 'Kalimat esok hari (revisi 1)', $penalis_feed_after_edit['items'][1]['text'], 'Public feed serves the edited text immediately after cache invalidation.' );

// Consuming the final rolling slot via edit blocks further edits until reset.
$penalis_q_edit_2 = Penalis_Daily_Quotes::update( 501, 'Kalimat esok hari (revisi 2)', $penalis_edit_now + 20 );
penalis_assert( is_array( $penalis_q_edit_2 ), 'Second edit succeeds while quota remains.' );
penalis_same( 0, $penalis_q_edit_2['quota']['remaining'], 'Second edit exhausts the rolling 24-hour limit.' );
penalis_same( false, $penalis_q_edit_2['canEdit'], 'canEdit becomes false once rolling 24-hour limit is exhausted.' );

$penalis_q_edit_blocked = Penalis_Daily_Quotes::update( 501, 'Kalimat esok hari (revisi 3)', $penalis_edit_now + 30 );
penalis_assert( is_wp_error( $penalis_q_edit_blocked ), 'Edit beyond the 24-hour limit is blocked.' );
penalis_same( 'penalis_quote_limit_reached', $penalis_q_edit_blocked->get_error_code(), 'Blocked edit returns penalis_quote_limit_reached.' );

// Editing when no active quote exists returns 404.
$penalis_q_edit_missing = Penalis_Daily_Quotes::update( 502, 'Tidak ada yang aktif', $penalis_q_now + 86500 + 86400 );
penalis_assert( is_wp_error( $penalis_q_edit_missing ), 'Editing an expired quote returns an error.' );
penalis_same( 'penalis_quote_not_found', $penalis_q_edit_missing->get_error_code(), 'Editing without an active quote returns penalis_quote_not_found.' );

// Expiry hides both quotes automatically once 24 hours elapse.
$penalis_feed_expired = Penalis_Daily_Quotes::query_quotes( array(), $penalis_q_now + 86500 + 86400 );
penalis_same( 0, $penalis_feed_expired['total'], 'Expired quotes disappear automatically after 24 hours.' );

// Suspending an active writer immediately hides their active quote.
update_user_meta( 502, Penalis_Account_Status::META_STATUS, Penalis_Policy::STATUS_SUSPENDED );
update_user_meta( 502, Penalis_Account_Status::META_ACCESS, '0' );
penalis_same( null, Penalis_Daily_Quotes::get_active_for_user( 502, $penalis_q_now + 86600 ), 'Suspended writer quote is hidden immediately.' );

// Re-activate 502, clear old future-timestamp test quote, and check author archive data + Senator moderation delete.
update_user_meta( 502, Penalis_Account_Status::META_STATUS, Penalis_Policy::STATUS_ACTIVE );
update_user_meta( 502, Penalis_Account_Status::META_ACCESS, '1' );
Penalis_Daily_Quotes::delete_for_user( 502, time() );
Penalis_Daily_Quotes::publish( 502, 'Kutipan aktif di profil', time() );
$penalis_archive_profile = Penalis_Author_Archive::get_profile_data( $GLOBALS['penalis_test_users'][502] );
penalis_assert( is_array( $penalis_archive_profile['daily_quote'] ), 'Author archive profile includes active #KalimatHariIni.' );
penalis_same( 'Kutipan aktif di profil', $penalis_archive_profile['daily_quote']['text'], 'Author archive profile carries normalized quote text.' );

// Senator moderation delete requires a reason, deletes the quote, sends a dashboard-only notification (no email).
delete_user_meta( 502, Penalis_Editorial_Policy::META_NOTIFICATIONS );
$GLOBALS['penalis_test_mail'] = array();

$penalis_mod_no_reason = Penalis_Rest_Api::handle_moderate_delete_quote(
	new WP_REST_Request( 'DELETE', '/penalis/v1/quotes/502', array( 'user_id' => 502, 'reason' => '   ' ) )
);
penalis_assert( is_wp_error( $penalis_mod_no_reason ), 'Senator moderation delete refuses empty reason.' );
penalis_same( 'penalis_validation_error', $penalis_mod_no_reason->get_error_code(), 'Empty reason returns penalis_validation_error.' );
penalis_assert( is_array( Penalis_Daily_Quotes::get_active_for_user( 502 ) ), 'Quote stays active when takedown reason is missing.' );
penalis_same( 0, count( Penalis_Editorial_Notifications::get_for_user( 502 ) ), 'No notification is recorded when moderation delete fails.' );

$penalis_mod_delete = Penalis_Rest_Api::handle_moderate_delete_quote(
	new WP_REST_Request(
		'DELETE',
		'/penalis/v1/quotes/502',
		array(
			'user_id' => 502,
			'reason'  => '  Spam atau promosi   tidak relevan  ',
		)
	)
);
penalis_same( true, $penalis_mod_delete->get_data()['deleted'], 'Senator moderation delete succeeds with a valid reason.' );
penalis_same( 'Spam atau promosi tidak relevan', $penalis_mod_delete->get_data()['reason'], 'Moderation delete returns the normalized reason.' );
penalis_same( null, Penalis_Daily_Quotes::get_active_for_user( 502 ), 'Moderated quote is removed.' );
penalis_same( 0, count( $GLOBALS['penalis_test_mail'] ), 'Quote moderation takedown sends no email.' );

$penalis_q_notifs = Penalis_Editorial_Notifications::get_for_user( 502 );
penalis_same( 1, count( $penalis_q_notifs ), 'Writer receives one dashboard notification after Senator takedown.' );
penalis_same( Penalis_Editorial_Policy::NOTIFICATION_QUOTE_REMOVED, $penalis_q_notifs[0]['type'], 'Notification type is quote_removed.' );
penalis_same( '#KalimatHariIni dihapus', $penalis_q_notifs[0]['typeLabel'], 'Notification type label is Indonesian.' );
penalis_same( 0, $penalis_q_notifs[0]['articleId'], 'Quote takedown notification has articleId 0.' );
penalis_same( '#KalimatHariIni', $penalis_q_notifs[0]['articleTitle'], 'Quote takedown notification uses #KalimatHariIni title.' );
penalis_same( 'overview', $penalis_q_notifs[0]['targetView'], 'Quote takedown notification targets overview.' );
penalis_same(
	'Kalimat kamu telah dihapus oleh Senator. Alasan: Spam atau promosi tidak relevan',
	$penalis_q_notifs[0]['message'],
	'Quote takedown notification carries the exact general message with reason.'
);
penalis_same( 1, Penalis_Editorial_Notifications::count_unread( 502 ), 'Quote takedown notification increments unread count.' );
Penalis_Editorial_Notifications::mark_read( 502, $penalis_q_notifs[0]['id'] );

// #KalimatHariIni Reactions (Facebook-style 6 reactions + popular sort + lifecycle reset).
penalis_same(
	array( 'like', 'love', 'haha', 'wow', 'sad', 'angry' ),
	Penalis_Daily_Quote_Reactions::types(),
	'Quote reactions expose all 6 Facebook-style reaction slugs in canonical order.'
);
penalis_same( 'love', Penalis_Daily_Quote_Reactions::normalize_type( ' LOVE ' ), 'Quote reaction type normalizes case and whitespace.' );
penalis_same( '', Penalis_Daily_Quote_Reactions::normalize_type( 'clap' ), 'Unsupported quote reaction type normalizes to empty string.' );

$penalis_qr_t1 = Penalis_Daily_Quote_Reactions::compute_transition( '', 'love' );
penalis_same( 'love', $penalis_qr_t1['next'], 'Fresh quote reaction activates requested type.' );
penalis_same( array( 'love' => 1 ), $penalis_qr_t1['deltas'], 'Fresh quote reaction increments requested type by 1.' );

$penalis_qr_t2 = Penalis_Daily_Quote_Reactions::compute_transition( 'love', 'haha' );
penalis_same( 'haha', $penalis_qr_t2['next'], 'Switching quote reaction updates active type.' );
penalis_same(
	array(
		'love' => -1,
		'haha' => 1,
	),
	$penalis_qr_t2['deltas'],
	'Switching quote reaction decrements previous type and increments new type.'
);

$penalis_qr_t3 = Penalis_Daily_Quote_Reactions::compute_transition( 'haha', 'haha' );
penalis_same( '', $penalis_qr_t3['next'], 'Clicking active quote reaction undoes it.' );
penalis_same( array( 'haha' => -1 ), $penalis_qr_t3['deltas'], 'Undoing quote reaction decrements active type by 1.' );

penalis_same(
	'wow',
	Penalis_Daily_Quote_Reactions::read_cookie_reaction( 501, 1700000000, array( 'penalis_qreact_501' => '1700000000:wow' ) ),
	'Quote reaction cookie matches active quote created_at.'
);
penalis_same(
	'',
	Penalis_Daily_Quote_Reactions::read_cookie_reaction( 501, 1700000100, array( 'penalis_qreact_501' => '1700000000:wow' ) ),
	'Quote reaction cookie from an earlier quote is ignored.'
);
penalis_same(
	'',
	Penalis_Daily_Quote_Reactions::read_cookie_reaction( 501, 1700000000, array( 'penalis_qreact_501' => '1700000000:none' ) ),
	'Quote reaction cookie with none marker resolves to empty string.'
);

// Publish fresh quotes for 501 and 502 and verify reaction counters, writer state, popular sort, and reset on delete.
$penalis_qr_now = time();
delete_user_meta( 501, Penalis_Daily_Quotes::META_PUBLISH_LOG );
delete_user_meta( 502, Penalis_Daily_Quotes::META_PUBLISH_LOG );
Penalis_Daily_Quotes::delete_for_user( 501, $penalis_qr_now );
Penalis_Daily_Quotes::delete_for_user( 502, $penalis_qr_now );
Penalis_Daily_Quotes::publish( 501, 'Kalimat pertama untuk reaksi', $penalis_qr_now - 120 );
Penalis_Daily_Quotes::publish( 502, 'Kalimat kedua lebih baru', $penalis_qr_now - 60 );

$penalis_qr_invalid = Penalis_Daily_Quote_Reactions::apply_reaction( 501, 'unknown', '', $penalis_qr_now );
penalis_assert( is_wp_error( $penalis_qr_invalid ) && 'penalis_invalid_reaction' === $penalis_qr_invalid->get_error_code(), 'Invalid quote reaction type is rejected.' );

$penalis_qr_missing = Penalis_Daily_Quote_Reactions::apply_reaction( 503, 'like', '', $penalis_qr_now );
penalis_assert( is_wp_error( $penalis_qr_missing ) && 'penalis_quote_not_found' === $penalis_qr_missing->get_error_code(), 'Reacting to an inactive/missing quote returns 404.' );

$penalis_qr_a = Penalis_Daily_Quote_Reactions::apply_reaction( 501, 'love', '', $penalis_qr_now );
penalis_same( 1, $penalis_qr_a['counts']['love'], 'Applying love increments love count.' );
penalis_same( 1, $penalis_qr_a['total'], 'Total quote reactions updates to 1.' );
penalis_same( 'love', $penalis_qr_a['userReaction'], 'Returned userReaction reflects applied reaction.' );

$penalis_qr_b = Penalis_Daily_Quote_Reactions::apply_reaction( 501, 'haha', '', $penalis_qr_now );
penalis_same( 1, $penalis_qr_b['counts']['haha'], 'Second visitor reaction increments haha count.' );
penalis_same( 2, $penalis_qr_b['total'], 'Total quote reactions updates to 2.' );

$penalis_qr_switch = Penalis_Daily_Quote_Reactions::apply_reaction( 501, 'sad', 'haha', $penalis_qr_now );
penalis_same( 0, $penalis_qr_switch['counts']['haha'], 'Switching reaction decrements previous haha count.' );
penalis_same( 1, $penalis_qr_switch['counts']['sad'], 'Switching reaction increments new sad count.' );
penalis_same( 2, $penalis_qr_switch['total'], 'Total remains 2 after switching.' );

$penalis_qr_undo = Penalis_Daily_Quote_Reactions::apply_reaction( 501, 'sad', 'sad', $penalis_qr_now );
penalis_same( 0, $penalis_qr_undo['counts']['sad'], 'Undoing sad decrements sad count to 0.' );
penalis_same( 1, $penalis_qr_undo['total'], 'Total decrements to 1 after undo.' );
penalis_same( '', $penalis_qr_undo['userReaction'], 'Undo clears userReaction.' );

$penalis_qr_c = Penalis_Daily_Quote_Reactions::apply_reaction( 501, 'angry', '', $penalis_qr_now );
penalis_same( 2, $penalis_qr_c['total'], 'Author 501 now has 2 total reactions.' );
Penalis_Daily_Quote_Reactions::apply_reaction( 502, 'like', '', $penalis_qr_now );

$penalis_writer_state_qr = Penalis_Daily_Quotes::get_writer_state( 501, $penalis_qr_now );
penalis_same( 2, $penalis_writer_state_qr['quote']['reactions']['total'], 'Writer dashboard quote state includes total reactions.' );
penalis_same( 1, $penalis_writer_state_qr['quote']['reactions']['counts']['love'], 'Writer dashboard quote state includes per-type reaction counts.' );

$penalis_feed_popular = Penalis_Daily_Quotes::query_quotes( array( 'sort' => 'popular' ), $penalis_qr_now );
penalis_same( 501, $penalis_feed_popular['items'][0]['authorId'], 'Popular sort places quote with more reactions first even when older.' );
penalis_same( 502, $penalis_feed_popular['items'][1]['authorId'], 'Popular sort places quote with fewer reactions second.' );
penalis_same( 2, $penalis_feed_popular['items'][0]['reactions']['total'], 'Feed item exposes reactions total.' );

$penalis_qr_rest = Penalis_Daily_Quote_Reactions::handle_post_reaction(
	new WP_REST_Request(
		'POST',
		'/penalis/v1/quotes/502/reaction',
		array(
			'user_id' => 502,
			'type'    => 'wow',
		)
	)
);
penalis_assert( $penalis_qr_rest instanceof WP_REST_Response, 'Quote reaction REST handler returns WP_REST_Response.' );
penalis_same( 2, $penalis_qr_rest->get_data()['reactions']['total'], 'REST quote reaction increments total to 2.' );
penalis_same( 'wow', $penalis_qr_rest->get_data()['userReaction'], 'REST quote reaction returns applied userReaction.' );
penalis_same( 'no-store, private', $penalis_qr_rest->get_headers()['Cache-Control'] ?? '', 'REST quote reaction emits Cache-Control: no-store, private.' );

Penalis_Daily_Quotes::delete_for_user( 502, $penalis_qr_now );
penalis_same( '', get_user_meta( 502, Penalis_Daily_Quote_Reactions::META_REACTIONS, true ), 'Deleting a quote clears its stored reactions meta.' );

// Server-rendered cache-safe hybrid controls for author archive & homepage strip.
Penalis_Daily_Quote_Reactions::reset_state();
$penalis_qr_active_501 = Penalis_Daily_Quotes::get_active_for_user( 501, $penalis_qr_now );
$penalis_qr_html       = Penalis_Daily_Quote_Reactions::render_controls(
	501,
	(int) $penalis_qr_active_501['createdAt'],
	array(
		'author_name' => 'Penulis Uji',
		'variant'     => 'compact',
	)
);
penalis_assert( false !== strpos( $penalis_qr_html, 'data-penalis-quote-reactions' ), 'render_controls outputs mount attribute.' );
penalis_assert( false !== strpos( $penalis_qr_html, 'penalis-qr--compact' ), 'render_controls supports compact variant class.' );
penalis_assert( false !== strpos( $penalis_qr_html, 'data-qr-type="love"' ), 'render_controls renders active reaction pills from stored counts.' );
penalis_assert( false !== strpos( $penalis_qr_html, 'data-qr-option="angry"' ), 'render_controls renders all 6 picker options.' );
penalis_assert( false === strpos( $penalis_qr_html, 'aria-pressed="true"' ), 'render_controls omits per-visitor active state so full-page caches stay safe.' );
penalis_same( '', Penalis_Daily_Quote_Reactions::render_controls( 0, 0 ), 'render_controls returns empty string for invalid inputs.' );
penalis_same( 0, Penalis_Editorial_Notifications::count_unread( 502 ), 'Quote takedown notification can be marked read.' );

// Attempting to moderate an already-removed quote returns 404 without adding a duplicate notification.
$penalis_mod_again = Penalis_Rest_Api::handle_moderate_delete_quote(
	new WP_REST_Request(
		'DELETE',
		'/penalis/v1/quotes/502',
		array(
			'user_id' => 502,
			'reason'  => 'Spam atau promosi tidak relevan',
		)
	)
);
penalis_assert( is_wp_error( $penalis_mod_again ), 'Moderating an already-deleted quote returns WP_Error.' );
penalis_same( 'penalis_quote_not_found', $penalis_mod_again->get_error_code(), 'Missing active quote returns penalis_quote_not_found.' );
penalis_same( 1, count( Penalis_Editorial_Notifications::get_for_user( 502 ) ), 'Failed duplicate moderation does not append another notification.' );

// Self-deletion never creates a takedown notification.
delete_user_meta( 501, Penalis_Editorial_Policy::META_NOTIFICATIONS );

// Layer 4 (rest_pre_dispatch) allows active writers to publish and delete their own quote,
// while still refusing cross-writer moderation routes and pending accounts.
$GLOBALS['penalis_test_current_user'] = 501;
penalis_same(
	null,
	Penalis_Access_Control::guard_rest_request( null, null, new WP_REST_Request( 'POST', '/penalis/v1/quotes' ) ),
	'Active writer is allowed through rest_pre_dispatch for POST /penalis/v1/quotes.'
);
penalis_same(
	null,
	Penalis_Access_Control::guard_rest_request( null, null, new WP_REST_Request( 'DELETE', '/penalis/v1/quotes/me' ) ),
	'Active writer is allowed through rest_pre_dispatch for DELETE /penalis/v1/quotes/me.'
);
$penalis_guard_cross_delete = Penalis_Access_Control::guard_rest_request( null, null, new WP_REST_Request( 'DELETE', '/penalis/v1/quotes/502' ) );
penalis_assert( is_wp_error( $penalis_guard_cross_delete ), 'Active writer is blocked at rest_pre_dispatch from DELETE /penalis/v1/quotes/{user_id}.' );
penalis_same( 'penalis_rest_forbidden', $penalis_guard_cross_delete->get_error_code(), 'Cross-writer quote delete fails with penalis_rest_forbidden.' );

$GLOBALS['penalis_test_current_user'] = 503;
$penalis_guard_pending_quote          = Penalis_Access_Control::guard_rest_request( null, null, new WP_REST_Request( 'POST', '/penalis/v1/quotes' ) );
penalis_assert( is_wp_error( $penalis_guard_pending_quote ), 'Pending user is blocked at rest_pre_dispatch from POST /penalis/v1/quotes.' );
penalis_same( 'penalis_account_inactive', $penalis_guard_pending_quote->get_error_code(), 'Pending user quote publish fails with penalis_account_inactive.' );

// Activator creates `/kalimat-hari-ini/` page and is idempotent.
delete_option( Penalis_Daily_Quotes::OPTION_PAGE_ID );
delete_option( Penalis_Daily_Quotes::OPTION_PAGE_OWNED );
$penalis_quotes_page_1 = Penalis_Activator::ensure_daily_quotes_page();
penalis_assert( $penalis_quotes_page_1 > 0, 'Activator creates the /kalimat-hari-ini/ page.' );
penalis_same( 'kalimat-hari-ini', get_post( $penalis_quotes_page_1 )->post_name, 'Created page uses slug kalimat-hari-ini.' );
penalis_same( '[penalis_kalimat_hari_ini]', get_post( $penalis_quotes_page_1 )->post_content, 'Created page contains the #KalimatHariIni shortcode.' );
penalis_same( $penalis_quotes_page_1, Penalis_Activator::ensure_daily_quotes_page(), 'ensure_daily_quotes_page() is idempotent.' );

// wp-admin moderation screen registration and screen detection.
penalis_assert(
	Penalis_Admin::is_penalis_screen( 'penalis_page_' . Penalis_Daily_Quotes_Admin::PAGE_SLUG ),
	'Penalis_Admin::is_penalis_screen() recognizes the Kalimat Hari Ini submenu.'
);
penalis_assert(
	false !== strpos( Penalis_Daily_Quotes_Admin::page_url( array( 's' => 'semangat' ) ), 'page=penalis-quotes' ),
	'Penalis_Daily_Quotes_Admin::page_url() builds the wp-admin moderation URL.'
);
penalis_same(
	1,
	Penalis_Daily_Quotes_Admin::active_count(),
	'active_count() reports 1 when one writer has an active quote.'
);
Penalis_Daily_Quotes::delete_for_user( 501 );
penalis_same(
	0,
	Penalis_Daily_Quotes_Admin::active_count(),
	'active_count() drops to 0 after the remaining active quote is deleted.'
);
penalis_same(
	0,
	count( Penalis_Editorial_Notifications::get_for_user( 501 ) ),
	'Self-deleting a quote does not trigger a takedown notification.'
);

$penalis_brand = Penalis_Dashboard::brand_assets();
penalis_assert(
	false !== strpos( $penalis_brand['logoUrl'], 'assets/images/logo.png' ),
	'brand_assets() exposes the bundled Penalis wordmark logo.'
);
penalis_assert(
	false !== strpos( $penalis_brand['iconUrl'], 'assets/images/icon.png' ),
	'brand_assets() exposes the bundled Penalis square icon.'
);
penalis_assert(
	is_readable( PENALIS_PLATFORM_DIR . 'assets/images/logo.png' ) && is_readable( PENALIS_PLATFORM_DIR . 'assets/images/icon.png' ),
	'Bundled logo.png and icon.png exist inside assets/images/.'
);

// Article share card: clean excerpt spacing, payload, shortcode, and auto-append deduplication.
Penalis_Article_Share::reset_state();
$penalis_poem_post                = new WP_Post();
$penalis_poem_post->ID            = 710;
$penalis_poem_post->post_author   = 501;
$penalis_poem_post->post_type     = 'post';
$penalis_poem_post->post_status   = 'publish';
$penalis_poem_post->post_title    = 'Wayang Topeng';
$penalis_poem_post->post_excerpt  = '';
$penalis_poem_post->post_content  = '<p>Sejatinya setiap masa<br>Adalah<br/>Bermain peran</p><p>Berbagi peran</p>';
$penalis_poem_post->post_date_gmt = '2026-05-22 08:00:00';
$GLOBALS['penalis_test_posts'][710] = $penalis_poem_post;

penalis_same(
	'Sejatinya setiap masa Adalah Bermain peran Berbagi peran',
	Penalis_Article_Share::clean_excerpt( $penalis_poem_post, 20 ),
	'clean_excerpt() inserts spaces at <br> and </p> boundaries so poetry lines do not glue together.'
);

$GLOBALS['penalis_test_thumbnail_urls'][710] = 'https://media.penalis.com/wp-content/uploads/2026/05/wayang.jpg';
$penalis_article_payload                     = Penalis_Article_Share::build_article_payload( $penalis_poem_post );
$penalis_article_summary                     = Penalis_Rest_Serializers::prepare_article_summary( $penalis_poem_post );
unset( $GLOBALS['penalis_test_thumbnail_urls'][710] );
penalis_same( 'Wayang Topeng', $penalis_article_payload['title'], 'build_article_payload() returns decoded article title.' );
penalis_same( 'Erland Ramdhani', $penalis_article_payload['displayName'], 'build_article_payload() includes author display name.' );
penalis_same( 'erland', $penalis_article_payload['username'], 'build_article_payload() includes author username.' );
penalis_same( '22/05/2026', $penalis_article_payload['publishedLabel'], 'build_article_payload() formats publishedLabel as dd/mm/yyyy.' );
penalis_same(
	'https://media.penalis.com/wp-content/uploads/2026/05/wayang.jpg',
	$penalis_article_payload['coverUrl'],
	'build_article_payload() preserves offloaded cross-origin R2 cover URLs instead of rewriting to home_url().'
);
penalis_same(
	'https://media.penalis.com/wp-content/uploads/2026/05/wayang.jpg',
	$penalis_article_summary['coverUrl'],
	'prepare_article_summary() preserves offloaded cross-origin R2 cover URLs instead of rewriting to home_url().'
);

$penalis_embed_first  = Penalis_Article_Share::render_embedded_payload( $penalis_poem_post );
$penalis_embed_second = Penalis_Article_Share::render_embedded_payload( $penalis_poem_post );
penalis_assert( false !== strpos( $penalis_embed_first, 'data-penalis-article-card="710"' ), 'render_embedded_payload() outputs JSON script tag for article.' );
penalis_same( '', $penalis_embed_second, 'render_embedded_payload() emits at most once per post per request.' );

Penalis_Article_Share::reset_state();
$penalis_shortcode_html = Penalis_Article_Share::render_shortcode( array( 'id' => 710 ) );
penalis_assert( false !== strpos( $penalis_shortcode_html, 'data-penalis-open-card="article"' ), '[penalis_share_article] renders share trigger button for published posts.' );
penalis_assert( false !== strpos( $penalis_shortcode_html, 'data-penalis-article-id="710"' ), '[penalis_share_article] tags button with post ID.' );

$penalis_draft_post              = new WP_Post();
$penalis_draft_post->ID          = 711;
$penalis_draft_post->post_author = 501;
$penalis_draft_post->post_type   = 'post';
$penalis_draft_post->post_status = 'draft';
$penalis_draft_post->post_title  = 'Draft Rahasia';
$GLOBALS['penalis_test_posts'][711] = $penalis_draft_post;
penalis_same(
	'',
	Penalis_Article_Share::render_shortcode( array( 'id' => 711 ) ),
	'[penalis_share_article] renders nothing for unpublished drafts.'
);

// Auto-append on single posts skips when shortcode was already rendered for the same post.
$GLOBALS['penalis_test_is_singular']     = 'post';
$GLOBALS['penalis_test_in_the_loop']     = true;
$GLOBALS['penalis_test_is_main_query']   = true;
$GLOBALS['penalis_test_is_feed']         = false;
$GLOBALS['penalis_test_current_post_id'] = 710;
$GLOBALS['post']                         = $penalis_poem_post;

penalis_same(
	'<p>Isi puisi</p>',
	Penalis_Article_Share::append_single_post_bar( '<p>Isi puisi</p>' ),
	'append_single_post_bar() skips auto-bar when [penalis_share_article] already rendered on the post.'
);

Penalis_Article_Share::reset_state();
$penalis_auto_bar_html = Penalis_Article_Share::append_single_post_bar( '<p>Isi puisi</p>' );
penalis_assert( false !== strpos( $penalis_auto_bar_html, 'penalis-article-share-bar' ), 'append_single_post_bar() appends share bar on single published posts when shortcode is absent.' );
penalis_assert( false !== strpos( $penalis_auto_bar_html, 'data-penalis-article-card="710"' ), 'append_single_post_bar() embeds JSON payload once.' );

// Theme below-article hook renders cleanly and never duplicates after the_content bar.
ob_start();
Penalis_Article_Share::render_below_article_hook();
$penalis_dup_below = ob_get_clean();
penalis_same( '', $penalis_dup_below, 'render_below_article_hook() does not render a duplicate bar on the same post.' );

Penalis_Article_Share::reset_state();
ob_start();
Penalis_Article_Share::render_below_article_hook();
$penalis_below_html = ob_get_clean();
penalis_assert( false !== strpos( $penalis_below_html, 'penalis-article-share-bar' ), 'render_below_article_hook() renders share bar below content/tags on Penalis Theme.' );

$penalis_article_share_src = (string) file_get_contents( ( new ReflectionClass( Penalis_Article_Share::class ) )->getFileName() );
penalis_assert(
	false !== strpos( $penalis_article_share_src, "add_action( 'penalis_after_article_content'" )
	&& false !== strpos( $penalis_article_share_src, "defined( 'PENALIS_THEME_VERSION' )" )
	&& false === strpos( $penalis_article_share_src, 'th90_article_elements_below' ),
	'Penalis_Article_Share registers penalis_after_article_content hook, defers the_content auto-bar on Penalis Theme, and removes legacy Atlas hooks.'
);
penalis_assert(
	! method_exists( 'Penalis_Authors', 'render_profile_verified_badge' ),
	'Penalis_Authors no longer carries legacy Atlas/Elementor wp_footer badge injection.'
);

// Reader text-selection quote boundaries bracket single-post content once and embed JSON payload idempotently.
Penalis_Article_Share::reset_state();
$penalis_bounded_html = Penalis_Article_Share::mark_selection_quote_boundaries( '<p>Isi puisi yang indah sekali</p>' );
penalis_assert( false !== strpos( $penalis_bounded_html, 'data-penalis-quote-start="710"' ), 'mark_selection_quote_boundaries() prepends start boundary marker on published single posts.' );
penalis_assert( false !== strpos( $penalis_bounded_html, 'data-penalis-quote-end="710"' ), 'mark_selection_quote_boundaries() appends end boundary marker on published single posts.' );
penalis_assert( false !== strpos( $penalis_bounded_html, 'data-penalis-article-card="710"' ), 'mark_selection_quote_boundaries() embeds article JSON payload for selection-share cards.' );
penalis_same(
	'<p>Ulangi</p>',
	Penalis_Article_Share::mark_selection_quote_boundaries( '<p>Ulangi</p>' ),
	'mark_selection_quote_boundaries() does not mark the same post twice.'
);

// Disabling selection quote share via config omits boundary markers cleanly.
Penalis_Article_Share::reset_state();
update_option( Penalis_Config::OPTION_ARTICLE_DISPLAY, array( 'enable_selection_quote_share' => false ), false );
penalis_same(
	'<p>Tanpa marker</p>',
	Penalis_Article_Share::mark_selection_quote_boundaries( '<p>Tanpa marker</p>' ),
	'mark_selection_quote_boundaries() returns content untouched when selection quote sharing is disabled.'
);
delete_option( Penalis_Config::OPTION_ARTICLE_DISPLAY );

unset(
	$GLOBALS['penalis_test_is_singular'],
	$GLOBALS['penalis_test_in_the_loop'],
	$GLOBALS['penalis_test_is_main_query'],
	$GLOBALS['penalis_test_is_feed'],
	$GLOBALS['penalis_test_current_post_id'],
	$GLOBALS['post']
);

/* -------------------------------------------------------------------------
 * Default featured image provider (Penalis_Default_Thumbnail)
 * ---------------------------------------------------------------------- */

delete_option( Penalis_Default_Thumbnail::OPTION_ID );
$GLOBALS['penalis_test_is_admin'] = false;

$penalis_dfi_img                 = new WP_Post();
$penalis_dfi_img->ID             = 980;
$penalis_dfi_img->post_author    = 1;
$penalis_dfi_img->post_type      = 'attachment';
$penalis_dfi_img->post_status    = 'inherit';
$penalis_dfi_img->post_mime_type = 'image/jpeg';
$GLOBALS['penalis_test_posts'][980] = $penalis_dfi_img;

$penalis_dfi_pdf                 = new WP_Post();
$penalis_dfi_pdf->ID             = 981;
$penalis_dfi_pdf->post_author    = 1;
$penalis_dfi_pdf->post_type      = 'attachment';
$penalis_dfi_pdf->post_status    = 'inherit';
$penalis_dfi_pdf->post_mime_type = 'application/pdf';
$GLOBALS['penalis_test_posts'][981] = $penalis_dfi_pdf;

$penalis_dfi_pub_no_thumb              = new WP_Post();
$penalis_dfi_pub_no_thumb->ID          = 982;
$penalis_dfi_pub_no_thumb->post_author = 501;
$penalis_dfi_pub_no_thumb->post_type   = 'post';
$penalis_dfi_pub_no_thumb->post_status = 'publish';
$GLOBALS['penalis_test_posts'][982]    = $penalis_dfi_pub_no_thumb;

$penalis_dfi_pub_with_thumb              = new WP_Post();
$penalis_dfi_pub_with_thumb->ID          = 983;
$penalis_dfi_pub_with_thumb->post_author = 501;
$penalis_dfi_pub_with_thumb->post_type   = 'post';
$penalis_dfi_pub_with_thumb->post_status = 'publish';
$penalis_dfi_pub_with_thumb->meta        = array( '_thumbnail_id' => array( '777' ) );
$GLOBALS['penalis_test_posts'][983]      = $penalis_dfi_pub_with_thumb;

$penalis_dfi_draft              = new WP_Post();
$penalis_dfi_draft->ID          = 984;
$penalis_dfi_draft->post_author = 501;
$penalis_dfi_draft->post_type   = 'post';
$penalis_dfi_draft->post_status = 'draft';
$GLOBALS['penalis_test_posts'][984] = $penalis_dfi_draft;

$penalis_dfi_pending              = new WP_Post();
$penalis_dfi_pending->ID          = 985;
$penalis_dfi_pending->post_author = 501;
$penalis_dfi_pending->post_type   = 'post';
$penalis_dfi_pending->post_status = 'pending';
$GLOBALS['penalis_test_posts'][985] = $penalis_dfi_pending;

$penalis_dfi_page              = new WP_Post();
$penalis_dfi_page->ID          = 986;
$penalis_dfi_page->post_author = 1;
$penalis_dfi_page->post_type   = 'page';
$penalis_dfi_page->post_status = 'publish';
$GLOBALS['penalis_test_posts'][986] = $penalis_dfi_page;

// When unset, provider returns 0 and leaves filters untouched.
penalis_same( 0, Penalis_Default_Thumbnail::get_id(), 'Default featured image ID is 0 when option is unset.' );
penalis_same( 0, Penalis_Default_Thumbnail::filter_post_thumbnail_id( 0, $penalis_dfi_pub_no_thumb ), 'filter_post_thumbnail_id() returns 0 when no default image is configured.' );
penalis_same( null, Penalis_Default_Thumbnail::filter_post_metadata( null, 982, '_thumbnail_id', true ), 'filter_post_metadata() returns null when no default image is configured.' );

// Non-image or missing attachment resolves safely to 0 while preserving configured ID for settings warning.
update_option( Penalis_Default_Thumbnail::OPTION_ID, 981 );
penalis_same( 981, Penalis_Default_Thumbnail::get_configured_id(), 'get_configured_id() reports the stored option ID.' );
penalis_same( 0, Penalis_Default_Thumbnail::get_id(), 'get_id() ignores non-image attachments.' );

update_option( Penalis_Default_Thumbnail::OPTION_ID, 999999 );
penalis_same( 0, Penalis_Default_Thumbnail::get_id(), 'get_id() ignores deleted or nonexistent attachment IDs.' );

// Valid image configured: applies strictly to published `post` records without explicit thumbnail.
update_option( Penalis_Default_Thumbnail::OPTION_ID, 980 );
penalis_same( 980, Penalis_Default_Thumbnail::get_id(), 'get_id() returns the configured image attachment ID.' );

penalis_same( 980, Penalis_Default_Thumbnail::filter_post_thumbnail_id( 0, $penalis_dfi_pub_no_thumb ), 'Published post without thumbnail receives default featured image ID.' );
penalis_same( array( '980' ), Penalis_Default_Thumbnail::filter_post_metadata( null, 982, '_thumbnail_id', true ), 'filter_post_metadata() returns single-element array for published post without thumbnail.' );
penalis_same( null, Penalis_Default_Thumbnail::filter_post_metadata( null, 982, '_other_meta', true ), 'filter_post_metadata() ignores non-_thumbnail_id meta keys.' );
penalis_same( array( '555' ), Penalis_Default_Thumbnail::filter_post_metadata( array( '555' ), 982, '_thumbnail_id', true ), 'filter_post_metadata() respects existing non-null short-circuit values.' );

// Published post with an explicit thumbnail keeps its own thumbnail.
penalis_same( 777, Penalis_Default_Thumbnail::filter_post_thumbnail_id( 777, $penalis_dfi_pub_with_thumb ), 'Published post with explicit thumbnail keeps its own ID.' );
penalis_same( null, Penalis_Default_Thumbnail::filter_post_metadata( null, 983, '_thumbnail_id', true ), 'filter_post_metadata() does not override an explicit _thumbnail_id.' );

// Drafts, pending reviews, and pages NEVER receive the fallback.
penalis_same( 0, Penalis_Default_Thumbnail::filter_post_thumbnail_id( 0, $penalis_dfi_draft ), 'Draft posts never receive the default featured image.' );
penalis_same( null, Penalis_Default_Thumbnail::filter_post_metadata( null, 984, '_thumbnail_id', true ), 'filter_post_metadata() never injects fallback into draft posts.' );
penalis_same( 0, Penalis_Default_Thumbnail::filter_post_thumbnail_id( 0, $penalis_dfi_pending ), 'Pending review posts never receive the default featured image.' );
penalis_same( null, Penalis_Default_Thumbnail::filter_post_metadata( null, 985, '_thumbnail_id', true ), 'filter_post_metadata() never injects fallback into pending posts.' );
penalis_same( 0, Penalis_Default_Thumbnail::filter_post_thumbnail_id( 0, $penalis_dfi_page ), 'Published pages never receive the post-only default featured image.' );
penalis_same( null, Penalis_Default_Thumbnail::filter_post_metadata( null, 986, '_thumbnail_id', true ), 'filter_post_metadata() skips page post type.' );

// Non-AJAX wp-admin screens see the real DB state.
$GLOBALS['penalis_test_is_admin'] = true;
penalis_same( 0, Penalis_Default_Thumbnail::filter_post_thumbnail_id( 0, $penalis_dfi_pub_no_thumb ), 'Non-AJAX wp-admin screens do not receive the fallback thumbnail.' );
penalis_same( null, Penalis_Default_Thumbnail::filter_post_metadata( null, 982, '_thumbnail_id', true ), 'filter_post_metadata() skips non-AJAX wp-admin screens.' );
$GLOBALS['penalis_test_is_admin'] = false;

// Media usage inspection protects the configured default featured image from deletion.
$penalis_dfi_usage = Penalis_Media_Usage::inspect( 980 );
penalis_same( true, $penalis_dfi_usage['inUse'], 'Penalis_Media_Usage::inspect() marks the default featured image as in use.' );
penalis_same( false, $penalis_dfi_usage['canDelete'], 'Penalis_Media_Usage::inspect() blocks deleting the default featured image.' );
penalis_assert( false !== strpos( $penalis_dfi_usage['reason'], 'thumbnail bawaan' ), 'Penalis_Media_Usage::inspect() explains that the image is used as default thumbnail.' );

$penalis_dfi_batch = Penalis_Media_Usage::summarize_for_user( array( 980 ), 501 );
penalis_same( true, $penalis_dfi_batch[980]['inUse'], 'Penalis_Media_Usage::summarize_for_user() marks the default featured image as in use.' );
penalis_same( false, $penalis_dfi_batch[980]['canDelete'], 'Penalis_Media_Usage::summarize_for_user() blocks deleting the default featured image.' );

delete_option( Penalis_Default_Thumbnail::OPTION_ID );
unset( $GLOBALS['penalis_test_is_admin'] );

/* -------------------------------------------------------------------------
 * Post reactions (Penalis_Reactions) & legacy PLD compatibility
 * ---------------------------------------------------------------------- */

Penalis_Reactions::reset_state();

$penalis_react_post              = new WP_Post();
$penalis_react_post->ID          = 990;
$penalis_react_post->post_author = 501;
$penalis_react_post->post_type   = 'post';
$penalis_react_post->post_status = 'publish';
$penalis_react_post->post_title  = 'Senja di Stasiun';
$penalis_react_post->meta        = array(
	Penalis_Reactions::LEGACY_META_LIKE    => array( '14' ),
	Penalis_Reactions::LEGACY_META_DISLIKE => array( '2' ),
);
$GLOBALS['penalis_test_posts'][990] = $penalis_react_post;

$penalis_react_draft              = new WP_Post();
$penalis_react_draft->ID          = 991;
$penalis_react_draft->post_author = 501;
$penalis_react_draft->post_type   = 'post';
$penalis_react_draft->post_status = 'draft';
$GLOBALS['penalis_test_posts'][991] = $penalis_react_draft;

$penalis_react_page              = new WP_Post();
$penalis_react_page->ID          = 992;
$penalis_react_page->post_author = 1;
$penalis_react_page->post_type   = 'page';
$penalis_react_page->post_status = 'publish';
$GLOBALS['penalis_test_posts'][992] = $penalis_react_page;

// Legacy PLD counts are read transparently before any Penalis reaction has occurred.
penalis_same(
	array(
		'like'    => 14,
		'dislike' => 2,
	),
	Penalis_Reactions::get_counts( 990 ),
	'get_counts() falls back to legacy pld_like_count and pld_dislike_count meta.'
);

// Pure transition rules: initial click, undo, and direct switch.
penalis_same(
	array(
		'next'         => 'like',
		'likeDelta'    => 1,
		'dislikeDelta' => 0,
	),
	Penalis_Reactions::compute_transition( '', 'like' ),
	'Clicking like with no existing reaction increments like by 1.'
);
penalis_same(
	array(
		'next'         => '',
		'likeDelta'    => -1,
		'dislikeDelta' => 0,
	),
	Penalis_Reactions::compute_transition( 'like', 'like' ),
	'Clicking like again undoes the like.'
);
penalis_same(
	array(
		'next'         => 'dislike',
		'likeDelta'    => -1,
		'dislikeDelta' => 1,
	),
	Penalis_Reactions::compute_transition( 'like', 'dislike' ),
	'Clicking dislike while liked switches directly from like to dislike.'
);

// Cookie precedence: penalis_react_{id} wins over legacy pld_{id}, including explicit "none".
penalis_same( 'like', Penalis_Reactions::read_cookie_reaction( 990, array( 'pld_990' => 'like' ) ), 'Legacy PLD cookie is recognized.' );
penalis_same( 'dislike', Penalis_Reactions::read_cookie_reaction( 990, array( 'pld_990' => 'like', 'penalis_react_990' => 'dislike' ) ), 'Penalis reaction cookie overrides legacy PLD cookie.' );
penalis_same( '', Penalis_Reactions::read_cookie_reaction( 990, array( 'pld_990' => 'like', 'penalis_react_990' => 'none' ) ), 'Explicit "none" Penalis cookie suppresses stale legacy PLD cookie.' );

// Applying a reaction carries forward legacy counts, supports switch & undo, and leaves legacy meta untouched.
$penalis_r1 = Penalis_Reactions::apply_reaction( 990, 'like', '' );
penalis_same( 15, $penalis_r1['like'], 'First Penalis like increments from legacy PLD count (14 -> 15).' );
penalis_same( 2, $penalis_r1['dislike'], 'Dislike count carries forward from legacy PLD count (2).' );
penalis_same( 'like', $penalis_r1['reaction'], 'Result records active reaction "like".' );
penalis_same( '14', get_post_meta( 990, Penalis_Reactions::LEGACY_META_LIKE, true ), 'Legacy pld_like_count meta is never modified or deleted.' );

$penalis_r2 = Penalis_Reactions::apply_reaction( 990, 'dislike', 'like' );
penalis_same( 14, $penalis_r2['like'], 'Switching from like to dislike decrements like back to 14.' );
penalis_same( 3, $penalis_r2['dislike'], 'Switching from like to dislike increments dislike to 3.' );
penalis_same( 'dislike', $penalis_r2['reaction'], 'Result records active reaction "dislike".' );

$penalis_r3 = Penalis_Reactions::apply_reaction( 990, 'dislike', 'dislike' );
penalis_same( 14, $penalis_r3['like'], 'Undoing dislike leaves like count unchanged.' );
penalis_same( 2, $penalis_r3['dislike'], 'Undoing dislike decrements dislike back to 2.' );
penalis_same( '', $penalis_r3['reaction'], 'Result records empty active reaction after undo.' );

// Undoing the final legacy like back to 0 does not fall back to legacy PLD count again.
$penalis_zero_post              = new WP_Post();
$penalis_zero_post->ID          = 993;
$penalis_zero_post->post_author = 501;
$penalis_zero_post->post_type   = 'post';
$penalis_zero_post->post_status = 'publish';
$penalis_zero_post->meta        = array(
	Penalis_Reactions::LEGACY_META_LIKE => array( '1' ),
);
$GLOBALS['penalis_test_posts'][993] = $penalis_zero_post;
$penalis_zero_res                   = Penalis_Reactions::apply_reaction( 993, 'like', 'like' );
penalis_same( 0, $penalis_zero_res['like'], 'Undoing the last legacy like brings count to 0.' );
penalis_same( 0, Penalis_Reactions::get_counts( 993 )['like'], 'Stored 0 in _penalis_like_count does not fall back to legacy pld_like_count.' );
penalis_same( 14, Penalis_Author_Archive::get_post_likes( 990 ), 'Penalis_Author_Archive::get_post_likes() returns published post like count.' );

// Author total likes sums published posts across Penalis-native and legacy PLD meta, ignoring drafts.
$penalis_author_like_draft              = new WP_Post();
$penalis_author_like_draft->ID          = 994;
$penalis_author_like_draft->post_author = 888;
$penalis_author_like_draft->post_type   = 'post';
$penalis_author_like_draft->post_status = 'draft';
$penalis_author_like_draft->meta        = array( Penalis_Reactions::LEGACY_META_LIKE => array( '99' ) );
$GLOBALS['penalis_test_posts'][994]     = $penalis_author_like_draft;

$penalis_author_like_pub_a              = new WP_Post();
$penalis_author_like_pub_a->ID          = 998;
$penalis_author_like_pub_a->post_author = 888;
$penalis_author_like_pub_a->post_type   = 'post';
$penalis_author_like_pub_a->post_status = 'publish';
$penalis_author_like_pub_a->meta        = array( Penalis_Reactions::LEGACY_META_LIKE => array( '7' ) );
$GLOBALS['penalis_test_posts'][998]     = $penalis_author_like_pub_a;

$penalis_author_like_pub_b              = new WP_Post();
$penalis_author_like_pub_b->ID          = 999;
$penalis_author_like_pub_b->post_author = 888;
$penalis_author_like_pub_b->post_type   = 'post';
$penalis_author_like_pub_b->post_status = 'publish';
$penalis_author_like_pub_b->meta        = array(
	Penalis_Reactions::META_LIKE        => array( '5' ),
	Penalis_Reactions::LEGACY_META_LIKE => array( '99' ),
);
$GLOBALS['penalis_test_posts'][999]     = $penalis_author_like_pub_b;

penalis_same( 12, Penalis_Reactions::get_author_total_likes( 888 ), 'get_author_total_likes() sums published likes (7 legacy + 5 native) and ignores drafts and superseded legacy meta.' );
penalis_same( 12, Penalis_Author_Archive::get_author_total_likes( 888 ), 'Penalis_Author_Archive::get_author_total_likes() delegates cleanly to Penalis_Reactions.' );
unset( $GLOBALS['penalis_test_posts'][994], $GLOBALS['penalis_test_posts'][998], $GLOBALS['penalis_test_posts'][999] );

// Admin manual override via set_counts() updates atomically, supports zeroing legacy counts, and refuses non-posts.
$penalis_override_ok = Penalis_Reactions::set_counts( 990, 225, 4 );
penalis_same( 225, $penalis_override_ok['like'], 'set_counts() sets explicit like count.' );
penalis_same( 4, $penalis_override_ok['dislike'], 'set_counts() sets explicit dislike count.' );
penalis_same(
	array(
		'like'    => 225,
		'dislike' => 4,
	),
	Penalis_Reactions::get_counts( 990 ),
	'get_counts() reflects admin override values.'
);

$penalis_override_zero = Penalis_Reactions::set_counts( 990, 0, 0 );
penalis_same( 0, $penalis_override_zero['like'], 'set_counts() allows resetting likes to 0.' );
penalis_same( 0, Penalis_Reactions::get_counts( 990 )['like'], 'Resetting likes to 0 overrides legacy pld_like_count.' );

$penalis_override_page = Penalis_Reactions::set_counts( 992, 10, 1 );
penalis_assert( is_wp_error( $penalis_override_page ) && 'penalis_not_found' === $penalis_override_page->get_error_code(), 'set_counts() rejects page post type.' );

// Restore 990 count for subsequent rendering assertions.
Penalis_Reactions::set_counts( 990, 14, 2 );

// Posts list column and Quick Edit markup render for administrators only.
$penalis_prev_user                   = $GLOBALS['penalis_test_current_user'] ?? 0;
$GLOBALS['penalis_test_users'][1]    = new WP_User( 1, array( 'administrator' ) );
$GLOBALS['penalis_test_current_user'] = 1;

$penalis_admin_cols = Penalis_Reactions::register_posts_column(
	array(
		'cb'    => '<input type="checkbox" />',
		'title' => 'Title',
		'date'  => 'Date',
	)
);
penalis_assert( isset( $penalis_admin_cols[ Penalis_Reactions::ADMIN_COLUMN_KEY ] ), 'Administrators receive the Likes / Dislikes column on Posts list.' );

ob_start();
Penalis_Reactions::render_posts_column( Penalis_Reactions::ADMIN_COLUMN_KEY, 990 );
$penalis_col_html = ob_get_clean();
penalis_assert( false !== strpos( $penalis_col_html, 'data-penalis-like="14"' ), 'Posts column embeds current like count for Quick Edit hydration.' );
penalis_assert( false !== strpos( $penalis_col_html, 'data-penalis-dislike="2"' ), 'Posts column embeds current dislike count for Quick Edit hydration.' );

ob_start();
Penalis_Reactions::render_quick_edit_fields( Penalis_Reactions::ADMIN_COLUMN_KEY, 'post' );
$penalis_qe_html = ob_get_clean();
penalis_assert( false !== strpos( $penalis_qe_html, 'name="penalis_reactions_like"' ), 'Quick Edit renders Likes input for administrators.' );
penalis_assert( false !== strpos( $penalis_qe_html, 'name="penalis_reactions_dislike"' ), 'Quick Edit renders Dislikes input for administrators.' );

ob_start();
Penalis_Reactions::render_quick_edit_fields( Penalis_Reactions::ADMIN_COLUMN_KEY, 'page' );
$penalis_qe_page_html = ob_get_clean();
penalis_same( '', $penalis_qe_page_html, 'Quick Edit omits Likes/Dislikes fields on non-post screens.' );

// Non-administrators do not receive Quick Edit override inputs.
$GLOBALS['penalis_test_users'][996]  = new WP_User( 996, array( 'editor' ) );
$GLOBALS['penalis_test_current_user'] = 996;
ob_start();
Penalis_Reactions::render_quick_edit_fields( Penalis_Reactions::ADMIN_COLUMN_KEY, 'post' );
penalis_same( '', ob_get_clean(), 'Quick Edit omits Likes/Dislikes override for non-administrators.' );
unset( $GLOBALS['penalis_test_users'][996] );

$GLOBALS['penalis_test_current_user'] = $penalis_prev_user;

// Unpublished posts, pages, and invalid reaction types are refused.
$penalis_err_draft = Penalis_Reactions::apply_reaction( 991, 'like', '' );
penalis_assert( is_wp_error( $penalis_err_draft ) && 'penalis_not_found' === $penalis_err_draft->get_error_code(), 'Draft posts cannot receive reactions.' );

$penalis_err_page = Penalis_Reactions::apply_reaction( 992, 'like', '' );
penalis_assert( is_wp_error( $penalis_err_page ) && 'penalis_not_found' === $penalis_err_page->get_error_code(), 'Pages cannot receive post reactions.' );

$penalis_err_type = Penalis_Reactions::apply_reaction( 990, 'love', '' );
penalis_assert( is_wp_error( $penalis_err_type ) && 'penalis_invalid_reaction' === $penalis_err_type->get_error_code(), 'Unknown reaction types are rejected.' );

// Controls and unified share bar render cache-safe HTML with counts and endpoint.
$penalis_controls_html = Penalis_Reactions::render_controls( $penalis_react_post, 'bar' );
penalis_assert( false !== strpos( $penalis_controls_html, 'data-penalis-reactions' ), 'render_controls() renders reactions container.' );
penalis_assert( false !== strpos( $penalis_controls_html, 'data-reaction="like"' ), 'render_controls() renders like button.' );
penalis_assert( false !== strpos( $penalis_controls_html, 'data-reaction="dislike"' ), 'render_controls() renders dislike button.' );
penalis_assert( false !== strpos( $penalis_controls_html, 'aria-pressed="false"' ), 'render_controls() keeps server HTML cache-safe without visitor active state.' );
penalis_same( '', Penalis_Reactions::render_shortcode( array( 'id' => 991 ) ), '[penalis_reactions] renders nothing for drafts.' );

Penalis_Article_Share::reset_state();
$GLOBALS['penalis_test_is_singular']     = 'post';
$GLOBALS['penalis_test_in_the_loop']     = true;
$GLOBALS['penalis_test_is_main_query']   = true;
$GLOBALS['penalis_test_is_feed']         = false;
$GLOBALS['penalis_test_current_post_id'] = 990;
$GLOBALS['post']                         = $penalis_react_post;
$penalis_unified_bar                     = Penalis_Article_Share::append_single_post_bar( '<p>Isi karya</p>' );
penalis_assert( false !== strpos( $penalis_unified_bar, 'penalis-article-share-bar__actions' ), 'Unified article bar wraps reactions and share button together.' );
penalis_assert( false !== strpos( $penalis_unified_bar, 'data-penalis-reactions' ), 'Unified article bar includes like/dislike controls.' );
penalis_assert( false !== strpos( $penalis_unified_bar, 'data-penalis-open-card="article"' ), 'Unified article bar retains the Bagikan button.' );

unset(
	$GLOBALS['penalis_test_is_singular'],
	$GLOBALS['penalis_test_in_the_loop'],
	$GLOBALS['penalis_test_is_main_query'],
	$GLOBALS['penalis_test_is_feed'],
	$GLOBALS['penalis_test_current_post_id'],
	$GLOBALS['post']
);

/* -------------------------------------------------------------------------
 * Standalone site default avatar & legacy attachment fallback (Penalis_Avatar)
 * ---------------------------------------------------------------------- */

delete_option( Penalis_Avatar::OPTION_DEFAULT_AVATAR_FILE );
delete_option( Penalis_Avatar::OPTION_DEFAULT_AVATAR_ID );

$penalis_def_upload_root            = sys_get_temp_dir() . '/penalis-def-avatar-test-' . uniqid( '', true );
$penalis_prev_upload_dir            = isset( $GLOBALS['penalis_test_upload_dir'] ) ? $GLOBALS['penalis_test_upload_dir'] : null;
$GLOBALS['penalis_test_upload_dir'] = array(
	'basedir' => $penalis_def_upload_root,
	'baseurl' => 'https://example.com/wp-content/uploads',
	'error'   => false,
);

$penalis_leg_img                    = new WP_Post();
$penalis_leg_img->ID                = 995;
$penalis_leg_img->post_author       = 1;
$penalis_leg_img->post_type         = 'attachment';
$penalis_leg_img->post_status       = 'inherit';
$penalis_leg_img->post_mime_type    = 'image/jpeg';
$GLOBALS['penalis_test_posts'][995] = $penalis_leg_img;

$penalis_leg_default                 = new WP_Post();
$penalis_leg_default->ID             = 996;
$penalis_leg_default->post_author    = 1;
$penalis_leg_default->post_type      = 'attachment';
$penalis_leg_default->post_status    = 'inherit';
$penalis_leg_default->post_mime_type = 'image/webp';
$GLOBALS['penalis_test_posts'][996]  = $penalis_leg_default;

$penalis_leg_user                   = new WP_User( 997, array( 'penalis_writer' ) );
$penalis_leg_user->user_login       = 'penulis_legacy';
$penalis_leg_user->display_name     = 'Penulis Legacy';
$GLOBALS['penalis_test_users'][997] = $penalis_leg_user;

update_user_meta( 997, Penalis_Avatar::META_LEGACY_ID, 995 );
update_option( Penalis_Avatar::OPTION_DEFAULT_AVATAR_ID, 996 );

penalis_same( 995, Penalis_Avatar::get_id( 997 ), 'Legacy user avatar resolves via _penalis_legacy_avatar_id.' );
penalis_same( true, Penalis_Avatar::has_avatar( 997 ), 'has_avatar() is true for legacy attachment avatar.' );
penalis_same( 996, Penalis_Avatar::default_avatar_id(), 'Legacy site default avatar resolves via penalis_default_avatar_id.' );
penalis_same( true, Penalis_Avatar::has_default_avatar(), 'has_default_avatar() is true when legacy default attachment is set.' );

// Penalis_Media_Usage protects both legacy user avatar and legacy default avatar.
$penalis_leg_usage_user = Penalis_Media_Usage::inspect( 995 );
penalis_same( true, $penalis_leg_usage_user['inUse'], 'Penalis_Media_Usage protects attachment referenced by _penalis_legacy_avatar_id.' );
penalis_same( false, $penalis_leg_usage_user['canDelete'], 'Penalis_Media_Usage blocks deleting _penalis_legacy_avatar_id attachment.' );

$penalis_leg_usage_def = Penalis_Media_Usage::inspect( 996 );
penalis_same( true, $penalis_leg_usage_def['inUse'], 'Penalis_Media_Usage protects attachment referenced by penalis_default_avatar_id.' );

// Uploading a standalone site default avatar saves under penalis-avatars/default-{12-hex}.jpg and detaches legacy ID.
$penalis_def_gif_src = $penalis_make_gif( 300, 300 );
$penalis_def_file_1  = Penalis_Avatar::upload_default(
	array(
		'tmp_name' => $penalis_def_gif_src,
		'error'    => UPLOAD_ERR_OK,
		'size'     => filesize( $penalis_def_gif_src ),
	)
);
unlink( $penalis_def_gif_src );

penalis_assert( is_string( $penalis_def_file_1 ) && Penalis_Avatar::is_valid_default_filename( $penalis_def_file_1 ), 'upload_default() stores a validated default-{12-hex}.jpg filename.' );
penalis_same( $penalis_def_file_1, Penalis_Avatar::get_default_file(), 'get_default_file() returns stored standalone default filename.' );
penalis_same( 0, Penalis_Avatar::default_avatar_id(), 'upload_default() detaches legacy penalis_default_avatar_id.' );
penalis_same(
	'https://example.com/wp-content/uploads/penalis-avatars/' . $penalis_def_file_1,
	Penalis_Avatar::default_avatar_url(),
	'default_avatar_url() returns standalone penalis-avatars URL.'
);

$penalis_guest_avatar = Penalis_Avatar::filter_avatar_data( array( 'size' => 96, 'alt' => '' ), 'guest@example.com' );
penalis_same(
	'https://example.com/wp-content/uploads/penalis-avatars/' . $penalis_def_file_1,
	$penalis_guest_avatar['url'],
	'filter_avatar_data() serves standalone default avatar for users without a custom photo.'
);
penalis_same( false, $penalis_guest_avatar['found_avatar'], 'Standalone default avatar preserves found_avatar=false.' );

// Replacing the standalone default avatar deletes the previous file immediately.
$penalis_def_path_1  = Penalis_Avatar::get_default_file_path();
$penalis_def_gif_2   = $penalis_make_gif( 320, 320 );
$penalis_def_file_2  = Penalis_Avatar::upload_default(
	array(
		'tmp_name' => $penalis_def_gif_2,
		'error'    => UPLOAD_ERR_OK,
		'size'     => filesize( $penalis_def_gif_2 ),
	)
);
unlink( $penalis_def_gif_2 );

penalis_assert( is_string( $penalis_def_file_2 ) && $penalis_def_file_2 !== $penalis_def_file_1, 'Replacing default avatar generates a fresh cache-busting filename.' );
penalis_same( false, file_exists( $penalis_def_path_1 ), 'Previous standalone default avatar file is removed on replacement.' );

// Clearing default avatar removes the standalone file and resets options.
$penalis_def_path_2 = Penalis_Avatar::get_default_file_path();
Penalis_Avatar::clear_default();
penalis_same( '', Penalis_Avatar::get_default_file(), 'clear_default() clears penalis_default_avatar_file.' );
penalis_same( false, Penalis_Avatar::has_default_avatar(), 'has_default_avatar() is false after clear_default().' );
penalis_same( false, file_exists( $penalis_def_path_2 ), 'clear_default() deletes the standalone default file from disk.' );

// Explicitly clearing user avatar detaches _penalis_legacy_avatar_id.
Penalis_Avatar::clear( 997 );
penalis_same( 0, Penalis_Avatar::get_id( 997 ), 'Penalis_Avatar::clear() detaches _penalis_legacy_avatar_id.' );

// Legacy import helpers: import_from_file() accepts smaller legacy images (< min_edge) and detaches legacy meta.
update_user_meta( 997, Penalis_Avatar::META_LEGACY_ID, 995 );
$penalis_small_legacy_src  = $penalis_make_gif( 80, 80 );
$penalis_imported_user_jpg = Penalis_Avatar::import_from_file( 997, $penalis_small_legacy_src );
penalis_assert( is_string( $penalis_imported_user_jpg ) && Penalis_Avatar::is_valid_filename( $penalis_imported_user_jpg ), 'import_from_file() imports small legacy avatar without failing min_edge.' );
penalis_same( 0, Penalis_Avatar::get_id( 997 ), 'import_from_file() detaches _penalis_legacy_avatar_id after saving standalone file.' );
Penalis_Avatar::clear( 997 );

// migrate_legacy_user() detaches legacy meta when attachment matches legacy default ID instead of duplicating.
update_user_meta( 997, Penalis_Avatar::META_LEGACY_ID, 996 );
$penalis_dry_default_dup = Penalis_Avatar::migrate_legacy_user( 997, true, 996 );
penalis_same( 'dry_run', $penalis_dry_default_dup['status'], 'migrate_legacy_user() dry-run does not modify user meta.' );
penalis_same( 996, Penalis_Avatar::get_id( 997 ), 'Legacy meta remains untouched after dry-run.' );

$penalis_detached_dup = Penalis_Avatar::migrate_legacy_user( 997, false, 996 );
penalis_same( 'detached_default', $penalis_detached_dup['status'], 'migrate_legacy_user() detaches duplicate default attachment.' );
penalis_same( 0, Penalis_Avatar::get_id( 997 ), 'Duplicate default legacy attachment is detached from user.' );
penalis_same( '', Penalis_Avatar::get_file( 997 ), 'No standalone file is created when detaching duplicate default attachment.' );

// import_default_from_file() imports site default avatar and detaches penalis_default_avatar_id.
update_option( Penalis_Avatar::OPTION_DEFAULT_AVATAR_ID, 996 );
$penalis_imported_def_jpg = Penalis_Avatar::import_default_from_file( $penalis_small_legacy_src );
unlink( $penalis_small_legacy_src );
penalis_assert( is_string( $penalis_imported_def_jpg ) && Penalis_Avatar::is_valid_default_filename( $penalis_imported_def_jpg ), 'import_default_from_file() stores standalone default file.' );
penalis_same( 0, Penalis_Avatar::default_avatar_id(), 'import_default_from_file() detaches legacy penalis_default_avatar_id.' );

$penalis_avatar_status = Penalis_Avatar::storage_status();
penalis_same( 'standalone', $penalis_avatar_status['default_mode'], 'storage_status() reports standalone default_mode.' );
penalis_same( $penalis_imported_def_jpg, $penalis_avatar_status['default_file'], 'storage_status() reports standalone default_file.' );
Penalis_Avatar::clear_default();

// Manifest extraction & prune-legacy-media safety guards.
$penalis_manifest_ids = Penalis_Avatar::extract_manifest_attachment_ids(
	array(
		'default' => array( 'attachment_id' => 996 ),
		'users'   => array(
			array( 'user_id' => 1, 'attachment_id' => 995 ),
			array( 'user_id' => 2, 'attachment_id' => 995 ), // duplicate shared attachment.
			array( 'user_id' => 3, 'attachment_id' => 996 ), // duplicate default attachment.
			array( 'user_id' => 4, 'attachment_id' => 0 ),
		),
	)
);
penalis_same( array( 995, 996 ), $penalis_manifest_ids, 'extract_manifest_attachment_ids() returns sorted unique positive IDs.' );

// Unused legacy attachment is eligible for pruning.
$penalis_prune_ok = Penalis_Avatar::inspect_prune_candidate( 995 );
penalis_same( true, $penalis_prune_ok['eligible'], 'Unused legacy image attachment is eligible for pruning.' );

// Attachment still referenced by _penalis_legacy_avatar_id is blocked.
update_user_meta( 997, Penalis_Avatar::META_LEGACY_ID, 995 );
$penalis_prune_in_use = Penalis_Avatar::inspect_prune_candidate( 995 );
penalis_same( false, $penalis_prune_in_use['eligible'], 'Attachment still referenced by _penalis_legacy_avatar_id is blocked from pruning.' );
delete_user_meta( 997, Penalis_Avatar::META_LEGACY_ID );

// Attachment used as site_icon is blocked from pruning.
update_option( 'site_icon', 996 );
$penalis_prune_icon = Penalis_Avatar::inspect_prune_candidate( 996 );
penalis_same( false, $penalis_prune_icon['eligible'], 'Attachment used as site_icon is blocked from pruning.' );
delete_option( 'site_icon' );

// Missing attachment is blocked from pruning.
$penalis_prune_missing = Penalis_Avatar::inspect_prune_candidate( 99999 );
penalis_same( false, $penalis_prune_missing['eligible'], 'Missing attachment is blocked from pruning.' );

// Clean up temporary upload directory.
if ( is_dir( $penalis_def_upload_root . '/penalis-avatars' ) ) {
	foreach ( array( 'index.php', '.htaccess' ) as $penalis_guard_file ) {
		if ( is_file( $penalis_def_upload_root . '/penalis-avatars/' . $penalis_guard_file ) ) {
			unlink( $penalis_def_upload_root . '/penalis-avatars/' . $penalis_guard_file );
		}
	}
	@rmdir( $penalis_def_upload_root . '/penalis-avatars' );
}
if ( is_dir( $penalis_def_upload_root ) ) {
	@rmdir( $penalis_def_upload_root );
}
if ( null !== $penalis_prev_upload_dir ) {
	$GLOBALS['penalis_test_upload_dir'] = $penalis_prev_upload_dir;
} else {
	unset( $GLOBALS['penalis_test_upload_dir'] );
}

delete_option( Penalis_Avatar::OPTION_DEFAULT_AVATAR_FILE );
delete_option( Penalis_Avatar::OPTION_DEFAULT_AVATAR_ID );
unset( $GLOBALS['penalis_test_users'][997], $GLOBALS['penalis_test_posts'][995], $GLOBALS['penalis_test_posts'][996] );

/* -------------------------------------------------------------------------
 * Built-in post views counter (Penalis_Views) & Atlas compatibility bridge
 * ---------------------------------------------------------------------- */

$GLOBALS['penalis_test_post_views'] = array();
$GLOBALS['penalis_test_pvc_views']  = array(
	970 => 1065,
	971 => 420,
);
delete_option( Penalis_Views::OPTION_DEDUP_MINUTES );
delete_option( Penalis_Views::OPTION_EXCLUDE_STAFF );
delete_option( Penalis_Views::OPTION_MIGRATED );

$penalis_v_pub_a              = new WP_Post();
$penalis_v_pub_a->ID          = 970;
$penalis_v_pub_a->post_author = 870;
$penalis_v_pub_a->post_type   = 'post';
$penalis_v_pub_a->post_status = 'publish';
$GLOBALS['penalis_test_posts'][970] = $penalis_v_pub_a;

$penalis_v_pub_b              = new WP_Post();
$penalis_v_pub_b->ID          = 971;
$penalis_v_pub_b->post_author = 870;
$penalis_v_pub_b->post_type   = 'post';
$penalis_v_pub_b->post_status = 'publish';
$GLOBALS['penalis_test_posts'][971] = $penalis_v_pub_b;

$penalis_v_draft              = new WP_Post();
$penalis_v_draft->ID          = 972;
$penalis_v_draft->post_author = 870;
$penalis_v_draft->post_type   = 'post';
$penalis_v_draft->post_status = 'draft';
$GLOBALS['penalis_test_posts'][972] = $penalis_v_draft;

$penalis_v_page              = new WP_Post();
$penalis_v_page->ID          = 973;
$penalis_v_page->post_author = 1;
$penalis_v_page->post_type   = 'page';
$penalis_v_page->post_status = 'publish';
$GLOBALS['penalis_test_posts'][973] = $penalis_v_page;

// Settings defaults and sanitization.
penalis_same( 30, Penalis_Views::dedup_minutes(), 'Default view dedup window is 30 minutes.' );
penalis_same( 0, Penalis_Views::sanitize_dedup_minutes( '0' ), '0 minutes is accepted to disable cookie dedup.' );
penalis_same( 0, Penalis_Views::sanitize_dedup_minutes( -5 ), 'Negative dedup minutes clamp to 0.' );
penalis_same( 1440, Penalis_Views::sanitize_dedup_minutes( 9999 ), 'Dedup minutes cap at 1440 (24 hours).' );
penalis_same( 30, Penalis_Views::sanitize_dedup_minutes( 'abc' ), 'Non-numeric dedup input falls back to default 30.' );
penalis_same( true, Penalis_Views::should_exclude_staff(), 'Logged-in staff exclusion is enabled by default.' );

// Staff exclusion excludes administrators & editors, while counting writers & anonymous visitors.
$penalis_v_prev_user                 = $GLOBALS['penalis_test_current_user'] ?? 0;
$GLOBALS['penalis_test_users'][1]    = new WP_User( 1, array( 'administrator' ) );
$GLOBALS['penalis_test_users'][871]  = new WP_User( 871, array( 'editor' ) );
$GLOBALS['penalis_test_users'][872]  = new WP_User( 872, array( 'penalis_writer' ) );
$GLOBALS['penalis_test_current_user'] = 1;
penalis_same( true, Penalis_Views::is_current_visitor_excluded(), 'Administrator visits are excluded by default.' );
$GLOBALS['penalis_test_current_user'] = 871;
penalis_same( true, Penalis_Views::is_current_visitor_excluded(), 'Editor visits are excluded by default.' );
$GLOBALS['penalis_test_current_user'] = 872;
penalis_same( false, Penalis_Views::is_current_visitor_excluded(), 'Active writer visits are counted.' );
$GLOBALS['penalis_test_current_user'] = 0;
penalis_same( false, Penalis_Views::is_current_visitor_excluded(), 'Anonymous visitor visits are counted.' );

// Bot and prefetch filtering.
penalis_same( true, Penalis_Views::is_bot_request( '', array() ), 'Empty User-Agent is treated as a bot.' );
penalis_same( true, Penalis_Views::is_bot_request( 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', array() ), 'Googlebot is filtered out.' );
penalis_same( true, Penalis_Views::is_bot_request( 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.0)', array() ), 'GPTBot is filtered out.' );
penalis_same( true, Penalis_Views::is_bot_request( 'curl/8.5.0', array() ), 'curl client is filtered out.' );
penalis_same( true, Penalis_Views::is_bot_request( 'Mozilla/5.0 (Linux; Android 14)', array( 'HTTP_SEC_PURPOSE' => 'prefetch;prerender' ) ), 'Browser prefetch/prerender probes are filtered out.' );
penalis_same( false, Penalis_Views::is_bot_request( 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.4 Mobile/15E148 Safari/604.1', array() ), 'Real mobile browser User-Agent is accepted.' );

// Migration from Post Views Counter is non-destructive and never lowers higher Penalis counts.
$penalis_v_before = Penalis_Views::pvc_migration_status();
penalis_same( 2, $penalis_v_before['pendingUpdates'], 'pvc_migration_status() reports pending PVC rows.' );

$penalis_v_mig = Penalis_Views::migrate_from_pvc();
penalis_same( true, $penalis_v_mig['tableFound'], 'migrate_from_pvc() detects PVC table.' );
penalis_same( 2, $penalis_v_mig['importedRows'], 'migrate_from_pvc() imports all lifetime PVC rows.' );
penalis_same( 1065, Penalis_Views::get_views( 970 ), 'Migrated view count matches PVC total.' );
penalis_same( 1485, Penalis_Views::get_author_total_views( 870 ), 'get_author_total_views() sums all published posts for author.' );
penalis_same( 1485, Penalis_Author_Archive::get_author_total_views( 870 ), 'Penalis_Author_Archive::get_author_total_views() reads Penalis_Views.' );

// Incrementing, re-migrating (GREATEST guard), and admin override.
penalis_same( 1066, Penalis_Views::increment_views( 970 ), 'increment_views() increments published post by 1.' );
Penalis_Views::migrate_from_pvc();
penalis_same( 1066, Penalis_Views::get_views( 970 ), 'Re-running migrate_from_pvc() never lowers a higher Penalis view count.' );

$penalis_v_err_draft = Penalis_Views::increment_views( 972 );
penalis_assert( is_wp_error( $penalis_v_err_draft ) && 'penalis_not_found' === $penalis_v_err_draft->get_error_code(), 'Draft posts cannot increment public views.' );
$penalis_v_err_page = Penalis_Views::increment_views( 973 );
penalis_assert( is_wp_error( $penalis_v_err_page ) && 'penalis_not_found' === $penalis_v_err_page->get_error_code(), 'Pages cannot increment post views.' );

$penalis_v_set = Penalis_Views::set_views( 970, 2000 );
penalis_same( 2000, $penalis_v_set['views'], 'set_views() updates post views explicitly.' );
penalis_same( 2000, Penalis_Views::get_views( 970 ), 'get_views() reflects admin override.' );
$penalis_v_set_page = Penalis_Views::set_views( 973, 50 );
penalis_assert( is_wp_error( $penalis_v_set_page ) && 'penalis_not_found' === $penalis_v_set_page->get_error_code(), 'set_views() refuses non-post types.' );

// WP_Query `orderby=post_views` clause rewrite for Atlas theme.
$penalis_v_query = (object) array(
	'query_vars' => array(
		'orderby' => 'post_views',
		'order'   => 'DESC',
	),
);
$penalis_v_clauses = Penalis_Views::filter_posts_clauses(
	array(
		'join'    => '',
		'orderby' => 'wp_posts.post_date DESC',
	),
	$penalis_v_query
);
penalis_assert( false !== strpos( $penalis_v_clauses['join'], 'penalis_post_views AS penalis_pv' ), 'filter_posts_clauses() joins penalis_post_views for orderby=post_views.' );
penalis_assert( false !== strpos( $penalis_v_clauses['orderby'], 'COALESCE(penalis_pv.views, 0) DESC' ), 'filter_posts_clauses() orders by COALESCE(penalis_pv.views, 0) DESC.' );

$penalis_v_other_query = (object) array(
	'query_vars' => array(
		'orderby' => 'date',
		'order'   => 'DESC',
	),
);
$penalis_v_untouched = Penalis_Views::filter_posts_clauses(
	array(
		'join'    => '',
		'orderby' => 'wp_posts.post_date DESC',
	),
	$penalis_v_other_query
);
penalis_same( '', $penalis_v_untouched['join'], 'filter_posts_clauses() leaves non-post_views queries untouched.' );

// Atlas compatibility bridge defines pluggable pvc_get_post_views() and Post_Views_Counter shim.
$penalis_pvc_filters = $GLOBALS['penalis_test_filters'];
$penalis_pvc_actions = $GLOBALS['penalis_test_actions'];
try {
	Penalis_Views::maybe_bootstrap_runtime();
	penalis_assert( class_exists( 'Post_Views_Counter' ) && defined( 'PENALIS_PVC_COMPAT_SHIM' ), 'pvc-compat.php defines minimal Post_Views_Counter shim for Atlas.' );
	penalis_same( false, Penalis_Views::is_pvc_active(), 'is_pvc_active() distinguishes Penalis shim from real Post Views Counter plugin.' );
	penalis_same( 2000, pvc_get_post_views( 970 ), 'Pluggable pvc_get_post_views() returns single post views from Penalis_Views.' );
	penalis_same( 2420, pvc_get_post_views( array( 970, 971 ) ), 'Pluggable pvc_get_post_views() sums array of post IDs from Penalis_Views.' );
} finally {
	$GLOBALS['penalis_test_filters'] = $penalis_pvc_filters;
	$GLOBALS['penalis_test_actions'] = $penalis_pvc_actions;
}

// Admin Posts list column and Quick Edit markup for Views (administrators only).
$GLOBALS['penalis_test_current_user'] = 1;
$penalis_v_cols                       = Penalis_Views::register_posts_column(
	array(
		'title' => 'Title',
		'date'  => 'Date',
	)
);
penalis_assert( isset( $penalis_v_cols[ Penalis_Views::ADMIN_COLUMN_KEY ] ), 'Administrators receive the Views column on Posts list.' );

ob_start();
Penalis_Views::render_posts_column( Penalis_Views::ADMIN_COLUMN_KEY, 970 );
$penalis_v_col_html = ob_get_clean();
penalis_assert( false !== strpos( $penalis_v_col_html, 'data-penalis-views="2000"' ), 'Views column embeds current count for Quick Edit hydration.' );

ob_start();
Penalis_Views::render_quick_edit_fields( Penalis_Views::ADMIN_COLUMN_KEY, 'post' );
$penalis_v_qe_html = ob_get_clean();
penalis_assert( false !== strpos( $penalis_v_qe_html, 'name="penalis_views_count"' ), 'Quick Edit renders Views input for administrators.' );

$GLOBALS['penalis_test_current_user'] = 871;
ob_start();
Penalis_Views::render_quick_edit_fields( Penalis_Views::ADMIN_COLUMN_KEY, 'post' );
penalis_same( '', ob_get_clean(), 'Quick Edit omits Views override for non-administrators.' );

$GLOBALS['penalis_test_current_user'] = $penalis_v_prev_user;
unset(
	$GLOBALS['penalis_test_post_views'],
	$GLOBALS['penalis_test_pvc_views'],
	$GLOBALS['penalis_test_posts'][970],
	$GLOBALS['penalis_test_posts'][971],
	$GLOBALS['penalis_test_posts'][972],
	$GLOBALS['penalis_test_posts'][973],
	$GLOBALS['penalis_test_users'][871],
	$GLOBALS['penalis_test_users'][872]
);

/* -------------------------------------------------------------------------
 * Built-in Table of Contents (Penalis_Toc)
 * ---------------------------------------------------------------------- */

delete_option( Penalis_Toc::OPTION_SETTINGS );
Penalis_Toc::reset_state();

$penalis_toc_defaults = Penalis_Toc::get_settings();
penalis_same( true, $penalis_toc_defaults['enabled'], 'TOC auto-insert is enabled by default.' );
penalis_same( 'Table of Contents', $penalis_toc_defaults['title'], 'TOC default box title is Table of Contents.' );
penalis_same( 4, $penalis_toc_defaults['min_headings'], 'TOC default minimum headings is 4.' );
penalis_same( array( 2, 3 ), $penalis_toc_defaults['levels'], 'TOC scans H2 and H3 by default.' );
penalis_same( 'top', $penalis_toc_defaults['position'], 'TOC inserts at top of content by default.' );
penalis_same( true, $penalis_toc_defaults['default_collapsed'], 'TOC is collapsed by default.' );
penalis_same( true, $penalis_toc_defaults['smooth_scroll'], 'TOC smooth scroll is enabled by default.' );

$penalis_toc_sanitized = Penalis_Toc::sanitize_settings(
	array(
		'enabled'           => false,
		'title'             => '   ',
		'min_headings'      => 99,
		'levels'            => array( 1, 4, 2, 4, 6 ),
		'position'          => 'invalid',
		'default_collapsed' => false,
		'smooth_scroll'     => false,
	)
);
penalis_same( false, $penalis_toc_sanitized['enabled'], 'sanitize_settings() preserves false enabled flag.' );
penalis_same( 'Table of Contents', $penalis_toc_sanitized['title'], 'Empty TOC title falls back to default.' );
penalis_same( 20, $penalis_toc_sanitized['min_headings'], 'TOC minimum headings clamps at 20.' );
penalis_same( array( 2, 4 ), $penalis_toc_sanitized['levels'], 'TOC levels filters to allowed H2-H4 and sorts uniquely.' );
penalis_same( 'top', $penalis_toc_sanitized['position'], 'Invalid TOC position falls back to top.' );
penalis_same( false, $penalis_toc_sanitized['default_collapsed'], 'sanitize_settings() allows expanded default.' );

// Slugify headings into lowercase unique anchors.
$penalis_toc_ids = array();
penalis_same( 'pendahuluan-awal', Penalis_Toc::slugify_heading( 'Pendahuluan Awal!', $penalis_toc_ids ), 'slugify_heading() builds lowercase hyphenated slugs.' );
penalis_same( 'pendahuluan-awal-2', Penalis_Toc::slugify_heading( 'Pendahuluan Awal', $penalis_toc_ids ), 'slugify_heading() deduplicates repeated headings with -2.' );
penalis_same( 'bagian', Penalis_Toc::slugify_heading( '!!!', $penalis_toc_ids ), 'slugify_heading() falls back to bagian when no alphanumerics exist.' );

// Content below min_headings stays untouched.
$penalis_short_article = '<p>Pembuka</p><h2>Satu</h2><p>Isi</p><h2>Dua</h2>';
$penalis_short_res     = Penalis_Toc::process_content( $penalis_short_article );
penalis_same( false, $penalis_short_res['rendered'], 'Articles below min_headings do not render a TOC.' );
penalis_same( $penalis_short_article, $penalis_short_res['content'], 'Articles below min_headings are returned untouched.' );

// Content meeting min_headings renders collapsed unnumbered TOC with indented hierarchy and lowercase anchors.
$penalis_long_article = '<p>Pengantar cerita.</p>'
	. '<h2 class="wp-block-heading">1. Bagian Pertama</h2><p>Isi 1.</p>'
	. '<h3>Sub Bagian A</h3><p>Isi 1a.</p>'
	. '<h4>Diabaikan</h4><p>Level 4 dilewati default.</p>'
	. '<h3 id="custom-anchor">Sub Bagian B</h3><p>Isi 1b.</p>'
	. '<h2>1. Bagian Pertama</h2><p>Penutup.</p>';

$penalis_long_res = Penalis_Toc::process_content( $penalis_long_article );
penalis_same( true, $penalis_long_res['rendered'], 'Articles with >= 4 matching headings render a TOC.' );
penalis_same( 4, count( $penalis_long_res['headings'] ), 'Default levels H2/H3 skip H4.' );
penalis_same( '1-bagian-pertama', $penalis_long_res['headings'][0]['id'], 'First H2 gets lowercase slug anchor.' );
penalis_same( '1. Bagian Pertama', $penalis_long_res['headings'][0]['label'], 'Numbered heading preserves author text cleanly.' );
penalis_same( 'custom-anchor', $penalis_long_res['headings'][2]['id'], 'Existing heading id attribute is preserved.' );
penalis_same( '1-bagian-pertama-2', $penalis_long_res['headings'][3]['id'], 'Duplicate heading gets -2 suffix.' );
penalis_assert( 0 === strpos( $penalis_long_res['content'], '<nav class="penalis-toc is-collapsed"' ), 'Top position prepends collapsed TOC box.' );
penalis_assert( false !== strpos( $penalis_long_res['content'], '<ul class="penalis-toc__list">' ), 'TOC renders an unnumbered unordered list.' );
penalis_assert( false === strpos( $penalis_long_res['content'], 'penalis-toc__num' ), 'TOC omits automatic numbering spans so numbered headings never duplicate.' );
penalis_assert( false !== strpos( $penalis_long_res['content'], 'penalis-toc__item--depth-0' ), 'Top-level headings receive depth-0 class.' );
penalis_assert( false !== strpos( $penalis_long_res['content'], 'penalis-toc__item--depth-1' ), 'Nested H3 headings receive depth-1 class.' );
penalis_assert( false !== strpos( $penalis_long_res['content'], 'penalis-toc__marker' ), 'TOC items render subtle visual markers.' );
penalis_assert( false !== strpos( $penalis_long_res['content'], 'aria-expanded="false"' ), 'Collapsed TOC sets aria-expanded="false".' );
penalis_assert( false !== strpos( $penalis_long_res['content'], 'Tampilkan' ), 'Collapsed TOC renders Tampilkan toggle label.' );
penalis_assert( false !== strpos( $penalis_long_res['content'], 'class="wp-block-heading penalis-toc-heading"' ), 'Heading class merges cleanly with existing classes.' );

// Expanded default + before_first_heading position.
$penalis_expanded_res = Penalis_Toc::process_content(
	$penalis_long_article,
	array(
		'title'             => 'Daftar Isi',
		'position'          => 'before_first_heading',
		'default_collapsed' => false,
	)
);
penalis_assert( 0 === strpos( $penalis_expanded_res['content'], '<p>Pengantar cerita.</p><nav class="penalis-toc is-expanded"' ), 'before_first_heading inserts TOC right before the first matched heading.' );
penalis_assert( false !== strpos( $penalis_expanded_res['content'], 'aria-expanded="true"' ), 'Expanded TOC sets aria-expanded="true".' );
penalis_assert( false !== strpos( $penalis_expanded_res['content'], 'Sembunyikan' ), 'Expanded TOC renders Sembunyikan toggle label.' );
penalis_assert( false !== strpos( $penalis_expanded_res['content'], '>Daftar Isi<' ), 'Custom TOC title is rendered.' );

// Shortcode placeholder placement.
$penalis_sc_article = '<p>Atas</p>' . Penalis_Toc::render_shortcode() . '<h2>Satu</h2><h2>Dua</h2>';
$penalis_sc_res     = Penalis_Toc::process_content(
	$penalis_sc_article,
	array(
		'min_headings'    => 1,
		'has_placeholder' => true,
	)
);
penalis_same( true, $penalis_sc_res['rendered'], 'Shortcode placeholder renders TOC even below auto min_headings.' );
penalis_assert( 0 === strpos( $penalis_sc_res['content'], '<p>Atas</p><nav class="penalis-toc' ), 'Shortcode placeholder places TOC at exact shortcode location.' );

// Per-post override & legacy _lwptoc_settings fallback.
update_post_meta( 980, Penalis_Toc::LEGACY_META_KEY, array( 'enabled' => false, 'processHeadings' => true ) );
penalis_same( true, Penalis_Toc::is_post_disabled( 980 ), 'Legacy _lwptoc_settings enabled=false disables TOC for that post.' );
update_post_meta( 980, Penalis_Toc::META_DISABLED, '0' );
penalis_same( false, Penalis_Toc::is_post_disabled( 980 ), 'Explicit _penalis_toc_disabled=0 overrides legacy disabled flag.' );
update_post_meta( 980, Penalis_Toc::META_DISABLED, '1' );
penalis_same( true, Penalis_Toc::is_post_disabled( 980 ), 'Explicit _penalis_toc_disabled=1 disables TOC.' );
delete_post_meta( 980, Penalis_Toc::META_DISABLED );
delete_post_meta( 980, Penalis_Toc::LEGACY_META_KEY );

// Rank Math TOC SEO integration.
$penalis_rm_plugins = Penalis_Toc::register_rank_math_toc( array() );
penalis_assert( ! empty( $penalis_rm_plugins ), 'Enabled TOC registers Penalis Platform with Rank Math TOC filter.' );
update_option( Penalis_Toc::OPTION_SETTINGS, array( 'enabled' => false ), false );
penalis_same( array(), Penalis_Toc::register_rank_math_toc( array() ), 'Disabled TOC does not register with Rank Math TOC filter.' );
delete_option( Penalis_Toc::OPTION_SETTINGS );

