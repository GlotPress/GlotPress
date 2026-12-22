<?php
/**
 * Feature tests for the translation endpoints.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

/**
 * @group rest-feature
 */
class GP_Test_REST_Feature_Translations extends GP_UnitTestCase_REST_Feature {

	public function test_anyone_lists_the_translations_of_a_set_ordered_by_id() {
		$set    = $this->set();
		$author = $this->factory->user->create();
		$first  = $this->translation( $set, array( 'user_id' => $author ) );
		$second = $this->translation( $set );
		$this->translation( $this->set() );
		$this->translation( $set, array(), array( 'status' => '-obsolete' ) );

		$response = $this->listing( $set->id );

		$this->assertOutcome( 'GET /translations', 200, '', $response );
		$this->assertSame( array( (int) $first->id, (int) $second->id ), array_column( $response['body'], 'id' ) );
		$this->assertSame( 2, $response['headers']['X-WP-Total'] );
		$row = $response['body'][0];
		$this->assertSame( array( 'id', 'user_login', 'display_name', 'user_nicename' ), array_keys( $row['user'] ) );
		$this->assertSame( "{$first->original_id}-{$first->id}", $row['row_id'] );
		$this->assertNull( $response['body'][1]['user'] );
		$this->assertNull( $row['plural'] );
		$this->assertNull( $row['warnings'] );
		$this->assertArrayHasKey( 'self', $row['_links'] );
	}

	/**
	 * @dataProvider data_statuses
	 *
	 * @param string $status The status.
	 */
	public function test_the_status_filter( $status ) {
		$set = $this->set();
		foreach ( array_keys( $this->data_statuses() ) as $other ) {
			$this->translation( $set, array( 'status' => $other ) );
		}

		$response = $this->listing( $set->id, array( 'status' => $status ) );

		$this->assertOutcome( 'GET /translations', 200, '', $response );
		$this->assertSame( array( $status ), array_column( $response['body'], 'status' ) );
	}

	public function data_statuses() {
		$cases = array();

		foreach ( array( 'current', 'waiting', 'rejected', 'fuzzy', 'old', 'changesrequested' ) as $status ) {
			$cases[ $status ] = array( $status );
		}

		return $cases;
	}

	/**
	 * @dataProvider data_filters
	 *
	 * @param array $query    The query.
	 * @param array $expected The originals that match.
	 */
	public function test_each_filter_narrows_the_list( $query, $expected ) {
		global $wpdb;

		$set   = $this->set();
		$house = $this->translation(
			$set,
			array( 'translation_0' => 'Haus' ),
			array(
				'singular'   => 'house needle',
				'priority'   => 1,
				'context'    => 'ctx',
				'references' => 'file.php:1',
			)
		);
		$this->translation(
			$set,
			array(
				'translation_0' => 'needle Baum',
				'warnings'      => array( array( 'length' => 'Too long' ) ),
			),
			array(
				'singular' => 'tree',
				'plural'   => 'trees',
				'comment'  => 'note',
				'priority' => -1,
			)
		);
		// Creation always stamps the current time.
		$wpdb->update( $wpdb->gp_translations, array( 'date_added' => '2020-01-01 00:00:00' ), array( 'id' => $house->id ) );

		$response = $this->listing( $set->id, $query );

		$this->assertOutcome( 'GET /translations', 200, '', $response );
		$this->assertSame( $expected, array_column( $response['body'], 'singular' ) );
		$this->assertSame( count( $expected ), $response['headers']['X-WP-Total'] );
	}

	public function data_filters() {
		$both  = array( 'house needle', 'tree' );
		$house = array( 'house needle' );
		$tree  = array( 'tree' );

		return array(
			'term, default scope'  => array( array( 'term' => 'needle' ), $both ),
			'scope any context'    => array(
				array(
					'term'       => 'ctx',
					'term_scope' => 'any',
				),
				$house,
			),
			'scope originals'      => array(
				array(
					'term'       => 'needle',
					'term_scope' => 'originals',
				),
				$house,
			),
			'scope translations'   => array(
				array(
					'term'       => 'needle',
					'term_scope' => 'translations',
				),
				$tree,
			),
			'scope context'        => array(
				array(
					'term'       => 'ctx',
					'term_scope' => 'context',
				),
				$house,
			),
			'scope references'     => array(
				array(
					'term'       => 'file.php',
					'term_scope' => 'references',
				),
				$house,
			),
			'scope both'           => array(
				array(
					'term'       => 'needle',
					'term_scope' => 'both',
				),
				$both,
			),
			'scope both, context'  => array(
				array(
					'term'       => 'ctx',
					'term_scope' => 'both',
				),
				array(),
			),
			'one priority'         => array( array( 'priority' => array( '1' ) ), $house ),
			'several priorities'   => array( array( 'priority' => array( '1', '-1' ) ), $both ),
			'normal priority'      => array( array( 'priority' => array( '0' ) ), array() ),
			'with warnings'        => array( array( 'warnings' => 'true' ), $tree ),
			'without warnings'     => array( array( 'warnings' => 'false' ), $house ),
			'with context'         => array( array( 'with_context' => 'true' ), $house ),
			'with comment'         => array( array( 'with_comment' => 'true' ), $tree ),
			'with plural'          => array( array( 'with_plural' => 'true' ), $tree ),
			'with_plural false'    => array( array( 'with_plural' => 'false' ), $both ),
			'added after'          => array( array( 'before_date_added' => '2021-01-01 00:00:00' ), $tree ),
		);
	}

	public function test_the_original_filter() {
		$set = $this->set();
		$one = $this->translation( $set );
		$this->translation( $set );

		$response = $this->listing( $set->id, array( 'original_id' => (string) $one->original_id ) );

		$this->assertOutcome( 'GET /translations', 200, '', $response );
		$this->assertSame( array( (int) $one->id ), array_column( $response['body'], 'id' ) );
	}

	public function test_the_user_filter_selects_by_the_creator() {
		$set      = $this->set();
		$author   = $this->factory->user->create();
		$modifier = $this->factory->user->create();
		$row      = $this->translation(
			$set,
			array(
				'user_id'               => $author,
				'user_id_last_modified' => $modifier,
			)
		);
		$this->translation( $set );
		$this->assertSame( (int) $modifier, (int) GP::$translation->get( $row->id )->user_id_last_modified );

		$response = $this->listing( $set->id, array( 'user_id' => (string) $author ) );

		$this->assertOutcome( 'GET /translations', 200, '', $response );
		$this->assertSame( array( (int) $row->id ), array_column( $response['body'], 'id' ) );

		$response = $this->listing( $set->id, array( 'user_id' => (string) $modifier ) );

		$this->assertOutcome( 'GET /translations', 200, '', $response );
		$this->assertSame( array(), $response['body'] );
	}

