<?php
/**
 * The Agent Log admin screen.
 *
 * A page of its own rather than a section on the settings screen: a settings screen is for
 * configuration, and this is data that grows. Keeping them apart is what makes pagination and a
 * retention control possible without the log pushing the settings off-screen.
 *
 * @package Make_My_Site_Agent_Ready
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * MMSAR agent log screen.
 */
class MMSAR_Agent_Log_Page {

	const SLUG     = 'mmsar-agent-log';
	const PER_PAGE = 50;

	/**
	 * Visits per page in the journeys view.
	 *
	 * Lower than PER_PAGE because a visit is not a row: each one opens into its own list of
	 * requests, so a page of fifty would be several hundred lines of path.
	 */
	const VISITS_PER_PAGE = 20;

	/**
	 * The four views of the same log, in tab order.
	 *
	 * The list (the "Logs" tab) is the default again since 1.71.0. The Summary was the default
	 * from 1.55.0, and in use it was the wrong door: the person opening this screen mostly wants
	 * to see what just happened, and the buttons that act on the log live on the list. Journeys
	 * answer a different question — what one caller did in sequence — and that question is asked
	 * less often, from a link or a tab rather than on arrival. Pages (1.80.0) answers a third: what
	 * happened at one address.
	 */
	const VIEWS = array( 'list', 'summary', 'journeys', 'pages' );

	/**
	 * Rows read per query while streaming an export.
	 *
	 * The export walks the entire log, which can be far larger than anything the screen shows, so
	 * it is written out in batches rather than loaded into an array first. Whatever the log holds,
	 * peak memory is one batch.
	 */
	const EXPORT_BATCH = 500;

