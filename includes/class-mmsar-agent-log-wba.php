<?php
/**
 * Web Bot Auth signature checks for the Agent Log (1.77.0).
 *
 * A crawler that signs its requests (HTTP Message Signatures, RFC 9421, profiled by
 * draft-ietf-webbotauth-httpsig-protocol) can be identified by its key rather than its address.
 * Until 1.77.0 the log recorded the claim and never checked it. This class checks it, in two
 * halves that never meet on the same request:
 *
 * 1. **While the request is logged** (capture()): string work only. If the owner switched checks
 *    on and the signer is on the OPERATORS allowlist, the draft's rules are applied to the headers
 *    and the exact text that was signed (the "signature base") is built from the request and
 *    stored on the row with the signature. No key is fetched and no cryptography runs, so serving
 *    a page costs nothing more than parsing three headers.
 * 2. **In the hourly check and the admin passes** (run_pass()): each signer's key directory is
 *    fetched from the address built out of the allowlisted origin (never from the header), cached,
 *    and the stored signature is checked with Ed25519. The stored base is then cleared.
 *
 * What a result means, and what it never means:
 *
 * - **Valid, from the operator the user-agent names**: the row reads Verified, whatever its
 *   address check said, because a key is stronger evidence than a range list that can be stale.
 * - **Invalid never reads Spoofed.** A proxy that rewrites a header or a clock that drifts can
 *   break a genuine signature, so the row keeps the verdict its address gives it.
 * - **Identity only.** A valid signature changes no robots.txt rule and no access decision.
 *
 * @package Make_My_Site_Agent_Ready
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * MMSAR Agent Log Web Bot Auth.
 */
class MMSAR_Agent_Log_WBA {

	/**
	 * Option switching the checks on. Off by default, because checking means fetching key files
	 * from the operators on the list (see readme.txt, External services).
	 */
	const OPTION = 'mmsar_agent_log_wba';

	/**
	 * Where an operator's key directory lives, under its origin.
	 */
	const DIRECTORY_PATH = '/.well-known/http-message-signatures-directory';

	/**
	 * The `tag` a Web Bot Auth signature declares.
	 */
	const TAG = 'web-bot-auth';

	/**
	 * Stored sig_check values. '' is an unsigned row, or one logged while checks were off.
	 */
	const PENDING       = 'pending';
	const VALID         = 'valid';
	const INVALID       = 'invalid';
	const NONCONFORMING = 'nonconforming';
	const UNCHECKED     = 'unchecked';

	/**
	 * A stored signature older than this is given up on: a rotated key may be gone by then.
	 */
	const MAX_AGE = 2 * DAY_IN_SECONDS;

	/**
	 * Longest validity window a signature may declare, expires minus created.
	 */
	const MAX_WINDOW = DAY_IN_SECONDS;

	/**
	 * Clock difference tolerated between the signer and this server, in seconds.
	 */
	const SKEW = 60;

	/**
	 * Longest stored signature data; the column is varchar(2048).
	 */
	const DATA_MAX = 2048;

	/**
	 * Longest header value read.
	 */
	const HEADER_MAX = 4096;

	/**
	 * Rows checked per pass.
	 */
	const PASS_ROWS = 200;

	/**
	 * How long a fetched key directory is trusted without asking again, unless Cache-Control says
	 * less (never below CACHE_MIN), and how long a copy is used when a new fetch fails.
	 */
	const CACHE_MAX   = DAY_IN_SECONDS;
	const CACHE_MIN   = HOUR_IN_SECONDS;
	const STALE_LIMIT = 7 * DAY_IN_SECONDS;

