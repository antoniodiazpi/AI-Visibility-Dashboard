<?php
/**
 * Local tables, created per site when they are first needed.
 *
 * @package AIVisibilityDashboard
 */

defined( 'ABSPATH' ) || exit;

/**
 * Local storage of the radar, apart from the data that comes from Mencoro.
 *
 * Nothing runs on activation: updating the files over an earlier version is
 * enough, and each site of a network gets its tables the first time somebody
 * opens one of the plugin's screens there.
 */
class AIVD_Install {

	/**
	 * Bump when a table changes.
	 */
	const DB_VERSION = 1;

	const VERSION_OPTION = 'aivd_db_version';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'wpmu_drop_tables', array( __CLASS__, 'drop_with_site' ), 10, 2 );
	}

	/**
	 * Table with one row per analysed post.
	 *
	 * @return string
	 */
	public static function radar_table() {
		global $wpdb;
		return $wpdb->prefix . 'aivd_radar';
	}

	/**
	 * Table with what each user decided about each post.
	 *
	 * @return string
	 */
	public static function decisions_table() {
		global $wpdb;
		return $wpdb->prefix . 'aivd_decisions';
	}

	/**
	 * Whether the tables of this site are in place.
	 *
	 * @return bool
	 */
	public static function is_ready() {
		return self::DB_VERSION === (int) get_option( self::VERSION_OPTION, 0 );
	}

	/**
	 * Creates or updates the tables if needed. Safe to call any number of times.
	 *
	 * @return bool Whether they are in place.
	 */
	public static function ensure() {
		global $wpdb;

		if ( self::is_ready() ) {
			return true;
		}

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset   = $wpdb->get_charset_collate();
		$radar     = self::radar_table();
		$decisions = self::decisions_table();

		// "sort_key" holds the whole order of the radar, so the first results come from its index.
		dbDelta(
			"CREATE TABLE {$radar} (
  post_id bigint(20) unsigned NOT NULL,
  post_type varchar(20) NOT NULL DEFAULT '',
  post_author bigint(20) unsigned NOT NULL DEFAULT 0,
  state tinyint(3) unsigned NOT NULL DEFAULT 0,
  sort_key varchar(40) NOT NULL DEFAULT '',
  flags smallint(5) unsigned NOT NULL DEFAULT 0,
  aged tinyint(3) unsigned NOT NULL DEFAULT 0,
  modified bigint(20) unsigned NOT NULL DEFAULT 0,
  checked bigint(20) unsigned NOT NULL DEFAULT 0,
  rules_version smallint(5) unsigned NOT NULL DEFAULT 0,
  fingerprint char(32) NOT NULL DEFAULT '',
  signature char(32) NOT NULL DEFAULT '',
  evidence longtext NOT NULL,
  PRIMARY KEY  (post_id),
  KEY sort_key (sort_key),
  KEY state (state,post_id),
  KEY aged (aged,modified)
) {$charset};"
		);
		dbDelta(
			"CREATE TABLE {$decisions} (
  user_id bigint(20) unsigned NOT NULL,
  post_id bigint(20) unsigned NOT NULL,
  decision varchar(10) NOT NULL DEFAULT '',
  until bigint(20) unsigned NOT NULL DEFAULT 0,
  signature char(32) NOT NULL DEFAULT '',
  PRIMARY KEY  (user_id,post_id),
  KEY post_id (post_id)
) {$charset};"
		);

		foreach ( array( $radar, $decisions ) as $table ) {
			if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Checks the table just created.
				return false;
			}
		}
		update_option( self::VERSION_OPTION, self::DB_VERSION, false );
		return true;
	}

	/**
	 * Lets WordPress drop the tables when a site of the network is deleted.
	 *
	 * @param string[] $tables  Tables to drop.
	 * @param int      $site_id Site.
	 * @return string[]
	 */
	public static function drop_with_site( $tables, $site_id ) {
		global $wpdb;
		$prefix   = $wpdb->get_blog_prefix( $site_id );
		$tables[] = $prefix . 'aivd_radar';
		$tables[] = $prefix . 'aivd_decisions';
		return $tables;
	}
}
