<?php
/**
 * Screens, permissions, scripts and coexistence with Mencoro.
 *
 * @package AIVisibilityDashboard
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, WordPress.Security.NonceVerification -- Test code.

/**
 * AIVD_Workspace, AIVD_Editor, AIVD_Repurpose, AIVD_Integrations and the widget.
 */
class Test_AIVD_Local_Mode extends AIVD_Local_Test_Case {

	/**
	 * Work screen on a tab.
	 *
	 * @param string $tab  Tab.
	 * @param array  $args Query arguments.
	 * @return string
	 */
	private function screen( $tab, array $args = array() ) {
		$_GET     = array( 'tab' => $tab ) + $args;
		$_REQUEST = $_GET + $_REQUEST;
		return self::output( array( 'AIVD_Workspace', 'render' ) );
	}

	public function test_widget_without_an_account() {
		$html = self::output( array( 'AIVD_Widget', 'render' ) );
		$this->assertStringContainsString( 'Analyse my content', $html );
		$this->assertStringNotContainsString( 'aivd-kpis', $html, 'No figures are made up.' );

		$this->scan_all();
		$this->assertStringContainsString( 'There is no public content', self::output( array( 'AIVD_Widget', 'render' ) ) );

		$this->make_post( self::fixture( 'guia-larga' ), array( 'post_title' => 'Guía de <b>riego</b>' ) );
		$this->scan_all();
		$html = self::output( array( 'AIVD_Widget', 'render' ) );
		$this->assertStringContainsString( 'Guía de riego', $html );
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertSame( 0, $this->count_requests() );
	}

	/**
	 * The radar works whatever Mencoro answers.
	 *
	 * @dataProvider answers
	 * @param mixed  $answer   Answer to the project request, or null for a valid one.
	 * @param string $expected Class the widget must contain.
	 */
	public function test_widget_with_mencoro_keeps_both( $answer, $expected ) {
		$this->make_post( self::fixture( 'guia-larga' ), array( 'post_title' => 'Guía local' ) );
		$this->scan_all();
		$this->configure();
		$this->mock_project( null === $answer ? array() : array( '' => $answer ) );
		$html = self::output( array( 'AIVD_Widget', 'render' ) );
		$this->assertStringContainsString( $expected, $html );
		$this->assertStringContainsString( 'Guía local', $html );
		$this->assertStringNotContainsString( self::KEY, $html );
	}

	public function answers() {
		return array(
			'valid'   => array( null, 'aivd-kpis' ),
			'401'     => array( self::json( array(), 401 ), 'aivd-state--error' ),
			'429'     => array( self::json( array(), 429, array( 'retry-after' => '60' ) ), 'aivd-state--error' ),
			'timeout' => array( new WP_Error( 'http_request_failed', 'cURL error 28' ), 'aivd-state--error' ),
		);
	}

	public function test_a_cited_domain_is_never_assigned_to_a_post() {
		for ( $i = 0; $i < 3; $i++ ) {
			$this->make_post( self::fixture( 'guia-larga' ), array( 'post_title' => "Entrada $i" ) );
		}
		$this->scan_all();
		$this->configure();
		$this->mock_project(
			array(
				'/cited-sources' => self::json(
					array(
						'sources' => array(
							array(
								'domain'        => 'example.org',
								'citationCount' => 9,
							),
						),
					)
				),
			)
		);
		$html = self::output( array( 'AIVD_Widget', 'render' ) );
		$this->assertStringContainsString( '9 citations', $html );
		$local = substr( $html, strpos( $html, 'aivd-local' ) );
		$this->assertStringNotContainsString( 'citation', $local );
		$this->assertStringNotContainsString( 'citation', $this->screen( 'opportunities' ) );
	}

	public function test_local_settings_never_contact_mencoro() {
		$this->configure();
		foreach ( array( 'general', 'integrations' ) as $section ) {
			$_GET['section'] = $section;
			self::output( array( 'AIVD_Admin', 'render' ) );
		}
		$this->submit(
			'aivd_save_general',
			array(
				'aivd_audience'   => 'editors',
				'aivd_post_types' => array( 'post', 'attachment', 'inventado' ),
			)
		);
		$this->assertStringContainsString( 'section=general', $this->redirect_of( array( 'AIVD_Admin', 'handle_save_general' ) ) );
		$this->submit( 'aivd_save_integrations', array() );
		$this->redirect_of( array( 'AIVD_Admin', 'handle_save_integrations' ) );

		$this->assertSame( 0, $this->count_requests() );
		$settings = AIVD_Settings::all();
		$this->assertSame( array( self::KEY, self::ORG, self::PROJECT, 'editors' ), array( $settings['api_key'], $settings['organization_id'], $settings['project_id'], $settings['audience'] ) );
		$this->assertSame( array( 'post' ), AIVD_Radar::post_types() );
		$this->assertFalse( AIVD_Radar::local_settings()['column'] );
	}

