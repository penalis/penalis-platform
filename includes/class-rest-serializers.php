<?php
/**
 * Shared REST API serializers and article/media helpers.
 *
 * @package Penalis_Platform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prepares REST payloads and enforces ownership lookups for articles and media.
 */
final class Penalis_Rest_Serializers {

	/**
	 * Fetch an article owned by the current user.
	 *
	 * @param int $post_id Post ID.
	 * @return WP_Post|WP_Error
	 */
	public static function get_owned_article( $post_id ) {
		return self::get_readable_article( $post_id, false );
	}

	/**
	 * Fetch an article readable in the dashboard by the owner or (optionally) a reviewer.
	 *
	 * @param int  $post_id        Post ID.
	 * @param bool $allow_reviewer Whether reviewers (`edit_others_posts`) may access non-owned articles.
	 * @return WP_Post|WP_Error
	 */
	public static function get_readable_article( $post_id, $allow_reviewer = true ) {
		$user_id = get_current_user_id();
		$post    = get_post( (int) $post_id );

		if ( ! $post || 'post' !== $post->post_type ) {
			return new WP_Error(
				'penalis_not_found',
				'Karya tulis tidak ditemukan.',
				array( 'status' => 404 )
			);
		}

		$is_owner = (int) $post->post_author === (int) $user_id;

		if ( ! $is_owner && ( ! $allow_reviewer || ! Penalis_Editorial_Workflow::can_review( $user_id ) ) ) {
			// Return 404 rather than 403 to avoid disclosing the existence of
			// another writer's article.
			return new WP_Error(
				'penalis_not_found',
				'Karya tulis tidak ditemukan.',
				array( 'status' => 404 )
			);
		}

		return $post;
	}

	/**
	 * Prepare shared editorial state, capability flags, and timestamps for an article.
	 *
	 * @param WP_Post $post Post.
	 * @return array<string,mixed>
	 */
	public static function prepare_editorial_fields( $post ) {
		$user_id      = get_current_user_id();
		$is_owner     = (int) $post->post_author === (int) $user_id;
		$state        = Penalis_Editorial_Workflow::get_state( $post );
		$submitted_at = Penalis_Editorial_Workflow::get_submitted_at( $post );
		$reviewed_at  = Penalis_Editorial_Workflow::get_reviewed_at( $post );

		return array(
			'id'                  => (int) $post->ID,
			'status'              => (string) $post->post_status,
			'editorialState'      => $state,
			'editorialStateLabel' => Penalis_Editorial_Policy::state_label( $state ),
			'canEdit'             => Penalis_Editorial_Workflow::can_writer_edit( $post, $user_id ),
			'canSubmit'           => $is_owner && Penalis_Editorial_Policy::can_transition( $state, Penalis_Editorial_Policy::ACTION_SUBMIT ),
			'canResubmit'         => $is_owner && Penalis_Editorial_Policy::can_transition( $state, Penalis_Editorial_Policy::ACTION_RESUBMIT ),
			'feedback'            => Penalis_Editorial_Workflow::get_feedback( $post ),
			'writerNote'          => Penalis_Editorial_Workflow::get_writer_note( $post ),
			'reviewCycle'         => Penalis_Editorial_Workflow::get_review_cycle( $post ),
			'submittedAt'         => $submitted_at > 0 ? gmdate( 'Y-m-d H:i:s', $submitted_at ) : '',
			'reviewedAt'          => $reviewed_at > 0 ? gmdate( 'Y-m-d H:i:s', $reviewed_at ) : '',
		);
	}

	/**
	 * Resolve a non-zero GMT MySQL datetime for a post, falling back to the
	 * local site timestamp when WordPress stored `0000-00-00 00:00:00` (as it
	 * does for `post_date_gmt` and `post_modified_gmt` on newly created drafts).
	 *
	 * @param string $gmt_value   Stored GMT datetime column.
	 * @param string $local_value Stored site-local datetime column.
	 * @return string GMT datetime string, or empty string when both are empty/zero.
	 */
	public static function resolve_post_gmt_timestamp( $gmt_value, $local_value ) {
		$gmt_value   = trim( (string) $gmt_value );
		$local_value = trim( (string) $local_value );

		if ( '' !== $gmt_value && '0000-00-00 00:00:00' !== $gmt_value ) {
			return $gmt_value;
		}

		if ( '' !== $local_value && '0000-00-00 00:00:00' !== $local_value ) {
			if ( function_exists( 'get_gmt_from_date' ) ) {
				return (string) get_gmt_from_date( $local_value );
			}

			return $local_value;
		}

		return '';
	}

