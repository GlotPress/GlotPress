<?php

class GP_Test_Glossary extends GP_UnitTestCase {

	function test_empty_translation_set_id() {
		$glossary = GP::$glossary->create_and_select( array( 'translation_set_id' => '' ) );
		$verdict = $glossary->validate();

		$this->assertFalse( $verdict );
	}

	function test_by_set_id() {
		$glossary_1 = GP::$glossary->create_and_select( array( 'translation_set_id' => 1 ) );
		$glossary_2 = GP::$glossary->create_and_select( array( 'translation_set_id' => 2 ) );
		$new = GP::$glossary->by_set_id( 1 );
		$this->assertEquals( $glossary_1, $new );
		$this->assertNotEquals( $glossary_2, $new );
	}

	function test_by_locale_and_set_slug() {
		$locale      = $this->factory->locale->create();
		$locale_set  = $this->factory->translation_set->create( array( 'project_id' => 0, 'locale' => $locale->slug, 'slug' => 'default' ) );
		$project     = $this->factory->project->create();
		$project_set = $this->factory->translation_set->create( array( 'project_id' => $project->id, 'locale' => $locale->slug, 'slug' => 'default' ) );

		GP::$glossary->create_and_select( array( 'translation_set_id' => $project_set->id ) );
		$this->assertFalse( GP::$glossary->by_locale_and_set_slug( $locale->slug, 'default' ), 'A project glossary is not a locale glossary.' );

		$locale_glossary = GP::$glossary->create_and_select( array( 'translation_set_id' => $locale_set->id ) );

		$this->assertEquals( $locale_glossary, GP::$glossary->by_locale_and_set_slug( $locale->slug, 'default' ) );
		$this->assertFalse( GP::$glossary->by_locale_and_set_slug( $locale->slug, 'formal' ), 'Another set slug has no locale glossary.' );
	}

	function test_by_set_or_parent_project() {
		$locale = $this->factory->locale->create( array( 'slug' => 'bg' ) );

		$root = $this->factory->project->create( array( 'name' => 'root' ) );
		$root_set = $this->factory->translation_set->create( array( 'project_id' => $root->id, 'locale' => $locale->slug ) );

		$sub = 	$this->factory->project->create( array( 'name' => 'sub', 'parent_project_id' => $root->id ) );
		$sub_set = $this->factory->translation_set->create( array( 'project_id' => $sub->id, 'locale' => $locale->slug ) );

		$subsub = 	$this->factory->project->create( array( 'name' => 'subsub', 'parent_project_id' => $sub->id ) );
		$subsub_set = $this->factory->translation_set->create( array( 'project_id' => $subsub->id, 'locale' => $locale->slug ) );

		$glossary = GP::$glossary->create_and_select( array( 'translation_set_id' => $root_set->id ) );

		$sub_glossary = GP::$glossary->by_set_or_parent_project( $sub_set, $sub );
		$this->assertEquals( $glossary, $sub_glossary );
		$this->assertEquals( $glossary->path(), $sub_glossary->path() );

		$subsub_glossary = GP::$glossary->by_set_or_parent_project( $subsub_set, $subsub );
		$this->assertEquals( $glossary, $subsub_glossary );
		$this->assertEquals( $glossary->path(), $subsub_glossary->path() );
	}

	/**
	 * A plugin can provide the glossary of another project, based on the set and project that were asked for.
	 */
	function test_project_glossary_can_be_filtered() {
		$parent  = $this->factory->project->create();
		$stable  = $this->factory->project->create( array( 'parent_project_id' => $parent->id ) );
		$dev_set = $this->factory->translation_set->create_with_project_and_locale( array(), array( 'parent_project_id' => $parent->id ) );
		$fields  = array( 'locale' => $dev_set->locale, 'slug' => $dev_set->slug );

		// The parent has a set too, so that the lookup walks past the requested project.
		$this->factory->translation_set->create( $fields + array( 'project_id' => $parent->id ) );
		$stable_set   = $this->factory->translation_set->create( $fields + array( 'project_id' => $stable->id ) );
		$dev_glossary = GP::$glossary->create_and_select( array( 'translation_set_id' => $dev_set->id ) );

		add_filter(
			'gp_glossary_by_set_or_parent_project',
			function ( $glossary, $translation_set, $project ) use ( $stable, $stable_set, $dev_glossary ) {
				if ( ! $glossary && $project->id === $stable->id && $translation_set->id === $stable_set->id ) {
					return $dev_glossary;
				}

				return $glossary;
			},
			10,
			3
		);

		$this->assertEquals( $dev_glossary, GP::$glossary->by_set_or_parent_project( $stable_set, $stable ) );
	}

