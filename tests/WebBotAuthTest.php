<?php
/**
 * Web Bot Auth signature checks (1.77.0): the Structured Fields parser, RFC 9421's own Ed25519
 * example, the draft's rules at log time, key lookup, and the pass that turns a valid signature
 * into a verdict.
 *
 * Keys are generated with sodium from fixed seeds, so the signatures are real Ed25519 signatures
 * over the exact base the plugin builds, not mocks of a verifier.
 *
 * @package Make_My_Site_Agent_Ready
 */

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/VerifyBacklogTest.php';

if ( ! function_exists( 'wp_safe_remote_get' ) ) {
	/**
	 * Test stub: the response queued for the URL, or false for a failed request.
	 *
	 * @param string $url  URL.
	 * @param array  $args Ignored.
	 * @return array|false
	 */
	function wp_safe_remote_get( $url, $args = array() ) {
		$GLOBALS['mmsar_test_fetches'][] = $url;
		return $GLOBALS['mmsar_test_http'][ $url ] ?? false;
	}
}
if ( ! function_exists( 'is_wp_error' ) ) {
	/**
	 * Test stub: a failed request is false.
	 *
	 * @param mixed $thing Value.
	 * @return bool
	 */
	function is_wp_error( $thing ) {
		return false === $thing;
	}
}
if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) {
	/**
	 * Test stub.
	 *
	 * @param array $response Response.
	 * @return int
	 */
	function wp_remote_retrieve_response_code( $response ) {
		return (int) ( $response['code'] ?? 0 );
	}
}
if ( ! function_exists( 'wp_remote_retrieve_body' ) ) {
	/**
	 * Test stub.
	 *
	 * @param array $response Response.
	 * @return string
	 */
	function wp_remote_retrieve_body( $response ) {
		return (string) ( $response['body'] ?? '' );
	}
}
if ( ! function_exists( 'wp_remote_retrieve_header' ) ) {
	/**
	 * Test stub.
	 *
	 * @param array  $response Response.
	 * @param string $header   Header name, lowercase.
	 * @return string
	 */
	function wp_remote_retrieve_header( $response, $header ) {
		return (string) ( $response['headers'][ $header ] ?? '' );
	}
}

/**
 * Web Bot Auth.
 */
final class WebBotAuthTest extends TestCase {

	private const ORIGIN = 'https://ora.ai';
	private const NOW    = 1796700000;

	/**
	 * The SQLite-backed $wpdb.
	 *
	 * @var Backlog_Sqlite_Wpdb
	 */
	private $db;

	protected function setUp(): void {
		parent::setUp();
		wp_stub_reset();
		$this->db                      = new Backlog_Sqlite_Wpdb();
		$GLOBALS['wpdb']               = $this->db;
		$GLOBALS['mmsar_test_http']    = array();
		$GLOBALS['mmsar_test_fetches'] = array();
		add_filter( 'mmsar_agent_log_reverse_lookup', static fn() => '' );
		add_filter( 'mmsar_agent_log_forward_lookup', static fn() => array() );
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'], $GLOBALS['mmsar_test_http'], $GLOBALS['mmsar_test_fetches'], $GLOBALS['wp_stub_options'][ MMSAR_Agent_Log_WBA::OPTION ] );
		parent::tearDown();
	}

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	/**
	 * A keypair from a fixed seed.
	 *
	 * @param string $seed_char One character, repeated into a 32-byte seed.
	 * @return array{secret: string, public: string, x: string, thumbprint: string}
	 */
	private static function keypair( $seed_char = 'a' ) {
		$pair   = sodium_crypto_sign_seed_keypair( str_repeat( $seed_char, 32 ) );
		$public = sodium_crypto_sign_publickey( $pair );
		$x      = rtrim( strtr( base64_encode( $public ), '+/', '-_' ), '=' );
		return array(
			'secret'     => sodium_crypto_sign_secretkey( $pair ),
			'public'     => $public,
			'x'          => $x,
			'thumbprint' => MMSAR_Agent_Log_WBA::thumbprint( $x ),
		);
	}

	/**
	 * A request to this site.
	 *
	 * @param string $agent_header Signature-Agent as sent.
	 * @return array
	 */
	private static function request( $agent_header ) {
		return array(
			'method'    => 'GET',
			'scheme'    => 'https',
			'authority' => 'Example.com:443',
			'target'    => '/blog/post/?x=1',
			'headers'   => array(
				'host'            => 'example.com',
				'signature-agent' => $agent_header,
			),
		);
	}

