<?php
/**
 * GlotPress REST API bootstrap.
 *
 * Registers the controllers on the WordPress REST server.
 *
 * @package GlotPress
 * @subpackage REST
 * @since 4.2.0
 */

/**
 * Returns the controller classes that make up the REST API.
 *
 * New controllers are added here once, in the order they should be registered.
 *
 * @since 4.2.0
 *
 * @return string[] Controller class names.
 */
function gp_rest_get_controllers() {
	return array(
		'GP_REST_Formats_Controller',
		'GP_REST_Locales_Controller',
		'GP_REST_Projects_Controller',
		'GP_REST_Translation_Sets_Controller',
		'GP_REST_Originals_Controller',
		'GP_REST_Translations_Controller',
		'GP_REST_Glossaries_Controller',
		'GP_REST_Glossary_Entries_Controller',
		'GP_REST_Settings_Controller',
		'GP_REST_Permissions_Controller',
	);
}

/**
 * Loads the REST controllers and registers their routes.
 *
 * Loads the compatibility code and the base controller before the resource controllers.
 *
 * @since 4.2.0
 */
function gp_rest_load_controllers() {
	require_once __DIR__ . '/rest-errors.php';
	require_once __DIR__ . '/rest-compat.php';

	require_once __DIR__ . '/class-gp-rest-controller-base.php';
	require_once __DIR__ . '/class-gp-rest-controller.php';
	require_once __DIR__ . '/class-gp-rest-formats-controller.php';
	require_once __DIR__ . '/class-gp-rest-locales-controller.php';
	require_once __DIR__ . '/class-gp-rest-projects-controller.php';
	require_once __DIR__ . '/class-gp-rest-translation-sets-controller.php';
	require_once __DIR__ . '/class-gp-rest-originals-controller.php';
	require_once __DIR__ . '/class-gp-rest-translations-controller.php';
	require_once __DIR__ . '/class-gp-rest-glossaries-controller.php';
	require_once __DIR__ . '/class-gp-rest-glossary-entries-controller.php';
	require_once __DIR__ . '/class-gp-rest-settings-controller.php';
	require_once __DIR__ . '/class-gp-rest-permissions-controller.php';

	foreach ( gp_rest_get_controllers() as $controller_class ) {
		$controller = new $controller_class();
		$controller->register_routes();
	}
}
add_action( 'rest_api_init', 'gp_rest_load_controllers' );
