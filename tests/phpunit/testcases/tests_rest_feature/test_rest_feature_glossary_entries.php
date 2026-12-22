<?php
/**
 * Feature tests for the glossary entry endpoints, imports and exports included.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

/**
 * @group rest-feature
 */
class GP_Test_REST_Feature_Glossary_Entries extends GP_UnitTestCase_REST_Feature {

	public function test_anyone_lists_the_entries_of_a_glossary_in_order() {
		list( , $glossary ) = $this->glossary();
		$this->entry( $glossary, 'zebra', 'Zebra' );
		$this->entry( $glossary, 'apple', 'Apfel', 'verb' );
		$this->entry( $glossary, 'apple', 'Apfel', 'noun' );

		$response = $this->entries( array( 'glossary_id' => (string) $glossary->id ) );

		$this->assertOutcome( 'GET /glossary-entries', 200, '', $response );
		$this->assertSame( array( 'apple', 'apple', 'zebra' ), array_column( $response['body'], 'term' ) );
		$this->assertSame( array( 'noun', 'verb', 'noun' ), array_column( $response['body'], 'part_of_speech' ) );
		$this->assertSame( 3, $response['headers']['X-WP-Total'] );
		$this->assertArrayNotHasKey( 'last_edited_by', $response['body'][0] );
		$this->assertArrayNotHasKey( 'user_login', $response['body'][0] );
	}

	public function test_the_term_filter_matches_exactly_and_ignores_case() {
		list( , $glossary ) = $this->glossary();
		$this->entry( $glossary, 'Press', 'Presse' );
		$this->entry( $glossary, 'Pressure', 'Druck' );

		$response = $this->entries(
			array(
				'glossary_id' => (string) $glossary->id,
				'term'        => 'pRESS',
			)
		);

		$this->assertOutcome( 'GET /glossary-entries', 200, '', $response );
		$this->assertSame( array( 'Press' ), array_column( $response['body'], 'term' ) );
	}

	public function test_the_list_is_paginated() {
		list( , $glossary ) = $this->glossary();
		$this->entry( $glossary, 'a', 'A' );
		$this->entry( $glossary, 'b', 'B' );

		$response = $this->entries(
			array(
				'glossary_id' => (string) $glossary->id,
				'per_page'    => '1',
				'page'        => '2',
			)
		);

		$this->assertOutcome( 'GET /glossary-entries', 200, '', $response );
		$this->assertSame( array( 'b' ), array_column( $response['body'], 'term' ) );
		$this->assertSame( 2, $response['headers']['X-WP-TotalPages'] );
		$this->assertStringContainsString( 'glossary_id=' . $glossary->id, $response['headers']['Link'] );
		$this->assertStringContainsString( 'rel="prev"', $response['headers']['Link'] );
	}

	public function test_an_extended_list_merges_the_parent_and_locale_glossaries() {
		list( $parent_set, $parent_glossary ) = $this->glossary();
		$child                                = $this->factory->translation_set->create_with_project(
			array( 'locale' => 'de' ),
			array( 'parent_project_id' => $parent_set->project_id )
		);
		list( , $locale_glossary )            = $this->glossary( 'de', 0 );
		$this->entry( $parent_glossary, 'post', 'Beitrag' );
		$this->entry( $locale_glossary, 'post', 'Pfosten' );
		$this->entry( $locale_glossary, 'word', 'Wort' );

		$response = $this->entries(
			array(
				'translation_set_id' => (string) $child->id,
				'extended'           => 'true',
			)
		);

		$this->assertOutcome( 'GET /glossary-entries', 200, '', $response );
		$this->assertSame( array( 'Beitrag', 'Wort' ), array_column( $response['body'], 'translation' ) );
		$this->assertSame( 2, $response['headers']['X-WP-Total'] );

		$response = $this->entries(
			array(
				'translation_set_id' => (string) $child->id,
				'extended'           => 'true',
				'term'               => 'word',
				'per_page'           => '1',
			)
		);

		$this->assertOutcome( 'GET /glossary-entries', 200, '', $response );
		$this->assertSame( array( 'word' ), array_column( $response['body'], 'term' ) );
		$this->assertSame( 1, $response['headers']['X-WP-Total'] );
	}

	public function test_listing_refuses_page_with_offset() {
		list( , $glossary ) = $this->glossary();

		$response = $this->entries(
			array(
				'glossary_id' => (string) $glossary->id,
				'page'        => '1',
				'offset'      => '1',
			)
		);

		$this->assertOutcome( 'GET /glossary-entries', 400, 'glotpress_invalid_pagination', $response );
	}

