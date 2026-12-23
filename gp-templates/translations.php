<?php
/**
 * Template for the translations table.
 *
 * @package    GlotPress
 * @subpackage Templates
 */

/** @var GP_Translation_Set $translation_set */

gp_title(
	sprintf(
		/* translators: 1: Translation set name. 2: Project name. */
		__( 'Translations &lt; %1$s &lt; %2$s &lt; GlotPress', 'glotpress' ),
		$translation_set->name,
		$project->name
	)
);
$inactive_bubble = '';
if ( ! $project->active ) {
	$inactive_bubble = ' <span class="inactive bubble">' . __( 'Inactive', 'glotpress' ) . '</span>';
}
gp_breadcrumb_project(
	$project,
	array(
		esc_html( $translation_set->name ) . $inactive_bubble,
	)
);
gp_enqueue_scripts( array( 'gp-editor', 'gp-translations-page' ) );
wp_localize_script(
	'gp-translations-page',
	'$gp_translations_options',
	array(
		'sort'   => __( 'Sort', 'glotpress' ),
		'filter' => __( 'Filter', 'glotpress' ),
	)
);

// localizer adds var in front of the variable name, so we can't use $gp.editor.options.
$editor_options = compact( 'can_approve', 'can_write', 'url', 'discard_warning_url', 'set_priority_url', 'set_status_url', 'word_count_type' );

wp_localize_script( 'gp-editor', '$gp_editor_options', $editor_options );
gp_tmpl_header();
$i = 0;

// Users without approval rights for the set may still bulk change their own waiting translations.
$show_bulk_actions = $can_approve || is_user_logged_in();
?>

<div class="gp-heading">
	<h2>
		<?php
		printf(
			/* translators: 1: Project name. 2: Translation set name. */
			__( 'Translation of %1$s: %2$s', 'glotpress' ),
			esc_html( $project->name ),
			esc_html( $translation_set->name )
		);
		?>
	</h2>
	<?php gp_link_set_edit( $translation_set, $project, null, array( 'class' => 'button is-small' ) ); ?>
	<?php gp_link_set_delete( $translation_set, $project, null, array( 'class' => 'button is-small' ) ); ?>
	<div class="glossary-links">
		<?php
		$can_create_locale_glossary      = gp_can_create_locale_glossary( $translation_set->locale, $translation_set->slug );
		$locale_glossary_translation_set = GP::$translation_set->by_project_id_slug_and_locale( 0, $translation_set->slug, $translation_set->locale );
		$locale_glossary                 = $locale_glossary_translation_set ? GP::$glossary->by_set_id( $locale_glossary_translation_set->id ) : null;

		// Locale Glossary link.
		gp_tmpl_load(
			'locale-glossary-link',
			array(
				'locale'                     => $locale,
				'set_slug'                   => $translation_set->slug,
				'locale_glossary'            => $locale_glossary,
				'can_create_locale_glossary' => $can_create_locale_glossary,
			)
		);

		// Show separator if both links are shown.
		if ( ( $locale_glossary || $can_create_locale_glossary ) && ( ( $glossary && $glossary->translation_set_id === $translation_set->id ) || $can_approve ) ) {
			?>
			<strong class="separator">•</strong>
			<?php
		}

		// Project Glossary link.
		if ( $glossary && $glossary->translation_set_id === $translation_set->id ) {
			echo gp_link( $glossary->path(), __( 'Project Glossary', 'glotpress' ), array( 'class' => 'glossary-link' ) );
		} elseif ( $can_approve ) {
			echo gp_link_get( gp_url( '/glossaries/-new', array( 'translation_set_id' => $translation_set->id ) ), __( 'Create Project Glossary', 'glotpress' ), array( 'class' => 'glossary-link' ) );
		}
		?>
	</div>
</div>

