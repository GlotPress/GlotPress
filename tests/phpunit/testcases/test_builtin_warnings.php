<?php

class GP_Test_Builtin_Translation_Warnings extends GP_UnitTestCase {

	function setUp(): void {
		parent::setUp();
		$this->w              = new GP_Builtin_Translation_Warnings();
		$this->l              = $this->factory->locale->create();
		$this->longer_than_20 = 'The little boy hid behind the counter and then came the wizard of all green wizards!';
		$this->shorter_than_5 = 'Boom';
	}

	function _assertWarning( $assert, $warning, $original, $translation, $locale = null ) {
		if ( is_null( $locale ) ) {
			$locale = $this->l;
		}
		$method = "warning_$warning";
		$this->$assert( true, $this->w->$method( $original, $translation, $locale ) );
	}

	function assertHasWarnings( $warning, $original, $translation, $locale = null ) {
		$this->_assertWarning( 'assertNotSame', $warning, $original, $translation, $locale );
	}

	function assertNoWarnings( $warning, $original, $translation, $locale = null ) {
		$this->_assertWarning( 'assertSame', $warning, $original, $translation, $locale );
	}

	function assertHasWarningsAndContainsOutput( $warning, $original, $translation, $output_expected, $locale = null ) {
		$this->assertHasWarnings( $warning, $original, $translation, $locale );
		if ( is_null( $locale ) ) {
			$locale = $this->l;
		}
		$method = "warning_$warning";
		$this->assertStringContainsString( $output_expected, $this->w->$method( $original, $translation, $locale ) );
	}

	function assertContainsOutput( $singular, $plural, $translations, $output_expected, $locale = null ) {
		if ( is_null( $locale ) ) {
			$locale = $this->l;
		}
		$this->assertEquals( $output_expected, $this->tw->check( $singular, $plural, $translations, $locale ) );
	}

	function test_length() {
		$this->assertNoWarnings( 'length', $this->longer_than_20, $this->longer_than_20 );
		$this->assertNoWarnings( 'length', 'number_format_', '' );
		$this->assertNoWarnings( 'length', 'html_lang_attribute', 'de' );
		$this->assertHasWarningsAndContainsOutput(
			'length',
			$this->longer_than_20,
			$this->shorter_than_5,
			'Lengths of source and translation differ too much.'
		);
	}

	function test_length_exclude() {
		$w_without_locale                           = new GP_Builtin_Translation_Warnings();
		$w_without_locale->length_exclude_languages = array( $this->l->slug );
		$this->assertSame( true, $w_without_locale->warning_length( $this->longer_than_20, $this->longer_than_20, $this->l ) );
		$this->assertSame( true, $w_without_locale->warning_length( $this->longer_than_20, $this->shorter_than_5, $this->l ) );
	}

