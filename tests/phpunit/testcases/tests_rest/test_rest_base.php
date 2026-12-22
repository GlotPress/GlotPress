<?php
/**
 * Tests for the shared REST controller base classes.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

/**
 * @covers GP_REST_Controller
 * @covers GP_REST_Controller_Base
 */
class GP_Test_REST_Base extends GP_UnitTestCase_REST {

	/**
	 * The controller under test.
	 *
	 * @var GP_REST_Stub_Controller
	 */
	protected $controller;

	public function setUp(): void {
		parent::setUp();

		require_once GP_TESTS_DIR . '/lib/rest-stub-controller.php';

		$this->controller = new GP_REST_Stub_Controller();
	}

	/**
	 * Builds the pagination headers for a collection and returns the Link header.
	 *
	 * @param int $total    Total items.
	 * @param int $page     Requested page.
	 * @param int $per_page Items per page.
	 * @return string The Link header, or an empty string.
	 */
	protected function link_header( $total, $page, $per_page = 10 ) {
		$request = new WP_REST_Request( 'GET', '/' . GP_REST_NAMESPACE . '/stub' );
		$request->set_query_params( array( 'page' => $page ) );

		$response = $this->controller->call(
			'add_pagination_headers',
			new WP_REST_Response( array() ),
			$total,
			array(
				'per_page' => $per_page,
				'page'     => $page,
				'offset'   => ( $page - 1 ) * $per_page,
			),
			$request
		);

		$headers = $response->get_headers();

		return isset( $headers['Link'] ) ? $headers['Link'] : '';
	}

	public function test_the_gp_base_is_the_real_parent() {
		$this->assertSame( 'GP_REST_Controller_Base', get_parent_class( 'GP_REST_Controller' ) );
		$this->assertNotSame( 'WP_REST_Controller', get_parent_class( 'GP_REST_Controller' ) );
	}

	public function test_public_schema_strips_arg_options() {
		$schema = $this->controller->get_public_item_schema();

		$this->assertSame( 'gp_stub', $schema['title'] );
		$this->assertArrayNotHasKey( 'arg_options', $schema['properties']['id'] );
		$this->assertArrayHasKey( 'arg_options', $this->controller->get_item_schema()['properties']['id'] );
	}

	public function test_additional_fields_are_added_to_the_schema() {
		register_rest_field(
			'gp_stub',
			'gp_extra',
			array(
				'get_callback' => '__return_true',
				'schema'       => array( 'type' => 'string' ),
			)
		);

		$schema = $this->controller->get_item_schema();

		$this->assertSame( array( 'type' => 'string' ), $schema['properties']['gp_extra'] );

		global $wp_rest_additional_fields;
		unset( $wp_rest_additional_fields['gp_stub'] );
	}

	public function test_prepare_response_for_collection_includes_compact_links() {
		$response = new WP_REST_Response( array( 'id' => 3 ) );
		$response->add_link( 'self', 'https://example.org/self' );
		$response->add_link( 'collection', 'https://example.org/all' );

		$data = $this->controller->prepare_response_for_collection( $response );

		$this->assertSame( 3, $data['id'] );
		$this->assertArrayHasKey( '_links', $data );
		$this->assertSame( 'https://example.org/self', $data['_links']['self'][0]['href'] );
	}

	public function test_prepare_response_for_collection_without_links() {
		$data = $this->controller->prepare_response_for_collection( new WP_REST_Response( array( 'id' => 3 ) ) );

		$this->assertSame( array( 'id' => 3 ), $data );
	}

	public function test_not_found_error_status_comes_from_the_registry() {
		$error = $this->controller->call( 'not_found_error', 'project', 'Invalid project ID.' );

		$this->assertSame( 'glotpress_project_not_found', $error->get_error_code() );
		$this->assertSame( array( 'status' => 404 ), $error->get_error_data() );
	}