	/**
	 * A draft-form signed request: headers plus the base built by hand, independently of the
	 * plugin, so capture_from() is tested against the spec rather than against itself.
	 *
	 * @param array $over Overrides: params (string), components (string), agent (Signature-Agent).
	 * @return array{input: string, signature: string, agent: string, base: string, key: array}
	 */
	private static function signed( array $over = array() ) {
		$key        = self::keypair();
		$components = $over['components'] ?? '"@authority" "signature-agent";key="sig1"';
		$params     = $over['params'] ?? ';created=' . self::NOW . ';expires=' . ( self::NOW + 300 ) . ';keyid="' . $key['thumbprint'] . '";alg="ed25519";tag="web-bot-auth"';
		$agent      = $over['agent'] ?? 'sig1="https://ora.ai"';
		$base       = "\"@authority\": example.com\n\"signature-agent\";key=\"sig1\": \"https://ora.ai\"\n\"@signature-params\": (" . $components . ')' . $params;
		$signature  = sodium_crypto_sign_detached( $base, $key['secret'] );
		return array(
			'input'     => 'sig1=(' . $components . ')' . $params,
			'signature' => 'sig1=:' . base64_encode( $signature ) . ':',
			'agent'     => $agent,
			'base'      => $base,
			'key'       => $key,
		);
	}

	/**
	 * Seeds the key-directory cache for an origin.
	 *
	 * @param string $origin Origin.
	 * @param array  $jwks   JWKs.
	 * @return void
	 */
	private static function seed_directory( $origin, array $jwks ) {
		set_transient(
			'mmsar_wba_dir_' . md5( $origin ),
			array(
				'keys'        => MMSAR_Agent_Log_WBA::keys_for_cache( MMSAR_Agent_Log_WBA::parse_directory( (string) wp_json_encode( array( 'keys' => $jwks ) ) ) ),
				'fetched'     => time(),
				'fresh_until' => time() + HOUR_IN_SECONDS,
			),
			DAY_IN_SECONDS
		);
	}

	/**
	 * Stored check, data and verdict for every row, by id.
	 *
	 * @return array<int, array>
	 */
	private function rows() {
		$out = array();
		foreach ( $this->db->pdo->query( 'SELECT id, verified, sig_check, sig_data FROM wp_mmsar_agent_log ORDER BY id' ) as $row ) {
			$out[ (int) $row['id'] ] = $row;
		}
		return $out;
	}

	// -------------------------------------------------------------------------
	// Structured Fields and the RFC's own examples
	// -------------------------------------------------------------------------

	public function test_structured_fields_parse(): void {
		$dict = MMSAR_Structured_Fields::parse_dictionary( 'a=("x" y;p=1);q=?1, b=:aGk=:, c, d="e\\"f";g=1.5' );
		$this->assertNotNull( $dict );
		$this->assertSame( 'x', $dict['a']['value'][0]['value'] );
		$this->assertInstanceOf( MMSAR_SF_Token::class, $dict['a']['value'][1]['value'] );
		$this->assertSame( array( 'p' => 1 ), $dict['a']['value'][1]['params'] );
		$this->assertSame( array( 'q' => true ), $dict['a']['params'] );
		$this->assertSame( 'hi', $dict['b']['value']->bytes );
		$this->assertTrue( $dict['c']['value'] );
		$this->assertSame( 'e"f', $dict['d']['value'] );
		$this->assertSame( array( 'g' => 1.5 ), $dict['d']['params'] );
		$this->assertSame( '"e\\"f";g=1.5', MMSAR_Structured_Fields::serialize_item( $dict['d']['value'], $dict['d']['params'] ) );
	}

	/**
	 * @param string $bad Not a Dictionary.
	 */
	#[DataProvider( 'malformed' )]
	public function test_structured_fields_reject( string $bad ): void {
		$this->assertNull( MMSAR_Structured_Fields::parse_dictionary( $bad ) );
	}

	/**
	 * @return array<string, array{0:string}>
	 */
	public static function malformed(): array {
		return array(
			'unterminated string' => array( 'a="x' ),
			'unclosed list'       => array( 'a=("x"' ),
			'trailing comma'      => array( 'a=1,' ),
			'upper-case key'      => array( 'A=1' ),
			'bad bytes'           => array( 'a=:!!:' ),
		);
	}

