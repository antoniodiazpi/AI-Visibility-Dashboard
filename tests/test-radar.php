<?php
/**
 * Radar: analysis in batches, order and decisions.
 *
 * @package AIVisibilityDashboard
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test code.

/**
 * AIVD_Radar and AIVD_Install.
 */
class Test_AIVD_Radar extends AIVD_Local_Test_Case {

	/**
	 * Rows in a table.
	 *
	 * @param string $table Table.
	 * @return int
	 */
	private function count_rows( $table ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
	}

	public function test_batches_pause_resume_without_duplicates() {
		self::factory()->post->create_many( 60 );
		AIVD_Radar::start();
		AIVD_Radar::step();
		$this->assertSame( 25, AIVD_Radar::scan()['done'] );
		$this->assertSame( 25, $this->count_rows( AIVD_Install::radar_table() ) );

		AIVD_Radar::cancel();
		AIVD_Radar::step();
		$this->assertSame( 'cancelled', AIVD_Radar::scan()['status'] );
		$this->assertSame( 25, AIVD_Radar::scan()['done'], 'Nothing advances while it is stopped.' );

		AIVD_Radar::resume();
		AIVD_Radar::step();
		AIVD_Radar::step();
		$scan = AIVD_Radar::scan();
		$this->assertSame( array( 'done', 60, 60 ), array( $scan['status'], $scan['done'], $scan['total'] ) );
		$this->assertSame( 60, $this->count_rows( AIVD_Install::radar_table() ) );
	}

	public function test_only_one_batch_at_a_time() {
		$this->make_post( 'x' );
		AIVD_Radar::start();
		AIVD_Lock::acquire( AIVD_Radar::LOCK, 60 );
		$this->assertFalse( AIVD_Radar::step() );
		$this->assertSame( 0, AIVD_Radar::scan()['done'] );
		AIVD_Lock::release( AIVD_Radar::LOCK );
		$this->assertTrue( AIVD_Radar::step() );
	}

	public function test_an_error_does_not_stop_the_rest() {
		$bad  = $this->make_post( 'malo' );
		$good = $this->make_post( self::fixture( 'guia-larga' ) );
		$fail = static function ( $url, $post ) use ( $bad ) {
			if ( $post->ID === $bad->ID ) {
				throw new RuntimeException( 'roto' );
			}
			return $url;
		};
		add_filter( 'post_link', $fail, 10, 2 );
		$this->scan_all();
		remove_filter( 'post_link', $fail );
		$this->assertSame( array( $bad->ID ), AIVD_Radar::scan()['errors'] );
		$this->assertSame( array( $good->ID ), $this->priority_ids() );
	}

	public function test_a_post_that_kills_the_request_is_skipped() {
		$first = $this->make_post( 'uno' );
		$this->make_post( 'dos' );
		AIVD_Radar::start();
		// As left by two requests that died halfway.
		update_option( AIVD_Radar::SCAN_OPTION, array( 'tries' => 2 ) + AIVD_Radar::scan(), false );
		AIVD_Radar::step();
		$scan = AIVD_Radar::scan();
		$this->assertSame( array( $first->ID ), $scan['errors'] );
		$this->assertSame( array( 0, 1 ), array( $scan['tries'], $scan['done'] ) );
	}

	public function test_order_points_formats_age_and_id() {
		$links = '<p>' . self::words( 30 ) . '</p><p>' . self::words( 400 ) . '</p>';
		$video = $links . '<h2>A</h2><h2>B</h2><h2>C</h2>';

		$plain_new = $this->make_post( $links, array(), 5 );
		$plain_old = $this->make_post( $links, array(), 50 );
		$with_idea = $this->make_post( $video, array(), 1 );
		$figures   = $this->make_post( '<p>' . self::words( 30 ) . ' 30 %</p>', array(), 1 );
		$fine      = $this->make_post( '<p>' . self::words( 30 ) . '</p>' );
		$this->scan_all();

		$page = AIVD_Radar::query();
		$this->assertSame( array( $figures->ID, $with_idea->ID, $plain_old->ID, $plain_new->ID ), wp_list_pluck( $page['rows'], 'post_id' ) );
		$this->assertCount( 3, $this->priority_ids() );
		$this->assertSame( array( $fine->ID ), wp_list_pluck( AIVD_Radar::query( array( 'state' => 'clean' ) )['rows'], 'post_id' ) );
	}

	public function test_lowest_id_wins_the_tie() {
		$content = '<p>30 %</p>';
		$ids     = array( $this->make_post( $content, array(), 10 )->ID, $this->make_post( $content, array(), 10 )->ID );
		global $wpdb;
		$wpdb->query( "UPDATE {$wpdb->posts} SET post_modified_gmt = '2026-01-01 00:00:00', post_modified = '2026-01-01 00:00:00'" );
		wp_cache_flush();
		$this->scan_all();
		$this->assertSame( $ids, $this->priority_ids() );
	}

