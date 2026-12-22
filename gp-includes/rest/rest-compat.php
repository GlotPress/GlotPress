<?php
/**
 * Route argument handling for WordPress versions with limited REST schema support.
 *
 * @package GlotPress
 * @subpackage REST
 * @since 4.2.0
 */

/**
 * Decides whether routes get the legacy argument adapter.
 *
 * WordPress 5.7 introduced the array and object schema validation the REST API relies on,
 * so older versions need the adapter. The decision is filterable so tests can exercise the
 * legacy validator on a modern WordPress.
 *
 * @since 4.2.0
 *
 * @return bool Whether to adapt route arguments with the legacy validator.
 */
function gp_rest_use_legacy_args() {
	/**
	 * Filters whether GlotPress routes use the legacy argument validator.
	 *
	 * @since 4.2.0
	 *
	 * @param bool $use_legacy True when the running WordPress lacks `rest_validate_array_value_from_schema()`.
	 */
	return (bool) apply_filters( 'gp_rest_use_legacy_args', ! function_exists( 'rest_validate_array_value_from_schema' ) );
}

/**
 * Registers a GlotPress route with equivalent argument handling on older WordPress.
 *
 * @since 4.2.0
 *
 * @param string $route_namespace REST namespace.
 * @param string $route           Route pattern.
 * @param array  $endpoints       Handler definitions and public schema callback.
 */
function gp_rest_register_route( $route_namespace, $route, $endpoints ) {
	if ( gp_rest_use_legacy_args() ) {
		foreach ( $endpoints as &$endpoint ) {
			if ( ! isset( $endpoint['callback'] ) ) {
				continue;
			}

			$endpoint = gp_rest_legacy_endpoint( $endpoint );
		}
		unset( $endpoint );
	}

	register_rest_route( $route_namespace, $route, $endpoints );
}

/**
 * Adapts a route definition to the legacy request dispatcher.
 *
 * @since 4.2.0
 *
 * @param array $endpoint Route handler definition.
 * @return array Adapted definition.
 */
function gp_rest_legacy_endpoint( $endpoint ) {
	foreach ( $endpoint['args'] ?? array() as $name => $schema ) {
		if ( ! isset( $schema['type'] ) ) {
			continue;
		}

		$validate = $schema['validate_callback'] ?? 'rest_validate_request_arg';
		$sanitize = $schema['sanitize_callback'] ?? 'rest_sanitize_request_arg';

		$endpoint['args'][ $name ]['validate_callback'] = static function ( $value, $request, $key ) use ( $schema, $validate ) {
			if ( is_wp_error( gp_rest_legacy_schema_value( $value, $schema ) ) ) {
				return false;
			}

			return 'rest_validate_request_arg' === $validate ? true : call_user_func( $validate, $value, $request, $key );
		};

		if ( 'rest_sanitize_request_arg' === $sanitize ) {
			$endpoint['args'][ $name ]['sanitize_callback'] = static function ( $value ) use ( $schema ) {
				$sanitized = gp_rest_legacy_schema_value( $value, $schema );

				// WordPress 4.6 sanitizes even rejected and shadowed arguments.
				return is_wp_error( $sanitized ) ? $value : $sanitized;
			};
		}
	}

	$permission_callback             = $endpoint['permission_callback'];
	$endpoint['permission_callback'] = static function ( $request ) use ( $permission_callback ) {
		$content_type = $request->get_content_type();
		$body         = $request->get_body();

		if ( '' !== $body && 'application/json' === ( $content_type['value'] ?? '' ) ) {
			json_decode( $body );
			if ( JSON_ERROR_NONE !== json_last_error() ) {
				return gp_rest_error( 'rest_invalid_json', __( 'Invalid JSON body passed.', 'glotpress' ) );
			}
		}

		// WordPress 4.6 skips null in get_param() and its validation loop.
		$args = $request->get_attributes()['args'] ?? array();
		foreach ( $request->get_params() as $key => $value ) {
			if ( null === $value && isset( $args[ $key ]['type'] ) && is_wp_error( gp_rest_legacy_schema_value( $value, $args[ $key ] ) ) ) {
				return gp_rest_error(
					'rest_invalid_param',
					__( 'Invalid parameter.', 'glotpress' ),
					array( 'params' => array( $key => __( 'This parameter does not accept null.', 'glotpress' ) ) )
				);
			}
		}

		return call_user_func( $permission_callback, $request );
	};

	return $endpoint;
}

