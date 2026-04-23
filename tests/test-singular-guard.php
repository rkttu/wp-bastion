<?php
/**
 * Tests for Singular_Guard class.
 *
 * @package Pressento\Bastion\Tests
 */

use Pressento\Bastion\Zone_Repository;

class Test_Singular_Guard extends WP_UnitTestCase {

	/**
	 * Set up: register taxonomy and create a zone.
	 */
	public function setUp(): void {
		parent::setUp();

		\Pressento\Bastion\Zone_Taxonomy::register_taxonomy();

		$zone = wp_insert_term( 'Internal', 'bastion_zone', array( 'slug' => 'internal' ) );
		if ( ! is_wp_error( $zone ) ) {
			update_term_meta( $zone['term_id'], 'bastion_zone_cidrs', '10.0.0.0/8' );
		}

		Zone_Repository::flush_cache();
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		unset( $_SERVER['REMOTE_ADDR'] );
		Zone_Repository::flush_cache();
		wp_set_current_user( 0 );
		parent::tearDown();
	}

	/**
	 * Verify SingularGuard calls Visibility_Service for singular posts.
	 *
	 * Note: Full template_redirect testing is hard in unit tests.
	 * We verify the visibility logic that SingularGuard depends on.
	 */
	public function test_singular_blocked_post_not_visible(): void {
		$post_id = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$_SERVER['REMOTE_ADDR'] = '203.0.113.1';

		$this->assertFalse(
			\Pressento\Bastion\Visibility_Service::can_view_post( $post_id, '203.0.113.1' )
		);
	}

	/**
	 * Internal IP can view.
	 */
	public function test_singular_internal_ip_can_view(): void {
		$post_id = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$_SERVER['REMOTE_ADDR'] = '10.0.0.1';

		$this->assertTrue(
			\Pressento\Bastion\Visibility_Service::can_view_post( $post_id, '10.0.0.1' )
		);
	}

	/**
	 * External public post is visible even from outside.
	 */
	public function test_singular_external_public_visible(): void {
		$post_id = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		update_post_meta( $post_id, '_bastion_external_public', '1' );
		$_SERVER['REMOTE_ADDR'] = '203.0.113.1';

		$this->assertTrue(
			\Pressento\Bastion\Visibility_Service::can_view_post( $post_id, '203.0.113.1' )
		);
	}

	/**
	 * Editor can view blocked post.
	 */
	public function test_singular_editor_can_view(): void {
		$post_id = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $user_id );

		$_SERVER['REMOTE_ADDR'] = '203.0.113.1';

		$this->assertTrue(
			\Pressento\Bastion\Visibility_Service::can_view_post( $post_id, '203.0.113.1' )
		);
	}
}
