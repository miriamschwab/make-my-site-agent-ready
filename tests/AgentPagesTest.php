<?php
/**
 * The Pages tab (1.80.0): every stored form of a page counts as that page, the figures are added up
 * as the screen says, and the Logs links select the same rows. Also the two attribution fixes that
 * shipped with it.
 *
 * @package Make_My_Site_Agent_Ready
 */

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}

/**
 * Per-page agent activity.
 */
final class AgentPagesTest extends TestCase {

	/**
	 * Clean state per test.
	 */
	protected function setUp(): void {
		wp_stub_reset();
	}

	/**
	 * Leave globals as found.
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
	}

	/**
	 * Stored and typed forms, and the page each one is.
	 *
	 * @return array
	 */
	public static function forms(): array {
		return array(
			'permalink'             => array( '/about/', '/about/' ),
			'no trailing slash'     => array( '/about', '/about/' ),
			'query'                 => array( '/about/?utm_source=chatgpt.com', '/about/' ),
			'query, no slash'       => array( '/about?nc=1', '/about/' ),
			'markdown'              => array( '/about.md', '/about/' ),
			'json-ld'               => array( '/about.jsonld', '/about/' ),
			'markdown with a query' => array( '/about.md?x=1', '/about/' ),
			'child page'            => array( '/plugins/a.b/', '/plugins/a.b/' ),
			'front page'            => array( '/', '/' ),
			'front page with query' => array( '/?utm_source=x', '/' ),
			'front page markdown'   => array( '/index.md', '/' ),
			'embed is its own'      => array( '/about/embed/', '/about/embed/' ),
			'non-latin'             => array( '/café/', '/café/' ),
			'md inside a slug'      => array( '/readme.md-explained/', '/readme.md-explained/' ),
		);
	}

	/**
	 * @param string $value    Stored or typed value.
	 * @param string $expected Canonical path.
	 */
	#[DataProvider( 'forms' )]
	public function test_canonical_path( string $value, string $expected ): void {
		$this->assertSame( $expected, MMSAR_Agent_Pages::canonical_path( $value ) );
		// Whatever is stored for a page, its path is among the variants looked for.
		$stored = (string) strtok( $value, '?' );
		$this->assertContains( $stored, MMSAR_Agent_Pages::variants( $expected ) );
	}

	/**
	 * A path too long for the column is looked for as it was stored.
	 */
	public function test_long_paths_match_their_stored_form(): void {
		$path = '/' . str_repeat( 'a', 200 ) . '/';
		$this->assertContains( MMSAR_Agent_Log::fit_detail( $path ), MMSAR_Agent_Pages::variants( $path ) );
	}

	/**
	 * What may be typed or passed in as an address.
	 */
	public function test_path_from_input(): void {
		$host = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$this->assertSame( '/about/', MMSAR_Agent_Pages::path_from_input( ' /about ' ) );
		$this->assertSame( '/about/', MMSAR_Agent_Pages::path_from_input( 'https://' . $host . '/about/?a=1#b' ) );
		$this->assertSame( '/about/', MMSAR_Agent_Pages::path_from_input( 'https://www.' . $host . '/about.md' ) );
		$this->assertSame( '', MMSAR_Agent_Pages::path_from_input( 'https://elsewhere.example/about/' ) );
		$this->assertSame( '', MMSAR_Agent_Pages::path_from_input( 'About me' ) );
	}

	/**
	 * Nothing typed is no page, not the front page: the tab opens on its list.
	 */
	public function test_resolve_nothing(): void {
		$this->assertSame( '', MMSAR_Agent_Pages::resolve( '  ' )['path'] );
	}

	/**
	 * Only rows about a page link to the Pages tab.
	 */
	public function test_path_for_row(): void {
		$this->assertSame( '/about/', MMSAR_Agent_Pages::path_for_row( 'HTML page view (Accept: */*)', '/about/?x=1' ) );
		$this->assertSame( '/about/', MMSAR_Agent_Pages::path_for_row( 'Markdown (.md URL)', '/about/' ) );
		$this->assertSame( '/about/', MMSAR_Agent_Pages::path_for_row( 'JSON-LD (.jsonld URL)', '/about/' ) );
		$this->assertSame( '', MMSAR_Agent_Pages::path_for_row( 'HTML page view (no Accept)', '/robots.txt' ) );
		$this->assertSame( '', MMSAR_Agent_Pages::path_for_row( '404 (JSON)', '/about.md' ) );
		$this->assertSame( '', MMSAR_Agent_Pages::path_for_row( 'MCP JSON-RPC', 'tools/list' ) );
	}