	/**
	 * @dataProvider data_readers
	 *
	 * @param string $caller Who asks.
	 * @param int    $total  How many rows they see.
	 */
	public function test_translations_of_hidden_originals_are_listed_for_writers_only( $caller, $total ) {
		$set = $this->set();
		$this->translation( $set );
		$this->translation( $set, array(), array( 'priority' => -2 ) );
		$users = array(
			'anonymous' => null,
			'plain'     => $this->factory->user->create(),
			'validator' => $this->validator_of( $set ),
			'writer'    => $this->writer_of( $set ),
		);

		$response = $this->listing( $set->id, array(), $users[ $caller ] );

		$this->assertOutcome( 'GET /translations', 200, '', $response );
		$this->assertCount( $total, $response['body'] );
		$this->assertSame( $total, $response['headers']['X-WP-Total'] );
	}

	public function data_readers() {
		return array(
			'anonymous' => array( 'anonymous', 1 ),
			'plain'     => array( 'plain', 1 ),
			'validator' => array( 'validator', 1 ),
			'writer'    => array( 'writer', 2 ),
		);
	}

	public function test_the_list_is_paginated() {
		$set = $this->set();
		$this->translation( $set );
		$second = $this->translation( $set );

		$response = $this->listing(
			$set->id,
			array(
				'per_page' => '1',
				'page'     => '2',
			)
		);

		$this->assertOutcome( 'GET /translations', 200, '', $response );
		$this->assertSame( array( (int) $second->id ), array_column( $response['body'], 'id' ) );
		$this->assertSame( 2, $response['headers']['X-WP-TotalPages'] );
		$this->assertStringContainsString( 'translation_set_id=' . $set->id, $response['headers']['Link'] );
		$this->assertStringContainsString( 'rel="prev"', $response['headers']['Link'] );
	}

	/**
	 * @dataProvider data_query_filters
	 *
	 * @param string $hook The legacy filter that hides the translation.
	 */
	public function test_the_editor_query_filters_apply_to_the_list_and_the_item( $hook ) {
		$set    = $this->set();
		$kept   = $this->translation( $set );
		$hidden = $this->translation( $set );
		$this->hide_translation( $hook, $hidden->id );

		$response = $this->listing( $set->id );

		$this->assertOutcome( 'GET /translations', 200, '', $response );
		$this->assertSame( array( (int) $kept->id ), array_column( $response['body'], 'id' ) );
		if ( 'gp_for_translation_rows' !== $hook ) {
			$this->assertSame( 1, $response['headers']['X-WP-Total'] );
		}

		$response = $this->request( "GET /translations/{$hidden->id}" );

		$this->assertOutcome( 'GET /translations/{id}', 404, 'glotpress_translation_not_found', $response );

		$response = $this->request( "GET /translations/{$kept->id}" );

		$this->assertOutcome( 'GET /translations/{id}', 200, '', $response );
		$this->assertSame( 'waiting', $response['body']['status'] );
	}

	public function data_query_filters() {
		return array(
			'where'   => array( 'gp_for_translation_where' ),
			'clauses' => array( 'gp_for_translation_clauses' ),
			'rows'    => array( 'gp_for_translation_rows' ),
		);
	}

	public function test_a_site_can_close_the_public_reads() {
		$set = $this->set();
		$row = $this->translation( $set );
		add_filter( 'gp_rest_read_permission', '__return_false' );
		$reads = array(
			"/translations?{$set->id}"              => array( 'translation_set_id' => (string) $set->id ),
			"/translations/{$row->id}"              => array(),
			"/projects/{$set->project_id}/strings" => array( 'locale' => 'de' ),
			'/glossaries'                           => array(),
			'/glossary-entries'                     => array( 'glossary_id' => '1' ),
		);
		$user  = $this->factory->user->create();

		foreach ( $reads as $path => $query ) {
			$path     = strtok( $path, '?' );
			$response = $this->request( "GET {$path}", array( 'query' => $query ) );

			$this->assertSame( 401, $response['status'], $path );
			$this->assertSame( 'rest_forbidden', $response['body']['code'] );

			$response = $this->request(
				"GET {$path}",
				array(
					'query' => $query,
					'as'    => $user,
				)
			);

			$this->assertSame( 403, $response['status'], $path );
			$this->assertSame( 'glotpress_forbidden', $response['body']['code'] );
		}
	}

	public function test_listing_requires_a_set() {
		$response = $this->request( 'GET /translations' );

		$this->assertOutcome( 'GET /translations', 400, 'rest_missing_callback_param', $response );
	}

	public function test_listing_refuses_page_with_offset() {
		$response = $this->listing(
			$this->set()->id,
			array(
				'page'   => '1',
				'offset' => '1',
			)
		);

		$this->assertOutcome( 'GET /translations', 400, 'glotpress_invalid_pagination', $response );
	}

	/**
	 * @dataProvider data_invalid_queries
	 *
	 * @param array $query The query.
	 */
	public function test_listing_refuses_an_invalid_argument( $query ) {
		$response = $this->listing( $this->set()->id, $query );

		$this->assertOutcome( 'GET /translations', 400, 'rest_invalid_param', $response );
	}

	public function data_invalid_queries() {
		return array(
			'set zero'          => array( array( 'translation_set_id' => '0' ) ),
			'unknown status'    => array( array( 'status' => 'done' ) ),
			'unknown scope'     => array( array( 'term_scope' => 'all' ) ),
			'unknown priority'  => array( array( 'priority' => array( '5' ) ) ),
			'warnings not bool' => array( array( 'warnings' => 'maybe' ) ),
			'original zero'     => array( array( 'original_id' => '0' ) ),
			'user not a number' => array( array( 'user_id' => 'me' ) ),
			'per_page too high' => array( array( 'per_page' => '101' ) ),
		);
	}

	public function test_listing_a_missing_set_is_not_found() {
		$response = $this->listing( 999999 );

		$this->assertOutcome( 'GET /translations', 404, 'glotpress_translation_set_not_found', $response );
	}

	public function test_anyone_reads_one_translation() {
		$set = $this->set();
		$row = $this->translation( $set );

		$response = $this->request( "GET /translations/{$row->id}" );

		$this->assertOutcome( 'GET /translations/{id}', 200, '', $response );
		$this->assertSame( (int) $row->id, $response['body']['id'] );
		foreach ( array( 'self', 'collection', 'up', 'original' ) as $rel ) {
			$this->assertArrayHasKey( $rel, $response['body']['_links'] );
		}
	}

