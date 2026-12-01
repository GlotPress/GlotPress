<?php

class GP_Test_Route_Project extends GP_UnitTestCase_Route {
	public $route_class = 'GP_Route_Project';

	private function edit_project( $project, $fields ) {
		$_POST['project']            = $fields;
		$_REQUEST['_gp_route_nonce'] = wp_create_nonce( 'edit-project_' . $project->id );
		$this->route->edit_post( $project->path );
	}

	public function test_a_submitted_path_cannot_rewrite_another_project_subtree() {
		$this->set_admin_user_as_current();
		$other_parent = $this->factory->project->create( array( 'name' => 'Foo', 'slug' => 'foo' ) );
		$other_child  = $this->factory->project->create( array( 'name' => 'Bar', 'slug' => 'bar', 'parent_project_id' => $other_parent->id ) );
		$project      = $this->factory->project->create( array( 'name' => 'Owned', 'slug' => 'owned' ) );

		// A path submitted in the request that, if trusted, would match the "foo" subtree.
		$this->edit_project(
			$project,
			array(
				'name'              => 'Owned',
				'slug'              => 'owned',
				'path'              => 'foo',
				'parent_project_id' => 0,
			)
		);

		$other_child->reload();
		$this->assertSame( 'foo/bar', $other_child->path, 'A path in the request must not rewrite an unrelated project subtree.' );
	}

	public function test_renaming_a_project_leaves_a_prefix_sibling_untouched() {
		$this->set_admin_user_as_current();
		$sibling = $this->factory->project->create( array( 'name' => 'Foobar', 'slug' => 'foobar' ) );
		$project = $this->factory->project->create( array( 'name' => 'Foo', 'slug' => 'foo' ) );

		$this->edit_project(
			$project,
			array(
				'name'              => 'Foo',
				'slug'              => 'foo2',
				'parent_project_id' => 0,
			)
		);

		$sibling->reload();
		$this->assertSame( 'foobar', $sibling->path, 'A sibling sharing the path prefix must not be rewritten.' );

		$project->reload();
		$this->assertSame( 'foo2', $project->path, 'The renamed project should get its new derived path.' );
	}

	public function test_writer_cannot_reparent_under_a_project_without_write_permission() {
		$user_id      = $this->set_normal_user_as_current();
		$project      = $this->factory->project->create( array( 'name' => 'Owned', 'slug' => 'owned' ) );
		$other_parent = $this->factory->project->create( array( 'name' => 'Other', 'slug' => 'other' ) );

		GP::$permission->create(
			array(
				'user_id'     => $user_id,
				'action'      => 'write',
				'object_type' => 'project',
				'object_id'   => $project->id,
			)
		);

		$this->edit_project(
			$project,
			array(
				'name'              => 'Owned',
				'slug'              => 'owned',
				'parent_project_id' => $other_parent->id,
			)
		);

		$project->reload();
		$this->assertSame( 0, (int) $project->parent_project_id, 'A user without write on the destination parent must not reparent under it.' );
		$this->assertSame( 'owned', $project->path );
	}

	public function test_writer_cannot_move_a_project_to_the_root_level() {
		$user_id = $this->set_normal_user_as_current();
		$parent  = $this->factory->project->create( array( 'name' => 'Parent', 'slug' => 'root-parent' ) );
		$child   = $this->factory->project->create(
			array(
				'name'              => 'Child',
				'slug'              => 'root-child',
				'parent_project_id' => $parent->id,
			)
		);
		$this->factory->project->create(
			array(
				'name'              => 'Grandchild',
				'slug'              => 'root-grandchild',
				'parent_project_id' => $child->id,
			)
		);

		GP::$permission->create(
			array(
				'user_id'     => $user_id,
				'action'      => 'write',
				'object_type' => 'project',
				'object_id'   => $child->id,
			)
		);

		$this->edit_project(
			$child,
			array(
				'name'              => 'Child',
				'slug'              => 'root-child',
				'parent_project_id' => 0,
			)
		);

		$child->reload();
		$this->assertSame( (int) $parent->id, (int) $child->parent_project_id, 'Moving a project to the root level requires write permission there.' );
		$this->assertSame( 'root-parent/root-child', $child->path );
		$this->assertSame( 'root-parent/root-child/root-grandchild', GP::$project->by_path( 'root-parent/root-child/root-grandchild' )->path, 'The descendant path is unchanged.' );
	}