	function test_tags() {
		$this->assertNoWarnings( 'tags', 'Baba', 'Баба' );
		$this->assertNoWarnings(
			'tags',
			'<p><abbr title="World Health Organization">WHO</abbr> was founded in 1948.</p>',
			'<p>La<abbr title="Organización Mundial de la Salud">OMS</abbr> se fundó en 1948.</p>'
		);
		$this->assertNoWarnings(
			'tags',
			'<button aria-label="Close">X</button><button aria-label="Open">O</button>',
			'<button aria-label="Cerrar">X</button><button aria-label="Abrir">A</button>'
		);
		$this->assertNoWarnings( 'tags', '<a href="%s">Baba</a>', '<a href="%s">Баба</a>' );
		$this->assertNoWarnings( 'tags', '<a href="%s" title="Blimp!">Baba</a>', '<a href="%s" title="Блимп!">Баба</a>' );
		$this->assertNoWarnings( 'tags', '<a href="%s" aria-label="Blimp!">Baba</a>', '<a href="%s" aria-label="Блимп!">Баба</a>' );
		$this->assertNoWarnings( 'tags', '<a href="%s" title="Blimp!" aria-label="Blimp!">Baba</a>', '<a href="%s" title="Блимп!" aria-label="Блимп!">Баба</a>' );
		$this->assertNoWarnings(
			'tags',
			'<a href="https://www.example.org" title="Example!" lang="en">Example URL</a>',
			'<a href="https://www.example.org" title="¡Ejemplo!" lang="es">URL de jemplo</a>'
		);
		$this->l->slug = 'ja';
		$this->assertNoWarnings(
			'tags',
			'<b>Text 1</b>, <i>Italic text</i>, Text 2, <em>Emphasized text</em>, Text 3',
			'<b>テキスト1</b>、イタリック体、テキスト2、エンファシス体、テキスト3',
			$this->l
		);
		$this->assertHasWarningsAndContainsOutput( 'tags', '</a>Incorrect link</a>', '<a>Incorrect link</a>', 'Expected </a>, got <a>.' );
		$this->assertNoWarnings(
			'tags',
			' Text 1 <a href="https://wordpress.org/plugins/example-plugin/">Example plugin</a> Text 2<a href="https://wordpress.com/log-in/">Log in</a> Text 3 <img src="example.jpg" alt="Example alt text">',
			' Texto 1 <a href="https://es.wordpress.org/plugins/example-plugin/">Plugin de ejemplo</a> Texto 2<a href="https://es.wordpress.com/log-in/">Acceder</a> Texto 3 <img src="example.jpg" alt="Texto alternativo de ejemplo">'
		);
		$this->assertNoWarnings(
			'tags',
			'<img src="https://en.wikipedia.org/wiki/WordPress#/media/File:WordPress_logo.svg" alt="WordPress in the Wikipedia">',
			'<img src="https://es.wikipedia.org/wiki/WordPress#/media/File:WordPress_logo.svg" alt="WordPress en la Wikipedia">'
		);
		$this->assertNoWarnings(
			'tags',
			' Text 1 <a href="https://wordpress.com/log-in">Log in</a> Text 2 <img src="https://en.gravatar.com/matt" alt="Matt\'s Gravatar"> ',
			' Texto 1 <a href="https://es.wordpress.com/log-in">Acceder</a> Texto 2 <img src="https://es.gravatar.com/matt" alt="Gravatar de Matt"> '
		);
		$this->assertHasWarningsAndContainsOutput(
			'tags',
			'<p>Paragraph</p>',
			'<p>Párrafo',
			'Missing tags from translation. Expected: </p>'
		);
		$this->assertHasWarningsAndContainsOutput(
			'tags',
			'Paragraph</p>',
			'<p>Párrafo</p>',
			'Too many tags in translation. Found: <p>'
		);
		$this->assertHasWarningsAndContainsOutput(
			'tags',
			'<h1>Title</h1><p>Text 1</p><br><b>Text 2</b>',
			'<h1>Título</h1><p>Texto 1<br><b>Texto 2</b>',
			'Missing tags from translation. Expected: </p>'
		);
		$this->assertHasWarningsAndContainsOutput(
			'tags',
			'<h1>Title</h1>Text 1</p><br><b>Text 2</b>',
			'<h1>Título</h1><p>Texto 1</p><br><b>Texto 2</b>',
			'Too many tags in translation. Found: <p>'
		);
		$this->assertHasWarningsAndContainsOutput(
			'tags',
			'<a href="%s" title="Blimp!">Baba</a>',
			'<a href="javascript:%s" title="Блимп!">Баба</a>',
			'The translation contains the following unexpected links: javascript:%s'
		);
		$this->assertHasWarningsAndContainsOutput(
			'tags',
			'<a href="javascript:%s" title="Blimp!">Baba</a>',
			'<a href="%s" title="Блимп!">Баба</a>',
			'The translation appears to be missing the following links: javascript:%s'
		);
		$this->assertHasWarningsAndContainsOutput(
			'tags',
			'<a href="https://www.example.org" title="Example!">Example URL</a>',
			'<a href="https://www.example.com" title="¡Ejemplo!">Ejemplo</a>',
			"The translation appears to be missing the following URLs: https://www.example.org\nThe translation contains the following unexpected URLs: https://www.example.com"
		);
		$this->assertHasWarningsAndContainsOutput(
			'tags',
			'<a href="%s" title="Blimp!">Baba</a>',
			'<a href="%s" x>Баба</a>',
			'Expected <a href="%s" title="Blimp!">, got <a href="%s" x>.'
		);
		// A tag that replaces one of two identical source tags must still be compared.
		$this->assertHasWarningsAndContainsOutput(
			'tags',
			'Line one<br>Line two<br>',
			'Linea uno<hr>Linea dos<br>',
			'Expected <br>, got <hr>.'
		);
		// Attributes appended after a changeable attribute (href/src/title) must not
		// be swallowed by the attribute normalization.
		$this->assertHasWarningsAndContainsOutput(
			'tags',
			'<a href="%s">Baba</a>',
			'<a href="%s" data-info="1">Баба</a>',
			'Expected <a href="%s">, got <a href="%s" data-info="1">.'
		);
		$this->assertHasWarningsAndContainsOutput(
			'tags',
			'<a href="%s">Baba</a>',
			'<a href="%s" data-info="1" data-extra="2">Баба</a>',
			'Expected <a href="%s">, got <a href="%s" data-info="1" data-extra="2">.'
		);
		// A value change to an attribute outside the allow-list must still warn.
		$this->assertHasWarningsAndContainsOutput(
			'tags',
			'<span data-role="a">%s</span>',
			'<span data-role="b">%s</span>',
			'Expected <span data-role="a">, got <span data-role="b">.'
		);
		// An allow-listed name appearing inside another attribute's value (title= within
		// a data-* value) must still be compared, so a change to it warns. This holds
		// whether or not the value has whitespace before the allow-listed name.
		$this->assertHasWarningsAndContainsOutput(
			'tags',
			'<span data-info="title=\'a\'">Text</span>',
			'<span data-info="title=\'b\'">Text</span>',
			'Expected <span data-info="title=\'a\'">, got <span data-info="title=\'b\'">.'
		);
		$this->assertHasWarningsAndContainsOutput(
			'tags',
			'<span data-info="x title=\'a\'">Text</span>',
			'<span data-info="x title=\'b\'">Text</span>',
			'Expected <span data-info="x title=\'a\'">, got <span data-info="x title=\'b\'">.'
		);
		// The URL compared is the tag's own href/src, not one that appears inside
		// another attribute's value.
		$this->assertHasWarningsAndContainsOutput(
			'tags',
			'<a href="https://www.example.org/docs">Docs</a>',
			'<a href="https://www.example.com/?x=href=\'https://www.example.org/docs\'">Doku</a>',
			'The translation appears to be missing the following URLs: https://www.example.org/docs'
		);
		$this->assertHasWarningsAndContainsOutput(
			'tags',
			'<img src="https://www.example.org/a.png" alt="A">',
			'<img src="https://www.example.com/b.png?x=src=\'https://www.example.org/a.png\'" alt="B">',
			'The translation appears to be missing the following URLs: https://www.example.org/a.png'
		);
		// href is compared on every tag that carries it, not only on <a>.
		$this->assertHasWarningsAndContainsOutput(
			'tags',
			'<link href="https://www.example.org/style.css">',
			'<link href="https://www.example.com/style.css">',
			'The translation appears to be missing the following URLs: https://www.example.org/style.css'
		);
		$this->assertHasWarningsAndContainsOutput(
			'tags',
			'<p>Baba</p>',
			'</p>Баба<p>',
			'The translation contains incorrect HTML tags: Unexpected end tag : p'
		);
		$this->assertHasWarningsAndContainsOutput(
			'tags',
			'<h1>Hello</h1><h2>Peter</h2>',
			'<h1>Hola</h1></h2>Pedro<h2>',
			'The translation contains incorrect HTML tags: Unexpected end tag : h2'
		);
		$this->assertHasWarningsAndContainsOutput(
			'tags',
			'<img src="https://es.wikipedia.org/wiki/WordPress#/media/File:WordPress_logo.svg" alt="WordPress en la Wikipedia">',
			'<img src="https://en.wikipedia.org/wiki/WordPress#/media/File:WordPress_logo.svg" alt="WordPress in the Wikipedia">',
			"The translation appears to be missing the following URLs: https://es.wikipedia.org/wiki/WordPress#/media/File:WordPress_logo.svg\nThe translation contains the following unexpected URLs: https://en.wikipedia.org/wiki/WordPress#/media/File:WordPress_logo.svg"
		);
		$this->l->slug = 'ja';
		$this->assertHasWarningsAndContainsOutput(
			'tags',
			'<b>Text 1</b>, <i>Italic text</i>, Text 2, <em>Emphasized text</em>, Text 3',
			'</b>テキスト1<b>、イタリック体、テキスト2、エンファシス体、テキスト3',
			'The translation contains incorrect HTML tags: Unexpected end tag : b',
			$this->l
		);
	}

	function test_add_all() {
		$warnings = $this->getMockBuilder( 'GP_Translation_Warnings' )->getMock();
		// we check for the number of warnings, because PHPUnit doesn't allow
		// us to check if each argument is a callable
		$warnings->expects( $this->exactly( 11 ) )->method( 'add' )->will( $this->returnValue( true ) );
		$this->w->add_all( $warnings );
	}

	function test_placeholders() {
		$this->assertNoWarnings( 'placeholders', '%s baba', '%s баба' );
		$this->assertNoWarnings( 'placeholders', '%s baba', 'баба %s' );
		$this->assertNoWarnings( 'placeholders', '%s baba', 'баба %s' );
		$this->assertNoWarnings( 'placeholders', '%1$s baba %2$s dyado', '%1$sбабадядо%2$s' );
		$this->assertNoWarnings( 'placeholders', '% baba', 'баба' );
		$this->assertNoWarnings( 'placeholders', '% baba', '% баба' );
		$this->assertNoWarnings( 'placeholders', '%1$s baba', '%1$s баба' );
		$this->assertNoWarnings( 'placeholders', '%sHome%s', '%sНачало%s' );
		$this->assertNoWarnings( 'placeholders', 'This string has %stwo variables%s.', 'Deze string heeft %stwee variabelen%s.' );
		$this->assertNoWarnings( 'placeholders', '%% baba', '%% баба' );
		$this->assertNoWarnings( 'placeholders', '%s%% baba', '%s%% баба' );
		$this->assertNoWarnings( 'placeholders', '%1$d baba %2$@', '%2$@ баба %1$d' );
		$this->assertNoWarnings( 'placeholders', '%1$.4f baba', '%1$.4f баба' );
		$this->assertNoWarnings( 'placeholders', '%2$.2fMB baba', '%2$.2fMB баба' );
		$this->assertNoWarnings( 'placeholders', 'Data: %1$.2fMB | Index: %2$.2fMB | Free: %3$.2fMB | Engine: %4$s', 'Data: %1$.2fMB | Index: %2$.2fMB | Free: %3$.2fMB | Engine: %4$s' );

		$this->assertHasWarningsAndContainsOutput(
			'placeholders',
			'%1$.2f baba',
			'%1$.f баба',
			'Missing %1$.2f placeholder in translation.'
		);
		$this->assertHasWarningsAndContainsOutput(
			'placeholders',
			'%1$.f baba',
			'%1$.4f баба',
			'Extra %1$.4f placeholder in translation.'
		);
		$this->assertHasWarningsAndContainsOutput(
			'placeholders',
			'%s baba',
			'баба',
			'Missing %s placeholder in translation.'
		);
		$this->assertHasWarningsAndContainsOutput(
			'placeholders',
			'%s baba',
			'% баба',
			'Missing %s placeholder in translation.'
		);
		$this->assertHasWarningsAndContainsOutput(
			'placeholders',
			'%1$s baba',
			'баба',
			'Missing %1$s placeholder in translation.'
		);
		$this->assertHasWarningsAndContainsOutput(
			'placeholders',
			'%% baba',
			'% баба',
			'Missing %% placeholder in translation.'
		);
		$this->assertHasWarningsAndContainsOutput(
			'placeholders',
			'%s baba',
			'%%s баба',
			'Missing %s placeholder in translation.'
		);
		$this->assertHasWarningsAndContainsOutput(
			'placeholders',
			'%1$s baba',
			'%%1$s баба',
			'Missing %1$s placeholder in translation.'
		);
		$this->assertHasWarningsAndContainsOutput(
			'placeholders',
			'баба',
			'%s baba',
			'Extra %s placeholder in translation.'
		);
		$this->assertHasWarningsAndContainsOutput(
			'placeholders',
			'%1$d baba %2$@',
			'%1$d baba',
			'Missing %2$@ placeholder in translation.'
		);
		$this->assertHasWarningsAndContainsOutput(
			'placeholders',
			'%1$d baba',
			'%1$d baba %2$@',
			'Extra %2$@ placeholder in translation.'
		);
	}

