<?php
/**
 * Editorial workflow policy and persistence tests.
 *
 * @package Penalis_Platform
 */

/* -------------------------------------------------------------------------
 * Editorial workflow policy (V2)
 * ---------------------------------------------------------------------- */

penalis_same( 5, count( Penalis_Editorial_Policy::states() ), 'There are five editorial states.' );
penalis_same( 6, count( Penalis_Editorial_Policy::actions() ), 'There are six editorial actions.' );

foreach ( Penalis_Editorial_Policy::states() as $state ) {
	penalis_assert( Penalis_Editorial_Policy::is_valid_state( $state ), "Editorial state {$state} is valid." );
}

penalis_assert( ! Penalis_Editorial_Policy::is_valid_state( 'publish' ), 'WordPress post status is not an editorial state.' );
penalis_assert( ! Penalis_Editorial_Policy::is_valid_state( null ), 'null is not an editorial state.' );
penalis_assert( ! Penalis_Editorial_Policy::is_valid_action( 'publish' ), 'publish is not a workflow action.' );
penalis_assert( ! Penalis_Editorial_Policy::is_valid_action( '' ), 'An empty action is invalid.' );

// Valid transitions.
penalis_same(
	Penalis_Editorial_Policy::STATE_PENDING_REVIEW,
	Penalis_Editorial_Policy::transition( Penalis_Editorial_Policy::STATE_DRAFT, Penalis_Editorial_Policy::ACTION_SUBMIT ),
	'Submitting a draft moves it to pending review.'
);
penalis_same(
	Penalis_Editorial_Policy::STATE_CHANGES_REQUESTED,
	Penalis_Editorial_Policy::transition( Penalis_Editorial_Policy::STATE_PENDING_REVIEW, Penalis_Editorial_Policy::ACTION_REQUEST_CHANGES ),
	'Requesting changes returns the submission to the writer.'
);
penalis_same(
	Penalis_Editorial_Policy::STATE_REJECTED,
	Penalis_Editorial_Policy::transition( Penalis_Editorial_Policy::STATE_PENDING_REVIEW, Penalis_Editorial_Policy::ACTION_REJECT ),
	'Rejecting a submission records the rejected state.'
);
penalis_same(
	Penalis_Editorial_Policy::STATE_PUBLISHED,
	Penalis_Editorial_Policy::transition( Penalis_Editorial_Policy::STATE_PENDING_REVIEW, Penalis_Editorial_Policy::ACTION_APPROVE ),
	'Approval publishes the submission.'
);
penalis_same(
	Penalis_Editorial_Policy::STATE_PENDING_REVIEW,
	Penalis_Editorial_Policy::transition( Penalis_Editorial_Policy::STATE_CHANGES_REQUESTED, Penalis_Editorial_Policy::ACTION_RESUBMIT ),
	'Resubmitting after requested changes returns to pending review.'
);
penalis_same(
	Penalis_Editorial_Policy::STATE_CHANGES_REQUESTED,
	Penalis_Editorial_Policy::transition( Penalis_Editorial_Policy::STATE_REJECTED, Penalis_Editorial_Policy::ACTION_REOPEN ),
	'Reopening a rejected submission makes it editable again.'
);

// Invalid transitions.
penalis_same(
	'',
	Penalis_Editorial_Policy::transition( Penalis_Editorial_Policy::STATE_DRAFT, Penalis_Editorial_Policy::ACTION_APPROVE ),
	'A draft cannot be approved without being submitted.'
);
penalis_same(
	'',
	Penalis_Editorial_Policy::transition( Penalis_Editorial_Policy::STATE_DRAFT, Penalis_Editorial_Policy::ACTION_REJECT ),
	'A draft cannot be rejected.'
);
penalis_same(
	'',
	Penalis_Editorial_Policy::transition( Penalis_Editorial_Policy::STATE_REJECTED, Penalis_Editorial_Policy::ACTION_RESUBMIT ),
	'A rejected submission cannot be resubmitted without an administrator reopening it.'
);
penalis_same(
	'',
	Penalis_Editorial_Policy::transition( Penalis_Editorial_Policy::STATE_REJECTED, Penalis_Editorial_Policy::ACTION_APPROVE ),
	'A rejected submission cannot be approved directly.'
);
penalis_same(
	'',
	Penalis_Editorial_Policy::transition( Penalis_Editorial_Policy::STATE_CHANGES_REQUESTED, Penalis_Editorial_Policy::ACTION_APPROVE ),
	'Requested changes must be resubmitted before approval.'
);
penalis_same(
	'',
	Penalis_Editorial_Policy::transition( Penalis_Editorial_Policy::STATE_PENDING_REVIEW, Penalis_Editorial_Policy::ACTION_SUBMIT ),
	'A submission already under review cannot be submitted again.'
);
penalis_same(
	'',
	Penalis_Editorial_Policy::transition( Penalis_Editorial_Policy::STATE_PENDING_REVIEW, Penalis_Editorial_Policy::ACTION_RESUBMIT ),
	'Resubmit is only valid after requested changes.'
);
penalis_same(
	'',
	Penalis_Editorial_Policy::transition( Penalis_Editorial_Policy::STATE_PENDING_REVIEW, Penalis_Editorial_Policy::ACTION_REOPEN ),
	'Reopen is only valid for rejected submissions.'
);
penalis_same(
	'',
	Penalis_Editorial_Policy::transition( Penalis_Editorial_Policy::STATE_CHANGES_REQUESTED, Penalis_Editorial_Policy::ACTION_REJECT ),
	'Requested changes cannot be rejected without a resubmission.'
);
penalis_same(
	'',
	Penalis_Editorial_Policy::transition( 'unknown', Penalis_Editorial_Policy::ACTION_SUBMIT ),
	'An unknown state has no transitions.'
);
penalis_same(
	'',
	Penalis_Editorial_Policy::transition( Penalis_Editorial_Policy::STATE_DRAFT, 'unknown' ),
	'An unknown action has no transitions.'
);

// Published is terminal for the workflow: writers cannot edit it and no action
// moves it anywhere.
foreach ( Penalis_Editorial_Policy::actions() as $action ) {
	penalis_same(
		'',
		Penalis_Editorial_Policy::transition( Penalis_Editorial_Policy::STATE_PUBLISHED, $action ),
		"Published articles have no workflow transition for {$action}."
	);
}

