<?php
/**
 * GlotPress Format XLIFF
 *
 * @package GlotPress
 */

/**
 * Format class used to support XLIFF 1.2 files.
 *
 * Gettext concepts without an XLIFF element of their own, such as plurals and
 * context, follow the XLIFF 1.2 Representation Guide for Gettext PO.
 *
 * @link https://docs.oasis-open.org/xliff/v1.2/os/xliff-core.html
 * @link https://docs.oasis-open.org/xliff/v1.2/xliff-profile-po/xliff-profile-po-1.2-cd02.html
 *
 * @since 4.2.0
 */
class GP_Format_XLIFF extends GP_Format {

	/**
	 * XML namespace of XLIFF 1.2.
	 *
	 * @since 4.2.0
	 * @var string
	 */
	const XML_NAMESPACE = 'urn:oasis:names:tc:xliff:document:1.2';

	/**
	 * Group type of the units which hold the forms of a plural string.
	 *
	 * @since 4.2.0
	 * @var string
	 */
	const PLURAL_GROUP_TYPE = 'x-gettext-plurals';

	/**
	 * Context type of the gettext context of a string.
	 *
	 * @since 4.2.0
	 * @var string
	 */
	const MSGCTXT_CONTEXT_TYPE = 'x-gettext-msgctxt';

	/**
	 * Name of file format, used in file format dropdowns.
	 *
	 * @var string
	 */
	public $name = 'XLIFF 1.2 (.xliff)';

	/**
	 * File extension of the file format, used to autodetect formats and when creating the output file names.
	 *
	 * @var string
	 */
	public $extension = 'xliff';

	/**
	 * Alternative file extensions of the file format, used to autodetect formats.
	 *
	 * @var string[]
	 */
	public $alt_extensions = array( 'xlf' );

	/**
	 * Generates a string that contains the $entries to export in the XLIFF file format.
	 *
	 * @since 4.2.0
	 *
	 * @param GP_Project          $project         The project the strings are being exported for.
	 * @param GP_Locale           $locale          The locale object the strings are being exported for.
	 * @param GP_Translation_Set  $translation_set The translation set, not used in this format but part
	 *                                             of the scaffold of the parent object.
	 * @param Translation_Entry[] $entries         The entries to export.
	 * @return string The exported XLIFF file.
	 */
	public function print_exported_file( $project, $locale, $translation_set, $entries ) {
		$document               = new DOMDocument( '1.0', 'UTF-8' );
		$document->formatOutput = true; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

		$xliff = $document->appendChild( $document->createElementNS( self::XML_NAMESPACE, 'xliff' ) );
		$xliff->setAttribute( 'version', '1.2' );

		$file = $this->add_element( $xliff, 'file' );
		$file->setAttribute( 'original', $this->clean( $project->path ) );
		$file->setAttribute( 'source-language', 'en' );

		$language_code = $this->get_language_code( $locale );
		if ( false !== $language_code ) {
			// XLIFF language codes are BCP 47 tags, which use hyphens.
			$file->setAttribute( 'target-language', str_replace( '_', '-', $language_code ) );
		}

		$file->setAttribute( 'datatype', 'po' );

		$tool = $this->add_element( $this->add_element( $file, 'header' ), 'tool' );
		$tool->setAttribute( 'tool-id', 'glotpress' );
		$tool->setAttribute( 'tool-name', 'GlotPress' );
		$tool->setAttribute( 'tool-version', GP_VERSION );

		$body = $this->add_element( $file, 'body' );
		$ids  = array();

		foreach ( $entries as $entry ) {
			$id         = $this->get_unit_id( $entry, $ids );
			$ids[ $id ] = true;

			if ( null === $entry->plural || '' === $entry->plural ) {
				$this->add_unit( $body, $id, $entry, $entry->singular, $entry->translations[0] ?? '' );
				continue;
			}

			$group = $this->add_element( $body, 'group' );
			$group->setAttribute( 'id', $id );
			$group->setAttribute( 'restype', self::PLURAL_GROUP_TYPE );

			// At least two units, so that the file always holds the plural source too.
			$forms = max( 2, (int) $locale->nplurals );
			for ( $i = 0; $i < $forms; $i++ ) {
				$translation = $i < $locale->nplurals ? ( $entry->translations[ $i ] ?? '' ) : '';

				$this->add_unit( $group, "{$id}[{$i}]", $entry, 0 === $i ? $entry->singular : $entry->plural, $translation );
			}
		}

		return $document->saveXML();
	}

