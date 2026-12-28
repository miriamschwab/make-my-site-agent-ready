<?php
/**
 * WordPress Abilities API integration for Make My Site Agent-Ready.
 * Requires WP 6.9+ (Abilities API). Does nothing on older versions.
 *
 * @package Make_My_Site_Agent_Ready
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wp_register_ability' ) ) {
	return;
}

add_action( 'wp_abilities_api_categories_init', 'mmsar_register_ability_category' );
/**
 * Mmsar register ability category.
 *
 * @return void
 */
function mmsar_register_ability_category() {
	// Guarded separately from the wp_register_ability() check at the top of this file: it is a
	// different function, and the category API landed alongside but not identically to it. The
	// callback is only reachable on WP 6.9+ in practice, but the guard makes that true by
	// construction rather than by the file-level return happening to have run first.
	if ( ! function_exists( 'wp_register_ability_category' ) ) {
		return;
	}

	wp_register_ability_category(
		'make-my-site-agent-ready',
		array(
			'label'       => __( 'Make My Site Agent-Ready', 'make-my-site-agent-ready' ),
			'description' => __( 'Inspect plugin settings, read the agent request log, and trigger content regeneration.', 'make-my-site-agent-ready' ),
		)
	);
}

add_action( 'wp_abilities_api_init', 'mmsar_register_abilities' );
/**
 * Register the plugin's abilities with the WordPress Abilities API.
 *
 * @return void
 */
