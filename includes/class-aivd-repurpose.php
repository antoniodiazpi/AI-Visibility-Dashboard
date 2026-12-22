<?php
/**
 * Turns a published post into an editable script or outline.
 *
 * @package AIVisibilityDashboard
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds the text on this server from the title, headings and sentences of the
 * post. Gaps are marked, never filled with invented material. Nothing is sent
 * anywhere, saved or published.
 */
class AIVD_Repurpose {

	/**
	 * Largest text accepted for download, in bytes.
	 */
	const MAX_BYTES = 200000;

	/**
	 * Material of the post.
	 *
	 * @var array
	 */
	private $facts;

	/**
	 * Post.
	 *
	 * @var WP_Post
	 */
	private $post;

	/**
	 * Title as plain text.
	 *
	 * @var string
	 */
	private $title;

	/**
	 * Main ideas: [ title, text ] with text '' when the post gives none.
	 *
	 * @var array
	 */
	private $ideas;

	/**
	 * Audience, goal and tone, '' when not given.
	 *
	 * @var array
	 */
	private $brief;

	/**
	 * Formats on offer.
	 *
	 * @return array
	 */
	public static function formats() {
		return array(
			'vertical'   => __( '30-second vertical video', 'trailseo-ai-visibility' ),
			'explainer'  => __( 'Explainer video', 'trailseo-ai-visibility' ),
			'carousel'   => __( 'Five-slide carousel', 'trailseo-ai-visibility' ),
			'newsletter' => __( 'Newsletter', 'trailseo-ai-visibility' ),
			'social'     => __( 'Social post', 'trailseo-ai-visibility' ),
		);
	}

	/**
	 * Label of the lines that are read aloud in the video scripts.
	 *
	 * @return string
	 */
	public static function voice_label() {
		return __( 'Voice', 'trailseo-ai-visibility' );
	}

	/**
	 * Goals on offer.
	 *
	 * @return array
	 */
	public static function goals() {
		return array(
			'inform' => __( 'Explain the topic', 'trailseo-ai-visibility' ),
			'visit'  => __( 'Bring readers to the full article', 'trailseo-ai-visibility' ),
			'trust'  => __( 'Show experience', 'trailseo-ai-visibility' ),
			'action' => __( 'Encourage readers to contact or subscribe', 'trailseo-ai-visibility' ),
		);
	}

	/**
	 * Tones on offer.
	 *
	 * @return array
	 */
	public static function tones() {
		return array(
			'close'     => __( 'Friendly', 'trailseo-ai-visibility' ),
			'neutral'   => __( 'Neutral', 'trailseo-ai-visibility' ),
			'technical' => __( 'Technical', 'trailseo-ai-visibility' ),
		);
	}

	/**
	 * Builds the whole text.
	 *
	 * @param WP_Post $post   Post. The caller checks that it is public and that the user may edit it.
	 * @param string  $format One of formats().
	 * @param array   $brief  Optional 'audience' (text), 'goal' and 'tone' (keys).
	 * @return string Plain text.
	 */
	public static function build( WP_Post $post, $format, array $brief = array() ) {
		$formats = self::formats();
		if ( ! isset( $formats[ $format ] ) || ! AIVD_Audit::is_eligible( $post ) ) {
			return '';
		}
		$maker = new self( $post, $brief );
		$parts = array(
			array( $formats[ $format ], '"' . $maker->title . '"', (string) get_permalink( $post ) ),
			array_merge( array( self::heading( __( 'Outline', 'trailseo-ai-visibility' ) ) ), $maker->$format() ),
			$maker->instructions( $formats[ $format ] ),
			$maker->checks(),
		);
		return implode(
			"\n\n",
			array_map(
				static function ( $lines ) {
					return implode( "\n", $lines );
				},
				$parts
			)
		) . "\n";
	}

	/**
	 * Name of the downloaded file.
	 *
	 * @param WP_Post $post   Post.
	 * @param string  $format Format.
	 * @return string
	 */
	public static function filename( WP_Post $post, $format ) {
		$slug = sanitize_title( remove_accents( urldecode( $post->post_name ) ) );
		if ( '' === $slug || false !== strpos( $slug, '%' ) ) {
			$slug = 'post-' . $post->ID;
		}
		return substr( $slug, 0, 80 ) . '-' . sanitize_key( $format ) . '.txt';
	}

