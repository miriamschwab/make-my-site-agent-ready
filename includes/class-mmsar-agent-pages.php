<?php
/**
 * Agent activity on one page: who visited it and what they read. Data behind the Pages tab.
 *
 * @package Make_My_Site_Agent_Ready
 */

defined( 'ABSPATH' ) || exit;

/**
 * Per-page figures from the agent log (1.80.0).
 *
 * The log stores one page under several values: an HTML view keeps the address as requested, query
 * and all; a `.md` or `.jsonld` fetch keeps the permalink path; a request that found nothing keeps
 * whatever was asked for; and an MCP `get_content` call names the page in its arguments. Everything
 * here goes through canonical_path() and variants(), so all of them count as the one page.
 *
 * The counting is in compute() and compute_top(), which take grouped rows and touch no database.
 */
class MMSAR_Agent_Pages {

	/**
	 * Transient holding the pages AI agents visit most.
	 */
	const CACHE_KEY = 'mmsar_agent_pages';

	/**
	 * Pages listed when the tab opens.
	 */
	const TOP_PAGES = 10;

	/**
	 * The periods offered, and their length in days. 0 is the whole log.
	 */
	const PERIODS = array(
		'30'  => 30,
		'90'  => 90,
		'all' => 0,
	);

	/**
	 * The versions of a page a bot can read, in column order.
	 */
	const FORMATS = array( 'html', 'markdown', 'jsonld', 'mcp' );

	/**
	 * A stored or typed value reduced to the one path that stands for its page.
	 *
	 * Always starts and ends with a slash, whatever the site's permalinks do, so that it can be
	 * compared. It is not always the address to show: see display_path().
	 *
	 * @param string $value Path, with or without a query, a mirror suffix or a trailing slash.
	 * @return string
	 */
	public static function canonical_path( $value ) {
		$path = (string) preg_replace( '~[?#].*$~s', '', (string) $value );
		$path = (string) preg_replace( '~\.(?:md|jsonld)/?$~i', '', $path );
		$path = trim( $path, '/' );
		$path = '' === $path ? '/' : '/' . $path . '/';
		$home = self::home_path();
		return $home . 'index/' === $path ? $home : $path;
	}

	/**
	 * The front page's path, which is not `/` when WordPress lives in a subfolder.
	 *
	 * @return string With a slash at both ends.
	 */
	public static function home_path() {
		$path = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		return '' === $path ? '/' : '/' . $path . '/';
	}

	/**
	 * Every value the log may hold for a page, queries aside.
	 *
	 * @param string $path Canonical path.
	 * @return string[]
	 */
	public static function variants( $path ) {
		$bare = rtrim( $path, '/' );
		$out  = array( $path );
		if ( '' !== $bare ) {
			$out[] = $bare;
			$out[] = $bare . '.md';
			$out[] = $bare . '.jsonld';
		}
		if ( self::home_path() === $path ) {
			$out[] = $path . 'index.md';
			$out[] = $path . 'index.jsonld';
		}
		return array_values( array_unique( array_map( array( 'MMSAR_Agent_Log', 'fit_detail' ), $out ) ) );
	}

	/**
	 * The variants as a list the log's queries can take. Hashed because a path may hold a comma.
	 *
	 * @param string $path Any form of the path.
	 * @return string Comma-joined MD5s.
	 */
	public static function hashes( $path ) {
		return implode( ',', array_map( 'md5', self::variants( self::canonical_path( $path ) ) ) );
	}

	/**
	 * The name a bot is listed under, for a stored agent value.
	 *
	 * @param string $agent Stored agent value.
	 * @return string
	 */
	public static function bot_name( $agent ) {
		if ( MMSAR_Agent_Log::is_user_run_client( $agent ) ) {
			return 'Claude Code';
		}
		$name = (string) MMSAR_Agent_Log_Verify::claimed_name( $agent );
		return '' !== $name ? $name : (string) $agent;
	}

	/**
	 * The page a log row belongs to, or '' for a row that is not about a page.
	 *
	 * @param string $surface   Stored surface.
	 * @param string $detail    Stored detail.
	 * @return string Canonical path.
	 */
	public static function path_for_row( $surface, $detail ) {
		if ( 1 !== preg_match( '~^(?:HTML page view|Markdown|JSON-LD)~', (string) $surface ) || 0 !== strpos( (string) $detail, '/' ) ) {
			return '';
		}
		$path = self::canonical_path( $detail );
		// How robots.txt was stored before 1.49.0.
		return '/robots.txt/' === $path ? '' : $path;
	}

