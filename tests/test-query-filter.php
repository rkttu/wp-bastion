<?php
/**
 * Tests for Query_Filter class.
 *
 * @package Pressento\Bastion\Tests
 */

use Pressento\Bastion\Query_Filter;
use Pressento\Bastion\Zone_Repository;

class Test_Query_Filter extends WP_UnitTestCase {

	/**
	 * Zone term IDs.
	 *
	 * @var array<string, int>
	 */
	private array $zone_ids = array();

	/**
	 * Set up: register taxonomy, create zones, set REMOTE_ADDR.
	 */
	public function setUp(): void {
		parent::setUp();

		\Pressento\Bastion\Zone_Taxonomy::register_taxonomy();

		$zone = wp_insert_term( 'Internal', 'bastion_zone', array( 'slug' => 'internal' ) );
		if ( ! is_wp_error( $zone ) ) {
			$this->zone_ids['internal'] = $zone['term_id'];
			update_term_meta( $zone['term_id'], 'bastion_zone_cidrs', '10.0.0.0/8' );
		}

		Zone_Repository::flush_cache();

		// Default: external visitor.
		$_SERVER['REMOTE_ADDR'] = '203.0.113.1';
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
	 * Blocked posts are excluded from main query.
	 */
	public function test_blocked_posts_excluded_from_query(): void {
		$visible_post = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		update_post_meta( $visible_post, '_bastion_external_public', '1' );

		$hidden_post = self::factory()->post->create( array( 'post_status' => 'publish' ) );

		$query = new WP_Query( array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		) );

		// Apply the filter manually since this isn't a main query in context.
		Query_Filter::filter_main_query( $query );

		$not_in = $query->get( 'post__not_in' );
		$this->assertContains( $hidden_post, $not_in );
		$this->assertNotContains( $visible_post, $not_in );
	}

	/**
	 * Editors bypass the query filter.
	 */
	public function test_editors_bypass_query_filter(): void {
		$hidden_post = self::factory()->post->create( array( 'post_status' => 'publish' ) );

		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $user_id );

		$query = new WP_Query( array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		) );

		Query_Filter::filter_main_query( $query );

		$not_in = $query->get( 'post__not_in' );
		$this->assertEmpty( $not_in );
	}

	/**
	 * Sitemap query args are filtered.
	 */
	public function test_sitemap_filter(): void {
		$hidden_post = self::factory()->post->create( array( 'post_status' => 'publish' ) );

		$args = Query_Filter::filter_sitemap_query(
			array( 'post_type' => 'post' ),
			'post'
		);

		$this->assertArrayHasKey( 'post__not_in', $args );
		$this->assertContains( $hidden_post, $args['post__not_in'] );
	}

	/**
	 * Query Loop block filter works.
	 */
	public function test_query_loop_block_filter(): void {
		$hidden_post = self::factory()->post->create( array( 'post_status' => 'publish' ) );

		$vars = Query_Filter::filter_query_loop_block( array( 'post_type' => 'post' ) );

		$this->assertArrayHasKey( 'post__not_in', $vars );
		$this->assertContains( $hidden_post, $vars['post__not_in'] );
	}

	/**
	 * Non-supported post types are not filtered.
	 */
	public function test_non_supported_post_type_not_filtered(): void {
		register_post_type( 'custom_type', array( 'public' => true ) );
		$post = self::factory()->post->create( array(
			'post_type'   => 'custom_type',
			'post_status' => 'publish',
		) );

		$query = new WP_Query( array(
			'post_type' => 'custom_type',
		) );

		Query_Filter::filter_main_query( $query );

		$not_in = $query->get( 'post__not_in' );
		$this->assertEmpty( $not_in );
	}
}