	/**
	 * Constructor.
	 *
	 * @param WP_Post $post  Post.
	 * @param array   $brief Audience, goal and tone.
	 */
	private function __construct( WP_Post $post, array $brief ) {
		$goals = self::goals();
		$tones = self::tones();

		$this->post  = $post;
		$this->facts = AIVD_Content::read( $post );
		$this->title = self::title( $post );
		$this->brief = array(
			'audience' => isset( $brief['audience'] ) ? self::line( $brief['audience'] ) : '',
			'goal'     => isset( $brief['goal'], $goals[ $brief['goal'] ] ) ? $brief['goal'] : 'inform',
			'tone'     => isset( $brief['tone'], $tones[ $brief['tone'] ] ) ? $brief['tone'] : 'close',
		);
		$this->ideas = $this->find_ideas();
	}

	/**
	 * Title of a post as plain text.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function title( WP_Post $post ) {
		$title = self::line( html_entity_decode( wp_strip_all_tags( $post->post_title ), ENT_QUOTES, 'UTF-8' ) );
		return '' !== $title ? $title : __( '(no title)', 'trailseo-ai-visibility' );
	}

	/**
	 * Picks the ideas of the post: its sections or, if it has fewer than three,
	 * also its steps and paragraphs.
	 *
	 * @return array
	 */
	private function find_ideas() {
		$ideas = array();
		foreach ( $this->facts['sections'] as $i => $section ) {
			if ( 0 === $i || '' === $section['title'] || $section['level'] > 3 ) {
				continue;
			}
			$text = '';
			if ( $section['paragraphs'] ) {
				$text = self::sentence( $section['paragraphs'][0] );
			} elseif ( $section['items'] ) {
				$text = implode( '; ', array_map( array( __CLASS__, 'short_item' ), array_slice( $section['items'], 0, 3 ) ) );
			} elseif ( 2 === $section['level'] && isset( $this->facts['sections'][ $i + 1 ] ) && $this->facts['sections'][ $i + 1 ]['level'] > 2 ) {
				// Only introduces its subsections, which follow on their own.
				continue;
			}
			$ideas[] = array( $section['title'], $text );
		}
		if ( count( $ideas ) >= 3 ) {
			return $ideas;
		}

		foreach ( $this->facts['steps'] as $step ) {
			$ideas[] = array( self::shorten( $step, 14 ), self::sentence( $step ) );
		}
		if ( count( $ideas ) >= 3 ) {
			return $ideas;
		}

		// No sections to speak of: the paragraphs after the first one, which is the opening.
		$paragraphs = array();
		foreach ( $this->facts['sections'] as $section ) {
			$paragraphs = array_merge( $paragraphs, $section['paragraphs'] );
		}
		$seen = wp_list_pluck( $ideas, 1 );
		foreach ( array_slice( $paragraphs, 1 ) as $paragraph ) {
			$sentence = self::sentence( $paragraph );
			if ( ! in_array( $sentence, $seen, true ) ) {
				$ideas[] = array( self::shorten( $paragraph, 8 ), $sentence );
			}
		}
		return $ideas;
	}

	/**
	 * A number of ideas spread over the whole post, with marked gaps if there are fewer.
	 *
	 * @param int $count Ideas wanted.
	 * @return array
	 */
	private function ideas( $count ) {
		$total = count( $this->ideas );
		$out   = array();
		for ( $i = 0; $i < $count; $i++ ) {
			if ( $total >= $count ) {
				$idea = $this->ideas[ (int) floor( $i * $total / $count ) ];
			} else {
				$idea = isset( $this->ideas[ $i ] ) ? $this->ideas[ $i ] : array( self::gap( __( 'the article has no more sections: add an idea or remove this part', 'trailseo-ai-visibility' ) ), '' );
			}
			if ( '' === $idea[1] && '[' !== $idea[0][0] ) {
				$idea[1] = self::gap( __( 'explain this section in one sentence', 'trailseo-ai-visibility' ) );
			}
			$out[] = $idea;
		}
		return $out;
	}

	/**
	 * First sentence of the post.
	 *
	 * @return string
	 */
	private function opening() {
		foreach ( $this->facts['sections'] as $section ) {
			if ( $section['paragraphs'] ) {
				return self::sentence( $section['paragraphs'][0] );
			}
		}
		return self::gap( __( 'one sentence that presents the topic', 'trailseo-ai-visibility' ) );
	}

	/**
	 * Closing line for the chosen goal.
	 *
	 * @return string
	 */
	private function closing() {
		$lines = array(
			/* translators: %s: title of the post. */
			'inform' => sprintf( __( 'Sum up the main idea of “%s” in one sentence.', 'trailseo-ai-visibility' ), $this->title ),
			/* translators: %s: title of the post. */
			'visit'  => sprintf( __( 'Invite people to read “%s” in full on your site.', 'trailseo-ai-visibility' ), $this->title ),
			'trust'  => self::gap( __( 'a real experience or case of yours on this topic', 'trailseo-ai-visibility' ) ),
			'action' => self::gap( __( 'the specific action and how to take it: contact, subscription…', 'trailseo-ai-visibility' ) ),
		);
		return $lines[ $this->brief['goal'] ];
	}

