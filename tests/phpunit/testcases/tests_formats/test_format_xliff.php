<?php

class GP_Test_Format_XLIFF extends GP_UnitTestCase {
	/**
	 * @var GP_Translation_Set
	 */
	protected $translation_set;

	/**
	 * @var GP_Locale
	 */
	protected $locale;

	public function setUp(): void {
		parent::setUp();

		$this->translation_set = $this->factory->translation_set->create_with_project_and_locale( array(), array( 'name' => 'foo_project' ) );

		$this->locale = new GP_Locale(
			array(
				'slug'              => $this->translation_set->locale,
				'lang_code_iso_639_1' => 'de',
				'nplurals'          => 2,
				'plural_expression' => 'n != 1',
			)
		);
	}

	private function export( $entries, $locale = null ) {
		return GP::$formats['xliff']->print_exported_file( $this->translation_set->project, $locale ? $locale : $this->locale, $this->translation_set, $entries );
	}

	private function import( $contents ) {
		$file = wp_tempnam( 'test.xliff' );
		file_put_contents( $file, $contents );

		$result = GP::$formats['xliff']->read_translations_from_file( $file, $this->translation_set->project );
		unlink( $file );

		return $result;
	}

	private function entry( $entries, $singular, $context = null ) {
		$key = ( new Translation_Entry( compact( 'singular', 'context' ) ) )->key();

		$this->assertArrayHasKey( $key, $entries->entries );

		return $entries->entries[ $key ];
	}

	public function test_format_is_detected_by_both_extensions() {
		$this->assertInstanceOf( 'GP_Format_XLIFF', gp_get_import_file_format( null, 'de.xliff' ) );
		$this->assertInstanceOf( 'GP_Format_XLIFF', gp_get_import_file_format( null, 'de.xlf' ) );
	}

	public function test_read_originals_from_file() {
		$entries = GP::$formats['xliff']->read_originals_from_file( GP_DIR_TESTDATA . '/originals.xliff' );

		$this->assertCount( 4, $entries->entries );

		$save = $this->entry( $entries, 'Save' );
		$this->assertSame( 'Button label.', $save->extracted_comments );
		$this->assertSame( array( 'admin.php:12' ), $save->references );

		$this->entry( $entries, 'Post', 'verb' );
		$this->entry( $entries, 'Hello world', 'greeting' );
		$this->assertSame( '%d files', $this->entry( $entries, '%d file' )->plural );
	}

	public function test_read_translations_from_file() {
		$entries = GP::$formats['xliff']->read_translations_from_file( GP_DIR_TESTDATA . '/translation.xliff', $this->translation_set->project );

		$this->assertSame( array( 'Speichern' ), $this->entry( $entries, 'Save' )->translations );
		$this->assertSame( array( 'fuzzy' ), $this->entry( $entries, 'Post', 'verb' )->flags );
		$this->assertSame( array(), $this->entry( $entries, 'Cancel' )->translations );
		$this->assertSame( array( '%d Datei', '%d Dateien' ), $this->entry( $entries, '%d file' )->translations );
	}

	public function test_exported_file_reads_back_the_same() {
		$entry = new Translation_Entry(
			array(
				'singular'           => "<b>\"Fish\" & chips</b>\n  indented ]]> 🐟",
				'context'            => 'menu',
				'translations'       => array( " spaced \r\n & <i> " ),
				'extracted_comments' => 'A <note>',
				'references'         => array( 'src/menu.php:3', 'readme.txt' ),
			)
		);

		$actual = $this->entry( $this->import( $this->export( array( $entry ) ) ), $entry->singular, 'menu' );

		$this->assertSame( $entry->translations, $actual->translations );
		$this->assertSame( $entry->extracted_comments, $actual->extracted_comments );
		$this->assertSame( $entry->references, $actual->references );
		$this->assertSame( array(), $actual->flags );
	}

	public function test_export_follows_the_locale_plural_forms() {
		$this->locale->nplurals = 3;

		$entry = new Translation_Entry(
			array(
				'singular'     => 'one',
				'plural'       => 'many',
				'translations' => array( 'a', 'b', 'c' ),
			)
		);

		$exported = $this->export( array( $entry ) );

		$this->assertSame( 3, substr_count( $exported, '<trans-unit ' ) );
		$this->assertSame( array( 'a', 'b', 'c' ), $this->entry( $this->import( $exported ), 'one' )->translations );
	}

	public function test_export_keeps_the_plural_source_for_a_single_form_locale() {
		$this->locale->nplurals = 1;

		$entry = new Translation_Entry(
			array(
				'singular'     => 'one',
				'plural'       => 'many',
				'translations' => array( 'a' ),
			)
		);

		$actual = $this->entry( $this->import( $this->export( array( $entry ) ) ), 'one' );

		$this->assertSame( 'many', $actual->plural );
		$this->assertSame( array( 'a' ), $actual->translations );
	}

