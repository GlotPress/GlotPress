/* global $gp_editor_options, $gp, wp, Event, document, window */
/* eslint camelcase: "off" */
$gp.editor = (
	function( $ ) {
		return {
			current: null,
			original_translations: null,
			filter_counts_seq: 0,
			filter_counts_applied: 0,
			init: function( table ) {
				var $previewRows;

				$gp.init();
				$gp.editor.table = table;
				$gp.editor.install_hooks();

				// Open the first editor if the current table has only one.
				$previewRows = $gp.editor.table.find( 'tr.preview' );
				if ( 1 === $previewRows.length ) {
					$gp.editor.show( $previewRows.eq( 0 ) );
				}
			},
			original_id_from_row_id: function( row_id ) {
				return row_id.split( '-' )[ 0 ];
			},
			translation_id_from_row_id: function( row_id ) {
				return row_id.split( '-' )[ 1 ];
			},
			/*
			 * Numbers an editor action whose response carries the filter counts, in the order the
			 * actions are sent.
			 */
			next_filter_counts_seq: function() {
				$gp.editor.filter_counts_seq += 1;

				return $gp.editor.filter_counts_seq;
			},
			update_filter_counts: function( xhr, seq ) {
				var counts = xhr.getResponseHeader( 'X-GlotPress-Filter-Counts' );

				if ( ! counts ) {
					return;
				}

				// The responses can arrive in another order than the actions, and an older one has older counts.
				if ( undefined !== seq ) {
					if ( seq < $gp.editor.filter_counts_applied ) {
						return;
					}
					$gp.editor.filter_counts_applied = seq;
				}

				$.each( JSON.parse( counts ), function( filter, count ) {
					var link = $( '#upper-filters-toolbar a[data-filter="' + filter + '"]' );
					var text = link.text();
					var oldCount = String( link.attr( 'data-count' ) );
					// Only the number is swapped, the rest of the label is translated text.
					var position = text.lastIndexOf( oldCount );

					if ( -1 === position ) {
						return;
					}

					link.text( text.slice( 0, position ) + count + text.slice( position + oldCount.length ) ).attr( 'data-count', count );
				} );
			},
			update_count: function( element ) {
				var string;
				var count_characters;
				var count_words;
				var html;

				// Update counts for all row textareas (singular and plurals).
				$( element.target ).parents( 'div.strings' ).find( 'div.textareas' ).each( function() {
					string = $( this ).find( 'textarea' ).val();
					count_characters = wp.wordcount.count( string, 'characters_including_spaces' );
					count_words = wp.wordcount.count( string, $gp_editor_options.word_count_type );

					html = wp.i18n.sprintf(
						'<span class="characters">%1$s</span> • <span class="words">%2$s</span>',
						wp.i18n.sprintf(
							/* translators: %d: Characters count. */
							wp.i18n._n( '%d Character', '%d Characters', count_characters, 'glotpress' ),
							count_characters,
						),
						wp.i18n.sprintf(
							/* translators: %d: Words count. */
							wp.i18n._n( '%d Word', '%d Words', count_words, 'glotpress' ),
							count_words,
						),
					);

					// Update counts HTML.
					$( this ).find( 'div.counts' ).html( html );
				} );
			},
			show: function( element ) {
				var row_id = element.closest( 'tr' ).attr( 'row' );
				var editor = $( '#editor-' + row_id );

				if ( ! editor.length ) {
					return;
				}
				if ( $gp.editor.current ) {
					$gp.editor.hide();
				}
				editor.preview = $( '#preview-' + row_id );
				editor.row_id = row_id;
				editor.original_id = $gp.editor.original_id_from_row_id( row_id );
				editor.translation_id = $gp.editor.translation_id_from_row_id( row_id );

				editor.original_translations = $( 'textarea[name="translation[' + editor.original_id + '][]"]', editor ).map( function() {
					return this.value;
				} ).get();

				$gp.editor.current = editor;
				$gp.editor.add_placeholder_buttons( editor );

				editor.show();
				editor.preview.hide();
				$( 'textarea:first', editor ).focus();
			},
			add_placeholder_buttons: function( editor ) {
				if ( ! $( 'textarea.foreign-text', editor ).not( ':disabled' ).length ) {
					return;
				}

				$( '.original span.notranslate.placeholder', editor ).replaceWith( function() {
					var placeholder = $( this ).text();
					/* translators: %s: Placeholder, for example %s or %1$d. */
					var title = wp.i18n.sprintf( wp.i18n.__( 'Insert placeholder %s', 'glotpress' ), placeholder );

					// A title instead of an aria-label keeps the placeholder as the name read within the original.
					return $( '<button type="button" class="notranslate placeholder placeholder-insert"></button>' )
						.text( placeholder )
						.attr( 'title', title );
				} );
			},
			/*
			 * When the original of the placeholder is right above its own textarea, like the singular
			 * and the plural of a locale with two plural forms, the placeholder goes there. Otherwise,
			 * like for locales with more plural forms, where the originals are shown above all the
			 * forms, it goes into the textarea used last, where the translator is working.
			 */
			placeholder_textarea: function( button ) {
				var next = button.closest( 'p' ).nextAll( '.textareas, p:not(.original_raw)' ).first();

				if ( next.is( '.textareas' ) ) {
					return $( 'textarea.foreign-text', next ).get( 0 );
				}

				return $gp.editor.current.last_textarea || $( 'textarea.foreign-text', $gp.editor.current ).get( 0 );
			},
			insert_placeholder: function( button ) {
				var textarea = $gp.editor.placeholder_textarea( button );

				textarea.setRangeText( button.text(), textarea.selectionStart, textarea.selectionEnd, 'end' );
				textarea.focus();
				// A native event, so listeners added without jQuery see the change too.
				textarea.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			},
			prev: function() {
				var prev;
				if ( ! $gp.editor.current ) {
					return;
				}

				// TODO: go to previous page if needed
				prev = $gp.editor.current.prevAll( 'tr.editor' );
				if ( prev.length ) {
					$gp.editor.show( prev.eq( 0 ) );
				} else {
					$gp.editor.hide();
				}
			},
			next: function() {
				var next;

				if ( ! $gp.editor.current ) {
					return;
				}

				// TODO: go to next page if needed.
				next = $gp.editor.current.nextAll( 'tr.editor' );
				if ( next.length ) {
					$gp.editor.show( next.eq( 0 ) );
				} else {
					$gp.editor.hide();
				}
			},
			hide: function( editor ) {
				editor = editor ? editor : $gp.editor.current;
				if ( ! editor ) {
					return;
				}
				editor.hide();
				editor.preview.show();
				$gp.editor.current = null;
			},
			install_hooks: function() {
				$( $gp.editor.table )
					.on( 'click', 'a.edit', $gp.editor.hooks.show )
					.on( 'dblclick', 'tr.preview td', $gp.editor.hooks.show )
					.on( 'change', 'select.priority', $gp.editor.hooks.set_priority )
					.on( 'click', 'button.close', $gp.editor.hooks.cancel )
					.on( 'click', 'a.discard-warning', $gp.editor.hooks.discard_warning )
					.on( 'click', 'button.copy', $gp.editor.hooks.copy )
					.on( 'click', 'button.copy-permalink', $gp.editor.hooks.copy_permalink )
					.on( 'click', 'button.inserttab', $gp.editor.hooks.tab )
					.on( 'click', 'button.insertnl', $gp.editor.hooks.newline )
					.on( 'click', 'button.placeholder-insert', $gp.editor.hooks.insert_placeholder )
					.on( 'focus', 'tr.editor textarea.foreign-text', $gp.editor.hooks.remember_textarea )
					.on( 'click', 'button.approve', $gp.editor.hooks.set_status_current )
					.on( 'click', 'button.reject', $gp.editor.hooks.set_status_rejected )
					.on( 'click', 'button.changesrequested', $gp.editor.hooks.set_status_changesrequested )
					.on( 'click', 'button.fuzzy', $gp.editor.hooks.set_status_fuzzy )
					.on( 'click', 'button.ok', $gp.editor.hooks.ok )
					.on( 'keydown', 'tr.editor textarea', $gp.editor.hooks.keydown )
					.on( 'focus input', 'tr.editor textarea.foreign-text', $gp.editor.hooks.update_count );
				$( '#translations' ).tooltip( {
					items: '.glossary-word',
					content: function() {
						var content = $( '<ul>' );
						$.each( $( this ).data( 'translations' ), function( i, e ) {
							var def = $( '<li>' );
							if ( e.locale_entry ) {
								def.append( $( '<span>', { text: e.locale_entry } ).addClass( 'locale-entry bubble' ) );
							}
							def.append( $( '<span>', { text: e.pos } ).addClass( 'pos' ) );
							def.append( $( '<span>', { text: e.translation } ).addClass( 'translation' ) );
							def.append( $( '<span>', { text: e.comment } ).addClass( 'comment' ) );
							content.append( def );
						} );
						return content;
					},
					hide: false,
					show: false,
				} );

				$.valHooks.textarea = {
					get: function( elem ) {
						return elem.value.replace( /\r?\n/g, '\r\n' );
					},
				};
			},
			keydown: function( e ) {
				var target, container, approve, reject, copy;

				if ( 27 === e.keyCode || ( 90 === e.keyCode && e.shiftKey && e.ctrlKey ) ) { // Escape or Ctrl-Shift-Z = Cancel.
					$gp.editor.hide();
				} else if ( 33 === e.keyCode || ( 38 === e.keyCode && e.ctrlKey ) ) { // Page Up or Ctrl-Up Arrow = Previous editor.
					$gp.editor.prev();
				} else if ( 34 === e.keyCode || ( 40 === e.keyCode && e.ctrlKey ) ) { // Page Down or Ctrl-Down Arrow = Next editor.
					$gp.editor.next();
				} else if ( 13 === e.keyCode && e.shiftKey ) { // Shift-Enter = Save.
					target = $( e.target );

					if ( 0 === e.altKey && target.val().length ) {
						container = target.closest( '.textareas' ).prev();

						if ( container.children() ) {
							target.val( container.find( '.original' ).text() );
						} else {
							target.val( container.text() );
						}
					}

					if ( target.nextAll( 'textarea' ).length ) {
						target.nextAll( 'textarea' ).eq( 0 ).focus();
					} else {
						$gp.editor.save( target.parents( 'tr.editor' ).find( 'button.ok:not([data-status])' ) );
					}
				} else if ( ( 13 === e.keyCode && e.ctrlKey ) || ( 66 === e.keyCode && e.shiftKey && e.ctrlKey ) ) { // Ctrl-Enter or Ctrl-Shift-B = Copy original.
					copy = $( '.editor:visible' ).find( '.copy' );

					if ( copy.length > 0 ) {
						copy.trigger( 'click' );
					}
				} else if ( ( 107 === e.keyCode && e.ctrlKey ) || ( 65 === e.keyCode && e.shiftKey && e.ctrlKey ) ) { // Ctrl-+ or Ctrl-Shift-A = Approve.
					approve = $( '.editor:visible' ).find( '.approve' );

					if ( approve.length > 0 ) {
						approve.trigger( 'click' );
					}
				} else if ( ( 109 === e.keyCode && e.ctrlKey ) || ( 82 === e.keyCode && e.shiftKey && e.ctrlKey ) ) { // Ctrl-- or Ctrl-Shift-R = Reject.
					reject = $( '.editor:visible' ).find( '.reject' );

					if ( reject.length > 0 ) {
						reject.trigger( 'click' );
					}
				} else if ( ( 192 === e.keyCode && e.ctrlKey ) || ( 192 === e.keyCode && e.shiftKey && e.ctrlKey ) ) { // Ctrl-~ or Ctrl-Shift-~ = Fuzzy.
					reject = $( '.editor:visible' ).find( '.fuzzy' );

					if ( reject.length > 0 ) {
						reject.trigger( 'click' );
					}
				} else {
					return true;
				}

				return false;
			},
			replace_current: function( html ) {
				var old_current;

				if ( ! $gp.editor.current ) {
					return;
				}
				$gp.editor.current.after( html );
				old_current = $gp.editor.current;
				old_current.attr( 'id', old_current.attr( 'id' ) + '-old' );
				old_current.preview.attr( 'id', old_current.preview.attr( 'id' ) + '-old' );
				$gp.editor.next();
				old_current.preview.remove();
				old_current.remove();
			},
			save: function( button ) {
				var editor, textareaName,
					data = [],
					translations,
					filterCountsSeq;

				if ( ! $gp.editor.current ) {
					return;
				}

				editor = $gp.editor.current;
				button.prop( 'disabled', true );
				$gp.notices.progress( wp.i18n.__( 'Saving&hellip;', 'glotpress' ) );

				data = {
					original_id: editor.original_id,
					_gp_route_nonce: button.data( 'nonce' ),
				};

				// An unchanged save approves only this suggestion, not another identical one.
				if ( editor.translation_id ) {
					data.translation_id = editor.translation_id;
				}

				if ( button.data( 'status' ) ) {
					data.status = button.data( 'status' );
				}

				textareaName = 'translation[' + editor.original_id + '][]';
				translations = $( 'textarea[name="' + textareaName + '"]', editor ).map( function() {
					return this.value;
				} ).get();

				data[ textareaName ] = translations;

				filterCountsSeq = $gp.editor.next_filter_counts_seq();

				$.ajax( {
					type: 'POST',
					url: $gp_editor_options.url,
					data: data,
					dataType: 'json',
					success: function( response, textStatus, xhr ) {
						var original_id;

						button.prop( 'disabled', false );
						$gp.notices.success( wp.i18n.__( 'Saved!', 'glotpress' ) );

						for ( original_id in response ) {
							$gp.editor.replace_current( response[ original_id ] );
						}

						$gp.editor.update_filter_counts( xhr, filterCountsSeq );

						if ( $gp.editor.current.hasClass( 'no-warnings' ) ) {
							$gp.editor.next();
						}
					},
					error: function( xhr, msg ) {
						button.prop( 'disabled', false );
						/* translators: %s: Error message. */
						msg = xhr.responseText ? wp.i18n.sprintf( wp.i18n.__( 'Error: %s', 'glotpress' ), xhr.responseText ) : wp.i18n.__( 'Error saving the translation!', 'glotpress' );
						$gp.notices.error( msg );
					},
				} );
			},
			set_priority: function( select ) {
				var editor, data;

				if ( ! $gp.editor.current ) {
					return;
				}

				editor = $gp.editor.current;
				select.prop( 'disabled', true );
				$gp.notices.progress( wp.i18n.__( 'Setting priority&hellip;', 'glotpress' ) );

				data = {
					priority: $( 'option:selected', select ).val(),
					_gp_route_nonce: select.data( 'nonce' ),
				};

				$.ajax( {
					type: 'POST',
					url: $gp_editor_options.set_priority_url.replace( '%original-id%', editor.original_id ),
					data: data,
					success: function() {
						var new_priority_class;

						select.prop( 'disabled', false );
						$gp.notices.success( wp.i18n.__( 'Priority set!', 'glotpress' ) );
						new_priority_class = 'priority-' + $( 'option:selected', select ).text();
						$gp.editor.current.addClass( new_priority_class );
						$gp.editor.current.preview.addClass( new_priority_class );
					},
					error: function( xhr, msg ) {
						select.prop( 'disabled', false );
						/* translators: %s: Error message. */
						msg = xhr.responseText ? wp.i18n.sprintf( wp.i18n.__( 'Error: %s', 'glotpress' ), xhr.responseText ) : wp.i18n.__( 'Error setting the priority!', 'glotpress' );
						$gp.notices.error( msg );
					},
				} );
			},
			set_status: function( button, status ) {
				var editor, data, status_name, filterCountsSeq,
					translationChanged = false;

				if ( ! $gp.editor.current || ! $gp.editor.current.translation_id ) {
					return;
				}

				editor = $gp.editor.current;

				$( '[id*="translation_' + editor.original_id + '_"]' ).each( function() {
					if ( this.value !== this.defaultValue ) {
						translationChanged = true;
					}
				} );

				if ( translationChanged ) {
					$gp.notices.error( wp.i18n.__( 'Translation has changed! Please add the new translation before changing its status.', 'glotpress' ) );
					return;
				}

				button.prop( 'disabled', true );

				switch ( status ) {
					case 'current':
						status_name = wp.i18n._x( 'current', 'Single Status', 'glotpress' );
						break;
					case 'rejected':
						status_name = wp.i18n._x( 'rejected', 'Single Status', 'glotpress' );
						break;
					case 'fuzzy':
						status_name = wp.i18n._x( 'fuzzy', 'Single Status', 'glotpress' );
						break;
					case 'changesrequested':
						status_name = wp.i18n._x( 'changes requested', 'Single Status', 'glotpress' );
						break;
				}

				/* translators: %s: Status name. */
				$gp.notices.progress( wp.i18n.sprintf( wp.i18n.__( 'Setting status to &#8220;%s&#8221;&hellip;', 'glotpress' ), status_name ) );

				data = {
					translation_id: editor.translation_id,
					status: status,
					_gp_route_nonce: button.data( 'nonce' ),
				};

				filterCountsSeq = $gp.editor.next_filter_counts_seq();

				$.ajax( {
					type: 'POST',
					url: $gp_editor_options.set_status_url,
					data: data,
					success: function( response, textStatus, xhr ) {
						button.prop( 'disabled', false );
						$gp.notices.success( wp.i18n.__( 'Status set!', 'glotpress' ) );
						$gp.editor.replace_current( response );
						$gp.editor.update_filter_counts( xhr, filterCountsSeq );
						$gp.editor.next();
					},
					error: function( xhr, msg ) {
						button.prop( 'disabled', false );
						/* translators: %s: Error message. */
						msg = xhr.responseText ? wp.i18n.sprintf( wp.i18n.__( 'Error: %s', 'glotpress' ), xhr.responseText ) : wp.i18n.__( 'Error setting the status!', 'glotpress' );
						$gp.notices.error( msg );
					},
				} );
			},
			discard_warning: function( link ) {
				var data, filterCountsSeq;
				if ( ! $gp.editor.current ) {
					return;
				}

				$gp.notices.progress( wp.i18n.__( 'Discarding&hellip;', 'glotpress' ) );

				data = {
					translation_id: $gp.editor.current.translation_id,
					key: link.data( 'key' ),
					index: link.data( 'index' ),
					_gp_route_nonce: link.data( 'nonce' ),

				};

				filterCountsSeq = $gp.editor.next_filter_counts_seq();

				$.ajax( {
					type: 'POST',
					url: $gp_editor_options.discard_warning_url,
					data: data,
					success: function( response, textStatus, xhr ) {
						$gp.notices.success( wp.i18n.__( 'Warning discarded!', 'glotpress' ) );
						$gp.editor.replace_current( response );
						$gp.editor.update_filter_counts( xhr, filterCountsSeq );
					},
					error: function( xhr, msg ) {
						/* translators: %s: Error message. */
						msg = xhr.responseText ? wp.i18n.sprintf( wp.i18n.__( 'Error: %s', 'glotpress' ), xhr.responseText ) : wp.i18n.__( 'Error saving the translation!', 'glotpress' );
						$gp.notices.error( msg );
					},
				} );
			},
			copy: function( link ) {
				var chunks = link.parents( '.textareas' ).find( 'textarea' ).attr( 'id' ).split( '_' );
				var original_index = Math.min( parseInt( chunks[ chunks.length - 1 ], 10 ), 1 );
				var original_texts = link.parents( '.strings' ).find( '.original_raw' );
				var original_text = original_texts.eq( original_index ).text();

				link.parents( '.textareas' ).find( 'textarea' ).val( original_text ).focus();
			},
			copy_permalink: function( button ) {
				// The property, unlike the attribute, is always an absolute URL.
				var url = button.siblings( 'a' ).prop( 'href' );
				var copied = function() {
					$gp.notices.success( wp.i18n.__( 'Permalink copied!', 'glotpress' ) );
				};
				var failed = function() {
					$gp.notices.error( wp.i18n.__( 'Could not copy the permalink.', 'glotpress' ) );
				};
				var field, success;

				// The Clipboard API is only available in secure contexts.
				if ( window.navigator.clipboard && window.isSecureContext ) {
					window.navigator.clipboard.writeText( url ).then( copied, failed );
					return;
				}

				field = $( '<textarea>' ).val( url ).insertAfter( button );
				field.trigger( 'select' );
				success = document.execCommand( 'copy' );
				field.remove();
				button.trigger( 'focus' );

				if ( success ) {
					copied();
				} else {
					failed();
				}
			},
			tab: function( link ) {
				var text_area = link.parents( '.textareas' ).find( 'textarea' );
				var cursorPos = text_area.prop( 'selectionStart' );
				var v = text_area.val();
				var textBefore = v.substring( 0, cursorPos );
				var textAfter = v.substring( cursorPos, v.length );

				text_area.val( textBefore + '\t' + textAfter );

				text_area.focus();
				text_area[ 0 ].selectionEnd = cursorPos + 1;
			},
			newline: function( link ) {
				var text_area = link.parents( '.textareas' ).find( 'textarea' );
				var cursorPos = text_area.prop( 'selectionStart' );
				var v = text_area.val();
				var textBefore = v.substring( 0, cursorPos );
				var textAfter = v.substring( cursorPos, v.length );

				text_area.val( textBefore + '\n' + textAfter );

				text_area.focus();
				text_area[ 0 ].selectionEnd = cursorPos + 1;
			},
			hooks: {
				show: function() {
					$gp.editor.show( $( this ) );
					return false;
				},
				hide: function() {
					$gp.editor.hide();
					return false;
				},
				ok: function() {
					$gp.editor.save( $( this ) );
					return false;
				},
				cancel: function() {
					var i = 0;

					for ( i = 0; i < $gp.editor.current.original_translations.length; i++ ) {
						$( 'textarea[id="translation_' + $gp.editor.current.original_id + '_' + i + '"]' ).val( $gp.editor.current.original_translations[ i ] );
					}

					$gp.editor.hide();

					return false;
				},
				keydown: function( e ) {
					return $gp.editor.keydown( e );
				},
				update_count: function( e ) {
					return $gp.editor.update_count( e );
				},
				copy: function() {
					$gp.editor.copy( $( this ) );
					return false;
				},
				copy_permalink: function() {
					$gp.editor.copy_permalink( $( this ) );
					return false;
				},
				tab: function() {
					$gp.editor.tab( $( this ) );
					return false;
				},
				newline: function() {
					$gp.editor.newline( $( this ) );
					return false;
				},
				insert_placeholder: function() {
					$gp.editor.insert_placeholder( $( this ) );
					return false;
				},
				remember_textarea: function() {
					// A button takes the focus when clicked, so the placeholder goes into the textarea used last.
					if ( $gp.editor.current ) {
						$gp.editor.current.last_textarea = this;
					}
				},
				discard_warning: function() {
					$gp.editor.discard_warning( $( this ) );
					return false;
				},
				set_status_current: function() {
					$gp.editor.set_status( $( this ), 'current' );
					return false;
				},
				set_status_rejected: function() {
					$gp.editor.set_status( $( this ), 'rejected' );
					return false;
				},
				set_status_fuzzy: function() {
					$gp.editor.set_status( $( this ), 'fuzzy' );
					return false;
				},
				set_status_changesrequested: function() {
					return false;
				},
				set_priority: function() {
					$gp.editor.set_priority( $( this ) );
					return false;
				},
			},
		};
	}( jQuery )
);

jQuery( function( $ ) {
	$gp.editor.init( $( '#translations' ) );
} );
