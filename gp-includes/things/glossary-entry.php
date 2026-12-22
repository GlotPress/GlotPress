<?php
/**
 * Things: GP_Glossary_Entry class
 *
 * @package GlotPress
 * @subpackage Things
 * @since 1.0.0
 */

/**
 * Core class used to implement the glossary entries.
 *
 * @since 1.0.0
 */
class GP_Glossary_Entry extends GP_Thing {

	/**
	 * Name of the database table.
	 *
	 * @var string $table_basename
	 */
	public $table_basename = 'gp_glossary_entries';

	/**
	 * Object type of the meta of the glossary entry, deleted along with it.
	 *
	 * @since 4.2.0
	 *
	 * @var string $meta_object_type
	 */
	public $meta_object_type = 'glossary_entry';

	/**
	 * List of field names for a glossary entry.
	 *
	 * @var array $field_names
	 */
	public $field_names = array( 'id', 'glossary_id', 'term', 'part_of_speech', 'comment', 'translation', 'date_modified', 'last_edited_by' );

	/**
	 * List of field names which have an integer value.
	 *
	 * @var array $int_fields
	 */
	public $int_fields = array( 'id', 'glossary_id', 'last_edited_by' );

	/**
	 * List of field names which cannot be updated.
	 *
	 * @var array $non_updatable_attributes
	 */
	public $non_updatable_attributes = array( 'id' );

	/**
	 * Parts of speech captions.
	 *
	 * @var array $parts_of_speech
	 */
	public $parts_of_speech = array();

	/**
	 * ID of the glossary entry.
	 *
	 * @var int $id
	 */
	public $id;

	/**
	 * ID of the glossary.
	 *
	 * @var int $glossary_id
	 */
	public $glossary_id;

	/**
	 * The term.
	 *
	 * @var string $term
	 */
	public $term;

	/**
	 * The part of speech.
	 *
	 * @var string $part_of_speech
	 */
	public $part_of_speech;

	/**
	 * The comment.
	 *
	 * @var string $comment
	 */
	public $comment;

	/**
	 * The translation.
	 *
	 * @var string $translation
	 */
	public $translation;

	/**
	 * The date modified.
	 *
	 * @var string $date_modified
	 */
	public $date_modified;

	/**
	 * ID of the last editor.
	 *
	 * @var int $last_edited_by
	 */
	public $last_edited_by;

	/**
	 * Username of the last editor.
	 *
	 * @var string $user_login
	 */
	public $user_login;

	/**
	 * Display name of the last editor.
	 *
	 * @var string $user_display_name
	 */
	public $user_display_name;

	/**
	 * Constructor.
	 *
	 * @param array $fields Optional. Associative array of field values.
	 */
	public function __construct( $fields = array() ) {
		$this->setup_pos();

		parent::__construct( $fields );
	}

	/**
	 * A determinate key for hash lookups.
	 *
	 * @since 2.3.0
	 *
	 * @return string The key
	 */
	public function key() {
		return $this->term . '_' . $this->part_of_speech;
	}

	/**
	 * Sets up the part of speech captions.
	 */
	private function setup_pos() {
		if ( ! empty( $this->parts_of_speech ) ) {
			return;
		}

		$this->parts_of_speech = array(
			'noun'         => 'noun',
			'verb'         => 'verb',
			'adjective'    => 'adjective',
			'adverb'       => 'adverb',
			'interjection' => 'interjection',
			'conjunction'  => 'conjunction',
			'preposition'  => 'preposition',
			'pronoun'      => 'pronoun',
			'expression'   => 'expression',
			'abbreviation' => 'abbreviation',
		);

		add_action( 'init', array( $this, 'translate_parts_of_speech' ) );
	}

	/**
	 * Translates the parts of speech.
	 */
	public function translate_parts_of_speech() {
		$this->parts_of_speech = array(
			'noun'         => _x( 'noun', 'part-of-speech', 'glotpress' ),
			'verb'         => _x( 'verb', 'part-of-speech', 'glotpress' ),
			'adjective'    => _x( 'adjective', 'part-of-speech', 'glotpress' ),
			'adverb'       => _x( 'adverb', 'part-of-speech', 'glotpress' ),
			'interjection' => _x( 'interjection', 'part-of-speech', 'glotpress' ),
			'conjunction'  => _x( 'conjunction', 'part-of-speech', 'glotpress' ),
			'preposition'  => _x( 'preposition', 'part-of-speech', 'glotpress' ),
			'pronoun'      => _x( 'pronoun', 'part-of-speech', 'glotpress' ),
			'expression'   => _x( 'expression', 'part-of-speech', 'glotpress' ),
			'abbreviation' => _x( 'abbreviation', 'part-of-speech', 'glotpress' ),
		);
	}

