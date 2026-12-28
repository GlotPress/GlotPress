<?php
/**
 * GlotPress CLI Command to Import Originals
 *
 * @package GlotPress
 */

/**
 * WP-CLI command class to import originals into a project in GlotPress.
 */
class GP_CLI_Import_Originals extends WP_CLI_Command {
	/**
	 * Import originals for a project from a file
	 *
	 * ## OPTIONS
	 *
	 * <project>
	 * : Project name
	 *
	 * <file>
	 * : File to import from
	 *
	 * [--format=<format>]
	 * : Accepted values: po, mo, android, resx, strings. Default: po
	 *
	 * @param string[] $args       Positional arguments.
	 * @param array    $assoc_args Associative arguments.
	 */
	public function __invoke( $args, $assoc_args ) {
		// Double-check for compatibility.
		if ( '-p' === $args[0] || '-f' === $args[1] ) {
			WP_CLI::error( __( '-p and -f are no longer required and should be removed.', 'glotpress' ) );
		}

		$project = GP::$project->by_path( $args[0] );
		if ( ! $project ) {
			WP_CLI::error( __( 'Project not found!', 'glotpress' ) );
		}

		$format = isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'po';
		$format = gp_array_get( GP::$formats, $format, null );
		if ( ! $format ) {
			WP_CLI::error( __( 'No such format.', 'glotpress' ) );
		}

		$translations = $format->read_originals_from_file( $args[1], $project );
		if ( ! $translations ) {
			WP_CLI::error( trim( __( "Couldn't load translations from file!", 'glotpress' ) . ' ' . $format->get_read_error_message() ) );
		}

		list( $originals_added, $originals_existing, $originals_fuzzied, $originals_obsoleted, $originals_error ) = GP::$original->import_for_project( $project, $translations );

		$notice = sprintf(
			/* translators: 1: number added, 2: number updated, 3: number fuzzied, 4: number obsoleted */
			__( '%1$s new strings added, %2$s updated, %3$s fuzzied, and %4$s obsoleted.', 'glotpress' ),
			$originals_added,
			$originals_existing,
			$originals_fuzzied,
			$originals_obsoleted
		);

		if ( $originals_error ) {
			$notice = ' ' . sprintf(
				/* translators: %s: number of errors */
				_n( '%s new string was not imported due to an error.', '%s new strings were not imported due to an error.', $originals_error, 'glotpress' ),
				$originals_error
			);
		}

		WP_CLI::line( $notice );
	}
}