	public function test_a_writer_reads_a_translation_of_a_hidden_original() {
		$set = $this->set();
		$row = $this->translation( $set, array(), array( 'priority' => -2 ) );

		$response = $this->request( "GET /translations/{$row->id}", array( 'as' => $this->writer_of( $set ) ) );

		$this->assertOutcome( 'GET /translations/{id}', 200, '', $response );
		$this->assertSame( array( 'gp-priority: hidden' ), $response['body']['flags'] );
	}

	public function test_a_missing_or_hidden_translation_is_not_found() {
		$set    = $this->set();
		$hidden = $this->translation( $set, array(), array( 'priority' => -2 ) );
		$reads  = array(
			array( 999999, array() ),
			array( $hidden->id, array() ),
			array( $hidden->id, array( 'as' => $this->factory->user->create() ) ),
		);

		foreach ( $reads as list( $id, $args ) ) {
			$response = $this->request( "GET /translations/{$id}", $args );

			$this->assertOutcome( 'GET /translations/{id}', 404, 'glotpress_translation_not_found', $response );
		}
	}

	public function test_a_non_numeric_id_matches_no_route() {
		$response = $this->request( 'GET /translations/abc' );

		$this->assertOutcome( 'GET /translations/{id}', 404, 'rest_no_route', $response );
	}

	public function test_any_user_suggests_a_translation() {
		$set      = $this->set();
		$original = $this->original( $set );
		$user     = $this->factory->user->create();

		$response = $this->submit( $user, $set, $original, array( 'Hallo' ) );

		$this->assertOutcome( 'POST /translations', 201, '', $response );
		$this->assertSame( 'waiting', $response['body']['status'] );
		$this->assertSame( array( 'Hallo', null ), $response['body']['translations'] );
		$this->assertSame( $user, $response['body']['user_id'] );
		$this->assertStringEndsWith( '/translations/' . $response['body']['id'], $response['headers']['Location'] );
		$this->assertSame( 'Hallo', GP::$translation->get( $response['body']['id'] )->translation_0 );
	}

	/**
	 * @dataProvider data_approvers
	 *
	 * @param string $caller `admin` or `validator`.
	 */
	public function test_an_approver_submits_a_current_translation_that_supersedes( $caller ) {
		$set      = $this->set();
		$previous = $this->translation( $set, array( 'status' => 'current' ) );
		$user     = 'admin' === $caller ? $this->factory->user->create_admin() : $this->validator_of( $set );

		$response = $this->submit( $user, $set, GP::$original->get( $previous->original_id ), array( 'Neu' ), array( 'status' => 'current' ) );

		$this->assertOutcome( 'POST /translations', 201, '', $response );
		$this->assertSame( 'current', $response['body']['status'] );
		$this->assertSame( 'old', GP::$translation->get( $previous->id )->status );
	}

	public function data_approvers() {
		return array(
			'admin'     => array( 'admin' ),
			'validator' => array( 'validator' ),
		);
	}

	public function test_every_plural_form_is_stored() {
		$set      = $this->factory->translation_set->create_with_project( array( 'locale' => 'pl' ) );
		$original = $this->original(
			$set,
			array(
				'singular' => '%d file',
				'plural'   => '%d files',
			)
		);

		$response = $this->submit( $this->factory->user->create(), $set, $original, array( '%d plik', '%d pliki', '%d plikow' ) );

		$this->assertOutcome( 'POST /translations', 201, '', $response );
		$this->assertSame( array( '%d plik', '%d pliki', '%d plikow' ), $response['body']['translations'] );
	}

	public function test_content_the_author_withdrew_may_be_suggested_again() {
		$set  = $this->set();
		$user = $this->factory->user->create();
		$row  = $this->translation(
			$set,
			array(
				'status'                => 'rejected',
				'user_id'               => $user,
				'user_id_last_modified' => $user,
				'translation_0'         => 'Hallo',
			)
		);

		$response = $this->submit( $user, $set, GP::$original->get( $row->original_id ), array( 'Hallo' ) );

		$this->assertOutcome( 'POST /translations', 201, '', $response );
	}

	/**
	 * @dataProvider data_missing_arguments
	 *
	 * @param string $missing The argument left out.
	 */
	public function test_submitting_requires_each_argument( $missing ) {
		$set  = $this->set();
		$body = array(
			'original_id'        => (int) $this->original( $set )->id,
			'translation_set_id' => (int) $set->id,
			'translations'       => array( 'Hallo' ),
		);
		unset( $body[ $missing ] );

		$response = $this->post( $this->factory->user->create(), $body );

		$this->assertOutcome( 'POST /translations', 400, 'rest_missing_callback_param', $response );
		$this->assertSame( 0, $this->count_translations() );
	}

	public function data_missing_arguments() {
		return array(
			'original_id'        => array( 'original_id' ),
			'translation_set_id' => array( 'translation_set_id' ),
			'translations'       => array( 'translations' ),
		);
	}

	/**
	 * @dataProvider data_invalid_submissions
	 *
	 * @param array $values Values merged over a valid submission.
	 */
	public function test_submitting_refuses_an_invalid_argument( $values ) {
		$set = $this->set();

		$response = $this->post(
			$this->factory->user->create(),
			$values + array(
				'original_id'        => (int) $this->original( $set )->id,
				'translation_set_id' => (int) $set->id,
				'translations'       => array( 'Hallo' ),
			)
		);

		$this->assertOutcome( 'POST /translations', 400, 'rest_invalid_param', $response );
		$this->assertSame( 0, $this->count_translations() );
	}

	public function data_invalid_submissions() {
		return array(
			'original zero'      => array( array( 'original_id' => 0 ) ),
			'set not a number'   => array( array( 'translation_set_id' => 'x' ) ),
			'no forms'           => array( array( 'translations' => array() ) ),
			'every form empty'   => array( array( 'translations' => array( '', ' ' ) ) ),
			'too many forms'     => array( array( 'translations' => array( 'a', 'b', 'c' ) ) ),
			'forms not strings'  => array( array( 'translations' => array( array( 'a' ) ) ) ),
			'status not allowed' => array( array( 'status' => 'fuzzy' ) ),
		);
	}

	public function test_an_original_of_another_project_is_refused() {
		$set = $this->set();

		$response = $this->submit( $this->factory->user->create(), $set, $this->original( $this->set() ), array( 'Hallo' ) );

		$this->assertOutcome( 'POST /translations', 400, 'rest_invalid_param', $response );
		$this->assertSame( 0, $this->count_translations() );
	}

	public function test_a_writer_suggests_a_translation_of_a_hidden_original() {
		$set      = $this->set();
		$original = $this->original( $set, array( 'priority' => -2 ) );

		$response = $this->submit( $this->writer_of( $set ), $set, $original, array( 'Hallo' ) );

		$this->assertOutcome( 'POST /translations', 201, '', $response );
		$this->assertSame( -2, $response['body']['priority'] );
		$this->assertSame( 1, $this->count_translations() );
	}

