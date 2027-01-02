<?php
/**
 * Defines helper functions used by GlotPress.
 *
 * @package GlotPress
 * @since 1.0.0
 */

/**
 * Prepare an original string to be printed out in a translation row by adding encoding special
 * characters, adding glossary entires and other markup.
 *
 * @param string $text A single style handle to enqueue or an array or style handles to enqueue.
 *
 * @return string The prepared string for output.
 */
function prepare_original( $text ) {
	// Glossaries are injected into the translations prior to escaping and prepare_original() being run.
	$glossary_entries = array();
	$text             = preg_replace_callback(
		'!(<span class="glossary-word"[^>]+>)!i',
		function ( $m ) use ( &$glossary_entries ) {
			$item_number                      = count( $glossary_entries );
			$glossary_entries[ $item_number ] = $m[0];
			return "<span GLOSSARY={$item_number}>";
		},
		$text
	);

	// Wrap full HTML tags with a notranslate class.
	$text = preg_replace( '/(&lt;.+?&gt;)/', '<span class="notranslate">\\1</span>', $text );
	// Break out & back into notranslate for translatable attributes.
	$text = preg_replace( '/(title|aria-label)=([\'"])([^\\2]+?)\\2/', '\\1=\\2</span>\\3<span class="notranslate">\\2', $text );
	// Wrap placeholders with 'notranslate placeholder'.
	$text = preg_replace( '/(' . gp_get_placeholder_regex_pattern() . ')/', '<span class="notranslate placeholder">\\1</span>', $text );

	// Highlight two or more spaces between words.
	$text = preg_replace( '/(?!^)  +(?!$)/', '<span class="invisible-spaces">$0</span>', $text );
	// Highlight leading and trailing spaces in single lines.
	$text = preg_replace( '/^ +| +$/', '<span class="invisible-spaces">$0</span>', $text );
	// Highlight leading spaces in multi lines.
	$text = preg_replace( "/\n( +)/", "\n<span class=\"invisible-spaces\">$1</span>", $text );
	// Highlight trailing spaces in multi lines.
	$text = preg_replace( "/( +)\n/", "<span class=\"invisible-spaces\">$1</span>\n", $text );
	// Highlight non-breaking spaces anywhere, as they look like normal ones. Matched by their bytes, as the text may not be valid UTF-8.
	// Keyed by their first byte, which tells the two apart.
	$non_breaking_space_titles = array(
		"\xC2" => esc_attr__( 'Non-breaking space', 'glotpress' ),
		"\xE2" => esc_attr__( 'Narrow no-break space', 'glotpress' ),
	);
	$text                      = preg_replace_callback(
		'/(?:\xC2\xA0)+|(?:\xE2\x80\xAF)+/',
		function ( $m ) use ( $non_breaking_space_titles ) {
			return '<span class="invisible-spaces non-breaking-spaces" title="' . $non_breaking_space_titles[ $m[0][0] ] . '">' . $m[0] . '</span>';
		},
		$text
	);
	// Highlight zero width characters anywhere, as they can't be seen at all. Matched by their bytes, as the text may not be valid UTF-8.
	// One mark per character, so that each one is counted and named. A byte order mark is often pasted along with text copied from a file.
	// The zero width space isn't marked, as Khmer, Burmese and Lao use it between words.
	$zero_width_character_titles = array(
		"\xE2\x81\xA0" => esc_attr__( 'Word joiner', 'glotpress' ),
		"\xEF\xBB\xBF" => esc_attr__( 'Zero width no-break space (byte order mark)', 'glotpress' ),
	);
	$text                        = preg_replace_callback(
		'/\xE2\x81\xA0|\xEF\xBB\xBF/',
		function ( $m ) use ( $zero_width_character_titles ) {
			return '<span class="invisible-spaces zero-width-characters" title="' . $zero_width_character_titles[ $m[0] ] . '">' . $m[0] . '</span>';
		},
		$text
	);

	$text = str_replace( array( "\r", "\n" ), "<span class='invisibles' title='" . esc_attr__( 'New line', 'glotpress' ) . "'>&crarr;</span>\n", $text );
	$text = str_replace( "\t", "<span class='invisibles' title='" . esc_attr__( 'Tab character', 'glotpress' ) . "'>&rarr;</span>\t", $text );

	// Put the glossaries back!
	$text = preg_replace_callback(
		'!(<span GLOSSARY=(\d+)>)!',
		function ( $m ) use ( $glossary_entries ) {
			return $glossary_entries[ $m[2] ];
		},
		$text
	);

	return $text;
}