// Approval is the only path to published.
$reaching_published = array();
foreach ( Penalis_Editorial_Policy::states() as $state ) {
	foreach ( Penalis_Editorial_Policy::actions() as $action ) {
		if ( Penalis_Editorial_Policy::STATE_PUBLISHED === Penalis_Editorial_Policy::transition( $state, $action ) ) {
			$reaching_published[] = $state . ':' . $action;
		}
	}
}
penalis_same(
	array( 'pending_review:approve' ),
	$reaching_published,
	'Only administrator approval can reach the published state.'
);

// Feedback requirements.
penalis_assert(
	Penalis_Editorial_Policy::requires_feedback( Penalis_Editorial_Policy::ACTION_REQUEST_CHANGES ),
	'Requesting changes requires feedback.'
);
penalis_assert(
	Penalis_Editorial_Policy::requires_feedback( Penalis_Editorial_Policy::ACTION_REJECT ),
	'Rejection requires feedback.'
);
penalis_assert(
	! Penalis_Editorial_Policy::requires_feedback( Penalis_Editorial_Policy::ACTION_APPROVE ),
	'Approval does not require feedback.'
);
penalis_assert(
	! Penalis_Editorial_Policy::requires_feedback( Penalis_Editorial_Policy::ACTION_SUBMIT ),
	'Submission does not require feedback.'
);
penalis_assert(
	! Penalis_Editorial_Policy::has_required_feedback( Penalis_Editorial_Policy::ACTION_REJECT, '   ' ),
	'Whitespace-only feedback does not satisfy the requirement.'
);
penalis_assert(
	! Penalis_Editorial_Policy::has_required_feedback( Penalis_Editorial_Policy::ACTION_REQUEST_CHANGES, null ),
	'Missing feedback does not satisfy the requirement.'
);
penalis_assert(
	Penalis_Editorial_Policy::has_required_feedback( Penalis_Editorial_Policy::ACTION_REJECT, 'Tidak sesuai prinsip komunitas.' ),
	'Real feedback satisfies the requirement.'
);
penalis_assert(
	Penalis_Editorial_Policy::has_required_feedback( Penalis_Editorial_Policy::ACTION_APPROVE, '' ),
	'Approval passes without feedback.'
);

// Reviewer permission.
penalis_assert( Penalis_Editorial_Policy::can_review( true ), 'A user who can edit others may review.' );
penalis_assert( ! Penalis_Editorial_Policy::can_review( false ), 'A user without edit-others may not review.' );

// Writers may edit drafts only. Published posts are immutable to writers, and a
// submission under review is not editable either.
penalis_assert( ! Penalis_Editorial_Policy::writer_can_edit_post_status( 'publish' ), 'Writers cannot edit published posts.' );
penalis_assert( Penalis_Editorial_Policy::writer_can_edit_post_status( 'draft' ), 'Writers can edit drafts.' );
penalis_assert( ! Penalis_Editorial_Policy::writer_can_edit_post_status( 'pending' ), 'Writers cannot edit a submission under review.' );
penalis_assert( ! Penalis_Editorial_Policy::writer_can_edit_post_status( 'private' ), 'Writers cannot edit private posts.' );
penalis_assert( ! Penalis_Editorial_Policy::writer_can_edit_post_status( 'future' ), 'Writers cannot edit scheduled posts.' );
penalis_assert( ! Penalis_Editorial_Policy::writer_can_edit_post_status( null ), 'A missing post status is not editable.' );

// Action ownership.
penalis_assert( Penalis_Editorial_Policy::is_writer_action( Penalis_Editorial_Policy::ACTION_SUBMIT ), 'Submit is a writer action.' );
penalis_assert( Penalis_Editorial_Policy::is_writer_action( Penalis_Editorial_Policy::ACTION_RESUBMIT ), 'Resubmit is a writer action.' );
penalis_assert( ! Penalis_Editorial_Policy::is_writer_action( Penalis_Editorial_Policy::ACTION_APPROVE ), 'Approve is not a writer action.' );
penalis_assert( ! Penalis_Editorial_Policy::is_writer_action( Penalis_Editorial_Policy::ACTION_REJECT ), 'Reject is not a writer action.' );
penalis_assert( ! Penalis_Editorial_Policy::is_writer_action( Penalis_Editorial_Policy::ACTION_REOPEN ), 'Reopen is not a writer action.' );
penalis_assert( ! Penalis_Editorial_Policy::is_writer_action( Penalis_Editorial_Policy::ACTION_REQUEST_CHANGES ), 'Request changes is not a writer action.' );

penalis_assert( Penalis_Editorial_Policy::is_reviewer_action( Penalis_Editorial_Policy::ACTION_APPROVE ), 'Approve is a reviewer action.' );
penalis_assert( Penalis_Editorial_Policy::is_reviewer_action( Penalis_Editorial_Policy::ACTION_REJECT ), 'Reject is a reviewer action.' );
penalis_assert( Penalis_Editorial_Policy::is_reviewer_action( Penalis_Editorial_Policy::ACTION_REOPEN ), 'Reopen is a reviewer action.' );
penalis_assert( Penalis_Editorial_Policy::is_reviewer_action( Penalis_Editorial_Policy::ACTION_REQUEST_CHANGES ), 'Request changes is a reviewer action.' );
penalis_assert( ! Penalis_Editorial_Policy::is_reviewer_action( Penalis_Editorial_Policy::ACTION_SUBMIT ), 'Submit is not a reviewer action.' );
penalis_assert( ! Penalis_Editorial_Policy::is_reviewer_action( Penalis_Editorial_Policy::ACTION_RESUBMIT ), 'Resubmit is not a reviewer action.' );

// Every action belongs to exactly one side of the workflow.
foreach ( Penalis_Editorial_Policy::actions() as $action ) {
	$writer_side   = Penalis_Editorial_Policy::is_writer_action( $action );
	$reviewer_side = Penalis_Editorial_Policy::is_reviewer_action( $action );
	penalis_assert(
		$writer_side !== $reviewer_side,
		"Action {$action} belongs to exactly one side of the workflow."
	);
}

// Editorial state to WordPress post status mapping.
penalis_same( 'draft', Penalis_Editorial_Policy::post_status_for_state( Penalis_Editorial_Policy::STATE_DRAFT ), 'A draft maps to the draft post status.' );
penalis_same( 'pending', Penalis_Editorial_Policy::post_status_for_state( Penalis_Editorial_Policy::STATE_PENDING_REVIEW ), 'Pending review maps to the pending post status.' );
penalis_same( 'draft', Penalis_Editorial_Policy::post_status_for_state( Penalis_Editorial_Policy::STATE_CHANGES_REQUESTED ), 'Requested changes return the post to draft.' );
penalis_same( 'draft', Penalis_Editorial_Policy::post_status_for_state( Penalis_Editorial_Policy::STATE_REJECTED ), 'A rejected submission is not publicly visible.' );
penalis_same( 'publish', Penalis_Editorial_Policy::post_status_for_state( Penalis_Editorial_Policy::STATE_PUBLISHED ), 'Only the published state maps to publish.' );
penalis_same( '', Penalis_Editorial_Policy::post_status_for_state( 'unknown' ), 'An unknown state has no post status.' );