	public function test_submitting_while_another_request_holds_the_lock_is_a_storage_failure() {
		$set      = $this->set();
		$original = $this->original( $set );
		$user     = $this->factory->user->create();

		$response = $this->with_busy_lock(
			function () use ( $user, $set, $original ) {
				return $this->submit( $user, $set, $original, array( 'Hallo' ) );
			}
		);

		$this->assertOutcome( 'POST /translations', 500, 'glotpress_translation_storage_failed', $response );
		$this->assertSame( 0, $this->count_translations() );
	}

	public function test_submitting_requires_a_login() {
		$set = $this->set();

		$response = $this->submit( null, $set, $this->original( $set ), array( 'Hallo' ) );

		$this->assertOutcome( 'POST /translations', 401, 'rest_forbidden', $response );
		$this->assertSame( 0, $this->count_translations() );
	}

	public function test_submitting_needs_the_edit_right() {
		$set  = $this->set();
		$deny = static function ( $verdict, $args ) {
			return 'edit' === $args['action'] ? false : $verdict;
		};
		add_filter( 'gp_pre_can_user', $deny, 1, 2 );

		$response = $this->submit( $this->factory->user->create(), $set, $this->original( $set ), array( 'Hallo' ) );

		remove_filter( 'gp_pre_can_user', $deny, 1 );
		$this->assertOutcome( 'POST /translations', 403, 'glotpress_forbidden', $response );
		$this->assertSame( 0, $this->count_translations() );
	}

	/**
	 * @dataProvider data_non_approvers
	 *
	 * @param string $caller `plain` or `writer`.
	 */
	public function test_submitting_as_current_needs_the_approve_right( $caller ) {
		$set  = $this->set();
		$user = 'writer' === $caller ? $this->writer_of( $set ) : $this->factory->user->create();

		$response = $this->submit( $user, $set, $this->original( $set ), array( 'Hallo' ), array( 'status' => 'current' ) );

		$this->assertOutcome( 'POST /translations', 403, 'glotpress_forbidden', $response );
		$this->assertSame( 0, $this->count_translations() );
	}

	public function data_non_approvers() {
		return array(
			'plain user'     => array( 'plain' ),
			'project writer' => array( 'writer' ),
		);
	}

	public function test_submitting_to_a_missing_set_is_not_found() {
		$response = $this->post(
			$this->factory->user->create(),
			array(
				'original_id'        => (int) $this->original( $this->set() )->id,
				'translation_set_id' => 999999,
				'translations'       => array( 'Hallo' ),
			)
		);

		$this->assertOutcome( 'POST /translations', 404, 'glotpress_translation_set_not_found', $response );
	}

	public function test_submitting_for_a_missing_or_hidden_original_is_not_found() {
		$set       = $this->set();
		$user      = $this->factory->user->create();
		$originals = array(
			999999,
			$this->original( $set, array( 'priority' => -2 ) )->id,
			$this->original( $this->set(), array( 'priority' => -2 ) )->id,
		);

		foreach ( $originals as $original_id ) {
			$response = $this->post(
				$user,
				array(
					'original_id'        => (int) $original_id,
					'translation_set_id' => (int) $set->id,
					'translations'       => array( 'Hallo' ),
				)
			);

			$this->assertOutcome( 'POST /translations', 404, 'glotpress_original_not_found', $response );
		}
		$this->assertSame( 0, $this->count_translations() );
	}

	/**
	 * @dataProvider data_duplicates
	 *
	 * @param string $existing The status of the existing row.
	 * @param string $status   The submitted status.
	 */
	public function test_submitting_identical_content_conflicts( $existing, $status ) {
		$set = $this->set();
		$row = $this->translation(
			$set,
			array(
				'status'        => $existing,
				'translation_0' => 'Hallo',
			)
		);

		$response = $this->submit( $this->factory->user->create_admin(), $set, GP::$original->get( $row->original_id ), array( 'Hallo' ), array( 'status' => $status ) );

		$this->assertOutcome( 'POST /translations', 409, 'glotpress_duplicate_translation', $response );
		$this->assertSame( 1, $this->count_translations() );
	}

	public function data_duplicates() {
		return array(
			'current'           => array( 'current', 'current' ),
			'waiting'           => array( 'waiting', 'waiting' ),
			'fuzzy'             => array( 'fuzzy', 'waiting' ),
			'rejected'          => array( 'rejected', 'waiting' ),
			'changes requested' => array( 'changesrequested', 'waiting' ),
		);
	}

	public function test_a_translation_failing_the_checks_is_refused() {
		$set = $this->set();

		$response = $this->submit( $this->factory->user->create(), $set, $this->original( $set, array( 'singular' => 'Hi %s' ) ), array( '%s %s %d' ) );

		$this->assertOutcome( 'POST /translations', 422, 'glotpress_invalid_translation', $response );
		$this->assertNotEmpty( $response['body']['data']['messages'] );
		$this->assertSame( 0, $this->count_translations() );
	}

	public function test_submitting_reports_a_storage_failure() {
		$set      = $this->set();
		$original = $this->original( $set );
		$user     = $this->factory->user->create();
		$this->application_password( $user );

		$response = $this->with_failing_queries(
			'/^\s*INSERT INTO\s+`?\w*gp_translations\b/',
			function () use ( $user, $set, $original ) {
				return $this->submit( $user, $set, $original, array( 'Hallo' ) );
			}
		);

		$this->assertOutcome( 'POST /translations', 500, 'glotpress_translation_storage_failed', $response );
		$this->assertSame( 0, $this->count_translations() );
	}

	/**
	 * @dataProvider data_judgements
	 *
	 * @param string $status The status.
	 */
	public function test_a_validator_moves_a_translation_to_each_status( $status ) {
		$set       = $this->set();
		$row       = $this->translation( $set, array( 'status' => 'waiting' === $status ? 'fuzzy' : 'waiting' ) );
		$validator = $this->validator_of( $set );

		$response = $this->update( $validator, $row->id, array( 'status' => $status ) );

		$this->assertOutcome( 'PATCH /translations/{id}', 200, '', $response );
		$this->assertSame( $status, $response['body']['status'] );
		$this->assertSame( $status, GP::$translation->get( $row->id )->status );
		$this->assertSame( $validator, $response['body']['user_last_modified']['id'] );
	}

	public function data_judgements() {
		$cases = array();

		foreach ( array( 'current', 'waiting', 'rejected', 'fuzzy', 'changesrequested' ) as $status ) {
			$cases[ $status ] = array( $status );
		}

		return $cases;
	}

