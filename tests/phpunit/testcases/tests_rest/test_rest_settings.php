<?php
/**
 * Tests for the REST API settings endpoints.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

/**
 * @covers GP_REST_Settings_Controller
 */
class GP_Test_REST_Settings_Controller extends GP_UnitTestCase_REST {

	/**
	 * Creates a user and makes them the current one.
	 *
	 * @return int The user ID.
	 */
	private function act_as_user() {
		$user_id = $this->factory->user->create();
		wp_set_current_user( $user_id );

		return $user_id;
	}

	/**
	 * The defaults match the ones the legacy settings page shows.
	 */
	public function test_get_item_returns_the_defaults() {
		$this->act_as_user();

		$response = $this->dispatch( 'GET', '/settings' );

		$this->assertStatus( 200, $response );

		$data = $response->get_data();

		$this->assertSame( 15, $data['per_page'] );
		$this->assertSame( array( 'by' => 'priority', 'how' => 'desc' ), $data['default_sort'] );
		$this->assertSame( gp_get_site_timezone_choice(), $data['timezone'] );
	}

	/**
	 * The stored settings are returned.
	 */
	public function test_get_item_returns_the_stored_settings() {
		$user_id = $this->act_as_user();

		update_user_option( $user_id, 'gp_per_page', 30 );
		update_user_option( $user_id, 'gp_default_sort', array( 'by' => 'translation', 'how' => 'asc' ) );
		update_user_option( $user_id, 'gp_timezone', 'Europe/Berlin' );

		$data = $this->dispatch( 'GET', '/settings' )->get_data();

		$this->assertSame( 30, $data['per_page'] );
		$this->assertSame( array( 'by' => 'translation', 'how' => 'asc' ), $data['default_sort'] );
		$this->assertSame( 'Europe/Berlin', $data['timezone'] );
	}

	/**
	 * The response links to itself.
	 */
	public function test_get_item_links() {
		$this->act_as_user();

		$links = $this->dispatch( 'GET', '/settings' )->get_links();

		$this->assertStringEndsWith( '/settings', $links['self'][0]['href'] );
	}

	/**
	 * A PATCH updates every setting and returns the result.
	 */
	public function test_patch_item_updates_every_setting() {
		$user_id = $this->act_as_user();

		$response = $this->dispatch(
			'PATCH',
			'/settings',
			array(
				'per_page'     => 42,
				'default_sort' => array(
					'by'  => 'length',
					'how' => 'asc',
				),
				'timezone'     => 'Europe/Berlin',
			)
		);

		$this->assertStatus( 200, $response );

		$data = $response->get_data();

		$this->assertSame( 42, $data['per_page'] );
		$this->assertSame( array( 'by' => 'length', 'how' => 'asc' ), $data['default_sort'] );
		$this->assertSame( 'Europe/Berlin', $data['timezone'] );

		$this->assertSame( '42', get_user_option( 'gp_per_page', $user_id ) );
		$this->assertSame( 'Europe/Berlin', get_user_option( 'gp_timezone', $user_id ) );
	}

