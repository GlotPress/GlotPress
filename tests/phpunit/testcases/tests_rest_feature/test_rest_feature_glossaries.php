<?php
/**
 * Feature tests for the glossary endpoints.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

/**
 * @group rest-feature
 */
class GP_Test_REST_Feature_Glossaries extends GP_UnitTestCase_REST_Feature {

	public function test_anyone_lists_the_glossaries_ordered_by_id() {
		list( , $first )  = $this->glossary();
		list( , $second ) = $this->glossary( 'fr' );

		$response = $this->request( 'GET /glossaries' );

		$this->assertOutcome( 'GET /glossaries', 200, '', $response );
		$this->assertSame( array( (int) $first->id, (int) $second->id ), array_column( $response['body'], 'id' ) );
		$this->assertSame( 2, $response['headers']['X-WP-Total'] );
		$this->assertArrayHasKey( 'self', $response['body'][0]['_links'] );
		$this->assertArrayHasKey( 'up', $response['body'][0]['_links'] );
	}

	/**
	 * @dataProvider data_filters
	 *
	 * @param array  $query    The query; `%set%` is the ID of the German project set.
	 * @param string $expected Which glossaries match: `de`, `fr` or `locale`.
	 */
	public function test_each_filter_narrows_the_list( $query, $expected ) {
		list( $set, $de ) = $this->glossary();
		list( , $fr )     = $this->glossary( 'fr' );
		$locale           = $this->locale_glossary( 'es' );
		$ids              = array(
			'de'     => (int) $de->id,
			'fr'     => (int) $fr->id,
			'locale' => (int) $locale->id,
		);
		foreach ( $query as $key => $value ) {
			$query[ $key ] = str_replace( '%set%', $set->id, $value );
		}

		$response = $this->request( 'GET /glossaries', array( 'query' => $query ) );

		$this->assertOutcome( 'GET /glossaries', 200, '', $response );
		$this->assertSame(
			array_map(
				function ( $name ) use ( $ids ) {
					return $ids[ $name ];
				},
				explode( ',', $expected )
			),
			array_column( $response['body'], 'id' )
		);
	}

	public function data_filters() {
		return array(
			'translation set' => array( array( 'translation_set_id' => '%set%' ), 'de' ),
			'locale'          => array( array( 'locale' => 'fr' ), 'fr' ),
			'project scope'   => array( array( 'scope' => 'project' ), 'de,fr' ),
			'locale scope'    => array( array( 'scope' => 'locale' ), 'locale' ),
			'effective false' => array( array( 'effective' => 'false' ), 'de,fr,locale' ),
		);
	}

	public function test_the_list_is_paginated() {
		$this->glossary();
		list( , $second ) = $this->glossary( 'fr' );

		$response = $this->request(
			'GET /glossaries',
			array(
				'query' => array(
					'per_page' => '1',
					'page'     => '2',
				),
			)
		);

		$this->assertOutcome( 'GET /glossaries', 200, '', $response );
		$this->assertSame( array( (int) $second->id ), array_column( $response['body'], 'id' ) );
		$this->assertSame( 2, $response['headers']['X-WP-TotalPages'] );
		$this->assertStringContainsString( 'rel="prev"', $response['headers']['Link'] );
	}

	public function test_the_effective_glossary_is_the_sets_own() {
		list( $set, $glossary ) = $this->glossary();

		$response = $this->effective( $set->id );

		$this->assertOutcome( 'GET /glossaries', 200, '', $response );
		$this->assertSame( array( (int) $glossary->id ), array_column( $response['body'], 'id' ) );
		$this->assertSame( 1, $response['headers']['X-WP-Total'] );
	}

	public function test_the_effective_glossary_falls_back_to_the_parent_project() {
		list( $set, $glossary ) = $this->glossary();
		$child                  = $this->factory->translation_set->create_with_project(
			array( 'locale' => 'de' ),
			array( 'parent_project_id' => $set->project_id )
		);

		$response = $this->effective(
			$child->id,
			array(
				'scope'  => 'project',
				'locale' => 'de',
			)
		);

		$this->assertOutcome( 'GET /glossaries', 200, '', $response );
		$this->assertSame( array( (int) $glossary->id ), array_column( $response['body'], 'id' ) );
	}

