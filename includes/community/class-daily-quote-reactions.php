<?php
/**
 * Ephemeral reactions (Facebook-style 6 reactions) for #KalimatHariIni quotes.
 *
 * Stores reaction counters per active quote in user meta bound to the quote's
 * `created_at` timestamp so reactions reset automatically whenever a writer
 * deletes, republishes, or expires their 24-hour quote. Visitors (both guests
 * and logged-in users) hold at most one reaction per active quote via a
 * quote-scoped cookie, guarded by per-IP atomic rate limiting and per-author
 * MySQL advisory locks.
 *
 * @package Penalis_Platform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages #KalimatHariIni reaction types, transitions, cookies, and storage.
 */
final class Penalis_Daily_Quote_Reactions {

	public const META_REACTIONS = '_penalis_daily_quote_reactions';
	public const COOKIE_PREFIX  = 'penalis_qreact_';
	public const COOKIE_NONE    = 'none';

	/**
	 * Allowed reaction types in canonical display order.
	 *
	 * @var string[]
	 */
	public const TYPES = array(
		'like',
		'love',
		'haha',
		'wow',
		'sad',
		'angry',
	);

	/**
	 * Return all allowed reaction type slugs.
	 *
	 * @return string[]
	 */
	public static function types() {
		return self::TYPES;
	}

	/**
	 * Return a zeroed counts map for all allowed reaction types.
	 *
	 * @return array<string,int>
	 */
	public static function empty_counts() {
		$counts = array();
		foreach ( self::TYPES as $type ) {
			$counts[ $type ] = 0;
		}

		return $counts;
	}

	/**
	 * Normalize a candidate reaction type.
	 *
	 * @param mixed $type Raw reaction type.
	 * @return string Valid slug or empty string.
	 */
	public static function normalize_type( $type ) {
		$clean = is_scalar( $type ) ? strtolower( trim( (string) $type ) ) : '';

		if ( in_array( $clean, self::TYPES, true ) ) {
			return $clean;
		}

		return '';
	}

	/**
	 * Return the reaction summary for an author's active quote.
	 *
	 * Stale records from an earlier quote (different `created_at`) are ignored
	 * and returned as zeroed counts.
	 *
	 * @param int $author_id        Quote author user ID.
	 * @param int $quote_created_at Active quote `created_at` Unix timestamp.
	 * @return array{counts:array<string,int>,total:int}
	 */
	public static function get_summary( $author_id, $quote_created_at ) {
		$author_id        = (int) $author_id;
		$quote_created_at = (int) $quote_created_at;
		$counts           = self::empty_counts();

		if ( $author_id <= 0 || $quote_created_at <= 0 ) {
			return array(
				'counts' => $counts,
				'total'  => 0,
			);
		}

		$record = get_user_meta( $author_id, self::META_REACTIONS, true );
		if (
			! is_array( $record ) ||
			! isset( $record['quote_created_at'], $record['counts'] ) ||
			(int) $record['quote_created_at'] !== $quote_created_at ||
			! is_array( $record['counts'] )
		) {
			return array(
				'counts' => $counts,
				'total'  => 0,
			);
		}

		$total = 0;
		foreach ( self::TYPES as $type ) {
			$value           = isset( $record['counts'][ $type ] ) ? max( 0, (int) $record['counts'][ $type ] ) : 0;
			$counts[ $type ] = $value;
			$total          += $value;
		}

		return array(
			'counts' => $counts,
			'total'  => $total,
		);
	}