	/**
	 * A PATCH changes only the sent keys.
	 */
	public function test_patch_item_is_partial() {
		$user_id = $this->act_as_user();

		update_user_option( $user_id, 'gp_per_page', 30 );
		update_user_option( $user_id, 'gp_timezone', 'Europe/Berlin' );

		$response = $this->dispatch( 'PATCH', '/settings', array( 'per_page' => 7 ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( 7, $response->get_data()['per_page'] );
		$this->assertSame( 'Europe/Berlin', $response->get_data()['timezone'] );
	}

	/**
	 * Failed writes return an error even when other fields were saved.
	 */
	public function test_patch_item_reports_a_failed_write() {
		$user_id = $this->act_as_user();
		update_user_option( $user_id, 'gp_timezone', 'Europe/Berlin' );

		$reject_timezone = static function ( $check, $object_id, $meta_key ) {
			return false !== strpos( $meta_key, 'gp_timezone' ) ? false : $check;
		};
		add_filter( 'update_user_metadata', $reject_timezone, 10, 3 );
		try {
			$response = $this->dispatch( 'PATCH', '/settings', array( 'per_page' => 20, 'timezone' => 'Europe/Paris' ) );
		} finally {
			remove_filter( 'update_user_metadata', $reject_timezone, 10 );
		}

		$this->assertStatus( 500, $response );
		$this->assertErrorCode( 'glotpress_settings_storage_failed', $response );
		$this->assertSame( '20', get_user_option( 'gp_per_page', $user_id ) );
		$this->assertSame( 'Europe/Berlin', get_user_option( 'gp_timezone', $user_id ) );
	}

	/**
	 * Saving values already stored is successful.
	 */
	public function test_patch_item_accepts_unchanged_values() {
		$user_id = $this->act_as_user();
		update_user_option( $user_id, 'gp_per_page', 20 );
		update_user_option( $user_id, 'gp_timezone', 'Europe/Berlin' );

		$response = $this->dispatch( 'PATCH', '/settings', array( 'per_page' => 20, 'timezone' => 'Europe/Berlin' ) );

		$this->assertStatus( 200, $response );
	}

	/**
	 * A PATCH of default_sort keeps the key that was not sent.
	 */
	public function test_patch_item_merges_default_sort_keys() {
		$user_id = $this->act_as_user();

		update_user_option( $user_id, 'gp_default_sort', array( 'by' => 'translation', 'how' => 'desc' ) );

		$data = $this->dispatch( 'PATCH', '/settings', array( 'default_sort' => array( 'by' => 'length' ) ) )->get_data();

		$this->assertSame( array( 'by' => 'length', 'how' => 'desc' ), $data['default_sort'] );
	}

	/**
	 * An empty timezone makes the user follow the site again.
	 */
	public function test_patch_item_empty_timezone_follows_the_site() {
		$user_id = $this->act_as_user();

		update_user_option( $user_id, 'gp_timezone', 'Europe/Berlin' );

		$response = $this->dispatch( 'PATCH', '/settings', array( 'timezone' => '' ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( gp_get_site_timezone_choice(), $response->get_data()['timezone'] );
		$this->assertFalse( get_user_option( 'gp_timezone', $user_id ) );
	}

	/**
	 * Following the site also works when an old network-wide preference exists.
	 */
	public function test_patch_item_follow_site_preserves_network_timezone() {
		$user_id = $this->act_as_user();
		update_user_option( $user_id, 'gp_timezone', 'Europe/Berlin', true );

		$response = $this->dispatch( 'PATCH', '/settings', array( 'timezone' => '' ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( gp_get_site_timezone_choice(), $response->get_data()['timezone'] );
		$this->assertSame( 'Europe/Berlin', get_user_meta( $user_id, 'gp_timezone', true ) );
	}

	/**
	 * The site timezone itself is not stored.
	 */
	public function test_patch_item_site_timezone_is_not_stored() {
		$user_id = $this->act_as_user();

		$response = $this->dispatch( 'PATCH', '/settings', array( 'timezone' => gp_get_site_timezone_choice() ) );

		$this->assertStatus( 200, $response );
		$this->assertFalse( get_user_option( 'gp_timezone', $user_id ) );
	}

	/**
	 * Sad path: an unknown sort field is rejected.
	 */
	public function test_patch_item_rejects_unknown_sort_by() {
		$this->act_as_user();

		$response = $this->dispatch( 'PATCH', '/settings', array( 'default_sort' => array( 'by' => 'banana' ) ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: an unknown sort direction is rejected.
	 */
	public function test_patch_item_rejects_unknown_sort_how() {
		$this->act_as_user();

		$response = $this->dispatch( 'PATCH', '/settings', array( 'default_sort' => array( 'how' => 'up' ) ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: a timezone WordPress does not know is rejected.
	 */
	public function test_patch_item_rejects_unknown_timezone() {
		$this->act_as_user();

		$response = $this->dispatch( 'PATCH', '/settings', array( 'timezone' => 'Mars/Phobos' ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: a non-positive per_page is rejected.
	 */
	public function test_patch_item_rejects_invalid_per_page() {
		$this->act_as_user();

		$response = $this->dispatch( 'PATCH', '/settings', array( 'per_page' => 0 ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: GET requires authentication.
	 */
	public function test_get_item_requires_authentication() {
		$response = $this->dispatch( 'GET', '/settings' );

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_not_logged_in', $response );
	}

	/**
	 * Sad path: PATCH requires authentication.
	 */
	public function test_patch_item_requires_authentication() {
		$response = $this->dispatch( 'PATCH', '/settings', array( 'per_page' => 20 ) );

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_not_logged_in', $response );
	}

	/**
	 * Sad path: only GET and PATCH are supported.
	 */
	public function test_unsupported_method_returns_rest_no_route() {
		$this->act_as_user();

		$response = $this->dispatch( 'POST', '/settings' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'rest_no_route', $response );
	}

	/**
	 * OPTIONS documents the schema and the update arguments.
	 */
	public function test_options_documents_the_schema() {
		$this->act_as_user();

		$data = $this->dispatch( 'OPTIONS', '/settings' )->get_data();

		$this->assertSame( GP_REST_NAMESPACE, $data['namespace'] );
		$this->assertSame( 'glotpress_settings', $data['schema']['title'] );

		foreach ( array( 'per_page', 'default_sort', 'timezone' ) as $property ) {
			$this->assertArrayHasKey( $property, $data['schema']['properties'] );
		}

		$patch = null;
		foreach ( $data['endpoints'] as $endpoint ) {
			if ( in_array( 'PATCH', $endpoint['methods'], true ) ) {
				$patch = $endpoint;
			}
		}

		$this->assertNotNull( $patch );
		$this->assertArrayHasKey( 'per_page', $patch['args'] );
		$this->assertArrayHasKey( 'default_sort', $patch['args'] );
		$this->assertArrayHasKey( 'timezone', $patch['args'] );
	}

	/**
	 * An unknown default_sort key is refused and nothing is stored.
	 */
	public function test_patch_item_rejects_an_unknown_default_sort_key() {
		$user_id = $this->act_as_user();

		$response = $this->dispatch( 'PATCH', '/settings', array( 'default_sort' => array( 'by' => 'original', 'order' => 'asc' ) ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
		$this->assertFalse( get_user_option( 'gp_default_sort', $user_id ) );
	}

	/**
	 * per_page takes at most 500, while a larger stored value is still returned.
	 */
	public function test_per_page_has_a_maximum_on_writes_only() {
		$user_id = $this->act_as_user();

		$this->assertStatus( 200, $this->dispatch( 'PATCH', '/settings', array( 'per_page' => 500 ) ) );

		$response = $this->dispatch( 'PATCH', '/settings', array( 'per_page' => 501 ) );
		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );

		update_user_option( $user_id, 'gp_per_page', 1000 );
		$this->assertSame( 1000, $this->dispatch( 'GET', '/settings' )->get_data()['per_page'] );
	}

	/**
	 * A field registered with register_rest_field() is served.
	 */
	public function test_get_item_serves_additional_fields() {
		global $wp_rest_additional_fields;

		$this->act_as_user();
		register_rest_field( 'glotpress_settings', 'extra', array( 'get_callback' => '__return_true' ) );

		$data = $this->dispatch( 'GET', '/settings' )->get_data();
		unset( $wp_rest_additional_fields['glotpress_settings'] );

		$this->assertTrue( $data['extra'] );
	}

	/**
	 * Data provider: every sort column.
	 *
	 * @return array[]
	 */
	public function sort_columns() {
		$data = array();
		foreach ( array( 'original_date_added', 'original', 'priority', 'translation', 'length', 'translation_date_added', 'translation_date_modified', 'references', 'random' ) as $column ) {
			$data[ $column ] = array( $column );
		}

		return $data;
	}

	/**
	 * Each sort column is saved and returned.
	 *
	 * @dataProvider sort_columns
	 *
	 * @param string $column The column.
	 */
	public function test_patch_item_saves_each_sort_column( $column ) {
		$user_id = $this->act_as_user();

		$response = $this->dispatch( 'PATCH', '/settings', array( 'default_sort' => array( 'by' => $column ) ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( $column, $response->get_data()['default_sort']['by'] );
		$this->assertSame( $column, get_user_option( 'gp_default_sort', $user_id )['by'] );
	}

	/**
	 * A UTC offset is accepted as a timezone.
	 */
	public function test_patch_item_accepts_a_utc_offset() {
		$user_id = $this->act_as_user();

		$response = $this->dispatch( 'PATCH', '/settings', array( 'timezone' => 'UTC+5.5' ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( 'UTC+5.5', $response->get_data()['timezone'] );
		$this->assertSame( 'UTC+5.5', get_user_option( 'gp_timezone', $user_id ) );
	}

	/**
	 * One string per page is the lowest accepted value.
	 */
	public function test_patch_item_accepts_the_lowest_per_page() {
		$user_id = $this->act_as_user();

		$response = $this->dispatch( 'PATCH', '/settings', array( 'per_page' => 1 ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( 1, $response->get_data()['per_page'] );
		$this->assertSame( '1', get_user_option( 'gp_per_page', $user_id ) );
	}
}