	/**
	 * @dataProvider data_invalid_queries
	 *
	 * @param array $query The query; `%g%` and `%s%` are the glossary and set IDs.
	 */
	public function test_listing_refuses_an_invalid_argument( $query ) {
		list( $set, $glossary ) = $this->glossary();
		foreach ( $query as $key => $value ) {
			$query[ $key ] = strtr(
				$value,
				array(
					'%g%' => $glossary->id,
					'%s%' => $set->id,
				)
			);
		}

		$response = $this->entries( $query );

		$this->assertOutcome( 'GET /glossary-entries', 400, 'rest_invalid_param', $response );
	}

	public function data_invalid_queries() {
		return array(
			'nothing to list'          => array( array() ),
			'extended without a set'   => array( array( 'extended' => 'true' ) ),
			'set without extended'     => array( array( 'translation_set_id' => '%s%' ) ),
			'glossary and extended'    => array(
				array(
					'glossary_id'        => '%g%',
					'translation_set_id' => '%s%',
					'extended'           => 'true',
				),
			),
			'glossary zero'            => array( array( 'glossary_id' => '0' ) ),
			'per_page too high'        => array(
				array(
					'glossary_id' => '%g%',
					'per_page'    => '101',
				),
			),
			'extended not a boolean'   => array( array( 'extended' => 'maybe' ) ),
		);
	}

	public function test_listing_a_missing_glossary_is_not_found() {
		$response = $this->entries( array( 'glossary_id' => '999999' ) );

		$this->assertOutcome( 'GET /glossary-entries', 404, 'glotpress_glossary_not_found', $response );
	}

	public function test_listing_a_missing_set_is_not_found() {
		$response = $this->entries(
			array(
				'translation_set_id' => '999999',
				'extended'           => 'true',
			)
		);

		$this->assertOutcome( 'GET /glossary-entries', 404, 'glotpress_translation_set_not_found', $response );
	}

	public function test_anyone_reads_one_entry() {
		list( , $glossary ) = $this->glossary();
		$entry              = $this->entry( $glossary, 'word', 'Wort' );

		$response = $this->request( "GET /glossary-entries/{$entry->id}" );

		$this->assertOutcome( 'GET /glossary-entries/{id}', 200, '', $response );
		$this->assertSame( 'Wort', $response['body']['translation'] );
		$this->assertSame( (int) $glossary->id, $response['body']['glossary_id'] );
		$this->assertStringEndsWith( "/glossaries/{$glossary->id}", $response['body']['_links']['up'][0]['href'] );
		$this->assertArrayNotHasKey( 'last_edited_by', $response['body'] );
	}

	public function test_reading_a_missing_entry_is_not_found() {
		$response = $this->request( 'GET /glossary-entries/999999' );

		$this->assertOutcome( 'GET /glossary-entries/{id}', 404, 'glotpress_glossary_entry_not_found', $response );
	}

	public function test_a_non_numeric_entry_id_matches_no_route() {
		$response = $this->request( 'GET /glossary-entries/abc' );

		$this->assertOutcome( 'GET /glossary-entries/{id}', 404, 'rest_no_route', $response );
	}

	public function test_a_validator_adds_an_entry_with_the_defaults() {
		list( $set, $glossary ) = $this->glossary();
		$validator              = $this->validator_of( $set );

		$response = $this->create(
			$validator,
			array(
				'glossary_id' => (int) $glossary->id,
				'term'        => 'word',
			)
		);

		$this->assertOutcome( 'POST /glossary-entries', 201, '', $response );
		$this->assertSame( 'noun', $response['body']['part_of_speech'] );
		$this->assertSame( '', $response['body']['translation'] );
		$this->assertSame( '', $response['body']['comment'] );
		$this->assertStringEndsWith( '/glossary-entries/' . $response['body']['id'], $response['headers']['Location'] );
		$this->assertArrayNotHasKey( 'last_edited_by', $response['body'] );
		$this->assertSame( $validator, (int) GP::$glossary_entry->get( $response['body']['id'] )->last_edited_by );
	}

	/**
	 * @dataProvider data_parts_of_speech
	 *
	 * @param string $part The part of speech.
	 */
	public function test_an_administrator_adds_each_part_of_speech( $part ) {
		list( , $glossary ) = $this->glossary();

		$response = $this->create(
			$this->factory->user->create_admin(),
			array(
				'glossary_id'    => (int) $glossary->id,
				'term'           => 'word',
				'translation'    => 'Wort',
				'part_of_speech' => $part,
				'comment'        => 'A comment',
			)
		);

		$this->assertOutcome( 'POST /glossary-entries', 201, '', $response );
		$this->assertSame( $part, $response['body']['part_of_speech'] );
		$this->assertSame( 'A comment', $response['body']['comment'] );
	}

	public function data_parts_of_speech() {
		$cases = array();

		foreach ( array( 'noun', 'verb', 'adjective', 'adverb', 'interjection', 'conjunction', 'preposition', 'pronoun', 'expression', 'abbreviation' ) as $part ) {
			$cases[ $part ] = array( $part );
		}

		return $cases;
	}

