<?php
/**
 * Zone taxonomy registration and management UI.
 *
 * @package Pressento\Bastion
 * @since   0.1.0
 */

namespace Pressento\Bastion;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the bastion_zone custom taxonomy and its admin UI additions.
 *
 * @since 0.1.0
 */
final class Zone_Taxonomy {

	/**
	 * Wire up hooks.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register_taxonomy' ) );
		add_action( 'init', array( __CLASS__, 'register_post_meta' ) );

		// Admin UI for CIDR field on term forms.
		add_action( 'bastion_zone_add_form_fields', array( __CLASS__, 'add_form_fields' ) );
		add_action( 'bastion_zone_edit_form_fields', array( __CLASS__, 'edit_form_fields' ) );
		add_action( 'created_bastion_zone', array( __CLASS__, 'save_term_meta' ) );
		add_action( 'edited_bastion_zone', array( __CLASS__, 'save_term_meta' ) );

		// Add CIDR column to the term list table.
		add_filter( 'manage_edit-bastion_zone_columns', array( __CLASS__, 'add_columns' ) );
		add_filter( 'manage_bastion_zone_custom_column', array( __CLASS__, 'render_column' ), 10, 3 );
	}

	/**
	 * Register the bastion_zone taxonomy.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function register_taxonomy(): void {
		$supported = bastion_get_supported_post_types();

		$labels = array(
			'name'                       => _x( 'Bastion Zones', 'taxonomy general name', 'bastion' ),
			'singular_name'              => _x( 'Zone', 'taxonomy singular name', 'bastion' ),
			'search_items'               => __( 'Search Zones', 'bastion' ),
			'all_items'                  => __( 'All Zones', 'bastion' ),
			'edit_item'                  => __( 'Edit Zone', 'bastion' ),
			'update_item'                => __( 'Update Zone', 'bastion' ),
			'add_new_item'               => __( 'Add New Zone', 'bastion' ),
			'new_item_name'              => __( 'New Zone Name', 'bastion' ),
			'menu_name'                  => __( 'Zones', 'bastion' ),
			'not_found'                  => __( 'No zones found.', 'bastion' ),
			'no_terms'                   => __( 'No zones', 'bastion' ),
			'items_list_navigation'      => __( 'Zones list navigation', 'bastion' ),
			'items_list'                 => __( 'Zones list', 'bastion' ),
			'back_to_items'              => __( '&larr; Go to Zones', 'bastion' ),
		);

		$args = array(
			'labels'             => $labels,
			'hierarchical'       => false,
			'public'             => false,
			'show_ui'            => true,
			'show_in_menu'       => true,
			'show_in_rest'       => true,
			'show_admin_column'  => true,
			'show_tagcloud'      => false,
			'meta_box_cb'        => false, // We provide our own UI via Meta_Box.
			'capabilities'       => array(
				'manage_terms' => 'manage_options',
				'edit_terms'   => 'manage_options',
				'delete_terms' => 'manage_options',
				'assign_terms' => 'edit_posts',
			),
		);

		register_taxonomy( 'bastion_zone', $supported, $args );
	}

	/**
	 * Register _bastion_external_public post meta for all supported post types.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function register_post_meta(): void {
		$supported = bastion_get_supported_post_types();

		foreach ( $supported as $post_type ) {
			register_post_meta(
				$post_type,
				'_bastion_external_public',
				array(
					'type'              => 'string',
					'single'            => true,
					'default'           => '',
					'show_in_rest'      => true,
					'sanitize_callback' => function ( $value ): string {
						return '1' === $value ? '1' : '';
					},
					'auth_callback'     => function ( bool $allowed, string $meta_key, int $object_id ): bool {
						return current_user_can( 'edit_post', $object_id );
					},
				)
			);
		}
	}

	/**
	 * Display CIDR field on the "Add New Zone" form.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function add_form_fields(): void {
		?>
		<div class="form-field">
			<label for="bastion-zone-cidrs"><?php esc_html_e( 'CIDR Ranges', 'bastion' ); ?></label>
			<textarea name="bastion_zone_cidrs" id="bastion-zone-cidrs" rows="5" cols="40" aria-describedby="bastion-zone-cidrs-description"></textarea>
			<p id="bastion-zone-cidrs-description">
				<?php esc_html_e( 'One CIDR per line. Use # for comments. Example: 10.0.0.0/8', 'bastion' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Display CIDR field on the "Edit Zone" form.
	 *
	 * @since 0.1.0
	 *
	 * @param \WP_Term $term Current term.
	 *
	 * @return void
	 */
	public static function edit_form_fields( \WP_Term $term ): void {
		$cidrs = get_term_meta( $term->term_id, 'bastion_zone_cidrs', true );
		?>
		<tr class="form-field">
			<th scope="row">
				<label for="bastion-zone-cidrs"><?php esc_html_e( 'CIDR Ranges', 'bastion' ); ?></label>
			</th>
			<td>
				<textarea name="bastion_zone_cidrs" id="bastion-zone-cidrs" rows="8" cols="50" aria-describedby="bastion-zone-cidrs-description"><?php echo esc_textarea( (string) $cidrs ); ?></textarea>
				<p class="description" id="bastion-zone-cidrs-description">
					<?php esc_html_e( 'One CIDR per line. Use # for comments. Example: 10.0.0.0/8', 'bastion' ); ?>
				</p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Save CIDR term meta when a Zone is created or edited.
	 *
	 * @since 0.1.0
	 *
	 * @param int $term_id Term ID.
	 *
	 * @return void
	 */
	public static function save_term_meta( int $term_id ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( ! isset( $_POST['bastion_zone_cidrs'] ) ) {
			return;
		}

		$raw = sanitize_textarea_field( wp_unslash( $_POST['bastion_zone_cidrs'] ) );
		update_term_meta( $term_id, 'bastion_zone_cidrs', $raw );

		// Flush the zone cache.
		Zone_Repository::flush_cache();
	}

	/**
	 * Add CIDR count column to the zones list table.
	 *
	 * @since 0.1.0
	 *
	 * @param array<string, string> $columns Existing columns.
	 *
	 * @return array<string, string> Modified columns.
	 */
	public static function add_columns( array $columns ): array {
		$columns['bastion_cidrs'] = __( 'CIDRs', 'bastion' );
		return $columns;
	}

	/**
	 * Render the CIDR count column content.
	 *
	 * @since 0.1.0
	 *
	 * @param string $content    Column content.
	 * @param string $column     Column name.
	 * @param int    $term_id    Term ID.
	 *
	 * @return string Column content.
	 */
	public static function render_column( string $content, string $column, int $term_id ): string {
		if ( 'bastion_cidrs' !== $column ) {
			return $content;
		}

		$raw   = (string) get_term_meta( $term_id, 'bastion_zone_cidrs', true );
		$cidrs = Cidr_Matcher::parse_cidr_text( $raw );

		return (string) count( $cidrs );
	}
}
