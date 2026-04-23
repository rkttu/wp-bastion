<?php
/**
 * Query Filter — filters post listings across all surfaces.
 *
 * @package Pressento\Bastion
 * @since   0.1.0
 */

namespace Pressento\Bastion;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Injects post__not_in into queries to hide restricted posts from listings,
 * feeds, sitemaps, REST collections, and the Query Loop block.
 *
 * @since 0.1.0
 */
final class Query_Filter {

	/**
	 * Wire up hooks.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'pre_get_posts', array( __CLASS__, 'filter_main_query' ), 99 );
		add_filter( 'wp_sitemaps_posts_query_args', array( __CLASS__, 'filter_sitemap_query' ), 10, 2 );
		add_filter( 'query_loop_block_query_vars', array( __CLASS__, 'filter_query_loop_block' ) );

		// REST API collection filtering.
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest_filters' ) );
	}

	/**
	 * Filter pre_get_posts for main queries, feeds, archives, search.
	 *
	 * @since 0.1.0
	 *
	 * @param \WP_Query $query The query object.
	 *
	 * @return void
	 */
	public static function filter_main_query( \WP_Query $query ): void {
		if ( is_admin() ) {
			return;
		}

		// Skip singular — handled by SingularGuard.
		if ( $query->is_singular() ) {
			return;
		}

		// Skip if the query's post type is not supported.
		if ( ! self::query_targets_supported_type( $query ) ) {
			return;
		}

		// Capability bypass for logged-in users with edit_posts.
		if ( is_user_logged_in() && current_user_can( 'edit_posts' ) ) {
			return;
		}

		$excluded = self::get_excluded_post_ids( $query );
		if ( empty( $excluded ) ) {
			return;
		}

		$existing = $query->get( 'post__not_in' );
		if ( ! is_array( $existing ) ) {
			$existing = array();
		}

		$query->set( 'post__not_in', array_merge( $existing, $excluded ) );
	}

	/**
	 * Filter sitemap query args.
	 *
	 * @since 0.1.0
	 *
	 * @param array<string, mixed> $args      Query args.
	 * @param string               $post_type Post type.
	 *
	 * @return array<string, mixed> Filtered args.
	 */
	public static function filter_sitemap_query( array $args, string $post_type ): array {
		$supported = bastion_get_supported_post_types();
		if ( ! in_array( $post_type, $supported, true ) ) {
			return $args;
		}

		$excluded = self::compute_excluded_ids( $post_type );
		if ( ! empty( $excluded ) ) {
			if ( ! isset( $args['post__not_in'] ) || ! is_array( $args['post__not_in'] ) ) {
				$args['post__not_in'] = array();
			}
			$args['post__not_in'] = array_merge( $args['post__not_in'], $excluded );
		}

		return $args;
	}

	/**
	 * Filter Query Loop block query vars.
	 *
	 * @since 0.1.0
	 *
	 * @param array<string, mixed> $query_vars Block query vars.
	 *
	 * @return array<string, mixed> Filtered query vars.
	 */
	public static function filter_query_loop_block( array $query_vars ): array {
		if ( is_user_logged_in() && current_user_can( 'edit_posts' ) ) {
			return $query_vars;
		}

		$post_type = $query_vars['post_type'] ?? 'post';
		$supported = bastion_get_supported_post_types();

		if ( is_array( $post_type ) ) {
			$intersect = array_intersect( $post_type, $supported );
			if ( empty( $intersect ) ) {
				return $query_vars;
			}
		} elseif ( ! in_array( $post_type, $supported, true ) ) {
			return $query_vars;
		}

		$pt        = is_array( $post_type ) ? $post_type[0] : $post_type;
		$excluded  = self::compute_excluded_ids( $pt );

		if ( ! empty( $excluded ) ) {
			if ( ! isset( $query_vars['post__not_in'] ) || ! is_array( $query_vars['post__not_in'] ) ) {
				$query_vars['post__not_in'] = array();
			}
			$query_vars['post__not_in'] = array_merge( $query_vars['post__not_in'], $excluded );
		}

		return $query_vars;
	}

