<?php
/**
 * The shared AI training-preference group in robots.txt (2026-11-30).
 *
 * @package Make_My_Site_Agent_Ready
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/class-mmsar-robots-allow.php';

if ( ! function_exists( 'sanitize_title' ) ) {
	/**
	 * Core's slug rule, near enough for an ASCII title.
	 *
	 * @param string $title Title.
	 * @return string
	 */
	function sanitize_title( $title ) {
		return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( (string) $title ) ), '-' );
	}
}

/**
 * `__usage_ai-training` and the Google-Extended allow beside it.
 */
final class TrainingPreferenceTest extends TestCase {

	protected function setUp(): void {
		wp_stub_reset();
	}

	protected function tearDown(): void {
		remove_all_filters( 'mmsar_registered_endpoints' );
		wp_stub_reset();
	}

	public function test_both_groups_when_training_is_declined(): void {
		$this->assertSame(
			"User-agent: __usage_ai-training\nDisallow: /\n\nUser-agent: Google-Extended\nAllow: /\n\n",
			MMSAR_Robots_Allow::training_preference_groups( true, '' )
		);
	}

	public function test_nothing_when_training_is_allowed(): void {
		$this->assertSame( '', MMSAR_Robots_Allow::training_preference_groups( false, '' ) );
	}

	public function test_owner_naming_google_extended_drops_the_plugin_allow(): void {
		$extra = "User-agent: google-extended  # mine\nDisallow: /\n";
		$this->assertSame(
			"User-agent: __usage_ai-training\nDisallow: /\n\n",
			MMSAR_Robots_Allow::training_preference_groups( true, $extra )
		);
	}

	public function test_owner_writing_the_group_drops_the_plugin_one(): void {
		$extra = "User-Agent: __usage_ai-training\nDisallow: /\nAllow: /press/\n";
		$this->assertSame(
			"User-agent: Google-Extended\nAllow: /\n\n",
			MMSAR_Robots_Allow::training_preference_groups( true, $extra )
		);
	}

	public function test_a_mention_outside_a_user_agent_line_does_not_count(): void {
		$extra = "# Google-Extended is allowed below\nUser-agent: Google-ExtendedBot\nDisallow: /\n";
		$this->assertTrue( MMSAR_Robots_Allow::names_agent( "User-agent: Google-Extended\n", 'Google-Extended' ) );
		$this->assertFalse( MMSAR_Robots_Allow::names_agent( $extra, 'Google-Extended' ) );
	}

	/**
	 * An endpoint carve-out must never land in the preference group: an Allow there says
	 * "train on this path". The same document's `*` group still gets its carve-out.
	 */
	public function test_endpoint_carve_out_skips_the_preference_group(): void {
		add_filter(
			'mmsar_registered_endpoints',
			static function ( $endpoints ) {
				$endpoints[] = array(
					'title' => 'Contact',
					'href'  => home_url( '/contact-api/' ),
				);
				return $endpoints;
			}
		);
		$robots = "User-agent: *\nDisallow: /\n\n"
			. MMSAR_Robots_Allow::training_preference_groups( true, '' );

		$out = MMSAR_Robots_Allow::filter( $robots, true );

		$this->assertStringContainsString( "User-agent: *\nAllow: /contact-api/\nDisallow: /\n", $out );
		$this->assertStringContainsString( "User-agent: __usage_ai-training\nDisallow: /\n", $out );
		$this->assertSame( 1, substr_count( $out, 'Allow: /contact-api/' ) );
	}
}
