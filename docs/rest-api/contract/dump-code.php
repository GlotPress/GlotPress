<?php
/**
 * Prints the REST contract as the controllers register it, without going through HTTP.
 *
 * Run by contract/run.sh with `wp eval-file`. Unlike the route index, this reads the raw
 * handler definitions, so keywords WordPress leaves out of the index are visible too.
 *
 * @package GlotPress
 */

$gp_contract = array();

foreach ( rest_get_server()->get_routes() as $gp_route => $gp_handlers ) {
	if ( 0 !== strpos( $gp_route, '/' . GP_REST_NAMESPACE . '/' ) ) {
		continue;
	}

	$gp_options = rest_get_server()->get_route_options( $gp_route );
	$gp_entry   = array(
		'operations' => array(),
		'schema'     => isset( $gp_options['schema'] ) ? call_user_func( $gp_options['schema'] ) : null,
	);

	foreach ( $gp_handlers as $gp_handler ) {
		foreach ( array_keys( $gp_handler['methods'] ) as $gp_method ) {
			$gp_args = array();
			foreach ( $gp_handler['args'] as $gp_name => $gp_arg ) {
				unset( $gp_arg['validate_callback'], $gp_arg['sanitize_callback'] );
				$gp_args[ $gp_name ] = $gp_arg;
			}
			$gp_entry['operations'][ $gp_method ] = (object) $gp_args;
		}
	}

	$gp_contract[ $gp_route ] = $gp_entry;
}

echo wp_json_encode( $gp_contract );
