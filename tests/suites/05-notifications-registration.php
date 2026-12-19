<?php
/**
 * Editorial notifications, email templates, registration edge cases, timezone formatting, authors, and views.
 *
 * @package Penalis_Platform
 */

/* -------------------------------------------------------------------------
 * Editorial notifications & emails (Phase 6)
 * ---------------------------------------------------------------------- */

// Pure policy rules for notification recipient scoping, validation, bounding, and read state.
penalis_assert(
	Penalis_Editorial_Policy::can_receive_notification( Penalis_Editorial_Policy::ACTION_SUBMIT, false, true ),
	'An administrator may receive a submission notification.'
);
penalis_assert(
	Penalis_Editorial_Policy::can_receive_notification( Penalis_Editorial_Policy::ACTION_SUBMIT, true, false ),
	'The submitting writer may receive a submission confirmation notification.'
);
penalis_assert(
	! Penalis_Editorial_Policy::can_receive_notification( Penalis_Editorial_Policy::ACTION_SUBMIT, false, false ),
	'Another writer cannot receive a submission notification.'
);
penalis_assert(
	Penalis_Editorial_Policy::can_receive_notification( Penalis_Editorial_Policy::ACTION_REQUEST_CHANGES, true, false ),
	'The owner receives a requested-changes notification.'
);
penalis_assert(
	! Penalis_Editorial_Policy::can_receive_notification( Penalis_Editorial_Policy::ACTION_REQUEST_CHANGES, false, true ),
	'A non-owner administrator does not receive the writer decision notification.'
);
penalis_assert(
	! Penalis_Editorial_Policy::can_receive_notification( 'unknown', true, true ),
	'Unknown actions never produce notifications.'
);

$valid_item = array(
	'id'         => 'notif_1',
	'type'       => Penalis_Editorial_Policy::ACTION_SUBMIT,
	'article_id' => 600,
	'message'    => 'Karya tulis menunggu review.',
	'created_at' => 1700000000,
	'read_at'    => 0,
);
penalis_assert( Penalis_Editorial_Policy::is_valid_notification( $valid_item ), 'A well-formed notification is valid.' );
penalis_assert(
	! Penalis_Editorial_Policy::is_valid_notification( array_merge( $valid_item, array( 'article_id' => 0 ) ) ),
	'A notification with article_id 0 is rejected.'
);
penalis_assert(
	! Penalis_Editorial_Policy::is_valid_notification( array_merge( $valid_item, array( 'type' => 'invalid' ) ) ),
	'A notification with an unknown type is rejected.'
);
penalis_assert(
	! Penalis_Editorial_Policy::is_valid_notification( array_merge( $valid_item, array( 'message' => '' ) ) ),
	'A notification with an empty message is rejected.'
);
penalis_assert(
	! Penalis_Editorial_Policy::is_valid_notification( array_merge( $valid_item, array( 'read_at' => -1 ) ) ),
	'A notification with a negative read_at is rejected.'
);

// Bounding to NOTIFICATION_LIMIT (50) and chronological storage order.
$bounded_list = array();
for ( $i = 1; $i <= 60; $i++ ) {
	$bounded_list = Penalis_Editorial_Policy::append_notification(
		$bounded_list,
		array(
			'id'         => 'notif_' . $i,
			'type'       => Penalis_Editorial_Policy::ACTION_APPROVE,
			'article_id' => $i,
			'message'    => 'Pesan ' . $i,
			'created_at' => 1700000000 + $i,
			'read_at'    => 0,
		)
	);
}
penalis_same( Penalis_Editorial_Policy::NOTIFICATION_LIMIT, count( $bounded_list ), 'Notifications are bounded to NOTIFICATION_LIMIT.' );
penalis_same( 'notif_11', $bounded_list[0]['id'], 'Oldest notifications beyond the limit are dropped.' );
penalis_same( 'notif_60', $bounded_list[49]['id'], 'Newest notification is kept at the tail of storage.' );
penalis_assert( Penalis_Editorial_Policy::is_valid_notifications( $bounded_list ), 'Bounded notification list passes validation.' );
penalis_same( 50, Penalis_Editorial_Policy::count_unread_notifications( $bounded_list ), 'All 50 notifications start unread.' );

$one_read = Penalis_Editorial_Policy::mark_notifications_read( $bounded_list, 'notif_60', 1700000999 );
penalis_assert( true === $one_read['changed'], 'Marking an unread notification reports changed = true.' );
penalis_same( 1700000999, $one_read['notifications'][49]['read_at'], 'Marking a single notification read sets its read_at timestamp.' );
penalis_same( 49, Penalis_Editorial_Policy::count_unread_notifications( $one_read['notifications'] ), 'Unread count decrements by one.' );

$all_read = Penalis_Editorial_Policy::mark_notifications_read( $one_read['notifications'], '', 1700001000 );
penalis_assert( true === $all_read['changed'], 'Marking remaining unread notifications reports changed = true.' );
penalis_same( 0, Penalis_Editorial_Policy::count_unread_notifications( $all_read['notifications'] ), 'Marking all notifications read leaves zero unread.' );
penalis_same( 1700000999, $all_read['notifications'][49]['read_at'], 'Already-read notifications preserve their original read_at timestamp.' );

// Email template CTA labels for review and editor links.
$review_mail = Penalis_Email_Template::render(
	"Ada kiriman baru.\n\nhttps://example.com/wp-admin/admin.php?page=penalis-review&post_id=600",
	'Karya Tulis Baru'
);
penalis_assert( false !== strpos( $review_mail, 'Review Karya Tulis' ), 'Review email CTA uses the Review Karya Tulis label.' );

penalis_same(
	'https://example.com/wp-admin/admin.php?page=penalis-platform',
	Penalis_Admin::overview_url(),
	'Overview URL points to the unified Penalis Platform admin menu.'
);
penalis_same(
	'https://example.com/wp-admin/admin.php?page=penalis-writers&status=pending_verification',
	Penalis_Admin::writers_url( array( 'status' => Penalis_Policy::STATUS_PENDING_VERIFICATION ) ),
	'Writers URL points to the Penulis Penalis submenu under admin.php.'
);
penalis_same(
	'https://example.com/wp-admin/admin.php?page=penalis-review&state=pending_review',
	Penalis_Editorial_Admin::list_url(),
	'Editorial review list URL points to the Review Karya Tulis submenu under admin.php.'
);
penalis_same(
	'https://example.com/wp-admin/admin.php?page=penalis-review&post_id=600',
	Penalis_Editorial_Admin::detail_url( 600 ),
	'Editorial review detail URL points to the Review Karya Tulis submenu under admin.php.'
);
penalis_assert(
	Penalis_Admin::is_penalis_screen( 'toplevel_page_penalis-platform' ),
	'Overview hook is recognized as a Penalis screen.'
);
penalis_assert(
	Penalis_Admin::is_penalis_screen( 'penalis-platform-1_page_penalis-review' ),
	'Review submenu hook with badge suffix is still recognized as a Penalis screen.'
);
penalis_assert(
	Penalis_Admin::is_penalis_screen( 'penalis-platform-3_page_penalis-writers' ),
	'Writers submenu hook with badge suffix is still recognized as a Penalis screen.'
);
penalis_assert(
	! Penalis_Admin::is_penalis_screen( 'plugins.php' ),
	'Unrelated admin hooks are not treated as Penalis screens.'
);

$editor_mail = Penalis_Email_Template::render(
	"Silakan perbaiki.\n\nhttps://example.com/dashboard/?view=editor&id=600",
	'Perlu Revisi'
);
penalis_assert( false !== strpos( $editor_mail, 'Buka Karya Tulis' ), 'Editor email CTA uses the Buka Karya Tulis label.' );

// End-to-end notifications & emails across all 5 editorial events, plus privacy and REST routes.
penalis_reset();
update_option( 'admin_email', 'admin@example.com' );
penalis_editorial_writer( 10 );
penalis_editorial_writer( 11 );
penalis_editorial_admin( 20 );
$GLOBALS['penalis_test_users'][21] = new WP_User( 21, array( 'editor' ) );
penalis_editorial_post( 600, 10, 'draft' );
$GLOBALS['penalis_test_posts'][600]->post_title   = 'Malam di Pelabuhan';
$GLOBALS['penalis_test_posts'][600]->post_content = '<p>RAHASIA_ISI_ARTIKEL_PRIVAT_YANG_TIDAK_BOLEH_BOCOR</p>';

// Dispatch guard allows notification routes for active accounts.
penalis_assert(
	null === penalis_guard( 10, '/penalis/v1/notifications', 'GET' ),
	'An active writer may reach GET /notifications.'
);
penalis_assert(
	null === penalis_guard( 10, '/penalis/v1/notifications/read', 'POST' ),
	'An active writer may reach POST /notifications/read.'
);
penalis_assert(
	null === penalis_guard( 10, '/penalis/v1/notifications/notif_1/read', 'POST' ),
	'An active writer may reach POST /notifications/{id}/read.'
);

