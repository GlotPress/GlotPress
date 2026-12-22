<?php
/**
 * Tests for the REST API translation set endpoints.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

/**
 * @covers GP_REST_Translation_Sets_Controller
 */
class GP_Test_REST_Translation_Sets_Controller extends GP_UnitTestCase_REST {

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
	 * The collection lists translation sets.
	 */
	public function test_get_items_returns_sets() {
		$project = $this->factory->project->create();
		$set     = $this->factory->translation_set->create( array( 'project_id' => $project->id ) );

		$response = $this->dispatch( 'GET', '/translation-sets' );

		$this->assertStatus( 200, $response );
		$this->assertSame( array( $set->id ), $this->ids( $response ) );
	}

	/**
	 * project_id limits the collection to one project's sets.
	 */
	public function test_get_items_filters_by_project_id() {
		$project = $this->factory->project->create( array( 'name' => 'One' ) );
		$other   = $this->factory->project->create( array( 'name' => 'Two' ) );

		$wanted = $this->factory->translation_set->create( array( 'project_id' => $project->id ) );
		$this->factory->translation_set->create( array( 'project_id' => $other->id ) );

		$response = $this->dispatch( 'GET', '/translation-sets', array( 'project_id' => $project->id ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( array( $wanted->id ), $this->ids( $response ) );
	}

	/**
	 * locale limits the collection to one locale.
	 */
	public function test_get_items_filters_by_locale() {
		$project = $this->factory->project->create();

		$german = $this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'locale'     => 'de',
			)
		);
		$this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'locale'     => 'fr',
				'slug'       => 'another',
			)
		);

		$response = $this->dispatch( 'GET', '/translation-sets', array( 'locale' => 'de' ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( array( $german->id ), $this->ids( $response ) );
	}

	/**
	 * slug limits the collection to one slug.
	 */
	public function test_get_items_filters_by_slug() {
		$project = $this->factory->project->create();

		$default = $this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'slug'       => 'default',
			)
		);
		$this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'locale'     => 'fr',
				'slug'       => 'informal',
			)
		);

		$response = $this->dispatch( 'GET', '/translation-sets', array( 'slug' => 'default' ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( array( $default->id ), $this->ids( $response ) );
	}

	/**
	 * Sad path: an unknown locale is rejected rather than silently matching nothing.
	 */
	public function test_get_items_rejects_unknown_locale() {
		$response = $this->dispatch( 'GET', '/translation-sets', array( 'locale' => 'zzz' ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'glotpress_invalid_locale', $response );
	}

	/**
	 * The collection is ordered by project, then name, then ID.
	 */
	public function test_get_items_are_ordered() {
		$project = $this->factory->project->create();

		$beta  = $this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'name'       => 'Beta',
				'locale'     => 'de',
			)
		);
		$alpha = $this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'name'       => 'Alpha',
				'locale'     => 'de',
				'slug'       => 'second',
			)
		);

		$response = $this->dispatch( 'GET', '/translation-sets' );

		$this->assertSame( array( $alpha->id, $beta->id ), $this->ids( $response ) );
	}

	/**
	 * Pagination headers reflect the total.
	 */
	public function test_get_items_sends_pagination_headers() {
		$project = $this->factory->project->create();

		$this->factory->translation_set->create( array( 'project_id' => $project->id ) );
		$this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'locale'     => 'de',
			)
		);
		$this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'locale'     => 'fr',
				'slug'       => 'fr',
			)
		);

		$response = $this->dispatch( 'GET', '/translation-sets', array( 'per_page' => 2 ) );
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
		$one = $this->factory->project->create();
		$two = $this->factory->project->create();

		$this->factory->translation_set->create( array( 'project_id' => $one->id, 'locale' => 'de' ) );
		$this->factory->translation_set->create( array( 'project_id' => $two->id, 'locale' => 'de' ) );

		$response = $this->dispatch( 'GET', '/translation-sets', array( 'per_page' => 1, 'locale' => 'de' ) );
		$headers  = $response->get_headers();

		$this->assertSame( 2, (int) $headers['X-WP-Total'] );

		$link = $headers['Link'];

		$this->assertStringContainsString( '/glotpress/v1/translation-sets?', $link );
		$this->assertStringContainsString( 'locale', $link );
		$this->assertStringContainsString( 'rel="next"', $link );
		$this->assertStringContainsString( 'rel="last"', $link );
	}

	/**
	 * offset skips items.
	 */
	public function test_get_items_respects_offset() {
		$project = $this->factory->project->create();

		$this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'name'       => 'Alpha',
			)
		);
		$second = $this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'name'       => 'Beta',
				'locale'     => 'de',
			)
		);

		$response = $this->dispatch( 'GET', '/translation-sets', array( 'offset' => 1 ) );

		$this->assertSame( array( $second->id ), $this->ids( $response ) );
	}

	/**
	 * Sad path: page and offset together are rejected.
	 */
	public function test_get_items_rejects_page_and_offset_together() {
		$response = $this->dispatch(
			'GET',
			'/translation-sets',
			array(
				'page'   => 1,
				'offset' => 1,
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'glotpress_invalid_pagination', $response );
	}

	/**
	 * Sad path: per_page above the maximum is rejected.
	 */
	public function test_get_items_rejects_per_page_above_maximum() {
		$response = $this->dispatch( 'GET', '/translation-sets', array( 'per_page' => GP_REST_Controller::MAX_PER_PAGE + 1 ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: project_id below the minimum is rejected.
	 */
	public function test_get_items_rejects_invalid_project_id() {
		$response = $this->dispatch( 'GET', '/translation-sets', array( 'project_id' => 0 ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * A single set is returned by ID.
	 */
	public function test_get_item_returns_the_set() {
		$project = $this->factory->project->create();
		$set     = $this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'name'       => 'German',
				'locale'     => 'de',
			)
		);

		$response = $this->dispatch( 'GET', '/translation-sets/' . $set->id );

		$this->assertStatus( 200, $response );

		$data = $response->get_data();

		$this->assertSame( $set->id, $data['id'] );
		$this->assertSame( 'German', $data['name'] );
		$this->assertSame( 'default', $data['slug'] );
		$this->assertSame( $project->id, $data['project_id'] );
		$this->assertSame( 'de', $data['locale'] );
		$this->assertSame( 'de_DE', $data['wp_locale'] );
	}

	/**
	 * The item carries the documented fields with the documented types.
	 */
	public function test_get_item_returns_documented_fields() {
		$set      = $this->factory->translation_set->create();
		$response = $this->dispatch( 'GET', '/translation-sets/' . $set->id );

		$data = $response->get_data();

		foreach ( array( 'name', 'slug', 'locale' ) as $field ) {
			$this->assertArrayHasKey( $field, $data );
			$this->assertIsString( $data[ $field ] );
		}

		foreach ( array( 'id', 'project_id' ) as $field ) {
			$this->assertArrayHasKey( $field, $data );
			$this->assertIsInt( $data[ $field ] );
		}

		$counts = array(
			'current_count',
			'untranslated_count',
			'waiting_count',
			'changesrequested_count',
			'fuzzy_count',
			'warnings_count',
			'all_count',
			'percent_translated',
		);

		foreach ( $counts as $field ) {
			$this->assertArrayHasKey( $field, $data );
			$this->assertIsInt( $data[ $field ] );
		}

		$this->assertArrayHasKey( 'last_modified', $data );
	}

	/**
	 * Counts reflect the translations of the set.
	 */
	public function test_get_item_counts_reflect_translations() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		$this->factory->translation->create_with_original_for_translation_set(
			$set,
			array( 'status' => 'current' )
		);
		$this->factory->translation->create_with_original_for_translation_set(
			$set,
			array( 'status' => 'waiting' )
		);

		// A third original without any translation.
		$this->factory->original->create( array( 'project_id' => $set->project_id ) );

		wp_cache_delete( $set->id, 'translation_set_status_breakdown' );

		$data = $this->dispatch( 'GET', '/translation-sets/' . $set->id )->get_data();

		$this->assertSame( 1, $data['current_count'] );
		$this->assertSame( 1, $data['waiting_count'] );
		$this->assertSame( 1, $data['untranslated_count'] );
		$this->assertSame( 3, $data['all_count'] );
		$this->assertSame( 33, $data['percent_translated'] );
	}

	/**
	 * last_modified is null while the set has no current translations.
	 */
	public function test_get_item_last_modified_is_null_without_translations() {
		$set = $this->factory->translation_set->create();

		$data = $this->dispatch( 'GET', '/translation-sets/' . $set->id )->get_data();

		$this->assertNull( $data['last_modified'] );
	}

	/**
	 * The item links to itself, the collection and its project.
	 */
	public function test_get_item_links() {
		$set      = $this->factory->translation_set->create();
		$response = $this->dispatch( 'GET', '/translation-sets/' . $set->id );
		$links    = $response->get_links();

		$this->assertArrayHasKey( 'self', $links );
		$this->assertStringEndsWith( '/glotpress/v1/translation-sets/' . $set->id, $links['self'][0]['href'] );
		$this->assertArrayHasKey( 'collection', $links );
		$this->assertArrayHasKey( 'up', $links );
		$this->assertStringEndsWith( '/glotpress/v1/projects/' . $set->project_id, $links['up'][0]['href'] );
	}

	/**
	 * Sad path: an unknown ID is a 404 with a stable code.
	 */
	public function test_get_item_unknown_id_returns_not_found() {
		$response = $this->dispatch( 'GET', '/translation-sets/999999' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_translation_set_not_found', $response );
	}

	/**
	 * Sad path: ID 0 is not a translation set.
	 */
	public function test_get_item_zero_id_returns_not_found() {
		$response = $this->dispatch( 'GET', '/translation-sets/0' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_translation_set_not_found', $response );
	}

	/**
	 * Sad path: a non-numeric ID does not match the route.
	 */
	public function test_get_item_non_numeric_id_returns_rest_no_route() {
		$response = $this->dispatch( 'GET', '/translation-sets/abc' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'rest_no_route', $response );
	}

	/**
	 * Sad path: an unsupported method is a route error.
	 */
	public function test_unsupported_method_returns_rest_no_route() {
		$response = $this->dispatch( 'PUT', '/translation-sets' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'rest_no_route', $response );
	}

	/**
	 * OPTIONS documents the collection and the item schema.
	 */
	public function test_options_documents_the_schema() {
		$data = $this->dispatch( 'OPTIONS', '/translation-sets' )->get_data();

		$this->assertSame( GP_REST_NAMESPACE, $data['namespace'] );
		$this->assertArrayHasKey( 'schema', $data );
		$this->assertArrayHasKey( 'project_id', $data['schema']['properties'] );
		$this->assertArrayHasKey( 'percent_translated', $data['schema']['properties'] );
		$this->assertArrayHasKey( 'project_id', $data['endpoints'][0]['args'] );
	}

	/**
	 * Creates a user with the write right on the given projects and makes them the
	 * current one.
	 *
	 * @param int[] $project_ids The projects the user may write to.
	 * @return int The user ID.
	 */
	private function act_as_writer_of( $project_ids ) {
		$user_id = $this->factory->user->create();

		foreach ( (array) $project_ids as $project_id ) {
			GP::$permission->create(
				array(
					'user_id'     => $user_id,
					'action'      => 'write',
					'object_type' => 'project',
					'object_id'   => $project_id,
				)
			);
		}

		wp_set_current_user( $user_id );

		return $user_id;
	}

	/**
	 * A writer of the project creates a set.
	 */
	public function test_post_item_creates_a_set() {
		$project = $this->factory->project->create();

		$this->act_as_writer_of( array( $project->id ) );

		$response = $this->dispatch(
			'POST',
			'/translation-sets',
			array(
				'project_id' => $project->id,
				'locale'     => 'de',
			)
		);

		$this->assertStatus( 201, $response );
		$this->assertStringEndsWith( '/translation-sets/' . $response->get_data()['id'], $response->get_headers()['Location'] );

		$data = $response->get_data();

		$this->assertSame( (int) $project->id, $data['project_id'] );
		$this->assertSame( 'de', $data['locale'] );
		$this->assertSame( 'German', $data['name'] );
		$this->assertSame( 'default', $data['slug'] );

		$stored = GP::$translation_set->get( $data['id'] );

		$this->assertSame( 'German', $stored->name );
	}

	/**
	 * The sent name and slug are used instead of the defaults.
	 */
	public function test_post_item_honours_the_sent_name_and_slug() {
		$project = $this->factory->project->create();

		$this->act_as_writer_of( array( $project->id ) );

		$data = $this->dispatch(
			'POST',
			'/translation-sets',
			array(
				'project_id' => $project->id,
				'locale'     => 'de',
				'name'       => 'Deutsch (Sie)',
				'slug'       => 'formal',
			)
		)->get_data();

		$this->assertSame( 'Deutsch (Sie)', $data['name'] );
		$this->assertSame( 'formal', $data['slug'] );
	}

	/**
	 * Sad path: a project and locale can have only one set per slug.
	 */
	public function test_post_item_rejects_duplicate_sets() {
		$project = $this->factory->project->create();
		$this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'locale'     => 'de',
				'slug'       => 'default',
			)
		);

		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/translation-sets',
			array(
				'project_id' => $project->id,
				'locale'     => 'de',
			)
		);

		$this->assertStatus( 409, $response );
		$this->assertErrorCode( 'glotpress_duplicate_translation_set', $response );
	}

	/**
	 * Normalized slugs are used in create and batch preview duplicate checks.
	 */
	public function test_normalized_slug_collisions_are_reported() {
		$project = $this->factory->project->create();
		$this->factory->translation_set->create( array( 'project_id' => $project->id, 'locale' => 'de', 'slug' => 'formal' ) );
		$this->act_as_admin();

		$response = $this->dispatch( 'POST', '/translation-sets', array( 'project_id' => $project->id, 'locale' => 'de', 'slug' => 'Formal' ) );
		$this->assertStatus( 409, $response );
		$this->assertErrorCode( 'glotpress_duplicate_translation_set', $response );

		$data = $this->dispatch( 'POST', '/translation-sets/batch', array( 'project_id' => $project->id, 'sets' => array( array( 'locale' => 'de', 'slug' => 'Formal' ) ), 'dry_run' => true ) )->get_data();
		$this->assertSame( 'formal', $data['results'][0]['slug'] );
		$this->assertSame( 'exists', $data['results'][0]['result'] );
	}

	/**
	 * PATCH uses the model's locale fallback for an explicit empty name.
	 */
	public function test_patch_item_normalizes_name_with_the_stored_locale() {
		$set = $this->factory->translation_set->create( array( 'name' => 'Custom', 'locale' => 'de', 'slug' => 'formal' ) );
		$this->act_as_admin();

		$response = $this->dispatch( 'PATCH', '/translation-sets/' . $set->id, array( 'name' => '' ) );
		$this->assertStatus( 200, $response );

		$stored = GP::$translation_set->get( $set->id );
		$this->assertSame( GP_Locales::by_slug( 'de' )->english_name, $stored->name );
		$this->assertSame( 'formal', $stored->slug );
	}

	/**
	 * Sad path: anonymous callers may not create sets.
	 */
	public function test_post_item_requires_authentication() {
		$project = $this->factory->project->create();

		$response = $this->dispatch(
			'POST',
			'/translation-sets',
			array(
				'project_id' => $project->id,
				'locale'     => 'de',
			)
		);

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_forbidden', $response );
	}

	/**
	 * Sad path: a validator of a set may not create sets in its project.
	 */
	public function test_post_item_forbids_users_without_the_right() {
		$project = $this->factory->project->create();

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch(
			'POST',
			'/translation-sets',
			array(
				'project_id' => $project->id,
				'locale'     => 'de',
			)
		);

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: an unknown project is a 404.
	 */
	public function test_post_item_unknown_project_returns_not_found() {
		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/translation-sets',
			array(
				'project_id' => 999999,
				'locale'     => 'de',
			)
		);

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_project_not_found', $response );
	}

	/**
	 * Sad path: the locale must exist; the code is the one the locale filter answers.
	 */
	public function test_post_item_rejects_unknown_locales() {
		$project = $this->factory->project->create();

		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/translation-sets',
			array(
				'project_id' => $project->id,
				'locale'     => 'zzz',
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'glotpress_invalid_locale', $response );
	}

	/**
	 * A PATCH changes only the sent keys.
	 */
	public function test_patch_item_updates_only_the_sent_keys() {
		$project = $this->factory->project->create();
		$set     = $this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'locale'     => 'de',
				'name'       => 'German',
				'slug'       => 'default',
			)
		);

		$this->act_as_writer_of( array( $project->id ) );

		$data = $this->dispatch( 'PATCH', '/translation-sets/' . $set->id, array( 'name' => 'Deutsch' ) )->get_data();

		$this->assertSame( 'Deutsch', $data['name'] );
		$this->assertSame( 'default', $data['slug'] );
		$this->assertSame( 'de', $data['locale'] );
	}

	/**
	 * Sad path: a slug collision within the project and locale is a 409.
	 */
	public function test_patch_item_rejects_slug_collisions() {
		$project = $this->factory->project->create();
		$set     = $this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'locale'     => 'de',
				'slug'       => 'default',
			)
		);
		$this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'locale'     => 'de',
				'slug'       => 'formal',
			)
		);

		$this->act_as_admin();

		$response = $this->dispatch( 'PATCH', '/translation-sets/' . $set->id, array( 'slug' => 'formal' ) );

		$this->assertStatus( 409, $response );
		$this->assertErrorCode( 'glotpress_duplicate_translation_set', $response );
	}

	/**
	 * Sad path: anonymous callers may not edit.
	 */
	public function test_patch_item_requires_authentication() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		$response = $this->dispatch( 'PATCH', '/translation-sets/' . $set->id, array( 'name' => 'X' ) );

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_forbidden', $response );
	}

	/**
	 * Sad path: editing needs the write right on the set's project.
	 */
	public function test_patch_item_forbids_users_without_the_right() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch( 'PATCH', '/translation-sets/' . $set->id, array( 'name' => 'X' ) );

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: an unknown set is a 404.
	 */
	public function test_patch_item_unknown_id_returns_not_found() {
		$this->act_as_admin();

		$response = $this->dispatch( 'PATCH', '/translation-sets/999999', array( 'name' => 'X' ) );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_translation_set_not_found', $response );
	}

	/**
	 * Deleting a set takes its translations and glossary with it.
	 */
	public function test_delete_item_deletes_the_set_and_its_contents() {
		$project = $this->factory->project->create();
		$set     = $this->factory->translation_set->create( array( 'project_id' => $project->id, 'locale' => 'de' ) );

		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'status'     => '+active',
			)
		);
		$this->factory->translation->create(
			array(
				'original_id'        => $original->id,
				'translation_set_id' => $set->id,
				'translation_0'      => 'Hallo',
			)
		);
		GP::$glossary->create_and_select( array( 'translation_set_id' => $set->id ) );

		$this->act_as_admin();

		$response = $this->dispatch( 'DELETE', '/translation-sets/' . $set->id );

		$this->assertStatus( 204, $response );
		$this->assertNull( $response->get_data() );
		$this->assertFalse( GP::$translation_set->get( $set->id ) );
		$this->assertSame( array(), GP::$translation->find_many( array( 'translation_set_id' => $set->id ) ) );
		$this->assertFalse( GP::$glossary->by_set_id( $set->id ) );
	}

	/**
	 * Sad path: anonymous callers may not delete.
	 */
	public function test_delete_item_requires_authentication() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		$response = $this->dispatch( 'DELETE', '/translation-sets/' . $set->id );

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_forbidden', $response );
	}

	/**
	 * Sad path: deleting needs the delete right on the set's project.
	 */
	public function test_delete_item_forbids_users_without_the_right() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		// The write right does not include deleting.
		$this->act_as_writer_of( array( $set->project_id ) );

		$response = $this->dispatch( 'DELETE', '/translation-sets/' . $set->id );

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: an unknown set is a 404.
	 */
	public function test_delete_item_unknown_id_returns_not_found() {
		$this->act_as_admin();

		$response = $this->dispatch( 'DELETE', '/translation-sets/999999' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_translation_set_not_found', $response );
	}

	/**
	 * Creates a GlotPress admin and makes them the current user.
	 *
	 * @return int The user ID.
	 */
	private function act_as_admin() {
		$user_id = $this->factory->user->create_admin();
		wp_set_current_user( $user_id );

		return $user_id;
	}

	/**
	 * OPTIONS documents the write arguments.
	 */
	public function test_write_options_document_the_arguments() {
		$data = $this->dispatch( 'OPTIONS', '/translation-sets' )->get_data();

		$methods = array();
		foreach ( $data['endpoints'] as $endpoint ) {
			foreach ( $endpoint['methods'] as $method ) {
				$methods[ $method ] = $endpoint;
			}
		}

		$this->assertArrayHasKey( 'POST', $methods );
		$this->assertArrayHasKey( 'project_id', $methods['POST']['args'] );
		$this->assertArrayHasKey( 'locale', $methods['POST']['args'] );

		$data = $this->dispatch( 'OPTIONS', '/translation-sets/1' )->get_data();

		$methods = array();
		foreach ( $data['endpoints'] as $endpoint ) {
			foreach ( $endpoint['methods'] as $method ) {
				$methods[ $method ] = $endpoint;
			}
		}

		$this->assertArrayHasKey( 'PATCH', $methods );
		$this->assertArrayHasKey( 'name', $methods['PATCH']['args'] );
		$this->assertArrayNotHasKey( 'project_id', $methods['PATCH']['args'] );
	}

	/**
	 * A writer creates sets for a list of locales in one batch.
	 */
	public function test_batch_creates_sets_for_locales() {
		$project = $this->factory->project->create();

		$this->act_as_writer_of( array( $project->id ) );

		$response = $this->dispatch(
			'POST',
			'/translation-sets/batch',
			array(
				'project_id' => $project->id,
				'locales'    => array( 'de', 'fr' ),
			)
		);

		$this->assertStatus( 200, $response );

		$data = $response->get_data();

		$this->assertSame( (int) $project->id, $data['project_id'] );
		$this->assertFalse( $data['dry_run'] );
		$this->assertCount( 2, $data['results'] );

		foreach ( $data['results'] as $result ) {
			$this->assertSame( 'created', $result['result'] );
			$this->assertSame( 'default', $result['slug'] );
			$this->assertSame( $result['locale'], $result['set']['locale'] );
			$this->assertSame( $result['name'], $result['set']['name'] );
		}

		$this->assertSame( 'German', $data['results'][0]['name'] );
		$this->assertSame( 'French (France)', $data['results'][1]['name'] );

		$sets = GP::$translation_set->by_project_id( $project->id );

		$this->assertCount( 2, $sets );
	}

	/**
	 * Explicit set definitions carry their own slug and name.
	 */
	public function test_batch_accepts_explicit_sets() {
		$project = $this->factory->project->create();

		$this->act_as_writer_of( array( $project->id ) );

		$data = $this->dispatch(
			'POST',
			'/translation-sets/batch',
			array(
				'project_id' => $project->id,
				'sets'       => array(
					array(
						'locale' => 'de',
						'slug'  => 'formal',
						'name'  => 'Deutsch (Sie)',
					),
				),
			)
		)->get_data();

		$this->assertSame( 'created', $data['results'][0]['result'] );
		$this->assertSame( 'formal', $data['results'][0]['slug'] );
		$this->assertSame( 'Deutsch (Sie)', $data['results'][0]['name'] );

		$set = GP::$translation_set->by_project_id_slug_and_locale( $project->id, 'formal', 'de' );

		$this->assertSame( 'Deutsch (Sie)', $set->name );
	}

	/**
	 * A dry run reports what would happen without creating anything.
	 */
	public function test_batch_dry_run_previews_without_creating() {
		$project = $this->factory->project->create();

		$this->act_as_writer_of( array( $project->id ) );

		$data = $this->dispatch(
			'POST',
			'/translation-sets/batch',
			array(
				'project_id' => $project->id,
				'locales'    => array( 'de', 'de' ),
				'dry_run'    => true,
			)
		)->get_data();

		$this->assertTrue( $data['dry_run'] );
		$this->assertSame( 'would_create', $data['results'][0]['result'] );
		$this->assertArrayNotHasKey( 'set', $data['results'][0] );

		// A repeated entry is reported as existing, without an ID in a dry run.
		$this->assertSame( 'exists', $data['results'][1]['result'] );
		$this->assertArrayNotHasKey( 'set_id', $data['results'][1] );

		// Nothing was created.
		$this->assertSame( array(), GP::$translation_set->by_project_id( $project->id ) );
	}

	/**
	 * Existing and invalid entries are reported per entry.
	 */
	public function test_batch_reports_existing_and_invalid_entries() {
		$project = $this->factory->project->create();
		$this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'locale'     => 'de',
				'slug'       => 'default',
			)
		);

		$this->act_as_admin();

		$data = $this->dispatch(
			'POST',
			'/translation-sets/batch',
			array(
				'project_id' => $project->id,
				'locales'    => array( 'de', 'zzz', 'fr' ),
			)
		)->get_data();

		$this->assertSame( 'exists', $data['results'][0]['result'] );
		$this->assertArrayHasKey( 'set_id', $data['results'][0] );

		$this->assertSame( 'invalid_locale', $data['results'][1]['result'] );

		$this->assertSame( 'created', $data['results'][2]['result'] );
		$this->assertCount( 2, GP::$translation_set->by_project_id( $project->id ) );
	}

	/**
	 * A repeated entry within one run is reported as existing.
	 */
	public function test_batch_reports_repeated_entries_as_existing() {
		$project = $this->factory->project->create();

		$this->act_as_writer_of( array( $project->id ) );

		$data = $this->dispatch(
			'POST',
			'/translation-sets/batch',
			array(
				'project_id' => $project->id,
				'locales'    => array( 'de', 'de' ),
			)
		)->get_data();

		$this->assertSame( 'created', $data['results'][0]['result'] );
		$this->assertSame( 'exists', $data['results'][1]['result'] );
		$this->assertArrayHasKey( 'set_id', $data['results'][1] );
		$this->assertCount( 1, GP::$translation_set->by_project_id( $project->id ) );
	}

	/**
	 * Sad path: the two list forms cannot be combined.
	 */
	public function test_batch_rejects_both_forms() {
		$project = $this->factory->project->create();

		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/translation-sets/batch',
			array(
				'project_id' => $project->id,
				'locales'    => array( 'de' ),
				'sets'       => array( array( 'locale' => 'fr' ) ),
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: one of the list forms is required.
	 */
	public function test_batch_requires_locales_or_sets() {
		$project = $this->factory->project->create();

		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/translation-sets/batch',
			array( 'project_id' => $project->id )
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: anonymous callers may not batch.
	 */
	public function test_batch_requires_authentication() {
		$response = $this->dispatch(
			'POST',
			'/translation-sets/batch',
			array(
				'project_id' => 1,
				'locales'    => array( 'de' ),
			)
		);

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_forbidden', $response );
	}

	/**
	 * Sad path: the batch needs the write right on the project.
	 */
	public function test_batch_forbids_users_without_the_right() {
		$project = $this->factory->project->create();

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch(
			'POST',
			'/translation-sets/batch',
			array(
				'project_id' => $project->id,
				'locales'    => array( 'de' ),
			)
		);

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: an unknown project is a 404.
	 */
	public function test_batch_unknown_project_returns_not_found() {
		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/translation-sets/batch',
			array(
				'project_id' => 999999,
				'locales'    => array( 'de' ),
			)
		);

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_project_not_found', $response );
	}

	/**
	 * OPTIONS documents the batch arguments.
	 */
	public function test_batch_options_document_the_arguments() {
		$data = $this->dispatch( 'OPTIONS', '/translation-sets/batch' )->get_data();

		$this->assertSame( GP_REST_NAMESPACE, $data['namespace'] );

		foreach ( array( 'project_id', 'locales', 'sets', 'dry_run' ) as $arg ) {
			$this->assertArrayHasKey( $arg, $data['endpoints'][0]['args'] );
		}
	}

	/**
	 * Builds PO text for the import tests.
	 *
	 * @param array $entries Entries as arrays with `msgid`, `msgstr` and optional
	 *                        `comments` and `references`.
	 * @return string The PO text.
	 */
	private function po( $entries ) {
		$content = '';

		foreach ( $entries as $entry ) {
			if ( ! empty( $entry['comments'] ) ) {
				$content .= '#. ' . $entry['comments'] . "\n";
			}

			if ( ! empty( $entry['references'] ) ) {
				$content .= '#: ' . $entry['references'] . "\n";
			}

			$content .= 'msgid "' . $entry['msgid'] . '"' . "\n";
			$content .= 'msgstr "' . ( isset( $entry['msgstr'] ) ? $entry['msgstr'] : '' ) . '"' . "\n\n";
		}

		return $content;
	}

	/**
	 * Creates a project with a de set and one original.
	 *
	 * @return array `[ project, set, original ]`.
	 */
	private function import_fixture() {
		$project = $this->factory->project->create();
		$set     = $this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'locale'     => 'de',
			)
		);
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'singular'   => 'Hello world',
				'status'     => '+active',
			)
		);

		return array( $project, $set, $original );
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
	 * An approver imports translations as waiting.
	 */
	public function test_import_items_imports_translations() {
		list( , $set, $original ) = $this->import_fixture();

		$this->act_as_validator( $set );

		$response = $this->dispatch(
			'POST',
			'/translation-sets/' . $set->id . '/import',
			array(
				'format'  => 'po',
				'content' => $this->po( array( array( 'msgid' => 'Hello world', 'msgstr' => 'Hallo Welt' ) ) ),
			)
		);

		$this->assertStatus( 200, $response );

		$data = $response->get_data();

		$this->assertSame( (int) $set->id, $data['translation_set_id'] );
		$this->assertSame( 'po', $data['format'] );
		$this->assertSame( 'waiting', $data['status'] );
		$this->assertSame( 1, $data['imported'] );

		$translation = GP::$translation->find_one(
			array(
				'original_id'        => $original->id,
				'translation_set_id' => $set->id,
				'status'             => 'waiting',
			)
		);

		$this->assertNotFalse( $translation );
		$this->assertSame( 'Hallo Welt', $translation->translation_0 );
	}

	/**
	 * An approver may import as current.
	 */
	public function test_import_items_imports_as_current_for_approvers() {
		list( , $set, ) = $this->import_fixture();

		$this->act_as_validator( $set );

		$data = $this->dispatch(
			'POST',
			'/translation-sets/' . $set->id . '/import',
			array(
				'format'  => 'po',
				'content' => $this->po( array( array( 'msgid' => 'Hello world', 'msgstr' => 'Hallo Welt' ) ) ),
				'status'  => 'current',
			)
		)->get_data();

		$this->assertSame( 'current', $data['status'] );
		$this->assertSame( 1, $data['imported'] );

		$this->assertSame(
			1,
			count( GP::$translation->find_many( array( 'translation_set_id' => $set->id, 'status' => 'current' ) ) )
		);
	}

	/**
	 * A waiting-only importer may import as waiting, but not as current.
	 */
	public function test_import_items_allows_waiting_importers_for_waiting_only() {
		list( , $set, ) = $this->import_fixture();

		$user_id = $this->factory->user->create();
		GP::$permission->create(
			array(
				'user_id'     => $user_id,
				'action'      => 'import-waiting',
				'object_type' => 'translation-set',
				'object_id'   => $set->id,
			)
		);
		wp_set_current_user( $user_id );

		$response = $this->dispatch(
			'POST',
			'/translation-sets/' . $set->id . '/import',
			array(
				'format'  => 'po',
				'content' => $this->po( array( array( 'msgid' => 'Hello world', 'msgstr' => 'Hallo Welt' ) ) ),
			)
		);

		$this->assertStatus( 200, $response );
		$this->assertSame( 1, $response->get_data()['imported'] );

		$response = $this->dispatch(
			'POST',
			'/translation-sets/' . $set->id . '/import',
			array(
				'format'  => 'po',
				'content' => $this->po( array( array( 'msgid' => 'Hello world', 'msgstr' => 'Hallo Welt' ) ) ),
				'status'  => 'current',
			)
		);

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * The file import runs the same parser as the JSON import.
	 */
	public function test_import_items_from_file_uses_the_same_parser() {
		list( , $set, ) = $this->import_fixture();

		$this->act_as_validator( $set );

		$content = $this->po( array( array( 'msgid' => 'Hello world', 'msgstr' => 'Hallo Welt' ) ) );
		$file    = tempnam( get_temp_dir(), 'gp-test-import' );
		file_put_contents( $file, $content );

		// The REST server reads the upload into the request's file parameters, which
		// rest_do_request() does not populate from $_FILES.
		$request = new WP_REST_Request( 'POST', '/' . GP_REST_NAMESPACE . '/translation-sets/' . $set->id . '/import-file' );
		$request->set_file_params(
			array(
				'file' => array(
					'name'     => 'import.po',
					'type'     => 'text/x-po',
					'tmp_name' => $file,
					'error'    => UPLOAD_ERR_OK,
					'size'     => strlen( $content ),
				),
			)
		);

		$response = rest_do_request( $request );

		unlink( $file );

		$this->assertStatus( 200, $response );
		$this->assertSame( 'po', $response->get_data()['format'] );
		$this->assertSame( 1, $response->get_data()['imported'] );
	}

	/**
	 * A file whose strings match nothing reports zero.
	 */
	public function test_import_items_reports_zero_when_nothing_matches() {
		list( , $set, ) = $this->import_fixture();

		$this->act_as_validator( $set );

		$data = $this->dispatch(
			'POST',
			'/translation-sets/' . $set->id . '/import',
			array(
				'format'  => 'po',
				'content' => $this->po( array( array( 'msgid' => 'Not in the project', 'msgstr' => 'Nicht dabei' ) ) ),
			)
		)->get_data();

		$this->assertSame( 0, $data['imported'] );
	}

	/**
	 * Sad path: unparseable content is a 422.
	 */
	public function test_import_items_rejects_unparseable_content() {
		list( , $set, ) = $this->import_fixture();

		$this->act_as_validator( $set );

		$response = $this->dispatch(
			'POST',
			'/translation-sets/' . $set->id . '/import',
			array(
				'format'  => 'po',
				'content' => "this is not a PO file {\x01\x02",
			)
		);

		$this->assertStatus( 422, $response );
		$this->assertErrorCode( 'glotpress_import_failed', $response );
	}

	/**
	 * Sad path: anonymous callers may not import.
	 */
	public function test_import_items_requires_authentication() {
		list( , $set, ) = $this->import_fixture();

		$response = $this->dispatch(
			'POST',
			'/translation-sets/' . $set->id . '/import',
			array(
				'format'  => 'po',
				'content' => 'msgid ""',
			)
		);

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_forbidden', $response );
	}

	/**
	 * Sad path: importing needs one of the import rights.
	 */
	public function test_import_items_forbids_users_without_the_right() {
		list( , $set, ) = $this->import_fixture();

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch(
			'POST',
			'/translation-sets/' . $set->id . '/import',
			array(
				'format'  => 'po',
				'content' => 'msgid ""',
			)
		);

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: an unknown set is a 404.
	 */
	public function test_import_items_unknown_set_returns_not_found() {
		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/translation-sets/999999/import',
			array(
				'format'  => 'po',
				'content' => 'msgid ""',
			)
		);

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_translation_set_not_found', $response );
	}

	/**
	 * Sad path: the JSON endpoint rejects an unknown format.
	 */
	public function test_import_items_rejects_an_unknown_format() {
		list( , $set, ) = $this->import_fixture();

		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/translation-sets/' . $set->id . '/import',
			array(
				'format'  => 'banana',
				'content' => 'msgid ""',
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: only waiting and current are importable statuses.
	 */
	public function test_import_items_rejects_an_unknown_status() {
		list( , $set, ) = $this->import_fixture();

		$this->act_as_admin();

		$response = $this->dispatch(
			'POST',
			'/translation-sets/' . $set->id . '/import',
			array(
				'format'  => 'po',
				'content' => 'msgid ""',
				'status'  => 'fuzzy',
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: the file endpoint requires an uploaded file.
	 */
	public function test_import_items_from_file_requires_a_file() {
		list( , $set, ) = $this->import_fixture();

		$this->act_as_admin();

		$response = $this->dispatch( 'POST', '/translation-sets/' . $set->id . '/import-file' );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * The export returns the entries with their translations.
	 */
	public function test_export_items_returns_the_entries() {
		list( , $set, $original ) = $this->import_fixture();

		$this->factory->translation->create(
			array(
				'original_id'        => $original->id,
				'translation_set_id' => $set->id,
				'translation_0'      => 'Hallo Welt',
				'status'             => 'current',
			)
		);

		$data = $this->dispatch( 'GET', '/translation-sets/' . $set->id . '/export' )->get_data();

		$this->assertCount( 1, $data );
		$this->assertSame( 'Hello world', $data[0]['singular'] );
		$this->assertNull( $data[0]['plural'] );
		$this->assertNull( $data[0]['context'] );
		$this->assertSame( array( 'Hallo Welt', null ), $data[0]['translations'] );
	}

	/**
	 * The default export follows the export route: current strings and untranslated
	 * originals; the status filter narrows it.
	 */
	public function test_export_items_status_filter() {
		list( , $set, $original ) = $this->import_fixture();

		$this->factory->translation->create(
			array(
				'original_id'        => $original->id,
				'translation_set_id' => $set->id,
				'translation_0'      => 'Hallo Welt',
				'status'             => 'current',
			)
		);

		$other = $this->factory->original->create(
			array(
				'project_id' => $set->project_id,
				'singular'   => 'Goodbye world',
				'status'     => '+active',
			)
		);
		$this->factory->translation->create(
			array(
				'original_id'        => $other->id,
				'translation_set_id' => $set->id,
				'translation_0'      => 'Auf Wiedersehen',
				'status'             => 'waiting',
			)
		);

		// The default follows the export route: the current string and the untranslated one.
		$data = $this->dispatch( 'GET', '/translation-sets/' . $set->id . '/export' )->get_data();

		$this->assertCount( 2, $data );

		$data = $this->dispatch( 'GET', '/translation-sets/' . $set->id . '/export', array( 'status' => 'current' ) )->get_data();

		$this->assertCount( 1, $data );
		$this->assertSame( 'Hello world', $data[0]['singular'] );

		$data = $this->dispatch( 'GET', '/translation-sets/' . $set->id . '/export', array( 'status' => 'waiting' ) )->get_data();

		$this->assertCount( 1, $data );
		$this->assertSame( 'Goodbye world', $data[0]['singular'] );
	}

	/**
	 * Sad path: an unknown set is a 404.
	 */
	public function test_export_items_unknown_set_returns_not_found() {
		$response = $this->dispatch( 'GET', '/translation-sets/999999/export' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_translation_set_not_found', $response );
	}

	/**
	 * The export download URL points at the legacy export route.
	 */
	public function test_export_file_item_returns_the_download_url() {
		list( $project, $set, ) = $this->import_fixture();

		$data = $this->dispatch( 'GET', '/translation-sets/' . $set->id . '/export-file', array( 'format' => 'po' ) )->get_data();

		$this->assertSame( 'po', $data['format'] );
		$this->assertSame( $project->path . '-de.po', $data['filename'] );
		$this->assertMatchesRegularExpression( '#/projects/' . $project->path . '/de/default/export-translations/?\\?format=po$#', $data['url'] );
	}

	/**
	 * Sad path: an unknown format is rejected.
	 */
	public function test_export_file_item_rejects_an_unknown_format() {
		list( , $set, ) = $this->import_fixture();

		$response = $this->dispatch( 'GET', '/translation-sets/' . $set->id . '/export-file', array( 'format' => 'banana' ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: an unknown set is a 404.
	 */
	public function test_export_file_item_unknown_set_returns_not_found() {
		$response = $this->dispatch( 'GET', '/translation-sets/999999/export-file', array( 'format' => 'po' ) );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_translation_set_not_found', $response );
	}

	/**
	 * OPTIONS documents the import and export arguments.
	 */
	public function test_import_export_options_document_the_arguments() {
		$data = $this->dispatch( 'OPTIONS', '/translation-sets/1/import' )->get_data();

		$this->assertSame( GP_REST_NAMESPACE, $data['namespace'] );
		$this->assertArrayHasKey( 'format', $data['endpoints'][0]['args'] );
		$this->assertArrayHasKey( 'content', $data['endpoints'][0]['args'] );

		$data = $this->dispatch( 'OPTIONS', '/translation-sets/1/export-file' )->get_data();

		$this->assertSame( 'glotpress_translation_set_export_file', $data['schema']['title'] );
		$this->assertArrayHasKey( 'format', $data['endpoints'][0]['args'] );
	}

	/**
	 * Dispatches a multipart import-file request with an uploaded file.
	 *
	 * @param int    $set_id  The set ID.
	 * @param string $content The file contents.
	 * @param array  $params  Extra request parameters.
	 * @return WP_REST_Response The response.
	 */
	private function import_file_request( $set_id, $content, $params = array() ) {
		$file = tempnam( get_temp_dir(), 'gp-test-import' );
		file_put_contents( $file, $content );

		$request = new WP_REST_Request( 'POST', '/' . GP_REST_NAMESPACE . '/translation-sets/' . $set_id . '/import-file' );
		$request->set_file_params(
			array(
				'file' => array(
					'name'     => 'import.po',
					'type'     => 'text/x-po',
					'tmp_name' => $file,
					'error'    => UPLOAD_ERR_OK,
					'size'     => strlen( $content ),
				),
			)
		);

		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		$response = rest_do_request( $request );

		unlink( $file );

		return $response;
	}

	/**
	 * Sad path: anonymous callers may not import a file.
	 */
	public function test_import_items_from_file_requires_authentication() {
		list( , $set, ) = $this->import_fixture();

		$response = $this->import_file_request( $set->id, $this->po( array( array( 'msgid' => 'Hello world', 'msgstr' => 'Hallo' ) ) ) );

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_forbidden', $response );
	}

	/**
	 * Sad path: importing a file needs one of the import rights.
	 */
	public function test_import_items_from_file_forbids_users_without_the_right() {
		list( , $set, ) = $this->import_fixture();

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->import_file_request( $set->id, $this->po( array( array( 'msgid' => 'Hello world', 'msgstr' => 'Hallo' ) ) ) );

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: a waiting-only importer cannot import a file as current.
	 */
	public function test_import_items_from_file_status_current_needs_the_approve_right() {
		list( , $set, ) = $this->import_fixture();

		$user_id = $this->factory->user->create();
		GP::$permission->create(
			array(
				'user_id'     => $user_id,
				'action'      => 'import-waiting',
				'object_type' => 'translation-set',
				'object_id'   => $set->id,
			)
		);
		wp_set_current_user( $user_id );

		$content = $this->po( array( array( 'msgid' => 'Hello world', 'msgstr' => 'Hallo Welt' ) ) );

		$response = $this->import_file_request( $set->id, $content, array( 'status' => 'current' ) );

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );

		// The waiting import is allowed.
		$response = $this->import_file_request( $set->id, $content, array( 'status' => 'waiting' ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( 1, $response->get_data()['imported'] );
	}

	/**
	 * Sad path: the import-waiting right of another set does not allow a waiting file import.
	 */
	public function test_import_items_from_file_status_waiting_needs_the_import_waiting_right() {
		list( , $set, ) = $this->import_fixture();
		$other          = $this->factory->translation_set->create(
			array(
				'project_id' => $set->project_id,
				'locale'     => 'fr',
			)
		);

		$user_id = $this->factory->user->create();
		GP::$permission->create(
			array(
				'user_id'     => $user_id,
				'action'      => 'import-waiting',
				'object_type' => 'translation-set',
				'object_id'   => $other->id,
			)
		);
		wp_set_current_user( $user_id );

		$response = $this->import_file_request( $set->id, $this->po( array( array( 'msgid' => 'Hello world', 'msgstr' => 'Hallo' ) ) ), array( 'status' => 'waiting' ) );

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: the JSON import rejects the same status gates.
	 */
	public function test_import_items_status_waiting_needs_the_import_waiting_right() {
		list( , $set, ) = $this->import_fixture();

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch(
			'POST',
			'/translation-sets/' . $set->id . '/import',
			array(
				'format'  => 'po',
				'content' => 'msgid ""',
				'status'  => 'waiting',
			)
		);

		$this->assertStatus( 403, $response );
	}

	/**
	 * Sad path: a missing file is a 400 for a user allowed to import.
	 */
	public function test_import_items_from_file_missing_file_is_a_400_for_an_importer() {
		list( , $set, ) = $this->import_fixture();

		$this->act_as_validator( $set );

		$response = $this->dispatch( 'POST', '/translation-sets/' . $set->id . '/import-file' );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sets `home` to a subdirectory install for the duration of a test.
	 *
	 * @return string The previous value.
	 */
	private function use_subdirectory_home() {
		$previous = get_option( 'home' );
		update_option( 'home', 'http://example.org/blog' );

		return $previous;
	}

	/**
	 * Asserts that a URL's path matches the legacy router route with the given handler.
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
	 * The export-file URL carries the home path once in a subdirectory install and reaches the
	 * legacy export route.
	 */
	public function test_export_file_item_url_in_a_subdirectory_install() {
		list( $project, $set, ) = $this->import_fixture();

		$previous = $this->use_subdirectory_home();

		$data = $this->dispatch( 'GET', '/translation-sets/' . $set->id . '/export-file', array( 'format' => 'po' ) )->get_data();

		update_option( 'home', $previous );

		$this->assertSame( 1, substr_count( $data['url'], '/blog/' ), $data['url'] );
		$this->assertStringStartsWith( 'http://example.org/blog/', $data['url'] );
		$this->assertMatchesRegularExpression( '#^http://example\.org/blog/glotpress/projects/' . preg_quote( $project->path, '#' ) . '/de/default/export-translations/?\?format=po$#', $data['url'] );

		$this->use_subdirectory_home();
		$this->assertUrlMatchesLegacyRoute( $data['url'], array( 'GP_Route_Translation', 'export_translations_get' ) );
		update_option( 'home', $previous );
	}

	/**
	 * The export-file URL matches the legacy route on a plain install too.
	 */
	public function test_export_file_item_url_matches_the_legacy_route() {
		list( , $set, ) = $this->import_fixture();

		$data = $this->dispatch( 'GET', '/translation-sets/' . $set->id . '/export-file', array( 'format' => 'po' ) )->get_data();

		$this->assertUrlMatchesLegacyRoute( $data['url'], array( 'GP_Route_Translation', 'export_translations_get' ) );
	}

	/**
	 * Sad path: the locale is validated by the same code on create and on the filter.
	 */
	public function test_post_item_and_filter_answer_the_same_code_for_an_unknown_locale() {
		$project = $this->factory->project->create();

		$this->act_as_admin();

		$create = $this->dispatch( 'POST', '/translation-sets', array( 'project_id' => $project->id, 'locale' => 'zzz' ) );
		$filter = $this->dispatch( 'GET', '/translation-sets', array( 'locale' => 'zzz' ) );

		$this->assertStatus( 400, $create );
		$this->assertStatus( 400, $filter );
		$this->assertErrorCode( 'glotpress_invalid_locale', $create );
		$this->assertErrorCode( 'glotpress_invalid_locale', $filter );
	}

	/**
	 * Creates a set with a visible and a hidden (priority -2) original, both with current translations.
	 *
	 * @return GP_Translation_Set The set.
	 */
	private function hidden_original_fixture() {
		$project = $this->factory->project->create();
		$set     = $this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'locale'     => 'de',
			)
		);

		foreach ( array(
			'Visible string' => 0,
			'Hidden string'  => -2,
		) as $singular => $priority ) {
			$original = $this->factory->original->create(
				array(
					'project_id' => $project->id,
					'singular'   => $singular,
					'priority'   => $priority,
					'status'     => '+active',
				)
			);
			$this->factory->translation->create(
				array(
					'original_id'        => $original->id,
					'translation_set_id' => $set->id,
					'translation_0'      => 'Uebersetzt',
					'status'             => 'current',
				)
			);
		}

		wp_cache_delete( $set->id, 'translation_set_status_breakdown' );

		return $set;
	}

	/**
	 * Hidden originals are left out of the counts for callers without the write right and
	 * included for writers, in the item and the collection, exactly as the set's count methods say.
	 */
	public function test_counts_respect_hidden_originals() {
		$set = $this->hidden_original_fixture();

		$fields = array( 'current_count', 'untranslated_count', 'waiting_count', 'changesrequested_count', 'fuzzy_count', 'warnings_count', 'all_count', 'percent_translated' );

		$expect = function () use ( $set, $fields ) {
			// A fresh instance: the count methods memoise on the object.
			$fresh    = GP::$translation_set->get( $set->id );
			$expected = array();
			foreach ( $fields as $field ) {
				$expected[ $field ] = (int) $fresh->$field();
			}

			return $expected;
		};

		$check = function ( $expected ) use ( $set, $fields ) {
			$item       = $this->dispatch( 'GET', '/translation-sets/' . $set->id )->get_data();
			$collection = $this->dispatch( 'GET', '/translation-sets', array( 'project_id' => $set->project_id ) )->get_data();

			foreach ( $fields as $field ) {
				$this->assertSame( $expected[ $field ], $item[ $field ], "item {$field}" );
				$this->assertSame( $expected[ $field ], $collection[0][ $field ], "collection {$field}" );
			}
		};

		// Anonymous: the hidden original is invisible.
		$public = $expect();
		$this->assertSame( 1, $public['current_count'] );
		$this->assertSame( 1, $public['all_count'] );
		$check( $public );

		// A writer of the project sees both.
		$this->act_as_writer_of( array( $set->project_id ) );
		$private = $expect();
		$this->assertSame( 2, $private['current_count'] );
		$this->assertSame( 2, $private['all_count'] );
		$check( $private );
	}

	/**
	 * The JSON export leaves hidden originals out for callers without the write right, like the
	 * legacy export, and includes them for writers.
	 */
	public function test_export_items_omits_hidden_originals_for_callers_without_write() {
		$set = $this->hidden_original_fixture();

		$anonymous = wp_list_pluck( $this->dispatch( 'GET', '/translation-sets/' . $set->id . '/export' )->get_data(), 'singular' );

		$this->assertSame( array( 'Visible string' ), $anonymous );

		$this->act_as_writer_of( array( $set->project_id ) );

		$writer = wp_list_pluck( $this->dispatch( 'GET', '/translation-sets/' . $set->id . '/export' )->get_data(), 'singular' );
		sort( $writer );

		$this->assertSame( array( 'Hidden string', 'Visible string' ), $writer );
	}

	/**
	 * The collection's last_modified is what the database holds, and the page is primed with
	 * one query instead of one per row.
	 */
	public function test_get_items_last_modified_matches_the_database() {
		global $wpdb;

		$first  = $this->hidden_original_fixture();
		$second = $this->factory->translation_set->create_with_project_and_locale();

		wp_cache_flush();

		$queries = 0;
		$filter  = static function ( $query ) use ( &$queries, $wpdb ) {
			if ( false !== strpos( $query, 'date_modified' ) && false !== strpos( $query, "FROM {$wpdb->gp_translations}" ) ) {
				++$queries;
			}

			return $query;
		};

		add_filter( 'query', $filter );
		$collection = $this->dispatch( 'GET', '/translation-sets' )->get_data();
		remove_filter( 'query', $filter );

		$this->assertCount( 2, $collection );
		$this->assertSame( 1, $queries );

		$by_id = array_column( $collection, 'last_modified', 'id' );

		foreach ( array( $first, $second ) as $set ) {
			$expected = $wpdb->get_var( $wpdb->prepare( "SELECT date_modified FROM {$wpdb->gp_translations} WHERE translation_set_id = %d AND status = 'current' ORDER BY date_modified DESC LIMIT 1", $set->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

			$this->assertSame( $expected, $by_id[ $set->id ] );
			$this->assertSame( $expected ? $expected : false, GP::$translation->last_modified( $set ) );
		}

		$this->assertNotNull( $by_id[ $first->id ] );
		$this->assertNull( $by_id[ $second->id ] );
	}

	/**
	 * A batch takes at most one page worth of entries.
	 */
	public function test_batch_caps_the_number_of_entries() {
		$project = $this->factory->project->create();
		$this->act_as_admin();

		$count = GP_REST_Controller::MAX_PER_PAGE + 1;

		foreach ( array(
			'locales' => array_fill( 0, $count, 'de' ),
			'sets'    => array_fill( 0, $count, array( 'locale' => 'de' ) ),
		) as $argument => $value ) {
			$response = $this->dispatch(
				'POST',
				'/translation-sets/batch',
				array(
					'project_id' => $project->id,
					$argument    => $value,
				)
			);

			$this->assertStatus( 400, $response, $argument );
			$this->assertErrorCode( 'rest_invalid_param', $response, $argument );
		}

		$this->assertSame( array(), GP::$translation_set->by_project_id( $project->id ) );
	}

	/**
	 * The batch report matches its registered schema, and the result enum lists what is emitted.
	 */
	public function test_batch_report_matches_the_schema() {
		$project = $this->factory->project->create();
		$this->act_as_admin();

		$schema = $this->dispatch( 'OPTIONS', '/translation-sets/batch' )->get_data()['schema'];
		$this->assertSame( 'glotpress_translation_set_batch_report', $schema['title'] );

		$item = $schema['properties']['results']['items']['properties'];
		$set  = $this->dispatch( 'OPTIONS', '/translation-sets' )->get_data()['schema'];
		$this->assertSame( array_keys( $set['properties'] ), array_keys( $item['set']['properties'] ) );

		$request = array(
			'project_id' => $project->id,
			'sets'       => array(
				array( 'locale' => 'de' ),
				array( 'locale' => 'de' ),
				array( 'locale' => 'zzz' ),
				array(
					'locale' => 'fr',
					'slug'   => '!!!',
				),
			),
		);

		$codes = array();
		foreach ( array( true, false, false ) as $dry_run ) {
			$response = $this->dispatch( 'POST', '/translation-sets/batch', $request + array( 'dry_run' => $dry_run ) );
			$data     = json_decode( wp_json_encode( $response->get_data() ), true );

			$this->assertStatus( 200, $response );
			$this->assertTrue( rest_validate_value_from_schema( $data, $schema ) );

			foreach ( $data['results'] as $result ) {
				$codes[ $result['result'] ] = true;
				$this->assertSame( array(), array_diff( array_keys( $result ), array_keys( $item ) ) );
			}
		}

		$this->assertEqualSets( $item['result']['enum'], array_keys( $codes ) );
	}

	/**
	 * The export entries match their registered schema.
	 */
	public function test_export_entries_match_the_schema() {
		list( $project, $set, ) = $this->import_fixture();

		$this->factory->original->create(
			array(
				'project_id' => $project->id,
				'context'    => 'menu',
				'singular'   => 'One file',
				'plural'     => 'Many files',
				'status'     => '+active',
			)
		);

		$schema = $this->dispatch( 'OPTIONS', '/translation-sets/' . $set->id . '/export' )->get_data()['schema'];
		$this->assertSame( 'glotpress_translation_set_export_entry', $schema['title'] );

		$entries = json_decode( wp_json_encode( $this->dispatch( 'GET', '/translation-sets/' . $set->id . '/export' )->get_data() ), true );
		$this->assertCount( 2, $entries );

		foreach ( $entries as $entry ) {
			$this->assertTrue( rest_validate_value_from_schema( $entry, $schema ) );
			$this->assertSame( array_keys( $schema['properties'] ), array_keys( $entry ) );
		}
	}

	/**
	 * Runs a competing write when a statement is about to run, then lets the statement run.
	 *
	 * @param string   $needle Part of the statement.
	 * @param callable $write  The competing write.
	 * @return callable The `query` filter, to remove afterwards.
	 */
	private function before_query( $needle, $write ) {
		$done   = false;
		$filter = static function ( $query ) use ( $needle, $write, &$done ) {
			if ( ! $done && false !== strpos( $query, $needle ) ) {
				$done = true;
				$write();
			}

			return $query;
		};

		add_filter( 'query', $filter );

		return $filter;
	}

	/**
	 * A set that appears before the lock is held, or between the check and the insert, is a
	 * duplicate and not a storage failure.
	 */
	public function test_post_item_answers_conflict_for_a_concurrently_created_set() {
		global $wpdb;

		$this->act_as_admin();

		foreach ( array( 'GET_LOCK', "INSERT INTO `{$wpdb->gp_translation_sets}`" ) as $needle ) {
			$project = $this->factory->project->create();
			$filter  = $this->before_query(
				$needle,
				static function () use ( $project ) {
					GP::$translation_set->create(
						array(
							'project_id' => $project->id,
							'locale'     => 'de',
							'slug'       => 'default',
							'name'       => 'First',
						)
					);
				}
			);

			$response = $this->dispatch(
				'POST',
				'/translation-sets',
				array(
					'project_id' => $project->id,
					'locale'     => 'de',
				)
			);
			remove_filter( 'query', $filter );

			$this->assertStatus( 409, $response, $needle );
			$this->assertErrorCode( 'glotpress_duplicate_translation_set', $response, $needle );
		}
	}

	/**
	 * A batch reports a concurrently created set as existing.
	 */
	public function test_batch_reports_a_concurrently_created_set_as_existing() {
		global $wpdb;

		$this->act_as_admin();

		foreach ( array( 'GET_LOCK', "INSERT INTO `{$wpdb->gp_translation_sets}`" ) as $needle ) {
			$project = $this->factory->project->create();
			$filter  = $this->before_query(
				$needle,
				static function () use ( $project ) {
					GP::$translation_set->create(
						array(
							'project_id' => $project->id,
							'locale'     => 'de',
							'slug'       => 'default',
							'name'       => 'First',
						)
					);
				}
			);

			$response = $this->dispatch(
				'POST',
				'/translation-sets/batch',
				array(
					'project_id' => $project->id,
					'locales'    => array( 'de' ),
				)
			);
			remove_filter( 'query', $filter );

			$result = $response->get_data()['results'][0];

			$this->assertSame( 'exists', $result['result'], $needle );
			$this->assertSame( (int) GP::$translation_set->by_project_id_slug_and_locale( $project->id, 'default', 'de' )->id, $result['set_id'], $needle );
		}
	}

	/**
	 * A slug taken while a set is being renamed is a duplicate and not a storage failure.
	 */
	public function test_patch_item_answers_conflict_for_a_concurrently_taken_slug() {
		global $wpdb;

		$this->act_as_admin();

		foreach ( array( 'GET_LOCK', "UPDATE `{$wpdb->gp_translation_sets}`" ) as $needle ) {
			list( $project, $set, ) = $this->import_fixture();

			$filter = $this->before_query(
				$needle,
				static function () use ( $project ) {
					GP::$translation_set->create(
						array(
							'project_id' => $project->id,
							'locale'     => 'de',
							'slug'       => 'taken',
							'name'       => 'First',
						)
					);
				}
			);

			$response = $this->dispatch( 'PATCH', '/translation-sets/' . $set->id, array( 'slug' => 'taken' ) );
			remove_filter( 'query', $filter );

			$this->assertStatus( 409, $response, $needle );
			$this->assertErrorCode( 'glotpress_duplicate_translation_set', $response, $needle );
		}
	}

	/**
	 * An unknown explicit format of an upload is rejected, not replaced by the extension.
	 */
	public function test_import_items_from_file_rejects_an_unknown_explicit_format() {
		list( , $set, ) = $this->import_fixture();
		$this->act_as_validator( $set );

		foreach ( array( 'nope', 'php' ) as $format ) {
			$response = $this->import_file_request( $set->id, $this->po( array( array( 'msgid' => 'Hello world' ) ) ), array( 'format' => $format ) );

			$this->assertStatus( 400, $response, $format );
			$this->assertErrorCode( 'rest_invalid_param', $response, $format );
		}
	}

	/**
	 * Fields registered for translation sets are served.
	 */
	public function test_registered_fields_are_served() {
		list( , $set, ) = $this->import_fixture();

		register_rest_field(
			'glotpress_translation_set',
			'gp_test_field',
			array(
				'get_callback' => static function ( $data ) {
					return 'set-' . $data['id'];
				},
				'schema'       => array( 'type' => 'string' ),
			)
		);

		$item       = $this->dispatch( 'GET', '/translation-sets/' . $set->id )->get_data();
		$collection = $this->dispatch( 'GET', '/translation-sets' )->get_data();
		unset( $GLOBALS['wp_rest_additional_fields']['glotpress_translation_set'] );

		$this->assertSame( 'set-' . $set->id, $item['gp_test_field'] );
		$this->assertSame( 'set-' . $set->id, $collection[0]['gp_test_field'] );
	}

	/**
	 * Creates sets whose counts differ in every way the breakdown distinguishes.
	 *
	 * @return GP_Translation_Set[] The sets.
	 */
	private function count_fixtures() {
		$mixed = $this->hidden_original_fixture();

		foreach ( array(
			array( 'waiting', 0, null ),
			array( 'waiting', -2, array( array( 'placeholder' => 'Missing' ) ) ),
			array( 'current', 0, array( array( 'placeholder' => 'Missing' ) ) ),
			array( 'changesrequested', 0, null ),
			array( 'changesrequested', -2, null ),
			array( 'rejected', 0, null ),
			array( 'old', -2, null ),
			array( 'fuzzy', 0, null ),
		) as $i => list( $status, $priority, $warnings ) ) {
			$original = $this->factory->original->create(
				array(
					'project_id' => $mixed->project_id,
					'singular'   => 'String ' . $i,
					'priority'   => $priority,
					'status'     => '+active',
				)
			);
			$this->factory->translation->create(
				array(
					'original_id'        => $original->id,
					'translation_set_id' => $mixed->id,
					'translation_0'      => 'Text',
					'status'             => $status,
					'warnings'           => $warnings,
				)
			);
		}

		foreach ( array( 0, -2 ) as $priority ) {
			$this->factory->original->create(
				array(
					'project_id' => $mixed->project_id,
					'singular'   => 'Untouched ' . $priority,
					'priority'   => $priority,
					'status'     => '+active',
				)
			);
		}

		$this->factory->original->create(
			array(
				'project_id' => $mixed->project_id,
				'singular'   => 'Obsolete',
				'status'     => '-obsolete',
			)
		);

		// A second set of the same project without translations, and one without originals.
		$untranslated = $this->factory->translation_set->create(
			array(
				'project_id' => $mixed->project_id,
				'locale'     => 'fr',
			)
		);
		$empty        = $this->factory->translation_set->create_with_project_and_locale();

		return array( $mixed, $untranslated, $empty );
	}

	/**
	 * Reads the cache entries and count getters of sets.
	 *
	 * @param int[] $set_ids The set IDs.
	 * @return array The state by set ID.
	 */
	private function count_state( $set_ids ) {
		$state = array();

		foreach ( $set_ids as $set_id ) {
			$set = GP::$translation_set->get( $set_id );

			$getters = array();
			foreach ( array( 'current', 'untranslated', 'waiting', 'changesrequested', 'fuzzy', 'warnings', 'all' ) as $name ) {
				$method           = $name . '_count';
				$getters[ $name ] = 'changesrequested' === $name ? ( $set->update_status_breakdown() ?? $set->changesrequested_count ) : $set->$method();
			}

			$entry   = wp_cache_get( $set->id, 'translation_set_status_breakdown' );
			$version = $entry['_version'];
			unset( $entry['_version'] );
			$entry = array_map( 'serialize', $entry );
			sort( $entry );

			$state[ $set_id ] = array(
				'getters'   => $getters,
				'percent'   => $set->percent_translated(),
				'version'   => $version,
				'breakdown' => $entry,
				'originals' => serialize( wp_cache_get( $set->project_id, GP_Original::$count_cache_group ) ),
			);
		}

		return $state;
	}

	/**
	 * Primed counts are what the model computes itself, for readers and writers.
	 */
	public function test_primed_counts_equal_the_model_counts() {
		require_once GP_TESTS_DIR . '/lib/rest-stub-controller.php';

		$stub    = new GP_REST_Stub_Controller();
		$sets    = $this->count_fixtures();
		$set_ids = wp_list_pluck( $sets, 'id' );
		$writer  = $this->act_as_writer_of( wp_list_pluck( $sets, 'project_id' ) );

		foreach ( array( 0, $writer ) as $user_id ) {
			wp_set_current_user( $user_id );

			wp_cache_flush();
			$expected = $this->count_state( $set_ids );

			wp_cache_flush();
			$fresh = array_map( array( GP::$translation_set, 'get' ), $set_ids );
			$stub->call( 'prime_set_counts', $fresh );

			foreach ( $fresh as $set ) {
				$this->assertIsArray( wp_cache_get( $set->id, 'translation_set_status_breakdown' ) );
				$this->assertIsObject( wp_cache_get( $set->project_id, GP_Original::$count_cache_group ) );
			}

			$this->assertSame( $expected, $this->count_state( $set_ids ), 'user ' . $user_id );
		}
	}

	/**
	 * The number of queries of the set listings does not grow with the number of sets.
	 *
	 * The model's permission check, which every count getter runs, loads the set's project
	 * by ID to look for inherited rights; those lookups are not counts and are left out.
	 */
	public function test_listing_queries_do_not_grow_with_the_number_of_sets() {
		global $wpdb;

		$count = function ( $route ) use ( $wpdb ) {
			$queries = 0;
			$filter  = static function ( $query ) use ( &$queries, $wpdb ) {
				if ( ! preg_match( "/^SELECT \\* FROM {$wpdb->gp_projects} WHERE id = \\d+/", $query ) ) {
					++$queries;
				}

				return $query;
			};

			wp_cache_flush();
			add_filter( 'query', $filter );
			$response = $this->dispatch( 'GET', $route, array( 'per_page' => 100 ) );
			remove_filter( 'query', $filter );

			$this->assertStatus( 200, $response );

			return $queries;
		};

		$add = function () {
			$project = $this->factory->project->create( array( 'active' => 1 ) );
			$set     = $this->factory->translation_set->create(
				array(
					'project_id' => $project->id,
					'locale'     => 'de',
				)
			);
			$original = $this->factory->original->create(
				array(
					'project_id' => $project->id,
					'status'     => '+active',
				)
			);
			$this->factory->translation->create(
				array(
					'original_id'        => $original->id,
					'translation_set_id' => $set->id,
					'translation_0'      => 'Text',
					'status'             => 'current',
				)
			);
		};

		$routes = array( '/translation-sets', '/locales/de/projects', '/locales/de/projects/progress' );

		$add();
		$add();
		$before = array_map( $count, $routes );

		for ( $i = 0; $i < 4; $i++ ) {
			$add();
		}

		$this->assertSame( $before, array_map( $count, $routes ) );
	}

	/**
	 * page moves through the collection.
	 */
	public function test_get_items_respects_page() {
		$project = $this->factory->project->create();
		foreach ( array( 'de', 'fr', 'es' ) as $locale ) {
			$this->factory->translation_set->create( array( 'project_id' => $project->id, 'locale' => $locale ) );
		}

		$all    = $this->ids( $this->dispatch( 'GET', '/translation-sets' ) );
		$first  = $this->dispatch( 'GET', '/translation-sets', array( 'per_page' => 2, 'page' => 1 ) );
		$second = $this->dispatch( 'GET', '/translation-sets', array( 'per_page' => 2, 'page' => 2 ) );

		$this->assertCount( 3, $all );
		$this->assertSame( array_slice( $all, 0, 2 ), $this->ids( $first ) );
		$this->assertSame( array_slice( $all, 2 ), $this->ids( $second ) );
		$this->assertSame( 2, (int) $second->get_headers()['X-WP-TotalPages'] );
	}

	/**
	 * PATCH changes the slug.
	 */
	public function test_patch_item_changes_the_slug() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		$this->act_as_writer_of( array( $set->project_id ) );

		$response = $this->dispatch( 'PATCH', '/translation-sets/' . $set->id, array( 'slug' => 'informal' ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( 'informal', $response->get_data()['slug'] );

		$stored = GP::$translation_set->get( $set->id );

		$this->assertSame( 'informal', $stored->slug );
		$this->assertSame( $set->name, $stored->name );
	}

	/**
	 * The delete right on the project is enough to delete a set.
	 */
	public function test_delete_item_allows_a_holder_of_the_delete_right() {
		$set = $this->factory->translation_set->create_with_project_and_locale();

		$user_id = $this->factory->user->create();
		GP::$permission->create(
			array(
				'user_id'     => $user_id,
				'action'      => 'delete',
				'object_type' => 'project',
				'object_id'   => $set->project_id,
			)
		);
		wp_set_current_user( $user_id );

		$response = $this->dispatch( 'DELETE', '/translation-sets/' . $set->id );

		$this->assertStatus( 204, $response );
		$this->assertFalse( GP::$translation_set->get( $set->id ) );
	}

	/**
	 * The fuzzy export holds only the fuzzy strings.
	 */
	public function test_export_items_filters_fuzzy_strings() {
		list( , $set, $original ) = $this->import_fixture();

		$fuzzy = $this->factory->original->create(
			array(
				'project_id' => $set->project_id,
				'singular'   => 'Goodbye world',
				'status'     => '+active',
			)
		);
		foreach ( array( 'current' => $original, 'fuzzy' => $fuzzy ) as $status => $row ) {
			$this->factory->translation->create(
				array(
					'original_id'        => $row->id,
					'translation_set_id' => $set->id,
					'translation_0'      => 'Text ' . $status,
					'status'             => $status,
				)
			);
		}

		$response = $this->dispatch( 'GET', '/translation-sets/' . $set->id . '/export', array( 'status' => 'fuzzy' ) );

		$this->assertStatus( 200, $response );
		$this->assertCount( 1, $response->get_data() );
		$this->assertSame( 'Goodbye world', $response->get_data()[0]['singular'] );
		$this->assertSame( 'Text fuzzy', $response->get_data()[0]['translations'][0] );
	}

	/**
	 * Data provider: every export format with the file name it downloads as.
	 *
	 * @return array[]
	 */
	public function export_file_formats() {
		return array(
			'po'         => array( 'po', '-de.po' ),
			'mo'         => array( 'mo', '-de.mo' ),
			'android'    => array( 'android', '-de.xml' ),
			'strings'    => array( 'strings', '-de.strings' ),
			'properties' => array( 'properties', '_de.properties' ),
			'json'       => array( 'json', '-de.json' ),
			'jed1x'      => array( 'jed1x', '-de.jed.json' ),
			'ngx'        => array( 'ngx', '-de.ngx.json' ),
			'php'        => array( 'php', '-de.l10n.php' ),
			'resx'       => array( 'resx', '-de.resx' ),
		);
	}

	/**
	 * The download URL and file name follow the requested format.
	 *
	 * @dataProvider export_file_formats
	 *
	 * @param string $format Format key.
	 * @param string $suffix End of the file name.
	 */
	public function test_export_file_item_supports_each_format( $format, $suffix ) {
		list( $project, $set, ) = $this->import_fixture();

		$response = $this->dispatch( 'GET', '/translation-sets/' . $set->id . '/export-file', array( 'format' => $format ) );

		$this->assertStatus( 200, $response );

		$data = $response->get_data();

		$this->assertSame( $format, $data['format'] );
		$this->assertSame( $project->path . $suffix, $data['filename'] );
		$this->assertMatchesRegularExpression( '#/projects/' . $project->path . '/de/default/export-translations/?\\?format=' . $format . '$#', $data['url'] );
	}

	/**
	 * Creates a project with a de set and two originals told apart by their context.
	 *
	 * @return array `[ project, set, original to translate ]`.
	 */
	private function format_fixture() {
		$project = $this->factory->project->create();
		$set     = $this->factory->translation_set->create( array( 'project_id' => $project->id, 'locale' => 'de' ) );

		$this->factory->original->create(
			array(
				'project_id' => $project->id,
				'context'    => 'farewell',
				'singular'   => 'Goodbye world',
				'status'     => '+active',
			)
		);
		$original = $this->factory->original->create(
			array(
				'project_id' => $project->id,
				'context'    => 'greeting',
				'singular'   => 'Hello world',
				'status'     => '+active',
			)
		);

		return array( $project, $set, $original );
	}

	/**
	 * Writes the translation of the greeting in a format, using the format's own exporter.
	 *
	 * @param string             $format  Format key.
	 * @param GP_Project         $project The project.
	 * @param GP_Translation_Set $set     The set.
	 * @return string The file contents.
	 */
	private function translations_file( $format, $project, $set ) {
		$entry = new Translation_Entry(
			array(
				'context'      => 'greeting',
				'singular'     => 'Hello world',
				'translations' => array( 'Hallo Welt' ),
			)
		);

		return GP::$formats[ $format ]->print_exported_file( $project, GP_Locales::by_slug( 'de' ), $set, array( $entry ) );
	}

	/**
	 * Dispatches a translations file upload under a chosen file name.
	 *
	 * @param int    $set_id   The set ID.
	 * @param string $filename Name of the uploaded file.
	 * @param string $content  File contents.
	 * @param array  $params   Extra request parameters.
	 * @return WP_REST_Response The response.
	 */
	private function upload_translations( $set_id, $filename, $content, $params = array() ) {
		$file = tempnam( get_temp_dir(), 'gp-test-import' );
		file_put_contents( $file, $content );

		$request = new WP_REST_Request( 'POST', '/' . GP_REST_NAMESPACE . '/translation-sets/' . $set_id . '/import-file' );
		$request->set_file_params(
			array(
				'file' => array(
					'name'     => $filename,
					'type'     => 'application/octet-stream',
					'tmp_name' => $file,
					'error'    => UPLOAD_ERR_OK,
					'size'     => strlen( $content ),
				),
			)
		);

		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		$response = rest_do_request( $request );

		unlink( $file );

		return $response;
	}

	/**
	 * Asserts one translation was imported, onto the matching original.
	 *
	 * @param string             $format   Format key.
	 * @param string             $status   Expected status.
	 * @param GP_Translation_Set $set      The set.
	 * @param GP_Original        $original The original the file translates.
	 * @param WP_REST_Response   $response The response.
	 */
	private function assert_translation_imported( $format, $status, $set, $original, $response ) {
		$this->assertStatus( 200, $response );
		$this->assertSame( $format, $response->get_data()['format'] );
		$this->assertSame( $status, $response->get_data()['status'] );
		$this->assertSame( 1, $response->get_data()['imported'] );

		$translations = GP::$translation->find_many( array( 'translation_set_id' => $set->id ) );

		$this->assertCount( 1, $translations );
		$this->assertSame( (int) $original->id, (int) $translations[0]->original_id );
		$this->assertSame( 'Hallo Welt', $translations[0]->translation_0 );
		$this->assertSame( $status, $translations[0]->status );
	}

	/**
	 * Data provider: the formats whose files are text, so the JSON body can carry them.
	 *
	 * @return array[]
	 */
	public function text_import_formats() {
		return array(
			'po'         => array( 'po' ),
			'android'    => array( 'android' ),
			'strings'    => array( 'strings' ),
			'properties' => array( 'properties' ),
			'json'       => array( 'json' ),
			'jed1x'      => array( 'jed1x' ),
			'ngx'        => array( 'ngx' ),
			'resx'       => array( 'resx' ),
		);
	}

	/**
	 * Translations are imported from the text of each format.
	 *
	 * @dataProvider text_import_formats
	 *
	 * @param string $format Format key.
	 */
	public function test_import_items_reads_each_format( $format ) {
		list( $project, $set, $original ) = $this->format_fixture();

		$this->act_as_validator( $set );

		$response = $this->dispatch(
			'POST',
			'/translation-sets/' . $set->id . '/import',
			array(
				'format'  => $format,
				'content' => $this->translations_file( $format, $project, $set ),
			)
		);

		$this->assert_translation_imported( $format, 'waiting', $set, $original, $response );
	}

	/**
	 * status=waiting sent explicitly stores waiting translations, even for an approver.
	 */
	public function test_import_items_stores_an_explicit_waiting_status() {
		list( $project, $set, $original ) = $this->format_fixture();

		$this->act_as_validator( $set );

		$response = $this->dispatch(
			'POST',
			'/translation-sets/' . $set->id . '/import',
			array(
				'format'  => 'po',
				'content' => $this->translations_file( 'po', $project, $set ),
				'status'  => 'waiting',
			)
		);

		$this->assert_translation_imported( 'po', 'waiting', $set, $original, $response );
	}

	/**
	 * Data provider: the statuses a file import accepts.
	 *
	 * @return array[]
	 */
	public function import_statuses() {
		return array(
			'current' => array( 'current' ),
			'waiting' => array( 'waiting' ),
		);
	}

	/**
	 * An approver's file import stores the status sent.
	 *
	 * @dataProvider import_statuses
	 *
	 * @param string $status The status.
	 */
	public function test_import_items_from_file_stores_the_explicit_status( $status ) {
		list( $project, $set, $original ) = $this->format_fixture();

		$this->act_as_validator( $set );

		$response = $this->upload_translations(
			$set->id,
			'import.po',
			$this->translations_file( 'po', $project, $set ),
			array( 'status' => $status )
		);

		$this->assert_translation_imported( 'po', $status, $set, $original, $response );
	}

	/**
	 * Data provider: every importable format, a file name that identifies it and a file name
	 * that points at another format.
	 *
	 * @return array[]
	 */
	public function import_file_formats() {
		return array(
			'po'         => array( 'po', 'import.po', 'import.strings' ),
			'mo'         => array( 'mo', 'import.mo', 'import.po' ),
			'android'    => array( 'android', 'strings.xml', 'import.po' ),
			'strings'    => array( 'strings', 'Localizable.strings', 'import.po' ),
			'properties' => array( 'properties', 'messages.properties', 'import.po' ),
			'json'       => array( 'json', 'messages.json', 'import.po' ),
			'jed1x'      => array( 'jed1x', 'messages.jed.json', 'import.po' ),
			'ngx'        => array( 'ngx', 'messages.ngx.json', 'import.po' ),
			'resx'       => array( 'resx', 'messages.resx', 'import.po' ),
			'resx.xml'   => array( 'resx', 'messages.resx.xml', 'import.po' ),
		);
	}

	/**
	 * An uploaded translations file's format is inferred from its name.
	 *
	 * @dataProvider import_file_formats
	 *
	 * @param string $format   Format key.
	 * @param string $filename File name that identifies the format.
	 */
	public function test_import_items_from_file_infers_the_format( $format, $filename ) {
		list( $project, $set, $original ) = $this->format_fixture();

		$this->act_as_validator( $set );

		$response = $this->upload_translations( $set->id, $filename, $this->translations_file( $format, $project, $set ) );

		$this->assert_translation_imported( $format, 'waiting', $set, $original, $response );
	}

	/**
	 * An explicit format wins over the uploaded file's name.
	 *
	 * @dataProvider import_file_formats
	 *
	 * @param string $format     Format key.
	 * @param string $filename   File name that identifies the format.
	 * @param string $misleading File name that points at another format.
	 */
	public function test_import_items_from_file_honours_the_format_argument( $format, $filename, $misleading ) {
		list( $project, $set, $original ) = $this->format_fixture();

		$this->act_as_validator( $set );

		$response = $this->upload_translations(
			$set->id,
			$misleading,
			$this->translations_file( $format, $project, $set ),
			array( 'format' => $format )
		);

		$this->assert_translation_imported( $format, 'waiting', $set, $original, $response );
	}
}