	/**
	 * Operators whose signatures are checked: the signer's origin, as stored in signature_agent,
	 * mapped to the crawler names a valid signature from it confirms.
	 *
	 * Each entry was matched on miriamschwab.me's log on 2026-12-08: the origin is what that bot's
	 * requests named in Signature-Agent, and its key directory answered with Ed25519 keys. An origin
	 * not listed here is never fetched, so a forged Signature-Agent cannot make this site request an
	 * address of the caller's choosing. ChatGPT agent's requests carry a browser user-agent, which
	 * names no crawler, so a valid chatgpt.com signature confirms ChatGPT-User only.
	 *
	 * crawler.epochal.com was added in 1.78.0: 10 signed Epochal-Search requests on the live log
	 * between 2026-12-11 and 2026-12-12 named it, and its directory answered on 2026-12-12 with one
	 * Ed25519 key. Epochal-User is documented but has never been seen, so only Epochal-Search is
	 * confirmed by it.
	 *
	 * Four were added in 1.80.0. On 2026-12-28 each origin was the one its bot's signed requests named
	 * on the live log, and each directory answered with Ed25519 keys. Shap-User has its own origin,
	 * apart from ShapBot's, so neither signer confirms the other.
	 */
	const OPERATORS = array(
		'https://chatgpt.com'              => array( 'ChatGPT-User' ),
		'https://agent.bot.goog'           => array( 'Google-Agent' ),
		'https://assistbot.duckduckgo.com' => array( 'DuckAssistBot' ),
		'https://bot.duckduckgo.com'       => array( 'DuckDuckBot' ),
		'https://shapbot.parallel.ai'      => array( 'ShapBot' ),
		'https://you.com'                  => array( 'YouBot' ),
		'https://ahrefs.com'               => array( 'AhrefsBot' ),
		'https://river.ai'                 => array( 'RiverBot' ),
		'https://iframely.com'             => array( 'Iframely' ),
		'https://apryco.com'               => array( 'AprycoBot' ),
		'https://api.lyrenth.com'          => array( 'AIWebIndex' ),
		'https://ora.ai'                   => array( 'OraBot' ),
		'https://www.mapthenet.org'        => array( 'MapTheNetBot' ),
		'https://domainsbot.com'           => array( 'Pandalytics' ),
		'https://crawler.exa.ai'           => array( 'ExaSearchBot' ),
		'https://exauser.crawler.exa.ai'   => array( 'ExaUser' ),
		'https://parallaxsearch.com'       => array( 'SojournerBot' ),
		'https://agenticweb.wiki'          => array( 'agenticweb-probe' ),
		'https://crawler.epochal.com'      => array( 'Epochal-Search' ),
		'https://crawler.mirendil.dev'     => array( 'MirendilBot' ),
		'https://cartographer.so'          => array( 'CartographerBot' ),
		'https://shap-user.parallel.ai'    => array( 'Shap-User' ),
		'https://my.thirtydash.app'        => array( 'ThirtyDash' ),
	);

	/**
	 * Whether the owner has switched signature checks on.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return '1' === (string) get_option( self::OPTION, '' );
	}

	/**
	 * Whether an origin is on the allowlist.
	 *
	 * @param string $origin Stored signature_agent value.
	 * @return bool
	 */
	public static function is_listed( $origin ) {
		return isset( self::OPERATORS[ (string) $origin ] );
	}

	/**
	 * Whether a valid signature from this origin confirms this stored agent.
	 *
	 * @param string $origin Signer origin.
	 * @param string $agent  Stored agent value.
	 * @return bool
	 */
	public static function confirms( $origin, $agent ) {
		if ( ! self::is_listed( $origin ) ) {
			return false;
		}
		$claimed = MMSAR_Agent_Log_Verify::claimed_name( $agent );
		return '' !== $claimed && in_array( $claimed, self::OPERATORS[ $origin ], true );
	}

	/**
	 * Display label for a stored sig_check value.
	 *
	 * @param string $check Stored value.
	 * @return string
	 */
	public static function label( $check ) {
		switch ( (string) $check ) {
			case self::VALID:
				return __( 'signature valid', 'make-my-site-agent-ready' );
			case self::INVALID:
				return __( 'signature did not check out', 'make-my-site-agent-ready' );
			case self::NONCONFORMING:
				return __( 'signature not in the Web Bot Auth form', 'make-my-site-agent-ready' );
			case self::UNCHECKED:
				return __( 'signature could not be checked', 'make-my-site-agent-ready' );
			case self::PENDING:
				return __( 'signature not checked yet', 'make-my-site-agent-ready' );
			default:
				return '';
		}
	}

	/**
	 * Whether a Signature-Agent value is the earlier drafts' bare String: one quoted RFC 8941
	 * String holding an https origin, nothing else.
	 *
	 * @param string $value Header value.
	 * @return bool
	 */
	private static function is_bare_string( $value ) {
		return 1 === preg_match( '#^"https://[A-Za-z0-9.\-]+(?::\d{1,5})?/?"$#', trim( (string) $value, ' ' ) );
	}

