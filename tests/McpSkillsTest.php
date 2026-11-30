<?php
/**
 * Agent Skills over the MCP server (1.76.0).
 *
 * @package Make_My_Site_Agent_Ready
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/McpDispatchTest.php';

/**
 * skills/list, skills/get, skill:// reads, the capability, and the YAML.
 */
final class McpSkillsTest extends TestCase {

	protected function setUp(): void {
		wp_stub_reset();
		$GLOBALS['wpdb'] = new Mmsar_Dispatch_Test_Db();
		add_filter( 'mmsar_mcp_skills_enabled', static fn() => true );
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'], $GLOBALS['mmsar_test_bloginfo'] );
		remove_all_filters( 'mmsar_mcp_skills_enabled' );
		remove_all_filters( 'pre_http_request' );
		wp_stub_reset();
	}

	/**
	 * Parse a SKILL.md's front matter the way a YAML reader would, for the two shapes yaml() writes.
	 *
	 * @param string $bytes File.
	 * @return array<string,string>
	 */
	private static function parse_frontmatter( string $bytes ): array {
		self::assertSame( 1, preg_match( '/\A---\n(.*?)\n---\n/s', $bytes, $m ) );
		$out = array();
		foreach ( explode( "\n", $m[1] ) as $line ) {
			list( $key, $value ) = explode( ': ', $line, 2 );
			if ( '"' === $value[0] ) {
				$value = json_decode( $value );
			}
			$out[ $key ] = $value;
		}
		return $out;
	}

	public function test_discover_declares_the_extension_only_when_on(): void {
		$on = McpDispatchTest::dispatch( McpDispatchTest::modern( 'server/discover' ), McpDispatchTest::modern_request( 'server/discover' ) );
		$this->assertArrayHasKey( MMSAR_MCP_Skills::EXTENSION, $on['result']['capabilities']['extensions'] );
		$this->assertArrayHasKey( 'resources', $on['result']['capabilities'] );
		$this->assertStringContainsString( 'research-site-content', $on['result']['instructions'] );

		remove_all_filters( 'mmsar_mcp_skills_enabled' );
		add_filter( 'mmsar_mcp_skills_enabled', static fn() => false );
		$off = McpDispatchTest::dispatch( McpDispatchTest::modern( 'server/discover' ), McpDispatchTest::modern_request( 'server/discover' ) );
		$this->assertFalse( isset( $off['result']['capabilities']['extensions'][ MMSAR_MCP_Skills::EXTENSION ] ) );
		$this->assertStringNotContainsString( 'research-site-content', $off['result']['instructions'] );
	}

	public function test_list_entry_matches_the_bytes_served(): void {
		$list = McpDispatchTest::dispatch( McpDispatchTest::modern( 'skills/list' ), McpDispatchTest::modern_request( 'skills/list' ) );
		$this->assertArrayNotHasKey( 'error', $list );
		$this->assertSame( 'complete', $list['result']['resultType'] );
		$this->assertArrayHasKey( 'ttlMs', $list['result'] );
		$this->assertArrayHasKey( 'cacheScope', $list['result'] );
		$this->assertArrayNotHasKey( 'nextCursor', $list['result'] );
		$this->assertCount( 1, $list['result']['skills'] );

		$entry = $list['result']['skills'][0];
		$this->assertSame( 'skill://research-site-content/SKILL.md', $entry['uri'] );
		$this->assertSame( 'research-site-content', $entry['frontmatter']['name'] );
		$this->assertSame( 'research-site-content', explode( '/', substr( $entry['uri'], 8 ) )[0] );

		$read  = McpDispatchTest::dispatch( McpDispatchTest::modern( 'resources/read', array( 'uri' => $entry['uri'] ) ), McpDispatchTest::modern_request( 'resources/read', $entry['uri'] ) );
		$bytes = $read['result']['contents'][0]['text'];
		$this->assertSame( 'text/markdown', $read['result']['contents'][0]['mimeType'] );
		$this->assertSame( $entry['frontmatter'], self::parse_frontmatter( $bytes ) );
		$this->assertCount( 1, $entry['resources'] );
		$this->assertSame( $entry['uri'], $entry['resources'][0]['uri'] );
		$this->assertSame( strlen( $bytes ), $entry['resources'][0]['size'] );
		$this->assertSame( 'sha256:' . hash( 'sha256', $bytes ), $entry['resources'][0]['digest'] );
		$this->assertMatchesRegularExpression( '/\Asha256:[0-9a-f]{64}\z/', $entry['resources'][0]['digest'] );

		$get = McpDispatchTest::dispatch( McpDispatchTest::modern( 'skills/get', array( 'uri' => $entry['uri'] ) ), McpDispatchTest::modern_request( 'skills/get' ) );
		$this->assertSame( $entry, $get['result']['skill'] );
		$this->assertArrayHasKey( 'ttlMs', $get['result'] );
	}