	function test_should_begin_end_on_newline() {
		$this->assertHasWarningsAndContainsOutput(
			'should_begin_on_newline',
			"\nbaba",
			'baba',
			'Original and translation should both begin on newline.'
		);
		$this->assertHasWarningsAndContainsOutput(
			'should_not_begin_on_newline',
			'baba',
			"\nbaba",
			'Translation should not begin on newline.'
		);
		$this->assertHasWarningsAndContainsOutput(
			'should_end_on_newline',
			"baba\n",
			'baba',
			'Original and translation should both end on newline.'
		);
		$this->assertHasWarningsAndContainsOutput(
			'should_not_end_on_newline',
			'baba',
			"baba\n",
			'Translation should not end on newline.'
		);

		$this->assertNoWarnings( 'should_begin_on_newline', 'baba', 'baba' );
		$this->assertNoWarnings( 'should_not_begin_on_newline', 'baba', 'baba' );
		$this->assertNoWarnings( 'should_end_on_newline', 'baba', 'baba' );
		$this->assertNoWarnings( 'should_not_end_on_newline', 'baba', 'baba' );

		$this->assertNoWarnings( 'should_begin_on_newline', "baba\n", "baba\n" );
		$this->assertNoWarnings( 'should_not_begin_on_newline', "baba\n", "baba\n" );
		$this->assertNoWarnings( 'should_end_on_newline', "baba\n", "baba\n" );
		$this->assertNoWarnings( 'should_not_end_on_newline', "baba\n", "baba\n" );

		$this->assertNoWarnings( 'should_begin_on_newline', "\nbaba", "\nbaba" );
		$this->assertNoWarnings( 'should_not_begin_on_newline', "\nbaba", "\nbaba" );
		$this->assertNoWarnings( 'should_end_on_newline', "\nbaba", "\nbaba" );
		$this->assertNoWarnings( 'should_not_end_on_newline', "\nbaba", "\nbaba" );
	}

	function test_placeholders_with_flags_width_and_precision() {
		$this->assertNoWarnings( 'placeholders', '%-10s items', '%-10s Elemente' );
		$this->assertNoWarnings( 'placeholders', '%10s items', '%10s Elemente' );
		$this->assertNoWarnings( 'placeholders', '%+d points', '%+d Punkte' );
		$this->assertNoWarnings( 'placeholders', 'Up to 50%+bonus', 'Bis zu 50 % + Bonus' );
		$this->assertHasWarningsAndContainsOutput( 'placeholders', '%-10s items', 'Elemente', 'Missing %-10s placeholder in translation.' );
		$this->assertHasWarningsAndContainsOutput( 'placeholders', '%10s items', 'Elemente', 'Missing %10s placeholder in translation.' );
		$this->assertHasWarningsAndContainsOutput( 'placeholders', '%+d points', 'Punkte', 'Missing %+d placeholder in translation.' );
		$this->assertHasWarningsAndContainsOutput( 'placeholders', "%'*10s items", 'Elemente', "Missing %'*10s placeholder in translation." );
	}

	/**
	 * @link https://meta.trac.wordpress.org/ticket/5621
	 */
	public function test_placeholders_numbered_in_translation() {
		$this->assertNoWarnings( 'placeholders', '%s to %s', '%2$s ba %1$s' );
		$this->assertNoWarnings( 'placeholders', '%d%% of %-10s', '%2$-10s: %1$d%%' );

		// Dropping the numbers of the original stays a warning.
		$this->assertHasWarningsAndContainsOutput( 'placeholders', '%1$s to %2$s', '%s ba %s', 'Missing %1$s placeholder in translation.' );

		// `%1$d` would print the string argument as a number.
		$this->assertHasWarningsAndContainsOutput( 'placeholders', '%s has %d items', '%2$s %1$d', 'Missing %s placeholder in translation.' );

		// Each argument has to be printed once.
		$this->assertHasWarningsAndContainsOutput( 'placeholders', '%s to %s', '%1$s ba %1$s', 'Missing %s placeholder in translation.' );
	}

