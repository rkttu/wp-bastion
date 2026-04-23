<?php
/**
 * Tests for Meta_Box class.
 *
 * @package Pressento\Bastion\Tests
 */

use Pressento\Bastion\Zone_Repository;

class Test_Meta_Box extends WP_UnitTestCase {

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();
		\Pressento\Bastion\Zone_Taxonomy::register_taxonomy();
		Zone_Repository::flush_cache();
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		Zone_Repository::flush_cache();
		wp_set_current_user( 0 );
		parent::tearDown();
	}

	/**
	 * External public meta is registered and retrievable.
	 */
	public function test_external_public_meta_registered(): void {
		\Pressento\Bastion\Zone_Taxonomy::register_post_meta();

		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, '_bastion_external_public', '1' );

		$this->assertSame( '1', get_post_meta( $post_id, '_bastion_external_public', true ) );
	}

	/**
	 * External public meta deletion sets empty.
	 */
	public function test_external_public_meta_delete(): void {
		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, '_bastion_external_public', '1' );
		delete_post_meta( $post_id, '_bastion_external_public' );

		$this->assertSame( '', get_post_meta( $post_id, '_bastion_external_public', true ) );
	}

	/**
	 * Zone assignment via taxonomy terms works.
	 */
	public function test_zone_assignment(): void {
		$zone = wp_insert_term( 'TestZone', 'bastion_zone', array( 'slug' => 'test-zone' ) );
		$this->assertNotWPError( $zone );

		$post_id = self::factory()->post->create();
		wp_set_object_terms( $post_id, array( $zone['term_id'] ), 'bastion_zone' );

		$assigned = wp_get_object_terms( $post_id, 'bastion_zone', array( 'fields' => 'slugs' ) );
		$this->assertContains( 'test-zone', $assigned );
	}

	/**
	 * Clearing zone assignment.
	 */
	public function test_clear_zone_assignment(): void {
		$zone = wp_insert_term( 'TestZone2', 'bastion_zone', array( 'slug' => 'test-zone-2' ) );
		$post_id = self::factory()->post->create();

		wp_set_object_terms( $post_id, array( $zone['term_id'] ), 'bastion_zone' );
		wp_set_object_terms( $post_id, array(), 'bastion_zone' );

		$assigned = wp_get_object_terms( $post_id, 'bastion_zone', array( 'fields' => 'slugs' ) );
		$this->assertEmpty( $assigned );
	}
}
