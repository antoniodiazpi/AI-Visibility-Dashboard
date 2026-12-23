<?php
/**
 * Reads the file exported from Search Console.
 *
 * @package AIVisibilityDashboard
 */

defined( 'ABSPATH' ) || exit;

/**
 * Turns the export of the Generative AI report into plain rows. Takes the Excel
 * file, the zip of CSV files or the CSV of pages on its own.
 *
 * Sheet names and headers come in the language of whoever exports them, so
 * tables are recognised by what they hold, never by their names.
 */
class AIVD_Gsc_File {

	/**
	 * Most bytes of the file, and of each file inside it once uncompressed.
	 */
	const MAX_BYTES       = 2097152;
	const MAX_ENTRY_BYTES = 4194304;

	/**
	 * Most sheets, rows and columns read. Search Console exports up to 1,000 pages.
	 */
	const MAX_TABLES  = 10;
	const MAX_ROWS    = 5000;
	const MAX_COLUMNS = 20;

	/**
	 * Reads a file.
	 *
	 * @param string $path Path.
	 * @param string $name Original name.
	 * @return array|WP_Error {
	 *     @type array  $pages   List of [ url, clicks, impressions ].
	 *     @type string $from    First day of the chart (Y-m-d), or ''.
	 *     @type string $to      Last day, or ''.
	 *     @type array  $filters List of [ name, value ], as exported.
	 * }
	 */
	public static function read( $path, $name = '' ) {
		// Search Console names the file after the report, in English in every language.
		if ( preg_match( '/performance-on-/i', $name ) && ! preg_match( '/generative-ai/i', $name ) ) {
			return self::other_report();
		}
		$size = is_readable( $path ) ? (int) filesize( $path ) : 0;
		if ( $size < 1 || $size > self::MAX_BYTES ) {
			return new WP_Error( 'aivd_size', __( 'The file is empty or larger than 2 MB. Export it again from Search Console.', 'trailseo-ai-visibility' ) );
		}

		$bytes = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file just uploaded.
		if ( 0 === strpos( $bytes, "PK\x03\x04" ) ) {
			$tables = self::unzip( $path );
		} else {
			$tables = array( self::csv( $bytes ) );
		}
		return is_wp_error( $tables ) ? $tables : self::interpret( $tables );
	}

	/**
	 * Error for a file that is not the report.
	 *
	 * @return WP_Error
	 */
	private static function other_report() {
		return new WP_Error( 'aivd_report', __( 'This file is from another report, or compares two periods. Open the Generative AI report in Search Console, without comparing, and export it.', 'trailseo-ai-visibility' ) );
	}

	/**
	 * Error for a file that cannot be understood.
	 *
	 * @return WP_Error
	 */
	private static function unreadable() {
		return new WP_Error( 'aivd_unreadable', __( 'No list of pages was found in the file. Upload the Excel or CSV file as Search Console exports it, without changing it.', 'trailseo-ai-visibility' ) );
	}

	/**
	 * Tables of an Excel file or of a zip of CSV files. Nothing is written to disk.
	 *
	 * @param string $path Path.
	 * @return array|WP_Error
	 */
	private static function unzip( $path ) {
		if ( ! class_exists( 'ZipArchive' ) || ! class_exists( 'DOMDocument' ) ) {
			return new WP_Error( 'aivd_zip', __( 'This server cannot open Excel or zip files. Export as CSV, unzip it on your computer and upload only the file with the pages.', 'trailseo-ai-visibility' ) );
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $path ) ) {
			return self::unreadable();
		}