	/**
	 * RFC 9421 appendix B.2.6: Ed25519 over a request, with the RFC's own key, base and signature.
	 */
	public function test_rfc9421_ed25519_example(): void {
		$input = MMSAR_Structured_Fields::parse_dictionary( 'sig-b26=("date" "@method" "@path" "@authority" "content-type" "content-length");created=1618884473;keyid="test-key-ed25519"' );
		$base  = MMSAR_Agent_Log_WBA::signature_base(
			$input['sig-b26']['value'],
			$input['sig-b26'],
			array(
				'method'    => 'POST',
				'scheme'    => 'https',
				'authority' => 'example.com',
				'target'    => '/foo?param=Value&Pet=dog',
				'headers'   => array(
					'date'           => 'Tue, 20 Apr 2021 02:07:55 GMT',
					'content-type'   => 'application/json',
					'content-length' => '18',
				),
			),
			array()
		);
		$this->assertSame(
			"\"date\": Tue, 20 Apr 2021 02:07:55 GMT\n\"@method\": POST\n\"@path\": /foo\n\"@authority\": example.com\n\"content-type\": application/json\n\"content-length\": 18\n\"@signature-params\": (\"date\" \"@method\" \"@path\" \"@authority\" \"content-type\" \"content-length\");created=1618884473;keyid=\"test-key-ed25519\"",
			$base
		);
		$signature = MMSAR_Structured_Fields::parse_dictionary( 'sig-b26=:wqcAqbmYJ2ji2glfAMaRy4gruYYnx2nEFN2HN6jrnDnQCK1u02Gb04v9EDgwUPiu4A0w6vuQv5lIp5WPpBKRCw==:' );
		$key       = base64_decode( strtr( 'JrQLj5P_89iXES9-vFgrIy29clF9CC_oPPsw3c5D0bs', '-_', '+/' ) );
		$this->assertTrue( MMSAR_Agent_Log_WBA::verify( $base, $signature['sig-b26']['value']->bytes, $key ) );
		$this->assertFalse( MMSAR_Agent_Log_WBA::verify( str_replace( 'POST', 'GET', $base ), $signature['sig-b26']['value']->bytes, $key ) );
	}

	/**
	 * RFC 8037 appendix A.3: the thumbprint of its Ed25519 example key.
	 */
	public function test_rfc8037_thumbprint(): void {
		$this->assertSame( 'kPrK_qmxVWaYVA9wwBF6Iuo3vVzz7TxHCTwXBygrS4k', MMSAR_Agent_Log_WBA::thumbprint( '11qYAYKxCrfVS_7TyWQHOg7hcvPapiMlrwIaaPcHURo' ) );
	}

	// -------------------------------------------------------------------------
	// At log time
	// -------------------------------------------------------------------------

	public function test_draft_form_is_stored_with_the_exact_base(): void {
		$s    = self::signed();
		$got  = MMSAR_Agent_Log_WBA::capture_from( self::ORIGIN, self::request( $s['agent'] ), $s['input'], $s['signature'], $s['agent'], self::NOW + 5 );
		$data = json_decode( $got['data'], true );
		$this->assertSame( MMSAR_Agent_Log_WBA::PENDING, $got['check'] );
		$this->assertSame( $s['base'], $data['b'] );
		$this->assertSame( $s['key']['thumbprint'], $data['k'] );
		$this->assertSame( self::NOW, $data['c'] );
	}

	public function test_target_uri_covers_scheme_host_and_query(): void {
		$input = MMSAR_Structured_Fields::parse_dictionary( 'sig1=("@target-uri" "@query" "@path" "@method" "@scheme");created=1' );
		$base  = MMSAR_Agent_Log_WBA::signature_base( $input['sig1']['value'], $input['sig1'], self::request( '' ), array() );
		$this->assertStringStartsWith( "\"@target-uri\": https://example.com/blog/post/?x=1\n\"@query\": ?x=1\n\"@path\": /blog/post/\n\"@method\": GET\n\"@scheme\": https\n", (string) $base );
	}

	/**
	 * @param array  $over   What to change from the draft form.
	 * @param int    $now    Arrival time.
	 * @param string $reason The rule that must be named.
	 */
	#[DataProvider( 'nonconforming' )]
	public function test_rule_breaks_are_stored_unchecked( array $over, int $now, string $reason ): void {
		$s = self::signed( $over );
		if ( isset( $over['signature'] ) ) {
			$s['signature'] = $over['signature'];
		}
		if ( isset( $over['input'] ) ) {
			$s['input'] = $over['input'];
		}
		$got = MMSAR_Agent_Log_WBA::capture_from( self::ORIGIN, self::request( $s['agent'] ), $s['input'], $s['signature'], $s['agent'], $now );
		$this->assertSame( MMSAR_Agent_Log_WBA::NONCONFORMING, $got['check'] );
		$this->assertSame( array( 'r' => $reason ), json_decode( $got['data'], true ) );
	}

