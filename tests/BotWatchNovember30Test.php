<?php
/**
 * The 1.76.0 round: the 2026-11-30 range refresh (OpenAI), Alpost kept on a dead source, the six
 * bots from the 2026-11-30 bot watch, and OWLer from 2026-09-14.
 *
 * User-agents are the exact values in miriamschwab.me's log, and OWLer's documented form. Addresses
 * are from the bundled lists as captured on 2026-11-30; LargerioBot's host is what its logged
 * address resolved to that day.
 *
 * @package Make_My_Site_Agent_Ready
 */

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Recognition, categories, verdicts and client type for the new names and refreshed ranges.
 */
final class BotWatchNovember30Test extends TestCase {

	private const LARGERIO_UA        = 'Mozilla/5.0 (compatible; LargerioBot/1.0; +https://larger.io/bot)';
	/** The rendered-scan form: a headless Chrome with the token appended. */
	private const LARGERIO_CHROME_UA = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/142.0.0.0 Safari/537.36 (compatible; LargerioBot/1.0; +https://larger.io/bot)';
	private const MOCOP_UA           = 'mocop-crawler/0.1 (+https://mocop.ai/crawler)';
	private const PINEWEB_UA         = 'Mozilla/5.0 (compatible; PineWebBot/2.0; +https://khq-dev.fr/bot)';
	private const ACUMON_UA          = 'AcumonDomainAssurance/1.0 (+https://domain.acumon-intelligence.com/bot)';
	private const MONOLITH_UA        = 'MonolithCrawler/0.1 (+https://proj.ro/crawler)';
	private const BOEHM_UA           = 'BoehmBot/1.0 (+https://boehm.systems/bot)';
	private const OWLER_UA           = 'OWLer/0.1 (built with StormCrawler; https://ows.eu/owler; owl@ow-s.eu)';

	/** LargerioBot's logged address and its host on 2026-11-30. */
	private const LARGERIO_IP   = '51.38.13.188';
	private const LARGERIO_HOST = 'srv1-2.larger.io';

	/** In chatgpt-user.json's 2026-11-25 additions (and so in `openai`). */
	private const OPENAI_NEW = '4.184.61.193';
	/** In chatgpt-connectors.json's 2026-11-25 additions only. */
	private const CONNECTOR_NEW = '35.85.104.4';
	/** Withdrawn from chatgpt-connectors.json on 2026-11-25, and in no other OpenAI group. */
	private const CONNECTOR_WITHDRAWN = '4.151.200.38';

	/** An address in no list, with no PTR. */
	private const ELSEWHERE = '192.0.2.77';

	/** @var array<string, mixed> */
	private array $server = array();

	protected function setUp(): void {
		parent::setUp();
		wp_stub_reset();
		$this->server = $_SERVER;
		add_filter( 'mmsar_agent_log_reverse_lookup', static fn() => '' );
		add_filter( 'mmsar_agent_log_forward_lookup', static fn() => array() );
	}

	protected function tearDown(): void {
		$_SERVER = $this->server;
		parent::tearDown();
	}

	/**
	 * @param string $ua       Raw user-agent.
	 * @param string $expected Name that must be stored.
	 */
	#[DataProvider( 'labels' )]
	public function test_label( string $ua, string $expected ): void {
		$this->assertSame( $expected, MMSAR_Agent_Log::label_for( $ua ) );
		$this->assertSame( $expected, MMSAR_Agent_Log::label_for( $ua, true ) );
	}

	/**
	 * @return array<string, array{0:string,1:string}>
	 */
	public static function labels(): array {
		return array(
			'LargerioBot'                 => array( self::LARGERIO_UA, 'LargerioBot' ),
			'LargerioBot, headless Chrome' => array( self::LARGERIO_CHROME_UA, 'LargerioBot' ),
			'mocop-crawler'               => array( self::MOCOP_UA, 'mocop-crawler' ),
			'PineWebBot'                  => array( self::PINEWEB_UA, 'PineWebBot' ),
			'AcumonDomainAssurance'       => array( self::ACUMON_UA, 'AcumonDomainAssurance' ),
			'MonolithCrawler'             => array( self::MONOLITH_UA, 'MonolithCrawler' ),
			'BoehmBot'                    => array( self::BOEHM_UA, 'BoehmBot' ),
			'OWLer, documented form'      => array( self::OWLER_UA, 'OWLer' ),
			'OWLer, bare token'           => array( 'OWLer', 'OWLer' ),
		);
	}

	/**
	 * The page-saving CLI called monolith is not proj.ro's crawler.
	 */
	public function test_bare_monolith_is_not_recognised(): void {
		foreach ( array( 'monolith/2.10.1', 'Monolith', 'Mozilla/5.0 (compatible; Monolith)' ) as $ua ) {
			$this->assertNotSame( 'MonolithCrawler', MMSAR_Agent_Log::label_for( $ua ), $ua );
		}
	}

	/**
	 * Categories, as decided on 2026-11-30.
	 */
	public function test_categories(): void {
		$expected = array(
			'LargerioBot'           => 'seo-tool',
			'mocop-crawler'         => 'ai-search',
			'PineWebBot'            => 'search-engine',
			'AcumonDomainAssurance' => 'scanner',
			'MonolithCrawler'       => 'other',
			'BoehmBot'              => 'other',
			'OWLer'                 => 'search-engine',
		);
		foreach ( $expected as $name => $category ) {
			$this->assertContains( $name, MMSAR_Agent_Log::AGENTS, $name );
			$this->assertSame( $category, MMSAR_Agent_Log::crawler_category( $name ), $name );
		}
	}

	/**
	 * LargerioBot has a method; the rest are recognise-only.
	 */
	public function test_methods(): void {
		$this->assertTrue( MMSAR_Agent_Log_Verify::has_method( 'LargerioBot' ) );
		$this->assertSame( array( 'larger.io' ), MMSAR_Agent_Log_Verify::VERIFY_HOSTS['LargerioBot'] );
		foreach ( array( 'mocop-crawler', 'PineWebBot', 'AcumonDomainAssurance', 'MonolithCrawler', 'BoehmBot', 'OWLer' ) as $name ) {
			$this->assertFalse( MMSAR_Agent_Log_Verify::has_method( $name ), $name );
		}
	}

	/**
	 * Every group was captured on 2026-11-30 except Alpost, whose source page is gone, the two
	 * groups 1.77.0 added from the 2026-12-07 bot watch, and the groups 1.79.0 refreshed or added
	 * on 2026-12-14 (the six that changed, and WOXA and wwwdata.co), and on 2026-12-28 by 1.80.0.
	 */
	public function test_capture_dates(): void {
		$dates = array(
			'alpost'          => '2026-11-23',
			'epochal'         => '2026-12-28',
			'anthropic'       => '2026-12-14',
			'openai'          => '2026-12-14',
			'openai-outbound' => '2026-12-14',
			'parallel'        => '2026-12-14',
			'xpanse'          => '2026-12-14',
			'apryco'          => '2026-12-28',
			'anthropic-agent' => '2026-12-28',
			'mirendil'        => '2026-12-28',
			'surfy'           => '2026-12-28',
			'domainmetadata'  => '2026-12-28',
			'woxa'            => '2026-12-14',
			'wwwdata'         => '2026-12-14',
		);
		foreach ( MMSAR_Agent_Log_Verify::verify_ranges() as $group => $data ) {
			$this->assertSame( isset( $dates[ $group ] ) ? $dates[ $group ] : '2026-11-30', $data['captured'], $group );
		}
	}

	/**
	 * @param string $agent    Stored agent value.
	 * @param string $ip       Stored address.
	 * @param string $host     What the reverse lookup returns.
	 * @param array  $forward  What the forward lookup returns.
	 * @param string $expected Verdict.
	 */
	#[DataProvider( 'verdicts' )]
	public function test_verdict( string $agent, string $ip, string $host, array $forward, string $expected ): void {
		add_filter( 'mmsar_agent_log_reverse_lookup', static fn() => $host, 20 );
		add_filter( 'mmsar_agent_log_forward_lookup', static fn() => $forward, 20 );

		$this->assertSame( $expected, MMSAR_Agent_Log_Verify::verdict_for( $agent, $ip ) );
	}

	/**
	 * @return array<string, array{0:string,1:string,2:string,3:array,4:string}>
	 */
	public static function verdicts(): array {
		return array(
			// OpenAI's 2026-11-25 lists.
			'ChatGPT-User, new chatgpt-user prefix'   => array( 'ChatGPT-User', self::OPENAI_NEW, '', array(), 'verified' ),
			'ChatGPT-User, new connector address'     => array( 'ChatGPT-User', self::CONNECTOR_NEW, '', array(), 'verified' ),
			'GPTBot, new connector address'           => array( 'GPTBot', self::CONNECTOR_NEW, '', array(), 'failed' ),
			'ChatGPT-User, withdrawn connector'       => array( 'ChatGPT-User', self::CONNECTOR_WITHDRAWN, '', array(), 'failed' ),
			// Alpost keeps its address although the page is gone.
			'AlpostBot, kept address'                 => array( 'AlpostBot', '5.39.30.111', '', array(), 'verified' ),
			// LargerioBot by reverse DNS, both stored shapes.
			'LargerioBot, larger.io host'             => array( 'LargerioBot', self::LARGERIO_IP, self::LARGERIO_HOST, array( self::LARGERIO_IP ), 'verified' ),
			'LargerioBot, stored Chrome shape'        => array( '(compatible; LargerioBot/1.0; +https://larger.io/bot) (X11; Linux x86_64) Chrome', self::LARGERIO_IP, self::LARGERIO_HOST, array( self::LARGERIO_IP ), 'verified' ),
			'LargerioBot, lookalike host'             => array( 'LargerioBot', '203.0.113.9', 'srv.larger.io.example.net', array( '203.0.113.9' ), 'failed' ),
			'LargerioBot, forward disagrees'          => array( 'LargerioBot', '203.0.113.9', self::LARGERIO_HOST, array( self::LARGERIO_IP ), 'failed' ),
			'LargerioBot, no PTR'                     => array( 'LargerioBot', self::ELSEWHERE, '', array(), 'nodns' ),
			// Recognise only, including BoehmBot from an address that does reverse to its domain.
			'mocop-crawler'                           => array( 'mocop-crawler/0.1 (+https://mocop.ai/crawler)', '38.95.111.219', '', array(), 'unverifiable' ),
			'PineWebBot'                              => array( 'PineWebBot', self::ELSEWHERE, '', array(), 'unverifiable' ),
			'AcumonDomainAssurance'                   => array( 'AcumonDomainAssurance', '152.55.186.102', '', array(), 'unverifiable' ),
			'MonolithCrawler'                         => array( 'MonolithCrawler/0.1 (+https://proj.ro/crawler)', '92.180.9.151', '', array(), 'unverifiable' ),
			'BoehmBot, boehm.systems host'            => array( 'BoehmBot', '5.196.92.3', 'boehm.systems', array( '5.196.92.3' ), 'unverifiable' ),
			'OWLer, bare stored token'                => array( 'OWLer', self::ELSEWHERE, '', array(), 'unverifiable' ),
			// The CLI stays unclaimed.
			'monolith CLI'                            => array( 'monolith/2.10.1', self::ELSEWHERE, '', array(), 'unclaimed' ),
		);
	}

	/**
	 * The headless-Chrome form is filed as a crawler, not a person.
	 */
	public function test_largerio_chrome_is_a_crawler(): void {
		$detect = new ReflectionMethod( MMSAR_Agent_Log::class, 'detect_client_type' );
		$detect->setAccessible( true );
		$_SERVER = array_merge(
			$this->server,
			array(
				'HTTP_SEC_FETCH_MODE' => 'navigate',
				'HTTP_SEC_FETCH_DEST' => 'document',
				'HTTP_ACCEPT'         => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
				'HTTP_USER_AGENT'     => self::LARGERIO_CHROME_UA,
			)
		);
		$this->assertSame( MMSAR_Agent_Log::CLIENT_CRAWLER, $detect->invoke( null ) );
	}
}
