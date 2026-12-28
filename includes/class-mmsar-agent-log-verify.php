<?php
/**
 * Verifies that an agent log entry's claimed crawler identity is genuine.
 *
 * The `agent` column is whatever the caller put in its `User-Agent`, and on this site that has been
 * measurably forged: three IPs each rotated through five or more AI-crawler identities within
 * seconds, and every 404 attributed to GPTBot came from an address OpenAI does not publish. A log
 * of what visitors said they were is a different thing from a log of who they were, and only the
 * second one answers "do AI agents use these surfaces".
 *
 * Two methods, because the operators are split on which they publish:
 *
 * - **Forward-confirmed reverse DNS.** Reverse-lookup the IP to a hostname, forward-lookup that
 *   hostname, require it to resolve back to the same IP, then require the hostname to sit under a
 *   suffix the claimed operator owns. A `User-Agent` is free to forge; an rDNS record under
 *   someone else's domain is not. Google, Apple, Amazon and Microsoft document this.
 * - **Published IP ranges.** Anthropic, OpenAI, Perplexity and DuckDuckGo publish no rDNS for their
 *   crawlers at all — a genuine ClaudeBot address and a genuine GPTBot address both have no reverse
 *   record, so FCrDNS returns no evidence either way for exactly the operators this log cares most
 *   about. For them the range file is the only method documented, and it is decisive in both
 *   directions.
 *
 * No DNS lookup here ever runs while serving a visitor. See run_batch() for why, and for where it
 * does. The one thing that does run while a request is logged is verdict_at_record(), which reads
 * the stored name and address and nothing else: no lookup, no range file.
 *
 * @package Make_My_Site_Agent_Ready
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * MMSAR agent log identity verification.
 */
class MMSAR_Agent_Log_Verify {

	/**
	 * Verdicts. Stored in the `verified` column; every one of them is a distinct piece of news.
	 *
	 * `unverifiable` and `nodns` are deliberately not folded into `failed`. Collapsing them would
	 * manufacture an accusation of spoofing out of missing data, which is the exact failure this
	 * feature exists to correct.
	 */
	const PENDING      = '';
	const VERIFIED     = 'verified';
	const FAILED       = 'failed';
	const UNVERIFIABLE = 'unverifiable';
	const UNCLAIMED    = 'unclaimed';
	const NODNS        = 'nodns';

	/**
	 * A user-run client of a crawler name — Claude Code sending Claude-User from someone's laptop.
	 *
	 * Distinct from `unverifiable` on purpose. That verdict means "this release has no method for
	 * the operator", and Claude-User *has* one: the range file. Filing a user-run client there would
	 * make it re-checkable, a re-check would judge it against the range again, and it would come back
	 * `failed` — the loop 1.24.2 to 1.24.4 spent three releases escaping. `client` says what is true:
	 * the request came from software a person runs, and no published method can ever confirm it.
	 * Not an accusation, and not an endorsement either; the token it rests on can be forged.
	 */
	const CLIENT = 'client';

	/**
	 * Distinct IPs resolved per trickle pass, when someone opens the log or reads the ability.
	 */
	const TRICKLE_IPS = 10;

	/**
	 * Wall-clock budget for a trickle pass, in seconds.
	 */
	const TRICKLE_BUDGET = 1.0;

	/**
	 * Distinct IPs resolved per press of "Verify now".
	 */
	const BUTTON_IPS = 200;

	/**
	 * Wall-clock budget for a "Verify now" pass, in seconds.
	 */
	const BUTTON_BUDGET = 20.0;

	/**
	 * Distinct IPs resolved per hourly background pass (1.77.0).
	 *
	 * Sized from miriamschwab.me's log, about a thousand rows a day: once the rows that need no
	 * lookup are settled without one, a few dozen addresses a day are left that need DNS, so fifty an
	 * hour clears a day's worth in one run and a refresh-sized backlog within a few hours.
	 */
	const CRON_IPS = 50;

	/**
	 * Wall-clock budget for the hourly background pass, in seconds.
	 */
	const CRON_BUDGET = 15.0;

	/**
	 * Smallest pass budget that also checks Web Bot Auth signatures, in seconds: the hourly check and
	 * the buttons, not the trickle.
	 */
	const SIGNATURE_MIN_BUDGET = 10.0;

	/**
	 * Most distinct (ip, agent) pairs one pass looks at, lookups or not.
	 *
	 * Pairs that need no DNS cost nothing but a database write, so they no longer count against a
	 * pass's IP limit (1.77.0). This caps how many one pass may walk through on the way to its
	 * lookups, so a pass is still bounded when nearly everything pending is free.
	 */
	const SCAN_PAIRS = 500;

	/**
	 * The WP-Cron hook for the hourly background pass (1.77.0).
	 */
	const CRON_HOOK = 'mmsar_agent_log_verify';

	/**
	 * Most `nodns` retries one pass makes (1.77.0).
	 *
	 * A retry is usually an address with no reverse record, and on live those lookups block for 20
	 * to 30 seconds each. Waiting rows are taken first; this keeps the retries that follow them from
	 * turning one pass into minutes when the budget check cannot cut a single blocking call short.
	 */
	const RETRY_MAX = 3;

	/**
	 * Option recording the last hourly pass (1.77.0): when it started and finished, and what it did.
	 *
	 * Written once as the pass starts and again when it ends, so a pass that died part-way (a host
	 * limit, a fatal) shows as started and never finished rather than as nothing at all.
	 */
	const LAST_RUN_OPTION = 'mmsar_agent_log_verify_last';

	/**
	 * How long a decided verdict is cached against its IP.
	 *
	 * IP assignments are reused, so this is not forever. A week is short enough that a reassigned
	 * address is re-judged within a sensible window and long enough that a crawler returning daily
	 * costs no lookups at all.
	 */
	const CACHE_TTL = WEEK_IN_SECONDS;

	/**
	 * How long a `nodns` row waits before the ordinary verification pass picks it up again.
	 *
	 * `nodns` is documented as the retryable verdict, and until 1.24.4 nothing actually retried it:
	 * `run_batch()` only ever looked at rows in the pending state, so the promise was kept by a
	 * button a person had to press. That is the wrong shape — it put a permanent call to action on
	 * screen for a condition that resolves itself or does not, and on a row whose address has no
	 * reverse record it could never come to anything.
	 *
	 * A day is long enough that a dead address costs one lookup between daily visits to the screen,
	 * and short enough that a genuine resolver outage is repaired without anybody noticing it
	 * happened.
	 */
	const RETRY_NODNS_AFTER = DAY_IN_SECONDS;

	/**
	 * How long an undecided (`nodns`) result is cached.
	 *
	 * Much shorter than a verdict, because a resolver that was unavailable for one request is the
	 * likeliest cause and freezing that answer for a week would turn a blip into a permanent
	 * non-answer. This is the one verdict that is meant to be retried.
	 */
	const NODNS_TTL = HOUR_IN_SECONDS;

