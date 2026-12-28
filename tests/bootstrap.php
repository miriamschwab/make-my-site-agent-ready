<?php
/**
 * Test bootstrap: the shared WordPress stubs, then the classes under test.
 *
 * Only the agent-log classes, the Accept parser and the converter (for its frontmatter filter) are loaded. They are the ones whose logic is pure enough to test
 * without a database, and loading the whole plugin would drag in rewrite rules and admin screens
 * that need a real WordPress to mean anything.
 *
 * @package Make_My_Site_Agent_Ready
 */

require_once dirname( __DIR__, 2 ) . '/.audit-tools/tests-bootstrap/wp-stubs.php';

require_once dirname( __DIR__ ) . '/includes/class-mmsar-accept.php';
require_once dirname( __DIR__ ) . '/includes/class-mmsar-registry.php';
require_once dirname( __DIR__ ) . '/includes/class-mmsar-agent-log.php';
require_once dirname( __DIR__ ) . '/includes/class-mmsar-agent-log-verify.php';
require_once dirname( __DIR__ ) . '/includes/class-mmsar-agent-log-attribution.php';
require_once dirname( __DIR__ ) . '/includes/class-mmsar-agent-log-signals.php';
require_once dirname( __DIR__ ) . '/includes/class-mmsar-sf-token.php';
require_once dirname( __DIR__ ) . '/includes/class-mmsar-sf-bytes.php';
require_once dirname( __DIR__ ) . '/includes/class-mmsar-structured-fields.php';
require_once dirname( __DIR__ ) . '/includes/class-mmsar-agent-log-wba.php';
require_once dirname( __DIR__ ) . '/vendor/autoload.php';
require_once dirname( __DIR__ ) . '/includes/class-mmsar-text-converter.php';
require_once dirname( __DIR__ ) . '/includes/class-mmsar-converter.php';
require_once dirname( __DIR__ ) . '/includes/class-mmsar-meta-watch.php';
require_once dirname( __DIR__ ) . '/includes/class-mmsar-markdown-tokens.php';
require_once dirname( __DIR__ ) . '/includes/class-mmsar-llms-txt.php';
require_once dirname( __DIR__ ) . '/includes/class-mmsar-noindex.php';
require_once dirname( __DIR__ ) . '/includes/class-mmsar-indexnow.php';
require_once dirname( __DIR__ ) . '/includes/class-mmsar-referrals.php';
require_once dirname( __DIR__ ) . '/includes/class-mmsar-agent-insights.php';
require_once dirname( __DIR__ ) . '/includes/class-mmsar-agent-overview.php';
require_once dirname( __DIR__ ) . '/includes/class-mmsar-agent-pages.php';
require_once dirname( __DIR__ ) . '/includes/class-mmsar-link-check.php';
require_once dirname( __DIR__ ) . '/includes/class-mmsar-mcp-arguments.php';
require_once dirname( __DIR__ ) . '/includes/class-mmsar-about.php';
require_once dirname( __DIR__ ) . '/includes/class-mmsar-mcp-era.php';
require_once dirname( __DIR__ ) . '/includes/class-mmsar-mcp-skills.php';
require_once dirname( __DIR__ ) . '/includes/class-mmsar-mcp.php';
require_once dirname( __DIR__ ) . '/includes/class-mmsar-webmcp.php';