	/**
	 * Register REST API filters for supported post types.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function register_rest_filters(): void {
		$supported = bastion_get_supported_post_types();
		foreach ( $supported as $post_type ) {
			add_filter( "rest_{$post_type}_query", array( __CLASS__, 'filter_rest_collection' ), 10, 2 );
			add_filter( "rest_prepare_{$post_type}", array( __CLASS__, 'filter_rest_single' ), 10, 3 );
		}
	}

	/**
	 * Filter REST collection queries.
	 *
	 * @since 0.1.0
	 *
	 * @param array<string, mixed> $args    Query args.
	 * @param \WP_REST_Request     $request REST request.
	 *
	 * @return array<string, mixed> Filtered args.
	 */
	public static function filter_rest_collection( array $args, \WP_REST_Request $request ): array {
		// Skip if user has edit capability.
		if ( current_user_can( 'edit_posts' ) ) {
			return $args;
		}

		$post_type = $args['post_type'] ?? 'post';
		$excluded  = self::compute_excluded_ids( is_array( $post_type ) ? $post_type[0] : $post_type );

		if ( ! empty( $excluded ) ) {
			if ( ! isset( $args['post__not_in'] ) || ! is_array( $args['post__not_in'] ) ) {
				$args['post__not_in'] = array();
			}
			$args['post__not_in'] = array_merge( $args['post__not_in'], $excluded );
		}

		return $args;
	}

	/**
	 * Filter a single REST response — return WP_Error if post is not visible.
	 *
	 * @since 0.1.0
	 *
	 * @param \WP_REST_Response $response Response object.
	 * @param \WP_Post         $post     Post object.
	 * @param \WP_REST_Request $request  Request object.
	 *
	 * @return \WP_REST_Response|\WP_Error Filtered response.
	 */
	public static function filter_rest_single( \WP_REST_Response $response, \WP_Post $post, \WP_REST_Request $request ) {
		// Skip if user has edit capability.
		if ( current_user_can( 'edit_post', $post->ID ) ) {
			return $response;
		}

		$supported = bastion_get_supported_post_types();
		if ( ! in_array( $post->post_type, $supported, true ) ) {
			return $response;
		}

		if ( ! Visibility_Service::can_view_post( $post->ID ) ) {
			return new \WP_Error(
				'rest_post_not_found',
				__( 'Post not found.', 'bastion' ),
				array( 'status' => 404 )
			);
		}

		return $response;
	}

	/**
	 * Determine if a WP_Query targets supported post types.
	 *
	 * @since 0.1.0
	 *
	 * @param \WP_Query $query Query object.
	 *
	 * @return bool
	 */
	private static function query_targets_supported_type( \WP_Query $query ): bool {
		$supported  = bastion_get_supported_post_types();
		$post_type  = $query->get( 'post_type' );

		if ( empty( $post_type ) || 'any' === $post_type ) {
			// Default queries typically target 'post'.
			return in_array( 'post', $supported, true );
		}

		if ( is_array( $post_type ) ) {
			return ! empty( array_intersect( $post_type, $supported ) );
		}

		return in_array( $post_type, $supported, true );
	}

	/**
	 * Get post IDs that should be excluded from a query.
	 *
	 * @since 0.1.0
	 *
	 * @param \WP_Query $query The query object.
	 *
	 * @return int[] Post IDs to exclude.
	 */
	private static function get_excluded_post_ids( \WP_Query $query ): array {
		$post_type = $query->get( 'post_type' );
		if ( empty( $post_type ) || 'any' === $post_type ) {
			$post_type = 'post';
		}
		if ( is_array( $post_type ) ) {
			$post_type = $post_type[0];
		}

		return self::compute_excluded_ids( $post_type );
	}

	/**
	 * Compute excluded post IDs for a given post type.
	 *
	 * @since 0.1.0
	 *
	 * @param string $post_type Post type slug.
	 *
	 * @return int[] Post IDs that should be hidden.
	 */
	private static function compute_excluded_ids( string $post_type ): array {
		$ip = Ip_Resolver::resolve();

		$all_posts = get_posts( array(
			'post_type'      => $post_type,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		) );

		$excluded = array();
		foreach ( $all_posts as $post_id ) {
			if ( ! Visibility_Service::can_view_post( $post_id, $ip ) ) {
				$excluded[] = $post_id;
			}
		}

		return $excluded;
	}
}
