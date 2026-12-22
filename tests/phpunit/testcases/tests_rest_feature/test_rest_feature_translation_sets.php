<?php
/**
 * Feature tests for the translation sets endpoints.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

/**
 * @group rest-feature
 */
class GP_Test_REST_Feature_Translation_Sets extends GP_UnitTestCase_REST_Feature {

	private function project( $args = array() ) {
		return $this->factory->project->create( $args );
	}

	private function set_for( $project_id, $locale = 'de', $args = array() ) {
		return $this->factory->translation_set->create(
			$args + array(
				'project_id' => $project_id,
				'locale'     => $locale,
				'name'       => 'Set ' . $locale,
				'slug'       => 'default',
			)
		);
	}

	private function original( $project_id, $singular, $args = array() ) {
		return $this->factory->original->create(
			$args + array(
				'project_id' => $project_id,
				'singular'   => $singular,
				'status'     => '+active',
			)
		);
	}

	private function translation( $set, $original, $status, $text, $args = array() ) {
		return $this->factory->translation->create(
			$args + array(
				'translation_set_id' => $set->id,
				'original_id'        => $original->id,
				'status'             => $status,
				'translation_0'      => $text,
			)
		);
	}

	/**
	 * A project with a German set and one untranslated original, `Hello world`.
	 */
	private function fixture() {
		$project  = $this->project();
		$set      = $this->set_for( $project->id );
		$original = $this->original( $project->id, 'Hello world' );

		return array( $project, $set, $original );
	}

	private function admin() {
		return $this->factory->user->create_admin();
	}