function mmsar_register_abilities() {

	wp_register_ability(
		'make-my-site-agent-ready/get-settings',
		array(
			'label'               => __( 'Get Settings', 'make-my-site-agent-ready' ),
			'description'         => __( 'Retrieve plugin settings: which features are enabled, enabled post types, and content root selector.', 'make-my-site-agent-ready' ),
			'category'            => 'make-my-site-agent-ready',
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'features'           => array(
						'type'                 => 'object',
						'description'          => 'Which outputs this plugin is publishing. A feature set to false is switched off and its endpoint is not served.',
						'additionalProperties' => array( 'type' => 'boolean' ),
					),
					'enabled_post_types' => array(
						'type'        => 'array',
						'items'       => array( 'type' => 'string' ),
						'description' => 'Post types for which markdown files are generated.',
					),
					'root_selector'      => array(
						'type'        => 'string',
						'description' => 'CSS selector used to extract content. Empty string means full post content.',
					),
				),
			),
			'permission_callback' => fn() => current_user_can( 'manage_options' ),
			'execute_callback'    => function () {
				$features = array();
				foreach ( array_keys( mmsar_get_feature_keys() ) as $key ) {
					$features[ $key ] = mmsar_feature_enabled( $key );
				}
				return array(
					'features'           => $features,
					'enabled_post_types' => mmsar_get_enabled_post_types(),
					'root_selector'      => mmsar_get_root_selector(),
				);
			},
			'meta'                => array(
				'mcp'         => array( 'public' => true ),
				'annotations' => array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				),
			),
		)
	);

	// The meta watcher's counts (1.74.0). Read-only. Exists so a refresh that keeps firing for
	// nothing can be spotted from outside wp-admin, and the field named for the ignore list.
	wp_register_ability(
		'make-my-site-agent-ready/get-markdown-refresh-log',
		array(
			'label'               => __( 'Get Markdown Refresh Log', 'make-my-site-agent-ready' ),
			'description'         => __( 'How often custom field changes made this site check and rebuild its Markdown versions over the last 14 days, per day and per field. Each check either rebuilt the Markdown (rebuilt: the field changed it, and the cached llms.txt files were cleared), found nothing different (unchanged: the field does not affect the Markdown, a candidate for the ignore list), or followed a post save in the same request (after_save: expected). contexts says which kind of request wrote the field (admin, ajax, rest, cli, cron, xmlrpc); ordinary page views are not watched. findings lists fields over the daily thresholds.', 'make-my-site-agent-ready' ),
			'category'            => 'make-my-site-agent-ready',
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'enabled'    => array( 'type' => 'boolean' ),
					'ignored'    => array(
						'type'  => 'array',
						'items' => array( 'type' => 'string' ),
					),
					'thresholds' => array( 'type' => 'object' ),
					'days'       => array(
						'type'        => 'object',
						'description' => 'UTC date => checked, rebuilt, unchanged, after_save, flushes.',
					),
					'fields'     => array(
						'type'        => 'array',
						'items'       => array( 'type' => 'object' ),
						'description' => 'Per field: totals over the kept days, contexts, last_seen, last_post. A check queued by several fields counts against each.',
					),
					'findings'   => array(
						'type'  => 'array',
						'items' => array( 'type' => 'object' ),
					),
				),
			),
			'permission_callback' => fn() => current_user_can( 'manage_options' ),
			'execute_callback'    => function ( $input = null ) {
				unset( $input );
				return MMSAR_Meta_Watch::report();
			},
			'meta'                => array(
				'mcp'         => array( 'public' => true ),
				'annotations' => array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				),
			),
		)
	);

	// The Agent Log's Summary as data: the same findings, the same hourly cache. Read-only. Exists
	// so an agent asked "what is happening with AI on my site" answers from the plugin's own reading
	// of the log, thresholds and counting rules included, rather than re-deriving one from rows.
	wp_register_ability(
		'make-my-site-agent-ready/get-agent-insights',
		array(
			'label'               => __( 'Get Agent Insights', 'make-my-site-agent-ready' ),
			'description'         => __( 'What the last 30 days of AI agent traffic mean for this site, as findings grouped under three questions: read (is the site being read by AI crawlers, and in which format, and whether agents in a browser used its WebMCP tools), cited (which pages AI assistants fetch to answer people, and how many visitors they send), and broken (training crawlers reading despite the site\'s preferences, standards agents looked for and did not find). Each finding has a kind (todo: worth acting on; meaning: what the numbers say), a one-sentence text, supporting items, and usually an action. Only requests whose crawler identity checked out are counted, plus user-run clients such as Claude Code; forged identities never are. WebMCP tool calls come from a visitor\'s browser and claim no crawler, so they are counted as they are. Every count is a floor. Cached for an hour; pass fresh to recompute.', 'make-my-site-agent-ready' ),
			'category'            => 'make-my-site-agent-ready',
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => array(
					'fresh' => array(
						'type'        => 'boolean',
						'default'     => false,
						'description' => 'Recompute instead of reading the hourly cache.',
					),
				),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'days'      => array(
						'type'        => 'integer',
						'description' => 'Days the findings cover, ending now.',
					),
					'generated' => array(
						'type'        => 'integer',
						'description' => 'When the findings were computed, as a Unix timestamp.',
					),
					'questions' => array(
						'type'        => 'object',
						'description' => 'Findings keyed by question: read, cited, broken. An empty list means nothing reached the threshold for reporting.',
					),
					'info'      => array(
						'type'        => 'array',
						'description' => 'One-line facts with nothing to act on, such as how many requests forged a crawler identity.',
					),
				),
			),
			'permission_callback' => fn() => current_user_can( 'manage_options' ),
			'execute_callback'    => function ( $input = array() ) {
				$fresh = is_array( $input ) && ! empty( $input['fresh'] );
				return MMSAR_Agent_Insights::get( $fresh );
			},
			'meta'                => array(
				'mcp'         => array( 'public' => true ),
				'annotations' => array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				),
			),
		)
	);

	wp_register_ability(
		'make-my-site-agent-ready/list-endpoints',
		array(
			'label'               => __( 'List Endpoints', 'make-my-site-agent-ready' ),
			'description'         => __( 'List the endpoints published in this site\'s agent-facing documents (api-catalog, llms.txt, Agent Skills), showing which are managed on the settings page and which a plugin or theme registered in code, and where each one is actually appearing. Endpoints saved on the settings page but not published are listed too, with the reason in not_published.', 'make-my-site-agent-ready' ),
			'category'            => 'make-my-site-agent-ready',
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'endpoints' => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'id'            => array( 'type' => 'string' ),
								'title'         => array( 'type' => 'string' ),
								'href'          => array( 'type' => 'string' ),
								'description'   => array( 'type' => 'string' ),
								'type'          => array( 'type' => 'string' ),
								'rel'           => array( 'type' => 'string' ),
								'methods'       => array(
									'type'  => 'array',
									'items' => array( 'type' => 'string' ),
								),
								'auth'          => array( 'type' => 'string' ),
								'queries'       => array(
									'type'        => 'array',
									'items'       => array( 'type' => 'string' ),
									'description' => 'Example questions this endpoint answers, published only as representativeQueries in the AI catalog.',
								),
								'payment'       => array(
									'type'        => array( 'object', 'null' ),
									'description' => 'Null for a free endpoint. For a paid one (answers 402 Payment Required until paid), the payment described by the code that registered it: protocols, amount, currency, unit and details_url, each empty when not given. Only code can mark an endpoint as paid, never set-endpoint.',
									'properties'  => array(
										'protocols'   => array(
											'type'  => 'array',
											'items' => array( 'type' => 'string' ),
										),
										'amount'      => array( 'type' => 'string' ),
										'currency'    => array( 'type' => 'string' ),
										'unit'        => array( 'type' => 'string' ),
										'details_url' => array( 'type' => 'string' ),
									),
								),
								'managed_here'  => array(
									'type'        => 'boolean',
									'description' => 'True when it is stored in this plugin\'s settings and can be changed with set-endpoint. False when a plugin or theme registered it in code, in which case it can only be changed by editing that plugin or theme.',
								),
								'published_in'  => array(
									'type'        => 'array',
									'items'       => array( 'type' => 'string' ),
									'description' => 'Documents it is actually appearing in right now. Empty when every document it asked for is switched off.',
								),
								'not_published' => array(
									'type'        => 'string',
									'enum'        => array( 'no_documents', 'no_title', 'invalid_url' ),
									'description' => 'Only on endpoints saved on the settings page that are not published at all: no_documents (no document ticked), no_title, or invalid_url (not an absolute http(s) URL with a valid host). They can still be fixed with set-endpoint or removed with delete-endpoint.',
								),
							),
						),
					),
				),
			),
			'permission_callback' => fn() => current_user_can( 'manage_options' ),
			'execute_callback'    => function () {
				$stored_ids = wp_list_pluck( MMSAR_Registry::get_stored(), 'id' );
				$out        = array();
				foreach ( MMSAR_Registry::get_endpoints() as $endpoint ) {
					// Report where it is really appearing, not where it asked to appear: a document
					// whose feature is switched off publishes nothing regardless of the entry.
					$published = array();
					foreach ( $endpoint['surfaces'] as $surface ) {
						if ( mmsar_feature_enabled( $surface ) ) {
							$published[] = $surface;
						}
					}
					$out[] = array(
						'id'           => $endpoint['id'],
						'title'        => $endpoint['title'],
						'href'         => $endpoint['href'],
						'description'  => $endpoint['description'],
						'type'         => $endpoint['type'],
						'rel'          => $endpoint['rel'],
						'methods'      => $endpoint['methods'],
						'auth'         => $endpoint['auth'],
						'queries'      => $endpoint['queries'],
						'payment'      => $endpoint['payment'],
						'managed_here' => in_array( $endpoint['id'], $stored_ids, true ),
						'published_in' => $published,
					);
				}

				// Rows saved on the settings page that normalize() won't publish never reach
				// get_endpoints(), so without this an agent could neither see nor remove them.
				$listed = wp_list_pluck( $out, 'id' );
				foreach ( MMSAR_Registry::get_stored() as $row ) {
					if ( ! is_array( $row ) || ! isset( $row['id'] ) || in_array( $row['id'], $listed, true ) ) {
						continue;
					}
					$reason = MMSAR_Registry::unpublished_reason( $row );
					if ( '' !== $reason ) {
						$out[] = MMSAR_Registry::unpublished_listing( $row, $reason );
					}
				}
				return array( 'endpoints' => $out );
			},
			'meta'                => array(
				'mcp'         => array( 'public' => true ),
				'annotations' => array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				),
			),
		)
	);

	wp_register_ability(
		'make-my-site-agent-ready/set-endpoint',
		array(
			'label'               => __( 'Add or Update Endpoint', 'make-my-site-agent-ready' ),
			'description'         => __( 'Add an endpoint to this site\'s agent-facing documents, or update one already managed on the settings page. Passing an existing id updates that entry; omitting it creates a new one. Cannot change endpoints a plugin or theme registered in code.', 'make-my-site-agent-ready' ),
			'category'            => 'make-my-site-agent-ready',
			'input_schema'        => array(
				'type'       => 'object',
				// title and href are required to create but not to update: marking them required
				// here would reject "change just the description on this id", which is the most
				// natural way to use this. The callback enforces them on the create path instead.
				'properties' => array(
					'id'          => array(
						'type'        => 'string',
						'description' => 'Id of an existing entry to update. Omit to create a new one. When updating, send only the fields you want changed.',
					),
					'title'       => array(
						'type'        => 'string',
						'description' => 'Short human-readable name, e.g. "Contact form".',
					),
					'href'        => array(
						'type'        => 'string',
						'description' => 'Absolute http(s) URL of the endpoint. A path starting with / is taken as a path on this site.',
					),
					'description' => array(
						'type'        => 'string',
						'description' => 'One sentence on what it does and anything a caller must do first. This is what an agent reads to decide whether to use it.',
					),
					'type'        => array(
						'type'        => 'string',
						'description' => 'Media type the endpoint really returns, e.g. "application/json". Leave out if unsure — a wrong type is worse than none, and an unstated one is simply omitted.',
					),
					'rel'         => array(
						'type'        => 'string',
						'enum'        => MMSAR_Registry::RELATIONS,
						'description' => 'api-catalog link relation. Defaults to "item". Use "service-desc" when fetching the URL returns a description of the API itself.',
					),
					'methods'     => array(
						'type'        => 'array',
						'items'       => array( 'type' => 'string' ),
						'description' => 'HTTP methods it accepts, e.g. ["GET","POST"].',
					),
					'auth'        => array(
						'type'        => 'string',
						'description' => 'How to authenticate, e.g. "none".',
					),
					'surfaces'    => array(
						'type'        => 'array',
						'items'       => array(
							'type' => 'string',
							'enum' => MMSAR_Registry::SURFACES,
						),
						'description' => 'Which documents to appear in. Defaults to all three.',
					),
					'queries'     => array(
						'type'        => 'array',
						'items'       => array( 'type' => 'string' ),
						'maxItems'    => MMSAR_Registry::MAX_QUERIES,
						'description' => 'Two to five questions a person might ask that this endpoint answers, e.g. "send a message to the site owner". Published only as representativeQueries in /.well-known/ai-catalog.json, which agent search registries index. Sending this replaces the whole list.',
					),
				),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'success'      => array( 'type' => 'boolean' ),
					'id'           => array( 'type' => 'string' ),
					'created'      => array( 'type' => 'boolean' ),
					'published_in' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'string' ),
					),
					'message'      => array( 'type' => 'string' ),
				),
			),
			'permission_callback' => fn() => current_user_can( 'manage_options' ),
			'execute_callback'    => function ( $input ) {
				$rows = MMSAR_Registry::get_stored();
				$id   = isset( $input['id'] ) ? sanitize_key( $input['id'] ) : '';

				// Refuse to shadow a code-registered endpoint. Writing a stored row with the same id
				// would not change the code entry, it would sit alongside it and be silently dropped
				// as a duplicate — so fail loudly instead of reporting a success that did nothing.
				if ( '' !== $id ) {
					$stored_ids = wp_list_pluck( $rows, 'id' );
					foreach ( MMSAR_Registry::get_endpoints() as $existing ) {
						if ( $existing['id'] === $id && ! in_array( $id, $stored_ids, true ) ) {
							return new WP_Error(
								'mmsar_endpoint_not_editable',
								__( 'That endpoint was registered in code by a plugin or theme, so it cannot be changed here. Edit the plugin or theme that added it.', 'make-my-site-agent-ready' ),
								array( 'status' => 409 )
							);
						}
					}
				}

				$fields = array();
				foreach ( array( 'title', 'href', 'description', 'type', 'rel', 'methods', 'auth', 'surfaces', 'queries' ) as $key ) {
					if ( isset( $input[ $key ] ) ) {
						$fields[ $key ] = $input[ $key ];
					}
				}

				$created = true;
				if ( '' !== $id ) {
					foreach ( $rows as $index => $row ) {
						if ( isset( $row['id'] ) && $row['id'] === $id ) {
							// Merge, so a caller updating one field does not blank the others.
							$rows[ $index ] = array_merge( $row, $fields );
							$created        = false;
							break;
						}
					}
				}
				if ( $created ) {
					// An omitted `surfaces` means different things on the two routes into storage:
					// the settings form omits the key when every box is unticked (publish nowhere),
					// while a caller here simply did not express a preference. Fill in the documented
					// default explicitly, so the two callers cannot be confused for one another.
					if ( ! isset( $fields['surfaces'] ) ) {
						$fields['surfaces'] = MMSAR_Registry::SURFACES;
					}

					// Creating needs both; updating needs neither, since the stored row supplies them.
					if ( empty( $fields['title'] ) || empty( $fields['href'] ) ) {
						return new WP_Error(
							'mmsar_endpoint_incomplete',
							'' !== $id
								? __( 'No endpoint with that id is managed on the settings page. To create a new one, send a title and href (and omit the id).', 'make-my-site-agent-ready' )
								: __( 'A new endpoint needs both a title and an href.', 'make-my-site-agent-ready' ),
							array( 'status' => 400 )
						);
					}
					$fields['id'] = $id;
					$rows[]       = $fields;
				}

				// Same sanitizer the settings form uses, so both routes store identical shapes.
				$clean = MMSAR_Registry::sanitize_rows( $rows );
				update_option( MMSAR_Registry::OPTION, $clean );

				// Report the entry as saved, and separately whether it is fit to publish — a URL the
				// validator rejects is stored but never appears, and the caller must be told that.
				// A new row is appended last and sanitize_rows preserves order, so it is the tail;
				// an updated row is found by its id, which sanitize_rows keeps stable.
				$saved = null;
				if ( $created ) {
					$saved = $clean ? end( $clean ) : null;
				} else {
					foreach ( $clean as $row ) {
						if ( $row['id'] === $id ) {
							$saved = $row;
							break;
						}
					}
				}
				if ( ! $saved ) {
					return new WP_Error( 'mmsar_endpoint_not_saved', __( 'The endpoint could not be saved.', 'make-my-site-agent-ready' ), array( 'status' => 500 ) );
				}

				$published = array();
				$valid     = MMSAR_Registry::normalize( $saved );
				if ( $valid ) {
					foreach ( $valid['surfaces'] as $surface ) {
						if ( mmsar_feature_enabled( $surface ) ) {
							$published[] = $surface;
						}
					}
				}

				return array(
					'success'      => true,
					'id'           => $saved['id'],
					'created'      => $created,
					'published_in' => $published,
					'message'      => $published
						? sprintf(
							/* translators: %s: comma-separated list of document names */
							__( 'Saved. Now listed in: %s', 'make-my-site-agent-ready' ),
							implode( ', ', $published )
						)
						: __( 'Saved, but not being published: it needs a valid http(s) URL and at least one document that is switched on.', 'make-my-site-agent-ready' ),
				);
			},
			'meta'                => array(
				'mcp'         => array( 'public' => true ),
				'annotations' => array(
					'readonly'    => false,
					'destructive' => false,
					'idempotent'  => true,
				),
			),
		)
	);

	wp_register_ability(
		'make-my-site-agent-ready/delete-endpoint',
		array(
			'label'               => __( 'Delete Endpoint', 'make-my-site-agent-ready' ),
			'description'         => __( 'Remove an endpoint managed on the settings page, so it stops appearing in this site\'s agent-facing documents. Cannot remove endpoints a plugin or theme registered in code.', 'make-my-site-agent-ready' ),
			'category'            => 'make-my-site-agent-ready',
			'input_schema'        => array(
				'type'       => 'object',
				'required'   => array( 'id' ),
				'properties' => array(
					'id' => array(
						'type'        => 'string',
						'description' => 'Id of the endpoint to remove, as returned by list-endpoints.',
					),
				),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'success' => array( 'type' => 'boolean' ),
					'message' => array( 'type' => 'string' ),
				),
			),
			'permission_callback' => fn() => current_user_can( 'manage_options' ),
			'execute_callback'    => function ( $input ) {
				$id   = isset( $input['id'] ) ? sanitize_key( $input['id'] ) : '';
				$rows = MMSAR_Registry::get_stored();

				$remaining = array();
				$found     = false;
				foreach ( $rows as $row ) {
					if ( isset( $row['id'] ) && $row['id'] === $id ) {
						$found = true;
						continue;
					}
					$remaining[] = $row;
				}

				if ( ! $found ) {
					// Distinguish "no such endpoint" from "exists but is not yours to delete", so the
					// caller knows whether to fix the id or go and edit the plugin that owns it.
					foreach ( MMSAR_Registry::get_endpoints() as $existing ) {
						if ( $existing['id'] === $id ) {
							return new WP_Error(
								'mmsar_endpoint_not_editable',
								__( 'That endpoint was registered in code by a plugin or theme, so it cannot be removed here. Edit the plugin or theme that added it.', 'make-my-site-agent-ready' ),
								array( 'status' => 409 )
							);
						}
					}
					return new WP_Error(
						'mmsar_endpoint_not_found',
						__( 'No endpoint with that id is managed on the settings page.', 'make-my-site-agent-ready' ),
						array( 'status' => 404 )
					);
				}

				update_option( MMSAR_Registry::OPTION, $remaining );

				return array(
					'success' => true,
					'message' => __( 'Endpoint removed. It no longer appears in the agent-facing documents.', 'make-my-site-agent-ready' ),
				);
			},
			'meta'                => array(
				'mcp'          => array( 'public' => true ),
				'annotations'  => array(
					'readonly'    => false,
					'destructive' => true,
					'idempotent'  => true,
				),
				// Read by ms-wp-abilities 1.17.0+, whose confirmation gate asks the user in a
				// form before this runs. Inert on a site without it.
				'confirmation' => array(
					'message'      => 'mmsar_confirm_message_delete_endpoint',
					'irreversible' => false, // The question says so itself, only when there is something to remove.
				),
			),
		)
	);

	wp_register_ability(
		'make-my-site-agent-ready/regenerate-files',
		array(
			'label'               => __( 'Regenerate Markdown Files', 'make-my-site-agent-ready' ),
			'description'         => __( 'Regenerate cached markdown for all published posts across all enabled post types. On large sites this may take several seconds.', 'make-my-site-agent-ready' ),
			'category'            => 'make-my-site-agent-ready',
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'success' => array( 'type' => 'boolean' ),
					'message' => array( 'type' => 'string' ),
				),
			),
			'permission_callback' => fn() => current_user_can( 'manage_options' ),
			'execute_callback'    => function () {
				mmsar_bulk_generate();
				mmsar_flush_generated_documents();
				return array(
					'success' => true,
					'message' => __( 'Markdown files regenerated for all published content.', 'make-my-site-agent-ready' ),
				);
			},
			'meta'                => array(
				'mcp'         => array( 'public' => true ),
				'annotations' => array(
					'readonly'    => false,
					'destructive' => true,
					'idempotent'  => true,
				),
			),
		)
	);

	wp_register_ability(
		'make-my-site-agent-ready/get-agent-log',
		array(
			'label'               => __( 'Get Agent Log', 'make-my-site-agent-ready' ),
			'description'         => __( 'Read the agent request log: which agents fetched which of this site\'s agent-facing surfaces, when, and whether the crawler identity each one claimed is genuine. Returns aggregate counts by agent, by surface, by requested detail and by day over the whole log, plus a verification breakdown and one page of individual entries. All datetimes are UTC. Ask for summary_only when the shape of the traffic is the question, which is most of the time — the aggregates cover every entry, while entries only ever cover the page requested. Read the verification block before quoting any per-agent number: the agent column is self-declared, forging it is common, and an unverified count is a claim rather than a measurement.', 'make-my-site-agent-ready' ),
			'category'            => 'make-my-site-agent-ready',
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => array(
					'limit'            => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'maximum'     => 500,
						'default'     => 50,
						'description' => 'How many individual entries to return, newest first. Ignored when summary_only is true.',
					),
					'offset'           => array(
						'type'        => 'integer',
						'minimum'     => 0,
						'default'     => 0,
						'description' => 'Entries to skip before returning any, for paging back through the log.',
					),
					'summary_only'     => array(
						'type'        => 'boolean',
						'default'     => false,
						'description' => 'Return the aggregates and omit individual entries. The aggregates carry no IP addresses, so this is also the way to read the log without handling them.',
					),
					'surface'          => array(
						'type'        => 'string',
						'enum'        => array( '', 'docs', 'markdown', 'html', 'notfound', 'robots', 'feed', 'webmcp', 'mcp' ),
						'default'     => '',
						'description' => 'Restrict entries by what kind of surface was requested. "docs" is the agent-facing documents: llms.txt and its scoped variants, api-catalog, the MCP descriptors, Agent Skills and SKILL.md, openapi.json, auth.md, ai-catalog, schema-map, nlweb and ?mode=agent. "markdown" is the .md mirrors and content-negotiated Markdown. "html" is ordinary page views. "notfound" is the agent 404s. "robots" is robots.txt — a crawler reading the rules before it fetches, which is neither a document nor a page view; rows stored before 1.49.0 as an HTML page view of /robots.txt are counted here too. "feed" is RSS and Atom feeds of every kind, including 304 Not Modified polls, recorded since 1.49.0. "webmcp" is tool calls from an agent in a visitor\'s browser through WebMCP (since 1.58.0 its own category; before, counted under "docs"); they are listed even with client left empty, although a browser made them. "mcp" is calls to the MCP server from outside a browser: initialize, tools/list and each tools/call (since 1.59.0 its own category; before, counted under "docs"; mcp.json and the server card stay "docs"). Empty string is all of them. Combine with client="crawler" or a verified filter to ask the question this log exists for: did anything real read the agent-facing documents.',
					),
					'client'           => array(
						'type'        => 'string',
						'enum'        => array( '', 'crawler', 'browser', 'http', 'all' ),
						'default'     => '',
						'description' => 'Restrict entries by what kind of client made the request, judged from the shape of the request rather than its name. "crawler" named a recognised crawler, or announced itself as a bot. "browser" made a document navigation, which is a shape the Fetch API cannot ask for. "http" is a script, CLI or agent fetch tool, which is what an agent using a fetch tool looks like. Empty string is the default and returns everything except browsers, because this is an agent log and browser page views are recorded as a denominator rather than as agent traffic; pass "all" to include them. A browser signature identifies the software, not a person: an agent driving a headless Chrome is indistinguishable from a human reader here. The signal filter and the signals block carry what evidence there is about which browser rows are agents.',
					),
					'crawler_category' => array(
						'type'        => 'string',
						'enum'        => array( '', 'ai-training', 'ai-search', 'ai-assistant', 'search-engine', 'seo-tool', 'monitoring', 'scanner', 'other', 'unrecognised', 'ai' ),
						'default'     => '',
						'description' => 'Restrict entries by what kind of bot the entry names. "ai-training" collects content to train models; "ai-search" builds or queries an index for AI answers; "ai-assistant" fetches a page because a person asked an assistant right then; "search-engine", "seo-tool", "monitoring" and "scanner" are what they say; "other" is link-preview and similar named bots; "unrecognised" names no bot this plugin knows. "ai" is shorthand for all three AI categories — the way to separate AI traffic from search and SEO traffic. The category is a claim\'s category, not a proof: combine with verified="verified" before attributing traffic to an operator. Empty string means no filter. Applies to entries only.',
					),
					'signal'           => array(
						'type'        => 'string',
						'enum'        => array( '', 'signed', 'cloud', 'same_site', 'ans' ),
						'default'     => '',
						'description' => 'Restrict entries to one browser signal — evidence about browser-shaped traffic that client_type cannot see. "signed" carried a Web Bot Auth signature (a claim; each entry\'s signals.signature_check says whether it was checked, 1.77.0 on). "cloud" is a browser or HTTP-client request from a published cloud-provider range (named crawlers are not assessed). "same_site" followed a link on this site. "ans" carried an Agent Name Service proof (claimed, not verified; 1.76.0 on). When a signal is given and client is left empty, browsers are included, since browsers are what the signals pick out. Read the signals block for what each one can and cannot tell before relying on it. Applies to entries only.',
					),
					'verified'         => array(
						'type'        => 'string',
						'enum'        => array( '', 'verified', 'failed', 'client', 'unverifiable', 'unclaimed', 'nodns', 'pending' ),
						'default'     => '',
						'description' => 'Restrict the returned entries to one verification verdict. Empty string means no filter; use "pending" for entries not yet checked. Applies to entries only — the aggregates always cover the whole log. Asking for "failed" is the direct way to list the requests that forged a crawler identity.',
					),
					'path'             => array(
						'type'        => 'string',
						'default'     => '',
						'description' => 'One page: its path ("/about/") or its full address on this site. Adds a "page" block with the last 30 days of recorded visits to it, and restricts the entries to it. All the forms the log stores one page in count as that page: any query, with or without the trailing slash, .md, .jsonld, and MCP get_content calls for it. The other aggregates still cover the whole log. Entries follow the client filter, so browsers are left out unless you pass client="all", while the page block always counts them.',
					),
				),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'logging_enabled'     => array(
						'type'        => 'boolean',
						'description' => 'False when the agent log feature is switched off. Existing entries are still readable; nothing new is being recorded, so a quiet recent period may mean the log was off rather than that no agents called.',
					),
					'page_views_recorded' => array(
						'type'        => 'string',
						'enum'        => array( 'off', 'agents', 'all' ),
						'description' => 'How much ordinary HTML page-view traffic is recorded, which decides what a share of this log can legitimately be compared against. "off": only requests for agent-facing files appear, so no share is meaningful. "agents": page views are recorded for recognized crawlers only (every named bot, AI or not — see crawler_category) — a correct denominator for those, and a **badly skewed one for everybody else**, because an unrecognized client\'s agent-file requests are recorded while its page views are not, making anything unbranded look as though it reads nothing but agent-facing files. "all": every page view is recorded, including human traffic, so shares are comparable across every client. Check this before computing any percentage from these counts.',
					),
					'retention_limit'     => array(
						'type'        => 'integer',
						'description' => 'Entries kept before the oldest are dropped. 0 means everything is kept, so the first entry is the true beginning of the record.',
					),
					'total'               => array( 'type' => 'integer' ),
					'unique_agents'       => array( 'type' => 'integer' ),
					'unique_ips'          => array( 'type' => 'integer' ),
					'first_logged_at'     => array(
						'type'        => 'string',
						'description' => 'UTC datetime of the oldest entry, "Y-m-d H:i:s". Empty when the log is empty.',
					),
					'last_logged_at'      => array(
						'type'        => 'string',
						'description' => 'UTC datetime of the newest entry, "Y-m-d H:i:s". Empty when the log is empty.',
					),
					'throttle_seconds'    => array(
						'type'        => 'integer',
						'description' => 'The same agent, surface and IP is recorded at most once per this many seconds. Counts are therefore a lower bound on requests and should be read as reach, not volume.',
					),
					'surface_categories'  => array(
						'type'        => 'object',
						'description' => 'Request counts by what kind of surface was asked for, over the whole log and across every client. "docs" is the agent-facing documents, "markdown" the .md mirrors and negotiated Markdown, "html" ordinary page views, "notfound" the agent 404s, "robots" robots.txt, "feed" RSS and Atom feeds, and "webmcp" WebMCP tool calls from a browser (1.58.0) and "mcp" calls to the MCP server (1.59.0), both part of "docs" before, which is why docs reads lower from 1.59.0 for every date. Neither robots nor feed is an agent document or a page view, so both are kept out of that comparison: robots.txt rows stored before 1.49.0 as HTML page views are counted under "robots", not "html", so the html count is comparable across the whole log. Feeds are recorded only from 1.49.0. Reading docs and markdown against html is the headline this log exists to produce, but do it per client class rather than in aggregate: pass surface with client="crawler", or with a verified filter, since unbranded and forged traffic behave nothing like real crawlers.',
						'properties'  => array(
							'docs'     => array( 'type' => 'integer' ),
							'markdown' => array( 'type' => 'integer' ),
							'html'     => array( 'type' => 'integer' ),
							'notfound' => array( 'type' => 'integer' ),
							'robots'   => array( 'type' => 'integer' ),
							'feed'     => array( 'type' => 'integer' ),
							'webmcp'   => array( 'type' => 'integer' ),
							'mcp'      => array( 'type' => 'integer' ),
						),
					),
					'client_types'        => array(
						'type'        => 'object',
						'description' => 'Request counts by what kind of software made them, over the whole log. "crawler" named a recognised crawler or announced itself as a bot; "browser" made a document navigation, a shape only a real browser engine produces; "http" is a script, CLI or agent fetch tool; "unrecorded" predates the check and cannot be classified retroactively, because the headers were never stored. Rows recorded between 1.26.0 and 1.30.1 under-count "http": any agent using Node\'s built-in fetch was filed as "browser" until 1.31.4, and cannot be reclassified. **The browser count is a denominator, not agent traffic.** It exists so shares can be computed honestly, and those entries are excluded from the list unless client is "browser" or "all". A browser signature identifies software, not a person: an agent driving a headless Chrome sends exactly what a reader does.',
						'properties'  => array(
							'crawler'    => array( 'type' => 'integer' ),
							'browser'    => array( 'type' => 'integer' ),
							'http'       => array( 'type' => 'integer' ),
							'unrecorded' => array( 'type' => 'integer' ),
						),
					),
					'signals'             => array(
						'type'        => 'object',
						'description' => 'Three signals about browser-shaped traffic, which client_type alone cannot tell apart from people: an agent driving a real browser sends exactly what a reader sends. **They annotate rows; they move nothing out of the browser count**, so client_types is unchanged by them. None is a verdict. **What they cannot see:** an agent running inside the person\'s own browser (Claude for Chrome, Perplexity Comet and the like) sends no signature, uses the person\'s own home or mobile network, and follows links like a person. It is indistinguishable from a human reader here, and no signal below covers it. The cloud signal is also assessed on http rows (since 1.55.0), where it is attribution rather than a human-or-agent question: it tells a hosted script from one run on someone\'s own connection.',
						'properties'  => array(
							'cloud_ranges_captured' => array(
								'type'        => 'string',
								'description' => 'The date the bundled cloud-provider ranges were captured, "Y-m-d" — the oldest across providers. A range added after this date reads as "not a cloud network", so an old date under-counts cloud_network rather than inflating it.',
							),
							'by_client'             => array(
								'type'                 => 'object',
								'description'          => 'Signal counts per client type ("crawler", "browser", "http", "unrecorded"), over the whole log. Each carries requests; signed (Web Bot Auth signature present — a claim, since anything can copy the headers; human browsers never sign. From 1.77.0, when the site owner switches checks on, signatures from operators on the plugin\'s list are checked against the operator\'s published key: see signed_by\'s valid count and each entry\'s signals.signature_check); ans (an Agent Name Service proof was present, recorded from 1.76.0 — also a claim, never verified); same_site (followed a link on this site, judged from the Referer host; only yes/no is stored) and same_site_recorded (rows carrying that signal at all — it is recorded from 1.48.0, so compute shares over this, not over requests); cloud_network (the stored address is in a published AWS, Google Cloud, Azure, Oracle, DigitalOcean, Linode or Vultr range — a fact about the network, not the visitor: cloud-hosted browser agents arrive this way, and so do people on some VPNs and corporate security proxies; Cloudflare WARP, iCloud Private Relay and residential networks are not in the list) with by_cloud_provider; and cloud_partial (a stored network that only partly overlaps a narrower cloud range, so which side the request came from cannot be told). The cloud counts are assessed on browser and http rows (http since 1.55.0, where they tell a hosted script such as axios on AWS from one run on someone\'s own connection) and are zero on crawler and unrecorded rows. They are worked out from the stored address on every read, so they cover rows logged before this signal existed, and a refresh of the bundled ranges re-labels old rows too.',
								'additionalProperties' => array(
									'type'       => 'object',
									'properties' => array(
										'requests'      => array( 'type' => 'integer' ),
										'signed'        => array( 'type' => 'integer' ),
										'ans'           => array( 'type' => 'integer' ),
										'same_site'     => array( 'type' => 'integer' ),
										'same_site_recorded' => array( 'type' => 'integer' ),
										'cloud_network' => array( 'type' => 'integer' ),
										'cloud_partial' => array( 'type' => 'integer' ),
										'by_cloud_provider' => array(
											'type' => 'object',
											'additionalProperties' => array( 'type' => 'integer' ),
										),
									),
								),
							),
							'signed_by'             => array(
								'type'        => 'array',
								'description' => 'The operators signed requests claim to come from — the origin in their Signature-Agent header, such as https://chatgpt.com — busiest first. "(unnamed)" is a Web Bot Auth signature that named no usable operator. **The requests count is claims**: copying the headers is trivial. Only `valid` counts requests whose signature was checked against the operator\'s published key and held (1.77.0 on, when the site owner has switched checks on, and only for operators on the plugin\'s list). Attribute traffic to an operator on `valid`, never on `requests`.',
								'items'       => array(
									'type'       => 'object',
									'properties' => array(
										'signature_agent' => array( 'type' => 'string' ),
										'requests'        => array( 'type' => 'integer' ),
										'valid'           => array(
											'type'        => 'integer',
											'description' => 'Requests whose signature checked out against this operator\'s published key (1.77.0 on, with checks switched on).',
										),
										'invalid'         => array(
											'type'        => 'integer',
											'description' => 'Requests whose signature did not check out. Not an accusation; see signature_check.',
										),
										'pending'         => array(
											'type'        => 'integer',
											'description' => 'Requests waiting for the hourly check. A number that stays above zero across hours means the check is not reaching them; see background_check.',
										),
										'nonconforming'   => array(
											'type'        => 'integer',
											'description' => 'Requests whose signature was set aside unchecked because it is not in the form the Web Bot Auth draft requires; set_aside says which rule.',
										),
										'unchecked'       => array(
											'type'        => 'integer',
											'description' => 'Requests whose key could not be had, or that waited past two days.',
										),
										'set_aside'       => array(
											'type'        => 'object',
											'description' => 'Nonconforming requests by the rule they broke: unparsable-input, no-tag, label-mismatch-signature, label-mismatch-agent (the Signature-Agent header is neither labelled for this signature nor a single quoted address), no-dates, stale, alg, no-keyid, coverage, component, too-large; "unknown" when no reason was stored.',
											'additionalProperties' => array( 'type' => 'integer' ),
										),
										'first_seen'      => array( 'type' => 'string' ),
										'last_seen'       => array( 'type' => 'string' ),
									),
								),
							),
						),
					),
					'verification'        => array(
						'type'        => 'object',
						'description' => 'Whether the crawler identity each entry claimed is genuine, counted over the whole log. The agent column is a self-declared user-agent string and forging it is common rather than exotic: on the site this feature was built for, three separate addresses each rotated through five or more AI-crawler identities within seconds, and every 404 attributed to GPTBot came from an address OpenAI does not publish. Read this block before quoting any per-agent figure.',
						'properties'  => array(
							'verified'        => array(
								'type'        => 'integer',
								'description' => 'Entries that claimed a known crawler and proved it: either the address falls inside the range the operator publishes, or reverse DNS forward-confirms to a hostname under a domain that operator owns.',
							),
							'failed'          => array(
								'type'        => 'integer',
								'description' => 'Entries that claimed a known crawler and are not it. **This is the spoofing count.** The user-agent named an operator, and the address neither appears in that operator\'s published ranges nor reverse-resolves into its domain. Any per-agent number that includes these rows is inflated by them. **Claude-User entries recorded before 1.47.0 are the exception**: those versions could not tell Claude Code, which fetches from the user\'s own machine, from a forgery, so their "failed" count includes genuine user-run sessions and cannot be separated after the fact.',
							),
							'client'          => array(
								'type'        => 'integer',
								'description' => 'Entries from a user-run client of a crawler name — as of 1.47.0, Claude Code, which sends Claude-User with a claude-code/ token from the person\'s own machine rather than from Anthropic\'s published ranges. **Real agent traffic that no published method can confirm, by design**, so it is neither verified nor an accusation. The token is self-declared and can be forged like any user-agent. The address of these entries is stored at network precision, because it belongs to a person.',
							),
							'unverifiable'    => array(
								'type'        => 'integer',
								'description' => 'Entries that claimed a crawler whose operator publishes no verification method this release knows about. **Not an accusation of anything** — it records that the plugin cannot check, not that the caller lied. Do not read it as a softer "failed".',
							),
							'unclaimed'       => array(
								'type'        => 'integer',
								'description' => 'Entries whose user-agent names no known crawler, so there was no claim to check and no lookup was made. Most unbranded traffic lands here, including ordinary browsers and any client using a generic user-agent. It says nothing either way about who they were.',
							),
							'nodns'           => array(
								'type'        => 'integer',
								'description' => 'Entries where the resolver returned nothing usable, for a crawler verified by reverse DNS. Retryable, unlike the other verdicts — a later pass re-checks these rather than leaving them decided.',
							),
							'pending'         => array(
								'type'        => 'integer',
								'description' => 'Entries not yet checked. **Above zero means every count in this block is provisional and covers only the checked part of the log**, so a low "failed" figure may mean nothing was found or may mean nothing has been looked at. Since 1.77.0 most entries are settled as they are logged, when their crawler name alone decides the answer, and the rest are checked by an hourly background job, in small batches when an administrator opens the Agent Log screen or calls this ability, and in a large batch from the "Verify now" button on that screen. No DNS lookup ever runs while a page is being served to a visitor.',
							),
							'ranges_captured' => array(
								'type'        => 'string',
								'description' => 'The date the bundled published-IP-range data was captured, "Y-m-d". Anthropic, OpenAI and Perplexity publish no reverse-DNS records for their crawlers, so those operators are checked against the ranges they publish, shipped with the plugin rather than fetched. A genuine crawler arriving from a range added after this date reads as "failed" until the plugin is updated — so weigh a failed verdict against these three operators by how old this date is.',
							),
							'first_checked'   => array(
								'type'        => 'string',
								'description' => 'UTC datetime of the earliest verdict reached, "Y-m-d H:i:s".',
							),
							'last_checked'    => array(
								'type'        => 'string',
								'description' => 'UTC datetime of the most recent verdict reached, "Y-m-d H:i:s".',
							),
							'hourly_check'    => array(
								'type'        => 'object',
								'description' => 'The hourly background check (1.77.0): whether it is scheduled, when it next runs, and what its last run did, all UTC. "died" is true when the last run started more than ten minutes ago and never finished, which means the host cut it off. "unreachable_directories" lists operators whose Web Bot Auth key file could not be downloaded on that run. When pending stays above zero across hours and last_finished is old or empty, the check is not running on this host.',
								'properties'  => array(
									'scheduled'          => array( 'type' => 'boolean' ),
									'next_run'           => array( 'type' => 'string' ),
									'last_started'       => array( 'type' => 'string' ),
									'last_finished'      => array( 'type' => 'string' ),
									'seconds'            => array( 'type' => array( 'number', 'null' ) ),
									'lookups'            => array( 'type' => 'integer' ),
									'retries'            => array( 'type' => 'integer' ),
									'rows'               => array( 'type' => 'integer' ),
									'signatures_checked' => array( 'type' => 'integer' ),
									'signatures_valid'   => array( 'type' => 'integer' ),
									'unreachable_directories' => array(
										'type'  => 'array',
										'items' => array( 'type' => 'string' ),
									),
									'died'               => array( 'type' => 'boolean' ),
								),
							),
						),
					),
					'by_agent'            => array(
						'type'        => 'array',
						'description' => 'Busiest agents first. An agent is the matched crawler name where recognized, otherwise the raw user-agent string, truncated. Each row carries its own verdict counts, which is what makes a forged identity visible without cross-tabbing by hand: a row whose "failed" is close to its "requests" is a name being worn by something else, and its request total should not be attributed to the operator it names.',
						'items'       => array(
							'type'       => 'object',
							'properties' => array(
								'agent'            => array( 'type' => 'string' ),
								'crawler_category' => array(
									'type'        => 'string',
									'description' => 'What kind of bot this agent is — see by_crawler_category. Empty when it names no recognised crawler.',
								),
								'requests'         => array( 'type' => 'integer' ),
								'surfaces'         => array( 'type' => 'integer' ),
								'unique_ips'       => array( 'type' => 'integer' ),
								'verified'         => array( 'type' => 'integer' ),
								'failed'           => array( 'type' => 'integer' ),
								'client'           => array( 'type' => 'integer' ),
								'unverifiable'     => array( 'type' => 'integer' ),
								'unclaimed'        => array( 'type' => 'integer' ),
								'nodns'            => array( 'type' => 'integer' ),
								'pending'          => array( 'type' => 'integer' ),
								'first_seen'       => array( 'type' => 'string' ),
								'last_seen'        => array( 'type' => 'string' ),
							),
						),
					),
					'by_crawler_category' => array(
						'type'                 => 'object',
						'description'          => 'Traffic by what kind of bot each entry names, over the whole log: ai-training, ai-search, ai-assistant, search-engine, seo-tool, monitoring, scanner, other, and unrecognised (names no bot this plugin knows — browsers, scripts and unbranded tools). This is the breakdown that separates AI traffic from search and SEO traffic. A category comes from the name an entry claimed, so read "verified" and "failed" beside "requests": a category whose failed count is high is a name being worn by something else. Categories are assigned by what the operator documents that specific bot doing, not by the operator\'s business overall, and are derived on read, so entries logged before a bot was recognised are counted under its category too.',
						'additionalProperties' => array(
							'type'       => 'object',
							'properties' => array(
								'requests' => array( 'type' => 'integer' ),
								'agents'   => array( 'type' => 'integer' ),
								'verified' => array( 'type' => 'integer' ),
								'failed'   => array( 'type' => 'integer' ),
							),
						),
					),
					'by_surface'          => array(
						'type'        => 'array',
						'description' => 'Most-requested surfaces first, e.g. "llms.txt", "Markdown (.md URL)", "api-catalog", "robots.txt", "Feed". This is the surface as stored, which is never rewritten: robots.txt requests recorded before 1.49.0 appear here under "HTML page view (…)", although surface_categories counts them as "robots".',
						'items'       => array(
							'type'       => 'object',
							'properties' => array(
								'surface'    => array( 'type' => 'string' ),
								'requests'   => array( 'type' => 'integer' ),
								'agents'     => array( 'type' => 'integer' ),
								'first_seen' => array( 'type' => 'string' ),
								'last_seen'  => array( 'type' => 'string' ),
							),
						),
					),
					'by_detail'           => array(
						'type'        => 'array',
						'description' => 'What was asked for within a surface, busiest first, for the surfaces that record it. The 404 surfaces carry the path an agent asked for and did not find; "MCP JSON-RPC" carries the method called — "initialize", "tools/list", "tools/call: <tool name>"; as of 1.49.0 "Feed" carries the canonical path of the feed that was served ("/feed/", "/feed/atom/", "/category/ai/feed/", or "(search feed)" without the term); and as of 1.24.0 the Markdown surfaces carry the permalink path of the post that was served, so a crawler that swept the whole corpus and one that wanted a single article are no longer the same row. Both Markdown surfaces record the same value for the same post, so a `.md` fetch and a content-negotiated fetch of one article aggregate together rather than splitting. This is the breakdown that answers whether the MCP server is being used rather than merely discovered, which articles agents actually want in Markdown, and whether agents are guessing at URLs the site could support. Surfaces whose name is already the whole request are absent.',
						'items'       => array(
							'type'       => 'object',
							'properties' => array(
								'surface'    => array( 'type' => 'string' ),
								'detail'     => array( 'type' => 'string' ),
								'requests'   => array( 'type' => 'integer' ),
								'agents'     => array( 'type' => 'integer' ),
								'first_seen' => array( 'type' => 'string' ),
								'last_seen'  => array( 'type' => 'string' ),
							),
						),
					),
					'by_day'              => array(
						'type'        => 'array',
						'description' => 'Most recent UTC day first.',
						'items'       => array(
							'type'       => 'object',
							'properties' => array(
								'day'      => array( 'type' => 'string' ),
								'requests' => array( 'type' => 'integer' ),
								'agents'   => array( 'type' => 'integer' ),
							),
						),
					),
					'page'                => array(
						'type'        => 'object',
						'description' => 'Recorded visits to the page asked for with path, over the last 30 days in the site\'s timezone. Absent when path was not given. Counts are a floor, like every count here (see throttle_seconds).',
						'properties'  => array(
							'path'         => array( 'type' => 'string' ),
							'title'        => array(
								'type'        => 'string',
								'description' => 'Empty when the address is not a published post or page.',
							),
							'days'         => array( 'type' => 'integer' ),
							'first_visit'  => array(
								'type'        => 'string',
								'description' => 'UTC datetime of the first recorded visit by anything, over the whole log. Empty when there is none.',
							),
							'visits'       => array(
								'type'                 => 'object',
								'description'          => 'Visits by who made them. "people" is browsers, and is absent when page views from people are not recorded. "agents" named themselves as an AI crawler, search bot or assistant. "known" is every other recognised bot. "rest" is unnamed software and spoofed requests.',
								'additionalProperties' => array( 'type' => 'integer' ),
							),
							'spoofed'      => array(
								'type'        => 'integer',
								'description' => 'Visits that used a bot\'s name falsely. Counted under "rest" and left out of bots.',
							),
							'bots'         => array(
								'type'        => 'array',
								'description' => 'Every recognised bot that visited and which version it read: the HTML page, Markdown, JSON-LD, or the MCP server. AI assistants first, then AI search, AI training and the rest.',
								'items'       => array(
									'type'       => 'object',
									'properties' => array(
										'name'             => array( 'type' => 'string' ),
										'crawler_category' => array( 'type' => 'string' ),
										'identity'         => array(
											'type'        => 'string',
											'enum'        => array( 'verified', 'client', 'partly', 'uncheckable', 'unconfirmed' ),
											'description' => 'How far its visits were confirmed. "client" is a user-run tool such as Claude Code. "uncheckable" means the operator publishes no way to check.',
										),
										'visits'           => array( 'type' => 'integer' ),
										'html'             => array( 'type' => 'integer' ),
										'markdown'         => array( 'type' => 'integer' ),
										'jsonld'           => array( 'type' => 'integer' ),
										'mcp'              => array( 'type' => 'integer' ),
										'last_visit'       => array( 'type' => 'string' ),
									),
								),
							),
							'not_found'    => array(
								'type'                 => 'object',
								'description'          => 'Requests for a form of this address that found nothing, by the address asked for.',
								'additionalProperties' => array( 'type' => 'integer' ),
							),
							'ai_referrals' => array(
								'type'                 => 'object',
								'description'          => 'People AI assistants sent to this page, by assistant. A floor. Empty when AI referrals are not being counted.',
								'additionalProperties' => array( 'type' => 'integer' ),
							),
						),
					),
					'entries'             => array(
						'type'        => 'array',
						'description' => 'Individual entries, newest first. Omitted when summary_only is true.',
						'items'       => array(
							'type'       => 'object',
							'properties' => array(
								'logged_at'        => array( 'type' => 'string' ),
								'agent'            => array( 'type' => 'string' ),
								'crawler_category' => array(
									'type'        => 'string',
									'description' => 'What kind of bot the agent names — see by_crawler_category. Empty when it names no recognised crawler.',
								),
								'surface'          => array( 'type' => 'string' ),
								'detail'           => array(
									'type'        => 'string',
									'description' => 'What was asked for within the surface — a 404 path, an MCP method, the canonical path of a feed, or the permalink path of the post served on a Markdown surface. Empty string on surfaces where the surface name is the whole request.',
								),
								'arguments'        => array(
									'type'        => 'string',
									'description' => 'On an MCP tool call (1.56.0), what the caller asked the tool for, as space-separated key=value pairs: post_type, topic, url (the path of the post served, never the raw input), sections, and query (JSON-quoted, redacted, and only when the site owner has switched on query logging). Each value is stored only after it was checked against the site, so an empty string can mean no arguments or none that passed. Empty on every other surface and on entries recorded before 1.56.0.',
								),
								'ip'               => array( 'type' => 'string' ),
								'user_agent'       => array(
									'type'        => 'string',
									'description' => 'The full user-agent as sent, when the site owner keeps it (1.69.0): up to 512 characters, for six months, then empty. Empty when that setting is off or on rows stored before it. The agent field is what the verdict and category are derived from; this is the evidence for reading it.',
								),
								'client_type'      => array(
									'type'        => 'string',
									'enum'        => array( '', 'crawler', 'browser', 'http' ),
									'description' => 'What kind of software made the request. Empty on entries recorded before 1.26.0.',
								),
								'verified'         => array(
									'type'        => 'string',
									'enum'        => array( '', 'verified', 'failed', 'client', 'unverifiable', 'unclaimed', 'nodns' ),
									'description' => 'This entry\'s verification verdict. "failed" means the claimed crawler identity was forged. "client" means a user-run client of that name, such as Claude Code fetching as Claude-User from the person\'s own machine: it can never be checked against the operator\'s ranges and is not an accusation. "unverifiable" means this release has no way to check that operator and is not an accusation. "unclaimed" means no crawler was named. "nodns" means the resolver gave no answer and the entry will be retried. An empty string means it has not been checked yet, so it is not evidence of anything.',
								),
								'verified_at'      => array(
									// Nullable: an unchecked row stores NULL, and a plain 'string' type made the
									// whole call fail output validation whenever a page held a pending entry.
									'type'        => array( 'string', 'null' ),
									'description' => 'UTC datetime the verdict was reached, "Y-m-d H:i:s", or null when unchecked. Compare it against logged_at: reverse-DNS assignments and published ranges both change, so a verdict reached days after the request is weaker evidence than one reached in the same hour, and a "failed" verdict on an old entry is suggestive rather than proof.',
								),
								'attributed_to'    => array(
									'type'        => 'string',
									'description' => 'Who the forged identity most likely belonged to, or "" when nothing explains it. Only ever set on a "failed" entry: the `agent` column keeps what the request claimed to be, and this says what the evidence suggests it was, so a row reads as "GPTBot, spoofed by Ora". Derived per read from neighbouring rows rather than stored, and bounded to a 30-minute burst on the same network — a datacenter address is reassigned, so an attribution that outlived its evidence would start accusing whoever holds the address next. Two sources feed it: a configured scanner signature (a token the operator owns, such as its own domain in the user-agent or a probe path it invented), or correlation — the same network, in the same burst, also presenting a self-declared bot name that no operator publishes a check for. A **verified** crawler is never used as an attributor, so this can never claim one real operator forged another.',
								),
								'signals'          => array(
									'type'        => 'object',
									'description' => 'This entry\'s browser signals. None is a verdict; see the signals block for each one\'s limits.',
									'properties'  => array(
										'signature_agent'  => array(
											'type'        => 'string',
											'description' => 'The operator a Web Bot Auth signature on this request claims, as an origin such as "https://chatgpt.com"; "(unnamed)" when the signature named none; "" when the request was unsigned or predates 1.48.0. A claim; signature_check says whether it was checked.',
										),
										'signature_check'  => array(
											'type'        => 'string',
											'enum'        => array( '', 'pending', 'valid', 'invalid', 'nonconforming', 'unchecked' ),
											'description' => 'The Web Bot Auth check on this request (1.77.0). "valid": the signature checked out against the key the operator publishes, so the request came from that operator; when the user-agent names one of that operator\'s crawlers, the entry is verified on this alone. "invalid": it did not check out. **Not an accusation**: a proxy that rewrites a header or a drifting clock breaks genuine signatures, so the entry keeps the verdict its address gives it. "nonconforming": signed, but not in the form the Web Bot Auth draft requires (a missing date, the wrong label, the request not covered; see signature_reason), so not checked. Both the current Dictionary-form Signature-Agent and the earlier drafts\' bare-string form are checked. "unchecked": the key could not be had, or the check is unavailable on this server. "pending": waiting for the hourly check. "": not checked at all, because the request was unsigned, its signer is not on the plugin\'s list of operators, checks were switched off, or it predates 1.77.0. A valid signature is about identity only: it changes nothing a crawler may fetch.',
										),
										'signature_reason' => array(
											'type'        => 'string',
											'description' => 'On a nonconforming signature, the rule it broke (see signed_by\'s set_aside for the list); "" otherwise.',
										),
										'ans_name'         => array(
											'type'        => 'string',
											'description' => 'The Agent Name Service name this request claims, such as "ans://v1.0.0.agent.example.com", read from the certificate in an ANS DPoP proof; "(unnamed)" when the proof carried no readable name; "" when there was no ANS proof or the entry predates 1.76.0. Claimed, not verified.',
										),
										'cloud_network'    => array(
											'type'        => array( 'string', 'null' ),
											'description' => 'On browser and http rows: the cloud provider whose published range holds the stored address ("aws", "gcp", "azure", "oracle", "digitalocean", "linode", "vultr"), "partial" when the stored network only partly overlaps one, or "" for none. Null on crawler and unrecorded rows, where it is not assessed. A fact about the network, not the visitor.',
										),
										'same_site'        => array(
											'type'        => array( 'boolean', 'null' ),
											'description' => 'Whether the request followed a link on this site, judged from the Referer host. False covers both an off-site Referer and none at all. Null on entries recorded before 1.48.0.',
										),
									),
								),
							),
						),
					),
					'returned'            => array(
						'type'        => 'integer',
						'description' => 'How many entries this call returned.',
					),
					'limit'               => array( 'type' => 'integer' ),
					'offset'              => array( 'type' => 'integer' ),
					'verified'            => array(
						'type'        => 'string',
						'description' => 'The verification filter that was applied to entries, echoed back. Empty string means none was.',
					),
					'surface'             => array(
						'type'        => 'string',
						'description' => 'The surface-category filter that was applied to entries, echoed back.',
					),
				),
			),
			'permission_callback' => fn() => current_user_can( 'manage_options' ),
			'execute_callback'    => function ( $input = null ) {
				$input        = is_array( $input ) ? $input : array();
				$summary_only = ! empty( $input['summary_only'] );
				$limit        = isset( $input['limit'] ) ? absint( $input['limit'] ) : 50;
				$limit        = max( 1, min( 500, $limit ) );
				$offset       = isset( $input['offset'] ) ? absint( $input['offset'] ) : 0;
				$verified     = isset( $input['verified'] ) ? sanitize_key( $input['verified'] ) : '';
				$client       = isset( $input['client'] ) ? sanitize_key( $input['client'] ) : '';
				$category     = isset( $input['surface'] ) ? sanitize_key( $input['surface'] ) : '';
				$crawler      = isset( $input['crawler_category'] ) ? sanitize_key( $input['crawler_category'] ) : '';
				$signal       = isset( $input['signal'] ) ? sanitize_key( $input['signal'] ) : '';
				$crawlers     = 'ai' === $crawler
					? array( MMSAR_Agent_Log::CRAWLER_AI_TRAINING, MMSAR_Agent_Log::CRAWLER_AI_SEARCH, MMSAR_Agent_Log::CRAWLER_AI_ASSISTANT )
					: ( '' === $crawler ? array() : array( $crawler ) );
				$asked        = isset( $input['path'] ) ? trim( sanitize_text_field( (string) $input['path'] ) ) : '';
				$path         = '' === $asked ? '' : MMSAR_Agent_Pages::path_from_input( $asked );
				if ( '' !== $asked && '' === $path ) {
					return new WP_Error( 'mmsar_invalid_path', __( 'path must be a path starting with "/" or a full address on this site.', 'make-my-site-agent-ready' ) );
				}

				// Decide a few identities before reading, so a caller that keeps asking gradually
				// verifies the log rather than being told forever that everything is pending. Same
				// bounded batch the admin screen runs, and for the same reason it is here rather
				// than in record(): a DNS lookup must never sit in front of a response to a visitor.
				MMSAR_Agent_Log_Verify::run_batch();

				$summary      = MMSAR_Agent_Log::get_summary();
				$verification = MMSAR_Agent_Log::get_verification_summary();

				$result = array(
					'logging_enabled'     => MMSAR_Agent_Log::is_active(),
					'page_views_recorded' => MMSAR_Agent_Log::page_view_mode(),
					'retention_limit'     => MMSAR_Agent_Log::get_limit(),
					'throttle_seconds'    => MMSAR_Agent_Log::THROTTLE,
					'total'               => $summary['total'],
					'unique_agents'       => $summary['unique_agents'],
					'unique_ips'          => $summary['unique_ips'],
					'first_logged_at'     => $summary['first_logged_at'],
					'last_logged_at'      => $summary['last_logged_at'],
					'verification'        => array(
						'verified'        => (int) $verification['counts'][ MMSAR_Agent_Log_Verify::VERIFIED ],
						'failed'          => (int) $verification['counts'][ MMSAR_Agent_Log_Verify::FAILED ],
						'client'          => (int) $verification['counts'][ MMSAR_Agent_Log_Verify::CLIENT ],
						'unverifiable'    => (int) $verification['counts'][ MMSAR_Agent_Log_Verify::UNVERIFIABLE ],
						'unclaimed'       => (int) $verification['counts'][ MMSAR_Agent_Log_Verify::UNCLAIMED ],
						'nodns'           => (int) $verification['counts'][ MMSAR_Agent_Log_Verify::NODNS ],
						'pending'         => (int) $verification['pending'],
						'ranges_captured' => MMSAR_Agent_Log_Verify::ranges_captured(),
						'first_checked'   => $verification['verified_first'],
						'last_checked'    => $verification['verified_last'],
						'hourly_check'    => MMSAR_Agent_Log_Verify::last_run(),
					),
					'client_types'        => MMSAR_Agent_Log::get_client_type_counts(),
					'signals'             => array_merge(
						array( 'cloud_ranges_captured' => MMSAR_Agent_Log_Signals::cloud_ranges_captured() ),
						MMSAR_Agent_Log::get_signal_counts()
					),
					'surface_categories'  => MMSAR_Agent_Log::get_category_counts(),
					'by_crawler_category' => MMSAR_Agent_Log::get_crawler_category_counts(),
					'by_agent'            => $summary['by_agent'],
					'by_surface'          => $summary['by_surface'],
					'by_detail'           => $summary['by_detail'],
					'by_day'              => $summary['by_day'],
				);

				if ( '' !== $path ) {
					$result['page'] = MMSAR_Agent_Pages::report( $path );
				}

				if ( $summary_only ) {
					return $result;
				}

				$entries            = MMSAR_Agent_Log::get_entries(
					$limit,
					$offset,
					array(
						'verdicts'   => '' === $verified ? array() : array( $verified ),
						'clients'    => 'all' === $client ? array_merge( MMSAR_Agent_Log::client_types(), array( 'unrecorded' ) ) : ( '' === $client ? array() : array( $client ) ),
						'categories' => '' === $category ? array() : array( $category ),
						'crawlers'   => $crawlers,
						'signals'    => '' === $signal ? array() : array( $signal ),
						'path'       => $path,
					)
				);
				foreach ( $entries as $i => $entry ) {
					$entries[ $i ]['crawler_category'] = MMSAR_Agent_Log::crawler_category( isset( $entry['agent'] ) ? (string) $entry['agent'] : '' );
					$entries[ $i ]['user_agent']       = isset( $entry['ua_full'] ) ? (string) $entry['ua_full'] : '';
					unset( $entries[ $i ]['ua_full'] );
				}
				$entries = MMSAR_Agent_Log_Signals::annotate( MMSAR_Agent_Log_Attribution::annotate( $entries ) );
				// The raw columns are carried inside `signals`, in their reported shape; drop the
				// storage-shaped copies so an entry has one answer to each question.
				foreach ( $entries as $i => $entry ) {
					unset( $entries[ $i ]['signature_agent'], $entries[ $i ]['sig_check'], $entries[ $i ]['sig_note'], $entries[ $i ]['ans_name'], $entries[ $i ]['same_site'] );
				}
				$result['entries']  = $entries;
				$result['returned'] = count( $entries );
				$result['limit']    = $limit;
				$result['offset']   = $offset;
				$result['verified'] = $verified;
				$result['surface']  = $category;

				return $result;
			},
			'meta'                => array(
				'mcp'         => array( 'public' => true ),
				'annotations' => array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				),
			),
		)
	);
}