// Only one editorial state may map to publish.
$publish_states = array();
foreach ( Penalis_Editorial_Policy::states() as $state ) {
	if ( 'publish' === Penalis_Editorial_Policy::post_status_for_state( $state ) ) {
		$publish_states[] = $state;
	}
}
penalis_same( array( Penalis_Editorial_Policy::STATE_PUBLISHED ), $publish_states, 'Only the published state maps to the publish post status.' );

// Writer editability by editorial state.
penalis_assert( Penalis_Editorial_Policy::writer_can_edit_state( Penalis_Editorial_Policy::STATE_DRAFT ), 'Writers can edit drafts.' );
penalis_assert( Penalis_Editorial_Policy::writer_can_edit_state( Penalis_Editorial_Policy::STATE_CHANGES_REQUESTED ), 'Writers can edit after requested changes.' );
penalis_assert( ! Penalis_Editorial_Policy::writer_can_edit_state( Penalis_Editorial_Policy::STATE_PENDING_REVIEW ), 'Writers cannot edit a submission under review.' );
penalis_assert( ! Penalis_Editorial_Policy::writer_can_edit_state( Penalis_Editorial_Policy::STATE_REJECTED ), 'Writers cannot edit a rejected submission.' );
penalis_assert( ! Penalis_Editorial_Policy::writer_can_edit_state( Penalis_Editorial_Policy::STATE_PUBLISHED ), 'Writers cannot edit published articles.' );
penalis_assert( ! Penalis_Editorial_Policy::writer_can_edit_state( 'unknown' ), 'An unknown state is not editable.' );

// Review cycle.
penalis_same( 1, Penalis_Editorial_Policy::next_review_cycle( 0 ), 'The first submission starts review cycle 1.' );
penalis_same( 1, Penalis_Editorial_Policy::next_review_cycle( '' ), 'A missing cycle starts at 1.' );
penalis_same( 2, Penalis_Editorial_Policy::next_review_cycle( 1 ), 'A resubmission increments the review cycle.' );
penalis_same( 4, Penalis_Editorial_Policy::next_review_cycle( 3 ), 'The review cycle keeps incrementing.' );
penalis_same( 1, Penalis_Editorial_Policy::next_review_cycle( -5 ), 'A negative cycle restarts at 1.' );

// Stale review cycles: two administrators must not apply conflicting decisions.
penalis_assert( ! Penalis_Editorial_Policy::is_stale_decision( 1, 1 ), 'A decision on the current cycle is accepted.' );
penalis_assert( Penalis_Editorial_Policy::is_stale_decision( 1, 2 ), 'A decision on an older cycle is stale.' );
penalis_assert( Penalis_Editorial_Policy::is_stale_decision( 3, 2 ), 'A decision from a future cycle is stale.' );
penalis_assert( Penalis_Editorial_Policy::is_stale_decision( 0, 1 ), 'A missing expected cycle is stale.' );
penalis_assert( Penalis_Editorial_Policy::is_stale_decision( 1, 0 ), 'A missing stored cycle is stale.' );
penalis_assert( Penalis_Editorial_Policy::is_stale_decision( null, null ), 'Two missing cycles are stale.' );
penalis_assert( ! Penalis_Editorial_Policy::is_stale_decision( '2', 2 ), 'A numeric string cycle matches the stored integer.' );

// Only actions that resolve an active review require a cycle.
penalis_assert( Penalis_Editorial_Policy::requires_review_cycle( Penalis_Editorial_Policy::ACTION_APPROVE ), 'Approval requires a review cycle.' );
penalis_assert( Penalis_Editorial_Policy::requires_review_cycle( Penalis_Editorial_Policy::ACTION_REQUEST_CHANGES ), 'Requesting changes requires a review cycle.' );
penalis_assert( Penalis_Editorial_Policy::requires_review_cycle( Penalis_Editorial_Policy::ACTION_REJECT ), 'Rejection requires a review cycle.' );
penalis_assert( ! Penalis_Editorial_Policy::requires_review_cycle( Penalis_Editorial_Policy::ACTION_REOPEN ), 'Reopening a rejected submission does not require a cycle.' );
penalis_assert( ! Penalis_Editorial_Policy::requires_review_cycle( Penalis_Editorial_Policy::ACTION_SUBMIT ), 'Submission starts a new cycle and does not carry one.' );
penalis_assert( ! Penalis_Editorial_Policy::requires_review_cycle( Penalis_Editorial_Policy::ACTION_RESUBMIT ), 'Resubmission starts a new cycle and does not carry one.' );

// Reopening a rejected submission with no cycle is allowed.
$open_rejected = Penalis_Editorial_Policy::evaluate_action(
	array(
		'state'          => Penalis_Editorial_Policy::STATE_REJECTED,
		'action'         => Penalis_Editorial_Policy::ACTION_REOPEN,
		'can_review'     => true,
		'expected_cycle' => 0,
		'current_cycle'  => 0,
	)
);
penalis_assert( $open_rejected['allowed'], 'Reopening a rejected submission does not need a cycle.' );
penalis_same( Penalis_Editorial_Policy::STATE_CHANGES_REQUESTED, $open_rejected['state'], 'Reopening returns the changes-requested state.' );

// Initial state for posts that predate the workflow.
penalis_same( Penalis_Editorial_Policy::STATE_PUBLISHED, Penalis_Editorial_Policy::initial_state_for_post_status( 'publish' ), 'A legacy published post starts as published.' );
penalis_same( Penalis_Editorial_Policy::STATE_PENDING_REVIEW, Penalis_Editorial_Policy::initial_state_for_post_status( 'pending' ), 'A legacy pending post starts as pending review.' );
penalis_same( Penalis_Editorial_Policy::STATE_DRAFT, Penalis_Editorial_Policy::initial_state_for_post_status( 'draft' ), 'A legacy draft starts as draft.' );
penalis_same( Penalis_Editorial_Policy::STATE_DRAFT, Penalis_Editorial_Policy::initial_state_for_post_status( 'private' ), 'A private post is treated as a draft.' );
penalis_same( Penalis_Editorial_Policy::STATE_DRAFT, Penalis_Editorial_Policy::initial_state_for_post_status( '' ), 'A missing post status is treated as a draft.' );

