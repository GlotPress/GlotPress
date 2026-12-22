<?php
/**
 * Base controller providing the WordPress controller methods GlotPress relies on.
 *
 * @package GlotPress
 * @subpackage REST
 * @since 4.2.0
 */

/**
 * Parent of every GlotPress REST controller.
 *
 * GlotPress supports WordPress 4.6, which predates `WP_REST_Controller`, and the controller
 * class changed between versions. Extending one GlotPress-owned class on every WordPress
 * version keeps a single code path under test; it provides the schema and collection
 * methods the resource controllers use, behaving like the core class.
 *
 * @since 4.2.0
 */
abstract class GP_REST_Controller_Base {

	/**
	 * Retrieves the item schema.
	 *
	 * Resource controllers override this.
	 *
	 * @since 4.2.0
	 *
	 * @return array Item schema.
	 */
	public function get_item_schema() {
		return $this->add_additional_fields_schema( array() );
	}

	/**
	 * Retrieves the resource schema exposed through discovery.
	 *
	 * Internal `arg_options` entries are stripped from the properties.
	 *
	 * @since 4.2.0
	 *
	 * @return array Public resource schema.
	 */
	public function get_public_item_schema() {
		$schema = $this->get_item_schema();

		foreach ( array_keys( $schema['properties'] ?? array() ) as $name ) {
			unset( $schema['properties'][ $name ]['arg_options'] );
		}

		return $schema;
	}

	/**
	 * Includes response links in an item of a collection.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Response $response Item response.
	 * @return array|WP_REST_Response Collection item.
	 */
	public function prepare_response_for_collection( $response ) {
		if ( ! ( $response instanceof WP_REST_Response ) ) {
			return $response;
		}

		$data = (array) $response->get_data();

		// WordPress 4.6 has no compact link helper, so items carry no links there.
		$links = method_exists( 'WP_REST_Server', 'get_compact_response_links' )
			? WP_REST_Server::get_compact_response_links( $response )
			: array();

		if ( ! empty( $links ) ) {
			$data['_links'] = $links;
		}

		return $data;
	}

	/**
	 * Adds the fields registered with `register_rest_field()` to a schema.
	 *
	 * Fields can only be registered on WordPress 4.7 and later; on 4.6 the schema is
	 * returned unchanged.
	 *
	 * @since 4.2.0
	 *
	 * @param array $schema Resource schema.
	 * @return array Resource schema.
	 */
	protected function add_additional_fields_schema( $schema ) {
		global $wp_rest_additional_fields;

		if ( empty( $schema['title'] ) || empty( $wp_rest_additional_fields[ $schema['title'] ] ) ) {
			return $schema;
		}

		foreach ( $wp_rest_additional_fields[ $schema['title'] ] as $field_name => $field_options ) {
			if ( ! empty( $field_options['schema'] ) ) {
				$schema['properties'][ $field_name ] = $field_options['schema'];
			}
		}

		return $schema;
	}

	/**
	 * Adds the values of the fields registered with `register_rest_field()` to a response.
	 *
	 * The counterpart of `add_additional_fields_schema()`: a field a plugin registers for a
	 * GlotPress object type is served, not only advertised in the schema. The fields are
	 * read-only here; `update_callback` is not called.
	 *
	 * @since 4.2.0
	 *
	 * @param array           $data        Response data.
	 * @param WP_REST_Request $request     The request.
	 * @param string          $object_type The schema title, e.g. `glotpress_project`.
	 * @return array Response data.
	 */
	protected function add_additional_fields_to_object( $data, $request, $object_type ) {
		global $wp_rest_additional_fields;

		if ( empty( $wp_rest_additional_fields[ $object_type ] ) ) {
			return $data;
		}

		foreach ( $wp_rest_additional_fields[ $object_type ] as $field_name => $field_options ) {
			if ( ! empty( $field_options['get_callback'] ) ) {
				$data[ $field_name ] = call_user_func( $field_options['get_callback'], $data, $field_name, $request, $object_type );
			}
		}

		return $data;
	}
}
