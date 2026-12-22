<?php
/**
 * Editorial rules.
 *
 * @package AIVisibilityDashboard
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test code.

/**
 * AIVD_Content and AIVD_Audit.
 */
class Test_AIVD_Audit extends AIVD_Local_Test_Case {

	public function test_short_article() {
		$states = $this->states( self::fixture( 'articulo-corto' ) );
		$this->assertSame( 'pass', $states['intro'] );
		$this->assertSame( 'na', $states['estructura'] );
		$this->assertSame( 'na', $states['enlaces'] );
		$this->assertSame( 'na', $states['fuentes'] );
		$this->assertSame( 'pass', $states['revision'] );
		$this->assertSame( 'none', $states['formato'] );
	}

	public function test_long_guide_without_links_or_video() {
		$rules = AIVD_Audit::run( $this->make_post( self::fixture( 'guia-larga' ) ) );
		$this->assertSame( 'pass', $rules['estructura']['s'] );
		$this->assertSame( 'fail', $rules['enlaces']['s'] );
		$this->assertSame( 'offer', $rules['formato']['s'] );
		$this->assertSame( 5, $rules['formato']['n'] );
		$this->assertSame( 'It has 5 sections and no detectable video.', AIVD_Audit::evidence( $rules['formato'] ) );
		$this->assertSame( '3 of 4 checks passed', AIVD_Audit::summary( $rules ) );
	}

	public function test_classic_html() {
		$rules = AIVD_Audit::run( $this->make_post( self::fixture( 'clasico' ) ) );
		$this->assertSame( 'pass', $rules['intro']['s'], 'Blank lines are paragraphs in the classic editor.' );
		$this->assertSame( 'fail', $rules['estructura']['s'] );
		$this->assertSame( array( 2, 4, 'Montaje' ), array( $rules['estructura']['a'], $rules['estructura']['b'], $rules['estructura']['q'] ) );
		$this->assertSame( 'fail', $rules['fuentes']['s'] );
		$this->assertSame( '45,90 €', $rules['fuentes']['q'] );
		$this->assertSame( 'video_steps', $rules['formato']['c'] );
		$this->assertSame( 3, $rules['formato']['n'] );
	}

	public function test_nested_kadence_and_core_blocks() {
		$states = $this->states( self::fixture( 'bloques-anidados' ) );
		$this->assertSame( 'pass', $states['intro'] );
		$this->assertSame( 'pass', $states['estructura'] );
		$this->assertSame( 'pass', $states['enlaces'] );
	}

	public function test_dynamic_shortcode_is_never_run_and_leaves_checks_unknown() {
		$runs = 0;
		add_shortcode(
			'aivd_dinamico',
			static function () use ( &$runs ) {
				++$runs;
				return '<h2>Oculto</h2>';
			}
		);
		$rules = AIVD_Audit::run( $this->make_post( self::fixture( 'shortcode-dinamico' ) ) );
		remove_shortcode( 'aivd_dinamico' );
		$this->assertSame( 0, $runs );
		$this->assertSame( 'pass', $rules['intro']['s'], 'What comes before it can be checked.' );
		$this->assertSame( 'unknown', $rules['estructura']['s'] );
		$this->assertSame( 'unknown', $rules['enlaces']['s'] );
		$this->assertStringContainsString( '[aivd_dinamico]', AIVD_Audit::evidence( $rules['enlaces'] ) );
		$this->assertSame( '2 of 2 checks passed', AIVD_Audit::summary( $rules ), 'Unknown checks are left out of the total.' );
	}

	public function test_dynamic_block_is_never_rendered() {
		$runs = 0;
		register_block_type(
			'aivd-test/dynamic',
			array(
				'render_callback' => static function () use ( &$runs ) {
					++$runs;
					return '<p>x</p>';
				},
			)
		);
		$states = $this->states( '<!-- wp:aivd-test/dynamic /-->' . self::fixture( 'articulo-corto' ) );
		unregister_block_type( 'aivd-test/dynamic' );
		$this->assertSame( 0, $runs );
		$this->assertSame( 'unknown', $states['intro'], 'It could be showing the first paragraph.' );
	}

