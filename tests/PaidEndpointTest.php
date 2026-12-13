<?php
/**
 * Paid endpoints in the registry: the optional `payment` key, and how a paid endpoint is
 * described in llms.txt and SKILL.md. The plugin takes no payment itself; it only says that an
 * endpoint answers 402 until paid, as the code that registered it describes.
 *
 * @package Make_My_Site_Agent_Ready
 */

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// Just enough of WordPress for the registry. Declared through eval() so static analysis keeps
// reading WordPress's own signatures, which the plugin code is checked against.
foreach (
	array(
		'esc_url_raw'    => 'function esc_url_raw( $url ) { return (string) $url; }',
		'sanitize_title' => 'function sanitize_title( $title ) { return trim( preg_replace( "/[^a-z0-9]+/", "-", strtolower( (string) $title ) ), "-" ); }',
	) as $paid_test_fn => $paid_test_code
) {
	if ( ! function_exists( $paid_test_fn ) ) {
		eval( $paid_test_code ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- See above.
	}
}

/**
 * MMSAR_Registry::payment(), payment_summary() and the two markdown surfaces.
 */
final class PaidEndpointTest extends TestCase {

	protected function setUp(): void {
		wp_stub_reset();
	}

	protected function tearDown(): void {
		remove_all_filters( 'mmsar_registered_endpoints' );
		wp_stub_reset();
	}

	/**
	 * Registers endpoints through the public filter, the way a payment plugin would.
	 *
	 * @param array[] $endpoints Descriptors to add.
	 */
	private function register( array $endpoints ): void {
		add_filter(
			'mmsar_registered_endpoints',
			static function ( $existing ) use ( $endpoints ) {
				return array_merge( $existing, $endpoints );
			}
		);
	}

	/**
	 * @param mixed      $raw      What the registering code sent.
	 * @param array|null $expected What is kept.
	 */
	#[DataProvider( 'payments' )]
	public function test_payment_is_cleaned( $raw, $expected ): void {
		$this->assertSame( $expected, MMSAR_Registry::payment( $raw ) );
	}

	/**
	 * @return array<string, array{0:mixed,1:array|null}>
	 */
	public static function payments(): array {
		$empty = array(
			'protocols'   => array(),
			'amount'      => '',
			'currency'    => '',
			'unit'        => '',
			'details_url' => '',
		);
		return array(
			'not set'                  => array( null, null ),
			'false'                    => array( false, null ),
			'empty array'              => array( array(), null ),
			// "Paid, details in the 402": every field empty, but paid.
			'true'                     => array( true, $empty ),
			'full'                     => array(
				array(
					'protocols'   => array( 'x402', 'MPP' ),
					'amount'      => '0.01',
					'currency'    => 'usdc',
					'unit'        => 'request',
					'details_url' => 'https://example.com/pricing',
				),
				array(
					'protocols'   => array( 'x402', 'mpp' ),
					'amount'      => '0.01',
					'currency'    => 'USDC',
					'unit'        => 'request',
					'details_url' => 'https://example.com/pricing',
				),
			),
			// A malformed field is dropped, never the paid marker: the endpoint still answers 402.
			'bad fields still paid'    => array(
				array(
					'protocols' => array( 'x402', 'bad protocol', array( 'nested' ), 'x402' ),
					'amount'    => '1e-2',
					'currency'  => 'U$D',
				),
				array_merge( $empty, array( 'protocols' => array( 'x402' ) ) ),
			),
			'one protocol as a string' => array( array( 'protocols' => 'x402' ), array_merge( $empty, array( 'protocols' => array( 'x402' ) ) ) ),
			'float amount'             => array( array( 'amount' => 0.01 ), array_merge( $empty, array( 'amount' => '0.01' ) ) ),
			'tiny float, no exponent'  => array( array( 'amount' => 0.00001 ), array_merge( $empty, array( 'amount' => '0.00001' ) ) ),
			'integer amount'           => array( array( 'amount' => 2 ), array_merge( $empty, array( 'amount' => '2' ) ) ),
			'negative amount dropped'  => array( array( 'amount' => '-1' ), $empty ),
			'amount with a newline'    => array( array( 'amount' => "0.01\n" ), array_merge( $empty, array( 'amount' => '0.01' ) ) ),
			'protocols capped at five' => array(
				array( 'protocols' => array( 'a', 'b', 'c', 'd', 'e', 'f' ) ),
				array_merge( $empty, array( 'protocols' => array( 'a', 'b', 'c', 'd', 'e' ) ) ),
			),
			'unit flattened'           => array( array( 'unit' => "<b>1,000</b>\nrows" ), array_merge( $empty, array( 'unit' => '1,000 rows' ) ) ),
		);
	}

	/**
	 * @param mixed  $payment  Raw payment value.
	 * @param string $expected The shared one-line summary.
	 */
	#[DataProvider( 'summaries' )]
	public function test_summary_states_only_what_was_given( $payment, string $expected ): void {
		$endpoint = array( 'payment' => MMSAR_Registry::payment( $payment ) );
		$this->assertSame( $expected, MMSAR_Registry::payment_summary( $endpoint ) );
	}

	/**
	 * @return array<string, array{0:mixed,1:string}>
	 */
	public static function summaries(): array {
		return array(
			'free'               => array( null, '' ),
			'paid, no details'   => array( true, 'Paid (HTTP 402).' ),
			'protocol only'      => array( array( 'protocols' => array( 'x402' ) ), 'Paid via x402 (HTTP 402).' ),
			'two protocols'      => array( array( 'protocols' => array( 'x402', 'mpp' ) ), 'Paid via x402 or mpp (HTTP 402).' ),
			'three protocols'    => array( array( 'protocols' => array( 'x402', 'mpp', 'acp' ) ), 'Paid via x402, mpp or acp (HTTP 402).' ),
			// No unit given, so no "per request" is invented.
			'amount, no unit'    => array( array( 'amount' => '0.5' ), 'Paid: 0.5 (HTTP 402).' ),
			'everything'         => array(
				array(
					'protocols'   => array( 'x402' ),
					'amount'      => '0.01',
					'currency'    => 'USDC',
					'unit'        => 'request',
					'details_url' => 'https://example.com/pricing',
				),
				'Paid: 0.01 USDC per request, via x402 (HTTP 402). Pricing: https://example.com/pricing',
			),
		);
	}

	public function test_normalize_carries_payment_and_free_endpoints_get_null(): void {
		$free = MMSAR_Registry::normalize(
			array(
				'title' => 'Contact',
				'href'  => 'https://example.com/contact',
			)
		);
		$paid = MMSAR_Registry::normalize(
			array(
				'title'   => 'Plugin trends',
				'href'    => 'https://example.com/plugin-trends',
				'payment' => array( 'protocols' => array( 'x402' ) ),
			)
		);
		$this->assertNotNull( $free );
		$this->assertNotNull( $paid );
		$this->assertNull( $free['payment'] );
		$this->assertSame( array( 'x402' ), $paid['payment']['protocols'] );
	}

	/**
	 * The settings form and set-endpoint can't mark an endpoint as paid: only code that can take
	 * the payment may say an endpoint needs one.
	 */
	public function test_stored_rows_never_carry_payment(): void {
		$rows = MMSAR_Registry::sanitize_rows(
			array(
				array(
					'title'    => 'Plugin trends',
					'href'     => 'https://example.com/plugin-trends',
					'surfaces' => array( 'llms_txt' ),
					'payment'  => array( 'protocols' => array( 'x402' ) ),
				),
			)
		);
		$this->assertArrayNotHasKey( 'payment', $rows[0] );
		$published = MMSAR_Registry::normalize( $rows[0] );
		$this->assertNotNull( $published );
		$this->assertNull( $published['payment'] );
	}

	public function test_llms_txt_marks_the_paid_endpoint_only(): void {
		$this->register(
			array(
				array(
					'title'       => 'Plugin trends',
					'href'        => 'https://example.com/plugin-trends',
					'description' => 'Daily install counts for a plugin',
					'methods'     => array( 'GET' ),
					'type'        => 'application/json',
					'payment'     => array(
						'protocols'   => array( 'x402' ),
						'amount'      => '0.01',
						'currency'    => 'USDC',
						'unit'        => 'request',
						'details_url' => 'https://example.com/pricing',
					),
				),
				array(
					'title'   => 'Contact',
					'href'    => 'https://example.com/contact',
					'methods' => array( 'POST' ),
				),
			)
		);

		$section = MMSAR_Registry::llms_txt_section();

		$this->assertStringContainsString(
			'- [Plugin trends](https://example.com/plugin-trends): Daily install counts for a plugin (GET · application/json · paid: 0.01 USDC per request, via x402 (HTTP 402), pricing: https://example.com/pricing)',
			$section
		);
		$this->assertStringContainsString( "- [Contact](https://example.com/contact) (POST)\n", $section );
		$this->assertSame( 1, substr_count( $section, 'paid' ) );
	}

	public function test_skill_md_tells_the_agent_what_a_402_means(): void {
		$this->register(
			array(
				array(
					'title'   => 'Plugin trends',
					'href'    => 'https://example.com/plugin-trends',
					'methods' => array( 'GET' ),
					'payment' => true,
				),
			)
		);

		$this->assertStringContainsString(
			'- **Plugin trends** — `GET https://example.com/plugin-trends`. Paid (HTTP 402). Without payment it answers 402 Payment Required with instructions; pay as they say and retry.',
			MMSAR_Registry::skill_md_section()
		);
	}

	/**
	 * A pricing URL can't smuggle markdown link syntax into SKILL.md.
	 */
	public function test_skill_md_escapes_the_pricing_url(): void {
		$this->register(
			array(
				array(
					'title'   => 'Data',
					'href'    => 'https://example.com/data',
					'payment' => array( 'details_url' => 'https://example.com/p?[x](https://evil.example)' ),
				),
			)
		);

		$section = MMSAR_Registry::skill_md_section();
		$this->assertStringContainsString( 'Pricing: https://example.com/p?\[x\](https://evil.example)', $section );
		$this->assertStringNotContainsString( '[x](', $section );
	}
}
