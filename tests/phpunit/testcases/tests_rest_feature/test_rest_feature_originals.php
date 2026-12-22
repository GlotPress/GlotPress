<?php
/**
 * Feature tests for the originals endpoints.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

/**
 * @group rest-feature
 */
class GP_Test_REST_Feature_Originals extends GP_UnitTestCase_REST_Feature {

	private function project() {
		return $this->factory->project->create();
	}

	private function original( $project_id, $singular, $args = array() ) {
		return $this->factory->original->create(
			$args + array(
				'project_id' => $project_id,
				'singular'   => $singular,
				'status'     => '+active',
				'priority'   => 0,
			)
		);
	}

	private function admin() {
		return $this->factory->user->create_admin();
	}

	private function priority_of( $original ) {
		return (int) GP::$original->get( $original->id )->priority;
	}

	/**
	 * Turns a kind of caller into request arguments.
	 */
	private function caller( $kind, $project ) {
		if ( 'writer' === $kind ) {
			return array( 'as' => $this->user_with_permission( 'write', 'project', $project->id ) );
		}
		if ( 'admin' === $kind ) {
			return array( 'as' => $this->admin() );
		}
		if ( 'plain' === $kind ) {
			return array( 'as' => $this->factory->user->create() );
		}

		return array();
	}

	// GET /originals.

	public function test_lists_the_originals_of_a_project_ordered_by_id() {
		$project = $this->project();
		$second  = $this->original( $project->id, 'Zeta' );
		$this->original( $project->id, 'Alpha' );
		$this->original( $this->project()->id, 'Elsewhere' );

		$response = $this->request( 'GET /originals', array( 'query' => array( 'project_id' => (string) $project->id ) ) );

		$this->assertOutcome( 'GET /originals', 200, '', $response );
		$this->assertSame( array( 'Zeta', 'Alpha' ), wp_list_pluck( $response['body'], 'singular' ) );
		$this->assertSame( (int) $second->id, $response['body'][0]['id'] );
		$this->assertSame( 2, $response['headers']['X-WP-Total'] );
		$this->assertSame( 1, $response['headers']['X-WP-TotalPages'] );
	}

	public function test_an_empty_project_lists_nothing() {
		$response = $this->request( 'GET /originals', array( 'query' => array( 'project_id' => (string) $this->project()->id ) ) );

		$this->assertOutcome( 'GET /originals', 200, '', $response );
		$this->assertSame( array(), $response['body'] );
		$this->assertSame( 0, $response['headers']['X-WP-Total'] );
	}

	/**
	 * @dataProvider data_filters
	 */
	public function test_filters_the_originals( $query, $expected ) {
		$project = $this->project();
		$this->original( $project->id, 'Red apple', array( 'priority' => 1 ) );
		$this->original( $project->id, 'Pear', array( 'plural' => 'Many pears', 'priority' => -1 ) );
		$this->original( $project->id, 'Open', array( 'context' => 'menu item' ) );
		$this->original( $project->id, '100% done', array( 'status' => '-obsolete' ) );

		$response = $this->request( 'GET /originals', array( 'query' => $query + array( 'project_id' => (string) $project->id ) ) );

		$this->assertOutcome( 'GET /originals', 200, '', $response );
		$this->assertSame( $expected, wp_list_pluck( $response['body'], 'singular' ) );
		$this->assertSame( count( $expected ), $response['headers']['X-WP-Total'] );
	}