	public function test_writer_can_still_rename_a_root_level_project() {
		$user_id = $this->set_normal_user_as_current();
		$project = $this->factory->project->create( array( 'name' => 'Top', 'slug' => 'top-level' ) );

		GP::$permission->create(
			array(
				'user_id'     => $user_id,
				'action'      => 'write',
				'object_type' => 'project',
				'object_id'   => $project->id,
			)
		);

		$this->edit_project(
			$project,
			array(
				'name'              => 'Top renamed',
				'slug'              => 'top-level',
				'parent_project_id' => 0,
			)
		);

		$project->reload();
		$this->assertSame( 'Top renamed', $project->name, 'A writer can still edit a project that already sits at the root level.' );
		$this->assertSame( 0, (int) $project->parent_project_id );
	}

	public function test_admin_can_move_a_project_to_the_root_level() {
		$this->set_admin_user_as_current();
		$parent = $this->factory->project->create( array( 'name' => 'Parent', 'slug' => 'admin-parent' ) );
		$child  = $this->factory->project->create(
			array(
				'name'              => 'Child',
				'slug'              => 'admin-child',
				'parent_project_id' => $parent->id,
			)
		);

		$this->edit_project(
			$child,
			array(
				'name'              => 'Child',
				'slug'              => 'admin-child',
				'parent_project_id' => 0,
			)
		);

		$child->reload();
		$this->assertSame( 0, (int) $child->parent_project_id );
		$this->assertSame( 'admin-child', $child->path );
	}

	public function test_admin_can_reparent_a_project() {
		$this->set_admin_user_as_current();
		$parent  = $this->factory->project->create( array( 'name' => 'Parent', 'slug' => 'parent' ) );
		$project = $this->factory->project->create( array( 'name' => 'Child', 'slug' => 'child' ) );

		$this->edit_project(
			$project,
			array(
				'name'              => 'Child',
				'slug'              => 'child',
				'parent_project_id' => $parent->id,
			)
		);

		$project->reload();
		$this->assertSame( (int) $parent->id, (int) $project->parent_project_id );
		$this->assertSame( 'parent/child', $project->path );
	}

	public function test_project_cannot_be_moved_under_itself() {
		$this->set_admin_user_as_current();
		$project = $this->factory->project->create( array( 'name' => 'Alpha', 'slug' => 'alpha' ) );

		$this->edit_project(
			$project,
			array(
				'name'              => 'Alpha',
				'slug'              => 'alpha',
				'parent_project_id' => $project->id,
			)
		);

		$project->reload();
		$this->assertContains( 'A project cannot be moved under itself or one of its sub-projects.', $this->route->errors );
		$this->assertSame( 0, (int) $project->parent_project_id );
		$this->assertSame( 'alpha', $project->path );
	}

	public function test_writer_cannot_move_a_project_under_its_descendant() {
		$user_id    = $this->set_normal_user_as_current();
		$project    = $this->factory->project->create( array( 'name' => 'Alpha', 'slug' => 'alpha' ) );
		$child      = $this->factory->project->create(
			array(
				'name'              => 'Alpha Child',
				'slug'              => 'alpha-child',
				'parent_project_id' => $project->id,
			)
		);
		$grandchild = $this->factory->project->create(
			array(
				'name'              => 'Alpha Grandchild',
				'slug'              => 'alpha-grandchild',
				'parent_project_id' => $child->id,
			)
		);

		// Write permission on a project is inherited by its descendants, so the destination check alone passes.
		GP::$permission->create(
			array(
				'user_id'     => $user_id,
				'action'      => 'write',
				'object_type' => 'project',
				'object_id'   => $project->id,
			)
		);

		$this->edit_project(
			$project,
			array(
				'name'              => 'Alpha',
				'slug'              => 'alpha',
				'parent_project_id' => $grandchild->id,
			)
		);

		$project->reload();
		$grandchild->reload();
		$this->assertContains( 'A project cannot be moved under itself or one of its sub-projects.', $this->route->errors );
		$this->assertSame( 0, (int) $project->parent_project_id );
		$this->assertSame( 'alpha', $project->path );
		$this->assertSame( 'alpha/alpha-child/alpha-grandchild', $grandchild->path );
	}

