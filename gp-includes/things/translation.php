<?php
/**
 * Things: GP_Translation class
 *
 * @package GlotPress
 * @subpackage Things
 * @since 1.0.0
 */

/**
 * Core class used to implement the translations.
 *
 * @since 1.0.0
 */
class GP_Translation extends GP_Thing {

	/**
	 * Number of translations per page.
	 *
	 * @var int $per_page
	 */
	public $per_page = 15;

	/**
	 * Name of the database table.
	 *
	 * @var string $table_basename
	 */
	public $table_basename = 'gp_translations';

	/**
	 * Object type of the meta of the translation, deleted along with it.
	 *
	 * @since 4.2.0
	 *
	 * @var string $meta_object_type
	 */
	public $meta_object_type = 'translation';

	/**
	 * List of field names for a translation.
	 *
	 * @var array $field_names
	 */
	public $field_names = array(
		'id',
		'original_id',
		'translation_set_id',
		'translation_0',
		'translation_1',
		'translation_2',
		'translation_3',
		'translation_4',
		'translation_5',
		'user_id',
		'user_id_last_modified',
		'status',
		'date_added',
		'date_modified',
		'warnings',
	);

	/**
	 * List of field names which have an integer value.
	 *
	 * @var array $int_fields
	 */
	public $int_fields = array(
		'id',
		'original_id',
		'translation_set_id',
		'user_id',
		'user_id_last_modified',
	);

	/**
	 * List of field names which cannot be updated.
	 *
	 * @var array $non_updatable_attributes
	 */
	public $non_updatable_attributes = array( 'id' );

	/**
	 * ID of the translation.
	 *
	 * @var int $id
	 */
	public $id;

	/**
	 * ID of the original.
	 *
	 * @var int $original_id
	 */
	public $original_id;

	/**
	 * ID of the translation set.
	 *
	 * @var int $translation_set_id
	 */
	public $translation_set_id;

	/**
	 * Translation for a singular form.
	 *
	 * @var string $translation_0
	 */
	public $translation_0;

	/**
	 * Translation for a plural form.
	 *
	 * @var string $translation_1
	 */
	public $translation_1;

	/**
	 * Translation for a second plural form.
	 *
	 * @var string $translation_2
	 */
	public $translation_2;

	/**
	 * Translation for a third plural form.
	 *
	 * @var string $translation_3
	 */
	public $translation_3;

	/**
	 * Translation for a fourth plural form.
	 *
	 * @var string $translation_4
	 */
	public $translation_4;

	/**
	 * Translation for a fifth plural form.
	 *
	 * @var string $translation_5
	 */
	public $translation_5;

	/**
	 * ID of a user who submitted the translation.
	 *
	 * @var int $user_id
	 */
	public $user_id;

	/**
	 * ID of a user (validator) who last changed the status of the translation.
	 *
	 * @since 2.1.0
	 *
	 * @var int $user_id_last_modified
	 */
	public $user_id_last_modified;

	/**
	 * Status of the translation.
	 *
	 * @var string $status
	 */
	public $status;

	/**
	 * Date when the translation was added.
	 *
	 * @var string $date_added
	 */
	public $date_added;

	/**
	 * Date when the translation was modified.
	 *
	 * @var string $date_modified
	 */
	public $date_modified;

	/**
	 * List of warnings when translation isn't correct.
	 *
	 * @var array $warnings
	 */
	public $warnings;

	/**
	 * Number of found results.
	 *
	 * @var string|null $found_rows
	 */
	public $found_rows;

	/**
	 * Error message of an invalid regular expression in the last for_translation() search, if any.
	 *
	 * @since 4.2.0
	 *
	 * @var string $regex_error
	 */
	public $regex_error = '';

	/**
	 * List of valid statuses.
	 *
	 * @var array $statuses
	 * @static
	 */
	public static $statuses = array( 'current', 'waiting', 'rejected', 'fuzzy', 'old', 'changesrequested' );

	/**
	 * Number of supported translations per original.
	 *
	 * @var int $number_of_plural_translations
	 * @static
	 */
	public static $number_of_plural_translations = 6;

	/**
	 * Creates a new translation.
	 *
	 * @param array $args Arguments for a GP_Translation object.
	 * @return GP_Translation|false The created translation on success, false on failure.
	 */
	public function create( $args ) {
		$inserted = parent::create( $args );

		if ( $inserted && is_array( $args ) && isset( $args['translation_set_id'] ) ) {
			gp_clean_translation_set_cache( $args['translation_set_id'] );
		}

		return $inserted;
	}

