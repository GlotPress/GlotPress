<?php
/**
 * Tests for the REST API formats endpoint.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

/**
 * @covers GP_REST_Formats_Controller
 */
class GP_Test_REST_Formats_Controller extends GP_UnitTestCase_REST {

	/**
	 * Returns the registered format keys in the order they are registered.
	 *
	 * @return string[] Format keys.
	 */
	private function registered_keys() {
		return array_keys( GP::$formats );
	}

	/**
	 * The endpoint returns every registered export format.
	 */
	public function test_get_items_returns_all_registered_formats() {
		$response = $this->dispatch( 'GET', '/formats' );

		$this->assertStatus( 200, $response );

		$data = $response->get_data();

		$this->assertIsArray( $data );
		$this->assertSame( $this->registered_keys(), wp_list_pluck( $data, 'key' ) );
	}

	/**
	 * Every returned item carries the documented fields with the documented types.
	 */
	public function test_get_items_returns_documented_fields() {
		$response = $this->dispatch( 'GET', '/formats' );
		$data     = $response->get_data();

		$this->assertNotEmpty( $data );

		foreach ( $data as $item ) {
			$this->assertArrayHasKey( 'key', $item );
			$this->assertArrayHasKey( 'name', $item );
			$this->assertArrayHasKey( 'extension', $item );
			$this->assertArrayHasKey( 'alt_extensions', $item );

			$this->assertIsString( $item['key'] );
			$this->assertIsString( $item['name'] );
			$this->assertIsString( $item['extension'] );
			$this->assertIsArray( $item['alt_extensions'] );
		}
	}

	/**
	 * The name and extension are taken from the registered format object.
	 */
	public function test_get_items_maps_format_properties() {
		$response = $this->dispatch( 'GET', '/formats' );
		$data     = $response->get_data();

		$by_key = array();
		foreach ( $data as $item ) {
			$by_key[ $item['key'] ] = $item;
		}

		$this->assertArrayHasKey( 'po', $by_key );
		$this->assertSame( GP::$formats['po']->name, $by_key['po']['name'] );
		$this->assertSame( GP::$formats['po']->extension, $by_key['po']['extension'] );
		$this->assertSame(
			array_values( (array) GP::$formats['po']->alt_extensions ),
			$by_key['po']['alt_extensions']
		);
	}

	/**
	 * The collection reports its totals in the response headers.
	 */
	public function test_get_items_sends_pagination_headers() {
		$response = $this->dispatch( 'GET', '/formats' );
		$headers  = $response->get_headers();

		$this->assertArrayHasKey( 'X-WP-Total', $headers );
		$this->assertArrayHasKey( 'X-WP-TotalPages', $headers );
		$this->assertSame( count( GP::$formats ), (int) $headers['X-WP-Total'] );
	}

	/**
	 * The collection paginates through the RFC 5988 Link header.
	 */
	public function test_get_items_sends_the_link_header() {
		$response = $this->dispatch( 'GET', '/formats', array( 'per_page' => 2 ) );
		$headers  = $response->get_headers();

		$this->assertGreaterThan( 2, (int) $headers['X-WP-TotalPages'] );

		$link = $headers['Link'];

		$this->assertStringContainsString( '/glotpress/v1/formats?', $link );
		$this->assertStringContainsString( 'page=2', $link );
		$this->assertStringContainsString( 'rel="next"', $link );
		$this->assertStringContainsString( 'rel="last"', $link );
		$this->assertStringNotContainsString( 'rel="first"', $link );
		$this->assertStringNotContainsString( 'rel="prev"', $link );

		// The last page points backwards only.
		$last  = $this->dispatch( 'GET', '/formats', array( 'per_page' => 2, 'page' => (int) $headers['X-WP-TotalPages'] ) );
		$link  = $last->get_headers()['Link'];

		$this->assertStringContainsString( 'page=1', $link );
		$this->assertStringContainsString( 'rel="first"', $link );
		$this->assertStringContainsString( 'rel="prev"', $link );
		$this->assertStringNotContainsString( 'rel="next"', $link );
	}

