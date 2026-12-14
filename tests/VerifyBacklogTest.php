<?php
/**
 * The 1.77.0 backlog work: verdicts that need no lookup are settled as rows are logged and in a
 * pass, without taking a lookup's place, and an hourly WP-Cron pass checks the rest.
 *
 * The database is SQLite in memory, and the plugin's own prepared statements are run against it, so
 * what is tested is the SQL the plugin sends rather than a restatement of it.
 *
 * @package Make_My_Site_Agent_Ready
 */

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'mmsar_feature_enabled' ) ) {
	/**
	 * The plugin's feature switch, reduced to what these tests ask: is the log on.
	 *
	 * @param string $feature Feature key.
	 * @return bool
	 */
	function mmsar_feature_enabled( $feature ) {
		return 'agent_log' === $feature;
	}
}

if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}

// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed -- Test-only stubs for core's cron API.
if ( ! function_exists( 'wp_next_scheduled' ) ) {
	/**
	 * Core's wp_next_scheduled(), over an in-memory schedule.
	 *
	 * @param string $hook Hook.
	 * @return int|false
	 */
	function wp_next_scheduled( $hook ) {
		return isset( $GLOBALS['mmsar_test_cron'][ $hook ] ) ? $GLOBALS['mmsar_test_cron'][ $hook ]['at'] : false;
	}
}
if ( ! function_exists( 'wp_schedule_event' ) ) {
	/**
	 * Core's wp_schedule_event(), over an in-memory schedule.
	 *
	 * @param int    $at         First run.
	 * @param string $recurrence Recurrence.
	 * @param string $hook       Hook.
	 * @return bool
	 */
	function wp_schedule_event( $at, $recurrence, $hook ) {
		$GLOBALS['mmsar_test_cron'][ $hook ] = array(
			'at'         => $at,
			'recurrence' => $recurrence,
		);
		return true;
	}
}
if ( ! function_exists( 'update_option' ) ) {
	/**
	 * Core's update_option(), over the stub option store.
	 *
	 * @param string $name     Option.
	 * @param mixed  $value    Value.
	 * @param mixed  $autoload Ignored.
	 * @return bool
	 */
	function update_option( $name, $value, $autoload = null ) {
		$GLOBALS['wp_stub_options'][ $name ] = $value;
		return true;
	}
}
if ( ! function_exists( 'wp_clear_scheduled_hook' ) ) {
	/**
	 * Core's wp_clear_scheduled_hook(), over an in-memory schedule.
	 *
	 * @param string $hook Hook.
	 * @return int
	 */
	function wp_clear_scheduled_hook( $hook ) {
		$had = isset( $GLOBALS['mmsar_test_cron'][ $hook ] ) ? 1 : 0;
		unset( $GLOBALS['mmsar_test_cron'][ $hook ] );
		return $had;
	}
}
// phpcs:enable

/**
 * A $wpdb that runs the plugin's prepared statements on SQLite.
 */
final class Backlog_Sqlite_Wpdb {

	/**
	 * Table prefix.
	 *
	 * @var string
	 */
	public $prefix = 'wp_';

	/**
	 * The database.
	 *
	 * @var PDO
	 */
	public $pdo;

	/**
	 * Builds the log table with the columns verification reads and writes.
	 */
	public function __construct() {
		$this->pdo = new PDO( 'sqlite::memory:' );
		$this->pdo->exec( 'CREATE TABLE wp_mmsar_agent_log ( id INTEGER PRIMARY KEY AUTOINCREMENT, logged_at TEXT, agent TEXT, ip TEXT, verified TEXT DEFAULT "", verified_at TEXT NULL, signature_agent TEXT DEFAULT "", sig_check TEXT DEFAULT "", sig_data TEXT DEFAULT "" )' );
	}

	/**
	 * Adds a row.
	 *
	 * @param string $agent    Stored agent.
	 * @param string $ip       Stored address.
	 * @param string $verified Verdict, pending by default.
	 * @return void
	 */
	public function add( $agent, $ip, $verified = '' ) {
		$insert = $this->pdo->prepare( 'INSERT INTO wp_mmsar_agent_log ( logged_at, agent, ip, verified ) VALUES ( ?, ?, ?, ? )' );
		$insert->execute( array( gmdate( 'Y-m-d H:i:s' ), $agent, $ip, $verified ) );
	}

