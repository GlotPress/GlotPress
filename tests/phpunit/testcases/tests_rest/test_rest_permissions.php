<?php
/**
 * Tests for the REST API permissions endpoints.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

/**
 * @covers GP_REST_Permissions_Controller
 */
class GP_Test_REST_Permissions_Controller extends GP_UnitTestCase_REST {

	/**
	 * Creates a user with the write right on the given projects and makes them the
	 * current one.
	 *
	 * @param int[] $project_ids The projects the user may write to.
	 * @return int The user ID.
	 */
	private function act_as_writer_of( $project_ids ) {
		$user_id = $this->factory->user->create();

		foreach ( (array) $project_ids as $project_id ) {
			GP::$permission->create(
				array(
					'user_id'     => $user_id,
					'action'      => 'write',
					'object_type' => 'project',
					'object_id'   => $project_id,
				)
			);
		}

		wp_set_current_user( $user_id );

		return $user_id;
	}

	/**
	 * Creates a GlotPress admin and makes them the current user.
	 *
	 * @return int The user ID.
	 */
	private function act_as_admin() {
		$user_id = $this->factory->user->create_admin();
		wp_set_current_user( $user_id );

		return $user_id;
	}

	/**
	 * An administrator lists every permission.
	 */
	public function test_get_items_returns_every_permission_for_an_admin() {
		$grantee = $this->factory->user->create();

		GP::$permission->create(
			array(
				'user_id'     => $grantee,
				'action'      => 'write',
				'object_type' => 'project',
				'object_id'   => '5',
			)
		);

		$this->act_as_admin();

		$response = $this->dispatch( 'GET', '/permissions' );

		$this->assertStatus( 200, $response );
		$this->assertNotEmpty( $response->get_data() );

		// Every permission row is listed, including the admin's own.
		$ids = wp_list_pluck( $response->get_data(), 'id' );
		$this->assertNotEmpty( $ids );
	}

	/**
	 * The filters narrow the collection.
	 */
	public function test_get_items_filters_the_collection() {
		$grantee = $this->factory->user->create();

		$wanted = GP::$permission->create(
			array(
				'user_id'     => $grantee,
				'action'      => 'write',
				'object_type' => 'project',
				'object_id'   => '5',
			)
		);
		GP::$permission->create(
			array(
				'user_id'     => $grantee,
				'action'      => 'approve',
				'object_type' => 'project',
				'object_id'   => '5',
			)
		);

		$this->act_as_admin();

		$data = $this->dispatch( 'GET', '/permissions', array( 'action' => 'write' ) )->get_data();

		$this->assertContains( (int) $wanted->id, wp_list_pluck( $data, 'id' ) );
		foreach ( $data as $permission ) {
			$this->assertSame( 'write', $permission['action'] );
		}

		$data = $this->dispatch( 'GET', '/permissions', array( 'user_id' => $grantee ) )->get_data();

		$this->assertNotEmpty( $data );
		foreach ( $data as $permission ) {
			$this->assertSame( $grantee, $permission['user_id'] );
		}
	}

	/**
	 * The collection paginates through the RFC 5988 Link header, and the links keep the
	 * filters of the request.
	 */
	public function test_get_items_sends_the_link_header() {
		$grantee = $this->factory->user->create();

		GP::$permission->create(
			array(
				'user_id'     => $grantee,
				'action'      => 'write',
				'object_type' => 'project',
				'object_id'   => '1',
			)
		);
		GP::$permission->create(
			array(
				'user_id'     => $grantee,
				'action'      => 'approve',
				'object_type' => 'project',
				'object_id'   => '2',
			)
		);

		$this->act_as_admin();

		$response = $this->dispatch( 'GET', '/permissions', array( 'per_page' => 1, 'user_id' => $grantee ) );
		$headers  = $response->get_headers();

		$this->assertSame( 2, (int) $headers['X-WP-Total'] );

		$link = $headers['Link'];

		$this->assertStringContainsString( '/glotpress/v1/permissions?', $link );
		$this->assertStringContainsString( 'user_id', $link );
		$this->assertStringContainsString( 'page=2', $link );
		$this->assertStringContainsString( 'rel="next"', $link );
		$this->assertStringContainsString( 'rel="last"', $link );
	}

	/**
	 * The object_type and object_id filters narrow the collection to one object's rows.
	 */
	public function test_get_items_filters_by_object_type_and_object_id() {
		$grantee = $this->factory->user->create();

		$wanted = GP::$permission->create(
			array(
				'user_id'     => $grantee,
				'action'      => 'write',
				'object_type' => 'project',
				'object_id'   => '5',
			)
		);

		// A different object id, and a different object type, never leak in.
		GP::$permission->create(
			array(
				'user_id'     => $grantee,
				'action'      => 'write',
				'object_type' => 'project',
				'object_id'   => '6',
			)
		);
		GP::$validator_permission->create(
			array(
				'user_id'     => $grantee,
				'action'      => 'approve',
				'project_id'  => 7,
				'locale_slug' => 'de',
				'set_slug'    => 'default',
			)
		);

		$this->act_as_admin();

		$data = $this->dispatch( 'GET', '/permissions', array( 'object_type' => 'project', 'object_id' => '5' ) )->get_data();

		$this->assertContains( (int) $wanted->id, wp_list_pluck( $data, 'id' ) );
		foreach ( $data as $permission ) {
			$this->assertSame( 'project', $permission['object_type'] );
			$this->assertSame( '5', (string) $permission['object_id'] );
		}
	}

