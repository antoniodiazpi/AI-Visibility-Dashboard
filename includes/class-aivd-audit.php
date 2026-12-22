<?php
/**
 * Editorial checks on the saved content.
 *
 * @package AIVisibilityDashboard
 */

defined( 'ABSPATH' ) || exit;

/**
 * Deterministic rules with a stable identifier, evidence and a suggestion.
 *
 * The thresholds are product heuristics, not criteria published by any search
 * engine or AI provider. No rule judges quality or predicts citations.
 *
 * Each result is stored as a code plus the numbers behind it, never as a
 * sentence, so everybody reads the evidence in their own language.
 */
class AIVD_Audit {

	/**
	 * Bump when a rule changes: every stored result is then recalculated.
	 */
	const VERSION = 1;

	const MAX_AGE_DAYS = 365;

	/**
	 * Points of each counted rule when it fails. Order matters: with the same
	 * points, the first one is shown as the main reason.
	 */
	const POINTS = array(
		'estructura' => 3,
		'fuentes'    => 3,
		'intro'      => 2,
		'enlaces'    => 2,
		'revision'   => 1,
	);

	/**
	 * Bit of each rule, to filter stored results.
	 */
	const FLAGS = array(
		'intro'      => 1,
		'estructura' => 2,
		'enlaces'    => 4,
		'fuentes'    => 8,
		'revision'   => 16,
		'formato'    => 32,
		'imagenes'   => 64,
	);

	/**
	 * Whether a post can be audited: published, public, without a password and
	 * of a type included in the settings.
	 *
	 * @param WP_Post|null $post Post.
	 * @return bool
	 */
	public static function is_eligible( $post ) {
		return $post instanceof WP_Post
			&& 'publish' === $post->post_status
			&& '' === (string) $post->post_password
			&& in_array( $post->post_type, AIVD_Radar::post_types(), true );
	}

	/**
	 * Runs every rule.
	 *
	 * @param WP_Post $post Post.
	 * @return array Rule => [ 's' => state, 'c' => code of the evidence, … ]. States: pass, fail,
	 *               na (does not apply), unknown (cannot be checked), and for the optional
	 *               formats offer or none.
	 */
	public static function run( WP_Post $post ) {
		$facts = AIVD_Content::read( $post );
		$rules = array(
			'intro'      => self::intro( $facts ),
			'estructura' => self::structure( $facts ),
			'enlaces'    => self::links( $facts ),
			'fuentes'    => self::sources( $facts ),
			'revision'   => self::age( self::modified( $post ) ),
			'formato'    => self::video( $facts ),
			'imagenes'   => self::carousel( $facts ),
		);
		if ( ! $facts['readable'] ) {
			foreach ( $rules as $id => $rule ) {
				if ( 'revision' !== $id ) {
					$rules[ $id ] = self::result( 'unknown', 'no_dom' );
				}
			}
		}
		return $rules;
	}

	/**
	 * Age rule on its own: it changes with time even if the content does not.
	 *
	 * @param int $modified Timestamp of the last change.
	 * @return array
	 */
	public static function age( $modified ) {
		$days = (int) floor( max( 0, time() - $modified ) / DAY_IN_SECONDS );
		return self::result( $days > self::MAX_AGE_DAYS ? 'fail' : 'pass', 'age', array( 't' => $modified ) );
	}

	/**
	 * Timestamp of the last change of a post.
	 *
	 * @param WP_Post $post Post.
	 * @return int
	 */
	public static function modified( WP_Post $post ) {
		$date = $post->post_modified_gmt;
		if ( '' === $date || 0 === strpos( $date, '0000' ) ) {
			$date = get_gmt_from_date( $post->post_modified );
		}
		return max( 0, (int) strtotime( $date . ' +0000' ) );
	}

	/**
	 * Points, optional formats, flags and count of passed checks.
	 *
	 * @param array $rules Results of run().
	 * @return array
	 */
	public static function score( array $rules ) {
		$score = array(
			'points'  => 0,
			'formats' => 0,
			'flags'   => 0,
			'passed'  => 0,
			'total'   => 0,
		);
		foreach ( $rules as $id => $rule ) {
			if ( isset( self::POINTS[ $id ] ) ) {
				if ( 'pass' === $rule['s'] || 'fail' === $rule['s'] ) {
					++$score['total'];
				}
				if ( 'pass' === $rule['s'] ) {
					++$score['passed'];
				} elseif ( 'fail' === $rule['s'] ) {
					$score['points'] += self::POINTS[ $id ];
					$score['flags']  |= self::FLAGS[ $id ];
				}
			} elseif ( 'offer' === $rule['s'] ) {
				++$score['formats'];
				$score['flags'] |= self::FLAGS[ $id ];
			}
		}
		return $score;
	}