	private function grant_write( $user_id, $project ) {
		GP::$permission->create(
			array(
				'user_id'     => $user_id,
				'action'      => 'write',
				'object_type' => 'project',
				'object_id'   => $project->id,
			)
		);
	}

	private function branch_project( $project, $fields ) {
		$_POST['project']            = $fields;
		$_REQUEST['_gp_route_nonce'] = wp_create_nonce( 'branch-project_' . $project->id );
		$this->route->branch_project_post( $project->path );
	}

	private function new_project( $fields ) {
		$_POST['project']            = $fields;
		$_REQUEST['_gp_route_nonce'] = wp_create_nonce( 'add-project' );
		$this->route->new_post();
	}

	public function test_writer_can_branch_a_project_into_a_parent_they_can_write() {
		$source = $this->factory->project->create( array( 'name' => 'Source', 'slug' => 'source' ) );
		$parent = $this->factory->project->create( array( 'name' => 'Parent', 'slug' => 'parent' ) );
		$user_id = $this->become_writer_for_project( $source );
		$this->grant_write( $user_id, $parent );

		$this->branch_project(
			$source,
			array(
				'name'              => 'Branch',
				'slug'              => 'branch',
				'description'       => '',
				'parent_project_id' => $parent->id,
			)
		);

		$this->assertNotEmpty( GP::$project->by_path( 'parent/branch' ) );
	}

	public function test_writer_cannot_branch_a_project_they_cannot_write() {
		$source = $this->factory->project->create( array( 'name' => 'Source', 'slug' => 'source' ) );
		$parent = $this->factory->project->create( array( 'name' => 'Parent', 'slug' => 'parent' ) );
		$this->become_writer_for_project( $parent );

		$this->branch_project(
			$source,
			array(
				'name'              => 'Branch',
				'slug'              => 'branch',
				'description'       => '',
				'parent_project_id' => $parent->id,
			)
		);

		$this->assertEmpty( GP::$project->by_path( 'parent/branch' ) );
		$this->assertNotAllowedRedirect();
	}

	public function test_writer_cannot_branch_under_a_parent_they_cannot_write_by_sending_several_parents() {
		$other  = $this->factory->project->create( array( 'name' => 'Other', 'slug' => 'other' ) );
		$source = $this->factory->project->create( array( 'name' => 'Source', 'slug' => 'source' ) );
		$this->become_writer_for_project( $source );

		$this->branch_project(
			$source,
			array(
				'name'              => 'Branch',
				'slug'              => 'branch',
				'description'       => '',
				'parent_project_id' => array( $other->id, $source->id ),
			)
		);

		$this->assertEmpty( GP::$project->find_one( array( 'slug' => 'branch' ) ) );
		$this->assertNotAllowedRedirect();
	}

	public function test_writer_cannot_create_a_project_under_a_parent_they_cannot_write_by_sending_several_parents() {
		$other = $this->factory->project->create( array( 'name' => 'Other', 'slug' => 'other' ) );
		$owned = $this->factory->project->create( array( 'name' => 'Owned', 'slug' => 'owned' ) );
		$this->become_writer_for_project( $owned );

		$this->new_project(
			array(
				'name'              => 'New',
				'slug'              => 'new',
				'description'       => '',
				'parent_project_id' => array( $other->id, $owned->id ),
			)
		);

		$this->assertEmpty( GP::$project->find_one( array( 'slug' => 'new' ) ) );
		$this->assertNotAllowedRedirect();
	}

