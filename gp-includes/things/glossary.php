<?php
/**
 * Things: GP_Glossary class
 *
 * @package GlotPress
 * @subpackage Things
 * @since 1.0.0
 */

/**
 * Core class used to implement the glossaries.
 *
 * @since 1.0.0
 */
class GP_Glossary extends GP_Thing {

	/**
	 * Name of the database table.
	 *
	 * @var string $table_basename
	 */
	public $table_basename = 'gp_glossaries';

	/**
	 * Object type of the meta of the glossary, deleted along with it.
	 *
	 * @since 4.2.0
	 *
	 * @var string $meta_object_type
	 */
	public $meta_object_type = 'glossary';

	/**
	 * List of field names for a glossary.
	 *
	 * @var array $field_names
	 */
	public $field_names = array( 'id', 'translation_set_id', 'description' );

	/**
	 * List of field names which have an integer value.
	 *
	 * @var array $int_fields
	 */
	public $int_fields = array( 'id', 'translation_set_id' );

	/**
	 * List of field names which cannot be updated.
	 *
	 * @var array $non_updatable_attributes
	 */
	public $non_updatable_attributes = array( 'id' );

	/**
	 * ID of the glossary.
	 *
	 * @var int $id
	 */
	public $id;

	/**
	 * ID of the translation set.
	 *
	 * @var int $translation_set_id
	 */
	public $translation_set_id;

	/**
	 * Description of the glossary.
	 *
	 * @var string $description
	 */
	public $description;

	/**
	 * Caches the array of Glossary_Entry objects.
	 *
	 * @since 2.3.0
	 * @var GP_Glossary_Entry[] $entries
	 */
	private $entries = array();

	/**
	 * Sets restriction rules for fields.
	 *
	 * @since 1.0.0
	 *
	 * @param GP_Validation_Rules $rules The validation rules instance.
	 */
	public function restrict_fields( $rules ) {
		$rules->translation_set_id_should_not_be( 'empty' );
	}

	/**
	 * Normalizes an array with key-value pairs representing a glossary.
	 *
	 * @since 4.1.0
	 *
	 * @param array $args Arguments for a glossary.
	 * @return array Normalized arguments for a glossary.
	 */
	public function normalize_fields( $args ) {
		// The description column is nullable; keep it a string for its consumers.
		if ( array_key_exists( 'description', $args ) ) {
			$args['description'] = (string) $args['description'];
		}

		return parent::normalize_fields( $args );
	}

	/**
	 * Get the path to the glossary.
	 *
	 * @return string
	 */
	public function path() {
		$translation_set = GP::$translation_set->get( $this->translation_set_id );
		$project         = GP::$project->get( $translation_set->project_id );

		return gp_url_join( gp_url_project_locale( $project->path, $translation_set->locale, $translation_set->slug ), 'glossary' );
	}

	/**
	 * Get the glossary by set/project.
	 * If there's no glossary for this specific project, get the nearest parent glossary
	 *
	 * @since 4.2.0 Added the `gp_glossary_by_set_or_parent_project` filter.
	 *
	 * @param GP_Translation_Set $translation_set The translation set.
	 * @param GP_Project         $project         The project.
	 *
	 * @return GP_Glossary|bool
	 */
	public function by_set_or_parent_project( $translation_set, $project ) {
		$glossary = $this->by_set_id( $translation_set->id );

		$ancestor = $project;
		while ( ! $glossary && $ancestor->parent_project_id ) {
			$ancestor = GP::$project->get( $ancestor->parent_project_id );
			if ( ! $ancestor ) {
				break;
			}

			$ancestor_set = GP::$translation_set->by_project_id_slug_and_locale( $ancestor->id, $translation_set->slug, $translation_set->locale );

			if ( $ancestor_set ) {
				$glossary = $this->by_set_id( $ancestor_set->id );
			}
		}

		/**
		 * Filters the glossary of a project.
		 *
		 * Allows a project to use the glossary of another project that isn't one of its parents, like a sibling.
		 *
		 * @since 4.2.0
		 *
		 * @param GP_Glossary|false  $glossary        The glossary of the project or of its nearest parent project with
		 *                                            one, false if there is none.
		 * @param GP_Translation_Set $translation_set The translation set.
		 * @param GP_Project         $project         The project.
		 */
		return apply_filters( 'gp_glossary_by_set_or_parent_project', $glossary, $translation_set, $project );
	}

	/**
	 * Retrieves the locale glossary for a locale and translation set slug.
	 *
	 * @since 4.2.0
	 *
	 * @param string $locale_slug Slug of the locale.
	 * @param string $set_slug    Slug of the translation set.
	 * @return GP_Glossary|false The locale glossary, false if there is none.
	 */
	public function by_locale_and_set_slug( $locale_slug, $set_slug ) {
		$locale_glossary_translation_set = GP::$translation_set->by_project_id_slug_and_locale( 0, $set_slug, $locale_slug );

		if ( ! $locale_glossary_translation_set ) {
			return false;
		}

		return $this->by_set_id( $locale_glossary_translation_set->id );
	}