	public function test_approving_supersedes_the_current_translation() {
		$set      = $this->set();
		$previous = $this->translation( $set, array( 'status' => 'current' ) );
		$row      = $this->factory->translation->create(
			array(
				'original_id'        => $previous->original_id,
				'translation_set_id' => $set->id,
				'status'             => 'waiting',
			)
		);

		$response = $this->update( $this->factory->user->create_admin(), $row->id, array( 'status' => 'current' ) );

		$this->assertOutcome( 'PATCH /translations/{id}', 200, '', $response );
		$this->assertSame( 'old', GP::$translation->get( $previous->id )->status );
	}

	/**
	 * @dataProvider data_author_moves
	 *
	 * @param string $status The status.
	 */
	public function test_the_author_manages_an_own_waiting_translation( $status ) {
		$user = $this->factory->user->create();
		$row  = $this->translation( $this->set(), array( 'user_id' => $user ) );

		$response = $this->update( $user, $row->id, array( 'status' => $status ) );

		$this->assertOutcome( 'PATCH /translations/{id}', 200, '', $response );
		$this->assertSame( $status, GP::$translation->get( $row->id )->status );
	}

	public function data_author_moves() {
		return array(
			'withdraw' => array( 'rejected' ),
			'fuzzy'    => array( 'fuzzy' ),
		);
	}

	public function test_updating_requires_a_status() {
		$row = $this->translation( $this->set() );

		$response = $this->update( $this->factory->user->create_admin(), $row->id, array() );

		$this->assertOutcome( 'PATCH /translations/{id}', 400, 'rest_missing_callback_param', $response );
	}

	/**
	 * @dataProvider data_invalid_updates
	 *
	 * @param array $body The body.
	 */
	public function test_updating_refuses_an_invalid_argument( $body ) {
		$row = $this->translation( $this->set() );

		$response = $this->update( $this->factory->user->create_admin(), $row->id, $body );

		$this->assertOutcome( 'PATCH /translations/{id}', 400, 'rest_invalid_param', $response );
		$this->assertSame( 'waiting', GP::$translation->get( $row->id )->status );
	}

	public function data_invalid_updates() {
		return array(
			'old'          => array( array( 'status' => 'old' ) ),
			'unknown'      => array( array( 'status' => 'done' ) ),
			'translations' => array(
				array(
					'status'       => 'current',
					'translations' => array( 'x' ),
				),
			),
		);
	}

	public function test_updating_requires_a_login() {
		$row = $this->translation( $this->set() );

		$response = $this->request( "PATCH /translations/{$row->id}", array( 'json' => array( 'status' => 'current' ) ) );

		$this->assertOutcome( 'PATCH /translations/{id}', 401, 'rest_forbidden', $response );
		$this->assertSame( 'waiting', GP::$translation->get( $row->id )->status );
	}

	/**
	 * @dataProvider data_refused_moves
	 *
	 * @param string $caller `plain`, `writer` or `author`.
	 * @param string $from   The status of the row.
	 * @param string $status The requested status.
	 */
	public function test_updating_needs_the_right_for_the_move( $caller, $from, $status ) {
		$set    = $this->set();
		$author = $this->factory->user->create();
		$row    = $this->translation(
			$set,
			array(
				'user_id' => $author,
				'status'  => $from,
			)
		);
		$users  = array(
			'plain'  => $this->factory->user->create(),
			'writer' => $this->writer_of( $set ),
			'author' => $author,
		);

		$response = $this->update( $users[ $caller ], $row->id, array( 'status' => $status ) );

		$this->assertOutcome( 'PATCH /translations/{id}', 403, 'glotpress_forbidden', $response );
		$this->assertSame( $from, GP::$translation->get( $row->id )->status );
	}

	public function data_refused_moves() {
		return array(
			'plain user rejects'          => array( 'plain', 'waiting', 'rejected' ),
			'plain user flags'            => array( 'plain', 'waiting', 'fuzzy' ),
			'writer approves'             => array( 'writer', 'waiting', 'current' ),
			'author approves'             => array( 'author', 'waiting', 'current' ),
			'author requests changes'     => array( 'author', 'waiting', 'changesrequested' ),
			'author flags a current row'  => array( 'author', 'current', 'fuzzy' ),
		);
	}

	public function test_updating_a_missing_or_hidden_translation_is_not_found() {
		$set    = $this->set();
		$hidden = $this->translation( $set, array(), array( 'priority' => -2 ) );
		$writes = array(
			array( $this->factory->user->create_admin(), 999999 ),
			array( $this->factory->user->create(), $hidden->id ),
		);

		foreach ( $writes as list( $user, $id ) ) {
			$response = $this->update( $user, $id, array( 'status' => 'rejected' ) );

			$this->assertOutcome( 'PATCH /translations/{id}', 404, 'glotpress_translation_not_found', $response );
		}
		$this->assertSame( 'waiting', GP::$translation->get( $hidden->id )->status );
	}

	public function test_approving_a_translation_failing_the_checks_is_refused() {
		$set = $this->set();
		$row = $this->translation( $set, array( 'translation_0' => '%s %s %d' ), array( 'singular' => 'Hi %s' ) );

		$response = $this->update( $this->factory->user->create_admin(), $row->id, array( 'status' => 'current' ) );

		$this->assertOutcome( 'PATCH /translations/{id}', 422, 'glotpress_invalid_translation', $response );
		$this->assertNotEmpty( $response['body']['data']['messages'] );
		$this->assertSame( 'waiting', GP::$translation->get( $row->id )->status );
	}

	/**
	 * @dataProvider data_failing_moves
	 *
	 * @param string $status The requested status.
	 */
	public function test_updating_reports_a_storage_failure( $status ) {
		$row   = $this->translation( $this->set() );
		$admin = $this->factory->user->create_admin();
		$this->application_password( $admin );

		$response = $this->with_failing_queries(
			'/^\s*UPDATE\s+`?\w*gp_translations\b/',
			function () use ( $admin, $row, $status ) {
				return $this->update( $admin, $row->id, array( 'status' => $status ) );
			}
		);

		$this->assertOutcome( 'PATCH /translations/{id}', 500, 'glotpress_translation_storage_failed', $response );
		$this->assertSame( 'waiting', GP::$translation->get( $row->id )->status );
	}

	public function data_failing_moves() {
		return array(
			'approve' => array( 'current' ),
			'reject'  => array( 'rejected' ),
		);
	}

