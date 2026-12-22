<?php
/**
 * Wire-level contract tests for the GlotPress REST API.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

/**
 * @covers GP_REST_Controller
 */
class GP_Test_REST_Contract extends GP_UnitTestCase_REST {

	use GP_REST_OpenAPI_Assertions;

	/**
	 * Served responses carry the JSON content type.
	 *
	 * `Content-Type` is applied by `WP_REST_Server::serve_request()`, the one code path every
	 * endpoint's response goes through, so it is asserted here once at the wire level rather
	 * than repeated per endpoint. The routes picked below cover the response shapes the
	 * namespace produces: a collection, an item, and an error.
	 */
	public function test_served_responses_have_the_json_content_type() {
		$this->factory->project->create();

		// A collection.
		$served = $this->serve( 'GET', '/projects' );

		$this->assertSame( 200, $served['status'] );
		$this->assertJsonContentType( $served );
		$this->assertIsArray( $served['body'] );

		// An item.
		$project = $this->factory->project->create( array( 'name' => 'Served' ) );
		$served  = $this->serve( 'GET', '/projects/' . $project->id );

		$this->assertSame( 200, $served['status'] );
		$this->assertJsonContentType( $served );
		$this->assertSame( $project->id, $served['body']['id'] );

		// An error: still JSON, so a client can read the code.
		$served = $this->serve( 'GET', '/projects/999999' );

		$this->assertSame( 404, $served['status'] );
		$this->assertJsonContentType( $served );
		$this->assertSame( 'glotpress_project_not_found', $served['body']['code'] );
	}

	/**
	 * The pagination headers and the Link header survive serving: what the endpoint sets is
	 * what goes over the wire.
	 */
	public function test_served_collection_sends_the_pagination_headers() {
		$this->factory->project->create( array( 'name' => 'Alpha' ) );
		$this->factory->project->create( array( 'name' => 'Beta' ) );

		$served = $this->serve( 'GET', '/projects', array( 'per_page' => 1 ) );

		$this->assertSame( 200, $served['status'] );
		$this->assertJsonContentType( $served );

		$headers = $served['headers'];

		$this->assertSame( 2, (int) $headers['X-WP-Total'] );
		$this->assertSame( 2, (int) $headers['X-WP-TotalPages'] );
		$this->assertArrayHasKey( 'Link', $headers );
		$this->assertStringContainsString( 'rel="next"', $headers['Link'] );
		$this->assertStringContainsString( 'rel="last"', $headers['Link'] );
		$this->assertStringContainsString( 'per_page=1', $headers['Link'] );

		$this->assertCount( 1, $served['body'] );
	}

	/**
	 * The served body is the JSON encoding of the dispatched response.
	 */
	public function test_served_body_matches_the_dispatched_response() {
		$this->factory->project->create( array( 'name' => 'Alpha' ) );
		$this->factory->project->create( array( 'name' => 'Beta' ) );

		$served    = $this->serve( 'GET', '/projects' );
		$dispatched = $this->dispatch( 'GET', '/projects' );

		$this->assertSame( $dispatched->get_data(), $served['body'] );
		$this->assertSame( $dispatched->get_status(), $served['status'] );
	}