	/**
	 * @dataProvider data_missing_create_arguments
	 *
	 * @param string $missing The argument left out.
	 */
	public function test_adding_requires_the_glossary_and_the_term( $missing ) {
		list( , $glossary ) = $this->glossary();
		$body               = array(
			'glossary_id' => (int) $glossary->id,
			'term'        => 'word',
		);
		unset( $body[ $missing ] );

		$response = $this->create( $this->factory->user->create_admin(), $body );

		$this->assertOutcome( 'POST /glossary-entries', 400, 'rest_missing_callback_param', $response );
		$this->assertSame( 0, $this->count_entries() );
	}

	public function data_missing_create_arguments() {
		return array(
			'glossary_id' => array( 'glossary_id' ),
			'term'        => array( 'term' ),
		);
	}

	/**
	 * @dataProvider data_invalid_values
	 *
	 * @param array $values Values merged over a valid entry.
	 */
	public function test_adding_refuses_an_invalid_value( $values ) {
		list( , $glossary ) = $this->glossary();

		$response = $this->create(
			$this->factory->user->create_admin(),
			$values + array(
				'glossary_id' => (int) $glossary->id,
				'term'        => 'word',
			)
		);

		$this->assertOutcome( 'POST /glossary-entries', 400, 'rest_invalid_param', $response );
		$this->assertSame( 0, $this->count_entries() );
	}

	public function data_invalid_values() {
		return array(
			'empty term'             => array( array( 'term' => '' ) ),
			'blank term'             => array( array( 'term' => '   ' ) ),
			'unprintable term'       => array( array( 'term' => "a\x01b" ) ),
			'unknown part of speech' => array( array( 'part_of_speech' => 'article' ) ),
			'glossary zero'          => array( array( 'glossary_id' => 0 ) ),
			'translation not text'   => array( array( 'translation' => array( 'x' ) ) ),
		);
	}

	public function test_adding_requires_a_login() {
		list( , $glossary ) = $this->glossary();

		$response = $this->request(
			'POST /glossary-entries',
			array(
				'json' => array(
					'glossary_id' => (int) $glossary->id,
					'term'        => 'word',
				),
			)
		);

		$this->assertOutcome( 'POST /glossary-entries', 401, 'rest_forbidden', $response );
		$this->assertSame( 0, $this->count_entries() );
	}

	public function test_adding_needs_the_approve_right() {
		list( $set, $glossary ) = $this->glossary();

		foreach ( $this->unprivileged_users( $set ) as $user ) {
			$response = $this->create(
				$user,
				array(
					'glossary_id' => (int) $glossary->id,
					'term'        => 'word',
				)
			);

			$this->assertOutcome( 'POST /glossary-entries', 403, 'glotpress_forbidden', $response );
		}
		$this->assertSame( 0, $this->count_entries() );
	}

	public function test_adding_to_a_missing_glossary_is_not_found() {
		$response = $this->create(
			$this->factory->user->create_admin(),
			array(
				'glossary_id' => 999999,
				'term'        => 'word',
			)
		);

		$this->assertOutcome( 'POST /glossary-entries', 404, 'glotpress_glossary_not_found', $response );
	}

	public function test_adding_an_identical_entry_conflicts() {
		list( , $glossary ) = $this->glossary();
		$this->entry( $glossary, 'word', 'Wort' );

		$response = $this->create(
			$this->factory->user->create_admin(),
			array(
				'glossary_id' => (int) $glossary->id,
				'term'        => 'word',
				'translation' => 'Wort',
				'comment'     => 'Another comment does not make it different',
			)
		);

		$this->assertOutcome( 'POST /glossary-entries', 409, 'glotpress_duplicate_glossary_entry', $response );
		$this->assertSame( 1, $this->count_entries() );
	}

	public function test_adding_reports_a_storage_failure() {
		list( , $glossary ) = $this->glossary();
		$admin              = $this->factory->user->create_admin();
		$this->application_password( $admin );

		$response = $this->with_failing_queries(
			'/^\s*INSERT INTO\s+`?\w*gp_glossary_entries\b/',
			function () use ( $admin, $glossary ) {
				return $this->create(
					$admin,
					array(
						'glossary_id' => (int) $glossary->id,
						'term'        => 'word',
					)
				);
			}
		);

		$this->assertOutcome( 'POST /glossary-entries', 500, 'glotpress_glossary_entry_storage_failed', $response );
		$this->assertSame( 0, $this->count_entries() );
	}

