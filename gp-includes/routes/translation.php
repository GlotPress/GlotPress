<?php
/**
 * Routes: GP_Route_Translation class
 *
 * @package GlotPress
 * @subpackage Routes
 * @since 1.0.0
 */

/**
 * Core class used to implement the translation route.
 *
 * @since 1.0.0
 */
class GP_Route_Translation extends GP_Route_Main {

	/**
	 * Displays the import translations page.
	 *
	 * @param string $project_path         The project path.
	 * @param string $locale_slug          The locale slug.
	 * @param string $translation_set_slug The translation set slug.
	 */
	public function import_translations_get( $project_path, $locale_slug, $translation_set_slug ) {
		$project = GP::$project->by_path( $project_path );
		$locale  = GP_Locales::by_slug( $locale_slug );

		if ( ! $project || ! $locale ) {
			return $this->die_with_404();
		}

		$translation_set = GP::$translation_set->by_project_id_slug_and_locale( $project->id, $translation_set_slug, $locale_slug );

		if ( ! $translation_set ) {
			return $this->die_with_404();
		}

		$can_import_current = $this->can( 'approve', 'translation-set', $translation_set->id );
		$can_import_waiting = $can_import_current || $this->can( 'import-waiting', 'translation-set', $translation_set->id );

		if ( ! $can_import_current && ! $can_import_waiting ) {
			$this->redirect_with_error( __( 'You are not allowed to do that!', 'glotpress' ) );
			return;
		}

		$kind = 'translations';
		$this->tmpl( 'project-import', get_defined_vars() );
	}