	/**
	 * The OpenAPI contract documents every registered route and method, and nothing else.
	 *
	 * `docs/rest-api/openapi.yaml` is generated from the live route index and
	 * `README.md`; this test is the drift guard — a route added without regenerating the
	 * document, or a route removed from the code but left in the document, fails here.
	 */
	public function test_openapi_document_matches_the_registered_routes() {
		$yaml_path = dirname( __DIR__, 4 ) . '/docs/rest-api/openapi.yaml';

		$this->assertFileExists( $yaml_path );

		$yaml = file_get_contents( $yaml_path );

		// The registered surface, as the route index sees it.
		$prefix = '/' . GP_REST_NAMESPACE;
		$registered = array();
		$operations = 0;

		foreach ( $this->server->get_routes() as $route => $endpoints ) {
			if ( 0 !== strpos( $route, $prefix . '/' ) ) {
				continue;
			}

			$template = substr( preg_replace( '/\(\?P<(\w+)>[^)]*\)/', '{$1}', $route ), strlen( $prefix ) );
			if ( '' === $template ) {
				// The namespace index route the server registers for the space.
				continue;
			}

			$registered[ $template ] = array();

			foreach ( $endpoints as $endpoint ) {
				foreach ( array_keys( $endpoint['methods'] ) as $method ) {
					if ( in_array( $method, array( 'OPTIONS', 'HEAD' ), true ) ) {
						continue;
					}
					$registered[ $template ][] = strtolower( $method );
					$operations++;
				}
			}
		}

		$this->assertNotEmpty( $registered );

		// The document's paths section, parsed by indentation: path keys are two spaces
		// deep, their operations four spaces.
		$this->assertSame( 1, preg_match( '/^paths:$(.*?)^components:/ms', $yaml, $section_match ) );

		$documented = array();
		$current = null;

		foreach ( explode( "\n", $section_match[1] ) as $line ) {
			if ( preg_match( '/^  (\/\S+):$/', $line, $path_match ) ) {
				$current = $path_match[1];
				$documented[ $current ] = array();
			} elseif ( null !== $current && preg_match( '/^    (get|post|put|patch|delete):$/', $line, $method_match ) ) {
				$documented[ $current ][] = $method_match[1];
			}
		}

		// Every registered route and method is documented, and no extra path exists.
		$this->assertSame( array_keys( $registered ), array_keys( $documented ), 'The documented paths must match the registered routes exactly.' );

		foreach ( $registered as $template => $methods ) {
			$this->assertSame( $methods, $documented[ $template ], "The methods of {$template} must match the document." );
		}

		// One operation block per (route, method) pair: the operationId count pins it.
		$this->assertSame( $operations, substr_count( $yaml, "\n      operationId: " ) );

		// Each documented path appears exactly once in the document.
		foreach ( array_keys( $registered ) as $template ) {
			$this->assertSame( 1, preg_match( '/^  ' . preg_quote( $template, '/' ) . ':$/m', $yaml ) );
		}
	}

	/**
	 * Collection exports have array bodies but no pagination headers.
	 */
	public function test_openapi_export_responses_are_unpaginated_arrays() {
		$yaml = file_get_contents( dirname( __DIR__, 4 ) . '/docs/rest-api/openapi.yaml' );
		foreach ( array( '/translation-sets/{id}/export' => 'ExportEntry', '/glossary-entries/export' => 'GlossaryEntry' ) as $path => $component ) {
			$this->assertSame( 1, preg_match( '/^  ' . preg_quote( $path, '/' ) . ':$(.*?)(?=^  \/|^components:)/ms', $yaml, $match ) );
			$this->assertMatchesRegularExpression( '/schema:\\n                type: array\\n                items:\\n                  \\$ref: \'#\/components\/schemas\/' . $component . '\'/', $match[1] );
			$this->assertStringNotContainsString( 'X-WP-Total', $match[1] );
		}
	}

	/**
	 * Nested object arguments retain their properties and required fields.
	 */
	public function test_openapi_preserves_nested_request_schemas() {
		$yaml = file_get_contents( dirname( __DIR__, 4 ) . '/docs/rest-api/openapi.yaml' );
		$this->assertSame( 1, preg_match( '/^  \/translation-sets\/batch:$(.*?)(?=^  \/|^components:)/ms', $yaml, $batch ) );
		$this->assertMatchesRegularExpression( '/sets:\\n                  type: array\\n                  items:\\n                    type: object\\n                    properties:.*?^                    required:\\n                    - locale$/ms', $batch[1] );
		$this->assertSame( 1, preg_match( '/^  \/settings:$(.*?)(?=^  \/|^components:)/ms', $yaml, $settings ) );
		$this->assertMatchesRegularExpression( '/default_sort:\\n                  type: object\\n                  properties:\\n                    by:.*?^                    how:/ms', $settings[1] );
	}

