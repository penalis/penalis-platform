<?php
/**
 * Personal annual publishing recap ("Penalis Wrapped") for active writers.
 *
 * Aggregates a writer's published posts for the configured calendar year using
 * existing WordPress posts, taxonomies, `Penalis_Views`, and `Penalis_Reactions`
 * without introducing any custom database tables.
 *
 * @package Penalis_Platform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Computes and caches per-writer annual publishing recap summaries.
 */
final class Penalis_Writer_Recap {

	public const CACHE_TTL = 600;
	public const MIN_YEAR  = 2021;
	public const MAX_YEAR  = 2100;

	/**
	 * Indonesian short month labels indexed 1..12.
	 *
	 * @var array<int,string>
	 */
	private const SHORT_MONTHS = array(
		1  => 'Jan',
		2  => 'Feb',
		3  => 'Mar',
		4  => 'Apr',
		5  => 'Mei',
		6  => 'Jun',
		7  => 'Jul',
		8  => 'Agu',
		9  => 'Sep',
		10 => 'Okt',
		11 => 'Nov',
		12 => 'Des',
	);

	/**
	 * Indonesian full month labels indexed 1..12.
	 *
	 * @var array<int,string>
	 */
	private const FULL_MONTHS = array(
		1  => 'Januari',
		2  => 'Februari',
		3  => 'Maret',
		4  => 'April',
		5  => 'Mei',
		6  => 'Juni',
		7  => 'Juli',
		8  => 'Agustus',
		9  => 'September',
		10 => 'Oktober',
		11 => 'November',
		12 => 'Desember',
	);

	/**
	 * Register cache-invalidation hooks when published posts change.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'transition_post_status', array( __CLASS__, 'handle_post_status_transition' ), 10, 3 );
		add_action( 'delete_post', array( __CLASS__, 'handle_post_deleted' ) );
	}

	/**
	 * Whether the seasonal Penalis Wrapped feature is enabled in site settings.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		$general = Penalis_Config::general();
		return ! empty( $general['wrapped_enabled'] );
	}

	/**
	 * Configured calendar year for Penalis Wrapped.
	 *
	 * @return int
	 */
	public static function active_year() {
		$general = Penalis_Config::general();
		return self::normalize_year( $general['wrapped_year'] ?? (int) gmdate( 'Y' ) );
	}

	/**
	 * Clamp a candidate year into supported bounds.
	 *
	 * @param mixed $year Candidate year.
	 * @return int
	 */
	public static function normalize_year( $year ) {
		$int = (int) $year;
		if ( $int < self::MIN_YEAR || $int > self::MAX_YEAR ) {
			return max( self::MIN_YEAR, min( self::MAX_YEAR, (int) gmdate( 'Y' ) ) );
		}

		return $int;
	}

	/**
	 * Transient cache key for a writer and year.
	 *
	 * @param int $user_id WordPress user ID.
	 * @param int $year    Calendar year.
	 * @return string
	 */
	public static function cache_key( $user_id, $year ) {
		return 'penalis_wrapped_' . max( 0, (int) $user_id ) . '_' . self::normalize_year( $year );
	}

	/**
	 * Clear cached recap data for a writer.
	 *
	 * @param int $user_id WordPress user ID.
	 * @param int $year    Optional calendar year (defaults to active year).
	 * @return void
	 */
	public static function invalidate_for_user( $user_id, $year = 0 ) {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 || ! function_exists( 'delete_transient' ) ) {
			return;
		}

