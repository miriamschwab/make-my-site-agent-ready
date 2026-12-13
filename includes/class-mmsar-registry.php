<?php
/**
 * Endpoint registry — lets other plugins and themes list an endpoint of their own in the
 * agent-facing documents this plugin publishes: /.well-known/api-catalog, /llms.txt, and the
 * Agent Skills index at /.well-known/agent-skills/index.json.
 *
 * An endpoint is described once, in one array, and fanned out to every surface it opts into.
 * The alternative — a separate hook per document — would make an integration describe the same
 * endpoint three times in three shapes and let the descriptions drift apart.
 *
 * @package Make_My_Site_Agent_Ready
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * MMSAR endpoint registry.
 */
class MMSAR_Registry {

	/**
	 * The documents an endpoint can be listed in. An endpoint that opts into none of them is
	 * dropped, since there is nowhere left to publish it.
	 */
	const SURFACES = array( 'api_catalog', 'llms_txt', 'agent_skills' );

	/**
	 * Link relations accepted for the api-catalog linkset, from the IANA link relations registry.
	 * Anything outside this list falls back to `item`: a linkset is only useful to an agent if the
	 * relation actually means what the agent thinks it means, so an unrecognized one is not passed
	 * through to the published document.
	 */
	const RELATIONS = array( 'item', 'service-desc', 'service-doc', 'describedby', 'status', 'terms-of-service', 'license' );

	/**
	 * HTTP methods that may be documented for an endpoint.
	 */
	const METHODS = array( 'GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS' );

	/**
	 * Most example questions kept for one endpoint. ARD asks for two to five; anything past five is
	 * dropped rather than published, since a registry may reject a longer list.
	 */
	const MAX_QUERIES = 5;

	/**
	 * Most payment protocols kept for one paid endpoint.
	 */
	const MAX_PAYMENT_PROTOCOLS = 5;

	/**
	 * Option holding the endpoints the site owner added on the settings page.
	 */
	const OPTION = 'mmsar_endpoints';

	/**
	 * Endpoints added imperatively via mmsar_register_endpoint().
	 *
	 * @var array[]
	 */
	private static $registered = array();

	/**
	 * The endpoints entered on the settings page, exactly as stored.
	 *
	 * Returned unvalidated and in storage order, because the settings screen has to be able to show
	 * a row that is not currently publishable — otherwise a typo in a URL would make the row vanish
	 * from the page with no way to correct it.
	 *
	 * @return array[] Stored endpoint rows.
	 */
	public static function get_stored() {
		$stored = get_option( self::OPTION, array() );
		return is_array( $stored ) ? array_values( $stored ) : array();
	}

	/**
	 * Registers an endpoint for inclusion in this site's agent-facing documents.
	 *
	 * Call on `init` or earlier — the documents are built on `template_redirect`.
	 *
	 * @param array $endpoint Endpoint descriptor. See normalize() for the accepted keys.
	 * @return bool True if the descriptor is valid and was stored, false if it was rejected.
	 */
	public static function register( $endpoint ) {
		if ( null === self::normalize( $endpoint ) ) {
			return false;
		}
		self::$registered[] = $endpoint;
		return true;
	}