	/**
	 * Handles the import translations POST request.
	 *
	 * @param string $project_path         The project path.
	 * @param string $locale_slug          The locale slug.
	 * @param string $translation_set_slug The translation set slug.
	 */
	public function import_translations_post( $project_path, $locale_slug, $translation_set_slug ) {
		$project = GP::$project->by_path( $project_path );
		$locale  = GP_Locales::by_slug( $locale_slug );

		if ( ! $project || ! $locale ) {
			return $this->die_with_404();
		}

		if ( $this->invalid_nonce_and_redirect( 'import-translations_' . $project->id ) ) {
			return;
		}

		$translation_set = GP::$translation_set->by_project_id_slug_and_locale( $project->id, $translation_set_slug, $locale_slug );

		if ( ! $translation_set ) {
			return $this->die_with_404();
		}

		$can_import_current = $this->can( 'approve', 'translation-set', $translation_set->id );
		$can_import_waiting = $can_import_current || $this->can( 'import-waiting', 'translation-set', $translation_set->id );

		if ( ! $can_import_current && ! $can_import_waiting ) {
			$this->redirect_with_error( __( 'You are not allowed to do that!', 'glotpress' ) );
			return;
		}

		$import_status = gp_post( 'status', 'waiting' );

		$allowed_import_status = array();
		if ( $can_import_current ) {
			$allowed_import_status[] = 'current';
		}
		if ( $can_import_waiting ) {
			$allowed_import_status[] = 'waiting';
		}

		if ( ! in_array( $import_status, $allowed_import_status, true ) ) {
			$this->redirect_with_error( __( 'Invalid translation status.', 'glotpress' ) );
			return;
		}

		if ( ! is_uploaded_file( $_FILES['import-file']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$this->redirect_with_error( __( 'Error uploading the file.', 'glotpress' ) );
			return;
		}

		$format = gp_get_import_file_format( gp_post( 'format', 'po' ), $_FILES['import-file']['name'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( ! $format ) {
			$this->redirect_with_error( __( 'No such format.', 'glotpress' ) );
			return;
		}

		$translations = $format->read_translations_from_file( $_FILES['import-file']['tmp_name'], $project ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! $translations ) {
			$this->redirect_with_error( trim( __( 'Couldn&#8217;t load translations from file!', 'glotpress' ) . ' ' . $format->get_read_error_message() ) );
			return;
		}

		$translations_added = $translation_set->import( $translations, $import_status );
		$message            = sprintf(
			/* translators: %s: Translations count. */
			_n( '%s translation was added.', '%s translations were added.', $translations_added, 'glotpress' ),
			$translations_added
		);

		if ( $translations_added ) {
			$this->successes[] = $message;
		} else {
			$this->notices[] = $message;
		}

		$this->redirect( gp_url_project( $project, gp_url_join( $locale->slug, $translation_set->slug ) ) );
	}

	/**
	 * Exports translations for a translation set.
	 *
	 * @param string $project_path         The project path.
	 * @param string $locale_slug          The locale slug.
	 * @param string $translation_set_slug The translation set slug.
	 */
	public function export_translations_get( $project_path, $locale_slug, $translation_set_slug ) {
		$project = GP::$project->by_path( $project_path );
		$locale  = GP_Locales::by_slug( $locale_slug );

		if ( ! $project || ! $locale ) {
			return $this->die_with_404();
		}

		$translation_set = GP::$translation_set->by_project_id_slug_and_locale( $project->id, $translation_set_slug, $locale_slug );

		if ( ! $translation_set ) {
			return $this->die_with_404();
		}

		$get_format = gp_get( 'format', 'po' );

		// If for some reason we were passed in an array or object from the get parameters, don't use it.
		if ( ! is_string( $get_format ) ) {
			$get_format = 'po';
		}

		/** @var GP_Format|null $format */
		$format = gp_array_get( GP::$formats, $get_format, null );

		if ( ! $format ) {
			return $this->die_with_404();
		}

		/**
		 * Filter the locale in the file name of the translation set export.
		 *
		 * @since 1.0.0
		 *
		 * @param string    $slug   Slug of the locale.
		 * @param GP_Locale $locale The current locale.
		 */
		$export_locale = apply_filters( 'gp_export_locale', $locale->slug, $locale );
		$filename      = sprintf( $format->filename_pattern . '.' . $format->extension, str_replace( '/', '-', $project->path ), $export_locale );

		/**
		 * Filter the filename of the translation set export.
		 *
		 * @since 1.0.0
		 *
		 * @param string             $filename        Filename of the exported translation set.
		 * @param GP_Format          $format          Format of the export.
		 * @param GP_Locale          $locale          Locale of the export.
		 * @param GP_Project         $project         Project the translation set belongs to.
		 * @param GP_Translation_Set $translation_set The translation set to be exported.
		 */
		$filename = apply_filters( 'gp_export_translations_filename', $filename, $format, $locale, $project, $translation_set );

		$filters = (array) gp_get( 'filters', array() );
		$filters = array_filter( $filters, 'is_scalar' );

		$entries = GP::$translation->for_export( $project, $translation_set, $filters );

		if ( gp_has_translation_been_updated( $translation_set ) ) {
			$last_modified = gmdate( 'D, d M Y H:i:s', gp_gmt_strtotime( GP::$translation->last_modified( $translation_set ) ) ) . ' GMT';
			$this->headers_for_download( $filename, $last_modified );

			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped --
			echo $format->print_exported_file( $project, $locale, $translation_set, $entries );
		} else {
			// As has_translation_been_updated() compared against HTTP_IF_MODIFIED_SINCE here, send an appropriate header.
			$this->status_header( 304 );
		}
	}

	/**
	 * Displays the translations page.
	 *
	 * @param string $project_path         The project path.
	 * @param string $locale_slug          The locale slug.
	 * @param string $translation_set_slug The translation set slug.
	 */
	public function translations_get( $project_path, $locale_slug, $translation_set_slug ) {
		$project = GP::$project->by_path( $project_path );
		$locale  = GP_Locales::by_slug( $locale_slug );

		if ( ! $project || ! $locale ) {
			return $this->die_with_404();
		}

		$translation_set = GP::$translation_set->by_project_id_slug_and_locale( $project->id, $translation_set_slug, $locale_slug );

		if ( ! $translation_set ) {
			return $this->die_with_404();
		}

		$glossary = $this->get_extended_glossary( $translation_set, $project );

		$page    = gp_get( 'page', 1 );
		$page    = is_numeric( $page ) ? intval( $page ) : 1;
		$filters = (array) gp_get( 'filters', array() );
		$filters = array_filter( $filters, 'is_scalar' );
		$sort    = (array) gp_get( 'sort', array() );
		$sort    = array_filter( $sort, 'is_scalar' );

		// Kept apart from the requested sort, which the template uses to tell the current filter.
		$default_sort = get_user_option( 'gp_default_sort' );
		$query_sort   = is_array( $default_sort ) ? $sort + $default_sort : $sort;

		if ( 'random' === gp_array_get( $query_sort, 'by' ) ) {
			add_filter( 'gp_pagination', '__return_null' );
		}

		$per_page = (int) get_user_option( 'gp_per_page' );
		if ( 0 === $per_page ) {
			$per_page = GP::$translation->per_page;
		} else {
			GP::$translation->per_page = $per_page;
		}

		if ( ! is_array( $filters ) ) {
			$filters = array();
		}

		if ( ! is_array( $sort ) ) {
			$sort = array();
		}

		$translations             = GP::$translation->for_translation( $project, $translation_set, $page, $filters, $query_sort );
		$total_translations_count = GP::$translation->found_rows;
		if ( ! $this->api ) {
			$translations = GP::$translation->add_related_translations( $translations, $translation_set );
		}

		$can_edit            = $this->can( 'edit', 'translation-set', $translation_set->id );
		$can_write           = $this->can( 'write', 'project', $project->id );
		$can_approve         = $this->can( 'approve', 'translation-set', $translation_set->id );
		$can_import_current  = $can_approve;
		$can_import_waiting  = $can_approve || $this->can( 'import-waiting', 'translation-set', $translation_set->id );
		$url                 = gp_url_project( $project, gp_url_join( $locale->slug, $translation_set->slug ) );
		$set_priority_url    = gp_url( '/originals/%original-id%/set_priority' );
		$discard_warning_url = gp_url_project( $project, gp_url_join( $locale->slug, $translation_set->slug, '-discard-warning' ) );
		$set_status_url      = gp_url_project( $project, gp_url_join( $locale->slug, $translation_set->slug, '-set-status' ) );
		$bulk_action         = gp_url_join( $url, '-bulk' );
		$word_count_type     = $locale->word_count_type;

		// Approvers filtering by a user can reject all of that user's waiting translations at once.
		$filtered_user         = false;
		$filtered_user_waiting = 0;
		if ( $can_approve && ! $this->api && gp_array_get( $filters, 'user_login' ) ) {
			$filtered_user = get_user_by( 'login', $filters['user_login'] );
		}
		if ( $filtered_user ) {
			list( , $filtered_user_waiting ) = $this->get_waiting_translations_by_user( $project, $translation_set, $filtered_user, 1 );
		}
		$reject_waiting_by_user_action = gp_url_join( $url, '-reject-waiting-by-user' );

		// Add action to use different font for translations.
		add_action(
			'gp_head',
			function () use ( $locale ) {
				return gp_preferred_sans_serif_style_tag( $locale );
			}
		);

		$this->tmpl( 'translations', get_defined_vars() );
	}

	/**
	 * Handles the translations POST request.
	 *
	 * @param string $project_path         The project path.
	 * @param string $locale_slug          The locale slug.
	 * @param string $translation_set_slug The translation set slug.
	 */
	public function translations_post( $project_path, $locale_slug, $translation_set_slug ) {
		$project = GP::$project->by_path( $project_path );
		$locale  = GP_Locales::by_slug( $locale_slug );

		if ( ! $project || ! $locale ) {
			return $this->die_with_404();
		}

		$original_id = gp_post( 'original_id' );

		if ( ! $this->verify_nonce( 'add-translation_' . $original_id ) ) {
			return $this->die_with_error( __( 'An error has occurred. Please try again.', 'glotpress' ), 403 );
		}

		$authorized_original_id = (int) $original_id;

		$translation_set = GP::$translation_set->by_project_id_slug_and_locale( $project->id, $translation_set_slug, $locale_slug );

		if ( ! $translation_set ) {
			return $this->die_with_404();
		}

		$this->can_or_forbidden( 'edit', 'translation-set', $translation_set->id );

		$glossary = $this->get_extended_glossary( $translation_set, $project );

		$can_write = $this->can( 'write', 'project', $project->id );

		$output = array();
		foreach ( gp_post( 'translation', array() ) as $original_id => $translations ) {
			// The nonce covers a single original, which is the only one this request may write to.
			if ( (int) $original_id !== $authorized_original_id ) {
				continue;
			}

			$original = GP::$original->get( $original_id );

			if ( ! $this->original_belongs_to_project( $original, $project ) ) {
				continue;
			}

			// Hidden originals are left out of the listings of users without write permission.
			if ( (int) $original->priority <= -2 && ! $can_write ) {
				continue;
			}

			$data                       = compact( 'original_id' );
			$data['user_id']            = get_current_user_id();
			$data['translation_set_id'] = $translation_set->id;

			// Reduce range by one since we're starting at 0, see GH#516.
			foreach ( range( 0, GP::$translation->get_static( 'number_of_plural_translations' ) - 1 ) as $i ) {
				if ( isset( $translations[ $i ] ) ) {
					$data[ "translation_$i" ] = $translations[ $i ];
				}
			}

			$data['status'] = 'waiting';

			// Only waiting is taken from the request, so it can't approve a translation.
			$can_approve_set = $this->can( 'approve', 'translation-set', $translation_set->id ) || $can_write;
			$set_status      = $can_approve_set && 'waiting' !== gp_post( 'status' ) ? 'current' : 'waiting';

			$data['warnings'] = GP::$translation_warnings->check( $original->singular, $original->plural, $translations, $locale, $original );
			$errors           = GP::$translation_errors->check( $original, $translations, $locale );
			if ( $errors ) {
				return $this->die_with_error( $this->translation_errors_list( gp_array_flatten( $errors ) ), 403 );
			}

			$existing_translations = GP::$translation->for_translation(
				$project,
				$translation_set,
				'no-limit',
				array(
					'original_id' => $original_id,
					'status'      => 'current_or_waiting_or_fuzzy',
				),
				array()
			);

			$opened_id = (int) gp_post( 'translation_id' );
			$opened    = null;
			$identical = array();
			foreach ( $existing_translations as $e ) {
				if ( array_pad( $translations, $locale->nplurals, null ) == $e->translations ) {
					$identical[ $e->translation_status ] = true;
					if ( (int) $e->id === $opened_id ) {
						$opened = $e;
					}
				}
			}

			$translation = null;
			if ( $identical ) {
				// Saving the opened suggestion unchanged approves it like the approve button, which keeps its translator as the author.
				if ( 'current' === $set_status && $opened && ! isset( $identical['current'] ) ) {
					$existing = GP::$translation->get( $opened->id );
					if ( $existing && $existing->can_set_status( 'current' ) ) {
						$translation = $existing;
					}
				}

				if ( ! $translation ) {
					if ( isset( $identical['current'] ) ) {
						$message = __( 'Identical current translation already exists.', 'glotpress' );
					} elseif ( isset( $identical['waiting'] ) ) {
						$message = __( 'Identical waiting translation already exists.', 'glotpress' );
					} else {
						$message = __( 'Identical fuzzy translation already exists.', 'glotpress' );
					}

					return $this->die_with_error( $message, 200 );
				}
			}

			if ( $translation ) {
				if ( ! $translation->set_status( $set_status ) ) {
					return $this->die_with_error( __( 'Error in saving the translation!', 'glotpress' ) );
				}
			} else {
				$this->validate_not_rejected_or_changesrequested( $translation_set, $original_id, $translations, $set_status );

				$translation = GP::$translation->create( $data );

				if ( ! $translation ) {
					return $this->die_with_error( __( 'Error in saving the translation!', 'glotpress' ) );
				}

				if ( ! $translation->validate() ) {
					$translation->delete();

					return $this->die_with_error( $this->error_messages_html( $translation->errors ), 200 );
				}

				$translation->set_status( $set_status );
			}

			$translations = GP::$translation->for_translation( $project, $translation_set, 'no-limit', array( 'translation_id' => $translation->id ), array() );
			$translations = GP::$translation->add_related_translations( $translations, $translation_set );

			if ( ! empty( $translations ) ) {
				$translation = $translations[0];

				$can_edit                = $this->can( 'edit', 'translation-set', $translation_set->id );
				$can_write               = $this->can( 'write', 'project', $project->id );
				$can_approve             = $this->can( 'approve', 'translation-set', $translation_set->id );
				$can_approve_translation = $this->can( 'approve', 'translation', $translation->id, array( 'translation' => $translation ) );

				$output[ $original_id ] = gp_tmpl_get_output( 'translation-row', get_defined_vars() );
			} else {
				$output[ $original_id ] = false;
			}
		}
		$this->send_filter_counts_header( $translation_set );

		echo wp_json_encode( $output );
	}

	/**
	 * Handles the bulk actions POST request.
	 *
	 * @param string $project_path         The project path.
	 * @param string $locale_slug          The locale slug.
	 * @param string $translation_set_slug The translation set slug.
	 */
	public function bulk_post( $project_path, $locale_slug, $translation_set_slug ) {
		$project = GP::$project->by_path( $project_path );
		$locale  = GP_Locales::by_slug( $locale_slug );

		if ( ! $project || ! $locale ) {
			return $this->die_with_404();
		}

		$translation_set = GP::$translation_set->by_project_id_slug_and_locale( $project->id, $translation_set_slug, $locale_slug );

		if ( ! $translation_set ) {
			return $this->die_with_404();
		}

		if ( $this->invalid_nonce_and_redirect( 'bulk-actions' ) ) {
			return;
		}

		$bulk            = gp_post( 'bulk' );
		$bulk_status     = $this->bulk_action_status( (string) gp_array_get( $bulk, 'action' ) );
		$can_approve_set = $this->can( 'approve', 'translation-set', $translation_set->id );

		// Without approval rights for the set, only status changes the user may also make one by one are allowed.
		if ( ! $can_approve_set && ( ! $bulk_status || ! is_user_logged_in() ) ) {
			$this->redirect_with_error( __( 'You are not allowed to do that!', 'glotpress' ) );
			return;
		}

		$bulk['row-ids'] = array_filter( explode( ',', $bulk['row-ids'] ) );

		$forbidden = 0;

		// Drop rows outside the authorized project/set before any action runs, so neither the built-in handlers nor custom actions on the hook below can touch another set's data.
		$bulk['row-ids'] = $this->filter_bulk_row_ids_for_set(
			$bulk['row-ids'],
			$project,
			$translation_set,
			$can_approve_set ? null : function ( $translation ) use ( $bulk_status, &$forbidden ) {
				if ( $this->can_set_translation_status( $translation, $bulk_status ) ) {
					return true;
				}

				++$forbidden;
				return false;
			}
		);

		if ( ! empty( $bulk['row-ids'] ) ) {
			switch ( $bulk['action'] ) {
				case 'approve':
				case 'reject':
				case 'changesrequested':
					$this->_bulk_approve( $bulk );
					break;
				case 'fuzzy':
					$this->_bulk_fuzzy( $bulk );
					break;
				case 'copy-original':
					$this->_bulk_copy_original( $project, $translation_set, $bulk );
					break;
				case 'set-priority':
					$this->_bulk_set_priority( $project, $bulk );
			}

			/**
			 * Bulk action for translation set allows handling of custom actions.
			 *
			 * @since 1.0.0
			 * @since 4.2.0 Also fires for users who cannot approve the set, with `row-ids`
			 *              limited to the translations whose status they may change.
			 *
			 * @param GP_Project         $project         The current project.
			 * @param GP_Locale          $locale          The current locale.
			 * @param GP_Translation_Set $translation_set The current translation set.
			 * @param array              $bulk            {
			 *     The bulk action data, read from the POST.
			 *
			 *     @type string $action      Action value chosen from the drop down menu.
			 *     @type string $priority    The selected value from the priority drop down menu.
			 *     @type string $redirect_to The URL that after the bulk actions are executed the
			 *                               browser is redirected to.
			 *     @type array  $row-ids     An array of strings of row IDs.
			 * }
			 */
			do_action( 'gp_translation_set_bulk_action_post', $project, $locale, $translation_set, $bulk );
		} elseif ( ! $forbidden ) {
			$this->errors[] = __( 'No translations were supplied.', 'glotpress' );
		}

		if ( $forbidden ) {
			$this->errors[] = sprintf(
				/* translators: %d: Translations count. */
				_n( '%d translation was skipped because you are not allowed to change its status.', '%d translations were skipped because you are not allowed to change their status.', $forbidden, 'glotpress' ),
				$forbidden
			);
		}

		$bulk['redirect_to'] = esc_url_raw( $bulk['redirect_to'] );
		$this->redirect( $bulk['redirect_to'] );
	}

	/**
	 * Maps a bulk action to the translation status it sets.
	 *
	 * @since 4.2.0
	 *
	 * @param string $action The bulk action.
	 * @return string|null The translation status, null if the action does not set one.
	 */
	private function bulk_action_status( $action ) {
		$statuses = array(
			'approve'          => 'current',
			'reject'           => 'rejected',
			'changesrequested' => 'changesrequested',
			'fuzzy'            => 'fuzzy',
		);

		return gp_array_get( $statuses, $action, null );
	}

	/**
	 * Filters client-supplied bulk-action row IDs down to those belonging to the authorized project and set.
	 *
	 * Row IDs have the form "<original_id>-<translation_id>". A request is authorized for a single
	 * project/set, so rows whose original is in another project, or whose translation is in another
	 * set, are dropped before any action runs.
	 *
	 * @param string[]           $row_ids         The client-supplied row IDs.
	 * @param GP_Project         $project         The authorized project.
	 * @param GP_Translation_Set $translation_set The authorized translation set.
	 * @param callable|null      $can_change      Optional. Receives each row's translation and returns
	 *                                            whether the user may change it. Default null.
	 * @return string[] The row IDs that belong to the project and set.
	 */
	private function filter_bulk_row_ids_for_set( $row_ids, $project, $translation_set, $can_change = null ) {
		return array_values(
			array_filter(
				$row_ids,
				function ( $row_id ) use ( $project, $translation_set, $can_change ) {
					$parts          = explode( '-', $row_id );
					$original_id    = (int) gp_array_get( $parts, 0 );
					$translation_id = (int) gp_array_get( $parts, 1 );

					$original = GP::$original->get( $original_id );
					if ( ! $this->original_belongs_to_project( $original, $project ) ) {
						return false;
					}

					if ( $translation_id ) {
						$translation = GP::$translation->get( $translation_id );
						if ( ! $translation
							|| (int) $translation->translation_set_id !== (int) $translation_set->id
							|| (int) $translation->original_id !== $original_id ) {
							return false;
						}

						return ! $can_change || $can_change( $translation );
					}

					// Untranslated rows have no status to change.
					return ! $can_change;
				}
			)
		);
	}

	/**
	 * Whether an original exists and belongs to a project.
	 *
	 * @param GP_Original|false $original The original to check.
	 * @param GP_Project        $project  The project it must belong to.
	 * @return bool
	 */
	private function original_belongs_to_project( $original, $project ) {
		return $original && (int) $original->project_id === (int) $project->id;
	}

	/**
	 * Processes the bulk action to approve, reject or request changes for translations.
	 *
	 * @param array $bulk The bulk data to process.
	 */
	private function _bulk_approve( $bulk ) {

		$action = $bulk['action'];

		$ok      = 0;
		$error   = 0;
		$refused = 0;
		switch ( $action ) {
			case 'approve':
				$new_status = 'current';
				break;
			case 'reject':
				$new_status = 'rejected';
				break;
			case 'changesrequested':
				$new_status = 'changesrequested';
				break;
		}
		foreach ( $bulk['row-ids'] as $row_id ) {
			$translation_id = gp_array_get( explode( '-', $row_id ), 1 );
			$translation    = GP::$translation->get( $translation_id );
			if ( ! $translation ) {
				continue;
			}
			if ( $translation->set_status( $new_status ) ) {
				++$ok;
			} elseif ( $translation->errors ) {
				++$refused;
			} else {
				++$error;
			}
		}

		if ( 0 === $error && ( $ok > 0 || 0 === $refused ) ) {
			switch ( $action ) {
				case 'approve':
					$message = sprintf(
					/* translators: %d: Translations count. */
						_n( '%d translation was approved.', '%d translations were approved.', $ok, 'glotpress' ),
						$ok
					);
					break;
				case 'reject':
					$message = sprintf(
					/* translators: %d: Translations count. */
						_n( '%d translation was rejected.', '%d translations were rejected.', $ok, 'glotpress' ),
						$ok
					);
					break;
				case 'changesrequested':
					$message = sprintf(
					/* translators: %d: Translations count. */
						_n( '%d translation has changes requested.', '%d translations have changes requested.', $ok, 'glotpress' ),
						$ok
					);
					break;
			}

			if ( $ok ) {
				$this->successes[] = $message;
			} else {
				$this->notices[] = $message;
			}
		} elseif ( $ok > 0 ) {
			switch ( $action ) {
				case 'approve':
					$message = sprintf(
						/* translators: %s: Translations count. */
						_n( 'Error with approving %s translation.', 'Error with approving %s translations.', $error, 'glotpress' ),
						$error
					);
					break;
				case 'reject':
					$message = sprintf(
					/* translators: %s: Translations count. */
						_n( 'Error with rejecting %s translation.', 'Error with rejecting %s translations.', $error, 'glotpress' ),
						$error
					);
					break;
				case 'changesrequested':
					$message = sprintf(
					/* translators: %s: Translations count. */
						_n( 'Error with requesting changes in %s translation.', 'Error with requesting changes in %s translations.', $error, 'glotpress' ),
						$error
					);
					break;
			}
				$message .= ' ';
			switch ( $action ) {
				case 'approve':
					$message .= sprintf(
					/* translators: %s: Translations count. */
						_n( 'The remaining %s translation was approved successfully.', 'The remaining %s translations were approved successfully.', $ok, 'glotpress' ),
						$ok
					);
					break;
				case 'reject':
					$message .= sprintf(
					/* translators: %s: Translations count. */
						_n( 'The remaining %s translation was rejected successfully.', 'The remaining %s translations were rejected successfully.', $ok, 'glotpress' ),
						$ok
					);
					break;
				case 'changesrequested':
					$message .= sprintf(
					/* translators: %s: Translations count. */
						_n( 'The remaining %s translation was successfully requested for changes.', 'The remaining %s translations were successfully requested for changes.', $ok, 'glotpress' ),
						$ok
					);
					break;
			}
				$this->errors[] = $message;
		} elseif ( $error > 0 ) {
			switch ( $action ) {
				case 'approve':
					$this->errors[] = sprintf(
					/* translators: %s: Translations count. */
						_n( 'Error with approving %s translation.', 'Error with approving all %s translations.', $error, 'glotpress' ),
						$error
					);
					break;
				case 'reject':
					$this->errors[] = sprintf(
					/* translators: %s: Translations count. */
						_n( 'Error with rejecting %s translation.', 'Error with rejecting all %s translations.', $error, 'glotpress' ),
						$error
					);
					break;
				case 'changesrequested':
					$this->errors[] = sprintf(
					/* translators: %s: Translations count. */
						_n( 'Error with requesting changes in %s translation.', 'Error with requesting changes in %s translations.', $error, 'glotpress' ),
						$error
					);
					break;
			}
		}

		if ( $refused ) {
			$this->errors[] = sprintf(
				/* translators: %d: Translations count. */
				_n( '%d translation was not approved because it has translation errors.', '%d translations were not approved because they have translation errors.', $refused, 'glotpress' ),
				$refused
			);
		}
	}

	/**
	 * Processes the bulk action to set translations to fuzzy.
	 *
	 * @since 2.3.0
	 *
	 * @param array $bulk The bulk data to process.
	 */
	private function _bulk_fuzzy( $bulk ) {
		$ok    = 0;
		$error = 0;

		foreach ( $bulk['row-ids'] as $row_id ) {
			$translation_id = gp_array_get( explode( '-', $row_id ), 1 );
			$translation    = GP::$translation->get( $translation_id );

			if ( ! $translation ) {
				continue;
			}

			if ( $translation->set_status( 'fuzzy' ) ) {
				++$ok;
			} else {
				++$error;
			}
		}

		if ( 0 === $error ) {
			$message = sprintf(
				/* translators: %d: Translations count. */
				_n( '%d translation was marked as fuzzy.', '%d translations were marked as fuzzy.', $ok, 'glotpress' ),
				$ok
			);

			if ( $ok ) {
				$this->successes[] = $message;
			} else {
				$this->notices[] = $message;
			}
		} elseif ( $ok > 0 ) {
				$message = sprintf(
					/* translators: %d: Translations count. */
					_n( 'Error with marking %d translation as fuzzy.', 'Error with marking %d translations as fuzzy.', $error, 'glotpress' ),
					$error
				);
				$message .= ' ';
				$message .= sprintf(
					/* translators: %d: Translations count. */
					_n( 'The remaining %d translation was marked as fuzzy successfully.', 'The remaining %d translations were marked as fuzzy successfully.', $ok, 'glotpress' ),
					$ok
				);

				$this->errors[] = $message;
		} else {
			$this->errors[] = sprintf(
				/* translators: %d: Translations count. */
				_n( 'Error with marking %d translation as fuzzy.', 'Error with marking all %d translation as fuzzy.', $error, 'glotpress' ),
				$error
			);
		}
	}

	/**
	 * Processes the bulk action to add the original as current translation of untranslated originals.
	 *
	 * Originals with a current or an open translation are skipped, as approving the copy would set
	 * those to old.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Project         $project         The current project.
	 * @param GP_Translation_Set $translation_set The current translation set.
	 * @param array              $bulk            The bulk data to process.
	 */
	private function _bulk_copy_original( $project, $translation_set, $bulk ) {
		$locale       = GP_Locales::by_slug( $translation_set->locale );
		$can_write    = $this->can( 'write', 'project', $project->id );
		$original_ids = array_map(
			function ( $row_id ) {
				return (int) gp_array_get( explode( '-', $row_id ), 0 );
			},
			$bulk['row-ids']
		);
		$translated   = wp_list_pluck(
			GP::$translation->find_many(
				array(
					'original_id'        => $original_ids,
					'translation_set_id' => $translation_set->id,
					'status'             => array( 'current', 'waiting', 'fuzzy', 'changesrequested' ),
				)
			),
			'original_id',
			'original_id'
		);
		$originals    = GP::$original->find_many(
			array(
				'id'     => $original_ids,
				'status' => '+active',
			)
		);
		$copied       = 0;
		$suggested    = 0;
		$skipped      = 0;
		$failed       = 0;

		foreach ( $originals as $original ) {
			if ( isset( $translated[ $original->id ] ) ) {
				++$skipped;
				continue;
			}

			// Hidden originals are left out of the listings of users without write permission.
			if ( (int) $original->priority <= -2 && ! $can_write ) {
				continue;
			}

			// Like the copy button of the editor, the first form gets the singular and all others the plural.
			$translations = array( $original->singular );
			if ( null !== $original->plural ) {
				$translations = array_pad( $translations, $locale->nplurals, $original->plural );
			}

			if ( GP::$translation_errors->check( $original, $translations, $locale ) ) {
				++$failed;
				continue;
			}

			$data = array(
				'original_id'        => $original->id,
				'translation_set_id' => $translation_set->id,
				'user_id'            => get_current_user_id(),
				'status'             => 'waiting',
				'warnings'           => GP::$translation_warnings->check( $original->singular, $original->plural, $translations, $locale, $original ),
			);
			foreach ( $translations as $index => $form ) {
				$data[ "translation_$index" ] = $form;
			}

			$translation = GP::$translation->create( $data );
			if ( ! $translation || ! $translation->validate() ) {
				if ( $translation ) {
					$translation->delete();
				}
				++$failed;
				continue;
			}

			// Like a translation saved in the editor, a copy that can't be approved stays a suggestion.
			if ( $translation->set_status( 'current' ) ) {
				++$copied;
			} else {
				++$suggested;
			}
		}

		$notices = array();
		if ( $copied ) {
			$notices[] = sprintf(
				/* translators: %d: Translations count. */
				_n( '%d translation was copied from the original.', '%d translations were copied from the original.', $copied, 'glotpress' ),
				$copied
			);
		}

		if ( $suggested ) {
			$notices[] = sprintf(
				/* translators: %d: Translations count. */
				_n( '%d translation was copied from the original as suggestion, as it could not be approved.', '%d translations were copied from the original as suggestions, as they could not be approved.', $suggested, 'glotpress' ),
				$suggested
			);
		}

		if ( $skipped ) {
			$notices[] = sprintf(
				/* translators: %d: Strings count. */
				_n( '%d string was skipped because it already has a translation.', '%d strings were skipped because they already have a translation.', $skipped, 'glotpress' ),
				$skipped
			);
		}

		// Notices reach the next page through a single cookie, which keeps only the last one.
		if ( $notices ) {
			$this->notices[] = implode( ' ', $notices );
		}

		if ( $failed ) {
			$this->errors[] = sprintf(
				/* translators: %d: Strings count. */
				_n( 'Error with copying the original of %d string.', 'Error with copying the originals of %d strings.', $failed, 'glotpress' ),
				$failed
			);
		}
	}

	/**
	 * Processes the bulk action to set priority for originals.
	 *
	 * @param GP_Project $project The current project.
	 * @param array      $bulk    The bulk data to process.
	 */
	private function _bulk_set_priority( $project, $bulk ) {

		if ( $this->cannot_and_redirect( 'write', 'project', $project->id ) ) {
			return;
		}

		$priorities = GP::$original->get_static( 'priorities' );
		if ( ! is_scalar( $bulk['priority'] ) || ! isset( $priorities[ $bulk['priority'] ] ) ) {
			$this->errors[] = __( 'Invalid priority value!', 'glotpress' );
			return;
		}

		$ok    = 0;
		$error = 0;
		foreach ( $bulk['row-ids'] as $row_id ) {
			$original_id = gp_array_get( explode( '-', $row_id ), 0 );
			$original    = GP::$original->get( $original_id );

			if ( ! $original ) {
				continue;
			}

			$original->priority = $bulk['priority'];

			if ( ! $original->validate() || ! $original->save() ) {
				++$error;
			} else {
				++$ok;
			}
		}

		if ( 0 === $error ) {
			$message = sprintf(
				/* translators: %d: Originals count. */
				_n( 'Priority of %d original was modified.', 'Priority of %d originals were modified.', $ok, 'glotpress' ),
				$ok
			);

			if ( $ok ) {
				$this->successes[] = $message;
			} else {
				$this->notices[] = $message;
			}
		} elseif ( $ok > 0 ) {
				$message = sprintf(
					/* translators: %d: Originals count. */
					_n( 'Error modifying priority of %d original.', 'Error modifying priority of %d originals.', $error, 'glotpress' ),
					$error
				);
				$message .= sprintf(
					/* translators: %d: Originals count. */
					_n( 'The remaining %d original was modified successfully.', 'The remaining %d originals were modified successfully.', $ok, 'glotpress' ),
					$ok
				);

				$this->errors[] = $message;
		} else {
			$this->errors[] = sprintf(
				/* translators: %d: Originals count. */
				_n( 'Error modifying priority of %d original.', 'Error modifying priority of all %d originals.', $error, 'glotpress' ),
				$error
			);
		}
	}

	/**
	 * Discards a warning for a translation.
	 *
	 * @param string $project_path         The path of the project.
	 * @param string $locale_slug          The locale slug.
	 * @param string $translation_set_slug The slug of the translation set.
	 */
	public function discard_warning( $project_path, $locale_slug, $translation_set_slug ) {
		$index = gp_post( 'index' );
		$key   = gp_post( 'key' );

		if ( ! $this->verify_nonce( 'discard-warning_' . $index . $key ) ) {
			return $this->die_with_error( __( 'An error has occurred. Please try again.', 'glotpress' ), 403 );
		}

		return $this->edit_single_translation( $project_path, $locale_slug, $translation_set_slug, array( $this, 'discard_warning_edit_function' ) );
	}

	/**
	 * Sets the status for a translation.
	 *
	 * @param string $project_path         The path of the project.
	 * @param string $locale_slug          The locale slug.
	 * @param string $translation_set_slug The slug of the translation set.
	 */
	public function set_status( $project_path, $locale_slug, $translation_set_slug ) {
		$status         = gp_post( 'status' );
		$translation_id = gp_post( 'translation_id' );

		if ( ! $this->verify_nonce( 'update-translation-status-' . $status . '_' . $translation_id ) ) {
			return $this->die_with_error( __( 'An error has occurred. Please try again.', 'glotpress' ), 403 );
		}

		return $this->edit_single_translation( $project_path, $locale_slug, $translation_set_slug, array( $this, 'set_status_edit_function' ) );
	}

	/**
	 * Rejects all waiting translations of one user in a translation set.
	 *
	 * Unlike the bulk actions, this is not limited to the translations shown on the current page.
	 *
	 * @since 4.2.0
	 *
	 * @param string $project_path         The project path.
	 * @param string $locale_slug          The locale slug.
	 * @param string $translation_set_slug The translation set slug.
	 */
	public function reject_waiting_by_user_post( $project_path, $locale_slug, $translation_set_slug ) {
		$project = GP::$project->by_path( $project_path );
		$locale  = GP_Locales::by_slug( $locale_slug );

		if ( ! $project || ! $locale ) {
			return $this->die_with_404();
		}

		$translation_set = GP::$translation_set->by_project_id_slug_and_locale( $project->id, $translation_set_slug, $locale_slug );

		if ( ! $translation_set ) {
			return $this->die_with_404();
		}

		if ( $this->invalid_nonce_and_redirect( 'reject-waiting-by-user' ) ) {
			return;
		}

		if ( $this->cannot_and_redirect( 'approve', 'translation-set', $translation_set->id ) ) {
			return;
		}

		$user_login = gp_post( 'user_login' );
		$user       = is_string( $user_login ) ? get_user_by( 'login', $user_login ) : false;

		if ( ! $user ) {
			$this->redirect_with_error( __( 'The user does not exist.', 'glotpress' ) );
			return;
		}

		// One batch per request keeps a large set within the time limit; the next request continues.
		list( $rows, $waiting ) = $this->get_waiting_translations_by_user( $project, $translation_set, $user, 1000 );

		$translations = array();
		if ( $rows ) {
			$translations = GP::$translation->many(
				'SELECT * FROM ' . GP::$translation->table . " WHERE status = 'waiting' AND id IN (" . implode( ',', array_map( 'intval', wp_list_pluck( $rows, 'id' ) ) ) . ')'
			);
		}

		$rejected = 0;
		foreach ( $translations as $translation ) {
			if ( $translation->set_status( 'rejected' ) ) {
				++$rejected;
			}
		}

		$this->successes[] = sprintf(
			/* translators: 1: Translations count, 2: User login. */
			_n( '%1$d waiting translation by %2$s was rejected.', '%1$d waiting translations by %2$s were rejected.', $rejected, 'glotpress' ),
			$rejected,
			$user->user_login
		);

		$not_rejected = count( $translations ) - $rejected;
		if ( $not_rejected ) {
			$this->errors[] = sprintf(
				/* translators: %d: Translations count. */
				_n( '%d translation could not be rejected.', '%d translations could not be rejected.', $not_rejected, 'glotpress' ),
				$not_rejected
			);
		}

		$still_waiting = $waiting - $rejected;
		if ( $still_waiting > 0 ) {
			$this->notices[] = sprintf(
				/* translators: %d: Translations count. */
				_n( '%d more translation is still waiting. Use Reject all waiting again to continue.', '%d more translations are still waiting. Use Reject all waiting again to continue.', $still_waiting, 'glotpress' ),
				$still_waiting
			);
		}

		$this->redirect();
	}

	/**
	 * Gets one user's waiting translations in a translation set, as the translations list shows them.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Project         $project         The project.
	 * @param GP_Translation_Set $translation_set The translation set.
	 * @param WP_User            $user            The user.
	 * @param int                $per_page        How many translations to return.
	 * @return array {
	 *     @type object[] $0 Up to `$per_page` rows from GP_Translation::for_translation().
	 *     @type int      $1 The number of all matching translations.
	 * }
	 */
	private function get_waiting_translations_by_user( $project, $translation_set, $user, $per_page ) {
		$previous_per_page         = GP::$translation->per_page;
		GP::$translation->per_page = $per_page;

		$rows = GP::$translation->for_translation(
			$project,
			$translation_set,
			1,
			array(
				'user_login' => $user->user_login,
				'status'     => 'waiting',
			)
		);

		$total = (int) GP::$translation->found_rows;

		GP::$translation->per_page = $previous_per_page;

		return array( $rows, $total );
	}

	/**
	 * Edits a single translation.
	 *
	 * @since 1.0.0
	 *
	 * @param string   $project_path         The path of the project.
	 * @param string   $locale_slug          The locale slug.
	 * @param string   $translation_set_slug The slug of the translation set.
	 * @param callable $edit_function        The edit function to call on the translation.
	 */
	private function edit_single_translation( $project_path, $locale_slug, $translation_set_slug, $edit_function ) {
		$project = GP::$project->by_path( $project_path );
		$locale  = GP_Locales::by_slug( $locale_slug );

		if ( ! $project || ! $locale ) {
			return $this->die_with_404();
		}

		$translation_set = GP::$translation_set->by_project_id_slug_and_locale( $project->id, $translation_set_slug, $locale_slug );

		if ( ! $translation_set ) {
			return $this->die_with_404();
		}

		$glossary = $this->get_extended_glossary( $translation_set, $project );

		$translation = GP::$translation->get( gp_post( 'translation_id' ) );

		if ( ! $translation ) {
			return $this->die_with_error( esc_html__( 'Translation doesn&#8217;t exist!', 'glotpress' ), 404, esc_html__( 'Not Found', 'glotpress' ), '404' );
		}

		$this->can_approve_translation_or_forbidden( $translation );

		$edit_function( $project, $locale, $translation_set, $translation );

		$translations = GP::$translation->for_translation(
			$project,
			$translation_set,
			'no-limit',
			array(
				'translation_id' => $translation->id,
				'status'         => 'either',
			),
			array()
		);
		$translations = GP::$translation->add_related_translations( $translations, $translation_set );
		if ( ! empty( $translations ) ) {
			$translation = $translations[0];

			$can_edit                = $this->can( 'edit', 'translation-set', $translation_set->id );
			$can_write               = $this->can( 'write', 'project', $project->id );
			$can_approve             = $this->can( 'approve', 'translation-set', $translation_set->id );
			$can_approve_translation = $this->can( 'approve', 'translation', $translation->id, array( 'translation' => $translation ) );

			$this->send_filter_counts_header( $translation_set );

			$this->tmpl( 'translation-row', get_defined_vars() );
		} else {
			return $this->die_with_error( __( 'Error in retrieving translation!', 'glotpress' ) );
		}
	}

	/**
	 * Discard a warning.
	 *
	 * @since 1.0.0
	 *
	 * @param GP_Project         $project         The project.
	 * @param GP_Locale          $locale          The GlotPress locale.
	 * @param GP_Translation_Set $translation_set The translation set.
	 * @param GP_Translation     $translation     The translation object.
	 */
	private function discard_warning_edit_function( $project, $locale, $translation_set, $translation ) {
		if ( ! isset( $translation->warnings[ gp_post( 'index' ) ][ gp_post( 'key' ) ] ) ) {
			return $this->die_with_error( esc_html__( 'The warning doesn&#8217;t exist!', 'glotpress' ), 404, esc_html__( 'Not Found', 'glotpress' ), '404' );
		}

		$warning = array(
			'project_id'      => $project->id,
			'translation_set' => $translation_set->id,
			'translation'     => $translation->id,
			'warning'         => gp_post( 'key' ),
			'user'            => get_current_user_id(),
		);

		/**
		 * Fires before a warning gets discarded.
		 *
		 * @since 1.0.0
		 *
		 * @param array $warning {
		 *     @type string $project_id      ID of the project.
		 *     @type string $translation_set ID of the translation set.
		 *     @type string $translation     ID of the translation.
		 *     @type string $warning         The warning key.
		 *     @type int    $user            Current user's ID.
		 * }
		 */
		do_action_ref_array( 'gp_warning_discarded', $warning );

		unset( $translation->warnings[ gp_post( 'index' ) ][ gp_post( 'key' ) ] );
		if ( empty( $translation->warnings[ gp_post( 'index' ) ] ) ) {
			unset( $translation->warnings[ gp_post( 'index' ) ] );
		}

		$res = $translation->save();

		if ( false === $res || null === $res ) {
			return $this->die_with_error( __( 'Error in saving the translation!', 'glotpress' ) );
		}
	}

	/**
	 * Sets the status of a translation.
	 *
	 * @param GP_Project         $project         The project.
	 * @param GP_Locale          $locale          The GlotPress locale.
	 * @param GP_Translation_Set $translation_set The translation set.
	 * @param GP_Translation     $translation     The translation object.
	 */
	private function set_status_edit_function( $project, $locale, $translation_set, $translation ) {
		$res = $translation->set_status( gp_post( 'status' ) );

		if ( ! $res ) {
			if ( $translation->errors ) {
				return $this->die_with_error( $this->translation_errors_list( $translation->errors ), 403 );
			}

			return $this->die_with_error( __( 'Error in saving the translation status!', 'glotpress' ) );
		}
	}

	/**
	 * Sends the counts of the status filters, so the editor can update them after a change.
	 *
	 * The editor cannot work them out itself, because they depend on the other
	 * translations of an original, which the page does not show.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Translation_Set $translation_set The translation set.
	 */
	private function send_filter_counts_header( $translation_set ) {
		// A hook may have loaded the counts before the change.
		$translation_set->update_status_breakdown();

		// Some locales use an HTML entity as the thousands separator, the editor sets the counts as text.
		$format = static function ( $count ) {
			return html_entity_decode( number_format_i18n( $count ), ENT_QUOTES, 'UTF-8' );
		};

		$counts = array(
			'translated'       => $format( $translation_set->current_count() ),
			'untranslated'     => $format( $translation_set->untranslated_count() ),
			'waiting'          => $format( $translation_set->waiting_count() ),
			'changesrequested' => $format( $translation_set->changesrequested_count() ),
			'fuzzy'            => $format( $translation_set->fuzzy_count() ),
			'warnings'         => $format( $translation_set->warnings_count() ),
		);

		$this->header( 'X-GlotPress-Filter-Counts: ' . wp_json_encode( $counts ) );
	}

	/**
	 * Builds the HTML of translation error messages for an error response.
	 *
	 * @since 4.2.0
	 *
	 * @param string[] $messages The error messages.
	 * @return string The HTML of the error messages.
	 */
	private function translation_errors_list( $messages ) {
		return $this->error_messages_html(
			array_map(
				function ( $message ) {
					return htmlspecialchars( $message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
				},
				$messages
			)
		);
	}

	/**
	 * Checks if the current user can approve the translation or throws a forbidden error.
	 *
	 * @param GP_Translation $translation The translation to check.
	 */
	private function can_approve_translation_or_forbidden( $translation ) {
		if ( ! $this->can_set_translation_status( $translation, gp_post( 'status' ) ) ) {
			$this->die_with_error( __( 'You are not allowed to do that!', 'glotpress' ), 403 );
		}
	}

	/**
	 * Checks if the current user can change the status of a translation.
	 *
	 * Authors may manage their own waiting translations, but not approve them or request changes.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Translation $translation      The translation to check.
	 * @param string|null    $requested_status The status to set, null when the status does not change.
	 * @return bool Whether the current user can change the translation.
	 */
	private function can_set_translation_status( $translation, $requested_status ) {
		$requires_approval          = in_array( $requested_status, array( 'current', 'changesrequested' ), true );
		$user_id                    = get_current_user_id();
		$is_own_waiting_translation = $user_id && $user_id === (int) $translation->user_id && 'waiting' === $translation->status;

		if ( $is_own_waiting_translation && ! $requires_approval ) {
			return true;
		}

		return $this->can( 'approve', 'translation', $translation->id, array( 'translation' => $translation ) );
	}

	/**
	 * Validates that an incoming suggestion is not already rejected or changes-requested.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Translation_Set $translation_set The translation set.
	 * @param int                $original_id     The original ID.
	 * @param array              $translations    The incoming translation strings.
	 * @param string             $set_status      Target status for the new translation.
	 */
	private function validate_not_rejected_or_changesrequested( $translation_set, $original_id, $translations, $set_status ) {
		if ( 'waiting' !== $set_status ) {
			return;
		}

		$blocked_reason = $translation_set->get_blocked_suggestion_reason( $original_id, $translations );
		if ( ! $blocked_reason ) {
			return;
		}

		// Without the status, translations with changes requested are shown as rejected ones.
		if ( 'changesrequested' === $blocked_reason && apply_filters( 'gp_enable_changesrequested_status', false ) ) {
			$this->die_with_error( __( 'Identical translation with changes requested already exists.', 'glotpress' ), 200 );
		}

		$this->die_with_error( __( 'Identical rejected translation already exists.', 'glotpress' ), 200 );
	}

	/**
	 * Get the glossary for the translation set.
	 *
	 * This also fetches contents from a potential locale glossary, as well as from a parent project.
	 *
	 * @since 2.3.0
	 *
	 * @param  GP_Translation_Set $translation_set Translation set for which to retrieve the glossary.
	 * @param  GP_Project         $project         Project for finding potential parent projects.
	 * @return GP_Glossary Extended glossary.
	 */
	protected function get_extended_glossary( $translation_set, $project ) {
		$glossary = GP::$glossary->by_set_or_parent_project( $translation_set, $project );

		$locale_glossary = GP::$glossary->by_locale_and_set_slug( $translation_set->locale, $translation_set->slug );

		// Return locale glossary if a project has no glossary.
		if ( false === $glossary && $locale_glossary instanceof GP_Glossary ) {
			return $locale_glossary;
		}

		if ( $glossary instanceof GP_Glossary && $locale_glossary instanceof GP_Glossary && $locale_glossary->id !== $glossary->id ) {
			$glossary->merge_with_glossary( $locale_glossary );
		}

		return $glossary;
	}
}
