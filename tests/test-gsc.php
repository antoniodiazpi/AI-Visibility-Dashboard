<?php
/**
 * Import of the Generative AI report of Search Console.
 *
 * @package AIVisibilityDashboard
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, WordPress.WP.AlternativeFunctions -- Test code with local files.

/**
 * AIVD_Gsc_File, AIVD_Gsc and AIVD_Gsc_Screen.
 */
class Test_AIVD_Gsc extends AIVD_Local_Test_Case {

	/**
	 * Files to delete.
	 *
	 * @var string[]
	 */
	private $files = array();

	public function set_up() {
		parent::set_up();
		$this->set_permalink_structure( '/%postname%/' );
	}

	public function tear_down() {
		array_map( 'unlink', $this->files );
		$this->files = array();
		parent::tear_down();
	}

	/**
	 * Writes a file.
	 *
	 * @param string $bytes Content.
	 * @return string Path.
	 */
	private function file( $bytes ) {
		$path          = tempnam( sys_get_temp_dir(), 'aivd' );
		$this->files[] = $path;
		file_put_contents( $path, $bytes );
		return $path;
	}

	/**
	 * Writes a zip.
	 *
	 * @param array $entries Content by name.
	 * @return string Path.
	 */
	private function zip( array $entries ) {
		$path = $this->file( '' );
		$zip  = new ZipArchive();
		$zip->open( $path, ZipArchive::OVERWRITE );
		foreach ( $entries as $name => $bytes ) {
			$zip->addFromString( $name, $bytes );
		}
		$zip->close();
		return $path;
	}

	/**
	 * Excel file with the structure Search Console gives it.
	 *
	 * @param array $tables Tables of texts and numbers.
	 * @return string Path.
	 */
	private function xlsx( array $tables ) {
		$ns      = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"';
		$strings = array();
		$entries = array();
		foreach ( $tables as $t => $rows ) {
			$xml = '';
			foreach ( $rows as $r => $row ) {
				$xml .= '<row r="' . ( $r + 1 ) . '">';
				foreach ( $row as $c => $value ) {
					$ref = chr( 65 + $c ) . ( $r + 1 );
					if ( is_string( $value ) ) {
						$strings[] = '<si><t>' . esc_xml( $value ) . '</t></si>';
						$xml      .= '<c r="' . $ref . '" t="s"><v>' . ( count( $strings ) - 1 ) . '</v></c>';
					} elseif ( null !== $value ) {
						$xml .= '<c r="' . $ref . '" t="n"><v>' . number_format( $value, 1, '.', '' ) . '</v></c>';
					}
				}
				$xml .= '</row>';
			}
			$entries[ 'xl/worksheets/sheet' . ( $t + 1 ) . '.xml' ] = '<?xml version="1.0"?><worksheet ' . $ns . '><sheetData>' . $xml . '</sheetData></worksheet>';
		}
		$entries['xl/sharedStrings.xml'] = '<?xml version="1.0"?><sst ' . $ns . '>' . implode( '', $strings ) . '</sst>';
		return $this->zip( $entries );
	}

	/**
	 * CSV of pages.
	 *
	 * @param array $pages Impressions, or [ clicks, impressions ], by address.
	 * @return string Path.
	 */
	private function pages( array $pages ) {
		$csv = "Top pages,Clicks,Impressions,CTR\n";
		foreach ( $pages as $url => $figures ) {
			$figures = (array) $figures;
			$clicks  = count( $figures ) > 1 ? array_shift( $figures ) : 0;
			$csv    .= '"' . $url . '",' . $clicks . ',' . $figures[0] . ",0%\n";
		}
		return $this->file( $csv );
	}

	private function screen( array $args = array() ) {
		$_GET = array( 'tab' => 'google' ) + $args;
		return self::output( array( 'AIVD_Workspace', 'render' ) );
	}

	public function test_reads_the_excel_file_in_any_language() {
		$data = AIVD_Gsc_File::read(
			$this->xlsx(
				array(
					array( array( 'Fecha', 'Clics', 'Impresiones', 'CTR' ), array( '2026-09-22', 0, 0, '' ), array( '2026-12-20', 0, 3, 0 ) ),
					array( array( 'Páginas principales', 'Clics', 'Impresiones', 'CTR' ), array( 'https://example.org/a/', 0, 56, 0 ), array( 'https://example.org/b/?x=1&y=2', null, 7, 0 ) ),
					array( array( 'País', 'Clics', 'Impresiones', 'CTR' ), array( 'España', 0, 52, 0 ) ),
					array( array( 'Filtrar', 'Valor' ), array( 'Fecha', 'Últimos 3 meses' ) ),
				)
			),
			'https___example.org_-Performance-on-Search-Generative-AI-Features-2026-12-23.xlsx'
		);
		$this->assertSame(
			array(
				'pages'   => array( array( 'https://example.org/a/', 0, 56 ), array( 'https://example.org/b/?x=1&y=2', 0, 7 ) ),
				'from'    => '2026-09-22',
				'to'      => '2026-12-20',
				'filters' => array( array( 'Fecha', 'Últimos 3 meses' ) ),
			),
			$data
		);
	}

