<?php
/**
 * Assertions against the OpenAPI document of the REST API.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

/**
 * Loads `docs/rest-api/openapi.yaml` and checks responses against its schemas.
 *
 * @since 4.2.0
 */
trait GP_REST_OpenAPI_Assertions {

	/**
	 * Checks a response value against a documented schema, recursively.
	 *
	 * Undocumented keys fail, apart from `_links`, which WordPress adds to every item.
	 *
	 * @param mixed  $value    Actual response value.
	 * @param array  $schema   Documented schema.
	 * @param array  $document The whole document, to resolve `$ref`s.
	 * @param string $path     Optional. Where the value is, for the failure messages.
	 */
	protected function assert_response_matches_schema( $value, $schema, $document, $path = 'body' ) {
		if ( isset( $schema['$ref'] ) ) {
			$name   = substr( $schema['$ref'], strlen( '#/components/schemas/' ) );
			$schema = $document['components']['schemas'][ $name ] + $schema;
		}

		if ( isset( $schema['allOf'] ) ) {
			$name    = substr( $schema['allOf'][0]['$ref'], strlen( '#/components/schemas/' ) );
			$schema += $document['components']['schemas'][ $name ];
		}

		if ( null === $value ) {
			$this->assertContains( 'null', $this->documented_types( $schema ), "{$path} is null but not documented as nullable." );
			return;
		}

		$types = array(
			'boolean' => is_bool( $value ),
			'integer' => is_int( $value ),
			'number'  => is_int( $value ) || is_float( $value ),
			'string'  => is_string( $value ),
			'array'   => is_array( $value ) && array_values( $value ) === $value,
			'object'  => is_array( $value ) && ( array() === $value || array_values( $value ) !== $value ),
		);

		$documented = $this->documented_types( $schema );
		$this->assertNotEmpty( array_intersect( $documented, array_keys( array_filter( $types ) ) ), "{$path} must be " . implode( ' or ', $documented ) . ', got ' . gettype( $value ) . '.' );

		if ( isset( $schema['enum'] ) ) {
			$this->assertContains( $value, $schema['enum'], "{$path} is not a documented value." );
		}

		if ( $types['object'] && isset( $schema['properties'] ) ) {
			foreach ( isset( $schema['required'] ) ? $schema['required'] : array() as $key ) {
				$this->assertArrayHasKey( $key, $value, "{$path}.{$key} is required." );
			}

			foreach ( $value as $key => $item ) {
				if ( '_links' === $key ) {
					continue;
				}

				$this->assertArrayHasKey( $key, $schema['properties'], "{$path}.{$key} is not documented." );
				$this->assert_response_matches_schema( $item, $schema['properties'][ $key ], $document, "{$path}.{$key}" );
			}
		} elseif ( $types['array'] && ! empty( $schema['items'] ) ) {
			foreach ( $value as $index => $item ) {
				$this->assert_response_matches_schema( $item, $schema['items'], $document, "{$path}[{$index}]" );
			}
		}
	}

	/**
	 * Lists the type names a documented schema allows, `null` included.
	 *
	 * @param array $schema Documented schema.
	 * @return string[] The type names.
	 */
	protected function documented_types( $schema ) {
		$types = isset( $schema['type'] ) ? (array) $schema['type'] : array();

		foreach ( isset( $schema['anyOf'] ) ? $schema['anyOf'] : array() as $option ) {
			$types = array_merge( $types, $this->documented_types( $option ) );
		}

		if ( ! empty( $schema['nullable'] ) ) {
			$types[] = 'null';
		}

		return array_values( array_unique( $types ) );
	}

	/**
	 * Loads docs/rest-api/openapi.yaml.
	 *
	 * @return array The document.
	 */
	protected function load_openapi_document() {
		static $document = null;

		if ( null !== $document ) {
			return $document;
		}

		$path = dirname( __DIR__, 3 ) . '/docs/rest-api/openapi.yaml';

		$this->assertFileExists( $path );

		$document = $this->parse_yaml( file_get_contents( $path ) );

		return $document;
	}

