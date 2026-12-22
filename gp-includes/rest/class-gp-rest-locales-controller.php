<?php
/**
 * GlotPress REST API locales controller.
 *
 * @package GlotPress
 * @subpackage REST
 * @since 4.2.0
 */

/**
 * Handles the read-only locales, single locale and locale projects endpoints.
 *
 * Locales are not database rows: they come from the static `GP_Locales` registry. Ordering
 * therefore has to be decided here. The legacy locales page sorts by `english_name`, so the
 * REST API does the same and uses the slug as a tie breaker to keep the order total and
 * pagination stable.
 *
 * @since 4.2.0
 */
class GP_REST_Locales_Controller extends GP_REST_Controller {

	/**
	 * The counts the progress endpoint can order the collection by.
	 *
	 * @since 4.2.0
	 * @var array
	 */
	const PROGRESS_COLUMNS = array( 'percent', 'translated', 'untranslated', 'waiting', 'fuzzy', 'warnings' );

	/**
	 * The base path of the resource.
	 *
	 * @since 4.2.0
	 * @var string
	 */
	protected $rest_base = 'locales';

	/**
	 * Registers the routes.
	 *
	 * @since 4.2.0
	 */
	public function register_routes() {
		gp_rest_register_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'check_read_permission' ),
					'args'                => $this->get_collection_params(),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		gp_rest_register_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<slug>[A-Za-z0-9_-]+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'check_read_permission' ),
					'args'                => array(
						'slug' => array(
							'description' => __( 'Slug of the locale.', 'glotpress' ),
							'type'        => 'string',
							'required'    => true,
						),
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		gp_rest_register_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<slug>[A-Za-z0-9_-]+)/projects/progress',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_locale_projects_progress' ),
					'permission_callback' => array( $this, 'check_read_permission' ),
					'args'                => $this->get_locale_projects_progress_params(),
				),
				'schema' => array( $this, 'get_locale_projects_progress_schema' ),
			)
		);

		gp_rest_register_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<slug>[A-Za-z0-9_-]+)/projects',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_locale_projects' ),
					'permission_callback' => array( $this, 'check_read_permission' ),
					'args'                => $this->get_locale_projects_params(),
				),
				'schema' => array( $this, 'get_locale_projects_schema' ),
			)
		);
	}

	/**
	 * Retrieves the collection parameters.
	 *
	 * @since 4.2.0
	 *
	 * @return array Collection parameters.
	 */
	public function get_collection_params() {
		$params = parent::get_collection_params();

		$params['in_use'] = array(
			'description' => __( 'Limit the results to locales that have at least one translation set.', 'glotpress' ),
			'type'        => 'boolean',
			'default'     => false,
		);

		return $params;
	}

	/**
	 * Returns the locales.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function get_items( $request ) {
		$pagination = $this->get_pagination( $request );
		if ( is_wp_error( $pagination ) ) {
			return $pagination;
		}

		if ( $request->get_param( 'in_use' ) ) {
			$locales = array();

			foreach ( GP::$translation_set->existing_locales() as $locale_slug ) {
				$locale = GP_Locales::by_slug( $locale_slug );

				if ( $locale ) {
					$locales[] = $locale;
				}
			}
		} else {
			$locales = array_values( GP_Locales::locales() );
		}

		usort( $locales, array( $this, 'compare_locales' ) );

		$total = count( $locales );

		$data = array();
		foreach ( array_slice( $locales, $pagination['offset'], $pagination['per_page'] ) as $locale ) {
			$data[] = $this->prepare_response_for_collection(
				$this->prepare_item_for_response( $locale, $request )
			);
		}

		$response = rest_ensure_response( $data );

		return $this->add_pagination_headers( $response, $total, $pagination, $request );
	}

	/**
	 * Returns a single locale.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function get_item( $request ) {
		$locale = GP_Locales::by_slug( $request->get_param( 'slug' ) );

		if ( ! $locale ) {
			return $this->not_found_error(
				'locale',
				__( 'The requested locale could not be found.', 'glotpress' )
			);
		}

		return rest_ensure_response( $this->prepare_item_for_response( $locale, $request ) );
	}

	/**
	 * Retrieves the collection parameters of the locale projects endpoint.
	 *
	 * @since 4.2.0
	 *
	 * @return array Collection parameters.
	 */
	public function get_locale_projects_params() {
		$params = parent::get_collection_params();

		$params['slug'] = array(
			'description' => __( 'Slug of the locale.', 'glotpress' ),
			'type'        => 'string',
			'required'    => true,
		);

		$params['set'] = array(
			'description'       => __( 'Slug of the translation set to report for each project.', 'glotpress' ),
			'type'              => 'string',
			'default'           => 'default',
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		return $params;
	}

	/**
	 * Returns the nested route a pagination link points at.
	 *
	 * The locale projects collection lives under its locale, so the links must keep both the
	 * locale slug and the `/projects` suffix. The locale collection itself is flat: its
	 * links must not gain the suffix, so the request's own route decides which of the two
	 * collections is being paginated.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return string The route, relative to the namespace.
	 */
	protected function get_pagination_route( WP_REST_Request $request ) {
		$route = (string) $request->get_route();

		if ( preg_match( '/\/projects\/progress$/', $route ) ) {
			return $this->rest_base . '/' . rawurlencode( (string) $request->get_param( 'slug' ) ) . '/projects/progress';
		}

		if ( preg_match( '/\/projects$/', $route ) ) {
			return $this->rest_base . '/' . rawurlencode( (string) $request->get_param( 'slug' ) ) . '/projects';
		}

		return $this->rest_base;
	}

	/**
	 * Returns the active projects of a locale, with the counts of one of its translation sets.
	 *
	 * One row per active project that has a translation set in the locale with the requested
	 * slug. Every row carries that set's own counts; a parent project does not absorb the
	 * counts of its sub projects, so a client can build any grouping it needs.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function get_locale_projects( $request ) {
		$locale_slug = (string) $request->get_param( 'slug' );

		if ( ! GP_Locales::by_slug( $locale_slug ) ) {
			return $this->not_found_error(
				'locale',
				__( 'The requested locale could not be found.', 'glotpress' )
			);
		}

		$pagination = $this->get_pagination( $request );
		if ( is_wp_error( $pagination ) ) {
			return $pagination;
		}

		$set_slug = (string) $request->get_param( 'set' );
		if ( '' === $set_slug ) {
			$set_slug = 'default';
		}

		global $wpdb;

		$from  = "FROM {$wpdb->gp_translation_sets} AS ts INNER JOIN {$wpdb->gp_projects} AS p ON p.id = ts.project_id";
		$where = $wpdb->prepare( ' WHERE ts.locale = %s AND ts.slug = %s AND p.active = 1', $locale_slug, $set_slug );

		// With a `gp_projects` callback visibility is decided in PHP, so every matching row is
		// judged before paging; hidden projects then count as missing.
		$visible_sets = null;

		if ( has_filter( 'gp_projects' ) ) {
			$rows         = $wpdb->get_results( "SELECT ts.id, ts.project_id {$from} {$where} ORDER BY p.path ASC, ts.id ASC" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$visible      = array_flip( $this->visible_project_ids( wp_list_pluck( $rows, 'project_id' ), $request ) );
			$visible_sets = array();

			foreach ( $rows as $row ) {
				if ( isset( $visible[ (int) $row->project_id ] ) ) {
					$visible_sets[] = (int) $row->id;
				}
			}

			$total = count( $visible_sets );
		} else {
			$total = (int) $wpdb->get_var( "SELECT COUNT(*) {$from} {$where}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		}

		if ( 0 === $total ) {
			return $this->not_found_error(
				'translation_set',
				__( 'The requested locale does not have a translation set with this slug.', 'glotpress' )
			);
		}

		// The WHERE clause is already prepared and may hold a literal percent sign, so the
		// LIMIT and OFFSET are appended as integers instead of preparing the query again.
		$limit = ' LIMIT ' . absint( $pagination['per_page'] ) . ' OFFSET ' . absint( $pagination['offset'] );

		if ( null !== $visible_sets ) {
			$page_ids = array_slice( $visible_sets, $pagination['offset'], $pagination['per_page'] );
			$where   .= ' AND ts.id IN (' . ( $page_ids ? implode( ',', $page_ids ) : '0' ) . ')';
			$limit    = '';
		}

		$sets = GP::$translation_set->many( "SELECT ts.* {$from} {$where} ORDER BY p.path ASC, ts.id ASC" . $limit ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

		$this->prime_set_counts( $sets );

		$projects    = array();
		$project_ids = array_map( 'intval', array_unique( wp_list_pluck( $sets, 'project_id' ) ) );

		if ( $project_ids ) {
			$projects = GP::$project->many(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The list is built from %d placeholders only.
					'SELECT * FROM ' . $wpdb->gp_projects . ' WHERE id IN (' . implode( ',', array_fill( 0, count( $project_ids ), '%d' ) ) . ')',
					$project_ids
				)
			);
			$projects = array_column( $projects, null, 'id' );
		}

		$data = array();
		foreach ( $sets as $set ) {
			if ( ! isset( $projects[ (int) $set->project_id ] ) ) {
				continue;
			}

			$data[] = $this->prepare_response_for_collection(
				$this->prepare_locale_project_for_response( $set, $projects[ (int) $set->project_id ], $request )
			);
		}

		$response = rest_ensure_response( $data );

		return $this->add_pagination_headers( $response, $total, $pagination, $request );
	}

	/**
	 * Retrieves the arguments of the locale projects progress endpoint.
	 *
	 * @since 4.2.0
	 *
	 * @return array The arguments.
	 */
	public function get_locale_projects_progress_params() {
		$params = parent::get_collection_params();

		$params['slug'] = array(
			'description' => __( 'Slug of the locale.', 'glotpress' ),
			'type'        => 'string',
			'required'    => true,
		);

		$params['set'] = array(
			'description'       => __( 'Slug of the translation set whose counts are rolled up for each project.', 'glotpress' ),
			'type'              => 'string',
			'default'           => 'default',
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['project_id'] = array(
			'description'       => __( 'Limit the collection to the active children of this project, e.g. the plugins of one family. Without it every active top-level project with a set in the locale is listed.', 'glotpress' ),
			'type'              => 'integer',
			'minimum'           => 1,
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['order_by'] = array(
			'description'       => __( 'Sort the collection by one of the rolled-up counts, or by the percent translated.', 'glotpress' ),
			'type'              => 'string',
			'enum'              => self::PROGRESS_COLUMNS,
			'default'           => 'percent',
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['order'] = array(
			'description'       => __( 'Sort direction. `desc` lists the biggest values — the most untranslated, waiting or fuzzy strings — first.', 'glotpress' ),
			'type'              => 'string',
			'enum'              => array( 'asc', 'desc' ),
			'default'           => 'desc',
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['percent_min'] = array(
			'description'       => __( 'Leave out projects whose percent translated is below this value, inclusive.', 'glotpress' ),
			'type'              => 'integer',
			'minimum'           => 0,
			'maximum'           => 100,
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['percent_max'] = array(
			'description'       => __( 'Leave out projects whose percent translated is above this value, inclusive.', 'glotpress' ),
			'type'              => 'integer',
			'minimum'           => 0,
			'maximum'           => 100,
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		return $params;
	}

	/**
	 * Lists the projects of a locale with rolled-up progress, orderable by count.
	 *
	 * One row per project — the children of the scoped `project_id`, or the active
	 * top-level projects when no scope is sent — with the counts of its own translation
	 * set and those of its sub-projects added together, the way a locale page's project
	 * card reports a whole plugin. `order_by`/`order` rank the rows by any of the counts,
	 * and the percent band narrows the collection, so a completion scan can ask for
	 * `order_by=percent&order=desc&percent_min=50&percent_max=99` and page only the
	 * projects it wants, instead of walking every project of the locale.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function get_locale_projects_progress( $request ) {
		global $wpdb;

		$pagination = $this->get_pagination( $request );
		if ( is_wp_error( $pagination ) ) {
			return $pagination;
		}

		$locale_slug = (string) $request->get_param( 'slug' );

		if ( ! GP_Locales::by_slug( $locale_slug ) ) {
			return $this->not_found_error(
				'locale',
				__( 'The requested locale could not be found.', 'glotpress' )
			);
		}

		$set_slug = (string) $request->get_param( 'set' );

		$scope_id = $request->get_param( 'project_id' );
		$scope    = null === $scope_id ? null : $this->get_project_or_error( $scope_id );

		if ( is_wp_error( $scope ) ) {
			return $scope;
		}

		if ( $scope && ! $this->visible_project_ids( array( $scope->id ), $request ) ) {
			return $this->not_found_error( 'project', __( 'Invalid project ID.', 'glotpress' ) );
		}

		$percent_min = $request->get_param( 'percent_min' );
		$percent_max = $request->get_param( 'percent_max' );

		if ( null !== $percent_min && null !== $percent_max && (int) $percent_min > (int) $percent_max ) {
			return $this->invalid_param_error(
				__( 'percent_min cannot be greater than percent_max.', 'glotpress' )
			);
		}

		// A scoped request only needs sets in the active subtree below the scope.
		// Keep the global existence check below, since an empty subtree is not a missing locale set.
		$project_filter = '';
		if ( $scope ) {
			$descendants = array();
			$pending     = array( (int) $scope->id );
			$seen        = array( (int) $scope->id => true );

			while ( $pending ) {
				$parents = implode( ',', array_map( 'absint', $pending ) );
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Parent IDs are integers.
				$children = $wpdb->get_col( "SELECT id FROM {$wpdb->gp_projects} WHERE active = '1' AND parent_project_id IN ({$parents})" );
				$pending  = array();
				foreach ( $children as $child ) {
					$child = (int) $child;
					if ( ! isset( $seen[ $child ] ) ) {
						$seen[ $child ] = true;
						$descendants[]  = $child;
						$pending[]      = $child;
					}
				}
			}

			$project_filter = $descendants ? ' AND ts.project_id IN (' . implode( ',', $descendants ) . ')' : ' AND 1 = 0';
		}

		// Every set of the locale and set slug on an active project, like the locale page.
		$sets = GP::$translation_set->many(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The optional project filter contains only integer IDs.
				"SELECT ts.* FROM {$wpdb->gp_translation_sets} AS ts INNER JOIN {$wpdb->gp_projects} AS p ON p.id = ts.project_id WHERE ts.locale = %s AND ts.slug = %s AND p.active = '1' {$project_filter}",
				$locale_slug,
				$set_slug
			)
		);

		$sets = $this->visible_sets( $sets, $request );

		if ( ! $sets && $scope ) {
			$query = $wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT ts.project_id FROM {$wpdb->gp_translation_sets} AS ts INNER JOIN {$wpdb->gp_projects} AS p ON p.id = ts.project_id WHERE ts.locale = %s AND ts.slug = %s AND p.active = '1'",
				$locale_slug,
				$set_slug
			);

			// A hidden project's set does not make the locale set exist, so then all are judged.
			if ( ! has_filter( 'gp_projects' ) ) {
				$query .= ' LIMIT 1';
			}

			$exists = $wpdb->get_col( $query ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.
			if ( $this->visible_project_ids( $exists, $request ) ) {
				return $this->add_pagination_headers( rest_ensure_response( array() ), 0, $pagination, $request );
			}
		}

		if ( ! $sets ) {
			return $this->not_found_error(
				'translation_set',
				__( 'No translation set with this slug exists for this locale.', 'glotpress' )
			);
		}

		// Roll each set's counts into the row project it belongs to: the direct child of
		// the scope, or the top-level project. GP_Route_Locale::single() does the same
		// walk for the locale page's group totals; an inactive ancestor drops the set,
		// the way the locale page drops orphan projects.
		$projects = $this->load_progress_projects( $sets );
		$rows     = array();

		$this->prime_set_counts( $sets );

		foreach ( $sets as $set ) {
			$project = $this->progress_project( (int) $set->project_id, $projects );

			if ( ! $project ) {
				continue;
			}

			// A set on the scope project itself is not one of its children.
			if ( $scope && (int) $set->project_id === (int) $scope->id ) {
				continue;
			}

			$anchor = $project;
			$active = (bool) $project->active;
			$seen   = array( (int) $project->id => true );

			while ( true ) {
				$parent_id = (int) $anchor->parent_project_id;

				if ( $parent_id < 1 ) {
					break;
				}

				if ( $scope && $parent_id === (int) $scope->id ) {
					break;
				}

				// A parent cycle in the data has no top-level project; drop the set.
				if ( isset( $seen[ $parent_id ] ) ) {
					continue 2;
				}

				$seen[ $parent_id ] = true;

				$parent = $this->progress_project( $parent_id, $projects );

				if ( ! $parent ) {
					continue 2;
				}

				$active = $active && (bool) $parent->active;
				$anchor = $parent;
			}

			// Sets outside the scope, and sets under an inactive ancestor, never land.
			if ( $scope && (int) $anchor->parent_project_id !== (int) $scope->id ) {
				continue;
			}

			if ( ! $active ) {
				continue;
			}

			if ( ! isset( $rows[ (int) $anchor->id ] ) ) {
				$rows[ (int) $anchor->id ] = array(
					'project'                => $anchor,
					'current_count'          => 0,
					'waiting_count'          => 0,
					'fuzzy_count'            => 0,
					'warnings_count'         => 0,
					'changesrequested_count' => 0,
					'untranslated_count'     => 0,
					'all_count'              => 0,
				);
			}

			$row =& $rows[ (int) $anchor->id ];

			$row['current_count']          += (int) $set->current_count();
			$row['waiting_count']          += (int) $set->waiting_count();
			$row['fuzzy_count']            += (int) $set->fuzzy_count();
			$row['warnings_count']         += (int) $set->warnings_count();
			$row['changesrequested_count'] += (int) $set->changesrequested_count();
			$row['untranslated_count']     += (int) $set->untranslated_count();
			$row['all_count']              += (int) $set->all_count();

			unset( $row );
		}

		// The percent of the row, the same formula GP_Translation_Set::percent_translated()
		// uses: the share of the rolled-up originals that are current, floored.
		foreach ( $rows as &$row ) {
			$row['percent_translated'] = $row['all_count'] > 0 ? (int) floor( 100 * $row['current_count'] / $row['all_count'] ) : 0;
		}
		unset( $row );

		if ( null !== $percent_min || null !== $percent_max ) {
			$rows = array_filter(
				$rows,
				function ( $row ) use ( $percent_min, $percent_max ) {
					if ( null !== $percent_min && $row['percent_translated'] < (int) $percent_min ) {
						return false;
					}
					if ( null !== $percent_max && $row['percent_translated'] > (int) $percent_max ) {
						return false;
					}
					return true;
				}
			);
		}

		$columns = array(
			'percent'      => 'percent_translated',
			'translated'   => 'current_count',
			'untranslated' => 'untranslated_count',
			'waiting'      => 'waiting_count',
			'fuzzy'        => 'fuzzy_count',
			'warnings'     => 'warnings_count',
		);

		$sort_key = $columns[ (string) $request->get_param( 'order_by' ) ];
		$order    = 'asc' === (string) $request->get_param( 'order' ) ? 1 : -1;

		uasort(
			$rows,
			function ( $a, $b ) use ( $sort_key, $order ) {
				if ( $a[ $sort_key ] !== $b[ $sort_key ] ) {
					return ( $a[ $sort_key ] <=> $b[ $sort_key ] ) * $order;
				}

				return strcmp( (string) $a['project']->path, (string) $b['project']->path );
			}
		);

		$total = count( $rows );
		$items = array_slice( $rows, (int) $pagination['offset'], (int) $pagination['per_page'], true );

		$data = array();
		foreach ( $items as $row ) {
			$data[] = $this->prepare_response_for_collection(
				$this->prepare_progress_row_for_response( $row, $locale_slug, $set_slug, $request )
			);
		}

		$response = rest_ensure_response( $data );

		return $this->add_pagination_headers( $response, $total, $pagination, $request );
	}

	/**
	 * Drops the sets of projects the `gp_projects` filter hides.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Translation_Set[] $sets    The sets.
	 * @param WP_REST_Request      $request The request.
	 * @return GP_Translation_Set[] The sets of visible projects.
	 */
	protected function visible_sets( $sets, $request ) {
		if ( ! has_filter( 'gp_projects' ) ) {
			return $sets;
		}

		$visible = array_flip( $this->visible_project_ids( array_unique( wp_list_pluck( $sets, 'project_id' ) ), $request ) );

		return array_values(
			array_filter(
				$sets,
				static function ( $set ) use ( $visible ) {
					return isset( $visible[ (int) $set->project_id ] );
				}
			)
		);
	}

	/**
	 * Bulk-loads the projects of the sets and every ancestor the roll-up walks through.
	 *
	 * One query per level of the project tree instead of one per project. A parent cycle
	 * terminates because a project that was already looked up is never requested again.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Translation_Set[] $sets The sets of the progress request.
	 * @return array The projects by ID; IDs that do not exist are absent.
	 */
	protected function load_progress_projects( $sets ) {
		global $wpdb;

		$projects = array();
		$looked   = array();
		$pending  = array();

		foreach ( $sets as $set ) {
			$pending[ (int) $set->project_id ] = true;
		}

		while ( $pending ) {
			$ids            = array_keys( $pending );
			$pending        = array();
			$found_projects = array();

			foreach ( array_chunk( $ids, 500 ) as $chunk ) {
				$id_list = implode( ',', array_map( 'absint', $chunk ) );

				$found = GP::$project->many(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"SELECT * FROM {$wpdb->gp_projects} WHERE id IN ({$id_list})"
				);

				foreach ( $found as $project ) {
					$projects[ (int) $project->id ] = $project;
					$found_projects[]               = $project;
				}

				foreach ( $chunk as $id ) {
					$looked[ $id ] = true;
				}
			}

			foreach ( $found_projects as $project ) {
				$parent_id = (int) $project->parent_project_id;

				if ( $parent_id > 0 && ! isset( $looked[ $parent_id ] ) ) {
					$pending[ $parent_id ] = true;
				}
			}
		}

		return $projects;
	}

	/**
	 * Looks up a project in the bulk-loaded table of the progress roll-up.
	 *
	 * @since 4.2.0
	 *
	 * @param int   $project_id The project ID.
	 * @param array $projects   The projects by ID, from `load_progress_projects()`.
	 * @return GP_Project|false The project, or false when it does not exist.
	 */
	protected function progress_project( $project_id, $projects ) {
		$project_id = (int) $project_id;

		return isset( $projects[ $project_id ] ) ? $projects[ $project_id ] : false;
	}

	/**
	 * Prepares one progress row for the response.
	 *
	 * @since 4.2.0
	 *
	 * @param array           $row         The rolled-up counts and the row's project.
	 * @param string          $locale_slug The locale slug.
	 * @param string          $set_slug    The set slug the counts were rolled up for.
	 * @param WP_REST_Request $request     The request.
	 * @return WP_REST_Response The response.
	 */
	protected function prepare_progress_row_for_response( $row, $locale_slug, $set_slug, $request ) {
		$project = $row['project'];

		$data = array(
			'project'                => $this->prepare_project_summary( $project ),
			'locale'                 => (string) $locale_slug,
			'set'                    => (string) $set_slug,
			'current_count'          => (int) $row['current_count'],
			'untranslated_count'     => (int) $row['untranslated_count'],
			'waiting_count'          => (int) $row['waiting_count'],
			'fuzzy_count'            => (int) $row['fuzzy_count'],
			'warnings_count'         => (int) $row['warnings_count'],
			'changesrequested_count' => (int) $row['changesrequested_count'],
			'all_count'              => (int) $row['all_count'],
			'percent_translated'     => (int) $row['percent_translated'],
		);

		$data = $this->add_additional_fields_to_object( $data, $request, 'glotpress_locale_project_progress' );

		$response = rest_ensure_response( $data );

		$response->add_link(
			'up',
			rest_url( trailingslashit( $this->namespace ) . $this->rest_base . '/' . rawurlencode( (string) $locale_slug ) )
		);

		$response->add_link(
			'project',
			rest_url( trailingslashit( $this->namespace ) . 'projects/' . $data['project']['id'] )
		);

		return $response;
	}

	/**
	 * Prepares a locale project row for the response.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Translation_Set $set     The translation set.
	 * @param GP_Project         $project The project.
	 * @param WP_REST_Request    $request The request.
	 * @return WP_REST_Response The response.
	 */
	protected function prepare_locale_project_for_response( $set, $project, $request ) {
		$data = array(
			'project'       => $this->prepare_project_summary( $project ),
			'set'           => array(
				'id'     => (int) $set->id,
				'name'   => (string) $set->name,
				'slug'   => (string) $set->slug,
				'locale' => (string) $set->locale,
			),
			'waiting_count' => (int) $set->waiting_count(),
			'current_count' => (int) $set->current_count(),
			'fuzzy_count'   => (int) $set->fuzzy_count(),
			'all_count'     => (int) $set->all_count(),
		);

		$data = $this->add_additional_fields_to_object( $data, $request, 'glotpress_locale_project' );

		$response = rest_ensure_response( $data );

		$response->add_link(
			'up',
			rest_url( trailingslashit( $this->namespace ) . $this->rest_base . '/' . $data['set']['locale'] )
		);

		$response->add_link(
			'project',
			rest_url( trailingslashit( $this->namespace ) . 'projects/' . $data['project']['id'] )
		);

		$response->add_link(
			'translation-set',
			rest_url( trailingslashit( $this->namespace ) . 'translation-sets/' . $data['set']['id'] )
		);

		return $response;
	}

	/**
	 * Orders locales by English name, then by slug.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Locale $a First locale.
	 * @param GP_Locale $b Second locale.
	 * @return int Comparison result.
	 */
	public function compare_locales( $a, $b ) {
		$by_name = strcmp( (string) $a->english_name, (string) $b->english_name );

		if ( 0 !== $by_name ) {
			return $by_name;
		}

		return strcmp( (string) $a->slug, (string) $b->slug );
	}

	/**
	 * Prepares a locale for the response.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Locale       $item    The locale.
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response The response.
	 */
	public function prepare_item_for_response( $item, $request ) {
		$data = array(
			'slug'                             => (string) $item->slug,
			'english_name'                     => (string) $item->english_name,
			'native_name'                      => (string) $item->native_name,
			'text_direction'                   => (string) $item->text_direction,
			'lang_code_iso_639_1'              => $this->nullable_string( $item->lang_code_iso_639_1 ),
			'lang_code_iso_639_2'              => $this->nullable_string( $item->lang_code_iso_639_2 ),
			'lang_code_iso_639_3'              => $this->nullable_string( $item->lang_code_iso_639_3 ),
			'country_code'                     => $this->nullable_string( $item->country_code ),
			'wp_locale'                        => $this->nullable_string( $item->wp_locale ),
			'nplurals'                         => (int) $item->nplurals,
			'plural_expression'                => (string) $item->plural_expression,
			'google_code'                      => $this->nullable_string( $item->google_code ),
			'preferred_sans_serif_font_family' => $this->nullable_string( $item->preferred_sans_serif_font_family ),
			'facebook_locale'                  => $this->nullable_string( $item->facebook_locale ),
			'alphabet'                         => (string) $item->alphabet,
			'word_count_type'                  => (string) $item->word_count_type,
		);

		$data = $this->add_additional_fields_to_object( $data, $request, 'glotpress_locale' );

		$response = rest_ensure_response( $data );

		$response->add_link(
			'self',
			rest_url( trailingslashit( $this->namespace ) . $this->rest_base . '/' . $data['slug'] )
		);

		return $response;
	}

	/**
	 * Retrieves the locale schema.
	 *
	 * @since 4.2.0
	 *
	 * @return array The schema.
	 */
	public function get_item_schema() {
		if ( $this->schema ) {
			return $this->add_additional_fields_schema( $this->schema );
		}

		$nullable_string = array(
			'type'     => array( 'string', 'null' ),
			'context'  => array( 'view' ),
			'readonly' => true,
		);

		$this->schema = array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'glotpress_locale',
			'type'       => 'object',
			'properties' => array(
				'slug'                             => array(
					'description' => __( 'Slug of the locale.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'english_name'                     => array(
					'description' => __( 'English name of the locale.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'native_name'                      => array(
					'description' => __( 'Native name of the locale.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'text_direction'                   => array(
					'description' => __( 'Text direction of the locale, ltr or rtl.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'lang_code_iso_639_1'              => array(
					'description' => __( 'ISO 639-1 language code.', 'glotpress' ),
					'type'        => array( 'string', 'null' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'lang_code_iso_639_2'              => array(
					'description' => __( 'ISO 639-2 language code.', 'glotpress' ),
					'type'        => array( 'string', 'null' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'lang_code_iso_639_3'              => array(
					'description' => __( 'ISO 639-3 language code.', 'glotpress' ),
					'type'        => array( 'string', 'null' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'country_code'                     => array(
					'description' => __( 'ISO 3166 country code.', 'glotpress' ),
					'type'        => array( 'string', 'null' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'wp_locale'                        => array(
					'description' => __( 'WordPress locale code.', 'glotpress' ),
					'type'        => array( 'string', 'null' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'nplurals'                         => array(
					'description' => __( 'Number of plural forms.', 'glotpress' ),
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'plural_expression'                => array(
					'description' => __( 'Plural expression of the locale.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'google_code'                      => array(
					'description' => __( 'Google translate code.', 'glotpress' ),
					'type'        => array( 'string', 'null' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'preferred_sans_serif_font_family' => $nullable_string,
				'facebook_locale'                  => array(
					'description' => __( 'Facebook locale code.', 'glotpress' ),
					'type'        => array( 'string', 'null' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'alphabet'                         => array(
					'description' => __( 'Alphabet of the locale.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'word_count_type'                  => array(
					'description' => __( 'How the locale counts words.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
			),
		);

		return $this->add_additional_fields_schema( $this->schema );
	}

	/**
	 * Retrieves the schema of a locale project row.
	 *
	 * @since 4.2.0
	 *
	 * @return array The schema.
	 */
	public function get_locale_projects_schema() {
		$project = array(
			'type'       => 'object',
			'context'    => array( 'view' ),
			'readonly'   => true,
			'properties' => array(
				'id'                  => array(
					'description' => __( 'Unique identifier for the project.', 'glotpress' ),
					'type'        => 'integer',
				),
				'name'                => array(
					'description' => __( 'Name of the project.', 'glotpress' ),
					'type'        => 'string',
				),
				'slug'                => array(
					'description' => __( 'Slug of the project.', 'glotpress' ),
					'type'        => 'string',
				),
				'path'                => array(
					'description' => __( 'Path of the project.', 'glotpress' ),
					'type'        => 'string',
				),
				'description'         => array(
					'description' => __( 'Description of the project.', 'glotpress' ),
					'type'        => 'string',
				),
				'parent_project_id'   => array(
					'description' => __( 'ID of the parent project, or null for a top-level project.', 'glotpress' ),
					'type'        => array( 'integer', 'null' ),
				),
				'source_url_template' => array(
					'description' => __( 'URL template of the source code.', 'glotpress' ),
					'type'        => 'string',
				),
				'active'              => array(
					'description' => __( 'Whether the project is active.', 'glotpress' ),
					'type'        => 'boolean',
				),
			),
		);

		$set = array(
			'type'       => 'object',
			'context'    => array( 'view' ),
			'readonly'   => true,
			'properties' => array(
				'id'     => array(
					'description' => __( 'Unique identifier for the translation set.', 'glotpress' ),
					'type'        => 'integer',
				),
				'name'   => array(
					'description' => __( 'Name of the translation set.', 'glotpress' ),
					'type'        => 'string',
				),
				'slug'   => array(
					'description' => __( 'Slug of the translation set.', 'glotpress' ),
					'type'        => 'string',
				),
				'locale' => array(
					'description' => __( 'Slug of the locale of the translation set.', 'glotpress' ),
					'type'        => 'string',
				),
			),
		);

		$count = array(
			'context'  => array( 'view' ),
			'readonly' => true,
			'type'     => 'integer',
		);

		$schema = array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'glotpress_locale_project',
			'type'       => 'object',
			'properties' => array(
				'project'       => array(
					'description' => __( 'The project.', 'glotpress' ),
					'type'        => 'object',
					'context'     => array( 'view' ),
					'readonly'    => true,
					'properties'  => $project['properties'],
				),
				'set'           => array(
					'description' => __( 'The translation set the counts belong to.', 'glotpress' ),
					'type'        => 'object',
					'context'     => array( 'view' ),
					'readonly'    => true,
					'properties'  => $set['properties'],
				),
				'waiting_count' => array(
					'description' => __( 'Number of waiting translations in the set.', 'glotpress' ),
				) + $count,
				'current_count' => array(
					'description' => __( 'Number of current translations in the set.', 'glotpress' ),
				) + $count,
				'fuzzy_count'   => array(
					'description' => __( 'Number of fuzzy translations in the set.', 'glotpress' ),
				) + $count,
				'all_count'     => array(
					'description' => __( 'Number of originals in the project.', 'glotpress' ),
				) + $count,
			),
		);

		return $this->add_additional_fields_schema( $schema );
	}

	/**
	 * Retrieves the schema of a locale project progress row.
	 *
	 * @since 4.2.0
	 *
	 * @return array The schema.
	 */
	public function get_locale_projects_progress_schema() {
		// Both views embed the same project summary.
		$project = $this->get_locale_projects_schema()['properties']['project'];

		$count = array(
			'context'  => array( 'view' ),
			'readonly' => true,
			'type'     => 'integer',
		);

		$schema = array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'glotpress_locale_project_progress',
			'type'       => 'object',
			'properties' => array(
				'project'                => array(
					'description' => __( 'The project the rolled-up counts belong to.', 'glotpress' ),
					'type'        => 'object',
					'context'     => array( 'view' ),
					'readonly'    => true,
					'properties'  => $project['properties'],
				),
				'locale'                 => array(
					'description' => __( 'Slug of the locale the counts were rolled up for.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'set'                    => array(
					'description' => __( 'Slug of the translation set the counts were rolled up for.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'current_count'          => array(
					'description' => __( 'Number of current translations rolled up from the project and its sub-projects.', 'glotpress' ),
				) + $count,
				'untranslated_count'     => array(
					'description' => __( 'Number of untranslated strings rolled up from the project and its sub-projects.', 'glotpress' ),
				) + $count,
				'waiting_count'          => array(
					'description' => __( 'Number of waiting translations rolled up from the project and its sub-projects.', 'glotpress' ),
				) + $count,
				'fuzzy_count'            => array(
					'description' => __( 'Number of fuzzy translations rolled up from the project and its sub-projects.', 'glotpress' ),
				) + $count,
				'warnings_count'         => array(
					'description' => __( 'Number of translations with warnings rolled up from the project and its sub-projects.', 'glotpress' ),
				) + $count,
				'changesrequested_count' => array(
					'description' => __( 'Number of changesrequested translations rolled up from the project and its sub-projects.', 'glotpress' ),
				) + $count,
				'all_count'              => array(
					'description' => __( 'Number of originals rolled up from the project and its sub-projects.', 'glotpress' ),
				) + $count,
				'percent_translated'     => array(
					'description' => __( 'Percent of the rolled-up originals that are current, floored like GP_Translation_Set::percent_translated().', 'glotpress' ),
				) + $count,
			),
		);

		return $this->add_additional_fields_schema( $schema );
	}
}