	/**
	 * Read the visitor's active reaction for a specific quote from cookies.
	 *
	 * Cookie values are formatted as `{created_at}:{type}` (or `{created_at}:none`
	 * after an undo) so a cookie from a previous quote by the same author never
	 * bleeds into a newly published quote.
	 *
	 * @param int                      $author_id        Quote author user ID.
	 * @param int                      $quote_created_at Active quote `created_at` Unix timestamp.
	 * @param array<string,mixed>|null $cookies          Optional cookie map (defaults to `$_COOKIE`).
	 * @return string Active reaction slug or empty string.
	 */
	public static function read_cookie_reaction( $author_id, $quote_created_at, $cookies = null ) {
		$author_id        = (int) $author_id;
		$quote_created_at = (int) $quote_created_at;

		if ( $author_id <= 0 || $quote_created_at <= 0 ) {
			return '';
		}

		if ( null === $cookies ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized below via strict integer and allowlist checks.
			$cookies = isset( $_COOKIE ) && is_array( $_COOKIE ) ? $_COOKIE : array();
		}

		$cookie_name = self::COOKIE_PREFIX . $author_id;
		if ( ! isset( $cookies[ $cookie_name ] ) || ! is_scalar( $cookies[ $cookie_name ] ) ) {
			return '';
		}

		$raw   = trim( (string) $cookies[ $cookie_name ] );
		$parts = explode( ':', $raw, 2 );
		if ( 2 !== count( $parts ) ) {
			return '';
		}

		if ( (int) $parts[0] !== $quote_created_at ) {
			return '';
		}

		$reaction = strtolower( trim( $parts[1] ) );
		if ( self::COOKIE_NONE === $reaction ) {
			return '';
		}

		return self::normalize_type( $reaction );
	}

	/**
	 * Pure state transition for a quote reaction click.
	 *
	 * Supports initial reaction, undo (clicking the active reaction again), and
	 * direct switching from one reaction type to another.
	 *
	 * @param string $current   Current reaction slug or empty string.
	 * @param string $requested Clicked reaction slug.
	 * @return array{next:string,deltas:array<string,int>}
	 */
	public static function compute_transition( $current, $requested ) {
		$current   = self::normalize_type( $current );
		$requested = self::normalize_type( $requested );

		if ( '' === $requested ) {
			return array(
				'next'   => $current,
				'deltas' => array(),
			);
		}

		if ( $current === $requested ) {
			return array(
				'next'   => '',
				'deltas' => array(
					$requested => -1,
				),
			);
		}

		$deltas = array();
		if ( '' !== $current ) {
			$deltas[ $current ] = -1;
		}
		$deltas[ $requested ] = 1;

		return array(
			'next'   => $requested,
			'deltas' => $deltas,
		);
	}

	/**
	 * Apply a reaction click atomically to an active #KalimatHariIni quote.
	 *
	 * Runs inside a per-author MySQL advisory lock so concurrent clicks cannot
	 * clobber each other, and invalidates the public quotes transient cache.
	 *
	 * @param int      $author_id        Quote author user ID.
	 * @param string   $requested        Clicked reaction type.
	 * @param string   $current_reaction Visitor's current reaction from cookie.
	 * @param int|null $now              Optional current Unix timestamp for deterministic tests.
	 * @return array{authorId:int,quoteCreatedAt:int,expiresAt:int,counts:array<string,int>,total:int,userReaction:string}|WP_Error
	 */
	public static function apply_reaction( $author_id, $requested, $current_reaction = '', $now = null ) {
		$author_id = (int) $author_id;
		$now       = null === $now ? time() : (int) $now;
		$editorial = Penalis_Config::editorial();

		if ( empty( $editorial['quote_enabled'] ) ) {
			return new WP_Error(
				'penalis_quote_disabled',
				'Fitur #KalimatHariIni sedang dinonaktifkan oleh administrator.',
				array( 'status' => 403 )
			);
		}

		$requested = self::normalize_type( $requested );
		if ( '' === $requested ) {
			return new WP_Error(
				'penalis_invalid_reaction',
				'Jenis reaksi tidak valid.',
				array( 'status' => 400 )
			);
		}

		if ( $author_id <= 0 ) {
			return new WP_Error(
				'penalis_quote_not_found',
				'#KalimatHariIni tidak ditemukan atau sudah berakhir.',
				array( 'status' => 404 )
			);
		}

		$transition = self::compute_transition( $current_reaction, $requested );

		return Penalis_Account_Status::with_advisory_lock(
			'penalis_quote_react_' . $author_id,
			5,
			static function () use ( $author_id, $transition, $now ) {
				$active = Penalis_Daily_Quotes::get_active_for_user( $author_id, $now );
				if ( null === $active ) {
					return new WP_Error(
						'penalis_quote_not_found',
						'#KalimatHariIni tidak ditemukan atau sudah berakhir.',
						array( 'status' => 404 )
					);
				}

				$created_at = (int) $active['createdAt'];
				$summary    = self::get_summary( $author_id, $created_at );
				$counts     = $summary['counts'];

				foreach ( $transition['deltas'] as $type => $delta ) {
					if ( isset( $counts[ $type ] ) ) {
						$counts[ $type ] = max( 0, $counts[ $type ] + (int) $delta );
					}
				}

				$total = 0;
				foreach ( $counts as $value ) {
					$total += $value;
				}

				update_user_meta(
					$author_id,
					self::META_REACTIONS,
					array(
						'quote_created_at' => $created_at,
						'counts'           => $counts,
					)
				);

				Penalis_Daily_Quotes::invalidate_cache();

				return array(
					'authorId'       => $author_id,
					'quoteCreatedAt' => $created_at,
					'expiresAt'      => (int) $active['expiresAt'],
					'counts'         => $counts,
					'total'          => $total,
					'userReaction'   => $transition['next'],
				);
			},
			new WP_Error(
				'penalis_busy',
				'Permintaan sedang padat. Silakan coba lagi sebentar.',
				array( 'status' => 503 )
			),
			true
		);
	}