	/**
	 * Reverse-DNS hostname suffixes each operator publishes for its crawlers.
	 *
	 * Confirmed on 2026-09-03 two ways, as the spec for this work insisted: against the operator's
	 * own crawler documentation, and by resolving addresses from this site's live log and reading
	 * what came back. `66.249.68.2` reverses to `crawl-66-249-68-2.googlebot.com` and that name
	 * forward-resolves to `66.249.68.2`, so the Google entry is proven end to end rather than
	 * remembered. `amazonbot.amazon`, `applebot.apple.com` and `search.msn.com` are all real
	 * delegated zones served by their operator's own nameservers.
	 *
	 * An agent absent from this map and absent from the range data yields `unverifiable`, which is
	 * honest and harmless. A *wrong* entry yields confident `failed` verdicts against real
	 * crawlers, which is worse than having no feature — so add an entry only once its suffix has
	 * been confirmed the same two ways.
	 *
	 * Note what is deliberately not here. `crawl.claude.com` has no SOA and no A record, and
	 * Anthropic's own crawler documentation points at a range file instead; it was in the brief for
	 * this work and it does not exist. **DuckAssistBot was here in 1.24.0 and was removed in
	 * 1.24.1** — live data settled it: all 13 of its requests came from Azure addresses with no PTR
	 * record at all, and DuckDuckGo publishes `duckassistbot.json` instead, which covers all 13. A
	 * `duckduckgo.com` zone existing is not evidence the crawler uses it, which is the same mistake
	 * `crawl.claude.com` was.
	 *
	 * Two entries here are unexercised by this site's log and rest on operator documentation alone:
	 * `Applebot`/`Applebot-Extended` and `bingbot`. Both operators have documented FCrDNS for years,
	 * so they are kept — but if either ever produces a run of `nodns` the way DuckAssistBot did,
	 * check for a range file before assuming the resolver is at fault.
	 */
	const VERIFY_HOSTS = array(
		// Google — https://developers.google.com/search/docs/crawling-indexing/verifying-googlebot.
		'GoogleOther'                         => array( 'googlebot.com', 'google.com', 'googleusercontent.com' ),
		'Google-Extended'                     => array( 'googlebot.com', 'google.com', 'googleusercontent.com' ),
		'Googlebot'                           => array( 'googlebot.com', 'google.com' ),
		// Google's user-triggered fetchers (1.62.0) —
		// https://developers.google.com/crawling/docs/crawlers-fetchers/google-user-triggered-fetchers.
		// Google documents two masks for them, `google-proxy-*.google.com` (user-owned) and
		// `*.gae.googleusercontent.com` (Google-owned), and **not** googlebot.com, which is why
		// these carry two suffixes where GoogleOther carries three. Confirmed 2026-10-08 on all
		// four addresses in this site's log: 66.102.9.230, 66.102.9.231, 74.125.208.225 and
		// 74.125.208.227 reverse to google-proxy-<octets>.google.com and forward-confirm. The
		// matching range file (user-triggered-fetchers-google.json) holds all four but is not
		// bundled, for the reason given at AhrefsBot.
		'Google-GeminiNotebook'               => array( 'google.com', 'googleusercontent.com' ),
		'Google-NotebookLM'                   => array( 'google.com', 'googleusercontent.com' ),
		'Google-Read-Aloud'                   => array( 'google.com', 'googleusercontent.com' ),
		// Apple — https://support.apple.com/en-us/119829.
		'Applebot-Extended'                   => array( 'applebot.apple.com' ),
		'Applebot'                            => array( 'applebot.apple.com' ),
		// Amazon — https://developer.amazon.com/amazonbot.
		'Amazonbot'                           => array( 'crawl.amazonbot.amazon' ),
		// Microsoft — https://www.bing.com/webmasters/help/verifying-bingbot-2195837f.
		'bingbot'                             => array( 'search.msn.com' ),
		// Perplexity documents both methods; the range data below covers it as well.
		'PerplexityBot'                       => array( 'perplexity.ai', 'perplexity.com' ),
		'Perplexity-User'                     => array( 'perplexity.ai', 'perplexity.com' ),
		// Ahrefs — https://ahrefs.com/robot/. Confirmed 2026-09-14 on two addresses from this site's
		// log: proxy-de002-cip10.ahrefs.net and proxy-de009-cip8.ahrefs.net, both forward-confirmed.
		// Ahrefs also publishes a range API; it is deliberately not bundled, because a stale range
		// file turns a range miss on a PTR-less address into `failed`, and rDNS is proven here.
		'AhrefsBot'                           => array( 'ahrefs.com', 'ahrefs.net' ),
		// Common Crawl — https://commoncrawl.org/ccbot. Documents both methods, so CCBot is in
		// VERIFY_RANGES too and the range is tested first. Confirmed 2026-09-14 against three
		// addresses from the published list: 18.97.14.84, 18.97.9.170 and 3.41.188.34 all resolve
		// under crawl.commoncrawl.org and forward-confirm. **IPv4 only** — Common Crawl states
		// plainly that CCBot has no reverse DNS over IPv6, which is why the range group carries a
		// v6 prefix and why resolve_verdict()'s range-first order is load-bearing here rather than
		// incidental: an IPv6 caller is settled by the range or not at all.
		'CCBot'                               => array( 'crawl.commoncrawl.org' ),
		// Babbar — https://www.babbar.tech/crawler. Confirmed 2026-09-14: c187.babbar.eu and
		// c188.babbar.eu, both forward-confirmed. Its range file dates from 2024-10 and is not used,
		// for the same reason as Ahrefs'.
		'Barkrowler'                          => array( 'babbar.eu' ),
		// Huawei — https://aspiegel.com/petalbot. Documents forward-confirmed reverse DNS as the
		// check and publishes no ranges, so this suffix list is the only evidence a PetalBot row
		// can be settled by. **Both suffixes are documented**, and the live one is the newer:
		// confirmed 2026-09-14 on 114.119.144.17 from this site's log, which resolves to
		// petalbot-114-119-144-17.petalsearch.com and forward-confirms. `aspiegel.com` is kept
		// because Huawei still documents it — Aspiegel SE is the Huawei subsidiary the crawler was
		// registered under, and dropping the older suffix would fail a caller Huawei still vouches
		// for. This closes the 1.41.0 open item, which recorded the suffix as aspiegel.com alone;
		// the address that finally arrived was under the other one.
		'PetalBot'                            => array( 'petalsearch.com', 'aspiegel.com' ),
		// You.com — https://you.com/docs/youbot. Documents both methods, so YouBot is in
		// VERIFY_RANGES too and the range is tested first. The published hostname pattern is
		// `youbot-{octets}.search.you.com`; confirmed 2026-09-14 on 68.67.112.111 from this site's
		// log, which resolves to youbot-68-67-112-111.search.you.com, forward-confirms, and sits
		// inside the published /24.
		//
		// This one earns its entry twice over, because the same name arrived forged: 34.139.213.96
		// also claimed YouBot, resolves to googleusercontent.com, and additionally claimed
		// cohere-ai in the same window. Before this entry both rows read `unverifiable` and were
		// indistinguishable. They no longer are.
		'YouBot'                              => array( 'search.you.com' ),
		// Added 1.46.0. Each confirmed the two ways this map requires.
		//
		// Censys — https://about.censys.io/. Censys documents the scanning and publishes subnets
		// for opt-out, but names no rDNS convention on that page; the suffix is what three live
		// addresses from this site's log resolved to and forward-confirmed (bot-watch, 2026-09-18).
		// Weaker footing than an operator-documented suffix, noted here for that reason.
		'CensysInspect'                       => array( 'censys-scanner.com' ),
		// LeakIX — https://leakix.net/about. Confirmed 2026-09-22 on 165.227.39.235 and
		// 209.97.180.8 from this site's log: c53df711d7.scan.leakix.org and
		// a0d8574844.scan.leakix.org, both forward-confirmed.
		'l9scan'                              => array( 'leakix.org' ),
		// Internet Archive — https://archive.org/details/archive.org_bot. Confirmed on the one
		// address in this site's log, k8s-worker-711100.ca.archive.org, forward-confirmed
		// (bot-watch, 2026-09-18).
		'archive.org_bot'                     => array( 'archive.org' ),
		// Yandex — https://yandex.com/support/webmaster/en/robot-workings/check-yandex-robots, which
		// documents all three. Confirmed 2026-09-22 on four addresses from this site's log —
		// 213.180.203.245, 87.250.224.245, 87.250.224.248 and 95.108.213.163 — each reversing to
		// *.spider.yandex.com and forward-confirming. yandex.net and yandex.ru are unexercised
		// here and rest on the documentation, like bingbot above.
		'YandexBot'                           => array( 'yandex.com', 'yandex.net', 'yandex.ru' ),
		// Added 1.50.0. Each confirmed the two ways this map requires, re-checked 2026-09-24.
		//
		// Qwant — https://help.qwant.com/bot/. Confirmed on 194.187.171.138 and 194.187.171.164:
		// qwantbot-138-171-187-194.qwant.com and qwantbot-164-171-187-194.qwant.com, both
		// forward-confirmed.
		'Qwantbot'                            => array( 'qwant.com' ),
		// DataForSEO — https://dataforseo.com/dataforseo-bot, which documents the mask
		// crawling-gateway-*.dataforseo.com. Confirmed on 136.243.228.198:
		// crawling-gateway-136-243-228-198.dataforseo.com, forward-confirmed. The same page
		// publishes IPv4 /29s and IPv6 /64s; they are deliberately not bundled, for the Ahrefs
		// reason above, since rDNS is proven here.
		'DataForSeoBot'                       => array( 'dataforseo.com' ),
		// LohiSoft — https://lohisoft.com/bot. Confirmed on 79.139.58.98: crawler1.bot.lohisoft.com,
		// forward-confirmed. The documented suffix is bot.lohisoft.com, and the bare domain is not
		// used: it would accept any host the operator names under lohisoft.com.
		'LohiSoftBot'                         => array( 'bot.lohisoft.com' ),
		// Keywords Everywhere — https://poweredby.keywordseverywhere.com/bot, which lists crawl2,
		// crawl4 and crawl5. Confirmed on 172.235.150.244: crawl5.poweredby.keywordseverywhere.com,
		// forward-confirmed.
		'PoweredByBot'                        => array( 'poweredby.keywordseverywhere.com' ),
		// Added 1.58.0. Each confirmed the two ways this map requires on 2026-10-05, against every
		// full address the live log held for the name, not a sample. Through public resolvers: the
		// local one timed out on almost everything that day, which reads like missing records.
		//
		// Ibou — https://ibou.io/iboubot.html. 46 of 46 addresses, c###.ibou.io, all
		// forward-confirmed. Its range file (one /24, dated 2025-07-25) is not used, for the Ahrefs
		// reason above.
		'IbouBot'                             => array( 'ibou.io' ),
		// Baidu — http://help.baidu.com/question?prod_id=99&class=0&id=3001, which names both
		// suffixes. 9 of 9 addresses, *.crawl.baidu.com, forward-confirmed. baidu.jp is unexercised
		// here and rests on the documentation, like bingbot above.
		'Baiduspider'                         => array( 'baidu.com', 'baidu.jp' ),
		// Cốc Cốc — https://coccoc.com/search/console/coc-coc-robots ("hostname must end with
		// '.coccoc.com'"). 9 of 9 addresses, bot-*.coccoc.com, forward-confirmed.
		'coccocbot'                           => array( 'coccoc.com' ),
		// FindFiles — https://findfiles.net/en/bot. The one address, 65.21.31.180, reverses to
		// bot.findfiles.net and forward-confirms. The full host, not the bare domain, as with
		// LohiSoftBot.
		'FindFiles'                           => array( 'bot.findfiles.net' ),
		// Iframely — https://iframely.com/docs/allowlisting, which documents this, IP lists and
		// Web Bot Auth. 2 of 2 full addresses, web-*.iframely.com, forward-confirmed; the third row
		// is stored at network precision. The IP lists are not bundled, since rDNS is proven.
		'Iframely'                            => array( 'iframely.com' ),
		// creasource.dev — https://abuse.creasource.dev/, which documents FCrDNS for one dedicated
		// address. 146.59.197.253 reverses to crawler.creasource.dev and forward-confirms; the other
		// row is stored at network precision. The full host, not the bare domain.
		'crawl-engine'                        => array( 'crawler.creasource.dev' ),
		// Added 1.66.0 — https://www.ibou.com/crawlers.html, which documents the suffix as
		// "ibou.io (forward-confirmed)" and tells a verifier to resolve the hostname back and check
		// it returns the address it started from. Re-checked 2026-10-21 against ibou's own published
		// range file (ibousearch-ip-ranges.json, creationTime 2026-09-28, one IPv4 /24 and one IPv6
		// /44): every one of the 254 addresses in 188.241.38.0/24 that has a PTR resolves under
		// ibou.io, as `c40` plus the zero-padded last octet, and eight sampled hosts forward-confirm.
		// Nothing in the /24 resolves anywhere else. The range file is deliberately not bundled, for
		// the Ahrefs reason above and to follow IbouBot, whose own list is unused: rDNS is proven
		// here, and a stale bundled range turns a range miss on a PTR-less address into `failed`.
		'ibou-search'                         => array( 'ibou.io' ),
		// Added 1.73.0. Each re-confirmed the two ways this map requires on 2026-11-10, on addresses
		// from the live log, through 1.1.1.1.
		//
		// Google's special-case crawlers —
		// https://developers.google.com/search/docs/crawling-indexing/google-special-case-crawlers,
		// mask rate-limited-proxy-*.google.com. 2 of 2 logged addresses (74.125.151.102 and .103)
		// reverse to rate-limited-proxy-….google.com and forward-confirm. googlebot.com is not
		// documented for these crawlers and is not entered. Google's special-crawlers.json is not
		// bundled, for the Ahrefs reason above.
		'AdsBot-Google'                       => array( 'google.com' ),
		// River AI — https://river.ai/bot. 32.195.253.200 and 52.72.41.255 reverse to
		// crawl-….bot.river.ai and forward-confirm. Its list is bundled as well (Miriam, 2026-11-10),
		// so a range miss falls through to this suffix. The full host, not the bare domain.
		'RiverBot'                            => array( 'bot.river.ai' ),
		// Lyrenth — https://lyrenth.com/bot ("forward-confirmed reverse DNS under lyrenth.com").
		// 138.201.157.96 and 46.224.73.201 reverse to crawler-<n>.lyrenth.com and forward-confirm.
		// Its list is bundled as well, as with RiverBot.
		'AIWebIndex'                          => array( 'lyrenth.com' ),
		// SeeMe AI — https://baken.dev/bakenbot. 213.239.220.146 reverses to bakenbot.baken.dev and
		// forward-confirms. The page lists one IPv4 and one IPv6 address, not as a file; rDNS covers
		// them.
		'BakenBot'                            => array( 'baken.dev' ),
		// Added 1.75.0. Google's testing tools. Google-InspectionTool is one of Google's common
		// crawlers and verifies as Googlebot does: both logged addresses (2026-11-12) reversed to
		// crawl-….googlebot.com and forward-confirmed on 2026-11-23. The retired Structured Data
		// Testing Tool name's one logged address (2026-11-17) reversed to google-proxy-….google.com
		// and forward-confirmed the same day, so it gets google.com only.
		'Google-InspectionTool'               => array( 'googlebot.com', 'google.com' ),
		'Google-Structured-Data-Testing-Tool' => array( 'google.com' ),
		// Added 1.76.0. LargerIO — https://larger.io/bot: the hostname must end in .larger.io and
		// resolve back to the same address. The logged address 51.38.13.188 reversed to
		// srv1-2.larger.io and forward-confirmed on 2026-11-30 (Cloudflare's resolver).
		'LargerioBot'                         => array( 'larger.io' ),
		// Added 1.77.0. Apryco — https://apryco.com/bot: its address reverses to
		// aprycobot-N.apryco.com and back. Since 2026-12-14 Apryco publishes one address and says it
		// connects only from it; that one reverses to aprycobot-1.apryco.com and forward-confirms. The
		// three it dropped now reverse to generic hosting names. Apryco's list is bundled as well, as
		// with RiverBot.
		'AprycoBot'                           => array( 'apryco.com' ),
		// Added 1.79.0, from the 2026-12-14 bot watch. Each suffix re-checked on 2026-12-14 through
		// Cloudflare's DNS-over-HTTPS on a current address from the live log (and, for WOXA, on all
		// six listed hosts): every one reversed under the suffix and forward-confirmed.
		// WOXA — https://woxa.com/bot: hosts end in .crawl.woxa.com. Its list is bundled as well.
		'WoxaSearch'                          => array( 'crawl.woxa.com' ),
		// Sockt — https://sockt.com/bot: one fixed address, reversing to socktbot.sockt.com. The
		// suffix covers it, so the one-address page needs no range group.
		'SocktBot'                            => array( 'sockt.com' ),
		// wwwdata.co — https://wwwdata.co/bot/: crawler1.wwwdata.co. Its list is bundled as well.
		'wwwdata-bot'                         => array( 'wwwdata.co' ),
		// Stripe — https://docs.stripe.com/stripebot-crawler: hosts under crawl.stripe.com. The
		// logged address reversed to crawl.stripe.com itself, which host_matches() accepts.
		'Stripebot'                           => array( 'crawl.stripe.com' ),
	);