	/**
	 * The project filter returns the project's rows and its validator rows.
	 */
	public function test_get_items_project_filter_returns_the_projects_rows() {
		$grantee = $this->factory->user->create();

		$project = $this->factory->project->create();
		$other   = $this->factory->project->create();

		$wanted = GP::$permission->create(
			array(
				'user_id'     => $grantee,
				'action'      => 'write',
				'object_type' => 'project',
				'object_id'   => (string) $project->id,
			)
		);
		$validator = GP::$validator_permission->create(
			array(
				'user_id'     => $grantee,
				'action'      => 'approve',
				'project_id'  => $project->id,
				'locale_slug' => 'de',
				'set_slug'    => 'default',
			)
		);

		// Rows of another project never leak in.
		GP::$permission->create(
			array(
				'user_id'     => $grantee,
				'action'      => 'write',
				'object_type' => 'project',
				'object_id'   => (string) $other->id,
			)
		);

		$this->act_as_admin();

		$data = $this->dispatch( 'GET', '/permissions', array( 'project_id' => $project->id ) )->get_data();

		$ids = wp_list_pluck( $data, 'id' );

		$this->assertContains( (int) $wanted->id, $ids );
		$this->assertContains( (int) $validator->id, $ids );
		$this->assertCount( 2, $ids );
	}

	/**
	 * A project writer may list their project's permissions.
	 */
	public function test_get_items_project_filter_allows_project_writers() {
		$project = $this->factory->project->create();

		$this->act_as_writer_of( array( $project->id ) );

		$response = $this->dispatch( 'GET', '/permissions', array( 'project_id' => $project->id ) );

		$this->assertStatus( 200, $response );
	}