	/**
	 * Retrieves the glossaries used to translate a translation set, in order of precedence.
	 *
	 * These are the glossary of the project, or of its nearest parent project with one, and the locale glossary.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Translation_Set $translation_set The translation set.
	 * @param GP_Project         $project         The project.
	 * @return GP_Glossary[] The glossaries, empty if there are none.
	 */
	public function all_for_translation_set( $translation_set, $project ) {
		$glossaries = array(
			$this->by_set_or_parent_project( $translation_set, $project ),
			$this->by_locale_and_set_slug( $translation_set->locale, $translation_set->slug ),
		);

		/**
		 * Filters the glossaries used to translate a translation set.
		 *
		 * Allows adding other glossaries, like the one of a plugin that the project depends on. They only apply to
		 * the translation editor and to extended API requests, and aren't shown as the glossary of the project.
		 *
		 * @since 4.2.0
		 *
		 * @param GP_Glossary[]      $glossaries      The glossaries, in order of precedence. An entry of an earlier
		 *                                            glossary replaces those with the same term and part of speech in
		 *                                            the later ones.
		 * @param GP_Translation_Set $translation_set The translation set.
		 * @param GP_Project         $project         The project.
		 */
		$glossaries = apply_filters( 'gp_glossaries_for_translation_set', array_values( array_filter( $glossaries ) ), $translation_set, $project );

		// Keyed by ID, as the locale glossary is also the project glossary of the virtual locale glossary project.
		return array_values( array_column( $glossaries, null, 'id' ) );
	}

	/**
	 * Get the glossary by set id.
	 *
	 * @param int $set_id The translation set ID.
	 * @return GP_Glossary|bool
	 */
	public function by_set_id( $set_id ) {
		return $this->one(
			"
		    SELECT * FROM $this->table
		    WHERE translation_set_id = %d LIMIT 1",
			$set_id
		);
	}

	/**
	 * Merges entries of a glossary with another one.
	 *
	 * @since 2.3.0
	 *
	 * @param GP_Glossary $merge The Glossary to merge into the current one.
	 * @return array Array of Glossary_Entry.
	 */
	public function merge_with_glossary( GP_Glossary $merge ) {
		$entries       = $this->get_entries();
		$merge_entries = $merge->get_entries();
		$this->entries = self::merge_entries( $entries ? $entries : array(), $merge_entries ? $merge_entries : array() );

		return $this->entries;
	}

	/**
	 * Merges two lists of glossary entries.
	 *
	 * An entry of the first list takes precedence over an entry of the second
	 * list with the same term and part of speech.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Glossary_Entry[] $entries       The entries that take precedence.
	 * @param GP_Glossary_Entry[] $merge_entries The entries to merge into the first list.
	 * @return GP_Glossary_Entry[] The merged entries.
	 */
	public static function merge_entries( array $entries, array $merge_entries ) {
		$keys = array();
		foreach ( $entries as $entry ) {
			$keys[ $entry->key() ] = true;
		}

		foreach ( $merge_entries as $entry ) {
			if ( ! isset( $keys[ $entry->key() ] ) ) {
				$entries[] = $entry;
			}
		}

		return $entries;
	}

	/**
	 * Retrieves entries and cache them.
	 *
	 * @since 2.3.0
	 *
	 * @return array Array of Glossary_Entry.
	 */
	public function get_entries() {
		if ( ! $this->id ) {
			return false;
		}

		if ( ! empty( $this->entries ) ) {
			return $this->entries;
		}

		$this->entries = GP::$glossary_entry->by_glossary_id( $this->id );

		return $this->entries;
	}


	/**
	 * Copies glossary items from a glossary to the current one
	 * This function does not merge then, just copies unconditionally. If a translation already exists, it will be duplicated.
	 *
	 * @param int $source_glossary_id The source glossary ID.
	 *
	 * @return mixed
	 */
	public function copy_glossary_items_from( $source_glossary_id ) {
		global $wpdb;

		$current_date = $this->now_in_mysql_format();

		return $this->query(
			"INSERT INTO $wpdb->gp_glossary_entries (
				glossary_id, term, part_of_speech, comment, translation,       date_modified, last_edited_by
			)
			SELECT
				%s AS glossary_id, term, part_of_speech, comment, translation, %s AS date_modified, last_edited_by
			FROM $wpdb->gp_glossary_entries WHERE glossary_id = %s",
			$this->id,
			$current_date,
			$source_glossary_id
		);
	}

	/**
	 * Deletes a glossary and all of it's entries.
	 *
	 * @since 2.0.0
	 *
	 * @return bool
	 */
	public function delete() {
		GP::$glossary_entry->delete_many( array( 'glossary_id' => $this->id ) );

		return parent::delete();
	}

	/**
	 * Get the virtual Locale Glossary project
	 *
	 * @since 2.3.0
	 *
	 * @return GP_Project The project
	 */
	public function get_locale_glossary_project() {
		/**
		 * Filters the prefix for the locale glossary path.
		 *
		 * @since 2.3.1
		 *
		 * @param string $locale_glossary_path_prefix Prefix for the locale glossary path.
		 */
		$locale_glossary_path_prefix = apply_filters( 'gp_locale_glossary_path_prefix', '/languages' );

		// A leading double-slash prevents gp_url_project() from prepending /projects/ to the URL.
		$locale_glossary_path_prefix = '//' . ltrim( $locale_glossary_path_prefix, '/' );

		return new GP::$project(
			array(
				'id'   => 0,
				'name' => __( 'Locale Glossary', 'glotpress' ),
				'slug' => 0,
				'path' => $locale_glossary_path_prefix,
			)
		);
	}
}

GP::$glossary = new GP_Glossary();