// 1. Submit: emails all reviewers (admin + editor + admin_email), records admin + owner dashboard notifications, never leaks post_content.
Penalis_Editorial_Workflow::apply( 600, Penalis_Editorial_Policy::ACTION_SUBMIT, array( 'actor_id' => 10 ) );
penalis_same( 3, count( $GLOBALS['penalis_test_mail'] ), 'Submitting an article sends individual emails to administrator, editor, and admin_email.' );
$submit_recipients = array(
	$GLOBALS['penalis_test_mail'][0][0],
	$GLOBALS['penalis_test_mail'][1][0],
	$GLOBALS['penalis_test_mail'][2][0],
);
penalis_assert( in_array( 'user20@example.com', $submit_recipients, true ), 'Administrator reviewer receives a submission email.' );
penalis_assert( in_array( 'user21@example.com', $submit_recipients, true ), 'Editor reviewer receives a submission email.' );
penalis_assert( in_array( 'admin@example.com', $submit_recipients, true ), 'Submission email is also addressed to admin_email.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][0][1], 'Karya Tulis Baru' ), 'Submission email has the new-submission subject.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][0][2], 'Malam di Pelabuhan' ), 'Submission email names the article title.' );
penalis_assert(
	false === strpos( $GLOBALS['penalis_test_mail'][0][2], 'RAHASIA_ISI_ARTIKEL_PRIVAT_YANG_TIDAK_BOLEH_BOCOR' ),
	'Submission email never includes private post_content.'
);
penalis_same( 1, Penalis_Editorial_Notifications::count_unread( 20 ), 'Administrator receives one unread dashboard notification on submit.' );
penalis_same( 1, Penalis_Editorial_Notifications::count_unread( 21 ), 'Editor reviewer receives one unread dashboard notification on submit.' );
penalis_same( 1, Penalis_Editorial_Notifications::count_unread( 10 ), 'Submitting writer receives one submission confirmation notification.' );
penalis_same( 0, Penalis_Editorial_Notifications::count_unread( 11 ), 'Another writer receives no notification on submit.' );

$admin_notifs = Penalis_Editorial_Notifications::get_for_user( 20 );
penalis_same( 1, count( $admin_notifs ), 'Administrator notification list has one entry.' );
penalis_same( Penalis_Editorial_Policy::ACTION_SUBMIT, $admin_notifs[0]['type'], 'Admin notification type is submit.' );
penalis_assert(
	false !== strpos( $admin_notifs[0]['reviewUrl'], 'page=penalis-review' ) && false !== strpos( $admin_notifs[0]['reviewUrl'], 'post_id=600' ),
	'Admin notification links to the wp-admin editorial review detail view.'
);
penalis_assert(
	false === strpos( $admin_notifs[0]['targetUrl'], 'penalis_focus' ),
	'A submission notification without feedback does not deep-link to the revision notes.'
);