	/**
	 * Init.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_styles' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_post_mmsar_export_agent_log', array( __CLASS__, 'handle_export' ) );
		add_action( 'admin_post_mmsar_verify_agent_log', array( __CLASS__, 'handle_verify' ) );
		add_action( 'admin_post_mmsar_recheck_agent_log', array( __CLASS__, 'handle_recheck' ) );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_action' ), 10, 2 );
		add_filter( 'page_row_actions', array( __CLASS__, 'row_action' ), 10, 2 );
	}

	/**
	 * Add menu.
	 *
	 * @return void
	 */
	public static function add_menu() {
		add_options_page(
			__( 'Agent Log', 'make-my-site-agent-ready' ),
			__( 'Agent Log', 'make-my-site-agent-ready' ),
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * The few styles inline attributes cannot carry: hover states on the identity tiles and chart bars.
	 *
	 * Attached to core's `common` stylesheet, which every admin screen loads, so this adds no file
	 * and no request.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public static function enqueue_styles( $hook ) {
		if ( 'settings_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_add_inline_style(
			'common',
			'.mmsar-idtile{flex:1 1 7rem;padding:.6rem 1.1rem;border-right:1px solid #f0f0f1;color:inherit;text-decoration:none;}'
			. 'a.mmsar-idtile:hover,a.mmsar-idtile:focus{background:#f6f7f7;color:inherit;}'
			. '.mmsar-idtile.is-active{background:#f0f6fc;box-shadow:inset 0 -2px 0 #2271b1;}'
			. '.mmsar-chart .mmsar-bar:hover .mmsar-hit{fill:#f0f0f1;}'
			. '.mmsar-ptable{width:100%;border-collapse:collapse;}'
			. '.mmsar-ptable th{font-weight:400;font-size:12px;color:#50575e;text-align:left;padding:.3rem .4rem;white-space:nowrap;}'
			. '.mmsar-ptable td{padding:.4rem;border-top:1px solid #f0f0f1;vertical-align:top;}'
			. '.mmsar-ptable .r{text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums;}'
			. '.mmsar-ptable tbody.g td{background:#f6f7f7;border-top:1px solid #dcdcde;color:#1d2327;}'
			. '.mmsar-ptable tbody[hidden]{display:none;}'
			. '.mmsar-group{background:none;border:0;padding:0;font-weight:600;color:#2271b1;cursor:pointer;text-align:left;}'
			. '.mmsar-group:before{content:"\\25B8\\00a0";}.mmsar-group[aria-expanded=true]:before{content:"\\25BE\\00a0";}'
			. '.mmsar-pcard{background:#fff;border:1px solid #c3c4c7;padding:.8rem 1.1rem;}'
			. '.mmsar-pcard h3{margin:0 0 .5rem;font-size:14px;}'
			. '.mmsar-pcard ul{margin:0;}.mmsar-pcard li{margin:0;padding:.35rem 0;border-top:1px solid #f0f0f1;}.mmsar-pcard li:first-child{border-top:0;}'
			. '.mmsar-count{display:flex;justify-content:space-between;gap:.6rem;}'
		);
	}

	/**
	 * Register settings.
	 *
	 * @return void
	 */
	public static function register_settings() {
		register_setting(
			'mmsar_agent_log_group',
			MMSAR_Agent_Log::LIMIT_OPTION,
			array(
				'sanitize_callback' => 'absint',
				'default'           => 0,
			)
		);
	}

	/**
	 * Verifies a large batch of entries on request, then comes back with a count.
	 *
	 * The trickle on render decides ten addresses at a time, which keeps a live log current but
	 * would take a hundred and fifty page loads to work through a backlog the size of this site's
	 * own. This is how that backlog actually clears: one press, a few hundred addresses, its own
	 * time budget so the request cannot hang, and a report of what it found.
	 *
	 * @return void
	 */
	public static function handle_verify() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'make-my-site-agent-ready' ) );
		}
		if ( ! isset( $_POST['mmsar_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mmsar_nonce'] ) ), 'mmsar_verify_agent_log' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'make-my-site-agent-ready' ) );
		}

		// Read here rather than in the redirect helper: the nonce check above is in this function,
		// which is what lets the sniff see a $_POST read as guarded.
		$return = isset( $_POST['mmsar_return'] ) ? sanitize_key( wp_unslash( $_POST['mmsar_return'] ) ) : '';
		$back   = self::back_args_from_post( $return );

		$done = MMSAR_Agent_Log_Verify::run_batch(
			MMSAR_Agent_Log_Verify::BUTTON_IPS,
			MMSAR_Agent_Log_Verify::BUTTON_BUDGET
		);

		self::redirect_after_pass(
			array(
				'mmsar_verified'     => (int) $done['rows'],
				'mmsar_verified_ips' => (int) $done['ips'],
				'mmsar_verify_done'  => empty( $done['exhausted'] ) ? '0' : '1',
			),
			$return,
			$back
		);
	}

	/**
	 * Sends the browser back to wherever the button was pressed.
	 *
	 * The verify and re-check buttons exist in two places as of 1.29.0 — this screen and the
	 * dashboard widget — and always returning to the log screen would answer the question by
	 * moving the person who asked it. On this screen that goes for the view and its filters too
	 * (1.71.0): before, a press on the list came back on whichever view was the default, with
	 * the filters gone.
	 *
	 * The destination is chosen from fixed values rather than taken from the request. A posted URL
	 * to redirect to is an open redirect waiting to happen even behind `wp_safe_redirect()`, so the
	 * form posts the view and filters as fields and they are validated like any other filter.
	 *
	 * @param array  $args   Query args describing what the pass did.
	 * @param string $origin Where the button was pressed: `dashboard`, or a view of this screen.
	 * @param array  $back   View and filter arguments from back_args_from_post().
	 * @return void
	 */
	private static function redirect_after_pass( $args, $origin, $back ) {
		if ( 'dashboard' === $origin ) {
			wp_safe_redirect( add_query_arg( $args, admin_url( 'index.php' ) ) );
			exit;
		}

		wp_safe_redirect( add_query_arg( array_merge( $back, $args ), admin_url( 'options-general.php' ) ) );
		exit;
	}

	/**
	 * The view and filters a verify or re-check form was posted from, validated.
	 *
	 * Only the list and journeys views carry these buttons. Anything else, including a form from
	 * before 1.71.0 that posted no view, goes back to the list.
	 *
	 * @param string $origin The posted `mmsar_return` value, already sanitized.
	 * @return array Query arguments for this screen, `page` included.
	 */
	private static function back_args_from_post( $origin ) {
		$view = in_array( $origin, array( 'list', 'journeys' ), true ) ? $origin : 'list';
		$ip   = '';
		$one  = '';
		if ( 'journeys' === $view ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The caller verified its nonce before reaching this.
			$ip = isset( $_POST['mmsar_ip'] ) ? sanitize_text_field( wp_unslash( $_POST['mmsar_ip'] ) ) : '';
			$ip = ( '' !== $ip && filter_var( $ip, FILTER_VALIDATE_IP ) ) ? $ip : '';
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- As above.
			$one = ( isset( $_POST['mmsar_single'] ) && '1' === sanitize_key( wp_unslash( $_POST['mmsar_single'] ) ) ) ? '1' : '';
		}

		return self::filter_args(
			self::filters_from_post(),
			array(
				'view'   => $view,
				'ip'     => $ip,
				'single' => $one,
			)
		);
	}

	/**
	 * The current filters as hidden form fields, named as the screen's own query arguments.
	 *
	 * @param array $filters Filter set.
	 * @return void
	 */
	private static function render_hidden_filters( $filters ) {
		foreach ( array(
			'verdict' => 'verdicts',
			'client'  => 'clients',
			'surface' => 'categories',
			'crawler' => 'crawlers',
			'signal'  => 'signals',
		) as $arg => $key ) {
			foreach ( ( $filters[ $key ] ?? array() ) as $value ) {
				printf( '<input type="hidden" name="%1$s[]" value="%2$s">', esc_attr( $arg ), esc_attr( $value ) );
			}
		}
		foreach ( array( 'path', 'bot' ) as $arg ) {
			if ( ! empty( $filters[ $arg ] ) ) {
				printf( '<input type="hidden" name="%1$s" value="%2$s">', esc_attr( $arg ), esc_attr( $filters[ $arg ] ) );
			}
		}
	}

	/**
	 * The page and bot filters from a request, which are single values rather than ticked lists.
	 *
	 * Neither can be checked against a list: the page may be gone and the bot unknown to this
	 * version. The path is reduced to its canonical form and both only ever reach a query hashed.
	 *
	 * @param array $raw Unslashed request values.
	 * @return array{path: string, bot: string}
	 */
	private static function single_filters( $raw ) {
		$path = isset( $raw['path'] ) && is_string( $raw['path'] ) ? MMSAR_Agent_Pages::path_from_input( sanitize_text_field( $raw['path'] ) ) : '';
		$bot  = isset( $raw['bot'] ) && is_string( $raw['bot'] ) ? sanitize_text_field( $raw['bot'] ) : '';
		return array(
			'path' => $path,
			'bot'  => $bot,
		);
	}

	/**
	 * The fields a verify or re-check form posts so the browser comes back to this view.
	 *
	 * @param string $view    Current view.
	 * @param array  $filters Current filter set.
	 * @param string $ip      Current address filter.
	 * @return void
	 */
	private static function render_back_fields( $view, $filters, $ip ) {
		echo '<input type="hidden" name="mmsar_return" value="' . esc_attr( $view ) . '">';
		self::render_hidden_filters( $filters );
		if ( 'journeys' === $view ) {
			echo '<input type="hidden" name="mmsar_ip" value="' . esc_attr( $ip ) . '">';
			if ( ! self::current_multi_only() ) {
				echo '<input type="hidden" name="mmsar_single" value="1">';
			}
		}
	}

	/**
	 * Reconsiders every entry whose identity could not be decided.
	 *
	 * A verdict is only as good as what this plugin knew when it was reached, and that changes: a
	 * `nodns` or an `unverifiable` means "no method available", not "the caller is a mystery
	 * forever". When an operator's suffix or range file is added, the rows it would now answer are
	 * sitting in the log holding the old non-answer. This is how they get another look.
	 *
	 * `verified` and `failed` are left alone — see MMSAR_Agent_Log::recheckable_verdicts().
	 *
	 * The cached verdicts have to go first. `unverifiable` is cached against the address for a
	 * week, so resetting the rows without clearing the cache would re-read the same stale answer
	 * and accomplish nothing at all.
	 *
	 * @return void
	 */
	public static function handle_recheck() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'make-my-site-agent-ready' ) );
		}
		if ( ! isset( $_POST['mmsar_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mmsar_nonce'] ) ), 'mmsar_recheck_agent_log' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'make-my-site-agent-ready' ) );
		}

		// See handle_verify(): read while the nonce check is still in scope.
		$return = isset( $_POST['mmsar_return'] ) ? sanitize_key( wp_unslash( $_POST['mmsar_return'] ) ) : '';
		$back   = self::back_args_from_post( $return );

		// Both lists: get_undecided_pairs() covers the verdicts a re-check has always reopened, and
		// get_recheckable_pairs() is the set actually about to be reset — which now includes rows
		// that read `unclaimed` until this plugin learned the name they claim. Forgetting is
		// idempotent, so the overlap between them costs nothing and missing one would hand the
		// re-run a cached answer from before the name was known.
		$to_forget = array_merge( MMSAR_Agent_Log::get_undecided_pairs(), MMSAR_Agent_Log::get_recheckable_pairs() );
		foreach ( $to_forget as $pair ) {
			MMSAR_Agent_Log_Verify::forget(
				isset( $pair['agent'] ) ? $pair['agent'] : '',
				isset( $pair['ip'] ) ? $pair['ip'] : ''
			);
		}

		$before = MMSAR_Agent_Log::get_verification_summary();
		$fixed  = MMSAR_Agent_Log::recheck_failed();
		$reset  = MMSAR_Agent_Log::reset_undecided();
		$done   = MMSAR_Agent_Log_Verify::run_batch(
			MMSAR_Agent_Log_Verify::BUTTON_IPS,
			MMSAR_Agent_Log_Verify::BUTTON_BUDGET
		);

		// Report what moved, not merely what was touched. A pass that reopened rows and wrote back
		// the same verdicts is a legitimate outcome and should say so, rather than reporting a
		// count that looks like progress.
		$after   = MMSAR_Agent_Log::get_verification_summary();
		$changed = 0;
		foreach ( $after['counts'] as $verdict => $count ) {
			$was = isset( $before['counts'][ $verdict ] ) ? (int) $before['counts'][ $verdict ] : 0;
			if ( $count > $was ) {
				$changed += $count - $was;
			}
		}

		self::redirect_after_pass(
			array(
				'mmsar_rechecked'    => (int) $reset + (int) $fixed,
				'mmsar_changed'      => (int) $changed,
				'mmsar_verified_ips' => (int) $done['ips'],
			),
			$return,
			$back
		);
	}

	/**
	 * Streams the whole log as a CSV download.
	 *
	 * @return void
	 */
	public static function handle_export() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'make-my-site-agent-ready' ) );
		}
		if ( ! isset( $_POST['mmsar_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mmsar_nonce'] ) ), 'mmsar_export_agent_log' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'make-my-site-agent-ready' ) );
		}

		// The export mirrors the screen unless asked for everything, so "export what I am looking at"
		// is the default reading of the button next to a filtered table.
		$scope   = isset( $_POST['mmsar_export_scope'] ) ? sanitize_key( wp_unslash( $_POST['mmsar_export_scope'] ) ) : 'view';
		$filters = 'all' === $scope ? array( 'clients' => array_merge( MMSAR_Agent_Log::client_types(), array( 'unrecorded' ) ) ) : self::filters_from_post();

		$filename = 'agent-log-' . ( 'all' === $scope ? 'all-' : '' ) . gmdate( 'Y-m-d' ) . '.csv';

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=' . $filename );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Writing to the response body, which WP_Filesystem does not address.
		$handle = fopen( 'php://output', 'w' );
		if ( false === $handle ) {
			wp_die( esc_html__( 'Could not start the export.', 'make-my-site-agent-ready' ) );
		}

		// Column names rather than the screen's labels: this file is meant to be parsed. The suffix
		// on the timestamp is not decoration — the rows are stored in UTC while the screen renders
		// them in the site's timezone, and a bare "logged_at" would leave a reader comparing an
		// exported row against the screen with no way to tell which one they were holding.
		// Appended, never reordered: the column order is documented and something is parsing it.
		fputcsv( $handle, array( 'logged_at_utc', 'agent', 'surface', 'detail', 'ip', 'verified', 'verified_at_utc', 'client_type', 'signature_agent', 'same_site', 'cloud_network', 'arguments', 'user_agent', 'ans_name' ) );

		$cursor = 0;
		do {
			$rows  = MMSAR_Agent_Log::get_entries_before( $cursor, self::EXPORT_BATCH, $filters );
			$count = count( $rows );
			foreach ( $rows as $row ) {
				$signals = MMSAR_Agent_Log_Signals::for_row( $row );
				fputcsv(
					$handle,
					array(
						self::csv_cell( isset( $row['logged_at'] ) ? $row['logged_at'] : '' ),
						self::csv_cell( isset( $row['agent'] ) ? $row['agent'] : '' ),
						self::csv_cell( isset( $row['surface'] ) ? $row['surface'] : '' ),
						self::csv_cell( isset( $row['detail'] ) ? $row['detail'] : '' ),
						self::csv_cell( isset( $row['ip'] ) ? $row['ip'] : '' ),
						self::csv_cell( isset( $row['verified'] ) ? $row['verified'] : '' ),
						self::csv_cell( isset( $row['verified_at'] ) ? (string) $row['verified_at'] : '' ),
						self::csv_cell( isset( $row['client_type'] ) ? $row['client_type'] : '' ),
						self::csv_cell( $signals['signature_agent'] ),
						null === $signals['same_site'] ? '' : ( $signals['same_site'] ? '1' : '0' ),
						self::csv_cell( null === $signals['cloud_network'] ? '' : $signals['cloud_network'] ),
						self::csv_cell( isset( $row['arguments'] ) ? $row['arguments'] : '' ),
						self::csv_cell( isset( $row['ua_full'] ) ? $row['ua_full'] : '' ),
						self::csv_cell( $signals['ans_name'] ),
					)
				);
				$cursor = (int) $row['id'];
			}
		} while ( self::EXPORT_BATCH === $count );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing the response body handle opened above.
		fclose( $handle );
		exit;
	}

	/**
	 * The filter set carried on the export, verify and re-check forms, validated the same way the
	 * screen validates it.
	 *
	 * @return array{verdicts: string[], clients: string[], categories: string[]}
	 */
	private static function filters_from_post() {
		$pick = static function ( $key, $allowed ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The caller verified its form's nonce before reaching this.
			$raw = isset( $_POST[ $key ] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST[ $key ] ) ) : array();
			return array_values( array_intersect( $raw, $allowed ) );
		};

		return array(
			'verdicts'   => $pick( 'verdict', array_merge( MMSAR_Agent_Log_Verify::verdicts(), array( 'pending' ) ) ),
			'clients'    => $pick( 'client', array_merge( MMSAR_Agent_Log::client_types(), array( 'unrecorded' ) ) ),
			'categories' => $pick( 'surface', MMSAR_Agent_Log::categories() ),
			'crawlers'   => $pick( 'crawler', array_merge( MMSAR_Agent_Log::crawler_categories(), array( MMSAR_Agent_Log::CRAWLER_UNRECOGNISED ) ) ),
			'signals'    => $pick( 'signal', MMSAR_Agent_Log_Signals::signals() ),
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce as above; sanitized in single_filters().
		) + self::single_filters( wp_unslash( $_POST ) );
	}

	/**
	 * Neutralizes a value that a spreadsheet would read as a formula.
	 *
	 * The agent column holds a user-agent string, which is supplied by whoever made the request and
	 * is stored verbatim so unknown clients stay identifiable. A cell opening with =, +, -, @ or a
	 * control character is executed as a formula by Excel and several other spreadsheets on open,
	 * which turns a log of untrusted strings into a small remote-code path on the reader's machine.
	 * Prefixing an apostrophe makes the cell text; the spreadsheet hides the prefix, and a parser
	 * that is not a spreadsheet sees one extra leading character on the few rows that need it.
	 *
	 * @param string $value Raw cell value.
	 * @return string Value safe to write.
	 */
	private static function csv_cell( $value ) {
		$value = (string) $value;
		if ( '' === $value ) {
			return $value;
		}
		return ( false !== strpos( "=+-@\t\r", $value[0] ) ) ? "'" . $value : $value;
	}

	/**
	 * The requested page number, clamped to what exists.
	 *
	 * Kept in its own method so the request variable is read, bounded and turned into an integer in
	 * one place, well away from anything that renders — both easier to check by eye and clearer to
	 * a static analyser than the same three steps inlined among the output.
	 *
	 * @param int $pages Total number of pages.
	 * @return int Page number between 1 and $pages.
	 */
	private static function current_page( $pages ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination of an admin screen.
		$requested = isset( $_GET['paged'] ) ? absint( wp_unslash( $_GET['paged'] ) ) : 1;
		return (int) max( 1, min( (int) $pages, $requested ) );
	}

	/**
	 * The filter set currently requested, validated against what exists.
	 *
	 * Read as arrays so several values can be selected on each axis: "agent documents and markdown",
	 * "crawlers and browsers". Everything is whitelisted here, and the query layer whitelists again.
	 *
	 * @return array{verdicts: string[], clients: string[], categories: string[]}
	 */
	private static function current_filters() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filtering of an admin screen.
		$raw = wp_unslash( $_GET );

		$pick = static function ( $key, $allowed ) use ( $raw ) {
			$vals = isset( $raw[ $key ] ) ? (array) $raw[ $key ] : array();
			$vals = array_map( 'sanitize_key', array_map( 'strval', $vals ) );
			return array_values( array_intersect( $vals, $allowed ) );
		};

		return array(
			'verdicts'   => $pick( 'verdict', array_merge( MMSAR_Agent_Log_Verify::verdicts(), array( 'pending' ) ) ),
			'clients'    => $pick( 'client', array_merge( MMSAR_Agent_Log::client_types(), array( 'unrecorded' ) ) ),
			'categories' => $pick( 'surface', MMSAR_Agent_Log::categories() ),
			'crawlers'   => $pick( 'crawler', array_merge( MMSAR_Agent_Log::crawler_categories(), array( MMSAR_Agent_Log::CRAWLER_UNRECOGNISED ) ) ),
			'signals'    => $pick( 'signal', MMSAR_Agent_Log_Signals::signals() ),
		) + self::single_filters( $raw );
	}

	/**
	 * Which view is being asked for.
	 *
	 * The list is the default (again, since 1.71.0; the Summary was from 1.55.0). Every URL built
	 * names its view, so a link to the Summary, such as the dashboard widget's, keeps opening the
	 * Summary.
	 *
	 * @return string One of VIEWS.
	 */
	private static function current_view() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view selection on an admin screen.
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
		return in_array( $view, self::VIEWS, true ) ? $view : 'list';
	}

	/**
	 * The single address the journeys view is narrowed to, if any.
	 *
	 * Validated as an address rather than merely escaped, so the value that reaches the query is
	 * one of a closed shape whatever arrives in the URL. Both forms this log stores pass: a full
	 * address, and the reduced `1.2.3.0` / `2001:db8:1:2::` forms written for unrecognised clients
	 * are themselves valid addresses.
	 *
	 * @return string Address, or empty string.
	 */
	private static function current_ip() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filtering of an admin screen.
		$ip = isset( $_GET['ip'] ) ? sanitize_text_field( wp_unslash( $_GET['ip'] ) ) : '';
		return ( '' !== $ip && filter_var( $ip, FILTER_VALIDATE_IP ) ) ? $ip : '';
	}

	/**
	 * Whether the journeys view is hiding visits of a single request.
	 *
	 * On by default, and this is the setting that makes the view readable rather than a preference:
	 * most callers arrive once, take one file and leave, so a list that includes them is mostly
	 * one-hop entries with the actual journeys scattered among them — which is the flat list again,
	 * only longer. The unticked box is there because "how many callers took exactly one thing" is
	 * a real question, just not this view's default one.
	 *
	 * @return bool
	 */
	private static function current_multi_only() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filtering of an admin screen.
		return ! isset( $_GET['single'] ) || '1' !== $_GET['single'];
	}

	/**
	 * Whether any filter is actually narrowing the view.
	 *
	 * @param array $filters Filter set.
	 * @return bool
	 */
	private static function filters_active( $filters ) {
		return (bool) ( $filters['verdicts'] || $filters['clients'] || $filters['categories'] || $filters['crawlers'] || ! empty( $filters['signals'] ) || ! empty( $filters['path'] ) || ! empty( $filters['bot'] ) );
	}

	/**
	 * The current filters as query arguments, for building URLs that keep them.
	 *
	 * @param array $filters Filter set.
	 * @param array $extra   Additional arguments to carry — view, ip, single. Empty values are
	 *                       dropped, so the list view's URLs stay exactly as they were before the
	 *                       second view existed.
	 * @return array
	 */
	private static function filter_args( $filters, $extra = array() ) {
		$args = array( 'page' => self::SLUG );
		foreach ( array(
			'verdict' => 'verdicts',
			'client'  => 'clients',
			'surface' => 'categories',
			'crawler' => 'crawlers',
			'signal'  => 'signals',
		) as $arg => $key ) {
			if ( ! empty( $filters[ $key ] ) ) {
				$args[ $arg ] = $filters[ $key ];
			}
		}
		foreach ( array( 'path', 'bot' ) as $arg ) {
			if ( ! empty( $filters[ $arg ] ) ) {
				// Encoded here because add_query_arg() does not, and a path may hold `&` or `+`.
				$args[ $arg ] = rawurlencode( $filters[ $arg ] );
			}
		}
		foreach ( (array) $extra as $arg => $value ) {
			if ( '' !== $value && null !== $value ) {
				$args[ $arg ] = $value;
			}
		}
		return $args;
	}

	/**
	 * The view-state arguments that every URL and form on this screen has to carry.
	 *
	 * Kept in one place because forgetting one of them is a bug that reads as the screen resetting
	 * itself: paginating out of the journeys view, or losing the address a link narrowed to.
	 *
	 * @param string $view Current view.
	 * @param string $ip   Current address filter.
	 * @return array
	 */
	private static function view_args( $view, $ip ) {
		return array(
			'view'   => $view,
			'ip'     => $ip,
			'single' => ( 'journeys' === $view && ! self::current_multi_only() ) ? '1' : '',
		);
	}

	/**
	 * The small crawler-category line shown under an agent name.
	 *
	 * Empty for a row that names no recognised crawler: "Unrecognised" under every browser and
	 * script would be noise on the rows that are most of the log.
	 *
	 * @param string $agent Stored agent value.
	 * @return string Escaped HTML, or an empty string.
	 */
	private static function crawler_tag( $agent ) {
		$category = MMSAR_Agent_Log::crawler_category( $agent );
		if ( '' === $category ) {
			return '';
		}
		return '<br><span style="font-size:11px;color:#8c8f94;">' . esc_html( MMSAR_Agent_Log::crawler_category_label( $category ) ) . '</span>';
	}

	/**
	 * One checkbox group in the filter bar.
	 *
	 * @param string   $name     Query argument name.
	 * @param string   $legend   Group label.
	 * @param array    $options  value => label.
	 * @param string[] $selected Currently ticked values.
	 * @param array    $counts   Optional value => count.
	 * @param array    $titles   Optional value => hover text explaining what the option covers.
	 * @return void
	 */
	private static function render_filter_group( $name, $legend, $options, $selected, $counts = array(), $titles = array() ) {
		echo '<fieldset style="margin:0 2rem .5rem 0;display:inline-block;vertical-align:top;">';
		echo '<legend style="font-weight:600;padding:0 0 .25rem;">' . esc_html( $legend ) . '</legend>';
		foreach ( $options as $value => $label ) {
			$text = isset( $counts[ $value ] ) ? $label . ' (' . number_format_i18n( $counts[ $value ] ) . ')' : $label;
			$hint = isset( $titles[ $value ] ) ? (string) $titles[ $value ] : '';

			// The hint hangs off a span rather than the label, so the dotted underline marks the
			// words it explains instead of the whole row including the checkbox.
			$rendered = '' === $hint
				? esc_html( $text )
				: '<span title="' . esc_attr( $hint ) . '" style="border-bottom:1px dotted #787c82;cursor:help;">' . esc_html( $text ) . '</span>';

			printf(
				'<label style="display:block;white-space:nowrap;"><input type="checkbox" name="%1$s[]" value="%2$s" %3$s> %4$s</label>',
				esc_attr( $name ),
				esc_attr( $value ),
				checked( in_array( $value, $selected, true ), true, false ),
				wp_kses_post( $rendered )
			);
		}
		echo '</fieldset>';
	}

	/**
	 * Hover text for each Surface option, saying what the category actually contains.
	 *
	 * "Agent documents" is the one that needs it. It is the residual category, so its name cannot
	 * describe it and the answer changes as surfaces are added — which is why it is read back out
	 * of the log rather than written down here. The others are named after exactly what they hold,
	 * so they get a fixed sentence that adds the part the name leaves out.
	 *
	 * @return array<string, string> Category value => hover text.
	 */
	private static function surface_hints() {
		$hints = array(
			MMSAR_Agent_Log::CAT_MARKDOWN => __( 'Markdown versions of your pages — a .md address, or an ordinary URL where the client asked for markdown.', 'make-my-site-agent-ready' ),
			MMSAR_Agent_Log::CAT_HTML     => __( 'Ordinary page views. Recorded as a denominator so shares can be worked out honestly, not as agent traffic.', 'make-my-site-agent-ready' ),
			MMSAR_Agent_Log::CAT_NOTFOUND => __( 'Requests for addresses that do not exist. What was asked for is listed under the table.', 'make-my-site-agent-ready' ),
			MMSAR_Agent_Log::CAT_ROBOTS   => __( 'Crawlers reading robots.txt before deciding what to fetch — neither a page view nor an agent document. Before 1.49.0 these were stored as HTML page views; they are counted here all the same. A physical robots.txt file is served without WordPress and cannot be seen.', 'make-my-site-agent-ready' ),
			MMSAR_Agent_Log::CAT_WEBMCP   => __( 'Tool calls from an AI agent working in a visitor\'s browser, through WebMCP. Shown even though a browser made them. Requests for webmcp.json are under Agent documents.', 'make-my-site-agent-ready' ),
			MMSAR_Agent_Log::CAT_MCP      => __( 'Calls to the MCP server: connecting, listing its tools, and each tool call, with what was asked for. The MCP description files (mcp.json, the server card) are under Agent documents. Before 1.59.0 these calls were counted there too.', 'make-my-site-agent-ready' ),
			MMSAR_Agent_Log::CAT_FEED     => __( 'RSS and Atom feeds — the main feed, comment feeds, and category, tag and author feeds — including polls that found nothing new. Recorded since 1.49.0.', 'make-my-site-agent-ready' ),
		);

		$surfaces = MMSAR_Agent_Log::get_surfaces_in_category( MMSAR_Agent_Log::CAT_DOCS );
		if ( empty( $surfaces ) ) {
			$hints[ MMSAR_Agent_Log::CAT_DOCS ] = __( 'The agent-facing documents this plugin serves — llms.txt, the catalogs, the MCP and Agent Skills files, and anything else that is not a page view, a markdown response, a 404, robots.txt, a feed, an MCP call or a WebMCP call. Nothing has been requested yet.', 'make-my-site-agent-ready' );
			return $hints;
		}

		$parts = array();
		foreach ( $surfaces as $row ) {
			$parts[] = $row['surface'] . ' (' . number_format_i18n( (int) $row['total'] ) . ')';
		}
		$hints[ MMSAR_Agent_Log::CAT_DOCS ] = __( 'Everything served to agents that is not a page view, a markdown response, a 404, robots.txt, a feed, an MCP call or a WebMCP call:', 'make-my-site-agent-ready' )
			. "\n\n" . implode( " \xC2\xB7 ", $parts );

		return $hints;
	}

	/**
	 * Hover text for each Signals option, stating what it can and cannot tell.
	 *
	 * The limits are the point of these. Each signal is easy to over-read, and the screen is where
	 * someone will over-read it.
	 *
	 * @return array<string, string> Signal value => hover text.
	 */
	private static function signal_hints() {
		$captured = MMSAR_Agent_Log_Signals::cloud_ranges_captured();
		return array(
			MMSAR_Agent_Log_Signals::SIGNED    => __( 'The request carried a Web Bot Auth signature naming an operator, which cloud browser agents such as ChatGPT agent send. People\'s browsers never sign. On its own the signature is a claim, because anything can copy the headers. With "Check Web Bot Auth signatures" on in Settings, a signature from a known operator is checked against that operator\'s published key, and the badge says what the check found.', 'make-my-site-agent-ready' ),
			MMSAR_Agent_Log_Signals::CLOUD     => sprintf(
				/* translators: %s: capture date of the bundled cloud ranges */
				__( 'A browser or HTTP-client request from a published cloud-provider range (AWS, Google Cloud, Azure, Oracle, DigitalOcean, Linode, Vultr; ranges captured %s). Browser agents run in the cloud arrive this way; so do some people on VPNs and corporate security proxies. For an HTTP client such as axios or curl, it tells a hosted script from one run on someone\'s own connection. Named crawlers are not assessed. A fact about the network, not a verdict on the visitor. Worked out from the stored address, so it covers older rows too.', 'make-my-site-agent-ready' ),
				$captured ? $captured : __( 'unknown', 'make-my-site-agent-ready' )
			),
			MMSAR_Agent_Log_Signals::SAME_SITE => __( 'The request followed a link on this site, judged from the Referer. Only yes or no is kept, never the address it came from. Recorded from 1.48.0 onwards.', 'make-my-site-agent-ready' ),
			MMSAR_Agent_Log_Signals::ANS       => __( 'The request carried an Agent Name Service proof: a DPoP header with the claim ANS requires, and the agent\'s ans:// name read from the certificate inside it. Nothing is checked, so this is a claim, not proof. Recorded from 1.76.0 onwards, to see whether any agent sends ANS proofs at all.', 'make-my-site-agent-ready' ),
		);
	}

	/**
	 * The filter bar above the table.
	 *
	 * A plain GET form, so every view is a URL that can be bookmarked or sent to someone, and no
	 * JavaScript is needed to combine axes.
	 *
	 * @param array $filters     Current filter set.
	 * @param int   $shown       Rows the current filter matches.
	 * @param int   $total       Rows in the whole log.
	 * @param array $extra       View-state arguments to carry through the form, from view_args().
	 * @param bool  $with_export Whether to show the export buttons in the footer (Logs tab only).
	 * @return void
	 */
	private static function render_filter_bar( $filters, $shown, $total, $extra = array(), $with_export = false ) {
		$catcounts = MMSAR_Agent_Log::get_category_counts();

		echo '<form id="mmsar-filter-form" method="get" action="' . esc_url( admin_url( 'options-general.php' ) ) . '" style="margin:1.5em 0 1em;padding:1rem 1.2rem;background:#fff;border:1px solid #c3c4c7;">';
		echo '<input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '">';

		// The view state rides along, so ticking a filter narrows the view being looked at rather
		// than returning to the default one.
		foreach ( (array) $extra as $name => $value ) {
			if ( '' !== $value && null !== $value ) {
				echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
			}
		}
		self::render_single_filters( $filters, $extra );

		$surface_opts = array();
		foreach ( MMSAR_Agent_Log::categories() as $cat ) {
			$surface_opts[ $cat ] = MMSAR_Agent_Log::category_label( $cat );
		}
		self::render_filter_group( 'surface', __( 'Surface', 'make-my-site-agent-ready' ), $surface_opts, $filters['categories'], $catcounts, self::surface_hints() );

		$client_opts = array();
		foreach ( MMSAR_Agent_Log::client_types() as $ct ) {
			$client_opts[ $ct ] = MMSAR_Agent_Log::client_type_label( $ct );
		}
		$client_opts['unrecorded'] = __( 'Not recorded', 'make-my-site-agent-ready' );
		self::render_filter_group( 'client', __( 'Client', 'make-my-site-agent-ready' ), $client_opts, $filters['clients'] );

		$verdict_opts = array();
		foreach ( MMSAR_Agent_Log_Verify::verdicts() as $v ) {
			$verdict_opts[ $v ] = MMSAR_Agent_Log_Verify::label( $v );
		}
		$verdict_opts['pending'] = MMSAR_Agent_Log_Verify::label( MMSAR_Agent_Log_Verify::PENDING );
		self::render_filter_group( 'verdict', __( 'Identity', 'make-my-site-agent-ready' ), $verdict_opts, $filters['verdicts'] );

		// What kind of bot the row names, which is what separates AI traffic from search and SEO
		// crawlers. Counts are requests over the whole log, like the Surface counts.
		$crawler_opts   = array();
		$crawler_counts = array();
		foreach ( MMSAR_Agent_Log::get_crawler_category_counts() as $cc => $row ) {
			$crawler_opts[ $cc ]   = MMSAR_Agent_Log::crawler_category_label( $cc );
			$crawler_counts[ $cc ] = $row['requests'];
		}
		self::render_filter_group( 'crawler', __( 'Crawler type', 'make-my-site-agent-ready' ), $crawler_opts, $filters['crawlers'], $crawler_counts );

		// Evidence about browser-shaped traffic that the client type cannot see (1.48.0). Ticking one
		// includes browsers even when Client is left at its default, because browsers are what these
		// pick out. Counts are over the whole log.
		$signal_counts = MMSAR_Agent_Log::get_signal_counts();
		$signal_totals = array_fill_keys( MMSAR_Agent_Log_Signals::signals(), 0 );
		foreach ( $signal_counts['by_client'] as $counts ) {
			$signal_totals[ MMSAR_Agent_Log_Signals::SIGNED ]    += $counts['signed'];
			$signal_totals[ MMSAR_Agent_Log_Signals::CLOUD ]     += $counts['cloud_network'];
			$signal_totals[ MMSAR_Agent_Log_Signals::SAME_SITE ] += $counts['same_site'];
			$signal_totals[ MMSAR_Agent_Log_Signals::ANS ]       += $counts['ans'];
		}
		$signal_opts = array();
		foreach ( MMSAR_Agent_Log_Signals::signals() as $sig ) {
			$signal_opts[ $sig ] = MMSAR_Agent_Log_Signals::label( $sig );
		}
		self::render_filter_group( 'signal', __( 'Signals', 'make-my-site-agent-ready' ), $signal_opts, $filters['signals'], $signal_totals, self::signal_hints() );

		echo '<div style="clear:both;padding-top:.6rem;border-top:1px solid #f0f0f1;margin-top:.4rem;">';
		if ( $with_export ) {
			self::render_export_buttons( $filters, $shown, $total );
		}
		echo '<span id="mmsar-filter-apply">';
		submit_button( __( 'Apply filters', 'make-my-site-agent-ready' ), 'primary', 'submit', false );
		echo '</span>';
		if ( self::filters_active( $filters ) ) {
			// Resets the filters, not the view: someone pressing this in the journeys view wants
			// every journey back, not the other screen.
			$reset = add_query_arg(
				self::filter_args(
					array(
						'verdicts'   => array(),
						'clients'    => array(),
						'categories' => array(),
						'crawlers'   => array(),
						'signals'    => array(),
					),
					$extra
				),
				admin_url( 'options-general.php' )
			);
			echo ' <a href="' . esc_url( $reset ) . '" style="margin-left:.6rem;">' . esc_html__( 'Reset', 'make-my-site-agent-ready' ) . '</a>';
		}
		echo ' <span class="description" style="margin-left:1rem;">';
		if ( self::filters_active( $filters ) ) {
			printf(
				/* translators: 1: matching entries, 2: total entries */
				esc_html__( 'Showing %1$s of %2$s entries.', 'make-my-site-agent-ready' ),
				'<strong>' . esc_html( number_format_i18n( $shown ) ) . '</strong>',
				esc_html( number_format_i18n( $total ) )
			);
		} else {
			printf(
				/* translators: 1: entries shown, 2: total entries */
				esc_html__( 'Showing %1$s of %2$s entries. Browser page views are excluded until you tick Browser; they are recorded as a denominator, not as agent traffic.', 'make-my-site-agent-ready' ),
				'<strong>' . esc_html( number_format_i18n( $shown ) ) . '</strong>',
				esc_html( number_format_i18n( $total ) )
			);
		}
		echo '</span></div>';
		echo '</form>';

		// Admin-only inline script, and an enhancement rather than the mechanism: the form is a
		// plain GET form that works exactly as before with this turned off, which is what keeps
		// every view a URL that can be bookmarked or sent to someone. All this does is press the
		// button, so the button is hidden only once the script that replaces it is running.
		//
		// Ticks are batched behind a short delay rather than submitted one at a time. Combining
		// axes means three or four clicks in a row, and reloading between each would throw away
		// the next click and land the reader somewhere they did not ask for.
		?>
		<script>
		( function () {
			var form = document.getElementById( 'mmsar-filter-form' );
			var apply = document.getElementById( 'mmsar-filter-apply' );
			if ( ! form || ! apply || ! form.addEventListener ) { return; }

			var note = document.createElement( 'span' );
			note.className = 'description';
			note.textContent = <?php echo wp_json_encode( __( 'Filters apply as you tick them.', 'make-my-site-agent-ready' ) ); ?>;
			apply.parentNode.insertBefore( note, apply );
			apply.style.display = 'none';

			var idle = note.textContent;
			var busy = <?php echo wp_json_encode( __( 'Updating…', 'make-my-site-agent-ready' ) ); ?>;
			var timer = null;

			// `form.submit()` is not callable here. The Apply button is `name="submit"`, as
			// submit_button() writes it, and a named control shadows the form method of the same
			// name — so `form.submit` is that input element and calling it throws. Going through
			// the prototype submits the form whatever the controls are called. It also leaves the
			// button's own name out of the query string, which a click would put there.
			function mmsarApply() {
				note.textContent = busy;
				try {
					HTMLFormElement.prototype.submit.call( form );
				} catch ( err ) {
					// Never leave the reader looking at "Updating…" forever: put the button back
					// and let them press it, which is the behaviour with this script absent.
					note.textContent = idle;
					apply.style.display = '';
				}
			}

			form.addEventListener( 'change', function ( e ) {
				if ( ! e.target || 'checkbox' !== e.target.type ) { return; }
				if ( timer ) { window.clearTimeout( timer ); }
				timer = window.setTimeout( mmsarApply, 450 );
			} );
		}() );
		</script>
		<?php
	}

	/**
	 * The page and bot the log is narrowed to, if any, each with a way out.
	 *
	 * They come from links on the Pages tab rather than from a tick box, so without this line
	 * nothing on the screen would say why the list is short.
	 *
	 * @param array $filters Current filter set.
	 * @param array $extra   View-state arguments.
	 * @return void
	 */
	private static function render_single_filters( $filters, $extra ) {
		$labels = array(
			/* translators: %s: address of a page on this site */
			'path' => __( 'Only this page: %s', 'make-my-site-agent-ready' ),
			/* translators: %s: name of a bot */
			'bot'  => __( 'Only this bot: %s', 'make-my-site-agent-ready' ),
		);
		$out    = '';
		foreach ( $labels as $key => $label ) {
			if ( empty( $filters[ $key ] ) ) {
				continue;
			}
			$without = array_merge( $filters, array( $key => '' ) );
			$url     = add_query_arg( self::filter_args( $without, $extra ), admin_url( 'options-general.php' ) );
			$out    .= '<span style="margin-right:1.5rem;">' . sprintf( esc_html( $label ), '<strong>' . esc_html( $filters[ $key ] ) . '</strong>' )
				. ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Remove', 'make-my-site-agent-ready' ) . '</a></span>'
				. '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $filters[ $key ] ) . '">';
		}
		if ( '' !== $out ) {
			echo '<p style="margin:0 0 .8rem;">' . $out . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every part is escaped above.
		}
	}

	/**
	 * What agents asked for and did not get, most-asked-for first.
	 *
	 * The log answers "how many 404s" on its own; this answers the only part that leads anywhere,
	 * which is *what* was being looked for. A run of guesses at one URL pattern the site could
	 * support reads as noise row by row and as an obvious gap once the paths are stacked up.
	 *
	 * Opened by default when the reader is already filtering to Not found, closed otherwise — the
	 * panel is an aid to a question most visits to this screen are not asking.
	 *
	 * @param array $filters Current filter set.
	 * @return void
	 */
	private static function render_notfound_panel( $filters ) {
		$paths = MMSAR_Agent_Log::get_notfound_paths();
		if ( empty( $paths ) ) {
			return;
		}

		$open = in_array( MMSAR_Agent_Log::CAT_NOTFOUND, $filters['categories'], true ) ? ' open' : '';

		echo '<details' . esc_attr( $open ) . ' style="margin:1em 0;padding:.8rem 1.2rem;background:#fff;border:1px solid #c3c4c7;">';
		echo '<summary style="cursor:pointer;font-weight:600;">';
		printf(
			/* translators: %s: number of distinct paths */
			esc_html__( 'What agents looked for and did not find (%s addresses)', 'make-my-site-agent-ready' ),
			esc_html( number_format_i18n( count( $paths ) ) )
		);
		echo '</summary>';

		// Said before the numbers rather than after them. The throttle that keeps a URL-walking
		// crawler from writing a row per request also means a path guessed twenty times in a
		// minute is recorded once, so reading these as request counts overstates the rare and
		// understates the persistent.
		echo '<p class="description" style="margin:.6rem 0 .8rem;">'
			. esc_html__( 'Ranked by how often each address was recorded, not by how often it was asked for: one 404 per agent and address is kept every five minutes, so a crawler working through a list appears far fewer times than it called. Treat the order as the signal and the totals as a floor.', 'make-my-site-agent-ready' )
			. '</p>';

		echo '<table class="widefat striped"><thead><tr>';
		echo '<th>' . esc_html__( 'Address asked for', 'make-my-site-agent-ready' ) . '</th>';
		echo '<th style="width:8em;">' . esc_html__( 'Recorded', 'make-my-site-agent-ready' ) . '</th>';
		echo '<th style="width:8em;">' . esc_html__( 'Agents', 'make-my-site-agent-ready' ) . '</th>';
		echo '<th style="width:12em;">' . esc_html__( 'Last seen', 'make-my-site-agent-ready' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $paths as $row ) {
			$stamp = isset( $row['last_seen'] ) ? strtotime( $row['last_seen'] . ' UTC' ) : 0;
			echo '<tr>';
			echo '<td><code>' . esc_html( (string) $row['path'] ) . '</code></td>';
			echo '<td>' . esc_html( number_format_i18n( (int) $row['total'] ) ) . '</td>';
			echo '<td>' . esc_html( number_format_i18n( (int) $row['agents'] ) ) . '</td>';
			echo '<td>' . esc_html( $stamp ? wp_date( 'Y-m-d H:i', $stamp ) : '—' ) . '</td>';
			echo '</tr>';
		}

		echo '</tbody></table>';
		echo '</details>';
	}

	/**
	 * Where a finding's action points, from the short form the findings use.
	 *
	 * Findings are computed without knowing about admin URLs, so they name a target
	 * (`settings#indexnow`) and this turns it into a link to that control on the settings screen.
	 *
	 * @param string $target Target from a finding.
	 * @return string URL, or '' when there is nowhere to link.
	 */
	private static function insight_url( $target ) {
		$anchors = array(
			'settings#indexnow'         => 'mmsar-feature-indexnow',
			'settings#decline-training' => 'mmsar-decline-training',
			'settings#referrals'        => 'mmsar-referrals',
		);
		if ( ! isset( $anchors[ $target ] ) ) {
			return '';
		}
		return admin_url( 'options-general.php?page=make-my-site-agent-ready' ) . '#' . $anchors[ $target ];
	}

	/**
	 * One finding, as a card.
	 *
	 * @param array $finding Finding from MMSAR_Agent_Insights.
	 * @return void
	 */
	private static function render_insight( $finding ) {
		$todo   = 'todo' === $finding['kind'];
		$colour = $todo ? '#dba617' : '#2271b1';
		echo '<div style="background:#fff;border:1px solid #c3c4c7;border-left:4px solid ' . esc_attr( $colour ) . ';padding:.8rem 1.1rem;margin:0 0 .8rem;">';
		echo '<p style="margin:0 0 .3rem;"><strong>' . esc_html( $finding['title'] ) . '</strong>';
		// A badge in the card's own colour, so the kind reads at a glance and not only from the border.
		echo ' <span style="display:inline-block;vertical-align:1px;margin-left:.5em;padding:1px 7px;border-radius:3px;font-size:11px;font-weight:600;line-height:1.6;text-transform:uppercase;letter-spacing:.03em;'
			. ( $todo ? 'background:#fcf0c3;color:#614200;' : 'background:#e5f0f8;color:#135e96;' ) . '">'
			. esc_html( $todo ? __( 'Worth doing', 'make-my-site-agent-ready' ) : __( 'FYI', 'make-my-site-agent-ready' ) )
			. '</span></p>';
		echo '<p style="margin:.2rem 0 .5rem;">' . esc_html( $finding['text'] ) . '</p>';

		if ( ! empty( $finding['items'] ) ) {
			echo '<ul style="margin:.3rem 0 .5rem 1.2rem;list-style:disc;">';
			foreach ( $finding['items'] as $item ) {
				$label = esc_html( $item['label'] );
				if ( ! empty( $item['path'] ) ) {
					$label = '<a href="' . esc_url( home_url( $item['path'] ) ) . '" target="_blank" rel="noopener">' . $label . '</a>';
				}
				echo '<li>' . wp_kses_post( $label ) . ' <span style="color:#646970;">— ' . esc_html( $item['value'] ) . '</span>';
				if ( ! empty( $item['advice'] ) ) {
					echo '<br><span style="font-size:12px;color:#50575e;">' . esc_html( $item['advice'] );
					if ( ! empty( $item['feature'] ) ) {
						echo ' <a href="' . esc_url( admin_url( 'options-general.php?page=make-my-site-agent-ready' ) . '#mmsar-feature-' . $item['feature'] ) . '">' . esc_html__( 'Go to the setting', 'make-my-site-agent-ready' ) . ' &rarr;</a>';
					}
					echo '</span>';
				}
				echo '</li>';
			}
			echo '</ul>';
		}

		$links = array();
		if ( ! empty( $finding['action'] ) ) {
			$url = self::insight_url( (string) $finding['action']['url'] );
			if ( '' !== $url ) {
				$links[] = '<a class="button button-small" href="' . esc_url( $url ) . '">' . esc_html( $finding['action']['label'] ) . '</a>';
			} else {
				echo '<p style="margin:.3rem 0;color:#50575e;"><em>' . esc_html( $finding['action']['label'] ) . '</em></p>';
			}
		}
		if ( ! empty( $finding['evidence'] ) ) {
			$filters = array(
				'verdicts'   => isset( $finding['evidence']['verdict'] ) ? (array) $finding['evidence']['verdict'] : array(),
				'clients'    => array(),
				'categories' => isset( $finding['evidence']['surface'] ) ? (array) $finding['evidence']['surface'] : array(),
				'crawlers'   => isset( $finding['evidence']['crawler'] ) ? (array) $finding['evidence']['crawler'] : array(),
				'signals'    => array(),
			);
			$url     = add_query_arg( self::filter_args( $filters, array( 'view' => 'list' ) ), admin_url( 'options-general.php' ) );
			$links[] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Show these rows in the log', 'make-my-site-agent-ready' ) . ' &rarr;</a>';
		}
		if ( $links ) {
			echo '<p style="margin:.4rem 0 0;">' . wp_kses_post( implode( ' &nbsp; ', $links ) ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * The numbers, the chart and the two tables at the top of the Summary.
	 *
	 * @param array $ov MMSAR_Agent_Overview::get() result.
	 * @return void
	 */
	private static function render_overview( $ov ) {
		$t   = $ov['totals'];
		$req = (int) $t['requests']['now'];

		// Read live rather than from the hour-long overview cache: whether Spoofed is final is a fact
		// about the log right now, and the trickle before this render may just have changed it.
		$verification = MMSAR_Agent_Log::get_verification_summary();
		$unchecked    = (int) $verification['pending'];
		$spoofed_sub  = $unchecked > 0
			? sprintf(
				/* translators: %s: number of requests not checked yet */
				_n( 'So far: %s request not checked yet', 'So far: %s requests not checked yet', $unchecked, 'make-my-site-agent-ready' ),
				number_format_i18n( $unchecked )
			)
			: self::change_text( (int) $t['spoofed']['now'], $t['spoofed']['previous'] );

		$tiles = array(
			array(
				'value' => number_format_i18n( $req ),
				'label' => __( 'Bot requests', 'make-my-site-agent-ready' ),
				'sub'   => self::change_text( $req, $t['requests']['previous'] ),
				'hint'  => __( 'Requests from recognised bots, of every kind: AI, search engines, SEO tools and others. Spoofed requests are not included.', 'make-my-site-agent-ready' ),
			),
			array(
				'value' => ( $req > 0 ? number_format_i18n( (int) round( 100 * $t['confirmed']['now'] / $req ) ) : '0' ) . '%',
				'label' => __( 'Verified', 'make-my-site-agent-ready' ),
				/* translators: 1: confirmed requests, 2: all bot requests */
				'sub'   => sprintf( __( '%1$s of %2$s requests', 'make-my-site-agent-ready' ), number_format_i18n( (int) $t['confirmed']['now'] ), number_format_i18n( $req ) ),
				'hint'  => __( 'Requests confirmed as coming from the bot they named, plus software someone runs on their own machine, such as Claude Code. The rest could not be checked, which is not the same as fake.', 'make-my-site-agent-ready' ),
			),
			array(
				'value' => number_format_i18n( (int) $t['agents']['now'] ),
				'label' => __( 'Named bots', 'make-my-site-agent-ready' ),
				'sub'   => self::change_text( (int) $t['agents']['now'], $t['agents']['previous'] ),
				'hint'  => __( 'Different bots that visited.', 'make-my-site-agent-ready' ),
			),
			array(
				'value' => number_format_i18n( (int) $t['spoofed']['now'] ),
				'label' => __( 'Spoofed', 'make-my-site-agent-ready' ),
				'sub'   => $spoofed_sub,
				'hint'  => $unchecked > 0
					? __( 'Requests that used a bot\'s name from an address that does not belong to it. Some requests are not checked yet, so this is a count so far. Opens every Spoofed entry in the log.', 'make-my-site-agent-ready' )
					: __( 'Requests that used a bot\'s name from an address that does not belong to it. Opens every Spoofed entry in the log.', 'make-my-site-agent-ready' ),
				'alarm' => (int) $t['spoofed']['now'] > 0,
				'url'   => add_query_arg(
					self::filter_args( array( 'verdicts' => array( MMSAR_Agent_Log_Verify::FAILED ) ), array( 'view' => 'list' ) ),
					admin_url( 'options-general.php' )
				),
			),
		);
		if ( ! empty( $t['referrals']['shown'] ) ) {
			$tiles[] = array(
				'value' => number_format_i18n( (int) $t['referrals']['now'] ),
				'label' => __( 'Visitors sent by AI', 'make-my-site-agent-ready' ),
				'sub'   => self::change_text( (int) $t['referrals']['now'], $t['referrals']['previous'] ),
				'hint'  => __( 'People who clicked a link in an AI assistant and landed here. A floor: many assistant apps do not say where a visitor came from.', 'make-my-site-agent-ready' ),
			);
		}

		echo '<div style="display:flex;flex-wrap:wrap;margin:1em 0 .4em;background:#fff;border:1px solid #c3c4c7;">';
		foreach ( $tiles as $tile ) {
			// A tile with somewhere to go is a link, styled like the identity tiles on the Logs tab.
			$tag = empty( $tile['url'] ) ? 'div' : 'a';
			printf(
				'<%1$s%2$s class="mmsar-idtile" title="%3$s" style="flex:1 1 9rem;padding:.8rem 1.1rem;">',
				esc_html( $tag ),
				empty( $tile['url'] ) ? '' : ' href="' . esc_url( $tile['url'] ) . '"',
				esc_attr( $tile['hint'] )
			);
			echo '<div style="font-size:.8rem;color:#50575e;">' . esc_html( $tile['label'] ) . '</div>';
			echo '<div style="font-size:1.6rem;font-weight:600;line-height:1.3;' . ( ! empty( $tile['alarm'] ) ? 'color:#b3261e;' : '' ) . '">' . esc_html( $tile['value'] ) . '</div>';
			echo '<div style="font-size:.78rem;color:#646970;min-height:1.2em;">' . esc_html( $tile['sub'] ) . '</div>';
			echo '</' . esc_html( $tag ) . '>';
		}
		echo '</div>';
		if ( empty( $ov['has_previous'] ) ) {
			echo '<p class="description" style="margin:0 0 .3em;">' . esc_html__( 'The log doesn\'t reach back 60 days yet, so there is no comparison with the 30 days before.', 'make-my-site-agent-ready' ) . '</p>';
		}
		self::render_cache_note();

		if ( isset( $ov['mix'] ) ) {
			self::render_mix_chart( $ov['mix'] );
		}
		if ( isset( $ov['fetched'] ) ) {
			self::render_fetch_chart( $ov['fetched'] );
		}

		echo '<div style="display:flex;flex-wrap:wrap;gap:1em;margin:1em 0;">';
		self::render_who_visited( $ov );
		self::render_purposes( $ov['purposes'] );
		echo '</div>';
	}

	/**
	 * One line saying that cached visits never reach the log.
	 *
	 * A page a host or CDN serves from its cache is answered before WordPress runs, so nothing here
	 * sees it. That is true for people, search engines and agents alike, and how much it hides
	 * depends entirely on the host's caching, so the screen says so rather than leaving every count
	 * to be read as the whole of the site's traffic (Miriam, 2026-11-02). On miriamschwab.me, HTML
	 * pages and robots.txt come back from Cloudflare's cache on a repeat request, while the Markdown
	 * files and llms.txt reach WordPress every time.
	 *
	 * @return void
	 */
	private static function render_cache_note() {
		echo '<p class="description" style="margin:.3em 0 1em;">'
			. esc_html__( 'Visits your hosting serves from its cache never reach WordPress, so they aren\'t logged. Depending on how your hosting handles caching, the log may show fewer visits than your site really gets, from people, search engines and agents alike.', 'make-my-site-agent-ready' )
			. '</p>';
	}

	/**
	 * "Up 19% on the 30 days before", or nothing to say.
	 *
	 * @param int      $now      Current value.
	 * @param int|null $previous Previous value, or null without a previous period.
	 * @return string
	 */
	private static function change_text( $now, $previous ) {
		if ( null === $previous ) {
			return '';
		}
		if ( $previous < 1 ) {
			return $now > 0 ? __( 'None in the 30 days before', 'make-my-site-agent-ready' ) : '';
		}
		$pct = MMSAR_Agent_Overview::change( $now, $previous );
		if ( 0 === $pct ) {
			return __( 'About the same as the 30 days before', 'make-my-site-agent-ready' );
		}
		return $pct > 0
			? sprintf(
				/* translators: %s: percentage */
				__( 'Up %s%% on the 30 days before', 'make-my-site-agent-ready' ),
				number_format_i18n( $pct )
			)
			: sprintf(
				/* translators: %s: percentage */
				__( 'Down %s%% on the 30 days before', 'make-my-site-agent-ready' ),
				number_format_i18n( abs( $pct ) )
			);
	}

	/**
	 * Series colours for the traffic mix, in MIX_GROUPS order.
	 *
	 * Slots 1, 3, 2 and 7 of the dataviz skill's reference palette, ordered so every pair that
	 * touches in a stack passes its colour-blindness check (worst adjacent CVD Delta E 9.2, normal
	 * vision 24.0, run with validate_palette.js). Kept by position when the groups changed in
	 * 1.72.0, so the validated pairs still touch in the same order. Aqua sits under 3:1 against
	 * white, so the groups are always named in the legend and the numbers are in a table as well.
	 *
	 * @return array<string, string> Group => hex.
	 */
	private static function mix_colours() {
		return array(
			'people' => '#2a78d6',
			'agents' => '#1baf7a',
			'known'  => '#eb6834',
			'rest'   => '#6250d6',
		);
	}

	/**
	 * Series colours for what agents fetched, in FETCH_GROUPS order (1.72.0).
	 *
	 * Slots 5, 6, 4 and 8 of the same palette, none shared with the traffic mix so the two charts
	 * one above the other are never read as the same groups. Validated in this order: worst
	 * adjacent CVD Delta E 15.3, normal vision 19.6. Magenta and yellow sit under 3:1 against
	 * white, so again the legend names every group and there is a table.
	 *
	 * @return array<string, string> Group => hex.
	 */
	private static function fetch_colours() {
		return array(
			'files'    => '#e87ba4',
			'robots'   => '#008300',
			'pages'    => '#eda100',
			'notfound' => '#e34948',
		);
	}

	/**
	 * Everything the log saw, split into people, identified agents, other known bots and the rest.
	 *
	 * @param array $mix MMSAR_Agent_Overview mix: `groups`, `daily`, `totals`, `total`.
	 * @return void
	 */
	private static function render_mix_chart( $mix ) {
		$labels = array();
		foreach ( MMSAR_Agent_Overview::MIX_GROUPS as $g ) {
			$labels[ $g ] = MMSAR_Agent_Overview::mix_label( $g );
		}
		$known = array_values( array_diff( MMSAR_Agent_Log::crawler_categories(), MMSAR_Agent_Overview::AGENT_CATEGORIES ) );

		self::render_stacked_chart(
			array(
				'title'       => __( 'Who is visiting', 'make-my-site-agent-ready' ),
				'description' => __( 'Every request the log recorded in the last 30 days, in your site\'s timezone. "People" means browsers, so an agent driving a real browser is counted there too. "Identified agents" named themselves as an AI crawler, AI search or AI assistant and were not caught using a name that isn\'t theirs; many can\'t be checked at all, which is not the same as fake. The last group is software that didn\'t say what it is, plus every Spoofed request.', 'make-my-site-agent-ready' ),
				'aria'        => __( 'Requests per day over the last 30 days, stacked by who made them. The same numbers are in the table below the chart.', 'make-my-site-agent-ready' ),
				'labels'      => $labels,
				'colours'     => self::mix_colours(),
				'links'       => array(
					'people' => array( 'clients' => array( MMSAR_Agent_Log::CLIENT_BROWSER ) ),
					'agents' => array( 'crawlers' => MMSAR_Agent_Overview::AGENT_CATEGORIES ),
					'known'  => array( 'crawlers' => $known ),
				),
				'data'        => $mix,
			)
		);

		self::render_people_note( $mix );
	}

	/**
	 * Says why a traffic chart has no People group, when it has none.
	 *
	 * @param array $mix A traffic mix: `groups` and `total`.
	 * @return void
	 */
	private static function render_people_note( $mix ) {
		if ( ! in_array( 'people', $mix['groups'], true ) && (int) $mix['total'] > 0 ) {
			echo '<p class="description" style="margin:-.6rem 0 1em;">';
			printf(
				/* translators: 1: setting name, 2: option label, 3: link to the settings page */
				esc_html__( 'There is no People group because page views from people aren\'t being recorded. To include them, set %1$s to %2$s under %3$s.', 'make-my-site-agent-ready' ),
				'<strong>' . esc_html__( 'Also log normal page views', 'make-my-site-agent-ready' ) . '</strong>',
				'<strong>' . esc_html__( 'Every page view, including people', 'make-my-site-agent-ready' ) . '</strong>',
				'<a href="' . esc_url( admin_url( 'options-general.php?page=make-my-site-agent-ready' ) ) . '">' . esc_html__( 'Settings > Agent-Ready', 'make-my-site-agent-ready' ) . '</a>'
			);
			echo '</p>';
		}
	}

	/**
	 * What identified agents asked for: agent files, robots.txt, ordinary pages, or nothing (1.72.0).
	 *
	 * @param array $fetched MMSAR_Agent_Overview fetched: `groups`, `daily`, `totals`, `total`.
	 * @return void
	 */
	private static function render_fetch_chart( $fetched ) {
		$labels = array();
		foreach ( MMSAR_Agent_Overview::FETCH_GROUPS as $g ) {
			$labels[ $g ] = MMSAR_Agent_Overview::fetch_label( $g );
		}
		$agents = array( 'crawlers' => MMSAR_Agent_Overview::AGENT_CATEGORIES );

		self::render_stacked_chart(
			array(
				'title'       => __( 'What agents fetched', 'make-my-site-agent-ready' ),
				'description' => __( 'Requests from identified agents in the last 30 days, by what they asked for. Agent files are the ones made for them: llms.txt, the .md pages, the API catalog, auth.md, MCP and the rest. robots.txt has its own group: it isn\'t written for agents, but many start there, and your content signals live in it. Site pages are your ordinary pages and feeds.', 'make-my-site-agent-ready' ),
				'aria'        => __( 'Requests per day from identified agents over the last 30 days, stacked by what they asked for. The same numbers are in the table below the chart.', 'make-my-site-agent-ready' ),
				'labels'      => $labels,
				'colours'     => self::fetch_colours(),
				'links'       => array(
					'files'    => $agents + array( 'categories' => array( MMSAR_Agent_Log::CAT_DOCS, MMSAR_Agent_Log::CAT_MARKDOWN, MMSAR_Agent_Log::CAT_MCP, MMSAR_Agent_Log::CAT_WEBMCP ) ),
					'robots'   => $agents + array( 'categories' => array( MMSAR_Agent_Log::CAT_ROBOTS ) ),
					'pages'    => $agents + array( 'categories' => array( MMSAR_Agent_Log::CAT_HTML, MMSAR_Agent_Log::CAT_FEED ) ),
					'notfound' => $agents + array( 'categories' => array( MMSAR_Agent_Log::CAT_NOTFOUND ) ),
				),
				'empty'       => __( 'No identified agents in the last 30 days.', 'make-my-site-agent-ready' ),
				'data'        => $fetched,
			)
		);
	}

	/**
	 * A 30-day stacked bar chart with a share bar that doubles as the legend, and a table.
	 *
	 * A bar split by share for the whole period, then the same split per day as stacked bars, drawn
	 * on the server as SVG. No script and no chart library: the plugin keeps admin JavaScript to
	 * what cannot be done otherwise. Each day has a native tooltip with every group's count and a
	 * hit area the full height of the plot, and the numbers are in a table under it. Today is drawn
	 * lighter, because it is not over. Shared by the Summary's two charts since 1.72.0.
	 *
	 * @param array $chart `title`, `description`, `aria`, `labels` (group => label), `colours`
	 *                     (group => hex), `links` (group => filter args, optional per group),
	 *                     `empty` (optional), `data` (`groups`, `daily`, `totals`, `total`).
	 *                     Without a `title` it draws no card, for a caller that has its own
	 *                     (1.80.0). `unit` is `day` (default) or `week`, and `count` is a function
	 *                     giving the words for a bar's total, "12 requests" by default.
	 * @return void
	 */
	private static function render_stacked_chart( array $chart ) {
		$data    = $chart['data'];
		$groups  = $data['groups'];
		$labels  = $chart['labels'];
		$colours = $chart['colours'];
		$links   = $chart['links'];
		$total   = (int) $data['total'];
		$weekly  = isset( $chart['unit'] ) && 'week' === $chart['unit'];
		$words   = isset( $chart['count'] ) ? $chart['count'] : static function ( $n ) {
			/* translators: %s: number of requests */
			return sprintf( _n( '%s request', '%s requests', $n, 'make-my-site-agent-ready' ), number_format_i18n( $n ) );
		};

		if ( isset( $chart['title'] ) ) {
			echo '<div style="margin:1em 0;padding:.8rem 1.1rem;background:#fff;border:1px solid #c3c4c7;">';
			echo '<h3 style="margin:0 0 .2rem;font-size:14px;">' . esc_html( $chart['title'] ) . '</h3>';
			echo '<p class="description" style="margin:0 0 .7rem;">' . esc_html( $chart['description'] ) . '</p>';
		} else {
			echo '<div>';
		}

		if ( $total < 1 ) {
			$empty = isset( $chart['empty'] ) ? $chart['empty'] : __( 'Nothing recorded in the last 30 days.', 'make-my-site-agent-ready' );
			echo '<p style="color:#646970;"><em>' . esc_html( $empty ) . '</em></p></div>';
			return;
		}

		// The share bar. Segments under 1% still get a sliver so a group never disappears.
		echo '<div style="display:flex;height:12px;border-radius:6px;overflow:hidden;gap:2px;background:#fff;">';
		foreach ( $groups as $g ) {
			$n = (int) $data['totals'][ $g ];
			if ( $n < 1 ) {
				continue;
			}
			printf(
				'<span title="%1$s" style="flex:%2$s 1 0;min-width:3px;background:%3$s;"></span>',
				esc_attr( $labels[ $g ] . ': ' . number_format_i18n( $n ) ),
				esc_attr( (string) $n ),
				esc_attr( $colours[ $g ] )
			);
		}
		echo '</div>';
		echo '<div style="display:flex;flex-wrap:wrap;gap:.4rem 1.6rem;margin:.6rem 0 .4rem;">';
		foreach ( $groups as $g ) {
			$n     = (int) $data['totals'][ $g ];
			$label = esc_html( $labels[ $g ] );
			if ( isset( $links[ $g ] ) ) {
				$url   = add_query_arg( self::filter_args( $links[ $g ], array( 'view' => 'list' ) ), admin_url( 'options-general.php' ) );
				$label = '<a href="' . esc_url( $url ) . '" style="text-decoration:none;">' . $label . '</a>';
			}
			echo '<span style="font-size:13px;white-space:nowrap;">'
				. '<span style="display:inline-block;width:10px;height:10px;border-radius:2px;margin-right:6px;vertical-align:-1px;background:' . esc_attr( $colours[ $g ] ) . ';"></span>'
				. wp_kses_post( $label )
				. ' <strong>' . esc_html( number_format_i18n( (int) round( 100 * $n / $total ) ) ) . '%</strong>'
				. ' <span style="color:#646970;">(' . esc_html( number_format_i18n( $n ) ) . ')</span></span>';
		}
		echo '</div>';

		$max = 0;
		foreach ( $data['daily'] as $counts ) {
			$max = max( $max, array_sum( $counts ) );
		}
		$top = self::nice_ceiling( $max );

		$w      = 1000;
		$h      = 200;
		$left   = 44;
		$right  = 6;
		$above  = 10;
		$below  = 24;
		$plot_w = $w - $left - $right;
		$plot_h = $h - $above - $below;
		$base   = $above + $plot_h;
		$days   = array_keys( $data['daily'] );
		$count  = count( $days );
		$slot   = $plot_w / max( 1, $count );
		$bar    = max( 2, min( 60, $slot - 2 ) );
		$every  = $weekly ? max( 1, (int) ceil( $count / 8 ) ) : 7;
		// Today is drawn lighter because it is not over. A week's bar is mostly over days.
		$today = $weekly ? '' : end( $days );

		printf(
			'<svg class="mmsar-chart" viewBox="0 0 %1$d %2$d" width="100%%" role="img" aria-label="%3$s" style="display:block;font-family:inherit;">',
			(int) $w,
			(int) $h,
			esc_attr( $chart['aria'] )
		);
		foreach ( array( 0, 0.5, 1 ) as $f ) {
			$y = $base - $f * $plot_h;
			printf( '<line x1="%1$d" x2="%2$d" y1="%3$s" y2="%3$s" stroke="%4$s" stroke-width="1"/>', (int) $left, (int) ( $w - $right ), esc_attr( (string) round( $y, 1 ) ), 0.0 === (float) $f ? '#c3c4c7' : '#f0f0f1' );
			printf( '<text x="%1$d" y="%2$s" text-anchor="end" font-size="11" fill="#646970">%3$s</text>', (int) ( $left - 6 ), esc_attr( (string) round( $y + 4, 1 ) ), esc_html( number_format_i18n( (int) round( $f * $top ) ) ) );
		}

		foreach ( $days as $i => $day ) {
			$counts = $data['daily'][ $day ];
			$sum    = array_sum( $counts );
			$x      = $left + $i * $slot + ( $slot - $bar ) / 2;
			$short  = self::day_label( (string) $day );
			/* translators: %s: date the week starts */
			$label = $weekly ? sprintf( __( 'Week of %s', 'make-my-site-agent-ready' ), $short ) : $short;
			$parts = array();
			foreach ( $groups as $g ) {
				$parts[] = $labels[ $g ] . ' ' . number_format_i18n( (int) $counts[ $g ] );
			}
			/* translators: 1: date, 2: total, such as "12 requests", 3: per-group counts */
			$tip = sprintf( __( '%1$s: %2$s (%3$s)', 'make-my-site-agent-ready' ), $label, $words( $sum ), implode( ', ', $parts ) );
			if ( $day === $today ) {
				$tip .= ' ' . __( '(today so far)', 'make-my-site-agent-ready' );
			}
			echo '<g class="mmsar-bar"' . ( $day === $today ? ' opacity="0.45"' : '' ) . '><title>' . esc_html( $tip ) . '</title>';
			printf( '<rect class="mmsar-hit" x="%1$s" y="%2$d" width="%3$s" height="%4$d" fill="transparent"/>', esc_attr( (string) round( $left + $i * $slot, 1 ) ), (int) $above, esc_attr( (string) round( $slot, 1 ) ), (int) $plot_h );

			// Stacked from the baseline up. The top segment gets the rounded end; each segment leaves
			// a 1px gap above the one below it, so neighbours never merge.
			$present = array_values(
				array_filter(
					$groups,
					static function ( $g ) use ( $counts ) {
						return (int) $counts[ $g ] > 0;
					}
				)
			);
			$last    = count( $present ) - 1;
			$y0      = $base;
			foreach ( $present as $k => $g ) {
				$hgt = $top > 0 ? $plot_h * (int) $counts[ $g ] / $top : 0;
				$gap = $k > 0 && $hgt > 1.5 ? 1 : 0;
				if ( $last === $k ) {
					printf( '<path d="%1$s" fill="%2$s"/>', esc_attr( self::bar_path( $x, $y0 - $gap, $bar, max( 0.5, $hgt - $gap ) ) ), esc_attr( $colours[ $g ] ) );
				} else {
					printf( '<rect x="%1$s" y="%2$s" width="%3$s" height="%4$s" fill="%5$s"/>', esc_attr( (string) round( $x, 1 ) ), esc_attr( (string) round( $y0 - $hgt, 1 ) ), esc_attr( (string) round( $bar, 1 ) ), esc_attr( (string) round( max( 0.5, $hgt - $gap ), 1 ) ), esc_attr( $colours[ $g ] ) );
				}
				$y0 -= $hgt;
			}
			echo '</g>';
			// A date under every seventh day, or about eight of the weeks, counted back from the newest
			// bar, so that one is always labelled.
			if ( 0 === ( $count - 1 - $i ) % $every ) {
				$anchor = $i === $count - 1 ? 'end' : 'middle';
				$tx     = $i === $count - 1 ? $x + $bar : $x + $bar / 2;
				printf( '<text x="%1$s" y="%2$d" text-anchor="%3$s" font-size="11" fill="#646970">%4$s</text>', esc_attr( (string) round( $tx, 1 ) ), (int) ( $h - 6 ), esc_attr( $anchor ), esc_html( $short ) );
			}
		}
		echo '</svg>';

		echo '<details style="margin-top:.3rem;"><summary style="cursor:pointer;color:#2271b1;font-size:12px;">' . esc_html__( 'Show as a table', 'make-my-site-agent-ready' ) . '</summary>';
		echo '<table class="widefat striped" style="margin-top:.4rem;max-width:44rem;"><thead><tr><th>' . ( $weekly ? esc_html__( 'Week of', 'make-my-site-agent-ready' ) : esc_html__( 'Day', 'make-my-site-agent-ready' ) ) . '</th>';
		foreach ( $groups as $g ) {
			echo '<th style="text-align:right;">' . esc_html( $labels[ $g ] ) . '</th>';
		}
		echo '<th style="text-align:right;">' . esc_html__( 'Total', 'make-my-site-agent-ready' ) . '</th></tr></thead><tbody>';
		foreach ( array_reverse( $days ) as $day ) {
			echo '<tr><td>' . esc_html( self::day_label( (string) $day ) ) . '</td>';
			foreach ( $groups as $g ) {
				echo '<td style="text-align:right;">' . esc_html( number_format_i18n( (int) $data['daily'][ $day ][ $g ] ) ) . '</td>';
			}
			echo '<td style="text-align:right;">' . esc_html( number_format_i18n( array_sum( $data['daily'][ $day ] ) ) ) . '</td></tr>';
		}
		echo '</tbody></table></details>';
		echo '</div>';
	}

	/**
	 * The smallest 1, 2 or 5 times a power of ten at or above a value, so the axis reads in round
	 * numbers. Even, so the halfway gridline is a whole number too.
	 *
	 * @param int $value Largest value plotted.
	 * @return int
	 */
	private static function nice_ceiling( $value ) {
		if ( $value <= 2 ) {
			return 2;
		}
		$power = (int) pow( 10, (int) floor( log10( $value ) ) );
		foreach ( array( 1, 2, 5, 10 ) as $step ) {
			if ( $step * $power >= $value ) {
				return $step * $power;
			}
		}
		return 10 * $power;
	}

	/**
	 * A bar standing on the baseline with its top corners rounded.
	 *
	 * @param float $x      Left edge.
	 * @param float $base   Baseline y.
	 * @param float $width  Bar width.
	 * @param float $height Bar height.
	 * @return string SVG path data.
	 */
	private static function bar_path( $x, $base, $width, $height ) {
		$r   = min( 4, $width / 2, $height );
		$top = $base - $height;
		$f   = static function ( $v ) {
			return (string) round( $v, 1 );
		};
		return 'M' . $f( $x ) . ',' . $f( $base ) . 'V' . $f( $top + $r )
			. 'Q' . $f( $x ) . ',' . $f( $top ) . ' ' . $f( $x + $r ) . ',' . $f( $top )
			. 'H' . $f( $x + $width - $r )
			. 'Q' . $f( $x + $width ) . ',' . $f( $top ) . ' ' . $f( $x + $width ) . ',' . $f( $top + $r )
			. 'V' . $f( $base ) . 'Z';
	}

	/**
	 * A site-time day as a short date.
	 *
	 * @param string $day Y-m-d.
	 * @return string
	 */
	private static function day_label( $day ) {
		// date_i18n() formats the timestamp as given, so noon UTC on the day prints that day.
		return date_i18n( 'M j', (int) strtotime( $day . ' 12:00:00 UTC' ) );
	}

	/**
	 * The Who visited table: the busiest named bots in the last 30 days.
	 *
	 * @param array $ov MMSAR_Agent_Overview::get() result.
	 * @return void
	 */
	private static function render_who_visited( $ov ) {
		$pill = self::identity_pills();

		echo '<div style="flex:3 1 26rem;padding:.8rem 1.1rem;background:#fff;border:1px solid #c3c4c7;">';
		echo '<h3 style="margin:0 0 .5rem;font-size:14px;">' . esc_html__( 'Who visited', 'make-my-site-agent-ready' ) . '</h3>';
		if ( empty( $ov['agents'] ) ) {
			echo '<p style="color:#646970;"><em>' . esc_html__( 'No recognised bots in the last 30 days.', 'make-my-site-agent-ready' ) . '</em></p></div>';
			return;
		}
		$prev = ! empty( $ov['has_previous'] );
		echo '<table style="width:100%;border-collapse:collapse;">';
		echo '<thead><tr style="text-align:left;color:#50575e;font-size:12px;">';
		echo '<th style="padding:.3rem .4rem .3rem 0;font-weight:400;">' . esc_html__( 'Bot', 'make-my-site-agent-ready' ) . '</th>';
		echo '<th style="padding:.3rem .4rem;font-weight:400;">' . esc_html__( 'Identity', 'make-my-site-agent-ready' ) . '</th>';
		echo '<th style="padding:.3rem 0 .3rem .4rem;font-weight:400;text-align:right;">' . esc_html__( 'Requests', 'make-my-site-agent-ready' ) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ( $ov['agents'] as $a ) {
			echo '<tr style="border-top:1px solid #f0f0f1;">';
			echo '<td style="padding:.45rem .4rem .45rem 0;"><strong style="font-weight:600;">' . esc_html( $a['name'] ) . '</strong>'
				. '<br><span style="font-size:11px;color:#646970;">' . esc_html( MMSAR_Agent_Log::crawler_category_label( $a['category'] ) ) . '</span></td>';
			echo '<td style="padding:.45rem .4rem;"><span style="' . esc_attr( $pill[ $a['identity'] ] ) . 'display:inline-block;padding:1px 7px;border-radius:9px;font-size:11px;white-space:nowrap;">'
				. esc_html( MMSAR_Agent_Overview::identity_label( $a['identity'] ) ) . '</span></td>';
			echo '<td style="padding:.45rem 0 .45rem .4rem;text-align:right;white-space:nowrap;">' . esc_html( number_format_i18n( (int) $a['n'] ) );
			if ( $prev ) {
				$pct = MMSAR_Agent_Overview::change( (int) $a['n'], (int) $a['previous'] );
				if ( null === $pct ) {
					$note = __( 'new', 'make-my-site-agent-ready' );
				} else {
					$note = ( $pct > 0 ? '+' : '' ) . number_format_i18n( $pct ) . '%';
				}
				echo '<br><span style="font-size:11px;color:#646970;" title="' . esc_attr__( 'Change on the 30 days before', 'make-my-site-agent-ready' ) . '">' . esc_html( $note ) . '</span>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';

		$all = add_query_arg(
			self::filter_args( array( 'clients' => array( MMSAR_Agent_Log::CLIENT_CRAWLER ) ), array( 'view' => 'list' ) ),
			admin_url( 'options-general.php' )
		);
		echo '<p style="margin:.6rem 0 0;font-size:12px;">';
		if ( $ov['more_agents'] > 0 ) {
			printf(
				/* translators: %s: number of other bots */
				esc_html( _n( '%s more bot.', '%s more bots.', (int) $ov['more_agents'], 'make-my-site-agent-ready' ) ),
				esc_html( number_format_i18n( (int) $ov['more_agents'] ) )
			);
			echo ' ';
		}
		echo '<a href="' . esc_url( $all ) . '">' . esc_html__( 'See every bot request in the log', 'make-my-site-agent-ready' ) . ' &rarr;</a></p>';
		echo '</div>';
	}

	/**
	 * What the bots that visited are built for, as bars.
	 *
	 * @param array<string, int> $purposes Crawler category => requests, busiest first.
	 * @return void
	 */
	private static function render_purposes( $purposes ) {
		echo '<div style="flex:2 1 18rem;padding:.8rem 1.1rem;background:#fff;border:1px solid #c3c4c7;">';
		echo '<h3 style="margin:0 0 .5rem;font-size:14px;">' . esc_html__( 'What they\'re built for', 'make-my-site-agent-ready' ) . '</h3>';
		if ( ! $purposes ) {
			echo '<p style="color:#646970;"><em>' . esc_html__( 'Nothing to show yet.', 'make-my-site-agent-ready' ) . '</em></p></div>';
			return;
		}
		$max = max( $purposes );
		foreach ( $purposes as $category => $n ) {
			$url = add_query_arg( self::filter_args( array( 'crawlers' => array( $category ) ), array( 'view' => 'list' ) ), admin_url( 'options-general.php' ) );
			$pct = $max > 0 ? max( 1, (int) round( 100 * $n / $max ) ) : 0;
			echo '<div style="margin:0 0 .55rem;">';
			echo '<div style="display:flex;justify-content:space-between;font-size:13px;">';
			echo '<a href="' . esc_url( $url ) . '" style="text-decoration:none;">' . esc_html( MMSAR_Agent_Log::crawler_category_label( $category ) ) . '</a>';
			echo '<span>' . esc_html( number_format_i18n( (int) $n ) ) . '</span>';
			echo '</div>';
			echo '<div style="height:6px;margin-top:3px;background:#f0f0f1;border-radius:3px;"><div style="height:6px;width:' . esc_attr( (string) $pct ) . '%;background:#2271b1;border-radius:3px;"></div></div>';
			echo '</div>';
		}
		echo '<p class="description" style="margin:.6rem 0 0;font-size:12px;">' . esc_html__( 'Requests in the last 30 days, by what each bot\'s operator says it is for. Spoofed requests are not included.', 'make-my-site-agent-ready' ) . '</p>';
		echo '</div>';
	}

	/**
	 * The Summary view: what the last 30 days mean, as findings.
	 *
	 * @return void
	 */
	private static function render_summary() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: only drops a cache of derived counts.
		$fresh    = isset( $_GET['refresh'] );
		$insights = MMSAR_Agent_Insights::get( $fresh );

		$age = max( 0, time() - (int) ( $insights['generated'] ?? time() ) );
		echo '<p style="margin:1em 0;">';
		printf(
			/* translators: 1: number of days, 2: how long ago */
			esc_html__( 'What the last %1$s days of agent traffic mean for your site. Worked out %2$s ago from the log.', 'make-my-site-agent-ready' ),
			esc_html( number_format_i18n( (int) ( $insights['days'] ?? MMSAR_Agent_Insights::WINDOW_DAYS ) ) ),
			esc_html( human_time_diff( time() - $age ) )
		);
		echo ' <a href="' . esc_url(
			add_query_arg(
				array(
					'page'    => self::SLUG,
					'view'    => 'summary',
					'refresh' => '1',
				),
				admin_url( 'options-general.php' )
			)
		) . '">' . esc_html__( 'Refresh', 'make-my-site-agent-ready' ) . '</a>';
		echo '</p>';

		self::render_overview( MMSAR_Agent_Overview::get( $fresh ) );

		$titles = array(
			'read'   => __( 'Am I being read?', 'make-my-site-agent-ready' ),
			'cited'  => __( 'Am I being cited?', 'make-my-site-agent-ready' ),
			'broken' => __( 'What\'s broken or being ignored?', 'make-my-site-agent-ready' ),
		);
		$empty  = array(
			'read'   => __( 'Not enough reads by AI crawlers in this period to say anything yet.', 'make-my-site-agent-ready' ),
			'cited'  => __( 'No AI assistant fetched a page to answer someone in this period.', 'make-my-site-agent-ready' ),
			'broken' => __( 'Nothing to report.', 'make-my-site-agent-ready' ),
		);
		foreach ( $titles as $question => $title ) {
			echo '<h2 style="margin:1.4em 0 .6em;">' . esc_html( $title ) . '</h2>';
			$findings = isset( $insights['questions'][ $question ] ) ? $insights['questions'][ $question ] : array();
			if ( ! $findings ) {
				echo '<p style="color:#646970;"><em>' . esc_html( $empty[ $question ] ) . '</em></p>';
			}
			foreach ( $findings as $finding ) {
				self::render_insight( $finding );
			}
		}

		if ( ! empty( $insights['info'] ) ) {
			echo '<div style="margin-top:1.5em;color:#646970;font-size:12px;">';
			foreach ( $insights['info'] as $line ) {
				echo '<p style="margin:.2rem 0;">' . esc_html( $line['text'] ) . '</p>';
			}
			echo '</div>';
		}

		echo '<p style="margin-top:1.5em;color:#646970;font-size:12px;">'
			. esc_html__( 'Counts only requests whose identity checked out, plus tools such as Claude Code run on someone\'s own computer. Requests that used a crawler\'s name falsely are never counted. Every count is a floor: the log records one request per agent, page and address every five minutes.', 'make-my-site-agent-ready' )
			. '</p>';
	}

	/**
	 * Render the page.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// A log that is switched off gets no inserts, so this is what keeps the clock running.
		MMSAR_Agent_Log::age_retained();

		// Decide a few identities before reading, so simply opening this screen keeps a live log
		// current. Bounded by a wall-clock budget, so a slow resolver delays the page rather than
		// holding it: whatever is left over is picked up on the next render or by the button below.
		MMSAR_Agent_Log_Verify::run_batch();

		$filters = self::current_filters();
		$view    = self::current_view();
		$ip      = self::current_ip();
		$extra   = self::view_args( $view, $ip );
		$total   = MMSAR_Agent_Log::count_entries();
		$shown   = MMSAR_Agent_Log::count_filtered( $filters );

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Agent Log', 'make-my-site-agent-ready' ) . '</h1>';
		self::render_view_tabs( $view, $filters, $ip );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only notice after a nonce-checked redirect.
		if ( isset( $_GET['mmsar_rechecked'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- As above.
			$reopened = absint( wp_unslash( $_GET['mmsar_rechecked'] ) );
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- As above.
			$changed = isset( $_GET['mmsar_changed'] ) ? absint( wp_unslash( $_GET['mmsar_changed'] ) ) : 0;
			echo '<div class="notice notice-success is-dismissible"><p>';
			if ( $changed > 0 ) {
				printf(
					/* translators: 1: number of entries re-examined, 2: number whose verdict changed */
					esc_html__( 'Re-checked %1$s entries. %2$s now have a different verdict.', 'make-my-site-agent-ready' ),
					'<strong>' . esc_html( number_format_i18n( $reopened ) ) . '</strong>',
					'<strong>' . esc_html( number_format_i18n( $changed ) ) . '</strong>'
				);
			} else {
				printf(
					/* translators: %s: number of entries re-examined */
					esc_html__( 'Re-checked %s entries. Every one reached the same verdict as before, so nothing changed.', 'make-my-site-agent-ready' ),
					'<strong>' . esc_html( number_format_i18n( $reopened ) ) . '</strong>'
				);
			}
			echo '</p></div>';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only notice after a nonce-checked redirect.
		if ( isset( $_GET['mmsar_verified'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- As above.
			$rows = absint( wp_unslash( $_GET['mmsar_verified'] ) );
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- As above.
			$ips = isset( $_GET['mmsar_verified_ips'] ) ? absint( wp_unslash( $_GET['mmsar_verified_ips'] ) ) : 0;
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- As above.
			$finished = isset( $_GET['mmsar_verify_done'] ) && '1' === $_GET['mmsar_verify_done'];
			echo '<div class="notice notice-success is-dismissible"><p>';
			printf(
				/* translators: 1: number of requests, 2: number of IP addresses */
				esc_html__( 'Checked %1$s requests. %2$s addresses needed a DNS lookup.', 'make-my-site-agent-ready' ),
				esc_html( number_format_i18n( $rows ) ),
				esc_html( number_format_i18n( $ips ) )
			);
			echo ' ';
			echo $finished
				? esc_html__( 'Nothing is left unchecked.', 'make-my-site-agent-ready' )
				: esc_html__( 'Some requests are still not checked yet. Press it again, or leave them to the hourly check.', 'make-my-site-agent-ready' );
			echo '</p></div>';
		}

		if ( ! MMSAR_Agent_Log::is_active() ) {
			echo '<div class="notice notice-warning"><p>';
			printf(
				/* translators: %s: link to the settings page */
				esc_html__( 'The agent request log is switched off, so nothing new is being recorded. Turn it on under %s.', 'make-my-site-agent-ready' ),
				'<a href="' . esc_url( admin_url( 'options-general.php?page=make-my-site-agent-ready' ) ) . '">' . esc_html__( 'Settings > Agent-Ready', 'make-my-site-agent-ready' ) . '</a>'
			);
			// Switching the log off is not a deletion, and the person who has just done it is the
			// one most likely to assume it was. Say so here, with the count, rather than leaving
			// them to infer it from the table still being on screen.
			if ( $total > 0 ) {
				echo ' ';
				printf(
					/* translators: %s: number of entries already recorded */
					esc_html( _n( 'The %s entry already recorded is kept: switching the log off never deletes anything. It stays readable and exportable here.', 'The %s entries already recorded are kept: switching the log off never deletes anything. They stay readable and exportable here.', $total, 'make-my-site-agent-ready' ) ),
					'<strong>' . esc_html( number_format_i18n( $total ) ) . '</strong>'
				);
			}
			echo '</p></div>';
		}

		if ( 'summary' === $view ) {
			self::render_summary();
			echo '</div>';
			return;
		}

		if ( 'pages' === $view ) {
			self::render_pages();
			echo '</div>';
			return;
		}

		// Journeys get the filters and nothing else. Until 1.71.0-dev.2 they repeated the Logs tab's
		// panels above and below the visits, which made the two tabs look the same until scrolled.
		if ( 'journeys' === $view ) {
			self::render_filter_bar( $filters, $shown, $total, $extra );
			self::render_cache_note();
			self::render_journeys( $filters, $ip, $extra );
			echo '</div>';
			return;
		}

		self::render_verification_panel( $view, $filters, $ip );
		self::render_export_form( $total, $filters );
		self::render_filter_bar( $filters, $shown, $total, $extra, $total > 0 );
		self::render_cache_note();

		$pages   = max( 1, (int) ceil( $shown / self::PER_PAGE ) );
		$paged   = self::current_page( $pages );
		$entries = MMSAR_Agent_Log::get_entries( self::PER_PAGE, ( $paged - 1 ) * self::PER_PAGE, $filters );
		$entries = MMSAR_Agent_Log_Attribution::annotate( $entries );

		if ( empty( $entries ) ) {
			echo '<p><em>' . esc_html(
				self::filters_active( $filters )
					? __( 'No entries match these filters.', 'make-my-site-agent-ready' )
					: __( 'Nothing recorded yet. Agent traffic is intermittent, so leave the log on and check back.', 'make-my-site-agent-ready' )
			) . '</em></p>';
			self::render_notfound_panel( $filters );
			self::render_log_settings();
			echo '</div>';
			return;
		}

		echo '<table class="widefat striped"><thead><tr>';
		echo '<th>' . esc_html__( 'When', 'make-my-site-agent-ready' ) . '</th>';
		echo '<th>' . esc_html__( 'Agent', 'make-my-site-agent-ready' ) . '</th>';
		echo '<th>' . esc_html__( 'Requested', 'make-my-site-agent-ready' ) . '</th>';
		echo '<th>' . esc_html__( 'Details', 'make-my-site-agent-ready' ) . '</th>';
		echo '<th title="' . esc_attr__( 'What kind of software made the request, and any signals about it: a Web Bot Auth signature, a cloud-provider network, or a link followed from this site.', 'make-my-site-agent-ready' ) . '">' . esc_html__( 'Client', 'make-my-site-agent-ready' ) . '</th>';
		echo '<th>' . esc_html__( 'Identity', 'make-my-site-agent-ready' ) . '</th>';
		echo '<th>' . esc_html__( 'IP', 'make-my-site-agent-ready' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $entries as $entry ) {
			// Stored in UTC; shown in the site's timezone, which is what the reader expects.
			$stamp = isset( $entry['logged_at'] ) ? strtotime( $entry['logged_at'] . ' UTC' ) : 0;
			echo '<tr>';
			echo '<td style="white-space:nowrap;"' . ( $stamp ? ' title="' . esc_attr( wp_date( 'Y-m-d H:i:s T', $stamp ) ) . '"' : '' ) . '>' . esc_html( $stamp ? self::short_time( $stamp ) : '—' ) . '</td>';
			$attributed = isset( $entry['attributed_to'] ) ? (string) $entry['attributed_to'] : '';
			echo '<td>' . esc_html( isset( $entry['agent'] ) ? $entry['agent'] : '—' );
			echo self::crawler_tag( isset( $entry['agent'] ) ? (string) $entry['agent'] : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from esc_html() in crawler_tag().
			if ( '' !== $attributed ) {
				// The claim stays as the cell's main text. This is appended, not substituted, because the
				// agent column's job is to say what the request claimed to be — replacing it would hide
				// the forgery that makes the row interesting.
				echo '<br><span style="font-size:11px;color:#8c8f94;">'
					. esc_html(
						sprintf(
							/* translators: %s: name of the client a forged crawler identity is attributed to. */
							__( 'spoofed by %s', 'make-my-site-agent-ready' ),
							$attributed
						)
					)
					. '</span>';
			}
			echo '</td>';
			echo '<td>' . self::surface_cell( isset( $entry['surface'] ) ? (string) $entry['surface'] : '' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from esc_html() in surface_cell().
			$detail    = isset( $entry['detail'] ) ? (string) $entry['detail'] : '';
			$arguments = isset( $entry['arguments'] ) ? (string) $entry['arguments'] : '';
			// Long values (a query string, a scraper's token) are cut to the column with the whole
			// value on hover, so one row cannot squeeze every other column.
			$clip = 'display:inline-block;max-width:24em;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;vertical-align:top;';
			$page = MMSAR_Agent_Pages::path_for_row( isset( $entry['surface'] ) ? $entry['surface'] : '', $detail );
			echo '<td>' . ( '' !== $page ? '<a href="' . esc_url( self::page_url( $page ) ) . '" aria-label="' . esc_attr(
				/* translators: %s: title or address of a page on this site */
				sprintf( __( 'Agent activity on %s', 'make-my-site-agent-ready' ), $page )
			) . '">' : '' );
			echo '' === $detail ? '<span style="color:#8c8f94;">—</span>' : '<code style="' . esc_attr( $clip ) . '" title="' . esc_attr( $detail ) . '">' . esc_html( $detail ) . '</code>';
			echo '' !== $page ? '</a>' : '';
			if ( '' !== $arguments ) {
				echo '<br><code style="' . esc_attr( $clip . 'font-size:11px;' ) . '" title="' . esc_attr( $arguments ) . '">' . esc_html( $arguments ) . '</code>';
			}
			echo '</td>';
			$ctype   = isset( $entry['client_type'] ) ? (string) $entry['client_type'] : '';
			$signals = self::signal_badges( $entry );
			echo '<td><span title="' . esc_attr( MMSAR_Agent_Log::client_type_label( $ctype ) ) . '" style="white-space:nowrap;font-size:12px;color:' . ( MMSAR_Agent_Log::CLIENT_BROWSER === $ctype ? '#646970' : 'inherit' ) . ';">'
				. esc_html( self::client_short_label( $ctype ) ) . '</span>'
				. ( '' !== $signals ? '<br>' . wp_kses_post( $signals ) : '' ) . '</td>';
			echo '<td>' . wp_kses_post( self::verdict_badge( $entry ) ) . '</td>';
			echo '<td>' . wp_kses_post( self::ip_cell( isset( $entry['ip'] ) ? (string) $entry['ip'] : '', $filters ) ) . '</td>';
			echo '</tr>';
		}

		echo '</tbody></table>';

		if ( $pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">';
			echo wp_kses_post(
				paginate_links(
					array(
						// Built from admin_url rather than add_query_arg's default, which would
						// assemble the base from REQUEST_URI and echo unsanitized query input.
						'base'      => add_query_arg(
							array_merge( self::filter_args( $filters ), array( 'paged' => '%#%' ) ),
							admin_url( 'options-general.php' )
						),
						'format'    => '',
						'current'   => $paged,
						'total'     => $pages,
						'prev_text' => '&laquo;',
						'next_text' => '&raquo;',
					)
				)
			);
			echo '</div></div>';
		}

		self::render_notfound_panel( $filters );
		self::render_log_settings();

		echo '</div>';
	}

	/**
	 * The Pages tab's address for a page.
	 *
	 * @param string $path   Path of the page.
	 * @param string $period Optional period, a key of MMSAR_Agent_Pages::PERIODS.
	 * @return string
	 */
	public static function page_url( $path, $period = '' ) {
		$args = array(
			'page' => self::SLUG,
			'view' => 'pages',
			'path' => rawurlencode( $path ),
		);
		if ( '' !== $period ) {
			$args['period'] = $period;
		}
		return add_query_arg( $args, admin_url( 'options-general.php' ) );
	}

	/**
	 * Adds "Agent activity" under a published post or page in its list table.
	 *
	 * Shown for the content types the plugin covers, to people who can open the Agent Log, and only
	 * once there is a log to look in.
	 *
	 * @param array   $actions Row actions.
	 * @param WP_Post $post    The row's post.
	 * @return array
	 */
	public static function row_action( $actions, $post ) {
		if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status || ! current_user_can( 'manage_options' )
			|| ! in_array( $post->post_type, mmsar_get_enabled_post_types(), true ) || ! is_post_type_viewable( $post->post_type )
			|| ( ! MMSAR_Agent_Log::is_active() && (int) get_option( MMSAR_Agent_Log::DB_VERSION_OPTION, 0 ) < 1 ) ) {
			return $actions;
		}
		$actions['mmsar_activity'] = sprintf(
			'<a href="%1$s" aria-label="%2$s">%3$s</a>',
			esc_url( self::page_url( MMSAR_Agent_Pages::path_of( $post ) ) ),
			/* translators: %s: title or address of a page on this site */
			esc_attr( sprintf( __( 'Agent activity on %s', 'make-my-site-agent-ready' ), MMSAR_Agent_Pages::title( $post ) ) ),
			esc_html__( 'Agent activity', 'make-my-site-agent-ready' )
		);
		return $actions;
	}

	/**
	 * The posts and pages a typed title matched, to pick one from.
	 *
	 * @param WP_Post[] $posts Matches.
	 * @return void
	 */
	private static function render_page_matches( $posts ) {
		echo '<div class="mmsar-pcard" style="margin:1em 0;"><h3>' . esc_html__( 'More than one page matches. Which one?', 'make-my-site-agent-ready' ) . '</h3><ul>';
		foreach ( $posts as $post ) {
			$path = MMSAR_Agent_Pages::display_path( MMSAR_Agent_Pages::path_of( $post ), $post );
			echo '<li><a href="' . esc_url( self::page_url( $path ) ) . '">' . esc_html( MMSAR_Agent_Pages::title( $post ) ) . '</a>'
				. '<br><span style="font-size:12px;color:#646970;word-break:break-all;">' . esc_html( $path ) . '</span></li>';
		}
		echo '</ul></div>';
	}

	/**
	 * The Pages tab (1.80.0): one page's visitors and what they read, or a list to pick from.
	 *
	 * @return void
	 */
	private static function render_pages() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only choice of what an admin screen shows.
		$input  = isset( $_GET['path'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['path'] ) ) ) : '';
		$period = isset( $_GET['period'] ) ? sanitize_key( wp_unslash( $_GET['period'] ) ) : '30';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! isset( MMSAR_Agent_Pages::PERIODS[ $period ] ) ) {
			$period = '30';
		}

		$top   = MMSAR_Agent_Pages::top();
		$found = MMSAR_Agent_Pages::resolve( $input );
		$shown = '' !== $found['path'] ? MMSAR_Agent_Pages::display_path( $found['path'], $found['post'] ) : $input;

		self::render_page_search( $shown, $top );

		if ( '' !== $found['path'] ) {
			self::render_page_activity( $found['path'], $shown, $found['post'], $period );
			return;
		}
		if ( $found['matches'] ) {
			self::render_page_matches( $found['matches'] );
			return;
		}
		if ( '' !== $input ) {
			echo '<p style="color:#8a1c11;">' . esc_html__( 'No published page has that address or title, and the log has no visits to it. Try another, or pick one below.', 'make-my-site-agent-ready' ) . '</p>';
		}
		self::render_top_pages( $top );
	}

	/**
	 * The Pages tab's search field, with the busiest pages and newest posts as suggestions.
	 *
	 * @param string $value What the field holds.
	 * @param array  $top   MMSAR_Agent_Pages::top().
	 * @return void
	 */
	private static function render_page_search( $value, $top ) {
		$options = array();
		foreach ( $top as $page ) {
			$options[ $page['path'] ] = $page['title'];
		}
		$recent = get_posts(
			array(
				'post_type'              => mmsar_get_enabled_post_types(),
				'post_status'            => 'publish',
				'posts_per_page'         => 100,
				'update_post_meta_cache' => false,
			)
		);
		foreach ( $recent as $post ) {
			$path = MMSAR_Agent_Pages::display_path( MMSAR_Agent_Pages::path_of( $post ), $post );
			if ( ! isset( $options[ $path ] ) ) {
				$options[ $path ] = MMSAR_Agent_Pages::title( $post );
			}
		}

		echo '<form method="get" action="' . esc_url( admin_url( 'options-general.php' ) ) . '" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:16px 0 0;">';
		echo '<input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '"><input type="hidden" name="view" value="pages">';
		echo '<label for="mmsar-page" style="font-weight:600;">' . esc_html__( 'Page', 'make-my-site-agent-ready' ) . '</label>';
		echo '<input type="text" id="mmsar-page" name="path" list="mmsar-page-list" autocomplete="off" value="' . esc_attr( $value ) . '" placeholder="' . esc_attr__( 'Path, full address or title', 'make-my-site-agent-ready' ) . '" style="flex:1 1 260px;max-width:460px;">';
		echo '<datalist id="mmsar-page-list">';
		foreach ( $options as $path => $title ) {
			echo '<option value="' . esc_attr( (string) $path ) . '">' . esc_html( $title ) . '</option>';
		}
		echo '</datalist>';
		echo '<button type="submit" class="button">' . esc_html__( 'Show activity', 'make-my-site-agent-ready' ) . '</button>';
		echo '</form>';
	}

	/**
	 * The pages AI agents visited most, which is what the Pages tab opens on.
	 *
	 * @param array $top MMSAR_Agent_Pages::top().
	 * @return void
	 */
	private static function render_top_pages( $top ) {
		echo '<div class="mmsar-pcard" style="margin:1em 0;"><h3 style="margin-bottom:.2rem;">' . esc_html__( 'Pages AI agents visit most', 'make-my-site-agent-ready' ) . '</h3>';
		if ( ! $top ) {
			echo '<p style="color:#646970;margin:0;"><em>' . esc_html__( 'No AI agent visited a post or page in the last 30 days.', 'make-my-site-agent-ready' ) . '</em></p></div>';
			return;
		}
		$people = 'all' === MMSAR_Agent_Log::page_view_mode();
		echo '<p class="description" style="margin:0 0 .5rem;">' . esc_html__( 'Last 30 days. Choose a page to see who visited it and what they read.', 'make-my-site-agent-ready' ) . '</p>';
		echo '<div style="overflow-x:auto;"><table class="mmsar-ptable"><thead><tr>';
		echo '<th>' . esc_html__( 'Page', 'make-my-site-agent-ready' ) . '</th>';
		echo '<th class="r">' . esc_html__( 'AI agent visits', 'make-my-site-agent-ready' ) . '</th>';
		echo '<th class="r">' . esc_html__( 'Different AI agents', 'make-my-site-agent-ready' ) . '</th>';
		echo '<th class="r">' . esc_html__( 'As Markdown', 'make-my-site-agent-ready' ) . '</th>';
		echo '<th class="r">' . esc_html__( 'Other known bots', 'make-my-site-agent-ready' ) . '</th>';
		if ( $people ) {
			echo '<th class="r">' . esc_html__( 'People', 'make-my-site-agent-ready' ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $top as $page ) {
			echo '<tr><td><a href="' . esc_url( self::page_url( $page['path'] ) ) . '">' . esc_html( $page['title'] ) . '</a>'
				. '<br><span style="font-size:12px;color:#646970;word-break:break-all;">' . esc_html( $page['path'] ) . '</span></td>';
			echo '<td class="r"><strong>' . esc_html( number_format_i18n( $page['agents'] ) ) . '</strong></td>';
			echo '<td class="r">' . esc_html( number_format_i18n( $page['names'] ) ) . '</td>';
			echo '<td class="r">' . esc_html( number_format_i18n( (int) round( 100 * $page['markdown'] / $page['agents'] ) ) ) . '%</td>';
			echo '<td class="r">' . esc_html( number_format_i18n( $page['known'] ) ) . '</td>';
			if ( $people ) {
				echo '<td class="r">' . esc_html( number_format_i18n( $page['people'] ) ) . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table></div></div>';
	}

	/**
	 * One page's activity.
	 *
	 * @param string       $path   Canonical path.
	 * @param string       $shown  The path as displayed.
	 * @param WP_Post|null $post   The page, or null for an address that is not a post.
	 * @param string       $period A key of MMSAR_Agent_Pages::PERIODS.
	 * @return void
	 */
	private static function render_page_activity( $path, $shown, $post, $period ) {
		$data = MMSAR_Agent_Pages::get( $path, $period );
		$ever = '' !== $data['first'];
		if ( $post ) {
			$title = MMSAR_Agent_Pages::title( $post );
			$view  = (string) get_permalink( $post );
		} else {
			$title = MMSAR_Agent_Pages::home_path() === $path ? __( 'Home page', 'make-my-site-agent-ready' ) : $shown;
			$view  = MMSAR_Agent_Pages::home_path() === $path ? home_url( '/' ) : '';
		}

		$links = array();
		if ( '' !== $view ) {
			$links[] = '<a href="' . esc_url( $view ) . '">' . esc_html__( 'View', 'make-my-site-agent-ready' ) . '</a>';
		}
		$edit = $post ? (string) get_edit_post_link( $post->ID, 'raw' ) : '';
		if ( '' !== $edit ) {
			$links[] = '<a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'make-my-site-agent-ready' ) . '</a>';
		}
		if ( $ever || $data['notfound'] ) {
			$links[] = '<a href="' . esc_url( self::page_log_url( $path ) ) . '">' . esc_html__( 'Open in Logs', 'make-my-site-agent-ready' ) . '</a>';
		}

		echo '<h2 style="font-size:20px;margin:20px 0 2px;line-height:1.3;">' . esc_html( $title ) . '</h2>';
		echo '<div style="display:flex;flex-wrap:wrap;gap:6px 16px;justify-content:space-between;align-items:flex-end;">';
		echo '<div>' . ( $title !== $shown ? '<span style="word-break:break-all;">' . esc_html( $shown ) . '</span> &nbsp;' : '' ) . wp_kses_post( implode( ' · ', $links ) ) . '</div>';
		if ( $ever ) {
			$periods = array(
				'30'  => __( '30 days', 'make-my-site-agent-ready' ),
				'90'  => __( '90 days', 'make-my-site-agent-ready' ),
				'all' => __( 'Everything', 'make-my-site-agent-ready' ),
			);
			echo '<div role="group" aria-label="' . esc_attr__( 'Period', 'make-my-site-agent-ready' ) . '" class="button-group" style="display:inline-flex;">';
			foreach ( $periods as $key => $label ) {
				$current = (string) $key === $period;
				echo '<a class="button' . ( $current ? ' button-primary' : '' ) . '"' . ( $current ? ' aria-current="true"' : '' ) . ' href="' . esc_url( self::page_url( $shown, (string) $key ) ) . '">' . esc_html( $label ) . '</a>';
			}
			echo '</div>';
		}
		echo '</div>';

		if ( $ever ) {
			self::render_page_summary( $path, $data, $period );
		}

		echo '<div style="display:flex;flex-wrap:wrap;gap:1em;align-items:flex-start;margin:1em 0;">';
		echo '<div class="mmsar-pcard" style="flex:3 1 560px;min-width:0;box-sizing:border-box;">';
		if ( $ever ) {
			self::render_page_bots( $path, $data );
		} else {
			echo '<p style="margin:0;">' . esc_html__( 'Nothing has been recorded for this page yet.', 'make-my-site-agent-ready' );
			if ( '' !== $data['log_began'] ) {
				/* translators: %s: date */
				echo ' ' . esc_html( sprintf( __( 'The log began on %s.', 'make-my-site-agent-ready' ), self::full_date( $data['log_began'] ) ) );
			}
			echo '</p>';
		}
		echo '</div>';
		echo '<div style="flex:1 1 260px;min-width:0;display:flex;flex-direction:column;gap:1em;">';
		self::render_page_readiness( $post );
		self::render_page_referrals( $data['referrals'] );
		if ( $data['notfound'] ) {
			echo '<div class="mmsar-pcard"><h3>' . esc_html__( 'Requests that found nothing', 'make-my-site-agent-ready' ) . '</h3><ul>';
			foreach ( $data['notfound'] as $asked => $n ) {
				echo '<li class="mmsar-count"><span style="word-break:break-all;">' . esc_html( (string) $asked ) . '</span><strong>' . esc_html( number_format_i18n( $n ) ) . '</strong></li>';
			}
			echo '</ul></div>';
		}
		echo '</div></div>';

		if ( $ever ) {
			echo '<p class="description">' . esc_html__( 'Counts are visits recorded, not every request: the log keeps one per bot, version of the page and address every five minutes.', 'make-my-site-agent-ready' ) . '</p>';
		}
	}

	/**
	 * A stored UTC datetime as a date in the site's own format.
	 *
	 * @param string $utc Stored datetime.
	 * @return string
	 */
	private static function full_date( $utc ) {
		return (string) wp_date( (string) get_option( 'date_format', 'F j, Y' ), (int) strtotime( $utc . ' UTC' ) );
	}

	/**
	 * The Logs tab narrowed to one page, browsers included, plus any other filters.
	 *
	 * @param string $path  Canonical path.
	 * @param array  $extra More filters.
	 * @return string
	 */
	private static function page_log_url( $path, $extra = array() ) {
		$filters = $extra + array(
			'path'    => $path,
			'clients' => array_merge( MMSAR_Agent_Log::client_types(), array( 'unrecorded' ) ),
		);
		return add_query_arg( self::filter_args( $filters, array( 'view' => 'list' ) ), admin_url( 'options-general.php' ) );
	}

	/**
	 * Filters that select exactly what the Pages tab counts for named bots: visits that got the
	 * page, without the ones that used the name falsely.
	 *
	 * @return array
	 */
	private static function counted_filters() {
		return array(
			'categories' => array( MMSAR_Agent_Log::CAT_HTML, MMSAR_Agent_Log::CAT_MARKDOWN, MMSAR_Agent_Log::CAT_DOCS, MMSAR_Agent_Log::CAT_MCP ),
			'verdicts'   => array_values( array_diff( array_merge( MMSAR_Agent_Log_Verify::verdicts(), array( 'pending' ) ), array( MMSAR_Agent_Log_Verify::FAILED ) ) ),
		);
	}

	/**
	 * The one-sentence finding and the chart.
	 *
	 * @param string $path   Canonical path.
	 * @param array  $data   MMSAR_Agent_Pages::get().
	 * @param string $period A key of MMSAR_Agent_Pages::PERIODS.
	 * @return void
	 */
	private static function render_page_summary( $path, $data, $period ) {
		$when = array(
			'30'  => __( 'in the last 30 days', 'make-my-site-agent-ready' ),
			'90'  => __( 'in the last 90 days', 'make-my-site-agent-ready' ),
			'all' => __( 'since the log began', 'make-my-site-agent-ready' ),
		);
		$ai   = $data['ai'];

		echo '<div class="mmsar-pcard" style="margin:1em 0;"><p style="margin:0 0 .8rem;font-size:14px;color:#1d2327;">';
		if ( $ai['agents'] > 0 ) {
			printf(
				/* translators: 1: number of AI agents, 2: number of times, 3: the period, 4: a percentage */
				esc_html__( '%1$s visited this page %2$s %3$s, %4$s%% of them for the Markdown version.', 'make-my-site-agent-ready' ),
				/* translators: %s: number of AI agents */
				'<strong>' . esc_html( sprintf( _n( '%s AI agent', '%s AI agents', $ai['agents'], 'make-my-site-agent-ready' ), number_format_i18n( $ai['agents'] ) ) ) . '</strong>',
				/* translators: %s: number of visits */
				'<strong>' . esc_html( sprintf( _n( '%s time', '%s times', $ai['visits'], 'make-my-site-agent-ready' ), number_format_i18n( $ai['visits'] ) ) ) . '</strong>',
				esc_html( $when[ $period ] ),
				esc_html( number_format_i18n( (int) round( 100 * $ai['markdown'] / $ai['visits'] ) ) )
			);
		} else {
			/* translators: %s: period, such as "in the last 30 days" */
			echo esc_html( sprintf( __( 'No AI agent visited this page %s.', 'make-my-site-agent-ready' ), $when[ $period ] ) );
		}
		/* translators: %s: date */
		echo ' <span style="color:#646970;">' . esc_html( sprintf( __( 'First visit of any kind on record: %s.', 'make-my-site-agent-ready' ), self::full_date( $data['first'] ) ) ) . '</span></p>';

		$labels = array();
		$links  = array();
		foreach ( MMSAR_Agent_Overview::MIX_GROUPS as $g ) {
			$labels[ $g ] = MMSAR_Agent_Overview::mix_label( $g );
		}
		$all             = array_merge( MMSAR_Agent_Log::client_types(), array( 'unrecorded' ) );
		$links['agents'] = self::counted_filters() + array(
			'path'     => $path,
			'clients'  => $all,
			'crawlers' => MMSAR_Agent_Overview::AGENT_CATEGORIES,
		);
		$links['known']  = array( 'crawlers' => array_values( array_diff( MMSAR_Agent_Log::crawler_categories(), MMSAR_Agent_Overview::AGENT_CATEGORIES ) ) ) + $links['agents'];
		$links['people'] = array(
			'clients'  => array( MMSAR_Agent_Log::CLIENT_BROWSER ),
			'crawlers' => array( MMSAR_Agent_Log::CRAWLER_UNRECOGNISED ),
		) + $links['agents'];

		self::render_stacked_chart(
			array(
				'aria'    => 'week' === $data['unit']
					? __( 'Visits to this page per week, stacked by who made them. The same numbers are in the table below the chart.', 'make-my-site-agent-ready' )
					: __( 'Visits to this page per day, stacked by who made them. The same numbers are in the table below the chart.', 'make-my-site-agent-ready' ),
				'labels'  => $labels,
				'colours' => self::mix_colours(),
				'links'   => $links,
				'unit'    => $data['unit'],
				'count'   => static function ( $n ) {
					/* translators: %s: number of visits */
					return sprintf( _n( '%s visit', '%s visits', $n, 'make-my-site-agent-ready' ), number_format_i18n( $n ) );
				},
				'empty'   => __( 'No visits recorded in this period.', 'make-my-site-agent-ready' ),
				'data'    => $data['mix'],
			)
		);
		echo '</div>';
		self::render_people_note( $data['mix'] );
	}

	/**
	 * The bots that visited, by purpose, with what each one read.
	 *
	 * @param string $path Canonical path.
	 * @param array  $data MMSAR_Agent_Pages::get().
	 * @return void
	 */
	private static function render_page_bots( $path, $data ) {
		echo '<h3>' . esc_html__( 'Which bots visited, and what they read', 'make-my-site-agent-ready' ) . '</h3>';
		if ( ! $data['groups'] ) {
			echo '<p style="color:#646970;margin:0;"><em>' . esc_html__( 'No recognised bots in this period.', 'make-my-site-agent-ready' ) . '</em></p>';
		} else {
			$heads = array(
				'html'     => __( 'HTML', 'make-my-site-agent-ready' ),
				'markdown' => __( 'Markdown', 'make-my-site-agent-ready' ),
				'jsonld'   => __( 'JSON-LD', 'make-my-site-agent-ready' ),
				'mcp'      => __( 'MCP', 'make-my-site-agent-ready' ),
			);
			echo '<div style="overflow-x:auto;"><table class="mmsar-ptable"><thead><tr>';
			echo '<th>' . esc_html__( 'Bot', 'make-my-site-agent-ready' ) . '</th><th>' . esc_html__( 'Identity', 'make-my-site-agent-ready' ) . '</th>';
			echo '<th class="r">' . esc_html__( 'Visits', 'make-my-site-agent-ready' ) . '</th>';
			foreach ( $heads as $format => $head ) {
				echo '<th class="r"' . ( 'mcp' === $format ? ' title="' . esc_attr__( 'Read through the site\'s MCP server', 'make-my-site-agent-ready' ) . '"' : '' ) . '>' . esc_html( $head ) . '</th>';
			}
			echo '<th class="r">' . esc_html__( 'Last visit', 'make-my-site-agent-ready' ) . '</th></tr></thead>';

			$pills = self::identity_pills();
			foreach ( $data['groups'] as $i => $group ) {
				$id = 'mmsar-bots-' . $i;
				/* translators: %s: number of bots */
				$count = sprintf( _n( '%s bot', '%s bots', count( $group['bots'] ), 'make-my-site-agent-ready' ), number_format_i18n( count( $group['bots'] ) ) );
				echo '<tbody class="g"><tr><td colspan="2"><button type="button" class="mmsar-group" aria-expanded="true" aria-controls="' . esc_attr( $id ) . '"' . ( $group['ai'] ? '' : ' data-closed="1"' ) . '>'
					. esc_html( MMSAR_Agent_Log::crawler_category_label( $group['category'] ) ) . '</button> <span style="color:#646970;">'
					. esc_html( $count ) . '</span></td>';
				echo '<td class="r"><strong>' . esc_html( number_format_i18n( $group['n'] ) ) . '</strong></td>';
				foreach ( array_keys( $heads ) as $format ) {
					echo '<td class="r">' . ( $group['formats'][ $format ] ? esc_html( number_format_i18n( $group['formats'][ $format ] ) ) : '' ) . '</td>';
				}
				echo '<td></td></tr></tbody><tbody id="' . esc_attr( $id ) . '">';
				foreach ( $group['bots'] as $bot ) {
					$url = self::page_log_url( $path, self::counted_filters() + array( 'bot' => $bot['name'] ) );
					echo '<tr><td style="padding-left:1.1rem;">' . esc_html( $bot['name'] ) . '</td>';
					echo '<td><span style="' . esc_attr( $pills[ $bot['identity'] ] ) . 'display:inline-block;padding:1px 7px;border-radius:9px;font-size:11px;white-space:nowrap;">' . esc_html( MMSAR_Agent_Overview::identity_label( $bot['identity'] ) ) . '</span></td>';
					/* translators: %s: name of a bot */
					echo '<td class="r"><a href="' . esc_url( $url ) . '" title="' . esc_attr( sprintf( __( 'Show %s\'s visits in Logs', 'make-my-site-agent-ready' ), $bot['name'] ) ) . '">' . esc_html( number_format_i18n( $bot['n'] ) ) . '</a></td>';
					foreach ( array_keys( $heads ) as $format ) {
						echo '<td class="r">' . ( $bot['formats'][ $format ] ? esc_html( number_format_i18n( $bot['formats'][ $format ] ) ) : '<span style="color:#8c8f94;">–</span>' ) . '</td>';
					}
					$stamp = (int) strtotime( $bot['last'] . ' UTC' );
					echo '<td class="r" title="' . esc_attr( (string) wp_date( 'Y-m-d H:i', $stamp ) ) . '">' . esc_html( (string) wp_date( wp_date( 'Y', $stamp ) === wp_date( 'Y' ) ? 'M j' : 'M j Y', $stamp ) ) . '</td></tr>';
				}
				echo '</tbody>';
			}
			echo '</table></div>';
			// Every group is open in the markup, so nothing is out of reach without this script.
			?>
			<script>
			document.querySelectorAll( '.mmsar-group' ).forEach( function ( button ) {
				var rows = document.getElementById( button.getAttribute( 'aria-controls' ) );
				function show( open ) {
					rows.hidden = ! open;
					button.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
				}
				button.addEventListener( 'click', function () { show( rows.hidden ); } );
				if ( button.dataset.closed ) { show( false ); }
			} );
			</script>
			<?php
		}

		if ( $data['spoofed'] > 0 ) {
			$url = self::page_log_url( $path, array( 'verdicts' => array( MMSAR_Agent_Log_Verify::FAILED ) ) );
			echo '<p class="description" style="margin:.7rem 0 0;">';
			printf(
				/* translators: %s: linked number of visits, such as "3 visits" */
				esc_html__( 'Not listed: %s that used a bot\'s name falsely.', 'make-my-site-agent-ready' ),
				/* translators: %s: number of visits */
				'<a href="' . esc_url( $url ) . '">' . esc_html( sprintf( _n( '%s visit', '%s visits', $data['spoofed'], 'make-my-site-agent-ready' ), number_format_i18n( $data['spoofed'] ) ) ) . '</a>'
			);
			echo '</p>';
		}
	}

	/**
	 * What an agent can read at this page.
	 *
	 * @param WP_Post|null $post The page, or null.
	 * @return void
	 */
	private static function render_page_readiness( $post ) {
		echo '<div class="mmsar-pcard"><h3>' . esc_html__( 'What agents can read here', 'make-my-site-agent-ready' ) . '</h3><ul>';
		foreach ( MMSAR_Agent_Pages::readiness( $post ) as $item ) {
			$label = '' !== $item['url'] ? '<a href="' . esc_url( $item['url'] ) . '">' . esc_html( $item['label'] ) . '</a>' : esc_html( $item['label'] );
			echo '<li><span aria-hidden="true">' . ( $item['ok'] ? '✓' : '✗' ) . '</span> ' . wp_kses_post( $label );
			if ( '' !== $item['note'] ) {
				echo esc_html( ( $item['ok'] ? ', ' : ': ' ) . $item['note'] );
			}
			echo '</li>';
		}
		echo '</ul></div>';
	}

	/**
	 * People AI assistants sent to this page.
	 *
	 * @param array<string, int> $referrals Assistant key => people.
	 * @return void
	 */
	private static function render_page_referrals( $referrals ) {
		echo '<div class="mmsar-pcard"><h3>' . esc_html__( 'People sent here by AI assistants', 'make-my-site-agent-ready' ) . '</h3>';
		if ( $referrals ) {
			echo '<ul>';
			foreach ( $referrals as $assistant => $n ) {
				echo '<li class="mmsar-count"><span>' . esc_html( MMSAR_Referrals::label( (string) $assistant ) ) . '</span><strong>' . esc_html( number_format_i18n( $n ) ) . '</strong></li>';
			}
			echo '</ul><p class="description" style="margin:.5rem 0 0;">' . esc_html__( 'A floor: most assistants don\'t say where a visitor came from.', 'make-my-site-agent-ready' ) . '</p>';
		} elseif ( MMSAR_Referrals::is_enabled() ) {
			echo '<p style="color:#646970;margin:0;">' . esc_html__( 'None recorded in this period.', 'make-my-site-agent-ready' ) . '</p>';
		} else {
			echo '<p style="color:#646970;margin:0;">' . esc_html__( 'Not being counted.', 'make-my-site-agent-ready' )
				. ' <a href="' . esc_url( admin_url( 'options-general.php?page=make-my-site-agent-ready#mmsar-referrals' ) ) . '">' . esc_html__( 'Switch it on in the settings', 'make-my-site-agent-ready' ) . '</a></p>';
		}
		echo '</div>';
	}

	/**
	 * Badge styles for the identity words, shared by the Summary and Pages tabs.
	 *
	 * @return array<string, string> Identity => inline style.
	 */
	private static function identity_pills() {
		$styles = self::verdict_styles();
		return array(
			'verified'    => $styles[ MMSAR_Agent_Log_Verify::VERIFIED ],
			'client'      => $styles[ MMSAR_Agent_Log_Verify::CLIENT ],
			'partly'      => $styles[ MMSAR_Agent_Log_Verify::NODNS ],
			'uncheckable' => $styles[ MMSAR_Agent_Log_Verify::UNVERIFIABLE ],
			'unconfirmed' => $styles[ MMSAR_Agent_Log_Verify::UNCLAIMED ],
		);
	}

	/**
	 * The journeys view: the log's requests stitched back into per-caller visits.
	 *
	 * The question this answers is the one the flat list cannot: not which agents fetch what, but
	 * what one of them did in order — where it came in, what it followed, whether it took the
	 * markdown after the HTML, where it gave up. The rows are the same rows; only the grouping is
	 * new.
	 *
	 * Rendered from a bounded window of recent requests, and the summary line says so. A visit
	 * whose earlier requests fell outside that window is shown as what is known of it rather than
	 * hidden, which is why the note about truncation is unconditional once the window is full.
	 *
	 * @param array  $filters Current filter set.
	 * @param string $ip      Address to narrow to, or empty.
	 * @param array  $extra   View-state arguments, from view_args().
	 * @return void
	 */
	private static function render_journeys( $filters, $ip, $extra ) {
		$result     = MMSAR_Agent_Log::get_journeys( $filters, $ip );
		$all        = $result['visits'];
		$multi_only = self::current_multi_only();
		$single     = 0;

		foreach ( $all as $visit ) {
			if ( count( $visit['hops'] ) < 2 ) {
				++$single;
			}
		}

		$visits = $multi_only
			? array_values(
				array_filter(
					$all,
					static function ( $visit ) {
						return count( $visit['hops'] ) > 1;
					}
				)
			)
			: $all;

		self::render_journey_controls( $filters, $ip, $extra, count( $visits ), $single, $result );

		if ( ! $visits ) {
			echo '<p><em>';
			if ( ! $all ) {
				esc_html_e( 'No requests match these filters, so there are no journeys to build. Agent traffic is intermittent — leave the log on and check back.', 'make-my-site-agent-ready' );
			} elseif ( self::filters_active( $filters ) ) {
				// The likeliest way to arrive here, and it is worth naming rather than leaving the
				// reader to deduce it: a journey is interesting because it crosses surfaces, so
				// filtering down to one surface reduces most visits to a single request and empties
				// this view. The filter is doing exactly what it says; it is simply the wrong tool
				// on this tab.
				esc_html_e( 'Every visit left after these filters is a single request, so there is no sequence to show. A journey is a caller moving between surfaces, so narrowing to one surface takes the sequence apart — reset the Surface filter to see the journeys these requests belong to, or use the button above to list the visits as they are.', 'make-my-site-agent-ready' );
			} else {
				esc_html_e( 'Every visit in this window was a single request: each caller took one thing and left. Use the button above to list them.', 'make-my-site-agent-ready' );
			}
			echo '</em></p>';
			return;
		}

		$pages = max( 1, (int) ceil( count( $visits ) / self::VISITS_PER_PAGE ) );
		$paged = self::current_page( $pages );
		$page  = array_slice( $visits, ( $paged - 1 ) * self::VISITS_PER_PAGE, self::VISITS_PER_PAGE );

		// Attribution is resolved for the visits actually on screen, not for the whole window: it
		// costs a query over a time span per call, and the list view pays it for one page of rows
		// for the same reason.
		$samples = array();
		foreach ( $page as $i => $visit ) {
			$samples[ $i ] = $visit['sample'];
		}
		$samples = MMSAR_Agent_Log_Attribution::annotate( $samples );

		echo '<table class="widefat striped"><thead><tr>';
		echo '<th style="width:14%;">' . esc_html__( 'Started', 'make-my-site-agent-ready' ) . '</th>';
		echo '<th>' . esc_html__( 'Agent', 'make-my-site-agent-ready' ) . '</th>';
		echo '<th style="width:8%;">' . esc_html__( 'Requests', 'make-my-site-agent-ready' ) . '</th>';
		echo '<th style="width:10%;">' . esc_html__( 'Lasted', 'make-my-site-agent-ready' ) . '</th>';
		echo '<th style="width:12%;">' . esc_html__( 'Identity', 'make-my-site-agent-ready' ) . '</th>';
		echo '<th style="width:14%;">' . esc_html__( 'IP', 'make-my-site-agent-ready' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $page as $i => $visit ) {
			$sample = isset( $samples[ $i ] ) ? $samples[ $i ] : $visit['sample'];
			self::render_journey_row( $visit, $sample, $filters, $ip );
		}

		echo '</tbody></table>';

		if ( $pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">';
			echo wp_kses_post(
				paginate_links(
					array(
						'base'      => add_query_arg(
							array_merge( self::filter_args( $filters, $extra ), array( 'paged' => '%#%' ) ),
							admin_url( 'options-general.php' )
						),
						'format'    => '',
						'current'   => $paged,
						'total'     => $pages,
						'prev_text' => '&laquo;',
						'next_text' => '&raquo;',
					)
				)
			);
			echo '</div></div>';
		}
	}

	/**
	 * One visit: a summary row, and the requests it was made of beneath it.
	 *
	 * A `details` element rather than a script-driven toggle, so the sequence opens with JavaScript
	 * off and the whole page still prints and searches as one document — a browser's find-in-page
	 * reaches inside a closed `details`, which is exactly what someone hunting for a path wants.
	 *
	 * @param array  $visit   Visit, from get_journeys().
	 * @param array  $sample  The visit's representative row, attribution-annotated.
	 * @param array  $filters Current filter set.
	 * @param string $ip      Current address filter.
	 * @return void
	 */
	private static function render_journey_row( $visit, $sample, $filters, $ip ) {
		$hops  = $visit['hops'];
		$count = count( $hops );

		echo '<tr>';
		echo '<td>' . esc_html( wp_date( 'Y-m-d H:i', $visit['started'] ) ) . '</td>';

		echo '<td>' . esc_html( '' !== $visit['agent'] ? $visit['agent'] : '—' );
		echo self::crawler_tag( (string) $visit['agent'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from esc_html() in crawler_tag().
		$attributed = isset( $sample['attributed_to'] ) ? (string) $sample['attributed_to'] : '';
		if ( '' !== $attributed ) {
			echo '<br><span style="font-size:11px;color:#8c8f94;">'
				/* translators: %s: name of the client a forged crawler identity is attributed to. */
				. esc_html( sprintf( __( 'spoofed by %s', 'make-my-site-agent-ready' ), $attributed ) )
				. '</span>';
		}
		echo '</td>';

		echo '<td>' . esc_html( number_format_i18n( $count ) ) . '</td>';
		echo '<td>' . esc_html( self::duration_label( $visit['ended'] - $visit['started'] ) ) . '</td>';
		echo '<td>' . wp_kses_post( self::verdict_badge( $sample ) ) . '</td>';
		$addresses = isset( $visit['addresses'] ) ? (array) $visit['addresses'] : array();
		$shown_ip  = self::visit_address( $visit );
		echo '<td>' . ( '' === $ip ? wp_kses_post( self::ip_cell( $shown_ip, $filters ) ) : '<code>' . esc_html( $shown_ip ) . '</code>' );
		if ( count( $addresses ) > 1 ) {
			// Two precisions of one caller, which is worth naming rather than hiding behind whichever
			// of them the cell happened to show. The per-request addresses are in the sequence below.
			echo '<br><span style="font-size:11px;color:#8c8f94;">' . esc_html(
				sprintf(
					/* translators: %s: number of distinct addresses recorded for one visit */
					_n( '%s address recorded', '%s addresses recorded', count( $addresses ), 'make-my-site-agent-ready' ),
					number_format_i18n( count( $addresses ) )
				)
			) . '</span>';
		}
		echo '</td>';
		echo '</tr>';

		echo '<tr><td colspan="6" style="padding:0 1rem .8rem;">';
		echo '<details><summary style="cursor:pointer;color:#2271b1;">' . esc_html(
			sprintf(
				/* translators: %s: number of requests in the visit */
				_n( 'Show the %s request', 'Show all %s requests in order', $count, 'make-my-site-agent-ready' ),
				number_format_i18n( $count )
			)
		) . '</summary>';

		echo '<ol style="margin:.6rem 0 .2rem 1.4rem;">';
		$previous    = 0;
		$show_hop_ip = count( $addresses ) > 1;
		foreach ( $hops as $hop ) {
			echo '<li style="margin-bottom:.25rem;">';
			echo '<span style="color:#8c8f94;font-variant-numeric:tabular-nums;">' . esc_html( wp_date( 'H:i:s', $hop['when'] ) ) . '</span> ';
			echo '<strong>' . esc_html( '' !== $hop['surface'] ? $hop['surface'] : '—' ) . '</strong>';
			if ( '' !== $hop['detail'] ) {
				echo ' <code>' . esc_html( $hop['detail'] ) . '</code>';
			}
			if ( isset( $hop['arguments'] ) && '' !== $hop['arguments'] ) {
				echo ' <code style="font-size:11px;">' . esc_html( $hop['arguments'] ) . '</code>';
			}

			// The gap since the previous request, which is where the shape of a run shows: steady
			// intervals read as a crawl working a list, a long pause as something coming back.
			if ( $previous > 0 && $hop['when'] - $previous > 0 ) {
				echo ' <span style="font-size:11px;color:#8c8f94;">'
					. esc_html(
						sprintf(
							/* translators: %s: a length of time, e.g. "12s" */
							__( '+%s', 'make-my-site-agent-ready' ),
							self::duration_label( $hop['when'] - $previous )
						)
					)
					. '</span>';
			}
			if ( $show_hop_ip && '' !== $hop['ip'] ) {
				echo ' <span style="font-size:11px;color:#8c8f94;">' . esc_html( $hop['ip'] ) . '</span>';
			}
			echo '</li>';
			$previous = $hop['when'];
		}
		echo '</ol>';

		echo '</details>';
		echo '</td></tr>';
	}

	/**
	 * The controls and summary above the journeys table.
	 *
	 * @param array  $filters Current filter set.
	 * @param string $ip      Address narrowed to, or empty.
	 * @param array  $extra   View-state arguments.
	 * @param int    $shown   Visits after the single-request test.
	 * @param int    $single  Visits of exactly one request.
	 * @param array  $result  Raw result from get_journeys(), for the window note.
	 * @return void
	 */
	private static function render_journey_controls( $filters, $ip, $extra, $shown, $single, $result ) {
		echo '<div style="margin:1em 0;padding:.8rem 1.2rem;background:#fff;border:1px solid #c3c4c7;">';

		// The toggle is a link rather than a checkbox in a form: it is one binary state, and a link
		// keeps it a bookmarkable URL like every other control on this screen.
		$toggle_extra           = $extra;
		$toggle_extra['single'] = self::current_multi_only() ? '1' : '';
		$toggle_url             = add_query_arg( self::filter_args( $filters, $toggle_extra ), admin_url( 'options-general.php' ) );

		echo '<a href="' . esc_url( $toggle_url ) . '" class="button button-secondary">' . esc_html(
			self::current_multi_only()
				? __( 'Include single-request visits', 'make-my-site-agent-ready' )
				: __( 'Hide single-request visits', 'make-my-site-agent-ready' )
		) . '</a>';

		echo '<p class="description" style="margin:.5rem 0 0;">';
		if ( '' !== $ip ) {
			$clear       = $extra;
			$clear['ip'] = '';
			printf(
				/* translators: 1: an IP address, 2: number of visits */
				esc_html__( 'Showing %1$s and the rest of its network — %2$s visits. The network rather than the single address, because this log stores a caller at two precisions and an exact match would show only half of what it did; callers are still told apart by the name they declare.', 'make-my-site-agent-ready' ),
				'<code>' . esc_html( $ip ) . '</code>',
				'<strong>' . esc_html( number_format_i18n( $shown ) ) . '</strong>'
			);
			echo ' <a href="' . esc_url( add_query_arg( self::filter_args( $filters, $clear ), admin_url( 'options-general.php' ) ) ) . '">'
				. esc_html__( 'Show every address', 'make-my-site-agent-ready' ) . '</a>';
		} else {
			printf(
				/* translators: 1: visits shown, 2: requests they were built from */
				esc_html__( '%1$s visits, built from the most recent %2$s requests that match these filters.', 'make-my-site-agent-ready' ),
				'<strong>' . esc_html( number_format_i18n( $shown ) ) . '</strong>',
				'<strong>' . esc_html( number_format_i18n( (int) $result['rows'] ) ) . '</strong>'
			);
		}

		if ( self::current_multi_only() && $single > 0 ) {
			echo ' ';
			printf(
				/* translators: %s: number of hidden single-request visits */
				esc_html( _n( '%s visit of a single request is hidden.', '%s visits of a single request are hidden.', $single, 'make-my-site-agent-ready' ) ),
				'<strong>' . esc_html( number_format_i18n( $single ) ) . '</strong>'
			);
		}

		if ( ! empty( $result['window_full'] ) ) {
			echo ' ';
			esc_html_e( 'That window is full, so the oldest visit shown may have begun before it and be missing its first requests.', 'make-my-site-agent-ready' );
		}

		echo '</p>';

		// A visit is bounded by silence, and how much silence is a choice the reader should be able
		// to see rather than infer from where the groups happen to fall.
		echo '<p class="description" style="margin:.4rem 0 0;">';
		printf(
			/* translators: %s: a length of time, e.g. "30m" */
			esc_html__( 'A caller going quiet for longer than %s starts a new visit. A visit is one network and one declared agent, so a client that renames itself partway through appears twice — while one that this log records at two precisions, a full address for agent files and a network for page views, stays a single journey.', 'make-my-site-agent-ready' ),
			'<strong>' . esc_html( self::duration_label( (int) apply_filters( 'mmsar_agent_log_visit_gap', MMSAR_Agent_Log::VISIT_GAP ) ) ) . '</strong>'
		);
		echo '</p>';

		echo '</div>';
	}

	/**
	 * A span of seconds as something short enough for a table cell.
	 *
	 * Deliberately not human_time_diff(), which phrases a span relative to now ("2 hours ago") and
	 * rounds to one unit. These are durations, not distances into the past, and the difference
	 * between a nine-second visit and a nine-minute one is the whole point of the column.
	 *
	 * @param int $seconds Span in seconds.
	 * @return string
	 */
	private static function duration_label( $seconds ) {
		$seconds = max( 0, (int) $seconds );

		if ( $seconds < 60 ) {
			/* translators: %s: a number of seconds */
			return sprintf( __( '%ss', 'make-my-site-agent-ready' ), number_format_i18n( $seconds ) );
		}
		if ( $seconds < HOUR_IN_SECONDS ) {
			$minutes = intdiv( $seconds, 60 );
			$rest    = $seconds % 60;
			if ( 0 === $rest ) {
				/* translators: %s: a number of minutes */
				return sprintf( __( '%sm', 'make-my-site-agent-ready' ), number_format_i18n( $minutes ) );
			}
			/* translators: 1: minutes, 2: seconds */
			return sprintf( __( '%1$sm %2$ss', 'make-my-site-agent-ready' ), number_format_i18n( $minutes ), number_format_i18n( $rest ) );
		}

		$hours = intdiv( $seconds, HOUR_IN_SECONDS );
		$rest  = intdiv( $seconds % HOUR_IN_SECONDS, 60 );
		if ( 0 === $rest ) {
			/* translators: %s: a number of hours */
			return sprintf( __( '%sh', 'make-my-site-agent-ready' ), number_format_i18n( $hours ) );
		}
		/* translators: 1: hours, 2: minutes */
		return sprintf( __( '%1$sh %2$sm', 'make-my-site-agent-ready' ), number_format_i18n( $hours ), number_format_i18n( $rest ) );
	}

	/**
	 * The address that best represents a visit.
	 *
	 * The most specific one recorded, which is the full address whenever the visit contains any
	 * request that kept one. That is the value worth showing: it is what verification ran against
	 * and what the reader would act on, where the reduced form names a network rather than a
	 * caller. A visit whose every request was reduced shows the network, because that is all this
	 * log knows about it.
	 *
	 * @param array $visit Visit, from get_journeys().
	 * @return string
	 */
	private static function visit_address( $visit ) {
		$addresses = isset( $visit['addresses'] ) ? (array) $visit['addresses'] : array();
		foreach ( $addresses as $address ) {
			if ( MMSAR_Agent_Log::anonymize_ip( $address ) !== $address ) {
				return (string) $address;
			}
		}
		if ( $addresses ) {
			return (string) $addresses[0];
		}
		return isset( $visit['ip'] ) ? (string) $visit['ip'] : '';
	}

	/**
	 * The IP cell in the list view, linked to that address's journeys.
	 *
	 * The link is the shortest path between the two views and the reason they belong on one screen:
	 * a single interesting row in the list is almost always a question about what else that caller
	 * did, and answering it used to mean exporting the CSV and sorting it by hand.
	 *
	 * An address that will not validate is shown as plain text rather than linked. Every value this
	 * plugin writes validates, including the reduced forms; anything that does not came from
	 * somewhere else, and a link built from it would be a link to nothing.
	 *
	 * @param string $ip      Address as stored.
	 * @param array  $filters Current filter set, carried into the journeys view.
	 * @return string Escaped markup.
	 */
	private static function ip_cell( $ip, $filters ) {
		if ( '' === $ip ) {
			return '<code></code>';
		}
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return '<code>' . esc_html( $ip ) . '</code>';
		}

		unset( $filters['path'], $filters['bot'] );
		$url = add_query_arg(
			self::filter_args(
				$filters,
				array(
					'view' => 'journeys',
					'ip'   => $ip,
				)
			),
			admin_url( 'options-general.php' )
		);

		return '<a href="' . esc_url( $url ) . '" title="'
			. esc_attr__( 'Show this address as journeys', 'make-my-site-agent-ready' )
			. '"><code>' . esc_html( $ip ) . '</code></a>';
	}

	/**
	 * The view tabs, in the order of VIEWS.
	 *
	 * Filters are carried across, because they are a statement about which requests are interesting
	 * and that does not stop being true when the shape of the display changes. The address filter
	 * is not: it belongs to the journeys view, which is the only one that reads it, and carrying it
	 * onto a list-view tab that ignores it would show an unnarrowed list under a narrowed URL.
	 *
	 * @param string $view    Current view.
	 * @param array  $filters Current filter set.
	 * @param string $ip      Current address filter.
	 * @return void
	 */
	private static function render_view_tabs( $view, $filters, $ip ) {
		$tabs = array(
			'list'     => __( 'Logs', 'make-my-site-agent-ready' ),
			'summary'  => __( 'Summary', 'make-my-site-agent-ready' ),
			'journeys' => __( 'Journeys', 'make-my-site-agent-ready' ),
			'pages'    => __( 'Pages', 'make-my-site-agent-ready' ),
		);

		echo '<h2 class="nav-tab-wrapper" style="margin-bottom:0;">';
		foreach ( $tabs as $slug => $label ) {
			// The Summary and Pages take no filters: each reads everything it covers.
			if ( 'summary' === $slug || 'pages' === $slug ) {
				$url = add_query_arg(
					array(
						'page' => self::SLUG,
						'view' => $slug,
					),
					admin_url( 'options-general.php' )
				);
				printf(
					'<a href="%1$s" class="nav-tab%2$s">%3$s</a>',
					esc_url( $url ),
					$slug === $view ? ' nav-tab-active' : '',
					esc_html( $label )
				);
				continue;
			}
			$args  = array( 'view' => $slug );
			$carry = $filters;
			if ( 'journeys' === $slug ) {
				$args['ip'] = $ip;
				// One page or one bot takes a journey apart: every visit would be a single step.
				unset( $carry['path'], $carry['bot'] );
			}
			$url = add_query_arg( self::filter_args( $carry, $args ), admin_url( 'options-general.php' ) );
			printf(
				'<a href="%1$s" class="nav-tab%2$s">%3$s</a>',
				esc_url( $url ),
				$slug === $view ? ' nav-tab-active' : '',
				esc_html( $label )
			);
		}
		echo '</h2>';
	}

	/**
	 * A log time on one line: "Nov 2, 17:20", with the year only when it is not this year.
	 *
	 * @param int $stamp Unix timestamp.
	 * @return string
	 */
	private static function short_time( $stamp ) {
		$format = wp_date( 'Y', $stamp ) === wp_date( 'Y' ) ? 'M j, H:i' : 'M j Y, H:i';
		return (string) wp_date( $format, $stamp );
	}

	/**
	 * The Requested cell: the surface on the first line, and the part in brackets, such as what
	 * the request's Accept header asked for, on a smaller second line.
	 *
	 * @param string $surface Stored surface label.
	 * @return string Escaped HTML.
	 */
	private static function surface_cell( $surface ) {
		if ( '' === $surface ) {
			return '—';
		}
		if ( preg_match( '/^(.+?) \((.+)\)$/', $surface, $m ) ) {
			return esc_html( $m[1] ) . '<br><span style="font-size:11px;color:#646970;">' . esc_html( $m[2] ) . '</span>';
		}
		return esc_html( $surface );
	}

	/**
	 * A one-word client label for the table. The full label is the cell's hover text and is what
	 * the filters, the export and the ability use.
	 *
	 * @param string $type Stored client type.
	 * @return string
	 */
	private static function client_short_label( $type ) {
		switch ( $type ) {
			case MMSAR_Agent_Log::CLIENT_CRAWLER:
				return __( 'Crawler', 'make-my-site-agent-ready' );
			case MMSAR_Agent_Log::CLIENT_BROWSER:
				return __( 'Browser', 'make-my-site-agent-ready' );
			case MMSAR_Agent_Log::CLIENT_HTTP:
				return __( 'Script', 'make-my-site-agent-ready' );
			default:
				return '—';
		}
	}

	/**
	 * The signals under the Client cell: one small badge per signal present on the row, or nothing.
	 *
	 * A column of their own until 1.71.1; it read "—" on almost every row and took the width of one.
	 *
	 * Worded so none of them reads as a verdict. "Signed" says "claims" unless the signature was
	 * checked and held (1.77.0), and then says whose key it was; the cloud badge
	 * names a network rather than a kind of visitor, and a stored network that straddles a range
	 * edge says "possibly" rather than picking a side.
	 *
	 * @param array $entry Stored row.
	 * @return string HTML built from escaped parts.
	 */
	private static function signal_badges( $entry ) {
		$signals = MMSAR_Agent_Log_Signals::for_row( $entry );
		$badges  = array();
		$style   = 'display:inline-block;font-size:11px;line-height:1.5;padding:0 .4em;margin:0 .2em .2em 0;border-radius:3px;';

		if ( '' !== $signals['signature_agent'] ) {
			$host  = MMSAR_Agent_Log_Signals::signature_agent_label( $signals['signature_agent'] );
			$check = $signals['signature_check'];
			if ( MMSAR_Agent_Log_WBA::VALID === $check ) {
				$title = __( 'Carried a Web Bot Auth signature that checked out against this operator\'s published key: the request came from that operator.', 'make-my-site-agent-ready' );
				/* translators: %s: host whose key signed the request */
				$text = sprintf( __( 'Signed by %s', 'make-my-site-agent-ready' ), $host );
			} else {
				$title = '' === $check
					? __( 'Carried a Web Bot Auth signature. Not checked: this is what the request claims.', 'make-my-site-agent-ready' )
					: sprintf(
						/* translators: %s: what the signature check found, such as "signature did not check out" */
						__( 'Carried a Web Bot Auth signature: %s. A signature that does not check out is never counted as spoofing on its own.', 'make-my-site-agent-ready' ),
						MMSAR_Agent_Log_WBA::label( $check )
					);
				if ( '' !== $signals['signature_reason'] ) {
					/* translators: %s: the rule the signature broke, such as "no key id" */
					$title .= ' ' . sprintf( __( 'Set aside because: %s.', 'make-my-site-agent-ready' ), MMSAR_Agent_Log_WBA::reason_label( $signals['signature_reason'] ) );
				}
				$text = '' === $check
					? sprintf(
						/* translators: %s: host the signature claims to come from */
						__( 'Signed, claims %s', 'make-my-site-agent-ready' ),
						$host
					)
					: sprintf(
						/* translators: 1: host the signature claims to come from, 2: what the check found */
						__( 'Signed, claims %1$s (%2$s)', 'make-my-site-agent-ready' ),
						$host,
						MMSAR_Agent_Log_WBA::label( $check )
					);
			}
			$badges[] = '<span style="' . esc_attr( $style . 'background:#e7f0f8;color:#1d4e7a;' ) . '" title="' . esc_attr( $title ) . '">' . esc_html( $text ) . '</span>';
		}
		if ( '' !== $signals['ans_name'] ) {
			$badges[] = '<span style="' . esc_attr( $style . 'background:#e7f0f8;color:#1d4e7a;' ) . '" title="' . esc_attr__( 'Carried an Agent Name Service proof (a DPoP header with ANS claims). Not verified: this is what the request claims.', 'make-my-site-agent-ready' ) . '">'
				. esc_html(
					sprintf(
						/* translators: %s: the ANS name the request claims, such as ans://v1.0.0.agent.example.com */
						__( 'ANS, claims %s', 'make-my-site-agent-ready' ),
						MMSAR_Agent_Log_Signals::ans_name_label( $signals['ans_name'] )
					)
				)
				. '</span>';
		}
		if ( null !== $signals['cloud_network'] && '' !== $signals['cloud_network'] ) {
			$partial = MMSAR_Agent_Log_Signals::CLOUD_PARTIAL === $signals['cloud_network'];
			$text    = $partial
				? __( 'Possibly a cloud network', 'make-my-site-agent-ready' )
				: sprintf(
					/* translators: %s: cloud provider name */
					__( 'Cloud network (%s)', 'make-my-site-agent-ready' ),
					MMSAR_Agent_Log_Signals::cloud_label( $signals['cloud_network'] )
				);
			$is_http  = isset( $entry['client_type'] ) && MMSAR_Agent_Log::CLIENT_HTTP === $entry['client_type'];
			$hint     = $partial
				? __( 'The stored network only partly overlaps a published cloud range, so which side this request came from cannot be told.', 'make-my-site-agent-ready' )
				: ( $is_http
					? __( 'The address is in this provider\'s published range: a script or service running on rented servers, not on someone\'s own connection.', 'make-my-site-agent-ready' )
					: __( 'The address is in this provider\'s published range. Cloud browser agents arrive this way; so do some VPN and corporate-proxy users.', 'make-my-site-agent-ready' ) );
			$badges[] = '<span style="' . esc_attr( $style . 'background:#f6f7f7;color:#50575e;' ) . '" title="' . esc_attr( $hint ) . '">' . esc_html( $text ) . '</span>';
		}
		if ( true === $signals['same_site'] ) {
			$badges[] = '<span style="' . esc_attr( $style . 'background:#f6f7f7;color:#50575e;' ) . '" title="' . esc_attr__( 'Followed a link on this site. Only yes or no is kept.', 'make-my-site-agent-ready' ) . '">'
				. esc_html__( 'From a link here', 'make-my-site-agent-ready' )
				. '</span>';
		}

		return implode( '', $badges );
	}

	/**
	 * The verification verdict for one row, as a badge.
	 *
	 * `failed` is the one verdict that has to be unmissable, because it is the only one that says
	 * something was actively misrepresented: this row's caller named a crawler whose operator it
	 * demonstrably is not. The others are shades of "checked" and "no answer", and colouring them
	 * as loudly would bury the finding among them.
	 *
	 * The title attribute carries when the verdict was reached. A verdict is only as good as its
	 * age — reverse-DNS assignments and published ranges both change — so a judgement made ten
	 * days after the request is weaker evidence than one made in the same hour, and a reader
	 * comparing old rows needs to be able to see that gap.
	 *
	 * @param array $entry Log row.
	 * @return string Escaped markup.
	 */
	private static function verdict_badge( $entry ) {
		$verdict = isset( $entry['verified'] ) ? (string) $entry['verified'] : '';
		$label   = MMSAR_Agent_Log_Verify::label( $verdict );

		$styles = self::verdict_styles();
		$style  = isset( $styles[ $verdict ] ) ? $styles[ $verdict ] : 'background:transparent;color:#8c8f94;border:1px dashed #dcdcde;';

		$when  = isset( $entry['verified_at'] ) ? (string) $entry['verified_at'] : '';
		$stamp = $when ? strtotime( $when . ' UTC' ) : 0;
		$title = $stamp
			? sprintf(
				/* translators: %s: date and time the verdict was reached */
				__( 'Checked %s', 'make-my-site-agent-ready' ),
				wp_date( 'Y-m-d H:i', $stamp )
			)
			: __( 'Not checked yet', 'make-my-site-agent-ready' );

		return '<span title="' . esc_attr( $title ) . '" style="' . esc_attr( $style ) . 'display:inline-block;padding:1px 7px;border-radius:9px;font-size:11px;white-space:nowrap;">'
			. esc_html( $label ) . '</span>';
	}

	/**
	 * Badge colours per verdict, shared by the log's Identity column and the Summary's Who visited.
	 *
	 * @return array<string, string> Verdict => inline style.
	 */
	private static function verdict_styles() {
		return array(
			MMSAR_Agent_Log_Verify::VERIFIED     => 'background:#e6f4ea;color:#0a5c2e;border:1px solid #a8d5b8;',
			MMSAR_Agent_Log_Verify::FAILED       => 'background:#fce8e6;color:#8a1c11;border:1px solid #f0a9a2;font-weight:600;',
			MMSAR_Agent_Log_Verify::CLIENT       => 'background:#eef4fb;color:#1d4f7c;border:1px solid #b5cfe8;',
			MMSAR_Agent_Log_Verify::UNVERIFIABLE => 'background:#fff4e5;color:#7a4a00;border:1px solid #f0d0a0;',
			MMSAR_Agent_Log_Verify::NODNS        => 'background:#f0f0f1;color:#50575e;border:1px solid #dcdcde;',
			MMSAR_Agent_Log_Verify::UNCLAIMED    => 'background:transparent;color:#8c8f94;border:1px solid #dcdcde;',
		);
	}

	/**
	 * What each verdict means, one sentence each, for the tiles' hover text.
	 *
	 * @return array<string, string> Verdict (or `pending`) => sentence.
	 */
	private static function verdict_hints() {
		return array(
			MMSAR_Agent_Log_Verify::VERIFIED     => __( 'The address belongs to the operator the user-agent named.', 'make-my-site-agent-ready' ),
			MMSAR_Agent_Log_Verify::FAILED       => __( 'The user-agent was forged: the address does not belong to the operator it named. Never re-checked.', 'make-my-site-agent-ready' ),
			MMSAR_Agent_Log_Verify::CLIENT       => __( 'Software running on a person\'s own machine, such as Claude Code fetching as Claude-User. Real agent traffic that no published method can confirm; its address is stored at network level.', 'make-my-site-agent-ready' ),
			MMSAR_Agent_Log_Verify::UNVERIFIABLE => __( 'The operator publishes no way to check its crawler. This plugin had no way to check, which is not the same as the caller being suspicious.', 'make-my-site-agent-ready' ),
			MMSAR_Agent_Log_Verify::UNCLAIMED    => __( 'The request did not claim to be a crawler this plugin knows, so there was nothing to check.', 'make-my-site-agent-ready' ),
			MMSAR_Agent_Log_Verify::NODNS        => __( 'The address had no reverse DNS when it was checked. These retry themselves within a day.', 'make-my-site-agent-ready' ),
			'pending'                            => __( 'Requests whose crawler name has not been checked against its address yet. A check runs in the background every hour, and opening this screen or pressing Verify now checks more straight away. Until these are checked, Spoofed is a count so far.', 'make-my-site-agent-ready' ),
		);
	}

	/**
	 * One line on the hourly check (1.77.0): when it last finished and what it did, or why it isn't
	 * running. The backlog only drains if this runs, and on a host where WP-Cron doesn't fire the
	 * screen would otherwise look the same as one where it does.
	 *
	 * @return void
	 */
	private static function render_hourly_status() {
		$run   = MMSAR_Agent_Log_Verify::last_run();
		$warn  = false;
		$text  = '';
		$stale = '' !== $run['last_finished'] && time() - (int) strtotime( $run['last_finished'] . ' UTC' ) > 2 * HOUR_IN_SECONDS;
		if ( ! $run['scheduled'] ) {
			$warn = true;
			$text = __( 'The hourly check is not scheduled. Opening wp-admin schedules it; if this message stays, scheduled tasks are not running on this site.', 'make-my-site-agent-ready' );
		} elseif ( $run['died'] ) {
			$warn = true;
			/* translators: %s: how long ago, such as "3 hours" */
			$text = sprintf( __( 'The last hourly check started %s ago and never finished: the host stopped it part-way.', 'make-my-site-agent-ready' ), human_time_diff( (int) strtotime( $run['last_started'] . ' UTC' ) ) );
		} elseif ( '' === $run['last_finished'] ) {
			$text = __( 'The hourly check has not run yet.', 'make-my-site-agent-ready' );
		} else {
			$warn = $stale;
			$text = sprintf(
				/* translators: 1: how long ago, such as "20 mins", 2: seconds it took, 3: requests settled, 4: address lookups, 5: signatures checked */
				__( 'Hourly check last finished %1$s ago, in %2$s seconds: %3$s requests settled, %4$s address lookups, %5$s signatures checked.', 'make-my-site-agent-ready' ),
				human_time_diff( (int) strtotime( $run['last_finished'] . ' UTC' ) ),
				number_format_i18n( (float) $run['seconds'], 1 ),
				number_format_i18n( $run['rows'] ),
				number_format_i18n( $run['lookups'] ),
				number_format_i18n( $run['signatures_checked'] )
			);
			if ( $run['unreachable_directories'] ) {
				/* translators: %s: comma-separated list of operator addresses */
				$text .= ' ' . sprintf( __( 'Could not download signing keys from %s.', 'make-my-site-agent-ready' ), implode( ', ', $run['unreachable_directories'] ) );
			}
			if ( $stale ) {
				$text .= ' ' . __( 'That is more than two hours ago, so scheduled tasks may not be running on this site.', 'make-my-site-agent-ready' );
			}
		}
		echo '<p class="description" style="margin:.3rem 0 0;' . ( $warn ? 'color:#b32d2e;' : '' ) . '">' . esc_html( $text ) . '</p>';
	}

	/**
	 * The one sentence about spoofed requests, shared word for word by this screen and the widget.
	 *
	 * Until 1.77.0 the widget said an entry had "forged an AI crawler identity" and this screen
	 * that it "claimed an AI crawler it is not", while the backlog was "not identity-checked yet" on
	 * one and a bare "Pending" tile on the other, so the same two numbers read as four different
	 * facts. Neither said that a Spoofed count over a partly checked log is only a floor. Both now
	 * call this, so they cannot drift apart again, and while anything is unchecked the sentence says
	 * the count is so far.
	 *
	 * "Crawler", not "AI crawler": the count covers every operator with a method, Googlebot and
	 * Seznam included.
	 *
	 * Echoes inline HTML for the caller's paragraph.
	 *
	 * @param int $failed  Spoofed rows across the whole log.
	 * @param int $pending Rows not checked yet.
	 * @return void
	 */
	public static function render_identity_headline( $failed, $pending ) {
		$failed  = (int) $failed;
		$pending = (int) $pending;

		if ( $failed > 0 ) {
			printf(
				/* translators: %s: number of requests */
				esc_html( _n( '%s request used a crawler\'s name from an address that isn\'t the crawler\'s.', '%s requests used a crawler\'s name from an address that isn\'t the crawler\'s.', $failed, 'make-my-site-agent-ready' ) ),
				'<strong style="color:#b3261e;">' . esc_html( number_format_i18n( $failed ) ) . '</strong>'
			);
			if ( $pending > 0 ) {
				echo ' ';
				printf(
					/* translators: %s: number of requests not checked yet */
					esc_html( _n( 'That is so far: %s request is not checked yet, so it can still go up.', 'That is so far: %s requests are not checked yet, so it can still go up.', $pending, 'make-my-site-agent-ready' ) ),
					'<strong>' . esc_html( number_format_i18n( $pending ) ) . '</strong>'
				);
			}
			return;
		}

		if ( $pending > 0 ) {
			printf(
				/* translators: %s: number of requests not checked yet */
				esc_html( _n( 'No spoofed crawler names so far. %s request is not checked yet.', 'No spoofed crawler names so far. %s requests are not checked yet.', $pending, 'make-my-site-agent-ready' ) ),
				'<strong>' . esc_html( number_format_i18n( $pending ) ) . '</strong>'
			);
			return;
		}

		esc_html_e( 'No spoofed crawler names found. Every request has been checked.', 'make-my-site-agent-ready' );
	}

	/**
	 * The crawler-identity panel.
	 *
	 * A headline, a row of counts and the buttons, with the explanations folded away. Until 1.71.0
	 * the explanations were a bulleted list under the counts, one of which printed every crawler
	 * name that can never be confirmed; on a busy log that was a paragraph of raw user-agents
	 * pushing the table off the screen. Each count now explains itself on hover and is a link to
	 * the rows it counts, which is also where those names are.
	 *
	 * @param string $view    Current view, carried by the buttons and the tile links.
	 * @param array  $filters Current filter set, carried by the buttons.
	 * @param string $ip      Current address filter, carried by the buttons.
	 * @return void
	 */
	private static function render_verification_panel( $view, $filters, $ip ) {
		$summary = MMSAR_Agent_Log::get_verification_summary();
		$counts  = $summary['counts'];
		$pending = (int) $summary['pending'];
		$failed  = isset( $counts[ MMSAR_Agent_Log_Verify::FAILED ] ) ? (int) $counts[ MMSAR_Agent_Log_Verify::FAILED ] : 0;
		$hints   = self::verdict_hints();

		$accent = $failed > 0 ? '#d63638' : '#72aee6';
		echo '<div style="margin:1em 0;background:#fff;border:1px solid #c3c4c7;border-left:4px solid ' . esc_attr( $accent ) . ';">';

		echo '<div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.6rem;padding:.8rem 1.1rem .7rem;">';
		echo '<div>';
		echo '<h2 style="margin:0 0 .25rem;font-size:1rem;">' . esc_html__( 'Crawler identity', 'make-my-site-agent-ready' ) . '</h2>';
		echo '<p style="margin:0;">';
		self::render_identity_headline( $failed, $pending );
		echo '</p>';
		self::render_hourly_status();
		echo '</div>';

		$recheckable = MMSAR_Agent_Log::count_recheckable();
		if ( $pending > 0 || $recheckable > 0 ) {
			echo '<div>';
			if ( $pending > 0 ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:0 .4rem 0 0;">';
				echo '<input type="hidden" name="action" value="mmsar_verify_agent_log">';
				wp_nonce_field( 'mmsar_verify_agent_log', 'mmsar_nonce' );
				self::render_back_fields( $view, $filters, $ip );
				submit_button( __( 'Verify now', 'make-my-site-agent-ready' ), 'secondary', 'submit', false );
				echo '</form>';
			}
			if ( $recheckable > 0 ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;">';
				echo '<input type="hidden" name="action" value="mmsar_recheck_agent_log">';
				wp_nonce_field( 'mmsar_recheck_agent_log', 'mmsar_nonce' );
				self::render_back_fields( $view, $filters, $ip );
				submit_button(
					sprintf(
						/* translators: %s: number of entries that could be answered differently */
						__( 'Re-check %s', 'make-my-site-agent-ready' ),
						number_format_i18n( $recheckable )
					),
					'secondary',
					'submit',
					false
				);
				echo '</form>';
			}
			echo '</div>';
		}
		echo '</div>';

		// The counts as a row of tiles, each a link to the rows it counts. A link replaces the
		// identity filter and keeps the rest, so "Spoofed" from a filtered view stays filtered.
		$tiles = array();
		foreach ( MMSAR_Agent_Log_Verify::verdicts() as $verdict ) {
			$tiles[ $verdict ] = isset( $counts[ $verdict ] ) ? (int) $counts[ $verdict ] : 0;
		}
		if ( $pending > 0 ) {
			$tiles['pending'] = $pending;
		}
		echo '<div style="display:flex;flex-wrap:wrap;border-top:1px solid #f0f0f1;">';
		foreach ( $tiles as $verdict => $count ) {
			$key   = 'pending' === $verdict ? MMSAR_Agent_Log_Verify::PENDING : $verdict;
			$args  = array_merge( $filters, array( 'verdicts' => array( $verdict ) ) );
			$url   = add_query_arg( self::filter_args( $args, array( 'view' => $view ) ), admin_url( 'options-general.php' ) );
			$class = array( $verdict ) === $filters['verdicts'] ? 'mmsar-idtile is-active' : 'mmsar-idtile';
			printf(
				'<a href="%1$s" class="%2$s" title="%3$s">',
				esc_url( $url ),
				esc_attr( $class ),
				esc_attr( isset( $hints[ $verdict ] ) ? $hints[ $verdict ] : '' )
			);
			echo '<span style="display:block;font-size:1.25rem;font-weight:600;line-height:1.2;' . ( MMSAR_Agent_Log_Verify::FAILED === $verdict && $count > 0 ? 'color:#b3261e;' : '' ) . '">' . esc_html( number_format_i18n( $count ) ) . '</span>';
			echo '<span class="description" style="display:block;font-size:.78rem;">' . esc_html( MMSAR_Agent_Log_Verify::label( $key ) ) . '</span>';
			echo '</a>';
		}
		echo '</div>';

		// The longer explanations, folded away. Each one is a fact about the whole log rather
		// than about one verdict, so it has no tile to hang off.
		$notes = array();
		foreach ( $hints as $verdict => $hint ) {
			$key     = 'pending' === $verdict ? MMSAR_Agent_Log_Verify::PENDING : $verdict;
			$notes[] = MMSAR_Agent_Log_Verify::label( $key ) . ': ' . $hint;
		}

		// Rows written before 1.47.0 stored every Claude-User request under the bare name, so Claude
		// Code sessions from that period read as Spoofed and cannot be told apart now.
		$bare_claude_failed = MMSAR_Agent_Log::count_verdict_for_agent( 'Claude-User', MMSAR_Agent_Log_Verify::FAILED );
		if ( $bare_claude_failed > 0 ) {
			$notes[] = sprintf(
				/* translators: %s: number of entries */
				__( '%s Claude-User entries read Spoofed. Any logged before version 1.47.0 may be Claude Code running on someone\'s own machine: earlier versions could not tell the two apart, and the evidence was not stored.', 'make-my-site-agent-ready' ),
				number_format_i18n( $bare_claude_failed )
			);
		}

		$uncheckable = MMSAR_Agent_Log::get_uncheckable_agents();
		if ( $uncheckable ) {
			$notes[] = sprintf(
				/* translators: 1: number of entries, 2: number of distinct crawler names */
				__( '%1$s Unverifiable entries, from %2$s crawler names, can never be confirmed, because no operator publishes a way to check them. The Unverifiable count above opens them.', 'make-my-site-agent-ready' ),
				number_format_i18n( array_sum( $uncheckable ) ),
				number_format_i18n( count( $uncheckable ) )
			);
		}

		$captured = MMSAR_Agent_Log_Verify::ranges_captured();
		if ( $captured ) {
			$notes[] = sprintf(
				/* translators: %s: capture date of the bundled IP ranges */
				__( 'Anthropic, OpenAI, Perplexity and DuckDuckGo publish no reverse-DNS for their crawlers, so those are checked against published IP ranges bundled with the plugin (captured %s).', 'make-my-site-agent-ready' ),
				$captured
			);
		}

		$cloud_captured = MMSAR_Agent_Log_Signals::cloud_ranges_captured();
		if ( $cloud_captured ) {
			$notes[] = sprintf(
				/* translators: %s: capture date of the bundled cloud ranges */
				__( 'The Cloud network signal uses cloud-provider ranges bundled with the plugin (captured %s). A range added since reads as "not a cloud network", so an old date under-flags rather than accuses.', 'make-my-site-agent-ready' ),
				$cloud_captured
			);
		}

		echo '<details style="padding:.5rem 1.1rem .6rem;border-top:1px solid #f0f0f1;">';
		echo '<summary style="cursor:pointer;color:#2271b1;">' . esc_html__( 'How identity is checked', 'make-my-site-agent-ready' ) . '</summary>';
		echo '<ul style="margin:.5rem 0 .2rem;list-style:disc;padding-left:1.2rem;max-width:60rem;" class="description">';
		foreach ( $notes as $note ) {
			echo '<li style="margin:0 0 .25rem;">' . esc_html( $note ) . '</li>';
		}
		echo '</ul>';
		echo '</details>';

		echo '</div>';
	}

	/**
	 * The export form, empty of buttons: they sit in the filter bar and point here with `form=`.
	 *
	 * A form cannot sit inside another, and the filter bar is a GET form while export is a
	 * nonce-checked POST. So this one is printed beside it and its buttons are placed in the filter
	 * bar's footer, next to the filters they mirror (1.71.0).
	 *
	 * @param int   $total   Entries in the whole log.
	 * @param array $filters Current filter set, carried into the export so it can mirror the view.
	 * @return void
	 */
	private static function render_export_form( $total, $filters ) {
		if ( $total < 1 ) {
			return;
		}
		echo '<form id="mmsar-export-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:none;">';
		echo '<input type="hidden" name="action" value="mmsar_export_agent_log">';
		wp_nonce_field( 'mmsar_export_agent_log', 'mmsar_nonce' );
		// The active filters ride along so "this view" means what the screen is showing.
		self::render_hidden_filters( $filters );
		echo '</form>';
	}

	/**
	 * The export buttons, floated to the right of the filter bar's footer.
	 *
	 * @param array $filters Current filter set.
	 * @param int   $shown   Entries the current filter matches.
	 * @param int   $total   Entries in the whole log.
	 * @return void
	 */
	private static function render_export_buttons( $filters, $shown, $total ) {
		echo '<span style="float:right;" title="' . esc_attr__( 'CSV, timestamps in UTC. "Everything" includes browser page views even when the screen is hiding them.', 'make-my-site-agent-ready' ) . '">';
		if ( self::filters_active( $filters ) ) {
			printf(
				'<button type="submit" form="mmsar-export-form" name="mmsar_export_scope" value="view" class="button button-secondary">%s</button> ',
				esc_html(
					sprintf(
						/* translators: %s: number of entries in the current view */
						__( 'Export this view (%s)', 'make-my-site-agent-ready' ),
						number_format_i18n( $shown )
					)
				)
			);
		}
		printf(
			'<button type="submit" form="mmsar-export-form" name="mmsar_export_scope" value="all" class="button button-secondary">%s</button>',
			esc_html(
				sprintf(
					/* translators: %s: total number of entries */
					__( 'Export everything (%s)', 'make-my-site-agent-ready' ),
					number_format_i18n( $total )
				)
			)
		);
		echo '</span>';
	}

	/**
	 * The retention control, folded away at the bottom of the Logs tab.
	 *
	 * It is set once and rarely touched, so it no longer sits above the table (1.71.0). There is no
	 * button to empty the log (removed in 1.71.0). The retention limit is how entries are dropped,
	 * and uninstalling removes the table.
	 *
	 * @return void
	 */
	private static function render_log_settings() {
		$limit = MMSAR_Agent_Log::get_limit();

		echo '<details style="margin:2em 0 1em;padding:.6rem 1.1rem;background:#fff;border:1px solid #c3c4c7;">';
		echo '<summary style="cursor:pointer;font-weight:600;">' . esc_html__( 'Log settings', 'make-my-site-agent-ready' ) . '</summary>';
		echo '<form method="post" action="options.php" style="margin:.8em 0 .2em;">';
		settings_fields( 'mmsar_agent_log_group' );
		echo '<label for="mmsar-log-limit"><strong>' . esc_html__( 'Entries to keep', 'make-my-site-agent-ready' ) . '</strong></label> ';
		echo '<input type="number" min="0" step="1" id="mmsar-log-limit" name="' . esc_attr( MMSAR_Agent_Log::LIMIT_OPTION ) . '" value="' . esc_attr( (string) $limit ) . '" class="small-text"> ';
		submit_button( __( 'Save', 'make-my-site-agent-ready' ), 'secondary', 'submit', false );
		echo '<p class="description">';
		esc_html_e( '0 keeps everything, which is the default and the right setting if the log is being used to answer a question about agent behaviour over time. Set a number to have the oldest entries dropped once the log passes it; entries are trimmed periodically rather than on every request, so the count can sit slightly above the limit between trims.', 'make-my-site-agent-ready' );
		echo '</p>';
		echo '</form>';
		echo '</details>';
	}
}
