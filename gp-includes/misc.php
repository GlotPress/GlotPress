<?php
/**
 * GlotPress Miscellaneous Functions
 *
 * @package GlotPress
 */

/**
 * Retrieves a value from $_POST.
 *
 * @param string       $key           Name of post value.
 * @param string|array $default_value Optional. Value to return if `$_POST[ $key ]` doesn't exist. Default empty.
 * @return string|array Value of `$_POST[ $key ]` if exists or `$default_value`.
 */
function gp_post( $key, $default_value = '' ) {
	// phpcs:ignore WordPress.Security.NonceVerification -- Helper to retrieve item from the request.
	return wp_unslash( gp_array_get( $_POST, $key, $default_value ) );
}

/**
 * Retrieves a value from $_GET.
 *
 * @param string       $key           Name of get value.
 * @param string|array $default_value Optional. Value to return if `$_GET[ $key ]` doesn't exist. Default empty.
 * @return string|array Value of `$_GET[ $key ]` if exists or `$default_value`.
 */
function gp_get( $key, $default_value = '' ) {
	// phpcs:ignore WordPress.Security.NonceVerification -- Helper to retrieve item from the request.
	return wp_unslash( gp_array_get( $_GET, $key, $default_value ) );
}

/**
 * Prints a nonce hidden field for route actions.
 *
 * @since 2.0.0
 *
 * @see wp_nonce_field()
 *
 * @param int|string $action  Action name.
 * @param bool       $display Optional. Whether to display or return hidden form field. Default true.
 * @return string Nonce field HTML markup.
 */
function gp_route_nonce_field( $action, $display = true ) {
	return wp_nonce_field( $action, '_gp_route_nonce', true, $display );
}

/**
 * Retrieves a URL with a nonce added to URL query for route actions.
 *
 * @since 2.0.0
 *
 * @see wp_nonce_url()
 *
 * @param string     $url    URL to add nonce action.
 * @param int|string $action Action name.
 * @return string Escaped URL with nonce action added.
 */
function gp_route_nonce_url( $url, $action ) {
	return wp_nonce_url( $url, $action, $name = '_gp_route_nonce' );
}

/**
 * Retrieves a value from array.
 *
 * @param array  $items         The array to get the value from.
 * @param string $key           Name of array value.
 * @param mixed  $default_value Value to return if $items[$key] doesn't exist. Default is ''.
 * @return mixed $items[$key] if exists or $default_value
 */
function gp_array_get( $items, $key, $default_value = '' ) {
	return ( is_scalar( $key ) && isset( $items[ $key ] ) ) ? $items[ $key ] : $default_value;
}

/**
 * Retrieves a constant value or a default value if the constant isn't defined.
 *
 * @param string $name          Name of the constant.
 * @param mixed  $default_value Value to return if the constant isn't defined. Default is ''.
 * @return mixed Constant value if defined or $default_value.
 */
function gp_const_get( $name, $default_value = '' ) {
	return defined( $name ) ? constant( $name ) : $default_value;
}

/**
 * Defines a constant if it isn't already defined.
 *
 * @param string $name  Name of the constant.
 * @param mixed  $value Value to set the constant to.
 * @return bool True if the constant was defined, false if it was already defined.
 */
function gp_const_set( $name, $value ) {
	if ( defined( $name ) ) {
		return false;
	}
	define( $name, $value );
	return true;
}

/**
 * Retrieves a member variable from an object.
 *
 * @param object       $obj           The object to get the member from.
 * @param string       $key           Name of member variable.
 * @param string|array $default_value Value to return if $obj->$key doesn't exist. Default is ''.
 * @return string|array $obj->$key if exists or $default_value
 */
function gp_member_get( $obj, $key, $default_value = '' ) {
	return ( is_string( $key ) && property_exists( $obj, $key ) ) ? $obj->$key : $default_value;
}

/**
 * Makes from an array of arrays a flat array.
 *
 * @param array $values The array to flatten.
 * @return array Flattened array.
 */
function gp_array_flatten( $values ) {
	$res = array();
	foreach ( $values as $value ) {
		$res = array_merge( $res, is_array( $value ) ? gp_array_flatten( $value ) : array( $value ) );
	}
	return $res;
}

/**
 * Passes the message set through the next redirect.
 *
 * Works best for edit requests, which want to pass error message or notice back to the listing page.
 *
 * @param string $message The message to be passed.
 * @param string $key     Optional. Key for the message. You can pass several messages under different keys.
 *                        A key has one message. The default is 'notice'.
 */
function gp_notice_set( $message, $key = 'notice' ) {
	$cookie_path = '/' . ltrim( gp_url_path(), '/' ); // Make sure that the cookie path is never empty.
	gp_set_cookie( '_gp_notice_' . $key, $message, 0, $cookie_path );
}

/**
 * Retrieves a notice message, set by {@link gp_notice()}
 *
 * @param string $key Optional. Message key. The default is 'notice'.
 */
function gp_notice( $key = 'notice' ) {
	// Sanitize fields.
	$allowed_tags = array(
		'a'       => array( 'href' => true ),
		'abbr'    => array(),
		'acronym' => array(),
		'b'       => array(),
		'br'      => array(),
		'button'  => array(
			'disabled' => true,
			'name'     => true,
			'type'     => true,
			'value'    => true,
		),
		'em'      => array(),
		'i'       => array(),
		'img'     => array(
			'src'    => true,
			'width'  => true,
			'height' => true,
		),
		'p'       => array(),
		'pre'     => array(),
		's'       => array(),
		'strike'  => array(),
		'strong'  => array(),
		'sub'     => array(),
		'sup'     => array(),
		'u'       => array(),
	);

	// Adds class, id, style, title, role attributes to all of the above allowed tags.
	$allowed_tags = array_map( '_wp_add_global_attributes', $allowed_tags );

	return wp_kses( gp_array_get( GP::$redirect_notices, $key ), $allowed_tags );
}

/**
 * Populates the GP::$redirect_notices array from the cookies and clears the cookies.
 */
function gp_populate_notices() {
	GP::$redirect_notices = array();
	$prefix               = '_gp_notice_';
	$cookie_path          = '/' . ltrim( gp_url_path(), '/' ); // Make sure that the cookie path is never empty.
	foreach ( $_COOKIE as $key => $value ) {
		$suffix = substr( $key, strlen( $prefix ) );
		if ( gp_startswith( $key, $prefix ) && $suffix ) {
			GP::$redirect_notices[ $suffix ] = wp_unslash( $value );
			gp_set_cookie( $key, '', 0, $cookie_path );
		}
	}
}

