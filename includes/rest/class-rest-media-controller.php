<?php
/**
 * REST API controller for writer media library and tag creation endpoints.
 *
 * @package Penalis_Platform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and handles media and tag REST endpoints.
 */
final class Penalis_Rest_Media_Controller {

	/**
	 * Register media and tag routes.
	 *
	 * @param string $route_namespace REST API namespace.
	 * @return void
	 */
	public static function register_routes( $route_namespace ) {
		register_rest_route(
			$route_namespace,
			'/media',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'list_media' ),
				'permission_callback' => array( 'Penalis_Rest_Api', 'require_active_writer' ),
			)
		);

		register_rest_route(
			$route_namespace,
			'/media/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( __CLASS__, 'delete_media' ),
				'permission_callback' => array( 'Penalis_Rest_Api', 'require_active_writer' ),
			)
		);

		register_rest_route(
			$route_namespace,
			'/tags',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'create_tag' ),
				'permission_callback' => array( 'Penalis_Rest_Api', 'require_active_writer' ),
			)
		);
	}

	/**
	 * List the current writer's media.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function list_media( $request ) {
		$user_id  = get_current_user_id();
		$page     = max( 1, (int) $request->get_param( 'page' ) );
		$per_page = (int) $request->get_param( 'per_page' );
		$per_page = $per_page > 0 ? min( 50, $per_page ) : 20;

		$query = new WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'author'         => $user_id,
				'posts_per_page' => $per_page,
				'paged'          => $page,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);

		$attachment_ids = array();
		foreach ( $query->posts as $attachment ) {
			$attachment_ids[] = (int) $attachment->ID;
		}

		$usage_map = Penalis_Media_Usage::summarize_for_user( $attachment_ids, $user_id );

		$items = array();
		foreach ( $query->posts as $attachment ) {
			$att_id  = (int) $attachment->ID;
			$usage   = isset( $usage_map[ $att_id ] ) ? $usage_map[ $att_id ] : Penalis_Media_Usage::empty_summary();
			$items[] = Penalis_Rest_Serializers::prepare_media( $attachment, $usage );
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
	 * Permanently delete an unused attachment owned by the current writer.
	 *
	 * Refuses with `409 penalis_media_in_use` when the attachment is referenced
	 * by any active article (published, pending, or draft) or avatar.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_media( $request ) {
		$user_id = get_current_user_id();

		if ( ! Penalis_Rate_Limiter::guard_and_register( 'media_delete', (string) $user_id ) ) {
			return new WP_Error(
				'penalis_rate_limited',
				'Terlalu banyak permintaan menghapus media. Silakan coba lagi nanti.',
				array( 'status' => 429 )
			);
		}

		$attachment_id = (int) $request->get_param( 'id' );
		$attachment    = $attachment_id > 0 ? get_post( $attachment_id ) : null;

		if ( ! $attachment || 'attachment' !== $attachment->post_type || (int) $attachment->post_author !== $user_id ) {
			return new WP_Error(
				'penalis_not_found',
				'Gambar tidak ditemukan.',
				array( 'status' => 404 )
			);
		}

		$usage = Penalis_Media_Usage::inspect( $attachment_id, $user_id );
		if ( $usage['inUse'] ) {
			return new WP_Error(
				'penalis_media_in_use',
				$usage['reason'],
				array(
					'status' => 409,
					'usedIn' => $usage['usedIn'],
				)
			);
		}

		$deleted = wp_delete_attachment( $attachment_id, true );
		if ( false === $deleted || null === $deleted ) {
			return new WP_Error(
				'penalis_media_delete_failed',
				'Gambar tidak dapat dihapus. Silakan coba lagi.',
				array( 'status' => 500 )
			);
		}

		return new WP_REST_Response(
			array(
				'deleted' => true,
				'id'      => $attachment_id,
				'message' => 'Gambar telah dihapus.',
			),
			200
		);
	}

	/**
	 * Create (or reuse) a tag for the current writer.
	 *
	 * Writers do not have manage_categories. This narrow endpoint allows
	 * creating a tag by name while preventing taxonomy administration.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_tag( $request ) {
		$user_id = get_current_user_id();

		if ( ! Penalis_Rate_Limiter::guard( 'tag_create', (string) $user_id ) ) {
			return new WP_Error(
				'penalis_rate_limited',
				'Terlalu banyak tag dibuat. Silakan coba lagi nanti.',
				array( 'status' => 429 )
			);
		}

		$name        = sanitize_text_field( (string) $request->get_param( 'name' ) );
		$name        = trim( $name );
		$name_length = function_exists( 'mb_strlen' ) ? mb_strlen( $name, 'UTF-8' ) : strlen( $name );

		if ( '' === $name || $name_length > 50 ) {
			return new WP_Error(
				'penalis_tag_invalid',
				'Berikan nama tag maksimal 50 karakter.',
				array( 'status' => 400 )
			);
		}

		Penalis_Rate_Limiter::register( 'tag_create', (string) $user_id );

		$existing = get_term_by( 'name', $name, 'post_tag' );
		if ( $existing instanceof WP_Term ) {
			return new WP_REST_Response(
				array(
					'id'   => (int) $existing->term_id,
					'name' => $existing->name,
				),
				200
			);
		}

		$term = wp_insert_term( $name, 'post_tag' );

		if ( is_wp_error( $term ) ) {
			return new WP_Error(
				'penalis_tag_failed',
				'Tag tidak dapat dibuat.',
				array( 'status' => 400 )
			);
		}

		$created = get_term( (int) $term['term_id'], 'post_tag' );

		return new WP_REST_Response(
			array(
				'id'   => (int) $term['term_id'],
				'name' => $created instanceof WP_Term ? $created->name : $name,
			),
			201
		);
	}
}