	/**
	 * Parses the YAML subset `bin/openapi-generate.py` writes.
	 *
	 * The suite cannot rely on a YAML extension or library, so this reads the block style
	 * PyYAML emits: nested mappings, sequences (indented or not), plain, single- and
	 * double-quoted scalars, `|` block literals and empty `{}`/`[]`. Anything else throws, so a
	 * change in the generator's output style fails loudly instead of being misread.
	 *
	 * @param string $source The YAML text.
	 * @return array The parsed document.
	 */
	protected function parse_yaml( $source ) {
		$lines = explode( "\n", $source );
		$pos   = 0;

		return $this->yaml_block( $lines, $pos, 0 );
	}

	/**
	 * Moves to the next significant line and returns its indentation, or null at the end.
	 *
	 * @param string[] $lines The lines.
	 * @param int      $pos   The position, advanced past blank and comment lines.
	 * @return int|null The indentation.
	 */
	protected function yaml_peek( $lines, &$pos ) {
		$count = count( $lines );

		while ( $pos < $count ) {
			$trimmed = trim( $lines[ $pos ] );

			if ( '' !== $trimmed && '#' !== $trimmed[0] ) {
				return strlen( $lines[ $pos ] ) - strlen( ltrim( $lines[ $pos ] ) );
			}

			++$pos;
		}

		return null;
	}

	/**
	 * Parses the block starting at the current line.
	 *
	 * @param string[] $lines      The lines.
	 * @param int      $pos        The position.
	 * @param int      $min_indent The least indentation the block may have.
	 * @return mixed The parsed block, or null when there is none.
	 */
	protected function yaml_block( &$lines, &$pos, $min_indent ) {
		$indent = $this->yaml_peek( $lines, $pos );

		if ( null === $indent || $indent < $min_indent ) {
			return null;
		}

		if ( $this->yaml_is_sequence_item( ltrim( $lines[ $pos ] ) ) ) {
			return $this->yaml_sequence( $lines, $pos, $indent );
		}

		return $this->yaml_mapping( $lines, $pos, $indent );
	}

	/**
	 * Tells whether a trimmed line starts a sequence item.
	 *
	 * @param string $text The trimmed line.
	 * @return bool Whether it is a sequence item.
	 */
	protected function yaml_is_sequence_item( $text ) {
		return '-' === $text || 0 === strpos( $text, '- ' );
	}

	/**
	 * Parses a block sequence.
	 *
	 * @param string[] $lines  The lines.
	 * @param int      $pos    The position.
	 * @param int      $indent The sequence's indentation.
	 * @return array The items.
	 */
	protected function yaml_sequence( &$lines, &$pos, $indent ) {
		$items = array();

		while ( $indent === $this->yaml_peek( $lines, $pos ) ) {
			$text = ltrim( $lines[ $pos ] );

			if ( ! $this->yaml_is_sequence_item( $text ) ) {
				break;
			}

			$content = ltrim( substr( $text, 1 ) );

			if ( '' === $content ) {
				++$pos;
				$items[] = $this->yaml_block( $lines, $pos, $indent + 1 );
			} elseif ( $this->yaml_is_sequence_item( $content ) ) {
				throw new RuntimeException( 'Nested sequence items are not supported: ' . $text );
			} elseif ( preg_match( self::$yaml_key, $content ) ) {
				// A mapping that starts on the item's line: re-seat the line at its real column.
				$column         = $indent + strlen( $text ) - strlen( $content );
				$lines[ $pos ] = str_repeat( ' ', $column ) . $content;
				$items[]        = $this->yaml_mapping( $lines, $pos, $column );
			} else {
				++$pos;
				$items[] = $this->yaml_scalar( $content );
			}
		}

		return $items;
	}

	/**
	 * The shape of a `key: value` line: a quoted or plain key, then the rest.
	 *
	 * @var string
	 */
	protected static $yaml_key = '/^(\'(?:[^\']|\'\')*\'|"(?:[^"\\\\]|\\\\.)*"|[^\s\'"][^:]*?)\s*:(?:\s+(.*))?$/';

