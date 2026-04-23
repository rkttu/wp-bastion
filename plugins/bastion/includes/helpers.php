<?php
/**
 * Helper functions — public API for Bastion.
 *
 * @package Pressento\Bastion
 * @since   0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Get supported post types for Bastion policy.
 *
 * @since 0.1.0
 *
 * @return string[] Array of post type slugs.
 */
function bastion_get_supported_post_types(): array {
	$types = array( 'post', 'page' );

	/**
	 * Filter the post types that Bastion applies policy to.
	 *
	 * @since 0.1.0
	 *
	 * @param string[] $types Post type slugs.
	 */
	return apply_filters( 'bastion/supported_post_types', $types );
}

/**
 * Get the resolved client IP for the current request.
 *
 * @since 0.1.0
 *
 * @return string Client IP address.
 */
function bastion_get_client_ip(): string {
	return \Pressento\Bastion\Ip_Resolver::resolve();
}

/**
 * Check if a post is visible to a given IP.
 *
 * @since 0.1.0
 *
 * @param int         $post_id Post ID.
 * @param string|null $ip      Visitor IP (null = auto-resolve).
 *
 * @return bool True if the post is visible.
 */
function bastion_can_view_post( int $post_id, ?string $ip = null ): bool {
	return \Pressento\Bastion\Visibility_Service::can_view_post( $post_id, $ip );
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
function bastion_get_matching_zones( ?string $ip = null ): array {
	return \Pressento\Bastion\Visibility_Service::matching_zone_slugs( $ip );
}

/**
 * Filter a list of post IDs to only those visible to the given IP.
 *
 * @since 0.1.0
 *
 * @param int[]       $post_ids Array of post IDs.
 * @param string|null $ip       Visitor IP (null = auto-resolve).
 *
 * @return int[] Visible post IDs.
 */
function bastion_filter_visible_post_ids( array $post_ids, ?string $ip = null ): array {
	return \Pressento\Bastion\Visibility_Service::filter_visible_post_ids( $post_ids, $ip );
}
