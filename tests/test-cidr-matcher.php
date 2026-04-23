<?php
/**
 * Tests for Cidr_Matcher class.
 *
 * @package Pressento\Bastion\Tests
 */

use Pressento\Bastion\Cidr_Matcher;

class Test_Cidr_Matcher extends WP_UnitTestCase {

	/**
	 * IPv4: basic /8 match.
	 */
	public function test_ipv4_basic_match(): void {
		$this->assertTrue( Cidr_Matcher::matches( '10.0.0.1', '10.0.0.0/8' ) );
		$this->assertTrue( Cidr_Matcher::matches( '10.255.255.255', '10.0.0.0/8' ) );
	}

	/**
	 * IPv4: /8 non-match.
	 */
	public function test_ipv4_basic_non_match(): void {
		$this->assertFalse( Cidr_Matcher::matches( '11.0.0.1', '10.0.0.0/8' ) );
	}

	/**
	 * IPv4: /16 match.
	 */
	public function test_ipv4_16_match(): void {
		$this->assertTrue( Cidr_Matcher::matches( '10.10.5.100', '10.10.0.0/16' ) );
		$this->assertFalse( Cidr_Matcher::matches( '10.20.0.1', '10.10.0.0/16' ) );
	}

	/**
	 * IPv4: /24 match.
	 */
	public function test_ipv4_24_match(): void {
		$this->assertTrue( Cidr_Matcher::matches( '192.168.1.100', '192.168.1.0/24' ) );
		$this->assertFalse( Cidr_Matcher::matches( '192.168.2.1', '192.168.1.0/24' ) );
	}

	/**
	 * IPv4: /32 exact match.
	 */
	public function test_ipv4_32_exact_match(): void {
		$this->assertTrue( Cidr_Matcher::matches( '192.168.1.1', '192.168.1.1/32' ) );
		$this->assertFalse( Cidr_Matcher::matches( '192.168.1.2', '192.168.1.1/32' ) );
	}

	/**
	 * IPv4: single IP without prefix implies /32.
	 */
	public function test_ipv4_single_ip_implies_32(): void {
		$this->assertTrue( Cidr_Matcher::matches( '1.2.3.4', '1.2.3.4' ) );
		$this->assertFalse( Cidr_Matcher::matches( '1.2.3.5', '1.2.3.4' ) );
	}

	/**
	 * IPv4: /0 matches everything.
	 */
	public function test_ipv4_slash_zero(): void {
		$this->assertTrue( Cidr_Matcher::matches( '1.2.3.4', '0.0.0.0/0' ) );
		$this->assertTrue( Cidr_Matcher::matches( '255.255.255.255', '0.0.0.0/0' ) );
	}

	/**
	 * IPv6: basic match.
	 */
	public function test_ipv6_basic_match(): void {
		$this->assertTrue( Cidr_Matcher::matches( '2001:db8::1', '2001:db8::/32' ) );
		$this->assertTrue( Cidr_Matcher::matches( '2001:db8:ffff:ffff:ffff:ffff:ffff:ffff', '2001:db8::/32' ) );
	}

	/**
	 * IPv6: non-match.
	 */
	public function test_ipv6_non_match(): void {
		$this->assertFalse( Cidr_Matcher::matches( '2001:db9::1', '2001:db8::/32' ) );
	}

	/**
	 * IPv6: /128 exact match.
	 */
	public function test_ipv6_128_exact_match(): void {
		$this->assertTrue( Cidr_Matcher::matches( '::1', '::1/128' ) );
		$this->assertFalse( Cidr_Matcher::matches( '::2', '::1/128' ) );
	}

	/**
	 * IPv6: single IP without prefix implies /128.
	 */
	public function test_ipv6_single_ip_implies_128(): void {
		$this->assertTrue( Cidr_Matcher::matches( '::1', '::1' ) );
		$this->assertFalse( Cidr_Matcher::matches( '::2', '::1' ) );
	}

	/**
	 * IPv6: /0 matches everything.
	 */
	public function test_ipv6_slash_zero(): void {
		$this->assertTrue( Cidr_Matcher::matches( '2001:db8::1', '::/0' ) );
		$this->assertTrue( Cidr_Matcher::matches( 'fe80::1', '::/0' ) );
	}