	/**
	 * @return array<string, array{0:array,1:int,2:string}>
	 */
	public static function nonconforming(): array {
		$ok   = self::NOW + 5;
		$keyp = ';keyid="k";tag="web-bot-auth"';
		return array(
			'no web-bot-auth tag'           => array( array( 'params' => ';created=' . self::NOW . ';expires=' . ( self::NOW + 60 ) . ';keyid="k"' ), $ok, 'no-tag' ),
			'agent in neither form'         => array( array( 'agent' => 'https://ora.ai' ), $ok, 'label-mismatch-agent' ),
			'bare string, keyed component'  => array( array( 'agent' => '"https://ora.ai"' ), $ok, 'coverage' ),
			'agent under another label'     => array( array( 'agent' => 'sig2="https://ora.ai"' ), $ok, 'label-mismatch-agent' ),
			'signature under another label' => array( array( 'signature' => 'sig2=:AAAA:' ), $ok, 'label-mismatch-signature' ),
			'no expires'                    => array( array( 'params' => ';created=' . self::NOW . $keyp ), $ok, 'no-dates' ),
			'expired on arrival'            => array( array(), self::NOW + 400, 'stale' ),
			'created in the future'         => array( array(), self::NOW - 120, 'stale' ),
			'window over a day'             => array( array( 'params' => ';created=' . self::NOW . ';expires=' . ( self::NOW + 2 * DAY_IN_SECONDS ) . $keyp ), $ok, 'stale' ),
			'hmac'                          => array( array( 'params' => ';created=' . self::NOW . ';expires=' . ( self::NOW + 60 ) . ';alg="hmac-sha256"' . $keyp ), $ok, 'alg' ),
			'no keyid'                      => array( array( 'params' => ';created=' . self::NOW . ';expires=' . ( self::NOW + 60 ) . ';tag="web-bot-auth"' ), $ok, 'no-keyid' ),
			'agent not covered'             => array( array( 'components' => '"@authority"' ), $ok, 'coverage' ),
			'agent covered whole'           => array( array( 'components' => '"@authority" "signature-agent"' ), $ok, 'coverage' ),
			'request not covered'           => array( array( 'components' => '"@path" "signature-agent";key="sig1"' ), $ok, 'coverage' ),
			'component missing'             => array( array( 'components' => '"@authority" "signature-agent";key="sig1" "x-absent"' ), $ok, 'component' ),
			'unparsable input'              => array( array( 'input' => 'sig1=("@authority"' ), $ok, 'unparsable-input' ),
		);
	}

	/**
	 * The earlier drafts' bare-string Signature-Agent, covered whole as "signature-agent", is
	 * stored with the exact base and checks out against the operator's key (1.77.0). The
	 * header is still inside what was signed, so changing it breaks the signature.
	 */
	public function test_bare_string_agent_is_checked(): void {
		$key        = self::keypair();
		$components = '"@authority" "signature-agent"';
		$params     = ';created=' . self::NOW . ';expires=' . ( self::NOW + 300 ) . ';keyid="' . $key['thumbprint'] . '";tag="web-bot-auth"';
		$base       = "\"@authority\": example.com\n\"signature-agent\": \"https://ora.ai\"\n\"@signature-params\": (" . $components . ')' . $params;
		$input      = 'sig1=(' . $components . ')' . $params;
		$signature  = 'sig1=:' . base64_encode( sodium_crypto_sign_detached( $base, $key['secret'] ) ) . ':';

		$got = MMSAR_Agent_Log_WBA::capture_from( self::ORIGIN, self::request( '"https://ora.ai"' ), $input, $signature, '"https://ora.ai"', self::NOW + 5 );
		$this->assertSame( MMSAR_Agent_Log_WBA::PENDING, $got['check'] );
		$this->assertSame( $base, json_decode( $got['data'], true )['b'] );

		self::seed_directory( self::ORIGIN, array( array( 'kty' => 'OKP', 'crv' => 'Ed25519', 'x' => $key['x'] ) ) );
		$this->assertSame( MMSAR_Agent_Log_WBA::VALID, MMSAR_Agent_Log_WBA::check( self::ORIGIN, $got['data'] ) );

		$forged = MMSAR_Agent_Log_WBA::capture_from( self::ORIGIN, self::request( '"https://you.com"' ), $input, $signature, '"https://you.com"', self::NOW + 5 );
		$this->assertSame( MMSAR_Agent_Log_WBA::INVALID, MMSAR_Agent_Log_WBA::check( self::ORIGIN, $forged['data'] ), 'A swapped header no longer matches the signature.' );
	}