	public function test_unknown_or_malformed_uris_are_invalid_params(): void {
		foreach ( array( 'skill://../SKILL.md', 'skill://research-site-content/other.md', 'skill://fetch-content-as-markdown/SKILL.md', 'https://example.com/SKILL.md', '' ) as $uri ) {
			$get = McpDispatchTest::dispatch( McpDispatchTest::modern( 'skills/get', array( 'uri' => $uri ) ), McpDispatchTest::modern_request( 'skills/get' ) );
			$this->assertSame( -32602, $get['error']['code'], $uri );
		}
	}

	public function test_legacy_era_and_off_are_unknown_methods(): void {
		$legacy = McpDispatchTest::dispatch(
			array(
				'jsonrpc' => '2.0',
				'id'      => 3,
				'method'  => 'skills/list',
			)
		);
		$this->assertSame( -32601, $legacy['error']['code'] );

		remove_all_filters( 'mmsar_mcp_skills_enabled' );
		add_filter( 'mmsar_mcp_skills_enabled', static fn() => false );
		$off = McpDispatchTest::dispatch( McpDispatchTest::modern( 'skills/list' ), McpDispatchTest::modern_request( 'skills/list' ) );
		$this->assertSame( -32601, $off['error']['code'] );
	}

	public function test_reading_a_skill_makes_no_http_request(): void {
		$calls = 0;
		add_filter(
			'pre_http_request',
			static function () use ( &$calls ) {
				++$calls;
				return array();
			}
		);
		$uri  = MMSAR_MCP_Skills::uri( MMSAR_MCP_Skills::RESEARCH );
		$read = McpDispatchTest::dispatch( McpDispatchTest::modern( 'resources/read', array( 'uri' => $uri ) ), McpDispatchTest::modern_request( 'resources/read', $uri ) );
		$this->assertArrayHasKey( 'contents', $read['result'] );
		$this->assertSame( 0, $calls );
	}

	public function test_awkward_site_name_round_trips(): void {
		$skills = MMSAR_MCP_Skills::definitions( "Miriam's \"Lab\": notes #1 \\ end", array() );
		$skill  = $skills[ MMSAR_MCP_Skills::RESEARCH ];
		$this->assertSame( $skill['frontmatter'], self::parse_frontmatter( MMSAR_MCP_Skills::file_bytes( $skill ) ) );
		$this->assertStringContainsString( "Miriam's \"Lab\": notes #1 \\ end's published content", $skill['frontmatter']['description'] );
		$this->assertLessThanOrEqual( 1024, mb_strlen( $skill['frontmatter']['description'] ) );
		$long = MMSAR_MCP_Skills::definitions( str_repeat( 'x', 5000 ), array() );
		$this->assertLessThanOrEqual( 1024, mb_strlen( $long[ MMSAR_MCP_Skills::RESEARCH ]['frontmatter']['description'] ) );
	}

	public function test_switching_a_resource_off_changes_the_text_and_digest(): void {
		$all  = MMSAR_MCP_Skills::definitions( 'Site', array( 'llms_txt' => true, 'llms_full_txt' => true ) );
		$none = MMSAR_MCP_Skills::definitions( 'Site', array() );
		$a    = MMSAR_MCP_Skills::entry( MMSAR_MCP_Skills::RESEARCH, $all[ MMSAR_MCP_Skills::RESEARCH ] );
		$b    = MMSAR_MCP_Skills::entry( MMSAR_MCP_Skills::RESEARCH, $none[ MMSAR_MCP_Skills::RESEARCH ] );
		$this->assertNotSame( $a['resources'][0]['digest'], $b['resources'][0]['digest'] );
		$this->assertStringContainsString( 'llms-full.txt', $all[ MMSAR_MCP_Skills::RESEARCH ]['body'] );
		$this->assertStringNotContainsString( 'llms-full.txt', $none[ MMSAR_MCP_Skills::RESEARCH ]['body'] );
		// Numbering stays continuous when a line drops out.
		foreach ( array( $all, $none ) as $set ) {
			preg_match_all( '/^(\d+)\. /m', $set[ MMSAR_MCP_Skills::RESEARCH ]['body'], $m );
			$this->assertSame( range( 1, count( $m[1] ) ), array_map( 'intval', $m[1] ) );
		}
	}

	public function test_skills_get_is_logged_by_name(): void {
		$detail = new ReflectionMethod( 'MMSAR_MCP', 'log_detail' );
		$detail->setAccessible( true );
		$this->assertSame( 'skills/get: research-site-content', $detail->invoke( null, 'skills/get', array( 'uri' => 'skill://research-site-content/SKILL.md' ) ) );
		$this->assertSame( 'skills/get: (unknown skill)', $detail->invoke( null, 'skills/get', array( 'uri' => 'skill://evil<script>/SKILL.md' ) ) );
		$this->assertSame( 'skills/list', $detail->invoke( null, 'skills/list', array() ) );
	}
}