	/**
	 * @dataProvider data_actions
	 *
	 * @param string $action The action.
	 * @param string $status The resulting status.
	 */
	public function test_a_batch_applies_each_action_to_every_id_form( $action, $status ) {
		$set = $this->set();
		$one = $this->translation( $set );
		$two = $this->translation( $set );
		$six = $this->translation( $set );

		$response = $this->batch(
			$this->validator_of( $set ),
			$set,
			$action,
			array( (int) $one->id, (string) $two->id, "{$six->original_id}-{$six->id}" )
		);

		$this->assertOutcome( 'POST /translations/batch', 200, '', $response );
		$this->assertSame( $action, $response['body']['action'] );
		$this->assertSame( (int) $set->id, $response['body']['translation_set_id'] );
		$this->assertSame( array( 'ok', 'ok', 'ok' ), array_column( $response['body']['results'], 'result' ) );
		$this->assertSame( array( $status, $status, $status ), array_column( $response['body']['results'], 'status' ) );
		foreach ( array( $one, $two, $six ) as $row ) {
			$this->assertSame( $status, GP::$translation->get( $row->id )->status );
		}
	}

	public function data_actions() {
		return array(
			'approve'          => array( 'approve', 'current' ),
			'reject'           => array( 'reject', 'rejected' ),
			'changesrequested' => array( 'changesrequested', 'changesrequested' ),
			'fuzzy'            => array( 'fuzzy', 'fuzzy' ),
		);
	}

	public function test_a_batch_reports_every_id_it_leaves_alone() {
		$set     = $this->set();
		$foreign = $this->translation( $this->set() );
		$broken  = $this->translation( $set, array( 'translation_0' => '%s %s %d' ), array( 'singular' => 'Hi %s' ) );

		$response = $this->batch(
			$this->factory->user->create_admin(),
			$set,
			'approve',
			array( (int) $foreign->id, (int) $broken->id, 999999, 'nonsense', "{$broken->original_id}-" )
		);

		$this->assertOutcome( 'POST /translations/batch', 200, '', $response );
		$this->assertSame( array( 'out_of_scope', 'refused', 'not_found', 'invalid', 'not_found' ), array_column( $response['body']['results'], 'result' ) );
		$this->assertSame( 'waiting', GP::$translation->get( $foreign->id )->status );
		$this->assertSame( 'waiting', GP::$translation->get( $broken->id )->status );
	}

	public function test_a_batch_does_not_disclose_hidden_records_to_a_validator() {
		$set    = $this->set();
		$hidden = $this->translation( $set, array(), array( 'priority' => -2 ) );

		$response = $this->batch( $this->validator_of( $set ), $set, 'reject', array( (int) $hidden->id ) );

		$this->assertOutcome( 'POST /translations/batch', 200, '', $response );
		$this->assertSame( 'not_found', $response['body']['results'][0]['result'] );
		$this->assertArrayNotHasKey( 'row_id', $response['body']['results'][0] );
		$this->assertSame( 'waiting', GP::$translation->get( $hidden->id )->status );
	}

	public function test_a_batch_reports_a_transition_that_failed_without_errors() {
		$set = $this->set();
		$row = $this->translation( $set );
		add_filter( 'gp_pre_can_set_translation_status', '__return_false' );

		$response = $this->batch( $this->factory->user->create_admin(), $set, 'reject', array( (int) $row->id ) );

		remove_filter( 'gp_pre_can_set_translation_status', '__return_false' );
		$this->assertOutcome( 'POST /translations/batch', 200, '', $response );
		$this->assertSame( 'error', $response['body']['results'][0]['result'] );
		$this->assertSame( 'waiting', GP::$translation->get( $row->id )->status );
	}

	public function test_a_batch_copies_untranslated_originals() {
		$set        = $this->set();
		$open       = $this->original( $set, array( 'singular' => 'Open' ) );
		$translated = $this->translation( $set );
		$foreign    = $this->original( $this->set() );

		$response = $this->batch(
			$this->factory->user->create_admin(),
			$set,
			'copy-original',
			array( "{$open->id}-", "{$translated->original_id}-", "{$foreign->id}-", '999999-' )
		);

		$this->assertOutcome( 'POST /translations/batch', 200, '', $response );
		$results = $response['body']['results'];
		$this->assertSame( array( 'copied', 'skipped', 'out_of_scope', 'not_found' ), array_column( $results, 'result' ) );
		$this->assertSame( 'current', $results[0]['status'] );
		$this->assertSame( 'Open', GP::$translation->get( $results[0]['translation_id'] )->translation_0 );
	}

	public function test_a_batch_reports_a_copy_that_could_not_be_made() {
		$set  = $this->set();
		$open = $this->original( $set );
		$fail = static function ( $errors ) {
			$errors->add(
				'feature_test',
				static function () {
					return 'Refused';
				}
			);
		};
		$fail( GP::$translation_errors );

		$response = $this->batch( $this->factory->user->create_admin(), $set, 'copy-original', array( "{$open->id}-" ) );

		GP::$translation_errors->remove( 'feature_test' );
		$this->assertOutcome( 'POST /translations/batch', 200, '', $response );
		$this->assertSame( 'failed', $response['body']['results'][0]['result'] );
		$this->assertSame( 0, $this->count_translations() );
	}

	/**
	 * @dataProvider data_mismatched_row_actions
	 *
	 * @param string $action The action.
	 */
	public function test_a_batch_row_id_whose_parts_do_not_match_is_not_found( $action ) {
		$set   = $this->set();
		$row   = $this->translation( $set );
		$other = $this->original( $set );

		$response = $this->batch( $this->factory->user->create_admin(), $set, $action, array( "{$other->id}-{$row->id}" ) );

		$this->assertOutcome( 'POST /translations/batch', 200, '', $response );
		$this->assertSame( 'not_found', $response['body']['results'][0]['result'] );
		$this->assertSame( 'waiting', GP::$translation->get( $row->id )->status );
		$this->assertSame( 1, $this->count_translations() );
	}

	public function data_mismatched_row_actions() {
		return array(
			'approve'       => array( 'approve' ),
			'reject'        => array( 'reject' ),
			'copy-original' => array( 'copy-original' ),
		);
	}

	public function test_a_batch_copy_that_cannot_get_the_lock_is_an_error() {
		$set   = $this->set();
		$open  = $this->original( $set );
		$admin = $this->factory->user->create_admin();

		$response = $this->with_busy_lock(
			function () use ( $admin, $set, $open ) {
				return $this->batch( $admin, $set, 'copy-original', array( "{$open->id}-" ) );
			}
		);

		$this->assertOutcome( 'POST /translations/batch', 200, '', $response );
		$this->assertSame( 'error', $response['body']['results'][0]['result'] );
		$this->assertSame( 0, $this->count_translations() );
	}

	public function test_a_batch_accepts_a_hundred_ids() {
		$response = $this->batch( $this->factory->user->create_admin(), $this->set(), 'reject', range( 900001, 900100 ) );

		$this->assertOutcome( 'POST /translations/batch', 200, '', $response );
		$this->assertCount( 100, $response['body']['results'] );
	}

