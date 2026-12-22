<?php
/**
 * Concrete REST controller used to test the shared base-class helpers.
 *
 * Not collected by PHPUnit (no `test_` prefix). Test files require it after the REST controllers
 * are loaded, because it extends `GP_REST_Controller`.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

/**
 * Exposes the protected helpers of `GP_REST_Controller`.
 *
 * @since 4.2.0
 */
class GP_REST_Stub_Controller extends GP_REST_Controller {

	/**
	 * The base path of the resource.
	 *
	 * @var string
	 */
	protected $rest_base = 'stub';

	/**
	 * Registers no routes.
	 */
	public function register_routes() {}

	/**
	 * Retrieves a schema with an `arg_options` entry, which the public schema must strip.
	 *
	 * @return array The schema.
	 */
	public function get_item_schema() {
		return $this->add_additional_fields_schema(
			array(
				'$schema'    => 'http://json-schema.org/draft-04/schema#',
				'title'      => 'gp_stub',
				'type'       => 'object',
				'properties' => array(
					'id' => array(
						'type'        => 'integer',
						'arg_options' => array( 'sanitize_callback' => 'absint' ),
					),
				),
			)
		);
	}

	/**
	 * Calls a protected or public method of the controller.
	 *
	 * @param string $method Method name.
	 * @param mixed  ...$args Arguments.
	 * @return mixed The method's result.
	 */
	public function call( $method, ...$args ) {
		return $this->$method( ...$args );
	}
}