	function test_delete() {
		$glossary = GP::$glossary->create_and_select( array( 'translation_set_id' => 1 ) );
		$glossary->delete();
		$new = GP::$glossary->by_set_id( 1 );
		$this->assertNotEquals( $glossary, $new );

	}

	/**
	 * @ticket gh-1845
	 */
	function test_delete_removes_its_entries_and_keeps_entries_of_other_glossaries() {
		global $wpdb;

		// ID 1 is used on purpose: a malformed where clause matched every row for it.
		$wpdb->insert( $wpdb->gp_glossaries, array( 'id' => 1, 'translation_set_id' => 1 ) );
		$glossary       = GP::$glossary->get( 1 );
		$other_glossary = GP::$glossary->create_and_select( array( 'translation_set_id' => 2 ) );

		GP::$glossary_entry->create( array( 'glossary_id' => $glossary->id, 'term' => 'term', 'part_of_speech' => 'noun', 'last_edited_by' => 1 ) );
		GP::$glossary_entry->create( array( 'glossary_id' => $other_glossary->id, 'term' => 'other term', 'part_of_speech' => 'noun', 'last_edited_by' => 1 ) );

		$glossary->delete();

		$this->assertEmpty( GP::$glossary_entry->find_many( array( 'glossary_id' => $glossary->id ) ) );
		$this->assertCount( 1, GP::$glossary_entry->find_many( array( 'glossary_id' => $other_glossary->id ) ) );
	}

	function test_description_defaults_to_empty_string() {
		$set      = $this->factory->translation_set->create_with_project_and_locale();
		$glossary = GP::$glossary->create_and_select( array( 'translation_set_id' => $set->id ) );

		// Reload from the database so the nullable column goes through the load path.
		$reloaded = GP::$glossary->get( $glossary->id );

		$this->assertSame( '', $reloaded->description );
	}

	/**
	 * @ticket gh-435
	 */
	function test_get_entries() {

		$this->assertFalse( GP::$glossary->get_entries() );

		$set = $this->factory->translation_set->create_with_project_and_locale();
		$glossary = GP::$glossary->create_and_select( array( 'translation_set_id' => $set->id ) );

		$test_entries = array(
			array(
				'term' => 'Term',
				'translation' => 'Translation',
				'glossary_id' => $glossary->id,
			),
			array(
				'term' => 'Term 2',
				'translation' => 'Translation 2',
				'glossary_id' => $glossary->id,
			),
		);

		GP::$glossary_entry->create_and_select( $test_entries[0] );
		$entries = $glossary->get_entries();

		$this->assertCount( 1, $entries );
		$this->assertInstanceOf( 'GP_Glossary_Entry', $entries[0] );

		$this->assertEquals( $entries[0]->term, $test_entries[0]['term'] );
		$this->assertEquals( $entries[0]->translation, $test_entries[0]['translation'] );

		GP::$glossary_entry->create_and_select( $test_entries[1] );

		// Test that caching is working.
		$this->assertCount( 1, $glossary->get_entries() );

		$new_glossary = GP::$glossary->get( $glossary->id );
		$this->assertCount( 2, $new_glossary->get_entries() );
	}

	/**
	 * @ticket gh-435
	 */
	function test_locale_glossary() {
		$locale = $this->factory->locale->create();
		$locale_set = $this->factory->translation_set->create( array( 'project_id' => 0, 'locale' => $locale->slug ) );
		$locale_glossary = GP::$glossary->create_and_select( array( 'translation_set_id' => $locale_set->id ) );

		$args = array(
			'locale' => $locale_set->locale,
			'slug' => $locale_set->slug,
		);
		$set = $this->factory->translation_set->create_with_project( $args );
		$glossary = GP::$glossary->create_and_select( array( 'translation_set_id' => $set->id ) );

		$test_entries = array(
			array(
				'term' => 'Term',
				'part_of_speech' => 'noun',
				'translation' => 'Translation',
				'glossary_id' => $glossary->id,
			),
			array(
				'term' => 'Term 2',
				'part_of_speech' => 'noun',
				'translation' => 'Translation 2',
				'glossary_id' => $locale_glossary->id,
			),
		);

		GP::$glossary_entry->create_and_select( $test_entries[0] );
		$this->assertCount( 1, $glossary->get_entries() );

		$route = new Testable_GP_Route_Translation;
		$extended_glossary = $route->testable_get_extended_glossary( $set, $set->project );
		$this->assertCount( 1, $extended_glossary->get_entries() );

		$locale_glossary_entry = GP::$glossary_entry->create_and_select( $test_entries[1] );
		$this->assertCount( 1, $locale_glossary->get_entries() );

		$route = new Testable_GP_Route_Translation;
		$extended_glossary = $route->testable_get_extended_glossary( $set, $set->project );
		$this->assertCount( 2, $extended_glossary->get_entries() );

		$locale_glossary_entry->term = 'Term';
		$locale_glossary_entry->save();

		$route = new Testable_GP_Route_Translation;
		$extended_glossary = $route->testable_get_extended_glossary( $set, $set->project );
		$entries = $extended_glossary->get_entries();

		// Count is now 1 as the term is overwritten by the project glossary.
		$this->assertCount( 1, $entries );
		$this->assertEquals( $test_entries[0]['translation'], $entries[0]->translation );
	}