	/**
	 * @dataProvider data_effective_empty
	 *
	 * @param array $query Additional arguments.
	 * @param int   $total Expected total.
	 */
	public function test_the_effective_glossary_is_filtered_and_paginated( $query, $total ) {
		list( $set ) = $this->glossary();

		$response = $this->effective( $set->id, $query );

		$this->assertOutcome( 'GET /glossaries', 200, '', $response );
		$this->assertSame( array(), $response['body'] );
		$this->assertSame( $total, $response['headers']['X-WP-Total'] );
	}

	public function data_effective_empty() {
		return array(
			'another locale' => array( array( 'locale' => 'fr' ), 0 ),
			'another scope'  => array( array( 'scope' => 'locale' ), 0 ),
			'second page'    => array( array( 'page' => '2' ), 1 ),
		);
	}

	public function test_a_set_without_any_glossary_has_no_effective_one() {
		$set = $this->set();

		$response = $this->effective( $set->id );

		$this->assertOutcome( 'GET /glossaries', 200, '', $response );
		$this->assertSame( array(), $response['body'] );
	}

	public function test_listing_an_unknown_locale_is_refused() {
		$response = $this->request( 'GET /glossaries', array( 'query' => array( 'locale' => 'zz-nope' ) ) );

		$this->assertOutcome( 'GET /glossaries', 400, 'glotpress_invalid_locale', $response );
	}

	public function test_listing_refuses_page_with_offset() {
		$response = $this->request(
			'GET /glossaries',
			array(
				'query' => array(
					'page'   => '1',
					'offset' => '1',
				),
			)
		);

		$this->assertOutcome( 'GET /glossaries', 400, 'glotpress_invalid_pagination', $response );
	}

	/**
	 * @dataProvider data_invalid_queries
	 *
	 * @param array $query The query.
	 */
	public function test_listing_refuses_an_invalid_argument( $query ) {
		$response = $this->request( 'GET /glossaries', array( 'query' => $query ) );

		$this->assertOutcome( 'GET /glossaries', 400, 'rest_invalid_param', $response );
	}

	public function data_invalid_queries() {
		return array(
			'effective without a set' => array( array( 'effective' => 'true' ) ),
			'unknown scope'           => array( array( 'scope' => 'global' ) ),
			'per_page too high'       => array( array( 'per_page' => '101' ) ),
			'set zero'                => array( array( 'translation_set_id' => '0' ) ),
			'set not a number'        => array( array( 'translation_set_id' => 'x' ) ),
			'effective not a boolean' => array( array( 'effective' => 'maybe' ) ),
		);
	}

	public function test_listing_a_missing_set_is_not_found() {
		foreach ( array( 'false', 'true' ) as $effective ) {
			$response = $this->request(
				'GET /glossaries',
				array(
					'query' => array(
						'translation_set_id' => '999999',
						'effective'          => $effective,
					),
				)
			);

			$this->assertOutcome( 'GET /glossaries', 404, 'glotpress_translation_set_not_found', $response );
		}
	}

	public function test_anyone_reads_one_glossary() {
		list( $set, $glossary ) = $this->glossary();

		$response = $this->request( "GET /glossaries/{$glossary->id}" );

		$this->assertOutcome( 'GET /glossaries/{id}', 200, '', $response );
		$this->assertSame( (int) $set->id, $response['body']['translation_set_id'] );
		$this->assertSame( 'Terms', $response['body']['description'] );
		$this->assertStringEndsWith( "/translation-sets/{$set->id}", $response['body']['_links']['up'][0]['href'] );
		$this->assertArrayHasKey( 'collection', $response['body']['_links'] );
	}

	public function test_reading_a_missing_glossary_is_not_found() {
		$response = $this->request( 'GET /glossaries/999999' );

		$this->assertOutcome( 'GET /glossaries/{id}', 404, 'glotpress_glossary_not_found', $response );
	}