	private function mass_create_sets( $target, $source ) {
		$_POST['project_id']         = $source->id;
		$_REQUEST['_gp_route_nonce'] = wp_create_nonce( 'mass-create-transation-sets_' . $target->id );
		$this->route->mass_create_sets_post( $target->path );
	}

	public function test_mass_create_does_not_remove_a_set_without_delete_permission() {
		$user_id = $this->set_normal_user_as_current();
		$set     = $this->factory->translation_set->create_with_project_and_locale();
		$source  = $this->factory->project->create();

		GP::$permission->create(
			array(
				'user_id'     => $user_id,
				'action'      => 'write',
				'object_type' => 'project',
				'object_id'   => $set->project->id,
			)
		);

		$this->mass_create_sets( $set->project, $source );

		$this->assertNotFalse( GP::$translation_set->get( $set->id ), 'A writer without delete permission must not remove an existing set.' );
	}

	public function test_mass_create_removes_a_set_with_delete_permission() {
		$user_id = $this->set_normal_user_as_current();
		$set     = $this->factory->translation_set->create_with_project_and_locale();
		$source  = $this->factory->project->create();

		foreach ( array( 'write', 'delete' ) as $action ) {
			GP::$permission->create(
				array(
					'user_id'     => $user_id,
					'action'      => $action,
					'object_type' => 'project',
					'object_id'   => $set->project->id,
				)
			);
		}

		$this->mass_create_sets( $set->project, $source );

		$this->assertFalse( GP::$translation_set->get( $set->id ), 'A user with delete permission can remove sets via mass-create.' );
	}

	public function test_mass_create_still_adds_a_set_for_a_writer() {
		$user_id    = $this->set_normal_user_as_current();
		$target     = $this->factory->project->create();
		$source_set = $this->factory->translation_set->create_with_project_and_locale();

		GP::$permission->create(
			array(
				'user_id'     => $user_id,
				'action'      => 'write',
				'object_type' => 'project',
				'object_id'   => $target->id,
			)
		);

		$this->mass_create_sets( $target, $source_set->project );

		$this->assertCount( 1, GP::$translation_set->by_project_id( $target->id ), 'A writer can still add sets when nothing is removed.' );
	}

	public function test_mass_create_applies_additions_but_skips_removals_without_delete_permission() {
		$user_id    = $this->set_normal_user_as_current();
		$target_set = $this->factory->translation_set->create_with_project_and_locale();
		$source_set = $this->factory->translation_set->create_with_project_and_locale();

		GP::$permission->create(
			array(
				'user_id'     => $user_id,
				'action'      => 'write',
				'object_type' => 'project',
				'object_id'   => $target_set->project->id,
			)
		);

		// The source has a locale the target lacks (an addition) and lacks the
		// target's locale (a removal), so the diff contains both.
		$this->mass_create_sets( $target_set->project, $source_set->project );

		$this->assertNotFalse( GP::$translation_set->get( $target_set->id ), 'The existing set must survive without delete permission.' );
		$this->assertCount( 2, GP::$translation_set->by_project_id( $target_set->project->id ), 'The addition is applied while the removal is skipped.' );
	}

	private function become_writer_for_project( $project ) {
		$user_id = $this->set_normal_user_as_current();
		$this->grant_write( $user_id, $project );

		return $user_id;
	}

	private function delete_permission( $project, $permission_id, $nonce_project_id = null ) {
		$nonce_project_id            = null === $nonce_project_id ? $project->id : $nonce_project_id;
		$_REQUEST['_gp_route_nonce'] = wp_create_nonce( 'delete-project-permission_' . $nonce_project_id . '_' . $permission_id );

		$this->do_route_request(
			function () use ( $project, $permission_id ) {
				$this->route->permissions_delete_post( $project->path, $permission_id );
			}
		);

		unset( $_REQUEST['_gp_route_nonce'] );
	}

