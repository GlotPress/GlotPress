<?php
/**
 * Feature tests for the locales endpoints.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

/**
 * @group rest-feature
 */
class GP_Test_REST_Feature_Locales extends GP_UnitTestCase_REST_Feature {

	private function project( $name, $args = array() ) {
		return $this->factory->project->create( $args + array( 'name' => $name, 'active' => 1 ) );
	}

	private function set_for( $project, $slug = 'default', $locale = 'de' ) {
		return $this->factory->translation_set->create(
			array(
				'project_id' => $project->id,
				'locale'     => $locale,
				'slug'       => $slug,
				'name'       => 'Set ' . $slug,
			)
		);
	}

	/**
	 * Adds originals to a set's project, translated as described.
	 *
	 * @param GP_Translation_Set $set    The set.
	 * @param array              $states One per original: a translation status, `warned` for a
	 *                                   current translation with a warning, `waiting_warned`,
	 *                                   `hidden` for a hidden original with a current
	 *                                   translation, or `none`.
	 */
	private function strings( $set, $states ) {
		foreach ( $states as $state ) {
			$original = $this->factory->original->create(
				array(
					'project_id' => $set->project_id,
					'status'     => '+active',
					'priority'   => 'hidden' === $state ? -2 : 0,
				)
			);

			if ( 'none' === $state ) {
				continue;
			}

			$args = array(
				'translation_set_id' => $set->id,
				'original_id'        => $original->id,
				'status'             => $state,
			);

			if ( 'hidden' === $state || 'warned' === $state ) {
				$args['status'] = 'current';
			}
			if ( 'waiting_warned' === $state ) {
				$args['status'] = 'waiting';
			}
			if ( 'warned' === $state || 'waiting_warned' === $state ) {
				$args['warnings'] = array( array( 'placeholders' => 'Missing placeholder.' ) );
			}

			$this->factory->translation->create( $args );
		}
	}

	private function names( $response ) {
		return wp_list_pluck( wp_list_pluck( $response['body'], 'project' ), 'name' );
	}

	/**
	 * Request arguments of an anonymous caller, a plain user or a writer of the project.
	 */
	private function caller( $kind, $project ) {
		if ( 'writer' === $kind ) {
			return array( 'as' => $this->user_with_permission( 'write', 'project', $project->id ) );
		}
		if ( 'plain' === $kind ) {
			return array( 'as' => $this->factory->user->create() );
		}

		return array();
	}

	/**
	 * Hides the projects named `Hidden` from the project listings.
	 */
	private function hide_projects() {
		add_filter(
			'gp_projects',
			static function ( $projects ) {
				return array_filter(
					(array) $projects,
					static function ( $project ) {
						return 'Hidden' !== $project->name;
					}
				);
			}
		);
	}

	// GET /locales.

	public function test_lists_every_locale_sorted_by_english_name() {
		$response = $this->request( 'GET /locales' );

		$names = array_values( wp_list_pluck( GP_Locales::locales(), 'english_name' ) );
		sort( $names, SORT_STRING );

		$this->assertOutcome( 'GET /locales', 200, '', $response );
		$this->assertSame( array_slice( $names, 0, 10 ), wp_list_pluck( $response['body'], 'english_name' ) );
		$this->assertSame( count( $names ), $response['headers']['X-WP-Total'] );
		$this->assertSame( (int) ceil( count( $names ) / 10 ), $response['headers']['X-WP-TotalPages'] );
		$this->assertStringContainsString( '/glotpress/v1/locales?page=2>; rel="next"', $response['headers']['Link'] );
	}

	public function test_pages_and_offsets_the_locales() {
		$page   = $this->request( 'GET /locales', array( 'query' => array( 'per_page' => '2', 'page' => '2' ) ) );
		$offset = $this->request( 'GET /locales', array( 'query' => array( 'per_page' => '2', 'offset' => '2' ) ) );

		$this->assertOutcome( 'GET /locales', 200, '', $offset );
		$this->assertSame( $page['body'], $offset['body'] );
		$this->assertStringContainsString( 'rel="prev"', $page['headers']['Link'] );
		$this->assertStringNotContainsString( 'rel="prev"', $offset['headers']['Link'] );
	}

