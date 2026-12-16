<?php
/**
 * REST API controller for writer articles, submissions, and editorial review endpoints.
 *
 * @package Penalis_Platform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and handles article listing, review queue, and editorial transition endpoints.
 */
final class Penalis_Rest_Articles_Controller {

	/**
	 * Register article and editorial review routes.
	 *
	 * @param string $route_namespace REST API namespace.
	 * @return void
	 */
	public static function register_routes( $route_namespace ) {
		register_rest_route(
			$route_namespace,
			'/articles',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'list_articles' ),
				'permission_callback' => array( 'Penalis_Rest_Api', 'require_active_writer' ),
			)
		);

		register_rest_route(
			$route_namespace,
			'/articles/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_article' ),
				'permission_callback' => array( 'Penalis_Rest_Api', 'require_active_writer_or_reviewer' ),
			)
		);

		register_rest_route(
			$route_namespace,
			'/articles/(?P<id>\d+)/review',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_article_review' ),
				'permission_callback' => array( 'Penalis_Rest_Api', 'require_active_writer_or_reviewer' ),
			)
		);

		register_rest_route(
			$route_namespace,
			'/review/queue',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'list_review_queue' ),
				'permission_callback' => array( 'Penalis_Rest_Api', 'require_reviewer' ),
			)
		);

		register_rest_route(
			$route_namespace,
			'/articles/(?P<id>\d+)/decision',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'decide_article' ),
				'permission_callback' => array( 'Penalis_Rest_Api', 'require_reviewer' ),
			)
		);

		register_rest_route(
			$route_namespace,
			'/articles/(?P<id>\d+)/submit',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'submit_article' ),
				'permission_callback' => array( 'Penalis_Rest_Api', 'require_active_writer' ),
			)
		);

		register_rest_route(
			$route_namespace,
			'/articles/(?P<id>\d+)/resubmit',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'resubmit_article' ),
				'permission_callback' => array( 'Penalis_Rest_Api', 'require_active_writer' ),
			)
		);

		register_rest_route(
			$route_namespace,
			'/articles/(?P<id>\d+)/publish',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'reject_legacy_publish' ),
				'permission_callback' => array( 'Penalis_Rest_Api', 'require_active_writer' ),
			)
		);

		register_rest_route(
			$route_namespace,
			'/articles/(?P<id>\d+)/unpublish',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'reject_legacy_publish' ),
				'permission_callback' => array( 'Penalis_Rest_Api', 'require_active_writer' ),
			)
		);
	}

	/**
	 * List the current writer's articles.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function list_articles( $request ) {
		$user_id  = get_current_user_id();
		$page     = max( 1, (int) $request->get_param( 'page' ) );
		$per_page = (int) $request->get_param( 'per_page' );
		$per_page = $per_page > 0 ? min( 50, $per_page ) : 10;
		$status   = (string) $request->get_param( 'status' );

		$query_args          = self::editorial_query_args( $user_id, $status, $page, $per_page );
		$use_effective_order = ! empty( $query_args['penalis_effective_order'] );

		if ( $use_effective_order ) {
			add_filter( 'posts_orderby', array( __CLASS__, 'filter_effective_article_orderby' ), 10, 2 );
		}

		try {
			$query = new WP_Query( $query_args );
		} finally {
			if ( $use_effective_order ) {
				remove_filter( 'posts_orderby', array( __CLASS__, 'filter_effective_article_orderby' ), 10 );
			}
		}

		$items = array();
		foreach ( $query->posts as $post ) {
			$items[] = Penalis_Rest_Serializers::prepare_article_summary( $post );
		}

		return new WP_REST_Response(
			array(
				'items'      => $items,
				'total'      => (int) $query->found_posts,
				'page'       => $page,
				'perPage'    => $per_page,
				'totalPages' => (int) $query->max_num_pages,
				'counts'     => Penalis_Rest_Serializers::article_counts( $user_id ),
			),
			200
		);
	}

	/**
	 * Build WP_Query arguments for the writer article list by status or editorial state.
	 *
	 * Published listings order by publish date so routine wp-admin taxonomy or SEO
	 * edits never bump older published articles to the top. Mixed-status listings
	 * (`all`) flag `penalis_effective_order` so published items anchor to
	 * `post_date` while unpublished drafts and submissions stay ordered by
	 * `post_modified` (which WordPress always populates on initial draft creation,
	 * unlike `post_modified_gmt` which stays `0000-00-00 00:00:00` on new drafts).
	 *
	 * @param int    $user_id  Author ID.
	 * @param string $filter   Requested status or editorial state filter.
	 * @param int    $page     Page number.
	 * @param int    $per_page Items per page.
	 * @return array<string,mixed>
	 */
	public static function editorial_query_args( $user_id, $filter = 'all', $page = 1, $per_page = 10 ) {
		$clauses  = Penalis_Editorial_Workflow::state_query_clauses( (string) $filter );
		$statuses = isset( $clauses['post_status'] ) ? (array) $clauses['post_status'] : array();
		$args     = array(
			'post_type'           => 'post',
			'author'              => (int) $user_id,
			'posts_per_page'      => max( 1, (int) $per_page ),
			'paged'               => max( 1, (int) $page ),
			'orderby'             => 'modified',
			'order'               => 'DESC',
			'ignore_sticky_posts' => true,
			'no_found_rows'       => false,
		);

		if ( array( 'publish' ) === $statuses ) {
			$args['orderby'] = 'date';
		} elseif ( in_array( 'publish', $statuses, true ) ) {
			$args['penalis_effective_order'] = true;
		}

		return array_merge( $args, $clauses );
	}

	/**
	 * Order mixed-status writer article lists by publish date for published posts
	 * and last-modified time for unpublished drafts or submissions.
	 *
	 * @param string   $orderby SQL ORDER BY clause.
	 * @param WP_Query $query   Current query instance.
	 * @return string
	 */
	public static function filter_effective_article_orderby( $orderby, $query ) {
		if ( ! is_object( $query ) || empty( $query->query_vars['penalis_effective_order'] ) ) {
			return $orderby;
		}

		global $wpdb;
		$posts_table = ( isset( $wpdb ) && is_object( $wpdb ) && isset( $wpdb->posts ) && is_string( $wpdb->posts ) && '' !== $wpdb->posts )
			? $wpdb->posts
			: 'wp_posts';

		// Use local `post_date` / `post_modified` (matching WP_Query core's
		// `orderby=date` and `orderby=modified`) because WordPress leaves
		// `post_modified_gmt` at `0000-00-00 00:00:00` on brand-new drafts,
		// which would otherwise sink new drafts to the bottom of the `all` tab.
		return "CASE WHEN {$posts_table}.post_status = 'publish' AND {$posts_table}.post_date <> '0000-00-00 00:00:00' THEN {$posts_table}.post_date ELSE {$posts_table}.post_modified END DESC, {$posts_table}.ID DESC";
	}

	/**
	 * Return a single owned article (or any article for an administrator reviewer).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_article( $request ) {
		$post = Penalis_Rest_Serializers::get_readable_article( (int) $request->get_param( 'id' ) );

		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$terms      = wp_get_post_terms( $post->ID, array( 'category', 'post_tag' ), array( 'fields' => 'all' ) );
		$categories = array();
		$tags       = array();

		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				if ( 'category' === $term->taxonomy ) {
					$categories[] = array(
						'id'   => (int) $term->term_id,
						'name' => $term->name,
						'slug' => $term->slug,
					);
				} else {
					$tags[] = array(
						'id'   => (int) $term->term_id,
						'name' => $term->name,
					);
				}
			}
		}

		$author               = get_userdata( (int) $post->post_author );
		$is_reviewer          = Penalis_Editorial_Workflow::can_review( get_current_user_id() );
		$author_instagram     = ( $is_reviewer && $author ) ? Penalis_Account_Status::get_instagram( (int) $author->ID ) : '';
		$author_instagram_url = '' !== $author_instagram ? esc_url_raw( Penalis_Account_Status::instagram_url( $author_instagram ) ) : '';
		$thumbnail            = get_the_post_thumbnail_url( $post, 'large' );
		$review               = Penalis_Rest_Serializers::prepare_article_review( $post );

		return new WP_REST_Response(
			array_merge(
				$review,
				array(
					'title'              => $post->post_title,
					'content'            => $post->post_content,
					'excerpt'            => $post->post_excerpt,
					'authorName'         => $author ? (string) $author->display_name : '',
					'authorLogin'        => $author ? (string) $author->user_login : '',
					'authorUrl'          => $author ? esc_url_raw( get_author_posts_url( $author->ID ) ) : '',
					'authorInstagram'    => $author_instagram,
					'authorInstagramUrl' => $author_instagram_url,
					'date'               => $post->post_date_gmt,
					'modified'           => $post->post_modified_gmt,
					'link'               => 'publish' === $post->post_status ? get_permalink( $post ) : '',
					'views'              => Penalis_Rest_Serializers::get_post_views( $post ),
					'likes'              => Penalis_Rest_Serializers::get_post_likes( $post ),
					'featuredMedia'      => (int) get_post_thumbnail_id( $post ),
					'thumbnail'          => $thumbnail ? (string) $thumbnail : '',
					'categories'         => $categories,
					'tags'               => $tags,
				)
			),
			200
		);
	}

	/**
	 * Return the editorial review state and history of a single article.
	 *
	 * Readable only by the owner and administrators.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_article_review( $request ) {
		$post = Penalis_Rest_Serializers::get_readable_article( (int) $request->get_param( 'id' ) );

		if ( is_wp_error( $post ) ) {
			return $post;
		}

		return new WP_REST_Response( Penalis_Rest_Serializers::prepare_article_review( $post ), 200 );
	}

	/**
	 * List the articles currently waiting for a reviewer.
	 *
	 * Ordered oldest first: a review queue is worked front to back, so the
	 * article that has waited longest is the one on screen.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function list_review_queue( $request ) {
		$page     = max( 1, (int) $request->get_param( 'page' ) );
		$per_page = (int) $request->get_param( 'per_page' );
		$per_page = $per_page > 0 ? min( 50, $per_page ) : 10;

		$args = array_merge(
			Penalis_Editorial_Workflow::state_query_clauses( Penalis_Editorial_Policy::STATE_PENDING_REVIEW ),
			array(
				'post_type'           => 'post',
				'posts_per_page'      => $per_page,
				'paged'               => $page,
				'orderby'             => 'modified',
				'order'               => 'ASC',
				'ignore_sticky_posts' => true,
				'no_found_rows'       => false,
			)
		);

		$query = new WP_Query( $args );
		$items = array();

		foreach ( $query->posts as $post ) {
			$items[] = self::prepare_review_queue_item( $post );
		}

		return new WP_REST_Response(
			array(
				'items'      => $items,
				'total'      => (int) $query->found_posts,
				'page'       => $page,
				'perPage'    => $per_page,
				'totalPages' => (int) $query->max_num_pages,
			),
			200
		);
	}

	/**
	 * Record a reviewer decision on an article.
	 *
	 * The state machine, the per-post advisory lock, the stale-cycle guard and
	 * the reviewer capability check all live in `Penalis_Editorial_Workflow::apply()`,
	 * which the wp-admin screen calls too. This handler only validates the
	 * request shape and translates the result, so the two entry points cannot
	 * drift apart.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function decide_article( $request ) {
		$post_id  = (int) $request->get_param( 'id' );
		$action   = sanitize_key( (string) $request->get_param( 'action' ) );
		$feedback = sanitize_textarea_field( (string) $request->get_param( 'feedback' ) );
		$cycle    = (int) $request->get_param( 'expected_cycle' );

		if ( ! Penalis_Editorial_Policy::requires_review_cycle( $action ) ) {
			return new WP_Error(
				'penalis_invalid_action',
				'Aksi review tidak dikenal.',
				array( 'status' => 400 )
			);
		}

		$result = Penalis_Editorial_Workflow::apply(
			$post_id,
			$action,
			array(
				'actor_id'       => get_current_user_id(),
				'feedback'       => $feedback,
				'expected_cycle' => $cycle,
			)
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$messages = array(
			Penalis_Editorial_Policy::ACTION_APPROVE => 'Karya tulis disetujui dan sudah terbit.',
			Penalis_Editorial_Policy::ACTION_REQUEST_CHANGES => 'Catatan revisi dikirim ke penulis.',
			Penalis_Editorial_Policy::ACTION_REJECT  => 'Karya tulis ditolak dan penulis menerima pemberitahuan.',
		);

		$post = get_post( $post_id );

		return new WP_REST_Response(
			array(
				'message' => isset( $messages[ $action ] ) ? $messages[ $action ] : 'Keputusan review tersimpan.',
				'review'  => $post ? Penalis_Rest_Serializers::prepare_article_review( $post ) : array(),
			),
			200
		);
	}

	/**
	 * Prepare one row of the review queue.
	 *
	 * @param WP_Post $post Post.
	 * @return array<string,mixed>
	 */
	private static function prepare_review_queue_item( $post ) {
		$author               = get_userdata( (int) $post->post_author );
		$author_instagram     = $author ? Penalis_Account_Status::get_instagram( (int) $author->ID ) : '';
		$author_instagram_url = '' !== $author_instagram ? esc_url_raw( Penalis_Account_Status::instagram_url( $author_instagram ) ) : '';
		$submitted            = Penalis_Editorial_Workflow::get_submitted_at( $post );
		$state                = Penalis_Editorial_Workflow::get_state( $post );

		return array(
			'id'                  => (int) $post->ID,
			'title'               => $post->post_title,
			'excerpt'             => wp_trim_words(
				wp_strip_all_tags( '' !== $post->post_excerpt ? $post->post_excerpt : $post->post_content ),
				40
			),
			'authorName'          => $author ? (string) $author->display_name : '',
			'authorLogin'         => $author ? (string) $author->user_login : '',
			'authorInstagram'     => $author_instagram,
			'authorInstagramUrl'  => $author_instagram_url,
			'submittedAt'         => $submitted > 0 ? gmdate( 'Y-m-d H:i:s', $submitted ) : '',
			'reviewCycle'         => max( 1, Penalis_Editorial_Workflow::get_review_cycle( $post ) ),
			'editorialState'      => $state,
			'editorialStateLabel' => Penalis_Editorial_Policy::state_label( $state ),
			'writerNote'          => Penalis_Editorial_Workflow::get_writer_note( $post ),
		);
	}

	/**
	 * Submit an owned draft article for administrator editorial review.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function submit_article( $request ) {
		return self::apply_writer_editorial_action(
			(int) $request->get_param( 'id' ),
			Penalis_Editorial_Policy::ACTION_SUBMIT,
			'Karya tulis kamu telah di-submit dan sedang menunggu review Senator.',
			sanitize_textarea_field( (string) $request->get_param( 'note' ) )
		);
	}

	/**
	 * Resubmit an owned article after administrator requested changes.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function resubmit_article( $request ) {
		return self::apply_writer_editorial_action(
			(int) $request->get_param( 'id' ),
			Penalis_Editorial_Policy::ACTION_RESUBMIT,
			'Revisi karya tulis kamu telah di-submit ulang untuk di-review Senator.',
			sanitize_textarea_field( (string) $request->get_param( 'note' ) )
		);
	}

	/**
	 * Apply a writer submission or resubmission action to an owned article.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $action  Writer workflow action (`submit` or `resubmit`).
	 * @param string $message Success message in Indonesian.
	 * @param string $note    Optional writer message for Senators.
	 * @return WP_REST_Response|WP_Error
	 */
	private static function apply_writer_editorial_action( $post_id, $action, $message, $note = '' ) {
		$post = Penalis_Rest_Serializers::get_owned_article( $post_id );

		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$note = trim( (string) $note );

		if ( ! Penalis_Editorial_Policy::is_valid_writer_note( $note ) ) {
			$error_message = sprintf(
				'Pesan untuk Senator maksimal %s karakter.',
				number_format( Penalis_Editorial_Policy::WRITER_NOTE_MAX_LENGTH, 0, ',', '.' )
			);

			return new WP_Error(
				'penalis_validation_error',
				$error_message,
				array(
					'status'       => 422,
					'field_errors' => array(
						'note' => $error_message,
					),
				)
			);
		}

		$state = Penalis_Editorial_Workflow::get_state( $post );

		if ( Penalis_Editorial_Policy::can_transition( $state, $action ) ) {
			$completeness_error = self::validate_submission_completeness( $post );

			if ( is_wp_error( $completeness_error ) ) {
				return $completeness_error;
			}
		}

		$result = Penalis_Editorial_Workflow::apply(
			$post,
			$action,
			array(
				'actor_id' => get_current_user_id(),
				'feedback' => $note,
			)
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$updated            = get_post( $post->ID );
		$payload            = Penalis_Rest_Serializers::prepare_article_review( $updated ? $updated : $post );
		$payload['message'] = $message;

		return new WP_REST_Response( $payload, 200 );
	}

	/**
	 * Verify that an article has all required editorial fields before submission.
	 *
	 * Drafts may be saved incomplete; only submitting or resubmitting for review
	 * requires title, content, featured image, a non-uncategorized category, and
	 * at least one tag.
	 *
	 * @param WP_Post $post Article post.
	 * @return true|WP_Error
	 */
	private static function validate_submission_completeness( $post ) {
		$field_errors = array();
		$missing      = array();

		$title   = trim( wp_strip_all_tags( (string) $post->post_title ) );
		$content = trim( wp_strip_all_tags( (string) $post->post_content ) );

		if ( '' === $title ) {
			$field_errors['title'] = 'Judul karya tulis wajib diisi.';
			$missing[]             = 'judul';
		}

		if ( '' === $content ) {
			$field_errors['content'] = 'Isi karya tulis wajib diisi.';
			$missing[]               = 'isi karya tulis';
		}

		$editorial = Penalis_Config::editorial();

		if ( ! empty( $editorial['require_thumbnail'] ) && (int) get_post_thumbnail_id( $post->ID ) <= 0 ) {
			$field_errors['featuredMedia'] = 'Pilih thumbnail karya tulis terlebih dahulu.';
			$missing[]                     = 'thumbnail';
		}

		$terms = wp_get_post_terms( $post->ID, array( 'category', 'post_tag' ), array( 'fields' => 'all' ) );
		if ( is_wp_error( $terms ) ) {
			$terms = array();
		}

		$valid_categories = 0;
		$tag_count        = 0;

		foreach ( $terms as $term ) {
			if ( 'category' === $term->taxonomy ) {
				$slug = strtolower( trim( (string) $term->slug ) );
				$name = strtolower( trim( (string) $term->name ) );
				if ( 'uncategorized' !== $slug && 'uncategorized' !== $name ) {
					++$valid_categories;
				}
			} elseif ( 'post_tag' === $term->taxonomy ) {
				++$tag_count;
			}
		}

		if ( ! empty( $editorial['require_category'] ) && 0 === $valid_categories ) {
			$field_errors['categories'] = 'Pilih minimal satu kategori karya tulis.';
			$missing[]                  = 'kategori';
		}

		$min_tags = (int) $editorial['min_tags'];
		if ( $min_tags > 0 && $tag_count < $min_tags ) {
			$field_errors['tags'] = 1 === $min_tags
				? 'Tambahkan minimal satu tag karya tulis.'
				: sprintf( 'Tambahkan minimal %d tag karya tulis.', $min_tags );
			$missing[]            = sprintf( 'minimal %d tag', $min_tags );
		}

		if ( empty( $field_errors ) ) {
			return true;
		}

		return new WP_Error(
			'penalis_editorial_incomplete',
			'Lengkapi ' . implode( ', ', $missing ) . ' sebelum di-submit untuk di-review.',
			array(
				'status'      => 400,
				'fieldErrors' => $field_errors,
			)
		);
	}

	/**
	 * Refuse the retired writer publish/unpublish endpoints.
	 *
	 * Publication is an administrator-only workflow action in V2. The routes
	 * stay registered so an older dashboard bundle, a bookmark or a direct
	 * request receives an explicit refusal instead of a confusing 404, and so
	 * the refusal is auditable in one place. They never touch the post.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_Error
	 */
	public static function reject_legacy_publish( $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Route callback signature.
		return new WP_Error(
			'penalis_publish_forbidden',
			'Penerbitan karya tulis dilakukan oleh Senator melalui alur review karya tulis.',
			array( 'status' => 403 )
		);
	}
}
