<?php
/**
 * Feature tests for the editor settings endpoints.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

/**
 * @group rest-feature
 */
class GP_Test_REST_Feature_Settings extends GP_UnitTestCase_REST_Feature {

	public function test_get_returns_the_defaults_of_a_user_who_never_chose() {
		$response = $this->request( 'GET /settings', array( 'as' => $this->factory->user->create() ) );

		$this->assertOutcome( 'GET /settings', 200, '', $response );
		$this->assertSame( 15, $response['body']['per_page'] );
		$this->assertSame( array( 'by' => 'priority', 'how' => 'desc' ), $response['body']['default_sort'] );
		$this->assertSame( gp_get_site_timezone_choice(), $response['body']['timezone'] );
		$this->assertArrayHasKey( 'self', $response['body']['_links'] );
	}

	public function test_get_returns_the_stored_settings_of_the_caller_only() {
		$user  = $this->factory->user->create();
		$other = $this->factory->user->create();
		update_user_option( $user, 'gp_per_page', 40 );
		update_user_option( $other, 'gp_per_page', 90 );

		$response = $this->request( 'GET /settings', array( 'as' => $user ) );

		$this->assertOutcome( 'GET /settings', 200, '', $response );
		$this->assertSame( 40, $response['body']['per_page'] );
	}

	public function test_get_requires_a_login() {
		$response = $this->request( 'GET /settings' );

		$this->assertOutcome( 'GET /settings', 401, 'rest_not_logged_in', $response );
	}

	public function test_patch_saves_every_setting() {
		$user = $this->factory->user->create();

		$response = $this->patch(
			$user,
			array(
				'per_page'     => 30,
				'default_sort' => array(
					'by'  => 'translation',
					'how' => 'asc',
				),
				'timezone'     => 'Europe/Berlin',
			)
		);

		$this->assertOutcome( 'PATCH /settings', 200, '', $response );
		$this->assertSame( 30, $response['body']['per_page'] );
		$this->assertSame( array( 'by' => 'translation', 'how' => 'asc' ), $response['body']['default_sort'] );
		$this->assertSame( 'Europe/Berlin', $response['body']['timezone'] );
		$this->assertSame( 30, (int) get_user_option( 'gp_per_page', $user ) );
		$this->assertSame( 'Europe/Berlin', get_user_option( 'gp_timezone', $user ) );
	}

	public function test_patch_changes_only_the_sent_keys() {
		$user = $this->factory->user->create();
		$this->patch(
			$user,
			array(
				'per_page'     => 30,
				'default_sort' => array(
					'by'  => 'original',
					'how' => 'asc',
				),
				'timezone'     => 'UTC+5.5',
			)
		);

		$response = $this->patch( $user, array( 'default_sort' => array( 'how' => 'desc' ) ) );

		$this->assertOutcome( 'PATCH /settings', 200, '', $response );
		$this->assertSame( 30, $response['body']['per_page'] );
		$this->assertSame( array( 'by' => 'original', 'how' => 'desc' ), $response['body']['default_sort'] );
		$this->assertSame( 'UTC+5.5', $response['body']['timezone'] );
	}

	public function test_patch_with_an_empty_body_changes_nothing() {
		$response = $this->patch( $this->factory->user->create(), array() );

		$this->assertOutcome( 'PATCH /settings', 200, '', $response );
		$this->assertSame( 15, $response['body']['per_page'] );
	}

	/**
	 * @dataProvider data_accepted_values
	 *
	 * @param array $body The request body.
	 */
	public function test_patch_accepts_each_documented_value( $body ) {
		$response = $this->patch( $this->factory->user->create(), $body );

		$this->assertOutcome( 'PATCH /settings', 200, '', $response );
		foreach ( $body as $key => $value ) {
			if ( is_array( $value ) ) {
				$this->assertSame( $value, array_intersect_key( $response['body'][ $key ], $value ) );
			} else {
				$this->assertSame( $value, $response['body'][ $key ] );
			}
		}
	}