	/**
	 * Reads a set of original strings from an XLIFF file.
	 *
	 * @since 4.2.0
	 *
	 * @param string $file_name The name of the uploaded XLIFF file.
	 * @return Translations|bool The extracted originals on success, false on failure.
	 */
	public function read_originals_from_file( $file_name ) {
		$entries = $this->read_entries( $file_name );

		if ( ! $entries ) {
			return false;
		}

		foreach ( $entries->entries as $entry ) {
			$entry->translations = array();
			$entry->flags        = array();
		}

		return $entries;
	}

	/**
	 * Reads a set of translations from an XLIFF file.
	 *
	 * An XLIFF file holds the source next to its translation, so unlike other
	 * formats it doesn't need the project's originals to be matched up here.
	 *
	 * @since 4.2.0
	 *
	 * @param string     $file_name The name of the uploaded XLIFF file.
	 * @param GP_Project $project   The project object to read the translations in to.
	 * @return Translations|bool The extracted translations on success, false on failure.
	 */
	public function read_translations_from_file( $file_name, $project = null ) {
		if ( is_null( $project ) ) {
			return false;
		}

		return $this->read_entries( $file_name );
	}

	/**
	 * Reads the entries of an XLIFF file.
	 *
	 * @since 4.2.0
	 *
	 * @param string $file_name The file name.
	 * @return Translations|bool The entries, or false if the file isn't a readable XLIFF 1.2 file.
	 */
	private function read_entries( $file_name ) {
		$document = $this->load_document( $file_name );

		if ( ! $document ) {
			return false;
		}

		$entries = new Translations();

		foreach ( $this->get_descendants( $document->documentElement, 'file' ) as $file ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			$is_xcode = false;
			foreach ( $this->get_descendants( $file, 'tool' ) as $tool ) {
				$is_xcode = $is_xcode || 'com.apple.dt.xcode' === $tool->getAttribute( 'tool-id' );
			}

			foreach ( $this->get_descendants( $file, 'trans-unit' ) as $unit ) {
				// The forms of a plural string are read together, from their group.
				if ( $this->is_plural_group( $unit->parentNode ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
					continue;
				}

				$this->add_entry( $entries, array( $unit ), $unit, $is_xcode );
			}

			foreach ( $this->get_descendants( $file, 'group' ) as $group ) {
				if ( ! $this->is_plural_group( $group ) ) {
					continue;
				}

				$units = $this->get_children( $group, 'trans-unit' );
				if ( $units ) {
					$this->add_entry( $entries, $units, $group, $is_xcode );
				}
			}
		}

		// An empty result would mark every original of a project as obsolete.
		return $entries->entries ? $entries : false;
	}

	/**
	 * Parses an XLIFF file.
	 *
	 * @since 4.2.0
	 *
	 * @param string $file_name The file name.
	 * @return DOMDocument|bool The document, or false if it can't be parsed.
	 */
	private function load_document( $file_name ) {
		$this->read_error = null;

		$contents = file_get_contents( $file_name );

		if ( ! $contents ) {
			return false;
		}

		$errors = libxml_use_internal_errors( true );
		libxml_clear_errors();

		$document = new DOMDocument();
		$loaded   = $document->loadXML( $contents, LIBXML_NONET );
		$error    = libxml_get_last_error();

		libxml_clear_errors();
		libxml_use_internal_errors( $errors );

		if ( ! $loaded ) {
			if ( $error ) {
				$this->read_error = array(
					'line'    => $error->line,
					'strings' => 0,
				);
			}

			return false;
		}

		// XLIFF doesn't use a document type declaration, and one can define entities.
		// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		if ( $document->doctype || 'xliff' !== $document->documentElement->localName ) {
			return false;
		}

		return $document;
	}

