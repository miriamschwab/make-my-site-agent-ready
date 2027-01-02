<?php
/**
 * The generated security.txt: its Expires date.
 *
 * RFC 9116 section 2.5.5 recommends a date less than a year away.
 *
 * @package Make_My_Site_Agent_Ready
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/class-mmsar-endpoints.php';

/**
 * MMSAR_Endpoints::default_security_txt().
 */
final class SecurityTxtTest extends TestCase {

	protected function setUp(): void {
		wp_stub_reset();
	}

	public function test_expires_is_in_the_future_and_under_a_year(): void {
		$this->assertSame( 1, preg_match( '/^Expires: (\S+)$/m', MMSAR_Endpoints::default_security_txt(), $match ) );
		$expires = strtotime( $match[1] );
		$this->assertGreaterThan( strtotime( '+300 days' ), $expires );
		$this->assertLessThan( strtotime( '+1 year' ) - DAY_IN_SECONDS, $expires );
	}
}
