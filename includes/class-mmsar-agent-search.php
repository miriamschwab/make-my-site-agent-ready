<?php
/**
 * Search for Agents: Cloudflare's /.well-known/search contract, served by WordPress.
 *
 * @package Make_My_Site_Agent_Ready
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Serves `/.well-known/search` and the `agent:*` discovery around it, and steps aside for Cloudflare.
 *
 * Cloudflare launched Search for Agents on 2026-11-25: a zone toggle publishes a search endpoint at
 * `/.well-known/search?q=` and `agent:*` meta tags pointing at it. It only works for sites on
 * Cloudflare. This gives every site the same contract over WordPress's own search (MMSAR_Search,
 * shared with /ask), and when Cloudflare's version is on, it stops printing the tags Cloudflare
 * adds itself. The design and its eight decisions are in spec-search-for-agents.md and the decision
 * *Search for Agents: the plugin serves Cloudflare's contract and defers to Cloudflare…*.
 *
 * Not a standard: neither the path nor the `agent:*` names cite a spec. It is Cloudflare's
 * convention, and the settings text says so.
 */
class MMSAR_Agent_Search {

	/**
	 * Feature key.
	 */
	const FEATURE = 'agent_search';

	/**
	 * The path, below the site root.
	 */
	const PATH = '/.well-known/search';

	/**
	 * Query vars for the endpoint and the documentation skill.
	 */
	const QUERY_VAR       = 'mmsar_agent_search';
	const SKILL_QUERY_VAR = 'mmsar_agent_search_skill';

	/**
	 * The documentation skill's name in the Agent Skills index.
	 */
	const SKILL_NAME = 'site-search';

	/**
	 * Results per search, unless the caller asks for a different `limit`. Cloudflare's default.
	 */
	const DEFAULT_LIMIT = 10;

	/**
	 * Requests per address per window, and the window in seconds. The MCP server's limits.
	 */
	const RATE_LIMIT  = 60;
	const RATE_WINDOW = 60;

	/**
	 * Agent Log surface.
	 */
	const SURFACE = 'Search for Agents';

	/**
	 * Who answers: `auto` (the self-check decides), `plugin` or `cloudflare`.
	 */
	const PROVIDER_OPTION = 'mmsar_agent_search_provider';

	/**
	 * The last self-check result.
	 */
	const CHECK_OPTION = 'mmsar_agent_search_check';

	/**
	 * Self-check plumbing: the probe token, its header, the response marker and the pending flag.
	 */
	const TOKEN   = 'mmsar_agent_search_token';
	const HEADER  = 'X-MMSAR-Search-Check';
	const MARKER  = 'X-MMSAR-Search';
	const PENDING = 'mmsar_agent_search_pending';
	const MAX_AGE = 604800;

	/**
	 * Cloudflare's how-to page for the convention.
	 */
	const CLOUDFLARE_DOCS = 'https://developers.cloudflare.com/ai-search/how-to/search-for-agents/';

	/**
	 * Init. The check, the override and Site Health are wired whatever the toggle says, so the
	 * settings screen can show them; the endpoint and the tags only while the feature is on.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_post_mmsar_agent_search_check', array( __CLASS__, 'handle_run' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_run_pending' ), 20 );
		add_action( 'update_option_mmsar_features', array( __CLASS__, 'features_saved' ), 10, 2 );
		add_action( 'update_option_' . self::PROVIDER_OPTION, array( __CLASS__, 'provider_saved' ), 10, 2 );
		// The first save on a site that never stored the option is an add, not an update.
		add_action( 'add_option_' . self::PROVIDER_OPTION, array( __CLASS__, 'provider_added' ), 10, 2 );

		if ( ! self::enabled() ) {
			return;
		}
		add_action( 'init', array( __CLASS__, 'add_rewrite_rules' ) );
		add_filter( 'query_vars', array( __CLASS__, 'add_query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'serve' ), 0 );
		add_action( 'init', array( __CLASS__, 'register_endpoint' ), 20 );
		add_action( 'wp_head', array( __CLASS__, 'print_meta' ), 2 );
		add_filter( 'site_status_tests', array( __CLASS__, 'add_site_health_test' ) );
	}

	/**
	 * Whether the feature is on.
	 *
	 * @return bool
	 */
	public static function enabled() {
		return function_exists( 'mmsar_feature_enabled' ) && mmsar_feature_enabled( self::FEATURE );
	}

	/**
	 * The endpoint's absolute URL.
	 *
	 * @return string
	 */
	public static function url() {
		return home_url( self::PATH );
	}

	/**
	 * The URL template the `agent:endpoint` tag publishes.
	 *
	 * @return string
	 */
	public static function endpoint_template() {
		return self::url() . '?q={query}';
	}

	/**
	 * The documentation skill's URL.
	 *
	 * @return string
	 */
	public static function skill_url() {
		return home_url( '/.well-known/agent-skills/' . self::SKILL_NAME . '/SKILL.md' );
	}

