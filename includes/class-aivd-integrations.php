<?php
/**
 * Optional links to other tools, contributed by separate add-ons.
 *
 * @package AIVisibilityDashboard
 */

defined( 'ABSPATH' ) || exit;

/**
 * An add-on can offer to open another tool from the Repurpose screen. The
 * plugin itself includes none, and any of them stays off until an
 * administrator turns it on.
 *
 * All an integration can do here is show a direct link with its disclosure:
 * nothing is loaded from it, and nothing about the site is added to the address.
 */
class AIVD_Integrations {

	/**
	 * Identifiers of the integrations turned on.
	 */
	const OPTION = 'aivd_integrations';

	/**
	 * Integrations offered by the active add-ons.
	 *
	 * @return array By identifier: label, description, url, button, disclosure and formats.
	 */
	public static function available() {
		/**
		 * Filters the integrations on offer.
		 *
		 * @param array $integrations Identifier => [
		 *     'label'       => Name of the tool.
		 *     'description' => What turning it on does.
		 *     'url'         => Direct HTTPS address, used exactly as given.
		 *     'button'      => Text of the link.
		 *     'disclosure'  => Shown before the link: costs, commissions, what has to be copied.
		 *     'formats'     => Formats it is offered for (vertical, explainer, carousel, newsletter, social).
		 * ].
		 */
		$offered = apply_filters( 'aivd_integrations', array() );
		$valid   = array();
		foreach ( is_array( $offered ) ? $offered : array() as $id => $item ) {
			$id = sanitize_key( $id );
			if ( '' === $id || ! is_array( $item ) ) {
				continue;
			}
			$item = array_merge(
				array(
					'label'       => '',
					'description' => '',
					'url'         => '',
					'button'      => '',
					'disclosure'  => '',
					'formats'     => array(),
				),
				$item
			);
			// Without a disclosure there is no link.
			if ( 'https' !== wp_parse_url( (string) $item['url'], PHP_URL_SCHEME ) || '' === $item['label'] || '' === $item['button'] || '' === $item['disclosure'] ) {
				continue;
			}
			$valid[ $id ] = $item;
		}
		return $valid;
	}

	/**
	 * Whether an integration is turned on.
	 *
	 * @param string $id Identifier.
	 * @return bool
	 */
	public static function is_enabled( $id ) {
		return in_array( $id, (array) get_option( self::OPTION, array() ), true );
	}

	/**
	 * Whether an integration is both on and provided by an active add-on.
	 *
	 * @param string $id Identifier.
	 * @return bool
	 */
	public static function is_offered( $id ) {
		return self::is_enabled( $id ) && isset( self::available()[ $id ] );
	}

	/**
	 * Stores which integrations are on.
	 *
	 * @param string[] $ids Identifiers; the ones not on offer are ignored.
	 */
	public static function save( array $ids ) {
		update_option( self::OPTION, array_values( array_intersect( array_keys( self::available() ), $ids ) ), false );
	}

	/**
	 * Shows the links that suit a format, each after its disclosure.
	 *
	 * @param string $format Format.
	 */
	public static function render_for( $format ) {
		foreach ( self::available() as $id => $item ) {
			if ( ! self::is_enabled( $id ) || ! in_array( $format, (array) $item['formats'], true ) ) {
				continue;
			}
			echo '<div class="aivd-integration"><p>' . esc_html( $item['disclosure'] ) . '</p>';
			echo '<p><a class="button" href="' . esc_url( $item['url'], array( 'https' ) ) . '" target="_blank" rel="sponsored nofollow noopener noreferrer" referrerpolicy="no-referrer">' . esc_html( $item['button'] ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'trailseo-ai-visibility' ) . '</span></a></p></div>';
		}
	}
}
