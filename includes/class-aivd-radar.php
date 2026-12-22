<?php
/**
 * Editorial radar: analyses the library in batches and picks what to review.
 *
 * @package AIVisibilityDashboard
 */

defined( 'ABSPATH' ) || exit;

/**
 * Local results of the audit. Never talks to any service.
 *
 * One row per post, with the order already worked out in an indexed column, so
 * the Dashboard reads a handful of rows however large the site is.
 */
class AIVD_Radar {

	const SCAN_OPTION  = 'aivd_scan';
	const LOCAL_OPTION = 'aivd_local';

	const BATCH       = 25;
	const LOCK        = 'scan';
	const LOCK_TTL    = 60;
	const SNOOZE_DAYS = 7;

	/**
	 * States of a row.
	 */
	const CURRENT = 0;
	const PENDING = 1;
	const FAILED  = 2;

	/**
	 * Every sort key from here on belongs to a post with nothing to suggest.
	 */
	const NOTHING = '99-9';

	/**
	 * Hooks that keep the results in step with the content.
	 */
	public static function init() {
		add_action( 'save_post', array( __CLASS__, 'on_save' ), 20, 2 );
		add_action( 'transition_post_status', array( __CLASS__, 'on_transition' ), 20, 3 );
		add_action( 'deleted_post', array( __CLASS__, 'forget' ) );
	}

	/*
	 * Settings of the local mode.
	 */

	/**
	 * Local settings, stored apart from the ones of Mencoro.
	 *
	 * @return array
	 */
	public static function local_settings() {
		$stored = get_option( self::LOCAL_OPTION, array() );
		return array_merge(
			array(
				'post_types' => array( 'post', 'page' ),
				'column'     => true,
			),
			is_array( $stored ) ? $stored : array()
		);
	}

	/**
	 * Post types that can be analysed.
	 *
	 * @return WP_Post_Type[] By name.
	 */
	public static function available_post_types() {
		$types = array_filter( get_post_types( array( 'public' => true ), 'objects' ), 'is_post_type_viewable' );
		unset( $types['attachment'] );
		return $types;
	}

	/**
	 * Post types being analysed.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		$settings = self::local_settings();
		return array_values( array_intersect( array_map( 'strval', (array) $settings['post_types'] ), array_keys( self::available_post_types() ) ) );
	}

	/**
	 * Whether the current user may use the editorial tools at all. Each
	 * operation on a post also requires permission to edit that post.
	 *
	 * @return bool
	 */
	public static function can_use() {
		return current_user_can( AIVD_Settings::widget_capability() );
	}

	/**
	 * Whether the current user may use the tools on a post.
	 *
	 * @param int $post_id Post.
	 * @return bool
	 */
	public static function can_edit( $post_id ) {
		return self::can_use() && current_user_can( 'edit_post', $post_id );
	}

	/*
	 * Results per post.
	 */

	/**
	 * Analyses a post, or reuses the stored result if neither the content nor
	 * the rules changed.
	 *
	 * @param WP_Post $post  Post. Must be eligible.
	 * @param bool    $force Read the content again even if it did not change.
	 * @return array Row, see row().
	 */
	public static function analyse( WP_Post $post, $force = false ) {
		$fingerprint = AIVD_Content::fingerprint( $post );
		$modified    = AIVD_Audit::modified( $post );
		$old         = self::row( $post->ID );

		if ( ! $force && $old && $old['rules'] && $fingerprint === $old['fingerprint'] && AIVD_Audit::VERSION === $old['rules_version'] ) {
			$rules             = $old['rules'];
			$rules['revision'] = AIVD_Audit::age( $modified );
			$checked           = $old['checked'];
		} else {
			$rules   = AIVD_Audit::run( $post );
			$checked = time();
		}
		return self::store( $post, $rules, $fingerprint, $modified, $checked );
	}