/**
 * Confirmation question for delete-endpoint, for ms-wp-abilities' gate.
 *
 * Names the endpoint and the documents it is listed in right now, which are
 * the same ones set-endpoint reports.
 *
 * @param array $input The ability's input, as validated.
 * @return string Plain-text question.
 */
function mmsar_confirm_message_delete_endpoint( $input ) {
	$id  = isset( $input['id'] ) ? sanitize_key( (string) $input['id'] ) : '';
	$row = null;
	foreach ( MMSAR_Registry::get_stored() as $stored ) {
		if ( isset( $stored['id'] ) && $stored['id'] === $id ) {
			$row = $stored;
			break;
		}
	}

	$in_code = false;
	if ( null === $row ) {
		foreach ( MMSAR_Registry::get_endpoints() as $existing ) {
			if ( $existing['id'] === $id ) {
				$in_code = true;
				break;
			}
		}
	}

	$documents = array();
	$valid     = $row ? MMSAR_Registry::normalize( $row ) : null;
	if ( $valid ) {
		$labels = MMSAR_Admin::get_surface_labels();
		foreach ( $valid['surfaces'] as $surface ) {
			if ( mmsar_feature_enabled( $surface ) ) {
				$documents[] = $labels[ $surface ] ?? $surface;
			}
		}
	}

	return MMSAR_Registry::removal_question( $id, $row, $in_code, $documents );
}