// 2. Request changes: emails the author only, records writer notification with editor link.
Penalis_Editorial_Workflow::apply(
	600,
	Penalis_Editorial_Policy::ACTION_REQUEST_CHANGES,
	array(
		'actor_id'       => 20,
		'feedback'       => 'Mohon rapikan bait kedua.',
		'expected_cycle' => 1,
	)
);
penalis_same( 4, count( $GLOBALS['penalis_test_mail'] ), 'Requesting changes sends an email to the writer.' );
penalis_same( 'user10@example.com', $GLOBALS['penalis_test_mail'][3][0], 'Requested-changes email goes only to the article owner.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][3][2], 'Mohon rapikan bait kedua.' ), 'Requested-changes email includes the reviewer feedback.' );
penalis_assert(
	false === strpos( $GLOBALS['penalis_test_mail'][3][2], 'RAHASIA_ISI_ARTIKEL_PRIVAT_YANG_TIDAK_BOLEH_BOCOR' ),
	'Requested-changes email never includes private post_content.'
);
penalis_same( 2, Penalis_Editorial_Notifications::count_unread( 10 ), 'Writer has two unread notifications after requested changes.' );
penalis_same( 0, Penalis_Editorial_Notifications::count_unread( 11 ), 'Other writer still has zero notifications.' );

$writer_notifs = Penalis_Editorial_Notifications::get_for_user( 10 );
penalis_same( Penalis_Editorial_Policy::ACTION_REQUEST_CHANGES, $writer_notifs[0]['type'], 'Newest writer notification type is request_changes.' );
penalis_assert(
	false !== strpos( $writer_notifs[0]['targetUrl'], 'view=editor' ) && false !== strpos( $writer_notifs[0]['targetUrl'], 'id=600' ),
	'Writer notification links directly to the dashboard editor for the article.'
);
penalis_assert(
	false !== strpos( $writer_notifs[0]['targetUrl'], 'penalis_focus=feedback' ),
	'A requested-changes notification deep-links to the revision notes panel.'
);
penalis_same( '', $writer_notifs[0]['reviewUrl'], 'Non-admin writer notification does not expose an admin reviewUrl.' );

// 3. Resubmit: emails reviewers, records admin + owner resubmit notifications.
Penalis_Editorial_Workflow::apply( 600, Penalis_Editorial_Policy::ACTION_RESUBMIT, array( 'actor_id' => 10 ) );
penalis_same( 7, count( $GLOBALS['penalis_test_mail'] ), 'Resubmitting sends individual emails to all reviewers.' );
$resubmit_recipients = array(
	$GLOBALS['penalis_test_mail'][4][0],
	$GLOBALS['penalis_test_mail'][5][0],
	$GLOBALS['penalis_test_mail'][6][0],
);
penalis_assert( in_array( 'user20@example.com', $resubmit_recipients, true ), 'Administrator receives resubmission email.' );
penalis_assert( in_array( 'user21@example.com', $resubmit_recipients, true ), 'Editor receives resubmission email.' );
penalis_assert( in_array( 'admin@example.com', $resubmit_recipients, true ), 'admin_email receives resubmission email.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][4][1], 'Revisi Karya Tulis Menunggu Review' ), 'Resubmission email has the resubmission subject.' );
penalis_same( 2, Penalis_Editorial_Notifications::count_unread( 20 ), 'Administrator now has two unread notifications.' );
penalis_same( 3, Penalis_Editorial_Notifications::count_unread( 10 ), 'Writer now has three unread notifications.' );

// 4. Reject: emails author, records writer reject notification.
Penalis_Editorial_Workflow::apply(
	600,
	Penalis_Editorial_Policy::ACTION_REJECT,
	array(
		'actor_id'       => 20,
		'feedback'       => 'Tema belum sesuai kurasi bulan ini.',
		'expected_cycle' => 2,
	)
);
penalis_same( 8, count( $GLOBALS['penalis_test_mail'] ), 'Rejecting sends an email to the writer.' );
penalis_same( 'user10@example.com', $GLOBALS['penalis_test_mail'][7][0], 'Rejection email goes only to the article owner.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][7][2], 'Tema belum sesuai kurasi bulan ini.' ), 'Rejection email includes the feedback.' );
penalis_same( 4, Penalis_Editorial_Notifications::count_unread( 10 ), 'Writer now has four unread notifications.' );

// 5. Reopen: emails author, records writer reopen notification.
Penalis_Editorial_Workflow::apply( 600, Penalis_Editorial_Policy::ACTION_REOPEN, array( 'actor_id' => 20 ) );
penalis_same( 9, count( $GLOBALS['penalis_test_mail'] ), 'Reopening sends an email to the writer.' );
penalis_same( 'user10@example.com', $GLOBALS['penalis_test_mail'][8][0], 'Reopen email goes only to the article owner.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][8][1], 'Dibuka Kembali' ), 'Reopen email has the reopen subject.' );
penalis_same( 5, Penalis_Editorial_Notifications::count_unread( 10 ), 'Writer now has five unread notifications.' );

// 6. Resubmit and Approve (publication): emails author with public link, records writer approve notification.
Penalis_Editorial_Workflow::apply( 600, Penalis_Editorial_Policy::ACTION_RESUBMIT, array( 'actor_id' => 10 ) );
Penalis_Editorial_Workflow::apply(
	600,
	Penalis_Editorial_Policy::ACTION_APPROVE,
	array(
		'actor_id'       => 20,
		'feedback'       => 'Selamat, karya siap tayang.',
		'expected_cycle' => 3,
	)
);
penalis_same( 13, count( $GLOBALS['penalis_test_mail'] ), 'Resubmit (3) + approve (1) sends four more emails.' );
penalis_same( 'user10@example.com', $GLOBALS['penalis_test_mail'][12][0], 'Publication email goes to the article owner.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][12][1], 'Telah Terbit' ), 'Publication email has the published subject.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][12][2], 'Selamat, karya siap tayang.' ), 'Publication email includes optional approval note.' );
penalis_same( 7, Penalis_Editorial_Notifications::count_unread( 10 ), 'Writer now has seven unread notifications.' );

// REST notifications list and read/unread mutations for the writer.
$GLOBALS['penalis_test_current_user'] = 10;
$notif_resp = Penalis_Rest_Api::list_notifications();
penalis_assert( $notif_resp instanceof WP_REST_Response, 'GET /notifications returns a REST response.' );
$notif_data = $notif_resp->get_data();
penalis_same( 7, $notif_data['unreadCount'], 'REST payload reports 7 unread notifications.' );
penalis_same( 7, count( $notif_data['items'] ), 'REST payload returns 7 notification items.' );
penalis_same( Penalis_Editorial_Policy::ACTION_APPROVE, $notif_data['items'][0]['type'], 'Newest notification is approve.' );

$first_notif_id = $notif_data['items'][0]['id'];
$mark_one_resp  = Penalis_Rest_Api::mark_notifications_read(
	new WP_REST_Request( 'POST', '/penalis/v1/notifications/' . $first_notif_id . '/read', array( 'id' => $first_notif_id ) )
);
$mark_one_data = $mark_one_resp->get_data();
penalis_same( 6, $mark_one_data['unreadCount'], 'Marking one notification read reduces unreadCount to 6.' );
penalis_assert( true === $mark_one_data['items'][0]['isRead'], 'Marked notification reports isRead = true.' );

$mark_all_resp = Penalis_Rest_Api::mark_notifications_read( new WP_REST_Request( 'POST', '/penalis/v1/notifications/read' ) );
$mark_all_data = $mark_all_resp->get_data();
penalis_same( 0, $mark_all_data['unreadCount'], 'Marking all notifications read reduces unreadCount to 0.' );

// Cross-recipient isolation: even if a notification entry for writer 10's private article is
// injected into writer 11's user meta, writer 11 cannot see or count it.
penalis_editorial_post( 601, 10, 'pending' );
$GLOBALS['penalis_test_posts'][601]->post_title = 'Judul Rahasia Penulis 10';
update_user_meta(
	11,
	Penalis_Editorial_Policy::META_NOTIFICATIONS,
	array(
		array(
			'id'         => 'notif_leaked',
			'type'       => Penalis_Editorial_Policy::ACTION_REQUEST_CHANGES,
			'article_id' => 601,
			'message'    => 'Judul Rahasia Penulis 10 perlu revisi.',
			'created_at' => 1700000500,
			'read_at'    => 0,
		),
	)
);
penalis_same( 0, Penalis_Editorial_Notifications::count_unread( 11 ), 'Cross-writer notification is filtered out of unread counts.' );
penalis_same( array(), Penalis_Editorial_Notifications::get_for_user( 11 ), 'Cross-writer notification is never returned to another writer.' );

// Mail failure handling: when wp_mail fails, the editorial transition and dashboard notification
// still succeed, and the email failure marker is recorded on the author's account.
$GLOBALS['penalis_test_mail_fails'] = true;
penalis_editorial_post( 602, 10, 'draft' );
$GLOBALS['penalis_test_posts'][602]->post_title   = 'Puisi Saat Server Email Gangguan';
$GLOBALS['penalis_test_posts'][602]->post_content = '<p>Isi puisi lengkap.</p>';

$submit_with_mail_fail = Penalis_Editorial_Workflow::apply( 602, Penalis_Editorial_Policy::ACTION_SUBMIT, array( 'actor_id' => 10 ) );
penalis_assert( ! is_wp_error( $submit_with_mail_fail ), 'Submission succeeds even when wp_mail fails.' );
penalis_same(
	Penalis_Editorial_Policy::STATE_PENDING_REVIEW,
	Penalis_Editorial_Workflow::get_state( 602 ),
	'Post transitions to pending_review despite mail failure.'
);
penalis_same(
	'editorial_submit',
	(string) get_user_meta( 10, Penalis_Account_Status::META_MAIL_CONTEXT, true ),
	'Mail failure on submit records the editorial_submit failure context on the author.'
);

$decision_with_mail_fail = Penalis_Editorial_Workflow::apply(
	602,
	Penalis_Editorial_Policy::ACTION_REQUEST_CHANGES,
	array(
		'actor_id'       => 20,
		'feedback'       => 'Revisi saat email gagal.',
		'expected_cycle' => 1,
	)
);
penalis_assert( ! is_wp_error( $decision_with_mail_fail ), 'Editorial decision succeeds even when wp_mail fails.' );
penalis_same(
	Penalis_Editorial_Policy::STATE_CHANGES_REQUESTED,
	Penalis_Editorial_Workflow::get_state( 602 ),
	'Post transitions to changes_requested despite mail failure.'
);
penalis_same(
	'editorial_request_changes',
	(string) get_user_meta( 10, Penalis_Account_Status::META_MAIL_CONTEXT, true ),
	'Mail failure on request_changes records the editorial_request_changes context on the author.'
);
penalis_same( 2, Penalis_Editorial_Notifications::count_unread( 10 ), 'Dashboard notifications are still recorded when wp_mail fails.' );
unset( $GLOBALS['penalis_test_mail_fails'] );

/* -------------------------------------------------------------------------
 * Notification concurrency
 * ---------------------------------------------------------------------- */

/*
 * Notifications live in one serialized user-meta array, so every read-modify-
 * write cycle must run inside a per-user advisory lock. Without it, two
 * submissions for the same reviewer in the same second both read the same
 * snapshot and the later write erases the earlier notification, while the
 * email for the lost entry has already been sent.
 */

penalis_reset();
$GLOBALS['wpdb'] = new Penalis_Test_WPDB();
penalis_editorial_writer( 60 );
penalis_editorial_post( 700, 60, 'draft' );
$GLOBALS['penalis_test_posts'][700]->post_title = 'Judul Notifikasi Bersamaan';

$GLOBALS['penalis_test_db_events'] = array();
penalis_assert(
	Penalis_Editorial_Notifications::record_for_user( 60, 700, Penalis_Editorial_Policy::ACTION_SUBMIT ),
	'A submission notification is stored for the article owner.'
);
penalis_same(
	array( 'lock', 'meta:' . Penalis_Editorial_Policy::META_NOTIFICATIONS, 'unlock' ),
	$GLOBALS['penalis_test_db_events'],
	'Recording a notification reads and writes the stored list inside the per-user advisory lock.'
);

$GLOBALS['penalis_test_lock_queries'] = array();
Penalis_Editorial_Notifications::record_for_user( 60, 700, Penalis_Editorial_Policy::ACTION_RESUBMIT );
$owner_lock_query = isset( $GLOBALS['penalis_test_lock_queries'][0] ) ? (string) $GLOBALS['penalis_test_lock_queries'][0] : '';
penalis_assert(
	false !== strpos( $owner_lock_query, 'penalis_notif_' ),
	'Notification writes take a Penalis notification advisory lock.'
);

// The lock name is scoped per recipient, so two reviewers never serialize on
// each other's notification list.
$GLOBALS['penalis_test_lock_queries'] = array();
penalis_editorial_writer( 61 );
penalis_editorial_post( 701, 61, 'draft' );
Penalis_Editorial_Notifications::record_for_user( 61, 701, Penalis_Editorial_Policy::ACTION_SUBMIT );
$other_lock_query = isset( $GLOBALS['penalis_test_lock_queries'][0] ) ? (string) $GLOBALS['penalis_test_lock_queries'][0] : '';
penalis_assert(
	'' !== $owner_lock_query && '' !== $other_lock_query && $owner_lock_query !== $other_lock_query,
	'Each recipient serializes notification writes on their own advisory lock.'
);
unset( $GLOBALS['penalis_test_lock_queries'] );

// Two notifications recorded in the same second for the same post and action
// must both survive and must carry distinct IDs.
$GLOBALS['penalis_test_db_events'] = array();
Penalis_Editorial_Notifications::record_for_user( 60, 700, Penalis_Editorial_Policy::ACTION_REOPEN );
$notif_ids = array();
foreach ( Penalis_Editorial_Notifications::get_raw_for_user( 60 ) as $notif_entry ) {
	$notif_ids[] = $notif_entry['id'];
}
penalis_same( 3, count( $notif_ids ), 'Every recorded notification is preserved instead of overwriting the previous one.' );
penalis_same( 3, count( array_unique( $notif_ids ) ), 'Notification IDs stay unique within the same second.' );

/*
 * The decisive regression: another request commits a notification for the same
 * recipient between our initial read and the lock grant. Because the list is
 * re-read inside the lock, both entries survive; a read-before-lock
 * implementation would write back the stale snapshot and lose the concurrent
 * notification even though its email was already delivered.
 */
$GLOBALS['penalis_test_on_lock'] = static function () {
	$existing   = get_user_meta( 60, Penalis_Editorial_Policy::META_NOTIFICATIONS, true );
	$existing   = is_array( $existing ) ? $existing : array();
	$existing[] = array(
		'id'         => 'notif_concurrent_request',
		'type'       => Penalis_Editorial_Policy::ACTION_SUBMIT,
		'article_id' => 700,
		'message'    => 'Notifikasi dari request lain.',
		'created_at' => 1700000600,
		'read_at'    => 0,
	);

	update_user_meta( 60, Penalis_Editorial_Policy::META_NOTIFICATIONS, $existing );
};

Penalis_Editorial_Notifications::record_for_user( 60, 700, Penalis_Editorial_Policy::ACTION_APPROVE );
unset( $GLOBALS['penalis_test_on_lock'] );

$concurrent_ids = array();
foreach ( Penalis_Editorial_Notifications::get_raw_for_user( 60 ) as $notif_entry ) {
	$concurrent_ids[] = $notif_entry['id'];
}
penalis_same( 5, count( $concurrent_ids ), 'A notification committed before the lock grant is preserved.' );
penalis_assert(
	in_array( 'notif_concurrent_request', $concurrent_ids, true ),
	'The concurrently written notification is never clobbered by the lock holder.'
);

// A lock that cannot be acquired must not fall back to an unlocked write.
$notif_before = get_user_meta( 60, Penalis_Editorial_Policy::META_NOTIFICATIONS, true );
$GLOBALS['penalis_test_lock_available'] = false;
penalis_assert(
	false === Penalis_Editorial_Notifications::record_for_user( 60, 700, Penalis_Editorial_Policy::ACTION_REQUEST_CHANGES ),
	'A busy notification lock reports that nothing was stored.'
);
unset( $GLOBALS['penalis_test_lock_available'] );
penalis_same(
	$notif_before,
	get_user_meta( 60, Penalis_Editorial_Policy::META_NOTIFICATIONS, true ),
	'A busy notification lock leaves the stored list untouched.'
);

// Read receipts use the same lock, so they cannot revert a concurrent append.
$GLOBALS['penalis_test_db_events'] = array();
$marked_read = Penalis_Editorial_Notifications::mark_read( 60 );
penalis_same( 0, $marked_read['unreadCount'], 'Marking all notifications read clears the unread count.' );
penalis_same(
	array( 'lock', 'meta:' . Penalis_Editorial_Policy::META_NOTIFICATIONS, 'unlock' ),
	$GLOBALS['penalis_test_db_events'],
	'Marking notifications read rewrites the stored list inside the per-user advisory lock.'
);

$GLOBALS['penalis_test_db_events'] = array();
$GLOBALS['penalis_test_lock_available'] = false;
$busy_read = Penalis_Editorial_Notifications::mark_read( 60, 'notif_any' );
unset( $GLOBALS['penalis_test_lock_available'] );
penalis_same(
	array( 'lock' ),
	$GLOBALS['penalis_test_db_events'],
	'A busy notification lock performs no unlocked write and releases nothing on read receipts.'
);
penalis_same( 0, $busy_read['unreadCount'], 'A busy read receipt reports the unchanged unread count.' );
unset( $GLOBALS['penalis_test_db_events'] );

/* -------------------------------------------------------------------------
 * Self-service registration verification, legacy activation, and Instagram REST profile
 * ---------------------------------------------------------------------- */

penalis_reset();
$GLOBALS['penalis_test_users'][50] = new WP_User( 50, array( 'subscriber' ) );
Penalis_Account_Status::initialize_pending( 50 );
Penalis_Account_Status::set_instagram( 50, '@penalis.komunitas' );
$GLOBALS['wpdb'] = new Penalis_Test_WPDB();
$verify_challenge = Penalis_Otp::issue( 'registration', 50, 'user50@example.com' );
penalis_assert( ! is_wp_error( $verify_challenge ), 'A registration challenge is issued for the new account.' );
$verify_code   = penalis_last_code();
$verify_result = Penalis_Registration::verify( $verify_challenge['challenge_id'], $verify_code );
penalis_assert( ! is_wp_error( $verify_result ), 'Email verification succeeds.' );
penalis_same( Penalis_Policy::STATUS_ACTIVE, $verify_result['status'], 'Email verification response reports active status.' );
penalis_same( Penalis_Policy::STATUS_ACTIVE, Penalis_Account_Status::get_status( 50 ), 'Verified user account is immediately active.' );
penalis_assert( Penalis_Account_Status::can_write( 50 ), 'Verified user can write immediately without admin approval.' );
penalis_same( 2, count( $GLOBALS['penalis_test_mail'] ), 'Verification sends the code and the active writer notification email.' );
penalis_same( 'user50@example.com', $GLOBALS['penalis_test_mail'][1][0], 'Active notification is sent to the verified writer, not admin.' );

// A consumed code cannot be replayed.
$replay = Penalis_Registration::verify( $verify_challenge['challenge_id'], $verify_code );
penalis_assert( is_wp_error( $replay ), 'A consumed verification code cannot be replayed.' );

// Self-service legacy activation immediately activates the account.
penalis_reset();
$GLOBALS['wpdb'] = new Penalis_Test_WPDB();
$GLOBALS['penalis_test_users'][51] = new WP_User( 51, array( 'contributor' ) );
$legacy_challenge = Penalis_Otp::issue( 'legacy', 51, 'user51@example.com' );
penalis_assert( ! is_wp_error( $legacy_challenge ), 'A legacy activation challenge is issued.' );
$legacy_result = Penalis_Legacy_Activation::activate(
	array(
		'challenge_id' => $legacy_challenge['challenge_id'],
		'code'         => penalis_last_code(),
		'password'     => 'twelve chars password',
	)
);
penalis_assert( ! is_wp_error( $legacy_result ), 'Legacy self-service activation succeeds.' );
penalis_same( Penalis_Policy::STATUS_ACTIVE, $legacy_result['status'], 'Legacy activation response reports active status.' );
penalis_same( Penalis_Policy::STATUS_ACTIVE, Penalis_Account_Status::get_status( 51 ), 'Activated legacy account is immediately active.' );
penalis_assert( Penalis_Account_Status::can_write( 51 ), 'Activated legacy account can write immediately.' );
penalis_same( 2, count( $GLOBALS['penalis_test_mail'] ), 'Legacy activation sends the code and the active writer notification email.' );

// A weak password is rejected before the code is consumed.
penalis_reset();
$GLOBALS['wpdb'] = new Penalis_Test_WPDB();
$GLOBALS['penalis_test_users'][53] = new WP_User( 53, array( 'contributor' ) );
$weak_challenge = Penalis_Otp::issue( 'legacy', 53, 'user53@example.com' );
$weak_result    = Penalis_Legacy_Activation::activate(
	array(
		'challenge_id' => $weak_challenge['challenge_id'],
		'code'         => penalis_last_code(),
		'password'     => 'short',
	)
);
penalis_assert( is_wp_error( $weak_result ), 'A weak password is rejected.' );
penalis_assert( is_array( get_user_meta( 53, '_penalis_otp_legacy', true ) ), 'A rejected password does not consume the code.' );

// REST profile endpoint updates and normalizes Instagram.
penalis_reset();
$GLOBALS['wpdb'] = new Penalis_Test_WPDB();
penalis_auth_writer( 52 );
Penalis_Account_Status::set_instagram( 52, '@awal_ig' );
penalis_same( 'awal_ig', Penalis_Account_Status::get_instagram( 52 ), 'Initial Instagram handle is stored without leading @.' );
$GLOBALS['penalis_test_current_user'] = 52;

$account_resp = Penalis_Rest_Api::get_account();
penalis_assert( $account_resp instanceof WP_REST_Response, 'GET /account returns a response.' );
penalis_same( 'awal_ig', $account_resp->get_data()['instagram'], 'GET /account includes the normalized Instagram handle.' );

$profile_resp = Penalis_Rest_Api::update_profile(
	new WP_REST_Request(
		'POST',
		'/penalis/v1/account/profile',
		array(
			'display_name' => 'Penulis 52',
			'description'  => 'Menulis puisi.',
			'instagram'    => '  @penulis.baru_52  ',
		)
	)
);
penalis_assert( $profile_resp instanceof WP_REST_Response, 'POST /account/profile with Instagram succeeds.' );
penalis_same( 'penulis.baru_52', $profile_resp->get_data()['instagram'], 'Profile response returns the updated normalized Instagram handle.' );
penalis_same( 'penulis.baru_52', Penalis_Account_Status::get_instagram( 52 ), 'Instagram handle is persisted in user meta.' );

$invalid_ig_resp = Penalis_Rest_Api::update_profile(
	new WP_REST_Request(
		'POST',
		'/penalis/v1/account/profile',
		array(
			'instagram' => 'invalid handle!',
		)
	)
);
penalis_assert( is_wp_error( $invalid_ig_resp ), 'POST /account/profile with invalid Instagram fails.' );
penalis_assert( isset( $invalid_ig_resp->get_error_data()['fields']['instagram'] ), 'Field error is attached to instagram.' );

/* -------------------------------------------------------------------------
 * Transactional email settings & Markdown formatting
 * ---------------------------------------------------------------------- */

penalis_reset();

// 1. Penalis_Email_Template Markdown rendering
$html_link = Penalis_Email_Template::render( 'Yuk bergabung ke [WhatsApp Group](https://chat.whatsapp.com/test) sekarang.' );
penalis_assert( false !== strpos( $html_link, 'href="https://chat.whatsapp.com/test"' ), 'Markdown link href is properly rendered in email HTML.' );
penalis_assert( false !== strpos( $html_link, '>WhatsApp Group</a>' ), 'Markdown link label is properly rendered.' );

$html_bold = Penalis_Email_Template::render( 'Karya tulismu yang berjudul **Testing Bold** sudah terbit.' );
penalis_assert( false !== strpos( $html_bold, '<strong>Testing Bold</strong>' ), 'Markdown bold is rendered with strong tag.' );

$html_button = Penalis_Email_Template::render( "[Baca Tulisanmu](https://penalis.com/karya/testing)" );
penalis_assert( false !== strpos( $html_button, 'Baca Tulisanmu' ), 'Standalone markdown link renders button text.' );
penalis_assert( false !== strpos( $html_button, 'href="https://penalis.com/karya/testing"' ), 'Standalone markdown link renders button URL.' );
penalis_assert( false !== strpos( $html_button, '<table role="presentation"' ), 'Standalone markdown link renders as styled CTA button table.' );

$html_raw_url = Penalis_Email_Template::render( 'Kunjungi https://penalis.com/panduan untuk info.' );
penalis_assert( false !== strpos( $html_raw_url, 'href="https://penalis.com/panduan"' ), 'Raw URLs are converted to clickable links.' );

$html_safe = Penalis_Email_Template::render( '[Klik Disini](javascript:alert(1))' );
penalis_assert( false === strpos( $html_safe, 'href="javascript:' ), 'Unsafe link scheme in markdown is rejected.' );

$html_otp_box = Penalis_Email_Template::render( "Kode verifikasi kamu:\n\n779137\n\nBerlaku 10 menit." );
penalis_assert( false !== strpos( $html_otp_box, 'user-select:all' ) && false !== strpos( $html_otp_box, '>779137</p>' ), 'Standalone six-digit OTP code renders as a highlighted code box.' );

$html_inline_digits = Penalis_Email_Template::render( 'Nomor referensi 123456 bukan kode OTP.' );
penalis_assert( false === strpos( $html_inline_digits, 'user-select:all' ), 'Inline six-digit numbers inside prose are not promoted to an OTP box.' );

// 2. Penalis_Email_Settings registry & capabilities
penalis_same( 19, count( Penalis_Email_Settings::get_registry() ), 'There are exactly 19 configurable email templates in the registry.' );
penalis_assert( isset( Penalis_Email_Settings::get_registry()['password_change'] ), 'The security password_change template is registered.' );
penalis_assert( isset( Penalis_Email_Settings::get_registry()['admin_password_change'] ), 'The security admin_password_change template is registered.' );

$admin_user  = new WP_User( 100, array( 'administrator' ) );
$editor_user = new WP_User( 101, array( 'editor' ) );
$writer_user = new WP_User( 102, array( 'penalis_writer' ) );
$GLOBALS['penalis_test_users'][100] = $admin_user;
$GLOBALS['penalis_test_users'][101] = $editor_user;
$GLOBALS['penalis_test_users'][102] = $writer_user;

$GLOBALS['penalis_test_current_user'] = 100;
penalis_assert( Penalis_Email_Settings::can_manage(), 'Administrator with manage_options can manage email settings.' );

$GLOBALS['penalis_test_current_user'] = 101;
penalis_assert( ! Penalis_Email_Settings::can_manage(), 'Editor without manage_options cannot manage email settings.' );

$GLOBALS['penalis_test_current_user'] = 102;
penalis_assert( ! Penalis_Email_Settings::can_manage(), 'Writer cannot manage email settings.' );

$GLOBALS['penalis_test_current_user'] = 0;
penalis_assert( ! Penalis_Email_Settings::can_manage(), 'Logged-out user cannot manage email settings.' );

// 3. Default template retrieval and rendering
$default_reg = Penalis_Email_Settings::get_template( 'otp_registration' );
penalis_same( '[Penalis] Verifikasi pendaftaran', $default_reg['subject'], 'Default registration OTP subject matches specification.' );
penalis_assert( false !== strpos( $default_reg['body'], '{kode_otp}' ), 'Default registration OTP body includes {kode_otp}.' );
penalis_assert( false !== strpos( $default_reg['footer'], 'admin@penalis.com' ), 'Default registration OTP footer includes support email.' );

$rendered_reg = Penalis_Email_Settings::render(
	'otp_registration',
	array(
		'{kode_otp}'           => '123456',
		'{menit_berlaku}'      => '10',
		'{maksimal_percobaan}' => '5',
		'{nama_penulis}'       => 'Penulis Uji',
	)
);
penalis_same( '[Penalis] Verifikasi pendaftaran', $rendered_reg['subject'], 'Rendered default subject is clean.' );
penalis_assert( false !== strpos( $rendered_reg['body'], '123456' ), 'Rendered body replaces {kode_otp} with actual code.' );
penalis_assert( false === strpos( $rendered_reg['body'], '{kode_otp}' ), 'No unresolved placeholder remains in body.' );
penalis_assert( false !== strpos( $rendered_reg['footer'], 'admin@penalis.com' ), 'Rendered footer preserves contact copy.' );

// 4. Custom template saving, overriding, and placeholder substitution
update_option(
	Penalis_Email_Settings::OPTION_NAME,
	array(
		'editorial_approve' => array(
			'subject' => 'Selamat {nama_penulis}! Karya {judul_karya} Terbit!',
			'body'    => "Halo {nama_penulis},\n\nKarya tulismu **{judul_karya}** sudah terbit!\n\n[Baca Tulisanmu]({link_karya})\n\nGabung ke [WhatsApp Group](https://chat.whatsapp.com/test) ya!\n\nSalam,\n**Penalis**",
			'footer'  => 'Email resmi kurasi Penalis untuk {nama_penulis}.',
		),
	)
);

$custom_appr = Penalis_Email_Settings::get_template( 'editorial_approve' );
penalis_same( 'Selamat {nama_penulis}! Karya {judul_karya} Terbit!', $custom_appr['subject'], 'Custom subject is retrieved from option.' );
penalis_assert( false !== strpos( $custom_appr['body'], 'WhatsApp Group' ), 'Custom body is retrieved from option.' );
penalis_same( 'Email resmi kurasi Penalis untuk {nama_penulis}.', $custom_appr['footer'], 'Custom footer is retrieved from option.' );

$rendered_appr = Penalis_Email_Settings::render(
	'editorial_approve',
	array(
		'{nama_penulis}' => 'Erlandzzz',
		'{judul_karya}'  => 'Testing Deleted Soon',
		'{link_karya}'   => 'https://penalis.com/testing-deleted-soon/',
	)
);
penalis_same( 'Selamat Erlandzzz! Karya Testing Deleted Soon Terbit!', $rendered_appr['subject'], 'Variables in custom subject are substituted.' );
penalis_assert( false !== strpos( $rendered_appr['body'], 'Testing Deleted Soon' ), 'Variables in custom body are substituted.' );
penalis_same( 'Email resmi kurasi Penalis untuk Erlandzzz.', $rendered_appr['footer'], 'Variables in custom footer are substituted.' );

// Check full HTML output of customized email with Markdown links and CTA button
$full_html = Penalis_Email_Template::render( $rendered_appr['body'], $rendered_appr['subject'], $rendered_appr['footer'] );
penalis_assert( false !== strpos( $full_html, '<strong>Testing Deleted Soon</strong>' ), 'Custom body bold Markdown is rendered.' );
penalis_assert( false !== strpos( $full_html, 'href="https://chat.whatsapp.com/test"' ), 'Custom body WhatsApp Markdown link is rendered.' );
penalis_assert( false !== strpos( $full_html, 'href="https://penalis.com/testing-deleted-soon/"' ), 'Custom body CTA link is rendered.' );
penalis_assert( false !== strpos( $full_html, 'Baca Tulisanmu' ), 'Custom body CTA button label is rendered.' );
penalis_assert( false !== strpos( $full_html, 'Email resmi kurasi Penalis untuk Erlandzzz.' ), 'Custom contextual footer is rendered in HTML.' );

// 5. Safety-Net for required secret placeholders
update_option(
	Penalis_Email_Settings::OPTION_NAME,
	array(
		'otp_registration' => array(
			'subject' => 'Verifikasi Akun Baru',
			'body'    => 'Halo, selamat datang di Penalis! Silakan konfirmasi akunmu.', // Missing {kode_otp}!
			'footer'  => 'Footer aman.',
		),
		'password_reset'   => array(
			'subject' => 'Atur Ulang Sandi',
			'body'    => 'Klik tombol untuk reset password akun kamu.', // Missing {link_reset_password}!
			'footer'  => 'Footer reset.',
		),
	)
);

$safety_otp = Penalis_Email_Settings::render(
	'otp_registration',
	array(
		'{kode_otp}' => '987654',
	)
);
penalis_assert( false !== strpos( $safety_otp['body'], '987654' ), 'Safety net auto-appends missing {kode_otp} to rendered body.' );

$safety_pwd = Penalis_Email_Settings::render(
	'password_reset',
	array(
		'{link_reset_password}' => 'https://penalis.com/dashboard/?action=reset&key=secret123',
	)
);
penalis_assert( false !== strpos( $safety_pwd['body'], 'https://penalis.com/dashboard/?action=reset&key=secret123' ), 'Safety net auto-appends missing {link_reset_password} to rendered body.' );

// 6. Reset single and reset all
Penalis_Email_Settings::reset_single( 'otp_registration' );
$after_single = Penalis_Email_Settings::get_template( 'otp_registration' );
penalis_same( '[Penalis] Verifikasi pendaftaran', $after_single['subject'], 'Reset single reverts template to default.' );

$still_custom = Penalis_Email_Settings::get_template( 'password_reset' );
penalis_same( 'Atur Ulang Sandi', $still_custom['subject'], 'Reset single leaves other custom templates intact.' );

Penalis_Email_Settings::reset_all();
$after_all = Penalis_Email_Settings::get_template( 'password_reset' );
penalis_same( '[{nama_situs}] Reset Password Kamu', $after_all['subject'], 'Reset all reverts all templates to plugin defaults.' );

/* -------------------------------------------------------------------------
 * Admin pagination component
 * ---------------------------------------------------------------------- */

// 1. First page of multi-page list.
ob_start();
Penalis_Admin::render_pagination( 381, 20, 1, 'https://example.com/admin.php?page=penalis-review' );
$p1_html = ob_get_clean();

penalis_assert( false !== strpos( $p1_html, 'class="tablenav bottom"' ), 'Pagination renders tablenav bottom container.' );
penalis_assert( false !== strpos( $p1_html, '381 item' ), 'Pagination renders total item count.' );
penalis_assert( false !== strpos( $p1_html, 'tablenav-pages-navspan button disabled' ), 'First page has disabled prev buttons.' );
penalis_assert( false !== strpos( $p1_html, '<span class="current-page">1</span>' ), 'Current page indicator renders page 1.' );
penalis_assert( false !== strpos( $p1_html, '<span class="total-pages">20</span>' ), 'Total pages indicator renders 20.' );
penalis_assert( false !== strpos( $p1_html, 'class="next-page button"' ), 'Next page button is active.' );
penalis_assert( false !== strpos( $p1_html, 'paged=2' ), 'Next page button links to page 2.' );
penalis_assert( false !== strpos( $p1_html, 'paged=20' ), 'Last page button links to page 20.' );

// 2. Middle page of multi-page list.
ob_start();
Penalis_Admin::render_pagination( 381, 20, 5, 'https://example.com/admin.php?page=penalis-review' );
$p5_html = ob_get_clean();

penalis_assert( false !== strpos( $p5_html, 'class="first-page button"' ), 'Middle page has active first-page link.' );
penalis_assert( false !== strpos( $p5_html, 'class="prev-page button"' ), 'Middle page has active prev-page link.' );
penalis_assert( false !== strpos( $p5_html, 'paged=4' ), 'Prev page link points to page 4.' );
penalis_assert( false !== strpos( $p5_html, '<span class="current-page">5</span>' ), 'Current page indicator renders page 5.' );
penalis_assert( false !== strpos( $p5_html, 'paged=6' ), 'Next page link points to page 6.' );

// 3. Last page of multi-page list.
ob_start();
Penalis_Admin::render_pagination( 381, 20, 20, 'https://example.com/admin.php?page=penalis-review' );
$p20_html = ob_get_clean();

penalis_assert( false !== strpos( $p20_html, '<span class="current-page">20</span>' ), 'Current page indicator renders page 20.' );
penalis_assert( false === strpos( $p20_html, 'class="next-page button"' ), 'Last page does not have active next link.' );
penalis_assert( false === strpos( $p20_html, 'class="last-page button"' ), 'Last page does not have active last link.' );

// 4. Single page list (items <= per_page).
ob_start();
Penalis_Admin::render_pagination( 15, 20, 1, 'https://example.com/admin.php?page=penalis-writers' );
$single_html = ob_get_clean();

penalis_assert( false !== strpos( $single_html, 'tablenav-pages one-page' ), 'Single page list uses one-page class.' );
penalis_assert( false !== strpos( $single_html, '15 item' ), 'Single page list displays item count.' );
penalis_assert( false === strpos( $single_html, 'pagination-links' ), 'Single page list does not render navigation buttons.' );

// 5. Empty list.
ob_start();
Penalis_Admin::render_pagination( 0, 20, 1, 'https://example.com/admin.php?page=penalis-writers' );
$empty_html = ob_get_clean();

penalis_same( '', trim( $empty_html ), 'Empty list renders no pagination markup.' );

/* -------------------------------------------------------------------------
 * Registration duplicate and collision handling
 * ---------------------------------------------------------------------- */

penalis_reset();
$GLOBALS['penalis_test_options']['penalis_registration_enabled'] = '1';
$GLOBALS['penalis_test_users'][200]                             = new WP_User( 200, array( 'penalis_writer' ) );
$GLOBALS['penalis_test_users'][200]->user_login                 = 'penulis_aktif';
$GLOBALS['penalis_test_users'][200]->user_email                 = 'aktif@example.com';
$GLOBALS['penalis_test_users'][200]->display_name               = 'Penulis Aktif';
Penalis_Account_Status::transition( 200, Penalis_Policy::STATUS_ACTIVE, 'test', 0 );

$GLOBALS['penalis_test_users'][201]               = new WP_User( 201, array( 'contributor' ) );
$GLOBALS['penalis_test_users'][201]->user_login   = 'penulis_legacy';
$GLOBALS['penalis_test_users'][201]->user_email   = 'legacy@example.com';
$GLOBALS['penalis_test_users'][201]->display_name = 'Penulis Legacy';

// 1. Taken username is rejected directly with field error.
$reg_username_conflict = Penalis_Registration::register(
	array(
		'display_name'    => 'Calon Penulis',
		'user_login'      => 'penulis_aktif',
		'user_email'      => 'calon_baru@example.com',
		'password'        => 'P@ssw0rdKuat1234!',
		'penalis_consent' => '1',
		'penalis_website' => '',
	)
);
penalis_assert( is_wp_error( $reg_username_conflict ), 'Registration with existing username returns WP_Error.' );
penalis_same( 'penalis_registration_invalid', $reg_username_conflict->get_error_code(), 'Registration with existing username returns invalid error code.' );
penalis_same( 'Username tersebut sudah digunakan. Silakan pilih username lain.', $reg_username_conflict->get_error_data()['fields']['user_login'], 'Field error explains username is taken.' );

// 2. Duplicate email for active account returns generic challenge and sends duplicate_notice.
$GLOBALS['penalis_test_mail'] = array();
$reg_email_active             = Penalis_Registration::register(
	array(
		'display_name'    => 'Calon Penulis',
		'user_login'      => 'username_baru_1',
		'user_email'      => 'aktif@example.com',
		'password'        => 'P@ssw0rdKuat1234!',
		'penalis_consent' => '1',
		'penalis_website' => '',
	)
);
penalis_assert( ! is_wp_error( $reg_email_active ), 'Duplicate active email returns generic success challenge.' );
penalis_assert( isset( $reg_email_active['challenge_id'] ), 'Generic challenge ID is returned.' );
penalis_same( 1, count( $GLOBALS['penalis_test_mail'] ), 'One email is dispatched.' );
penalis_same( 'aktif@example.com', $GLOBALS['penalis_test_mail'][0][0], 'Email is sent to existing active account owner.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][0][1], 'Percobaan Pendaftaran' ), 'Email subject matches duplicate_notice.' );

// 3. Duplicate email for legacy account returns generic challenge and sends legacy_register_notice.
$GLOBALS['penalis_test_mail'] = array();
$reg_email_legacy             = Penalis_Registration::register(
	array(
		'display_name'    => 'Calon Penulis',
		'user_login'      => 'username_baru_2',
		'user_email'      => 'legacy@example.com',
		'password'        => 'P@ssw0rdKuat1234!',
		'penalis_consent' => '1',
		'penalis_website' => '',
	)
);
penalis_assert( ! is_wp_error( $reg_email_legacy ), 'Duplicate legacy email returns generic success challenge.' );
penalis_assert( isset( $reg_email_legacy['challenge_id'] ), 'Generic challenge ID is returned.' );
penalis_same( 1, count( $GLOBALS['penalis_test_mail'] ), 'One email is dispatched.' );
penalis_same( 'legacy@example.com', $GLOBALS['penalis_test_mail'][0][0], 'Email is sent to legacy contributor.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][0][1], 'Akun Kontributor Kamu Sudah Terdaftar' ), 'Email subject matches legacy_register_notice.' );
penalis_assert( false !== strpos( $GLOBALS['penalis_test_mail'][0][2], 'penalis_activate=1' ), 'Email body includes direct link to activate.' );

/* -------------------------------------------------------------------------
 * Timezone-aware date formatting
 * ---------------------------------------------------------------------- */

penalis_reset();
$GLOBALS['penalis_test_options']['timezone_string'] = 'Asia/Jakarta';
$GLOBALS['penalis_test_options']['date_format']     = 'j M Y';
$GLOBALS['penalis_test_options']['time_format']     = 'H:i';

// 2025-11-12T20:30:00Z is 2025-11-13 03:30 in Jakarta.
$jakarta_timestamp = 1762979400;

penalis_same(
	'2025-11-13 03:30',
	Penalis_Datetime::format( $jakarta_timestamp, 'Y-m-d H:i' ),
	'Unix timestamps are rendered in the site timezone, not the server timezone.'
);
penalis_same(
	'2025-11-13 03:30',
	Penalis_Datetime::format_gmt( '2025-11-12 20:30:00', 'Y-m-d H:i' ),
	'GMT MySQL strings are parsed as UTC and rendered in the site timezone.'
);
penalis_same(
	'2025-11-12 20:30',
	Penalis_Datetime::format_local( '2025-11-12 20:30:00', 'Y-m-d H:i' ),
	'Local post_modified values are rendered without a timezone shift.'
);
penalis_same(
	'2026-01-01 03:00',
	Penalis_Datetime::format_gmt( '2025-12-31 20:00:00', 'Y-m-d H:i' ),
	'UTC to Jakarta conversion rolls over into the next calendar year.'
);
penalis_same(
	'2025-12-31 20:00',
	Penalis_Datetime::format_local( '2025-12-31 20:00:00', 'Y-m-d H:i' ),
	'Local fallback keeps the stored calendar day across a year boundary.'
);
penalis_same(
	'2025-11-13 03:30',
	Penalis_Datetime::format_gmt( '2025-11-12T20:30:00', 'Y-m-d H:i' ),
	'ISO-style GMT strings without an offset are parsed as UTC.'
);
penalis_same(
	$jakarta_timestamp,
	Penalis_Datetime::parse_gmt( '2025-11-12T20:30:00Z' ),
	'Explicit Z designators are parsed as UTC.'
);
penalis_same(
	1762954200,
	Penalis_Datetime::parse_gmt( '2025-11-12T20:30:00+07:00' ),
	'Explicit numeric offsets are preserved instead of being treated as UTC.'
);
penalis_same( 0, Penalis_Datetime::parse_gmt( '2025-02-30 10:00:00' ), 'Impossible calendar dates are rejected.' );
penalis_same( 0, Penalis_Datetime::parse_gmt( '' ), 'Empty GMT strings are rejected.' );
penalis_same( '', Penalis_Datetime::format( 0 ), 'Zero timestamps render as an empty string.' );
penalis_same( '', Penalis_Datetime::format_local( 'not-a-date' ), 'Unparseable local values render as an empty string.' );

$jakarta_payload = Penalis_Datetime::site_timezone_payload( $jakarta_timestamp );
penalis_same( 'Asia/Jakarta', $jakarta_payload['string'], 'Timezone payload exposes the IANA site timezone.' );
penalis_same( 25200, $jakarta_payload['offsetSeconds'], 'Timezone payload exposes the Jakarta offset in seconds.' );
penalis_same( 'WIB', $jakarta_payload['label'], 'Timezone payload exposes the short Jakarta label.' );

// The wp-admin call shapes: site date/time formats applied to GMT columns.
penalis_same( '13 Nov 2025', Penalis_Datetime::format_gmt( '2025-11-12 20:30:00', Penalis_Datetime::date_format() ), 'Admin date column uses the site date format in the site timezone.' );
penalis_same( '03:30', Penalis_Datetime::format_gmt( '2025-11-12 20:30:00', Penalis_Datetime::time_format() ), 'Admin time column uses the site time format in the site timezone.' );
penalis_same( '13 Nov 2025 03:30', Penalis_Datetime::format_gmt( '2025-11-12 20:30:00' ), 'Default format combines the site date and time formats.' );

// Missing options fall back to the documented defaults.
unset( $GLOBALS['penalis_test_options']['date_format'], $GLOBALS['penalis_test_options']['time_format'] );
penalis_same( 'j M Y', Penalis_Datetime::date_format(), 'Missing date_format falls back to the default.' );
penalis_same( 'H:i', Penalis_Datetime::time_format(), 'Missing time_format falls back to the default.' );
$GLOBALS['penalis_test_options']['date_format'] = 'j M Y';
$GLOBALS['penalis_test_options']['time_format'] = 'H:i';

// Fixed-offset sites (no IANA timezone) fall back to gmt_offset.
$GLOBALS['penalis_test_options']['timezone_string'] = '';
$GLOBALS['penalis_test_options']['gmt_offset']      = 7;
penalis_same(
	'2025-11-13 03:30',
	Penalis_Datetime::format_gmt( '2025-11-12 20:30:00', 'Y-m-d H:i' ),
	'Fixed gmt_offset sites convert UTC values correctly.'
);
$offset_payload = Penalis_Datetime::site_timezone_payload( $jakarta_timestamp );
penalis_same( '+07:00', $offset_payload['string'], 'Fixed-offset sites expose a numeric timezone string.' );
penalis_same( 'UTC+07:00', $offset_payload['label'], 'Fixed-offset sites expose a UTC-prefixed label.' );

// Half-hour offsets must not be truncated to whole hours.
$GLOBALS['penalis_test_options']['gmt_offset'] = 5.5;
penalis_same(
	'2025-11-13 02:00',
	Penalis_Datetime::format_gmt( '2025-11-12 20:30:00', 'Y-m-d H:i' ),
	'Half-hour gmt_offset sites keep their minutes.'
);

// Guard: wp-admin screens must not fall back to server-timezone formatting.
// Comments are stripped first so documentation that names the legacy
// functions does not trip the guard.
$datetime_offenders = array();
$datetime_files     = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( PENALIS_PLATFORM_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) );
foreach ( $datetime_files as $datetime_file ) {
	if ( ! $datetime_file->isFile() || 'php' !== $datetime_file->getExtension() ) {
		continue;
	}

	$datetime_code = '';
	foreach ( token_get_all( (string) file_get_contents( $datetime_file->getPathname() ) ) as $datetime_token ) {
		if ( is_array( $datetime_token ) && in_array( $datetime_token[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
			continue;
		}

		$datetime_code .= is_array( $datetime_token ) ? $datetime_token[1] : $datetime_token;
	}

	if ( 1 === preg_match( '/\b(?:date_i18n|mysql2date)\s*\(/', $datetime_code ) ) {
		$datetime_offenders[] = $datetime_file->getFilename();
	}
}
penalis_same(
	array(),
	$datetime_offenders,
	'No include file calls date_i18n() or mysql2date(); use Penalis_Datetime instead.'
);

/* -------------------------------------------------------------------------
 * Public authors directory policy
 * ---------------------------------------------------------------------- */

penalis_same(
	array( 'penalis_writer', 'contributor' ),
	Penalis_Policy::public_author_roles(),
	'Public author directory strictly includes penalis_writer and contributor roles.'
);

penalis_assert(
	Penalis_Policy::is_public_author_eligible( array( 'penalis_writer' ), Penalis_Policy::STATUS_ACTIVE, 1 ),
	'Active penalis_writer with >= 1 published post is eligible.'
);
penalis_assert(
	Penalis_Policy::is_public_author_eligible( array( 'contributor' ), '', 3 ),
	'Legacy contributor with >= 1 published post is eligible.'
);
penalis_assert(
	! Penalis_Policy::is_public_author_eligible( array( 'penalis_writer' ), Penalis_Policy::STATUS_ACTIVE, 0 ),
	'Writer with 0 published posts is excluded.'
);
penalis_assert(
	! Penalis_Policy::is_public_author_eligible( array( 'penalis_writer' ), Penalis_Policy::STATUS_SUSPENDED, 25 ),
	'Suspended writer is excluded even with many published posts.'
);
penalis_assert(
	! Penalis_Policy::is_public_author_eligible( array( 'contributor' ), Penalis_Policy::STATUS_SUSPENDED, 5 ),
	'Suspended legacy contributor is excluded.'
);
penalis_assert(
	! Penalis_Policy::is_public_author_eligible( array( 'administrator' ), Penalis_Policy::STATUS_ACTIVE, 50 ),
	'Administrator role is excluded from the public authors directory.'
);
penalis_assert(
	! Penalis_Policy::is_public_author_eligible( array( 'editor' ), Penalis_Policy::STATUS_ACTIVE, 50 ),
	'Editor role is excluded from the public authors directory.'
);

penalis_same( 100, Penalis_Policy::AUTHORS_PER_PAGE, 'Default authors per page is 100.' );
penalis_assert(
	Penalis_Policy::is_verified_author( array( 'penalis_writer' ), Penalis_Policy::STATUS_ACTIVE, true ),
	'Active penalis_writer with access enabled qualifies for verified badge.'
);
penalis_assert(
	! Penalis_Policy::is_verified_author( array( 'penalis_writer' ), Penalis_Policy::STATUS_ACTIVE, false ),
	'Writer without access enabled is not verified.'
);
penalis_assert(
	! Penalis_Policy::is_verified_author( array( 'penalis_writer' ), Penalis_Policy::STATUS_PENDING_VERIFICATION, true ),
	'Pending verification writer is not verified.'
);
penalis_assert(
	! Penalis_Policy::is_verified_author( array( 'contributor' ), Penalis_Policy::STATUS_ACTIVE, true ),
	'Legacy contributor is not verified until activated as penalis_writer.'
);
penalis_assert(
	! Penalis_Policy::is_verified_author( array( 'contributor' ), '', false ),
	'Unactivated legacy contributor is not verified.'
);

penalis_assert(
	Penalis_Policy::is_senator_author( array( 'penalis_writer' ), Penalis_Policy::STATUS_ACTIVE, true ),
	'Active penalis_writer marked as Senator qualifies for the Senator badge.'
);
penalis_assert(
	Penalis_Policy::is_senator_author( array( 'contributor' ), '', true ),
	'Legacy contributor marked as Senator qualifies for the Senator badge.'
);
penalis_assert(
	! Penalis_Policy::is_senator_author( array( 'penalis_writer' ), Penalis_Policy::STATUS_ACTIVE, false ),
	'Writer without Senator flag does not qualify for the Senator badge.'
);
penalis_assert(
	! Penalis_Policy::is_senator_author( array( 'penalis_writer' ), Penalis_Policy::STATUS_SUSPENDED, true ),
	'Suspended writer does not expose a public Senator badge.'
);
penalis_assert(
	! Penalis_Policy::is_senator_author( array( 'administrator' ), '', true ),
	'Administrator role is excluded from the public Senator author badge.'
);
penalis_assert(
	! Penalis_Policy::is_senator_author( array( 'editor' ), '', true ),
	'Editor role is excluded from the public Senator author badge.'
);

penalis_assert(
	Penalis_Policy::can_mark_senator( array( 'penalis_writer' ), Penalis_Policy::STATUS_ACTIVE ),
	'Active penalis_writer can be marked as Senator.'
);
penalis_assert(
	Penalis_Policy::can_mark_senator( array( 'contributor' ), '' ),
	'Legacy contributor can be marked as Senator.'
);
penalis_assert(
	! Penalis_Policy::can_mark_senator( array( 'penalis_writer' ), Penalis_Policy::STATUS_PENDING_VERIFICATION ),
	'Pending verification account cannot be marked as Senator.'
);
penalis_assert(
	! Penalis_Policy::can_mark_senator( array( 'penalis_writer' ), Penalis_Policy::STATUS_SUSPENDED ),
	'Suspended account cannot be marked as Senator.'
);
penalis_assert(
	! Penalis_Policy::can_mark_senator( array( 'administrator' ), '' ),
	'Administrator account cannot be marked as Senator.'
);

penalis_reset();
penalis_editorial_writer( 10 );
$GLOBALS['penalis_test_users'][11] = new WP_User( 11, array( 'contributor' ) );
$GLOBALS['penalis_test_users'][12] = new WP_User( 12, array( 'penalis_writer' ) );
$GLOBALS['penalis_test_users'][12]->meta[ Penalis_Account_Status::META_STATUS ] = array( Penalis_Policy::STATUS_SUSPENDED );

penalis_assert( ! Penalis_Account_Status::is_senator( 10 ), 'Writer starts unmarked as Senator.' );
Penalis_Account_Status::set_senator( 10, true );
Penalis_Account_Status::set_senator( 11, true );
Penalis_Account_Status::set_senator( 12, true );
penalis_assert( Penalis_Account_Status::is_senator( 10 ), 'set_senator(true) persists the Senator meta flag.' );
penalis_assert( Penalis_Authors::is_user_senator( 10 ), 'Active writer with Senator flag resolves as public Senator.' );
penalis_assert( Penalis_Authors::is_user_senator( 11 ), 'Legacy contributor with Senator flag resolves as public Senator.' );
penalis_assert( ! Penalis_Authors::is_user_senator( 12 ), 'Suspended writer does not resolve as public Senator.' );

$senator_badge = Penalis_Authors::senator_badge_html();
penalis_assert( false !== strpos( $senator_badge, 'penalis-senator-badge-inline' ), 'Senator badge HTML includes the inline class.' );
penalis_assert( false !== strpos( $senator_badge, 'Senator Penalis' ), 'Senator badge HTML includes accessible title.' );

Penalis_Account_Status::set_senator( 10, false );
penalis_assert( ! Penalis_Account_Status::is_senator( 10 ), 'set_senator(false) clears the Senator meta flag.' );
penalis_assert( ! Penalis_Authors::is_user_senator( 10 ), 'Unmarked writer no longer resolves as public Senator.' );

set_transient(
	Penalis_Authors::CACHE_KEY,
	array(
		array(
			'id'          => 10,
			'displayName' => 'Penulis Biasa',
			'username'    => 'penulis-biasa',
			'avatarUrl'   => '',
			'authorUrl'   => 'https://example.com/author/penulis-biasa/',
			'postCount'   => 3,
			'views'       => 100,
			'isVerified'  => true,
			'isSenator'   => false,
		),
		array(
			'id'          => 11,
			'displayName' => 'Senator Lama',
			'username'    => 'senator-lama',
			'avatarUrl'   => '',
			'authorUrl'   => 'https://example.com/author/senator-lama/',
			'postCount'   => 5,
			'views'       => 250,
			'isVerified'  => false,
			'isSenator'   => true,
		),
		array(
			'id'          => 13,
			'displayName' => 'Senator Aktif',
			'username'    => 'senator-aktif',
			'avatarUrl'   => '',
			'authorUrl'   => 'https://example.com/author/senator-aktif/',
			'postCount'   => 8,
			'views'       => 400,
			'isVerified'  => true,
			'isSenator'   => true,
		),
	),
	600
);

$authors_all = Penalis_Authors::query_authors();
penalis_same( 3, $authors_all['totalAll'], 'Directory reports totalAll across cached authors.' );
penalis_same( 2, $authors_all['totalVerified'], 'Directory reports totalVerified count.' );
penalis_same( 2, $authors_all['totalSenator'], 'Directory reports totalSenator count including legacy contributors.' );

$authors_senator = Penalis_Authors::query_authors( array( 'senator' => true ) );
penalis_same( 2, $authors_senator['total'], 'Senator filter returns only authors marked as Senator.' );
penalis_same( array( 13, 11 ), array_column( $authors_senator['items'], 'id' ), 'Senator filter keeps default sort order.' );

Penalis_Authors::maybe_invalidate_cache_on_meta( 1, 10, Penalis_Account_Status::META_SENATOR );
penalis_same( false, get_transient( Penalis_Authors::CACHE_KEY ), 'Changing Senator meta invalidates the cached authors directory.' );

penalis_same( 'Desember 2025', Penalis_Datetime::format_indonesian_month_year_gmt( '2025-12-15 10:00:00' ), 'Indonesian month-year helper formats December independently of site locale.' );
penalis_same( 'Agustus 2026', Penalis_Datetime::format_indonesian_month_year_gmt( '2026-08-01 00:00:00' ), 'Indonesian month-year helper formats August in Indonesian.' );
penalis_same( '', Penalis_Datetime::format_indonesian_month_year_gmt( '' ), 'Indonesian month-year helper returns empty string for empty input.' );

penalis_assert( Penalis_Author_Archive::is_enabled(), 'Bundled author archive template is enabled by default.' );
penalis_same( 'penalis.com/author/erland', Penalis_Author_Archive::format_profile_url_label( 'https://penalis.com/author/erland/' ), 'Profile URL label strips protocol and trailing slash.' );
penalis_same( 'localhost:2121/author/erland', Penalis_Author_Archive::format_profile_url_label( 'http://localhost:2121/author/erland/' ), 'Profile URL label preserves non-standard port.' );
penalis_same( '45.335', Penalis_Author_Archive::format_number( 45335 ), 'Author archive counters format with Indonesian thousand separators.' );
penalis_same( '0', Penalis_Author_Archive::format_number( -3 ), 'Negative counters clamp to zero.' );
penalis_assert( is_readable( PENALIS_PLATFORM_DIR . 'templates/author-archive.php' ), 'Author archive template file exists.' );
penalis_assert( is_readable( PENALIS_PLATFORM_DIR . 'assets/css/author-archive.css' ), 'Author archive stylesheet exists.' );
penalis_assert( is_readable( PENALIS_PLATFORM_DIR . 'assets/js/author-archive.js' ), 'Author archive script exists.' );

penalis_same( 'most_posts', Penalis_Policy::normalize_authors_sort( 'invalid' ), 'Invalid sort falls back to most_posts.' );
penalis_same( 'name_asc', Penalis_Policy::normalize_authors_sort( 'name_asc' ), 'Valid sort mode is preserved.' );
penalis_same( 'most_views', Penalis_Policy::normalize_authors_sort( 'most_views' ), 'most_views sort mode is preserved.' );
penalis_same( 'least_views', Penalis_Policy::normalize_authors_sort( 'least_views' ), 'least_views sort mode is preserved.' );
penalis_same( 'random', Penalis_Policy::normalize_authors_sort( 'random' ), 'random sort mode is preserved.' );

$unsorted_authors = array(
	array( 'id' => 1, 'displayName' => 'Citra', 'postCount' => 5, 'views' => 500 ),
	array( 'id' => 2, 'displayName' => 'Adi', 'postCount' => 20, 'views' => 100 ),
	array( 'id' => 3, 'displayName' => 'Budi', 'postCount' => 20, 'views' => 1200 ),
);
$sorted_most = Penalis_Policy::sort_public_authors( $unsorted_authors, 'most_posts' );
penalis_same( array( 'Adi', 'Budi', 'Citra' ), array_column( $sorted_most, 'displayName' ), 'most_posts sorts descending by postCount then ascending by displayName.' );

$sorted_least = Penalis_Policy::sort_public_authors( $unsorted_authors, 'least_posts' );
penalis_same( array( 'Citra', 'Adi', 'Budi' ), array_column( $sorted_least, 'displayName' ), 'least_posts sorts ascending by postCount then ascending by displayName.' );

$sorted_most_views = Penalis_Policy::sort_public_authors( $unsorted_authors, 'most_views' );
penalis_same( array( 'Budi', 'Citra', 'Adi' ), array_column( $sorted_most_views, 'displayName' ), 'most_views sorts descending by views then ascending by displayName.' );

$sorted_least_views = Penalis_Policy::sort_public_authors( $unsorted_authors, 'least_views' );
penalis_same( array( 'Adi', 'Citra', 'Budi' ), array_column( $sorted_least_views, 'displayName' ), 'least_views sorts ascending by views then ascending by displayName.' );

$sorted_az = Penalis_Policy::sort_public_authors( $unsorted_authors, 'name_asc' );
penalis_same( array( 'Adi', 'Budi', 'Citra' ), array_column( $sorted_az, 'displayName' ), 'name_asc sorts alphabetically A-Z.' );

$sorted_za = Penalis_Policy::sort_public_authors( $unsorted_authors, 'name_desc' );
penalis_same( array( 'Citra', 'Budi', 'Adi' ), array_column( $sorted_za, 'displayName' ), 'name_desc sorts alphabetically Z-A.' );

$sorted_random = Penalis_Policy::sort_public_authors( $unsorted_authors, 'random' );
penalis_same( 3, count( $sorted_random ), 'random sort preserves all author records.' );
$random_ids = array_column( $sorted_random, 'id' );
sort( $random_ids );
penalis_same( array( 1, 2, 3 ), $random_ids, 'random sort preserves the exact set of author IDs.' );

/* -------------------------------------------------------------------------
 * Post Views Counter integration in REST API
 * ---------------------------------------------------------------------- */

penalis_reset();
penalis_editorial_writer( 10 );
penalis_editorial_writer( 11 );

// Writer 10 has two published posts, one draft, and one pending submission.
penalis_editorial_post( 701, 10, 'publish' );
$GLOBALS['penalis_test_posts'][701]->post_title = 'Puisi Terbit Pertama';
penalis_editorial_post( 702, 10, 'publish' );
$GLOBALS['penalis_test_posts'][702]->post_title = 'Esai Terbit Kedua';
penalis_editorial_post( 703, 10, 'draft' );
$GLOBALS['penalis_test_posts'][703]->post_title = 'Draft Belum Terbit';
penalis_editorial_post( 704, 10, 'pending' );
$GLOBALS['penalis_test_posts'][704]->post_title = 'Naskah Menunggu Review';

// Writer 11 has one published post with views that must not bleed into writer 10's totals.
penalis_editorial_post( 705, 11, 'publish' );

// Populate Post Views Counter totals, including stray counts on unpublished posts.
$GLOBALS['penalis_test_post_views'] = array(
	701 => 1250,
	702 => 340,
	703 => 99,
	704 => 45,
	705 => 5000,
);

$GLOBALS['penalis_test_current_user'] = 10;

// 1. Single published article exposes its view count.
$article_701_resp = Penalis_Rest_Api::get_article( new WP_REST_Request( 'GET', '/penalis/v1/articles/701', array( 'id' => 701 ) ) );
penalis_assert( $article_701_resp instanceof WP_REST_Response, 'Published article 701 can be fetched.' );
penalis_same( 1250, $article_701_resp->get_data()['views'], 'Single published article returns its Post Views Counter total.' );

// 2. Unpublished articles always report 0 views even if stray view rows exist.
$article_703_resp = Penalis_Rest_Api::get_article( new WP_REST_Request( 'GET', '/penalis/v1/articles/703', array( 'id' => 703 ) ) );
penalis_same( 0, $article_703_resp->get_data()['views'], 'Draft article always reports 0 views.' );

$article_704_resp = Penalis_Rest_Api::get_article( new WP_REST_Request( 'GET', '/penalis/v1/articles/704', array( 'id' => 704 ) ) );
penalis_same( 0, $article_704_resp->get_data()['views'], 'Pending review article always reports 0 views.' );

// 3. Article list summaries include per-article views and author-scoped total published views.
$list_resp = Penalis_Rest_Api::list_articles(
	new WP_REST_Request(
		'GET',
		'/penalis/v1/articles',
		array(
			'page'   => 1,
			'status' => 'all',
		)
	)
);
penalis_assert( $list_resp instanceof WP_REST_Response, 'GET /articles returns a response.' );
$list_data     = $list_resp->get_data();
$views_by_post = array();
foreach ( $list_data['items'] as $summary_item ) {
	$views_by_post[ $summary_item['id'] ] = $summary_item['views'];
}
penalis_same( 1250, $views_by_post[701], 'List summary for published post 701 reports 1250 views.' );
penalis_same( 340, $views_by_post[702], 'List summary for published post 702 reports 340 views.' );
penalis_same( 0, $views_by_post[703], 'List summary for draft post 703 reports 0 views.' );
penalis_same( 0, $views_by_post[704], 'List summary for pending post 704 reports 0 views.' );
penalis_same( 1590, $list_data['counts']['views'], 'counts.views sums only published articles owned by the current writer (1250 + 340).' );

// 4. Account payload also includes counts.views for the Overview summary card.
$account_views_resp = Penalis_Rest_Api::get_account();
penalis_same( 1590, $account_views_resp->get_data()['counts']['views'], 'GET /account includes counts.views across published articles.' );

