<?php
/**
 * Feature tests for the formats endpoint and for behaviour every endpoint shares.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

/**
 * @group rest-feature
 */
class GP_Test_REST_Feature_Formats extends GP_UnitTestCase_REST_Feature {

	public function test_lists_the_formats() {
		$response = $this->request( 'GET /formats', array( 'query' => array( 'per_page' => 3 ) ) );

		$this->assertOutcome( 'GET /formats', 200, '', $response );
		$this->assertCount( 3, $response['body'] );
		$this->assertSame( count( GP::$formats ), $response['headers']['X-WP-Total'] );
		$this->assertStringContainsString( 'rel="next"', $response['headers']['Link'] );
	}

	public function test_page_and_offset_cannot_be_combined() {
		$response = $this->request( 'GET /formats', array( 'query' => array( 'page' => 1, 'offset' => 1 ) ) );

		$this->assertOutcome( 'GET /formats', 400, 'glotpress_invalid_pagination', $response );
	}

	public function test_per_page_out_of_range_is_refused() {
		$response = $this->request( 'GET /formats', array( 'query' => array( 'per_page' => 101 ) ) );

		$this->assertOutcome( 'GET /formats', 400, 'rest_invalid_param', $response );
	}

	public function test_a_wrong_application_password_is_refused() {
		$user = $this->factory->user->create();
		$this->application_password( $user ); // WordPress ignores the credentials while no site user has one.

		$response = $this->request( 'GET /formats', array( 'as' => $user, 'password' => 'wrong' ) );

		$this->assertSame( 401, $response['status'] );
		$this->assertSame( 'incorrect_password', $response['body']['code'] );
	}

	public function test_malformed_json_is_refused() {
		$response = $this->request( 'POST /projects', array( 'as' => $this->factory->user->create_admin(), 'raw' => '{"name":' ) );

		$this->assertOutcome( 'POST /projects', 400, 'rest_invalid_json', $response );
	}

	public function test_unknown_routes_answer_404() {
		$response = $this->request( 'GET /nothing-here' );

		$this->assertSame( 404, $response['status'] );
		$this->assertSame( 'rest_no_route', $response['body']['code'] );
	}

	public function test_an_authenticated_write_reaches_the_database() {
		$response = $this->request( 'POST /projects', array( 'as' => $this->factory->user->create_admin(), 'json' => array( 'name' => 'Feature' ) ) );

		$this->assertOutcome( 'POST /projects', 201, '', $response );
		$this->assertSame( 'Feature', GP::$project->get( $response['body']['id'] )->name );
	}
}
