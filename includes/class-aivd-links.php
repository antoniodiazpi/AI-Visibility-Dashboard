<?php
/**
 * Links to TrailSEO, Mencoro and Vuela AI in the plugin's own panel.
 *
 * @package AIVisibilityDashboard
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plain links: nothing is loaded from them, and the address carries neither a
 * referral code nor anything about this site.
 *
 * An integration turned on by an administrator replaces the link with the same
 * identifier, and then its disclosure is shown before the link.
 */
class AIVD_Links {

	/**
	 * Guide on the plugin author's site: how to turn a script into a video. It is
	 * a real article, not a redirect, and it is where the affiliate links are.
	 */
	const VIDEO_GUIDE = 'https://trailseo.com/articulo-a-video/';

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
				'text'       => __( 'Creates videos, images and voice-overs with AI. The guide shows how to go from an article to a finished video.', 'trailseo-ai-visibility' ),
				'url'        => self::VIDEO_GUIDE,
				'button'     => __( 'See how it is done', 'trailseo-ai-visibility' ),
				'disclosure' => self::guide_note(),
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
	 * What to know before opening the guide.
	 *
	 * @return string
	 */
	private static function guide_note() {
		return __( 'Guide in Spanish on trailseo.com. It has affiliate links: TrailSEO may receive a commission.', 'trailseo-ai-visibility' );
	}

	/**
	 * What to do with a video script once it is ready. The other formats do not need it.
	 *
	 * @param string $format Format of the text.
	 */
	public static function render_next_step( $format ) {
		if ( ! in_array( $format, array( 'vertical', 'explainer' ), true ) ) {
			return;
		}
		echo '<section class="aivd-next" aria-labelledby="aivd-next-title"><h3 id="aivd-next-title">' . esc_html__( 'Next step: turn it into a video', 'trailseo-ai-visibility' ) . '</h3><ol>';
		echo '<li>' . esc_html__( 'Fill in the parts in square brackets and write your closing line.', 'trailseo-ai-visibility' ) . '</li>';
		echo '<li>' . esc_html__( 'Copy the voice-over, without the instructions or the shots.', 'trailseo-ai-visibility' );
		echo ' <button type="button" class="button button-small" data-aivd-copy="aivd-text" data-aivd-lines="' . esc_attr( AIVD_Repurpose::voice_label() ) . '" hidden>' . esc_html__( 'Copy only the voice-over', 'trailseo-ai-visibility' ) . '</button> <span role="status" data-aivd-copy-status></span></li>';
		echo '<li>' . esc_html__( 'Record it yourself, or paste it into a video tool such as Vuela AI.', 'trailseo-ai-visibility' );
		if ( ! AIVD_Integrations::is_offered( 'vuela' ) ) {
			echo ' <a href="' . esc_url( self::VIDEO_GUIDE ) . '" target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer">' . esc_html__( 'See how it is done, step by step', 'trailseo-ai-visibility' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'trailseo-ai-visibility' ) . '</span></a>';
		}
		echo '</li></ol>';
		if ( ! AIVD_Integrations::is_offered( 'vuela' ) ) {
			echo '<p class="aivd-note">' . esc_html( self::guide_note() ) . '</p>';
		}
		echo '</section>';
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
			$rel = 'vuela' === $id && self::VIDEO_GUIDE !== $link['url'] ? 'sponsored nofollow noopener noreferrer' : 'noopener noreferrer';
			echo '<a class="button" href="' . esc_url( $link['url'], array( 'https' ) ) . '" target="_blank" rel="' . esc_attr( $rel ) . '" referrerpolicy="no-referrer">' . esc_html( $link['button'] ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'trailseo-ai-visibility' ) . '</span></a></p></li>';
		}
		echo '</ul></section>';
	}
}