	/**
	 * Vertical video: 0–3 s, 3–25 s and 25–30 s.
	 *
	 * @return string[]
	 */
	private function vertical() {
		$times = array( '3–10 s', '10–18 s', '18–25 s' );
		$lines = array(
			__( 'Length: 30 s. Vertical, 9:16. About 75 words of voice-over in total.', 'trailseo-ai-visibility' ),
			'',
			'0–3 s · ' . __( 'Opening', 'trailseo-ai-visibility' ),
			self::field( __( 'On-screen text', 'trailseo-ai-visibility' ), self::shorten( $this->title, 12 ) ),
			self::field( self::voice_label(), self::shorten( $this->opening(), 14 ) ),
		);
		foreach ( $this->ideas( 3 ) as $i => $idea ) {
			$lines[] = '';
			/* translators: %d: number. */
			$lines[] = $times[ $i ] . ' · ' . sprintf( __( 'Demonstration %d', 'trailseo-ai-visibility' ), $i + 1 );
			$lines[] = self::field( __( 'On-screen text', 'trailseo-ai-visibility' ), self::shorten( $idea[0], 10 ) );
			$lines[] = self::field( self::voice_label(), self::shorten( $idea[1], 22 ) );
			$lines[] = self::field( __( 'Shot', 'trailseo-ai-visibility' ), $this->shot( $i ) );
		}
		$lines[] = '';
		$lines[] = '25–30 s · ' . __( 'Closing', 'trailseo-ai-visibility' );
		$lines[] = self::field( self::voice_label(), $this->closing() );
		return $lines;
	}

	/**
	 * Explainer video of about 90 seconds.
	 *
	 * @return string[]
	 */
	private function explainer() {
		$count = min( 5, max( 3, count( $this->ideas ) ) );
		$each  = (int) floor( 60 / $count );
		$start = 20;
		$lines = array(
			__( 'Length: about 90 s. Horizontal, 16:9.', 'trailseo-ai-visibility' ),
			'',
			'0–8 s · ' . __( 'Question', 'trailseo-ai-visibility' ),
			self::field( __( 'On-screen text', 'trailseo-ai-visibility' ), $this->title ),
			'',
			'8–20 s · ' . __( 'Context', 'trailseo-ai-visibility' ),
			self::field( self::voice_label(), $this->opening() ),
		);
		foreach ( $this->ideas( $count ) as $i => $idea ) {
			$end     = $i === $count - 1 ? 80 : $start + $each;
			$lines[] = '';
			/* translators: %d: number. */
			$lines[] = $start . '–' . $end . ' s · ' . sprintf( __( 'Point %d', 'trailseo-ai-visibility' ), $i + 1 );
			$lines[] = self::field( __( 'On-screen text', 'trailseo-ai-visibility' ), $idea[0] );
			$lines[] = self::field( self::voice_label(), $idea[1] );
			$lines[] = self::field( __( 'Shot', 'trailseo-ai-visibility' ), $this->shot( $i ) );
			$start   = $end;
		}
		$lines[] = '';
		$lines[] = '80–90 s · ' . __( 'Closing', 'trailseo-ai-visibility' );
		$lines[] = self::field( self::voice_label(), $this->closing() );
		return $lines;
	}

	/**
	 * Carousel: cover, three ideas and closing.
	 *
	 * @return string[]
	 */
	private function carousel() {
		$lines = array(
			'1/5 · ' . __( 'Cover', 'trailseo-ai-visibility' ),
			self::field( __( 'Title', 'trailseo-ai-visibility' ), self::shorten( $this->title, 14 ) ),
			self::field( __( 'Subtitle', 'trailseo-ai-visibility' ), self::shorten( $this->opening(), 18 ) ),
		);
		foreach ( $this->ideas( 3 ) as $i => $idea ) {
			$lines[] = '';
			/* translators: %d: number. */
			$lines[] = ( $i + 2 ) . '/5 · ' . sprintf( __( 'Idea %d', 'trailseo-ai-visibility' ), $i + 1 );
			$lines[] = self::field( __( 'Title', 'trailseo-ai-visibility' ), self::shorten( $idea[0], 12 ) );
			$lines[] = self::field( __( 'Text', 'trailseo-ai-visibility' ), self::shorten( $idea[1], 28 ) );
			$lines[] = self::field( __( 'Image', 'trailseo-ai-visibility' ), $this->shot( $i ) );
		}
		$lines[] = '';
		$lines[] = '5/5 · ' . __( 'Closing', 'trailseo-ai-visibility' );
		$lines[] = self::field( __( 'Text', 'trailseo-ai-visibility' ), $this->closing() );
		return $lines;
	}