	/**
	 * One grouped row.
	 *
	 * @param string $day      Day.
	 * @param string $format   Format.
	 * @param string $agent    Agent.
	 * @param string $verified Verdict.
	 * @param int    $n        Visits.
	 * @param string $client   Client type.
	 * @param string $asked    Path asked for.
	 * @return array
	 */
	private static function row( $day, $format, $agent, $verified, $n, $client = 'crawler', $asked = '/a/' ): array {
		return array(
			'day'         => $day,
			'format'      => $format,
			'asked'       => $asked,
			'agent'       => $agent,
			'verified'    => $verified,
			'client_type' => $client,
			'n'           => $n,
			'last'        => $day . ' 10:00:00',
		);
	}

	/**
	 * The figures on the screen.
	 */
	public function test_compute(): void {
		$rows = array(
			self::row( '2026-12-28', 'html', 'GPTBot', 'verified', 4 ),
			self::row( '2026-12-27', 'markdown', 'GPTBot', 'verified', 2 ),
			self::row( '2026-12-20', 'html', 'GPTBot', 'failed', 3 ),
			self::row( '2026-12-20', 'mcp', 'Claude-User', 'verified', 1 ),
			self::row( '2026-12-21', 'markdown', 'Claude-User (claude-code)', 'client', 1, 'http' ),
			self::row( '2026-12-21', 'html', 'Googlebot', 'verified', 9 ),
			self::row( '2026-12-21', 'html', 'Mozilla/5.0 Chrome/141', 'unclaimed', 7, 'browser' ),
			self::row( '2026-12-21', 'html', 'curl/8', 'unclaimed', 2, 'http' ),
			self::row( '2026-12-22', 'notfound', 'GPTBot', 'verified', 5, 'crawler', '/a.md' ),
			self::row( '2026-12-22', 'notfound', 'GPTBot', 'verified', 5, 'crawler', '/' ),
			self::row( '2026-12-22', '', 'GPTBot', 'verified', 50 ),
			self::row( '2026-11-28', 'html', 'GPTBot', 'verified', 100 ),
		);
		$ctx  = array(
			'start'         => '2026-11-29',
			'today'         => '2026-12-28',
			'people_logged' => true,
		);
		$d    = MMSAR_Agent_Pages::compute( $rows, $ctx );

		$this->assertSame( 'day', $d['unit'] );
		$this->assertCount( 30, $d['mix']['daily'] );
		$this->assertSame(
			array(
				'people' => 7,
				'agents' => 8,
				'known'  => 9,
				'rest'   => 5,
			),
			$d['mix']['totals']
		);
		$this->assertSame(
			array(
				'agents'   => 3,
				'visits'   => 8,
				'markdown' => 3,
			),
			$d['ai']
		);
		$this->assertSame( 3, $d['spoofed'] );
		$this->assertSame( array( '/a.md' => 5 ), $d['notfound'] );
		$this->assertSame( array( 'ai-assistant', 'ai-training', 'search-engine' ), array_column( $d['groups'], 'category' ) );
		$this->assertSame( array( 'Claude Code', 'Claude-User' ), array_column( $d['groups'][0]['bots'], 'name' ) );
		$gpt = $d['groups'][1]['bots'][0];
		$this->assertSame( 6, $gpt['n'], 'Falsely named visits are not the bot\'s.' );
		$this->assertSame( array( 4, 2, 0, 0 ), array_values( $gpt['formats'] ) );
		$this->assertSame( 'verified', $gpt['identity'] );
		$this->assertSame( '2026-12-28 10:00:00', $gpt['last'] );

		$ctx['people_logged'] = false;
		$this->assertSame( array( 'agents', 'known', 'rest' ), MMSAR_Agent_Pages::compute( $rows, $ctx )['mix']['groups'] );
	}

