<?php
/**
 * REST API controller for writer account, profile, credentials, and avatar endpoints.
 *
 * @package Penalis_Platform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and handles signed-in account REST endpoints.
 */
final class Penalis_Rest_Account_Controller {

	/**
	 * Register account routes.
	 *
	 * @param string $route_namespace REST API namespace.
	 * @return void
	 */
	public static function register_routes( $route_namespace ) {
		register_rest_route(
			$route_namespace,
			'/account',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_account' ),
				'permission_callback' => array( 'Penalis_Rest_Api', 'require_logged_in' ),
			)
		);

		register_rest_route(
			$route_namespace,
			'/account/profile',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'update_profile' ),
				// Pending accounts may maintain safe profile fields; the handler
				// only accepts display name, bio, and the public-name preference.
				'permission_callback' => array( 'Penalis_Rest_Api', 'require_logged_in' ),
			)
		);

		register_rest_route(
			$route_namespace,
			'/account/password',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'update_password' ),
				'permission_callback' => array( 'Penalis_Rest_Api', 'require_logged_in' ),
			)
		);

		register_rest_route(
			$route_namespace,
			'/account/username',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'change_username' ),
				'permission_callback' => array( 'Penalis_Rest_Api', 'require_logged_in' ),
				'args'                => array(
					'new_username'     => array(
						'type'     => 'string',
						'required' => true,
					),
					'current_password' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			$route_namespace,
			'/account/email',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'request_email_change' ),
					'permission_callback' => array( 'Penalis_Rest_Api', 'require_logged_in' ),
					'args'                => array(
						'new_email'        => array(
							'type'     => 'string',
							'required' => true,
						),
						'current_password' => array(
							'type'     => 'string',
							'required' => true,
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( __CLASS__, 'cancel_email_change' ),
					'permission_callback' => array( 'Penalis_Rest_Api', 'require_logged_in' ),
				),
			)
		);

		register_rest_route(
			$route_namespace,
			'/account/email/confirm',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'confirm_email_change' ),
				// Signed-in only: the challenge is bound to the account that
				// requested it, so a stolen code cannot move another account.
				'permission_callback' => array( 'Penalis_Rest_Api', 'require_logged_in' ),
				'args'                => array(
					'challenge_id' => array(
						'type'     => 'string',
						'required' => true,
					),
					'code'         => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			$route_namespace,
			'/account/email/resend',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'resend_email_change' ),
				'permission_callback' => array( 'Penalis_Rest_Api', 'require_logged_in' ),
			)
		);

		register_rest_route(
			$route_namespace,
			'/account/avatar',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'set_avatar' ),
					'permission_callback' => array( 'Penalis_Rest_Api', 'require_active_writer_or_reviewer' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( __CLASS__, 'remove_avatar' ),
					'permission_callback' => array( 'Penalis_Rest_Api', 'require_active_writer_or_reviewer' ),
				),
			)
		);

		register_rest_route(
			$route_namespace,
			'/account/onboarding/dismiss',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'dismiss_onboarding' ),
				'permission_callback' => array( 'Penalis_Rest_Api', 'require_active_writer' ),
			)
		);
	}

	/**
	 * Return the current account.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_account() {
		$user_id = get_current_user_id();
		$user    = get_userdata( $user_id );

		if ( ! $user ) {
			return new WP_Error( 'penalis_not_authenticated', 'Kamu harus login terlebih dahulu.', array( 'status' => 401 ) );
		}

		$status      = Penalis_Account_Status::get_status( $user_id );
		$can_write   = Penalis_Account_Status::can_write( $user_id );
		$counts      = Penalis_Rest_Serializers::article_counts( $user_id );
		$is_admin    = current_user_can( 'manage_options' );
		$is_reviewer = current_user_can( 'edit_others_posts' );

		// The candidate address is only a display hint; the OTP challenge is
		// the authority and expires independently.
		$pending_email = Penalis_Account_Status::get_pending_email( $user_id );

		if ( '' !== $status ) {
			$status_label = Penalis_Policy::status_label( $status );
		} elseif ( $is_admin ) {
			$status_label = 'Administrator';
		} elseif ( $is_reviewer ) {
			$status_label = 'Reviewer';
		} else {
			$status_label = 'Akun lama';
		}

		return new WP_REST_Response(
			array(
				'id'                      => (int) $user_id,
				'username'                => $user->user_login,
				'displayName'             => $user->display_name,
				'firstName'               => (string) get_user_meta( $user_id, 'first_name', true ),
				'lastName'                => (string) get_user_meta( $user_id, 'last_name', true ),
				'displayNameMode'         => Penalis_Account_Status::get_display_name_mode( $user_id ),
				'avatarId'                => Penalis_Avatar::get_id( $user_id ),
				'hasAvatar'               => Penalis_Avatar::has_avatar( $user_id ),
				'avatarUrl'               => Penalis_Avatar::get_url( $user_id ),
				'email'                   => $user->user_email,
				'pendingEmail'            => $pending_email,
				'canChangeEmail'          => Penalis_Account_Status::can_change_email( $user_id ),
				'canChangeUsername'       => Penalis_Account_Status::can_change_username( $user_id ),
				'description'             => (string) get_user_meta( $user_id, 'description', true ),
				'instagram'               => Penalis_Account_Status::get_instagram( $user_id ),
				'authorUrl'               => get_author_posts_url( $user_id ),
				'status'                  => $status,
				'statusLabel'             => $status_label,
				'role'                    => Penalis_Policy::dashboard_role( $is_admin, $is_reviewer, $status, $can_write ),
				'isAdministrator'         => $is_admin,
				'isReviewer'              => $is_reviewer,
				'isVerified'              => Penalis_Authors::is_user_verified( $user_id ),
				'isSenator'               => Penalis_Authors::is_user_senator( $user_id ),
				'joinedLabel'             => Penalis_Datetime::format_indonesian_month_year_gmt( (string) $user->user_registered ),
				'canWrite'                => $can_write,
				'canView'                 => $is_reviewer || Penalis_Account_Status::can_view_dashboard( $user_id ),
				'emailVerified'           => '1' === (string) get_user_meta( $user_id, Penalis_Account_Status::META_VERIFIED, true ),
				'needsPassword'           => Penalis_Account_Status::needs_password( $user_id ),
				'registeredAt'            => (int) get_user_meta( $user_id, Penalis_Account_Status::META_REGISTERED_AT, true ),
				'approvedAt'              => (int) get_user_meta( $user_id, Penalis_Account_Status::META_APPROVED_AT, true ),
				'counts'                  => $counts,
				'unreadNotifications'     => Penalis_Editorial_Notifications::count_unread( $user_id ),
				'notificationPreferences' => Penalis_Editorial_Notifications::get_preferences( $user_id ),
				'onboardingDismissed'     => Penalis_Account_Status::is_onboarding_dismissed( $user_id ),
				'registrationOn'          => Penalis_Registration::is_registration_enabled(),
			),
			200
		);
	}

	/**
	 * Update safe profile fields.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_profile( $request ) {
		$user_id = get_current_user_id();
		$input   = array();

		$fields = array( 'display_name', 'display_name_mode', 'first_name', 'last_name', 'description', 'instagram' );

		foreach ( $fields as $field ) {
			$value = $request->get_param( $field );
			if ( null !== $value ) {
				$input[ $field ] = $value;
			}
		}

		$mode       = isset( $input['display_name_mode'] ) ? sanitize_key( (string) $input['display_name_mode'] ) : '';
		$validation = $input;
		$mode_field = array(
			'first' => 'first_name',
			'last'  => 'last_name',
		);

		// A partial update may switch the public-name mode without resending the
		// name fields, so validate that mode against the stored values.
		if ( isset( $mode_field[ $mode ] ) ) {
			$required = $mode_field[ $mode ];

			if ( ! isset( $validation[ $required ] ) ) {
				$validation[ $required ] = (string) get_user_meta( $user_id, $required, true );
			}
		}

		$errors = Penalis_Policy::validate_profile( $validation );
		if ( ! empty( $errors ) ) {
			return new WP_Error(
				'penalis_profile_invalid',
				'Perbaiki kolom yang ditandai.',
				array(
					'status' => 400,
					'fields' => $errors,
				)
			);
		}

		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return new WP_Error( 'penalis_not_authenticated', 'Kamu harus login terlebih dahulu.', array( 'status' => 401 ) );
		}

		$update = array( 'ID' => $user_id );

		if ( isset( $input['first_name'] ) ) {
			$update['first_name'] = Penalis_Policy::normalize_person_name( sanitize_text_field( (string) $input['first_name'] ) );
		}

		if ( isset( $input['last_name'] ) ) {
			$update['last_name'] = Penalis_Policy::normalize_person_name( sanitize_text_field( (string) $input['last_name'] ) );
		}

		if ( isset( $input['description'] ) ) {
			$update['description'] = Penalis_Policy::normalize_bio( sanitize_textarea_field( (string) $input['description'] ) );
		}

		if ( Penalis_Policy::is_valid_display_mode( $mode ) ) {
			if ( 'custom' === $mode ) {
				$update['display_name'] = sanitize_text_field( (string) ( $input['display_name'] ?? '' ) );
			} else {
				// Resolve against the incoming names, falling back to stored ones.
				$first = $update['first_name'] ?? (string) get_user_meta( $user_id, 'first_name', true );
				$last  = $update['last_name'] ?? (string) get_user_meta( $user_id, 'last_name', true );

				$update['display_name'] = Penalis_Policy::resolve_display_name( $mode, $first, $last, $user->user_login );
			}
		} elseif ( isset( $input['display_name'] ) ) {
			// Backwards compatibility for clients that only send display_name.
			$update['display_name'] = sanitize_text_field( (string) $input['display_name'] );
			$mode                   = 'custom';
		}

		$result = wp_update_user( $update );

		if ( is_wp_error( $result ) ) {
			return new WP_Error(
				'penalis_profile_update_failed',
				'Profil kamu tidak dapat diperbarui. Silakan coba lagi.',
				array( 'status' => 400 )
			);
		}

		if ( Penalis_Policy::is_valid_display_mode( $mode ) ) {
			update_user_meta( $user_id, Penalis_Account_Status::META_DISPLAY_NAME_MODE, $mode );
		}

		if ( array_key_exists( 'instagram', $input ) ) {
			Penalis_Account_Status::set_instagram( $user_id, (string) $input['instagram'] );
		}

		return self::get_account();
	}

	/**
	 * Permanently dismiss the writer onboarding checklist for the current account.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function dismiss_onboarding() {
		$user_id = get_current_user_id();
		Penalis_Account_Status::set_onboarding_dismissed( $user_id, true );

		return self::get_account();
	}

	/**
	 * Change the authenticated account's login.
	 *
	 * Self-scoped: the user ID comes from the session, never from the request.
	 * The handler enforces eligibility, re-authentication, throttling and
	 * validation; the route only guarantees a signed-in caller.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function change_username( $request ) {
		$result = Penalis_Username_Change::change(
			get_current_user_id(),
			(string) $request->get_param( 'new_username' ),
			(string) $request->get_param( 'current_password' )
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Request an email change.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function request_email_change( $request ) {
		$result = Penalis_Email_Change::request(
			get_current_user_id(),
			(string) $request->get_param( 'new_email' ),
			(string) $request->get_param( 'current_password' )
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response( $result, 202 );
	}

	/**
	 * Cancel a pending email change and invalidate its active OTP challenge.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function cancel_email_change() {
		$result = Penalis_Email_Change::cancel( get_current_user_id() );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return self::get_account();
	}

	/**
	 * Consume an email-change confirmation code.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function confirm_email_change( $request ) {
		$result = Penalis_Email_Change::confirm(
			get_current_user_id(),
			(string) $request->get_param( 'challenge_id' ),
			(string) $request->get_param( 'code' )
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Reissue the code for a pending email change.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function resend_email_change() {
		$result = Penalis_Email_Change::resend( get_current_user_id() );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Upload and assign a standalone profile photo.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function set_avatar( $request ) {
		$user_id = get_current_user_id();

		if ( ! Penalis_Rate_Limiter::guard_and_register( 'avatar_upload', (string) $user_id ) ) {
			return new WP_Error(
				'penalis_rate_limited',
				'Terlalu banyak percobaan mengganti foto profil. Silakan coba lagi nanti.',
				array( 'status' => 429 )
			);
		}

		$files = $request->get_file_params();
		$file  = isset( $files['file'] ) && is_array( $files['file'] ) ? $files['file'] : null;

		if ( null === $file ) {
			return new WP_Error(
				'penalis_avatar_missing',
				'Pilih gambar untuk foto profil kamu.',
				array( 'status' => 400 )
			);
		}

		$result = Penalis_Avatar::upload( $user_id, $file );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return self::get_account();
	}

	/**
	 * Remove the current profile photo.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function remove_avatar() {
		Penalis_Avatar::clear( get_current_user_id() );

		return self::get_account();
	}

	/**
	 * Change the current user's password.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_password( $request ) {
		$user_id = get_current_user_id();

		if ( ! Penalis_Rate_Limiter::guard_and_register( 'password_change', (string) $user_id ) ) {
			return new WP_Error(
				'penalis_rate_limited',
				'Terlalu banyak percobaan. Silakan coba lagi nanti.',
				array( 'status' => 429 )
			);
		}

		$current = (string) $request->get_param( 'current_password' );
		$new     = (string) $request->get_param( 'new_password' );
		$user    = get_userdata( $user_id );

		if ( ! $user || ! wp_check_password( $current, $user->user_pass, $user_id ) ) {
			return new WP_Error(
				'penalis_password_invalid',
				'Password kamu saat ini salah.',
				array( 'status' => 400 )
			);
		}

		$error = Penalis_Policy::validate_password( $new );
		if ( '' !== $error ) {
			return new WP_Error(
				'penalis_password_weak',
				$error,
				array( 'status' => 400 )
			);
		}

		wp_set_password( $new, $user_id );

		// Invalidate every session on other devices while re-issuing a fresh
		// auth cookie and REST nonce for the active browser session.
		$session = Penalis_Account_Status::rotate_sessions_keep_current( $user_id, true );

		Penalis_Emails::send_password_change_notice( $user_id );
		Penalis_Emails::send_admin_password_change_notice( $user_id, 'Pengaturan Dashboard' );

		return new WP_REST_Response(
			array_merge(
				array(
					'message' => 'Password kamu berhasil diubah.',
				),
				$session
			),
			200
		);
	}
}