	/**
	 * Normalizes an array with key-value pairs representing
	 * a GP_Glossary_Entry object.
	 *
	 * The term is trimmed because the glossary matcher would otherwise
	 * require the surrounding whitespace literally.
	 *
	 * @since 4.2.0
	 *
	 * @param array $args Arguments for a GP_Glossary_Entry object.
	 * @return array Normalized arguments for a GP_Glossary_Entry object.
	 */
	public function normalize_fields( $args ) {
		if ( isset( $args['term'] ) && is_string( $args['term'] ) ) {
			$args['term'] = trim( $args['term'] );
		}

		return parent::normalize_fields( $args );
	}

	/**
	 * Characters that make spreadsheet software interpret a cell as a formula.
	 *
	 * @since 4.2.0
	 * @var string[]
	 */
	const FORMULA_TRIGGERS = array( '=', '+', '-', '@' );

	/**
	 * Prevents a cell value from being interpreted as a formula by spreadsheet
	 * software.
	 *
	 * A value that begins with a formula trigger character is prefixed with a
	 * tab. fputcsv() then wraps the field in double quotes, keeping the tab
	 * inside the quoted field so the value is rendered as literal text. A tab is
	 * used rather than a leading single quote because Microsoft Excel does not
	 * preserve the latter across a save and reopen of the file.
	 *
	 * @since 4.2.0
	 *
	 * @see GP_Glossary_Entry::unescape_csv_value() Reverses this on import.
	 *
	 * @param string $value Cell value.
	 * @return string Value safe to write to a CSV cell.
	 */
	public function escape_csv_value( $value ) {
		if ( is_string( $value ) && '' !== $value && in_array( $value[0], self::FORMULA_TRIGGERS, true ) ) {
			return "\t" . $value;
		}

		return $value;
	}

	/**
	 * Reverses escape_csv_value() when a CSV file is read back in.
	 *
	 * Removes the leading tab that the export adds in front of a value that
	 * starts with a formula trigger character, so a value survives an export and
	 * a re-import unchanged. Only a tab that precedes such a character is
	 * removed; the export never prefixes any other value.
	 *
	 * @since 4.2.0
	 *
	 * @see GP_Glossary_Entry::escape_csv_value()
	 *
	 * @param string $value Cell value read from the CSV file.
	 * @return string Value with an export-added tab prefix removed.
	 */
	public function unescape_csv_value( $value ) {
		if ( is_string( $value ) && isset( $value[1] ) && "\t" === $value[0] && in_array( $value[1], self::FORMULA_TRIGGERS, true ) ) {
			return substr( $value, 1 );
		}

		return $value;
	}

