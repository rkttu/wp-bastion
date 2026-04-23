<?php
/**
 * Uninstall Bastion — clean up all plugin data.
 *
 * @package Pressento\Bastion
 * @since   0.1.0
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Delete all _bastion_external_public post meta.
delete_metadata( 'post', 0, '_bastion_external_public', '', true );

// Delete plugin options.
delete_option( 'bastion_trusted_proxy_mode' );
delete_option( 'bastion_trusted_proxy_cidrs' );
delete_option( 'bastion_trusted_ip_headers' );

// Delete all bastion_zone terms and their meta.
$terms = get_terms( array(
	'taxonomy'   => 'bastion_zone',
	'hide_empty' => false,
	'fields'     => 'ids',
) );

if ( ! is_wp_error( $terms ) ) {
	foreach ( $terms as $term_id ) {
		delete_term_meta( $term_id, 'bastion_zone_cidrs' );
		wp_delete_term( $term_id, 'bastion_zone' );
	}
}

// Clean up dismissed notice transients.
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
		$wpdb->esc_like( '_transient_bastion_dismissed_notices_' ) . '%'
	)
);
// phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
		$wpdb->esc_like( '_transient_timeout_bastion_dismissed_notices_' ) . '%'
	)
);