/**
 * Validates and normalizes a value using the schema keywords used by GlotPress.
 *
 * @since 4.2.0
 *
 * @param mixed $value  Request value.
 * @param array $schema Argument schema.
 * @return mixed Normalized value or WP_Error.
 */
function gp_rest_legacy_schema_value( $value, $schema ) {
	foreach ( (array) $schema['type'] as $type ) {
		$normalized = gp_rest_legacy_schema_type( $value, $type, $schema );
		if ( ! is_wp_error( $normalized ) && ( ! isset( $schema['enum'] ) || in_array( $normalized, $schema['enum'], true ) ) ) {
			return $normalized;
		}
	}

	return gp_rest_error( 'rest_invalid_param' );
}

/**
 * Normalizes one supported schema type.
 *
 * @since 4.2.0
 *
 * @param mixed  $value  Request value.
 * @param string $type   Schema type.
 * @param array  $schema Argument schema.
 * @return mixed Normalized value or WP_Error.
 */
function gp_rest_legacy_schema_type( $value, $type, $schema ) {
	switch ( $type ) {
		case 'null':
			if ( null === $value ) {
				return null;
			}
			break;
		case 'string':
			if ( is_string( $value ) ) {
				return $value;
			}
			break;
		case 'boolean':
			$boolean = is_string( $value ) ? strtolower( $value ) : $value;
			if ( in_array( $boolean, array( true, false, 0, 1, '0', '1', 'true', 'false' ), true ) ) {
				return ! in_array( $boolean, array( false, 0, '0', 'false' ), true );
			}
			break;
		case 'integer':
			if (
				is_numeric( $value ) &&
				( is_int( $value ) || (float) (int) $value === (float) $value ) &&
				( ! isset( $schema['minimum'] ) || $value >= $schema['minimum'] ) &&
				( ! isset( $schema['maximum'] ) || $value <= $schema['maximum'] )
			) {
				return (int) $value;
			}
			break;
		case 'array':
			if ( is_scalar( $value ) ) {
				$value = preg_split( '/[\s,]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY );
			}
			if (
				is_array( $value ) && array_values( $value ) === $value &&
				count( $value ) >= ( $schema['minItems'] ?? 0 ) &&
				count( $value ) <= ( $schema['maxItems'] ?? PHP_INT_MAX )
			) {
				// An array without `items` accepts any items, like core's validator.
				foreach ( isset( $schema['items']['type'] ) ? $value : array() as $key => $item ) {
					$value[ $key ] = gp_rest_legacy_schema_value( $item, $schema['items'] );
					if ( is_wp_error( $value[ $key ] ) ) {
						return $value[ $key ];
					}
				}
				return $value;
			}
			break;
		case 'object':
			if ( '' === $value || is_array( $value ) || $value instanceof stdClass ) {
				$value = '' === $value ? array() : (array) $value;
				if ( false === ( $schema['additionalProperties'] ?? true ) && array_diff_key( $value, $schema['properties'] ?? array() ) ) {
					break;
				}
				foreach ( $schema['properties'] ?? array() as $key => $property ) {
					if ( ! array_key_exists( $key, $value ) ) {
						if ( ! empty( $property['required'] ) ) {
							return gp_rest_error( 'rest_invalid_param' );
						}
						continue;
					}

					$value[ $key ] = gp_rest_legacy_schema_value( $value[ $key ], $property );
					if ( is_wp_error( $value[ $key ] ) ) {
						return $value[ $key ];
					}
				}
				return $value;
			}
			break;
	}

	return gp_rest_error( 'rest_invalid_param' );
}
