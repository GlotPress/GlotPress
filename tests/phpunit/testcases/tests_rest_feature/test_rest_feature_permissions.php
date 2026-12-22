<?php
/**
 * Feature tests for the permission endpoints.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

/**
 * @group rest-feature
 */
class GP_Test_REST_Feature_Permissions extends GP_UnitTestCase_REST_Feature {

	public function test_an_administrator_lists_every_permission_with_nullable_objects() {
		$admin   = $this->factory->user->create_admin();
		$project = $this->factory->project->create();
		$this->user_with_permission( 'write', 'project', $project->id );

		$response = $this->request( 'GET /permissions', array( 'as' => $admin ) );

		$this->assertOutcome( 'GET /permissions', 200, '', $response );
		$this->assertSame( 2, $response['headers']['X-WP-Total'] );
		$this->assertNull( $response['body'][0]['object_type'] );
		$this->assertNull( $response['body'][0]['object_id'] );
		$this->assertSame( (string) $project->id, $response['body'][1]['object_id'] );
		$this->assertArrayHasKey( 'self', $response['body'][0]['_links'] );
	}

	public function test_a_project_writer_lists_the_rows_of_the_project_only() {
		list( $project, $writer ) = $this->project_with_writer();
		$set                      = $this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'locale'     => 'de',
			)
		);
		$validator                = $this->validator_of( $set );
		$this->user_with_permission( 'write', 'project', $this->factory->project->create()->id );
		$this->factory->user->create_admin();

		$response = $this->request(
			'GET /permissions',
			array(
				'as'    => $writer,
				'query' => array( 'project_id' => (string) $project->id ),
			)
		);

		$this->assertOutcome( 'GET /permissions', 200, '', $response );
		$this->assertSame( array( $writer, $validator ), array_column( $response['body'], 'user_id' ) );
		$this->assertSame( 'project|locale|set-slug', $response['body'][1]['object_type'] );
		$this->assertSame( "{$project->id}|de|default", $response['body'][1]['object_id'] );
	}

	public function test_a_writer_of_the_parent_project_may_list_a_sub_project() {
		list( $project, $writer ) = $this->project_with_writer();
		$child                    = $this->factory->project->create( array( 'parent_project_id' => $project->id ) );

		$response = $this->request(
			'GET /permissions',
			array(
				'as'    => $writer,
				'query' => array( 'project_id' => (string) $child->id ),
			)
		);

		$this->assertOutcome( 'GET /permissions', 200, '', $response );
		$this->assertSame( array(), $response['body'] );
	}

	/**
	 * @dataProvider data_filters
	 *
	 * @param string $filter The argument.
	 */
	public function test_each_filter_narrows_the_list( $filter ) {
		$admin   = $this->factory->user->create_admin();
		$project = $this->factory->project->create();
		$user    = $this->user_with_permission( 'write', 'project', $project->id );
		$values  = array(
			'user_id'     => (string) $user,
			'action'      => 'write',
			'object_type' => 'project',
			'object_id'   => (string) $project->id,
		);

		$response = $this->request(
			'GET /permissions',
			array(
				'as'    => $admin,
				'query' => array( $filter => $values[ $filter ] ),
			)
		);

		$this->assertOutcome( 'GET /permissions', 200, '', $response );
		$this->assertSame( array( $user ), array_column( $response['body'], 'user_id' ) );
		$this->assertSame( 1, $response['headers']['X-WP-Total'] );
	}

	public function data_filters() {
		return array(
			'user_id'     => array( 'user_id' ),
			'action'      => array( 'action' ),
			'object_type' => array( 'object_type' ),
			'object_id'   => array( 'object_id' ),
		);
	}

	public function test_the_list_is_paginated() {
		$admin = $this->factory->user->create_admin();
		$this->user_with_permission( 'write' );
		$this->user_with_permission( 'read' );

		$response = $this->request(
			'GET /permissions',
			array(
				'as'    => $admin,
				'query' => array(
					'per_page' => '1',
					'page'     => '2',
				),
			)
		);

		$this->assertOutcome( 'GET /permissions', 200, '', $response );
		$this->assertCount( 1, $response['body'] );
		$this->assertSame( 3, $response['headers']['X-WP-Total'] );
		$this->assertSame( 3, $response['headers']['X-WP-TotalPages'] );
		foreach ( array( 'first', 'prev', 'next', 'last' ) as $rel ) {
			$this->assertStringContainsString( "rel=\"{$rel}\"", $response['headers']['Link'] );
		}

		$response = $this->request(
			'GET /permissions',
			array(
				'as'    => $admin,
				'query' => array(
					'per_page' => '1',
					'offset'   => '1',
				),
			)
		);

		$this->assertOutcome( 'GET /permissions', 200, '', $response );
		$this->assertCount( 1, $response['body'] );
		// WordPress always sends a Link to the API root; only the pagination relations matter.
		foreach ( array( 'first', 'prev', 'next', 'last' ) as $rel ) {
			$this->assertStringNotContainsString( "rel=\"{$rel}\"", isset( $response['headers']['Link'] ) ? $response['headers']['Link'] : '' );
		}
	}

	public function test_listing_refuses_page_with_offset() {
		$response = $this->request(
			'GET /permissions',
			array(
				'as'    => $this->factory->user->create_admin(),
				'query' => array(
					'page'   => '1',
					'offset' => '1',
				),
			)
		);

		$this->assertOutcome( 'GET /permissions', 400, 'glotpress_invalid_pagination', $response );
	}

	/**
	 * @dataProvider data_invalid_queries
	 *
	 * @param array $query The query.
	 */
	public function test_listing_refuses_an_invalid_argument( $query ) {
		$response = $this->request(
			'GET /permissions',
			array(
				'as'    => $this->factory->user->create_admin(),
				'query' => $query,
			)
		);

		$this->assertOutcome( 'GET /permissions', 400, 'rest_invalid_param', $response );
	}

	public function data_invalid_queries() {
		return array(
			'per_page too high'    => array( array( 'per_page' => '101' ) ),
			'user_id zero'         => array( array( 'user_id' => '0' ) ),
			'user_id not a number' => array( array( 'user_id' => 'me' ) ),
			'unknown action'       => array( array( 'action' => 'fly' ) ),
			'project_id zero'      => array( array( 'project_id' => '0' ) ),
			'project_id text'      => array( array( 'project_id' => 'abc' ) ),
		);
	}

	public function test_listing_requires_a_login() {
		$response = $this->request( 'GET /permissions' );

		$this->assertOutcome( 'GET /permissions', 401, 'rest_forbidden', $response );
	}

	public function test_listing_everything_needs_the_admin_right() {
		list( , $writer ) = $this->project_with_writer();

		foreach ( array( $this->factory->user->create(), $writer ) as $user ) {
			$response = $this->request( 'GET /permissions', array( 'as' => $user ) );

			$this->assertOutcome( 'GET /permissions', 403, 'glotpress_forbidden', $response );
		}
	}

	public function test_listing_a_project_needs_the_write_right_on_it() {
		list( $project )  = $this->project_with_writer();
		list( , $writer ) = $this->project_with_writer();
		$set              = $this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'locale'     => 'de',
			)
		);

		foreach ( array( $this->factory->user->create(), $writer, $this->validator_of( $set ) ) as $user ) {
			$response = $this->request(
				'GET /permissions',
				array(
					'as'    => $user,
					'query' => array( 'project_id' => (string) $project->id ),
				)
			);

			$this->assertOutcome( 'GET /permissions', 403, 'glotpress_forbidden', $response );
		}
	}

	public function test_listing_a_missing_project_is_not_found() {
		$response = $this->request(
			'GET /permissions',
			array(
				'as'    => $this->factory->user->create_admin(),
				'query' => array( 'project_id' => '999999' ),
			)
		);

		$this->assertOutcome( 'GET /permissions', 404, 'glotpress_project_not_found', $response );
	}

	/**
	 * @dataProvider data_actions
	 *
	 * @param string $action The action.
	 */
	public function test_an_administrator_grants_each_action_globally( $action ) {
		$user = $this->factory->user->create();

		$response = $this->grant(
			$this->factory->user->create_admin(),
			array(
				'user_id' => $user,
				'action'  => $action,
			)
		);

		$this->assertOutcome( 'POST /permissions', 201, '', $response );
		$this->assertSame( $action, $response['body']['action'] );
		$this->assertNull( $response['body']['object_type'] );
		$this->assertNull( $response['body']['object_id'] );
		$this->assertStringEndsWith( '/permissions/' . $response['body']['id'], $response['headers']['Location'] );
		$this->assertSame( (string) $user, (string) GP::$permission->get( $response['body']['id'] )->user_id );
	}

	public function data_actions() {
		$cases = array();

		foreach ( array( 'read', 'write', 'approve', 'delete', 'edit', 'import-waiting', 'admin' ) as $action ) {
			$cases[ $action ] = array( $action );
		}

		return $cases;
	}

	/**
	 * @dataProvider data_scoped_grants
	 *
	 * @param string $action      The action.
	 * @param string $object_type The object type.
	 * @param string $object_id   The object ID, with `%project%` and `%set%` placeholders.
	 */
	public function test_an_administrator_grants_a_scoped_permission( $action, $object_type, $object_id ) {
		$set       = $this->factory->translation_set->create_with_project( array( 'locale' => 'de' ) );
		$object_id = strtr(
			$object_id,
			array(
				'%project%' => $set->project_id,
				'%set%'     => $set->id,
			)
		);

		$response = $this->grant(
			$this->factory->user->create_admin(),
			array(
				'user_id'     => $this->factory->user->create(),
				'action'      => $action,
				'object_type' => $object_type,
				'object_id'   => $object_id,
			)
		);

		$this->assertOutcome( 'POST /permissions', 201, '', $response );
		$this->assertSame( $object_type, $response['body']['object_type'] );
		$this->assertSame( $object_id, GP::$permission->get( $response['body']['id'] )->object_id );
	}

	public function data_scoped_grants() {
		return array(
			'project'         => array( 'write', 'project', '%project%' ),
			'translation set' => array( 'approve', 'translation-set', '%set%' ),
			'validator'       => array( 'approve', 'project|locale|set-slug', '%project%|de|default' ),
		);
	}

	public function test_a_project_writer_appoints_a_validator() {
		list( $project, $writer ) = $this->project_with_writer();
		$user                     = $this->factory->user->create();

		$response = $this->grant( $writer, $this->validator_grant( $user, $project->id ) );

		$this->assertOutcome( 'POST /permissions', 201, '', $response );
		$this->assertSame( "{$project->id}|de|default", $response['body']['object_id'] );
	}

	public function test_a_global_and_a_scoped_grant_coexist() {
		$admin   = $this->factory->user->create_admin();
		$project = $this->factory->project->create();
		$user    = $this->user_with_permission( 'write' );

		$response = $this->grant(
			$admin,
			array(
				'user_id'     => $user,
				'action'      => 'write',
				'object_type' => 'project',
				'object_id'   => (string) $project->id,
			)
		);

		$this->assertOutcome( 'POST /permissions', 201, '', $response );
	}

	/**
	 * @dataProvider data_missing_arguments
	 *
	 * @param string $missing The argument left out.
	 */
	public function test_granting_requires_user_and_action( $missing ) {
		$admin = $this->factory->user->create_admin();
		$body  = array(
			'user_id' => $admin,
			'action'  => 'read',
		);
		unset( $body[ $missing ] );
		$before = $this->count_rows();

		$response = $this->grant( $admin, $body );

		$this->assertOutcome( 'POST /permissions', 400, 'rest_missing_callback_param', $response );
		$this->assertSame( $before, $this->count_rows() );
	}

	public function data_missing_arguments() {
		return array(
			'user_id' => array( 'user_id' ),
			'action'  => array( 'action' ),
		);
	}

	/**
	 * @dataProvider data_invalid_grants
	 *
	 * @param array $extra Arguments merged over a valid global grant; `%p%` and `%s%` are the project and set IDs.
	 */
	public function test_granting_refuses_an_invalid_argument( $extra ) {
		$set   = $this->factory->translation_set->create_with_project( array( 'locale' => 'de' ) );
		$admin = $this->factory->user->create_admin();
		foreach ( $extra as $key => $value ) {
			$extra[ $key ] = strtr(
				$value,
				array(
					'%p%' => $set->project_id,
					'%s%' => $set->id,
				)
			);
		}
		$before = $this->count_rows();

		$response = $this->grant(
			$admin,
			$extra + array(
				'user_id' => $admin,
				'action'  => 'approve',
			)
		);

		$this->assertOutcome( 'POST /permissions', 400, 'rest_invalid_param', $response );
		$this->assertSame( $before, $this->count_rows() );
	}

	public function data_invalid_grants() {
		$cases = array(
			'unknown action'           => array( array( 'action' => 'fly' ) ),
			'user_id zero'             => array( array( 'user_id' => '0' ) ),
			'type without id'          => array( array( 'object_type' => 'project' ) ),
			'id without type'          => array( array( 'object_id' => '%p%' ) ),
		);

		foreach ( array( 'project', 'translation-set', 'glossary' ) as $type ) {
			$cases[ "{$type} with an empty id" ] = array(
				array(
					'object_type' => $type,
					'object_id'   => '',
				),
			);
		}
		$cases['other type with id 0'] = array(
			array(
				'object_type' => 'glossary',
				'object_id'   => '0',
			),
		);

		$scopes = array(
			'two parts'          => '%p%|de',
			'four parts'         => '%p%|de|default|x',
			'empty locale'       => '%p%||default',
			'empty set slug'     => '%p%|de|',
			'text project'       => 'abc|de|default',
			'project with tail'  => '%p%abc|de|default',
			'project zero lead'  => '0%p%|de|default',
			'project zero'       => '0|de|default',
		);

		foreach ( $scopes as $name => $scope ) {
			$cases[ "validator scope: {$name}" ] = array(
				array(
					'object_type' => 'project|locale|set-slug',
					'object_id'   => $scope,
				),
			);
		}

		foreach ( array( 'project' => '%p%', 'translation-set' => '%s%' ) as $type => $id ) {
			foreach ( array( $id . 'abc', '0' . $id, '0' ) as $object_id ) {
				$cases[ "{$type} id {$object_id}" ] = array(
					array(
						'object_type' => $type,
						'object_id'   => $object_id,
					),
				);
			}
		}

		return $cases;
	}

	public function test_other_object_types_take_any_non_empty_id() {
		$response = $this->grant(
			$this->factory->user->create_admin(),
			array(
				'user_id'     => $this->factory->user->create(),
				'action'      => 'read',
				'object_type' => 'glossary',
				'object_id'   => '05abc',
			)
		);

		$this->assertOutcome( 'POST /permissions', 201, '', $response );
		$this->assertSame( '05abc', $response['body']['object_id'] );
	}

	/**
	 * @dataProvider data_non_canonical_project_parts
	 *
	 * @param string $part The project part, with `%p%` for the project ID.
	 */
	public function test_a_writer_may_not_send_a_non_canonical_project_part( $part ) {
		list( $project, $writer ) = $this->project_with_writer();
		$user                     = $this->factory->user->create();
		$body                     = $this->validator_grant( $user, str_replace( '%p%', $project->id, $part ) );
		$before                   = $this->count_rows();

		$response = $this->grant( $writer, $body );

		$this->assertOutcome( 'POST /permissions', 403, 'glotpress_forbidden', $response );
		$this->assertSame( $before, $this->count_rows() );
	}

	public function data_non_canonical_project_parts() {
		return array(
			'tail'      => array( '%p%abc' ),
			'zero lead' => array( '0%p%' ),
			'zero'      => array( '0' ),
		);
	}

	public function test_granting_requires_a_login() {
		$before = $this->count_rows();

		$response = $this->request(
			'POST /permissions',
			array(
				'json' => array(
					'user_id' => $this->factory->user->create(),
					'action'  => 'admin',
				),
			)
		);

		$this->assertOutcome( 'POST /permissions', 401, 'rest_forbidden', $response );
		$this->assertSame( $before, $this->count_rows() );
	}

	/**
	 * @dataProvider data_refused_grants
	 *
	 * @param string $caller Who asks: `plain`, `writer` or `validator`.
	 * @param string $action The action.
	 * @param string $type   The object type, or an empty string for a global grant.
	 * @param string $target `own` or `other` project.
	 */
	public function test_granting_needs_the_right_for_the_grant( $caller, $action, $type, $target ) {
		list( $project, $writer ) = $this->project_with_writer();
		$other                    = $this->factory->project->create();
		$set                      = $this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'locale'     => 'de',
			)
		);
		$callers                  = array(
			'plain'     => $this->factory->user->create(),
			'writer'    => $writer,
			'validator' => $this->validator_of( $set ),
		);
		$id                       = 'own' === $target ? $project->id : $other->id;
		$body                     = array(
			'user_id' => $callers['plain'],
			'action'  => $action,
		);
		if ( '' !== $type ) {
			$body['object_type'] = $type;
			$body['object_id']   = 'project' === $type ? (string) $id : "{$id}|de|default";
		}
		$before = $this->count_rows();

		$response = $this->grant( $callers[ $caller ], $body );

		$this->assertOutcome( 'POST /permissions', 403, 'glotpress_forbidden', $response );
		$this->assertSame( $before, $this->count_rows() );
	}

	public function data_refused_grants() {
		return array(
			'plain user, global'            => array( 'plain', 'admin', '', 'own' ),
			'plain user, validator'         => array( 'plain', 'approve', 'project|locale|set-slug', 'own' ),
			'writer, global'                => array( 'writer', 'approve', '', 'own' ),
			'writer, project write'         => array( 'writer', 'write', 'project', 'own' ),
			'writer, non-approve validator' => array( 'writer', 'write', 'project|locale|set-slug', 'own' ),
			'writer, another project'       => array( 'writer', 'approve', 'project|locale|set-slug', 'other' ),
			'validator, validator'          => array( 'validator', 'approve', 'project|locale|set-slug', 'own' ),
		);
	}

	public function test_granting_to_a_missing_user_is_not_found() {
		$response = $this->grant(
			$this->factory->user->create_admin(),
			array(
				'user_id' => 999999,
				'action'  => 'read',
			)
		);

		$this->assertOutcome( 'POST /permissions', 404, 'glotpress_user_not_found', $response );
	}

	/**
	 * @dataProvider data_missing_projects
	 *
	 * @param string $type The object type.
	 * @param string $id   The object ID.
	 */
	public function test_granting_on_a_missing_project_is_not_found( $type, $id ) {
		$admin  = $this->factory->user->create_admin();
		$before = $this->count_rows();

		$response = $this->grant(
			$admin,
			array(
				'user_id'     => $admin,
				'action'      => 'approve',
				'object_type' => $type,
				'object_id'   => $id,
			)
		);

		$this->assertOutcome( 'POST /permissions', 404, 'glotpress_project_not_found', $response );
		$this->assertSame( $before, $this->count_rows() );
	}

	public function data_missing_projects() {
		return array(
			'project'   => array( 'project', '999999' ),
			'validator' => array( 'project|locale|set-slug', '999999|de|default' ),
		);
	}

	public function test_granting_on_a_missing_set_is_not_found() {
		$admin = $this->factory->user->create_admin();

		$response = $this->grant(
			$admin,
			array(
				'user_id'     => $admin,
				'action'      => 'approve',
				'object_type' => 'translation-set',
				'object_id'   => '999999',
			)
		);

		$this->assertOutcome( 'POST /permissions', 404, 'glotpress_translation_set_not_found', $response );
	}

	public function test_granting_the_same_permission_twice_conflicts() {
		list( $project, $writer ) = $this->project_with_writer();
		$body                     = $this->validator_grant( $this->factory->user->create(), $project->id );
		$this->grant( $writer, $body );
		$before = $this->count_rows();

		$response = $this->grant( $writer, $body );

		$this->assertOutcome( 'POST /permissions', 409, 'glotpress_duplicate_permission', $response );
		$this->assertSame( $before, $this->count_rows() );
	}

	/**
	 * @dataProvider data_failing_grant_queries
	 *
	 * @param string $pattern The queries to fail.
	 */
	public function test_granting_reports_a_storage_failure( $pattern ) {
		$admin = $this->factory->user->create_admin();
		$this->application_password( $admin );
		$before = $this->count_rows();

		$response = $this->with_failing_queries(
			$pattern,
			function () use ( $admin ) {
				return $this->grant(
					$admin,
					array(
						'user_id' => $admin,
						'action'  => 'read',
					)
				);
			}
		);

		$this->assertOutcome( 'POST /permissions', 500, 'glotpress_permission_storage_failed', $response );
		$this->assertSame( $before, $this->count_rows() );
	}

	public function data_failing_grant_queries() {
		return array(
			'insert'          => array( '/^\s*INSERT INTO\s+`?\w*gp_permissions\b/' ),
			'duplicate check' => array( '/^\s*SELECT \* FROM\s+`?\w*gp_permissions\b.*action`? = \'read\'.*object_type`? IS NULL.*/s' ),
		);
	}

	public function test_granting_while_another_request_holds_the_lock_is_a_storage_failure() {
		$admin = $this->factory->user->create_admin();
		$this->application_password( $admin );
		$before = $this->count_rows();

		$response = $this->with_busy_lock(
			function () use ( $admin ) {
				return $this->grant(
					$admin,
					array(
						'user_id' => $admin,
						'action'  => 'read',
					)
				);
			}
		);

		$this->assertOutcome( 'POST /permissions', 500, 'glotpress_permission_storage_failed', $response );
		$this->assertSame( $before, $this->count_rows() );
	}

	public function test_an_administrator_revokes_any_permission() {
		list( $project, $writer ) = $this->project_with_writer();
		$row                      = GP::$permission->find_one( array( 'user_id' => $writer ) );

		$response = $this->revoke( $this->factory->user->create_admin(), $row->id );

		$this->assertOutcome( 'DELETE /permissions/{id}', 204, '', $response );
		$this->assertFalse( (bool) GP::$permission->get( $row->id ) );
	}

	public function test_a_project_writer_revokes_a_validator() {
		list( $project, $writer ) = $this->project_with_writer();
		$row                      = $this->validator_row( $project );

		$response = $this->revoke( $writer, $row->id );

		$this->assertOutcome( 'DELETE /permissions/{id}', 204, '', $response );
		$this->assertFalse( (bool) GP::$permission->get( $row->id ) );
	}

	public function test_revoking_requires_a_login() {
		$row = $this->validator_row( $this->factory->project->create() );

		$response = $this->request( "DELETE /permissions/{$row->id}" );

		$this->assertOutcome( 'DELETE /permissions/{id}', 401, 'rest_forbidden', $response );
		$this->assertNotEmpty( GP::$permission->get( $row->id ) );
	}

	public function test_a_writer_may_not_revoke_a_row_it_can_see() {
		list( $project, $writer ) = $this->project_with_writer();
		$row                      = GP::$permission->find_one( array( 'user_id' => $this->user_with_permission( 'write', 'project', $project->id ) ) );

		$response = $this->revoke( $writer, $row->id );

		$this->assertOutcome( 'DELETE /permissions/{id}', 403, 'glotpress_forbidden', $response );
		$this->assertNotEmpty( GP::$permission->get( $row->id ) );
	}

	public function test_revoking_a_missing_permission_is_not_found() {
		$response = $this->revoke( $this->factory->user->create_admin(), 999999 );

		$this->assertOutcome( 'DELETE /permissions/{id}', 404, 'glotpress_permission_not_found', $response );
	}

	public function test_a_row_the_caller_cannot_list_looks_missing() {
		$project          = $this->factory->project->create();
		$row              = $this->validator_row( $project );
		list( , $writer ) = $this->project_with_writer();

		foreach ( array( $this->factory->user->create(), (int) $row->user_id, $writer ) as $user ) {
			$response = $this->revoke( $user, $row->id );

			$this->assertOutcome( 'DELETE /permissions/{id}', 404, 'glotpress_permission_not_found', $response );
		}
		$this->assertNotEmpty( GP::$permission->get( $row->id ) );
	}

	public function test_revoking_reports_a_storage_failure() {
		$admin = $this->factory->user->create_admin();
		$row   = $this->validator_row( $this->factory->project->create() );
		$this->application_password( $admin );

		$response = $this->with_failing_queries(
			'/^\s*DELETE FROM\s+`?\w*gp_permissions\b/',
			function () use ( $admin, $row ) {
				return $this->revoke( $admin, $row->id );
			}
		);

		$this->assertOutcome( 'DELETE /permissions/{id}', 500, 'glotpress_permission_storage_failed', $response );
		$this->assertNotEmpty( GP::$permission->get( $row->id ) );
	}

	private function project_with_writer() {
		$project = $this->factory->project->create();

		return array( $project, $this->user_with_permission( 'write', 'project', $project->id ) );
	}

	private function validator_row( $project ) {
		$user = $this->user_with_permission( 'approve', 'project|locale|set-slug', "{$project->id}|de|default" );

		return GP::$permission->find_one( array( 'user_id' => $user ) );
	}

	private function validator_grant( $user, $project_id ) {
		return array(
			'user_id'     => $user,
			'action'      => 'approve',
			'object_type' => 'project|locale|set-slug',
			'object_id'   => "{$project_id}|de|default",
		);
	}

	private function grant( $caller, $body ) {
		return $this->request(
			'POST /permissions',
			array(
				'as'   => $caller,
				'json' => $body,
			)
		);
	}

	private function revoke( $caller, $id ) {
		return $this->request( "DELETE /permissions/{$id}", array( 'as' => $caller ) );
	}

	private function with_busy_lock( callable $request ) {
		$busy = static function ( $query ) {
			return false !== strpos( $query, 'GET_LOCK' ) ? 'SELECT 0' : $query;
		};
		add_filter( 'query', $busy, PHP_INT_MAX );

		try {
			return $request();
		} finally {
			remove_filter( 'query', $busy, PHP_INT_MAX );
		}
	}

	private function count_rows() {
		global $wpdb;

		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->gp_permissions}" );
	}
}