<div class="filter-toolbar">
	<form id="upper-filters-toolbar" class="filters-toolbar" action="" method="get" accept-charset="utf-8">
		<div>
		<a href="#" class="revealing filter"><?php _e( 'Filter &darr;', 'glotpress' ); ?></a> <span class="separator">&bull;</span>
		<a href="#" class="revealing sort"><?php _e( 'Sort &darr;', 'glotpress' ); ?></a> <strong class="separator">&bull;</strong>
		<?php
		$current_filter = '';
		$filter_links   = array();

		// Use array_filter() to remove empty values, store them for use later if a custom filter has been applied.
		$filters_values_only = array_filter( $filters );
		$sort_values_only    = array_filter( $sort );
		$filters_and_sort    = array_merge( $filters_values_only, $sort_values_only );
		// Remove any non-string or non-numeric values from the array.
		$filters_and_sort = array_filter( $filters_and_sort, 'is_scalar' );

		/**
		 * Check to see if a term or user login has been added to the filter or one of the other filter options, if so,
		 * we don't want to match the standard filter links.
		 *
		 * Note: Don't check for the warnings filter here otherwise we won't be able to use this value during the check
		 * to see if the warnings filter link entry is the currently selected filter.
		 */
		$additional_filters = array_key_exists( 'term', $filters_and_sort ) ||
								array_key_exists( 'user_login', $filters_and_sort ) ||
								array_key_exists( 'with_comment', $filters_and_sort ) ||
								array_key_exists( 'case_sensitive', $filters_and_sort ) ||
								array_key_exists( 'with_plural', $filters_and_sort ) ||
								array_key_exists( 'with_context', $filters_and_sort );

		// Because 'warnings' is not a translation status we need to know if we're filtering on it before we check
		// for what filter links to add.
		$warnings_filter = array_key_exists( 'warnings', $filters_and_sort );

		$all_filters = array(
			'status' => 'current_or_waiting_or_fuzzy_or_untranslated',
		);

		$current_filter_class = array(
			'class' => 'filter-current',
		);

		// The editor updates the count of a status filter link after a change.
		$status_filter_attributes = static function ( $filter, $count, $is_current_filter ) use ( $current_filter_class ) {
			$attributes = array(
				'data-filter' => $filter,
				'data-count'  => $count,
			);

			return $is_current_filter ? $attributes + $current_filter_class : $attributes;
		};

		$is_current_filter = ( array() === array_diff( $all_filters, $filters_and_sort ) || array() === $filters_and_sort ) && ! $additional_filters && ! $warnings_filter;
		$current_filter    = $is_current_filter ? 'all' : $current_filter;

		$filter_links[] = gp_link_get(
			$url,
			// Translators: %s is the total strings count for the current translation set.
			sprintf( __( 'All&nbsp;(%s)', 'glotpress' ), number_format_i18n( $translation_set->all_count() ) ),
			$is_current_filter ? $current_filter_class : array()
		);

		$translated_filters = array(
			'filters[status]' => 'current',
		);

		$is_current_filter = array() === array_diff( $translated_filters, $filters_and_sort ) && false === $additional_filters && ! $warnings_filter;
		$current_filter    = $is_current_filter ? 'translated' : $current_filter;

		$filter_count = number_format_i18n( $translation_set->current_count() );

		$filter_links[] = gp_link_get(
			add_query_arg( $translated_filters, $url ),
			// Translators: %s is the translated strings count for the current translation set.
			sprintf( __( 'Translated&nbsp;(%s)', 'glotpress' ), $filter_count ),
			$status_filter_attributes( 'translated', $filter_count, $is_current_filter )
		);

		$untranslated_filters = array(
			'filters[status]' => 'untranslated',
		);

		$is_current_filter = array() === array_diff( $untranslated_filters, $filters_and_sort ) && false === $additional_filters && ! $warnings_filter;
		$current_filter    = $is_current_filter ? 'untranslated' : $current_filter;

		$filter_count = number_format_i18n( $translation_set->untranslated_count() );

		$filter_links[] = gp_link_get(
			add_query_arg( $untranslated_filters, $url ),
			// Translators: %s is the untranslated strings count for the current translation set.
			sprintf( __( 'Untranslated&nbsp;(%s)', 'glotpress' ), $filter_count ),
			$status_filter_attributes( 'untranslated', $filter_count, $is_current_filter )
		);

		$waiting_filters = array(
			'filters[status]' => 'waiting',
		);

		$is_current_filter = array() === array_diff( $waiting_filters, $filters_and_sort ) && ! $additional_filters && ! $warnings_filter;
		$current_filter    = $is_current_filter ? 'waiting' : $current_filter;

		$filter_count = number_format_i18n( $translation_set->waiting_count() );

		$filter_links[] = gp_link_get(
			add_query_arg( $waiting_filters, $url ),
			// Translators: %s is the waiting strings count for the current translation set.
			sprintf( __( 'Waiting&nbsp;(%s)', 'glotpress' ), $filter_count ),
			$status_filter_attributes( 'waiting', $filter_count, $is_current_filter )
		);

		$changesrequested_filters = array(
			'filters[status]' => 'changesrequested',
		);

		$is_current_filter = array() === array_diff( $changesrequested_filters, $filters_and_sort ) && ! $additional_filters && ! $changesrequested_filters;
		$current_filter    = $is_current_filter ? 'changesrequested' : $current_filter;

		if ( apply_filters( 'gp_enable_changesrequested_status', false ) ) {  // todo: delete when we merge the gp-translation-helpers in GlotPress.
			$filter_count = number_format_i18n( $translation_set->changesrequested_count() );

			$filter_links[] = gp_link_get(
				add_query_arg( $changesrequested_filters, $url ),
				// Translators: %s is the changes requested strings count for the current translation set.
				sprintf( __( 'Changes requested&nbsp;(%s)', 'glotpress' ), $filter_count ),
				$status_filter_attributes( 'changesrequested', $filter_count, $is_current_filter )
			);
		}

		$fuzzy_filters = array(
			'filters[status]' => 'fuzzy',
		);

		$is_current_filter = array() === array_diff( $fuzzy_filters, $filters_and_sort ) && ! $additional_filters && ! $warnings_filter;
		$current_filter    = $is_current_filter ? 'fuzzy' : $current_filter;

		$filter_count = number_format_i18n( $translation_set->fuzzy_count() );

		$filter_links[] = gp_link_get(
			add_query_arg( $fuzzy_filters, $url ),
			// Translators: %s is the fuzzy strings count for the current translation set.
			sprintf( __( 'Fuzzy&nbsp;(%s)', 'glotpress' ), $filter_count ),
			$status_filter_attributes( 'fuzzy', $filter_count, $is_current_filter )
		);

		$warning_filters = array(
			'filters[warnings]' => 'yes',
		);

		$is_current_filter = array() === array_diff( $warning_filters, $filters_and_sort ) && ! $additional_filters && ! array_key_exists( 'status', $filters_and_sort );
		$current_filter    = $is_current_filter ? 'warning' : $current_filter;

		$filter_count = number_format_i18n( $translation_set->warnings_count() );

		$filter_links[] = gp_link_get(
			add_query_arg( $warning_filters, $url ),
			// Translators: %s is the strings with warnings count for the current translation set.
			sprintf( __( 'Warnings&nbsp;(%s)', 'glotpress' ), $filter_count ),
			$status_filter_attributes( 'warnings', $filter_count, $is_current_filter )
		);

		// If no filter has been selected yet, then add the current filter count to the end of the filter links array.
		if ( '' === $current_filter ) {
			// Build an array or query args to add to the link using the current sort/filter options.
			$custom_filter = array();

			foreach ( $filters_values_only as $key => $value ) {
				$custom_filter[ 'filters[' . $key . ']' ] = $value;
			}

			foreach ( $sort_values_only as $key => $value ) {
				$custom_filter[ 'sort[' . $key . ']' ] = $value;
			}

			$filter_links[] = gp_link_get(
				add_query_arg( $custom_filter, $url ),
				// Translators: %s is the strings with the current filter count for the current translation set.
				sprintf( __( 'Current&nbsp;Filter&nbsp;(%s)', 'glotpress' ), number_format_i18n( $total_translations_count ) ),
				$current_filter_class
			);
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo implode( ' <span class="separator">&bull;</span> ', $filter_links );
		?>
		</div>
		<div class="filters-expanded filters hidden">
			<div class="filters-expanded-section">
				<fieldset>
					<legend class="screen-reader-text"><?php _e( 'Search:', 'glotpress' ); ?></legend>
					<label for="filters[term]" class="filter-title"><?php _e( 'Search Term:', 'glotpress' ); ?></label><br />
					<input type="text" value="<?php echo gp_esc_attr_with_entities( gp_array_get( $filters, 'term' ) ); ?>" name="filters[term]" id="filters[term]" /><br />
					<input type="checkbox" name="filters[case_sensitive]" value="yes" id="filters[case_sensitive][yes]" <?php gp_checked( 'yes' === gp_array_get( $filters, 'case_sensitive' ) ); ?>>&nbsp;<label for='filters[case_sensitive][yes]'><?php _e( 'Case-sensitive search', 'glotpress' ); ?></label>
				</fieldset>

				<fieldset>
					<legend class="filter-title"><?php _e( 'Term Scope:', 'glotpress' ); ?></legend>
					<?php
					echo gp_radio_buttons(
						'filters[term_scope]',
						array(
							'scope_originals'    => __( 'Originals only', 'glotpress' ),
							'scope_translations' => __( 'Translations only', 'glotpress' ),
							'scope_context'      => __( 'Context only', 'glotpress' ),
							'scope_references'   => __( 'References only', 'glotpress' ),
							'scope_both'         => __( 'Both Originals and Translations', 'glotpress' ),
							'scope_any'          => __( 'Any', 'glotpress' ),
						),
						gp_array_get( $filters, 'term_scope', 'scope_any' )
					);
					?>
				</fieldset>
			</div>

			<div class="filters-expanded-section">
				<fieldset id="filter-status-fields">
					<legend class="filter-title"><?php _e( 'Status:', 'glotpress' ); ?></legend>
					<?php
					$selected_status      = gp_array_get( $filters, 'status', 'current_or_waiting_or_fuzzy_or_untranslated' );
					$selected_status_list = explode( '_or_', $selected_status );
					?>
					<label for="filters[status][current]">
						<input type="checkbox" value="current" id="filters[status][current]" <?php gp_checked( 'either' === $selected_status || in_array( 'current', $selected_status_list, true ) ); ?>>
						<?php _e( 'Current', 'glotpress' ); ?>
					</label><br />
					<label for="filters[status][waiting]">
						<input type="checkbox" value="waiting" id="filters[status][waiting]" <?php gp_checked( 'either' === $selected_status || in_array( 'waiting', $selected_status_list, true ) ); ?>>
						<?php _e( 'Waiting', 'glotpress' ); ?>
					</label><br />
					<label for="filters[status][fuzzy]">
						<input type="checkbox" value="fuzzy" id="filters[status][fuzzy]" <?php gp_checked( 'either' === $selected_status || in_array( 'fuzzy', $selected_status_list, true ) ); ?>>
						<?php _e( 'Fuzzy', 'glotpress' ); ?>
					</label><br />
					<label for="filters[status][untranslated]">
						<input type="checkbox" value="untranslated" id="filters[status][untranslated]" <?php gp_checked( in_array( 'untranslated', $selected_status_list, true ) ); ?>>
						<?php _e( 'Untranslated', 'glotpress' ); ?>
					</label><br />
					<label for="filters[status][rejected]">
						<input type="checkbox" value="rejected" id="filters[status][rejected]" <?php gp_checked( 'either' === $selected_status || in_array( 'rejected', $selected_status_list, true ) ); ?>>
						<?php _e( 'Rejected', 'glotpress' ); ?>
					</label><br />
					<?php if ( apply_filters( 'gp_enable_changesrequested_status', false ) ) :// todo: delete when we merge the gp-translation-helpers in GlotPress. ?>
						<label for="filters[status][changesrequested]">
							<input type="checkbox" value="changesrequested" id="filters[status][changesrequested]" <?php gp_checked( 'either' === $selected_status || in_array( 'changesrequested', $selected_status_list, true ) ); ?>>
							<?php _e( 'Changes requested', 'glotpress' ); ?>
						</label><br />
					<?php endif; ?>
					<label for="filters[status][old]">
						<input type="checkbox" value="old" id="filters[status][old]" <?php gp_checked( 'either' === $selected_status || in_array( 'old', $selected_status_list, true ) ); ?>>
						<?php _e( 'Old', 'glotpress' ); ?>
					</label><br />
					<button type="button" id="filter-status-select-all" class="button is-link"><?php _e( 'Select all', 'glotpress' ); ?></button>
					<input type="hidden" id="filter-status-selected" name="filters[status]" value="<?php echo esc_attr( $selected_status ); ?>" />
				</fieldset>
			</div>

			<div class="filters-expanded-section">
				<fieldset>
					<legend class="filter-title"><?php _e( 'Options:', 'glotpress' ); ?></legend>
					<input type="checkbox" name="filters[with_comment]" value="yes" id="filters[with_comment][yes]" <?php gp_checked( 'yes' === gp_array_get( $filters, 'with_comment' ) ); ?>>&nbsp;<label for='filters[with_comment][yes]'><?php _e( 'With comment', 'glotpress' ); ?></label><br />
					<input type="checkbox" name="filters[with_context]" value="yes" id="filters[with_context][yes]" <?php gp_checked( 'yes' === gp_array_get( $filters, 'with_context' ) ); ?>>&nbsp;<label for='filters[with_context][yes]'><?php _e( 'With context', 'glotpress' ); ?></label><br />
					<input type="checkbox" name="filters[warnings]" value="yes" id="filters[warnings][yes]" <?php gp_checked( 'yes' === gp_array_get( $filters, 'warnings' ) ); ?>>&nbsp;<label for='filters[warnings][yes]'><?php _e( 'With warnings', 'glotpress' ); ?></label><br />
					<input type="checkbox" name="filters[with_plural]" value="yes" id="filters[with_plural][yes]" <?php gp_checked( 'yes' === gp_array_get( $filters, 'with_plural' ) ); ?>>&nbsp;<label for='filters[with_plural][yes]'><?php _e( 'With plural', 'glotpress' ); ?></label>
				</fieldset>
			</div>

			<div class="filters-expanded-section">
				<label for="filters[user_login]" class="filter-title"><?php _e( 'User:', 'glotpress' ); ?></label><br />
				<input type="text" value="<?php echo gp_esc_attr_with_entities( gp_array_get( $filters, 'user_login' ) ); ?>" name="filters[user_login]" id="filters[user_login]" /><br />
			</div>

			<?php
			/**
			 * Fires after the translation set filters options.
			 *
			 * This action is inside a DL element.
			 *
			 * @since 2.1.0
			 */
			do_action( 'gp_translation_set_filters_form' );
			?>

			<div class="filters-expanded-actions">
				<input type="submit" class="button is-primary" value="<?php esc_attr_e( 'Apply Filters', 'glotpress' ); ?>" name="filter" />
			</div>
		</div>
		<div class="filters-expanded sort hidden">
			<div class="filters-expanded-section">
				<fieldset>
					<legend class="filter-title"><?php _ex( 'By:', 'sort by', 'glotpress' ); ?></legend>
					<?php
					$default_sort = get_user_option( 'gp_default_sort' );
					if ( ! is_array( $default_sort ) ) {
						$default_sort = array(
							'by'  => 'priority',
							'how' => 'desc',
						);
					}

					$sort_bys = wp_list_pluck( gp_get_sort_by_fields(), 'title' );
					echo gp_radio_buttons( 'sort[by]', $sort_bys, gp_array_get( $sort, 'by', $default_sort['by'] ) );
					?>
				</fieldset>
			</div>

			<div class="filters-expanded-section">
				<fieldset>
					<legend class="filter-title"><?php _e( 'Order:', 'glotpress' ); ?></legend>
					<?php
					echo gp_radio_buttons(
						'sort[how]',
						array(
							'asc'  => __( 'Ascending', 'glotpress' ),
							'desc' => __( 'Descending', 'glotpress' ),
						),
						gp_array_get( $sort, 'how', $default_sort['how'] )
					);
					?>
				</fieldset>
			</div>

			<?php
			/**
			 * Fires after the translation set sort options.
			 *
			 * This action is inside a DL element.
			 *
			 * @deprecated 2.1.0 Call gp_translation_set_sort_form instead
			 * @since 1.0.0
			 */
			do_action( 'gp_translation_set_filters' );

			/**
			 * Fires after the translation set sort options.
			 *
			 * This action is inside a DL element.
			 *
			 * @since 2.1.0
			 */
			do_action( 'gp_translation_set_sort_form' );
			?>

			<div class="filters-expanded-actions">
				<input type="submit" class="button is-primary" value="<?php esc_attr_e( 'Apply Sorting', 'glotpress' ); ?>" name="sorts" />
			</div>
		</div>
	</form>
</div>

<?php
if ( $filtered_user_waiting ) :
	$reject_waiting_by_user_confirm = sprintf(
		/* translators: 1: Translations count, 2: User login. */
		_n( 'Reject %1$d waiting translation by %2$s in this translation set?', 'Reject all %1$d waiting translations by %2$s in this translation set?', $filtered_user_waiting, 'glotpress' ),
		$filtered_user_waiting,
		$filtered_user->user_login
	);
	?>
<form class="reject-waiting-by-user" action="<?php echo esc_url( $reject_waiting_by_user_action ); ?>" method="post" data-confirm="<?php echo esc_attr( $reject_waiting_by_user_confirm ); ?>">
	<p>
		<?php
		printf(
			/* translators: 1: Translations count, 2: User login. */
			esc_html( _n( '%1$d translation by %2$s is waiting in this translation set.', '%1$d translations by %2$s are waiting in this translation set.', $filtered_user_waiting, 'glotpress' ) ),
			(int) $filtered_user_waiting,
			esc_html( $filtered_user->user_login )
		);
		?>
		<input type="hidden" name="user_login" value="<?php echo esc_attr( $filtered_user->user_login ); ?>" />
		<?php
		$nonce = gp_route_nonce_field( 'reject-waiting-by-user', false );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo str_replace( 'id="_gp_route_nonce"', 'id="_gp_route_nonce_reject_waiting_by_user"', $nonce );
		?>
		<input type="submit" class="button is-destructive" value="<?php esc_attr_e( 'Reject all waiting', 'glotpress' ); ?>" />
	</p>
</form>
<?php endif; ?>

<div class="gp-table-actions top">
	<?php
	if ( $show_bulk_actions ) {
		gp_translations_bulk_actions_toolbar( $bulk_action, $can_write, $translation_set, 'top', $can_approve );
	}

	echo gp_pagination( $page, $per_page, $total_translations_count );
	?>
</div>

<?php $class_rtl = 'rtl' === $locale->text_direction ? ' translation-sets-rtl' : ''; ?>
<?php
/**
 * Fires before the translation table has been displayed.
 *
 * @since 4.0.0
 *
 * @param array $def_vars Variables defined in the template.
 */
do_action( 'gp_before_translation_table', get_defined_vars() );
?>
<table id="translations" class="<?php echo esc_attr( apply_filters( 'gp_translation_table_classes', 'gp-table translations ' . $class_rtl, get_defined_vars() ) ); ?>">
	<thead>
	<tr>
		<?php
		if ( $show_bulk_actions ) :
			?>
			<th class="gp-column-checkbox checkbox" scope="row"><input type="checkbox" /></th>
			<?php
		endif;
		?>
		<th class="gp-column-priority"><?php /* Translators: Priority */ _e( 'Prio', 'glotpress' ); ?></th>
		<th class="gp-column-original"><?php _e( 'Original string', 'glotpress' ); ?></th>
		<th class="gp-column-translation"><?php _e( 'Translation', 'glotpress' ); ?></th>
		<th class="gp-column-actions">&mdash;</th>
	</tr>
	</thead>
<?php
foreach ( $translations as $translation ) {
	if ( ! $translation->translation_set_id ) {
		$translation->translation_set_id = $translation_set->id;
	}

	$can_approve_translation = GP::$permission->current_user_can( 'approve', 'translation', $translation->id, array( 'translation' => $translation ) );
	gp_tmpl_load( 'translation-row', get_defined_vars() );
}
?>
<?php
if ( ! $translations ) :
	?>
	<tr><td colspan="<?php echo $show_bulk_actions ? 5 : 4; ?>"><?php _e( 'No translations were found!', 'glotpress' ); ?></td></tr>
	<?php
	endif;
?>
</table>
<?php
/**
 * Fires after the translation table has been displayed.
 *
 * @since 4.0.0
 *
 * @param array $def_vars Variables defined in the template.
 */
do_action( 'gp_after_translation_table', get_defined_vars() );
?>

<div class="gp-table-actions bottom">
	<?php
	if ( $show_bulk_actions ) {
		gp_translations_bulk_actions_toolbar( $bulk_action, $can_write, $translation_set, 'bottom', $can_approve );
	}
	?>
	<div id="legend">
		<div><strong><?php _e( 'Legend:', 'glotpress' ); ?></strong></div>
		<?php
		foreach ( GP::$translation->get_static( 'statuses' ) as $legend_status ) :
			if ( ( 'changesrequested' == $legend_status ) && ( ! apply_filters( 'gp_enable_changesrequested_status', false ) ) ) { // todo: delete when we merge the gp-translation-helpers in GlotPress.
				continue;
			}
			?>
			<div class="box status-<?php echo esc_attr( $legend_status ); ?>"></div>
			<div>
				<?php
				switch ( $legend_status ) {
					case 'current':
						_e( 'Current', 'glotpress' );
						break;
					case 'waiting':
						_e( 'Waiting', 'glotpress' );
						break;
					case 'fuzzy':
						_e( 'Fuzzy', 'glotpress' );
						break;
					case 'old':
						_e( 'Old', 'glotpress' );
						break;
					case 'rejected':
						_e( 'Rejected', 'glotpress' );
						break;
					case 'changesrequested':
						if ( apply_filters( 'gp_enable_changesrequested_status', false ) ) { // todo: delete when we merge the gp-translation-helpers in GlotPress.
							_e( 'Changes requested', 'glotpress' );
						} else {
							_e( 'Rejected', 'glotpress' );
						}
						break;
					default:
						echo esc_html( $legend_status );
				}
				?>
			</div>
			<?php
		endforeach;
		?>
		<div class="box has-warnings"></div>
		<div><?php _e( 'With warnings', 'glotpress' ); ?></div>
	</div>
	<?php echo gp_pagination( $page, $per_page, $total_translations_count ); ?>
</div>

<p class="actionlist">
	<?php
	$footer_links = array();
	if ( ( isset( $can_import_current ) && $can_import_current ) || ( isset( $can_import_waiting ) && $can_import_waiting ) ) {
		$footer_links[] = gp_link_get( gp_url_project( $project, array( $locale->slug, $translation_set->slug, 'import-translations' ) ), __( 'Import Translations', 'glotpress' ) );
	}

	/**
	 * The 'default' filter is 'Current/waiting/fuzzy + untranslated (All)', however that is not
	 * the default action when exporting so make sure to set it on the export link if no filter
	 * has been activated by the user.
	 */
	if ( ! array_key_exists( 'status', $filters ) ) {
		$filters['status'] = 'current_or_waiting_or_fuzzy_or_untranslated';
	}

	$export_url     = gp_url_project( $project, array( $locale->slug, $translation_set->slug, 'export-translations' ) );
	$export_link    = gp_link_get(
		$export_url,
		__( 'Export', 'glotpress' ),
		array(
			'id'      => 'export',
			'filters' => add_query_arg( array( 'filters' => $filters ), $export_url ),
		)
	);
	$format_options = array();
	foreach ( GP::$formats as $slug => $format ) {
		$format_options[ $slug ] = $format->name;
	}
	$what_dropdown   = gp_select(
		'what-to-export',
		array(
			'all'      => _x( 'all current', 'export choice', 'glotpress' ),
			'filtered' => _x( 'only matching the filter', 'export choice', 'glotpress' ),
		),
		'all'
	);
	$format_dropdown = gp_select( 'export-format', $format_options, 'po' );
	/* translators: 1: export 2: what to export dropdown (all/filtered) 3: export format */
	$footer_links[] = sprintf( __( '%1$s %2$s as %3$s', 'glotpress' ), $export_link, $what_dropdown, $format_dropdown );

	/**
	 * Filter footer links in translations.
	 *
	 * @since 1.0.0
	 *
	 * @param array              $footer_links    Default links.
	 * @param GP_Project         $project         The current project.
	 * @param GP_Locale          $locale          The current locale.
	 * @param GP_Translation_Set $translation_set The current translation set.
	 */
	$footer_links = apply_filters( 'gp_translations_footer_links', $footer_links, $project, $locale, $translation_set );

	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo implode( ' &bull; ', $footer_links );
	?>
</p>
<?php
gp_tmpl_footer();
