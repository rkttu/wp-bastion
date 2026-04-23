<?php
/**
 * Meta Box — classic editor meta boxes for Zone assignment and external public toggle.
 *
 * @package Pressento\Bastion
 * @since   0.1.0
 */

namespace Pressento\Bastion;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers classic editor meta boxes for Bastion settings per post.
 *
 * @since 0.1.0
 */
final class Meta_Box {

	/**
	 * Wire up hooks.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'add_meta_boxes', array( __CLASS__, 'register_meta_boxes' ) );
		add_action( 'save_post', array( __CLASS__, 'save_meta' ), 10, 2 );
	}

	/**
	 * Register meta boxes for supported post types.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function register_meta_boxes(): void {
		$supported = bastion_get_supported_post_types();

		foreach ( $supported as $post_type ) {
			add_meta_box(
				'bastion-visibility',
				__( 'Bastion Visibility', 'bastion' ),
				array( __CLASS__, 'render_meta_box' ),
				$post_type,
				'side',
				'high'
			);
		}
	}

	/**
	 * Render the Bastion meta box content.
	 *
	 * @since 0.1.0
	 *
	 * @param \WP_Post $post Current post.
	 *
	 * @return void
	 */
	public static function render_meta_box( \WP_Post $post ): void {
		wp_nonce_field( 'bastion_save_meta', 'bastion_meta_nonce' );

		$external_public = get_post_meta( $post->ID, '_bastion_external_public', true );
		$post_zones      = wp_get_object_terms( $post->ID, 'bastion_zone', array( 'fields' => 'ids' ) );
		if ( is_wp_error( $post_zones ) ) {
			$post_zones = array();
		}
		$all_zones = Zone_Repository::get_all_zones();

		?>
		<div class="bastion-meta-box">
			<p>
				<label>
					<input type="checkbox"
						   name="bastion_external_public"
						   value="1"
						   <?php checked( '1', $external_public ); ?>
						   aria-describedby="bastion-external-desc" />
					<?php esc_html_e( 'Publish externally (bypass all IP restrictions)', 'bastion' ); ?>
				</label>
			</p>
			<p id="bastion-external-desc" class="description">
				<?php esc_html_e( 'When checked, this post is visible to all visitors regardless of IP address.', 'bastion' ); ?>
			</p>

			<hr />

			<p><strong><?php esc_html_e( 'Zone Restrictions', 'bastion' ); ?></strong></p>
			<?php if ( empty( $all_zones ) ) : ?>
				<p class="description">
					<?php esc_html_e( 'No zones defined. All posts restricted to zones will be blocked.', 'bastion' ); ?>
				</p>
			<?php else : ?>
				<p class="description">
					<?php esc_html_e( 'Select zones to restrict access. Leave empty to allow all zones.', 'bastion' ); ?>
				</p>
				<ul class="bastion-zone-list" style="margin: 0.5em 0;">
					<?php foreach ( $all_zones as $zone ) : ?>
						<li>
							<label>
								<input type="checkbox"
									   name="bastion_zones[]"
									   value="<?php echo esc_attr( (string) $zone->term_id ); ?>"
									   <?php checked( in_array( $zone->term_id, $post_zones, true ) ); ?> />
								<?php echo esc_html( $zone->name ); ?>
							</label>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Save meta box data.
	 *
	 * @since 0.1.0
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 *
	 * @return void
	 */
	public static function save_meta( int $post_id, \WP_Post $post ): void {
		// Nonce check.
		if ( ! isset( $_POST['bastion_meta_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['bastion_meta_nonce'] ) ), 'bastion_save_meta' ) ) {
			return;
		}

		// Capability check.
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Skip autosaves and revisions.
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}

		$supported = bastion_get_supported_post_types();
		if ( ! in_array( $post->post_type, $supported, true ) ) {
			return;
		}

		// Save external public flag.
		$external = isset( $_POST['bastion_external_public'] ) && '1' === $_POST['bastion_external_public'] ? '1' : '';
		if ( '1' === $external ) {
			update_post_meta( $post_id, '_bastion_external_public', '1' );
		} else {
			delete_post_meta( $post_id, '_bastion_external_public' );
		}

		// Save zone assignments.
		if ( isset( $_POST['bastion_zones'] ) && is_array( $_POST['bastion_zones'] ) ) {
			$zone_ids = array_map( 'absint', $_POST['bastion_zones'] );
			wp_set_object_terms( $post_id, $zone_ids, 'bastion_zone' );
		} else {
			wp_set_object_terms( $post_id, array(), 'bastion_zone' );
		}
	}
}