/**
 * Returns an array of arrays, where the i-th array contains the i-th element from
 * each of the argument arrays. The returned array is truncated in length to the length
 * of the shortest argument array.
 *
 * Previously this function was documented as:
 *
 *      The function works only with numerical arrays.
 *
 * However this was incorrect, this function would only return an array of arrays with
 * numeric basic indexes, but would process any array whether it was numeric or reference
 * based, using the order in which the array was created as the index value to return.
 *
 * For example:
 *
 *      $first_array[] = "First"
 *      $first_array[] = "Second"
 *      $first_array[] = "Third"
 *
 *      $second_array[0]    = "Fourth"
 *      $second_array[test] = "Fifth"
 *      $second_array[1]    = "Sixth"
 *
 *      $result = gp_array_zip( $first_array, $second_array );
 *
 * Would produce:
 *
 *      $result[0][0] = "First"
 *      $result[0][1] = "Fourth"
 *      $result[1][0] = "Second"
 *      $result[1][1] = "Fifth"
 *      $result[2][0] = "Third"
 *      $result[2][1] = "Sixth"
 *
 * Instead of either failing (which is probably what should have happened) or something like:
 *
 *      $result[0][0] = "First"
 *      $result[0][1] = "Fourth"
 *      $result[1][0] = "Second"
 *      $result[1][1] = "Sixth"
 *
 * Or some other random result.
 *
 * @param array ...$args Array arguments.
 * @return array|false Array on success, false on failure.
 */
function gp_array_zip( ...$args ) {
	if ( empty( $args ) ) {
		return array();
	}

	$depth = 0;

	foreach ( $args as &$array ) {
		if ( ! is_array( $array ) ) {
			return false;
		}

		$array_size = count( $array );
		reset( $array );

		if ( 0 === $depth || $depth > $array_size ) {
			$depth = $array_size;
		}
	}

	$res = array();

	$array_count = 0;

	foreach ( $args as &$array ) {
		for ( $i = 0; $i < $depth; $i++ ) {
			$res[ $i ][ $array_count ] = current( $array );

			next( $array );
		}

		++$array_count;
	}

	return $res;
}

/**
 * Returns true if callback returns true for any item in array.
 *
 * @param callable     $callback The callback to run for each item.
 * @param array        $items    The array to iterate over.
 * @param mixed|string $arg      Optional. An additional argument to pass to the callback. Default null.
 * @return bool
 */
function gp_array_any( $callback, $items, $arg = null ) {
	foreach ( $items as $item ) {
		if ( is_array( $callback ) ) {
			if ( $callback[0]->{$callback[1]}( $item, $arg ) ) {
				return true;
			}
		} elseif ( $callback( $item, $arg ) ) {
				return true;
		}
	}
	return false;
}

/**
 * Returns true if callback returns true for all items in array.
 *
 * @param callable $callback The callback to run for each item.
 * @param array    $items    The array to iterate over.
 * @return bool
 */