	/**
	 * Normalizes an array with key-value pairs representing
	 * a GP_Translation object.
	 *
	 * @since 1.0.0
	 *
	 * @param array $args Arguments for a GP_Translation object.
	 * @return array Normalized arguments for a GP_Translation object.
	 */
	public function normalize_fields( $args ) {
		$args = parent::normalize_fields( $args );

		if ( isset( $args['translations'] ) && is_array( $args['translations'] ) ) {
			// Reduce range by one since we're starting at 0, see GH#516.
			foreach ( range( 0, $this->get_static( 'number_of_plural_translations' ) - 1 ) as $i ) {
				if ( isset( $args['translations'][ $i ] ) ) {
					$args[ "translation_$i" ] = $args['translations'][ $i ];
				}
			}
			unset( $args['translations'] );
		}

		// Reduce range by one since we're starting at 0, see GH#516.
		foreach ( range( 0, $this->get_static( 'number_of_plural_translations' ) - 1 ) as $i ) {
			if ( isset( $args[ "translation_$i" ] ) ) {
				$args[ "translation_$i" ] = $args[ "translation_$i" ];
			}
		}

		if ( gp_array_get( $args, 'warnings' ) == array() ) {
			$args['warnings'] = null;
		}

		return $args;
	}

	/**
	 * Prepares the translation fields before they are saved.
	 *
	 * @param array $args Translation arguments.
	 * @return array Prepared translation arguments.
	 */
	public function prepare_fields_for_save( $args ) {
		$args = parent::prepare_fields_for_save( $args );

		/**
		 * Filters the translation fields before they are saved.
		 *
		 * @since 3.0.0
		 *
		 * @param array          $args Translation arguments.
		 * @param GP_Translation $this Translation class.
		 */
		$args = apply_filters( 'gp_translation_prepare_for_save', $args, $this );

		if ( is_array( gp_array_get( $args, 'warnings' ) ) ) {
			$args['warnings'] = serialize( $args['warnings'] );
		}

		return $args;
	}

	/**
	 * Sets restriction rules for fields.
	 *
	 * @since 1.0.0
	 *
	 * @param GP_Validation_Rules $rules The validation rules instance.
	 */
	public function restrict_fields( $rules ) {
		$rules->translation_0_should_not_be( 'empty_string' );
		$rules->translation_1_should_not_be( 'empty_string' );
		$rules->translation_2_should_not_be( 'empty_string' );
		$rules->translation_3_should_not_be( 'empty_string' );
		$rules->translation_4_should_not_be( 'empty_string' );
		$rules->translation_5_should_not_be( 'empty_string' );
		$rules->status_should_not_be( 'empty' );
		$rules->original_id_should_be( 'positive_int' );
		$rules->translation_set_id_should_be( 'positive_int' );
		$rules->user_id_should_be( 'positive_int' );
		$rules->user_id_last_modified_should_not_be( 'empty_string' );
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
		if ( 'empty_string' === $rule['rule'] && preg_match( '/^translation_(\d)$/', $rule['field'], $matches ) ) {
			return sprintf(
				/* translators: %d: Number of the plural form, starting at 1. */
				__( 'Translation %d must not be empty.', 'glotpress' ),
				(int) $matches[1] + 1
			);
		}

		return null;
	}

	/**
	 * Sets fields of the current GP_Thing object.
	 *
	 * @param array $fields Fields for a GP_Thing object.
	 */
	public function set_fields( $fields ) {
		parent::set_fields( $fields );
		if ( $this->warnings ) {
			$this->warnings = maybe_unserialize( $this->warnings );
		}
	}

	/**
	 * Gets translations for export.
	 *
	 * @param GP_Project         $project         The project.
	 * @param GP_Translation_Set $translation_set The translation set.
	 * @param array|null         $filters         Optional. An array of filters to apply.
	 * @return Translation_Entry[] The translation entries.
	 */
	public function for_export( $project, $translation_set, $filters = null ) {
		// Exported files are often kept in version control, so their order must not depend on who exports them.
		$entries = GP::$translation->for_translation(
			$project,
			$translation_set,
			'no-limit',
			$filters ? $filters : array( 'status' => 'current_or_untranslated' ),
			array(
				'by'  => 'original_date_added',
				'how' => 'asc',
			)
		);

		// Imported translations skip the blocking errors. Stripping here also covers the WP-CLI export.
		foreach ( $entries as $entry ) {
			foreach ( $entry->translations as $i => $form ) {
				if ( is_string( $form ) ) {
					$entry->translations[ $i ] = gp_strip_forbidden_control_characters( $form );
				}
			}
		}

		return $entries;
	}

