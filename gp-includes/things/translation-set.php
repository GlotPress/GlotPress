<?php
/**
 * Things: GP_Translation_Set class
 *
 * @package GlotPress
 * @subpackage Things
 * @since 1.0.0
 */

/**
 * Core class used to implement the translation sets.
 *
 * @since 1.0.0
 */
class GP_Translation_Set extends GP_Thing {

	/**
	 * Name of the database table.
	 *
	 * @var string $table_basename
	 */
	public $table_basename = 'gp_translation_sets';

	/**
	 * Object type of the meta of the translation set, deleted along with it.
	 *
	 * @since 4.2.0
	 *
	 * @var string $meta_object_type
	 */
	public $meta_object_type = 'translation_set';

	/**
	 * List of field names for a translation set.
	 *
	 * @var array $field_names
	 */
	public $field_names = array( 'id', 'name', 'slug', 'project_id', 'locale' );

	/**
	 * List of non-database field names.
	 *
	 * @var array $non_db_field_names
	 */
	public $non_db_field_names = array( 'current_count', 'untranslated_count', 'waiting_count', 'fuzzy_count', 'all_count', 'warnings_count', 'percent_translated', 'wp_locale', 'last_modified' );

	/**
	 * List of field names which have an integer value.
	 *
	 * @var array $int_fields
	 */
	public $int_fields = array( 'id', 'project_id' );

	/**
	 * List of field names which cannot be updated.
	 *
	 * @var array $non_updatable_attributes
	 */
	public $non_updatable_attributes = array( 'id' );

	/**
	 * ID of the translation set.
	 *
	 * @var int
	 */
	public $id;

	/**
	 * Name of the translation set.
	 *
	 * @var string
	 */
	public $name;

	/**
	 * Slug of the translation set.
	 *
	 * @var string
	 */
	public $slug;

	/**
	 * Project ID of the translation set.
	 *
	 * @var int
	 */
	public $project_id;

	/**
	 * Locale of the translation set.
	 *
	 * @var string
	 */
	public $locale;

	/**
	 * GP project of the translation set.
	 *
	 * @var GP_Project
	 */
	public $project;

	/**
	 * Number of waiting translations.
	 *
	 * @var int
	 */
	public $waiting_count;

	/**
	 * Number of changed requested translations.
	 *
	 * @var int
	 */
	public $changesrequested_count;

	/**
	 * Number of fuzzy translations.
	 *
	 * @var int
	 */
	public $fuzzy_count;

	/**
	 * Number of untranslated originals.
	 *
	 * @var int
	 */
	public $untranslated_count;

	/**
	 * Number of current translations.
	 *
	 * @var int
	 */
	public $current_count;

	/**
	 * Number of translations with warnings.
	 *
	 * @var int
	 */
	public $warnings_count;

	/**
	 * Number of rejected translations.
	 *
	 * @var int
	 */
	public $rejected_count;

	/**
	 * Number of old translations.
	 *
	 * @var int
	 */
	public $old_count;

	/**
	 * Number of all originals.
	 *
	 * @var int
	 */
	public $all_count;

	/**
	 * The percent translated.
	 *
	 * @var int
	 */
	public $percent_translated;

	/**
	 * The English name of the locale.
	 *
	 * @var string
	 */
	public $name_with_locale;

	/**
	 * The WP locale.
	 *
	 * @var string
	 */
	public $wp_locale;

	/**
	 * The date of the last modified translation.
	 *
	 * @var string|false
	 */
	public $last_modified;

	/**
	 * Sets restriction rules for fields.
	 *
	 * @since 1.0.0
	 *
	 * @param GP_Validation_Rules $rules The validation rules instance.
	 */
	public function restrict_fields( $rules ) {
		$rules->name_should_not_be( 'empty' );
		$rules->slug_should_not_be( 'empty' );
		$rules->locale_should_not_be( 'empty' );
		$rules->project_id_should_not_be( 'empty' );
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
		if ( 'empty' !== $rule['rule'] ) {
			return null;
		}

		switch ( $rule['field'] ) {
			case 'name':
				return __( 'The translation set name must not be empty.', 'glotpress' );
			case 'slug':
				return __( 'The translation set slug must not be empty.', 'glotpress' );
			case 'locale':
				return __( 'Select a locale for the translation set.', 'glotpress' );
		}

		return null;
	}

	/**
	 * Normalizes an array with key-value pairs representing
	 * a GP_Translation_Set object.
	 *
	 * @since 1.0.0
	 *
	 * @param array $args Arguments for a GP_Translation_Set object.
	 * @return array Normalized arguments for a GP_Translation_Set object.
	 */
	public function normalize_fields( $args ) {
		$args = parent::normalize_fields( $args );

		if ( isset( $args['name'] ) && empty( $args['name'] ) ) {
			if ( isset( $args['locale'] ) && ! empty( $args['locale'] ) ) {
				$locale       = GP_locales::by_slug( $args['locale'] );
				$args['name'] = $locale->english_name;
			}
		}

		if ( isset( $args['slug'] ) && ! $args['slug'] ) {
			$args['slug'] = 'default';
		}

		if ( ! empty( $args['slug'] ) ) {
			$args['slug'] = gp_sanitize_slug( $args['slug'] );
		}

		if ( ! empty( $args['locale'] ) ) {
			$args['locale'] = gp_sanitize_slug( $args['locale'] );
		}

		return $args;
	}

