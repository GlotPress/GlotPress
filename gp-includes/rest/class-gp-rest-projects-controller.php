<?php
/**
 * GlotPress REST API projects controller.
 *
 * @package GlotPress
 * @subpackage REST
 * @since 4.2.0
 */

/**
 * Handles the read-only projects endpoints.
 *
 * Unlike the legacy `/api/projects` route, the collection returns every project by default,
 * not only the top level ones. `parent_project_id=0` reproduces the legacy behaviour.
 *
 * @since 4.2.0
 */
class GP_REST_Projects_Controller extends GP_REST_Controller {

	/**
	 * The base path of the resource.
	 *
	 * @since 4.2.0
	 * @var string
	 */
	protected $rest_base = 'projects';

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
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this, 'check_create_permission' ),
					'args'                => $this->get_create_params(),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		gp_rest_register_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'check_read_permission' ),
					'args'                => array(
						'id' => array(
							'description' => __( 'Unique identifier for the project.', 'glotpress' ),
							'type'        => 'integer',
							'required'    => true,
						),
					),
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( $this, 'check_update_permission' ),
					'args'                => $this->get_update_params(),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => array( $this, 'check_delete_permission' ),
					'args'                => $this->get_delete_params(),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		gp_rest_register_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)/branch',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'branch_item' ),
					'permission_callback' => array( $this, 'check_branch_permission' ),
					'args'                => $this->get_branch_params(),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		gp_rest_register_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)/import-originals',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'import_originals' ),
					'permission_callback' => array( $this, 'check_import_permission' ),
					'args'                => $this->get_import_originals_params(),
				),
				'schema' => array( $this, 'get_import_originals_report_schema' ),
			)
		);

		gp_rest_register_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)/import-originals-file',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'import_originals_from_file' ),
					'permission_callback' => array( $this, 'check_import_permission' ),
					'args'                => $this->get_import_originals_file_params(),
				),
				'schema' => array( $this, 'get_import_originals_report_schema' ),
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

		$params['parent_project_id'] = array(
			'description'       => __( 'Limit results to the direct children of a project. Use 0 for the top level projects.', 'glotpress' ),
			'type'              => 'integer',
			'minimum'           => 0,
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['path'] = array(
			'description'       => __( 'Limit results to the project with this path.', 'glotpress' ),
			'type'              => 'string',
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['locale'] = array(
			'description'       => __( 'Limit results to projects that have a translation set in this locale.', 'glotpress' ),
			'type'              => 'string',
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['search'] = array(
			'description'       => __( 'Limit results to projects whose name or slug contains this string.', 'glotpress' ),
			'type'              => 'string',
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['active'] = array(
			'description'       => __( 'Limit results by whether the project is active.', 'glotpress' ),
			'type'              => 'boolean',
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		return $params;
	}

	/**
	 * Returns the projects.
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

		$locale = $request->get_param( 'locale' );
		if ( null !== $locale && ! GP_Locales::by_slug( $locale ) ) {
			return gp_rest_error(
				'glotpress_invalid_locale',
				__( 'The requested locale does not exist.', 'glotpress' )
			);

		}

		$where = $this->build_where( $request );

		global $wpdb;

		// The WHERE clause is already prepared and may hold a literal percent sign (LIKE), so
		// the LIMIT and OFFSET are appended as integers instead of preparing the query again.
		$limit = ' LIMIT ' . absint( $pagination['per_page'] ) . ' OFFSET ' . absint( $pagination['offset'] );

		if ( has_filter( 'gp_projects' ) ) {
			// Visibility is decided in PHP, so it is resolved before paging to keep the total right.
			$ids      = $this->visible_project_ids( $wpdb->get_col( "SELECT id FROM {$wpdb->gp_projects} WHERE 1=1 {$where} ORDER BY path ASC, id ASC" ), $request ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$total    = count( $ids );
			$page_ids = array_slice( $ids, $pagination['offset'], $pagination['per_page'] );
			$projects = array();

			if ( $page_ids ) {
				$id_list  = implode( ',', array_map( 'absint', $page_ids ) );
				$projects = GP::$project->many( "SELECT * FROM {$wpdb->gp_projects} WHERE id IN ({$id_list}) ORDER BY path ASC, id ASC" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			}
		} else {
			$total    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->gp_projects} WHERE 1=1 {$where}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			$projects = GP::$project->many( "SELECT * FROM {$wpdb->gp_projects} WHERE 1=1 {$where} ORDER BY path ASC, id ASC" . $limit ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		}

		$data = array();
		foreach ( $projects as $project ) {
			$data[] = $this->prepare_response_for_collection(
				$this->prepare_item_for_response( $project, $request )
			);
		}

		$response = rest_ensure_response( $data );

		return $this->add_pagination_headers( $response, $total, $pagination, $request );
	}

	/**
	 * Returns a single project.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function get_item( $request ) {
		$project = $this->get_project_or_error( (int) $request->get_param( 'id' ) );

		if ( is_wp_error( $project ) ) {
			return $project;
		}

		if ( ! $this->visible_project_ids( array( $project->id ), $request ) ) {
			return $this->not_found_error( 'project', __( 'Invalid project ID.', 'glotpress' ) );
		}

		return rest_ensure_response( $this->prepare_item_for_response( $project, $request ) );
	}

	/**
	 * Retrieves the arguments of the create endpoint.
	 *
	 * @since 4.2.0
	 *
	 * @return array The arguments.
	 */
	public function get_create_params() {
		$params = $this->get_content_params();

		// The defaults belong to the create endpoint only: a PATCH changes only the sent
		// keys, so an argument carrying a default would rewrite that field on every update.
		foreach ( array(
			'slug'                => '',
			'description'         => '',
			'parent_project_id'   => null,
			'source_url_template' => '',
			'active'              => true,
		) as $field => $default ) {
			$params[ $field ]['default'] = $default;
		}

		$params['name']['required'] = true;

		return $params;
	}

	/**
	 * Retrieves the editable project arguments, shared by the create and update endpoints.
	 *
	 * The arguments carry no defaults: the create endpoint adds them, and the update
	 * endpoint leaves an unsent argument null so the field is not touched.
	 *
	 * @since 4.2.0
	 *
	 * @return array The arguments.
	 */
	public function get_content_params() {
		return array(
			'name'                => array(
				'description'       => __( 'Name of the project.', 'glotpress' ),
				'type'              => 'string',
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'slug'                => array(
				'description'       => __( 'Slug of the project. Defaults to the sanitized name.', 'glotpress' ),
				'type'              => 'string',
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'description'         => array(
				'description'       => __( 'Description of the project.', 'glotpress' ),
				'type'              => 'string',
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'parent_project_id'   => array(
				'description'       => __( 'ID of the parent project, or null for a top-level project.', 'glotpress' ),
				'type'              => array( 'integer', 'null' ),
				'minimum'           => 1,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'source_url_template' => array(
				'description'       => __( 'URL template of the source code.', 'glotpress' ),
				'type'              => 'string',
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'active'              => array(
				'description'       => __( 'Whether the project is active.', 'glotpress' ),
				'type'              => 'boolean',
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
		);
	}

	/**
	 * Retrieves the arguments of the update endpoint.
	 *
	 * Only the sent keys change.
	 *
	 * @since 4.2.0
	 *
	 * @return array The arguments.
	 */
	public function get_update_params() {
		$params = array(
			'id' => array(
				'description' => __( 'Unique identifier for the project.', 'glotpress' ),
				'type'        => 'integer',
				'required'    => true,
			),
		);

		return $params + $this->get_content_params();
	}

	/**
	 * Retrieves the arguments of the delete endpoint.
	 *
	 * @since 4.2.0
	 *
	 * @return array The arguments.
	 */
	public function get_delete_params() {
		return array(
			'id'    => array(
				'description' => __( 'Unique identifier for the project.', 'glotpress' ),
				'type'        => 'integer',
				'required'    => true,
			),
			'force' => array(
				'description'       => __( 'Whether to delete the sub-projects, translation sets, translations, originals and glossaries under the project. Required when the project has any of those.', 'glotpress' ),
				'type'              => 'boolean',
				'default'           => false,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
		);
	}

	/**
	 * Checks whether the current user may create a project.
	 *
	 * The gate is the legacy one: the `write` right on the parent project. A top-level
	 * project has no parent, so creating one needs a global `write` or an `admin` right,
	 * which is what `user_can()` falls back to for a null object.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error True when permitted, an error otherwise.
	 */
	public function check_create_permission( $request ) {
		$auth = $this->check_authenticated();

		if ( is_wp_error( $auth ) ) {
			return $auth;
		}

		$parent_id = $request->get_param( 'parent_project_id' );

		// A non-numeric parent defers to the argument validation.
		if ( null !== $parent_id && ! is_numeric( $parent_id ) ) {
			return true;
		}

		if ( $parent_id ) {
			$parent = GP::$project->get( (int) $parent_id );

			if ( ! $parent ) {
				return $this->not_found_error(
					'project',
					__( 'Invalid project ID.', 'glotpress' )
				);
			}
		}

		return $this->check_permission( 'write', 'project', $parent_id ? (int) $parent_id : null );
	}

	/**
	 * Checks whether the current user may edit a project.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error True when permitted, an error otherwise.
	 */
	public function check_update_permission( $request ) {
		$auth = $this->check_authenticated();

		if ( is_wp_error( $auth ) ) {
			return $auth;
		}

		$project = $this->get_project_or_error( (int) $request->get_param( 'id' ) );

		if ( is_wp_error( $project ) ) {
			return $project;
		}

		return $this->check_permission( 'write', 'project', (int) $project->id );
	}

	/**
	 * Checks whether the current user may delete a project.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error True when permitted, an error otherwise.
	 */
	public function check_delete_permission( $request ) {
		$auth = $this->check_authenticated();

		if ( is_wp_error( $auth ) ) {
			return $auth;
		}

		$project = $this->get_project_or_error( (int) $request->get_param( 'id' ) );

		if ( is_wp_error( $project ) ) {
			return $project;
		}

		return $this->check_permission( 'delete', 'project', (int) $project->id );
	}

	/**
	 * Creates a project.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function create_item( $request ) {
		$project = new GP_Project( $this->project_args( $request ) );

		if ( ! $project->validate() ) {
			return gp_rest_error( 'glotpress_invalid_project', __( 'The project failed validation.', 'glotpress' ) );
		}

		$project = GP::$project->create_and_select( $project );

		if ( ! $project ) {
			return gp_rest_error(
				'glotpress_project_storage_failed',
				__( 'Error in creating project!', 'glotpress' )
			);

		}

		$response = rest_ensure_response( $this->prepare_item_for_response( $project, $request ) );
		$response->set_status( 201 );
		$response->header( 'Location', rest_url( trailingslashit( $this->namespace ) . $this->rest_base . '/' . $project->id ) );

		return $response;
	}

	/**
	 * Updates a project. Only the sent keys change.
	 *
	 * The move rules are the legacy edit flow's: a project cannot be moved under itself or
	 * one of its sub-projects, and moving needs the `write` right on the new parent.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function update_item( $request ) {
		$project = $this->get_project_or_error( (int) $request->get_param( 'id' ) );

		if ( is_wp_error( $project ) ) {
			return $project;
		}

		// One lock covers the whole project tree: two concurrent moves could otherwise each
		// pass the ancestry check and together create a parent cycle, and a save writes the
		// stored parent back even when the request changes another field.
		return $this->with_lock(
			'project-tree',
			function () use ( $request ) {
				return $this->apply_update( $request );
			},
			'glotpress_project_storage_failed'
		);
	}

	/**
	 * Checks and saves a project update, with the project read under the tree lock.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	protected function apply_update( $request ) {
		$project = $this->get_project_or_error( (int) $request->get_param( 'id' ) );

		if ( is_wp_error( $project ) ) {
			return $project;
		}

		$before        = clone $project;
		$params        = $request->get_params();
		$has_parent    = array_key_exists( 'parent_project_id', $params );
		$parent        = $has_parent ? $params['parent_project_id'] : null;
		$new_parent_id = null !== $parent ? (int) $parent : null;

		// Null and 0 both mean top level, so a client PATCHing back a top-level project's
		// `parent_project_id: null` is not a move.
		$parent_changed = $has_parent && (int) $new_parent_id !== (int) $project->parent_project_id;

		if ( $parent_changed ) {
			if ( $new_parent_id > 0 ) {
				$parent_project = GP::$project->get( $new_parent_id );

				if ( ! $parent_project ) {
					return $this->not_found_error(
						'project',
						__( 'Invalid project ID.', 'glotpress' )
					);
				}
			}

			if ( $project->is_self_or_ancestor_of( $new_parent_id ) ) {
				return gp_rest_error(
					'rest_invalid_param',
					__( 'A project cannot be moved under itself or one of its sub-projects.', 'glotpress' )
				);

			}

			if ( ! GP::$permission->current_user_can( 'write', 'project', $new_parent_id > 0 ? $new_parent_id : null ) ) {
				return $this->forbidden_error();
			}
		}

		foreach ( array_keys( $this->get_content_params() ) as $field ) {
			if ( 'parent_project_id' === $field ) {
				continue;
			}

			if ( null !== $request->get_param( $field ) ) {
				$project->$field = $request->get_param( $field );
			}
		}

		// An explicit null detaches the project from its parent; an omitted argument leaves
		// the stored parent untouched.
		if ( $has_parent ) {
			$project->parent_project_id = $new_parent_id;
		}

		$project->set_fields( $project->fields() );
		if ( ! $project->validate() ) {
			return gp_rest_error( 'glotpress_invalid_project', __( 'The project failed validation.', 'glotpress' ) );
		}

		// Save with no arguments runs GP_Project::after_save(), which recomputes the path.
		$saved = $project->save();

		if ( ! $saved || ! $this->is_stored( $before, $project ) ) {
			return gp_rest_error(
				'glotpress_project_storage_failed',
				__( 'Error in saving project!', 'glotpress' )
			);

		}

		$project->reload();

		return rest_ensure_response( $this->prepare_item_for_response( $project, $request ) );
	}

	/**
	 * Deletes a project.
	 *
	 * Without `force`, a project that has sub-projects, originals, or translation sets
	 * is refused, and the error names the counts. With
	 * `force`, the deletion cascades like the UI's delete button.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function delete_item( $request ) {
		$project = $this->get_project_or_error( (int) $request->get_param( 'id' ) );

		if ( is_wp_error( $project ) ) {
			return $project;
		}

		if ( ! $request->get_param( 'force' ) ) {
			$counts = $this->deletion_blockers( $project );

			if ( $counts['sub_projects'] || $counts['originals'] || $counts['translation_sets'] || $counts['translations'] ) {
				return gp_rest_error(
					'glotpress_project_has_children',
					__( 'The project has sub-projects, originals or translation sets. Send force=true to delete everything under it.', 'glotpress' ),
					array( 'counts' => $counts )
				);
			}
		}

		if ( ! $project->delete() ) {
			return gp_rest_error(
				'glotpress_project_storage_failed',
				__( 'Error in deleting project!', 'glotpress' )
			);

		}

		return new WP_REST_Response( null, 204 );
	}

	/**
	 * Counts what a project deletion would take with it.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Project $project The project.
	 * @return array The counts of sub-projects, originals, translation sets and translations.
	 */
	protected function deletion_blockers( $project ) {
		global $wpdb;

		$sub_projects = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->gp_projects} WHERE parent_project_id = %d", $project->id )
		);

		$originals = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->gp_originals} WHERE project_id = %d", $project->id )
		);

		$translation_sets = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->gp_translation_sets} WHERE project_id = %d", $project->id )
		);

		$translations = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*)
				FROM {$wpdb->gp_translations} AS t
				INNER JOIN {$wpdb->gp_translation_sets} AS ts ON ts.id = t.translation_set_id
				WHERE ts.project_id = %d",
				$project->id
			)
		);

		return compact( 'sub_projects', 'originals', 'translation_sets', 'translations' );
	}

	/**
	 * Builds the editable project fields from a request.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return array The fields.
	 */
	protected function project_args( $request ) {
		$args = array(
			'name' => (string) $request->get_param( 'name' ),
		);

		foreach ( $this->get_content_params() as $field => $definition ) {
			$args[ $field ] = $request->get_param( $field );
		}

		// The model derives the slug from the name and sanitizes it.
		if ( null === $args['slug'] ) {
			$args['slug'] = '';
		}

		return $args;
	}

	/**
	 * Retrieves the arguments of the branch endpoint.
	 *
	 * @since 4.2.0
	 *
	 * @return array The arguments.
	 */
	public function get_branch_params() {
		$params = array(
			'id'                  => array(
				'description' => __( 'Unique identifier for the project to branch from.', 'glotpress' ),
				'type'        => 'integer',
				'required'    => true,
			),
			'name'                => array(
				'description'       => __( 'Name of the new project.', 'glotpress' ),
				'type'              => 'string',
				'required'          => true,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'slug'                => array(
				'description'       => __( 'Slug of the new project. Defaults to the sanitized name.', 'glotpress' ),
				'type'              => 'string',
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'description'         => array(
				'description'       => __( 'Description of the new project. Defaults to the source project\'s.', 'glotpress' ),
				'type'              => 'string',
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'source_url_template' => array(
				'description'       => __( 'URL template of the source code. Defaults to the source project\'s.', 'glotpress' ),
				'type'              => 'string',
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'parent_project_id'   => array(
				'description'       => __( 'ID of the parent of the new project, or null for a top-level project.', 'glotpress' ),
				'type'              => array( 'integer', 'null' ),
				'minimum'           => 1,
				'default'           => null,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
		);

		return $params;
	}

	/**
	 * Checks whether the current user may branch a project.
	 *
	 * The gate is the legacy one: the `write` right on the project being branched, and on
	 * the parent the new project will live under.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error True when permitted, an error otherwise.
	 */
	public function check_branch_permission( $request ) {
		$auth = $this->check_authenticated();

		if ( is_wp_error( $auth ) ) {
			return $auth;
		}

		$project = $this->get_project_or_error( (int) $request->get_param( 'id' ) );

		if ( is_wp_error( $project ) ) {
			return $project;
		}

		$parent_id = $request->get_param( 'parent_project_id' );

		if ( null !== $parent_id && ! is_numeric( $parent_id ) ) {
			return true;
		}

		if ( $parent_id ) {
			$parent = GP::$project->get( (int) $parent_id );

			if ( ! $parent ) {
				return $this->not_found_error(
					'project',
					__( 'Invalid project ID.', 'glotpress' )
				);
			}
		}

		$source = $this->check_permission( 'write', 'project', (int) $project->id );

		if ( is_wp_error( $source ) ) {
			return $source;
		}

		return $this->check_permission( 'write', 'project', $parent_id ? (int) $parent_id : null );
	}

	/**
	 * Branches a project: creates a new project and copies the source's contents.
	 *
	 * The copy is the legacy branch flow's `duplicate_project_contents_from()`: originals,
	 * translation sets, translations and glossaries for the project, then the same for
	 * every sub-project, keeping the hierarchy. The new project inherits the source's
	 * description, source URL template and active state when the request does not send
	 * them, like the legacy form, which prefills those fields.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function branch_item( $request ) {
		$project = $this->get_project_or_error( (int) $request->get_param( 'id' ) );

		if ( is_wp_error( $project ) ) {
			return $project;
		}

		$data = array(
			'name'                => (string) $request->get_param( 'name' ),
			'slug'                => null !== $request->get_param( 'slug' ) ? (string) $request->get_param( 'slug' ) : '',
			'description'         => null !== $request->get_param( 'description' ) ? (string) $request->get_param( 'description' ) : (string) $project->description,
			'source_url_template' => null !== $request->get_param( 'source_url_template' ) ? (string) $request->get_param( 'source_url_template' ) : (string) $project->source_url_template,
			'parent_project_id'   => $request->get_param( 'parent_project_id' ),
			'active'              => (bool) $project->active,
		);

		$new_project = new GP_Project( $data );

		if ( ! $new_project->validate() ) {
			return gp_rest_error(
				'glotpress_invalid_project',
				__( 'The project failed validation.', 'glotpress' )
			);

		}

		// Counted before the copy exists, which may be placed inside the source's sub-tree.
		$source_ids = array( (int) $project->id );
		foreach ( $project->inclusive_sub_projects() as $sub_project ) {
			$source_ids[] = (int) $sub_project->id;
		}
		$source_counts = $this->content_counts( $source_ids );

		$created = GP::$project->create_and_select( $new_project );

		if ( ! $created ) {
			return gp_rest_error(
				'glotpress_project_storage_failed',
				__( 'Error in creating project!', 'glotpress' )
			);

		}

		if ( ! $this->copy_project_contents( $created, $project, $source_counts ) ) {
			return gp_rest_error(
				'glotpress_project_storage_failed',
				__( 'The project was created, but its contents could not be copied completely.', 'glotpress' ),
				array( 'project_id' => (int) $created->id )
			);
		}

		$response = rest_ensure_response( $this->prepare_item_for_response( $created, $request ) );
		$response->set_status( 201 );
		$response->header( 'Location', rest_url( trailingslashit( $this->namespace ) . $this->rest_base . '/' . $created->id ) );

		return $response;
	}

	/**
	 * Copies the contents of a project into a branch and checks that they arrived.
	 *
	 * The model's copy returns nothing. A failure shows as an error it collected on the new
	 * project, as an error thrown when a sub-project could not be created, or as fewer rows
	 * in the copy than in the source.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Project $created       The new project.
	 * @param GP_Project $source        The source project.
	 * @param array      $source_counts The source's counts, from `content_counts()`.
	 * @return bool Whether no failure was detected.
	 */
	protected function copy_project_contents( $created, $source, $source_counts ) {
		global $wpdb;

		try {
			$created->duplicate_project_contents_from( $source );
		} catch ( Throwable $e ) {
			return false;
		}

		if ( $created->errors ) {
			return false;
		}

		$copy_ids = array( (int) $created->id );
		$parents  = $copy_ids;

		while ( $parents ) {
			$id_list = implode( ',', array_map( 'absint', $parents ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The list holds integers only.
			$children = array_map( 'intval', $wpdb->get_col( "SELECT id FROM {$wpdb->gp_projects} WHERE parent_project_id IN ({$id_list})" ) );
			$parents  = array_diff( $children, $copy_ids );
			$copy_ids = array_merge( $copy_ids, $parents );
		}

		foreach ( $this->content_counts( $copy_ids ) as $name => $count ) {
			if ( $count < $source_counts[ $name ] ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Counts what a branch copies from a list of projects.
	 *
	 * Only what the copy carries over is counted: translations of the project's own
	 * originals, and one glossary, with its entries, for each set.
	 *
	 * @since 4.2.0
	 *
	 * @param int[] $project_ids The project IDs.
	 * @return array The counts, by name.
	 */
	protected function content_counts( $project_ids ) {
		global $wpdb;

		$id_list  = implode( ',', array_map( 'absint', $project_ids ) );
		$glossary = "SELECT MIN(g.id) AS id FROM {$wpdb->gp_glossaries} AS g INNER JOIN {$wpdb->gp_translation_sets} AS ts ON ts.id = g.translation_set_id WHERE ts.project_id IN ({$id_list}) GROUP BY g.translation_set_id";
		$queries  = array(
			'projects'         => "SELECT COUNT(*) FROM {$wpdb->gp_projects} WHERE id IN ({$id_list})",
			'originals'        => "SELECT COUNT(*) FROM {$wpdb->gp_originals} WHERE project_id IN ({$id_list})",
			'translation_sets' => "SELECT COUNT(*) FROM {$wpdb->gp_translation_sets} WHERE project_id IN ({$id_list})",
			'translations'     => "SELECT COUNT(*) FROM {$wpdb->gp_translations} AS t INNER JOIN {$wpdb->gp_translation_sets} AS ts ON ts.id = t.translation_set_id INNER JOIN {$wpdb->gp_originals} AS o ON o.id = t.original_id AND o.project_id = ts.project_id WHERE ts.project_id IN ({$id_list})",
			'glossaries'       => "SELECT COUNT(*) FROM ( {$glossary} ) AS first_glossaries",
			'glossary_entries' => "SELECT COUNT(*) FROM {$wpdb->gp_glossary_entries} AS e INNER JOIN ( {$glossary} ) AS first_glossaries ON first_glossaries.id = e.glossary_id",
		);

		$counts = array();
		foreach ( $queries as $name => $query ) {
			$counts[ $name ] = (int) $wpdb->get_var( $query ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Built from table names and integers only.
		}

		return $counts;
	}

	/**
	 * Retrieves the arguments of the JSON originals import endpoint.
	 *
	 * @since 4.2.0
	 *
	 * @return array The arguments.
	 */
	public function get_import_originals_params() {
		return array(
			'id'      => array(
				'description' => __( 'Unique identifier for the project.', 'glotpress' ),
				'type'        => 'integer',
				'required'    => true,
			),
			'format'  => array(
				'description'       => __( 'Format of the originals file.', 'glotpress' ),
				'type'              => 'string',
				'enum'              => $this->import_format_keys(),
				'required'          => true,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'content' => array(
				'description'       => __( 'The originals file as text.', 'glotpress' ),
				'type'              => 'string',
				'required'          => true,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
		);
	}

	/**
	 * Retrieves the arguments of the file originals import endpoint.
	 *
	 * The format is optional: without it, the format is resolved from the uploaded file's
	 * name, like the legacy import form.
	 *
	 * @since 4.2.0
	 *
	 * @return array The arguments.
	 */
	public function get_import_originals_file_params() {
		return array(
			'id'     => array(
				'description' => __( 'Unique identifier for the project.', 'glotpress' ),
				'type'        => 'integer',
				'required'    => true,
			),
			'format' => array(
				'description'       => __( 'Format of the originals file. Defaults to the uploaded file\'s extension.', 'glotpress' ),
				'type'              => 'string',
				'enum'              => $this->import_format_keys(),
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
		);
	}

	/**
	 * Checks whether the current user may import originals into a project.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error True when permitted, an error otherwise.
	 */
	public function check_import_permission( $request ) {
		$auth = $this->check_authenticated();

		if ( is_wp_error( $auth ) ) {
			return $auth;
		}

		$id = $request->get_param( 'id' );

		if ( null === $id || ! is_numeric( $id ) ) {
			return true;
		}

		$project = $this->get_project_or_error( (int) $id );

		if ( is_wp_error( $project ) ) {
			return $project;
		}

		return $this->check_permission( 'write', 'project', (int) $project->id );
	}

	/**
	 * Imports originals from file text in the request body.
	 *
	 * The parser is the format's own reader — `GP_Format::read_originals_from_file()` —
	 * and the import is `GP_Original::import_for_project()`, the exact code paths the
	 * legacy import form runs.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function import_originals( $request ) {
		$project = $this->get_project_or_error( (int) $request->get_param( 'id' ) );

		if ( is_wp_error( $project ) ) {
			return $project;
		}

		$format_key = (string) $request->get_param( 'format' );
		$format     = gp_array_get( GP::$formats, $format_key, null );

		// The request's file text goes through a temp file, like the legacy import's upload;
		// WP_Filesystem is not loaded for REST requests.
		return $this->with_temp_file(
			(string) $request->get_param( 'content' ),
			function ( $file ) use ( $project, $format, $format_key ) {
				return $this->run_originals_import( $project, $file, $format, $format_key );
			},
			'glotpress_project_storage_failed',
			__( 'Error in reading the file!', 'glotpress' ),
			'gp-originals-import'
		);
	}

	/**
	 * Imports originals from an uploaded file.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function import_originals_from_file( $request ) {
		$project = $this->get_project_or_error( (int) $request->get_param( 'id' ) );

		if ( is_wp_error( $project ) ) {
			return $project;
		}

		$file = $this->validate_uploaded_file(
			$request,
			'file',
			__( 'The file argument is required and must be an uploaded originals file.', 'glotpress' )
		);

		if ( is_wp_error( $file ) ) {
			return $file;
		}

		// Without the format argument the format is resolved from the file's name, like the
		// legacy import form.
		$format_arg = $request->get_param( 'format' );
		$format     = gp_get_import_file_format( null === $format_arg ? '' : (string) $format_arg, isset( $file['name'] ) ? (string) $file['name'] : '' );

		if ( ! $format ) {
			return gp_rest_error(
				'glotpress_invalid_format',
				__( 'No such format.', 'glotpress' )
			);

		}

		return $this->run_originals_import( $project, $file['tmp_name'], $format, (string) array_search( $format, GP::$formats, true ) );
	}

	/**
	 * Runs the shared originals import and builds the report.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Project $project    The project.
	 * @param string     $file       The path of the originals file.
	 * @param GP_Format  $format     The format.
	 * @param string     $format_key The format's key.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	protected function run_originals_import( $project, $file, $format, $format_key ) {
		$translations = $format->read_originals_from_file( $file );

		if ( ! $translations ) {
			return gp_rest_error(
				'glotpress_import_failed',
				__( 'Couldn\'t load translations from file!', 'glotpress' )
			);

		}

		list( $added, $existing, $fuzzied, $obsoleted, $errors ) = GP::$original->import_for_project( $project, $translations );

		return rest_ensure_response(
			array(
				'project_id' => (int) $project->id,
				'format'     => $format_key,
				'added'      => (int) $added,
				'updated'    => (int) $existing,
				'fuzzied'    => (int) $fuzzied,
				'obsoleted'  => (int) $obsoleted,
				'errors'     => (int) $errors,
			)
		);
	}

	/**
	 * Retrieves the originals import report schema.
	 *
	 * @since 4.2.0
	 *
	 * @return array The schema.
	 */
	public function get_import_originals_report_schema() {
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'glotpress_project_originals_import_report',
			'type'       => 'object',
			'properties' => array(
				'project_id' => array(
					'description' => __( 'The project the originals were imported into.', 'glotpress' ),
					'type'        => 'integer',
				),
				'format'     => array(
					'description' => __( 'The format the file was read as.', 'glotpress' ),
					'type'        => 'string',
				),
				'added'      => array(
					'description' => __( 'The number of new strings added.', 'glotpress' ),
					'type'        => 'integer',
				),
				'updated'    => array(
					'description' => __( 'The number of existing strings updated.', 'glotpress' ),
					'type'        => 'integer',
				),
				'fuzzied'    => array(
					'description' => __( 'The number of strings fuzzied.', 'glotpress' ),
					'type'        => 'integer',
				),
				'obsoleted'  => array(
					'description' => __( 'The number of strings obsoleted.', 'glotpress' ),
					'type'        => 'integer',
				),
				'errors'     => array(
					'description' => __( 'The number of new strings that were not imported due to an error.', 'glotpress' ),
					'type'        => 'integer',
				),
			),
		);
	}

	/**
	 * Builds the WHERE clause for the collection query.
	 *
	 * Every value is escaped for the query it belongs to; the clause is built as a string
	 * because the filters are optional and additive.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return string The WHERE clause, including the leading `AND`s.
	 */
	protected function build_where( $request ) {
		global $wpdb;

		$where = '';

		$parent = $request->get_param( 'parent_project_id' );
		if ( null !== $parent ) {
			// ID 0 means "top level", matching GP_Project::top_level().
			if ( 0 === (int) $parent ) {
				$where .= ' AND ( parent_project_id IS NULL OR parent_project_id < 1 )';
			} else {
				$where .= $wpdb->prepare( ' AND parent_project_id = %d', $parent );
			}
		}

		$path = $request->get_param( 'path' );
		if ( null !== $path ) {
			$where .= $wpdb->prepare( ' AND path = %s', $path );
		}

		$search = $request->get_param( 'search' );
		if ( null !== $search ) {
			$like   = '%' . $wpdb->esc_like( $search ) . '%';
			$where .= $wpdb->prepare( ' AND ( name LIKE %s OR slug LIKE %s )', $like, $like );
		}

		$active = $request->get_param( 'active' );
		if ( null !== $active ) {
			$where .= $wpdb->prepare( ' AND active = %d', $active ? 1 : 0 );
		}

		$locale = $request->get_param( 'locale' );
		if ( null !== $locale ) {
			$where .= $wpdb->prepare(
				" AND id IN ( SELECT project_id FROM {$wpdb->gp_translation_sets} WHERE locale = %s )",
				$locale
			);
		}

		return $where;
	}

	/**
	 * Prepares a project for the response.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Project      $item    The project.
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response The response.
	 */
	public function prepare_item_for_response( $item, $request ) {
		$data = $this->prepare_project_summary( $item );
		$data = $this->add_additional_fields_to_object( $data, $request, 'glotpress_project' );

		$response = rest_ensure_response( $data );

		$response->add_link(
			'self',
			rest_url( trailingslashit( $this->namespace ) . $this->rest_base . '/' . $data['id'] )
		);

		$response->add_link(
			'collection',
			rest_url( trailingslashit( $this->namespace ) . $this->rest_base )
		);

		if ( null !== $data['parent_project_id'] ) {
			$response->add_link(
				'up',
				rest_url( trailingslashit( $this->namespace ) . $this->rest_base . '/' . $data['parent_project_id'] )
			);
		}

		return $response;
	}

	/**
	 * Retrieves the project schema.
	 *
	 * @since 4.2.0
	 *
	 * @return array The schema.
	 */
	public function get_item_schema() {
		if ( $this->schema ) {
			return $this->add_additional_fields_schema( $this->schema );
		}

		$this->schema = array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'glotpress_project',
			'type'       => 'object',
			'properties' => array(
				'id'                  => array(
					'description' => __( 'Unique identifier for the project.', 'glotpress' ),
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'name'                => array(
					'description' => __( 'Name of the project.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'slug'                => array(
					'description' => __( 'Slug of the project.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'path'                => array(
					'description' => __( 'Full path of the project, including its parent slugs.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'description'         => array(
					'description' => __( 'Description of the project.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'parent_project_id'   => array(
					'description' => __( 'ID of the parent project, or null for a top level project.', 'glotpress' ),
					'type'        => array( 'integer', 'null' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'source_url_template' => array(
					'description' => __( 'Template used to build source URLs for the project.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'active'              => array(
					'description' => __( 'Whether the project is active.', 'glotpress' ),
					'type'        => 'boolean',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
			),
		);

		return $this->add_additional_fields_schema( $this->schema );
	}
}