	public function test_settings_without_a_key_make_no_request() {
		foreach ( array( '', 'general', 'mencoro', 'integrations' ) as $section ) {
			$_GET['section'] = $section;
			$this->assertNotSame( '', self::output( array( 'AIVD_Admin', 'render' ) ) );
		}
		$this->assertSame( 0, $this->count_requests() );
	}

	public function test_saving_mencoro_keeps_the_audience() {
		$this->configure( array( 'audience' => 'editors' ) );
		$this->routes['/api/v1/me'] = self::json( array( 'userId' => 'u1' ) );
		$this->submit( 'aivd_save', array( 'aivd_range' => '7' ) );
		$this->redirect_of( array( 'AIVD_Admin', 'handle_save' ) );
		$this->assertSame( 'editors', AIVD_Settings::get( 'audience' ) );
		$this->assertSame( 7, AIVD_Settings::range() );
	}

	public function test_handlers_reject_bad_nonces_and_missing_permission() {
		$post = $this->make_post( self::fixture( 'guia-larga' ) );
		$this->scan_all();
		$handlers = array(
			array( 'AIVD_Workspace', 'handle_scan', 'aivd_scan' ),
			array( 'AIVD_Workspace', 'handle_decide', 'aivd_decide_' . $post->ID ),
			array( 'AIVD_Workspace', 'handle_download', 'aivd_repurpose_' . $post->ID ),
			array( 'AIVD_Editor', 'handle_recheck', 'aivd_recheck_' . $post->ID ),
			array( 'AIVD_Admin', 'handle_save_general', 'aivd_save_general' ),
			array( 'AIVD_Admin', 'handle_save_integrations', 'aivd_save_integrations' ),
		);
		$fields   = array(
			'post_id'  => (string) $post->ID,
			'decision' => 'reviewed',
			'task'     => 'start',
			'format'   => 'vertical',
			'text'     => 'x',
		);
		foreach ( $handlers as $handler ) {
			$this->submit( '', $fields );
			$this->assert_refused( array( $handler[0], $handler[1] ) );
		}
		// An editor, with the widget reserved to administrators.
		$this->act_as( 'editor' );
		foreach ( $handlers as $handler ) {
			$this->submit( $handler[2], $fields );
			$this->assert_refused( array( $handler[0], $handler[1] ) );
		}
		$this->assertSame( '', $this->screen( 'overview' ) );
	}

	public function test_allowed_editors_edit_but_do_not_manage() {
		$post = $this->make_post( self::fixture( 'guia-larga' ) );
		$this->scan_all();
		AIVD_Settings::update( array( 'audience' => 'editors' ) );
		$this->act_as( 'editor' );

		$this->submit(
			'aivd_decide_' . $post->ID,
			array(
				'post_id'  => (string) $post->ID,
				'decision' => 'reviewed',
			)
		);
		$this->redirect_of( array( 'AIVD_Workspace', 'handle_decide' ) );
		$this->assertSame( array(), $this->priority_ids() );

		$this->submit( 'aivd_scan', array( 'task' => 'start' ) );
		$this->assert_refused( array( 'AIVD_Workspace', 'handle_scan' ) );
		$this->assertStringNotContainsString( 'name="task"', $this->screen( 'overview' ) );
	}

	/**
	 * Restricted content gives nothing away.
	 *
	 * @dataProvider restricted
	 * @param array $fields Fields of the post.
	 */
	public function test_repurpose_refuses_restricted_content( array $fields ) {
		$post = $this->make_post( '<p>Secreto industrial.</p>', array( 'post_title' => 'Título oculto' ) + $fields );
		$this->assertSame( '', AIVD_Repurpose::build( $post, 'vertical' ) );
		$html = $this->screen( 'repurpose', array( 'post_id' => (string) $post->ID ) );
		$this->assertStringNotContainsString( 'Secreto', $html );
		$this->assertStringNotContainsString( 'Título oculto', $html );
	}

	public function restricted() {
		return array(
			array( array( 'post_status' => 'private' ) ),
			array( array( 'post_status' => 'draft' ) ),
			array( array( 'post_password' => 'p' ) ),
		);
	}