	/**
	 * Whether the documentation skill is served: it lives in the Agent Skills index.
	 *
	 * @return bool
	 */
	public static function skill_served() {
		return self::enabled() && mmsar_feature_enabled( 'agent_skills' );
	}

	/**
	 * What `agent:documentation` points at: this site's own skill, or Cloudflare's page without one.
	 *
	 * @return string
	 */
	public static function documentation_url() {
		return self::skill_served() ? self::skill_url() : self::CLOUDFLARE_DOCS;
	}

	/**
	 * The `agent:instructions` text.
	 *
	 * The plugin's own is honest about what it is (decision 3): keyword search, WordPress's order.
	 * When Cloudflare answers, its index takes natural-language queries, so the text says that.
	 *
	 * @param string $provider `plugin` or `cloudflare`.
	 * @return string
	 */
	public static function instructions( $provider ) {
		if ( 'cloudflare' === $provider ) {
			return 'Use this search API to find relevant content across this site with keywords or natural-language queries, instead of crawling individual pages. Results are returned in Markdown.';
		}
		return 'Search this site\'s published content by keyword. Results are Markdown, ranked by WordPress\'s own relevance order; each links to the page\'s full text in Markdown.';
	}

	/**
	 * The four `agent:` fields, for the meta tags and the Markdown front matter. Empty when off.
	 *
	 * @return array<string, string>
	 */
	public static function fields() {
		if ( ! self::enabled() ) {
			return array();
		}
		return array(
			'instructions'  => self::instructions( self::provider() ),
			'endpoint'      => self::endpoint_template(),
			'method'        => 'GET',
			'documentation' => self::documentation_url(),
		);
	}

	// -------------------------------------------------------------------------
	// Who answers
	// -------------------------------------------------------------------------

	/**
	 * The owner's override: `auto`, `plugin` or `cloudflare`.
	 *
	 * @return string
	 */
	public static function provider_setting() {
		$value = (string) get_option( self::PROVIDER_OPTION, 'auto' );
		return in_array( $value, array( 'auto', 'plugin', 'cloudflare' ), true ) ? $value : 'auto';
	}

	/**
	 * Sanitizes the override. A save that doesn't carry the field (the select is shown only while the
	 * feature is on) keeps what was stored.
	 *
	 * @param mixed $value Submitted value.
	 * @return string
	 */
	public static function sanitize_provider( $value ) {
		if ( null === $value ) {
			return self::provider_setting();
		}
		$value = sanitize_key( (string) $value );
		return in_array( $value, array( 'auto', 'plugin', 'cloudflare' ), true ) ? $value : 'auto';
	}

	/**
	 * Who answers the search: `plugin` or `cloudflare`.
	 *
	 * @return string
	 */
	public static function provider() {
		$setting = self::provider_setting();
		if ( 'auto' === $setting ) {
			$check   = self::get_check();
			$setting = isset( $check['state'] ) && 'cloudflare' === $check['state'] ? 'cloudflare' : 'plugin';
		}
		/**
		 * Filters who answers /.well-known/search, for setups no probe can see.
		 *
		 * @since 1.76.0
		 *
		 * @param string $provider `plugin` or `cloudflare`.
		 */
		$filtered = (string) apply_filters( 'mmsar_agent_search_provider', $setting );
		return in_array( $filtered, array( 'plugin', 'cloudflare' ), true ) ? $filtered : $setting;
	}

	/**
	 * Whether the plugin is the side answering, and so prints the meta tags.
	 *
	 * @return bool
	 */
	public static function plugin_answers() {
		return 'plugin' === self::provider();
	}

	/**
	 * Raises the regenerate notice when the owner changes the override.
	 *
	 * @param mixed $old_value Previous value.
	 * @param mixed $new_value New value.
	 * @return void
	 */
	public static function provider_saved( $old_value, $new_value ) {
		if ( (string) $old_value !== (string) $new_value && self::enabled() ) {
			MMSAR_Regenerate_Notice::flag( 'search_provider' );
		}
	}

	/**
	 * The same, for the first save, when the option is created rather than updated.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  Stored value.
	 * @return void
	 */
	public static function provider_added( $option, $value ) {
		self::provider_saved( 'auto', $value );
	}

	/**
	 * Runs the self-check on the next admin request after the feature is switched on.
	 *
	 * @param mixed $old_value Previous features.
	 * @param mixed $new_value New features.
	 * @return void
	 */
	public static function features_saved( $old_value, $new_value ) {
		$was = is_array( $old_value ) && ! empty( $old_value[ self::FEATURE ] );
		$now = is_array( $new_value ) && ! empty( $new_value[ self::FEATURE ] );
		if ( $now && ! $was ) {
			set_transient( self::PENDING, 1, 300 );
		}
	}