	/**
	 * The rule a nonconforming signature broke, from its stored note.
	 *
	 * For a nonconforming request, capture_from() stores `{"r":"<rule>"}` and keeps it, so the
	 * reason survives the hourly pass. Read back here for the ability and the screen.
	 *
	 * @param string $note Stored sig_data of a nonconforming row (possibly cut short).
	 * @return string The rule's name, or "unknown".
	 */
	public static function reason_from_note( $note ) {
		if ( preg_match( '/^\{"r":"([a-z\-]{1,40})"\}$/', (string) $note, $m ) ) {
			return $m[1];
		}
		return 'unknown';
	}

	/**
	 * A reader's description of a nonconforming rule.
	 *
	 * @param string $reason Rule name, as reason_from_note() returns it.
	 * @return string
	 */
	public static function reason_label( $reason ) {
		$labels = array(
			'unparsable-input'         => __( 'the Signature-Input header could not be read', 'make-my-site-agent-ready' ),
			'no-tag'                   => __( 'no signature was tagged web-bot-auth', 'make-my-site-agent-ready' ),
			'label-mismatch-signature' => __( 'the Signature header has no matching label', 'make-my-site-agent-ready' ),
			'label-mismatch-agent'     => __( 'the Signature-Agent header is neither labelled for this signature nor a single quoted address', 'make-my-site-agent-ready' ),
			'no-dates'                 => __( 'no created and expires times', 'make-my-site-agent-ready' ),
			'stale'                    => __( 'expired, not yet valid, or valid for too long', 'make-my-site-agent-ready' ),
			'alg'                      => __( 'an algorithm other than Ed25519', 'make-my-site-agent-ready' ),
			'no-keyid'                 => __( 'no key id', 'make-my-site-agent-ready' ),
			'coverage'                 => __( 'the signature does not cover Signature-Agent and the request address', 'make-my-site-agent-ready' ),
			'component'                => __( 'it covers a part of the request that could not be rebuilt', 'make-my-site-agent-ready' ),
			'too-large'                => __( 'too large to keep', 'make-my-site-agent-ready' ),
		);
		return isset( $labels[ $reason ] ) ? $labels[ $reason ] : __( 'reason not recorded', 'make-my-site-agent-ready' );
	}

	// -------------------------------------------------------------------------
	// Half 1: at log time. String work only.
	// -------------------------------------------------------------------------

	/**
	 * What to store for the current request: a sig_check value and, when pending, the data a later
	 * pass needs. Called from MMSAR_Agent_Log::record().
	 *
	 * @param string $origin Stored signature_agent value for this request.
	 * @return array{check: string, data: string}
	 */
	public static function capture( $origin ) {
		if ( ! self::is_enabled() || ! self::is_listed( $origin ) ) {
			return array(
				'check' => '',
				'data'  => '',
			);
		}
		return self::capture_from(
			$origin,
			self::request_components(),
			self::server( 'HTTP_SIGNATURE_INPUT' ),
			self::server( 'HTTP_SIGNATURE' ),
			self::server( 'HTTP_SIGNATURE_AGENT' ),
			time()
		);
	}

	/**
	 * The request as the signature base sees it.
	 *
	 * The authority is the Host header PHP received. Behind Cloudflare that is the hostname the
	 * crawler asked for, which is the one it signed. The scheme comes from WordPress's own HTTPS
	 * detection.
	 *
	 * @return array{method: string, scheme: string, authority: string, target: string, headers: array<string, string>}
	 */
	private static function request_components() {
		$headers = array();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read byte-exact: a signature is over the raw value, and the result is only compared and stored as data.
		foreach ( $_SERVER as $name => $value ) {
			if ( 0 === strpos( (string) $name, 'HTTP_' ) && is_string( $value ) ) {
				$headers[ strtolower( str_replace( '_', '-', substr( (string) $name, 5 ) ) ) ] = substr( wp_unslash( $value ), 0, self::HEADER_MAX );
			}
		}
		return array(
			'method'    => self::server( 'REQUEST_METHOD' ),
			'scheme'    => is_ssl() ? 'https' : 'http',
			'authority' => self::server( 'HTTP_HOST' ),
			'target'    => self::server( 'REQUEST_URI' ),
			'headers'   => $headers,
		);
	}

