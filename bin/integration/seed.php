<?php
/**
 * Seeds the integration environment with deterministic data.
 *
 * Run inside the WordPress container:
 *
 *   docker compose -f bin/integration/docker-compose.yml run --rm cli \
 *     eval-file /var/www/html/wp-content/plugins/glotpress/bin/integration/seed.php
 *
 * The script is idempotent: if the `integration` project already exists it prints the existing
 * IDs and exits without creating duplicates.
 *
 * @package GlotPress
 * @subpackage Integration
 */

if ( ! class_exists( 'GP_Project' ) ) {
	WP_CLI::error( 'GlotPress is not loaded. Activate the plugin first.' );
}

// Make sure the GlotPress tables exist before touching the models.
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
require_once WP_PLUGIN_DIR . '/glotpress/gp-includes/schema.php';
require_once WP_PLUGIN_DIR . '/glotpress/gp-includes/install-upgrade.php';

if ( GP_DB_VERSION > (int) get_option( 'gp_db_version' ) ) {
	gp_upgrade_db();
}

/**
 * Finds a user ID by login, creating the user when missing.
 *
 * @param string $login    Login name.
 * @param string $password Password.
 * @param string $email    Email address.
 * @param string $role     WordPress role.
 * @return int User ID.
 */
function gp_integration_ensure_user( $login, $password, $email, $role = 'subscriber' ) {
	$user = get_user_by( 'login', $login );

	if ( $user ) {
		return (int) $user->ID;
	}

	$user_id = wp_insert_user(
		array(
			'user_login' => $login,
			'user_pass'  => $password,
			'user_email' => $email,
			'role'       => $role,
		)
	);

	if ( is_wp_error( $user_id ) ) {
		WP_CLI::error( $user_id->get_error_message() );
	}

	return (int) $user_id;
}

$admin_id      = gp_integration_ensure_user( 'admin', 'admin', 'admin@example.com', 'administrator' );
$translator_id = gp_integration_ensure_user( 'translator', 'translator', 'translator@example.com' );
$stranger_id   = gp_integration_ensure_user( 'stranger', 'stranger', 'stranger@example.com' );

// An admin GlotPress permission row is what makes a user a GlotPress administrator.
if ( ! GP::$permission->find_one( array( 'user_id' => $admin_id, 'action' => 'admin' ) ) ) {
	GP::$permission->create(
		array(
			'user_id' => $admin_id,
			'action'  => 'admin',
		)
	);
}

$existing = GP::$project->by_path( 'integration' );

if ( $existing ) {
	WP_CLI::log( 'Integration data already present.' );
	WP_CLI::log( 'project_id=' . $existing->id );
	WP_CLI::success( 'Nothing to do.' );
	return;
}

$project = GP::$project->create_and_select(
	array(
		'name'        => 'Integration',
		'slug'        => 'integration',
		'description' => 'Project used by the REST API integration tests.',
		'active'      => 1,
	)
);

if ( ! $project ) {
	WP_CLI::error( 'Could not create the integration project.' );
}

$child = GP::$project->create_and_select(
	array(
		'name'              => 'Integration Child',
		'slug'              => 'child',
		'description'       => 'Child project used by the REST API integration tests.',
		'parent_project_id' => $project->id,
		'active'            => 1,
	)
);

$set = GP::$translation_set->create_and_select(
	array(
		'name'       => 'German',
		'slug'       => 'default',
		'project_id' => $project->id,
		'locale'     => 'de',
	)
);

if ( ! $set ) {
	WP_CLI::error( 'Could not create the translation set.' );
}

$original_ids = array();

// The last original carries a placeholder, so the smoke tests can exercise warning and
// error validation over HTTP.
foreach ( array( 'Hello world', 'Goodbye world', 'Settings', 'Hello %s' ) as $index => $string ) {
	$original = GP::$original->create(
		array(
			'project_id' => $project->id,
			'singular'   => $string,
			'status'     => '+active',
			'priority'   => 0 === $index ? 1 : 0,
		)
	);

	if ( ! $original ) {
		WP_CLI::error( 'Could not create originals.' );
	}

	$original_ids[] = $original->id;
}

// One translated string, one waiting for review, one fuzzy.
$translations = array(
	array( 'original_id' => $original_ids[0], 'status' => 'current', 'translation' => 'Hallo Welt' ),
	array( 'original_id' => $original_ids[1], 'status' => 'waiting', 'translation' => 'Auf Wiedersehen Welt' ),
	array( 'original_id' => $original_ids[2], 'status' => 'fuzzy', 'translation' => 'Einstellungen' ),
);

foreach ( $translations as $item ) {
	GP::$translation->create(
		array(
			'original_id'        => $item['original_id'],
			'translation_set_id' => $set->id,
			'translation_0'      => $item['translation'],
			'status'             => $item['status'],
			'user_id'            => $admin_id,
		)
	);
}

$glossary = GP::$glossary->create_and_select(
	array(
		'translation_set_id' => $set->id,
		'description'        => 'Integration glossary',
	)
);

if ( ! $glossary ) {
	WP_CLI::error( 'Could not create the glossary.' );
}

GP::$glossary_entry->create(
	array(
		'glossary_id'    => $glossary->id,
		'term'           => 'world',
		'translation'    => 'Welt',
		'part_of_speech' => 'noun',
		'comment'        => 'Integration entry',
	)
);

// Permission fixtures: a translator appointed as validator on this set, as the validators
// page does (GP_Validator_Permission writes the project|locale|set-slug row format), and a
// stranger who may not.
GP::$validator_permission->create(
	array(
		'user_id'     => $translator_id,
		'action'      => 'approve',
		'project_id'  => $project->id,
		'locale_slug' => $set->locale,
		'set_slug'    => $set->slug,
	)
);

WP_CLI::log( 'project_id=' . $project->id );
WP_CLI::log( 'child_project_id=' . $child->id );
WP_CLI::log( 'translation_set_id=' . $set->id );
WP_CLI::log( 'glossary_id=' . $glossary->id );
WP_CLI::log( 'original_ids=' . implode( ',', $original_ids ) );
WP_CLI::log( 'admin_user_id=' . $admin_id );
WP_CLI::log( 'translator_user_id=' . $translator_id );
WP_CLI::log( 'stranger_user_id=' . $stranger_id );
WP_CLI::success( 'Integration data seeded.' );
