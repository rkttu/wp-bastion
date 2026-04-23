<?php
/**
 * Visibility Service — single entry point for post visibility decisions.
 *
 * @package Pressento\Bastion
 * @since   0.1.0
 */

namespace Pressento\Bastion;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Determines whether a given post is visible to a visitor IP.
 *
 * The decision tree has exactly three branches:
 * 1. External public flag set → visible.
 * 2. Post has zone assignments → visible if IP matches any assigned zone.
 * 3. No zone assignments → visible if IP matches any defined zone.
 *
 * If no zones are defined at all, branch 3 yields false (fail-closed).
 *
 * @since 0.1.0
 */
final class Visibility_Service {

	/**
	 * Determine if a post is visible to a visitor.
	 *
	 * @since 0.1.0
	 *
	 * @param int         $post_id Post ID.
	 * @param string|null $ip      Visitor IP (null = auto-resolve).
	 *
	 * @return bool True if the post should be visible.
	 */
	public static function can_view_post( int $post_id, ?string $ip = null ): bool {
		if ( null === $ip ) {
			$ip = Ip_Resolver::resolve();
		}

		// Capability bypass: users who can edit the post always see it.
		if ( is_user_logged_in() && current_user_can( 'edit_post', $post_id ) ) {
			return true;
		}

		// Branch 1: External public flag.
		$external = get_post_meta( $post_id, '_bastion_external_public', true );
		if ( '1' === $external ) {
			$result = true;

			/** @var bool $result */
			return apply_filters( 'bastion/can_view_post', $result, $post_id, $ip );
		}

		// Branch 2: Post has specific zone assignments.
		$post_zones = wp_get_object_terms( $post_id, 'bastion_zone', array( 'fields' => 'slugs' ) );
		if ( is_wp_error( $post_zones ) ) {
			$post_zones = array();
		}

		if ( ! empty( $post_zones ) ) {
			$result = self::ip_matches_zones( $ip, $post_zones );

			if ( ! $result ) {
				/**
				 * Fires when a post is blocked by policy.
				 *
				 * @since 0.1.0
				 *
				 * @param int    $post_id Post ID.
				 * @param string $ip      Visitor IP.
				 */
				do_action( 'bastion/post_blocked', $post_id, $ip );
			}

			/** @var bool $result */
			return apply_filters( 'bastion/can_view_post', $result, $post_id, $ip );
		}

		// Branch 3: No zone assignments — match against all defined zones.
		$all_zones = Zone_Repository::get_all_zones();
		if ( empty( $all_zones ) ) {
			// No zones defined at all → fail-closed.
			do_action( 'bastion/post_blocked', $post_id, $ip );

			/** @var bool $result */
			return apply_filters( 'bastion/can_view_post', false, $post_id, $ip );
		}

		$all_slugs = wp_list_pluck( $all_zones, 'slug' );
		$result    = self::ip_matches_zones( $ip, $all_slugs );

		if ( ! $result ) {
			do_action( 'bastion/post_blocked', $post_id, $ip );
		}

		/** @var bool $result */
		return apply_filters( 'bastion/can_view_post', $result, $post_id, $ip );
	}

	/**
	 * Get zone slugs that match a given IP address.
	 *
	 * @since 0.1.0
	 *
	 * @param string|null $ip Visitor IP (null = auto-resolve).
	 *
	 * @return string[] Matching zone slugs.
	 */
	public static function matching_zone_slugs( ?string $ip = null ): array {
		if ( null === $ip ) {
			$ip = Ip_Resolver::resolve();
		}

		return Zone_Repository::get_matching_zone_slugs( $ip );
	}

	/**
	 * Filter a list of post IDs to only those visible to the given IP.
	 *
	 * @since 0.1.0
	 *
	 * @param int[]       $post_ids Array of post IDs.
	 * @param string|null $ip       Visitor IP (null = auto-resolve).
	 *
	 * @return int[] Filtered array of visible post IDs.
	 */
	public static function filter_visible_post_ids( array $post_ids, ?string $ip = null ): array {
		if ( null === $ip ) {
			$ip = Ip_Resolver::resolve();
		}

		return array_values(
			array_filter(
				$post_ids,
				fn( int $id ) => self::can_view_post( $id, $ip )
			)
		);
	}

	/**
	 * Check if an IP matches any of the given zone slugs.
	 *
	 * @since 0.1.0
	 *
	 * @param string   $ip    IP address.
	 * @param string[] $slugs Zone slugs to check against.
	 *
	 * @return bool True if IP matches at least one zone.
	 */
	private static function ip_matches_zones( string $ip, array $slugs ): bool {
		foreach ( $slugs as $slug ) {
			$cidrs = Zone_Repository::get_zone_cidrs( $slug );
			if ( Cidr_Matcher::matches_any( $ip, $cidrs ) ) {
				return true;
			}
		}
		return false;
	}
}
