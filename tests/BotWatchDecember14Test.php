<?php
/**
 * The 1.79.0 round's bots, from the 2026-12-14 bot watch: WoxaSearch, SocktBot, wwwdata-bot,
 * Stripebot, WyszukiwarkaBot and INETDEX-BOT.
 *
 * User-agents are the exact values in miriamschwab.me's log or the operators' documentation.
 * Listed addresses are from the two lists as read raw on 2026-12-14. Reverse-DNS cases use
 * documentation addresses (RFC 5737) with the host shapes each operator documents.
 *
 * @package Make_My_Site_Agent_Ready
 */

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Recognition, guards, categories, ranges and verdicts for the six new names.
 */
final class BotWatchDecember14Test extends TestCase {

	private const WOXA_UA     = 'WoxaSearch/1.0 (+https://woxa.com/bot)';
	private const SOCKT_UA    = 'Mozilla/5.0 (compatible; SocktBot/0.1; +https://sockt.com/bot)';
	/** Documented. */
	private const WWWDATA_UA = 'wwwdata-bot/1.0 (+https://wwwdata.co/bot)';
	/** The form actually seen, with four w's in the product name. */
	private const WWWDATA_SEEN_UA = 'wwwwdata/1.0 (wwwdata-bot; https://wwwdata.co/bot/)';
	private const STRIPE_UA   = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/156.0.0.0 Safari/537.36 (Stripebot/1.0; +https://docs.stripe.com/stripebot-crawler)';
	private const WYSZ_UA     = 'WyszukiwarkaBot/0.1 (+https://szukaj.dianet.pro/bot)';
	/** Seen; the docs write the name in lower case. */
	private const INETDEX_UA  = 'Mozilla/5.0 (compatible; INETDEX-BOT/2.0; +https://inetdex.com/bot.html)';
	private const INETDEX_DOC_UA = 'inetdex-bot/2.0';

	/** An address in no list, with no PTR. */
	private const ELSEWHERE = '192.0.2.77';
	/** An address off every list, for reverse-DNS cases. */
	private const OFF_LIST = '203.0.113.40';

	protected function setUp(): void {
		parent::setUp();
		wp_stub_reset();
		add_filter( 'mmsar_agent_log_reverse_lookup', static fn() => '' );
		add_filter( 'mmsar_agent_log_forward_lookup', static fn() => array() );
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
			'WoxaSearch'                 => array( self::WOXA_UA, 'WoxaSearch' ),
			'SocktBot'                   => array( self::SOCKT_UA, 'SocktBot' ),
			'wwwdata-bot, documented'    => array( self::WWWDATA_UA, 'wwwdata-bot' ),
			'wwwdata-bot, seen form'     => array( self::WWWDATA_SEEN_UA, 'wwwdata-bot' ),
			'Stripebot'                  => array( self::STRIPE_UA, 'Stripebot' ),
			'WyszukiwarkaBot'            => array( self::WYSZ_UA, 'WyszukiwarkaBot' ),
			'INETDEX-BOT, seen in caps'  => array( self::INETDEX_UA, 'inetdex-bot' ),
			'inetdex-bot, documented'    => array( self::INETDEX_DOC_UA, 'inetdex-bot' ),
		);
	}

	/**
	 * The two guarded names are not claimed without their operator's domain.
	 *
	 * @param string $ua Raw user-agent that names the bot without the domain.
	 */
	#[DataProvider( 'unguarded' )]
	public function test_guard_refuses_other_operators( string $ua ): void {
		$this->assertSame( '', MMSAR_Agent_Log_Verify::claimed_name( MMSAR_Agent_Log::label_for( $ua, true ) ) );
	}

	/**
	 * @return array<string, array{0:string}>
	 */
	public static function unguarded(): array {
		return array(
			'another Polish search engine' => array( 'WyszukiwarkaBot/1.0 (+https://example.pl/bot)' ),
			'another wwwdata-bot'          => array( 'wwwdata-bot/2.0 (+https://example.net/bot)' ),
		);
	}

	/**
	 * @param string $agent    Stored agent.
	 * @param string $expected Category.
	 */
	#[DataProvider( 'categories' )]
	public function test_category( string $agent, string $expected ): void {
		$this->assertSame( $expected, MMSAR_Agent_Log::crawler_category( $agent ) );
	}

	/**
	 * @return array<string, array{0:string,1:string}>
	 */
	public static function categories(): array {
		return array(
			'WoxaSearch'      => array( 'WoxaSearch', 'search-engine' ),
			'SocktBot'        => array( 'SocktBot', 'seo-tool' ),
			'wwwdata-bot'     => array( 'wwwdata-bot', 'seo-tool' ),
			'Stripebot'       => array( 'Stripebot', 'other' ),
			'WyszukiwarkaBot' => array( 'WyszukiwarkaBot', 'search-engine' ),
			'inetdex-bot'     => array( 'inetdex-bot', 'search-engine' ),
		);
	}