	/**
	 * Verdicts by agent and address, for assertions.
	 *
	 * @return array<string, string> "agent|ip" => verdict.
	 */
	public function verdicts() {
		$out = array();
		foreach ( $this->pdo->query( 'SELECT agent, ip, verified FROM wp_mmsar_agent_log ORDER BY id' ) as $row ) {
			$out[ $row['agent'] . '|' . $row['ip'] ] = (string) $row['verified'];
		}
		return $out;
	}

	/**
	 * Substitutes the arguments the way core does, quoting for SQLite.
	 *
	 * @param string $query   Query with %i, %s and %d placeholders.
	 * @param mixed  ...$args Arguments.
	 * @return string
	 */
	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$pdo = $this->pdo;
		return (string) preg_replace_callback(
			'/%[isd]/',
			static function ( $m ) use ( &$args, $pdo ) {
				$value = array_shift( $args );
				if ( '%i' === $m[0] ) {
					return '"' . str_replace( '"', '""', (string) $value ) . '"';
				}
				if ( '%d' === $m[0] ) {
					return (string) (int) $value;
				}
				return $pdo->quote( (string) $value );
			},
			$query
		);
	}

	/**
	 * Core's escaping for LIKE.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public function esc_like( $text ) {
		return addcslashes( $text, '_%\\' );
	}

	/**
	 * The only scalar read here is table_exists().
	 *
	 * @return string
	 */
	public function get_var() {
		return '1';
	}

	/**
	 * A column read.
	 *
	 * @param string $query Prepared query.
	 * @return array
	 */
	public function get_col( $query ) {
		return $this->pdo->query( $query )->fetchAll( PDO::FETCH_COLUMN );
	}

	/**
	 * A row read.
	 *
	 * @param string $query  Prepared query.
	 * @param string $output Ignored; always associative.
	 * @return array
	 */
	public function get_results( $query, $output = ARRAY_A ) {
		return $this->pdo->query( $query )->fetchAll( PDO::FETCH_ASSOC );
	}

	/**
	 * A write.
	 *
	 * @param string $query Prepared query.
	 * @return int Rows affected.
	 */
	public function query( $query ) {
		return (int) $this->pdo->exec( $query );
	}

	/**
	 * Core's update(), for the columns and WHERE shapes the plugin uses.
	 *
	 * @param string $table   Table.
	 * @param array  $data    Column => value.
	 * @param array  $where   Column => value.
	 * @return int Rows affected.
	 */
	public function update( $table, $data, $where ) {
		$set  = array();
		$args = array();
		foreach ( $data as $column => $value ) {
			$set[]  = $column . ' = ?';
			$args[] = $value;
		}
		$cond = array();
		foreach ( $where as $column => $value ) {
			$cond[] = $column . ' = ?';
			$args[] = $value;
		}
		$statement = $this->pdo->prepare( 'UPDATE ' . $table . ' SET ' . implode( ', ', $set ) . ' WHERE ' . implode( ' AND ', $cond ) );
		$statement->execute( $args );
		return $statement->rowCount();
	}

	/**
	 * Adds a signed row, as record() stores one.
	 *
	 * @param string $agent     Stored agent.
	 * @param string $ip        Stored address.
	 * @param string $verified  Verdict.
	 * @param string $origin    Signature-Agent origin.
	 * @param string $sig_check Stored check.
	 * @param string $sig_data  Stored data.
	 * @param string $logged_at UTC datetime.
	 * @return void
	 */
	public function add_signed( $agent, $ip, $verified, $origin, $sig_check, $sig_data, $logged_at = '' ) {
		$insert = $this->pdo->prepare( 'INSERT INTO wp_mmsar_agent_log ( logged_at, agent, ip, verified, signature_agent, sig_check, sig_data ) VALUES ( ?, ?, ?, ?, ?, ?, ? )' );
		$insert->execute( array( '' === $logged_at ? gmdate( 'Y-m-d H:i:s' ) : $logged_at, $agent, $ip, $verified, $origin, $sig_check, $sig_data ) );
	}
}

