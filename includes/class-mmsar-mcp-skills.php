<?php
/**
 * Agent Skills served from this plugin's MCP server (MCP Skills extension, protocol 2026-07-28).
 *
 * @package Make_My_Site_Agent_Ready
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The skills `skills/list` and `skills/get` answer, and the `skill://` files `resources/read` serves.
 *
 * One skill in 1.76.0, `research-site-content`: how to use this server's tools together to answer
 * a question from the site's writing, which the one-paragraph server instructions can't carry. It is
 * generated per site from the features that are on, so it never mentions a resource that is switched
 * off. The design is spec-mcp-skills.md; the decision is *Agent Skills over the MCP server: one
 * research skill, under the Agent Skills toggle* (2026-11-28).
 *
 * Served only while both the Agent Skills toggle and the MCP server are on (Decision 1). The
 * well-known `fetch-content-as-markdown` skill is deliberately not served here: it tells an agent to
 * fetch `.md` URLs, the wrong advice for one already connected to the tools.
 */
class MMSAR_MCP_Skills {

	/**
	 * The extension's capability key.
	 */
	const EXTENSION = 'io.modelcontextprotocol/skills';

	/**
	 * The research skill's name.
	 */
	const RESEARCH = 'research-site-content';

	/**
	 * Longest site name written into a description, so the description stays far under 1,024.
	 */
	const SITE_NAME_MAX = 200;

	/**
	 * Whether skills are served.
	 *
	 * @return bool
	 */
	public static function available() {
		$on = function_exists( 'mmsar_feature_enabled' ) && mmsar_feature_enabled( 'agent_skills' ) && mmsar_feature_enabled( 'mcp_server' );
		/**
		 * Filters whether the MCP server serves Agent Skills.
		 *
		 * @since 1.76.0
		 *
		 * @param bool $on Whether skills are served. Default: Agent Skills and the MCP server both on.
		 */
		return (bool) apply_filters( 'mmsar_mcp_skills_enabled', $on );
	}

	/**
	 * The skills currently served, keyed by name.
	 *
	 * @return array<string, array{frontmatter: array<string,string>, body: string}>
	 */
	public static function skills() {
		if ( ! self::available() ) {
			return array();
		}
		$site = html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return self::definitions(
			$site,
			array(
				'llms_txt'      => mmsar_feature_enabled( 'llms_txt' ),
				'llms_full_txt' => mmsar_feature_enabled( 'llms_full_txt' ),
			)
		);
	}

