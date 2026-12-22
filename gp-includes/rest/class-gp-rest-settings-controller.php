<?php
/**
 * GlotPress REST API settings controller.
 *
 * @package GlotPress
 * @subpackage REST
 * @since 4.2.0
 */

/**
 * Handles the personal settings endpoints.
 *
 * The three settings the translation editor reads — items per page, the default sort and the
 * timezone — are per-user options that the legacy settings page stores. The endpoints are
 * about the current user, so the only gate is authentication itself, like the page.
 *
 * `date_format` and 24-hour time, which the settings page also offers, stay UI-only for v1.
 *
 * @since 4.2.0
 */
class GP_REST_Settings_Controller extends GP_REST_Controller {

	/**
	 * The base path of the resource.
	 *
	 * @since 4.2.0
	 * @var string
	 */
	protected $rest_base = 'settings';

	/**
	 * The per page value stored when the user never chose one.
	 *
	 * The legacy page treats a missing or zero value as this default.
	 *
	 * @since 4.2.0
	 * @var int
	 */
	const DEFAULT_PER_PAGE = 15;

	/**
	 * The default sort the legacy page falls back to.
	 *
	 * @since 4.2.0
	 * @var array
	 */
	const DEFAULT_SORT = array(
		'by'  => 'priority',
		'how' => 'desc',
	);

