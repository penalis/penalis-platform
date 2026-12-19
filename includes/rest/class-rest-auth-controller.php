<?php
/**
 * REST API controller for public registration, OTP verification, activation, and password reset.
 *
 * @package Penalis_Platform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and handles authentication-lifecycle REST endpoints.
 */
final class Penalis_Rest_Auth_Controller {

	/**
	 * Register authentication-lifecycle routes.
	 *
	 * @param string $route_namespace REST API namespace.
	 * @return void
	 */
	public static function register_routes( $route_namespace ) {
		register_rest_route(
			$route_namespace,
			'/registration',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_registration' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'display_name'          => array(
						'type'     => 'string',
						'required' => true,
					),
					'user_login'            => array(
						'type'     => 'string',
						'required' => true,
					),
					'user_email'            => array(
						'type'     => 'string',
						'required' => true,
					),
					'password'              => array(
						'type'     => 'string',
						'required' => true,
					),
					'instagram'             => array(
						'type'     => 'string',
						'required' => false,
					),
					'penalis_consent'       => array(
						'type'     => 'string',
						'required' => true,
					),
					'penalis_website'       => array(
						'type'     => 'string',
						'required' => false,
					),
					'cf_turnstile_response' => array(
						'type'     => 'string',
						'required' => false,
					),
				),
			)
		);

		register_rest_route(
			$route_namespace,
			'/verification/confirm',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_verification' ),
				'permission_callback' => '__return_true',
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
			'/verification/resend',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_resend' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'user_email' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			$route_namespace,
			'/legacy/activate',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_legacy_activate_request' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'user_email'            => array(
						'type'     => 'string',
						'required' => true,
					),
					'penalis_website'       => array(
						'type'     => 'string',
						'required' => false,
					),
					'cf_turnstile_response' => array(
						'type'     => 'string',
						'required' => false,
					),
				),
			)
		);

		register_rest_route(
			$route_namespace,
			'/legacy/activate/confirm',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_legacy_activate_confirm' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'challenge_id' => array(
						'type'     => 'string',
						'required' => true,
					),
					'code'         => array(
						'type'     => 'string',
						'required' => true,
					),
					'password'     => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			$route_namespace,
			'/password/forgot',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_password_forgot' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'user_email'            => array(
						'type'     => 'string',
						'required' => true,
					),
					'penalis_website'       => array(
						'type'     => 'string',
						'required' => false,
					),
					'cf_turnstile_response' => array(
						'type'     => 'string',
						'required' => false,
					),
				),
			)
		);

		register_rest_route(
			$route_namespace,
			'/password/reset',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_password_reset' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'key'                   => array(
						'type'     => 'string',
						'required' => true,
					),
					'login'                 => array(
						'type'     => 'string',
						'required' => true,
					),
					'password'              => array(
						'type'     => 'string',
						'required' => true,
					),
					'cf_turnstile_response' => array(
						'type'     => 'string',
						'required' => false,
					),
				),
			)
		);
	}

	/**
	 * Handle registration.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_registration( $request ) {
		$turnstile = Penalis_Turnstile::verify(
			(string) $request->get_param( 'cf_turnstile_response' ),
			'register',
			'penalis-register'
		);

		if ( is_wp_error( $turnstile ) ) {
			return $turnstile;
		}

		$data = array(
			'display_name'    => $request->get_param( 'display_name' ),
			'user_login'      => $request->get_param( 'user_login' ),
			'user_email'      => $request->get_param( 'user_email' ),
			'password'        => $request->get_param( 'password' ),
			'instagram'       => $request->get_param( 'instagram' ),
			'penalis_consent' => $request->get_param( 'penalis_consent' ),
			'penalis_website' => $request->get_param( 'penalis_website' ),
		);

		$result = Penalis_Registration::register( $data );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response( $result, 201 );
	}

	/**
	 * Confirm verification.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_verification( $request ) {
		$result = Penalis_Registration::verify(
			(string) $request->get_param( 'challenge_id' ),
			(string) $request->get_param( 'code' )
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Resend verification email.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_resend( $request ) {
		$result = Penalis_Registration::resend_verification( (string) $request->get_param( 'user_email' ) );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Request a legacy account activation code.
	 *
	 * Always answers generically so the endpoint cannot be used to discover
	 * which addresses belong to legacy accounts.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_legacy_activate_request( $request ) {
		$turnstile = Penalis_Turnstile::verify(
			(string) $request->get_param( 'cf_turnstile_response' ),
			'activate',
			'penalis-activate'
		);

		if ( is_wp_error( $turnstile ) ) {
			return $turnstile;
		}

		$result = Penalis_Legacy_Activation::request(
			array(
				'user_email'      => $request->get_param( 'user_email' ),
				'penalis_website' => $request->get_param( 'penalis_website' ),
			)
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Consume an activation token and set the first password.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_legacy_activate_confirm( $request ) {
		$result = Penalis_Legacy_Activation::activate(
			array(
				'challenge_id' => $request->get_param( 'challenge_id' ),
				'code'         => $request->get_param( 'code' ),
				'password'     => $request->get_param( 'password' ),
			)
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Request a password reset link.
	 *
	 * Accepts an email address only: usernames are public on author archives, so
	 * allowing them would turn a public profile into a reset handle. Always
	 * answers generically so the endpoint cannot be used to discover which
	 * addresses are registered.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_password_forgot( $request ) {
		$turnstile = Penalis_Turnstile::verify(
			(string) $request->get_param( 'cf_turnstile_response' ),
			'forgot',
			'penalis-forgot'
		);

		if ( is_wp_error( $turnstile ) ) {
			return $turnstile;
		}

		$result = Penalis_Password_Reset::request(
			array(
				'user_email'      => $request->get_param( 'user_email' ),
				'penalis_website' => $request->get_param( 'penalis_website' ),
			)
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Consume a reset key and set a new password.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_password_reset( $request ) {
		$turnstile = Penalis_Turnstile::verify(
			(string) $request->get_param( 'cf_turnstile_response' ),
			'reset',
			'penalis-reset'
		);

		if ( is_wp_error( $turnstile ) ) {
			return $turnstile;
		}

		$result = Penalis_Password_Reset::reset(
			array(
				'key'      => $request->get_param( 'key' ),
				'login'    => $request->get_param( 'login' ),
				'password' => $request->get_param( 'password' ),
			)
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response( $result, 200 );
	}
}
