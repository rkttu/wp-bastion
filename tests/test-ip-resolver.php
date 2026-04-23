<?php
/**
 * Tests for Ip_Resolver class.
 *
 * @package Pressento\Bastion\Tests
 */

use Pressento\Bastion\Ip_Resolver;

class Test_Ip_Resolver extends WP_UnitTestCase {

	/**
	 * Tear down: restore server vars, remove filters, delete options.
	 */
	public function tearDown(): void {
		unset(
			$_SERVER['REMOTE_ADDR'],
			$_SERVER['HTTP_X_FORWARDED_FOR'],
			$_SERVER['HTTP_X_REAL_IP'],
			$_SERVER['HTTP_FORWARDED']
		);

		delete_option( 'bastion_trusted_proxy_mode' );
		delete_option( 'bastion_trusted_proxy_cidrs' );
		delete_option( 'bastion_trusted_ip_headers' );

		remove_all_filters( 'bastion/trusted_proxy_mode' );
		remove_all_filters( 'bastion/trusted_proxy_cidrs' );
		remove_all_filters( 'bastion/trusted_ip_headers' );
		remove_all_filters( 'bastion/client_ip' );

		parent::tearDown();
	}

	/**
	 * Default: returns REMOTE_ADDR when proxy mode is off.
	 */
	public function test_returns_remote_addr_by_default(): void {
		$_SERVER['REMOTE_ADDR'] = '1.2.3.4';
		$this->assertSame( '1.2.3.4', Ip_Resolver::resolve() );
	}

	/**
	 * Proxy mode off: ignores X-Forwarded-For.
	 */
	public function test_ignores_xff_when_proxy_mode_off(): void {
		$_SERVER['REMOTE_ADDR']          = '1.2.3.4';
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '5.6.7.8';

		$this->assertSame( '1.2.3.4', Ip_Resolver::resolve() );
	}

	/**
	 * Proxy mode on: reads XFF when REMOTE_ADDR is trusted.
	 */
	public function test_reads_xff_when_trusted_proxy(): void {
		$_SERVER['REMOTE_ADDR']          = '10.0.0.1';
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '5.6.7.8, 10.0.0.1';

		update_option( 'bastion_trusted_proxy_mode', true );
		update_option( 'bastion_trusted_proxy_cidrs', '10.0.0.0/8' );
		update_option( 'bastion_trusted_ip_headers', 'X-Forwarded-For' );

		$this->assertSame( '5.6.7.8', Ip_Resolver::resolve() );
	}

	/**
	 * Proxy mode on: REMOTE_ADDR not trusted → ignores headers.
	 */
	public function test_ignores_headers_when_remote_not_trusted(): void {
		$_SERVER['REMOTE_ADDR']          = '203.0.113.1';
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '5.6.7.8';

		update_option( 'bastion_trusted_proxy_mode', true );
		update_option( 'bastion_trusted_proxy_cidrs', '10.0.0.0/8' );
		update_option( 'bastion_trusted_ip_headers', 'X-Forwarded-For' );

		$this->assertSame( '203.0.113.1', Ip_Resolver::resolve() );
	}

	/**
	 * XFF with multiple IPs: returns leftmost non-trusted.
	 */
	public function test_xff_leftmost_non_trusted(): void {
		$_SERVER['REMOTE_ADDR']          = '10.0.0.1';
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '5.6.7.8, 10.0.0.2, 10.0.0.1';

		update_option( 'bastion_trusted_proxy_mode', true );
		update_option( 'bastion_trusted_proxy_cidrs', '10.0.0.0/8' );
		update_option( 'bastion_trusted_ip_headers', 'X-Forwarded-For' );

		$this->assertSame( '5.6.7.8', Ip_Resolver::resolve() );
	}

	/**
	 * X-Real-IP header.
	 */
	public function test_xrealip_header(): void {
		$_SERVER['REMOTE_ADDR']    = '10.0.0.1';
		$_SERVER['HTTP_X_REAL_IP'] = '5.6.7.8';

		update_option( 'bastion_trusted_proxy_mode', true );
		update_option( 'bastion_trusted_proxy_cidrs', '10.0.0.0/8' );
		update_option( 'bastion_trusted_ip_headers', 'X-Real-IP' );

		$this->assertSame( '5.6.7.8', Ip_Resolver::resolve() );
	}

	/**
	 * RFC 7239 Forwarded header.
	 */
	public function test_forwarded_rfc7239(): void {
		$_SERVER['REMOTE_ADDR']    = '10.0.0.1';
		$_SERVER['HTTP_FORWARDED'] = 'for=5.6.7.8;proto=https;by=10.0.0.1';

		update_option( 'bastion_trusted_proxy_mode', true );
		update_option( 'bastion_trusted_proxy_cidrs', '10.0.0.0/8' );
		update_option( 'bastion_trusted_ip_headers', 'Forwarded' );

		$this->assertSame( '5.6.7.8', Ip_Resolver::resolve() );
	}

	/**
	 * Forwarded header with quoted IPv6.
	 */
	public function test_forwarded_ipv6_quoted(): void {
		$_SERVER['REMOTE_ADDR']    = '10.0.0.1';
		$_SERVER['HTTP_FORWARDED'] = 'for="[2001:db8::1]"';

		update_option( 'bastion_trusted_proxy_mode', true );
		update_option( 'bastion_trusted_proxy_cidrs', '10.0.0.0/8' );
		update_option( 'bastion_trusted_ip_headers', 'Forwarded' );

		$this->assertSame( '2001:db8::1', Ip_Resolver::resolve() );
	}

	/**
	 * Missing REMOTE_ADDR returns empty string.
	 */
	public function test_missing_remote_addr(): void {
		unset( $_SERVER['REMOTE_ADDR'] );
		$this->assertSame( '', Ip_Resolver::resolve() );
	}

	/**
	 * bastion/client_ip filter works.
	 */
	public function test_client_ip_filter(): void {
		$_SERVER['REMOTE_ADDR'] = '1.2.3.4';

		add_filter( 'bastion/client_ip', function () {
			return '9.9.9.9';
		} );

		$this->assertSame( '9.9.9.9', Ip_Resolver::resolve() );
	}

	/**
	 * Header priority: first valid header wins.
	 */
	public function test_header_priority(): void {
		$_SERVER['REMOTE_ADDR']          = '10.0.0.1';
		$_SERVER['HTTP_X_REAL_IP']       = '1.1.1.1';
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '2.2.2.2';

		update_option( 'bastion_trusted_proxy_mode', true );
		update_option( 'bastion_trusted_proxy_cidrs', '10.0.0.0/8' );
		// X-Real-IP first.
		update_option( 'bastion_trusted_ip_headers', 'X-Real-IP, X-Forwarded-For' );

		$this->assertSame( '1.1.1.1', Ip_Resolver::resolve() );
	}

	/**
	 * Malformed XFF values are skipped.
	 */
	public function test_xff_malformed_values_skipped(): void {
		$_SERVER['REMOTE_ADDR']          = '10.0.0.1';
		$_SERVER['HTTP_X_FORWARDED_FOR'] = 'garbage, 5.6.7.8';

		update_option( 'bastion_trusted_proxy_mode', true );
		update_option( 'bastion_trusted_proxy_cidrs', '10.0.0.0/8' );
		update_option( 'bastion_trusted_ip_headers', 'X-Forwarded-For' );

		$this->assertSame( '5.6.7.8', Ip_Resolver::resolve() );
	}
}