	/**
	 * Rules worth acting on, most points first.
	 *
	 * @param array $rules Results of run().
	 * @return string[]
	 */
	public static function findings( array $rules ) {
		$found = array();
		foreach ( array_merge( array_keys( self::POINTS ), array( 'formato', 'imagenes' ) ) as $id ) {
			if ( isset( $rules[ $id ] ) && in_array( $rules[ $id ]['s'], array( 'fail', 'offer' ), true ) ) {
				$found[] = $id;
			}
		}
		return $found;
	}

	/**
	 * One result.
	 *
	 * @param string $state State.
	 * @param string $code  Evidence code.
	 * @param array  $data  Numbers and short texts behind it.
	 * @return array
	 */
	private static function result( $state, $code, array $data = array() ) {
		return array_merge(
			array(
				's' => $state,
				'c' => $code,
			),
			$data
		);
	}

	/**
	 * A failure based on something missing. If part of the content only exists
	 * when rendered, it could be there, so the check is left as unknown.
	 *
	 * @param array  $facts Facts.
	 * @param string $state State when everything could be read.
	 * @param string $code  Evidence code.
	 * @param array  $data  Data.
	 * @return array
	 */
	private static function missing( array $facts, $state, $code, array $data = array() ) {
		return $facts['opaque'] ? self::result( 'unknown', 'opaque', array( 'x' => $facts['opaque'] ) ) : self::result( $state, $code, $data );
	}

	/**
	 * First visible paragraph of 15 to 90 words before the first section.
	 *
	 * @param array $facts Facts.
	 * @return array
	 */
	private static function intro( array $facts ) {
		if ( $facts['opaque_first'] ) {
			return self::result( 'unknown', 'opaque', array( 'x' => $facts['opaque'] ) );
		}
		if ( 0 === $facts['words'] ) {
			return self::missing( $facts, 'na', 'empty' );
		}
		$paragraphs = $facts['sections'][0]['paragraphs'];
		if ( ! $paragraphs ) {
			return self::missing( $facts, 'fail', 'intro_none' );
		}
		$words = AIVD_Content::count_words( $paragraphs[0] );
		return self::result( $words >= 15 && $words <= 90 ? 'pass' : 'fail', 'intro_words', array( 'n' => $words ) );
	}

	/**
	 * At least two H2 and no jumps between levels, from 600 words.
	 *
	 * @param array $facts Facts.
	 * @return array
	 */
	private static function structure( array $facts ) {
		if ( $facts['words'] < 600 ) {
			return self::missing( $facts, 'na', 'short', array( 'n' => 600 ) );
		}
		$h2       = 0;
		$previous = 1;
		$jump     = null;
		foreach ( $facts['headings'] as $heading ) {
			list( $level, $text ) = $heading;
			if ( $level < 2 ) {
				continue;
			}
			$h2 += 2 === $level ? 1 : 0;
			if ( null === $jump && $level > $previous + 1 ) {
				$jump = array(
					'a' => $previous,
					'b' => $level,
					'q' => mb_strlen( $text ) > 80 ? mb_substr( $text, 0, 80 ) . '…' : $text,
				);
			}
			$previous = $level;
		}
		if ( $h2 < 2 ) {
			return self::missing( $facts, 'fail', 'few_h2', array( 'n' => $h2 ) );
		}
		if ( $jump ) {
			return self::missing( $facts, 'fail', 'jump', $jump );
		}
		return self::result( 'pass', 'h2', array( 'n' => $h2 ) );
	}

	/**
	 * A link to another page of the site, from 400 words.
	 *
	 * @param array $facts Facts.
	 * @return array
	 */
	private static function links( array $facts ) {
		if ( $facts['words'] < 400 ) {
			return self::missing( $facts, 'na', 'short', array( 'n' => 400 ) );
		}
		if ( $facts['internal_links'] < 1 ) {
			return self::missing( $facts, 'fail', 'no_links' );
		}
		return self::result( 'pass', 'links', array( 'n' => $facts['internal_links'] ) );
	}

	/**
	 * External links when the text gives percentages or amounts of money.
	 *
	 * @param array $facts Facts.
	 * @return array
	 */
	private static function sources( array $facts ) {
		$pattern = '/\d[\d.,]*\s?(?:%|por ciento\b|per ?cent\b|€|\$|£|euros?\b|d[oó]lares\b|dollars?\b|pounds?\b|EUR\b|USD\b|GBP\b)|[€$£]\s?\d[\d.,]*/iu';
		if ( ! preg_match( $pattern, $facts['text'], $found ) ) {
			return self::missing( $facts, 'na', 'no_figures' );
		}
		$data = array( 'q' => trim( $found[0] ) );
		if ( $facts['external_links'] < 1 ) {
			return self::missing( $facts, 'fail', 'no_sources', $data );
		}
		return self::result( 'pass', 'sources', $data + array( 'n' => $facts['external_links'] ) );
	}