	public function test_in_use_lists_only_locales_with_a_set() {
		$this->set_for( $this->project( 'P' ), 'default', 'fr' );
		$this->set_for( $this->project( 'Q' ), 'default', 'de' );
		$this->set_for( $this->project( 'R' ), 'default', 'de' );

		$response = $this->request( 'GET /locales', array( 'query' => array( 'in_use' => 'true' ) ) );
		$all      = $this->request( 'GET /locales', array( 'query' => array( 'in_use' => 'false' ) ) );

		$this->assertSame( array( 'fr', 'de' ), wp_list_pluck( $response['body'], 'slug' ) );
		$this->assertSame( 2, $response['headers']['X-WP-Total'] );
		$this->assertSame( count( GP_Locales::locales() ), $all['headers']['X-WP-Total'] );
	}

	public function test_in_use_without_any_set_is_empty() {
		$response = $this->request( 'GET /locales', array( 'query' => array( 'in_use' => 'true' ) ) );

		$this->assertOutcome( 'GET /locales', 200, '', $response );
		$this->assertSame( array(), $response['body'] );
		$this->assertSame( 0, $response['headers']['X-WP-Total'] );
	}

	public function test_listing_locales_refuses_page_with_offset() {
		$response = $this->request( 'GET /locales', array( 'query' => array( 'page' => '1', 'offset' => '1' ) ) );

		$this->assertOutcome( 'GET /locales', 400, 'glotpress_invalid_pagination', $response );
	}

	/**
	 * @dataProvider data_invalid_list_arguments
	 */
	public function test_listing_locales_refuses_invalid_arguments( $query ) {
		$response = $this->request( 'GET /locales', array( 'query' => $query ) );

		$this->assertOutcome( 'GET /locales', 400, 'rest_invalid_param', $response );
	}

	public function data_invalid_list_arguments() {
		return array(
			array( array( 'in_use' => 'maybe' ) ),
			array( array( 'per_page' => '101' ) ),
			array( array( 'per_page' => '0' ) ),
			array( array( 'page' => 'x' ) ),
			array( array( 'offset' => '-1' ) ),
		);
	}

	// GET /locales/{slug}.

	public function test_reads_a_locale_with_its_nullable_fields() {
		$response = $this->request( 'GET /locales/aa' );

		$this->assertOutcome( 'GET /locales/{slug}', 200, '', $response );
		$this->assertSame( 'Afar', $response['body']['english_name'] );
		$this->assertSame( 'ltr', $response['body']['text_direction'] );
		$this->assertSame( 2, $response['body']['nplurals'] );
		$this->assertNull( $response['body']['wp_locale'] );
		$this->assertNull( $response['body']['google_code'] );
		$this->assertSame( rest_url( 'glotpress/v1/locales/aa' ), $response['body']['_links']['self'][0]['href'] );
	}

	public function test_reads_a_right_to_left_locale_and_a_hyphenated_slug() {
		$arabic  = $this->request( 'GET /locales/ar' );
		$chinese = $this->request( 'GET /locales/zh-cn' );

		$this->assertOutcome( 'GET /locales/{slug}', 200, '', $chinese );
		$this->assertSame( 'zh_CN', $chinese['body']['wp_locale'] );
		$this->assertSame( 'rtl', $arabic['body']['text_direction'] );
	}

	public function test_an_unknown_locale_is_not_found() {
		$response = $this->request( 'GET /locales/nope' );

		$this->assertOutcome( 'GET /locales/{slug}', 404, 'glotpress_locale_not_found', $response );
	}

	public function test_a_slug_outside_the_pattern_matches_no_route() {
		$response = $this->request( 'GET /locales/de.x' );

		$this->assertOutcome( 'GET /locales/{slug}', 404, 'rest_no_route', $response );
	}

	// GET /locales/{slug}/projects.