	/**
	 * Further range groups that also verify a claimed agent, beyond its VERIFY_RANGES group.
	 *
	 * For an operator whose agent arrives from infrastructure that is not in its crawler file.
	 * Claude-User is the case: a person using a site through a Claude connector reaches it from
	 * Anthropic's published outbound range, which Anthropic keeps separate from its crawler list.
	 * A hit here verifies; a miss changes nothing, the agent's main group still decides.
	 */
	const EXTRA_RANGES = array(
		'Claude-User'  => array( 'anthropic-outbound' ),
		// Added 1.75.0 (Miriam, 2026-11-23). OpenAI's connector range, the counterpart of the line
		// above: a ChatGPT connector calling this site's MCP server comes from it. GPTBot and
		// OAI-SearchBot are deliberately absent, so a crawler claim from a connector address fails.
		'ChatGPT-User' => array( 'openai-outbound' ),
	);

	/**
	 * Which bundled range group, if any, covers each claimed agent.
	 *
	 * An agent listed here is verifiable by range. An agent listed here and *not* found in its
	 * group's prefixes is `failed`, not `unverifiable` — these operators publish the list precisely
	 * so that absence from it is meaningful.
	 */
	const VERIFY_RANGES = array(
		'DuckAssistBot'         => 'duckduckgo',
		'ClaudeBot'             => 'anthropic',
		'Claude-User'           => 'anthropic',
		'Claude-SearchBot'      => 'anthropic',
		'Anthropic-AI'          => 'anthropic',
		'GPTBot'                => 'openai',
		'OAI-SearchBot'         => 'openai',
		'ChatGPT-User'          => 'openai',
		'PerplexityBot'         => 'perplexity',
		'Perplexity-User'       => 'perplexity',
		'LinkupBot'             => 'linkup',
		'CCBot'                 => 'commoncrawl',
		// DuckDuckBot shares DuckAssistBot's group because DuckDuckGo publishes the same list for
		// both. See the note on that group in crawler-ranges.php. DuckDuckGo says reverse DNS is
		// unreliable for this crawler, so it has no suffix entry.
		'DuckDuckBot'           => 'duckduckgo',
		'SeznamBot'             => 'seznam',
		'MojeekBot'             => 'mojeek',
		'SERankingBacklinksBot' => 'seranking',
		'ShapBot'               => 'parallel',
		'SofyaBot'              => 'sofya',
		// You.com documents a reverse-DNS convention too, so a range miss falls through to the
		// suffix above rather than deciding — the same both-methods shape as CCBot and Perplexity.
		'YouBot'                => 'youcom',
		// Cortex Xpanse. Range-only: Palo Alto publishes no reverse DNS, and the two addresses in
		// this site's log have no PTR record.
		'Palo Alto Networks'    => 'xpanse',
		// Added 1.54.0. Both range-only, and every address the live log held for each was inside
		// its operator's list on 2026-09-29. Known Good's reverse DNS is AWS's; Inoreader documents
		// none.
		'KnownGood-Verifier'    => 'knowngood',
		'Inoreader'             => 'inoreader',
		// Added 1.58.0. Range-only: the addresses reverse to Amazon's generic compute-1 names, and
		// Amazonbot's crawl.amazonbot.amazon suffix belongs to a different bot. All 35 full
		// addresses the live log held were on Amazon's list on 2026-10-05. The list is single EC2
		// addresses and will churn, so a stale bundle reads a new real address as `failed`; Miriam
		// accepted that (2026-10-05). Refresh it at release time like the others.
		'Amzn-SearchBot'        => 'amazon-searchbot',
		// Added 1.63.0. Range-only: cl0q publishes one address and no reverse DNS, and the address
		// has no PTR record. Both cl0q-discovery rows on the live log were from it on 2026-10-13.
		// One address will churn the way Known Good's could; accepted on that precedent. cl0q-node
		// is deliberately absent: third parties run it, so it never comes from this address.
		'cl0q-crawler'          => 'cl0q',
		'cl0q-discovery'        => 'cl0q',
		'cl0q-favicon'          => 'cl0q',
		// Added 1.67.0. Range-only: Alpost documents one address and says bot.alpost.ch points to
		// it, which is a forward record, not a reverse-DNS method. The address's PTR read
		// bot.alpost.ch on 2026-10-22 and mx2.alpost.ch on 2026-10-23, so it is not a name the
		// operator keeps stable, and no suffix is entered (Miriam, 2026-10-23).
		'AlpostBot'             => 'alpost',
		// Added 1.68.0. Range-only: Kakao publishes eight /27s and no reverse-DNS method. The two
		// live requests from outside them were robots.txt fetches, and read `failed` (Miriam,
		// 2026-10-27).
		'KakaoBot'              => 'kakao',
		// Added 1.73.0. Every logged address for each name was inside its list on 2026-11-10:
		// HubSpot Crawler 7 of 7, 360Spider 5 of 5, RiverBot 4 of 4, AIWebIndex 9 of 9, KeenableBot
		// 15 of 15. HubSpot and 360 publish no reverse DNS; RiverBot and AIWebIndex have a suffix
		// above too, so a miss here falls through to it.
		'HubSpot Crawler'       => 'hubspot',
		'360Spider'             => 'qihoo360',
		'RiverBot'              => 'riverbot',
		'AIWebIndex'            => 'lyrenth',
		'KeenableBot'           => 'keenable',
		// Claude-Agent has a group of its own, kept apart from `anthropic` and `anthropic-outbound`:
		// Anthropic publishes it in a separate file (a SAIL file) for this one service, marked
		// exhaustive, and neither of the others is documented for it. Anthropic expects the file to
		// be re-read hourly; this plugin bundles it, so a new address reads `failed` until the next
		// refresh, and Re-check turns those rows `verified` once it ships (Miriam, 2026-11-10).
		'Claude-Agent'          => 'anthropic-agent',
		// Added 1.75.0. Google-Agent has a group of its own for the same reason as Claude-Agent: Google
		// documents user-triggered-agents.json for this one agent, and its other files for others.
		'Google-Agent'          => 'google-agent',
		// Added 1.75.0. Range-only, no reverse DNS documented. The one logged address was inside
		// Seobility's list on 2026-11-23. ethicrawl is deliberately absent: its one-address list
		// did not cover the address its only two logged requests came from (Miriam, 2026-11-23, dev.2).
		'SeobilityBot'          => 'seobility',
		// Added 1.77.0. Both lists re-read raw on 2026-12-08: four single addresses each, unchanged
		// since the 2026-12-07 bot watch. AprycoBot has a suffix above too, so a miss here falls
		// through to it. Epochal-Search is range-only: its addresses have no reverse DNS.
		'AprycoBot'             => 'apryco',
		'Epochal-Search'        => 'epochal',
		// Added 1.79.0 (Miriam, 2026-12-14: bundle both, as with AprycoBot). Both lists re-read raw
		// on 2026-12-14; the logged address of each was inside. Each has a suffix above too, so a
		// miss here falls through to reverse DNS.
		'WoxaSearch'            => 'woxa',
		'wwwdata-bot'           => 'wwwdata',
		// Added 1.80.0. All three lists read raw on 2026-12-28; every logged address of each was inside.
		// Range-only: MirendilBot's and SurfyBot's reverse DNS forward-confirms but neither operator
		// documents it, and DomainMetaDataBot's is its hosts' generic names (Miriam, 2026-12-28).
		'MirendilBot'           => 'mirendil',
		'SurfyBot'              => 'surfy',
		'DomainMetaDataBot'     => 'domainmetadata',
	);