	/**
	 * The stored note gives back the rule a nonconforming signature broke (1.77.0 dev.3), on the
	 * row's signals and in a form the screen can describe.
	 */
	public function test_set_aside_reason_is_read_back(): void {
		$s    = self::signed( array( 'agent' => 'https://ora.ai' ) );
		$note = MMSAR_Agent_Log_WBA::capture_from( self::ORIGIN, self::request( $s['agent'] ), $s['input'], $s['signature'], $s['agent'], self::NOW + 5 )['data'];
		$this->assertSame( 'label-mismatch-agent', MMSAR_Agent_Log_WBA::reason_from_note( $note ) );
		$this->assertSame( 'unknown', MMSAR_Agent_Log_WBA::reason_from_note( '' ) );
		$this->assertSame( 'unknown', MMSAR_Agent_Log_WBA::reason_from_note( '{"k":"x","c":1,"s":"AA","b":"…"}' ), 'A pending row\'s data is not a reason.' );
		$this->assertStringContainsString( 'quoted address', MMSAR_Agent_Log_WBA::reason_label( 'label-mismatch-agent' ) );

		$signals = MMSAR_Agent_Log_Signals::for_row(
			array(
				'signature_agent' => self::ORIGIN,
				'sig_check'       => MMSAR_Agent_Log_WBA::NONCONFORMING,
				'sig_note'        => $note,
			)
		);
		$this->assertSame( 'label-mismatch-agent', $signals['signature_reason'] );
		$this->assertSame( '', MMSAR_Agent_Log_Signals::for_row( array( 'signature_agent' => self::ORIGIN ) )['signature_reason'] );
	}

	public function test_nothing_is_captured_while_switched_off_or_for_unlisted_signers(): void {
		$this->assertSame( array( 'check' => '', 'data' => '' ), MMSAR_Agent_Log_WBA::capture( self::ORIGIN ) );
		$GLOBALS['wp_stub_options'][ MMSAR_Agent_Log_WBA::OPTION ] = '1';
		$this->assertSame( array( 'check' => '', 'data' => '' ), MMSAR_Agent_Log_WBA::capture( 'https://attacker.example' ) );
		$this->assertSame( array( 'check' => '', 'data' => '' ), MMSAR_Agent_Log_WBA::capture( MMSAR_Agent_Log_Signals::UNNAMED ) );
	}

	// -------------------------------------------------------------------------
	// Keys
	// -------------------------------------------------------------------------

	public function test_key_lookup_by_thumbprint_or_kid_within_its_dates(): void {
		$key  = self::keypair();
		$keys = MMSAR_Agent_Log_WBA::parse_directory(
			(string) wp_json_encode(
				array(
					'keys' => array(
						array( 'kty' => 'OKP', 'crv' => 'Ed25519', 'x' => $key['x'], 'kid' => 'short', 'nbf' => 1000, 'exp' => 2000 ),
						array( 'kty' => 'RSA', 'n' => 'x', 'e' => 'AQAB' ),
						array( 'kty' => 'OKP', 'crv' => 'Ed25519', 'x' => 'tooshort' ),
					),
				)
			)
		);
		$this->assertCount( 1, $keys );
		$this->assertSame( $key['public'], MMSAR_Agent_Log_WBA::find_key( $keys, $key['thumbprint'], 1500 ) );
		$this->assertSame( $key['public'], MMSAR_Agent_Log_WBA::find_key( $keys, 'short', 1500 ) );
		$this->assertNull( MMSAR_Agent_Log_WBA::find_key( $keys, $key['thumbprint'], 2500 ) );
		$this->assertNull( MMSAR_Agent_Log_WBA::find_key( $keys, $key['thumbprint'], 500 ) );
		$this->assertNull( MMSAR_Agent_Log_WBA::find_key( $keys, 'other', 1500 ) );
		$this->assertNull( MMSAR_Agent_Log_WBA::parse_directory( '{"nope":1}' ) );
	}

	public function test_cache_lifetime_is_held_between_an_hour_and_a_day(): void {
		$this->assertSame( DAY_IN_SECONDS, MMSAR_Agent_Log_WBA::ttl( '' ) );
		$this->assertSame( HOUR_IN_SECONDS, MMSAR_Agent_Log_WBA::ttl( 'public, max-age=60' ) );
		$this->assertSame( 7200, MMSAR_Agent_Log_WBA::ttl( 'max-age=7200' ) );
		$this->assertSame( DAY_IN_SECONDS, MMSAR_Agent_Log_WBA::ttl( 'max-age=999999' ) );
	}

