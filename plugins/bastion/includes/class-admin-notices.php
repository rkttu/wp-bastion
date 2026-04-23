<?php
/**
 * Admin Notices — activation warnings and health checks.
 *
 * @package Pressento\Bastion
 * @since   0.1.0
 */

namespace Pressento\Bastion;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shows admin notices when Bastion is in a potentially dangerous state:
 * - Zero zones defined (all external access blocked)
 * - Admin's own IP doesn't match any zone
 *
 * Notices are dismissible per session (not permanently).
 *
 * @since 0.1.0
 */
final class Admin_Notices {

	/**
	 * Wire up hooks.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_notices', array( __CLASS__, 'display_notices' ) );
		add_action( 'wp_ajax_bastion_dismiss_notice', array( __CLASS__, 'dismiss_notice' ) );
		add_action( 'admin_footer', array( __CLASS__, 'dismiss_script' ) );
	}

	/**
	 * Display relevant admin notices.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function display_notices(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$dismissed = get_transient( 'bastion_dismissed_notices_' . get_current_user_id() );
		if ( ! is_array( $dismissed ) ) {
			$dismissed = array();
		}

		$zones = Zone_Repository::get_all_zones();

		// Warning: No zones defined.
		if ( empty( $zones ) && ! in_array( 'no_zones', $dismissed, true ) ) {
			?>
			<div class="notice notice-warning is-dismissible bastion-notice" data-bastion-notice="no_zones">
				<p>
					<?php
					printf(
						/* translators: %s: URL to the zones management page. */
						wp_kses(
							__( '<strong>Bastion is active but no zones are defined.</strong> All external access is fully blocked. <a href="%s">Add a zone</a> with your internal IP ranges.', 'bastion' ),
							array(
								'strong' => array(),
								'a'      => array( 'href' => array() ),
							)
						),
						esc_url( admin_url( 'edit-tags.php?taxonomy=bastion_zone' ) )
					);
					?>
				</p>
			</div>
			<?php
		}

		// Info: Admin IP doesn't match any zone.
		if ( ! empty( $zones ) && ! in_array( 'ip_no_match', $dismissed, true ) ) {
			$ip             = Ip_Resolver::resolve();
			$matching_zones = Zone_Repository::get_matching_zone_slugs( $ip );

			if ( empty( $matching_zones ) ) {
				?>
				<div class="notice notice-info is-dismissible bastion-notice" data-bastion-notice="ip_no_match">
					<p>
						<?php
						printf(
							/* translators: %s: the admin's current IP address. */
							esc_html__( 'Your current IP (%s) does not match any Bastion zone. You will not be able to access the frontend when logged out.', 'bastion' ),
							esc_html( $ip )
						);
						?>
					</p>
				</div>
				<?php
			}
		}
	}

	/**
	 * AJAX handler to dismiss a notice for the current session.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function dismiss_notice(): void {
		check_ajax_referer( 'bastion_dismiss_notice', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( -1 );
		}

		$notice = isset( $_POST['notice'] ) ? sanitize_text_field( wp_unslash( $_POST['notice'] ) ) : '';
		if ( '' === $notice ) {
			wp_die( -1 );
		}

		$user_id   = get_current_user_id();
		$dismissed = get_transient( 'bastion_dismissed_notices_' . $user_id );
		if ( ! is_array( $dismissed ) ) {
			$dismissed = array();
		}

		$dismissed[] = $notice;
		// Session-scoped: expires with the login session (12 hours).
		set_transient( 'bastion_dismissed_notices_' . $user_id, array_unique( $dismissed ), 12 * HOUR_IN_SECONDS );

		wp_die( 1 );
	}

	/**
	 * Inline script for AJAX dismiss.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function dismiss_script(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<script>
		(function() {
			document.querySelectorAll('.bastion-notice').forEach(function(el) {
				el.addEventListener('click', function(e) {
					if (e.target.classList.contains('notice-dismiss')) {
						var notice = el.getAttribute('data-bastion-notice');
						if (!notice) return;
						var data = new FormData();
						data.append('action', 'bastion_dismiss_notice');
						data.append('notice', notice);
						data.append('nonce', '<?php echo esc_js( wp_create_nonce( 'bastion_dismiss_notice' ) ); ?>');
						fetch(ajaxurl, { method: 'POST', body: data });
					}
				});
			});
		})();
		</script>
		<?php
	}
}