	/**
	 * Memoized range data for this request.
	 *
	 * @var array|null
	 */
	private static $ranges = null;

	/**
	 * The rDNS suffix map, filtered.
	 *
	 * @return array<string, string[]> Claimed agent name => hostname suffixes.
	 */
	public static function verify_hosts() {
		/**
		 * Filters the reverse-DNS hostname suffixes accepted for each claimed crawler.
		 *
		 * Exists so a site owner can recognise an operator this release has never heard of, or one
		 * that changed its hostnames, without waiting for a plugin update. Matching is on the
		 * dot-bounded end of the hostname, so a suffix here can never be satisfied by a lookalike
		 * domain that merely contains it.
		 *
		 * @param array<string, string[]> $hosts Claimed agent name => list of hostname suffixes.
		 */
		return (array) apply_filters( 'mmsar_agent_log_verify_hosts', self::VERIFY_HOSTS );
	}

	/**
	 * The bundled published-range data, filtered.
	 *
	 * @return array<string, array{captured: string, v4: string[], v6: string[]}>
	 */
	public static function verify_ranges() {
		if ( null === self::$ranges ) {
			$data         = include __DIR__ . '/data/crawler-ranges.php';
			self::$ranges = is_array( $data ) ? $data : array();
		}

		/**
		 * Filters the published crawler IP ranges used for verification.
		 *
		 * The bundled data is a snapshot of each operator's own range file, so it ages. This is the
		 * escape hatch for that: a genuine crawler arriving from a prefix added after the snapshot
		 * would otherwise be recorded as `failed`, and adding it here fixes that without a release.
		 * Each group is `array( 'captured' => 'Y-m-d', 'v4' => array( CIDR, … ), 'v6' => array() )`.
		 *
		 * @param array $ranges Operator group => range data.
		 */
		return (array) apply_filters( 'mmsar_agent_log_verify_ranges', self::$ranges );
	}

