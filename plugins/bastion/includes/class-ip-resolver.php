<?php
/**
 * IP Resolver — resolves the real client IP, optionally through trusted proxies.
 *
 * @package Pressento\Bastion
 * @since   0.1.0
 */

namespace Pressento\Bastion;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves the visitor's IP address from REMOTE_ADDR or forwarding headers.
 *
 * When Trusted Proxy Mode is off, only REMOTE_ADDR is used.
 * When on, forwarding headers are read only if REMOTE_ADDR matches a trusted proxy CIDR.
 *
 * @since 0.1.0
 */
final class Ip_Resolver {

	/**
	 * Resolve the client IP for the current request.
	 *
	 * @since 0.1.0
	 *
	 * @return string Client IP address (may be empty string if undetermined).
	 */
	public static function resolve(): string {
		$remote_addr = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		$trusted_proxy_mode = (bool) get_option( 'bastion_trusted_proxy_mode', false );

		/** @var bool $trusted_proxy_mode */
		$trusted_proxy_mode = apply_filters( 'bastion/trusted_proxy_mode', $trusted_proxy_mode );

		if ( ! $trusted_proxy_mode ) {
			return apply_filters( 'bastion/client_ip', $remote_addr );
		}

		// Check if REMOTE_ADDR is a trusted proxy.
		$trusted_cidrs = self::get_trusted_proxy_cidrs();
		if ( empty( $trusted_cidrs ) || ! Cidr_Matcher::matches_any( $remote_addr, $trusted_cidrs ) ) {
			// REMOTE_ADDR is not a trusted proxy — ignore forwarding headers.
			return apply_filters( 'bastion/client_ip', $remote_addr );
		}

		// Read headers in priority order.
		$headers = self::get_trusted_ip_headers();
		foreach ( $headers as $header ) {
			$ip = self::read_ip_from_header( $header, $trusted_cidrs );
			if ( '' !== $ip ) {
				return apply_filters( 'bastion/client_ip', $ip );
			}
		}

		// Fallback to REMOTE_ADDR.
		return apply_filters( 'bastion/client_ip', $remote_addr );
	}

	/**
	 * Get list of trusted proxy CIDRs from settings.
	 *
	 * @since 0.1.0
	 *
	 * @return string[] Array of CIDR strings.
	 */
	public static function get_trusted_proxy_cidrs(): array {
		$raw = get_option( 'bastion_trusted_proxy_cidrs', '' );
		$cidrs = Cidr_Matcher::parse_cidr_text( (string) $raw );

		/** @var string[] $cidrs */
		return apply_filters( 'bastion/trusted_proxy_cidrs', $cidrs );
	}

	/**
	 * Get the ordered list of trusted IP header names.
	 *
	 * @since 0.1.0
	 *
	 * @return string[] Header names in priority order.
	 */
	public static function get_trusted_ip_headers(): array {
		$raw = get_option( 'bastion_trusted_ip_headers', 'Forwarded, X-Forwarded-For, X-Real-IP' );
		$headers = array_map( 'trim', explode( ',', (string) $raw ) );
		$headers = array_filter( $headers );

		/** @var string[] $headers */
		return apply_filters( 'bastion/trusted_ip_headers', $headers );
	}

	/**
	 * Read a client IP from a specific forwarding header.
	 *
	 * @since 0.1.0
	 *
	 * @param string   $header_name  Header name (e.g. 'X-Forwarded-For').
	 * @param string[] $trusted_cidrs Trusted proxy CIDRs for multi-hop parsing.
	 *
	 * @return string Resolved IP or empty string.
	 */
	private static function read_ip_from_header( string $header_name, array $trusted_cidrs ): string {
		$server_key = 'HTTP_' . str_replace( '-', '_', strtoupper( $header_name ) );
		if ( ! isset( $_SERVER[ $server_key ] ) ) {
			return '';
		}

		$value = sanitize_text_field( wp_unslash( $_SERVER[ $server_key ] ) );
		if ( '' === $value ) {
			return '';
		}

		$normalized = strtolower( $header_name );

		if ( 'forwarded' === $normalized ) {
			return self::parse_rfc7239( $value, $trusted_cidrs );
		}

		if ( 'x-forwarded-for' === $normalized ) {
			return self::parse_xff( $value, $trusted_cidrs );
		}

		if ( 'x-real-ip' === $normalized ) {
			$ip = trim( $value );
			// Validate it's a real IP.
			if ( false !== @inet_pton( $ip ) ) {
				return $ip;
			}
			return '';
		}

		return '';
	}

	/**
	 * Parse X-Forwarded-For header, returning the leftmost non-trusted IP.
	 *
	 * Why leftmost: XFF is appended right-to-left by each proxy. The leftmost
	 * entry not belonging to a trusted proxy is the real client.
	 *
	 * @since 0.1.0
	 *
	 * @param string   $value         Header value.
	 * @param string[] $trusted_cidrs Trusted proxy CIDRs.
	 *
	 * @return string Client IP or empty string.
	 */
	private static function parse_xff( string $value, array $trusted_cidrs ): string {
		$ips = array_map( 'trim', explode( ',', $value ) );

		foreach ( $ips as $ip ) {
			if ( '' === $ip || false === @inet_pton( $ip ) ) {
				continue;
			}
			if ( ! Cidr_Matcher::matches_any( $ip, $trusted_cidrs ) ) {
				return $ip;
			}
		}

		return '';
	}

	/**
	 * Parse RFC 7239 Forwarded header, returning the first non-trusted "for=" IP.
	 *
	 * @since 0.1.0
	 *
	 * @param string   $value         Header value.
	 * @param string[] $trusted_cidrs Trusted proxy CIDRs.
	 *
	 * @return string Client IP or empty string.
	 */
	private static function parse_rfc7239( string $value, array $trusted_cidrs ): string {
		// RFC 7239: Forwarded: for=192.0.2.60;proto=http;by=203.0.113.43, for="[2001:db8::1]"
		$parts = explode( ',', $value );
		foreach ( $parts as $part ) {
			$directives = explode( ';', $part );
			foreach ( $directives as $directive ) {
				$directive = trim( $directive );
				if ( stripos( $directive, 'for=' ) === 0 ) {
					$ip = substr( $directive, 4 );
					$ip = trim( $ip, ' "' );
					// Handle bracketed IPv6: [2001:db8::1]
					if ( str_starts_with( $ip, '[' ) ) {
						$end = strpos( $ip, ']' );
						if ( false !== $end ) {
							$ip = substr( $ip, 1, $end - 1 );
						}
					}
					// Strip port if present (IPv4 only: 1.2.3.4:8080).
					if ( substr_count( $ip, ':' ) === 1 ) {
						$ip = explode( ':', $ip, 2 )[0];
					}

					if ( '' === $ip || false === @inet_pton( $ip ) ) {
						continue;
					}
					if ( ! Cidr_Matcher::matches_any( $ip, $trusted_cidrs ) ) {
						return $ip;
					}
				}
			}
		}

		return '';
	}
}
