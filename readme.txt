=== Make My Site Agent-Ready ===
Contributors: illuminea
Tags: markdown, llm, ai, llms-txt, agents
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.80.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Makes your WordPress site agent-ready: markdown URLs, llms.txt, MCP and WebMCP, OKF bundle, OpenAPI, api-catalog, Agent Skills, and AI crawler rules.

== Description ==

Make My Site Agent-Ready makes your WordPress content accessible to AI language models and AI agents. Every post and page gets a markdown endpoint automatically, a site index and a typed Open Knowledge Format bundle are generated for discovery, and the full site content is available in one request for LLMs that want it.

Every feature below can be switched off individually under Settings > Agent-Ready, so the plugin stays out of the way of anything you already manage elsewhere. Most default on; a handful default off, each for its own stated reason (see Features below and the settings page itself).

**Features:**

* **Individual feature toggles** — Turn off any output the plugin publishes. A disabled feature registers nothing at all — no rewrite rule, no filter, no header — so the site behaves as if that part of the plugin did not exist.
* **`.md` URLs** — Append `.md` to any post or page URL to get a clean markdown version, opening with the title as a heading. Each Markdown response, and llms.txt and llms-full.txt, carries an `X-Markdown-Tokens` header with a rough size in tokens, so an agent can judge a document before downloading it
* **Markdown from the normal page URL** — Optional (off by default). Answers a request for an ordinary page with its markdown when the request's `Accept` header names markdown at least as highly as HTML, which is how AI clients ask. Browsers never name markdown, so they always get the page. The answer names its `.md` address in a `Content-Location` header. Comes with a self-check that requests one of your own pages as an agent and then as a browser, reports which version came back and what cache headers survived, and switches the feature off by itself if a browser-style request is ever answered with markdown. Leave it off if your site is behind a CDN that ignores `Vary: Accept` — Cloudflare does
* **`?mode=agent`** — Appended to any URL, returns that page as Markdown; on the homepage, a summary of every machine-readable surface the site has
* **llms.txt** — Auto-generated site index at `/llms.txt` listing all available markdown content, per version 2.1 of the llms.txt proposal (scoped indexes per section, discoverable by link relation, with a short "When to use this" guide at the top and every listed entry starting with a link). Kept under 30,000 characters: on a large site, the biggest sections that have their own index are shortened to a link to it
* **llms-full.txt** — Full site content in one file at `/llms-full.txt` for LLMs that want everything
* **OKF bundle** — Serves `/okf/`, the same content as an Open Knowledge Format v0.2 tree: a root index, one index per post type, and one typed Markdown "concept" file per post/page (front matter: type, title, description, resource, tags, modified), plus a change log at `/okf/log.md`. Reuses the same generated markdown as the `.md` URLs
* **OpenAPI specification** — Serves `/openapi.json`, an OpenAPI 3.1 description of every public endpoint this plugin serves, generated from the site's actual registered routes
* **MCP server** — Optional (off by default). A read-only Model Context Protocol endpoint AI clients can connect to directly, with tools to search the site, list content, read a page as Markdown, get an overview of the site, and find out who runs it and how to reach them. While Agent Skills is on, it also serves a research-site-content skill that Claude and Claude Code load to search, read and cite the site the right way. Search and list can be narrowed to one topic (a category or tag), and the overview lists the topics and who runs the site. Speaks MCP 2026-07-28 as well as the older versions, and tells clients how long to keep its tool list. Publishes an MCP Server Card in the official format and lists it in the AI Catalog. Rate-limited, and reads nothing llms-full.txt doesn't already publish
* **WebMCP** — Optional (off by default, needs the MCP server). Offers the MCP server's read-only tools to an AI agent working inside a visitor's browser, through WebMCP, so it can search the site, list content, read a page (the one it is on, by default), get an overview and find out who runs the site, without reading the page the way a person would. Results come back as text, with structured data beside it where a tool has some and MCP Apps UI is on; a failure comes back as an object with the site's message, the error code, whether trying again could work, and what kind of failure it was. When the agent cancels a call, the request to the site is cancelled too. The tools come from the MCP server and every call is answered by it, so nothing is implemented twice. Adds a small inline script that checks for the browser API and stops at once where it is missing, which today is almost everywhere. Where the browser supports it, the script asks agents to wait until the tools are ready, so an agent that looks straight away doesn't find none. Browser support is an experimental Chrome and Edge trial: paste your site's origin-trial token into the WebMCP settings section to switch it on for ordinary visitors. The token also serves any WebMCP tools your theme or other plugins register. While WebMCP is on, the same tools are listed at `/.well-known/webmcp.json` (and `/.well-known/webmcp`), so a tool or agent can see them before loading a page. No specification defines that file, and it can be switched off on its own
* **auth.md** — Serves `/auth.md`, a plain-language explanation of how an agent gets access to the site — usually "you don't need credentials," stated so an agent doesn't assume otherwise
* **Agentic Resource Discovery catalog** — Serves `/.well-known/ai-catalog.json` (also at `/.well-known/ard.json`), a typed inventory of the site's agentic resources with stable identifiers. Each entry carries two to five example questions it answers, which is what agent search registries index, and an endpoint you add can carry its own
* **security.txt** — Serves `/.well-known/security.txt` (RFC 9116). Enter your security contact as a full URL, a path like `/contact`, or an email address, and the plugin formats it correctly and keeps the expiry date current
* **api-catalog** — Serves `/.well-known/api-catalog` (RFC 9727), a machine-readable index linking llms.txt, llms-full.txt, security.txt, the Agent Skills index, openapi.json, the MCP manifest, webmcp.json, sitemap, and feed, each only while it is served
* **Agent Skills discovery** — Serves `/.well-known/agent-skills/index.json` plus a bundled skill teaching agents how to use this plugin's markdown endpoints, and a site-search skill describing Search for Agents while that is on. With the MCP server on, it also serves a research skill from the MCP server itself
* **Search for Agents** — Optional (off by default). Answers searches at `/.well-known/search` in the shape of Cloudflare's Search for Agents: GET with `q`, or QUERY with a text or JSON body, returning Markdown with one section per page (its URL, title, Markdown address and summary). Every page carries the four `agent:*` meta tags pointing at it, and each Markdown file an `agent:` block in its front matter. It is keyword search over WordPress, not a semantic index, and the tags say so. The searcher's words are shown as code in the results, never as Markdown. If your site is on Cloudflare and you turn on Cloudflare's own version, a self-check notices and the plugin stops printing its tags; you can also choose who answers. Rate-limited, and marked so that no cache keeps the results
* **NLWeb `/ask` endpoint** — Optional (off by default). Answers questions about the site in NLWeb's shape, retrieval only, including NLWeb protocol v0.54 requests, and can stream its results as server-sent events. Every page advertises it the way NLWeb asks, with a `<link rel="nlweb">` tag and a matching `Link` header. Ships with a Schema Map at `/schema-map.xml` in NLWeb's Schema Feeds format, listing your RSS feed, plus a `Schemamap:` robots.txt directive. When Yoast SEO's schema aggregation endpoint is on, robots.txt points to Yoast's map too. Google Search Console reports the `Schemamap:` line as "Syntax not understood", so a checkbox can switch the robots.txt lines off
* **MCP Apps UI** — Experimental, off by default. Lets an MCP client show search and list results as a card list, and "about this site" as a profile card, instead of plain text. A theme can give the cards its own design. When a theme or plugin gives the card a contact endpoint on your site, the profile card also carries a contact form: the AI can fill in a draft, and only the person can send it. By default the form sends straight to that endpoint from the visitor's own connection; an optional second setting sends it through the MCP server instead, the server's only tool that changes anything. Cards get a new address whenever they change, so clients that keep a copy fetch the new one
* **Agent-recoverable 404s** — A 404 adds Link headers and a short Markdown list pointing at the sitemap, llms.txt and endpoint catalog, instead of leaving an agent with nothing but a dead end. Looks identical to visitors
* **Link response headers** — Every front-end response carries `Link` headers (RFC 8288) pointing to whichever of the resources above are switched on; singular posts/pages add one more pointing to their markdown alternate, and one to their JSON-LD when that feature is on — so agents that only read headers, not HTML, can still find these resources. A self-check under Settings > Agent-Ready, also run weekly by Site Health, finds out whether your page cache drops them and gives the lines to add them at server level, scoped to the one site on a multisite network
* **Content Signals** — Declares `Content-Signal: search=..., ai-input=..., ai-train=...` (contentsignals.org) under each AI crawler's group in `robots.txt`, configurable in Settings > Agent-Ready. Defaults to allowing search and live AI retrieval, declining AI training use. While AI training is declined, robots.txt also carries the shared AI training group (`User-agent: __usage_ai-training`, `Disallow: /`) that Microsoft, OpenAI and Anthropic have said they will read, next to a group allowing Google-Extended so your pages can still appear in Gemini's answers. Google can't yet separate training from those answers, so Google still trains
* **TDMRep reservation header** — Sends `tdm-reservation: 1` or `0` on every response, the machine-readable form EU copyright law (DSM Directive Article 4) requires for a text-and-data-mining reservation to count. The value is derived from the AI Train setting above, not a separate choice, so the two can never disagree. An optional Policy URL is sent alongside it when reserving
* **JSON-LD for each page** — Optional (off by default). Serves each page's structured data on its own at the page's address plus `.jsonld` (`/about.jsonld`, `/index.jsonld` for the front page), as `application/ld+json` that any site can fetch, and points to it with a `rel="alternate"` link and header. The graph is the one the page embeds: Yoast SEO's, with the Markdown pointer below when that is on. A JSON-LD block your theme or another plugin prints by itself is not included
* **Structured data (JSON-LD)** — Optional (off by default) pointer to the markdown alternate on each enabled post/page. When Yoast SEO is active and produces schema for the page, the pointer merges directly into Yoast's own `Article`/`WebPage` piece — no duplicate block. Otherwise, a standalone `Article`/`WebPage` JSON-LD block is added instead. Enable in Settings > Agent-Ready.
* **AI crawler rules** — Gives each named AI crawler its own group in `robots.txt` — GPTBot, ClaudeBot, Anthropic-AI, GoogleOther, PerplexityBot, FacebookBot, Amazonbot, CCBot and LinkupBot — with an explicit `Allow: /` and the site's Content-Signal line, so a training crawler is told what the content may be used for instead of falling through to general rules that may say nothing about it
* **Decline AI training crawlers** — Optional (off by default). Content Signals ask crawlers not to train on your content; this makes it a robots.txt rule. GPTBot, ClaudeBot, CCBot, Amazonbot, Applebot-Extended, meta-externalagent, Bytespider and other crawlers that collect for model training get `Disallow: /`, and nothing this plugin adds reopens any part of the site to them. Search and assistant crawlers stay allowed, so you remain visible in AI search and answers. The Agent Log's Summary shows whether they comply
* **llms.txt discovery in robots.txt** — Adds an `Llms-txt:` directive pointing at your `/llms.txt`, so agents that fetch `robots.txt` first are told where the index is. Skipped if llms.txt is switched off, or if `robots.txt` already mentions it
* **Endpoints stay reachable** — If `robots.txt` disallows a path one of your published endpoints lives on (several SEO plugins disallow `/wp-json/` by default), an `Allow:` line for that individual endpoint is added above the rule blocking it. The endpoint stays reachable to agents that found it in your api-catalog, llms.txt or Agent Skills index; the rest of the REST API stays disallowed
* **Deprecation/Sunset headers** — For surfaces you schedule for retirement (via a filter), responses carry `Deprecation` and `Sunset` headers so an agent is told a URL is going away before it does. Empty, and inactive, until you fill in a schedule
* **Agent request log** — Optional (off by default). Records which agents fetch the surfaces above, robots.txt and your RSS and Atom feeds, and optionally page views, on its own screen at Settings > Agent Log, with filters, a Journeys view, CSV export, a dashboard widget and a read-only ability. Each entry's claimed crawler identity is checked against the operator's published IP ranges or forward-confirmed reverse DNS, a user-run client such as Claude Code is labelled as one instead of being called a forgery, and every recognised bot carries a category — AI training, AI search, AI assistant, search engine, SEO tool, monitoring, scanner or other — so AI traffic can be read apart from search and SEO traffic. An MCP call records which tool was used and what it asked for (a content type, a topic, the page it read), each stored only once it matches something on your site; the words agents search for are stored only if you switch that on. robots.txt and feeds are counted under surfaces of their own, never as page views or agent documents, so the comparison between the two stays honest. So are MCP and WebMCP calls, so the tools being used can be read apart from the files being fetched. Browser-shaped traffic, which looks like a person whether or not an agent is driving the browser, carries three signals: a Web Bot Auth signature and the operator it claims, a published cloud-provider network, and whether the request followed a link on the site. With "Check Web Bot Auth signatures" on (off by default), a signature from a known operator is checked against that operator's published key, and a valid one proves which crawler sent the request; a signature that doesn't check out is never counted as spoofing. An Agent Name Service proof is recorded as the `ans://` name it claims, never verified. Requests that need no lookup get their verdict the moment they are logged, and the rest are checked once an hour in the background, never while a page is being served. The cloud-network signal also covers scripts and other HTTP clients, telling a hosted service from one run on someone's own connection. A visit from before an operator published its address list is marked as one that can't be checked, never as a forgery. A bot the log doesn't recognise yet is stored with its own name first when that name comes at the end of a browser-style user-agent, so it isn't cut off. An optional setting keeps every entry's full address and full user-agent for six months, so a misread visit can still be corrected.
* **Agent Log Summary** — A Summary tab on the Agent Log shows the last 30 days in numbers (bot requests, share verified, Spoofed, visitors sent by AI, each against the 30 days before), a chart splitting each day's traffic into people, identified agents, other known bots, and unidentified or spoofed requests, a chart of what identified agents fetched (agent files, robots.txt, ordinary pages, not found), the busiest bots and what they're built for. Below that it says what the traffic means, organised as three questions: Am I being read? (who reads your Markdown, edited pages AI search hasn't re-read, and whether agents in the browser used your WebMCP tools), Am I being cited? (the pages AI assistants fetch to answer people, and the visitors they send), and What's broken or being ignored? (training crawlers reading despite your "no training", and standards agents looked for and didn't find). Each finding says what it means or what to do, links to the log rows behind it, and stays quiet when there is nothing worth saying. Forged crawler identities are never counted. Also on the dashboard widget and as a read-only ability for agents
* **Agent activity per page** — A Pages tab on the Agent Log answers "which agents read this page?". Enter a path, address or title, or use the "Agent activity" link under any post or page, and see the visits per day, every bot that came, what it's for, whether it read the HTML, Markdown, JSON-LD or came through the MCP server, and the people AI assistants sent there. It opens on the pages AI agents visit most
* **YAML frontmatter** — Title, date, modified date, author, URL, markdown URL, content type, excerpt, meta description (from Yoast SEO, when it has one), categories, and tags, plus an `agent:` block pointing at Search for Agents while that is on. The excerpt and the description can each be switched off. A theme or plugin can add fields of its own with the `mmsar_frontmatter` filter
* **Pre-generated** — Markdown is generated when posts are saved, and when a post's custom field changes on its own (from code, an AI agent or the REST API), so `.md` requests are instant. When a setting changes what goes into it, a notice on every admin screen says the files need regenerating, with a Regenerate now button, until you do
* **Discoverable** — Adds `<link rel="alternate" type="text/markdown">` to page headers
* **Noindex respected** — A page your SEO plugin marks noindex is left out of llms.txt, llms-full.txt, the OKF indexes, MCP search and list, and NLWeb. Its own `.md` URL keeps working, like the page itself. Read from Yoast SEO and Rank Math; other plugins can answer through the `mmsar_post_is_noindex` filter. On by default, and can be switched off
* **IndexNow** — Optional (off by default). Tells Bing, Yandex, Seznam, Naver and the other IndexNow engines when a page is published, changed or removed, so they recrawl it sooner. Bing's index is what ChatGPT search and Copilot answer from. Google does not take part. Skipped automatically when another plugin already submits. One of two features that contact an outside service; see External services below
* **Visitors sent by AI assistants** — Optional (off by default, needs the agent request log). Counts people who arrive from ChatGPT, Perplexity, Claude, Gemini, Copilot and other assistants, and which pages they land on, on the Agent Log screen. Keeps a daily count per assistant and page, nothing about the visitor. Adds a small script to your pages, because cached pages never reach WordPress; it sends one request only when the visitor came from an assistant
* **Lightweight** — One scheduled job, and only while the agent request log is on: an hourly check of the log's crawler identities. Nothing runs in a visitor's browser unless you switch on AI referral counting or WebMCP. The plugin's only database tables are the agent request log's and, once you switch it on, the AI referral counts'

**How it works:**

1. When you save a post, or one of its custom fields changes, the plugin converts it to markdown and stores it in post meta
2. When someone requests `your-post.md`, the pre-generated markdown is served instantly
3. The `/llms.txt` file lists all available markdown URLs organized by category, pointing to a section's own index when listing everything would make it too long
4. The `/llms-full.txt` file concatenates the full content of all posts and pages
5. The OKF bundle at `/okf/` wraps the same markdown in typed front matter, addressable one concept at a time

== External services ==

This plugin contacts outside services in two cases, and only if you switch them on.

**IndexNow (api.indexnow.org).** Off by default. When the IndexNow feature is on, publishing, updating, unpublishing or moving a post or page in one of the content types you selected sends a request to https://api.indexnow.org/indexnow. It contains your site's host name, your IndexNow key, the address of the key file on your site, and the public URLs that changed. Nothing about your visitors or your users is sent. The service passes the URLs to the search engines that take part in IndexNow, including Bing, Yandex, Seznam and Naver. IndexNow terms: https://www.indexnow.org/terms. Microsoft's privacy statement, which covers the shared endpoint: https://privacy.microsoft.com/privacystatement. Participating engines: https://www.indexnow.org/searchengines.json.

**Web Bot Auth key directories.** Off by default. When the agent request log and "Check Web Bot Auth signatures" are both on, the hourly identity check downloads the public key file of each crawler operator whose signed requests are waiting to be checked, from `https://<operator>/.well-known/http-message-signatures-directory`. Only operators on a fixed list built into the plugin are contacted, never an address taken from a request. The request is an ordinary download of a public file: it sends no data about your site, your visitors or your users, and names this plugin, not your site, as the client. Each file is kept for up to a day. Each operator's own terms and privacy policy apply to that download:

* chatgpt.com (OpenAI): [terms](https://openai.com/policies/terms-of-use/), [privacy policy](https://openai.com/policies/privacy-policy/)
* agent.bot.goog (Google): [terms](https://policies.google.com/terms), [privacy policy](https://policies.google.com/privacy)
* assistbot.duckduckgo.com and bot.duckduckgo.com (DuckDuckGo): [terms](https://duckduckgo.com/terms), [privacy policy](https://duckduckgo.com/privacy)
* shapbot.parallel.ai and shap-user.parallel.ai (Parallel): [terms](https://parallel.ai/terms-of-service), [privacy policy](https://parallel.ai/privacy-policy)
* you.com: [terms](https://you.com/terms), [privacy policy](https://you.com/privacy)
* ahrefs.com: [terms](https://ahrefs.com/legal/terms), [privacy policy](https://ahrefs.com/legal/privacy-policy)
* river.ai: [privacy policy](https://river.ai/privacy-policy); no terms published
* iframely.com: [terms](https://iframely.com/terms), [privacy policy](https://iframely.com/privacy)
* apryco.com: [terms](https://apryco.com/terms), [privacy policy](https://apryco.com/privacy)
* api.lyrenth.com (Lyrenth): [terms](https://www.lyrenth.com/terms), [privacy policy](https://www.lyrenth.com/privacy)
* ora.ai: [terms](https://ora.ai/terms), [privacy policy](https://ora.ai/privacy)
* www.mapthenet.org: no terms or privacy policy published; [crawler page](https://www.mapthenet.org/bot)
* domainsbot.com: [terms](https://domainsbot.com/terms-of-use/), [privacy policy](https://domainsbot.com/privacy-policy/)
* crawler.exa.ai and exauser.crawler.exa.ai (Exa): [terms](https://exa.ai/terms), [privacy policy](https://exa.ai/privacy-policy)
* parallaxsearch.com (Parallax): no terms or privacy policy published; [crawler page](https://parallaxsearch.com/bot/)
* agenticweb.wiki: [terms](https://agenticweb.wiki/terms-of-use/), [privacy policy](https://agenticweb.wiki/privacy/)
* crawler.epochal.com (Epochal): [terms](https://epochal.com/legal/terms-of-service), [privacy policy](https://epochal.com/legal/privacy-policy)
* crawler.mirendil.dev (Mirendil Research): no terms or privacy policy published; [crawler page](https://crawler.mirendil.dev/bot)
* cartographer.so (Cartographer): [terms](https://cartographer.so/terms), [privacy policy](https://cartographer.so/privacy)
* my.thirtydash.app (Thirty Dash): [terms](https://thirtydash.app/terms), [privacy policy](https://thirtydash.app/privacy)

Nothing else in this plugin sends data off your site. AI referral counting (off by default) runs a script in your visitors' browsers that reports to your own site only.

== Installation ==

1. Upload the `make-my-site-agent-ready` folder to `/wp-content/plugins/`.
2. Activate from Plugins > Installed Plugins.
3. Configure under Settings > Agent-Ready.
4. Visit `/llms.txt` on your site to verify the index.

== Frequently Asked Questions ==

= A visitor got a markdown file instead of my page. What happened? =

Switch off "Markdown from the normal page URL" under Settings > Agent-Ready. That feature answers a page request with markdown when the request asks for markdown, and it relies on caches honoring the `Vary: Accept` header, which tells them the two versions are not interchangeable. Some CDNs ignore it — Cloudflare among them — and then hand the markdown copy to whoever asks next, including people. The plugin also marks that response uncacheable as a second line of defence, but some hosts rewrite that header before it leaves their network.

This is the only way the plugin can affect what a human visitor sees, which is why the feature ships off and why the check on that settings screen exists. Run it: if a browser-style request comes back as markdown, the check switches the feature off itself. Your `.md` URLs are unaffected and keep working.

= Does this slow down my site? =

No. On a normal page load the plugin adds a few `<link>` tags (and, with Search for Agents on, four `agent:*` meta tags) to the HTML head and `Link` headers to the response, one for each feature you have on, and no script unless you switch on WebMCP or AI referral counting. Markdown is pre-generated on post save, so `.md` requests serve directly from the database with no runtime conversion. When a custom field changes without a save, in wp-admin, through the REST API or from code, that post's Markdown is checked once at the end of the request, about a millisecond on a typical post, and stored only if it changed. Ordinary page views never trigger it.

= What URL format does it use? =

Append `.md` to any post or page URL. For example: `example.com/my-post.md`. The front page is available at `example.com/index.md`.

= What is llms.txt? =

It's an emerging convention that helps AI models discover available content on your site: an index, not a set of rules. Listing a page there doesn't open it to crawlers and leaving one out doesn't protect it; robots.txt and Content Signals do that. The file at `/llms.txt` lists all your markdown-enabled content. If listing everything would take it past 30,000 characters, a common limit in agent-readiness checks, the biggest sections that have their own index (such as `/media/llms.txt`) are shortened to one line linking there, so every page is still one step away. Change the limit with the `mmsar_llms_txt_budget` filter, or return 0 to always list everything.

= What is llms-full.txt? =

A companion to `llms.txt` — it concatenates the full markdown content of all published posts and pages into a single file for LLMs that want the entire site in one request.

= Can I control which post types get markdown? =

Yes. Go to Settings > Agent-Ready and check the post types you want to enable.

= I have a very large site — will activation or "Regenerate all" time out? =

On activation and when you regenerate manually, the plugin converts every published post in one request, which can be slow or hit memory/time limits on sites with thousands of posts. Use the `mmsar_bulk_generate_limit` filter to cap how many posts are processed per run (default `-1` = all):

`add_filter( 'mmsar_bulk_generate_limit', function() { return 500; } );`

Remaining posts are still converted on demand the first time their `.md`, `/llms.txt`, or `/llms-full.txt` is requested, and the result is cached from then on.

= I run a multisite network. Do I press Regenerate All on every site? =

Yes. Each site in a network keeps its own Markdown, llms.txt and llms-full.txt, and Regenerate All only rebuilds the site whose settings page you're on. When a changelog entry asks you to press Regenerate All, go to Settings > Agent-Ready on each site and press it there. On a site you skip, each post still updates the next time it's saved.

= I made something else on my site agent-ready. Can I get it listed in these files? =

Yes, and you don't need to write any code. Go to **Settings > Agent-Ready > Your Endpoints**, fill in the empty row with a name and the URL (a full URL, or a path on your site such as `/wp-json/my-plugin/v1/contact`), tick which documents it should appear in, and save. It's then listed in `/.well-known/api-catalog`, `/llms.txt`, and the Agent Skills index together.

The description field is what an agent reads to decide whether to use your endpoint, so say what it does and mention anything a caller must do first. Each saved endpoint tells you underneath exactly which documents it's currently appearing in — or why it isn't.

An AI agent can do the same through the plugin's abilities in the WordPress Abilities API: `list-endpoints` shows every endpoint, including saved ones that aren't published and why, `set-endpoint` adds or changes one, and `delete-endpoint` removes one. With MS WordPress Abilities 1.17.0 or later on the site, `delete-endpoint` asks you in a form first.

An endpoint that accepts more than GET, such as a form that takes a POST, is also listed in the AI catalog at `/.well-known/ai-catalog.json`. Fill in "Example questions" with two to five things a person might ask an assistant that it answers, one per line, such as "send a message to the site owner". Agent search registries index those questions to find it; without them the entry is listed but can't be found by search.

= Can a plugin register an endpoint in code instead? =

Yes. Plugin and theme authors can register one so it works on any site without the owner filling in a form:

`add_action( 'init', function() {`
`    if ( ! function_exists( 'mmsar_register_endpoint' ) ) { return; }`
`    mmsar_register_endpoint( array(`
`        'title'       => 'Contact form',`
`        'href'        => rest_url( 'my-plugin/v1/contact' ),`
`        'description' => 'Send the site owner a message.',`
`        'type'        => 'application/json',`
`        'methods'     => array( 'POST' ),`
`        'auth'        => 'none',`
`    ) );`
`} );`

Use the `mmsar_registered_endpoints` filter for the same thing without a direct call. Add `'surfaces' => array( 'llms_txt' )` to limit where it appears, `'rel'` to set its api-catalog link relation, and `'queries'` (two to five example questions) for its AI catalog entry. A plugin that charges for an endpoint can pass `'payment'` to mark it as paid (it answers HTTP 402 until paid), with its protocols, price and pricing page; this plugin only describes the payment, it doesn't take it. Endpoints that publish a SKILL.md of their own can pass `'skill_url'` to get their own entry in the Agent Skills index. Code-registered endpoints appear read-only under "Added by Plugins" on the settings page. Full documentation is in the plugin's README on GitHub.

= Where does the frontmatter's description come from? =

From Yoast SEO. When Yoast has a meta description for a post, whether written for that post or produced by a template for its content type, it is written as `description:`, after `excerpt:`. With no description, the key is left out.

Rank Math, All in One SEO and SEOPress are not read yet. To use one of them, or any other source, return the description from the `mmsar_frontmatter_description` filter:

`add_filter( 'mmsar_frontmatter_description', function( $description, $post ) {`
`    return (string) get_post_meta( $post->ID, 'rank_math_description', true );`
`}, 10, 2 );`

Return an empty string to leave the key out. After changing the filter, press **Regenerate All** under Settings > Agent-Ready. A description edited in Yoast updates the markdown when the post is saved.

= Can I leave the excerpt or the description out of the frontmatter? =

Yes. Under Settings > Agent-Ready, in the Markdown Endpoints section, "Summary in Frontmatter" has a checkbox for each. Both are on by default, and a site updating from an earlier version keeps both.

The excerpt is the post's hand-written excerpt, or else its opening words, so it often repeats the start of the text below it. If you write meta descriptions in an SEO plugin, you may want to turn the excerpt off and keep the description. If you don't write them, keep the excerpt on: with neither, a markdown file has no summary line. The settings page warns you if a change would leave you there.

A change applies to existing markdown after you press **Regenerate All** (a notice with a Regenerate now button reminds you), or when each post is next saved.

= Can a theme or plugin add its own fields to the frontmatter? =

Yes, with the `mmsar_frontmatter` filter. Return an array of extra fields and the plugin writes the YAML:

`add_filter( 'mmsar_frontmatter', function( $fields, $post ) {`
`    $fields['reading_time'] = 7;`
`    $fields['series']       = 'Agent-ready WordPress';`
`    $fields['featured']     = true;`
`    $fields['topics']       = array( 'MCP', 'llms.txt' );`
`    return $fields;`
`}, 10, 2 );`

Values can be a string, a number, true/false, or a flat list of strings. Keys must be lowercase letters, digits and underscores, starting with a letter. The plugin's own keys (title, date, modified, author, url, markdown_url, type, excerpt, description, categories, tags, agent) cannot be changed or removed this way: a colliding key is ignored. Anything else that cannot be written safely, such as a nested array, is skipped. Line breaks in values become spaces. Your fields appear after the plugin's own, in the order you return them.

Markdown is generated when a post is saved, or when one of its custom fields changes on its own. After adding or changing the filter itself, press **Regenerate All** under Settings > Agent-Ready to update existing posts.

= What does the agent log store about my visitors? (Privacy) =

Nothing, unless you switch it on. The log is off by default. When it is on, it records requests for the files this plugin publishes for agents, requests for robots.txt and your feeds, and, if you choose, ordinary page views.

For people, this is what it keeps:

* **Page views from browsers and anything else not recognised as a crawler** store the network rather than the full address. 203.0.113.4 becomes 203.0.113.0, and IPv6 keeps its first four groups. The five-minute throttle uses the real address in memory, and that address never reaches the database.
* **A person who follows a link on your site to one of the agent files**, such as the footer's llms.txt link, is stored at network level too: a real browser, following a link from your own pages, unsigned, and from outside every cloud-provider network. Other requests for agent files keep the full address, because those are almost always automated and the exact address is what identifies a scanner.
* **Claude Code and other user-run clients** run on a person's own machine, and are stored at network level on every surface.
* **Feeds and robots.txt** follow the page-view rule: a feed read in a browser or a desktop feed reader is stored at network level. A self-hosted feed reader such as Miniflux is stored at network level too, unless it runs on a cloud-provider network, where it is a server rather than someone's home connection. A hosted reader that names itself, such as Feedly or Inoreader, runs on its operator's servers and keeps its address like any crawler.
* **The page address is kept as requested**, including any query string, so a search on your site is recorded as the visitor typed it.
* **Whether a request came from a link on your site** is kept as yes or no only. The Referer itself is never stored.
* **The user-agent** of anything not recognised as a crawler is kept to 80 characters, with the parts every browser sends identically removed first. A request that announces itself as a bot has its own name moved to the front of those 80 characters. A browser's user-agent is stored exactly as it was before, and no more of it is kept.
* **The cloud-network signal stores nothing.** It is worked out, when the log is read, from the network address the log already holds.
* **Web Bot Auth signatures** are sent by agents, never by people's browsers, so recording that one was present stores nothing about a reader. With signature checks on, a signed request from a listed operator also keeps the exact text that was signed (its address on your site, and the headers the signature covers) until the hourly check, at most two days, and then only the result. The same goes for **Agent Name Service proofs**: only the `ans://` name the agent claims is kept, never the proof itself.

* **MCP calls** record what the agent asked each tool for, but only values that match something on your site: a content type, a topic, the path of the page it read, the address of a card it fetched, and which fields of a contact draft it filled in (never what it wrote). Messages sent from the card's form are never stored by this plugin. Search terms are free text an agent may have copied from a person, so they are not stored unless you tick "Record what agents search for". When you do, anything that looks like an email address or a phone number is replaced first, and each search is kept to 300 characters.

* **WebMCP calls**, if you switch WebMCP on, come from a visitor's own browser, so they are stored with the network rather than the full address, like a page view. They are logged under their own surface and, unlike other browser traffic, shown in the Agent Log's default view. So are requests for `/.well-known/webmcp.json` from a browser, which come from browser tools checking a page for WebMCP. Like page views, a browser request that followed a link on your site is stored with the network only.

* **AI referral counts**, if you switch them on, keep a day, the assistant, the landing page and a number. No address, no browser details, no referrer URL, no cookie. The half-hour throttle that stops one visitor counting twice uses their address in memory only.

**You can choose to keep more, for six months.** Off by default. The setting "Keep full addresses for six months" stores every entry's full address and full user-agent, people's included, because a visit that was misread can't be checked again from a reduced address. After six months, the address on any entry not identified as a known crawler is reduced to its network, and every full user-agent is cleared. Switching it off doesn't shorten the six months for entries already stored. A full IP address is personal data, so say so in your privacy policy first.

Recognised crawlers keep their full address, because verifying who they are needs it. That includes Claude-Agent and Google-Agent, the browsers Anthropic and Google run when someone asks their assistant to do something on the web: the address is one of the operator's servers, not the person's. The whole table is removed when you delete the plugin, and "Entries to keep" on the Agent Log screen drops the oldest entries past a number you choose. Suggested wording for your privacy policy, matching the options you have switched on, is under Settings > Privacy.

= Are pages marked noindex left out? =

Yes, by default. A page Yoast SEO or Rank Math marks noindex, by itself or through its content type's default, is left out of llms.txt, llms-full.txt, the OKF indexes, MCP search and list, and NLWeb. Its `.md` address keeps working, because the page itself is still public; use password protection for content that must not be read. Switch this off under Settings > Agent-Ready > Markdown Endpoints > Noindexed Content.

"Discourage search engines from indexing this site" is not treated as noindex, so a staging copy still publishes its indexes. For another SEO plugin, return true from the `mmsar_post_is_noindex` filter:

`add_filter( 'mmsar_post_is_noindex', function( $noindex, $post ) {`
`    return $noindex || 'noindex' === get_post_meta( $post->ID, 'my_robots', true );`
`}, 10, 2 );`

= Can I stay in AI search but stop AI training? =

Yes. Under Settings > Agent-Ready > robots.txt, tick "Decline AI training crawlers". Crawlers that collect for model training (GPTBot, ClaudeBot, CCBot, Amazonbot, Applebot-Extended, meta-externalagent, FacebookBot, Bytespider, cohere and Diffbot) get `Disallow: /`. The crawlers that power AI search and answers, such as OAI-SearchBot, ChatGPT-User, Claude-SearchBot, Claude-User, PerplexityBot and Amzn-SearchBot, are separate and stay allowed.

Google-Extended is left alone, because Google uses it to control live answers in Gemini as well as training. Separately, whenever AI Train is set to No, robots.txt carries the shared training group (`User-agent: __usage_ai-training`) that Microsoft, OpenAI and Anthropic have said they will honour, with an explicit allow for Google-Extended beside it for the same reason. If your own robots.txt rules name Google-Extended, the plugin leaves that allow out and yours apply. robots.txt is a convention: well-behaved crawlers follow it, and the Agent Log's Summary tells you, from two days after you switch it on, whether any verified training crawler kept reading.

= How does the contact form in the about card work? =

It appears when MCP Apps UI is on and a theme or plugin gives the about card a contact endpoint on your site (the `contact_api` key of the `mmsar_about` filter). The endpoint is yours and does the work: the card asks it for a token, then sends the name, email, subject and message the person typed. An AI that knows what the person wants to say can fill the form in, but only the person can press Send. Leave "Send the about card's form through MCP" off unless you want to test it: when it is on, a client that supports MCP Apps sends through the MCP server instead, so every message from that client arrives from the AI company's servers and shares one rate limit there.

= What is Search for Agents, and what if my site is on Cloudflare? =

Cloudflare's Search for Agents (November 2026) gives a site a search endpoint at `/.well-known/search` and adds `agent:*` meta tags so agents find it instead of crawling page by page. Cloudflare's version needs the domain in your own Cloudflare account. Switch the plugin's on and any WordPress site answers the same way, with keyword search over your published content.

If you also turn on Cloudflare's version, the plugin's check (run when you switch the feature on, from the settings page, and weekly by Site Health) sees Cloudflare answering and stops printing its own tags, so pages don't carry two sets. That includes the first hours after you switch Cloudflare's on, while Cloudflare answers "try again later" until it has indexed the site. Your Markdown files keep their `agent:` block, since Cloudflare only adds one to pages it converts itself. If the check can't see Cloudflare (many hosts route a site's requests to itself directly), choose "Cloudflare" under "Who answers the search". Cloudflare's crawler obeys your Content Signals: with search or AI input set to No, it won't index the site.

= Does Claude load the skill from my MCP server? =

Yes, while Agent Skills and the MCP server are both on. Claude (claude.ai and the desktop app's chat, through a connector) and Claude Code (version 2.1.331 or later) load the research-site-content skill when a question calls for it. In Claude Code it loads with a Claude.ai account (Pro or Max), not with an API key; on Team and Enterprise plans an Owner has to switch on "Skills over MCP" first. The Agent Log shows a load as `skills/get: research-site-content` or as a read of `skill://research-site-content/SKILL.md`.

= What is WebMCP, and do I need it? =

WebMCP is a proposed web standard that lets a page tell an AI agent running in the visitor's browser which tools it offers, so the agent can call them instead of reading the page the way a person would. With it switched on, every page offers this plugin's read-only tools: search the site, list content, read a page, get an overview, and find out who runs the site. They are the same tools as the MCP server, answered by the same server.

You don't need it for AI search, crawlers or assistants that fetch your pages: llms.txt, the Markdown URLs and the MCP server already serve those. WebMCP is for agents built into the browser itself. Browser support is still experimental, so switching it on is a way to be ready, and to see in the Agent Log whether any browser agent uses it.

= What is /.well-known/webmcp.json? =

A list of the tools your pages register through WebMCP, published while WebMCP is on, so a browser tool or an agent can see them before it loads a page. It is not part of the WebMCP specification, which registers tools inside the page and does not define this file. It is generated from the same source as the page, so it never lists a tool a page does not offer. The same file answers at /.well-known/webmcp. You can switch it off under Settings > Agent-Ready ("WebMCP tool list (webmcp.json)"), for example if another plugin publishes that address.

= How do I get a WebMCP origin-trial token? =

Chrome and Microsoft Edge offer WebMCP as an origin trial. Ordinary visitors only get the browser API on a page that carries a token registered for that site. Under Settings > Agent-Ready > WebMCP you'll find the steps and your site's exact origin. In short: open the WebMCP trial on Chrome Origin Trials, press Register, enter your origin with nothing after it, leave third-party matching unticked, and paste the token you get into the WebMCP section. Edge has its own trial and token, which can go on a second line.

Each token is checked when you save: one for another site, another trial, or past its date is not kept. Tokens expire with the trial (currently March 2027), and Site Health warns you two weeks before yours does. In Chrome, DevTools > Application > WebMCP shows the tools a page registered and lets you run each one.

= Why does the Agent Log show fewer visits than my site gets? =

Because of caching. When your hosting or a CDN such as Cloudflare serves a page from its cache, WordPress never runs, so the plugin never sees the visit. That applies to people, search engines and AI agents alike. How much is missed depends on how your hosting caches: a page served fresh on every request is always logged, a page cached for hours mostly isn't. Files that aren't cached, often the Markdown versions and llms.txt, are logged every time. The log is a reliable picture of which agents come and what they ask for, but its count of total visits is a minimum. For total visitor numbers, use your analytics or your CDN's own statistics.

= Why does an agent-readiness checker say my site has no Link headers? =

Usually a page cache. The plugin adds its Link headers when WordPress builds a page. Caching plugins that save the page to a file and serve that file without running WordPress (WP Rocket, WP Fastest Cache, Cache Enabler and similar) don't save the headers, so only the first visitor after the cache is cleared gets them. Caches that keep headers with the page, such as Cloudflare, are fine.

Run the check under Settings > Agent-Ready > Link Headers and Page Caching. If the cache drops them, it shows the exact lines to add the headers at server level, for Apache (`.htaccess`), nginx or a Cloudflare rule. On a multisite network the lines apply to the site that ran the check only, so run it on each site. Site Health runs the same check once a week.

= Site Health says a custom field is causing frequent Markdown checks. What should I do? =

When a custom field on a published post changes, the plugin checks whether the post's Markdown changed and rebuilds it if so. It counts these checks per field. Site Health speaks up when one field causes 50 or more in a day.

If the checks "changed nothing", the field doesn't affect the Markdown: some plugin is updating it often, a counter or a timestamp, say. Tell the plugin to ignore it:

`add_filter( 'mmsar_meta_watch_ignored_keys', function( $keys ) {`
`    $keys[] = 'the_field_name';`
`    return $keys;`
`} );`

If they were rebuilds, the field really does change the Markdown that often, and each rebuild refreshes llms.txt and llms-full.txt. That is usually a field your theme adds to the frontmatter with the `mmsar_frontmatter` filter; consider leaving it out. The read-only `get-markdown-refresh-log` ability returns the full counts, and `mmsar_meta_watch_enabled` switches the checks off.

= Why do AI referral counts look low? =

They are a floor. Many AI apps open links without telling the site where the visitor came from, and only ChatGPT reliably tags its links with `utm_source`. Those visits look like direct visits and cannot be counted. Pages already in your cache pick up the counting script when the cache next refreshes, and a security plugin that blocks the REST API for visitors stops the count entirely.

== Changelog ==

= 1.80.1 - 2027-01-02 =
* Fixed: the generated security.txt set its Expires date a full year ahead. RFC 9116 recommends less than a year, so it is now 11 months ahead. The date still moves forward by itself.

= 1.80.0 - 2026-12-28 =
* New: a Pages tab on the Agent Log. Type a page's path, full address or title and see who visited it over the last 30 days, 90 days or everything on record: how many AI agents and how often, a chart of people, agents and other bots, and each bot with its purpose, how far its identity is confirmed, whether it read the HTML page, the Markdown version, the JSON-LD version or came through the MCP server, and when it last visited. Beside that: what agents can read on the page, people AI assistants sent to it, and requests that found nothing. The tab opens on the ten pages AI agents visited most in the last 30 days. All the forms the log stores one page in count as that page.
* New ways to a page's activity: an "Agent activity" link under each post and page in wp-admin, and links from the Details column on the Logs tab. The Logs tab can be narrowed to one page or one bot, and the export follows.
* New in the `get-agent-log` ability: `path`, a page's path or address, which lists only that page's entries and adds a `page` block with its last 30 days.
* New: eleven more bots are recognised in the Agent Log, each with a category. Verified by the address list their operator publishes: MirendilBot (AI training), SurfyBot (search engine) and DomainMetaDataBot (other: a public domain database). Verified by their Web Bot Auth signature, if you have "Check Web Bot Auth signatures" on: CartographerBot (search engine), Shap-User (AI assistant) and ThirtyDash (other: a feed reader). Recognised only: WormT (search engine), Braille (scanner), OpenAgentRankBot, pircrawl and CloudflareBrowserRenderingCrawler (other). Their full addresses are now kept, like every recognised crawler's. Press Re-check on the Agent Log to give their earlier visits a verdict; visits logged before this version can't be checked by signature.
* New: the Agent Log checks Web Bot Auth signatures from four more operators, making 23: Mirendil (MirendilBot), Cartographer (CartographerBot), Parallel's Shap-User and Thirty Dash (ThirtyDash). Checking one downloads that operator's public key file; see External services.
* New: WebMCP tools also register through `window.toolManager`, where the WebMCP draft moved registration in December 2026. Browsers with only the older `document.modelContext`, which Chrome's trial uses, work as before, and a browser with both gets each tool once. Through the new API every tool says what its output looks like, so a plain-text result arrives as `{ text }`. `/.well-known/webmcp.json` now names both APIs, so its `webmcp.api` value is a list instead of a single name.
* Changed: the published address lists for three crawlers are refreshed (2026-12-28), all additions: Claude-Agent from 10 addresses to 162, Epochal-Search from 4 to 9 and AprycoBot from 1 to 3. Earlier visits from the added addresses that read "Spoofed" turn Verified when you press Re-check.
* Changed: the cloud-provider address list behind the Agent Log's Cloud network signal is refreshed (2026-12-28). Oracle Cloud and AWS changed the most. Some older rows may gain or lose a cloud label, since it is worked out when the log is read. It's a label, never a verdict.
* Changed: when the Braille readiness scanner tests your site under other crawlers' names, those requests now read "spoofed by Braille" instead of "spoofed by bot". Developers using the `mmsar_agent_log_scanner_signatures` filter can match a scanner by the exact name the log stores, with a new `agent` key.
* Fixed: an unrecognised scanner whose user-agent links to an address ending in "/bot" was credited as "spoofed by bot". The Agent Log now names it by its own name or its domain.
* Fixed: Epochal-Search visits from before Epochal published its address list (2026-11-26) read "Unverifiable" instead of "Spoofed" when their address isn't on it. Visits already logged are corrected on update.
* Fixed: requests Ora's scanner sends under other crawlers' names are credited to Ora again. Its own visits have been stored as OraBot, which the check didn't match.
* Changed: the Agent Log's table gains a database index on update, so one page's entries load quickly. Nothing stored changes.

= 1.79.0 - 2026-12-14 =
* New: six more bots are recognised in the Agent Log, each with a category. Verified by reverse DNS: WoxaSearch (search engine) and wwwdata-bot (SEO tool), each also by the address list its operator publishes, plus SocktBot (SEO tool) and Stripebot (other: Stripe's checks of its users' websites). Recognised only, since their operators publish no way to check them: WyszukiwarkaBot and INETDEX-BOT (search engines). Their full addresses are now kept, like every recognised crawler's. Press Re-check on the Agent Log to give their earlier visits a verdict.
* Changed: the published IP lists the Agent Log checks crawlers against are refreshed (2026-12-14). OpenAI withdrew 48 addresses from ChatGPT-User's list and its connector list, and added 4 to the connector list. Apryco now publishes one address and withdrew the other three. Anthropic added 32 addresses for its crawlers, Parallel added 40 for ShapBot, and Palo Alto Networks added a 28-address list for its web crawler. No request already in this site's log changes verdict.
* New: Markdown pages, llms.txt and llms-full.txt carry an `X-Markdown-Tokens` header, a rough count (characters divided by four) that lets an agent see a document's size before downloading it. A page served as Markdown by content negotiation also names its `.md` address in a `Content-Location` header. Developers with a real tokenizer can supply their own count through the `mmsar_markdown_tokens` filter.
* Changed: llms.txt follows version 2.1 of the llms.txt format. "When to use this" and "How to call it" are now subheadings at the top of the file instead of a section of their own, and every entry under "For agents" starts with a link. The MCP server's entry now links to its server card. Developers filtering `mmsar_when_to_use_lines` should note the heading is now `### When to use this`.
* Changed: Search for Agents shows the searcher's query as code in the results heading, so a query can't turn into a heading, a link or instructions. specification.website lists copying the query into the response as a common mistake.
* Changed: when an AI agent in the browser cancels a WebMCP tool call, the request to the site is cancelled too, and the agent is told the call was cancelled rather than that the site couldn't be reached.
* Changed: if your site is on Cloudflare and you have just switched on Cloudflare's own Search for Agents, the plugin now steps aside while Cloudflare is still building its index (Cloudflare answers "try again later" until then), instead of printing its own agent:* tags alongside.

= 1.78.0 - 2026-12-13 =
* Fixed: an endpoint URL entered as a path on your site, such as `/contact`, is now saved as a full URL on your site. It used to become a made-up address (`https://contact`) and get published. A value that isn't a URL or a domain is kept so you can fix it, but no longer published.
* Fixed: the `list-endpoints` ability now includes endpoints saved on the settings page that aren't published (no document ticked, no title, or an unusable URL), with the reason. Until now they were left out, so an AI agent couldn't see them, fix them or remove them.
* New: with MS WordPress Abilities 1.17.0 or later on the site, the `delete-endpoint` ability asks you first. Your AI client shows a form naming the endpoint, its URL and the documents it's listed in, and the endpoint is removed only if you allow it. Without that plugin, nothing changes.
* Fixed: translators now see the notes that explain the placeholders in 14 admin strings (Agent Log badges and summaries, the log retention notice, the custom-field watch report, the endpoint ability's message). The notes were in the code, but placed where WordPress's translation tools couldn't attach them. One string with nothing to translate (a bot name followed by a count) is no longer marked for translation.
* New: WebMCP tells agents when the site's tools are ready. The bridge registers its tools only after it has loaded and read the server card, so an agent that looked straight away could find none. In browsers with WebMCP's waitForToolsUntil() (Chrome 160), the loader now asks agents to wait, and the bridge lets them go once every tool is registered, or at once if the tools can't be loaded. Browsers stop waiting after their own timeout in any case. Other browsers are unaffected.
* New: the Agent Log checks Web Bot Auth signatures from Epochal-Search too, making 19 operators. A valid signature from crawler.epochal.com verifies Epochal-Search. Checking it downloads Epochal's public key file; see External services.
* New, for developers: an endpoint can be marked as paid. A plugin that charges for an endpoint (with x402 or any other scheme) passes `payment` when it registers it, and the endpoint is then listed as paid in llms.txt, SKILL.md, the AI catalog, the MCP overview and the OpenAPI spec, which also gets a 402 response and an `x-payment` extension. This plugin doesn't take payments itself, and the settings page can't mark an endpoint as paid, so only code able to charge can say an endpoint needs paying for. Free endpoints are listed exactly as before.

= 1.77.0 - 2026-12-12 =
* New: the Agent Log can check Web Bot Auth signatures. Switch on "Check Web Bot Auth signatures" (off by default) and a signed request from one of 18 known operators is checked against the key that operator publishes. A valid signature proves which crawler sent the request, so OraBot, MapTheNetBot, Pandalytics, ExaSearchBot, ExaUser, SojournerBot and agenticweb-probe can now be verified, and a crawler whose address isn't on its operator's list yet still reads Verified. A signature that doesn't check out is never counted as spoofing. Badges on the log say what the check found, and the get-agent-log ability reports it. A signature that is set aside unchecked, because it isn't in the form the Web Bot Auth draft requires, says which rule it broke, on the badge and in the ability, which also counts them per operator. Both the current form of the header naming the operator and the older form most crawlers still send are checked. Requests logged before this version can't be checked. The check downloads each operator's public key file; see External services.
* New: an hourly background check works through the Agent Log's unchecked requests, so the backlog no longer waits for someone to open the screen. It runs only while the log is on, and never while a page is being served. The Agent Log screen and the get-agent-log ability show when it last ran, how long it took and what it did, and warn when it isn't scheduled, was stopped part-way, or hasn't run for over two hours. Requests still waiting to be checked go ahead of the daily retry of addresses that didn't resolve, and each run makes at most three such retries, so one slow lookup can't hold the rest up.
* Changed: requests whose verdict follows from the bot's name alone (browsers, user-run clients, bots with no published check) get it the moment they are logged, and the checks that need no lookup no longer count against each pass's lookup limit. The unchecked count on miriamschwab.me had been growing by hundreds a day.
* Changed: the dashboard widget and the Agent Log say the same thing about spoofed crawler names, and while some requests are not checked yet, the Spoofed count says it is a count so far. "Pending" is now "Not checked yet".
* New: four more bots are recognised. AprycoBot (AI search) is verified by its published address list or its apryco.com host names, and Epochal-Search (AI search) by its published list. RobomiriBot (search engine) and TrustedByPeople (other, including TrustedByPeople-check) are recognised only. Their full addresses are now kept, like every recognised crawler's. Press Re-check on the Agent Log to give their earlier visits a verdict.

= 1.76.0 - 2026-11-30 =

* New: Search for Agents. Switch it on and the site answers searches at /.well-known/search in the shape of Cloudflare's Search for Agents (GET with `q`, or the new QUERY method), returning Markdown: one section per page with its URL, title, Markdown address and summary. Every page gets the four agent:* meta tags pointing at it, and your Markdown files get a matching agent: block. It is keyword search over WordPress, and the tags say so. If your site is on Cloudflare and you turn on Cloudflare's own version, the plugin notices and stops printing its tags (or choose who answers yourself). Off by default.
* New: a "Your Markdown files need regenerating" notice, with a Regenerate now button, on every admin screen whenever a setting changes what goes into your stored Markdown (the summary settings, the Content Root Selector, the post types, Search for Agents). It stays until you regenerate, and lists every reason at once. On a multisite network, press it on each site.
* New: the MCP server serves an Agent Skill, research-site-content, to clients that load skills from MCP servers (Claude and Claude Code). It tells an agent how to search, read and cite the site with the server's tools. It follows the Agent Skills switch and needs the MCP server on. In Claude Code it loads with a Claude.ai account (Pro or Max), not with an API key.
* New: when AI Train is set to No, robots.txt also states it in the shared AI training group (User-agent: __usage_ai-training), which Microsoft, OpenAI and Anthropic have said they will read, next to a group allowing Google-Extended so Gemini answers keep working. Google can't yet separate training from those answers, so Google still trains; the setting says so. If your own robots.txt rules name Google-Extended, yours apply.
* New: the Agent Log records Agent Name Service (ANS) identity claims: the agent's ans:// name, read from the proof it sends. Like Web Bot Auth signatures, it is a claim and is never verified. Filter by it under Signals, or see it in the CSV export and the get-agent-log ability.
* New: seven more bots are recognised in the Agent Log, each with a category. Verified by reverse DNS: LargerioBot (SEO tool). Recognised only: mocop-crawler (AI search), PineWebBot and OWLer (search engines), AcumonDomainAssurance (scanner), MonolithCrawler and BoehmBot (other). Press Re-check on the Agent Log to give their earlier visits a verdict.
* Changed: OpenAI's address lists refreshed (2026-11-30): ChatGPT-User gains 2,080 addresses and the ChatGPT connector list changes by 2,084 added and 24 withdrawn. No request already in this site's log changes verdict.
* Changed: the cloud-provider address list behind the Agent Log's Cloud network signal is refreshed (2026-11-30). Azure's own list grew the most, so some older rows may now show a cloud label. It's a label, never a verdict.
* Changed: the MCP server answers resources/templates/list with an empty list instead of an error.
* Changed: Agent Insights counts requests for /.well-known/acp.json, the Agentic Commerce Protocol discovery file, under agentic commerce.
* Fixed: /ask gave the home page's Markdown address as the site address plus .md; it now gives /index.md.
* Tested with WordPress 7.2.

= 1.75.0 - 2026-11-23 =

* New: Google-Agent, the browser Google runs when a person asks one of its agents to do something on the web, is recognised and checked against the addresses Google publishes for it (IPv4 and IPv6). Its visits count as an AI assistant's, never as a person's page view, even though it looks like an ordinary Chrome.
* New: a ChatGPT connector calling your MCP server now reads as verified. OpenAI publishes a separate address list for connectors, GPT Actions and agentic commerce, and ChatGPT-User is now checked against it as well as against its crawler list. A crawler name such as GPTBot from one of those addresses still reads as Spoofed, because a connector address doesn't prove a crawler.
* New: thirteen more bots are recognised in the Agent Log, each with a category. Verified by the addresses its operator publishes: SeobilityBot (SEO tool). Verified by reverse DNS: Google-InspectionTool, used by Google's Rich Results Test and URL inspection, and the older Google-Structured-Data-Testing-Tool name (both SEO tools). Recognised only, since there's no published way to check them: KostoBot, getwowlink-prospector and ConvertlyftBot (SEO tools), watrsearch, TinEye and T2Bot (search engines), Kaupr and LinkedInBot (other), InternetData.io (scanner), and ethicrawl (AI training), whose published address list doesn't cover the addresses it has crawled from. A recognised bot's address is stored in full rather than cut to its network. Press Re-check on the Agent Log to give their earlier visits a verdict.
* Changed: Re-check now also clears a Spoofed verdict when the plugin no longer has any way to check the name it was given for, and marks it as can't be checked instead. A visit can only fail a check that still exists.
* Changed: Elementor's agent-readiness scanner is recognised again from the link it now sends (elementor.com/checker), as well as the old one.
* Changed: the published IP lists the Agent Log checks crawlers against are refreshed to 2026-11-23. Perplexity added eight addresses for PerplexityBot, and Anthropic added one for Claude-Agent; visits from them read Spoofed before and now verify. Alpost moved AlpostBot to a new address: visits from the new one now verify, and visits already verified from the old one keep their verdict.

= 1.74.0 - 2026-11-17 =

* Fixed: changing a custom field on a published post, without saving the post itself, now updates its Markdown version. This covers a field changed by code, an AI agent or the REST API. Before, the Markdown kept the old value until the post was next saved or Regenerate All was pressed. Each changed post is checked once at the end of the request, its Markdown is rebuilt only if it changed, housekeeping fields such as edit locks are ignored, and writes during ordinary page views (view counters and the like) are not watched.
* New: a Site Health check and a read-only `get-markdown-refresh-log` ability count these refreshes per day and per field over 14 days. A field that keeps causing checks that change nothing is named, so it can be added to the new `mmsar_meta_watch_ignored_keys` filter. `mmsar_meta_watch_enabled` switches the refreshes off.
* Fixed: an ampersand in a page's text now reaches its Markdown version, llms-full.txt and the MCP and WebMCP results as `&`, not `&amp;` ("Q&A" was coming out as "Q&amp;A"). Titles were already right. A `>` in the middle of a line, as in "File > Save", now comes through as `>` too. Text that looks like an HTML tag still stays escaped, so it can't turn into markup, and a `>` that would start a line stays escaped so it can't turn the text into a quote. Press Regenerate All under Settings > Agent-Ready to rebuild existing Markdown, or it updates as each post is saved.

= 1.73.1 - 2026-11-12 =

* Fixed: search, list and about tools now also name their MCP Apps card under the flat `ui/resourceUri` key, which the official MCP Apps SDK writes beside `ui.resourceUri`, so hosts that read either key find the card.

= 1.73.0 - 2026-11-10 =

* New: eleven more bots are recognised in the Agent Log, each with a category. Verified by the addresses their operators publish: HubSpot Crawler (AI assistant), 360Spider (search engine), KeenableBot (AI search; its visits from before Keenable published its list, on 9 October 2026, read as can't be checked rather than Spoofed). Verified by reverse DNS: AdsBot-Google (other) and BakenBot (AI search). Verified by both: RiverBot (AI training) and AIWebIndex (AI search). Recognised only, since their operators publish no way to check them: TechLeadsBot (other), AgentReady and RankZeroBot (scanners). A recognised bot's address is stored in full rather than cut to its network, so it can be checked. Press Re-check on the Agent Log to give their earlier visits a verdict.
* New: Claude-Agent, the browser Anthropic runs when a person asks Claude to do something on the web, is recognised and checked against the addresses Anthropic publishes for it. Its visits count as an AI assistant's, never as a person's page view, even though it looks like an ordinary Chrome. Anthropic updates that list often and the plugin ships a copy, so a Claude-Agent visit from a newer address reads Spoofed until the next update; Re-check corrects it then.
* Changed: the published IP lists the Agent Log checks crawlers against are refreshed to 2026-11-10. Anthropic added a second address block for Claude connector calls, which now read as verified from either block, and OpenAI added one block for ChatGPT-User. Nothing was withdrawn.
* Changed: WebMCP tools now return a failure as an object, with the site's message, the error code, whether trying again could work, and what kind of failure it was, so an agent can't mistake it for a result. That includes a call the tool itself turned down, such as a topic the site doesn't have, where the message still lists what to try instead. Results are unchanged.
* Fixed: the Link header check's Apache lines use `Header always merge`. With plain `Header merge`, sites running PHP through PHP-FPM got every link twice on pages WordPress built itself. Thanks to Henk van den Bor.
* Fixed: on a multisite network, the Link header check's server lines now apply to the one site that ran the check: the Apache lines are wrapped in a condition on its host, and its path on a subdirectory network, and the nginx and Cloudflare instructions say how to do the same. Before, every site in the network got the links.
* Fixed: the Link header check no longer includes the homepage's shortlink in the server lines. A shortlink is different on every page, so a post ended up with two.

= 1.72.0 - 2026-11-03 =

* New: a Link header check under Settings > Agent-Ready, also in Site Health once a week. Some page caches (WP Rocket, WP Fastest Cache, Cache Enabler and similar) save only the page and drop the response headers, so agents and readiness checkers never see this plugin's Link headers. The check finds out, and when it happens gives you the lines to add them at server level for Apache, nginx or Cloudflare. Thanks to Henk van den Bor for the report.
* New: the Agent Log Summary has a second chart, "What agents fetched": requests from identified agents split into agent files, robots.txt, your ordinary pages and not found, per day for 30 days.
* Changed: "Who is visiting" now splits traffic into People, Identified agents, Other known bots, and Unidentified or spoofed. Spoofed requests are now counted there, in the last group, instead of being left out.
* Changed: `/auth.md` now opens with the heading "auth.md for <your site name>", the form readiness checkers look for.

= 1.71.1 - 2026-11-02 =
* Changed: the Logs table is easier to read. Each time fits on one line ("Nov 2, 17:20", the full time on hover), the Accept detail sits on a smaller second line under Requested, the client is one word (Crawler, Browser, Script), signals appear under it instead of in a column of their own, and long details such as query strings are cut to the column with the whole value on hover.

= 1.71.0 - 2026-11-02 =
* New: the Summary opens with the last 30 days in numbers: bot requests, the share verified, how many different bots, Spoofed requests and visitors sent by AI, each compared with the 30 days before once the log reaches back that far. Below them, "Who is visiting": everything the log recorded, split into people (browsers), search engines and SEO tools, AI agents, and other bots and scripts, as shares for the 30 days and as stacked bars per day. Then a "Who visited" table of the busiest bots with what each is for and whether it was verified, and "What they're built for", requests by kind of bot. Each kind and the Spoofed number link to the matching entries.
* New: the Agent Log says that visits served from your hosting's cache aren't logged, so its counts may be lower than your real traffic. Also explained in the FAQ.
* Changed: the Agent Log opens on its log of requests again, in a tab now called Logs (was List). The tabs read Logs, Summary, Journeys.
* Changed: the Crawler identity box is shorter. Each count is now a link to the entries it counts and explains itself when you point at it, and the longer notes are under "How identity is checked". The list of every crawler name that can't be confirmed is gone; the Unverifiable count opens those entries.
* Changed: on the Logs tab, Export sits at the bottom of the filters, and "Entries to keep" is under "Log settings" at the bottom of the page. The AI referrals panel is gone: the Summary's "People assistants send you" card and its "Visitors sent by AI" number show the same counts.
* Changed: the Journeys tab shows only its filters and the visits. It used to repeat the Logs tab's identity, referrals, export and not-found panels.
* Fixed: Verify now and Re-check bring you back to the tab and filters you pressed them on. They used to land on the Summary.
* Fixed: deleting the plugin now also removes the Summary's cached results, which were left to expire on their own.
* Removed: the "Delete the log" button. "Entries to keep" still drops the oldest entries past the number you set, and deleting the plugin removes the whole table.

= 1.70.0 - 2026-11-01 =
* New: WebMCP tools that have structured data now return it beside their text, so an agent in the browser gets the same search results, listings, and "about" details as an MCP client. Needs MCP Apps UI on.
* Fixed: in the browser, `get_about` no longer tells an agent about a contact card that only shows in MCP clients. It keeps giving the contact page.
* Fixed: an MCP client that hasn't said it shows cards is no longer told a contact card is on screen. It's told to give the person the contact page if no card appears.

= 1.69.0 - 2026-10-31 =
* New: "Keep full addresses for six months", a setting on Settings > Agent-Ready, off by default. Reducing an address, or cutting a user-agent short, can't be undone, so a visit that was misread could never be put right. With this on, every entry keeps both for six months. After that, the address on any entry not identified as a known crawler is reduced to its network, and every full user-agent is cleared. The full user-agent also appears in the CSV export and the get-agent-log ability. A full IP address is personal data: there is suggested wording under Settings > Privacy.
* Changed: Re-check now also looks at entries marked Spoofed, and corrects any whose full address turns out to be on the operator's published list. Before, a genuine request that arrived before a list was updated stayed Spoofed for good. It makes no other change to those entries, and no DNS lookups, so a real forgery stays marked. Updating to this version runs the same check once.
* Fixed: KakaoBot's check now uses Kakao's whole published list. 1.68.0 bundled its eight address blocks and missed the 15 single addresses listed beside them, so genuine requests from those addresses read "Spoofed".
* Updated: the bundled crawler IP lists were re-fetched from all 24 published sources on 2026-10-31. OpenAI added one block, Perplexity removed nine addresses, and the rest were unchanged. The list of cloud-provider networks was refreshed too: AWS, Google Cloud, Oracle and DigitalOcean added addresses, and Azure merged its list into fewer ranges with slightly more coverage.

= 1.68.0 - 2026-10-29 =
* New: four more bots are recognised by the agent log, each with a category. Verified by the addresses its operator publishes: KakaoBot (the crawler behind Kakao's search in South Korea, search engine). Recognised but not verifiable: FusionDiscoverBot (Fusion Discover, a public-search pilot, search engine), agenticweb-probe (the agenticweb.wiki observatory checking a fixed list of standard agent files, scanner) and ev-crawler (Headline, a venture capital firm, looking for companies to invest in, other).
* From this release, page views from these four keep their full address instead of being reduced to the network. Entries stored earlier keep the address they were stored with, and the Re-check button moves their earlier entries from Unclaimed to Unverifiable.
* ev-crawler is only recognised when its user-agent also names headline.com, because the name alone is one any crawler could use.
* Kakao publishes eight small blocks of crawler addresses, and they are now bundled like Alpost's. On the author's site 35 of KakaoBot's first 37 requests came from inside them; the two that did not were robots.txt fetches, which read "Spoofed". If Kakao changes its list before the plugin is updated, the `mmsar_agent_log_verify_ranges` filter can add the new addresses. agenticweb-probe signs its requests, and the log records the signature without checking it.
* Fixed: the experimental MCP Apps card for search and list results now follows the MCP Apps specification (2026-01-26). Before, an MCP Apps client would not have shown it at all: the template used OpenAI's older media type, the tool results carried no data for the card to show, and the card did not speak the handshake the specification defines. It now uses the standard media type, the search and list tools add their results as structured data while the setting is on, and the card follows the client's light or dark theme and colours, reports its height, and opens links through the client. Sites with the setting off get exactly the responses they did before.
* New: the MCP server has a fifth tool, `get_about`: who runs the site and how to reach them. It reads only what the site already publishes about its owner: with Yoast SEO set up for a person, that user's name, biographical info and the profile fields that hold a link; for an organization, the company name and its social profiles; otherwise the site title and tagline. A published page with the slug `contact` is offered as the way to get in touch. The `mmsar_about` filter lets a theme add a role line, a contact page or more profiles; anything it returns is checked again, and only http(s) links are kept.
* New: with MCP Apps on, `get_about` comes with a profile card showing the photo (Yoast's person image or the site icon, built into the card so it needs no network), name, bio, profile links and a "Send a message" button.
* New: every MCP Apps card carries a small "Powered by Make My Site Agent Ready" line linking to the plugin's page.
* New: the `mmsar_mcp_ui_css` filter adds CSS to every card, so a theme can give them its own look. Fonts have to be embedded, because cards cannot load anything from the network.
* New: the MCP server speaks MCP 2026-07-28, the revision without the `initialize` handshake, alongside the older versions it already spoke. It answers `server/discover`, which newer clients send first; before, it called that an unknown method, which told those clients the site only spoke the old protocol. Requests in the new format are checked against their headers as that revision requires, and clients on older versions get exactly the responses they did before.
* New: tool lists, resource lists, resources (including the MCP Apps cards) and the discovery answer carry a freshness hint of 15 minutes (`ttlMs`), so a client that reads it fetches them again after a plugin update instead of keeping an old copy. The `mmsar_mcp_cache_ttl_ms` filter changes it.
* Fixed: a changed MCP Apps card now reaches clients that keep cards for good. Each card's address now includes a fingerprint of its contents, so a plugin update or a theme design change gives it a new address the client has to fetch. Claude desktop was seen keeping an old card despite the freshness hint. Addresses saved before the change still work.
* New: the agent log records which address an MCP client asked for when it reads a resource, marked current, stale or unversioned for the cards, so you can tell whether a client is showing today's card. Addresses the site doesn't offer are stored as "(unknown)".
* New: an MCP Server Card in the official format (the MCP Server Card extension, SEP-2127) at the MCP endpoint plus `/server-card`, and the AI Catalog now points there. The older `/.well-known/mcp/server-card.json` is still served for the scanners that look for it.
* Fixed: `mcp.json` and the older server card said the server speaks MCP 2025-06-18. They now name 2026-07-28 and list every version the server supports.
* New: `get_site_overview` opens its about section with who runs the site (for example "Run by Jane Doe, Editor at Example") and points to `get_about` for the rest.
* New: the about card can carry a contact form. A theme or plugin gives it a contact endpoint on the site (`contact_api` through the `mmsar_about` filter); the card then shows name, email, subject and message fields, and sends from the visitor's own connection. Claude can fill in a draft, but only the person can press Send.
* New (experimental, off by default): a setting to send the card's form through a `send_message` tool on the MCP server instead, for clients that support MCP Apps. Only the card can call it; the AI model never sees it. It is the one tool on the server that changes anything.
* New: the agent log records which draft fields the AI filled in when it calls `get_about` (field names only, never the text).
* Fixed: Claude-User requests from Anthropic's published outbound addresses, which is where a Claude connector's calls come from, are now verified. Before, only Anthropic's crawler addresses were bundled, so every connector call was recorded as "Spoofed". Entries already recorded that way are corrected once, on update; nothing else that reads "Spoofed" is touched.

= 1.67.0 - 2026-10-23 =
* New: three more bots are recognised by the agent log, each with a category. Verified by the one address its operator publishes: AlpostBot (the search crawler for Alpost, a mail, hosting and portal service with its own search, search engine). Recognised but not verifiable: ElevenlabsCrawler (ElevenLabs collecting content that may be used to train its AI models, AI training) and ElevenlabsBot (ElevenLabs fetching the pages a customer adds to one of its agents' knowledge bases, AI assistant).
* From this release, page views from these three keep their full address instead of being reduced to the network, which is what makes verifying them possible at all. Entries stored earlier keep the address they were stored with.
* Alpost states that its bot connects only from one address, and that address is now bundled like Known Good's. If Alpost moves before the plugin is updated, its requests would read "Spoofed" until then; the `mmsar_agent_log_verify_ranges` filter can add a new address in the meantime. No hostname check is used: the address's reverse DNS name changed within a day, so it is not something the operator keeps stable.
* ElevenLabs publishes no address list, hostname convention or request signature, so both of its bots read as Unverifiable, which means "cannot be checked" and is not an accusation. ElevenlabsBot has not been seen on a live site yet and is recognised from ElevenLabs' own documentation.
* Updated: the bundled crawler IP lists were re-fetched from all 22 published sources on 2026-10-23 and were unchanged. The list of cloud-provider networks was refreshed too: AWS, Google Cloud and DigitalOcean added a few thousand addresses between them and Azure reorganised its list, with almost no change in what it covers.

= 1.66.0 - 2026-10-21 =
* New: four more bots are recognised by the agent log, each with a category. Verified by reverse DNS: ibou-search (the newer crawler from ibou, the French search engine already behind IbouBot, search engine). Recognised but not verifiable: PoliasBot (the German search engine Polias, search engine), Vento9 (an independent German-language search engine, search engine) and ExaUser (Exa fetching a page because a person or an app asked for it right then, AI assistant).
* From this release, page views from these four keep their full address instead of being reduced to the network, which is what makes verifying them possible at all. Entries stored earlier keep the address they were stored with.
* ibou publishes an address list for ibou-search as well as a hostname convention. Only the hostname check is used, as with IbouBot: it was confirmed against every address in ibou's own published range on 2026-10-21, and an address list that falls out of date turns a genuine crawler into a reported forgery.
* Polias, Vento9 and Exa publish nothing to check an address against — Polias says outright that its addresses change and that the user-agent is what to rely on, and Exa signs its requests instead, which this plugin records but does not verify. All three read as Unverifiable, which means "cannot be checked" and is not an accusation.
* Vento9 is only recognised when its user-agent also names vento9.com. Its operator's documentation calls the bot "Vento9Bot" while it actually sends "Vento9/1.0", so the plugin matches the shorter name and uses the domain to keep it from being claimed by accident.
* Updated: the bundled crawler IP lists were re-fetched from all 21 published files on 2026-10-21. Anthropic withdrew 24 of its 38 ranges; OpenAI widened one of its own. The other 15 operators' lists were unchanged. Before taking Anthropic's removal, every entry in this site's own log that claimed ClaudeBot, Claude-SearchBot or Claude-User was checked against the withdrawn ranges: none of them used one, so no entry that read Verified has become Spoofed.
* If you run the agent log and see a Claude entry turn to Spoofed after this update, the address is worth checking by hand before treating it as a forgery. Anthropic publishes the list this check uses, and it changes.

= 1.65.0 - 2026-10-16 =
* New: JSON-LD for each page, off by default. Switch it on and every page's structured data is also served on its own at the page's address plus `.jsonld` (for example `/about.jsonld`; the front page is `/index.jsonld`), as `application/ld+json` with `Access-Control-Allow-Origin: *`. Each page points to it with `<link rel="alternate" type="application/ld+json">` and a matching `Link` header. The graph is the one the page already carries: Yoast SEO's, including this plugin's Markdown pointer when Structured Data is on. A renamed post's old `.jsonld` address redirects, as its `.md` address does. Password-protected and unpublished posts are never served. A JSON-LD block that your theme or another plugin prints by itself, outside Yoast's graph, is not included.
* Checked: bundled crawler IP lists re-fetched from every operator on 2026-10-16. All unchanged.
* Updated: the cloud-provider network list behind the Agent Log's cloud signal, from each provider's lists of 2026-10-16 (AWS, Google Cloud, Azure, Linode, Vultr; Oracle and DigitalOcean unchanged). The signal is worked out when the log is read, so older entries pick up the new list too.
* New: when the NLWeb `/ask` endpoint is on, every page now advertises it the way NLWeb asks: a `<link rel="nlweb">` tag in the page head and a matching `Link: <…/ask>; rel="nlweb"` response header. Before this, agents could only find `/ask` through llms.txt or the API catalog. Neither is sent while NLWeb is off, or while a page of yours already uses the `/ask` address.

= 1.64.0 - 2026-10-15 =
* New: one more bot is recognised by the agent log: BitMoversBot (Byte Dev Limited's research crawler, which maps links between sites, identifies their technology and indexes page text), category other. Byte Dev publishes no address list or reverse DNS, so it reads as Unverifiable.
* From this release, page views from BitMoversBot keep their full address instead of being reduced to the network. Earlier entries keep the address they were stored with.
* Changed: the Re-check button on Settings > Agent Log now also settles earlier entries from bots that are recognised but can't be verified. Before, a bot added in an update kept "Unclaimed" on everything it had sent before the update, even though new entries read "Unverifiable", and Re-check skipped them because there was nothing to check them against. Now Re-check moves those entries to Unverifiable, which is what they are: a bot was named and can't be checked. The first press after updating may reopen more entries than usual, because it also picks up bots recognised in earlier versions. No lookups are made for them.
* Checked: the bundled crawler IP lists were re-fetched from every operator on 2026-10-15. Nothing had changed since 2026-10-13.

= 1.63.1 - 2026-10-13 =
* Updated: the bundled crawler IP lists, re-fetched from every operator on 2026-10-13. Anthropic added ten addresses and OpenAI five ranges, and OpenAI withdrew one (`172.185.193.176/28`). No request in the log had come from the withdrawn range, and no request marked "Spoofed" came from the new ones. Every other list was unchanged.
* 1.63.0 was not released on its own and ships inside this version.

= 1.63.0 - 2026-10-13 =
* New: six more bots (eight names) are recognised by the agent log, each with a category. Verified by the one address cl0q publishes: cl0q-crawler, cl0q-discovery and cl0q-favicon (the cl0q search engine's own bots, search engine). Recognised but not verifiable: cl0q-node (cl0q's crawler software, run by other people on their own servers, search engine), SojournerBot (Parallax search, search engine), Sogou web spider (Sogou search, search engine), CorpusBot (a citation index for blogs, other) and AstraBot (the Astra search engine, search engine).
* cl0q-node is never checked against cl0q's address. Whoever runs a node sends from their own server, so a node is never reported as a forgery for not coming from cl0q.
* CorpusBot and AstraBot are only recognised with their operators' domains (corpus.blog and junx.dev) in the user-agent. "BeansLLM-CorpusBot", a different bot, contains the name CorpusBot and is not recognised as it.
* Sogou web spider's addresses resolve under crawl.sogou.com, but Sogou doesn't document that hostname, so it isn't used to verify. SojournerBot signs its requests with Web Bot Auth, which the log records but does not verify yet.
* New: every entry in the AI catalog (`/.well-known/ai-catalog.json`) now carries two or three example questions it answers, the `representativeQueries` that agent search registries index. Before, most had one and the endpoints listed from Your Endpoints had none. ARD's conformance tool warned that entries with fewer than two "will not be found by search".
* New: an "Example questions" field on each endpoint under Settings > Agent-Ready > Your Endpoints, one question per line, up to five. They appear only in the AI catalog. The `set-endpoint` and `list-endpoints` abilities and `mmsar_register_endpoint()` take them as `queries`.
* The OKF bundle stays listed in the AI catalog as `text/markdown`. ARD's conformance tool asks for an Agent Skills profile on any Markdown entry, but the bundle isn't an Agent Skill, and the OKF specification defines no media type of its own.

= 1.62.0 - 2026-10-08 =
* New: seven more bots are recognised by the agent log, each with a category. Verified by reverse DNS: Google-GeminiNotebook and its former name Google-NotebookLM (Google's Gemini Notebook fetching a page someone added as a source, AI assistant) and Google-Read-Aloud (other). Recognised but not verifiable: meta-webindexer (Meta AI search, AI search), meta-externalfetcher (Meta AI fetching a link someone asked about, AI assistant), meta-externalads (other), SiteAuditBot (Semrush's Site Audit, SEO tool) and VisionHeight (an internet scanner, scanner).
* The Gemini Notebook fetcher is stored under its own name. Before, its user-agent matched the shorter "Gemini" and would have been recorded as that.
* Changed: a bot that sends a full browser user-agent with its name added at the end, as Meta, Google's fetchers and Semrush's mobile audit do, lost the name when the log cut the user-agent to 80 characters. Meta's crawler was stored as "...Safari/537.36 (compatible; meta-w". When a request announces itself as a bot, its own "(compatible; ...)" part now goes first, so the name is kept: "(compatible; meta-webindexer/1.1; +https://...". It is still 80 characters. Browsers and scripts are stored exactly as before. Entries already stored stay as they are.
* SiteAuditBot's addresses resolve under bot.semrush.com, and VisionHeight documents scan.visionheight.com, but neither is used to verify yet: Semrush doesn't document its hostname, and no VisionHeight address in the log was stored in full. Recognising VisionHeight now is what starts keeping its full address.

= 1.61.1 - 2026-10-06 =
* Fixed: the NLWeb `/ask` endpoint now understands NLWeb protocol v0.54, the format NLWeb's own server uses, where the question is sent as `{"query": {"text": "..."}}`. Those requests got a "missing query" error before. They now get a v0.54 answer: an `Answer` with the matching pages as schema.org objects, a `Failure` for errors, and v0.54-style events when they ask for streaming. Requests that send `query` as text keep getting the same response as before. `/openapi.json` now documents both request formats, the question parameter, and that `/ask` can answer as an event stream.

= 1.61.0 - 2026-10-06 =
* New: llms.txt stays under 30,000 characters. When the root index would be longer, sections that already have their own scoped index (like `/media/llms.txt`) are shortened to one line linking to that index, largest first, until it fits. Nothing is dropped. The `mmsar_llms_txt_budget` filter changes the limit, or turns it off with 0.
* Fixed: Markdown versions of posts and pages now open with the title as a heading (`# Title`). WordPress renders the title outside the post content, so the body started straight in on the first paragraph, and readers that skip frontmatter saw a document with no title. Stored versions update when a post is saved, or all at once with Regenerate All. llms-full.txt, which already prints each title, does not repeat it.

= 1.60.0 - 2026-10-05 =
* Fixed: the Schema Map at `/schema-map.xml` now follows NLWeb's Schema Feeds spec. It used a format of its own that a reader following the spec could not read, and it listed `llms-full.txt` and `/ask`, which are not schema feeds. It now lists your RSS feed, with its type written both as the spec's `sf:contentType` element and as the `contentType` attribute NLWeb's own crawler reads, so either can use it. llms.txt already points agents to llms-full.txt, and `/ask` is now listed with your other endpoints in llms.txt and the API catalog. Before this, the Schema Map was the only place that pointed to it.
* New: when Yoast SEO's schema aggregation endpoint is on, robots.txt gets a second `Schemamap:` line for Yoast's map at `/schemamap.xml`, which lists its schema.org feeds per post type. Yoast stopped adding that line itself in version 27.5, so crawlers starting from robots.txt couldn't find those feeds.
* New: a "List the Schema Maps in robots.txt" checkbox under the NLWeb toggle, on by default. Google Search Console reports the `Schemamap:` line as "Syntax not understood". Google ignores the line, so crawling isn't affected, but you can switch it off if you'd rather not see the warning. The maps stay available either way.
* Changed: a `Schemamap:` line another plugin already added no longer stops this plugin from adding its own. Developers: `mmsar_schema_map_feeds` entries now take a `content_type` (old RSS entries still work), and the new `mmsar_schemamap_urls` filter adds maps to robots.txt.

= 1.59.0 - 2026-10-05 =
* New: calls to the MCP server have their own Surface filter on the Agent Log screen, "MCP calls", and their own `mcp` category in the `get-agent-log` ability, so you can see whether anything uses the tools and not just finds them. They used to be counted under Agent documents, where one MCP session wrote several rows against one row per document, so the Agent documents count now reads lower, for earlier dates too. The MCP description files (mcp.json and the server card) stay under Agent documents.
* Fixed: the "MCP calls" filter now shows every MCP call its count includes. Some recorded in early September 2026 were filed as browser traffic, which the log hides by default, so the count said 158 and the list showed 146. A browser never makes an MCP call, so these now show whatever they were filed as, like WebMCP calls.

= 1.58.1 - 2026-10-05 =
* Updated: the bundled crawler IP lists, re-fetched from every operator on 2026-10-05. Anthropic added two ranges and OpenAI 27, and OpenAI withdrew three (`172.182.204.0/24`, `172.182.214.0/24`, `172.182.215.0/24`); no request in the log this was tested on came from those three. Every other operator's list was unchanged.
* 1.58.0 was not released on its own and ships inside this version.

= 1.58.0 - 2026-10-05 =
* New: 13 more bots are recognised by the agent log, each with a category. Verified by reverse DNS: IbouBot (Ibou, search engine), Baiduspider (Baidu, search engine), coccocbot (Cốc Cốc, search engine), FindFiles (file search engine), Iframely (link previews, other) and crawl-engine (a European search engine's crawler, search engine). Verified against the operator's published IP list: Amzn-SearchBot (Amazon's search crawler for Alexa and similar, AI search). Recognised but not verifiable: IsonSearchBot (search engine), Website-Toolkit (SEO tool), LivelapBot (other), the Rank Math and WPMU DEV broken-link checkers (SEO tools), and AgentReadyScanner (Elementor's agent-readiness scanner, scanner).
* Amazon publishes Amzn-SearchBot's list as single cloud addresses, which change. If Amazon starts using a new one before the plugin is updated, its requests read "Spoofed" until then. The `mmsar_agent_log_verify_ranges` filter can add an address without waiting. Amzn-SearchBot is never judged against Amazonbot's hostnames, and the other way round.
* FindFiles, crawl-engine and AgentReadyScanner are only recognised when the user-agent also names their operator (findfiles.net, creasource.dev, github.com/elementor), because the names alone are generic or easy to copy.
* The two broken-link checkers run inside WordPress plugins on the server of a site that links to yours, so recognising them keeps a web host's address, not a reader's.
* Not retroactive: from this release, page views from these bots keep their full address. Earlier entries from the seven verifiable bots that were stored with a full address can be settled with the Re-check button on the Agent Log screen. Earlier entries from the other six keep "Unclaimed" but now show their category.
* New: `/.well-known/webmcp.json`, also at `/.well-known/webmcp`, lists the tools your pages register through WebMCP, with each tool's name, description and input, the script that registers them, and a link to the MCP server card. Served only while WebMCP is on, and on by default then, with its own switch ("WebMCP tool list (webmcp.json)"). No specification defines this file; it is generated from the same source as the page, so it can't drift from what a page offers. Requests for it are logged as an agent document, `webmcp.json`, shown in the Agent Log's default view even when a browser made them, and it is listed in the api-catalog, the Agentic Resource Discovery catalog and llms.txt.
* For developers: `/.well-known/webmcp.json` can be changed with the `mmsar_webmcp_manifest` filter. The `mmsar_mcp_server_card` filter now also reaches the tools WebMCP lists and registers, because both are read from the server card.
* New: an Agent Log Summary finding for WebMCP use. When agents in visitors' browsers call your WebMCP tools three times or more in 30 days, the Summary says how many calls, from how many networks, which tools, which pages they read and what they asked about, and how often webmcp.json was fetched, with a link to those rows. Silent below that, so your own test call does not show up as use.
* New: WebMCP calls have their own Surface filter on the Agent Log screen, "WebMCP calls", and their own `webmcp` category in the `get-agent-log` ability. They used to be counted under Agent documents. Older rows move too, since the category is worked out when the log is read. Requests for webmcp.json stay under Agent documents.
* Fixed: a crawler whose hostname was right but did not resolve when checked, which is what a DNS timeout looks like, was marked "Spoofed" and never checked again. It now reads "No DNS" and is retried, like a missing reverse record. A hostname under someone else's domain, or one that resolves to a different address, is still "Spoofed". Entries already marked "Spoofed" are not changed.

= 1.57.0 - 2026-10-04 =
* New: WebMCP (off by default, needs the MCP server). Pages offer the MCP server's read-only tools to an AI agent working in the visitor's browser, through `document.modelContext`, so it can search the site, list content, read a page (the one it is on, by default) and get an overview. The tools are read from the server card and every call goes to the MCP endpoint, so nothing is implemented twice. A small inline script checks for the API and stops in browsers without it; where it exists, the bridge script loads from a versioned path. Calls are logged under their own surface, `WebMCP JSON-RPC`, with the caller's address shortened to its network, because the caller is a person's browser. They appear in the Agent Log's default view, unlike other browser rows.
* New: a WebMCP settings section, with the current status, the tools a browser gets, and a field for origin-trial tokens. Each token is checked when saved (right site, WebMCP trial, not expired, not third-party) and printed as an `origin-trial` meta tag on every page, whether or not the bridge is on, since a token serves any WebMCP tools on the site. Site Health warns when WebMCP is in use and its token is missing or expires within 14 days.
* Changed: the MCP server card lists each tool's annotations.

= 1.56.0 - 2026-10-04 =
* New: MCP `list_content` and `search_content` take an optional `topic`, the slug of a category, tag or other public taxonomy term attached to the content types the plugin serves. A slug shared by several taxonomies matches all of them. An unknown slug returns an error that lists the site's topics instead of an empty result. New filter `mmsar_mcp_topic_taxonomies`.
* New: `get_site_overview` has a `topics` section listing the 40 most-used topics with their slugs, so an agent can find what to pass as `topic`.
* New: the Agent Log records what an MCP tool call asked for, not only which tool. A content type, a topic, the page `get_content` served (stored as its path, never as typed) and the overview sections are stored only after they match something on the site. They appear under the detail on the Agent Log screen, in the visit view, in a new `arguments` column at the end of the CSV export, and in the `get-agent-log` ability. Two calls to one tool asking for different things are now two entries. The log table gains a column (schema version 7) on update.
* New: an option to store what agents search for through the MCP server (Settings > Agent-Ready > Agent Request Log). Off by default. Anything that looks like an email address or a phone number is replaced before storage, and each query is kept to 300 characters.
* New: suggested privacy-policy text for the Agent Log under Settings > Privacy, which mentions search terms only when that option is on.

= 1.55.1 - 2026-10-04 =

* Changed: on the Agent Log Summary, information cards are marked FYI (was "What it means"), and both card labels are now coloured badges.
* Changed: clearer wording when no visitors from AI assistants have been counted yet.

= 1.55.0 - 2026-10-01 =

* New: pages marked noindex in Yoast SEO or Rank Math are left out of llms.txt, llms-full.txt, the OKF indexes, MCP search and list, and NLWeb. Their `.md` URLs keep working. On by default, with a switch under Markdown Endpoints, and a `mmsar_post_is_noindex` filter for other SEO plugins.
* New: IndexNow, off by default. Tells Bing and the other IndexNow engines when a page is published, changed, unpublished or moved. Skipped when another plugin already submits. This is the plugin's first and only contact with an outside service, described under External services.
* New: the Agent Log opens on a Summary of what the last 30 days mean, grouped under three questions: Am I being read? Am I being cited? What's broken or being ignored? Each finding says what it means or what to do and links to the rows behind it. The top finding also appears on the dashboard widget, and a read-only Get Agent Insights ability returns them for agents. The list and Journeys views are one tab across.
* New: decline AI training crawlers, off by default. Writes `Disallow: /` for crawlers that collect for model training and leaves AI search and assistant crawlers allowed.
* New: count visitors sent by AI assistants, off by default and part of the agent request log. Shows which assistants send people and where they land, on the Agent Log screen. Stores daily counts only, nothing about the visitor. Adds a small script to your pages, which sends one request only when the visitor came from an assistant.
* Changed: the Cloud network signal on the Agent Log now covers scripts and other HTTP clients too, not only browsers. An unnamed tool such as axios or curl running on AWS or Google Cloud now shows as coming from that provider, which tells a hosted service from someone running a script on their own connection. Named crawlers are not included. It works on entries already in the log.

= 1.54.0 - 2026-09-29 =

* New: eight more bots are recognised by the agent log, each with a category. Verified against the IP list each operator publishes: KnownGood-Verifier (Known Good's agent-readiness checker, scanner) and Inoreader (feed reader, other). Recognised but not verifiable: CaelLabSearchSpider (CaelLab, search engine), SEOJuice-SearchBot (SEOJuice, SEO tool), and Dataprovider.com, Feedly, Miniroll and Quest (other).
* Known Good publishes a single address. It is bundled like any other range list, so if Known Good moves before the plugin is updated, its requests would read "Spoofed" until then. The `mmsar_agent_log_verify_ranges` filter can add a new address without waiting.
* Quest is only recognised when its user-agent also names qwertious.org. "Quest" on its own is a common word, and it already appears inside Friendica's and python-requests' user-agents.
* Dataprovider.com documents reverse DNS, but the one full address seen so far had no reverse record, so it is recognised and not verified. Its user-agent has no bot keyword, so its page views were filed as a script or fetch tool before this release. They are now filed as a declared crawler.
* Not retroactive: from this release, page views from these bots keep their full address instead of being reduced to the network. Earlier entries keep the address they were stored with. Earlier entries from KnownGood-Verifier and Inoreader can be settled with the Re-check button on the Agent Log screen. Earlier entries from the other six keep "Unclaimed" but now show their category.

= 1.53.1 - 2026-09-28 =

* New: Settings > Agent-Ready has "Summary in Frontmatter", with a checkbox each for the excerpt and the meta description. Both are on by default, and sites updating keep both. If you write meta descriptions in an SEO plugin, you may want to turn the excerpt off, since it repeats the opening of the text. The settings page warns if a change would leave markdown with no summary line. Press Regenerate All after a change.
* Fixed: excerpts in the frontmatter could be about 100 words or the site's own length, depending on where the markdown was rebuilt. WordPress 7.0 sets the excerpt length to 101 words on every admin screen, so Regenerate All and classic-editor saves wrote long excerpts, while block-editor saves wrote the site's length. The site's own length is now used everywhere. Press Regenerate All to even out existing markdown.

= 1.52.1 - 2026-09-28 =

* Readme updated for 1.52.0. No code change.

= 1.52.0 - 2026-09-28 =

* New: the markdown frontmatter includes the post's meta description as `description:`, after `excerpt:`, when Yoast SEO has one. It is read through Yoast's own API, so descriptions produced by a content-type template are included, with their variables filled in. With no description, the key is left out; the excerpt is unchanged.
* A description edited in Yoast reaches the markdown in the same save. Yoast stores its SEO data after WordPress's usual save point, so the plugin also listens for Yoast finishing and updates the markdown if the description changed.
* New for developers: `mmsar_frontmatter_description` filters the description, for Rank Math, All in One SEO, SEOPress or any other source. `description` is now one of the protected keys the `mmsar_frontmatter` filter cannot set.
* Press Regenerate All after updating to add descriptions to existing markdown.

= 1.51.1 - 2026-09-28 =

* Fixed: backslashes were stripped from the stored markdown. WordPress removes them when saving post meta, so the escaped quotes in frontmatter values and the backslashes in inline code were lost between conversion and storage, which could leave the frontmatter invalid. They are now kept. Press Regenerate All under Settings > Agent-Ready to repair existing markdown; posts are also repaired the next time they are saved.

= 1.51.0 - 2026-09-28 =

* New for developers: the `mmsar_frontmatter` filter adds fields to the YAML frontmatter of every markdown version. It receives an array of extra fields and the post, and returns the array; the plugin writes and escapes the YAML. Values can be a string, a number, true/false, or a flat list of strings.
* The plugin's own frontmatter keys cannot be overridden or removed through the filter. Invalid keys, nested arrays and empty values are skipped, and line breaks inside values become spaces, so a bad field never breaks the document.
* Existing markdown is not rewritten until a post is saved or Regenerate All is pressed.

= 1.50.0 - 2026-09-24 =

* New: nine more bots are recognised by the agent log, each with a category. Verified by reverse DNS: Qwantbot (Qwant, search engine), DataForSeoBot (DataForSEO, SEO tool), LohiSoftBot (LohiSoft, search engine) and PoweredByBot (Keywords Everywhere's PoweredBy profiler, SEO tool). Recognised but not verifiable: DomainStatsBot and QlyzeBot (SEO tools), MapTheNetBot and Micro.blog (other), and Amazon Quick's web crawler (AI assistant).
* DomainStats documents reverse DNS, but on the addresses seen so far its hostname resolves back to only one of the three, so verifying it would call its own crawler a forgery. It is recognised only, until the operator's DNS covers every crawl address.
* PoweredByBot is only recognised when its user-agent also names keywordseverywhere.com, because "PoweredBy" on its own is a generic word.
* Amazon Quick is shown as "Amazon Quick (amazon-Quick-on-behalf-of)". Its user-agent carries a per-customer identifier, which is not kept in the label.
* Not retroactive: from this release, page views from these bots keep their full address instead of being reduced to the network, which is what makes verification possible. Earlier entries keep the address they were stored with. Earlier entries from the four verifiable bots that were stored with a full address can be settled with the Re-check button on the Agent Log screen. Earlier entries from the other five keep "Unclaimed" but now show their category.
* Amazon Quick fetches pages through a headless browser, so its page views were filed as Browser before this release. They are now filed as a declared crawler.

= 1.49.0 - 2026-09-23 =

* Changed: robots.txt is no longer counted as an HTML page view. WordPress serves its robots.txt through the same path as a page, so every fetch was being logged as one, which inflated the page-view side of the comparison the log exists to make. It now has a surface and a category of its own. Entries logged before this release as a page view of /robots.txt are counted under robots.txt too, without being rewritten, so the numbers are consistent across the whole log. A robots.txt file that exists on disk is served without WordPress and cannot be logged.
* New: feeds are logged. Until now the agent log skipped them entirely, so feed readers only ever appeared on the rare occasion they fetched a page. Every feed WordPress serves is counted — the main feed, comment feeds, and category, tag and author feeds, in RSS and Atom — including polls that found nothing new (304 Not Modified). A feed request that another plugin redirects, such as Yoast's feed cleanup, is not logged, because no feed was served. Each entry records which feed it was, by its path, never the search term of a search feed.
* New on the Agent Log screen and in the `get-agent-log` ability: robots.txt and Feeds surface categories, neither of them an agent document or a page view. The ability's `surface` filter and `surface_categories` counts gain `robots` and `feed`.
* Both are logged whenever the log is on, whatever the page-view setting, like every other machine-readable file the log sees.
* Privacy: a feed read in a browser or a desktop reader is stored at network level, like a page view. A self-hosted reader such as Miniflux keeps its full address only when it runs on a cloud-provider network.
* Also: /favicon.ico is no longer logged as a page view on sites without a favicon file.

= 1.48.0 - 2026-09-23 =

* New: three signals for browser-shaped traffic in the agent log. An agent driving a real browser sends exactly what a person's browser sends, so until now it was filed as a browser, the population every share is measured against. The signals are evidence about that population; none of them is a verdict, and none moves a row out of the browser count.
* Signed: the request carried a Web Bot Auth signature (HTTP Message Signatures, RFC 9421) and named the operator it claims to come from, as cloud browser agents such as ChatGPT agent do. The signature is recorded, not checked, so the screen says "claims". Checking it would mean fetching each operator's keys from its own server, which this plugin does not do.
* Cloud network: the request came from a published AWS, Google Cloud, Azure, Oracle, DigitalOcean, Linode or Vultr address range. Browser agents that run in the cloud arrive this way, and so do some people on VPNs and corporate security proxies, so it describes the network, not the visitor. Cloudflare WARP, iCloud Private Relay and home and mobile networks are not in the list. It is worked out from the stored address when the log is read, so it also covers entries logged before this release. The ranges are bundled with the plugin, and their capture date is shown beside the signal.
* Came from a link here: the request followed a link on the site, judged from the Referer. Only yes or no is kept.
* What none of these can see: an agent that runs inside the person's own browser, such as Claude for Chrome or Perplexity Comet. It sends no signature, uses the person's own network and follows links like a person. The screen and the ability say so.
* New on the Agent Log screen: a Signals filter and column. Ticking a signal includes browsers even when Client is left at its default. The CSV export gains `signature_agent`, `same_site` and `cloud_network` columns, appended at the end.
* New in the `get-agent-log` ability: a `signals` block with counts per client type and the operators signed requests claimed, a `signals` object on each entry, and a `signal` filter.
* Privacy: a person who follows a link on the site to one of the agent files, such as the footer llms.txt link, now has their address reduced to its network, like a page view. The readme has a new privacy section setting out what the log keeps about people.
* Corrected: the page-view setting said rows never store the address a visitor typed. They have stored it as requested, query string included, since 1.27.0, so a search on the site is recorded as typed. The setting now says so; nothing about what is stored has changed.
* Fixed: IPv6 addresses with a zero group in their first half were stored wrongly when reduced to their network. 2001:db8::1 was stored as "2001:db8::1::", which is not an address and kept part of the interface ID it was meant to drop. The reduction now always produces a valid network address. Entries already stored that way are not changed.

= 1.47.1 - 2026-09-23 =

* Removed: agent log entries are no longer copied into the Activity Log plugin. The copy dated from before the log had its own table and screen, carried less than the Agent Log screen shows, and passed full IP addresses — including for entries this log stores only at network level, and on sites where Activity Log was set not to collect IP addresses at all. On some hosts it never ran, because Activity Log's API is not loaded on front-end requests.
* Copies already written to Activity Log are not touched. They belong to that plugin, and can be cleared from its own screen.

= 1.47.0 - 2026-09-23 =

* Fixed: Claude Code sessions are no longer reported as forged. Claude Code, including the Claude desktop app's Code tab, fetches pages from the user's own machine and still identifies as Claude-User, with a `claude-code/<version>` token in the user-agent. A request from someone's own machine can never come from Anthropic's published IP ranges, so every one of those sessions read Spoofed. On the site this was found on, they were the most engaged agent traffic in the log: reading post after post, asking for markdown, and fetching llms.txt, openapi.json and the Agent Skills index.
* New: an identity verdict, User-run client, for a crawler name sent by software running on a person's machine. It is neither Verified, because nothing can confirm it, nor an accusation. A Claude-User claim without the token, from outside Anthropic's ranges, is still Spoofed, and a server-side Claude-User fetch from Anthropic's ranges is still Verified.
* Changed: Claude Code's requests are logged as "Claude-User (claude-code)" and stored against the network rather than the full address, on every surface, because the address is a person's and there is nothing to verify against it.
* Not retroactive. Earlier versions stored every Claude-User request under the bare name and did not keep the token, so Claude-User entries logged before this release that read Spoofed may include Claude Code sessions, and cannot be told apart now. The Agent Log screen and the `get-agent-log` ability say so beside the count.
* New in the `get-agent-log` ability: a `client` verdict, count and filter value.
* ChatGPT-User and Perplexity-User are unchanged. Nothing shows their clients fetching from user machines, and every failed entry under those names that has been examined was a real forgery.

= 1.46.1 - 2026-09-22 =

* Changed: a request whose `Accept` header weights markdown equally with HTML now gets markdown. `text/markdown, text/html, */*` names markdown, which no browser ever does, and gives it the same weight as HTML. Until now that tie went to HTML. On a host whose edge converts pages to markdown, the agent then got the edge's version, with the site's navigation in it, instead of the plugin's clean one. What protects visitors is unchanged: markdown must be named explicitly, and a wildcard never counts towards it.
* The same rule now decides the Markdown body of an agent-recoverable 404, so a client that gets markdown for a page gets it for that page's 404 too. JSON 404s keep the stricter rule, where a tie still goes to HTML.
* Changed: the Agent Log labels for HTML page views that mentioned markdown now say why markdown was not served. "Wanted markdown" means markdown won but the page has no markdown version, such as an archive or a post type that is not enabled. "Accepts markdown" means markdown was named but HTML was preferred. Entries recorded before this release keep the old "asked for markdown" label.

= 1.46.0 - 2026-09-22 =

* New: 11 more crawlers are recognised, each with a category. Verified by reverse DNS: CensysInspect (scanner), l9scan from LeakIX (scanner), archive.org_bot from the Internet Archive (other) and YandexBot (search engine). Verified against the operator's published IP list: Cortex Xpanse from Palo Alto Networks (scanner). Recognised without a verification method, so they read as Unverifiable: AgentTrustBot (scanner), fyndbot (search engine), TheWebReport (other), ntu-sa-crawler (other), YaK from Linkfluence (monitoring) and um-LN from Ubermetrics (monitoring).
* Cortex Xpanse's user-agent is a sentence with no product name in it — "Hello from Palo Alto Networks, find out more about our scans in…" — so it is matched on the operator's name and shown in the log as "Cortex Xpanse (Palo Alto Networks)".
* YaK and um-LN are short tokens, so each is only recognised when the user-agent also names its operator's domain, the same guard LinkupBot and SSI-Nutch have. Without it, YaK would have matched names like "Kayak". Entries logged before this release still match, including ones whose stored label was cut at 80 characters.
* AgentTrustBot documents reverse-DNS verification under agenttru.st, and was deliberately left unverified. The address it actually called this site from is on the operator's own published list and does not resolve under agenttru.st, so following the documentation would have called its genuine crawler a forgery.
* Recognising a crawler means its page views are stored with the full address rather than reduced to the network. That applies from now on. Entries already stored at network precision stay that way — which includes every earlier Cortex Xpanse and um-LN entry, because neither user-agent looks like a bot's.
* Existing entries for the five verifiable crawlers get their verdict when you press Re-check on Settings > Agent Log. The six recognise-only crawlers pick up their category straight away but keep the Unclaimed verdict they were logged with, since there is nothing to check them against.

= 1.45.1 - 2026-09-14 =

* Fixed: unrecognised callers are no longer all recorded under the same label. The Agent column showed page after page of identical "Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like" rows, and they were identical in the database rather than only on screen. An unrecognised user-agent was stored as its first 80 characters, which in a browser user-agent is entirely boilerplate — the version and product that tell two callers apart come after it. On one site a single label covered 725 requests from 339 different addresses.
* The shared boilerplate is now removed before the label is shortened, so what gets stored is the part that actually varies.
* This stores less than before, on purpose. Keeping more of the string, or recording a made-up browser signature, would make ordinary visitors more distinguishable from each other — and ordinary page views are recorded here as a denominator, not as subjects, which is the same reason their addresses are stored as a network rather than in full. The operating system is kept because it says something real, and a crawler name inside a user-agent comment is never touched, so a bot recognised in a later release still matches entries stored before it.
* Not retroactive: entries already recorded keep the label they were stored with.

= 1.45.0 - 2026-09-14 =

* New: FeedBurner and Feedbin are recognised, categorised as feed readers alongside Miniflux. Recognition labels their requests and, more importantly, keeps their addresses in full instead of reducing them to a network.
* Neither can be verified and neither gets a verification entry. Feedbin publishes no IP ranges or hostname convention. FeedBurner's requests do come from Google and resolve under the hostname mask Google documents for its user-triggered fetchers, but Google's published list of fetcher names does not include FeedBurner — and a convention documented for an operator's other crawlers is not a promise about this one.
* Recognising now and verifying later is deliberate. An address reduced today can never be checked against a list published tomorrow, while a hostname suffix can be added whenever an operator documents one.
* WhatsApp was checked and deliberately not recognised. WhatsApp requests arrive from residential broadband rather than from Meta, because WhatsApp builds link previews on the sender's own device — so those rows are a person sharing a link, and their phone fetching the page. Recognising the name would store that person's full IP address, which is what network-level storage exists to prevent.
* Twitterbot is unchanged and still reads Unverifiable, correctly: X publishes no verification method and its requests arrive from shared CDN addresses.

= 1.44.1 - 2026-09-14 =

* Fixed: rows showing who was behind a forged crawler identity no longer read "spoofed by Mozilla". The name was being read from the wrong part of the user-agent — the first token before a slash, which is Mozilla for almost every crawler, since most write themselves as Mozilla/5.0 (compatible; SomeBot/1.0; +https://example.com/bot). The real name was being thrown away.
* The name is now taken from the part of the user-agent that identifies the operator: the token containing bot, crawler, spider or scraper, or else the host of the self-identification URL the crawler publishes.
* Where a user-agent contains neither, no attribution is shown. A guessed name is worse than a blank, and a blank already means nothing explains that row. Which rows can be attributed is unchanged — a verified crawler is never named as the author of someone else's forgery.

= 1.44.0 - 2026-09-14 =

* New: PetalBot and YouBot are now verified instead of reading as Unverifiable. Every recognised crawler without a verification method was re-checked against the operator's own current documentation, after CCBot in 1.42.2 showed that "publishes no method" can go out of date.
* PetalBot is verified by reverse DNS only, since Huawei publishes no IP ranges. Huawei documents two hostname suffixes, petalsearch.com and aspiegel.com, and both are accepted.
* YouBot publishes both an IP range and a reverse-DNS convention, so the range is checked first and a miss falls through to the hostname check rather than deciding.
* Verification immediately told a real YouBot from a forged one: the same name arrived both from You.com's published range and from a Google Cloud address that was also claiming to be a different AI crawler in the same window. Both previously read Unverifiable.
* Four crawlers were checked and deliberately left as Unverifiable, because their operators publish no method that can be used safely: MJ12bot, SemrushBot, meta-externalagent and Bytespider. Some do have working reverse DNS on some addresses, but the convention is not documented by the operator — using it would verify those and wrongly accuse every genuine caller without it of forgery.
* Existing PetalBot and YouBot rows keep their old reading until you press Re-check on Settings > Agent Log. A verdict is cached for a week and the log cannot tell that the plugin has learned a new operator.

= 1.43.0 - 2026-09-14 =

* New: Googlebot, bingbot and Applebot are recognised. All three already had a reverse-DNS verification method and a crawler category in this plugin; they were missing from the one list that decides whether a caller's address is kept. Nothing about them was ever unrecognised except that.
* What that cost: every page view from the three largest search crawlers on the web was stored against a network rather than an address, so none of it could ever be verified — and under the "Page views from recognized crawlers only" setting, none of it was recorded at all. If you use that setting, expect Googlebot, bingbot and Applebot to appear in the log for the first time after this release.
* Changed: any caller the log reads as a crawler now keeps its full address, even when this release has never heard of its name. Previously that depended on the name already being on the recognised list, which is a list that grows — so a crawler's page views were stored at reduced precision right up until the release that learned its name, and those rows can never be verified afterwards. Reduction is not reversible.
* This is the LinkupBot case, and it is worth stating plainly. LinkupBot arrived in August announcing `bot@linkup.so` in its user-agent. It was recognised weeks later, and Linkup publishes a single address to verify against. By then 303 of its page views were on file as a network, against a `/32` they could no longer be tested against. Those rows read Unverifiable, and that is a fact about this log rather than anything about Linkup.
* Human traffic is unaffected. The decision runs through the same client-type detection the log already uses, which tests browser shapes — `Sec-Fetch-Mode: navigate`, `Sec-Fetch-Dest: document`, `Sec-CH-UA` — before it looks at the name. A phone browser sends those, so a device whose model name happens to end in "bot" is read as a browser and keeps the reduction. An agent driving a headless browser also keeps it, being indistinguishable from a reader.
* Not retroactive, and it cannot be. Rows already stored at network precision stay that way; a re-check reads them as Unverifiable rather than judging an address the log no longer holds.

= 1.42.2 - 2026-09-14 =

* New: CCBot gets its own group in robots.txt, alongside GPTBot, ClaudeBot and the rest — an explicit `Allow: /` and the site's Content-Signal line, which by default declares `search=yes, ai-input=yes, ai-train=no`. CCBot is Common Crawl's crawler, and it is the plainest training case of the list: Common Crawl trains nothing itself, it publishes the corpus other operators train on, so a page it collects reaches models this site will never see a request from. Naming it is the one place the site can state its terms to all of them at once.
* This declares, it does not block. Content-Signal is an emerging convention and no crawler is known to honor it yet, CCBot included. If you want Common Crawl kept out rather than told your terms, add `User-agent: CCBot` and `Disallow: /` in the extra robots.txt directives box under Settings > Agent-Ready — Common Crawl does honor a Disallow. The plugin writes no Disallow of its own, deliberately: what an AI crawler may do with your content is your call, not the plugin's default.
* CCBot is now verified rather than read as Unverifiable. Common Crawl publishes both methods — a range file at `index.commoncrawl.org/ccbot.json` and forward-confirmed reverse DNS under `crawl.commoncrawl.org` — and this release uses both. CCBot was already recognised and categorised as AI training; what it had no way to do was prove it was CCBot, which on a training crawler is the identity most worth forging. Common Crawl says so itself: it is aware of crawlers falsely identifying as CCBot and asks that the user-agent be verified.
* Reverse DNS is IPv4-only here, by Common Crawl's own statement, so the bundled prefixes carry the published IPv6 `/56` and that list is the only evidence an IPv6 caller can be settled by.
* Both methods together also absorb a stale range file. The bundled ranges age, and a prefix added after capture otherwise reads as `failed` — this plugin's one accusatory verdict. For an operator that documents rDNS too, a range miss falls through to the reverse lookup instead of deciding. Captured 2026-09-14; the upstream file's own creationTime was 2026-08-11.
* Existing CCBot rows do not re-decide themselves. A verdict is cached for a week and the log cannot notice that the plugin has learned a new operator, so rows already recorded as Unverifiable keep reading that way. They now appear in the Re-check button's count on Settings > Agent Log — pressing it discards the cached verdicts and re-runs them.

= 1.41.0 - 2026-09-14 =

* New: every recognised crawler carries a category — AI training, AI search, AI assistant, search engine, SEO tool, monitoring, scanner, or other bot. The Agent Log shows it under each agent name in the list and in Journeys, and a new Crawler type filter separates AI traffic from search and SEO traffic. Categories are assigned by what the operator documents that specific bot doing, not by the operator's business overall.
* The category is worked out when the log is read, never stored, using the same matching that decides the identity verdict. Entries logged before a crawler was recognised — stored as its raw user-agent — are categorised too, and a category can be corrected in a later release without touching the table.
* New in the `get-agent-log` ability: `crawler_category` on every entry and `by_agent` row, a `by_crawler_category` breakdown with verified and failed counts per category, and a `crawler_category` input filter (`ai` selects all three AI categories).
* New: 27 more crawlers are recognised. Verified by reverse DNS: AhrefsBot, Barkrowler. Verified against the operator's published IP list: SeznamBot, MojeekBot, SERankingBacklinksBot, DuckDuckBot, ShapBot, SofyaBot. Recognised without a verification method, so they read as Unverifiable: PetalBot, ExaSearchBot, SemrushBot, MJ12bot, AwarioBot, Screaming Frog SEO Spider, PublicWWWBot, mwmbl, trendictionbot, Pandalytics, Google-CloudVertexBot, OraBot, EtherdeckBot, LyonlBot, Miniflux, Twitterbot, facebookexternalhit, Slackbot-LinkExpanding.
* Recognising a crawler means its page views are stored with the full address rather than reduced to the network, which is what makes verifying it possible. That applies from now on; entries already stored at network precision stay that way, and a re-check reads them as Unverifiable rather than judging an address it no longer has.
* The page-view setting's middle option now says "recognized crawlers" rather than "AI agents", because it covers every named bot.
* Fixed: the `get-agent-log` ability failed its own output check whenever the returned page included an entry not yet identity-checked, because `verified_at` is empty for those and the schema only allowed a string.

= 1.40.0 - 2026-09-14 =

* New: an Open Knowledge Format (OKF v0.2) bundle at /okf/. Publishes this site's content as a browsable tree of typed Markdown "concept" files — one per published post/page, each with YAML front matter (type, title, description, resource, tags, modified) — plus a per-post-type index and a root index, so an agent can ingest the whole corpus in one pass instead of scraping page by page.
* Reuses the same Markdown already generated for the .md URLs; nothing is converted twice. Deliberately does not ship the spec's optional packaged .tar.gz archive or a references/ directory — the first adds real generation cost for a convenience nothing here requires, the second exists to mirror externally cited standards that ordinary post content doesn't have.
* New: /okf/log.md, a change log generated from each concept's own last-modified date (newest first, 200 most recent) — not a hand-maintained editorial log, since WordPress content has no such thing to draw from.
* Advertised from /llms.txt and the Agentic Resource Discovery catalog, the same way llms-full.txt is — not from a Link header on every page, to avoid saying it twice.
* New feature toggle: OKF bundle, on by default like the plugin's other document-only features.

= 1.39.0 - 2026-09-14 =

* New: a TDMRep reservation header. Sends `tdm-reservation` on every response — `1` if you reserve the right to object to text and data mining of your content, `0` if you don't — which is the machine-readable form the EU's Copyright in the Digital Single Market Directive (Article 4) requires for that reservation to actually count; without it, mining is permitted by default. It is a legal notice, not a technical block: it stops no request.
* The reservation value is not a new setting to configure. It is derived from the existing AI Train answer in Content Signals, because the two conventions answer the same underlying question for two different audiences, and stating one thing in one and the opposite in the other is a contradiction with no good resolution. Set AI Train and both now agree automatically.
* New: an optional Policy URL setting. Sent as a `tdm-policy` header alongside the reservation, and only alongside an actual reservation, so a would-be licensee has somewhere to ask rather than just a closed door.
* New feature toggle: TDM reservation (TDMRep), on by default like the plugin's other document-only features — it changes no existing response body, only adds headers.

= 1.38.0 - 2026-09-14 =

* New: SSI-Nutch is recognised in the Agent Log. SSI (ssi.inc) runs a broad web crawler built on Apache Nutch. Until now its requests were logged as ordinary page views, which had a cost beyond the label: an unrecognised crawler's page views are stored against the network rather than the full address, so the evidence needed to identify it was being discarded on every visit and cannot be recovered afterwards. Recognising the name is what stops that.
* Recognition here is not endorsement, and the log says so. SSI publishes no IP ranges and no reverse-DNS convention, so there is nothing to check a claim against: requests under this name reach Unverifiable — a claim was made and this plugin cannot settle it — and never Verified. That is the same standing CCBot has had since it was added.
* The name is guarded by a disclosure requirement, as LinkupBot is: SSI is a generic initialism and Nutch is an off-the-shelf crawler anyone can run, so the name alone is cheap to wear. A user-agent claiming it is only recognised when it also discloses ssi.inc; one that does not is logged as an unrecognised self-declared crawler and is never accused of anything.
* No robots.txt group was added for it. The crawler groups this plugin writes state a site's Content Signals to operators it has decided to address by name, which is a policy choice rather than a consequence of recognising a crawler in the log. The two lists are deliberately separate.

= 1.37.3 - 2026-09-14 =

* Identity checks can no longer run the request past PHP's time limit. A verification pass was bounded by a fixed 20-second budget tested only *after* each lookup returned — so the next lookup was always allowed to start, and a reverse-DNS call against an address that does not resolve blocks for seconds. A pass measured here took 32.8 seconds against that 20-second budget. Most shared hosts stop a request at 30 seconds, and being stopped is a fatal: the blank "critical error" page rather than a slow screen.
* The budget is now derived from the host's own limit instead of being a fixed number. It subtracts the time the request has already spent rendering the page, since it is the total that gets stopped and not the pass, then keeps half of what remains — leaving room for a lookup still in flight and for the response itself. A host with no limit, which includes WP-CLI, keeps the full budget. The budget is only ever reduced, never raised.
* A pass also stops while there is still room for another lookup as slow as the slowest one it has seen. The reserve is measured rather than assumed, because resolver latency belongs to the host and the addresses, not to this plugin. Where slow lookups recur it ends a pass roughly one lookup early; where every lookup is fast it reserves nothing and the whole budget is still used. It cannot anticipate a first, isolated stall — that case is what the budget cap above exists for.
* Whatever a pass does not finish stays pending and is picked up by the next one, exactly as before. No verdict is skipped, only deferred.

= 1.37.2 - 2026-09-13 =

* Fixed a regression in 1.37.1 that stopped LinkupBot verifying at all. 1.37.1 applied the LinkupBot disclosure requirement when identifying a stored log entry. That was right for entries holding a raw user-agent, and wrong for the ones holding the crawler's canonical name: a recognised request is stored as just LinkupBot, and asking whether that contains linkup.so answers no — so every entry from the crawler the guard was written for came out Unclaimed, and no address check ever ran. A value byte-identical to a canonical name is now accepted without the test, because it was written by the labelling step, which had already applied the guard and kept only its result.
* The exemption is byte-exact on purpose. Name comparison is otherwise case-insensitive, which reads LinkUpBot and LinkupBot as the same string — so a looser exemption would admit linkup.com's unrelated crawler under Linkup's name and judge it against Linkup's address, which is the accusation the guard exists to prevent. A spelling variant cannot have come from the labelling step, so it is treated as a raw user-agent and still has to disclose.
* 1.37.1 was never released; this is what it should have been.

= 1.37.1 - 2026-09-13 =

* Fixed: a newly recognised crawler's existing log entries stayed Unclaimed forever. Unclaimed means no recognised name was found in the user-agent — but the set of recognised names grows with the plugin, so every request a crawler made *before* it was added holds that verdict and nothing ever retried it. The Re-check control skipped unclaimed entirely. It now reopens those rows, on the same condition it already applied to unverifiable: only where the claimed name is one this release can actually check, which is what stops it meaning "re-check everything" — the overwhelming majority of unclaimed rows are browsers and unbranded tools that claim nothing.
* An entry whose address was reduced to a network is never judged as a forgery. Page views from user-agents this plugin does not recognise as crawlers are stored at network precision, so a crawler's requests from before it was recognised are on file without a full address. Asking whether that network sits inside an operator's published range gets the answer "no" — and "no" is reported as a forged identity. That would have accused a real crawler on evidence discarded at storage time, in bulk, the moment those rows were reopened. Such rows now read Unverifiable, which is what they are: something was claimed, and this entry cannot settle it.
* The LinkupBot disclosure requirement now applies to verification, not only to labelling. Identifying a *stored* entry works on the raw user-agent, where the guard added alongside LinkupBot support had never run — so linkup.com's unrelated job-listings crawler matched the name on a case-insensitive substring and would have been judged against linkup.so's address. It is left Unclaimed and never accused, which is what the guard was for.
* The Re-check control no longer offers entries whose verdict provably cannot change, so its count returns to zero instead of sitting on screen permanently.

= 1.37.0 - 2026-09-13 =
* Fixed: one caller no longer splits into two journeys. The Journeys view grouped visits by exact address, but this log deliberately records a caller at two precisions — a page view from a user-agent it does not recognise as a crawler is stored against the network, while that same caller's request for an agent file keeps its full address. Every unrecognised crawler's visit was therefore torn in half: its page views in one journey, its llms.txt, .md and MCP requests in another, each looking like a different caller. On live traffic that affected 7 of the agents in a 400-request sample, and it hid the most revealing journey on the site — a crawler doing full agent discovery interleaved with reading pages, shown as two unremarkable halves. Visits are now grouped by network and declared name, which reunites them.
* Where a visit spans both precisions the screen says so, and the expanded sequence shows which address made each request. Following an address from the list view now shows that caller's whole network for the same reason; callers within it are still told apart by the name they declare. Nothing about what is stored changed — the full address is still recorded, still shown, and is still what identity verification runs against.
* New: LinkupBot is recognised in the Agent Log. Linkup (linkup.so) runs a web-search API that AI applications query for grounding, so its crawler is in the same category as PerplexityBot and OAI-SearchBot: it reads your pages so they can be cited in answers, not to train a model. Until now its requests were logged as ordinary page views rather than agent traffic, which meant they were invisible in the log's default read.
* Its identity is verified against Linkup's published range file rather than by reverse DNS, because the address it crawls from has no PTR record. The file currently lists a single prefix, `35.198.113.100/32`, captured 2026-09-13 — so a LinkupBot claim from anywhere else now reads as forged rather than undecided.
* LinkupBot also gets its own group in `robots.txt`, alongside GPTBot, ClaudeBot and the rest: an explicit `Allow: /` and the site's Content-Signal line, which by default declares `search=yes, ai-input=yes, ai-train=no`. It is listed on the same rationale as PerplexityBot — a crawler that reads to answer questions rather than to train — so what the group does is state the site's terms to an operator that will quote it, and keep it off general rules that may be stricter than the owner intends. Change the declaration for every listed crawler in Settings > Agent-Ready.
* A second, unrelated crawler spells its name the same way: `LinkUpBot`, from linkup.com, a job-listings aggregator. Because name matching is case-insensitive it would have been recorded under Linkup's name and then judged against Linkup's addresses, which would have labelled a real crawler as forged. So a LinkupBot claim is only accepted when the user-agent also discloses `linkup.so` — the thing an impersonator cannot borrow without pointing at the operator it is impersonating. The job crawler is logged as an unrecognised self-declared crawler instead, and is never accused.

= 1.36.0 - 2026-09-10 =
* The existing list is untouched and is still what the screen opens on: same columns, same filters, same pagination, and every existing link to it still lands there. The two are tabs on one screen, filters carry across, and each address in the list is now a link into that address's journeys.
* New: a Journeys view on the Agent Log screen. The flat list answers "what did agents fetch"; this answers the question it cannot — what one caller did, in order. Requests are stitched back into visits: one address and one declared agent, with no gap longer than 30 minutes between consecutive requests. Each visit opens into the sequence of requests it was made of.
* The identity is the address *and* the declared name, not the address alone. A client that renames itself partway through is two different things asking, and merging them would invent a journey nobody made — so it appears twice, and the screen says so.
* Visits are built from a bounded window of the most recent matching requests rather than the whole table. The log has no upper size, so grouping across all of it would grow without limit on exactly the sites that log the most. The summary line says how many requests the window covered, and warns when the oldest visit shown may be missing its first requests because it began before the window did.
* Single-request visits are hidden by default — a caller that took one thing and left is a row, not a journey — with a button to include them. Where every visit is a single request, the screen says which filter took the sequence apart rather than showing an empty table.
* A visit is labelled with the most decisive verdict among its requests, so one confirmed identity is not hidden behind rows that happened to be checked later. Spoofed visits carry their attribution, as in the list view.
* The visit gap is filterable via `mmsar_agent_log_visit_gap`. The log table gains an index on address and time for this view; it is added on upgrade with no action needed.

= 1.35.0 - 2026-09-07 =
* New: the Agent Log now says who was behind a forged crawler identity. A scanner that sends six operator names from one address in the same second is one client wearing six masks, and until now the log could only say each of them was `failed`. A spoofed row keeps the name it claimed and gains an attribution, so it reads "GPTBot — spoofed by Ora".
* Two things feed it. A configured scanner signature matches a token the operator owns — its own domain in the user-agent, or a probe path it invented. Failing that, correlation: the same network, in the same burst, also presenting a self-declared bot name that no operator publishes a verification method for. A **verified** crawler is never used as an attributor, so this can never claim one real operator forged another.
* Add your own with the `mmsar_agent_log_scanner_signatures` filter. Ora ships as the one default, matched on `ora.ai` and its `/__ora-404-probe-` path rather than on the word "Ora", which appears inside ordinary words like "collaboration".
* Attribution is derived on read and never stored, and it only holds within a 30-minute burst on the same network. A datacenter address gets reassigned, and a stored mapping would go on accusing whoever holds it next.

= 1.34.1 - 2026-09-07 =
* Refreshed the bundled crawler IP ranges for OpenAI and Perplexity from each operator's own published file. OpenAI gained 4 prefixes and dropped 1 (254 to 257, unioned across gptbot.json, searchbot.json and chatgpt-user.json). Perplexity's data came back byte-identical to what was already bundled — its capture date was old, its contents were not. The reported capture date moves from 2025-02-07 to 2026-08-18, because that figure is the oldest of the four operators rather than a single date, and Perplexity was the one dragging it down.
* Why it matters: verification judges a crawler against these ranges, so a prefix an operator adds after the capture date makes a genuine crawler read as `failed`. The bundled data was ten months behind for OpenAI. Anthropic's and DuckDuckGo's lists were already current and are untouched.

= 1.34.0 - 2026-09-07 =
* New: retiring a URL now tells agents before it breaks. The OpenAPI document has always promised that a route being withdrawn would carry `Deprecation` and `Sunset` headers first — but nothing in the plugin could send either one, so the promise had no mechanism behind it. Add a surface to the `mmsar_deprecated_surfaces` filter and its responses carry both headers, in the formats the specifications actually require: `Deprecation` as an RFC 9745 structured-field Date (`@1790812800`) and `Sunset` as an RFC 8594 HTTP-date (`Fri, 01 Jan 2027 00:00:00 GMT`). A policy URL, if given, goes out as a `Link` with the registered `deprecation` and `sunset` relations.
* New: the OpenAPI document carries an `info.x-lifecycle` block — the versioning scheme, how deprecation is signalled and in which format, and a list of exactly what is currently scheduled for retirement. It is generated from the same schedule the headers use, so the description and the headers cannot drift apart.
* The retirement schedule is empty by default and adds no header to any response, which is why it has no feature toggle. A site that is retiring nothing says so, rather than describing a policy in the abstract.

= 1.33.2 - 2026-09-07 =
* Fixed: the OpenAPI document described the MCP endpoint's 400 as always being a JSON-RPC error with code -32700, and that was only half true. A body that is valid JSON of the wrong type does get -32700, but a body that is not parseable JSON at all never reaches the endpoint — WordPress's REST server rejects it first with `rest_invalid_json`, in the site's own error shape. An agent building a handler from the spec would have been ready for one of the two and surprised by the other. Both are now documented, and both carry a schema.
* New: the MCP endpoint's error responses have a typed `JsonRpcError` schema in the OpenAPI document, covering the JSON-RPC error object and what each code means. Previously the 400 and 429 were described in prose with no schema at all, so a client could not tell from the spec what the body would contain.
* New: the MCP App panel's Content-Security-Policy names `connect-src` explicitly. The panel fetches nothing and `default-src 'none'` already denied it, but a policy that stays silent about a directive cannot be told apart from one whose author forgot it. The directive names the site's own MCP endpoint origin, derived from `rest_url()` rather than assumed, so it stays correct on installs where the REST API answers from another host.

= 1.33.0 - 2026-09-07 =
* New: Amazonbot gets its own group in robots.txt, alongside GPTBot, ClaudeBot and the rest. Amazon's documentation says Amazonbot's crawl is eligible for AI model training, so it belongs with the crawlers whose group carries the Content-Signal line — crawling stays allowed, and the signal states what the content may be used for. Amazon's two narrower tokens, Amzn-SearchBot and Amzn-User, are documented as never crawling for training and are deliberately not listed.

= 1.32.0 - 2026-09-07 =
* Fixed: renaming a post left its Markdown address permanently broken. WordPress keeps a renamed post's old URL working by redirecting it, but that only ever ran for the HTML page — the matching `.md` URL returned 404 forever. It now redirects to the renamed page's `.md` URL, using the same record of old slugs WordPress itself uses, so the two cannot disagree about where a page went.
* Fixed: a renamed post's old URL redirected a browser and 404'd an agent. Anything that asked for Markdown or JSON was handed this plugin's "not found" response before WordPress got a chance to redirect it, so one address behaved two different ways depending on who asked. WordPress's redirects now go first; the recovery response is what happens when there is genuinely nothing to redirect to.
* Fixed: renaming a post refreshed the site-wide llms.txt and llms-full.txt but not the per-section indexes, so `/writing/llms.txt` and its siblings could go on advertising the retired `.md` address for up to a day. Every generated document is now refreshed together.
* For developers: `mmsar_md_redirect_post_id` filters where a retired `.md` URL is sent, for redirects this plugin cannot see on its own — a redirect plugin's rules, or a manual map. WordPress's own `old_slug_redirect_post_id` is applied too.

= 1.31.4 - 2026-09-07 =
* Fixed: agents using Node's built-in fetch were recorded as browsers, which hid them from the Agent Log's default view. Node sends one of the same `Sec-Fetch-*` headers a browser sends, and any one of those headers was enough to be called a browser. The log now looks for a document navigation — the shape a browser makes when it loads a page, and one a fetch tool cannot produce — so a tool that borrows a browser's headers no longer borrows its label.
* Changed: a client that announces itself as a bot, either by a name like "SomethingBot" or by the `+https://example.com/bot` link crawlers put in their user-agent, is now recorded as a declared crawler even when this plugin does not recognise the name. It is still shown under the name it gave and still identity-checked the same way, which for an unrecognised name means no claim to check.
* Existing entries keep the client type they were given. The headers were never stored, so nothing recorded before this version can be reclassified — entries from 1.26.0 to 1.30.1 under-count scripts and fetch tools, and over-count browsers.
* New: the Surface filters now explain themselves on hover. "Agent documents" lists the documents it actually covers, with counts, taken from your own log rather than from a fixed list — so it stays accurate as the plugin adds surfaces.
* New: a "What agents looked for and did not find" panel under the log, grouping every 404 by the address requested, with how many agents asked for it and when it was last seen. It opens automatically when you filter to Not found. Note that one 404 per agent and address is kept every five minutes, so the counts are a floor, not a total — read the ranking rather than the numbers.
* Changed: filters now apply as you tick them, instead of needing "Apply filters". Several ticks in a row are batched into one update. With JavaScript disabled the button remains and nothing changes.

= 1.30.1 - 2026-09-04 =
* Changed: the two dashboard widgets are now one. 1.29.1 added a second widget for the identity-check backlog, which duplicated the first one's forged-identity count, its "log is switched off" notice and its link to the full log. The single "Agent Log" widget shows the forged count, anything waiting on an identity check with the Verify and Re-check buttons, and the recent requests list.
* The widget keeps its existing id, so its position on your dashboard and its Screen Options state are unchanged.

= 1.29.1 - 2026-09-04 =
* New: an "Agent Identity Checks" dashboard widget. It shows how many logged requests are still waiting on an identity check, broken down by the crawler each one claimed to be, and carries the Verify and Re-check buttons so a backlog can be cleared without opening the log screen. It only counts on load — the checks themselves still run only when you press the button.
* The agent request log's description now says what switching it off actually does: new entries stop, and nothing already recorded is deleted. It also no longer claims that page views are never recorded, which stopped being true in 1.25.0 when the page-view setting was added.
* The Agent Log screen now says, when the log is off, how many entries are being kept and that only clearing the log removes them.

= 1.28.0 - 2026-09-04 =
* **New: a real filter bar above the log.** Checkbox groups for surface, client and identity, so views can be combined: agent documents *and* Markdown, read by crawlers *and* browsers. It is a plain GET form, so every view is a URL that can be bookmarked or sent to someone.
* **New: export what you are looking at.** With filters active the export offers both "Export this view" and "Export everything", each labelled with its row count. The filtered export walks the same id cursor, so it stays correct while the log is being written to.
* **Changed: clearing the log now takes real intent.** It had no confirmation at all: one click on a button sitting inches from Export destroyed every entry. It has moved to the bottom of the screen, below the data, and requires typing DELETE before the button enables. The typed word is checked on the server too, so the disabled button is a convenience rather than the guard.
* **Changed: the crawler identity panel is readable.** The verdict counts are a row of tiles instead of a run-on line, and the explanation is one idea per bullet instead of five consecutive paragraphs.
* **Fixed:** a call to a method removed during this release's refactor would have made every `get-agent-log` request fatal. Caught by static analysis before shipping.

= 1.27.0 - 2026-09-04 =
* **New: filter the log by what was asked for, not just who asked.** A Surface filter on the Agent Log screen and a `surface` input on the `get-agent-log` ability, splitting requests into agent documents, Markdown, HTML pages and not-found. Combined with the client filter this answers the question the log exists for: did a real crawler read the agent-facing documents, or only the HTML.
* **New:** the ability returns `surface_categories` counts alongside `client_types`, so the split is visible without paging through entries.
* **Changed: page views now record the URL as the visitor requested it**, query string included, instead of only the page it resolved to. The resolved page is still used for throttling, which is what stops a caller writing unlimited entries by varying a query string; storing and throttling were never the same job. Internal search terms are therefore recorded as typed.
* **Fixed:** the page-view setting ran each option's explanation straight on from its label with no separator, so it read as one sentence and changed font midway. Explanations now sit under their option.
* **Changed:** the page-view help text no longer pushes a retention limit. Keeping everything is reasonable when the log is being used to answer a question about agent behaviour over time.

= 1.26.0 - 2026-09-04 =
* **New: every entry records what kind of client made the request.** A declared crawler, a real browser engine, or a script or fetch tool. The distinction comes from headers a browser cannot avoid sending, chiefly the `Sec-Fetch-*` set, which no fetch tool sends. An agent using a fetch tool is therefore recorded as a script even when it borrows a browser's user-agent string, which is the case that matters.
* **New:** a Client column and filter on the Agent Log screen, a `client` filter and `client_types` counts on the `get-agent-log` ability, and a `client_type` column on the CSV export.
* **Browser page views are hidden by default.** This is an agent log, and once every page view is recorded a screen listing them all shows mostly people. Those entries are still recorded, because they are the denominator every share is computed against; they are one click away under Browsers or Everything.
* **What this does not do:** tell people from machines. An agent driving a real headless Chrome sends exactly what a reader does and is indistinguishable here. It separates browser engines from HTTP clients, which is a different and more answerable question.
* **Dev:** log schema bumped to version 4. Entries recorded before this release cannot be classified retroactively, because the headers were never stored, and show as not recorded.

= 1.25.0 - 2026-09-04 =
* **New: the agent log can record every page view, not only those from recognized crawlers.** The page-view setting is now a three-way choice: off, recognized AI agents only (what the old checkbox did), or every page view including human traffic. The middle option quietly skewed every percentage taken from this log — an unrecognized client's requests for agent-facing files were recorded while its ordinary page views were not, so anything unbranded appeared to read nothing else. On one twelve-day sample that made agent-surface activity look 3.6 times higher than it was.
* **New:** page views record which page was requested, so "read as HTML" and "pulled as Markdown" are directly comparable for the same article.
* **Privacy:** page views from user-agents that are not recognized crawlers store the caller's network rather than its full address — 203.0.113.4 becomes 203.0.113.0, and IPv6 keeps its first four groups. Recognized crawlers keep their full address, which is what identity verification needs. The five-minute throttle still works off the real address, which never reaches the database.
* The recorded page is always resolved from the request, never taken from the URL as typed: a search is stored as "(search)" and never the search term, a query string is discarded, and a 404 writes no page-view entry because the 404 surfaces already record it.
* **Before switching this on for a busy site, set a retention limit on the Agent Log screen.** It records one entry per visitor, per page, per five minutes, and the default keeps everything.

= 1.24.4 - 2026-09-03 =
* **Fix: No DNS entries are retried automatically, so the re-check button stops asking.** *No DNS* was documented as the retryable verdict, but nothing actually retried it — the only way to reopen one was the button, which meant an address with no reverse record left a "Re-check 1" button on screen permanently, doing nothing each time it was pressed. The ordinary verification pass now picks up any *No DNS* entry older than a day, so a resolver problem repairs itself quietly and a genuinely unresolvable address stops asking for attention.
* **Change:** the re-check button is now only about entries that became answerable because an update taught the plugin a new operator — the one case where a person is actually needed, since the plugin cannot detect that about itself. When there is nothing of the kind, the button is not shown at all.
* `Verified`, `Spoofed` and `Unverifiable` verdicts remain untouchable by an automatic pass; only a never-checked entry or a day-old *No DNS* one can be written.

= 1.24.3 - 2026-09-03 =
* **Fix: the re-check button no longer offers work it cannot do.** It counted every undecided entry, but most of them are *Unverifiable* because nobody publishes a way to confirm that crawler at all — re-checking those produces the same answer every time. The button now counts only entries whose verdict could actually come out differently: anything that failed to resolve, and anything whose operator this plugin has since learned. On a log full of uncheckable crawlers the button correctly disappears.
* **New:** the panel names the crawlers it cannot check and says why, so a count that never moves reads as an answer rather than as something stuck.
* **Fix:** the re-check result now reports what actually changed. It said how many entries it had reopened, which looked like progress even when every one reached the same verdict; it now says either how many verdicts changed or that none did.

= 1.24.2 - 2026-09-03 =
* **New: a "Re-check undecided" button on the Agent Log screen.** A verdict of *Unverifiable* or *No DNS* records that the plugin had no way to check an identity — not that the caller was suspicious — so those entries become answerable the moment an update teaches it a new operator. That happened immediately: 1.24.1 taught it DuckAssistBot, and the entries already in the log kept saying *No DNS*. This button reopens them and judges them again. *Verified* and *Spoofed* entries are deliberately left alone, so a re-check can never overwrite a conclusion already reached.
* **Fix:** re-checking also clears the cached verdict for the addresses involved. Without that, an *Unverifiable* result cached against an address for a week would have been handed straight back and the re-check would have appeared to do nothing.

= 1.24.1 - 2026-09-03 =
* **Fix: DuckAssistBot is verified instead of unresolvable.** 1.24.0 checked it by reverse DNS, and live data showed why that was wrong: all 13 of its requests came from Azure addresses with no reverse record at all, so every one was recorded as "no DNS" rather than confirmed. DuckDuckGo publishes an IP range file instead, which covers all 13 — those requests now read as verified. The `duckduckgo.com` hostname suffix has been removed, so a DuckAssistBot claim from outside the published range is now identified as forged rather than left undecided, and costs no DNS lookup either way.
* **Dev:** the bundled range data gains a fourth operator group (DuckDuckGo, 486 prefixes, captured 2026-09-01). Existing verdicts are not rewritten in place — entries keep the verdict they were given, and re-checking is a matter of clearing the log or waiting for new traffic.

= 1.24.0 - 2026-09-03 =
* **New: the agent log verifies who callers actually are.** The `agent` column has always been a self-declared user-agent string, and on a real site it is routinely forged — three addresses in one nine-day sample each rotated through five or more AI-crawler identities, and a readiness scanner accounted for most traffic attributed to GPTBot. Each entry now carries a verdict: `verified`, `failed` (the identity was forged), `unverifiable` (no published way to check that operator — not an accusation), `unclaimed` (no crawler was named), or `nodns`.
* **New: two verification methods, chosen per operator.** Anthropic, OpenAI and Perplexity publish no reverse-DNS records for their crawlers, only IP range files, so those are checked against ranges bundled with the plugin. Google, Apple, Amazon, Microsoft and DuckDuckGo are checked by forward-confirmed reverse DNS — the address reverses to a hostname under a domain that operator owns, and that hostname resolves back to the same address. A user-agent is trivial to forge; neither of these is.
* **New: markdown surfaces record which page was fetched.** `.md` URLs, content negotiation and `SKILL.md` now store the permalink path of the post served, so `by_detail` distinguishes a crawler sweeping the whole corpus from one that wanted a specific article. Every alias for a post — the `.md` suffix, the negotiated canonical URL, a trailing slash — records the same value, so they aggregate together instead of splitting.
* **New:** an *Identity* column with badges and a verdict filter on the Agent Log screen, a "Verify now" button for clearing a backlog, `verified` and `verified_at` columns appended to the CSV export, a forged-count headline on the dashboard widget, and a `verification` block, `verified` input filter and per-agent verdict counts on the `get-agent-log` ability.
* **Fix:** a request for a `.md` URL that does not exist was not recorded at all. It took an earlier exit than the other two 404 paths, so the 404 an agent is most likely to produce against this plugin was the one the log could not show. It is now recorded with its path.
* **Fix:** stored paths no longer flatten non-ASCII characters. Accented and non-Latin slugs were reduced to the same value, which could merge two different posts into one `by_detail` row. Control characters are still stripped, which was the actual reason for the original filter.
* **Dev:** log schema bumped to version 3. The two new columns are added by `dbDelta` on the next page load after updating; existing entries are kept and start unverified. Verification never runs while a page is being served to a visitor — it runs in a small bounded batch when an administrator opens the Agent Log screen or calls the ability, and in a larger batch from the button. No cron, no third-party requests.
* **Note:** because the markdown surfaces now record a path, a crawler sweeping forty markdown files writes forty entries where it previously wrote one. That is the point of the change, but the log grows faster than before, so the retention limit is worth a look on content-heavy sites.

= 1.23.0 - 2026-08-31 =
* New: The agent log now records **what** was asked for, not just which surface. A new detail column carries the requested path on a 404 and the invoked method on an MCP call. Shown on the Agent Log screen, included in the CSV export, and returned by the `get-agent-log` ability both per-entry and as a new `by_detail` aggregate.
* New: **The MCP endpoint is logged.** Every JSON-RPC message is recorded with its method — `initialize`, `tools/list`, `tools/call: <tool name>` — along with declined GET stream requests, unparseable bodies and rate-limited callers. Previously only the `mcp.json` and `server-card.json` discovery documents were logged, so there was no way to tell whether a client that found the MCP server ever actually called it.
* New: **404s record the path.** A count of agent 404s said only that agents were asking for something absent; the path shows a crawler guessing at a URL pattern the site could support, which was previously invisible.
* Dev: Log schema bumped to version 2. The new column is added by `dbDelta` on the next page load after updating — existing entries are kept and simply carry an empty detail.

Older releases are listed in CHANGELOG.md in the plugin's GitHub repository:
https://github.com/miriamschwab/make-my-site-agent-ready/blob/main/CHANGELOG.md

== Upgrade Notice ==

= 1.3.0 =
Plugin renamed to Make My Site Agent-Ready. Deactivate the old plugin and activate the new one. Existing settings are preserved automatically.