	function test_placeholders_using_check() {
		$w       = new GP_Translation_Warnings();
		$builtin = new GP_Builtin_Translation_Warnings();
		$w->add( 'placeholder', array( $builtin, 'warning_placeholders' ) );

		$fr = new GP_Locale(
			array(
				'nplurals'          => 2,
				'plural_expression' => 'n > 1',
			)
		);
		$this->assertEquals(
			null,
			$w->check( 'original %1$s', 'original %2$s', array( 'translation %1$s', 'translation %2$s' ), $fr )
		);
		$this->assertEquals(
			null,
			$w->check( 'original %1$s', 'original %2$s', array( null ), $fr )
		);
		$this->assertEquals(
			null,
			$w->check( 'original', 'original %s', array( 'translation', 'translation %s' ), $fr )
		);
		$this->assertEquals(
			array( 1 => array( 'placeholder' => 'Missing %2$s placeholder in translation.' ) ),
			$w->check( 'original %1$s', 'original %2$s', array( 'translation %1$s', 'translation' ), $fr )
		);
		$this->assertEquals(
			array( 0 => array( 'placeholder' => 'Missing %1$s placeholder in translation.' ) ),
			$w->check( 'original %1$s', 'original %2$s', array( 'translation', 'translation  %2$s' ), $fr )
		);

		$de = new GP_Locale(
			array(
				'nplurals'          => 2,
				'plural_expression' => 'n != 1',
			)
		);
		$this->assertEquals(
			null,
			$w->check( 'original %1$s', 'original %2$s', array( 'translation %1$s', 'translation %2$s' ), $de )
		);
		$this->assertEquals(
			null,
			$w->check( 'original', 'original %s', array( 'translation', 'translation %s' ), $de )
		);

		$ja = new GP_Locale(
			array(
				'nplurals'          => 1,
				'plural_expression' => '0',
			)
		);

		$this->assertEquals(
			null,
			$w->check( 'original %1$s', 'original %2$s', array( 'translation %2$s' ), $ja )
		);
		$this->assertEquals(
			null,
			$w->check( 'original', 'original %s', array( 'translation %s' ), $ja )
		);
		$this->assertEquals(
			array( 0 => array( 'placeholder' => 'Missing %2$s placeholder in translation.' ) ),
			$w->check( 'original %1$s', 'original %2$s', array( 'translation' ), $ja )
		);

		$ru = new GP_Locale(
			array(
				'nplurals'          => 3,
				'plural_expression' => '(n%10==1 && n%100!=11 ? 0 : n%10>=2 && n%10<=4 && (n%100<10 || n%100>=20) ? 1 : 2)',
			)
		);

		$this->assertEquals(
			null,
			$w->check( 'original %1$s', 'original %2$s', array( 'translation %1$s', 'translation %2$s', 'translation 2 %2$s' ), $ru )
		);
		$this->assertEquals(
			null,
			$w->check( 'original', 'original %s', array( 'translation', 'translation 2 %s', 'translation 3 %s' ), $ru )
		);
		$this->assertEquals(
			array( 1 => array( 'placeholder' => 'Missing %2$s placeholder in translation.' ) ),
			$w->check( 'original %1$s', 'original %2$s', array( 'translation %1$s', 'translation 2', 'translation 3 %2$s' ), $ru )
		);
		$this->assertEquals(
			array( 2 => array( 'placeholder' => 'Missing %s placeholder in translation.' ) ),
			$w->check( 'original', 'original %s', array( 'translation', 'translation 2 %s', 'translation 3' ), $ru )
		);
		$this->assertEquals(
			array(
				1 => array( 'placeholder' => 'Missing %s placeholder in translation.' ),
				2 => array( 'placeholder' => 'Missing %s placeholder in translation.' ),
			),
			$w->check( 'original', 'original %s', array( 'translation', 'translation 2', 'translation 3' ), $ru )
		);
	}

	/**
	 * @ticket gh-2142
	 */
	public function test_placeholders_using_check_single_number_forms() {
		$w       = new GP_Translation_Warnings();
		$builtin = new GP_Builtin_Translation_Warnings();
		$w->add( 'placeholder', array( $builtin, 'warning_placeholders' ) );

		$ar = new GP_Locale(
			array(
				'nplurals'          => 6,
				'plural_expression' => '(n == 0) ? 0 : ((n == 1) ? 1 : ((n == 2) ? 2 : ((n % 100 >= 3 && n % 100 <= 10) ? 3 : ((n % 100 >= 11 && n % 100 <= 99) ? 4 : 5))))',
			)
		);
		$de = new GP_Locale(
			array(
				'nplurals'          => 2,
				'plural_expression' => 'n != 1',
			)
		);
		$fr = new GP_Locale(
			array(
				'nplurals'          => 2,
				'plural_expression' => 'n > 1',
			)
		);
		$pl = new GP_Locale(
			array(
				'nplurals'          => 3,
				'plural_expression' => '(n == 1) ? 0 : ((n % 10 >= 2 && n % 10 <= 4 && (n % 100 < 12 || n % 100 > 14)) ? 1 : 2)',
			)
		);
		$ru = new GP_Locale(
			array(
				'nplurals'          => 3,
				'plural_expression' => '(n % 10 == 1 && n % 100 != 11) ? 0 : ((n % 10 >= 2 && n % 10 <= 4 && (n % 100 < 12 || n % 100 > 14)) ? 1 : 2)',
			)
		);

		// Arabic forms 0, 1 and 2 are only used for 0, 1 and 2, and say the number in words.
		$this->assertNull(
			$w->check(
				'%d taxonomy deleted.',
				'%d taxonomies deleted.',
				array( 'لم يتم حذف أي فئة.', 'تم حذف فئة واحدة.', 'تم حذف فئتين.', 'تم حذف %d فئات.', 'تم حذف %d فئةً.', 'تم حذف %d فئة.' ),
				$ar
			)
		);

		// Form 0 of `n != 1` is only used for 1.
		$this->assertNull(
			$w->check( '%d comment', '%d comments', array( 'Ein Kommentar', '%d Kommentare' ), $de )
		);

		// Without a numeric placeholder the count can be any of them, here a number formatted as `%s`.
		$this->assertNull(
			$w->check( '%1$s response to %2$s', '%1$s responses to %2$s', array( 'translation %2$s', 'translation %1$s %2$s' ), $de )
		);

		// A numbered count can be left out wherever it stands.
		$this->assertNull(
			$w->check( '%1$d item in %2$s', '%1$d items in %2$s', array( 'translation %2$s', 'translation %2$s', 'translation %2$s', 'translation %1$d %2$s', 'translation %1$d %2$s', 'translation %1$d %2$s' ), $ar )
		);

		// The last unnumbered placeholder can be left out.
		$this->assertNull(
			$w->check( '%s item in %d', '%s items in %d', array( 'translation %s', 'translation %s %d' ), $de )
		);

		// Form 0 of Russian is used for 1, 21, 31 and so on.
		$this->assertSame(
			array( 0 => array( 'placeholder' => 'Missing %d placeholder in translation.' ) ),
			$w->check( '%d file', '%d files', array( 'translation', 'translation %d', 'translation %d' ), $ru )
		);

		// Form 0 of `n > 1` is used for 0 and 1.
		$this->assertSame(
			array( 0 => array( 'placeholder' => 'Missing %d placeholder in translation.' ) ),
			$w->check( '%d comment', '%d comments', array( 'Un commentaire', '%d commentaires' ), $fr )
		);

		// Arabic form 3 is used for 3 to 10.
		$this->assertSame(
			array( 3 => array( 'placeholder' => 'Missing %d placeholder in translation.' ) ),
			$w->check(
				'%d taxonomy deleted.',
				'%d taxonomies deleted.',
				array( 'لم يتم حذف أي فئة.', 'تم حذف فئة واحدة.', 'تم حذف فئتين.', 'تم حذف فئات.', 'تم حذف %d فئةً.', 'تم حذف %d فئة.' ),
				$ar
			)
		);

		// With a numeric placeholder, the one left out has to be the number.
		$this->assertSame(
			array( 1 => array( 'placeholder' => 'Missing %1$s placeholder in translation.' ) ),
			$w->check( '%1$s has %2$d item', '%1$s has %2$d items', array( 'translation %1$s', 'translation %2$d', 'translation %1$s', 'translation %1$s %2$d', 'translation %1$s %2$d', 'translation %1$s %2$d' ), $ar )
		);

		// Polish form 0 is only used for 1, but swapping the placeholder is not leaving it out.
		$this->assertSame(
			array( 0 => array( 'placeholder' => 'Missing %d placeholder in translation.' ) ),
			$w->check( 'Open revisions screen: %d revision', 'Open revisions screen: %d revisions', array( 'translation %s', 'translation %d', 'translation %d' ), $pl )
		);

		// Only one placeholder can be left out.
		$this->assertSame(
			array( 1 => array( 'placeholder' => 'Missing %1$d placeholder in translation.' ) ),
			$w->check( '%1$d item and %2$d selected', '%1$d items and %2$d selected', array( 'translation %2$d', 'translation', 'translation %2$d', 'translation %1$d %2$d', 'translation %1$d %2$d', 'translation %1$d %2$d' ), $ar )
		);

		// The unnumbered placeholder that is kept would print the first number, whichever one was left out.
		$this->assertSame(
			array( 0 => array( 'placeholder' => 'Missing %d placeholder in translation.' ) ),
			$w->check( '%d item and %d selected', '%d items and %d selected', array( 'translation %d', 'translation %d %d' ), $de )
		);

		// Without a numeric placeholder the count could be either `%s`, but the one kept would print the first argument.
		$this->assertSame(
			array( 0 => array( 'placeholder' => 'Missing %s placeholder in translation.' ) ),
			$w->check( '%s item in %s', '%s items in %s', array( 'translation %s', 'translation %s %s' ), $de )
		);

		// An unnumbered placeholder followed by another one cannot be left out, as the next one would print the number.
		$this->assertSame(
			array( 1 => array( 'placeholder' => 'Missing %d placeholder in translation.' ) ),
			$w->check( '%d item in %s', '%d items in %s', array( 'translation %d %s', 'translation %s', 'translation %d %s', 'translation %d %s', 'translation %d %s', 'translation %d %s' ), $ar )
		);

		// A literal percent sign is not a number.
		$this->assertSame(
			array( 0 => array( 'placeholder' => 'Missing %% placeholder in translation.' ) ),
			$w->check( '%s item, 50%% off', '%s items, 50%% off', array( 'translation %s', 'translation %s 50%%' ), $de )
		);

		// An original without a plural has no plural form to leave the number out of.
		$this->assertSame(
			array( 0 => array( 'placeholder' => 'Missing %d placeholder in translation.' ) ),
			$w->check( '%d comment', null, array( 'Ein Kommentar' ), $de )
		);
	}