	/**
	 * Works out one page's figures from grouped rows.
	 *
	 * @param array $rows Rows of `day` (Y-m-d, site time), `format` (one of FORMATS, or `notfound`),
	 *                    `asked` (the path as requested), `agent`, `verified`, `client_type`,
	 *                    `n` and `last` (UTC datetime).
	 * @param array $ctx  `start` and `today` (Y-m-d, site time) and `people_logged` (bool).
	 * @return array{unit: string, mix: array, groups: array, bots: int, ai: array, spoofed: int, notfound: array<string, int>}
	 */
	public static function compute( array $rows, array $ctx ) {
		$buckets = self::buckets( (string) $ctx['start'], (string) $ctx['today'] );
		$groups  = MMSAR_Agent_Overview::MIX_GROUPS;
		if ( empty( $ctx['people_logged'] ) ) {
			// The same rule as the Summary's chart: a few browser rows are not "few people".
			$groups = array_values( array_diff( $groups, array( 'people' ) ) );
		}
		$zero     = array_fill_keys( $groups, 0 );
		$daily    = array_fill_keys( array_unique( array_values( $buckets['of'] ) ), $zero );
		$totals   = $zero;
		$bots     = array();
		$spoofed  = 0;
		$notfound = array();

		foreach ( $rows as $r ) {
			$day = (string) $r['day'];
			if ( ! isset( $buckets['of'][ $day ] ) ) {
				continue;
			}
			$n = (int) $r['n'];
			if ( 'notfound' === $r['format'] ) {
				$asked = (string) $r['asked'];
				// Only the path is stored, so a failed `/?p=999` would read as the front page missing.
				if ( self::home_path() !== $asked ) {
					$notfound[ $asked ] = ( $notfound[ $asked ] ?? 0 ) + $n;
				}
				continue;
			}
			if ( ! in_array( $r['format'], self::FORMATS, true ) ) {
				continue;
			}

			$category = MMSAR_Agent_Log::crawler_category( (string) $r['agent'] );
			$group    = MMSAR_Agent_Overview::mix_group( $category, (string) $r['client_type'], (string) $r['verified'] );
			if ( isset( $zero[ $group ] ) ) {
				$daily[ $buckets['of'][ $day ] ][ $group ] += $n;
				$totals[ $group ]                          += $n;
			}
			if ( MMSAR_Agent_Log_Verify::FAILED === $r['verified'] ) {
				$spoofed += $n;
			}
			if ( 'agents' !== $group && 'known' !== $group ) {
				continue;
			}

			$name = self::bot_name( (string) $r['agent'] );
			if ( ! isset( $bots[ $category ][ $name ] ) ) {
				$bots[ $category ][ $name ] = array(
					'name'     => $name,
					'n'        => 0,
					'formats'  => array_fill_keys( self::FORMATS, 0 ),
					'verdicts' => array(),
					'last'     => '',
				);
			}
			$verdict = (string) $r['verified'];
			$bot     = $bots[ $category ][ $name ];

			$bot['n']                       += $n;
			$bot['formats'][ $r['format'] ] += $n;
			$bot['verdicts'][ $verdict ]     = ( isset( $bot['verdicts'][ $verdict ] ) ? $bot['verdicts'][ $verdict ] : 0 ) + $n;
			$bot['last']                     = max( $bot['last'], (string) $r['last'] );

			$bots[ $category ][ $name ] = $bot;
		}

		arsort( $notfound );

		$ai    = array(
			'agents'   => 0,
			'visits'   => 0,
			'markdown' => 0,
		);
		$count = 0;
		$out   = array();
		foreach ( $bots as $category => $named ) {
			$named = array_values( $named );
			usort( $named, array( __CLASS__, 'busiest_first' ) );
			$formats = array_fill_keys( self::FORMATS, 0 );
			$visits  = 0;
			foreach ( $named as $i => $bot ) {
				$named[ $i ]['identity'] = MMSAR_Agent_Overview::identity( $bot['verdicts'], $bot['n'] );
				unset( $named[ $i ]['verdicts'] );
				$visits += $bot['n'];
				foreach ( $bot['formats'] as $format => $n ) {
					$formats[ $format ] += $n;
				}
			}
			$is_ai = in_array( $category, MMSAR_Agent_Overview::AGENT_CATEGORIES, true );
			if ( $is_ai ) {
				$ai['agents']   += count( $named );
				$ai['visits']   += $visits;
				$ai['markdown'] += $formats['markdown'];
			}
			$count += count( $named );
			$out[]  = array(
				'category' => (string) $category,
				'ai'       => $is_ai,
				'n'        => $visits,
				'formats'  => $formats,
				'bots'     => $named,
			);
		}
		// AI first, assistants before search before training: a person was waiting for the first, and
		// the last may never send anyone. The rest by how much they came.
		$order = array(
			MMSAR_Agent_Log::CRAWLER_AI_ASSISTANT => 0,
			MMSAR_Agent_Log::CRAWLER_AI_SEARCH    => 1,
			MMSAR_Agent_Log::CRAWLER_AI_TRAINING  => 2,
		);
		usort(
			$out,
			static function ( $a, $b ) use ( $order ) {
				$by_order = ( $order[ $a['category'] ] ?? 9 ) <=> ( $order[ $b['category'] ] ?? 9 );
				if ( 0 !== $by_order ) {
					return $by_order;
				}
				$by_count = $b['n'] <=> $a['n'];
				return 0 !== $by_count ? $by_count : strcmp( $a['category'], $b['category'] );
			}
		);

		return array(
			'unit'     => $buckets['unit'],
			'mix'      => array(
				'groups' => $groups,
				'daily'  => $daily,
				'totals' => $totals,
				'total'  => array_sum( $totals ),
			),
			'groups'   => $out,
			'bots'     => $count,
			'ai'       => $ai,
			'spoofed'  => $spoofed,
			'notfound' => $notfound,
		);
	}

