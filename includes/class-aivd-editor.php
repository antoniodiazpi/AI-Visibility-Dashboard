<?php
/**
 * Editorial review in the list of posts and in the editor.
 *
 * @package AIVisibilityDashboard
 */

defined( 'ABSPATH' ) || exit;

/**
 * Column in the lists and box in both editors. Neither changes the post.
 */
class AIVD_Editor {

	/**
	 * Results of the posts on the current list, read in one query.
	 *
	 * @var array|null
	 */
	private static $rows = null;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'columns' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_box' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_footer-post.php', array( __CLASS__, 'footer_form' ) );
		add_action( 'admin_post_aivd_recheck', array( __CLASS__, 'handle_recheck' ) );
		add_action( 'wp_ajax_aivd_box', array( __CLASS__, 'ajax_box' ) );
	}

	/**
	 * Adds the column, unless it is turned off in the settings. Each user can
	 * also hide it in Screen Options.
	 */
	public static function columns() {
		if ( ! AIVD_Radar::can_use() || ! AIVD_Radar::local_settings()['column'] ) {
			return;
		}
		foreach ( AIVD_Radar::post_types() as $type ) {
			add_filter( "manage_{$type}_posts_columns", array( __CLASS__, 'add_column' ) );
			add_action( "manage_{$type}_posts_custom_column", array( __CLASS__, 'render_column' ), 10, 2 );
		}
	}

	/**
	 * Column heading.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function add_column( $columns ) {
		$columns['aivd_review'] = __( 'Editorial review', 'trailseo-ai-visibility' );
		return $columns;
	}

	/**
	 * Column cell.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Post.
	 */
	public static function render_column( $column, $post_id ) {
		if ( 'aivd_review' !== $column ) {
			return;
		}
		if ( null === self::$rows ) {
			global $wp_query;
			$ids        = $wp_query instanceof WP_Query ? wp_list_pluck( array_filter( (array) $wp_query->posts, 'is_object' ), 'ID' ) : array();
			self::$rows = AIVD_Radar::rows( array_merge( $ids, array( $post_id ) ) );
		} elseif ( ! array_key_exists( $post_id, self::$rows ) ) {
			// Hierarchical lists and Quick Edit can show others.
			self::$rows[ $post_id ] = AIVD_Radar::row( $post_id );
		}
		$row = isset( self::$rows[ $post_id ] ) ? self::$rows[ $post_id ] : null;

		if ( ! AIVD_Radar::can_edit( $post_id ) || ! AIVD_Audit::is_eligible( get_post( $post_id ) ) ) {
			echo '<span aria-hidden="true">—</span><span class="screen-reader-text">' . esc_html__( 'Not available', 'trailseo-ai-visibility' ) . '</span>';
		} elseif ( ! $row ) {
			echo esc_html__( 'Not analysed', 'trailseo-ai-visibility' );
		} elseif ( AIVD_Radar::CURRENT !== $row['state'] || ! $row['rules'] ) {
			echo esc_html__( 'Waiting to be analysed', 'trailseo-ai-visibility' );
		} else {
			echo esc_html( AIVD_Audit::summary( $row['rules'] ) );
			$findings = AIVD_Audit::findings( $row['rules'] );
			if ( $findings ) {
				echo '<br><small>' . esc_html( implode( ', ', array_map( array( 'AIVD_Audit', 'label' ), $findings ) ) ) . '</small>';
			}
		}
	}

	/**
	 * Adds the box to the editors.
	 *
	 * @param string       $type Post type.
	 * @param WP_Post|null $post Post.
	 */
	public static function add_box( $type, $post = null ) {
		if ( $post instanceof WP_Post && in_array( $type, AIVD_Radar::post_types(), true ) && AIVD_Radar::can_edit( $post->ID ) ) {
			add_meta_box( 'aivd_review', __( 'Editorial review', 'trailseo-ai-visibility' ), array( __CLASS__, 'render_box' ), $type, 'side', 'low' );
		}
	}

	/**
	 * Loads the style and the script in the editors with the box.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function assets( $hook ) {
		$screen = get_current_screen();
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || ! $screen || ! in_array( $screen->post_type, AIVD_Radar::post_types(), true ) || ! AIVD_Radar::can_use() ) {
			return;
		}
		wp_enqueue_style( 'aivd-admin', AIVD_URL . 'assets/admin.css', array(), AIVD_VERSION );
		AIVD_Workspace::enqueue_script();
	}

	/**
	 * Box in the editor.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function render_box( $post ) {
		echo '<div class="aivd aivd-box" data-aivd-box="' . esc_attr( (string) $post->ID ) . '" data-aivd-nonce="' . esc_attr( wp_create_nonce( 'aivd_recheck_' . $post->ID ) ) . '">';
		echo '<p class="aivd-status aivd-status--stale" role="status" data-aivd-unsaved hidden></p><div data-aivd-box-body>';
		self::render_box_body( $post );
		echo '</div></div>';
	}

	/**
	 * Result of the saved version of a post.
	 *
	 * @param WP_Post $post Post.
	 */
	private static function render_box_body( WP_Post $post ) {
		// $post can be the preview of an autosave: read what is saved.
		$post = get_post( $post->ID );
		if ( ! AIVD_Audit::is_eligible( $post ) ) {
			echo '<p>' . esc_html__( 'The review is available when the content is published, public and without a password.', 'trailseo-ai-visibility' ) . '</p>';
			return;
		}

		$row     = AIVD_Radar::row( $post->ID );
		$current = $row && AIVD_Radar::CURRENT === $row['state'] && $row['rules'];
		if ( ! $row ) {
			echo '<p>' . esc_html__( 'Not analysed yet.', 'trailseo-ai-visibility' ) . '</p>';
		} elseif ( ! $current ) {
			echo '<p>' . esc_html__( 'The saved content changed after the last analysis. Recalculate it.', 'trailseo-ai-visibility' ) . '</p>';
		} else {
			// The age moves on its own.
			$row['rules']['revision'] = AIVD_Audit::age( AIVD_Audit::modified( $post ) );
			echo '<p><strong>' . esc_html( AIVD_Audit::summary( $row['rules'] ) ) . '</strong><br><span class="aivd-muted">' . esc_html(
				sprintf(
					/* translators: %s: date and time. */
					__( 'Saved version, analysed on %s.', 'trailseo-ai-visibility' ),
					wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $row['checked'] )
				)
			) . '</span></p><ul class="aivd-rules">';
			foreach ( $row['rules'] as $id => $rule ) {
				if ( 'none' === $rule['s'] ) {
					continue;
				}
				echo '<li class="aivd-rule aivd-rule--' . esc_attr( $rule['s'] ) . '"><strong>' . esc_html( AIVD_Audit::label( $id ) ) . '</strong> <span class="aivd-rule__state">' . esc_html( AIVD_Audit::state_label( $rule['s'] ) ) . '</span><br>' . esc_html( AIVD_Audit::evidence( $rule ) );
				if ( in_array( $rule['s'], array( 'fail', 'offer' ), true ) ) {
					echo ' ' . esc_html( AIVD_Audit::suggestion( $id ) );
				}
				echo '</li>';
			}
			echo '</ul>';
		}

		// The box sits inside the editor's own form, so the button belongs to the one in the footer.
		echo '<p class="aivd-actions"><button type="submit" class="button" form="aivd-recheck" data-aivd-recheck>' . esc_html( $current ? __( 'Recalculate', 'trailseo-ai-visibility' ) : __( 'Analyse', 'trailseo-ai-visibility' ) ) . '</button> ';
		echo '<a href="' . esc_url( AIVD_Workspace::url( 'repurpose', array( 'post_id' => $post->ID ) ) ) . '">' . esc_html__( 'Repurpose', 'trailseo-ai-visibility' ) . '</a></p>';
	}

	/**
	 * Form behind the button, for when there is no JavaScript.
	 */
	public static function footer_form() {
		$post = get_post();
		if ( ! $post || ! in_array( $post->post_type, AIVD_Radar::post_types(), true ) || ! AIVD_Radar::can_edit( $post->ID ) ) {
			return;
		}
		echo '<form id="aivd-recheck" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" hidden><input type="hidden" name="action" value="aivd_recheck"><input type="hidden" name="post_id" value="' . esc_attr( (string) $post->ID ) . '"><input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( 'aivd_recheck_' . $post->ID ) ) . '"></form>';
	}

	/**
	 * Post of a request of the box, once permission and nonce are checked.
	 *
	 * @return WP_Post|null
	 */
	private static function requested_post() {
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$nonce   = isset( $_POST['_wpnonce'] ) ? sanitize_key( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! $post_id || ! AIVD_Radar::can_edit( $post_id ) || ! wp_verify_nonce( $nonce, 'aivd_recheck_' . $post_id ) ) {
			return null;
		}
		return get_post( $post_id );
	}

	/**
	 * Analyses one post now, reading its content again.
	 *
	 * @param WP_Post $post Post.
	 */
	private static function recheck( WP_Post $post ) {
		if ( AIVD_Audit::is_eligible( $post ) && AIVD_Install::ensure() ) {
			AIVD_Radar::analyse( $post, true );
		}
	}

	/**
	 * Button without JavaScript.
	 */
	public static function handle_recheck() {
		$post = self::requested_post();
		if ( ! $post ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'trailseo-ai-visibility' ), 403 );
		}
		self::recheck( $post );
		wp_safe_redirect( (string) get_edit_post_link( $post->ID, 'raw' ) );
		exit;
	}

	/**
	 * Button with JavaScript, also used to refresh the box after saving.
	 */
	public static function ajax_box() {
		$post = self::requested_post();
		if ( ! $post ) {
			wp_send_json_error( null, 403 );
		}
		self::recheck( $post );
		ob_start();
		self::render_box_body( $post );
		wp_send_json_success( array( 'html' => ob_get_clean() ) );
	}
}