	public function test_lists_one_flat_row_per_active_project_ordered_by_path() {
		$parent = $this->project( 'Parent' );
		$child  = $this->project( 'Child', array( 'parent_project_id' => $parent->id ) );
		$set    = $this->set_for( $child );
		$this->strings( $set, array( 'current', 'waiting', 'fuzzy', 'none' ) );
		$this->strings( $this->set_for( $parent ), array( 'current' ) );
		$this->set_for( $this->project( 'Closed', array( 'active' => 0 ) ) );
		$this->set_for( $this->project( 'French' ), 'default', 'fr' );
		$this->set_for( $this->project( 'Formal only' ), 'formal' );

		$response = $this->request( 'GET /locales/de/projects' );

		$this->assertOutcome( 'GET /locales/{slug}/projects', 200, '', $response );
		$this->assertSame( array( 'Parent', 'Child' ), $this->names( $response ) );
		$this->assertSame( 1, $response['body'][0]['all_count'] );
		$row = $response['body'][1];
		$this->assertSame(
			array(
				'id'     => (int) $set->id,
				'name'   => 'Set default',
				'slug'   => 'default',
				'locale' => 'de',
			),
			$row['set']
		);
		$this->assertSame( 1, $row['current_count'] );
		$this->assertSame( 1, $row['waiting_count'] );
		$this->assertSame( 1, $row['fuzzy_count'] );
		$this->assertSame( 4, $row['all_count'] );
		$this->assertSame( rest_url( 'glotpress/v1/locales/de' ), $row['_links']['up'][0]['href'] );
		$this->assertSame( rest_url( 'glotpress/v1/projects/' . $child->id ), $row['_links']['project'][0]['href'] );
		$this->assertSame( rest_url( 'glotpress/v1/translation-sets/' . $set->id ), $row['_links']['translation-set'][0]['href'] );
	}

	public function test_the_set_argument_picks_the_set_slug() {
		$this->set_for( $this->project( 'Plain' ) );
		$this->set_for( $this->project( 'Formal' ), 'formal' );

		$response = $this->request( 'GET /locales/de/projects', array( 'query' => array( 'set' => 'formal' ) ) );

		$this->assertOutcome( 'GET /locales/{slug}/projects', 200, '', $response );
		$this->assertSame( array( 'Formal' ), $this->names( $response ) );
	}

	/**
	 * @dataProvider data_count_viewers
	 */
	public function test_the_project_rows_hide_hidden_strings_from_non_writers( $viewer, $current, $all ) {
		$project = $this->project( 'P' );
		$this->strings( $this->set_for( $project ), array( 'current', 'hidden' ) );

		$response = $this->request( 'GET /locales/de/projects', $this->caller( $viewer, $project ) );

		$this->assertOutcome( 'GET /locales/{slug}/projects', 200, '', $response );
		$this->assertSame( $current, $response['body'][0]['current_count'] );
		$this->assertSame( $all, $response['body'][0]['all_count'] );
	}

	public function data_count_viewers() {
		return array(
			'anonymous' => array( 'anonymous', 1, 1 ),
			'plain'     => array( 'plain', 1, 1 ),
			'writer'    => array( 'writer', 2, 2 ),
		);
	}

	public function test_paginates_the_project_rows_with_nested_links() {
		foreach ( array( 'A', 'B', 'C' ) as $name ) {
			$this->set_for( $this->project( $name ) );
		}

		$response = $this->request( 'GET /locales/de/projects', array( 'query' => array( 'per_page' => '1', 'page' => '2' ) ) );

		$this->assertOutcome( 'GET /locales/{slug}/projects', 200, '', $response );
		$this->assertSame( array( 'B' ), $this->names( $response ) );
		$this->assertSame( 3, $response['headers']['X-WP-Total'] );
		$this->assertStringContainsString( '/glotpress/v1/locales/de/projects?per_page=1&page=3>; rel="next"', $response['headers']['Link'] );
	}