	/**
	 * Gets translations for a translation set.
	 *
	 * @param GP_Project         $project         The project.
	 * @param GP_Translation_Set $translation_set The translation set.
	 * @param int|string         $page            Page number or 'no-limit'.
	 * @param array              $filters         Optional. An array of filters to apply.
	 * @param array              $sort            Optional. An array with 'by' and 'how' keys for sorting.
	 * @return Translation_Entry[] The translation entries.
	 */
	public function for_translation( $project, $translation_set, $page, $filters = array(), $sort = array() ) {
		global $wpdb;

		$locale = GP_Locales::by_slug( $translation_set->locale );

		$join_type = 'INNER';

		$sort_bys = wp_list_pluck( gp_get_sort_by_fields(), 'sql_sort_by' );

		$default_sort = array(
			'by'  => 'priority',
			'how' => 'desc',
		);

		$sort_by   = gp_array_get( $sort_bys, gp_array_get( $sort, 'by' ), gp_array_get( $sort_bys, $default_sort['by'] ) );
		$sort_hows = array(
			'asc'  => 'ASC',
			'desc' => 'DESC',
		);
		$sort_how  = gp_array_get( $sort_hows, gp_array_get( $sort, 'how' ), gp_array_get( $sort_hows, $default_sort['how'] ) );

		$regex          = 'yes' === gp_array_get( $filters, 'regex' );
		$case_sensitive = 'yes' === gp_array_get( $filters, 'case_sensitive' );
		$collation      = $case_sensitive ? 'BINARY' : '';

		$this->regex_error = '';

		$where = array();
		if ( gp_array_get( $filters, 'term' ) ) {
			// Check whether to do a regex or regular search.
			if ( $regex ) {
				$condition = $this->get_regex_condition( gp_array_get( $filters, 'term' ), $case_sensitive );

				if ( ! $this->is_valid_regex_condition( $condition ) ) {
					$this->regex_error = __( 'The search term is not a valid regular expression.', 'glotpress' );
				}
			} else {
				$condition = "LIKE $collation '%" . ( esc_sql( $wpdb->esc_like( gp_array_get( $filters, 'term' ) ) ) ) . "%'";
			}

			$term_scope = gp_array_get( $filters, 'term_scope', 'scope_any' );

			switch ( $term_scope ) {
				case 'scope_originals':
					$scope_array = array( 'o.singular', 'o.plural' );
					break;
				case 'scope_translations':
					$scope_array = array( 't.translation_0', 't.translation_1' );
					break;
				case 'scope_context':
					$scope_array = array( 'o.context' );
					break;
				case 'scope_references':
					$scope_array = array( 'o.references' );
					break;
				case 'scope_both':
					$scope_array = array( 'o.singular', 't.translation_0', 'o.plural', 't.translation_1' );
					break;
				default:
					$scope_array = array( 'o.singular', 't.translation_0', 'o.plural', 't.translation_1', 'o.context', 'o.references' );
					break;
			}

			$mapped_scope_array = array_map(
				function ( $x ) use ( $condition ) {
					return "($x $condition)";
				},
				$scope_array
			);

			// Nothing can match an invalid pattern, and some servers fail the whole query if it's in it.
			$where[] = $this->regex_error ? '0 = 1' : '(' . implode( ' OR ', $mapped_scope_array ) . ')';
		}
		if ( gp_array_get( $filters, 'before_date_added' ) ) {
			$where[] = $wpdb->prepare( 't.date_added > %s', gp_array_get( $filters, 'before_date_added' ) );
		}
		if ( gp_array_get( $filters, 'translation_id' ) ) {
			$where[] = $wpdb->prepare( 't.id = %d', gp_array_get( $filters, 'translation_id' ) );
		}
		if ( gp_array_get( $filters, 'original_id' ) ) {
			$where[] = $wpdb->prepare( 'o.id = %d', gp_array_get( $filters, 'original_id' ) );
		}
		if ( 'yes' == gp_array_get( $filters, 'warnings' ) ) {
			$where[] = 't.warnings IS NOT NULL';
			$where[] = 't.warnings != ""';
		} elseif ( 'no' == gp_array_get( $filters, 'warnings' ) ) {
			$where[] = 't.warnings IS NULL';
		}
		if ( 'yes' == gp_array_get( $filters, 'with_context' ) ) {
			$where[] = 'o.context IS NOT NULL';
		}
		if ( 'yes' == gp_array_get( $filters, 'with_comment' ) ) {
			$where[] = 'o.comment IS NOT NULL AND o.comment <> ""';
		}

		if ( 'yes' === gp_array_get( $filters, 'with_plural' ) ) {
			$where[] = 'o.plural IS NOT NULL';
		}

		if ( gp_array_get( $filters, 'user_login' ) ) {
			$user = get_user_by( 'login', $filters['user_login'] );
			// do not return any entries if the user doesn't exist.
			$where[] = $wpdb->prepare( 't.user_id = %d', ( $user && $user->ID ) ? $user->ID : -1 );
		}

		if ( ! GP::$permission->current_user_can( 'write', 'project', $project->id ) ) {
			$where[] = 'o.priority > -2';
		}

		$priorities = gp_array_get( $filters, 'priority' );
		if ( $priorities ) {
			$valid_priorities = array_keys( GP::$original->get_static( 'priorities' ) );
			$priorities       = array_filter(
				(array) $priorities,
				function ( $p ) use ( $valid_priorities ) {
					return in_array( intval( $p ), $valid_priorities, true );
				}
			);

			$priorities_where = array();
			foreach ( $priorities as $single_priority ) {
				$priorities_where[] = $wpdb->prepare( 'o.priority = %s', $single_priority );
			}

			if ( ! empty( $priorities_where ) ) {
				$priorities_where = '(' . implode( ' OR ', $priorities_where ) . ')';
				$where[]          = $priorities_where;
			}
		}

		$join_on  = array();
		$status   = gp_array_get( $filters, 'status', 'current_or_waiting_or_fuzzy_or_untranslated_or_changesrequested' );
		$statuses = explode( '_or_', $status );
		if ( in_array( 'untranslated', $statuses, true ) ) {
			if ( array( 'untranslated' ) == $statuses ) {
				$where[] = 't.translation_0 IS NULL';
			}
			$join_type = 'LEFT';
			$join_on[] = "t.status != 'rejected'";
			$join_on[] = "t.status != 'old'";
			$statuses  = array_filter(
				$statuses,
				function ( $x ) {
					return 'untranslated' !== $x;
				}
			);
		}

		$all_statuses = $this->get_static( 'statuses' );
		$statuses     = array_filter(
			$statuses,
			function ( $s ) use ( $all_statuses ) {
				return in_array( $s, $all_statuses, true );
			}
		);

		if ( ! empty( $statuses ) ) {
			$statuses_where = array();
			foreach ( $statuses as $single_status ) {
				$statuses_where[] = $wpdb->prepare( 't.status = %s', $single_status );
			}
			$statuses_where = '(' . implode( ' OR ', $statuses_where ) . ')';
			$join_on[]      = $statuses_where;
		}

		/**
		 * Filter the SQL WHERE clause to get available translations.
		 *
		 * @since 1.0.0
		 *
		 * @param array              $where           An array of where conditions.
		 * @param GP_Translation_Set $translation_set Current translation set.
		 */
		$where = apply_filters( 'gp_for_translation_where', $where, $translation_set );

		$where = implode( ' AND ', $where );
		if ( $where ) {
			$where = 'AND ' . $where;
		}

		$where = 'o.project_id = ' . (int) $project->id . " AND o.status = '+active' " . $where;

		$join_on = implode( ' AND ', $join_on );
		if ( $join_on ) {
			$join_on = 'AND ' . $join_on;
		}

		$fields = array(
			't.*',
			'o.*',
			't.id as id',
			'o.id as original_id',
			't.status as translation_status',
			'o.status as original_status',
			't.date_added as translation_added',
			'o.date_added as original_added',
		);

		$join = "$join_type JOIN {$wpdb->gp_translations} AS t ON o.id = t.original_id AND t.translation_set_id = " . (int) $translation_set->id;

		// Many strings share a priority or a date, so their ID keeps the order the same between requests.
		// It's the last column of the index on originals, which still serves the sort.
		$orderby = sprintf( $sort_by, $sort_how ) . ", o.id $sort_how";

		$limit = $this->sql_limit_for_paging( $page, $this->per_page );

		/**
		 * Filters the 'for_translation' query SQL clauses.
		 *
		 * @since 2.3.0
		 *
		 * @param array              $pieces          {
		 *     Translation query SQL clauses.
		 *
		 *     @type array  $fields  Fields to select in the query.
		 *     @type string $join    JOIN clause of the query.
		 *     @type string $join_on Conditions for the JOIN clause.
		 *     @type string $where   WHERE clause of the query.
		 *     @type string $orderby Fields for ORDER BY clause.
		 *     @type string $limit   LIMIT clause of the query.
		 * }
		 * @param GP_Translation_Set      $translation_set      The translation set object being queried.
		 * @param array                   $filters              An array of search filters.
		 * @param array                   $sort                 An array of sort settings.
		 */
		$clauses = apply_filters( 'gp_for_translation_clauses', compact( 'fields', 'join', 'join_on', 'where', 'orderby', 'limit' ), $translation_set, $filters, $sort );

		$fields  = isset( $clauses['fields'] ) ? implode( ', ', $clauses['fields'] ) : '*';
		$join    = isset( $clauses['join'] ) ? $clauses['join'] : '';
		$join_on = isset( $clauses['join_on'] ) ? $clauses['join_on'] : '';
		$where   = isset( $clauses['where'] ) ? $clauses['where'] : '';
		$orderby = isset( $clauses['orderby'] ) ? 'ORDER BY ' . $clauses['orderby'] : '';
		$limit   = isset( $clauses['limit'] ) ? $clauses['limit'] : '';

		$sql_for_translations = "
			SELECT SQL_CALC_FOUND_ROWS $fields
			FROM {$wpdb->gp_originals} as o
			$join $join_on
			WHERE $where $orderby $limit";

		$rows = $this->many_no_map( $sql_for_translations );

		/**
		 * Filters the rows returned from the for_translation query.
		 *
		 * @since 2.3.0
		 *
		 * @param array              $rows            Array of arrays returned by the query.
		 * @param GP_Translation_Set $translation_set The translation set object being queried.
		 */
		$rows = apply_filters( 'gp_for_translation_rows', $rows, $translation_set );

		$this->found_rows = $this->found_rows();
		$translations     = array();

		foreach ( (array) $rows as $row ) {
			$row->user               = null;
			$row->user_last_modified = null;

			if ( $row->user_id && 'no-limit' !== $this->per_page ) {
				$user = get_userdata( $row->user_id );
				if ( $user ) {
					$row->user = (object) array(
						'ID'            => $user->ID,
						'user_login'    => $user->user_login,
						'display_name'  => $user->display_name,
						'user_nicename' => $user->user_nicename,
					);
				}
			}

			if ( $row->user_id_last_modified && 'no-limit' !== $this->per_page ) {
				$user = get_userdata( $row->user_id_last_modified );
				if ( $user ) {
					$row->user_last_modified = (object) array(
						'ID'            => $user->ID,
						'user_login'    => $user->user_login,
						'display_name'  => $user->display_name,
						'user_nicename' => $user->user_nicename,
					);
				}
			}

			$row->translations = array();
			for ( $i = 0; $i < $locale->nplurals; $i++ ) {
				$row->translations[] = $row->{'translation_' . $i};
			}
			$row->references         = $row->references ? preg_split( '/\s+/', $row->references, -1, PREG_SPLIT_NO_EMPTY ) : array();
			$row->extracted_comments = $row->comment;
			$row->warnings           = $row->warnings ? maybe_unserialize( $row->warnings ) : null;
			unset( $row->comment );

			// Reduce range by one since we're starting at 0, see GH#516.
			foreach ( range( 0, $this->get_static( 'number_of_plural_translations' ) - 1 ) as $i ) {
				$member = "translation_$i";
				unset( $row->$member );
			}

			$row->row_id = $row->original_id . ( $row->id ? "-$row->id" : '' );

			if ( '0' !== $row->priority ) {
				$row->flags = array(
					'gp-priority: ' . GP_Original::$priorities[ $row->priority ],
				);
			}

			$translations[] = new Translation_Entry( (array) $row );
		}
		unset( $rows );
		return $translations;
	}

