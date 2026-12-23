<?php

class GP_Test_Route_Inherited_Glossary_Links extends GP_UnitTestCase_Route {
	public $route_class = 'GP_Route_Translation';

	public $parent_set;
	public $child_project;
	public $child_set;

	function setUp(): void {
		parent::setUp();

		$this->parent_set    = $this->factory->translation_set->create_with_project_and_locale();
		$this->child_project = $this->factory->project->create( array( 'parent_project_id' => $this->parent_set->project->id ) );
		$this->child_set     = $this->factory->translation_set->create(
			array(
				'project_id' => $this->child_project->id,
				'locale'     => $this->parent_set->locale,
				'slug'       => $this->parent_set->slug,
			)
		);

		$this->child_set->project = $this->child_project;
	}

	function render_translations_page() {
		$this->route->translations_get( $this->child_project->path, $this->child_set->locale, $this->child_set->slug );

		return $this->route->template_output;
	}

	function test_translations_page_links_to_the_inherited_glossary() {
		$glossary = GP::$glossary->create( array( 'translation_set_id' => $this->parent_set->id ) );

		$this->assertStringContainsString( 'href="' . $glossary->path() . '"', $this->render_translations_page() );
	}

	function test_a_sub_project_that_inherits_a_glossary_can_still_get_its_own() {
		GP::$glossary->create( array( 'translation_set_id' => $this->parent_set->id ) );
		$this->become_validator_for_set( $this->parent_set );

		$output = $this->render_translations_page();

		$this->assertStringContainsString( '>Project Glossary</a>', $output );
		$this->assertStringContainsString( 'Create Project Glossary', $output );
	}

	function test_no_glossary_can_be_created_for_a_set_whose_own_one_was_replaced_by_the_filter() {
		$parent_glossary = GP::$glossary->create( array( 'translation_set_id' => $this->parent_set->id ) );
		GP::$glossary->create( array( 'translation_set_id' => $this->child_set->id ) );
		add_filter(
			'gp_glossary_by_set_or_parent_project',
			function () use ( $parent_glossary ) {
				return $parent_glossary;
			}
		);
		$this->become_validator_for_set( $this->child_set );

		$this->assertStringNotContainsString( 'Create Project Glossary', $this->render_translations_page() );
	}

	function test_translations_page_does_not_offer_an_additional_glossary_as_project_glossary() {
		$other_glossary = GP::$glossary->create( array( 'translation_set_id' => $this->factory->translation_set->create_with_project_and_locale()->id ) );
		add_filter(
			'gp_glossaries_for_translation_set',
			function () use ( $other_glossary ) {
				return array( $other_glossary );
			}
		);
		$this->become_validator_for_set( $this->child_set );

		$output = $this->render_translations_page();

		$this->assertStringNotContainsString( '>Project Glossary</a>', $output );
		$this->assertStringContainsString( 'Create Project Glossary', $output );
	}

	function test_translations_page_does_not_offer_the_locale_glossary_as_project_glossary() {
		$locale_set = GP::$translation_set->create(
			array(
				'name'       => 'Locale glossary set',
				'slug'       => $this->child_set->slug,
				'project_id' => 0,
				'locale'     => $this->child_set->locale,
			)
		);
		GP::$glossary->create( array( 'translation_set_id' => $locale_set->id ) );
		$this->become_validator_for_set( $this->child_set );

		$output = $this->render_translations_page();

		$this->assertStringNotContainsString( '>Project Glossary</a>', $output );
		$this->assertStringContainsString( 'Create Project Glossary', $output );
	}
}