	public function test_writing_while_another_request_holds_the_lock_is_a_storage_failure() {
		list( , $glossary ) = $this->glossary();
		$entry              = $this->entry( $glossary, 'word', 'Wort' );
		$admin              = $this->factory->user->create_admin();

		$response = $this->with_busy_lock(
			function () use ( $admin, $glossary ) {
				return $this->create(
					$admin,
					array(
						'glossary_id' => (int) $glossary->id,
						'term'        => 'other',
					)
				);
			}
		);

		$this->assertOutcome( 'POST /glossary-entries', 500, 'glotpress_glossary_entry_storage_failed', $response );

		$response = $this->with_busy_lock(
			function () use ( $admin, $entry ) {
				return $this->update( $admin, $entry->id, array( 'translation' => 'x' ) );
			}
		);

		$this->assertOutcome( 'PATCH /glossary-entries/{id}', 500, 'glotpress_glossary_entry_storage_failed', $response );
		$this->assertSame( 1, $this->count_entries() );
		$this->assertSame( 'Wort', GP::$glossary_entry->get( $entry->id )->translation );
	}

	public function test_a_validator_changes_only_the_sent_keys() {
		list( $set, $glossary ) = $this->glossary();
		list( , $other )        = $this->glossary( 'fr' );
		$entry                  = $this->entry( $glossary, 'word', 'Wort', 'verb' );
		$validator              = $this->validator_of( $set );

		$response = $this->update(
			$validator,
			$entry->id,
			array(
				'translation' => 'Begriff',
				'glossary_id' => (int) $other->id,
			)
		);

		$this->assertOutcome( 'PATCH /glossary-entries/{id}', 200, '', $response );
		$this->assertSame( 'Begriff', $response['body']['translation'] );
		$this->assertSame( 'word', $response['body']['term'] );
		$this->assertSame( 'verb', $response['body']['part_of_speech'] );
		$this->assertSame( (int) $glossary->id, $response['body']['glossary_id'] );
		$this->assertNotNull( $response['body']['date_modified'] );
		$stored = GP::$glossary_entry->get( $entry->id );
		$this->assertSame( 'Begriff', $stored->translation );
		$this->assertSame( $validator, (int) $stored->last_edited_by );
	}

	public function test_every_field_can_be_changed_at_once() {
		list( , $glossary ) = $this->glossary();
		$entry              = $this->entry( $glossary, 'word', 'Wort' );

		$response = $this->update(
			$this->factory->user->create_admin(),
			$entry->id,
			array(
				'term'           => 'term',
				'translation'    => '',
				'part_of_speech' => 'expression',
				'comment'        => 'Why',
			)
		);

		$this->assertOutcome( 'PATCH /glossary-entries/{id}', 200, '', $response );
		$this->assertSame( 'term', $response['body']['term'] );
		$this->assertSame( '', $response['body']['translation'] );
		$this->assertSame( 'expression', $response['body']['part_of_speech'] );
		$this->assertSame( 'Why', $response['body']['comment'] );
	}

	/**
	 * @dataProvider data_invalid_updates
	 *
	 * @param array $values The update.
	 */
	public function test_updating_refuses_an_invalid_value( $values ) {
		list( , $glossary ) = $this->glossary();
		$entry              = $this->entry( $glossary, 'word', 'Wort' );

		$response = $this->update( $this->factory->user->create_admin(), $entry->id, $values );

		$this->assertOutcome( 'PATCH /glossary-entries/{id}', 400, 'rest_invalid_param', $response );
		$this->assertSame( 'word', GP::$glossary_entry->get( $entry->id )->term );
		$this->assertSame( 'noun', GP::$glossary_entry->get( $entry->id )->part_of_speech );
	}

	public function data_invalid_updates() {
		return array(
			'empty term'             => array( array( 'term' => '' ) ),
			'blank term'             => array( array( 'term' => '  ' ) ),
			'unprintable term'       => array( array( 'term' => "a\x01b" ) ),
			'unknown part of speech' => array( array( 'part_of_speech' => 'article' ) ),
		);
	}

	public function test_updating_requires_a_login() {
		list( , $glossary ) = $this->glossary();
		$entry              = $this->entry( $glossary, 'word', 'Wort' );

		$response = $this->request( "PATCH /glossary-entries/{$entry->id}", array( 'json' => array( 'translation' => 'x' ) ) );

		$this->assertOutcome( 'PATCH /glossary-entries/{id}', 401, 'rest_forbidden', $response );
		$this->assertSame( 'Wort', GP::$glossary_entry->get( $entry->id )->translation );
	}

	public function test_updating_needs_the_approve_right() {
		list( $set, $glossary ) = $this->glossary();
		$entry                  = $this->entry( $glossary, 'word', 'Wort' );

		foreach ( $this->unprivileged_users( $set ) as $user ) {
			$response = $this->update( $user, $entry->id, array( 'translation' => 'x' ) );

			$this->assertOutcome( 'PATCH /glossary-entries/{id}', 403, 'glotpress_forbidden', $response );
		}
		$this->assertSame( 'Wort', GP::$glossary_entry->get( $entry->id )->translation );
	}

