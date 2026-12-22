<?php
/**
 * Reads the saved content of a post without rendering it.
 *
 * @package AIVisibilityDashboard
 */

defined( 'ABSPATH' ) || exit;

/**
 * Turns the stored content (block editor, Kadence or classic editor) into
 * plain facts: headings, paragraphs, lists, links, images and media.
 *
 * Nothing is executed: no shortcode, no dynamic block, no filter of
 * "the_content" and no request. Whatever only exists once the page is rendered
 * is reported as "opaque", so the audit can say it could not check it.
 */
class AIVD_Content {

	/**
	 * Blocks without saved HTML that hold nothing an audit would look for.
	 */
	const HARMLESS_BLOCKS = array( 'core/more', 'core/nextpage', 'core/separator', 'core/spacer', 'core/search', 'core/social-link', 'core/social-links', 'core/navigation', 'core/navigation-link', 'core/loginout', 'core/post-comments-form', 'core/comments', 'core/latest-comments', 'core/post-date', 'core/post-author', 'core/post-author-name', 'core/post-terms' );

	/**
	 * Elements that start a new line of text.
	 */
	const BLOCK_TAGS = array( 'address', 'article', 'aside', 'blockquote', 'br', 'dd', 'div', 'dl', 'dt', 'figcaption', 'figure', 'footer', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'hr', 'li', 'main', 'ol', 'p', 'pre', 'section', 'table', 'tbody', 'td', 'th', 'thead', 'tr', 'ul' );

	/**
	 * Elements whose content is not part of the article.
	 */
	const SKIPPED_TAGS = array( 'script', 'style', 'template', 'noscript', 'nav', 'head', 'title' );

	/**
	 * Hosts whose addresses are video or audio.
	 */
	const MEDIA_HOSTS = '#^(?:https?:)?//(?:[a-z0-9-]+\.)*(?:youtube\.com|youtube-nocookie\.com|youtu\.be|vimeo\.com|dailymotion\.com|dai\.ly|wistia\.(?:com|net)|videopress\.com|tiktok\.com|twitch\.tv|loom\.com|spotify\.com|soundcloud\.com|ivoox\.com|podcasts\.apple\.com|bunny\.net|mediadelivery\.net)/#i';

	/**
	 * Facts being collected.
	 *
	 * @var array
	 */
	private $facts;

	/**
	 * Visible text being collected.
	 *
	 * @var string
	 */
	private $text = '';

	/**
	 * Addresses of the post itself, normalised.
	 *
	 * @var string[]
	 */
	private $own_urls;

	/**
	 * Reads a post.
	 *
	 * @param WP_Post $post Post.
	 * @return array {
	 *     @type bool     $readable       False when the server cannot parse HTML.
	 *     @type string   $text           Visible text, one line per block.
	 *     @type int      $words          Words in it.
	 *     @type array    $headings       List of [ level, text ].
	 *     @type array    $sections       List of [ title, level, paragraphs, items ]; the first one is what comes before any heading (title '').
	 *     @type string[] $steps          Items of numbered lists.
	 *     @type int      $internal_links Links to other pages of this site.
	 *     @type int      $external_links Links to other sites.
	 *     @type array    $images         List of [ alt ] for images served by this site.
	 *     @type int      $media          Videos and audios found.
	 *     @type string[] $opaque         Blocks and shortcodes that only exist when rendered.
	 *     @type bool     $opaque_first   Whether one of them comes before the first paragraph.
	 * }
	 */
	public static function read( WP_Post $post ) {
		$reader = new self( $post );
		return $reader->facts;
	}

