=== TrailSEO AI Visibility ===
Contributors: pindi
Tags: seo, ai, content audit, geo, editorial
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See which three posts to review this week, why, and what to do with them. No account needed. Connect Mencoro to follow your brand in AI answers.

== Description ==

Open WordPress and know which three posts to review this week, why, and what you can do with them. TrailSEO AI Visibility analyses your published content on your own server: no account, no API cost, and none of your texts leaves your site.

**Without an account**

* **Three posts to review**, each with a specific reason, such as "It jumps from H2 to H4 at…" or "It has 5 sections and no detectable video". Edit it, prepare a script, snooze it for 7 days or mark it as reviewed.
* **Editorial review** in the list of posts and in both editors: opening paragraph, structure, internal links, sources of the figures and date of the last review, with the evidence for each check.
* **Shown in Google's AI, no clicks**: upload the file of the Generative AI report of Search Console and see which pages Google shows in AI Overviews and AI Mode without anybody opening them, with something to add to each one: a template, a calculator, an example of your own or a video. It warns you when there is too little data. No Google account is connected.
* **Repurpose**: turn a post into an editable 30-second vertical video, explainer video, five-slide carousel, newsletter or social post, using its own headings and sentences, with instructions for an assistant and a list of facts to check. Copy it or download it as TXT. Gaps are marked, never made up.

The checks are practical guides about how the saved content is built. They are not criteria of any search engine or AI provider, do not score quality or visibility, and do not promise more citations. Shortcodes and dynamic blocks are never run: what depends on them is shown as not verifiable.

**With a Mencoro account (optional)**