	public function test_updating_a_missing_entry_is_not_found() {
		$response = $this->update( $this->factory->user->create_admin(), 999999, array( 'translation' => 'x' ) );

		$this->assertOutcome( 'PATCH /glossary-entries/{id}', 404, 'glotpress_glossary_entry_not_found', $response );
	}

	public function test_an_update_that_would_duplicate_conflicts() {
		list( , $glossary ) = $this->glossary();
		$this->entry( $glossary, 'word', 'Wort' );
		$entry = $this->entry( $glossary, 'term', 'Wort' );

		$response = $this->update( $this->factory->user->create_admin(), $entry->id, array( 'term' => 'word' ) );

		$this->assertOutcome( 'PATCH /glossary-entries/{id}', 409, 'glotpress_duplicate_glossary_entry', $response );
		$this->assertSame( 'term', GP::$glossary_entry->get( $entry->id )->term );
	}

	public function test_updating_reports_a_storage_failure() {
		list( , $glossary ) = $this->glossary();
		$entry              = $this->entry( $glossary, 'word', 'Wort' );
		$admin              = $this->factory->user->create_admin();
		$this->application_password( $admin );

		$response = $this->with_failing_queries(
			'/^\s*UPDATE\s+`?\w*gp_glossary_entries\b/',
			function () use ( $admin, $entry ) {
				return $this->update( $admin, $entry->id, array( 'translation' => 'x' ) );
			}
		);

		$this->assertOutcome( 'PATCH /glossary-entries/{id}', 500, 'glotpress_glossary_entry_storage_failed', $response );
		$this->assertSame( 'Wort', GP::$glossary_entry->get( $entry->id )->translation );
	}

	public function test_a_validator_deletes_an_entry() {
		list( $set, $glossary ) = $this->glossary();
		$entry                  = $this->entry( $glossary, 'word', 'Wort' );

		$response = $this->delete_entry( $this->validator_of( $set ), $entry->id );

		$this->assertOutcome( 'DELETE /glossary-entries/{id}', 204, '', $response );
		$this->assertSame( 0, $this->count_entries() );
	}

	public function test_deleting_requires_a_login() {
		list( , $glossary ) = $this->glossary();
		$entry              = $this->entry( $glossary, 'word', 'Wort' );

		$response = $this->request( "DELETE /glossary-entries/{$entry->id}" );

		$this->assertOutcome( 'DELETE /glossary-entries/{id}', 401, 'rest_forbidden', $response );
		$this->assertSame( 1, $this->count_entries() );
	}

	public function test_deleting_needs_the_approve_right() {
		list( $set, $glossary ) = $this->glossary();
		$entry                  = $this->entry( $glossary, 'word', 'Wort' );

		foreach ( $this->unprivileged_users( $set ) as $user ) {
			$response = $this->delete_entry( $user, $entry->id );

			$this->assertOutcome( 'DELETE /glossary-entries/{id}', 403, 'glotpress_forbidden', $response );
		}
		$this->assertSame( 1, $this->count_entries() );
	}

	public function test_deleting_a_missing_entry_is_not_found() {
		$response = $this->delete_entry( $this->factory->user->create_admin(), 999999 );

		$this->assertOutcome( 'DELETE /glossary-entries/{id}', 404, 'glotpress_glossary_entry_not_found', $response );
	}

	public function test_deleting_reports_a_storage_failure() {
		list( , $glossary ) = $this->glossary();
		$entry              = $this->entry( $glossary, 'word', 'Wort' );
		$admin              = $this->factory->user->create_admin();
		$this->application_password( $admin );

		$response = $this->with_failing_queries(
			'/^\s*DELETE FROM\s+`?\w*gp_glossary_entries\b/',
			function () use ( $admin, $entry ) {
				return $this->delete_entry( $admin, $entry->id );
			}
		);

		$this->assertOutcome( 'DELETE /glossary-entries/{id}', 500, 'glotpress_glossary_entry_storage_failed', $response );
		$this->assertSame( 1, $this->count_entries() );
	}

	public function test_importing_csv_text_reports_added_invalid_and_existing_rows() {
		list( $set, $glossary ) = $this->glossary();
		$this->entry( $glossary, 'old', 'Alt' );
		$csv       = "en,de,pos,description\n"
			. "new,Neu,noun,A comment\n"
			. "old,Alt,noun,\n"
			. ",Leer,noun,\n"
			. "bad,Schlecht,article,\n"
			. "\"\t=sum\",\"\t+x\",noun,\n";
		$validator = $this->validator_of( $set );

		$response = $this->import( $validator, $glossary->id, $csv );

		$this->assertOutcome( 'POST /glossary-entries/import', 200, '', $response );
		$this->assertSame( (int) $glossary->id, $response['body']['glossary_id'] );
		$this->assertSame( 2, $response['body']['imported'] );
		$this->assertSame( 2, $response['body']['invalid'] );
		$this->assertSame( 1, $response['body']['existing'] );
		$this->assertSame(
			array(
				array(
					'term' => null,
					'row'  => 4,
				),
				array(
					'term' => 'bad',
					'row'  => 5,
				),
			),
			$response['body']['errors']
		);
		$this->assertSame( 3, $this->count_entries() );
		$formula = GP::$glossary_entry->find_one( array( 'term' => '=sum' ) );
		$this->assertSame( '+x', $formula->translation );
		$this->assertSame( $validator, (int) $formula->last_edited_by );
	}