	public function data_filters() {
		return array(
			'active'             => array( array( 'status' => 'active' ), array( 'Red apple', 'Pear', 'Open' ) ),
			'obsolete'           => array( array( 'status' => 'obsolete' ), array( '100% done' ) ),
			'one priority'       => array( array( 'priority' => array( '1' ) ), array( 'Red apple' ) ),
			'several priorities' => array( array( 'priority' => array( '1', '-1' ) ), array( 'Red apple', 'Pear' ) ),
			'comma separated'    => array( array( 'priority' => '1,-1' ), array( 'Red apple', 'Pear' ) ),
			'term in singular'   => array( array( 'term' => 'apple' ), array( 'Red apple' ) ),
			'term in plural'     => array( array( 'term' => 'Many' ), array( 'Pear' ) ),
			'term in context'    => array( array( 'term' => 'menu' ), array( 'Open' ) ),
			'percent is literal' => array( array( 'term' => '0%' ), array( '100% done' ) ),
			'underscore literal' => array( array( 'term' => '_' ), array() ),
			'combined'           => array( array( 'term' => 'e', 'status' => 'active', 'priority' => array( '0' ) ), array( 'Open' ) ),
		);
	}

	public function test_paginates_the_originals_and_keeps_the_filters_in_the_links() {
		$project = $this->project();
		foreach ( array( 'One', 'Two', 'Three' ) as $singular ) {
			$this->original( $project->id, $singular );
		}

		$response = $this->request( 'GET /originals', array( 'query' => array( 'project_id' => (string) $project->id, 'per_page' => '1', 'page' => '2' ) ) );

		$this->assertOutcome( 'GET /originals', 200, '', $response );
		$this->assertSame( array( 'Two' ), wp_list_pluck( $response['body'], 'singular' ) );
		$this->assertSame( 3, $response['headers']['X-WP-TotalPages'] );
		$this->assertStringContainsString( 'rel="next"', $response['headers']['Link'] );
		$this->assertStringContainsString( 'project_id=' . $project->id, $response['headers']['Link'] );
	}

	/**
	 * @dataProvider data_hidden_viewers
	 */
	public function test_hidden_originals_are_listed_only_for_writers( $kind, $expected ) {
		$project = $this->project();
		$this->original( $project->id, 'Public' );
		$this->original( $project->id, 'Secret', array( 'priority' => -2 ) );

		$response = $this->request( 'GET /originals', $this->caller( $kind, $project ) + array( 'query' => array( 'project_id' => (string) $project->id ) ) );

		$this->assertOutcome( 'GET /originals', 200, '', $response );
		$this->assertSame( $expected, wp_list_pluck( $response['body'], 'singular' ) );
		$this->assertSame( count( $expected ), $response['headers']['X-WP-Total'] );
	}

	public function data_hidden_viewers() {
		return array(
			'anonymous' => array( 'anonymous', array( 'Public' ) ),
			'plain'     => array( 'plain', array( 'Public' ) ),
			'writer'    => array( 'writer', array( 'Public', 'Secret' ) ),
			'admin'     => array( 'admin', array( 'Public', 'Secret' ) ),
		);
	}

	public function test_the_project_id_is_required() {
		$response = $this->request( 'GET /originals' );

		$this->assertOutcome( 'GET /originals', 400, 'rest_missing_callback_param', $response );
	}

	public function test_list_refuses_page_with_offset() {
		$response = $this->request( 'GET /originals', array( 'query' => array( 'project_id' => (string) $this->project()->id, 'page' => '1', 'offset' => '1' ) ) );

		$this->assertOutcome( 'GET /originals', 400, 'glotpress_invalid_pagination', $response );
	}

	/**
	 * @dataProvider data_invalid_list_arguments
	 */
	public function test_list_refuses_invalid_arguments( $query ) {
		$response = $this->request( 'GET /originals', array( 'query' => $query + array( 'project_id' => (string) $this->project()->id ) ) );

		$this->assertOutcome( 'GET /originals', 400, 'rest_invalid_param', $response );
	}

	public function data_invalid_list_arguments() {
		return array(
			array( array( 'project_id' => '0' ) ),
			array( array( 'project_id' => 'abc' ) ),
			array( array( 'status' => '+active' ) ),
			array( array( 'priority' => array( '2' ) ) ),
			array( array( 'priority' => array( 'high' ) ) ),
			array( array( 'per_page' => '101' ) ),
			array( array( 'term' => array( 'a' ) ) ),
		);
	}

