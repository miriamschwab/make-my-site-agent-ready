<?php
/**
 * The 1.80.0 round's bots, from the 2026-12-21 and 2026-12-28 bot watches, the refreshed lists, and
 * Braille's scanner signature.
 *
 * User-agents are the exact values in miriamschwab.me's log, except WormT's, whose contact address is
 * left out. Listed addresses are from the operators' lists as read raw on 2026-12-28.
 *
 * @package Make_My_Site_Agent_Ready
 */

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Recognition, guards, categories, methods, verdicts, signers and attribution.
 */
final class BotWatchDecember28Test extends TestCase {

	private const SHAP_USER_UA = 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; Shap-User/0.1.0';
	private const SHAPBOT_UA   = 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; ShapBot/0.1.0';
	private const BRAILLE_UA   = 'Braille/1.0 (+https://getbraille.dev/bot)';

	/** An address in no list, with no PTR. */
	private const ELSEWHERE = '192.0.2.77';

	protected function setUp(): void {
		parent::setUp();
		wp_stub_reset();
		add_filter( 'mmsar_agent_log_reverse_lookup', static fn() => '' );
		add_filter( 'mmsar_agent_log_forward_lookup', static fn() => array() );
	}

	/**
	 * Recognised, categorised, and unclaimed names from before recognition still resolve.
	 *
	 * @param string $ua       Raw user-agent.
	 * @param string $name     Name that must be stored.
	 * @param string $category Category.
	 */
	#[DataProvider( 'bots' )]
	public function test_recognised( string $ua, string $name, string $category ): void {
		$this->assertSame( $name, MMSAR_Agent_Log::label_for( $ua ) );
		$this->assertSame( $name, MMSAR_Agent_Log_Verify::claimed_name( $name ) );
		$this->assertSame( $name, MMSAR_Agent_Log_Verify::claimed_name( MMSAR_Agent_Log::trimmed_user_agent( $ua ) ) );
		$this->assertSame( $category, MMSAR_Agent_Log::crawler_category( $name ) );
	}

	/**
	 * @return array<string, array{0:string,1:string,2:string}>
	 */
	public static function bots(): array {
		return array(
			'MirendilBot'       => array( 'MirendilBot/1.0 (+https://crawler.mirendil.dev/bot)', 'MirendilBot', 'ai-training' ),
			'SurfyBot'          => array( 'SurfyBot/1.0 (+https://surfy.one/surfybot)', 'SurfyBot', 'search-engine' ),
			'SurfyBot ad check' => array( 'Mozilla/5.0 (compatible; SurfyBot/1.0; +https://surfy.one/@surfybot)', 'SurfyBot', 'search-engine' ),
			'CartographerBot'   => array( 'Mozilla/5.0 (compatible; CartographerBot/1.0; +https://cartographer.so/bot)', 'CartographerBot', 'search-engine' ),
			'WormT'             => array( 'WormT https://wormt.codeminute.dev/bot.html', 'WormT', 'search-engine' ),
			'Shap-User'         => array( self::SHAP_USER_UA, 'Shap-User', 'ai-assistant' ),
			'ShapBot untouched' => array( self::SHAPBOT_UA, 'ShapBot', 'ai-search' ),
			'Braille'           => array( self::BRAILLE_UA, 'Braille', 'scanner' ),
			'OpenAgentRankBot'  => array( 'OpenAgentRankBot/0.1 (+https://openagentrank.com)', 'OpenAgentRankBot', 'other' ),
			'pircrawl'          => array( 'pircrawl/0.1 (+https://swlee.me/pircrawl/)', 'pircrawl', 'other' ),
			'DomainMetaDataBot' => array( 'DomainMetaDataBot/1.0 (+https://domainmetadata.com/bot)', 'DomainMetaDataBot', 'other' ),
			'Browser Run'       => array( 'CloudflareBrowserRenderingCrawler/1.0', 'CloudflareBrowserRenderingCrawler', 'other' ),
			'ThirtyDash'        => array( 'ThirtyDash/1.0 (feed reader; +https://my.thirtydash.app/bot)', 'ThirtyDash', 'other' ),
			'ThirtyDash feed'   => array( 'ThirtyDash/1.0 (feed reader; +https://my.thirtydash.app/site-owners) (12 subscribers; feed-id=345)', 'ThirtyDash', 'other' ),
		);
	}