	/**
	 * Every registered endpoint, validated and normalized.
	 *
	 * Deliberately not memoised: registration can legitimately happen at any point before the
	 * document is rendered, and a cached empty list from an early call would silently drop a
	 * late registration.
	 *
	 * @return array[] Normalized endpoint descriptors, keyed numerically.
	 */
	public static function get_endpoints() {
		/**
		 * Filters the endpoints listed in this site's agent-facing documents.
		 *
		 * Each entry is an array describing one endpoint:
		 *
		 *   id          string   Optional. Stable slug, used as the Agent Skills entry name.
		 *                        Derived from the title when omitted.
		 *   title       string   Required. Short human-readable name.
		 *   href        string   Required. Absolute http(s) URL of the endpoint.
		 *   description string   Optional. One sentence on what the endpoint does and when to use it.
		 *   type        string   Optional but recommended. The media type the endpoint actually
		 *                        returns, e.g. 'application/json'. Omitted when not supplied —
		 *                        a guessed type misrepresents the endpoint to an agent.
		 *   rel         string   Optional. api-catalog link relation, one of self::RELATIONS.
		 *                        Default 'item'. Use 'service-desc' for a machine-readable API
		 *                        description, 'service-doc' for human documentation.
		 *   methods     string[] Optional. HTTP methods the endpoint accepts, e.g. array( 'POST' ).
		 *   auth        string   Optional. How to authenticate, e.g. 'none' or 'X-Api-Key header'.
		 *   surfaces    string[] Optional. Which documents to appear in, from self::SURFACES.
		 *                        Defaults to all three.
		 *   skill_url   string   Optional. Absolute URL of a SKILL.md the integration serves itself.
		 *                        When set, the endpoint gets its own entry in the Agent Skills index
		 *                        instead of a bullet inside this plugin's SKILL.md.
		 *   skill_digest string  Optional. 'sha256:<hex>' digest of that SKILL.md.
		 *   queries     string[] Optional. Two to five questions a person might ask that this
		 *                        endpoint answers, e.g. 'send a message to the site owner'. Used only
		 *                        as `representativeQueries` in /.well-known/ai-catalog.json, which is
		 *                        what an ARD registry indexes for search. Up to five are kept.
		 *   payment     true|array Optional. Marks the endpoint as paid: it answers HTTP 402 Payment
		 *                        Required until the caller pays. This plugin only describes the
		 *                        payment; the code that takes it (a payment plugin, or the endpoint
		 *                        itself) is what sets this key. `true` says "paid, details in the 402
		 *                        response". An array may add any of:
		 *                          protocols   string[] Payment schemes the endpoint accepts, as
		 *                                      lowercase tokens, e.g. array( 'x402', 'mpp' ).
		 *                          amount      string   Price as a decimal string, e.g. '0.01'.
		 *                          currency    string   Currency or asset code, e.g. 'USD', 'USDC'.
		 *                          unit        string   What the amount buys, e.g. 'request'.
		 *                          details_url string   Absolute http(s) URL of a pricing page.
		 *                        Unknown or malformed fields are dropped; the endpoint stays marked
		 *                        as paid. It is never set from the settings page or set-endpoint, so
		 *                        an endpoint is only advertised as paid by code that can charge for it.
		 *
		 * Invalid entries are dropped rather than published — these documents are read by agents,
		 * so a malformed entry is worse than a missing one.
		 *
		 * Endpoints added on the settings page come first, so a plugin filtering this list can see
		 * and adjust what the site owner entered.
		 *
		 * @param array[] $endpoints Endpoint descriptors registered so far.
		 */
		$raw = apply_filters( 'mmsar_registered_endpoints', array_merge( self::get_stored(), self::$registered ) );

		if ( ! is_array( $raw ) ) {
			return array();
		}

		$endpoints = array();
		$seen      = array();
		foreach ( $raw as $candidate ) {
			$endpoint = self::normalize( $candidate );
			if ( null === $endpoint ) {
				continue;
			}
			// First registration of an id wins, so a plugin registering on both a direct call and
			// the filter (or on a hook that fires twice) lists its endpoint once, not twice.
			if ( isset( $seen[ $endpoint['id'] ] ) ) {
				continue;
			}
			$seen[ $endpoint['id'] ] = true;
			$endpoints[]             = $endpoint;
		}

		return $endpoints;
	}

	/**
	 * The registered endpoints that opted into one particular document.
	 *
	 * @param string $surface One of self::SURFACES.
	 * @return array[] Normalized endpoint descriptors.
	 */
	public static function get_for_surface( $surface ) {
		$matched = array();
		foreach ( self::get_endpoints() as $endpoint ) {
			if ( in_array( $surface, $endpoint['surfaces'], true ) ) {
				$matched[] = $endpoint;
			}
		}
		return $matched;
	}

	/**
	 * Completes a URL typed without a scheme, as sanitize_rows() stores it.
	 *
	 * A path on this site ("/contact") becomes a URL on this site. A protocol-relative
	 * "//host/path" and a bare domain ("example.com/api") get https. Anything else without a
	 * scheme, such as "contact" or a sentence, is left as typed: guessing a host from it once
	 * turned "/relative-path" into https://relative-path, which then got published. Left alone,
	 * normalize() refuses it and list-endpoints reports it as invalid_url.
	 *
	 * @param string $href The URL as typed, trimmed to one line.
	 * @return string
	 */
	public static function complete_href( $href ) {
		$href = (string) $href;
		if ( '' === $href || preg_match( '#\s#', $href ) || preg_match( '#^[a-z][a-z0-9+.-]*:#i', $href ) ) {
			return $href;
		}
		if ( '/' === $href[0] && ( strlen( $href ) < 2 || '/' !== $href[1] ) ) {
			return home_url( $href );
		}
		if ( 0 === strpos( $href, '//' ) ) {
			return 'https:' . $href;
		}
		// A host has a dot before any path, query or fragment.
		if ( preg_match( '#^[^/?\#]+\.[^/?\#]#', $href ) ) {
			return 'https://' . $href;
		}
		return $href;
	}