	// -------------------------------------------------------------------------
	// Endpoint
	// -------------------------------------------------------------------------

	/**
	 * Rewrite rules: the endpoint, and the documentation skill while Agent Skills is on.
	 *
	 * @return void
	 */
	public static function add_rewrite_rules() {
		add_rewrite_rule( '^\.well-known/search/?$', 'index.php?' . self::QUERY_VAR . '=1', 'top' );
		add_rewrite_rule( '^\.well-known/agent-skills/' . self::SKILL_NAME . '/SKILL\.md$', 'index.php?' . self::SKILL_QUERY_VAR . '=1', 'top' );
	}

	/**
	 * Query vars.
	 *
	 * @param array $vars Vars.
	 * @return array
	 */
	public static function add_query_vars( $vars ) {
		$vars[] = self::QUERY_VAR;
		$vars[] = self::SKILL_QUERY_VAR;
		return $vars;
	}

	/**
	 * Lists the endpoint in the api-catalog, llms.txt and the Agent Skills index, with the
	 * documentation skill as its own index entry while Agent Skills is on.
	 *
	 * @return void
	 */
	public static function register_endpoint() {
		if ( ! function_exists( 'mmsar_register_endpoint' ) ) {
			return;
		}
		$plugin   = self::plugin_answers();
		$endpoint = array(
			// The id is the Agent Skills index entry's name, so it is the skill's name.
			'id'          => self::SKILL_NAME,
			'title'       => 'Search this site (Search for Agents)',
			'href'        => self::url(),
			'description' => $plugin
				? 'Keyword search over this site\'s published content, in Cloudflare\'s Search for Agents shape: GET with `q` (or QUERY with a text/plain or JSON body). Returns Markdown, one section per page with its URL, title and a summary. Optional `limit`, 1 to 25, default 10.'
				: 'Search this site\'s content: GET with `q`. Returns Markdown.',
			'type'        => 'text/markdown',
			'methods'     => array( 'GET', 'QUERY' ),
			'auth'        => 'none',
		);
		if ( self::skill_served() ) {
			$endpoint['skill_url']    = self::skill_url();
			$endpoint['skill_digest'] = 'sha256:' . hash( 'sha256', self::skill_md() );
		}
		mmsar_register_endpoint( $endpoint );
	}