	public function test_empty_content_has_nothing_to_evaluate_but_its_age() {
		$rules = AIVD_Audit::run( $this->make_post( '' ) );
		$this->assertSame( array( 'na', 'na', 'na', 'na', 'pass' ), array( $rules['intro']['s'], $rules['estructura']['s'], $rules['enlaces']['s'], $rules['fuentes']['s'], $rules['revision']['s'] ) );
		unset( $rules['revision'] );
		$this->assertSame( 'No checks could be evaluated', AIVD_Audit::summary( $rules ) );
	}

	/**
	 * Boundaries of the opening paragraph.
	 *
	 * @dataProvider openings
	 * @param int    $words    Words.
	 * @param string $expected State.
	 */
	public function test_opening_length( $words, $expected ) {
		$this->assertSame( $expected, $this->states( '<p>' . self::words( $words ) . '</p>' )['intro'] );
	}

	public function openings() {
		return array( array( 14, 'fail' ), array( 15, 'pass' ), array( 90, 'pass' ), array( 91, 'fail' ) );
	}

	public function test_opening_must_come_before_the_first_section() {
		$this->assertSame( 'fail', $this->states( '<h2>Uno</h2><p>' . self::words( 30 ) . '</p>' )['intro'] );
	}

	public function test_word_limits() {
		$this->assertSame( 'na', $this->states( '<p>' . self::words( 399 ) . '</p>' )['enlaces'] );
		$this->assertSame( 'fail', $this->states( '<p>' . self::words( 400 ) . '</p>' )['enlaces'] );
		$this->assertSame( 'na', $this->states( '<p>' . self::words( 599 ) . '</p>' )['estructura'] );
		$this->assertSame( 'fail', $this->states( '<p>' . self::words( 600 ) . '</p>' )['estructura'] );
	}

	/**
	 * Which links count.
	 *
	 * @dataProvider anchors
	 * @param string $anchor   Link.
	 * @param int    $internal Internal links expected.
	 * @param int    $external External links expected.
	 */
	public function test_links( $anchor, $internal, $external ) {
		$post  = $this->make_post( '' );
		$html  = str_replace( array( '{own}', '{home}' ), array( get_permalink( $post ), home_url() ), $anchor );
		$facts = AIVD_Content::read( $this->update( $post, '<p>x ' . $html . '</p>' ) );
		$this->assertSame( array( $internal, $external ), array( $facts['internal_links'], $facts['external_links'] ) );
	}

	/**
	 * Changes the content of a post.
	 *
	 * @param WP_Post $post    Post.
	 * @param string  $content Content.
	 * @return WP_Post
	 */
	private function update( WP_Post $post, $content ) {
		wp_update_post(
			array(
				'ID'           => $post->ID,
				'post_content' => wp_slash( $content ),
			)
		);
		return get_post( $post->ID );
	}

	public function anchors() {
		return array(
			'internal'       => array( '<a href="{home}/otra/">otra</a>', 1, 0 ),
			'relative'       => array( '<a href="/otra/">otra</a>', 1, 0 ),
			'own address'    => array( '<a href="{own}">esta</a>', 0, 0 ),
			'own with jump'  => array( '<a href="{own}#x">esta</a>', 0, 0 ),
			'jump'           => array( '<a href="#x">abajo</a>', 0, 0 ),
			'empty'          => array( '<a href="/otra/"></a>', 0, 0 ),
			'navigation'     => array( '</p><nav><a href="/otra/">otra</a></nav><p>', 0, 0 ),
			'image file'     => array( '<a href="{home}/wp-content/uploads/a.jpg">foto</a>', 0, 0 ),
			'mail'           => array( '<a href="mailto:a@b.es">correo</a>', 0, 0 ),
			'external'       => array( '<a href="https://ine.es/dato">INE</a>', 0, 1 ),
			'other protocol' => array( '<a href="javascript:void(0)">x</a>', 0, 0 ),
		);
	}

	/**
	 * What counts as a figure that needs a source.
	 *
	 * @dataProvider figures
	 * @param string $text     Text.
	 * @param string $expected State.
	 */
	public function test_figures( $text, $expected ) {
		$this->assertSame( $expected, $this->states( '<p>' . $text . '</p>' )['fuentes'] );
	}

