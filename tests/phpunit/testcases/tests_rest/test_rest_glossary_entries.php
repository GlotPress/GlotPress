<?php
/**
 * Tests for the REST API glossary entry endpoints.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

/**
 * @covers GP_REST_Glossary_Entries_Controller
 */
class GP_Test_REST_Glossary_Entries_Controller extends GP_UnitTestCase_REST {

	/**
	 * Returns the IDs in a collection response, in order.
	 *
	 * @param WP_REST_Response $response The response.
	 * @return int[] IDs.
	 */
	private function ids( $response ) {
		return wp_list_pluck( $response->get_data(), 'id' );
	}

	/**
	 * Creates a project translation set with a glossary.
	 *
	 * @param string $locale Locale slug.
	 * @return array `[ project, set, glossary ]`.
	 */
	private function project_glossary( $locale = 'de' ) {
		$project = $this->factory->project->create();
		$set     = $this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'locale'     => $locale,
			)
		);
		$glossary = GP::$glossary->create_and_select( array( 'translation_set_id' => $set->id ) );

		return array( $project, $set, $glossary );
	}

	/**
	 * Creates a glossary entry.
	 *
	 * @param GP_Glossary $glossary The glossary.
	 * @param array       $args     Extra arguments.
	 * @return GP_Glossary_Entry The entry.
	 */
	private function make_entry( $glossary, $args = array() ) {
		return GP::$glossary_entry->create_and_select(
			$args + array(
				'glossary_id'    => $glossary->id,
				'term'           => 'term',
				'part_of_speech' => 'noun',
				'translation'    => 'Term',
				'comment'        => '',
				'last_edited_by' => 1,
			)
		);
	}

	/**
	 * The collection lists the entries of a glossary.
	 */
	public function test_get_items_returns_entries() {
		list( , , $glossary ) = $this->project_glossary();

		$one = $this->make_entry( $glossary, array( 'term' => 'alpha' ) );
		$two = $this->make_entry( $glossary, array( 'term' => 'beta' ) );

		// Another glossary's entries never leak in.
		list( , , $other ) = $this->project_glossary( 'fr' );
		$this->make_entry( $other, array( 'term' => 'gamma' ) );

		$response = $this->dispatch( 'GET', '/glossary-entries', array( 'glossary_id' => $glossary->id ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( array( $one->id, $two->id ), $this->ids( $response ) );
	}

	/**
	 * Sad path: neither glossary_id nor an extended lookup is invalid.
	 */
	public function test_get_items_requires_glossary_id() {
		$response = $this->dispatch( 'GET', '/glossary-entries' );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: an unknown glossary is a 404.
	 */
	public function test_get_items_unknown_glossary_returns_not_found() {
		$response = $this->dispatch( 'GET', '/glossary-entries', array( 'glossary_id' => 999999 ) );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_glossary_not_found', $response );
	}

	/**
	 * term is an exact, case-insensitive match.
	 */
	public function test_get_items_filters_by_term_case_insensitively() {
		list( , , $glossary ) = $this->project_glossary();

		$wanted = $this->make_entry( $glossary, array( 'term' => 'Hello' ) );
		$this->make_entry( $glossary, array( 'term' => 'Hello world' ) );

		$response = $this->dispatch(
			'GET',
			'/glossary-entries',
			array(
				'glossary_id' => $glossary->id,
				'term'        => 'hello',
			)
		);

		$this->assertSame( array( $wanted->id ), $this->ids( $response ) );
	}

	/**
	 * A term with several parts of speech returns every entry.
	 */
	public function test_get_items_returns_every_part_of_speech_for_a_term() {
		list( , , $glossary ) = $this->project_glossary();

		$noun = $this->make_entry( $glossary, array( 'term' => 'run', 'part_of_speech' => 'noun' ) );
		$verb = $this->make_entry( $glossary, array( 'term' => 'run', 'part_of_speech' => 'verb' ) );

		$response = $this->dispatch(
			'GET',
			'/glossary-entries',
			array(
				'glossary_id' => $glossary->id,
				'term'        => 'run',
			)
		);

		$this->assertSame( array( $noun->id, $verb->id ), $this->ids( $response ) );
	}

	/**
	 * Entries are ordered by term, then part of speech, then ID.
	 */
	public function test_get_items_are_ordered() {
		list( , , $glossary ) = $this->project_glossary();

		$alpha = $this->make_entry( $glossary, array( 'term' => 'alpha' ) );
		$beta  = $this->make_entry( $glossary, array( 'term' => 'beta' ) );

		$response = $this->dispatch( 'GET', '/glossary-entries', array( 'glossary_id' => $glossary->id ) );

		$this->assertSame( array( $alpha->id, $beta->id ), $this->ids( $response ) );
	}

	/**
	 * Pagination headers reflect the total.
	 */
	public function test_get_items_sends_pagination_headers() {
		list( , , $glossary ) = $this->project_glossary();

		for ( $i = 0; $i < 3; $i++ ) {
			$this->make_entry( $glossary, array( 'term' => 'term' . $i ) );
		}

		$response = $this->dispatch(
			'GET',
			'/glossary-entries',
			array(
				'glossary_id' => $glossary->id,
				'per_page'    => 2,
			)
		);
		$headers  = $response->get_headers();

		$this->assertSame( 3, (int) $headers['X-WP-Total'] );
		$this->assertSame( 2, (int) $headers['X-WP-TotalPages'] );
		$this->assertCount( 2, $response->get_data() );
	}

	/**
	 * The collection paginates through the RFC 5988 Link header, and the links keep the
	 * filters of the request.
	 */
	public function test_get_items_sends_the_link_header() {
		list( , , $glossary ) = $this->project_glossary();

		$this->make_entry( $glossary, array( 'term' => 'one' ) );
		$this->make_entry( $glossary, array( 'term' => 'two' ) );

		$response = $this->dispatch(
			'GET',
			'/glossary-entries',
			array(
				'glossary_id' => $glossary->id,
				'per_page'    => 1,
			)
		);
		$headers  = $response->get_headers();

		$link = $headers['Link'];

		$this->assertStringContainsString( '/glotpress/v1/glossary-entries?', $link );
		$this->assertStringContainsString( 'glossary_id', $link );
		$this->assertStringContainsString( 'page=2', $link );
		$this->assertStringContainsString( 'rel="next"', $link );
		$this->assertStringContainsString( 'rel="last"', $link );
	}

	/**
	 * Sad path: page and offset together are rejected.
	 */
	public function test_get_items_rejects_page_and_offset_together() {
		list( , , $glossary ) = $this->project_glossary();

		$response = $this->dispatch(
			'GET',
			'/glossary-entries',
			array(
				'glossary_id' => $glossary->id,
				'page'        => 1,
				'offset'      => 1,
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'glotpress_invalid_pagination', $response );
	}

	/**
	 * Sad path: translation_set_id without extended is ambiguous.
	 */
	public function test_get_items_rejects_translation_set_id_without_extended() {
		list( , $set ) = $this->project_glossary();

		$response = $this->dispatch( 'GET', '/glossary-entries', array( 'translation_set_id' => $set->id ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: extended without translation_set_id is ambiguous.
	 */
	public function test_get_items_rejects_extended_without_translation_set_id() {
		list( , , $glossary ) = $this->project_glossary();

		$response = $this->dispatch(
			'GET',
			'/glossary-entries',
			array(
				'glossary_id' => $glossary->id,
				'extended'    => true,
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: extended with an unknown set is a 404.
	 */
	public function test_get_items_extended_unknown_set_returns_not_found() {
		$response = $this->dispatch(
			'GET',
			'/glossary-entries',
			array(
				'translation_set_id' => 999999,
				'extended'           => true,
			)
		);

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_translation_set_not_found', $response );
	}

	/**
	 * extended=true falls back to the parent project's glossary.
	 */
	public function test_get_items_extended_uses_the_parent_project_glossary() {
		$parent = $this->factory->project->create();
		$child  = $this->factory->project->create( array( 'parent_project_id' => $parent->id ) );

		$parent_set = $this->factory->translation_set->create(
			array(
				'project_id' => $parent->id,
				'locale'     => 'de',
			)
		);
		$child_set  = $this->factory->translation_set->create(
			array(
				'project_id' => $child->id,
				'locale'     => 'de',
			)
		);

		$glossary = GP::$glossary->create_and_select( array( 'translation_set_id' => $parent_set->id ) );
		$entry    = $this->make_entry( $glossary );

		$response = $this->dispatch(
			'GET',
			'/glossary-entries',
			array(
				'translation_set_id' => $child_set->id,
				'extended'           => true,
			)
		);

		$this->assertStatus( 200, $response );
		$this->assertSame( array( $entry->id ), $this->ids( $response ) );
	}

	/**
	 * extended=true merges the locale glossary without hiding project entries.
	 */
	public function test_get_items_extended_merges_the_locale_glossary() {
		list( , $set, $glossary ) = $this->project_glossary();

		$project_entry = $this->make_entry( $glossary, array( 'term' => 'project' ) );

		$locale_set = $this->factory->translation_set->create(
			array(
				'project_id' => 0,
				'locale'     => $set->locale,
				'slug'       => $set->slug,
			)
		);
		$locale_glossary = GP::$glossary->create_and_select( array( 'translation_set_id' => $locale_set->id ) );

		$locale_entry = $this->make_entry( $locale_glossary, array( 'term' => 'locale' ) );

		// A duplicate of a project entry is not repeated.
		$this->make_entry( $locale_glossary, array( 'term' => 'project' ) );

		$response = $this->dispatch(
			'GET',
			'/glossary-entries',
			array(
				'translation_set_id' => $set->id,
				'extended'           => true,
			)
		);

		$this->assertSame( array( $locale_entry->id, $project_entry->id ), $this->ids( $response ) );
	}

	/**
	 * A single entry is returned by ID.
	 */
	public function test_get_item_returns_the_entry() {
		list( , , $glossary ) = $this->project_glossary();

		$entry = $this->make_entry(
			$glossary,
			array(
				'term'           => 'glossary',
				'part_of_speech' => 'noun',
				'translation'    => 'Glossar',
				'comment'        => 'A note',
			)
		);

		$response = $this->dispatch( 'GET', '/glossary-entries/' . $entry->id );

		$this->assertStatus( 200, $response );

		$data = $response->get_data();

		$this->assertSame( $entry->id, $data['id'] );
		$this->assertSame( $glossary->id, $data['glossary_id'] );
		$this->assertSame( 'glossary', $data['term'] );
		$this->assertSame( 'noun', $data['part_of_speech'] );
		$this->assertSame( 'Glossar', $data['translation'] );
		$this->assertSame( 'A note', $data['comment'] );
	}

	/**
	 * The item carries the documented fields and hides the editor fields.
	 */
	public function test_get_item_returns_documented_fields() {
		list( , , $glossary ) = $this->project_glossary();
		$entry                 = $this->make_entry( $glossary );

		$data = $this->dispatch( 'GET', '/glossary-entries/' . $entry->id )->get_data();

		foreach ( array( 'term', 'part_of_speech', 'translation', 'comment' ) as $field ) {
			$this->assertArrayHasKey( $field, $data );
			$this->assertIsString( $data[ $field ] );
		}

		$this->assertIsInt( $data['id'] );
		$this->assertIsInt( $data['glossary_id'] );
		$this->assertArrayHasKey( 'date_modified', $data );

		foreach ( array( 'last_edited_by', 'user_login', 'user_display_name' ) as $field ) {
			$this->assertArrayNotHasKey( $field, $data );
		}
	}

	/**
	 * The item links to itself, the collection and its glossary.
	 */
	public function test_get_item_links() {
		list( , , $glossary ) = $this->project_glossary();
		$entry                 = $this->make_entry( $glossary );

		$links = $this->dispatch( 'GET', '/glossary-entries/' . $entry->id )->get_links();

		$this->assertArrayHasKey( 'self', $links );
		$this->assertStringEndsWith( '/glotpress/v1/glossary-entries/' . $entry->id, $links['self'][0]['href'] );
		$this->assertArrayHasKey( 'collection', $links );
		$this->assertArrayHasKey( 'up', $links );
		$this->assertStringEndsWith( '/glossaries/' . $glossary->id, $links['up'][0]['href'] );
	}

	/**
	 * Sad path: an unknown ID is a 404 with a stable code.
	 */
	public function test_get_item_unknown_id_returns_not_found() {
		$response = $this->dispatch( 'GET', '/glossary-entries/999999' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_glossary_entry_not_found', $response );
	}

	/**
	 * Sad path: ID 0 is not a glossary entry.
	 */
	public function test_get_item_zero_id_returns_not_found() {
		$response = $this->dispatch( 'GET', '/glossary-entries/0' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_glossary_entry_not_found', $response );
	}

	/**
	 * Sad path: a non-numeric ID does not match the route.
	 */
	public function test_get_item_non_numeric_id_returns_rest_no_route() {
		$response = $this->dispatch( 'GET', '/glossary-entries/abc' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'rest_no_route', $response );
	}

	/**
	 * Sad path: an unsupported method is a route error.
	 */
	public function test_unsupported_method_returns_rest_no_route() {
		$response = $this->dispatch( 'PUT', '/glossary-entries' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'rest_no_route', $response );
	}

	/**
	 * OPTIONS documents the collection and the item schema.
	 */
	public function test_options_documents_the_schema() {
		$data = $this->dispatch( 'OPTIONS', '/glossary-entries' )->get_data();

		$this->assertSame( GP_REST_NAMESPACE, $data['namespace'] );
		$this->assertArrayHasKey( 'schema', $data );
		$this->assertArrayHasKey( 'term', $data['schema']['properties'] );
		$this->assertArrayHasKey( 'part_of_speech', $data['schema']['properties'] );
		$this->assertArrayHasKey( 'glossary_id', $data['endpoints'][0]['args'] );
		$this->assertArrayHasKey( 'extended', $data['endpoints'][0]['args'] );
	}

	/**
	 * Creates a validator for a set and makes them the current one.
	 *
	 * @param GP_Translation_Set $set The translation set.
	 * @return int The user ID.
	 */
	private function act_as_validator( $set ) {
		$user_id = $this->factory->user->create();

		GP::$validator_permission->create(
			array(
				'user_id'     => $user_id,
				'action'      => 'approve',
				'project_id'  => $set->project_id,
				'locale_slug' => $set->locale,
				'set_slug'    => $set->slug,
			)
		);

		wp_set_current_user( $user_id );

		return $user_id;
	}

	/**
	 * A validator adds an entry to a glossary.
	 */
	public function test_post_item_adds_an_entry() {
		list( , $set, $glossary ) = $this->project_glossary();

		$this->act_as_validator( $set );

		$response = $this->dispatch(
			'POST',
			'/glossary-entries',
			array(
				'glossary_id'    => $glossary->id,
				'term'           => 'glossary',
				'translation'    => 'Glossar',
				'part_of_speech' => 'noun',
				'comment'        => 'A note',
			)
		);

		$this->assertStatus( 201, $response );
		$this->assertStringEndsWith( '/glossary-entries/' . $response->get_data()['id'], $response->get_headers()['Location'] );

		$data = $response->get_data();

		$this->assertSame( $glossary->id, $data['glossary_id'] );
		$this->assertSame( 'glossary', $data['term'] );
		$this->assertSame( 'Glossar', $data['translation'] );
		$this->assertSame( 'noun', $data['part_of_speech'] );
		$this->assertSame( 'A note', $data['comment'] );

		$stored = GP::$glossary_entry->get( $data['id'] );

		$this->assertSame( get_current_user_id(), (int) $stored->last_edited_by );
		$this->assertArrayNotHasKey( 'last_edited_by', $data );
	}

	/**
	 * term and part_of_speech have defaults: translation and comment default to empty
	 * strings, part_of_speech to noun.
	 */
	public function test_post_item_defaults() {
		list( , $set, $glossary ) = $this->project_glossary();

		$this->act_as_validator( $set );

		$data = $this->dispatch(
			'POST',
			'/glossary-entries',
			array(
				'glossary_id' => $glossary->id,
				'term'        => 'term',
			)
		)->get_data();

		$this->assertSame( 'noun', $data['part_of_speech'] );
		$this->assertSame( '', $data['translation'] );
		$this->assertSame( '', $data['comment'] );
	}

	/**
	 * Sad path: an identical entry in the same glossary is refused.
	 */
	public function test_post_item_rejects_identical_entries() {
		list( , $set, $glossary ) = $this->project_glossary();

		GP::$glossary_entry->create(
			array(
				'glossary_id'    => $glossary->id,
				'term'           => 'world',
				'translation'    => 'Welt',
				'part_of_speech' => 'noun',
				'comment'        => '',
				'last_edited_by' => 1,
			)
		);

		$this->act_as_validator( $set );

		$response = $this->dispatch(
			'POST',
			'/glossary-entries',
			array(
				'glossary_id'    => $glossary->id,
				'term'           => 'world',
				'translation'    => 'Welt',
				'part_of_speech' => 'noun',
			)
		);

		$this->assertStatus( 409, $response );
		$this->assertErrorCode( 'glotpress_duplicate_glossary_entry', $response );
	}

	/**
	 * Trimmed terms and empty translations identify the same entry on create and update.
	 */
	public function test_normalized_duplicates_are_rejected_on_create_and_update() {
		list( , $set, $glossary ) = $this->project_glossary();
		$existing = GP::$glossary_entry->create( array( 'glossary_id' => $glossary->id, 'term' => 'world', 'translation' => null, 'part_of_speech' => 'noun', 'last_edited_by' => 1 ) );
		$other = GP::$glossary_entry->create( array( 'glossary_id' => $glossary->id, 'term' => 'other', 'translation' => '', 'part_of_speech' => 'noun', 'last_edited_by' => 1 ) );
		$this->act_as_validator( $set );

		$response = $this->dispatch( 'POST', '/glossary-entries', array( 'glossary_id' => $glossary->id, 'term' => ' world ' ) );
		$this->assertStatus( 409, $response );
		$this->assertErrorCode( 'glotpress_duplicate_glossary_entry', $response );

		$response = $this->dispatch( 'PATCH', '/glossary-entries/' . $other->id, array( 'term' => ' world ' ) );
		$this->assertStatus( 409, $response );
		$this->assertErrorCode( 'glotpress_duplicate_glossary_entry', $response );

		$response = $this->dispatch( 'PATCH', '/glossary-entries/' . $existing->id, array( 'term' => ' world ' ) );
		$this->assertStatus( 200, $response );
	}

	/**
	 * Sad path: anonymous callers may not add entries.
	 */
	public function test_post_item_requires_authentication() {
		$response = $this->dispatch(
			'POST',
			'/glossary-entries',
			array(
				'glossary_id' => 1,
				'term'        => 'term',
			)
		);

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_forbidden', $response );
	}

	/**
	 * Sad path: approving needs the approve right on the glossary's set.
	 */
	public function test_post_item_forbids_users_without_the_right() {
		list( , , $glossary ) = $this->project_glossary();

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch(
			'POST',
			'/glossary-entries',
			array(
				'glossary_id' => $glossary->id,
				'term'        => 'term',
			)
		);

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: an unknown glossary is a 404.
	 */
	public function test_post_item_unknown_glossary_returns_not_found() {
		wp_set_current_user( $this->factory->user->create_admin() );

		$response = $this->dispatch(
			'POST',
			'/glossary-entries',
			array(
				'glossary_id' => 999999,
				'term'        => 'term',
			)
		);

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_glossary_not_found', $response );
	}

	/**
	 * Sad path: the required arguments must be sent.
	 */
	public function test_post_item_rejects_missing_arguments() {
		wp_set_current_user( $this->factory->user->create_admin() );

		$response = $this->dispatch( 'POST', '/glossary-entries', array( 'term' => 'term' ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_missing_callback_param', $response );
	}

	/**
	 * Sad path: an unknown part of speech is rejected.
	 */
	public function test_post_item_rejects_an_unknown_part_of_speech() {
		list( , $set, $glossary ) = $this->project_glossary();

		$this->act_as_validator( $set );

		$response = $this->dispatch(
			'POST',
			'/glossary-entries',
			array(
				'glossary_id'    => $glossary->id,
				'term'           => 'term',
				'part_of_speech' => 'banana',
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: an empty or unprintable term is rejected.
	 */
	public function test_post_item_rejects_invalid_terms() {
		list( , $set, $glossary ) = $this->project_glossary();

		$this->act_as_validator( $set );

		$response = $this->dispatch(
			'POST',
			'/glossary-entries',
			array(
				'glossary_id' => $glossary->id,
				'term'        => '',
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );

		$response = $this->dispatch(
			'POST',
			'/glossary-entries',
			array(
				'glossary_id' => $glossary->id,
				'term'        => "broken\x01term",
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * A PATCH changes only the sent keys.
	 */
	public function test_patch_item_updates_only_the_sent_keys() {
		list( , $set, $glossary ) = $this->project_glossary();

		$entry = $this->make_entry(
			$glossary,
			array(
				'term'           => 'world',
				'translation'    => 'Welt',
				'part_of_speech' => 'verb',
				'comment'        => 'Keep this comment.',
			)
		);

		$this->act_as_validator( $set );

		$response = $this->dispatch(
			'PATCH',
			'/glossary-entries/' . $entry->id,
			array( 'translation' => 'Erde' )
		);

		$this->assertStatus( 200, $response );

		$data = $response->get_data();

		$this->assertSame( 'world', $data['term'] );
		$this->assertSame( 'Erde', $data['translation'] );
		$this->assertSame( 'verb', $data['part_of_speech'] );
		$this->assertSame( 'Keep this comment.', $data['comment'] );

		$stored = GP::$glossary_entry->get( $entry->id );

		$this->assertSame( 'verb', $stored->part_of_speech );
		$this->assertSame( 'Keep this comment.', $stored->comment );
		$this->assertSame( get_current_user_id(), (int) $stored->last_edited_by );
	}

	/**
	 * The entry cannot be moved to another glossary.
	 */
	public function test_patch_item_keeps_the_entry_in_its_glossary() {
		list( , $set, $glossary ) = $this->project_glossary();
		list( , , $other_glossary ) = $this->project_glossary( 'fr' );

		$entry = $this->make_entry( $glossary );

		$this->act_as_validator( $set );

		// glossary_id is not even a PATCH argument; sending it changes nothing.
		$data = $this->dispatch(
			'PATCH',
			'/glossary-entries/' . $entry->id,
			array( 'glossary_id' => $other_glossary->id )
		)->get_data();

		$this->assertSame( $glossary->id, $data['glossary_id'] );
	}

	/**
	 * Sad path: anonymous callers may not edit.
	 */
	public function test_patch_item_requires_authentication() {
		$response = $this->dispatch( 'PATCH', '/glossary-entries/1', array( 'term' => 'x' ) );

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_forbidden', $response );
	}

	/**
	 * Sad path: editing needs the approve right on the entry's glossary's set.
	 */
	public function test_patch_item_forbids_users_without_the_right() {
		list( , , $glossary ) = $this->project_glossary();

		$entry = $this->make_entry( $glossary );

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch( 'PATCH', '/glossary-entries/' . $entry->id, array( 'term' => 'x' ) );

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: an unknown entry is a 404.
	 */
	public function test_patch_item_unknown_id_returns_not_found() {
		wp_set_current_user( $this->factory->user->create_admin() );

		$response = $this->dispatch( 'PATCH', '/glossary-entries/999999', array( 'term' => 'x' ) );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_glossary_entry_not_found', $response );
	}

	/**
	 * Sad path: an unknown part of speech is rejected on update too.
	 */
	public function test_patch_item_rejects_an_unknown_part_of_speech() {
		list( , $set, $glossary ) = $this->project_glossary();

		$entry = $this->make_entry( $glossary );

		$this->act_as_validator( $set );

		$response = $this->dispatch(
			'PATCH',
			'/glossary-entries/' . $entry->id,
			array( 'part_of_speech' => 'banana' )
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * A validator deletes an entry.
	 */
	public function test_delete_item_deletes_an_entry() {
		list( , $set, $glossary ) = $this->project_glossary();

		$entry = $this->make_entry( $glossary );

		$this->act_as_validator( $set );

		$response = $this->dispatch( 'DELETE', '/glossary-entries/' . $entry->id );

		$this->assertStatus( 204, $response );
		$this->assertNull( $response->get_data() );
		$this->assertFalse( GP::$glossary_entry->get( $entry->id ) );
	}

	/**
	 * Sad path: anonymous callers may not delete.
	 */
	public function test_delete_item_requires_authentication() {
		$response = $this->dispatch( 'DELETE', '/glossary-entries/1' );

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_forbidden', $response );
	}

	/**
	 * Sad path: deleting needs the approve right on the entry's glossary's set.
	 */
	public function test_delete_item_forbids_users_without_the_right() {
		list( , , $glossary ) = $this->project_glossary();

		$entry = $this->make_entry( $glossary );

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch( 'DELETE', '/glossary-entries/' . $entry->id );

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: an unknown entry is a 404.
	 */
	public function test_delete_item_unknown_id_returns_not_found() {
		wp_set_current_user( $this->factory->user->create_admin() );

		$response = $this->dispatch( 'DELETE', '/glossary-entries/999999' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_glossary_entry_not_found', $response );
	}

	/**
	 * OPTIONS documents the write arguments.
	 */
	public function test_write_options_document_the_arguments() {
		$data = $this->dispatch( 'OPTIONS', '/glossary-entries' )->get_data();

		$methods = array();
		foreach ( $data['endpoints'] as $endpoint ) {
			foreach ( $endpoint['methods'] as $method ) {
				$methods[ $method ] = $endpoint;
			}
		}

		$this->assertArrayHasKey( 'POST', $methods );

		foreach ( array( 'glossary_id', 'term', 'translation', 'part_of_speech', 'comment' ) as $arg ) {
			$this->assertArrayHasKey( $arg, $methods['POST']['args'] );
		}

		$data = $this->dispatch( 'OPTIONS', '/glossary-entries/1' )->get_data();

		$methods = array();
		foreach ( $data['endpoints'] as $endpoint ) {
			foreach ( $endpoint['methods'] as $method ) {
				$methods[ $method ] = $endpoint;
			}
		}

		$this->assertArrayHasKey( 'PATCH', $methods );
		$this->assertArrayHasKey( 'term', $methods['PATCH']['args'] );
		$this->assertArrayNotHasKey( 'glossary_id', $methods['PATCH']['args'] );
	}

	/**
	 * Builds CSV content for the glossary import.
	 *
	 * @param string $locale The locale the header row names.
	 * @param array  $rows   Data rows; null writes a blank line.
	 * @return string The CSV text.
	 */
	private function csv_content( $locale, $rows ) {
		$file = $this->csv_file( $locale, $rows );

		$content = file_get_contents( $file );
		unlink( $file );

		return $content;
	}

	/**
	 * Builds a CSV file for the glossary import.
	 *
	 * @param string $locale The locale the header row names.
	 * @param array  $rows   Data rows; null writes a blank line.
	 * @return string The file path.
	 */
	private function csv_file( $locale, $rows ) {
		$file = wp_tempnam( 'gp-test-glossary' );
		$f    = fopen( $file, 'w' );

		fputcsv( $f, array( 'en', $locale, 'pos', 'description' ), ',', '"', '' );

		foreach ( $rows as $row ) {
			if ( null === $row ) {
				fwrite( $f, "\n" );
			} else {
				fputcsv( $f, $row, ',', '"', '' );
			}
		}

		fclose( $f );

		return $file;
	}

	/**
	 * The import adds every valid row.
	 */
	public function test_import_items_adds_entries() {
		list( , $set, $glossary ) = $this->project_glossary();
		$this->act_as_validator( $set );

		$response = $this->dispatch(
			'POST',
			'/glossary-entries/import',
			array(
				'glossary_id' => $glossary->id,
				'content'     => $this->csv_content(
					$set->locale,
					array(
						array( 'house', 'Haus', 'noun', '' ),
						array( 'glossary', 'Glossar', 'noun', 'A note' ),
					)
				),
			)
		);

		$this->assertStatus( 200, $response );

		$data = $response->get_data();

		$this->assertSame( $glossary->id, $data['glossary_id'] );
		$this->assertSame( 2, $data['imported'] );
		$this->assertSame( 0, $data['invalid'] );
		$this->assertSame( 0, $data['existing'] );
		$this->assertSame( array(), $data['errors'] );

		$entries = GP::$glossary_entry->by_glossary_id( $glossary->id );

		$this->assertCount( 2, $entries );
		$this->assertSame( get_current_user_id(), (int) $entries[0]->last_edited_by );
	}

	/**
	 * The report counts invalid and existing rows and identifies the invalid ones.
	 */
	public function test_import_items_reports_invalid_and_existing_rows() {
		list( , $set, $glossary ) = $this->project_glossary();
		$this->act_as_validator( $set );

		GP::$glossary_entry->create(
			array(
				'glossary_id'    => $glossary->id,
				'term'           => 'existing',
				'translation'    => 'vorhanden',
				'part_of_speech' => 'noun',
				'comment'        => '',
				'last_edited_by' => 1,
			)
		);

		$data = $this->dispatch(
			'POST',
			'/glossary-entries/import',
			array(
				'glossary_id' => $glossary->id,
				'content'     => $this->csv_content(
					$set->locale,
					array(
						array( 'house', 'Haus', 'noun', '' ),
						array( 'existing', 'vorhanden', 'noun', '' ),
						array( 'broken', 'kaputt', 'banana', '' ),
						array( '', 'leer', 'noun', '' ),
					)
				),
			)
		)->get_data();

		$this->assertSame( 1, $data['imported'] );
		$this->assertSame( 1, $data['existing'] );
		$this->assertSame( 2, $data['invalid'] );
		$this->assertSame(
			array(
				array( 'term' => 'broken', 'row' => 4 ),
				array( 'term' => null, 'row' => 5 ),
			),
			$data['errors']
		);
	}

	/**
	 * The import unescapes values the export prefixed against formulas.
	 */
	public function test_import_items_unescapes_formula_values() {
		list( , $set, $glossary ) = $this->project_glossary();
		$this->act_as_validator( $set );

		$this->dispatch(
			'POST',
			'/glossary-entries/import',
			array(
				'glossary_id' => $glossary->id,
				'content'     => $this->csv_content( $set->locale, array( array( "\t=danger", "\t+plus", 'noun', '' ) ) ),
			)
		);

		$entries = GP::$glossary_entry->by_glossary_id( $glossary->id );

		$this->assertSame( '=danger', $entries[0]->term );
		$this->assertSame( '+plus', $entries[0]->translation );
	}

	/**
	 * Blank lines are skipped and rows with extra columns are read like the legacy screen does:
	 * the two leading and two trailing cells are dropped.
	 */
	public function test_import_items_skips_blank_lines_and_maps_extra_columns() {
		list( , $set, $glossary ) = $this->project_glossary();
		$this->act_as_validator( $set );

		$data = $this->dispatch(
			'POST',
			'/glossary-entries/import',
			array(
				'glossary_id' => $glossary->id,
				'content'     => $this->csv_content(
					$set->locale,
					array(
						array( 'house', 'Haus', 'noun', '' ),
						null,
						array( 'wide', 'breit', 'noun', '', 'fifth column' ),
						array( 'a', 'b', 'tree', 'Baum', 'noun', 'A comment', 'c', 'd' ),
					)
				),
			)
		)->get_data();

		$this->assertSame( 2, $data['imported'] );
		$this->assertSame( 1, $data['invalid'] );
		$this->assertSame( array( array( 'term' => 'noun', 'row' => 4 ) ), $data['errors'] );
	}

	/**
	 * Sad path: the header row must name the glossary's locale.
	 */
	public function test_import_items_rejects_a_header_for_another_locale() {
		list( , $set, $glossary ) = $this->project_glossary();
		$this->act_as_validator( $set );

		$response = $this->dispatch(
			'POST',
			'/glossary-entries/import',
			array(
				'glossary_id' => $glossary->id,
				'content'     => $this->csv_content( 'fr', array( array( 'maison', 'Haus', 'noun', '' ) ) ),
			)
		);

		$this->assertStatus( 422, $response );
		$this->assertErrorCode( 'glotpress_import_failed', $response );
	}

	/**
	 * Sad path: anonymous callers may not import.
	 */
	public function test_import_items_requires_authentication() {
		$response = $this->dispatch(
			'POST',
			'/glossary-entries/import',
			array(
				'glossary_id' => 1,
				'content'     => 'en,de,pos,description',
			)
		);

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_forbidden', $response );
	}

	/**
	 * Sad path: importing needs the approve right.
	 */
	public function test_import_items_forbids_users_without_the_right() {
		list( , , $glossary ) = $this->project_glossary();

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch(
			'POST',
			'/glossary-entries/import',
			array(
				'glossary_id' => $glossary->id,
				'content'     => 'en,de,pos,description',
			)
		);

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: an unknown glossary is a 404.
	 */
	public function test_import_items_unknown_glossary_returns_not_found() {
		wp_set_current_user( $this->factory->user->create_admin() );

		$response = $this->dispatch(
			'POST',
			'/glossary-entries/import',
			array(
				'glossary_id' => 999999,
				'content'     => 'en,de,pos,description',
			)
		);

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_glossary_not_found', $response );
	}

	/**
	 * Sad path: the content argument is required.
	 */
	public function test_import_items_rejects_missing_content() {
		wp_set_current_user( $this->factory->user->create_admin() );

		$response = $this->dispatch( 'POST', '/glossary-entries/import', array( 'glossary_id' => 1 ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_missing_callback_param', $response );
	}

	/**
	 * The file import runs the same parser as the JSON import.
	 */
	public function test_import_items_from_file_uses_the_same_parser() {
		list( , $set, $glossary ) = $this->project_glossary();
		$this->act_as_validator( $set );

		$file = $this->csv_file( $set->locale, array( array( 'house', 'Haus', 'noun', '' ) ) );

		// The REST server reads the upload into the request's file parameters, which
		// rest_do_request() does not populate from $_FILES.
		$request = new WP_REST_Request( 'POST', '/' . GP_REST_NAMESPACE . '/glossary-entries/import-file' );
		$request->set_param( 'glossary_id', $glossary->id );
		$request->set_file_params(
			array(
				'file' => array(
					'name'     => 'glossary.csv',
					'type'     => 'text/csv',
					'tmp_name' => $file,
					'error'    => UPLOAD_ERR_OK,
					'size'     => filesize( $file ),
				),
			)
		);

		$response = rest_do_request( $request );

		unlink( $file );

		$this->assertStatus( 200, $response );
		$this->assertSame( 1, $response->get_data()['imported'] );
	}

	/**
	 * Sad path: the file import requires an uploaded file.
	 */
	public function test_import_items_from_file_requires_a_file() {
		list( , , $glossary ) = $this->project_glossary();
		wp_set_current_user( $this->factory->user->create_admin() );

		$response = $this->dispatch(
			'POST',
			'/glossary-entries/import-file',
			array( 'glossary_id' => $glossary->id )
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * The export returns every entry of the glossary.
	 */
	public function test_export_items_returns_every_entry() {
		list( , $set, $glossary ) = $this->project_glossary();

		$this->make_entry( $glossary, array( 'term' => 'zulu' ) );
		$this->make_entry( $glossary, array( 'term' => 'alpha' ) );

		$response = $this->dispatch( 'GET', '/glossary-entries/export', array( 'glossary_id' => $glossary->id ) );

		$this->assertStatus( 200, $response );

		$data = $response->get_data();

		$this->assertCount( 2, $data );
		$this->assertSame( array( 'alpha', 'zulu' ), wp_list_pluck( $data, 'term' ) );

		foreach ( array( 'term', 'translation', 'part_of_speech', 'comment', 'date_modified' ) as $field ) {
			$this->assertArrayHasKey( $field, $data[0] );
		}

		$this->assertArrayNotHasKey( 'last_edited_by', $data[0] );
	}

	/**
	 * Sad path: an unknown glossary is a 404.
	 */
	public function test_export_items_unknown_glossary_returns_not_found() {
		$response = $this->dispatch( 'GET', '/glossary-entries/export', array( 'glossary_id' => 999999 ) );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_glossary_not_found', $response );
	}

	/**
	 * The export download URL of a project glossary is the legacy project route.
	 */
	public function test_export_file_item_returns_the_project_download_url() {
		$project = $this->factory->project->create( array( 'name' => 'Export', 'slug' => 'export-project' ) );
		$set     = $this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'locale'     => 'de',
			)
		);
		$glossary = GP::$glossary->create_and_select( array( 'translation_set_id' => $set->id ) );

		$data = $this->dispatch( 'GET', '/glossary-entries/export-file', array( 'glossary_id' => $glossary->id ) )->get_data();

		$this->assertSame( 'csv', $data['format'] );
		$this->assertSame( 'export-project-de-glossary.csv', $data['filename'] );
		// The trailing slash depends on the permalink structure, so accept both forms.
		$this->assertMatchesRegularExpression( '#/projects/export-project/de/default/glossary/-export/?$#', $data['url'] );
	}

	/**
	 * The export download URL of a locale glossary is the legacy languages route.
	 */
	public function test_export_file_item_returns_the_locale_download_url() {
		$locale_set = $this->factory->translation_set->create(
			array(
				'project_id' => 0,
				'locale'      => 'de',
			)
		);
		$glossary = GP::$glossary->create_and_select( array( 'translation_set_id' => $locale_set->id ) );

		$data = $this->dispatch( 'GET', '/glossary-entries/export-file', array( 'glossary_id' => $glossary->id ) )->get_data();

		$this->assertSame( 'csv', $data['format'] );
		$this->assertSame( 'de-glossary.csv', $data['filename'] );
		$this->assertMatchesRegularExpression( '#/languages/de/default/glossary/-export/?$#', $data['url'] );
	}

	/**
	 * Sad path: an unknown glossary is a 404.
	 */
	public function test_export_file_item_unknown_glossary_returns_not_found() {
		$response = $this->dispatch( 'GET', '/glossary-entries/export-file', array( 'glossary_id' => 999999 ) );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_glossary_not_found', $response );
	}

	/**
	 * OPTIONS documents the import and export arguments.
	 */
	public function test_import_export_options_document_the_arguments() {
		$data = $this->dispatch( 'OPTIONS', '/glossary-entries/import' )->get_data();

		$this->assertSame( GP_REST_NAMESPACE, $data['namespace'] );
		$this->assertArrayHasKey( 'glossary_id', $data['endpoints'][0]['args'] );
		$this->assertArrayHasKey( 'content', $data['endpoints'][0]['args'] );

		$data = $this->dispatch( 'OPTIONS', '/glossary-entries/export-file' )->get_data();

		$this->assertSame( 'glotpress_glossary_entry_export_file', $data['schema']['title'] );
		$this->assertArrayHasKey( 'glossary_id', $data['endpoints'][0]['args'] );
	}

	/**
	 * The keys every serialized glossary entry has, and nothing else: the editor-only fields
	 * (`last_edited_by`, `user_login`, `user_display_name`) are never part of it.
	 *
	 * @var string[]
	 */
	private $entry_keys = array( 'comment', 'date_modified', 'glossary_id', 'id', 'part_of_speech', 'term', 'translation' );

	/**
	 * Returns the sorted keys of an entry, without the HAL `_links` the collection adds.
	 *
	 * @param array $entry The serialized entry.
	 * @return string[] The keys.
	 */
	private function sorted_keys( $entry ) {
		unset( $entry['_links'] );

		$keys = array_keys( $entry );
		sort( $keys );

		return $keys;
	}

	/**
	 * No glossary-entry response carries the editor-only fields: collection, extended
	 * collection, item, POST, PATCH and the export.
	 */
	public function test_responses_never_carry_the_editor_only_fields() {
		list( , $set, $glossary ) = $this->project_glossary();
		$entry                     = $this->make_entry( $glossary, array( 'term' => 'house' ) );

		$collection = $this->dispatch( 'GET', '/glossary-entries', array( 'glossary_id' => $glossary->id ) )->get_data();
		$this->assertCount( 1, $collection );
		$this->assertSame( $this->entry_keys, $this->sorted_keys( $collection[0] ), 'collection' );

		$extended = $this->dispatch(
			'GET',
			'/glossary-entries',
			array(
				'translation_set_id' => $set->id,
				'extended'           => true,
			)
		)->get_data();
		$this->assertNotEmpty( $extended );
		$this->assertSame( $this->entry_keys, $this->sorted_keys( $extended[0] ), 'extended collection' );

		$item = $this->dispatch( 'GET', '/glossary-entries/' . $entry->id )->get_data();
		$this->assertSame( $this->entry_keys, $this->sorted_keys( $item ), 'item' );

		$export = $this->dispatch( 'GET', '/glossary-entries/export', array( 'glossary_id' => $glossary->id ) )->get_data();
		$this->assertSame( $this->entry_keys, $this->sorted_keys( $export[0] ), 'export' );

		$this->act_as_validator( $set );

		$created = $this->dispatch(
			'POST',
			'/glossary-entries',
			array(
				'glossary_id' => $glossary->id,
				'term'        => 'garden',
				'translation' => 'Garten',
			)
		);
		$this->assertStatus( 201, $created );
		$this->assertSame( $this->entry_keys, $this->sorted_keys( $created->get_data() ), 'POST' );

		$updated = $this->dispatch( 'PATCH', '/glossary-entries/' . $entry->id, array( 'translation' => 'Haus' ) );
		$this->assertStatus( 200, $updated );
		$this->assertSame( $this->entry_keys, $this->sorted_keys( $updated->get_data() ), 'PATCH' );
	}

	/**
	 * Asserts that a URL's path reaches the given legacy router handler.
	 *
	 * The route table is read from a real `GP_Router`, so renaming the legacy route breaks the
	 * test instead of silently leaving the REST URL dangling.
	 *
	 * @param string $url     The absolute URL.
	 * @param array  $handler The expected `array( class, method )`.
	 */
	private function assertUrlMatchesLegacyRoute( $url, $handler ) {
		$router = new GP_Router();
		$router->set_default_routes();

		$property = new ReflectionProperty( 'GP_Router', 'urls' );
		if ( PHP_VERSION_ID < 80100 ) {
			$property->setAccessible( true );
		}
		$routes = $property->getValue( $router );

		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$base = trailingslashit( (string) wp_parse_url( gp_url_public_root(), PHP_URL_PATH ) );

		$this->assertStringStartsWith( $base, $path, 'The URL is under the GlotPress base path.' );

		$uri = urldecode( '/' . rtrim( substr( $path, strlen( $base ) ), '/' ) );

		$matched = null;
		foreach ( $routes as $re => $func ) {
			if ( 0 === strpos( $re, 'get:' ) ) {
				$re = substr( $re, 4 );
			} elseif ( preg_match( '/^[a-z]+:/', $re ) ) {
				continue;
			}

			if ( preg_match( "@^$re$@", $uri ) ) {
				$matched = $func;
				break;
			}
		}

		$this->assertSame( $handler, $matched, "The legacy router sends {$uri} to the export handler." );
	}

	/**
	 * The download URLs reach the legacy glossary export route.
	 */
	public function test_export_file_item_urls_match_the_legacy_route() {
		list( , , $project_glossary ) = $this->project_glossary();
		$locale_set                    = $this->factory->translation_set->create(
			array(
				'project_id' => 0,
				'locale'     => 'fr',
			)
		);
		$locale_glossary               = GP::$glossary->create_and_select( array( 'translation_set_id' => $locale_set->id ) );

		foreach ( array( $project_glossary, $locale_glossary ) as $glossary ) {
			$data = $this->dispatch( 'GET', '/glossary-entries/export-file', array( 'glossary_id' => $glossary->id ) )->get_data();

			$this->assertUrlMatchesLegacyRoute( $data['url'], array( 'GP_Route_Glossary_Entry', 'export_glossary_entries_get' ) );
		}
	}

	/**
	 * In a subdirectory install the download URLs carry the home path exactly once.
	 */
	public function test_export_file_item_urls_in_a_subdirectory_install() {
		list( $project, , $project_glossary ) = $this->project_glossary();
		$locale_set                            = $this->factory->translation_set->create(
			array(
				'project_id' => 0,
				'locale'     => 'fr',
			)
		);
		$locale_glossary                       = GP::$glossary->create_and_select( array( 'translation_set_id' => $locale_set->id ) );

		$previous = get_option( 'home' );
		update_option( 'home', 'http://example.org/blog' );

		$project_url = $this->dispatch( 'GET', '/glossary-entries/export-file', array( 'glossary_id' => $project_glossary->id ) )->get_data()['url'];
		$locale_url  = $this->dispatch( 'GET', '/glossary-entries/export-file', array( 'glossary_id' => $locale_glossary->id ) )->get_data()['url'];

		foreach ( array( $project_url, $locale_url ) as $url ) {
			$this->assertSame( 1, substr_count( $url, '/blog/' ), $url );
			$this->assertStringStartsWith( 'http://example.org/blog/glotpress/', $url );
			$this->assertUrlMatchesLegacyRoute( $url, array( 'GP_Route_Glossary_Entry', 'export_glossary_entries_get' ) );
		}

		update_option( 'home', $previous );

		$this->assertMatchesRegularExpression( '#^http://example\.org/blog/glotpress/projects/' . preg_quote( $project->path, '#' ) . '/de/default/glossary/-export/?$#', $project_url );
		$this->assertMatchesRegularExpression( '#^http://example\.org/blog/glotpress/languages/fr/default/glossary/-export/?$#', $locale_url );
	}

	/**
	 * Sad path: anonymous callers may not import a file.
	 */
	public function test_import_items_from_file_requires_authentication() {
		list( , , $glossary ) = $this->project_glossary();

		$response = $this->dispatch( 'POST', '/glossary-entries/import-file', array( 'glossary_id' => $glossary->id ) );

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_forbidden', $response );
	}

	/**
	 * Sad path: importing a file needs the approve right.
	 */
	public function test_import_items_from_file_forbids_users_without_the_right() {
		list( , $set, $glossary ) = $this->project_glossary();

		wp_set_current_user( $this->factory->user->create() );

		$file    = $this->csv_file( $set->locale, array( array( 'house', 'Haus', 'noun', '' ) ) );
		$request = new WP_REST_Request( 'POST', '/' . GP_REST_NAMESPACE . '/glossary-entries/import-file' );
		$request->set_param( 'glossary_id', $glossary->id );
		$request->set_file_params(
			array(
				'file' => array(
					'name'     => 'glossary.csv',
					'type'     => 'text/csv',
					'tmp_name' => $file,
					'error'    => UPLOAD_ERR_OK,
					'size'     => filesize( $file ),
				),
			)
		);

		$response = rest_do_request( $request );

		unlink( $file );

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: a missing file is a 400 for a validator.
	 */
	public function test_import_items_from_file_missing_file_is_a_400_for_a_validator() {
		list( , $set, $glossary ) = $this->project_glossary();

		$this->act_as_validator( $set );

		$response = $this->dispatch( 'POST', '/glossary-entries/import-file', array( 'glossary_id' => $glossary->id ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * A valid row which cannot be saved is reported with the invalid ones.
	 */
	public function test_import_items_reports_a_failed_insert() {
		global $wpdb;

		list( , $set, $glossary ) = $this->project_glossary();
		$this->act_as_validator( $set );

		$fail_insert = static function ( $query ) {
			return false !== strpos( $query, "'Haus'" ) && 0 === strpos( $query, 'INSERT' ) ? 'SELECT * FROM gp_no_such_table' : $query;
		};
		add_filter( 'query', $fail_insert );
		$suppress = $wpdb->suppress_errors();

		$data = $this->dispatch(
			'POST',
			'/glossary-entries/import',
			array(
				'glossary_id' => $glossary->id,
				'content'     => $this->csv_content(
					$set->locale,
					array(
						array( 'house', 'Haus', 'noun', '' ),
						array( 'bogus', 'x', 'nonsense', '' ),
					)
				),
			)
		)->get_data();

		$wpdb->suppress_errors( $suppress );
		remove_filter( 'query', $fail_insert );

		$this->assertSame( 0, $data['imported'] );
		$this->assertSame( 2, $data['invalid'] );
		$this->assertSame(
			array(
				array( 'term' => 'house', 'row' => 2 ),
				array( 'term' => 'bogus', 'row' => 3 ),
			),
			$data['errors']
		);
	}

	/**
	 * Creating and updating an entry write nothing while another request holds the lock.
	 */
	public function test_writes_are_refused_while_the_glossary_is_locked() {
		list( , $set, $glossary ) = $this->project_glossary();
		$entry                    = $this->make_entry( $glossary, array( 'term' => 'house' ) );
		$this->act_as_validator( $set );

		$fail_lock = static function ( $query ) {
			return false !== strpos( $query, 'SELECT GET_LOCK(' ) ? 'SELECT 0' : $query;
		};
		add_filter( 'query', $fail_lock );

		$created = $this->dispatch(
			'POST',
			'/glossary-entries',
			array(
				'glossary_id' => $glossary->id,
				'term'        => 'tree',
			)
		);
		$updated = $this->dispatch( 'PATCH', '/glossary-entries/' . $entry->id, array( 'term' => 'home' ) );

		remove_filter( 'query', $fail_lock );

		$this->assertStatus( 500, $created );
		$this->assertErrorCode( 'glotpress_glossary_entry_storage_failed', $created );
		$this->assertStatus( 500, $updated );
		$this->assertErrorCode( 'glotpress_glossary_entry_storage_failed', $updated );
		$this->assertCount( 1, GP::$glossary_entry->by_glossary_id( $glossary->id ) );
		$this->assertSame( 'house', GP::$glossary_entry->get( $entry->id )->term );
	}

	/**
	 * The extended listing, paged in SQL, matches the model's merge sorted with
	 * strcasecmp(), page by page.
	 */
	public function test_get_items_extended_pages_like_the_model_merge() {
		list( , $set, $glossary ) = $this->project_glossary();
		$locale_set               = $this->factory->translation_set->create(
			array(
				'project_id' => 0,
				'locale'     => $set->locale,
				'slug'       => $set->slug,
			)
		);
		$locale_glossary          = GP::$glossary->create_and_select( array( 'translation_set_id' => $locale_set->id ) );

		// Terms on which a database collation and strcasecmp() disagree, or which only differ in case.
		foreach ( array( 'ab', 'a_b', 'a{b', 'a[b', 'a-b', 'Apple', 'äpfel', 'Äpfel', 'zebra', 'same' ) as $term ) {
			$this->make_entry( $glossary, array( 'term' => $term ) );
		}
		foreach ( array( 'apple', 'same', 'a b', 'Zoo', 'aZ', 'a1' ) as $term ) {
			$this->make_entry( $locale_glossary, array( 'term' => $term ) );
		}
		$this->make_entry( $locale_glossary, array( 'term' => 'same', 'part_of_speech' => 'verb' ) );

		$expected = GP_Glossary::merge_entries(
			GP::$glossary_entry->by_glossary_id( $glossary->id ),
			GP::$glossary_entry->by_glossary_id( $locale_glossary->id )
		);
		usort(
			$expected,
			function ( $a, $b ) {
				$order = strcasecmp( $a->term, $b->term );
				if ( 0 === $order ) {
					$order = strcasecmp( $a->part_of_speech, $b->part_of_speech );
				}
				return 0 === $order ? $a->id - $b->id : $order;
			}
		);
		$expected = array_map( 'intval', wp_list_pluck( $expected, 'id' ) );

		$params = array(
			'translation_set_id' => $set->id,
			'extended'           => true,
			'per_page'           => 3,
		);
		$ids    = array();

		global $wpdb;

		$selects = array();
		$watch   = static function ( $query ) use ( &$selects, $wpdb ) {
			if ( 0 === strpos( $query, "SELECT * FROM {$wpdb->gp_glossary_entries}" ) ) {
				$selects[] = $query;
			}
			return $query;
		};
		add_filter( 'query', $watch );

		for ( $page = 1; $page <= 6; $page++ ) {
			$response = $this->dispatch( 'GET', '/glossary-entries', $params + array( 'page' => $page ) );
			$this->assertSame( count( $expected ), (int) $response->get_headers()['X-WP-Total'] );
			$ids = array_merge( $ids, $this->ids( $response ) );
		}

		remove_filter( 'query', $watch );

		$this->assertSame( $expected, $ids );

		// The database pages the rows.
		$this->assertCount( 6, $selects );
		foreach ( $selects as $query ) {
			$this->assertStringContainsString( ' LIMIT 3 OFFSET ', $query );
		}

		$response = $this->dispatch( 'GET', '/glossary-entries', array( 'term' => 'SAME' ) + $params );
		$this->assertSame( 2, (int) $response->get_headers()['X-WP-Total'] );
		$this->assertSame( array( 'noun', 'verb' ), wp_list_pluck( $response->get_data(), 'part_of_speech' ) );
		$this->assertSame( (int) $glossary->id, $response->get_data()[0]['glossary_id'] );
	}

	/**
	 * A field registered with register_rest_field() is served.
	 */
	public function test_get_item_serves_additional_fields() {
		global $wp_rest_additional_fields;

		list( , , $glossary ) = $this->project_glossary();
		$entry                = $this->make_entry( $glossary );
		register_rest_field( 'glotpress_glossary_entry', 'extra', array( 'get_callback' => '__return_true' ) );

		$data = $this->dispatch( 'GET', '/glossary-entries/' . $entry->id )->get_data();
		unset( $wp_rest_additional_fields['glotpress_glossary_entry'] );

		$this->assertTrue( $data['extra'] );
	}

	/**
	 * Sad path: a value that does not fit its column is a storage failure, not a success.
	 */
	public function test_patch_reports_a_term_the_column_cannot_hold() {
		wp_set_current_user( $this->factory->user->create_admin() );
		$set      = $this->factory->translation_set->create_with_project_and_locale();
		$glossary = GP::$glossary->create_and_select( array( 'translation_set_id' => $set->id ) );
		$entry    = GP::$glossary_entry->create_and_select(
			array(
				'glossary_id'    => $glossary->id,
				'term'           => 'term',
				'part_of_speech' => 'noun',
				'translation'    => 'Begriff',
				'last_edited_by' => get_current_user_id(),
			)
		);

		$response = $this->dispatch( 'PATCH', '/glossary-entries/' . $entry->id, array( 'term' => str_repeat( 'a', 300 ) ) );

		$this->assertStatus( 500, $response );
		$this->assertErrorCode( 'glotpress_glossary_entry_storage_failed', $response );
		$this->assertSame( 'term', GP::$glossary_entry->get( $entry->id )->term );
	}

	/**
	 * Sad path: an import waits for the glossary's lock, and stores nothing without it.
	 */
	public function test_an_import_is_refused_while_the_glossary_is_locked() {
		list( , $set, $glossary ) = $this->project_glossary();
		$this->act_as_validator( $set );

		$fail_lock = static function ( $query ) {
			return false !== strpos( $query, 'SELECT GET_LOCK(' ) ? 'SELECT 0' : $query;
		};
		add_filter( 'query', $fail_lock );

		$response = $this->dispatch(
			'POST',
			'/glossary-entries/import',
			array(
				'glossary_id' => $glossary->id,
				'content'     => "en,{$set->locale},pos,description\ntree,Baum,noun,\n",
			)
		);

		remove_filter( 'query', $fail_lock );

		$this->assertStatus( 500, $response );
		$this->assertErrorCode( 'glotpress_glossary_entry_storage_failed', $response );
		$this->assertFalse( GP::$glossary_entry->find_one( array( 'glossary_id' => $glossary->id ) ) );
	}

	/**
	 * offset skips entries.
	 */
	public function test_get_items_respects_offset() {
		list( , , $glossary ) = $this->project_glossary();

		foreach ( array( 'alpha', 'beta', 'gamma' ) as $term ) {
			$this->make_entry( $glossary, array( 'term' => $term ) );
		}

		$all      = $this->ids( $this->dispatch( 'GET', '/glossary-entries', array( 'glossary_id' => $glossary->id ) ) );
		$response = $this->dispatch( 'GET', '/glossary-entries', array( 'glossary_id' => $glossary->id, 'offset' => 1 ) );

		$this->assertStatus( 200, $response );
		$this->assertCount( 3, $all );
		$this->assertSame( array_slice( $all, 1 ), $this->ids( $response ) );
		$this->assertSame( 3, (int) $response->get_headers()['X-WP-Total'] );
	}

	/**
	 * Data provider: every part of speech.
	 *
	 * @return array[]
	 */
	public function parts_of_speech() {
		$data = array();
		foreach ( array( 'noun', 'verb', 'adjective', 'adverb', 'interjection', 'conjunction', 'preposition', 'pronoun', 'expression', 'abbreviation' ) as $part ) {
			$data[ $part ] = array( $part );
		}

		return $data;
	}

	/**
	 * Every part of speech is stored and returned as sent.
	 *
	 * @dataProvider parts_of_speech
	 *
	 * @param string $part The part of speech.
	 */
	public function test_post_item_stores_each_part_of_speech( $part ) {
		list( , $set, $glossary ) = $this->project_glossary();

		$this->act_as_validator( $set );

		$response = $this->dispatch(
			'POST',
			'/glossary-entries',
			array(
				'glossary_id'    => $glossary->id,
				'term'           => 'world',
				'translation'    => 'Welt',
				'part_of_speech' => $part,
			)
		);

		$this->assertStatus( 201, $response );
		$this->assertSame( $part, $response->get_data()['part_of_speech'] );
		$this->assertSame( $part, GP::$glossary_entry->get( $response->get_data()['id'] )->part_of_speech );
	}

	/**
	 * Data provider: a field a PATCH can change and its new value.
	 *
	 * @return array[]
	 */
	public function patched_entry_fields() {
		return array(
			'term'           => array( 'term', 'planet' ),
			'translation'    => array( 'translation', 'Erde' ),
			'comment'        => array( 'comment', 'A celestial body.' ),
			'part_of_speech' => array( 'part_of_speech', 'adjective' ),
		);
	}

	/**
	 * A PATCH changes the sent field and keeps the others.
	 *
	 * @dataProvider patched_entry_fields
	 *
	 * @param string $field The field.
	 * @param string $value The new value.
	 */
	public function test_patch_item_changes_each_field( $field, $value ) {
		list( , $set, $glossary ) = $this->project_glossary();

		$original = array(
			'term'           => 'world',
			'translation'    => 'Welt',
			'part_of_speech' => 'noun',
			'comment'        => 'The earth.',
		);
		$entry    = $this->make_entry( $glossary, $original );

		$this->act_as_validator( $set );

		$response = $this->dispatch( 'PATCH', '/glossary-entries/' . $entry->id, array( $field => $value ) );

		$this->assertStatus( 200, $response );

		$stored = GP::$glossary_entry->get( $entry->id );

		foreach ( array_merge( $original, array( $field => $value ) ) as $name => $expected ) {
			$this->assertSame( $expected, $response->get_data()[ $name ], $name );
			$this->assertSame( $expected, $stored->$name, $name );
		}
	}
}