// A legacy published post is read-only to its writer.
penalis_assert(
	! Penalis_Editorial_Policy::writer_can_edit_state(
		Penalis_Editorial_Policy::initial_state_for_post_status( 'publish' )
	),
	'A legacy published post is not editable by its writer.'
);

// Bounded history append.
$history_entry = array(
	'action'       => Penalis_Editorial_Policy::ACTION_SUBMIT,
	'actor_id'     => 7,
	'created_at'   => 1730000000,
	'review_cycle' => 1,
);
$history = array();
for ( $i = 1; $i <= Penalis_Editorial_Policy::HISTORY_LIMIT + 5; $i++ ) {
	$entry = $history_entry;
	$entry['review_cycle'] = $i;
	$history = Penalis_Editorial_Policy::append_history_entry( $history, $entry );
}
penalis_same( Penalis_Editorial_Policy::HISTORY_LIMIT, count( $history ), 'History is trimmed to the limit.' );
penalis_same( Penalis_Editorial_Policy::HISTORY_LIMIT + 5, $history[ count( $history ) - 1 ]['review_cycle'], 'The newest history entry is kept.' );
penalis_same( 6, $history[0]['review_cycle'], 'The oldest history entries are dropped first.' );
penalis_assert( Penalis_Editorial_Policy::is_valid_history( $history ), 'A trimmed history is still valid.' );
penalis_same( 1, count( Penalis_Editorial_Policy::append_history_entry( 'not-an-array', $history_entry ) ), 'A non-array history is replaced by a fresh list.' );

// Combined action guard.
$writer_submit = Penalis_Editorial_Policy::evaluate_action(
	array(
		'state'    => Penalis_Editorial_Policy::STATE_DRAFT,
		'action'   => Penalis_Editorial_Policy::ACTION_SUBMIT,
		'is_owner' => true,
	)
);
penalis_assert( $writer_submit['allowed'], 'The owner may submit a draft.' );
penalis_same( Penalis_Editorial_Policy::STATE_PENDING_REVIEW, $writer_submit['state'], 'Submitting returns the pending review state.' );

$not_owner = Penalis_Editorial_Policy::evaluate_action(
	array(
		'state'    => Penalis_Editorial_Policy::STATE_DRAFT,
		'action'   => Penalis_Editorial_Policy::ACTION_SUBMIT,
		'is_owner' => false,
	)
);
penalis_assert( ! $not_owner['allowed'], 'A writer cannot submit someone else\'s draft.' );
penalis_assert( '' !== $not_owner['error'], 'A denied action explains why.' );

$writer_approve = Penalis_Editorial_Policy::evaluate_action(
	array(
		'state'      => Penalis_Editorial_Policy::STATE_PENDING_REVIEW,
		'action'     => Penalis_Editorial_Policy::ACTION_APPROVE,
		'is_owner'   => true,
		'can_review' => false,
	)
);
penalis_assert( ! $writer_approve['allowed'], 'A writer cannot approve their own submission.' );

$reviewer_approve = Penalis_Editorial_Policy::evaluate_action(
	array(
		'state'          => Penalis_Editorial_Policy::STATE_PENDING_REVIEW,
		'action'         => Penalis_Editorial_Policy::ACTION_APPROVE,
		'can_review'     => true,
		'expected_cycle' => 2,
		'current_cycle'  => 2,
	)
);
penalis_assert( $reviewer_approve['allowed'], 'A reviewer may approve the current cycle.' );
penalis_same( Penalis_Editorial_Policy::STATE_PUBLISHED, $reviewer_approve['state'], 'Approval returns the published state.' );

$stale_approve = Penalis_Editorial_Policy::evaluate_action(
	array(
		'state'          => Penalis_Editorial_Policy::STATE_PENDING_REVIEW,
		'action'         => Penalis_Editorial_Policy::ACTION_APPROVE,
		'can_review'     => true,
		'expected_cycle' => 1,
		'current_cycle'  => 2,
	)
);
penalis_assert( ! $stale_approve['allowed'], 'A stale reviewer decision is denied.' );

$missing_feedback = Penalis_Editorial_Policy::evaluate_action(
	array(
		'state'          => Penalis_Editorial_Policy::STATE_PENDING_REVIEW,
		'action'         => Penalis_Editorial_Policy::ACTION_REQUEST_CHANGES,
		'can_review'     => true,
		'feedback'       => '   ',
		'expected_cycle' => 1,
		'current_cycle'  => 1,
	)
);
penalis_assert( ! $missing_feedback['allowed'], 'Requesting changes without feedback is denied.' );

$with_feedback = Penalis_Editorial_Policy::evaluate_action(
	array(
		'state'          => Penalis_Editorial_Policy::STATE_PENDING_REVIEW,
		'action'         => Penalis_Editorial_Policy::ACTION_REQUEST_CHANGES,
		'can_review'     => true,
		'feedback'       => 'Perbaiki paragraf kedua.',
		'expected_cycle' => 1,
		'current_cycle'  => 1,
	)
);
penalis_assert( $with_feedback['allowed'], 'Requesting changes with feedback is allowed.' );
penalis_same( Penalis_Editorial_Policy::STATE_CHANGES_REQUESTED, $with_feedback['state'], 'Requested changes return the writer state.' );

$published_edit = Penalis_Editorial_Policy::evaluate_action(
	array(
		'state'    => Penalis_Editorial_Policy::STATE_PUBLISHED,
		'action'   => Penalis_Editorial_Policy::ACTION_SUBMIT,
		'is_owner' => true,
	)
);
penalis_assert( ! $published_edit['allowed'], 'A published article cannot be resubmitted.' );

$unknown_action = Penalis_Editorial_Policy::evaluate_action(
	array(
		'state'    => Penalis_Editorial_Policy::STATE_DRAFT,
		'action'   => 'publish',
		'is_owner' => true,
	)
);
penalis_assert( ! $unknown_action['allowed'], 'An unknown action is denied.' );

// Metadata contract.
penalis_same( 9, count( Penalis_Editorial_Policy::metadata_keys() ), 'The workflow owns nine metadata keys.' );
penalis_assert(
	in_array( '_penalis_editorial_state', Penalis_Editorial_Policy::metadata_keys(), true ),
	'The editorial state key is part of the contract.'
);
penalis_assert(
	! in_array( '_penalis_pending_revision_id', Penalis_Editorial_Policy::metadata_keys(), true ),
	'No pending-revision key exists after the published-article decision.'
);