/**
 * Prepares a translation string to be printed out in a translation row by adding an 'extra' return/newline if
 * it starts with one.
 *
 * @since 3.0.0
 *
 * @param string $text A single style handle to enqueue or an array or style handles to enqueue.
 * @return string The prepared string for output.
 */
function gp_prepare_translation_textarea( $text ) {
	if ( gp_startswith( $text, "\r\n" ) ) {
		$text = "\r\n" . $text;
	} elseif ( gp_startswith( $text, "\n" ) ) {
		$text = "\n" . $text;
	}

	return $text;
}

/**
 * Add markup to a translation original to identify the glossary terms.
 *
 * @param GP_Translation $translation            A GP Translation object.
 * @param GP_Glossary    $glossary               A GP Glossary object.
 *
 * @return obj The marked up translation entry.
 */
function map_glossary_entries_to_translation_originals( $translation, $glossary ) {
	static $terms_search, $glossary_entries_reference, $glossary_entries, $cached_glossary, $locale_glossary_ids;
	if ( isset( $terms_search ) && isset( $cached_glossary ) && $cached_glossary === $glossary->id ) {
		if ( ! $terms_search ) {
			return $translation;
		}
	} else {
		// Build our glossary search.
		$glossary_entries = $glossary->get_entries();
		$cached_glossary  = $glossary->id;
		if ( empty( $glossary_entries ) ) {
			$terms_search = false;
			return $translation;
		}

		// The entries merged into the glossary can be from the locale glossary or from the one of another project.
		$locale_glossary_ids = array();
		$glossary_ids        = array_unique( wp_list_pluck( $glossary_entries, 'glossary_id' ) );
		foreach ( $glossary_ids as $glossary_id ) {
			// Without entries of another glossary, there is nothing to tell apart.
			if ( $glossary_id === $glossary->id && 1 === count( $glossary_ids ) ) {
				continue;
			}

			$entry_glossary = GP::$glossary->get( $glossary_id );
			$entry_set      = $entry_glossary ? GP::$translation_set->get( $entry_glossary->translation_set_id ) : false;
			if ( $entry_set && 0 === $entry_set->project_id ) {
				$locale_glossary_ids[] = $glossary_id;
			}
		}

		$suffix_rules              = gp_glossary_suffixes();
		$glossary_entries_suffixes = gp_glossary_add_suffixes( $glossary_entries, $suffix_rules );

		$term_entries = array();
		foreach ( $glossary_entries as $id => $value ) {
			$term_entries[ strtolower( $value->term ) ][] = $id;
		}

		/*
		 * The forms of each term are generated on their own, as the stems of different terms can be the same,
		 * like `ed` for `edit` and `edition`. A form refers to all the entries of the term it was generated from,
		 * unless it's a glossary term itself: `edit` turns into `edition` by the rules too, but `edition` only
		 * shows its own entry.
		 */
		$forms = array();
		foreach ( $glossary_entries as $value ) {
			$term = strtolower( $value->term );
			foreach ( gp_glossary_add_suffixes( array( $value ), $suffix_rules ) as $stem => $suffixes ) {
				foreach ( $suffixes as $suffix ) {
					$form           = $stem . $suffix;
					$forms[ $form ] = array_values( array_unique( array_merge( $forms[ $form ] ?? array(), $term_entries[ $term ] ) ) );
				}
			}
		}
		$glossary_entries_reference = $term_entries + $forms;

		$regex_group = array();
		foreach ( $glossary_entries_suffixes as $term => $suffixes ) {
			$regex_suffix = $suffixes ? '(?:' . implode( '|', $suffixes ) . ')?' : '';

			if ( ! isset( $regex_group[ $regex_suffix ] ) ) {
				$regex_group[ $regex_suffix ] = array();
			}

			$regex_group[ $regex_suffix ][] = preg_quote( $term, '/' );
		}
		// Make the regex more deterministic.
		ksort( $regex_group );

		// Build the regular expression.
		// Terms are bounded with lookarounds instead of \b because \b inverts
		// its meaning next to a non-word character: a term like `note:` or
		// `are you sure...?` could never match. A hyphen counts as part of the
		// word, so `add` is not marked inside `add-on`. Character references
		// are split off first, so a term like `&` is not marked inside `&#38;`.
		// URLs are split off too, as their hosts and paths aren't text to translate.
		$placeholders_search = gp_get_placeholder_regex_pattern();
		$terms_search        = '(' . gp_get_url_regex_pattern() . ')|(&(?:#[0-9]+|#x[0-9a-f]+|[a-z][a-z0-9]*);)|(?:((?<![\w-])|' . $placeholders_search . ')(';
		foreach ( $regex_group as $suffix => $terms ) {
			$terms_search .= '(?:' . implode( '|', $terms ) . ')' . $suffix . '|';
		}

		// Remove the trailing |.
		$terms_search  = rtrim( $terms_search, '|' );
		$terms_search .= ')(?![\w-]))|(' . $placeholders_search . ')';
	}
	// Split the singular string on glossary terms boundaries.
	$singular_split = preg_split( '/' . $terms_search . '/i', $translation->singular, 0, PREG_SPLIT_NO_EMPTY | PREG_SPLIT_DELIM_CAPTURE );
	// Loop through each chunk of the split to find glossary terms.
	if ( is_array( $singular_split ) ) {
		$singular_combined = '';
		should_skip_chunk( '' ); // Reset the state machine.

		foreach ( $singular_split as $chunk ) {
			// Create an escaped version for use later on.
			$escaped_chunk = esc_translation( $chunk );

			if ( should_skip_chunk( $chunk ) ) {
				$singular_combined .= $escaped_chunk;
				continue;
			}

			// Create a lower case version to compare with the glossary terms.
			$lower_chunk = strtolower( $chunk );

			// Search the glossary terms for a matching entry.
			if ( isset( $glossary_entries_reference[ $lower_chunk ] ) ) {
				$glossary_data = array();

				// Add glossary data for each matching entry.
				foreach ( $glossary_entries_reference[ $lower_chunk ] as $glossary_entry_id ) {
					// Get the glossary entry based on the back reference we created earlier.
					$glossary_entry = $glossary_entries[ $glossary_entry_id ];

					// If this is a locale glossary, make a note for the user.
					$locale_entry = '';
					if ( in_array( $glossary_entry->glossary_id, $locale_glossary_ids, true ) ) {
						/* translators: Denotes an entry from the locale glossary in the tooltip */
						$locale_entry = _x( 'Locale Glossary', 'Bubble', 'glotpress' );
					}

					// Create the data to be added to the span.
					$glossary_data[] = array(
						'translation'  => $glossary_entry->translation,
						'pos'          => $glossary_entry->part_of_speech,
						'comment'      => $glossary_entry->comment,
						'locale_entry' => $locale_entry,
					);
				}

				// Add the span and chunk to our output.
				$singular_combined .= '<span class="glossary-word" data-translations="' . htmlspecialchars( wp_json_encode( $glossary_data ), ENT_QUOTES, 'UTF-8' ) . '">' . $escaped_chunk . '</span>';
			} else {
				// No term was found so just add the escaped chunk to the output.
				$singular_combined .= $escaped_chunk;
			}
		}

		// Assign the output to the translation.
		$translation->singular_glossary_markup = $singular_combined;
	} else {
		$translation->singular_glossary_markup = esc_translation( $translation->singular );
	}

	// Add glossary terms to the plural if we have one.
	if ( $translation->plural ) {
		// Split the plural string on glossary terms boundaries.
		$plural_split = @preg_split( '/' . $terms_search . '/i', $translation->plural, 0, PREG_SPLIT_NO_EMPTY | PREG_SPLIT_DELIM_CAPTURE );

		// Loop through each chunk of the split to find glossary terms.
		if ( is_array( $plural_split ) ) {
			$plural_combined = '';
			should_skip_chunk( '' ); // Reset the state machine.

			foreach ( $plural_split as $chunk ) {
				// Create an escaped version for use later on.
				$escaped_chunk = esc_translation( $chunk );

				if ( should_skip_chunk( $chunk ) ) {
					$plural_combined .= $escaped_chunk;
					continue;
				}

				// Create a lower case version to compare with the glossary terms.
				$lower_chunk = strtolower( $chunk );

				// Search the glossary terms for a matching entry.
				if ( isset( $glossary_entries_reference[ $lower_chunk ] ) ) {
					$glossary_data = array();

					// Add glossary data for each matching entry.
					foreach ( $glossary_entries_reference[ $lower_chunk ] as $glossary_entry_id ) {
						// Get the glossary entry based on the back reference we created earlier.
						$glossary_entry = $glossary_entries[ $glossary_entry_id ];

						// If this is a locale glossary, make a note for the user.
						$locale_entry = '';
						if ( in_array( $glossary_entry->glossary_id, $locale_glossary_ids, true ) ) {
							/* translators: Denotes an entry from the locale glossary in the tooltip */
							$locale_entry = _x( 'Locale Glossary', 'Bubble', 'glotpress' );
						}

						// Create the data to be added to the span.
						$glossary_data[] = array(
							'translation'  => $glossary_entry->translation,
							'pos'          => $glossary_entry->part_of_speech,
							'comment'      => $glossary_entry->comment,
							'locale_entry' => $locale_entry,
						);
					}

					// Add the span and chunk to our output.
					$plural_combined .= '<span class="glossary-word" data-translations="' . htmlspecialchars( wp_json_encode( $glossary_data ), ENT_QUOTES, 'UTF-8' ) . '">' . $escaped_chunk . '</span>';
				} else {
					// No term was found so just add the escaped chunk to the output.
					$plural_combined .= $escaped_chunk;
				}
			}

			// Assign the output to the translation.
			$translation->plural_glossary_markup = $plural_combined;
		} else {
			$translation->plural_glossary_markup = esc_translation( $translation->plural );
		}
	}

	return $translation;
}

