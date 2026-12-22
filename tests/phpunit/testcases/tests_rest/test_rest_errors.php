<?php
/**
 * Tests for the REST API error registry.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

/**
 * @covers ::gp_rest_error
 * @covers ::gp_rest_error_registry
 */
class GP_Test_REST_Errors extends GP_UnitTestCase_REST {

	/**
	 * Error codes WordPress core emits itself; they need no registry entry.
	 *
	 * @var string[]
	 */
	const CORE_CODES = array(
		'rest_no_route',
		'rest_invalid_param',
		'rest_missing_callback_param',
		'rest_forbidden',
		'rest_not_logged_in',
	);

	/**
	 * Collects every error code literal used in `gp-includes/rest/*.php`.
	 *
	 * Codes passed to `not_found_error( 'resource' )` expand to `glotpress_<resource>_not_found`.
	 * `rest-errors.php` itself is skipped: it holds the registry, not usages.
	 *
	 * @return array<string,string[]> Codes mapped to the files that use them.
	 */
	protected function used_codes() {
		$used = array();

		foreach ( glob( GP_PATH . 'gp-includes/rest/*.php' ) as $file ) {
			if ( 'rest-errors.php' === basename( $file ) ) {
				continue;
			}

			$source = file_get_contents( $file );

			$patterns = array(
				'/\bgp_rest_error\(\s*\'([a-z_]+)\'\s*[,)]/',
				'/\bnew WP_Error\(\s*\'([a-z_]+)\'\s*[,)]/',
				'/\bnot_found_error\(\s*\'([a-z_]+)\'\s*[,)]/',
			);

			foreach ( $patterns as $i => $pattern ) {
				preg_match_all( $pattern, $source, $matches );

				foreach ( $matches[1] as $code ) {
					if ( 2 === $i ) {
						$code = 'glotpress_' . $code . '_not_found';
					}

					$used[ $code ][] = basename( $file );
				}
			}
		}

		return $used;
	}

	public function test_every_used_code_is_registered() {
		$registry = gp_rest_error_registry();
		$unknown  = array();

		foreach ( $this->used_codes() as $code => $files ) {
			if ( isset( $registry[ $code ] ) || in_array( $code, self::CORE_CODES, true ) ) {
				continue;
			}

			$unknown[ $code ] = implode( ', ', array_unique( $files ) );
		}

		$this->assertSame( array(), $unknown, 'Codes used but missing from gp_rest_error_registry().' );
	}

	public function test_every_registered_code_is_used() {
		$used   = $this->used_codes();
		$unused = array();

		foreach ( array_keys( gp_rest_error_registry() ) as $code ) {
			if ( ! isset( $used[ $code ] ) ) {
				$unused[] = $code;
			}
		}

		$this->assertSame( array(), $unused, 'Registered codes that nothing in gp-includes/rest uses.' );
	}

	public function test_scan_finds_the_codes() {
		$used = $this->used_codes();

		$this->assertArrayHasKey( 'glotpress_forbidden', $used );
		$this->assertArrayHasKey( 'glotpress_project_not_found', $used );
		$this->assertArrayHasKey( 'rest_invalid_json', $used );
	}

	public function test_registered_code_gets_its_status() {
		$error = gp_rest_error( 'glotpress_duplicate_glossary', 'Duplicate.' );

		$this->assertSame( 409, $error->get_error_data()['status'] );
		$this->assertSame( 'Duplicate.', $error->get_error_message() );
	}

	public function test_invalid_json_is_registered_as_400() {
		$this->assertSame( 400, gp_rest_error_registry()['rest_invalid_json']['status'] );
	}

	public function test_an_unregistered_not_found_code_is_flagged_too() {
		$this->setExpectedIncorrectUsage( 'gp_rest_error' );

		$error = gp_rest_error( 'glotpress_widget_not_found', 'No widget.' );

		$this->assertSame( 500, $error->get_error_data()['status'] );
	}

	public function test_unregistered_code_is_flagged_and_gets_500() {
		$this->setExpectedIncorrectUsage( 'gp_rest_error' );

		$error = gp_rest_error( 'glotpress_made_up_code', 'Oops.' );

		$this->assertSame( 500, $error->get_error_data()['status'] );
		$this->assertSame( 'glotpress_made_up_code', $error->get_error_code() );
	}

	public function test_caller_data_is_preserved_but_status_comes_from_the_registry() {
		$error = gp_rest_error( 'glotpress_project_has_children', 'Has children.', array( 'status' => 200, 'children' => 3 ) );

		$this->assertSame( 409, $error->get_error_data()['status'] );
		$this->assertSame( 3, $error->get_error_data()['children'] );
	}
}