	/**
	 * Answers the endpoint and the skill.
	 *
	 * @return void
	 */
	public static function serve() {
		if ( get_query_var( self::SKILL_QUERY_VAR ) && self::skill_served() ) {
			self::serve_skill();
		}
		if ( ! get_query_var( self::QUERY_VAR ) ) {
			return;
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		header( 'Access-Control-Allow-Origin: *' );
		header( 'Vary: Accept-Encoding' );

		if ( 'OPTIONS' === $method ) {
			status_header( 204 );
			header( 'Allow: GET, HEAD, QUERY, OPTIONS' );
			header( 'Access-Control-Allow-Methods: GET, HEAD, QUERY, OPTIONS' );
			header( 'Access-Control-Allow-Headers: Content-Type' );
			header( 'Accept-Query: "text/plain", "application/json"' );
			exit;
		}
		if ( ! in_array( $method, array( 'GET', 'HEAD', 'QUERY' ), true ) ) {
			self::send_markdown( 405, self::usage_body(), array( 'Allow: GET, HEAD, QUERY, OPTIONS' ), false );
		}

		$own = self::is_own_request();
		if ( ! $own ) {
			$limit = self::consume_rate_limit();
			if ( ! $limit['allowed'] ) {
				self::send_markdown( 429, "# Too many searches\n\nTry again in " . (int) $limit['reset'] . " seconds.\n", array( 'Retry-After: ' . (int) $limit['reset'] ), 'HEAD' === $method );
			}
		}

		if ( 'QUERY' === $method ) {
			$content_type = isset( $_SERVER['CONTENT_TYPE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['CONTENT_TYPE'] ) ) : '';
			$parsed       = self::parse_query_body( $content_type, (string) file_get_contents( 'php://input', false, null, 0, 8192 ) );
			if ( null === $parsed ) {
				self::send_markdown( 415, self::usage_body(), array( 'Accept-Query: "text/plain", "application/json"' ), false );
			}
		} else {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- A public read-only search; no state changes and no nonce can exist for an agent.
			$parsed = array(
				'query' => isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['q'] ) ) : '',
				'limit' => isset( $_GET['limit'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['limit'] ) ) : '',
			);
			// phpcs:enable
		}

		$query = self::clean_query( $parsed['query'] );
		if ( '' === $query ) {
			self::send_markdown( 400, self::usage_body(), array(), 'HEAD' === $method );
		}

		$results = MMSAR_Search::results( $query, self::limit_from( $parsed['limit'] ) );
		if ( ! $own && class_exists( 'MMSAR_Agent_Log' ) ) {
			MMSAR_Agent_Log::record( self::SURFACE );
		}
		self::send_markdown( 200, self::body( $query, $results ), array(), 'HEAD' === $method );
	}

	/**
	 * Sends a Markdown response and ends the request.
	 *
	 * @param int      $status  HTTP status.
	 * @param string   $body    Body.
	 * @param string[] $headers Extra headers.
	 * @param bool     $head    Whether to leave the body out (HEAD).
	 * @return void
	 */
	private static function send_markdown( $status, $body, array $headers, $head ) {
		status_header( $status );
		header( 'Content-Type: text/markdown; charset=utf-8' );
		header( 'Cache-Control: private, no-store, max-age=0' );
		// A host can rewrite Cache-Control on the way out: Elementor Hosting turned it into a one-week
		// s-maxage on live (2026-11-30), so the edge served one query's results to everyone for a
		// week, unlogged and unlimited, and could have done the same with a 429. CDN-Cache-Control
		// (RFC 9213) and Cloudflare's own header are read by the CDN ahead of Cache-Control.
		header( 'CDN-Cache-Control: no-store' );
		header( 'Cloudflare-CDN-Cache-Control: no-store' );
		header( 'X-Robots-Tag: noindex' );
		header( self::MARKER . ': 1' );
		if ( function_exists( 'mmsar_content_signal_line' ) ) {
			$signal = mmsar_content_signal_line();
			if ( '' !== $signal ) {
				header( $signal );
			}
		}
		foreach ( $headers as $line ) {
			header( $line );
		}
		if ( ! $head ) {
			echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A text/markdown body built by body() from sanitized text; not HTML.
		}
		exit;
	}

	/**
	 * The query from a QUERY request's body. Pure.
	 *
	 * @param string $content_type The Content-Type header.
	 * @param string $raw          The body.
	 * @return array{query: string, limit: string}|null Null for a media type the endpoint doesn't take.
	 */
	public static function parse_query_body( $content_type, $raw ) {
		$type = strtolower( trim( explode( ';', (string) $content_type )[0] ) );
		if ( '' === $type || 'text/plain' === $type ) {
			return array(
				'query' => (string) $raw,
				'limit' => '',
			);
		}
		if ( 'application/json' === $type ) {
			$body = json_decode( (string) $raw, true );
			if ( ! is_array( $body ) ) {
				return array(
					'query' => '',
					'limit' => '',
				);
			}
			return array(
				'query' => isset( $body['q'] ) && is_string( $body['q'] ) ? $body['q'] : '',
				'limit' => isset( $body['limit'] ) && is_scalar( $body['limit'] ) ? (string) $body['limit'] : '',
			);
		}
		return null;
	}

	/**
	 * A query as searched: one line, no tags, at most 200 characters. Pure.
	 *
	 * @param string $query Raw query.
	 * @return string
	 */
	public static function clean_query( $query ) {
		$query = sanitize_text_field( (string) $query );
		return trim( mb_substr( $query, 0, 200 ) );
	}

	/**
	 * How many results to return (decision 5): `limit` from 1 to 25, otherwise 10. Pure.
	 *
	 * @param string $raw The `limit` the caller sent, or ''.
	 * @return int
	 */
	public static function limit_from( $raw ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw || ! ctype_digit( $raw ) ) {
			return self::DEFAULT_LIMIT;
		}
		return max( 1, min( MMSAR_Search::MAX_RESULTS, (int) $raw ) );
	}

	/**
	 * The results as Markdown, in the shape of Cloudflare's sample. Pure.
	 *
	 * One section per page: the absolute URL and the rank turned into a score (decision 2; not a
	 * similarity), the title, the page's Markdown address when there is one, and the summary.
	 *
	 * @param string  $query   The query.
	 * @param array[] $results MMSAR_Search::results() output.
	 * @return string
	 */
	public static function body( $query, array $results ) {
		// The query is the caller's text, so it goes in a code span: shown as typed, never read as
		// Markdown. specification.website's Search for agents page lists copying the query into the
		// response, where it could become a heading, link or instruction, as a common mistake.
		// Cloudflare's sample quotes it instead; a code span keeps that shape and closes the gap.
		$out = '# Search results for: ' . self::code_span( $query ) . "\n\n";
		if ( ! $results ) {
			return $out . "No published page matched. This is a keyword search: try fewer words, or a different word for the same thing.\n";
		}
		$sections = array();
		foreach ( $results as $result ) {
			$section = '## ' . $result['url'] . ' (score: ' . number_format( (float) $result['score'], 3, '.', '' ) . ")\n\n"
				. '# ' . self::one_line( $result['name'] ) . "\n\n";
			if ( ! empty( $result['markdown_url'] ) ) {
				$section .= 'Markdown: ' . $result['markdown_url'] . "\n\n";
			}
			if ( '' !== trim( (string) $result['description'] ) ) {
				$section .= self::one_line( $result['description'] ) . "\n\n";
			}
			$sections[] = $section;
		}
		return $out . implode( "---\n\n", $sections );
	}