	/**
	 * Adds what the translation set holds for the original of each translation.
	 *
	 * `translations_count` is the number of translations of the original in any status, so the
	 * editor only links to the history when it holds more than the translation itself.
	 * `current_translations` holds the plural forms of the current translation for the waiting and
	 * fuzzy translations, and changesrequested ones when that status is enabled, which would replace
	 * it, so validators can compare both. It is null for all other translations and for originals
	 * without a current translation.
	 *
	 * @since 4.2.0
	 *
	 * @param Translation_Entry[] $entries         The translations, as returned by `for_translation()`.
	 * @param GP_Translation_Set  $translation_set The translation set of the translations.
	 * @return Translation_Entry[] The translations.
	 */
	public function add_related_translations( $entries, $translation_set ) {
		$original_ids = array();
		foreach ( $entries as $entry ) {
			$entry->translations_count   = 0;
			$entry->current_translations = null;
			$original_ids[]              = (int) $entry->original_id;
		}

		if ( ! $original_ids ) {
			return $entries;
		}

		$nplurals = GP_Locales::by_slug( $translation_set->locale )->nplurals;
		$fields   = array();
		for ( $i = 0; $i < $nplurals; $i++ ) {
			$fields[] = "MAX( CASE WHEN status = 'current' THEN translation_$i END ) AS translation_$i";
		}

		$original_ids = array_unique( $original_ids );
		$rows         = $this->many_no_map(
			"SELECT original_id, COUNT(*) AS translations_count, MAX( status = 'current' ) AS has_current, " . implode( ', ', $fields ) . " FROM {$this->table} WHERE translation_set_id = %d AND original_id IN (" . implode( ', ', array_fill( 0, count( $original_ids ), '%d' ) ) . ') GROUP BY original_id',
			$translation_set->id,
			...$original_ids
		);
		$rows         = array_column( $rows, null, 'original_id' );

		// Without the status, GlotPress treats changesrequested translations as rejected.
		$suggestion_statuses = array( 'waiting', 'fuzzy' );
		if ( apply_filters( 'gp_enable_changesrequested_status', false ) ) {
			$suggestion_statuses[] = 'changesrequested';
		}

		foreach ( $entries as $entry ) {
			if ( ! isset( $rows[ $entry->original_id ] ) ) {
				continue;
			}

			$row                       = $rows[ $entry->original_id ];
			$entry->translations_count = (int) $row->translations_count;

			if ( $row->has_current && in_array( $entry->translation_status, $suggestion_statuses, true ) ) {
				$entry->current_translations = array();
				for ( $i = 0; $i < $nplurals; $i++ ) {
					$entry->current_translations[] = $row->{"translation_$i"};
				}
			}
		}

		return $entries;
	}