	/**
	 * Sorts bots by visits, then name.
	 *
	 * @param array $a One bot.
	 * @param array $b Another.
	 * @return int
	 */
	private static function busiest_first( $a, $b ) {
		$by_count = $b['n'] <=> $a['n'];
		return 0 !== $by_count ? $by_count : strcmp( $a['name'], $b['name'] );
	}

	/**
	 * Which bar of the chart each day belongs to.
	 *
	 * A bar is a day up to a month and a week beyond it. Weeks are counted back from today, so the
	 * newest is always a full one; the oldest may be short.
	 *
	 * @param string $start First day, Y-m-d.
	 * @param string $today Last day, Y-m-d.
	 * @return array{unit: string, of: array<string, string>} `of` is day => first day of its bar.
	 */
	private static function buckets( $start, $today ) {
		$end  = (int) strtotime( $today . ' 12:00:00 UTC' );
		$from = min( $end, (int) strtotime( $start . ' 12:00:00 UTC' ) );
		$days = (int) round( ( $end - $from ) / DAY_IN_SECONDS ) + 1;
		$unit = $days > 31 ? 'week' : 'day';
		$size = 'week' === $unit ? 7 : 1;
		$of   = array();
		for ( $back = $days - 1; $back >= 0; $back-- ) {
			$first = min( $days - 1, ( intdiv( $back, $size ) + 1 ) * $size - 1 );

			$of[ gmdate( 'Y-m-d', $end - $back * DAY_IN_SECONDS ) ] = gmdate( 'Y-m-d', $end - $first * DAY_IN_SECONDS );
		}
		return array(
			'unit' => $unit,
			'of'   => $of,
		);
	}