/**
 * Verdicts without a lookup, the grouped settle, the pass's lookup limit and the hourly event.
 */
final class VerifyBacklogTest extends TestCase {

	/**
	 * The SQLite-backed $wpdb.
	 *
	 * @var Backlog_Sqlite_Wpdb
	 */
	private $db;

	/**
	 * Reverse lookups made, by address.
	 *
	 * @var string[]
	 */
	private $lookups = array();

	/** Inside Anthropic's published 216.73.216.0/22. */
	private const CLAUDE_IN = '216.73.216.5';

	/** An address in no list. */
	private const ELSEWHERE = '192.0.2.77';

	/** A Chrome user-agent as the log stores it: no crawler named. */
	private const BROWSER = '(Macintosh; Intel Mac OS X 10_15_7) Chrome/140.0.0.0 Safari/537.36';

	protected function setUp(): void {
		parent::setUp();
		wp_stub_reset();
		$this->db                   = new Backlog_Sqlite_Wpdb();
		$GLOBALS['wpdb']            = $this->db;
		$GLOBALS['mmsar_test_cron'] = array();
		$this->lookups              = array();
		$lookups                    = &$this->lookups;
		add_filter(
			'mmsar_agent_log_reverse_lookup',
			static function ( $host, $ip ) use ( &$lookups ) {
				$lookups[] = $ip;
				return '';
			},
			10,
			2
		);
		add_filter( 'mmsar_agent_log_forward_lookup', static fn() => array() );
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'], $GLOBALS['mmsar_test_cron'] );
		parent::tearDown();
	}

	// -------------------------------------------------------------------------
	// At record time: string tests only
	// -------------------------------------------------------------------------

	/**
	 * @param string $agent    Stored agent.
	 * @param string $ip       Stored address.
	 * @param string $expected Verdict, '' for pending.
	 */
	#[DataProvider( 'atRecord' )]
	public function test_verdict_at_record( string $agent, string $ip, string $expected ): void {
		$this->assertSame( $expected, MMSAR_Agent_Log_Verify::verdict_at_record( $agent, $ip ) );
	}

	/**
	 * @return array<string, array{0:string,1:string,2:string}>
	 */
	public static function atRecord(): array {
		return array(
			'browser, no crawler named'        => array( self::BROWSER, '86.209.233.0', 'unclaimed' ),
			'curl'                             => array( 'curl/8.7.1', self::ELSEWHERE, 'unclaimed' ),
			'Claude Code is a client'          => array( 'Claude-User (claude-code/2.1.332)', '86.209.233.0', 'client' ),
			'SemrushBot has no method'         => array( 'SemrushBot', self::ELSEWHERE, 'unverifiable' ),
			'RobomiriBot is recognise-only'    => array( 'RobomiriBot', self::ELSEWHERE, 'unverifiable' ),
			'TrustedByPeople is recognise-only' => array( 'TrustedByPeople', self::ELSEWHERE, 'unverifiable' ),
			'ClaudeBot needs its range'        => array( 'ClaudeBot', self::CLAUDE_IN, '' ),
			'ClaudeBot at network precision'   => array( 'ClaudeBot', '216.73.216.0', 'unverifiable' ),
			'Googlebot needs DNS'              => array( 'Googlebot', self::ELSEWHERE, '' ),
			'AprycoBot has both methods'       => array( 'AprycoBot', '46.4.88.87', '' ),
			'Epochal-Search has a range'       => array( 'Epochal-Search', '144.24.14.84', '' ),
		);
	}

	/**
	 * Whatever record time decides, a full pass decides the same way.
	 *
	 * @param string $agent    Stored agent.
	 * @param string $ip       Stored address.
	 * @param string $expected Verdict at record time, '' for pending.
	 */
	#[DataProvider( 'atRecord' )]
	public function test_record_time_agrees_with_a_pass( string $agent, string $ip, string $expected ): void {
		if ( '' === $expected ) {
			$this->addToAssertionCount( 1 );
			return;
		}
		$this->assertSame( $expected, MMSAR_Agent_Log_Verify::verdict_for( $agent, $ip ) );
	}

	// -------------------------------------------------------------------------
	// Without a lookup
	// -------------------------------------------------------------------------