	/**
	 * @dataProvider data_missing_batch_arguments
	 *
	 * @param string $missing The argument left out.
	 */
	public function test_a_batch_requires_each_argument( $missing ) {
		$body = array(
			'translation_set_id' => (int) $this->set()->id,
			'action'             => 'reject',
			'ids'                => array( 1 ),
		);
		unset( $body[ $missing ] );

		$response = $this->post_batch( $this->factory->user->create_admin(), $body );

		$this->assertOutcome( 'POST /translations/batch', 400, 'rest_missing_callback_param', $response );
	}

	public function data_missing_batch_arguments() {
		return array(
			'translation_set_id' => array( 'translation_set_id' ),
			'action'             => array( 'action' ),
			'ids'                => array( 'ids' ),
		);
	}

	/**
	 * @dataProvider data_invalid_batches
	 *
	 * @param array $values Values merged over a valid batch.
	 */
	public function test_a_batch_refuses_an_invalid_argument( $values ) {
		$set = $this->set();
		$row = $this->translation( $set );

		$response = $this->post_batch(
			$this->factory->user->create_admin(),
			$values + array(
				'translation_set_id' => (int) $set->id,
				'action'             => 'reject',
				'ids'                => array( (int) $row->id ),
			)
		);

		$this->assertOutcome( 'POST /translations/batch', 400, 'rest_invalid_param', $response );
		$this->assertSame( 'waiting', GP::$translation->get( $row->id )->status );
	}

	public function data_invalid_batches() {
		return array(
			'no ids'         => array( array( 'ids' => array() ) ),
			'101 ids'        => array( array( 'ids' => range( 1, 101 ) ) ),
			'unknown action' => array( array( 'action' => 'set-priority' ) ),
			'set zero'       => array( array( 'translation_set_id' => 0 ) ),
		);
	}

	public function test_a_batch_requires_a_login() {
		$set = $this->set();
		$row = $this->translation( $set );

		$response = $this->batch( null, $set, 'reject', array( (int) $row->id ) );

		$this->assertOutcome( 'POST /translations/batch', 401, 'rest_forbidden', $response );
		$this->assertSame( 'waiting', GP::$translation->get( $row->id )->status );
	}

	public function test_a_batch_needs_the_approve_right() {
		$set    = $this->set();
		$author = $this->factory->user->create();
		$row    = $this->translation( $set, array( 'user_id' => $author ) );

		foreach ( array( $author, $this->writer_of( $set ), $this->validator_of( $this->set() ) ) as $user ) {
			$response = $this->batch( $user, $set, 'reject', array( (int) $row->id ) );

			$this->assertOutcome( 'POST /translations/batch', 403, 'glotpress_forbidden', $response );
		}
		$this->assertSame( 'waiting', GP::$translation->get( $row->id )->status );
	}

	public function test_a_batch_on_a_missing_set_is_not_found() {
		$response = $this->post_batch(
			$this->factory->user->create_admin(),
			array(
				'translation_set_id' => 999999,
				'action'             => 'reject',
				'ids'                => array( 1 ),
			)
		);

		$this->assertOutcome( 'POST /translations/batch', 404, 'glotpress_translation_set_not_found', $response );
	}

	/**
	 * @dataProvider data_warning_discarders
	 *
	 * @param string $caller `author` or `validator`.
	 */
	public function test_a_warning_is_discarded_from_every_form( $caller ) {
		$set    = $this->set();
		$author = $this->factory->user->create();
		$row    = $this->warned( $set, array( 'user_id' => $author ) );
		$user   = 'author' === $caller ? $author : $this->validator_of( $set );
		$fired  = did_action( 'gp_warning_discarded' );

		$response = $this->discard( $user, $row->id, 'length' );

		$this->assertOutcome( 'DELETE /translations/{id}/warnings/{key}', 200, '', $response );
		$this->assertStringNotContainsString( 'length', wp_json_encode( $response['body']['warnings'] ) );
		$this->assertStringContainsString( 'tags', wp_json_encode( $response['body']['warnings'] ) );
		$this->assertStringNotContainsString( 'length', wp_json_encode( GP::$translation->get( $row->id )->warnings ) );
		$this->assertSame( $fired + 1, did_action( 'gp_warning_discarded' ) );

		$response = $this->discard( $user, $row->id, 'tags' );

		$this->assertOutcome( 'DELETE /translations/{id}/warnings/{key}', 200, '', $response );
		$this->assertNull( $response['body']['warnings'] );
	}

	public function data_warning_discarders() {
		return array(
			'author'    => array( 'author' ),
			'validator' => array( 'validator' ),
		);
	}

	public function test_discarding_requires_a_login() {
		$row = $this->warned( $this->set() );

		$response = $this->discard( null, $row->id, 'length' );

		$this->assertOutcome( 'DELETE /translations/{id}/warnings/{key}', 401, 'rest_forbidden', $response );
		$this->assertNotEmpty( GP::$translation->get( $row->id )->warnings );
	}

	public function test_discarding_needs_the_right() {
		$set    = $this->set();
		$author = $this->factory->user->create();
		$other  = $this->warned( $set );
		$own    = $this->warned(
			$set,
			array(
				'user_id' => $author,
				'status'  => 'current',
			)
		);
		$tries  = array(
			array( $this->factory->user->create(), $other ),
			array( $this->writer_of( $set ), $other ),
			array( $author, $own ),
		);

		foreach ( $tries as list( $user, $row ) ) {
			$response = $this->discard( $user, $row->id, 'length' );

			$this->assertOutcome( 'DELETE /translations/{id}/warnings/{key}', 403, 'glotpress_forbidden', $response );
			$this->assertNotEmpty( GP::$translation->get( $row->id )->warnings );
		}
	}

	public function test_discarding_on_a_missing_or_hidden_translation_is_not_found() {
		$hidden = $this->warned( $this->set(), array(), array( 'priority' => -2 ) );
		$tries  = array(
			array( $this->factory->user->create_admin(), 999999 ),
			array( $this->factory->user->create(), $hidden->id ),
		);

		foreach ( $tries as list( $user, $id ) ) {
			$response = $this->discard( $user, $id, 'length' );

			$this->assertOutcome( 'DELETE /translations/{id}/warnings/{key}', 404, 'glotpress_translation_not_found', $response );
		}
	}

	public function test_discarding_an_absent_warning_is_not_found() {
		$row = $this->warned( $this->set() );

		$response = $this->discard( $this->factory->user->create_admin(), $row->id, 'placeholders' );

		$this->assertOutcome( 'DELETE /translations/{id}/warnings/{key}', 404, 'glotpress_warning_not_found', $response );
	}

