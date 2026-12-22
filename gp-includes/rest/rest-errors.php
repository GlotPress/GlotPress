<?php
/**
 * GlotPress REST API error registry.
 *
 * @package GlotPress
 * @subpackage REST
 * @since 4.2.0
 */

/**
 * Returns the error-code registry.
 *
 * Every code the REST API can return is declared here with its HTTP status, so the error
 * vocabulary lives in one place instead of being repeated at each call site. Codes are
 * stable and part of the public contract; see `docs/rest-api/README.md`.
 *
 * @since 4.2.0
 *
 * @return array<string,array{status:int}> Error codes mapped to their metadata.
 */
function gp_rest_error_registry() {
	return array(
		'glotpress_cannot_create_locale_glossary'  => array( 'status' => 403 ),
		'glotpress_duplicate_glossary'             => array( 'status' => 409 ),
		'glotpress_duplicate_glossary_entry'       => array( 'status' => 409 ),
		'glotpress_duplicate_permission'           => array( 'status' => 409 ),
		'glotpress_duplicate_translation'          => array( 'status' => 409 ),
		'glotpress_duplicate_translation_set'      => array( 'status' => 409 ),
		'glotpress_forbidden'                      => array( 'status' => 403 ),
		'glotpress_glossary_entry_not_found'       => array( 'status' => 404 ),
		'glotpress_glossary_entry_storage_failed'  => array( 'status' => 500 ),
		'glotpress_glossary_not_found'             => array( 'status' => 404 ),
		'glotpress_glossary_storage_failed'        => array( 'status' => 500 ),
		'glotpress_import_failed'                  => array( 'status' => 422 ),
		'glotpress_invalid_format'                 => array( 'status' => 400 ),
		'glotpress_invalid_locale'                 => array( 'status' => 400 ),
		'glotpress_invalid_pagination'             => array( 'status' => 400 ),
		'glotpress_invalid_project'                => array( 'status' => 422 ),
		'glotpress_invalid_translation'            => array( 'status' => 422 ),
		'glotpress_locale_not_found'               => array( 'status' => 404 ),
		'glotpress_original_not_found'             => array( 'status' => 404 ),
		'glotpress_original_storage_failed'        => array( 'status' => 500 ),
		'glotpress_permission_not_found'           => array( 'status' => 404 ),
		'glotpress_permission_storage_failed'      => array( 'status' => 500 ),
		'glotpress_project_has_children'           => array( 'status' => 409 ),
		'glotpress_project_not_found'              => array( 'status' => 404 ),
		'glotpress_project_storage_failed'         => array( 'status' => 500 ),
		'glotpress_settings_storage_failed'        => array( 'status' => 500 ),
		'glotpress_translation_not_found'          => array( 'status' => 404 ),
		'glotpress_translation_set_not_found'      => array( 'status' => 404 ),
		'glotpress_translation_set_storage_failed' => array( 'status' => 500 ),
		'glotpress_translation_storage_failed'     => array( 'status' => 500 ),
		'glotpress_user_not_found'                 => array( 'status' => 404 ),
		'glotpress_warning_not_found'              => array( 'status' => 404 ),
		'rest_forbidden'                           => array( 'status' => 401 ),
		'rest_invalid_json'                        => array( 'status' => 400 ),
		'rest_invalid_param'                       => array( 'status' => 400 ),
		'rest_not_logged_in'                       => array( 'status' => 401 ),
	);
}

/**
 * Creates a REST error, resolving its status from the registry.
 *
 * The signature matches `new WP_Error( $code, $message, $data )` so call sites read the
 * same way. Passed `$data` is preserved; `status` is always taken from the registry rather
 * than repeated at the call site. A code that is not registered is a programming error: it is
 * reported through `_doing_it_wrong()` and answers `500`. The message is not defaulted from
 * the registry; when none is given, a generic one is used.
 *
 * @since 4.2.0
 *
 * @param string $code    Error code.
 * @param string $message Optional. Human readable message.
 * @param array  $data    Optional. Extra error data.
 * @return WP_Error The error.
 */
function gp_rest_error( $code, $message = '', $data = array() ) {
	$registry = gp_rest_error_registry();
	$status   = null;

	if ( isset( $registry[ $code ] ) ) {
		$status = $registry[ $code ]['status'];
	}

	if ( ! is_array( $data ) ) {
		$data = array();
	}

	if ( null === $status ) {
		_doing_it_wrong(
			__FUNCTION__,
			sprintf(
				/* translators: %s: error code. */
				esc_html__( 'The REST error code "%s" is not registered in gp_rest_error_registry().', 'glotpress' ),
				esc_html( $code )
			),
			'4.2.0'
		);

		$status = 500;
	}

	$data['status'] = $status;

	if ( '' === $message ) {
		$message = __( 'An error occurred.', 'glotpress' );
	}

	return new WP_Error( $code, $message, $data );
}