	/**
	 * Parses a block mapping.
	 *
	 * @param string[] $lines  The lines.
	 * @param int      $pos    The position.
	 * @param int      $indent The mapping's indentation.
	 * @return array The mapping.
	 */
	protected function yaml_mapping( &$lines, &$pos, $indent ) {
		$map = array();

		while ( $indent === $this->yaml_peek( $lines, $pos ) ) {
			$text = substr( $lines[ $pos ], $indent );

			if ( $this->yaml_is_sequence_item( $text ) ) {
				break;
			}

			if ( ! preg_match( self::$yaml_key, $text, $match ) ) {
				throw new RuntimeException( 'Unsupported YAML at line ' . ( $pos + 1 ) . ': ' . $text );
			}

			$key  = $this->yaml_scalar( $match[1] );
			$rest = isset( $match[2] ) ? trim( $match[2] ) : '';
			++$pos;

			if ( '' === $rest ) {
				$next = $this->yaml_peek( $lines, $pos );

				if ( null !== $next && $next > $indent ) {
					$map[ $key ] = $this->yaml_block( $lines, $pos, $indent + 1 );
				} elseif ( $indent === $next && $this->yaml_is_sequence_item( ltrim( $lines[ $pos ] ) ) ) {
					// A sequence written at its key's indentation.
					$map[ $key ] = $this->yaml_sequence( $lines, $pos, $indent );
				} else {
					$map[ $key ] = null;
				}
			} elseif ( preg_match( '/^[|>][+-]?$/', $rest ) ) {
				$map[ $key ] = $this->yaml_literal( $lines, $pos, $indent, $rest );
			} else {
				$map[ $key ] = $this->yaml_scalar( $rest );
			}
		}

		return $map;
	}

	/**
	 * Reads a `|` block literal.
	 *
	 * @param string[] $lines  The lines.
	 * @param int      $pos    The position, after the header line.
	 * @param int      $indent The indentation of the owning key.
	 * @param string   $header The block header, `|`, `|-` or `|+`.
	 * @return string The text.
	 */
	protected function yaml_literal( $lines, &$pos, $indent, $header ) {
		if ( '|' !== $header[0] ) {
			throw new RuntimeException( 'Folded block scalars are not supported.' );
		}

		$body         = array();
		$block_indent = null;
		$count        = count( $lines );

		while ( $pos < $count ) {
			$line = $lines[ $pos ];

			if ( '' === trim( $line ) ) {
				$body[] = '';
				++$pos;
				continue;
			}

			$line_indent = strlen( $line ) - strlen( ltrim( $line ) );

			if ( $line_indent <= $indent ) {
				break;
			}

			if ( null === $block_indent ) {
				$block_indent = $line_indent;
			}

			$body[] = substr( $line, $block_indent );
			++$pos;
		}

		while ( $body && '' === end( $body ) ) {
			array_pop( $body );
		}

		return implode( "\n", $body ) . ( '|-' === $header ? '' : "\n" );
	}

	/**
	 * Converts a scalar to its PHP value.
	 *
	 * @param string $text The scalar's text.
	 * @return mixed The value.
	 */
	protected function yaml_scalar( $text ) {
		$text = trim( $text );

		if ( '{}' === $text || '[]' === $text ) {
			return array();
		}

		if ( '' !== $text && "'" === $text[0] ) {
			if ( strlen( $text ) < 2 || "'" !== substr( $text, -1 ) ) {
				throw new RuntimeException( 'Unterminated quoted scalar: ' . $text );
			}

			return str_replace( "''", "'", substr( $text, 1, -1 ) );
		}

		if ( '' !== $text && '"' === $text[0] ) {
			$value = json_decode( $text );

			if ( ! is_string( $value ) ) {
				throw new RuntimeException( 'Unsupported double-quoted scalar: ' . $text );
			}

			return $value;
		}

		if ( 'null' === $text || '~' === $text ) {
			return null;
		}

		if ( 'true' === $text || 'false' === $text ) {
			return 'true' === $text;
		}

		if ( preg_match( '/^-?\d+$/', $text ) ) {
			return (int) $text;
		}

		if ( preg_match( '/^-?\d+\.\d+$/', $text ) ) {
			return (float) $text;
		}

		if ( preg_match( '/^[\[{]/', $text ) ) {
			throw new RuntimeException( 'Flow collections are not supported: ' . $text );
		}

		return $text;
	}
}