	/**
	 * Returns the English name of a locale.
	 *
	 * If the slug of the locale is not 'default' then the name of the
	 * current translation sets gets added as a suffix.
	 *
	 * @since 1.0.0
	 *
	 * @param  string $separator Separator, in case the slug is not 'default'. Default: '&rarr;'.
	 * @return string The English name of a locale.
	 */
	public function name_with_locale( $separator = '&rarr;' ) {
		$locale = GP_Locales::by_slug( $this->locale );
		$parts  = array( $locale->english_name );

		if ( 'default' !== $this->slug ) {
			$parts[] = esc_html( $this->name );
		}

		return implode( '&nbsp;' . $separator . '&nbsp;', $parts );
	}

	/**
	 * Retrieves a translation set by project ID, slug and locale.
	 *
	 * @param int    $project_id  The project ID.
	 * @param string $slug        The translation set slug.
	 * @param string $locale_slug The locale slug.
	 *
	 * @return GP_Translation_Set|false The translation set object or false if not found.
	 */
	public function by_project_id_slug_and_locale( $project_id, $slug, $locale_slug ) {
		return $this->one(
			"SELECT * FROM $this->table
			WHERE slug = %s AND project_id= %d AND locale = %s",
			$slug,
			$project_id,
			$locale_slug
		);
	}

	/**
	 * Retrieves translation sets by locale.
	 *
	 * @param string $locale_slug The locale slug.
	 *
	 * @return GP_Translation_Set[] An array of translation set objects.
	 */
	public function by_locale( $locale_slug ) {
		return $this->many(
			"SELECT * FROM $this->table
			WHERE locale = %s",
			$locale_slug
		);
	}

	/**
	 * Retrieves existing locales of translation sets.
	 *
	 * @return string[] An array of existing locales.
	 */
	public function existing_locales() {
		global $wpdb;

		$locales = wp_cache_get( 'existing_locales', 'gp_translation_sets' );
		if ( false === $locales ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$locales = $wpdb->get_col( "SELECT DISTINCT(locale) FROM $this->table" );

			// A failed query also returns an empty array, so don't cache that.
			if ( '' === $wpdb->last_error ) {
				wp_cache_set( 'existing_locales', $locales, 'gp_translation_sets' );
			}
		}

		return $locales;
	}

	/**
	 * Updates a translation set and clears the cached list of existing locales.
	 *
	 * @since 4.2.0
	 *
	 * @param array $data  Associative array with fields as keys and updated values as values.
	 * @param array $where Optional. Associative array with fields as keys and values as values for the WHERE clause.
	 * @return bool False if there is nothing to update, true otherwise.
	 */
	public function update( $data, $where = null ) {
		$result = parent::update( $data, $where );

		wp_cache_delete( 'existing_locales', 'gp_translation_sets' );

		return $result;
	}

