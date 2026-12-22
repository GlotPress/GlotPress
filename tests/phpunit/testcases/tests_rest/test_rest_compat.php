<?php
/**
 * Tests for legacy WordPress REST compatibility.
 *
 * @package GlotPress
 * @subpackage REST
 */

/**
 * Checks the arguments handled by the legacy route adapter.
 */
class GP_Test_REST_Compat extends GP_UnitTestCase_REST {
	public function test_normalizes_nested_request_arguments() {
		$schema = array(
			'type'     => 'array',
			'minItems' => 1,
			'maxItems' => 2,
			'items'    => array(
				'type'       => 'object',
				'properties' => array(
					'locale'   => array(
						'type'     => 'string',
						'required' => true,
					),
					'priority' => array(
						'type'    => 'integer',
						'minimum' => 0,
						'maximum' => 1,
					),
					'enabled'  => array( 'type' => 'boolean' ),
				),
			),
		);

		$this->assertSame(
			array( array( 'locale' => 'de', 'priority' => 1, 'enabled' => false ) ),
			gp_rest_legacy_schema_value( array( array( 'locale' => 'de', 'priority' => '1', 'enabled' => 'false' ) ), $schema )
		);

		$this->assertWPError( gp_rest_legacy_schema_value( array(), $schema ) );
		$this->assertWPError( gp_rest_legacy_schema_value( array_fill( 0, 3, array( 'locale' => 'de' ) ), $schema ) );
		$this->assertWPError( gp_rest_legacy_schema_value( array( array( 'priority' => 1 ) ), $schema ) );
		$this->assertWPError( gp_rest_legacy_schema_value( array( array( 'locale' => 'de', 'priority' => 2 ) ), $schema ) );
	}

	public function test_legacy_argument_callbacks_validate_and_sanitize() {
		$endpoint = gp_rest_legacy_endpoint(
			array(
				'permission_callback' => '__return_true',
				'args'                => array(
					'parent_project_id' => array(
						'type'    => array( 'integer', 'null' ),
						'minimum' => 1,
					),
					'active'            => array( 'type' => 'boolean' ),
				),
			)
		);

		$request = new WP_REST_Request( 'PATCH' );
		$request->set_attributes( $endpoint );

		$parent = $endpoint['args']['parent_project_id'];
		$this->assertTrue( $parent['validate_callback']( '12', $request, 'parent_project_id' ) );
		$this->assertSame( 12, $parent['sanitize_callback']( '12' ) );
		$this->assertNull( $parent['sanitize_callback']( null ) );
		$this->assertFalse( $parent['validate_callback']( '0', $request, 'parent_project_id' ) );
		$this->assertSame( array( 'invalid' ), $parent['sanitize_callback']( array( 'invalid' ) ) );

		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( '{"parent_project_id":null}' );
		$this->assertTrue( $endpoint['permission_callback']( $request ) );

		$request->set_body( '{"active":null}' );
		$error = $endpoint['permission_callback']( $request );
		$this->assertWPError( $error );
		$this->assertSame( 'rest_invalid_param', $error->get_error_code() );
		$this->assertSame( 400, $error->get_error_data()['status'] );

		$request->set_body( '{"active":' );
		$error = $endpoint['permission_callback']( $request );
		$this->assertWPError( $error );
		$this->assertSame( 'rest_invalid_json', $error->get_error_code() );
		$this->assertSame( 400, $error->get_error_data()['status'] );
	}

