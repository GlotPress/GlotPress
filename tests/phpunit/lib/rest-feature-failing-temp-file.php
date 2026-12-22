<?php
/**
 * Makes the next file write fail, to reach the temporary file errors of the imports.
 *
 * @package GlotPress
 * @subpackage Tests
 * @since 4.2.0
 */

/**
 * A `file://` wrapper that refuses the first file opened and then restores the real one.
 *
 * The temporary directory cannot be changed once WordPress has resolved it, so this is the only
 * way to make `file_put_contents()` fail from inside a test.
 *
 * @since 4.2.0
 */
class GP_REST_Feature_Failing_Temp_File {

	/**
	 * Stream context, set by PHP.
	 *
	 * @var resource|null
	 */
	public $context;

	/**
	 * Whether the wrapper is in place.
	 *
	 * @var bool
	 */
	private static $active = false;

	/**
	 * Sends a request whose first file write fails.
	 *
	 * The wrapper is installed only once the REST server is about to run the endpoint, so
	 * nothing WordPress loads before that is affected.
	 *
	 * @param callable $request Sends the request.
	 * @return mixed The callback's return value.
	 */
	public static function during( callable $request ) {
		$install = static function ( $response ) {
			stream_wrapper_unregister( 'file' );
			stream_wrapper_register( 'file', self::class );
			self::$active = true;

			return $response;
		};

		add_filter( 'rest_request_before_callbacks', $install );
		set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
			static function ( $number, $message ) {
				return false !== strpos( $message, 'stream_open' );
			},
			E_WARNING
		);

		try {
			return $request();
		} finally {
			restore_error_handler();
			remove_filter( 'rest_request_before_callbacks', $install );
			self::restore();
		}
	}

	private static function restore() {
		if ( self::$active ) {
			stream_wrapper_restore( 'file' );
			self::$active = false;
		}
	}

	public function stream_open() {
		self::restore();

		return false;
	}
}