	function test_mismatching_urls() {
		$this->assertNoWarnings( 'mismatching_urls', 'https://www.example', 'https://www.example' );
		$this->assertNoWarnings( 'mismatching_urls', 'http://www.example', 'http://www.example' );
		$this->assertNoWarnings( 'mismatching_urls', '//www.example', '//www.example' );
		$this->assertNoWarnings( 'mismatching_urls', '"//www.example"', '"//www.example.com"' );
		$this->assertNoWarnings( 'mismatching_urls', "'//www.example'", "'//www.example.com'" );
		$this->assertNoWarnings( 'mismatching_urls', '// www.example', '// www.example.comte	' );
		$this->assertNoWarnings( 'mismatching_urls', 'http://127.0.0.1', 'https://127.0.0.1' );
		$this->assertNoWarnings( 'mismatching_urls', 'https://127.0.0.1', 'http://127.0.0.1' );
		$this->assertNoWarnings( 'mismatching_urls', 'https://www.example.com', 'https://www.example.com/' );
		$this->assertNoWarnings( 'mismatching_urls', 'https://www.example.com/', 'https://www.example.com' );
		$this->assertNoWarnings( 'mismatching_urls', 'http://www.example.com', 'https://www.example.com/' );
		$this->assertNoWarnings( 'mismatching_urls', 'http://www.example.com/', 'https://www.example.com' );
		$this->assertNoWarnings( 'mismatching_urls', 'http://wordpress.org/plugins/example-plugin/', 'https://wordpress.org/plugins/example-plugin' );
		$this->assertNoWarnings( 'mismatching_urls', 'https://wordpress.org/plugins/example-plugin', 'http://wordpress.org/plugins/example-plugin/' );
		$this->assertNoWarnings( 'mismatching_urls', 'http://www.example.com/wp-content/uploads/2020/12/logo.png', 'https://www.example.com/wp-content/uploads/2020/12/logo.png' );
		$this->assertNoWarnings( 'mismatching_urls', 'Text1 https://www.example.com Text2 https://www.example.org Text3', 'Texto1 https://www.example.com Texto2 https://www.example.org Texto3' );
		$this->assertNoWarnings( 'mismatching_urls', 'Text1 https://www.example.com Text2 https://www.example.org Text3', ' Texto3 https://www.example.org Texto2 https://www.example.com Texto1  ' );
		$this->assertNoWarnings( 'mismatching_urls', 'Text1 https://www.example.com Text2 https://www.example.org Text3', '  https://www.example.org Texto1   Texto3   https://www.example.com  Texto2  ' );
		$this->assertNoWarnings( 'mismatching_urls', 'Text1 https://www.example.com Text2 https://www.example.org Text3', '  https://www.example.org https://www.example.com ' );
		$this->assertNoWarnings( 'mismatching_urls', 'https://wordpress.org/plugins/example-plugin/', 'https://es.wordpress.org/plugins/example-plugin/' );
		$this->assertNoWarnings( 'mismatching_urls', 'https://wordpress.com/log-in/', 'https://es.wordpress.com/log-in/' );
		$this->assertNoWarnings( 'mismatching_urls', 'https://en.gravatar.com/matt', 'https://es.gravatar.com/matt' );
		$this->assertNoWarnings( 'mismatching_urls', 'https://en.wikipedia.org/wiki/WordPress', 'https://es.wikipedia.org/wiki/WordPress' );

		$this->assertHasWarningsAndContainsOutput(
			'mismatching_urls',
			'HTTPS://WWW.EXAMPLE',
			'https://www.example',
			"The translation appears to be missing the following URLs: HTTPS://WWW.EXAMPLE\nThe translation contains the following unexpected URLs: https://www.example"
		);
		$this->assertHasWarningsAndContainsOutput(
			'mismatching_urls',
			'https://www.example',
			'HTTPS://WWW.EXAMPLE',
			"The translation appears to be missing the following URLs: https://www.example\nThe translation contains the following unexpected URLs: HTTPS://WWW.EXAMPLE"
		);
		$this->assertHasWarningsAndContainsOutput(
			'mismatching_urls',
			'HtTpS://WwW.eXaMpLe',
			'https://www.example',
			"The translation appears to be missing the following URLs: HtTpS://WwW.eXaMpLe\nThe translation contains the following unexpected URLs: https://www.example"
		);
		$this->assertHasWarningsAndContainsOutput(
			'mismatching_urls',
			'https://www.example.com',
			'https://www.example.org',
			"The translation appears to be missing the following URLs: https://www.example.com\nThe translation contains the following unexpected URLs: https://www.example.org"
		);
		$this->assertHasWarningsAndContainsOutput(
			'mismatching_urls',
			'//www.example.com',
			'http://www.example.org',
			"The translation appears to be missing the following URLs: //www.example.com\nThe translation contains the following unexpected URLs: http://www.example.org"
		);
		$this->assertHasWarningsAndContainsOutput(
			'mismatching_urls',
			'//www.example.com',
			'https://www.example.org',
			"The translation appears to be missing the following URLs: //www.example.com\nThe translation contains the following unexpected URLs: https://www.example.org"
		);
		$this->assertHasWarningsAndContainsOutput(
			'mismatching_urls',
			'http://www.example.com',
			'//www.example.org',
			"The translation appears to be missing the following URLs: http://www.example.com\nThe translation contains the following unexpected URLs: //www.example.org"
		);
		$this->assertHasWarningsAndContainsOutput(
			'mismatching_urls',
			'https://www.example.com',
			'//www.example.org',
			"The translation appears to be missing the following URLs: https://www.example.com\nThe translation contains the following unexpected URLs: //www.example.org"
		);
		$this->assertHasWarningsAndContainsOutput(
			'mismatching_urls',
			'https://www.exañple.com',
			'https://www.example.com',
			"The translation appears to be missing the following URLs: https://www.exañple.com\nThe translation contains the following unexpected URLs: https://www.example.com"
		);
		$this->assertHasWarningsAndContainsOutput(
			'mismatching_urls',
			'https://www.example.com',
			'https://www.exañple.com',
			"The translation appears to be missing the following URLs: https://www.example.com\nThe translation contains the following unexpected URLs: https://www.exañple.com"
		);
		$this->assertHasWarningsAndContainsOutput(
			'mismatching_urls',
			'https://www.wordpress.org/plugins/example-plugin/',
			'https://es.wordpress.org/plugins/example-plugin/',
			"The translation appears to be missing the following URLs: https://www.wordpress.org/plugins/example-plugin/\nThe translation contains the following unexpected URLs: https://es.wordpress.org/plugins/example-plugin/"
		);
		$this->assertHasWarningsAndContainsOutput(
			'mismatching_urls',
			'https://www.wordpress.com/log-in/',
			'https://es.wordpress.com/log-in/',
			"The translation appears to be missing the following URLs: https://www.wordpress.com/log-in/\nThe translation contains the following unexpected URLs: https://es.wordpress.com/log-in/"
		);
		$this->assertHasWarningsAndContainsOutput(
			'mismatching_urls',
			'https://es.gravatar.com/matt',
			'https://en.gravatar.com/matt',
			"The translation appears to be missing the following URLs: https://es.gravatar.com/matt\nThe translation contains the following unexpected URLs: https://en.gravatar.com/matt"
		);
		$this->assertHasWarningsAndContainsOutput(
			'mismatching_urls',
			'https://es.wikipedia.org/wiki/WordPress',
			'https://en.wikipedia.org/wiki/WordPress',
			"The translation appears to be missing the following URLs: https://es.wikipedia.org/wiki/WordPress\nThe translation contains the following unexpected URLs: https://en.wikipedia.org/wiki/WordPress"
		);
		$this->assertHasWarningsAndContainsOutput(
			'mismatching_urls',
			'Text1 https://www.example.com Text2',
			'Texto1 Texto2',
			'The translation appears to be missing the following URLs: https://www.example.com'
		);
		$this->assertHasWarningsAndContainsOutput(
			'mismatching_urls',
			'Text1 Text2',
			'Texto1 https://www.example.com Texto2',
			'The translation contains the following unexpected URLs: https://www.example.com'
		);
		$this->assertHasWarningsAndContainsOutput(
			'mismatching_urls',
			'Text1 https://www.example.com Text2 https://www.example.org',
			'Texto1 https://www.example.com Texto2',
			'The translation appears to be missing the following URLs: https://www.example.org'
		);
		$this->assertHasWarningsAndContainsOutput(
			'mismatching_urls',
			'Text1 https://www.example.com Text2',
			'Texto1 https://www.example.com Texto2 https://www.example.org',
			'The translation contains the following unexpected URLs: https://www.example.org'
		);
	}

