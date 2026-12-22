<?php
/**
 * Base test case for the local mode: posts from fixtures, no network at all.
 *
 * @package AIVisibilityDashboard
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, WordPress.Security.NonceVerification -- Test code.

/**
 * Helpers for the audit, the radar and the scripts.
 */
abstract class AIVD_Local_Test_Case extends AIVD_Test_Case {

	/**
	 * Tables are created once, outside the per-test transaction.
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();
		remove_all_filters( 'query' );
		AIVD_Install::ensure();
	}

	public function set_up() {
		parent::set_up();
		AIVD_Install::ensure();
		$this->act_as( 'administrator' );
		// On a network, administrators cannot save iframes and similar; the fixtures need them.
		kses_remove_filters();
	}

	public function tear_down() {
		$_POST    = array();
		$_GET     = array();
		$_REQUEST = array();
		parent::tear_down();
	}

	/**
	 * Switches to a new user.
	 *
	 * @param string $role Role.
	 * @return int
	 */
	protected function act_as( $role ) {
		$id = self::factory()->user->create( array( 'role' => $role ) );
		wp_set_current_user( $id );
		return $id;
	}

	/**
	 * Content of a fixture.
	 *
	 * @param string $name File name without extension.
	 * @return string
	 */
	protected static function fixture( $name ) {
		return (string) file_get_contents( __DIR__ . '/fixtures/' . $name . '.html' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
	}

	/**
	 * Creates a post, optionally last modified some days ago.
	 *
	 * @param string $content  Content.
	 * @param array  $args     More fields.
	 * @param int    $days_ago Days since the last change.
	 * @return WP_Post
	 */
	protected function make_post( $content, array $args = array(), $days_ago = 0 ) {
		global $wpdb;
		$id = self::factory()->post->create( array_merge( array( 'post_content' => wp_slash( $content ) ), $args ) );
		if ( $days_ago ) {
			$date = gmdate( 'Y-m-d H:i:s', time() - $days_ago * DAY_IN_SECONDS );
			$wpdb->update(
				$wpdb->posts,
				array(
					'post_modified'     => $date,
					'post_modified_gmt' => $date,
				),
				array( 'ID' => $id )
			);
			clean_post_cache( $id );
		}
		return get_post( $id );
	}

	/**
	 * State of every rule for a content.
	 *
	 * @param string $content Content.
	 * @return array Rule => state.
	 */
	protected function states( $content ) {
		return wp_list_pluck( AIVD_Audit::run( $this->make_post( $content ) ), 's' );
	}

	/**
	 * Runs a whole analysis.
	 *
	 * @return int Batches needed.
	 */
	protected function scan_all() {
		AIVD_Radar::start();
		$batches = 0;
		while ( 'running' === AIVD_Radar::scan()['status'] && $batches < 100 ) {
			$this->assertTrue( AIVD_Radar::step() );
			++$batches;
		}
		return $batches;
	}

	/**
	 * IDs of the weekly priorities.
	 *
	 * @return int[]
	 */
	protected function priority_ids() {
		return wp_list_pluck( AIVD_Radar::priorities(), 'post_id' );
	}

	/**
	 * Words of filler text.
	 *
	 * @param int $count Words.
	 * @return string
	 */
	protected static function words( $count ) {
		return rtrim( str_repeat( 'palabra ', $count ) );
	}

	/**
	 * Output of a callback.
	 *
	 * @param callable $callback Callback.
	 * @param mixed    ...$args  Arguments.
	 * @return string
	 */
	protected static function output( $callback, ...$args ) {
		ob_start();
		call_user_func_array( $callback, $args );
		return (string) ob_get_clean();
	}

	/**
	 * Prepares a form submission.
	 *
	 * @param string $nonce  Nonce action, or '' for an invalid one.
	 * @param array  $fields Fields.
	 */
	protected function submit( $nonce, array $fields ) {
		$_POST                = array_merge( $fields, array( '_wpnonce' => '' === $nonce ? 'nope' : wp_create_nonce( $nonce ) ) );
		$_REQUEST['_wpnonce'] = $_POST['_wpnonce'];
	}

	/**
	 * Runs a handler that must end in a redirect.
	 *
	 * @param callable $handler Handler.
	 * @return string Where to.
	 */
	protected function redirect_of( $handler ) {
		$catch = static function ( $location ) {
			throw new RuntimeException( 'redirect:' . $location ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Never displayed.
		};
		add_filter( 'wp_redirect', $catch );
		try {
			call_user_func( $handler );
		} catch ( RuntimeException $e ) {
			return substr( $e->getMessage(), 9 );
		} finally {
			remove_filter( 'wp_redirect', $catch );
		}
		$this->fail( 'The handler did not redirect.' );
	}

	/**
	 * Asserts that a handler refuses the request.
	 *
	 * @param callable $handler Handler.
	 */
	protected function assert_refused( $handler ) {
		try {
			$this->redirect_of( $handler );
		} catch ( WPDieException $e ) {
			$this->addToAssertionCount( 1 );
			return;
		}
		$this->fail( 'The request was accepted.' );
	}
}