	public function test_a_non_numeric_glossary_id_matches_no_route() {
		$response = $this->request( 'GET /glossaries/abc' );

		$this->assertOutcome( 'GET /glossaries/{id}', 404, 'rest_no_route', $response );
	}

	/**
	 * @dataProvider data_set_creators
	 *
	 * @param string $caller `admin` or `validator`.
	 */
	public function test_an_approver_creates_a_glossary_for_a_set( $caller ) {
		$set  = $this->set();
		$user = 'admin' === $caller ? $this->factory->user->create_admin() : $this->validator_of( $set );

		$response = $this->create(
			$user,
			array(
				'translation_set_id' => (int) $set->id,
				'description'        => 'German terms',
			)
		);

		$this->assertOutcome( 'POST /glossaries', 201, '', $response );
		$this->assertSame( 'German terms', $response['body']['description'] );
		$this->assertStringEndsWith( '/glossaries/' . $response['body']['id'], $response['headers']['Location'] );
		$this->assertSame( (int) $set->id, (int) GP::$glossary->get( $response['body']['id'] )->translation_set_id );
	}

	public function data_set_creators() {
		return array(
			'admin'     => array( 'admin' ),
			'validator' => array( 'validator' ),
		);
	}

	/**
	 * @dataProvider data_locale_creators
	 *
	 * @param string $caller `admin` or `validator`.
	 */
	public function test_creating_a_locale_glossary_creates_its_set( $caller ) {
		$user = 'admin' === $caller
			? $this->factory->user->create_admin()
			: $this->user_with_permission( 'approve', 'project|locale|set-slug', '0|de|default' );

		$response = $this->create(
			$user,
			array(
				'locale' => 'de',
				'scope'  => 'locale',
			)
		);

		$this->assertOutcome( 'POST /glossaries', 201, '', $response );
		$this->assertSame( '', $response['body']['description'] );
		$set = GP::$translation_set->get( $response['body']['translation_set_id'] );
		$this->assertSame( 0, (int) $set->project_id );
		$this->assertSame( 'default', $set->slug );
		$this->assertSame( GP_Locales::by_slug( 'de' )->english_name, $set->name );
	}

	public function data_locale_creators() {
		return array(
			'admin'     => array( 'admin' ),
			'validator' => array( 'validator' ),
		);
	}

	public function test_creating_a_glossary_for_an_unknown_locale_is_refused() {
		$response = $this->create(
			$this->factory->user->create_admin(),
			array(
				'locale' => 'zz-nope',
				'scope'  => 'locale',
			)
		);

		$this->assertOutcome( 'POST /glossaries', 400, 'glotpress_invalid_locale', $response );
		$this->assertSame( 0, $this->count_glossaries() );
	}

	/**
	 * @dataProvider data_invalid_bodies
	 *
	 * @param array $body The body; a `translation_set_id` of `set` is replaced by a real set ID.
	 */
	public function test_creating_refuses_an_invalid_combination( $body ) {
		$set = $this->set();
		if ( isset( $body['translation_set_id'] ) && 'set' === $body['translation_set_id'] ) {
			$body['translation_set_id'] = (int) $set->id;
		}

		$response = $this->create( $this->factory->user->create_admin(), $body );

		$this->assertOutcome( 'POST /glossaries', 400, 'rest_invalid_param', $response );
		$this->assertSame( 0, $this->count_glossaries() );
	}

	public function data_invalid_bodies() {
		return array(
			'neither mode'         => array( array( 'description' => 'x' ) ),
			'both modes'           => array(
				array(
					'translation_set_id' => 'set',
					'locale'             => 'de',
					'scope'              => 'locale',
				),
			),
			'scope without locale' => array(
				array(
					'translation_set_id' => 'set',
					'scope'              => 'locale',
				),
			),
			'locale without scope' => array( array( 'locale' => 'de' ) ),
			'project scope'        => array(
				array(
					'locale' => 'de',
					'scope'  => 'project',
				),
			),
			'set zero'             => array( array( 'translation_set_id' => 0 ) ),
		);
	}