	/**
	 * Registers the routes.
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
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'check_authentication' ),
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( $this, 'check_authentication' ),
					'args'                => $this->get_update_params(),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
	}

	/**
	 * Retrieves the arguments of the update endpoint.
	 *
	 * @since 4.2.0
	 *
	 * @return array The arguments.
	 */
	public function get_update_params() {
		return array(
			'per_page'     => array(
				'description'       => __( 'Number of items per page in the translation editor.', 'glotpress' ),
				'type'              => 'integer',
				'minimum'           => 1,
				'maximum'           => 500,
				'sanitize_callback' => 'rest_sanitize_request_arg',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'default_sort' => array(
				'description'          => __( 'How the translation editor sorts strings by default. Both keys are optional; an omitted key keeps its current value.', 'glotpress' ),
				'type'                 => 'object',
				'additionalProperties' => false,
				'properties'           => array(
					'by'  => array(
						'description' => __( 'Field to sort by.', 'glotpress' ),
						'type'        => 'string',
						'enum'        => array_keys( gp_get_sort_by_fields() ),
					),
					'how' => array(
						'description' => __( 'Sort direction.', 'glotpress' ),
						'type'        => 'string',
						'enum'        => array( 'asc', 'desc' ),
					),
				),
				'sanitize_callback'    => 'rest_sanitize_request_arg',
				'validate_callback'    => 'rest_validate_request_arg',
			),
			'timezone'     => array(
				'description'       => __( 'Timezone the user sees dates in. An empty string, or the site timezone, follows the site.', 'glotpress' ),
				'type'              => 'string',
				'validate_callback' => array( $this, 'validate_timezone' ),
			),
		);
	}

	/**
	 * Returns the settings of the current user.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response The response.
	 */
	public function get_item( $request ) {
		return rest_ensure_response(
			$this->prepare_item_for_response( $this->get_settings( get_current_user_id() ), $request )
		);
	}

	/**
	 * Updates the settings of the current user.
	 *
	 * Only the sent keys change. A timezone that is empty or matches the site is not stored,
	 * so the user keeps following the site, exactly as the legacy page does.
	 *
	 * @since 4.2.0
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error The response or a storage error.
	 */
	public function update_item( $request ) {
		$user_id  = get_current_user_id();
		$expected = array();

		if ( null !== $request->get_param( 'per_page' ) ) {
			$expected['gp_per_page'] = (int) $request->get_param( 'per_page' );
			update_user_option( $user_id, 'gp_per_page', $expected['gp_per_page'] );
		}

		$default_sort = $request->get_param( 'default_sort' );
		if ( null !== $default_sort ) {
			$current = get_user_option( 'gp_default_sort', $user_id );

			if ( ! is_array( $current ) ) {
				$current = self::DEFAULT_SORT;
			}

			$expected['gp_default_sort'] = wp_parse_args( is_array( $default_sort ) ? $default_sort : array(), $current );
			update_user_option( $user_id, 'gp_default_sort', $expected['gp_default_sort'] );
		}

		if ( null !== $request->get_param( 'timezone' ) ) {
			$timezone = gp_sanitize_timezone( (string) $request->get_param( 'timezone' ) );

			if ( '' === $timezone || gp_get_site_timezone_choice() === $timezone ) {
				// An unprefixed user option would surface again after deleting the site option.
				if ( metadata_exists( 'user', $user_id, 'gp_timezone' ) ) {
					update_user_option( $user_id, 'gp_timezone', '' );
					$expected['gp_timezone'] = '';
				} else {
					delete_user_option( $user_id, 'gp_timezone' );
					$expected['gp_timezone'] = false;
				}
			} else {
				update_user_option( $user_id, 'gp_timezone', $timezone );
				$expected['gp_timezone'] = $timezone;
			}
		}

		foreach ( $expected as $option => $value ) {
			$stored = get_user_option( $option, $user_id );
			if ( 'gp_per_page' === $option && false !== $stored ) {
				$stored = (int) $stored;
			}
			if ( $stored !== $value ) {
				return gp_rest_error( 'glotpress_settings_storage_failed', __( 'Could not save the settings.', 'glotpress' ) );
			}
		}

		return rest_ensure_response(
			$this->prepare_item_for_response( $this->get_settings( $user_id ), $request )
		);
	}

	/**
	 * Validates the timezone argument: a value must survive sanitisation unchanged, or be the
	 * empty string that means "follow the site".
	 *
	 * @since 4.2.0
	 *
	 * @param string $value The value.
	 * @return bool Whether the value is a timezone the site understands.
	 */
	public function validate_timezone( $value ) {
		return '' === $value || gp_sanitize_timezone( (string) $value ) === $value;
	}

	/**
	 * Computes the settings of a user.
	 *
	 * @since 4.2.0
	 *
	 * @param int $user_id The user ID.
	 * @return array The settings.
	 */
	protected function get_settings( $user_id ) {
		$per_page = (int) get_user_option( 'gp_per_page', $user_id );
		if ( 0 === $per_page ) {
			$per_page = self::DEFAULT_PER_PAGE;
		}

		$sort = get_user_option( 'gp_default_sort', $user_id );
		if ( ! is_array( $sort ) ) {
			$sort = array();
		}

		return array(
			'per_page'     => $per_page,
			'default_sort' => array(
				'by'  => (string) gp_array_get( $sort, 'by', self::DEFAULT_SORT['by'] ),
				'how' => (string) gp_array_get( $sort, 'how', self::DEFAULT_SORT['how'] ),
			),
			'timezone'     => gp_get_user_timezone_choice(),
		);
	}

	/**
	 * Prepares the settings for the response.
	 *
	 * @since 4.2.0
	 *
	 * @param array           $settings The settings.
	 * @param WP_REST_Request $request  The request.
	 * @return WP_REST_Response The response.
	 */
	public function prepare_item_for_response( $settings, $request ) {
		$settings = $this->add_additional_fields_to_object( $settings, $request, 'glotpress_settings' );

		$response = rest_ensure_response( $settings );

		$response->add_link(
			'self',
			rest_url( trailingslashit( $this->namespace ) . $this->rest_base )
		);

		return $response;
	}

	/**
	 * Retrieves the settings schema.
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
			'title'      => 'glotpress_settings',
			'type'       => 'object',
			'properties' => array(
				'per_page'     => array(
					'description' => __( 'Number of items per page in the translation editor.', 'glotpress' ),
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'default_sort' => array(
					'description' => __( 'How the translation editor sorts strings by default.', 'glotpress' ),
					'type'        => 'object',
					'context'     => array( 'view' ),
					'readonly'    => true,
					'properties'  => array(
						'by'  => array(
							'description' => __( 'Field to sort by.', 'glotpress' ),
							'type'        => 'string',
						),
						'how' => array(
							'description' => __( 'Sort direction.', 'glotpress' ),
							'type'        => 'string',
						),
					),
				),
				'timezone'     => array(
					'description' => __( 'Timezone the user sees dates in, as WordPress names zones, like "Europe/Berlin", or an offset like "UTC+5.5".', 'glotpress' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
			),
		);

		return $this->add_additional_fields_schema( $this->schema );
	}
}