		$sheets  = array();
		$csvs    = array();
		$strings = -1;
		$entries = min( $zip->numFiles, 100 ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Property of PHP.
		for ( $i = 0; $i < $entries; $i++ ) {
			$entry = (string) $zip->getNameIndex( $i );
			if ( 'xl/sharedStrings.xml' === $entry ) {
				$strings = $i;
			} elseif ( preg_match( '#^xl/worksheets/[^/]+\.xml$#', $entry ) ) {
				$sheets[] = $i;
			} elseif ( preg_match( '/\.csv$/i', $entry ) && 0 !== strpos( $entry, '__MACOSX' ) ) {
				$csvs[] = $i;
			}
		}

		$tables = array();
		if ( $sheets ) {
			$shared = $strings >= 0 ? self::strings( self::entry( $zip, $strings ) ) : array();
			foreach ( array_slice( $sheets, 0, self::MAX_TABLES ) as $i ) {
				$tables[] = self::sheet( self::entry( $zip, $i ), $shared );
			}
		} else {
			foreach ( array_slice( $csvs, 0, self::MAX_TABLES ) as $i ) {
				$tables[] = self::csv( self::entry( $zip, $i ) );
			}
		}
		$zip->close();
		return $tables;
	}

	/**
	 * Content of a file in the zip, or '' if it is too large.
	 *
	 * @param ZipArchive $zip   Zip.
	 * @param int        $index Position.
	 * @return string
	 */
	private static function entry( ZipArchive $zip, $index ) {
		// One byte more than allowed is enough to know, whatever size the zip declares.
		$bytes = (string) $zip->getFromIndex( $index, self::MAX_ENTRY_BYTES + 1 );
		return strlen( $bytes ) > self::MAX_ENTRY_BYTES ? '' : $bytes;
	}