	public function test_directory_is_fetched_from_the_listed_origin_and_cached(): void {
		$key = self::keypair();
		$url = self::ORIGIN . MMSAR_Agent_Log_WBA::DIRECTORY_PATH;

		$GLOBALS['mmsar_test_http'][ $url ] = array(
			'code'    => 200,
			'body'    => wp_json_encode( array( 'keys' => array( array( 'kty' => 'OKP', 'crv' => 'Ed25519', 'x' => $key['x'] ) ) ) ),
			'headers' => array( 'cache-control' => 'max-age=7200' ),
		);
		$keys = MMSAR_Agent_Log_WBA::directory( self::ORIGIN, false );
		$this->assertSame( $key['public'], $keys[0]['raw'] );
		// The cached copy must survive a utf8mb4 option column: no raw bytes in it.
		$this->assertNotFalse( json_encode( get_transient( 'mmsar_wba_dir_' . md5( self::ORIGIN ) ) ) );
		MMSAR_Agent_Log_WBA::directory( self::ORIGIN, false );
		$this->assertSame( array( $url ), $GLOBALS['mmsar_test_fetches'] );

		// A failed refetch falls back to the copy on hand.
		unset( $GLOBALS['mmsar_test_http'][ $url ] );
		$cached                = get_transient( 'mmsar_wba_dir_' . md5( self::ORIGIN ) );
		$cached['fresh_until'] = time() - 1;
		set_transient( 'mmsar_wba_dir_' . md5( self::ORIGIN ), $cached, DAY_IN_SECONDS );
		$this->assertSame( $key['public'], MMSAR_Agent_Log_WBA::directory( self::ORIGIN, false )[0]['raw'] );

		// An origin that is not on the list is never fetched.
		$this->assertNull( MMSAR_Agent_Log_WBA::directory( 'https://attacker.example', false ) );
		$this->assertNotContains( 'https://attacker.example' . MMSAR_Agent_Log_WBA::DIRECTORY_PATH, $GLOBALS['mmsar_test_fetches'] );
	}

	// -------------------------------------------------------------------------
	// The pass
	// -------------------------------------------------------------------------

	public function test_valid_signature_verifies_the_named_crawler_and_nothing_else(): void {
		$GLOBALS['wp_stub_options'][ MMSAR_Agent_Log_WBA::OPTION ] = '1';
		$s    = self::signed();
		$data = MMSAR_Agent_Log_WBA::capture_from( self::ORIGIN, self::request( $s['agent'] ), $s['input'], $s['signature'], $s['agent'], self::NOW + 5 )['data'];
		self::seed_directory( self::ORIGIN, array( array( 'kty' => 'OKP', 'crv' => 'Ed25519', 'x' => $s['key']['x'] ) ) );

		$tampered = json_decode( $data, true );
		$tampered['b'] = str_replace( 'example.com', 'example.org', $tampered['b'] );

		$this->db->add_signed( 'OraBot', '203.0.113.9', MMSAR_Agent_Log_Verify::UNVERIFIABLE, self::ORIGIN, MMSAR_Agent_Log_WBA::PENDING, $data ); // 1: recognise-only bot.
		$this->db->add_signed( 'GPTBot', '203.0.113.9', MMSAR_Agent_Log_Verify::FAILED, self::ORIGIN, MMSAR_Agent_Log_WBA::PENDING, $data );       // 2: another operator's name.
		$this->db->add_signed( 'Mozilla/5.0 Chrome', '203.0.113.9', MMSAR_Agent_Log_Verify::UNCLAIMED, self::ORIGIN, MMSAR_Agent_Log_WBA::PENDING, $data ); // 3: no claim.
		$this->db->add_signed( 'OraBot', '203.0.113.9', MMSAR_Agent_Log_Verify::UNVERIFIABLE, self::ORIGIN, MMSAR_Agent_Log_WBA::PENDING, (string) wp_json_encode( $tampered ) ); // 4: broken.
		$this->db->add_signed( 'OraBot', '203.0.113.9', MMSAR_Agent_Log_Verify::UNVERIFIABLE, self::ORIGIN, MMSAR_Agent_Log_WBA::PENDING, $data, gmdate( 'Y-m-d H:i:s', time() - 3 * DAY_IN_SECONDS ) ); // 5: too old.

		$done = MMSAR_Agent_Log_WBA::run_pass( microtime( true ) + 10 );
		$rows = $this->rows();

		$this->assertSame( array( MMSAR_Agent_Log_Verify::VERIFIED, MMSAR_Agent_Log_WBA::VALID, '' ), array( $rows[1]['verified'], $rows[1]['sig_check'], $rows[1]['sig_data'] ) );
		$this->assertSame( array( MMSAR_Agent_Log_Verify::FAILED, MMSAR_Agent_Log_WBA::VALID ), array( $rows[2]['verified'], $rows[2]['sig_check'] ) );
		$this->assertSame( array( MMSAR_Agent_Log_Verify::UNCLAIMED, MMSAR_Agent_Log_WBA::VALID ), array( $rows[3]['verified'], $rows[3]['sig_check'] ) );
		// Invalid is never an accusation: the verdict stays what the address made it.
		$this->assertSame( array( MMSAR_Agent_Log_Verify::UNVERIFIABLE, MMSAR_Agent_Log_WBA::INVALID, '' ), array( $rows[4]['verified'], $rows[4]['sig_check'], $rows[4]['sig_data'] ) );
		$this->assertSame( array( MMSAR_Agent_Log_Verify::UNVERIFIABLE, MMSAR_Agent_Log_WBA::UNCHECKED, '' ), array( $rows[5]['verified'], $rows[5]['sig_check'], $rows[5]['sig_data'] ) );
		$this->assertSame( array( 'checked' => 4, 'valid' => 3, 'verified' => 1, 'unreachable' => array() ), $done );
	}