	/**
	 * Sets as old the other current, waiting, fuzzy and changesrequested translations for the same original,
	 * setting the current one as current.
	 *
	 * Both happen in a single statement, which updates every translation of the original in the set. Two
	 * translations of the same original approved at the same time then wait for each other, and the one
	 * approved last supersedes the other, instead of both ending up current.
	 *
	 * @since 1.0.0
	 * @since 4.2.0 Supersedes the other translations and sets this one as current in a single statement.
	 *
	 * @return bool
	 */
	public function set_as_current() {
		$translation_before = clone $this;

		$promote = $this->prepare_fields_for_save(
			array(
				'status'                => 'current',
				'user_id_last_modified' => get_current_user_id(),
			)
		);
		$demote  = $this->prepare_fields_for_save( array( 'status' => 'old' ) );

		/*
		 * The status is assigned last, as MySQL assigns from left to right and the other
		 * fields check the status the translation had before.
		 */
		$fields = array_keys( $promote + $demote );
		$fields = array_merge( array_diff( $fields, array( 'status' ) ), array( 'status' ) );

		$assignments = array();
		$args        = array();
		foreach ( $fields as $field ) {
			$assignment = "`$field` = CASE WHEN id = %d THEN ";
			$args[]     = $this->id;

			// A null value is written as NULL, like wpdb::update() does, as prepare() turns it into an empty string.
			if ( array_key_exists( $field, $promote ) ) {
				if ( null === $promote[ $field ] ) {
					$assignment .= 'NULL';
				} else {
					$assignment .= '%s';
					$args[]      = $promote[ $field ];
				}
			} else {
				$assignment .= "`$field`";
			}
			if ( array_key_exists( $field, $demote ) ) {
				$assignment .= " WHEN status IN ( 'current', 'waiting', 'fuzzy', 'changesrequested' ) THEN ";
				if ( null === $demote[ $field ] ) {
					$assignment .= 'NULL';
				} else {
					$assignment .= '%s';
					$args[]      = $demote[ $field ];
				}
			}
			$assignments[] = $assignment . " ELSE `$field` END";
		}
		$args[] = $this->original_id;
		$args[] = $this->translation_set_id;

		/*
		 * Every translation of the original in the set matches, not only the ones to supersede,
		 * so the statement locks them all, whatever the isolation level.
		 */
		$updated = $this->query(
			"UPDATE $this->table SET " . implode( ', ', $assignments ) . ' WHERE original_id = %d AND translation_set_id = %d',
			...$args
		);
		if ( false === $updated ) {
			return false;
		}

		$this->set_fields( $promote );

		return $this->after_save( $translation_before );
	}

