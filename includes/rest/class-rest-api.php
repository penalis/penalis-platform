<?php
/**
 * REST API router, permission guards, cache headers, and backward-compatible facade.
 *
 * Domain endpoints live in dedicated controller classes:
 * - `Penalis_Rest_Auth_Controller`
 * - `Penalis_Rest_Account_Controller`
 * - `Penalis_Rest_Articles_Controller`
 * - `Penalis_Rest_Media_Controller`
 * - `Penalis_Rest_Community_Controller`
 * - `Penalis_Rest_Serializers`
 *
 * @package Penalis_Platform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers Penalis REST routes and provides shared permission guards.
 */
final class Penalis_Rest_Api {

	public const NAMESPACE_V1 = 'penalis/v1';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'add_cache_headers' ), 10, 3 );
	}

	/**
	 * Register routes across all domain controllers.
	 *
	 * @return void
	 */
	public static function register_routes() {
		Penalis_Rest_Auth_Controller::register_routes( self::NAMESPACE_V1 );
		Penalis_Rest_Account_Controller::register_routes( self::NAMESPACE_V1 );
		Penalis_Rest_Articles_Controller::register_routes( self::NAMESPACE_V1 );
		Penalis_Rest_Media_Controller::register_routes( self::NAMESPACE_V1 );
		Penalis_Rest_Community_Controller::register_routes( self::NAMESPACE_V1 );
	}

	/**
	 * Require an authenticated user.
	 *
	 * Pending accounts may read their account state. Rejected and suspended
	 * accounts cannot use the dashboard API. Reviewers (administrators and
	 * editors, both holding `edit_others_posts`) are created in wp-admin and have
	 * no Penalis writer status, so they bypass the writer status gate and see the
	 * dashboard in a read-only reviewer mode.
	 *
	 * @return true|WP_Error
	 */
	public static function require_logged_in() {
		if ( ! is_user_logged_in() ) {
			return new WP_Error(
				'penalis_not_authenticated',
				'Kamu harus login terlebih dahulu.',
				array( 'status' => 401 )
			);
		}

		$user_id = get_current_user_id();

		if ( current_user_can( 'edit_others_posts' ) ) {
			return true;
		}

		if ( ! Penalis_Account_Status::can_view_dashboard( $user_id ) ) {
			return new WP_Error(
				'penalis_account_inactive',
				'Akun ini tidak dapat mengakses dashboard penulis.',
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Require an active writer with write capability.
	 *
	 * @return true|WP_Error
	 */
	public static function require_active_writer() {
		$check = self::require_logged_in();
		if ( is_wp_error( $check ) ) {
			return $check;
		}

		$user_id = get_current_user_id();

		if ( ! Penalis_Account_Status::can_write( $user_id ) ) {
			return new WP_Error(
				'penalis_account_inactive',
				'Akun kamu saat ini tidak diizinkan membuat atau mengelola karya tulis.',
				array( 'status' => 403 )
			);
		}

		if ( ! current_user_can( 'edit_posts' ) ) {
			return new WP_Error(
				'penalis_forbidden',
				'Kamu tidak diizinkan melakukan tindakan ini.',
				array( 'status' => rest_authorization_required_code() )
			);
		}

		return true;
	}

	/**
	 * Require an active writer or a reviewer (`edit_others_posts`).
	 *
	 * Used by read-only article detail and review endpoints so administrators and
	 * editors without writer status can inspect submissions.
	 *
	 * @return true|WP_Error
	 */
	public static function require_active_writer_or_reviewer() {
		$check = self::require_logged_in();
		if ( is_wp_error( $check ) ) {
			return $check;
		}

		if ( Penalis_Editorial_Workflow::can_review( get_current_user_id() ) ) {
			return true;
		}

		return self::require_active_writer();
	}

	/**
	 * Require a reviewer (administrator or editor).
	 *
	 * Reviewers do not need writer capabilities: an administrator without the
	 * writer role must still be able to clear the queue.
	 *
	 * @return true|WP_Error
	 */
	public static function require_reviewer() {
		$check = self::require_logged_in();
		if ( is_wp_error( $check ) ) {
			return $check;
		}

		if ( ! Penalis_Editorial_Workflow::can_review( get_current_user_id() ) ) {
			return new WP_Error(
				'penalis_review_forbidden',
				'Kamu tidak memiliki izin untuk me-review karya tulis.',
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Forward registration request to `Penalis_Rest_Auth_Controller`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_registration( $request ) {
		return Penalis_Rest_Auth_Controller::handle_registration( $request );
	}

	/**
	 * Forward verification confirmation to `Penalis_Rest_Auth_Controller`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_verification( $request ) {
		return Penalis_Rest_Auth_Controller::handle_verification( $request );
	}

	/**
	 * Forward verification resend to `Penalis_Rest_Auth_Controller`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_resend( $request ) {
		return Penalis_Rest_Auth_Controller::handle_resend( $request );
	}

	/**
	 * Forward legacy activation request to `Penalis_Rest_Auth_Controller`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_legacy_activate_request( $request ) {
		return Penalis_Rest_Auth_Controller::handle_legacy_activate_request( $request );
	}

	/**
	 * Forward legacy activation confirm to `Penalis_Rest_Auth_Controller`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_legacy_activate_confirm( $request ) {
		return Penalis_Rest_Auth_Controller::handle_legacy_activate_confirm( $request );
	}

	/**
	 * Forward password forgot request to `Penalis_Rest_Auth_Controller`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_password_forgot( $request ) {
		return Penalis_Rest_Auth_Controller::handle_password_forgot( $request );
	}

	/**
	 * Forward password reset request to `Penalis_Rest_Auth_Controller`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_password_reset( $request ) {
		return Penalis_Rest_Auth_Controller::handle_password_reset( $request );
	}

	/**
	 * Forward current account fetch to `Penalis_Rest_Account_Controller`.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_account() {
		return Penalis_Rest_Account_Controller::get_account();
	}

	/**
	 * Forward profile update to `Penalis_Rest_Account_Controller`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_profile( $request ) {
		return Penalis_Rest_Account_Controller::update_profile( $request );
	}

	/**
	 * Forward onboarding dismissal to `Penalis_Rest_Account_Controller`.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function dismiss_onboarding() {
		return Penalis_Rest_Account_Controller::dismiss_onboarding();
	}

	/**
	 * Forward username change to `Penalis_Rest_Account_Controller`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function change_username( $request ) {
		return Penalis_Rest_Account_Controller::change_username( $request );
	}

	/**
	 * Forward email change request to `Penalis_Rest_Account_Controller`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function request_email_change( $request ) {
		return Penalis_Rest_Account_Controller::request_email_change( $request );
	}

	/**
	 * Forward email change cancellation to `Penalis_Rest_Account_Controller`.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function cancel_email_change() {
		return Penalis_Rest_Account_Controller::cancel_email_change();
	}

	/**
	 * Forward email change confirmation to `Penalis_Rest_Account_Controller`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function confirm_email_change( $request ) {
		return Penalis_Rest_Account_Controller::confirm_email_change( $request );
	}

	/**
	 * Forward email change resend to `Penalis_Rest_Account_Controller`.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function resend_email_change() {
		return Penalis_Rest_Account_Controller::resend_email_change();
	}

	/**
	 * Forward avatar upload to `Penalis_Rest_Account_Controller`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function set_avatar( $request ) {
		return Penalis_Rest_Account_Controller::set_avatar( $request );
	}

	/**
	 * Forward avatar removal to `Penalis_Rest_Account_Controller`.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function remove_avatar() {
		return Penalis_Rest_Account_Controller::remove_avatar();
	}

	/**
	 * Forward password update to `Penalis_Rest_Account_Controller`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_password( $request ) {
		return Penalis_Rest_Account_Controller::update_password( $request );
	}

	/**
	 * Forward article list to `Penalis_Rest_Articles_Controller`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function list_articles( $request ) {
		return Penalis_Rest_Articles_Controller::list_articles( $request );
	}

	/**
	 * Forward article list query arg builder to `Penalis_Rest_Articles_Controller`.
	 *
	 * @param int    $user_id  Author ID.
	 * @param string $filter   Requested status or editorial state filter.
	 * @param int    $page     Page number.
	 * @param int    $per_page Items per page.
	 * @return array<string,mixed>
	 */
	public static function editorial_query_args( $user_id, $filter = 'all', $page = 1, $per_page = 10 ) {
		return Penalis_Rest_Articles_Controller::editorial_query_args( $user_id, $filter, $page, $per_page );
	}

	/**
	 * Forward mixed-status orderby filter to `Penalis_Rest_Articles_Controller`.
	 *
	 * @param string   $orderby SQL ORDER BY clause.
	 * @param WP_Query $query   Current query instance.
	 * @return string
	 */
	public static function filter_effective_article_orderby( $orderby, $query ) {
		return Penalis_Rest_Articles_Controller::filter_effective_article_orderby( $orderby, $query );
	}

	/**
	 * Forward single article read to `Penalis_Rest_Articles_Controller`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_article( $request ) {
		return Penalis_Rest_Articles_Controller::get_article( $request );
	}

	/**
	 * Forward single article review read to `Penalis_Rest_Articles_Controller`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_article_review( $request ) {
		return Penalis_Rest_Articles_Controller::get_article_review( $request );
	}

	/**
	 * Forward review queue list to `Penalis_Rest_Articles_Controller`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function list_review_queue( $request ) {
		return Penalis_Rest_Articles_Controller::list_review_queue( $request );
	}

	/**
	 * Forward review decision to `Penalis_Rest_Articles_Controller`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function decide_article( $request ) {
		return Penalis_Rest_Articles_Controller::decide_article( $request );
	}

	/**
	 * Forward article submission to `Penalis_Rest_Articles_Controller`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function submit_article( $request ) {
		return Penalis_Rest_Articles_Controller::submit_article( $request );
	}

	/**
	 * Forward article resubmission to `Penalis_Rest_Articles_Controller`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function resubmit_article( $request ) {
		return Penalis_Rest_Articles_Controller::resubmit_article( $request );
	}

	/**
	 * Forward legacy publish refusal to `Penalis_Rest_Articles_Controller`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_Error
	 */
	public static function reject_legacy_publish( $request ) {
		return Penalis_Rest_Articles_Controller::reject_legacy_publish( $request );
	}

	/**
	 * Forward notification list to `Penalis_Rest_Community_Controller`.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function list_notifications() {
		return Penalis_Rest_Community_Controller::list_notifications();
	}

	/**
	 * Forward notification read-mark to `Penalis_Rest_Community_Controller`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function mark_notifications_read( $request ) {
		return Penalis_Rest_Community_Controller::mark_notifications_read( $request );
	}

	/**
	 * Forward notification preferences save to `Penalis_Rest_Community_Controller`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_notification_preferences( $request ) {
		return Penalis_Rest_Community_Controller::save_notification_preferences( $request );
	}

	/**
	 * Forward media list to `Penalis_Rest_Media_Controller`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function list_media( $request ) {
		return Penalis_Rest_Media_Controller::list_media( $request );
	}

	/**
	 * Forward media delete to `Penalis_Rest_Media_Controller`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_media( $request ) {
		return Penalis_Rest_Media_Controller::delete_media( $request );
	}

	/**
	 * Forward tag creation to `Penalis_Rest_Media_Controller`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_tag( $request ) {
		return Penalis_Rest_Media_Controller::create_tag( $request );
	}

	/**
	 * Forward public authors query to `Penalis_Rest_Community_Controller`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function handle_public_authors( $request ) {
		return Penalis_Rest_Community_Controller::handle_public_authors( $request );
	}

	/**
	 * Forward public quotes query to `Penalis_Rest_Community_Controller`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function handle_public_quotes( $request ) {
		return Penalis_Rest_Community_Controller::handle_public_quotes( $request );
	}

	/**
	 * Forward current writer quote fetch to `Penalis_Rest_Community_Controller`.
	 *
	 * @return WP_REST_Response
	 */
	public static function handle_my_quote() {
		return Penalis_Rest_Community_Controller::handle_my_quote();
	}

	/**
	 * Forward quote publish to `Penalis_Rest_Community_Controller`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_publish_quote( $request ) {
		return Penalis_Rest_Community_Controller::handle_publish_quote( $request );
	}

	/**
	 * Forward quote edit to `Penalis_Rest_Community_Controller`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_update_my_quote( $request ) {
		return Penalis_Rest_Community_Controller::handle_update_my_quote( $request );
	}

	/**
	 * Forward quote delete to `Penalis_Rest_Community_Controller`.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_delete_my_quote() {
		return Penalis_Rest_Community_Controller::handle_delete_my_quote();
	}

	/**
	 * Forward quote moderation delete to `Penalis_Rest_Community_Controller`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_moderate_delete_quote( $request ) {
		return Penalis_Rest_Community_Controller::handle_moderate_delete_quote( $request );
	}

	/**
	 * Add private cache headers to Penalis responses.
	 *
	 * @param WP_HTTP_Response $response Response.
	 * @param WP_REST_Server   $server   Server.
	 * @param WP_REST_Request  $request  Request.
	 * @return WP_HTTP_Response
	 */
	public static function add_cache_headers( $response, $server, $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Hook signature.
		if ( ! $response instanceof WP_REST_Response ) {
			return $response;
		}

		$route = (string) $request->get_route();

		if ( 0 !== strpos( $route, '/' . self::NAMESPACE_V1 ) ) {
			return $response;
		}

		if ( '/' . self::NAMESPACE_V1 . '/authors' === $route && 'random' !== $request->get_param( 'sort' ) ) {
			$response->header( 'Cache-Control', 'public, max-age=120' );
			return $response;
		}

		if (
			'/' . self::NAMESPACE_V1 . '/quotes' === $route &&
			'GET' === strtoupper( (string) $request->get_method() ) &&
			! is_user_logged_in() &&
			'random' !== $request->get_param( 'sort' )
		) {
			$response->header( 'Cache-Control', 'public, max-age=30' );
			return $response;
		}

		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, private, max-age=0' );
		$response->header( 'Pragma', 'no-cache' );
		$response->header( 'X-Robots-Tag', 'noindex, nofollow' );

		return $response;
	}
}