	/**
	 * Cleans the rows submitted by the settings screen for storage.
	 *
	 * Deliberately more forgiving than normalize(): storing a row and publishing it are different
	 * questions. A row with a mistyped URL is kept so the owner can see and fix it on the next page
	 * load — normalize() is what decides, separately, whether it is fit to appear in a document.
	 * Sanitizing to the point of blanking the field would delete the evidence of the mistake.
	 *
	 * @param mixed $rows Raw $_POST rows.
	 * @return array[] Rows fit to store.
	 */
	public static function sanitize_rows( $rows ) {
		if ( ! is_array( $rows ) ) {
			return array();
		}

		$clean = array();
		$ids   = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! empty( $row['remove'] ) ) {
				continue;
			}

			$title = isset( $row['title'] ) ? self::one_line( $row['title'], 120 ) : '';
			$href  = isset( $row['href'] ) ? self::one_line( $row['href'], 500 ) : '';

			// The blank row at the bottom of the form, left untouched.
			if ( '' === $title && '' === $href ) {
				continue;
			}

			// Typing a bare domain is the common case and browsers have trained everyone to expect
			// it to work, so supply the scheme rather than failing validation over it. Only for
			// values that could plausibly be a URL: prefixing a sentence turns obvious nonsense into
			// something that survives URL escaping (spaces become %20) and looks publishable.
			$href = self::complete_href( $href );

			// The settings form submits a comma-separated string; the Abilities API submits an array.
			// Both arrive here, so accept either rather than making one caller reshape for the other.
			$methods = array();
			if ( isset( $row['methods'] ) ) {
				$raw_methods = is_array( $row['methods'] ) ? implode( ',', $row['methods'] ) : (string) $row['methods'];
				foreach ( preg_split( '/[\s,]+/', $raw_methods ) as $method ) {
					$method = strtoupper( trim( $method ) );
					if ( in_array( $method, self::METHODS, true ) && ! in_array( $method, $methods, true ) ) {
						$methods[] = $method;
					}
				}
			}

			$rel = isset( $row['rel'] ) ? strtolower( trim( (string) $row['rel'] ) ) : 'item';
			if ( ! in_array( $rel, self::RELATIONS, true ) ) {
				$rel = 'item';
			}

			$surfaces = isset( $row['surfaces'] ) && is_array( $row['surfaces'] )
				? array_values( array_intersect( self::SURFACES, $row['surfaces'] ) )
				: array();

			// Keep the id stable across edits: an id already assigned is reused even if the title is
			// later reworded, so the Agent Skills entry name an agent may have cached does not move.
			$id = isset( $row['id'] ) ? sanitize_key( $row['id'] ) : '';
			if ( '' === $id ) {
				// sanitize_key alone would strip the spaces out entirely ("Booking API" -> "bookingapi").
				// sanitize_title turns them into dashes first, which reads better as an Agent Skills name.
				$id = sanitize_key( sanitize_title( $title ) );
			}
			if ( '' === $id ) {
				$id = 'endpoint';
			}
			$base = $id;
			$n    = 2;
			while ( in_array( $id, $ids, true ) ) {
				$id = $base . '-' . $n;
				++$n;
			}
			$ids[] = $id;