	/**
	 * Sets as old the other changesrequested translations for the same original and user,
	 * setting the current one as changesrequested.
	 *
	 * @return bool|null
	 */
	public function set_as_changesrequested(): ?bool {
		return $this->update(
			array( 'status' => 'old' ),
			array(
				'original_id'        => $this->original_id,
				'translation_set_id' => $this->translation_set_id,
				'user_id'            => $this->user_id,
				'status'             => 'changesrequested',
			)
		)
		&& $this->save(
			array(
				'status'                => 'changesrequested',
				'user_id_last_modified' => get_current_user_id(),
			)
		);
	}

	/**
	 * Sets as old the other changesrequested translations for the same original and user,
	 * setting the current one as waiting.
	 *
	 * @return bool|null
	 */
	public function set_as_waiting(): ?bool {
		return $this->update(
			array( 'status' => 'old' ),
			array(
				'original_id'        => $this->original_id,
				'translation_set_id' => $this->translation_set_id,
				'user_id'            => $this->user_id,
				'status'             => 'changesrequested',
			)
		)
		&& $this->update(
			array( 'status' => 'old' ),
			array(
				'original_id'        => $this->original_id,
				'translation_set_id' => $this->translation_set_id,
				'user_id'            => $this->user_id,
				'status'             => 'waiting',
			)
		)
		&& $this->save(
			array(
				'status'                => 'waiting',
				'user_id_last_modified' => get_current_user_id(),
			)
		);
	}