	/**
	 * Newsletter.
	 *
	 * @return string[]
	 */
	private function newsletter() {
		$ideas = $this->ideas( 3 );
		$lines = array(
			self::field( __( 'Subject, option A', 'trailseo-ai-visibility' ), self::shorten( $this->title, 10 ) ),
			self::field( __( 'Subject, option B', 'trailseo-ai-visibility' ), self::shorten( $ideas[0][0], 10 ) ),
			self::field( __( 'Preview text', 'trailseo-ai-visibility' ), self::shorten( $this->opening(), 16 ) ),
			'',
			__( 'Greeting', 'trailseo-ai-visibility' ) . ': ' . self::gap( __( 'your usual greeting', 'trailseo-ai-visibility' ) ),
			'',
			$this->opening(),
		);
		foreach ( $ideas as $idea ) {
			$lines[] = '';
			$lines[] = '• ' . $idea[0];
			if ( '' !== $idea[1] ) {
				$lines[] = '  ' . $idea[1];
			}
		}
		$lines[] = '';
		$lines[] = self::field( __( 'Closing', 'trailseo-ai-visibility' ), $this->closing() );
		$lines[] = self::field( __( 'Link', 'trailseo-ai-visibility' ), (string) get_permalink( $this->post ) );
		return $lines;
	}

	/**
	 * Social post.
	 *
	 * @return string[]
	 */
	private function social() {
		$lines = array( $this->title, '', $this->opening(), '' );
		foreach ( $this->ideas( 3 ) as $i => $idea ) {
			$lines[] = ( $i + 1 ) . '. ' . $idea[0] . ( '' !== $idea[1] ? ': ' . self::shorten( $idea[1], 20 ) : '' );
		}
		$lines[] = '';
		$lines[] = self::field( __( 'Closing', 'trailseo-ai-visibility' ), $this->closing() );
		$lines[] = self::field( __( 'Question for the comments', 'trailseo-ai-visibility' ), self::gap( __( 'a question your readers can answer from experience', 'trailseo-ai-visibility' ) ) );
		$lines[] = self::field( __( 'Link', 'trailseo-ai-visibility' ), (string) get_permalink( $this->post ) );
		return $lines;
	}

	/**
	 * Image of the post to go with a part, or a gap.
	 *
	 * @param int $index Part.
	 * @return string
	 */
	private function shot( $index ) {
		if ( ! empty( $this->facts['images'][ $index ]['alt'] ) ) {
			/* translators: %s: alternative text of an image. */
			return sprintf( __( 'image from the article: “%s”', 'trailseo-ai-visibility' ), self::shorten( self::line( $this->facts['images'][ $index ]['alt'] ), 20 ) );
		}
		if ( isset( $this->facts['images'][ $index ] ) ) {
			/* translators: %d: position of the image in the article. */
			return sprintf( __( 'image %d of the article (it has no alternative text)', 'trailseo-ai-visibility' ), $index + 1 );
		}
		return self::gap( __( 'your own image that shows this', 'trailseo-ai-visibility' ) );
	}

	/**
	 * Instructions to paste in an assistant along with the outline.
	 *
	 * @param string $format Name of the format.
	 * @return string[]
	 */
	private function instructions( $format ) {
		$goals = self::goals();
		$tones = self::tones();
		return array(
			self::heading( __( 'Instructions for an assistant', 'trailseo-ai-visibility' ) ),
			/* translators: %s: format, e.g. "Newsletter". */
			sprintf( __( 'Turn the outline above into this format: %s.', 'trailseo-ai-visibility' ), $format ),
			self::field( __( 'Audience', 'trailseo-ai-visibility' ), '' !== $this->brief['audience'] ? $this->brief['audience'] : self::gap( __( 'who it is for', 'trailseo-ai-visibility' ) ) ),
			self::field( __( 'Goal', 'trailseo-ai-visibility' ), $goals[ $this->brief['goal'] ] ),
			self::field( __( 'Tone', 'trailseo-ai-visibility' ), $tones[ $this->brief['tone'] ] ),
			'- ' . __( 'Use only the information in the outline. Do not add figures, quotes, sources or results.', 'trailseo-ai-visibility' ),
			'- ' . __( 'Keep the order and the length of each part.', 'trailseo-ai-visibility' ),
			'- ' . __( 'Leave the parts in square brackets as they are: a person will fill them in.', 'trailseo-ai-visibility' ),
			'- ' . __( 'Write in the language of the article.', 'trailseo-ai-visibility' ),
		);
	}

