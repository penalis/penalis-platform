<?php
/**
 * Purpose-bound email challenges.
 *
 * @package Penalis_Platform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Serializes issuance, attempts and consumption using a database advisory lock.
 */
final class Penalis_Otp {

	/**
	 * Purposes a challenge may be issued for.
	 *
	 * A challenge is bound to exactly one purpose, so a registration code can
	 * never confirm an email change and vice versa.
	 */
	private const PURPOSES = array( 'registration', 'legacy', 'email_change' );

	/**
	 * Advisory lock key for one purpose and account.
	 *
	 * A single site-wide key serialized every verification request behind one
	 * another, so a burst of registrations could exhaust the five-second wait
	 * and return 503 to unrelated writers. The lock is now scoped per account:
	 * failure counters, issue budgets, and every purpose's challenge metadata
	 * all live on that account, so splitting by purpose would let two concurrent
	 * requests race on the shared counters. Anonymous/invalid requests (no
	 * resolvable account) use a purpose-scoped fallback key. The users-table
	 * name keeps multisite installations isolated.
	 *
	 * @param string $purpose Purpose, used only for unresolved users.
	 * @param int    $user_id User ID resolved before the lock was taken.
	 * @param string $table   Optional users table name for deterministic tests.
	 * @return string
	 */
	public static function lock_key( $purpose, $user_id, $table = '' ) {
		global $wpdb;

		$user_id = max( 0, (int) $user_id );
		$scope   = in_array( $purpose, self::PURPOSES, true ) ? $purpose : 'unknown';
		$table   = '' !== (string) $table
			? (string) $table
			: ( is_object( $wpdb ) && isset( $wpdb->users ) ? (string) $wpdb->users : 'none' );
		$prefix  = 'penalis_otp_' . md5( $table );

		return $user_id > 0
			? $prefix . '_user_' . $user_id
			: $prefix . '_' . $scope . '_anonymous';
	}

	/**
	 * Run an operation under the lock for its account. Never proceed unlocked.
	 *
	 * @param string   $purpose   Challenge purpose.
	 * @param int      $user_id   User whose challenge is being changed.
	 * @param callable $operation Operation.
	 * @return mixed
	 */
	private static function locked( $purpose, $user_id, $operation ) {
		$busy = new WP_Error( 'penalis_busy', 'Server sedang sibuk. Coba sesaat lagi.', array( 'status' => 503 ) );

		return Penalis_Account_Status::with_advisory_lock(
			self::lock_key( $purpose, (int) $user_id ),
			5,
			$operation,
			$busy
		);
	}

