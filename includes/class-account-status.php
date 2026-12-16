<?php
/**
 * Account status persistence and transitions.
 *
 * @package Penalis_Platform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Centralizes all account-status reads and writes.
 */
final class Penalis_Account_Status {

	public const META_STATUS            = '_penalis_account_status';
	public const META_ACCESS            = '_penalis_access_enabled';
	public const META_VERIFIED          = '_penalis_email_verified';
	public const META_REGISTERED_AT     = '_penalis_registered_at';
	public const META_APPROVED_AT       = '_penalis_approved_at';
	public const META_APPROVED_BY       = '_penalis_approved_by';
	public const META_LOG               = '_penalis_status_log';
	public const META_MAIL_FAILED       = '_penalis_last_email_failed_at';
	public const META_MAIL_CONTEXT      = '_penalis_last_email_failed_context';
	public const META_DISPLAY_NAME_MODE = '_penalis_display_name_mode';
	public const META_NEEDS_PASSWORD    = '_penalis_needs_password';
	public const META_INSTAGRAM         = '_penalis_instagram';
	public const META_SENATOR           = '_penalis_is_senator';

	public const META_ONBOARDING_DISMISSED = '_penalis_onboarding_dismissed';

	public const META_EMAIL_CHANGE_NEW     = '_penalis_email_change_new_email';
	public const META_EMAIL_CHANGE_EXPIRES = '_penalis_email_change_expires';

	/**
	 * Lifetime of an unconfirmed email-change request in seconds (1 hour).
	 */
	public const EMAIL_CHANGE_TTL = 3600;

	public const LOG_LIMIT = 20;

	/**
	 * Read the status for a user.
	 *
	 * @param int $user_id User ID.
	 * @return string Status or empty string for legacy accounts.
	 */
	public static function get_status( $user_id ) {
		$status = get_user_meta( (int) $user_id, self::META_STATUS, true );
		return is_string( $status ) ? $status : '';
	}

	/**
	 * Whether plugin access is explicitly enabled.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function is_access_enabled( $user_id ) {
		return '1' === (string) get_user_meta( (int) $user_id, self::META_ACCESS, true );
	}

	/**
	 * Public-name preference for a user.
	 *
	 * Accounts created before the preference existed keep the display name
	 * WordPress already stored, so the fallback is `custom`.
	 *
	 * @param int $user_id User ID.
	 * @return string One of the Penalis_Policy display name modes.
	 */
	public static function get_display_name_mode( $user_id ) {
		$mode = get_user_meta( (int) $user_id, self::META_DISPLAY_NAME_MODE, true );

		return Penalis_Policy::is_valid_display_mode( $mode ) ? (string) $mode : 'custom';
	}

	/**
	 * Read the normalized Instagram username for a user.
	 *
	 * @param int $user_id User ID.
	 * @return string Instagram handle without `@`, or empty string.
	 */
	public static function get_instagram( $user_id ) {
		$value = get_user_meta( (int) $user_id, self::META_INSTAGRAM, true );

		return is_string( $value ) ? Penalis_Policy::normalize_instagram( $value ) : '';
	}

	/**
	 * Store or clear the Instagram username for a user.
	 *
	 * @param int    $user_id   User ID.
	 * @param string $instagram Raw or normalized Instagram value.
	 * @return void
	 */
	public static function set_instagram( $user_id, $instagram ) {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 ) {
			return;
		}

		$handle = Penalis_Policy::normalize_instagram( (string) $instagram );

		if ( '' === $handle ) {
			delete_user_meta( $user_id, self::META_INSTAGRAM );
			return;
		}