	public function test_importing_drops_the_outer_cells_of_a_long_row() {
		list( , $glossary ) = $this->glossary();

		$response = $this->import( $this->factory->user->create_admin(), $glossary->id, "en,de,pos,description\na,b,word,Wort,verb,c,d\n" );

		$this->assertOutcome( 'POST /glossary-entries/import', 200, '', $response );
		$this->assertSame( 1, $response['body']['imported'] );
		$entry = GP::$glossary_entry->find_one( array( 'glossary_id' => $glossary->id ) );
		$this->assertSame( array( 'word', 'Wort', 'verb' ), array( $entry->term, $entry->translation, $entry->part_of_speech ) );
	}

	public function test_importing_reports_a_row_that_could_not_be_stored_as_invalid() {
		list( , $glossary ) = $this->glossary();
		$admin              = $this->factory->user->create_admin();
		$this->application_password( $admin );

		$response = $this->with_failing_queries(
			'/^\s*INSERT INTO\s+`?\w*gp_glossary_entries\b/',
			function () use ( $admin, $glossary ) {
				return $this->import( $admin, $glossary->id, "en,de,pos,description\nword,Wort,noun,\n" );
			}
		);

		$this->assertOutcome( 'POST /glossary-entries/import', 200, '', $response );
		$this->assertSame( 0, $response['body']['imported'] );
		$this->assertSame( 1, $response['body']['invalid'] );
		$this->assertSame( 'word', $response['body']['errors'][0]['term'] );
		$this->assertSame( 0, $this->count_entries() );
	}

	public function test_a_failed_temporary_file_write_on_import_is_reported() {
		list( , $glossary ) = $this->glossary();
		$admin              = $this->factory->user->create_admin();
		$this->application_password( $admin );

		$response = GP_REST_Feature_Failing_Temp_File::during(
			function () use ( $admin, $glossary ) {
				return $this->import( $admin, $glossary->id, "en,de,pos,description\nword,Wort,noun,\n" );
			}
		);

		$this->assertOutcome( 'POST /glossary-entries/import', 500, 'glotpress_glossary_entry_storage_failed', $response );
		$this->assertFalse( GP::$glossary_entry->find_one( array( 'glossary_id' => $glossary->id ) ) );
	}

	public function test_an_import_is_refused_while_another_request_holds_the_glossary() {
		list( , $glossary ) = $this->glossary();
		$admin              = $this->factory->user->create_admin();
		$csv                = "en,de,pos,description\nword,Wort,noun,\n";

		$busy = static function ( $query ) {
			return false !== strpos( $query, 'SELECT GET_LOCK(' ) ? 'SELECT 0' : $query;
		};
		add_filter( 'query', $busy );

		$text = $this->import( $admin, $glossary->id, $csv );
		$this->assertOutcome( 'POST /glossary-entries/import', 500, 'glotpress_glossary_entry_storage_failed', $text );

		$file = $this->import_file( $admin, $glossary->id, $csv );
		$this->assertOutcome( 'POST /glossary-entries/import-file', 500, 'glotpress_glossary_entry_storage_failed', $file );

		remove_filter( 'query', $busy );

		$this->assertFalse( GP::$glossary_entry->find_one( array( 'glossary_id' => $glossary->id ) ) );
	}

	public function test_importing_only_skipped_rows_is_still_a_success() {
		list( , $glossary ) = $this->glossary();
		$this->entry( $glossary, 'old', 'Alt' );

		$response = $this->import( $this->factory->user->create_admin(), $glossary->id, "en,de,pos,description\nold,Alt,noun,\n" );

		$this->assertOutcome( 'POST /glossary-entries/import', 200, '', $response );
		$this->assertSame( 0, $response['body']['imported'] );
		$this->assertSame( 1, $response['body']['existing'] );
	}

	public function test_an_uploaded_csv_file_is_imported() {
		list( $set, $glossary ) = $this->glossary();

		$response = $this->import_file( $this->validator_of( $set ), $glossary->id, "en,de,pos,description\nword,Wort,noun,\n" );

		$this->assertOutcome( 'POST /glossary-entries/import-file', 200, '', $response );
		$this->assertSame( 1, $response['body']['imported'] );
		$this->assertSame( array(), $response['body']['errors'] );
		$this->assertSame( 1, $this->count_entries() );
	}

