<?php
/**
 * Links to TrailSEO, Mencoro and Vuela AI in the plugin's own panel.
 *
 * @package AIVisibilityDashboard
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plain links to each home page: nothing is loaded from them, and the address
 * carries neither a referral code nor anything about this site.
 *
 * An integration turned on by an administrator replaces the link with the same
 * identifier, and then its disclosure is shown before the link.
 */
class AIVD_Links {

	/**
	 * Links to show, in order.
	 *
	 * @return array[] By identifier: name, text, url, button and disclosure.
	 */
	private static function all() {
		$links = array(
			'trailseo' => array(
				'name'       => 'TrailSEO',
				'text'       => __( 'The team behind this plugin. If you would rather have help, they work on the visibility of WordPress sites in Google and in AI answers.', 'trailseo-ai-visibility' ),
				'url'        => 'https://trailseo.com/',
				'button'     => __( 'Request a proposal', 'trailseo-ai-visibility' ),
				'disclosure' => '',
			),
			'mencoro'  => array(
				'name'       => 'Mencoro',
				'text'       => __( 'Follows how ChatGPT, Claude, Perplexity and Google AI mention your brand. Connect it and its figures appear on your Dashboard.', 'trailseo-ai-visibility' ),
				'url'        => 'https://mencoro.com/',
				'button'     => __( 'Visit Mencoro', 'trailseo-ai-visibility' ),
				'disclosure' => '',
			),
			'vuela'    => array(
				'name'       => 'Vuela AI',
				'text'       => __( 'Creates videos, images and voice-overs with AI. Prepare a script in Repurpose, copy it and paste it there.', 'trailseo-ai-visibility' ),
				'url'        => 'https://vuela.ai/',
				'button'     => __( 'Visit Vuela AI', 'trailseo-ai-visibility' ),
				'disclosure' => '',
			),
		);

		foreach ( AIVD_Integrations::available() as $id => $item ) {
			if ( isset( $links[ $id ] ) && AIVD_Integrations::is_enabled( $id ) ) {
				$links[ $id ]['url']        = $item['url'];
				$links[ $id ]['button']     = $item['button'];
				$links[ $id ]['disclosure'] = $item['disclosure'];
			}
		}
		return $links;
	}

	/**
	 * Shows the block.
	 */
	public static function render() {
		echo '<section class="aivd-links" aria-labelledby="aivd-links-title"><h2 id="aivd-links-title">' . esc_html__( 'If you want to go further', 'trailseo-ai-visibility' ) . '</h2>';
		echo '<ul class="aivd-links__list">';
		foreach ( self::all() as $id => $link ) {
			echo '<li class="aivd-links__item"><h3>' . esc_html( $link['name'] ) . '</h3><p>' . esc_html( $link['text'] ) . '</p>';
			if ( '' !== $link['disclosure'] ) {
				echo '<p class="aivd-note">' . esc_html( $link['disclosure'] ) . '</p>';
			}
			echo '<p class="aivd-actions">';
			if ( 'mencoro' === $id && current_user_can( 'manage_options' ) && ! AIVD_Settings::is_configured() ) {
				echo '<a class="button" href="' . esc_url( AIVD_Settings::page_url( 'mencoro' ) ) . '">' . esc_html__( 'Connect Mencoro', 'trailseo-ai-visibility' ) . '</a>';
			}
			$rel = '' !== $link['disclosure'] ? 'sponsored nofollow noopener noreferrer' : 'noopener noreferrer';
			echo '<a class="button" href="' . esc_url( $link['url'], array( 'https' ) ) . '" target="_blank" rel="' . esc_attr( $rel ) . '" referrerpolicy="no-referrer">' . esc_html( $link['button'] ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'trailseo-ai-visibility' ) . '</span></a></p></li>';
		}
		echo '</ul></section>';
	}
}