/**
 * Display the translation textareas for a given entry.
 *
 * @param GP_Translation $entry       The translation, with the fields of its original.
 * @param array          $permissions An array containing the edit and approve permissions.
 * @param int            $index       The index of the translation to display (default is 0).
 */
function textareas( $entry, $permissions, $index = 0 ) {
	list( $can_edit, $can_approve ) = $permissions;
	?>
	<div class="textareas">
		<?php
		if ( isset( $entry->warnings[ $index ] ) ) :
			$referenceable = $entry->warnings[ $index ];

			foreach ( $referenceable as $key => $value ) :
			?>
				<div class="warning">
					<strong><?php _e( 'Warning:', 'glotpress' ); ?></strong> <?php echo esc_html( $value ); ?>

					<?php if ( $can_approve ) : ?>
						<a href="#" class="discard-warning" data-nonce="<?php echo esc_attr( wp_create_nonce( 'discard-warning_' . $index . $key ) ); ?>" data-key="<?php echo esc_attr( $key ); ?>" data-index="<?php echo esc_attr( $index ); ?>"><?php _e( 'Discard', 'glotpress' ); ?></a>
					<?php endif; ?>
				</div>
		<?php
			endforeach;

		endif;
		// Don't show the translation in the translation textarea if the translation status is changesrequested but the
		// changesrequested is not enabled, because in this situation we consider the changesrequested as rejected translations.
		if ( 'changesrequested' == $entry->translation_status && ! apply_filters( 'gp_enable_changesrequested_status', false ) ) { // todo: delete when we merge the gp-translation-helpers in GlotPress
			$entry->translations = array();
		}
		$current_translation = $entry->current_translations[ $index ] ?? '';
		if ( '' !== $current_translation ) :
			?>
			<p class="current-translation"><span class="current-translation-label"><?php _e( 'Current translation:', 'glotpress' ); ?></span> <span class="current-translation-text"><?php echo prepare_original( esc_translation( $current_translation ) ); ?></span></p>
		<?php endif; ?>
		<textarea class="foreign-text" name="translation[<?php echo esc_attr( $entry->original_id ); ?>][]" id="translation_<?php echo esc_attr( $entry->original_id ); ?>_<?php echo esc_attr( $entry->id ); ?>_<?php echo esc_attr( $index ); ?>" <?php echo disabled( ! $can_edit ); ?>><?php echo gp_prepare_translation_textarea( esc_translation( gp_array_get( $entry->translations, $index ) ) ); ?></textarea>

		<div>
			<?php
			if ( $can_edit ) {
				echo '<div class="counts"></div>';
				gp_entry_actions();
			} elseif ( is_user_logged_in() ) {
				_e( 'You are not allowed to edit this translation.', 'glotpress' );
			} else {
				printf(
					/* translators: %s: URL. */
					__( 'You <a href="%s">have to log in</a> to edit this translation.', 'glotpress' ),
					esc_url( wp_login_url( gp_url_current() ) )
				);
			}
			?>
		</div>
	</div>
	<?php
}

