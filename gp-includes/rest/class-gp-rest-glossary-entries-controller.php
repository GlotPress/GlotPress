<?php
/**
 * GlotPress REST API glossary entries controller.
 *
 * @package GlotPress
 * @subpackage REST
 * @since 4.2.0
 */

/**
 * Handles the read-only glossary entry endpoints.
 *
 * @since 4.2.0
 */
class GP_REST_Glossary_Entries_Controller extends GP_REST_Controller {

	/**
	 * The base path of the resource.
	 *
	 * @since 4.2.0
	 * @var string
	 */
	protected $rest_base = 'glossary-entries';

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
							'description' => __( 'Unique identifier for the glossary entry.', 'glotpress' ),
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
					'permission_callback' => array( $this, 'check_update_permission' ),
					'args'                => array(
						'id' => array(
							'description' => __( 'Unique identifier for the glossary entry.', 'glotpress' ),
							'type'        => 'integer',
							'required'    => true,
						),
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		gp_rest_register_route(
			$this->namespace,
			'/' . $this->rest_base . '/import',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'import_items' ),
					'permission_callback' => array( $this, 'check_create_permission' ),
					'args'                => $this->get_import_params(),
				),
				'schema' => array( $this, 'get_import_report_schema' ),
			)
		);

		gp_rest_register_route(
			$this->namespace,
			'/' . $this->rest_base . '/import-file',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'import_items_from_file' ),
					'permission_callback' => array( $this, 'check_create_permission' ),
					'args'                => $this->get_import_file_params(),
				),
				'schema' => array( $this, 'get_import_report_schema' ),
			)
		);

		gp_rest_register_route(
			$this->namespace,
			'/' . $this->rest_base . '/export',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'export_items' ),
					'permission_callback' => array( $this, 'check_read_permission' ),
					'args'                => $this->get_glossary_id_params(),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		gp_rest_register_route(
			$this->namespace,
			'/' . $this->rest_base . '/export-file',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'export_file_item' ),
					'permission_callback' => array( $this, 'check_read_permission' ),
					'args'                => $this->get_glossary_id_params(),
				),
				'schema' => array( $this, 'get_export_file_schema' ),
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

		$params['glossary_id'] = array(
			'description'       => __( 'Glossary to list the entries of. Required unless `translation_set_id` and `extended` are used.', 'glotpress' ),
			'type'              => 'integer',
			'minimum'           => 1,
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['translation_set_id'] = array(
			'description'       => __( 'Translation set whose effective glossary is listed. Only valid with `extended=true`.', 'glotpress' ),
			'type'              => 'integer',
			'minimum'           => 1,
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['extended'] = array(
			'description'       => __( 'Merge the project glossary with the locale glossary, as the translation editor does. Requires `translation_set_id` instead of `glossary_id`.', 'glotpress' ),
			'type'              => 'boolean',
			'default'           => false,
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		$params['term'] = array(
			'description'       => __( 'Only return the entries whose term matches exactly, case-insensitively.', 'glotpress' ),
			'type'              => 'string',
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);

		return $params;
	}

	/**
	 * Returns the glossary entries.
	 *
	 * A caller either names a glossary with `glossary_id`, or asks for the merged glossary the
	 * editor uses with `translation_set_id` + `extended=true`. The two are mutually exclusive:
	 * an extended listing spans more than one glossary, so a single `glossary_id` would
	 * contradict the result.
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

		$glossary_id = $request->get_param( 'glossary_id' );
		$set_id      = $request->get_param( 'translation_set_id' );
		$extended    = (bool) $request->get_param( 'extended' );

		if ( $extended && null === $set_id ) {
			return $this->invalid_param_error( __( 'The extended parameter requires a translation_set_id.', 'glotpress' ) );
		}

		if ( $extended && null !== $glossary_id ) {
			return $this->invalid_param_error( __( 'Send either glossary_id, or translation_set_id with extended=true, not both.', 'glotpress' ) );
		}

		if ( ! $extended && null !== $set_id ) {
			return $this->invalid_param_error( __( 'The translation_set_id parameter requires extended=true. Use glossary_id to list a single glossary.', 'glotpress' ) );
		}

		if ( ! $extended && null === $glossary_id ) {
			return $this->invalid_param_error( __( 'Either glossary_id, or translation_set_id with extended=true, is required.', 'glotpress' ) );
		}

		$term = $request->get_param( 'term' );

		if ( $extended ) {
			return $this->get_extended_items( (int) $set_id, $term, $pagination, $request );
		}

		$glossary = (int) $glossary_id > 0 ? GP::$glossary->get( (int) $glossary_id ) : false;

		if ( ! $glossary ) {
			return $this->not_found_error(
				'glossary',
				__( 'Invalid glossary ID.', 'glotpress' )
			);
		}

		$where = '';

		global $wpdb;

		if ( null !== $term ) {
			$where .= $wpdb->prepare( ' AND LOWER(term) = LOWER(%s)', $term );
		}

		$where = $wpdb->prepare( 'glossary_id = %d', $glossary->id ) . $where;

		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->gp_glossary_entries} WHERE {$where}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

		// The WHERE clause is already prepared and may hold a literal percent sign, so the
		// LIMIT and OFFSET are appended as integers instead of preparing the query again.
		$limit   = ' LIMIT ' . absint( $pagination['per_page'] ) . ' OFFSET ' . absint( $pagination['offset'] );
		$entries = GP::$glossary_entry->many( "SELECT * FROM {$wpdb->gp_glossary_entries} WHERE {$where} ORDER BY term ASC, part_of_speech ASC, id ASC" . $limit ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

		$data = array();
		foreach ( $entries as $entry ) {
			$data[] = $this->prepare_response_for_collection(
				$this->prepare_item_for_response( $entry, $request )
			);
		}

		$response = rest_ensure_response( $data );

		return $this->add_pagination_headers( $response, $total, $pagination, $request );
	}

	/**
	 * Returns the merged entries of a translation set's effective and locale glossaries.
	 *
	 * Mirrors the legacy `extended=1` behaviour: the project glossary is used, falling back to
	 * a parent project's glossary, and the locale glossary's entries are merged in without
	 * overriding a project entry with the same term and part of speech.
	 *
	 * @since 4.2.0
	 *
	 * @param int             $set_id     The translation set ID.
	 * @param string|null     $term       Optional exact term filter.
	 * @param array           $pagination Pagination data.
	 * @param WP_REST_Request $request    The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	protected function get_extended_items( $set_id, $term, $pagination, $request ) {
		$set = $this->get_translation_set_or_error( $set_id );

		if ( is_wp_error( $set ) ) {
			return $set;
		}

		$project = (int) $set->project_id > 0 ? GP::$project->get( (int) $set->project_id ) : null;

		$glossary = $project
			? GP::$glossary->by_set_or_parent_project( $set, $project )
			: GP::$glossary->by_set_id( $set->id );

		$locale_glossary = GP::$glossary->by_locale_and_set_slug( $set->locale, $set->slug );

		if ( $locale_glossary && $glossary && (int) $locale_glossary->id === (int) $glossary->id ) {
			$locale_glossary = false;
		}

		$entries = array();
		$total   = 0;
		$where   = $this->extended_where( $glossary, $locale_glossary, $term );

		if ( '' !== $where ) {
			global $wpdb;

			$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->gp_glossary_entries} WHERE {$where}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

			// The order of `strcasecmp()`: the bytes, with only the ASCII letters lowercased.
			$by_term = 'CAST( term AS BINARY )';
			foreach ( range( 'A', 'Z' ) as $letter ) {
				$by_term = "REPLACE( {$by_term}, '{$letter}', '" . strtolower( $letter ) . "' )";
			}

			$order   = " ORDER BY {$by_term} ASC, CAST( LOWER( COALESCE( part_of_speech, '' ) ) AS BINARY ) ASC, id ASC";
			$limit   = ' LIMIT ' . absint( $pagination['per_page'] ) . ' OFFSET ' . absint( $pagination['offset'] );
			$entries = GP::$glossary_entry->many( "SELECT * FROM {$wpdb->gp_glossary_entries} WHERE {$where}{$order}{$limit}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		}

		$data = array();
		foreach ( $entries as $entry ) {
			$data[] = $this->prepare_response_for_collection(
				$this->prepare_item_for_response( $entry, $request )
			);
		}

		$response = rest_ensure_response( $data );

		return $this->add_pagination_headers( $response, $total, $pagination, $request );
	}

	/**
	 * Builds the WHERE clause of the merged listing of two glossaries.
	 *
	 * The SQL form of `GP_Glossary::merge_entries()`: an entry of the locale glossary is left
	 * out when the set's glossary has one with the same `GP_Glossary_Entry::key()`, compared
	 * byte for byte as PHP does.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Glossary|false|null $glossary        The set's effective glossary.
	 * @param GP_Glossary|false|null $locale_glossary The locale glossary to merge in.
	 * @param string|null            $term            Optional exact term filter.
	 * @return string The prepared clause, empty when there is no glossary.
	 */
	protected function extended_where( $glossary, $locale_glossary, $term ) {
		global $wpdb;

		$conditions = array();

		if ( $glossary ) {
			$conditions[] = $wpdb->prepare( 'glossary_id = %d', $glossary->id );
		}

		if ( $locale_glossary ) {
			$condition = $wpdb->prepare( 'glossary_id = %d', $locale_glossary->id );

			if ( $glossary ) {
				$key        = "CAST( CONCAT( term, '_', COALESCE( part_of_speech, '' ) ) AS BINARY )";
				$condition .= $wpdb->prepare( " AND {$key} NOT IN ( SELECT {$key} FROM {$wpdb->gp_glossary_entries} WHERE glossary_id = %d )", $glossary->id ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}

			$conditions[] = "( {$condition} )";
		}

		if ( ! $conditions ) {
			return '';
		}

		$where = '( ' . implode( ' OR ', $conditions ) . ' )';

		if ( null !== $term ) {
			$where .= $wpdb->prepare( ' AND LOWER(term) = LOWER(%s)', $term );
		}

		return $where;
	}

	/**
	 * Returns a single glossary entry.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function get_item( $request ) {
		$id = (int) $request->get_param( 'id' );

		$entry = $id > 0 ? GP::$glossary_entry->get( $id ) : false;

		if ( ! $entry ) {
			return $this->not_found_error(
				'glossary_entry',
				__( 'Invalid glossary entry ID.', 'glotpress' )
			);
		}

		return rest_ensure_response( $this->prepare_item_for_response( $entry, $request ) );
	}

	/**
	 * Retrieves the arguments of the create endpoint.
	 *
	 * @since 4.2.0
	 *
	 * @return array The arguments.
	 */
	public function get_create_params() {
		return array(
			'glossary_id'    => array(
				'description'       => __( 'Glossary to add the entry to.', 'glotpress' ),
				'type'              => 'integer',
				'minimum'           => 1,
				'required'          => true,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'term'           => array(
				'description'       => __( 'The glossary term, in ASCII characters.', 'glotpress' ),
				'type'              => 'string',
				'required'          => true,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => array( $this, 'validate_term' ),
			),
			'translation'    => array(
				'description'       => __( 'Translation of the term.', 'glotpress' ),
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'part_of_speech' => array(
				'description'       => __( 'Part of speech of the term.', 'glotpress' ),
				'type'              => 'string',
				'enum'              => array_keys( GP::$glossary_entry->parts_of_speech ),
				'default'           => 'noun',
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'comment'        => array(
				'description'       => __( 'Comment about the term.', 'glotpress' ),
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
		);
	}

	/**
	 * Retrieves the arguments of the update endpoint.
	 *
	 * Everything except the ID is optional: a PATCH changes only the sent keys.
	 *
	 * @since 4.2.0
	 *
	 * @return array The arguments.
	 */
	public function get_update_params() {
		$params = array(
			'id' => array(
				'description' => __( 'Unique identifier for the glossary entry.', 'glotpress' ),
				'type'        => 'integer',
				'required'    => true,
			),
		);

		$update = array_diff_key( $this->get_create_params(), array( 'glossary_id' => '' ) );
		unset( $update['term']['required'] );

		// A PATCH changes only the sent keys, so the create defaults are stripped: WordPress
		// would inject them for unsent keys and silently overwrite the stored values.
		$update = $this->without_param_defaults( $update );

		return $params + $update;
	}

	/**
	 * Validates the term argument against the model's own rule: a term must not be empty and
	 * must consist of printable characters.
	 *
	 * @since 4.2.0
	 *
	 * @param string $term The term.
	 * @return true|WP_Error True when valid, an error otherwise.
	 */
	public function validate_term( $term ) {
		$term = (string) $term;

		// The model trims the term before validating it, so a blank term is empty there too.
		if ( '' === trim( $term ) ) {
			return gp_rest_error(
				'rest_invalid_param',
				__( 'The term must not be empty.', 'glotpress' )
			);

		}

		if ( ! gp_is_ascii_string( $term ) ) {
			return gp_rest_error(
				'rest_invalid_param',
				__( 'The term must consist of printable characters.', 'glotpress' )
			);

		}

		return true;
	}

	/**
	 * Checks whether the current user may add an entry to a glossary.
	 *
	 * The gate is the legacy one: the approve right on the glossary's translation set.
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

		$glossary_id = $request->get_param( 'glossary_id' );

		if ( null === $glossary_id || ! is_numeric( $glossary_id ) ) {
			return true;
		}

		$glossary = GP::$glossary->get( (int) $glossary_id );

		if ( ! $glossary ) {
			return $this->not_found_error(
				'glossary',
				__( 'Invalid glossary ID.', 'glotpress' )
			);
		}

		return $this->check_permission( 'approve', 'translation-set', (int) $glossary->translation_set_id );
	}

	/**
	 * Checks whether the current user may edit or delete one glossary entry.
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

		$id = $request->get_param( 'id' );

		if ( null === $id || ! is_numeric( $id ) ) {
			return true;
		}

		$entry = GP::$glossary_entry->get( (int) $id );

		if ( ! $entry ) {
			return $this->not_found_error(
				'glossary_entry',
				__( 'Invalid glossary entry ID.', 'glotpress' )
			);
		}

		$glossary = GP::$glossary->get( (int) $entry->glossary_id );

		if ( ! $glossary ) {
			return $this->not_found_error(
				'glossary_entry',
				__( 'Invalid glossary entry ID.', 'glotpress' )
			);
		}

		return $this->check_permission( 'approve', 'translation-set', (int) $glossary->translation_set_id );
	}

	/**
	 * Adds an entry to a glossary.
	 *
	 * Reproduces the legacy add flow: the entry is validated against the model's rules, an
	 * entry identical in term, translation and part of speech is refused, and the creator is
	 * recorded as the last editor.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function create_item( $request ) {
		$glossary = GP::$glossary->get( (int) $request->get_param( 'glossary_id' ) );

		if ( ! $glossary ) {
			return $this->not_found_error(
				'glossary',
				__( 'Invalid glossary ID.', 'glotpress' )
			);
		}

		$entry = new GP_Glossary_Entry(
			array(
				'glossary_id'    => $glossary->id,
				'term'           => (string) $request->get_param( 'term' ),
				'translation'    => (string) $request->get_param( 'translation' ),
				'part_of_speech' => (string) $request->get_param( 'part_of_speech' ),
				'comment'        => (string) $request->get_param( 'comment' ),
				'last_edited_by' => get_current_user_id(),
			)
		);

		if ( ! $entry->validate() ) {
			return gp_rest_error( 'rest_invalid_param', __( 'Invalid glossary entry.', 'glotpress' ) );
		}

		// One lock per glossary, so that the duplicate check holds until the entry is written.
		$entry = $this->with_lock(
			'glossary-entry:' . $glossary->id,
			function () use ( $entry ) {
				if ( $entry->find_duplicate() ) {
					return gp_rest_error(
						'glotpress_duplicate_glossary_entry',
						__( 'Identical glossary entry already exists.', 'glotpress' )
					);
				}

				$created = GP::$glossary_entry->create_and_select( $entry );

				if ( ! $created ) {
					return gp_rest_error(
						'glotpress_glossary_entry_storage_failed',
						__( 'Error in creating glossary entry!', 'glotpress' )
					);
				}

				return $created;
			},
			'glotpress_glossary_entry_storage_failed'
		);

		if ( is_wp_error( $entry ) ) {
			return $entry;
		}

		$response = rest_ensure_response( $this->prepare_item_for_response( $entry, $request ) );
		$response->set_status( 201 );
		$response->header( 'Location', rest_url( trailingslashit( $this->namespace ) . $this->rest_base . '/' . $entry->id ) );

		return $response;
	}

	/**
	 * Updates a glossary entry.
	 *
	 * Only the sent keys change; the entry stays in its glossary, like the legacy edit flow,
	 * where a client-supplied glossary_id must not move it elsewhere.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function update_item( $request ) {
		$id    = (int) $request->get_param( 'id' );
		$entry = GP::$glossary_entry->get( $id );

		if ( ! $entry ) {
			return $this->not_found_error(
				'glossary_entry',
				__( 'Invalid glossary entry ID.', 'glotpress' )
			);
		}

		$saved = $this->with_lock(
			'glossary-entry:' . $entry->glossary_id,
			function () use ( $id, $request ) {
				return $this->save_entry_changes( $id, $request );
			},
			'glotpress_glossary_entry_storage_failed'
		);

		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		return rest_ensure_response( $this->prepare_item_for_response( $saved, $request ) );
	}

	/**
	 * Applies the sent keys to an entry and saves it, unless an identical entry exists.
	 *
	 * The caller holds the lock of the entry's glossary. The entry is read here, so that the
	 * duplicate check and the write see the changes of the requests which held the lock before.
	 *
	 * @since 4.2.0
	 *
	 * @param int             $id      The entry ID.
	 * @param WP_REST_Request $request The request.
	 * @return GP_Glossary_Entry|WP_Error The saved entry, or an error.
	 */
	protected function save_entry_changes( $id, $request ) {
		$entry = GP::$glossary_entry->get( $id );

		if ( ! $entry ) {
			return $this->not_found_error(
				'glossary_entry',
				__( 'Invalid glossary entry ID.', 'glotpress' )
			);
		}

		$before = clone $entry;

		foreach ( array( 'term', 'translation', 'part_of_speech', 'comment' ) as $field ) {
			if ( null !== $request->get_param( $field ) ) {
				$entry->$field = (string) $request->get_param( $field );
			}
		}

		$entry->last_edited_by = get_current_user_id();
		$entry->set_fields( $entry->fields() );

		if ( ! $entry->validate() ) {
			return gp_rest_error( 'rest_invalid_param', __( 'Invalid glossary entry.', 'glotpress' ) );
		}

		if ( $entry->find_duplicate() ) {
			return gp_rest_error( 'glotpress_duplicate_glossary_entry', __( 'Identical glossary entry already exists.', 'glotpress' ) );
		}

		$saved = $entry->save();

		if ( ! $saved || ! $this->is_stored( $before, $entry ) ) {
			return gp_rest_error(
				'glotpress_glossary_entry_storage_failed',
				__( 'Error in saving glossary entry!', 'glotpress' )
			);
		}

		return $entry;
	}

	/**
	 * Deletes a glossary entry.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function delete_item( $request ) {
		$entry = GP::$glossary_entry->get( (int) $request->get_param( 'id' ) );

		if ( ! $entry ) {
			return $this->not_found_error(
				'glossary_entry',
				__( 'Invalid glossary entry ID.', 'glotpress' )
			);
		}

		if ( ! $entry->delete() ) {
			return gp_rest_error(
				'glotpress_glossary_entry_storage_failed',
				__( 'Error in deleting glossary entry!', 'glotpress' )
			);

		}

		return new WP_REST_Response( null, 204 );
	}

	/**
	 * Retrieves the arguments of the JSON import endpoint.
	 *
	 * @since 4.2.0
	 *
	 * @return array The arguments.
	 */
	public function get_import_params() {
		return array(
			'glossary_id' => $this->get_glossary_id_param(),
			'content'     => array(
				'description'       => __( 'The CSV text: a header row, then one entry per row — term, translation, part of speech, comment.', 'glotpress' ),
				'type'              => 'string',
				'required'          => true,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
		);
	}

	/**
	 * Retrieves the arguments of the file import endpoint.
	 *
	 * The uploaded file is validated in the callback: WordPress does not merge multipart
	 * fields into the body parameters, so the `file` argument is checked against
	 * `get_file_params()` explicitly.
	 *
	 * @since 4.2.0
	 *
	 * @return array The arguments.
	 */
	public function get_import_file_params() {
		return array(
			'glossary_id' => $this->get_glossary_id_param(),
		);
	}

	/**
	 * Retrieves the shared glossary_id argument of the export endpoints.
	 *
	 * @since 4.2.0
	 *
	 * @return array The argument.
	 */
	public function get_glossary_id_params() {
		return array(
			'glossary_id' => $this->get_glossary_id_param(),
		);
	}

	/**
	 * Builds the glossary_id argument definition.
	 *
	 * @since 4.2.0
	 *
	 * @return array The argument.
	 */
	protected function get_glossary_id_param() {
		return array(
			'description'       => __( 'Unique identifier for the glossary.', 'glotpress' ),
			'type'              => 'integer',
			'minimum'           => 1,
			'required'          => true,
			'sanitize_callback' => 'rest_sanitize_request_arg',
			'validate_callback' => 'rest_validate_request_arg',
		);
	}

	/**
	 * Imports glossary entries from CSV text in the request body.
	 *
	 * The parser is the one the legacy import screen runs, `GP_Glossary_Entry::import_entries_from_csv()`,
	 * so a CSV file behaves identically wherever it enters GlotPress.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function import_items( $request ) {
		$glossary = GP::$glossary->get( (int) $request->get_param( 'glossary_id' ) );

		if ( ! $glossary ) {
			return $this->not_found_error(
				'glossary',
				__( 'Invalid glossary ID.', 'glotpress' )
			);
		}

		$set = GP::$translation_set->get( (int) $glossary->translation_set_id );

		if ( ! $set ) {
			return $this->not_found_error(
				'glossary',
				__( 'Invalid glossary ID.', 'glotpress' )
			);
		}

		// The request's CSV text goes through a temp file, like the legacy import's upload.
		return $this->with_temp_file(
			(string) $request->get_param( 'content' ),
			function ( $file ) use ( $glossary, $set ) {
				return $this->import_from_csv_file( $file, $glossary, $set );
			},
			'glotpress_glossary_entry_storage_failed',
			__( 'Error in reading glossary entries!', 'glotpress' ),
			'gp-glossary-import'
		);
	}

	/**
	 * Imports glossary entries from an uploaded CSV file.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function import_items_from_file( $request ) {
		$glossary = GP::$glossary->get( (int) $request->get_param( 'glossary_id' ) );

		if ( ! $glossary ) {
			return $this->not_found_error(
				'glossary',
				__( 'Invalid glossary ID.', 'glotpress' )
			);
		}

		$set = GP::$translation_set->get( (int) $glossary->translation_set_id );

		if ( ! $set ) {
			return $this->not_found_error(
				'glossary',
				__( 'Invalid glossary ID.', 'glotpress' )
			);
		}

		$file = $this->validate_uploaded_file(
			$request,
			'file',
			__( 'The file argument is required and must be an uploaded CSV file.', 'glotpress' )
		);

		if ( is_wp_error( $file ) ) {
			return $file;
		}

		return $this->import_from_csv_file( $file['tmp_name'], $glossary, $set );
	}

	/**
	 * Runs the shared CSV importer and builds the import report.
	 *
	 * @since 4.2.0
	 *
	 * @param string             $file     The path of the CSV file.
	 * @param GP_Glossary        $glossary The glossary to import into.
	 * @param GP_Translation_Set $set The glossary's translation set.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	protected function import_from_csv_file( $file, $glossary, $set ) {
		// The lock of the other entry writes: the importer skips rows that already exist.
		$result = $this->with_lock(
			'glossary-entry:' . $glossary->id,
			static function () use ( $file, $glossary, $set ) {
				return GP::$glossary_entry->import_entries_from_csv( $file, (int) $glossary->id, $set->locale, get_current_user_id() );
			},
			'glotpress_glossary_entry_storage_failed'
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( null === $result ) {
			return gp_rest_error(
				'glotpress_import_failed',
				__( 'The CSV file could not be read.', 'glotpress' )
			);

		}

		if ( false === $result ) {
			return gp_rest_error(
				'glotpress_import_failed',
				__( 'Unexpected values in the CSV file header row.', 'glotpress' )
			);

		}

		// A row which could not be saved is reported along with the invalid ones, in file order.
		$rejected = array_merge( $result['invalid'], $result['failed'] );
		usort(
			$rejected,
			function ( $a, $b ) {
				return $a['row'] - $b['row'];
			}
		);

		$errors = array();
		foreach ( $rejected as $invalid_entry ) {
			$errors[] = array(
				'term' => '' === $invalid_entry['term'] ? null : (string) $invalid_entry['term'],
				'row'  => (int) $invalid_entry['row'],
			);
		}

		return rest_ensure_response(
			array(
				'glossary_id' => (int) $glossary->id,
				'imported'    => (int) $result['added'],
				'invalid'     => count( $rejected ),
				'existing'    => (int) $result['existing'],
				'errors'      => $errors,
			)
		);
	}

	/**
	 * Returns every entry of a glossary, ordered by term.
	 *
	 * An export is a whole glossary, so the list is not paginated.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function export_items( $request ) {
		$glossary = GP::$glossary->get( (int) $request->get_param( 'glossary_id' ) );

		if ( ! $glossary ) {
			return $this->not_found_error(
				'glossary',
				__( 'Invalid glossary ID.', 'glotpress' )
			);
		}

		$data = array();

		foreach ( GP::$glossary_entry->by_glossary_id( $glossary->id ) as $entry ) {
			$data[] = $this->prepare_response_for_collection(
				$this->prepare_item_for_response( $entry, $request )
			);
		}

		return rest_ensure_response( $data );
	}

	/**
	 * Returns the URL of the CSV download route for a glossary.
	 *
	 * The download itself is the legacy non-REST route, which stays alive: the REST response
	 * is JSON, and the client follows the URL to fetch the file.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function export_file_item( $request ) {
		$glossary = GP::$glossary->get( (int) $request->get_param( 'glossary_id' ) );

		if ( ! $glossary ) {
			return $this->not_found_error(
				'glossary',
				__( 'Invalid glossary ID.', 'glotpress' )
			);
		}

		$set = GP::$translation_set->get( (int) $glossary->translation_set_id );

		if ( ! $set ) {
			return $this->not_found_error(
				'glossary',
				__( 'Invalid glossary ID.', 'glotpress' )
			);
		}

		if ( (int) $set->project_id > 0 ) {
			$project = $this->get_project_or_error( $set->project_id );

			if ( is_wp_error( $project ) ) {
				return $project;
			}

			$url      = $this->absolute_url( gp_url_join( gp_url_project_locale( $project->path, $set->locale, $set->slug ), array( 'glossary', '-export' ) ) );
			$filename = sprintf( '%s-%s-glossary.csv', str_replace( '/', '-', $project->path ), $set->locale );
		} else {
			// A locale glossary exports through the languages route.
			$url      = $this->absolute_url( gp_url( gp_url_join( 'languages', $set->locale, $set->slug, 'glossary', '-export' ) ) );
			$filename = sprintf( '%s-glossary.csv', $set->locale );
		}

		return $this->export_file_response( $url, 'csv', $filename );
	}

	/**
	 * Retrieves the import report schema.
	 *
	 * @since 4.2.0
	 *
	 * @return array The schema.
	 */
	public function get_import_report_schema() {
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'glotpress_glossary_entry_import_report',
			'type'       => 'object',
			'properties' => array(
				'glossary_id' => array(
					'description' => __( 'The glossary the entries were imported into.', 'glotpress' ),
					'type'        => 'integer',
				),
				'imported'    => array(
					'description' => __( 'The number of entries added.', 'glotpress' ),
					'type'        => 'integer',
				),
				'invalid'     => array(
					'description' => __( 'The number of rows skipped because they are invalid.', 'glotpress' ),
					'type'        => 'integer',
				),
				'existing'    => array(
					'description' => __( 'The number of rows skipped because identical entries exist.', 'glotpress' ),
					'type'        => 'integer',
				),
				'errors'      => array(
					'description' => __( 'The invalid rows, as `term` (null when blank) and `row` (the row number in the file).', 'glotpress' ),
					'type'        => 'array',
				),
			),
		);
	}

	/**
	 * Retrieves the export download schema.
	 *
	 * @since 4.2.0
	 *
	 * @return array The schema.
	 */
	public function get_export_file_schema() {
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'glotpress_glossary_entry_export_file',
			'type'       => 'object',
			'properties' => array(
				'url'      => array(
					'description' => __( 'The URL of the CSV download route.', 'glotpress' ),
					'type'        => 'string',
					'format'      => 'uri',
				),
				'format'   => array(
					'description' => __( 'The file format of the download.', 'glotpress' ),
					'type'        => 'string',
				),
				'filename' => array(
					'description' => __( 'The file name of the download.', 'glotpress' ),
					'type'        => 'string',
				),
			),
		);
	}

	/**
	 * Prepares a glossary entry for the response.
	 *
	 * The editor-only fields (`last_edited_by`, `user_login`, `user_display_name`) are not
	 * exposed: they add no value to a read-only glossary and would disclose who edited what.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Glossary_Entry $item    The glossary entry.
	 * @param WP_REST_Request   $request The request.
	 * @return WP_REST_Response The response.
	 */
	public function prepare_item_for_response( $item, $request ) {
		$data = array(
			'id'             => (int) $item->id,
			'glossary_id'    => (int) $item->glossary_id,
			'term'           => (string) $item->term,
			'part_of_speech' => (string) $item->part_of_speech,
			'translation'    => (string) $item->translation,
			'comment'        => (string) $item->comment,
			'date_modified'  => null === $item->date_modified ? null : (string) $item->date_modified,
		);

		$data = $this->add_additional_fields_to_object( $data, $request, 'glotpress_glossary_entry' );

		$response = rest_ensure_response( $data );

		$response->add_link(
			'self',
			rest_url( trailingslashit( $this->namespace ) . $this->rest_base . '/' . $data['id'] )
		);

		$response->add_link(
			'collection',
			rest_url( trailingslashit( $this->namespace ) . $this->rest_base )
		);

		$response->add_link(
			'up',
			rest_url( trailingslashit( $this->namespace ) . 'glossaries/' . $data['glossary_id'] )
		);

		return $response;
	}

	/**
	 * Retrieves the glossary entry schema.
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
			'title'      => 'glotpress_glossary_entry',
			'type'       => 'object',
			'properties' => array(
				'id'             => array(
					'description' => __( 'Unique identifier for the glossary entry.', 'glotpress' ),
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'glossary_id'    => array(
					'description' => __( 'ID of the glossary the entry belongs to.', 'glotpress' ),
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'term'           => array(
					'description' => __( 'Glossary term.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'part_of_speech' => array(
					'description' => __( 'Part of speech of the term.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'translation'    => array(
					'description' => __( 'Translation of the term.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'comment'        => array(
					'description' => __( 'Comment about the term.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'date_modified'  => array(
					'description' => __( 'Date the entry was last modified.', 'glotpress' ),
					'type'        => array( 'string', 'null' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
			),
		);

		return $this->add_additional_fields_schema( $this->schema );
	}
}
