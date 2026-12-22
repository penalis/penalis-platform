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
	public const STYLE_HANDLE   = 'penalis-quote-reactions';
	public const SCRIPT_HANDLE  = 'penalis-quote-reactions';

	/**
	 * Whether standalone quote-reaction assets have been enqueued during this request.
	 *
	 * @var bool
	 */
	private static $assets_enqueued = false;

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
	 * Reset per-request asset state (used by unit tests).
	 *
	 * @return void
	 */
	public static function reset_state() {
		self::$assets_enqueued = false;
	}

	/**
	 * Return display labels keyed by reaction slug.
	 *
	 * @return array<string,string>
	 */
	public static function labels() {
		return array(
			'like'  => 'Like',
			'love'  => 'Love',
			'haha'  => 'Haha',
			'wow'   => 'Wow',
			'sad'   => 'Sad',
			'angry' => 'Angry',
		);
	}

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

	/**
	 * Enqueue the standalone vanilla CSS and JS for server-rendered quote reactions.
	 *
	 * @return void
	 */
	public static function enqueue_assets() {
		if ( self::$assets_enqueued ) {
			return;
		}
		self::$assets_enqueued = true;

		$css = Penalis_Admin::resolve_asset_meta( 'assets/css/quote-reactions.css' );
		$js  = Penalis_Admin::resolve_asset_meta( 'assets/js/quote-reactions.js' );

		wp_enqueue_style( self::STYLE_HANDLE, $css['url'], array(), $css['version'] );
		wp_enqueue_script( self::SCRIPT_HANDLE, $js['url'], array(), $js['version'], true );
	}

	/**
	 * Render cache-safe hybrid reaction controls for an active #KalimatHariIni quote.
	 *
	 * Intended for server-rendered surfaces such as the author archive template
	 * and `penalis-theme`'s homepage strip. Server markup intentionally omits
	 * per-visitor active state so full-page caches remain safe to share across
	 * visitors; `quote-reactions.js` hydrates active state locally from cookies.
	 *
	 * @param int                 $author_id        Quote author user ID.
	 * @param int                 $quote_created_at Active quote `created_at` Unix timestamp.
	 * @param array<string,mixed> $args             Optional arguments (`author_name`, `reactions`, `variant`).
	 * @return string HTML markup, or empty string when disabled/invalid.
	 */
	public static function render_controls( $author_id, $quote_created_at, $args = array() ) {
		$author_id        = (int) $author_id;
		$quote_created_at = (int) $quote_created_at;

		if ( $author_id <= 0 || $quote_created_at <= 0 ) {
			return '';
		}

		$editorial = Penalis_Config::editorial();
		if ( empty( $editorial['quote_enabled'] ) ) {
			return '';
		}

		self::enqueue_assets();

		$author_name = isset( $args['author_name'] ) ? trim( (string) $args['author_name'] ) : '';
		$variant     = isset( $args['variant'] ) && 'compact' === $args['variant'] ? 'compact' : 'default';

		if ( isset( $args['reactions']['counts'] ) && is_array( $args['reactions']['counts'] ) ) {
			$counts = self::empty_counts();
			$total  = 0;
			foreach ( self::TYPES as $type ) {
				$value           = isset( $args['reactions']['counts'][ $type ] ) ? max( 0, (int) $args['reactions']['counts'][ $type ] ) : 0;
				$counts[ $type ] = $value;
				$total          += $value;
			}
		} else {
			$summary = self::get_summary( $author_id, $quote_created_at );
			$counts  = $summary['counts'];
			$total   = $summary['total'];
		}

		$labels = self::labels();
		$active = array();
		foreach ( self::TYPES as $index => $type ) {
			if ( $counts[ $type ] > 0 ) {
				$active[] = array(
					'type'  => $type,
					'count' => $counts[ $type ],
					'order' => $index,
				);
			}
		}

		usort(
			$active,
			static function ( $a, $b ) {
				if ( $b['count'] !== $a['count'] ) {
					return $b['count'] <=> $a['count'];
				}
				return $a['order'] <=> $b['order'];
			}
		);

		$pills_html = '';
		foreach ( $active as $entry ) {
			$type        = $entry['type'];
			$label       = $labels[ $type ];
			$formatted   = number_format_i18n( $entry['count'] );
			$pills_html .= sprintf(
				'<button type="button" class="penalis-qr__pill" data-qr-type="%1$s" aria-pressed="false" aria-label="%2$s" title="%3$s">%4$s<span class="penalis-qr__count" data-qr-count="%1$s">%5$s</span></button>',
				esc_attr( $type ),
				esc_attr( sprintf( '%s (%s)', $label, $formatted ) ),
				esc_attr( $label ),
				self::svg_icon( $type, 15, 'p-' . $author_id ),
				esc_html( $formatted )
			);
		}

		$options_html = '';
		foreach ( self::TYPES as $type ) {
			$label         = $labels[ $type ];
			$options_html .= sprintf(
				'<button type="button" class="penalis-qr__option" data-qr-option="%1$s" aria-pressed="false" aria-label="%2$s" title="%2$s">%3$s<span class="penalis-qr__tooltip" aria-hidden="true">%4$s</span></button>',
				esc_attr( $type ),
				esc_attr( $label ),
				self::svg_icon( $type, 24, 'o-' . $author_id ),
				esc_html( $label )
			);
		}

		$has_any     = $total > 0;
		$group_label = '' !== $author_name
			? sprintf( 'Reaksi untuk kalimat dari %s', $author_name )
			: 'Reaksi untuk #KalimatHariIni';
		$add_label   = '' !== $author_name
			? sprintf( 'Beri reaksi untuk %s', $author_name )
			: 'Beri reaksi';
		$endpoint    = rest_url( Penalis_Rest_Api::NAMESPACE_V1 . '/quotes/' . $author_id . '/reaction' );
		$counts_json = wp_json_encode( $counts );

		return sprintf(
			'<div class="penalis-qr penalis-qr--%1$s" data-penalis-quote-reactions data-author-id="%2$d" data-created-at="%3$d" data-endpoint="%4$s" data-counts="%5$s" role="group" aria-label="%6$s">'
			. '<div class="penalis-qr__pills" data-qr-pills>%7$s</div>'
			. '<div class="penalis-qr__picker-wrap">'
			. '<button type="button" class="penalis-qr__add%8$s" data-qr-trigger aria-expanded="false" aria-haspopup="true" aria-label="%9$s" title="Beri reaksi">%10$s<span class="penalis-qr__add-label" data-qr-add-label>%11$s</span></button>'
			. '<div class="penalis-qr__picker" data-qr-picker role="group" aria-label="Pilih reaksi" hidden>%12$s</div>'
			. '</div>'
			. '<span class="penalis-qr__status" role="status" aria-live="polite" data-qr-status></span>'
			. '</div>',
			esc_attr( $variant ),
			$author_id,
			$quote_created_at,
			esc_url( $endpoint ),
			esc_attr( is_string( $counts_json ) ? $counts_json : '{}' ),
			esc_attr( $group_label ),
			$pills_html,
			$has_any ? ' is-compact' : '',
			esc_attr( $add_label ),
			self::add_icon_svg( 15 ),
			esc_html( $has_any ? '+' : 'Reaksi' ),
			$options_html
		);
	}

	/**
	 * Inline SVG for one of the 6 Facebook-style quote reactions.
	 *
	 * @param string $type      Reaction slug.
	 * @param int    $size      Icon size in px.
	 * @param string $id_suffix Unique suffix for gradient IDs.
	 * @return string
	 */
	private static function svg_icon( $type, $size = 15, $id_suffix = '0' ) {
		$size = max( 12, (int) $size );

		switch ( $type ) {
			case 'like':
				return sprintf(
					'<svg width="%1$d" height="%1$d" viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="11" fill="#3B82F6" /><path d="M7.5 11.2h2.1v6.3H7.5a.8.8 0 0 1-.8-.8v-4.7c0-.44.36-.8.8-.8Zm3.3 0 1.85-3.55a1.15 1.15 0 0 1 2.13.68l-.35 2.07h2.52a1.35 1.35 0 0 1 1.31 1.67l-.9 3.85a1.75 1.75 0 0 1-1.7 1.35H10.8v-6.07Z" fill="#FFFFFF" /></svg>',
					$size
				);
			case 'love':
				return sprintf(
					'<svg width="%1$d" height="%1$d" viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="11" fill="#F43F5E" /><path d="M12 17.65c-.3 0-.6-.11-.84-.32-2.75-2.42-4.86-4.38-4.86-6.77a3.22 3.22 0 0 1 5.7-2.06 3.22 3.22 0 0 1 5.7 2.06c0 2.39-2.11 4.35-4.86 6.77-.24.21-.54.32-.84.32Z" fill="#FFFFFF" /></svg>',
					$size
				);
			case 'haha':
				return sprintf(
					'<svg width="%1$d" height="%1$d" viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="11" fill="#FCD34D" /><path d="M6.7 8.9 9.7 10.2 6.7 11.5M17.3 8.9 14.3 10.2 17.3 11.5" stroke="#1F2937" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" /><path d="M6.8 13.4h10.4a5.2 5.2 0 0 1-10.4 0Z" fill="#1F2937" /><path d="M9 16.5c.85-.85 2.05-1.15 3-1.15s2.15.3 3 1.15a4.9 4.9 0 0 1-6 0Z" fill="#FB7185" /></svg>',
					$size
				);
			case 'wow':
				return sprintf(
					'<svg width="%1$d" height="%1$d" viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="11" fill="#FCD34D" /><path d="M7 7.6c.7-.85 1.85-1.1 2.8-.7M17 7.6c-.7-.85-1.85-1.1-2.8-.7" stroke="#1F2937" stroke-width="1.45" stroke-linecap="round" /><circle cx="8.6" cy="10.4" r="1.35" fill="#1F2937" /><circle cx="15.4" cy="10.4" r="1.35" fill="#1F2937" /><ellipse cx="12" cy="15.6" rx="2.35" ry="3.1" fill="#1F2937" /></svg>',
					$size
				);
			case 'sad':
				return sprintf(
					'<svg width="%1$d" height="%1$d" viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="11" fill="#FCD34D" /><path d="M6.8 9.2c1.1-.15 2.05-.65 2.65-1.45M17.2 9.2c-1.1-.15-2.05-.65-2.65-1.45" stroke="#1F2937" stroke-width="1.4" stroke-linecap="round" /><circle cx="8.7" cy="11.6" r="1.3" fill="#1F2937" /><circle cx="15.3" cy="11.6" r="1.3" fill="#1F2937" /><path d="M9.1 16.4c.85-1 1.8-1.45 2.9-1.45s2.05.45 2.9 1.45" stroke="#1F2937" stroke-width="1.55" stroke-linecap="round" /><path d="M17.3 13.7c0 0 1.65 2.2 1.65 3.35a1.65 1.65 0 0 1-3.3 0c0-1.15 1.65-3.35 1.65-3.35Z" fill="#3B82F6" /></svg>',
					$size
				);
			case 'angry':
				$grad_id = 'penalis-qr-angry-' . preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $id_suffix );
				return sprintf(
					'<svg width="%1$d" height="%1$d" viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false"><defs><linearGradient id="%2$s" x1="12" y1="1" x2="12" y2="23" gradientUnits="userSpaceOnUse"><stop offset="0%%" stop-color="#EF4444" /><stop offset="55%%" stop-color="#F97316" /><stop offset="100%%" stop-color="#FCD34D" /></linearGradient></defs><circle cx="12" cy="12" r="11" fill="url(#%2$s)" /><path d="M6.8 10.6 10.5 12.1M17.2 10.6 13.5 12.1" stroke="#1F2937" stroke-width="1.65" stroke-linecap="round" /><circle cx="8.8" cy="13.2" r="1.25" fill="#1F2937" /><circle cx="15.2" cy="13.2" r="1.25" fill="#1F2937" /><path d="M9.2 17.2c.85-.45 1.8-.65 2.8-.65s1.95.2 2.8.65" stroke="#1F2937" stroke-width="1.65" stroke-linecap="round" /></svg>',
					$size,
					esc_attr( $grad_id )
				);
		}

		return '';
	}

	/**
	 * Inline monochrome smiley SVG for the reaction picker trigger button.
	 *
	 * @param int $size Icon size in px.
	 * @return string
	 */
	private static function add_icon_svg( $size = 15 ) {
		$size = max( 12, (int) $size );

		return sprintf(
			'<svg width="%1$d" height="%1$d" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9" /><path d="M8.5 14.5s1.3 1.75 3.5 1.75 3.5-1.75 3.5-1.75" /><line x1="9" y1="9.5" x2="9.01" y2="9.5" /><line x1="15" y1="9.5" x2="15.01" y2="9.5" /></svg>',
			$size
		);
	}
}