	/**
	 * The batch report follows the response component, including per-result fields.
	 */
	public function test_originals_batch_response_matches_openapi() {
		$document = $this->load_openapi_document();
		$project  = $this->factory->project->create();
		$other    = $this->factory->project->create();
		$original = $this->factory->original->create( array( 'project_id' => $project->id ) );
		$outside  = $this->factory->original->create( array( 'project_id' => $other->id ) );
		wp_set_current_user( $this->factory->user->create_admin() );

		$response = $this->dispatch(
			'POST',
			'/originals/batch',
			array(
				'project_id' => $project->id,
				'ids'        => array( $original->id, $outside->id, 999999 ),
				'priority'   => 1,
			)
		);
		$this->assertStatus( 200, $response );
		$schema = $document['paths']['/originals/batch']['post']['responses'][200]['content']['application/json']['schema'];
		$this->assertSame( '#/components/schemas/OriginalsBatchReport', $schema['$ref'] );
		$schema = $document['components']['schemas']['OriginalsBatchReport'];
		$this->assert_response_matches_schema( $response->get_data(), $schema, $document );
		$this->assertSame( array( 'project_id', 'priority', 'results' ), array_keys( $response->get_data() ) );
		foreach ( $response->get_data()['results'] as $result ) {
			foreach ( array( 'input', 'id', 'result' ) as $field ) {
				$this->assertArrayHasKey( $field, $result );
			}
		}
		$this->assertArrayHasKey( 'priority', $response->get_data()['results'][0] );
		$this->assertSame(
			array( 'ok', 'not_found', 'out_of_scope', 'error' ),
			$schema['properties']['results']['items']['properties']['result']['enum']
		);
		$this->assertSame( array( 'ok', 'out_of_scope', 'not_found' ), wp_list_pluck( $response->get_data()['results'], 'result' ) );
	}

	/**
	 * Permission creation and duplicate errors follow their documented response schemas.
	 */
	public function test_permission_creation_responses_match_openapi() {
		$document = $this->load_openapi_document();
		wp_set_current_user( $this->factory->user->create_admin() );
		$params = array(
			'user_id' => $this->factory->user->create(),
			'action'  => 'write',
		);
		$responses = $document['paths']['/permissions']['post']['responses'];

		$created = $this->dispatch( 'POST', '/permissions', $params );
		$this->assertStatus( 201, $created );
		$this->assertSame( '#/components/schemas/Permission', $responses[201]['content']['application/json']['schema']['$ref'] );
		$this->assert_response_matches_schema( $created->get_data(), $document['components']['schemas']['Permission'], $document );
		$this->assertArrayHasKey( 'Location', $created->get_headers() );

		$duplicate = $this->dispatch( 'POST', '/permissions', $params );
		$this->assertStatus( 409, $duplicate );
		$this->assertSame( '#/components/schemas/Error', $responses[409]['content']['application/json']['schema']['$ref'] );
		$this->assertStringContainsString( 'glotpress_duplicate_permission', $responses[409]['description'] );
		$this->assertErrorCode( 'glotpress_duplicate_permission', $duplicate );
		$this->assert_response_matches_schema( $duplicate->get_data(), $document['components']['schemas']['Error'], $document );
		$this->assertSame( 409, $duplicate->get_data()['data']['status'] );
	}

