<?php
/**
 * Tab with the pages that Google's AI shows and nobody opens.
 *
 * @package AIVisibilityDashboard
 */

defined( 'ABSPATH' ) || exit;

/**
 * Upload form, list and handler. Works without JavaScript.
 */
class AIVD_Gsc_Screen {

	const PER_PAGE = 20;

	/**
	 * Generative AI report, where the user exports the file.
	 */
	const REPORT = 'https://search.google.com/search-console/performance/search-analytics/ai';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_aivd_gsc', array( __CLASS__, 'handle' ) );
	}

	/**
	 * Imports the uploaded file or deletes the data. The file itself is not kept.
	 */
	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'trailseo-ai-visibility' ), 403 );
		}
		check_admin_referer( 'aivd_gsc' );
		$task = isset( $_POST['task'] ) ? sanitize_key( wp_unslash( $_POST['task'] ) ) : '';
		if ( 'delete' === $task ) {
			AIVD_Gsc::forget();
			AIVD_Workspace::flash( __( 'The Search Console data has been deleted.', 'trailseo-ai-visibility' ) );
		} elseif ( 'import' === $task ) {
			$path = isset( $_FILES['aivd_file']['tmp_name'] ) ? $_FILES['aivd_file']['tmp_name'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Path set by PHP, checked with is_uploaded_file().
			$name = isset( $_FILES['aivd_file']['name'] ) ? sanitize_file_name( wp_unslash( $_FILES['aivd_file']['name'] ) ) : '';
			AIVD_Workspace::flash(
				is_string( $path ) && is_uploaded_file( $path )
					? self::import( $path, $name )
					: __( 'The file did not arrive. Choose it again; if it still fails, your server may not accept uploads of that size.', 'trailseo-ai-visibility' )
			);
		}
		wp_safe_redirect( AIVD_Workspace::url( 'google' ) );
		exit;
	}

	/**
	 * Imports a file.
	 *
	 * @param string $path Path.
	 * @param string $name Original name.
	 * @return string What to tell the user.
	 */
	public static function import( $path, $name ) {
		$data = AIVD_Gsc::import( $path, $name );
		if ( is_wp_error( $data ) ) {
			return $data->get_error_message();
		}
		$count = count( $data['pages'] );
		$found = count( array_filter( array_column( $data['pages'], 1 ) ) );
		/* translators: 1: pages in the file, 2: how many match content of this site. */
		return sprintf( _n( 'Imported: %1$s page, %2$s matched with your content.', 'Imported: %1$s pages, %2$s matched with your content.', $count, 'trailseo-ai-visibility' ), number_format_i18n( $count ), number_format_i18n( $found ) );
	}

	/**
	 * Renders the tab.
	 */
	public static function render() {
		$data  = AIVD_Gsc::data();
		$admin = current_user_can( 'manage_options' );

		echo '<h2>' . esc_html__( 'Shown in Google’s AI, no clicks', 'trailseo-ai-visibility' ) . '</h2>';
		if ( ! $data ) {
			echo '<p>' . esc_html__( 'Find out which of your pages Google shows in AI Overviews and AI Mode without anybody opening them, and what you could add to each one. The data comes from a file that you export from Search Console.', 'trailseo-ai-visibility' ) . '</p>';
			if ( $admin ) {
				self::render_form( false );
			} else {
				echo '<p class="aivd-note">' . esc_html__( 'Only an administrator can upload the file.', 'trailseo-ai-visibility' ) . '</p>';
			}
			return;
		}

		self::render_summary( $data );
		self::render_list( $data );
		self::render_limits();
		if ( $admin ) {
			echo '<h2>' . esc_html__( 'Update the data', 'trailseo-ai-visibility' ) . '</h2>';
			self::render_form( true );
		}
	}

	/**
	 * Steps to get the file, and the form to upload it.
	 *
	 * @param bool $has_data Whether there is an import already.
	 */
	private static function render_form( $has_data ) {
		echo '<ol class="aivd-steps"><li><a href="' . esc_url( self::REPORT ) . '" target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer">' . esc_html__( 'Open the Generative AI report in Search Console', 'trailseo-ai-visibility' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'trailseo-ai-visibility' ) . '</span></a> ' . esc_html__( 'and choose this site and the last 3 months.', 'trailseo-ai-visibility' ) . '</li>';
		echo '<li>' . esc_html__( 'Click Export and download it as Excel or CSV.', 'trailseo-ai-visibility' ) . '</li>';
		echo '<li>' . esc_html__( 'Upload the file here, without changing it.', 'trailseo-ai-visibility' ) . '</li></ol>';

		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="aivd-filters">';
		echo '<input type="hidden" name="action" value="aivd_gsc"><input type="hidden" name="task" value="import">';
		wp_nonce_field( 'aivd_gsc', '_wpnonce', false );
		echo '<label class="aivd-field"><span>' . esc_html__( 'Search Console file (.xlsx, .zip or .csv)', 'trailseo-ai-visibility' ) . '</span> <input type="file" name="aivd_file" accept=".xlsx,.zip,.csv" required></label> ';
		echo '<button type="submit" class="button' . ( $has_data ? '' : ' button-primary' ) . '">' . esc_html__( 'Import', 'trailseo-ai-visibility' ) . '</button></form>';
		echo '<p class="aivd-note">' . esc_html__( 'The file is read on your own server and is not kept: only the addresses, their figures, the dates and the filters are stored. Nothing is sent anywhere. Each import replaces the previous one.', 'trailseo-ai-visibility' ) . '</p>';

		if ( $has_data ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="aivd_gsc">';
			echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( 'aivd_gsc' ) ) . '">';
			echo '<button type="submit" class="button-link button-link-delete" name="task" value="delete">' . esc_html__( 'Delete this data', 'trailseo-ai-visibility' ) . '</button></form>';
		}
	}

	/**
	 * Figures, period and warnings of the import.
	 *
	 * @param array $data Import.
	 */
	private static function render_summary( array $data ) {
		$totals = AIVD_Gsc::totals( $data );
		$format = (string) get_option( 'date_format' );

		echo '<p>' . esc_html(
			sprintf(
				/* translators: 1: pages without clicks, 2: pages shown. */
				_n( '%1$s of the %2$s page shown got no clicks.', '%1$s of the %2$s pages shown got no clicks.', $totals['pages'], 'trailseo-ai-visibility' ),
				number_format_i18n( $totals['silent'] ),
				number_format_i18n( $totals['pages'] )
			)
		) . '</p>';

		$notes = array();
		if ( '' !== $data['from'] ) {
			$utc = new DateTimeZone( 'UTC' );
			/* translators: 1: first day, 2: last day. */
			$notes[] = sprintf( __( 'Data from %1$s to %2$s.', 'trailseo-ai-visibility' ), wp_date( $format, (int) strtotime( $data['from'] . ' UTC' ), $utc ), wp_date( $format, (int) strtotime( $data['to'] . ' UTC' ), $utc ) );
		}
		/* translators: %s: date. */
		$notes[] = sprintf( __( 'Imported on %s.', 'trailseo-ai-visibility' ), wp_date( $format, $data['imported'] ) );
		if ( $data['filters'] ) {
			$filters = array();
			foreach ( $data['filters'] as $filter ) {
				$filters[] = $filter[0] . ': ' . $filter[1];
			}
			/* translators: %s: list of filters. */
			$notes[] = sprintf( __( 'Filters of the file: %s.', 'trailseo-ai-visibility' ), implode( ' · ', $filters ) );
		}
		if ( $data['others'] > 0 ) {
			/* translators: %s: number of addresses. */
			$notes[] = sprintf( _n( '%s address of another site was left out.', '%s addresses of other sites were left out.', $data['others'], 'trailseo-ai-visibility' ), number_format_i18n( $data['others'] ) );
		}
		echo '<p class="aivd-note">' . esc_html( implode( ' ', $notes ) ) . '</p>';

		if ( $totals['silent'] > 0 && $totals['most'] < AIVD_Gsc::ENOUGH ) {
			echo '<div class="aivd-status aivd-status--stale"><p>' . esc_html(
				sprintf(
					/* translators: 1: most impressions of a page, 2: impressions needed. */
					__( 'There is too little data to draw conclusions: the most shown page without clicks has %1$s impressions. Below %2$s, getting no clicks can be pure chance. Use the list as a source of ideas and import again in a few weeks.', 'trailseo-ai-visibility' ),
					number_format_i18n( $totals['most'] ),
					number_format_i18n( AIVD_Gsc::ENOUGH )
				)
			) . '</p></div>';
		}
	}

	/**
	 * List of pages.
	 *
	 * @param array $data Import.
	 */
	private static function render_list( array $data ) {
		$number = isset( $_GET['pagenum'] ) ? max( 1, absint( $_GET['pagenum'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Chooses what to show.
		$page   = AIVD_Gsc::silent_pages( $data, ( $number - 1 ) * self::PER_PAGE, self::PER_PAGE );
		$totals = AIVD_Gsc::totals( $data );
		if ( ! $page['rows'] ) {
			echo '<p>' . esc_html(
				0 === $totals['silent']
					? __( 'Every page shown in the file got at least one click.', 'trailseo-ai-visibility' )
					: __( 'There are no pages without clicks here among the content you can edit.', 'trailseo-ai-visibility' )
			) . '</p>';
		} else {
			echo '<table class="widefat striped aivd-table"><thead><tr>';
			foreach ( array( __( 'Page', 'trailseo-ai-visibility' ), __( 'Impressions', 'trailseo-ai-visibility' ), __( 'What to add', 'trailseo-ai-visibility' ), __( 'Actions', 'trailseo-ai-visibility' ) ) as $label ) {
				echo '<th scope="col">' . esc_html( $label ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			foreach ( $page['rows'] as $row ) {
				// When nothing has enough data, the warning above already says so.
				self::render_row( $row, $totals['most'] >= AIVD_Gsc::ENOUGH );
			}
			echo '</tbody></table>';
		}

		if ( $number > 1 || $page['more'] ) {
			echo '<p class="aivd-actions">';
			if ( $number > 1 ) {
				echo '<a class="button" href="' . esc_url( AIVD_Workspace::url( 'google' ) ) . '">' . esc_html__( 'Back to the beginning', 'trailseo-ai-visibility' ) . '</a> ';
			}
			if ( $page['more'] ) {
				echo '<a class="button" href="' . esc_url( AIVD_Workspace::url( 'google', array( 'pagenum' => $number + 1 ) ) ) . '">' . esc_html__( 'Next', 'trailseo-ai-visibility' ) . '</a>';
			}
			echo '</p>';
		}
	}

	/**
	 * One page of the list.
	 *
	 * @param array $row  Row of AIVD_Gsc::silent_pages().
	 * @param bool  $mark Whether to mark the pages with little data.
	 */
	private static function render_row( array $row, $mark ) {
		list( $url, $post, $impressions, $addresses ) = $row;

		$path  = rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
		$path  = ( '' === $path ? '/' : $path ) . ( ! $post && '' !== $query ? '?' . $query : '' );
		$title = $post ? AIVD_Repurpose::title( $post ) : $path;

		echo '<tr><th scope="row">' . esc_html( $title );
		if ( $post ) {
			echo '<br><span class="aivd-muted">' . esc_html( $path ) . '</span>';
		}
		if ( $addresses > 1 ) {
			/* translators: %s: number of addresses, 2 or more. */
			echo '<br><span class="aivd-muted">' . esc_html( sprintf( __( 'Adds up %s addresses of the same page.', 'trailseo-ai-visibility' ), number_format_i18n( $addresses ) ) ) . '</span>';
		}
		echo '</th><td data-label="' . esc_attr__( 'Impressions', 'trailseo-ai-visibility' ) . '">' . esc_html( number_format_i18n( $impressions ) );
		if ( $mark && $impressions < AIVD_Gsc::ENOUGH ) {
			echo '<br><span class="aivd-muted">' . esc_html__( 'Little data', 'trailseo-ai-visibility' ) . '</span>';
		}
		echo '</td><td data-label="' . esc_attr__( 'What to add', 'trailseo-ai-visibility' ) . '">';

		$video = '';
		if ( $post ) {
			$idea  = AIVD_Gsc::suggest( $post );
			$video = $idea['video'];
			echo '<p>' . ( '' !== $idea['label'] ? '<span class="aivd-tag">' . esc_html( $idea['label'] ) . '</span> ' : '' ) . esc_html( $idea['text'] ) . '</p>';
			if ( '' !== $video ) {
				echo '<p>' . esc_html( __( 'A video also fits.', 'trailseo-ai-visibility' ) . ' ' . $video ) . '</p>';
			}
		} else {
			echo '<p>' . esc_html__( 'It does not match any published content. It may be the home page, a category, a file or a page that has moved. Check it by hand.', 'trailseo-ai-visibility' ) . '</p>';
		}

		echo '</td><td data-label="' . esc_attr__( 'Actions', 'trailseo-ai-visibility' ) . '"><div class="aivd-actions">';
		if ( $post ) {
			AIVD_Workspace::action_link( (string) get_edit_post_link( $post->ID, 'raw' ), __( 'Edit', 'trailseo-ai-visibility' ), $title );
		}
		AIVD_Workspace::action_link( $post ? (string) get_permalink( $post ) : $url, __( 'View', 'trailseo-ai-visibility' ), $title );
		if ( '' !== $video && AIVD_Audit::is_eligible( $post ) ) {
			AIVD_Workspace::action_link(
				AIVD_Workspace::url(
					'repurpose',
					array(
						'post_id' => $post->ID,
						'format'  => 'vertical',
					)
				),
				__( 'Prepare script', 'trailseo-ai-visibility' ),
				$title
			);
		}
		echo '</div></td></tr>';
	}

	/**
	 * What the figures do and do not say.
	 */
	private static function render_limits() {
		echo '<h2>' . esc_html__( 'How to read it', 'trailseo-ai-visibility' ) . '</h2><ul class="aivd-limits">';
		$limits = array(
			__( 'Being shown also counts: these pages are not bad and do not need to be removed. The idea is to add something that the AI answer cannot give.', 'trailseo-ai-visibility' ),
			__( 'The suggestions come from fixed rules about your saved content. They do not promise clicks.', 'trailseo-ai-visibility' ),
			__( 'Search Console exports as 0 the figures it shows as “~” or “-”, so some page may have had a click.', 'trailseo-ai-visibility' ),
			__( 'The sum of the pages may not match the total of the chart, because Google counts them in different ways.', 'trailseo-ai-visibility' ),
		);
		foreach ( $limits as $limit ) {
			echo '<li>' . esc_html( $limit ) . '</li>';
		}
		echo '<li>' . esc_html__( 'Search Console tells which pages the AI shows, not for which questions. Mencoro follows the questions you choose.', 'trailseo-ai-visibility' );
		if ( current_user_can( 'manage_options' ) && ! AIVD_Settings::is_configured() ) {
			echo ' <a href="' . esc_url( AIVD_Settings::page_url( 'mencoro' ) ) . '">' . esc_html__( 'Connect Mencoro', 'trailseo-ai-visibility' ) . '</a>';
		}
		echo '</li></ul>';
	}
}
