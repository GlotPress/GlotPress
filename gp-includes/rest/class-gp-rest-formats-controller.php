<?php
/**
 * GlotPress REST API formats controller.
 *
 * @package GlotPress
 * @subpackage REST
 * @since 4.2.0
 */

/**
 * Handles the read-only list of registered export formats.
 *
 * @since 4.2.0
 */
class GP_REST_Formats_Controller extends GP_REST_Controller {

	/**
	 * The base path of the resource.
	 *
	 * @since 4.2.0
	 * @var string
	 */
	protected $rest_base = 'formats';

	/**
	 * Registers the route.
	 *
	 * @since 4.2.0
	 */
	public function register_routes() {
		gp_rest_register_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'check_read_permission' ),
					'args'                => $this->get_collection_params(),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
	}

	/**
	 * Returns the registered export formats.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response, or an error.
	 */
	public function get_items( $request ) {
		$pagination = $this->get_pagination( $request );
		if ( is_wp_error( $pagination ) ) {
			return $pagination;
		}

		$items = array();

		foreach ( GP::$formats as $key => $format ) {
			$items[] = array(
				'key'            => $key,
				'name'           => $format->name,
				'extension'      => $format->extension,
				'alt_extensions' => array_values( (array) $format->alt_extensions ),
			);
		}

		$total = count( $items );

		$data = array();

		foreach ( array_slice( $items, $pagination['offset'], $pagination['per_page'] ) as $item ) {
			$data[] = $this->add_additional_fields_to_object( $item, $request, 'glotpress_format' );
		}

		$response = rest_ensure_response( $data );

		return $this->add_pagination_headers( $response, $total, $pagination, $request );
	}

	/**
	 * Retrieves the schema for a single format.
	 *
	 * @since 4.2.0
	 *
	 * @return array The schema.
	 */
	public function get_item_schema() {
		if ( $this->schema ) {
			return $this->add_additional_fields_schema( $this->schema );
		}

		$this->schema = array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'glotpress_format',
			'type'       => 'object',
			'properties' => array(
				'key'            => array(
					'description' => __( 'Identifier of the format, used as the format argument of the export endpoints.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'name'           => array(
					'description' => __( 'Human readable name of the format.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'extension'      => array(
					'description' => __( 'File extension used when exporting in this format.', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'alt_extensions' => array(
					'description' => __( 'Additional file extensions recognised when importing this format.', 'glotpress' ),
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
			),
		);

		return $this->add_additional_fields_schema( $this->schema );
	}
}
