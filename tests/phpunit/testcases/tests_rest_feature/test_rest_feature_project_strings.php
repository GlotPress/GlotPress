<?php
/**
 * Feature tests for the project strings endpoint.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

/**
 * @group rest-feature
 */
class GP_Test_REST_Feature_Project_Strings extends GP_UnitTestCase_REST_Feature {

	public function test_lists_every_string_with_its_translation_by_default() {
		$set        = $this->set();
		$translated = $this->string( $set, 'Translated', 'current' );
		$open       = $this->original( $set->project_id, 'Open' );

		$response = $this->strings( $set->project_id );

		$this->assertOutcome( 'GET /projects/{id}/strings', 200, '', $response );
		$this->assertSame( array( 'Translated', 'Open' ), array_column( $response['body'], 'singular' ) );
		$this->assertSame( 2, $response['headers']['X-WP-Total'] );
		$this->assertSame( (int) $translated->id, $response['body'][0]['id'] );
		$this->assertArrayHasKey( 'self', $response['body'][0]['_links'] );

		$row = $response['body'][1];
		foreach ( array( 'id', 'status', 'user_id', 'row_id', 'date_added' ) as $field ) {
			$this->assertNull( $row[ $field ], $field );
		}
		$this->assertSame( array( null, null ), $row['translations'] );
		$this->assertSame( (int) $open->id, $row['original_id'] );
		$this->assertSame( (int) $set->id, $row['translation_set_id'] );
		$this->assertArrayNotHasKey( 'self', $row['_links'] );
	}

	/**
	 * @dataProvider data_filters
	 *
	 * @param string $filter   The filter.
	 * @param array  $expected The strings it keeps.
	 */
	public function test_each_filter_keeps_its_category( $filter, $expected ) {
		$set = $this->set();
		$this->string( $set, 'current', 'current' );
		$this->string( $set, 'waiting', 'waiting' );
		$this->string( $set, 'fuzzy', 'fuzzy' );
		$this->string( $set, 'rejected', 'rejected' );
		$this->string( $set, 'old', 'old' );
		$this->string( $set, 'warned', 'current', array( 'warnings' => array( array( 'length' => 'Too long' ) ) ) );
		$this->original( $set->project_id, 'untranslated' );

		$response = $this->strings( $set->project_id, array( 'filter' => $filter ) );

		$this->assertOutcome( 'GET /projects/{id}/strings', 200, '', $response );
		$this->assertSame( $expected, array_column( $response['body'], 'singular' ) );
		$this->assertSame( count( $expected ), $response['headers']['X-WP-Total'] );
	}

	public function data_filters() {
		return array(
			'all'          => array( 'all', array( 'current', 'waiting', 'fuzzy', 'rejected', 'old', 'warned', 'untranslated' ) ),
			'translated'   => array( 'translated', array( 'current', 'warned' ) ),
			'untranslated' => array( 'untranslated', array( 'rejected', 'old', 'untranslated' ) ),
			'waiting'      => array( 'waiting', array( 'waiting' ) ),
			'fuzzy'        => array( 'fuzzy', array( 'fuzzy' ) ),
			'warnings'     => array( 'warnings', array( 'warned' ) ),
		);
	}

	public function test_the_set_slug_selects_the_sets() {
		$set    = $this->set();
		$formal = $this->factory->translation_set->create(
			array(
				'project_id' => $set->project_id,
				'locale'     => 'de',
				'slug'       => 'formal',
			)
		);
		$this->original( $set->project_id, 'Open' );

		$response = $this->strings( $set->project_id, array( 'set' => 'formal' ) );

		$this->assertOutcome( 'GET /projects/{id}/strings', 200, '', $response );
		$this->assertSame( array( (int) $formal->id ), array_column( $response['body'], 'translation_set_id' ) );
	}

	public function test_spans_the_active_sub_projects_and_narrows_to_one_set() {
		$set      = $this->set();
		$active   = $this->child_set( $set->project_id, 1 );
		$inactive = $this->child_set( $set->project_id, 0 );
		$this->original( $set->project_id, 'parent' );
		$this->original( $active->project_id, 'active child' );
		$this->original( $inactive->project_id, 'inactive child' );

		$response = $this->strings( $set->project_id );

		$this->assertOutcome( 'GET /projects/{id}/strings', 200, '', $response );
		$this->assertSame( array( 'parent', 'active child' ), array_column( $response['body'], 'singular' ) );
		$this->assertSame( array( (int) $set->id, (int) $active->id ), array_column( $response['body'], 'translation_set_id' ) );

		$response = $this->strings( $set->project_id, array( 'translation_set_id' => (string) $active->id ) );

		$this->assertOutcome( 'GET /projects/{id}/strings', 200, '', $response );
		$this->assertSame( array( 'active child' ), array_column( $response['body'], 'singular' ) );
	}