	public function test_prev_link_is_clamped_to_the_last_page() {
		$link = $this->link_header( 30, 50 );

		$this->assertStringContainsString( 'page=3>; rel="prev"', $link );
		$this->assertStringContainsString( 'rel="first"', $link );
		$this->assertStringNotContainsString( 'rel="next"', $link );
		$this->assertStringNotContainsString( 'page=49', $link );
	}

	public function test_get_pagination_caps_a_huge_page_inside_the_integer_range() {
		$request = new WP_REST_Request( 'GET', '/' . GP_REST_NAMESPACE . '/stub' );
		$request->set_query_params(
			array(
				'page'     => PHP_INT_MAX,
				'per_page' => 10,
			)
		);

		$pagination = $this->controller->call( 'get_pagination', $request );

		$this->assertIsInt( $pagination['offset'] );
		$this->assertGreaterThan( 0, $pagination['offset'] );
		$this->assertSame( ( $pagination['page'] - 1 ) * 10, $pagination['offset'] );
	}

	public function test_prev_link_in_range() {
		$link = $this->link_header( 30, 2 );

		$this->assertStringContainsString( 'page=1>; rel="prev"', $link );
		$this->assertStringContainsString( 'page=3>; rel="next"', $link );
	}

	public function test_no_prev_link_for_an_empty_collection() {
		$link = $this->link_header( 0, 5 );

		$this->assertStringNotContainsString( 'rel="prev"', $link );
		$this->assertStringNotContainsString( 'rel="next"', $link );
	}

	public function test_no_prev_link_on_the_first_page() {
		$link = $this->link_header( 30, 1 );

		$this->assertStringNotContainsString( 'rel="prev"', $link );
		$this->assertStringContainsString( 'rel="next"', $link );
	}

	public function test_hidden_originals_sql_for_a_reader() {
		$project = $this->factory->project->create();
		$this->set_normal_user_as_current();

		$this->assertSame( ' AND o.priority > -2', $this->controller->call( 'hidden_originals_sql', $project->id ) );
		$this->assertSame( ' AND priority > -2', $this->controller->call( 'hidden_originals_sql', $project->id, 'priority' ) );
	}

	public function test_hidden_originals_sql_for_a_writer() {
		$project = $this->factory->project->create();
		$this->set_admin_user_as_current();

		$this->assertSame( '', $this->controller->call( 'hidden_originals_sql', $project->id ) );
	}

	public function test_hidden_originals_sql_matches_can_view_original() {
		$project = $this->factory->project->create();
		$hidden  = (object) array(
			'priority'   => -2,
			'project_id' => $project->id,
		);

		$this->set_normal_user_as_current();
		$this->assertFalse( $this->controller->call( 'can_view_original', $hidden ) );
		$this->assertNotSame( '', $this->controller->call( 'hidden_originals_sql', $project->id ) );

		$this->set_admin_user_as_current();
		$this->assertTrue( $this->controller->call( 'can_view_original', $hidden ) );
		$this->assertSame( '', $this->controller->call( 'hidden_originals_sql', $project->id ) );
	}

	public function test_get_project_or_error() {
		$project = $this->factory->project->create();

		$found = $this->controller->call( 'get_project_or_error', $project->id );
		$this->assertInstanceOf( GP_Project::class, $found );
		$this->assertSame( (int) $project->id, (int) $found->id );

		foreach ( array( 0, -4, 999999 ) as $id ) {
			$error = $this->controller->call( 'get_project_or_error', $id );

			$this->assertWPError( $error );
			$this->assertSame( 'glotpress_project_not_found', $error->get_error_code() );
			$this->assertSame( 'Invalid project ID.', $error->get_error_message() );
			$this->assertSame( 404, $error->get_error_data()['status'] );
		}
	}

	public function test_get_translation_set_or_error() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		$found = $this->controller->call( 'get_translation_set_or_error', $set->id );
		$this->assertInstanceOf( GP_Translation_Set::class, $found );