		$target_year = $year > 0 ? self::normalize_year( $year ) : self::active_year();
		delete_transient( self::cache_key( $user_id, $target_year ) );
	}

	/**
	 * Invalidate a writer's recap cache when one of their posts enters or leaves `publish`.
	 *
	 * @param string  $new_status New post status.
	 * @param string  $old_status Previous post status.
	 * @param WP_Post $post       Post object.
	 * @return void
	 */
	public static function handle_post_status_transition( $new_status, $old_status, $post ) {
		if ( ! $post instanceof WP_Post || 'post' !== $post->post_type ) {
			return;
		}

		if ( 'publish' !== $new_status && 'publish' !== $old_status ) {
			return;
		}

		$year = (int) substr( (string) $post->post_date, 0, 4 );
		self::invalidate_for_user( (int) $post->post_author, $year );
	}

	/**
	 * Invalidate a writer's recap cache when a post is permanently deleted.
	 *
	 * @param int $post_id Deleted post ID.
	 * @return void
	 */
	public static function handle_post_deleted( $post_id ) {
		$post = get_post( (int) $post_id );
		if ( ! $post instanceof WP_Post || 'post' !== $post->post_type ) {
			return;
		}

		$year = (int) substr( (string) $post->post_date, 0, 4 );
		self::invalidate_for_user( (int) $post->post_author, $year );
	}

	/**
	 * Build or load the cached Penalis Wrapped summary for a writer.
	 *
	 * @param int $user_id WordPress user ID.
	 * @param int $year    Optional calendar year (defaults to active year).
	 * @return array<string,mixed>
	 */
	public static function for_writer( $user_id, $year = 0 ) {
		$user_id     = (int) $user_id;
		$target_year = $year > 0 ? self::normalize_year( $year ) : self::active_year();
		$cache_key   = self::cache_key( $user_id, $target_year );

		$cached = get_transient( $cache_key );
		if ( is_array( $cached ) && isset( $cached['year'] ) && (int) $cached['year'] === $target_year ) {
			return $cached;
		}

		$user   = get_userdata( $user_id );
		$writer = array(
			'displayName' => $user ? (string) $user->display_name : '',
			'username'    => $user ? (string) $user->user_login : '',
			'avatarUrl'   => class_exists( 'Penalis_Avatar' ) ? Penalis_Avatar::get_url( $user_id ) : '',
			'authorUrl'   => $user ? (string) get_author_posts_url( $user_id ) : '',
			'isVerified'  => class_exists( 'Penalis_Authors' ) ? Penalis_Authors::is_user_verified( $user_id ) : false,
		);

		$posts = get_posts(
			array(
				'post_type'              => 'post',
				'post_status'            => 'publish',
				'author'                 => $user_id,
				'posts_per_page'         => -1,
				'orderby'                => 'date',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => true,
				'date_query'             => array(
					array(
						'year' => $target_year,
					),
				),
			)
		);

		$items = array();
		foreach ( $posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}

			$raw_tags = get_the_tags( $post->ID );
			$tags     = array();
			if ( is_array( $raw_tags ) ) {
				foreach ( $raw_tags as $tag ) {
					if ( isset( $tag->name ) && '' !== trim( (string) $tag->name ) ) {
						$tags[] = html_entity_decode( (string) $tag->name, ENT_QUOTES, 'UTF-8' );
					}
				}
			}

			$raw_cats   = get_the_category( $post->ID );
			$categories = array();
			if ( is_array( $raw_cats ) ) {
				foreach ( $raw_cats as $cat ) {
					if ( isset( $cat->name ) && '' !== trim( (string) $cat->name ) ) {
						$categories[] = html_entity_decode( (string) $cat->name, ENT_QUOTES, 'UTF-8' );
					}
				}
			}

			$excerpt = class_exists( 'Penalis_Article_Share' )
				? Penalis_Article_Share::clean_excerpt( $post, 22 )
				: '';

			$items[] = array(
				'id'         => (int) $post->ID,
				'title'      => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
				'url'        => (string) get_permalink( $post ),
				'date'       => (string) $post->post_date,
				'month'      => (int) substr( (string) $post->post_date, 5, 2 ),
				'words'      => self::count_words( (string) $post->post_content ),
				'views'      => class_exists( 'Penalis_Views' ) ? (int) Penalis_Views::get_views( $post->ID ) : 0,
				'likes'      => class_exists( 'Penalis_Reactions' ) ? (int) Penalis_Reactions::get_like_count( $post->ID ) : 0,
				'excerpt'    => $excerpt,
				'tags'       => $tags,
				'categories' => $categories,
			);
		}

		$summary = self::build_summary( $items, $target_year, $writer );
		set_transient( $cache_key, $summary, self::CACHE_TTL );

		return $summary;
	}

	/**
	 * Count words in HTML post content using UTF-8 whitespace boundaries.
	 *
	 * @param string $html Raw post HTML content.
	 * @return int
	 */
	public static function count_words( $html ) {
		$text = preg_replace( '/<(br|\/p|\/div|\/li|\/h[1-6]|\/blockquote)\b[^>]*>/i', ' ', (string) $html );
		$text = strip_tags( (string) $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Pure helper also exercised outside WP.
		$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );

		if ( '' === $text ) {
			return 0;
		}

		$parts = preg_split( '/\s+/u', $text );
		return is_array( $parts ) ? count( $parts ) : 0;
	}

	/**
	 * Estimate paperback book pages (~250 words per page).
	 *
	 * @param int $word_count Total word count.
	 * @return int
	 */
	public static function estimate_book_pages( $word_count ) {
		$words = max( 0, (int) $word_count );
		if ( 0 === $words ) {
			return 0;
		}

		return max( 1, (int) round( $words / 250 ) );
	}

	/**
	 * Estimate cumulative reading duration (~200 words per minute).
	 *
	 * @param int $word_count Total word count.
	 * @return int
	 */
	public static function estimate_reading_minutes( $word_count ) {
		$words = max( 0, (int) $word_count );
		if ( 0 === $words ) {
			return 0;
		}

		return max( 1, (int) round( $words / 200 ) );
	}

	/**
	 * Map a persona slug to its bundled transparent WebP illustration URL.
	 *
	 * The fallback `penulis-penalis` persona reuses `pencatat-gagasan.webp` so
	 * every writer with published works receives a character illustration.
	 *
	 * @param string $slug Persona slug.
	 * @return string Public asset URL, or empty string when unavailable.
	 */
	public static function persona_image_url( $slug ) {
		$map = array(
			'penjaga-konsistensi' => 'penjaga-konsistensi.webp',
			'perangkai-bait'      => 'perangkai-bait.webp',
			'penutur-kisah'       => 'penutur-kisah.webp',
			'pencatat-gagasan'    => 'pencatat-gagasan.webp',
			'suara-baru'          => 'suara-baru.webp',
			'penulis-penalis'     => 'pencatat-gagasan.webp',
		);

		$slug = trim( (string) $slug );
		if ( '' === $slug || ! isset( $map[ $slug ] ) ) {
			return '';
		}

		$relative = 'assets/images/wrapped/' . $map[ $slug ];
		if ( ! is_readable( PENALIS_PLATFORM_DIR . $relative ) ) {
			return '';
		}

		return PENALIS_PLATFORM_URL . $relative;
	}

	/**
	 * Determine a writer's literary persona from publishing cadence and dominant tags/categories.
	 *
	 * @param int                            $post_count    Published posts in year.
	 * @param int                            $active_months Distinct months with >= 1 post.
	 * @param array<int,array<string,mixed>> $top_tags      Ranked tags (`name`, `count`).
	 * @param array<int,array<string,mixed>> $top_cats      Ranked categories (`name`, `count`).
	 * @return array{slug:string,title:string,tagline:string,imageUrl:string}
	 */
	public static function resolve_persona( $post_count, $active_months, array $top_tags, array $top_cats ) {
		$post_count    = max( 0, (int) $post_count );
		$active_months = max( 0, (int) $active_months );

		if ( 0 === $post_count ) {
			return array(
				'slug'     => '',
				'title'    => '',
				'tagline'  => '',
				'imageUrl' => '',
			);
		}

		if ( $active_months >= 6 ) {
			return array(
				'slug'     => 'penjaga-konsistensi',
				'title'    => 'Konsisten Nulis di Penalis',
				'tagline'  => 'Hadir menulis lintas musim dan terus merawat ritme sepanjang tahun.',
				'imageUrl' => self::persona_image_url( 'penjaga-konsistensi' ),
			);
		}

		$primary_term = '';
		if ( ! empty( $top_tags[0]['name'] ) ) {
			$primary_term = strtolower( trim( (string) $top_tags[0]['name'] ) );
		} elseif ( ! empty( $top_cats[0]['name'] ) ) {
			$primary_term = strtolower( trim( (string) $top_cats[0]['name'] ) );
		}

		$poetry_terms = array(
			'puisi',
			'sajak',
			'rima',
			'puisi cinta',
			'puisi indonesia',
			'puisi refleksi',
			'puisi liris',
			'puasapuisi',
		);
		if ( '' !== $primary_term && ( in_array( $primary_term, $poetry_terms, true ) || false !== strpos( $primary_term, 'puisi' ) || false !== strpos( $primary_term, 'sajak' ) ) ) {
			return array(
				'slug'     => 'perangkai-bait',
				'title'    => 'Puitis Abis di Penalis',
				'tagline'  => 'Mengolah rasa, jeda, dan imaji lewat baris-baris puitis.',
				'imageUrl' => self::persona_image_url( 'perangkai-bait' ),
			);
		}

		$fiction_terms = array(
			'cerpen',
			'prosa',
			'novel fiksi',
			'fiksi',
			'cerita',
			'cerita pendek',
		);
		if ( '' !== $primary_term && ( in_array( $primary_term, $fiction_terms, true ) || false !== strpos( $primary_term, 'cerpen' ) || false !== strpos( $primary_term, 'prosa' ) || false !== strpos( $primary_term, 'fiksi' ) ) ) {
			return array(
				'slug'     => 'penutur-kisah',
				'title'    => 'Suka Cerita di Penalis',
				'tagline'  => 'Menghidupkan tokoh, ruang, dan cerita yang tinggal di benak pembaca.',
				'imageUrl' => self::persona_image_url( 'penutur-kisah' ),
			);
		}

		$essay_terms = array(
			'esai',
			'opini',
			'jurnalistik',
			'reflektif',
			'jurnal harian reflektif',
			'populer',
			'budaya & agama',
			'teknologi & bisnis',
			'tips & tutorial',
			'pendidikan',
			'psikologi',
		);
		if ( '' !== $primary_term && ( in_array( $primary_term, $essay_terms, true ) || false !== strpos( $primary_term, 'esai' ) || false !== strpos( $primary_term, 'opini' ) || false !== strpos( $primary_term, 'reflektif' ) ) ) {
			return array(
				'slug'     => 'pencatat-gagasan',
				'title'    => 'Sang Inspirator di Penalis',
				'tagline'  => 'Merawat sudut pandang dan refleksi jernih lewat tulisan.',
				'imageUrl' => self::persona_image_url( 'pencatat-gagasan' ),
			);
		}

		if ( $post_count <= 2 ) {
			return array(
				'slug'     => 'suara-baru',
				'title'    => 'Suara Baru di Penalis',
				'tagline'  => 'Menandai jejak pertama yang berani untuk dibaca dunia.',
				'imageUrl' => self::persona_image_url( 'suara-baru' ),
			);
		}

		return array(
			'slug'     => 'penulis-penalis',
			'title'    => 'Penulis Penalis',
			'tagline'  => 'Merawat ruang kata dan memperkaya percakapan di Penalis.',
			'imageUrl' => self::persona_image_url( 'penulis-penalis' ),
		);
	}

	/**
	 * Aggregate normalized post records into a complete Penalis Wrapped payload.
	 *
	 * Kept pure (no WordPress DB calls) so unit tests can exercise all edge cases.
	 *
	 * @param array<int,array<string,mixed>> $items  Normalized published posts ordered oldest first.
	 * @param int                            $year   Calendar year.
	 * @param array<string,mixed>            $writer Writer profile metadata.
	 * @return array<string,mixed>
	 */
	public static function build_summary( array $items, $year, array $writer = array() ) {
		$year = self::normalize_year( $year );

		$monthly_counts = array_fill( 1, 12, 0 );
		$tag_counts     = array();
		$cat_counts     = array();

		$post_count  = 0;
		$total_words = 0;
		$total_views = 0;
		$total_likes = 0;
		$top_post    = null;
		$first_post  = null;
		$latest_post = null;

		foreach ( $items as $item ) {
			++$post_count;

			$month = isset( $item['month'] ) ? (int) $item['month'] : 0;
			if ( $month >= 1 && $month <= 12 ) {
				++$monthly_counts[ $month ];
			}

			$words = max( 0, (int) ( $item['words'] ?? 0 ) );
			$views = max( 0, (int) ( $item['views'] ?? 0 ) );
			$likes = max( 0, (int) ( $item['likes'] ?? 0 ) );

			$total_words += $words;
			$total_views += $views;
			$total_likes += $likes;

			$summary_ref = array(
				'id'         => (int) ( $item['id'] ?? 0 ),
				'title'      => (string) ( $item['title'] ?? '' ),
				'url'        => (string) ( $item['url'] ?? '' ),
				'date'       => (string) ( $item['date'] ?? '' ),
				'month'      => $month,
				'monthLabel' => self::FULL_MONTHS[ $month ] ?? '',
			);

			if ( null === $first_post ) {
				$first_post = $summary_ref;
			}
			$latest_post = $summary_ref;

			if (
				null === $top_post
				|| $views > $top_post['views']
				|| ( $views === $top_post['views'] && $likes > $top_post['likes'] )
			) {
				$top_post = array(
					'id'         => (int) ( $item['id'] ?? 0 ),
					'title'      => (string) ( $item['title'] ?? '' ),
					'url'        => (string) ( $item['url'] ?? '' ),
					'date'       => (string) ( $item['date'] ?? '' ),
					'monthLabel' => self::FULL_MONTHS[ $month ] ?? '',
					'excerpt'    => (string) ( $item['excerpt'] ?? '' ),
					'views'      => $views,
					'likes'      => $likes,
					'words'      => $words,
				);
			}

			if ( ! empty( $item['tags'] ) && is_array( $item['tags'] ) ) {
				foreach ( $item['tags'] as $tag_name ) {
					$label = trim( (string) $tag_name );
					if ( '' !== $label ) {
						$tag_counts[ $label ] = ( $tag_counts[ $label ] ?? 0 ) + 1;
					}
				}
			}

			if ( ! empty( $item['categories'] ) && is_array( $item['categories'] ) ) {
				foreach ( $item['categories'] as $cat_name ) {
					$label = trim( (string) $cat_name );
					if ( '' !== $label ) {
						$cat_counts[ $label ] = ( $cat_counts[ $label ] ?? 0 ) + 1;
					}
				}
			}
		}

		$monthly       = array();
		$active_months = 0;
		$peak_month    = null;

		for ( $m = 1; $m <= 12; $m++ ) {
			$count     = $monthly_counts[ $m ];
			$entry     = array(
				'month'     => $m,
				'label'     => self::SHORT_MONTHS[ $m ],
				'fullLabel' => self::FULL_MONTHS[ $m ],
				'posts'     => $count,
			);
			$monthly[] = $entry;

			if ( $count > 0 ) {
				++$active_months;
				if ( null === $peak_month || $count > $peak_month['posts'] ) {
					$peak_month = $entry;
				}
			}
		}

		$top_tags       = self::rank_terms( $tag_counts, 3 );
		$top_categories = self::rank_terms( $cat_counts, 3 );
		$persona        = self::resolve_persona( $post_count, $active_months, $top_tags, $top_categories );

		return array(
			'year'          => $year,
			'title'         => sprintf( 'Penalis Wrapped %d', $year ),
			'hasPosts'      => $post_count > 0,
			'writer'        => array(
				'displayName' => (string) ( $writer['displayName'] ?? '' ),
				'username'    => (string) ( $writer['username'] ?? '' ),
				'avatarUrl'   => (string) ( $writer['avatarUrl'] ?? '' ),
				'authorUrl'   => (string) ( $writer['authorUrl'] ?? '' ),
				'isVerified'  => ! empty( $writer['isVerified'] ),
			),
			'totals'        => array(
				'posts'          => $post_count,
				'words'          => $total_words,
				'bookPages'      => self::estimate_book_pages( $total_words ),
				'readingMinutes' => self::estimate_reading_minutes( $total_words ),
				'views'          => $total_views,
				'likes'          => $total_likes,
				'activeMonths'   => $active_months,
			),
			'monthly'       => $monthly,
			'peakMonth'     => $peak_month,
			'firstPost'     => $first_post,
			'latestPost'    => $latest_post,
			'topPost'       => $top_post,
			'topTags'       => $top_tags,
			'topCategories' => $top_categories,
			'persona'       => $persona,
		);
	}

	/**
	 * Sort term counts descending (alphabetical tie-break) and cap to `$limit`.
	 *
	 * @param array<string,int> $counts Term name => frequency map.
	 * @param int               $limit  Maximum number of items.
	 * @return array<int,array{name:string,count:int}>
	 */
	private static function rank_terms( array $counts, $limit ) {
		if ( empty( $counts ) ) {
			return array();
		}

		$rows = array();
		foreach ( $counts as $name => $count ) {
			$rows[] = array(
				'name'  => (string) $name,
				'count' => (int) $count,
			);
		}

		usort(
			$rows,
			static function ( $a, $b ) {
				if ( $b['count'] !== $a['count'] ) {
					return $b['count'] <=> $a['count'];
				}

				return strcasecmp( $a['name'], $b['name'] );
			}
		);

		return array_slice( $rows, 0, max( 1, (int) $limit ) );
	}
}