	/**
	 * Adds the string held by one unit, or by the units of a plural group.
	 *
	 * @since 4.2.0
	 *
	 * @param Translations $entries  The entries to add to.
	 * @param DOMElement[] $units    The unit, or the units of the plural forms in their order.
	 * @param DOMElement   $element  The element which identifies the string: the unit or the group.
	 * @param bool         $is_xcode Whether Xcode created the file.
	 */
	private function add_entry( $entries, $units, $element, $is_xcode ) {
		$unit = $units[0];

		if ( 'no' === $unit->getAttribute( 'translate' ) ) {
			return;
		}

		$singular = $this->get_child_text( $unit, 'source' );

		if ( null === $singular || '' === $singular ) {
			return;
		}

		$entry = new Translation_Entry();

		$entry->singular     = $singular;
		$entry->context      = $this->get_context( $unit, $element, $is_xcode );
		$entry->translations = array();

		if ( $this->is_plural_group( $element ) ) {
			$entry->is_plural = true;
			$entry->plural    = isset( $units[1] ) ? $this->get_child_text( $units[1], 'source' ) : $singular;
		}

		$translations = array();

		foreach ( $units as $form ) {
			$target = $this->get_children( $form, 'target' )[0] ?? null;
			$state  = $target ? $target->getAttribute( 'state' ) : '';

			// Tools fill a target which still needs a translation with a copy of the source.
			if ( ! $target || in_array( $state, array( 'new', 'needs-translation' ), true ) ) {
				$translations[] = '';
				continue;
			}

			$translations[] = $target->textContent; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

			if ( gp_startswith( $state, 'needs-' ) && ! in_array( 'fuzzy', $entry->flags, true ) ) {
				$entry->flags[] = 'fuzzy';
			}
		}

		while ( $translations && '' === end( $translations ) ) {
			array_pop( $translations );
		}

		$entry->translations = $translations;

		foreach ( $this->get_children( $unit, 'note' ) as $note ) {
			$entry->extracted_comments .= ( $entry->extracted_comments ? "\n" : '' ) . $note->textContent; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		}

		foreach ( $this->get_children( $unit, 'context-group' ) as $group ) {
			$reference = array();
			foreach ( $this->get_children( $group, 'context' ) as $context ) {
				$reference[ $context->getAttribute( 'context-type' ) ] = $context->textContent; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			}

			if ( isset( $reference['sourcefile'] ) ) {
				$line                = isset( $reference['linenumber'] ) ? ':' . $reference['linenumber'] : '';
				$entry->references[] = $reference['sourcefile'] . $line;
			}
		}

		$entries->add_entry( $entry );
	}

	/**
	 * Gets the context of a string.
	 *
	 * A gettext context comes first, then the resource name. Xcode identifies a
	 * string by the ID of its unit, so for its files the ID is the context.
	 *
	 * @since 4.2.0
	 *
	 * @param DOMElement $unit     The first unit of the string.
	 * @param DOMElement $element  The unit or the plural group of the string.
	 * @param bool       $is_xcode Whether Xcode created the file.
	 * @return string|null The context, or null if the string has none.
	 */
	private function get_context( $unit, $element, $is_xcode ) {
		foreach ( $this->get_children( $unit, 'context-group' ) as $group ) {
			foreach ( $this->get_children( $group, 'context' ) as $context ) {
				if ( self::MSGCTXT_CONTEXT_TYPE === $context->getAttribute( 'context-type' ) ) {
					return $context->textContent; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				}
			}
		}

		foreach ( array( $element, $unit ) as $named ) {
			if ( '' !== $named->getAttribute( 'resname' ) ) {
				return $named->getAttribute( 'resname' );
			}
		}

		return $is_xcode && '' !== $element->getAttribute( 'id' ) ? $element->getAttribute( 'id' ) : null;
	}

	/**
	 * Gets the ID for the unit of an entry, which has to be unique in the file.
	 *
	 * @since 4.2.0
	 *
	 * @param Translation_Entry $entry The entry.
	 * @param array             $used  The IDs already in use, as keys.
	 * @return string The context if it can serve as the ID, otherwise a hash.
	 */
	private function get_unit_id( $entry, $used ) {
		$context = (string) $entry->context;

		if ( '' !== $context && ! isset( $used[ $context ] ) ) {
			return $this->clean( $context );
		}

		return md5( $context . "\4" . $entry->singular );
	}