	/**
	 * Forces the legacy argument path and registers a throwaway typed route through it.
	 */
	protected function register_legacy_route() {
		add_filter( 'gp_rest_use_legacy_args', '__return_true' );

		gp_rest_register_route(
			'gp-test/v1',
			'/typed',
			array(
				array(
					'methods'             => 'POST',
					'permission_callback' => '__return_true',
					'callback'            => static function ( $request ) {
						return rest_ensure_response( $request->get_params() );
					},
					'args'                => array(
						'number'   => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 10,
						),
						'flag'     => array( 'type' => 'boolean' ),
						'choice'   => array(
							'type' => 'string',
							'enum' => array( 'a', 'b' ),
						),
						'ints'     => array(
							'type'  => 'array',
							'items' => array( 'type' => 'integer' ),
						),
						'anything' => array( 'type' => 'array' ),
						'object'   => array(
							'type'       => 'object',
							'properties' => array(
								'id'   => array(
									'type'     => 'integer',
									'required' => true,
								),
								'name' => array( 'type' => 'string' ),
							),
						),
						'nullable' => array( 'type' => array( 'integer', 'null' ) ),
					),
				),
			)
		);
	}

	/**
	 * Dispatches a request to the throwaway route.
	 *
	 * @param array       $params Request parameters.
	 * @param string|null $body   Optional. Raw JSON body, sent instead of the parameters.
	 * @return WP_REST_Response The response.
	 */
	protected function post_typed( $params, $body = null ) {
		$request = new WP_REST_Request( 'POST', '/gp-test/v1/typed' );

		if ( null !== $body ) {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( $body );
		} else {
			foreach ( $params as $key => $value ) {
				$request->set_param( $key, $value );
			}
		}

		return rest_do_request( $request );
	}

	public function test_legacy_decision_is_filterable() {
		$this->assertSame( ! function_exists( 'rest_validate_array_value_from_schema' ), gp_rest_use_legacy_args() );

		add_filter( 'gp_rest_use_legacy_args', '__return_true' );
		$this->assertTrue( gp_rest_use_legacy_args() );

		remove_filter( 'gp_rest_use_legacy_args', '__return_true' );
		add_filter( 'gp_rest_use_legacy_args', '__return_false' );
		$this->assertFalse( gp_rest_use_legacy_args() );
	}

	public function test_forced_legacy_route_uses_the_adapter() {
		$this->register_legacy_route();

		$routes = $this->server->get_routes();
		$args   = $routes['/gp-test/v1/typed'][0]['args'];

		$this->assertIsCallable( $args['number']['validate_callback'] );
		$this->assertNotSame( 'rest_validate_request_arg', $args['number']['validate_callback'] );
	}

	public function test_legacy_route_sanitizes_integer_boolean_and_enum() {
		$this->register_legacy_route();

		$response = $this->post_typed(
			array(
				'number' => '5',
				'flag'   => 'false',
				'choice' => 'b',
			)
		);

		$this->assertStatus( 200, $response );
		$this->assertSame( 5, $response->get_data()['number'] );
		$this->assertFalse( $response->get_data()['flag'] );
		$this->assertSame( 'b', $response->get_data()['choice'] );
	}

	public function test_legacy_route_rejects_invalid_scalars() {
		$this->register_legacy_route();

		foreach ( array(
			array( 'number' => 'abc' ),
			array( 'number' => '0' ),
			array( 'number' => '11' ),
			array( 'flag' => 'maybe' ),
			array( 'choice' => 'c' ),
		) as $params ) {
			$response = $this->post_typed( $params );

			$this->assertStatus( 400, $response, wp_json_encode( $params ) );
			$this->assertErrorCode( 'rest_invalid_param', $response, wp_json_encode( $params ) );
		}
	}

	public function test_legacy_route_array_with_items() {
		$this->register_legacy_route();

		$response = $this->post_typed( array( 'ints' => array( '1', '2' ) ) );
		$this->assertStatus( 200, $response );
		$this->assertSame( array( 1, 2 ), $response->get_data()['ints'] );

		$response = $this->post_typed( array( 'ints' => '3,4' ) );
		$this->assertStatus( 200, $response );
		$this->assertSame( array( 3, 4 ), $response->get_data()['ints'] );

		$response = $this->post_typed( array( 'ints' => array( '1', 'x' ) ) );
		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	public function test_legacy_route_array_without_items_accepts_any_items() {
		$this->register_legacy_route();

		$response = $this->post_typed( array( 'anything' => array( 'a', 2, true ) ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( array( 'a', 2, true ), $response->get_data()['anything'] );
	}

	public function test_legacy_route_object() {
		$this->register_legacy_route();

		$response = $this->post_typed( array( 'object' => array( 'id' => '7', 'name' => 'x' ) ) );
		$this->assertStatus( 200, $response );
		$this->assertSame( array( 'id' => 7, 'name' => 'x' ), $response->get_data()['object'] );

		$response = $this->post_typed( array( 'object' => array( 'name' => 'x' ) ) );
		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	public function test_legacy_route_nullable() {
		$this->register_legacy_route();

		$response = $this->post_typed( array(), '{"nullable":null}' );
		$this->assertStatus( 200, $response );
		$this->assertNull( $response->get_data()['nullable'] );

		$response = $this->post_typed( array(), '{"nullable":"4"}' );
		$this->assertStatus( 200, $response );
		$this->assertSame( 4, $response->get_data()['nullable'] );

		$response = $this->post_typed( array(), '{"number":null}' );
		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	public function test_legacy_route_invalid_json_body() {
		$this->register_legacy_route();

		$response = $this->post_typed( array(), '{"number":' );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_json', $response );
	}

	public function test_legacy_validator_refuses_additional_properties() {
		$schema = array(
			'type'       => 'object',
			'properties' => array( 'by' => array( 'type' => 'string' ) ),
		);

		$this->assertSame( array( 'other' => 'x' ), gp_rest_legacy_schema_value( array( 'other' => 'x' ), $schema ) );

		$schema['additionalProperties'] = false;

		$this->assertSame( array( 'by' => 'x' ), gp_rest_legacy_schema_value( array( 'by' => 'x' ), $schema ) );
		$this->assertWPError( gp_rest_legacy_schema_value( array( 'other' => 'x' ), $schema ) );
	}

}
