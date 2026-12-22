<?php
/**
 * Tests for the REST API originals endpoints.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

/**
 * @covers GP_REST_Originals_Controller
 */
class GP_Test_REST_Originals_Controller extends GP_UnitTestCase_REST {

	/**
	 * Returns the IDs in a collection response, in order.
	 *
	 * @param WP_REST_Response $response The response.
	 * @return int[] IDs.
	 */
	private function ids( $response ) {
		return wp_list_pluck( $response->get_data(), 'id' );
	}

	/**
	 * The collection lists the originals of a project.
	 */
	public function test_get_items_returns_originals() {
		$project = $this->factory->project->create();

		$one = $this->factory->original->create( array( 'project_id' => $project->id ) );
		$two = $this->factory->original->create( array( 'project_id' => $project->id ) );

		// Another project's originals never leak in.
		$other = $this->factory->project->create();
		$this->factory->original->create( array( 'project_id' => $other->id ) );

		$response = $this->dispatch( 'GET', '/originals', array( 'project_id' => $project->id ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( array( $one->id, $two->id ), $this->ids( $response ) );
	}

	/**
	 * Sad path: project_id is required.
	 */
	public function test_get_items_requires_project_id() {
		$response = $this->dispatch( 'GET', '/originals' );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_missing_callback_param', $response );
	}

	/**
	 * Sad path: an unknown project is a 404.
	 */
	public function test_get_items_unknown_project_returns_not_found() {
		$response = $this->dispatch( 'GET', '/originals', array( 'project_id' => 999999 ) );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_project_not_found', $response );
	}

	/**
	 * status filters by the sign-free status name.
	 */
	public function test_get_items_filters_by_status() {
		$project = $this->factory->project->create();

		$active = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'status'     => '+active',
			)
		);
		$this->factory->original->create(
			array(
				'project_id' => $project->id,
				'status'     => '-obsolete',
			)
		);

		$only_active = $this->dispatch(
			'GET',
			'/originals',
			array(
				'project_id' => $project->id,
				'status'     => 'active',
			)
		);
		$this->assertSame( array( $active->id ), $this->ids( $only_active ) );

		$only_obsolete = $this->dispatch(
			'GET',
			'/originals',
			array(
				'project_id' => $project->id,
				'status'     => 'obsolete',
			)
		);
		$this->assertCount( 1, $only_obsolete->get_data() );
		$this->assertSame( 'obsolete', $only_obsolete->get_data()[0]['status'] );
	}

