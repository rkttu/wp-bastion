<?php
/**
 * CIDR matcher — IPv4 and IPv6 support via inet_pton binary comparison.
 *
 * @package Pressento\Bastion
 * @since   0.1.0
 */

namespace Pressento\Bastion;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Parses CIDR notation and tests whether an IP falls within a given range.
 *
 * @since 0.1.0
 */
final class Cidr_Matcher {

	/**
	 * Check if an IP address matches any CIDR in the provided list.
	 *
	 * @since 0.1.0
	 *
	 * @param string   $ip    IP address to check.
	 * @param string[] $cidrs Array of CIDR strings (e.g. '10.0.0.0/8').
	 *
	 * @return bool True if IP matches at least one CIDR.
	 */
	public static function matches_any( string $ip, array $cidrs ): bool {
		foreach ( $cidrs as $cidr ) {
			if ( self::matches( $ip, $cidr ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Check if an IP address falls within a single CIDR range.
	 *
	 * @since 0.1.0
	 *
	 * @param string $ip   IP address (IPv4 or IPv6).
	 * @param string $cidr CIDR notation (e.g. '10.0.0.0/8' or '::1/128').
	 *
	 * @return bool True if IP is within the CIDR range. False on invalid input.
	 */
	public static function matches( string $ip, string $cidr ): bool {
		$ip = trim( $ip );

		$parsed = self::parse_cidr( $cidr );
		if ( null === $parsed ) {
			return false;
		}

		list( $subnet_bin, $prefix_len, $addr_len ) = $parsed;

		$ip_bin = @inet_pton( $ip );
		if ( false === $ip_bin ) {
			return false;
		}

		// Address family must match (4 bytes = IPv4, 16 bytes = IPv6).
		if ( strlen( $ip_bin ) !== $addr_len ) {
			return false;
		}

		$mask = self::prefix_to_mask( $prefix_len, $addr_len );

		return ( $ip_bin & $mask ) === ( $subnet_bin & $mask );
	}

	/**
	 * Parse a CIDR string into binary subnet, prefix length, and address length.
	 *
	 * @since 0.1.0
	 *
	 * @param string $cidr CIDR notation string.
	 *
	 * @return array{0: string, 1: int, 2: int}|null Parsed result or null on failure.
	 */
	public static function parse_cidr( string $cidr ): ?array {
		$cidr = trim( $cidr );
		if ( '' === $cidr ) {
			return null;
		}

		if ( str_contains( $cidr, '/' ) ) {
			$parts = explode( '/', $cidr, 2 );
			$subnet_str = $parts[0];
			$prefix_str = $parts[1];

			if ( ! ctype_digit( $prefix_str ) ) {
				return null;
			}
			$prefix_len = (int) $prefix_str;
		} else {
			$subnet_str = $cidr;
			$prefix_len = -1; // Will be set based on address family.
		}

		$subnet_bin = @inet_pton( $subnet_str );
		if ( false === $subnet_bin ) {
			return null;
		}

		$addr_len = strlen( $subnet_bin ); // 4 for IPv4, 16 for IPv6.
		$max_prefix = $addr_len * 8;

		if ( $prefix_len < 0 ) {
			$prefix_len = $max_prefix; // /32 or /128 auto.
		}

		if ( $prefix_len > $max_prefix ) {
			return null;
		}

		return array( $subnet_bin, $prefix_len, $addr_len );
	}

	/**
	 * Build a binary mask string from a prefix length.
	 *
	 * @since 0.1.0
	 *
	 * @param int $prefix_len Prefix length in bits.
	 * @param int $addr_len   Address length in bytes (4 or 16).
	 *
	 * @return string Binary mask string.
	 */
	private static function prefix_to_mask( int $prefix_len, int $addr_len ): string {
		$total_bits = $addr_len * 8;
		$mask       = str_repeat( "\xff", intdiv( $prefix_len, 8 ) );

		$remaining = $prefix_len % 8;
		if ( $remaining > 0 ) {
			$mask .= chr( 0xff << ( 8 - $remaining ) & 0xff );
		}

		$mask = str_pad( $mask, $addr_len, "\x00" );

		return $mask;
	}

	/**
	 * Parse a CIDR text block (newline-separated, supports comments and blank lines).
	 *
	 * @since 0.1.0
	 *
	 * @param string $text Raw CIDR text block.
	 *
	 * @return string[] Array of valid, trimmed CIDR strings.
	 */
	public static function parse_cidr_text( string $text ): array {
		$lines  = explode( "\n", $text );
		$result = array();

		foreach ( $lines as $line ) {
			// Strip comments.
			$pos = strpos( $line, '#' );
			if ( false !== $pos ) {
				$line = substr( $line, 0, $pos );
			}

			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}

			// Validate by attempting parse.
			if ( null !== self::parse_cidr( $line ) ) {
				$result[] = $line;
			}
		}

		return $result;
	}

	/**
	 * Validate a single CIDR string.
	 *
	 * @since 0.1.0
	 *
	 * @param string $cidr CIDR string to validate.
	 *
	 * @return bool True if valid.
	 */
	public static function is_valid( string $cidr ): bool {
		return null !== self::parse_cidr( $cidr );
	}
}
