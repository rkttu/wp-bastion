<?php
/**
 * Settings Page — Settings → Bastion admin page.
 *
 * @package Pressento\Bastion
 * @since   0.1.0
 */

namespace Pressento\Bastion;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and renders the Bastion settings page under Settings.
 *
 * Contains three sections:
 * 1. Trusted Proxy configuration
 * 2. Diagnostics (read-only, current IP and zone matching)
 * 3. Zone summary with link to management
 *
 * @since 0.1.0
 */
final class Settings_Page {

	/**
	 * Wire up hooks.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
	}

	/**
	 * Add the settings page menu item.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function add_menu(): void {
		add_options_page(
			__( 'Bastion Settings', 'bastion' ),
			__( 'Bastion', 'bastion' ),
			'manage_options',
			'bastion',
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Register settings and sections.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function register_settings(): void {
		// Trusted Proxy settings.
		register_setting( 'bastion_settings', 'bastion_trusted_proxy_mode', array(
			'type'              => 'boolean',
			'sanitize_callback' => 'rest_sanitize_boolean',
			'default'           => false,
		) );

		register_setting( 'bastion_settings', 'bastion_trusted_proxy_cidrs', array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_textarea_field',
			'default'           => '',
		) );

		register_setting( 'bastion_settings', 'bastion_trusted_ip_headers', array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
			'default'           => 'Forwarded, X-Forwarded-For, X-Real-IP',
		) );

		// Section: Trusted Proxy.
		add_settings_section(
			'bastion_trusted_proxy',
			__( 'Trusted Proxy', 'bastion' ),
			array( __CLASS__, 'render_proxy_section_description' ),
			'bastion'
		);

		add_settings_field(
			'bastion_trusted_proxy_mode',
			__( 'Enable Trusted Proxy Mode', 'bastion' ),
			array( __CLASS__, 'render_proxy_mode_field' ),
			'bastion',
			'bastion_trusted_proxy'
		);

		add_settings_field(
			'bastion_trusted_proxy_cidrs',
			__( 'Trusted Proxy CIDRs', 'bastion' ),
			array( __CLASS__, 'render_proxy_cidrs_field' ),
			'bastion',
			'bastion_trusted_proxy'
		);

		add_settings_field(
			'bastion_trusted_ip_headers',
			__( 'Trusted IP Headers', 'bastion' ),
			array( __CLASS__, 'render_ip_headers_field' ),
			'bastion',
			'bastion_trusted_proxy'
		);
	}

	/**
	 * Render the settings page.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Fire action after settings save.
		if ( isset( $_GET['settings-updated'] ) && 'true' === $_GET['settings-updated'] ) {
			Zone_Repository::flush_cache();
			do_action( 'bastion/settings_saved' );
		}

		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Bastion Settings', 'bastion' ); ?></h1>

			<form method="post" action="options.php">
				<?php
				settings_fields( 'bastion_settings' );
				do_settings_sections( 'bastion' );
				submit_button();
				?>
			</form>

			<hr />

			<?php self::render_diagnostics_section(); ?>

			<hr />

			<?php self::render_zone_summary_section(); ?>
		</div>
		<?php
	}

	/**
	 * Render trusted proxy section description.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function render_proxy_section_description(): void {
		echo '<p>';
		esc_html_e( 'Configure these settings if WordPress is behind a reverse proxy (e.g. NGINX, Caddy, Cloudflare).', 'bastion' );
		echo '</p>';
	}

	/**
	 * Render the proxy mode toggle field.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function render_proxy_mode_field(): void {
		$value = (bool) get_option( 'bastion_trusted_proxy_mode', false );
		?>
		<label>
			<input type="checkbox"
				   name="bastion_trusted_proxy_mode"
				   value="1"
				   <?php checked( $value ); ?>
				   aria-describedby="bastion-proxy-mode-desc" />
			<?php esc_html_e( 'WordPress is behind a reverse proxy', 'bastion' ); ?>
		</label>
		<p id="bastion-proxy-mode-desc" class="description">
			<?php esc_html_e( 'When enabled, Bastion reads forwarding headers to determine the real client IP.', 'bastion' ); ?>
		</p>
		<?php
	}

	/**
	 * Render the proxy CIDRs textarea field.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function render_proxy_cidrs_field(): void {
		$value = get_option( 'bastion_trusted_proxy_cidrs', '' );
		?>
		<textarea name="bastion_trusted_proxy_cidrs"
				  id="bastion-proxy-cidrs"
				  rows="5"
				  cols="50"
				  class="large-text code"
				  aria-describedby="bastion-proxy-cidrs-desc"><?php echo esc_textarea( (string) $value ); ?></textarea>
		<p id="bastion-proxy-cidrs-desc" class="description">
			<?php esc_html_e( 'CIDR ranges of trusted proxies. One per line. Only these IPs are trusted for forwarding headers.', 'bastion' ); ?>
		</p>
		<?php
	}

	/**
	 * Render the IP headers field.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function render_ip_headers_field(): void {
		$value = get_option( 'bastion_trusted_ip_headers', 'Forwarded, X-Forwarded-For, X-Real-IP' );
		?>
		<input type="text"
			   name="bastion_trusted_ip_headers"
			   id="bastion-ip-headers"
			   value="<?php echo esc_attr( (string) $value ); ?>"
			   class="regular-text"
			   aria-describedby="bastion-ip-headers-desc" />
		<p id="bastion-ip-headers-desc" class="description">
			<?php esc_html_e( 'Comma-separated list of forwarding headers in priority order.', 'bastion' ); ?>
		</p>
		<?php
	}

	/**
	 * Render the diagnostics section (read-only).
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	private static function render_diagnostics_section(): void {
		$ip             = Ip_Resolver::resolve();
		$matching_zones = Zone_Repository::get_matching_zone_slugs( $ip );
		$all_zones      = Zone_Repository::get_all_zones();
		$total_cidrs    = count( Zone_Repository::get_all_cidrs() );

		?>
		<h2><?php esc_html_e( 'Diagnostics', 'bastion' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Your current IP', 'bastion' ); ?></th>
				<td><code><?php echo esc_html( $ip ); ?></code></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Matching zones', 'bastion' ); ?></th>
				<td>
					<?php if ( empty( $matching_zones ) ) : ?>
						<em><?php esc_html_e( '(none)', 'bastion' ); ?></em>
					<?php else : ?>
						<?php echo esc_html( implode( ', ', $matching_zones ) ); ?>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Defined zones', 'bastion' ); ?></th>
				<td><?php echo esc_html( (string) count( $all_zones ) ); ?></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Total CIDRs', 'bastion' ); ?></th>
				<td><?php echo esc_html( (string) $total_cidrs ); ?></td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Render the zone summary section.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	private static function render_zone_summary_section(): void {
		$zones = Zone_Repository::get_all_zones();
		$url   = admin_url( 'edit-tags.php?taxonomy=bastion_zone' );

		?>
		<h2><?php esc_html_e( 'Zone Summary', 'bastion' ); ?></h2>

		<?php if ( empty( $zones ) ) : ?>
			<p>
				<?php esc_html_e( 'No zones defined.', 'bastion' ); ?>
				<a href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Add a zone', 'bastion' ); ?></a>
			</p>
		<?php else : ?>
			<table class="widefat fixed striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Zone', 'bastion' ); ?></th>
						<th><?php esc_html_e( 'CIDRs', 'bastion' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $zones as $zone ) : ?>
						<?php $cidrs = Zone_Repository::get_zone_cidrs( $zone->slug ); ?>
						<tr>
							<td><?php echo esc_html( $zone->name ); ?></td>
							<td><?php echo esc_html( (string) count( $cidrs ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p>
				<a href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Manage Zones', 'bastion' ); ?></a>
			</p>
		<?php endif; ?>
		<?php
	}
}