	/**
	 * Remove stored reaction counters for a user's #KalimatHariIni.
	 *
	 * @param int $author_id User ID.
	 * @return void
	 */
	public static function clear_for_user( $author_id ) {
		$author_id = (int) $author_id;
		if ( $author_id <= 0 ) {
			return;
		}

		delete_user_meta( $author_id, self::META_REACTIONS );
	}

	/**
	 * Persist the visitor's quote reaction state in a quote-scoped cookie.
	 *
	 * @param int      $author_id        Quote author user ID.
	 * @param int      $quote_created_at Active quote `created_at` Unix timestamp.
	 * @param string   $reaction         Active reaction slug or empty string.
	 * @param int      $expires_at       Active quote `expires_at` Unix timestamp.
	 * @param int|null $now              Optional current Unix timestamp.
	 * @return void
	 */
	public static function send_reaction_cookie( $author_id, $quote_created_at, $reaction, $expires_at, $now = null ) {
		if ( headers_sent() ) {
			return;
		}

		$now     = null === $now ? time() : (int) $now;
		$secure  = function_exists( 'is_ssl' ) && is_ssl();
		$slug    = '' !== $reaction ? $reaction : self::COOKIE_NONE;
		$value   = (int) $quote_created_at . ':' . $slug;
		$expires = max( $now + 60, (int) $expires_at );

		setcookie(
			self::COOKIE_PREFIX . (int) $author_id,
			$value,
			array(
				'expires'  => $expires,
				'path'     => '/',
				'secure'   => $secure,
				'httponly' => false,
				'samesite' => 'Lax',
			)
		);
	}

	/**
	 * Handle `POST /penalis/v1/quotes/{user_id}/reaction`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_post_reaction( $request ) {
		$ip = Penalis_Rate_Limiter::client_ip();

		$guard = Penalis_Rate_Limiter::guard(
			'quote_reaction_ip',
			$ip,
			'Terlalu banyak interaksi dalam waktu singkat. Coba lagi beberapa saat lagi.'
		);
		if ( is_wp_error( $guard ) ) {
			return $guard;
		}

		$author_id = (int) $request->get_param( 'user_id' );
		$type      = (string) $request->get_param( 'type' );
		$active    = Penalis_Daily_Quotes::get_active_for_user( $author_id );
		$current   = null !== $active
			? self::read_cookie_reaction( $author_id, (int) $active['createdAt'] )
			: '';

		Penalis_Rate_Limiter::register( 'quote_reaction_ip', $ip );

		$outcome = self::apply_reaction( $author_id, $type, $current );
		if ( is_wp_error( $outcome ) ) {
			return $outcome;
		}

		self::send_reaction_cookie(
			$author_id,
			$outcome['quoteCreatedAt'],
			$outcome['userReaction'],
			$outcome['expiresAt']
		);

		$response = new WP_REST_Response(
			array(
				'authorId'     => $outcome['authorId'],
				'reactions'    => array(
					'counts' => $outcome['counts'],
					'total'  => $outcome['total'],
				),
				'userReaction' => $outcome['userReaction'],
			),
			200
		);
		$response->header( 'Cache-Control', 'no-store, private' );

		return $response;
	}
}