	/**
	 * Prepare a small article summary.
	 *
	 * @param WP_Post $post Post.
	 * @return array<string,mixed>
	 */
	public static function prepare_article_summary( $post ) {
		$thumbnail    = get_the_post_thumbnail_url( $post, 'thumbnail' );
		$cover_raw    = get_the_post_thumbnail_url( $post, 'large' );
		$category     = Penalis_Author_Archive::get_primary_category( (int) $post->ID );
		$date_gmt     = self::resolve_post_gmt_timestamp( $post->post_date_gmt, $post->post_date );
		$modified_gmt = self::resolve_post_gmt_timestamp( $post->post_modified_gmt, $post->post_modified );

		return array_merge(
			self::prepare_editorial_fields( $post ),
			array(
				'title'          => $post->post_title,
				'excerpt'        => Penalis_Article_Share::clean_excerpt( $post, 30 ),
				'date'           => $date_gmt,
				'modified'       => $modified_gmt,
				'publishedLabel' => 'publish' === $post->post_status && '' !== $date_gmt
					? Penalis_Datetime::format_gmt( $date_gmt, 'd/m/Y' )
					: '',
				'category'       => $category instanceof WP_Term
					? html_entity_decode( (string) $category->name, ENT_QUOTES, 'UTF-8' )
					: '',
				'link'           => 'publish' === $post->post_status ? get_permalink( $post ) : '',
				'views'          => self::get_post_views( $post ),
				'likes'          => self::get_post_likes( $post ),
				'editUrl'        => Penalis_Dashboard::dashboard_url(
					array(
						'view' => 'editor',
						'id'   => (int) $post->ID,
					)
				),
				'thumbnail'      => $thumbnail ? $thumbnail : '',
				'coverUrl'       => is_string( $cover_raw ) && '' !== $cover_raw
					? Penalis_Dashboard::ensure_same_origin_url( $cover_raw )
					: '',
			)
		);
	}

	/**
	 * Prepare the editorial review state and history payload for a single article.
	 *
	 * @param WP_Post $post Post.
	 * @return array<string,mixed>
	 */
	public static function prepare_article_review( $post ) {
		return array_merge(
			self::prepare_editorial_fields( $post ),
			array(
				'reviewHistory' => self::prepare_review_history( $post ),
			)
		);
	}

	/**
	 * Prepare bounded review history entries in reverse chronological order.
	 *
	 * @param WP_Post $post Post.
	 * @return array<int,array<string,mixed>>
	 */
	public static function prepare_review_history( $post ) {
		$history = Penalis_Editorial_Workflow::get_history( $post );
		$items   = array();

		foreach ( array_reverse( $history ) as $entry ) {
			$action     = isset( $entry['action'] ) ? (string) $entry['action'] : '';
			$actor_id   = isset( $entry['actor_id'] ) ? (int) $entry['actor_id'] : 0;
			$actor      = $actor_id > 0 ? get_userdata( $actor_id ) : null;
			$created_at = isset( $entry['created_at'] ) ? (int) $entry['created_at'] : 0;

			if ( $actor && '' !== (string) $actor->display_name ) {
				$actor_name = (string) $actor->display_name;
			} elseif ( Penalis_Editorial_Policy::is_writer_action( $action ) ) {
				$actor_name = 'Penulis';
			} else {
				$actor_name = 'Senator Penalis';
			}

			$items[] = array(
				'action'      => $action,
				'actionLabel' => Penalis_Editorial_Policy::action_label( $action ),
				'actorName'   => $actor_name,
				'createdAt'   => $created_at > 0 ? gmdate( 'Y-m-d H:i:s', $created_at ) : '',
				'reviewCycle' => isset( $entry['review_cycle'] ) ? (int) $entry['review_cycle'] : 0,
				'feedback'    => isset( $entry['feedback'] ) ? (string) $entry['feedback'] : '',
			);
		}

		return $items;
	}