	/**
	 * Fingerprint of the content an audit depends on.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function fingerprint( WP_Post $post ) {
		return md5( str_replace( "\r\n", "\n", trim( $post->post_content ) ) );
	}

	/**
	 * Number of words. Languages written without spaces are not split.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	public static function count_words( $text ) {
		return (int) preg_match_all( '/[\p{L}\p{N}]+(?:[\'’.,\-][\p{L}\p{N}]+)*/u', (string) $text );
	}

	/**
	 * Constructor: does the reading.
	 *
	 * @param WP_Post $post Post.
	 */
	private function __construct( WP_Post $post ) {
		$this->facts = array(
			'readable'       => class_exists( 'DOMDocument' ),
			'text'           => '',
			'words'          => 0,
			'headings'       => array(),
			'sections'       => array( self::section( '', 0 ) ),
			'steps'          => array(),
			'internal_links' => 0,
			'external_links' => 0,
			'images'         => array(),
			'media'          => 0,
			'opaque'         => array(),
			'opaque_first'   => false,
		);
		if ( ! $this->facts['readable'] ) {
			return;
		}

		$this->own_urls = array(
			self::normalize_url( (string) get_permalink( $post ) ),
			self::normalize_url( home_url( '/?p=' . $post->ID ) ),
			self::normalize_url( home_url( '/?page_id=' . $post->ID ) ),
		);

		$html = has_blocks( $post->post_content )
			? $this->flatten( parse_blocks( $post->post_content ) )
			: $this->classic( $post->post_content );

		if ( '' !== trim( $html ) ) {
			$document = new DOMDocument();
			$previous = libxml_use_internal_errors( true );
			$document->loadHTML( '<?xml encoding="utf-8"?><html><body>' . $html . '</body></html>', LIBXML_NONET );
			libxml_clear_errors();
			libxml_use_internal_errors( $previous );
			$this->walk( $document );
		}

		$text                  = preg_replace( array( '/[ \t\x{00A0}]+/u', '/\s*\n\s*/u' ), array( ' ', "\n" ), $this->text );
		$this->facts['text']   = trim( (string) $text );
		$this->facts['words']  = self::count_words( $this->facts['text'] );
		$this->facts['opaque'] = array_slice( array_values( array_unique( $this->facts['opaque'] ) ), 0, 5 );
	}

	/**
	 * Saved HTML of a list of blocks, at any depth.
	 *
	 * @param array $blocks Parsed blocks.
	 * @return string
	 */
	private function flatten( array $blocks ) {
		$html = '';
		foreach ( $blocks as $block ) {
			$name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';

			if ( '' === $name || 'core/freeform' === $name ) {
				$html .= $this->classic( (string) $block['innerHTML'] );
				continue;
			}
			if ( empty( $block['innerBlocks'] ) && '' === trim( (string) $block['innerHTML'] ) ) {
				if ( ! in_array( $name, self::HARMLESS_BLOCKS, true ) ) {
					$html .= self::opaque( $name );
				}
				continue;
			}

			$index = 0;
			foreach ( (array) $block['innerContent'] as $chunk ) {
				if ( is_string( $chunk ) ) {
					$html .= $this->shortcodes( $chunk );
				} elseif ( isset( $block['innerBlocks'][ $index ] ) ) {
					$html .= $this->flatten( array( $block['innerBlocks'][ $index ] ) );
					++$index;
				}
			}
		}
		return $html;
	}

	/**
	 * Classic editor content, which stores paragraphs as blank lines.
	 *
	 * @param string $content Content.
	 * @return string
	 */
	private function classic( $content ) {
		return '' === trim( $content ) ? '' : wpautop( $this->shortcodes( $content ) );
	}

	/**
	 * Replaces shortcodes by a mark, without running them. The text an
	 * enclosing shortcode wraps is kept, since it is saved in the post.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private function shortcodes( $html ) {
		if ( false === strpos( $html, '[' ) ) {
			return $html;
		}
		return (string) preg_replace_callback(
			'/(?<!\[)\[(\/?)([a-zA-Z][\w-]*)((?:\s+[^\[\]<>]*)?)\/?\](?!\])/',
			static function ( $m ) use ( $html ) {
				$tag     = $m[2];
				$has_end = false !== strpos( $html, '[/' . $tag . ']' );
				// Some plugins register their shortcodes on the front end only.
				$is_shortcode = shortcode_exists( $tag ) || $has_end || preg_match( '/\s[\w-]+=["\']/', $m[3] );
				if ( ! $is_shortcode ) {
					return $m[0];
				}
				if ( '/' === $m[1] || in_array( $tag, array( 'caption', 'wp_caption', 'embed' ), true ) ) {
					return '';
				}
				if ( in_array( $tag, array( 'video', 'audio', 'playlist' ), true ) ) {
					return '<aivd-media></aivd-media>';
				}
				if ( 'gallery' === $tag && preg_match( '/\bids=["\']([\d,\s]+)["\']/', $m[3], $ids ) ) {
					return str_repeat( '<aivd-image></aivd-image>', min( 100, count( wp_parse_id_list( $ids[1] ) ) ) );
				}
				return self::opaque( '[' . $tag . ']' );
			},
			$html
		);
	}

	/**
	 * Mark left where something only exists once rendered.
	 *
	 * @param string $name Block or shortcode.
	 * @return string
	 */
	private static function opaque( $name ) {
		return '<aivd-opaque data-name="' . esc_attr( $name ) . '"></aivd-opaque>';
	}

	/**
	 * Empty section.
	 *
	 * @param string $title Heading.
	 * @param int    $level Heading level.
	 * @return array
	 */
	private static function section( $title, $level ) {
		return array(
			'title'      => $title,
			'level'      => $level,
			'paragraphs' => array(),
			'items'      => array(),
		);
	}

	/**
	 * Walks the document in reading order.
	 *
	 * @param DOMNode $parent_node Node.
	 */
	private function walk( DOMNode $parent_node ) {
		foreach ( $parent_node->childNodes as $node ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName -- DOM API.
			if ( $node instanceof DOMText ) {
				$this->add_text( (string) $node->nodeValue ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName -- DOM API.
				continue;
			}
			if ( ! $node instanceof DOMElement ) {
				continue;
			}
			$tag = strtolower( $node->tagName ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName -- DOM API.
			if ( in_array( $tag, self::SKIPPED_TAGS, true ) || $node->hasAttribute( 'hidden' ) || 'navigation' === $node->getAttribute( 'role' ) ) {
				continue;
			}

			$this->collect( $tag, $node );

			$is_block = in_array( $tag, self::BLOCK_TAGS, true );
			if ( $is_block ) {
				$this->text .= "\n";
			}
			$this->walk( $node );
			if ( $is_block ) {
				$this->text .= "\n";
			}
		}
	}

	/**
	 * Visible text. An address alone on its line is an embed, not text.
	 *
	 * @param string $text Text.
	 */
	private function add_text( $text ) {
		if ( preg_match( '#^\s*https?://\S+\s*$#i', $text ) ) {
			if ( preg_match( self::MEDIA_HOSTS, trim( $text ) ) ) {
				++$this->facts['media'];
			}
			return;
		}
		$this->text .= $text;
	}

	/**
	 * Notes what an element contributes.
	 *
	 * @param string     $tag  Tag name.
	 * @param DOMElement $node Element.
	 */
	private function collect( $tag, DOMElement $node ) {
		$last = count( $this->facts['sections'] ) - 1;
		switch ( $tag ) {
			case 'h1':
			case 'h2':
			case 'h3':
			case 'h4':
			case 'h5':
			case 'h6':
				$text = self::plain( $node );
				if ( '' !== $text ) {
					$level                     = (int) $tag[1];
					$this->facts['headings'][] = array( $level, $text );
					$this->facts['sections'][] = self::section( $text, $level );
				}
				break;

			case 'p':
				$text = self::plain( $node );
				if ( self::count_words( $text ) > 0 && ! preg_match( '#^https?://\S+$#i', $text ) ) {
					$this->facts['sections'][ $last ]['paragraphs'][] = $text;
				}
				break;

			case 'li':
				$text = self::plain( $node );
				if ( '' !== $text ) {
					$this->facts['sections'][ $last ]['items'][] = $text;
					if ( $node->parentNode instanceof DOMElement && 'ol' === strtolower( $node->parentNode->tagName ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName -- DOM API.
						$this->facts['steps'][] = $text;
					}
				}
				break;

			case 'a':
				$this->collect_link( $node );
				break;

			case 'img':
				$source = $node->getAttribute( 'data-src' );
				$source = '' !== $source ? $source : $node->getAttribute( 'src' );
				if ( '' !== $source && 0 !== strpos( $source, 'data:' ) && self::is_internal( $source, false ) ) {
					$this->facts['images'][] = array( 'alt' => trim( $node->getAttribute( 'alt' ) ) );
				}
				break;

			case 'aivd-image':
				$this->facts['images'][] = array( 'alt' => '' );
				break;

			case 'video':
			case 'audio':
			case 'aivd-media':
				++$this->facts['media'];
				break;

			case 'iframe':
			case 'embed':
			case 'object':
				foreach ( array( 'src', 'data-src', 'data-lazy-src', 'data' ) as $attribute ) {
					if ( preg_match( self::MEDIA_HOSTS, $node->getAttribute( $attribute ) ) ) {
						++$this->facts['media'];
						break;
					}
				}
				break;

			case 'aivd-opaque':
				$this->facts['opaque'][] = $node->getAttribute( 'data-name' );
				if ( 1 === count( $this->facts['sections'] ) && empty( $this->facts['sections'][0]['paragraphs'] ) ) {
					$this->facts['opaque_first'] = true;
				}
				break;
		}
	}

	/**
	 * Classifies a link. Empty anchors, jumps within the page, files and links
	 * to the post itself do not count.
	 *
	 * @param DOMElement $node Link.
	 */
	private function collect_link( DOMElement $node ) {
		$href = trim( $node->getAttribute( 'href' ) );
		if ( '' === $href || '#' === $href[0] || ( '' === self::plain( $node ) && 0 === $node->getElementsByTagName( 'img' )->length ) ) {
			return;
		}
		$scheme = wp_parse_url( $href, PHP_URL_SCHEME );
		if ( $scheme && ! in_array( strtolower( $scheme ), array( 'http', 'https' ), true ) ) {
			return;
		}
		if ( ! self::is_internal( $href, true ) ) {
			if ( wp_parse_url( $href, PHP_URL_HOST ) ) {
				++$this->facts['external_links'];
			}
			return;
		}
		$path = (string) wp_parse_url( $href, PHP_URL_PATH );
		if ( preg_match( '/\.(?:jpe?g|png|gif|webp|avif|svg)$/i', $path ) || false !== strpos( $path, '/wp-admin/' ) ) {
			return;
		}
		if ( ! in_array( self::normalize_url( $href ), $this->own_urls, true ) ) {
			++$this->facts['internal_links'];
		}
	}

	/**
	 * Text of an element on one line.
	 *
	 * @param DOMElement $node Element.
	 * @return string
	 */
	private static function plain( DOMElement $node ) {
		return trim( (string) preg_replace( '/[\s\x{00A0}]+/u', ' ', (string) $node->textContent ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName -- DOM API.
	}

	/**
	 * Whether an address belongs to this site.
	 *
	 * @param string $url        Address, absolute or relative.
	 * @param bool   $match_path Also require the path of the site, which tells apart the sites of a network in folders.
	 * @return bool
	 */
	private static function is_internal( $url, $match_path ) {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( ! $host ) {
			return true;
		}
		if ( self::bare_host( $host ) !== self::bare_host( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
			return false;
		}
		$base = trailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
		return ! $match_path || 0 === strpos( trailingslashit( (string) wp_parse_url( $url, PHP_URL_PATH ) ), $base );
	}

	/**
	 * Host in lowercase without "www.".
	 *
	 * @param string $host Host.
	 * @return string
	 */
	private static function bare_host( $host ) {
		$host = strtolower( $host );
		return 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host;
	}

	/**
	 * Path and query of an address of this site, to compare two of them.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	private static function normalize_url( $url ) {
		$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
		return untrailingslashit( rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) ) ) . ( '' !== $query ? '?' . $query : '' );
	}
}