	public function test_single_opportunity_shows_one() {
		$post = $this->make_post( self::fixture( 'guia-larga' ) );
		$this->make_post( self::fixture( 'articulo-corto' ) );
		$this->scan_all();
		$this->assertSame( array( $post->ID ), $this->priority_ids() );
	}

	public function test_reasons_differ_when_they_can() {
		for ( $i = 0; $i < 3; $i++ ) {
			$this->make_post( self::fixture( 'clasico' ), array(), 400 );
		}
		$this->scan_all();
		$reasons = wp_list_pluck( AIVD_Radar::priorities(), 'reason' );
		$this->assertCount( 3, array_unique( $reasons ) );
		$this->assertSame( 'estructura', $reasons[0] );
	}

	public function test_identical_analyses_reuse_the_fingerprint() {
		$this->make_post( self::fixture( 'clasico' ), array(), 20 );
		$this->make_post( self::fixture( 'guia-larga' ), array(), 10 );
		$this->scan_all();
		$order = $this->priority_ids();

		$reads = 0;
		$count = static function ( $url ) use ( &$reads ) {
			++$reads;
			return $url;
		};
		add_filter( 'post_link', $count );
		$this->scan_all();
		remove_filter( 'post_link', $count );
		$this->assertSame( 0, $reads, 'The content was not read again.' );
		$this->assertSame( $order, $this->priority_ids() );
	}

	public function test_decisions_last_until_a_relevant_edit() {
		$post = $this->make_post( self::fixture( 'guia-larga' ) );
		$this->scan_all();

		$this->assertTrue( AIVD_Radar::decide( $post->ID, 'snoozed' ) );
		$this->assertSame( array(), $this->priority_ids() );
		$this->scan_all();
		$this->assertSame( array(), $this->priority_ids(), 'Analysing again respects it.' );

		// Saving without changing the content is not a relevant edit.
		wp_update_post(
			array(
				'ID'         => $post->ID,
				'post_title' => 'Otro',
			)
		);
		AIVD_Radar::process_pending();
		$this->assertSame( array(), $this->priority_ids() );

		wp_update_post(
			array(
				'ID'           => $post->ID,
				'post_content' => wp_slash( self::fixture( 'guia-larga' ) . '<p>Nuevo.</p>' ),
			)
		);
		$this->assertTrue( AIVD_Radar::has_pending() );
		AIVD_Radar::process_pending();
		$this->assertSame( array( $post->ID ), $this->priority_ids() );
	}

	public function test_snooze_ends_after_seven_days_and_reviewed_does_not() {
		global $wpdb;
		$post = $this->make_post( self::fixture( 'guia-larga' ) );
		$this->scan_all();
		AIVD_Radar::decide( $post->ID, 'snoozed' );
		$until = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT until FROM %i', AIVD_Install::decisions_table() ) );
		$this->assertEqualsWithDelta( time() + 7 * DAY_IN_SECONDS, $until, 5 );
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET until = %d', AIVD_Install::decisions_table(), time() - 1 ) );
		$this->assertSame( array( $post->ID ), $this->priority_ids() );

		AIVD_Radar::decide( $post->ID, 'reviewed' );
		$this->assertSame( array(), $this->priority_ids() );
		$this->assertCount( 1, AIVD_Radar::query( array( 'state' => 'reviewed' ) )['rows'] );
		AIVD_Radar::decide( $post->ID, 'open' );
		$this->assertSame( array( $post->ID ), $this->priority_ids() );
	}

	public function test_decisions_are_per_user() {
		$post = $this->make_post( self::fixture( 'guia-larga' ) );
		$this->scan_all();
		AIVD_Radar::decide( $post->ID, 'reviewed' );
		$this->act_as( 'administrator' );
		$this->assertSame( array( $post->ID ), $this->priority_ids() );
	}

	public function test_age_is_applied_without_reading_the_content_again() {
		global $wpdb;
		$post = $this->make_post( self::fixture( 'articulo-corto' ), array(), 300 );
		$this->scan_all();
		$this->assertSame( array(), $this->priority_ids() );

		// Time passes: the same post is now older than a year.
		$old = time() - 400 * DAY_IN_SECONDS;
		$wpdb->update( $wpdb->posts, array( 'post_modified_gmt' => gmdate( 'Y-m-d H:i:s', $old ) ), array( 'ID' => $post->ID ) );
		$wpdb->update( AIVD_Install::radar_table(), array( 'modified' => $old ), array( 'post_id' => $post->ID ) );
		clean_post_cache( $post->ID );
		$rows = AIVD_Radar::priorities();
		$this->assertSame( array( $post->ID, 'revision' ), array( $rows[0]['post_id'], $rows[0]['reason'] ) );
	}