	private function count_rows( $table ) {
		global $wpdb;

		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	private function po( $entries ) {
		$content = '';
		foreach ( $entries as $msgid => $msgstr ) {
			$content .= 'msgid "' . $msgid . "\"\nmsgstr \"" . $msgstr . "\"\n\n";
		}

		return $content;
	}

	private function translations_of( $set ) {
		$rows = array();
		foreach ( GP::$translation->find_many( array( 'translation_set_id' => $set->id ) ) as $translation ) {
			$rows[ $translation->translation_0 ] = $translation->status;
		}

		return $rows;
	}

	// GET /translation-sets.

	public function test_lists_sets_ordered_by_project_then_name() {
		$first  = $this->project();
		$second = $this->project();
		$this->set_for( $second->id, 'de', array( 'name' => 'Alpha' ) );
		$this->set_for( $first->id, 'fr', array( 'name' => 'Zulu' ) );
		$this->set_for( $first->id, 'de', array( 'name' => 'Beta' ) );

		$response = $this->request( 'GET /translation-sets' );

		$this->assertOutcome( 'GET /translation-sets', 200, '', $response );
		$this->assertSame( array( 'Beta', 'Zulu', 'Alpha' ), wp_list_pluck( $response['body'], 'name' ) );
		$this->assertSame( 3, $response['headers']['X-WP-Total'] );
	}

	/**
	 * @dataProvider data_filters
	 */
	public function test_filters_the_sets( $query, $expected ) {
		$first  = $this->project();
		$second = $this->project();
		$this->set_for( $first->id, 'de', array( 'name' => 'A' ) );
		$this->set_for( $first->id, 'de', array( 'name' => 'B', 'slug' => 'formal' ) );
		$this->set_for( $second->id, 'fr', array( 'name' => 'C' ) );
		if ( isset( $query['project_id'] ) ) {
			$query['project_id'] = (string) $first->id;
		}

		$response = $this->request( 'GET /translation-sets', array( 'query' => $query ) );

		$this->assertOutcome( 'GET /translation-sets', 200, '', $response );
		$this->assertSame( $expected, wp_list_pluck( $response['body'], 'name' ) );
	}

	public function data_filters() {
		return array(
			'project' => array( array( 'project_id' => 'first' ), array( 'A', 'B' ) ),
			'locale'  => array( array( 'locale' => 'fr' ), array( 'C' ) ),
			'slug'    => array( array( 'slug' => 'formal' ), array( 'B' ) ),
			'all'     => array( array( 'project_id' => 'first', 'locale' => 'de', 'slug' => 'default' ), array( 'A' ) ),
			'nothing' => array( array( 'slug' => 'missing' ), array() ),
		);
	}

	public function test_paginates_the_sets() {
		$project = $this->project();
		foreach ( array( 'de', 'fr', 'es' ) as $locale ) {
			$this->set_for( $project->id, $locale );
		}

		$response = $this->request( 'GET /translation-sets', array( 'query' => array( 'per_page' => '1', 'page' => '2', 'project_id' => (string) $project->id ) ) );

		$this->assertOutcome( 'GET /translation-sets', 200, '', $response );
		$this->assertSame( array( 'Set es' ), wp_list_pluck( $response['body'], 'name' ) );
		$this->assertSame( 3, $response['headers']['X-WP-Total'] );
		$this->assertSame( 3, $response['headers']['X-WP-TotalPages'] );
		$this->assertStringContainsString( 'rel="prev"', $response['headers']['Link'] );
		$this->assertStringContainsString( 'project_id=' . $project->id, $response['headers']['Link'] );
	}

	public function test_list_refuses_an_unknown_locale() {
		$response = $this->request( 'GET /translation-sets', array( 'query' => array( 'locale' => 'nope' ) ) );

		$this->assertOutcome( 'GET /translation-sets', 400, 'glotpress_invalid_locale', $response );
	}

	public function test_list_refuses_page_with_offset() {
		$response = $this->request( 'GET /translation-sets', array( 'query' => array( 'page' => '1', 'offset' => '0' ) ) );

		$this->assertOutcome( 'GET /translation-sets', 400, 'glotpress_invalid_pagination', $response );
	}

	/**
	 * @dataProvider data_invalid_list_arguments
	 */
	public function test_list_refuses_invalid_arguments( $query ) {
		$response = $this->request( 'GET /translation-sets', array( 'query' => $query ) );

		$this->assertOutcome( 'GET /translation-sets', 400, 'rest_invalid_param', $response );
	}

	public function data_invalid_list_arguments() {
		return array(
			array( array( 'project_id' => '0' ) ),
			array( array( 'project_id' => 'abc' ) ),
			array( array( 'per_page' => '101' ) ),
			array( array( 'page' => '0' ) ),
			array( array( 'slug' => array( 'a' ) ) ),
		);
	}

	// GET /translation-sets/{id}.

	/**
	 * @dataProvider data_count_viewers
	 */
	public function test_reads_a_set_with_the_counts_the_caller_may_see( $viewer, $all, $current, $percent ) {
		list( $project, $set, $original ) = $this->fixture();
		$hidden = $this->original( $project->id, 'Secret', array( 'priority' => -2 ) );
		$other  = $this->original( $project->id, 'Waiting' );
		$this->translation( $set, $original, 'current', 'Hallo' );
		$this->translation( $set, $hidden, 'current', 'Geheim' );
		$this->translation( $set, $other, 'waiting', 'Warten' );

		$args = array();
		if ( 'writer' === $viewer ) {
			$args['as'] = $this->user_with_permission( 'write', 'project', $project->id );
		} elseif ( 'admin' === $viewer ) {
			$args['as'] = $this->admin();
		} elseif ( 'plain' === $viewer ) {
			$args['as'] = $this->factory->user->create();
		}

		$response = $this->request( 'GET /translation-sets/' . $set->id, $args );

		$this->assertOutcome( 'GET /translation-sets/{id}', 200, '', $response );
		$body = $response['body'];
		$this->assertSame( $all, $body['all_count'] );
		$this->assertSame( $current, $body['current_count'] );
		$this->assertSame( $percent, $body['percent_translated'] );
		$this->assertSame( 1, $body['waiting_count'] );
		$this->assertSame( 0, $body['untranslated_count'] );
		$this->assertSame( 0, $body['fuzzy_count'] );
		$this->assertSame( 0, $body['warnings_count'] );
		$this->assertSame( 0, $body['changesrequested_count'] );
		$this->assertSame( 'de_DE', $body['wp_locale'] );
		$this->assertIsString( $body['last_modified'] );
		$this->assertSame( rest_url( 'glotpress/v1/projects/' . $project->id ), $body['_links']['up'][0]['href'] );
	}

	public function data_count_viewers() {
		return array(
			'anonymous' => array( 'anonymous', 2, 1, 50 ),
			'plain'     => array( 'plain', 2, 1, 50 ),
			'writer'    => array( 'writer', 3, 2, 66 ),
			'admin'     => array( 'admin', 3, 2, 66 ),
		);
	}

	public function test_a_set_without_translations_has_no_last_modified_date() {
		list( , $set ) = $this->fixture();

		$response = $this->request( 'GET /translation-sets/' . $set->id );

		$this->assertOutcome( 'GET /translation-sets/{id}', 200, '', $response );
		$this->assertNull( $response['body']['last_modified'] );
		$this->assertSame( 1, $response['body']['untranslated_count'] );
	}

	public function test_reading_a_missing_set_is_refused() {
		$response = $this->request( 'GET /translation-sets/999999' );

		$this->assertOutcome( 'GET /translation-sets/{id}', 404, 'glotpress_translation_set_not_found', $response );
	}

	public function test_a_non_numeric_set_id_matches_no_route() {
		$response = $this->request( 'GET /translation-sets/abc' );

		$this->assertOutcome( 'GET /translation-sets/{id}', 404, 'rest_no_route', $response );
	}

	// POST /translation-sets.

	public function test_a_writer_creates_a_set_with_the_defaults() {
		$project = $this->project();
		$writer  = $this->user_with_permission( 'write', 'project', $project->id );

		$response = $this->request( 'POST /translation-sets', array( 'as' => $writer, 'json' => array( 'project_id' => (int) $project->id, 'locale' => 'de' ) ) );

		$this->assertOutcome( 'POST /translation-sets', 201, '', $response );
		$this->assertSame( rest_url( 'glotpress/v1/translation-sets/' . $response['body']['id'] ), $response['headers']['Location'] );
		$this->assertSame( 'German', $response['body']['name'] );
		$this->assertSame( 'default', $response['body']['slug'] );
		$this->assertSame( 0, $response['body']['current_count'] );
		$this->assertNull( $response['body']['last_modified'] );
		$this->assertSame( 'de', GP::$translation_set->get( $response['body']['id'] )->locale );
	}

	public function test_an_admin_creates_a_second_set_of_a_locale_with_name_and_slug() {
		list( $project ) = $this->fixture();

		$response = $this->request(
			'POST /translation-sets',
			array(
				'as'   => $this->admin(),
				'json' => array( 'project_id' => (int) $project->id, 'locale' => 'de', 'name' => 'Formal', 'slug' => 'formal' ),
			)
		);

		$this->assertOutcome( 'POST /translation-sets', 201, '', $response );
		$this->assertSame( 'Formal', $response['body']['name'] );
		$this->assertSame( 'formal', $response['body']['slug'] );
		$this->assertSame( 2, $this->count_rows( 'gp_translation_sets' ) );
	}

	/**
	 * @dataProvider data_missing_create_arguments
	 */
	public function test_creating_without_a_required_argument_is_refused( $missing ) {
		$project = $this->project();
		$json    = array( 'project_id' => (int) $project->id, 'locale' => 'de' );
		unset( $json[ $missing ] );

		$response = $this->request( 'POST /translation-sets', array( 'as' => $this->admin(), 'json' => $json ) );

		$this->assertSame( 0, $this->count_rows( 'gp_translation_sets' ) );
		$this->assertOutcome( 'POST /translation-sets', 400, 'rest_missing_callback_param', $response );
	}

	public function data_missing_create_arguments() {
		return array( array( 'project_id' ), array( 'locale' ) );
	}

	public function test_creating_with_an_unknown_locale_is_refused() {
		$project = $this->project();

		$response = $this->request( 'POST /translation-sets', array( 'as' => $this->admin(), 'json' => array( 'project_id' => (int) $project->id, 'locale' => 'nope' ) ) );

		$this->assertOutcome( 'POST /translation-sets', 400, 'glotpress_invalid_locale', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_translation_sets' ) );
	}

	/**
	 * @dataProvider data_invalid_create_arguments
	 */
	public function test_creating_with_an_invalid_argument_is_refused( $json ) {
		$project = $this->project();

		$response = $this->request( 'POST /translation-sets', array( 'as' => $this->admin(), 'json' => $json + array( 'project_id' => (int) $project->id, 'locale' => 'de' ) ) );

		$this->assertOutcome( 'POST /translation-sets', 400, 'rest_invalid_param', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_translation_sets' ) );
	}

	public function data_invalid_create_arguments() {
		return array(
			'project zero' => array( array( 'project_id' => 0 ) ),
			'project word' => array( array( 'project_id' => 'abc' ) ),
			'name array'   => array( array( 'name' => array( 'a' ) ) ),
			'slug array'   => array( array( 'slug' => array( 'a' ) ) ),
			'locale array' => array( array( 'locale' => array( 'de' ) ) ),
		);
	}

	public function test_anonymous_callers_cannot_create_a_set() {
		$project = $this->project();

		$response = $this->request( 'POST /translation-sets', array( 'json' => array( 'project_id' => (int) $project->id, 'locale' => 'de' ) ) );

		$this->assertOutcome( 'POST /translation-sets', 401, 'rest_forbidden', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_translation_sets' ) );
	}

	public function test_creating_a_set_without_the_write_right_is_refused() {
		$project = $this->project();
		$writer  = $this->user_with_permission( 'write', 'project', $this->project()->id );

		$response = $this->request( 'POST /translation-sets', array( 'as' => $writer, 'json' => array( 'project_id' => (int) $project->id, 'locale' => 'de' ) ) );

		$this->assertOutcome( 'POST /translation-sets', 403, 'glotpress_forbidden', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_translation_sets' ) );
	}

	public function test_creating_a_set_of_a_missing_project_is_refused() {
		$response = $this->request( 'POST /translation-sets', array( 'as' => $this->admin(), 'json' => array( 'project_id' => 999999, 'locale' => 'de' ) ) );

		$this->assertOutcome( 'POST /translation-sets', 404, 'glotpress_project_not_found', $response );
	}

	public function test_creating_a_duplicate_set_is_refused() {
		list( $project ) = $this->fixture();

		$response = $this->request( 'POST /translation-sets', array( 'as' => $this->admin(), 'json' => array( 'project_id' => (int) $project->id, 'locale' => 'de' ) ) );

		$this->assertOutcome( 'POST /translation-sets', 409, 'glotpress_duplicate_translation_set', $response );
		$this->assertSame( 1, $this->count_rows( 'gp_translation_sets' ) );
	}

	public function test_a_storage_failure_on_create_is_reported() {
		$project = $this->project();
		$admin   = $this->admin();

		$response = $this->with_failing_queries(
			'/^\s*INSERT INTO\s+`?\w*gp_translation_sets\b/i',
			function () use ( $admin, $project ) {
				return $this->request( 'POST /translation-sets', array( 'as' => $admin, 'json' => array( 'project_id' => (int) $project->id, 'locale' => 'de' ) ) );
			}
		);

		$this->assertOutcome( 'POST /translation-sets', 500, 'glotpress_translation_set_storage_failed', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_translation_sets' ) );
	}

	// PATCH /translation-sets/{id}.

	public function test_a_writer_renames_a_set_and_keeps_the_rest() {
		list( $project, $set ) = $this->fixture();
		$writer                = $this->user_with_permission( 'write', 'project', $project->id );

		$response = $this->request( 'PATCH /translation-sets/' . $set->id, array( 'as' => $writer, 'json' => array( 'name' => 'Deutsch' ) ) );

		$this->assertOutcome( 'PATCH /translation-sets/{id}', 200, '', $response );
		$stored = GP::$translation_set->get( $set->id );
		$this->assertSame( 'Deutsch', $stored->name );
		$this->assertSame( 'default', $stored->slug );
	}

	public function test_an_admin_changes_the_slug_but_never_the_project_or_locale() {
		list( $project, $set ) = $this->fixture();

		$response = $this->request(
			'PATCH /translation-sets/' . $set->id,
			array(
				'as'   => $this->admin(),
				'json' => array( 'slug' => 'formal', 'locale' => 'fr', 'project_id' => (int) $this->project()->id ),
			)
		);

		$this->assertOutcome( 'PATCH /translation-sets/{id}', 200, '', $response );
		$stored = GP::$translation_set->get( $set->id );
		$this->assertSame( 'formal', $stored->slug );
		$this->assertSame( 'Set de', $stored->name );
		$this->assertSame( 'de', $stored->locale );
		$this->assertSame( (int) $project->id, (int) $stored->project_id );
	}

	/**
	 * @dataProvider data_invalid_updates
	 */
	public function test_updating_with_an_invalid_argument_is_refused( $json ) {
		list( , $set ) = $this->fixture();

		$response = $this->request( 'PATCH /translation-sets/' . $set->id, array( 'as' => $this->admin(), 'json' => $json ) );

		$this->assertOutcome( 'PATCH /translation-sets/{id}', 400, 'rest_invalid_param', $response );
		$this->assertSame( 'Set de', GP::$translation_set->get( $set->id )->name );
	}

	public function data_invalid_updates() {
		return array(
			'name array' => array( array( 'name' => array( 'a' ) ) ),
			'slug array' => array( array( 'slug' => array( 'a' ) ) ),
		);
	}

	public function test_anonymous_callers_cannot_update_a_set() {
		list( , $set ) = $this->fixture();

		$response = $this->request( 'PATCH /translation-sets/' . $set->id, array( 'json' => array( 'name' => 'New' ) ) );

		$this->assertOutcome( 'PATCH /translation-sets/{id}', 401, 'rest_forbidden', $response );
		$this->assertSame( 'Set de', GP::$translation_set->get( $set->id )->name );
	}

	public function test_validators_cannot_update_a_set() {
		list( , $set ) = $this->fixture();

		$response = $this->request( 'PATCH /translation-sets/' . $set->id, array( 'as' => $this->validator_of( $set ), 'json' => array( 'name' => 'New' ) ) );

		$this->assertOutcome( 'PATCH /translation-sets/{id}', 403, 'glotpress_forbidden', $response );
		$this->assertSame( 'Set de', GP::$translation_set->get( $set->id )->name );
	}

	public function test_updating_a_missing_set_is_refused() {
		$response = $this->request( 'PATCH /translation-sets/999999', array( 'as' => $this->admin(), 'json' => array( 'name' => 'X' ) ) );

		$this->assertOutcome( 'PATCH /translation-sets/{id}', 404, 'glotpress_translation_set_not_found', $response );
	}

	/**
	 * The set of a locale glossary belongs to no project.
	 *
	 * @dataProvider data_locale_glossary_changes
	 */
	public function test_a_locale_glossary_set_is_readable_but_cannot_be_updated( $json ) {
		$set = $this->set_for( 0, 'de' );

		$read     = $this->request( 'GET /translation-sets/' . $set->id );
		$this->assertOutcome( 'GET /translation-sets/{id}', 200, '', $read );
		$response = $this->request( 'PATCH /translation-sets/' . $set->id, array( 'as' => $this->admin(), 'json' => $json ) );

		$this->assertOutcome( 'PATCH /translation-sets/{id}', 400, 'rest_invalid_param', $response );
		$stored = GP::$translation_set->get( $set->id );
		$this->assertSame( 'Set de', $stored->name );
		$this->assertSame( 'default', $stored->slug );
	}

	public function data_locale_glossary_changes() {
		return array(
			'name' => array( array( 'name' => 'X' ) ),
			'slug' => array( array( 'slug' => 'x' ) ),
		);
	}

	public function test_taking_the_slug_of_another_set_is_refused() {
		list( $project ) = $this->fixture();
		$formal          = $this->set_for( $project->id, 'de', array( 'slug' => 'formal' ) );

		$response = $this->request( 'PATCH /translation-sets/' . $formal->id, array( 'as' => $this->admin(), 'json' => array( 'slug' => 'default' ) ) );

		$this->assertOutcome( 'PATCH /translation-sets/{id}', 409, 'glotpress_duplicate_translation_set', $response );
		$this->assertSame( 'formal', GP::$translation_set->get( $formal->id )->slug );
	}

	/**
	 * A name change and a slug change are stored by different code.
	 *
	 * @dataProvider data_stored_updates
	 */
	public function test_a_storage_failure_on_update_is_reported( $json ) {
		list( , $set ) = $this->fixture();
		$admin         = $this->admin();

		$response = $this->with_failing_queries(
			'/^\s*UPDATE\s+`?\w*gp_translation_sets\b/i',
			function () use ( $admin, $set, $json ) {
				return $this->request( 'PATCH /translation-sets/' . $set->id, array( 'as' => $admin, 'json' => $json ) );
			}
		);

		$this->assertOutcome( 'PATCH /translation-sets/{id}', 500, 'glotpress_translation_set_storage_failed', $response );
	}

	public function data_stored_updates() {
		return array(
			'name' => array( array( 'name' => 'New' ) ),
			'slug' => array( array( 'slug' => 'formal' ) ),
		);
	}

	public function test_creating_while_the_lock_is_taken_is_reported() {
		$project = $this->project();
		$admin   = $this->admin();

		$response = $this->with_a_taken_lock(
			function () use ( $admin, $project ) {
				return $this->request( 'POST /translation-sets', array( 'as' => $admin, 'json' => array( 'project_id' => (int) $project->id, 'locale' => 'de' ) ) );
			}
		);

		$this->assertOutcome( 'POST /translation-sets', 500, 'glotpress_translation_set_storage_failed', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_translation_sets' ) );
	}

	public function test_changing_the_slug_while_the_lock_is_taken_is_reported() {
		list( , $set ) = $this->fixture();
		$admin         = $this->admin();

		$response = $this->with_a_taken_lock(
			function () use ( $admin, $set ) {
				return $this->request( 'PATCH /translation-sets/' . $set->id, array( 'as' => $admin, 'json' => array( 'slug' => 'formal' ) ) );
			}
		);

		$this->assertOutcome( 'PATCH /translation-sets/{id}', 500, 'glotpress_translation_set_storage_failed', $response );
		$this->assertSame( 'default', GP::$translation_set->get( $set->id )->slug );
	}

	public function test_a_set_created_concurrently_is_a_conflict() {
		$project = $this->project();
		$admin   = $this->admin();

		$response = $this->with_a_concurrent_set(
			'/^\s*INSERT INTO\s+`?\w*gp_translation_sets\b/i',
			$project->id,
			'default',
			function () use ( $admin, $project ) {
				return $this->request( 'POST /translation-sets', array( 'as' => $admin, 'json' => array( 'project_id' => (int) $project->id, 'locale' => 'de' ) ) );
			}
		);

		$this->assertOutcome( 'POST /translation-sets', 409, 'glotpress_duplicate_translation_set', $response );
		$this->assertSame( 1, $this->count_rows( 'gp_translation_sets' ) );
	}

	public function test_a_slug_taken_concurrently_is_a_conflict() {
		list( $project, $set ) = $this->fixture();
		$admin                 = $this->admin();

		$response = $this->with_a_concurrent_set(
			'/^\s*UPDATE\s+`?\w*gp_translation_sets\b/i',
			$project->id,
			'formal',
			function () use ( $admin, $set ) {
				return $this->request( 'PATCH /translation-sets/' . $set->id, array( 'as' => $admin, 'json' => array( 'slug' => 'formal' ) ) );
			}
		);

		$this->assertOutcome( 'PATCH /translation-sets/{id}', 409, 'glotpress_duplicate_translation_set', $response );
		$this->assertSame( 'default', GP::$translation_set->get( $set->id )->slug );
	}

	/**
	 * Sends a request while another one holds every named lock.
	 */
	private function with_a_taken_lock( callable $request ) {
		$taken = static function ( $query ) {
			return 0 === strpos( $query, 'SELECT GET_LOCK(' ) ? 'SELECT 0' : $query;
		};
		add_filter( 'query', $taken );

		try {
			return $request();
		} finally {
			remove_filter( 'query', $taken );
		}
	}

	/**
	 * Sends a request while a German set is inserted just before its matching write runs.
	 */
	private function with_a_concurrent_set( $pattern, $project_id, $slug, callable $request ) {
		$done   = false;
		$insert = static function ( $query ) use ( $pattern, $project_id, $slug, &$done ) {
			global $wpdb;

			if ( ! $done && preg_match( $pattern, $query ) ) {
				$done = true;
				$wpdb->insert(
					$wpdb->gp_translation_sets,
					array(
						'project_id' => $project_id,
						'locale'     => 'de',
						'slug'       => $slug,
						'name'       => 'Concurrent',
					)
				);
			}

			return $query;
		};
		add_filter( 'query', $insert );

		try {
			return $request();
		} finally {
			remove_filter( 'query', $insert );
		}
	}

	// DELETE /translation-sets/{id}.

	public function test_deleting_a_set_takes_its_translations_glossary_and_permissions() {
		list( $project, $set, $original ) = $this->fixture();
		$this->translation( $set, $original, 'current', 'Hallo' );
		GP::$glossary->create( array( 'translation_set_id' => $set->id, 'description' => 'G' ) );
		$this->user_with_permission( 'approve', 'translation-set', $set->id );
		$user = $this->user_with_permission( 'delete', 'project', $project->id );

		$response = $this->request( 'DELETE /translation-sets/' . $set->id, array( 'as' => $user ) );

		$this->assertOutcome( 'DELETE /translation-sets/{id}', 204, '', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_translation_sets' ) );
		$this->assertSame( 0, $this->count_rows( 'gp_translations' ) );
		$this->assertSame( 0, $this->count_rows( 'gp_glossaries' ) );
		$this->assertEmpty( GP::$permission->find_many( array( 'object_type' => 'translation-set', 'object_id' => $set->id ) ) );
		$this->assertSame( 1, $this->count_rows( 'gp_originals' ) );
	}

	public function test_anonymous_callers_cannot_delete_a_set() {
		list( , $set ) = $this->fixture();

		$response = $this->request( 'DELETE /translation-sets/' . $set->id );

		$this->assertOutcome( 'DELETE /translation-sets/{id}', 401, 'rest_forbidden', $response );
		$this->assertSame( 1, $this->count_rows( 'gp_translation_sets' ) );
	}

	public function test_the_write_right_does_not_allow_deleting_a_set() {
		list( $project, $set ) = $this->fixture();
		$writer                = $this->user_with_permission( 'write', 'project', $project->id );

		$response = $this->request( 'DELETE /translation-sets/' . $set->id, array( 'as' => $writer ) );

		$this->assertOutcome( 'DELETE /translation-sets/{id}', 403, 'glotpress_forbidden', $response );
		$this->assertSame( 1, $this->count_rows( 'gp_translation_sets' ) );
	}

	public function test_deleting_a_missing_set_is_refused() {
		$response = $this->request( 'DELETE /translation-sets/999999', array( 'as' => $this->admin() ) );

		$this->assertOutcome( 'DELETE /translation-sets/{id}', 404, 'glotpress_translation_set_not_found', $response );
	}

	public function test_an_admin_deletes_a_locale_glossary_set() {
		$set = $this->set_for( 0, 'de' );

		$response = $this->request( 'DELETE /translation-sets/' . $set->id, array( 'as' => $this->admin() ) );

		$this->assertOutcome( 'DELETE /translation-sets/{id}', 204, '', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_translation_sets' ) );
	}

	public function test_a_storage_failure_on_delete_is_reported() {
		list( , $set ) = $this->fixture();
		$admin         = $this->admin();

		$response = $this->with_failing_queries(
			'/^\s*DELETE FROM\s+`?\w*gp_translation_sets\b/i',
			function () use ( $admin, $set ) {
				return $this->request( 'DELETE /translation-sets/' . $set->id, array( 'as' => $admin ) );
			}
		);

		$this->assertOutcome( 'DELETE /translation-sets/{id}', 500, 'glotpress_translation_set_storage_failed', $response );
		$this->assertSame( 1, $this->count_rows( 'gp_translation_sets' ) );
	}

	// POST /translation-sets/batch.

	private function batch( $json, $args = array() ) {
		return $this->request( 'POST /translation-sets/batch', $args + array( 'json' => $json ) );
	}

	public function test_a_writer_creates_sets_from_locales_with_one_result_each() {
		list( $project, $existing ) = $this->fixture();
		$writer                     = $this->user_with_permission( 'write', 'project', $project->id );

		$response = $this->batch(
			array( 'project_id' => (int) $project->id, 'locales' => array( 'de', 'fr', 'fr', 'zzz' ) ),
			array( 'as' => $writer )
		);

		$results = $response['body']['results'];
		$this->assertSame( array( 'exists', 'created', 'exists', 'invalid_locale' ), wp_list_pluck( $results, 'result' ) );
		$this->assertSame( (int) $existing->id, $results[0]['set_id'] );
		$this->assertSame( $results[1]['set']['id'], $results[2]['set_id'] );
		$this->assertSame( 'default', $results[1]['set']['slug'] );
		$this->assertSame( GP_Locales::by_slug( 'fr' )->english_name, $results[1]['set']['name'] );
		$this->assertFalse( $response['body']['dry_run'] );
		$this->assertSame( 2, $this->count_rows( 'gp_translation_sets' ) );
		$this->assertOutcome( 'POST /translation-sets/batch', 200, '', $response );
	}

	public function test_an_admin_creates_explicit_sets() {
		$project = $this->project();

		$response = $this->batch(
			array(
				'project_id' => (int) $project->id,
				'sets'       => array(
					array( 'locale' => 'de', 'slug' => 'formal', 'name' => 'Formal' ),
					array( 'locale' => 'de' ),
				),
			),
			array( 'as' => $this->admin() )
		);

		$this->assertSame( array( 'created', 'created' ), wp_list_pluck( $response['body']['results'], 'result' ) );
		$this->assertSame( array( 'formal', 'default' ), wp_list_pluck( $response['body']['results'], 'slug' ) );
		$this->assertSame( array( 'Formal', 'German' ), wp_list_pluck( $response['body']['results'], 'name' ) );
		$this->assertSame( 2, $this->count_rows( 'gp_translation_sets' ) );
		$this->assertOutcome( 'POST /translation-sets/batch', 200, '', $response );
	}

	public function test_a_dry_run_creates_nothing() {
		list( $project, $existing ) = $this->fixture();

		$response = $this->batch(
			array( 'project_id' => (int) $project->id, 'locales' => array( 'de', 'fr', 'fr' ), 'dry_run' => true ),
			array( 'as' => $this->admin() )
		);

		$this->assertTrue( $response['body']['dry_run'] );
		$this->assertSame( array( 'exists', 'would_create', 'exists' ), wp_list_pluck( $response['body']['results'], 'result' ) );
		$this->assertSame( (int) $existing->id, $response['body']['results'][0]['set_id'] );
		$this->assertSame( 1, $this->count_rows( 'gp_translation_sets' ) );
		$this->assertOutcome( 'POST /translation-sets/batch', 200, '', $response );
	}

	public function test_a_failed_creation_is_reported_per_set() {
		$project = $this->project();
		$admin   = $this->admin();

		$response = $this->with_failing_queries(
			'/^\s*INSERT INTO\s+`?\w*gp_translation_sets\b/i',
			function () use ( $admin, $project ) {
				return $this->batch( array( 'project_id' => (int) $project->id, 'locales' => array( 'de' ) ), array( 'as' => $admin ) );
			}
		);

		$this->assertSame( 'error', $response['body']['results'][0]['result'] );
		$this->assertSame( 0, $this->count_rows( 'gp_translation_sets' ) );
		$this->assertOutcome( 'POST /translation-sets/batch', 200, '', $response );
	}

	public function test_a_batch_without_a_project_is_refused() {
		$response = $this->batch( array( 'locales' => array( 'de' ) ), array( 'as' => $this->admin() ) );

		$this->assertSame( 0, $this->count_rows( 'gp_translation_sets' ) );
		$this->assertOutcome( 'POST /translation-sets/batch', 400, 'rest_missing_callback_param', $response );
	}

	/**
	 * @dataProvider data_invalid_batches
	 */
	public function test_an_invalid_batch_is_refused( $json ) {
		$project = $this->project();

		$response = $this->batch( $json + array( 'project_id' => (int) $project->id ), array( 'as' => $this->admin() ) );

		$this->assertOutcome( 'POST /translation-sets/batch', 400, 'rest_invalid_param', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_translation_sets' ) );
	}

	public function data_invalid_batches() {
		return array(
			'locales and sets'     => array( array( 'locales' => array( 'de' ), 'sets' => array( array( 'locale' => 'fr' ) ) ) ),
			'neither'              => array( array() ),
			'set without locale'   => array( array( 'sets' => array( array( 'slug' => 'x' ) ) ) ),
			'empty locales'        => array( array( 'locales' => array() ) ),
			'empty sets'           => array( array( 'sets' => array() ) ),
			'dry run not boolean'  => array( array( 'locales' => array( 'de' ), 'dry_run' => 'maybe' ) ),
			'101 locales'          => array( array( 'locales' => array_fill( 0, 101, 'de' ) ) ),
			'101 sets'             => array( array( 'sets' => array_fill( 0, 101, array( 'locale' => 'de' ) ) ) ),
		);
	}

	public function test_anonymous_callers_cannot_batch() {
		$project = $this->project();

		$response = $this->batch( array( 'project_id' => (int) $project->id, 'locales' => array( 'de' ) ) );

		$this->assertOutcome( 'POST /translation-sets/batch', 401, 'rest_forbidden', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_translation_sets' ) );
	}

	public function test_batching_without_the_write_right_is_refused() {
		$project = $this->project();

		$response = $this->batch( array( 'project_id' => (int) $project->id, 'locales' => array( 'de' ) ), array( 'as' => $this->factory->user->create() ) );

		$this->assertOutcome( 'POST /translation-sets/batch', 403, 'glotpress_forbidden', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_translation_sets' ) );
	}

	public function test_batching_into_a_missing_project_is_refused() {
		$response = $this->batch( array( 'project_id' => 999999, 'locales' => array( 'de' ) ), array( 'as' => $this->admin() ) );

		$this->assertOutcome( 'POST /translation-sets/batch', 404, 'glotpress_project_not_found', $response );
	}

	// POST /translation-sets/{id}/import.

	private function import( $set_id, $json = array(), $args = array() ) {
		$json += array(
			'format'  => 'po',
			'content' => $this->po( array( 'Hello world' => 'Hallo Welt' ) ),
		);

		return $this->request( 'POST /translation-sets/' . $set_id . '/import', $args + array( 'json' => $json ) );
	}

	/**
	 * @dataProvider data_importers
	 */
	public function test_importers_add_translations_with_the_requested_status( $who, $status, $expected ) {
		list( , $set ) = $this->fixture();
		if ( 'admin' === $who ) {
			$user = $this->admin();
		} elseif ( 'validator' === $who ) {
			$user = $this->validator_of( $set );
		} else {
			$user = $this->user_with_permission( $who, 'translation-set', $set->id );
		}
		$json = $status ? array( 'status' => $status ) : array();

		$response = $this->import( $set->id, $json, array( 'as' => $user ) );

		$this->assertOutcome( 'POST /translation-sets/{id}/import', 200, '', $response );
		$this->assertSame(
			array(
				'translation_set_id' => (int) $set->id,
				'format'             => 'po',
				'status'             => $expected,
				'imported'           => 1,
			),
			$response['body']
		);
		$this->assertSame( array( 'Hallo Welt' => $expected ), $this->translations_of( $set ) );
	}

	public function data_importers() {
		return array(
			'admin, default'          => array( 'admin', null, 'waiting' ),
			'admin, current'          => array( 'admin', 'current', 'current' ),
			'validator, current'      => array( 'validator', 'current', 'current' ),
			'validator, waiting'      => array( 'validator', 'waiting', 'waiting' ),
			'import-waiting, default' => array( 'import-waiting', null, 'waiting' ),
		);
	}

	public function test_strings_without_an_original_are_not_imported() {
		list( , $set ) = $this->fixture();

		$response = $this->import( $set->id, array( 'content' => $this->po( array( 'Nobody' => 'Niemand' ) ) ), array( 'as' => $this->admin() ) );

		$this->assertOutcome( 'POST /translation-sets/{id}/import', 200, '', $response );
		$this->assertSame( 0, $response['body']['imported'] );
		$this->assertSame( 0, $this->count_rows( 'gp_translations' ) );
	}

	/**
	 * @dataProvider data_missing_import_arguments
	 */
	public function test_importing_without_a_required_argument_is_refused( $json ) {
		list( , $set ) = $this->fixture();

		$response = $this->request( 'POST /translation-sets/' . $set->id . '/import', array( 'as' => $this->admin(), 'json' => $json ) );

		$this->assertSame( 0, $this->count_rows( 'gp_translations' ) );
		$this->assertOutcome( 'POST /translation-sets/{id}/import', 400, 'rest_missing_callback_param', $response );
	}

	public function data_missing_import_arguments() {
		return array(
			'no format'  => array( array( 'content' => 'x' ) ),
			'no content' => array( array( 'format' => 'po' ) ),
		);
	}

	/**
	 * @dataProvider data_invalid_import_arguments
	 */
	public function test_importing_with_an_invalid_argument_is_refused( $json ) {
		list( , $set ) = $this->fixture();

		$response = $this->import( $set->id, $json, array( 'as' => $this->admin() ) );

		$this->assertOutcome( 'POST /translation-sets/{id}/import', 400, 'rest_invalid_param', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_translations' ) );
	}

	public function data_invalid_import_arguments() {
		return array(
			'export only format' => array( array( 'format' => 'php' ) ),
			'unknown format'     => array( array( 'format' => 'docx' ) ),
			'other status'       => array( array( 'status' => 'fuzzy' ) ),
			'content not text'   => array( array( 'content' => array( 'a' ) ) ),
		);
	}

	public function test_anonymous_callers_cannot_import() {
		list( , $set ) = $this->fixture();

		$response = $this->import( $set->id );

		$this->assertOutcome( 'POST /translation-sets/{id}/import', 401, 'rest_forbidden', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_translations' ) );
	}

	/**
	 * @dataProvider data_refused_importers
	 */
	public function test_importing_without_the_right_is_refused( $action, $status ) {
		list( , $set ) = $this->fixture();
		$user          = $action ? $this->user_with_permission( $action, 'translation-set', $set->id ) : $this->factory->user->create();

		$response = $this->import( $set->id, array( 'status' => $status ), array( 'as' => $user ) );

		$this->assertOutcome( 'POST /translation-sets/{id}/import', 403, 'glotpress_forbidden', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_translations' ) );
	}

	public function data_refused_importers() {
		return array(
			'plain user'             => array( null, 'waiting' ),
			'import-waiting, current' => array( 'import-waiting', 'current' ),
		);
	}

	public function test_importing_into_a_missing_set_is_refused() {
		$response = $this->import( 999999, array(), array( 'as' => $this->admin() ) );

		$this->assertOutcome( 'POST /translation-sets/{id}/import', 404, 'glotpress_translation_set_not_found', $response );
	}

	public function test_importing_an_unparsable_file_is_refused() {
		list( , $set ) = $this->fixture();

		$response = $this->import( $set->id, array( 'content' => 'this is not a po file' ), array( 'as' => $this->admin() ) );

		$this->assertOutcome( 'POST /translation-sets/{id}/import', 422, 'glotpress_import_failed', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_translations' ) );
	}

	public function test_a_failed_temporary_file_write_on_import_is_reported() {
		list( , $set ) = $this->fixture();
		$admin         = $this->admin();
		$this->application_password( $admin );

		$response = GP_REST_Feature_Failing_Temp_File::during(
			function () use ( $set, $admin ) {
				return $this->import( $set->id, array(), array( 'as' => $admin ) );
			}
		);

		$this->assertOutcome( 'POST /translation-sets/{id}/import', 500, 'glotpress_translation_set_storage_failed', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_translations' ) );
	}

	// POST /translation-sets/{id}/import-file.

	private function upload( $set_id, $args = array(), $name = 'translations.po', $content = null ) {
		return $this->request(
			'POST /translation-sets/' . $set_id . '/import-file',
			$args + array(
				'file' => array(
					'name'    => $name,
					'content' => null === $content ? $this->po( array( 'Hello world' => 'Hallo Welt' ) ) : $content,
				),
			)
		);
	}

	public function test_a_validator_uploads_translations_as_current() {
		list( , $set ) = $this->fixture();

		$response = $this->upload( $set->id, array( 'as' => $this->validator_of( $set ), 'form' => array( 'status' => 'current' ) ) );

		$this->assertOutcome( 'POST /translation-sets/{id}/import-file', 200, '', $response );
		$this->assertSame( 'po', $response['body']['format'] );
		$this->assertSame( 'current', $response['body']['status'] );
		$this->assertSame( 1, $response['body']['imported'] );
		$this->assertSame( array( 'Hallo Welt' => 'current' ), $this->translations_of( $set ) );
	}

	public function test_an_upload_is_waiting_by_default_and_an_explicit_format_wins() {
		list( , $set ) = $this->fixture();
		$user          = $this->user_with_permission( 'import-waiting', 'translation-set', $set->id );

		$response = $this->upload( $set->id, array( 'as' => $user, 'form' => array( 'format' => 'po' ) ), 'upload.bin' );

		$this->assertOutcome( 'POST /translation-sets/{id}/import-file', 200, '', $response );
		$this->assertSame( 'waiting', $response['body']['status'] );
		$this->assertSame( array( 'Hallo Welt' => 'waiting' ), $this->translations_of( $set ) );
	}

	public function test_the_file_endpoint_without_an_upload_is_refused() {
		list( , $set ) = $this->fixture();

		$response = $this->request( 'POST /translation-sets/' . $set->id . '/import-file', array( 'as' => $this->admin(), 'form' => array( 'format' => 'po' ) ) );

		$this->assertOutcome( 'POST /translation-sets/{id}/import-file', 400, 'rest_invalid_param', $response );
	}

	/**
	 * @dataProvider data_invalid_upload_arguments
	 */
	public function test_an_upload_with_an_unaccepted_argument_is_refused( $form ) {
		list( , $set ) = $this->fixture();

		$response = $this->upload( $set->id, array( 'as' => $this->admin(), 'form' => $form ) );

		$this->assertOutcome( 'POST /translation-sets/{id}/import-file', 400, 'rest_invalid_param', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_translations' ) );
	}

	public function data_invalid_upload_arguments() {
		return array(
			'export only format' => array( array( 'format' => 'php' ) ),
			'unknown format'     => array( array( 'format' => 'docx' ) ),
			'empty format'       => array( array( 'format' => '' ) ),
			'other status'       => array( array( 'status' => 'fuzzy' ) ),
		);
	}

	public function test_an_unresolvable_file_name_is_refused() {
		list( , $set ) = $this->fixture();

		$response = $this->upload( $set->id, array( 'as' => $this->admin() ), 'translations.docx' );

		$this->assertOutcome( 'POST /translation-sets/{id}/import-file', 400, 'glotpress_invalid_format', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_translations' ) );
	}

	public function test_anonymous_callers_cannot_upload() {
		list( , $set ) = $this->fixture();

		$response = $this->upload( $set->id );

		$this->assertOutcome( 'POST /translation-sets/{id}/import-file', 401, 'rest_forbidden', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_translations' ) );
	}

	public function test_uploading_as_current_without_the_approve_right_is_refused() {
		list( , $set ) = $this->fixture();
		$user          = $this->user_with_permission( 'import-waiting', 'translation-set', $set->id );

		$response = $this->upload( $set->id, array( 'as' => $user, 'form' => array( 'status' => 'current' ) ) );

		$this->assertOutcome( 'POST /translation-sets/{id}/import-file', 403, 'glotpress_forbidden', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_translations' ) );
	}

	public function test_uploading_into_a_missing_set_is_refused() {
		$response = $this->upload( 999999, array( 'as' => $this->admin() ) );

		$this->assertOutcome( 'POST /translation-sets/{id}/import-file', 404, 'glotpress_translation_set_not_found', $response );
	}

	public function test_uploading_an_unparsable_file_is_refused() {
		list( , $set ) = $this->fixture();

		$response = $this->upload( $set->id, array( 'as' => $this->admin() ), 'translations.po', 'this is not a po file' );

		$this->assertOutcome( 'POST /translation-sets/{id}/import-file', 422, 'glotpress_import_failed', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_translations' ) );
	}

	/**
	 * `GP_Translation_Set::import()` only fails for a status it does not know, which the
	 * argument validation never lets through, so another plugin's change to the request is
	 * simulated to reach the storage error.
	 */
	public function test_a_failed_import_of_an_upload_is_reported() {
		list( , $set ) = $this->fixture();
		$break         = static function ( $response, $handler, $request ) {
			$request->set_param( 'status', 'broken' );

			return $response;
		};
		add_filter( 'rest_request_before_callbacks', $break, 10, 3 );

		$response = $this->upload( $set->id, array( 'as' => $this->admin() ) );

		$this->assertOutcome( 'POST /translation-sets/{id}/import-file', 500, 'glotpress_translation_set_storage_failed', $response );
		$this->assertSame( 0, $this->count_rows( 'gp_translations' ) );
	}

	// GET /translation-sets/{id}/export.

	/**
	 * A set with one original per state: current, waiting, fuzzy, untranslated, hidden and plural.
	 */
	private function export_fixture() {
		$project = $this->project( array( 'name' => 'Integration' ) );
		$set     = $this->set_for( $project->id );
		$this->translation( $set, $this->original( $project->id, 'Current', array( 'context' => 'menu' ) ), 'current', 'Aktuell' );
		$this->translation( $set, $this->original( $project->id, 'Waiting' ), 'waiting', 'Wartend' );
		$this->translation( $set, $this->original( $project->id, 'Fuzzy' ), 'fuzzy', 'Unscharf' );
		$this->original( $project->id, 'Untranslated' );
		$this->translation( $set, $this->original( $project->id, 'Hidden', array( 'priority' => -2 ) ), 'current', 'Versteckt' );
		$this->translation( $set, $this->original( $project->id, 'One', array( 'plural' => 'Many' ) ), 'current', 'Eins', array( 'translation_1' => 'Viele' ) );

		return array( $project, $set );
	}

	private function singulars( $response ) {
		$singulars = wp_list_pluck( $response['body'], 'singular' );
		sort( $singulars );

		return $singulars;
	}

	/**
	 * @dataProvider data_export_statuses
	 */
	public function test_exports_the_entries_of_a_status( $query, $expected ) {
		list( , $set ) = $this->export_fixture();

		$response = $this->request( 'GET /translation-sets/' . $set->id . '/export', array( 'query' => $query ) );

		$this->assertSame( $expected, $this->singulars( $response ) );
		$this->assertOutcome( 'GET /translation-sets/{id}/export', 200, '', $response );
	}

	public function data_export_statuses() {
		return array(
			'default'                 => array( array(), array( 'Current', 'Fuzzy', 'One', 'Untranslated', 'Waiting' ) ),
			'current_or_untranslated' => array( array( 'status' => 'current_or_untranslated' ), array( 'Current', 'Fuzzy', 'One', 'Untranslated', 'Waiting' ) ),
			'current'                 => array( array( 'status' => 'current' ), array( 'Current', 'One' ) ),
			'waiting'                 => array( array( 'status' => 'waiting' ), array( 'Waiting' ) ),
			'fuzzy'                   => array( array( 'status' => 'fuzzy' ), array( 'Fuzzy' ) ),
			'rejected'                => array( array( 'status' => 'rejected' ), array() ),
		);
	}

	public function test_an_export_entry_carries_every_plural_form() {
		list( , $set ) = $this->export_fixture();

		$response = $this->request( 'GET /translation-sets/' . $set->id . '/export' );

		$entries = array_column( $response['body'], null, 'singular' );
		$this->assertSame( 'menu', $entries['Current']['context'] );
		$this->assertNull( $entries['Current']['plural'] );
		$this->assertSame( 'Many', $entries['One']['plural'] );
		$this->assertNull( $entries['One']['context'] );
		$this->assertSame( array( 'Eins', 'Viele' ), $entries['One']['translations'] );
		$this->assertSame( array( null, null ), $entries['Untranslated']['translations'] );
		// Without a current translation an original counts as untranslated.
		$this->assertSame( array( null, null ), $entries['Waiting']['translations'] );
		$this->assertSame( array( null, null ), $entries['Fuzzy']['translations'] );
		$this->assertOutcome( 'GET /translation-sets/{id}/export', 200, '', $response );
	}

	public function test_a_writer_exports_the_hidden_strings_too() {
		list( $project, $set ) = $this->export_fixture();
		$writer                = $this->user_with_permission( 'write', 'project', $project->id );

		$response = $this->request( 'GET /translation-sets/' . $set->id . '/export', array( 'as' => $writer ) );

		$this->assertSame( array( 'Current', 'Fuzzy', 'Hidden', 'One', 'Untranslated', 'Waiting' ), $this->singulars( $response ) );
		$this->assertOutcome( 'GET /translation-sets/{id}/export', 200, '', $response );
	}

	public function test_exporting_an_unknown_status_is_refused() {
		list( , $set ) = $this->fixture();

		$response = $this->request( 'GET /translation-sets/' . $set->id . '/export', array( 'query' => array( 'status' => 'nope' ) ) );

		$this->assertOutcome( 'GET /translation-sets/{id}/export', 400, 'rest_invalid_param', $response );
	}

	public function test_exporting_a_missing_set_is_refused() {
		$response = $this->request( 'GET /translation-sets/999999/export' );

		$this->assertOutcome( 'GET /translation-sets/{id}/export', 404, 'glotpress_translation_set_not_found', $response );
	}

	// GET /translation-sets/{id}/export-file.

	/**
	 * @dataProvider data_export_formats
	 */
	public function test_returns_the_download_url_of_a_format( $format, $filename ) {
		$project = $this->project( array( 'name' => 'Integration' ) );
		$set     = $this->set_for( $project->id );

		$response = $this->request( 'GET /translation-sets/' . $set->id . '/export-file', array( 'query' => array( 'format' => $format ) ) );

		$this->assertOutcome( 'GET /translation-sets/{id}/export-file', 200, '', $response );
		$this->assertSame( $format, $response['body']['format'] );
		$this->assertStringEndsWith( '/glotpress/projects/integration/de/default/export-translations?format=' . $format, $response['body']['url'] );
		$this->assertStringStartsWith( 'http://example.org/', $response['body']['url'] );
		if ( $filename ) {
			$this->assertSame( $filename, $response['body']['filename'] );
		} else {
			$this->assertNotEmpty( $response['body']['filename'] );
		}
	}

	public function data_export_formats() {
		$cases = array(
			'po' => array( 'po', 'integration-de.po' ),
			'mo' => array( 'mo', 'integration-de.mo' ),
		);
		foreach ( array( 'android', 'strings', 'properties', 'json', 'jed1x', 'ngx', 'php', 'resx' ) as $format ) {
			$cases[ $format ] = array( $format, null );
		}

		return $cases;
	}

	/**
	 * @dataProvider data_invalid_export_formats
	 */
	public function test_an_unknown_download_format_is_refused( $format ) {
		list( , $set ) = $this->fixture();

		$response = $this->request( 'GET /translation-sets/' . $set->id . '/export-file', array( 'query' => array( 'format' => $format ) ) );

		$this->assertOutcome( 'GET /translation-sets/{id}/export-file', 400, 'rest_invalid_param', $response );
	}

	public function data_invalid_export_formats() {
		return array( array( 'docx' ), array( '' ) );
	}

	public function test_the_download_format_is_required() {
		list( , $set ) = $this->fixture();

		$response = $this->request( 'GET /translation-sets/' . $set->id . '/export-file' );

		$this->assertSame( 400, $response['status'] );
		$this->assertSame( 'rest_missing_callback_param', $response['body']['code'] );
	}

	public function test_the_download_of_a_missing_set_is_refused() {
		$response = $this->request( 'GET /translation-sets/999999/export-file', array( 'query' => array( 'format' => 'po' ) ) );

		$this->assertOutcome( 'GET /translation-sets/{id}/export-file', 404, 'glotpress_translation_set_not_found', $response );
	}

	/**
	 * @dataProvider data_public_reads
	 */
	public function test_a_site_can_close_the_public_reads( $path, $query = array() ) {
		add_filter( 'gp_rest_read_permission', '__return_false' );

		$anonymous = $this->request( 'GET ' . $path, array( 'query' => $query ) );
		$plain     = $this->request( 'GET ' . $path, array( 'as' => $this->factory->user->create(), 'query' => $query ) );

		$this->assertSame( array( 401, 'rest_forbidden' ), array( $anonymous['status'], $anonymous['body']['code'] ) );
		$this->assertSame( array( 403, 'glotpress_forbidden' ), array( $plain['status'], $plain['body']['code'] ) );
	}

	public function data_public_reads() {
		return array(
			array( '/translation-sets' ),
			array( '/translation-sets/1' ),
			array( '/translation-sets/1/export', array( 'format' => 'po' ) ),
			array( '/translation-sets/1/export-file', array( 'format' => 'po' ) ),
		);
	}

	public function test_a_batch_entry_that_cannot_get_the_lock_is_an_error() {
		$project = $this->project();
		$admin   = $this->admin();

		$response = $this->with_a_taken_lock(
			function () use ( $project, $admin ) {
				return $this->batch( array( 'project_id' => (int) $project->id, 'locales' => array( 'fr' ) ), array( 'as' => $admin ) );
			}
		);

		$this->assertSame( 'error', $response['body']['results'][0]['result'] );
		$this->assertSame( 0, $this->count_rows( 'gp_translation_sets' ) );
		$this->assertOutcome( 'POST /translation-sets/batch', 200, '', $response );
	}

	public function test_a_batch_entry_created_concurrently_is_reported_as_existing() {
		$project = $this->project();
		$admin   = $this->admin();

		$response = $this->with_a_concurrent_set(
			'/^\s*INSERT\s+INTO\s+`?\w*gp_translation_sets\b/i',
			$project->id,
			'default',
			function () use ( $project, $admin ) {
				return $this->batch( array( 'project_id' => (int) $project->id, 'locales' => array( 'de' ) ), array( 'as' => $admin ) );
			}
		);

		$result = $response['body']['results'][0];
		$this->assertSame( 'exists', $result['result'] );
		$this->assertSame( (int) GP::$translation_set->by_project_id_slug_and_locale( $project->id, 'default', 'de' )->id, $result['set_id'] );
		$this->assertOutcome( 'POST /translation-sets/batch', 200, '', $response );
	}

	public function test_translations_that_cannot_be_stored_are_not_counted() {
		list( , $set ) = $this->fixture();
		$admin         = $this->admin();

		$response = $this->with_failing_queries(
			'/^\s*INSERT\s+INTO\s+`?\w*gp_translations\b/i',
			function () use ( $set, $admin ) {
				return $this->import( $set->id, array(), array( 'as' => $admin ) );
			}
		);

		$this->assertSame( array(), $this->translations_of( $set ) );
		$this->assertOutcome( 'POST /translation-sets/{id}/import', 200, '', $response );
		$this->assertSame( 0, $response['body']['imported'] );
	}
}