	/**
	 * Longer periods are drawn by week, the newest week full and the oldest short.
	 */
	public function test_weekly_bars(): void {
		$d = MMSAR_Agent_Pages::compute(
			array(
				self::row( '2026-12-28', 'html', 'GPTBot', 'verified', 1 ),
				self::row( '2026-12-22', 'html', 'GPTBot', 'verified', 2 ),
				self::row( '2026-12-21', 'html', 'GPTBot', 'verified', 4 ),
				self::row( '2026-09-30', 'html', 'GPTBot', 'verified', 8 ),
			),
			array(
				'start'         => '2026-09-30',
				'today'         => '2026-12-28',
				'people_logged' => true,
			)
		);
		$this->assertSame( 'week', $d['unit'] );
		$this->assertCount( 13, $d['mix']['daily'] );
		$this->assertSame( 3, $d['mix']['daily']['2026-12-22']['agents'] );
		$this->assertSame( 4, $d['mix']['daily']['2026-12-15']['agents'] );
		$this->assertSame( '2026-09-30', array_key_first( $d['mix']['daily'] ) );
		$this->assertSame( 15, $d['mix']['total'] );
	}

	/**
	 * A page with nothing in the period adds up to nothing.
	 */
	public function test_compute_empty(): void {
		$d = MMSAR_Agent_Pages::compute(
			array(),
			array(
				'start'         => '2026-12-28',
				'today'         => '2026-12-28',
				'people_logged' => true,
			)
		);
		$this->assertSame( 0, $d['mix']['total'] );
		$this->assertCount( 1, $d['mix']['daily'] );
		$this->assertSame( array(), $d['groups'] );
	}

	/**
	 * The list the tab opens on joins a page's forms and leaves out pages no AI agent visited.
	 */
	public function test_compute_top(): void {
		$row = static function ( $path, $format, $agent, $verified, $n, $client = 'crawler' ) {
			return array(
				'path'        => $path,
				'format'      => $format,
				'agent'       => $agent,
				'verified'    => $verified,
				'client_type' => $client,
				'n'           => $n,
			);
		};
		$top = MMSAR_Agent_Pages::compute_top(
			array(
				$row( '/a/', '', 'GPTBot', 'verified', 2 ),
				$row( '/a', 'markdown', 'ClaudeBot', 'verified', 2 ),
				$row( '/a/', '', 'Googlebot', 'verified', 3 ),
				$row( '/a/', '', 'Mozilla/5.0 Chrome/141', 'unclaimed', 6, 'browser' ),
				$row( '/a/', '', 'GPTBot', 'failed', 90 ),
				$row( '/b/', '', 'GPTBot', 'verified', 5 ),
				$row( '/c/', '', 'Googlebot', 'verified', 50 ),
			)
		);
		$this->assertSame( array( '/b/', '/a/' ), array_column( $top, 'path' ) );
		$this->assertSame( array( 4, 2, 2, 3, 6 ), array( $top[1]['agents'], $top[1]['names'], $top[1]['markdown'], $top[1]['known'], $top[1]['people'] ) );
	}

	/**
	 * The path clause get_entries() sends, run on SQLite with its own bound values.
	 */
	public function test_logs_path_filter(): void {
		$db              = new class() {
			/** @var string */
			public $prefix = 'wp_';
			/** @var array */
			public $sent = array();
			public function esc_like( $text ) {
				return addcslashes( $text, '_%\\' );
			}
			public function prepare( $sql, ...$args ) {
				$this->sent = array( $sql, $args );
				return $sql;
			}
			public function get_results() {
				return array();
			}
			public function get_col() {
				return array();
			}
		};
		$GLOBALS['wpdb'] = $db;
		MMSAR_Agent_Log::get_entries( 50, 0, array( 'path' => '/about/' ) );
		list( $sql, $args ) = $db->sent;
		$this->assertSame( 1, preg_match( "/\( %s = '' OR FIND_IN_SET\( MD5\( SUBSTRING_INDEX\( detail.*\n/", $sql, $m, PREG_OFFSET_CAPTURE ) );
		$bound = array_slice( $args, preg_match_all( '/%[isd]/', substr( $sql, 0, $m[0][1] ) ), 4 );

		$pdo = new PDO( 'sqlite::memory:' );
		$pdo->sqliteCreateFunction( 'MD5', 'md5', 1 );
		$pdo->sqliteCreateFunction(
			'FIND_IN_SET',
			static function ( $needle, $set ) {
				$at = array_search( (string) $needle, explode( ',', (string) $set ), true );
				return false === $at ? 0 : $at + 1;
			},
			2
		);
		$pdo->sqliteCreateFunction(
			'SUBSTRING_INDEX',
			static function ( $text, $by, $count ) {
				$parts = explode( $by, (string) $text );
				return $count > 0 ? implode( $by, array_slice( $parts, 0, (int) $count ) ) : implode( $by, array_slice( $parts, (int) $count ) );
			},
			3
		);
		$pdo->exec( 'CREATE TABLE t ( surface TEXT, detail TEXT, arguments TEXT )' );
		$insert = $pdo->prepare( 'INSERT INTO t VALUES ( ?, ?, ? )' );
		$rows   = array(
			array( 'HTML page view (no Accept)', '/about/', '' ),
			array( 'HTML page view (no Accept)', '/about?x=1', '' ),
			array( '404 (markdown)', '/about.md', '' ),
			array( 'MCP JSON-RPC', 'tools/call: get_content', 'url=/about/' ),
			array( 'MCP JSON-RPC', 'tools/call: get_content', 'url=/about/more/' ),
			array( 'MCP JSON-RPC', 'tools/list', '' ),
			array( 'HTML page view (no Accept)', '/about/more/', '' ),
			array( 'HTML page view (no Accept)', '/About/', '' ),
			array( 'llms.txt', '', '' ),
		);
		foreach ( $rows as $row ) {
			$insert->execute( $row );
		}
		$select = $pdo->prepare( 'SELECT rowid FROM t WHERE ' . str_replace( '%s', '?', $m[0][0] ) );
		$select->execute( $bound );
		$this->assertSame( array( 1, 2, 3, 4 ), array_map( 'intval', $select->fetchAll( PDO::FETCH_COLUMN ) ) );

		$select->execute( array( '', '', 'MCP JSON-RPC', '' ) );
		$this->assertCount( count( $rows ), $select->fetchAll( PDO::FETCH_COLUMN ), 'No path means no filter.' );
	}

