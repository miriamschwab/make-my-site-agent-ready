<?php
/**
 * Make My Site Agent-Ready — admin component.
 *
 * @package Make_My_Site_Agent_Ready
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * MMSAR Admin handler.
 */
class MMSAR_Admin {

	/**
	 * Init.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_init', array( __CLASS__, 'add_privacy_policy_content' ) );
		add_action( 'admin_notices', array( __CLASS__, 'static_robots_notice' ) );
		add_action( 'admin_notices', array( __CLASS__, 'structured_data_conflict_notice' ) );
	}

	/**
	 * Suggested privacy-policy text, shown in the policy guide under Settings > Privacy.
	 *
	 * Written for what the plugin stores when its logging options are on, since the log is the one
	 * part of the plugin that keeps anything about a visitor. Sentences for options that are off
	 * are left out, so the suggestion describes this site rather than every possible one.
	 *
	 * @return void
	 */
	public static function add_privacy_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) || ! mmsar_feature_enabled( 'agent_log' ) ) {
			return;
		}

		$paragraphs   = array();
		$paragraphs[] = __( 'When an automated agent, such as an AI assistant or a search crawler, requests one of the machine-readable files this site publishes for agents (for example llms.txt, the Markdown version of a page, or the MCP server), we record the request: the time, what was requested, the software name the agent sent, and its IP address. For visitors we judge to be people, we store a shortened address that identifies a network rather than a device.', 'make-my-site-agent-ready' );

		if ( 'all' === MMSAR_Agent_Log::page_view_mode() ) {
			$paragraphs[] = __( 'We also record ordinary page views, so that agent traffic can be compared with all traffic. For a page view we keep the time, the page, the browser\'s software name and a shortened address.', 'make-my-site-agent-ready' );
		}

		if ( mmsar_feature_enabled( 'mcp_server' ) && MMSAR_MCP_Arguments::queries_enabled() ) {
			$paragraphs[] = __( 'When an agent searches this site through its MCP server, we also record the search terms. Anything that looks like an email address or a phone number is removed before it is stored.', 'make-my-site-agent-ready' );
		}

		if ( MMSAR_Agent_Log::retains_full() ) {
			$paragraphs[] = __( 'We keep the full IP address and the full software name of every request, including visits from people, for six months, so that we can correctly identify automated agents. After six months, the address of any request not identified as a known automated crawler is shortened and the full software name is removed. Until then, this replaces the shortened address described above.', 'make-my-site-agent-ready' );
		}

		$limit        = MMSAR_Agent_Log::get_limit();
		$paragraphs[] = $limit > 0
			? sprintf(
				/* translators: %s: number of log entries kept */
				__( 'Only the most recent %s entries are kept; older ones are deleted automatically.', 'make-my-site-agent-ready' ),
				number_format_i18n( $limit )
			)
			: __( 'These records are kept until an administrator deletes them.', 'make-my-site-agent-ready' );

		wp_add_privacy_policy_content(
			__( 'Make My Site Agent-Ready', 'make-my-site-agent-ready' ),
			wp_kses_post( wpautop( implode( "\n\n", $paragraphs ), false ) )
		);
	}

	/**
	 * Structured data conflict notice.
	 *
	 * @return void
	 */
	public static function structured_data_conflict_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( '1' !== get_option( 'mmsar_structured_data', '' ) ) {
			return;
		}
		// Yoast is handled: the markdown pointer merges into Yoast's own schema piece
		// instead of duplicating it, so no warning needed for Yoast specifically.
		if ( ! defined( 'RANK_MATH_VERSION' ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>';
		esc_html_e( 'Make My Site Agent-Ready: JSON-LD structured data is enabled, and an SEO plugin (RankMath) that already emits its own structured data is active. This plugin\'s block is intentionally minimal and separate (no shared @id), but consider whether you need both, or whether your SEO plugin\'s existing output already covers this.', 'make-my-site-agent-ready' );
		echo '</p></div>';
	}

	/**
	 * Static robots notice.
	 *
	 * @return void
	 */
	public static function static_robots_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// Once the user has opted out of robots.txt handling, their physical file is being served
		// as they intended — warning about it would be nagging about a problem they just solved.
		if ( ! mmsar_feature_enabled( 'robots_txt' ) ) {
			return;
		}
		$robots_file = ABSPATH . 'robots.txt';
		if ( ! file_exists( $robots_file ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>';
		printf(
			/* translators: %s: path to robots.txt file */
			esc_html__( 'Make My Site Agent-Ready: A physical robots.txt file was found at %s. WordPress rewrite rules override it on Apache, but some hosts or CDNs (e.g. Cloudflare) may serve the static file directly, bypassing the AI crawler rules added by this plugin. Consider deleting the static file so WordPress generates robots.txt dynamically.', 'make-my-site-agent-ready' ),
			'<code>' . esc_html( $robots_file ) . '</code>'
		);
		echo '</p></div>';
	}

	/**
	 * Add menu.
	 *
	 * @return void
	 */
	public static function add_menu() {
		add_options_page(
			__( 'Make My Site Agent-Ready', 'make-my-site-agent-ready' ),
			__( 'Agent-Ready', 'make-my-site-agent-ready' ),
			'manage_options',
			'make-my-site-agent-ready',
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Label and "what you lose" copy for each toggleable feature, in display order.
	 */
	public static function get_feature_labels() {
		return array(
			'markdown'             => array(
				__( 'Markdown URLs (.md)', 'make-my-site-agent-ready' ),
				__( 'Serves a plain-markdown version of each post and page at its URL plus .md, and points agents at it via a <link> tag and Link header. Turning this off also disables the JSON-LD structured data below, which exists only to advertise these URLs.', 'make-my-site-agent-ready' ),
			),
			'markdown_negotiation' => array(
				__( 'Markdown from the normal page URL', 'make-my-site-agent-ready' ),
				__( 'Answers a request for an ordinary page with its markdown version when the request asks for markdown in its Accept header — which is how AI clients actually ask, rather than only at the .md address. Requires Markdown URLs above. Watch for one symptom: a visitor opens a page in a browser and gets a markdown file, or a download prompt, instead of the page. That means a cache between your site and your readers is ignoring the Vary: Accept header and handing out the markdown copy — Cloudflare is known to do this. Switch this off the moment you see it, and leave it off if your site sits behind a CDN you cannot configure. Whether that happens depends on infrastructure this plugin cannot see, so run the check below rather than taking its word for it. Off by default.', 'make-my-site-agent-ready' ),
			),
			'llms_txt'             => array(
				__( 'llms.txt', 'make-my-site-agent-ready' ),
				__( 'An index of your site at /llms.txt, so an agent can see what content exists in one request.', 'make-my-site-agent-ready' ),
			),
			'llms_txt_footer_link' => array(
				__( 'Link to llms.txt in the footer', 'make-my-site-agent-ready' ),
				__( 'Adds a small visible link to your llms.txt in the site footer, which is what the llms.txt proposal asks for. Whether it helps depends on the client: crawlers that fetch and store your raw HTML will see it, while tools that extract only a page\'s main content discard headers and footers — Anthropic\'s WebFetch was measured doing exactly that, so a footer link does not reach it. Off by default, because it is the only thing this plugin adds that a visitor can see.', 'make-my-site-agent-ready' ),
			),
			'llms_full_txt'        => array(
				__( 'llms-full.txt', 'make-my-site-agent-ready' ),
				__( 'The full markdown text of your content in a single file at /llms-full.txt.', 'make-my-site-agent-ready' ),
			),
			'robots_txt'           => array(
				__( 'robots.txt AI crawler rules', 'make-my-site-agent-ready' ),
				__( 'Adds explicit Allow rules for AI crawlers, a Content-Signal directive, and a Sitemap line.', 'make-my-site-agent-ready' ),
			),
			'security_txt'         => array(
				__( 'security.txt', 'make-my-site-agent-ready' ),
				__( 'Publishes a security contact at /.well-known/security.txt (RFC 9116).', 'make-my-site-agent-ready' ),
			),
			'api_catalog'          => array(
				__( 'api-catalog', 'make-my-site-agent-ready' ),
				__( 'Lists your site\'s machine-readable endpoints at /.well-known/api-catalog (RFC 9727).', 'make-my-site-agent-ready' ),
			),
			'openapi'              => array(
				__( 'OpenAPI specification', 'make-my-site-agent-ready' ),
				__( 'Publishes a machine-readable description of this site\'s API at /openapi.json, generated from what the site actually serves: the endpoints above, the REST routes really registered on this install, and anything listed in Endpoints below. The other files here tell an agent what exists; this is the one that tells an HTTP client how to call it, and it is what agent-readiness scanners look for. Skipped automatically if a real openapi.json file already sits in your site root.', 'make-my-site-agent-ready' ),
			),
			'mcp_server'           => array(
				__( 'MCP server (read-only)', 'make-my-site-agent-ready' ),
				__( 'Opens a Model Context Protocol endpoint that AI clients — Claude, ChatGPT, agent frameworks — can connect to directly, with four tools: search the site, list content, read a page as Markdown, and get an overview. Strictly read-only and limited to the published content in the post types above, so it exposes nothing that llms-full.txt does not already publish, and it is rate-limited to 60 calls a minute per IP. Also publishes a discovery manifest at /.well-known/mcp.json. Off by default: unlike everything else here it answers requests by running queries rather than serving a file, and adding a public endpoint like that is your decision to make.', 'make-my-site-agent-ready' ),
			),
			'auth_md'              => array(
				__( 'auth.md', 'make-my-site-agent-ready' ),
				__( 'Publishes /auth.md, a plain-language walkthrough of how an agent gets access to your site. For most sites the honest answer is "you don\'t need credentials", and that is worth saying out loud — an agent that cannot find an auth document has to assume it needs a key it has no way to get, and either gives up or starts probing for login endpoints. Endpoints you listed under Endpoints below with an authentication requirement get their own section, generated from what you wrote there.', 'make-my-site-agent-ready' ),
			),
			'ai_catalog'           => array(
				__( 'Agentic Resource Discovery catalog', 'make-my-site-agent-ready' ),
				__( 'Publishes /.well-known/ai-catalog.json listing your agentic resources — MCP server, API, skills, content index — as typed entries with stable identifiers. Overlaps with api-catalog above by design: that one is a list of links for a client following relations, this one is a typed inventory for a directory building a listing.', 'make-my-site-agent-ready' ),
			),
			'agent_view'           => array(
				__( 'Agent view (?mode=agent)', 'make-my-site-agent-ready' ),
				__( 'Adds ?mode=agent to every page, returning that page as Markdown, and the homepage as a summary of every machine-readable surface your site has. A convention rather than a standard, but it fills a real gap: a client handed a bare URL has no way to ask for the machine-readable version unless it already knows your site\'s conventions, and a query parameter is the one lever it always has.', 'make-my-site-agent-ready' ),
			),
			'nlweb'                => array(
				__( 'NLWeb /ask endpoint', 'make-my-site-agent-ready' ),
				__( 'Answers questions about your site at /ask, in Microsoft\'s NLWeb shape, with optional SSE streaming — plus a Schema Map at /schema-map.xml listing your RSS feed, and a Schemamap directive in robots.txt (for Yoast SEO\'s map too, when its schema aggregation endpoint is on). Retrieval only: it returns ranked pages from your site, not a generated answer, and says so in every response. Off by default, because unlike the documents above it runs a query on each call.', 'make-my-site-agent-ready' ),
			),
			'agent_search'         => array(
				__( 'Search for Agents (/.well-known/search)', 'make-my-site-agent-ready' ),
				__( 'Answers searches at /.well-known/search in the shape of Cloudflare\'s Search for Agents, and adds agent:* tags to every page (and an agent: block to your Markdown) so agents find it instead of crawling page by page. This is Cloudflare\'s convention, not a standard, and it is keyword search over WordPress, not Cloudflare\'s semantic index. If your site is on Cloudflare and you turn on Cloudflare\'s own version, the plugin steps aside. Off by default, because it runs a query on each call.', 'make-my-site-agent-ready' ),
			),
			'jsonld'               => array(
				__( 'JSON-LD for each page (.jsonld)', 'make-my-site-agent-ready' ),
				__( 'Serves each page\'s structured data on its own at the page\'s address plus .jsonld (for example /about.jsonld), as application/ld+json that any site can fetch, and points to it from the page with a rel="alternate" link and header. The graph is the one the page already embeds: Yoast SEO\'s, with this plugin\'s Markdown pointer when Structured Data is on below. Agents get it without parsing your HTML. A JSON-LD block your theme or another plugin prints by itself, outside Yoast\'s graph, is not included. Pages with no structured data get no link. Off by default, because it builds the graph on each request and few agents ask for it yet.', 'make-my-site-agent-ready' ),
			),
			'mcp_ui'               => array(
				__( 'MCP Apps UI (experimental)', 'make-my-site-agent-ready' ),
				__( 'Lets an MCP client show search and listing results as a card list, and the site\'s "about" details as a profile card, inside the conversation instead of as plain text. Every card ends with a small "Powered by Make My Site Agent Ready" line linking to the plugin\'s page. Requires the MCP server above. Follows the MCP Apps specification (2026-01-26) and has been seen working in the Claude desktop app, but not yet confirmed in every MCP client, which is why it is still marked experimental. A client that ignores the metadata still gets the normal text result, so switching it on cannot break an existing one. Off by default.', 'make-my-site-agent-ready' ),
			),
			'mcp_ui_send'          => array(
				__( 'Send the about card\'s form through MCP (experimental)', 'make-my-site-agent-ready' ),
				__( 'Needs MCP Apps UI on, and a contact endpoint given to the about card (see the mmsar_about filter). Off: the card\'s form sends straight to that endpoint from the visitor\'s own connection. On: for clients that support MCP Apps, it sends through a send_message tool on this server instead, which only the card can call. This is the one tool on the server that changes anything. Every message from Claude then arrives from Anthropic\'s shared addresses, so per-address rate limits on the endpoint are shared by everyone using Claude.', 'make-my-site-agent-ready' ),
			),
			'agent_404'            => array(
				__( 'Agent-recoverable 404s', 'make-my-site-agent-ready' ),
				__( 'A normal 404 tells an agent its URL was wrong and nothing else. This adds Link headers and <link> tags pointing at your sitemap, llms.txt and endpoint catalog, so it can find its way to the right page instead of giving up — and returns a short Markdown list of those destinations, in place of the themed error page, to clients that explicitly asked for Markdown. Your 404 page looks exactly the same to visitors.', 'make-my-site-agent-ready' ),
			),
			'agent_log'            => array(
				__( 'Agent request log', 'make-my-site-agent-ready' ),
				__( 'Records which agents fetch the files above, and what they asked for. Entries appear on the Agent Log screen under Settings, which has its own retention setting. On its own it records only requests for these agent-facing files, plus robots.txt and your RSS and Atom feeds; the Agent request log section below can extend it to ordinary page views as well. Switching this off stops new entries being recorded and nothing else — everything already logged is kept, and stays readable and exportable on that screen, where "Entries to keep" sets how many are kept. Off by default.', 'make-my-site-agent-ready' ),
			),
			'agent_skills'         => array(
				__( 'Agent Skills discovery', 'make-my-site-agent-ready' ),
				__( 'Publishes an Agent Skills index at /.well-known/agent-skills/ describing how agents can work with this site. While the MCP server is on, it also serves a research-site-content skill from the MCP server itself, which Claude and Claude Code load when a task calls for it. In Claude Code it needs a Claude.ai account (Pro or Max); with an API key, skills from MCP servers don\'t load.', 'make-my-site-agent-ready' ),
			),
			'tdmrep'               => array(
				__( 'TDM reservation (TDMRep)', 'make-my-site-agent-ready' ),
				__( 'Sends a tdm-reservation response header declaring whether you reserve the right to object to text and data mining of this content — the machine-readable notice EU copyright law (DSM Directive Article 4) requires for that reservation to count. Its value is not a separate setting: it is derived from the AI Train answer in Content Signals below, so the two can never contradict each other. Set a Policy URL below to say where a would-be licensee should ask.', 'make-my-site-agent-ready' ),
			),
			'indexnow'             => array(
				__( 'IndexNow', 'make-my-site-agent-ready' ),
				__( 'Tells search engines that take part in IndexNow — Bing, Yandex, Seznam, Naver and others — the moment a page is published, changed or removed, so they recrawl it instead of waiting. Bing\'s index is what ChatGPT search and Copilot answer from, which is why this is here. Google does not take part. Publishes a key file at your site root that proves the requests come from you. This is the only feature that sends anything to an outside service: your site\'s address and the changed page URLs go to api.indexnow.org, nothing about visitors. Skipped automatically when another plugin already does it. Off by default.', 'make-my-site-agent-ready' ),
			),
			'webmcp'               => array(
				__( 'WebMCP (agents in the browser)', 'make-my-site-agent-ready' ),
				__( 'Offers the MCP server\'s read-only tools to AI agents working inside a visitor\'s browser, through WebMCP, so an agent on any page can search the site, list content, read a page (the one it is on, by default) and get an overview. Needs the MCP server above. Adds a small inline script to every page that checks whether the browser supports WebMCP and stops there if it doesn\'t, which is almost every browser today. Browser support is an experimental trial, so see the WebMCP section below for the token that switches it on. Off by default.', 'make-my-site-agent-ready' ),
			),
			'webmcp_manifest'      => array(
				__( 'WebMCP tool list (webmcp.json)', 'make-my-site-agent-ready' ),
				__( 'Publishes /.well-known/webmcp.json (and /.well-known/webmcp), listing the tools your pages register through WebMCP above, so an agent or a browser tool can see them before loading a page. Takes effect only while WebMCP is on. No specification defines this file: WebMCP registers tools in the page itself, and this list is generated from the same source as the page, so it can never name a tool a page does not offer. Switch it off if another plugin publishes this address.', 'make-my-site-agent-ready' ),
			),
			'okf_bundle'           => array(
				__( 'OKF bundle', 'make-my-site-agent-ready' ),
				__( 'Publishes your content as an Open Knowledge Format (v0.2) bundle at /okf/ — one typed Markdown concept file per post/page, with a browsable index per post type and a root index and change log. Lets an agent ingest the whole corpus in one pass instead of scraping page by page. Reuses the same Markdown already generated for the .md URLs above.', 'make-my-site-agent-ready' ),
			),
		);
	}

	/**
	 * Sanitize features.
	 *
	 * @param mixed $input Input.
	 * @return mixed Result.
	 */
	public static function sanitize_features( $input ) {
		$out = array();
		// Write every key explicitly. An unchecked checkbox posts nothing, so a key missing from
		// $input means "off" here — unlike mmsar_feature_enabled(), where missing means "never saved".
		foreach ( array_keys( mmsar_get_feature_keys() ) as $key ) {
			$out[ $key ] = ( isset( $input[ $key ] ) && '1' === $input[ $key ] ) ? '1' : '0';
		}
		// Switching content negotiation on schedules a self-check for the next request, because
		// this is the one feature whose safety depends on infrastructure in front of WordPress.
		// It cannot run here: the new value is not stored until this callback returns, so the
		// feature would still be off when the probes went out.
		// The key has to exist before the rewrite flush below, because the key file's rule names it.
		if ( '1' === $out['indexnow'] ) {
			MMSAR_IndexNow::key();
		}
		if ( '1' === $out['markdown_negotiation'] && ! mmsar_feature_enabled( 'markdown_negotiation' ) ) {
			MMSAR_Negotiation_Check::schedule();
		}
		// Any feature change can add or remove a Link header, so the stored Link header check may no
		// longer describe the site. Re-run it on the next request, once the new settings are live.
		MMSAR_Link_Check::schedule();
		// Enabling or disabling a feature adds or removes rewrite rules, which only take effect
		// after a flush. Flagged through the shared helper so this path and the option hooks that
		// catch non-Settings-API writes can never drift to different flags or lifetimes.
		mmsar_flush_generated_documents();
		mmsar_flag_flush_needed();
		return $out;
	}

	/**
	 * Render features section.
	 *
	 * @return void
	 */
	public static function render_features_section() {
		echo '<p>';
		esc_html_e( 'Everything this plugin publishes is listed here. Almost all of it is on by default — switch off anything you already handle elsewhere, and the plugin will stop touching it entirely. Anything marked off by default changes an existing response rather than adding a new one, so it waits for you to turn it on.', 'make-my-site-agent-ready' );
		echo '</p>';
	}

	/**
	 * The public URL each feature serves, for the "View" link next to its toggle. Only features that
	 * have a single fixed endpoint are here — markdown is per-page, so it has no one URL to link to.
	 */
	public static function get_feature_urls() {
		$urls = array(
			'llms_txt'      => '/llms.txt',
			'llms_full_txt' => '/llms-full.txt',
			'robots_txt'    => '/robots.txt',
			'security_txt'  => '/.well-known/security.txt',
			'api_catalog'   => '/.well-known/api-catalog',
			'agent_skills'  => '/.well-known/agent-skills/index.json',
			'openapi'       => '/openapi.json',
			// The manifest rather than the endpoint itself: the endpoint only answers POST, so a
			// "View" link to it would open a browser tab on an error.
			'mcp_server'    => '/.well-known/mcp.json',
			'auth_md'       => '/auth.md',
			'ai_catalog'    => '/.well-known/ai-catalog.json',
			'nlweb'         => '/schema-map.xml',
			'okf_bundle'    => '/okf/index.md',
		);
		// Only while the bridge is on too: without it the address is a 404.
		if ( MMSAR_WebMCP::manifest_enabled() ) {
			$urls['webmcp_manifest'] = '/.well-known/webmcp.json';
		}
		// Only once a key exists: building this list must not create one for a feature that is off.
		$indexnow_key = get_option( MMSAR_IndexNow::KEY_OPTION, '' );
		if ( MMSAR_IndexNow::is_valid_key( $indexnow_key ) ) {
			$urls['indexnow'] = '/' . $indexnow_key . '.txt';
		}
		return $urls;
	}

	/**
	 * Features whose own admin screen lives elsewhere in wp-admin, and the label for the link.
	 *
	 * Separate from get_feature_urls(), which lists public URLs on the front end. This one is
	 * always shown, on or off — someone switching the log on wants to know where to read it, and
	 * someone switching it off may still want the entries already collected.
	 */
	public static function get_feature_admin_links() {
		return array(
			'agent_log' => array(
				admin_url( 'options-general.php?page=' . MMSAR_Agent_Log_Page::SLUG ),
				__( 'View the log', 'make-my-site-agent-ready' ),
			),
		);
	}

	/**
	 * Features that also have a settings section further down the page, and the anchor id that jumps
	 * to it (set as a before_section wrapper in register_settings). Lets a toggle say "there's more to
	 * configure below" without the user having to scroll and hunt for the matching section.
	 */
	public static function get_feature_section_anchors() {
		return array(
			'markdown'             => 'mmsar-section-markdown',
			'markdown_negotiation' => 'mmsar-section-negotiation',
			'robots_txt'           => 'mmsar-section-robots',
			'security_txt'         => 'mmsar-section-security',
			'tdmrep'               => 'mmsar-section-tdmrep',
			'webmcp'               => 'mmsar-section-webmcp',
			'webmcp_manifest'      => 'mmsar-section-webmcp',
		);
	}

	/**
	 * Render features field.
	 *
	 * @return void
	 */
	public static function render_features_field() {
		$urls        = self::get_feature_urls();
		$anchors     = self::get_feature_section_anchors();
		$admin_links = self::get_feature_admin_links();

		foreach ( self::get_feature_labels() as $key => $labels ) {
			list( $label, $description ) = $labels;
			$checked                     = mmsar_feature_enabled( $key ) ? 'checked' : '';
			// The id is what the Agent Log's Summary links to when a finding says "switch this on".
			echo '<div id="mmsar-feature-' . esc_attr( $key ) . '" style="margin-bottom:14px;scroll-margin-top:48px;">';
			echo '<label style="font-weight:600;">';
			echo '<input type="checkbox" name="mmsar_features[' . esc_attr( $key ) . ']" value="1" ' . esc_attr( $checked ) . '> ';
			echo esc_html( $label );
			echo '</label>';
			echo '<p class="description" style="margin-left:24px;">' . esc_html( $description ) . '</p>';
			if ( 'indexnow' === $key && mmsar_feature_enabled( 'indexnow' ) ) {
				self::render_indexnow_status();
			}
			if ( 'nlweb' === $key && mmsar_feature_enabled( 'nlweb' ) ) {
				self::render_schemamap_robots_field();
			}
			if ( MMSAR_Agent_Search::FEATURE === $key && MMSAR_Agent_Search::enabled() ) {
				MMSAR_Agent_Search::render_settings();
			}

			// Action links under the description: a live "View" link to the served file (only when the
			// feature is on, so we never link to a 404), and a jump link to its settings section below.
			$links = array();
			if ( isset( $urls[ $key ] ) && mmsar_feature_enabled( $key ) ) {
				$view_url = home_url( $urls[ $key ] );
				$links[]  = '<a href="' . esc_url( $view_url ) . '" target="_blank" rel="noopener">'
					. esc_html( $urls[ $key ] ) . ' <span aria-hidden="true">&#8599;</span></a>';
			}
			if ( isset( $admin_links[ $key ] ) ) {
				list( $admin_url, $admin_label ) = $admin_links[ $key ];
				$links[]                         = '<a href="' . esc_url( $admin_url ) . '">'
					. esc_html( $admin_label ) . ' <span aria-hidden="true">&#8594;</span></a>';
			}
			if ( isset( $anchors[ $key ] ) ) {
				$links[] = '<a href="#' . esc_attr( $anchors[ $key ] ) . '">'
					. esc_html__( 'Configure below', 'make-my-site-agent-ready' )
					. ' <span aria-hidden="true">&#8595;</span></a>';
			}
			if ( $links ) {
				echo '<p style="margin-left:24px;margin-top:4px;">'
					. wp_kses_post( implode( ' &nbsp;·&nbsp; ', $links ) )
					. '</p>';
			}

			echo '</div>';
		}
	}

	/**
	 * The robots.txt Schemamap checkbox, under the NLWeb toggle.
	 *
	 * Saved into llmmd_settings with its own form marker, so an unticked box saves as off. Only
	 * rendered while NLWeb is on; with no marker in the request, the stored value is kept.
	 *
	 * @return void
	 */
	private static function render_schemamap_robots_field() {
		echo '<div style="margin-left:24px;">';
		echo '<label>';
		echo '<input type="checkbox" name="llmmd_settings[' . esc_attr( MMSAR_NLWeb::ROBOTS_SETTING ) . ']" value="1" ' . checked( MMSAR_NLWeb::robots_enabled(), true, false ) . '> ';
		echo esc_html__( 'List the Schema Maps in robots.txt', 'make-my-site-agent-ready' );
		echo '</label>';
		echo '<input type="hidden" name="llmmd_settings[schemamap_robots_form]" value="1">';
		echo '<p class="description">' . esc_html__( 'This is how NLWeb crawlers find your Schema Map. Google Search Console reports the line as "Syntax not understood". Google ignores it, so crawling is not affected, but you can switch it off if you would rather not see the warning. The maps stay available either way.', 'make-my-site-agent-ready' ) . '</p>';
		echo '</div>';
	}

	/**
	 * One line under the IndexNow toggle: who is submitting, and how the last submission went.
	 *
	 * @return void
	 */
	private static function render_indexnow_status() {
		$elsewhere = MMSAR_IndexNow::handled_elsewhere();
		if ( '' !== $elsewhere ) {
			/* translators: %s: name of another plugin. */
			$text = sprintf( __( 'Not submitting: %s already sends your changes to IndexNow.', 'make-my-site-agent-ready' ), $elsewhere );
		} else {
			$last = get_option( MMSAR_IndexNow::LAST_OPTION, array() );
			if ( ! is_array( $last ) || empty( $last['time'] ) ) {
				$text = __( 'Nothing submitted yet. The next post you publish or update is sent.', 'make-my-site-agent-ready' );
			} else {
				$text = sprintf(
					/* translators: 1: number of URLs, 2: how long ago, 3: what the response meant. */
					_n( 'Last submission: %1$d URL, %2$s ago. %3$s', 'Last submission: %1$d URLs, %2$s ago. %3$s', (int) $last['count'], 'make-my-site-agent-ready' ),
					(int) $last['count'],
					human_time_diff( (int) $last['time'] ),
					MMSAR_IndexNow::describe_code( isset( $last['code'] ) ? (int) $last['code'] : 0 )
				);
			}
		}
		echo '<p class="description" style="margin-left:24px;"><strong>' . esc_html( $text ) . '</strong></p>';
	}

	/**
	 * Human labels for the three documents an endpoint can be listed in.
	 */
	public static function get_surface_labels() {
		return array(
			'api_catalog'  => __( 'api-catalog', 'make-my-site-agent-ready' ),
			'llms_txt'     => __( 'llms.txt', 'make-my-site-agent-ready' ),
			'agent_skills' => __( 'Agent Skills', 'make-my-site-agent-ready' ),
		);
	}

	/**
	 * Intro copy for the endpoints section.
	 *
	 * @return void
	 */
	public static function render_endpoints_section() {
		echo '<p>';
		esc_html_e( 'Made something on your site usable by agents — a contact form, a booking API, a product feed? Add it here and it gets listed in the documents agents actually read, so they can find it without being told it exists.', 'make-my-site-agent-ready' );
		echo '</p>';
		echo '<p class="description">';
		esc_html_e( 'Fill in the empty row at the bottom to add one. Save, and a fresh empty row appears.', 'make-my-site-agent-ready' );
		echo '</p>';
	}

	/**
	 * The editable endpoint rows, plus one blank row for adding another.
	 *
	 * No JavaScript repeater: one blank row per save is a little slower than cloning rows in the
	 * browser, but it works identically with JS disabled or broken, and there is no hidden state to
	 * get out of step with what is actually stored.
	 *
	 * @return void
	 */
	public static function render_endpoints_field() {
		$rows = MMSAR_Registry::get_stored();
		// The blank row is just one more row with an index past the end of the stored ones.
		$rows[] = array();

		foreach ( $rows as $index => $row ) {
			self::render_endpoint_row( $index, $row, count( $rows ) - 1 === $index );
		}
	}

	/**
	 * One endpoint row.
	 *
	 * @param int   $index    Row index, used in the field names.
	 * @param array $row      Stored row values.
	 * @param bool  $is_blank Whether this is the trailing "add another" row.
	 * @return void
	 */
	private static function render_endpoint_row( $index, $row, $is_blank ) {
		$name  = 'mmsar_endpoints[' . $index . ']';
		$get   = function ( $key ) use ( $row ) {
			return isset( $row[ $key ] ) ? $row[ $key ] : '';
		};
		$id    = $get( 'id' );
		$title = $get( 'title' );

		echo '<fieldset style="border:1px solid #c3c4c7;border-radius:4px;padding:12px 16px;margin-bottom:16px;max-width:760px;background:#fff;">';
		echo '<legend style="padding:0 6px;font-weight:600;">';
		echo $is_blank
			? esc_html__( 'Add an endpoint', 'make-my-site-agent-ready' )
			: esc_html( '' !== $title ? $title : __( 'Untitled endpoint', 'make-my-site-agent-ready' ) );
		echo '</legend>';

		if ( '' !== $id ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '[id]" value="' . esc_attr( $id ) . '">';
		}

		// Name + URL: the only two required fields, so they lead.
		echo '<p style="margin:0 0 10px;"><label style="display:block;font-weight:600;">' . esc_html__( 'Name', 'make-my-site-agent-ready' ) . '</label>';
		echo '<input type="text" class="regular-text" name="' . esc_attr( $name ) . '[title]" value="' . esc_attr( $title ) . '" placeholder="' . esc_attr__( 'Contact form', 'make-my-site-agent-ready' ) . '"></p>';

		echo '<p style="margin:0 0 10px;"><label style="display:block;font-weight:600;">' . esc_html__( 'URL', 'make-my-site-agent-ready' ) . '</label>';
		echo '<input type="text" class="large-text code" name="' . esc_attr( $name ) . '[href]" value="' . esc_attr( $get( 'href' ) ) . '" placeholder="' . esc_attr( home_url( '/wp-json/my-plugin/v1/thing' ) ) . '"></p>';

		echo '<p style="margin:0 0 10px;"><label style="display:block;font-weight:600;">' . esc_html__( 'Description', 'make-my-site-agent-ready' ) . '</label>';
		echo '<input type="text" class="large-text" name="' . esc_attr( $name ) . '[description]" value="' . esc_attr( $get( 'description' ) ) . '" placeholder="' . esc_attr__( 'What it does, and anything a caller must know before using it.', 'make-my-site-agent-ready' ) . '">';
		echo '<span class="description">' . esc_html__( 'One sentence. This is what an agent reads to decide whether to use it — mention any required first step.', 'make-my-site-agent-ready' ) . '</span></p>';

		// Example questions, for the AI catalog only. A textarea rather than five inputs, so a blank
		// row stays short and there is no repeater to script.
		$queries = $get( 'queries' );
		echo '<p style="margin:0 0 10px;"><label style="display:block;font-weight:600;">' . esc_html__( 'Example questions', 'make-my-site-agent-ready' ) . '</label>';
		echo '<textarea class="large-text" rows="3" name="' . esc_attr( $name ) . '[queries]" placeholder="' . esc_attr__( 'send a message to the site owner', 'make-my-site-agent-ready' ) . '">' . esc_textarea( is_array( $queries ) ? implode( "\n", $queries ) : '' ) . '</textarea>';
		echo '<span class="description">' . esc_html__( 'Two to five, one per line: things a person might ask an assistant that this endpoint answers. Agent search engines that read your AI catalog (ai-catalog.json) use them to find it. Up to five are kept.', 'make-my-site-agent-ready' ) . '</span></p>';

		// Where it gets listed.
		$surfaces = isset( $row['surfaces'] ) && is_array( $row['surfaces'] ) ? $row['surfaces'] : array_keys( self::get_surface_labels() );
		echo '<p style="margin:0 0 10px;"><span style="display:block;font-weight:600;">' . esc_html__( 'List it in', 'make-my-site-agent-ready' ) . '</span>';
		foreach ( self::get_surface_labels() as $key => $label ) {
			$checked  = in_array( $key, $surfaces, true ) ? ' checked' : '';
			$disabled = mmsar_feature_enabled( $key ) ? '' : ' disabled';
			echo '<label style="margin-right:16px;"><input type="checkbox" name="' . esc_attr( $name ) . '[surfaces][]" value="' . esc_attr( $key ) . '"' . esc_attr( $checked ) . esc_attr( $disabled ) . '> ' . esc_html( $label );
			if ( ! mmsar_feature_enabled( $key ) ) {
				echo ' <span class="description">' . esc_html__( '(switched off above)', 'make-my-site-agent-ready' ) . '</span>';
			}
			echo '</label>';
		}
		echo '</p>';

		// The optional technical details, folded away so the common case stays short.
		echo '<details style="margin:0 0 10px;"><summary style="cursor:pointer;">' . esc_html__( 'Technical details (optional)', 'make-my-site-agent-ready' ) . '</summary>';
		echo '<div style="padding-top:10px;">';

		echo '<p style="margin:0 0 8px;"><label style="display:block;">' . esc_html__( 'Methods', 'make-my-site-agent-ready' ) . '</label>';
		echo '<input type="text" class="regular-text" name="' . esc_attr( $name ) . '[methods]" value="' . esc_attr( is_array( $get( 'methods' ) ) ? implode( ', ', $get( 'methods' ) ) : '' ) . '" placeholder="GET, POST"></p>';

		echo '<p style="margin:0 0 8px;"><label style="display:block;">' . esc_html__( 'Content type', 'make-my-site-agent-ready' ) . '</label>';
		echo '<input type="text" class="regular-text code" name="' . esc_attr( $name ) . '[type]" value="' . esc_attr( $get( 'type' ) ) . '" placeholder="application/json">';
		echo '<span class="description">' . esc_html__( 'Only if you know it. A wrong type is worse than none, so this is left out when empty.', 'make-my-site-agent-ready' ) . '</span></p>';

		echo '<p style="margin:0 0 8px;"><label style="display:block;">' . esc_html__( 'Authentication', 'make-my-site-agent-ready' ) . '</label>';
		echo '<input type="text" class="regular-text" name="' . esc_attr( $name ) . '[auth]" value="' . esc_attr( $get( 'auth' ) ) . '" placeholder="' . esc_attr__( 'none', 'make-my-site-agent-ready' ) . '"></p>';

		$rel = '' !== $get( 'rel' ) ? $get( 'rel' ) : 'item';
		echo '<p style="margin:0;"><label style="display:block;">' . esc_html__( 'Link relation (api-catalog)', 'make-my-site-agent-ready' ) . '</label>';
		echo '<select name="' . esc_attr( $name ) . '[rel]">';
		foreach ( MMSAR_Registry::RELATIONS as $relation ) {
			echo '<option value="' . esc_attr( $relation ) . '"' . selected( $rel, $relation, false ) . '>' . esc_html( $relation ) . '</option>';
		}
		echo '</select>';
		echo '<span class="description" style="display:block;">' . esc_html__( 'Leave as "item" unless you know you want otherwise. Use "service-desc" when fetching the URL returns a description of the API itself.', 'make-my-site-agent-ready' ) . '</span></p>';

		echo '</div></details>';

		if ( ! $is_blank ) {
			// Say plainly whether this row is live, and why not when it isn't. A row that silently
			// fails to publish is the worst outcome — the owner believes it is out there.
			self::render_endpoint_status( $row );
			echo '<p style="margin:10px 0 0;"><label style="color:#b32d2e;"><input type="checkbox" name="' . esc_attr( $name ) . '[remove]" value="1"> ' . esc_html__( 'Remove this endpoint when I save', 'make-my-site-agent-ready' ) . '</label></p>';
		}

		echo '</fieldset>';
	}

	/**
	 * The "where is this actually published" line under a stored row.
	 *
	 * @param array $row Stored row values.
	 * @return void
	 */
	private static function render_endpoint_status( $row ) {
		$labels    = self::get_surface_labels();
		$published = MMSAR_Registry::normalize( $row );

		if ( null === $published ) {
			echo '<p style="margin:10px 0 0;color:#b32d2e;">';
			echo esc_html__( 'Not being published. It needs a name, a URL starting with http:// or https://, and at least one document ticked above.', 'make-my-site-agent-ready' );
			echo '</p>';
			return;
		}

		// A ticked document still publishes nothing while its feature is switched off further up
		// the page, so report what is actually happening rather than what was asked for.
		$live = array();
		foreach ( $published['surfaces'] as $surface ) {
			if ( mmsar_feature_enabled( $surface ) && isset( $labels[ $surface ] ) ) {
				$live[] = $labels[ $surface ];
			}
		}

		echo '<p style="margin:10px 0 0;">';
		if ( $live ) {
			printf(
				/* translators: %s: comma-separated list of document names */
				esc_html__( 'Currently listed in: %s', 'make-my-site-agent-ready' ),
				'<strong>' . esc_html( implode( ', ', $live ) ) . '</strong>'
			);
		} else {
			echo '<span style="color:#b32d2e;">' . esc_html__( 'Not being published — every document it is ticked for is switched off above.', 'make-my-site-agent-ready' ) . '</span>';
		}
		echo '</p>';
	}

	/**
	 * The published endpoints that did not come from this settings page — i.e. those a plugin or the
	 * theme registered in code. Identified by elimination against the stored ids, so an integration
	 * cannot claim to be owner-managed just by picking a matching id.
	 *
	 * @return array[] Normalized endpoints registered in code.
	 */
	public static function get_code_registered_endpoints() {
		$stored_ids = wp_list_pluck( MMSAR_Registry::get_stored(), 'id' );

		$from_code = array();
		foreach ( MMSAR_Registry::get_endpoints() as $endpoint ) {
			if ( ! in_array( $endpoint['id'], $stored_ids, true ) ) {
				$from_code[] = $endpoint;
			}
		}
		return $from_code;
	}

	/**
	 * Lists endpoints added by other plugins or the theme in code, so the site owner can see what is
	 * being published on their behalf. Read-only: this page does not own those entries.
	 *
	 * @return void
	 */
	public static function render_code_endpoints_section() {
		$labels    = self::get_surface_labels();
		$from_code = self::get_code_registered_endpoints();
		if ( empty( $from_code ) ) {
			return;
		}

		echo '<p>';
		esc_html_e( 'A plugin or your theme registered these in code. They are shown here so you know what is being published — to change or remove one, edit the plugin or theme that added it.', 'make-my-site-agent-ready' );
		echo '</p>';

		echo '<table class="widefat striped" style="max-width:900px;"><thead><tr>';
		echo '<th>' . esc_html__( 'Endpoint', 'make-my-site-agent-ready' ) . '</th>';
		echo '<th>' . esc_html__( 'URL', 'make-my-site-agent-ready' ) . '</th>';
		echo '<th>' . esc_html__( 'Listed in', 'make-my-site-agent-ready' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $from_code as $endpoint ) {
			$listed = array();
			foreach ( $endpoint['surfaces'] as $surface ) {
				if ( mmsar_feature_enabled( $surface ) && isset( $labels[ $surface ] ) ) {
					$listed[] = $labels[ $surface ];
				}
			}

			echo '<tr>';
			echo '<td><strong>' . esc_html( $endpoint['title'] ) . '</strong>';
			if ( '' !== $endpoint['description'] ) {
				echo '<br><span class="description">' . esc_html( $endpoint['description'] ) . '</span>';
			}
			echo '</td>';
			echo '<td><code>' . esc_html( $endpoint['href'] ) . '</code></td>';
			echo '<td>' . ( $listed
				? esc_html( implode( ', ', $listed ) )
				: '<span class="description">' . esc_html__( 'Nowhere — every document it asked for is switched off', 'make-my-site-agent-ready' ) . '</span>' );
			echo '</td>';
			echo '</tr>';
		}

		echo '</tbody></table>';
	}

	/**
	 * Intro copy for the agent log section, including whether it can actually write anywhere.
	 *
	 * @return void
	 */
	public static function render_agent_log_section() {
		$total = MMSAR_Agent_Log::count_entries();

		echo '<p>';
		printf(
			/* translators: 1: number of recorded entries, 2: link to the Agent Log screen */
			esc_html__( 'Requests agents make to the files above are recorded. %1$s so far — they are listed on the %2$s screen, which has its own retention setting.', 'make-my-site-agent-ready' ),
			'<strong>' . esc_html( number_format_i18n( $total ) ) . '</strong>',
			'<a href="' . esc_url( admin_url( 'options-general.php?page=' . MMSAR_Agent_Log_Page::SLUG ) ) . '">' . esc_html__( 'Agent Log', 'make-my-site-agent-ready' ) . '</a>'
		);
		echo '</p>';

		echo '<p class="description">';
		esc_html_e( 'The same agent, file and IP is recorded at most once every five minutes, so a crawler looping on one URL cannot flood the log. Nothing is recorded on an ordinary page view unless the option below is ticked. robots.txt and your feeds are recorded either way, each under its own surface rather than as page views; a feed read in a browser or a desktop reader, or by a self-hosted reader outside the big cloud providers, is stored against its network rather than its full address. Two kinds of request carry a detail alongside the file: a 404 records the path the agent asked for, and an MCP call records the method it invoked — including which tool, so the log shows whether the MCP server is being used or only discovered, and what the agent asked that tool for. A person who follows a link on this site to one of these files, such as the footer llms.txt link, is stored against their network rather than their full address, and only whether a request came from a link here is kept — never the address it came from.', 'make-my-site-agent-ready' );
		echo '</p>';
	}

	/**
	 * The one sub-option: whether to also log HTML page views from known agents.
	 *
	 * @return void
	 */
	public static function render_agent_log_pages_field() {
		$mode    = MMSAR_Agent_Log::page_view_mode();
		$choices = array(
			'off'    => __( 'Don\'t record page views', 'make-my-site-agent-ready' ),
			'agents' => __( 'Only from recognized crawlers (AI, search, SEO and other named bots)', 'make-my-site-agent-ready' ),
			'all'    => __( 'Every page view, including people', 'make-my-site-agent-ready' ),
		);
		$notes   = array(
			'off'    => __( 'You see only the clients that fetched an agent-facing file.', 'make-my-site-agent-ready' ),
			'agents' => __( 'Adds the denominator for recognized crawlers: who came and ignored the agent-facing files.', 'make-my-site-agent-ready' ),
			'all'    => __( 'Closes the blind spot: without this, an unrecognized client\'s requests for agent-facing files are recorded while its ordinary page views are not, so anything unbranded looks as though it reads nothing else. The log still opens on agent traffic; browser page views are recorded as the denominator and filtered out of the default view.', 'make-my-site-agent-ready' ),
		);

		echo '<fieldset>';
		foreach ( $choices as $value => $label ) {
			// The note sits under the option, not inside the label. Inline, it ran straight on from
			// the option text with no separator and switched font mid-sentence.
			printf(
				'<label style="display:block;"><input type="radio" name="mmsar_agent_log_pages" value="%1$s" %2$s> %3$s</label>
				<p class="description" style="margin:.1em 0 .8em 1.75em;">%4$s</p>',
				esc_attr( $value ),
				checked( $mode, $value, false ),
				esc_html( $label ),
				esc_html( $notes[ $value ] )
			);
		}
		echo '</fieldset>';

		echo '<p class="description">';
		esc_html_e( 'Recording every page view means the log holds human traffic too. Those rows are stored against a network rather than a full address (203.0.113.4 becomes 203.0.113.0). The address of the page is kept as it was requested, query string included, so a search on your site is recorded as typed. Anything the log reads as a crawler keeps its full address, which is what identity verification runs against — whether or not this version recognizes its name, since an address reduced now can never be verified later.', 'make-my-site-agent-ready' );
		echo '</p>';
		echo '<p class="description">';
		esc_html_e( 'One entry per visitor, per page, per five minutes. Keeping everything is a reasonable choice if the log is being used to answer a question about agent behaviour over time, and the retention limit on the Agent Log screen is there if the table ever outgrows its usefulness.', 'make-my-site-agent-ready' );
		echo '</p>';
	}

	/**
	 * The WebMCP section: what it is, and exactly what is true on this site right now.
	 *
	 * @return void
	 */
	public static function render_webmcp_section() {
		echo '<p>';
		esc_html_e( 'The MCP server above is for AI agents that connect to your site from anywhere. WebMCP is for an agent working inside a visitor\'s browser tab, such as an assistant built into the browser. With WebMCP on, every page tells that agent which tools it can use here, and the agent calls them instead of reading the page the way a person would. These are the same read-only tools as the MCP server, answered by the same server, so they reach nothing the MCP server doesn\'t.', 'make-my-site-agent-ready' );
		echo '</p>';
		echo '<p>';
		esc_html_e( 'Browser support is experimental. Chrome and Microsoft Edge offer WebMCP as an origin trial, currently until March 2027: a site registers for the trial and gets a token, and only pages carrying that token get the API in an ordinary browser. Without one, only browsers with the WebMCP testing flag switched on see the tools.', 'make-my-site-agent-ready' );
		echo '</p>';

		$lines = array();
		$https = 'https' === wp_parse_url( home_url( '/' ), PHP_URL_SCHEME );
		if ( ! $https ) {
			$lines[] = array( 'warning', __( 'This site is not served over HTTPS. Browsers only offer WebMCP on secure pages, so nothing here will work until it is.', 'make-my-site-agent-ready' ) );
		}
		if ( ! mmsar_feature_enabled( 'webmcp' ) ) {
			$lines[] = array( 'info', __( 'Off. Switch on "WebMCP (agents in the browser)" in the list above to offer this site\'s tools in the browser.', 'make-my-site-agent-ready' ) );
		} elseif ( ! mmsar_feature_enabled( 'mcp_server' ) ) {
			$lines[] = array( 'warning', __( 'Switched on, but the MCP server is off, so there are no tools to offer. Switch on "MCP server (read-only)" above.', 'make-my-site-agent-ready' ) );
		} else {
			$names   = wp_list_pluck( MMSAR_WebMCP::browser_tools(), 'name' );
			$lines[] = array(
				'success',
				/* translators: %s: comma-separated list of tool names */
				sprintf( __( 'On. Pages offer these tools to an agent in the browser: %s.', 'make-my-site-agent-ready' ), implode( ', ', $names ) ),
			);
			$lines[] = MMSAR_WebMCP::manifest_enabled()
				? array( 'success', __( 'The same tools are listed at /.well-known/webmcp.json.', 'make-my-site-agent-ready' ) )
				: array( 'info', __( 'The tool list at /.well-known/webmcp.json is switched off.', 'make-my-site-agent-ready' ) );
		}

		$usable = 0;
		foreach ( MMSAR_WebMCP::tokens() as $token ) {
			$check = MMSAR_WebMCP::check_token( $token, home_url( '/' ) );
			if ( in_array( $check['state'], array( 'valid', 'expiring' ), true ) ) {
				++$usable;
			}
		}
		if ( 0 === $usable ) {
			$lines[] = array( mmsar_feature_enabled( 'webmcp' ) ? 'warning' : 'info', __( 'No token yet, so ordinary Chrome and Edge visitors don\'t get WebMCP. Add one below.', 'make-my-site-agent-ready' ) );
		}

		$colors = array(
			'success' => '#00a32a',
			'info'    => '#646970',
			'warning' => '#dba617',
		);
		echo '<ul style="margin:.5em 0 1em;">';
		foreach ( $lines as $line ) {
			echo '<li style="border-left:4px solid ' . esc_attr( $colors[ $line[0] ] ) . ';padding:2px 0 2px 8px;">' . esc_html( $line[1] ) . '</li>';
		}
		echo '</ul>';

		echo '<p class="description">';
		esc_html_e( 'To check it in Chrome, open DevTools on any page of your site, go to Application, then WebMCP. It lists the tools the page registered and lets you run each one.', 'make-my-site-agent-ready' );
		echo '</p>';
	}

	/**
	 * The origin-trial token field, with setup steps and each saved token's status.
	 *
	 * @return void
	 */
	public static function render_webmcp_tokens_field() {
		$origin = wp_parse_url( home_url( '/' ), PHP_URL_SCHEME ) . '://' . wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$port   = wp_parse_url( home_url( '/' ), PHP_URL_PORT );
		if ( $port ) {
			$origin .= ':' . $port;
		}

		printf(
			'<textarea name="%1$s" id="mmsar_webmcp_tokens" rows="4" class="large-text code" spellcheck="false" aria-describedby="mmsar-webmcp-token-help">%2$s</textarea>',
			esc_attr( MMSAR_WebMCP::TOKENS_OPTION ),
			esc_textarea( implode( "\n", MMSAR_WebMCP::tokens() ) )
		);

		$tokens = MMSAR_WebMCP::tokens();
		if ( ! empty( $tokens ) ) {
			echo '<ul style="margin:.5em 0;">';
			foreach ( $tokens as $index => $token ) {
				$check = MMSAR_WebMCP::check_token( $token, home_url( '/' ) );
				echo '<li>';
				/* translators: %d: token number, starting at 1 */
				echo '<strong>' . esc_html( sprintf( __( 'Token %d:', 'make-my-site-agent-ready' ), $index + 1 ) ) . '</strong> ';
				echo esc_html( MMSAR_WebMCP::state_message( $check ) );
				echo '</li>';
			}
			echo '</ul>';
		}

		echo '<div id="mmsar-webmcp-token-help" class="description"><p>';
		esc_html_e( 'One token per line. To get one:', 'make-my-site-agent-ready' );
		echo '</p><ol>';
		echo '<li>' . wp_kses(
			sprintf(
				/* translators: %s: link to Chrome's origin trials page */
				__( 'Open the WebMCP trial on %s and press Register. You sign in with a Google account.', 'make-my-site-agent-ready' ),
				'<a href="https://developer.chrome.com/origintrials/#/view_trial/4163014905550602241" target="_blank" rel="noopener">' . esc_html__( 'Chrome Origin Trials', 'make-my-site-agent-ready' ) . '</a>'
			),
			array(
				'a' => array(
					'href'   => array(),
					'target' => array(),
					'rel'    => array(),
				),
			)
		) . '</li>';
		echo '<li>' . esc_html__( 'For Web Origin, enter exactly this, with nothing after it:', 'make-my-site-agent-ready' ) . ' <code>' . esc_html( $origin ) . '</code></li>';
		echo '<li>' . esc_html__( 'Leave "Third-party matching" unticked: the token is printed by your own site. Tick "match all subdomains" only if you also want it on a subdomain, such as a staging copy.', 'make-my-site-agent-ready' ) . '</li>';
		echo '<li>' . esc_html__( 'Copy the token it gives you and paste it here. Microsoft Edge runs its own trial with its own token, which can go on a second line.', 'make-my-site-agent-ready' ) . '</li>';
		echo '</ol><p>';
		esc_html_e( 'A token works for every WebMCP tool on your site, not just this plugin\'s: a theme or another plugin that registers its own tools needs it too. It is printed in each page\'s head even while the switch above is off. Tokens expire with the trial, and each one is checked when you save: a token for another site, another trial, or past its date is not kept. Pages your cache already holds pick up a change when the cache next refreshes.', 'make-my-site-agent-ready' );
		echo '</p></div>';
	}

	/**
	 * The search-query logging switch.
	 *
	 * @return void
	 */
	public static function render_agent_log_queries_field() {
		echo '<label><input type="checkbox" name="' . esc_attr( MMSAR_MCP_Arguments::QUERY_OPTION ) . '" value="1" ' . checked( true, MMSAR_MCP_Arguments::queries_enabled(), false ) . '> ';
		esc_html_e( 'Store the words agents search for through the MCP server', 'make-my-site-agent-ready' );
		echo '</label>';
		echo '<p class="description">';
		esc_html_e( 'The log already records which MCP tool an agent called, and what it asked that tool for when the answer is something your site knows: a content type, a topic, the page it read. Those are stored only after they match something real on your site. A search query is different. It is free text, and an agent searching on someone\'s behalf may include that person\'s details, so it is not stored unless you tick this.', 'make-my-site-agent-ready' );
		echo '</p>';
		echo '<p class="description">';
		printf(
			/* translators: %d: maximum number of characters stored */
			esc_html__( 'When ticked, anything that looks like an email address or a phone number is replaced before storage, and each query is kept to %d characters. It is stored alongside the caller\'s address, like every other entry. Consider mentioning it in your privacy policy; suggested text is under Settings > Privacy.', 'make-my-site-agent-ready' ),
			(int) MMSAR_MCP_Arguments::MAX_QUERY
		);
		echo '</p>';
	}

	/**
	 * The six-month retention switch.
	 *
	 * @return void
	 */
	public static function render_agent_log_retain_field() {
		echo '<label><input type="checkbox" name="' . esc_attr( MMSAR_Agent_Log::RETAIN_OPTION ) . '" value="1" ' . checked( true, MMSAR_Agent_Log::retains_full(), false ) . '> ';
		esc_html_e( 'Store full IP addresses and full user-agents, including visitors\', for six months', 'make-my-site-agent-ready' );
		echo '</label>';
		echo '<p class="description">';
		esc_html_e( 'Normally a visitor\'s address is reduced to its network and a user-agent is cut short before storage. That protects people, and it also means a visit that is misread today can never be checked again. With this on, every entry keeps both for six months, so a bot recognised later, or a published address list that changes, can still be applied to them.', 'make-my-site-agent-ready' );
		echo '</p>';
		echo '<p class="description">';
		esc_html_e( 'After six months, the address on any entry that was not identified as a known crawler is reduced to its network, and every full user-agent is cleared. Switching this off stops new entries being kept this way and does not shorten the six months for entries already stored. A full IP address is personal data: say so in your privacy policy before switching this on. Suggested text is under Settings > Privacy. Site backups and CSV exports keep whatever they already hold.', 'make-my-site-agent-ready' );
		echo '</p>';
	}

	/**
	 * The Web Bot Auth switch (1.77.0).
	 *
	 * @return void
	 */
	public static function render_agent_log_wba_field() {
		echo '<label><input type="checkbox" name="' . esc_attr( MMSAR_Agent_Log_WBA::OPTION ) . '" value="1" ' . checked( true, MMSAR_Agent_Log_WBA::is_enabled(), false ) . '> ';
		esc_html_e( 'Check the signatures crawlers attach to their requests', 'make-my-site-agent-ready' );
		echo '</label>';
		echo '<p class="description">';
		esc_html_e( 'Some crawlers sign each request with a key they publish (Web Bot Auth). With this on, a signed request from a known operator is checked against that operator\'s published key, and a valid signature counts as proof of who sent it. The check runs in the background once an hour, never while a page is being served.', 'make-my-site-agent-ready' );
		echo '</p>';
		echo '<p class="description">';
		esc_html_e( 'Checking means this site downloads each operator\'s public key file, from a fixed list of operators built into the plugin. Nothing about your site or its visitors is sent. A signature that does not check out is never counted as spoofing on its own, and a valid one changes nothing about what a crawler is allowed to fetch.', 'make-my-site-agent-ready' );
		echo '</p>';
	}

	/**
	 * Sanitizes an on/off checkbox stored as '1' or ''.
	 *
	 * @param mixed $value Submitted value.
	 * @return string
	 */
	public static function sanitize_checkbox_flag( $value ) {
		return '1' === ( is_scalar( $value ) ? (string) $value : '' ) ? '1' : '';
	}

	/**
	 * The AI referrals switch.
	 *
	 * @return void
	 */
	public static function render_referrals_field() {
		echo '<label id="mmsar-referrals" style="scroll-margin-top:48px;"><input type="checkbox" name="' . esc_attr( MMSAR_Referrals::OPTION ) . '" value="1" ' . checked( '1', (string) get_option( MMSAR_Referrals::OPTION, '' ), false ) . '> ';
		esc_html_e( 'Count people who arrive from ChatGPT, Perplexity, Claude, Gemini, Copilot and other AI assistants', 'make-my-site-agent-ready' );
		echo '</label>';
		echo '<p class="description">';
		esc_html_e( 'Shows which assistants send people to your site, and which pages they land on, on the Agent Log screen. A visit is counted when the page it lands on was linked from an AI assistant, judged from the referring site or a utm_source tag. Only a daily count per assistant and page is kept: no address, no browser details, no cookie.', 'make-my-site-agent-ready' );
		echo '</p>';
		echo '<p class="description">';
		esc_html_e( 'This adds a small script to your pages, the only thing this plugin runs in a visitor\'s browser. It is needed because cached pages never reach WordPress, so a visit could not be counted otherwise. It stays silent unless the visitor came from an AI assistant, and then sends one request. The count is a floor: many assistant apps open links without saying where they came from. Off by default. Pages already cached pick the script up when the cache next refreshes.', 'make-my-site-agent-ready' );
		echo '</p>';
	}

	/**
	 * Sanitizes the referrals switch, and creates the table when it is first switched on.
	 *
	 * @param mixed $value Submitted value.
	 * @return string
	 */
	public static function sanitize_referrals( $value ) {
		$on = '1' === ( is_scalar( $value ) ? (string) $value : '' );
		if ( $on ) {
			MMSAR_Referrals::maybe_install();
		}
		return $on ? '1' : '';
	}

	/**
	 * Sanitizes the page-view mode, keeping the pre-1.25.0 checkbox value meaningful.
	 *
	 * @param mixed $value Submitted value.
	 * @return string
	 */
	public static function sanitize_page_view_mode( $value ) {
		$value = is_scalar( $value ) ? (string) $value : '';
		if ( 'all' === $value ) {
			return 'all';
		}
		// '1' is what the old checkbox stored, and it still means "recognized agents only".
		return ( 'agents' === $value || '1' === $value ) ? '1' : '';
	}

	/**
	 * Register settings.
	 *
	 * @return void
	 */
	public static function register_settings() {
		// Feature toggles.
		register_setting(
			'mmsar_settings_group',
			'mmsar_features',
			array(
				'sanitize_callback' => array( __CLASS__, 'sanitize_features' ),
			)
		);

		add_settings_section(
			'mmsar_features',
			__( 'Features', 'make-my-site-agent-ready' ),
			array( __CLASS__, 'render_features_section' ),
			'make-my-site-agent-ready',
			// Anchor wrapper so sections further down can point back at the toggle that controls
			// them — the negotiation section has no checkbox of its own and needs to say where it is.
			array(
				'before_section' => '<div id="mmsar-section-features">',
				'after_section'  => '</div>',
			)
		);

		add_settings_field(
			'mmsar_features_enabled',
			__( 'Enabled Features', 'make-my-site-agent-ready' ),
			array( __CLASS__, 'render_features_field' ),
			'make-my-site-agent-ready',
			'mmsar_features'
		);

		// Your endpoints: the editable list, stored as an option.
		register_setting(
			'mmsar_settings_group',
			MMSAR_Registry::OPTION,
			array(
				'sanitize_callback' => array( 'MMSAR_Registry', 'sanitize_rows' ),
				'default'           => array(),
			)
		);

		add_settings_section(
			'mmsar_endpoints',
			__( 'Your Endpoints', 'make-my-site-agent-ready' ),
			array( __CLASS__, 'render_endpoints_section' ),
			'make-my-site-agent-ready'
		);

		add_settings_field(
			'mmsar_endpoints_rows',
			__( 'Endpoints', 'make-my-site-agent-ready' ),
			array( __CLASS__, 'render_endpoints_field' ),
			'make-my-site-agent-ready',
			'mmsar_endpoints'
		);

		// Endpoints registered in code by another plugin or the theme. Read-only, and registered at
		// all only when there are some — add_settings_section prints its heading regardless of what
		// the callback does, so an empty section would leave a bare title on most sites.
		if ( self::get_code_registered_endpoints() ) {
			add_settings_section(
				'mmsar_code_endpoints',
				__( 'Added by Plugins', 'make-my-site-agent-ready' ),
				array( __CLASS__, 'render_code_endpoints_section' ),
				'make-my-site-agent-ready'
			);
		}

		// Main settings (option key kept as llmmd_settings for data continuity).
		register_setting(
			'mmsar_settings_group',
			'llmmd_settings',
			array(
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
			)
		);

		add_settings_section(
			'mmsar_main',
			__( 'Markdown Endpoints', 'make-my-site-agent-ready' ),
			'__return_false',
			'make-my-site-agent-ready',
			// Anchor wrapper so the "Markdown URLs (.md)" toggle above can jump straight here.
			array(
				'before_section' => '<div id="mmsar-section-markdown">',
				'after_section'  => '</div>',
			)
		);

		add_settings_field(
			'mmsar_post_types',
			__( 'Enabled Post Types', 'make-my-site-agent-ready' ),
			array( __CLASS__, 'render_post_types_field' ),
			'make-my-site-agent-ready',
			'mmsar_main'
		);

		add_settings_field(
			'mmsar_root_selector',
			__( 'Content Root Selector', 'make-my-site-agent-ready' ),
			array( __CLASS__, 'render_root_selector_field' ),
			'make-my-site-agent-ready',
			'mmsar_main'
		);

		add_settings_field(
			'mmsar_respect_noindex',
			__( 'Noindexed Content', 'make-my-site-agent-ready' ),
			array( __CLASS__, 'render_respect_noindex_field' ),
			'make-my-site-agent-ready',
			'mmsar_main'
		);

		add_settings_field(
			'mmsar_frontmatter_summary',
			__( 'Summary in Frontmatter', 'make-my-site-agent-ready' ),
			array( __CLASS__, 'render_frontmatter_summary_field' ),
			'make-my-site-agent-ready',
			'mmsar_main'
		);

		// Content negotiation. No settings of its own — the section exists to hold the self-check,
		// which is the part that makes the feature safe to offer at all.
		add_settings_section(
			'mmsar_negotiation',
			__( 'Markdown Content Negotiation', 'make-my-site-agent-ready' ),
			array( __CLASS__, 'render_negotiation_section' ),
			'make-my-site-agent-ready',
			array(
				'before_section' => '<div id="mmsar-section-negotiation">',
				'after_section'  => '</div>',
			)
		);

		add_settings_field(
			'mmsar_negotiation_check',
			__( 'Check this site', 'make-my-site-agent-ready' ),
			array( __CLASS__, 'render_negotiation_check_field' ),
			'make-my-site-agent-ready',
			'mmsar_negotiation'
		);

		// Link headers behind a page cache (1.72.0). No settings of its own: the section holds the
		// self-check and, when a cache drops the headers, the lines to add them at server level.
		add_settings_section(
			'mmsar_link_check',
			__( 'Link Headers and Page Caching', 'make-my-site-agent-ready' ),
			array( __CLASS__, 'render_link_check_section' ),
			'make-my-site-agent-ready',
			array(
				'before_section' => '<div id="mmsar-section-link-check">',
				'after_section'  => '</div>',
			)
		);

		add_settings_field(
			'mmsar_link_check',
			__( 'Check this site', 'make-my-site-agent-ready' ),
			array( __CLASS__, 'render_link_check_field' ),
			'make-my-site-agent-ready',
			'mmsar_link_check'
		);

		// robots.txt settings.
		register_setting(
			'mmsar_settings_group',
			'mmsar_robots_txt_extra',
			array(
				'sanitize_callback' => 'sanitize_textarea_field',
			)
		);

		register_setting(
			'mmsar_settings_group',
			'mmsar_decline_training',
			array(
				'sanitize_callback' => array( __CLASS__, 'sanitize_decline_training' ),
				'default'           => '',
			)
		);

		add_settings_section(
			'mmsar_robots_txt',
			__( 'robots.txt', 'make-my-site-agent-ready' ),
			array( __CLASS__, 'render_robots_txt_section' ),
			'make-my-site-agent-ready',
			// Anchor wrapper so the "robots.txt AI crawler rules" toggle above can jump straight here.
			array(
				'before_section' => '<div id="mmsar-section-robots">',
				'after_section'  => '</div>',
			)
		);

		// These two only make sense while the plugin is actually generating robots.txt. When it
		// isn't, the section shows the opt-out explanation on its own.
		if ( mmsar_feature_enabled( 'robots_txt' ) ) {
			add_settings_field(
				'mmsar_decline_training',
				__( 'AI training crawlers', 'make-my-site-agent-ready' ),
				array( __CLASS__, 'render_decline_training_field' ),
				'make-my-site-agent-ready',
				'mmsar_robots_txt'
			);

			add_settings_field(
				'mmsar_robots_txt_preview',
				__( 'Current Content', 'make-my-site-agent-ready' ),
				array( __CLASS__, 'render_robots_txt_preview_field' ),
				'make-my-site-agent-ready',
				'mmsar_robots_txt'
			);

			add_settings_field(
				'mmsar_robots_txt_extra',
				__( 'Additional Rules', 'make-my-site-agent-ready' ),
				array( __CLASS__, 'render_robots_txt_field' ),
				'make-my-site-agent-ready',
				'mmsar_robots_txt'
			);
		}

		// WebMCP: the origin-trial tokens, and what the bridge offers. Shown whether or not the bridge
		// is on, because a token serves any WebMCP tools on the site, not only this plugin's.
		register_setting(
			'mmsar_settings_group',
			MMSAR_WebMCP::TOKENS_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'MMSAR_WebMCP', 'sanitize_tokens' ),
				'default'           => array(),
			)
		);

		add_settings_section(
			'mmsar_webmcp',
			__( 'WebMCP', 'make-my-site-agent-ready' ),
			array( __CLASS__, 'render_webmcp_section' ),
			'make-my-site-agent-ready',
			array(
				'before_section' => '<div id="mmsar-section-webmcp" style="scroll-margin-top:48px;">',
				'after_section'  => '</div>',
			)
		);

		add_settings_field(
			'mmsar_webmcp_tokens',
			__( 'Origin-trial tokens', 'make-my-site-agent-ready' ),
			array( __CLASS__, 'render_webmcp_tokens_field' ),
			'make-my-site-agent-ready',
			'mmsar_webmcp'
		);

		// Agent log: the one sub-option, kept on its own because it is the only setting that makes
		// the plugin inspect ordinary page requests rather than just its own endpoints.
		register_setting(
			'mmsar_settings_group',
			'mmsar_agent_log_pages',
			array(
				'sanitize_callback' => array( __CLASS__, 'sanitize_page_view_mode' ),
				'default'           => '',
			)
		);

		register_setting(
			'mmsar_settings_group',
			MMSAR_MCP_Arguments::QUERY_OPTION,
			array(
				'sanitize_callback' => array( __CLASS__, 'sanitize_checkbox_flag' ),
				'default'           => '',
			)
		);

		register_setting(
			'mmsar_settings_group',
			MMSAR_Agent_Log::RETAIN_OPTION,
			array(
				'sanitize_callback' => array( __CLASS__, 'sanitize_checkbox_flag' ),
				'default'           => '',
			)
		);

		register_setting(
			'mmsar_settings_group',
			MMSAR_Agent_Log_WBA::OPTION,
			array(
				'sanitize_callback' => array( __CLASS__, 'sanitize_checkbox_flag' ),
				'default'           => '',
			)
		);

		register_setting(
			'mmsar_settings_group',
			MMSAR_Referrals::OPTION,
			array(
				'sanitize_callback' => array( __CLASS__, 'sanitize_referrals' ),
				'default'           => '',
			)
		);

		if ( mmsar_feature_enabled( 'agent_log' ) ) {
			add_settings_section(
				'mmsar_agent_log',
				__( 'Agent Request Log', 'make-my-site-agent-ready' ),
				array( __CLASS__, 'render_agent_log_section' ),
				'make-my-site-agent-ready'
			);

			add_settings_field(
				'mmsar_agent_log_pages',
				__( 'Also log normal page views', 'make-my-site-agent-ready' ),
				array( __CLASS__, 'render_agent_log_pages_field' ),
				'make-my-site-agent-ready',
				'mmsar_agent_log'
			);

			add_settings_field(
				MMSAR_Agent_Log::RETAIN_OPTION,
				__( 'Keep full addresses for six months', 'make-my-site-agent-ready' ),
				array( __CLASS__, 'render_agent_log_retain_field' ),
				'make-my-site-agent-ready',
				'mmsar_agent_log'
			);

			add_settings_field(
				MMSAR_Agent_Log_WBA::OPTION,
				__( 'Check Web Bot Auth signatures', 'make-my-site-agent-ready' ),
				array( __CLASS__, 'render_agent_log_wba_field' ),
				'make-my-site-agent-ready',
				'mmsar_agent_log'
			);

			add_settings_field(
				'mmsar_referrals',
				__( 'Count visitors sent by AI assistants', 'make-my-site-agent-ready' ),
				array( __CLASS__, 'render_referrals_field' ),
				'make-my-site-agent-ready',
				'mmsar_agent_log'
			);

			// Only meaningful while there is an MCP server to search.
			if ( mmsar_feature_enabled( 'mcp_server' ) ) {
				add_settings_field(
					'mmsar_agent_log_queries',
					__( 'Record what agents search for', 'make-my-site-agent-ready' ),
					array( __CLASS__, 'render_agent_log_queries_field' ),
					'make-my-site-agent-ready',
					'mmsar_agent_log'
				);
			}
		}

		// Content Signals settings.
		register_setting(
			'mmsar_settings_group',
			'mmsar_content_signals',
			array(
				'sanitize_callback' => array( __CLASS__, 'sanitize_content_signals' ),
				'default'           => array(
					'search'   => 'yes',
					'ai_input' => 'yes',
					'ai_train' => 'no',
				),
			)
		);

		add_settings_section(
			'mmsar_content_signals',
			__( 'Content Signals', 'make-my-site-agent-ready' ),
			array( __CLASS__, 'render_content_signals_section' ),
			'make-my-site-agent-ready'
		);

		add_settings_field(
			'mmsar_content_signals_values',
			__( 'AI Usage Preferences', 'make-my-site-agent-ready' ),
			array( __CLASS__, 'render_content_signals_field' ),
			'make-my-site-agent-ready',
			'mmsar_content_signals'
		);

		// TDM reservation (TDMRep) settings. The reservation value itself is derived from
		// mmsar_content_signals['ai_train'] (see mmsar_tdm_reservation_value()) rather than stored
		// separately, so the only thing to register here is the optional policy URL.
		register_setting(
			'mmsar_settings_group',
			'mmsar_tdm_policy_url',
			array(
				'sanitize_callback' => 'esc_url_raw',
				'default'           => '',
			)
		);

		add_settings_section(
			'mmsar_tdmrep',
			__( 'TDM Reservation (TDMRep)', 'make-my-site-agent-ready' ),
			array( __CLASS__, 'render_tdmrep_section' ),
			'make-my-site-agent-ready',
			array(
				'before_section' => '<div id="mmsar-section-tdmrep">',
				'after_section'  => '</div>',
			)
		);

		add_settings_field(
			'mmsar_tdm_policy_url',
			__( 'Policy URL', 'make-my-site-agent-ready' ),
			array( __CLASS__, 'render_tdmrep_field' ),
			'make-my-site-agent-ready',
			'mmsar_tdmrep'
		);

		// Structured data (JSON-LD) settings.
		register_setting(
			'mmsar_settings_group',
			'mmsar_structured_data',
			array(
				'sanitize_callback' => array( __CLASS__, 'sanitize_checkbox' ),
				'default'           => '',
			)
		);

		add_settings_section(
			'mmsar_structured_data',
			__( 'Structured Data', 'make-my-site-agent-ready' ),
			array( __CLASS__, 'render_structured_data_section' ),
			'make-my-site-agent-ready'
		);

		add_settings_field(
			'mmsar_structured_data_enabled',
			__( 'JSON-LD', 'make-my-site-agent-ready' ),
			array( __CLASS__, 'render_structured_data_field' ),
			'make-my-site-agent-ready',
			'mmsar_structured_data'
		);

		// Who answers Search for Agents (1.76.0).
		register_setting(
			'mmsar_settings_group',
			MMSAR_Agent_Search::PROVIDER_OPTION,
			array(
				'sanitize_callback' => array( 'MMSAR_Agent_Search', 'sanitize_provider' ),
				'default'           => 'auto',
			)
		);

		// security.txt settings.
		register_setting(
			'mmsar_settings_group',
			'mmsar_security_txt_contact',
			array(
				'sanitize_callback' => 'sanitize_text_field',
			)
		);

		register_setting(
			'mmsar_settings_group',
			'mmsar_security_txt',
			array(
				'sanitize_callback' => 'sanitize_textarea_field',
			)
		);

		add_settings_section(
			'mmsar_security_txt',
			__( 'security.txt', 'make-my-site-agent-ready' ),
			array( __CLASS__, 'render_security_txt_section' ),
			'make-my-site-agent-ready',
			// Anchor wrapper so the "security.txt" toggle above can jump straight here.
			array(
				'before_section' => '<div id="mmsar-section-security">',
				'after_section'  => '</div>',
			)
		);

		add_settings_field(
			'mmsar_security_txt_contact',
			__( 'Security Contact', 'make-my-site-agent-ready' ),
			array( __CLASS__, 'render_security_txt_contact_field' ),
			'make-my-site-agent-ready',
			'mmsar_security_txt'
		);

		add_settings_field(
			'mmsar_security_txt_content',
			__( 'Full Content (advanced)', 'make-my-site-agent-ready' ),
			array( __CLASS__, 'render_security_txt_field' ),
			'make-my-site-agent-ready',
			'mmsar_security_txt'
		);
	}

	/**
	 * Sanitize settings.
	 *
	 * @param mixed $input Input.
	 * @return mixed Result.
	 */
	public static function sanitize_settings( $input ) {
		$sanitized = array();

		if ( isset( $input['post_types'] ) && is_array( $input['post_types'] ) ) {
			$sanitized['post_types'] = array_map( 'sanitize_key', $input['post_types'] );
		} else {
			$sanitized['post_types'] = array();
		}

		if ( isset( $input['root_selector'] ) ) {
			$sanitized['root_selector'] = mb_substr( sanitize_text_field( $input['root_selector'] ), 0, 500 );
		} else {
			$sanitized['root_selector'] = '';
		}

		// Written as '1'/'0' rather than left absent, because absent means "on" (see
		// mmsar_frontmatter_includes()) and an unticked box has to be able to say off. An unticked
		// box sends nothing, so absence only means "off" when the form marker says these boxes were
		// on the page. Any other write (code, a future ability) that leaves the keys out keeps what
		// was stored, instead of silently switching both summaries off for the whole site.
		$from_form = ! empty( $input['frontmatter_form'] );
		$current   = get_option( 'llmmd_settings', array() );
		foreach ( array( 'excerpt', 'description' ) as $field ) {
			$key = 'frontmatter_' . $field;
			if ( $from_form || isset( $input[ $key ] ) ) {
				$sanitized[ $key ] = empty( $input[ $key ] ) ? '0' : '1';
			} elseif ( is_array( $current ) && isset( $current[ $key ] ) ) {
				$sanitized[ $key ] = '0' === (string) $current[ $key ] ? '0' : '1';
			}
		}
		self::frontmatter_summary_notices( $sanitized );

		// Same absent-means-on rule as the summary boxes, with its own form marker.
		$key = MMSAR_Noindex::SETTING;
		if ( ! empty( $input['noindex_form'] ) || isset( $input[ $key ] ) ) {
			$sanitized[ $key ] = empty( $input[ $key ] ) ? '0' : '1';
		} elseif ( is_array( $current ) && isset( $current[ $key ] ) ) {
			$sanitized[ $key ] = '0' === (string) $current[ $key ] ? '0' : '1';
		}

		// The robots.txt Schemamap lines (1.60.0), same rule, its own marker. The marker is only in
		// the form while NLWeb is on, so switching NLWeb off keeps the stored choice.
		$key = MMSAR_NLWeb::ROBOTS_SETTING;
		if ( ! empty( $input['schemamap_robots_form'] ) || isset( $input[ $key ] ) ) {
			$sanitized[ $key ] = empty( $input[ $key ] ) ? '0' : '1';
		} elseif ( is_array( $current ) && isset( $current[ $key ] ) ) {
			$sanitized[ $key ] = '0' === (string) $current[ $key ] ? '0' : '1';
		}

		mmsar_flush_generated_documents();

		return $sanitized;
	}

	/**
	 * Save notices for the frontmatter summary settings.
	 *
	 * Stored markdown is only rebuilt on a post save or Regenerate All, so a change here does
	 * nothing visible until then; the notice says so rather than regenerating every post inside the
	 * settings request, which is not the pattern here (the Content Root Selector works the same way)
	 * and could time out on a large site. A second notice warns when the change leaves the markdown
	 * with no summary line at all.
	 *
	 * @param array $sanitized The settings about to be saved.
	 * @return void
	 */
	private static function frontmatter_summary_notices( $sanitized ) {
		// WordPress runs the sanitize callback twice when an option is first created, so skip a
		// notice that is already queued rather than print it twice.
		$queued = wp_list_pluck( get_settings_errors( 'llmmd_settings' ), 'code' );

		$new = array();
		foreach ( array( 'excerpt', 'description' ) as $field ) {
			$key           = 'frontmatter_' . $field;
			$new[ $field ] = isset( $sanitized[ $key ] ) ? '1' === $sanitized[ $key ] : mmsar_frontmatter_includes( $field );
		}

		// A change to either switch is recorded by MMSAR_Regenerate_Notice (update_option_llmmd_settings),
		// whose notice stays up with a Regenerate now button until the files are rebuilt (1.76.0). It
		// replaced the one-shot message this function used to queue.

		$has_summary = $new['excerpt'] || ( $new['description'] && mmsar_has_description_source() );
		if ( ! $has_summary && ! in_array( 'mmsar_frontmatter_no_summary', $queued, true ) ) {
			$message = $new['description']
				? __( 'With these settings your markdown files will have no summary line. The excerpt is off, and no meta description is available: this site has no Yoast SEO, and nothing supplies one through the mmsar_frontmatter_description filter. Agents still get the full text. To keep a summary, turn the excerpt back on.', 'make-my-site-agent-ready' )
				: __( 'With the excerpt and the meta description both off, your markdown files will have no summary line. Agents still get the full text. To keep a summary, turn one of them back on.', 'make-my-site-agent-ready' );
			add_settings_error( 'llmmd_settings', 'mmsar_frontmatter_no_summary', $message, 'warning' );
		}
	}

	/**
	 * Render post types field.
	 *
	 * @return void
	 */
	public static function render_post_types_field() {
		$settings   = get_option( 'llmmd_settings', array() );
		$enabled    = isset( $settings['post_types'] ) ? $settings['post_types'] : array( 'post', 'page' );
		$post_types = get_post_types( array( 'public' => true ), 'objects' );

		foreach ( $post_types as $pt ) {
			if ( 'attachment' === $pt->name ) {
				continue;
			}
			$checked = in_array( $pt->name, $enabled, true ) ? 'checked' : '';
			echo '<label style="display:block;margin-bottom:6px;">';
			echo '<input type="checkbox" name="llmmd_settings[post_types][]" value="' . esc_attr( $pt->name ) . '" ' . esc_attr( $checked ) . '> ';
			echo esc_html( $pt->labels->name ) . ' <code>' . esc_html( $pt->name ) . '</code>';
			echo '</label>';
		}
	}

	/**
	 * Render root selector field.
	 *
	 * @return void
	 */
	public static function render_root_selector_field() {
		$settings = get_option( 'llmmd_settings', array() );
		$value    = isset( $settings['root_selector'] ) ? $settings['root_selector'] : '';
		echo '<input type="text" name="llmmd_settings[root_selector]" value="' . esc_attr( $value ) . '" class="regular-text" placeholder="main, article, .entry-content">';
		echo '<p class="description">' . esc_html__( 'CSS selector(s) to extract content from. Leave empty to use the full post content. Comma-separated for multiple selectors.', 'make-my-site-agent-ready' ) . '</p>';
	}

	/**
	 * Render the noindex checkbox.
	 *
	 * @return void
	 */
	public static function render_respect_noindex_field() {
		echo '<label>';
		echo '<input type="checkbox" name="llmmd_settings[' . esc_attr( MMSAR_Noindex::SETTING ) . ']" value="1" ' . checked( MMSAR_Noindex::enabled(), true, false ) . '> ';
		echo esc_html__( 'Leave pages marked noindex out of the lists agents read', 'make-my-site-agent-ready' );
		echo '</label>';
		echo '<input type="hidden" name="llmmd_settings[noindex_form]" value="1">';
		echo '<p class="description">' . esc_html__( 'A page your SEO plugin marks noindex is left out of llms.txt, llms-full.txt, the OKF bundle, MCP search and list, and NLWeb. Its own .md address keeps working, like the page itself. Read from Yoast SEO and Rank Math; other plugins can use the mmsar_post_is_noindex filter.', 'make-my-site-agent-ready' ) . '</p>';
		if ( ! defined( 'WPSEO_VERSION' ) && ! defined( 'RANK_MATH_VERSION' ) && ! has_filter( 'mmsar_post_is_noindex' ) ) {
			echo '<p class="description"><strong>' . esc_html__( 'Neither Yoast SEO nor Rank Math is active, so no page is currently treated as noindex.', 'make-my-site-agent-ready' ) . '</strong></p>';
		}
	}

	/**
	 * Render the frontmatter summary checkboxes.
	 *
	 * @return void
	 */
	public static function render_frontmatter_summary_field() {
		$fields = array(
			'excerpt'     => __( 'Include the excerpt', 'make-my-site-agent-ready' ),
			'description' => __( 'Include the meta description', 'make-my-site-agent-ready' ),
		);
		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Summary in Frontmatter', 'make-my-site-agent-ready' ) . '</legend>';
		foreach ( $fields as $field => $label ) {
			echo '<label style="display:block;margin-bottom:6px;">';
			echo '<input type="checkbox" name="llmmd_settings[frontmatter_' . esc_attr( $field ) . ']" value="1" ' . checked( mmsar_frontmatter_includes( $field ), true, false ) . '> ';
			echo esc_html( $label ) . ' <code>' . esc_html( $field ) . ':</code>';
			echo '</label>';
		}
		// Tells the sanitizer these boxes were on the page, so an unticked (absent) box means off.
		echo '<input type="hidden" name="llmmd_settings[frontmatter_form]" value="1">';
		echo '</fieldset>';

		echo '<p class="description">' . esc_html__( 'Each markdown file opens with a short block of details about the post. The excerpt is the post\'s hand-written excerpt, or else its opening words, so it repeats text the file already contains. The meta description is the summary written for search results, read from Yoast SEO or supplied through the mmsar_frontmatter_description filter.', 'make-my-site-agent-ready' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'If you write meta descriptions in an SEO plugin, you may want to turn off the excerpt. If you don\'t, keep the excerpt on: with neither one, a markdown file has no summary.', 'make-my-site-agent-ready' ) . '</p>';
		if ( ! mmsar_has_description_source() ) {
			echo '<p class="description"><strong>' . esc_html__( 'No meta description source was found on this site, so the description line is currently never written.', 'make-my-site-agent-ready' ) . '</strong></p>';
		}
		echo '<p class="description">' . esc_html__( 'Changes apply to existing markdown after Regenerate All, at the bottom of this page.', 'make-my-site-agent-ready' ) . '</p>';
	}

	/**
	 * The decline-training checkbox.
	 *
	 * @return void
	 */
	public static function render_decline_training_field() {
		echo '<label id="mmsar-decline-training" style="scroll-margin-top:48px;"><input type="checkbox" name="mmsar_decline_training" value="1" ' . checked( mmsar_declines_training(), true, false ) . '> ';
		esc_html_e( 'Decline AI training crawlers', 'make-my-site-agent-ready' );
		echo '</label>';
		echo '<p class="description">';
		esc_html_e( 'Content Signals below ask crawlers not to use your content for training, but a crawler can read the request and fetch everything anyway. This makes it a rule: each crawler that collects for model training gets Disallow: / in robots.txt, and nothing this plugin adds reopens any part of the site to it. Crawlers that search or answer questions are not affected, so you stay visible in ChatGPT search, Claude, Perplexity and similar.', 'make-my-site-agent-ready' );
		echo '</p>';
		echo '<p class="description">';
		printf(
			/* translators: %s: comma-separated list of crawler names */
			esc_html__( 'Declined: %s.', 'make-my-site-agent-ready' ),
			'<code>' . esc_html( implode( ', ', mmsar_training_crawler_tokens() ) ) . '</code>'
		);
		echo ' ';
		esc_html_e( 'Google-Extended is left alone, because Google uses it to control live answers in Gemini as well as training. robots.txt is a convention crawlers choose to follow; the Agent Log shows whether they do. Off by default.', 'make-my-site-agent-ready' );
		echo '</p>';
		$signals = get_option( 'mmsar_content_signals', array() );
		if ( mmsar_declines_training() && is_array( $signals ) && isset( $signals['ai_train'] ) && 'yes' === $signals['ai_train'] ) {
			echo '<p class="description"><strong>' . esc_html__( 'Your Content Signal below still says training is allowed. You may want to set AI Train to No so the two agree.', 'make-my-site-agent-ready' ) . '</strong></p>';
		}
	}

	/**
	 * Sanitizes the decline-training switch, recording when it was switched on.
	 *
	 * The date lets the Agent Log tell apart training reads from before the decline from reads
	 * that ignored it.
	 *
	 * @param mixed $value Submitted value.
	 * @return string
	 */
	public static function sanitize_decline_training( $value ) {
		$on = '1' === ( is_scalar( $value ) ? (string) $value : '' );
		if ( $on && ! mmsar_declines_training() ) {
			update_option( 'mmsar_decline_training_since', time(), false );
		} elseif ( ! $on ) {
			delete_option( 'mmsar_decline_training_since' );
		}
		return $on ? '1' : '';
	}

	/**
	 * Sanitize content signals.
	 *
	 * @param mixed $input Input.
	 * @return mixed Result.
	 */
	public static function sanitize_content_signals( $input ) {
		$valid = array( 'yes', 'no' );
		// ai_train defaults to 'no' to match the registered default and mmsar_content_signal_line() —
		// falling back to 'yes' for a missing/invalid value would silently opt content into training.
		$defaults = array(
			'search'   => 'yes',
			'ai_input' => 'yes',
			'ai_train' => 'no',
		);
		$out      = array();
		foreach ( array( 'search', 'ai_input', 'ai_train' ) as $key ) {
			$val         = isset( $input[ $key ] ) ? sanitize_key( $input[ $key ] ) : $defaults[ $key ];
			$out[ $key ] = in_array( $val, $valid, true ) ? $val : $defaults[ $key ];
		}
		return $out;
	}

	/**
	 * Render content signals section.
	 *
	 * @return void
	 */
	public static function render_content_signals_section() {
		if ( ! mmsar_feature_enabled( 'robots_txt' ) ) {
			echo '<p class="description"><em>';
			esc_html_e( 'Content Signals are published as a directive inside robots.txt, which is switched off in Features above. These settings are saved but have no effect until robots.txt handling is switched back on.', 'make-my-site-agent-ready' );
			echo '</em></p>';
			return;
		}
		echo '<p>';
		esc_html_e( 'Content Signals (Content-Signal directives in robots.txt) declare how AI crawlers may use this content: for search indexing, for live retrieval when answering a query, and/or for training a model. This is an emerging, not-yet-ratified proposal — most crawlers do not honor it yet, but validators like isitagentready.com already check for it.', 'make-my-site-agent-ready' );
		echo '</p>';
	}

	/**
	 * Render content signals field.
	 *
	 * @return void
	 */
	public static function render_content_signals_field() {
		$settings = get_option(
			'mmsar_content_signals',
			array(
				'search'   => 'yes',
				'ai_input' => 'yes',
				'ai_train' => 'no',
			)
		);

		$fields = array(
			'search'   => array(
				__( 'Search', 'make-my-site-agent-ready' ),
				__( 'Allow this content to be indexed by search engines.', 'make-my-site-agent-ready' ),
			),
			'ai_input' => array(
				__( 'AI Input', 'make-my-site-agent-ready' ),
				__( 'Allow this content to be fetched as live input to an AI system (e.g. an assistant answering a question by reading this page).', 'make-my-site-agent-ready' ),
			),
			'ai_train' => array(
				__( 'AI Train', 'make-my-site-agent-ready' ),
				__( 'Allow this content to be included in a model training corpus. When this is No, robots.txt also gets the shared AI training group (User-agent: __usage_ai-training, Disallow: /), which Microsoft, OpenAI and Anthropic have said they will read, plus a group allowing Google-Extended. Google can\'t yet separate training from the live Gemini answers that AI Input says yes to, so Google keeps training on this site. If your own robots.txt rules below name Google-Extended, the plugin leaves that group out and yours applies.', 'make-my-site-agent-ready' ),
			),
		);

		foreach ( $fields as $key => $labels ) {
			list( $label, $description ) = $labels;
			$value                       = isset( $settings[ $key ] ) ? $settings[ $key ] : 'yes';
			echo '<p style="margin-bottom:14px;">';
			echo '<label style="display:block;font-weight:600;margin-bottom:4px;">' . esc_html( $label ) . '</label>';
			echo '<select name="mmsar_content_signals[' . esc_attr( $key ) . ']">';
			echo '<option value="yes"' . selected( $value, 'yes', false ) . '>' . esc_html__( 'Yes', 'make-my-site-agent-ready' ) . '</option>';
			echo '<option value="no"' . selected( $value, 'no', false ) . '>' . esc_html__( 'No', 'make-my-site-agent-ready' ) . '</option>';
			echo '</select>';
			echo '<p class="description">' . esc_html( $description ) . '</p>';
			echo '</p>';
		}
	}

	/**
	 * Render TDMRep section.
	 *
	 * @return void
	 */
	public static function render_tdmrep_section() {
		if ( ! mmsar_feature_enabled( 'tdmrep' ) ) {
			echo '<p class="description"><em>';
			esc_html_e( 'TDM Reservation is switched off in Features above. This setting is saved but has no effect until it is switched back on.', 'make-my-site-agent-ready' );
			echo '</em></p>';
			return;
		}
		$reserved = ( '1' === mmsar_tdm_reservation_value() );
		echo '<p>';
		esc_html_e( 'TDMRep is a W3C convention for declaring, in a machine-readable HTTP header, whether you reserve the right to object to text and data mining of this content. Under the EU\'s Copyright in the Digital Single Market Directive (Article 4), mining is permitted by default unless that reservation is expressed this way — an unstated preference is not a reservation in the eyes of that law. It is a legal notice, not a technical block: it stops no request and blocks no crawler.', 'make-my-site-agent-ready' );
		echo '</p>';
		echo '<p>';
		printf(
			/* translators: 1: tdm-reservation, 2: 1 (reserved) or 0 (not reserved), 3: the AI Train label */
			esc_html__( 'Currently sending %1$s: %2$s — because %3$s is set to %4$s in Content Signals above.', 'make-my-site-agent-ready' ),
			'<code>tdm-reservation</code>',
			$reserved ? '<code>1</code> (' . esc_html__( 'reserved', 'make-my-site-agent-ready' ) . ')' : '<code>0</code> (' . esc_html__( 'not reserved', 'make-my-site-agent-ready' ) . ')',
			esc_html__( 'AI Train', 'make-my-site-agent-ready' ),
			$reserved ? esc_html__( 'No', 'make-my-site-agent-ready' ) : esc_html__( 'Yes', 'make-my-site-agent-ready' )
		);
		echo '</p>';
	}

	/**
	 * Render TDMRep policy URL field.
	 *
	 * @return void
	 */
	public static function render_tdmrep_field() {
		$value = get_option( 'mmsar_tdm_policy_url', '' );
		echo '<input type="url" name="mmsar_tdm_policy_url" value="' . esc_attr( $value ) . '" class="regular-text" placeholder="https://example.com/tdm-policy">';
		echo '<p class="description">' . esc_html__( 'Where a would-be licensee should go to ask permission or read your licensing terms. Only sent (as a tdm-policy header) when the reservation above is "reserved" — leave empty if you have nothing to point to yet.', 'make-my-site-agent-ready' ) . '</p>';
	}

	/**
	 * Sanitize checkbox.
	 *
	 * @param mixed $input Input.
	 * @return mixed Result.
	 */
	public static function sanitize_checkbox( $input ) {
		return ( '1' === $input ) ? '1' : '';
	}

	/**
	 * Render structured data section.
	 *
	 * @return void
	 */
	public static function render_structured_data_section() {
		if ( ! mmsar_feature_enabled( 'markdown' ) ) {
			echo '<p class="description"><em>';
			esc_html_e( 'This structured data exists only to point agents at the .md version of a page, and Markdown URLs are switched off in Features above, so it has nothing to advertise. Switch Markdown URLs back on to use it.', 'make-my-site-agent-ready' );
			echo '</em></p>';
			return;
		}
		echo '<p>';
		printf(
			/* translators: %s: link to validator.schema.org */
			esc_html__( 'Adds a pointer to the .md alternate (Article/WebPage type, dates, and a markdown link) to each enabled post/page. Off by default. If Yoast SEO is active and produces structured data for the page, the pointer merges directly into Yoast\'s own schema — no duplicate block. Otherwise (no Yoast, or Yoast doesn\'t cover this page type), a standalone JSON-LD block is added instead; if a different SEO plugin like RankMath is active, you may not need both. Validate the output at %s before relying on it.', 'make-my-site-agent-ready' ),
			'<a href="https://validator.schema.org/" target="_blank">validator.schema.org</a>'
		);
		echo '</p>';
	}

	/**
	 * Render structured data field.
	 *
	 * @return void
	 */
	public static function render_structured_data_field() {
		$checked = ( '1' === get_option( 'mmsar_structured_data', '' ) ) ? 'checked' : '';
		echo '<label>';
		echo '<input type="checkbox" name="mmsar_structured_data" value="1" ' . esc_attr( $checked ) . '> ';
		esc_html_e( 'Add JSON-LD structured data pointing agents at the markdown alternate.', 'make-my-site-agent-ready' );
		echo '</label>';
	}

	/**
	 * Render robots txt section.
	 *
	 * @return void
	 */
	public static function render_robots_txt_section() {
		$url = home_url( '/robots.txt' );

		if ( ! mmsar_feature_enabled( 'robots_txt' ) ) {
			echo '<div class="notice notice-warning inline" style="margin:0 0 12px;"><p><strong>';
			esc_html_e( 'robots.txt handling is switched off.', 'make-my-site-agent-ready' );
			echo '</strong></p><p>';
			esc_html_e( 'This plugin is not touching your robots.txt at all — whatever served it before (a static file, your SEO plugin, or WordPress itself) is serving it unchanged. Because of that, your site is not publishing:', 'make-my-site-agent-ready' );
			echo '</p><ul style="list-style:disc;margin-left:22px;">';
			echo '<li>' . esc_html__( 'Explicit Allow rules for AI crawlers (GPTBot, ClaudeBot, Anthropic-AI, GoogleOther, PerplexityBot, FacebookBot, Amazonbot, CCBot, LinkupBot). Without them, these crawlers fall back to your general rules, which may be more restrictive than you intend.', 'make-my-site-agent-ready' ) . '</li>';
			echo '<li>' . esc_html__( 'The Content-Signal directive declaring how AI systems may use your content. The Content Signals settings below have no effect while this is off, because those directives are written into robots.txt.', 'make-my-site-agent-ready' ) . '</li>';
			echo '<li>' . esc_html__( 'A Sitemap directive, if nothing else on your site already adds one.', 'make-my-site-agent-ready' ) . '</li>';
			echo '<li>' . esc_html__( 'An Llms-txt directive pointing at your llms.txt, for agents that read robots.txt first.', 'make-my-site-agent-ready' ) . '</li>';
			echo '</ul><p>';
			esc_html_e( 'If you manage AI crawler rules yourself, that is fine — nothing is broken. Add the rules to your own robots.txt, or switch this feature back on in Features above.', 'make-my-site-agent-ready' );
			echo '</p></div>';
			return;
		}

		echo '<p>';
		printf(
			/* translators: %s: robots.txt URL */
			esc_html__( 'This plugin appends explicit Allow rules for AI crawlers (GPTBot, ClaudeBot, etc.), a Content-Signal directive, a Sitemap directive, and an Llms-txt directive to %s.', 'make-my-site-agent-ready' ),
			'<a href="' . esc_url( $url ) . '" target="_blank"><code>robots.txt</code></a>'
		);
		echo '</p>';
		echo '<p>';
		esc_html_e( 'The Llms-txt directive points agents at your llms.txt from the first file most of them fetch. It is not a ratified standard — the llms.txt proposal says nothing about robots.txt — but parsers ignore directives they do not recognize, so it cannot affect crawling, and agent-readiness checkers do look for it. It is skipped if llms.txt is switched off in Features above, or if the finished robots.txt already mentions llms.txt (so a line you added by hand below is left alone rather than duplicated).', 'make-my-site-agent-ready' );
		echo '</p>';
		echo '<p>';
		esc_html_e( 'It appends rather than replaces, so it works alongside any robots.txt that WordPress generates on the fly — including one produced by an SEO plugin such as Yoast, Rank Math or All in One SEO. Their rules stay exactly as they are, and the AI crawler rules are added underneath.', 'make-my-site-agent-ready' );
		echo '</p>';
		echo '<p>';
		esc_html_e( 'If any rule in the finished robots.txt disallows a path one of your published endpoints lives on — several SEO plugins disallow /wp-json/ by default — an Allow line for that individual endpoint is added above the rule blocking it, in the same user-agent group. Crawlers apply the more specific rule, so the endpoint you advertise in the api-catalog, llms.txt and Agent Skills index stays reachable while the rest of that path stays disallowed. Endpoints nothing blocks are left alone.', 'make-my-site-agent-ready' );
		echo '</p>';
		echo '<p>';
		esc_html_e( 'It also tries to route /robots.txt through WordPress so these rules still apply on sites that have a physical robots.txt file in the site root. Whether that succeeds depends on your server: it works on Apache, but nginx and most CDNs serve an existing file directly without ever asking WordPress, so the physical file keeps winning. If you maintain that file deliberately, switch this feature off in Features above and the plugin will stop trying.', 'make-my-site-agent-ready' );
		echo '</p>';
	}

	/**
	 * Render robots txt preview field.
	 *
	 * @return void
	 */
	public static function render_robots_txt_preview_field() {
		$public  = (int) get_option( 'blog_public' );
		$content = "User-agent: *\n";
		if ( ! $public ) {
			$content .= "Disallow: /\n";
		} else {
			$content .= "Disallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n";
		}
		// Core's own filter, invoked on purpose. The preview is only truthful if it runs the exact
		// chain that builds the served robots.txt — every SEO plugin hooks this one, and a prefixed
		// hook of our own would preview nothing but our own contribution.
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Intentional: reproducing core's robots.txt filter chain for the preview.
		$content = apply_filters( 'robots_txt', $content, $public );
		echo '<textarea readonly rows="18" class="large-text code" style="background:#f6f7f7;color:#3c434a;">' . esc_textarea( $content ) . '</textarea>';
		echo '<p class="description">' . esc_html__( 'Read-only preview of the robots.txt output. Some plugins only modify robots.txt on front-end requests, so the served file can differ slightly from this preview — open /robots.txt above to see the real thing.', 'make-my-site-agent-ready' ) . '</p>';
	}

	/**
	 * Render robots txt field.
	 *
	 * @return void
	 */
	public static function render_robots_txt_field() {
		$value = get_option( 'mmsar_robots_txt_extra', '' );
		echo '<textarea name="mmsar_robots_txt_extra" rows="5" class="large-text code" placeholder="# e.g. User-agent: Bingbot&#10;# Allow: /">' . esc_textarea( $value ) . '</textarea>';
		echo '<p class="description">' . esc_html__( 'Optional extra directives appended to robots.txt. Leave empty if you only need the default AI crawler rules.', 'make-my-site-agent-ready' ) . '</p>';
	}

	/**
	 * Render security txt section.
	 *
	 * @return void
	 */
	public static function render_security_txt_section() {
		if ( ! mmsar_feature_enabled( 'security_txt' ) ) {
			echo '<p class="description"><em>';
			esc_html_e( 'security.txt is switched off in Features above, so nothing is served at /.well-known/security.txt. These settings are saved but inactive.', 'make-my-site-agent-ready' );
			echo '</em></p>';
			return;
		}
		$url = home_url( '/.well-known/security.txt' );
		echo '<p>';
		printf(
			/* translators: %s: security.txt URL */
			esc_html__( 'Serves a security contact file at %s per RFC 9116. This is where a security researcher looks first when they find a vulnerability on your site and want to report it responsibly.', 'make-my-site-agent-ready' ),
			'<a href="' . esc_url( $url ) . '" target="_blank"><code>/.well-known/security.txt</code></a>'
		);
		echo '</p>';
	}

	/**
	 * Render security txt contact field.
	 *
	 * @return void
	 */
	public static function render_security_txt_contact_field() {
		$value = get_option( 'mmsar_security_txt_contact', '' );
		echo '<input type="text" name="mmsar_security_txt_contact" value="' . esc_attr( $value ) . '" class="regular-text" placeholder="/contact">';
		echo '<p class="description">';
		esc_html_e( 'Where should someone report a security issue? Usually your contact page. Paste the full URL of that page, or just the path.', 'make-my-site-agent-ready' );
		echo '</p>';
		echo '<p class="description">';
		printf(
			/* translators: 1: full URL example, 2: path example, 3: email example */
			esc_html__( 'All of these work: %1$s, %2$s, or an email address like %3$s.', 'make-my-site-agent-ready' ),
			'<code>' . esc_html( home_url( '/contact' ) ) . '</code>',
			'<code>/contact</code>',
			'<code>security@example.com</code>'
		);
		echo '</p>';

		$resolved = MMSAR_Endpoints::normalize_contact( $value );
		if ( '' === $resolved ) {
			echo '<p class="description"><strong>';
			printf(
				/* translators: %s: site admin email address */
				esc_html__( 'Nothing set, so the file currently falls back to your admin email (%s). Setting a contact page is usually better.', 'make-my-site-agent-ready' ),
				'<code>' . esc_html( get_option( 'admin_email' ) ) . '</code>'
			);
			echo '</strong></p>';
		} else {
			echo '<p class="description">';
			printf(
				/* translators: %s: the resolved Contact line that will be published */
				esc_html__( 'Will publish: %s', 'make-my-site-agent-ready' ),
				'<code>Contact: ' . esc_html( $resolved ) . '</code>'
			);
			echo '</p>';
		}
	}

	/**
	 * Render security txt field.
	 *
	 * @return void
	 */
	public static function render_security_txt_field() {
		$value       = get_option( 'mmsar_security_txt', '' );
		$placeholder = MMSAR_Endpoints::default_security_txt();
		echo '<textarea name="mmsar_security_txt" rows="6" class="large-text code" placeholder="' . esc_attr( $placeholder ) . '">' . esc_textarea( $value ) . '</textarea>';
		echo '<p class="description">' . esc_html__( 'Optional. Leave this empty unless you need extra fields such as Encryption, Acknowledgments or Policy — the Security Contact above is enough for most sites. Anything entered here replaces the generated file entirely, including the Contact line, so it must contain both Contact and Expires.', 'make-my-site-agent-ready' ) . '</p>';
	}

	/**
	 * Intro copy for the content negotiation section.
	 *
	 * @return void
	 */
	public static function render_negotiation_section() {
		echo '<p>';
		esc_html_e( 'When an AI client fetches one of your pages it usually asks for markdown in the same request, using the Accept header, rather than looking for a separate .md address. Switching this on answers that request with your markdown instead of the HTML page. It is what the Accept and Vary headers exist for, and on most sites it simply works.', 'make-my-site-agent-ready' );
		echo '</p>';
		echo '<p>';
		esc_html_e( 'The risk is not in your site, it is in whatever caches it. A CDN that stores the markdown response without noticing it was asked for specifically will hand that copy to the next person who opens the page in a browser, who gets a file download instead of your site. This plugin asks caches not to store it, but cannot make them listen, and at least one host has been seen rewriting that instruction on the way out. So rather than promise, it measures.', 'make-my-site-agent-ready' );
		echo '</p>';
	}

	/**
	 * The self-check: what the last run found, and a button to run it again.
	 *
	 * @return void
	 */
	public static function render_negotiation_check_field() {
		$result = MMSAR_Negotiation_Check::get_result();

		if ( ! mmsar_feature_enabled( 'markdown' ) ) {
			echo '<p class="description">';
			esc_html_e( 'Markdown URLs are switched off, so there is no markdown for this to serve. Turn that on first.', 'make-my-site-agent-ready' );
			echo '</p>';
			return;
		}

		echo '<p class="description">';
		esc_html_e( 'Asks this site for one of its own pages twice — once the way an AI client asks, then the same URL the way a browser asks — and reports which version came back each time. If the browser-style request is answered with markdown, a cache is serving the wrong copy to your readers and negotiation is switched back off automatically. A throwaway URL is used, so the check can never leave a markdown copy of a real page sitting in a cache.', 'make-my-site-agent-ready' );
		echo '</p>';

		if ( $result ) {
			$notices                 = array(
				'pass'     => array( 'notice-success', __( 'Working', 'make-my-site-agent-ready' ) ),
				'warn'     => array( 'notice-warning', __( 'Working, with one protection missing', 'make-my-site-agent-ready' ) ),
				'foreign'  => array( 'notice-warning', __( 'Something else is answering — not this plugin', 'make-my-site-agent-ready' ) ),
				'fail'     => array( 'notice-error', __( 'Not safe on this site — switched off', 'make-my-site-agent-ready' ) ),
				'inactive' => array( 'notice-warning', __( 'Not taking effect', 'make-my-site-agent-ready' ) ),
				'error'    => array( 'notice-warning', __( 'Could not be checked', 'make-my-site-agent-ready' ) ),
			);
			$status                  = isset( $result['status'] ) ? $result['status'] : 'error';
			list( $class, $heading ) = isset( $notices[ $status ] ) ? $notices[ $status ] : $notices['error'];

			echo '<div class="notice ' . esc_attr( $class ) . ' inline" style="margin:12px 0;padding:8px 12px;">';
			echo '<p><strong>' . esc_html( $heading ) . '</strong></p>';
			echo '<p>' . esc_html( isset( $result['message'] ) ? $result['message'] : '' ) . '</p>';

			if ( ! empty( $result['details'] ) && is_array( $result['details'] ) ) {
				echo '<p class="description">' . esc_html( self::format_check_details( $result['details'] ) ) . '</p>';
			}

			if ( ! empty( $result['time'] ) ) {
				echo '<p class="description">';
				printf(
					/* translators: %s: human-readable time difference, e.g. "5 mins" */
					esc_html__( 'Checked %s ago.', 'make-my-site-agent-ready' ),
					esc_html( human_time_diff( (int) $result['time'] ) )
				);
				echo '</p>';
			}
			echo '</div>';
		}

		echo '<p><a class="button button-secondary" href="' . esc_url( MMSAR_Negotiation_Check::run_url() ) . '">'
			. esc_html__( 'Run the check', 'make-my-site-agent-ready' ) . '</a></p>';

		if ( ! mmsar_feature_enabled( 'markdown_negotiation' ) ) {
			echo '<p class="description">';
			printf(
				/* translators: %s: link to the Features list at the top of the page */
				esc_html__( 'Content negotiation is currently off. The switch for it is %s at the top of this page, named "Markdown from the normal page URL" — tick it and save, and the check runs by itself. Running the check while it is off still tells you something: if markdown comes back anyway, a CDN is answering these requests instead of your site.', 'make-my-site-agent-ready' ),
				'<a href="#mmsar-section-features">' . esc_html__( 'in the Features list', 'make-my-site-agent-ready' ) . '</a>'
			);
			echo '</p>';
		}
	}

	/**
	 * Intro copy for the Link header section.
	 *
	 * @return void
	 */
	public static function render_link_check_section() {
		echo '<p>';
		esc_html_e( 'Every page this plugin serves carries Link headers: short lines in the response, separate from the page itself, that point agents to your API catalog, llms.txt, auth.md and the other files. Agents and readiness checkers read them without having to parse the page.', 'make-my-site-agent-ready' );
		echo '</p>';
		echo '<p>';
		esc_html_e( 'Some caching plugins save only the page to a file and serve that file without running WordPress. They don\'t save the headers, so only the first visitor after the cache is cleared gets them. Caches that store headers with the page, such as Cloudflare, are not affected. This check finds out which kind your site has.', 'make-my-site-agent-ready' );
		echo '</p>';
	}

	/**
	 * The Link header check: the last result, the lines to add when headers are dropped, and a button.
	 *
	 * @return void
	 */
	public static function render_link_check_field() {
		$result = MMSAR_Link_Check::get_result();

		echo '<p class="description">';
		esc_html_e( 'Requests your homepage three times: once with a throwaway query string, which caches usually pass straight to WordPress, then twice as a normal visitor would. If the headers are on the first and missing from the last, a cache is dropping them. WordPress\'s Site Health screen also runs this check once a week.', 'make-my-site-agent-ready' );
		echo '</p>';

		if ( $result ) {
			$status   = isset( $result['status'] ) ? $result['status'] : 'error';
			$headings = array(
				'pass'    => array( 'notice-success', __( 'The headers reach visitors, cached or not', 'make-my-site-agent-ready' ), __( 'The homepage carried every Link header both when WordPress built it and when it was served as a normal visitor gets it.', 'make-my-site-agent-ready' ) ),
				'fail'    => array( 'notice-error', __( 'Your page cache drops the Link headers', 'make-my-site-agent-ready' ), __( 'WordPress sends the headers, but the homepage as a normal visitor gets it has none of them. Add them at server level with one of the options below, then run the check again.', 'make-my-site-agent-ready' ) ),
				'partial' => array( 'notice-warning', __( 'Some Link headers go missing', 'make-my-site-agent-ready' ), __( 'The homepage as a normal visitor gets it is missing some of the headers WordPress sends. The missing ones are marked below.', 'make-my-site-agent-ready' ) ),
				'none'    => array( 'notice-info', __( 'Nothing to check', 'make-my-site-agent-ready' ), __( 'The homepage sends none of this plugin\'s discovery Link headers, so there is nothing for a cache to drop. They come from the API Catalog, Agent Skills, OpenAPI, MCP, auth.md, NLWeb and llms.txt features.', 'make-my-site-agent-ready' ) ),
				'error'   => array( 'notice-warning', __( 'Could not be checked', 'make-my-site-agent-ready' ), __( 'The site could not request its own homepage. That is usually a host blocking requests a site makes to itself, and says nothing either way about the headers.', 'make-my-site-agent-ready' ) ),
			);

			list( $class, $heading, $message ) = isset( $headings[ $status ] ) ? $headings[ $status ] : $headings['error'];

			echo '<div class="notice ' . esc_attr( $class ) . ' inline" style="margin:12px 0;padding:8px 12px;">';
			echo '<p><strong>' . esc_html( $heading ) . '</strong></p>';
			echo '<p>' . esc_html( $message ) . '</p>';
			if ( ! empty( $result['error'] ) ) {
				echo '<p class="description">' . esc_html( $result['error'] ) . '</p>';
			}
			if ( ! empty( $result['details'] ) && is_array( $result['details'] ) ) {
				echo '<p class="description">'
					. esc_html__( 'WordPress-built request:', 'make-my-site-agent-ready' ) . ' ' . esc_html( (string) ( $result['details']['control'] ?? '' ) )
					. ' &middot; ' . esc_html__( 'Normal request:', 'make-my-site-agent-ready' ) . ' ' . esc_html( (string) ( $result['details']['plain'] ?? '' ) )
					. '</p>';
			}
			if ( ! empty( $result['time'] ) ) {
				echo '<p class="description">';
				printf(
					/* translators: %s: human-readable time difference, e.g. "5 mins" */
					esc_html__( 'Checked %s ago.', 'make-my-site-agent-ready' ),
					esc_html( human_time_diff( (int) $result['time'] ) )
				);
				echo '</p>';
			}
			echo '</div>';

			if ( ( 'fail' === $status || 'partial' === $status ) && ! empty( $result['links'] ) ) {
				self::render_link_snippets( (array) $result['links'], (array) ( $result['missing'] ?? array() ) );
			}
		}

		echo '<p><a class="button button-secondary" href="' . esc_url( MMSAR_Link_Check::run_url() ) . '">'
			. esc_html__( 'Run the check', 'make-my-site-agent-ready' ) . '</a></p>';
	}

	/**
	 * The lines that add the Link headers at server level, for whichever server the site runs on.
	 *
	 * @param string[] $links   The links the homepage should carry.
	 * @param string[] $missing The ones a cached response did not.
	 * @return void
	 */
	private static function render_link_snippets( array $links, array $missing ) {
		$snippets = MMSAR_Link_Check::snippets( $links, MMSAR_Link_Check::network_scope() );
		$pre      = 'white-space:pre-wrap;word-break:break-all;background:#f6f7f7;border:1px solid #dcdcde;padding:8px 10px;max-width:60rem;font-size:12px;';

		echo '<p><strong>' . esc_html__( 'The headers your homepage should carry', 'make-my-site-agent-ready' ) . '</strong></p><ul style="margin-top:0;">';
		foreach ( $links as $link ) {
			$gone = in_array( $link, $missing, true );
			echo '<li><code>' . esc_html( $link ) . '</code>' . ( $gone ? ' <em>' . esc_html__( '(missing from the cached page)', 'make-my-site-agent-ready' ) . '</em>' : '' ) . '</li>';
		}
		echo '</ul>';
		echo '<p>' . esc_html__( 'Add them at server level, so they go out with every response, cached or not. Use the one that matches your setup, or send it to your host. If you switch a feature on or off later, run this check again: the lines change with it.', 'make-my-site-agent-ready' ) . '</p>';
		if ( '' !== $snippets['scope'] ) {
			/* translators: %s: this site's host, plus its path on a subdirectory network. */
			echo '<p>' . esc_html( sprintf( __( 'This site is part of a multisite network, so the lines below apply to %s only. Each site in the network has its own lines: run this check on each one.', 'make-my-site-agent-ready' ), $snippets['scope'] ) ) . '</p>';
		}

		echo '<p><strong>' . esc_html__( 'Apache (most shared hosting): add to the top of .htaccess', 'make-my-site-agent-ready' ) . '</strong></p>';
		echo '<pre style="' . esc_attr( $pre ) . '">' . esc_html( $snippets['apache'] ) . '</pre>';
		echo '<p><strong>' . esc_html__( 'nginx: add inside the site\'s server block, then reload nginx', 'make-my-site-agent-ready' ) . '</strong></p>';
		echo '<pre style="' . esc_attr( $pre ) . '">' . esc_html( $snippets['nginx'] ) . '</pre>';
		echo '<p class="description">' . esc_html__( 'Pages WordPress builds itself will then carry each link twice on nginx, and may on Apache when PHP runs as mod_php. That is harmless.', 'make-my-site-agent-ready' ) . '</p>';
		echo '<p><strong>' . esc_html__( 'Cloudflare: a Response Header Transform Rule that adds a header named Link with this value', 'make-my-site-agent-ready' ) . '</strong></p>';
		echo '<pre style="' . esc_attr( $pre ) . '">' . esc_html( $snippets['cloudflare'] ) . '</pre>';
		echo '<p class="description">' . esc_html__( 'Choose Add, not Set: Set replaces the header WordPress sends, which would also drop each page\'s own Markdown link.', 'make-my-site-agent-ready' ) . '</p>';
		if ( '' !== $snippets['scope'] ) {
			/* translators: %s: this site's host, plus its path on a subdirectory network. */
			echo '<p class="description">' . esc_html( sprintf( __( 'On a network, give the rule a filter that matches %s only, or every site in the network gets these links.', 'make-my-site-agent-ready' ), $snippets['scope'] ) ) . '</p>';
		}
	}

	/**
	 * The observed headers, as one readable line.
	 *
	 * Shown verbatim rather than interpreted: when this feature goes wrong it goes wrong in
	 * somebody else's infrastructure, and the person who has to take it up with their host needs
	 * the actual values, not this plugin's reading of them.
	 *
	 * @param array $details Observed values from the check.
	 * @return string
	 */
	private static function format_check_details( $details ) {
		$labels = array(
			'markdown_type' => __( 'Agent request returned', 'make-my-site-agent-ready' ),
			'browser_type'  => __( 'Browser request returned', 'make-my-site-agent-ready' ),
			'cache_control' => __( 'Cache-Control received', 'make-my-site-agent-ready' ),
			'vary'          => __( 'Vary received', 'make-my-site-agent-ready' ),
		);
		$parts  = array();
		foreach ( $labels as $key => $label ) {
			$value   = ( isset( $details[ $key ] ) && '' !== $details[ $key ] )
				? $details[ $key ]
				: __( '(none)', 'make-my-site-agent-ready' );
			$parts[] = $label . ': ' . $value;
		}
		return implode( ' · ', $parts );
	}

	/**
	 * Render page.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Make My Site Agent-Ready', 'make-my-site-agent-ready' ); ?></h1>

			<form method="post" action="options.php">
				<?php
				settings_fields( 'mmsar_settings_group' );
				do_settings_sections( 'make-my-site-agent-ready' );
				submit_button();
				?>
			</form>

			<hr>

			<h2><?php esc_html_e( 'Regenerate Markdown', 'make-my-site-agent-ready' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Regenerate cached markdown for all published content. This happens automatically when posts are saved.', 'make-my-site-agent-ready' ); ?></p>
			<?php
			if ( isset( $_GET['mmsar_regenerated'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) ), 'mmsar_regenerate' ) ) {
				echo '<div class="notice notice-success"><p>' . esc_html__( 'All markdown content has been regenerated.', 'make-my-site-agent-ready' ) . '</p></div>';
			}
			?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="mmsar_regenerate">
				<?php wp_nonce_field( 'mmsar_regenerate', 'mmsar_nonce' ); ?>
				<?php submit_button( __( 'Regenerate All', 'make-my-site-agent-ready' ), 'secondary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}
}