	/**
	 * Rejects the translation.
	 */
	public function reject() {
		$this->set_status( 'rejected' );
	}

	/**
	 * Decides whether the status of a translation can be changed to a desired status.
	 *
	 * @since 2.3.0
	 *
	 * @param string $desired_status The desired status.
	 * @return bool Whether the status can be set.
	 */
	public function can_set_status( $desired_status ) {
		/**
		 * Filters the decision whether a translation can be set to a status.
		 *
		 * @since 2.3.0
		 *
		 * @param string|bool    $can_set_status Whether the user can set the desired status.
		 * @param GP_Translation $translation    The translation to decide this for.
		 * @param string         $desired_status The desired status.
		 */
		$can_set_status = apply_filters( 'gp_pre_can_set_translation_status', 'no-verdict', $this, $desired_status );
		if ( is_bool( $can_set_status ) ) {
			return $can_set_status;
		}

		if ( ! is_bool( $can_set_status ) && 'rejected' === $desired_status && get_current_user_id() === (int) $this->user_id ) {
			$can_set_status = true;
		}

		if ( ! is_bool( $can_set_status ) && ( 'current' === $desired_status || 'rejected' === $desired_status || 'changesrequested' === $desired_status ) ) {
			if ( ! GP::$permission->current_user_can( 'approve', 'translation', $this->id, array( 'translation' => $this ) ) ) {
				$can_set_status = false;
			}
		}

		if ( ! is_bool( $can_set_status ) ) {
			$can_set_status = true;
		}

		/**
		 * Filters the decision whether a translation can be set to a status.
		 *
		 * @since 2.3.0
		 *
		 * @param bool           $can_set_status Whether the user can set the desired status.
		 * @param GP_Translation $translation    The translation to decide this for.
		 * @param string         $desired_status The desired status.
		 */
		$can_set_status = apply_filters( 'gp_can_set_translation_status', $can_set_status, $this, $desired_status );

		return $can_set_status;
	}

	/**
	 * Changes the status of a translation if possible.
	 *
	 * @since 2.3.0
	 * @since 4.2.0 Refuses to approve a translation with translation errors and
	 *              stores their messages in `$errors`.
	 *
	 * @param string $status The status to be set.
	 * @return bool Whether the setting of status was successful.
	 */
	public function set_status( $status ) {
		$this->errors = array();

		if ( ! $this->can_set_status( $status ) ) {
			return false;
		}

		/*
		 * A row that is already current is not being approved. Callers create rows as
		 * current and then call this to supersede the other translations of the original,
		 * which must still happen or the original ends up with two current translations.
		 */
		if ( 'current' === $status && 'current' !== $this->status ) {
			$translation_errors = $this->get_translation_errors();
			if ( $translation_errors ) {
				$this->errors = $translation_errors;
				return false;
			}
		}

		if ( 'current' === $status ) {
			$updated = $this->set_as_current();
		} elseif ( 'changesrequested' === $status ) {
			$updated = $this->set_as_changesrequested();
		} elseif ( 'waiting' === $status ) {
			$updated = $this->set_as_waiting();
		} else {
			$updated = $this->save(
				array(
					'user_id_last_modified' => get_current_user_id(),
					'status'                => $status,
				)
			);
		}

		if ( $updated ) {
			gp_clean_translation_set_cache( $this->translation_set_id );
		}

		return $updated;
	}

	/**
	 * Checks the translation against the registered translation errors.
	 *
	 * @since 4.2.0
	 *
	 * @return string[] The messages of the errors that apply, without duplicates across plural forms.
	 */
	private function get_translation_errors() {
		$original        = GP::$original->get( $this->original_id );
		$translation_set = GP::$translation_set->get( $this->translation_set_id );
		$locale          = $translation_set ? GP_Locales::by_slug( $translation_set->locale ) : null;
		if ( ! $original || ! $locale ) {
			return array();
		}

		return array_unique( gp_array_flatten( (array) GP::$translation_errors->check( $original, $this->translations(), $locale ) ) );
	}

	/**
	 * Builds the SQL condition of a regular expression search.
	 *
	 * The regular expression engine depends on the database server: MySQL 8.0.4 and later use ICU, where
	 * `REGEXP BINARY` fails on a non-binary column, and MariaDB uses PCRE. Both support the inline `(?-i)`
	 * flag for a case-sensitive match. Older MySQL versions don't, but compare binary strings case-sensitively.
	 *
	 * @since 4.2.0
	 *
	 * @param string $pattern        The regular expression.
	 * @param bool   $case_sensitive Whether the match is case-sensitive.
	 * @return string The SQL condition, to be placed after a column name.
	 */
	private function get_regex_condition( $pattern, $case_sensitive ) {
		if ( ! $case_sensitive ) {
			return "REGEXP '" . esc_sql( $pattern ) . "'";
		}

		if ( $this->regex_supports_inline_flags() ) {
			return "REGEXP '" . esc_sql( '(?-i)' . $pattern ) . "'";
		}

		return "REGEXP BINARY '" . esc_sql( $pattern ) . "'";
	}