	public function test_discarding_reports_a_storage_failure() {
		$row   = $this->warned( $this->set() );
		$admin = $this->factory->user->create_admin();
		$this->application_password( $admin );

		$response = $this->with_failing_queries(
			'/^\s*UPDATE\s+`?\w*gp_translations\b/',
			function () use ( $admin, $row ) {
				return $this->discard( $admin, $row->id, 'length' );
			}
		);

		$this->assertOutcome( 'DELETE /translations/{id}/warnings/{key}', 500, 'glotpress_translation_storage_failed', $response );
		$this->assertStringContainsString( 'length', wp_json_encode( GP::$translation->get( $row->id )->warnings ) );
	}

	/**
	 * @dataProvider data_approvers
	 *
	 * @param string $caller `admin` or `validator`.
	 */
	public function test_an_approver_deletes_a_translation( $caller ) {
		$set  = $this->set();
		$row  = $this->translation( $set, array( 'status' => 'current' ) );
		$user = 'admin' === $caller ? $this->factory->user->create_admin() : $this->validator_of( $set );
		$this->assertSame( 1, (int) $set->current_count() );
		$fired = did_action( 'gp_translation_deleted' );

		$response = $this->delete_translation( $user, $row->id );

		$this->assertOutcome( 'DELETE /translations/{id}', 204, '', $response );
		$this->assertSame( 0, $this->count_translations() );
		$this->assertSame( 0, (int) GP::$translation_set->get( $set->id )->current_count() );
		$this->assertSame( $fired + 1, did_action( 'gp_translation_deleted' ) );
	}

	public function test_deleting_requires_a_login() {
		$row = $this->translation( $this->set() );

		$response = $this->request( "DELETE /translations/{$row->id}" );

		$this->assertOutcome( 'DELETE /translations/{id}', 401, 'rest_forbidden', $response );
		$this->assertSame( 1, $this->count_translations() );
	}

	public function test_deleting_needs_the_approve_right() {
		$set    = $this->set();
		$author = $this->factory->user->create();
		$row    = $this->translation( $set, array( 'user_id' => $author ) );

		foreach ( array( $author, $this->factory->user->create(), $this->writer_of( $set ) ) as $user ) {
			$response = $this->delete_translation( $user, $row->id );

			$this->assertOutcome( 'DELETE /translations/{id}', 403, 'glotpress_forbidden', $response );
		}
		$this->assertSame( 1, $this->count_translations() );
	}

	public function test_deleting_a_missing_or_hidden_translation_is_not_found() {
		$set    = $this->set();
		$hidden = $this->translation( $set, array(), array( 'priority' => -2 ) );
		$tries  = array(
			array( $this->factory->user->create_admin(), 999999 ),
			array( $this->validator_of( $set ), $hidden->id ),
		);

		foreach ( $tries as list( $user, $id ) ) {
			$response = $this->delete_translation( $user, $id );

			$this->assertOutcome( 'DELETE /translations/{id}', 404, 'glotpress_translation_not_found', $response );
		}
		$this->assertSame( 1, $this->count_translations() );
	}

	public function test_deleting_reports_a_storage_failure() {
		$row   = $this->translation( $this->set() );
		$admin = $this->factory->user->create_admin();
		$this->application_password( $admin );

		$response = $this->with_failing_queries(
			'/^\s*DELETE FROM\s+`?\w*gp_translations\b/',
			function () use ( $admin, $row ) {
				return $this->delete_translation( $admin, $row->id );
			}
		);

		$this->assertOutcome( 'DELETE /translations/{id}', 500, 'glotpress_translation_storage_failed', $response );
		$this->assertSame( 1, $this->count_translations() );
	}

	private function set() {
		return $this->factory->translation_set->create_with_project( array( 'locale' => 'de' ) );
	}

	private function writer_of( $set ) {
		return $this->user_with_permission( 'write', 'project', $set->project_id );
	}

	private function original( $set, $args = array() ) {
		return $this->factory->original->create( $args + array( 'project_id' => $set->project_id ) );
	}

	private function translation( $set, $args = array(), $original_args = array() ) {
		return $this->factory->translation->create(
			$args + array(
				'original_id'        => $this->original( $set, $original_args )->id,
				'translation_set_id' => $set->id,
				'status'             => 'waiting',
			)
		);
	}

	private function warned( $set, $args = array(), $original_args = array() ) {
		return $this->translation(
			$set,
			$args + array(
				'warnings' => array(
					array(
						'length' => 'Too long',
						'tags'   => 'Tags differ',
					),
					array( 'length' => 'Too long' ),
				),
			),
			$original_args
		);
	}

	private function hide_translation( $hook, $id ) {
		$id = (int) $id;
		add_filter(
			$hook,
			static function ( $value ) use ( $hook, $id ) {
				if ( 'gp_for_translation_where' === $hook ) {
					$value[] = "t.id <> {$id}";
				} elseif ( 'gp_for_translation_clauses' === $hook ) {
					$value['where'] .= " AND t.id <> {$id}";
				} else {
					$value = array_filter(
						$value,
						static function ( $row ) use ( $id ) {
							return (int) $row->id !== $id;
						}
					);
				}

				return $value;
			}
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

	private function count_translations() {
		global $wpdb;

		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->gp_translations}" );
	}

	private function listing( $set_id, $query = array(), $user = null ) {
		return $this->request(
			'GET /translations',
			array(
				'as'    => $user,
				'query' => $query + array( 'translation_set_id' => (string) $set_id ),
			)
		);
	}

	private function post( $user, $body ) {
		return $this->request(
			'POST /translations',
			array(
				'as'   => $user,
				'json' => $body,
			)
		);
	}

	private function submit( $user, $set, $original, $forms, $extra = array() ) {
		return $this->post(
			$user,
			$extra + array(
				'original_id'        => (int) $original->id,
				'translation_set_id' => (int) $set->id,
				'translations'       => $forms,
			)
		);
	}

	private function update( $user, $id, $body ) {
		return $this->request(
			"PATCH /translations/{$id}",
			array(
				'as'   => $user,
				'json' => $body,
			)
		);
	}

	private function post_batch( $user, $body ) {
		return $this->request(
			'POST /translations/batch',
			array(
				'as'   => $user,
				'json' => $body,
			)
		);
	}

	private function batch( $user, $set, $action, $ids ) {
		return $this->post_batch(
			$user,
			array(
				'translation_set_id' => (int) $set->id,
				'action'             => $action,
				'ids'                => $ids,
			)
		);
	}

	private function discard( $user, $id, $key ) {
		return $this->request( "DELETE /translations/{$id}/warnings/{$key}", array( 'as' => $user ) );
	}

	private function delete_translation( $user, $id ) {
		return $this->request( "DELETE /translations/{$id}", array( 'as' => $user ) );
	}
}
