<?php
/**
 * Pages that Google's AI shows, from an imported Search Console file.
 *
 * @package AIVisibilityDashboard
 */

defined( 'ABSPATH' ) || exit;

/**
 * Keeps the last import, matches each address with its post and suggests what
 * to add. Never connects to Google or to any other service.
 */
class AIVD_Gsc {

	const OPTION = 'aivd_gsc';

	/**
	 * Most addresses kept, the most shown first.
	 */
	const MAX_PAGES = 1000;

	/**
	 * Impressions from which having no clicks starts to mean something: with n
	 * impressions and no click, the real CTR can still be up to about 3/n (rule
	 * of three, 95 % confidence). With 300, that is 1 %.
	 */
	const ENOUGH = 300;

	/**
	 * Last import.
	 *
	 * @return array|null {
	 *     @type int    $imported Timestamp.
	 *     @type string $from     First day (Y-m-d), or ''.
	 *     @type string $to       Last day, or ''.
	 *     @type array  $filters  List of [ name, value ].
	 *     @type int    $others   Addresses of other sites, left out.
	 *     @type array  $pages    List of [ url, post ID or 0, clicks, impressions, addresses added up ], most shown first.
	 * }
	 */
	public static function data() {
		$data = get_option( self::OPTION );
		return is_array( $data ) && isset( $data['pages'] ) && is_array( $data['pages'] ) ? $data : null;
	}

	/**
	 * Forgets the import.
	 */
	public static function forget() {
		delete_option( self::OPTION );
	}

	/**
	 * Imports a file, in place of the previous one. If it is not valid, the previous one stays.
	 *
	 * @param string $path Path.
	 * @param string $name Original name.
	 * @return array|WP_Error What was stored.
	 */
	public static function import( $path, $name = '' ) {
		$file = AIVD_Gsc_File::read( $path, $name );
		if ( is_wp_error( $file ) ) {
			return $file;
		}

		$rows   = $file['pages'];
		$others = 0;
		$other  = '';
		usort(
			$rows,
			static function ( $a, $b ) {
				return $b[2] <=> $a[2];
			}
		);
		$pages = array();
		foreach ( $rows as $row ) {
			$local = self::local_url( $row[0] );
			if ( '' === $local ) {
				++$others;
				$other = '' === $other ? (string) wp_parse_url( $row[0], PHP_URL_HOST ) : $other;
				continue;
			}
			if ( count( $pages ) >= self::MAX_PAGES ) {
				break;
			}
			$post_id = self::find_post( $local );
			$key     = $post_id ? $post_id : $row[0];
			if ( isset( $pages[ $key ] ) ) {
				// Same post with other parameters, such as /contact/?service=seo.
				$pages[ $key ][2] += $row[1];
				$pages[ $key ][3] += $row[2];
				++$pages[ $key ][4];
			} else {
				$pages[ $key ] = array( esc_url_raw( $row[0] ), $post_id, $row[1], $row[2], 1 );
			}
		}
		if ( ! $pages ) {
			return new WP_Error(
				'aivd_site',
				/* translators: 1: site of the file, 2: this site. */
				sprintf( __( 'The file is about %1$s and this site is %2$s. Export the report of this site.', 'trailseo-ai-visibility' ), $other, (string) wp_parse_url( home_url(), PHP_URL_HOST ) )
			);
		}
		usort(
			$pages,
			static function ( $a, $b ) {
				return $b[3] <=> $a[3];
			}
		);

		$clean = static function ( $text ) {
			return mb_substr( sanitize_text_field( $text ), 0, 150 );
		};
		$data  = array(
			'imported' => time(),
			'from'     => $file['from'],
			'to'       => $file['to'],
			'filters'  => array_map(
				static function ( $filter ) use ( $clean ) {
					return array_map( $clean, $filter );
				},
				$file['filters']
			),
			'others'   => $others,
			'pages'    => $pages,
		);
		update_option( self::OPTION, $data, false );
		return $data;
	}