	/**
	 * Applies the draft's rules to a set of signature headers and builds the signature base.
	 *
	 * Rules, in the order checked: a Signature-Input member tagged web-bot-auth; the same label in
	 * Signature and in Signature-Agent (a Dictionary), or else a Signature-Agent that is a bare
	 * String (the earlier drafts' form, since 1.77.0); `created` and `expires` both present,
	 * not in the future, not expired when the request arrived, and at most MAX_WINDOW apart; the
	 * covered components include `"signature-agent";key=<label>` (or plain `"signature-agent"` for a
	 * bare String) and `@authority` or `@target-uri`; no
	 * HMAC; a key id to look the key up by. A request that breaks a rule is stored as
	 * NONCONFORMING with the rule's name, and never verified.
	 *
	 * @param string $origin          Signer origin, already allowlisted.
	 * @param array  $request         Request components, as request_components() returns them.
	 * @param string $signature_input Signature-Input header.
	 * @param string $signature       Signature header.
	 * @param string $signature_agent Signature-Agent header.
	 * @param int    $now             Arrival time.
	 * @return array{check: string, data: string}
	 */
	public static function capture_from( $origin, array $request, $signature_input, $signature, $signature_agent, $now ) {
		$fail = static function ( $rule ) {
			return array(
				'check' => self::NONCONFORMING,
				'data'  => (string) wp_json_encode( array( 'r' => $rule ) ),
			);
		};

		$inputs = MMSAR_Structured_Fields::parse_dictionary( $signature_input );
		if ( null === $inputs ) {
			return $fail( 'unparsable-input' );
		}
		$label = '';
		foreach ( $inputs as $name => $member ) {
			if ( is_array( $member['value'] ) && isset( $member['params']['tag'] ) && self::TAG === $member['params']['tag'] ) {
				$label = (string) $name;
				break;
			}
		}
		if ( '' === $label ) {
			return $fail( 'no-tag' );
		}
		$input  = $inputs[ $label ];
		$params = $input['params'];

		$signatures = MMSAR_Structured_Fields::parse_dictionary( $signature );
		if ( null === $signatures || ! isset( $signatures[ $label ] ) || ! ( $signatures[ $label ]['value'] instanceof MMSAR_SF_Bytes ) ) {
			return $fail( 'label-mismatch-signature' );
		}
		$bytes = $signatures[ $label ]['value']->bytes;

		// Two forms of Signature-Agent are accepted. The current draft's is a Dictionary keyed by the
		// signature's label, and the signature covers `"signature-agent";key=<label>`. The earlier
		// drafts' is a bare String, still sent by most signers (all of AhrefsBot, ShapBot, Exa and
		// YouBot on live, 2026-12-11), and the signature covers the whole header as
		// `"signature-agent"`. Both bind the operator's address into what was signed, and both are
		// checked against the same published key (1.77.0).
		$agents = MMSAR_Structured_Fields::parse_dictionary( $signature_agent );
		$legacy = false;
		if ( null === $agents || ! isset( $agents[ $label ] ) || ! is_string( $agents[ $label ]['value'] ) ) {
			if ( ! self::is_bare_string( $signature_agent ) ) {
				return $fail( 'label-mismatch-agent' );
			}
			$legacy = true;
			$agents = array();
		}

		if ( ! isset( $params['created'], $params['expires'] ) || ! is_int( $params['created'] ) || ! is_int( $params['expires'] ) ) {
			return $fail( 'no-dates' );
		}
		$created = $params['created'];
		$expires = $params['expires'];
		if ( $created > $now + self::SKEW || $expires < $now - self::SKEW || $expires <= $created || $expires - $created > self::MAX_WINDOW ) {
			return $fail( 'stale' );
		}

		if ( isset( $params['alg'] ) && ( ! is_string( $params['alg'] ) || 'ed25519' !== $params['alg'] ) ) {
			return $fail( 'alg' );
		}
		if ( empty( $params['keyid'] ) || ! is_string( $params['keyid'] ) ) {
			return $fail( 'no-keyid' );
		}

		$covered        = array();
		$covers_agent   = false;
		$covers_request = false;
		foreach ( $input['value'] as $item ) {
			if ( ! is_string( $item['value'] ) ) {
				return $fail( 'component' );
			}
			$covered[] = $item;
			if ( 'signature-agent' === $item['value'] && ( $legacy ? array() : array( 'key' => $label ) ) === $item['params'] ) {
				$covers_agent = true;
			}
			if ( in_array( $item['value'], array( '@authority', '@target-uri' ), true ) && array() === $item['params'] ) {
				$covers_request = true;
			}
		}
		if ( ! $covers_agent || ! $covers_request ) {
			return $fail( 'coverage' );
		}

		$base = self::signature_base( $covered, $input, $request, $agents );
		if ( null === $base ) {
			return $fail( 'component' );
		}

		$data = (string) wp_json_encode(
			array(
				'k' => $params['keyid'],
				'c' => $created,
				's' => base64_encode( $bytes ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Storing signature bytes, not obfuscating code.
				'b' => $base,
			)
		);
		if ( strlen( $data ) > self::DATA_MAX ) {
			return $fail( 'too-large' );
		}
		return array(
			'check' => self::PENDING,
			'data'  => $data,
		);
	}

	/**
	 * The signature base, RFC 9421 section 2.5, or null when a covered component cannot be built.
	 *
	 * @param array $covered Covered component items, in order.
	 * @param array $input   The Signature-Input member (inner list with parameters).
	 * @param array $request Request components.
	 * @param array $agents  Parsed Signature-Agent dictionary, or array().
	 * @return string|null
	 */
	public static function signature_base( array $covered, array $input, array $request, array $agents ) {
		$lines = array();
		$seen  = array();
		foreach ( $covered as $item ) {
			$id = MMSAR_Structured_Fields::serialize_item( $item['value'], $item['params'] );
			if ( isset( $seen[ $id ] ) ) {
				return null;
			}
			$seen[ $id ] = true;
			$value       = self::component_value( $item['value'], $item['params'], $request, $agents );
			if ( null === $value ) {
				return null;
			}
			$lines[] = $id . ': ' . $value;
		}
		$lines[] = '"@signature-params": ' . MMSAR_Structured_Fields::serialize_inner_list( $input['value'], $input['params'] );
		return implode( "\n", $lines );
	}

	/**
	 * One component's value, or null when it is missing or of a kind this check does not support.
	 *
	 * @param string $name    Component name.
	 * @param array  $params  Component parameters.
	 * @param array  $request Request components.
	 * @param array  $agents  Parsed Signature-Agent dictionary.
	 * @return string|null
	 */
	private static function component_value( $name, array $params, array $request, array $agents ) {
		$authority = strtolower( trim( (string) $request['authority'] ) );
		$authority = (string) preg_replace( '/:(' . ( 'https' === $request['scheme'] ? '443' : '80' ) . ')$/', '', $authority );
		$target    = (string) $request['target'];
		$qpos      = strpos( $target, '?' );
		$path      = false === $qpos ? $target : substr( $target, 0, $qpos );
		$query     = false === $qpos ? '' : substr( $target, $qpos + 1 );

		if ( '@' === substr( $name, 0, 1 ) ) {
			if ( array() !== $params ) {
				return null;
			}
			switch ( $name ) {
				case '@method':
					return '' === $request['method'] ? null : strtoupper( (string) $request['method'] );
				case '@authority':
					return '' === $authority ? null : $authority;
				case '@scheme':
					return (string) $request['scheme'];
				case '@target-uri':
					return '' === $authority ? null : $request['scheme'] . '://' . $authority . $target;
				case '@request-target':
					return $target;
				case '@path':
					return '' === $path ? '/' : $path;
				case '@query':
					return '?' . $query;
				default:
					return null;
			}
		}

		if ( ! isset( $request['headers'][ $name ] ) ) {
			return null;
		}
		$raw = trim( (string) $request['headers'][ $name ] );
		if ( array() === $params ) {
			return $raw;
		}
		if ( array( 'key' ) === array_keys( $params ) && is_string( $params['key'] ) ) {
			$dict = 'signature-agent' === $name ? $agents : MMSAR_Structured_Fields::parse_dictionary( $raw );
			if ( null === $dict || ! isset( $dict[ $params['key'] ] ) ) {
				return null;
			}
			$member = $dict[ $params['key'] ];
			return is_array( $member['value'] )
				? MMSAR_Structured_Fields::serialize_inner_list( $member['value'], $member['params'] )
				: MMSAR_Structured_Fields::serialize_item( $member['value'], $member['params'] );
		}
		return null;
	}

	// -------------------------------------------------------------------------
	// Half 2: the check, in the hourly pass and the admin passes.
	// -------------------------------------------------------------------------

	/**
	 * Checks the stored signatures that are waiting, newest first.
	 *
	 * Rows past MAX_AGE become UNCHECKED without a fetch, and that part runs even with checks
	 * switched off, so nothing waits forever. Everything else needs checks on.
	 *
	 * @param float $deadline microtime( true ) by which to stop.
	 * @return array{checked: int, valid: int, verified: int, unreachable: string[]} `unreachable` lists the operators whose key directory could not be had this pass.
	 */
	public static function run_pass( $deadline ) {
		global $wpdb;
		$done  = array(
			'checked'     => 0,
			'valid'       => 0,
			'verified'    => 0,
			'unreachable' => array(),
		);
		$table = MMSAR_Agent_Log::table();
		$now   = current_time( 'mysql', true );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Annotating this plugin's own table.
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET sig_check = %s, sig_data = %s WHERE sig_check = %s AND logged_at < %s',
				$table,
				self::UNCHECKED,
				'',
				self::PENDING,
				gmdate( 'Y-m-d H:i:s', time() - self::MAX_AGE )
			)
		);