	/**
	 * Saves the result of a post.
	 *
	 * @param WP_Post $post        Post.
	 * @param array   $rules       Results.
	 * @param string  $fingerprint Fingerprint of the content.
	 * @param int     $modified    Last change.
	 * @param int     $checked     When the content was read.
	 * @return array
	 */
	private static function store( WP_Post $post, array $rules, $fingerprint, $modified, $checked ) {
		global $wpdb;
		$score = AIVD_Audit::score( $rules );
		$row   = array(
			'post_id'       => $post->ID,
			'post_type'     => $post->post_type,
			'post_author'   => (int) $post->post_author,
			'state'         => self::CURRENT,
			'sort_key'      => self::sort_key( $score, $modified, $post->ID ),
			'flags'         => $score['flags'],
			'aged'          => 'fail' === $rules['revision']['s'] ? 1 : 0,
			'modified'      => $modified,
			'checked'       => $checked,
			'rules_version' => AIVD_Audit::VERSION,
			'fingerprint'   => $fingerprint,
			// What a decision refers to: this content with these findings.
			'signature'     => md5( $fingerprint . '|' . AIVD_Audit::VERSION . '|' . $score['flags'] ),
			'evidence'      => (string) wp_json_encode( $rules ),
		);
		$wpdb->replace( AIVD_Install::radar_table(), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
		return self::hydrate( $row );
	}

	/**
	 * Order of the radar as text: more points, then more optional formats,
	 * then the oldest change, then the lowest ID.
	 *
	 * @param array $score    AIVD_Audit::score().
	 * @param int   $modified Timestamp.
	 * @param int   $post_id  Post.
	 * @return string
	 */
	private static function sort_key( array $score, $modified, $post_id ) {
		return sprintf( '%02d-%d-%010d-%020d', 99 - $score['points'], 9 - $score['formats'], $modified, $post_id );
	}

	/**
	 * Stored result of a post.
	 *
	 * @param int $post_id Post.
	 * @return array|null
	 */
	public static function row( $post_id ) {
		$rows = self::rows( array( $post_id ) );
		return isset( $rows[ $post_id ] ) ? $rows[ $post_id ] : null;
	}

	/**
	 * Stored results of several posts, in one query.
	 *
	 * @param int[] $post_ids Posts.
	 * @return array By post ID.
	 */
	public static function rows( array $post_ids ) {
		global $wpdb;
		$post_ids = array_filter( array_map( 'absint', $post_ids ) );
		if ( ! $post_ids || ! AIVD_Install::is_ready() ) {
			return array();
		}
		$table = AIVD_Install::radar_table();
		$in    = implode( ',', $post_ids );
		$rows  = array();
		foreach ( (array) $wpdb->get_results( "SELECT * FROM {$table} WHERE post_id IN ({$in})", ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own table; the IDs are integers.
			$rows[ (int) $row['post_id'] ] = self::hydrate( $row );
		}
		return $rows;
	}

	/**
	 * Typed row.
	 *
	 * @param array $row Raw row.
	 * @return array
	 */
	private static function hydrate( array $row ) {
		foreach ( array( 'post_id', 'post_author', 'state', 'flags', 'aged', 'modified', 'checked', 'rules_version' ) as $key ) {
			$row[ $key ] = (int) $row[ $key ];
		}
		$rules        = json_decode( (string) $row['evidence'], true );
		$row['rules'] = is_array( $rules ) && isset( $rules['revision']['s'] ) ? $rules : array();
		return $row;
	}

	/**
	 * Marks a saved post as pending, or forgets it if it is no longer public.
	 * Only writes one row, so saving never waits for an analysis.
	 *
	 * @param int     $post_id Post.
	 * @param WP_Post $post    Post.
	 */
	public static function on_save( $post_id, $post ) {
		global $wpdb;
		if ( ! $post instanceof WP_Post || 'revision' === $post->post_type || ! AIVD_Install::is_ready() ) {
			return;
		}
		if ( ! AIVD_Audit::is_eligible( $post ) ) {
			self::forget( $post_id );
			return;
		}

		$table   = AIVD_Install::radar_table();
		$updated = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
			$table,
			array(
				'state'       => self::PENDING,
				'post_type'   => $post->post_type,
				'post_author' => (int) $post->post_author,
			),
			array( 'post_id' => $post_id )
		);
		if ( $updated || self::row( $post_id ) ) {
			return;
		}
		if ( 'idle' !== self::scan()['status'] ) {
			$wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
				$table,
				array(
					'post_id'     => $post_id,
					'post_type'   => $post->post_type,
					'post_author' => (int) $post->post_author,
					'state'       => self::PENDING,
					'sort_key'    => self::NOTHING,
					'evidence'    => '',
				)
			);
		}
	}

