<?php
/**
 * The 1.77.0 round's bots, from the 2026-12-07 bot watch: AprycoBot, Epochal-Search, RobomiriBot
 * and TrustedByPeople.
 *
 * User-agents are the exact values in miriamschwab.me's log or the operators' documentation.
 * Addresses are from the two lists as re-read on 2026-12-08; Apryco's hosts are what its listed
 * addresses resolved to that day. Apryco's list shrank to one address in 1.79.0.
 *
 * @package Make_My_Site_Agent_Ready
 */

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Recognition, categories, ranges and verdicts for the four new names.
 */
final class BotWatchDecember07Test extends TestCase {

	private const APRYCO_UA   = 'AprycoBot/0.1 (+https://apryco.com/bot)';
	private const EPOCHAL_UA  = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36 (compatible; Epochal-Search/1.0; +https://crawler.epochal.com)';
	private const ROBOMIRI_UA = 'RobomiriBot/0.1 (+https://crawl.robomiri.com/)';
	private const TBP_UA      = 'Mozilla/5.0 (compatible; TrustedByPeople.com Bot/1.0; +https://trustedbypeople.com/bot)';
	/** Undocumented, seen once in late November. */
	private const TBP_CHECK_UA = 'TrustedByPeople-check/1.0';
	/** Documented, never seen, and deliberately not recognised. */
	private const EPOCHAL_USER_UA = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36 (compatible; Epochal-User/1.0; +https://epochal-user.crawler.epochal.com)';

	/** An address in no list, with no PTR. */
	private const ELSEWHERE = '192.0.2.77';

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
			'AprycoBot'             => array( self::APRYCO_UA, 'AprycoBot' ),
			'Epochal-Search'        => array( self::EPOCHAL_UA, 'Epochal-Search' ),
			'RobomiriBot'           => array( self::ROBOMIRI_UA, 'RobomiriBot' ),
			'TrustedByPeople'       => array( self::TBP_UA, 'TrustedByPeople' ),
			'TrustedByPeople-check' => array( self::TBP_CHECK_UA, 'TrustedByPeople' ),
		);
	}

	/**
	 * Epochal-User is not recognised: it would match nothing in AGENTS.
	 */
	public function test_epochal_user_is_not_recognised(): void {
		$this->assertSame( '', MMSAR_Agent_Log_Verify::claimed_name( MMSAR_Agent_Log::label_for( self::EPOCHAL_USER_UA, true ) ) );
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
			'AprycoBot'       => array( 'AprycoBot', 'ai-search' ),
			'Epochal-Search'  => array( 'Epochal-Search', 'ai-search' ),
			'RobomiriBot'     => array( 'RobomiriBot', 'search-engine' ),
			'TrustedByPeople' => array( 'TrustedByPeople', 'other' ),
		);
	}

	/**
	 * Both lists bundled with every address, and Apryco's hostname kept beside its list.
	 */
	public function test_methods(): void {
		$ranges = MMSAR_Agent_Log_Verify::verify_ranges();
		// 1.79.0: Apryco now publishes one address; the other three were withdrawn on 2026-12-14.
		$this->assertSame( array( '46.4.88.87/32' ), $ranges['apryco']['v4'] );
		$this->assertSame( array( '129.153.73.166/32', '144.24.14.84/32', '161.153.35.148/32', '129.153.206.251/32' ), $ranges['epochal']['v4'] );
		$this->assertSame( 'apryco', MMSAR_Agent_Log_Verify::VERIFY_RANGES['AprycoBot'] );
		$this->assertSame( 'epochal', MMSAR_Agent_Log_Verify::VERIFY_RANGES['Epochal-Search'] );
		$this->assertSame( array( 'apryco.com' ), MMSAR_Agent_Log_Verify::VERIFY_HOSTS['AprycoBot'] );
		$this->assertArrayNotHasKey( 'Epochal-Search', MMSAR_Agent_Log_Verify::VERIFY_HOSTS );
		$this->assertFalse( MMSAR_Agent_Log_Verify::has_method( 'RobomiriBot' ) );
		$this->assertFalse( MMSAR_Agent_Log_Verify::has_method( 'TrustedByPeople' ) );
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
			'AprycoBot, listed with PTR'        => array( 'AprycoBot', '46.4.88.87', 'aprycobot-1.apryco.com', array( '46.4.88.87' ), 'verified' ),
			// Withdrawn in 1.79.0: off Apryco's list and its PTR no longer under apryco.com.
			'AprycoBot, withdrawn, no PTR'      => array( 'AprycoBot', '167.233.108.67', '', array(), 'failed' ),
			'AprycoBot, new address by host'    => array( 'AprycoBot', '203.0.113.40', 'aprycobot-9.apryco.com', array( '203.0.113.40' ), 'verified' ),
			'AprycoBot, lookalike host'         => array( 'AprycoBot', '203.0.113.40', 'aprycobot-9.apryco.com.example.net', array( '203.0.113.40' ), 'failed' ),
			'AprycoBot, off list, no PTR'       => array( 'AprycoBot', self::ELSEWHERE, '', array(), 'failed' ),
			'Epochal-Search, listed'            => array( 'Epochal-Search', '161.153.35.148', '', array(), 'verified' ),
			'Epochal-Search, stored Chrome shape' => array( '(compatible; Epochal-Search/1.0; +https://crawler.epochal.com) (X11; Linux x86_64) Chrome', '129.153.206.251', '', array(), 'verified' ),
			'Epochal-Search, off list'          => array( 'Epochal-Search', self::ELSEWHERE, '', array(), 'failed' ),
			'RobomiriBot'                       => array( 'RobomiriBot', self::ELSEWHERE, '', array(), 'unverifiable' ),
			'TrustedByPeople'                   => array( 'TrustedByPeople', self::ELSEWHERE, '', array(), 'unverifiable' ),
		);
	}
}