	/**
	 * Address as this WordPress knows it, or '' if it belongs to another site.
	 *
	 * @param string $url Address in the file.
	 * @return string
	 */
	private static function local_url( $url ) {
		$bare = static function ( $host ) {
			return (string) preg_replace( '/^www\./', '', strtolower( (string) $host ) );
		};
		$home = wp_parse_url( home_url() );
		/**
		 * Filters the other hosts whose addresses count as this site: the public
		 * domain on a test copy, or the domain of each language.
		 *
		 * @param string[] $hosts Hosts, such as 'example.com'.
		 */
		$hosts   = array_map( $bare, (array) apply_filters( 'aivd_gsc_hosts', array() ) );
		$hosts[] = $bare( $home['host'] );

		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! in_array( $bare( $parts['host'] ), $hosts, true ) ) {
			return '';
		}
		$path = isset( $parts['path'] ) ? $parts['path'] : '/';
		$base = isset( $home['path'] ) ? untrailingslashit( $home['path'] ) : '';
		if ( '' !== $base && 0 !== strpos( trailingslashit( $path ), $base . '/' ) ) {
			return '';
		}
		return $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) . $path . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
	}

	/**
	 * Published post at an address.
	 *
	 * @param string $url Address of this site.
	 * @return int 0 if there is none.
	 */
	private static function find_post( $url ) {
		$path = self::path( $url );
		if ( self::path( home_url( '/' ) ) === $path && ! preg_match( '/[?&](?:p|page_id)=\d/', $url ) ) {
			return 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		}
		$post = get_post( url_to_postid( $url ) );
		if ( $post && 'publish' === $post->post_status ) {
			return $post->ID;
		}

		// Plugins that change the addresses, such as those for several languages, may
		// escape WordPress: then the slug finds candidates and the whole address decides.
		$found = get_posts(
			array(
				'name'                   => sanitize_title( basename( $path ) ),
				'post_type'              => array_keys( AIVD_Radar::available_post_types() ),
				'post_status'            => 'publish',
				'posts_per_page'         => 10,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		foreach ( $found as $post ) {
			if ( self::path( (string) get_permalink( $post ) ) === $path ) {
				return $post->ID;
			}
		}
		return 0;
	}

	/**
	 * Path of an address, in a form that can be compared.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	private static function path( $url ) {
		return mb_strtolower( rawurldecode( trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' ) ) );
	}

	/**
	 * Totals of the import.
	 *
	 * @param array $data Import.
	 * @return array { @type int $pages Pages. @type int $silent Pages without clicks. @type int $most Most impressions of a page without clicks. }
	 */
	public static function totals( array $data ) {
		$silent = array_filter( $data['pages'], array( __CLASS__, 'is_silent' ) );
		return array(
			'pages'  => count( $data['pages'] ),
			'silent' => count( $silent ),
			'most'   => $silent ? max( array_column( $silent, 3 ) ) : 0,
		);
	}

	/**
	 * Whether a page was shown and got no clicks.
	 *
	 * @param array $page Page.
	 * @return bool
	 */
	private static function is_silent( array $page ) {
		return 0 === $page[2] && $page[3] > 0;
	}

	/**
	 * Pages shown without clicks that the current user may see: the posts they
	 * can edit and, for administrators, also the addresses without a post.
	 *
	 * @param array $data   Import.
	 * @param int   $offset Pages to skip.
	 * @param int   $limit  Most pages.
	 * @return array { @type array $rows List of [ url, post or null, impressions, addresses ]. @type bool $more Whether there are more. }
	 */
	public static function silent_pages( array $data, $offset, $limit ) {
		$rows  = array();
		$seen  = 0;
		$admin = current_user_can( 'manage_options' );
		foreach ( array_chunk( array_filter( $data['pages'], array( __CLASS__, 'is_silent' ) ), 50 ) as $chunk ) {
			_prime_post_caches( array_filter( array_column( $chunk, 1 ) ), false, false );
			foreach ( $chunk as $page ) {
				$post = $page[1] ? get_post( $page[1] ) : null;
				$post = $post && 'publish' === $post->post_status ? $post : null;
				if ( $post ? ! AIVD_Radar::can_edit( $post->ID ) : ! $admin ) {
					continue;
				}
				if ( ++$seen <= $offset ) {
					continue;
				}
				if ( count( $rows ) === $limit ) {
					return array(
						'rows' => $rows,
						'more' => true,
					);
				}
				$rows[] = array( $page[0], $post, $page[3], $page[4] );
			}
		}
		return array(
			'rows' => $rows,
			'more' => false,
		);
	}

	/**
	 * What could be added to a post so there is a reason to open it. Decided by
	 * fixed rules on the saved content; it promises no clicks.
	 *
	 * @param WP_Post $post Post.
	 * @return array { @type string $id 'template', 'calculator', 'example' or 'none'. @type string $label Name. @type string $text Why and what. @type string $video Reason to add a video, or ''. }
	 */
	public static function suggest( WP_Post $post ) {
		if ( (int) get_option( 'wp_page_for_privacy_policy' ) === $post->ID ) {
			return array(
				'id'    => 'none',
				'label' => '',
				'text'  => __( 'It is your privacy policy: it does not need clicks.', 'trailseo-ai-visibility' ),
				'video' => '',
			);
		}

		$rules = AIVD_Audit::run( $post );
		$steps = count( AIVD_Content::read( $post )['steps'] );
		if ( $steps >= 3 ) {
			$id    = 'template';
			$label = __( 'Template', 'trailseo-ai-visibility' );
			/* translators: %s: number of steps, 3 or more. */
			$text = sprintf( __( 'It has numbered lists with %s steps in all. Add a template or a checklist to download, so readers can follow them.', 'trailseo-ai-visibility' ), number_format_i18n( $steps ) );
		} elseif ( isset( $rules['fuentes']['q'] ) ) {
			$id    = 'calculator';
			$label = __( 'Calculator', 'trailseo-ai-visibility' );
			/* translators: %s: figure found in the text, e.g. "40 %". */
			$text = sprintf( __( 'It gives figures, such as “%s”. If they depend on each case, add a calculator where readers enter their own.', 'trailseo-ai-visibility' ), $rules['fuentes']['q'] );
		} else {
			$id    = 'example';
			$label = __( 'Example of your own', 'trailseo-ai-visibility' );
			$text  = __( 'Add an example with your own data: a real case, a screenshot or a before and after.', 'trailseo-ai-visibility' );
		}
		return array(
			'id'    => $id,
			'label' => $label,
			'text'  => $text,
			'video' => 'offer' === $rules['formato']['s'] ? AIVD_Audit::evidence( $rules['formato'] ) : '',
		);
	}
}
