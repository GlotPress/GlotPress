<?php
/**
 * GlotPress Format PO/MO
 *
 * @package GlotPress
 */

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound

/**
 * Format class used to support PO files.
 */
class GP_Format_PO extends GP_Format {

	/**
	 * Name of file format, used in file format dropdowns.
	 *
	 * @var string
	 */
	public $name = 'Portable Object Message Catalog (.po/.pot)';

	/**
	 * File extension of the file format, used to autodetect formats and when creating the output file names.
	 *
	 * @var string
	 */
	public $extension = 'po';

	/**
	 * Alternative file extensions of the file format, used to autodetect formats.
	 *
	 * @var string[]
	 */
	public $alt_extensions = array( 'pot' );

	/**
	 * Class name of the PO handling class.
	 *
	 * @var string
	 */
	public $class = 'PO';

	/**
	 * Generates a string the contains the $entries to export in the PO file format.
	 *
	 * @param GP_Project          $project         The project the strings are being exported for, not used
	 *                                             in this format but part of the scaffold of the parent object.
	 * @param GP_Locale           $locale          The locale object the strings are being exported for. not used
	 *                                             in this format but part of the scaffold of the parent object.
	 * @param GP_Translation_Set  $translation_set The locale object the strings are being
	 *                                             exported for. not used in this format but part
	 *                                             of the scaffold of the parent object.
	 * @param Translation_Entry[] $entries         The entries to export.
	 * @return string The exported strings string.
	 */
	public function print_exported_file( $project, $locale, $translation_set, $entries ) {
		$po = new $this->class();

		// See https://www.gnu.org/software/gettext/manual/html_node/Header-Entry.html for header details.
		// TODO: add more meta data in the project: language team, report URL.
		$this->set_header( $po, 'PO-Revision-Date', GP::$translation->last_modified( $translation_set ) . '+0000' );
		$this->set_header( $po, 'MIME-Version', '1.0' );
		$this->set_header( $po, 'Content-Type', 'text/plain; charset=UTF-8' );
		$this->set_header( $po, 'Content-Transfer-Encoding', '8bit' );
		$this->set_header( $po, 'Plural-Forms', "nplurals=$locale->nplurals; plural=$locale->plural_expression;" );
		$this->set_header( $po, 'X-Generator', 'GlotPress/' . GP_VERSION );

		$language_code = $this->get_language_code( $locale );
		if ( false !== $language_code ) {
			$this->set_header( $po, 'Language', $language_code );
		}

		// Force export only current translations.
		$filters           = array();
		$filters['status'] = 'current';

		foreach ( $entries as $entry ) {
			// Convert NULL to empty string to prevent PHP 8 passing NULL errors.
			$entry->translations = array_map(
				function ( $translation ) {
					return $translation ? $translation : '';
				},
				$entry->translations
			);
			$po->add_entry( $entry );
		}

		$current        = $project;
		$project_tree   = array();
		$project_tree[] = $current->name;

		while ( $current->parent_project_id > 0 ) {
			$current        = GP::$project->get( $current->parent_project_id );
			$project_tree[] = $current->name;
		}

		$project_tree = array_reverse( $project_tree );

		$project_id_version = implode( ' - ', $project_tree );

		/**
		 * Filter the project name and version header before export.
		 *
		 * @since 2.1.0
		 *
		 * @param string $project_id_version The default project name/version to use in the header and
		 *                                   comments ( "Parent - Child - GrandChild - etc." by default).
		 * @param array  $project_tree       An array of the parent/child project tree, ordered from Parent
		 *                                   to child to grandchild to etc...
		 */
		$project_id_version = apply_filters( 'gp_pomo_export_project_id_version', $project_id_version, $project_tree );

		$this->set_header( $po, 'Project-Id-Version', $project_id_version );

		$this->add_comments_before_headers( $po, "Translation of {$project_id_version} in {$locale->english_name}\n" );
		$this->add_comments_before_headers( $po, "This file is distributed under the same license as the {$project_id_version} package.\n" );

		return $po->export();
	}