	public function test_hidden_projects_and_their_sub_trees_have_no_rows() {
		$hidden = $this->project( 'Hidden' );
		$this->set_for( $hidden );
		$this->set_for( $this->project( 'Below', array( 'parent_project_id' => $hidden->id ) ) );
		$this->set_for( $this->project( 'Open' ) );
		$this->hide_projects();

		$response = $this->request( 'GET /locales/de/projects' );

		$this->assertOutcome( 'GET /locales/{slug}/projects', 200, '', $response );
		$this->assertSame( array( 'Open' ), $this->names( $response ) );
		$this->assertSame( 1, $response['headers']['X-WP-Total'] );
	}

	public function test_project_rows_are_not_found_when_every_project_is_hidden() {
		$this->set_for( $this->project( 'Hidden' ) );
		$this->hide_projects();

		$response = $this->request( 'GET /locales/de/projects' );

		$this->assertOutcome( 'GET /locales/{slug}/projects', 404, 'glotpress_translation_set_not_found', $response );
	}

	public function test_the_project_rows_refuse_page_with_offset() {
		$response = $this->request( 'GET /locales/de/projects', array( 'query' => array( 'page' => '1', 'offset' => '1' ) ) );

		$this->assertOutcome( 'GET /locales/{slug}/projects', 400, 'glotpress_invalid_pagination', $response );
	}

	/**
	 * @dataProvider data_invalid_project_arguments
	 */
	public function test_the_project_rows_refuse_invalid_arguments( $query ) {
		$response = $this->request( 'GET /locales/de/projects', array( 'query' => $query ) );

		$this->assertOutcome( 'GET /locales/{slug}/projects', 400, 'rest_invalid_param', $response );
	}

	public function data_invalid_project_arguments() {
		return array(
			array( array( 'per_page' => '101' ) ),
			array( array( 'page' => '0' ) ),
			array( array( 'set' => array( 'a' ) ) ),
		);
	}

	public function test_the_project_rows_of_an_unknown_locale_are_not_found() {
		$response = $this->request( 'GET /locales/nope/projects' );

		$this->assertOutcome( 'GET /locales/{slug}/projects', 404, 'glotpress_locale_not_found', $response );
	}

	/**
	 * @dataProvider data_missing_sets
	 */
	public function test_the_project_rows_without_a_matching_set_are_not_found( $query, $active ) {
		$this->set_for( $this->project( 'P', array( 'active' => $active ) ) );

		$response = $this->request( 'GET /locales/de/projects', array( 'query' => $query ) );

		$this->assertOutcome( 'GET /locales/{slug}/projects', 404, 'glotpress_translation_set_not_found', $response );
	}

	public function data_missing_sets() {
		return array(
			'unknown set slug'       => array( array( 'set' => 'formal' ), 1 ),
			'only inactive projects' => array( array(), 0 ),
		);
	}

	// GET /locales/{slug}/projects/progress.

	public function test_rolls_the_sub_projects_up_into_their_top_level_project() {
		$top    = $this->project( 'Top' );
		$child  = $this->project( 'Child', array( 'parent_project_id' => $top->id ) );
		$closed = $this->project( 'Closed', array( 'parent_project_id' => $top->id, 'active' => 0 ) );
		$this->strings( $this->set_for( $top ), array( 'current', 'changesrequested' ) );
		$this->strings( $this->set_for( $child ), array( 'warned', 'waiting', 'fuzzy', 'none' ) );
		$this->strings( $this->set_for( $closed ), array( 'current' ) );
		$this->strings( $this->set_for( $this->project( 'Orphan', array( 'parent_project_id' => $closed->id ) ) ), array( 'current' ) );

		$response = $this->request( 'GET /locales/de/projects/progress' );

		$this->assertSame( array( 'Top' ), $this->names( $response ) );
		$row = $response['body'][0];
		$this->assertSame( 'de', $row['locale'] );
		$this->assertSame( 'default', $row['set'] );
		$this->assertSame( 6, $row['all_count'] );
		$this->assertSame( 2, $row['current_count'] );
		$this->assertSame( 1, $row['waiting_count'] );
		$this->assertSame( 1, $row['fuzzy_count'] );
		$this->assertSame( 1, $row['warnings_count'] );
		$this->assertSame( 1, $row['changesrequested_count'] );
		$this->assertSame( 1, $row['untranslated_count'] );
		$this->assertSame( 33, $row['percent_translated'] );
		$this->assertSame( rest_url( 'glotpress/v1/locales/de' ), $row['_links']['up'][0]['href'] );
		$this->assertSame( rest_url( 'glotpress/v1/projects/' . $top->id ), $row['_links']['project'][0]['href'] );
		$this->assertOutcome( 'GET /locales/{slug}/projects/progress', 200, '', $response );
	}

