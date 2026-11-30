<?php
/**
 * Crawler categories, and verdicts for the crawlers added alongside them.
 *
 * A category is derived on read from the stored `agent` value, through the same matching that
 * decides the verdict. So the rule CrawlerVerdictTest enforces for verdicts holds here too: the
 * bare canonical name and a raw user-agent for the same crawler must come out the same.
 *
 * @package Make_My_Site_Agent_Ready
 */

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Crawler categories and the 2026-09-14 verification entries.
 */
final class CrawlerCategoryTest extends TestCase {

	/** An address belonging to nobody in particular. */
	private const ELSEWHERE = '203.0.113.7';

	protected function setUp(): void {
		parent::setUp();
		wp_stub_reset();
		add_filter( 'mmsar_agent_log_reverse_lookup', static fn() => '' );
		add_filter( 'mmsar_agent_log_forward_lookup', static fn() => array() );
	}

	/**
	 * The stored label for an unrecognised caller must keep the part that tells two callers apart.
	 * Truncating from the left kept only what every browser of a family sends identically: on the
	 * site this was found on, one 80-character label covered 725 requests from 339 addresses.
	 *
	 * @param string $ua       Raw user-agent.
	 * @param string $expected Expected stored label.
	 */
	#[DataProvider( 'trimmedAgents' )]
	public function test_trimmed_user_agent( string $ua, string $expected ): void {
		$this->assertSame( $expected, MMSAR_Agent_Log::trimmed_user_agent( $ua ), sprintf( 'Wrong stored label for %s', $ua ) );
	}

	/**
	 * @return array<string, array{0:string,1:string}>
	 */
	public static function trimmedAgents(): array {
		$chrome  = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36';
		$firefox = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10.15; rv:109.0) Gecko/20100101 Firefox/119.0';
		return array(
			// The regression, and the reason for the change: the Chrome version survives the cut.
			'Chrome keeps its version and platform' => array( $chrome, '(Macintosh; Intel Mac OS X 10_15_7) Chrome/141.0.0.0 Safari/537.36' ),
			'Firefox loses only the Mozilla token'  => array( $firefox, '(Macintosh; Intel Mac OS X 10.15; rv:109.0) Gecko/20100101 Firefox/119.0' ),
			// A bot name inside a comment is never touched, so a name added to AGENTS later still
			// matches rows stored before it was recognised.
			'bot name in a comment survives'        => array( 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; ShapBot/0.1.0', 'compatible; ShapBot/0.1.0' ),
			'self-identifying bot is untouched'     => array( 'Mozilla/5.0 (compatible; SomeBot/1.0; +https://example.com/bot)', '(compatible; SomeBot/1.0; +https://example.com/bot)' ),
			'a bare product token is left alone'    => array( 'FeedBurner/1.0 (http://www.FeedBurner.com)', 'FeedBurner/1.0 (http://www.FeedBurner.com)' ),
			// Nothing but boilerplate: keep the original rather than storing an empty string and
			// losing the row's only evidence.
			'all-boilerplate falls back to raw'     => array( 'Mozilla/5.0', 'Mozilla/5.0' ),
			'empty stays empty'                     => array( '', '' ),
			// Still capped at 80 after trimming — the cap did not move.
			'still capped at 80 characters'         => array( 'Mozilla/5.0 (' . str_repeat( 'x', 200 ) . ')', '(' . str_repeat( 'x', 79 ) ),
		);
	}

	/**
	 * An attribution names who was behind a forged crawler identity, so a name that identifies
	 * nobody is worse than no name at all. The live log carried rows reading "spoofed by Mozilla":
	 * the old parser took the first token before a slash, which is right for a bare `OraBot/1.0`
	 * and wrong for `Mozilla/5.0 (compatible; SomeBot/1.0; +https://example.com/bot)` — the shape
	 * most crawlers actually use.
	 *
	 * @param string $agent    Raw user-agent.
	 * @param string $expected Expected display name, '' for no usable name.
	 */
	#[DataProvider( 'attributorNames' )]
	public function test_attributor_short_name( string $agent, string $expected ): void {
		$this->assertSame( $expected, MMSAR_Agent_Log_Attribution::short_name( $agent ), sprintf( 'Wrong attributor name for %s', $agent ) );
	}

