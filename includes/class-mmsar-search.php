<?php
/**
 * The one site search behind /ask and /.well-known/search.
 *
 * @package Make_My_Site_Agent_Ready
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ranks this site's published content against a keyword query.
 *
 * Moved out of MMSAR_NLWeb in 1.76.0 so /ask and Search for Agents (MMSAR_Agent_Search) answer from
 * the same query: the enabled post types, the noindex rules and password protection stay in one
 * place. It is WordPress's own `s=` search, ranked by WordPress's relevance order. There is no
 * embedding and no model, which is why every caller says so.
 */
class MMSAR_Search {

	/**
	 * Most results one search returns.
	 */
	const MAX_RESULTS = 25;

	/**
	 * Search.
	 *
	 * @param string $query The query.
	 * @param int    $limit How many results, at most MAX_RESULTS.
	 * @return array[] Results: url, name, site, score, description, schema_object, markdown_url.
	 */
	public static function results( $query, $limit = self::MAX_RESULTS ) {
		$limit = max( 1, min( self::MAX_RESULTS, (int) $limit ) );
		$posts = get_posts(
			MMSAR_Noindex::exclude(
				array(
					'post_type'           => mmsar_get_enabled_post_types(),
					'post_status'         => 'publish',
					's'                   => $query,
					'posts_per_page'      => $limit,
					'has_password'        => false,
					'ignore_sticky_posts' => true,
					'no_found_rows'       => true,
				)
			)
		);

		$site    = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$results = array();
		$rank    = 0;
		$total   = count( $posts );

		foreach ( $posts as $post ) {
			++$rank;
			$url   = get_permalink( $post );
			$title = html_entity_decode( get_the_title( $post ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );

			$excerpt = has_excerpt( $post )
				? $post->post_excerpt
				: wp_trim_words( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ), 45, '…' );
			$excerpt = trim( html_entity_decode( wp_strip_all_tags( $excerpt ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );

			$results[] = array(
				'url'           => $url,
				'name'          => $title,
				'site'          => $site,
				// Rank expressed as a descending score, because that is the shape callers sort on. It
				// reflects WordPress's relevance ordering, not a semantic similarity: there is no
				// embedding here and a score that implied one would be misleading.
				'score'         => self::score( $rank, $total ),
				'description'   => $excerpt,
				'schema_object' => array(
					'@context'      => 'https://schema.org',
					'@type'         => 'Article',
					'name'          => $title,
					'url'           => $url,
					'datePublished' => get_the_date( 'c', $post ),
					'dateModified'  => get_the_modified_date( 'c', $post ),
					'description'   => $excerpt,
				),
				// The address of this page's Markdown, so a caller that wants the full text does not
				// have to fetch and strip the HTML.
				'markdown_url'  => mmsar_feature_enabled( 'markdown' ) ? self::markdown_url( $post, $url ) : null,
			);
		}

		return $results;
	}

	/**
	 * A rank as a descending score in (0, 1].
	 *
	 * @param int $rank  1-based rank.
	 * @param int $total How many results.
	 * @return float
	 */
	public static function score( $rank, $total ) {
		return $total > 0 ? round( 1 - ( ( $rank - 1 ) / max( $total, 1 ) ), 4 ) : 0;
	}

	/**
	 * The `.md` address of a post, the front page's at /index.md as the converter writes it.
	 *
	 * @param WP_Post $post Post.
	 * @param string  $url  Its permalink.
	 * @return string
	 */
	private static function markdown_url( $post, $url ) {
		$front = (int) get_option( 'page_on_front' );
		if ( $front && (int) $post->ID === $front ) {
			return rtrim( $url, '/' ) . '/index.md';
		}
		return rtrim( $url, '/' ) . '.md';
	}
}