	public function test_five_formats_use_the_material_of_the_post() {
		$post = $this->make_post( self::fixture( 'guia-larga' ), array( 'post_title' => 'Guía de riego' ) );
		foreach ( array_keys( AIVD_Repurpose::formats() ) as $format ) {
			$text = AIVD_Repurpose::build( $post, $format, array( 'audience' => 'hortelanos' ) );
			$this->assertStringContainsString( 'Guía de riego', $text, $format );
			$this->assertStringContainsString( 'Elige el gotero', $text, $format );
			$this->assertStringContainsString( 'El riego por goteo reparte el agua', $text, $format );
			$this->assertStringContainsString( 'hortelanos', $text, $format );
			$this->assertStringContainsString( '== Facts to check ==', $text, $format );
		}
		$video = AIVD_Repurpose::build( $post, 'vertical' );
		foreach ( array( '0–3 s', '3–10 s', '18–25 s', '25–30 s' ) as $time ) {
			$this->assertStringContainsString( $time, $video );
		}
		$this->assertStringContainsString( '5/5 ·', AIVD_Repurpose::build( $post, 'carousel' ) );
		$this->assertSame( 0, $this->count_requests() );
	}

	public function test_gaps_are_marked_and_figures_listed() {
		$text = AIVD_Repurpose::build( $this->make_post( '<p>Ahorra un 30 % de agua.</p>' ), 'carousel' );
		$this->assertStringContainsString( '[TO FILL IN: the article has no more sections', $text );
		$this->assertStringContainsString( '[ ] Ahorra un 30 % de agua.', $text );
	}

	public function test_integrations_are_absent_off_and_then_on() {
		$post = $this->make_post( self::fixture( 'guia-larga' ), array( 'post_title' => 'Guía privadísima' ) );
		$args = array( 'post_id' => (string) $post->ID );
		$html = $this->screen( 'repurpose', $args );
		$this->assertStringContainsString( 'href="' . AIVD_Links::VIDEO_GUIDE . '"', $html );
		$this->assertStringContainsString( 'It has affiliate links', $html );
		$this->assertStringContainsString( 'data-aivd-lines="Voice"', $html );
		foreach ( array( 'carousel', 'newsletter', 'social' ) as $other ) {
			$this->assertStringNotContainsString( 'aivd-next', $this->screen( 'repurpose', $args + array( 'format' => $other ) ), $other );
		}

		require_once dirname( __DIR__ ) . '/addons/trailseo-ai-visibility-vuela/trailseo-ai-visibility-vuela.php';
		add_filter( 'aivd_integrations', 'aivd_vuela_register' );
		$this->assertStringNotContainsString( 'codigoia.com', $this->screen( 'repurpose', $args ), 'Off by default.' );

		AIVD_Integrations::save( array( 'vuela', 'inventada' ) );
		$this->assertSame( array( 'vuela' ), get_option( AIVD_Integrations::OPTION ) );
		$html = $this->screen( 'repurpose', $args );
		preg_match( '/<a class="button" href="([^"]+)"[^>]*rel="([^"]+)"/', $html, $m );
		$this->assertSame( 'https://codigoia.com/a/vuelaai', $m[1] );
		$this->assertStringNotContainsString( AIVD_Links::VIDEO_GUIDE, $html, 'One route, not two.' );
		$this->assertSame( 'sponsored nofollow noopener noreferrer', $m[2] );
		$this->assertLessThan( strpos( $html, 'https://codigoia.com' ), strpos( $html, 'may receive a commission' ), 'Disclosed before the link.' );
		$this->assertStringContainsString( 'value="aivd_download"', $html );
		$this->assertStringNotContainsString( 'codigoia.com', $this->screen( 'repurpose', $args + array( 'format' => 'newsletter' ) ) );
		$this->assertSame( 0, $this->count_requests() );
		remove_filter( 'aivd_integrations', 'aivd_vuela_register' );
	}

	public function test_an_integration_without_disclosure_or_https_is_ignored() {
		$bad = static function () {
			return array(
				'a' => array(
					'label'      => 'A',
					'button'     => 'A',
					'url'        => 'http://a.example',
					'disclosure' => 'x',
				),
				'b' => array(
					'label'  => 'B',
					'button' => 'B',
					'url'    => 'https://b.example',
				),
			);
		};
		add_filter( 'aivd_integrations', $bad );
		$this->assertSame( array(), AIVD_Integrations::available() );
		remove_filter( 'aivd_integrations', $bad );
	}

	public function test_column_and_box() {
		$post = $this->make_post( self::fixture( 'guia-larga' ) );
		$this->assertStringContainsString( 'Not analysed', self::output( array( 'AIVD_Editor', 'render_box' ), $post ) );
		$this->scan_all();
		$this->assertStringContainsString( '3 of 4 checks passed', self::output( array( 'AIVD_Editor', 'render_box' ), $post ) );
		$this->assertStringContainsString( '3 of 4 checks passed', self::output( array( 'AIVD_Editor', 'render_column' ), 'aivd_review', $post->ID ) );
		$draft = $this->make_post( 'x', array( 'post_status' => 'draft' ) );
		$this->assertStringContainsString( 'when the content is published', self::output( array( 'AIVD_Editor', 'render_box' ), $draft ) );
	}