function gp_array_all( $callback, $items ) {
	foreach ( $items as $item ) {
		if ( ! $callback( $item ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Logs a value to the error log.
 *
 * @param mixed $value The value to log.
 */
function gp_error_log_dump( $value ) {
	if ( is_array( $value ) || is_object( $value ) ) {
		$value = print_r( $value, true );
	}
	error_log( $value );
}

/**
 * Checks if an object has a member variable.
 *
 * @param object $instance The object to check.
 * @param string $var_name Name of member variable.
 * @return bool
 */
function gp_object_has_var( $instance, $var_name ) {
	return in_array( $var_name, array_keys( get_object_vars( $instance ) ), true );
}

/**
 * Has this translation been updated since the passed timestamp?
 *
 * @param GP_Translation_Set $translation_set Translation to check.
 * @param int                $timestamp Optional; unix timestamp to compare against. Defaults to HTTP_IF_MODIFIED_SINCE if set.
 * @return bool
 */
function gp_has_translation_been_updated( $translation_set, $timestamp = 0 ) {

	// If $timestamp isn't set, try to default to the HTTP_IF_MODIFIED_SINCE header.
	if ( ! $timestamp && isset( $_SERVER['HTTP_IF_MODIFIED_SINCE'] ) ) {
		$timestamp = gp_gmt_strtotime( wp_unslash( $_SERVER['HTTP_IF_MODIFIED_SINCE'] ) );
	}

	// If nothing to compare against, then always assume there's an update available.
	if ( ! $timestamp ) {
		return true;
	}

	return gp_gmt_strtotime( GP::$translation->last_modified( $translation_set ) ) > $timestamp;
}


/**
 * Delete translation set counts cache.
 *
 * @global bool $_wp_suspend_cache_invalidation
 *
 * @param int $id Translation set ID.
 */
function gp_clean_translation_set_cache( $id ) {
	global $_wp_suspend_cache_invalidation;

	if ( ! empty( $_wp_suspend_cache_invalidation ) ) {
		return;
	}

	wp_cache_delete( $id, 'translation_set_status_breakdown' );
	wp_cache_delete( $id, 'translation_set_last_modified' );
}

/**
 * Delete counts cache for all translation sets of a project
 *
 * @param int $project_id Project ID.
 */
function gp_clean_translation_sets_cache( $project_id ) {
	$translation_sets = GP::$translation_set->by_project_id( $project_id );

	if ( ! $translation_sets ) {
		return;
	}

	foreach ( $translation_sets as $set ) {
		gp_clean_translation_set_cache( $set->id );
	}
}


/**
 * Checks if the passed value is empty.
 *
 * @param string $value The value you want to check.
 * @return bool
 */
function gp_is_empty( $value ) {
	return empty( $value );
}

/**
 * Checks if the passed value is an empty string.
 *
 * @param string $value The value you want to check.
 * @return bool
 */
function gp_is_empty_string( $value ) {
	return '' === $value;
}

/**
 * Checks if the passed value isn't an empty string.
 *
 * @param string $value The value you want to check.
 * @return bool
 */
function gp_is_not_empty_string( $value ) {
	return '' !== $value;
}

/**
 * Checks if the passed value is a positive integer.
 *
 * @param int $value The value you want to check.
 * @return bool
 */
function gp_is_positive_int( $value ) {
	return (int) $value > 0;
}

/**
 * Checks if the passed value is an integer.
 *
 * @param int|string $value The value you want to check.
 * @return bool
 */
function gp_is_int( $value ) {
	return (bool) preg_match( '/^-?\d+$/', $value );
}

/**
 * Checks if the passed value is null.
 *
 * @param string $value The value you want to check.
 * @return bool
 */
function gp_is_null( $value ) {
	return null === $value;
}

/**
 * Checks if the passed value is not null.
 *
 * @param string $value The value you want to check.
 * @return bool
 */
function gp_is_not_null( $value ) {
	return null !== $value;
}

/**
 * Checks if the passed value is between the start and end value or is the same.
 *
 * @param string $value The value you want to check.
 * @param string $start The lower value you want to check against.
 * @param string $end   The upper value you want to check against.
 * @return bool
 */
function gp_is_between( $value, $start, $end ) {
	return $value >= $start && $value <= $end;
}

/**
 * Checks if the passed value is between the start and end value.
 *
 * @param string $value The value you want to check.
 * @param string $start The lower value you want to check against.
 * @param string $end   The upper value you want to check against.
 * @return bool
 */
function gp_is_between_exclusive( $value, $start, $end ) {
	return $value > $start && $value < $end;
}

/**
 * Checks if the passed value is one of the values in the list.
 *
 * @since 3.0.0
 *
 * @param string $value  The value you want to check.
 * @param array  $values The list of values you want to check against.
 * @return bool
 */
function gp_is_one_of( $value, $values ) {
	return in_array( $value, $values, true );
}

/**
 * Checks if the passed value has only ASCII characters.
 *
 * @since 3.0.0
 *
 * @param string $value The value you want to check.
 * @return bool
 */
function gp_is_ascii_string( $value ) {
	return preg_replace( "/[^\x20-\x7E\p{L}]/", '', $value ) === $value;
}

/**
 * Checks if the passed value starts and ends with a word character.
 *
 * @since 3.0.0
 *
 * @param string $value The value you want to check.
 * @return bool
 */
function gp_is_starting_and_ending_with_a_word_character( $value ) {
	return (bool) preg_match( '/\b' . preg_quote( $value, '/' ) . '\b/i', $value );
}

/**
 * Strips the control characters that cannot appear in exported files.
 *
 * Keeps tab, line feed and carriage return, which are legitimate in
 * translations, and removes the remaining C0 control characters and DEL.
 * 0x04 in particular is the context separator of the gettext formats,
 * and XML 1.0 cannot represent any of these characters at all.
 *
 * @since 4.2.0
 *
 * @param string $text The text to strip.
 * @return string The text without forbidden control characters.
 */
function gp_strip_forbidden_control_characters( $text ) {
	return (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', (string) $text );
}

/**
 * Acts the same as core PHP setcookie() but its arguments are run through the gp_set_cookie filter.
 *
 * If the filter returns false, setcookie() isn't called.
 *
 * @param string $name    The name of the cookie.
 * @param mixed  ...$args Additional arguments to be passed to setcookie().
 */
function gp_set_cookie( $name, ...$args ) {
	array_unshift( $args, $name );

	/**
	 * Filter whether GlotPress should set a cookie.
	 *
	 * If the filter returns false, a cookie will not be set.
	 *
	 * @since 1.0.0
	 *
	 * @param array $args {
	 *     The cookie that is about to be set.
	 *
	 *     @type string $name    The name of the cookie.
	 *     @type string $value   The value of the cookie.
	 *     @type int    $expires The time the cookie expires.
	 *     @type string $path    The path on the server in which the cookie will be available on.
	 * }
	 */
	$args = apply_filters( 'gp_set_cookie', $args );
	if ( false === $args ) {
		return;
	}

	setcookie( ...$args );
}

/**
 * Converts a string represented time/date to a utime int, adding a GMT offset if not found.
 *
 * @since 1.0.0
 *
 * @param string $value The string representation of the time to convert.
 * @return int
 */
function gp_gmt_strtotime( $value ) {
	if ( is_numeric( $value ) ) {
		return $value;
	}
	if ( ! is_string( $value ) ) {
		return -1;
	}

	if ( stristr( $value, 'utc' ) || stristr( $value, 'gmt' ) || stristr( $value, '+0000' ) ) {
		return strtotime( $value );
	}

	$time = strtotime( $value . ' +0000' );
	if ( false === $time ) {
		return strtotime( $value );
	}

	return $time;
}

/**
 * Determines the format to use based on the selected format type or by auto detection based on the file name.
 *
 * Used during import of translations and originals.
 *
 * @param string $selected_format The format that the user selected on the import page.
 * @param string $filename The filname that was uploaded by the user.
 * @return object|null A GP_Format child object or null if not found.
 */
function gp_get_import_file_format( $selected_format, $filename ) {
	$formats = GP::$formats;
	unset( $formats['php'] ); // Remove PHP format from the list of formats until we have an import process.

	$format = gp_array_get( $formats, $selected_format, null );

	if ( ! $format ) {
		$matched_ext_len = 0;

		foreach ( $formats as $format_entry ) {
			$format_extensions = $format_entry->get_file_extensions();

			foreach ( $format_extensions as $extension ) {
				$current_ext_len = strlen( $extension );

				if ( gp_endswith( $filename, $extension ) && $current_ext_len > $matched_ext_len ) {
					$format          = $format_entry;
					$matched_ext_len = $current_ext_len;
				}
			}
		}
	}

	return $format;
}

/**
 * Gets the list of format extensions prefixed with leading delimiters "." ( eg.: '.po' ).
 *
 * @since 4.0.0
 *
 * @return array   Supported format file extensions.
 */
function gp_get_format_extensions() {

	$format_extensions = array();

	// Get all the supported format extensions.
	foreach ( GP::$formats as $format ) {
		$format_extensions = array_merge( $format_extensions, $format->get_file_extensions() );
	}

	// Remove any duplicates added by alternate extensions.
	$format_extensions = array_unique( $format_extensions );

	// Prefix with delimiter ".".
	$format_extensions = preg_replace( '/^/', '.', $format_extensions );

	return $format_extensions;
}

/**
 * Displays the GlotPress administrator option in the user profile screen for WordPress administrators.
 *
 * @since 2.0.0
 *
 * @param WP_User $user The WP_User object to display the profile for.
 */
function gp_wp_profile_options( $user ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	?>
	<h2 id="glotpress"><?php _e( 'GlotPress', 'glotpress' ); ?></h2>

	<table class="form-table">
		<tr id="gp-admin">
			<th scope="row"><?php _e( 'Administrator', 'glotpress' ); ?></th>
			<td>
				<fieldset>
					<legend class="screen-reader-text"><span><?php _e( 'GlotPress Administrator', 'glotpress' ); ?></span></legend>
					<label for="gp_administrator">
						<input name="gp_administrator" type="checkbox" id="gp_administrator" value="1"<?php checked( GP::$permission->user_can( $user, 'admin' ) ); ?> />
						<?php _e( 'Grant this user administrative privileges in GlotPress.', 'glotpress' ); ?>
					</label>
				</fieldset>
			</td>
		</tr>
	</table>
	<?php
}

/**
 * Saves the settings for the GlotPress administrator option in the user profile screen for WordPress administrators.
 *
 * @since 2.0.0
 *
 * @param int $user_id The WordPress user id to save the setting for.
 */
function gp_wp_profile_options_update( $user_id ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$is_user_gp_admin = GP::$permission->user_can( $user_id, 'admin' );

	// phpcs:ignore WordPress.Security.NonceVerification.Missing
	if ( array_key_exists( 'gp_administrator', $_POST ) && ! $is_user_gp_admin ) {
		GP::$administrator_permission->create(
			array(
				'user_id'     => $user_id,
				'action'      => 'admin',
				'object_type' => null,
			)
		);
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Missing
	if ( ! array_key_exists( 'gp_administrator', $_POST ) && $is_user_gp_admin ) {
		$current_perm = GP::$administrator_permission->find_one(
			array(
				'user_id' => $user_id,
				'action'  => 'admin',
			)
		);
		$current_perm->delete();
	}
}

/**
 * Returns a multi-dimensional array with the sort by types, descriptions and SQL query for each.
 *
 * @since 2.1.0
 *
 * @return array An array of sort by field types.
 */
function gp_get_sort_by_fields() {
	$sort_fields = array(
		'original_date_added'       => array(
			'title'       => __( 'Date added (original)', 'glotpress' ),
			'sql_sort_by' => 'o.date_added %s',
		),
		'translation_date_added'    => array(
			'title'       => __( 'Date added (translation)', 'glotpress' ),
			'sql_sort_by' => 't.date_added %s',
		),
		'translation_date_modified' => array(
			'title'       => __( 'Date modified (translation)', 'glotpress' ),
			'sql_sort_by' => 't.date_modified %s',
		),
		'original'                  => array(
			'title'       => __( 'Original string', 'glotpress' ),
			'sql_sort_by' => 'o.singular %s',
		),
		'translation'               => array(
			'title'       => __( 'Translation', 'glotpress' ),
			'sql_sort_by' => 't.translation_0 %s',
		),
		'priority'                  => array(
			'title'       => __( 'Priority', 'glotpress' ),
			'sql_sort_by' => 'o.priority %s, o.date_added DESC',
		),
		'references'                => array(
			'title'       => __( 'Filename in source', 'glotpress' ),
			'sql_sort_by' => 'o.references',
		),
		'length'                    => array(
			'title'       => __( 'Original length', 'glotpress' ),
			'sql_sort_by' => 'LENGTH(o.singular) %s',
		),
		'random'                    => array(
			'title'       => __( 'Random', 'glotpress' ),
			'sql_sort_by' => 'o.priority DESC, RAND()',
		),
	);

	/**
	 * Filter the sort by list to allow plugins to add or remove sort by types.
	 *
	 * Plugins can add, remove or resort the sort by types array which is used to create
	 * the sort by drop down in the translations page.
	 *
	 * @since 2.1.0
	 *
	 * @param array $sort_fields {
	 *     A list of sort by types.
	 *
	 *     @type array $sort_type An array with two keys, 'title' is a translated description of the key and 'sql_sort_by' which is a partial SQL SORT BY clause to use.
	 * }
	 */
	return apply_filters( 'gp_sort_by_fields', $sort_fields );
}

/**
 * Sets the maximum memory limit available for translations imports.
 *
 * @since 3.0.0
 *
 * @return string The maximum memory limit.
 */
function gp_set_translations_import_max_memory_limit() {
	return '256M';
}

/**
 * Checks if a string is valid UTF-8.
 *
 * The wp_is_valid_utf8() was introduced in WordPress 6.9.0, so we need a fallback for older versions.
 * seems_utf8() was deprecated in WordPress 6.9.0.
 * See https://core.trac.wordpress.org/changeset/60630
 *
 * @since 4.1.0
 *
 * @param string $value The string to check.
 * @return bool True if the string is valid UTF-8, false otherwise.
 */
function gp_is_valid_utf8( $value ) {
	if ( function_exists( 'wp_is_valid_utf8' ) ) {
		return wp_is_valid_utf8( $value );
	}

	if ( function_exists( 'mb_check_encoding' ) ) {
		return mb_check_encoding( $value, 'UTF-8' );
	}

	return 1 === preg_match( '//u', $value );
}

/**
 * Determines whether the current user may create the locale glossary for a locale and set slug.
 *
 * A locale glossary lives on the virtual locale project (id 0), so it is authorized
 * the same way its translations are: with the `approve` permission on the set, which
 * covers GlotPress administrators and the locale's approvers.
 *
 * @param string $locale_slug The locale slug. E.g. "de".
 * @param string $set_slug    The translation set slug. E.g. "default".
 * @return bool Whether the current user may create the locale glossary.
 */
function gp_can_create_locale_glossary( $locale_slug, $set_slug ) {
	return GP::$permission->current_user_can(
		'approve',
		GP::$validator_permission->object_type,
		GP::$validator_permission->object_id( 0, $locale_slug, $set_slug )
	);
}

/**
 * Gets the pattern of a regular expression that matches plain-text URLs, without delimiters.
 *
 * A URL ends before a quote or the end of a tag, so one in an HTML attribute doesn't take the
 * rest of the tag with it.
 *
 * @since 4.2.0
 *
 * @return string The pattern, for a case-insensitive regular expression.
 */
function gp_get_url_regex_pattern() {
	return '(?:https?:\/\/|(?<![:\w])\/\/)[^\s<>"]+[a-z0-9\-_&=#\/]';
}

/**
 * Gets the pattern of a regular expression that matches placeholders like `%s`, `%1$-10.2f` or `%%`.
 *
 * Text like "50% of" or "10%-off" isn't a placeholder, though sprintf() would read it as one,
 * so the space flag isn't matched, and a flag without a width or precision only counts when
 * no letter follows the specifier. Argument number 0 makes sprintf() fail and isn't matched
 * either. The pattern has no delimiters, contains `!`, and is wrapped in a non-capturing group,
 * so it can be combined with others.
 *
 * @since 4.2.0
 *
 * @param string $specifiers Optional. Pattern of the conversion specifiers. Default the specifiers
 *                           of sprintf(), `l` of wp_sprintf(), and `@` of iOS strings.
 * @return string The pattern.
 */
function gp_get_placeholder_regex_pattern( $specifiers = '[bcdefglosuxEFGX@]' ) {
	$flags = '(?:[-+0]|\'.)';

	return '(?:%%|%(?:[1-9]\d*\$)?(?:' .
		$flags . '*+(?:\d+(?:\.\d+)?|\.\d+)(?:' . $specifiers . ')' .
		'|' . $flags . '++(?:' . $specifiers . ')(?![a-zA-Z])' .
		'|(?:' . $specifiers . ')' .
	'))';
}

/**
 * Sanitizes a timezone as offered by wp_timezone_choice().
 *
 * @since 4.2.0
 *
 * @param mixed $timezone A timezone identifier, like 'Europe/Berlin', or an offset from UTC, like 'UTC+5.5'.
 * @return string The timezone, or an empty string if it isn't valid.
 */
function gp_sanitize_timezone( $timezone ) {
	static $identifiers = null;

	if ( ! is_string( $timezone ) ) {
		return '';
	}

	if ( null === $identifiers ) {
		$identifiers = array_flip( timezone_identifiers_list( DateTimeZone::ALL_WITH_BC ) );
	}

	if ( isset( $identifiers[ $timezone ] ) || preg_match( '/^UTC[+-]\d{1,2}(?:\.\d+)?$/', $timezone ) ) {
		return $timezone;
	}

	return '';
}

/**
 * Gets the timezone of the site in the format wp_timezone_choice() offers it.
 *
 * @since 4.2.0
 *
 * @return string The timezone identifier of the site, or its offset from UTC, like 'UTC+2'.
 */
function gp_get_site_timezone_choice() {
	$timezone = get_option( 'timezone_string' );

	// Like the general settings of WordPress, which don't offer the old Etc/GMT zones and show the offset instead.
	if ( $timezone && false === strpos( $timezone, 'Etc/GMT' ) ) {
		return $timezone;
	}

	$offset = (float) get_option( 'gmt_offset' );
	if ( 0.0 === $offset ) {
		return 'UTC+0';
	}

	return 'UTC' . ( $offset < 0 ? '' : '+' ) . $offset;
}

/**
 * Gets the timezone the current user chose, or the one of the site, in the format wp_timezone_choice() offers it.
 *
 * @since 4.2.0
 *
 * @return string The timezone identifier, or an offset from UTC, like 'UTC+5.5'.
 */
function gp_get_user_timezone_choice() {
	$timezone = gp_sanitize_timezone( get_user_option( 'gp_timezone' ) );

	return '' !== $timezone ? $timezone : gp_get_site_timezone_choice();
}

/**
 * Gets the timezone of the current user, or the one of the site if the user didn't choose one.
 *
 * @since 4.2.0
 *
 * @return DateTimeZone The timezone.
 */
function gp_get_user_timezone() {
	static $timezones = array();

	$choice = gp_get_user_timezone_choice();

	if ( ! isset( $timezones[ $choice ] ) ) {
		// DateTimeZone doesn't know the offsets offered by wp_timezone_choice(), like WordPress converts its own gmt_offset.
		if ( preg_match( '/^UTC([+-])(\d+(?:\.\d+)?)$/', $choice, $matches ) ) {
			$hours           = (int) $matches[2];
			$minutes         = (int) round( ( (float) $matches[2] - $hours ) * 60 );
			$choice_timezone = sprintf( '%s%02d:%02d', $matches[1], $hours, $minutes );
		} else {
			$choice_timezone = $choice;
		}

		$timezones[ $choice ] = new DateTimeZone( $choice_timezone );
	}

	return $timezones[ $choice ];
}

/**
 * Gets the date formats a user can choose from.
 *
 * @since 4.2.0
 *
 * @return string[] The date formats.
 */
function gp_get_date_format_choices() {
	/**
	 * Filters the date formats a user can choose from.
	 *
	 * @since 4.2.0
	 *
	 * @param string[] $formats The date formats.
	 */
	return apply_filters( 'gp_date_format_choices', array( 'F j, Y', 'j. F Y', 'Y-m-d', 'm/d/Y', 'd/m/Y', 'd.m.Y' ) );
}

/**
 * Gets the date format the current user chose.
 *
 * @since 4.2.0
 *
 * @return string The date format, or an empty string if the user follows the site.
 */
function gp_get_user_date_format_choice() {
	$date_format = get_user_option( 'gp_date_format' );

	return in_array( $date_format, gp_get_date_format_choices(), true ) ? $date_format : '';
}

/**
 * Gets the date format of the current user, or the one of the site if the user didn't choose one.
 *
 * @since 4.2.0
 *
 * @return string The date format.
 */
function gp_get_user_date_format() {
	$date_format = gp_get_user_date_format_choice();

	return '' !== $date_format ? $date_format : get_option( 'date_format' );
}

/**
 * Checks whether the site uses 24-hour time, which is the default for users who didn't choose.
 *
 * @since 4.2.0
 *
 * @return bool Whether the time format of the site has a 24-hour hour.
 */
function gp_site_uses_24_hour_time() {
	return (bool) preg_match( '/(?<!\\\\)[GH]/', get_option( 'time_format' ) );
}

/**
 * Checks whether the current user uses 24-hour time, or the site if the user didn't choose.
 *
 * @since 4.2.0
 *
 * @return bool Whether the user uses 24-hour time.
 */
function gp_user_uses_24_hour_time() {
	$use_24_hour_time = get_user_option( 'gp_time_format_24h' );
	if ( false === $use_24_hour_time || '' === $use_24_hour_time ) {
		return gp_site_uses_24_hour_time();
	}

	return (bool) $use_24_hour_time;
}

/**
 * Gets the time format of the current user, which only chooses between 12-hour and 24-hour time.
 *
 * @since 4.2.0
 *
 * @return string The time format, the one of the site if the user didn't choose.
 */
function gp_get_user_time_format() {
	$use_24_hour_time = get_user_option( 'gp_time_format_24h' );
	if ( false === $use_24_hour_time || '' === $use_24_hour_time ) {
		return get_option( 'time_format' );
	}

	return $use_24_hour_time ? 'H:i' : 'g:i a';
}

/**
 * Gets the suffix rules used to match glossary terms.
 *
 * @since 4.2.0
 *
 * @return array The suffix rules for each part of speech.
 */
function gp_glossary_suffixes() {
	$suffixes = array(

		/**
		 * Array structure of suffix matcing cases:
		 *   - 'preceded'  String with value or regex pattern of what precedes the ending of the word.
		 *   - 'endings'   Array of endings to match. Key: String or regex pattern of original ending. Value: String of changed ending, can include placeholder (single %s or multiple %1$s) to represent the original ending.
		 *   - 'add'       String to add after the changed ending.
		 *
		 * Example array(
		 *   'preceded' => '[aeiou]', // Preceded by any vowel.
		 *   'endings'  => array(
		 *     'ss'     => '%s',          // Ending with '-ss'.              Add 'es'. Kiss and ki[ss]-es, pass and pa[ss]-es.
		 *     '[sxz]'  => '%s',          // Ending with '-s', '-x' or '-z'. Add 'es'. Bias and bia[s]-es, fix and fi[x]-es, quiz and qui[z]-es.
		 *     'sh'     => '%s',          // Ending with '-sh'.              Add 'es'. Dish and di[sh]-es.
		 *     'ch'     => '%s',          // Ending with '-ch'.              Add 'es'. Coach and coa[ch]-es.
		 *     '[rt]'   => '%1$s%1$sing', // Ending with '-r' or '-t'.       Doubles the consonant, add 'ing' and add 'es'. Prefer and prefe[rring]-es Visit and visi[tting]-es (non-existing matches to show the possibilies).
		 *   ),
		 *   'add'      => 'es', // Add 'es'.
		 * )
		 */

		/**
		 * Plurals of singular nouns.
		 * https://www.thefreedictionary.com/Forming-Plurals.htm.
		 * https://preply.com/en/blog/simple-rules-for-the-formation-of-plural-nouns-in-english/.
		 */
		'noun'         => array(

			// Ending in a sibilant. Suffix: '-es'.
			array(
				'preceded' => '[a-z]', // Preceded by any letter.
				'endings'  => array(
					'ss' => '%s', // Add 'es'. Kiss and kiss-es.
					'z'  => '%s', // Add 'es'. Waltz and waltz-es.
					'x'  => '%s', // Add 'es'. Box and box-es.
					'sh' => '%s', // Add 'es'. Dish and dish-es.
					'ch' => '%s', // Add 'es'. Coach and coach-es.
				),
				'add'      => 'es', // Add 'es'.
			),

			// Ending with '-y' preceded by vowel. Suffix: '-s'.
			array(
				'preceded' => '[aeiou]', // Preceded by any vowel.
				'endings'  => array(
					'y' => '%s', // Add 's'. Delay and delay-s, key and key-s, toy and toy-s, guy and guy-s.
				),
				'add'      => 's',       // Add 's'.
			),

			// Ending with '-o' and '-y' preceded by consonant. Suffix: '-es'.
			array(
				'preceded' => '[b-df-hj-np-tv-xz]', // Preceded by any consonant.
				'endings'  => array(
					'y' => 'i',  // Change to 'i-es'. Lady and ladi-es.
					'o' => '%s', // Add 'es'.         Hero and hero-es, tomato and tomato-es.
				),
				'add'      => 'es',                 // Add 'es'.
			),

			// Ending with '-f', '-fe' or '-s'. Suffix: '-es'.
			array(
				'preceded' => '[a-z]', // Preceded by any letter.
				'endings'  => array(
					'fe' => 'v',  // Change to 'v-es'. Wife and wiv-es.
					'f'  => 'v',  // Change to 'v-es'. Leaf and leav-es, wolf and wolv-es.
					's'  => '%s', // Add 'es'.         Bus and bus-es, lens and len-ses.
				),
				'add'      => 'es', // Add 'es'.
			),

			// Fallback suffix for most nouns not ended with '-s'. Suffix: '-s'.
			array(
				'preceded' => '[a-z]', // Preceded by any letter.
				'endings'  => array(
					'\w(?<!z|x|sh|ch|s|y|fe)' => '%s', // Add 's'. None of the above except 'f' because of words like 'Chief' which plural is '-s'.
				),
				'add'      => 's', // Add 's'.
			),

		),

		/**
		 * Verb tenses.
		 */
		'verb'         => array(

			/**
			 * Third-person singular for verbs.
			 */

			// Ending in a sibilant. Suffix: '-es'.
			array(
				'preceded' => '[a-z]', // Preceded by any letter.
				'endings'  => array(
					's'  => '%s', // Add 'es'. Pass and pass-es, bias and bias-es, focus and focus-es.
					'z'  => '%s', // Add 'es'. Quiz and quiz-es.
					'x'  => '%s', // Add 'es'. Fix and fix-es.
					'sh' => '%s', // Add 'es'. Push and push-es.
					'ch' => '%s', // Add 'es'. Watch and watch-es.
				),
				'add'      => 'es', // Add 'es'.
			),

			// Ending with '-y' preceded by vowel. Suffix: '-s'.
			array(
				'preceded' => '[aeiou]', // Preceded by any vowel.
				'endings'  => array(
					'y' => '%s', // Add 's'. Play and play-s.
				),
				'add'      => 's',       // Add 's'.
			),

			// Ending with '-o' and '-y' preceded by consonant. Suffix: '-es'.
			array(
				'preceded' => '[b-df-hj-np-tv-xz]', // Preceded by any consonant.
				'endings'  => array(
					'y' => 'i',  // Change to 'i-es'. Try and tri-es.
					'o' => '%s', // Add 'es'.         Go and go-es, do and do-es.
				),
				'add'      => 'es',                 // Add 'es'.
			),

			// Fallback suffix for most verbs. Suffix: '-s'.
			array(
				'preceded' => '[a-z]', // Preceded by any letter.
				'endings'  => array(
					'\w(?<!z|x|sh|ch|s|y|o)' => '%s', // Add 's'. None of the above. Format and format-s, make and make-s, pull and pull-s.
				),
				'add'      => 's',  // Add 's'.
			),

			/**
			 * Past simple tense and past participle of verbs.
			 */

			// Not ending with '-e', and ending with '-e'. Suffix '-ed'.
			array(
				'preceded' => '[a-z]', // Preceded by any letter.
				'endings'  => array(
					// Not ending with '-e'.
					'\w(?<!e)' => '%s', // Add 'ed'.       Fix and fix-ed, push and push-ed.
					// Ending with '-e'.
					'e'        => '',   // Change to 'ed'. Contribute and contribut-ed, delete and delet-ed.
				),
				'add'      => 'ed', // Add 'ed'.
			),

			// Ending with consonant preceded by vowel, independently of the stressed syllable. Suffix: '-ed'.
			array(
				'preceded' => '[aeiou]', // Preceded by any vowel.
				'endings'  => array(
					'[b-df-hj-np-tv-xz]' => '%s', // Add 'ed'. Visit and visit-ed, develop and develop-ed.
				),
				'add'      => 'ed', // Add 'ed'.
			),

			// Ending with consonant preceded by vowel, independently of the stressed syllable. Suffix: Repeat ending consonant and '-ed'.
			array(
				'preceded' => '[aeiou]', // Preceded by any vowel.
				'endings'  => array(
					'[b-df-hj-np-tv-xz]' => '%1$s%1$s', // Double ending consonant and add 'ed'. Commit and committ-ed, prefer and preferr-ed, travel and travell-ed.
				),
				'add'      => 'ed', // Add 'ed'.
			),

			/**
			 * Present participle and gerund of verbs.
			 */

			// Not ending with '-e', ending with '-ee', '-ye' or '-oe', and ending with '-e'. Suffix '-ing'.
			array(
				'preceded' => '[a-z]', // Preceded by any letter.
				'endings'  => array(
					// Not ending with '-e'.
					'\w(?<!e)' => '%s', // Add 'ing'.        Fix and fix-ing, push and push-ing.
					// Ending with '-ee', '-ye' or '-oe'.
					'ee'       => '%s', // Add 'ing'.        Agree and agree-ing, see and see-ing.
					'ye'       => '%s', // Add 'ing'.        Dye and dye-ing.
					'oe'       => '%s', // Add 'ing'.        Tiptoe and tiptoe-ing.
					// Ending with single '-e'.
					'e'        => '',   // Change to 'ing'. Contribute and contribut-ing, delete and delet-ing, care and car-ing.
				),
				'add'      => 'ing', // Add 'ing'.
			),

			// Ending with consonant preceded by vowel, independently of the stressed syllable. Suffix: '-ing'.
			array(
				'preceded' => '[aeiou]', // Preceded by any vowel.
				'endings'  => array(
					'[b-df-hj-np-tv-xz]' => '%s', // Add 'ing'. Visit and visit-ing, develop and develop-ing.
				),
				'add'      => 'ing', // Add 'ing'.
			),

			// Ending with consonant preceded by vowel, independently of the stressed syllable. Suffix: Repeat ending consonant and '-ing'.
			array(
				'preceded' => '[aeiou]', // Preceded by any vowel.
				'endings'  => array(
					'[b-df-hj-np-tv-xz]' => '%1$s%1$s', // Double ending consonant and add 'ing'. Commit and committ-ing, prefer and preferr-ing, travelling and travell-ing.
				),
				'add'      => 'ing', // Add 'ing'.
			),

			/**
			 * Nouns formed by Verbs.
			 * https://www.thefreedictionary.com/Commonly-Confused-Suffixes-tion-vs-sion.htm.
			 */

			// Verbs that form nouns ending with suffix '-tion'.
			array(
				'preceded' => '[a-z]', // Preceded by any letter.
				'endings'  => array(
					// General.
					'ate'    => 'a',     // Change to 'a-tion'.     Abbreviate and abbrevia-tion.
					'ize'    => 'iza',   // Change to 'iza-tion'.   Authorize and authoriza-tion.
					'ify'    => 'ifica', // Change to 'ifica-tion'. Specify and specifica-tion.
					'efy'    => 'efac',  // Change to 'efaca-tion'. Liquefy and liquefac-tion.
					'aim'    => 'ama',   // Change to 'ama-tion'.   Exclaim and exclama-tion.
					'pt'     => 'p',     // Change to 'p-tion'.     Encrypt and encryp-tion.
					'scribe' => 'scrip', // Change to 'scrip-tion'. Subscribe and subscrip-tion.
					'ceive'  => 'cep',   // Change to 'cep-tion'.   Perceive and percep-tion.
					'sume'   => 'sump',  // Change to 'sump-tion'.  Resume and resump-tion.
					'ct'     => 'c',     // Change to 'c-tion'.     Correct and correc-tion.
					'ete'    => 'e',     // Change to 'e-tion'.     Delete and dele-tion.
					'it'     => 'i',     // Change to 'i-tion'.     Edit and edi-tion.
					'ite'    => 'i',     // Change to 'i-tion'.     Ignite and igni-tion.
					'ute'    => 'u',     // Change to 'u-tion'.     Contribute and contribu-tion.
					'olve'   => 'olu',   // Change to 'olu-tion'.   Resolve and resolu-tion.
					'ose'    => 'osi',   // Change to 'osi-tion'.   Compose and composi-tion.
					// After 'n' cases.
					'tain'   => 'ten',   // Change to 'ten-tion'.   Abstain and absten-tion.
					'vene'   => 'ven',   // Change to 'ven-tion'.   Contravene and contraven-tion.
					'vent'   => 'ven',   // Change to 'ven-tion'.   Prevent and preven-tion.
					// After 'r' cases.
					'rt'     => 'r',     // Change to 'r-tion'.     Insert and inser-tion.
				),
				'add'      => 'tion', // Add 'tion'.
			),

			// Verbs that form nouns ending with suffix '-sion'.
			array(
				'preceded' => '[a-z]', // Preceded by any letter.
				'endings'  => array(
					// General.
					'ade'  => 'a',   // Change to 'a-sion'.   Invade and inva-sion.
					'cede' => 'ces', // Change to 'ces-sion'. Precede and preces-sion.
					'ide'  => 'i',   // Change to 'i-sion'.   Decide and deci-sion.
					'ode'  => 'o',   // Change to 'o-sion'.   Explode and explo-sion.
					'ude'  => 'u',   // Change to 'u-sion'.   Exclude and exclu-sion.
					'ise'  => 'i',   // Change to 'i-sion'.   Supervise and supervi-sion.
					'use'  => 'u',   // Change to 'u-sion'.   Confuse and confu-sion.
					'pel'  => 'pul', // Change to 'pul-sion'. Expel and expul-sion.
					'mit'  => 'mis', // Change to 'mis-sion'. Submit and submis-sion.
					'ss'   => 's',   // Change to 's-sion'.   Compress and compres-sion.
					// After 'n' cases.
					'end'  => 'en',  // Change to 'en-sion'.  Extend and exten-sion.
					// After 'r' cases.
					'vert' => 'ver', // Change to 'ver-sion'. Convert and conver-sion.
					'erse' => 'er',  // Change to 'er-sion'.  Disperse and disper-sion.
					'ur'   => 'ur',  // Change to 'ur-sion'.  Recur and recur-sion.
					'erge' => 'er',  // Change to 'er-sion'.  Emerge and emer-sion.
				),
				'add'      => 'sion', // Add 'sion'.
			),

		),

		// Plurals of adverbs.
		'adjective'    => array(),

		// Plurals of adverbs.
		'adverb'       => array(),

		// Plurals of interjections.
		'interjection' => array(),

		// Plurals of conjunctions.
		'conjunction'  => array(),

		// Plurals of prepositions.
		'preposition'  => array(),

		// Plurals of pronouns.
		'pronoun'      => array(),

		// Plurals of expressions.
		'expression'   => array(),

		// Plurals of abbreviations.
		'abbeviation'  => array(),

	);

	/**
	 * Filter the list of Suffixes to match glossary terms for each Part of Speech.
	 *
	 * @since 4.0.0
	 *
	 * @param array $suffixes The suffix rules for each part of speech.
	 */
	return apply_filters( 'gp_glossary_match_suffixes', $suffixes );
}

/**
 * Adds suffixes for use in map_glossary_entries_to_translation_originals().
 *
 * @since 4.2.0 Added the `$suffixes` parameter.
 *
 * @param array      $glossary_entries An array of glossary entries to sort.
 * @param array|null $suffixes         Optional. The suffix rules for each part of speech. Default: the rules from
 *                                     gp_glossary_suffixes().
 *
 * @return array The suffixed entries.
 */
function gp_glossary_add_suffixes( $glossary_entries, $suffixes = null ) {
	if ( empty( $glossary_entries ) ) {
		return;
	}

	if ( null === $suffixes ) {
		$suffixes = gp_glossary_suffixes();
	}

	$glossary_entries_suffixes = array();

	// Create array of glossary terms, longest first.
	foreach ( $glossary_entries as $value ) {
		$term = strtolower( $value->term );
		$type = $value->part_of_speech;

		// Check if is multiple word term.
		if ( preg_match( '/\s/', $term ) ) {

			// Don't add suffix to terms with multiple words.
			$glossary_entries_suffixes[ $term ] = array();
			continue;
		}

		// Filter out suffixes with empty values.
		$suffixes = array_filter( $suffixes, fn( $value ) => ! empty( $value ) );

		$matched_rule = false;

		// Add suffixes for part_of_speech with rules.
		if ( ! empty( $suffixes[ $type ] ) ) {
			// Loop through rules.
			foreach ( $suffixes[ $type ] as $rule ) {

				// Loop through rule endings.
				foreach ( $rule['endings'] as $ending_pattern => $new_ending ) {

					// Check if noun ends with known suffix.
					if ( preg_match( '/' . $rule['preceded'] . $ending_pattern . '\b/i', $term, $match ) ) {
						$matched_rule = true;

						// Set ending.
						$old_ending = preg_replace( '/^' . $rule['preceded'] . '/', '', $match[0] );

						// Format endings using %s or %1$s placeholders to allow using the ending itself in the changing string.
						// Eg.: '%1$s%1$s' to match 'Commi[t]' -> Commi[tt][ing]
						$new_ending = sprintf(
							$new_ending,
							$old_ending
						);

						$change_ending = $old_ending === $new_ending ? false : true;

						// Build suffix with changes and additions.
						$suffix = ( ! $change_ending ? '' : $new_ending ) . $rule['add'];

						// Set key term.
						$key = $change_ending ? substr( $term, 0, -strlen( $old_ending ) ) : $term;

						// Check if key term is set.
						if ( ! isset( $glossary_entries_suffixes[ $key ] ) ) {
							// Add the key term with empty array.
							$glossary_entries_suffixes[ $key ] = array();
						}

						// If the ending changes, also add the ending.
						if ( $change_ending ) {

							// Check if ending already exist in array of suffixes.
							if ( ! in_array( $old_ending, $glossary_entries_suffixes[ $key ], true ) ) {
								// Add the ending to the suffixes.
								$glossary_entries_suffixes[ $key ][] = $old_ending;
							}
						}

						// Check if suffix already exist in array of suffixes.
						if ( ! in_array( $suffix, $glossary_entries_suffixes[ $key ], true ) ) {
							// Add suffix.
							$glossary_entries_suffixes[ $key ][] = $suffix;
						}

						break;
					}
				}
			}
		}

		// Terms that no suffix rule fits, like `&` or `404`, are still matched as they are.
		if ( ! $matched_rule && ! isset( $glossary_entries_suffixes[ $term ] ) ) {
			$glossary_entries_suffixes[ $term ] = array();
		}
	}

	// Sort by length in descending order.
	uksort(
		$glossary_entries_suffixes,
		function ( $a, $b ) {
			return mb_strlen( $b ) <=> mb_strlen( $a );
		}
	);

	return $glossary_entries_suffixes;
}

/**
 * Finds the base forms that the suffix rules turn into a term.
 *
 * Used to suggest the base form when a glossary entry is added or edited in a suffixed form, like `detail` for
 * `details`, as the base form also matches its suffixed forms. Each rule is undone to get a candidate base form, and
 * only the candidates that the rules turn back into the term are kept, so a candidate always follows the rules,
 * including the letters that must precede an ending. The rules can't tell some base forms apart, like `commit` and
 * `committ` for `committed`, so all of them are kept.
 *
 * @since 4.2.0
 *
 * @param string     $term     The lowercase term.
 * @param string     $type     The part of speech of the term.
 * @param array|null $suffixes Optional. The suffix rules for each part of speech. Default: the rules from
 *                             gp_glossary_suffixes().
 * @return string[] The base forms, without the term itself.
 */
function gp_glossary_get_base_terms( $term, $type, $suffixes = null ) {
	if ( null === $suffixes ) {
		$suffixes = gp_glossary_suffixes();
	}

	if ( empty( $suffixes[ $type ] ) ) {
		return array();
	}

	$candidates = array();
	foreach ( $suffixes[ $type ] as $rule ) {
		$add = $rule['add'];
		if ( '' === $add || strlen( $term ) <= strlen( $add ) || substr( $term, -strlen( $add ) ) !== $add ) {
			continue;
		}

		$stem = substr( $term, 0, -strlen( $add ) );

		foreach ( $rule['endings'] as $ending => $new_ending ) {
			if ( '%s' === $new_ending ) {
				// The ending is kept, like in `kiss-es`.
				$candidates[] = $stem;
			} elseif ( '%1$s%1$s' === $new_ending ) {
				// The last letter is doubled, like in `committ-ed`.
				if ( strlen( $stem ) > 1 && substr( $stem, -1 ) === substr( $stem, -2, 1 ) ) {
					$candidates[] = substr( $stem, 0, -1 );
				}
			} elseif ( preg_match( '/^[a-z]+$/', $ending ) && false === strpos( $new_ending, '%' ) ) {
				// The ending is replaced, like in `wiv-es` for `wife`, or removed, like in `delet-ed` for `delete`.
				if ( '' === $new_ending ) {
					$candidates[] = $stem . $ending;
				} elseif ( strlen( $stem ) > strlen( $new_ending ) && substr( $stem, -strlen( $new_ending ) ) === $new_ending ) {
					$candidates[] = substr( $stem, 0, -strlen( $new_ending ) ) . $ending;
				}
			}
		}
	}

	$base_terms = array();
	foreach ( array_unique( $candidates ) as $candidate ) {
		if ( $candidate === $term ) {
			continue;
		}

		$suffixed_terms = gp_glossary_add_suffixes(
			array(
				(object) array(
					'term'           => $candidate,
					'part_of_speech' => $type,
				),
			),
			$suffixes
		);

		foreach ( $suffixed_terms as $key => $key_suffixes ) {
			foreach ( $key_suffixes as $suffix ) {
				if ( $key . $suffix === $term ) {
					$base_terms[] = $candidate;
					break 2;
				}
			}
		}
	}

	return $base_terms;
}