	/**
	 * When the list that judges a claimed agent was first published, or '' when that does not apply.
	 *
	 * A published list says which addresses an operator uses now. It says nothing about a request
	 * made before the list existed, when the operator may have crawled from other addresses: Keenable
	 * did, and its earlier requests read `failed` against a list published weeks after them. So for
	 * a range group that records its list's creation date as `since`, a miss on a request logged
	 * before that moment is withheld rather than called a forgery (see apply_verdict()).
	 *
	 * Only for an agent judged by its list alone. One with a reverse-DNS suffix has a second,
	 * date-independent method, and its `failed` comes from that, so it stands.
	 *
	 * @param string $agent Agent value as stored in the log.
	 * @return string A UTC `Y-m-d H:i:s` moment, or ''.
	 */
	public static function list_since( $agent ) {
		$claimed = self::claimed_operator_key( $agent );
		if ( '' === $claimed || ! isset( self::VERIFY_RANGES[ $claimed ] ) ) {
			return '';
		}
		$hosts = self::verify_hosts();
		if ( ! empty( $hosts[ $claimed ] ) ) {
			return '';
		}
		$ranges = self::verify_ranges();
		$group  = self::VERIFY_RANGES[ $claimed ];
		$since  = isset( $ranges[ $group ]['since'] ) ? (string) $ranges[ $group ]['since'] : '';
		return 1 === preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $since ) ? $since : '';
	}

	/**
	 * The verdict to store for one row, given the verdict for its address and when it was logged.
	 *
	 * Pure. A `failed` on a row logged before the judging list existed becomes `unverifiable`; every
	 * other verdict is stored as it is. A `verified` stands whenever the row was logged: an address
	 * on the operator's own list is evidence for the request, whatever its date.
	 *
	 * @param string $verdict   Verdict for the address.
	 * @param string $since     From list_since(), '' when no date applies.
	 * @param string $logged_at The row's UTC `Y-m-d H:i:s`.
	 * @return string
	 */
	public static function verdict_for_row( $verdict, $since, $logged_at ) {
		if ( self::FAILED === $verdict && '' !== (string) $since && (string) $logged_at < (string) $since ) {
			return self::UNVERIFIABLE;
		}
		return (string) $verdict;
	}

	/**
	 * The oldest capture date across the bundled range groups.
	 *
	 * Reported alongside the verdicts rather than kept to ourselves: a `failed` verdict on a
	 * range-verified operator is only as trustworthy as the freshness of the list it was judged
	 * against, and a reader cannot weigh that without knowing the date.
	 *
	 * @return string A `Y-m-d` date, or an empty string when there is no range data.
	 */
	public static function ranges_captured() {
		$dates = array();
		foreach ( self::verify_ranges() as $group ) {
			if ( ! empty( $group['captured'] ) ) {
				$dates[] = (string) $group['captured'];
			}
		}
		if ( ! $dates ) {
			return '';
		}
		sort( $dates );
		return $dates[0];
	}

	/**
	 * Every verdict value, for schema descriptions and the admin filter.
	 *
	 * @return string[]
	 */
	public static function verdicts() {
		return array( self::VERIFIED, self::FAILED, self::CLIENT, self::UNVERIFIABLE, self::UNCLAIMED, self::NODNS );
	}

	/**
	 * Human-readable label for a verdict.
	 *
	 * @param string $verdict Verdict value.
	 * @return string
	 */
	public static function label( $verdict ) {
		switch ( $verdict ) {
			case self::VERIFIED:
				return __( 'Verified', 'make-my-site-agent-ready' );
			case self::FAILED:
				return __( 'Spoofed', 'make-my-site-agent-ready' );
			case self::CLIENT:
				return __( 'User-run client', 'make-my-site-agent-ready' );
			case self::UNVERIFIABLE:
				return __( 'Unverifiable', 'make-my-site-agent-ready' );
			case self::UNCLAIMED:
				return __( 'Unclaimed', 'make-my-site-agent-ready' );
			case self::NODNS:
				return __( 'No DNS', 'make-my-site-agent-ready' );
			default:
				return __( 'Not checked yet', 'make-my-site-agent-ready' );
		}
	}

	// -------------------------------------------------------------------------
	// Running a pass
	// -------------------------------------------------------------------------

	/**
	 * Verifies a batch of unverified rows.
	 *
	 * **Deliberately never called while serving content.** `gethostbyaddr()` has no timeout that
	 * PHP exposes and can block for seconds, and `MMSAR_Agent_Log::record()` runs while a `.md`
	 * file is being handed to the caller — resolving there would put a DNS round trip in front of
	 * a response.
	 *
	 * Four call sites, none of them serving a visitor: a small trickle when the Agent Log screen
	 * renders or the `get-agent-log` ability is called, a large batch when an administrator presses
	 * "Verify now" or "Re-check", and (1.77.0) an hourly WP-Cron pass. Until 1.77.0 the session
	 * opener promised "no cron jobs" and this had no schedule. The promise was lifted for this one
	 * job on 2026-12-08, when the unchecked backlog on miriamschwab.me had reached 2,800 rows and
	 * kept growing, which left every Spoofed count provisional. WP-Cron runs in its own background
	 * request, so the rule that matters, no lookup in front of a visitor, still holds. See the
	 * decisions log.
	 *
	 * **Most pending rows need no lookup, and since 1.77.0 they no longer take a lookup's place.**
	 * Before, every distinct (ip, agent) pair counted against `$max_ips`, and on a log that records
	 * page views most of them were browsers naming no crawler, or crawlers no operator publishes a
	 * check for: answers that need only the stored name. A ten-address trickle could spend all ten
	 * on those. Now a pass first settles every pending row whose answer follows from its name alone,
	 * in a few grouped updates; then walks the remaining pairs, answering the ones a range list, a
	 * reduced address or a cached verdict decides without counting them; and spends `$max_ips` and
	 * the budget only on pairs that need DNS.
	 *
	 * Work is done per **distinct IP**, not per row, and the verdict is then written to every row
	 * that shares that IP and claimed agent. On this site's own log that is 634 addresses across
	 * 1,584 rows, and a single crawler sweep can be 41 rows over 41 addresses; resolving per row
	 * would do the same lookup dozens of times.
	 *
	 * @param int   $max_ips Distinct IPs to resolve by DNS at most.
	 * @param float $budget  Wall-clock seconds to spend at most.
	 * @return array{ips: int, retries: int, rows: int, settled: int, verdicts: array<string, int>, exhausted: bool, signed: array{checked: int, valid: int, verified: int, unreachable: string[]}} What was done. `ips` counts DNS lookups only, `retries` the ones that were daily `nodns` retries; `settled` counts rows answered from their name alone; `signed` is the Web Bot Auth pass; `rows` counts every row written.
	 */
	public static function run_batch( $max_ips = self::TRICKLE_IPS, $budget = self::TRICKLE_BUDGET ) {
		$done = array(
			'ips'       => 0,
			'retries'   => 0,
			'rows'      => 0,
			'settled'   => 0,
			'verdicts'  => array(),
			'exhausted' => false,
			'signed'    => array(
				'checked'     => 0,
				'valid'       => 0,
				'verified'    => 0,
				'unreachable' => array(),
			),
		);

		if ( ! MMSAR_Agent_Log::table_exists() ) {
			return $done;
		}

		$max_ips = max( 1, absint( $max_ips ) );
		$budget  = self::affordable_budget( (float) $budget );
		$started = microtime( true );
		$slowest = 0.0;

		$done['settled'] = MMSAR_Agent_Log::settle_by_agent();
		$done['rows']    = $done['settled'];

		// Web Bot Auth signatures first (1.77.0), with up to half the budget: a valid one settles its
		// row without a DNS lookup. Not on the one-second trickle, because fetching a key directory
		// can take seconds, and the screen should open at once.
		if ( $budget >= self::SIGNATURE_MIN_BUDGET ) {
			$done['signed'] = MMSAR_Agent_Log_WBA::run_pass( $started + $budget / 2 );
			$done['rows']  += $done['signed']['verified'];
		}

		$pairs = MMSAR_Agent_Log::get_unverified_pairs( self::SCAN_PAIRS );
		if ( ! $pairs ) {
			$done['exhausted'] = true;
			return $done;
		}

		$skipped = false;
		foreach ( $pairs as $pair ) {
			$agent = isset( $pair['agent'] ) ? (string) $pair['agent'] : '';
			$ip    = isset( $pair['ip'] ) ? (string) $pair['ip'] : '';
			$retry = isset( $pair['waiting'] ) && 0 === (int) $pair['waiting'];

			$verdict = self::verdict_without_lookup( $agent, $ip );
			if ( self::PENDING === $verdict ) {
				// The lookup limit is reached. Skip this pair rather than stop: the free pairs further
				// down still get settled, and the skipped one waits for the next pass.
				if ( $done['ips'] >= $max_ips || ( $retry && $done['retries'] >= self::RETRY_MAX ) ) {
					$skipped = true;
					continue;
				}
				if ( $retry ) {
					++$done['retries'];
				}
				$lookup_started = microtime( true );
				$verdict        = self::lookup_verdict( $agent, $ip );
				$slowest        = max( $slowest, microtime( true ) - $lookup_started );
				++$done['ips'];
			}

			$done['rows'] += MMSAR_Agent_Log::apply_verdict( $ip, $agent, $verdict );
			if ( ! isset( $done['verdicts'][ $verdict ] ) ) {
				$done['verdicts'][ $verdict ] = 0;
			}
			++$done['verdicts'][ $verdict ];

			// Stop while there is still room for another lookup of the worst length this pass has
			// actually seen, rather than on the budget alone. Testing `elapsed >= budget` stops only
			// once the budget is already spent, which means the *next* lookup was always allowed to
			// start and the pass overran by however long that one took. A reverse-DNS call against
			// an address that does not resolve blocks for seconds, so the overrun is seconds, and a
			// pass measured here ran 32.8s against a 20s budget — past the 30s max_execution_time
			// that most shared hosts set, which ends the request in a fatal rather than a verdict.
			//
			// The reserve is measured rather than assumed because resolver latency is a property of
			// the host and the addresses, not something this plugin can know in advance. It starts
			// at zero, so a pass over fast lookups still uses its whole budget and nothing is lost
			// on the sites where this never mattered.
			if ( ( microtime( true ) - $started ) + $slowest >= $budget ) {
				return $done;
			}
		}

		// A short page means the query found fewer distinct pairs than it was allowed, so there is
		// nothing left waiting, unless a pair was skipped at the lookup limit.
		$done['exhausted'] = ! $skipped && count( $pairs ) < self::SCAN_PAIRS;
		return $done;
	}

	// -------------------------------------------------------------------------
	// The hourly background pass (1.77.0)
	// -------------------------------------------------------------------------

	/**
	 * Hooks the background pass.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( self::CRON_HOOK, array( __CLASS__, 'run_scheduled' ) );
		add_action( 'admin_init', array( __CLASS__, 'sync_schedule' ) );
	}

	/**
	 * Keeps the hourly event in step with the log being on.
	 *
	 * On `admin_init`, not on every request: a front-end request should not even read the cron
	 * option on this plugin's account. Switching the log on schedules it the next time anyone opens
	 * wp-admin; switching it off removes it the same way, so a site that stopped logging does not
	 * keep a job it has no use for. Deactivation and uninstall clear it too.
	 *
	 * @return void
	 */
	public static function sync_schedule() {
		$next = wp_next_scheduled( self::CRON_HOOK );
		if ( MMSAR_Agent_Log::is_active() ) {
			if ( ! $next ) {
				wp_schedule_event( time() + MINUTE_IN_SECONDS, 'hourly', self::CRON_HOOK );
			}
			return;
		}
		if ( $next ) {
			self::unschedule();
		}
	}

	/**
	 * Removes the hourly event.
	 *
	 * @return void
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * The hourly pass itself.
	 *
	 * Runs whether or not the log is still on, because rows already recorded can still be pending;
	 * sync_schedule() is what removes the event once the log is off.
	 *
	 * @return void
	 */
	public static function run_scheduled() {
		$started = time();
		update_option(
			self::LAST_RUN_OPTION,
			array( 'started' => $started ),
			false
		);
		$clock = microtime( true );
		$done  = self::run_batch( self::CRON_IPS, self::CRON_BUDGET );
		update_option(
			self::LAST_RUN_OPTION,
			array(
				'started'  => $started,
				'finished' => time(),
				'seconds'  => round( microtime( true ) - $clock, 1 ),
				'done'     => $done,
			),
			false
		);
	}

	/**
	 * What the hourly pass last did, for the screen and the ability.
	 *
	 * @return array{scheduled: bool, next_run: string, last_started: string, last_finished: string, seconds: float|null, lookups: int, retries: int, rows: int, signatures_checked: int, signatures_valid: int, unreachable_directories: string[], died: bool}
	 */
	public static function last_run() {
		$next     = wp_next_scheduled( self::CRON_HOOK );
		$last     = get_option( self::LAST_RUN_OPTION, array() );
		$last     = is_array( $last ) ? $last : array();
		$done     = isset( $last['done'] ) && is_array( $last['done'] ) ? $last['done'] : array();
		$sig      = isset( $done['signed'] ) && is_array( $done['signed'] ) ? $done['signed'] : array();
		$fmt      = static function ( $time ) {
			return $time ? gmdate( 'Y-m-d H:i:s', (int) $time ) : '';
		};
		$started  = isset( $last['started'] ) ? (int) $last['started'] : 0;
		$finished = isset( $last['finished'] ) ? (int) $last['finished'] : 0;
		return array(
			'scheduled'               => false !== $next,
			'next_run'                => $fmt( $next ),
			'last_started'            => $fmt( $started ),
			'last_finished'           => $fmt( $finished ),
			'seconds'                 => isset( $last['seconds'] ) ? (float) $last['seconds'] : null,
			'lookups'                 => isset( $done['ips'] ) ? (int) $done['ips'] : 0,
			'retries'                 => isset( $done['retries'] ) ? (int) $done['retries'] : 0,
			'rows'                    => isset( $done['rows'] ) ? (int) $done['rows'] : 0,
			'signatures_checked'      => isset( $sig['checked'] ) ? (int) $sig['checked'] : 0,
			'signatures_valid'        => isset( $sig['valid'] ) ? (int) $sig['valid'] : 0,
			'unreachable_directories' => isset( $sig['unreachable'] ) && is_array( $sig['unreachable'] ) ? array_values( array_map( 'strval', $sig['unreachable'] ) ) : array(),
			// Started more than ten minutes ago and never finished: the pass was cut off.
			'died'                    => $started > 0 && $finished < $started && time() - $started > 10 * MINUTE_IN_SECONDS,
		);
	}

	/**
	 * The verdict for one claimed agent and IP, using the cache where it can.
	 *
	 * @param string $agent Claimed agent, as stored in the log.
	 * @param string $ip    Client IP, as stored in the log.
	 * @return string One of the verdict constants.
	 */
	public static function verdict_for( $agent, $ip ) {
		$verdict = self::verdict_without_lookup( $agent, $ip );
		return self::PENDING === $verdict ? self::lookup_verdict( $agent, $ip ) : $verdict;
	}

	/**
	 * The verdict a stored agent value earns from its name alone, whatever the address.
	 *
	 * Three answers need nothing but the name: no recognised crawler is claimed (`unclaimed`), a
	 * user-run client sent it (`client`), or the claimed crawler's operator publishes no method this
	 * release knows (`unverifiable`). Anything else depends on the address and returns pending.
	 * Shared by the grouped settle in MMSAR_Agent_Log::settle_by_agent() and by
	 * verdict_without_lookup(), so the grouped answer and the per-pair answer cannot drift apart.
	 *
	 * @param string $agent Agent value as stored in the log.
	 * @return string `unclaimed`, `client`, `unverifiable`, or pending.
	 */
	public static function verdict_for_agent( $agent ) {
		// No known crawler name in the user-agent, so there is no claim to check. Answered before
		// any lookup: most unbranded traffic lands here and none of it should cost a DNS query.
		if ( '' === self::claimed_operator_key( $agent ) ) {
			return self::UNCLAIMED;
		}

		// A user-run client, answered before anything about the address. Its rows are stored at
		// network precision, so the reduced-address test would otherwise call them `unverifiable`;
		// and no range check could ever pass them, because the request came from the person's own
		// machine. No lookup, no cache: the answer is in the string.
		if ( MMSAR_Agent_Log::is_user_run_client( $agent ) ) {
			return self::CLIENT;
		}

		// A crawler name we recognise well enough to log but whose operator publishes neither
		// method here. Not a judgement about the caller — an admission about this plugin.
		if ( ! self::has_method( $agent ) ) {
			return self::UNVERIFIABLE;
		}

		return self::PENDING;
	}

	/**
	 * The verdict a row can be given the moment it is logged, or pending (1.77.0).
	 *
	 * Runs inside MMSAR_Agent_Log::record(), which is a serve path, so it is held to what that path
	 * may do: string tests on the stored name and address. **No DNS and no range file.** Whether an
	 * operator has a method is read from the maps' keys rather than from has_method(), which would
	 * load `data/crawler-ranges.php`; a group a filter has emptied therefore leaves the row pending,
	 * and the next pass settles it correctly. Pending is always a safe answer here; a wrong decided
	 * one is not, so anything uncertain stays pending.
	 *
	 * @param string $agent Agent value exactly as it will be stored.
	 * @param string $ip    Address exactly as it will be stored.
	 * @return string `unclaimed`, `client`, `unverifiable`, or pending.
	 */
	public static function verdict_at_record( $agent, $ip ) {
		$claimed = self::claimed_operator_key( $agent );
		if ( '' === $claimed ) {
			return self::UNCLAIMED;
		}
		if ( MMSAR_Agent_Log::is_user_run_client( $agent ) ) {
			return self::CLIENT;
		}

		$hosts       = self::verify_hosts();
		$could_check = ! empty( $hosts[ $claimed ] )
			|| isset( self::VERIFY_RANGES[ $claimed ] )
			|| isset( self::EXTRA_RANGES[ $claimed ] );
		if ( ! $could_check ) {
			return self::UNVERIFIABLE;
		}

		// Stored at network precision, so no range or hostname can settle it. See
		// verdict_without_lookup() for why this is withheld rather than judged.
		if ( '' !== $ip && filter_var( $ip, FILTER_VALIDATE_IP ) && MMSAR_Agent_Log::anonymize_ip( $ip ) === $ip ) {
			return self::UNVERIFIABLE;
		}

		return self::PENDING;
	}

	/**
	 * The verdict for one claimed agent and IP if it can be reached without DNS, else pending.
	 *
	 * Everything verdict_for() decides before a lookup: the name-only answers, an invalid or reduced
	 * address, a cached verdict, a hit on the operator's published ranges, and a range miss for an
	 * operator that publishes no hostname. Only a pair whose operator is verified by reverse DNS,
	 * that missed any range and has no cached answer, comes back pending.
	 *
	 * @param string $agent Claimed agent, as stored in the log.
	 * @param string $ip    Client IP, as stored in the log.
	 * @return string One of the verdict constants, or pending when only DNS can answer.
	 */
	public static function verdict_without_lookup( $agent, $ip ) {
		$by_name = self::verdict_for_agent( $agent );
		if ( self::PENDING !== $by_name ) {
			return $by_name;
		}

		if ( '' === $ip || ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return self::NODNS;
		}

		// An address that is already its own network cannot be checked against a published range,
		// and must never be judged as though it could. This log stores a reduced address for page
		// views from user-agents it does not recognise as crawlers, so every request a crawler made
		// *before* this plugin learned its name is on file at network precision. Ask whether
		// 35.198.113.0 is inside Linkup's published 35.198.113.100/32 and the honest answer is that
		// the evidence was discarded at storage time — but a range check answers "no", which this
		// class reports as `failed`, the verdict that says a real operator was impersonated.
		//
		// That is the exact false accusation the whole verification design treats as worse than
		// having no feature at all, and re-checking makes it reachable in bulk: the rows that
		// become answerable when a crawler is newly recognised are, by definition, the ones logged
		// while it was not — the reduced ones. So withhold judgement instead. `unverifiable` is
		// what it means: something was claimed and this row cannot settle it.
		//
		// A genuine host address ending in .0 is caught by the same test and also withheld. That
		// costs a verdict on a rare address and never costs a false accusation, which is the right
		// way round for this trade.
		if ( MMSAR_Agent_Log::anonymize_ip( $ip ) === $ip ) {
			return self::UNVERIFIABLE;
		}

		$claimed = self::claimed_operator_key( $agent );
		$cached  = get_transient( self::cache_key( $claimed, $ip ) );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}

		if ( self::in_operator_ranges( $claimed, $ip ) ) {
			return self::VERIFIED;
		}

		$hosts = self::verify_hosts();
		if ( empty( $hosts[ $claimed ] ) ) {
			// No hostname method, so the range answer is the whole answer: has_method() already
			// said a range group exists, and missing it is the spoofing signal for Anthropic and
			// OpenAI.
			return self::FAILED;
		}

		return self::PENDING;
	}

	/**
	 * Decides a verdict that needs DNS, and caches it.
	 *
	 * Only DNS answers are cached (1.77.0): before, a range answer was cached for a week as well,
	 * which meant a refreshed range list could not reach a pair until the week was out or Re-check
	 * forgot it. Range answers are cheap enough to work out every time.
	 *
	 * @param string $agent Claimed agent, as stored in the log.
	 * @param string $ip    Client IP, as stored in the log.
	 * @return string One of the verdict constants.
	 */
	private static function lookup_verdict( $agent, $ip ) {
		$claimed = self::claimed_operator_key( $agent );
		$verdict = self::resolve_verdict( $claimed, $ip );

		set_transient( self::cache_key( $claimed, $ip ), $verdict, self::NODNS === $verdict ? self::NODNS_TTL : self::CACHE_TTL );

		return $verdict;
	}

	/**
	 * The largest slice of this request that may safely be spent on lookups.
	 *
	 * A budget is only meaningful next to the limit that ends the request. `max_execution_time` is
	 * what PHP kills the request at, and exceeding it is a fatal — the blank "critical error" page,
	 * not a slow screen — so a fixed budget chosen without reference to it is a guess that happens
	 * to be safe on the machine it was written on.
	 *
	 * Two adjustments. The time this request has *already* spent is subtracted, because the pass
	 * runs after a page has been queried and rendered and it is the total that gets killed, not the
	 * pass. What remains is then halved, leaving room for the one lookup that may still be in flight
	 * when the loop decides to stop, plus whatever the response itself costs after this returns.
	 *
	 * A limit of 0 means no limit, which is the normal case under WP-CLI and on hosts that lift it;
	 * there the caller's budget stands unchanged. The result is never raised above what the caller
	 * asked for — this only ever takes time away.
	 *
	 * @param float $budget Budget the caller asked for, in seconds.
	 * @return float Budget to actually honour.
	 */
	private static function affordable_budget( $budget ) {
		$limit = (int) ini_get( 'max_execution_time' );
		if ( $limit <= 0 ) {
			return $budget;
		}

		$spent = isset( $_SERVER['REQUEST_TIME_FLOAT'] )
			? microtime( true ) - (float) $_SERVER['REQUEST_TIME_FLOAT']
			: 0.0;

		$remaining = (float) $limit - max( 0.0, $spent );

		// Never return zero or less: one lookup is always attempted, so a pass that reports doing
		// nothing while the screen says work is pending would be worse than a pass that runs long.
		return min( $budget, max( 1.0, $remaining / 2 ) );
	}

	/**
	 * Whether this release has any way at all to check a claimed agent.
	 *
	 * The distinction a re-check depends on. `unverifiable` means no method existed when the row
	 * was judged, and the *only* thing that changes that is this plugin learning the operator — so
	 * re-running an `unverifiable` row whose agent still has no method cannot produce a different
	 * answer, however many times it is asked. Offering that as an action is offering work with no
	 * possible outcome.
	 *
	 * @param string $agent Agent value as stored in the log.
	 * @return bool True when a suffix or a range group covers the claimed operator.
	 */
	public static function has_method( $agent ) {
		$claimed = self::claimed_operator_key( $agent );
		if ( '' === $claimed || MMSAR_Agent_Log::is_user_run_client( $agent ) ) {
			return false;
		}

		$hosts = self::verify_hosts();
		if ( ! empty( $hosts[ $claimed ] ) ) {
			return true;
		}

		$ranges = self::verify_ranges();
		$group  = isset( self::VERIFY_RANGES[ $claimed ] ) ? self::VERIFY_RANGES[ $claimed ] : '';
		return '' !== $group && ! empty( $ranges[ $group ] );
	}

	/**
	 * The transient key a verdict is cached under.
	 *
	 * One method rather than an expression repeated at each site, so that forgetting a cached
	 * verdict and reading one can never disagree about where it lives. Keyed on the *claimed
	 * operator* rather than the raw agent string, so two spellings of one crawler name share a
	 * cache entry the way they share a verdict.
	 *
	 * @param string $claimed Claimed operator name.
	 * @param string $ip      Client IP.
	 * @return string
	 */
	private static function cache_key( $claimed, $ip ) {
		return 'mmsar_alv_' . md5( $claimed . '|' . $ip );
	}

	/**
	 * Discards the cached verdict for one claimed agent and address.
	 *
	 * Needed because a re-check is pointless without it. `unverifiable` is cached for a week, so
	 * resetting those rows to pending and re-running inside that week would hand back the same
	 * stale answer and change nothing — which is exactly the case a re-check exists to serve, since
	 * `unverifiable` is what an operator reads as until the day this plugin learns how to check it.
	 *
	 * @param string $agent Agent value as stored in the log.
	 * @param string $ip    Client IP.
	 * @return void
	 */
	public static function forget( $agent, $ip ) {
		$claimed = self::claimed_operator_key( $agent );
		if ( '' === $claimed ) {
			return;
		}
		delete_transient( self::cache_key( $claimed, $ip ) );
	}

	/**
	 * Decides a verdict from scratch.
	 *
	 * Range data is consulted first, and not merely for speed. For Anthropic, OpenAI and Perplexity
	 * it is the *only* method the operator publishes, so a hit is conclusive and no lookup is
	 * needed; and for an operator that publishes both, a range hit is stronger evidence than a
	 * hostname because it cannot be affected by whoever controls the address's rDNS.
	 *
	 * @param string $claimed Claimed agent name, exactly as it appears in the maps.
	 * @param string $ip      Validated client IP.
	 * @return string Verdict.
	 */
	private static function resolve_verdict( $claimed, $ip ) {
		$ranges    = self::verify_ranges();
		$range_map = self::VERIFY_RANGES;
		$group     = isset( $range_map[ $claimed ] ) ? $range_map[ $claimed ] : '';
		$has_range = '' !== $group && ! empty( $ranges[ $group ] );

		if ( self::in_operator_ranges( $claimed, $ip ) ) {
			return self::VERIFIED;
		}

		$hosts    = self::verify_hosts();
		$suffixes = isset( $hosts[ $claimed ] ) ? (array) $hosts[ $claimed ] : array();

		if ( $suffixes ) {
			$host = self::reverse_lookup( $ip );

			// No reverse record at all. For an operator that publishes ranges too, we have already
			// missed the range above and that answer is decisive, so this is a forgery. For an
			// rDNS-only operator it is simply an absence of evidence, and retryable.
			if ( '' === $host || $host === $ip ) {
				return $has_range ? self::FAILED : self::NODNS;
			}

			// A hostname outside the operator's domains is decided without a forward lookup: no
			// answer to that lookup could make it the operator's.
			if ( ! self::host_matches( $host, $suffixes ) ) {
				return self::FAILED;
			}

			// The name is under the operator's domain but resolves to nothing. That is what a
			// resolver timeout looks like, and before 1.58.0 it read `failed`, which Re-check never
			// reopens: four genuine Ibou and Iframely addresses were accused that way in testing.
			// It is now the same absence of evidence as a missing reverse record. The cost is the
			// same known gap as that case: a forger who sets a PTR to a non-existent name under the
			// operator's domain reads `nodns` rather than `failed`.
			$addresses = self::forward_lookup( $host, self::is_ipv6( $ip ) );
			if ( ! $addresses ) {
				return $has_range ? self::FAILED : self::NODNS;
			}

			return self::address_listed( $ip, $addresses ) ? self::VERIFIED : self::FAILED;
		}

		// Range-only operator that missed its range: the list exists so that absence from it means
		// something. This is the spoofing signal for Anthropic and OpenAI.
		if ( $has_range ) {
			return self::FAILED;
		}

		// A crawler name we recognise well enough to log but whose operator publishes neither
		// method here. Not a judgement about the caller — an admission about this plugin.
		return self::UNVERIFIABLE;
	}

	/**
	 * The recognised crawler name a stored agent value claims, for display and grouping.
	 *
	 * A public door onto claimed_operator_key(), so the crawler category shown beside a row is
	 * derived by exactly the matching that decides its verdict — the disclosure guard included —
	 * and a row can never be labelled as one crawler while being judged as another.
	 *
	 * @param string $agent Stored agent value, either shape.
	 * @return string Canonical crawler name, or an empty string when nothing is claimed.
	 */
	public static function claimed_name( $agent ) {
		return self::claimed_operator_key( $agent );
	}

	/**
	 * The claimed crawler name for a stored agent value.
	 *
	 * The log stores the matched name from MMSAR_Agent_Log::AGENTS where it recognised one and the
	 * raw user-agent otherwise, so an exact match covers the first case and the substring pass
	 * covers a raw string that names a crawler.
	 *
	 * **The candidate list is every crawler the log recognises, not only the ones we can verify.**
	 * That difference is what keeps `unclaimed` and `unverifiable` apart, and they are not
	 * interchangeable: Bytespider, meta-externalagent and several others are names this plugin
	 * knows and has no verification method for. Matching only against the verification maps would
	 * file all of them as `unclaimed` — "nothing was claimed" — when something very definitely was.
	 * The honest answer is `unverifiable`, and it only comes out that way if the claim is
	 * recognised here first. (CCBot was the standing example here until 1.42.2, when Common Crawl
	 * turned out to publish both a range file and rDNS. Worth re-checking the others the same way
	 * rather than assuming an operator that published nothing once still publishes nothing.)
	 *
	 * @param string $agent Stored agent value.
	 * @return string The claimed crawler name, or an empty string when nothing is claimed.
	 */
	private static function claimed_operator_key( $agent ) {
		$agent = trim( (string) $agent );
		if ( '' === $agent ) {
			return '';
		}

		$known = array_unique(
			array_merge(
				array_keys( self::verify_hosts() ),
				array_keys( self::VERIFY_RANGES ),
				MMSAR_Agent_Log::AGENTS
			)
		);

		// A value byte-identical to a canonical name needs no disclosure test, because it did not
		// come from a user-agent: agent_label() writes the name verbatim out of the AGENTS list, and
		// it only reaches that point by passing agent_matches(), which is the guard. Re-deriving the
		// guard from the label is what broke this — the label carries the *result* of the check and
		// none of the evidence, so asking whether "LinkupBot" contains "linkup.so" says no and the
		// verdict comes out `unclaimed` for the one crawler the guard was written for.
		//
		// The exemption is deliberately byte-exact rather than case-insensitive. strcasecmp() reads
		// `LinkUpBot` and `LinkupBot` as the same string, so a case-insensitive exemption would wave
		// through linkup.com's crawler under linkup.so's name and judge it against linkup.so's
		// address — the false accusation this guard exists to prevent. A case variant cannot have
		// been written by agent_label(), so it is a raw user-agent and is tested like one.
		//
		// One ambiguity is accepted knowingly: a caller whose entire user-agent is the literal
		// string `LinkupBot`, with no disclosure, is stored raw and is byte-identical to the label,
		// so it is treated as guard-approved and judged. That is defensible — it claims the exact
		// name and offers nothing to tell it apart — and it is distinct from the impostor, which
		// spells the name differently and still fails. Removing the ambiguity would mean storing the
		// resolved claim in its own column rather than re-deriving it from a lossy label, which is a
		// schema change that would do nothing for the rows already written.
		foreach ( $known as $name ) {
			if ( 0 === strcasecmp( $agent, $name ) && ( $agent === $name || self::discloses( $agent, $name ) ) ) {
				return $name;
			}
		}

		// Longest name first, so `Claude-SearchBot` inside a raw user-agent is not claimed by the
		// shorter overlapping `ClaudeBot`, which would send it to the wrong operator's checks.
		usort(
			$known,
			static function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			}
		);

		foreach ( $known as $name ) {
			if ( false !== stripos( $agent, $name ) && self::discloses( $agent, $name ) ) {
				return $name;
			}
		}

		return '';
	}

	/**
	 * Whether a stored agent value may be judged as the crawler whose name it contains.
	 *
	 * The same disclosure requirement MMSAR_Agent_Log applies when labelling a live request, applied
	 * again here — because this method reads the *stored* string, and the two paths can see
	 * different things. A request from a recognised crawler is stored under its bare name and the
	 * guard has already been satisfied; anything unrecognised is stored as its raw user-agent, and
	 * that raw string reaches this method with the guard never having run.
	 *
	 * Without this, `LinkUpBot (job aggregator; linkup.com)` — an unrelated crawler that spells its
	 * name the same way — matches `LinkupBot` on a case-insensitive substring, gets judged against
	 * linkup.so's single published address, and is reported as having impersonated an operator it
	 * has nothing to do with. Labelling was already protected against exactly this; verification was
	 * not, and re-checking is what made the gap reachable in bulk, since reopening `unclaimed` rows
	 * hands this method every raw user-agent the log has ever stored.
	 *
	 * A name with no disclosure requirement passes unconditionally, which is every name but one.
	 *
	 * @param string $agent Stored agent value.
	 * @param string $name  Recognised crawler name found in it.
	 * @return bool
	 */
	private static function discloses( $agent, $name ) {
		$required = MMSAR_Agent_Log::AGENT_DISCLOSURES;
		foreach ( $required as $needle => $disclosure ) {
			if ( 0 === strcasecmp( $needle, $name ) ) {
				return MMSAR_Agent_Log::carries_disclosure( $agent, $disclosure );
			}
		}
		return true;
	}

	/**
	 * Whether a hostname ends at a dot boundary inside one of the given suffixes.
	 *
	 * Matching is on the dot-bounded end of the name, or exact equality — never a substring test.
	 * `stripos()` here would accept `evil-crawl-claude-com.attacker.net` and
	 * `googlebot.com.attacker.net` alike, which would make the whole check decorative.
	 *
	 * @param string   $host     Hostname from the reverse lookup.
	 * @param string[] $suffixes Accepted suffixes.
	 * @return bool
	 */
	private static function host_matches( $host, $suffixes ) {
		$host = strtolower( rtrim( (string) $host, '.' ) );
		foreach ( $suffixes as $suffix ) {
			$suffix = strtolower( trim( rtrim( (string) $suffix, '.' ) ) );
			if ( '' === $suffix ) {
				continue;
			}
			if ( $host === $suffix ) {
				return true;
			}
			$tail = '.' . $suffix;
			if ( strlen( $host ) > strlen( $tail ) && substr( $host, -strlen( $tail ) ) === $tail ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a forward lookup's answer contains the given IP.
	 *
	 * This is the half that makes the check worth anything. A reverse record is set by whoever
	 * controls the address block, so on its own it proves only that they typed a name; requiring
	 * the name to resolve back means the claim also has to be true in the operator's own zone,
	 * which an impersonator does not control.
	 *
	 * @param string   $ip        IP the hostname must resolve back to.
	 * @param string[] $addresses What the hostname resolved to.
	 * @return bool
	 */
	private static function address_listed( $ip, $addresses ) {
		$target = self::normalize_ip( $ip );
		foreach ( $addresses as $address ) {
			if ( '' !== $target && self::normalize_ip( $address ) === $target ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether an address is inside the ranges published for a claimed crawler.
	 *
	 * @param string $claimed Key from claimed_operator_key().
	 * @param string $ip      Validated IP.
	 * @return bool
	 */
	private static function in_operator_ranges( $claimed, $ip ) {
		$ranges    = self::verify_ranges();
		$range_map = self::VERIFY_RANGES;
		$groups    = isset( self::EXTRA_RANGES[ $claimed ] ) ? self::EXTRA_RANGES[ $claimed ] : array();
		if ( isset( $range_map[ $claimed ] ) ) {
			$groups[] = $range_map[ $claimed ];
		}
		foreach ( $groups as $group ) {
			if ( ! empty( $ranges[ $group ] ) && self::ip_in_ranges( $ip, $ranges[ $group ] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a stored row's address proves its claim against the operator's published ranges.
	 *
	 * What Re-check asks of a `failed` row (1.69.0). A range hit is the one answer that can overturn
	 * that verdict on the evidence alone, so this makes no DNS query: a forged row re-judged by
	 * reverse DNS could drift to `nodns` when a PTR disappears, and lose the record of the forgery.
	 * It can only ever say yes for a full address inside a published list. A reduced address, a
	 * user-run client and any operator verified by reverse DNS alone all answer no, which leaves the
	 * row as it was.
	 *
	 * @param string $agent Value as stored in the `agent` column.
	 * @param string $ip    Value as stored in the `ip` column.
	 * @return bool
	 */
	public static function in_published_ranges( $agent, $ip ) {
		$claimed = self::claimed_operator_key( $agent );
		if ( '' === $claimed || MMSAR_Agent_Log::is_user_run_client( $agent ) ) {
			return false;
		}
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) || MMSAR_Agent_Log::anonymize_ip( $ip ) === $ip ) {
			return false;
		}
		return self::in_operator_ranges( $claimed, $ip );
	}

	/**
	 * Whether an IP falls inside any of a group's published prefixes.
	 *
	 * @param string $ip    Validated IP.
	 * @param array  $group Range group, with `v4` and `v6` CIDR lists.
	 * @return bool
	 */
	private static function ip_in_ranges( $ip, $group ) {
		$key   = self::is_ipv6( $ip ) ? 'v6' : 'v4';
		$cidrs = isset( $group[ $key ] ) ? (array) $group[ $key ] : array();
		foreach ( $cidrs as $cidr ) {
			if ( self::ip_in_cidr( $ip, (string) $cidr ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether an IP falls inside a single CIDR block.
	 *
	 * Compared as packed binary from inet_pton so one implementation covers both families: mask
	 * whole bytes, then the remaining bits of the boundary byte.
	 *
	 * @param string $ip   Validated IP.
	 * @param string $cidr CIDR block.
	 * @return bool
	 */
	private static function ip_in_cidr( $ip, $cidr ) {
		if ( false === strpos( $cidr, '/' ) ) {
			return false;
		}
		list( $subnet, $bits ) = explode( '/', $cidr, 2 );

		$packed_ip     = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Malformed stored input returns false with a warning; false is the answer we want.
		$packed_subnet = @inet_pton( trim( $subnet ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- As above.
		if ( false === $packed_ip || false === $packed_subnet || strlen( $packed_ip ) !== strlen( $packed_subnet ) ) {
			return false;
		}

		$bits = (int) $bits;
		if ( $bits < 0 || $bits > ( strlen( $packed_ip ) * 8 ) ) {
			return false;
		}

		$whole_bytes = intdiv( $bits, 8 );
		if ( $whole_bytes > 0 && substr( $packed_ip, 0, $whole_bytes ) !== substr( $packed_subnet, 0, $whole_bytes ) ) {
			return false;
		}

		$remaining = $bits % 8;
		if ( 0 === $remaining ) {
			return true;
		}

		$mask = ~( ( 1 << ( 8 - $remaining ) ) - 1 ) & 0xFF;
		return ( ord( $packed_ip[ $whole_bytes ] ) & $mask ) === ( ord( $packed_subnet[ $whole_bytes ] ) & $mask );
	}

	/**
	 * Whether an address is IPv6.
	 *
	 * @param string $ip Address.
	 * @return bool
	 */
	private static function is_ipv6( $ip ) {
		return (bool) filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 );
	}

	/**
	 * An address in its canonical packed form, for comparison.
	 *
	 * Text comparison is wrong for IPv6: `2001:db8::1` and `2001:0db8:0000::0001` are the same
	 * address and different strings, and a resolver may hand back either spelling.
	 *
	 * @param string $ip Address.
	 * @return string Packed address, or an empty string when it will not parse.
	 */
	private static function normalize_ip( $ip ) {
		$packed = @inet_pton( trim( (string) $ip ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A resolver answer that will not parse is simply not a match.
		return false === $packed ? '' : $packed;
	}

	// -------------------------------------------------------------------------
	// The resolver, behind one seam
	// -------------------------------------------------------------------------

	/**
	 * Reverse lookup, filtered so it can be replaced.
	 *
	 * @param string $ip Address to reverse.
	 * @return string Hostname, or an empty string when there is none.
	 */
	private static function reverse_lookup( $ip ) {
		/**
		 * Filters the result of a reverse DNS lookup.
		 *
		 * Both lookups go through a filter for the same reason: a local clone sees no real crawler
		 * traffic, so without a seam to substitute a fake resolver this feature cannot be tested
		 * anywhere except production. Return a hostname to answer the lookup, or null to let the
		 * real resolver run.
		 *
		 * @param string|null $host Hostname to use, or null to perform the real lookup.
		 * @param string      $ip   Address being reversed.
		 */
		$filtered = apply_filters( 'mmsar_agent_log_reverse_lookup', null, $ip );
		if ( null !== $filtered ) {
			return (string) $filtered;
		}

		$host = gethostbyaddr( $ip );
		return false === $host ? '' : $host;
	}

	/**
	 * Forward lookup, filtered so it can be replaced.
	 *
	 * @param string $host Hostname to resolve.
	 * @param bool   $ipv6 Whether to ask for AAAA records rather than A.
	 * @return string[] Addresses.
	 */
	private static function forward_lookup( $host, $ipv6 = false ) {
		/**
		 * Filters the result of a forward DNS lookup.
		 *
		 * @param string[]|null $addresses Addresses to use, or null to perform the real lookup.
		 * @param string        $host      Hostname being resolved.
		 * @param bool          $ipv6      Whether AAAA records were asked for.
		 */
		$filtered = apply_filters( 'mmsar_agent_log_forward_lookup', null, $host, $ipv6 );
		if ( null !== $filtered ) {
			return array_map( 'strval', (array) $filtered );
		}

		if ( $ipv6 ) {
			$records = dns_get_record( $host, DNS_AAAA );
			if ( ! is_array( $records ) ) {
				return array();
			}
			$addresses = array();
			foreach ( $records as $record ) {
				if ( ! empty( $record['ipv6'] ) ) {
					$addresses[] = (string) $record['ipv6'];
				}
			}
			return $addresses;
		}

		$addresses = gethostbynamel( $host );
		return is_array( $addresses ) ? $addresses : array();
	}
}