	/**
	 * @param string $agent    Stored agent.
	 * @param string $ip       Stored address.
	 * @param string $expected Verdict, '' when only DNS can answer.
	 */
	#[DataProvider( 'withoutLookup' )]
	public function test_verdict_without_lookup( string $agent, string $ip, string $expected ): void {
		$this->assertSame( $expected, MMSAR_Agent_Log_Verify::verdict_without_lookup( $agent, $ip ) );
		$this->assertSame( array(), $this->lookups, 'No reverse lookup may be made.' );
	}

	/**
	 * @return array<string, array{0:string,1:string,2:string}>
	 */
	public static function withoutLookup(): array {
		return array(
			'ClaudeBot in range'          => array( 'ClaudeBot', self::CLAUDE_IN, 'verified' ),
			'ClaudeBot off range'         => array( 'ClaudeBot', self::ELSEWHERE, 'failed' ),
			'Epochal-Search listed'       => array( 'Epochal-Search', '144.24.14.84', 'verified' ),
			'Epochal-Search off list'     => array( 'Epochal-Search', self::ELSEWHERE, 'failed' ),
			'AprycoBot listed'            => array( 'AprycoBot', '46.4.88.87', 'verified' ),
			// Withdrawn in 1.79.0: off the list now, so it needs a lookup like any other address.
			'AprycoBot withdrawn'         => array( 'AprycoBot', '167.233.108.67', '' ),
			'AprycoBot off list'          => array( 'AprycoBot', self::ELSEWHERE, '' ),
			'Googlebot'                   => array( 'Googlebot', self::ELSEWHERE, '' ),
			'Googlebot, not an address'   => array( 'Googlebot', 'nonsense', 'nodns' ),
			'browser'                     => array( self::BROWSER, self::ELSEWHERE, 'unclaimed' ),
		);
	}

	/**
	 * A cached DNS verdict answers without a lookup; a range answer is not cached.
	 */
	public function test_only_dns_answers_are_cached(): void {
		$this->assertSame( 'nodns', MMSAR_Agent_Log_Verify::verdict_for( 'Googlebot', self::ELSEWHERE ) );
		$this->assertCount( 1, $this->lookups );
		$this->assertSame( 'nodns', MMSAR_Agent_Log_Verify::verdict_without_lookup( 'Googlebot', self::ELSEWHERE ) );
		$this->assertCount( 1, $this->lookups, 'The cached answer needs no second lookup.' );

		$before = $GLOBALS['wp_stub_transients'];
		MMSAR_Agent_Log_Verify::verdict_for( 'ClaudeBot', self::CLAUDE_IN );
		$this->assertSame( $before, $GLOBALS['wp_stub_transients'], 'A range answer is worked out each time, not cached.' );
	}

	/**
	 * AprycoBot off its list falls through to its hostname, as RiverBot does.
	 */
	public function test_apryco_off_list_is_checked_by_hostname(): void {
		add_filter( 'mmsar_agent_log_reverse_lookup', static fn() => 'aprycobot-9.apryco.com', 20 );
		add_filter( 'mmsar_agent_log_forward_lookup', static fn() => array( '203.0.113.40' ), 20 );
		$this->assertSame( 'verified', MMSAR_Agent_Log_Verify::verdict_for( 'AprycoBot', '203.0.113.40' ) );
	}

	// -------------------------------------------------------------------------
	// The grouped settle and the pass
	// -------------------------------------------------------------------------

	/**
	 * One update per agent settles every name-only row, whatever its address.
	 */
	public function test_settle_by_agent(): void {
		for ( $i = 1; $i <= 40; $i++ ) {
			$this->db->add( self::BROWSER, '86.209.' . $i . '.0' );
		}
		$this->db->add( 'SemrushBot', self::ELSEWHERE );
		$this->db->add( 'ClaudeBot', self::CLAUDE_IN );
		$this->db->add( self::BROWSER, '10.0.0.0', 'unclaimed' );

		$this->assertSame( 41, MMSAR_Agent_Log::settle_by_agent() );

		$verdicts = $this->db->verdicts();
		$this->assertSame( 'unclaimed', $verdicts[ self::BROWSER . '|86.209.40.0' ] );
		$this->assertSame( 'unverifiable', $verdicts[ 'SemrushBot|' . self::ELSEWHERE ] );
		$this->assertSame( '', $verdicts[ 'ClaudeBot|' . self::CLAUDE_IN ], 'An address-dependent row is left for the pass.' );
		$this->assertSame( array(), $this->lookups );
	}