	/**
	 * Three top level projects whose counts all differ. Percent: Beta 90, Alpha 50, Gamma 12.
	 */
	private function ranked_projects() {
		$this->strings( $this->set_for( $this->project( 'Alpha' ) ), array( 'current', 'current', 'waiting', 'none' ) );
		$this->strings( $this->set_for( $this->project( 'Beta' ) ), array_merge( array_fill( 0, 8, 'current' ), array( 'warned', 'fuzzy' ) ) );
		$this->strings( $this->set_for( $this->project( 'Gamma' ) ), array( 'current', 'waiting', 'waiting_warned', 'waiting_warned', 'fuzzy', 'fuzzy', 'none', 'none' ) );
	}

	/**
	 * @dataProvider data_orders
	 */
	public function test_orders_the_progress_rows( $query, $expected ) {
		$this->ranked_projects();

		$response = $this->request( 'GET /locales/de/projects/progress', array( 'query' => $query ) );

		$this->assertSame( $expected, $this->names( $response ) );
		$this->assertOutcome( 'GET /locales/{slug}/projects/progress', 200, '', $response );
	}

	public function data_orders() {
		return array(
			'default'          => array( array(), array( 'Beta', 'Alpha', 'Gamma' ) ),
			'percent asc'      => array( array( 'order' => 'asc' ), array( 'Gamma', 'Alpha', 'Beta' ) ),
			'translated'       => array( array( 'order_by' => 'translated' ), array( 'Beta', 'Alpha', 'Gamma' ) ),
			'untranslated'     => array( array( 'order_by' => 'untranslated' ), array( 'Gamma', 'Alpha', 'Beta' ) ),
			'waiting'          => array( array( 'order_by' => 'waiting' ), array( 'Gamma', 'Alpha', 'Beta' ) ),
			'fuzzy'            => array( array( 'order_by' => 'fuzzy' ), array( 'Gamma', 'Beta', 'Alpha' ) ),
			'warnings'         => array( array( 'order_by' => 'warnings' ), array( 'Gamma', 'Beta', 'Alpha' ) ),
			'untranslated asc' => array( array( 'order_by' => 'untranslated', 'order' => 'asc' ), array( 'Beta', 'Alpha', 'Gamma' ) ),
			'percent band'     => array( array( 'percent_min' => '50', 'percent_max' => '90' ), array( 'Beta', 'Alpha' ) ),
			'minimum only'     => array( array( 'percent_min' => '51' ), array( 'Beta' ) ),
			'maximum only'     => array( array( 'percent_max' => '12' ), array( 'Gamma' ) ),
			'exact percent'    => array( array( 'percent_min' => '50', 'percent_max' => '50' ), array( 'Alpha' ) ),
			'empty band'       => array( array( 'percent_min' => '100' ), array() ),
		);
	}

	public function test_equal_rows_are_ordered_by_path_and_paginated_with_nested_links() {
		foreach ( array( 'C', 'A', 'B' ) as $name ) {
			$this->set_for( $this->project( $name ) );
		}

		$response = $this->request( 'GET /locales/de/projects/progress', array( 'query' => array( 'per_page' => '1', 'page' => '2' ) ) );

		$this->assertSame( array( 'B' ), $this->names( $response ) );
		$this->assertSame( 3, $response['headers']['X-WP-Total'] );
		$this->assertStringContainsString( '/glotpress/v1/locales/de/projects/progress?per_page=1&page=3>; rel="next"', $response['headers']['Link'] );
		$this->assertOutcome( 'GET /locales/{slug}/projects/progress', 200, '', $response );
	}