	function test_named_placeholders() {
		$this->assertNoWarnings( 'named_placeholders', '###NEW_EMAIL###', '###NEW_EMAIL###' );
		$this->assertNoWarnings( 'named_placeholders', '###new-email###', '###new-email###' );
		$this->assertNoWarnings(
			'named_placeholders',
			'Hi ###USERNAME###, we sent to ###EMAIL### your new password from "###SITENAME###" (###SITEURL###)',
			'Hola ###USERNAME###, te enviamos desde «###SITENAME###» (###SITEURL###) tu nueva contraseña a ###EMAIL###'
		);

		$this->assertHasWarningsAndContainsOutput(
			'named_placeholders',
			'###NEW_EMAIL###',
			'##NEW_EMAIL##',
			'The translation appears to be missing the following placeholders: ###NEW_EMAIL###'
		);
		$this->assertHasWarningsAndContainsOutput(
			'named_placeholders',
			'##NEW_EMAIL###',
			'###NEW_EMAIL###',
			'The translation contains the following unexpected placeholders: ###NEW_EMAIL###'
		);
		$this->assertHasWarningsAndContainsOutput(
			'named_placeholders',
			'###NEW_EMAIL###',
			'###NUEVO_CORREO###',
			"The translation appears to be missing the following placeholders: ###NEW_EMAIL###\nThe translation contains the following unexpected placeholders: ###NUEVO_CORREO###"
		);
		$this->assertHasWarningsAndContainsOutput(
			'named_placeholders',
			'Hi ###USERNAME###, we sent to ###EMAIL### your new password from "###SITENAME###" (###SITEURL###)',
			'Hola ##USERNAME##, te enviamos desde «###SITENAME###» (###SITEURL###) tu nueva contraseña a ###EMAIL###',
			'The translation appears to be missing the following placeholders: ###USERNAME###'
		);
		$this->assertHasWarningsAndContainsOutput(
			'named_placeholders',
			'Hi ###USERNAME###, we sent to ###EMAIL### your new password from "###SITENAME###" (###SITEURL###)',
			'Hola ###USERNAME###, te enviamos desde «SITENAME» (###SITEURL###) tu nueva contraseña a ###EMAIL###',
			'The translation appears to be missing the following placeholders: ###SITENAME###'
		);
		$this->assertHasWarningsAndContainsOutput(
			'named_placeholders',
			'Hi ###USERNAME###, we sent to ###EMAIL### your new password from "###SITENAME###" (###SITEURL###)',
			'Hola ###USERNAME###, te enviamos desde «###SITENAME###» (###SITEURL###) tu nueva contraseña a EMAIL#',
			'The translation appears to be missing the following placeholders: ###EMAIL###'
		);
		$this->assertHasWarningsAndContainsOutput(
			'named_placeholders',
			'###NEW_EMAIL###',
			'###new_email###',
			"The translation appears to be missing the following placeholders: ###NEW_EMAIL###\nThe translation contains the following unexpected placeholders: ###new_email###"
		);
		$this->assertHasWarningsAndContainsOutput(
			'named_placeholders',
			'###new_email###',
			'###NEW_EMAIL###',
			"The translation appears to be missing the following placeholders: ###new_email###\nThe translation contains the following unexpected placeholders: ###NEW_EMAIL###"
		);
	}

	public function test_unexpected_start_end_space() {
		$this->assertNoWarnings( 'unexpected_start_end_space', 'Original string', 'Cadea traducida' );
		$this->assertNoWarnings( 'unexpected_start_end_space', ' Original string', ' Cadea traducida' );
		$this->assertNoWarnings( 'unexpected_start_end_space', 'Original string ', 'Cadea traducida ' );
		$this->assertNoWarnings( 'unexpected_start_end_space', ' Original string ', ' Cadea traducida ' );
		$this->assertHasWarningsAndContainsOutput( 'unexpected_start_end_space',
			' Original string',
			'Cadea traducida',
			'The translation appears to be missing 1 space at the beginning.' );
		$this->assertHasWarningsAndContainsOutput( 'unexpected_start_end_space',
			'Original string',
			' Cadea traducida',
			'The translation appears to be adding 1 space at the beginning.' );
		$this->assertHasWarningsAndContainsOutput( 'unexpected_start_end_space',
			'Original string ',
			'Cadea traducida',
			'The translation appears to be missing 1 space at the end.' );
		$this->assertHasWarningsAndContainsOutput( 'unexpected_start_end_space',
			'Original string',
			'Cadea traducida ',
			'The translation appears to be adding 1 space at the end.' );
		$this->assertHasWarningsAndContainsOutput( 'unexpected_start_end_space',
			' Original string',
			'   Cadea traducida',
			'Expected 1 space at the beginning, got 3.' );
		$this->assertHasWarningsAndContainsOutput( 'unexpected_start_end_space',
			'   Original string',
			' Cadea traducida',
			'Expected 3 spaces at the beginning, got 1.' );
		$this->assertHasWarningsAndContainsOutput( 'unexpected_start_end_space',
			'Original string ',
			'Cadea traducida   ',
			'Expected 1 space at the end, got 3.' );
		$this->assertHasWarningsAndContainsOutput( 'unexpected_start_end_space',
			'Original string   ',
			'Cadea traducida ',
			'Expected 3 spaces at the end, got 1.' );
		$this->assertHasWarningsAndContainsOutput( 'unexpected_start_end_space',
			'   Original string   ',
			' Cadea traducida ',
			"Expected 3 spaces at the beginning, got 1.\nExpected 3 spaces at the end, got 1." );
		$this->assertHasWarningsAndContainsOutput( 'unexpected_start_end_space',
			' Original string ',
			'   Cadea traducida   ',
			"Expected 1 space at the beginning, got 3.\nExpected 1 space at the end, got 3." );
	}

