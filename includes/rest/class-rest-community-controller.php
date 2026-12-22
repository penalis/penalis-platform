<?php
/**
 * REST API controller for dashboard notifications, public authors directory, and #KalimatHariIni quotes.
 *
 * @package Penalis_Platform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and handles community, quote, and notification REST endpoints.
 */
final class Penalis_Rest_Community_Controller {

	/**
	 * Register notification, public author, and daily quote routes.
	 *
	 * @param string $route_namespace REST API namespace.
	 * @return void
	 */
	public static function register_routes( $route_namespace ) {
		register_rest_route(
			$route_namespace,
			'/notifications',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'list_notifications' ),
				'permission_callback' => array( 'Penalis_Rest_Api', 'require_logged_in' ),
			)
		);

		register_rest_route(
			$route_namespace,
			'/notifications/read',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'mark_notifications_read' ),
				'permission_callback' => array( 'Penalis_Rest_Api', 'require_logged_in' ),
				'args'                => array(
					'id' => array(
						'type'     => 'string',
						'required' => false,
					),
				),
			)
		);

		register_rest_route(
			$route_namespace,
			'/notifications/preferences',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'save_notification_preferences' ),
				'permission_callback' => array( 'Penalis_Rest_Api', 'require_logged_in' ),
			)
		);

		register_rest_route(
			$route_namespace,
			'/notifications/(?P<id>[a-zA-Z0-9_\-]+)/read',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'mark_notifications_read' ),
				'permission_callback' => array( 'Penalis_Rest_Api', 'require_logged_in' ),
			)
		);

		register_rest_route(
			$route_namespace,
			'/authors',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'handle_public_authors' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'search'   => array(
						'type'     => 'string',
						'required' => false,
					),
					'sort'     => array(
						'type'     => 'string',
						'required' => false,
					),
					'verified' => array(
						'type'     => 'boolean',
						'required' => false,
					),
					'senator'  => array(
						'type'     => 'boolean',
						'required' => false,
					),
					'page'     => array(
						'type'     => 'integer',
						'required' => false,
						'default'  => 1,
					),
					'per_page' => array(
						'type'     => 'integer',
						'required' => false,
						'default'  => Penalis_Policy::AUTHORS_PER_PAGE,
					),
				),
			)
		);

		register_rest_route(
			$route_namespace,
			'/recap',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'handle_my_recap' ),
				'permission_callback' => array( 'Penalis_Rest_Api', 'require_active_writer' ),
			)
		);

		register_rest_route(
			$route_namespace,
			'/quotes',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'handle_public_quotes' ),
					'permission_callback' => '__return_true',
					'args'                => array(
						'search'   => array(
							'type'     => 'string',
							'required' => false,
						),
						'sort'     => array(
							'type'     => 'string',
							'required' => false,
						),
						'page'     => array(
							'type'     => 'integer',
							'required' => false,
							'default'  => 1,
						),
						'per_page' => array(
							'type'     => 'integer',
							'required' => false,
							'default'  => Penalis_Policy::DAILY_QUOTE_PER_PAGE,
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'handle_publish_quote' ),
					'permission_callback' => array( 'Penalis_Rest_Api', 'require_active_writer' ),
					'args'                => array(
						'text' => array(
							'type'     => 'string',
							'required' => true,
						),
					),
				),
			)
		);

		register_rest_route(
			$route_namespace,
			'/quotes/me',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'handle_my_quote' ),
					'permission_callback' => array( 'Penalis_Rest_Api', 'require_active_writer' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( __CLASS__, 'handle_update_my_quote' ),
					'permission_callback' => array( 'Penalis_Rest_Api', 'require_active_writer' ),
					'args'                => array(
						'text' => array(
							'type'     => 'string',
							'required' => true,
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( __CLASS__, 'handle_delete_my_quote' ),
					'permission_callback' => array( 'Penalis_Rest_Api', 'require_active_writer' ),
				),
			)
		);

		register_rest_route(
			$route_namespace,
			'/quotes/(?P<user_id>\d+)',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( __CLASS__, 'handle_moderate_delete_quote' ),
				'permission_callback' => array( 'Penalis_Rest_Api', 'require_reviewer' ),
				'args'                => array(
					'reason' => array(
						'type'     => 'string',
						'required' => false,
					),
				),
			)
		);

		register_rest_route(
			$route_namespace,
			'/quotes/(?P<user_id>\d+)/reaction',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( 'Penalis_Daily_Quote_Reactions', 'handle_post_reaction' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'user_id' => array(
						'type'     => 'integer',
						'required' => true,
					),
					'type'    => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * List the signed-in user's bounded dashboard notifications.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function list_notifications() {
		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) {
			return new WP_Error(
				'penalis_not_authenticated',
				'Kamu harus login terlebih dahulu.',
				array( 'status' => 401 )
			);
		}

		$items = Penalis_Editorial_Notifications::get_for_user( $user_id );

		return new WP_REST_Response(
			array(
				'items'       => $items,
				'unreadCount' => Penalis_Editorial_Notifications::count_unread( $user_id ),
			),
			200
		);
	}

	/**
	 * Mark one notification or all notifications as read for the signed-in user.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function mark_notifications_read( $request ) {
		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) {
			return new WP_Error(
				'penalis_not_authenticated',
				'Kamu harus login terlebih dahulu.',
				array( 'status' => 401 )
			);
		}

		$raw_id          = $request->get_param( 'id' );
		$notification_id = null !== $raw_id ? sanitize_text_field( (string) $raw_id ) : '';
		$result          = Penalis_Editorial_Notifications::mark_read( $user_id, $notification_id );

		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Save the signed-in user's per-action notification channel preferences.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_notification_preferences( $request ) {
		$user_id = get_current_user_id();

		if ( $user_id <= 0 ) {
			return new WP_Error(
				'penalis_not_authenticated',
				'Kamu harus login terlebih dahulu.',
				array( 'status' => 401 )
			);
		}

		$raw = array(
			'dashboard' => $request->get_param( 'dashboard' ),
			'email'     => $request->get_param( 'email' ),
		);

		$preferences = Penalis_Editorial_Notifications::update_preferences( $user_id, $raw );

		return new WP_REST_Response(
			array(
				'preferences' => $preferences,
				'message'     => 'Preferensi notifikasi disimpan.',
			),
			200
		);
	}

	/**
	 * Return the public authors directory.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function handle_public_authors( $request ) {
		$result = Penalis_Authors::query_authors(
			array(
				'search'   => $request->get_param( 'search' ),
				'sort'     => $request->get_param( 'sort' ),
				'verified' => $request->get_param( 'verified' ),
				'senator'  => $request->get_param( 'senator' ),
				'page'     => $request->get_param( 'page' ),
				'per_page' => $request->get_param( 'per_page' ),
			)
		);

		return rest_ensure_response( $result );
	}

	/**
	 * Return the public #KalimatHariIni showcase feed.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function handle_public_quotes( $request ) {
		$result = Penalis_Daily_Quotes::query_quotes(
			array(
				'search'   => $request->get_param( 'search' ),
				'sort'     => $request->get_param( 'sort' ),
				'page'     => $request->get_param( 'page' ),
				'per_page' => $request->get_param( 'per_page' ),
			)
		);

		$response = rest_ensure_response( $result );
		if ( $response instanceof WP_REST_Response ) {
			$response->header( 'Cache-Control', 'no-store, private' );
		}

		return $response;
	}

	/**
	 * Return the signed-in active writer's #KalimatHariIni state and 24-hour quota.
	 *
	 * @return WP_REST_Response
	 */
	public static function handle_my_quote() {
		return rest_ensure_response(
			Penalis_Daily_Quotes::get_writer_state( get_current_user_id() )
		);
	}

	/**
	 * Publish a new #KalimatHariIni for the signed-in active writer.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_publish_quote( $request ) {
		$result = Penalis_Daily_Quotes::publish(
			get_current_user_id(),
			(string) $request->get_param( 'text' )
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response( $result, 201 );
	}

	/**
	 * Edit the signed-in active writer's currently active #KalimatHariIni.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_update_my_quote( $request ) {
		$result = Penalis_Daily_Quotes::update(
			get_current_user_id(),
			(string) $request->get_param( 'text' )
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( $result );
	}

	/**
	 * Delete the signed-in active writer's active #KalimatHariIni.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_delete_my_quote() {
		$result = Penalis_Daily_Quotes::delete_for_user( get_current_user_id() );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( $result );
	}

	/**
	 * Remove a writer's active #KalimatHariIni as a Senator (reviewer moderation).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_moderate_delete_quote( $request ) {
		$target_user_id = (int) $request->get_param( 'user_id' );
		$reason         = (string) $request->get_param( 'reason' );
		$result         = Penalis_Daily_Quotes::moderate_delete( $target_user_id, $reason );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( $result );
	}

	/**
	 * Return the signed-in active writer's Penalis Wrapped summary.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_my_recap() {
		if ( ! Penalis_Writer_Recap::is_enabled() ) {
			return new WP_Error(
				'penalis_wrapped_disabled',
				'Penalis Wrapped saat ini belum dibuka.',
				array( 'status' => 404 )
			);
		}

		return rest_ensure_response(
			Penalis_Writer_Recap::for_writer( get_current_user_id() )
		);
	}
}
