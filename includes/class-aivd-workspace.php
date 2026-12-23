<?php
/**
 * The plugin's own panel, with its entry in the admin menu.
 *
 * @package AIVisibilityDashboard
 */

defined( 'ABSPATH' ) || exit;

/**
 * Overview, opportunities, repurposing and help, plus their form handlers.
 *
 * Everything works without JavaScript; admin.js only saves clicks.
 */
class AIVD_Workspace {

	const PAGE = 'trailseo-ai-visibility';

	const PER_PAGE = 20;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_filter( 'submenu_file', array( __CLASS__, 'current_submenu' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_aivd_scan', array( __CLASS__, 'handle_scan' ) );
		add_action( 'admin_post_aivd_decide', array( __CLASS__, 'handle_decide' ) );
		add_action( 'admin_post_aivd_download', array( __CLASS__, 'handle_download' ) );
		add_action( 'wp_ajax_aivd_scan_step', array( __CLASS__, 'ajax_scan_step' ) );
	}

	/**
	 * Registers the panel, with one entry per tab and another for the settings.
	 *
	 * The tabs are plain links to the same screen, so WordPress has only one
	 * page to protect. The settings stay under Settings, at their usual address.
	 */
	public static function menu() {
		$capability = AIVD_Settings::widget_capability();
		add_menu_page(
			'TrailSEO AI Visibility',
			'TrailSEO AI',
			$capability,
			self::PAGE,
			array( __CLASS__, 'render' ),
			'dashicons-visibility',
			58
		);
		foreach ( self::tabs() as $id => $label ) {
			if ( 'overview' === $id ) {
				add_submenu_page( self::PAGE, 'TrailSEO AI Visibility', $label, $capability, self::PAGE, array( __CLASS__, 'render' ) );
			} else {
				add_submenu_page( self::PAGE, $label, $label, $capability, self::submenu_slug( $id ) );
			}
		}
		add_submenu_page( self::PAGE, __( 'Settings', 'trailseo-ai-visibility' ), __( 'Settings', 'trailseo-ai-visibility' ), 'manage_options', 'options-general.php?page=ai-visibility-dashboard' );
	}

	/**
	 * Tabs of the panel.
	 *
	 * @return string[] Names by identifier.
	 */
	private static function tabs() {
		return array(
			'overview'      => __( 'Overview', 'trailseo-ai-visibility' ),
			'opportunities' => __( 'Opportunities', 'trailseo-ai-visibility' ),
			'google'        => __( 'Google AI', 'trailseo-ai-visibility' ),
			'repurpose'     => __( 'Repurpose', 'trailseo-ai-visibility' ),
			'help'          => __( 'Help', 'trailseo-ai-visibility' ),
		);
	}

	/**
	 * Tab asked for, or the overview.
	 *
	 * @return string
	 */
	private static function current_tab() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Chooses what to show.
		return isset( self::tabs()[ $tab ] ) ? $tab : 'overview';
	}

	/**
	 * What WordPress prints as the link of a tab in the menu.
	 *
	 * @param string $tab Tab.
	 * @return string
	 */
	private static function submenu_slug( $tab ) {
		return 'admin.php?page=' . self::PAGE . '&tab=' . $tab;
	}

	/**
	 * Marks the open tab in the menu.
	 *
	 * @param string|null $submenu_file Current entry.
	 * @param string      $parent_file  Current menu.
	 * @return string|null
	 */
	public static function current_submenu( $submenu_file, $parent_file ) {
		if ( self::PAGE !== $parent_file || 'overview' === self::current_tab() ) {
			return $submenu_file;
		}
		return self::submenu_slug( self::current_tab() );
	}

	/**
	 * Loads the style and the script on this screen only.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::PAGE === $hook ) {
			wp_enqueue_style( 'aivd-admin', AIVD_URL . 'assets/admin.css', array(), AIVD_VERSION );
			self::enqueue_script();
		}
	}

	/**
	 * Loads the script with its texts.
	 */
	public static function enqueue_script() {
		wp_enqueue_script( 'aivd-admin', AIVD_URL . 'assets/admin.js', array(), AIVD_VERSION, true );
		wp_localize_script(
			'aivd-admin',
			'aivdAdmin',
			array(
				'ajax'      => admin_url( 'admin-ajax.php' ),
				'copied'    => __( 'Copied.', 'trailseo-ai-visibility' ),
				'notCopied' => __( 'It could not be copied. Select the text and copy it by hand.', 'trailseo-ai-visibility' ),
				'paused'    => __( 'The analysis has paused. Use Continue to resume it.', 'trailseo-ai-visibility' ),
				'unsaved'   => __( 'There are unsaved changes: this result is about the saved version.', 'trailseo-ai-visibility' ),
				'failed'    => __( 'It could not be updated. Reload the page and try again.', 'trailseo-ai-visibility' ),
			)
		);
	}