	public function test_listing_a_missing_project_is_refused() {
		$response = $this->request( 'GET /originals', array( 'query' => array( 'project_id' => '999999' ) ) );

		$this->assertOutcome( 'GET /originals', 404, 'glotpress_project_not_found', $response );
	}

	// GET /originals/{id}.

	public function test_reads_an_original_with_every_field() {
		$project  = $this->project();
		$original = $this->original(
			$project->id,
			'<b>One</b>',
			array(
				'plural'     => 'Many',
				'context'    => 'menu',
				'comment'    => 'A note.',
				'references' => "a.php:1  b.php:2\nc.php:3",
				'priority'   => 1,
			)
		);

		$response = $this->request( 'GET /originals/' . $original->id );

		$this->assertOutcome( 'GET /originals/{id}', 200, '', $response );
		$body = $response['body'];
		$this->assertSame( '<b>One</b>', $body['singular'] );
		$this->assertSame( 'Many', $body['plural'] );
		$this->assertSame( 'menu', $body['context'] );
		$this->assertSame( 'A note.', $body['comment'] );
		$this->assertSame( array( 'a.php:1', 'b.php:2', 'c.php:3' ), $body['references'] );
		$this->assertSame( 'active', $body['status'] );
		$this->assertSame( 1, $body['priority'] );
		$this->assertSame( (int) $project->id, $body['project_id'] );
		$this->assertSame( rest_url( 'glotpress/v1/projects/' . $project->id ), $body['_links']['up'][0]['href'] );
		$this->assertSame( rest_url( 'glotpress/v1/originals' ), $body['_links']['collection'][0]['href'] );
		$this->assertSame( rest_url( 'glotpress/v1/originals/' . $original->id ), $body['_links']['self'][0]['href'] );
	}

	public function test_an_obsolete_original_with_no_extras_has_null_fields() {
		$original = $this->original( $this->project()->id, 'Plain', array( 'status' => '-obsolete' ) );

		$response = $this->request( 'GET /originals/' . $original->id );

		$this->assertOutcome( 'GET /originals/{id}', 200, '', $response );
		$this->assertNull( $response['body']['plural'] );
		$this->assertNull( $response['body']['context'] );
		$this->assertSame( array(), $response['body']['references'] );
		$this->assertSame( 'obsolete', $response['body']['status'] );
	}

	/**
	 * @dataProvider data_writers
	 */
	public function test_writers_read_a_hidden_original( $kind ) {
		$project  = $this->project();
		$original = $this->original( $project->id, 'Secret', array( 'priority' => -2 ) );

		$response = $this->request( 'GET /originals/' . $original->id, $this->caller( $kind, $project ) );

		$this->assertOutcome( 'GET /originals/{id}', 200, '', $response );
		$this->assertSame( -2, $response['body']['priority'] );
	}

	public function data_writers() {
		return array( array( 'writer' ), array( 'admin' ) );
	}

	/**
	 * @dataProvider data_non_writers
	 */
	public function test_a_hidden_original_is_not_found_for_others( $kind ) {
		$project  = $this->project();
		$original = $this->original( $project->id, 'Secret', array( 'priority' => -2 ) );

		$response = $this->request( 'GET /originals/' . $original->id, $this->caller( $kind, $project ) );

		$this->assertOutcome( 'GET /originals/{id}', 404, 'glotpress_original_not_found', $response );
	}

	public function data_non_writers() {
		return array( array( 'anonymous' ), array( 'plain' ) );
	}

	public function test_a_missing_original_is_not_found() {
		$response = $this->request( 'GET /originals/999999' );

		$this->assertOutcome( 'GET /originals/{id}', 404, 'glotpress_original_not_found', $response );
	}

	// PATCH /originals/{id}.