/**
 * Retrieves the translated label of a translation status.
 *
 * @param string $status The status of the translation.
 *
 * @return string The translated status label.
 */
function display_status( $status ) {
	if ( ! $status ) {
		$status = '';
	}

	$status_labels = array(
		'current'          => _x( 'current', 'Single Status', 'glotpress' ),
		'waiting'          => _x( 'waiting', 'Single Status', 'glotpress' ),
		'fuzzy'            => _x( 'fuzzy', 'Single Status', 'glotpress' ),
		'old'              => _x( 'old', 'Single Status', 'glotpress' ),
		'rejected'         => _x( 'rejected', 'Single Status', 'glotpress' ),
		'changesrequested' => _x( 'changes requested', 'Single Status', 'glotpress' ),
	);
	// If a changesrequested status exists in the database but they are no longer enabled, they will show as rejected.
	if ( ! apply_filters( 'gp_enable_changesrequested_status', false ) ) {// todo: delete when we merge the gp-translation-helpers in GlotPress.
		$status_labels['changesrequested'] = _x( 'rejected', 'Single Status', 'glotpress' );
	}
	if ( isset( $status_labels[ $status ] ) ) {
		$status = $status_labels[ $status ];
	}
	$status = preg_replace( '/^[+-]/', '', $status );
	return $status ? $status : _x( 'untranslated', 'Single Status', 'glotpress' );
}