	public function test_a_project_scope_lists_its_children_with_their_subtrees() {
		$family = $this->project( 'Family' );
		$child  = $this->project( 'Child', array( 'parent_project_id' => $family->id ) );
		$deep   = $this->project( 'Deep', array( 'parent_project_id' => $child->id ) );
		$this->strings( $this->set_for( $family ), array( 'current' ) );
		$this->strings( $this->set_for( $child ), array( 'current' ) );
		$this->strings( $this->set_for( $deep ), array( 'none' ) );
		$this->set_for( $this->project( 'Outside' ) );

		$response = $this->request( 'GET /locales/de/projects/progress', array( 'query' => array( 'project_id' => (string) $family->id ) ) );

		$this->assertSame( array( 'Child' ), $this->names( $response ) );
		$this->assertSame( 2, $response['body'][0]['all_count'] );
		$this->assertSame( 50, $response['body'][0]['percent_translated'] );
		$this->assertOutcome( 'GET /locales/{slug}/projects/progress', 200, '', $response );
	}

	public function test_a_scope_without_sets_below_it_is_empty() {
		$family = $this->project( 'Family' );
		$this->set_for( $this->project( 'Outside' ) );

		$response = $this->request( 'GET /locales/de/projects/progress', array( 'query' => array( 'project_id' => (string) $family->id ) ) );

		$this->assertSame( array(), $response['body'] );
		$this->assertSame( 0, $response['headers']['X-WP-Total'] );
		$this->assertOutcome( 'GET /locales/{slug}/projects/progress', 200, '', $response );
	}

	public function test_progress_follows_the_set_argument() {
		$this->set_for( $this->project( 'Plain' ) );
		$this->set_for( $this->project( 'Formal' ), 'formal' );

		$response = $this->request( 'GET /locales/de/projects/progress', array( 'query' => array( 'set' => 'formal' ) ) );

		$this->assertSame( array( 'Formal' ), $this->names( $response ) );
		$this->assertSame( 'formal', $response['body'][0]['set'] );
		$this->assertSame( 0, $response['body'][0]['percent_translated'] );
		$this->assertOutcome( 'GET /locales/{slug}/projects/progress', 200, '', $response );
	}

	/**
	 * @dataProvider data_count_viewers
	 */
	public function test_progress_hides_hidden_strings_from_non_writers( $viewer, $current, $all ) {
		$project = $this->project( 'P' );
		$this->strings( $this->set_for( $project ), array( 'current', 'hidden' ) );

		$response = $this->request( 'GET /locales/de/projects/progress', $this->caller( $viewer, $project ) );

		$this->assertSame( $current, $response['body'][0]['current_count'] );
		$this->assertSame( $all, $response['body'][0]['all_count'] );
		$this->assertOutcome( 'GET /locales/{slug}/projects/progress', 200, '', $response );
	}

	public function test_hidden_projects_are_left_out_of_the_roll_ups() {
		$top    = $this->project( 'Top' );
		$hidden = $this->project( 'Hidden', array( 'parent_project_id' => $top->id ) );
		$below  = $this->project( 'Below', array( 'parent_project_id' => $hidden->id ) );
		$this->strings( $this->set_for( $top ), array( 'current' ) );
		$this->strings( $this->set_for( $hidden ), array( 'none' ) );
		$this->strings( $this->set_for( $below ), array( 'none' ) );
		$this->strings( $this->set_for( $this->project( 'Hidden' ) ), array( 'none' ) );
		$this->hide_projects();

		$response = $this->request( 'GET /locales/de/projects/progress' );

		$this->assertSame( array( 'Top' ), $this->names( $response ) );
		$this->assertSame( 1, $response['body'][0]['all_count'] );
		$this->assertSame( 100, $response['body'][0]['percent_translated'] );
		$this->assertSame( 1, $response['headers']['X-WP-Total'] );
		$this->assertOutcome( 'GET /locales/{slug}/projects/progress', 200, '', $response );
	}