	public function test_reads_csv_alone_or_zipped() {
		$pages    = "\xEF\xBB\xBFSeiten;Klicks;Impressionen;CTR\r\nhttps://example.org/ñ/;1;1.234;0,1 %\r\nhttps://example.org/b/;~;5;0 %\r\n";
		$expected = array( array( 'https://example.org/ñ/', 1, 1234 ), array( 'https://example.org/b/', 0, 5 ) );
		$this->assertSame( $expected, AIVD_Gsc_File::read( $this->file( $pages ) )['pages'] );
		$data = AIVD_Gsc_File::read(
			$this->zip(
				array(
					'Seiten.csv'   => $pages,
					'Diagramm.csv' => "Datum,Klicks,Impressionen,CTR\n2026-12-01,0,1,0%\n",
				)
			)
		);
		$this->assertSame( $expected, $data['pages'] );
		$this->assertSame( '2026-12-01', $data['to'] );
	}

	/**
	 * Files that must be refused.
	 *
	 * @dataProvider wrong_files
	 * @param string $bytes Content.
	 * @param string $name  Name.
	 * @param string $code  Error.
	 */
	public function test_refuses_other_files( $bytes, $name, $code ) {
		$error = AIVD_Gsc_File::read( $this->file( $bytes ), $name );
		$this->assertWPError( $error );
		$this->assertSame( $code, $error->get_error_code() );
	}

	public function wrong_files() {
		$good = "Page,Clicks,Impressions,CTR\nhttps://example.org/,0,5,0%\n";
		return array(
			'empty'         => array( '', 'a.csv', 'aivd_size' ),
			'too large'     => array( str_repeat( 'a', AIVD_Gsc_File::MAX_BYTES + 1 ), 'a.csv', 'aivd_size' ),
			'with position' => array( "Page,Clicks,Impressions,CTR,Position\nhttps://example.org/,0,5,0%,3\n", 'a.csv', 'aivd_report' ),
			'comparison'    => array( "Page,C1,C2,I1,I2,R1,R2\nhttps://example.org/,0,5,0,1,0%,0%\n", 'a.csv', 'aivd_report' ),
			'other report'  => array( $good, 'https___example.org_-Performance-on-Discover-2026-12-23.csv', 'aivd_report' ),
			'only queries'  => array( "Query,Clicks,Impressions,CTR\nseo,0,5,0%\n", 'a.csv', 'aivd_unreadable' ),
			'not a number'  => array( "Page,Clicks,Impressions,CTR\nhttps://example.org/,a,b,c\n", 'a.csv', 'aivd_unreadable' ),
			'more clicks'   => array( "Page,Impressions,Clicks,CTR\nhttps://example.org/,9,1,0%\n", 'a.csv', 'aivd_unreadable' ),
			'broken zip'    => array( "PK\x03\x04nothing", 'a.xlsx', 'aivd_unreadable' ),
			'binary'        => array( "\xFF\xD8\xFF\xE0\0\0", 'a.jpg', 'aivd_unreadable' ),
		);
	}

	public function test_refuses_entities_and_huge_entries() {
		$sheet = '<!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row><c t="inlineStr"><is><t>Page</t></is></c></row><row><c t="inlineStr"><is><t>https://example.org/&e;</t></is></c></row></sheetData></worksheet>';
		foreach ( array( $sheet, mb_convert_encoding( '<?xml version="1.0" encoding="UTF-16BE"?>' . $sheet, 'UTF-16BE', 'UTF-8' ), str_repeat( ' ', AIVD_Gsc_File::MAX_ENTRY_BYTES + 1 ) ) as $xml ) {
			$this->assertWPError( AIVD_Gsc_File::read( $this->zip( array( 'xl/worksheets/sheet1.xml' => $xml ) ) ) );
		}
	}