	/**
	 * Optional: three steps or sections and no video or audio.
	 *
	 * @param array $facts Facts.
	 * @return array
	 */
	private static function video( array $facts ) {
		$sections = 0;
		foreach ( $facts['headings'] as $heading ) {
			$sections += 2 === $heading[0] ? 1 : 0;
		}
		$steps = count( $facts['steps'] );
		if ( $facts['media'] > 0 ) {
			return self::result( 'none', 'has_media', array( 'n' => $facts['media'] ) );
		}
		if ( $sections < 3 && $steps < 3 ) {
			return self::missing( $facts, 'none', 'few_parts' );
		}
		return $sections >= 3
			? self::missing( $facts, 'offer', 'video_sections', array( 'n' => $sections ) )
			: self::missing( $facts, 'offer', 'video_steps', array( 'n' => $steps ) );
	}

	/**
	 * Optional: at least five images served by this site.
	 *
	 * @param array $facts Facts.
	 * @return array
	 */
	private static function carousel( array $facts ) {
		$count = count( $facts['images'] );
		if ( $count >= 5 ) {
			return self::result( 'offer', 'images', array( 'n' => $count ) );
		}
		return self::missing( $facts, 'none', 'images', array( 'n' => $count ) );
	}

	/**
	 * Name of a rule.
	 *
	 * @param string $id Rule.
	 * @return string
	 */
	public static function label( $id ) {
		$labels = self::labels();
		return isset( $labels[ $id ] ) ? $labels[ $id ] : $id;
	}

	/**
	 * Names of the rules.
	 *
	 * @return array
	 */
	public static function labels() {
		return array(
			'intro'      => __( 'Opening paragraph', 'trailseo-ai-visibility' ),
			'estructura' => __( 'Structure', 'trailseo-ai-visibility' ),
			'enlaces'    => __( 'Internal links', 'trailseo-ai-visibility' ),
			'fuentes'    => __( 'Sources of the figures', 'trailseo-ai-visibility' ),
			'revision'   => __( 'Last review', 'trailseo-ai-visibility' ),
			'formato'    => __( 'Video script (optional)', 'trailseo-ai-visibility' ),
			'imagenes'   => __( 'Image carousel (optional)', 'trailseo-ai-visibility' ),
		);
	}

	/**
	 * State in words.
	 *
	 * @param string $state State.
	 * @return string
	 */
	public static function state_label( $state ) {
		$labels = array(
			'pass'    => __( 'Passed', 'trailseo-ai-visibility' ),
			'fail'    => __( 'To review', 'trailseo-ai-visibility' ),
			'na'      => __( 'Does not apply', 'trailseo-ai-visibility' ),
			'unknown' => __( 'Not verifiable', 'trailseo-ai-visibility' ),
			'offer'   => __( 'Optional idea', 'trailseo-ai-visibility' ),
			'none'    => __( 'No suggestion', 'trailseo-ai-visibility' ),
		);
		return isset( $labels[ $state ] ) ? $labels[ $state ] : $state;
	}

	/**
	 * What to do about a finding.
	 *
	 * @param string $id Rule.
	 * @return string
	 */
	public static function suggestion( $id ) {
		$texts = array(
			'intro'      => __( 'Check whether the opening answers the reader\'s question early on.', 'trailseo-ai-visibility' ),
			'estructura' => __( 'Organise the sections with H2 headings and no skipped levels.', 'trailseo-ai-visibility' ),
			'enlaces'    => __( 'Consider linking to a related page of your site.', 'trailseo-ai-visibility' ),
			'fuentes'    => __( 'Check where the figures come from and consider linking to the source.', 'trailseo-ai-visibility' ),
			'revision'   => __( 'Check that it is still current. Being old does not make it wrong.', 'trailseo-ai-visibility' ),
			'formato'    => __( 'Prepare a 30-second script.', 'trailseo-ai-visibility' ),
			'imagenes'   => __( 'Prepare a carousel, after checking the rights of the images.', 'trailseo-ai-visibility' ),
		);
		return isset( $texts[ $id ] ) ? $texts[ $id ] : '';
	}