	public function test_creating_requires_a_login() {
		$set = $this->set();

		$response = $this->request( 'POST /glossaries', array( 'json' => array( 'translation_set_id' => (int) $set->id ) ) );

		$this->assertOutcome( 'POST /glossaries', 401, 'rest_forbidden', $response );
		$this->assertSame( 0, $this->count_glossaries() );
	}

	public function test_creating_for_a_set_needs_the_approve_right() {
		$set    = $this->set();
		$other  = $this->set( 'fr' );
		$users  = array(
			$this->factory->user->create(),
			$this->user_with_permission( 'write', 'project', $set->project_id ),
			$this->validator_of( $other ),
		);

		foreach ( $users as $user ) {
			$response = $this->create( $user, array( 'translation_set_id' => (int) $set->id ) );

			$this->assertOutcome( 'POST /glossaries', 403, 'glotpress_forbidden', $response );
		}
		$this->assertSame( 0, $this->count_glossaries() );
	}

	public function test_creating_a_locale_glossary_needs_the_locale_validator_right() {
		$set   = $this->set();
		$users = array(
			$this->factory->user->create(),
			$this->validator_of( $set ),
			$this->user_with_permission( 'approve', 'project|locale|set-slug', '0|fr|default' ),
		);

		foreach ( $users as $user ) {
			$response = $this->create(
				$user,
				array(
					'locale' => 'de',
					'scope'  => 'locale',
				)
			);

			$this->assertOutcome( 'POST /glossaries', 403, 'glotpress_cannot_create_locale_glossary', $response );
		}
		$this->assertSame( 0, $this->count_glossaries() );
	}

	public function test_creating_for_a_missing_set_is_not_found() {
		$response = $this->create( $this->factory->user->create_admin(), array( 'translation_set_id' => 999999 ) );

		$this->assertOutcome( 'POST /glossaries', 404, 'glotpress_translation_set_not_found', $response );
	}

	public function test_a_second_glossary_for_a_set_conflicts() {
		list( $set ) = $this->glossary();

		$response = $this->create( $this->factory->user->create_admin(), array( 'translation_set_id' => (int) $set->id ) );

		$this->assertOutcome( 'POST /glossaries', 409, 'glotpress_duplicate_glossary', $response );
		$this->assertSame( 1, $this->count_glossaries() );
	}

	public function test_a_second_locale_glossary_conflicts() {
		$this->locale_glossary( 'de' );

		$response = $this->create(
			$this->factory->user->create_admin(),
			array(
				'locale' => 'de',
				'scope'  => 'locale',
			)
		);

		$this->assertOutcome( 'POST /glossaries', 409, 'glotpress_duplicate_glossary', $response );
		$this->assertSame( 1, $this->count_glossaries() );
	}

	/**
	 * @dataProvider data_failing_creations
	 *
	 * @param string $table The table whose inserts fail.
	 * @param bool   $locale Whether to create a locale glossary.
	 */
	public function test_creating_reports_a_storage_failure( $table, $locale ) {
		$set   = $this->set();
		$admin = $this->factory->user->create_admin();
		$this->application_password( $admin );
		$body  = $locale
			? array(
				'locale' => 'fr',
				'scope'  => 'locale',
			)
			: array( 'translation_set_id' => (int) $set->id );

		$response = $this->with_failing_queries(
			"/^\\s*INSERT INTO\\s+`?\\w*{$table}\\b/",
			function () use ( $admin, $body ) {
				return $this->create( $admin, $body );
			}
		);

		$this->assertOutcome( 'POST /glossaries', 500, 'glotpress_glossary_storage_failed', $response );
		$this->assertSame( 0, $this->count_glossaries() );
	}

	public function data_failing_creations() {
		return array(
			'the glossary'           => array( 'gp_glossaries', false ),
			'the locale glossary set' => array( 'gp_translation_sets', true ),
		);
	}

	public function test_creating_while_another_request_holds_the_lock_is_a_storage_failure() {
		$set   = $this->set();
		$admin = $this->factory->user->create_admin();

		$response = $this->with_busy_lock(
			function () use ( $admin, $set ) {
				return $this->create( $admin, array( 'translation_set_id' => (int) $set->id ) );
			}
		);

		$this->assertOutcome( 'POST /glossaries', 500, 'glotpress_glossary_storage_failed', $response );
		$this->assertSame( 0, $this->count_glossaries() );
	}

