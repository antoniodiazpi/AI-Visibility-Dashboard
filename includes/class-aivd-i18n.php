<?php
/**
 * Spanish translation bundled with the plugin.
 *
 * @package AIVisibilityDashboard
 */

defined( 'ABSPATH' ) || exit;

/**
 * Completes the language pack of translate.wordpress.org with the bundled Spanish.
 *
 * WordPress loads one or the other. A pack made for an earlier version lacks the
 * new texts, and without this they would be shown in English.
 */
class AIVD_I18n {

	const DOMAIN = 'trailseo-ai-visibility';

	/**
	 * Whether the files are being loaded, so the filter ignores its own calls.
	 *
	 * @var bool
	 */
	private static $loading = false;

	/**
	 * Hooks. WordPress loads the texts itself the first time one is needed.
	 */
	public static function init() {
		// Since WordPress 6.8 the "Domain Path" header is enough; earlier versions need this.
		if ( isset( $GLOBALS['wp_textdomain_registry'] ) && $GLOBALS['wp_textdomain_registry'] instanceof WP_Textdomain_Registry ) {
			$GLOBALS['wp_textdomain_registry']->set_custom_path( self::DOMAIN, AIVD_DIR . 'languages' );
		}
		add_filter( 'pre_load_textdomain', array( __CLASS__, 'load' ), 10, 4 );
	}

	/**
	 * Loads what WordPress found and then the bundled Spanish, which only
	 * answers for the texts missing from the first. Every variant of Spanish
	 * uses it, since it is closer than English.
	 *
	 * @param bool|null   $loaded Result, or null to let WordPress load the file.
	 * @param string      $domain Text domain.
	 * @param string      $mofile File WordPress found.
	 * @param string|null $locale Locale.
	 * @return bool|null
	 */
	public static function load( $loaded, $domain, $mofile, $locale = null ) {
		if ( null !== $loaded || self::DOMAIN !== $domain || self::$loading ) {
			return $loaded;
		}
		$locale  = $locale ? $locale : determine_locale();
		$bundled = AIVD_DIR . 'languages/' . self::DOMAIN . '-es_ES.mo';
		if ( ! preg_match( '/^es(?:_|$)/', $locale ) || wp_normalize_path( $mofile ) === wp_normalize_path( $bundled ) ) {
			return $loaded;
		}

		self::$loading = true;
		$pack          = load_textdomain( $domain, $mofile, $locale );
		$own           = load_textdomain( $domain, $bundled, $locale );
		self::$loading = false;
		return $pack || $own;
	}
}