/**
 * Display the references of a translation string on a translation row.
 *
 * @param GP_Project     $project The current project.
 * @param GP_Translation $entry   The translation, with the fields of its original.
 */
function references( $project, $entry ) {

	/**
	 * Filter whether to show references of a translation string on a translation row.
	 *
	 * @since 1.0.0
	 *
	 * @param boolean           $references Whether to show references.
	 * @param GP_Project        $project    The current project.
	 * @param Translation_Entry $entry      Translation entry object.
	 */
	$show_references = apply_filters( 'gp_show_references', (bool) $entry->references, $project, $entry );

	if ( ! $show_references ) {
		return;
	}
	?>
	<dl><dt>
	<?php _e( 'References:', 'glotpress' ); ?>
	<ul class="refs">
		<?php
		foreach ( $entry->references as $reference ) :
			list( $file, $line ) = array_pad( explode( ':', $reference ), 2, 0 );
			$source_url          = $project->source_url( $file, $line );
			if ( $source_url ) :
				?>
				<li>
					<a target="_blank" tabindex="-1" href="<?php echo esc_url( $source_url ); ?>">
						<?php echo esc_html( $file . ':' . $line ); ?>
					</a>
				</li>
				<?php
			else :
				echo '<li>' . esc_html( "$file:$line" ) . '</li>';
			endif;
		endforeach;
		?>
	</ul></dt></dl>
<?php
}

/**
 * Output the bulk actions toolbar in the translations page.
 *
 * @since 4.2.0 Added the `$can_approve` parameter.
 *
 * @param string $bulk_action     The URL to submit the form to.
 * @param string $can_write       Can the current user write translations to the database.
 * @param string $translation_set The current translation set.
 * @param string $location        The location of this toolbar, used to make id's unique for each instance on a page.
 * @param bool   $can_approve     Optional. Whether the current user can approve the set. Without it, only
 *                                rejecting and marking as fuzzy are offered. Default true.
 */
