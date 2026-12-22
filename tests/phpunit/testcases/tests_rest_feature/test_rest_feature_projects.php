<?php
/**
 * Feature tests for the projects endpoints.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

/**
 * @group rest-feature
 */
class GP_Test_REST_Feature_Projects extends GP_UnitTestCase_REST_Feature {

	private function project( $args = array() ) {
		return $this->factory->project->create( $args + array( 'active' => 1 ) );
	}

	private function admin() {
		return $this->factory->user->create_admin();
	}

	private function count_rows( $table ) {
		global $wpdb;

		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	private function po( $msgids ) {
		$content = '';
		foreach ( $msgids as $msgid ) {
			$content .= 'msgid "' . $msgid . "\"\nmsgstr \"\"\n\n";
		}

		return $content;
	}

	private function originals_of( $project_id, $status = '+active' ) {
		$singulars = array();
		foreach ( GP::$original->find_many( array( 'project_id' => $project_id, 'status' => $status ) ) as $original ) {
			$singulars[] = $original->singular;
		}
		sort( $singulars );

		return $singulars;
	}

	// GET /projects.

	public function test_lists_every_project_including_children_ordered_by_path() {
		$parent = $this->project( array( 'name' => 'Beta' ) );
		$this->project( array( 'name' => 'Child', 'parent_project_id' => $parent->id ) );
		$this->project( array( 'name' => 'Alpha' ) );

		$response = $this->request( 'GET /projects' );

		$this->assertOutcome( 'GET /projects', 200, '', $response );
		$this->assertSame( array( 'alpha', 'beta', 'beta/child' ), wp_list_pluck( $response['body'], 'path' ) );
		$this->assertSame( 3, $response['headers']['X-WP-Total'] );
		$this->assertSame( 1, $response['headers']['X-WP-TotalPages'] );
		$this->assertStringNotContainsString( 'rel="last"', $response['headers']['Link'] );
	}

	/**
	 * @dataProvider data_filters
	 */
	public function test_filters_the_collection( $query, $expected ) {
		$apps = $this->project( array( 'name' => 'Apps' ) );
		$this->project( array( 'name' => 'Mobile Client', 'slug' => 'phone', 'parent_project_id' => $apps->id ) );
		$themes = $this->project( array( 'name' => 'Themes', 'active' => 0 ) );
		$this->factory->translation_set->create( array( 'project_id' => $themes->id, 'locale' => 'de' ) );

		if ( isset( $query['parent_project_id'] ) && 'apps' === $query['parent_project_id'] ) {
			$query['parent_project_id'] = (string) $apps->id;
		}

		$response = $this->request( 'GET /projects', array( 'query' => $query ) );

		$this->assertOutcome( 'GET /projects', 200, '', $response );
		$this->assertSame( $expected, wp_list_pluck( $response['body'], 'name' ) );
		$this->assertSame( count( $expected ), $response['headers']['X-WP-Total'] );
	}

	public function data_filters() {
		return array(
			'top level'               => array( array( 'parent_project_id' => '0' ), array( 'Apps', 'Themes' ) ),
			'children'                => array( array( 'parent_project_id' => 'apps' ), array( 'Mobile Client' ) ),
			'exact path'              => array( array( 'path' => 'apps/phone' ), array( 'Mobile Client' ) ),
			'partial path is no path' => array( array( 'path' => 'phone' ), array() ),
			'locale'                  => array( array( 'locale' => 'de' ), array( 'Themes' ) ),
			'locale without sets'     => array( array( 'locale' => 'fr' ), array() ),
			'search by name'          => array( array( 'search' => 'obile' ), array( 'Mobile Client' ) ),
			'search by slug'          => array( array( 'search' => 'phon' ), array( 'Mobile Client' ) ),
			'percent is literal'      => array( array( 'search' => '%' ), array() ),
			'underscore is literal'   => array( array( 'search' => '_' ), array() ),
			'active'                  => array( array( 'active' => 'true' ), array( 'Apps', 'Mobile Client' ) ),
			'inactive'                => array( array( 'active' => 'false' ), array( 'Themes' ) ),
			'combined'                => array( array( 'active' => 'true', 'parent_project_id' => '0' ), array( 'Apps' ) ),
		);
	}

	public function test_paginates_with_links_that_keep_the_filters() {
		foreach ( range( 1, 5 ) as $number ) {
			$this->project( array( 'name' => 'P' . $number ) );
		}

		$response = $this->request( 'GET /projects', array( 'query' => array( 'per_page' => '2', 'page' => '2', 'active' => 'true' ) ) );

		$this->assertOutcome( 'GET /projects', 200, '', $response );
		$this->assertSame( array( 'P3', 'P4' ), wp_list_pluck( $response['body'], 'name' ) );
		$this->assertSame( 5, $response['headers']['X-WP-Total'] );
		$this->assertSame( 3, $response['headers']['X-WP-TotalPages'] );
		foreach ( array( 'first', 'prev', 'next', 'last' ) as $rel ) {
			$this->assertStringContainsString( 'rel="' . $rel . '"', $response['headers']['Link'] );
		}
		$this->assertStringContainsString( 'active=1', $response['headers']['Link'] );
		$this->assertStringContainsString( 'per_page=2', $response['headers']['Link'] );
	}

	public function test_returns_ten_items_by_default_and_no_link_header_with_an_offset() {
		foreach ( range( 1, 11 ) as $number ) {
			$this->project();
		}

		$default = $this->request( 'GET /projects' );
		$offset  = $this->request( 'GET /projects', array( 'query' => array( 'offset' => '9' ) ) );

		$this->assertCount( 10, $default['body'] );
		$this->assertCount( 2, $offset['body'] );
		$this->assertSame( 11, $offset['headers']['X-WP-Total'] );
		$this->assertStringNotContainsString( 'rel="next"', $offset['headers']['Link'] );
	}

	public function test_a_page_past_the_end_points_back_at_the_last_page() {
		$this->project();
		$this->project();

		$response = $this->request( 'GET /projects', array( 'query' => array( 'per_page' => '1', 'page' => '9' ) ) );

		$this->assertSame( array(), $response['body'] );
		$this->assertStringContainsString( 'page=2>; rel="prev"', $response['headers']['Link'] );
		$this->assertStringNotContainsString( 'rel="next"', $response['headers']['Link'] );
	}

	public function test_list_refuses_an_unknown_locale() {
		$response = $this->request( 'GET /projects', array( 'query' => array( 'locale' => 'nope' ) ) );

		$this->assertOutcome( 'GET /projects', 400, 'glotpress_invalid_locale', $response );
	}

	public function test_list_refuses_page_with_offset() {
		$response = $this->request( 'GET /projects', array( 'query' => array( 'page' => '1', 'offset' => '1' ) ) );

		$this->assertOutcome( 'GET /projects', 400, 'glotpress_invalid_pagination', $response );
	}

	/**
	 * @dataProvider data_invalid_list_arguments
	 */
	public function test_list_refuses_invalid_arguments( $query ) {
		$response = $this->request( 'GET /projects', array( 'query' => $query ) );

		$this->assertOutcome( 'GET /projects', 400, 'rest_invalid_param', $response );
	}

	public function data_invalid_list_arguments() {
		return array(
			array( array( 'page' => '0' ) ),
			array( array( 'per_page' => '0' ) ),
			array( array( 'per_page' => '101' ) ),
			array( array( 'offset' => '-1' ) ),
			array( array( 'parent_project_id' => '-1' ) ),
			array( array( 'parent_project_id' => 'abc' ) ),
			array( array( 'active' => 'maybe' ) ),
			array( array( 'search' => array( 'a' ) ) ),
		);
	}

	// GET /projects/{id}.

	public function test_reads_a_project_anonymously() {
		$parent  = $this->project( array( 'name' => 'Parent' ) );
		$project = $this->project( array( 'name' => 'Child', 'parent_project_id' => $parent->id, 'source_url_template' => 'https://example.org/%file%', 'active' => 0 ) );

		$response = $this->request( 'GET /projects/' . $project->id );

		$this->assertOutcome( 'GET /projects/{id}', 200, '', $response );
		$this->assertSame( (int) $parent->id, $response['body']['parent_project_id'] );
		$this->assertSame( 'parent/child', $response['body']['path'] );
		$this->assertSame( 'https://example.org/%file%', $response['body']['source_url_template'] );
		$this->assertFalse( $response['body']['active'] );
		$this->assertSame( rest_url( 'glotpress/v1/projects/' . $parent->id ), $response['body']['_links']['up'][0]['href'] );
		$this->assertSame( rest_url( 'glotpress/v1/projects' ), $response['body']['_links']['collection'][0]['href'] );
	}

	public function test_a_top_level_project_has_a_null_parent_and_no_up_link() {
		$project = $this->project();

		$response = $this->request( 'GET /projects/' . $project->id );

		$this->assertNull( $response['body']['parent_project_id'] );
		$this->assertArrayNotHasKey( 'up', $response['body']['_links'] );
	}

	public function test_reading_a_missing_project_is_refused() {
		$response = $this->request( 'GET /projects/999999' );

		$this->assertOutcome( 'GET /projects/{id}', 404, 'glotpress_project_not_found', $response );
	}

	public function test_a_non_numeric_project_id_matches_no_route() {
		$response = $this->request( 'GET /projects/abc' );

		$this->assertOutcome( 'GET /projects/{id}', 404, 'rest_no_route', $response );
	}

	// POST /projects.

	public function test_an_admin_creates_a_project_with_the_defaults() {
		$response = $this->request( 'POST /projects', array( 'as' => $this->admin(), 'json' => array( 'name' => 'My Plugin' ) ) );

		$this->assertOutcome( 'POST /projects', 201, '', $response );
		$this->assertSame( rest_url( 'glotpress/v1/projects/' . $response['body']['id'] ), $response['headers']['Location'] );
		$this->assertSame( 'my-plugin', $response['body']['slug'] );
		$this->assertSame( 'my-plugin', $response['body']['path'] );
		$this->assertSame( '', $response['body']['description'] );
		$this->assertNull( $response['body']['parent_project_id'] );
		$this->assertTrue( $response['body']['active'] );
		$this->assertSame( 'My Plugin', GP::$project->get( $response['body']['id'] )->name );
	}

	public function test_a_writer_of_the_parent_creates_a_child_with_every_field() {
		$parent = $this->project( array( 'name' => 'Parent' ) );
		$writer = $this->user_with_permission( 'write', 'project', $parent->id );

		$response = $this->request(
			'POST /projects',
			array(
				'as'   => $writer,
				'json' => array(
					'name'                => 'Child',
					'slug'                => 'kid',
					'description'         => 'A child.',
					'parent_project_id'   => (int) $parent->id,
					'source_url_template' => 'https://example.org/%file%',
					'active'              => false,
				),
			)
		);

		$this->assertOutcome( 'POST /projects', 201, '', $response );
		$this->assertSame( 'parent/kid', $response['body']['path'] );
		$stored = GP::$project->get( $response['body']['id'] );
		$this->assertSame( (int) $parent->id, (int) $stored->parent_project_id );
		$this->assertSame( 'A child.', $stored->description );
		$this->assertSame( 'https://example.org/%file%', $stored->source_url_template );
		$this->assertSame( 0, (int) $stored->active );
	}

	public function test_a_global_writer_creates_a_top_level_project() {
		$writer = $this->user_with_permission( 'write', 'project' );

		$response = $this->request( 'POST /projects', array( 'as' => $writer, 'json' => array( 'name' => 'Top', 'parent_project_id' => null ) ) );

		$this->assertOutcome( 'POST /projects', 201, '', $response );
		$this->assertNull( $response['body']['parent_project_id'] );
	}

	public function test_creating_without_a_name_is_refused() {
		$response = $this->request( 'POST /projects', array( 'as' => $this->admin(), 'json' => array( 'slug' => 'x' ) ) );

		$this->assertSame( 0, $this->count_rows( 'gp_projects' ) );
		$this->assertOutcome( 'POST /projects', 400, 'rest_missing_callback_param', $response );
	}

	/**
	 * @dataProvider data_invalid_project_fields
	 */
	public function test_creating_with_a_wrong_type_is_refused( $fields ) {
		$response = $this->request( 'POST /projects', array( 'as' => $this->admin(), 'json' => $fields + array( 'name' => 'X' ) ) );

		$this->assertOutcome( 'POST /projects', 400, 'rest_invalid_param', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_projects' ) );
	}

	public function data_invalid_project_fields() {
		return array(
			array( array( 'name' => array( 'a' ) ) ),
			array( array( 'slug' => array( 'a' ) ) ),
			array( array( 'description' => array( 'a' ) ) ),
			array( array( 'source_url_template' => array( 'a' ) ) ),
			array( array( 'parent_project_id' => 'abc' ) ),
			array( array( 'parent_project_id' => 0 ) ),
			array( array( 'active' => 'maybe' ) ),
		);
	}

	public function test_anonymous_callers_cannot_create() {
		$response = $this->request( 'POST /projects', array( 'json' => array( 'name' => 'X' ) ) );

		$this->assertOutcome( 'POST /projects', 401, 'rest_forbidden', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_projects' ) );
	}

	/**
	 * @dataProvider data_creators_without_the_right
	 */
	public function test_creating_without_the_write_right_on_the_parent_is_refused( $holder, $under_parent ) {
		$parent = $this->project();
		$other  = $this->project();
		$users  = array(
			'plain'        => null,
			'other writer' => $other,
			'own writer'   => $parent,
		);
		$user   = $users[ $holder ] ? $this->user_with_permission( 'write', 'project', $users[ $holder ]->id ) : $this->factory->user->create();
		$json   = array( 'name' => 'X' ) + ( $under_parent ? array( 'parent_project_id' => (int) $parent->id ) : array() );

		$response = $this->request( 'POST /projects', array( 'as' => $user, 'json' => $json ) );

		$this->assertOutcome( 'POST /projects', 403, 'glotpress_forbidden', $response );
		$this->assertSame( 2, $this->count_rows( 'gp_projects' ) );
	}

	public function data_creators_without_the_right() {
		return array(
			'plain user, child'                 => array( 'plain', true ),
			'plain user, top level'             => array( 'plain', false ),
			'writer of another project, child'  => array( 'other writer', true ),
			'writer of one project, top level'  => array( 'own writer', false ),
		);
	}

	public function test_creating_under_a_missing_parent_is_refused() {
		$response = $this->request( 'POST /projects', array( 'as' => $this->admin(), 'json' => array( 'name' => 'X', 'parent_project_id' => 999999 ) ) );

		$this->assertOutcome( 'POST /projects', 404, 'glotpress_project_not_found', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_projects' ) );
	}

	/**
	 * @dataProvider data_names_failing_validation
	 */
	public function test_creating_with_a_name_that_fails_validation_is_refused( $name ) {
		$response = $this->request( 'POST /projects', array( 'as' => $this->admin(), 'json' => array( 'name' => $name ) ) );

		$this->assertOutcome( 'POST /projects', 422, 'glotpress_invalid_project', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_projects' ) );
	}

	public function data_names_failing_validation() {
		return array(
			'empty name' => array( '' ),
			'empty slug' => array( '!!!' ),
		);
	}

	public function test_a_storage_failure_on_create_is_reported() {
		$admin = $this->admin();

		$response = $this->with_failing_queries(
			'/^\s*INSERT INTO\s+`?\w*gp_projects\b/i',
			function () use ( $admin ) {
				return $this->request( 'POST /projects', array( 'as' => $admin, 'json' => array( 'name' => 'X' ) ) );
			}
		);

		$this->assertOutcome( 'POST /projects', 500, 'glotpress_project_storage_failed', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_projects' ) );
	}

	// PATCH /projects/{id}.

	public function test_a_writer_changes_only_the_sent_fields() {
		$project = $this->project( array( 'name' => 'Old', 'description' => 'Keep me', 'active' => 0 ) );
		$writer  = $this->user_with_permission( 'write', 'project', $project->id );

		$response = $this->request( 'PATCH /projects/' . $project->id, array( 'as' => $writer, 'json' => array( 'name' => 'New' ) ) );

		$this->assertOutcome( 'PATCH /projects/{id}', 200, '', $response );
		$stored = GP::$project->get( $project->id );
		$this->assertSame( 'New', $stored->name );
		$this->assertSame( 'Keep me', $stored->description );
		$this->assertSame( $project->slug, $stored->slug );
		$this->assertSame( 0, (int) $stored->active );
	}

	public function test_an_admin_changes_every_field_and_the_paths_follow_the_slug() {
		$project = $this->project( array( 'name' => 'Old' ) );
		$child   = $this->project( array( 'name' => 'Child', 'parent_project_id' => $project->id ) );

		$response = $this->request(
			'PATCH /projects/' . $project->id,
			array(
				'as'   => $this->admin(),
				'json' => array(
					'slug'                => 'renamed',
					'description'         => 'D',
					'source_url_template' => 'https://example.org/%file%',
					'active'              => false,
				),
			)
		);

		$this->assertOutcome( 'PATCH /projects/{id}', 200, '', $response );
		$this->assertSame( 'renamed', $response['body']['path'] );
		$this->assertFalse( $response['body']['active'] );
		$this->assertSame( 'D', $response['body']['description'] );
		$this->assertSame( 'renamed/child', GP::$project->get( $child->id )->path );
	}

	public function test_a_writer_of_both_moves_a_project_under_a_new_parent() {
		$project = $this->project( array( 'name' => 'Mover' ) );
		$parent  = $this->project( array( 'name' => 'Home' ) );
		$writer  = $this->user_with_permission( 'write', 'project', $project->id );
		GP::$permission->create( array( 'user_id' => $writer, 'action' => 'write', 'object_type' => 'project', 'object_id' => $parent->id ) );

		$response = $this->request( 'PATCH /projects/' . $project->id, array( 'as' => $writer, 'json' => array( 'parent_project_id' => (int) $parent->id ) ) );

		$this->assertOutcome( 'PATCH /projects/{id}', 200, '', $response );
		$this->assertSame( 'home/mover', $response['body']['path'] );
		$this->assertSame( (int) $parent->id, (int) GP::$project->get( $project->id )->parent_project_id );
	}

	public function test_a_null_parent_moves_a_project_to_the_top_level() {
		$parent  = $this->project( array( 'name' => 'Home' ) );
		$project = $this->project( array( 'name' => 'Mover', 'parent_project_id' => $parent->id ) );

		$response = $this->request( 'PATCH /projects/' . $project->id, array( 'as' => $this->admin(), 'json' => array( 'parent_project_id' => null ) ) );

		$this->assertOutcome( 'PATCH /projects/{id}', 200, '', $response );
		$this->assertNull( $response['body']['parent_project_id'] );
		$this->assertSame( 'mover', $response['body']['path'] );
	}

	public function test_a_writer_may_send_back_the_null_parent_of_a_top_level_project() {
		$project = $this->project();
		$writer  = $this->user_with_permission( 'write', 'project', $project->id );

		$response = $this->request( 'PATCH /projects/' . $project->id, array( 'as' => $writer, 'json' => array( 'parent_project_id' => null, 'name' => 'New' ) ) );

		$this->assertOutcome( 'PATCH /projects/{id}', 200, '', $response );
		$this->assertSame( 'New', $response['body']['name'] );
	}

	/**
	 * @dataProvider data_moves_into_the_own_tree
	 */
	public function test_moving_a_project_into_its_own_tree_is_refused( $target ) {
		$project = $this->project();
		$child   = $this->project( array( 'parent_project_id' => $project->id ) );
		$parent  = 'self' === $target ? $project : $child;

		$response = $this->request( 'PATCH /projects/' . $project->id, array( 'as' => $this->admin(), 'json' => array( 'parent_project_id' => (int) $parent->id ) ) );

		$this->assertOutcome( 'PATCH /projects/{id}', 400, 'rest_invalid_param', $response );
		$this->assertSame( 0, (int) GP::$project->get( $project->id )->parent_project_id );
	}

	public function data_moves_into_the_own_tree() {
		return array(
			'under itself' => array( 'self' ),
			'under child'  => array( 'child' ),
		);
	}

	/**
	 * @dataProvider data_invalid_project_fields
	 */
	public function test_updating_with_a_wrong_type_is_refused( $fields ) {
		$project = $this->project( array( 'name' => 'Old' ) );

		$response = $this->request( 'PATCH /projects/' . $project->id, array( 'as' => $this->admin(), 'json' => $fields ) );

		$this->assertOutcome( 'PATCH /projects/{id}', 400, 'rest_invalid_param', $response );
		$this->assertSame( 'Old', GP::$project->get( $project->id )->name );
	}

	public function test_anonymous_callers_cannot_update() {
		$project = $this->project( array( 'name' => 'Old' ) );

		$response = $this->request( 'PATCH /projects/' . $project->id, array( 'json' => array( 'name' => 'New' ) ) );

		$this->assertOutcome( 'PATCH /projects/{id}', 401, 'rest_forbidden', $response );
		$this->assertSame( 'Old', GP::$project->get( $project->id )->name );
	}

	public function test_updating_without_the_write_right_is_refused() {
		$project = $this->project( array( 'name' => 'Old' ) );
		$writer  = $this->user_with_permission( 'write', 'project', $this->project()->id );

		$response = $this->request( 'PATCH /projects/' . $project->id, array( 'as' => $writer, 'json' => array( 'name' => 'New' ) ) );

		$this->assertOutcome( 'PATCH /projects/{id}', 403, 'glotpress_forbidden', $response );
		$this->assertSame( 'Old', GP::$project->get( $project->id )->name );
	}

	/**
	 * @dataProvider data_moves_without_the_right
	 */
	public function test_moving_without_the_write_right_on_the_target_is_refused( $to_top_level ) {
		$parent  = $this->project();
		$target  = $this->project();
		$project = $this->project( array( 'parent_project_id' => $parent->id ) );
		$writer  = $this->user_with_permission( 'write', 'project', $project->id );

		$response = $this->request(
			'PATCH /projects/' . $project->id,
			array(
				'as'   => $writer,
				'json' => array( 'parent_project_id' => $to_top_level ? null : (int) $target->id ),
			)
		);

		$this->assertOutcome( 'PATCH /projects/{id}', 403, 'glotpress_forbidden', $response );
		$this->assertSame( (int) $parent->id, (int) GP::$project->get( $project->id )->parent_project_id );
	}

	public function data_moves_without_the_right() {
		return array(
			'to the top level'  => array( true ),
			'to another parent' => array( false ),
		);
	}

	public function test_updating_a_missing_project_is_refused() {
		$response = $this->request( 'PATCH /projects/999999', array( 'as' => $this->admin(), 'json' => array( 'name' => 'X' ) ) );

		$this->assertOutcome( 'PATCH /projects/{id}', 404, 'glotpress_project_not_found', $response );
	}

	public function test_moving_under_a_missing_parent_is_refused() {
		$project = $this->project();

		$response = $this->request( 'PATCH /projects/' . $project->id, array( 'as' => $this->admin(), 'json' => array( 'parent_project_id' => 999999 ) ) );

		$this->assertOutcome( 'PATCH /projects/{id}', 404, 'glotpress_project_not_found', $response );
		$this->assertSame( 0, (int) GP::$project->get( $project->id )->parent_project_id );
	}

	public function test_updating_to_an_empty_name_is_refused() {
		$project = $this->project( array( 'name' => 'Old' ) );

		$response = $this->request( 'PATCH /projects/' . $project->id, array( 'as' => $this->admin(), 'json' => array( 'name' => '' ) ) );

		$this->assertOutcome( 'PATCH /projects/{id}', 422, 'glotpress_invalid_project', $response );
		$this->assertSame( 'Old', GP::$project->get( $project->id )->name );
	}

	public function test_a_storage_failure_on_update_is_reported() {
		$project = $this->project( array( 'name' => 'Old' ) );
		$admin   = $this->admin();

		$response = $this->with_failing_queries(
			'/^\s*UPDATE\s+`?\w*gp_projects\b/i',
			function () use ( $admin, $project ) {
				return $this->request( 'PATCH /projects/' . $project->id, array( 'as' => $admin, 'json' => array( 'name' => 'New' ) ) );
			}
		);

		$this->assertOutcome( 'PATCH /projects/{id}', 500, 'glotpress_project_storage_failed', $response );
	}

	// DELETE /projects/{id}.

	public function test_a_user_with_the_delete_right_deletes_an_empty_project() {
		$project = $this->project();
		$user    = $this->user_with_permission( 'delete', 'project', $project->id );

		$response = $this->request( 'DELETE /projects/' . $project->id, array( 'as' => $user ) );

		$this->assertOutcome( 'DELETE /projects/{id}', 204, '', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_projects' ) );
	}

	public function test_force_deletes_everything_under_the_project() {
		$project = $this->project();
		$child   = $this->project( array( 'parent_project_id' => $project->id ) );
		$set     = $this->factory->translation_set->create( array( 'project_id' => $project->id, 'locale' => 'de' ) );
		$this->factory->translation->create_with_original_for_translation_set( $set, array( 'status' => 'current' ) );
		$this->factory->original->create( array( 'project_id' => $child->id ) );

		$response = $this->request( 'DELETE /projects/' . $project->id, array( 'as' => $this->admin(), 'query' => array( 'force' => 'true' ) ) );

		$this->assertOutcome( 'DELETE /projects/{id}', 204, '', $response );
		foreach ( array( 'gp_projects', 'gp_translation_sets', 'gp_originals', 'gp_translations' ) as $table ) {
			$this->assertSame( 0, $this->count_rows( $table ), $table );
		}
	}

	/**
	 * @dataProvider data_deletion_blockers
	 */
	public function test_deleting_a_project_with_content_needs_force( $blocker, $counts ) {
		$project = $this->project();

		if ( 'sub_project' === $blocker ) {
			$this->project( array( 'parent_project_id' => $project->id ) );
		} elseif ( 'original' === $blocker ) {
			$this->factory->original->create( array( 'project_id' => $project->id ) );
		} else {
			$set = $this->factory->translation_set->create( array( 'project_id' => $project->id, 'locale' => 'de' ) );
			if ( 'translation' === $blocker ) {
				$this->factory->translation->create_with_original_for_translation_set( $set );
			}
		}

		$response = $this->request( 'DELETE /projects/' . $project->id, array( 'as' => $this->admin(), 'query' => array( 'force' => 'false' ) ) );

		$this->assertOutcome( 'DELETE /projects/{id}', 409, 'glotpress_project_has_children', $response );
		$this->assertSame( $counts, $response['body']['data']['counts'] );
		$this->assertNotEmpty( GP::$project->get( $project->id ) );
	}

	public function data_deletion_blockers() {
		$counts = array(
			'sub_projects'     => 0,
			'originals'        => 0,
			'translation_sets' => 0,
			'translations'     => 0,
		);

		return array(
			'sub project'  => array( 'sub_project', array_merge( $counts, array( 'sub_projects' => 1 ) ) ),
			'original'     => array( 'original', array_merge( $counts, array( 'originals' => 1 ) ) ),
			'empty set'    => array( 'set', array_merge( $counts, array( 'translation_sets' => 1 ) ) ),
			'translation'  => array( 'translation', array_merge( $counts, array( 'originals' => 1, 'translation_sets' => 1, 'translations' => 1 ) ) ),
		);
	}

	public function test_deleting_with_a_non_boolean_force_is_refused() {
		$project = $this->project();

		$response = $this->request( 'DELETE /projects/' . $project->id, array( 'as' => $this->admin(), 'query' => array( 'force' => 'maybe' ) ) );

		$this->assertSame( 400, $response['status'] );
		$this->assertSame( 'rest_invalid_param', $response['body']['code'] );
		$this->assertSame( 1, $this->count_rows( 'gp_projects' ) );
	}

	public function test_anonymous_callers_cannot_delete() {
		$project = $this->project();

		$response = $this->request( 'DELETE /projects/' . $project->id );

		$this->assertOutcome( 'DELETE /projects/{id}', 401, 'rest_forbidden', $response );
		$this->assertSame( 1, $this->count_rows( 'gp_projects' ) );
	}

	public function test_the_write_right_does_not_allow_deleting() {
		$project = $this->project();
		$writer  = $this->user_with_permission( 'write', 'project', $project->id );

		$response = $this->request( 'DELETE /projects/' . $project->id, array( 'as' => $writer ) );

		$this->assertOutcome( 'DELETE /projects/{id}', 403, 'glotpress_forbidden', $response );
		$this->assertSame( 1, $this->count_rows( 'gp_projects' ) );
	}

	public function test_deleting_a_missing_project_is_refused() {
		$response = $this->request( 'DELETE /projects/999999', array( 'as' => $this->admin() ) );

		$this->assertOutcome( 'DELETE /projects/{id}', 404, 'glotpress_project_not_found', $response );
	}

	public function test_a_storage_failure_on_delete_is_reported() {
		$project = $this->project();
		$admin   = $this->admin();

		$response = $this->with_failing_queries(
			'/^\s*DELETE FROM\s+`?\w*gp_projects\b/i',
			function () use ( $admin, $project ) {
				return $this->request( 'DELETE /projects/' . $project->id, array( 'as' => $admin ) );
			}
		);

		$this->assertOutcome( 'DELETE /projects/{id}', 500, 'glotpress_project_storage_failed', $response );
		$this->assertSame( 1, $this->count_rows( 'gp_projects' ) );
	}

	// POST /projects/{id}/branch.

	public function test_branching_copies_the_contents_and_prefills_the_fields() {
		$source = $this->project( array( 'name' => 'Source', 'description' => 'D', 'source_url_template' => 'https://example.org/%file%', 'active' => 0 ) );
		$child  = $this->project( array( 'name' => 'Sub', 'parent_project_id' => $source->id ) );
		$set    = $this->factory->translation_set->create( array( 'project_id' => $source->id, 'locale' => 'de' ) );
		$this->factory->translation->create_with_original_for_translation_set( $set, array( 'status' => 'current' ) );
		$this->factory->original->create( array( 'project_id' => $child->id ) );
		GP::$glossary->create( array( 'translation_set_id' => $set->id, 'description' => 'G' ) );

		$response = $this->request( 'POST /projects/' . $source->id . '/branch', array( 'as' => $this->admin(), 'json' => array( 'name' => 'Branch' ) ) );

		$this->assertOutcome( 'POST /projects/{id}/branch', 201, '', $response );
		$id = $response['body']['id'];
		$this->assertSame( rest_url( 'glotpress/v1/projects/' . $id ), $response['headers']['Location'] );
		$this->assertSame( 'D', $response['body']['description'] );
		$this->assertSame( 'https://example.org/%file%', $response['body']['source_url_template'] );
		$this->assertFalse( $response['body']['active'] );
		$this->assertNull( $response['body']['parent_project_id'] );
		$this->assertCount( 1, $this->originals_of( $id ) );
		$this->assertCount( 1, GP::$translation_set->by_project_id( $id ) );
		$this->assertSame( 4, $this->count_rows( 'gp_projects' ) );
		$this->assertSame( 4, $this->count_rows( 'gp_originals' ) );
		$this->assertSame( 2, $this->count_rows( 'gp_translations' ) );
		$this->assertSame( 2, $this->count_rows( 'gp_glossaries' ) );
		$this->assertNotEmpty( GP::$project->by_path( 'branch/sub' ) );
	}

	public function test_a_writer_of_source_and_target_branches_under_a_parent() {
		$source = $this->project( array( 'description' => 'D' ) );
		$parent = $this->project( array( 'name' => 'Home' ) );
		$writer = $this->user_with_permission( 'write', 'project', $source->id );
		GP::$permission->create( array( 'user_id' => $writer, 'action' => 'write', 'object_type' => 'project', 'object_id' => $parent->id ) );

		$response = $this->request(
			'POST /projects/' . $source->id . '/branch',
			array(
				'as'   => $writer,
				'json' => array(
					'name'                => 'Two',
					'slug'                => 'v2',
					'description'         => '',
					'source_url_template' => 'https://example.org/v2',
					'parent_project_id'   => (int) $parent->id,
				),
			)
		);

		$this->assertOutcome( 'POST /projects/{id}/branch', 201, '', $response );
		$this->assertSame( 'home/v2', $response['body']['path'] );
		$this->assertSame( '', $response['body']['description'] );
		$this->assertSame( 'https://example.org/v2', $response['body']['source_url_template'] );
		$this->assertTrue( $response['body']['active'] );
	}

	public function test_branching_without_a_name_is_refused() {
		$source = $this->project();

		$response = $this->request( 'POST /projects/' . $source->id . '/branch', array( 'as' => $this->admin(), 'json' => array( 'slug' => 'x' ) ) );

		$this->assertSame( 1, $this->count_rows( 'gp_projects' ) );
		$this->assertOutcome( 'POST /projects/{id}/branch', 400, 'rest_missing_callback_param', $response );
	}

	public function test_anonymous_callers_cannot_branch() {
		$source = $this->project();

		$response = $this->request( 'POST /projects/' . $source->id . '/branch', array( 'json' => array( 'name' => 'X' ) ) );

		$this->assertOutcome( 'POST /projects/{id}/branch', 401, 'rest_forbidden', $response );
		$this->assertSame( 1, $this->count_rows( 'gp_projects' ) );
	}

	/**
	 * @dataProvider data_branchers_without_the_right
	 */
	public function test_branching_without_both_rights_is_refused( $writes, $under_parent ) {
		$source = $this->project();
		$parent = $this->project();
		$user   = $this->factory->user->create();
		if ( $writes ) {
			$object = 'source' === $writes ? $source : $parent;
			GP::$permission->create( array( 'user_id' => $user, 'action' => 'write', 'object_type' => 'project', 'object_id' => $object->id ) );
		}
		$json = array( 'name' => 'X' ) + ( $under_parent ? array( 'parent_project_id' => (int) $parent->id ) : array() );

		$response = $this->request( 'POST /projects/' . $source->id . '/branch', array( 'as' => $user, 'json' => $json ) );

		$this->assertOutcome( 'POST /projects/{id}/branch', 403, 'glotpress_forbidden', $response );
		$this->assertSame( 2, $this->count_rows( 'gp_projects' ) );
	}

	public function data_branchers_without_the_right() {
		return array(
			'plain user'                    => array( null, true ),
			'source writer, top level'      => array( 'source', false ),
			'source writer, foreign parent' => array( 'source', true ),
			'parent writer only'            => array( 'parent', true ),
		);
	}

	public function test_branching_a_missing_project_is_refused() {
		$response = $this->request( 'POST /projects/999999/branch', array( 'as' => $this->admin(), 'json' => array( 'name' => 'X' ) ) );

		$this->assertOutcome( 'POST /projects/{id}/branch', 404, 'glotpress_project_not_found', $response );
	}

	public function test_branching_under_a_missing_parent_is_refused() {
		$source = $this->project();

		$response = $this->request( 'POST /projects/' . $source->id . '/branch', array( 'as' => $this->admin(), 'json' => array( 'name' => 'X', 'parent_project_id' => 999999 ) ) );

		$this->assertOutcome( 'POST /projects/{id}/branch', 404, 'glotpress_project_not_found', $response );
		$this->assertSame( 1, $this->count_rows( 'gp_projects' ) );
	}

	public function test_branching_with_an_empty_name_is_refused() {
		$source = $this->project();

		$response = $this->request( 'POST /projects/' . $source->id . '/branch', array( 'as' => $this->admin(), 'json' => array( 'name' => '' ) ) );

		$this->assertOutcome( 'POST /projects/{id}/branch', 422, 'glotpress_invalid_project', $response );
		$this->assertSame( 1, $this->count_rows( 'gp_projects' ) );
	}

	public function test_a_storage_failure_on_branch_is_reported() {
		$source = $this->project();
		$admin  = $this->admin();

		$response = $this->with_failing_queries(
			'/^\s*INSERT INTO\s+`?\w*gp_projects\b/i',
			function () use ( $admin, $source ) {
				return $this->request( 'POST /projects/' . $source->id . '/branch', array( 'as' => $admin, 'json' => array( 'name' => 'X' ) ) );
			}
		);

		$this->assertSame( 1, $this->count_rows( 'gp_projects' ) );
		$this->assertOutcome( 'POST /projects/{id}/branch', 500, 'glotpress_project_storage_failed', $response );
	}

	/**
	 * @dataProvider data_copied_tables
	 */
	public function test_an_incomplete_copy_is_reported_and_names_the_partial_project( $table ) {
		$source = $this->project();
		$set    = $this->factory->translation_set->create( array( 'project_id' => $source->id, 'locale' => 'de' ) );
		$this->factory->translation->create_with_original_for_translation_set( $set, array( 'status' => 'current' ) );
		$admin = $this->admin();

		$response = $this->with_failing_queries(
			'/^\s*INSERT INTO\s+`?\w*' . $table . '\b/i',
			function () use ( $admin, $source ) {
				return $this->request( 'POST /projects/' . $source->id . '/branch', array( 'as' => $admin, 'json' => array( 'name' => 'Branch' ) ) );
			}
		);

		$partial = GP::$project->by_path( 'branch' );
		$this->assertSame( (int) $partial->id, $response['body']['data']['project_id'] );
		$this->assertOutcome( 'POST /projects/{id}/branch', 500, 'glotpress_project_storage_failed', $response );
	}

	public function data_copied_tables() {
		return array(
			'originals'        => array( 'gp_originals' ),
			'translation sets' => array( 'gp_translation_sets' ),
			'translations'     => array( 'gp_translations' ),
		);
	}

	// Projects hidden by the `gp_projects` filter.

	/**
	 * Hides the project named `Hidden` from the project listings.
	 */
	private function hide_projects() {
		add_filter(
			'gp_projects',
			static function ( $projects ) {
				return array_filter(
					(array) $projects,
					static function ( $project ) {
						return 'Hidden' !== $project->name;
					}
				);
			}
		);
	}

	public function test_hidden_projects_and_their_sub_trees_are_not_listed() {
		$hidden = $this->project( array( 'name' => 'Hidden' ) );
		$this->project( array( 'name' => 'Below', 'parent_project_id' => $hidden->id ) );
		$this->project( array( 'name' => 'Open' ) );
		$this->project( array( 'name' => 'Public' ) );
		$this->hide_projects();

		$response = $this->request( 'GET /projects', array( 'query' => array( 'per_page' => '1', 'page' => '2' ) ) );

		$this->assertOutcome( 'GET /projects', 200, '', $response );
		$this->assertSame( array( 'Public' ), wp_list_pluck( $response['body'], 'name' ) );
		$this->assertSame( 2, $response['headers']['X-WP-Total'] );
		$this->assertSame( 2, $response['headers']['X-WP-TotalPages'] );
	}

	/**
	 * @dataProvider data_hidden_projects
	 */
	public function test_a_hidden_project_is_not_found( $which ) {
		$ids           = array();
		$ids['hidden'] = $this->project( array( 'name' => 'Hidden' ) )->id;
		$ids['below']  = $this->project( array( 'name' => 'Below', 'parent_project_id' => $ids['hidden'] ) )->id;
		$this->hide_projects();

		$response = $this->request( 'GET /projects/' . $ids[ $which ] );

		$this->assertOutcome( 'GET /projects/{id}', 404, 'glotpress_project_not_found', $response );
	}

	public function data_hidden_projects() {
		return array( array( 'hidden' ), array( 'below' ) );
	}

	// POST /projects/{id}/import-originals.

	private function import_originals( $project_id, $json, $args = array() ) {
		return $this->request( 'POST /projects/' . $project_id . '/import-originals', $args + array( 'json' => $json ) );
	}

	public function test_a_writer_imports_and_reimports_originals() {
		$project = $this->project();
		$writer  = $this->user_with_permission( 'write', 'project', $project->id );

		$first  = $this->import_originals( $project->id, array( 'format' => 'po', 'content' => $this->po( array( 'Apple', 'Zebra crossing' ) ) ), array( 'as' => $writer ) );
		$second = $this->import_originals( $project->id, array( 'format' => 'po', 'content' => "#. A fruit.\n" . $this->po( array( 'Apple', 'Completely unrelated words' ) ) ), array( 'as' => $writer ) );

		$this->assertOutcome( 'POST /projects/{id}/import-originals', 200, '', $second );
		$this->assertSame(
			array(
				'project_id' => (int) $project->id,
				'format'     => 'po',
				'added'      => 2,
				'updated'    => 0,
				'fuzzied'    => 0,
				'obsoleted'  => 0,
				'errors'     => 0,
			),
			$first['body']
		);
		$this->assertSame( 1, $second['body']['added'] );
		$this->assertSame( 1, $second['body']['updated'] );
		$this->assertSame( 1, $second['body']['obsoleted'] );
		$this->assertSame( array( 'Apple', 'Completely unrelated words' ), $this->originals_of( $project->id ) );
		$this->assertSame( array( 'Zebra crossing' ), $this->originals_of( $project->id, '-obsolete' ) );
	}

	/**
	 * @dataProvider data_originals_formats
	 */
	public function test_imports_originals_of_each_text_format( $format, $content ) {
		$project = $this->project();

		$response = $this->import_originals( $project->id, array( 'format' => $format, 'content' => $content ), array( 'as' => $this->admin() ) );

		$this->assertOutcome( 'POST /projects/{id}/import-originals', 200, '', $response );
		$this->assertSame( $format, $response['body']['format'] );
		$this->assertSame( 1, $response['body']['added'] );
		$this->assertSame( array( 'Hello' ), $this->originals_of( $project->id ) );
	}

	public function data_originals_formats() {
		return array(
			'po'         => array( 'po', "msgid \"Hello\"\nmsgstr \"\"\n" ),
			'android'    => array( 'android', '<?xml version="1.0" encoding="utf-8"?><resources><string name="hello">Hello</string></resources>' ),
			'strings'    => array( 'strings', "\"hello\" = \"Hello\";\n" ),
			'properties' => array( 'properties', "hello = Hello\n" ),
			'json'       => array( 'json', '{"Hello":""}' ),
			'jed1x'      => array( 'jed1x', '{"domain":"messages","locale_data":{"messages":{"":{"domain":"messages"},"Hello":[""]}}}' ),
			'ngx'        => array( 'ngx', '{"hello":"Hello"}' ),
			'resx'       => array( 'resx', '<?xml version="1.0" encoding="utf-8"?><root><data name="hello" xml:space="preserve"><value>Hello</value></data></root>' ),
		);
	}

	/**
	 * @dataProvider data_missing_import_arguments
	 */
	public function test_importing_without_a_required_argument_is_refused( $json ) {
		$project = $this->project();

		$response = $this->import_originals( $project->id, $json, array( 'as' => $this->admin() ) );

		$this->assertSame( 0, $this->count_rows( 'gp_originals' ) );
		$this->assertOutcome( 'POST /projects/{id}/import-originals', 400, 'rest_missing_callback_param', $response );
	}

	public function data_missing_import_arguments() {
		return array(
			'no format'  => array( array( 'content' => 'msgid "Hello"' ) ),
			'no content' => array( array( 'format' => 'po' ) ),
		);
	}

	/**
	 * @dataProvider data_invalid_import_arguments
	 */
	public function test_importing_with_an_invalid_argument_is_refused( $json ) {
		$project = $this->project();

		$response = $this->import_originals( $project->id, $json + array( 'format' => 'po', 'content' => $this->po( array( 'Hello' ) ) ), array( 'as' => $this->admin() ) );

		$this->assertOutcome( 'POST /projects/{id}/import-originals', 400, 'rest_invalid_param', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_originals' ) );
	}

	public function data_invalid_import_arguments() {
		return array(
			'export only format' => array( array( 'format' => 'php' ) ),
			'unknown format'     => array( array( 'format' => 'docx' ) ),
			'content not text'   => array( array( 'content' => array( 'a' ) ) ),
		);
	}

	public function test_anonymous_callers_cannot_import() {
		$project = $this->project();

		$response = $this->import_originals( $project->id, array( 'format' => 'po', 'content' => $this->po( array( 'Hello' ) ) ) );

		$this->assertOutcome( 'POST /projects/{id}/import-originals', 401, 'rest_forbidden', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_originals' ) );
	}

	public function test_importing_without_the_write_right_is_refused() {
		$project = $this->project();

		$response = $this->import_originals( $project->id, array( 'format' => 'po', 'content' => $this->po( array( 'Hello' ) ) ), array( 'as' => $this->factory->user->create() ) );

		$this->assertOutcome( 'POST /projects/{id}/import-originals', 403, 'glotpress_forbidden', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_originals' ) );
	}

	public function test_importing_into_a_missing_project_is_refused() {
		$response = $this->import_originals( 999999, array( 'format' => 'po', 'content' => $this->po( array( 'Hello' ) ) ), array( 'as' => $this->admin() ) );

		$this->assertOutcome( 'POST /projects/{id}/import-originals', 404, 'glotpress_project_not_found', $response );
	}

	public function test_importing_an_unparsable_file_is_refused_and_keeps_the_originals() {
		$project = $this->project();
		$this->factory->original->create( array( 'project_id' => $project->id, 'singular' => 'Kept', 'status' => '+active' ) );

		$response = $this->import_originals( $project->id, array( 'format' => 'po', 'content' => 'this is not a po file' ), array( 'as' => $this->admin() ) );

		$this->assertOutcome( 'POST /projects/{id}/import-originals', 422, 'glotpress_import_failed', $response );
		$this->assertSame( array( 'Kept' ), $this->originals_of( $project->id ) );
	}

	public function test_a_failed_temporary_file_write_on_import_is_reported() {
		$project = $this->project();
		$admin   = $this->admin();
		$this->application_password( $admin );

		$response = GP_REST_Feature_Failing_Temp_File::during(
			function () use ( $project, $admin ) {
				return $this->import_originals( $project->id, array( 'format' => 'po', 'content' => $this->po( array( 'Hello' ) ) ), array( 'as' => $admin ) );
			}
		);

		$this->assertOutcome( 'POST /projects/{id}/import-originals', 500, 'glotpress_project_storage_failed', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_originals' ) );
	}

	// POST /projects/{id}/import-originals-file.

	private function upload( $project_id, $name, $content, $args = array() ) {
		return $this->request(
			'POST /projects/' . $project_id . '/import-originals-file',
			$args + array(
				'file' => array(
					'name'    => $name,
					'content' => $content,
				),
			)
		);
	}

	public function test_a_writer_uploads_originals_and_the_format_follows_the_file_name() {
		$project = $this->project();
		$writer  = $this->user_with_permission( 'write', 'project', $project->id );

		$response = $this->upload( $project->id, 'strings.xml', '<?xml version="1.0" encoding="utf-8"?><resources><string name="hello">Hello</string></resources>', array( 'as' => $writer ) );

		$this->assertOutcome( 'POST /projects/{id}/import-originals-file', 200, '', $response );
		$this->assertSame( 'android', $response['body']['format'] );
		$this->assertSame( 1, $response['body']['added'] );
		$this->assertSame( array( 'Hello' ), $this->originals_of( $project->id ) );
	}

	public function test_an_explicit_format_wins_over_the_file_name() {
		$project = $this->project();

		$response = $this->upload( $project->id, 'upload.bin', $this->po( array( 'Hello' ) ), array( 'as' => $this->admin(), 'form' => array( 'format' => 'po' ) ) );

		$this->assertOutcome( 'POST /projects/{id}/import-originals-file', 200, '', $response );
		$this->assertSame( 'po', $response['body']['format'] );
	}

	public function test_uploads_a_binary_mo_file() {
		$project = $this->project();
		$mo      = new MO();
		$mo->add_entry( new Translation_Entry( array( 'singular' => 'Hello', 'translations' => array( 'Hallo' ) ) ) );
		$file            = tempnam( get_temp_dir(), 'gp-mo' );
		$this->uploads[] = $file;
		$mo->export_to_file( $file );

		$response = $this->upload( $project->id, 'originals.mo', file_get_contents( $file ), array( 'as' => $this->admin() ) );

		$this->assertOutcome( 'POST /projects/{id}/import-originals-file', 200, '', $response );
		$this->assertSame( 'mo', $response['body']['format'] );
		$this->assertSame( 1, $response['body']['added'] );
	}

	public function test_the_file_endpoint_without_an_upload_is_refused() {
		$project = $this->project();

		$response = $this->request( 'POST /projects/' . $project->id . '/import-originals-file', array( 'as' => $this->admin(), 'form' => array( 'format' => 'po' ) ) );

		$this->assertOutcome( 'POST /projects/{id}/import-originals-file', 400, 'rest_invalid_param', $response );
	}

	/**
	 * @dataProvider data_unaccepted_formats
	 */
	public function test_an_unaccepted_explicit_format_is_refused( $format ) {
		$project = $this->project();

		$response = $this->upload( $project->id, 'originals.po', $this->po( array( 'Hello' ) ), array( 'as' => $this->admin(), 'form' => array( 'format' => $format ) ) );

		$this->assertOutcome( 'POST /projects/{id}/import-originals-file', 400, 'rest_invalid_param', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_originals' ) );
	}

	public function data_unaccepted_formats() {
		return array(
			'export only' => array( 'php' ),
			'unknown'     => array( 'docx' ),
			'empty'       => array( '' ),
		);
	}

	public function test_an_unresolvable_file_name_is_refused() {
		$project = $this->project();

		$response = $this->upload( $project->id, 'originals.docx', $this->po( array( 'Hello' ) ), array( 'as' => $this->admin() ) );

		$this->assertOutcome( 'POST /projects/{id}/import-originals-file', 400, 'glotpress_invalid_format', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_originals' ) );
	}

	public function test_anonymous_callers_cannot_upload() {
		$project = $this->project();

		$response = $this->upload( $project->id, 'originals.po', $this->po( array( 'Hello' ) ) );

		$this->assertOutcome( 'POST /projects/{id}/import-originals-file', 401, 'rest_forbidden', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_originals' ) );
	}

	public function test_uploading_without_the_write_right_is_refused() {
		$project = $this->project();

		$response = $this->upload( $project->id, 'originals.po', $this->po( array( 'Hello' ) ), array( 'as' => $this->factory->user->create() ) );

		$this->assertOutcome( 'POST /projects/{id}/import-originals-file', 403, 'glotpress_forbidden', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_originals' ) );
	}

	public function test_uploading_into_a_missing_project_is_refused() {
		$response = $this->upload( 999999, 'originals.po', $this->po( array( 'Hello' ) ), array( 'as' => $this->admin() ) );

		$this->assertOutcome( 'POST /projects/{id}/import-originals-file', 404, 'glotpress_project_not_found', $response );
	}

	public function test_uploading_an_unparsable_file_is_refused() {
		$project = $this->project();

		$response = $this->upload( $project->id, 'originals.po', 'this is not a po file', array( 'as' => $this->admin() ) );

		$this->assertOutcome( 'POST /projects/{id}/import-originals-file', 422, 'glotpress_import_failed', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_originals' ) );
	}

	/**
	 * @dataProvider data_public_reads
	 */
	public function test_a_site_can_close_the_public_reads( $path ) {
		add_filter( 'gp_rest_read_permission', '__return_false' );

		$anonymous = $this->request( 'GET ' . $path );
		$plain     = $this->request( 'GET ' . $path, array( 'as' => $this->factory->user->create() ) );

		$this->assertSame( array( 401, 'rest_forbidden' ), array( $anonymous['status'], $anonymous['body']['code'] ) );
		$this->assertSame( array( 403, 'glotpress_forbidden' ), array( $plain['status'], $plain['body']['code'] ) );
	}

	public function data_public_reads() {
		return array(
			array( '/projects' ),
			array( '/projects/1' ),
		);
	}

	public function test_updating_while_the_project_tree_is_locked_is_reported() {
		$project = $this->project( array( 'name' => 'Before' ) );
		$admin   = $this->admin();
		$taken   = static function ( $query ) {
			return 0 === strpos( $query, 'SELECT GET_LOCK(' ) ? 'SELECT 0' : $query;
		};
		add_filter( 'query', $taken );

		$response = $this->request( 'PATCH /projects/' . $project->id, array( 'as' => $admin, 'json' => array( 'name' => 'After' ) ) );
		remove_filter( 'query', $taken );

		$this->assertSame( 'Before', GP::$project->get( $project->id )->name );
		$this->assertOutcome( 'PATCH /projects/{id}', 500, 'glotpress_project_storage_failed', $response );
	}

	public function test_a_project_can_be_branched_under_itself() {
		$source = $this->project( array( 'name' => 'Source' ) );
		$this->factory->original->create( array( 'project_id' => $source->id ) );

		$response = $this->request( 'POST /projects/' . $source->id . '/branch', array( 'as' => $this->admin(), 'json' => array( 'name' => 'Inner', 'parent_project_id' => (int) $source->id ) ) );

		$this->assertOutcome( 'POST /projects/{id}/branch', 201, '', $response );
		$this->assertSame( (int) $source->id, $response['body']['parent_project_id'] );
		$this->assertCount( 1, $this->originals_of( $response['body']['id'] ) );
	}
}