	public function test_a_validator_changes_the_description_only() {
		list( $set, $glossary ) = $this->glossary();

		$response = $this->update(
			$this->validator_of( $set ),
			$glossary->id,
			array(
				'description'        => 'Changed',
				'translation_set_id' => 999999,
			)
		);

		$this->assertOutcome( 'PATCH /glossaries/{id}', 200, '', $response );
		$this->assertSame( 'Changed', $response['body']['description'] );
		$this->assertSame( (int) $set->id, $response['body']['translation_set_id'] );
		$this->assertSame( 'Changed', GP::$glossary->get( $glossary->id )->description );
	}

	public function test_an_empty_update_keeps_the_description() {
		list( , $glossary ) = $this->glossary();

		$response = $this->update( $this->factory->user->create_admin(), $glossary->id, array() );

		$this->assertOutcome( 'PATCH /glossaries/{id}', 200, '', $response );
		$this->assertSame( 'Terms', $response['body']['description'] );
	}

	public function test_updating_requires_a_login() {
		list( , $glossary ) = $this->glossary();

		$response = $this->request( "PATCH /glossaries/{$glossary->id}", array( 'json' => array( 'description' => 'x' ) ) );

		$this->assertOutcome( 'PATCH /glossaries/{id}', 401, 'rest_forbidden', $response );
		$this->assertSame( 'Terms', GP::$glossary->get( $glossary->id )->description );
	}

	public function test_updating_needs_the_approve_right() {
		list( $set, $glossary ) = $this->glossary();
		$users                  = array(
			$this->factory->user->create(),
			$this->user_with_permission( 'write', 'project', $set->project_id ),
		);

		foreach ( $users as $user ) {
			$response = $this->update( $user, $glossary->id, array( 'description' => 'x' ) );

			$this->assertOutcome( 'PATCH /glossaries/{id}', 403, 'glotpress_forbidden', $response );
		}
		$this->assertSame( 'Terms', GP::$glossary->get( $glossary->id )->description );
	}

	public function test_updating_a_missing_glossary_is_not_found() {
		$response = $this->update( $this->factory->user->create_admin(), 999999, array( 'description' => 'x' ) );

		$this->assertOutcome( 'PATCH /glossaries/{id}', 404, 'glotpress_glossary_not_found', $response );
	}

	public function test_updating_reports_a_storage_failure() {
		list( , $glossary ) = $this->glossary();
		$admin              = $this->factory->user->create_admin();
		$this->application_password( $admin );

		$response = $this->with_failing_queries(
			'/^\s*UPDATE\s+`?\w*gp_glossaries\b/',
			function () use ( $admin, $glossary ) {
				return $this->update( $admin, $glossary->id, array( 'description' => 'x' ) );
			}
		);

		$this->assertOutcome( 'PATCH /glossaries/{id}', 500, 'glotpress_glossary_storage_failed', $response );
		$this->assertSame( 'Terms', GP::$glossary->get( $glossary->id )->description );
	}

	/**
	 * @dataProvider data_deleters
	 *
	 * @param string $caller `admin` or `delete`.
	 */
	public function test_deleting_removes_the_glossary_and_its_entries( $caller ) {
		list( $set, $glossary ) = $this->glossary();
		$entry                  = GP::$glossary_entry->create_and_select(
			array(
				'glossary_id'    => $glossary->id,
				'term'           => 'word',
				'part_of_speech' => 'noun',
				'last_edited_by' => 1,
			)
		);
		$user                   = 'admin' === $caller
			? $this->factory->user->create_admin()
			: $this->user_with_permission( 'delete', 'translation-set', $set->id );

		$response = $this->delete_glossary( $user, $glossary->id );

		$this->assertOutcome( 'DELETE /glossaries/{id}', 204, '', $response );
		$this->assertFalse( (bool) GP::$glossary->get( $glossary->id ) );
		$this->assertFalse( (bool) GP::$glossary_entry->get( $entry->id ) );
	}