	/**
	 * Both lists bundled with every entry, the suffixes beside them, two names recognise-only.
	 */
	public function test_methods(): void {
		$ranges = MMSAR_Agent_Log_Verify::verify_ranges();
		$this->assertCount( 6, $ranges['woxa']['v4'] );
		$this->assertCount( 6, $ranges['woxa']['v6'] );
		$this->assertSame( array( '51.159.13.200/32' ), $ranges['wwwdata']['v4'] );
		$this->assertSame( 'woxa', MMSAR_Agent_Log_Verify::VERIFY_RANGES['WoxaSearch'] );
		$this->assertSame( 'wwwdata', MMSAR_Agent_Log_Verify::VERIFY_RANGES['wwwdata-bot'] );
		$this->assertSame( array( 'crawl.woxa.com' ), MMSAR_Agent_Log_Verify::VERIFY_HOSTS['WoxaSearch'] );
		$this->assertSame( array( 'sockt.com' ), MMSAR_Agent_Log_Verify::VERIFY_HOSTS['SocktBot'] );
		$this->assertSame( array( 'wwwdata.co' ), MMSAR_Agent_Log_Verify::VERIFY_HOSTS['wwwdata-bot'] );
		$this->assertSame( array( 'crawl.stripe.com' ), MMSAR_Agent_Log_Verify::VERIFY_HOSTS['Stripebot'] );
		$this->assertArrayNotHasKey( 'SocktBot', MMSAR_Agent_Log_Verify::VERIFY_RANGES );
		$this->assertArrayNotHasKey( 'Stripebot', MMSAR_Agent_Log_Verify::VERIFY_RANGES );
		$this->assertFalse( MMSAR_Agent_Log_Verify::has_method( 'WyszukiwarkaBot' ) );
		$this->assertFalse( MMSAR_Agent_Log_Verify::has_method( 'inetdex-bot' ) );
	}

	/**
	 * @param string $agent    Stored agent.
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
			'WoxaSearch, listed IPv4'          => array( 'WoxaSearch', '5.9.99.108', '', array(), 'verified' ),
			'WoxaSearch, listed IPv6 /64'      => array( 'WoxaSearch', '2a01:4f9:1a:9d82::2', '', array(), 'verified' ),
			'WoxaSearch, new host by rDNS'     => array( 'WoxaSearch', self::OFF_LIST, 'fsn9.crawl.woxa.com', array( self::OFF_LIST ), 'verified' ),
			'WoxaSearch, bare woxa.com host'   => array( 'WoxaSearch', self::OFF_LIST, 'mail.woxa.com', array( self::OFF_LIST ), 'failed' ),
			'WoxaSearch, off list, no PTR'     => array( 'WoxaSearch', self::ELSEWHERE, '', array(), 'failed' ),
			'SocktBot, by rDNS'                => array( 'SocktBot', self::OFF_LIST, 'socktbot.sockt.com', array( self::OFF_LIST ), 'verified' ),
			'SocktBot, lookalike host'         => array( 'SocktBot', self::OFF_LIST, 'socktbot.sockt.com.example.net', array( self::OFF_LIST ), 'failed' ),
			'wwwdata-bot, listed'              => array( 'wwwdata-bot', '51.159.13.200', '', array(), 'verified' ),
			'wwwdata-bot, new host by rDNS'    => array( 'wwwdata-bot', self::OFF_LIST, 'crawler2.wwwdata.co', array( self::OFF_LIST ), 'verified' ),
			'wwwdata-bot, rDNS not forward'    => array( 'wwwdata-bot', self::OFF_LIST, 'crawler2.wwwdata.co', array( '198.51.100.9' ), 'failed' ),
			'Stripebot, bare crawl.stripe.com' => array( 'Stripebot', self::OFF_LIST, 'crawl.stripe.com', array( '198.51.100.9', self::OFF_LIST ), 'verified' ),
			'Stripebot, per-address host'      => array( 'Stripebot', self::OFF_LIST, '203-0-113-40.crawl.stripe.com', array( self::OFF_LIST ), 'verified' ),
			'Stripebot, other stripe.com host' => array( 'Stripebot', self::OFF_LIST, 'api.stripe.com', array( self::OFF_LIST ), 'failed' ),
			'WyszukiwarkaBot'                  => array( 'WyszukiwarkaBot', self::ELSEWHERE, '', array(), 'unverifiable' ),
			'inetdex-bot'                      => array( 'inetdex-bot', self::ELSEWHERE, '', array(), 'unverifiable' ),
		);
	}
}