		update_user_meta( $user_id, self::META_INSTAGRAM, sanitize_text_field( $handle ) );
	}

	/**
	 * Build the public Instagram profile URL for a raw or normalized handle.
	 *
	 * @param string $instagram Raw or normalized Instagram value.
	 * @return string Public profile URL, or empty string when absent.
	 */
	public static function instagram_url( $instagram ) {
		$handle = Penalis_Policy::normalize_instagram( (string) $instagram );

		if ( '' === $handle ) {
			return '';
		}

		return 'https://www.instagram.com/' . rawurlencode( $handle ) . '/';
	}

	/**
	 * Whether a user account is marked as a Senator Penalis.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function is_senator( $user_id ) {
		return '1' === (string) get_user_meta( (int) $user_id, self::META_SENATOR, true );
	}

	/**
	 * Mark or unmark a user account as a Senator Penalis.
	 *
	 * @param int  $user_id User ID.
	 * @param bool $enabled Whether to mark as Senator.
	 * @return void
	 */
	public static function set_senator( $user_id, $enabled ) {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 ) {
			return;
		}

		if ( $enabled ) {
			update_user_meta( $user_id, self::META_SENATOR, '1' );
			return;
		}

		delete_user_meta( $user_id, self::META_SENATOR );
	}

	/**
	 * Whether a writer has permanently dismissed the dashboard onboarding checklist.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function is_onboarding_dismissed( $user_id ) {
		return '1' === (string) get_user_meta( (int) $user_id, self::META_ONBOARDING_DISMISSED, true );
	}

	/**
	 * Persist or clear the writer dashboard onboarding dismissal state.
	 *
	 * @param int  $user_id   User ID.
	 * @param bool $dismissed Whether the onboarding checklist is dismissed.
	 * @return void
	 */
	public static function set_onboarding_dismissed( $user_id, $dismissed = true ) {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 ) {
			return;
		}

		if ( $dismissed ) {
			update_user_meta( $user_id, self::META_ONBOARDING_DISMISSED, '1' );
			return;
		}

		delete_user_meta( $user_id, self::META_ONBOARDING_DISMISSED );
	}

	/**
	 * Whether a user is a plugin-managed account.
	 *
	 * Legacy accounts have neither a status nor an access flag.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function is_managed_account( $user_id ) {
		return '' !== self::get_status( $user_id )
			|| metadata_exists( 'user', (int) $user_id, self::META_ACCESS );
	}

	/**
	 * Whether a user is a legacy contributor profile.
	 *
	 * These accounts were created by an administrator before this plugin
	 * existed. They hold the `contributor` role, have no Penalis metadata, and
	 * were never given a password, so they cannot sign in.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function is_legacy_account( $user_id ) {
		$user_id = (int) $user_id;

		if ( $user_id <= 0 || self::is_managed_account( $user_id ) ) {
			return false;
		}

		$user = get_userdata( $user_id );

		if ( ! $user ) {
			return false;
		}

		return in_array( 'contributor', (array) $user->roles, true );
	}

	/**
	 * Whether the user may sign in through the plugin gate.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function can_login( $user_id ) {
		return Penalis_Policy::can_login( self::get_status( $user_id ), self::is_access_enabled( $user_id ) );
	}

	/**
	 * Whether the user may write content.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function can_write( $user_id ) {
		return Penalis_Policy::can_write( self::get_status( $user_id ), self::is_access_enabled( $user_id ) );
	}

	/**
	 * Whether the user may access the dashboard at all.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function can_view_dashboard( $user_id ) {
		return Penalis_Policy::can_view_dashboard( self::get_status( $user_id ) );
	}

	/**
	 * Whether the user may change their email address.
	 *
	 * Administrators keep native WordPress behavior; writer accounts follow
	 * `Penalis_Policy::can_change_email()`.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function can_change_email( $user_id ) {
		$user_id = (int) $user_id;
		if ( user_can( $user_id, 'manage_options' ) ) {
			return true;
		}

		return Penalis_Policy::can_change_email( self::get_status( $user_id ), self::is_access_enabled( $user_id ) );
	}

	/**
	 * Whether the user may change their username.
	 *
	 * Administrators keep native WordPress behavior; writer accounts follow
	 * `Penalis_Policy::can_change_username()`.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function can_change_username( $user_id ) {
		$user_id = (int) $user_id;
		if ( user_can( $user_id, 'manage_options' ) ) {
			return true;
		}

		return Penalis_Policy::can_change_username( self::get_status( $user_id ), self::is_access_enabled( $user_id ) );
	}

	/**
	 * Whether the account is eligible to reset its password under Penalis rules.
	 *
	 * @param WP_User $user          User object.
	 * @param bool    $default_allow Fallback value for unmanaged non-contributor accounts.
	 * @return bool
	 */
	public static function is_password_reset_allowed( $user, $default_allow = true ) {
		if ( ! $user instanceof WP_User ) {
			return (bool) $default_allow;
		}

		$status = self::get_status( $user->ID );

		if ( '' !== $status ) {
			return Penalis_Policy::can_reset_password( $status, self::is_access_enabled( $user->ID ) );
		}

		if ( in_array( 'contributor', (array) $user->roles, true ) ) {
			return self::is_access_enabled( $user->ID );
		}

		return (bool) $default_allow;
	}

	/**
	 * Whether the account still needs its owner to set a password.
	 *
	 * Legacy accounts converted by an administrator ("vouched") skip the email
	 * step, so they still have no password. The dashboard uses this flag to ask
	 * the owner to set one.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function needs_password( $user_id ) {
		return '1' === (string) get_user_meta( (int) $user_id, self::META_NEEDS_PASSWORD, true );
	}

	/**
	 * Clear the "needs password" flag after a password is set.
	 *
	 * @param int $user_id User ID.
	 * @return void
	 */
	public static function clear_needs_password( $user_id ) {
		delete_user_meta( (int) $user_id, self::META_NEEDS_PASSWORD );
	}

	/**
	 * Record a newly registered account.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function initialize_pending( $user_id ) {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 ) {
			return false;
		}

		update_user_meta( $user_id, self::META_STATUS, Penalis_Policy::STATUS_PENDING_VERIFICATION );
		update_user_meta( $user_id, self::META_ACCESS, '0' );
		update_user_meta( $user_id, self::META_VERIFIED, '0' );
		update_user_meta( $user_id, self::META_REGISTERED_AT, time() );
		self::append_log( $user_id, '', Penalis_Policy::STATUS_PENDING_VERIFICATION, 'registration' );

		return true;
	}

	/**
	 * Transition an account to a new status.
	 *
	 * @param int    $user_id User ID.
	 * @param string $to      Target status.
	 * @param string $reason  Reason for audit log.
	 * @param int    $actor   Acting user ID.
	 * @return true|WP_Error
	 */
	public static function transition( $user_id, $to, $reason = '', $actor = 0 ) {
		$user_id = (int) $user_id;
		$user    = get_userdata( $user_id );

		if ( ! $user ) {
			return new WP_Error( 'penalis_user_not_found', 'Akun tidak ditemukan.', array( 'status' => 404 ) );
		}

		$from = self::get_status( $user_id );

		if ( ! Penalis_Policy::can_transition( $from, $to ) ) {
			return new WP_Error(
				'penalis_invalid_transition',
				'Perubahan status akun tersebut tidak diizinkan.',
				array( 'status' => 409 )
			);
		}

		$previous_access = self::is_access_enabled( $user_id );

		// Approval must never silently promote an account that already holds a
		// higher role (editor, author, administrator). Those accounts require a
		// deliberate manual decision by a site administrator. Legacy
		// contributors are allowed: they are promoted to the writer role.
		if ( Penalis_Policy::STATUS_ACTIVE === $to ) {
			if ( ! Penalis_Policy::can_promote_roles( (array) $user->roles ) ) {
				return new WP_Error(
					'penalis_role_conflict',
					'Akun ini sudah memiliki peran yang tidak dapat disetujui melalui alur kerja penulis.',
					array( 'status' => 409 )
				);
			}
		}

		update_user_meta( $user_id, self::META_STATUS, $to );

		// Any pending verification code belongs to the previous state. Clearing
		// it here means a suspended account cannot be reactivated by replaying
		// a code that was issued before the suspension.
		Penalis_Otp::clear( $user_id );

		switch ( $to ) {
			case Penalis_Policy::STATUS_ACTIVE:
				update_user_meta( $user_id, self::META_VERIFIED, '1' );
				update_user_meta( $user_id, self::META_ACCESS, '1' );
				update_user_meta( $user_id, self::META_APPROVED_AT, time() );
				update_user_meta( $user_id, self::META_APPROVED_BY, (int) $actor );
				Penalis_Roles::assign_writer( $user_id );
				break;

			case Penalis_Policy::STATUS_SUSPENDED:
				update_user_meta( $user_id, self::META_ACCESS, '0' );
				Penalis_Roles::revoke_writer( $user_id );
				// End existing sessions so a suspended account cannot continue
				// acting on an already-authenticated browser session.
				if ( class_exists( 'WP_Session_Tokens' ) ) {
					WP_Session_Tokens::get_instance( $user_id )->destroy_all();
				}
				break;

			case Penalis_Policy::STATUS_PENDING_VERIFICATION:
				update_user_meta( $user_id, self::META_VERIFIED, '0' );
				update_user_meta( $user_id, self::META_ACCESS, '0' );
				Penalis_Roles::revoke_writer( $user_id );
				break;
		}

		self::append_log( $user_id, $from, $to, $reason, (int) $actor );

		/**
		 * Fires after an account status transition.
		 *
		 * @param int    $user_id  User ID.
		 * @param string $from     Previous status.
		 * @param string $to       New status.
		 * @param int    $actor    Acting user ID.
		 * @param bool   $previous Whether access was enabled previously.
		 */
		do_action( 'penalis_account_status_changed', $user_id, $from, $to, (int) $actor, $previous_access );

		return true;
	}

	/**
	 * End sessions on other devices while keeping the current browser session alive.
	 *
	 * - When `$reissue_cookie` is `false` (email change): preserves the active
	 *   session token and calls `WP_Session_Tokens::destroy_others()` so only
	 *   other devices are signed out.
	 * - When `$reissue_cookie` is `true` (username or password change): invalidates
	 *   all old tokens (`destroy_all()`) and, when called inside the owner's own
	 *   active session, re-issues a fresh auth cookie (preserving the prior
	 *   "remember me" duration) while synchronizing `$_COOKIE[ LOGGED_IN_COOKIE ]`
	 *   so `wp_create_nonce( 'wp_rest' )` and `Penalis_Dashboard::logout_url()`
	 *   bind immediately to the new session token.
	 *
	 * @param int  $user_id        Account owner user ID.
	 * @param bool $reissue_cookie Whether credentials encoded in the WP auth cookie changed.
	 * @return array{nonce?:string,logoutUrl?:string}
	 */
	public static function rotate_sessions_keep_current( $user_id, $reissue_cookie = true ) {
		$user_id       = (int) $user_id;
		$is_same_user  = function_exists( 'get_current_user_id' ) && get_current_user_id() === $user_id;
		$current_token = ( $is_same_user && function_exists( 'wp_get_session_token' ) )
			? (string) wp_get_session_token()
			: '';

		if ( ! $reissue_cookie ) {
			if ( class_exists( 'WP_Session_Tokens' ) && '' !== $current_token ) {
				$manager = WP_Session_Tokens::get_instance( $user_id );
				if ( method_exists( $manager, 'destroy_others' ) ) {
					$manager->destroy_others( $current_token );
				}
			}

			return array();
		}

		$remember = false;
		if ( class_exists( 'WP_Session_Tokens' ) ) {
			$manager = WP_Session_Tokens::get_instance( $user_id );

			if ( '' !== $current_token && method_exists( $manager, 'get' ) ) {
				$session   = $manager->get( $current_token );
				$threshold = defined( 'DAY_IN_SECONDS' ) ? 3 * DAY_IN_SECONDS : 259200;
				if ( is_array( $session ) && isset( $session['expiration'], $session['login'] ) ) {
					$remember = ( (int) $session['expiration'] - (int) $session['login'] ) > $threshold;
				}
			}

			$manager->destroy_all();
		}

		if ( ! $is_same_user || ! function_exists( 'wp_set_auth_cookie' ) ) {
			return array();
		}

		if ( function_exists( 'clean_user_cache' ) ) {
			clean_user_cache( $user_id );
		}
		if ( function_exists( 'wp_set_current_user' ) ) {
			wp_set_current_user( $user_id );
		}

		// WordPress's wp_set_auth_cookie() sends HTTP Set-Cookie headers but does
		// not update $_COOKIE[LOGGED_IN_COOKIE] in PHP memory. Synchronizing it via
		// `set_logged_in_cookie` ensures wp_create_nonce('wp_rest') and
		// wp_logout_url() generated in this same request bind to the new token.
		$sync_cookie = static function ( $logged_in_cookie ) {
			if ( defined( 'LOGGED_IN_COOKIE' ) && is_string( $logged_in_cookie ) && '' !== $logged_in_cookie ) {
				$_COOKIE[ LOGGED_IN_COOKIE ] = $logged_in_cookie;
			}
		};

		add_action( 'set_logged_in_cookie', $sync_cookie, 10, 1 );
		wp_set_auth_cookie( $user_id, $remember, function_exists( 'is_ssl' ) ? is_ssl() : false );
		remove_action( 'set_logged_in_cookie', $sync_cookie, 10 );

		$session_payload = array();
		if ( function_exists( 'wp_create_nonce' ) ) {
			$session_payload['nonce'] = (string) wp_create_nonce( 'wp_rest' );
		}
		if ( class_exists( 'Penalis_Dashboard' ) ) {
			$session_payload['logoutUrl'] = esc_url_raw( Penalis_Dashboard::logout_url() );
		}

		return $session_payload;
	}

	/**
	 * Convert a legacy contributor profile into a managed account.
	 *
	 * Legacy accounts have no status metadata, so `transition()` cannot be used
	 * (an empty status is not a valid source state). This method performs the
	 * same bookkeeping for the supported entry points.
	 *
	 * The user ID never changes, so existing posts, author archives, and
	 * metadata stay attached to the same account. Posts are never modified.
	 *
	 * @param int    $user_id        User ID.
	 * @param string $to             Target status: pending_verification or active.
	 * @param string $reason         Reason for the audit log.
	 * @param int    $actor          Acting user ID.
	 * @param bool   $needs_password Whether the owner still has to set a password.
	 *                               Only the administrator "vouch" path passes
	 *                               true: it skips the email step, so the owner
	 *                               never chose a password. Self-service
	 *                               activation sets one before converting and
	 *                               must pass false.
	 * @return true|WP_Error
	 */
	public static function convert_legacy( $user_id, $to, $reason = 'legacy_converted', $actor = 0, $needs_password = false ) {
		$user_id = (int) $user_id;

		if ( ! self::is_legacy_account( $user_id ) ) {
			return new WP_Error(
				'penalis_not_legacy',
				'Akun ini bukan akun kontributor lama yang dapat diaktifkan.',
				array( 'status' => 409 )
			);
		}

		if ( ! Penalis_Policy::can_convert_legacy( $to ) ) {
			return new WP_Error(
				'penalis_invalid_transition',
				'Perubahan status akun tersebut tidak diizinkan.',
				array( 'status' => 409 )
			);
		}

		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return new WP_Error( 'penalis_user_not_found', 'Akun tidak ditemukan.', array( 'status' => 404 ) );
		}

		if ( Penalis_Policy::STATUS_ACTIVE === $to ) {
			if ( ! Penalis_Policy::can_promote_roles( (array) $user->roles ) ) {
				return new WP_Error(
					'penalis_role_conflict',
					'Akun ini sudah memiliki peran yang tidak dapat disetujui melalui alur kerja penulis.',
					array( 'status' => 409 )
				);
			}

			update_user_meta( $user_id, self::META_STATUS, $to );
			update_user_meta( $user_id, self::META_VERIFIED, '1' );
			update_user_meta( $user_id, self::META_ACCESS, '1' );
			update_user_meta( $user_id, self::META_APPROVED_AT, time() );
			update_user_meta( $user_id, self::META_APPROVED_BY, (int) $actor );
			Penalis_Roles::assign_writer( $user_id );
		} else {
			update_user_meta( $user_id, self::META_STATUS, $to );
			update_user_meta( $user_id, self::META_ACCESS, '0' );
			update_user_meta( $user_id, self::META_VERIFIED, '0' );
		}

		// The flag is driven by the caller, not by the target status. A
		// self-service activation has already set a password by this point, so
		// setting the flag here would wrongly tell the owner they have none.
		if ( $needs_password ) {
			update_user_meta( $user_id, self::META_NEEDS_PASSWORD, '1' );
		} else {
			delete_user_meta( $user_id, self::META_NEEDS_PASSWORD );
		}

		// The conversion consumed the activation code; nothing may remain.
		Penalis_Otp::clear( $user_id );

		if ( '' === (string) get_user_meta( $user_id, self::META_REGISTERED_AT, true ) ) {
			$registered = ! empty( $user->user_registered )
				? (int) strtotime( $user->user_registered . ' UTC' )
				: time();
			update_user_meta( $user_id, self::META_REGISTERED_AT, $registered );
		}

		self::append_log( $user_id, '', $to, $reason, (int) $actor );

		/**
		 * Fires after a legacy account is converted.
		 *
		 * @param int    $user_id User ID.
		 * @param string $to      New status.
		 * @param int    $actor   Acting user ID.
		 */
		do_action( 'penalis_legacy_converted', $user_id, $to, (int) $actor );

		return true;
	}

	/**
	 * Append a bounded audit log entry.
	 *
	 * @param int    $user_id User ID.
	 * @param string $from    Previous status.
	 * @param string $to      New status.
	 * @param string $reason  Reason.
	 * @param int    $actor   Acting user ID.
	 * @return void
	 */
	public static function append_log( $user_id, $from, $to, $reason = '', $actor = 0 ) {
		$log = get_user_meta( (int) $user_id, self::META_LOG, true );
		if ( ! is_array( $log ) ) {
			$log = array();
		}

		$log[] = array(
			'time'   => time(),
			'from'   => (string) $from,
			'to'     => (string) $to,
			'reason' => sanitize_text_field( (string) $reason ),
			'actor'  => (int) $actor,
		);

		$log_limit = class_exists( 'Penalis_Config' ) ? (int) Penalis_Config::performance()['account_log_limit'] : self::LOG_LIMIT;
		if ( count( $log ) > $log_limit ) {
			$log = array_slice( $log, -$log_limit );
		}

		update_user_meta( (int) $user_id, self::META_LOG, $log );
	}

	/**
	 * Read the audit log.
	 *
	 * @param int $user_id User ID.
	 * @return array<int,array<string,mixed>>
	 */
	public static function get_log( $user_id ) {
		$log = get_user_meta( (int) $user_id, self::META_LOG, true );
		return is_array( $log ) ? $log : array();
	}

	/**
	 * Store the candidate address for a pending email change with an automatic
	 * expiration timestamp so abandoned requests never linger permanently.
	 *
	 * The address is only a display hint until the OTP challenge is consumed;
	 * the challenge itself is the authority.
	 *
	 * @param int    $user_id   User ID.
	 * @param string $new_email Requested address.
	 * @param int    $ttl       Pending lifetime in seconds (default 1 hour).
	 * @return bool
	 */
	public static function set_pending_email( $user_id, $new_email, $ttl = self::EMAIL_CHANGE_TTL ) {
		$user_id = (int) $user_id;
		$email   = sanitize_email( (string) $new_email );

		if ( $user_id <= 0 || '' === $email ) {
			return false;
		}

		$expires = time() + max( 60, (int) $ttl );
		update_user_meta( $user_id, self::META_EMAIL_CHANGE_EXPIRES, $expires );

		return (bool) update_user_meta( $user_id, self::META_EMAIL_CHANGE_NEW, $email );
	}

	/**
	 * Read the still-valid pending email change for a user.
	 *
	 * Automatically discards expired requests (and legacy pre-TTL records whose
	 * OTP challenge is no longer active) so stale pending addresses disappear
	 * cleanly without manual intervention.
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	public static function get_pending_email( $user_id ) {
		$user_id = (int) $user_id;
		$email   = (string) get_user_meta( $user_id, self::META_EMAIL_CHANGE_NEW, true );

		if ( '' === $email ) {
			return '';
		}

		$expires = (int) get_user_meta( $user_id, self::META_EMAIL_CHANGE_EXPIRES, true );

		if ( $expires > 0 ) {
			if ( $expires <= time() ) {
				if ( class_exists( 'Penalis_Otp' ) ) {
					Penalis_Otp::clear_purpose( 'email_change', $user_id );
				}
				self::clear_email_change( $user_id );
				return '';
			}

			return $email;
		}

		// Legacy pre-TTL record (saved before `_penalis_email_change_expires`
		// existed): keep it only while its OTP challenge is still live.
		if ( class_exists( 'Penalis_Otp' ) && '' === Penalis_Otp::current( 'email_change', $user_id ) ) {
			self::clear_email_change( $user_id );
			return '';
		}

		return $email;
	}

	/**
	 * Discard a pending email change.
	 *
	 * @param int $user_id User ID.
	 * @return void
	 */
	public static function clear_email_change( $user_id ) {
		$user_id = (int) $user_id;
		delete_user_meta( $user_id, self::META_EMAIL_CHANGE_NEW );
		delete_user_meta( $user_id, self::META_EMAIL_CHANGE_EXPIRES );
	}

	/**
	 * Record a failed email delivery without advancing account state.
	 *
	 * @param int    $user_id User ID.
	 * @param string $context Context label.
	 * @return void
	 */
	public static function record_email_failure( $user_id, $context ) {
		update_user_meta( (int) $user_id, self::META_MAIL_FAILED, time() );
		update_user_meta( (int) $user_id, self::META_MAIL_CONTEXT, sanitize_key( (string) $context ) );
	}

	/**
	 * Whether an email failure was recorded recently.
	 *
	 * @param int $user_id User ID.
	 * @param int $window  Window in seconds.
	 * @return bool
	 */
	public static function has_recent_email_failure( $user_id, $window = 3600 ) {
		$failed = (int) get_user_meta( (int) $user_id, self::META_MAIL_FAILED, true );
		return $failed > 0 && ( time() - $failed ) <= (int) $window;
	}

	/**
	 * Count users by status using a paginated user query.
	 *
	 * @param string $status Status.
	 * @return int
	 */
	public static function count_by_status( $status ) {
		$query = new WP_User_Query(
			array(
				'fields'      => 'ID',
				'number'      => 1,
				'count_total' => true,
				'meta_key'    => self::META_STATUS, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'  => $status, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);

		return (int) $query->get_total();
	}

	/**
	 * Execute a callback while holding a MySQL `GET_LOCK` advisory lock.
	 *
	 * @param string   $lock_name          Lock identifier.
	 * @param int      $timeout            Wait timeout in seconds passed to `GET_LOCK`.
	 * @param callable $callback           Operation executed while holding the lock.
	 * @param WP_Error $busy_error         Error returned when the lock cannot be acquired.
	 * @param bool     $allow_missing_wpdb Whether unit tests without `$wpdb` may run unlocked.
	 * @return mixed
	 */
	public static function with_advisory_lock( $lock_name, $timeout, $callback, $busy_error, $allow_missing_wpdb = false ) {
		global $wpdb;

		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_var' ) ) {
			return $allow_missing_wpdb ? $callback() : $busy_error;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Advisory lock is a non-cacheable serialization primitive.
		$acquired = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', (string) $lock_name, max( 0, (int) $timeout ) ) );

		if ( '1' !== (string) $acquired ) {
			return $busy_error;
		}

		try {
			return $callback();
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Releases the advisory lock taken above.
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', (string) $lock_name ) );
		}
	}
}