	/**
	 * Free rows no longer take a lookup's place: a two-lookup pass clears everything that needs no
	 * DNS and stops at its second lookup.
	 */
	public function test_free_rows_do_not_count_against_the_lookup_limit(): void {
		for ( $i = 1; $i <= 30; $i++ ) {
			$this->db->add( self::BROWSER, '86.209.' . $i . '.0' );
		}
		$this->db->add( 'SemrushBot', self::ELSEWHERE );
		$this->db->add( 'ClaudeBot', self::CLAUDE_IN );
		$this->db->add( 'ClaudeBot', '198.51.100.9' );
		$this->db->add( 'Epochal-Search', '129.153.73.166' );
		$this->db->add( 'Googlebot', '203.0.113.1' );
		$this->db->add( 'Googlebot', '203.0.113.2' );
		$this->db->add( 'Googlebot', '203.0.113.3' );

		$done = MMSAR_Agent_Log_Verify::run_batch( 2, 30.0 );

		$this->assertSame( 2, $done['ips'], 'Only DNS lookups count.' );
		$this->assertCount( 2, $this->lookups );
		$this->assertSame( 31, $done['settled'] );
		$this->assertFalse( $done['exhausted'] );

		$verdicts = $this->db->verdicts();
		$this->assertSame( 'verified', $verdicts[ 'ClaudeBot|' . self::CLAUDE_IN ] );
		$this->assertSame( 'failed', $verdicts['ClaudeBot|198.51.100.9'] );
		$this->assertSame( 'verified', $verdicts['Epochal-Search|129.153.73.166'] );
		$pending = array_keys( array_filter( $verdicts, static fn( $v ) => '' === $v ) );
		$this->assertCount( 1, $pending, 'One Googlebot address is left for the next pass.' );

		$again = MMSAR_Agent_Log_Verify::run_batch( 2, 30.0 );
		$this->assertSame( 1, $again['ips'] );
		$this->assertTrue( $again['exhausted'] );
		$this->assertNotContains( '', $this->db->verdicts() );
	}

	/**
	 * A pair with a row waiting is looked up before a `nodns` pair due its daily retry, even when
	 * the retry is newer (1.77.0 dev.3). Mixed newest first, one slow retry used a live pass's
	 * whole budget and the waiting rows were never reached.
	 */
	public function test_waiting_pairs_come_before_retries(): void {
		$this->db->add( 'Googlebot', '203.0.113.1' );
		$this->db->add( 'Googlebot', '203.0.113.2', 'nodns' );
		$this->db->pdo->exec( "UPDATE wp_mmsar_agent_log SET verified_at = '2026-01-01 00:00:00' WHERE verified = 'nodns'" );

		$done = MMSAR_Agent_Log_Verify::run_batch( 1, 30.0 );
		$this->assertSame( array( '203.0.113.1' ), $this->lookups );
		$this->assertSame( 0, $done['retries'] );
	}

	/**
	 * Retries are capped per pass, whatever the lookup limit.
	 */
	public function test_retries_are_capped(): void {
		for ( $i = 1; $i <= MMSAR_Agent_Log_Verify::RETRY_MAX + 3; $i++ ) {
			$this->db->add( 'Googlebot', '203.0.113.' . $i, 'nodns' );
		}
		$this->db->pdo->exec( "UPDATE wp_mmsar_agent_log SET verified_at = '2026-01-01 00:00:00'" );
		$this->db->add( 'Googlebot', '198.51.100.1' );

		$done = MMSAR_Agent_Log_Verify::run_batch( 50, 30.0 );
		$this->assertSame( '198.51.100.1', $this->lookups[0], 'The waiting pair first.' );
		$this->assertSame( MMSAR_Agent_Log_Verify::RETRY_MAX, $done['retries'] );
		$this->assertCount( MMSAR_Agent_Log_Verify::RETRY_MAX + 1, $this->lookups );
		$this->assertFalse( $done['exhausted'], 'Skipped retries wait for the next pass.' );
	}