	/**
	 * Every way of leaving the public site removes the result at once.
	 *
	 * @dataProvider exits
	 * @param callable $leave Receives the post ID.
	 */
	public function test_content_that_stops_being_public_disappears( $leave ) {
		$post = $this->make_post( self::fixture( 'guia-larga' ) );
		$this->scan_all();
		AIVD_Radar::decide( $post->ID, 'snoozed' );
		$leave( $post->ID );
		$this->assertNull( AIVD_Radar::row( $post->ID ) );
		$this->assertSame( 0, $this->count_rows( AIVD_Install::decisions_table() ) );
	}

	public function exits() {
		$update = static function ( array $fields ) {
			return static function ( $id ) use ( $fields ) {
				wp_update_post( array( 'ID' => $id ) + $fields );
			};
		};
		return array(
			'private'  => array( $update( array( 'post_status' => 'private' ) ) ),
			'draft'    => array( $update( array( 'post_status' => 'draft' ) ) ),
			'password' => array( $update( array( 'post_password' => 'p' ) ) ),
			'trash'    => array( 'wp_trash_post' ),
			'delete'   => array(
				static function ( $id ) {
					wp_delete_post( $id, true );
				},
			),
		);
	}

	public function test_content_hidden_straight_in_the_database_is_not_shown() {
		global $wpdb;
		$post = $this->make_post( self::fixture( 'guia-larga' ) );
		$this->scan_all();
		$wpdb->update( $wpdb->posts, array( 'post_password' => 'p' ), array( 'ID' => $post->ID ) );
		clean_post_cache( $post->ID );
		$this->assertSame( array(), $this->priority_ids() );
	}

	public function test_a_scheduled_post_joins_when_it_goes_live() {
		$this->make_post( 'x' );
		$this->scan_all();
		$post = $this->make_post(
			self::fixture( 'guia-larga' ),
			array(
				'post_status' => 'future',
				'post_date'   => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ),
			)
		);
		$this->assertNull( AIVD_Radar::row( $post->ID ) );
		wp_publish_post( $post->ID );
		$this->assertSame( AIVD_Radar::PENDING, AIVD_Radar::row( $post->ID )['state'] );
	}

	public function test_authors_only_see_their_own_content() {
		add_filter(
			'aivd_widget_capability',
			static function () {
				return 'edit_posts';
			}
		);
		$this->make_post( self::fixture( 'guia-larga' ), array( 'post_title' => 'Ajena' ) );
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		$own    = $this->make_post( self::fixture( 'guia-larga' ), array( 'post_author' => $author ) );
		$this->scan_all();
		$this->assertCount( 2, $this->priority_ids() );

		wp_set_current_user( $author );
		$this->assertSame( array( $own->ID ), $this->priority_ids() );
		remove_all_filters( 'aivd_widget_capability' );
		$this->assertSame( array(), $this->priority_ids(), 'Without the capability there is nothing.' );
	}

	public function test_pages_of_results_do_not_overlap() {
		for ( $i = 0; $i < 12; $i++ ) {
			$this->make_post( '<p>30 %</p>' );
		}
		$this->scan_all();
		$seen  = array();
		$after = '';
		do {
			$page  = AIVD_Radar::query(
				array(
					'limit' => 5,
					'after' => $after,
				)
			);
			$seen  = array_merge( $seen, wp_list_pluck( $page['rows'], 'post_id' ) );
			$after = $page['next'];
		} while ( '' !== $after );
		$this->assertCount( 12, $seen );
		$this->assertCount( 12, array_unique( $seen ) );
	}

	public function test_filters() {
		$page = $this->make_post( '<p>30 %</p>', array( 'post_type' => 'page' ) );
		$post = $this->make_post( self::fixture( 'guia-larga' ) );
		$this->scan_all();
		$ids = static function ( array $args ) {
			return wp_list_pluck( AIVD_Radar::query( $args )['rows'], 'post_id' );
		};
		$this->assertSame( array( $page->ID ), $ids( array( 'type' => 'page' ) ) );
		$this->assertSame( array( $post->ID ), $ids( array( 'rule' => 'formato' ) ) );
		$this->assertSame( array( $page->ID ), $ids( array( 'rule' => 'fuentes' ) ) );
		$this->assertSame( array(), $ids( array( 'type' => 'attachment' ) ) );
	}

	public function test_installing_twice_changes_nothing() {
		$this->make_post( self::fixture( 'guia-larga' ) );
		$this->scan_all();
		$row = AIVD_Radar::priorities();
		delete_option( AIVD_Install::VERSION_OPTION );
		$this->assertTrue( AIVD_Install::ensure() );
		$this->assertTrue( AIVD_Install::ensure() );
		$this->assertEquals( $row, AIVD_Radar::priorities() );
	}

	public function test_no_scheduled_task_is_created() {
		$this->make_post( self::fixture( 'guia-larga' ) );
		$this->scan_all();
		foreach ( (array) _get_cron_array() as $events ) {
			foreach ( array_keys( (array) $events ) as $hook ) {
				$this->assertStringStartsNotWith( 'aivd_', $hook );
			}
		}
		$this->assertSame( 0, $this->count_requests() );
	}
}