	public function test_obsolete_strings_are_left_out() {
		$set = $this->set();
		$this->factory->original->create(
			array(
				'project_id' => $set->project_id,
				'status'     => '-obsolete',
			)
		);

		$response = $this->strings( $set->project_id );

		$this->assertOutcome( 'GET /projects/{id}/strings', 200, '', $response );
		$this->assertSame( array(), $response['body'] );
	}

	/**
	 * @dataProvider data_callers
	 *
	 * @param string $caller Who asks.
	 * @param int    $total  How many strings they see.
	 */
	public function test_hidden_strings_are_disclosed_to_writers_only( $caller, $total ) {
		$set = $this->set();
		$this->original( $set->project_id, 'visible' );
		$this->factory->original->create(
			array(
				'project_id' => $set->project_id,
				'priority'   => -2,
			)
		);
		$args = array( 'query' => array( 'locale' => 'de' ) );
		if ( 'plain' === $caller ) {
			$args['as'] = $this->factory->user->create();
		} elseif ( 'validator' === $caller ) {
			$args['as'] = $this->validator_of( $set );
		} elseif ( 'writer' === $caller ) {
			$args['as'] = $this->user_with_permission( 'write', 'project', $set->project_id );
		} elseif ( 'admin' === $caller ) {
			$args['as'] = $this->factory->user->create_admin();
		}

		$response = $this->request( "GET /projects/{$set->project_id}/strings", $args );

		$this->assertOutcome( 'GET /projects/{id}/strings', 200, '', $response );
		$this->assertCount( $total, $response['body'] );
		$this->assertSame( $total, $response['headers']['X-WP-Total'] );
	}

	public function data_callers() {
		return array(
			'anonymous' => array( 'anonymous', 1 ),
			'plain'     => array( 'plain', 1 ),
			'validator' => array( 'validator', 1 ),
			'writer'    => array( 'writer', 2 ),
			'admin'     => array( 'admin', 2 ),
		);
	}

	public function test_the_collection_is_paginated_under_the_project() {
		$set = $this->set();
		$this->original( $set->project_id, 'one' );
		$this->original( $set->project_id, 'two' );

		$response = $this->strings(
			$set->project_id,
			array(
				'per_page' => '1',
				'page'     => '2',
			)
		);

		$this->assertOutcome( 'GET /projects/{id}/strings', 200, '', $response );
		$this->assertSame( array( 'two' ), array_column( $response['body'], 'singular' ) );
		$this->assertSame( 2, $response['headers']['X-WP-TotalPages'] );
		$this->assertStringContainsString( "/projects/{$set->project_id}/strings", $response['headers']['Link'] );
		$this->assertStringContainsString( 'locale=de', $response['headers']['Link'] );

		$response = $this->strings(
			$set->project_id,
			array(
				'per_page' => '1',
				'offset'   => '1',
			)
		);

		$this->assertOutcome( 'GET /projects/{id}/strings', 200, '', $response );
		$this->assertSame( array( 'two' ), array_column( $response['body'], 'singular' ) );
		foreach ( array( 'first', 'prev', 'next', 'last' ) as $rel ) {
			$this->assertStringNotContainsString( "rel=\"{$rel}\"", isset( $response['headers']['Link'] ) ? $response['headers']['Link'] : '' );
		}
	}

	/**
	 * @dataProvider data_query_filters
	 *
	 * @param string $hook The legacy filter that hides the translation.
	 */
	public function test_the_editor_query_filters_apply( $hook ) {
		$set = $this->set();
		$this->string( $set, 'kept', 'current' );
		$hidden = $this->string( $set, 'hidden', 'current' );
		$this->hide_translation( $hook, $hidden->id );

		$response = $this->strings( $set->project_id, array( 'filter' => 'translated' ) );

		$this->assertOutcome( 'GET /projects/{id}/strings', 200, '', $response );
		$this->assertSame( array( 'kept' ), array_column( $response['body'], 'singular' ) );
		if ( 'gp_for_translation_rows' !== $hook ) {
			$this->assertSame( 1, $response['headers']['X-WP-Total'] );
		}
	}

	public function data_query_filters() {
		return array(
			'where'   => array( 'gp_for_translation_where' ),
			'clauses' => array( 'gp_for_translation_clauses' ),
			'rows'    => array( 'gp_for_translation_rows' ),
		);
	}

	public function test_page_and_offset_cannot_be_combined() {
		$set = $this->set();

		$response = $this->strings(
			$set->project_id,
			array(
				'page'   => '1',
				'offset' => '1',
			)
		);

		$this->assertOutcome( 'GET /projects/{id}/strings', 400, 'glotpress_invalid_pagination', $response );
	}