	private function create_validator_permission( $project ) {
		return GP::$validator_permission->create(
			array(
				'user_id'     => $this->factory->user->create(),
				'action'      => 'approve',
				'project_id'  => $project->id,
				'locale_slug' => 'bg',
				'set_slug'    => 'default',
			)
		);
	}

	public function test_permissions_delete_removes_a_validator_of_the_project() {
		$project = $this->factory->project->create( array( 'name' => 'Owned', 'slug' => 'owned-permissions' ) );
		$this->become_writer_for_project( $project );

		$permission = $this->create_validator_permission( $project );

		$this->delete_permission( $project, $permission->id );

		$this->assertFalse( GP::$permission->get( $permission->id ), 'A validator of the project is deleted.' );
	}

	public function test_permissions_delete_leaves_a_validator_of_another_project() {
		$project       = $this->factory->project->create( array( 'name' => 'Owned', 'slug' => 'owned-validators' ) );
		$other_project = $this->factory->project->create( array( 'name' => 'Other', 'slug' => 'other-validators' ) );
		$this->become_writer_for_project( $project );

		$permission = $this->create_validator_permission( $other_project );

		$this->delete_permission( $project, $permission->id );

		$this->assertNotFalse( GP::$permission->get( $permission->id ), 'A validator of another project is not deleted.' );
	}

	public function test_permissions_delete_leaves_a_site_wide_admin_permission() {
		$project = $this->factory->project->create( array( 'name' => 'Owned', 'slug' => 'owned-admins' ) );
		$this->become_writer_for_project( $project );

		$other_user = $this->factory->user->create();
		$permission = GP::$permission->create(
			array(
				'user_id' => $other_user,
				'action'  => 'admin',
			)
		);

		$this->delete_permission( $project, $permission->id );

		$this->assertNotFalse( GP::$permission->get( $permission->id ), 'A site-wide admin permission is not deleted.' );
		$this->assertTrue( GP::$permission->user_can( $other_user, 'admin' ), 'The other user keeps the admin permission.' );
	}

	public function test_permissions_delete_leaves_a_project_write_permission() {
		$project = $this->factory->project->create( array( 'name' => 'Owned', 'slug' => 'owned-writers' ) );
		$this->become_writer_for_project( $project );

		$permission = GP::$permission->create(
			array(
				'user_id'     => $this->factory->user->create(),
				'action'      => 'write',
				'object_type' => 'project',
				'object_id'   => $project->id,
			)
		);

		$this->delete_permission( $project, $permission->id );

		$this->assertNotFalse( GP::$permission->get( $permission->id ), 'This route only removes validators, so a write permission is not deleted.' );
	}

	public function test_permissions_delete_rejects_a_nonce_issued_for_another_project() {
		$project       = $this->factory->project->create( array( 'name' => 'Owned', 'slug' => 'owned-nonces' ) );
		$other_project = $this->factory->project->create( array( 'name' => 'Other', 'slug' => 'other-nonces' ) );
		$this->become_writer_for_project( $project );

		$permission = $this->create_validator_permission( $project );

		$this->delete_permission( $project, $permission->id, $other_project->id );

		$this->assertNotFalse( GP::$permission->get( $permission->id ), 'A nonce issued for another project does not authorize the request.' );
	}

	/**
	 * Returns the content of the dt element of a project in a projects list.
	 *
	 * @param string $output The page output.
	 * @param string $name   The project name.
	 * @return string The content of the dt element, without the surrounding whitespace.
	 */
	private function project_row( $output, $name ) {
		$this->assertSame( 1, preg_match( '#<dt class="project-[a-z]+">\s*(.*?' . preg_quote( $name, '#' ) . '</a>.*?)\s*</dt>#s', $output, $matches ), "The row of $name." );

		return $matches[1];
	}