	/**
	 * What a person has to check before publishing.
	 *
	 * @return string[]
	 */
	private function checks() {
		$lines = array( self::heading( __( 'Facts to check', 'trailseo-ai-visibility' ) ) );
		$found = array();
		foreach ( $this->facts['sections'] as $section ) {
			foreach ( array_merge( $section['paragraphs'], $section['items'] ) as $text ) {
				foreach ( self::sentences( $text ) as $sentence ) {
					if ( preg_match( '/\d/', $sentence ) ) {
						$found[ $sentence ] = true;
					}
				}
			}
		}
		foreach ( array_slice( array_keys( $found ), 0, 10 ) as $sentence ) {
			$lines[] = '[ ] ' . self::shorten( (string) $sentence, 40 );
		}
		if ( ! $found ) {
			$lines[] = '[ ] ' . __( 'No sentences with figures were found. Check the claims anyway.', 'trailseo-ai-visibility' );
		} elseif ( count( $found ) > 10 ) {
			/* translators: %d: number of sentences. */
			$lines[] = '[ ] ' . sprintf( __( 'There are %d more sentences with figures in the article.', 'trailseo-ai-visibility' ), count( $found ) - 10 );
		}
		$lines[] = '[ ] ' . sprintf(
			/* translators: %s: date. */
			__( 'The article was last modified on %s: check that it is still current.', 'trailseo-ai-visibility' ),
			wp_date( (string) get_option( 'date_format' ), AIVD_Audit::modified( $this->post ) )
		);
		if ( $this->facts['images'] ) {
			$lines[] = '[ ] ' . __( 'Check that you have the rights to reuse the images in this format.', 'trailseo-ai-visibility' );
		}
		if ( $this->facts['opaque'] ) {
			/* translators: %s: names of blocks or shortcodes. */
			$lines[] = '[ ] ' . sprintf( __( 'Part of the article only exists once rendered and is not included here: %s.', 'trailseo-ai-visibility' ), implode( ', ', $this->facts['opaque'] ) );
		}
		return $lines;
	}

	/**
	 * Heading of a part.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function heading( $text ) {
		return '== ' . $text . ' ==';
	}

	/**
	 * "Label: value".
	 *
	 * @param string $label Label.
	 * @param string $value Value.
	 * @return string
	 */
	private static function field( $label, $value ) {
		return $label . ': ' . $value;
	}

	/**
	 * Visible mark for something the post does not say.
	 *
	 * @param string $what What is missing.
	 * @return string
	 */
	private static function gap( $what ) {
		/* translators: %s: what is missing. Keep the square brackets. */
		return sprintf( __( '[TO FILL IN: %s]', 'trailseo-ai-visibility' ), $what );
	}

	/**
	 * Text on one line.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function line( $text ) {
		return trim( (string) preg_replace( '/\s+/u', ' ', (string) $text ) );
	}

	/**
	 * Sentences of a text.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	private static function sentences( $text ) {
		return (array) preg_split( '/(?<=[.!?…])\s+(?=[\p{Lu}\d¿¡"“«])/u', self::line( $text ), -1, PREG_SPLIT_NO_EMPTY );
	}

	/**
	 * First sentence of a text, or the first two if the first one is very short.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function sentence( $text ) {
		$sentences = self::sentences( $text );
		$first     = isset( $sentences[0] ) ? $sentences[0] : '';
		if ( isset( $sentences[1] ) && AIVD_Content::count_words( $first ) < 5 ) {
			$first .= ' ' . $sentences[1];
		}
		return self::shorten( $first, 45 );
	}

	/**
	 * Short version of a list item.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function short_item( $text ) {
		return rtrim( self::shorten( $text, 12 ), '.' );
	}

	/**
	 * Cuts a text at a number of words. Marked gaps are left whole.
	 *
	 * @param string $text  Text.
	 * @param int    $words Most words.
	 * @return string
	 */
	private static function shorten( $text, $words ) {
		$text  = self::line( $text );
		$parts = explode( ' ', $text );
		if ( count( $parts ) <= $words || ( '' !== $text && '[' === $text[0] ) ) {
			return $text;
		}
		return rtrim( implode( ' ', array_slice( $parts, 0, $words ) ), ',;:.' ) . '…';
	}
}