	public function figures() {
		return array(
			array( 'Ahorra un 30 % de agua', 'fail' ),
			array( 'Ahorra un 30% de agua', 'fail' ),
			array( 'Cuesta 1.200 euros', 'fail' ),
			array( 'It costs $40', 'fail' ),
			array( 'Ahorra un 30 % según el <a href="https://ine.es/">INE</a>', 'pass' ),
			array( 'Tiene 3 pasos y 20 europeos', 'na' ),
			array( 'En 2024', 'na' ),
		);
	}

	public function test_video_and_audio_are_recognised() {
		$sections = '<h2>A</h2><h2>B</h2><h2>C</h2>';
		$this->assertSame( 'offer', $this->states( $sections )['formato'] );
		$this->assertSame( 'none', $this->states( $sections . '<iframe src="https://www.youtube.com/embed/x"></iframe>' )['formato'] );
		$this->assertSame( 'none', $this->states( $sections . "\n\nhttps://youtu.be/abc\n\n" )['formato'] );
		$this->assertSame( 'none', $this->states( $sections . '[video src="a.mp4"]' )['formato'] );
		$this->assertSame( 'none', $this->states( "<!-- wp:html -->$sections<!-- /wp:html --><!-- wp:embed {\"url\":\"https://vimeo.com/1\"} --><figure class=\"wp-block-embed\"><div class=\"wp-block-embed__wrapper\">\nhttps://vimeo.com/1\n</div></figure><!-- /wp:embed -->" )['formato'] );
	}

	public function test_missing_video_never_lowers_the_result() {
		$rules = AIVD_Audit::run( $this->make_post( '<p>' . self::words( 20 ) . '</p><h2>A</h2><h2>B</h2><h2>C</h2>' ) );
		$score = AIVD_Audit::score( $rules );
		$this->assertSame( 0, $score['points'] );
		$this->assertSame( 1, $score['formats'] );
		$this->assertSame( $score['total'], $score['passed'] );
	}

	public function test_five_own_images() {
		$image = '<img src="' . home_url( '/wp-content/uploads/%d.jpg' ) . '" alt="">';
		$own   = '';
		for ( $i = 0; $i < 4; $i++ ) {
			$own .= sprintf( $image, $i );
		}
		$this->assertSame( 'none', $this->states( $own . '<img src="https://otra.example/x.jpg">' )['imagenes'] );
		$this->assertSame( 'offer', $this->states( $own . sprintf( $image, 5 ) )['imagenes'] );
		$this->assertSame( 'offer', $this->states( '[gallery ids="1,2,3,4,5"]' )['imagenes'] );
	}

	public function test_only_public_content_is_eligible() {
		$this->assertTrue( AIVD_Audit::is_eligible( $this->make_post( 'x' ) ) );
		foreach ( array( 'draft', 'private', 'pending', 'trash', 'future' ) as $status ) {
			$args = array( 'post_status' => $status );
			if ( 'future' === $status ) {
				$args['post_date'] = gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS );
			}
			$this->assertFalse( AIVD_Audit::is_eligible( $this->make_post( 'x', $args ) ), $status );
		}
		$this->assertFalse( AIVD_Audit::is_eligible( $this->make_post( 'x', array( 'post_password' => 'p' ) ) ) );
		$this->assertFalse( AIVD_Audit::is_eligible( $this->make_post( 'x', array( 'post_type' => 'attachment' ) ) ) );
	}

	public function test_auditing_makes_no_request_and_does_not_touch_the_post() {
		$post   = $this->make_post( self::fixture( 'clasico' ) );
		$before = array( $post->post_content, $post->post_modified_gmt, get_post_meta( $post->ID ) );
		AIVD_Radar::analyse( $post );
		clean_post_cache( $post->ID );
		$after = get_post( $post->ID );
		$this->assertSame( $before, array( $after->post_content, $after->post_modified_gmt, get_post_meta( $post->ID ) ) );
		$this->assertSame( 0, $this->count_requests() );
	}

	public function test_broken_html_does_not_fail() {
		$this->assertSame( 'pass', $this->states( '<p>' . self::words( 20 ) . '<h2>Sin cerrar <b>x</p></div><!-- wp:roto {' )['intro'] );
	}
}