	/**
	 * priority accepts several values.
	 */
	public function test_get_items_filters_by_priority() {
		$project = $this->factory->project->create();

		$high = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'priority'   => 1,
			)
		);
		$this->factory->original->create(
			array(
				'project_id' => $project->id,
				'priority'   => 0,
			)
		);

		$response = $this->dispatch(
			'GET',
			'/originals',
			array(
				'project_id' => $project->id,
				'priority'   => array( 1 ),
			)
		);

		$this->assertSame( array( $high->id ), $this->ids( $response ) );
	}

	/**
	 * term searches singular, plural and context.
	 */
	public function test_get_items_filters_by_term() {
		$project = $this->factory->project->create();

		$by_singular = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello world',
			)
		);
		$by_context = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Settings',
				'context'    => 'Hello menu',
			)
		);
		$by_plural = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'One item',
				'plural'     => 'Hello items',
			)
		);
		$this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Goodbye',
			)
		);

		$response = $this->dispatch(
			'GET',
			'/originals',
			array(
				'project_id' => $project->id,
				'term'       => 'hello',
			)
		);

		$this->assertEqualSets(
			array( $by_singular->id, $by_context->id, $by_plural->id ),
			$this->ids( $response )
		);
	}

	/**
	 * A term (which carries literal percent signs in its LIKE) still lists rows, and the
	 * total matches the rows. Guards the nested prepare() on WordPress older than 4.8.3.
	 */
	public function test_get_items_term_lists_rows_with_a_matching_total() {
		$project = $this->factory->project->create();

		$this->factory->original->create( array( 'project_id' => $project->id, 'singular' => 'Hello world' ) );
		$this->factory->original->create( array( 'project_id' => $project->id, 'singular' => 'Hello again' ) );
		$this->factory->original->create( array( 'project_id' => $project->id, 'singular' => 'Goodbye' ) );

		$response = $this->dispatch( 'GET', '/originals', array( 'project_id' => $project->id, 'term' => 'Hello' ) );

		$this->assertStatus( 200, $response );
		$this->assertCount( 2, $response->get_data() );
		$this->assertSame( '2', (string) $response->get_headers()['X-WP-Total'] );
	}

	/**
	 * Sad path: LIKE wildcards in term are treated literally.
	 */
	public function test_get_items_term_escapes_wildcards() {
		$project = $this->factory->project->create();
		$this->factory->original->create( array( 'project_id' => $project->id ) );

		$response = $this->dispatch(
			'GET',
			'/originals',
			array(
				'project_id' => $project->id,
				'term'       => '%',
			)
		);

		$this->assertSame( array(), $this->ids( $response ) );
	}

	/**
	 * Hidden originals are omitted for callers without write access.
	 */
	public function test_get_items_hides_hidden_originals() {
		$project = $this->factory->project->create();

		$public = $this->factory->original->create( array( 'project_id' => $project->id ) );
		$this->factory->original->create(
			array(
				'project_id' => $project->id,
				'priority'   => -2,
			)
		);

		$response = $this->dispatch( 'GET', '/originals', array( 'project_id' => $project->id ) );

		$this->assertSame( array( $public->id ), $this->ids( $response ) );
		$this->assertSame( 1, (int) $response->get_headers()['X-WP-Total'] );
	}

	/**
	 * Hidden originals are listed for users who can write to the project.
	 */
	public function test_get_items_shows_hidden_originals_to_writers() {
		$project = $this->factory->project->create();

		$this->factory->original->create( array( 'project_id' => $project->id ) );
		$hidden = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'priority'   => -2,
			)
		);

		wp_set_current_user( $this->factory->user->create_admin() );

		$response = $this->dispatch( 'GET', '/originals', array( 'project_id' => $project->id ) );

		$this->assertSame( 2, (int) $response->get_headers()['X-WP-Total'] );
		$this->assertContains( $hidden->id, $this->ids( $response ) );
	}

	/**
	 * Pagination headers reflect the filtered total.
	 */
	public function test_get_items_sends_pagination_headers() {
		$project = $this->factory->project->create();

		for ( $i = 0; $i < 3; $i++ ) {
			$this->factory->original->create( array( 'project_id' => $project->id ) );
		}

		$response = $this->dispatch(
			'GET',
			'/originals',
			array(
				'project_id' => $project->id,
				'per_page'   => 2,
			)
		);
		$headers  = $response->get_headers();

		$this->assertSame( 3, (int) $headers['X-WP-Total'] );
		$this->assertSame( 2, (int) $headers['X-WP-TotalPages'] );
		$this->assertCount( 2, $response->get_data() );
	}

	/**
	 * The collection paginates through the RFC 5988 Link header, and the links keep the
	 * filters of the request.
	 */
	public function test_get_items_sends_the_link_header() {
		$project = $this->factory->project->create();

		for ( $i = 0; $i < 2; $i++ ) {
			$this->factory->original->create( array( 'project_id' => $project->id ) );
		}

		$response = $this->dispatch(
			'GET',
			'/originals',
			array(
				'project_id' => $project->id,
				'per_page'   => 1,
			)
		);
		$headers  = $response->get_headers();

		$link = $headers['Link'];

		$this->assertStringContainsString( '/glotpress/v1/originals?', $link );
		$this->assertStringContainsString( 'project_id', $link );
		$this->assertStringContainsString( 'page=2', $link );
		$this->assertStringContainsString( 'rel="next"', $link );
		$this->assertStringContainsString( 'rel="last"', $link );
	}

	/**
	 * Sad path: an unknown status is rejected.
	 */
	public function test_get_items_rejects_invalid_status() {
		$project  = $this->factory->project->create();
		$response = $this->dispatch(
			'GET',
			'/originals',
			array(
				'project_id' => $project->id,
				'status'     => 'gone',
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: a priority outside the enum is rejected.
	 */
	public function test_get_items_rejects_invalid_priority() {
		$project  = $this->factory->project->create();
		$response = $this->dispatch(
			'GET',
			'/originals',
			array(
				'project_id' => $project->id,
				'priority'   => array( 5 ),
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: page and offset together are rejected.
	 */
	public function test_get_items_rejects_page_and_offset_together() {
		$project  = $this->factory->project->create();
		$response = $this->dispatch(
			'GET',
			'/originals',
			array(
				'project_id' => $project->id,
				'page'       => 1,
				'offset'     => 1,
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'glotpress_invalid_pagination', $response );
	}

	/**
	 * A single original is returned by ID.
	 */
	public function test_get_item_returns_the_original() {
		$project = $this->factory->project->create();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello world',
				'plural'     => 'Hello worlds',
				'context'    => 'greeting',
			)
		);

		$response = $this->dispatch( 'GET', '/originals/' . $original->id );

		$this->assertStatus( 200, $response );

		$data = $response->get_data();

		$this->assertSame( $original->id, $data['id'] );
		$this->assertSame( $project->id, $data['project_id'] );
		$this->assertSame( 'Hello world', $data['singular'] );
		$this->assertSame( 'Hello worlds', $data['plural'] );
		$this->assertSame( 'greeting', $data['context'] );
		$this->assertSame( 'active', $data['status'] );
		$this->assertSame( 0, $data['priority'] );
	}

	/**
	 * The item carries the documented fields with the documented types.
	 */
	public function test_get_item_returns_documented_fields() {
		$original = $this->factory->original->create(
			array(
				'references' => "src/a.php:12\nsrc/b.php:34",
			)
		);

		$data = $this->dispatch( 'GET', '/originals/' . $original->id )->get_data();

		foreach ( array( 'singular', 'date_added' ) as $field ) {
			$this->assertArrayHasKey( $field, $data );
			$this->assertIsString( $data[ $field ] );
		}

		foreach ( array( 'id', 'project_id', 'priority' ) as $field ) {
			$this->assertArrayHasKey( $field, $data );
			$this->assertIsInt( $data[ $field ] );
		}

		foreach ( array( 'context', 'plural', 'comment' ) as $field ) {
			$this->assertArrayHasKey( $field, $data );
			$this->assertTrue( null === $data[ $field ] || is_string( $data[ $field ] ) );
		}

		$this->assertArrayHasKey( 'references', $data );
		$this->assertSame( array( 'src/a.php:12', 'src/b.php:34' ), $data['references'] );
	}

	/**
	 * Sad path: a hidden original is not disclosed to anonymous callers.
	 */
	public function test_get_item_hidden_returns_not_found_to_anonymous() {
		$original = $this->factory->original->create( array( 'priority' => -2 ) );

		$response = $this->dispatch( 'GET', '/originals/' . $original->id );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_original_not_found', $response );
	}

	/**
	 * A hidden original is readable by users who can write to the project.
	 */
	public function test_get_item_hidden_is_visible_to_writers() {
		$original = $this->factory->original->create( array( 'priority' => -2 ) );

		wp_set_current_user( $this->factory->user->create_admin() );

		$response = $this->dispatch( 'GET', '/originals/' . $original->id );

		$this->assertStatus( 200, $response );
		$this->assertSame( -2, $response->get_data()['priority'] );
	}

	/**
	 * The item links to itself, the collection and its project.
	 */
	public function test_get_item_links() {
		$original = $this->factory->original->create();
		$response = $this->dispatch( 'GET', '/originals/' . $original->id );
		$links    = $response->get_links();

		$this->assertArrayHasKey( 'self', $links );
		$this->assertStringEndsWith( '/glotpress/v1/originals/' . $original->id, $links['self'][0]['href'] );
		$this->assertArrayHasKey( 'collection', $links );
		$this->assertArrayHasKey( 'up', $links );
	}

	/**
	 * Sad path: an unknown ID is a 404 with a stable code.
	 */
	public function test_get_item_unknown_id_returns_not_found() {
		$response = $this->dispatch( 'GET', '/originals/999999' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_original_not_found', $response );
	}

	/**
	 * Sad path: ID 0 is not an original.
	 */
	public function test_get_item_zero_id_returns_not_found() {
		$response = $this->dispatch( 'GET', '/originals/0' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_original_not_found', $response );
	}

	/**
	 * Sad path: an unsupported method is a route error.
	 */
	public function test_unsupported_method_returns_rest_no_route() {
		$response = $this->dispatch( 'POST', '/originals' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'rest_no_route', $response );
	}

	/**
	 * OPTIONS documents the collection and the item schema.
	 */
	public function test_options_documents_the_schema() {
		$data = $this->dispatch( 'OPTIONS', '/originals' )->get_data();

		$this->assertSame( GP_REST_NAMESPACE, $data['namespace'] );
		$this->assertArrayHasKey( 'schema', $data );
		$this->assertArrayHasKey( 'singular', $data['schema']['properties'] );
		$this->assertArrayHasKey( 'references', $data['schema']['properties'] );
		$this->assertArrayHasKey( 'project_id', $data['endpoints'][0]['args'] );
	}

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
	 * A writer changes an original's priority.
	 */
	public function test_patch_item_changes_the_priority() {
		$project  = $this->factory->project->create();
		$original = $this->factory->original->create( array( 'project_id' => $project->id, 'status' => '+active' ) );

		$this->act_as_writer_of( array( $project->id ) );

		$data = $this->dispatch( 'PATCH', '/originals/' . $original->id, array( 'priority' => 1 ) )->get_data();

		$this->assertSame( 1, $data['priority'] );
		$this->assertSame( 1, (int) GP::$original->get( $original->id )->priority );
	}

	/**
	 * Writers may change the priority of a hidden original.
	 */
	public function test_patch_item_allows_writers_to_change_hidden_originals() {
		$project  = $this->factory->project->create();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'status'     => '+active',
				'priority'   => -2,
			)
		);

		$this->act_as_writer_of( array( $project->id ) );

		$response = $this->dispatch( 'PATCH', '/originals/' . $original->id, array( 'priority' => 0 ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( 0, (int) GP::$original->get( $original->id )->priority );
	}

	/**
	 * Sad path: anonymous callers may not edit.
	 */
	public function test_patch_item_requires_authentication() {
		$original = $this->factory->original->create( array( 'status' => '+active' ) );

		$response = $this->dispatch( 'PATCH', '/originals/' . $original->id, array( 'priority' => 1 ) );

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_forbidden', $response );
	}

	/**
	 * Sad path: editing needs the write right on the original's project.
	 */
	public function test_patch_item_forbids_users_without_the_right() {
		$project  = $this->factory->project->create();
		$original = $this->factory->original->create( array( 'project_id' => $project->id, 'status' => '+active' ) );

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch( 'PATCH', '/originals/' . $original->id, array( 'priority' => 1 ) );

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: hidden originals are not disclosed to non-writers.
	 */
	public function test_patch_item_hidden_original_returns_not_found_for_strangers() {
		$project  = $this->factory->project->create();
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'status'     => '+active',
				'priority'   => -2,
			)
		);

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch( 'PATCH', '/originals/' . $original->id, array( 'priority' => 0 ) );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_original_not_found', $response );
	}

	/**
	 * Sad path: only the model's priorities are accepted.
	 */
	public function test_patch_item_rejects_an_unknown_priority() {
		$project  = $this->factory->project->create();
		$original = $this->factory->original->create( array( 'project_id' => $project->id, 'status' => '+active' ) );

		$this->act_as_admin();

		$response = $this->dispatch( 'PATCH', '/originals/' . $original->id, array( 'priority' => 5 ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: the priority argument is required.
	 */
	public function test_patch_item_rejects_missing_priority() {
		$original = $this->factory->original->create( array( 'status' => '+active' ) );

		$this->act_as_admin();

		$response = $this->dispatch( 'PATCH', '/originals/' . $original->id );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_missing_callback_param', $response );
	}

	/**
	 * Sad path: an unknown original is a 404.
	 */
	public function test_patch_item_unknown_id_returns_not_found() {
		$this->act_as_admin();

		$response = $this->dispatch( 'PATCH', '/originals/999999', array( 'priority' => 1 ) );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_original_not_found', $response );
	}

	/**
	 * The batch applies one priority to every original of the project.
	 */
	public function test_batch_sets_the_priority() {
		$project = $this->factory->project->create();

		$ids = array();
		for ( $i = 0; $i < 3; $i++ ) {
			$ids[] = $this->factory->original->create( array( 'project_id' => $project->id, 'status' => '+active' ) )->id;
		}

		$this->act_as_writer_of( array( $project->id ) );

		$response = $this->dispatch(
			'POST',
			'/originals/batch',
			array(
				'project_id' => $project->id,
				'ids'        => $ids,
				'priority'   => 1,
			)
		);

		$this->assertStatus( 200, $response );

		$data = $response->get_data();

		$this->assertSame( (int) $project->id, $data['project_id'] );
		$this->assertSame( 1, $data['priority'] );

		foreach ( $data['results'] as $index => $result ) {
			$this->assertSame( 'ok', $result['result'] );
			$this->assertSame( 1, $result['priority'] );
			$this->assertSame( 1, (int) GP::$original->get( $ids[ $index ] )->priority );
		}
	}

	/**
	 * Originals of other projects and unknown IDs are reported per ID.
	 */
	public function test_batch_reports_out_of_scope_and_unknown_ids() {
		$project     = $this->factory->project->create();
		$other        = $this->factory->project->create();
		$other_original = $this->factory->original->create( array( 'project_id' => $other->id, 'status' => '+active' ) );

		$hidden = $this->factory->original->create( array( 'project_id' => $other->id, 'priority' => -2 ) );
		$this->act_as_writer_of( array( $project->id ) );

		$data = $this->dispatch(
			'POST',
			'/originals/batch',
			array(
				'project_id' => $project->id,
				'ids'        => array( $other_original->id, 999999, $hidden->id ),
				'priority'   => 1,
			)
		)->get_data();

		$this->assertSame( 'out_of_scope', $data['results'][0]['result'] );
		$this->assertSame( 0, (int) GP::$original->get( $other_original->id )->priority );

		$this->assertSame( 'not_found', $data['results'][1]['result'] );
		$this->assertSame(
			array( 'input' => (string) $hidden->id, 'id' => (int) $hidden->id, 'result' => 'not_found' ),
			$data['results'][2]
		);
		$this->assertSame( -2, (int) GP::$original->get( $hidden->id )->priority );
	}

	/**
	 * Sad path: anonymous callers may not batch.
	 */
	public function test_batch_requires_authentication() {
		$response = $this->dispatch(
			'POST',
			'/originals/batch',
			array(
				'project_id' => 1,
				'ids'        => array( 1 ),
				'priority'   => 1,
			)
		);

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_forbidden', $response );
	}

	/**
	 * Sad path: the batch needs the write right on the project.
	 */
	public function test_batch_forbids_users_without_the_right() {
		$project = $this->factory->project->create();

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch(
			'POST',
			'/originals/batch',
			array(
				'project_id' => $project->id,
				'ids'        => array( 1 ),
				'priority'   => 1,
			)
		);

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: an unknown project is a 404.
	 */
	public function test_batch_unknown_project_returns_not_found() {
		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/originals/batch',
			array(
				'project_id' => 999999,
				'ids'        => array( 1 ),
				'priority'   => 1,
			)
		);

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_project_not_found', $response );
	}

	/**
	 * Sad path: only the model's priorities are accepted.
	 */
	public function test_batch_rejects_an_unknown_priority() {
		$project = $this->factory->project->create();

		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/originals/batch',
			array(
				'project_id' => $project->id,
				'ids'        => array( 1 ),
				'priority'   => 5,
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: ids are required and may not be empty.
	 */
	public function test_batch_requires_ids() {
		$project = $this->factory->project->create();

		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/originals/batch',
			array(
				'project_id' => $project->id,
				'priority'   => 1,
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_missing_callback_param', $response );

		$response = $this->dispatch(
			'POST',
			'/originals/batch',
			array(
				'project_id' => $project->id,
				'ids'        => array(),
				'priority'   => 1,
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: a batch of more than 100 IDs is refused.
	 */
	public function test_batch_rejects_more_than_the_maximum_ids() {
		$project = $this->factory->project->create();

		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/originals/batch',
			array(
				'project_id' => $project->id,
				'ids'        => range( 1, 101 ),
				'priority'   => 1,
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );

		$response = $this->dispatch(
			'POST',
			'/originals/batch',
			array(
				'project_id' => $project->id,
				'ids'        => range( 1, 100 ),
				'priority'   => 1,
			)
		);

		$this->assertStatus( 200, $response );
	}

	/**
	 * OPTIONS documents the batch arguments.
	 */
	public function test_batch_options_document_the_arguments() {
		$data = $this->dispatch( 'OPTIONS', '/originals/batch' )->get_data();

		$this->assertSame( GP_REST_NAMESPACE, $data['namespace'] );

		foreach ( array( 'project_id', 'ids', 'priority' ) as $arg ) {
			$this->assertArrayHasKey( $arg, $data['endpoints'][0]['args'] );
		}
	}

	/**
	 * A priority change writes the priority column alone, and the model's hook fires.
	 */
	public function test_priority_changes_write_only_the_priority() {
		global $wpdb;

		$project  = $this->factory->project->create();
		$original = $this->factory->original->create( array( 'project_id' => $project->id ) );
		$this->act_as_admin();

		$updates = array();
		$saved   = array();
		$watch   = static function ( $query ) use ( &$updates, $wpdb ) {
			if ( 0 === strpos( $query, "UPDATE `{$wpdb->gp_originals}`" ) ) {
				$updates[] = $query;
			}
			return $query;
		};
		$hook    = static function ( $item ) use ( &$saved ) {
			$saved[] = $item->priority;
		};
		add_filter( 'query', $watch );
		add_action( 'gp_original_saved', $hook );

		$this->assertStatus( 200, $this->dispatch( 'PATCH', '/originals/' . $original->id, array( 'priority' => 1 ) ) );
		$this->assertStatus(
			200,
			$this->dispatch(
				'POST',
				'/originals/batch',
				array(
					'project_id' => $project->id,
					'ids'        => array( $original->id ),
					'priority'   => -2,
				)
			)
		);

		remove_filter( 'query', $watch );
		remove_action( 'gp_original_saved', $hook );

		$this->assertSame(
			array(
				"UPDATE `{$wpdb->gp_originals}` SET `priority` = 1 WHERE `id` = {$original->id}",
				"UPDATE `{$wpdb->gp_originals}` SET `priority` = -2 WHERE `id` = {$original->id}",
			),
			$updates
		);
		$this->assertSame( array( 1, -2 ), $saved );
	}

	/**
	 * A field registered with register_rest_field() is served.
	 */
	public function test_get_item_serves_additional_fields() {
		global $wp_rest_additional_fields;

		$original = $this->factory->original->create( array( 'project_id' => $this->factory->project->create()->id ) );
		register_rest_field( 'glotpress_original', 'extra', array( 'get_callback' => '__return_true' ) );

		$data = $this->dispatch( 'GET', '/originals/' . $original->id )->get_data();
		unset( $wp_rest_additional_fields['glotpress_original'] );

		$this->assertTrue( $data['extra'] );
	}

	/**
	 * OPTIONS documents the batch report, not the original.
	 */
	public function test_batch_options_document_the_report() {
		$schema = $this->dispatch( 'OPTIONS', '/originals/batch' )->get_data()['schema'];

		$this->assertSame( 'glotpress_original_batch_report', $schema['title'] );
		$this->assertSame(
			array( 'ok', 'not_found', 'out_of_scope', 'error' ),
			$schema['properties']['results']['items']['properties']['result']['enum']
		);
	}

	/**
	 * Creates a project with `count` originals.
	 *
	 * @param int $count Number of originals.
	 * @return array `[ project, ids ]`.
	 */
	private function paged_originals( $count ) {
		$project = $this->factory->project->create();

		$ids = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$ids[] = $this->factory->original->create( array( 'project_id' => $project->id ) )->id;
		}

		return array( $project, $ids );
	}

	/**
	 * offset skips originals.
	 */
	public function test_get_items_respects_offset() {
		list( $project, $ids ) = $this->paged_originals( 3 );

		$response = $this->dispatch( 'GET', '/originals', array( 'project_id' => $project->id, 'offset' => 1 ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( array_slice( $ids, 1 ), $this->ids( $response ) );
		$this->assertSame( 3, (int) $response->get_headers()['X-WP-Total'] );
	}

	/**
	 * page moves through the originals.
	 */
	public function test_get_items_respects_page() {
		list( $project, $ids ) = $this->paged_originals( 3 );

		$response = $this->dispatch( 'GET', '/originals', array( 'project_id' => $project->id, 'per_page' => 2, 'page' => 2 ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( array( $ids[2] ), $this->ids( $response ) );
		$this->assertSame( 2, (int) $response->get_headers()['X-WP-TotalPages'] );
	}

	/**
	 * Data provider: priority filters and the priorities they keep.
	 *
	 * @return array[]
	 */
	public function priority_filters() {
		return array(
			'hidden'       => array( -2, array( -2 ) ),
			'low'          => array( -1, array( -1 ) ),
			'normal'       => array( 0, array( 0 ) ),
			'high and low' => array( array( 1, -1 ), array( -1, 1 ) ),
		);
	}

	/**
	 * Each priority value, alone or in a list, limits the collection to it.
	 *
	 * @dataProvider priority_filters
	 *
	 * @param int|int[] $filter   The priority argument.
	 * @param int[]     $expected Priorities of the originals returned.
	 */
	public function test_get_items_filters_by_each_priority( $filter, $expected ) {
		$project = $this->factory->project->create();

		$ids = array();
		foreach ( array( -2, -1, 0, 1 ) as $priority ) {
			$ids[ $priority ] = $this->factory->original->create( array( 'project_id' => $project->id, 'priority' => $priority ) )->id;
		}

		// Hidden originals are listed for writers only.
		$this->act_as_writer_of( array( $project->id ) );

		$response = $this->dispatch( 'GET', '/originals', array( 'project_id' => $project->id, 'priority' => $filter ) );

		$this->assertStatus( 200, $response );
		$this->assertSame(
			array_map(
				static function ( $priority ) use ( $ids ) {
					return $ids[ $priority ];
				},
				$expected
			),
			$this->ids( $response )
		);
	}

	/**
	 * Data provider: the priorities below normal.
	 *
	 * @return array[]
	 */
	public function lowered_priorities() {
		return array(
			'low'    => array( -1 ),
			'hidden' => array( -2 ),
		);
	}

	/**
	 * A writer lowers or hides an original.
	 *
	 * @dataProvider lowered_priorities
	 *
	 * @param int $priority The priority.
	 */
	public function test_patch_item_stores_lowered_priorities( $priority ) {
		$project  = $this->factory->project->create();
		$original = $this->factory->original->create( array( 'project_id' => $project->id, 'status' => '+active' ) );

		$this->act_as_writer_of( array( $project->id ) );

		$response = $this->dispatch( 'PATCH', '/originals/' . $original->id, array( 'priority' => $priority ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( $priority, $response->get_data()['priority'] );
		$this->assertSame( $priority, (int) GP::$original->get( $original->id )->priority );
	}

	/**
	 * Data provider: low and normal priority.
	 *
	 * @return array[]
	 */
	public function batch_priorities() {
		return array(
			'low'    => array( -1 ),
			'normal' => array( 0 ),
		);
	}

	/**
	 * The batch stores low and normal priority.
	 *
	 * @dataProvider batch_priorities
	 *
	 * @param int $priority The priority.
	 */
	public function test_batch_stores_the_priority( $priority ) {
		$project = $this->factory->project->create();

		$ids = array();
		for ( $i = 0; $i < 2; $i++ ) {
			$ids[] = $this->factory->original->create( array( 'project_id' => $project->id, 'status' => '+active', 'priority' => 1 ) )->id;
		}

		$this->act_as_writer_of( array( $project->id ) );

		$response = $this->dispatch( 'POST', '/originals/batch', array( 'project_id' => $project->id, 'ids' => $ids, 'priority' => $priority ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( $priority, $response->get_data()['priority'] );
		$this->assertSame( array( 'ok', 'ok' ), wp_list_pluck( $response->get_data()['results'], 'result' ) );

		foreach ( $ids as $id ) {
			$this->assertSame( $priority, (int) GP::$original->get( $id )->priority );
		}
	}
}