	/**
	 * The ordinary word and the short token need their operator's domain.
	 */
	public function test_guards(): void {
		foreach ( array( 'BrailleReader/2.0 (+https://example.com)', 'WormTail/1.0 (+https://example.net/bot)' ) as $ua ) {
			$this->assertSame( '', MMSAR_Agent_Log_Verify::claimed_name( MMSAR_Agent_Log::label_for( $ua, true ) ), $ua );
		}
	}

	/**
	 * Every published entry is bundled; nobody got an undocumented reverse-DNS suffix.
	 */
	public function test_lists(): void {
		$ranges = MMSAR_Agent_Log_Verify::verify_ranges();
		$counts = array(
			'mirendil'        => array( 40, 0 ),
			'surfy'           => array( 1, 1 ),
			'domainmetadata'  => array( 15, 15 ),
			'anthropic-agent' => array( 68, 0 ),
			'epochal'         => array( 9, 0 ),
			'apryco'          => array( 3, 0 ),
		);
		foreach ( $counts as $group => $count ) {
			$this->assertSame( $count, array( count( $ranges[ $group ]['v4'] ), count( $ranges[ $group ]['v6'] ) ), $group );
		}
		foreach ( array( 'MirendilBot', 'SurfyBot', 'DomainMetaDataBot', 'CartographerBot', 'Shap-User', 'ThirtyDash' ) as $name ) {
			$this->assertArrayNotHasKey( $name, MMSAR_Agent_Log_Verify::VERIFY_HOSTS );
		}
	}

	/**
	 * @param string $agent    Stored agent.
	 * @param string $ip       Stored address.
	 * @param string $expected Verdict.
	 */
	#[DataProvider( 'verdicts' )]
	public function test_verdict( string $agent, string $ip, string $expected ): void {
		$this->assertSame( $expected, MMSAR_Agent_Log_Verify::verdict_for( $agent, $ip ) );
	}

	/**
	 * @return array<string, array{0:string,1:string,2:string}>
	 */
	public static function verdicts(): array {
		return array(
			'MirendilBot, logged address'   => array( 'MirendilBot', '35.208.179.253', 'verified' ),
			'MirendilBot, stored raw'       => array( 'MirendilBot/1.0 (+https://crawler.mirendil.dev/bot)', '35.209.89.12', 'verified' ),
			'MirendilBot, off list'         => array( 'MirendilBot', self::ELSEWHERE, 'failed' ),
			'SurfyBot, IPv4'                => array( 'SurfyBot', '199.127.61.204', 'verified' ),
			'SurfyBot, IPv6'                => array( 'SurfyBot', '2605:9880:300:700:11b:860:11:3ef', 'verified' ),
			'SurfyBot, off list'            => array( 'SurfyBot', self::ELSEWHERE, 'failed' ),
			'DomainMetaDataBot, IPv4'       => array( 'DomainMetaDataBot', '147.135.215.71', 'verified' ),
			'DomainMetaDataBot, IPv6'       => array( 'DomainMetaDataBot', '2001:41d0:303:7147::1', 'verified' ),
			'DomainMetaDataBot, off list'   => array( 'DomainMetaDataBot', self::ELSEWHERE, 'failed' ),
			'Claude-Agent, new block'       => array( 'Claude-Agent', '34.27.226.157', 'verified' ),
			'Claude-Agent, kept address'    => array( 'Claude-Agent', '153.61.208.16', 'verified' ),
			'Epochal-Search, new address'   => array( 'Epochal-Search', '132.226.90.138', 'verified' ),
			'AprycoBot, new address'        => array( 'AprycoBot', '78.18.45.7', 'verified' ),
			'CartographerBot, no signature' => array( 'CartographerBot', self::ELSEWHERE, 'unverifiable' ),
			'Shap-User, no signature'       => array( 'Shap-User', self::ELSEWHERE, 'unverifiable' ),
			'ThirtyDash, no signature'      => array( 'ThirtyDash', self::ELSEWHERE, 'unverifiable' ),
			'Braille'                       => array( 'Braille', self::ELSEWHERE, 'unverifiable' ),
			'pircrawl'                      => array( 'pircrawl', self::ELSEWHERE, 'unverifiable' ),
		);
	}