	/**
	 * Parses XML without network access, and refuses it if it declares entities.
	 *
	 * @param string $xml XML.
	 * @return DOMDocument|null
	 */
	private static function xml( $xml ) {
		if ( '' === $xml || false !== stripos( $xml, '<!DOCTYPE' ) ) {
			return null;
		}
		$document = new DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$loaded   = $document->loadXML( $xml, LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		return $loaded && null === $document->doctype ? $document : null;
	}

	/**
	 * Shared texts of an Excel file.
	 *
	 * @param string $xml XML.
	 * @return string[]
	 */
	private static function strings( $xml ) {
		$document = self::xml( $xml );
		$strings  = array();
		if ( $document ) {
			foreach ( $document->getElementsByTagNameNS( '*', 'si' ) as $item ) {
				$strings[] = self::text_of( $item );
			}
		}
		return $strings;
	}

	/**
	 * Text of a node.
	 *
	 * @param DOMNode $node Node.
	 * @return string
	 */
	private static function text_of( DOMNode $node ) {
		return trim( $node->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Property of PHP.
	}

	/**
	 * Rows of an Excel sheet.
	 *
	 * @param string   $xml    XML.
	 * @param string[] $shared Shared texts.
	 * @return array
	 */
	private static function sheet( $xml, array $shared ) {
		$document = self::xml( $xml );
		$rows     = array();
		if ( ! $document ) {
			return $rows;
		}
		foreach ( $document->getElementsByTagNameNS( '*', 'row' ) as $line ) {
			$row  = array();
			$next = 0;
			foreach ( $line->getElementsByTagNameNS( '*', 'c' ) as $cell ) {
				// Empty cells may be missing, so the column comes from the reference ("C7").
				$column = $next;
				if ( preg_match( '/^([A-Z]{1,3})\d+$/', $cell->getAttribute( 'r' ), $found ) ) {
					$column = 0;
					foreach ( str_split( $found[1] ) as $letter ) {
						$column = $column * 26 + ord( $letter ) - 64;
					}
					--$column;
				}
				if ( $column >= self::MAX_COLUMNS ) {
					break;
				}
				$value = self::text_of( $cell );
				if ( 's' === $cell->getAttribute( 't' ) ) {
					$value = isset( $shared[ (int) $value ] ) ? $shared[ (int) $value ] : '';
				}
				$row            = array_pad( $row, $column, '' );
				$row[ $column ] = $value;
				$next           = $column + 1;
			}
			$rows[] = $row;
			if ( count( $rows ) > self::MAX_ROWS ) {
				break;
			}
		}
		return $rows;
	}

	/**
	 * Rows of a CSV file.
	 *
	 * @param string $text Text.
	 * @return array
	 */
	private static function csv( $text ) {
		$text = (string) preg_replace( '/^\xEF\xBB\xBF/', '', $text );
		if ( '' === $text || ! mb_check_encoding( $text, 'UTF-8' ) || false !== strpos( $text, "\0" ) ) {
			return array();
		}
		// Search Console uses commas; Excel may have saved it with another separator.
		$first     = (string) strtok( $text, "\r\n" );
		$separator = ',';
		foreach ( array( ';', "\t" ) as $other ) {
			if ( substr_count( $first, $other ) > substr_count( $first, $separator ) ) {
				$separator = $other;
			}
		}
		$rows = array();
		foreach ( (array) preg_split( '/\r\n|\r|\n/', $text, self::MAX_ROWS + 2 ) as $line ) {
			if ( '' !== trim( $line ) && count( $rows ) <= self::MAX_ROWS ) {
				$rows[] = array_map( 'trim', array_slice( str_getcsv( $line, $separator, '"', '\\' ), 0, self::MAX_COLUMNS ) );
			}
		}
		return $rows;
	}

	/**
	 * Finds the pages, the dates and the filters among the tables.
	 *
	 * @param array $tables Tables.
	 * @return array|WP_Error
	 */
	private static function interpret( array $tables ) {
		$data = array(
			'pages'   => array(),
			'from'    => '',
			'to'      => '',
			'filters' => array(),
		);
		foreach ( $tables as $rows ) {
			if ( count( $rows ) < 2 || ! isset( $rows[0][0], $rows[1][0] ) ) {
				continue;
			}
			$width = count( $rows[0] );
			$first = $rows[1][0];
			$body  = array_slice( $rows, 1 );
			if ( preg_match( '#^https?://#i', $first ) ) {
				// Page, clicks, impressions and CTR. Other reports add the position, and comparisons repeat columns.
				if ( $data['pages'] || $width < 3 || $width > 4 ) {
					return self::other_report();
				}
				foreach ( $body as $row ) {
					$clicks      = self::number( isset( $row[1] ) ? $row[1] : '' );
					$impressions = self::number( isset( $row[2] ) ? $row[2] : '' );
					if ( null === $clicks || null === $impressions || $clicks > $impressions || ! preg_match( '#^https?://#i', (string) $row[0] ) ) {
						return self::unreadable();
					}
					$data['pages'][] = array( $row[0], $clicks, $impressions );
				}
			} elseif ( preg_match( '/^\d{4}-\d\d-\d\d$/', $first ) ) {
				$days         = array_filter(
					array_column( $body, 0 ),
					static function ( $day ) {
						return 1 === preg_match( '/^\d{4}-\d\d-\d\d$/', $day );
					}
				);
				$data['from'] = min( $days );
				$data['to']   = max( $days );
			} elseif ( 2 === $width ) {
				foreach ( array_slice( $body, 0, 10 ) as $row ) {
					if ( isset( $row[1] ) && '' !== $row[1] ) {
						$data['filters'][] = array( $row[0], $row[1] );
					}
				}
			}
		}
		return $data['pages'] ? $data : self::unreadable();
	}

	/**
	 * Whole number of a cell. Search Console shows "~" or "-" when there is too
	 * little data, and exports it as zero.
	 *
	 * @param string $value Cell.
	 * @return int|null Null if it is not a number.
	 */
	private static function number( $value ) {
		if ( in_array( $value, array( '', '~', '-' ), true ) ) {
			return 0;
		}
		if ( preg_match( '/^\d{1,3}(?:[.,\s]\d{3})+$/u', $value ) ) {
			return (int) preg_replace( '/\D/', '', $value );
		}
		return is_numeric( $value ) && $value >= 0 && $value < 1e12 ? (int) round( (float) $value ) : null;
	}
}
