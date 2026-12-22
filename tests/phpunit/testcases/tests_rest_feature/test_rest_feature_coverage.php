<?php
/**
 * Checks that every documented outcome has a feature test.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

/**
 * @group rest-feature
 */
class GP_Test_REST_Feature_Coverage extends GP_UnitTestCase {

	/**
	 * Every row of every README status table, and every success, is asserted by a feature test.
	 *
	 * An outcome is an operation, a status and an error code. The tests name the ones they
	 * reach through `assertOutcome()` with literal arguments, which this test reads from the source.
	 */
	public function test_every_documented_outcome_has_a_feature_test() {
		$documented = $this->documented_outcomes();
		$tested     = $this->tested_outcomes();

		$this->assertGreaterThan( 200, count( $documented ) );
		$this->assertSame( array(), array_values( array_diff( $documented, $tested ) ), 'Documented outcomes without a feature test.' );
	}

	/**
	 * Lists the outcomes the README documents.
	 *
	 * @return string[] Outcomes, e.g. `GET /projects/{id} 404 glotpress_project_not_found`.
	 */
	protected function documented_outcomes() {
		$readme   = file_get_contents( dirname( __DIR__, 4 ) . '/docs/rest-api/README.md' );
		$outcomes = array();

		foreach ( array_slice( preg_split( '/^### /m', $readme ), 1 ) as $section ) {
			$heading = strtok( $section, "\n" );

			preg_match_all( '/`((?:GET|POST|PATCH|DELETE) \/[^`]+)`/', $heading, $operations );
			preg_match_all( '/^\| `(\d{3})` \| (?:`([^`]+)`|—) \| (.+) \|$/m', $section, $rows, PREG_SET_ORDER );

			foreach ( $operations[1] as $operation ) {
				foreach ( $rows as $row ) {
					if ( $this->applies_to( $operation, $row[2], $row[3], count( $operations[1] ) > 1 ) ) {
						$outcomes[] = trim( $operation . ' ' . $row[1] . ' ' . $row[2] );
					}
				}
			}
		}

		return array_values( array_unique( $outcomes ) );
	}

	/**
	 * Tells whether a status row applies to an operation of a section that documents a pair.
	 *
	 * Import and export pairs share one table; a row about one of them says so.
	 *
	 * @param string $operation The operation.
	 * @param string $code      The error code.
	 * @param string $when      The row's description.
	 * @param bool   $is_pair   Whether the section documents several operations.
	 * @return bool Whether the row applies.
	 */
	protected function applies_to( $operation, $code, $when, $is_pair ) {
		if ( ! $is_pair ) {
			return true;
		}

		$is_file = '-file' === substr( $operation, -5 );

		if ( 'glotpress_invalid_format' === $code ) {
			return $is_file;
		}

		if ( 0 === strpos( $when, 'The import endpoint could not write' ) && false === strpos( $when, ', or ' ) ) {
			return ! $is_file;
		}

		// The file twins of the item routes register no required argument: `file` is an upload.
		if ( 'rest_missing_callback_param' === $code && $is_file && false !== strpos( $operation, '{id}' ) ) {
			return false;
		}

		if ( 'rest_invalid_param' === $code && 'POST /glossary-entries/import' === $operation ) {
			return false;
		}

		return true;
	}

	/**
	 * Lists the outcomes the feature tests assert.
	 *
	 * @return string[] Outcomes.
	 */
	protected function tested_outcomes() {
		$outcomes = array();

		foreach ( glob( __DIR__ . '/test_*.php' ) as $file ) {
			preg_match_all( '/assertOutcome\(\s*\'([A-Z]+ [^\']+)\',\s*(\d{3}),\s*\'([a-z_]*)\'/', file_get_contents( $file ), $calls, PREG_SET_ORDER );

			foreach ( $calls as $call ) {
				$outcomes[] = trim( $call[1] . ' ' . $call[2] . ' ' . $call[3] );
			}
		}

		return array_values( array_unique( $outcomes ) );
	}
}
