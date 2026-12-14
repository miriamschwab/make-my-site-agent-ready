<?php
/**
 * llms.txt v2.1 structure (1.79.0) and the X-Markdown-Tokens estimate.
 *
 * llms.txt v2.1 (November 2026) allows `###` subheadings, paragraphs and lists only in the top
 * section, before the first `##`, and a `##` section holds one optional summary paragraph and a
 * list whose items each start with a link. The "When to use this" block used to be a `##` section
 * holding two paragraphs and a `###`, and "For agents" had two items that didn't start with a link.
 *
 * @package Make_My_Site_Agent_Ready
 */

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'mmsar_feature_enabled' ) ) {
	/**
	 * The suite's shared stub (see McpDispatchTest): only the agent log is on.
	 *
	 * @param string $feature Feature key.
	 * @return bool
	 */
	function mmsar_feature_enabled( $feature ) {
		return 'agent_log' === $feature;
	}
}

if ( ! function_exists( 'get_bloginfo' ) ) {
	/**
	 * Test stub, as McpDispatchTest defines it.
	 *
	 * @param string $show Field.
	 * @return string
	 */
	function get_bloginfo( $show = '' ) {
		$values = isset( $GLOBALS['mmsar_test_bloginfo'] ) ? $GLOBALS['mmsar_test_bloginfo'] : array();
		return isset( $values[ $show ] ) ? $values[ $show ] : '';
	}
}

/**
 * The top section and the "For agents" section, and the token estimate.
 */
final class LlmsTxtStructureAndTokensTest extends TestCase {

	protected function setUp(): void {
		wp_stub_reset();
		$GLOBALS['mmsar_test_bloginfo'] = array( 'name' => 'Example' );
		update_option( 'mmsar_when_to_use', "Use this site for questions about Example.\n\nNot a general reference." );
	}

	/**
	 * Calls a private static method of MMSAR_LLMs_Txt.
	 *
	 * @param string $method Method.
	 * @return mixed
	 */
	private function call( $method ) {
		$ref = new ReflectionMethod( 'MMSAR_LLMs_Txt', $method );
		$ref->setAccessible( true );
		return $ref->invoke( null );
	}

	/**
	 * The block sits in the top section: `###` headings only, nothing that would end it.
	 *
	 * The suite's shared mmsar_feature_enabled() stub turns on only the agent log, so this runs
	 * with Markdown, llms-full.txt and the MCP server off. The "For agents" list and the features-on
	 * wording are checked against the generated file on the Local clone instead.
	 */
	public function test_when_to_use_is_top_section_with_no_level_two_heading(): void {
		$lines = $this->call( 'when_to_use_lines' );
		$this->assertContains( '### When to use this', $lines );
		$this->assertContains( '### How to call it', $lines );
		foreach ( $lines as $line ) {
			$this->assertDoesNotMatchRegularExpression( '/^#{1,2} /', $line, 'A `#` or `##` heading here would end the top section.' );
		}
	}

	public function test_how_to_call_it_does_not_offer_md_when_markdown_is_off(): void {
		$this->assertFalse( mmsar_feature_enabled( 'markdown' ), 'The shared stub is expected to leave Markdown off.' );
		$text = implode( "\n", $this->call( 'when_to_use_lines' ) );
		$this->assertStringNotContainsString( '.md', $text );
		$this->assertStringContainsString( 'fetch the pages it lists', $text );
	}

	public function test_token_estimate_is_characters_over_four_rounded_up(): void {
		$this->assertSame( 0, MMSAR_Markdown_Tokens::estimate( '' ) );
		$this->assertSame( 1, MMSAR_Markdown_Tokens::estimate( 'abc' ) );
		$this->assertSame( 1, MMSAR_Markdown_Tokens::estimate( 'abcd' ) );
		$this->assertSame( 2, MMSAR_Markdown_Tokens::estimate( 'abcde' ) );
		// Characters, not bytes: eight Hebrew letters are sixteen bytes in UTF-8.
		$this->assertSame( 2, MMSAR_Markdown_Tokens::estimate( 'שלוםשלום' ) );
	}

	public function test_token_estimate_can_be_replaced_by_a_filter(): void {
		add_filter( 'mmsar_markdown_tokens', static fn( $count, $text ) => 42, 10, 2 );
		$this->assertSame( 42, MMSAR_Markdown_Tokens::estimate( 'anything' ) );
	}
}