	/**
	 * @dataProvider data_priorities
	 */
	public function test_a_writer_sets_each_priority( $priority ) {
		$project  = $this->project();
		$original = $this->original( $project->id, 'Text', array( 'priority' => 1 === $priority ? 0 : 1 ) );

		$response = $this->request( 'PATCH /originals/' . $original->id, $this->caller( 'writer', $project ) + array( 'json' => array( 'priority' => $priority ) ) );

		$this->assertOutcome( 'PATCH /originals/{id}', 200, '', $response );
		$this->assertSame( $priority, $response['body']['priority'] );
		$this->assertSame( $priority, $this->priority_of( $original ) );
		$this->assertSame( 'Text', GP::$original->get( $original->id )->singular );
	}

	public function data_priorities() {
		return array( array( -2 ), array( -1 ), array( 0 ), array( 1 ) );
	}

	public function test_an_admin_unhides_an_original_and_cannot_change_its_text() {
		$original = $this->original( $this->project()->id, 'Text', array( 'priority' => -2 ) );

		$response = $this->request( 'PATCH /originals/' . $original->id, array( 'as' => $this->admin(), 'json' => array( 'priority' => 0, 'singular' => 'Changed', 'status' => 'obsolete' ) ) );

		$this->assertOutcome( 'PATCH /originals/{id}', 200, '', $response );
		$this->assertSame( 'Text', $response['body']['singular'] );
		$this->assertSame( 'active', $response['body']['status'] );
		$this->assertSame( 0, $this->priority_of( $original ) );
	}

	public function test_the_priority_is_required() {
		$original = $this->original( $this->project()->id, 'Text' );

		$response = $this->request( 'PATCH /originals/' . $original->id, array( 'as' => $this->admin(), 'json' => array() ) );

		$this->assertOutcome( 'PATCH /originals/{id}', 400, 'rest_missing_callback_param', $response );
	}

	/**
	 * @dataProvider data_invalid_priorities
	 */
	public function test_an_unknown_priority_is_refused( $priority ) {
		$original = $this->original( $this->project()->id, 'Text' );

		$response = $this->request( 'PATCH /originals/' . $original->id, array( 'as' => $this->admin(), 'json' => array( 'priority' => $priority ) ) );

		$this->assertOutcome( 'PATCH /originals/{id}', 400, 'rest_invalid_param', $response );
		$this->assertSame( 0, $this->priority_of( $original ) );
	}

	public function data_invalid_priorities() {
		return array( array( 2 ), array( -3 ), array( 'high' ), array( array( 1 ) ) );
	}

	public function test_anonymous_callers_cannot_change_a_priority() {
		$original = $this->original( $this->project()->id, 'Text' );

		$response = $this->request( 'PATCH /originals/' . $original->id, array( 'json' => array( 'priority' => 1 ) ) );

		$this->assertOutcome( 'PATCH /originals/{id}', 401, 'rest_forbidden', $response );
		$this->assertSame( 0, $this->priority_of( $original ) );
	}

	public function test_changing_a_priority_without_the_write_right_is_refused() {
		$original = $this->original( $this->project()->id, 'Text' );

		$response = $this->request( 'PATCH /originals/' . $original->id, $this->caller( 'writer', $this->project() ) + array( 'json' => array( 'priority' => 1 ) ) );

		$this->assertOutcome( 'PATCH /originals/{id}', 403, 'glotpress_forbidden', $response );
		$this->assertSame( 0, $this->priority_of( $original ) );
	}

	public function test_a_hidden_original_is_not_found_for_a_user_who_cannot_write() {
		$original = $this->original( $this->project()->id, 'Secret', array( 'priority' => -2 ) );

		$response = $this->request( 'PATCH /originals/' . $original->id, array( 'as' => $this->factory->user->create(), 'json' => array( 'priority' => 0 ) ) );

		$this->assertOutcome( 'PATCH /originals/{id}', 404, 'glotpress_original_not_found', $response );
		$this->assertSame( -2, $this->priority_of( $original ) );
	}

	public function test_changing_a_missing_original_is_refused() {
		$response = $this->request( 'PATCH /originals/999999', array( 'as' => $this->admin(), 'json' => array( 'priority' => 1 ) ) );

		$this->assertOutcome( 'PATCH /originals/{id}', 404, 'glotpress_original_not_found', $response );
	}