	/**
	 * Tests that a translation beginning with a term copied from the original
	 * does not warn, because the case of that term comes from the original.
	 *
	 * Languages that reorder the sentence can begin the translation with a
	 * different term from the original, such as a product name.
	 *
	 * @see https://github.com/GlotPress/GlotPress/issues/1969
	 */
	public function test_missing_uppercase_beginning_ignores_terms_copied_from_the_original() {
		$this->l->slug     = 'bn';
		$this->l->alphabet = 'bengali';

		// The original begins with a deliberately lowercase product name.
		$this->assertNoWarnings(
			'missing_uppercase_beginning',
			'bbPress is part of WordPress.org',
			'WordPress.org মূলত bbPress এরই অংশ',
			$this->l
		);

		$this->l->slug     = 'hi';
		$this->l->alphabet = 'devanagari';

		$this->assertNoWarnings(
			'missing_uppercase_beginning',
			'bbPress is part of WordPress.org',
			'WordPress.org का हिस्सा bbPress है',
			$this->l
		);

		// A name whose casing is internal rather than initial.
		$this->assertNoWarnings(
			'missing_uppercase_beginning',
			'visit bbPress',
			'bbPress पर जाएँ',
			$this->l
		);

		// A version identifier.
		$this->assertNoWarnings(
			'missing_uppercase_beginning',
			'Use v2 now',
			'v2 का उपयोग करें',
			$this->l
		);

		// A code identifier.
		$this->assertNoWarnings(
			'missing_uppercase_beginning',
			'Set foo_bar here',
			'foo_bar सेट करें',
			$this->l
		);
	}

	/**
	 * Tests that a term which merely resembles one in the original still warns.
	 *
	 * @see https://github.com/GlotPress/GlotPress/issues/1969
	 */
	public function test_missing_uppercase_beginning_still_warns_for_marks_inside_ordinary_words() {
		$this->l->slug     = 'hi';
		$this->l->alphabet = 'devanagari';

		/*
		 * A leading term counts as a name only when it carries its own casing: an
		 * uppercase letter, a digit, or one of `.`, `_`, `/` or `\\`. Marks and
		 * punctuation that occur inside ordinary words of other scripts must not
		 * qualify, or the warning is silently lost for those languages.
		 */

		$middle_dot = "col\u{00B7}legi";        // Catalan, ordinary word.
		$decomposed = "e\u{0301}quipe";         // French, accent as a combining mark.
		$hindi_word = "\u{092C}\u{0926}\u{0932}\u{0947}\u{0902}";

		$this->assertHasWarningsAndContainsOutput(
			'missing_uppercase_beginning',
			"Change {$middle_dot} setting",
			"{$middle_dot} {$hindi_word}",
			'The translation appears to be missing the initial uppercase.',
			$this->l
		);

		$this->assertHasWarningsAndContainsOutput(
			'missing_uppercase_beginning',
			"Change {$decomposed} setting",
			"{$decomposed} {$hindi_word}",
			'The translation appears to be missing the initial uppercase.',
			$this->l
		);
	}

	public function test_missing_uppercase_beginning_still_warns_for_terms_not_in_the_original() {
		$this->l->slug     = 'hi';
		$this->l->alphabet = 'devanagari';

		// `word` is not a term in the original, it is only part of `WordPress`.
		$this->assertHasWarningsAndContainsOutput(
			'missing_uppercase_beginning',
			'WordPress plugin',
			'word प्लगइन',
			'The translation appears to be missing the initial uppercase.',
			$this->l
		);

		// `Press` is not a term in the original, it is only part of `bbPress`.
		$this->assertHasWarningsAndContainsOutput(
			'missing_uppercase_beginning',
			'bbPress forum',
			'Press फोरम',
			'The translation appears to be missing the initial lowercase.',
			$this->l
		);

		// The original spells the term with a different case.
		$this->assertHasWarningsAndContainsOutput(
			'missing_uppercase_beginning',
			'Settings page',
			'settings पेज',
			'The translation appears to be missing the initial uppercase.',
			$this->l
		);

		// An ordinary lowercase word is not a name, even when copied from the original.
		$this->assertHasWarningsAndContainsOutput(
			'missing_uppercase_beginning',
			'Change settings',
			'settings बदलें',
			'The translation appears to be missing the initial uppercase.',
			$this->l
		);

		// A hyphenated compound is an ordinary word, not a name.
		$this->assertHasWarningsAndContainsOutput(
			'missing_uppercase_beginning',
			'Check front-end settings',
			'front-end सेटिंग्स जांचें',
			'The translation appears to be missing the initial uppercase.',
			$this->l
		);
	}

	public function test_missing_uppercase_beginning() {
		$this->l->slug = 'ga';
		$this->l->alphabet = 'latin';
		$this->assertNoWarnings( 'missing_uppercase_beginning', 'Original string', 'Cadea traducida', $this->l );
		$this->assertNoWarnings( 'missing_uppercase_beginning', 'original string', 'cadea traducida', $this->l );
		$this->assertNoWarnings( 'missing_uppercase_beginning', 'Good morning', 'おはようございます', $this->l );
		$this->assertNoWarnings( 'missing_uppercase_beginning', 'good morning', 'おはよう', $this->l );
		$this->assertNoWarnings( 'missing_uppercase_beginning', 'Good morning', 'सुबह बख़ैर', $this->l );
		$this->assertNoWarnings( 'missing_uppercase_beginning', 'Good morning', 'Доброе утро', $this->l );
		$this->assertNoWarnings( 'missing_uppercase_beginning', 'good morning', 'доброе утро', $this->l );
		$this->assertNoWarnings( 'missing_uppercase_beginning', 'Good morning', '早上好', $this->l );
		$this->assertNoWarnings( 'missing_uppercase_beginning', 'good morning', '早上好', $this->l );
		$this->assertHasWarningsAndContainsOutput( 'missing_uppercase_beginning',
			'Good morning',
			'bos días',
			'The translation appears to be missing the initial uppercase.',
			$this->l );
		$this->assertHasWarningsAndContainsOutput( 'missing_uppercase_beginning',
			'Good morning',
			'доброе утро',
			'The translation appears to be missing the initial uppercase.',
			$this->l );
		$this->assertHasWarningsAndContainsOutput( 'missing_uppercase_beginning',
			'Good morning',
			'καλημέρα',
			'The translation appears to be missing the initial uppercase.',
			$this->l );
		$this->assertHasWarningsAndContainsOutput( 'missing_uppercase_beginning',
			'Good morning',
			'բարի լույս',
			'The translation appears to be missing the initial uppercase.',
			$this->l );
		$this->assertHasWarningsAndContainsOutput( 'missing_uppercase_beginning',
			'good morning',
			'Bos días',
			'The translation appears to be missing the initial lowercase.',
			$this->l );
		$this->assertHasWarningsAndContainsOutput( 'missing_uppercase_beginning',
			'good morning',
			'Доброе утро',
			'The translation appears to be missing the initial lowercase.',
			$this->l );
		$this->assertHasWarningsAndContainsOutput( 'missing_uppercase_beginning',
			'good morning',
			'Καλημέρα',
			'The translation appears to be missing the initial lowercase.',
			$this->l );
		$this->assertHasWarningsAndContainsOutput( 'missing_uppercase_beginning',
			'good morning',
			'Բարի առավոտ',
			'The translation appears to be missing the initial lowercase.',
			$this->l );
}