	public function test_opportunity_titles_are_escaped() {
		$this->make_post( self::fixture( 'guia-larga' ) . '<h2>&lt;script&gt;alert(1)&lt;/script&gt;</h2><h4>&lt;img src=x onerror=alert(1)&gt;</h4>', array( 'post_title' => 'A &lt;script&gt;alert(2)&lt;/script&gt;' ) );
		$this->scan_all();
		foreach ( array( 'overview', 'opportunities' ) as $tab ) {
			$html = $this->screen( $tab );
			$this->assertStringNotContainsString( '<script>alert', $html );
			$this->assertStringNotContainsString( '<img src=x', $html );
		}
		$this->assertStringContainsString( '&lt;img src=x', $this->screen( 'opportunities' ) );
	}

	public function test_help_renders() {
		$this->assertStringContainsString( '3 points for structure', $this->screen( 'help' ) );
	}

	public function test_panel_has_its_own_menu_and_settings_keep_theirs() {
		global $menu, $submenu;
		$menu    = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Clean menu for the test.
		$submenu = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Same.
		AIVD_Workspace::menu();
		AIVD_Admin::menu();
		$this->assertSame( array( 'trailseo-ai-visibility' ), array_values( wp_list_pluck( $menu, 2 ) ) );
		$base = 'admin.php?page=trailseo-ai-visibility&tab=';
		$this->assertSame(
			array( 'trailseo-ai-visibility', $base . 'opportunities', $base . 'google', $base . 'repurpose', $base . 'help', 'options-general.php?page=ai-visibility-dashboard' ),
			array_values( wp_list_pluck( $submenu['trailseo-ai-visibility'], 2 ) )
		);
		$this->assertContains( 'ai-visibility-dashboard', wp_list_pluck( $submenu['options-general.php'], 2 ) );

		$_GET['tab'] = 'help';
		$this->assertSame( $base . 'help', AIVD_Workspace::current_submenu( null, 'trailseo-ai-visibility' ) );
		$this->assertSame( 'x', AIVD_Workspace::current_submenu( 'x', 'edit.php' ) );
		unset( $_GET['tab'] );
	}

	public function test_links_are_plain_until_an_integration_is_on() {
		foreach ( array( 'overview', 'help' ) as $tab ) {
			$html = $this->screen( $tab );
			foreach ( array( 'https://trailseo.com/', 'https://mencoro.com/', AIVD_Links::VIDEO_GUIDE ) as $url ) {
				$this->assertStringContainsString( 'href="' . $url . '"', $html );
			}
			$this->assertStringNotContainsString( 'sponsored', $html );
			$this->assertStringContainsString( 'Connect Mencoro', $html );
		}
		$this->assertStringNotContainsString( 'https://trailseo.com/', $this->screen( 'opportunities' ) );

		require_once dirname( __DIR__ ) . '/addons/trailseo-ai-visibility-vuela/trailseo-ai-visibility-vuela.php';
		add_filter( 'aivd_integrations', 'aivd_vuela_register' );
		$this->assertStringNotContainsString( 'codigoia.com', $this->screen( 'help' ), 'Off by default.' );
		AIVD_Integrations::save( array( 'vuela' ) );
		$html = $this->screen( 'help' );
		$this->assertStringNotContainsString( AIVD_Links::VIDEO_GUIDE, $html );
		$this->assertStringContainsString( 'href="https://codigoia.com/a/vuelaai" target="_blank" rel="sponsored', $html );
		$this->assertLessThan( strpos( $html, 'https://codigoia.com' ), strpos( $html, 'may receive a commission' ), 'Disclosed before the link.' );
		remove_filter( 'aivd_integrations', 'aivd_vuela_register' );
		$this->assertSame( 0, $this->count_requests() );
	}

	public function test_script_and_style_only_load_where_needed() {
		foreach ( array( 'edit.php', 'plugins.php', 'index.php' ) as $hook ) {
			AIVD_Workspace::assets( $hook );
			$this->assertFalse( wp_script_is( 'aivd-admin', 'enqueued' ), $hook );
		}
		AIVD_Workspace::assets( 'toplevel_page_trailseo-ai-visibility' );
		$this->assertTrue( wp_script_is( 'aivd-admin', 'enqueued' ) );
		wp_dequeue_script( 'aivd-admin' );
		wp_dequeue_style( 'aivd-admin' );
	}
}
