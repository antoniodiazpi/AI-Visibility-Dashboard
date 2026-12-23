<?php
/**
 * Translation tests.
 *
 * @package AIVisibilityDashboard
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test code.

/**
 * Bundled translations.
 */
class Test_AIVD_I18n extends AIVD_Test_Case {

	/**
	 * Bundled Spanish messages.
	 *
	 * @return array
	 */
	private function messages() {
		$file = include dirname( __DIR__ ) . '/languages/trailseo-ai-visibility-es_ES.l10n.php';
		return $file['messages'];
	}

	/**
	 * Placeholders of a format string, in a comparable form.
	 *
	 * @param string $text Text.
	 * @return array
	 */
	private static function placeholders( $text ) {
		preg_match_all( '/%(?:(\d+)\$)?[sd]/', $text, $m, PREG_SET_ORDER );
		$out = array();
		foreach ( $m as $i => $match ) {
			$out[] = ( isset( $match[1] ) && '' !== $match[1] ? $match[1] : (string) ( $i + 1 ) ) . substr( $match[0], -1 );
		}
		sort( $out );
		return $out;
	}

	public function test_every_source_string_is_translated() {
		$pot = file_get_contents( dirname( __DIR__ ) . '/languages/trailseo-ai-visibility.pot' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		preg_match_all( '/^msgid "(.+)"$/m', $pot, $m );
		$messages = $this->messages();
		$missing  = array();
		foreach ( $m[1] as $id ) {
			$id    = stripcslashes( $id );
			$found = isset( $messages[ $id ] );
			if ( ! $found ) {
				foreach ( array_keys( $messages ) as $key ) {
					if ( 0 === strpos( $key, $id . "\0" ) ) {
						$found = true;
						break;
					}
				}
			}
			if ( ! $found ) {
				$missing[] = $id;
			}
		}
		$this->assertSame( array(), $missing );
	}

	public function test_translations_keep_their_placeholders() {
		foreach ( $this->messages() as $source => $translation ) {
			$sources      = explode( "\0", $source );
			$translations = explode( "\0", $translation );
			$expected     = self::placeholders( end( $sources ) );
			foreach ( $translations as $text ) {
				// A singular form may drop a number placeholder (e.g. "1 consulta").
				$this->assertEmpty( array_diff( self::placeholders( $text ), $expected ), 'Unknown placeholder in: ' . $text );
			}
			$this->assertSame( $expected, self::placeholders( end( $translations ) ), 'Placeholders differ in: ' . $source );
		}
	}

	public function test_spanish_is_loaded_for_spanish_sites() {
		$this->assertTrue( load_textdomain( 'trailseo-ai-visibility', dirname( __DIR__ ) . '/languages/trailseo-ai-visibility-es_ES.mo' ) );
		// phpcs:ignore WordPress.WP.I18n.MissingTranslatorsComment -- Checks the translation itself.
		$this->assertSame( 'Últimos datos disponibles, de hace %s.', __( 'Last data available, from %s ago.', 'trailseo-ai-visibility' ) );
		unload_textdomain( 'trailseo-ai-visibility' );
		unset( $GLOBALS['l10n_unloaded']['trailseo-ai-visibility'] );
	}

	/**
	 * Language pack made for an earlier version: it only has "Settings".
	 *
	 * @param string $locale Locale.
	 * @return string Path.
	 */
	private function old_pack( $locale ) {
		$path = WP_LANG_DIR . '/plugins/trailseo-ai-visibility-' . $locale . '.l10n.php';
		wp_mkdir_p( dirname( $path ) );
		file_put_contents( $path, "<?php return array( 'messages' => array( 'Settings' => 'Ajustes del paquete' ) );" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test file.
		wp_cache_flush();
		return $path;
	}

	/**
	 * Texts in a locale, loaded by WordPress when they are first needed.
	 *
	 * @param string $locale Locale.
	 * @return string[]
	 */
	private function texts( $locale ) {
		$filter = static function () use ( $locale ) {
			return $locale;
		};
		add_filter( 'pre_determine_locale', $filter );
		$registry = $GLOBALS['wp_textdomain_registry'];

		$GLOBALS['wp_textdomain_registry'] = new WP_Textdomain_Registry(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Forgets the paths found before.
		$GLOBALS['wp_textdomain_registry']->set_custom_path( 'trailseo-ai-visibility', AIVD_DIR . 'languages' );
		unload_textdomain( 'trailseo-ai-visibility' );
		unset( $GLOBALS['l10n_unloaded']['trailseo-ai-visibility'] ); // Otherwise WordPress would not load it again.
		$texts = array( __( 'Settings', 'trailseo-ai-visibility' ), __( 'Opportunities', 'trailseo-ai-visibility' ) );
		unload_textdomain( 'trailseo-ai-visibility' );
		unset( $GLOBALS['l10n_unloaded']['trailseo-ai-visibility'] );

		$GLOBALS['wp_textdomain_registry'] = $registry; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restores it.
		remove_filter( 'pre_determine_locale', $filter );
		return $texts;
	}

	public function test_bundled_spanish_fills_the_gaps_of_an_old_pack() {
		$this->assertSame( array( 'Ajustes', 'Oportunidades' ), $this->texts( 'es_ES' ) );
		$this->assertSame( array( 'Ajustes', 'Oportunidades' ), $this->texts( 'es_MX' ) );
		$this->assertSame( array( 'Settings', 'Opportunities' ), $this->texts( 'pt_PT' ) );

		$packs = array( $this->old_pack( 'es_ES' ), $this->old_pack( 'pt_PT' ) );
		$es    = $this->texts( 'es_ES' );
		$pt    = $this->texts( 'pt_PT' );
		array_map( 'unlink', $packs );
		wp_cache_flush();
		$this->assertSame( array( 'Ajustes del paquete', 'Oportunidades' ), $es );
		$this->assertSame( array( 'Ajustes del paquete', 'Opportunities' ), $pt );
	}
}
