<?php
/**
 * Base class for the REST API feature tests.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

/**
 * Sends requests through everything an HTTP request to the REST API goes through.
 *
 * The unit tests in `tests_rest/` dispatch a request object as a user set by the test. A
 * feature test instead fills the PHP request globals and calls
 * `WP_REST_Server::serve_request()`, so authentication, body parsing, uploads, argument
 * validation, permission checks, the callback and the JSON output all run, and the test reads
 * the JSON that would go over the wire. Users authenticate with a real Application Password.
 *
 * `assertOutcome()` names the documented outcome a request must have. `GP_Test_REST_Feature_Coverage`
 * reads those calls and fails when an outcome documented in `docs/rest-api/README.md` has no
 * feature test.
 *
 * @since 4.2.0
 */
abstract class GP_UnitTestCase_REST_Feature extends GP_UnitTestCase_REST {

	use GP_REST_OpenAPI_Assertions;

	/**
	 * Application Passwords by user ID.
	 *
	 * @var array<int,string>
	 */
	protected $passwords = array();

	/**
	 * The operation of the last request, e.g. `GET /projects/5`.
	 *
	 * @var string
	 */
	protected $last_operation = '';

	/**
	 * Temporary upload files to delete.
	 *
	 * @var string[]
	 */
	protected $uploads = array();

	public function setUp(): void {
		parent::setUp();

		// Application Passwords need HTTPS and a REST request, which a test process is not.
		add_filter( 'wp_is_application_passwords_available', '__return_true' );
		add_filter( 'application_password_is_api_request', '__return_true' );
	}

	public function tearDown(): void {
		foreach ( $this->uploads as $file ) {
			if ( file_exists( $file ) ) {
				unlink( $file );
			}
		}

		parent::tearDown();
	}