	public function test_a_storage_failure_on_a_priority_change_is_reported() {
		$original = $this->original( $this->project()->id, 'Text' );
		$admin    = $this->admin();

		$response = $this->with_failing_queries(
			'/^\s*UPDATE\s+`?\w*gp_originals\b/i',
			function () use ( $admin, $original ) {
				return $this->request( 'PATCH /originals/' . $original->id, array( 'as' => $admin, 'json' => array( 'priority' => 1 ) ) );
			}
		);

		$this->assertSame( 0, $this->priority_of( $original ) );
		$this->assertOutcome( 'PATCH /originals/{id}', 500, 'glotpress_original_storage_failed', $response );
	}

	// POST /originals/batch.

	private function batch( $json, $args = array() ) {
		return $this->request( 'POST /originals/batch', $args + array( 'json' => $json ) );
	}

	public function test_a_writer_gets_one_result_per_id() {
		$project = $this->project();
		$mine    = $this->original( $project->id, 'Mine' );
		$hidden  = $this->original( $project->id, 'Mine hidden', array( 'priority' => -2 ) );
		$other   = $this->project();
		$foreign = $this->original( $other->id, 'Foreign' );
		$secret  = $this->original( $other->id, 'Foreign hidden', array( 'priority' => -2 ) );

		$response = $this->batch(
			array(
				'project_id' => (int) $project->id,
				'ids'        => array( (int) $mine->id, (int) $hidden->id, (int) $foreign->id, (int) $secret->id, 999999 ),
				'priority'   => 1,
			),
			$this->caller( 'writer', $project )
		);

		$this->assertSame( array( 'ok', 'ok', 'out_of_scope', 'not_found', 'not_found' ), wp_list_pluck( $response['body']['results'], 'result' ) );
		$this->assertSame(
			array(
				'input'    => (string) $mine->id,
				'id'       => (int) $mine->id,
				'result'   => 'ok',
				'priority' => 1,
			),
			$response['body']['results'][0]
		);
		$this->assertSame( (int) $project->id, $response['body']['project_id'] );
		$this->assertSame( 1, $response['body']['priority'] );
		$this->assertSame( 1, $this->priority_of( $mine ) );
		$this->assertSame( 1, $this->priority_of( $hidden ) );
		$this->assertSame( 0, $this->priority_of( $foreign ) );
		$this->assertSame( -2, $this->priority_of( $secret ) );
		$this->assertOutcome( 'POST /originals/batch', 200, '', $response );
	}

	public function test_an_admin_applies_a_priority_to_a_hundred_ids() {
		$project  = $this->project();
		$original = $this->original( $project->id, 'Mine' );

		$response = $this->batch(
			array( 'project_id' => (int) $project->id, 'ids' => array_fill( 0, 100, (int) $original->id ), 'priority' => -2 ),
			array( 'as' => $this->admin() )
		);

		$this->assertCount( 100, $response['body']['results'] );
		$this->assertSame( -2, $this->priority_of( $original ) );
		$this->assertOutcome( 'POST /originals/batch', 200, '', $response );
	}

	public function test_a_failed_update_is_reported_per_id() {
		$project  = $this->project();
		$original = $this->original( $project->id, 'Mine' );
		$admin    = $this->admin();

		$response = $this->with_failing_queries(
			'/^\s*UPDATE\s+`?\w*gp_originals\b/i',
			function () use ( $admin, $project, $original ) {
				return $this->batch( array( 'project_id' => (int) $project->id, 'ids' => array( (int) $original->id ), 'priority' => 1 ), array( 'as' => $admin ) );
			}
		);

		$this->assertSame( 0, $this->priority_of( $original ) );
		$this->assertSame( 'error', $response['body']['results'][0]['result'] );
		$this->assertOutcome( 'POST /originals/batch', 200, '', $response );
	}