	/**
	 * @dataProvider data_missing_import_arguments
	 *
	 * @param string $missing The argument left out.
	 */
	public function test_importing_text_requires_both_arguments( $missing ) {
		list( , $glossary ) = $this->glossary();
		$body               = array(
			'glossary_id' => (int) $glossary->id,
			'content'     => "en,de,pos,description\n",
		);
		unset( $body[ $missing ] );

		$response = $this->request(
			'POST /glossary-entries/import',
			array(
				'as'   => $this->factory->user->create_admin(),
				'json' => $body,
			)
		);

		$this->assertOutcome( 'POST /glossary-entries/import', 400, 'rest_missing_callback_param', $response );
	}

	public function data_missing_import_arguments() {
		return array(
			'glossary_id' => array( 'glossary_id' ),
			'content'     => array( 'content' ),
		);
	}

	public function test_uploading_requires_the_glossary() {
		$response = $this->request(
			'POST /glossary-entries/import-file',
			array(
				'as'   => $this->factory->user->create_admin(),
				'file' => array(
					'name'    => 'glossary.csv',
					'content' => "en,de,pos,description\n",
				),
			)
		);

		$this->assertOutcome( 'POST /glossary-entries/import-file', 400, 'rest_missing_callback_param', $response );
	}

	public function test_uploading_requires_a_file() {
		list( , $glossary ) = $this->glossary();

		$response = $this->request(
			'POST /glossary-entries/import-file',
			array(
				'as'   => $this->factory->user->create_admin(),
				'form' => array( 'glossary_id' => (string) $glossary->id ),
			)
		);

		$this->assertOutcome( 'POST /glossary-entries/import-file', 400, 'rest_invalid_param', $response );
	}

	public function test_importing_requires_a_login() {
		list( , $glossary ) = $this->glossary();
		$csv                = "en,de,pos,description\nword,Wort,noun,\n";

		$response = $this->import( null, $glossary->id, $csv );

		$this->assertOutcome( 'POST /glossary-entries/import', 401, 'rest_forbidden', $response );

		$response = $this->import_file( null, $glossary->id, $csv );

		$this->assertOutcome( 'POST /glossary-entries/import-file', 401, 'rest_forbidden', $response );
		$this->assertSame( 0, $this->count_entries() );
	}

	public function test_importing_needs_the_approve_right() {
		list( $set, $glossary ) = $this->glossary();
		$csv                    = "en,de,pos,description\nword,Wort,noun,\n";

		foreach ( $this->unprivileged_users( $set ) as $user ) {
			$response = $this->import( $user, $glossary->id, $csv );

			$this->assertOutcome( 'POST /glossary-entries/import', 403, 'glotpress_forbidden', $response );

			$response = $this->import_file( $user, $glossary->id, $csv );

			$this->assertOutcome( 'POST /glossary-entries/import-file', 403, 'glotpress_forbidden', $response );
		}
		$this->assertSame( 0, $this->count_entries() );
	}

	public function test_importing_into_a_missing_glossary_is_not_found() {
		$admin = $this->factory->user->create_admin();

		$response = $this->import( $admin, 999999, "en,de,pos,description\n" );

		$this->assertOutcome( 'POST /glossary-entries/import', 404, 'glotpress_glossary_not_found', $response );

		$response = $this->import_file( $admin, 999999, "en,de,pos,description\n" );

		$this->assertOutcome( 'POST /glossary-entries/import-file', 404, 'glotpress_glossary_not_found', $response );
	}

	/**
	 * @dataProvider data_unreadable_files
	 *
	 * @param string $csv The file contents.
	 */
	public function test_importing_an_unusable_file_fails( $csv ) {
		list( , $glossary ) = $this->glossary();
		$admin              = $this->factory->user->create_admin();

		$response = $this->import( $admin, $glossary->id, $csv );

		$this->assertOutcome( 'POST /glossary-entries/import', 422, 'glotpress_import_failed', $response );

		$response = $this->import_file( $admin, $glossary->id, $csv );

		$this->assertOutcome( 'POST /glossary-entries/import-file', 422, 'glotpress_import_failed', $response );
		$this->assertSame( 0, $this->count_entries() );
	}

	public function data_unreadable_files() {
		return array(
			'empty'          => array( '' ),
			'another locale' => array( "en,fr,pos,description\nword,mot,noun,\n" ),
		);
	}

	public function test_anyone_exports_a_whole_glossary_without_pagination() {
		list( , $glossary ) = $this->glossary();
		foreach ( range( 'l', 'a' ) as $term ) {
			$this->entry( $glossary, $term, $term );
		}

		$response = $this->export( 'export', $glossary->id );

		$this->assertOutcome( 'GET /glossary-entries/export', 200, '', $response );
		$this->assertSame( range( 'a', 'l' ), array_column( $response['body'], 'term' ) );
		$this->assertArrayNotHasKey( 'last_edited_by', $response['body'][0] );
	}