	/**
	 * How to call the endpoint, for an empty or malformed request.
	 *
	 * @return string
	 */
	public static function usage_body() {
		return "# Search this site\n\n"
			. 'Send a keyword query: `GET ' . self::url() . "?q=your+words`.\n\n"
			. "Or `QUERY` with a `text/plain` body (the query) or a JSON body `{\"q\": \"your words\"}`.\n\n"
			. "Optional `limit`, 1 to 25, default 10. Results are Markdown, one section per page.\n";
	}

	/**
	 * Collapses whitespace so a title or summary can't start a new Markdown block.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function one_line( $text ) {
		return trim( (string) preg_replace( '/\s+/u', ' ', (string) $text ) );
	}

	/**
	 * Text as a Markdown code span, whatever backticks it contains. Pure.
	 *
	 * The fence is one backtick longer than the longest run inside, and a space pads either end
	 * when the text starts or ends with a backtick, per CommonMark's code span rules.
	 *
	 * @param string $text One line of text.
	 * @return string
	 */
	public static function code_span( $text ) {
		$text    = self::one_line( $text );
		$longest = 0;
		if ( preg_match_all( '/`+/', $text, $runs ) ) {
			foreach ( $runs[0] as $run ) {
				$longest = max( $longest, strlen( $run ) );
			}
		}
		$fence = str_repeat( '`', $longest + 1 );
		$pad   = ( '' !== $text && ( '`' === $text[0] || '`' === substr( $text, -1 ) ) ) ? ' ' : '';
		return $fence . $pad . $text . $pad . $fence;
	}

	/**
	 * The MCP server's limit, with its own filter (decision 4).
	 *
	 * @return array{allowed: bool, reset: int}
	 */
	private static function consume_rate_limit() {
		/**
		 * Filters the number of searches allowed per address per minute. 0 turns the limit off.
		 *
		 * @since 1.76.0
		 *
		 * @param int $limit Searches per window. Default 60.
		 */
		$limit = (int) apply_filters( 'mmsar_agent_search_rate_limit', self::RATE_LIMIT );
		if ( $limit <= 0 ) {
			return array(
				'allowed' => true,
				'reset'   => 0,
			);
		}
		$key   = 'mmsar_search_rl_' . md5( MMSAR_Agent_Log::client_ip() );
		$count = (int) get_transient( $key );
		if ( $count >= $limit ) {
			$timeout = (int) get_option( '_transient_timeout_' . $key );
			return array(
				'allowed' => false,
				'reset'   => $timeout ? max( 1, $timeout - time() ) : self::RATE_WINDOW,
			);
		}
		set_transient( $key, $count + 1, self::RATE_WINDOW );
		return array(
			'allowed' => true,
			'reset'   => 0,
		);
	}

	// -------------------------------------------------------------------------
	// Discovery
	// -------------------------------------------------------------------------

	/**
	 * The four meta tags, while this plugin answers. When Cloudflare answers it adds its own.
	 *
	 * @return void
	 */
	public static function print_meta() {
		if ( ! self::plugin_answers() ) {
			return;
		}
		foreach ( self::fields() as $name => $content ) {
			echo '<meta name="' . esc_attr( 'agent:' . $name ) . '" content="' . esc_attr( $content ) . '">' . "\n";
		}
	}

	/**
	 * The documentation skill: what this site's search is and how to call it.
	 *
	 * @return string
	 */
	public static function skill_md() {
		$site = html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$site = trim( (string) preg_replace( '/[\x00-\x1F"\\\\]/', '', $site ) );
		$url  = self::url();
		$text = "---\nname: " . self::SKILL_NAME . "\n"
			. 'description: "Search ' . $site . "'s published content and get Markdown results with links to each page's full text.\"\n"
			. "---\n\n"
			. '# Searching ' . $site . "\n\n";
		if ( self::plugin_answers() ) {
			$text .= 'This site answers searches at `' . $url . "`, following Cloudflare's Search for Agents convention (" . self::CLOUDFLARE_DOCS . ").\n\n"
				. "It is a keyword search over the site's published posts and pages, ranked by WordPress's own relevance order. There is no semantic index, so if nothing comes back, try fewer words or a different word.\n\n"
				. "## Call it\n\n"
				. '- `GET ' . $url . "?q=your+words`\n"
				. "- `QUERY` with a `text/plain` body (the query), or `application/json` with `{\"q\": \"your words\"}`\n"
				. "- Optional `limit`: 1 to 25 results, default 10\n\n"
				. "## What comes back\n\n"
				. "Markdown. One `##` section per page: its URL and a score, its title, a `Markdown:` line with the page's full text in Markdown, and a short summary. The score is the rank as a number, not a similarity. Read the Markdown address of each page you rely on before answering from it.\n";
		} else {
			$text .= 'This site\'s search at `' . $url . "` is answered by Cloudflare's Search for Agents (" . self::CLOUDFLARE_DOCS . '). Send `GET ' . $url . "?q=your+words`; keyword and natural-language queries both work, and results are Markdown.\n";
		}
		return $text;
	}