	/**
	 * Every filtered query carries the path clause, or a count and its rows would disagree.
	 */
	public function test_every_filtered_query_has_the_path_clause(): void {
		$source = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-mmsar-agent-log.php' );
		$agents = substr_count( $source, "AND ( %s = '' OR FIND_IN_SET( MD5( agent ), %s ) > 0 )" );
		$this->assertSame( 4, $agents );
		$this->assertSame( $agents, substr_count( $source, "AND ( %s = '' OR FIND_IN_SET( MD5( SUBSTRING_INDEX( detail, '?', 1 ) ), %s ) > 0" ) );
	}

	/**
	 * A page in a URL is not a name: the host is.
	 *
	 * @return array
	 */
	public static function attributors(): array {
		return array(
			'path ends in bot'        => array( 'Mozilla/5.0 (compatible; ExampleScan/1.0; +https://example.dev/bot)', 'example.dev' ),
			'path ends in crawler'    => array( 'ExampleScan/1.0 (+https://www.example.dev/our-crawler.html)', 'example.dev' ),
			'a real name still wins'  => array( 'Mozilla/5.0 (compatible; ExampleBot/1.0; +https://example.dev/bot)', 'ExampleBot' ),
			'name after the address'  => array( '(+https://example.dev/x) ExampleBot/1.0', 'ExampleBot' ),
			'the host is itself a bot' => array( 'Thing/1.0 (+https://examplebot.dev/)', 'examplebot.dev' ),
		);
	}

	/**
	 * @param string $agent    User-agent.
	 * @param string $expected Name.
	 */
	#[DataProvider( 'attributors' )]
	public function test_short_name_ignores_url_paths( string $agent, string $expected ): void {
		$this->assertSame( $expected, MMSAR_Agent_Log_Attribution::short_name( $agent ) );
	}

	/**
	 * Ora's own requests are stored as OraBot, and a forgery beside one is credited to Ora.
	 */
	public function test_ora_is_matched_under_its_stored_label(): void {
		$GLOBALS['wpdb'] = new class() {
			/** @var string */
			public $prefix = 'wp_';
			public function prepare( $sql ) {
				return $sql;
			}
			public function get_results() {
				return array(
					array(
						'logged_at'   => '2026-12-27 15:56:40',
						'agent'       => 'OraBot',
						'detail'      => '',
						'ip'          => '203.0.113.9',
						'verified'    => 'verified',
						'client_type' => 'crawler',
					),
				);
			}
		};
		$map = MMSAR_Agent_Log_Attribution::for_rows(
			array(
				'row' => array(
					'logged_at' => '2026-12-27 15:57:53',
					'agent'     => 'ChatGPT-User',
					'ip'        => '203.0.113.9',
					'verified'  => 'failed',
				),
			)
		);
		$this->assertSame( array( 'row' => 'Ora' ), $map );
	}
}