// History validation.
$valid_entry = array(
	'action'       => Penalis_Editorial_Policy::ACTION_REQUEST_CHANGES,
	'actor_id'     => 12,
	'created_at'   => 1730000000,
	'review_cycle' => 1,
	'feedback'     => 'Mohon tambahkan sumber pada paragraf kedua.',
);
penalis_assert( Penalis_Editorial_Policy::is_valid_history_entry( $valid_entry ), 'A complete history entry is valid.' );
penalis_assert( Penalis_Editorial_Policy::is_valid_history( array( $valid_entry ) ), 'A bounded history list is valid.' );
penalis_assert( Penalis_Editorial_Policy::is_valid_history( array() ), 'An empty history is valid.' );
penalis_assert( ! Penalis_Editorial_Policy::is_valid_history_entry( 'not-an-array' ), 'A non-array history entry is invalid.' );

$missing_action = $valid_entry;
unset( $missing_action['action'] );
penalis_assert( ! Penalis_Editorial_Policy::is_valid_history_entry( $missing_action ), 'A history entry without an action is invalid.' );

$bad_action = $valid_entry;
$bad_action['action'] = 'publish';
penalis_assert( ! Penalis_Editorial_Policy::is_valid_history_entry( $bad_action ), 'A history entry with an unknown action is invalid.' );

$bad_actor = $valid_entry;
$bad_actor['actor_id'] = 0;
penalis_assert( ! Penalis_Editorial_Policy::is_valid_history_entry( $bad_actor ), 'A history entry without an actor is invalid.' );

$bad_time = $valid_entry;
$bad_time['created_at'] = 0;
penalis_assert( ! Penalis_Editorial_Policy::is_valid_history_entry( $bad_time ), 'A history entry without a timestamp is invalid.' );

$bad_cycle = $valid_entry;
$bad_cycle['review_cycle'] = 0;
penalis_assert( ! Penalis_Editorial_Policy::is_valid_history_entry( $bad_cycle ), 'A history entry without a review cycle is invalid.' );

$bad_feedback = $valid_entry;
$bad_feedback['feedback'] = array( 'not', 'a', 'string' );
penalis_assert( ! Penalis_Editorial_Policy::is_valid_history_entry( $bad_feedback ), 'Non-string feedback is invalid.' );

$oversized = array();
for ( $i = 0; $i <= Penalis_Editorial_Policy::HISTORY_LIMIT; $i++ ) {
	$oversized[] = $valid_entry;
}
penalis_assert( ! Penalis_Editorial_Policy::is_valid_history( $oversized ), 'History beyond the limit is invalid.' );
penalis_assert(
	Penalis_Editorial_Policy::is_valid_history( array_slice( $oversized, 0, Penalis_Editorial_Policy::HISTORY_LIMIT ) ),
	'History at the limit is valid.'
);

/* -------------------------------------------------------------------------
 * Editorial workflow persistence (V2)
 * ---------------------------------------------------------------------- */

/**
 * Register a test post.
 *
 * @param int    $id     Post ID.
 * @param int    $author Author ID.
 * @param string $status Post status.
 * @return WP_Post
 */
function penalis_editorial_post( $id, $author, $status = 'draft' ) {
	$post              = new WP_Post();
	$post->ID          = (int) $id;
	$post->post_author = (int) $author;
	$post->post_status = $status;
	$post->post_title  = 'Karya ' . $id;

	$GLOBALS['penalis_test_posts'][ (int) $id ] = $post;

	return $post;
}

/**
 * Register an active writer account.
 *
 * @param int $id User ID.
 * @return WP_User
 */
function penalis_editorial_writer( $id ) {
	$user = new WP_User( $id, array( 'penalis_writer' ) );
	$user->meta[ Penalis_Account_Status::META_STATUS ] = array( Penalis_Policy::STATUS_ACTIVE );
	$user->meta[ Penalis_Account_Status::META_ACCESS ] = array( '1' );

	$GLOBALS['penalis_test_users'][ (int) $id ] = $user;

	return $user;
}

/**
 * Register an administrator account.
 *
 * @param int $id User ID.
 * @return WP_User
 */
function penalis_editorial_admin( $id ) {
	$user = new WP_User( $id, array( 'administrator' ) );

	$GLOBALS['penalis_test_users'][ (int) $id ] = $user;

	return $user;
}

// Legacy posts infer their state from the WordPress post status.
penalis_reset();
penalis_editorial_writer( 10 );
penalis_editorial_post( 100, 10, 'publish' );
penalis_editorial_post( 101, 10, 'pending' );
penalis_editorial_post( 102, 10, 'draft' );

penalis_same( Penalis_Editorial_Policy::STATE_PUBLISHED, Penalis_Editorial_Workflow::get_state( 100 ), 'A legacy published post reads as published.' );
penalis_same( Penalis_Editorial_Policy::STATE_PENDING_REVIEW, Penalis_Editorial_Workflow::get_state( 101 ), 'A legacy pending post reads as pending review.' );
penalis_same( Penalis_Editorial_Policy::STATE_DRAFT, Penalis_Editorial_Workflow::get_state( 102 ), 'A legacy draft reads as draft.' );
penalis_same( '', Penalis_Editorial_Workflow::get_state( 999 ), 'A missing post has no state.' );
penalis_same( 0, Penalis_Editorial_Workflow::get_review_cycle( 102 ), 'A legacy post has no review cycle.' );
penalis_same( '', Penalis_Editorial_Workflow::get_feedback( 102 ), 'A legacy post has no feedback.' );
penalis_same( array(), Penalis_Editorial_Workflow::get_history( 102 ), 'A legacy post has no history.' );

// Reading state never writes metadata.
penalis_assert( ! isset( $GLOBALS['penalis_test_posts'][100]->meta[ Penalis_Editorial_Policy::META_STATE ] ), 'Reading a legacy post does not write workflow metadata.' );

// Writer editability.
penalis_assert( Penalis_Editorial_Workflow::can_writer_edit( 102, 10 ), 'A writer may edit their own draft.' );
penalis_assert( ! Penalis_Editorial_Workflow::can_writer_edit( 101, 10 ), 'A writer may not edit a submission under review.' );
penalis_assert( ! Penalis_Editorial_Workflow::can_writer_edit( 100, 10 ), 'A writer may not edit a published article.' );
penalis_assert( ! Penalis_Editorial_Workflow::can_writer_edit( 102, 11 ), 'A writer may not edit another writer\'s draft.' );
penalis_assert( ! Penalis_Editorial_Workflow::can_writer_edit( 102, 0 ), 'A guest may not edit a draft.' );