	/**
	 * Nothing pending: the pass looks up nothing and says it is finished.
	 */
	public function test_an_empty_backlog_is_exhausted(): void {
		$this->db->add( 'ClaudeBot', self::CLAUDE_IN, 'verified' );
		$done = MMSAR_Agent_Log_Verify::run_batch();
		$this->assertTrue( $done['exhausted'] );
		$this->assertSame( 0, $done['rows'] );
	}

	// -------------------------------------------------------------------------
	// The hourly event
	// -------------------------------------------------------------------------

	/**
	 * With the log on, opening wp-admin schedules one hourly event, once.
	 */
	public function test_schedule_follows_the_log(): void {
		MMSAR_Agent_Log_Verify::sync_schedule();
		$this->assertArrayHasKey( MMSAR_Agent_Log_Verify::CRON_HOOK, $GLOBALS['mmsar_test_cron'] );
		$this->assertSame( 'hourly', $GLOBALS['mmsar_test_cron'][ MMSAR_Agent_Log_Verify::CRON_HOOK ]['recurrence'] );

		$at = $GLOBALS['mmsar_test_cron'][ MMSAR_Agent_Log_Verify::CRON_HOOK ]['at'];
		MMSAR_Agent_Log_Verify::sync_schedule();
		$this->assertSame( $at, $GLOBALS['mmsar_test_cron'][ MMSAR_Agent_Log_Verify::CRON_HOOK ]['at'], 'A second admin load does not reschedule.' );

		MMSAR_Agent_Log_Verify::unschedule();
		$this->assertArrayNotHasKey( MMSAR_Agent_Log_Verify::CRON_HOOK, $GLOBALS['mmsar_test_cron'] );
	}

	/**
	 * The hourly pass is a run_batch() with the cron limits.
	 */
	public function test_scheduled_pass_checks_the_backlog(): void {
		$this->db->add( self::BROWSER, '86.209.1.0' );
		$this->db->add( 'Googlebot', '203.0.113.1' );
		MMSAR_Agent_Log_Verify::run_scheduled();
		$this->assertCount( 1, $this->lookups );
		$this->assertNotContains( '', $this->db->verdicts() );
	}

	/**
	 * Each hourly run is recorded, for the screen and the ability (1.77.0 dev.3).
	 */
	public function test_scheduled_pass_records_its_run(): void {
		$this->assertSame( '', MMSAR_Agent_Log_Verify::last_run()['last_finished'], 'Nothing before the first run.' );
		MMSAR_Agent_Log_Verify::sync_schedule();
		$this->db->add( self::BROWSER, '86.209.1.0' );
		$this->db->add( 'Googlebot', '203.0.113.1' );
		MMSAR_Agent_Log_Verify::run_scheduled();

		$run = MMSAR_Agent_Log_Verify::last_run();
		$this->assertTrue( $run['scheduled'] );
		$this->assertNotSame( '', $run['next_run'] );
		$this->assertNotSame( '', $run['last_finished'] );
		$this->assertSame( 1, $run['lookups'] );
		$this->assertSame( 2, $run['rows'] );
		$this->assertFalse( $run['died'] );
		$this->assertSame( array(), $run['unreachable_directories'] );
	}

	/**
	 * A run that started long ago and never finished reads as cut off; one still going does not.
	 */
	public function test_a_run_that_never_finished_reads_as_died(): void {
		$GLOBALS['wp_stub_options'][ MMSAR_Agent_Log_Verify::LAST_RUN_OPTION ] = array( 'started' => time() - HOUR_IN_SECONDS );
		$this->assertTrue( MMSAR_Agent_Log_Verify::last_run()['died'] );
		$this->assertFalse( MMSAR_Agent_Log_Verify::last_run()['scheduled'] );

		$GLOBALS['wp_stub_options'][ MMSAR_Agent_Log_Verify::LAST_RUN_OPTION ] = array( 'started' => time() - 30 );
		$this->assertFalse( MMSAR_Agent_Log_Verify::last_run()['died'], 'Still running.' );
	}
}