	/**
	 * Serves the skill. Does not return.
	 *
	 * @return void
	 */
	private static function serve_skill() {
		status_header( 200 );
		header( 'Content-Type: text/markdown; charset=utf-8' );
		header( 'Access-Control-Allow-Origin: *' );
		if ( function_exists( 'mmsar_send_cache_headers' ) ) {
			mmsar_send_cache_headers();
		}
		echo self::skill_md(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A text/markdown document; the site name is stripped of control characters and quotes.
		exit;
	}

	// -------------------------------------------------------------------------
	// Self-check
	// -------------------------------------------------------------------------

	/**
	 * The last check, or an empty array.
	 *
	 * @return array
	 */
	public static function get_check() {
		$stored = get_option( self::CHECK_OPTION, array() );
		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * Whether the current request is one of the check's own, so the Agent Log and the limiter skip it.
	 *
	 * @return bool
	 */
	public static function is_own_request() {
		$sent = isset( $_SERVER['HTTP_X_MMSAR_SEARCH_CHECK'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_MMSAR_SEARCH_CHECK'] ) ) : '';
		if ( '' === $sent ) {
			return false;
		}
		$token = (string) get_transient( self::TOKEN );
		return '' !== $token && hash_equals( $token, $sent );
	}

	/**
	 * Runs a flagged check.
	 *
	 * @return void
	 */
	public static function maybe_run_pending() {
		if ( ! get_transient( self::PENDING ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		delete_transient( self::PENDING );
		self::run();
	}

	/**
	 * Handles the "Check again" button.
	 *
	 * @return void
	 */
	public static function handle_run() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'make-my-site-agent-ready' ) );
		}
		if ( ! isset( $_GET['mmsar_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['mmsar_nonce'] ) ), 'mmsar_agent_search_check' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'make-my-site-agent-ready' ) );
		}
		self::run();
		wp_safe_redirect( add_query_arg( 'page', 'make-my-site-agent-ready', admin_url( 'options-general.php' ) ) . '#mmsar-feature-' . self::FEATURE );
		exit;
	}

	/**
	 * The nonce-protected URL that runs the check.
	 *
	 * @return string
	 */
	public static function run_url() {
		return wp_nonce_url( add_query_arg( 'action', 'mmsar_agent_search_check', admin_url( 'admin-post.php' ) ), 'mmsar_agent_search_check', 'mmsar_nonce' );
	}

	/**
	 * Two probes: who answers the endpoint, and how many `agent:endpoint` tags the homepage carries.
	 *
	 * @return array The stored result.
	 */
	public static function run() {
		if ( ! self::enabled() ) {
			return self::get_check();
		}
		$before = self::provider();
		$token  = wp_generate_password( 20, false );
		set_transient( self::TOKEN, $token, 120 );
		$args = array(
			'timeout'     => 15,
			'redirection' => 1,
			'headers'     => array( self::HEADER => $token ),
			'user-agent'  => 'Make My Site Agent-Ready self-check',
		);

		$search = wp_remote_get( add_query_arg( 'q', 'mmsar' . wp_generate_password( 8, false, false ), self::url() ), $args );
		$home   = wp_remote_get( add_query_arg( 'mmsar_search_check', wp_generate_password( 8, false, false ), home_url( '/' ) ), $args );
		delete_transient( self::TOKEN );

		$probe  = is_wp_error( $search ) ? array( 'error' => $search->get_error_message() ) : array(
			'status'      => (int) wp_remote_retrieve_response_code( $search ),
			'marker'      => '' !== (string) wp_remote_retrieve_header( $search, strtolower( self::MARKER ) ),
			'cf_ray'      => '' !== (string) wp_remote_retrieve_header( $search, 'cf-ray' ),
			// Cloudflare answers 503 with Retry-After until its index is built (its Search for
			// Agents page, 2026-12-11). Recorded so evaluate() can tell that from any other 503.
			'retry_after' => '' !== (string) wp_remote_retrieve_header( $search, 'retry-after' ),
		);
		$tags   = is_wp_error( $home ) ? null : self::count_endpoint_tags( (string) wp_remote_retrieve_body( $home ) );
		$result = self::evaluate( $probe, $tags );

		$result['time'] = time();
		update_option( self::CHECK_OPTION, $result, false );

		if ( 'auto' === self::provider_setting() && self::provider() !== $before ) {
			MMSAR_Regenerate_Notice::flag( 'search_detected' );
		}
		return $result;
	}

	/**
	 * How many `agent:endpoint` meta tags an HTML page carries. Pure.
	 *
	 * @param string $html Page.
	 * @return int
	 */
	public static function count_endpoint_tags( $html ) {
		return (int) preg_match_all( '/<meta\b[^>]*\bname\s*=\s*["\']agent:endpoint["\']/i', (string) $html );
	}

	/**
	 * What the probes mean. Pure.
	 *
	 * - `plugin`: the endpoint answered with this plugin's marker, and the page carries at most one
	 *   set of tags.
	 * - `cloudflare`: the endpoint answered 200 through Cloudflare without the marker, or the page
	 *   carries more than one `agent:endpoint` tag (Cloudflare adding its own on top), or Cloudflare
	 *   answered 503 with Retry-After and no marker, which its documentation says it does until the
	 *   index is built (reason `edge_indexing`). A 503 without Retry-After stays `unclear`: any
	 *   origin error passing through Cloudflare looks like that.
	 * - `unknown`: the loopback failed, or nothing showed who answered. Acts as `plugin`.
	 *
	 * @param array    $probe The search probe: status, marker, cf_ray, retry_after; or error.
	 * @param int|null $tags  `agent:endpoint` tags on the homepage, or null when it couldn't be read.
	 * @return array{state: string, reason: string, tags: int|null}
	 */
	public static function evaluate( array $probe, $tags ) {
		$state  = 'unknown';
		$reason = 'unreachable';
		if ( null !== $tags && $tags > 1 ) {
			$state  = 'cloudflare';
			$reason = 'duplicate_tags';
		} elseif ( empty( $probe['error'] ) ) {
			if ( ! empty( $probe['marker'] ) ) {
				$state  = 'plugin';
				$reason = 'marker';
			} elseif ( ! empty( $probe['cf_ray'] ) && 200 === (int) $probe['status'] ) {
				$state  = 'cloudflare';
				$reason = 'edge_answer';
			} elseif ( ! empty( $probe['cf_ray'] ) && 503 === (int) $probe['status'] && ! empty( $probe['retry_after'] ) ) {
				$state  = 'cloudflare';
				$reason = 'edge_indexing';
			} else {
				$reason = empty( $probe['cf_ray'] ) ? 'no_edge' : 'unclear';
			}
		}
		return array(
			'state'  => $state,
			'reason' => $reason,
			'tags'   => $tags,
		);
	}

	// -------------------------------------------------------------------------
	// Site Health
	// -------------------------------------------------------------------------

	/**
	 * Registers the Site Health test.
	 *
	 * @param array $tests Tests.
	 * @return array
	 */
	public static function add_site_health_test( $tests ) {
		$tests['direct']['mmsar_agent_search'] = array(
			'label' => __( 'Search for Agents', 'make-my-site-agent-ready' ),
			'test'  => array( __CLASS__, 'site_health_test' ),
		);
		return $tests;
	}

	/**
	 * The Site Health result. Re-runs the check when it is more than a week old.
	 *
	 * @return array
	 */
	public static function site_health_test() {
		$check = self::get_check();
		if ( ! $check || empty( $check['time'] ) || time() - (int) $check['time'] > self::MAX_AGE ) {
			$check = self::run();
		}
		$out      = array(
			'label'       => self::plugin_answers()
				? __( 'This site answers Search for Agents itself', 'make-my-site-agent-ready' )
				: __( 'Cloudflare answers this site\'s Search for Agents', 'make-my-site-agent-ready' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Agent-Ready', 'make-my-site-agent-ready' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html( self::state_text( $check ) ) . '</p>',
			'actions'     => '<p><a href="' . esc_url( admin_url( 'options-general.php?page=make-my-site-agent-ready#mmsar-feature-' . self::FEATURE ) ) . '">' . esc_html__( 'Search for Agents settings', 'make-my-site-agent-ready' ) . '</a></p>',
			'test'        => 'mmsar_agent_search',
		);
		$conflict = self::cloudflare_signal_conflict();
		if ( '' !== $conflict ) {
			$out['status']       = 'recommended';
			$out['description'] .= '<p>' . esc_html( $conflict ) . '</p>';
		}
		return $out;
	}

	/**
	 * What the last check found, in a sentence.
	 *
	 * @param array $check Stored check.
	 * @return string
	 */
	public static function state_text( array $check ) {
		$setting = self::provider_setting();
		if ( 'plugin' === $setting ) {
			return __( 'Set to "This plugin": the plugin answers and prints the agent:* tags, whatever the check finds.', 'make-my-site-agent-ready' );
		}
		if ( 'cloudflare' === $setting ) {
			return __( 'Set to "Cloudflare": the plugin prints no agent:* tags in pages, because Cloudflare adds its own. Its endpoint stays as a fallback.', 'make-my-site-agent-ready' );
		}
		if ( ! $check ) {
			return __( 'Not checked yet. Until it is, the plugin answers.', 'make-my-site-agent-ready' );
		}
		switch ( isset( $check['reason'] ) ? $check['reason'] : '' ) {
			case 'marker':
				return __( 'The last check reached the plugin\'s own endpoint, so the plugin answers and prints the agent:* tags.', 'make-my-site-agent-ready' );
			case 'edge_answer':
				return __( 'The last check was answered by Cloudflare at the edge, so Cloudflare answers. The plugin prints no agent:* tags in pages; your Markdown files still carry the search pointer.', 'make-my-site-agent-ready' );
			case 'edge_indexing':
				return __( 'The last check was answered by Cloudflare at the edge with "try again later", which Cloudflare sends while it is still building its search index. Cloudflare answers, so the plugin prints no agent:* tags in pages; your Markdown files still carry the search pointer. Searches start working once Cloudflare has indexed the site.', 'make-my-site-agent-ready' );
			case 'duplicate_tags':
				return __( 'The last check found two sets of agent:* tags on the homepage, which means Cloudflare is adding its own. The plugin now leaves them to Cloudflare.', 'make-my-site-agent-ready' );
			case 'no_edge':
				return __( 'The last check didn\'t go through Cloudflare (many hosts answer a site\'s requests to itself directly), so it can\'t see whether Cloudflare\'s version is on. The plugin answers. If you turned Cloudflare\'s on, choose Cloudflare below.', 'make-my-site-agent-ready' );
			default:
				return __( 'The last check couldn\'t tell who answers (the site couldn\'t reach itself, or the answer was unclear). The plugin answers. If you turned Cloudflare\'s on, choose Cloudflare below.', 'make-my-site-agent-ready' );
		}
	}

	/**
	 * When Cloudflare answers, its crawler obeys Content Signals: `search=no` or `ai-input=no`
	 * makes Cloudflare reject the crawl. Says so, or ''.
	 *
	 * @return string
	 */
	public static function cloudflare_signal_conflict() {
		if ( self::plugin_answers() ) {
			return '';
		}
		$signals = get_option( 'mmsar_content_signals', array() );
		$signals = is_array( $signals ) ? $signals : array();
		if ( ( isset( $signals['search'] ) && 'no' === $signals['search'] ) || ( isset( $signals['ai_input'] ) && 'no' === $signals['ai_input'] ) ) {
			return __( 'Your Content Signals say no to search or AI input. Cloudflare\'s crawler (Cloudflare-AI-Search) obeys them and won\'t index the site, so Cloudflare\'s search will find nothing.', 'make-my-site-agent-ready' );
		}
		return '';
	}

	/**
	 * The settings block under the toggle: who answers, the override, the check button, and what
	 * the plugin can't change when Cloudflare answers.
	 *
	 * @return void
	 */
	public static function render_settings() {
		$check = self::get_check();
		echo '<div style="margin:6px 0 0 24px;">';
		echo '<p class="description"><strong>' . esc_html( self::plugin_answers() ? __( 'Answering: this plugin.', 'make-my-site-agent-ready' ) : __( 'Answering: Cloudflare.', 'make-my-site-agent-ready' ) ) . '</strong> ' . esc_html( self::state_text( $check ) );
		if ( 'auto' === self::provider_setting() ) {
			echo ' <a href="' . esc_url( self::run_url() ) . '">' . esc_html__( 'Check again', 'make-my-site-agent-ready' ) . '</a>';
		}
		echo '</p>';
		echo '<p><label for="mmsar-agent-search-provider">' . esc_html__( 'Who answers the search', 'make-my-site-agent-ready' ) . '</label> ';
		echo '<select id="mmsar-agent-search-provider" name="' . esc_attr( self::PROVIDER_OPTION ) . '">';
		$labels = array(
			'auto'       => __( 'Auto (the check decides)', 'make-my-site-agent-ready' ),
			'plugin'     => __( 'This plugin', 'make-my-site-agent-ready' ),
			'cloudflare' => __( 'Cloudflare', 'make-my-site-agent-ready' ),
		);
		foreach ( $labels as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( self::provider_setting(), $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p>';
		if ( ! self::plugin_answers() ) {
			echo '<p class="description">' . esc_html__( 'Cloudflare\'s crawler (Cloudflare-AI-Search) obeys robots.txt and Content Signals, and Bot Fight Mode, WAF and Turnstile rules apply to it (allowlist Bot Detection ID 122933950). Free Cloudflare accounts crawl at most 500 pages a day.', 'make-my-site-agent-ready' ) . '</p>';
			$conflict = self::cloudflare_signal_conflict();
			if ( '' !== $conflict ) {
				echo '<p class="description" style="color:#b32d2e;">' . esc_html( $conflict ) . '</p>';
			}
		}
		echo '</div>';
	}
}