		if ( ! self::is_enabled() ) {
			return $done;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin's own table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, agent, verified, signature_agent, sig_data FROM %i WHERE sig_check = %s ORDER BY id DESC LIMIT %d',
				$table,
				self::PENDING,
				self::PASS_ROWS
			),
			ARRAY_A
		);

		$failed_origins = array();
		foreach ( (array) $rows as $row ) {
			if ( microtime( true ) >= $deadline ) {
				break;
			}
			$origin = (string) $row['signature_agent'];
			if ( isset( $failed_origins[ $origin ] ) ) {
				continue;
			}
			$result = self::check( $origin, (string) $row['sig_data'] );
			if ( null === $result ) {
				// Directory unreachable and no usable copy: try again next pass, until MAX_AGE.
				$failed_origins[ $origin ] = true;
				$done['unreachable'][]     = $origin;
				continue;
			}

			$set     = array(
				'sig_check' => $result,
				'sig_data'  => '',
			);
			$formats = array( '%s', '%s' );
			if ( self::VALID === $result && self::confirms( $origin, (string) $row['agent'] ) && MMSAR_Agent_Log_Verify::VERIFIED !== $row['verified'] ) {
				$set['verified']    = MMSAR_Agent_Log_Verify::VERIFIED;
				$set['verified_at'] = $now;
				$formats[]          = '%s';
				$formats[]          = '%s';
				++$done['verified'];
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Annotating this plugin's own table.
			$wpdb->update( $table, $set, array( 'id' => (int) $row['id'] ), $formats, array( '%d' ) );
			++$done['checked'];
			if ( self::VALID === $result ) {
				++$done['valid'];
			}
		}
		return $done;
	}

	/**
	 * Checks one stored signature.
	 *
	 * @param string $origin Signer origin.
	 * @param string $data   Stored sig_data.
	 * @return string|null VALID, INVALID or UNCHECKED; null when the key directory could not be had.
	 */
	public static function check( $origin, $data ) {
		$stored = json_decode( (string) $data, true );
		if ( ! is_array( $stored ) || ! isset( $stored['k'], $stored['c'], $stored['s'], $stored['b'] ) || ! self::is_listed( $origin ) ) {
			return self::UNCHECKED;
		}
		if ( ! function_exists( 'sodium_crypto_sign_verify_detached' ) ) {
			return self::UNCHECKED;
		}

		$keys = self::directory( $origin, false );
		if ( null === $keys ) {
			return null;
		}
		$key = self::find_key( $keys, (string) $stored['k'], (int) $stored['c'] );
		if ( null === $key ) {
			// Perhaps rotated since the copy was cached: ask once more, then give up on this row.
			$keys = self::directory( $origin, true );
			$key  = null === $keys ? null : self::find_key( $keys, (string) $stored['k'], (int) $stored['c'] );
			if ( null === $key ) {
				return self::UNCHECKED;
			}
		}

		$signature = base64_decode( (string) $stored['s'], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding signature bytes.
		return self::verify( (string) $stored['b'], false === $signature ? '' : $signature, $key ) ? self::VALID : self::INVALID;
	}

	/**
	 * Ed25519 verification.
	 *
	 * @param string $base      Signature base.
	 * @param string $signature Raw signature bytes.
	 * @param string $key       Raw 32-byte public key.
	 * @return bool
	 */
	public static function verify( $base, $signature, $key ) {
		if ( 64 !== strlen( $signature ) || 32 !== strlen( $key ) ) {
			return false;
		}
		try {
			return sodium_crypto_sign_verify_detached( $signature, $base, $key );
		} catch ( Exception $e ) {
			return false;
		}
	}

	/**
	 * The key a signature names, valid when the signature was made.
	 *
	 * The draft makes the key id the key's JWK thumbprint (RFC 7638); a directory's own `kid` is
	 * accepted too, since some directories set it to the same value and some to another.
	 *
	 * @param array  $keys    Keys as directory() returns them.
	 * @param string $keyid   The signature's keyid.
	 * @param int    $created The signature's created time.
	 * @return string|null Raw public key.
	 */
	public static function find_key( array $keys, $keyid, $created ) {
		foreach ( $keys as $key ) {
			if ( $keyid !== $key['thumbprint'] && $keyid !== $key['kid'] ) {
				continue;
			}
			if ( ( $key['nbf'] && $created < $key['nbf'] - self::SKEW ) || ( $key['exp'] && $created > $key['exp'] + self::SKEW ) ) {
				continue;
			}
			return $key['raw'];
		}
		return null;
	}

	/**
	 * An operator's Ed25519 keys, from cache or fetched.
	 *
	 * @param string $origin Allowlisted origin.
	 * @param bool   $force  Fetch even when the cached copy is fresh, unless it is under CACHE_MIN old.
	 * @return array|null Keys, or null when there is neither a fetch nor a copy under STALE_LIMIT old.
	 */
	public static function directory( $origin, $force ) {
		$cache_key = 'mmsar_wba_dir_' . md5( $origin );
		$cached    = get_transient( $cache_key );
		$now       = time();
		if ( is_array( $cached ) && isset( $cached['keys'], $cached['fresh_until'], $cached['fetched'] ) && is_array( $cached['keys'] ) ) {
			$cached['keys'] = self::keys_from_cache( $cached['keys'] );
			if ( $now < (int) $cached['fresh_until'] && ( ! $force || $now - (int) $cached['fetched'] < self::CACHE_MIN ) ) {
				return $cached['keys'];
			}
		} else {
			$cached = null;
		}

		$fetched = self::fetch_directory( $origin );
		if ( null === $fetched ) {
			if ( null !== $cached && $now - (int) $cached['fetched'] < self::STALE_LIMIT ) {
				return $cached['keys'];
			}
			return null;
		}

		set_transient(
			$cache_key,
			array(
				'keys'        => self::keys_for_cache( $fetched['keys'] ),
				'fetched'     => $now,
				'fresh_until' => $now + $fetched['ttl'],
			),
			self::STALE_LIMIT
		);
		return $fetched['keys'];
	}

	/**
	 * Keys in the form they are cached in: the raw key base64-encoded.
	 *
	 * A transient is an option row, and an option is a utf8mb4 column, which refuses raw key bytes
	 * without an error: the copy was silently never saved (found on the Local clone, 1.77.0-dev.1).
	 *
	 * @param array $keys Keys as parse_directory() returns them.
	 * @return array
	 */
	public static function keys_for_cache( array $keys ) {
		foreach ( $keys as $i => $key ) {
			$keys[ $i ]['raw'] = base64_encode( $key['raw'] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Storable form of a public key.
		}
		return $keys;
	}

	/**
	 * Keys back from their cached form.
	 *
	 * @param array $keys Keys as keys_for_cache() returns them.
	 * @return array
	 */
	public static function keys_from_cache( array $keys ) {
		$out = array();
		foreach ( $keys as $key ) {
			$raw = is_array( $key ) && isset( $key['raw'] ) ? base64_decode( (string) $key['raw'], true ) : false; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Storable form of a public key.
			if ( false !== $raw && 32 === strlen( $raw ) ) {
				$key['raw'] = $raw;
				$out[]      = $key;
			}
		}
		return $out;
	}

	/**
	 * Fetches and reads one key directory.
	 *
	 * The address is built from the allowlisted origin, never taken from a request. Redirects are
	 * not followed and private addresses are refused (wp_safe_remote_get). Only Ed25519 keys are
	 * kept; every directory checked on 2026-12-08 held nothing else.
	 *
	 * @param string $origin Allowlisted origin.
	 * @return array{keys: array, ttl: int}|null
	 */
	private static function fetch_directory( $origin ) {
		if ( ! self::is_listed( $origin ) ) {
			return null;
		}
		$response = wp_safe_remote_get(
			$origin . self::DIRECTORY_PATH,
			array(
				'timeout'             => 5,
				'redirection'         => 0,
				'limit_response_size' => 65536,
				// Names the plugin, not the site: nothing about this site is sent with the fetch.
				'user-agent'          => 'Make-My-Site-Agent-Ready (Web Bot Auth key directory check)',
				'headers'             => array( 'Accept' => 'application/http-message-signatures-directory+json, application/json;q=0.9' ),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}
		$keys = self::parse_directory( (string) wp_remote_retrieve_body( $response ) );
		if ( null === $keys ) {
			return null;
		}
		return array(
			'keys' => $keys,
			'ttl'  => self::ttl( (string) wp_remote_retrieve_header( $response, 'cache-control' ) ),
		);
	}

	/**
	 * Reads a JWK Set into the keys this check can use.
	 *
	 * @param string $body Response body.
	 * @return array|null List of {raw, thumbprint, kid, nbf, exp}, or null when it is not a JWK Set.
	 */
	public static function parse_directory( $body ) {
		$set = json_decode( $body, true );
		if ( ! is_array( $set ) || ! isset( $set['keys'] ) || ! is_array( $set['keys'] ) ) {
			return null;
		}
		$keys = array();
		foreach ( $set['keys'] as $jwk ) {
			if ( ! is_array( $jwk ) || 'OKP' !== ( $jwk['kty'] ?? '' ) || 'Ed25519' !== ( $jwk['crv'] ?? '' ) || ! is_string( $jwk['x'] ?? null ) ) {
				continue;
			}
			$raw = self::base64url_decode( $jwk['x'] );
			if ( 32 !== strlen( $raw ) ) {
				continue;
			}
			$keys[] = array(
				'raw'        => $raw,
				'thumbprint' => self::thumbprint( $jwk['x'] ),
				'kid'        => isset( $jwk['kid'] ) && is_string( $jwk['kid'] ) ? $jwk['kid'] : '',
				'nbf'        => isset( $jwk['nbf'] ) && is_int( $jwk['nbf'] ) ? $jwk['nbf'] : 0,
				'exp'        => isset( $jwk['exp'] ) && is_int( $jwk['exp'] ) ? $jwk['exp'] : 0,
			);
		}
		return $keys;
	}

	/**
	 * RFC 7638 thumbprint of an Ed25519 JWK: base64url of SHA-256 over its required members.
	 *
	 * @param string $x The key's `x` member.
	 * @return string
	 */
	public static function thumbprint( $x ) {
		return self::base64url_encode( hash( 'sha256', '{"crv":"Ed25519","kty":"OKP","x":"' . $x . '"}', true ) );
	}

	/**
	 * How long to trust a fetched directory, from its Cache-Control max-age, held within bounds.
	 *
	 * @param string $cache_control Header value.
	 * @return int Seconds.
	 */
	public static function ttl( $cache_control ) {
		if ( preg_match( '/(?:^|[,\s])max-age\s*=\s*"?(\d+)/i', $cache_control, $m ) ) {
			return max( self::CACHE_MIN, min( self::CACHE_MAX, (int) $m[1] ) );
		}
		return self::CACHE_MAX;
	}

	/**
	 * Counts by sig_check over the whole log, for the screen and the ability.
	 *
	 * @return array<string, int>
	 */
	public static function summary() {
		global $wpdb;
		$out = array_fill_keys( array( self::VALID, self::INVALID, self::NONCONFORMING, self::UNCHECKED, self::PENDING ), 0 );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Counting this plugin's own table.
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT sig_check, COUNT(*) AS n FROM %i WHERE sig_check <> '' GROUP BY sig_check", MMSAR_Agent_Log::table() ),
			ARRAY_A
		);
		foreach ( (array) $rows as $row ) {
			if ( isset( $out[ $row['sig_check'] ] ) ) {
				$out[ $row['sig_check'] ] = (int) $row['n'];
			}
		}
		return $out;
	}

	/**
	 * Base64url without padding.
	 *
	 * @param string $bytes Raw bytes.
	 * @return string
	 */
	private static function base64url_encode( $bytes ) {
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- JWK encoding.
	}

	/**
	 * Base64url decode, padding optional.
	 *
	 * @param string $text Encoded.
	 * @return string Raw bytes, or '' when invalid.
	 */
	private static function base64url_decode( $text ) {
		$decoded = base64_decode( strtr( $text, '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- JWK decoding.
		return false === $decoded ? '' : $decoded;
	}

	/**
	 * A $_SERVER value, raw.
	 *
	 * @param string $name Key.
	 * @return string
	 */
	private static function server( $name ) {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read byte-exact for a signature check; only parsed and compared.
		return isset( $_SERVER[ $name ] ) && is_string( $_SERVER[ $name ] ) ? substr( wp_unslash( $_SERVER[ $name ] ), 0, self::HEADER_MAX ) : '';
	}
}