	/**
	 * Sad path: a writer of one project may not list another project's permissions.
	 */
	public function test_get_items_project_filter_forbids_other_writers() {
		$project = $this->factory->project->create();
		$other   = $this->factory->project->create();

		$this->act_as_writer_of( array( $other->id ) );

		$response = $this->dispatch( 'GET', '/permissions', array( 'project_id' => $project->id ) );

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: without a project the list needs the admin right.
	 */
	public function test_get_items_requires_admin_without_a_project() {
		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch( 'GET', '/permissions' );

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: anonymous callers may not list.
	 */
	public function test_get_items_requires_authentication() {
		$response = $this->dispatch( 'GET', '/permissions' );

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_forbidden', $response );
	}

	/**
	 * Sad path: an unknown project is a 404.
	 */
	public function test_get_items_unknown_project_returns_not_found() {
		$this->act_as_admin();

		$response = $this->dispatch( 'GET', '/permissions', array( 'project_id' => 999999 ) );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_project_not_found', $response );
	}

	/**
	 * An administrator grants a project permission.
	 */
	public function test_post_item_grants_a_project_permission_as_an_admin() {
		$grantee = $this->factory->user->create();
		$project = $this->factory->project->create();

		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/permissions',
			array(
				'user_id'     => $grantee,
				'action'      => 'write',
				'object_type' => 'project',
				'object_id'   => (string) $project->id,
			)
		);

		$this->assertStatus( 201, $response );
		$this->assertStringEndsWith( '/permissions/' . $response->get_data()['id'], $response->get_headers()['Location'] );

		$data = $response->get_data();

		$this->assertSame( $grantee, $data['user_id'] );
		$this->assertSame( 'write', $data['action'] );
		$this->assertSame( 'project', $data['object_type'] );
		$this->assertSame( (string) $project->id, $data['object_id'] );

		// The grant works through the permission model.
		wp_set_current_user( $grantee );
		$this->assertTrue( GP::$permission->current_user_can( 'write', 'project', (int) $project->id ) );
	}

	/**
	 * Sad path: an object type without an object ID is refused.
	 */
	public function test_post_item_rejects_an_object_type_without_an_object_id() {
		$grantee = $this->factory->user->create();

		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/permissions',
			array(
				'user_id'     => $grantee,
				'action'      => 'write',
				'object_type' => 'project',
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: an object ID without an object type is refused.
	 */
	public function test_post_item_rejects_an_object_id_without_an_object_type() {
		$grantee = $this->factory->user->create();
		$project = $this->factory->project->create();

		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/permissions',
			array(
				'user_id'   => $grantee,
				'action'    => 'write',
				'object_id' => (string) $project->id,
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * A project writer grants a validator permission for their project.
	 */
	public function test_post_item_grants_a_validator_permission_as_a_project_writer() {
		$grantee = $this->factory->user->create();
		$project = $this->factory->project->create();
		$set     = $this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'locale'     => 'de',
			)
		);

		$this->act_as_writer_of( array( $project->id ) );

		$response = $this->dispatch(
			'POST',
			'/permissions',
			array(
				'user_id'     => $grantee,
				'action'      => 'approve',
				'object_type' => 'project|locale|set-slug',
				'object_id'   => $project->id . '|de|default',
			)
		);

		$this->assertStatus( 201, $response );

		// The grant works through the permission model.
		wp_set_current_user( $grantee );
		$this->assertTrue( GP::$permission->current_user_can( 'approve', 'translation-set', $set->id ) );
	}

	/**
	 * Writers cannot grant or revoke other permission types, even on their project.
	 */
	public function test_project_writer_cannot_manage_other_permissions() {
		$grantee = $this->factory->user->create();
		$project = $this->factory->project->create();
		$set     = $this->factory->translation_set->create( array( 'project_id' => $project->id ) );
		$targets = array(
			array( 'write', 'project', (string) $project->id ),
			array( 'approve', 'translation-set', (string) $set->id ),
			array( 'write', 'project|locale|set-slug', $project->id . '|de|default' ),
		);

		$this->act_as_writer_of( array( $project->id ) );

		foreach ( $targets as $target ) {
			$args = array(
				'user_id'     => $grantee,
				'action'      => $target[0],
				'object_type' => $target[1],
				'object_id'   => $target[2],
			);
			$response = $this->dispatch( 'POST', '/permissions', $args );
			$this->assertStatus( 403, $response );
			$this->assertErrorCode( 'glotpress_forbidden', $response );

			$permission = GP::$permission->create( $args );
			$response   = $this->dispatch( 'DELETE', '/permissions/' . $permission->id );
			// Rows the writer can list (project rows, validator rows) answer 403; a translation-set
			// row is invisible to them, so it answers like a missing row.
			$this->assertStatus( 'translation-set' === $target[1] ? 404 : 403, $response );
			$this->assertNotFalse( GP::$permission->get( $permission->id ) );
		}
	}

	/**
	 * Inherited project write permission permits validator grants and revocations.
	 */
	public function test_inherited_project_writer_manages_validator_permissions() {
		$parent  = $this->factory->project->create();
		$project = $this->factory->project->create( array( 'parent_project_id' => $parent->id ) );
		$grantee = $this->factory->user->create();
		$this->act_as_writer_of( array( $parent->id ) );

		$response = $this->dispatch(
			'POST',
			'/permissions',
			array(
				'user_id'     => $grantee,
				'action'      => 'approve',
				'object_type' => 'project|locale|set-slug',
				'object_id'   => $project->id . '|de|default',
			)
		);
		$this->assertStatus( 201, $response );
		$response = $this->dispatch( 'DELETE', '/permissions/' . $response->get_data()['id'] );
		$this->assertStatus( 204, $response );
	}

	/**
	 * A project writer cannot manage validator permissions for another project.
	 */
	public function test_project_writer_cannot_manage_other_projects_validators() {
		$project = $this->factory->project->create();
		$other   = $this->factory->project->create();
		$args    = array(
			'user_id'     => $this->factory->user->create(),
			'action'      => 'approve',
			'object_type' => 'project|locale|set-slug',
			'object_id'   => $other->id . '|de|default',
		);
		$permission = GP::$permission->create( $args );
		$this->act_as_writer_of( array( $project->id ) );

		$this->assertStatus( 403, $this->dispatch( 'POST', '/permissions', $args ) );
		// Another project's validator row is not visible to this writer: 404, like a missing row.
		$this->assertStatus( 404, $this->dispatch( 'DELETE', '/permissions/' . $permission->id ) );
		$this->assertNotFalse( GP::$permission->get( $permission->id ) );
	}

	/**
	 * Capability filters can authorize validator permission management.
	 */
	public function test_filtered_project_write_manages_validator_permissions() {
		$project = $this->factory->project->create();
		$grantee = $this->factory->user->create();
		wp_set_current_user( $this->factory->user->create() );
		$filter = static function ( $verdict, $args ) use ( $project ) {
			if ( 'write' === $args['action'] && 'project' === $args['object_type'] && (int) $project->id === (int) $args['object_id'] ) {
				return true;
			}
			return $verdict;
		};
		add_filter( 'gp_pre_can_user', $filter, 10, 2 );
		try {
			$response = $this->dispatch(
				'POST',
				'/permissions',
				array(
					'user_id'     => $grantee,
					'action'      => 'approve',
					'object_type' => 'project|locale|set-slug',
					'object_id'   => $project->id . '|de|default',
				)
			);
			$this->assertStatus( 201, $response );
			$response = $this->dispatch( 'DELETE', '/permissions/' . $response->get_data()['id'] );
			$this->assertStatus( 204, $response );
		} finally {
			remove_filter( 'gp_pre_can_user', $filter, 10 );
		}
	}

	/**
	 * Sad path: a project writer may only grant for their own project.
	 */
	public function test_post_item_allows_project_writers_for_their_project_only() {
		$grantee = $this->factory->user->create();
		$project = $this->factory->project->create();
		$other   = $this->factory->project->create();

		$this->act_as_writer_of( array( $project->id ) );

		$response = $this->dispatch(
			'POST',
			'/permissions',
			array(
				'user_id'     => $grantee,
				'action'      => 'write',
				'object_type' => 'project',
				'object_id'   => (string) $other->id,
			)
		);

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: granting the global admin right needs an administrator.
	 */
	public function test_post_item_grants_admin_only_for_admins() {
		$grantee = $this->factory->user->create();
		$project = $this->factory->project->create();

		$this->act_as_writer_of( array( $project->id ) );

		$response = $this->dispatch(
			'POST',
			'/permissions',
			array(
				'user_id' => $grantee,
				'action'  => 'admin',
			)
		);

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );

		// A global object-less write permission is equally out of bounds.
		$response = $this->dispatch(
			'POST',
			'/permissions',
			array(
				'user_id'     => $grantee,
				'action'      => 'write',
				'object_type' => 'project',
			)
		);

		$this->assertStatus( 403, $response );
	}

	/**
	 * Sad path: an identical existing row is refused.
	 */
	public function test_post_item_rejects_duplicates() {
		$grantee = $this->factory->user->create();
		$project = $this->factory->project->create();

		GP::$permission->create(
			array(
				'user_id'     => $grantee,
				'action'      => 'write',
				'object_type' => 'project',
				'object_id'   => (string) $project->id,
			)
		);

		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/permissions',
			array(
				'user_id'     => $grantee,
				'action'      => 'write',
				'object_type' => 'project',
				'object_id'   => (string) $project->id,
			)
		);

		$this->assertStatus( 409, $response );
		$this->assertErrorCode( 'glotpress_duplicate_permission', $response );
	}

	/**
	 * A scoped grant does not prevent creating a global grant for the same action.
	 */
	public function test_post_global_permission_with_existing_scoped_permission() {
		$grantee = $this->factory->user->create();
		$project = $this->factory->project->create();
		GP::$permission->create(
			array(
				'user_id'     => $grantee,
				'action'      => 'write',
				'object_type' => 'project',
				'object_id'   => (string) $project->id,
			)
		);
		$this->act_as_admin();
		$params = array(
			'user_id' => $grantee,
			'action'  => 'write',
		);

		$response = $this->dispatch( 'POST', '/permissions', $params );
		$this->assertStatus( 201, $response );
		$this->assertNull( $response->get_data()['object_type'] );
		$this->assertNull( $response->get_data()['object_id'] );

		$response = $this->dispatch( 'POST', '/permissions', $params );
		$this->assertStatus( 409, $response );
		$this->assertErrorCode( 'glotpress_duplicate_permission', $response );
	}

	/**
	 * A failed grant lock must not be followed by an insert.
	 */
	public function test_post_permission_reports_lock_failure() {
		$grantee = $this->factory->user->create();
		$this->act_as_admin();
		$fail_lock = static function ( $query ) {
			return false !== strpos( $query, 'SELECT GET_LOCK(' ) ? 'SELECT 0' : $query;
		};
		add_filter( 'query', $fail_lock );
		try {
			$response = $this->dispatch(
				'POST',
				'/permissions',
				array(
					'user_id' => $grantee,
					'action'  => 'write',
				)
			);
		} finally {
			remove_filter( 'query', $fail_lock );
		}

		$this->assertStatus( 500, $response );
		$this->assertErrorCode( 'glotpress_permission_storage_failed', $response );
		$this->assertFalse( GP::$permission->find_one( array( 'user_id' => $grantee, 'action' => 'write' ) ) );
	}

	/**
	 * Sad path: an unknown grantee is a 404.
	 */
	public function test_post_item_unknown_user_returns_not_found() {
		$project = $this->factory->project->create();

		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/permissions',
			array(
				'user_id'     => 999999,
				'action'      => 'write',
				'object_type' => 'project',
				'object_id'   => (string) $project->id,
			)
		);

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_user_not_found', $response );
	}

	/**
	 * Creation requires known project and translation set targets, even for admins.
	 */
	public function test_post_item_rejects_missing_known_targets() {
		$this->act_as_admin();
		$user_id = $this->factory->user->create();
		foreach ( array( 'project' => 'project', 'translation-set' => 'translation_set' ) as $type => $resource ) {
			$response = $this->dispatch(
				'POST',
				'/permissions',
				array(
					'user_id'     => $user_id,
					'action'      => 'write',
					'object_type' => $type,
					'object_id'   => '999999',
				)
			);
			$this->assertStatus( 404, $response );
			$this->assertErrorCode( 'glotpress_' . $resource . '_not_found', $response );
		}
	}

	/**
	 * Missing target checks do not disclose resources to unauthorized writers.
	 */
	public function test_post_item_authorizes_before_checking_known_targets() {
		$project = $this->factory->project->create();
		$this->act_as_writer_of( array( $project->id ) );
		$response = $this->dispatch(
			'POST',
			'/permissions',
			array(
				'user_id'     => $this->factory->user->create(),
				'action'      => 'write',
				'object_type' => 'project',
				'object_id'   => '999999',
			)
		);
		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Validator scopes are validated before creation and require an existing project.
	 */
	public function test_post_item_validates_validator_scope() {
		$this->act_as_admin();
		$project = $this->factory->project->create();
		$args    = array(
			'user_id'     => $this->factory->user->create(),
			'action'      => 'approve',
			'object_type' => 'project|locale|set-slug',
		);
		foreach ( array( '', 'abc|de|default', '0|de|default', $project->id . '|de', $project->id . '||default', $project->id . '|de|', $project->id . '|de|default|extra' ) as $scope ) {
			$args['object_id'] = $scope;
			$response          = $this->dispatch( 'POST', '/permissions', $args );
			$this->assertStatus( 400, $response );
			$this->assertErrorCode( 'rest_invalid_param', $response );
		}
		$args['object_id'] = '999999|de|default';
		$response          = $this->dispatch( 'POST', '/permissions', $args );
		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_project_not_found', $response );
	}

	/**
	 * A project writer receives validation errors after the project write check.
	 */
	public function test_project_writer_receives_invalid_validator_scope_error() {
		$project = $this->factory->project->create();
		$this->act_as_writer_of( array( $project->id ) );
		$response = $this->dispatch(
			'POST',
			'/permissions',
			array(
				'user_id'     => $this->factory->user->create(),
				'action'      => 'approve',
				'object_type' => 'project|locale|set-slug',
				'object_id'   => $project->id . '|de|',
			)
		);
		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Administrators can remove old rows even if their target no longer exists.
	 */
	public function test_delete_item_allows_admin_to_remove_orphaned_permissions() {
		$this->act_as_admin();
		$user_id = $this->factory->user->create();
		foreach ( array( 'project' => '999999', 'translation-set' => '999999', 'project|locale|set-slug' => '999999|de|default' ) as $type => $id ) {
			$permission = GP::$permission->create(
				array(
					'user_id'     => $user_id,
					'action'      => 'approve',
					'object_type' => $type,
					'object_id'   => $id,
				)
			);
			$response = $this->dispatch( 'DELETE', '/permissions/' . $permission->id );
			$this->assertStatus( 204, $response );
			$this->assertFalse( GP::$permission->get( $permission->id ) );
		}
	}

	/**
	 * Sad path: the required arguments must be sent.
	 */
	public function test_post_item_rejects_missing_arguments() {
		$this->act_as_admin();

		$response = $this->dispatch( 'POST', '/permissions', array( 'user_id' => 1 ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_missing_callback_param', $response );
	}

	/**
	 * Sad path: only the documented actions are accepted.
	 */
	public function test_post_item_rejects_an_unknown_action() {
		$grantee = $this->factory->user->create();

		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/permissions',
			array(
				'user_id' => $grantee,
				'action'  => 'banana',
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * An administrator deletes a permission.
	 */
	public function test_delete_item_removes_the_permission() {
		$grantee = $this->factory->user->create();
		$project = $this->factory->project->create();

		$permission = GP::$permission->create(
			array(
				'user_id'     => $grantee,
				'action'      => 'write',
				'object_type' => 'project',
				'object_id'   => (string) $project->id,
			)
		);

		$this->act_as_admin();

		$response = $this->dispatch( 'DELETE', '/permissions/' . $permission->id );

		$this->assertStatus( 204, $response );
		$this->assertNull( $response->get_data() );
		$this->assertFalse( GP::$permission->get( $permission->id ) );
	}

	/**
	 * A project writer deletes a validator permission of their project.
	 */
	public function test_delete_item_allows_the_target_projects_writer() {
		$grantee = $this->factory->user->create();
		$project = $this->factory->project->create();

		$permission = GP::$validator_permission->create(
			array(
				'user_id'     => $grantee,
				'action'      => 'approve',
				'project_id'  => $project->id,
				'locale_slug' => 'de',
				'set_slug'    => 'default',
			)
		);

		$this->act_as_writer_of( array( $project->id ) );

		$response = $this->dispatch( 'DELETE', '/permissions/' . $permission->id );

		$this->assertStatus( 204, $response );
	}

	/**
	 * Sad path: a writer of one project may not delete another project's permission.
	 */
	public function test_delete_item_forbids_other_writers() {
		$grantee = $this->factory->user->create();
		$project = $this->factory->project->create();
		$other   = $this->factory->project->create();

		$permission = GP::$permission->create(
			array(
				'user_id'     => $grantee,
				'action'      => 'write',
				'object_type' => 'project',
				'object_id'   => (string) $project->id,
			)
		);

		$this->act_as_writer_of( array( $other->id ) );

		$response = $this->dispatch( 'DELETE', '/permissions/' . $permission->id );

		// The row is not visible to this caller, so the answer matches a missing row.
		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_permission_not_found', $response );
		$this->assertNotFalse( GP::$permission->get( $permission->id ) );
	}

	/**
	 * Sad path: a caller who can see the row (a project writer, for a project row of their
	 * project) still gets the real 403 when they may not delete it.
	 */
	public function test_delete_item_forbids_a_visible_row_the_caller_may_not_delete() {
		$grantee = $this->factory->user->create();
		$project = $this->factory->project->create();

		$permission = GP::$permission->create(
			array(
				'user_id'     => $grantee,
				'action'      => 'write',
				'object_type' => 'project',
				'object_id'   => (string) $project->id,
			)
		);

		$this->act_as_writer_of( array( $project->id ) );

		$response = $this->dispatch( 'DELETE', '/permissions/' . $permission->id );

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: an existing row and a missing row are indistinguishable to a caller who
	 * cannot see permission rows.
	 */
	public function test_delete_item_existing_and_missing_rows_look_the_same() {
		$permission = GP::$permission->create(
			array(
				'user_id' => $this->factory->user->create(),
				'action'  => 'admin',
			)
		);

		wp_set_current_user( $this->factory->user->create() );

		$existing = $this->dispatch( 'DELETE', '/permissions/' . $permission->id );
		$missing  = $this->dispatch( 'DELETE', '/permissions/999999' );

		$this->assertStatus( 404, $existing );
		$this->assertSame( $missing->get_status(), $existing->get_status() );
		$this->assertSame( $missing->get_data(), $existing->get_data() );
	}

	/**
	 * Sad path: page and offset together are refused.
	 */
	public function test_get_items_rejects_page_and_offset_together() {
		$this->act_as_admin();

		$response = $this->dispatch( 'GET', '/permissions', array( 'page' => 1, 'offset' => 1 ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'glotpress_invalid_pagination', $response );
	}

	/**
	 * The project filter's validator LIKE still lists rows, and the total matches the rows.
	 * Guards the nested prepare() on WordPress older than 4.8.3.
	 */
	public function test_get_items_project_filter_lists_rows_with_a_matching_total() {
		$project = $this->factory->project->create();

		GP::$validator_permission->create(
			array(
				'user_id'     => $this->factory->user->create(),
				'action'      => 'approve',
				'project_id'  => $project->id,
				'locale_slug' => 'de',
				'set_slug'    => 'default',
			)
		);

		$this->act_as_admin();

		$response = $this->dispatch( 'GET', '/permissions', array( 'project_id' => $project->id ) );

		$this->assertStatus( 200, $response );
		$this->assertCount( 1, $response->get_data() );
		$this->assertSame( '1', (string) $response->get_headers()['X-WP-Total'] );
	}

	/**
	 * Sad path: deleting an admin row needs an administrator.
	 */
	public function test_delete_item_admin_rows_need_an_admin() {
		$admin_grantee = $this->factory->user->create();
		$project       = $this->factory->project->create();

		$permission = GP::$permission->create(
			array(
				'user_id' => $admin_grantee,
				'action'  => 'admin',
			)
		);

		$this->act_as_writer_of( array( $project->id ) );

		$response = $this->dispatch( 'DELETE', '/permissions/' . $permission->id );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_permission_not_found', $response );
	}

	/**
	 * Sad path: anonymous callers may not delete.
	 */
	public function test_delete_item_requires_authentication() {
		$response = $this->dispatch( 'DELETE', '/permissions/1' );

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_forbidden', $response );
	}

	/**
	 * Sad path: an unknown permission is a 404.
	 */
	public function test_delete_item_unknown_id_returns_not_found() {
		$this->act_as_admin();

		$response = $this->dispatch( 'DELETE', '/permissions/999999' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_permission_not_found', $response );
	}

	/**
	 * OPTIONS documents the collection and the write arguments.
	 */
	public function test_options_documents_the_arguments() {
		$data = $this->dispatch( 'OPTIONS', '/permissions' )->get_data();

		$this->assertSame( GP_REST_NAMESPACE, $data['namespace'] );
		$this->assertArrayHasKey( 'user_id', $data['schema']['properties'] );
		$this->assertArrayHasKey( 'object_type', $data['schema']['properties'] );

		$methods = array();
		foreach ( $data['endpoints'] as $endpoint ) {
			foreach ( $endpoint['methods'] as $method ) {
				$methods[ $method ] = $endpoint;
			}
		}

		$this->assertArrayHasKey( 'GET', $methods );
		$this->assertArrayHasKey( 'project_id', $methods['GET']['args'] );

		$this->assertArrayHasKey( 'POST', $methods );

		foreach ( array( 'user_id', 'action', 'object_type', 'object_id' ) as $arg ) {
			$this->assertArrayHasKey( $arg, $methods['POST']['args'] );
		}
	}

	/**
	 * Project and translation set IDs, and the project part of a validator scope, must be
	 * canonical positive integers; no object ID may be one that is stored as NULL.
	 */
	public function test_post_item_rejects_non_canonical_object_ids() {
		$set = $this->factory->translation_set->create_with_project_and_locale();
		$id  = $set->project->id;
		$this->act_as_admin();
		$user_id = $this->factory->user->create();

		$targets = array(
			array( 'read', 'project', $id . 'abc' ),
			array( 'read', 'project', '0' . $id ),
			array( 'read', 'project', ' ' . $id ),
			array( 'read', 'project', '0' ),
			array( 'read', 'translation-set', $set->id . 'abc' ),
			array( 'read', 'translation-set', '0' . $set->id ),
			array( 'read', 'something', '0' ),
			array( 'read', 'something', '' ),
			array( 'approve', 'project|locale|set-slug', '0' . $id . '|de|default' ),
			array( 'read', 'project|locale|set-slug', $id . 'abc|de|default' ),
			array( 'approve', 'project|locale|set-slug', $id . '|de|default|more' ),
		);

		foreach ( $targets as $target ) {
			$response = $this->dispatch(
				'POST',
				'/permissions',
				array(
					'user_id'     => $user_id,
					'action'      => $target[0],
					'object_type' => $target[1],
					'object_id'   => $target[2],
				)
			);

			$this->assertStatus( 400, $response );
			$this->assertErrorCode( 'rest_invalid_param', $response );
		}

		$this->assertSame( array(), GP::$permission->find_many( array( 'user_id' => $user_id ) ) );
	}

	/**
	 * Other object types take any string, and a set slug is not numeric.
	 */
	public function test_post_item_keeps_string_object_ids_and_scopes() {
		$project = $this->factory->project->create();
		$this->act_as_admin();
		$user_id = $this->factory->user->create();

		$targets = array(
			array( 'read', 'something', '05abc/path' ),
			array( 'approve', 'project|locale|set-slug', $project->id . '|de|formal-2_x' ),
		);

		foreach ( $targets as $target ) {
			$response = $this->dispatch(
				'POST',
				'/permissions',
				array(
					'user_id'     => $user_id,
					'action'      => $target[0],
					'object_type' => $target[1],
					'object_id'   => $target[2],
				)
			);

			$this->assertStatus( 201, $response );
			$this->assertSame( $target[2], $response->get_data()['object_id'] );
		}
	}

	/**
	 * A project writer is granted nothing on a non-canonical scope.
	 */
	public function test_project_writer_cannot_grant_a_non_canonical_scope() {
		$project = $this->factory->project->create();
		$grantee = $this->factory->user->create();
		$this->act_as_writer_of( array( $project->id ) );

		foreach ( array( '0' . $project->id, $project->id . 'abc' ) as $project_id ) {
			$response = $this->dispatch(
				'POST',
				'/permissions',
				array(
					'user_id'     => $grantee,
					'action'      => 'approve',
					'object_type' => 'project|locale|set-slug',
					'object_id'   => $project_id . '|de|default',
				)
			);

			$this->assertStatus( 403, $response );
			$this->assertErrorCode( 'glotpress_forbidden', $response );
		}
	}

	/**
	 * Stored malformed rows can still be listed and removed.
	 */
	public function test_malformed_rows_can_be_listed_and_deleted() {
		$this->act_as_admin();
		$user_id = $this->factory->user->create();

		foreach ( array( '05', '5abc' ) as $object_id ) {
			$row = GP::$permission->create(
				array(
					'user_id'     => $user_id,
					'action'      => 'read',
					'object_type' => 'project',
					'object_id'   => $object_id,
				)
			);

			$listed = $this->dispatch( 'GET', '/permissions', array( 'user_id' => $user_id ) )->get_data();
			$this->assertSame( array( $object_id ), wp_list_pluck( $listed, 'object_id' ) );
			$this->assertStatus( 204, $this->dispatch( 'DELETE', '/permissions/' . $row->id ) );
		}
	}

	/**
	 * A field registered with register_rest_field() is served.
	 */
	public function test_get_items_serves_additional_fields() {
		global $wp_rest_additional_fields;

		$this->act_as_admin();
		register_rest_field( 'glotpress_permission', 'extra', array( 'get_callback' => '__return_true' ) );

		$data = $this->dispatch( 'GET', '/permissions' )->get_data();
		unset( $wp_rest_additional_fields['glotpress_permission'] );

		$this->assertNotEmpty( $data );
		$this->assertTrue( $data[0]['extra'] );
	}

	/**
	 * Where the database has no GET_LOCK(), a grant is made without a lock.
	 */
	public function test_post_permission_works_without_get_lock() {
		$this->act_as_admin();
		$params  = array(
			'user_id' => $this->factory->user->create(),
			'action'  => 'write',
		);
		$no_lock = static function ( $query ) {
			return false !== strpos( $query, 'GET_LOCK' ) ? str_replace( 'GET_LOCK', 'GP_NO_SUCH_FUNCTION', $query ) : $query;
		};
		add_filter( 'query', $no_lock );
		$response = $this->dispatch( 'POST', '/permissions', $params );
		remove_filter( 'query', $no_lock );

		$this->assertStatus( 201, $response );
	}

	/**
	 * Sad path: a translation is named by its plain ID, as the database reads `5abc` as 5.
	 */
	public function test_a_translation_grant_needs_a_canonical_id() {
		wp_set_current_user( $this->factory->user->create_admin() );
		$grant = array(
			'user_id'     => $this->factory->user->create(),
			'action'      => 'approve',
			'object_type' => 'translation',
		);

		foreach ( array( '5abc', '05' ) as $object_id ) {
			$response = $this->dispatch( 'POST', '/permissions', $grant + array( 'object_id' => $object_id ) );
			$this->assertStatus( 400, $response );
			$this->assertErrorCode( 'rest_invalid_param', $response );
		}

		$this->assertStatus( 201, $this->dispatch( 'POST', '/permissions', $grant + array( 'object_id' => '5' ) ) );
	}

	/**
	 * Data provider: every action.
	 *
	 * @return array[]
	 */
	public function filtered_actions() {
		$data = array();
		foreach ( array( 'read', 'write', 'approve', 'delete', 'edit', 'import-waiting', 'admin' ) as $action ) {
			$data[ $action ] = array( $action );
		}

		return $data;
	}

	/**
	 * The action filter keeps only the rows with that action.
	 *
	 * @dataProvider filtered_actions
	 *
	 * @param string $action The action.
	 */
	public function test_get_items_filters_by_each_action( $action ) {
		$grantee = $this->factory->user->create();

		$ids = array();
		foreach ( array( 'read', 'write', 'approve', 'delete', 'edit', 'import-waiting', 'admin' ) as $each ) {
			$ids[ $each ] = (int) GP::$permission->create(
				array(
					'user_id'     => $grantee,
					'action'      => $each,
					'object_type' => 'project',
					'object_id'   => '5',
				)
			)->id;
		}

		$this->act_as_admin();

		$response = $this->dispatch( 'GET', '/permissions', array( 'action' => $action, 'user_id' => $grantee ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( array( $ids[ $action ] ), wp_list_pluck( $response->get_data(), 'id' ) );
		$this->assertSame( $action, $response->get_data()[0]['action'] );
	}

	/**
	 * offset and page move through the permissions.
	 */
	public function test_get_items_respects_offset_and_page() {
		$grantee = $this->factory->user->create();

		$ids = array();
		foreach ( array( '1', '2', '3' ) as $object_id ) {
			$ids[] = (int) GP::$permission->create(
				array(
					'user_id'     => $grantee,
					'action'      => 'write',
					'object_type' => 'project',
					'object_id'   => $object_id,
				)
			)->id;
		}

		$this->act_as_admin();

		$offset = $this->dispatch( 'GET', '/permissions', array( 'user_id' => $grantee, 'offset' => 1 ) );
		$page   = $this->dispatch( 'GET', '/permissions', array( 'user_id' => $grantee, 'per_page' => 2, 'page' => 2 ) );

		$this->assertStatus( 200, $offset );
		$this->assertSame( array_slice( $ids, 1 ), wp_list_pluck( $offset->get_data(), 'id' ) );
		$this->assertStatus( 200, $page );
		$this->assertSame( array( $ids[2] ), wp_list_pluck( $page->get_data(), 'id' ) );
		$this->assertSame( 2, (int) $page->get_headers()['X-WP-TotalPages'] );
	}

	/**
	 * An administrator grants each action.
	 *
	 * @dataProvider filtered_actions
	 *
	 * @param string $action The action.
	 */
	public function test_post_item_grants_each_action( $action ) {
		$project = $this->factory->project->create();
		$grantee = $this->factory->user->create();
		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/permissions',
			array(
				'user_id'     => $grantee,
				'action'      => $action,
				'object_type' => 'project',
				'object_id'   => (string) $project->id,
			)
		);

		$this->assertStatus( 201, $response );
		$this->assertSame( $action, $response->get_data()['action'] );
		$this->assertSame( $action, GP::$permission->get( $response->get_data()['id'] )->action );
	}

	/**
	 * An object type the API does not know is stored as sent.
	 */
	public function test_post_item_stores_another_object_type() {
		$grantee = $this->factory->user->create();
		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/permissions',
			array(
				'user_id'     => $grantee,
				'action'      => 'edit',
				'object_type' => 'glossary',
				'object_id'   => 'abc',
			)
		);

		$this->assertStatus( 201, $response );
		$this->assertSame( 'glossary', $response->get_data()['object_type'] );
		$this->assertSame( 'abc', $response->get_data()['object_id'] );

		$stored = GP::$permission->get( $response->get_data()['id'] );

		$this->assertSame( 'glossary', $stored->object_type );
		$this->assertSame( 'abc', $stored->object_id );
	}
}