	public function test_valid_signature_overrides_a_stale_address_list(): void {
		$GLOBALS['wp_stub_options'][ MMSAR_Agent_Log_WBA::OPTION ] = '1';
		$s    = self::signed( array( 'agent' => 'sig1="https://ora.ai"' ) );
		$data = MMSAR_Agent_Log_WBA::capture_from( 'https://shapbot.parallel.ai', self::request( $s['agent'] ), $s['input'], $s['signature'], $s['agent'], self::NOW + 5 )['data'];
		self::seed_directory( 'https://shapbot.parallel.ai', array( array( 'kty' => 'OKP', 'crv' => 'Ed25519', 'x' => $s['key']['x'] ) ) );
		$this->db->add_signed( 'ShapBot', '192.0.2.77', MMSAR_Agent_Log_Verify::FAILED, 'https://shapbot.parallel.ai', MMSAR_Agent_Log_WBA::PENDING, $data );

		MMSAR_Agent_Log_WBA::run_pass( microtime( true ) + 10 );
		$this->assertSame( MMSAR_Agent_Log_Verify::VERIFIED, $this->rows()[1]['verified'] );
	}

	public function test_unreachable_directory_leaves_rows_waiting_and_unknown_key_reads_unchecked(): void {
		$GLOBALS['wp_stub_options'][ MMSAR_Agent_Log_WBA::OPTION ] = '1';
		$s    = self::signed();
		$data = MMSAR_Agent_Log_WBA::capture_from( self::ORIGIN, self::request( $s['agent'] ), $s['input'], $s['signature'], $s['agent'], self::NOW + 5 )['data'];
		$this->db->add_signed( 'OraBot', '203.0.113.9', MMSAR_Agent_Log_Verify::UNVERIFIABLE, self::ORIGIN, MMSAR_Agent_Log_WBA::PENDING, $data );
		$this->db->add_signed( 'OraBot', '203.0.113.9', MMSAR_Agent_Log_Verify::UNVERIFIABLE, self::ORIGIN, MMSAR_Agent_Log_WBA::PENDING, $data );

		$pass = MMSAR_Agent_Log_WBA::run_pass( microtime( true ) + 10 );
		$this->assertSame( MMSAR_Agent_Log_WBA::PENDING, $this->rows()[1]['sig_check'] );
		$this->assertCount( 1, $GLOBALS['mmsar_test_fetches'], 'One failed fetch per origin per pass.' );
		$this->assertSame( array( self::ORIGIN ), $pass['unreachable'], 'The pass names the directory it could not get.' );

		self::seed_directory( self::ORIGIN, array( array( 'kty' => 'OKP', 'crv' => 'Ed25519', 'x' => self::keypair( 'b' )['x'] ) ) );
		MMSAR_Agent_Log_WBA::run_pass( microtime( true ) + 10 );
		$this->assertSame( MMSAR_Agent_Log_WBA::UNCHECKED, $this->rows()[1]['sig_check'] );
		$this->assertSame( MMSAR_Agent_Log_Verify::UNVERIFIABLE, $this->rows()[1]['verified'] );
	}