function gp_translations_bulk_actions_toolbar( $bulk_action, $can_write, $translation_set, $location = 'top', $can_approve = true ) {
?>
<form id="bulk-actions-toolbar-<?php echo esc_attr( $location ); ?>" class="bulk-actions" action="<?php echo esc_attr( $bulk_action ); ?>" method="post">
	<div>
	<select name="bulk[action]" id="bulk-action-<?php echo esc_attr( $location ); ?>" class="bulk-action">
		<option value="" selected="selected"><?php _e( 'Bulk Actions', 'glotpress' ); ?></option>
	<?php if ( $can_approve ) : ?>
		<option value="approve"><?php _ex( 'Approve', 'Action', 'glotpress' ); ?></option>
	<?php endif; ?>
		<option value="reject"><?php _ex( 'Reject', 'Action', 'glotpress' ); ?></option>
		<option value="fuzzy"><?php _ex( 'Fuzzy', 'Action', 'glotpress' ); ?></option>
	<?php if ( $can_approve ) : ?>
		<option value="copy-original"><?php _ex( 'Copy from original', 'Action', 'glotpress' ); ?></option>
		<?php if ( $can_write ) : ?>
		<option value="set-priority" class="hide-if-no-js"><?php _e( 'Set Priority', 'glotpress' ); ?></option>
		<?php endif; ?>
		<?php

		/**
		 * Fires inside the bulk action menu for translation sets.
		 *
		 * Printing out option elements here will add those to the translation
		 * bulk options drop down menu.
		 *
		 * @since 1.0.0
		 * @since 4.2.0 Only fires for users who can approve the set.
		 *
		 * @param GP_Translation_Set $set The translation set.
		 */
		do_action( 'gp_translation_set_bulk_action', $translation_set );
		?>
	<?php endif; ?>
	</select>
	<?php if ( $can_approve && $can_write ) : ?>
	<select name="bulk[priority]" id="bulk-priority-<?php echo esc_attr( $location ); ?>" class="bulk-priority hidden">
	<?php
	$labels = array(
		'hidden' => _x( 'hidden', 'Priority', 'glotpress' ),
		'low'    => _x( 'low', 'Priority', 'glotpress' ),
		'normal' => _x( 'normal', 'Priority', 'glotpress' ),
		'high'   => _x( 'high', 'Priority', 'glotpress' ),
	);

	foreach ( GP::$original->get_static( 'priorities' ) as $value => $label ) {
		if ( isset( $labels[ $label ] ) ) {
			$label = $labels[ $label ];
		}

		echo "\t<option value='" . esc_attr( $value ) . "' " . selected( 'normal', $value, false ) . '>' . esc_html( $label ) . "</option>\n";
	}
	?>
	</select>
	<?php endif; ?>
	<input type="hidden" name="bulk[redirect_to]" value="<?php echo esc_attr( gp_url_current() ); ?>" id="bulk-redirect_to-<?php echo esc_attr( $location ); ?>" />
	<input type="hidden" name="bulk[row-ids]" value="" id="bulk-row-ids-<?php echo esc_attr( $location ); ?>" />
	<input type="submit" class="button" value="<?php esc_attr_e( 'Apply', 'glotpress' ); ?>" />
	</div>
	<?php
		$nonce = gp_route_nonce_field( 'bulk-actions', false );
		$nonce = str_replace( 'id="_gp_route_nonce"', 'id="_gp_route_nonce_' . esc_attr( $location ) . '"', $nonce );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $nonce;
	?>
</form>
<?php
}

/**
 * Determine if the current chunk should be skipped.
 *
 * @since 4.0.0
 *
 * @param string $chunk The current chunk.
 *
 * @return bool
 */
function should_skip_chunk( string $chunk ) {
	static $state = false;
	if ( '' === $chunk ) {
		$state = false;
	}

	if ( ! $state ) {
		if ( '<' === substr( $chunk, -1 ) || '</' === substr( $chunk, -2 ) ) {
			$state = 'tag_open';
		} elseif ( preg_match( '/<[^>]+$/', $chunk, $m ) ) {
			$state = 'inside_tag';
			$chunk = $m[0];
		}
	}

	if ( ! $state ) {
		return false;
	}

	if ( 'tag_open' === $state ) {
		$state = 'inside_tag';

		if ( preg_match( '/\s/', $chunk ) ) {
			// Our chunk is just the HTML tag name, so skip.
			return true;
		}
	}

	if ( 'inside_attr' === $state || 'inside_allowed_attr' === $state ) {
		$p = strpos( $chunk, '"' );
		if ( false === $p ) {
				// Still inside the attribute.
				if ( 'inside_allowed_attr' === $state ) {
				return false;
			}
			return true;
		}

		$state = 'inside_tag';
		// Back in the tag but maybe an attribute will be opened again, so let's check the rest.
		$chunk = substr( $chunk, $p + 1 );
	}

	if ( 'inside_tag' === $state ) {
		if ( preg_match( '/\b([a-z]+)\s*=\s*"[^"]*$/', strtolower( $chunk ), $m ) ) {
			// The chunk ends with an open-ended attribute.

			$state = 'inside_attr';
			if ( 'alt' === $m[1] || 'title' === $m[1] ) {
				$state = 'inside_allowed_attr';
			}
			return true;
		}

		$p = strpos( $chunk, '>' );
		while ( false !== $p ) {
			// The tag ended, let's see if a new one starts again inside the current chunk.
			$chunk = substr( $chunk, $p + 1 );
			if ( false === strpos( $chunk, '<' ) ) {
				// No more html start, so we're outside of a tag.
				$state = false;
				return true;
			}
		}

		return true;
	}

	if ( 'inside_allowed_attr' === $state ) {
		return false;
	}

	return true;
}