	/**
	 * Adds a translation unit.
	 *
	 * @since 4.2.0
	 *
	 * @param DOMElement        $parent_element The body or plural group.
	 * @param string            $id             The unit ID.
	 * @param Translation_Entry $entry          The entry the unit belongs to.
	 * @param string            $source         The source text.
	 * @param string            $translation    The translation, or an empty string.
	 */
	private function add_unit( $parent_element, $id, $entry, $source, $translation ) {
		$unit = $this->add_element( $parent_element, 'trans-unit' );
		$unit->setAttribute( 'id', $id );
		$unit->setAttributeNS( 'http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve' );

		$has_context = null !== $entry->context && '' !== $entry->context;

		if ( $has_context ) {
			$unit->setAttribute( 'resname', $this->clean( $entry->context ) );
		}

		$status = $entry->translation_status ?? '';

		if ( 'current' === $status ) {
			$unit->setAttribute( 'approved', 'yes' );
		}

		$this->add_element( $unit, 'source', $source );

		if ( null !== $translation && '' !== $translation ) {
			$target = $this->add_element( $unit, 'target', $translation );
			$target->setAttribute( 'state', 'fuzzy' === $status ? 'needs-review-translation' : 'translated' );
		}

		if ( $has_context ) {
			$group = $this->add_element( $unit, 'context-group' );
			$group->setAttribute( 'purpose', 'information' );
			$this->add_context( $group, self::MSGCTXT_CONTEXT_TYPE, $entry->context );
		}

		foreach ( $entry->references as $reference ) {
			$group = $this->add_element( $unit, 'context-group' );
			$group->setAttribute( 'purpose', 'location' );

			if ( preg_match( '/^(.+):(\d+)$/', $reference, $matches ) ) {
				$this->add_context( $group, 'sourcefile', $matches[1] );
				$this->add_context( $group, 'linenumber', $matches[2] );
			} else {
				$this->add_context( $group, 'sourcefile', $reference );
			}
		}

		if ( $entry->extracted_comments ) {
			$this->add_element( $unit, 'note', $entry->extracted_comments )->setAttribute( 'from', 'developer' );
		}
	}

	/**
	 * Adds a context element to a context group.
	 *
	 * @since 4.2.0
	 *
	 * @param DOMElement $group The context group.
	 * @param string     $type  The context type.
	 * @param string     $value The value.
	 */
	private function add_context( $group, $type, $value ) {
		$this->add_element( $group, 'context', $value )->setAttribute( 'context-type', $type );
	}

	/**
	 * Appends an element of the XLIFF namespace.
	 *
	 * @since 4.2.0
	 *
	 * @param DOMElement  $parent_element The parent element.
	 * @param string      $name           The element name.
	 * @param string|null $text           Optional. The text content.
	 * @return DOMElement The new element.
	 */
	private function add_element( $parent_element, $name, $text = null ) {
		$document = $parent_element->ownerDocument; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$element  = $parent_element->appendChild( $document->createElementNS( self::XML_NAMESPACE, $name ) );

		if ( null !== $text ) {
			$element->appendChild( $document->createTextNode( $this->clean( $text ) ) );
		}

		return $element;
	}

	/**
	 * Removes what an XML document can't contain.
	 *
	 * @since 4.2.0
	 *
	 * @param string $value The value.
	 * @return string The value as valid UTF-8, without forbidden characters.
	 */
	private function clean( $value ) {
		$value = wp_check_invalid_utf8( (string) $value, true );

		return preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value );
	}

	/**
	 * Whether a node is the group of a plural string.
	 *
	 * @since 4.2.0
	 *
	 * @param DOMNode $node The node.
	 * @return bool
	 */
	private function is_plural_group( $node ) {
		return $node instanceof DOMElement && self::PLURAL_GROUP_TYPE === $node->getAttribute( 'restype' ) && 'group' === $node->localName; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
	}

	/**
	 * Gets the descendant elements with a name, whatever their namespace.
	 *
	 * Not getElementsByTagNameNS(), which before PHP 8.0 leaves out elements without
	 * a namespace when asked for any namespace.
	 *
	 * @since 4.2.0
	 *
	 * @param DOMElement $element The element to search in.
	 * @param string     $name    The element name.
	 * @return DOMNodeList
	 */
	private function get_descendants( $element, $name ) {
		$xpath = new DOMXPath( $element->ownerDocument ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

		return $xpath->query( ".//*[local-name()='$name']", $element );
	}

	/**
	 * Gets the direct child elements with a name.
	 *
	 * Only direct children, because `alt-trans` holds its own `source` and `target`.
	 *
	 * @since 4.2.0
	 *
	 * @param DOMElement $element The parent element.
	 * @param string     $name    The element name.
	 * @return DOMElement[]
	 */
	private function get_children( $element, $name ) {
		$children = array();

		foreach ( $element->childNodes as $child ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			if ( $child instanceof DOMElement && $name === $child->localName ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				$children[] = $child;
			}
		}

		return $children;
	}

	/**
	 * Gets the text of the first direct child element with a name.
	 *
	 * @since 4.2.0
	 *
	 * @param DOMElement $element The parent element.
	 * @param string     $name    The element name.
	 * @return string|null The text, or null if there is no such child.
	 */
	private function get_child_text( $element, $name ) {
		$child = $this->get_children( $element, $name )[0] ?? null;

		return $child ? $child->textContent : null; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
	}
}

GP::$formats['xliff'] = new GP_Format_XLIFF();