	/**
	 * @return array<string, array{0:string,1:string}>
	 */
	public static function attributorNames(): array {
		return array(
			'bare product token'              => array( 'OraBot/1.0 (+https://ora.ai/bot)', 'OraBot' ),
			'name inside compatible comment'  => array( 'Mozilla/5.0 (compatible; SemrushBot/7~bl; +http://www.semrush.com/bot.html)', 'SemrushBot' ),
			'canonical label on its own'      => array( 'CCBot', 'CCBot' ),
			'product token beats the url'     => array( 'LinkupBot/1.0 (LinkupBot for web indexing; https://linkup.so/bot; bot@linkup.so)', 'LinkupBot' ),
			// No automation token — "Scanner" is not "scraper" — so this qualified as a bot through
			// its self-identification URL, and the host is what names the operator.
			'falls back to the declared host' => array( 'Mozilla/5.0 (compatible; AgentReadinessScanner/1.0; +https://isitagentready.com)', 'isitagentready.com' ),
			'www is stripped from the host'   => array( 'Mozilla/5.0 (compatible; Somebody/1.0; +https://www.example.com/x)', 'example.com' ),
			// The regression. Every token here is browser boilerplate; the old parser answered
			// "Mozilla" and a laxer fallback answered "Intel", out of "(Macintosh; Intel Mac OS X)".
			'plain browser names nobody'      => array( 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0 Safari/537.36', '' ),
			'empty user-agent'                => array( '', '' ),
		);
	}

	/**
	 * Anything with a verification method is also recognised for page views.
	 *
	 * These are two separate lists doing two jobs, and the second one is easy to forget: AGENTS is
	 * what decides whether a caller's address is *kept*, and a reduced address can never be checked
	 * against a published range afterwards. So a name that has a method but is missing from AGENTS
	 * produces rows that are permanently unverifiable while looking, from the code, fully supported.
	 *
	 * That is not hypothetical — Googlebot, bingbot and Applebot each had a reverse-DNS suffix and a
	 * category from the day they were added and sat outside AGENTS until 1.43.0, so every page view
	 * from the three largest search crawlers on the web was stored at network precision, and under
	 * the `agents` page-view mode was not stored at all.
	 */
	public function test_every_verifiable_name_is_recognised_for_page_views(): void {
		$methods = array_unique(
			array_merge(
				array_keys( MMSAR_Agent_Log_Verify::VERIFY_HOSTS ),
				array_keys( MMSAR_Agent_Log_Verify::VERIFY_RANGES )
			)
		);
		foreach ( $methods as $name ) {
			$this->assertContains(
				$name,
				MMSAR_Agent_Log::AGENTS,
				sprintf( '%s can be verified but is not in AGENTS, so its page views are stored at network precision and can never be verified', $name )
			);
		}
	}

	/**
	 * A name that is a prefix of another must not be listed before it.
	 *
	 * agent_label() and is_known_agent() both return the first match walking AGENTS in order, and
	 * matching is a case-insensitive substring test. So listing `Applebot` above `Applebot-Extended`
	 * would relabel every Applebot-Extended row as plain Applebot — silently, and in the stored
	 * column rather than only on screen, which makes it unrecoverable.
	 *
	 * Appending new names is what keeps this safe, and this test is here so the next person adding
	 * one does not have to know that.
	 */
	public function test_shorter_names_never_shadow_longer_ones(): void {
		$agents = MMSAR_Agent_Log::AGENTS;
		foreach ( $agents as $i => $short ) {
			foreach ( $agents as $j => $long ) {
				if ( $i === $j || false === stripos( $long, $short ) ) {
					continue;
				}
				$this->assertGreaterThan(
					$j,
					$i,
					sprintf( '%s is listed before %s and would match it first, relabelling every %s row', $short, $long, $long )
				);
			}
		}
	}

	/**
	 * Every recognised name carries a category, and every category is a known one.
	 *
	 * A name added to AGENTS without a tag would render untagged and vanish from every category
	 * filter, reading as unrecognised when it plainly is not.
	 */
	public function test_every_recognised_name_has_a_valid_category(): void {
		foreach ( MMSAR_Agent_Log::AGENTS as $name ) {
			$this->assertArrayHasKey( $name, MMSAR_Agent_Log::CRAWLER_CATEGORIES, sprintf( '%s has no category', $name ) );
		}
		foreach ( MMSAR_Agent_Log::CRAWLER_CATEGORIES as $name => $category ) {
			$this->assertContains( $category, MMSAR_Agent_Log::crawler_categories(), sprintf( '%s has an unknown category', $name ) );
		}
	}

	/**
	 * @param string $agent    Stored agent value.
	 * @param string $expected Expected category.
	 */
	#[DataProvider( 'categoryShapes' )]
	public function test_category_for_stored_value( string $agent, string $expected ): void {
		$this->assertSame( $expected, MMSAR_Agent_Log::crawler_category( $agent ), sprintf( 'Wrong category for %s', $agent ) );
	}

	/**
	 * Both stored shapes, for AI and non-AI crawlers, plus the disclosure guard.
	 *
	 * @return array<string, array{0:string,1:string}>
	 */
	public static function categoryShapes(): array {
		return array(
			'FeedBurner, bare label'                   => array( 'FeedBurner', MMSAR_Agent_Log::CRAWLER_OTHER ),
			'FeedBurner, raw user-agent'               => array( 'FeedBurner/1.0 (http://www.FeedBurner.com)', MMSAR_Agent_Log::CRAWLER_OTHER ),
			'Feedbin, bare label'                      => array( 'Feedbin', MMSAR_Agent_Log::CRAWLER_OTHER ),
			'label, AI training'         => array( 'ClaudeBot', 'ai-training' ),
			'label, AI assistant'        => array( 'ChatGPT-User', 'ai-assistant' ),
			'label, SEO tool'            => array( 'AhrefsBot', 'seo-tool' ),
			'raw UA logged before recognition' => array( 'Mozilla/5.0 (compatible; AhrefsBot/7.0; +http://ahrefs.com/robot/)', 'seo-tool' ),
			'raw UA, search engine'      => array( 'Mozilla/5.0 (compatible; SeznamBot/4.0; +https://o-seznam.cz/napoveda/vyhledavani/en/seznambot-crawler/)', 'search-engine' ),
			'DuckDuckBot is not DuckAssistBot' => array( 'DuckDuckBot/1.1; (+http://duckduckgo.com/duckduckbot.html)', 'search-engine' ),
			'DuckAssistBot stays AI search' => array( 'DuckAssistBot', 'ai-search' ),
			'name with a space'          => array( 'Screaming Frog SEO Spider/21.0', 'seo-tool' ),
			'scanner'                    => array( 'OraBot/1.0 (+https://ora.ai/bot)', 'scanner' ),
			'verifier-only name'         => array( 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', 'search-engine' ),
			'linkup.com impostor has no category' => array( 'LinkUpBot (job aggregator; linkup.com)', '' ),
			'browser has no category'    => array( 'Mozilla/5.0 (Macintosh) Chrome/140', '' ),
			'OWLer, recognised 1.76.0'      => array( 'OWLer', 'search-engine' ),

			// Added 1.46.0. Raw shapes are the ones actually stored before recognition.
			'CensysInspect, raw'               => array( '(compatible; CensysInspect/1.1; +https://about.censys.io/)', 'scanner' ),
			'Cortex Xpanse, stored label'      => array( 'Cortex Xpanse (Palo Alto Networks)', 'scanner' ),
			'Cortex Xpanse, raw sentence'      => array( 'Hello from Palo Alto Networks, find out more about our scans in https://docs-cor', 'scanner' ),
			'l9scan, randomised version'       => array( '(l9scan/2.0.93e2733313e2935313e2236313; +https://leakix.net)', 'scanner' ),
			'archive.org_bot, raw'             => array( '(compatible; archive.org_bot +http://archive.org/details/archive.org_bot) Zeno/1', 'other' ),
			'YandexBot, raw'                   => array( '(compatible; YandexBot/3.0; +http://yandex.com/bots)', 'search-engine' ),
			'AgentTrustBot, raw'               => array( 'AgentTrustBot/1.0 (+https://agenttru.st/crawler; purpose=AI Agent Discovery; con', 'scanner' ),
			'fyndbot, raw'                     => array( 'fyndbot (crawler; https://fynd.bot)', 'search-engine' ),
			'TheWebReport, raw'                => array( 'TheWebReport/1.0; +https://theweb.report', 'other' ),
			'ntu-sa-crawler, raw'              => array( 'ntu-sa-crawler/1.0 (NTU IM academic course project; contact: r14725023@ntu.edu.t', 'other' ),
			'YaK, bare label'                  => array( 'YaK', 'monitoring' ),
			'YaK, raw with disclosure'         => array( '(compatible; YaK/1.0; http://linkfluence.com/; bot@linkfluence.com)', 'monitoring' ),
			// The guard's reason for existing: a three-letter token inside an unrelated name.
			'Kayak is not YaK'                 => array( 'KayakBot/1.0 (+https://www.kayak.com/bot)', '' ),
			'um-LN, bare label'                => array( 'um-LN', 'monitoring' ),
			// Both stored shapes of the long um-LN user-agent, each cut at 80 characters. The
			// disclosure must survive the cut in both or pre-recognition rows read as unclaimed.
			'um-LN, current 80-char label'     => array( '(compatible; um-LN/1.0; https://www.ubermetrics-technologies.com/; Windows NT 6.', 'monitoring' ),
			'um-LN, pre-1.45.1 80-char label'  => array( 'Mozilla/5.0 (compatible; um-LN/1.0; https://www.ubermetrics-technologies.com/; W', 'monitoring' ),
			'um-LN without its domain'         => array( 'Mozilla/5.0 (compatible; um-LN/1.0)', '' ),

			// Added 1.50.0. Raw shapes are the values stored on the live site before recognition.
			'Qwantbot, raw'                    => array( '(compatible; Qwantbot/1.0; +https://help.qwant.com/bot/)', 'search-engine' ),
			'Qwantbot-news variant'            => array( 'Qwantbot-news/2.0', 'search-engine' ),
			'DataForSeoBot, raw'               => array( '(compatible; DataForSeoBot/1.0; +https://dataforseo.com/dataforseo-bot)', 'seo-tool' ),
			'LohiSoftBot, URL form'            => array( 'LohiSoftBot/1.0 (+https://lohisoft.com/bot)', 'search-engine' ),
			'LohiSoftBot, email form'          => array( 'LohiSoftBot/1.0 (+message@lohisoft.com)', 'search-engine' ),
			'PoweredByBot, bare label'         => array( 'PoweredByBot', 'seo-tool' ),
			'PoweredByBot, raw with domain'    => array( 'PoweredByBot/1.0 (+https://poweredby.keywordseverywhere.com/bot)', 'seo-tool' ),
			'PoweredByBot without its domain'  => array( 'PoweredByBot/1.0 (+https://example.com/bot)', '' ),
			'DomainStatsBot, raw'              => array( 'DomainStatsBot/1.0 (https://domainstats.com/pages/our-bot)', 'seo-tool' ),
			'QlyzeBot, raw'                    => array( '(compatible; QlyzeBot/1.0; +https://app.qlyze.io/bot)', 'seo-tool' ),
			'MapTheNetBot, raw'                => array( 'MapTheNetBot/1.0 (+https://www.mapthenet.org/bot)', 'other' ),
			'Amazon Quick, stored label'       => array( 'Amazon Quick (amazon-Quick-on-behalf-of)', 'ai-assistant' ),
			'Amazon Quick, raw with id'        => array( 'amazon-Quick-on-behalf-of-542f8789', 'ai-assistant' ),
			'Micro.blog, raw'                  => array( 'Micro.blog/2.1', 'other' ),
			// The dot is literal. Were it ever treated as a pattern it would match any character.
			'Micro-blog is not Micro.blog'     => array( 'Micro-blog/2.1', '' ),

			// Added 1.54.0. Raw shapes are the values stored on the live site before recognition.
			'KnownGood-Verifier, raw'          => array( 'KnownGood-Verifier/0.3 (+https://knowngood.sh/bot)', 'scanner' ),
			'Inoreader, raw'                   => array( 'Inoreader/1.0 (+http://www.inoreader.com/feed-fetcher; 2 subscribers; )', 'other' ),
			'CaelLab, s.caellab.com form'      => array( '(compatible; CaelLabSearchSpider/1.0; +https://s.caellab.com/bot)', 'search-engine' ),
			'CaelLab, caellab.click form'      => array( '(compatible; CaelLabSearchSpider/1.0; +https://caellab.click/bot)', 'search-engine' ),
			'SEOJuice-SearchBot, raw'          => array( 'compatible; SEOJuice-SearchBot/1.0; +https://seojuice.io/bot', 'seo-tool' ),
			'Dataprovider.com, raw'            => array( '(compatible; Dataprovider.com)', 'other' ),
			'Feedly, raw'                      => array( 'Feedly/1.0 (+http://www.feedly.com/fetcher.html; 3 subscribers; )', 'other' ),
			'Miniroll, raw'                    => array( 'Miniroll/1.0 (https://www.miniroll.app)', 'other' ),
			'Quest, bare label'                => array( 'Quest', 'other' ),
			'Quest, raw with domain'           => array( 'Quest/1.0 (+https://plus.qwertious.org/quest; educational scraper)', 'other' ),
			// Unrelated user-agents that contain "quest", both stored on the live site.
			'Friendica is not Quest'           => array( 'Friendica/2026.05 DatabaseVersion/1595 Request/ContentTypeChecker/1 +https://fri', '' ),
			'python-requests is not Quest'     => array( 'python-requests/2.32.3', '' ),

			// Added 1.58.0. Raw shapes are the values stored on the live site before recognition,
			// already cut to 80 characters where the user-agent is longer.
			'IbouBot, raw'                     => array( '(compatible; IbouBot/1.0; +bot@ibou.io; +https://ibou.io/iboubot.html)', 'search-engine' ),
			'Baiduspider, raw'                 => array( '(compatible; Baiduspider/2.0; +http://www.baidu.com/search/spider.html)', 'search-engine' ),
			'coccocbot-image, raw'             => array( '(compatible; coccocbot-image/1.0; +http://help.coccoc.com/searchengine)', 'search-engine' ),
			'coccocbot-web, raw'               => array( '(compatible; coccocbot-web/1.0; +http://help.coccoc.com/searchengine)', 'search-engine' ),
			'FindFiles, raw'                   => array( 'FindFiles.net/1.0 (compatible; +https://findfiles.net/bot)', 'search-engine' ),
			'FindFiles without its domain'     => array( 'FindFiles/1.0 (+https://example.com/bot)', '' ),
			'Iframely, raw with customer'      => array( 'Iframely/1.3.1 (+https://iframely.com/docs/about) Atlassian', 'other' ),
			'crawl-engine, raw'                => array( 'crawl-engine/0.1 (+https://abuse.creasource.dev/; abuse-report@creasource.dev)', 'search-engine' ),
			'crawl-engine without its domain'  => array( 'crawl-engine/2.0', '' ),
			'Amzn-SearchBot, raw'              => array( 'AppleWebKit/537.36 (KHTML, like Gecko; compatible; Amzn-SearchBot/0.1) Chrome/11', 'ai-search' ),
			'IsonSearchBot, raw'               => array( 'IsonSearchBot/1.0 (+https://search.isonai.com/bot)', 'search-engine' ),
			'Website-Toolkit, no slash'        => array( '(compatible; Website-Toolkit2.0; +https://website-toolkit.co.uk/crawler)', 'seo-tool' ),
			'LivelapBot, raw'                  => array( 'LivelapBot/0.2 (http://site.livelap.com/crawler)', 'other' ),
			'RankMath Link Checker, raw'       => array( 'RankMath Link Checker/1.0 (+https://rankmath.com)', 'seo-tool' ),
			'WPMU DEV checker, raw'            => array( 'WPMU DEV Broken Link Checker Local Engine', 'seo-tool' ),
			'AgentReadyScanner, with its repo' => array( 'AgentReadyScanner/0.1 (+https://github.com/elementor/apps-is-agent-ready-cf-work', 'scanner' ),
			// Miriam's choice (2026-10-05): the form without the repository link is not recognised.
			'AgentReadyScanner/1.0 is not'     => array( 'AgentReadyScanner/1.0', '' ),
			// Cloudflare's scanner, a different product with a similar name, stays on hold.
			'AgentReadinessScanner is not'     => array( 'AgentReadinessScanner/1.0', '' ),
		);
	}

	/**
	 * @param string   $agent    Stored agent value.
	 * @param string   $ip       Stored address.
	 * @param string   $host     What the fake reverse lookup returns.
	 * @param string[] $forward  What the fake forward lookup returns.
	 * @param string   $expected Expected verdict.
	 */
	#[DataProvider( 'newVerdicts' )]
	public function test_new_crawler_verdicts( string $agent, string $ip, string $host, array $forward, string $expected ): void {
		wp_stub_reset();
		add_filter( 'mmsar_agent_log_reverse_lookup', static fn() => $host );
		add_filter( 'mmsar_agent_log_forward_lookup', static fn() => $forward );
		$this->assertSame( $expected, MMSAR_Agent_Log_Verify::verdict_for( $agent, $ip ) );
	}

	/**
	 * One case per method a new entry uses, including the forged side of each.
	 *
	 * @return array<string, array{0:string,1:string,2:string,3:string[],4:string}>
	 */
	public static function newVerdicts(): array {
		$ahrefs = '54.36.148.1';
		return array(
			'AhrefsBot, forward-confirmed ahrefs.net'  => array( 'AhrefsBot', $ahrefs, 'proxy-de002-cip10.ahrefs.net', array( $ahrefs ), 'verified' ),
			'AhrefsBot, lookalike host'                => array( 'AhrefsBot', $ahrefs, 'ahrefs.net.attacker.example', array( $ahrefs ), 'failed' ),
			'AhrefsBot, no reverse record'             => array( 'AhrefsBot', $ahrefs, '', array(), 'nodns' ),
			'Barkrowler, forward-confirmed babbar.eu'  => array( 'Barkrowler', '217.113.194.187', 'c187.babbar.eu', array( '217.113.194.187' ), 'verified' ),
			'DuckDuckBot, listed address'              => array( 'DuckDuckBot', '20.191.45.212', '', array(), 'verified' ),
			'DuckDuckBot, unlisted address'            => array( 'DuckDuckBot', self::ELSEWHERE, '', array(), 'failed' ),
			'SeznamBot, IPv4 in range'                 => array( 'SeznamBot', '77.75.72.26', '', array(), 'verified' ),
			'MojeekBot, inside its /28'                => array( 'MojeekBot', '5.102.173.70', '', array(), 'verified' ),
			'MojeekBot, just outside its /28'          => array( 'MojeekBot', '5.102.173.80', '', array(), 'failed' ),
			'SE Ranking, bare address stored as /32'   => array( 'SERankingBacklinksBot', '37.27.55.74', '', array(), 'verified' ),
			// Was 'PetalBot is recognise-only for now', asserting `unverifiable` for any address.
			// 1.44.0 gave PetalBot a method, so an address with no PTR is now `nodns` — retryable,
			// which is the honest answer for a resolver that returned nothing. The shape is covered
			// by 'PetalBot, no reverse record' below; this line is kept as the record of why the
			// expectation changed rather than deleted silently.
			'PetalBot, outside any suffix'             => array( 'PetalBot', self::ELSEWHERE, 'host.attacker.example', array( self::ELSEWHERE ), 'failed' ),
			'ExaSearchBot is recognise-only for now'   => array( 'ExaSearchBot', self::ELSEWHERE, '', array(), 'unverifiable' ),
			'SemrushBot publishes no method'           => array( 'SemrushBot', self::ELSEWHERE, '', array(), 'unverifiable' ),

			// PetalBot and YouBot, added 1.44.0. Both confirmed against the operator's own
			// documentation and a real full address from the live log.
			//
			// PetalBot is rDNS-only — Huawei publishes no ranges — and carries two documented
			// suffixes. The live address arrived under the newer one, which is why both are tested:
			// dropping `aspiegel.com` would look harmless right up until a caller Huawei still
			// vouches for is accused of forgery.
			'PetalBot, forward-confirmed petalsearch'  => array( 'PetalBot', '114.119.144.17', 'petalbot-114-119-144-17.petalsearch.com', array( '114.119.144.17' ), 'verified' ),
			'PetalBot, legacy aspiegel.com suffix'     => array( 'PetalBot', '114.119.144.17', 'petalbot-114-119-144-17.aspiegel.com', array( '114.119.144.17' ), 'verified' ),
			'PetalBot, lookalike host'                 => array( 'PetalBot', '114.119.144.17', 'petalsearch.com.attacker.example', array( '114.119.144.17' ), 'failed' ),
			'PetalBot, reverse without forward'        => array( 'PetalBot', '114.119.144.17', 'petalbot-114-119-144-17.petalsearch.com', array( '203.0.113.9' ), 'failed' ),
			'PetalBot, no reverse record'              => array( 'PetalBot', '114.119.144.17', '', array(), 'nodns' ),

			// YouBot has both methods, so the range decides first and rDNS is the fallback. The
			// forged case is real traffic: 34.139.213.96 claimed YouBot *and* cohere-ai in the same
			// window from Google Cloud, and read `unverifiable` until this release.
			'YouBot, inside the published /24'         => array( 'YouBot', '68.67.112.111', '', array(), 'verified' ),
			'YouBot, in range and rDNS agrees'         => array( 'YouBot', '68.67.112.111', 'youbot-68-67-112-111.search.you.com', array( '68.67.112.111' ), 'verified' ),
			'YouBot, forged from Google Cloud'         => array( 'YouBot', '34.139.213.96', '96.213.139.34.bc.googleusercontent.com', array( '34.139.213.96' ), 'failed' ),
			'YouBot, outside /24 with no rDNS'         => array( 'YouBot', self::ELSEWHERE, '', array(), 'failed' ),
			'YouBot, lookalike host outside range'     => array( 'YouBot', self::ELSEWHERE, 'search.you.com.attacker.example', array( self::ELSEWHERE ), 'failed' ),

			// Confirmed negatives, kept as assertions so a future "why is this unverifiable?"
			// does not get re-researched from scratch. Majestic states it cannot restrict MJ12bot
			// to fixed addresses and offers a pre-arranged CRAWLER-IDENT header instead; Semrush
			// states it uses no consecutive IP blocks; Meta documents no verification at all; and
			// ByteDance publishes nothing official, so the crawl.bytedance.com convention is
			// community-reported only. In every case a live PTR exists for *some* addresses, which
			// is exactly the trap: an undocumented convention turns a genuine caller without it
			// into a forgery accusation.
			'MJ12bot is distributed by design'         => array( 'MJ12bot', '46.105.38.210', 'crawl-oiddkd.mj12bot.com', array( '46.105.38.210' ), 'unverifiable' ),
			'meta-externalagent has no method'         => array( 'meta-externalagent', '34.143.175.34', '34.175.143.34.bc.googleusercontent.com', array( '34.143.175.34' ), 'unverifiable' ),
			'Bytespider has no official method'        => array( 'Bytespider', '47.128.114.111', 'ec2-47-128-114-111.ap-southeast-1.compute.amazonaws.com', array( '47.128.114.111' ), 'unverifiable' ),

			// Recognise-only, added 1.45.0. Both are named so their addresses stop being reduced;
			// neither operator documents a method for the token it sends, so both must stay
			// `unverifiable` rather than being judged against a convention nobody promised.
			//
			// FeedBurner is the one worth asserting hardest. Its traffic really does arrive from
			// Google's documented user-triggered-fetcher range and really does resolve under
			// google.com — so the tempting shortcut is to reuse the Google suffixes already in
			// VERIFY_HOSTS. That would verify this row and, the first time Google routes FeedBurner
			// anywhere else, call a genuine Google fetcher a forgery.
			'FeedBurner stays recognise-only'          => array( 'FeedBurner', '66.249.83.10', 'google-proxy-66-249-83-10.google.com', array( '66.249.83.10' ), 'unverifiable' ),
			'FeedBurner raw user-agent, same verdict'  => array( 'FeedBurner/1.0 (http://www.FeedBurner.com)', '66.249.83.10', 'google-proxy-66-249-83-10.google.com', array( '66.249.83.10' ), 'unverifiable' ),
			'Feedbin stays recognise-only'             => array( 'Feedbin', '64.71.157.20', '', array(), 'unverifiable' ),

			// Added 1.46.0. Addresses are the real ones from the live log where one existed.
			'CensysInspect, forward-confirmed'         => array( 'CensysInspect', '167.94.138.60', 'scanner-60.ch1.censys-scanner.com', array( '167.94.138.60' ), 'verified' ),
			'CensysInspect, lookalike host'            => array( 'CensysInspect', '167.94.138.60', 'censys-scanner.com.attacker.example', array( '167.94.138.60' ), 'failed' ),
			'l9scan, forward-confirmed'                => array( 'l9scan', '165.227.39.235', 'c53df711d7.scan.leakix.org', array( '165.227.39.235' ), 'verified' ),
			'l9scan, raw user-agent'                   => array( '(l9scan/2.0.93e2733313e2935313e2236313; +https://leakix.net)', '209.97.180.8', 'a0d8574844.scan.leakix.org', array( '209.97.180.8' ), 'verified' ),
			'archive.org_bot, forward-confirmed'       => array( 'archive.org_bot', '207.241.232.10', 'k8s-worker-711100.ca.archive.org', array( '207.241.232.10' ), 'verified' ),
			'YandexBot, forward-confirmed'             => array( 'YandexBot', '213.180.203.245', '213-180-203-245.spider.yandex.com', array( '213.180.203.245' ), 'verified' ),
			'YandexBot, reverse without forward'       => array( 'YandexBot', '213.180.203.245', '213-180-203-245.spider.yandex.com', array( '203.0.113.9' ), 'failed' ),
			'YandexBot, lookalike host'                => array( 'YandexBot', self::ELSEWHERE, 'yandex.com.attacker.example', array( self::ELSEWHERE ), 'failed' ),
			// Range-only: a hit is conclusive, a miss is the spoofing signal.
			'Cortex Xpanse, inside a published /23'    => array( 'Cortex Xpanse (Palo Alto Networks)', '147.185.133.12', '', array(), 'verified' ),
			'Cortex Xpanse, inside a published /64'    => array( 'Cortex Xpanse (Palo Alto Networks)', '2604:a940:301:225::5', '', array(), 'verified' ),
			'Cortex Xpanse, raw sentence in range'     => array( 'Hello from Palo Alto Networks, find out more about our scans in https://docs-cor', '205.210.31.40', '', array(), 'verified' ),
			'Cortex Xpanse, outside every range'       => array( 'Cortex Xpanse (Palo Alto Networks)', self::ELSEWHERE, '', array(), 'failed' ),
			// AgentTrustBot is declined, and this is the reason as a test: 129.121.133.131 is on
			// agenttru.st's own published list and reverses to a .local name, so the documented
			// suffix would call the operator's own crawler a forgery.
			'AgentTrustBot stays recognise-only'       => array( 'AgentTrustBot', '129.121.133.131', 'ip-129-121-133-131.local', array(), 'unverifiable' ),
			'fyndbot is recognise-only'                => array( 'fyndbot', self::ELSEWHERE, '', array(), 'unverifiable' ),
			'TheWebReport is recognise-only'           => array( 'TheWebReport', self::ELSEWHERE, '', array(), 'unverifiable' ),
			'ntu-sa-crawler is recognise-only'         => array( 'ntu-sa-crawler', '34.68.50.129', '', array(), 'unverifiable' ),
			'YaK is recognise-only'                    => array( 'YaK', '54.39.177.48', '', array(), 'unverifiable' ),
			'um-LN, truncated label, recognise-only'   => array( '(compatible; um-LN/1.0; https://www.ubermetrics-technologies.com/; Windows NT 6.', '88.99.144.12', '', array(), 'unverifiable' ),
			'Kayak claims nothing'                     => array( 'KayakBot/1.0 (+https://www.kayak.com/bot)', self::ELSEWHERE, '', array(), 'unclaimed' ),

			// Added 1.50.0. Addresses and hostnames are the real ones from the live log, resolved
			// and forward-confirmed on 2026-09-24. The raw shapes matter most: those are the rows
			// the re-check reopens.
			'Qwantbot, forward-confirmed'              => array( 'Qwantbot', '194.187.171.138', 'qwantbot-138-171-187-194.qwant.com', array( '194.187.171.138' ), 'verified' ),
			'Qwantbot, raw user-agent'                 => array( '(compatible; Qwantbot/1.0; +https://help.qwant.com/bot/)', '194.187.171.164', 'qwantbot-164-171-187-194.qwant.com', array( '194.187.171.164' ), 'verified' ),
			'Qwantbot, lookalike host'                 => array( 'Qwantbot', self::ELSEWHERE, 'qwant.com.attacker.example', array( self::ELSEWHERE ), 'failed' ),
			'DataForSeoBot, raw user-agent'            => array( '(compatible; DataForSeoBot/1.0; +https://dataforseo.com/dataforseo-bot)', '136.243.228.198', 'crawling-gateway-136-243-228-198.dataforseo.com', array( '136.243.228.198' ), 'verified' ),
			'DataForSeoBot, reverse without forward'   => array( 'DataForSeoBot', '136.243.228.198', 'crawling-gateway-136-243-228-198.dataforseo.com', array( '203.0.113.9' ), 'failed' ),
			'LohiSoftBot, raw user-agent'              => array( 'LohiSoftBot/1.0 (+https://lohisoft.com/bot)', '79.139.58.98', 'crawler1.bot.lohisoft.com', array( '79.139.58.98' ), 'verified' ),
			// The suffix is bot.lohisoft.com, not the bare domain.
			'LohiSoftBot, outside the bot subdomain'   => array( 'LohiSoftBot', '79.139.58.98', 'www.lohisoft.com', array( '79.139.58.98' ), 'failed' ),
			'PoweredByBot, raw user-agent'             => array( 'PoweredByBot/1.0 (+https://poweredby.keywordseverywhere.com/bot)', '172.235.150.244', 'crawl5.poweredby.keywordseverywhere.com', array( '172.235.150.244' ), 'verified' ),
			'PoweredByBot, stored label'               => array( 'PoweredByBot', '172.235.150.244', 'crawl5.poweredby.keywordseverywhere.com', array( '172.235.150.244' ), 'verified' ),
			'PoweredByBot, another KE product host'    => array( 'PoweredByBot', '172.235.150.244', 'www.keywordseverywhere.com', array( '172.235.150.244' ), 'failed' ),
			// Without the disclosure nothing is claimed, so nothing can be accused.
			'PoweredByBot without its domain'          => array( 'PoweredByBot/1.0 (+https://example.com/bot)', self::ELSEWHERE, 'host.attacker.example', array( self::ELSEWHERE ), 'unclaimed' ),
			// DomainStats is declined, and this is the reason as a test: 136.243.59.237 reverses to
			// the documented bot.domainstats.com, which forward-resolves only to 148.251.121.91.
			// With the suffix adopted, this genuine crawler would read `failed`.
			'DomainStatsBot stays recognise-only'      => array( 'DomainStatsBot', '136.243.59.237', 'bot.domainstats.com', array( '148.251.121.91' ), 'unverifiable' ),
			'QlyzeBot is recognise-only'               => array( 'QlyzeBot', '5.9.16.25', '', array(), 'unverifiable' ),
			'MapTheNetBot is recognise-only'           => array( 'MapTheNetBot', self::ELSEWHERE, '', array(), 'unverifiable' ),
			'Amazon Quick is recognise-only'           => array( 'Amazon Quick (amazon-Quick-on-behalf-of)', '52.23.63.231', 'ec2-52-23-63-231.compute-1.amazonaws.com', array( '52.23.63.231' ), 'unverifiable' ),
			'Micro.blog is recognise-only'             => array( 'Micro.blog', self::ELSEWHERE, '', array(), 'unverifiable' ),

			// Added 1.54.0. Range-only, with the real addresses from the live log: every row either
			// name had was from these, and both were inside the operator's list on 2026-09-29.
			// The raw shapes are the rows the re-check reopens.
			'KnownGood-Verifier, the published address' => array( 'KnownGood-Verifier', '3.216.221.135', '', array(), 'verified' ),
			'KnownGood-Verifier, raw user-agent'       => array( 'KnownGood-Verifier/0.3 (+https://knowngood.sh/bot)', '3.216.221.135', '', array(), 'verified' ),
			'KnownGood-Verifier, one address over'     => array( 'KnownGood-Verifier', '3.216.221.136', '', array(), 'failed' ),
			'Inoreader, inside the published /26'      => array( 'Inoreader', '92.247.181.12', '', array(), 'verified' ),
			'Inoreader, raw user-agent'                => array( 'Inoreader/1.0 (+http://www.inoreader.com/feed-fetcher; 2 subscribers; )', '92.247.181.12', '', array(), 'verified' ),
			'Inoreader, just past the /26'             => array( 'Inoreader', '92.247.181.64', '', array(), 'failed' ),
			'Inoreader, a published /32'               => array( 'Inoreader', '209.250.246.151', '', array(), 'verified' ),
			'Inoreader, reduced to its network'        => array( 'Inoreader', '92.247.181.0', '', array(), 'unverifiable' ),
			'CaelLabSearchSpider is recognise-only'    => array( 'CaelLabSearchSpider', '154.64.254.134', '', array(), 'unverifiable' ),
			'SEOJuice-SearchBot is recognise-only'     => array( 'SEOJuice-SearchBot', '85.234.171.3', '', array(), 'unverifiable' ),
			// Documented rDNS, not adopted: the one full address on file had no PTR record.
			'Dataprovider.com stays recognise-only'    => array( 'Dataprovider.com', self::ELSEWHERE, 'crawler.dataproviderbot.com', array( self::ELSEWHERE ), 'unverifiable' ),
			'Feedly is recognise-only'                 => array( 'Feedly', '8.29.198.27', '', array(), 'unverifiable' ),
			'Miniroll is recognise-only'               => array( 'Miniroll', self::ELSEWHERE, '', array(), 'unverifiable' ),
			'Quest is recognise-only'                  => array( 'Quest', '207.90.194.227', '', array(), 'unverifiable' ),
			'Friendica claims nothing'                 => array( 'Friendica/2026.05 DatabaseVersion/1595 Request/ContentTypeChecker/1 +https://fri', '95.217.234.75', '', array(), 'unclaimed' ),
			'python-requests claims nothing'           => array( 'python-requests/2.32.3', self::ELSEWHERE, '', array(), 'unclaimed' ),

			// Added 1.58.0. Addresses and hostnames are the real ones from the live log, resolved
			// and forward-confirmed on 2026-10-05. The raw shapes are the rows the re-check reopens.
			'IbouBot, raw user-agent'                  => array( '(compatible; IbouBot/1.0; +bot@ibou.io; +https://ibou.io/iboubot.html)', '217.113.196.108', 'c108.ibou.io', array( '217.113.196.108' ), 'verified' ),
			'IbouBot, stored label'                    => array( 'IbouBot', '217.113.196.88', 'c088.ibou.io', array( '217.113.196.88' ), 'verified' ),
			'IbouBot, lookalike host'                  => array( 'IbouBot', self::ELSEWHERE, 'ibou.io.attacker.example', array( self::ELSEWHERE ), 'failed' ),
			'IbouBot, no reverse record'               => array( 'IbouBot', '217.113.196.108', '', array(), 'nodns' ),
			// 1.58.0: a name under the operator's domain that resolves to nothing is what a resolver
			// timeout looks like. It was `failed` before; on the clone that accused 217.113.196.75,
			// which forward-confirms when the resolver answers.
			'IbouBot, forward lookup empty'            => array( 'IbouBot', '217.113.196.75', 'c075.ibou.io', array(), 'nodns' ),
			'IbouBot, forward to another address'      => array( 'IbouBot', '217.113.196.75', 'c075.ibou.io', array( '217.113.196.76' ), 'failed' ),
			// Outside the domain is decided without a forward answer.
			'IbouBot, foreign host, forward empty'     => array( 'IbouBot', self::ELSEWHERE, 'host.attacker.example', array(), 'failed' ),
			'Iframely, forward lookup empty'           => array( 'Iframely', '52.54.180.101', 'web-52-54-180-101.iframely.com', array(), 'nodns' ),
			// An operator with a range list too has already missed its range, which decides it.
			'CCBot, range miss, forward empty'         => array( 'CCBot', self::ELSEWHERE, 'x.crawl.commoncrawl.org', array(), 'failed' ),
			// Range refresh, 2026-10-05: a prefix Anthropic added, and one OpenAI withdrew (no live
			// row had ever come from the three withdrawn /24s).
			'GPTBot, a 2026-09 OpenAI prefix'          => array( 'GPTBot', '134.138.52.130', '', array(), 'verified' ),
			'GPTBot, a withdrawn OpenAI /24'           => array( 'GPTBot', '172.182.204.10', '', array(), 'failed' ),
			// Range refresh, 2026-10-21. Anthropic withdrew 24 of its 38 prefixes, among them the
			// 160.79.106.16/28 this suite used to pin as *added* at the 2026-10-05 refresh — a
			// reminder that a bundled range is a snapshot of a claim, not a fact. Both sides are
			// pinned here. The verified addresses are real: they are what ClaudeBot and Claude-User
			// actually arrived from on miriamschwab.me, and all of them sit in prefixes Anthropic
			// kept, which is why the withdrawal was safe to take.
			'ClaudeBot, a retained /22 address'        => array( 'ClaudeBot', '216.73.216.122', '', array(), 'verified' ),
			'Claude-SearchBot, retained /22'          => array( 'Claude-SearchBot', '216.73.217.151', '', array(), 'verified' ),
			'Claude-User, a retained /32'              => array( 'Claude-User', '34.162.191.81', '', array(), 'verified' ),
			'ClaudeBot, a withdrawn /28'               => array( 'ClaudeBot', '160.79.106.20', '', array(), 'failed' ),
			'ClaudeBot, another withdrawn prefix'      => array( 'ClaudeBot', '16.58.26.69', '', array(), 'failed' ),
			// OpenAI widened 9.129.0.0/17 to /16 in the same refresh; this address is inside the
			// new prefix and outside the old one, so it pins the widening rather than the file.
			'ChatGPT-User, inside the widened /16'     => array( 'ChatGPT-User', '9.129.200.5', '', array(), 'verified' ),
			'Baiduspider, raw user-agent'              => array( '(compatible; Baiduspider/2.0; +http://www.baidu.com/search/spider.html)', '116.179.32.145', 'baiduspider-116-179-32-145.crawl.baidu.com', array( '116.179.32.145' ), 'verified' ),
			'Baiduspider, documented baidu.jp'         => array( 'Baiduspider', self::ELSEWHERE, 'crawl.baidu.jp', array( self::ELSEWHERE ), 'verified' ),
			'Baiduspider, reverse without forward'     => array( 'Baiduspider', '116.179.32.145', 'baiduspider-116-179-32-145.crawl.baidu.com', array( '203.0.113.9' ), 'failed' ),
			'coccocbot-image, raw user-agent'          => array( '(compatible; coccocbot-image/1.0; +http://help.coccoc.com/searchengine)', '103.131.71.188', 'bot-103-131-71-188.coccoc.com', array( '103.131.71.188' ), 'verified' ),
			'FindFiles, raw user-agent'                => array( 'FindFiles.net/1.0 (compatible; +https://findfiles.net/bot)', '65.21.31.180', 'bot.findfiles.net', array( '65.21.31.180' ), 'verified' ),
			// The suffix is the bot's own host, not the bare domain.
			'FindFiles, another findfiles.net host'    => array( 'FindFiles', '65.21.31.180', 'www.findfiles.net', array( '65.21.31.180' ), 'failed' ),
			'Iframely, raw user-agent'                 => array( 'Iframely/1.3.1 (+https://iframely.com/docs/about) Atlassian', '34.224.178.127', 'web-34-224-178-127.iframely.com', array( '34.224.178.127' ), 'verified' ),
			'Iframely, reduced to its network'         => array( 'Iframely', '18.210.2.0', '', array(), 'unverifiable' ),
			'crawl-engine, raw user-agent'             => array( 'crawl-engine/0.1 (+https://abuse.creasource.dev/; abuse-report@creasource.dev)', '146.59.197.253', 'crawler.creasource.dev', array( '146.59.197.253' ), 'verified' ),
			'crawl-engine, another creasource host'    => array( 'crawl-engine', '146.59.197.253', 'www.creasource.dev', array( '146.59.197.253' ), 'failed' ),
			// Without the disclosure nothing is claimed, so nothing can be accused.
			'crawl-engine without its domain'          => array( 'crawl-engine/2.0', self::ELSEWHERE, 'host.attacker.example', array( self::ELSEWHERE ), 'unclaimed' ),
			'Amzn-SearchBot, a listed address'         => array( 'Amzn-SearchBot', '100.25.30.152', '', array(), 'verified' ),
			'Amzn-SearchBot, raw user-agent'           => array( 'AppleWebKit/537.36 (KHTML, like Gecko; compatible; Amzn-SearchBot/0.1) Chrome/11', '98.95.56.98', '', array(), 'verified' ),
			'Amzn-SearchBot, one address over'         => array( 'Amzn-SearchBot', '100.25.30.153', '', array(), 'failed' ),
			// Range-only. Amazonbot's suffix must never vouch for it, and must not be what it is
			// judged against: a genuine Amazonbot host is still a range miss for this name.
			'Amzn-SearchBot is not judged as Amazonbot' => array( 'Amzn-SearchBot', '3.82.67.225', 'crawl-3-82-67-225.crawl.amazonbot.amazon', array( '3.82.67.225' ), 'failed' ),
			'Amazonbot is still judged by its suffix'  => array( 'Amazonbot', '3.82.67.225', 'crawl-3-82-67-225.crawl.amazonbot.amazon', array( '3.82.67.225' ), 'verified' ),
			'Amzn-SearchBot, reduced to its network'   => array( 'Amzn-SearchBot', '52.6.231.0', '', array(), 'unverifiable' ),
			'IsonSearchBot is recognise-only'          => array( 'IsonSearchBot', '103.121.17.220', '', array(), 'unverifiable' ),
			'Website-Toolkit is recognise-only'        => array( 'Website-Toolkit', '167.233.53.60', '', array(), 'unverifiable' ),
			'LivelapBot is recognise-only'             => array( 'LivelapBot', '188.165.235.184', '', array(), 'unverifiable' ),
			'RankMath Link Checker is recognise-only'  => array( 'RankMath Link Checker', '82.197.83.229', '', array(), 'unverifiable' ),
			'WPMU DEV checker is recognise-only'       => array( 'WPMU DEV Broken Link Checker', self::ELSEWHERE, '', array(), 'unverifiable' ),
			'AgentReadyScanner is recognise-only'      => array( 'AgentReadyScanner/0.1 (+https://github.com/elementor/apps-is-agent-ready-cf-work', '2a06:98c0:3600::103', '', array(), 'unverifiable' ),
			'AgentReadyScanner/1.0 claims nothing'     => array( 'AgentReadyScanner/1.0', '2a06:98c0:3600::103', '', array(), 'unclaimed' ),
		);
	}

	/**
	 * The label written at record time, from the full user-agent each bot actually sends. This is
	 * the other half of the stored-shape rule: the cases above read a stored value, these produce
	 * one.
	 *
	 * @param string $ua       Raw user-agent.
	 * @param string $expected Expected stored label.
	 */
	#[DataProvider( 'storedLabels' )]
	public function test_label_for_user_agent( string $ua, string $expected ): void {
		$this->assertSame( $expected, MMSAR_Agent_Log::label_for( $ua ), sprintf( 'Wrong stored label for %s', $ua ) );
	}

	/**
	 * @return array<string, array{0:string,1:string}>
	 */
	public static function storedLabels(): array {
		return array(
			'CensysInspect'      => array( 'Mozilla/5.0 (compatible; CensysInspect/1.1; +https://about.censys.io/)', 'CensysInspect' ),
			'Cortex Xpanse'      => array( 'Hello from Palo Alto Networks, find out more about our scans in https://docs-cortex.paloaltonetworks.com/r/1/Cortex-Xpanse/Scanning-activity', 'Cortex Xpanse (Palo Alto Networks)' ),
			'l9scan'             => array( 'Mozilla/5.0 (l9scan/2.0.93e2733313e2935313e2236313; +https://leakix.net)', 'l9scan' ),
			'archive.org_bot'    => array( 'Mozilla/5.0 (compatible; archive.org_bot +http://archive.org/details/archive.org_bot) Zeno/abc warc/v0.8', 'archive.org_bot' ),
			'YandexBot'          => array( 'Mozilla/5.0 (compatible; YandexBot/3.0; +http://yandex.com/bots)', 'YandexBot' ),
			'AgentTrustBot'      => array( 'AgentTrustBot/1.0 (+https://agenttru.st/crawler; purpose=AI Agent Discovery; contact=admin@agenttru.st)', 'AgentTrustBot' ),
			'fyndbot'            => array( 'fyndbot (robots; https://fynd.bot)', 'fyndbot' ),
			'TheWebReport'       => array( 'TheWebReport/1.0; +https://theweb.report', 'TheWebReport' ),
			'ntu-sa-crawler'     => array( 'ntu-sa-crawler/1.0 (NTU IM academic course project; contact: r14725023@ntu.edu.tw)', 'ntu-sa-crawler' ),
			'YaK'                => array( 'Mozilla/5.0 (compatible; YaK/1.0; http://linkfluence.com/; bot@linkfluence.com)', 'YaK' ),
			'um-LN'              => array( 'Mozilla/5.0 (compatible; um-LN/1.0; https://www.ubermetrics-technologies.com/; Windows NT 6.1; Win64; x64)', 'um-LN' ),
			// Unguarded, this would be labelled YaK and kept at full address.
			'Kayak falls through' => array( 'KayakBot/1.0 (+https://www.kayak.com/bot)', 'KayakBot/1.0 (+https://www.kayak.com/bot)' ),
			// Added 1.50.0.
			'Qwantbot'           => array( 'Mozilla/5.0 (compatible; Qwantbot/1.0; +https://help.qwant.com/bot/)', 'Qwantbot' ),
			'Qwantbot-news'      => array( 'Qwantbot-news/2.0', 'Qwantbot' ),
			'DataForSeoBot'      => array( 'Mozilla/5.0 (compatible; DataForSeoBot/1.0; +https://dataforseo.com/dataforseo-bot)', 'DataForSeoBot' ),
			'LohiSoftBot, email' => array( 'LohiSoftBot/1.0 (+message@lohisoft.com)', 'LohiSoftBot' ),
			'PoweredByBot'       => array( 'PoweredByBot/1.0 (+https://poweredby.keywordseverywhere.com/bot)', 'PoweredByBot' ),
			'PoweredByBot, unguarded falls through' => array( 'PoweredByBot/1.0 (+https://example.com/bot)', 'PoweredByBot/1.0 (+https://example.com/bot)' ),
			'DomainStatsBot'     => array( 'DomainStatsBot/1.0 (https://domainstats.com/pages/our-bot)', 'DomainStatsBot' ),
			'QlyzeBot'           => array( 'Mozilla/5.0 (compatible; QlyzeBot/1.0; +https://app.qlyze.io/bot)', 'QlyzeBot' ),
			'MapTheNetBot'       => array( 'MapTheNetBot/1.0 (+https://www.mapthenet.org/bot)', 'MapTheNetBot' ),
			// The per-customer identifier is dropped: the label names the product, not the customer.
			'Amazon Quick'       => array( 'amazon-Quick-on-behalf-of-3f2b9c1e-8d4a-4f6b-9a2e-7c5d1e0b4a93', 'Amazon Quick (amazon-Quick-on-behalf-of)' ),
			'Micro.blog'         => array( 'Micro.blog/2.1', 'Micro.blog' ),
			// Added 1.54.0.
			'KnownGood-Verifier' => array( 'KnownGood-Verifier/0.3 (+https://knowngood.sh/bot)', 'KnownGood-Verifier' ),
			'Inoreader'          => array( 'Inoreader/1.0 (+http://www.inoreader.com/feed-fetcher; 2 subscribers; )', 'Inoreader' ),
			'CaelLabSearchSpider' => array( 'Mozilla/5.0 (compatible; CaelLabSearchSpider/1.0; +https://caellab.click/bot)', 'CaelLabSearchSpider' ),
			'SEOJuice-SearchBot' => array( 'SEOJuice-SearchBot/1.0 (+https://seojuice.io/bot)', 'SEOJuice-SearchBot' ),
			'Dataprovider.com'   => array( 'Mozilla/5.0 (compatible; Dataprovider.com)', 'Dataprovider.com' ),
			'Feedly'             => array( 'Feedly/1.0 (+http://www.feedly.com/fetcher.html; 3 subscribers; )', 'Feedly' ),
			'Miniroll'           => array( 'Miniroll/1.0 (https://www.miniroll.app)', 'Miniroll' ),
			'Quest'              => array( 'Quest/1.0 (+https://plus.qwertious.org/quest; educational scraper)', 'Quest' ),
			// Unguarded, both of these would be labelled Quest and kept at full address. Friendica's is
			// cut at 80 characters, the ordinary rule for an unrecognised user-agent.
			'Friendica falls through' => array( 'Friendica/2026.05 DatabaseVersion/1595 Request/ContentTypeChecker/1 +https://friendica.example', 'Friendica/2026.05 DatabaseVersion/1595 Request/ContentTypeChecker/1 +https://fri' ),
			'python-requests falls through' => array( 'python-requests/2.32.3', 'python-requests/2.32.3' ),
			// Added 1.58.0. Full user-agents, as each bot sends them before the 80-character cut.
			'IbouBot'            => array( 'Mozilla/5.0 (compatible; IbouBot/1.0; +bot@ibou.io; +https://ibou.io/iboubot.html)', 'IbouBot' ),
			'Baiduspider'        => array( 'Mozilla/5.0 (compatible; Baiduspider/2.0; +http://www.baidu.com/search/spider.html)', 'Baiduspider' ),
			'Baiduspider-image'  => array( 'Baiduspider-image+(+http://www.baidu.com/search/spider.htm)', 'Baiduspider' ),
			'coccocbot-web'      => array( 'Mozilla/5.0 (compatible; coccocbot-web/1.0; +http://help.coccoc.com/searchengine)', 'coccocbot' ),
			'FindFiles'          => array( 'FindFiles.net/1.0 (compatible; +https://findfiles.net/bot)', 'FindFiles' ),
			'FindFiles, unguarded falls through' => array( 'FindFiles/1.0', 'FindFiles/1.0' ),
			// The customer's name is dropped with the rest of the user-agent.
			'Iframely'           => array( 'Iframely/1.3.1 (+https://iframely.com/docs/about) Atlassian', 'Iframely' ),
			'crawl-engine'       => array( 'crawl-engine/0.1 (+https://abuse.creasource.dev/; abuse-report@creasource.dev)', 'crawl-engine' ),
			'crawl-engine, unguarded falls through' => array( 'crawl-engine/2.0', 'crawl-engine/2.0' ),
			'Amzn-SearchBot'     => array( 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; Amzn-SearchBot/0.1) Chrome/119.0.6045.214 Safari/537.36', 'Amzn-SearchBot' ),
			'IsonSearchBot'      => array( 'IsonSearchBot/1.0 (+https://search.isonai.com/bot)', 'IsonSearchBot' ),
			'Website-Toolkit'    => array( 'Mozilla/5.0 (compatible; Website-Toolkit2.0; +https://website-toolkit.co.uk/crawler)', 'Website-Toolkit' ),
			'LivelapBot'         => array( 'LivelapBot/0.2 (http://site.livelap.com/crawler)', 'LivelapBot' ),
			'RankMath Link Checker' => array( 'RankMath Link Checker/1.0 (+https://rankmath.com)', 'RankMath Link Checker' ),
			'WPMU DEV checker'   => array( 'WPMU DEV Broken Link Checker Local Engine', 'WPMU DEV Broken Link Checker' ),
			'AgentReadyScanner'  => array( 'AgentReadyScanner/0.1 (+https://github.com/elementor/apps-is-agent-ready-cf-worker)', 'AgentReadyScanner' ),
			'AgentReadyScanner/1.0 falls through' => array( 'AgentReadyScanner/1.0', 'AgentReadyScanner/1.0' ),
			'empty is unknown'    => array( '', 'unknown' ),
		);
	}

	/**
	 * Every stored label still names what it matched.
	 *
	 * Verification and categorisation re-derive the claim from the stored value by substring, so a
	 * label that dropped its key would be recognised at write time and read as unclaimed forever
	 * after — with its address kept in full and nothing ever checking it.
	 */
	public function test_every_stored_label_resolves_to_its_name(): void {
		foreach ( MMSAR_Agent_Log::AGENT_LABELS as $name => $label ) {
			$this->assertContains( $name, MMSAR_Agent_Log::AGENTS, sprintf( '%s has a label but is not recognised', $name ) );
			$this->assertSame( $name, MMSAR_Agent_Log_Verify::claimed_name( $label ), sprintf( 'Stored label "%s" does not claim %s', $label, $name ) );
		}
	}
}
