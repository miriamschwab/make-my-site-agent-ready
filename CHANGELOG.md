# Changelog

All notable changes to Make My Site Agent-Ready.

## 1.80.1 — 2027-01-02

- Fixed: the generated security.txt set its Expires date a full year ahead. RFC 9116 recommends less than a year, so it is now 11 months ahead. The date still moves forward by itself.

## 1.80.0 — 2026-12-28

- New: a Pages tab on the Agent Log. Type a page's path, full address or title and see who visited it over the last 30 days, 90 days or everything on record: how many AI agents and how often, a chart of people, agents and other bots, and each bot with its purpose, how far its identity is confirmed, whether it read the HTML page, the Markdown version, the JSON-LD version or came through the MCP server, and when it last visited. Beside that: what agents can read on the page, people AI assistants sent to it, and requests that found nothing. The tab opens on the ten pages AI agents visited most in the last 30 days. All the forms the log stores one page in count as that page.
- New ways to a page's activity: an "Agent activity" link under each post and page in wp-admin, and links from the Details column on the Logs tab. The Logs tab can be narrowed to one page or one bot, and the export follows.
- New in the `get-agent-log` ability: `path`, a page's path or address, which lists only that page's entries and adds a `page` block with its last 30 days.
- New: eleven more bots are recognised in the Agent Log, each with a category. Verified by the address list their operator publishes: MirendilBot (AI training), SurfyBot (search engine) and DomainMetaDataBot (other: a public domain database). Verified by their Web Bot Auth signature, if you have "Check Web Bot Auth signatures" on: CartographerBot (search engine), Shap-User (AI assistant) and ThirtyDash (other: a feed reader). Recognised only: WormT (search engine), Braille (scanner), OpenAgentRankBot, pircrawl and CloudflareBrowserRenderingCrawler (other). Their full addresses are now kept, like every recognised crawler's. Press Re-check on the Agent Log to give their earlier visits a verdict; visits logged before this version can't be checked by signature.
- New: the Agent Log checks Web Bot Auth signatures from four more operators, making 23: Mirendil (MirendilBot), Cartographer (CartographerBot), Parallel's Shap-User and Thirty Dash (ThirtyDash). Checking one downloads that operator's public key file; see External services.
- New: WebMCP tools also register through `window.toolManager`, where the WebMCP draft moved registration in December 2026. Browsers with only the older `document.modelContext`, which Chrome's trial uses, work as before, and a browser with both gets each tool once. Through the new API every tool says what its output looks like, so a plain-text result arrives as `{ text }`. `/.well-known/webmcp.json` now names both APIs, so its `webmcp.api` value is a list instead of a single name.
- Changed: the published address lists for three crawlers are refreshed (2026-12-28), all additions: Claude-Agent from 10 addresses to 162, Epochal-Search from 4 to 9 and AprycoBot from 1 to 3. Earlier visits from the added addresses that read "Spoofed" turn Verified when you press Re-check.
- Changed: the cloud-provider address list behind the Agent Log's Cloud network signal is refreshed (2026-12-28). Oracle Cloud and AWS changed the most. Some older rows may gain or lose a cloud label, since it is worked out when the log is read. It's a label, never a verdict.
- Changed: when the Braille readiness scanner tests your site under other crawlers' names, those requests now read "spoofed by Braille" instead of "spoofed by bot". Developers using the `mmsar_agent_log_scanner_signatures` filter can match a scanner by the exact name the log stores, with a new `agent` key.
- Fixed: an unrecognised scanner whose user-agent links to an address ending in "/bot" was credited as "spoofed by bot". The Agent Log now names it by its own name or its domain.
- Fixed: Epochal-Search visits from before Epochal published its address list (2026-11-26) read "Unverifiable" instead of "Spoofed" when their address isn't on it. Visits already logged are corrected on update.
- Fixed: requests Ora's scanner sends under other crawlers' names are credited to Ora again. Its own visits have been stored as OraBot, which the check didn't match.
- Changed: the Agent Log's table gains a database index on update, so one page's entries load quickly. Nothing stored changes.

## 1.79.0 — 2026-12-14

- New: six more bots are recognised in the Agent Log, each with a category. Verified by reverse DNS: WoxaSearch (search engine) and wwwdata-bot (SEO tool), each also by the address list its operator publishes, plus SocktBot (SEO tool) and Stripebot (other: Stripe's checks of its users' websites). Recognised only, since their operators publish no way to check them: WyszukiwarkaBot and INETDEX-BOT (search engines). Their full addresses are now kept, like every recognised crawler's. Press Re-check on the Agent Log to give their earlier visits a verdict.
- Changed: the published IP lists the Agent Log checks crawlers against are refreshed (2026-12-14). OpenAI withdrew 48 addresses from ChatGPT-User's list and its connector list, and added 4 to the connector list. Apryco now publishes one address and withdrew the other three. Anthropic added 32 addresses for its crawlers, Parallel added 40 for ShapBot, and Palo Alto Networks added a 28-address list for its web crawler. No request already in this site's log changes verdict.
- New: Markdown pages, llms.txt and llms-full.txt carry an `X-Markdown-Tokens` header, a rough count (characters divided by four) that lets an agent see a document's size before downloading it. A page served as Markdown by content negotiation also names its `.md` address in a `Content-Location` header. Developers with a real tokenizer can supply their own count through the `mmsar_markdown_tokens` filter.
- Changed: llms.txt follows version 2.1 of the llms.txt format. "When to use this" and "How to call it" are now subheadings at the top of the file instead of a section of their own, and every entry under "For agents" starts with a link. The MCP server's entry now links to its server card. Developers filtering `mmsar_when_to_use_lines` should note the heading is now `### When to use this`.
- Changed: Search for Agents shows the searcher's query as code in the results heading, so a query can't turn into a heading, a link or instructions. specification.website lists copying the query into the response as a common mistake.
- Changed: when an AI agent in the browser cancels a WebMCP tool call, the request to the site is cancelled too, and the agent is told the call was cancelled rather than that the site couldn't be reached.
- Changed: if your site is on Cloudflare and you have just switched on Cloudflare's own Search for Agents, the plugin now steps aside while Cloudflare is still building its index (Cloudflare answers "try again later" until then), instead of printing its own agent:* tags alongside.

## 1.78.0 — 2026-12-13