	/**
	 * Reads a set of translations from a PO file.
	 *
	 * Reads the file one entry at a time, like PO::import_from_file(), so that when an entry can't be
	 * parsed it can record the line the parser stopped at.
	 *
	 * @since 2.0.0
	 * @since 4.2.0 Records where the parser stopped when the file can't be read.
	 *
	 * @param string     $file_name The filename of the uploaded PO file.
	 * @param GP_Project $project   The project object to read the translations in to.
	 *
	 * @return Translations|bool
	 */
	public function read_translations_from_file( $file_name, $project = null ) {
		$this->read_error = null;

		$file = fopen( $file_name, 'r' );
		if ( ! $file ) {
			return false;
		}

		$po           = new $this->class();
		$line         = 0;
		$strings_read = 0;

		while ( true ) {
			$result = $po->read_entry( $file, $line );
			if ( ! $result ) {
				break;
			}

			$line = $result['lineno'];

			if ( '' === $result['entry']->singular ) {
				$po->set_headers( $po->make_headers( $result['entry']->translations[0] ) );
			} else {
				$po->add_entry( $result['entry'] );
				++$strings_read;
			}
		}

		$po->read_line( $file, 'clear' );

		if ( false === $result ) {
			$this->read_error = array(
				'line'    => $this->get_line_number( $file_name, (int) ftell( $file ) ),
				'strings' => $strings_read,
			);
		}

		fclose( $file );

		if ( false === $result || ( ! $po->headers && ! $po->entries ) ) {
			return false;
		}

		return $po;
	}

	/**
	 * Returns the number of the line that ends at a byte offset in a file.
	 *
	 * @since 4.2.0
	 *
	 * @param string $file_name The file name.
	 * @param int    $offset    The byte offset.
	 * @return int The line number.
	 */
	private function get_line_number( $file_name, $offset ) {
		if ( $offset < 1 ) {
			return 1;
		}

		$contents = (string) file_get_contents( $file_name, false, null, 0, $offset );
		$line     = preg_match_all( '/\r\n|\r|\n/', $contents );

		if ( ! in_array( substr( $contents, -1 ), array( "\r", "\n" ), true ) ) {
			++$line;
		}

		return $line;
	}

	/**
	 * Reads a set of original strings from a PO file.
	 *
	 * @param string $file_name The name of the uploaded strings file.
	 * @return Translations|bool The extracted originals on success, false on failure.
	 */
	public function read_originals_from_file( $file_name ) {
		return $this->read_translations_from_file( $file_name );
	}

	/**
	 * Add a header to the selected format, overrideable by child classes.
	 *
	 * @since 2.1.0
	 *
	 * @param GP_Format $format The format object to set the header for.
	 * @param string    $header The header name to set.
	 * @param string    $text   The text to set the header to.
	 */
	protected function set_header( $format, $header, $text ) {
		$format->set_header( $header, $text );
	}

	/**
	 * Add a comment before the headers for the selected format, overrideable by child classes.
	 *
	 * @since 2.1.0
	 *
	 * @param GP_Format $format The format object to set the header for.
	 * @param string    $text   The text to add to the comment.
	 */
	protected function add_comments_before_headers( $format, $text ) {
		$format->comments_before_headers .= $text;
	}
}

/**
 * Format class used to support MO files.
 */
class GP_Format_MO extends GP_Format_PO {
	/**
	 * Name of file format, used in file format dropdowns.
	 *
	 * @var string
	 */
	public $name = 'Machine Object Message Catalog (.mo)';

	/**
	 * File extension of the file format, used to autodetect formats and when creating the output file names.
	 *
	 * @var string
	 */
	public $extension = 'mo';

	/**
	 * Alternative file extensions of the file format, used to autodetect formats.
	 *
	 * @var string[]
	 */
	public $alt_extensions = array();

	/**
	 * Class name of the MO handling class.
	 *
	 * @var string
	 */
	public $class = 'MO';

	/**
	 * Reads a set of translations from an MO file.
	 *
	 * @since 4.2.0
	 *
	 * @param string     $file_name The filename of the uploaded MO file.
	 * @param GP_Project $project   The project object to read the translations in to.
	 *
	 * @return Translations|bool
	 */
	public function read_translations_from_file( $file_name, $project = null ) {
		$this->read_error = null;

		$mo     = new $this->class();
		$result = $mo->import_from_file( $file_name );

		return $result ? $mo : $result;
	}

	/**
	 * Override the comments function as PO files do not use it.
	 *
	 * @since 2.1.0
	 *
	 * @param GP_Format $format The format object to set the header for.
	 * @param string    $text   The text to add to the comment.
	 */
	protected function add_comments_before_headers( $format, $text ) {
		return;
	}
}

GP::$formats['po'] = new GP_Format_PO();
GP::$formats['mo'] = new GP_Format_MO();
