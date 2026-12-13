<?php
/**
 * Saved endpoints that aren't published still appear in list-endpoints (1.78.0).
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
	) as $unpublished_test_fn => $unpublished_test_code
) {
	if ( ! function_exists( $unpublished_test_fn ) ) {
		eval( $unpublished_test_code ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- See above.
	}
}

/**
 * MMSAR_Registry::unpublished_reason() and unpublished_listing().
 */
final class UnpublishedEndpointsTest extends TestCase {

	protected function setUp(): void {
		wp_stub_reset();
	}

	/**
	 * A stored row as the settings form or set-endpoint saves it.
	 *
	 * @param array $changes Fields to change.
	 * @return array
	 */
	private function row( array $changes = array() ): array {
		return array_merge(
			array(
				'id'          => 'contact',
				'title'       => 'Contact',
				'href'        => 'https://example.com/contact',
				'description' => 'Send a message.',
				'surfaces'    => array( 'api_catalog', 'llms_txt' ),
			),
			$changes
		);
	}

	public function test_a_publishable_row_has_no_reason(): void {
		$this->assertSame( '', MMSAR_Registry::unpublished_reason( $this->row() ) );
	}

	/**
	 * @param array  $changes  What is wrong with the row.
	 * @param string $expected The reason reported.
	 */
	#[DataProvider( 'reasons' )]
	public function test_reason( array $changes, string $expected ): void {
		$this->assertSame( $expected, MMSAR_Registry::unpublished_reason( $this->row( $changes ) ) );
	}

	/**
	 * @return array<string, array{0: array, 1: string}>
	 */
	public static function reasons(): array {
		return array(
			'no documents ticked'      => array( array( 'surfaces' => array() ), 'no_documents' ),
			'surfaces key missing'     => array( array( 'surfaces' => null ), '' ), // Means all documents.
			'unknown documents only'   => array( array( 'surfaces' => array( 'nowhere' ) ), 'no_documents' ),
			'no title'                 => array( array( 'title' => '' ), 'no_title' ),
			'relative URL'             => array( array( 'href' => '/contact' ), 'invalid_url' ),
			'javascript URL'           => array( array( 'href' => 'javascript:alert(1)' ), 'invalid_url' ),
			'bad URL and no documents' => array(
				array(
					'href'     => '',
					'surfaces' => array(),
				),
				'invalid_url',
			),
		);
	}

	public function test_listing_is_shaped_like_a_published_entry(): void {
		$entry = MMSAR_Registry::unpublished_listing(
			$this->row(
				array(
					'surfaces' => array(),
					'methods'  => array( 'POST' ),
				)
			),
			'no_documents'
		);

		$this->assertSame(
			array( 'id', 'title', 'href', 'description', 'type', 'rel', 'methods', 'auth', 'queries', 'payment', 'managed_here', 'published_in', 'not_published' ),
			array_keys( $entry )
		);
		$this->assertSame( 'contact', $entry['id'] );
		$this->assertSame( array( 'POST' ), $entry['methods'] );
		$this->assertTrue( $entry['managed_here'] );
		$this->assertSame( array(), $entry['published_in'] );
		$this->assertSame( 'no_documents', $entry['not_published'] );
		$this->assertNull( $entry['payment'] );
	}

	public function test_listing_copes_with_missing_and_odd_fields(): void {
		$entry = MMSAR_Registry::unpublished_listing(
			array(
				'id'      => 'x',
				'title'   => array( 'not', 'a', 'string' ),
				'queries' => array( 'one', array( 'nested' ), 2 ),
			),
			'no_title'
		);

		$this->assertSame( '', $entry['title'] );
		$this->assertSame( '', $entry['href'] );
		$this->assertSame( array( 'one', '2' ), $entry['queries'] );
	}

	/**
	 * The ability appends unpublished stored rows and its schema names the new field.
	 */
	public function test_list_endpoints_lists_unpublished_rows(): void {
		$source = (string) file_get_contents( dirname( __DIR__ ) . '/includes/abilities.php' );
		$start  = strpos( $source, "'make-my-site-agent-ready/list-endpoints'," );
		$end    = strpos( $source, "'make-my-site-agent-ready/set-endpoint'", (int) $start );
		$block  = substr( $source, (int) $start, (int) $end - (int) $start );

		$this->assertStringContainsString( "'not_published' => array(", $block );
		$this->assertStringContainsString( "'enum'        => array( 'no_documents', 'no_title', 'invalid_url' ),", $block );
		$this->assertStringContainsString( 'MMSAR_Registry::unpublished_reason( $row )', $block );
		$this->assertStringContainsString( 'MMSAR_Registry::unpublished_listing( $row, $reason )', $block );
	}
}