		foreach ( array( 0, -1, 999999 ) as $id ) {
			$error = $this->controller->call( 'get_translation_set_or_error', $id );

			$this->assertWPError( $error );
			$this->assertSame( 'glotpress_translation_set_not_found', $error->get_error_code() );
			$this->assertSame( 'Invalid translation set ID.', $error->get_error_message() );
			$this->assertSame( 404, $error->get_error_data()['status'] );
		}
	}

	public function test_prepare_project_summary() {
		$parent = $this->factory->project->create();
		$child  = $this->factory->project->create(
			array(
				'parent_project_id'   => $parent->id,
				'source_url_template' => 'https://example.org/%file%',
			)
		);

		$summary = $this->controller->call( 'prepare_project_summary', GP::$project->get( $child->id ) );

		$this->assertSame(
			array( 'id', 'name', 'slug', 'path', 'description', 'parent_project_id', 'source_url_template', 'active' ),
			array_keys( $summary )
		);
		$this->assertSame( (int) $child->id, $summary['id'] );
		$this->assertSame( (int) $parent->id, $summary['parent_project_id'] );
		$this->assertSame( 'https://example.org/%file%', $summary['source_url_template'] );
		$this->assertIsBool( $summary['active'] );

		$top = $this->controller->call( 'prepare_project_summary', GP::$project->get( $parent->id ) );
		$this->assertNull( $top['parent_project_id'] );
	}

	public function test_validate_uploaded_file() {
		$tmp = tempnam( get_temp_dir(), 'gp-test-upload' );
		file_put_contents( $tmp, 'x' );

		$request = new WP_REST_Request( 'POST', '/' . GP_REST_NAMESPACE . '/stub' );
		$request->set_file_params( array( 'file' => array( 'tmp_name' => $tmp, 'name' => 'a.po', 'error' => UPLOAD_ERR_OK ) ) );

		$file = $this->controller->call( 'validate_uploaded_file', $request );
		$this->assertSame( $tmp, $file['tmp_name'] );
		$this->assertSame( 'a.po', $file['name'] );

		$other = new WP_REST_Request( 'POST', '/' . GP_REST_NAMESPACE . '/stub' );
		$other->set_file_params( array( 'upload' => array( 'tmp_name' => $tmp ) ) );
		$this->assertSame( $tmp, $this->controller->call( 'validate_uploaded_file', $other, 'upload' )['tmp_name'] );

		unlink( $tmp );
	}

	public function test_validate_uploaded_file_rejects_bad_uploads() {
		$bad = array(
			'missing'    => array(),
			'not array'  => array( 'file' => 'x' ),
			'no tmp'     => array( 'file' => array( 'name' => 'a.po' ) ),
			'empty tmp'  => array( 'file' => array( 'tmp_name' => '' ) ),
			'php error'  => array( 'file' => array( 'tmp_name' => __FILE__, 'error' => UPLOAD_ERR_PARTIAL ) ),
			'unreadable' => array( 'file' => array( 'tmp_name' => '/nonexistent/file.po' ) ),
		);

		foreach ( $bad as $label => $files ) {
			$request = new WP_REST_Request( 'POST', '/' . GP_REST_NAMESPACE . '/stub' );
			$request->set_file_params( $files );

			$error = $this->controller->call( 'validate_uploaded_file', $request, 'file', 'The file argument is required and must be an uploaded CSV file.' );

			$this->assertWPError( $error, $label );
			$this->assertSame( 'rest_invalid_param', $error->get_error_code(), $label );
			$this->assertSame( 400, $error->get_error_data()['status'], $label );
			$this->assertSame( 'The file argument is required and must be an uploaded CSV file.', $error->get_error_message(), $label );
		}
	}

	public function test_validate_uploaded_file_default_message() {
		$request = new WP_REST_Request( 'POST', '/' . GP_REST_NAMESPACE . '/stub' );

		$error = $this->controller->call( 'validate_uploaded_file', $request, 'attachment' );

		$this->assertSame( 'The attachment argument is required and must be an uploaded file.', $error->get_error_message() );
	}

	public function test_with_temp_file_writes_runs_and_deletes() {
		$seen = array();

		$result = $this->controller->call(
			'with_temp_file',
			'hello',
			static function ( $path ) use ( &$seen ) {
				$seen = array( $path, file_exists( $path ), file_get_contents( $path ) );

				return 'done';
			},
			'glotpress_project_storage_failed',
			'Cannot read.'
		);

		$this->assertSame( 'done', $result );
		$this->assertTrue( $seen[1] );
		$this->assertSame( 'hello', $seen[2] );
		$this->assertFileDoesNotExist( $seen[0] );
	}

	public function test_with_temp_file_deletes_the_file_when_the_callback_throws() {
		$path = null;

		try {
			$this->controller->call(
				'with_temp_file',
				'x',
				static function ( $file ) use ( &$path ) {
					$path = $file;
					throw new RuntimeException( 'reader blew up' );
				},
				'glotpress_project_storage_failed',
				'Cannot read.'
			);
			$this->fail( 'The exception was swallowed.' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( 'reader blew up', $e->getMessage() );
		}

		$this->assertNotNull( $path );
		$this->assertFileDoesNotExist( $path );
	}

	public function test_with_temp_file_returns_the_callback_error() {
		$error = $this->controller->call(
			'with_temp_file',
			'x',
			static function () {
				return new WP_Error( 'x', 'y' );
			},
			'glotpress_project_storage_failed',
			'Cannot read.'
		);

		$this->assertSame( 'x', $error->get_error_code() );
	}

	public function test_public_reads_can_be_restricted_with_a_filter() {
		$this->assertStatus( 200, $this->dispatch( 'GET', '/projects' ) );

		add_filter( 'gp_rest_read_permission', '__return_false' );

		$anonymous = $this->dispatch( 'GET', '/projects' );
		$this->assertStatus( 401, $anonymous );
		$this->assertErrorCode( 'rest_forbidden', $anonymous );

		wp_set_current_user( $this->factory->user->create() );
		$response = $this->dispatch( 'GET', '/projects' );
		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	public function test_every_read_route_has_a_real_permission_check() {
		foreach ( $this->server->get_routes() as $route => $handlers ) {
			if ( 0 !== strpos( $route, '/' . GP_REST_NAMESPACE . '/' ) ) {
				continue;
			}

			foreach ( $handlers as $handler ) {
				$this->assertNotSame( '__return_true', $handler['permission_callback'], $route );
			}
		}
	}

	public function test_registered_fields_are_served() {
		register_rest_field(
			'glotpress_format',
			'gp_test_field',
			array(
				'get_callback' => static function ( $data, $field, $request, $object_type ) {
					return $object_type . ':' . $data['key'];
				},
				'schema'       => array( 'type' => 'string' ),
			)
		);

		$response = $this->dispatch( 'GET', '/formats' );
		unset( $GLOBALS['wp_rest_additional_fields']['glotpress_format'] );

		$this->assertSame( 'glotpress_format:' . $response->get_data()[0]['key'], $response->get_data()[0]['gp_test_field'] );
	}

	public function test_with_lock_returns_the_result_and_releases_the_lock() {
		global $wpdb;

		$run = function () {
			return $this->controller->call( 'with_lock', 'test', static function () {
				return 'done';
			}, 'glotpress_project_storage_failed' );
		};

		$this->assertSame( 'done', $run() );

		$lock = 'gp_rest_' . md5( DB_NAME . ':' . $wpdb->gp_projects . ':test' );
		$this->assertSame( '1', (string) $wpdb->get_var( $wpdb->prepare( 'SELECT IS_FREE_LOCK(%s)', $lock ) ) );
	}

	public function test_with_lock_runs_the_callback_where_the_database_has_no_locks() {
		$break = static function ( $query ) {
			return false !== strpos( $query, 'GET_LOCK' ) ? str_replace( 'GET_LOCK', 'GP_NO_SUCH_FUNCTION', $query ) : $query;
		};

		add_filter( 'query', $break );
		$result = $this->controller->call( 'with_lock', 'test', static function () {
			return 'done';
		}, 'glotpress_project_storage_failed' );
		remove_filter( 'query', $break );

		$this->assertSame( 'done', $result );
	}
}
