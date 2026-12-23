<?php
/**
 * Plugin Name:       TrailSEO AI Visibility
 * Plugin URI:        https://github.com/antoniodiazpi/ai-visibility-dashboard
 * Description:       See which three posts to review this week, why, and what to do with them, without an account. Connect Mencoro to also follow how ChatGPT, Claude, Perplexity and Google AI talk about your brand.
 * Version:           2.1.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            TrailSEO
 * Author URI:        https://trailseo.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       trailseo-ai-visibility
 * Domain Path:       /languages
 *
 * @package AIVisibilityDashboard
 */

defined( 'ABSPATH' ) || exit;

define( 'AIVD_VERSION', '2.1.0' );
define( 'AIVD_FILE', __FILE__ );
define( 'AIVD_DIR', plugin_dir_path( __FILE__ ) );
define( 'AIVD_URL', plugin_dir_url( __FILE__ ) );

require_once AIVD_DIR . 'includes/class-aivd-settings.php';
require_once AIVD_DIR . 'includes/class-aivd-api.php';
require_once AIVD_DIR . 'includes/class-aivd-lock.php';
require_once AIVD_DIR . 'includes/class-aivd-data.php';
require_once AIVD_DIR . 'includes/class-aivd-widget.php';
require_once AIVD_DIR . 'includes/class-aivd-admin.php';
require_once AIVD_DIR . 'includes/class-aivd-install.php';
require_once AIVD_DIR . 'includes/class-aivd-content.php';
require_once AIVD_DIR . 'includes/class-aivd-audit.php';
require_once AIVD_DIR . 'includes/class-aivd-radar.php';
require_once AIVD_DIR . 'includes/class-aivd-repurpose.php';
require_once AIVD_DIR . 'includes/class-aivd-integrations.php';
require_once AIVD_DIR . 'includes/class-aivd-links.php';
require_once AIVD_DIR . 'includes/class-aivd-help.php';
require_once AIVD_DIR . 'includes/class-aivd-workspace.php';
require_once AIVD_DIR . 'includes/class-aivd-editor.php';
require_once AIVD_DIR . 'includes/class-aivd-gsc-file.php';
require_once AIVD_DIR . 'includes/class-aivd-gsc.php';
require_once AIVD_DIR . 'includes/class-aivd-gsc-screen.php';

// WordPress loads the translations itself, just in time: first the language packs
// of translate.wordpress.org and, if there is none, the ones in this folder. Since
// WordPress 6.8 the "Domain Path" header is enough; earlier versions need this.
if ( isset( $GLOBALS['wp_textdomain_registry'] ) && $GLOBALS['wp_textdomain_registry'] instanceof WP_Textdomain_Registry ) {
	$GLOBALS['wp_textdomain_registry']->set_custom_path( 'trailseo-ai-visibility', AIVD_DIR . 'languages' );
}

AIVD_Data::init();
AIVD_Admin::init();
AIVD_Widget::init();
AIVD_Install::init();
AIVD_Radar::init();
AIVD_Workspace::init();
AIVD_Editor::init();
AIVD_Gsc_Screen::init();

/**
 * Adds a "Settings" link next to the plugin on the Plugins screen.
 *
 * @param string[] $links Existing action links.
 * @return string[]
 */
function aivd_plugin_action_links( $links ) {
	$settings = sprintf(
		'<a href="%s">%s</a>',
		esc_url( AIVD_Settings::page_url() ),
		esc_html__( 'Settings', 'trailseo-ai-visibility' )
	);
	array_unshift( $links, $settings );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( AIVD_FILE ), 'aivd_plugin_action_links' );

/**
 * Creates the settings option without autoload on activation.
 *
 * The option holds the API key, so it should not be loaded on every request.
 */
function aivd_activate() {
	if ( false === get_option( AIVD_Settings::OPTION ) ) {
		add_option( AIVD_Settings::OPTION, AIVD_Settings::defaults(), '', false );
	}
}
register_activation_hook( AIVD_FILE, 'aivd_activate' );

/**
 * Removes the scheduled background updates on deactivation. The settings and
 * the last data stay until the plugin is deleted.
 */
function aivd_deactivate() {
	wp_unschedule_hook( AIVD_Data::CRON_HOOK );
}
register_deactivation_hook( AIVD_FILE, 'aivd_deactivate' );