	/**
	 * Mixed address families do not match.
	 */
	public function test_mixed_families_no_match(): void {
		$this->assertFalse( Cidr_Matcher::matches( '10.0.0.1', '::1/128' ) );
		$this->assertFalse( Cidr_Matcher::matches( '::1', '10.0.0.0/8' ) );
	}

	/**
	 * Invalid IP returns false.
	 */
	public function test_invalid_ip_returns_false(): void {
		$this->assertFalse( Cidr_Matcher::matches( 'not-an-ip', '10.0.0.0/8' ) );
		$this->assertFalse( Cidr_Matcher::matches( '', '10.0.0.0/8' ) );
	}

	/**
	 * Invalid CIDR returns false.
	 */
	public function test_invalid_cidr_returns_false(): void {
		$this->assertFalse( Cidr_Matcher::matches( '10.0.0.1', 'garbage' ) );
		$this->assertFalse( Cidr_Matcher::matches( '10.0.0.1', '' ) );
		$this->assertFalse( Cidr_Matcher::matches( '10.0.0.1', '10.0.0.0/33' ) );
	}

	/**
	 * matches_any: returns true if any CIDR matches.
	 */
	public function test_matches_any_positive(): void {
		$cidrs = array( '192.168.0.0/16', '10.0.0.0/8' );
		$this->assertTrue( Cidr_Matcher::matches_any( '10.5.5.5', $cidrs ) );
		$this->assertTrue( Cidr_Matcher::matches_any( '192.168.1.1', $cidrs ) );
	}

	/**
	 * matches_any: returns false if no CIDR matches.
	 */
	public function test_matches_any_negative(): void {
		$cidrs = array( '192.168.0.0/16', '10.0.0.0/8' );
		$this->assertFalse( Cidr_Matcher::matches_any( '172.16.0.1', $cidrs ) );
	}

	/**
	 * matches_any: empty CIDR list returns false.
	 */
	public function test_matches_any_empty_list(): void {
		$this->assertFalse( Cidr_Matcher::matches_any( '10.0.0.1', array() ) );
	}

	/**
	 * parse_cidr_text: strips comments and blank lines.
	 */
	public function test_parse_cidr_text(): void {
		$text = "10.0.0.0/8\n# comment\n\n192.168.0.0/16 # inline comment\n\nbad-cidr\n::1/128";
		$result = Cidr_Matcher::parse_cidr_text( $text );

		$this->assertSame( array( '10.0.0.0/8', '192.168.0.0/16', '::1/128' ), $result );
	}

	/**
	 * parse_cidr_text: empty string returns empty array.
	 */
	public function test_parse_cidr_text_empty(): void {
		$this->assertSame( array(), Cidr_Matcher::parse_cidr_text( '' ) );
	}

	/**
	 * is_valid: valid CIDRs.
	 */
	public function test_is_valid(): void {
		$this->assertTrue( Cidr_Matcher::is_valid( '10.0.0.0/8' ) );
		$this->assertTrue( Cidr_Matcher::is_valid( '::1' ) );
		$this->assertTrue( Cidr_Matcher::is_valid( '192.168.1.1/32' ) );
	}

	/**
	 * is_valid: invalid CIDRs.
	 */
	public function test_is_valid_invalid(): void {
		$this->assertFalse( Cidr_Matcher::is_valid( 'garbage' ) );
		$this->assertFalse( Cidr_Matcher::is_valid( '' ) );
		$this->assertFalse( Cidr_Matcher::is_valid( '10.0.0.0/33' ) );
	}

	/**
	 * IPv4 boundary: last IP in /24.
	 */
	public function test_ipv4_boundary_last_ip_in_range(): void {
		$this->assertTrue( Cidr_Matcher::matches( '10.10.10.255', '10.10.10.0/24' ) );
	}

	/**
	 * IPv4 boundary: first IP after /24.
	 */
	public function test_ipv4_boundary_first_ip_outside_range(): void {
		$this->assertFalse( Cidr_Matcher::matches( '10.10.11.0', '10.10.10.0/24' ) );
	}
}
