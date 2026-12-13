<?php
/**
 * The confirmation question for delete-endpoint (1.78.0), shown by ms-wp-abilities' gate.
 *
 * @package Make_My_Site_Agent_Ready
 */

use PHPUnit\Framework\TestCase;

/**
 * MMSAR_Registry::removal_question() and the ability's confirmation meta.
 */
final class DeleteEndpointConfirmationTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		wp_stub_reset();
	}

	public function test_names_the_endpoint_its_url_and_documents(): void {
		$row = array(
			'id'    => 'search',
			'title' => 'Site search',
			'href'  => 'https://example.com/wp-json/search',
		);
		$this->assertSame(
			'Remove the endpoint "Site search" (https://example.com/wp-json/search) from the settings page? It is listed in api-catalog, llms.txt and will stop appearing there. This can\'t be undone.',
			MMSAR_Registry::removal_question( 'search', $row, false, array( 'api-catalog', 'llms.txt' ) )
		);
	}

	public function test_says_when_it_is_listed_nowhere(): void {
		$row = array(
			'id'    => 'search',
			'title' => 'Site search',
			'href'  => 'https://example.com/s',
		);
		$this->assertStringEndsWith(
			"It isn't listed in any document right now. This can't be undone.",
			MMSAR_Registry::removal_question( 'search', $row, false, array() )
		);
	}

	public function test_falls_back_to_the_url_then_the_id(): void {
		$no_title = array(
			'id'   => 'x',
			'href' => 'https://example.com/x',
		);
		$this->assertStringStartsWith( 'Remove the endpoint "https://example.com/x" from', MMSAR_Registry::removal_question( 'x', $no_title, false, array() ) );
		$this->assertStringStartsWith( 'Remove the endpoint "x" from', MMSAR_Registry::removal_question( 'x', array( 'id' => 'x' ), false, array() ) );
	}

	public function test_unknown_and_code_registered_ids_say_it_will_fail(): void {
		$this->assertStringContainsString( 'No endpoint with that id', MMSAR_Registry::removal_question( 'nope', null, false, array() ) );
		$this->assertStringContainsString( 'registered it in code', MMSAR_Registry::removal_question( 'plugin-api', null, true, array() ) );
		$this->assertStringNotContainsString( "can't be undone", MMSAR_Registry::removal_question( 'nope', null, false, array() ) );
	}

	public function test_text_is_one_plain_line(): void {
		$row = array(
			'id'    => 'x',
			'title' => "Two\nlines\twith   spaces",
			'href'  => 'https://example.com/x',
		);
		$question = MMSAR_Registry::removal_question( "x\n", $row, false, array( 'llms.txt' ) );
		$this->assertStringNotContainsString( "\n", $question );
		$this->assertStringContainsString( '"Two lines with spaces"', $question );
	}

	/**
	 * The registration carries the meta the gate reads, naming a builder that exists.
	 */
	public function test_delete_endpoint_is_tagged_for_confirmation(): void {
		$source = (string) file_get_contents( dirname( __DIR__ ) . '/includes/abilities.php' );
		$start  = strpos( $source, "'make-my-site-agent-ready/delete-endpoint'," );
		$end    = strpos( $source, "'make-my-site-agent-ready/regenerate-files'", (int) $start );
		$this->assertNotFalse( $start );
		$this->assertNotFalse( $end );
		$block = substr( $source, (int) $start, (int) $end - (int) $start );

		$this->assertMatchesRegularExpression( "/'confirmation'\s*=>\s*array\(\s*'message'\s*=>\s*'mmsar_confirm_message_delete_endpoint',\s*'irreversible'\s*=>\s*false,/", $block );
		$this->assertStringContainsString( 'function mmsar_confirm_message_delete_endpoint(', $source );
	}
}