	/**
	 * Address of a tab.
	 *
	 * @param string $tab  Tab.
	 * @param array  $args More arguments.
	 * @return string
	 */
	public static function url( $tab = 'overview', array $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'page' => self::PAGE,
					'tab'  => $tab,
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/*
	 * Handlers.
	 */

	/**
	 * Stops the request unless the user may do this.
	 *
	 * @param bool $allowed Whether the user may.
	 */
	private static function allow( $allowed ) {
		if ( ! $allowed ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'trailseo-ai-visibility' ), 403 );
		}
	}

	/**
	 * Post ID sent in a form.
	 *
	 * @return int
	 */
	private static function posted_id() {
		return isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Needed to know which nonce to check; every caller checks it next.
	}

	/**
	 * Starts, continues or cancels the analysis of the library.
	 */
	public static function handle_scan() {
		self::allow( current_user_can( 'manage_options' ) );
		check_admin_referer( 'aivd_scan' );
		$task = isset( $_POST['task'] ) ? sanitize_key( wp_unslash( $_POST['task'] ) ) : '';
		if ( 'cancel' === $task ) {
			AIVD_Radar::cancel();
		} elseif ( 'start' === $task || 'continue' === $task ) {
			if ( 'start' === $task ) {
				AIVD_Radar::start();
			} else {
				AIVD_Radar::resume();
			}
			if ( ! AIVD_Radar::step() ) {
				self::flash(
					AIVD_Install::is_ready()
					? __( 'A batch is already being analysed. Wait a few seconds and use Continue.', 'trailseo-ai-visibility' )
					: self::no_tables()
				);
			}
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * Same, one batch at a time, while the screen is open.
	 */
	public static function ajax_scan_step() {
		if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'aivd_scan', false, false ) ) {
			wp_send_json_error( null, 403 );
		}
		$moved = AIVD_Radar::step();
		ob_start();
		self::render_overview_body();
		wp_send_json_success(
			array(
				'html'    => ob_get_clean(),
				'running' => 'running' === AIVD_Radar::scan()['status'],
				'busy'    => ! $moved,
			)
		);
	}

	/**
	 * Snoozes a post, marks it as reviewed or opens it again.
	 */
	public static function handle_decide() {
		$post_id = self::posted_id();
		self::allow( $post_id && AIVD_Radar::can_edit( $post_id ) );
		check_admin_referer( 'aivd_decide_' . $post_id );
		$decision = isset( $_POST['decision'] ) ? sanitize_key( wp_unslash( $_POST['decision'] ) ) : '';
		$messages = array(
			'snoozed'  => __( 'Snoozed for 7 days. It comes back earlier if its content changes.', 'trailseo-ai-visibility' ),
			'reviewed' => __( 'Marked as reviewed. It comes back if its content changes.', 'trailseo-ai-visibility' ),
			'open'     => __( 'Back in the list of opportunities.', 'trailseo-ai-visibility' ),
		);
		self::flash(
			isset( $messages[ $decision ] ) && AIVD_Radar::decide( $post_id, $decision )
				? $messages[ $decision ]
				: __( 'It could not be saved: this post has to be analysed again first.', 'trailseo-ai-visibility' )
		);
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : self::url() );
		exit;
	}

	/**
	 * Sends the text on the screen, as edited, as a UTF-8 file. Nothing is stored.
	 */
	public static function handle_download() {
		$post_id = self::posted_id();
		$post    = get_post( $post_id );
		self::allow( AIVD_Audit::is_eligible( $post ) && AIVD_Radar::can_edit( $post_id ) );
		check_admin_referer( 'aivd_repurpose_' . $post_id );

		$format = isset( $_POST['format'] ) ? sanitize_key( wp_unslash( $_POST['format'] ) ) : '';
		// Plain text the user has just edited: it goes back to the same user as a text file, so only its encoding is checked.
		$text = isset( $_POST['text'] ) ? wp_check_invalid_utf8( wp_unslash( $_POST['text'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- See above.
		if ( ! is_string( $text ) || '' === $text || strlen( $text ) > AIVD_Repurpose::MAX_BYTES || ! isset( AIVD_Repurpose::formats()[ $format ] ) ) {
			wp_die( esc_html__( 'There is no text to download, or it is too long.', 'trailseo-ai-visibility' ), 400 );
		}

		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: attachment; filename="' . AIVD_Repurpose::filename( $post, $format ) . '"' );
		echo $text; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A text/plain attachment with nosniff, not HTML.
		exit;
	}

	/**
	 * Leaves a message for the next page the user sees.
	 *
	 * @param string $message Message.
	 */
	public static function flash( $message ) {
		set_transient( 'aivd_local_notice_' . get_current_user_id(), $message, MINUTE_IN_SECONDS );
	}

	/**
	 * Shows that message, once.
	 */
	public static function render_flash() {
		$key     = 'aivd_local_notice_' . get_current_user_id();
		$message = get_transient( $key );
		if ( is_string( $message ) && '' !== $message ) {
			delete_transient( $key );
			echo '<div class="aivd-status" role="status"><p>' . esc_html( $message ) . '</p></div>';
		}
	}

	/**
	 * Message when the tables cannot be created.
	 *
	 * @return string
	 */
	private static function no_tables() {
		return __( 'The plugin could not create its tables in the database, so the local analysis is not available. Ask your host to allow WordPress to create tables.', 'trailseo-ai-visibility' );
	}

	/*
	 * Screen.
	 */

	/**
	 * Renders the screen.
	 */
	public static function render() {
		if ( ! AIVD_Radar::can_use() ) {
			return;
		}
		$tabs = self::tabs();
		$tab  = self::current_tab();

		echo '<div class="wrap aivd aivd-work"><h1>TrailSEO AI Visibility</h1>';
		echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Sections', 'trailseo-ai-visibility' ) . '">';
		foreach ( $tabs as $id => $label ) {
			echo '<a class="nav-tab' . ( $id === $tab ? ' nav-tab-active' : '' ) . '"' . ( $id === $tab ? ' aria-current="page"' : '' ) . ' href="' . esc_url( self::url( $id ) ) . '">' . esc_html( $label ) . '</a>';
		}
		if ( current_user_can( 'manage_options' ) ) {
			echo '<a class="aivd-tabs__settings" href="' . esc_url( AIVD_Settings::page_url() ) . '">' . esc_html__( 'Settings', 'trailseo-ai-visibility' ) . '</a>';
		}
		echo '</nav>';

		self::render_flash();

		if ( ! AIVD_Install::ensure() && ! in_array( $tab, array( 'google', 'repurpose', 'help' ), true ) ) {
			echo '<div class="aivd-state aivd-state--error" role="alert"><p>' . esc_html( self::no_tables() ) . '</p></div></div>';
			return;
		}

		switch ( $tab ) {
			case 'opportunities':
				AIVD_Radar::process_pending();
				self::render_opportunities();
				break;
			case 'google':
				AIVD_Gsc_Screen::render();
				break;
			case 'repurpose':
				self::render_repurpose();
				break;
			case 'help':
				AIVD_Help::render();
				AIVD_Links::render();
				break;
			default:
				AIVD_Radar::process_pending();
				self::render_overview();
				AIVD_Links::render();
		}
		echo '</div>';
	}

	/**
	 * Overview tab.
	 */
	private static function render_overview() {
		$auto = current_user_can( 'manage_options' ) && 'running' === AIVD_Radar::scan()['status'];
		echo '<div id="aivd-overview" aria-live="polite"' . ( $auto ? ' data-aivd-scan="' . esc_attr( wp_create_nonce( 'aivd_scan' ) ) . '"' : '' ) . '>';
		self::render_overview_body();
		echo '</div>';
	}

	/**
	 * Part of the overview that changes as the analysis advances.
	 */
	private static function render_overview_body() {
		echo '<h2>' . esc_html__( 'What to review this week', 'trailseo-ai-visibility' ) . '</h2>';
		self::render_priorities();
		echo '<h2>' . esc_html__( 'Analysis', 'trailseo-ai-visibility' ) . '</h2>';
		self::render_scan();
		echo '<p class="aivd-note">' . esc_html__( 'These are observations about how your saved content is built. They do not measure visibility in AI answers, quality or traffic, and do not promise more citations.', 'trailseo-ai-visibility' ) . '</p>';
	}

	/**
	 * State of the analysis and its buttons.
	 */
	public static function render_scan() {
		$scan  = AIVD_Radar::scan();
		$admin = current_user_can( 'manage_options' );
		$when  = (string) get_option( 'date_format' ) . ' ' . (string) get_option( 'time_format' );

		switch ( $scan['status'] ) {
			case 'running':
			case 'cancelled':
				/* translators: 1: posts analysed, 2: posts to analyse. */
				$text = sprintf( __( '%1$s of %2$s analysed.', 'trailseo-ai-visibility' ), number_format_i18n( $scan['done'] ), number_format_i18n( max( $scan['total'], $scan['done'] ) ) );
				$text = ( 'running' === $scan['status'] ? __( 'Analysis in progress.', 'trailseo-ai-visibility' ) : __( 'Analysis stopped.', 'trailseo-ai-visibility' ) ) . ' ' . $text;
				break;
			case 'done':
				/* translators: 1: posts analysed, 2: date and time. */
				$text = sprintf( _n( '%1$s post analysed. Finished on %2$s.', '%1$s posts analysed. Finished on %2$s.', $scan['done'], 'trailseo-ai-visibility' ), number_format_i18n( $scan['done'] ), wp_date( $when, $scan['finished'] ) );
				break;
			default:
				$text = __( 'Your content has not been analysed yet.', 'trailseo-ai-visibility' );
		}
		echo '<p class="aivd-scan__text">' . esc_html( $text ) . '</p>';

		if ( 'running' === $scan['status'] && $scan['total'] > 0 ) {
			echo '<progress class="aivd-progress" max="' . esc_attr( (string) $scan['total'] ) . '" value="' . esc_attr( (string) min( $scan['done'], $scan['total'] ) ) . '" aria-label="' . esc_attr__( 'Progress of the analysis', 'trailseo-ai-visibility' ) . '"></progress>';
		}
		if ( $scan['errors'] ) {
			$count = count( $scan['errors'] );
			/* translators: %s: number of posts. */
			echo '<p class="aivd-note">' . esc_html( sprintf( _n( '%s post could not be analysed; the rest were.', '%s posts could not be analysed; the rest were.', $count, 'trailseo-ai-visibility' ), number_format_i18n( $count ) ) ) . '</p>';
		}

		if ( ! $admin ) {
			if ( 'done' !== $scan['status'] ) {
				echo '<p class="aivd-note">' . esc_html__( 'Only an administrator can start or continue the analysis.', 'trailseo-ai-visibility' ) . '</p>';
			}
			return;
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="aivd-actions">';
		echo '<input type="hidden" name="action" value="aivd_scan">';
		wp_nonce_field( 'aivd_scan', '_wpnonce', false );
		if ( 'running' === $scan['status'] || 'cancelled' === $scan['status'] ) {
			self::task_button( 'continue', __( 'Continue', 'trailseo-ai-visibility' ), true );
			if ( 'running' === $scan['status'] ) {
				self::task_button( 'cancel', __( 'Cancel', 'trailseo-ai-visibility' ) );
			} else {
				self::task_button( 'start', __( 'Start again', 'trailseo-ai-visibility' ) );
			}
		} elseif ( 'done' === $scan['status'] ) {
			self::task_button( 'start', __( 'Analyse again', 'trailseo-ai-visibility' ) );
		} else {
			self::task_button( 'start', __( 'Analyse my content', 'trailseo-ai-visibility' ), true );
		}
		echo '</form>';
	}

	/**
	 * Button of the analysis form.
	 *
	 * @param string $task    Task.
	 * @param string $label   Label.
	 * @param bool   $primary Main action.
	 */
	private static function task_button( $task, $label, $primary = false ) {
		echo '<button type="submit" class="button' . ( $primary ? ' button-primary' : '' ) . '" name="task" value="' . esc_attr( $task ) . '">' . esc_html( $label ) . '</button> ';
	}

	/**
	 * Up to three posts to review, or why there are none. Shared with the widget.
	 */
	public static function render_priorities() {
		$scan = AIVD_Radar::scan();
		$rows = AIVD_Radar::priorities();

		if ( $rows ) {
			echo '<ol class="aivd-tasks">';
			foreach ( $rows as $row ) {
				$post = get_post( $row['post_id'] );
				$rule = $row['rules'][ $row['reason'] ];
				echo '<li class="aivd-task">';
				echo '<p class="aivd-task__title"><strong>' . esc_html( AIVD_Repurpose::title( $post ) ) . '</strong></p>';
				echo '<p><span class="aivd-tag">' . esc_html( AIVD_Audit::label( $row['reason'] ) ) . '</span> ' . esc_html( AIVD_Audit::evidence( $rule ) . ' ' . AIVD_Audit::suggestion( $row['reason'] ) ) . '</p>';
				self::render_row_actions( $post, $row, 'imagenes' === $row['reason'] ? 'carousel' : 'vertical' );
				echo '</li>';
			}
			echo '</ol>';
		} elseif ( 'idle' === $scan['status'] ) {
			echo '<p>' . esc_html__( 'Analyse your published content to see up to three posts worth reviewing, why, and what you can do with them. It runs on your own site: no account, no cost and nothing is sent anywhere.', 'trailseo-ai-visibility' ) . '</p>';
		} elseif ( 0 === $scan['total'] && 0 === $scan['done'] ) {
			echo '<p>' . esc_html__( 'There is no public content to analyse yet. Publish your first post or page, without a password, and analyse it from here.', 'trailseo-ai-visibility' ) . '</p>';
			if ( current_user_can( 'edit_posts' ) ) {
				echo '<p><a class="button" href="' . esc_url( admin_url( 'post-new.php' ) ) . '">' . esc_html__( 'Write a post', 'trailseo-ai-visibility' ) . '</a></p>';
			}
		} elseif ( 'running' === $scan['status'] ) {
			echo '<p>' . esc_html__( 'Nothing to review among what has been analysed so far.', 'trailseo-ai-visibility' ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'Nothing left to review among the content you can edit.', 'trailseo-ai-visibility' ) . '</p>';
		}

		if ( AIVD_Radar::has_pending() ) {
			echo '<p class="aivd-note"><a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Some content was edited after the analysis. Open the overview to analyse it again.', 'trailseo-ai-visibility' ) . '</a></p>';
		}
	}

	/**
	 * Actions on one post.
	 *
	 * @param WP_Post $post   Post.
	 * @param array   $row    Row.
	 * @param string  $format Format to prepare.
	 */
	private static function render_row_actions( WP_Post $post, array $row, $format = 'vertical' ) {
		$title = AIVD_Repurpose::title( $post );
		echo '<div class="aivd-actions">';
		self::action_link( (string) get_edit_post_link( $post->ID, 'raw' ), __( 'Edit', 'trailseo-ai-visibility' ), $title );
		self::action_link(
			self::url(
				'repurpose',
				array(
					'post_id' => $post->ID,
					'format'  => $format,
				)
			),
			__( 'Prepare script', 'trailseo-ai-visibility' ),
			$title
		);
		if ( AIVD_Radar::CURRENT === $row['state'] && $row['flags'] ) {
			$decided = isset( $row['decision'] ) && self::is_decided( $row );
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			echo '<input type="hidden" name="action" value="aivd_decide"><input type="hidden" name="post_id" value="' . esc_attr( (string) $post->ID ) . '">';
			// Without an id attribute, since there are several of these forms per page.
			echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( 'aivd_decide_' . $post->ID ) ) . '">';
			wp_referer_field();
			$options = $decided
				? array( 'open' => __( 'Reopen', 'trailseo-ai-visibility' ) )
				: array(
					'snoozed'  => __( 'Snooze 7 days', 'trailseo-ai-visibility' ),
					'reviewed' => __( 'Mark as reviewed', 'trailseo-ai-visibility' ),
				);
			foreach ( $options as $value => $label ) {
				echo '<button type="submit" class="button-link" name="decision" value="' . esc_attr( $value ) . '">' . esc_html( $label ) . '<span class="screen-reader-text">: ' . esc_html( $title ) . '</span></button> ';
			}
			echo '</form>';
		}
		echo '</div>';
	}

	/**
	 * Whether the decision that came with a row is in force.
	 *
	 * @param array $row Row of AIVD_Radar::query().
	 * @return bool
	 */
	private static function is_decided( array $row ) {
		return 'reviewed' === $row['decision'] || ( 'snoozed' === $row['decision'] && (int) $row['until'] > time() );
	}

	/**
	 * Link that names its post for screen readers.
	 *
	 * @param string $url   Address.
	 * @param string $label Label.
	 * @param string $title Title of the post.
	 */
	public static function action_link( $url, $label, $title ) {
		echo '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '<span class="screen-reader-text">: ' . esc_html( $title ) . '</span></a> ';
	}

	/**
	 * Opportunities tab: the whole list, with filters.
	 */
	private static function render_opportunities() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filters.
		$type  = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : '';
		$rule  = isset( $_GET['rule'] ) ? sanitize_key( wp_unslash( $_GET['rule'] ) ) : '';
		$state = isset( $_GET['state'] ) ? sanitize_key( wp_unslash( $_GET['state'] ) ) : 'open';
		$after = isset( $_GET['after'] ) ? sanitize_text_field( wp_unslash( $_GET['after'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$states = array(
			'open'     => __( 'Open', 'trailseo-ai-visibility' ),
			'snoozed'  => __( 'Snoozed', 'trailseo-ai-visibility' ),
			'reviewed' => __( 'Reviewed', 'trailseo-ai-visibility' ),
			'pending'  => __( 'Waiting to be analysed', 'trailseo-ai-visibility' ),
			'clean'    => __( 'Nothing to suggest', 'trailseo-ai-visibility' ),
		);
		$types  = array( '' => __( 'All types', 'trailseo-ai-visibility' ) );
		foreach ( AIVD_Radar::post_types() as $name ) {
			$types[ $name ] = get_post_type_object( $name )->labels->name;
		}
		$rules = array_merge( array( '' => __( 'All opportunities', 'trailseo-ai-visibility' ) ), AIVD_Audit::labels() );
		$state = isset( $states[ $state ] ) ? $state : 'open';
		$type  = isset( $types[ $type ] ) ? $type : '';
		$rule  = isset( $rules[ $rule ] ) ? $rule : '';
		$after = preg_match( '/^[\d-]{4,40}\|\d{1,20}$/', $after ) ? $after : '';

		echo '<h2>' . esc_html__( 'Opportunities', 'trailseo-ai-visibility' ) . '</h2>';
		echo '<form method="get" class="aivd-filters"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '"><input type="hidden" name="tab" value="opportunities">';
		self::select( 'type', __( 'Type', 'trailseo-ai-visibility' ), $types, $type );
		self::select( 'rule', __( 'Opportunity', 'trailseo-ai-visibility' ), $rules, $rule );
		self::select( 'state', __( 'Status', 'trailseo-ai-visibility' ), $states, $state );
		echo '<button type="submit" class="button">' . esc_html__( 'Filter', 'trailseo-ai-visibility' ) . '</button></form>';

		$page = AIVD_Radar::query(
			array(
				'type'  => $type,
				'rule'  => $rule,
				'state' => $state,
				'after' => $after,
				'limit' => self::PER_PAGE,
			)
		);
		if ( ! $page['rows'] ) {
			echo '<p>' . esc_html(
				'idle' === AIVD_Radar::scan()['status']
					? __( 'Your content has not been analysed yet. Start in the Overview tab.', 'trailseo-ai-visibility' )
					: __( 'There is nothing with these filters.', 'trailseo-ai-visibility' )
			) . '</p>';
			return;
		}

		echo '<table class="widefat striped aivd-table"><thead><tr>';
		foreach ( array( __( 'Title', 'trailseo-ai-visibility' ), __( 'Reason', 'trailseo-ai-visibility' ), __( 'Checks', 'trailseo-ai-visibility' ), __( 'Last modified', 'trailseo-ai-visibility' ), __( 'Actions', 'trailseo-ai-visibility' ) ) as $label ) {
			echo '<th scope="col">' . esc_html( $label ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $page['rows'] as $row ) {
			self::render_table_row( $row, $rule );
		}
		echo '</tbody></table>';

		echo '<p class="aivd-actions">';
		$filters = array(
			'type'  => $type,
			'rule'  => $rule,
			'state' => $state,
		);
		if ( '' !== $after ) {
			echo '<a class="button" href="' . esc_url( self::url( 'opportunities', $filters ) ) . '">' . esc_html__( 'Back to the beginning', 'trailseo-ai-visibility' ) . '</a> ';
		}
		if ( '' !== $page['next'] ) {
			echo '<a class="button" href="' . esc_url( self::url( 'opportunities', $filters + array( 'after' => rawurlencode( $page['next'] ) ) ) ) . '">' . esc_html__( 'Next', 'trailseo-ai-visibility' ) . '</a>';
		}
		echo '</p>';
	}

	/**
	 * One post of the list.
	 *
	 * @param array  $row  Row.
	 * @param string $rule Rule being filtered, shown first.
	 */
	private static function render_table_row( array $row, $rule ) {
		$post     = get_post( $row['post_id'] );
		$findings = $row['rules'] ? AIVD_Audit::findings( $row['rules'] ) : array();
		if ( in_array( $rule, $findings, true ) ) {
			$findings = array_merge( array( $rule ), array_diff( $findings, array( $rule ) ) );
		}
		$cell = static function ( $label, $class_name = '' ) {
			echo '<td data-label="' . esc_attr( $label ) . '" class="' . esc_attr( $class_name ) . '">';
		};

		echo '<tr><th scope="row">' . esc_html( AIVD_Repurpose::title( $post ) ) . '<br><span class="aivd-muted">' . esc_html( get_post_type_object( $post->post_type )->labels->singular_name ) . '</span></th>';
		$cell( __( 'Reason', 'trailseo-ai-visibility' ) );
		if ( AIVD_Radar::FAILED === $row['state'] ) {
			echo esc_html__( 'It could not be analysed.', 'trailseo-ai-visibility' );
		} elseif ( AIVD_Radar::PENDING === $row['state'] ) {
			echo esc_html__( 'Edited after the last analysis.', 'trailseo-ai-visibility' );
		} elseif ( ! $findings ) {
			echo esc_html__( 'Nothing to suggest.', 'trailseo-ai-visibility' );
		} else {
			echo '<ul class="aivd-reasons">';
			foreach ( $findings as $id ) {
				echo '<li><strong>' . esc_html( AIVD_Audit::label( $id ) ) . ':</strong> ' . esc_html( AIVD_Audit::evidence( $row['rules'][ $id ] ) ) . '</li>';
			}
			echo '</ul>';
		}
		echo '</td>';
		$cell( __( 'Checks', 'trailseo-ai-visibility' ) );
		echo esc_html( $row['rules'] ? AIVD_Audit::summary( $row['rules'] ) : '—' ) . '</td>';
		$cell( __( 'Last modified', 'trailseo-ai-visibility' ) );
		echo esc_html( wp_date( (string) get_option( 'date_format' ), AIVD_Audit::modified( $post ) ) ) . '</td>';
		$cell( __( 'Actions', 'trailseo-ai-visibility' ) );
		self::render_row_actions( $post, $row, 'imagenes' === $rule ? 'carousel' : 'vertical' );
		echo '</td></tr>';
	}

	/**
	 * Labelled drop-down.
	 *
	 * @param string $name    Name.
	 * @param string $label   Label.
	 * @param array  $options Options.
	 * @param string $current Selected one.
	 */
	private static function select( $name, $label, array $options, $current ) {
		echo '<label class="aivd-field"><span>' . esc_html( $label ) . '</span> <select name="' . esc_attr( $name ) . '">';
		foreach ( $options as $value => $text ) {
			echo '<option value="' . esc_attr( (string) $value ) . '"' . selected( $current, (string) $value, false ) . '>' . esc_html( $text ) . '</option>';
		}
		echo '</select></label> ';
	}

	/**
	 * Repurpose tab: choose a post, then a format, then edit, copy or download.
	 */
	private static function render_repurpose() {
		$post_id = isset( $_REQUEST['post_id'] ) ? absint( $_REQUEST['post_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Chooses what to show; permission is checked below.
		$post    = $post_id ? get_post( $post_id ) : null;

		echo '<h2>' . esc_html__( 'Repurpose', 'trailseo-ai-visibility' ) . '</h2>';
		if ( ! $post_id ) {
			self::render_picker();
			return;
		}
		if ( ! AIVD_Audit::is_eligible( $post ) || ! AIVD_Radar::can_edit( $post_id ) ) {
			// Same answer in every case, so it does not reveal whether the post exists.
			echo '<p>' . esc_html__( 'That content is not available: it has to be public, without a password, and you need permission to edit it.', 'trailseo-ai-visibility' ) . '</p>';
			self::render_picker();
			return;
		}

		// The form only shows a text and changes nothing, but it is still sent with a nonce.
		$sent = isset( $_POST['_wpnonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_wpnonce'] ) ), 'aivd_repurpose_' . $post_id );
		if ( $sent ) {
			$format = isset( $_POST['format'] ) ? sanitize_key( wp_unslash( $_POST['format'] ) ) : '';
			$brief  = array(
				'audience' => isset( $_POST['audience'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['audience'] ) ), 0, 200 ) : '',
				'goal'     => isset( $_POST['goal'] ) ? sanitize_key( wp_unslash( $_POST['goal'] ) ) : '',
				'tone'     => isset( $_POST['tone'] ) ? sanitize_key( wp_unslash( $_POST['tone'] ) ) : '',
			);
		} else {
			$format = isset( $_GET['format'] ) ? sanitize_key( wp_unslash( $_GET['format'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Preselects an option.
			$brief  = array(
				'audience' => '',
				'goal'     => '',
				'tone'     => '',
			);
		}
		$formats = AIVD_Repurpose::formats();
		$format  = isset( $formats[ $format ] ) ? $format : 'vertical';

		echo '<p>' . esc_html__( 'Article:', 'trailseo-ai-visibility' ) . ' <strong>' . esc_html( AIVD_Repurpose::title( $post ) ) . '</strong> · <a href="' . esc_url( self::url( 'repurpose' ) ) . '">' . esc_html__( 'Choose another', 'trailseo-ai-visibility' ) . '</a></p>';
		echo '<form method="post" class="aivd-brief" action="' . esc_url( self::url( 'repurpose', array( 'post_id' => $post_id ) ) ) . '">';
		wp_nonce_field( 'aivd_repurpose_' . $post_id, '_wpnonce', false );
		self::select( 'format', __( 'Format', 'trailseo-ai-visibility' ), $formats, $format );
		echo '<label class="aivd-field"><span>' . esc_html__( 'Audience', 'trailseo-ai-visibility' ) . '</span> <input type="text" name="audience" maxlength="200" value="' . esc_attr( $brief['audience'] ) . '" placeholder="' . esc_attr__( 'e.g. people starting a vegetable garden', 'trailseo-ai-visibility' ) . '"></label> ';
		self::select( 'goal', __( 'Goal', 'trailseo-ai-visibility' ), AIVD_Repurpose::goals(), $brief['goal'] );
		self::select( 'tone', __( 'Tone', 'trailseo-ai-visibility' ), AIVD_Repurpose::tones(), $brief['tone'] );
		echo '<button type="submit" class="button button-primary">' . esc_html__( 'Prepare text', 'trailseo-ai-visibility' ) . '</button></form>';

		$text = AIVD_Repurpose::build( $post, $format, $brief );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="aivd_download"><input type="hidden" name="post_id" value="' . esc_attr( (string) $post_id ) . '"><input type="hidden" name="format" value="' . esc_attr( $format ) . '">';
		wp_nonce_field( 'aivd_repurpose_' . $post_id, '_wpnonce', false );
		echo '<h3><label for="aivd-text">' . esc_html( $formats[ $format ] ) . '</label></h3>';
		echo '<p class="aivd-note" id="aivd-text-note">' . esc_html__( 'Edit it here before copying or downloading it. It is not saved: changing the options above replaces it. Fill in the parts in square brackets.', 'trailseo-ai-visibility' ) . '</p>';
		echo '<textarea id="aivd-text" name="text" rows="28" class="large-text aivd-text" aria-describedby="aivd-text-note">' . esc_textarea( $text ) . '</textarea>';
		echo '<p class="aivd-actions"><button type="button" class="button" data-aivd-copy="aivd-text" hidden>' . esc_html__( 'Copy text', 'trailseo-ai-visibility' ) . '</button> ';
		echo '<button type="submit" class="button">' . esc_html__( 'Download TXT', 'trailseo-ai-visibility' ) . '</button> <span role="status" data-aivd-copy-status></span></p></form>';

		AIVD_Links::render_next_step( $format );
		AIVD_Integrations::render_for( $format );
	}

	/**
	 * List of posts to choose from.
	 */
	private static function render_picker() {
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only search.
		echo '<p>' . esc_html__( 'Choose a published post to turn it into a script, a carousel, a newsletter or a social post, using its own headings and sentences.', 'trailseo-ai-visibility' ) . '</p>';
		echo '<form method="get" class="aivd-filters"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '"><input type="hidden" name="tab" value="repurpose">';
		echo '<label class="aivd-field"><span>' . esc_html__( 'Search by title', 'trailseo-ai-visibility' ) . '</span> <input type="search" name="s" value="' . esc_attr( $search ) . '"></label> <button type="submit" class="button">' . esc_html__( 'Search', 'trailseo-ai-visibility' ) . '</button></form>';

		$types = AIVD_Radar::post_types();
		$query = array(
			'post_type'              => $types ? $types : array( 'none' ),
			'post_status'            => 'publish',
			'has_password'           => false,
			'posts_per_page'         => 20,
			'orderby'                => 'modified',
			'no_found_rows'          => true,
			'ignore_sticky_posts'    => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);
		if ( '' !== $search ) {
			$query['s']              = $search;
			$query['search_columns'] = array( 'post_title' );
		}
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			$query['author'] = get_current_user_id();
		}
		$posts = array_filter(
			( new WP_Query( $query ) )->posts,
			static function ( $post ) {
				return AIVD_Radar::can_edit( $post->ID );
			}
		);
		if ( ! $posts ) {
			echo '<p>' . esc_html__( 'No public content that you can edit was found.', 'trailseo-ai-visibility' ) . '</p>';
			return;
		}
		echo '<ul class="aivd-picker">';
		foreach ( $posts as $post ) {
			echo '<li><a href="' . esc_url( self::url( 'repurpose', array( 'post_id' => $post->ID ) ) ) . '">' . esc_html( AIVD_Repurpose::title( $post ) ) . '</a></li>';
		}
		echo '</ul>';
	}
}