	/**
	 * per_page limits the number of returned items.
	 */
	public function test_get_items_respects_per_page() {
		$response = $this->dispatch( 'GET', '/formats', array( 'per_page' => 2 ) );

		$this->assertStatus( 200, $response );
		$this->assertCount( 2, $response->get_data() );
	}

	/**
	 * offset skips items.
	 */
	public function test_get_items_respects_offset() {
		$all     = $this->dispatch( 'GET', '/formats' )->get_data();
		$skipped = $this->dispatch( 'GET', '/formats', array( 'offset' => 1 ) )->get_data();

		$this->assertSame( array_slice( wp_list_pluck( $all, 'key' ), 1 ), wp_list_pluck( $skipped, 'key' ) );
	}

	/**
	 * Sad path: page and offset together are rejected.
	 */
	public function test_get_items_rejects_page_and_offset_together() {
		$response = $this->dispatch(
			'GET',
			'/formats',
			array(
				'page'   => 1,
				'offset' => 1,
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'glotpress_invalid_pagination', $response );
	}

	/**
	 * Sad path: per_page above the maximum is rejected.
	 */
	public function test_get_items_rejects_per_page_above_maximum() {
		$response = $this->dispatch( 'GET', '/formats', array( 'per_page' => GP_REST_Controller::MAX_PER_PAGE + 1 ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: page below the minimum is rejected.
	 */
	public function test_get_items_rejects_page_below_minimum() {
		$response = $this->dispatch( 'GET', '/formats', array( 'page' => 0 ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: a non-integer per_page is rejected.
	 */
	public function test_get_items_rejects_non_integer_per_page() {
		$response = $this->dispatch( 'GET', '/formats', array( 'per_page' => 'many' ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: an unknown child route does not exist.
	 */
	public function test_unknown_route_returns_rest_no_route() {
		$response = $this->dispatch( 'GET', '/formats/unknown' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'rest_no_route', $response );
	}

	/**
	 * Sad path: an unsupported method on a known route does not exist.
	 */
	public function test_unsupported_method_returns_rest_no_route() {
		$response = $this->dispatch( 'POST', '/formats' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'rest_no_route', $response );
	}

	/**
	 * The route is discoverable through OPTIONS.
	 */
	public function test_options_lists_the_route() {
		$response = $this->dispatch( 'OPTIONS', '/formats' );

		$this->assertStatus( 200, $response );

		$data = $response->get_data();

		$this->assertSame( GP_REST_NAMESPACE, $data['namespace'] );
		$this->assertSame( array( 'GET' ), $data['methods'] );
		$this->assertArrayHasKey( 'endpoints', $data );
		$this->assertSame( array( 'GET' ), $data['endpoints'][0]['methods'] );
	}

	/**
	 * The item schema documents the returned fields.
	 */
	public function test_schema_documents_properties() {
		$response = $this->dispatch( 'OPTIONS', '/formats' );
		$data     = $response->get_data();

		$this->assertArrayHasKey( 'schema', $data );

		$schema = $data['schema'];

		$this->assertSame( 'object', $schema['type'] );
		$this->assertArrayHasKey( 'key', $schema['properties'] );
		$this->assertArrayHasKey( 'name', $schema['properties'] );
		$this->assertArrayHasKey( 'extension', $schema['properties'] );
		$this->assertArrayHasKey( 'alt_extensions', $schema['properties'] );
	}

	/**
	 * Each format reports the additional extensions it recognises on import.
	 */
	public function test_get_items_returns_the_alternative_extensions() {
		$data = $this->dispatch( 'GET', '/formats', array( 'per_page' => GP_REST_Controller::MAX_PER_PAGE ) )->get_data();

		$alternatives = wp_list_pluck( $data, 'alt_extensions', 'key' );

		$this->assertSame( array( 'pot' ), $alternatives['po'] );
		$this->assertSame( array( 'resx.xml' ), $alternatives['resx'] );
		$this->assertSame( array(), $alternatives['mo'] );
	}
}