	/**
	 * Adds up visits per page, busiest with AI agents first.
	 *
	 * @param array $rows Rows of `path`, `format`, `agent`, `verified`, `client_type` and `n`.
	 * @return array[] Each `path`, `agents` (visits), `names` (different AI agents), `markdown`
	 *                 (AI agents' Markdown visits), `known` and `people`. Pages no AI agent visited
	 *                 are left out.
	 */
	public static function compute_top( array $rows ) {
		$pages = array();
		foreach ( $rows as $r ) {
			$path = self::canonical_path( (string) $r['path'] );
			if ( ! isset( $pages[ $path ] ) ) {
				$pages[ $path ] = array(
					'path'     => $path,
					'agents'   => 0,
					'names'    => array(),
					'markdown' => 0,
					'known'    => 0,
					'people'   => 0,
				);
			}
			$n     = (int) $r['n'];
			$group = MMSAR_Agent_Overview::mix_group( MMSAR_Agent_Log::crawler_category( (string) $r['agent'] ), (string) $r['client_type'], (string) $r['verified'] );
			if ( 'rest' === $group ) {
				continue;
			}
			$pages[ $path ][ $group ] += $n;
			if ( 'agents' === $group ) {
				$pages[ $path ]['names'][ self::bot_name( (string) $r['agent'] ) ] = true;
				if ( 'markdown' === $r['format'] ) {
					$pages[ $path ]['markdown'] += $n;
				}
			}
		}
		$out = array();
		foreach ( $pages as $p ) {
			if ( $p['agents'] > 0 ) {
				$p['names'] = count( $p['names'] );
				$out[]      = $p;
			}
		}
		return self::sort_top( $out );
	}

	/**
	 * Pages by AI agent visits, then by path so ties keep one order.
	 *
	 * @param array[] $pages Pages, each with `agents` and `path`.
	 * @return array[]
	 */
	private static function sort_top( array $pages ) {
		usort(
			$pages,
			static function ( $a, $b ) {
				$by_count = $b['agents'] <=> $a['agents'];
				return 0 !== $by_count ? $by_count : strcmp( $a['path'], $b['path'] );
			}
		);
		return $pages;
	}

	/**
	 * The path to show for a page: its permalink's, which may have no trailing slash.
	 *
	 * @param string       $path Canonical path.
	 * @param WP_Post|null $post The page, when it is one.
	 * @return string
	 */
	public static function display_path( $path, $post ) {
		if ( ! $post instanceof WP_Post || self::home_path() === $path ) {
			return $path;
		}
		return MMSAR_Agent_Log::request_path( (string) get_permalink( $post ) );
	}

	/**
	 * A page's title as plain text.
	 *
	 * @param WP_Post $post The page.
	 * @return string
	 */
	public static function title( $post ) {
		$title = html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return '' !== $title ? $title : __( '(no title)', 'make-my-site-agent-ready' );
	}

	/**
	 * The published post at a path, or null.
	 *
	 * Only when the path is that post's own address: WordPress also resolves `/a-post/embed/` and
	 * the like to the post, and the log counts those as separate addresses.
	 *
	 * @param string $path Canonical path.
	 * @return WP_Post|null
	 */
	public static function find_post( $path ) {
		$home = self::home_path();
		if ( $home === $path ) {
			$front = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
			$post  = $front ? get_post( $front ) : null;
			return $post instanceof WP_Post ? $post : null;
		}
		if ( 0 !== strpos( $path, $home ) ) {
			return null;
		}
		$inside = trim( substr( $path, strlen( $home ) ), '/' );
		$url    = home_url( '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $inside ) ) ) . '/' );
		$id     = url_to_postid( $url );
		if ( ! $id ) {
			// The posts page, which url_to_postid() does not resolve.
			$page = get_page_by_path( $inside );
			$id   = $page instanceof WP_Post ? $page->ID : 0;
		}
		$post = $id ? get_post( $id ) : null;
		if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status || ! is_post_type_viewable( $post->post_type ) ) {
			return null;
		}
		return self::canonical_path( MMSAR_Agent_Log::request_path( (string) get_permalink( $post ) ) ) === $path ? $post : null;
	}