	public function test_export_marks_the_status() {
		$fuzzy   = new Translation_Entry( array( 'singular' => 'one', 'translations' => array( 'a' ) ) );
		$current = new Translation_Entry( array( 'singular' => 'two', 'translations' => array( 'b' ) ) );

		$fuzzy->translation_status   = 'fuzzy';
		$current->translation_status = 'current';

		$exported = $this->export( array( $fuzzy, $current ) );

		$this->assertStringContainsString( 'state="needs-review-translation"', $exported );
		$this->assertSame( 1, substr_count( $exported, 'approved="yes"' ) );
		$this->assertSame( array( 'fuzzy' ), $this->entry( $this->import( $exported ), 'one' )->flags );
	}

	public function test_export_uses_unique_ids_and_drops_invalid_characters() {
		$entries = array(
			new Translation_Entry( array( 'singular' => "a\x0Bb", 'context' => 'same' ) ),
			new Translation_Entry( array( 'singular' => 'two', 'context' => 'same' ) ),
		);

		$document = new DOMDocument();
		$this->assertTrue( $document->loadXML( $this->export( $entries ) ) );

		$ids = array();
		foreach ( $document->getElementsByTagName( 'trans-unit' ) as $unit ) {
			$ids[] = $unit->getAttribute( 'id' );
		}

		$this->assertCount( 2, array_unique( $ids ) );
		$this->assertSame( 'ab', $document->getElementsByTagName( 'source' )->item( 0 )->textContent );
	}

	public function test_xcode_unit_ids_become_the_context() {
		$entries = $this->import( '<xliff version="1.2"><file><header><tool tool-id="com.apple.dt.xcode"/></header><body><trans-unit id="welcome_title"><source>Welcome</source></trans-unit></body></file></xliff>' );

		$this->entry( $entries, 'Welcome', 'welcome_title' );
	}

	public function test_prefixed_namespace_is_read() {
		$entries = $this->import( '<x:xliff version="1.2" xmlns:x="urn:oasis:names:tc:xliff:document:1.2"><x:file><x:body><x:trans-unit id="1"><x:source>Save</x:source><x:target>Speichern</x:target></x:trans-unit></x:body></x:file></x:xliff>' );

		$this->assertSame( array( 'Speichern' ), $this->entry( $entries, 'Save' )->translations );
	}

	/**
	 * @dataProvider data_unreadable_files
	 */
	public function test_unreadable_files_are_refused( $contents ) {
		$this->assertFalse( $this->import( $contents ) );
	}

	public function data_unreadable_files() {
		return array(
			'empty'          => array( '' ),
			'not XML'        => array( 'msgid "Save"' ),
			'another format' => array( '<resources><string name="a">b</string></resources>' ),
			'no strings'     => array( '<xliff version="1.2"><file><body/></file></xliff>' ),
			'doctype'        => array( '<!DOCTYPE xliff [<!ENTITY a "b">]><xliff><file><body><trans-unit id="1"><source>&a;</source></trans-unit></body></file></xliff>' ),
		);
	}

	public function test_parse_error_reports_the_line() {
		$this->assertFalse( $this->import( "<xliff>\n<file>\n<body>" ) );
		$this->assertStringContainsString( 'line 3', GP::$formats['xliff']->get_read_error_message() );
	}

	public function test_imported_translations_are_saved_with_the_originals() {
		$project = $this->translation_set->project;

		GP::$original->import_for_project( $project, GP::$formats['xliff']->read_originals_from_file( GP_DIR_TESTDATA . '/originals.xliff' ) );

		$translations = GP::$formats['xliff']->read_translations_from_file( GP_DIR_TESTDATA . '/translation.xliff', $project );

		$this->assertSame( 3, $this->translation_set->import( $translations ) );
	}

	public function test_exports_the_entries_of_a_translation_set() {
		$original = $this->factory->original->create(
			array(
				'project_id' => $this->translation_set->project->id,
				'singular'   => 'one file',
				'plural'     => 'many files',
				'context'    => 'count',
				'comment'    => 'Shown in the footer.',
				'references' => 'footer.php:7 footer.php:9',
			)
		);
		$this->factory->translation->create(
			array(
				'translation_set_id' => $this->translation_set->id,
				'original_id'        => $original->id,
				'translation_0'      => 'eine Datei',
				'translation_1'      => 'viele Dateien',
				'status'             => 'current',
			)
		);

		$entries = GP::$translation->for_export( $this->translation_set->project, $this->translation_set );
		$actual  = $this->entry( $this->import( $this->export( $entries ) ), 'one file', 'count' );

		$this->assertSame( array( 'eine Datei', 'viele Dateien' ), $actual->translations );
		$this->assertSame( array( 'footer.php:7', 'footer.php:9' ), $actual->references );
		$this->assertSame( 'Shown in the footer.', $actual->extracted_comments );
	}
}