	/**
	 * Every operation documents the arguments its route registers, with the same constraints.
	 *
	 * The registered side is the route index as clients see it (`WP_REST_Server::get_data_for_route()`,
	 * the data the generator reads from the live site). The documented side is wherever the
	 * generator puts an argument: path and query parameters (including the shared
	 * `page`/`per_page`/`offset` components) and the request body schema. For each argument the
	 * names, `required`, `type`, `enum`, `default`, `minimum`, `maximum`, `minItems`, `maxItems`
	 * and the array `items` must agree, so a constraint changed in a controller fails here until
	 * `bin/openapi-generate.py` is rerun.
	 */
	public function test_openapi_arguments_match_the_registered_route_arguments() {
		$document = $this->load_openapi_document();
		$prefix   = '/' . GP_REST_NAMESPACE;
		$compared = 0;

		foreach ( $this->server->get_routes() as $route => $handlers ) {
			if ( 0 !== strpos( $route, $prefix . '/' ) ) {
				continue;
			}

			$template = substr( preg_replace( '/\(\?P<(\w+)>[^)]*\)/', '{$1}', $route ), strlen( $prefix ) );
			$data     = $this->server->get_data_for_route( $route, $handlers, 'help' );

			foreach ( $data['endpoints'] as $endpoint ) {
				$args = is_array( $endpoint['args'] ) ? $endpoint['args'] : array();

				foreach ( $endpoint['methods'] as $method ) {
					$method = strtolower( $method );

					if ( in_array( $method, array( 'options', 'head' ), true ) ) {
						continue;
					}

					$this->assertArrayHasKey( $template, $document['paths'], "{$template} is documented." );
					$this->assertArrayHasKey( $method, $document['paths'][ $template ], "{$method} {$template} is documented." );

					$this->assert_operation_arguments_match(
						strtoupper( $method ) . ' ' . $template,
						$args,
						$document['paths'][ $template ][ $method ],
						$document,
						$template
					);
					++$compared;
				}
			}
		}

		$this->assertGreaterThan( 0, $compared );
	}

	/**
	 * Compares one operation's registered arguments with its documented ones.
	 *
	 * @param string $label    Operation label for the failure messages.
	 * @param array  $args     The registered arguments, as the route index reports them.
	 * @param array  $op       The documented operation.
	 * @param array  $document The whole document, to resolve `$ref`s.
	 * @param string $template The path template.
	 */
	protected function assert_operation_arguments_match( $label, $args, $op, $document, $template ) {
		$documented = array();

		foreach ( isset( $op['parameters'] ) ? $op['parameters'] : array() as $parameter ) {
			if ( isset( $parameter['$ref'] ) ) {
				$this->assertSame( 0, strpos( $parameter['$ref'], '#/components/parameters/' ), "{$label}: unexpected parameter reference." );
				$name = substr( $parameter['$ref'], strlen( '#/components/parameters/' ) );
				$this->assertArrayHasKey( $name, $document['components']['parameters'], "{$label}: the {$name} parameter component exists." );
				$parameter = $document['components']['parameters'][ $name ];
			}

			$documented[ $parameter['name'] ] = array(
				'in'       => $parameter['in'],
				'required' => ! empty( $parameter['required'] ),
				'schema'   => isset( $parameter['schema'] ) ? $parameter['schema'] : array(),
			);
		}

		if ( isset( $op['requestBody']['content'] ) ) {
			foreach ( $op['requestBody']['content'] as $content_type => $content ) {
				$schema   = $content['schema'];
				$required = isset( $schema['required'] ) ? $schema['required'] : array();

				foreach ( isset( $schema['properties'] ) ? $schema['properties'] : array() as $name => $property ) {
					// The uploaded file is a multipart part, not a registered argument.
					if ( 'multipart/form-data' === $content_type && 'file' === $name && ! isset( $args['file'] ) ) {
						continue;
					}

					$documented[ $name ] = array(
						'in'       => 'body',
						'required' => in_array( $name, $required, true ),
						'schema'   => $property,
					);
				}
			}
		}

		// Path arguments named only in the pattern are documented as plain required strings.
		foreach ( $documented as $name => $doc ) {
			if ( 'path' === $doc['in'] && ! isset( $args[ $name ] ) ) {
				$this->assertStringContainsString( '{' . $name . '}', $template, "{$label}: path parameter {$name} is in the template." );
				unset( $documented[ $name ] );
			}
		}

		$registered_names = array_map( 'strval', array_keys( $args ) );
		$documented_names = array_map( 'strval', array_keys( $documented ) );
		sort( $registered_names );
		sort( $documented_names );

		$this->assertSame( $registered_names, $documented_names, "{$label}: the documented argument names must match the registered ones." );

		foreach ( $args as $name => $arg ) {
			$doc = $documented[ $name ];

			$this->assertSame( ! empty( $arg['required'] ), $doc['required'], "{$label}: `{$name}` required." );

			$expected = $this->schema_facts( $arg );
			$actual   = $this->schema_facts( $doc['schema'] );

			foreach ( array_unique( array_merge( array_keys( $expected ), array_keys( $actual ) ) ) as $key ) {
				$this->assertSame(
					isset( $expected[ $key ] ) ? $expected[ $key ] : '(none)',
					isset( $actual[ $key ] ) ? $actual[ $key ] : '(none)',
					"{$label}: `{$name}` {$key}."
				);
			}
		}
	}