	public function test_switched_off_checks_nothing_but_still_retires_old_rows(): void {
		$s    = self::signed();
		$data = MMSAR_Agent_Log_WBA::capture_from( self::ORIGIN, self::request( $s['agent'] ), $s['input'], $s['signature'], $s['agent'], self::NOW + 5 )['data'];
		$this->db->add_signed( 'OraBot', '203.0.113.9', '', self::ORIGIN, MMSAR_Agent_Log_WBA::PENDING, $data );
		$this->db->add_signed( 'OraBot', '203.0.113.9', '', self::ORIGIN, MMSAR_Agent_Log_WBA::PENDING, $data, gmdate( 'Y-m-d H:i:s', time() - 3 * DAY_IN_SECONDS ) );

		MMSAR_Agent_Log_WBA::run_pass( microtime( true ) + 10 );
		$rows = $this->rows();
		$this->assertSame( MMSAR_Agent_Log_WBA::PENDING, $rows[1]['sig_check'] );
		$this->assertSame( MMSAR_Agent_Log_WBA::UNCHECKED, $rows[2]['sig_check'] );
		$this->assertSame( array(), $GLOBALS['mmsar_test_fetches'] );
	}

	public function test_hourly_pass_runs_signatures_before_dns_and_the_trickle_does_not(): void {
		$GLOBALS['wp_stub_options'][ MMSAR_Agent_Log_WBA::OPTION ] = '1';
		$s    = self::signed();
		$data = MMSAR_Agent_Log_WBA::capture_from( self::ORIGIN, self::request( $s['agent'] ), $s['input'], $s['signature'], $s['agent'], self::NOW + 5 )['data'];
		self::seed_directory( self::ORIGIN, array( array( 'kty' => 'OKP', 'crv' => 'Ed25519', 'x' => $s['key']['x'] ) ) );
		$this->db->add_signed( 'OraBot', '203.0.113.9', MMSAR_Agent_Log_Verify::UNVERIFIABLE, self::ORIGIN, MMSAR_Agent_Log_WBA::PENDING, $data );

		MMSAR_Agent_Log_Verify::run_batch();
		$this->assertSame( MMSAR_Agent_Log_WBA::PENDING, $this->rows()[1]['sig_check'] );

		$done = MMSAR_Agent_Log_Verify::run_batch( MMSAR_Agent_Log_Verify::CRON_IPS, MMSAR_Agent_Log_Verify::CRON_BUDGET );
		$this->assertSame( MMSAR_Agent_Log_Verify::VERIFIED, $this->rows()[1]['verified'] );
		$this->assertSame( 1, $done['signed']['verified'] );
	}

	public function test_every_listed_operator_names_crawlers_the_log_recognises(): void {
		foreach ( MMSAR_Agent_Log_WBA::OPERATORS as $origin => $names ) {
			$this->assertMatchesRegularExpression( '~^https://[a-z0-9.\-]+$~', $origin );
			foreach ( $names as $name ) {
				$this->assertSame( $name, MMSAR_Agent_Log_Verify::claimed_name( $name ), $origin );
				$this->assertTrue( MMSAR_Agent_Log_WBA::confirms( $origin, $name ) );
			}
		}
		$this->assertFalse( MMSAR_Agent_Log_WBA::confirms( 'https://ora.ai', 'GPTBot' ) );
		$this->assertFalse( MMSAR_Agent_Log_WBA::confirms( 'https://attacker.example', 'OraBot' ) );
	}

	/**
	 * Epochal (1.78.0): its signer origin confirms Epochal-Search only. Epochal-User has never been
	 * seen and is not a recognised crawler, so the origin must not vouch for it, and the bare
	 * epochal.com origin is not the one its requests name.
	 */
	public function test_epochal_signer_confirms_epochal_search_only(): void {
		$this->assertTrue( MMSAR_Agent_Log_WBA::is_listed( 'https://crawler.epochal.com' ) );
		$this->assertTrue( MMSAR_Agent_Log_WBA::confirms( 'https://crawler.epochal.com', 'Epochal-Search' ) );
		$this->assertFalse( MMSAR_Agent_Log_WBA::confirms( 'https://crawler.epochal.com', 'Epochal-User' ) );
		$this->assertFalse( MMSAR_Agent_Log_WBA::confirms( 'https://crawler.epochal.com', 'OraBot' ) );
		$this->assertFalse( MMSAR_Agent_Log_WBA::is_listed( 'https://epochal.com' ) );
	}
}