	/**
	 * The skill definitions for a site name and feature state. Pure.
	 *
	 * @param string             $site  Site name.
	 * @param array<string,bool> $flags Which resources are on: llms_txt, llms_full_txt.
	 * @return array<string, array{frontmatter: array<string,string>, body: string}>
	 */
	public static function definitions( $site, array $flags ) {
		$site = trim( (string) preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', (string) $site ) );
		$site = '' === $site ? 'this site' : mb_substr( $site, 0, self::SITE_NAME_MAX );

		$steps   = array();
		$steps[] = array( 'Find the right pages', 'If you don\'t know how the site organizes its content, call `get_site_overview` first. It lists the topics (category and tag slugs) and what kinds of content exist.' );
		$steps[] = array( '', 'Call `search_content` with a few keywords. It\'s a keyword search, not a semantic one, so if nothing comes back, try fewer words or a synonym before concluding the site doesn\'t cover it.' );
		$steps[] = array( '', 'To see everything on a subject, call `list_content` with a `topic` slug instead of searching.' );
		$steps[] = array( 'Read before you answer', 'Call `get_content` on every page you\'ll rely on. Search results only carry an excerpt, and an excerpt can leave out the part that answers the question.' );
		$steps[] = array( '', 'Each page starts with frontmatter carrying its title, canonical URL, and dates. When the answer depends on timing (versions, prices, plans), say when the page was published or last updated.' );
		$steps[] = array( 'Cite what you used', 'Link to the page\'s canonical URL from its frontmatter, not to a `.md` address.' );
		$steps[] = array( '', 'If the site doesn\'t cover something, say so. Don\'t fill the gap from other sources without telling the user that\'s what you did.' );
		if ( ! empty( $flags['llms_full_txt'] ) ) {
			$steps[] = array( 'Whole-site questions', 'For a question about the site as a whole, read the `llms-full.txt` resource. It holds every published page in one document, so use it only when searching page by page won\'t do.' );
		}
		if ( ! empty( $flags['llms_txt'] ) ) {
			$steps[] = array( empty( $flags['llms_full_txt'] ) ? 'Whole-site questions' : '', 'The `llms.txt` resource is a one-line-per-page index of the site, useful for a quick map.' );
		}
		$steps[] = array( 'About the site', 'For who runs the site and how to reach them, call `get_about`.' );

		$body  = '# Researching ' . $site . "\n\n";
		$body .= $site . '\'s MCP server gives read-only access to everything published on the site. These steps get you an answer you can stand behind, with links the user can follow.' . "\n";
		$n     = 0;
		foreach ( $steps as $step ) {
			list( $heading, $text ) = $step;
			if ( '' !== $heading ) {
				$body .= "\n## " . $heading . "\n\n";
			}
			++$n;
			$body .= $n . '. ' . $text . "\n";
		}

		return array(
			self::RESEARCH => array(
				'frontmatter' => array(
					'name'        => self::RESEARCH,
					'description' => 'Use when answering a question from ' . $site . '\'s published content, summarizing what it says about a topic, or finding a specific post or page. Covers how to search, read full pages, browse by topic, and cite them.',
				),
				'body'        => $body,
			),
		);
	}

	/**
	 * A skill's `SKILL.md` text, built from the same front matter array the listing returns.
	 *
	 * @param array $skill One definition.
	 * @return string
	 */
	public static function file_bytes( array $skill ) {
		return "---\n" . self::yaml( $skill['frontmatter'] ) . "---\n\n" . $skill['body'];
	}

	/**
	 * Front matter as YAML: `name` plain (it is a checked slug), every other value double-quoted.
	 *
	 * @param array<string,string> $fields Fields.
	 * @return string
	 */
	public static function yaml( array $fields ) {
		$out = '';
		foreach ( $fields as $key => $value ) {
			if ( 'name' === $key ) {
				$out .= 'name: ' . $value . "\n";
				continue;
			}
			$value = (string) preg_replace( '/[\x00-\x1F\x7F]/u', '', (string) $value );
			$out  .= $key . ': "' . str_replace( array( '\\', '"' ), array( '\\\\', '\\"' ), $value ) . "\"\n";
		}
		return $out;
	}

	/**
	 * The skill's `SKILL.md` URI.
	 *
	 * @param string $name Skill name.
	 * @return string
	 */
	public static function uri( $name ) {
		return 'skill://' . $name . '/SKILL.md';
	}

	/**
	 * The served skill a URI names, or null. Strict: anything but `skill://<name>/SKILL.md` for a
	 * skill served right now is unknown.
	 *
	 * @param mixed $uri URI.
	 * @param array $skills Skills, from skills().
	 * @return string|null
	 */
	public static function name_from_uri( $uri, array $skills ) {
		if ( ! is_string( $uri ) || 1 !== preg_match( '/\Askill:\/\/([a-z0-9-]{1,64})\/SKILL\.md\z/', $uri, $m ) ) {
			return null;
		}
		return isset( $skills[ $m[1] ] ) ? $m[1] : null;
	}

	/**
	 * A Skill entry, as skills/list and skills/get return it.
	 *
	 * @param string $name  Skill name.
	 * @param array  $skill Definition.
	 * @return array
	 */
	public static function entry( $name, array $skill ) {
		$bytes = self::file_bytes( $skill );
		$uri   = self::uri( $name );
		return array(
			'uri'         => $uri,
			'frontmatter' => $skill['frontmatter'],
			'resources'   => array(
				array(
					'uri'    => $uri,
					'digest' => 'sha256:' . hash( 'sha256', $bytes ),
					'size'   => strlen( $bytes ),
				),
			),
		);
	}

	/**
	 * The skills/list result, before the era wrapper adds resultType, ttlMs and cacheScope.
	 *
	 * @param array $skills Skills.
	 * @return array
	 */
	public static function list_result( array $skills ) {
		$entries = array();
		foreach ( $skills as $name => $skill ) {
			$entries[] = self::entry( $name, $skill );
		}
		return array( 'skills' => $entries );
	}

	/**
	 * The resources/read result for a skill file.
	 *
	 * @param string $name  Skill name.
	 * @param array  $skill Definition.
	 * @return array
	 */
	public static function read_result( $name, array $skill ) {
		return array(
			'contents' => array(
				array(
					'uri'      => self::uri( $name ),
					'mimeType' => 'text/markdown',
					'text'     => self::file_bytes( $skill ),
				),
			),
		);
	}
}
