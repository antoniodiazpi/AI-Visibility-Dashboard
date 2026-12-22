<?php
/**
 * Plugin Name:       TrailSEO AI Visibility – Vuela AI link
 * Description:       Optional add-on for TrailSEO AI Visibility. Adds a link to Vuela AI after the video and carousel scripts. Off until an administrator turns it on. It is an affiliate link.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  trailseo-ai-visibility
 * Author:            TrailSEO
 * Author URI:        https://trailseo.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       trailseo-ai-visibility-vuela
 * Domain Path:       /languages
 *
 * Distributed apart from WordPress.org: its guidelines do not allow tracking
 * referrals through links in the admin area.
 *
 * @package AIVisibilityDashboard
 */

defined( 'ABSPATH' ) || exit;

/**
 * Loads the translation bundled with the add-on.
 */
function aivd_vuela_textdomain() {
	load_plugin_textdomain( 'trailseo-ai-visibility-vuela', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'init', 'aivd_vuela_textdomain' );

/**
 * Offers the integration. TrailSEO AI Visibility keeps it off by default, shows
 * the disclosure before the link and adds nothing to the address.
 *
 * @param array $integrations Integrations.
 * @return array
 */
function aivd_vuela_register( $integrations ) {
	$integrations['vuela'] = array(
		'label'       => 'Vuela AI',
		'description' => __( 'Show the “Open Vuela AI” link after the video and carousel scripts', 'trailseo-ai-visibility-vuela' ),
		'url'         => 'https://codigoia.com/a/vuelaai',
		'button'      => __( 'Open Vuela AI', 'trailseo-ai-visibility-vuela' ),
		'disclosure'  => __( 'Vuela AI is an external service. Copy the text here and paste it there: nothing is sent automatically. Using it may have a cost, and TrailSEO may receive a commission if you sign up through this link, which goes through codigoia.com.', 'trailseo-ai-visibility-vuela' ),
		'formats'     => array( 'vertical', 'explainer', 'carousel' ),
	);
	return $integrations;
}
add_filter( 'aivd_integrations', 'aivd_vuela_register' );