Connect your [Mencoro](https://mencoro.com/) project to see on the Dashboard how ChatGPT, Claude, Perplexity and Google AI talk about your brand.

**What the widget shows**

* **Share of Voice**: your share of brand mentions in AI answers, against the competitors you track.
* **Mention rate** (Coverage in Mencoro): out of every AI answer checked, how many mention your brand.
* **Average position**: where your brand appears inside the answer.
* **Positivity** (Favorability in Mencoro): tone of the mentions, 0 to 100.
* **Trend**: Share of Voice over the period.
* **You vs competitors**, side by side.
* **Tone of the mentions**: positive, neutral and negative.
* **Sources the AI answers cite**, with your own site flagged.
* **Queries that moved most**: tracked queries gaining and losing Share of Voice.

Every figure shows its change against the previous period of the same length. Switch between 7, 28 and 90 days from the widget. Engines: ChatGPT, Claude, Perplexity, Google AI Overviews and Google AI Mode, whichever your project tracks.

The figures describe how these engines answer the queries you track in Mencoro, in the countries you chose. They are a sample, not every search, and a mention is not a click or a sale. The widget says so next to the numbers.

**Built for agencies**

* Let the client's editors use the plugin without access to the settings or the key.
* Define the key in wp-config.php with `define( 'MENCORO_API_KEY', '…' );` to keep it out of the database.

**Light, private and reliable**

* It never changes your articles, and never changes anything in your Mencoro account.
* Nothing is added to the front end and no external scripts are loaded. The Dashboard widget works without JavaScript; a small local script on the plugin's own screen and in the editors only saves clicks.
* The library is analysed in batches of up to 25 posts, which you can cancel and continue.
* The Dashboard never waits for Mencoro when it has something to show: out-of-date figures are shown with their age while they update in the background.
* If Mencoro is slow or down, the last figures stay on screen and the plugin waits before trying again.

Available in English and Spanish. Other languages are delivered through translate.wordpress.org.

TrailSEO AI Visibility is an independent plugin by TrailSEO that can read Mencoro's public API. It is not made, endorsed or supported by Mencoro. Source code and documentation: [github.com/antoniodiazpi/AI-Visibility-Dashboard](https://github.com/antoniodiazpi/AI-Visibility-Dashboard).

== External services ==

The local analysis and the scripts use no external service. Only if you save a Mencoro API key does the plugin connect to the Mencoro API (https://api.mencoro.com), a third-party service, to read the AI visibility data of the project you choose. It needs a Mencoro account: [mencoro.com](https://mencoro.com/).

* **What is sent:** your Mencoro API key (in the Authorization header), the organization and project IDs you selected, the date window and the AI engines to report on. Nothing about your site, its content, its users or its visitors is sent.
* **When:** only from the WordPress admin: when an administrator saves or opens the Mencoro section of the settings (to check the key and list the projects), when someone allowed to see the widget opens the Dashboard and the data is out of date (every 6 hours by default), and when someone clicks "Refresh" in the widget.
* **What is stored in WordPress:** the settings, the key (unless it is defined in wp-config.php) and the last figures received. Deleting the plugin removes all of it.

Mencoro terms of use and privacy policy: https://mencoro.com/legal/

The plugin does not contact any other service and collects no usage data. It shows links to trailseo.com, mencoro.com and Google Search Console, which only open if you click them. The Search Console file you upload is read on your own server and is not kept. The video guide on trailseo.com has affiliate links to Vuela AI: TrailSEO may receive a commission.

== Installation ==

1. Install the plugin from Plugins → Add New, or upload the zip, and activate it.
2. On the Dashboard or in TrailSEO AI, in the admin menu, click "Analyse my content".
3. Optional: in Settings → AI Visibility → Mencoro, paste a Mencoro API key (the "read" capability is enough), save, and choose your project.

== Frequently Asked Questions ==

= Do I need an account? =

No. The analysis, the weekly priorities and the scripts work without one. A Mencoro account is only needed to see how AI answers mention your brand; the plugin does not query AI engines by itself.

= How are the three posts chosen? =

3 points for structure or sources, 2 for the opening paragraph or internal links, 1 for a pending review. With the same points, content with more optional ideas goes first, then the one modified longest ago, then the lowest ID. Traffic, sales and citations are not used.

= Does it know which of my articles an AI has cited? =

No. Mencoro's figures are per domain, so the plugin never assigns a citation to an article. The Search Console file tells which pages Google's AI shows and how many clicks they get, but not for which questions.

= Which Search Console file do I upload? =

The one from the Generative AI report: open it in Search Console, click Export and choose Excel or CSV. Upload it in TrailSEO AI → Google AI. Files of other reports, comparisons and other sites are rejected. On a test copy with another domain, use the `aivd_gsc_hosts` filter to accept the public one.

= Does it change my content? =

No. It only reads it. You edit your articles yourself, and the scripts are neither saved nor published.

= Does it slow down my site? =

No. It only runs in the admin. The Dashboard reads a few rows already in order, whatever the size of the site, and Mencoro's figures are kept for 6 hours and updated in the background.

= What happens if Mencoro is down or slow? =

The widget keeps showing the last figures, says how old they are, and tries again later: after the time Mencoro asks for when it limits requests, and after 1, 2, 4… up to 30 minutes on other errors.

= Can my clients see the widget? =

Yes. In Settings → AI Visibility → General, choose "Editors and administrators" under "Who sees the widget". Editors see the widget, the overview and the review of the content they can edit, but not the settings or the key.

= Why don't I see classic Google results? =

The Mencoro figures are about answers generated by AI. Classic Google results and Shopping are left out on purpose.

= Does it work on multisite? =

Yes. Each site has its own settings and data. Uninstalling removes the data of every site.

= How do I change how long Mencoro's data is kept fresh? =

Use the `aivd_cache_ttl` filter, in seconds.

== Screenshots ==

1. The overview: three posts to review this week, each with its reason (sample content).
2. A post turned into a 30-second video script, with the next step (sample content).
3. The widget on the Dashboard with Mencoro connected (sample data).
4. General settings.
5. The widget with Mencoro connected, on a phone (sample data).

== Changelog ==

= 2.1.1 =
* Fixed: on sites in Spanish, most texts were shown in English when WordPress had a language pack made for an earlier version. The Spanish included in the plugin now fills the gaps.
* The included Spanish is also used in the other variants of Spanish.

= 2.1.0 =
* New: Google AI tab. Upload the Generative AI report exported from Search Console (Excel or CSV) and see which pages are shown without clicks, most shown first, with a suggestion for each one.
* New: warning when there is too little data to draw conclusions.
* The file is read on your own server and is not kept. Google is never contacted, and the three weekly priorities do not change.

= 2.0.0 =
* New: works without an account. Local analysis of your published content with up to three posts to review each week, their reasons and actions.
* New: its own panel in the admin menu, TrailSEO AI, with Overview, Opportunities, Repurpose and Help.
* New: next step for video scripts, with a button to copy only the voice-over and a link to a guide.
* New: links to TrailSEO, Mencoro and the video guide in Overview and Help. Nothing is loaded from those sites and the addresses carry no referral codes. The guide, on trailseo.com, has affiliate links to Vuela AI, and the plugin says so next to the link.
* New: "Editorial review" column in the lists and box in the block and classic editors.
* New: turn a post into five editable formats, to copy or download as TXT.
* New: settings split into General, Mencoro and Integrations, each saved on its own. "Who sees the widget" is now in General.
* New: Spanish translation included.
* Renamed to TrailSEO AI Visibility. The folder, the settings, the Mencoro figures and their screen stay where they were.
* Uninstall also removes the local analysis and its two tables on every site.

= 1.0.2 =
* Renamed to TrailSEO AI Visibility for Mencoro. The plugin folder and text domain are now `trailseo-ai-visibility`; settings and data are kept.
* Translation files are no longer bundled: translations come from translate.wordpress.org.
* If you installed an earlier version from GitHub, deactivate it before activating this one, then remove the old `ai-visibility-dashboard` folder by hand (not with Delete, which would erase the settings both versions share).

= 1.0.1 =
* Reliability: the last valid figures stay on screen when Mencoro is slow or down, with their age; out-of-date data updates in the background instead of making the Dashboard wait.
* Reliability: only one update runs at a time; Mencoro's Retry-After is respected and other errors back off from 1 to 30 minutes.
* Reliability: a slow API can no longer hold the Dashboard: 10-second timeout per request and a time budget per update.
* Security: error messages no longer include text sent by the provider; redirects are not followed; responses are size-limited and checked field by field.
* Security: the API key field is validated; a custom API address must use HTTPS.
* Clearer figures: the period, engines and number of tracked queries are shown next to the numbers, and the cited-sources note no longer overstates what the data shows.
* Settings: connection status and a full description of the external service.
* Uninstall also removes stored figures and scheduled updates on every site.
* Translations now load from translate.wordpress.org language packs, as WordPress does for plugins in the directory.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 2.1.1 =
Fixes the texts shown in English on sites in Spanish.

= 2.1.0 =
See which pages Google's AI shows without clicks, from a Search Console file, and what to add to each one. Nothing else changes.

= 2.0.0 =
Now useful without an account: see which three posts to review this week and turn them into scripts. Your Mencoro settings and figures are kept.

= 1.0.2 =
New name, TrailSEO AI Visibility for Mencoro. Installs from GitHub: deactivate the old version first and remove its folder by hand to keep your settings.

= 1.0.1 =
Keeps your last figures when Mencoro is slow or down, never makes the Dashboard wait when it has data, and hardens how errors and the API key are handled.