	/**
	 * @ticket gh-435
	 */
	function test_locale_glossary_without_project_glossary() {
		$locale = $this->factory->locale->create();
		$locale_set = $this->factory->translation_set->create( array( 'project_id' => 0, 'locale' => $locale->slug ) );
		$locale_glossary = GP::$glossary->create_and_select( array( 'translation_set_id' => $locale_set->id ) );

		$set = $this->factory->translation_set->create_with_project( array(
			'locale' => $locale_set->locale,
			'slug' => $locale_set->slug,
		) );

		$entry = array(
			'term'           => 'Term 2',
			'part_of_speech' => 'noun',
			'translation'    => 'Translation 2',
			'glossary_id'    => $locale_glossary->id,
		);

		GP::$glossary_entry->create( $entry );

		$route = new Testable_GP_Route_Translation;
		$extended_glossary = $route->testable_get_extended_glossary( $set, $set->project );
		$this->assertInstanceOf( 'GP_Glossary', $extended_glossary );

		$entries = $extended_glossary->get_entries();
		$this->assertCount( 1, $entries );
		$this->assertEquals( $entry['translation'], $entries[0]->translation );
	}

	/**
	 * The editor merges every glossary of the list, also for a project without a glossary of its own.
	 */
	function test_extended_glossary_includes_additional_glossaries() {
		$locale          = $this->factory->locale->create();
		$locale_set      = $this->factory->translation_set->create( array( 'project_id' => 0, 'locale' => $locale->slug ) );
		$fields          = array( 'locale' => $locale_set->locale, 'slug' => $locale_set->slug );
		$set             = $this->factory->translation_set->create_with_project( $fields );
		$other_set       = $this->factory->translation_set->create_with_project( $fields );
		$locale_glossary = GP::$glossary->create_and_select( array( 'translation_set_id' => $locale_set->id ) );
		$other_glossary  = GP::$glossary->create_and_select( array( 'translation_set_id' => $other_set->id ) );

		$entry = array( 'part_of_speech' => 'noun', 'last_edited_by' => 1 );
		GP::$glossary_entry->create( $entry + array( 'glossary_id' => $locale_glossary->id, 'term' => 'order', 'translation' => 'locale' ) );
		GP::$glossary_entry->create( $entry + array( 'glossary_id' => $locale_glossary->id, 'term' => 'theme', 'translation' => 'locale' ) );
		GP::$glossary_entry->create( $entry + array( 'glossary_id' => $other_glossary->id, 'term' => 'order', 'translation' => 'other' ) );

		add_filter(
			'gp_glossaries_for_translation_set',
			function ( $glossaries, $translation_set, $project ) use ( $set, $other_glossary ) {
				if ( $translation_set->id === $set->id && $project->id === $set->project->id ) {
					array_unshift( $glossaries, $other_glossary );
				}

				return $glossaries;
			},
			10,
			3
		);

		$route   = new Testable_GP_Route_Translation;
		$entries = $route->testable_get_extended_glossary( $set, $set->project )->get_entries();

		$this->assertSame( array( 'order' => 'other', 'theme' => 'locale' ), wp_list_pluck( $entries, 'translation', 'term' ) );
	}
}

/**
 * Class that makes it possible to test protected functions.
 */
class Testable_GP_Route_Translation extends GP_Route_Translation {
	/**
	 * Wraps the protected get_extended_glossary function
	 *
	 * @param  GP_Translation_Set $translation_set translation_set for which to retrieve the glossary.
	 * @param  GP_Project         $project         project for finding potential parent projects.
	 * @return GP_Glossary                         extended glossary
	 */
	public function testable_get_extended_glossary( $translation_set, $project ) {
		return $this->get_extended_glossary( $translation_set, $project );
	}
}