	/**
	 * @dataProvider data_batch_arguments
	 */
	public function test_a_batch_without_a_required_argument_is_refused( $missing ) {
		$project  = $this->project();
		$original = $this->original( $project->id, 'Mine' );
		$json     = array( 'project_id' => (int) $project->id, 'ids' => array( (int) $original->id ), 'priority' => 1 );
		unset( $json[ $missing ] );

		$response = $this->batch( $json, array( 'as' => $this->admin() ) );

		$this->assertSame( 0, $this->priority_of( $original ) );
		$this->assertOutcome( 'POST /originals/batch', 400, 'rest_missing_callback_param', $response );
	}

	public function data_batch_arguments() {
		return array( array( 'project_id' ), array( 'ids' ), array( 'priority' ) );
	}

	/**
	 * @dataProvider data_invalid_batches
	 */
	public function test_an_invalid_batch_is_refused( $json ) {
		$project  = $this->project();
		$original = $this->original( $project->id, 'Mine' );

		$response = $this->batch(
			$json + array( 'project_id' => (int) $project->id, 'ids' => array( (int) $original->id ), 'priority' => 1 ),
			array( 'as' => $this->admin() )
		);

		$this->assertOutcome( 'POST /originals/batch', 400, 'rest_invalid_param', $response );
		$this->assertSame( 0, $this->priority_of( $original ) );
	}

	public function data_invalid_batches() {
		return array(
			'no ids'       => array( array( 'ids' => array() ) ),
			'101 ids'      => array( array( 'ids' => array_fill( 0, 101, 1 ) ) ),
			'word id'      => array( array( 'ids' => array( 'abc' ) ) ),
			'bad priority' => array( array( 'priority' => 5 ) ),
			'project zero' => array( array( 'project_id' => 0 ) ),
		);
	}

	public function test_anonymous_callers_cannot_batch() {
		$project  = $this->project();
		$original = $this->original( $project->id, 'Mine' );

		$response = $this->batch( array( 'project_id' => (int) $project->id, 'ids' => array( (int) $original->id ), 'priority' => 1 ) );

		$this->assertOutcome( 'POST /originals/batch', 401, 'rest_forbidden', $response );
		$this->assertSame( 0, $this->priority_of( $original ) );
	}

	public function test_batching_without_the_write_right_is_refused() {
		$project  = $this->project();
		$original = $this->original( $project->id, 'Mine' );

		$response = $this->batch( array( 'project_id' => (int) $project->id, 'ids' => array( (int) $original->id ), 'priority' => 1 ), array( 'as' => $this->factory->user->create() ) );

		$this->assertOutcome( 'POST /originals/batch', 403, 'glotpress_forbidden', $response );
		$this->assertSame( 0, $this->priority_of( $original ) );
	}

	public function test_batching_a_missing_project_is_refused() {
		$response = $this->batch( array( 'project_id' => 999999, 'ids' => array( 1 ), 'priority' => 1 ), array( 'as' => $this->admin() ) );

		$this->assertOutcome( 'POST /originals/batch', 404, 'glotpress_project_not_found', $response );
	}

	/**
	 * @dataProvider data_public_reads
	 */
	public function test_a_site_can_close_the_public_reads( $path, $query = array() ) {
		add_filter( 'gp_rest_read_permission', '__return_false' );

		$anonymous = $this->request( 'GET ' . $path, array( 'query' => $query ) );
		$plain     = $this->request( 'GET ' . $path, array( 'as' => $this->factory->user->create(), 'query' => $query ) );

		$this->assertSame( array( 401, 'rest_forbidden' ), array( $anonymous['status'], $anonymous['body']['code'] ) );
		$this->assertSame( array( 403, 'glotpress_forbidden' ), array( $plain['status'], $plain['body']['code'] ) );
	}

	public function data_public_reads() {
		return array(
			array( '/originals', array( 'project_id' => '1' ) ),
			array( '/originals/1' ),
		);
	}
}