	public function test_matches_addresses_with_posts() {
		$page     = $this->make_post(
			'<p>Hola</p>',
			array(
				'post_type' => 'page',
				'post_name' => 'contacto',
			)
		);
		$child    = $this->make_post(
			'<p>Hola</p>',
			array(
				'post_type'   => 'page',
				'post_name'   => 'soria',
				'post_parent' => $page->ID,
			)
		);
		$cyrillic = $this->make_post( '<p>Hola</p>', array( 'post_name' => 'привет' ) );
		$draft    = $this->make_post(
			'<p>Hola</p>',
			array(
				'post_name'   => 'borrador',
				'post_status' => 'draft',
			)
		);
		$home     = home_url();
		$www      = str_replace( '://', '://www.', $home );

		$data = AIVD_Gsc::import(
			$this->pages(
				array(
					$home . '/contacto/?servicio=seo&ciudad=soria' => 3,
					$www . '/contacto/?servicio=seo' => 4,
					$home . '/contacto/soria/'       => 20,
					$home . '/%D0%BF%D1%80%D0%B8%D0%B2%D0%B5%D1%82/' => 5,
					$home . '/borrador/'             => 2,
					$home . '/'                      => 9,
					'https://otra.example/x/'        => 99,
				)
			)
		);
		$this->assertSame( 1, $data['others'] );
		$this->assertSame(
			array(
				array( $child->ID, 0, 20, 1 ),
				array( 0, 0, 9, 1 ),
				array( $page->ID, 0, 7, 2 ),
				array( $cyrillic->ID, 0, 5, 1 ),
				array( 0, 0, 2, 1 ),
			),
			array_map(
				static function ( $row ) {
					return array_slice( $row, 1 );
				},
				$data['pages']
			)
		);
		$this->assertNotContains( $draft->ID, array_column( $data['pages'], 1 ) );

		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $page->ID );
		$this->assertSame( $page->ID, AIVD_Gsc::import( $this->pages( array( $home => 9 ) ) )['pages'][0][1] );
	}

	public function test_finds_posts_whose_address_a_plugin_changed() {
		$post   = $this->make_post( '<p>Olá</p>', array( 'post_name' => 'precos' ) );
		$filter = static function ( $link ) {
			return str_replace( '/precos/', '/pt/precos/', $link );
		};
		add_filter( 'post_link', $filter );
		$data = AIVD_Gsc::import(
			$this->pages(
				array(
					home_url( '/pt/precos/' ) => 6,
					home_url( '/fr/precos/' ) => 5,
				)
			)
		);
		remove_filter( 'post_link', $filter );
		$this->assertSame( array( $post->ID, 0 ), array_column( $data['pages'], 1 ) );
	}

	public function test_a_file_of_another_site_keeps_the_previous_import() {
		AIVD_Gsc::import( $this->pages( array( home_url( '/a/' ) => 5 ) ) );
		$before = AIVD_Gsc::data();
		$other  = $this->pages( array( 'https://otra.example/x/' => 9 ) );
		$error  = AIVD_Gsc::import( $other );
		$this->assertSame( 'aivd_site', $error->get_error_code() );
		$this->assertStringContainsString( 'otra.example', $error->get_error_message() );
		$this->assertSame( $before, AIVD_Gsc::data() );

		$hosts = static function () {
			return array( 'www.otra.example' );
		};
		add_filter( 'aivd_gsc_hosts', $hosts );
		$this->assertIsArray( AIVD_Gsc::import( $other ) );
		remove_filter( 'aivd_gsc_hosts', $hosts );
	}

	public function test_suggestions_depend_on_the_content() {
		$idea = function ( $content ) {
			return AIVD_Gsc::suggest( $this->make_post( $content ) );
		};
		$this->assertSame( 'template', $idea( '<ol><li>Uno</li><li>Dos</li><li>Tres 40 %</li></ol>' )['id'] );
		$this->assertStringContainsString( '40 %', $idea( '<p>Ahorra un 40 % al año.</p>' )['text'] );
		$this->assertSame( 'example', $idea( '<p>Hola.</p>' )['id'] );
		$this->assertSame( '', $idea( '<p>Hola.</p>' )['video'] );
		$this->assertNotSame( '', $idea( '<h2>A</h2><p>a</p><h2>B</h2><p>b</p><h2>C</h2><p>c</p>' )['video'] );

		$privacy = $this->make_post( '<p>40 %</p>', array( 'post_type' => 'page' ) );
		update_option( 'wp_page_for_privacy_policy', $privacy->ID );
		$this->assertSame( 'none', AIVD_Gsc::suggest( $privacy )['id'] );
	}

	public function test_screen_lists_pages_without_clicks_and_warns_about_little_data() {
		$this->assertStringContainsString( 'type="file"', $this->screen() );
		$this->make_post(
			'<p>Hola</p>',
			array(
				'post_title' => 'Muy <b>vista</b>',
				'post_name'  => 'vista',
			)
		);
		$this->make_post(
			'<p>Hola</p>',
			array(
				'post_title' => 'Con clics',
				'post_name'  => 'clics',
			)
		);
		$pages = array(
			home_url( '/vista/' )          => 299,
			home_url( '/clics/' )          => array( 2, 900 ),
			home_url( '/etiqueta/<b>x/' )  => 4,
			home_url( '/nunca-mostrada/' ) => 0,
		);
		AIVD_Gsc::import( $this->pages( $pages ) );
		$html = $this->screen();
		$this->assertStringContainsString( '2 of the 4 pages shown', $html );
		$this->assertStringContainsString( 'too little data', $html );
		$this->assertStringContainsString( 'Muy vista', $html );
		$this->assertStringNotContainsString( 'Con clics', $html );
		$this->assertStringNotContainsString( 'nunca-mostrada', $html );
		$this->assertStringNotContainsString( '<b>', $html );
		$this->assertStringNotContainsString( 'Little data', $html );

		$pages[ home_url( '/vista/' ) ] = 300;
		AIVD_Gsc::import( $this->pages( $pages ) );
		$html = $this->screen();
		$this->assertStringNotContainsString( 'too little data', $html );
		$this->assertSame( 1, substr_count( $html, 'Little data' ) );
		$this->assertSame( 0, $this->count_requests() );
	}

	public function test_list_is_split_in_pages() {
		$pages = array();
		for ( $i = 1; $i <= 21; $i++ ) {
			$pages[ home_url( "/n$i/" ) ] = 100 - $i;
		}
		AIVD_Gsc::import( $this->pages( $pages ) );
		$this->assertStringContainsString( 'pagenum=2', $this->screen() );
		$html = $this->screen( array( 'pagenum' => '2' ) );
		$this->assertStringContainsString( '/n21/', $html );
		$this->assertStringNotContainsString( '/n20/', $html );
		$this->assertStringNotContainsString( 'pagenum=3', $html );
	}

	public function test_editors_only_see_what_they_can_edit() {
		$this->make_post(
			'<p>Hola</p>',
			array(
				'post_title' => 'Ajena',
				'post_name'  => 'ajena',
			)
		);
		AIVD_Gsc::import(
			$this->pages(
				array(
					home_url( '/ajena/' )     => 9,
					home_url( '/categoria/' ) => 8,
				)
			)
		);
		$this->assertStringContainsString( '/categoria/', $this->screen() );

		$capability = static function () {
			return 'edit_posts';
		};
		add_filter( 'aivd_widget_capability', $capability );
		$this->act_as( 'author' );
		$html = $this->screen();
		$this->assertStringNotContainsString( 'Ajena', $html );
		$this->assertStringNotContainsString( '/categoria/', $html );
		$this->assertStringNotContainsString( 'type="file"', $html );
		$this->act_as( 'editor' );
		$html = $this->screen();
		$this->assertStringContainsString( 'Ajena', $html );
		$this->assertStringNotContainsString( 'type="file"', $html );

		$this->submit( 'aivd_gsc', array( 'task' => 'delete' ) );
		$this->assert_refused( array( 'AIVD_Gsc_Screen', 'handle' ) );
		$this->assertNotNull( AIVD_Gsc::data() );
		remove_filter( 'aivd_widget_capability', $capability );
	}

	public function test_handler_checks_the_nonce_and_the_upload() {
		AIVD_Gsc::import( $this->pages( array( home_url( '/a/' ) => 5 ) ) );
		$this->submit( '', array( 'task' => 'delete' ) );
		$this->assert_refused( array( 'AIVD_Gsc_Screen', 'handle' ) );

		// A path that PHP did not receive as an upload is never read.
		$_FILES['aivd_file'] = array(
			'tmp_name' => $this->pages( array( home_url( '/otra/' ) => 5 ) ),
			'name'     => 'a.csv',
		);
		$this->submit( 'aivd_gsc', array( 'task' => 'import' ) );
		$this->redirect_of( array( 'AIVD_Gsc_Screen', 'handle' ) );
		$_FILES = array();
		$this->assertStringContainsString( '/a/', AIVD_Gsc::data()['pages'][0][0] );
		$this->assertStringContainsString( 'did not arrive', $this->screen() );

		$this->submit( 'aivd_gsc', array( 'task' => 'delete' ) );
		$this->assertStringContainsString( 'tab=google', $this->redirect_of( array( 'AIVD_Gsc_Screen', 'handle' ) ) );
		$this->assertNull( AIVD_Gsc::data() );
	}
}