	/**
	 * Retrieves existing slugs of translation sets.
	 *
	 * @return string[] An array of existing slugs.
	 */
	public function existing_slugs() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_col( "SELECT DISTINCT(slug) FROM $this->table" );
	}

	/**
	 * Retrieves translation sets by project ID.
	 *
	 * @param int $project_id The project ID.
	 *
	 * @return GP_Translation_Set[] An array of translation set objects.
	 */
	public function by_project_id( $project_id ) {
		return $this->many(
			"SELECT * FROM $this->table
			WHERE project_id = %d ORDER BY name ASC",
			$project_id
		);
	}

	/**
	 * Import translations from a Translations object.
	 *
	 * @param  Translations $translations   the translations to be imported to this translation-set.
	 * @param  string       $desired_status 'current', 'waiting' or 'fuzzy'.
	 * @return boolean or void
	 */
	public function import( $translations, $desired_status = 'current' ) {
		wp_raise_memory_limit( 'gp_translations_import' );

		if ( ! isset( $this->project ) || ! $this->project ) {
			$this->project = GP::$project->get( $this->project_id );
		}

		// Fuzzy is also checked in the flags, but if all strings in an import are fuzzy, fuzzy status can be forced.
		if ( ! in_array( $desired_status, array( 'current', 'waiting', 'fuzzy' ), true ) ) {
			return false;
		}

		$locale = GP_Locales::by_slug( $this->locale );
		$user   = wp_get_current_user();

		$existing_translations = array();
		$rows_by_original      = null;

		$load_existing_translations = function ( $status ) use ( &$existing_translations ) {
			if ( ! isset( $existing_translations[ $status ] ) ) {
				$existing_translations_list = GP::$translation->for_translation(
					$this->project,
					$this,
					'no-limit',
					array(
						'status' => $status,
					)
				);

				// Keyed like Translations::add_entry(), but keeps every translation of an original, as there can be several waiting ones.
				$existing_translations[ $status ] = array();
				foreach ( $existing_translations_list as $existing_entry ) {
					$key = $existing_entry->key();
					if ( false !== $key ) {
						$existing_translations[ $status ][ $key ][] = $existing_entry;
					}
				}
				unset( $existing_translations_list );
			}

			return $existing_translations[ $status ];
		};

		$load_existing_translations( 'current' );

		$translations_added       = 0;
		$created_translation_ids  = array();
		$approved_translation_ids = array();
		foreach ( $translations->entries as $entry ) {
			if ( empty( $entry->translations ) ) {
				continue;
			}

			$is_fuzzy = in_array( 'fuzzy', $entry->flags, true );

			/**
			 * Filter whether to import fuzzy translations.
			 *
			 * @since 1.0.0
			 *
			 * @param bool              $import_over  Import fuzzy translation. Default true.
			 * @param Translation_Entry $entry        Translation entry object to import.
			 * @param Translations      $translations Translations collection.
			 */
			if ( $is_fuzzy && ! apply_filters( 'gp_translation_set_import_fuzzy_translations', true, $entry, $translations ) ) {
				continue;
			}

			/**
			 * Filters the the status of imported translations of a translation set.
			 *
			 * @since 1.0.0
			 * @since 2.3.0 Added `$new_translation` and `$old_translation` parameters.
			 *
			 * @param string              $status          The status of imported translations.
			 * @param Translation_Entry   $new_translation Translation entry object to import.
			 * @param GP_Translation|null $old_translation The previous translation.
			 */
			$entry->status = apply_filters( 'gp_translation_set_import_status', $is_fuzzy ? 'fuzzy' : $desired_status, $entry, null );

			$entry_original = new GP_Original(
				array(
					'project_id' => $this->project_id,
					'singular'   => $entry->singular,
					'plural'     => $entry->plural,
					'context'    => $entry->context,
					'comment'    => $entry->extracted_comments,
				)
			);

			/**
			 * Filters the warnings of imported translations of a translation set.
			 *
			 * @since 4.2.0
			 *
			 * @param array            $warnings The warnings array.
			 * @param Translation_Entry $entry   The translation entry being imported.
			 */
			$entry->warnings = apply_filters( 'gp_translation_set_import_warnings', maybe_unserialize( GP::$translation_warnings->check( $entry->singular, $entry->plural, $entry->translations, $locale, $entry_original ) ), $entry );
			if ( ! empty( $entry->warnings ) && 'current' === $entry->status ) {
				$entry->status = 'waiting';
			}

			$has_errors = null !== GP::$translation_errors->check( $entry_original, $entry->translations, $locale );

			// Not waiting, because a translation with errors cannot be approved before it is edited.
			if ( $has_errors ) {
				$entry->status = 'fuzzy';
			}

			$create     = false;
			$key        = $entry->key();
			$existing   = $load_existing_translations( $entry->status )[ $key ] ?? array();
			$translated = end( $existing );
			if ( 'current' !== $entry->status ) {
				// Don't create an entry if it already exists as current, or as waiting for a fuzzy one.
				$statuses = 'fuzzy' === $entry->status ? array( 'current', 'waiting' ) : array( 'current' );
				foreach ( $statuses as $status ) {
					$others     = $load_existing_translations( $status )[ $key ] ?? array();
					$translated = $translated ? $translated : end( $others );
					$existing   = array_merge( $existing, $others );
				}
			}

			if ( $translated ) {
				// The key leaves out the plural, so another original with the same singular can share it.
				$existing = wp_list_filter( $existing, array( 'original_id' => $translated->original_id ) );

				// We have the same string translated, so create a new one if it matches none of them.
				$entry->original_id      = $translated->original_id;
				$translated_is_different = ! in_array( array_pad( $entry->translations, $locale->nplurals, null ), wp_list_pluck( $existing, 'translations' ), true );

				/**
				 * Filter whether to import over an existing translation on a translation set.
				 *
				 * @since 1.0.0
				 *
				 * @param bool $import_over Import over an existing translation.
				 */
				$create = apply_filters( 'gp_translation_set_import_over_existing', $translated_is_different );

				/*
				 * Only once the filter above has agreed that the existing translation may be
				 * replaced, because approving a waiting translation supersedes it as well.
				 */
				if ( $create && 'current' === $entry->status ) {
					$approved = $this->approve_matching_waiting_translation( $translated->original_id, $entry, $locale, $translations );
					if ( $approved ) {
						/*
						 * An approval is not a creation, so the row is reported through
						 * $approved_translation_ids and not through $created_translation_ids. It
						 * keeps the original translator's user_id, so a consumer crediting the
						 * import credits that translator and not the importer.
						 */
						$approved_translation_ids[] = $approved->id;
						$translations_added        += 1;
						continue;
					}
				}
			} else {
				// we don't have the string translated, let's see if the original is there.
				$original = GP::$original->by_project_id_and_entry( $this->project->id, $entry, '+active' );
				if ( $original ) {
					if ( 'current' === $entry->status ) {
						$approved = $this->approve_matching_waiting_translation( $original->id, $entry, $locale, $translations );
						if ( $approved ) {
							/*
							 * Reported through $approved_translation_ids, as at the other call site.
							 * No existing current translation is overwritten here, so
							 * gp_translation_set_import_over_existing does not apply.
							 */
							$approved_translation_ids[] = $approved->id;
							$translations_added        += 1;
							continue;
						}
					}

					$entry->original_id = $original->id;
					$create             = true;
				}
			}
			if ( $create ) {
				if ( $user ) {
					$entry->user_id = $user->ID;
				}

				$entry->translation_set_id = $this->id;

				/*
				 * An entry without a plural form matches a plural original by its context and singular. It was
				 * checked as a singular above, so it is checked again with the plural form of the original it
				 * is imported to, which needs a translation for each plural form of the locale.
				 */
				$original_plural = $translated ? $translated->plural : $original->plural;
				if ( ! $has_errors && null === $entry->plural && null !== $original_plural ) {
					$entry_original->plural = $original_plural;

					$has_errors = null !== GP::$translation_errors->check( $entry_original, $entry->translations, $locale );
					if ( $has_errors ) {
						$entry->status = 'fuzzy';
					}
				}

				$entry->status = apply_filters( 'gp_translation_set_import_status', $entry->status, $entry, $translated );

				// A row created as current is not checked again when its status is set.
				if ( $has_errors && 'current' === $entry->status ) {
					$entry->status = 'fuzzy';
				}

				if ( in_array( $entry->status, array( 'waiting', 'fuzzy' ), true ) ) {
					if ( null === $rows_by_original ) {
						$rows_by_original = array();
						$rows             = GP::$translation->find_many(
							array(
								'translation_set_id' => $this->id,
								'status'             => array( 'rejected', 'changesrequested' ),
							)
						);
						foreach ( $rows as $row ) {
							$rows_by_original[ $row->original_id ][] = $row;
						}
					}

					if ( $this->get_blocked_suggestion_reason( $entry->original_id, $entry->translations, $rows_by_original[ $entry->original_id ] ?? array() ) ) {
						continue;
					}
				}

				// Check for errors.
				$translation = GP::$translation->create( $entry );
				if ( is_object( $translation ) ) {
					if ( 'current' === $entry->status ) {
						/*
						 * The row is already current, so the other translations of the original are
						 * superseded whether or not the current user may approve it. set_status() would
						 * refuse without that permission, a WP-CLI import without a user for example,
						 * and the original would end up with two current translations. Its other check,
						 * the translation errors, was done above: an entry with errors is never created
						 * as current.
						 */
						$translation->set_as_current();
					} else {
						$translation->set_status( $entry->status );
					}
					$translations_added       += 1;
					$created_translation_ids[] = $translation->id;
				}
			}
		}

		gp_clean_translation_set_cache( $this->id );

		/**
		 * Fires after translations have been imported to a translation set.
		 *
		 * @since 1.0.0
		 * @since 4.1.0 Added the `$created_translation_ids` parameter.
		 * @since 4.2.0 Added the `$approved_translation_ids` parameter.
		 *
		 * @param int   $translation_set          The ID of the translation set the import was made into.
		 * @param int[] $created_translation_ids  The IDs of the translations created during the import.
		 * @param int[] $approved_translation_ids The IDs of the waiting translations approved during the import.
		 *                                        These were not created by the import and keep the original
		 *                                        translator's credit.
		 */
		do_action( 'gp_translations_imported', $this->id, $created_translation_ids, $approved_translation_ids );

		return $translations_added;
	}

	/**
	 * Approves an existing waiting translation that is identical to an imported entry.
	 *
	 * Keeps the original translator's credit instead of creating a duplicate row for the importer.
	 * The waiting translations of the original are looked up directly, because a `Translations`
	 * collection is keyed by context and singular and would therefore keep only one waiting
	 * translation per original.
	 *
	 * @since 4.2.0
	 *
	 * @param int               $original_id  The ID of the original the entry belongs to.
	 * @param Translation_Entry $entry        Translation entry object to import.
	 * @param GP_Locale         $locale       The locale of the translation set.
	 * @param Translations      $translations Translations collection being imported.
	 * @return GP_Translation|null The approved translation, or null if none was approved.
	 */
	private function approve_matching_waiting_translation( $original_id, $entry, $locale, $translations ) {
		/**
		 * Filter whether an imported translation that is identical to an existing
		 * waiting translation should approve the waiting translation instead of
		 * creating a new one, preserving the original translator's credit.
		 *
		 * @since 4.2.0
		 *
		 * @param bool              $approve_waiting Approve the matching waiting translation. Default true.
		 * @param Translation_Entry $entry           Translation entry object to import.
		 * @param Translations      $translations    Translations collection.
		 */
		if ( ! apply_filters( 'gp_translation_set_import_approve_waiting', true, $entry, $translations ) ) {
			return null;
		}

		/*
		 * Approving goes through set_status( 'current' ), which requires an approve-capable
		 * current user. Without a current user, for example a WP-CLI import, nothing can be
		 * approved, so skip the lookup and let the caller create a new translation as before.
		 */
		if ( ! get_current_user_id() ) {
			return null;
		}

		$wanted       = array_pad( $entry->translations, $locale->nplurals, null );
		$waiting_rows = GP::$translation->find_many(
			array(
				'translation_set_id' => $this->id,
				'original_id'        => $original_id,
				'status'             => 'waiting',
			),
			// Oldest suggestion first, so which translator gets credited is deterministic.
			'date_added ASC, id ASC'
		);

		foreach ( $waiting_rows as $waiting_row ) {
			// translations() is always padded to the maximum number of plurals, the locale decides how many count.
			if ( array_slice( $waiting_row->translations(), 0, $locale->nplurals ) !== $wanted ) {
				continue;
			}

			/*
			 * The create path filters the status a second time right before creating a row, with
			 * the translation that is already there. Approving supersedes that creation, so give
			 * the filter the same say here, passing the waiting translation that is about to be
			 * approved as the previous translation.
			 *
			 * This filter is documented in gp-includes/things/translation-set.php.
			 */
			$entry->status = apply_filters( 'gp_translation_set_import_status', $entry->status, $entry, $waiting_row );

			if ( 'current' !== $entry->status ) {
				/*
				 * The filter downgraded the imported string, so the waiting translation must not
				 * be approved. The caller falls through to the normal create path, which stores
				 * the entry with the status the filter asked for.
				 */
				return null;
			}

			if ( ! $waiting_row->set_status( 'current' ) ) {
				/*
				 * The current user is not allowed to approve this translation, for example a
				 * translator importing their own suggestion. Keep the pre-existing behaviour
				 * and let the caller create a new translation.
				 */
				return null;
			}

			return $waiting_row;
		}

		return null;
	}

	/**
	 * Gets why a suggestion is refused, if it's identical to a rejected or changes-requested translation.
	 *
	 * The rule is the same whoever suggests it, as an importer is rarely the author of the rejected translation.
	 * Translations that become current right away, like the ones of validators, aren't checked.
	 *
	 * @since 4.2.0
	 *
	 * @param int                   $original_id  The ID of the original.
	 * @param array                 $translations The suggested translations, one per plural form.
	 * @param GP_Translation[]|null $candidates   Optional. The rejected and changes-requested translations of the original,
	 *                                            as the import loads them once for all entries. Default null.
	 * @return string|false The status of the identical translation, 'changesrequested' or 'rejected',
	 *                      or false if the suggestion is allowed.
	 */
	public function get_blocked_suggestion_reason( $original_id, array $translations, $candidates = null ) {
		$locale = GP_Locales::by_slug( $this->locale );
		if ( ! $locale ) {
			return false;
		}

		if ( null === $candidates ) {
			$candidates = GP::$translation->find_many(
				array(
					'translation_set_id' => $this->id,
					'original_id'        => $original_id,
					'status'             => array( 'rejected', 'changesrequested' ),
				)
			);
		}

		$reason = false;
		if ( $candidates ) {
			$suggested = self::normalize_plural_forms( $translations, $locale->nplurals );
			foreach ( $candidates as $candidate ) {
				// The author may reject their own waiting suggestion, which withdraws it rather than judging the text.
				if ( 'rejected' === $candidate->status && $candidate->user_id_last_modified && (int) $candidate->user_id_last_modified === (int) $candidate->user_id ) {
					continue;
				}

				if ( self::normalize_plural_forms( $candidate->translations(), $locale->nplurals ) === $suggested ) {
					$reason = $candidate->status;
					break;
				}
			}
		}

		/**
		 * Filters why a suggestion identical to a rejected or changes-requested translation is refused.
		 *
		 * @since 4.2.0
		 *
		 * @param string|false       $reason          'changesrequested', 'rejected', or false to allow the suggestion.
		 * @param GP_Translation_Set $translation_set The translation set.
		 * @param int                $original_id     The ID of the original.
		 * @param array              $translations    The suggested translations.
		 */
		return apply_filters( 'gp_translation_block_rejected_or_changesrequested', $reason, $this, $original_id, $translations );
	}

	/**
	 * Brings translations into one shape for comparing them: one entry per plural form of the locale.
	 *
	 * A request sends an empty plural form as an empty string, a translation stores it as null.
	 *
	 * @since 4.2.0
	 *
	 * @param array $forms    The translations, keyed by the index of their plural form.
	 * @param int   $nplurals The number of plural forms of the locale.
	 * @return array The translations, with null for each empty or missing plural form.
	 */
	private static function normalize_plural_forms( array $forms, $nplurals ) {
		$normalized = array();
		for ( $index = 0; $index < $nplurals; $index++ ) {
			$form         = $forms[ $index ] ?? null;
			$normalized[] = '' === $form ? null : $form;
		}

		return $normalized;
	}

	/**
	 * Retrieves the number of waiting translations.
	 *
	 * @return int Number of waiting translations.
	 */
	public function waiting_count() {
		if ( ! isset( $this->waiting_count ) ) {
			$this->update_status_breakdown();
		}

		return $this->waiting_count;
	}

	/**
	 * Retrieves the number of "changes requested" translations.
	 *
	 * @return int Number of "changes requested" translations.
	 */
	public function changesrequested_count() {
		if ( ! isset( $this->changesrequested_count ) ) {
			$this->update_status_breakdown();
		}

		return $this->changesrequested_count;
	}

	/**
	 * Retrieves the number of untranslated originals.
	 *
	 * @return int Number of untranslated originals.
	 */
	public function untranslated_count() {
		if ( ! isset( $this->untranslated_count ) ) {
			$this->update_status_breakdown();
		}

		return $this->untranslated_count;
	}

	/**
	 * Retrieves the number of fuzzy translations.
	 *
	 * @return int Number of fuzzy translations.
	 */
	public function fuzzy_count() {
		if ( ! isset( $this->fuzzy_count ) ) {
			$this->update_status_breakdown();
		}

		return $this->fuzzy_count;
	}

	/**
	 * Retrieves the number of current translations.
	 *
	 * @return int Number of current translations.
	 */
	public function current_count() {
		if ( ! isset( $this->current_count ) ) {
			$this->update_status_breakdown();
		}

		return $this->current_count;
	}

	/**
	 * Retrieves the number of translations with warnings.
	 *
	 * @return int Number of translations with warnings.
	 */
	public function warnings_count() {
		if ( ! isset( $this->warnings_count ) ) {
			$this->update_status_breakdown();
		}

		return $this->warnings_count;
	}

	/**
	 * Retrieves the number of all originals.
	 *
	 * @return int Number of all originals.
	 */
	public function all_count() {
		if ( ! isset( $this->all_count ) ) {
			$this->update_status_breakdown();
		}

		return $this->all_count;
	}

	/**
	 * Populates the count properties.
	 */
	public function update_status_breakdown() {
		$counts = wp_cache_get( $this->id, 'translation_set_status_breakdown' );

		/*
		 * The format was changed in 2.1 and 3.0.
		 *
		 * In 2.1 the format was changed to an array of objects in the following sequence,
		 * however not all may exist in the array, so for example, the array may only be 3
		 * entries long and skip any of the values:
		 *
		 *     [0] = Current translations
		 *     [1] = Fuzzy translations
		 *     [2] = Rejected translations
		 *     [3] = Old translations
		 *     [4] = Translations with warnings
		 *     [5] = All translations
		 *
		 * In 3.0 the untranslated object was added:
		 *
		 *     [0] = Current translations
		 *     [1] = Fuzzy translations
		 *     [2] = Rejected translations
		 *     [3] = Old translations
		 *     [4] = Translations with warnings
		 *     [5] = Untranslated originals
		 *     [6] = All translations
		 *
		 * Version 3.0 also introduced the cache 'version' array entry to allow for easy
		 * detection of when the cache should be expired due to changes in the cache.
		 *
		 * Note: The _version key is unset after the cache is loaded so that it does not
		 * get used in the for loops when setting the object properties.
		 *
		 */
		if ( ! is_array( $counts ) || ! array_key_exists( '_version', $counts ) || GP_CACHE_VERSION !== $counts['_version'] ) {
			global $wpdb;
			$counts = array();

			$status_counts = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT
						t.status AS translation_status,
						COUNT(*) AS total,
						COUNT( CASE WHEN o.priority = '-2' THEN o.priority END ) AS `hidden`,
						COUNT( CASE WHEN o.priority <> '-2' THEN o.priority END ) AS `public`
					FROM {$wpdb->gp_translations} AS t
					INNER JOIN {$wpdb->gp_originals} AS o ON t.original_id = o.id
					WHERE
						t.translation_set_id = %d
						AND o.status = '+active'
					GROUP BY t.status",
					$this->id
				)
			);

			if ( $status_counts ) {
				$counts = $status_counts;
			}

			$warnings_counts = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT
						COUNT(*) AS total,
						COUNT( CASE WHEN o.priority = '-2' THEN o.priority END ) AS `hidden`,
						COUNT( CASE WHEN o.priority <> '-2' THEN o.priority END ) AS `public`
					FROM {$wpdb->gp_translations} AS t
					INNER JOIN {$wpdb->gp_originals} AS o ON t.original_id = o.id
					WHERE
						t.translation_set_id = %d AND
						o.status = '+active' AND
						( t.status = 'current' OR t.status = 'waiting' )
						AND warnings IS NOT NULL
						AND warnings != ''",
					$this->id
				)
			);

			if ( $warnings_counts ) {
				$counts[] = (object) array(
					'translation_status' => 'warnings',
					'total'              => (int) $warnings_counts->total,
					'hidden'             => (int) $warnings_counts->hidden,
					'public'             => (int) $warnings_counts->public,
				);
			}

			$changesrequested_counts = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT
						COUNT(*) AS total,
						COUNT( CASE WHEN o.priority = '-2' THEN o.priority END ) AS `hidden`,
						COUNT( CASE WHEN o.priority <> '-2' THEN o.priority END ) AS `public`
					FROM {$wpdb->gp_translations} AS t
					INNER JOIN {$wpdb->gp_originals} AS o ON t.original_id = o.id
					WHERE
						t.translation_set_id = %d AND
						o.status = '+active' AND
						( t.status = 'changesrequested' )",
					$this->id
				)
			);

			if ( $changesrequested_counts ) {
				$counts[] = (object) array(
					'translation_status' => 'changesrequested',
					'total'              => (int) $changesrequested_counts->total,
					'hidden'             => (int) $changesrequested_counts->hidden,
					'public'             => (int) $changesrequested_counts->public,
				);
			}

			$untranslated_counts = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT
						COUNT(*) AS total,
						COUNT( CASE WHEN o.priority = '-2' THEN o.priority END ) AS `hidden`,
						COUNT( CASE WHEN o.priority <> '-2' THEN o.priority END ) AS `public`
					FROM {$wpdb->gp_originals} AS o
					LEFT JOIN {$wpdb->gp_translations} AS t ON o.id = t.original_id AND t.translation_set_id = %d AND t.status != 'rejected' AND t.status != 'old'
					WHERE
						o.project_id = %d AND
						o.status = '+active' AND
						t.translation_0 IS NULL",
					$this->id,
					$this->project_id
				)
			);

			if ( $untranslated_counts ) {
				$counts[] = (object) array(
					'translation_status' => 'untranslated',
					'total'              => (int) $untranslated_counts->total,
					'public'             => (int) $untranslated_counts->public,
					'hidden'             => (int) $untranslated_counts->hidden,
				);
			}

			$counts['_version'] = GP_CACHE_VERSION;

			wp_cache_set( $this->id, $counts, 'translation_set_status_breakdown' );
		}

		if ( array_key_exists( '_version', $counts ) ) {
			unset( $counts['_version'] );
		}

		$all_count = GP::$original->count_by_project_id( $this->project_id, 'all' );
		$counts[]  = (object) array(
			'translation_status' => 'all',
			'total'              => $all_count->total,
			'hidden'             => $all_count->hidden,
			'public'             => $all_count->public,
		);

		$statuses   = GP::$translation->get_static( 'statuses' );
		$statuses[] = 'warnings';
		$statuses[] = 'untranslated';
		$statuses[] = 'all';
		foreach ( $statuses as $status ) {
			$this->{$status . '_count'} = 0;
		}

		$user_can_view_hidden = GP::$permission->current_user_can( 'write', 'project', $this->project_id );
		foreach ( $counts as $count ) {
			if ( in_array( $count->translation_status, $statuses, true ) ) {
				$this->{$count->translation_status . '_count'} = $user_can_view_hidden ? (int) $count->total : (int) $count->public;
			}
		}
	}

	/**
	 * Copies translations from a translation set to the current one
	 *
	 * This function doesn't merge then, just copies unconditionally. If a translation already exists, it will be duplicated.
	 * When copying translations from another project, it will search to find the original first, with the same status
	 * if there is one.
	 *
	 * @since 4.2.0 Matches the originals of another project by status too, and keeps a single current
	 *              translation for each original.
	 *
	 * @param int $source_translation_set_id The ID of the translation set to copy from.
	 * @return int|bool|null The number of translations copied from the same project, false on error,
	 *                       null when copying from another project.
	 */
	public function copy_translations_from( $source_translation_set_id ) {
		global $wpdb;
		$current_date = $this->now_in_mysql_format();

		$source_set = GP::$translation_set->get( $source_translation_set_id );
		if ( $source_set->project_id != $this->project_id ) {
			$translations = GP::$translation->find_many_no_map( "translation_set_id = '{$source_set->id}'" );
			$copies       = array();
			$current      = array();
			foreach ( $translations as $entry ) {
				$source_original = GP::$original->get( $entry->original_id );

				/*
				 * An obsolete and an active original can have the same text, and both their
				 * translations would otherwise go to the first of them.
				 */
				$original = GP::$original->by_project_id_and_entry( $this->project_id, $source_original, $source_original->status );
				if ( ! $original ) {
					$original = GP::$original->by_project_id_and_entry( $this->project_id, $source_original );
				}

				if ( ! $original ) {
					continue;
				}

				$entry->original_id        = $original->id;
				$entry->translation_set_id = $this->id;
				$copies[]                  = $entry;

				// The copies are all modified now, so the most recently modified current translation is chosen here.
				if ( 'current' === $entry->status ) {
					$kept = isset( $current[ $original->id ] ) ? $current[ $original->id ] : null;
					if ( ! $kept || array( $entry->date_modified, (int) $entry->id ) > array( $kept->date_modified, (int) $kept->id ) ) {
						$current[ $original->id ] = $entry;
					}
				}
			}

			foreach ( $copies as $entry ) {
				if ( 'current' === $entry->status && $current[ $entry->original_id ] !== $entry ) {
					$entry->status = 'old';
				}
				GP::$translation->create( $entry );
			}
			$copied = null;
		} else {
			$copied = $this->query(
				"INSERT INTO $wpdb->gp_translations (
					original_id,       translation_set_id, translation_0, translation_1, translation_2, translation_3, translation_4, translation_5, user_id, user_id_last_modified, status, date_added,       date_modified, warnings
				)
				SELECT
					original_id, %s AS translation_set_id, translation_0, translation_1, translation_2, translation_3, translation_4, translation_5, user_id, user_id_last_modified, status, date_added, %s AS date_modified, warnings
				FROM $wpdb->gp_translations WHERE translation_set_id = %s ORDER BY $wpdb->gp_translations.date_modified, $wpdb->gp_translations.id",
				$this->id,
				$current_date,
				$source_translation_set_id
			);
		}

		/*
		 * Translations copied over existing ones, or duplicates in the source set, would be current twice.
		 * The copies are all modified now, and the ones copied from the same project in the order they were
		 * modified, so the most recently modified current translation of the source set is kept.
		 */
		$this->supersede_multiple_currents();

		return $copied;
	}

	/**
	 * Keeps a single current translation for each original of the set.
	 *
	 * An original with more than one current translation keeps the most recently modified one,
	 * or the most recently created one if they were modified at the same time, and the others
	 * are set as old.
	 *
	 * @since 4.2.0
	 *
	 * @param bool $dry_run Optional. Whether to only find the duplicate current translations,
	 *                      without setting them as old. Default false.
	 * @return array[] The originals with more than one current translation, keyed by original ID.
	 *                 Each is an array with the ID of the translation kept as `kept` and the IDs
	 *                 of the ones set as old as `superseded`.
	 */
	public function supersede_multiple_currents( $dry_run = false ) {
		global $wpdb;

		$original_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT original_id FROM $wpdb->gp_translations WHERE translation_set_id = %d AND status = 'current' GROUP BY original_id HAVING COUNT(*) > 1",
				$this->id
			)
		);

		$duplicates = array();
		foreach ( $original_ids as $original_id ) {
			$current = GP::$translation->find_many(
				array(
					'translation_set_id' => $this->id,
					'original_id'        => $original_id,
					'status'             => 'current',
				),
				'date_modified DESC, id DESC'
			);
			$kept    = array_shift( $current );

			$duplicates[ (int) $original_id ] = array(
				'kept'       => (int) $kept->id,
				'superseded' => array_map( 'intval', wp_list_pluck( $current, 'id' ) ),
			);

			if ( ! $dry_run ) {
				foreach ( $current as $translation ) {
					$translation->save( array( 'status' => 'old' ) );
				}
			}
		}

		return $duplicates;
	}

	/**
	 * Retrieves the percentage of translated originals in this translation set.
	 *
	 * @return float|int The percentage of translated originals, rounded down.
	 */
	public function percent_translated() {
		$original_counts = GP::$original->count_by_project_id( $this->project_id, 'all' );

		if ( GP::$permission->current_user_can( 'write', 'project', $this->project_id ) ) {
			$original_count = $original_counts->total;
		} else {
			$original_count = $original_counts->public;
		}

		return $original_count ? floor( $this->current_count() / $original_count * 100 ) : 0;
	}

	/**
	 * Retrieves the last modified date of a translation in this translation set.
	 *
	 * @since 1.0.0
	 *
	 * @return string|false The last modified date on success, false on failure.
	 */
	public function last_modified() {
		return GP::$translation->last_modified( $this );
	}

	/**
	 * Deletes a translation set and all of its translations, glossaries and translation set permissions.
	 *
	 * @since 2.0.0
	 *
	 * @return bool
	 */
	public function delete() {
		GP::$translation->delete_many( array( 'translation_set_id' => $this->id ) );

		$glossary = GP::$glossary->by_set_id( $this->id );
		if ( $glossary ) {
			$glossary->delete();
		}

		GP::$permission->delete_many(
			array(
				'object_type' => 'translation-set',
				'object_id'   => $this->id,
			)
		);

		return parent::delete();
	}

	/**
	 * Executes after creating a translation set.
	 *
	 * @since 3.0.0
	 *
	 * @return bool
	 */
	public function after_create() {
		wp_cache_delete( 'existing_locales', 'gp_translation_sets' );

		/**
		 * Fires after creating a translation set.
		 *
		 * @since 3.0.0
		 *
		 * @param GP_Translation_Set $translation_set The translation set that was created.
		 */
		do_action( 'gp_translation_set_created', $this );

		return true;
	}

	/**
	 * Executes after saving a translation set.
	 *
	 * @since 3.0.0
	 *
	 * @param GP_Translation_Set $translation_set_before Translation set before the update.
	 * @return bool
	 */
	public function after_save( $translation_set_before ) {
		/**
		 * Fires after saving a translation set.
		 *
		 * @since 3.0.0
		 *
		 * @param GP_Translation_Set $translation_set        Translation set following the update.
		 * @param GP_Translation_Set $translation_set_before Translation set before the update.
		 */
		do_action( 'gp_translation_set_saved', $this, $translation_set_before );

		return true;
	}

	/**
	 * Executes after deleting a translation set.
	 *
	 * @since 3.0.0
	 *
	 * @return bool
	 */
	public function after_delete() {
		wp_cache_delete( 'existing_locales', 'gp_translation_sets' );

		/**
		 * Fires after deleting a translation set.
		 *
		 * @since 3.0.0
		 *
		 * @param GP_Translation_Set $translation_set The translation set that was deleted.
		 */
		do_action( 'gp_translation_set_deleted', $this );

		return true;
	}
}
GP::$translation_set = new GP_Translation_Set();
