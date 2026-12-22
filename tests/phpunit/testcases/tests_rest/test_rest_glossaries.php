<?php
/**
 * Tests for the REST API glossaries endpoints.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

/**
 * @covers GP_REST_Glossaries_Controller
 */
class GP_Test_REST_Glossaries_Controller extends GP_UnitTestCase_REST {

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
	 * Creates a project translation set.
	 *
	 * @param string $locale Locale slug.
	 * @param int    $parent Optional parent project ID.
	 * @return array `[ project, set ]`.
	 */
	private function project_set( $locale = 'de', $parent = 0 ) {
		$args = $parent ? array( 'parent_project_id' => $parent ) : array();

		$project = $this->factory->project->create( $args );
		$set     = $this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'locale'     => $locale,
			)
		);

		return array( $project, $set );
	}

	/**
	 * The collection lists glossaries.
	 */
	public function test_get_items_returns_glossaries() {
		list( , $set_one ) = $this->project_set();
		list( , $set_two ) = $this->project_set( 'fr' );

		$one = GP::$glossary->create_and_select(
			array(
				'translation_set_id' => $set_one->id,
				'description'        => 'First',
			)
		);
		$two = GP::$glossary->create_and_select(
			array(
				'translation_set_id' => $set_two->id,
				'description'        => 'Second',
			)
		);

		$response = $this->dispatch( 'GET', '/glossaries' );

		$this->assertStatus( 200, $response );
		$this->assertSame( array( $one->id, $two->id ), $this->ids( $response ) );
	}

	/**
	 * translation_set_id narrows to one set.
	 */
	public function test_get_items_filters_by_translation_set_id() {
		list( , $set_one ) = $this->project_set();
		list( , $set_two ) = $this->project_set( 'fr' );

		$wanted = GP::$glossary->create_and_select( array( 'translation_set_id' => $set_one->id ) );
		GP::$glossary->create_and_select( array( 'translation_set_id' => $set_two->id ) );

		$response = $this->dispatch( 'GET', '/glossaries', array( 'translation_set_id' => $set_one->id ) );

		$this->assertSame( array( $wanted->id ), $this->ids( $response ) );
	}

	/**
	 * Sad path: an unknown translation set is a 404.
	 */
	public function test_get_items_unknown_translation_set_returns_not_found() {
		$response = $this->dispatch( 'GET', '/glossaries', array( 'translation_set_id' => 999999 ) );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_translation_set_not_found', $response );
	}

	/**
	 * locale filters by the locale of the set.
	 */
	public function test_get_items_filters_by_locale() {
		list( , $german ) = $this->project_set( 'de' );
		list( , $french ) = $this->project_set( 'fr' );

		$wanted = GP::$glossary->create_and_select( array( 'translation_set_id' => $german->id ) );
		GP::$glossary->create_and_select( array( 'translation_set_id' => $french->id ) );

		$response = $this->dispatch( 'GET', '/glossaries', array( 'locale' => 'de' ) );

		$this->assertSame( array( $wanted->id ), $this->ids( $response ) );
	}

	/**
	 * Sad path: an unknown locale is rejected.
	 */
	public function test_get_items_rejects_unknown_locale() {
		$response = $this->dispatch( 'GET', '/glossaries', array( 'locale' => 'zzz' ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'glotpress_invalid_locale', $response );
	}

	/**
	 * scope=locale only returns locale glossaries.
	 */
	public function test_get_items_filters_by_locale_scope() {
		list( , $project_set ) = $this->project_set();

		$locale_set = $this->factory->translation_set->create(
			array(
				'project_id' => 0,
				'locale'     => 'de',
			)
		);

		GP::$glossary->create_and_select( array( 'translation_set_id' => $project_set->id ) );
		$locale_glossary = GP::$glossary->create_and_select( array( 'translation_set_id' => $locale_set->id ) );

		$response = $this->dispatch( 'GET', '/glossaries', array( 'scope' => 'locale' ) );

		$this->assertSame( array( $locale_glossary->id ), $this->ids( $response ) );
	}

	/**
	 * scope=project only returns project glossaries.
	 */
	public function test_get_items_filters_by_project_scope() {
		list( , $project_set ) = $this->project_set();

		$locale_set = $this->factory->translation_set->create(
			array(
				'project_id' => 0,
				'locale'     => 'de',
			)
		);

		$project_glossary = GP::$glossary->create_and_select( array( 'translation_set_id' => $project_set->id ) );
		GP::$glossary->create_and_select( array( 'translation_set_id' => $locale_set->id ) );

		$response = $this->dispatch( 'GET', '/glossaries', array( 'scope' => 'project' ) );

		$this->assertSame( array( $project_glossary->id ), $this->ids( $response ) );
	}

	/**
	 * Sad path: an unknown scope is rejected.
	 */
	public function test_get_items_rejects_invalid_scope() {
		$response = $this->dispatch( 'GET', '/glossaries', array( 'scope' => 'global' ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * effective=true falls back to the parent project's glossary.
	 */
	public function test_get_items_effective_falls_back_to_the_parent_project() {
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

		$response = $this->dispatch(
			'GET',
			'/glossaries',
			array(
				'translation_set_id' => $child_set->id,
				'effective'          => true,
			)
		);

		$this->assertStatus( 200, $response );
		$this->assertSame( array( $glossary->id ), $this->ids( $response ) );
	}

	/**
	 * effective=true returns the set's own glossary when it has one.
	 */
	public function test_get_items_effective_prefers_the_set_glossary() {
		list( , $set ) = $this->project_set();

		$glossary = GP::$glossary->create_and_select( array( 'translation_set_id' => $set->id ) );

		$response = $this->dispatch(
			'GET',
			'/glossaries',
			array(
				'translation_set_id' => $set->id,
				'effective'          => true,
			)
		);

		$this->assertSame( array( $glossary->id ), $this->ids( $response ) );
	}

	/**
	 * Effective results obey collection filters and pagination.
	 */
	public function test_get_items_effective_applies_filters_and_pagination() {
		list( , $set ) = $this->project_set();
		$glossary = GP::$glossary->create_and_select( array( 'translation_set_id' => $set->id ) );
		$params   = array( 'translation_set_id' => $set->id, 'effective' => true );

		$response = $this->dispatch( 'GET', '/glossaries', array_merge( $params, array( 'locale' => $set->locale, 'scope' => 'project' ) ) );
		$this->assertSame( array( $glossary->id ), $this->ids( $response ) );

		foreach ( array( array( 'locale' => 'fr' ), array( 'scope' => 'locale' ) ) as $filter ) {
			$response = $this->dispatch( 'GET', '/glossaries', array_merge( $params, $filter ) );
			$this->assertSame( array(), $response->get_data() );
			$this->assertSame( 0, (int) $response->get_headers()['X-WP-Total'] );
		}

		foreach ( array( array( 'page' => 2 ), array( 'offset' => 1 ) ) as $page ) {
			$response = $this->dispatch( 'GET', '/glossaries', array_merge( $params, $page ) );
			$this->assertSame( array(), $response->get_data() );
			$this->assertSame( 1, (int) $response->get_headers()['X-WP-Total'] );
			$this->assertSame( 1, (int) $response->get_headers()['X-WP-TotalPages'] );
		}
	}

	/**
	 * effective=true returns an empty collection when nothing applies.
	 */
	public function test_get_items_effective_is_empty_without_a_glossary() {
		list( , $set ) = $this->project_set();

		$response = $this->dispatch(
			'GET',
			'/glossaries',
			array(
				'translation_set_id' => $set->id,
				'effective'          => true,
			)
		);

		$this->assertStatus( 200, $response );
		$this->assertSame( array(), $response->get_data() );
		$this->assertSame( 0, (int) $response->get_headers()['X-WP-Total'] );
	}

	/**
	 * Sad path: effective requires translation_set_id.
	 */
	public function test_get_items_effective_requires_translation_set_id() {
		$response = $this->dispatch( 'GET', '/glossaries', array( 'effective' => true ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Pagination headers reflect the filtered total.
	 */
	public function test_get_items_sends_pagination_headers() {
		for ( $i = 0; $i < 3; $i++ ) {
			list( , $set ) = $this->project_set();
			GP::$glossary->create_and_select( array( 'translation_set_id' => $set->id ) );
		}

		$response = $this->dispatch( 'GET', '/glossaries', array( 'per_page' => 2 ) );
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
		list( , $set_one ) = $this->project_set();
		list( , $set_two ) = $this->project_set();
		GP::$glossary->create_and_select( array( 'translation_set_id' => $set_one->id ) );
		GP::$glossary->create_and_select( array( 'translation_set_id' => $set_two->id ) );

		$response = $this->dispatch( 'GET', '/glossaries', array( 'per_page' => 1, 'translation_set_id' => $set_one->id ) );
		$headers  = $response->get_headers();

		$this->assertSame( 1, (int) $headers['X-WP-Total'] );
		$this->assertArrayNotHasKey( 'Link', $headers ); // One page: no pagination links.

		$response = $this->dispatch( 'GET', '/glossaries', array( 'per_page' => 1 ) );
		$link     = $response->get_headers()['Link'];

		$this->assertStringContainsString( '/glotpress/v1/glossaries?', $link );
		$this->assertStringContainsString( 'page=2', $link );
		$this->assertStringContainsString( 'rel="next"', $link );
		$this->assertStringContainsString( 'rel="last"', $link );
	}

	/**
	 * Sad path: page and offset together are rejected.
	 */
	public function test_get_items_rejects_page_and_offset_together() {
		$response = $this->dispatch(
			'GET',
			'/glossaries',
			array(
				'page'   => 1,
				'offset' => 1,
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'glotpress_invalid_pagination', $response );
	}

	/**
	 * A single glossary is returned by ID.
	 */
	public function test_get_item_returns_the_glossary() {
		list( , $set ) = $this->project_set();

		$glossary = GP::$glossary->create_and_select(
			array(
				'translation_set_id' => $set->id,
				'description'        => 'The project glossary',
			)
		);

		$response = $this->dispatch( 'GET', '/glossaries/' . $glossary->id );

		$this->assertStatus( 200, $response );

		$data = $response->get_data();

		$this->assertSame( $glossary->id, $data['id'] );
		$this->assertSame( $set->id, $data['translation_set_id'] );
		$this->assertSame( 'The project glossary', $data['description'] );
	}

	/**
	 * The item carries the documented fields with the documented types.
	 */
	public function test_get_item_returns_documented_fields() {
		list( , $set ) = $this->project_set();
		$glossary      = GP::$glossary->create_and_select( array( 'translation_set_id' => $set->id ) );

		$data = $this->dispatch( 'GET', '/glossaries/' . $glossary->id )->get_data();

		$this->assertIsInt( $data['id'] );
		$this->assertIsInt( $data['translation_set_id'] );
		$this->assertIsString( $data['description'] );
	}

	/**
	 * The item links to itself, the collection and its set.
	 */
	public function test_get_item_links() {
		list( , $set ) = $this->project_set();
		$glossary      = GP::$glossary->create_and_select( array( 'translation_set_id' => $set->id ) );

		$links = $this->dispatch( 'GET', '/glossaries/' . $glossary->id )->get_links();

		$this->assertArrayHasKey( 'self', $links );
		$this->assertStringEndsWith( '/glotpress/v1/glossaries/' . $glossary->id, $links['self'][0]['href'] );
		$this->assertArrayHasKey( 'collection', $links );
		$this->assertArrayHasKey( 'up', $links );
		$this->assertStringEndsWith( '/translation-sets/' . $set->id, $links['up'][0]['href'] );
	}

	/**
	 * Sad path: an unknown ID is a 404 with a stable code.
	 */
	public function test_get_item_unknown_id_returns_not_found() {
		$response = $this->dispatch( 'GET', '/glossaries/999999' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_glossary_not_found', $response );
	}

	/**
	 * Sad path: ID 0 is not a glossary.
	 */
	public function test_get_item_zero_id_returns_not_found() {
		$response = $this->dispatch( 'GET', '/glossaries/0' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_glossary_not_found', $response );
	}

	/**
	 * Sad path: a non-numeric ID does not match the route.
	 */
	public function test_get_item_non_numeric_id_returns_rest_no_route() {
		$response = $this->dispatch( 'GET', '/glossaries/abc' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'rest_no_route', $response );
	}

	/**
	 * Sad path: an unsupported method is a route error.
	 */
	public function test_unsupported_method_returns_rest_no_route() {
		$response = $this->dispatch( 'PUT', '/glossaries' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'rest_no_route', $response );
	}

	/**
	 * OPTIONS documents the collection and the item schema.
	 */
	public function test_options_documents_the_schema() {
		$data = $this->dispatch( 'OPTIONS', '/glossaries' )->get_data();

		$this->assertSame( GP_REST_NAMESPACE, $data['namespace'] );
		$this->assertArrayHasKey( 'schema', $data );
		$this->assertArrayHasKey( 'translation_set_id', $data['schema']['properties'] );
		$this->assertArrayHasKey( 'scope', $data['endpoints'][0]['args'] );
		$this->assertArrayHasKey( 'effective', $data['endpoints'][0]['args'] );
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
	 * A validator creates a glossary for a set.
	 */
	public function test_post_item_creates_a_glossary() {
		list( , $set ) = $this->project_set();

		$this->act_as_validator( $set );

		$response = $this->dispatch(
			'POST',
			'/glossaries',
			array(
				'translation_set_id' => $set->id,
				'description'        => 'A new glossary.',
			)
		);

		$this->assertStatus( 201, $response );
		$this->assertStringEndsWith( '/glossaries/' . $response->get_data()['id'], $response->get_headers()['Location'] );

		$data = $response->get_data();

		$this->assertSame( $set->id, $data['translation_set_id'] );
		$this->assertSame( 'A new glossary.', $data['description'] );

		$stored = GP::$glossary->get( $data['id'] );

		$this->assertSame( 'A new glossary.', $stored->description );
	}

	/**
	 * A validator of the locale creates the locale glossary, with its virtual set.
	 */
	public function test_post_item_creates_a_locale_glossary() {
		$user_id = $this->factory->user->create();

		GP::$validator_permission->create(
			array(
				'user_id'     => $user_id,
				'action'      => 'approve',
				'project_id'  => 0,
				'locale_slug' => 'de',
				'set_slug'    => 'default',
			)
		);
		wp_set_current_user( $user_id );

		$response = $this->dispatch(
			'POST',
			'/glossaries',
			array(
				'locale' => 'de',
				'scope'  => 'locale',
			)
		);

		$this->assertStatus( 201, $response );

		$data = $response->get_data();

		// The virtual locale set was created for the glossary.
		$set = GP::$translation_set->get( $data['translation_set_id'] );

		$this->assertSame( 0, (int) $set->project_id );
		$this->assertSame( 'de', $set->locale );
		$this->assertSame( 'German', $set->name );
	}

	/**
	 * A locale that already has a glossary answers 409.
	 */
	public function test_post_item_rejects_a_duplicate_locale_glossary() {
		$user_id = $this->factory->user->create();

		GP::$validator_permission->create(
			array(
				'user_id'     => $user_id,
				'action'      => 'approve',
				'project_id'  => 0,
				'locale_slug' => 'de',
				'set_slug'    => 'default',
			)
		);
		wp_set_current_user( $user_id );

		$this->dispatch(
			'POST',
			'/glossaries',
			array(
				'locale' => 'de',
				'scope'  => 'locale',
			)
		);

		$response = $this->dispatch(
			'POST',
			'/glossaries',
			array(
				'locale' => 'de',
				'scope'  => 'locale',
			)
		);

		$this->assertStatus( 409, $response );
		$this->assertErrorCode( 'glotpress_duplicate_glossary', $response );
	}

	/**
	 * Sad path: the two creation modes cannot be combined.
	 */
	public function test_post_item_rejects_both_modes() {
		list( , $set ) = $this->project_set();

		$this->act_as_validator( $set );

		$response = $this->dispatch(
			'POST',
			'/glossaries',
			array(
				'translation_set_id' => $set->id,
				'locale'             => 'de',
				'scope'              => 'locale',
			)
		);

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: an unknown locale answers the code the locale filter answers.
	 */
	public function test_post_item_rejects_an_unknown_locale_like_the_filter() {
		$this->act_as_admin();

		$create = $this->dispatch( 'POST', '/glossaries', array( 'locale' => 'zzz', 'scope' => 'locale' ) );
		$filter = $this->dispatch( 'GET', '/glossaries', array( 'locale' => 'zzz' ) );

		$this->assertStatus( 400, $create );
		$this->assertStatus( 400, $filter );
		$this->assertErrorCode( 'glotpress_invalid_locale', $create );
		$this->assertErrorCode( 'glotpress_invalid_locale', $filter );
	}

	/**
	 * A GlotPress administrator holds every right, the locale glossary's validator right
	 * included: `GP_Permission::user_can()` grants everything to an `admin` permission.
	 */
	public function test_post_item_lets_administrators_create_locale_glossaries() {
		$this->act_as_admin();

		$this->assertTrue( gp_can_create_locale_glossary( 'de', 'default' ) );

		$response = $this->dispatch( 'POST', '/glossaries', array( 'locale' => 'de', 'scope' => 'locale' ) );

		$this->assertStatus( 201, $response );
	}

	/**
	 * Sad path: a scope without a locale makes no sense.
	 */
	public function test_post_item_rejects_a_scope_without_a_locale() {
		$this->act_as_admin();

		$response = $this->dispatch( 'POST', '/glossaries', array( 'scope' => 'locale' ) );

		$this->assertStatus( 400, $response );
		$this->assertErrorCode( 'rest_invalid_param', $response );
	}

	/**
	 * Sad path: anonymous callers may not create glossaries.
	 */
	public function test_post_item_requires_authentication() {
		list( , $set ) = $this->project_set();

		$response = $this->dispatch( 'POST', '/glossaries', array( 'translation_set_id' => $set->id ) );

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_forbidden', $response );
	}

	/**
	 * Sad path: creating needs the approve right on the set.
	 */
	public function test_post_item_forbids_users_without_the_right() {
		list( , $set ) = $this->project_set();

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch( 'POST', '/glossaries', array( 'translation_set_id' => $set->id ) );

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: a validator of one project is not a validator of the locale.
	 */
	public function test_post_item_forbids_project_validators_from_locale_glossaries() {
		list( , $set ) = $this->project_set();

		$this->act_as_validator( $set );

		$response = $this->dispatch(
			'POST',
			'/glossaries',
			array(
				'locale' => 'de',
				'scope'  => 'locale',
			)
		);

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_cannot_create_locale_glossary', $response );
	}

	/**
	 * Sad path: an unknown set is a 404.
	 */
	public function test_post_item_unknown_set_returns_not_found() {
		$this->act_as_admin();

		$response = $this->dispatch( 'POST', '/glossaries', array( 'translation_set_id' => 999999 ) );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_translation_set_not_found', $response );
	}

	/**
	 * A validator changes the description.
	 */
	public function test_patch_item_updates_the_description() {
		list( , $set ) = $this->project_set();
		$glossary = GP::$glossary->create_and_select( array( 'translation_set_id' => $set->id ) );

		$this->act_as_validator( $set );

		$data = $this->dispatch( 'PATCH', '/glossaries/' . $glossary->id, array( 'description' => 'Updated.' ) )->get_data();

		$this->assertSame( 'Updated.', $data['description'] );
		$this->assertSame( 'Updated.', GP::$glossary->get( $glossary->id )->description );
	}

	/**
	 * Sad path: anonymous callers may not edit.
	 */
	public function test_patch_item_requires_authentication() {
		$response = $this->dispatch( 'PATCH', '/glossaries/1', array( 'description' => 'X' ) );

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_forbidden', $response );
	}

	/**
	 * Sad path: editing needs the approve right on the glossary's set.
	 */
	public function test_patch_item_forbids_users_without_the_right() {
		list( , $set ) = $this->project_set();
		$glossary = GP::$glossary->create_and_select( array( 'translation_set_id' => $set->id ) );

		wp_set_current_user( $this->factory->user->create() );

		$response = $this->dispatch( 'PATCH', '/glossaries/' . $glossary->id, array( 'description' => 'X' ) );

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: an unknown glossary is a 404.
	 */
	public function test_patch_item_unknown_id_returns_not_found() {
		$this->act_as_admin();

		$response = $this->dispatch( 'PATCH', '/glossaries/999999', array( 'description' => 'X' ) );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_glossary_not_found', $response );
	}

	/**
	 * Deleting a glossary takes its entries with it.
	 */
	public function test_delete_item_deletes_the_glossary_and_its_entries() {
		list( , $set ) = $this->project_set();
		$glossary = GP::$glossary->create_and_select( array( 'translation_set_id' => $set->id ) );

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

		wp_set_current_user( $this->factory->user->create_admin() );

		$response = $this->dispatch( 'DELETE', '/glossaries/' . $glossary->id );

		$this->assertStatus( 204, $response );
		$this->assertNull( $response->get_data() );
		$this->assertFalse( GP::$glossary->get( $glossary->id ) );
		$this->assertSame( array(), GP::$glossary_entry->by_glossary_id( $glossary->id ) );
	}

	/**
	 * Sad path: anonymous callers may not delete.
	 */
	public function test_delete_item_requires_authentication() {
		$response = $this->dispatch( 'DELETE', '/glossaries/1' );

		$this->assertStatus( 401, $response );
		$this->assertErrorCode( 'rest_forbidden', $response );
	}

	/**
	 * Sad path: deleting needs the delete right on the glossary's set.
	 */
	public function test_delete_item_forbids_users_without_the_right() {
		list( , $set ) = $this->project_set();
		$glossary = GP::$glossary->create_and_select( array( 'translation_set_id' => $set->id ) );

		// The approve right does not include deleting.
		$this->act_as_validator( $set );

		$response = $this->dispatch( 'DELETE', '/glossaries/' . $glossary->id );

		$this->assertStatus( 403, $response );
		$this->assertErrorCode( 'glotpress_forbidden', $response );
	}

	/**
	 * Sad path: an unknown glossary is a 404.
	 */
	public function test_delete_item_unknown_id_returns_not_found() {
		$this->act_as_admin();

		$response = $this->dispatch( 'DELETE', '/glossaries/999999' );

		$this->assertStatus( 404, $response );
		$this->assertErrorCode( 'glotpress_glossary_not_found', $response );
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
		$data = $this->dispatch( 'OPTIONS', '/glossaries' )->get_data();

		$methods = array();
		foreach ( $data['endpoints'] as $endpoint ) {
			foreach ( $endpoint['methods'] as $method ) {
				$methods[ $method ] = $endpoint;
			}
		}

		$this->assertArrayHasKey( 'POST', $methods );
		$this->assertArrayHasKey( 'translation_set_id', $methods['POST']['args'] );
		$this->assertArrayHasKey( 'locale', $methods['POST']['args'] );
		$this->assertArrayHasKey( 'scope', $methods['POST']['args'] );

		$data = $this->dispatch( 'OPTIONS', '/glossaries/1' )->get_data();

		$methods = array();
		foreach ( $data['endpoints'] as $endpoint ) {
			foreach ( $endpoint['methods'] as $method ) {
				$methods[ $method ] = $endpoint;
			}
		}

		$this->assertArrayHasKey( 'PATCH', $methods );
		$this->assertArrayHasKey( 'description', $methods['PATCH']['args'] );
	}

	/**
	 * Both creation modes lock on the set's identity and write nothing without the lock.
	 */
	public function test_post_item_writes_nothing_while_the_set_is_locked() {
		$this->act_as_admin();
		$set   = $this->factory->translation_set->create(
			array(
				'project_id' => 0,
				'locale'     => 'de',
				'slug'       => 'default',
			)
		);
		$locks = array();

		$fail_lock = static function ( $query ) use ( &$locks ) {
			if ( false === strpos( $query, 'SELECT GET_LOCK(' ) ) {
				return $query;
			}
			$locks[] = $query;
			return 'SELECT 0';
		};
		add_filter( 'query', $fail_lock );

		$by_set    = $this->dispatch( 'POST', '/glossaries', array( 'translation_set_id' => $set->id ) );
		$by_locale = $this->dispatch( 'POST', '/glossaries', array( 'locale' => 'de', 'scope' => 'locale' ) );
		$new       = $this->dispatch( 'POST', '/glossaries', array( 'locale' => 'fr', 'scope' => 'locale' ) );

		remove_filter( 'query', $fail_lock );

		foreach ( array( $by_set, $by_locale, $new ) as $response ) {
			$this->assertStatus( 500, $response );
			$this->assertErrorCode( 'glotpress_glossary_storage_failed', $response );
		}
		$this->assertSame( $locks[0], $locks[1] );
		$this->assertNotSame( $locks[0], $locks[2] );
		$this->assertFalse( GP::$glossary->by_set_id( $set->id ) );
		$this->assertFalse( GP::$translation_set->by_project_id_slug_and_locale( 0, 'default', 'fr' ) );
	}

	/**
	 * A field registered with register_rest_field() is served.
	 */
	public function test_get_item_serves_additional_fields() {
		global $wp_rest_additional_fields;

		list( , $set ) = $this->project_set();
		$glossary = GP::$glossary->create_and_select( array( 'translation_set_id' => $set->id ) );
		register_rest_field( 'glotpress_glossary', 'extra', array( 'get_callback' => '__return_true' ) );

		$data = $this->dispatch( 'GET', '/glossaries/' . $glossary->id )->get_data();
		unset( $wp_rest_additional_fields['glotpress_glossary'] );

		$this->assertTrue( $data['extra'] );
	}

	/**
	 * offset skips glossaries in the plain listing.
	 */
	public function test_get_items_respects_offset() {
		$ids = array();
		foreach ( array( 'de', 'fr', 'es' ) as $locale ) {
			list( , $set ) = $this->project_set( $locale );

			$ids[] = GP::$glossary->create_and_select( array( 'translation_set_id' => $set->id ) )->id;
		}

		$response = $this->dispatch( 'GET', '/glossaries', array( 'offset' => 1 ) );

		$this->assertStatus( 200, $response );
		$this->assertSame( array_slice( $ids, 1 ), $this->ids( $response ) );
		$this->assertSame( 3, (int) $response->get_headers()['X-WP-Total'] );
	}
}
