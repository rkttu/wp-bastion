<?php
/**
 * Tests for activation and plugin loading.
 *
 * @package Pressento\Bastion\Tests
 */

class Test_Activation extends WP_UnitTestCase {

	/**
	 * Verify the plugin is loaded and constants are defined.
	 */
	public function test_plugin_is_loaded(): void {
		$this->assertTrue( defined( 'BASTION_VERSION' ) );
		$this->assertSame( '0.1.0', BASTION_VERSION );
	}

	/**
	 * BASTION_DIR is defined.
	 */
	public function test_bastion_dir_defined(): void {
		$this->assertTrue( defined( 'BASTION_DIR' ) );
		$this->assertDirectoryExists( BASTION_DIR );
	}

	/**
	 * bastion_zone taxonomy is registered.
	 */
	public function test_bastion_zone_taxonomy_registered(): void {
		// Ensure init hooks have run.
		\Pressento\Bastion\Zone_Taxonomy::register_taxonomy();
		$this->assertTrue( taxonomy_exists( 'bastion_zone' ) );
	}

	/**
	 * Supported post types defaults to post and page.
	 */
	public function test_supported_post_types_default(): void {
		$types = bastion_get_supported_post_types();
		$this->assertContains( 'post', $types );
		$this->assertContains( 'page', $types );
	}

	/**
	 * bastion/supported_post_types filter works.
	 */
	public function test_supported_post_types_filter(): void {
		add_filter( 'bastion/supported_post_types', function ( $types ) {
			$types[] = 'custom_post_type';
			return $types;
		} );

		$types = bastion_get_supported_post_types();
		$this->assertContains( 'custom_post_type', $types );

		remove_all_filters( 'bastion/supported_post_types' );
	}

	/**
	 * Helper functions exist.
	 */
	public function test_helper_functions_exist(): void {
		$this->assertTrue( function_exists( 'bastion_get_client_ip' ) );
		$this->assertTrue( function_exists( 'bastion_can_view_post' ) );
		$this->assertTrue( function_exists( 'bastion_get_matching_zones' ) );
		$this->assertTrue( function_exists( 'bastion_filter_visible_post_ids' ) );
	}
}