	/**
	 * Sends a request and returns what went over the wire.
	 *
	 * @param string $operation Method and path relative to the namespace, e.g. `PATCH /projects/5`.
	 * @param array  $args {
	 *     Optional. The request.
	 *
	 *     @type int    $as       User ID to authenticate as; anonymous when omitted.
	 *     @type array  $query    Query arguments.
	 *     @type array  $json     JSON body.
	 *     @type string $raw      Raw body sent as JSON, to send a malformed one.
	 *     @type array  $form     Multipart fields.
	 *     @type array  $file     Upload of the `file` field: `name` and `content`.
	 *     @type string $password Password to send instead of the user's Application Password.
	 * }
	 * @return array The response: `status`, `headers` and the decoded `body`.
	 */
	protected function request( $operation, $args = array() ) {
		list( $method, $path ) = explode( ' ', $operation, 2 );

		$globals = array( $_SERVER, $_GET, $_POST, $_FILES );
		$user    = get_current_user_id();

		// phpcs:ignore PHPCompatibility.Variables.RemovedPredefinedGlobalVariables.http_raw_post_dataDeprecatedRemoved
		$GLOBALS['HTTP_RAW_POST_DATA'] = '';

		$_SERVER['REQUEST_METHOD'] = $method;
		$_GET                      = isset( $args['query'] ) ? $args['query'] : array();
		$_POST                     = isset( $args['form'] ) ? $args['form'] : array();
		$_FILES                    = array();
		unset( $_SERVER['CONTENT_TYPE'], $_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW'] );

		if ( isset( $args['json'] ) || isset( $args['raw'] ) ) {
			$_SERVER['CONTENT_TYPE'] = 'application/json';
			// phpcs:ignore PHPCompatibility.Variables.RemovedPredefinedGlobalVariables.http_raw_post_dataDeprecatedRemoved
			$GLOBALS['HTTP_RAW_POST_DATA'] = isset( $args['raw'] ) ? $args['raw'] : wp_json_encode( (object) $args['json'] );
		} elseif ( isset( $args['form'] ) || isset( $args['file'] ) ) {
			$_SERVER['CONTENT_TYPE'] = 'multipart/form-data';
		}

		if ( isset( $args['file'] ) ) {
			$upload          = tempnam( get_temp_dir(), 'gp-feature' );
			$this->uploads[] = $upload;
			file_put_contents( $upload, $args['file']['content'] );
			$_FILES['file'] = array(
				'name'     => $args['file']['name'],
				'type'     => 'application/octet-stream',
				'tmp_name' => $upload,
				'error'    => UPLOAD_ERR_OK,
				'size'     => filesize( $upload ),
			);
		}

		if ( isset( $args['as'] ) ) {
			$_SERVER['PHP_AUTH_USER'] = get_userdata( $args['as'] )->user_login;
			$_SERVER['PHP_AUTH_PW']   = isset( $args['password'] ) ? $args['password'] : $this->application_password( $args['as'] );
		}

		// Forget the current user, so WordPress determines it from the request, as it does
		// while it loads and before the REST server runs.
		$GLOBALS['current_user']                        = null;
		$GLOBALS['wp_rest_application_password_status'] = null;
		wp_get_current_user();

		$this->server->sent_headers = array();
		$this->server->sent_body    = '';
		$this->server->status       = null;
		$this->last_operation       = $operation;

		try {
			$this->server->serve_request( '/' . GP_REST_NAMESPACE . $path );
		} finally {
			list( $_SERVER, $_GET, $_POST, $_FILES ) = $globals;
			unset( $GLOBALS['HTTP_RAW_POST_DATA'] );
			wp_set_current_user( $user );
		}

		return array(
			'status'  => null === $this->server->status ? 200 : $this->server->status,
			'headers' => $this->server->sent_headers,
			'body'    => json_decode( $this->server->sent_body, true ),
		);
	}

	/**
	 * Returns an Application Password of a user, creating it on first use.
	 *
	 * @param int $user_id User ID.
	 * @return string The password.
	 */
	protected function application_password( $user_id ) {
		if ( ! isset( $this->passwords[ $user_id ] ) ) {
			$created = WP_Application_Passwords::create_new_application_password( $user_id, array( 'name' => 'Feature tests' ) );

			$this->passwords[ $user_id ] = $created[0];
		}

		return $this->passwords[ $user_id ];
	}

	/**
	 * Asserts that the last request had a documented outcome.
	 *
	 * Checks the operation, the status, the error code, and the body against the OpenAPI
	 * schema of that status. Pass literals: the coverage test reads them from the source.
	 *
	 * @param string $operation Method and path template, e.g. `PATCH /projects/{id}`.
	 * @param int    $status    Expected status.
	 * @param string $code      Expected error code, or an empty string for a success.
	 * @param array  $response  The response from `request()`.
	 */
	protected function assertOutcome( $operation, $status, $code, $response ) {
		$pattern = '#^' . preg_replace( '/\\\\\{\w+\\\\\}/', '[^/]+', preg_quote( $operation, '#' ) ) . '$#';
		$this->assertMatchesRegularExpression( $pattern, $this->last_operation, 'The outcome belongs to another operation.' );

		$body = $response['body'];
		$this->assertSame( $status, $response['status'], $operation . ' answered: ' . wp_json_encode( $body ) );
		$this->assertSame( $code, isset( $body['code'], $body['data']['status'] ) ? $body['code'] : '' );

		list( $method, $template ) = explode( ' ', $operation, 2 );

		$document = $this->load_openapi_document();
		$this->assertArrayHasKey( $template, $document['paths'] );
		$responses = $document['paths'][ $template ][ strtolower( $method ) ]['responses'];

		if ( 204 === $status ) {
			$this->assertNull( $body );
			return;
		}

		$this->assertJsonContentType( $response );

		if ( isset( $responses[ $status ]['content'] ) ) {
			$this->assert_response_matches_schema( $body, $responses[ $status ]['content']['application/json']['schema'], $document );
		} else {
			// The general errors any endpoint can answer are documented once, not per operation.
			$this->assertContains( $code, array( 'rest_invalid_json', 'rest_invalid_param', 'rest_missing_callback_param', 'rest_no_route', 'glotpress_invalid_pagination' ), 'The outcome is not documented for this operation.' );
		}

		if ( 201 === $status ) {
			$this->assertArrayHasKey( 'Location', $response['headers'] );
		}
	}

	/**
	 * Makes the database refuse matching queries, to reach the storage errors.
	 *
	 * @param string   $pattern Regular expression matched against each query.
	 * @param callable $request Sends the request; its return value is returned.
	 * @return mixed The callback's return value.
	 */
	protected function with_failing_queries( $pattern, callable $request ) {
		global $wpdb;

		$fail = static function ( $query ) use ( $pattern ) {
			return preg_match( $pattern, $query ) ? 'SELECT * FROM gp_feature_test_missing_table' : $query;
		};

		add_filter( 'query', $fail, PHP_INT_MAX );
		$suppress = $wpdb->suppress_errors( true );

		try {
			return $request();
		} finally {
			$wpdb->suppress_errors( $suppress );
			remove_filter( 'query', $fail, PHP_INT_MAX );
		}
	}

	/**
	 * Creates a user holding one GlotPress permission.
	 *
	 * @param string      $action      The action.
	 * @param string|null $object_type The object type.
	 * @param mixed       $object_id   The object ID.
	 * @return int The user ID.
	 */
	protected function user_with_permission( $action, $object_type = null, $object_id = null ) {
		$user_id = $this->factory->user->create();
		GP::$permission->create( compact( 'user_id', 'action', 'object_type', 'object_id' ) );

		return $user_id;
	}

	/**
	 * Creates a user who may approve translations of a set.
	 *
	 * @param GP_Translation_Set $set The set.
	 * @return int The user ID.
	 */
	protected function validator_of( $set ) {
		$user_id = $this->factory->user->create();
		GP::$validator_permission->create(
			array(
				'user_id'     => $user_id,
				'action'      => 'approve',
				'project_id'  => $set->project_id,
				'locale_slug' => $set->locale,
				'set_slug'    => $set->slug,
			)
		);

		return $user_id;
	}
}