	/**
	 * The path in something typed or passed in: a path, or a full address on this site.
	 *
	 * @param string $input Input.
	 * @return string Canonical path, or '' when it is neither.
	 */
	public static function path_from_input( $input ) {
		$input = trim( (string) $input );
		if ( 1 === preg_match( '~^https?://~i', $input ) ) {
			$bare = static function ( $url ) {
				return preg_replace( '~^www\.~', '', strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) );
			};
			if ( $bare( $input ) !== $bare( home_url( '/' ) ) ) {
				return '';
			}
			return self::canonical_path( MMSAR_Agent_Log::request_path( $input ) );
		}
		return 0 === strpos( $input, '/' ) ? self::canonical_path( MMSAR_Agent_Log::request_path( $input ) ) : '';
	}

	/**
	 * Works out which page someone means.
	 *
	 * @param string $input A path, a full address on this site, or a title.
	 * @return array{path: string, post: WP_Post|null, matches: WP_Post[]} `path` is '' when nothing
	 *               matches, or when several titles do and `matches` lists them.
	 */
	public static function resolve( $input ) {
		$none  = array(
			'path'    => '',
			'post'    => null,
			'matches' => array(),
		);
		$input = trim( (string) $input );
		$path  = self::path_from_input( $input );
		if ( '' === $input || ( '' === $path && 1 === preg_match( '~^https?://~i', $input ) ) ) {
			return $none;
		}
		// A slug typed without its slashes is worth trying before it is taken for a title.
		if ( '' === $path && 1 !== preg_match( '~\s~', $input ) ) {
			$guess = self::canonical_path( self::home_path() . $input );
			$path  = self::find_post( $guess ) ? $guess : '';
		}
		if ( '' !== $path ) {
			$post = self::find_post( $path );
			if ( $post || self::home_path() === $path || '' !== self::first_visit( $path ) ) {
				return array(
					'path'    => $path,
					'post'    => $post,
					'matches' => array(),
				);
			}
			return $none;
		}

		$types = array_values( array_filter( mmsar_get_enabled_post_types(), 'is_post_type_viewable' ) );
		if ( ! $types ) {
			return $none;
		}
		$found = get_posts(
			array(
				'post_type'      => $types,
				'post_status'    => 'publish',
				's'              => $input,
				'search_columns' => array( 'post_title' ),
				'posts_per_page' => self::TOP_PAGES,
			)
		);
		foreach ( $found as $post ) {
			if ( 0 === strcasecmp( self::title( $post ), $input ) ) {
				$found = array( $post );
				break;
			}
		}
		if ( 1 === count( $found ) ) {
			return array(
				'path'    => self::path_of( $found[0] ),
				'post'    => $found[0],
				'matches' => array(),
			);
		}
		$none['matches'] = $found;
		return $none;
	}

	/**
	 * A post's canonical path.
	 *
	 * @param WP_Post $post The post.
	 * @return string
	 */
	public static function path_of( $post ) {
		return self::canonical_path( MMSAR_Agent_Log::request_path( (string) get_permalink( $post ) ) );
	}

	/**
	 * The site's offset from UTC, in seconds.
	 *
	 * @return int
	 */
	private static function offset() {
		return (int) wp_timezone()->getOffset( new DateTimeImmutable( 'now' ) );
	}

	/**
	 * One page's figures for a period.
	 *
	 * @param string $path   Canonical path.
	 * @param string $period A key of PERIODS.
	 * @return array compute()'s result, plus `first` (UTC datetime of the page's first visit, or ''),
	 *               `log_began` (the same for the whole log) and `referrals` (assistant => people).
	 */
	public static function get( $path, $period ) {
		$offset = self::offset();
		$today  = gmdate( 'Y-m-d', time() + $offset );
		$days   = self::PERIODS[ $period ] ?? 30;
		$began  = self::log_began();
		$start  = $days > 0
			? gmdate( 'Y-m-d', strtotime( $today . ' 12:00:00 UTC' ) - ( $days - 1 ) * DAY_IN_SECONDS )
			: ( '' !== $began ? gmdate( 'Y-m-d', strtotime( $began . ' UTC' ) + $offset ) : $today );
		$since  = gmdate( 'Y-m-d H:i:s', strtotime( $start . ' 00:00:00 UTC' ) - $offset );

		$out              = self::compute(
			self::load_rows( $path, $since, $offset ),
			array(
				'start'         => $start,
				'today'         => $today,
				'people_logged' => 'all' === MMSAR_Agent_Log::page_view_mode(),
			)
		);
		$out['first']     = self::first_visit( $path );
		$out['log_began'] = $began;
		// Stored by UTC day, and the front page as `/` wherever WordPress lives.
		$out['referrals'] = MMSAR_Referrals::get_for_path(
			self::home_path() === $path ? '/' : self::display_path( $path, self::find_post( $path ) ),
			$days > 0 ? $start : ''
		);
		return $out;
	}

	/**
	 * One page's last 30 days in the shape the `get-agent-log` ability returns.
	 *
	 * Maps are cast to objects so an empty one is `{}` in JSON, as the schema says, and not `[]`.
	 *
	 * @param string $path Canonical path.
	 * @return array
	 */
	public static function report( $path ) {
		$data = self::get( $path, '30' );
		$post = self::find_post( $path );
		$bots = array();
		foreach ( $data['groups'] as $group ) {
			foreach ( $group['bots'] as $bot ) {
				$bots[] = array(
					'name'             => $bot['name'],
					'crawler_category' => $group['category'],
					'identity'         => $bot['identity'],
					'visits'           => $bot['n'],
				) + $bot['formats'] + array( 'last_visit' => $bot['last'] );
			}
		}
		return array(
			'path'         => self::display_path( $path, $post ),
			'title'        => $post ? self::title( $post ) : '',
			'days'         => self::PERIODS['30'],
			'first_visit'  => $data['first'],
			'visits'       => (object) $data['mix']['totals'],
			'spoofed'      => $data['spoofed'],
			'bots'         => $bots,
			'not_found'    => (object) $data['notfound'],
			'ai_referrals' => (object) $data['referrals'],
		);
	}

	/**
	 * A page's rows, grouped.
	 *
	 * Two queries rather than one with an OR across columns: the first can use the index on
	 * `detail`, and the second reads only MCP calls. The hash test beside the index lookup makes the
	 * match exact, because the column's collation reads `/cafe/` and `/café/` as the same.
	 *
	 * @param string $path   Canonical path.
	 * @param string $since  UTC datetime to count from.
	 * @param int    $offset Site offset from UTC in seconds.
	 * @return array
	 */
	private static function load_rows( $path, $since, $offset ) {
		if ( ! MMSAR_Agent_Log::table_exists() ) {
			return array();
		}
		global $wpdb;
		$table  = MMSAR_Agent_Log::table();
		$hashes = self::hashes( $path );
		$like   = self::lookup( $path );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reading this plugin's own table; a cached read would show a stale log.
		$pages = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DATE( DATE_ADD( logged_at, INTERVAL %d SECOND ) ) AS day,
				       CASE WHEN surface LIKE %s THEN 'html'
				            WHEN surface LIKE %s THEN 'markdown'
				            WHEN surface LIKE %s THEN 'jsonld'
				            WHEN surface LIKE %s THEN 'notfound'
				            ELSE '' END AS format,
				       SUBSTRING_INDEX( detail, '?', 1 ) AS asked, agent, verified, client_type, COUNT(*) AS n, MAX( logged_at ) AS last
				FROM %i
				WHERE ( detail LIKE %s OR detail LIKE %s ) AND FIND_IN_SET( MD5( SUBSTRING_INDEX( detail, '?', 1 ) ), %s ) > 0 AND logged_at >= %s
				GROUP BY day, format, asked, agent, verified, client_type",
				$offset,
				'HTML page view%',
				'Markdown%',
				'JSON-LD%',
				'404%',
				$table,
				$like[0],
				$like[1],
				$hashes,
				$since
			),
			ARRAY_A
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- As above.
		$calls = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DATE( DATE_ADD( logged_at, INTERVAL %d SECOND ) ) AS day, 'mcp' AS format, '' AS asked, agent, verified, client_type, COUNT(*) AS n, MAX( logged_at ) AS last
				FROM %i
				WHERE detail LIKE %s AND surface = %s AND FIND_IN_SET( MD5( SUBSTRING_INDEX( SUBSTRING_INDEX( arguments, 'url=', -1 ), ' ', 1 ) ), %s ) > 0 AND logged_at >= %s
				GROUP BY day, agent, verified, client_type",
				$offset,
				$table,
				'tools/call%',
				MMSAR_Agent_Log::SURFACE_MCP,
				$hashes,
				$since
			),
			ARRAY_A
		);
		return array_merge( (array) $pages, (array) $calls );
	}

	/**
	 * The two LIKE patterns that let the `detail` index narrow a page's rows down before the hashes
	 * settle it: the page's own address with anything after it, and the front page's `/` forms.
	 *
	 * @param string $path Canonical path.
	 * @return string[]
	 */
	private static function lookup( $path ) {
		global $wpdb;
		if ( self::home_path() === $path ) {
			// Everything on the site starts with the front page's path, so its forms are named.
			return array( $wpdb->esc_like( $path ), $wpdb->esc_like( $path . '?' ) . '%' );
		}
		$bare = $wpdb->esc_like( mb_substr( rtrim( $path, '/' ), 0, 180 ) );
		return array( $bare . '%', $bare );
	}

	/**
	 * When a page was first visited, by anything.
	 *
	 * @param string $path Canonical path.
	 * @return string UTC datetime, or ''.
	 */
	public static function first_visit( $path ) {
		if ( ! MMSAR_Agent_Log::table_exists() ) {
			return '';
		}
		global $wpdb;
		$table  = MMSAR_Agent_Log::table();
		$hashes = self::hashes( $path );
		$like   = self::lookup( $path );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reading this plugin's own table; a cached read would show a stale log.
		$page = (string) $wpdb->get_var( $wpdb->prepare( "SELECT MIN( logged_at ) FROM %i WHERE ( detail LIKE %s OR detail LIKE %s ) AND FIND_IN_SET( MD5( SUBSTRING_INDEX( detail, '?', 1 ) ), %s ) > 0 AND ( surface LIKE %s OR surface LIKE %s OR surface LIKE %s )", $table, $like[0], $like[1], $hashes, 'HTML page view%', 'Markdown%', 'JSON-LD%' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- As above.
		$call = (string) $wpdb->get_var( $wpdb->prepare( "SELECT MIN( logged_at ) FROM %i WHERE detail LIKE %s AND surface = %s AND FIND_IN_SET( MD5( SUBSTRING_INDEX( SUBSTRING_INDEX( arguments, 'url=', -1 ), ' ', 1 ) ), %s ) > 0", $table, 'tools/call%', MMSAR_Agent_Log::SURFACE_MCP, $hashes ) );
		$both = array_filter( array( $page, $call ) );
		return $both ? min( $both ) : '';
	}

	/**
	 * When the log's oldest entry was recorded.
	 *
	 * @return string UTC datetime, or ''.
	 */
	public static function log_began() {
		if ( ! MMSAR_Agent_Log::table_exists() ) {
			return '';
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reading this plugin's own table; one indexed lookup.
		return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT MIN( logged_at ) FROM %i', MMSAR_Agent_Log::table() ) );
	}

	/**
	 * The posts and pages AI agents visited most in the last 30 days, computed or from cache.
	 *
	 * @return array[] compute_top()'s rows, each with a `title`.
	 */
	public static function top() {
		$cached = get_transient( self::CACHE_KEY );
		if ( is_array( $cached ) && isset( $cached['version'], $cached['pages'] ) && MMSAR_VERSION === $cached['version'] ) {
			return $cached['pages'];
		}
		if ( ! MMSAR_Agent_Log::table_exists() ) {
			return array();
		}
		global $wpdb;
		$offset = self::offset();
		$since  = gmdate( 'Y-m-d H:i:s', strtotime( gmdate( 'Y-m-d', time() + $offset ) . ' 00:00:00 UTC' ) - 29 * DAY_IN_SECONDS - $offset );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reading this plugin's own table; the result is cached for an hour.
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT CASE WHEN surface = %s THEN SUBSTRING_INDEX( SUBSTRING_INDEX( arguments, 'url=', -1 ), ' ', 1 ) ELSE SUBSTRING_INDEX( detail, '?', 1 ) END AS path,
				       CASE WHEN surface LIKE %s THEN 'markdown' ELSE '' END AS format,
				       agent, verified, client_type, COUNT(*) AS n
				FROM %i
				WHERE logged_at >= %s AND ( surface LIKE %s OR surface LIKE %s OR surface LIKE %s OR ( surface = %s AND arguments LIKE %s ) )
				GROUP BY path, format, agent, verified, client_type",
				MMSAR_Agent_Log::SURFACE_MCP,
				'Markdown%',
				MMSAR_Agent_Log::table(),
				$since,
				'HTML page view%',
				'Markdown%',
				'JSON-LD%',
				MMSAR_Agent_Log::SURFACE_MCP,
				'%url=%'
			),
			ARRAY_A
		);
		$pages = array();
		// Archives, embeds and the like are passed over. The cap stops a log full of addresses that
		// are not posts from turning into hundreds of lookups.
		foreach ( array_slice( self::compute_top( (array) $rows ), 0, 6 * self::TOP_PAGES ) as $page ) {
			$post = self::find_post( $page['path'] );
			if ( ! $post && self::home_path() !== $page['path'] ) {
				continue;
			}
			$page['title'] = $post ? self::title( $post ) : __( 'Home page', 'make-my-site-agent-ready' );
			$page['path']  = self::display_path( $page['path'], $post );
			$pages[]       = $page;
			if ( count( $pages ) >= self::TOP_PAGES ) {
				break;
			}
		}
		set_transient(
			self::CACHE_KEY,
			array(
				'version' => MMSAR_VERSION,
				'pages'   => $pages,
			),
			HOUR_IN_SECONDS
		);
		return $pages;
	}

	/**
	 * What an agent can read at a page, and why not where it can't.
	 *
	 * @param WP_Post|null $post The page, or null for an address that is not a post.
	 * @return array[] Each `ok`, `label`, `url` ('' for none) and `note` ('' for none).
	 */
	public static function readiness( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return array(
				array(
					'ok'    => false,
					'label' => __( 'Only the HTML page', 'make-my-site-agent-ready' ),
					'url'   => '',
					'note'  => __( 'Markdown and JSON-LD versions exist for single posts and pages, and this address isn\'t one.', 'make-my-site-agent-ready' ),
				),
			);
		}

		$front = (int) get_option( 'page_on_front' ) === $post->ID && 'page' === get_option( 'show_on_front' );
		$url   = (string) get_permalink( $post );
		$why   = '';
		if ( '' !== (string) $post->post_password ) {
			$why = __( 'the page has a password', 'make-my-site-agent-ready' );
		} elseif ( ! MMSAR_JSONLD::post_is_servable( $post ) ) {
			$why = __( 'this content type isn\'t switched on under Settings > Agent-Ready', 'make-my-site-agent-ready' );
		}
		$off = __( 'switched off under Settings > Agent-Ready', 'make-my-site-agent-ready' );

		$md_why = ! mmsar_feature_enabled( 'markdown' ) ? $off : $why;
		$tokens = MMSAR_Markdown_Tokens::estimate( (string) get_post_meta( $post->ID, '_llmmd_content', true ) );
		$out    = array();
		$out[]  = '' === $md_why
			? array(
				'ok'    => true,
				'label' => __( 'Markdown version', 'make-my-site-agent-ready' ),
				'url'   => $front ? rtrim( home_url(), '/' ) . '/index.md' : rtrim( $url, '/' ) . '.md',
				/* translators: %s: approximate number of tokens */
				'note'  => $tokens > 0 ? sprintf( _n( 'about %s token', 'about %s tokens', $tokens, 'make-my-site-agent-ready' ), number_format_i18n( $tokens ) ) : '',
			)
			: array(
				'ok'    => false,
				'label' => __( 'No Markdown version', 'make-my-site-agent-ready' ),
				'url'   => '',
				'note'  => $md_why,
			);

		$ld_why = ! mmsar_feature_enabled( 'jsonld' ) ? $off : $why;
		if ( '' === $ld_why && ! MMSAR_JSONLD::has_source() ) {
			$ld_why = __( 'nothing on this site writes structured data', 'make-my-site-agent-ready' );
		}
		$out[] = array(
			'ok'    => '' === $ld_why,
			'label' => '' === $ld_why ? __( 'JSON-LD version', 'make-my-site-agent-ready' ) : __( 'No JSON-LD version', 'make-my-site-agent-ready' ),
			'url'   => '' === $ld_why ? MMSAR_JSONLD::url_for_permalink( $url, $front, home_url( '/' ) ) : '',
			'note'  => $ld_why,
		);

		$list_why = $why;
		if ( ! mmsar_feature_enabled( 'llms_txt' ) ) {
			$list_why = __( 'llms.txt is switched off under Settings > Agent-Ready', 'make-my-site-agent-ready' );
		} elseif ( '' === $why && ! $front && MMSAR_Noindex::is_excluded( $post ) ) {
			$list_why = __( 'your SEO plugin marks it noindex', 'make-my-site-agent-ready' );
		}
		$out[] = array(
			'ok'    => '' === $list_why,
			'label' => '' === $list_why ? __( 'Listed in llms.txt', 'make-my-site-agent-ready' ) : __( 'Not listed in llms.txt', 'make-my-site-agent-ready' ),
			'url'   => '',
			'note'  => $list_why,
		);
		return $out;
	}
}