	/**
	 * Each new signer confirms its own bot and no other, and there are 23 in all.
	 */
	public function test_signers(): void {
		$this->assertCount( 23, MMSAR_Agent_Log_WBA::OPERATORS );
		$pairs = array(
			'https://crawler.mirendil.dev'  => 'MirendilBot',
			'https://cartographer.so'       => 'CartographerBot',
			'https://shap-user.parallel.ai' => 'Shap-User',
			'https://my.thirtydash.app'     => 'ThirtyDash',
		);
		foreach ( $pairs as $origin => $name ) {
			foreach ( $pairs as $other ) {
				$this->assertSame( $other === $name, MMSAR_Agent_Log_WBA::confirms( $origin, $other ), $origin . ' ' . $other );
			}
		}
		$this->assertTrue( MMSAR_Agent_Log_WBA::confirms( 'https://shap-user.parallel.ai', 'compatible; Shap-User/0.1.0' ) );
		$this->assertFalse( MMSAR_Agent_Log_WBA::confirms( 'https://shap-user.parallel.ai', 'ShapBot' ) );
		$this->assertFalse( MMSAR_Agent_Log_WBA::confirms( 'https://shapbot.parallel.ai', 'Shap-User' ) );
	}

	/**
	 * A forged row in Braille's burst names Braille, whether its own row was stored before or after
	 * the name was recognised. Before 1.80.0 the raw form read "bot", from the end of its URL.
	 *
	 * @param string $stored   Agent stored on the scanner's own row.
	 * @param string $expected Attributor.
	 */
	#[DataProvider( 'scannerRows' )]
	public function test_braille_attribution( string $stored, string $expected ): void {
		$scanner         = array(
			'logged_at'   => '2026-12-27 15:56:40',
			'agent'       => $stored,
			'detail'      => '',
			'ip'          => '203.0.113.9',
			'verified'    => 'unverifiable',
			'client_type' => 'crawler',
		);
		$had             = array_key_exists( 'wpdb', $GLOBALS );
		$before          = $had ? $GLOBALS['wpdb'] : null;
		$GLOBALS['wpdb'] = new class( array( $scanner ) ) {
			/** @var string */
			public $prefix = 'wp_';
			/** @var array[] */
			private $rows;
			public function __construct( array $rows ) {
				$this->rows = $rows;
			}
			public function prepare( $sql ) {
				return $sql;
			}
			public function get_results() {
				return $this->rows;
			}
		};
		try {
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
		} finally {
			if ( $had ) {
				$GLOBALS['wpdb'] = $before;
			} else {
				unset( $GLOBALS['wpdb'] );
			}
		}
		$this->assertSame( '' === $expected ? array() : array( 'row' => $expected ), $map );
	}

	/**
	 * @return array<string, array{0:string,1:string}>
	 */
	public static function scannerRows(): array {
		return array(
			'stored raw'              => array( self::BRAILLE_UA, 'Braille' ),
			'stored under its name'   => array( 'Braille', 'Braille' ),
			'a name that contains it' => array( 'BrailleReader/2.0', '' ),
		);
	}
}