	public function data_deleters() {
		return array(
			'admin'        => array( 'admin' ),
			'delete right' => array( 'delete' ),
		);
	}

	public function test_deleting_requires_a_login() {
		list( , $glossary ) = $this->glossary();

		$response = $this->request( "DELETE /glossaries/{$glossary->id}" );

		$this->assertOutcome( 'DELETE /glossaries/{id}', 401, 'rest_forbidden', $response );
		$this->assertNotEmpty( GP::$glossary->get( $glossary->id ) );
	}

	public function test_deleting_needs_the_delete_right() {
		list( $set, $glossary ) = $this->glossary();

		foreach ( array( $this->factory->user->create(), $this->validator_of( $set ) ) as $user ) {
			$response = $this->delete_glossary( $user, $glossary->id );

			$this->assertOutcome( 'DELETE /glossaries/{id}', 403, 'glotpress_forbidden', $response );
		}
		$this->assertNotEmpty( GP::$glossary->get( $glossary->id ) );
	}

	public function test_deleting_a_missing_glossary_is_not_found() {
		$response = $this->delete_glossary( $this->factory->user->create_admin(), 999999 );

		$this->assertOutcome( 'DELETE /glossaries/{id}', 404, 'glotpress_glossary_not_found', $response );
	}

	public function test_deleting_reports_a_storage_failure() {
		list( , $glossary ) = $this->glossary();
		$admin              = $this->factory->user->create_admin();
		$this->application_password( $admin );

		$response = $this->with_failing_queries(
			'/^\s*DELETE FROM\s+`?\w*gp_glossaries\b/',
			function () use ( $admin, $glossary ) {
				return $this->delete_glossary( $admin, $glossary->id );
			}
		);

		$this->assertOutcome( 'DELETE /glossaries/{id}', 500, 'glotpress_glossary_storage_failed', $response );
		$this->assertNotEmpty( GP::$glossary->get( $glossary->id ) );
	}

	private function set( $locale = 'de' ) {
		return $this->factory->translation_set->create_with_project( array( 'locale' => $locale ) );
	}

	private function glossary( $locale = 'de' ) {
		$set      = $this->set( $locale );
		$glossary = GP::$glossary->create_and_select(
			array(
				'translation_set_id' => $set->id,
				'description'        => 'Terms',
			)
		);

		return array( $set, $glossary );
	}

	private function locale_glossary( $locale ) {
		$set = $this->factory->translation_set->create(
			array(
				'project_id' => 0,
				'locale'     => $locale,
			)
		);
		// The factory treats 0 as a value to store, but make sure the set is the locale one.
		$set->save( array( 'project_id' => 0 ) );

		return GP::$glossary->create_and_select( array( 'translation_set_id' => $set->id ) );
	}

	private function effective( $set_id, $query = array() ) {
		return $this->request(
			'GET /glossaries',
			array(
				'query' => array(
					'translation_set_id' => (string) $set_id,
					'effective'          => 'true',
				) + $query,
			)
		);
	}

	private function create( $user, $body ) {
		return $this->request(
			'POST /glossaries',
			array(
				'as'   => $user,
				'json' => $body,
			)
		);
	}

	private function update( $user, $id, $body ) {
		return $this->request(
			"PATCH /glossaries/{$id}",
			array(
				'as'   => $user,
				'json' => $body,
			)
		);
	}

	private function delete_glossary( $user, $id ) {
		return $this->request( "DELETE /glossaries/{$id}", array( 'as' => $user ) );
	}

	private function with_busy_lock( callable $request ) {
		$busy = static function ( $query ) {
			return false !== strpos( $query, 'GET_LOCK' ) ? 'SELECT 0' : $query;
		};
		add_filter( 'query', $busy, PHP_INT_MAX );

		try {
			return $request();
		} finally {
			remove_filter( 'query', $busy, PHP_INT_MAX );
		}
	}

	private function count_glossaries() {
		global $wpdb;

		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->gp_glossaries}" );
	}
}