	public function test_an_unknown_locale_is_refused() {
		$set = $this->set();

		$response = $this->strings( $set->project_id, array( 'locale' => 'zz-nope' ) );

		$this->assertOutcome( 'GET /projects/{id}/strings', 400, 'glotpress_invalid_locale', $response );
	}

	/**
	 * @dataProvider data_invalid_queries
	 *
	 * @param array $query Arguments merged over `locale=de`.
	 */
	public function test_an_invalid_argument_is_refused( $query ) {
		$set = $this->set();

		$response = $this->strings( $set->project_id, $query );

		$this->assertOutcome( 'GET /projects/{id}/strings', 400, 'rest_invalid_param', $response );
	}

	public function data_invalid_queries() {
		return array(
			'unknown filter'    => array( array( 'filter' => 'old' ) ),
			'set id zero'       => array( array( 'translation_set_id' => '0' ) ),
			'per_page too high' => array( array( 'per_page' => '101' ) ),
		);
	}

	/**
	 * @dataProvider data_foreign_sets
	 *
	 * @param array $set_args What differs from a set of the collection.
	 */
	public function test_a_set_outside_the_collection_is_refused( $set_args ) {
		$set = $this->set();
		if ( isset( $set_args['project_id'] ) ) {
			$set_args['project_id'] = $this->factory->project->create()->id;
		}
		$foreign = $this->factory->translation_set->create(
			$set_args + array(
				'project_id' => $set->project_id,
				'locale'     => 'de',
				'slug'       => 'default',
			)
		);

		$response = $this->strings( $set->project_id, array( 'translation_set_id' => (string) $foreign->id ) );

		$this->assertOutcome( 'GET /projects/{id}/strings', 400, 'rest_invalid_param', $response );
	}

	public function data_foreign_sets() {
		return array(
			'another project' => array( array( 'project_id' => true ) ),
			'another locale'  => array( array( 'locale' => 'fr' ) ),
			'another slug'    => array( array( 'slug' => 'formal' ) ),
		);
	}

	public function test_the_locale_is_required() {
		$set = $this->set();

		$response = $this->request( "GET /projects/{$set->project_id}/strings" );

		$this->assertOutcome( 'GET /projects/{id}/strings', 400, 'rest_missing_callback_param', $response );
	}

	public function test_a_missing_project_is_not_found() {
		$response = $this->strings( 999999 );

		$this->assertOutcome( 'GET /projects/{id}/strings', 404, 'glotpress_project_not_found', $response );
	}

	public function test_a_locale_without_a_set_is_not_found() {
		$set = $this->set();

		$response = $this->strings( $set->project_id, array( 'locale' => 'fr' ) );

		$this->assertOutcome( 'GET /projects/{id}/strings', 404, 'glotpress_translation_set_not_found', $response );
	}

	public function test_a_missing_translation_set_is_not_found() {
		$set = $this->set();

		$response = $this->strings( $set->project_id, array( 'translation_set_id' => '999999' ) );

		$this->assertOutcome( 'GET /projects/{id}/strings', 404, 'glotpress_translation_set_not_found', $response );
	}

	private function hide_translation( $hook, $id ) {
		$id = (int) $id;
		add_filter(
			$hook,
			static function ( $value ) use ( $hook, $id ) {
				if ( 'gp_for_translation_where' === $hook ) {
					$value[] = "( t.id IS NULL OR t.id <> {$id} )";
				} elseif ( 'gp_for_translation_clauses' === $hook ) {
					$value['where'] .= " AND ( t.id IS NULL OR t.id <> {$id} )";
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

	private function set() {
		return $this->factory->translation_set->create_with_project( array( 'locale' => 'de' ) );
	}

	private function child_set( $parent_id, $active ) {
		return $this->factory->translation_set->create_with_project(
			array(
				'locale' => 'de',
				'slug'   => 'default',
			),
			array(
				'parent_project_id' => $parent_id,
				'active'            => $active,
			)
		);
	}

	private function original( $project_id, $singular ) {
		return $this->factory->original->create(
			array(
				'project_id' => $project_id,
				'singular'   => $singular,
			)
		);
	}

	private function string( $set, $singular, $status, $args = array() ) {
		return $this->factory->translation->create(
			$args + array(
				'original_id'        => $this->original( $set->project_id, $singular )->id,
				'translation_set_id' => $set->id,
				'status'             => $status,
			)
		);
	}

	private function strings( $project_id, $query = array() ) {
		return $this->request( "GET /projects/{$project_id}/strings", array( 'query' => $query + array( 'locale' => 'de' ) ) );
	}
}