	/**
	 * Reads glossary entries from a CSV file and adds them to a glossary.
	 *
	 * The file has a header row and one entry per row: term, translation, part
	 * of speech, comment. A value the export prefixed with a tab to neutralize
	 * a formula trigger character is read back without the tab.
	 *
	 * This is the one importer both the legacy glossary import screen and the
	 * REST import endpoints run, so a CSV file behaves identically wherever it
	 * enters GlotPress. Callers decide how to report the outcome.
	 *
	 * @since 4.2.0
	 *
	 * @param string $file        The path of the CSV file.
	 * @param int    $glossary_id The ID of the glossary to add entries to.
	 * @param string $locale_slug The slug of the locale the file is for.
	 * @param int    $user_id     The user to record as the last editor of new entries.
	 * @return array|null|false {
	 *     The result of the import, null if the file can't be read, false if the header row
	 *     names another locale.
	 *
	 *     @type int   $added    The number of entries added.
	 *     @type array $invalid  The invalid rows, each `array( 'term' => string, 'row' => int )`.
	 *                           A row whose term is blank has an empty term.
	 *     @type int   $existing The number of rows skipped because identical entries exist.
	 *     @type array $failed   The valid rows which could not be saved, shaped like `$invalid`.
	 * }
	 */
	public function import_entries_from_csv( $file, $glossary_id, $locale_slug, $user_id ) {
		// Direct file operations on a request-scoped temp file; WP_Filesystem is not loaded
		// for REST requests.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$f = fopen( $file, 'r' );

		if ( ! $f ) {
			return null;
		}

		$data = fgetcsv( $f, 0, ',', '"', '' );

		if ( ! is_array( $data ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			fclose( $f );
			return null;
		}

		// We're only parsing one locale per file right now.
		if ( (string) ( $data[1] ?? '' ) !== (string) $locale_slug ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			fclose( $f );
			return false;
		}

		$added    = 0;
		$invalid  = array();
		$existing = 0;
		$failed   = array();
		$row      = 1;

		// phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- The legacy importer reads row by row.
		while ( ( $data = fgetcsv( $f, 0, ',', '"', '' ) ) !== false ) {
			++$row;

			// A blank line is read as a single null field.
			if ( array( null ) === $data ) {
				continue;
			}

			// We're only parsing one locale per file right now.
			if ( count( $data ) > 4 ) {
				$data = array_splice( $data, 2, -2 );
			}

			$entry_data = array(
				'glossary_id'    => $glossary_id,
				'term'           => $this->unescape_csv_value( $data[0] ?? '' ),
				'translation'    => $this->unescape_csv_value( $data[1] ?? '' ),
				'part_of_speech' => $this->unescape_csv_value( $data[2] ?? '' ),
				'comment'        => $this->unescape_csv_value( $data[3] ?? '' ),
				'last_edited_by' => $user_id,
			);

			$new_glossary_entry = new GP_Glossary_Entry( $entry_data );

			if ( ! $new_glossary_entry->validate() ) {
				$invalid[] = array(
					'term' => trim( (string) $entry_data['term'] ),
					'row'  => $row,
				);
				continue;
			}

			// Same identity as an entry added in the editor. Entries without a translation store NULL.
			$entry_exists = $new_glossary_entry->find_duplicate();

			if ( $entry_exists ) {
				++$existing;
				continue;
			}

			$created_glossary_entry = GP::$glossary_entry->create_and_select( $new_glossary_entry );

			if ( $created_glossary_entry ) {
				++$added;
			} else {
				$failed[] = array(
					'term' => trim( (string) $entry_data['term'] ),
					'row'  => $row,
				);
			}
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $f );

		return compact( 'added', 'invalid', 'existing', 'failed' );
	}

	/**
	 * Sets restriction rules for fields.
	 *
	 * @since 1.0.0
	 *
	 * @param GP_Validation_Rules $rules The validation rules instance.
	 */
	public function restrict_fields( $rules ) {
		$rules->term_should_not_be( 'empty' );
		$rules->term_should_be( 'consisting_only_of_ASCII_characters' );
		$rules->part_of_speech_should_not_be( 'empty' );
		$rules->part_of_speech_should_be( 'one_of', array_keys( $this->parts_of_speech ) );
		$rules->glossary_id_should_be( 'positive_int' );
		$rules->last_edited_by_should_be( 'positive_int' );
	}

	/**
	 * Gets the error message for a failed validation rule.
	 *
	 * @since 4.2.0
	 *
	 * @param array $rule The validation rule that failed.
	 * @return string|null The error message, or null to use the generic one.
	 */
	public function validation_error_message( $rule ) {
		if ( 'part_of_speech' === $rule['field'] && in_array( $rule['rule'], array( 'empty', 'one_of' ), true ) ) {
			return __( 'Select a part of speech.', 'glotpress' );
		}

		if ( 'term' === $rule['field'] ) {
			if ( 'empty' === $rule['rule'] ) {
				return __( 'The original term must not be empty.', 'glotpress' );
			}

			if ( 'consisting_only_of_ASCII_characters' === $rule['rule'] ) {
				return __( 'The original term may only contain letters without accents, numbers, spaces and common punctuation.', 'glotpress' );
			}
		}

		return null;
	}

	/**
	 * Finds an identical entry, excluding this entry when updating it.
	 *
	 * @since 4.2.0
	 * @return GP_Glossary_Entry|false The matching entry, or false.
	 */
	public function find_duplicate() {
		$entries = GP::$glossary_entry->find_many(
			array(
				'glossary_id'    => $this->glossary_id,
				'term'           => $this->term,
				'translation'    => '' === (string) $this->translation ? array( '', null ) : $this->translation,
				'part_of_speech' => $this->part_of_speech,
			)
		);

		foreach ( $entries as $entry ) {
			if ( (int) $entry->id !== (int) $this->id ) {
				return $entry;
			}
		}

		return false;
	}

	/**
	 * Retrieves all entries for a glossary.
	 *
	 * @param int $glossary_id The glossary ID.
	 * @return array The glossary entries.
	 */
	public function by_glossary_id( $glossary_id ) {
		return $this->many( "SELECT * FROM $this->table WHERE glossary_id= %d ORDER by term ASC", $glossary_id );
	}

	/**
	 * Retrieves the entries of a glossary matching a term.
	 *
	 * The whole term must match, but the comparison is case-insensitive and
	 * follows the column collation, which with WordPress' default collations
	 * also ignores accents. A term can have several entries, for example one
	 * per part of speech.
	 *
	 * @since 4.2.0
	 *
	 * @param int    $glossary_id The ID of the glossary.
	 * @param string $term        The term to look up.
	 * @return GP_Glossary_Entry[] The matching entries.
	 */
	public function by_glossary_id_and_term( $glossary_id, $term ) {
		return $this->many( "SELECT * FROM $this->table WHERE glossary_id = %d AND LOWER(term) = LOWER(%s) ORDER BY term ASC, part_of_speech ASC", $glossary_id, $term );
	}

	/**
	 * Retrieves the last modified date of a entry in a glossary.
	 *
	 * @since 1.0.0
	 *
	 * @param GP_Glossary $glossary The glossary to retrieve the last modified date.
	 * @return string The last modified date on success, empty string on failure.
	 */
	public function last_modified( $glossary ) {
		return (string) $this->value( "SELECT date_modified FROM {$this->table} WHERE glossary_id = %d ORDER BY date_modified DESC LIMIT 1", $glossary->id );
	}
}

GP::$glossary_entry = new GP_Glossary_Entry();