	/**
	 * Checks whether the regular expression engine of the database server supports inline flags.
	 *
	 * @since 4.2.0
	 *
	 * @return bool True for MySQL 8.0.4 and later, and for MariaDB, false otherwise.
	 */
	private function regex_supports_inline_flags() {
		global $wpdb;

		static $supports = null;

		if ( is_null( $supports ) ) {
			$server_version = (string) $wpdb->get_var( 'SELECT VERSION()' );

			$supports = false !== stripos( $server_version, 'mariadb' ) || version_compare( $server_version, '8.0.4', '>=' );
		}

		return $supports;
	}

	/**
	 * Checks whether the database server accepts the regular expression of a search condition.
	 *
	 * The pattern is checked by the database server, which runs it, as the regular expression syntax
	 * differs between the servers and from PHP.
	 *
	 * @since 4.2.0
	 *
	 * @param string $condition The SQL condition, as returned by get_regex_condition().
	 * @return bool True if the regular expression is valid, false otherwise.
	 */
	private function is_valid_regex_condition( $condition ) {
		global $wpdb;

		$suppress_errors = $wpdb->suppress_errors( true );
		$wpdb->query( "SELECT '' $condition" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The condition is escaped by get_regex_condition().
		$is_valid = '' === $wpdb->last_error;
		$wpdb->suppress_errors( $suppress_errors );

		return $is_valid;
	}

	/**
	 * Retrieves all translations in an array.
	 *
	 * @return array Array of translations.
	 */
	public function translations() {
		$translations = array();

		// Reduce range by one since we're starting at 0, see GH#516.
		foreach ( range( 0, $this->get_static( 'number_of_plural_translations' ) - 1 ) as $i ) {
			$translations[ $i ] = isset( $this->{"translation_$i"} ) ? $this->{"translation_$i"} : null;
		}
		return $translations;
	}

	/**
	 * Retrieves the last modified date of a translation in a translation set.
	 *
	 * @since 1.0.0
	 *
	 * @param GP_Translation_Set $translation_set The translation set to retrieve the last modified date.
	 * @return string|false The last modified date on success, false on failure.
	 */
	public function last_modified( $translation_set ) {
		$last_modified = wp_cache_get( $translation_set->id, 'translation_set_last_modified' );
		// Cached as "" if no translations.
		if ( '' === $last_modified ) {
			return false;
		} elseif ( false !== $last_modified ) {
			return $last_modified;
		}

		$last_modified = $this->value( "SELECT date_modified FROM {$this->table} WHERE translation_set_id = %d AND status = %s ORDER BY date_modified DESC LIMIT 1", $translation_set->id, 'current' );
		wp_cache_set( $translation_set->id, (string) $last_modified, 'translation_set_last_modified' );
		return $last_modified;
	}

	// Triggers.

	/**
	 * Executes after creating a translation.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function after_create() {
		/**
		 * Fires after a translation was created.
		 *
		 * @since 1.0.0
		 *
		 * @param GP_Translation $translation Translation that was created.
		 */
		do_action( 'gp_translation_created', $this );

		return true;
	}

	/**
	 * Executes after saving a translation.
	 *
	 * @since 1.0.0
	 * @since 3.0.0 Added the `$original_before` parameter.
	 *
	 * @param GP_Translation $translation_before Translation before the update.
	 * @return bool
	 */
	public function after_save( $translation_before ) {
		// The cached status breakdown also counts the translations with warnings.
		gp_clean_translation_set_cache( $this->translation_set_id );

		/**
		 * Fires after a translation was saved.
		 *
		 * @since 1.0.0
		 * @since 3.0.0 Added the `$original_before` parameter.
		 *
		 * @param GP_Translation $translation        Translation following the update.
		 * @param GP_Translation $translation_before Translation before the update.
		 */
		do_action( 'gp_translation_saved', $this, $translation_before );

		return true;
	}

	/**
	 * Executes after deleting a translation.
	 *
	 * @since 2.0.0
	 *
	 * @return bool
	 */
	public function after_delete() {
		/**
		 * Fires after a translation was deleted.
		 *
		 * @since 2.0.0
		 *
		 * @param GP_Translation $translation Translation that was deleted.
		 */
		do_action( 'gp_translation_deleted', $this );

		return true;
	}
}

GP::$translation = new GP_Translation();
