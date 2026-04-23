<?php
/**
 * Zone Repository — caches and retrieves Zone data.
 *
 * @package Pressento\Bastion
 * @since   0.1.0
 */

namespace Pressento\Bastion;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides cached access to Zone terms and their CIDRs.
 *
 * @since 0.1.0
 */
final class Zone_Repository {

	/** @var \WP_Term[]|null In-memory cache of all zone terms. */
	private static ?array $zone_cache = null;

	/** @var array<string, string[]> In-memory cache of CIDRs keyed by slug. */
	private static array $cidr_cache = array();

	/**
	 * Get all defined Zone terms.
	 *
	 * @since 0.1.0
	 *
	 * @return \WP_Term[] Array of zone terms.
	 */
	public static function get_all_zones(): array {
		if ( null !== self::$zone_cache ) {
			return self::$zone_cache;
		}

		$terms = get_terms( array(
			'taxonomy'   => 'bastion_zone',
			'hide_empty' => false,
		) );

		if ( is_wp_error( $terms ) ) {
			self::$zone_cache = array();
			return self::$zone_cache;
		}

		self::$zone_cache = $terms;
		return self::$zone_cache;
	}

	/**
	 * Get parsed CIDRs for a specific zone slug.
	 *
	 * @since 0.1.0
	 *
	 * @param string $slug Zone term slug.
	 *
	 * @return string[] Array of valid CIDR strings.
	 */
	public static function get_zone_cidrs( string $slug ): array {
		if ( isset( self::$cidr_cache[ $slug ] ) ) {
			return self::$cidr_cache[ $slug ];
		}

		$term = get_term_by( 'slug', $slug, 'bastion_zone' );
		if ( ! $term || is_wp_error( $term ) ) {
			self::$cidr_cache[ $slug ] = array();
			return self::$cidr_cache[ $slug ];
		}

		$raw   = (string) get_term_meta( $term->term_id, 'bastion_zone_cidrs', true );
		$cidrs = Cidr_Matcher::parse_cidr_text( $raw );

		/** @var string[] $cidrs */
		$cidrs = apply_filters( 'bastion/zone_cidrs', $cidrs, $slug );

		self::$cidr_cache[ $slug ] = $cidrs;
		return self::$cidr_cache[ $slug ];
	}

	/**
	 * Get all CIDRs from all defined zones (flattened, deduplicated).
	 *
	 * @since 0.1.0
	 *
	 * @return string[] Array of CIDR strings.
	 */
	public static function get_all_cidrs(): array {
		$zones = self::get_all_zones();
		$all   = array();

		foreach ( $zones as $term ) {
			$cidrs = self::get_zone_cidrs( $term->slug );
			$all   = array_merge( $all, $cidrs );
		}

		return array_unique( $all );
	}

	/**
	 * Get zone slugs that match a given IP address.
	 *
	 * @since 0.1.0
	 *
	 * @param string $ip IP address to test.
	 *
	 * @return string[] Matching zone slugs.
	 */
	public static function get_matching_zone_slugs( string $ip ): array {
		$zones    = self::get_all_zones();
		$matching = array();

		foreach ( $zones as $term ) {
			$cidrs = self::get_zone_cidrs( $term->slug );
			if ( Cidr_Matcher::matches_any( $ip, $cidrs ) ) {
				$matching[] = $term->slug;
			}
		}

		return $matching;
	}

	/**
	 * Flush all in-memory caches.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function flush_cache(): void {
		self::$zone_cache = null;
		self::$cidr_cache = array();
	}
}