// A writer without write access cannot edit even their own draft.
$GLOBALS['penalis_test_users'][10]->meta[ Penalis_Account_Status::META_ACCESS ] = array( '0' );
penalis_assert( ! Penalis_Editorial_Workflow::can_writer_edit( 102, 10 ), 'A writer without access cannot edit a draft.' );
$GLOBALS['penalis_test_users'][10]->meta[ Penalis_Account_Status::META_ACCESS ] = array( '1' );

// Reviewer permission.
penalis_editorial_admin( 20 );
$GLOBALS['penalis_test_users'][21] = new WP_User( 21, array( 'editor' ) );
penalis_assert( Penalis_Editorial_Workflow::can_review( 20 ), 'An administrator may review.' );
penalis_assert( Penalis_Editorial_Workflow::can_review( 21 ), 'An editor may review.' );
penalis_assert( ! Penalis_Editorial_Workflow::can_review( 10 ), 'A writer may not review.' );
penalis_assert( ! Penalis_Editorial_Workflow::can_review( 0 ), 'A guest may not review.' );

// Penalis admin access is capability-based: editors curate, administrators manage.
$GLOBALS['penalis_test_current_user'] = 21;
penalis_assert( Penalis_Admin::can_access(), 'An editor may open the Penalis screens.' );
penalis_assert( ! Penalis_Admin::can_manage_writers(), 'An editor may not manage writer accounts.' );
penalis_assert( ! Penalis_Admin::can_manage_settings(), 'An editor may not change site-wide settings.' );

$GLOBALS['penalis_test_current_user'] = 20;
penalis_assert( Penalis_Admin::can_access(), 'An administrator may open the Penalis screens.' );
penalis_assert( Penalis_Admin::can_manage_writers(), 'An administrator may manage writer accounts.' );
penalis_assert( Penalis_Admin::can_manage_settings(), 'An administrator may change site-wide settings.' );

$GLOBALS['penalis_test_current_user'] = 10;
penalis_assert( ! Penalis_Admin::can_access(), 'A writer may not open the Penalis screens.' );
unset( $GLOBALS['penalis_test_current_user'] );

// Submit: draft -> pending.
penalis_reset();
penalis_editorial_writer( 10 );
penalis_editorial_post( 200, 10, 'draft' );
$internal_links = '<a href="/panduan/" target="_self">Internal</a><a href="https://EXAMPLE.com./karya/">Same host</a>'
	. '<a href="#bagian">Fragment</a><a href="mailto:redaksi@example.com">Email</a><a href="tel:+62000">Phone</a>';
$hidden_links   = '<!-- <a href="https://external.test/">Comment</a> --><textarea><a href="https://external.test/">Text</a></textarea>';
$draft_content  = '<p>Path C:\drafts</p>' . $internal_links . $hidden_links
	. '<a href="https://external.test/?a=1&amp;b=2" title="A > B" target="_self" rel="opener sponsored NOFOLLOW sponsored">External</a>';
$GLOBALS['penalis_test_posts'][200]->post_content = $draft_content;

$result = Penalis_Editorial_Workflow::apply( 200, Penalis_Editorial_Policy::ACTION_SUBMIT, array( 'actor_id' => 10 ) );
penalis_assert( ! is_wp_error( $result ), 'The owner may submit a draft.' );
penalis_same( Penalis_Editorial_Policy::STATE_PENDING_REVIEW, $result['state'], 'Submission moves the editorial state to pending review.' );
penalis_same( 'pending', $result['status'], 'Submission moves the post to the pending status.' );
penalis_same( 1, $result['cycle'], 'The first submission starts review cycle 1.' );
penalis_same( 'pending', $GLOBALS['penalis_test_posts'][200]->post_status, 'The stored post status is pending.' );
penalis_same( Penalis_Editorial_Policy::STATE_PENDING_REVIEW, Penalis_Editorial_Workflow::get_state( 200 ), 'The stored editorial state is pending review.' );
penalis_assert( Penalis_Editorial_Workflow::get_submitted_at( 200 ) > 0, 'Submission records a timestamp.' );
penalis_same( 1, count( Penalis_Editorial_Workflow::get_history( 200 ) ), 'Submission appends one history entry.' );
penalis_same( Penalis_Editorial_Policy::ACTION_SUBMIT, Penalis_Editorial_Workflow::get_history( 200 )[0]['action'], 'The history entry records the action.' );
penalis_same( 10, Penalis_Editorial_Workflow::get_history( 200 )[0]['actor_id'], 'The history entry records the actor.' );
$submitted_content = get_post( 200 )->post_content;
penalis_assert( str_contains( $submitted_content, 'target="_blank" rel="ugc nofollow noopener sponsored"' ), 'Submit normalizes outbound links and keeps other rel tokens.' );
penalis_assert( str_contains( $submitted_content, 'href="https://external.test/?a=1&amp;b=2" title="A > B"' ), 'Submit preserves other anchor attributes.' );
penalis_assert( str_starts_with( $submitted_content, '<p>Path C:\drafts</p>' . $internal_links . $hidden_links ), 'Submit preserves backslashes, internal links, comments, and raw text.' );

// A submission cannot be submitted twice.
$again = Penalis_Editorial_Workflow::apply( 200, Penalis_Editorial_Policy::ACTION_SUBMIT, array( 'actor_id' => 10 ) );
penalis_assert( is_wp_error( $again ), 'A submission under review cannot be submitted again.' );
penalis_same( 'penalis_editorial_denied', $again->get_error_code(), 'A denied action returns the editorial error code.' );

// A writer cannot submit someone else's draft.
penalis_editorial_writer( 11 );
penalis_editorial_post( 201, 11, 'draft' );
$foreign = Penalis_Editorial_Workflow::apply( 201, Penalis_Editorial_Policy::ACTION_SUBMIT, array( 'actor_id' => 10 ) );
penalis_assert( is_wp_error( $foreign ), 'A writer cannot submit another writer\'s draft.' );
penalis_same( 'draft', $GLOBALS['penalis_test_posts'][201]->post_status, 'A denied submission leaves the post untouched.' );

// A writer cannot approve their own submission.
$self_approve = Penalis_Editorial_Workflow::apply( 200, Penalis_Editorial_Policy::ACTION_APPROVE, array( 'actor_id' => 10, 'expected_cycle' => 1 ) );
penalis_assert( is_wp_error( $self_approve ), 'A writer cannot approve their own submission.' );
penalis_same( 'pending', $GLOBALS['penalis_test_posts'][200]->post_status, 'A denied approval leaves the post pending.' );

