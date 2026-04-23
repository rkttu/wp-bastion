<?php
/**
 * Tests for Visibility_Service — covers the §4 visibility matrix (all 9 rows).
 *
 * @package Pressento\Bastion\Tests
 */

use Pressento\Bastion\Visibility_Service;
use Pressento\Bastion\Zone_Repository;

class Test_Visibility_Service extends WP_UnitTestCase {

	/**
	 * Zone term IDs created in setUp.
	 *
	 * @var array<string, int>
	 */
	private array $zone_ids = array();

	/**
	 * Set up: register taxonomy and create test zones.
	 */
	public function setUp(): void {
		parent::setUp();

		// Ensure taxonomy is registered.
		\Pressento\Bastion\Zone_Taxonomy::register_taxonomy();

		// Create test zones.
		$seoul = wp_insert_term( 'Seoul HQ', 'bastion_zone', array( 'slug' => 'seoul-hq' ) );
		if ( ! is_wp_error( $seoul ) ) {
			$this->zone_ids['seoul-hq'] = $seoul['term_id'];
			update_term_meta( $seoul['term_id'], 'bastion_zone_cidrs', '10.10.0.0/16' );
		}

		$busan = wp_insert_term( 'Busan Office', 'bastion_zone', array( 'slug' => 'busan-office' ) );
		if ( ! is_wp_error( $busan ) ) {
			$this->zone_ids['busan-office'] = $busan['term_id'];
			update_term_meta( $busan['term_id'], 'bastion_zone_cidrs', '10.20.0.0/16' );
		}

		Zone_Repository::flush_cache();
	}

	/**
	 * Tear down: clean up.
	 */
	public function tearDown(): void {
		remove_all_filters( 'bastion/can_view_post' );
		Zone_Repository::flush_cache();
		parent::tearDown();
	}

	/**
	 * Row 1: No external, no zone assignment, IP matches a zone → Visible.
	 */
	public function test_row1_no_external_no_zone_ip_matches(): void {
		$post_id = self::factory()->post->create();
		// IP 10.10.1.1 matches seoul-hq (10.10.0.0/16).
		$this->assertTrue( Visibility_Service::can_view_post( $post_id, '10.10.1.1' ) );
	}

	/**
	 * Row 2: No external, no zone assignment, IP matches no zone → 404.
	 */
	public function test_row2_no_external_no_zone_ip_no_match(): void {
		$post_id = self::factory()->post->create();
		// IP 203.0.113.1 matches no zone.
		$this->assertFalse( Visibility_Service::can_view_post( $post_id, '203.0.113.1' ) );
	}

	/**
	 * Row 3: No external, no zone assignment, zero defined zones → 404 (fail-closed).
	 */
	public function test_row3_no_zones_defined_fail_closed(): void {
		// Delete all zones.
		foreach ( $this->zone_ids as $term_id ) {
			wp_delete_term( $term_id, 'bastion_zone' );
		}
		Zone_Repository::flush_cache();

		$post_id = self::factory()->post->create();
		$this->assertFalse( Visibility_Service::can_view_post( $post_id, '10.10.1.1' ) );
	}

	/**
	 * Row 4: No external, assigned to seoul-hq, IP matches seoul-hq → Visible.
	 */
	public function test_row4_assigned_zone_matches(): void {
		$post_id = self::factory()->post->create();
		wp_set_object_terms( $post_id, array( $this->zone_ids['seoul-hq'] ), 'bastion_zone' );

		$this->assertTrue( Visibility_Service::can_view_post( $post_id, '10.10.1.1' ) );
	}

	/**
	 * Row 5: No external, assigned to seoul-hq, IP matches busan-office → 404.
	 */
	public function test_row5_assigned_zone_different_ip(): void {
		$post_id = self::factory()->post->create();
		wp_set_object_terms( $post_id, array( $this->zone_ids['seoul-hq'] ), 'bastion_zone' );

		$this->assertFalse( Visibility_Service::can_view_post( $post_id, '10.20.1.1' ) );
	}

	/**
	 * Row 6: No external, assigned to seoul-hq + busan-office, IP matches busan → Visible.
	 */
	public function test_row6_multiple_zones_one_matches(): void {
		$post_id = self::factory()->post->create();
		wp_set_object_terms(
			$post_id,
			array( $this->zone_ids['seoul-hq'], $this->zone_ids['busan-office'] ),
			'bastion_zone'
		);

		$this->assertTrue( Visibility_Service::can_view_post( $post_id, '10.20.1.1' ) );
	}

	/**
	 * Row 7: External public, no zone assignment, external IP → Visible.
	 */
	public function test_row7_external_public_no_zones(): void {
		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, '_bastion_external_public', '1' );

		$this->assertTrue( Visibility_Service::can_view_post( $post_id, '203.0.113.1' ) );
	}

	/**
	 * Row 8: External public, assigned to seoul-hq, external IP → Visible.
	 */
	public function test_row8_external_public_with_zone(): void {
		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, '_bastion_external_public', '1' );
		wp_set_object_terms( $post_id, array( $this->zone_ids['seoul-hq'] ), 'bastion_zone' );

		$this->assertTrue( Visibility_Service::can_view_post( $post_id, '203.0.113.1' ) );
	}

	/**
	 * Row 9: No external, no zone, external IP, logged-in editor → Visible (capability bypass).
	 */
	public function test_row9_editor_capability_bypass(): void {
		$post_id = self::factory()->post->create();
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );

		wp_set_current_user( $user_id );

		// External IP that normally would be blocked.
		$this->assertTrue( Visibility_Service::can_view_post( $post_id, '203.0.113.1' ) );

		wp_set_current_user( 0 );
	}

	/**
	 * matching_zone_slugs returns correct slugs.
	 */
	public function test_matching_zone_slugs(): void {
		$slugs = Visibility_Service::matching_zone_slugs( '10.10.1.1' );
		$this->assertContains( 'seoul-hq', $slugs );
		$this->assertNotContains( 'busan-office', $slugs );
	}

	/**
	 * filter_visible_post_ids filters correctly.
	 */
	public function test_filter_visible_post_ids(): void {
		$visible_post = self::factory()->post->create();
		update_post_meta( $visible_post, '_bastion_external_public', '1' );

		$hidden_post = self::factory()->post->create();

		$result = Visibility_Service::filter_visible_post_ids(
			array( $visible_post, $hidden_post ),
			'203.0.113.1'
		);

		$this->assertContains( $visible_post, $result );
		$this->assertNotContains( $hidden_post, $result );
	}

	/**
	 * bastion/post_blocked action fires when a post is blocked.
	 */
	public function test_post_blocked_action_fires(): void {
		$post_id = self::factory()->post->create();
		$fired   = false;

		add_action( 'bastion/post_blocked', function ( $blocked_id ) use ( $post_id, &$fired ) {
			if ( $blocked_id === $post_id ) {
				$fired = true;
			}
		}, 10, 1 );

		Visibility_Service::can_view_post( $post_id, '203.0.113.1' );
		$this->assertTrue( $fired, 'bastion/post_blocked action should have fired.' );
	}

	/**
	 * bastion/can_view_post filter can override.
	 */
	public function test_can_view_post_filter_override(): void {
		$post_id = self::factory()->post->create();

		add_filter( 'bastion/can_view_post', '__return_true' );

		$this->assertTrue( Visibility_Service::can_view_post( $post_id, '203.0.113.1' ) );
	}
}