	public function test_projects_list_separates_the_row_items_with_a_space() {
		$this->set_admin_user_as_current();
		$this->factory->project->create( array( 'name' => 'Android', 'active' => 0 ) );

		$this->route->index();

		$row = $this->project_row( $this->route->template_output, 'Android' );
		$this->assertSame( 1, preg_match( '#^<a [^>]+>Android</a> <a [^>]+>Edit</a> <a [^>]+>Delete</a> <span class=\'inactive bubble\'>Inactive</span>$#', $row ), $row );
	}

	public function test_projects_list_leaves_out_the_buttons_a_user_cannot_use_without_extra_spaces() {
		$this->factory->project->create( array( 'name' => 'Android', 'active' => 1 ) );

		$this->route->index();

		$this->assertSame( 1, preg_match( '#^<a [^>]+>Android</a>$#', $this->project_row( $this->route->template_output, 'Android' ) ) );
	}

	public function test_projects_list_outputs_the_filtered_row_items_as_they_are() {
		$this->factory->project->create( array( 'name' => 'Android', 'active' => 1 ) );

		add_filter(
			'gp_projects_template_project_items',
			function ( $items, $project ) {
				$items['form'] = '<form class="watch"><input type="hidden" name="project" value="' . esc_attr( $project->id ) . '"></form>';
				return $items;
			},
			10,
			2
		);

		$this->route->index();

		$this->assertStringContainsString( 'Android</a> <form class="watch"><input type="hidden" name="project"', $this->project_row( $this->route->template_output, 'Android' ) );
	}

	public function test_sub_projects_list_separates_the_row_items_with_a_space() {
		$this->set_admin_user_as_current();
		$project = $this->factory->project->create( array( 'name' => 'Apps' ) );
		$this->factory->project->create( array( 'name' => 'Android', 'parent_project_id' => $project->id, 'active' => 0 ) );

		add_filter(
			'gp_project_template_subproject_items',
			function ( $items ) {
				$items['extra'] = '<span class="extra">Extra</span>';
				return $items;
			}
		);

		$this->route->single( $project->path );

		$row = $this->project_row( $this->route->template_output, 'Android' );
		$this->assertSame( 1, preg_match( '#^<a [^>]+>Android</a> <a [^>]+>Edit</a> <a [^>]+>Delete</a> <span class=\'inactive bubble\'>Inactive</span> <span class="extra">Extra</span>$#', $row ), $row );
	}

	public function test_translation_sets_columns_can_be_filtered() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		add_filter(
			'gp_project_template_translation_set_manage_columns',
			function ( $columns, $project ) use ( $set ) {
				$this->assertEquals( $set->project_id, $project->id );
				unset( $columns['gp-column-fuzzy'] );
				$columns['gp-column-reviewers'] = 'Reviewers';
				return $columns;
			},
			10,
			2
		);
		add_action(
			'gp_project_template_translation_set_custom_column',
			function ( $column_name, $translation_set ) {
				echo esc_html( "$column_name of set {$translation_set->id}" );
			},
			10,
			2
		);

		$this->route->single( $set->project->path );
		$output = $this->route->template_output;

		$this->assertStringContainsString( '<th class="gp-column-reviewers">Reviewers</th>', $output );
		$this->assertStringNotContainsString( 'gp-column-fuzzy', $output );
		$this->assertStringNotContainsString( 'class="stats fuzzy"', $output );
		$this->assertMatchesRegularExpression( '#<td class="gp-column-reviewers">\s*gp-column-reviewers of set ' . $set->id . '\s*</td>#', $output );
	}

	public function test_translation_sets_extra_column_still_works() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		add_action(
			'gp_project_template_translation_set_extra',
			function ( $translation_set ) {
				echo esc_html( "Extra of set {$translation_set->id}" );
			}
		);

		$this->route->single( $set->project->path );
		$output = $this->route->template_output;

		$this->assertStringContainsString( '<th class="gp-column-extra">Extra</th>', $output );
		$this->assertMatchesRegularExpression( '#<td class="extra">\s*Extra of set ' . $set->id . '\s*</td>#', $output );
	}
}