	public function test_progress_is_not_found_when_every_project_is_hidden() {
		$this->set_for( $this->project( 'Hidden' ) );
		$this->hide_projects();

		$response = $this->request( 'GET /locales/de/projects/progress' );

		$this->assertOutcome( 'GET /locales/{slug}/projects/progress', 404, 'glotpress_translation_set_not_found', $response );
	}

	public function test_progress_refuses_page_with_offset() {
		$response = $this->request( 'GET /locales/de/projects/progress', array( 'query' => array( 'page' => '1', 'offset' => '1' ) ) );

		$this->assertOutcome( 'GET /locales/{slug}/projects/progress', 400, 'glotpress_invalid_pagination', $response );
	}

	/**
	 * @dataProvider data_invalid_progress_arguments
	 */
	public function test_progress_refuses_invalid_arguments( $query ) {
		$this->set_for( $this->project( 'P' ) );

		$response = $this->request( 'GET /locales/de/projects/progress', array( 'query' => $query ) );

		$this->assertOutcome( 'GET /locales/{slug}/projects/progress', 400, 'rest_invalid_param', $response );
	}

	public function data_invalid_progress_arguments() {
		return array(
			'order_by'        => array( array( 'order_by' => 'name' ) ),
			'order'           => array( array( 'order' => 'up' ) ),
			'minimum too low' => array( array( 'percent_min' => '-1' ) ),
			'maximum too big' => array( array( 'percent_max' => '101' ) ),
			'inverted band'   => array( array( 'percent_min' => '60', 'percent_max' => '40' ) ),
			'project zero'    => array( array( 'project_id' => '0' ) ),
			'per_page'        => array( array( 'per_page' => '101' ) ),
		);
	}

	public function test_progress_of_an_unknown_locale_is_not_found() {
		$response = $this->request( 'GET /locales/nope/projects/progress' );

		$this->assertOutcome( 'GET /locales/{slug}/projects/progress', 404, 'glotpress_locale_not_found', $response );
	}

	public function test_progress_of_a_missing_scope_is_not_found() {
		$response = $this->request( 'GET /locales/de/projects/progress', array( 'query' => array( 'project_id' => '999999' ) ) );

		$this->assertOutcome( 'GET /locales/{slug}/projects/progress', 404, 'glotpress_project_not_found', $response );
	}

	public function test_progress_without_a_matching_set_is_not_found() {
		$this->set_for( $this->project( 'P' ) );

		$response = $this->request( 'GET /locales/de/projects/progress', array( 'query' => array( 'set' => 'formal' ) ) );

		$this->assertOutcome( 'GET /locales/{slug}/projects/progress', 404, 'glotpress_translation_set_not_found', $response );
	}

	/**
	 * @dataProvider data_public_reads
	 */
	public function test_a_site_can_close_the_public_reads( $path ) {
		add_filter( 'gp_rest_read_permission', '__return_false' );

		$anonymous = $this->request( 'GET ' . $path );
		$plain     = $this->request( 'GET ' . $path, array( 'as' => $this->factory->user->create() ) );

		$this->assertSame( array( 401, 'rest_forbidden' ), array( $anonymous['status'], $anonymous['body']['code'] ) );
		$this->assertSame( array( 403, 'glotpress_forbidden' ), array( $plain['status'], $plain['body']['code'] ) );
	}

	public function data_public_reads() {
		return array(
			array( '/locales' ),
			array( '/locales/de' ),
			array( '/locales/de/projects' ),
			array( '/locales/de/projects/progress' ),
		);
	}

	public function test_a_hidden_project_cannot_be_the_progress_scope() {
		$hidden = $this->project( 'Hidden' );
		$this->set_for( $this->project( 'Below', array( 'parent_project_id' => $hidden->id ) ) );
		$this->hide_projects();

		$response = $this->request( 'GET /locales/de/projects/progress', array( 'query' => array( 'project_id' => (string) $hidden->id ) ) );

		$this->assertOutcome( 'GET /locales/{slug}/projects/progress', 404, 'glotpress_project_not_found', $response );
	}
}
