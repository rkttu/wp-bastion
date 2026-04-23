<?php
/**
 * Bootstrap class — wires all hooks and initializes components.
 *
 * @package Pressento\Bastion
 * @since   0.1.0
 */

namespace Pressento\Bastion;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Central bootstrap that registers every Bastion subsystem.
 *
 * @since 0.1.0
 */
final class Bootstrap {

	/**
	 * Initialize all subsystems. Called once from bastion.php.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function init(): void {
		// Load text domain.
		add_action( 'init', array( __CLASS__, 'load_textdomain' ) );

		// Register taxonomy & post meta.
		Zone_Taxonomy::init();

		// Query filtering (listings, feeds, sitemaps).
		Query_Filter::init();

		// Singular post guard (template_redirect).
		Singular_Guard::init();

		// Admin-only subsystems.
		if ( is_admin() ) {
			Meta_Box::init();
			Settings_Page::init();
			Admin_Notices::init();
		}

		// Block editor assets (loaded via enqueue_block_editor_assets).
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue_block_editor_assets' ) );
	}

	/**
	 * Load plugin text domain.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function load_textdomain(): void {
		load_plugin_textdomain( 'bastion', false, dirname( plugin_basename( BASTION_FILE ) ) . '/languages' );
	}

	/**
	 * Enqueue block editor scripts.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function enqueue_block_editor_assets(): void {
		$screen = get_current_screen();
		if ( ! $screen || 'post' !== $screen->base ) {
			return;
		}

		$supported = bastion_get_supported_post_types();
		if ( ! in_array( $screen->post_type, $supported, true ) ) {
			return;
		}

		$asset_file = BASTION_DIR . 'assets/block-editor.asset.php';
		$asset      = file_exists( $asset_file ) ? require $asset_file : array(
			'dependencies' => array(),
			'version'      => BASTION_VERSION,
		);

		wp_enqueue_script(
			'bastion-block-editor',
			BASTION_URL . 'assets/block-editor.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);

		wp_enqueue_style(
			'bastion-admin',
			BASTION_URL . 'assets/admin.css',
			array(),
			BASTION_VERSION
		);

		// Pass zone data to the block editor.
		$zones     = Zone_Repository::get_all_zones();
		$zone_data = array();
		foreach ( $zones as $term ) {
			$zone_data[] = array(
				'slug' => $term->slug,
				'name' => $term->name,
			);
		}

		wp_localize_script( 'bastion-block-editor', 'bastionData', array(
			'zones'     => $zone_data,
			'postTypes' => $supported,
		) );
	}

	/**
	 * Activation hook callback. Checks PHP and WP version requirements.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function activate(): void {
		if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
			deactivate_plugins( plugin_basename( BASTION_FILE ) );
			wp_die(
				esc_html__( 'Bastion requires PHP 8.1 or higher.', 'bastion' ),
				esc_html__( 'Plugin Activation Error', 'bastion' ),
				array( 'back_link' => true )
			);
		}

		global $wp_version;
		if ( version_compare( $wp_version, '6.5', '<' ) ) {
			deactivate_plugins( plugin_basename( BASTION_FILE ) );
			wp_die(
				esc_html__( 'Bastion requires WordPress 6.5 or higher.', 'bastion' ),
				esc_html__( 'Plugin Activation Error', 'bastion' ),
				array( 'back_link' => true )
			);
		}
	}
}