- Fixed: endpoint URLs without a scheme. A path starting with `/` is resolved with `home_url()`; a bare domain still gets `https://`; anything else (no dot in the host part) is stored as typed and not published (`not_published: invalid_url` in `list-endpoints`). Previously `/relative-path` was stored as `https://relative-path` and published, and `normalize()` let `esc_url_raw()` prepend `http://` before its http(s)-only check, so any dotless value published as `http://<value>`. `normalize()` now requires an `http(s)://` scheme before escaping.
- Fixed: `list-endpoints` lists stored endpoints that `normalize()` won't publish, with `published_in: []` and a new `not_published` field (`no_documents`, `no_title` or `invalid_url`). They used to be left out, so an agent could neither see nor remove them; one refused to delete such an endpoint because the list didn't show it. The reason is worked out by retrying `normalize()` with each requirement met, so it follows the same rules.
- New: `delete-endpoint` carries a `confirmation` meta entry, so ms-wp-abilities 1.17.0+'s elicitation gate asks the user in a form before it runs. The question names the endpoint, its URL and the documents it's listed in right now (the ones `set-endpoint` reports), and says the call will fail when the id is unknown or was registered in code. It says the removal can't be undone, except when the call will fail anyway. Inert without ms-wp-abilities.
- Fixed: translators now see the notes that explain the placeholders in 14 admin strings (Agent Log badges and summaries, the log retention notice, the custom-field watch report, the endpoint ability's message). The notes were in the code, but placed where WordPress's translation tools couldn't attach them. One string with nothing to translate (a bot name followed by a count) is no longer marked for translation.
- New: WebMCP tells agents when the site's tools are ready. The bridge registers its tools only after it has loaded and read the server card, so an agent that looked straight away could find none. In browsers with WebMCP's waitForToolsUntil() (Chrome 160), the loader now asks agents to wait, and the bridge lets them go once every tool is registered, or at once if the tools can't be loaded. Browsers stop waiting after their own timeout in any case. Other browsers are unaffected.
- New: the Agent Log checks Web Bot Auth signatures from Epochal-Search too, making 19 operators. A valid signature from crawler.epochal.com verifies Epochal-Search. Checking it downloads Epochal's public key file; see External services.
- New, for developers: an endpoint can be marked as paid. A plugin that charges for an endpoint (with x402 or any other scheme) passes `payment` when it registers it, and the endpoint is then listed as paid in llms.txt, SKILL.md, the AI catalog, the MCP overview and the OpenAPI spec, which also gets a 402 response and an `x-payment` extension. This plugin doesn't take payments itself, and the settings page can't mark an endpoint as paid, so only code able to charge can say an endpoint needs paying for. Free endpoints are listed exactly as before.

## 1.77.0 — 2026-12-12

- New: the Agent Log can check Web Bot Auth signatures. Switch on "Check Web Bot Auth signatures" (off by default) and a signed request from one of 18 known operators is checked against the key that operator publishes. A valid signature proves which crawler sent the request, so OraBot, MapTheNetBot, Pandalytics, ExaSearchBot, ExaUser, SojournerBot and agenticweb-probe can now be verified, and a crawler whose address isn't on its operator's list yet still reads Verified. A signature that doesn't check out is never counted as spoofing. Badges on the log say what the check found, and the get-agent-log ability reports it. A signature that is set aside unchecked, because it isn't in the form the Web Bot Auth draft requires, says which rule it broke, on the badge and in the ability, which also counts them per operator. Both the current form of the header naming the operator and the older form most crawlers still send are checked. Requests logged before this version can't be checked. The check downloads each operator's public key file; see External services in readme.txt.
- New: an hourly background check works through the Agent Log's unchecked requests, so the backlog no longer waits for someone to open the screen. It runs only while the log is on, and never while a page is being served. The Agent Log screen and the get-agent-log ability show when it last ran, how long it took and what it did, and warn when it isn't scheduled, was stopped part-way, or hasn't run for over two hours. Requests still waiting to be checked go ahead of the daily retry of addresses that didn't resolve, and each run makes at most three such retries, so one slow lookup can't hold the rest up.
- Changed: requests whose verdict follows from the bot's name alone (browsers, user-run clients, bots with no published check) get it the moment they are logged, and the checks that need no lookup no longer count against each pass's lookup limit. The unchecked count on miriamschwab.me had been growing by hundreds a day.
- Changed: the dashboard widget and the Agent Log say the same thing about spoofed crawler names, and while some requests are not checked yet, the Spoofed count says it is a count so far. "Pending" is now "Not checked yet".
- New: four more bots are recognised. AprycoBot (AI search) is verified by its published address list or its apryco.com host names, and Epochal-Search (AI search) by its published list. RobomiriBot (search engine) and TrustedByPeople (other, including TrustedByPeople-check) are recognised only. Their full addresses are now kept, like every recognised crawler's. Press Re-check on the Agent Log to give their earlier visits a verdict.

## 1.76.0 — 2026-11-30

- New: Search for Agents. Switch it on and the site answers searches at /.well-known/search in the shape of Cloudflare's Search for Agents (GET with `q`, or the new QUERY method), returning Markdown: one section per page with its URL, title, Markdown address and summary. Every page gets the four agent:* meta tags pointing at it, and your Markdown files get a matching agent: block. It is keyword search over WordPress, and the tags say so. If your site is on Cloudflare and you turn on Cloudflare's own version, the plugin notices and stops printing its tags (or choose who answers yourself). Off by default.
- New: a "Your Markdown files need regenerating" notice, with a Regenerate now button, on every admin screen whenever a setting changes what goes into your stored Markdown (the summary settings, the Content Root Selector, the post types, Search for Agents). It stays until you regenerate, and lists every reason at once. On a multisite network, press it on each site.
- New: the MCP server serves an Agent Skill, research-site-content, to clients that load skills from MCP servers (Claude and Claude Code). It tells an agent how to search, read and cite the site with the server's tools. It follows the Agent Skills switch and needs the MCP server on. In Claude Code it loads with a Claude.ai account (Pro or Max), not with an API key.
- New: when AI Train is set to No, robots.txt also states it in the shared AI training group (User-agent: __usage_ai-training), which Microsoft, OpenAI and Anthropic have said they will read, next to a group allowing Google-Extended so Gemini answers keep working. Google can't yet separate training from those answers, so Google still trains; the setting says so. If your own robots.txt rules name Google-Extended, yours apply.
- New: the Agent Log records Agent Name Service (ANS) identity claims: the agent's ans:// name, read from the proof it sends. Like Web Bot Auth signatures, it is a claim and is never verified. Filter by it under Signals, or see it in the CSV export and the get-agent-log ability.
- New: seven more bots are recognised in the Agent Log, each with a category. Verified by reverse DNS: LargerioBot (SEO tool). Recognised only: mocop-crawler (AI search), PineWebBot and OWLer (search engines), AcumonDomainAssurance (scanner), MonolithCrawler and BoehmBot (other). Press Re-check on the Agent Log to give their earlier visits a verdict.
- Changed: OpenAI's address lists refreshed (2026-11-30): ChatGPT-User gains 2,080 addresses and the ChatGPT connector list changes by 2,084 added and 24 withdrawn. No request already in this site's log changes verdict.
- Changed: the cloud-provider address list behind the Agent Log's Cloud network signal is refreshed (2026-11-30). Azure's own list grew the most, so some older rows may now show a cloud label. It's a label, never a verdict.
- Changed: the MCP server answers resources/templates/list with an empty list instead of an error.
- Changed: Agent Insights counts requests for /.well-known/acp.json, the Agentic Commerce Protocol discovery file, under agentic commerce.
- Fixed: /ask gave the home page's Markdown address as the site address plus .md; it now gives /index.md.
- Tested with WordPress 7.2.

## 1.75.0 — 2026-11-23

- New: Google-Agent, the browser Google runs when a person asks one of its agents to do something on the web, is recognised and checked against the addresses Google publishes for it (IPv4 and IPv6). Its visits count as an AI assistant's, never as a person's page view, even though it looks like an ordinary Chrome.
- New: a ChatGPT connector calling your MCP server now reads as verified. OpenAI publishes a separate address list for connectors, GPT Actions and agentic commerce, and ChatGPT-User is now checked against it as well as against its crawler list. A crawler name such as GPTBot from one of those addresses still reads as Spoofed, because a connector address doesn't prove a crawler.
- New: thirteen more bots are recognised in the Agent Log, each with a category. Verified by the addresses its operator publishes: SeobilityBot (SEO tool). Verified by reverse DNS: Google-InspectionTool, used by Google's Rich Results Test and URL inspection, and the older Google-Structured-Data-Testing-Tool name (both SEO tools). Recognised only, since there's no published way to check them: KostoBot, getwowlink-prospector and ConvertlyftBot (SEO tools), watrsearch, TinEye and T2Bot (search engines), Kaupr and LinkedInBot (other), InternetData.io (scanner), and ethicrawl (AI training), whose published address list doesn't cover the addresses it has crawled from. A recognised bot's address is stored in full rather than cut to its network. Press Re-check on the Agent Log to give their earlier visits a verdict.
- Changed: Re-check now also clears a Spoofed verdict when the plugin no longer has any way to check the name it was given for, and marks it as can't be checked instead. A visit can only fail a check that still exists.
- Changed: Elementor's agent-readiness scanner is recognised again from the link it now sends (elementor.com/checker), as well as the old one.
- Changed: the published IP lists the Agent Log checks crawlers against are refreshed to 2026-11-23. Perplexity added eight addresses for PerplexityBot, and Anthropic added one for Claude-Agent; visits from them read Spoofed before and now verify. Alpost moved AlpostBot to a new address: visits from the new one now verify, and visits already verified from the old one keep their verdict.

## 1.74.0 — 2026-11-17

- Fixed: changing a custom field on a published post, without saving the post itself, now updates its Markdown version. This covers a field changed by code, an AI agent or the REST API. Before, the Markdown kept the old value until the post was next saved or Regenerate All was pressed. Each changed post is checked once at the end of the request, its Markdown is rebuilt only if it changed, housekeeping fields such as edit locks are ignored, and writes during ordinary page views (view counters and the like) are not watched.
- New: a Site Health check and a read-only `get-markdown-refresh-log` ability count these refreshes per day and per field over 14 days. A field that keeps causing checks that change nothing is named, so it can be added to the new `mmsar_meta_watch_ignored_keys` filter. `mmsar_meta_watch_enabled` switches the refreshes off.
- Fixed: an ampersand in a page's text now reaches its Markdown version, llms-full.txt and the MCP and WebMCP results as `&`, not `&amp;` ("Q&A" was coming out as "Q&amp;A"). Titles were already right. A `>` in the middle of a line, as in "File > Save", now comes through as `>` too. Text that looks like an HTML tag still stays escaped, so it can't turn into markup, and a `>` that would start a line stays escaped so it can't turn the text into a quote. Press Regenerate All under Settings > Agent-Ready to rebuild existing Markdown, or it updates as each post is saved.

## 1.73.1 — 2026-11-12

- Fixed: search, list and about tools now also name their MCP Apps card under the flat `ui/resourceUri` key, which the official MCP Apps SDK writes beside `ui.resourceUri`, so hosts that read either key find the card.

## 1.73.0 — 2026-11-10

- New: eleven more bots are recognised in the Agent Log, each with a category. Verified by the addresses their operators publish: HubSpot Crawler (AI assistant), 360Spider (search engine), KeenableBot (AI search; its visits from before Keenable published its list, on 9 October 2026, read as can't be checked rather than Spoofed). Verified by reverse DNS: AdsBot-Google (other) and BakenBot (AI search). Verified by both: RiverBot (AI training) and AIWebIndex (AI search). Recognised only, since their operators publish no way to check them: TechLeadsBot (other), AgentReady and RankZeroBot (scanners). A recognised bot's address is stored in full rather than cut to its network, so it can be checked. Press Re-check on the Agent Log to give their earlier visits a verdict.
- New: Claude-Agent, the browser Anthropic runs when a person asks Claude to do something on the web, is recognised and checked against the addresses Anthropic publishes for it. Its visits count as an AI assistant's, never as a person's page view, even though it looks like an ordinary Chrome. Anthropic updates that list often and the plugin ships a copy, so a Claude-Agent visit from a newer address reads Spoofed until the next update; Re-check corrects it then.
- Changed: the published IP lists the Agent Log checks crawlers against are refreshed to 2026-11-10. Anthropic added a second address block for Claude connector calls, which now read as verified from either block, and OpenAI added one block for ChatGPT-User. Nothing was withdrawn.
- Changed: WebMCP tools now return a failure as an object, with the site's message, the error code, whether trying again could work, and what kind of failure it was, so an agent can't mistake it for a result. That includes a call the tool itself turned down, such as a topic the site doesn't have, where the message still lists what to try instead. Results are unchanged.
- Fixed: the Link header check's Apache lines use `Header always merge`. With plain `Header merge`, sites running PHP through PHP-FPM got every link twice on pages WordPress built itself. Thanks to Henk van den Bor ([#1](https://github.com/miriamschwab/make-my-site-agent-ready/issues/1)).
- Fixed: on a multisite network, the Link header check's server lines now apply to the one site that ran the check: the Apache lines are wrapped in a condition on its host, and its path on a subdirectory network, and the nginx and Cloudflare instructions say how to do the same. Before, every site in the network got the links.
- Fixed: the Link header check no longer includes the homepage's shortlink in the server lines. A shortlink is different on every page, so a post ended up with two.

## 1.72.0 — 2026-11-03

- New: a Link header check under Settings > Agent-Ready, also in Site Health once a week. Some page caches (WP Rocket, WP Fastest Cache, Cache Enabler and similar) save only the page and drop the response headers, so agents and readiness checkers never see this plugin's Link headers. The check finds out, and when it happens gives you the lines to add them at server level for Apache, nginx or Cloudflare. Thanks to Henk van den Bor for the report ([#1](https://github.com/miriamschwab/make-my-site-agent-ready/issues/1)).
- New: the Agent Log Summary has a second chart, "What agents fetched": requests from identified agents split into agent files, robots.txt, your ordinary pages and not found, per day for 30 days.
- Changed: "Who is visiting" now splits traffic into People, Identified agents, Other known bots, and Unidentified or spoofed. Spoofed requests are now counted there, in the last group, instead of being left out.
- Changed: `/auth.md` now opens with the heading "auth.md for <your site name>", the form readiness checkers look for.

## 1.71.1 — 2026-11-02

- Changed: the Logs table is easier to read. Each time fits on one line ("Nov 2, 17:20", the full time on hover), the Accept detail sits on a smaller second line under Requested, the client is one word (Crawler, Browser, Script), signals appear under it instead of in a column of their own, and long details such as query strings are cut to the column with the whole value on hover.

## 1.71.0 — 2026-11-02
- New: the Summary opens with the last 30 days in numbers: bot requests, the share verified, how many different bots, Spoofed requests and visitors sent by AI, each compared with the 30 days before once the log reaches back that far. Below them, "Who is visiting": everything the log recorded, split into people (browsers), search engines and SEO tools, AI agents, and other bots and scripts, as shares for the 30 days and as stacked bars per day. Then a "Who visited" table of the busiest bots with what each is for and whether it was verified, and "What they're built for", requests by kind of bot. Each kind and the Spoofed number link to the matching entries.
- New: the Agent Log says that visits served from your hosting's cache aren't logged, so its counts may be lower than your real traffic. Also explained in the FAQ.
- Changed: the Agent Log opens on its log of requests again, in a tab now called Logs (was List). The tabs read Logs, Summary, Journeys.
- Changed: the Crawler identity box is shorter. Each count is now a link to the entries it counts and explains itself when you point at it, and the longer notes are under "How identity is checked". The list of every crawler name that can't be confirmed is gone; the Unverifiable count opens those entries.
- Changed: on the Logs tab, Export sits at the bottom of the filters, and "Entries to keep" is under "Log settings" at the bottom of the page. The AI referrals panel is gone: the Summary's "People assistants send you" card and its "Visitors sent by AI" number show the same counts.
- Changed: the Journeys tab shows only its filters and the visits. It used to repeat the Logs tab's identity, referrals, export and not-found panels.
- Fixed: Verify now and Re-check bring you back to the tab and filters you pressed them on. They used to land on the Summary.
- Fixed: deleting the plugin now also removes the Summary's cached results, which were left to expire on their own.
- Removed: the "Delete the log" button. "Entries to keep" still drops the oldest entries past the number you set, and deleting the plugin removes the whole table.

## 1.70.0 — 2026-11-01

- New: the WebMCP bridge returns `{ text, structuredContent }` for tools that have structured data (`search_content`, `list_content` and `get_about`, while `mcp_ui` is on). Every other result, and every error, stays plain text.
- Fixed: `get_about` over WebMCP described a contact card that no browser shows. The server card and `webmcp.json` now list it without the `draft` input or that sentence (`MMSAR_MCP::without_card_form()`), and a call through the bridge returns no card wording and an empty `contact.mode`. `tools/list` and MCP calls are unchanged.
- Fixed: `get_about` told every MCP client that "the card shows a contact form". Only a client that declared MCP Apps gets that sentence now; others get wording that holds with or without a card and points to the contact page (`MMSAR_MCP::about_contact_note()`). The tool description and `draft` schema are reworded to match.

## 1.69.0 — 2026-10-31

- New: `mmsar_agent_log_retain_full`, "Keep full addresses for six months", off by default. Rows the log would have reduced keep the full address and are marked `held`; every row keeps its full user-agent in `ua_full` (printable ASCII, 512 characters). After 184 days `age_retained()` reduces held rows whose verdict is `unclaimed`, `client` or still pending, leaves the rest in full, clears `held`, and clears `ua_full`. Rows the log always kept in full never carry `held`, so nothing about them changes. It runs in batches of 200 beside pruning and when the Agent Log screen opens, with no cron, whichever way the setting is. The full user-agent is in the CSV export (`user_agent`, appended) and `get-agent-log` entries. Schema 9.
- Changed: Re-check now tests every `failed` row with a full address against the operator's published ranges and moves it to `verified` when it is inside them (`MMSAR_Agent_Log::recheck_failed()`, which replaces the Anthropic-only correction from 1.68.0 and also runs once on upgrade). No DNS query, and nothing else about a `failed` row changes, so an operator verified by reverse DNS alone is unaffected.
- Fixed: the `kakao` range group now holds Kakao's whole published list. 1.68.0 bundled the eight /27s and missed the 15 single addresses listed beside them, so five genuine KakaoBot requests on 2026-10-29 read `failed`.
- Updated: crawler IP ranges re-fetched from all 24 sources on 2026-10-31; all 20 capture dates moved. OpenAI added `135.222.99.32/28` (`chatgpt-user.json`). Perplexity (`creationTime` 2026-10-28) withdrew nine addresses: `3.211.124.183`, `3.231.139.107`, `18.97.21.0/30` and three of `18.97.1.228/30`, and now writes its /29s as single addresses, which covers the same ground. Nothing else changed. Cloud-range snapshot refreshed, by address coverage: AWS +21,760 −256 IPv4, Google Cloud +66,560, Oracle +133,120, DigitalOcean +4,096, Azure +527 (its −287 range count is merging, not lost coverage), Vultr −256.

## 1.68.0 — 2026-10-29

- New: four more bots recognised by the agent log, each with a category. Verified by its operator's published addresses: `KakaoBot` (Kakao's search crawler, search-engine). Recognise-only: `FusionDiscoverBot` (Fusion Discover's public-search pilot, search-engine), `agenticweb-probe` (the agenticweb.wiki standards observatory's probe of well-known paths, scanner) and `ev-crawler` (Headline's company-sourcing crawler, other).
- From this release a page view from any of the four keeps its full address instead of being reduced to its network. Entries stored earlier keep the address they were stored with; Re-check moves their earlier `unclaimed` rows to `unverifiable`.
- `ev-crawler` is only recognised when its user-agent also names `headline.com`, because the name is generic.
- `KakaoBot` is verified by a new range group, `kakao`: the eight /27s Kakao publishes (captured 2026-10-27). On miriamschwab.me 35 of its first 37 requests came from inside them; the two outside were both robots.txt fetches (`220.64.102.3`, `121.53.80.5`), which read `failed`. `agenticweb-probe` signs its requests with Web Bot Auth, which the log records but does not verify. Fusion Discover and Headline publish no verification method.
- Fixed: the experimental MCP Apps card (`mcp_ui`) now follows SEP-1865, MCP Apps 2026-01-26. Until now no MCP Apps host would have rendered it: the `ui://` resource was served as `text/html+skybridge` (the OpenAI Apps SDK's pre-standard type), `search_content` and `list_content` returned text only, so the card had no data, and the template listened for message shapes no host sends. Now: `text/html;profile=mcp-app`, `structuredContent.results` on both tools while `mcp_ui` is on, and a template that does the `ui/initialize` → `ui/notifications/initialized` handshake, renders `ui/notifications/tool-result`, applies the host's theme and CSS variables, sends `ui/notifications/size-changed`, and opens links with `ui/open-link`. The non-standard `_meta.ui.preferred` is gone; `openai/outputTemplate` stays. With `mcp_ui` off, responses are byte-for-byte what they were.
- New: a fifth MCP tool, `get_about` (read-only, no arguments): name, role, bio, profile links, website and contact page, from `MMSAR_About`. Sources: Yoast person (the user's display name, `description`, every `wp_get_user_contact_methods()` field holding an http(s) URL, X usernames turned into `https://x.com/…`, `user_url`), Yoast organization (`company_name`, `facebook_site`, `twitter_site`, `other_social_urls`), else site title and tagline. Contact defaults to a published, unprotected page with the slug `contact`. Filter `mmsar_about`, re-sanitized afterwards (http(s) links only, strings capped, fixed keys). Listed in the server card and so registered as a WebMCP tool too.
- New: `ui://mmsar/about.html`, the `get_about` card, with `structuredContent.about`. The photo (Yoast `person_logo_id`/`company_logo_id`, else `site_icon`, thumbnail size, ≤ 80 KB) is built into the template as a data URI, not sent in the tool result. Filter `mmsar_about_photo_id`.
- New: both cards share one frame: one bridge, a "Powered by Make My Site Agent Ready, by Miriam Schwab" footer linking to the plugin page (always shown), and filter `mmsar_mcp_ui_css( $css, $card )` for theme CSS (`</style` is stripped). The in-document CSP now allows `font-src data:` for embedded fonts.
- New: MCP 2026-07-28 support, dual-era, in new `MMSAR_MCP_Era`. A message with `params._meta["io.modelcontextprotocol/protocolVersion"]` (or a modern `MCP-Protocol-Version` header) is modern: it must carry matching `MCP-Protocol-Version`, `Mcp-Method` and, for `tools/call` / `resources/read` / `prompts/get`, `Mcp-Name` (Base64 sentinel decoded) or get 400 `-32020`; an unsupported version gets 400 `-32022` listing every version the server speaks; an unknown method gets 404 `-32601`; results gain `resultType: "complete"` and `_meta["io.modelcontextprotocol/serverInfo"]`. `server/discover` is answered in both eras (supported versions, capabilities incl. the MCP Apps extension when on, serverInfo, instructions). Legacy messages are byte-for-byte unchanged (checked against dev.5's `tools/list`).
- New: `ttlMs` (default 900000) and `cacheScope: "public"` on modern `server/discover`, `tools/list`, `prompts/list`, `resources/list`, `resources/read`. Filter `mmsar_mcp_cache_ttl_ms`.
- Fixed: MCP Apps template URIs carry a content fingerprint, `ui://mmsar/about.html?v=<12 hex of md5(html)>`, in `tools/list` (`_meta.ui.resourceUri`, `openai/outputTemplate`) and `resources/list`. Claude desktop never re-sent `resources/read` after the template changed, ignoring `ttlMs`, so a theme's new `mmsar_mcp_ui_css` design never showed; a new address forces the fetch. `resources/read` accepts the bare URI or any `?v=` and serves the current template.
- New: `resources/read` is logged with its URI in the arguments column: `uri=<advertised uri>`, with `(current)`, `(stale)` (an older 12-hex fingerprint) or `(unversioned)` for templates. A URI the server does not advertise is stored as `uri=(unknown)`, and a malformed query on a template as `uri=<base>?(other)`, so a caller cannot write arbitrary text into the log.
- New: SEP-2127 Server Card at `<endpoint>/server-card` (`MMSAR_MCP::serve_spec_server_card()`), `application/mcp-server-card+json` with the extension's CORS headers and an ETag: `$schema` v1, reverse-DNS `name` (`me.miriamschwab/mmsar`), description and title capped at 100 characters, one `streamable-http` remote with `supportedProtocolVersions`, no tool or resource list. Filter `mmsar_mcp_spec_server_card`. `ai-catalog.json`'s MCP entry now points to it. The legacy `/.well-known/mcp/server-card.json` keeps its shape (WebMCP reads its tools; scanners fetch it).
- Fixed: `mcp.json` and the legacy server card declared `protocolVersion` 2025-06-18; now `2026-07-28` plus `supportedProtocolVersions` (2026-07-28, 2025-06-18, 2025-03-26), matching `server/discover`.
- New: `get_site_overview`'s about section starts with an owner line from `MMSAR_About::get()` (`MMSAR_MCP::owner_line()`): "Run by <name>, <role>." for a person, "Published by <name>." for an organization, nothing for kind `site`, followed by a pointer to `get_about`.
- New: about-card contact form. `MMSAR_About` gains `contact_api` (set through `mmsar_about`). With it and `mcp_ui` on, the about template carries a form (`mmsar-form`, `mmsar-form-title`, `mmsar-field-error`, `mmsar-status`), its CSP adds `connect-src <endpoint origin>`, and `resources/read` declares `_meta.ui.csp.connectDomains` for that origin. `get_about` takes an optional `draft` {name, email, subject, message} and returns `structuredContent.contact` {mode, draft}. Direct mode: the card GETs a `submit_token` from the endpoint and POSTs JSON with an `Idempotency-Key`. After sending it calls `ui/update-model-context` with the subject only. Send is a `type="button"` click handler, because a host sandbox without `allow-forms` blocks submission before the submit event.
- New (setting `mcp_ui_send`, off by default): app-only `send_message` tool (`_meta.ui.visibility: ["app"]`). It is listed and callable only when the setting is on, the endpoint is a route on this site's REST API, and the 2026-07-28 request's `io.modelcontextprotocol/clientCapabilities` declares `extensions["io.modelcontextprotocol/ui"]`; legacy requests never qualify. It passes the form to the route with `rest_do_request()` (GET token, then POST), so the endpoint's own validation, idempotency and limits apply. Filter `mmsar_mcp_contact_mode`.
- New: `tools/call: get_about` is logged with the draft field names it received (`draft=subject,message`, `draft=none`), never their text.
- Changed: the card frame's base CSS adds `[hidden] { display: none !important; }`.
- Fixed: Claude-User verified against Anthropic's outbound range `160.79.104.0/21` (new range group `anthropic-outbound`, new `MMSAR_Agent_Log_Verify::EXTRA_RANGES`, Claude-User only; ClaudeBot from it stays `failed`). Schema 8 runs a one-time correction: `failed` rows claiming an Anthropic name are re-judged against the corrected data (cached verdicts forgotten first) and flipped only when the result is `verified`.

## 1.67.0 — 2026-10-23

- New: three more bots recognised by the agent log, each with a category. Verified by its operator's one published address: `AlpostBot` (Alpost's search crawler, search-engine). Recognise-only: `ElevenlabsCrawler` (ElevenLabs' training crawler, ai-training) and `ElevenlabsBot` (ElevenLabs' knowledge-base fetcher, ai-assistant — it fetches what a customer adds to an agent, not a crawl).
- From this release a page view from any of the three keeps its full address instead of being reduced to its network. Entries stored earlier keep the address they were stored with.
- `AlpostBot` is verified by a new one-address range group, `alpost` (`46.105.236.247/32`, captured 2026-10-23), on the Known Good precedent. No `VERIFY_HOSTS` suffix: the operator documents the forward record `bot.alpost.ch`, not a reverse-DNS method, and the address's PTR moved from `bot.alpost.ch` to `mx2.alpost.ch` between 2026-10-22 and 2026-10-23.
- ElevenLabs publishes no IP list, rDNS convention or Web Bot Auth keys, so both names reach `unverifiable`. `ElevenlabsBot` has not appeared on live; it is matched on the bare token its documentation gives (`ElevenlabsBot/1.0`), which carries no domain to guard it with.
- Updated: crawler IP ranges re-fetched from all 22 sources on 2026-10-23 — every list unchanged (You.com's page still shows two example addresses, one of them Google's, which are not bundled); all 18 capture dates moved to 2026-10-23. Cloud-range snapshot refreshed: AWS +768 IPv4 addresses, Google Cloud +256, DigitalOcean +4,096, Azure −243 (its +338 −717 range count is re-splitting, not lost coverage; `4.160.0.0/12` is now one block, so `SignalsTest`'s partial-/24 case moved to `40.80.161.0`). Oracle, Linode and Vultr unchanged.

## 1.66.0 — 2026-10-21

- New: four more bots recognised by the agent log, each with a category. Verified by reverse DNS: `ibou-search` (ibou's newer crawler, the same French operator as `IbouBot`, search-engine). Recognise-only: `PoliasBot` (the German search engine Polias, search-engine), `Vento9` (an independent German-language search engine, search-engine) and `ExaUser` (Exa's user-triggered fetcher, ai-assistant — its sibling `ExaSearchBot`, the automatic crawler, stays ai-search).
- From this release a page view from any of the four keeps its full address instead of being reduced to its network, which is the half with a deadline: an address reduced at storage time can never be checked against a list published later. Entries stored earlier keep the address they were stored with.
- `ibou-search` uses the documented `ibou.io` hostname check only, following `IbouBot`. ibou also publishes a range file; it is deliberately not bundled, because a stale bundled range turns a range miss on a PTR-less address into a reported forgery. Re-checked 2026-10-21: every address in ibou's published `188.241.38.0/24` that has a PTR resolves under `ibou.io`, and sampled hosts forward-confirm.
- The other three publish no method. Polias states that its addresses change (Hetzner Cloud) and that the user-agent is what to rely on; Exa signs requests with Web Bot Auth, which this plugin records but does not verify. All three reach `unverifiable`.
- `Vento9` is guarded in `AGENT_DISCLOSURES` by `vento9.com`. The operator's docs name the bot "Vento9Bot" while it sends `Vento9/1.0`, so the bare operator name is matched — which covers both forms and stores one clean label — and the domain keeps it from being worn by accident.
- `Polias-KI`, Polias's documented chat fetcher, is deliberately not added: it has not been seen and no full user-agent is published for it.
- Updated: bundled crawler IP ranges re-fetched from all 21 published source files on 2026-10-21. **Anthropic withdrew 24 of its 38 prefixes** (1,136 → 1,037 addresses, `creationTime` 2026-10-20) and added none; **OpenAI widened `9.129.0.0/17` to `/16`**. The other 15 operators were unchanged, including Amazon's 816 addresses and DuckDuckGo's 486. All 17 capture dates moved to 2026-10-21, so `ranges_captured()` now reports it.
- The Anthropic withdrawal was taken only after checking it against live traffic: every log entry claiming `ClaudeBot` (516 verified rows, 47 addresses), `Claude-SearchBot` (20, 5) and `Claude-User` (56, 4) sits in a prefix Anthropic kept, so nothing that read `verified` became `failed`. Judged by address coverage, not by range count.

## 1.65.0 — 2026-10-16

- New: JSON-LD for each page (off by default). A page's structured data is served at its address plus `.jsonld` (front page: `/index.jsonld`) as `application/ld+json` with CORS `*`, advertised by `<link rel="alternate" type="application/ld+json">` and a matching `Link` header. The body is the graph the page embeds: Yoast SEO's, including the plugin's Markdown pointer when Structured Data is on. Renamed posts redirect, as on `.md`. JSON-LD a theme prints by itself is not included. This is the per-page half of specification.website's Schemamap proposal; the `/schemamap.xml` index and `rel="schemamap"` are deliberately not shipped.
- Checked: bundled crawler IP lists re-fetched from every operator on 2026-10-16. All unchanged.
- Updated: the cloud-provider network list behind the Agent Log's cloud signal, refreshed from each provider's 2026-10-16 lists. Applies to older entries too, since the signal is worked out on read.
- New: when the NLWeb `/ask` endpoint is on, every page advertises it with a `<link rel="nlweb">` tag and a matching `Link: <…/ask>; rel="nlweb"` header, as NLWeb's discovery convention asks. Before this, `/ask` was findable only through llms.txt and the API catalog. Nothing is sent while NLWeb is off or a page owns the `/ask` address.

## 1.64.0 — 2026-10-15

- New: one more recognised bot, with a category. Recognise-only: BitMoversBot (other), Byte Dev Limited's research crawler. No address list or reverse DNS is published, so it reads as unverifiable.
- From this release, BitMoversBot's page views keep their full address instead of being reduced to the network. Not retroactive.
- Changed: Re-check now reopens `unclaimed` entries that name any recognised bot, not only bots with a verification method. A recognise-only bot's entries from before it was recognised move from `unclaimed` to `unverifiable`, matching its later entries. The first press after updating also picks up bots recognised in earlier versions. No DNS lookups are made for them. The count and the reset are scoped per agent and verdict, so a bot reopened for its `unclaimed` entries doesn't also reopen its `unverifiable` ones.
- Checked: bundled crawler IP lists re-fetched from every operator on 2026-10-15. All unchanged since 2026-10-13.

## 1.63.1 — 2026-10-13

- Updated: bundled crawler IP lists re-fetched from every operator on 2026-10-13. Anthropic +10 addresses, OpenAI +5 ranges and −1 (`172.185.193.176/28`). No logged request came from the withdrawn range, and none marked Spoofed came from the new ones. All other lists unchanged.
- 1.63.0 was not released on its own and ships inside this version.

## 1.63.0 — 2026-10-13

- New: six more recognised bots (eight names), each with a category. Verified by the one address cl0q publishes: cl0q-crawler, cl0q-discovery and cl0q-favicon (search engine). Recognise-only: cl0q-node (search engine), SojournerBot (search engine), Sogou web spider (search engine), CorpusBot (other), AstraBot (search engine).
- cl0q-node is cl0q's crawler software run by third parties on their own servers, so it has no verification entry and is never judged against cl0q's address. The three operator-run names are matched in full, never as a bare `cl0q`.
- CorpusBot and AstraBot are recognised only with `corpus.blog` and `junx.dev` in the user-agent. `BeansLLM-CorpusBot`, an unrelated bot already in the log, is not recognised as CorpusBot.
- Sogou web spider (`crawl.sogou.com`, undocumented) and SojournerBot (Web Bot Auth only, not verified by this plugin) stay unverifiable.
- New: every AI catalog entry carries two or three `representativeQueries`, which ARD registries index for search. Before, most built-in entries had one and endpoints from Your Endpoints had none.
- New: an "Example questions" field per endpoint under Settings > Agent-Ready > Your Endpoints, published only in the AI catalog. `queries` in `mmsar_register_endpoint()` and the `set-endpoint` / `list-endpoints` abilities. Up to five are kept.
- The OKF bundle's catalog entry stays `text/markdown`. ARD's conformance tool asks for `profile="urn:air:agent-skills"` on Markdown entries, but the bundle is not an Agent Skill and OKF defines no media type.

## 1.62.0 — 2026-10-08

- New: seven more recognised bots, each with a category. Verified by reverse DNS: Google-GeminiNotebook and Google-NotebookLM (AI assistant), Google-Read-Aloud (other). Recognise-only: meta-webindexer (AI search), meta-externalfetcher (AI assistant), meta-externalads (other), SiteAuditBot (SEO tool), VisionHeight (scanner).
- Google-GeminiNotebook is listed above `Gemini`, which it contains, so it is stored under its own name rather than as `Gemini`.
- Changed: an unrecognised bot that puts its name at the end of a browser-shaped user-agent keeps the name when the log cuts it to 80 characters. Its own `(compatible; …)` comment moves to the front, verbatim. Only rows filed as a crawler are affected; browsers and scripts are stored byte-identically. Not retroactive.
- SiteAuditBot (`bot.semrush.com`, undocumented) and VisionHeight (`scan.visionheight.com`, not yet confirmed on a full logged address) stay unverifiable.

## 1.61.1 — 2026-10-06

- Fixed: the NLWeb `/ask` endpoint now understands NLWeb protocol v0.54, the format NLWeb's own server uses, where the question is sent as `{"query": {"text": "..."}}`. Those requests got a "missing query" error before. They now get a v0.54 answer: an `Answer` with the matching pages as schema.org objects, a `Failure` for errors, and v0.54-style events when they ask for streaming. Requests that send `query` as text keep getting the same response as before. `/openapi.json` now documents both request formats, the question parameter, and that `/ask` can answer as an event stream.

## 1.61.0 — 2026-10-06

- New: llms.txt stays under 30,000 characters. When the root index would be longer, sections that already have their own scoped index (like `/media/llms.txt`) are shortened to one line linking to that index, largest first, until it fits. Nothing is dropped. The `mmsar_llms_txt_budget` filter changes the limit, or turns it off with 0.
- Fixed: Markdown versions of posts and pages now open with the title as a heading (`# Title`). WordPress renders the title outside the post content, so the body started straight in on the first paragraph, and readers that skip frontmatter saw a document with no title. Stored versions update when a post is saved, or all at once with Regenerate All. llms-full.txt, which already prints each title, does not repeat it.

## 1.60.0 — 2026-10-05

- Fixed: the Schema Map at `/schema-map.xml` now follows NLWeb's Schema Feeds spec. It used a format of its own that a reader following the spec could not read, and it listed `llms-full.txt` and `/ask`, which are not schema feeds. It now lists your RSS feed, with its type written both as the spec's `sf:contentType` element and as the `contentType` attribute NLWeb's own crawler reads, so either can use it. llms.txt already points agents to llms-full.txt, and `/ask` is now listed with your other endpoints in llms.txt and the API catalog. Before this, the Schema Map was the only place that pointed to it.
- New: when Yoast SEO's schema aggregation endpoint is on, robots.txt gets a second `Schemamap:` line for Yoast's map at `/schemamap.xml`, which lists its schema.org feeds per post type. Yoast stopped adding that line itself in version 27.5, so crawlers starting from robots.txt couldn't find those feeds.
- New: a "List the Schema Maps in robots.txt" checkbox under the NLWeb toggle, on by default. Google Search Console reports the `Schemamap:` line as "Syntax not understood". Google ignores the line, so crawling isn't affected, but you can switch it off if you'd rather not see the warning. The maps stay available either way.
- Changed: a `Schemamap:` line another plugin already added no longer stops this plugin from adding its own. Developers: `mmsar_schema_map_feeds` entries now take a `content_type` (old RSS entries still work), and the new `mmsar_schemamap_urls` filter adds maps to robots.txt.

## 1.59.0 — 2026-10-05

- New: calls to the MCP server have their own Surface filter on the Agent Log screen, "MCP calls", and their own `mcp` category in the `get-agent-log` ability, so you can see whether anything uses the tools and not just finds them. They used to be counted under Agent documents, where one MCP session wrote several rows against one row per document, so the Agent documents count now reads lower, for earlier dates too. The MCP description files (mcp.json and the server card) stay under Agent documents.
- Fixed: the "MCP calls" filter now shows every MCP call its count includes. Some recorded in early September 2026 were filed as browser traffic, which the log hides by default, so the count said 158 and the list showed 146. A browser never makes an MCP call, so these now show whatever they were filed as, like WebMCP calls.

## 1.58.1 — 2026-10-05

- Updated: the bundled crawler IP lists, re-fetched from every operator on 2026-10-05. Anthropic added two ranges and OpenAI 27, and OpenAI withdrew three (`172.182.204.0/24`, `172.182.214.0/24`, `172.182.215.0/24`); no request in the log this was tested on came from those three. Every other operator's list was unchanged.
- 1.58.0 was not released on its own and ships inside this version.

## 1.58.0 — 2026-10-05

- New: 13 more bots are recognised by the agent log, each with a category. Verified by reverse DNS: IbouBot (Ibou, search engine), Baiduspider (Baidu, search engine), coccocbot (Cốc Cốc, search engine), FindFiles (file search engine), Iframely (link previews, other) and crawl-engine (a European search engine's crawler, search engine). Verified against the operator's published IP list: Amzn-SearchBot (Amazon's search crawler for Alexa and similar, AI search). Recognised but not verifiable: IsonSearchBot (search engine), Website-Toolkit (SEO tool), LivelapBot (other), the Rank Math and WPMU DEV broken-link checkers (SEO tools), and AgentReadyScanner (Elementor's agent-readiness scanner, scanner).
- Amazon publishes Amzn-SearchBot's list as single cloud addresses, which change. If Amazon starts using a new one before the plugin is updated, its requests read "Spoofed" until then. The `mmsar_agent_log_verify_ranges` filter can add an address without waiting. Amzn-SearchBot is never judged against Amazonbot's hostnames, and the other way round.
- FindFiles, crawl-engine and AgentReadyScanner are only recognised when the user-agent also names their operator (findfiles.net, creasource.dev, github.com/elementor), because the names alone are generic or easy to copy.
- The two broken-link checkers run inside WordPress plugins on the server of a site that links to yours, so recognising them keeps a web host's address, not a reader's.
- Not retroactive: from this release, page views from these bots keep their full address. Earlier entries from the seven verifiable bots that were stored with a full address can be settled with the Re-check button on the Agent Log screen. Earlier entries from the other six keep "Unclaimed" but now show their category.
- New: `/.well-known/webmcp.json`, also at `/.well-known/webmcp`, lists the tools your pages register through WebMCP, with each tool's name, description and input, the script that registers them, and a link to the MCP server card. Served only while WebMCP is on, and on by default then, with its own switch ("WebMCP tool list (webmcp.json)"). No specification defines this file; it is generated from the same source as the page, so it can't drift from what a page offers. Requests for it are logged as an agent document, `webmcp.json`, shown in the Agent Log's default view even when a browser made them, and it is listed in the api-catalog, the Agentic Resource Discovery catalog and llms.txt.
- For developers: `/.well-known/webmcp.json` can be changed with the `mmsar_webmcp_manifest` filter. The `mmsar_mcp_server_card` filter now also reaches the tools WebMCP lists and registers, because both are read from the server card.
- New: an Agent Log Summary finding for WebMCP use. When agents in visitors' browsers call your WebMCP tools three times or more in 30 days, the Summary says how many calls, from how many networks, which tools, which pages they read and what they asked about, and how often webmcp.json was fetched, with a link to those rows. Silent below that, so your own test call does not show up as use.
- New: WebMCP calls have their own Surface filter on the Agent Log screen, "WebMCP calls", and their own `webmcp` category in the `get-agent-log` ability. They used to be counted under Agent documents. Older rows move too, since the category is worked out when the log is read. Requests for webmcp.json stay under Agent documents.
- Fixed: a crawler whose hostname was right but did not resolve when checked, which is what a DNS timeout looks like, was marked "Spoofed" and never checked again. It now reads "No DNS" and is retried, like a missing reverse record. A hostname under someone else's domain, or one that resolves to a different address, is still "Spoofed". Entries already marked "Spoofed" are not changed.

## 1.57.0 — 2026-10-04

- New: WebMCP (off by default, needs the MCP server). Pages offer the MCP server's read-only tools to an AI agent working in the visitor's browser, through `document.modelContext`, so it can search the site, list content, read a page (the one it is on, by default) and get an overview. The tools are read from the server card and every call goes to the MCP endpoint, so nothing is implemented twice. A small inline script checks for the API and stops in browsers without it; where it exists, the bridge script loads from a versioned path. Calls are logged under their own surface, `WebMCP JSON-RPC`, with the caller's address shortened to its network, because the caller is a person's browser. They appear in the Agent Log's default view, unlike other browser rows.
- New: a WebMCP settings section, with the current status, the tools a browser gets, and a field for origin-trial tokens. Each token is checked when saved (right site, WebMCP trial, not expired, not third-party) and printed as an `origin-trial` meta tag on every page, whether or not the bridge is on, since a token serves any WebMCP tools on the site. Site Health warns when WebMCP is in use and its token is missing or expires within 14 days.
- Changed: the MCP server card lists each tool's annotations.

## 1.56.0 — 2026-10-04

- New: MCP `list_content` and `search_content` take an optional `topic`, the slug of a category, tag or other public taxonomy term attached to the content types the plugin serves. A slug shared by several taxonomies matches all of them. An unknown slug returns an error that lists the site's topics instead of an empty result. New filter `mmsar_mcp_topic_taxonomies`.
- New: `get_site_overview` has a `topics` section listing the 40 most-used topics with their slugs, so an agent can find what to pass as `topic`.
- New: the Agent Log records what an MCP tool call asked for, not only which tool. A content type, a topic, the page `get_content` served (stored as its path, never as typed) and the overview sections are stored only after they match something on the site. They appear under the detail on the Agent Log screen, in the visit view, in a new `arguments` column at the end of the CSV export, and in the `get-agent-log` ability. Two calls to one tool asking for different things are now two entries. The log table gains a column (schema version 7) on update.
- New: an option to store what agents search for through the MCP server (Settings > Agent-Ready > Agent Request Log). Off by default. Anything that looks like an email address or a phone number is replaced before storage, and each query is kept to 300 characters.
- New: suggested privacy-policy text for the Agent Log under Settings > Privacy, which mentions search terms only when that option is on.

## 1.55.1 — 2026-10-04

- Changed: on the Agent Log Summary, information cards are marked FYI (was "What it means"), and both card labels are now coloured badges.
- Changed: clearer wording when no visitors from AI assistants have been counted yet.

## 1.55.0 — 2026-10-01

- New: noindex is respected. A page Yoast SEO or Rank Math marks noindex (per post, or by its type's default) is left out of `llms.txt` and its scoped indexes, `llms-full.txt`, the OKF type indexes, root counts and log, MCP `search_content` and `list_content`, and NLWeb. The `.md` URL, OKF concept file and MCP `get_content` still serve it. On by default (`respect_noindex` in `llmmd_settings`, absent reads as on). Each SEO plugin is read only while it is active, and `blog_public = 0` is deliberately ignored. New filter `mmsar_post_is_noindex` (bool, `WP_Post`). Rank Math's reading follows its stored settings and has not been tested against a live Rank Math install.
- New: IndexNow, off by default. Submits the changed URLs to `api.indexnow.org` on `shutdown` of the save request (`wp_after_insert_post`), no cron. The old URL goes too when a post is unpublished, protected or re-slugged (not when it is switched to noindex: post meta is already saved when the hook runs, so the before-state reads as noindex too), and is exempt from the 60-second dedupe that absorbs the block editor's double save. Key file at `/{key}.txt`, served ahead of `redirect_canonical`. Skipped when Yoast SEO Premium, Rank Math Instant Indexing, the IndexNow plugin or AIOSEO's IndexNow add-on submits; `mmsar_indexnow_handled_elsewhere` covers others. The settings toggle shows the last submission's outcome. Disclosed in a new External services section in `readme.txt`.
- New: Agent Log Summary, the default view. `MMSAR_Agent_Insights` reads the last 30 days (agent log, referral counts, listed content) and returns findings under `read`, `cited` and `broken`: Markdown uptake by crawler, edited pages no AI search crawler re-read, low coverage, pages AI assistants fetched to answer people, referrals, training crawlers reading despite `ai-train=no` (or despite the decline below), and 404s for known agent standards (A2A, MCP, OpenAPI, ACP/UCP, OAuth and others) with what to do about each. Each has a threshold and stays silent below it. Failed identities are never counted; verified rows and user-run clients are, unconfirmed ones are reported alongside. `compute()` is pure and tested; results are cached for an hour and dropped when a setting they read changes. URLs without `view` that carry a filter, address or page still open the list, so old links keep working. The dashboard widget shows the top finding; new read-only ability `make-my-site-agent-ready/get-agent-insights`.
- New: decline AI training crawlers (`mmsar_decline_training`, off). The training tokens in `mmsar_training_crawler_tokens()` get `Disallow: /` in place of `Allow: /` plus Content-Signal, with groups added for tokens not already listed. Google-Extended is excluded because it also governs Gemini grounding. `MMSAR_Robots_Allow` now records each group's user-agents and skips groups made only of declined tokens; without that, an advertised endpoint's `Allow:` would be written into every declined group (12 on the test clone). The switch-on time is stored so the Summary can count reads after it, with two days' grace.
- New: visitors sent by AI assistants, off by default and only with the agent log on. An inline script (`wp_print_inline_script_tag`) posts to `/wp-json/mmsar/v1/referral` only when the referrer or `utm_source` names one of twelve assistants. The server re-classifies, counts the resolved permalink (never the sent path), throttles per address for 30 minutes in a transient, and stores daily counts in a new table, `{prefix}mmsar_referrals`, kept 400 days. Shown as a panel on the Agent Log screen. Not written to the agent log, whose categories and identity checks are built for agents.
- Changed: the Cloud network signal is assessed on HTTP-client rows as well as browser rows. `MMSAR_Agent_Log_Signals::cloud_assessed()` decides for `for_row()`, `get_signal_counts()` and the Signals filter alike; the filter's SQL widens to `client_type IN ( 'browser', 'http' )`, held to that helper by a test. Named crawlers are still not assessed. On HTTP clients it is attribution: an unnamed axios or curl caller on AWS now shows as one. Derived on read as before, so it covers rows already in the log; nothing new is stored.

## 1.54.0 — 2026-09-29

- New: eight more bots recognised by the agent log, each with a category. Verified by published IP list: KnownGood-Verifier (scanner) and Inoreader (other). Recognised only: CaelLabSearchSpider (search engine), SEOJuice-SearchBot (SEO tool), Dataprovider.com, Feedly, Miniroll and Quest (other).
- Known Good publishes one address, bundled as its own range group. If it moves before the next release, add the new address with `mmsar_agent_log_verify_ranges`.
- Quest is recognised only when its user-agent also names `qwertious.org`. The bare word already appears inside Friendica's `Request/…` and `python-requests`.
- Dataprovider.com documents reverse DNS, but the one full address seen had no reverse record, so it is recognised and not verified. Its page views, previously filed as a script or fetch tool, are now filed as a declared crawler.
- Not retroactive: page views from these bots keep their full address from this release on. Older entries from KnownGood-Verifier and Inoreader can be settled with Re-check; older entries from the other six keep Unclaimed and show their category.

## 1.53.1 — 2026-09-28

- New: Settings > Agent-Ready > Summary in Frontmatter, one checkbox each for `excerpt:` and `description:`. Both default to on; an install updating from an earlier version keeps both (a missing setting reads as on). Stored as `frontmatter_excerpt` / `frontmatter_description` in `llmmd_settings`. Both remain protected core keys, so the `mmsar_frontmatter` filter cannot write them back in.
- Saving a change shows a notice that existing markdown needs Regenerate All, and a warning when the markdown would be left with no summary line (excerpt off, and the description off or with no source).
- With the description off, the `wpseo_saved_indexable` handler returns before asking Yoast anything.
- The two boxes are only read as "off" when the settings form itself was submitted (a hidden marker field). A save from code that leaves the keys out keeps what was stored, rather than switching both summaries off.
- 1.53.0 was a clone-only test build and ships inside this version.
- Fixed: WordPress 7.0's post-excerpt block sets `excerpt_length` to 101 at `PHP_INT_MAX` on every admin request, so markdown rebuilt from wp-admin got ~100-word excerpts and markdown rebuilt from the block editor or WP-CLI got the site's length. The converter now lifts that core filter around its own `get_the_excerpt()` call. Regenerate All evens out existing markdown.

## 1.52.1 — 2026-09-28

- Readme updated for 1.52.0. No code change.

## 1.52.0 — 2026-09-28

- New: `description:` in the markdown frontmatter, after `excerpt:`, from Yoast SEO's resolved meta description (`YoastSEO()->meta->for_post()`), so template-based descriptions are included. Omitted when there is none; `excerpt:` is unchanged.
- Yoast saves its data on `wp_insert_post`, after the plugin's `save_post` pass, so the plugin also hooks `wpseo_saved_indexable` and regenerates when the description line changed.
- New filter `mmsar_frontmatter_description` (string, `WP_Post`) to override or supply the description, e.g. from Rank Math, All in One SEO or SEOPress, which are not read directly yet. `description` joins the protected core keys.
- Regenerate All adds descriptions to existing markdown.
- 1.51.0 and 1.51.1 were never released on their own and ship inside this version.

- Fixed: backslashes were stripped from stored markdown. `update_post_meta()` unslashes its value, so escaped quotes in frontmatter strings and backslashes in inline code were lost between conversion and storage, which could leave the YAML invalid. Every write now goes through one helper that slashes first. Regenerate All repairs existing markdown.

## 1.51.0 — 2026-09-28

- New for developers: the `mmsar_frontmatter` filter adds fields to every markdown version's YAML frontmatter. It receives an array of extra fields and the `WP_Post`, and returns the array; the plugin writes and escapes the YAML. Values: string, number, boolean, or a flat list of strings. See the README.
- Core keys cannot be overridden or removed. Invalid keys (anything outside `^[a-z][a-z0-9_]*$`), nested arrays and empty values are skipped; line breaks in values become spaces.
- Existing markdown picks up new fields when a post is saved or Regenerate All is pressed.

## 1.50.0 — 2026-09-24

- New: nine more bots recognised by the agent log, each with a category. Verified by reverse DNS: Qwantbot and LohiSoftBot (search engines), DataForSeoBot and PoweredByBot (SEO tools). Recognised only: DomainStatsBot and QlyzeBot (SEO tools), MapTheNetBot and Micro.blog (other), Amazon Quick's web crawler (AI assistant).
- DomainStats documents reverse DNS, but its hostname resolves back to only one of the three addresses seen, so it is recognised and not verified.
- PoweredByBot is recognised only when its user-agent also names `keywordseverywhere.com`.
- Amazon Quick is stored as `Amazon Quick (amazon-Quick-on-behalf-of)`, without the per-customer identifier its user-agent carries. Its page views, previously filed as Browser, are now filed as a declared crawler.
- Not retroactive: page views from these bots keep their full address from this release on. Older full-address entries from the four verifiable bots can be settled with Re-check; older entries from the other five keep Unclaimed and show their category.

## 1.49.0 — 2026-09-23

- Changed: robots.txt is no longer counted as an HTML page view. It has a surface and a category of its own, and entries logged before this release as a page view of `/robots.txt` are counted under it too, without being rewritten. A `robots.txt` file on disk is served without WordPress and cannot be logged.
- New: feeds are logged, under a Feeds category — every feed WordPress serves, including `304 Not Modified` polls. A feed request another plugin redirects is not logged. Each entry records the feed's canonical path.
- New: `robots` and `feed` in the Agent Log screen's Surface filter and in the `get-agent-log` ability's `surface` filter and `surface_categories` counts. Neither is an agent document or a page view.
- Both are logged whenever the log is on, whatever the page-view setting.
- Privacy: a feed read in a browser or a desktop reader is stored at network level. A self-hosted reader such as Miniflux keeps its full address only from a cloud-provider network.
- Also: `/favicon.ico` is no longer logged as a page view on sites without a favicon file.

## 1.48.0 — 2026-09-23

- **New: three signals for browser-shaped traffic in the agent log.** An agent driving a real browser sends exactly what a person's browser sends, so it was filed as a browser, the population every share is measured against. None of the signals is a verdict, and none moves a row out of the browser count.
- **Signed:** the request carried a Web Bot Auth signature (RFC 9421) naming the operator it claims, as cloud browser agents such as ChatGPT agent do. Recorded, not verified.
- **Cloud network:** the request came from a published AWS, Google Cloud, Azure, Oracle, DigitalOcean, Linode or Vultr range. That describes the network, not the visitor: some VPN and corporate-proxy users arrive the same way. Worked out from the stored address when the log is read, so it covers older entries too. The ranges are bundled and dated.
- **Came from a link here:** the request followed a link on the site. Only yes or no is kept, never the Referer.
- **Not covered:** agents that run inside the person's own browser (Claude for Chrome, Perplexity Comet) remain indistinguishable from a reader.
- **Screen, export and ability:** a Signals filter and column; `signature_agent`, `same_site` and `cloud_network` CSV columns; a `signals` block, per-entry `signals` and a `signal` filter in `get-agent-log`.
- **Privacy:** a person following a link on the site to an agent file, such as the footer llms.txt link, is now stored at network level like a page view. New privacy section in the readme.
- **Corrected:** the page-view setting claimed rows never store the address a visitor typed. They have stored it as requested, query string included, since 1.27.0; the setting now says so. Nothing stored has changed.
- **Fixed:** IPv6 addresses with a zero group in their first half were reduced to an invalid value that kept part of the interface ID (`2001:db8::1` became `2001:db8::1::`). The reduction now always produces a valid network address. Existing entries are unchanged.

## 1.47.1 — 2026-09-23

- **Removed: agent log entries are no longer copied into the Activity Log plugin.** The copy predated the log's own table and screen, carried less than the Agent Log screen shows, and passed full IP addresses — including for entries this log stores only at network level, and on sites where Activity Log was set not to collect IPs at all. On some hosts it never ran, because Activity Log's API isn't loaded on front-end requests.
- **Existing copies in Activity Log are left alone.** They belong to that plugin and can be cleared from its own screen.

## 1.47.0 — 2026-09-23

- **Fixed: Claude Code sessions are no longer reported as forged.** Claude Code, including the Claude desktop app's Code tab, fetches from the user's own machine and still identifies as `Claude-User`, with a `claude-code/<version>` token in the user-agent. A request from someone's machine can never come from Anthropic's published IP ranges, so every one of those sessions read Spoofed — often the most engaged agent traffic in the log.
- **New verdict: User-run client.** A crawler name sent by software on a person's machine. Neither Verified, because nothing can confirm it, nor an accusation. A `Claude-User` claim without the token, from outside Anthropic's ranges, is still Spoofed; a server-side fetch from Anthropic's ranges is still Verified.
- **Changed: Claude Code's requests are logged as "Claude-User (claude-code)" and stored against the network,** on every surface, because the address is a person's and there is nothing to verify against it.
- **Not retroactive.** Earlier versions stored every `Claude-User` request under the bare name and kept no token, so older Claude-User entries reading Spoofed may include Claude Code sessions and can't be told apart. The Agent Log screen and the `get-agent-log` ability say so beside the count.
- **`get-agent-log`** gains a `client` verdict, count and filter value.
- **ChatGPT-User and Perplexity-User are unchanged.** Nothing shows their clients fetching from user machines.

## 1.46.1 — 2026-09-22

- **Changed: markdown weighted equally with HTML now gets markdown.** `text/markdown, text/html, */*` names markdown, which no browser does, and gives it the same weight as HTML. That tie used to go to HTML, and on a host whose edge converts pages to markdown the agent then received the edge's noisier conversion instead of the plugin's clean one. What protects visitors is unchanged: markdown must be named explicitly, and a wildcard never counts towards it.
- **The 404 path follows the same rule** for its Markdown body, so a page and its 404 can't disagree about what a client wanted. JSON 404s keep the strict rule: a tie still goes to HTML.
- **Changed: clearer Agent Log labels.** HTML page views that mentioned markdown now read "wanted markdown" (markdown won, but the page has no markdown version) or "accepts markdown" (HTML was preferred), instead of "asked for markdown" for both. Older entries keep the old label.

## 1.46.0 — 2026-09-22

- **New: 11 more crawlers recognised, each with a category.** Verified by reverse DNS: CensysInspect (scanner), l9scan from LeakIX (scanner), archive.org_bot from the Internet Archive (other) and YandexBot (search engine). Verified against the operator's published IP list: Cortex Xpanse from Palo Alto Networks (scanner). Recognised without a verification method, so they read as Unverifiable: AgentTrustBot (scanner), fyndbot (search engine), TheWebReport (other), ntu-sa-crawler (other), YaK from Linkfluence (monitoring) and um-LN from Ubermetrics (monitoring).
- **Cortex Xpanse is shown as "Cortex Xpanse (Palo Alto Networks)".** Its user-agent is a sentence with no product name in it, so it is matched on the operator's name and stored under the more precise label.
- **YaK and um-LN are only recognised when the user-agent also names the operator's domain,** the same guard LinkupBot and SSI-Nutch carry. Without it, the three-letter `YaK` would have matched names like "Kayak". Older entries still match, including ones whose stored label was cut at 80 characters.
- **AgentTrustBot was deliberately left unverified.** Its operator documents reverse DNS under `agenttru.st`, but the address it actually crawled from is on the operator's own published list and does not resolve there. Following the documentation would have called the genuine crawler a forgery.
- **Recognising a crawler keeps its future page views at full address** rather than reduced to the network. Not retroactive: earlier Cortex Xpanse and um-LN entries were stored at network precision, because neither user-agent reads as a bot, and stay that way.
- **Press Re-check on Settings > Agent Log** to give existing entries for the five verifiable crawlers their verdict. The six recognise-only crawlers show their category straight away and keep the Unclaimed verdict they were logged with.

## 1.45.1 — 2026-09-14

- **Fixed: unrecognised callers are no longer all stored under the same label.** The Agent column showed page after page of identical `Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like` rows — and they were identical in the database, not just on screen. An unrecognised user-agent was kept as its first 80 characters, and in a browser user-agent every one of those is boilerplate that each browser of that family sends identically, while the version and product that tell two callers apart sit past the cut. On one site a single label covered 725 requests from 339 different addresses.
- **The shared boilerplate is now removed before truncating,** so the stored label carries the part that varies: `(Macintosh; Intel Mac OS X 10_15_7) Chrome/141.0.0.0 Safari/537.36` instead of the prefix every Chrome sends.
- **This stores less than before, deliberately.** Widening the limit or recording a synthesised browser signature would both make ordinary visitors more distinguishable from one another, and ordinary page views are recorded here as a denominator, not as subjects — the same reason their addresses are stored as a network. The platform is kept because it says something real; a crawler name inside a user-agent comment is never touched, so a bot recognised in a later release still matches rows stored before it.
- **Not retroactive.** Entries already recorded keep the label they were stored with.

## 1.45.0 — 2026-09-14

- **New: FeedBurner and Feedbin are recognised.** Both are feed fetchers, categorised alongside Miniflux. Recognition means their requests are labelled and categorised, and — the part that matters — their addresses are kept in full rather than reduced to a network.
- **Neither can be verified, and neither gets a verification entry.** Feedbin publishes no IP ranges and no hostname convention. FeedBurner's traffic genuinely comes from Google — it resolves under the `google-proxy-*.google.com` mask Google documents for its user-triggered fetchers — but Google's published list of fetcher names does not include `FeedBurner`, and a convention documented for an operator's other crawlers is not a promise about this one. Reusing Google's suffixes would verify today's requests and accuse a real Google fetcher of forgery the first time it moved.
- **Recognising now and verifying later is deliberate,** because the two have different deadlines: an address reduced today can never be checked against a list published tomorrow, while a hostname suffix can be added whenever the operator documents one.
- **WhatsApp was checked and deliberately not recognised.** `WhatsApp/2.23.20.0` requests arrive from residential broadband, not from Meta — WhatsApp builds link previews on the sender's own device, so those requests are a person sharing a link, and their phone fetching the page. Recognising the name would make this plugin store that person's full IP address, which is exactly what the network-level storage rule exists to prevent. Before recognising any name, it is worth asking whether the software runs on the operator's servers or on someone's phone.
- **Twitterbot is unchanged** and still reads Unverifiable, correctly: X publishes no verification method, and its requests arrive from shared CDN addresses that could belong to any customer on the same infrastructure.

## 1.44.1 — 2026-09-14

- **Fixed: forged-identity rows no longer read "spoofed by Mozilla".** When the log can tell who was behind a forged crawler identity it names them, and the name was being taken from the wrong part of the user-agent — the first token before a slash, which is `Mozilla` for almost every crawler that writes itself as `Mozilla/5.0 (compatible; SomeBot/1.0; +https://example.com/bot)`. The real product name was being discarded. Rows like this appeared on live traffic as soon as 1.44.0 started catching forgeries.
- **The name now comes from the part of the user-agent that actually identifies the operator:** the token containing `bot`, `crawler`, `spider` or `scraper`, or failing that the host of the `+https://…/bot` self-identification URL, which is a domain the operator owns.
- **Where a user-agent contains neither, no attribution is shown at all.** A guessed name is worse than a blank — a blank already means "nothing explains this row", which is both true and readable. Nothing changed about *which* rows can be attributed: a verified crawler is still never named as the author of someone else's forgery.

## 1.44.0 — 2026-09-14

- **New: PetalBot and YouBot can now be verified** instead of reading as `Unverifiable`. Prompted by the CCBot result in 1.42.2 — "this operator publishes no method" had been recorded once, when each crawler was added, and never revisited. Every recognised name without a method was re-checked against the operator's own current documentation.
- **PetalBot** is reverse-DNS only; Huawei publishes no ranges. Huawei documents **two** hostname suffixes, `petalsearch.com` and `aspiegel.com`, and both are used — the address that confirmed it, `114.119.144.17`, resolves under the newer one, while the older is still documented and dropping it would accuse a caller Huawei still vouches for.
- **YouBot** publishes both methods, so the range is checked first and a miss falls through to reverse DNS rather than deciding. You.com documents the pattern `youbot-{octets}.search.you.com` and states that legitimate requests come from `68.67.112.0/24`.
- **Verification immediately separated a real YouBot from a forged one.** The same name arrived from two places: `68.67.112.111`, which matches both published methods, and `34.139.213.96`, which resolves to Google Cloud and also claimed `cohere-ai` in the same window. Both previously read `Unverifiable` and were indistinguishable.
- **Four crawlers were checked and deliberately left unverifiable,** because their operators publish no method this plugin can safely use: MJ12bot (Majestic states it cannot restrict the crawler to fixed addresses and offers a pre-arranged header instead), SemrushBot (states it uses no consecutive IP blocks), meta-externalagent and facebookexternalhit (Meta documents no verification mechanism), and Bytespider (ByteDance publishes nothing official). Several of these do have working reverse-DNS on some addresses — using an undocumented convention would verify those and turn every genuine caller without it into a false accusation of forgery, which is the one outcome this feature treats as worse than having no feature.
- **Existing rows do not re-decide themselves.** A verdict is cached for a week and the log cannot notice that the plugin has learned a new operator, so PetalBot and YouBot rows already recorded keep their old reading until the **Re-check** button on Settings > Agent Log is pressed.

## 1.43.0 — 2026-09-14

- **New: Googlebot, bingbot and Applebot are recognised.** All three already carried a reverse-DNS verification method and a crawler category here. They were absent from `AGENTS` — the one list that decides whether a caller's address is kept — and nothing about them was ever unrecognised except that.
- **What the omission cost.** Every page view from the three largest search crawlers on the web was stored against a network rather than an address, so none of it could ever be verified; and under the `agents` page-view mode, which records "recognized crawlers only", none of it was recorded at all. Sites on that mode will see these three in the log for the first time after this release.
- **Changed: anything the log reads as a crawler keeps its full address,** even when this release has never heard of the name. The rule was previously "is the name already on the recognised list" — a list that grows — so a crawler's page views were reduced right up until the release that learned its name, and reduction is not reversible.
- **The LinkupBot case, stated plainly.** LinkupBot arrived in August announcing `bot@linkup.so`. It was recognised weeks later, and Linkup publishes a single `/32` to verify against. By then 303 of its page views were on file at network precision against an address they could no longer be tested against. `Unverifiable` on those rows is a fact about this log, not about Linkup.
- **Human traffic is unaffected,** and the gate is deliberately not `is_self_declared_bot()` on its own. That test matches a `bot`/`crawler`/`spider`/`scraper` token at a word ending, which is how these names are really written and also how a phone called CUBOT is written; wrong there costs a mislabelled row, wrong here would cost a person's full address. `detect_client_type()` runs the browser shapes first — `Sec-Fetch-Mode: navigate`, `Sec-Fetch-Dest: document`, `Sec-CH-UA` — so a phone browser resolves as a browser and keeps the reduction. An agent driving a headless browser keeps it too, being indistinguishable from a reader.
- **Not retroactive, and it cannot be.** Rows already stored at network precision stay that way, and a re-check reads them as `Unverifiable` rather than judging an address the log no longer holds.

## 1.42.2 — 2026-09-14

- **New: CCBot is named in `robots.txt`,** with the same `Allow: /` and `Content-Signal:` group the other AI crawlers get — by default `search=yes, ai-input=yes, ai-train=no`. CCBot is Common Crawl's crawler and the plainest training case of the list: Common Crawl trains nothing itself, it publishes the corpus other operators train on, so a page it collects ends up in datasets belonging to operators this site will never see a request from. Naming it is the one place the site gets to state its terms to all of them at once, rather than leaving it to general rules that say nothing about training.
- **This declares, it does not block.** Content-Signal is an emerging convention and nothing is known to honor it yet, CCBot included. To keep Common Crawl out rather than tell it your terms, add a `User-agent: CCBot` / `Disallow: /` group in the extra robots.txt directives box under Settings > Agent-Ready — Common Crawl does honor a Disallow, and owner-supplied text is appended last in the filter chain so nothing can strip it. The plugin still writes no `Disallow` of its own, deliberately: that is the owner's call, not a default.
- **CCBot is now verified rather than read as `Unverifiable`.** Common Crawl publishes both methods — a range file at `index.commoncrawl.org/ccbot.json` and forward-confirmed reverse DNS under `crawl.commoncrawl.org` — and this release uses both. CCBot was already recognised and categorised as AI training; what it had no way to do was prove it was CCBot, which on a training crawler is the identity most worth forging. Common Crawl says so itself: it is aware of crawlers falsely identifying as CCBot and asks that the user-agent be verified.
- **Reverse DNS is IPv4-only here, by Common Crawl's own statement,** so the bundled prefixes carry the published IPv6 `/56` and that list is the only evidence an IPv6 caller can be settled by. Asserted as its own case rather than left to follow from the code.
- **Both methods together also absorb a stale range file.** The bundled ranges age — that is the standing cost of shipping them instead of fetching them, and a prefix added after capture otherwise reads as `failed`, which is this plugin's one accusatory verdict. For an operator that documents rDNS too, a range miss falls through to the reverse lookup instead of deciding. Common Crawl's four IPv4 prefixes are small enough that this is a question of when, not whether. Captured 2026-09-14; the upstream file's own `creationTime` was 2026-08-11.
- **Existing CCBot rows do not re-decide themselves.** A verdict is cached for a week and the log has no way to notice that the plugin has learned a new operator, so rows already recorded as Unverifiable keep reading that way. They now appear in the **Re-check** button's count on Settings > Agent Log — pressing it discards the cached verdicts and re-runs them. This is the one job that button exists for.

## 1.41.0 — 2026-09-14

- **New: every recognised crawler carries a category** — AI training, AI search, AI assistant, search engine, SEO tool, monitoring, scanner, or other bot. Shown under the agent name in the Agent Log list and Journeys, filterable as **Crawler type**, and returned by `get-agent-log` as `crawler_category` (per entry and per `by_agent` row), a `by_crawler_category` breakdown, and a `crawler_category` input filter (`ai` selects all three AI categories). Assigned by what the operator documents that specific bot doing.
- **Derived on read, never stored**, through the same matching that decides the identity verdict — so entries logged before a crawler was recognised are categorised too, and a tag can be corrected without touching the table.
- **New: 27 more crawlers recognised.** Verified by reverse DNS: AhrefsBot, Barkrowler. Verified against published IP lists: SeznamBot, MojeekBot, SERankingBacklinksBot, DuckDuckBot, ShapBot, SofyaBot. Recognised only (read as Unverifiable): PetalBot, ExaSearchBot, SemrushBot, MJ12bot, AwarioBot, Screaming Frog SEO Spider, PublicWWWBot, mwmbl, trendictionbot, Pandalytics, Google-CloudVertexBot, OraBot, EtherdeckBot, LyonlBot, Miniflux, Twitterbot, facebookexternalhit, Slackbot-LinkExpanding.
- **Recognition changes what is stored**: a recognised crawler's page views keep the full address instead of the network, which is what makes verification possible. Not retroactive — rows already stored at network precision stay that way, and a re-check reads them as Unverifiable rather than judging an address it no longer has.
- **Fixed:** `get-agent-log` failed its own output validation whenever the returned page included a not-yet-checked entry, because `verified_at` is null there and the schema only allowed a string.

## 1.40.0 — 2026-09-14

- **New: an Open Knowledge Format (OKF v0.2) bundle at `/okf/`.** Publishes this site's content as a browsable tree of typed Markdown "concept" files — one per published post/page, each with YAML front matter (`type`, `title`, `description`, `resource`, `tags`, `modified`) — plus a per-post-type index and a root index, so an agent can ingest the whole corpus in one pass instead of scraping page by page.
- **Reuses the same Markdown already generated for the `.md` URLs**; nothing is converted twice. Deliberately does not ship the spec's optional packaged `.tar.gz` archive or a `references/` directory — the first adds real generation cost for a convenience nothing here requires, the second exists to mirror externally cited standards that ordinary post content doesn't have.
- **New: `/okf/log.md`**, a change log generated from each concept's own last-modified date (newest first, 200 most recent) — not a hand-maintained editorial log, since WordPress content has no such thing to draw from.
- **Advertised from `/llms.txt` and the Agentic Resource Discovery catalog**, the same way `llms-full.txt` is — not from a Link header on every page, to avoid saying it twice.
- **New feature toggle: OKF bundle**, on by default like the plugin's other document-only features.

## 1.39.0 — 2026-09-14

- **New: a TDMRep reservation header.** Sends `tdm-reservation` on every response — `1` if you reserve the right to object to text and data mining of your content, `0` if you don't — which is the machine-readable form the EU's Copyright in the Digital Single Market Directive (Article 4) requires for that reservation to actually count; without it, mining is permitted by default. It is a legal notice, not a technical block: it stops no request.
- **The reservation value is not a new setting to configure.** It is derived from the existing AI Train answer in Content Signals, because the two conventions answer the same underlying question for two different audiences, and stating one thing in one and the opposite in the other is a contradiction with no good resolution. Set AI Train and both now agree automatically.
- **New: an optional Policy URL setting.** Sent as a `tdm-policy` header alongside the reservation, and only alongside an actual reservation, so a would-be licensee has somewhere to ask rather than just a closed door.
- **New feature toggle: TDM reservation (TDMRep)**, on by default like the plugin's other document-only features — it changes no existing response body, only adds headers.

## 1.38.0 — 2026-09-14

- **New: SSI-Nutch is recognised in the Agent Log.** SSI (ssi.inc) runs a broad web crawler built on Apache Nutch. Until now its requests were logged as ordinary page views, which had a cost beyond the label: an unrecognised crawler's page views are stored against the network rather than the full address, so the evidence needed to identify it was being discarded on every visit and cannot be recovered afterwards. Recognising the name is what stops that.
- **Recognition here is not endorsement, and the log says so.** SSI publishes no IP ranges and no reverse-DNS convention, so there is nothing to check a claim against: requests under this name reach `Unverifiable` — a claim was made and this plugin cannot settle it — and never `Verified`. That is the same standing CCBot has had since it was added.
- **The name is guarded by a disclosure requirement**, as `LinkupBot` is: `SSI` is a generic initialism and Nutch is an off-the-shelf crawler anyone can run, so the name alone is cheap to wear. A user-agent claiming it is only recognised when it also discloses `ssi.inc`; one that does not is logged as an unrecognised self-declared crawler and is never accused of anything.
- **No `robots.txt` group was added for it.** The crawler groups this plugin writes state a site's Content Signals to operators it has decided to address by name, which is a policy choice rather than a consequence of recognising a crawler in the log. The two lists are deliberately separate.

## 1.37.3 — 2026-09-14

- **Identity checks can no longer run the request past PHP's time limit.** A verification pass was bounded by a fixed 20-second budget tested only *after* each lookup returned — so the next lookup was always allowed to start, and a reverse-DNS call against an address that does not resolve blocks for seconds. A pass measured here took 32.8 seconds against that 20-second budget. Most shared hosts stop a request at 30 seconds, and being stopped is a fatal: the blank "critical error" page rather than a slow screen.
- **The budget is now derived from the host's own limit instead of being a fixed number.** It subtracts the time the request has already spent rendering the page, since it is the total that gets stopped and not the pass, then keeps half of what remains — leaving room for a lookup still in flight and for the response itself. A host with no limit, which includes WP-CLI, keeps the full budget. The budget is only ever reduced, never raised.
- **A pass also stops while there is still room for another lookup as slow as the slowest one it has seen.** The reserve is measured rather than assumed, because resolver latency belongs to the host and the addresses, not to this plugin. Where slow lookups recur it ends a pass roughly one lookup early; where every lookup is fast it reserves nothing and the whole budget is still used. It cannot anticipate a first, isolated stall — that case is what the budget cap above exists for.
- Whatever a pass does not finish stays pending and is picked up by the next one, exactly as before. No verdict is skipped, only deferred.

## 1.37.2 — 2026-09-13

- **Fixed a regression in 1.37.1 that stopped LinkupBot verifying at all.** 1.37.1 applied the LinkupBot disclosure requirement when identifying a stored log entry. That was right for entries holding a raw user-agent, and wrong for the ones holding the crawler's canonical name: a recognised request is stored as just `LinkupBot`, and asking whether that contains `linkup.so` answers no — so every entry from the crawler the guard was written for came out `Unclaimed`, and no address check ever ran. A value byte-identical to a canonical name is now accepted without the test, because it was written by the labelling step, which had already applied the guard and kept only its result.
- The exemption is byte-exact on purpose. Name comparison is otherwise case-insensitive, which reads `LinkUpBot` and `LinkupBot` as the same string — so a looser exemption would admit linkup.com's unrelated crawler under Linkup's name and judge it against Linkup's address, which is the accusation the guard exists to prevent. A spelling variant cannot have come from the labelling step, so it is treated as a raw user-agent and still has to disclose.
- 1.37.1 was never released; this is what it should have been.

## 1.37.1 — 2026-09-13

- **Fixed: a newly recognised crawler's existing log entries stayed `Unclaimed` forever.** `Unclaimed` means no recognised name was found in the user-agent — but the set of recognised names grows with the plugin, so every request a crawler made *before* it was added holds that verdict and nothing ever retried it. The Re-check control skipped `unclaimed` entirely. It now reopens those rows, on the same condition it already applied to `unverifiable`: only where the claimed name is one this release can actually check, which is what stops it meaning "re-check everything" — the overwhelming majority of unclaimed rows are browsers and unbranded tools that claim nothing.
- **An entry whose address was reduced to a network is never judged as a forgery.** Page views from user-agents this plugin does not recognise as crawlers are stored at network precision, so a crawler's requests from before it was recognised are on file without a full address. Asking whether that network sits inside an operator's published range gets the answer "no" — and "no" is reported as a forged identity. That would have accused a real crawler on evidence discarded at storage time, in bulk, the moment those rows were reopened. Such rows now read `Unverifiable`, which is what they are: something was claimed, and this entry cannot settle it.
- **The `LinkupBot` disclosure requirement now applies to verification, not only to labelling.** Identifying a *stored* entry works on the raw user-agent, where the guard added alongside LinkupBot support had never run — so linkup.com's unrelated job-listings crawler matched the name on a case-insensitive substring and would have been judged against linkup.so's address. It is left `Unclaimed` and never accused, which is what the guard was for.
- The Re-check control no longer offers entries whose verdict provably cannot change, so its count returns to zero instead of sitting on screen permanently.

## 1.37.0 — 2026-09-13

- **Fixed: one caller no longer splits into two journeys.** The Journeys view grouped visits by exact address, but this log deliberately records a caller at two precisions — a page view from a user-agent it does not recognise as a crawler is stored against the network, while that same caller's request for an agent file keeps its full address. Every unrecognised crawler's visit was therefore torn in half: its page views in one journey, its `llms.txt`, `.md` and MCP requests in another, each looking like a different caller. On live traffic that affected 7 of the agents in a 400-request sample, and it hid the most revealing journey on the site — a crawler doing full agent discovery interleaved with reading pages, shown as two unremarkable halves. Visits are now grouped by network and declared name, which reunites them.
- Where a visit spans both precisions the screen says so, and the expanded sequence shows which address made each request. Following an address from the list view now shows that caller's whole network for the same reason; callers within it are still told apart by the name they declare. Nothing about what is stored changed — the full address is still recorded, still shown, and is still what identity verification runs against.
- **New: LinkupBot is recognised in the Agent Log.** Linkup (linkup.so) runs a web-search API that AI applications query for grounding, so its crawler is in the same category as PerplexityBot and OAI-SearchBot: it reads your pages so they can be cited in answers, not to train a model. Until now its requests were logged as ordinary page views rather than agent traffic, which meant they were invisible in the log's default read.
- Its identity is verified against Linkup's published range file rather than by reverse DNS, because the address it crawls from has no PTR record. The file currently lists a single prefix, `35.198.113.100/32`, captured 2026-09-13 — so a LinkupBot claim from anywhere else now reads as forged rather than undecided.
- **LinkupBot also gets its own group in `robots.txt`**, alongside GPTBot, ClaudeBot and the rest: an explicit `Allow: /` and the site's Content-Signal line, which by default declares `search=yes, ai-input=yes, ai-train=no`. It is listed on the same rationale as PerplexityBot — a crawler that reads to answer questions rather than to train — so what the group does is state the site's terms to an operator that will quote it, and keep it off general rules that may be stricter than the owner intends. Change the declaration for every listed crawler in Settings > Agent-Ready.
- **A second, unrelated crawler spells its name the same way:** `LinkUpBot`, from linkup.com, a job-listings aggregator. Because name matching is case-insensitive it would have been recorded under Linkup's name and then judged against Linkup's addresses, which would have labelled a real crawler as forged. So a LinkupBot claim is only accepted when the user-agent also discloses `linkup.so` — the thing an impersonator cannot borrow without pointing at the operator it is impersonating. The job crawler is logged as an unrecognised self-declared crawler instead, and is never accused.

## 1.36.0 — 2026-09-10

- The existing list is untouched and is still what the screen opens on: same columns, same filters, same pagination, and every existing link to it still lands there. The two are tabs on one screen, filters carry across, and each address in the list is now a link into that address's journeys — which is the shortest route between a single interesting row and the question it raises.
- **New: a Journeys view on the Agent Log screen.** The flat list answers "what did agents fetch"; this answers the question it cannot — what one caller did, in order. Requests are stitched back into visits: one address and one declared agent, with no gap longer than 30 minutes between consecutive requests. Each visit opens into the sequence of requests it was made of.
- The identity is the address *and* the declared name, not the address alone. A client that renames itself partway through is two different things asking, and merging them would invent a journey nobody made — so it appears twice, and the screen says so.
- Visits are built from a bounded window of the most recent matching requests rather than the whole table. The log has no upper size, so grouping across all of it would grow without limit on exactly the sites that log the most. The summary line says how many requests the window covered, and warns when the oldest visit shown may be missing its first requests because it began before the window did.
- Single-request visits are hidden by default — a caller that took one thing and left is a row, not a journey — with a button to include them. Where every visit is a single request, the screen says which filter took the sequence apart rather than showing an empty table.
- A visit is labelled with the most decisive verdict among its requests, so one confirmed identity is not hidden behind rows that happened to be checked later. Spoofed visits carry their attribution, as in the list view.
- The visit gap is filterable via `mmsar_agent_log_visit_gap`. The log table gains an index on address and time for this view; it is added on upgrade with no action needed.

## 1.35.0 — 2026-09-07

- **New: forged crawler identities are now attributed to whoever sent them.** Verification could say a request claiming to be GPTBot was `failed`; it could not say what it actually was. That left the most useful fact invisible — that a single address had presented six operator names inside one second, which is one client wearing six masks rather than six operators misbehaving. A spoofed row now keeps the identity it claimed and gains an `attributed_to`, reading as "GPTBot — spoofed by Ora" on the Agent Log screen and carrying the field in the `get-agent-log` ability.
- **The shipped rule names no vendor.** An address presenting several crawler identities in one burst, at least one of them honestly, is treated as a single client, and its forged rows are attributed to the name it declared for itself. Scanners announce a name nobody publishes a check for (`unclaimed` or `unverifiable`), which is what makes this safe: **a verified crawler is never used as an attributor**, so the feature cannot produce "ClaudeBot, spoofed by GPTBot". Verified in a test that puts a forged row on the same network as a verified Amazonbot and leaves it unattributed.
- **Known scanners can be named explicitly** through `mmsar_agent_log_scanner_signatures`, for the case the correlation cannot reach: a run that forges every identity it sends and declares nothing honestly. That happened on 2026-09-05, where only the request path gave the client away. Ora ships as the single default, matched on `ora.ai` in the user-agent and on the `/__ora-404-probe-` path prefix — **not** on the word "Ora", which appears inside `collaboration` and would have mislabelled a real article as scanner traffic.
- **Correlation is on the network, not the exact address, and that is not a shortcut.** The log deliberately stores one client under two addresses: an unrecognized crawler's ordinary page views are anonymized to the network while its requests for agent-facing files keep the full address. Roughly a third of a scan run lands under the anonymized form, so matching exact addresses would miss it. Reducing both to the same key with `anonymize_ip()` rejoins them by construction.
- **Derived per read, never stored, and bounded to a 30-minute burst.** Attribution is an inference from neighbouring rows rather than a fact about the request, and inferences go stale — a datacenter address is reassigned, and a stored mapping would keep accusing whoever holds it next. Tested at +13 minutes (attributed), +43 minutes (not), and +1 month on the same address (not).
- Aggregate counts are unchanged on purpose: the `agent` column still means "what this request claimed to be", which is what makes a forgery visible at all.

## 1.34.1 — 2026-09-07

- **Refreshed the bundled crawler IP ranges for OpenAI and Perplexity.** Verification judges a claimed crawler identity against these lists, so a prefix an operator publishes after the capture date turns a genuine crawler into a `failed` verdict — the "confident wrong accusation" the verdict vocabulary exists to avoid. OpenAI's bundled list was ten months behind.
- **OpenAI: 254 → 257 prefixes**, unioned across `gptbot.json`, `searchbot.json` and `chatgpt-user.json`. Four added (`191.232.238.96/28`, `191.233.197.0/28`, `191.234.167.144/28`, `191.235.99.160/28`) and one withdrawn by OpenAI (`52.255.109.112/28`). The three files' own `creationTime` values differ a lot — gptbot 2025-10-30, searchbot 2026-01-02, chatgpt-user 2026-09-04 — so a single file is never the whole picture and all three must be unioned.
- **Perplexity: unchanged at 12 prefixes, and that is the finding.** The published files came back byte-identical to what was already bundled. `perplexitybot.json` still carries `creationTime` 2025-02-07 because Perplexity has not republished it, so the old capture date reflected the operator's publishing cadence rather than stale bundling. No PerplexityBot `failed` verdict was ever caused by this data being behind.
- **The reported capture date moves 2025-02-07 → 2026-08-18.** `ranges_captured()` returns the *minimum* across the four operators, so one laggard made the whole dataset report as roughly nineteen months old when three of the four were current. Anthropic's list (2026-08-18) is now the oldest; it and DuckDuckGo's are untouched and verified byte-identical after the edit.
- **Still bundled, still not fetched.** This is the release-time refresh the 1.24.0 decision prescribes, not a step toward a scheduled fetch — see the decisions log for why the plugin does not call third-party services on a timer.

## 1.34.0 — 2026-09-07

- **New: a retiring URL now warns agents before it stops working.** The OpenAPI document has said since 1.20.0 that "retiring routes will carry `Deprecation` and `Sunset` headers before they stop working" — and nothing in the plugin could emit either header. The promise was real; the mechanism did not exist. That is the same defect as a spec describing a response the code never returns, one level up: a client that trusted the statement and watched for the headers would have been told nothing at all, right up until the URL 404'd. `mmsar_deprecated_surfaces` now takes a schedule, keyed either by path (`/llms.txt`) or by REST route (`/mmsar/v1/mcp`), and the matching responses carry the headers.
- **Both headers go out in the format their own specification requires, which is not the same format.** `Deprecation` is an RFC 9745 Item Structured Header whose value is a Date — an `@` followed by a Unix timestamp (`Deprecation: @1790812800`). `Sunset` is an RFC 8594 HTTP-date in IMF-fixdate form (`Sunset: Fri, 01 Jan 2027 00:00:00 GMT`). Mixing the two up is the easy mistake and would leave a client unable to parse either. Where the schedule gives a policy URL it is advertised with the IANA-registered `deprecation` and `sunset` link relations rather than an invented one.
- **New: `info.x-lifecycle` in the OpenAPI document.** States the versioning scheme, names both header specifications and their wire formats, and lists exactly what is scheduled for retirement with its dates. It is derived from the same schedule that drives the headers, so the prose, the structured block and the headers are one source of truth — retiring a route updates all three by doing it, not by remembering to edit a description.
- **Empty by default, and therefore untoggled.** With nothing scheduled, no response gains a header and the document reports an empty list. An inert default cannot change a response, so a feature switch would only be one more thing to explain.

## 1.33.2 — 2026-09-07

- **Fixed: the OpenAPI document overstated what the MCP endpoint returns on a 400.** It said the body would be a JSON-RPC error with code `-32700`, which is true only when the request body is valid JSON of the wrong type. A body that is not parseable JSON never reaches the endpoint at all: WordPress's REST server rejects it with `rest_invalid_json`, in the site's own `Error` shape, before any route callback runs. The endpoint's own code has always been explicit about this; the spec was not, so an agent generating a handler from it would have been ready for one shape and surprised by the other. The 400 now documents both, as a `oneOf` over the two schemas.
- **New: a typed `JsonRpcError` schema for the MCP endpoint's failures.** The 400 and 429 previously carried a prose description and no schema, so nothing in the spec said what the body would actually contain. The schema covers the JSON-RPC error object and documents what each code means — `-32700` parse error, `-32600` invalid request, `-32601` method not found, `-32602` invalid params, and `-32000` for the rate limit. Every error response in the document is now typed except the two `.md` routes, which answer in Markdown by design and say so.
- **New: `connect-src` is named explicitly in the MCP App panel's Content-Security-Policy.** The panel is self-contained and fetches nothing, and `default-src 'none'` already denied it — but a directive left unstated cannot be distinguished from one an author forgot, which is exactly what a reviewer or an audit sees. It names the origin of this site's own MCP endpoint, derived from `rest_url()` rather than hardcoded, so it remains accurate where the REST API answers from a different host or port. `frame-ancestors` deliberately stays open: the panel is framed by whichever MCP host rendered it, and pinning that to the two best-known hosts would break every other client for no gain the sandbox does not already provide.

## 1.33.0 — 2026-09-07

- **New: Amazonbot is named in `robots.txt`,** with the same `Allow: /` and `Content-Signal:` group the other AI crawlers get. Amazon documents Amazonbot as its general crawler whose fetches are *eligible for AI model training* — the same position GPTBot and ClaudeBot are in, and the reason it gets the same treatment rather than a `Disallow`: the crawl stays allowed, and the Content-Signal line states what the content may be used for. Prompted by a live log where Amazonbot was one of the busiest clients on the site with no group addressing it, so it fell through to the general rules.
- **Amazon's two narrower tokens are not listed, on purpose.** `Amzn-SearchBot` (search-adjacent surfaces such as Alexa and Rufus) and `Amzn-User` (a fetch made for one person's action) are documented as never crawling for training, so a group for either would restate what the site's general rules already say.

## 1.32.0 — 2026-09-07

- **Fixed: renaming a post left its Markdown address broken forever.** WordPress keeps a renamed post's old URL alive — it records the old slug in `_wp_old_slug` and `wp_old_slug_redirect()` turns the old address into a 301 — but that handler only runs on a WordPress 404, and a `.md` request is not one: it matches this plugin's own rewrite rule, so `is_404()` is false and core never looks. The `.md` mirror was therefore the one spelling of a renamed page that stayed permanently dead while every other spelling quietly kept working. Found in a live log, where Amazonbot fetched a post's pre-rename `.md` URL and got a 404 that the same URL without the suffix would have redirected.
- **The mirror now reads the same record core does** and 301s to the renamed post's `.md` URL, applying core's own `old_slug_redirect_post_id` filter on the way — so a site that has already taught WordPress where its renamed posts went does not have to teach this plugin separately, and the two surfaces cannot disagree about where a page went.
- **Fixed: a renamed post's old URL redirected a browser and 404'd an agent.** `MMSAR_Not_Found` ran at `template_redirect` priority 2, ahead of core's `wp_old_slug_redirect()` and `redirect_canonical()` at 10 — so for any client that asked for Markdown or JSON, this plugin declared the request unrecoverable while WordPress was still holding the recovery. One address, two behaviours, split by `Accept`. The handler now runs at 11: core's redirects go first, and the recovery response is what happens when there is genuinely nothing to redirect to.
- **Fixed: only some of the generated documents were refreshed when content changed.** Saving a post cleared `llms.txt` and `llms-full.txt` but not the per-section indexes, which cache for a day and list the same posts under the same `.md` addresses — so a rename refreshed one index immediately and left `/writing/llms.txt` and its siblings advertising the retired address for up to 24 hours. Every content hook now calls `mmsar_flush_generated_documents()`, which is the single place that knows the full set, rather than re-listing part of it.
- **Redirects are logged as `Markdown (redirect)`**, under the Markdown surface rather than Not found, with the *requested* path as the detail — so the log shows which retired addresses agents are still holding, which is what says whether a stale link is worth chasing.
- **For developers:** `mmsar_md_redirect_post_id` filters where a retired `.md` URL is sent, for redirects this plugin cannot see by itself — a redirect plugin's own rules, a manual map, an import that changed every address at once. Deliberately *not* implemented by asking the site over HTTP where `/old-path/` ends up: that would catch more, at the cost of a loopback request on the exact code path a crawler guessing at addresses hits hardest.

## 1.31.4 — 2026-09-07

- **Fixed: an agent using Node's built-in fetch was recorded as a browser**, and browser rows are excluded from the Agent Log's default view — so the log was hiding exactly the traffic it exists to surface. The check treated *any* `Sec-Fetch-*` header as a browser signature, and Node's fetch (undici) sends `Sec-Fetch-Mode: cors`. Found in a live log where ten Markdown fetches from `OraBot/1.0 (+https://ora.ai/bot)` and from a bare `node` user-agent, seconds apart from one address, all sat under **Browser**.
- **The test is now a document navigation** — `Sec-Fetch-Mode: navigate` or `Sec-Fetch-Dest: document`, or Chromium's `Sec-CH-UA` — rather than the presence of any one header. A page load produces that shape and the Fetch API cannot ask for it: `fetch()` rejects `mode: 'navigate'` outright. `Sec-Fetch-Site` and `Sec-Fetch-User` are no longer consulted, because neither separates the two populations.
- **New: a client that announces itself as a bot is recorded as a declared crawler**, even when the name is not one this plugin knows — a `bot`, `crawler`, `spider` or `scraper` token, or the `+https://example.com/bot` self-identification link. It is a claim rather than a signal, so it is tested only after the browser shapes, and it changes nothing about the identity check: an unrecognised name still reports as *unclaimed*, because there is still no claim that can be checked.
- **Not retroactive, and it cannot be.** The headers were never stored, so every existing entry keeps the client type it was given. Entries recorded between 1.26.0 and 1.30.1 under-count scripts and fetch tools and over-count browsers; anything comparing those shares across this version boundary is comparing two different classifications.
- **New: the Surface filters say what they cover.** Hovering a Surface option now explains it, and **Agent documents** — the one whose name cannot describe it, because it is defined as everything that is not a page view, a markdown response or a 404 — lists the actual documents it covers with their request counts, read out of your own log. A surface added in a later version appears there on its own, so the list cannot go stale.
- **New: "What agents looked for and did not find".** A panel under the log groups every 404 by the address that was asked for, with how many agents asked and when it was last seen, so a crawler working through a URL pattern the site could support is visible as a pattern instead of as scattered rows. It opens by default when you filter to *Not found*.
- **Those totals are a floor, and the panel says so.** One 404 per agent and address is recorded every five minutes, so a client walking a URL list is counted far fewer times than it called. The order is the signal; the counts understate persistent guessing.
- **Changed: filters apply as you tick them.** No more pressing *Apply filters*. Ticks are batched behind a short pause so combining three or four does not reload between each one. With JavaScript off the button is still there and the screen works exactly as before — every view is still a plain URL you can bookmark or send to someone.

## 1.30.1 — 2026-09-04

- **Changed: the two dashboard widgets are now one.** 1.29.1 added a second widget for the identity-check backlog, and it overlapped the existing one on three things — the forged-identity count, the "log is switched off" notice, and the link through to the full log — so a dashboard with both showed the same facts twice. The single **Agent Log** widget carries the forged count, anything waiting on an identity check with the *Verify now* and *Re-check* buttons, and the list of recent requests, in that order.
- **The surviving widget keeps the `mmsar_agent_log` id it has always had**, so an existing install keeps its dashboard position and Screen Options state. Only the title changed, from "Recent Agent Requests" to "Agent Log", because the widget now does more than list recent requests.
- Unchanged and deliberate: the widget still never runs an identity check on load. It counts only, and its buttons post to the same capability-gated handlers the Agent Log screen uses.

## 1.29.1 — 2026-09-04

- **New: an "Agent Identity Checks" dashboard widget.** It shows how many logged requests are still waiting on an identity check, broken down by the crawler each one claimed to be, and carries the *Verify now* and *Re-check* buttons so a backlog can be cleared from the dashboard instead of from the log screen. Pressing a button returns you to the dashboard with the result, rather than dropping you on a different page.
- **The widget never verifies anything on load.** Identity checks make DNS lookups that can block for seconds, and the dashboard is the first screen an administrator opens. It reads counts only; the checks still run exclusively when a button is pressed, on the same capability-gated handler the log screen uses.
- **Changed: the agent request log's toggle now says what switching it off does.** New entries stop being recorded and nothing already recorded is deleted — the log stays readable and exportable until it is cleared deliberately. That was already how it behaved; nothing said so.
- **Fixed: the same toggle claimed that page views are never recorded.** That stopped being true in 1.25.0, when the page-view setting was added, and the description was never updated.
- **Changed:** with the log switched off, the Agent Log screen now names how many entries are being kept and that only clearing the log removes them.

## 1.28.0 — 2026-09-04

- **New: a real filter bar above the log.** Checkbox groups for surface, client and identity, so views can be combined: agent documents *and* Markdown, read by crawlers *and* browsers. It is a plain GET form, so every view is a URL that can be bookmarked or sent to someone.
- **New: export what you are looking at.** With filters active the export offers both "Export this view" and "Export everything", each labelled with its row count. The filtered export walks the same id cursor, so it stays correct while the log is being written to.
- **Changed: clearing the log now takes real intent.** It had no confirmation at all: one click on a button sitting inches from Export destroyed every entry. It has moved to the bottom of the screen, below the data, and requires typing DELETE before the button enables. The typed word is checked on the server too, so the disabled button is a convenience rather than the guard.
- **Changed: the crawler identity panel is readable.** The verdict counts are a row of tiles instead of a run-on line, and the explanation is one idea per bullet instead of five consecutive paragraphs.
- **Fixed:** a call to a method removed during this release's refactor would have made every `get-agent-log` request fatal. Caught by static analysis before shipping.

## 1.27.0 — 2026-09-04

- **New: filter the log by what was asked for, not just who asked.** A Surface filter on the Agent Log screen and a `surface` input on the `get-agent-log` ability, splitting requests into agent documents, Markdown, HTML pages and not-found. Combined with the client filter this answers the question the log exists for: did a real crawler read the agent-facing documents, or only the HTML.
- **New:** the ability returns `surface_categories` counts alongside `client_types`, so the split is visible without paging through entries.
- **Changed: page views now record the URL as the visitor requested it**, query string included, instead of only the page it resolved to. The resolved page is still used for throttling, which is what stops a caller writing unlimited entries by varying a query string; storing and throttling were never the same job. Internal search terms are therefore recorded as typed.
- **Fixed:** the page-view setting ran each option's explanation straight on from its label with no separator, so it read as one sentence and changed font midway. Explanations now sit under their option.
- **Changed:** the page-view help text no longer pushes a retention limit. Keeping everything is reasonable when the log is being used to answer a question about agent behaviour over time.

## 1.26.0 — 2026-09-04

- **New: every entry records what kind of client made the request.** A declared crawler, a real browser engine, or a script or fetch tool. The distinction comes from headers a browser cannot avoid sending, chiefly the `Sec-Fetch-*` set, which no fetch tool sends. An agent using a fetch tool is therefore recorded as a script even when it borrows a browser's user-agent string, which is the case that matters.
- **New:** a Client column and filter on the Agent Log screen, a `client` filter and `client_types` counts on the `get-agent-log` ability, and a `client_type` column on the CSV export.
- **Browser page views are hidden by default.** This is an agent log, and once every page view is recorded a screen listing them all shows mostly people. Those entries are still recorded, because they are the denominator every share is computed against; they are one click away under Browsers or Everything.
- **What this does not do:** tell people from machines. An agent driving a real headless Chrome sends exactly what a reader does and is indistinguishable here. It separates browser engines from HTTP clients, which is a different and more answerable question.
- **Dev:** log schema bumped to version 4. Entries recorded before this release cannot be classified retroactively, because the headers were never stored, and show as not recorded.

## 1.25.0 — 2026-09-04

- **New: the agent log can record every page view, not only those from recognized crawlers.** The page-view setting is now a three-way choice: off, recognized AI agents only (what the old checkbox did), or every page view including human traffic. The middle option quietly skewed every percentage taken from this log — an unrecognized client's requests for agent-facing files were recorded while its ordinary page views were not, so anything unbranded appeared to read nothing else. On one twelve-day sample that made agent-surface activity look 3.6 times higher than it was.
- **New:** page views record which page was requested, so "read as HTML" and "pulled as Markdown" are directly comparable for the same article.
- **Privacy:** page views from user-agents that are not recognized crawlers store the caller's network rather than its full address — 203.0.113.4 becomes 203.0.113.0, and IPv6 keeps its first four groups. Recognized crawlers keep their full address, which is what identity verification needs. The five-minute throttle still works off the real address, which never reaches the database.
- The recorded page is always resolved from the request, never taken from the URL as typed: a search is stored as "(search)" and never the search term, a query string is discarded, and a 404 writes no page-view entry because the 404 surfaces already record it.
- **Before switching this on for a busy site, set a retention limit on the Agent Log screen.** It records one entry per visitor, per page, per five minutes, and the default keeps everything.

## 1.24.4 — 2026-09-03

- **Fix: No DNS entries are retried automatically, so the re-check button stops asking.** *No DNS* was documented as the retryable verdict, but nothing actually retried it — the only way to reopen one was the button, which meant an address with no reverse record left a "Re-check 1" button on screen permanently, doing nothing each time it was pressed. The ordinary verification pass now picks up any *No DNS* entry older than a day, so a resolver problem repairs itself quietly and a genuinely unresolvable address stops asking for attention.
- **Change:** the re-check button is now only about entries that became answerable because an update taught the plugin a new operator — the one case where a person is actually needed, since the plugin cannot detect that about itself. When there is nothing of the kind, the button is not shown at all.
- `Verified`, `Spoofed` and `Unverifiable` verdicts remain untouchable by an automatic pass; only a never-checked entry or a day-old *No DNS* one can be written.

## 1.24.3 — 2026-09-03

- **Fix: the re-check button no longer offers work it cannot do.** It counted every undecided entry, but most of them are *Unverifiable* because nobody publishes a way to confirm that crawler at all — re-checking those produces the same answer every time. The button now counts only entries whose verdict could actually come out differently: anything that failed to resolve, and anything whose operator this plugin has since learned. On a log full of uncheckable crawlers the button correctly disappears.
- **New:** the panel names the crawlers it cannot check and says why, so a count that never moves reads as an answer rather than as something stuck.
- **Fix:** the re-check result now reports what actually changed. It said how many entries it had reopened, which looked like progress even when every one reached the same verdict; it now says either how many verdicts changed or that none did.

## 1.24.2 — 2026-09-03

- **New: a "Re-check undecided" button on the Agent Log screen.** A verdict of *Unverifiable* or *No DNS* records that the plugin had no way to check an identity — not that the caller was suspicious — so those entries become answerable the moment an update teaches it a new operator. That happened immediately: 1.24.1 taught it DuckAssistBot, and the entries already in the log kept saying *No DNS*. This button reopens them and judges them again. *Verified* and *Spoofed* entries are deliberately left alone, so a re-check can never overwrite a conclusion already reached.
- **Fix:** re-checking also clears the cached verdict for the addresses involved. Without that, an *Unverifiable* result cached against an address for a week would have been handed straight back and the re-check would have appeared to do nothing.

## 1.24.1 — 2026-09-03

- **Fix: DuckAssistBot is verified instead of unresolvable.** 1.24.0 checked it by reverse DNS, and live data showed why that was wrong: all 13 of its requests came from Azure addresses with no reverse record at all, so every one was recorded as "no DNS" rather than confirmed. DuckDuckGo publishes an IP range file instead, which covers all 13 — those requests now read as verified. The `duckduckgo.com` hostname suffix has been removed, so a DuckAssistBot claim from outside the published range is now identified as forged rather than left undecided, and costs no DNS lookup either way.
- **Dev:** the bundled range data gains a fourth operator group (DuckDuckGo, 486 prefixes, captured 2026-09-01). Existing verdicts are not rewritten in place — entries keep the verdict they were given, and re-checking is a matter of clearing the log or waiting for new traffic.

## 1.24.0 — 2026-09-03

- **New: the agent log verifies who callers actually are.** The `agent` column has always been a self-declared user-agent string, and on a real site it is routinely forged — three addresses in one nine-day sample each rotated through five or more AI-crawler identities, and a readiness scanner accounted for most traffic attributed to GPTBot. Each entry now carries a verdict: `verified`, `failed` (the identity was forged), `unverifiable` (no published way to check that operator — not an accusation), `unclaimed` (no crawler was named), or `nodns`.
- **New: two verification methods, chosen per operator.** Anthropic, OpenAI and Perplexity publish no reverse-DNS records for their crawlers, only IP range files, so those are checked against ranges bundled with the plugin. Google, Apple, Amazon, Microsoft and DuckDuckGo are checked by forward-confirmed reverse DNS — the address reverses to a hostname under a domain that operator owns, and that hostname resolves back to the same address. A user-agent is trivial to forge; neither of these is.
- **New: markdown surfaces record which page was fetched.** `.md` URLs, content negotiation and `SKILL.md` now store the permalink path of the post served, so `by_detail` distinguishes a crawler sweeping the whole corpus from one that wanted a specific article. Every alias for a post — the `.md` suffix, the negotiated canonical URL, a trailing slash — records the same value, so they aggregate together instead of splitting.
- **New:** an *Identity* column with badges and a verdict filter on the Agent Log screen, a "Verify now" button for clearing a backlog, `verified` and `verified_at` columns appended to the CSV export, a forged-count headline on the dashboard widget, and a `verification` block, `verified` input filter and per-agent verdict counts on the `get-agent-log` ability.
- **Fix:** a request for a `.md` URL that does not exist was not recorded at all. It took an earlier exit than the other two 404 paths, so the 404 an agent is most likely to produce against this plugin was the one the log could not show. It is now recorded with its path.
- **Fix:** stored paths no longer flatten non-ASCII characters. Accented and non-Latin slugs were reduced to the same value, which could merge two different posts into one `by_detail` row. Control characters are still stripped, which was the actual reason for the original filter.
- **Dev:** log schema bumped to version 3. The two new columns are added by `dbDelta` on the next page load after updating; existing entries are kept and start unverified. Verification never runs while a page is being served to a visitor — it runs in a small bounded batch when an administrator opens the Agent Log screen or calls the ability, and in a larger batch from the button. No cron, no third-party requests.
- **Note:** because the markdown surfaces now record a path, a crawler sweeping forty markdown files writes forty entries where it previously wrote one. That is the point of the change, but the log grows faster than before, so the retention limit is worth a look on content-heavy sites.

## 1.23.0 — 2026-08-31

- **New:** The agent log now records *what* was asked for, not just which surface. A new detail column carries the requested path on a 404 and the invoked method on an MCP call. Shown on the Agent Log screen, included in the CSV export, and returned by the `get-agent-log` ability both per-entry and as a new `by_detail` aggregate.
- **New:** **The MCP endpoint is logged.** Every JSON-RPC message is recorded with its method — `initialize`, `tools/list`, `tools/call: <tool name>` — along with declined GET stream requests, unparseable bodies and rate-limited callers. Previously only the `mcp.json` and `server-card.json` discovery documents were logged, so there was no way to tell whether a client that found the MCP server ever actually called it.
- **New:** **404s record the path.** A count of agent 404s said only that agents were asking for something absent; the path shows a crawler guessing at a URL pattern the site could support, which was previously invisible.
- **Dev:** Log schema bumped to version 2. The new column is added by `dbDelta` on the next page load after updating — existing entries are kept and simply carry an empty detail.

## 1.22.3 — 2026-08-31

- Fix: Removed an unused dependency. `composer.json` required `yahnis-elsts/plugin-update-checker`, which the plugin never loaded and which was not present in `vendor/` — a leftover from an abandoned self-update experiment. Nothing in the shipped code referenced it.
- Fix: The bundled Composer metadata identified the plugin by a stale package name inherited from the project it was originally derived from. Regenerated, so `vendor/composer/installed.php` now names this plugin.
- Dev: Added `composer.lock`, so the bundled `vendor/` tree is reproducible. `league/html-to-markdown` stays at 5.1.1 — the Markdown converter is byte-for-byte unchanged.

## 1.22.2 — 2026-08-30

- Added a written justification to a `phpcs:ignore` in `uninstall.php`. No behaviour change.

## 1.22.1 — 2026-08-29

WordPress.org Plugin Check compliance. No behaviour changes — every output is byte-identical to 1.22.0.

- Removed the `Domain Path` header and the `load_plugin_textdomain()` call, which both pointed at an empty directory that has never shipped. WordPress has loaded plugin translations automatically since 4.6.
- Added a `function_exists()` guard around `wp_register_ability_category()`.
- Replaced two heredoc blocks with string arrays; Plugin Check disallows heredoc syntax.
- Added a `composer.json` describing the two bundled vendor packages.
- `readme.txt` now keeps only recent releases and points here for the rest — WordPress.org truncates that section at 5,000 characters.
- `Tested up to: 7.1`.

## 1.22.0 — 2026-08-29

- Scoped llms.txt indexes are now advertised properly. Each page points at the most specific index covering it — a page under `/media/` advertises `/media/llms.txt`, not the site root index.
- The `describedby` link is now sent on Markdown responses too (`.md` URLs, Markdown 404s, negotiated pages), which previously advertised no index at all.
- The footer llms.txt link and 404 recovery both follow the same scoping and name the section they cover.
- The `mmsar_llms_txt_link_text` filter now also receives the resolved URL and covering section. Existing filters are unaffected.

## 1.21.3 — 2026-08-28

- Code formatting and coding-standards cleanup across `includes/`. No functional change.

## 1.21.2 — 2026-08-27

- `get_site_overview` now lists `/auth.md`.
- Fixed: the overview advertised `/openapi.json` even on sites where the plugin has stood down from serving it.
- Fixed: a stray blank line at the end of the overview output.

## 1.21.1 — 2026-08-27

- Fixed: the Agentic Resource Discovery catalog did not match its own specification — the entry array was misnamed and `type` carried a category word instead of a media type, so validators saw an empty catalog. Entries now also carry `capabilities`, `representativeQueries` and a `trustManifest`.
- The catalog is served at `/.well-known/ard.json` as well as `/.well-known/ai-catalog.json`.
- Added a Content-Security-Policy inside the MCP Apps UI template.
- A GET to the MCP endpoint now returns rate-limit headers alongside its 405.

## 1.21.0 — 2026-08-27

- **"When to use this" section in llms.txt** — helps an agent decide whether the site is worth fetching at all. Editable on the settings page.
- **`/auth.md`** — documents how to authenticate with the site. For most sites the honest answer is "you don't", which is worth publishing rather than omitting.
- **`/.well-known/ai-catalog.json`** (Agentic Resource Discovery) — a typed, machine-readable resource catalog for directories.
- **`/.well-known/mcp/server-card.json`** — full tool detail so a directory can preview the MCP server without connecting.
- **`?mode=agent`** on any page, for clients that can't set an `Accept` header.
- **Per-section llms.txt** — `/press/llms.txt` indexes exactly what lives under `/press/`.
- **NLWeb `/ask` with SSE streaming**, plus a Schema Map and a `Schemamap:` robots.txt directive. Off by default.
- **Rate-limit headers on the MCP endpoint**, in both the individual and structured formats.
- **Optional MCP Apps support** — an experimental `ui://` resource rendering search results as cards. Off by default and labelled experimental: no MCP Apps host was available to verify it against.
- A 404 on an API-shaped path (`/api`, `/api/v1`, `/v1`) returns JSON even when the client didn't ask for it.
- `get_site_overview` takes an optional `sections` argument.
- Fixed: `/auth.md` was being swallowed by the `.md` catch-all rule.
- Fixed: per-section llms.txt rules were never registered, because custom post types register after plugins.
- Fixed: scoped llms.txt URLs were being redirected to a trailing-slash variant.

## 1.20.1 — 2026-08-27

- A 404 answers in JSON when the request asks for JSON, using the same `code` / `message` / `data.status` shape as the REST API. A browser can never trigger this.
- The MCP manifest carries the site icon.
- MCP tool input schemas are closed (`additionalProperties: false`).
- The OpenAPI document references its `Error` schema everywhere that shape is genuinely returned.

## 1.20.0 — 2026-08-27

- **An OpenAPI specification at `/openapi.json`**, generated from the site's actual routes and enabled features — nothing is documented that the site doesn't answer. Stands down if a real `openapi.json` already exists in the site root.
- **A read-only MCP server at `/wp-json/mmsar/v1/mcp`, off by default.** Read-only, published content only, rate-limited per IP. Discovery manifest at `/.well-known/mcp.json`.
- **Agent-recoverable 404s** — every 404 now carries `Link` headers and `<link>` elements pointing at the sitemap, llms.txt, the OpenAPI document and the endpoint catalog. Nothing changes for browsers.
- llms.txt opens with a "For agents" section naming the machine-readable endpoints the site publishes.
- A missing `.md` URL returns a recovery list and distinguishes its cases.

## 1.19.0 — 2026-08-26

- **CSV export on the Agent Log screen** — the whole log, streamed in batches. Spreadsheet formula injection is neutralised on export.
- **A `get-agent-log` ability** returning aggregates by agent, surface and day, plus one page of entries. Administrators only. `summary_only` omits the entries and never handles IP addresses.

## 1.18.1 — 2026-08-23

- Fixed: the content-negotiation self-check could report the feature working while it was switched off. Some CDNs convert pages to Markdown at the edge, and the check credited that to the plugin. It now compares the returned body against the Markdown the plugin would actually serve.
- Added a `foreign` result: Markdown came back, browsers correctly got HTML, but the Markdown isn't this plugin's. Reported as a warning.
- The content negotiation section links back to its toggle in the Features list.

## 1.18.0 — 2026-08-23

- **Markdown content negotiation, reinstated off by default.** A request for an ordinary page URL is answered with that page's Markdown when its `Accept` header prefers Markdown. Parsing is deliberately strict so a person can never be served a Markdown file. Singular posts and pages only.
- **A self-check for it** at Settings > Agent-Ready. Requests one of the site's own pages twice — once as an agent, once as a browser — and reports what came back, plus the `Cache-Control` and `Vary` that actually arrived. Runs automatically when the feature is switched on.
- The check switches the feature back off if a browser-style request is answered with Markdown, and says so at the top of the screen.
- Settings copy now describes what the plugin attempts rather than an outcome it can't guarantee behind a CDN.
- Fixed: a stored setting left behind by 1.13.x no longer silently re-enables the feature on update.

## 1.17.1 — 2026-08-23

- Spelling normalised to US English across settings copy, `readme.txt`, `README.md` and code comments. No functional change.

## 1.17.0 — 2026-08-23

- A **Recent Agent Requests** dashboard widget listing the 20 most recent entries, with a link to the full log.

## 1.16.1 — 2026-08-23

- Fixed: the one-time import of pre-1.16.0 log entries could run twice under concurrent requests, duplicating every migrated row. Sites already showing duplicates can clear the log once.

## 1.16.0 — 2026-08-23

- The agent request log has its own screen at **Settings > Agent Log** — paginated, with a Clear log button and a configurable retention limit (default unlimited).
- Entries are stored in a dedicated table rather than a serialised option, so the log can grow without rewriting the whole history on every request. Existing entries are migrated on upgrade.
- The plugin now adds one database table, only when the agent log is switched on, and drops it on uninstall.
- Minimum WordPress raised from 6.0 to 6.2.

## 1.15.1 — 2026-08-21

- Fixed: "Visit plugin site" appeared twice on the Plugins screen. WordPress core already adds that link.

## 1.15.0 — 2026-08-19

- **Removed: Markdown by content negotiation** (added in 1.13.0). Serving a different representation from the canonical URL requires the cache layer to key on `Accept`; the CDN tested did not, so a cached Markdown response was served to the next browser and a visitor received a file download instead of the page. Neither that nor the `Cache-Control` rewriting is under a plugin's control. Reinstated with a self-check in 1.18.0.
- Fixed: the agent request log keeps its own record rather than depending on the Activity Log plugin, whose API proved unreachable on front-end requests on one host — exactly the requests agents make.
- Database errors from the Activity Log mirror are suppressed so they can never print into a response.
- Corrected the footer llms.txt link's description, which overstated what fetch tools can see.

## 1.14.0 — 2026-08-19

- Optional visible link to `llms.txt` in the site footer, off by default. Fetch tools receive the response body and discard headers and `<link>` tags, so a visible anchor is the one channel that reliably survives. Text filterable via `mmsar_llms_txt_link_text`.

## 1.13.1 — 2026-08-19

- Fixed: Markdown served by content negotiation is marked `Cache-Control: private, no-store`, after a CDN cached a Markdown response and served it to a human visitor. Negotiation now works on cache misses and is inert on hits, which fails safely.

## 1.13.0 — 2026-08-19

- **Markdown by content negotiation** (off by default) — the canonical URL returns Markdown when the request's `Accept` header prefers it. Parsing is deliberately strict.
- **Agent request log** (off by default) — records which agents fetch the plugin's files and what they asked for, via the Activity Log plugin. Optionally also records page views from recognised AI crawlers. Throttled to one entry per agent, file and IP per five minutes.

## 1.12.1 — 2026-08-19

- Fixed: directives in **Additional Rules** are appended at the very end of the filter chain, so nothing running later can rewrite or remove them. Yoast's `remove_default_robots()` was silently stripping them from the served file while the settings preview continued to show them.
- Extra rules are still honoured on `blog_public = 0` sites.

## 1.12.0 — 2026-08-13

- `robots.txt` carries an `Llms-txt:` directive pointing at the site's `/llms.txt`. No ratified directive exists for this, but RFC 9309 parsers skip unrecognised directives, so it can't affect crawling.
- A `Link: <…/llms.txt>; rel="describedby"` header on every front-end response.
- Feature toggles now flush rewrite rules however the option is written — previously only saves through the settings page did.
- The pending-flush flag lives for a day instead of a minute.

## 1.11.0 — 2026-08-12

- Fixed: an endpoint published in api-catalog, llms.txt and the Agent Skills index is no longer contradicted by a `Disallow` rule in the same site's `robots.txt`. The plugin adds an `Allow:` line for the specific path, inside the group that blocks it. Prompted by Yoast's default `Disallow: /wp-json/`.
- Nothing is emitted for an endpoint that no rule blocks, one on another host, or the site root.

## 1.10.1 — 2026-08-12

- Fixed: the plugin's documents send their own `Cache-Control` header instead of inheriting a host default, after a CDN pinned a week-old copy of `/.well-known/api-catalog`. Adjustable via the `mmsar_document_max_age` filter.

## 1.10.0 — 2026-08-12

- Endpoints can be added and managed from Settings > Agent-Ready, with no code.
- Each saved endpoint reports where it is actually published, and says why when it isn't.
- Three abilities for the WordPress Abilities API (WP 6.9+): `list-endpoints`, `set-endpoint`, `delete-endpoint`.
- Endpoints registered in code appear under a read-only "Added by Plugins" heading.
- Security: URLs are validated, not merely escaped, before publication.

## 1.9.0 — 2026-08-12

- Other plugins and themes can add their own endpoints to the documents this plugin publishes, via `mmsar_register_endpoint()` or the `mmsar_registered_endpoints` filter. One description is published to api-catalog, llms.txt and the Agent Skills index together.
- Registered endpoints appear read-only on the settings page, showing which documents each is published in.
- Three whole-document filters: `mmsar_api_catalog_linkset`, `mmsar_llms_txt_content`, `mmsar_agent_skills_index`.
- Registrations are validated and dropped if they can't be published safely. With nothing registered, all documents are byte-for-byte what they were before.

## 1.8.2 — 2026-08-05

- Security hardening: the request URI used for canonical-redirect checks is sanitised and parsed properly; admin output is explicitly escaped. No behaviour change.

## 1.8.1 — 2026-07-22

- Packaging: added a `.gitattributes` with `export-ignore` rules so the archives GitHub generates contain only the plugin's runtime files. Previously they also carried `.github/`, `README.md`, `CHANGELOG.md` and `.gitignore`.

## 1.8.0 — 2026-07-21

- The settings page's separate "Quick Links" list is folded into the Features toggle list. Each feature serving a fixed URL shows a "View" link under its toggle, and only when enabled.
- Features with their own settings section show a "Configure below ↓" link beside the toggle.

## 1.7.1 — 2026-07-21

Security and hardening pass following an external code review.

- Fixed: password-protected posts could leak through `/llms-full.txt` and `/llms.txt` if the password was added after the Markdown was cached.
- Fixed: the security.txt Contact field trusted any URI scheme, allowing an unsafe scheme to be published.
- Fixed: the Content Signals sanitiser fell back to `yes` for every signal including `ai_train`, contradicting its registered default of `no`.
- Fixed: Markdown serving now explicitly requires a published post status.
- The Agent Skills SKILL.md and index document only the endpoints actually enabled.
- `/robots.txt` no longer adds AI-crawler `Allow:` rules when the site is set to discourage search engines.
- api-catalog advertises llms.txt and llms-full.txt as `text/plain`, matching what they actually send.

## 1.7.0 — 2026-07-20

- **Every output can be switched off individually** under Settings > Agent-Ready — Markdown URLs, llms.txt, llms-full.txt, robots.txt rules, security.txt, api-catalog and Agent Skills discovery. A disabled feature registers nothing at all. Existing installs are unaffected: a missing setting means "on".
- `Link` headers and the api-catalog list only enabled endpoints, so neither can advertise a switched-off one.
- Switching off robots.txt handling disables both the filter and the rewrite rule.
- security.txt gains a dedicated Security Contact field accepting a URL, a bare path or an email address, falling back to the site admin email.
- The `get-settings` ability reports the feature states.
- Fixed: the `Sitemap:` directive and the api-catalog sitemap entry hardcoded Yoast's filename, so sites using core sitemaps, All in One SEO or SEOPress advertised a URL that 404s.
- Fixed: the "don't add a Sitemap line if one exists" guard ran before Yoast wrote its own, leaving two directives in the served file.

## 1.6.1 — 2026-07-15

- Fixed: 1.6.0's Yoast schema injection never fired, because the filters were registered behind a check that ran before Yoast had loaded. They are now registered unconditionally.

## 1.6.0 — 2026-07-14

- JSON-LD structured data merges into Yoast SEO's own schema instead of adding a separate block, injecting just the `encoding` pointer to the Markdown alternate.
- Falls back to the standalone block when Yoast isn't active or doesn't produce a piece for the page.
- The admin conflict notice no longer warns about Yoast, since there is nothing left to conflict with.

## 1.5.0 — 2026-07-14

- Optional JSON-LD structured data (off by default) — a minimal `Article` or `WebPage` block with an `encoding` field pointing at the `.md` URL. Deliberately minimal so it can't collide with an SEO plugin's own graph.

## 1.4.3 — 2026-07-06

- Content Signals — a `Content-Signal:` directive built from three yes/no settings, emitted under each of the plugin's AI-crawler groups in robots.txt. Defaults to `search=yes, ai-input=yes, ai-train=no`.

## 1.4.2 — 2026-07-06

- HTTP `Link` response headers (RFC 8288) on every front-end response, plus a third on singular posts and pages mirroring the Markdown alternate tag.

## 1.4.1 — 2026-07-06

- Fixed: the `.md` catch-all rewrite rule matched the Agent Skills `SKILL.md` path and made it 404.

## 1.4.0 — 2026-07-06

- `/.well-known/api-catalog` (RFC 9727) — a Linkset document indexing llms.txt, llms-full.txt, security.txt, the Agent Skills index, sitemap and feed.
- Agent Skills discovery — `/.well-known/agent-skills/index.json` plus a bundled `fetch-content-as-markdown` skill.
- Version bumps trigger an automatic rewrite-rule flush, so new rules take effect without resaving Permalinks.

## 1.3.3 — 2026-06-18

- robots.txt "Current Content" read-only preview in the settings page.

## 1.3.2 — 2026-06-18

- robots.txt settings section with an "Additional Rules" textarea for custom directives.

## 1.3.1 — 2026-06-15

- Fixed: removed `X-Robots-Tag: noindex` from `/llms.txt` and `/llms-full.txt` — these files are meant to be found.
- Fixed: added a rewrite rule routing `robots.txt` through WordPress, so the filter fires even when a physical file exists.
- Admin notice when a static `robots.txt` is detected in the webroot.

## 1.3.0 — 2026-06-15

Plugin renamed: LLM Markdown → Make My Site Agent-Ready. Prefixes updated `LLMMD_` → `MMSAR_`; option keys kept for data continuity.

- `/llms-full.txt` — full site content concatenated as Markdown, cached with a 24h TTL.
- `/.well-known/security.txt` per RFC 9116, configurable, falling back to the admin email.
- AI crawler rules in `robots.txt` for GPTBot, ClaudeBot, Anthropic-AI, GoogleOther, PerplexityBot and FacebookBot, plus a `Sitemap:` directive.
- Fixed: trailing-slash redirect on plugin-owned paths.
- `regenerate-files` is always registered and marked `destructive: true`; the "Enable write abilities" checkbox is removed.

## 1.2.2 — 2026-06-01

- Fixed: PHP 8 compatibility in abilities execute callbacks.

## 1.2.1 — 2026-06-01

- Fixed: `meta.mcp.public` key in abilities registration.

## 1.2.0 — 2026-06-01

- WordPress Abilities API integration (`get-settings`, `regenerate-files`).

## 1.1.2 — 2026-05-24

- Fixed: YAML frontmatter `url` and `markdown_url` fields are quoted for spec compliance.
- Fixed: Markdown link titles in llms.txt escape `]` characters.
- Added the `llmmd_bulk_generate_limit` filter for large-site memory control.

## 1.1.1 — 2026-05-20

- Replaced the "View details" plugin row link with "Visit plugin site".

## 1.1.0 — 2026-05-20

- Security: CSS selectors are sanitised to prevent XPath injection.
- Security: `X-Content-Type-Options: nosniff` on `.md` responses.
- Security: `$wpdb->prepare()` in `uninstall.php`.
- Fixed: YAML escape order.

## 1.0.5 — 2026-05-20

- HTML entities decoded in llms.txt.
- Fixed: homepage URL in llms.txt.

## 1.0.4 — 2026-05-20

- HTML entities decoded in YAML frontmatter.
- Fixed: front page `markdown_url`.

## 1.0.3 — 2026-05-20

- Fixed: front page `/index.md`.
- Added an alternate link tag to the homepage.

## 1.0.2 — 2026-05-20

- Fixed: front page `/index.md` returning 404 (partial).

## 1.0.1 — 2026-05-20

- Post excerpts added to llms.txt entries.

## 1.0.0 — 2026-05-20

Initial release.

- `.md` URL suffix serves a Markdown version of any post or page.
- YAML frontmatter with title, date, author, URL, excerpt, categories and tags.
- Markdown pre-generated on save and stored in post meta.
- `/llms.txt` site index listing available Markdown URLs by category.
- `<link rel="alternate" type="text/markdown">` in page headers.
- Settings page for post type selection and content root CSS selector.
- Clean uninstall removes all plugin data.