// Request changes: pending -> draft with feedback.
penalis_editorial_admin( 20 );
$changes = Penalis_Editorial_Workflow::apply(
	200,
	Penalis_Editorial_Policy::ACTION_REQUEST_CHANGES,
	array(
		'actor_id'       => 20,
		'feedback'       => 'Tambahkan sumber pada paragraf kedua.',
		'expected_cycle' => 1,
	)
);
penalis_assert( ! is_wp_error( $changes ), 'An administrator may request changes.' );
penalis_same( Penalis_Editorial_Policy::STATE_CHANGES_REQUESTED, $changes['state'], 'Requested changes set the writer state.' );
penalis_same( 'draft', $changes['status'], 'Requested changes return the post to draft.' );
penalis_same( 1, $changes['cycle'], 'A reviewer decision does not start a new cycle.' );
penalis_same( 'Tambahkan sumber pada paragraf kedua.', Penalis_Editorial_Workflow::get_feedback( 200 ), 'Feedback is stored for the writer.' );
penalis_assert( Penalis_Editorial_Workflow::get_reviewed_at( 200 ) > 0, 'A reviewer decision records a timestamp.' );
penalis_same( 2, count( Penalis_Editorial_Workflow::get_history( 200 ) ), 'A reviewer decision appends a history entry.' );
penalis_assert( Penalis_Editorial_Workflow::can_writer_edit( 200, 10 ), 'The writer may edit after requested changes.' );

// Feedback is required for request-changes.
penalis_editorial_post( 202, 10, 'draft' );
Penalis_Editorial_Workflow::apply( 202, Penalis_Editorial_Policy::ACTION_SUBMIT, array( 'actor_id' => 10 ) );
$no_feedback = Penalis_Editorial_Workflow::apply(
	202,
	Penalis_Editorial_Policy::ACTION_REQUEST_CHANGES,
	array( 'actor_id' => 20, 'expected_cycle' => 1 )
);
penalis_assert( is_wp_error( $no_feedback ), 'Requesting changes without feedback is denied.' );
penalis_same( 'pending', $GLOBALS['penalis_test_posts'][202]->post_status, 'A denied request-changes leaves the post pending.' );

// Resubmit: changes_requested -> pending, cycle 2.
$GLOBALS['penalis_test_posts'][200]->post_content .= '<A HREF=//external.test/updated>Updated</A>';
$resubmit = Penalis_Editorial_Workflow::apply( 200, Penalis_Editorial_Policy::ACTION_RESUBMIT, array( 'actor_id' => 10 ) );
penalis_assert( ! is_wp_error( $resubmit ), 'The writer may resubmit after requested changes.' );
penalis_same( Penalis_Editorial_Policy::STATE_PENDING_REVIEW, $resubmit['state'], 'Resubmission returns to pending review.' );
penalis_same( 2, $resubmit['cycle'], 'Resubmission starts review cycle 2.' );
penalis_same( '', Penalis_Editorial_Workflow::get_feedback( 200 ), 'Resubmission clears the addressed feedback.' );
$resubmitted_content = get_post( 200 )->post_content;
penalis_assert( str_starts_with( $resubmitted_content, $submitted_content ), 'Resubmit leaves already-normalized content intact.' );
penalis_assert( str_contains( $resubmitted_content, 'target="_blank" rel="ugc nofollow noopener">Updated' ), 'Resubmit normalizes newly added protocol-relative links.' );

// A stale decision from the previous cycle is refused.
$stale = Penalis_Editorial_Workflow::apply(
	200,
	Penalis_Editorial_Policy::ACTION_APPROVE,
	array( 'actor_id' => 20, 'expected_cycle' => 1 )
);
penalis_assert( is_wp_error( $stale ), 'A decision from an older review cycle is refused.' );
penalis_same( 'pending', $GLOBALS['penalis_test_posts'][200]->post_status, 'A stale decision leaves the post pending.' );

// Approve: pending -> publish.
$GLOBALS['penalis_test_posts'][200]->post_content .= '<a href="https://external.test/review">Added during review</a>';
$approve = Penalis_Editorial_Workflow::apply(
	200,
	Penalis_Editorial_Policy::ACTION_APPROVE,
	array( 'actor_id' => 20, 'expected_cycle' => 2 )
);
penalis_assert( ! is_wp_error( $approve ), 'An administrator may approve the current cycle.' );
penalis_same( Penalis_Editorial_Policy::STATE_PUBLISHED, $approve['state'], 'Approval sets the published state.' );
penalis_same( 'publish', $approve['status'], 'Approval publishes the post.' );
penalis_same( 'publish', $GLOBALS['penalis_test_posts'][200]->post_status, 'The stored post status is publish.' );
penalis_same( '', Penalis_Editorial_Workflow::get_feedback( 200 ), 'Approval leaves no feedback behind.' );
penalis_assert( ! Penalis_Editorial_Workflow::can_writer_edit( 200, 10 ), 'A published article is read-only to its writer.' );
penalis_assert( str_contains( get_post( 200 )->post_content, 'target="_blank" rel="ugc nofollow noopener">Added during review' ), 'Approve also normalizes links added by a reviewer.' );

// Direct admin posts remain outside link normalization, including legacy review metadata.
$advertorial_content = '<a href="https://advertiser.test/">Advertiser</a>';
$advertorial         = penalis_editorial_post( 290, 20 );
wp_update_post(
	array(
		'ID'           => $advertorial->ID,
		'post_status'  => 'pending',
		'post_content' => $advertorial_content,
	)
);
penalis_same( $advertorial_content, get_post( $advertorial->ID )->post_content, 'A direct WordPress post save preserves advertorial links.' );
update_post_meta( $advertorial->ID, Penalis_Editorial_Policy::META_REVIEW_CYCLE, 1 );
$advertorial_approval = Penalis_Editorial_Workflow::apply(
	$advertorial->ID,
	Penalis_Editorial_Policy::ACTION_APPROVE,
	array( 'actor_id' => 20, 'expected_cycle' => 1 )
);
penalis_assert( ! is_wp_error( $advertorial_approval ), 'An admin can approve a pending post with a valid review cycle.' );
penalis_same( $advertorial_content, get_post( $advertorial->ID )->post_content, 'Approval preserves links when the post has no Penalis submission.' );