	public function test_chained_warnings() {
		$this->tw = new GP_Translation_Warnings();
		$this->w  = new GP_Builtin_Translation_Warnings();
		$this->w->add_all( $this->tw );

		$this->assertContainsOutput(
			'original %1$s',
			'original %2$s',
			array( 'translation %1$s', 'translation %2$s' ),
			null
		);
		$this->assertContainsOutput(
			'original %1$s',
			null,
			array( '<a>translation %1$s' ),
			array(
				array( 'tags' => 'Too many tags in translation. Found: <a>' ),
			)
		);
		$this->assertContainsOutput(
			'original %1$s',
			null,
			array( '<a>translation s' ),
			array(
				array(
					'tags'         => 'Too many tags in translation. Found: <a>',
					'placeholders' => 'Missing %1$s placeholder in translation.',
				),
			)
		);
		$this->assertContainsOutput(
			'original',
			null,
			array( '<a>translation  %1$s' ),
			array(
				array(
					'tags'         => 'Too many tags in translation. Found: <a>',
					'placeholders' => 'Extra %1$s placeholder in translation.',
				),
			)
		);
		$this->assertContainsOutput(
			'original s',
			null,
			array( "\n<a>translation s" ),
			array(
				array(
					'tags'                        => 'Too many tags in translation. Found: <a>',
					'should_not_begin_on_newline' => 'Translation should not begin on newline.',
				),
			)
		);
		$this->assertContainsOutput(
			'original s',
			null,
			array( "<a>translation s\n" ),
			array(
				array(
					'tags'                      => 'Too many tags in translation. Found: <a>',
					'should_not_end_on_newline' => 'Translation should not end on newline.',
				),
			)
		);
		$this->assertContainsOutput(
			"\noriginal s",
			null,
			array( '<a>translation s' ),
			array(
				array(
					'tags'                    => 'Too many tags in translation. Found: <a>',
					'should_begin_on_newline' => 'Original and translation should both begin on newline.',
				),
			)
		);
		$this->assertContainsOutput(
			"original s\n",
			null,
			array( '<a>translation s' ),
			array(
				array(
					'tags'                  => 'Too many tags in translation. Found: <a>',
					'should_end_on_newline' => 'Original and translation should both end on newline.',
				),
			)
		);
		$this->assertContainsOutput(
			'original',
			null,
			array( "<a>translation very very very very long \n" ),
			array(
				array(
					'tags'                      => 'Too many tags in translation. Found: <a>',
					'length'                    => 'Lengths of source and translation differ too much.',
					'should_not_end_on_newline' => 'Translation should not end on newline.',
				),
			)
		);
		$this->assertContainsOutput(
			'<p>original</p>',
			null,
			array( "</a>translation \n" ),
			array(
				array(
					'tags'                      => 'Missing tags from translation. Expected: <p> </p>',
					'should_not_end_on_newline' => 'Translation should not end on newline.',
				),
			)
		);
		$this->assertContainsOutput(
			'<p>original</p>',
			null,
			array( "</p>translation<p> \n" ),
			array(
				array(
					'tags'                      => 'The translation contains incorrect HTML tags: Unexpected end tag : p',
					'should_not_end_on_newline' => 'Translation should not end on newline.',
				),
			)
		);
		$this->assertContainsOutput(
			'<p>original</p>',
			null,
			array( "\n<a>translation</a> \n" ),
			array(
				array(
					'tags'                        => "Expected <p>, got <a>.\nExpected </p>, got </a>.",
					'should_not_end_on_newline'   => 'Translation should not end on newline.',
					'should_not_begin_on_newline' => 'Translation should not begin on newline.',
				),
			)
		);
		$this->assertContainsOutput(
			'<p>https://example.com</p>',
			null,
			array( "\n<a>https://example.org</a> \n" ),
			array(
				array(
					'tags'                        => "Expected <p>, got <a>.\nExpected </p>, got </a>.",
					'should_not_end_on_newline'   => 'Translation should not end on newline.',
					'should_not_begin_on_newline' => 'Translation should not begin on newline.',
					'mismatching_urls'            => "The translation appears to be missing the following URLs: https://example.com\nThe translation contains the following unexpected URLs: https://example.org",
				),
			)
		);
		$this->assertContainsOutput(
			'<a href="https://example.com">https://example.com</a>',
			null,
			array( "\n<a href=\"https://example.org\">https://example.org</a> \n" ),
			array(
				array(
					'tags'                        => "The translation appears to be missing the following URLs: https://example.com\nThe translation contains the following unexpected URLs: https://example.org",
					'should_not_end_on_newline'   => 'Translation should not end on newline.',
					'should_not_begin_on_newline' => 'Translation should not begin on newline.',
					'mismatching_urls'            => "The translation appears to be missing the following URLs: https://example.com\nThe translation contains the following unexpected URLs: https://example.org",
				),
			)
		);
		$this->assertContainsOutput(
			'<a href="%s">https://example.com</a>',
			null,
			array( "\n<a href=\"javascript%s\">https://example.org</a> \n" ),
			array(
				array(
					'tags'                        => 'The translation contains the following unexpected links: javascript%s',
					'should_not_end_on_newline'   => 'Translation should not end on newline.',
					'should_not_begin_on_newline' => 'Translation should not begin on newline.',
					'mismatching_urls'            => "The translation appears to be missing the following URLs: https://example.com\nThe translation contains the following unexpected URLs: https://example.org",
				),
			)
		);
		$this->assertContainsOutput(
			'<p><a href="%s">100 percent</a></p>',
			null,
			array( "\n<a href=\"%s\">100%%</a>\n" ),
			array(
				array(
					'tags'                        => 'Missing tags from translation. Expected: <p> </p>',
					'should_not_end_on_newline'   => 'Translation should not end on newline.',
					'should_not_begin_on_newline' => 'Translation should not begin on newline.',
					'placeholders'                => 'Extra %% placeholder in translation.',
				),
			)
		);
		$this->assertContainsOutput(
			' <p><a href="%s">100 percent</a></p>',
			null,
			array( "<a href=\"%s\">100%%</a> " ),
			array(
				array(
					'tags'                        => 'Missing tags from translation. Expected: <p> </p>',
					'placeholders'                => 'Extra %% placeholder in translation.',
					'unexpected_start_end_space'  => "The translation appears to be missing 1 space at the beginning.\nThe translation appears to be adding 1 space at the end."
				),
			)
		);
		$this->assertContainsOutput(
			'    <p><a href="%s">100 percent</a></p> ',
			null,
			array( " <a href=\"%s\">100%%</a>     " ),
			array(
				array(
					'tags'                        => 'Missing tags from translation. Expected: <p> </p>',
					'placeholders'                => 'Extra %% placeholder in translation.',
					'unexpected_start_end_space'  => "Expected 4 spaces at the beginning, got 1.\nExpected 1 space at the end, got 5."
				),
			)
		);
	}
}
