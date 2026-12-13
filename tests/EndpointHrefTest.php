<?php
/**
 * How a URL typed without a scheme is completed before storage (1.78.0).
 *
 * @package Make_My_Site_Agent_Ready
 */

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// Just enough of WordPress for the registry, as in PaidEndpointTest. Declared through eval() so
// static analysis keeps reading WordPress's own signatures.
foreach (
	array(
		'esc_url_raw'    => 'function esc_url_raw( $url ) { return (string) $url; }',
		'sanitize_title' => 'function sanitize_title( $title ) { return trim( preg_replace( "/[^a-z0-9]+/", "-", strtolower( (string) $title ) ), "-" ); }',
	) as $href_test_fn => $href_test_code
) {
	if ( ! function_exists( $href_test_fn ) ) {
		eval( $href_test_code ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- See above.
	}
}

/**
 * MMSAR_Registry::complete_href() and its use in sanitize_rows().
 */
final class EndpointHrefTest extends TestCase {

	protected function setUp(): void {
		wp_stub_reset();
		$GLOBALS['wp_stub_home_url'] = 'https://example.com';
	}

	protected function tearDown(): void {
		wp_stub_reset();
	}

	/**
	 * @param string $typed    What was typed.
	 * @param string $expected What is stored.
	 */
	#[DataProvider( 'hrefs' )]
	public function test_complete_href( string $typed, string $expected ): void {
		$this->assertSame( $expected, MMSAR_Registry::complete_href( $typed ) );
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function hrefs(): array {
		return array(
			'path on this site'       => array( '/wp-json/x/v1/contact', 'https://example.com/wp-json/x/v1/contact' ),
			'root path'               => array( '/', 'https://example.com/' ),
			'path with query'         => array( '/search?q=a', 'https://example.com/search?q=a' ),
			'protocol-relative'       => array( '//cdn.example.org/x', 'https://cdn.example.org/x' ),
			'bare domain'             => array( 'example.org', 'https://example.org' ),
			'bare domain with path'   => array( 'example.org/api', 'https://example.org/api' ),
			'full URL unchanged'      => array( 'https://example.org/a', 'https://example.org/a' ),
			'http URL unchanged'      => array( 'http://example.org/a', 'http://example.org/a' ),
			'other scheme unchanged'  => array( 'javascript:alert(1)', 'javascript:alert(1)' ),
			'dotless word left alone' => array( 'contact', 'contact' ),
			'dotless path left alone' => array( 'relative-path/x', 'relative-path/x' ),
			'dot only in path'        => array( 'contact/file.json', 'contact/file.json' ),
			'trailing dot only'       => array( 'contact.', 'contact.' ),
			'sentence left alone'     => array( 'see the docs', 'see the docs' ),
			'empty'                   => array( '', '' ),
		);
	}

	public function test_a_stored_path_publishes_on_this_site(): void {
		$rows = MMSAR_Registry::sanitize_rows(
			array(
				array(
					'title'    => 'Contact',
					'href'     => '/contact',
					'surfaces' => array( 'llms_txt' ),
				),
			)
		);

		$this->assertSame( 'https://example.com/contact', $rows[0]['href'] );
		$this->assertNotNull( MMSAR_Registry::normalize( $rows[0] ) );
	}

	/**
	 * WordPress's esc_url_raw() prepends http:// to a value with no scheme; normalize() must refuse
	 * such a value before that happens. The stub here doesn't prepend, so check by source too.
	 */
	public function test_normalize_requires_a_scheme_before_escaping(): void {
		foreach ( array( 'contact', 'example.org/api', '//cdn.example.org/x', '/contact', 'ftp://example.org/x' ) as $href ) {
			$this->assertNull(
				MMSAR_Registry::normalize(
					array(
						'title' => 'T',
						'href'  => $href,
					)
				),
				$href
			);
		}
		$this->assertNotNull(
			MMSAR_Registry::normalize(
				array(
					'title' => 'T',
					'href'  => 'HTTPS://example.org/x',
				)
			)
		);

		$source = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-mmsar-registry.php' );
		$check  = strpos( $source, "preg_match( '#^https?://#i', \$raw_href )" );
		$escape = strpos( $source, 'esc_url_raw( $raw_href' );
		$this->assertNotFalse( $check );
		$this->assertNotFalse( $escape );
		$this->assertLessThan( $escape, $check );
	}

	public function test_a_dotless_value_is_kept_but_not_published(): void {
		$rows = MMSAR_Registry::sanitize_rows(
			array(
				array(
					'title'    => 'Contact',
					'href'     => 'relative-path',
					'surfaces' => array( 'llms_txt' ),
				),
			)
		);

		$this->assertSame( 'relative-path', $rows[0]['href'] );
		$this->assertNull( MMSAR_Registry::normalize( $rows[0] ) );
		$this->assertSame( 'invalid_url', MMSAR_Registry::unpublished_reason( $rows[0] ) );
	}
}