	/**
	 * Covers changes of status that do not save the post, such as a scheduled
	 * post going live.
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Old status.
	 * @param WP_Post $post       Post.
	 */
	public static function on_transition( $new_status, $old_status, $post ) {
		if ( $new_status !== $old_status && $post instanceof WP_Post ) {
			self::on_save( $post->ID, $post );
		}
	}

	/**
	 * Deletes everything stored about a post.
	 *
	 * @param int $post_id Post.
	 */
	public static function forget( $post_id ) {
		global $wpdb;
		if ( ! AIVD_Install::is_ready() ) {
			return;
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Own tables.
		$wpdb->delete( AIVD_Install::radar_table(), array( 'post_id' => (int) $post_id ) );
		$wpdb->delete( AIVD_Install::decisions_table(), array( 'post_id' => (int) $post_id ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Analyses again a few edited posts. Called from the work screen.
	 *
	 * @param int   $limit   Most posts to analyse.
	 * @param float $seconds Most time to spend.
	 */
	public static function process_pending( $limit = 10, $seconds = 1.0 ) {
		global $wpdb;
		$table    = AIVD_Install::radar_table();
		$deadline = microtime( true ) + $seconds;
		$ids      = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$table} WHERE state = %d ORDER BY post_id LIMIT %d", self::PENDING, $limit ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own table.
		foreach ( $ids as $id ) {
			self::try_post( (int) $id );
			if ( microtime( true ) >= $deadline ) {
				break;
			}
		}
	}

	/**
	 * Analyses a post without letting an error stop the rest.
	 *
	 * @param int $post_id Post.
	 * @return bool Whether it could be analysed.
	 */
	private static function try_post( $post_id ) {
		global $wpdb;
		$post = get_post( $post_id );
		if ( ! AIVD_Audit::is_eligible( $post ) ) {
			self::forget( $post_id );
			return true;
		}
		try {
			self::analyse( $post );
			return true;
		} catch ( Throwable $e ) {
			$wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
				AIVD_Install::radar_table(),
				array(
					'post_id'     => $post_id,
					'post_type'   => $post->post_type,
					'post_author' => (int) $post->post_author,
					'state'       => self::FAILED,
					'sort_key'    => self::NOTHING,
					'evidence'    => '',
				)
			);
			return false;
		}
	}

	/**
	 * Applies the age rule to the posts that crossed the limit since they were
	 * analysed. Their content does not need to be read again.
	 *
	 * @param int $limit Most posts to update.
	 */
	private static function refresh_aged( $limit = 25 ) {
		global $wpdb;
		$table  = AIVD_Install::radar_table();
		$before = time() - ( AIVD_Audit::MAX_AGE_DAYS + 1 ) * DAY_IN_SECONDS;
		$ids    = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$table} WHERE aged = 0 AND modified > 0 AND modified <= %d AND state = %d ORDER BY modified LIMIT %d", $before, self::CURRENT, $limit ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own table.
		foreach ( $ids as $id ) {
			self::try_post( (int) $id );
		}
	}

	/*
	 * Reading the radar.
	 */

	/**
	 * Results the current user may see, in the order of the radar.
	 *
	 * @param array $args {
	 *     Optional.
	 *
	 *     @type string $type  Post type.
	 *     @type string $rule  Rule that must have a finding.
	 *     @type string $state 'open', 'snoozed', 'reviewed', 'pending' or 'clean'.
	 *     @type string $after Sort key to continue from.
	 *     @type int    $limit Most rows.
	 * }
	 * @return array { @type array $rows Rows. @type string $next Sort key for the next page, '' if none. }
	 */
	public static function query( array $args = array() ) {
		global $wpdb;
		$args = array_merge(
			array(
				'type'  => '',
				'rule'  => '',
				'state' => 'open',
				'after' => '',
				'limit' => 20,
			),
			$args
		);
		$page = array(
			'rows' => array(),
			'next' => '',
		);

		$where = self::type_clause( $args['type'] );
		if ( '' === $where || ! AIVD_Install::is_ready() ) {
			return $page;
		}

		$decided = $wpdb->prepare( "d.signature = r.signature AND ( d.decision = 'reviewed' OR ( d.decision = 'snoozed' AND d.until > %d ) )", time() );
		$nothing = $wpdb->prepare( 'r.sort_key < %s', self::NOTHING );
		switch ( $args['state'] ) {
			case 'pending':
				$where .= ' AND r.state > 0';
				break;
			case 'clean':
				$where .= " AND r.state = 0 AND NOT ( {$nothing} )";
				break;
			case 'snoozed':
			case 'reviewed':
				$where .= $wpdb->prepare( ' AND r.state = 0 AND d.decision = %s AND ', $args['state'] ) . $decided;
				break;
			default:
				$where .= " AND r.state = 0 AND {$nothing} AND ( d.post_id IS NULL OR NOT ( {$decided} ) )";
		}
		if ( isset( AIVD_Audit::FLAGS[ $args['rule'] ] ) ) {
			$where .= $wpdb->prepare( ' AND ( r.flags & %d ) > 0', AIVD_Audit::FLAGS[ $args['rule'] ] );
		}

		$radar     = AIVD_Install::radar_table();
		$decisions = AIVD_Install::decisions_table();
		$after     = (string) $args['after'];
		$limit     = max( 1, (int) $args['limit'] );
		$chunk     = $limit + 10;

		// Usually one round: more are only needed when some results can no longer be shown.
		for ( $round = 0; $round < 10; $round++ ) {
			// The ID breaks the tie between rows not analysed yet, which share the same sort key.
			$parts = explode( '|', $after );
			$from  = '' === $after ? '' : $wpdb->prepare( ' AND ( r.sort_key > %s OR ( r.sort_key = %s AND r.post_id > %d ) )', $parts[0], $parts[0], isset( $parts[1] ) ? $parts[1] : 0 );
			// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables; every value above goes through prepare().
			$found = (array) $wpdb->get_results(
				$wpdb->prepare( "SELECT r.*, d.decision, d.until FROM {$radar} r LEFT JOIN {$decisions} d ON d.post_id = r.post_id AND d.user_id = %d WHERE ", get_current_user_id() )
				. $where . $from . $wpdb->prepare( ' ORDER BY r.sort_key, r.post_id LIMIT %d', $chunk ),
				ARRAY_A
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter
			_prime_post_caches( wp_list_pluck( $found, 'post_id' ), false, false );

			foreach ( $found as $raw ) {
				$row  = self::hydrate( $raw );
				$post = get_post( $row['post_id'] );
				if ( count( $page['rows'] ) === $limit ) {
					$page['next'] = $after;
					return $page;
				}
				$after = $row['sort_key'] . '|' . $row['post_id'];
				if ( ! AIVD_Audit::is_eligible( $post ) ) {
					// Changed without WordPress hooks, e.g. straight in the database.
					self::forget( $row['post_id'] );
					continue;
				}
				if ( self::can_edit( $row['post_id'] ) ) {
					$page['rows'][] = $row;
				}
			}
			if ( count( $found ) < $chunk ) {
				break;
			}
		}
		return $page;
	}

	/**
	 * Condition on type and author, from what the current user can edit.
	 *
	 * @param string $only One type, or '' for all.
	 * @return string '' when there is nothing the user could see.
	 */
	private static function type_clause( $only ) {
		global $wpdb;
		$parts = array();
		foreach ( self::post_types() as $type ) {
			if ( '' !== $only && $only !== $type ) {
				continue;
			}
			$object  = get_post_type_object( $type );
			$parts[] = current_user_can( $object->cap->edit_others_posts )
				? $wpdb->prepare( 'r.post_type = %s', $type )
				: $wpdb->prepare( '( r.post_type = %s AND r.post_author = %d )', $type, get_current_user_id() );
		}
		return $parts ? '( ' . implode( ' OR ', $parts ) . ' )' : '';
	}

	/**
	 * What to review this week: up to three posts, each with its reason. A
	 * reason is not repeated if the next post has another one to offer.
	 *
	 * @param int $limit Most posts.
	 * @return array Rows with a 'reason' (rule).
	 */
	public static function priorities( $limit = 3 ) {
		if ( ! AIVD_Install::is_ready() ) {
			return array();
		}
		self::refresh_aged();
		$page = self::query( array( 'limit' => $limit ) );
		$used = array();
		foreach ( $page['rows'] as $i => $row ) {
			$findings = AIVD_Audit::findings( $row['rules'] );
			$fresh    = array_values( array_diff( $findings, $used ) );
			$reason   = $fresh ? $fresh[0] : $findings[0];
			$used[]   = $reason;

			$page['rows'][ $i ]['reason'] = $reason;
		}
		return $page['rows'];
	}

	/**
	 * Whether any post waits to be analysed again.
	 *
	 * @return bool
	 */
	public static function has_pending() {
		global $wpdb;
		if ( ! AIVD_Install::is_ready() ) {
			return false;
		}
		$table = AIVD_Install::radar_table();
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$table} WHERE state = %d LIMIT 1", self::PENDING ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own table.
	}

	/**
	 * Notes a decision of the current user about a post as it is now.
	 *
	 * @param int    $post_id  Post.
	 * @param string $decision 'snoozed', 'reviewed' or 'open'.
	 * @return bool
	 */
	public static function decide( $post_id, $decision ) {
		global $wpdb;
		$row = self::row( $post_id );
		if ( ! $row || self::CURRENT !== $row['state'] ) {
			return false;
		}
		$table = AIVD_Install::decisions_table();
		$key   = array(
			'user_id' => get_current_user_id(),
			'post_id' => (int) $post_id,
		);
		if ( 'open' === $decision ) {
			return false !== $wpdb->delete( $table, $key ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
		}
		if ( ! in_array( $decision, array( 'snoozed', 'reviewed' ), true ) ) {
			return false;
		}
		return false !== $wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
			$table,
			$key + array(
				'decision'  => $decision,
				'until'     => 'snoozed' === $decision ? time() + self::SNOOZE_DAYS * DAY_IN_SECONDS : 0,
				'signature' => $row['signature'],
			)
		);
	}

	/*
	 * Analysis of the whole library.
	 */

	/**
	 * Progress of the analysis.
	 *
	 * @return array {
	 *     @type string $status   'idle', 'running', 'done' or 'cancelled'.
	 *     @type string $run      Identifier of the run.
	 *     @type int    $cursor   Last post ID handled.
	 *     @type int    $done     Posts analysed.
	 *     @type int    $total    Posts there were to analyse when it started.
	 *     @type int[]  $errors   Posts that could not be analysed (50 at most).
	 *     @type int    $tries    Batches started and never finished in a row.
	 *     @type int    $started  Timestamp.
	 *     @type int    $finished Timestamp.
	 * }
	 */
	public static function scan() {
		$stored = get_option( self::SCAN_OPTION, array() );
		return array_merge(
			array(
				'status'   => 'idle',
				'run'      => '',
				'cursor'   => 0,
				'done'     => 0,
				'total'    => 0,
				'errors'   => array(),
				'tries'    => 0,
				'started'  => 0,
				'finished' => 0,
			),
			is_array( $stored ) ? $stored : array()
		);
	}

	/**
	 * Same, ignoring what this request had already read.
	 *
	 * @return array
	 */
	private static function fresh_scan() {
		wp_cache_delete( self::SCAN_OPTION, 'options' );
		return self::scan();
	}

	/**
	 * Starts an analysis from the beginning.
	 */
	public static function start() {
		global $wpdb;
		if ( ! AIVD_Install::ensure() ) {
			return;
		}
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} p WHERE " . self::public_clause() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Once per analysis; see public_clause().
		update_option(
			self::SCAN_OPTION,
			array(
				'status'  => 'running',
				'run'     => wp_generate_uuid4(),
				'total'   => $total,
				'started' => time(),
			),
			false
		);
	}