	public function data_accepted_values() {
		$cases = array(
			'lowest per_page'  => array( array( 'per_page' => 1 ) ),
			'highest per_page' => array( array( 'per_page' => 500 ) ),
			'ascending'        => array( array( 'default_sort' => array( 'how' => 'asc' ) ) ),
			'descending'       => array( array( 'default_sort' => array( 'how' => 'desc' ) ) ),
		);

		foreach ( array( 'original_date_added', 'translation_date_added', 'translation_date_modified', 'original', 'translation', 'priority', 'references', 'length', 'random' ) as $by ) {
			$cases[ "sort by {$by}" ] = array( array( 'default_sort' => array( 'by' => $by ) ) );
		}

		return $cases;
	}

	/**
	 * @dataProvider data_following_the_site
	 *
	 * @param bool $use_site_choice Whether to send the site timezone rather than an empty string.
	 */
	public function test_patch_can_return_to_the_site_timezone( $use_site_choice ) {
		$user = $this->factory->user->create();
		$this->patch( $user, array( 'timezone' => 'Europe/Berlin' ) );

		$response = $this->patch( $user, array( 'timezone' => $use_site_choice ? gp_get_site_timezone_choice() : '' ) );

		$this->assertOutcome( 'PATCH /settings', 200, '', $response );
		$this->assertSame( gp_get_site_timezone_choice(), $response['body']['timezone'] );
	}

	public function data_following_the_site() {
		return array(
			'empty string'  => array( false ),
			'site timezone' => array( true ),
		);
	}

	/**
	 * @dataProvider data_refused_values
	 *
	 * @param array $body The request body.
	 */
	public function test_patch_refuses_a_value_that_is_not_allowed( $body ) {
		$user = $this->factory->user->create();

		$response = $this->patch( $user, $body );

		$this->assertOutcome( 'PATCH /settings', 400, 'rest_invalid_param', $response );
		$this->assertFalse( get_user_option( 'gp_per_page', $user ) );
		$this->assertFalse( get_user_option( 'gp_default_sort', $user ) );
		$this->assertFalse( get_user_option( 'gp_timezone', $user ) );
	}

	public function data_refused_values() {
		return array(
			'per_page zero'                => array( array( 'per_page' => 0 ) ),
			'per_page negative'            => array( array( 'per_page' => -3 ) ),
			'per_page above 500'           => array( array( 'per_page' => 501 ) ),
			'per_page not a number'        => array( array( 'per_page' => 'many' ) ),
			'unknown sort field'           => array( array( 'default_sort' => array( 'by' => 'name' ) ) ),
			'unknown sort direction'       => array( array( 'default_sort' => array( 'how' => 'up' ) ) ),
			'unknown key in default_sort'  => array( array( 'default_sort' => array( 'direction' => 'asc' ) ) ),
			'default_sort not an object'   => array( array( 'default_sort' => 'priority' ) ),
			'unknown timezone'             => array( array( 'timezone' => 'Mars/Olympus' ) ),
			'one bad value among good one' => array(
				array(
					'per_page' => 20,
					'timezone' => 'Mars/Olympus',
				),
			),
		);
	}

	public function test_patch_requires_a_login() {
		$response = $this->request( 'PATCH /settings', array( 'json' => array( 'per_page' => 20 ) ) );

		$this->assertOutcome( 'PATCH /settings', 401, 'rest_not_logged_in', $response );
	}

	public function test_patch_reports_a_value_that_could_not_be_saved() {
		$user = $this->factory->user->create();
		$this->application_password( $user );

		$response = $this->with_failing_queries(
			'/^\s*(INSERT|UPDATE)\b.*usermeta.*gp_per_page/s',
			function () use ( $user ) {
				return $this->patch( $user, array( 'per_page' => 30 ) );
			}
		);

		$this->assertOutcome( 'PATCH /settings', 500, 'glotpress_settings_storage_failed', $response );
		wp_cache_flush();
		$this->assertFalse( get_user_option( 'gp_per_page', $user ) );
	}

	private function patch( $user, $body ) {
		return $this->request(
			'PATCH /settings',
			array(
				'as'   => $user,
				'json' => $body,
			)
		);
	}
}
