<?php
/**
 * Help tab.
 *
 * @package AIVisibilityDashboard
 */

defined( 'ABSPATH' ) || exit;

/**
 * How to start, how to read the signals, what is processed and how to disconnect.
 */
class AIVD_Help {

	/**
	 * Renders the tab.
	 */
	public static function render() {
		$sections = array(
			__( 'How to start', 'trailseo-ai-visibility' ) => array(
				__( 'In Overview, an administrator clicks “Analyse my content”. The first results appear with the first batch, of up to 25 posts, and the rest advance while the screen is open. You can cancel and continue later.', 'trailseo-ai-visibility' ),
				__( 'Review up to three posts. For each one you see why it is there, and you can edit it, prepare a script, snooze it for 7 days or mark it as reviewed.', 'trailseo-ai-visibility' ),
				__( 'In Google AI, an administrator uploads the file of the Generative AI report of Search Console to see which pages are shown without clicks and what to add to them.', 'trailseo-ai-visibility' ),
				__( 'In Repurpose, choose a post and a format, edit the text and copy or download it. The plugin never publishes or changes your articles.', 'trailseo-ai-visibility' ),
			),
			__( 'How to read the signals', 'trailseo-ai-visibility' ) => array(
				__( 'Each check looks at something that can be seen in the saved content. The limits are practical guides of this plugin, not official criteria of any search engine or AI.', 'trailseo-ai-visibility' ),
				__( '“X of Y checks passed” only counts the ones that apply. Those that do not apply or cannot be verified are left out. It is not a score of quality or visibility.', 'trailseo-ai-visibility' ),
				__( '“Not verifiable” means that part of the content comes from a shortcode or dynamic block that only exists once the page is rendered. The plugin does not run them.', 'trailseo-ai-visibility' ),
				__( 'Words are counted by spaces, so in languages written without them, such as Chinese or Japanese, checks that depend on length may not apply.', 'trailseo-ai-visibility' ),
			),
			__( 'How the order is decided', 'trailseo-ai-visibility' ) => array(
				__( '3 points for structure or sources, 2 for the opening paragraph or internal links and 1 for a pending review. The points add up.', 'trailseo-ai-visibility' ),
				__( 'With the same points, content with more optional ideas (video, carousel) goes first, then the one modified longest ago, then the lowest ID.', 'trailseo-ai-visibility' ),
				__( 'Traffic, sales and citations are not used. The three posts of the week show different reasons when they can.', 'trailseo-ai-visibility' ),
				__( 'What you snooze or mark as reviewed only affects you. It comes back if the content changes or a new signal appears.', 'trailseo-ai-visibility' ),
			),
			__( 'Five different things', 'trailseo-ai-visibility' ) => array(
				__( 'Editorial observations: what this plugin sees in your saved content. They need no account.', 'trailseo-ai-visibility' ),
				__( 'Mentions and citations: what Mencoro finds in the AI answers it monitors, if you connect it. Citations are counted per domain, so they do not tell which of your articles was cited.', 'trailseo-ai-visibility' ),
				__( 'Impressions and clicks in Google’s AI: what Search Console counts for each page, if you import its file. They do not tell for which questions.', 'trailseo-ai-visibility' ),
				__( 'Visits from people who come from an AI: this version does not measure them.', 'trailseo-ai-visibility' ),
				__( 'Requests from AI bots: this version does not measure them.', 'trailseo-ai-visibility' ),
			),
			__( 'What data is processed', 'trailseo-ai-visibility' ) => array(
				__( 'The analysis and the scripts are made on your own server. Your texts are not sent to anyone, not even to Mencoro.', 'trailseo-ai-visibility' ),
				__( 'For each post the plugin stores the result of the checks, short evidence and a fingerprint of the content, never a copy of the article. It also stores your decisions.', 'trailseo-ai-visibility' ),
				__( 'From the Search Console file it stores the addresses, their clicks and impressions, the dates and the filters. The file is not kept and Google is never contacted.', 'trailseo-ai-visibility' ),
				__( 'Drafts, private content and content with a password are not analysed. If something stops being public, its result is deleted.', 'trailseo-ai-visibility' ),
				__( 'Deactivating the plugin keeps the data; deleting it removes all of it.', 'trailseo-ai-visibility' ),
			),
			__( 'How to disconnect', 'trailseo-ai-visibility' ) => array(
				__( 'Mencoro: Settings → AI Visibility → Mencoro, tick “Remove the saved key” and save. If the key is in wp-config.php or in the environment, remove it there.', 'trailseo-ai-visibility' ),
				__( 'Other tools: Settings → AI Visibility → Integrations, untick them and save. Each section is saved on its own, so this does not touch Mencoro.', 'trailseo-ai-visibility' ),
				__( 'The local analysis keeps working without any of them.', 'trailseo-ai-visibility' ),
			),
		);

		echo '<div class="aivd-help">';
		foreach ( $sections as $title => $items ) {
			echo '<h2>' . esc_html( $title ) . '</h2><ul>';
			foreach ( $items as $item ) {
				echo '<li>' . esc_html( $item ) . '</li>';
			}
			echo '</ul>';
		}

		echo '<h2>' . esc_html__( 'The checks', 'trailseo-ai-visibility' ) . '</h2><dl>';
		$rules = array(
			'intro'      => __( 'The first paragraph, before the first section, has 15 to 90 words. It does not judge whether it answers the question.', 'trailseo-ai-visibility' ),
			'estructura' => __( 'From 600 words: at least two H2 headings and no skipped levels.', 'trailseo-ai-visibility' ),
			'enlaces'    => __( 'From 400 words: some link in the text to another page of your site.', 'trailseo-ai-visibility' ),
			'fuentes'    => __( 'If there are percentages or amounts of money: some external link. Having one does not prove the figure.', 'trailseo-ai-visibility' ),
			'revision'   => __( 'Modified in the last 365 days. An older article is not necessarily wrong.', 'trailseo-ai-visibility' ),
			'formato'    => __( 'Three or more steps or sections and no detectable video or audio. It never lowers the result.', 'trailseo-ai-visibility' ),
			'imagenes'   => __( 'Five or more images hosted on your site. It never lowers the result, and does not assume that you own the rights.', 'trailseo-ai-visibility' ),
		);
		foreach ( $rules as $id => $text ) {
			echo '<dt>' . esc_html( AIVD_Audit::label( $id ) ) . '</dt><dd>' . esc_html( $text ) . '</dd>';
		}
		echo '</dl></div>';
	}
}