	/**
	 * Reduces a schema to the facts the contract promises: type, enum, default, bounds and,
	 * recursively, the array items and object properties.
	 *
	 * The OpenAPI side spells a nullable or multi-type argument with `nullable` and `anyOf`, so
	 * both sides are normalized to a sorted list of type names.
	 *
	 * @param array $schema A registered argument or a documented schema.
	 * @return array The facts.
	 */
	protected function schema_facts( $schema ) {
		$facts = array( 'type' => $this->schema_types( $schema ) );

		foreach ( array( 'enum', 'default', 'minimum', 'maximum', 'minItems', 'maxItems' ) as $key ) {
			if ( array_key_exists( $key, $schema ) ) {
				$facts[ $key ] = $schema[ $key ];
			}
		}

		if ( ! empty( $schema['items'] ) ) {
			$facts['items'] = $this->schema_facts( $schema['items'] );
		}

		if ( ! empty( $schema['properties'] ) ) {
			$properties = array();

			foreach ( $schema['properties'] as $name => $property ) {
				$properties[ $name ] = $this->schema_facts( $property );
			}

			ksort( $properties );
			$facts['properties'] = $properties;
		}

		return $facts;
	}

	/**
	 * Lists the type names of a schema, sorted, with `null` for a nullable one.
	 *
	 * @param array $schema A registered argument or a documented schema.
	 * @return string[] The type names.
	 */
	protected function schema_types( $schema ) {
		$types = array();

		if ( isset( $schema['type'] ) ) {
			$types = (array) $schema['type'];
		} elseif ( isset( $schema['anyOf'] ) ) {
			foreach ( $schema['anyOf'] as $option ) {
				if ( isset( $option['enum'] ) && array( null ) === $option['enum'] ) {
					$types[] = 'null';
					continue;
				}

				$types = array_merge( $types, $this->schema_types( $option ) );
			}
		}

		if ( ! empty( $schema['nullable'] ) ) {
			$types[] = 'null';
		}

		$types = array_values( array_unique( $types ) );
		sort( $types );

		return $types;
	}

	/**
	 * Every error code in a README status table is a code the API can return.
	 *
	 * A code must be registered in `gp_rest_error_registry()` or be a WordPress core code the
	 * routes reuse, and the table's status must be the one the code is served with.
	 */
	public function test_readme_status_tables_use_registered_error_codes() {
		$readme = file_get_contents( dirname( __DIR__, 4 ) . '/docs/rest-api/README.md' );
		$core   = array(
			'rest_no_route'               => 404,
			'rest_invalid_param'          => 400,
			'rest_missing_callback_param' => 400,
			'rest_forbidden'              => 401,
			'rest_not_logged_in'          => 401,
		);

		$registry = gp_rest_error_registry();
		$found    = 0;

		preg_match_all( '/^\| `(\d{3})` \| `([^`]+)` \|/m', $readme, $rows, PREG_SET_ORDER );

		foreach ( $rows as $row ) {
			list( , $status, $code ) = $row;

			// A placeholder in braces names a family of codes, which the prose spells out.
			if ( false !== strpos( $code, '{' ) ) {
				continue;
			}

			if ( isset( $registry[ $code ] ) ) {
				$expected = $registry[ $code ]['status'];
			} elseif ( isset( $core[ $code ] ) ) {
				$expected = $core[ $code ];
			} else {
				$this->fail( "The README documents `{$code}`, which is neither registered nor a core code." );
			}

			$this->assertSame( $expected, (int) $status, "The README documents `{$code}` with the wrong status." );
			++$found;
		}

		$this->assertGreaterThan( 50, $found );
	}
}