			$clean[] = array(
				'id'          => $id,
				'title'       => $title,
				'href'        => $href,
				'description' => isset( $row['description'] ) ? self::one_line( $row['description'], 300 ) : '',
				'type'        => isset( $row['type'] ) ? self::one_line( $row['type'], 100 ) : '',
				'rel'         => $rel,
				'methods'     => $methods,
				'auth'        => isset( $row['auth'] ) ? self::one_line( $row['auth'], 120 ) : '',
				'surfaces'    => $surfaces,
				'queries'     => isset( $row['queries'] ) ? self::queries( $row['queries'] ) : array(),
			);
		}

		return $clean;
	}

	/**
	 * Cleans a list of example questions.
	 *
	 * The settings form submits one question per line in a textarea; the Abilities API and code
	 * registration submit an array. Both arrive here. Each question is flattened to one line,
	 * empty and repeated ones are dropped (case-insensitively), and at most MAX_QUERIES are kept.
	 *
	 * @param mixed $raw Array of strings, or a newline-separated string.
	 * @return string[] Clean questions, in the order given.
	 */
	public static function queries( $raw ) {
		$items = is_array( $raw ) ? $raw : preg_split( '/\R/u', (string) $raw );
		$clean = array();
		$seen  = array();
		foreach ( (array) $items as $item ) {
			if ( ! is_scalar( $item ) ) {
				continue;
			}
			$query = self::one_line( $item, 200 );
			$key   = mb_strtolower( $query );
			if ( '' === $query || isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$clean[]      = $query;
			if ( count( $clean ) >= self::MAX_QUERIES ) {
				break;
			}
		}
		return $clean;
	}

	// -------------------------------------------------------------------------
	// Validation
	// -------------------------------------------------------------------------

	/**
	 * Validates and normalizes one endpoint descriptor.
	 *
	 * Everything here arrives from third-party code and is published verbatim into documents
	 * agents act on, so each field is constrained to a shape that cannot break the document it
	 * lands in — no line breaks in a line-oriented file, no non-http schemes in a link target,
	 * no invented media types.
	 *
	 * Public so the settings screen can ask "would this row actually be published?" and say so on
	 * the row itself, rather than letting a mistyped URL silently drop the entry.
	 *
	 * @param mixed $endpoint Raw descriptor.
	 * @return array|null Normalized descriptor, or null if it cannot be published safely.
	 */
	public static function normalize( $endpoint ) {
		if ( ! is_array( $endpoint ) ) {
			return null;
		}

		// Only http(s) targets. A relative path cannot be resolved reliably by an agent reading a
		// document out of context, and a javascript:/data: URI has no business in a link target.
		// Checked before escaping: esc_url_raw() prepends http:// to anything without a scheme, so
		// a stored "contact" would otherwise come out as http://contact and pass the host check.
		$raw_href = isset( $endpoint['href'] ) ? trim( (string) $endpoint['href'] ) : '';
		if ( ! preg_match( '#^https?://#i', $raw_href ) ) {
			return null;
		}
		$href = esc_url_raw( $raw_href, array( 'http', 'https' ) );
		if ( '' === $href ) {
			return null;
		}

		// esc_url_raw is an escaper, not a validator: it percent-encodes its way out of trouble, so
		// a typo like "https://not a url" survives it as "https://not%20a%20url" and would be
		// published as a real link. Require a host that actually looks like one.
		//
		// Unicode letters are allowed so a site on an internationalized domain is not shut out;
		// the characters that matter to reject here are the ones a mistyped value leaves behind
		// (%, spaces) rather than anything outside ASCII. Invalid UTF-8 fails the match and is
		// rejected, which is the right default.
		$host = wp_parse_url( $href, PHP_URL_HOST );
		if ( ! $host || ! preg_match( '/^[\p{L}\p{N}]([\p{L}\p{N}-]*[\p{L}\p{N}])?(\.[\p{L}\p{N}]([\p{L}\p{N}-]*[\p{L}\p{N}])?)*$/u', $host ) ) {
			return null;
		}

		$title = isset( $endpoint['title'] ) ? self::one_line( $endpoint['title'], 120 ) : '';
		if ( '' === $title ) {
			return null;
		}

		$id = isset( $endpoint['id'] ) ? sanitize_key( $endpoint['id'] ) : '';
		if ( '' === $id ) {
			$id = sanitize_key( sanitize_title( $title ) );
		}
		if ( '' === $id ) {
			// A title made entirely of characters sanitize_key strips (e.g. non-Latin) still needs a
			// stable id, and the href is the one field guaranteed to be present and unique-ish.
			$id = 'endpoint-' . substr( md5( $href ), 0, 8 );
		}

		$surfaces = isset( $endpoint['surfaces'] ) && is_array( $endpoint['surfaces'] )
			? array_values( array_intersect( self::SURFACES, $endpoint['surfaces'] ) )
			: self::SURFACES;
		if ( empty( $surfaces ) ) {
			return null;
		}

		$rel = isset( $endpoint['rel'] ) ? strtolower( trim( (string) $endpoint['rel'] ) ) : 'item';
		if ( ! in_array( $rel, self::RELATIONS, true ) ) {
			$rel = 'item';
		}

		$methods = array();
		if ( isset( $endpoint['methods'] ) ) {
			$candidates = is_array( $endpoint['methods'] ) ? $endpoint['methods'] : array( $endpoint['methods'] );
			foreach ( $candidates as $method ) {
				$method = strtoupper( trim( (string) $method ) );
				if ( in_array( $method, self::METHODS, true ) && ! in_array( $method, $methods, true ) ) {
					$methods[] = $method;
				}
			}
		}

		$skill_url    = isset( $endpoint['skill_url'] ) ? esc_url_raw( trim( (string) $endpoint['skill_url'] ), array( 'http', 'https' ) ) : '';
		$skill_digest = isset( $endpoint['skill_digest'] ) ? strtolower( trim( (string) $endpoint['skill_digest'] ) ) : '';
		if ( ! preg_match( '/^sha256:[a-f0-9]{64}$/', $skill_digest ) ) {
			$skill_digest = '';
		}

		return array(
			'id'           => $id,
			'title'        => $title,
			'href'         => $href,
			'description'  => isset( $endpoint['description'] ) ? self::one_line( $endpoint['description'], 300 ) : '',
			'type'         => isset( $endpoint['type'] ) ? self::media_type( $endpoint['type'] ) : '',
			'rel'          => $rel,
			'methods'      => $methods,
			'auth'         => isset( $endpoint['auth'] ) ? self::one_line( $endpoint['auth'], 120 ) : '',
			'surfaces'     => $surfaces,
			'skill_url'    => $skill_url,
			'skill_digest' => $skill_digest,
			'queries'      => isset( $endpoint['queries'] ) ? self::queries( $endpoint['queries'] ) : array(),
			'payment'      => isset( $endpoint['payment'] ) ? self::payment( $endpoint['payment'] ) : null,
		);
	}

	/**
	 * Cleans a paid endpoint's payment description.
	 *
	 * Any truthy value marks the endpoint as paid, and only the fields that pass validation are
	 * kept. Dropping the whole marker over one malformed field would advertise a paid endpoint as
	 * free, which sends an agent into a 402 it was never told about; a paid marker with fewer
	 * details still tells it the truth.
	 *
	 * @param mixed $raw `true`, or an array of payment fields.
	 * @return array|null Normalized payment fields (each key present, '' or array() when not
	 *                    given), or null when the endpoint is not paid.
	 */
	public static function payment( $raw ) {
		if ( empty( $raw ) ) {
			return null;
		}
		$raw = is_array( $raw ) ? $raw : array();

		$protocols = array();
		if ( isset( $raw['protocols'] ) ) {
			foreach ( (array) $raw['protocols'] as $protocol ) {
				if ( ! is_scalar( $protocol ) ) {
					continue;
				}
				$protocol = strtolower( trim( (string) $protocol ) );
				if ( preg_match( '/\A[a-z0-9][a-z0-9.-]{0,31}\z/', $protocol ) && ! in_array( $protocol, $protocols, true ) ) {
					$protocols[] = $protocol;
				}
				if ( count( $protocols ) >= self::MAX_PAYMENT_PROTOCOLS ) {
					break;
				}
			}
		}

		// A string keeps the price exactly as given. Floats are accepted because code passes 0.01,
		// and formatted without exponent notation (1.0E-5 is not a price anyone can read).
		$amount = '';
		if ( isset( $raw['amount'] ) ) {
			if ( is_int( $raw['amount'] ) || is_float( $raw['amount'] ) ) {
				$amount = rtrim( rtrim( sprintf( '%.8F', $raw['amount'] ), '0' ), '.' );
			} elseif ( is_string( $raw['amount'] ) ) {
				$amount = trim( $raw['amount'] );
			}
			if ( ! preg_match( '/\A\d{1,12}(\.\d{1,18})?\z/', $amount ) ) {
				$amount = '';
			}
		}

		$currency = isset( $raw['currency'] ) && is_scalar( $raw['currency'] ) ? strtoupper( trim( (string) $raw['currency'] ) ) : '';
		if ( ! preg_match( '/\A[A-Z0-9]{2,10}\z/', $currency ) ) {
			$currency = '';
		}

		$unit = isset( $raw['unit'] ) && is_scalar( $raw['unit'] ) ? self::one_line( $raw['unit'], 40 ) : '';

		$details_url = isset( $raw['details_url'] ) && is_scalar( $raw['details_url'] )
			? esc_url_raw( trim( (string) $raw['details_url'] ), array( 'http', 'https' ) )
			: '';

		return array(
			'protocols'   => $protocols,
			'amount'      => $amount,
			'currency'    => $currency,
			'unit'        => $unit,
			'details_url' => $details_url,
		);
	}

	/**
	 * One plain-text line describing a paid endpoint's payment, for every document that lists it.
	 *
	 * Built in one place so llms.txt, SKILL.md, the OpenAPI spec, the AI catalog and the MCP
	 * overview all say the same thing. States only what was supplied: no price is guessed, and
	 * "per request" appears only when the registering code said so.
	 *
	 * @param array $endpoint Normalized endpoint descriptor.
	 * @return string E.g. "Paid: 0.01 USDC per request, via x402 or mpp (HTTP 402). Pricing:
	 *                https://…", or '' for a free endpoint.
	 */
	public static function payment_summary( $endpoint ) {
		if ( empty( $endpoint['payment'] ) || ! is_array( $endpoint['payment'] ) ) {
			return '';
		}
		$payment = $endpoint['payment'];

		$text = 'Paid';
		if ( '' !== $payment['amount'] ) {
			$text .= ': ' . $payment['amount'] . ( '' !== $payment['currency'] ? ' ' . $payment['currency'] : '' );
			if ( '' !== $payment['unit'] ) {
				$text .= ' per ' . $payment['unit'];
			}
		}
		if ( $payment['protocols'] ) {
			$last  = array_pop( $payment['protocols'] );
			$text .= ( '' !== $payment['amount'] ? ',' : '' ) . ' via ' . ( $payment['protocols'] ? implode( ', ', $payment['protocols'] ) . ' or ' : '' ) . $last;
		}
		$text .= ' (HTTP 402).';
		if ( '' !== $payment['details_url'] ) {
			$text .= ' Pricing: ' . $payment['details_url'];
		}
		return $text;
	}

	/**
	 * Flattens text to a single trimmed line of plain text, capped in length.
	 *
	 * Both llms.txt and SKILL.md are line-oriented: an embedded newline in a description would end
	 * the bullet early and let the remainder pose as a new list item or heading.
	 *
	 * @param mixed $text  Raw text.
	 * @param int   $limit Maximum length in characters.
	 * @return string Single-line plain text.
	 */
	private static function one_line( $text, $limit ) {
		$text = sanitize_text_field( (string) $text );
		$text = trim( preg_replace( '/\s+/u', ' ', $text ) );
		return mb_substr( $text, 0, $limit );
	}

	/**
	 * Escapes text destined for a markdown document so it reads as the literal text it is.
	 *
	 * Flattening to one line already stops a value ending its line, which is what would let it pose
	 * as a new bullet or heading. This handles what is left within a line: link syntax, which could smuggle
	 * a hyperlink to somewhere else entirely into a description, and backticks, which could close
	 * the code span an endpoint URL sits inside. Registrations come from plugin code, but that code
	 * may well be passing along a label a site visitor supplied.
	 *
	 * @param string $text Single-line plain text.
	 * @return string Text safe to place inside a markdown line.
	 */
	private static function md_text( $text ) {
		return str_replace( array( '[', ']', '`' ), array( '\[', '\]', '\`' ), $text );
	}

	/**
	 * Validates a media type, per the RFC 9110 grammar for type/subtype.
	 *
	 * Returns '' rather than a default for anything unrecognized: the api-catalog and SKILL.md
	 * both promise that a stated type is the type the endpoint really returns, so a guessed
	 * `application/json` on an endpoint that serves XML is worse than saying nothing.
	 *
	 * @param mixed $type Raw media type.
	 * @return string Validated media type, or '' if it is not one.
	 */
	private static function media_type( $type ) {
		$type = strtolower( trim( (string) $type ) );
		if ( ! preg_match( '#^[a-z0-9][a-z0-9!\#$&^_.+-]*/[a-z0-9][a-z0-9!\#$&^_.+-]*$#', $type ) ) {
			return '';
		}
		return $type;
	}

	// -------------------------------------------------------------------------
	// Surface renderers
	// -------------------------------------------------------------------------

	/**
	 * Registered endpoints as api-catalog link objects, grouped by link relation so the caller can
	 * merge each group into the linkset entry alongside the plugin's own links of that relation.
	 *
	 * @return array<string, array[]> Map of relation => list of linkset link objects.
	 */
	public static function api_catalog_links() {
		$grouped = array();
		foreach ( self::get_for_surface( 'api_catalog' ) as $endpoint ) {
			$link = array( 'href' => $endpoint['href'] );
			if ( '' !== $endpoint['type'] ) {
				$link['type'] = $endpoint['type'];
			}
			// `title` is a target attribute in the linkset JSON serialisation (RFC 9264 §4.2).
			$link['title'] = $endpoint['title'];

			$grouped[ $endpoint['rel'] ][] = $link;
		}
		return $grouped;
	}

	/**
	 * The llms.txt section listing registered endpoints, or '' when nothing is registered.
	 *
	 * @return string Markdown section, with a leading blank line, or ''.
	 */
	public static function llms_txt_section() {
		$endpoints = self::get_for_surface( 'llms_txt' );
		if ( empty( $endpoints ) ) {
			return '';
		}

		$lines = array( '', '## Agent Endpoints', '' );
		foreach ( $endpoints as $endpoint ) {
			$line = '- [' . self::md_text( $endpoint['title'] ) . '](' . $endpoint['href'] . ')';
			if ( '' !== $endpoint['description'] ) {
				$line .= ': ' . self::md_text( $endpoint['description'] );
			}
			$facts = self::technical_facts( $endpoint );
			if ( '' !== $facts ) {
				$line .= ' (' . $facts . ')';
			}
			$lines[] = $line;
		}

		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * The SKILL.md section describing endpoints an agent can call, or '' when none are registered.
	 *
	 * Endpoints that ship their own SKILL.md are left out — they appear as their own entry in the
	 * Agent Skills index instead, and documenting them twice invites the two copies to disagree.
	 *
	 * @return string Markdown section, with a leading blank line, or ''.
	 */
	public static function skill_md_section() {
		$endpoints = array();
		foreach ( self::get_for_surface( 'agent_skills' ) as $endpoint ) {
			if ( '' === $endpoint['skill_url'] ) {
				$endpoints[] = $endpoint;
			}
		}
		if ( empty( $endpoints ) ) {
			return '';
		}

		$lines = array(
			'',
			'## Actions',
			'',
			'Beyond reading content, this site exposes endpoints you can call directly:',
			'',
		);
		foreach ( $endpoints as $endpoint ) {
			$method = $endpoint['methods'] ? implode( '/', $endpoint['methods'] ) . ' ' : '';
			$line   = '- **' . self::md_text( $endpoint['title'] ) . '** — `' . $method . $endpoint['href'] . '`';
			if ( '' !== $endpoint['type'] ) {
				$line .= ' (' . $endpoint['type'] . ')';
			}
			if ( '' !== $endpoint['description'] ) {
				$line .= '. ' . self::md_text( rtrim( $endpoint['description'], '.' ) ) . '.';
			} else {
				$line .= '.';
			}
			if ( '' !== $endpoint['auth'] ) {
				$line .= ' Auth: ' . self::md_text( rtrim( $endpoint['auth'], '.' ) ) . '.';
			}
			$payment = self::payment_summary( $endpoint );
			if ( '' !== $payment ) {
				// The pricing link goes last, so no sentence runs on straight after a bare URL.
				$parts = explode( ' Pricing: ', $payment, 2 );
				$line .= ' ' . self::md_text( $parts[0] ) . ' Without payment it answers 402 Payment Required with instructions; pay as they say and retry.';
				if ( isset( $parts[1] ) ) {
					$line .= ' Pricing: ' . self::md_text( $parts[1] );
				}
			}
			$lines[] = $line;
		}

		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * Registered endpoints that serve their own SKILL.md, as Agent Skills index entries.
	 *
	 * @return array[] Skill entries for the index's `skills` array.
	 */
	public static function agent_skill_entries() {
		$entries = array();
		foreach ( self::get_for_surface( 'agent_skills' ) as $endpoint ) {
			if ( '' === $endpoint['skill_url'] ) {
				continue;
			}
			$entry = array(
				'name'        => $endpoint['id'],
				'type'        => 'skill-md',
				'description' => '' !== $endpoint['description'] ? $endpoint['description'] : $endpoint['title'],
				'url'         => $endpoint['skill_url'],
			);
			// The digest is what lets an agent cache a skill and detect when it changed. We cannot
			// compute one for a file another plugin serves, so it is included only when supplied.
			if ( '' !== $endpoint['skill_digest'] ) {
				$entry['digest'] = $endpoint['skill_digest'];
			}
			$entries[] = $entry;
		}
		return $entries;
	}

	/**
	 * The parenthetical technical summary for an llms.txt bullet — methods, media type, auth.
	 *
	 * @param array $endpoint Normalized endpoint descriptor.
	 * @return string Summary such as "POST · application/json · no auth", or ''.
	 */
	private static function technical_facts( $endpoint ) {
		$facts = array();
		if ( $endpoint['methods'] ) {
			$facts[] = implode( '/', $endpoint['methods'] );
		}
		if ( '' !== $endpoint['type'] ) {
			$facts[] = $endpoint['type'];
		}
		if ( '' !== $endpoint['auth'] ) {
			$facts[] = 'auth: ' . $endpoint['auth'];
		}
		$payment = self::payment_summary( $endpoint );
		if ( '' !== $payment ) {
			// Lowercase and without sentence punctuation, to sit in the parenthesis like the rest:
			// "paid: 0.01 USDC per request, via x402 (HTTP 402), pricing: https://…".
			$facts[] = lcfirst( rtrim( str_replace( '. Pricing: ', ', pricing: ', $payment ), '.' ) );
		}
		return implode( ' · ', $facts );
	}

	/**
	 * The question asked before delete-endpoint runs.
	 *
	 * The confirmation gate in ms-wp-abilities shows this to the user in a form and
	 * runs the deletion only on a yes (the ability's `confirmation` meta). Kept
	 * here, free of the ability code, so it can be unit-tested. A wrong id still
	 * gets a clear question, saying the call will fail, rather than no question.
	 *
	 * @param string     $id        Endpoint id as given.
	 * @param array|null $row       The stored row with that id, or null.
	 * @param bool       $in_code   Whether a plugin or theme registered that id in code.
	 * @param string[]   $documents Names of the documents the endpoint is listed in now.
	 * @return string Plain-text question.
	 */
	public static function removal_question( $id, $row, $in_code, array $documents ) {
		$id = self::one_line( (string) $id, 80 );
		if ( ! is_array( $row ) ) {
			if ( $in_code ) {
				return sprintf(
					/* translators: %s: endpoint id. */
					__( 'Remove the endpoint "%s"? A plugin or theme registered it in code, so it can\'t be removed here and this will fail.', 'make-my-site-agent-ready' ),
					$id
				);
			}
			return sprintf(
				/* translators: %s: endpoint id. */
				__( 'Remove the endpoint "%s"? No endpoint with that id is managed on the settings page, so this will fail.', 'make-my-site-agent-ready' ),
				$id
			);
		}

		$title = isset( $row['title'] ) ? self::one_line( (string) $row['title'], 120 ) : '';
		$href  = isset( $row['href'] ) ? self::one_line( (string) $row['href'], 200 ) : '';
		$name  = '' !== $title ? $title : ( '' !== $href ? $href : $id );
		$where = '' !== $href && $href !== $name ? ' (' . $href . ')' : '';

		if ( $documents ) {
			return sprintf(
				/* translators: 1: endpoint title, 2: " (URL)" or empty, 3: comma-separated document names. */
				__( 'Remove the endpoint "%1$s"%2$s from the settings page? It is listed in %3$s and will stop appearing there. This can\'t be undone.', 'make-my-site-agent-ready' ),
				$name,
				$where,
				implode( ', ', array_map( 'strval', $documents ) )
			);
		}
		return sprintf(
			/* translators: 1: endpoint title, 2: " (URL)" or empty. */
			__( 'Remove the endpoint "%1$s"%2$s from the settings page? It isn\'t listed in any document right now. This can\'t be undone.', 'make-my-site-agent-ready' ),
			$name,
			$where
		);
	}

	/**
	 * Why a stored row is not published, for list-endpoints.
	 *
	 * The settings form saves rows that normalize() refuses to publish: no
	 * documents ticked, no title, or a URL it won't put in a document. They
	 * stay in storage, so an agent must be able to see them and why. The
	 * reasons are worked out by retrying normalize() with each requirement met,
	 * so they can't drift from the rules there.
	 *
	 * @param mixed $row A stored row.
	 * @return string '' when it publishes, else no_documents, no_title or invalid_url.
	 */
	public static function unpublished_reason( $row ) {
		if ( ! is_array( $row ) ) {
			return 'invalid_url';
		}
		if ( null !== self::normalize( $row ) ) {
			return '';
		}
		$row['surfaces'] = self::SURFACES;
		if ( null !== self::normalize( $row ) ) {
			return 'no_documents';
		}
		if ( '' === trim( (string) ( $row['title'] ?? '' ) ) ) {
			$row['title'] = 'Untitled';
			if ( null !== self::normalize( $row ) ) {
				return 'no_title';
			}
		}
		return 'invalid_url';
	}

	/**
	 * A stored row that isn't published, shaped like a list-endpoints entry.
	 *
	 * @param array  $row    The stored row.
	 * @param string $reason From unpublished_reason().
	 * @return array List entry with published_in empty and not_published set.
	 */
	public static function unpublished_listing( array $row, $reason ) {
		$text    = static function ( $key, $limit ) use ( $row ) {
			return isset( $row[ $key ] ) && is_scalar( $row[ $key ] ) ? self::one_line( (string) $row[ $key ], $limit ) : '';
		};
		$strings = static function ( $key ) use ( $row ) {
			return isset( $row[ $key ] ) && is_array( $row[ $key ] ) ? array_values( array_map( 'strval', array_filter( $row[ $key ], 'is_scalar' ) ) ) : array();
		};
		return array(
			'id'            => $text( 'id', 80 ),
			'title'         => $text( 'title', 120 ),
			'href'          => $text( 'href', 500 ),
			'description'   => $text( 'description', 500 ),
			'type'          => $text( 'type', 100 ),
			'rel'           => $text( 'rel', 40 ),
			'methods'       => $strings( 'methods' ),
			'auth'          => $text( 'auth', 200 ),
			'queries'       => $strings( 'queries' ),
			'payment'       => null,
			'managed_here'  => true,
			'published_in'  => array(),
			'not_published' => (string) $reason,
		);
	}
}