// A published article cannot be submitted again.
$republish = Penalis_Editorial_Workflow::apply( 200, Penalis_Editorial_Policy::ACTION_SUBMIT, array( 'actor_id' => 10 ) );
penalis_assert( is_wp_error( $republish ), 'A published article cannot be resubmitted.' );

// Reject: pending -> draft, rejected state.
penalis_editorial_post( 203, 10, 'draft' );
Penalis_Editorial_Workflow::apply( 203, Penalis_Editorial_Policy::ACTION_SUBMIT, array( 'actor_id' => 10 ) );
$reject = Penalis_Editorial_Workflow::apply(
	203,
	Penalis_Editorial_Policy::ACTION_REJECT,
	array(
		'actor_id'       => 20,
		'feedback'       => 'Isinya tidak sesuai prinsip komunitas.',
		'expected_cycle' => 1,
	)
);
penalis_assert( ! is_wp_error( $reject ), 'An administrator may reject a submission.' );
penalis_same( Penalis_Editorial_Policy::STATE_REJECTED, $reject['state'], 'Rejection sets the rejected state.' );
penalis_same( 'draft', $reject['status'], 'A rejected submission is not publicly visible.' );
penalis_same( 'Isinya tidak sesuai prinsip komunitas.', Penalis_Editorial_Workflow::get_feedback( 203 ), 'Rejection feedback is stored.' );
penalis_assert( ! Penalis_Editorial_Workflow::can_writer_edit( 203, 10 ), 'A rejected submission is closed to the writer.' );

// A rejected submission cannot be resubmitted.
$rejected_resubmit = Penalis_Editorial_Workflow::apply( 203, Penalis_Editorial_Policy::ACTION_RESUBMIT, array( 'actor_id' => 10 ) );
penalis_assert( is_wp_error( $rejected_resubmit ), 'A rejected submission cannot be resubmitted.' );
penalis_same( Penalis_Editorial_Policy::STATE_REJECTED, Penalis_Editorial_Workflow::get_state( 203 ), 'A denied resubmission keeps the rejected state.' );

// Reopen: rejected -> changes_requested.
$reopen = Penalis_Editorial_Workflow::apply( 203, Penalis_Editorial_Policy::ACTION_REOPEN, array( 'actor_id' => 20 ) );
penalis_assert( ! is_wp_error( $reopen ), 'An administrator may reopen a rejected submission.' );
penalis_same( Penalis_Editorial_Policy::STATE_CHANGES_REQUESTED, $reopen['state'], 'Reopening makes the submission editable again.' );
penalis_assert( Penalis_Editorial_Workflow::can_writer_edit( 203, 10 ), 'The writer may edit after an administrator reopens the submission.' );

// A writer cannot reopen.
penalis_editorial_post( 204, 10, 'draft' );
Penalis_Editorial_Workflow::apply( 204, Penalis_Editorial_Policy::ACTION_SUBMIT, array( 'actor_id' => 10 ) );
Penalis_Editorial_Workflow::apply(
	204,
	Penalis_Editorial_Policy::ACTION_REJECT,
	array( 'actor_id' => 20, 'feedback' => 'Ditolak.', 'expected_cycle' => 1 )
);
$writer_reopen = Penalis_Editorial_Workflow::apply( 204, Penalis_Editorial_Policy::ACTION_REOPEN, array( 'actor_id' => 10 ) );
penalis_assert( is_wp_error( $writer_reopen ), 'A writer cannot reopen a rejected submission.' );

// A failed post update leaves the workflow metadata untouched.
penalis_editorial_post( 205, 10, 'draft' );
$GLOBALS['penalis_test_post_update_fails'] = true;
$failed = Penalis_Editorial_Workflow::apply( 205, Penalis_Editorial_Policy::ACTION_SUBMIT, array( 'actor_id' => 10 ) );
penalis_assert( is_wp_error( $failed ), 'A failed post update returns an error.' );
penalis_same( 'penalis_editorial_failed', $failed->get_error_code(), 'A failed post update uses the workflow error code.' );
penalis_assert(
	! isset( $GLOBALS['penalis_test_posts'][205]->meta[ Penalis_Editorial_Policy::META_STATE ] ),
	'A failed update writes no editorial state.'
);
penalis_same( 'draft', $GLOBALS['penalis_test_posts'][205]->post_status, 'A failed update leaves the post status untouched.' );
penalis_same( array(), Penalis_Editorial_Workflow::get_history( 205 ), 'A failed update writes no history.' );
unset( $GLOBALS['penalis_test_post_update_fails'] );

// History stays bounded across many cycles.
penalis_editorial_post( 206, 10, 'draft' );
for ( $i = 0; $i < 30; $i++ ) {
	$submit = 0 === $i
		? Penalis_Editorial_Policy::ACTION_SUBMIT
		: Penalis_Editorial_Policy::ACTION_RESUBMIT;

	$submitted = Penalis_Editorial_Workflow::apply( 206, $submit, array( 'actor_id' => 10 ) );
	penalis_assert( ! is_wp_error( $submitted ), "Cycle {$i} submission is accepted." );

	Penalis_Editorial_Workflow::apply(
		206,
		Penalis_Editorial_Policy::ACTION_REQUEST_CHANGES,
		array(
			'actor_id'       => 20,
			'feedback'       => 'Revisi putaran ' . $i,
			'expected_cycle' => $i + 1,
		)
	);
}
penalis_same( Penalis_Editorial_Policy::HISTORY_LIMIT, count( Penalis_Editorial_Workflow::get_history( 206 ) ), 'Review history stays within the limit.' );
penalis_assert( Penalis_Editorial_Policy::is_valid_history( Penalis_Editorial_Workflow::get_history( 206 ) ), 'The stored history is valid.' );

// A missing post is reported, not silently ignored.
$missing = Penalis_Editorial_Workflow::apply( 999, Penalis_Editorial_Policy::ACTION_SUBMIT, array( 'actor_id' => 10 ) );
penalis_assert( is_wp_error( $missing ), 'A missing post returns an error.' );
penalis_same( 'penalis_not_found', $missing->get_error_code(), 'A missing post uses the not-found error code.' );

// An unauthenticated actor is refused.
penalis_editorial_post( 207, 10, 'draft' );
$guest = Penalis_Editorial_Workflow::apply( 207, Penalis_Editorial_Policy::ACTION_SUBMIT, array( 'actor_id' => 0 ) );
penalis_assert( is_wp_error( $guest ), 'A guest cannot apply a workflow action.' );
penalis_same( 'penalis_not_authenticated', $guest->get_error_code(), 'A guest action uses the authentication error code.' );