	/**
	 * Run the email-keyed OTP budget check/update under a deterministic advisory lock.
	 *
	 * @param string   $email     Target email address.
	 * @param callable $operation Critical section callback.
	 * @return mixed
	 */
	private static function with_email_budget_lock( $email, callable $operation ) {
		global $wpdb;

		$can_lock  = is_object( $wpdb ) && method_exists( $wpdb, 'get_var' ) && method_exists( $wpdb, 'prepare' );
		$lock_name = substr( 'penalis_otp_email_' . md5( strtolower( (string) $email ) ), 0, 64 );
		$acquired  = false;

		if ( $can_lock ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Advisory lock serializing cross-user OTP email budget updates.
			$acquired = '1' === (string) $wpdb->get_var(
				$wpdb->prepare( 'SELECT GET_LOCK( %s, %d )', $lock_name, 2 )
			);
		}

		try {
			return $operation();
		} finally {
			if ( $acquired ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Release advisory lock acquired above.
				$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock_name ) );
			}
		}
	}

	/**
	 * Generic invalid challenge error.
	 *
	 * @return WP_Error
	 */
	public static function invalid() {
		return new WP_Error( 'penalis_invalid_code', 'Kode tidak valid, sudah digunakan, atau kedaluwarsa. Minta kode baru jika diperlukan.', array( 'status' => 400 ) );
	}

	/**
	 * Public response identical for eligible and unknown accounts.
	 *
	 * When no challenge was issued the identifier is random and meaningless, so
	 * the endpoint cannot be used to discover whether an account exists.
	 *
	 * @param string $id Opaque identifier.
	 * @return array
	 */
	public static function response( $id = '' ) {
		$sec = Penalis_Config::security();

		return array(
			'challenge_id' => '' !== $id ? $id : Penalis_Policy::generate_token(),
			'resend_after' => (int) $sec['otp_resend_wait'],
			'expires_in'   => Penalis_Config::otp_ttl_seconds(),
			'max_attempts' => (int) $sec['otp_max_attempts'],
			'message'      => 'Jika permintaan memenuhi syarat, kode verifikasi telah dikirim. Masukkan kode enam digit dari email kamu.',
		);
	}

	/**
	 * Read the still-valid challenge ID for a purpose.
	 *
	 * Used when a resend is throttled: the caller must keep the existing
	 * challenge instead of replacing it with a random identifier, otherwise the
	 * code the writer already received would stop working.
	 *
	 * @param string $purpose Purpose.
	 * @param int    $user_id User ID.
	 * @return string Challenge ID, or an empty string when none is valid.
	 */
	public static function current( $purpose, $user_id ) {
		if ( ! in_array( $purpose, self::PURPOSES, true ) ) {
			return '';
		}

		$state = get_user_meta( (int) $user_id, '_penalis_otp_' . $purpose, true );

		if ( ! is_array( $state ) || ! isset( $state['id'], $state['expires'], $state['attempts'] ) ) {
			return '';
		}

		$max_attempts = (int) Penalis_Config::security()['otp_max_attempts'];
		if ( (int) $state['expires'] <= time() || (int) $state['attempts'] >= $max_attempts ) {
			return '';
		}

		return (string) $state['id'];
	}

	/**
	 * HMAC binds every security-relevant challenge field.
	 *
	 * The code space is only one million values, so a plain hash would be
	 * brute-forceable offline. The site salt acts as a server-side pepper.
	 *
	 * @param array  $state Stored context.
	 * @param string $code  Code string.
	 * @return string
	 */
	private static function digest( $state, $code ) {
		return hash_hmac(
			'sha256',
			implode(
				'|',
				array(
					$state['id'],
					$state['purpose'],
					$state['user_id'],
					$state['email'],
					$state['source'],
					$state['expires'],
					$code,
				)
			),
			wp_salt( 'auth' )
		);
	}

	/**
	 * Delete the stored challenge for a single OTP purpose without touching
	 * other purposes or wiping rate-limit / failure tracking.
	 *
	 * Used when a writer cancels a pending email change so any code already
	 * sent to the candidate address is immediately invalidated.
	 *
	 * @param string $purpose Purpose (`registration`, `legacy`, `email_change`).
	 * @param int    $user_id User ID.
	 * @return void
	 */
	public static function clear_purpose( $purpose, $user_id ) {
		$user_id = (int) $user_id;

		if ( $user_id <= 0 || ! in_array( $purpose, self::PURPOSES, true ) ) {
			return;
		}

		$key   = '_penalis_otp_' . $purpose;
		$state = get_user_meta( $user_id, $key, true );

		if ( is_array( $state ) && isset( $state['id'] ) ) {
			delete_transient( 'penalis_otp_' . hash( 'sha256', (string) $state['id'] ) );
		}

		delete_user_meta( $user_id, $key );
	}

	/**
	 * Delete every stored challenge for a user.
	 *
	 * Called when an account changes status so a pending code cannot be used
	 * after an administrator suspends or activates the account.
	 *
	 * @param int $user_id User ID.
	 * @return void
	 */
	public static function clear( $user_id ) {
		$user_id = (int) $user_id;

		if ( $user_id <= 0 ) {
			return;
		}

		foreach ( self::PURPOSES as $purpose ) {
			$key   = '_penalis_otp_' . $purpose;
			$state = get_user_meta( $user_id, $key, true );

			if ( is_array( $state ) && isset( $state['id'] ) ) {
				delete_transient( 'penalis_otp_' . hash( 'sha256', (string) $state['id'] ) );
			}

			delete_user_meta( $user_id, $key );
		}

		delete_user_meta( $user_id, '_penalis_otp_failures' );
	}

	/**
	 * Clear the cumulative failure counter for a user.
	 *
	 * An administrator reissuing a code is treated as a deliberate unlock; the
	 * counter must not keep an account locked after that.
	 *
	 * @param int $user_id User ID.
	 * @return void
	 */
	public static function unlock( $user_id ) {
		delete_user_meta( (int) $user_id, '_penalis_otp_failures' );
	}

	/**
	 * Issue and deliver a challenge. Budgets survive replacement challenges.
	 *
	 * The challenge is created under the lock, but the email is sent after the
	 * lock is released: an SMTP call can take seconds, and holding a global
	 * advisory lock for that long would stall every other verification.
	 *
	 * @param string $purpose    registration, legacy, or email_change.
	 * @param int    $user_id    User ID.
	 * @param string $email      Destination.
	 * @param bool   $enforce_ip Whether the per-IP budget applies. Administrator
	 *                           actions pass false: a single admin resending
	 *                           codes for many writers shares one IP and must
	 *                           not exhaust a public-facing abuse budget.
	 * @return array|WP_Error
	 */
	public static function issue( $purpose, $user_id, $email, $enforce_ip = true ) {
		$prepared = self::locked(
			$purpose,
			(int) $user_id,
			static function () use ( $purpose, $user_id, $email, $enforce_ip ) {
				$user_id = (int) $user_id;
				$user    = get_userdata( $user_id );
				$email   = sanitize_email( (string) $email );

				if ( ! $user || ! in_array( $purpose, self::PURPOSES, true ) || ! is_email( $email ) ) {
					return self::invalid();
				}

				// Defense in depth: a challenge is only meaningful while the
				// account is still in the state that purpose expects.
				if ( 'registration' === $purpose && Penalis_Policy::STATUS_PENDING_VERIFICATION !== Penalis_Account_Status::get_status( $user_id ) ) {
					return self::invalid();
				}

				if ( 'legacy' === $purpose && ! Penalis_Account_Status::is_legacy_account( $user_id ) ) {
					return self::invalid();
				}

				if ( (int) get_user_meta( $user_id, '_penalis_otp_failures', true ) >= Penalis_Policy::OTP_MAX_FAILURES ) {
					return self::invalid();
				}

				$sec         = Penalis_Config::security();
				$otp_ttl     = Penalis_Config::otp_ttl_seconds();
				$resend_wait = (int) $sec['otp_resend_wait'];
				$max_issues  = (int) $sec['otp_max_issues'];
				$daily_limit = (int) $sec['otp_daily_issues'];
				$now         = time();
				$client_ip   = $enforce_ip ? Penalis_Rate_Limiter::client_ip() : '';

				if ( $enforce_ip && ! Penalis_Rate_Limiter::is_allowed( 'otp_issue_ip', 20, Penalis_Policy::OTP_WINDOW, $client_ip ) ) {
					return new WP_Error(
						'penalis_rate_limited',
						'Terlalu banyak permintaan kode. Silakan coba lagi nanti.',
						array( 'status' => 429 )
					);
				}

				$budget_subjects = array(
					array( 'user:' . $user_id, $max_issues, Penalis_Policy::OTP_WINDOW ),
					array( 'email:' . strtolower( $email ), $max_issues, Penalis_Policy::OTP_WINDOW ),
					array( 'day_user:' . $user_id, $daily_limit, DAY_IN_SECONDS ),
					array( 'day_email:' . strtolower( $email ), $daily_limit, DAY_IN_SECONDS ),
				);

				$budget_result = self::with_email_budget_lock(
					$email,
					static function () use ( $budget_subjects, $now, $resend_wait ) {
						$rows = array();

						foreach ( $budget_subjects as $subject ) {
							$key    = 'penalis_otp_budget_' . hash_hmac( 'sha256', $subject[0], wp_salt( 'auth' ) );
							$limit  = (int) $subject[1];
							$window = (int) $subject[2];
							$row    = get_transient( $key );

							if ( ! is_array( $row ) || ! isset( $row['count'], $row['last'], $row['until'] ) || (int) $row['until'] <= $now ) {
								$row = array(
									'count' => 0,
									'last'  => 0,
									'until' => $now + $window,
								);
							}

							if ( (int) $row['count'] >= $limit || ( (int) $row['last'] + $resend_wait > $now ) ) {
								return new WP_Error(
									'penalis_rate_limited',
									'Terlalu banyak permintaan kode. Silakan coba lagi nanti.',
									array( 'status' => 429 )
								);
							}

							$rows[ $key ] = $row;
						}

						foreach ( $rows as $key => $row ) {
							++$row['count'];
							$row['last'] = $now;

							if ( ! set_transient( $key, $row, max( 1, (int) $row['until'] - $now ) ) ) {
								return self::invalid();
							}
						}

						return true;
					}
				);

				if ( is_wp_error( $budget_result ) ) {
					return $budget_result;
				}

				if ( $enforce_ip && ! Penalis_Rate_Limiter::consume( 'otp_issue_ip', 20, Penalis_Policy::OTP_WINDOW, $client_ip ) ) {
					return new WP_Error(
						'penalis_rate_limited',
						'Terlalu banyak permintaan kode. Silakan coba lagi nanti.',
						array( 'status' => 429 )
					);
				}

				$id    = Penalis_Policy::generate_token();
				$max   = (int) ( 10 ** Penalis_Policy::OTP_CODE_LENGTH ) - 1;
				$code  = sprintf( '%0' . Penalis_Policy::OTP_CODE_LENGTH . 'd', random_int( 0, $max ) );
				$state = array(
					'id'       => $id,
					'purpose'  => $purpose,
					'user_id'  => $user_id,
					'email'    => $email,
					'source'   => $user->user_email,
					'expires'  => $now + $otp_ttl,
					'attempts' => 0,
				);

				$state['hash'] = self::digest( $state, $code );
				$key           = '_penalis_otp_' . $purpose;

				// Replacing the challenge makes the previous code unusable at once.
				// Its state is retained only so a failed SMTP delivery can restore
				// it, leaving the writer with the code from the earlier email.
				$previous = get_user_meta( $user_id, $key, true );

				if ( ! update_user_meta( $user_id, $key, $state ) ) {
					return self::invalid();
				}

				// Indexed locator contains no code; old locators fail the current-ID check.
				if ( ! set_transient( 'penalis_otp_' . hash( 'sha256', $id ), array( $user_id, $purpose ), $otp_ttl ) ) {
					self::restore( $user_id, $key, $previous );
					return self::invalid();
				}

				return array(
					'id'       => $id,
					'code'     => $code,
					'user_id'  => $user_id,
					'email'    => $email,
					'previous' => is_array( $previous ) ? $previous : array(),
				);
			}
		);

		if ( is_wp_error( $prepared ) ) {
			return $prepared;
		}

		if ( ! Penalis_Emails::send_otp( $prepared['user_id'], $prepared['email'], $prepared['code'], $purpose ) ) {
			// The code was never delivered, so it must not stay usable. The
			// challenge it replaced is restored so an earlier email keeps
			// working.
			self::discard( $purpose, $prepared['user_id'], $prepared['id'], $prepared['previous'] );

			return new WP_Error(
				'penalis_email_failed',
				'Kode verifikasi tidak dapat dikirim. Silakan coba lagi nanti.',
				array( 'status' => 500 )
			);
		}

		// The new code is delivered, so the challenge it replaced is now dead.
		if ( ! empty( $prepared['previous']['id'] ) ) {
			delete_transient( 'penalis_otp_' . hash( 'sha256', (string) $prepared['previous']['id'] ) );
		}

		return self::response( $prepared['id'] );
	}

	/**
	 * Put a previous challenge back after a failed replacement.
	 *
	 * @param int    $user_id  User ID.
	 * @param string $key      Meta key.
	 * @param mixed  $previous Previous state.
	 * @return void
	 */
	private static function restore( $user_id, $key, $previous ) {
		if ( is_array( $previous ) && ! empty( $previous['id'] ) ) {
			update_user_meta( (int) $user_id, $key, $previous );
			return;
		}

		delete_user_meta( (int) $user_id, $key );
	}

	/**
	 * Remove one challenge that could not be delivered.
	 *
	 * @param string $purpose  Purpose.
	 * @param int    $user_id  User ID.
	 * @param string $id       Challenge ID.
	 * @param array  $previous Challenge to restore, if any.
	 * @return void
	 */
	private static function discard( $purpose, $user_id, $id, $previous = array() ) {
		$key   = '_penalis_otp_' . $purpose;
		$state = get_user_meta( (int) $user_id, $key, true );

		if ( is_array( $state ) && isset( $state['id'] ) && $state['id'] === $id ) {
			self::restore( $user_id, $key, $previous );
		}

		delete_transient( 'penalis_otp_' . hash( 'sha256', (string) $id ) );
	}

	/**
	 * Verify and consume before invoking the lifecycle mutation under the lock.
	 *
	 * @param string   $purpose Purpose expected by endpoint.
	 * @param string   $id      Opaque ID.
	 * @param string   $code    Six-digit string.
	 * @param callable $apply   Mutation, receiving stored context.
	 * @param int      $expected_user_id Optional owner the challenge must belong to.
	 * @return mixed
	 */
	public static function consume( $purpose, $id, $code, $apply, $expected_user_id = 0 ) {
		// The locator is read once to choose the account lock. It is re-read
		// inside the lock below, so a concurrent replacement is still refused.
		$prelock_user = (int) $expected_user_id;

		if ( $prelock_user <= 0 ) {
			$prelocator = get_transient( 'penalis_otp_' . hash( 'sha256', (string) $id ) );

			if ( is_array( $prelocator ) && isset( $prelocator[0] ) ) {
				$prelock_user = (int) $prelocator[0];
			}
		}

		return self::locked(
			$purpose,
			$prelock_user,
			static function () use ( $purpose, $id, $code, $apply, $expected_user_id ) {
				if ( ! in_array( $purpose, self::PURPOSES, true ) || ! Penalis_Policy::is_token_format_valid( $id ) ) {
					return self::invalid();
				}

				$locator_key = 'penalis_otp_' . hash( 'sha256', $id );
				$locator     = get_transient( $locator_key );

				if ( ! is_array( $locator ) || ! isset( $locator[0], $locator[1] ) || $purpose !== $locator[1] ) {
					return self::invalid();
				}

				$user_id = (int) $locator[0];
				if ( $expected_user_id > 0 && $user_id !== (int) $expected_user_id ) {
					return self::invalid();
				}
				wp_cache_delete( $user_id, 'user_meta' );

				$key   = '_penalis_otp_' . $purpose;
				$state = get_user_meta( $user_id, $key, true );
				$user  = get_userdata( $user_id );

				if ( ! is_array( $state ) || ! isset( $state['id'], $state['expires'], $state['attempts'], $state['hash'], $state['source'] ) ) {
					return self::invalid();
				}

				$max_attempts = (int) Penalis_Config::security()['otp_max_attempts'];
				if (
					$state['id'] !== $id
					|| (int) $state['expires'] <= time()
					|| (int) $state['attempts'] >= $max_attempts
					|| ! $user
					|| $state['source'] !== $user->user_email
				) {
					return self::invalid();
				}

				$failures = (int) get_user_meta( $user_id, '_penalis_otp_failures', true );
				if ( $failures >= Penalis_Policy::OTP_MAX_FAILURES ) {
					return self::invalid();
				}

				++$state['attempts'];

				if ( ! update_user_meta( $user_id, $key, $state ) ) {
					return self::invalid();
				}

				$pattern = '/\A[0-9]{' . Penalis_Policy::OTP_CODE_LENGTH . '}\z/';

				if ( 1 !== preg_match( $pattern, (string) $code ) || ! hash_equals( (string) $state['hash'], self::digest( $state, (string) $code ) ) ) {
					update_user_meta( $user_id, '_penalis_otp_failures', $failures + 1 );
					return self::invalid();
				}

				if ( ! delete_user_meta( $user_id, $key ) ) {
					return self::invalid();
				}

				delete_transient( $locator_key );
				delete_user_meta( $user_id, '_penalis_otp_failures' );

				return $apply( $state );
			}
		);
	}
}
