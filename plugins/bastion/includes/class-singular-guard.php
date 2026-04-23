<?php
/**
 * Singular Guard — blocks individual post views with 404.
 *
 * @package Pressento\Bastion
 * @since   0.1.0
 */

namespace Pressento\Bastion;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hooks into template_redirect to issue a 404 for restricted singular posts.
 *
 * Returns 404 (not 403) to conceal the existence of restricted content.
 *
 * @since 0.1.0
 */
final class Singular_Guard {

	/**
	 * Wire up hooks.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'template_redirect', array( __CLASS__, 'guard' ) );
	}

	/**
	 * Check singular post visibility and trigger 404 if restricted.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function guard(): void {
		if ( is_admin() ) {
			return;
		}

		if ( ! is_singular() ) {
			return;
		}

		$post = get_queried_object();
		if ( ! $post instanceof \WP_Post ) {
			return;
		}

		$supported = bastion_get_supported_post_types();
		if ( ! in_array( $post->post_type, $supported, true ) ) {
			return;
		}

		if ( Visibility_Service::can_view_post( $post->ID ) ) {
			return;
		}

		// Trigger 404.
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();

		// Attempt to load the theme's 404 template.
		$template = get_404_template();
		if ( $template ) {
			include $template;
			exit;
		}

		// Bare fallback if no 404 template exists.
		exit;
	}
}