	public function test_an_empty_glossary_exports_an_empty_list() {
		list( , $glossary ) = $this->glossary();

		$response = $this->export( 'export', $glossary->id );

		$this->assertOutcome( 'GET /glossary-entries/export', 200, '', $response );
		$this->assertSame( array(), $response['body'] );
	}

	public function test_a_project_glossary_names_its_download() {
		list( $set, $glossary ) = $this->glossary();

		$response = $this->export( 'export-file', $glossary->id );

		$this->assertOutcome( 'GET /glossary-entries/export-file', 200, '', $response );
		$this->assertSame( 'csv', $response['body']['format'] );
		$this->assertSame( "{$set->project->slug}-de-glossary.csv", $response['body']['filename'] );
		$this->assertStringStartsWith( 'http', $response['body']['url'] );
		$this->assertStringEndsWith( "/glotpress/projects/{$set->project->path}/de/{$set->slug}/glossary/-export", $response['body']['url'] );
	}

	public function test_a_locale_glossary_names_its_download() {
		list( , $glossary ) = $this->glossary( 'de', 0 );

		$response = $this->export( 'export-file', $glossary->id );

		$this->assertOutcome( 'GET /glossary-entries/export-file', 200, '', $response );
		$this->assertSame( 'de-glossary.csv', $response['body']['filename'] );
		$this->assertStringEndsWith( '/glotpress/languages/de/default/glossary/-export', $response['body']['url'] );
	}

	public function test_exporting_a_missing_glossary_is_not_found() {
		$response = $this->export( 'export', 999999 );

		$this->assertOutcome( 'GET /glossary-entries/export', 404, 'glotpress_glossary_not_found', $response );

		$response = $this->export( 'export-file', 999999 );

		$this->assertOutcome( 'GET /glossary-entries/export-file', 404, 'glotpress_glossary_not_found', $response );
	}

	public function test_exporting_requires_the_glossary() {
		$response = $this->request( 'GET /glossary-entries/export' );

		$this->assertOutcome( 'GET /glossary-entries/export', 400, 'rest_missing_callback_param', $response );
	}

	private function glossary( $locale = 'de', $project_id = null ) {
		if ( null === $project_id ) {
			$set = $this->factory->translation_set->create_with_project( array( 'locale' => $locale ) );
		} else {
			$set = $this->factory->translation_set->create(
				array(
					'locale'     => $locale,
					'project_id' => $project_id,
				)
			);
			$set->save( array( 'project_id' => $project_id ) );
		}

		return array( $set, GP::$glossary->create_and_select( array( 'translation_set_id' => $set->id ) ) );
	}

	private function entry( $glossary, $term, $translation, $part = 'noun' ) {
		return GP::$glossary_entry->create_and_select(
			array(
				'glossary_id'    => $glossary->id,
				'term'           => $term,
				'translation'    => $translation,
				'part_of_speech' => $part,
				'last_edited_by' => 1,
			)
		);
	}

	private function unprivileged_users( $set ) {
		return array(
			$this->factory->user->create(),
			$this->user_with_permission( 'write', 'project', $set->project_id ),
		);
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

	private function count_entries() {
		global $wpdb;

		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->gp_glossary_entries}" );
	}

	private function entries( $query ) {
		return $this->request( 'GET /glossary-entries', array( 'query' => $query ) );
	}

	private function create( $user, $body ) {
		return $this->request(
			'POST /glossary-entries',
			array(
				'as'   => $user,
				'json' => $body,
			)
		);
	}

	private function update( $user, $id, $body ) {
		return $this->request(
			"PATCH /glossary-entries/{$id}",
			array(
				'as'   => $user,
				'json' => $body,
			)
		);
	}

	private function delete_entry( $user, $id ) {
		return $this->request( "DELETE /glossary-entries/{$id}", array( 'as' => $user ) );
	}

	private function import( $user, $glossary_id, $csv ) {
		return $this->request(
			'POST /glossary-entries/import',
			array(
				'as'   => $user,
				'json' => array(
					'glossary_id' => (int) $glossary_id,
					'content'     => $csv,
				),
			)
		);
	}

	private function import_file( $user, $glossary_id, $csv ) {
		return $this->request(
			'POST /glossary-entries/import-file',
			array(
				'as'   => $user,
				'form' => array( 'glossary_id' => (string) $glossary_id ),
				'file' => array(
					'name'    => 'glossary.csv',
					'content' => $csv,
				),
			)
		);
	}

	private function export( $route, $glossary_id ) {
		return $this->request( "GET /glossary-entries/{$route}", array( 'query' => array( 'glossary_id' => (string) $glossary_id ) ) );
	}
}
