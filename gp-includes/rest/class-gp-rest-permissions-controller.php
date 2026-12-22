<?php
/**
 * GlotPress REST API permissions controller.
 *
 * @package GlotPress
 * @subpackage REST
 * @since 4.2.0
 */

/**
 * Handles the permissions endpoints.
 *
 * Permissions are GlotPress's rights model: `user_id` + `action` + optional `object_type`
 * and `object_id`. A row without an object applies to everything, which is how the global
 * `admin` right is stored.
 *
 * The gates mirror the legacy permissions page: a GlotPress administrator manages any
 * permission, and a project writer manages the permissions that target their project —
 * its validator rows and its project rows. Granting the global `admin` right always
 * requires an administrator.
 *
 * @since 4.2.0
 */
class GP_REST_Permissions_Controller extends GP_REST_Controller {

	/**
	 * The base path of the resource.
	 *
	 * @since 4.2.0
	 * @var string
	 */
	protected $rest_base = 'permissions';

	/**
	 * The actions GlotPress checks against.
	 *
	 * Verified against the `can()` and `current_user_can()` calls in the codebase; the
	 * `admin` action has no object and grants every other right.
	 *
	 * @since 4.2.0
	 * @var array
	 */
	const ACTIONS = array( 'read', 'write', 'approve', 'delete', 'edit', 'import-waiting', 'admin' );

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
					'permission_callback' => array( $this, 'check_list_permission' ),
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
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => array( $this, 'check_delete_permission' ),
					'args'                => array(
						'id' => array(
							'description' => __( 'Unique identifier for the permission.', 'glotpress' ),
							'type'        => 'integer',
							'required'    => true,
						),
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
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

		$params['user_id'] = array(
			'description'       => __( 'Limit results to permissions of this user.', 'glotpress' ),
			'type'              => 'integer',
			'minimum'           => 1,
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['action'] = array(
			'description'       => __( 'Limit results to permissions with this action.', 'glotpress' ),
			'type'              => 'string',
			'enum'              => self::ACTIONS,
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['object_type'] = array(
			'description'       => __( 'Limit results to permissions with this object type.', 'glotpress' ),
			'type'              => 'string',
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['object_id'] = array(
			'description'       => __( 'Limit results to permissions with this object ID.', 'glotpress' ),
			'type'              => 'string',
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['project_id'] = array(
			'description'       => __( 'Limit results to the permissions of this project: its project rows and its validator rows. The request needs the write right on it.', 'glotpress' ),
			'type'              => 'integer',
			'minimum'           => 1,
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		return $params;
	}

	/**
	 * Retrieves the arguments of the create endpoint.
	 *
	 * `object_type` and `object_id` are optional: a permission without an object applies
	 * to everything, which is how the global `admin` right is stored.
	 *
	 * @since 4.2.0
	 *
	 * @return array The arguments.
	 */
	public function get_create_params() {
		return array(
			'user_id'     => array(
				'description'       => __( 'User the permission is granted to.', 'glotpress' ),
				'type'              => 'integer',
				'minimum'           => 1,
				'required'          => true,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'action'      => array(
				'description'       => __( 'Action the user may perform.', 'glotpress' ),
				'type'              => 'string',
				'enum'              => self::ACTIONS,
				'required'          => true,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'object_type' => array(
				'description'       => __( 'Type of the object the action may be performed on, e.g. `project`, `translation-set`, or `project|locale|set-slug` for a validator. Omit for a permission that applies to everything.', 'glotpress' ),
				'type'              => 'string',
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'object_id'   => array(
				'description'       => __( 'ID of the object, e.g. a project ID, a translation set ID, or `project_id|locale|set_slug` for a validator. Omit for a permission that applies to everything.', 'glotpress' ),
				'type'              => 'string',
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
		);
	}

	/**
	 * Checks whether the current user may list permissions.
	 *
	 * A GlotPress administrator may list any; otherwise the request must name a project
	 * the caller may write to, like the legacy permissions page.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error True when permitted, an error otherwise.
	 */
	public function check_list_permission( $request ) {
		$auth = $this->check_authenticated();

		if ( is_wp_error( $auth ) ) {
			return $auth;
		}

		$project_id = $request->get_param( 'project_id' );

		if ( null === $project_id ) {
			return $this->require_admin();
		}

		// A non-numeric project defers to the argument validation.
		if ( ! is_numeric( $project_id ) ) {
			return true;
		}

		if ( ! GP::$project->get( (int) $project_id ) ) {
			return $this->not_found_error(
				'project',
				__( 'Invalid project ID.', 'glotpress' )
			);
		}

		return $this->check_permission( 'write', 'project', (int) $project_id );
	}

	/**
	 * Checks whether the current user may grant a permission.
	 *
	 * The gate follows the target: a GlotPress administrator may grant anything; a
	 * project writer may grant validator approve permissions like the legacy permissions
	 * page; all other permissions require an administrator.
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

		return $this->check_target_permission(
			(string) $request->get_param( 'action' ),
			$request->get_param( 'object_type' ),
			$request->get_param( 'object_id' ),
			true
		);
	}

	/**
	 * Checks whether the current user may delete a permission.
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

		$permission = $this->get_permission( (int) $request->get_param( 'id' ) );

		if ( ! $permission ) {
			return $this->not_found_error(
				'permission',
				__( 'Invalid permission ID.', 'glotpress' )
			);
		}

		$result = $this->check_target_permission(
			(string) $permission->action,
			$permission->object_type,
			$permission->object_id
		);

		if ( ! is_wp_error( $result ) || $this->can_view_permission( $permission ) ) {
			return $result;
		}

		// Permission rows are not public: a caller who could not even list the row learns
		// nothing about it, so the refusal is the same 404 a missing row gets.
		return $this->not_found_error(
			'permission',
			__( 'Invalid permission ID.', 'glotpress' )
		);
	}

	/**
	 * Checks whether the current user may see a permission row.
	 *
	 * Mirrors who `GET /permissions` serves: administrators see every row, and a project
	 * writer sees the project's own rows and the validator rows granted for it.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Permission $permission The permission.
	 * @return bool Whether the row is visible to the current user.
	 */
	protected function can_view_permission( $permission ) {
		if ( GP::$permission->current_user_can( 'admin' ) ) {
			return true;
		}

		$project_id = 0;

		if ( 'project' === $permission->object_type ) {
			$project_id = (int) $permission->object_id;
		} elseif ( GP::$validator_permission->object_type === $permission->object_type && null !== $permission->object_id ) {
			$parts = GP::$validator_permission->project_id_locale_slug_set_slug( (string) $permission->object_id );

			if ( ctype_digit( $parts[0] ) ) {
				$project_id = (int) $parts[0];
			}
		}

		return $project_id > 0 && GP::$permission->current_user_can( 'write', 'project', $project_id );
	}

	/**
	 * Checks the right for one permission's target.
	 *
	 * Project writers may manage validator approve rows for their projects, as on the
	 * legacy permissions page. All other permissions require an administrator.
	 *
	 * @since 4.2.0
	 *
	 * @param string      $action      The permission's action.
	 * @param string|null $object_type The permission's object type.
	 * @param string|null $object_id   The permission's object ID.
	 * @param bool        $creating    Whether creation will validate the complete scope.
	 * @return true|WP_Error True when permitted, an error otherwise.
	 */
	protected function check_target_permission( $action, $object_type, $object_id, $creating = false ) {
		// Administrators can also remove orphaned or malformed existing rows.
		if ( GP::$permission->current_user_can( 'admin' ) ) {
			return true;
		}

		if ( 'approve' !== $action || GP::$validator_permission->object_type !== $object_type || null === $object_id ) {
			return $this->require_admin();
		}

		$parts = GP::$validator_permission->project_id_locale_slug_set_slug( (string) $object_id );

		// Creation grants nothing on a project ID that validation would refuse. An existing row
		// only needs a numeric one, so that the project's writers can remove it.
		$valid = $creating
			? $this->is_canonical_id( $parts[0] )
			: ctype_digit( $parts[0] ) && (int) $parts[0] > 0 && 3 === count( $parts ) && '' !== $parts[1] && '' !== $parts[2];

		if ( ! $valid ) {
			return $this->require_admin();
		}

		$project = GP::$project->get( (int) $parts[0] );

		if ( ! $project ) {
			return $this->not_found_error(
				'project',
				__( 'Invalid project ID.', 'glotpress' )
			);
		}

		return $this->check_permission( 'write', 'project', (int) $project->id );
	}

	/**
	 * Checks whether a string is a positive integer in its canonical form.
	 *
	 * The database compares `5abc` and `05` as equal to 5, so such a value would grant a
	 * right on an object it does not name.
	 *
	 * @since 4.2.0
	 *
	 * @param string $id The ID.
	 * @return bool Whether it is canonical.
	 */
	protected function is_canonical_id( $id ) {
		return (string) (int) $id === $id && (int) $id > 0;
	}

	/**
	 * Requires the global GlotPress administrator right.
	 *
	 * @since 4.2.0
	 *
	 * @return true|WP_Error True for an administrator, an error otherwise.
	 */
	protected function require_admin() {
		if ( GP::$permission->current_user_can( 'admin' ) ) {
			return true;
		}

		return $this->forbidden_error();
	}

	/**
	 * Returns the permissions.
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

		global $wpdb;

		$where = $this->build_where( $request );

		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->gp_permissions} WHERE 1=1 {$where}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

		// The WHERE clause is already prepared and may hold a literal percent sign (the validator
		// LIKE), so the LIMIT and OFFSET are appended as integers instead of preparing the query again.
		$limit       = ' LIMIT ' . absint( $pagination['per_page'] ) . ' OFFSET ' . absint( $pagination['offset'] );
		$permissions = GP::$permission->many( "SELECT * FROM {$wpdb->gp_permissions} WHERE 1=1 {$where} ORDER BY id ASC" . $limit ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

		$data = array();
		foreach ( $permissions as $permission ) {
			$data[] = $this->prepare_response_for_collection(
				$this->prepare_item_for_response( $permission, $request )
			);
		}

		$response = rest_ensure_response( $data );

		return $this->add_pagination_headers( $response, $total, $pagination, $request );
	}

	/**
	 * Builds the WHERE clause for the collection query.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return string The WHERE clause, including the leading `AND`s.
	 */
	protected function build_where( $request ) {
		global $wpdb;

		$where = '';

		$user_id = $request->get_param( 'user_id' );
		if ( null !== $user_id ) {
			$where .= $wpdb->prepare( ' AND user_id = %d', $user_id );
		}

		$action = $request->get_param( 'action' );
		if ( null !== $action ) {
			$where .= $wpdb->prepare( ' AND action = %s', $action );
		}

		$object_type = $request->get_param( 'object_type' );
		if ( null !== $object_type ) {
			$where .= $wpdb->prepare( ' AND object_type = %s', $object_type );
		}

		$object_id = $request->get_param( 'object_id' );
		if ( null !== $object_id ) {
			$where .= $wpdb->prepare( ' AND object_id = %s', $object_id );
		}

		$project_id = $request->get_param( 'project_id' );
		if ( null !== $project_id ) {
			$validator_type = GP::$validator_permission->object_type;

			// The project's own rows, and the validator rows that were granted for it.
			$where .= $wpdb->prepare(
				" AND ( ( object_type = 'project' AND object_id = %s ) OR ( object_type = %s AND object_id LIKE %s ) )",
				(string) (int) $project_id,
				$validator_type,
				$wpdb->esc_like( (int) $project_id ) . '|%'
			);
		}

		return $where;
	}

	/**
	 * Grants a permission.
	 *
	 * An identical existing row is refused instead of duplicated.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function create_item( $request ) {
		$user_id = (int) $request->get_param( 'user_id' );

		if ( ! get_userdata( $user_id ) ) {
			return $this->not_found_error(
				'user',
				__( 'Invalid user ID.', 'glotpress' )
			);
		}

		$object_type = $request->get_param( 'object_type' );
		$object_id   = $request->get_param( 'object_id' );

		// A permission either has both parts of an object reference or neither: an
		// `object_type` without an `object_id` (or the reverse) matches nothing.
		if ( ( null === $object_type ) !== ( null === $object_id ) ) {
			return gp_rest_error(
				'rest_invalid_param',
				__( 'object_type and object_id must be sent together.', 'glotpress' )
			);

		}

		if ( null !== $object_id ) {
			$object_id = (string) $object_id;

			// GP_Permission::normalize_fields() stores both as NULL, a grant on every object.
			if ( '' === $object_id || '0' === $object_id ) {
				return $this->invalid_param_error( __( 'The object_id must not be empty or 0.', 'glotpress' ) );
			}

			if ( in_array( $object_type, array( 'project', 'translation-set', 'translation' ), true ) && ! $this->is_canonical_id( $object_id ) ) {
				return $this->invalid_param_error( __( 'The object_id of a project, translation set or translation must be a positive integer.', 'glotpress' ) );
			}
		}

		// Creation checks target existence; deletion deliberately permits admin cleanup of orphans.
		if ( 'project' === $object_type && ! GP::$project->get( (int) $object_id ) ) {
			return $this->not_found_error( 'project', __( 'Invalid project ID.', 'glotpress' ) );
		}

		if ( 'translation-set' === $object_type && ! GP::$translation_set->get( (int) $object_id ) ) {
			return $this->not_found_error( 'translation_set', __( 'Invalid translation set ID.', 'glotpress' ) );
		}

		$action = (string) $request->get_param( 'action' );

		if ( GP::$validator_permission->object_type === $object_type ) {
			$parts = GP::$validator_permission->project_id_locale_slug_set_slug( $object_id );

			if ( 3 !== count( $parts ) || ! $this->is_canonical_id( $parts[0] ) ) {
				return $this->invalid_param_error( __( 'Invalid validator scope.', 'glotpress' ) );
			}

			$validator = new GP_Validator_Permission(
				array(
					'user_id'     => $user_id,
					'action'      => $action,
					'project_id'  => $parts[0],
					'locale_slug' => $parts[1],
					'set_slug'    => $parts[2],
				)
			);
			if ( ! $validator->validate() ) {
				return $this->invalid_param_error( __( 'Invalid validator scope.', 'glotpress' ) );
			}
			if ( ! GP::$project->get( (int) $parts[0] ) ) {
				return $this->not_found_error( 'project', __( 'Invalid project ID.', 'glotpress' ) );
			}

			$object_id = GP::$validator_permission->object_id( $parts[0], $parts[1], $parts[2] );
		}

		$args = array(
			'user_id'     => $user_id,
			'action'      => $action,
			'object_type' => null === $object_type ? null : (string) $object_type,
			'object_id'   => $object_id,
		);

		// Serialize grants for the same user and action, including scopes that compare
		// equal under the database collation.
		$permission = $this->with_lock(
			'permission:' . $user_id . ':' . $action,
			function () use ( $args ) {
				global $wpdb;

				$duplicate = GP::$permission->find_one( $args );
				if ( $wpdb->last_error ) {
					return gp_rest_error(
						'glotpress_permission_storage_failed',
						__( 'Error in creating permission!', 'glotpress' )
					);
				}
				if ( $duplicate ) {
					return gp_rest_error(
						'glotpress_duplicate_permission',
						__( 'The user already has this permission.', 'glotpress' )
					);
				}

				return GP::$permission->create_and_select( $args );
			},
			'glotpress_permission_storage_failed'
		);

		if ( is_wp_error( $permission ) ) {
			return $permission;
		}

		if ( ! $permission ) {
			return gp_rest_error(
				'glotpress_permission_storage_failed',
				__( 'Error in creating permission!', 'glotpress' )
			);

		}

		$response = rest_ensure_response( $this->prepare_item_for_response( $permission, $request ) );
		$response->set_status( 201 );
		$response->header( 'Location', rest_url( trailingslashit( $this->namespace ) . $this->rest_base . '/' . $permission->id ) );

		return $response;
	}

	/**
	 * Deletes a permission.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function delete_item( $request ) {
		$permission = $this->get_permission( (int) $request->get_param( 'id' ) );

		if ( ! $permission ) {
			return $this->not_found_error(
				'permission',
				__( 'Invalid permission ID.', 'glotpress' )
			);
		}

		if ( ! $permission->delete() ) {
			return gp_rest_error(
				'glotpress_permission_storage_failed',
				__( 'Error in deleting permission!', 'glotpress' )
			);

		}

		return new WP_REST_Response( null, 204 );
	}

	/**
	 * Fetches a permission by ID.
	 *
	 * @since 4.2.0
	 *
	 * @param int $id The permission ID.
	 * @return GP_Permission|false The permission, or false when it does not exist.
	 */
	protected function get_permission( $id ) {
		return $id > 0 ? GP::$permission->get( $id ) : false;
	}

	/**
	 * Prepares a permission for the response.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Permission   $item    The permission.
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response The response.
	 */
	public function prepare_item_for_response( $item, $request ) {
		$data = array(
			'id'          => (int) $item->id,
			'user_id'     => null === $item->user_id ? null : (int) $item->user_id,
			'action'      => (string) $item->action,
			'object_type' => null === $item->object_type ? null : (string) $item->object_type,
			'object_id'   => null === $item->object_id ? null : (string) $item->object_id,
		);

		$data = $this->add_additional_fields_to_object( $data, $request, 'glotpress_permission' );

		$response = rest_ensure_response( $data );

		$response->add_link(
			'self',
			rest_url( trailingslashit( $this->namespace ) . $this->rest_base . '/' . $data['id'] )
		);

		return $response;
	}

	/**
	 * Retrieves the permission schema.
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
			'title'      => 'glotpress_permission',
			'type'       => 'object',
			'properties' => array(
				'id'          => array(
					'description' => __( 'Unique identifier for the permission.', 'glotpress' ),
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'user_id'     => array(
					'description' => __( 'ID of the user the permission is granted to.', 'glotpress' ),
					'type'        => array( 'integer', 'null' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'action'      => array(
					'description' => __( 'Action the user may perform.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'object_type' => array(
					'description' => __( 'Type of the object the action may be performed on, or null when the permission applies to everything.', 'glotpress' ),
					'type'        => array( 'string', 'null' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'object_id'   => array(
					'description' => __( 'ID of the object the action may be performed on, or null when the permission applies to everything.', 'glotpress' ),
					'type'        => array( 'string', 'null' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
			),
		);

		return $this->add_additional_fields_schema( $this->schema );
	}
}