	/**
	 * Prepare a media item.
	 *
	 * @param WP_Post                  $attachment Attachment post.
	 * @param array<string,mixed>|null $usage      Optional usage summary from `Penalis_Media_Usage`.
	 * @return array<string,mixed>
	 */
	public static function prepare_media( $attachment, $usage = null ) {
		$thumb = wp_get_attachment_image_src( $attachment->ID, 'thumbnail' );
		$full  = wp_get_attachment_image_src( $attachment->ID, 'full' );
		$info  = is_array( $usage ) ? $usage : Penalis_Media_Usage::empty_summary();

		return array(
			'id'                  => (int) $attachment->ID,
			'title'               => $attachment->post_title,
			'alt'                 => (string) get_post_meta( $attachment->ID, '_wp_attachment_image_alt', true ),
			'caption'             => $attachment->post_excerpt,
			'mime'                => $attachment->post_mime_type,
			'url'                 => wp_get_attachment_url( $attachment->ID ),
			'thumbnail'           => $thumb ? $thumb[0] : '',
			'full'                => $full ? $full[0] : '',
			'date'                => $attachment->post_date_gmt,
			'inUse'               => ! empty( $info['inUse'] ),
			'canDelete'           => isset( $info['canDelete'] ) ? (bool) $info['canDelete'] : empty( $info['inUse'] ),
			'usageCount'          => isset( $info['usageCount'] ) ? (int) $info['usageCount'] : 0,
			'usedIn'              => isset( $info['usedIn'] ) && is_array( $info['usedIn'] ) ? $info['usedIn'] : array(),
			'deleteBlockedReason' => isset( $info['reason'] ) ? (string) $info['reason'] : '',
		);
	}

	/**
	 * Article counts for the current user across post statuses and V2 editorial states.
	 *
	 * @param int $user_id User ID.
	 * @return array<string,int>
	 */
	public static function article_counts( $user_id ) {
		$counts = array(
			'all'               => 0,
			'publish'           => 0,
			'draft'             => 0,
			'pending'           => 0,
			'changes_requested' => 0,
			'rejected'          => 0,
			'views'             => 0,
			'likes'             => 0,
		);

		$raw_drafts = 0;

		foreach ( array( 'publish', 'draft', 'pending' ) as $status ) {
			$found = Penalis_Editorial_Workflow::count_matching_posts(
				array(
					'post_type'   => 'post',
					'post_status' => $status,
					'author'      => (int) $user_id,
				)
			);

			if ( 'draft' === $status ) {
				$raw_drafts = $found;
			} else {
				$counts[ $status ] = $found;
			}

			$counts['all'] += $found;
		}

		foreach (
			array(
				Penalis_Editorial_Policy::STATE_CHANGES_REQUESTED,
				Penalis_Editorial_Policy::STATE_REJECTED,
			) as $editorial_state
		) {
			$counts[ $editorial_state ] = Penalis_Editorial_Workflow::count_matching_posts(
				Penalis_Rest_Articles_Controller::editorial_query_args( $user_id, $editorial_state, 1, 1 )
			);
		}

		$counts['draft'] = max(
			0,
			$raw_drafts - $counts['changes_requested'] - $counts['rejected']
		);

		$counts['views'] = self::author_total_views( (int) $user_id );
		$counts['likes'] = class_exists( 'Penalis_Reactions' )
			? Penalis_Reactions::get_author_total_likes( (int) $user_id )
			: 0;

		return $counts;
	}

	/**
	 * Return the like count for a single published post.
	 *
	 * Unpublished articles always report 0 likes.
	 *
	 * @param WP_Post|int $post Post object or ID.
	 * @return int
	 */
	public static function get_post_likes( $post ) {
		$post_obj = $post instanceof WP_Post ? $post : get_post( (int) $post );
		if ( ! $post_obj || 'publish' !== $post_obj->post_status || ! class_exists( 'Penalis_Reactions' ) ) {
			return 0;
		}

		return Penalis_Reactions::get_like_count( (int) $post_obj->ID );
	}

	/**
	 * Return the lifetime view count for a single published post.
	 *
	 * Unpublished articles always report 0 views.
	 *
	 * @param WP_Post|int $post Post or post ID.
	 * @return int
	 */
	public static function get_post_views( $post ) {
		$post_obj = $post instanceof WP_Post ? $post : get_post( (int) $post );

		if ( ! $post_obj || (int) $post_obj->ID <= 0 || 'publish' !== $post_obj->post_status ) {
			return 0;
		}

		if ( class_exists( 'Penalis_Views' ) ) {
			return Penalis_Views::get_views( (int) $post_obj->ID );
		}

		if ( function_exists( 'pvc_get_post_views' ) ) {
			return max( 0, (int) pvc_get_post_views( (int) $post_obj->ID ) );
		}

		return 0;
	}

	/**
	 * Return the total lifetime views across all published posts owned by a user.
	 *
	 * @param int $user_id User ID.
	 * @return int
	 */
	public static function author_total_views( $user_id ) {
		$user_id = (int) $user_id;

		if ( $user_id <= 0 ) {
			return 0;
		}

		if ( class_exists( 'Penalis_Views' ) ) {
			return Penalis_Views::get_author_total_views( $user_id );
		}

		return 0;
	}
}