	/**
	 * Stops the analysis. What was already analysed stays.
	 */
	public static function cancel() {
		$scan = self::fresh_scan();
		if ( 'running' === $scan['status'] ) {
			$scan['status'] = 'cancelled';
			update_option( self::SCAN_OPTION, $scan, false );
		}
	}

	/**
	 * Resumes a cancelled analysis where it stopped.
	 */
	public static function resume() {
		$scan = self::fresh_scan();
		if ( 'cancelled' === $scan['status'] ) {
			$scan['status'] = 'running';
			update_option( self::SCAN_OPTION, $scan, false );
		}
	}

	/**
	 * Analyses the next batch: up to 25 posts, in order of ID, within a few seconds.
	 *
	 * @return bool False when another request is already doing it.
	 */
	public static function step() {
		if ( ! AIVD_Install::ensure() || ! AIVD_Lock::acquire( self::LOCK, self::LOCK_TTL ) ) {
			return false;
		}
		try {
			$scan = self::fresh_scan();
			if ( 'running' === $scan['status'] ) {
				self::run_batch( $scan );
			}
		} finally {
			AIVD_Lock::release( self::LOCK );
		}
		return true;
	}

	/**
	 * Body of step(), with the lock taken.
	 *
	 * @param array $scan Progress.
	 */
	private static function run_batch( array $scan ) {
		global $wpdb;
		/**
		 * Filters the seconds one batch of the analysis may take, from 1 to 20.
		 *
		 * @param int $seconds Seconds.
		 */
		$seconds  = min( 20, max( 1, (int) apply_filters( 'aivd_batch_seconds', 5 ) ) );
		$deadline = microtime( true ) + $seconds;

		// If the last batch died halfway (memory, time), go one by one; if that dies too, skip the post.
		$size = $scan['tries'] > 0 ? 1 : self::BATCH;
		$skip = $scan['tries'] > 1;
		$run  = $scan['run'];

		++$scan['tries'];
		update_option( self::SCAN_OPTION, $scan, false );

		$ids = array_map( 'intval', $wpdb->get_col( "SELECT p.ID FROM {$wpdb->posts} p WHERE " . self::public_clause() . $wpdb->prepare( ' AND p.ID > %d ORDER BY p.ID ASC LIMIT %d', $scan['cursor'], $size ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter -- By cursor, never OFFSET; see public_clause().

		$from    = $scan['cursor'];
		$handled = array();
		if ( ! $skip ) {
			_prime_post_caches( $ids, false, false );
		}
		foreach ( $ids as $id ) {
			if ( $skip || ! self::try_post( $id ) ) {
				$scan['errors'] = array_slice( array_merge( $scan['errors'], array( $id ) ), 0, 50 );
			}
			++$scan['done'];
			$scan['cursor'] = $id;
			$handled[]      = $id;
			if ( microtime( true ) >= $deadline ) {
				break;
			}
		}

		$finished = count( $ids ) < $size && count( $handled ) === count( $ids );
		self::sweep( $from, $finished ? PHP_INT_MAX : $scan['cursor'], $handled );

		$scan['tries'] = 0;
		if ( $finished ) {
			$scan['status']   = 'done';
			$scan['finished'] = time();
		}

		// Somebody may have cancelled or started again in the meantime.
		$now = self::fresh_scan();
		if ( $now['run'] !== $run ) {
			return;
		}
		if ( 'cancelled' === $now['status'] && ! $finished ) {
			$scan['status'] = 'cancelled';
		}
		update_option( self::SCAN_OPTION, $scan, false );
	}

	/**
	 * Removes the results of posts in a range of IDs that are not public any more.
	 *
	 * @param int   $from Exclusive start.
	 * @param int   $to   Inclusive end.
	 * @param int[] $keep Posts just analysed.
	 */
	private static function sweep( $from, $to, array $keep ) {
		global $wpdb;
		$table = AIVD_Install::radar_table();
		$stale = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$table} WHERE post_id > %d AND post_id <= %d", $from, $to ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own table.
		foreach ( array_diff( array_map( 'intval', $stale ), $keep ) as $id ) {
			if ( ! AIVD_Audit::is_eligible( get_post( $id ) ) ) {
				self::forget( $id );
			}
		}
	}

	/**
	 * Condition for posts that can be analysed. Prepared.
	 *
	 * @return string
	 */
	private static function public_clause() {
		global $wpdb;
		$types = self::post_types();
		if ( ! $types ) {
			return '1 = 0';
		}
		$marks = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
		return $wpdb->prepare( "p.post_type IN ( {$marks} ) AND p.post_status = 'publish' AND p.post_password = ''", $types ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- One placeholder per type.
	}
}