	/**
	 * What was seen in the content, as a sentence. Plain text: escape it.
	 *
	 * @param array $rule One result of run().
	 * @return string
	 */
	public static function evidence( array $rule ) {
		$n = isset( $rule['n'] ) ? (int) $rule['n'] : 0;
		$q = isset( $rule['q'] ) ? (string) $rule['q'] : '';
		switch ( $rule['c'] ) {
			case 'no_dom':
				return __( 'Not verifiable: this server lacks the PHP DOM extension.', 'trailseo-ai-visibility' );
			case 'opaque':
				/* translators: %s: names of blocks or shortcodes. */
				return sprintf( __( 'Not verifiable in the saved content: part of it only exists once rendered (%s).', 'trailseo-ai-visibility' ), implode( ', ', array_map( 'strval', (array) $rule['x'] ) ) );
			case 'empty':
				return __( 'There is no text in the saved content.', 'trailseo-ai-visibility' );
			case 'short':
				/* translators: %s: number of words. */
				return sprintf( __( 'Only checked in content of %s words or more.', 'trailseo-ai-visibility' ), number_format_i18n( $n ) );
			case 'intro_none':
				return __( 'There is no paragraph before the first section.', 'trailseo-ai-visibility' );
			case 'intro_words':
				/* translators: %s: number of words. */
				return sprintf( _n( 'The first paragraph has %s word (reference: 15 to 90).', 'The first paragraph has %s words (reference: 15 to 90).', $n, 'trailseo-ai-visibility' ), number_format_i18n( $n ) );
			case 'few_h2':
				if ( 0 === $n ) {
					return __( 'It has 600 words or more and no H2 heading.', 'trailseo-ai-visibility' );
				}
				return __( 'It has 600 words or more and only one H2 heading.', 'trailseo-ai-visibility' );
			case 'jump':
				if ( 1 === (int) $rule['a'] ) {
					/* translators: 1: heading level, 2: text of the heading. */
					return sprintf( __( 'The first heading is an H%1$d instead of an H2: “%2$s”.', 'trailseo-ai-visibility' ), (int) $rule['b'], $q );
				}
				/* translators: 1: heading level, 2: next heading level, 3: text of the heading. */
				return sprintf( __( 'It jumps from H%1$d to H%2$d at “%3$s”.', 'trailseo-ai-visibility' ), (int) $rule['a'], (int) $rule['b'], $q );
			case 'h2':
				/* translators: %s: number of headings. */
				return sprintf( __( '%s H2 headings and no skipped levels.', 'trailseo-ai-visibility' ), number_format_i18n( $n ) );
			case 'no_links':
				return __( 'No link to another page of your site was found in the text.', 'trailseo-ai-visibility' );
			case 'links':
				/* translators: %s: number of links. */
				return sprintf( _n( '%s link to another page of your site.', '%s links to other pages of your site.', $n, 'trailseo-ai-visibility' ), number_format_i18n( $n ) );
			case 'no_figures':
				return __( 'No percentages or amounts of money were found.', 'trailseo-ai-visibility' );
			case 'no_sources':
				/* translators: %s: figure found in the text. */
				return sprintf( __( 'It gives figures (“%s”) and has no external link.', 'trailseo-ai-visibility' ), $q );
			case 'sources':
				/* translators: 1: figure found in the text, 2: number of links. */
				return sprintf( _n( 'It gives figures (“%1$s”) and has %2$s external link. That does not prove the figure.', 'It gives figures (“%1$s”) and has %2$s external links. That does not prove the figures.', $n, 'trailseo-ai-visibility' ), $q, number_format_i18n( $n ) );
			case 'age':
				/* translators: %s: time, e.g. "2 years". */
				return sprintf( __( 'Last modified %s ago.', 'trailseo-ai-visibility' ), human_time_diff( (int) $rule['t'], time() ) );
			case 'has_media':
				return __( 'It already includes video or audio.', 'trailseo-ai-visibility' );
			case 'few_parts':
				return __( 'It has fewer than three steps or sections.', 'trailseo-ai-visibility' );
			case 'video_sections':
				/* translators: %s: number of sections. */
				return sprintf( __( 'It has %s sections and no detectable video.', 'trailseo-ai-visibility' ), number_format_i18n( $n ) );
			case 'video_steps':
				/* translators: %s: number of steps. */
				return sprintf( __( 'It has %s steps and no detectable video.', 'trailseo-ai-visibility' ), number_format_i18n( $n ) );
			case 'images':
				/* translators: %s: number of images. */
				return sprintf( _n( '%s image hosted on your site was found in the text.', '%s images hosted on your site were found in the text.', $n, 'trailseo-ai-visibility' ), number_format_i18n( $n ) );
		}
		return '';
	}

	/**
	 * "4 of 5 checks passed", or that there was nothing to check.
	 *
	 * @param array $rules Results of run().
	 * @return string
	 */
	public static function summary( array $rules ) {
		$score = self::score( $rules );
		if ( 0 === $score['total'] ) {
			return __( 'No checks could be evaluated', 'trailseo-ai-visibility' );
		}
		/* translators: 1: checks passed, 2: checks that apply. */
		return sprintf( _n( '%1$d of %2$d check passed', '%1$d of %2$d checks passed', $score['total'], 'trailseo-ai-visibility' ), $score['passed'], $score['total'] );
	}
}
