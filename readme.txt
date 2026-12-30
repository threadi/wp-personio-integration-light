=== Personio Integration Light ===
Contributors: laolaweb, threadi
Tags: personio, jobs, recruitment, employee
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.2
Requires CP:  2.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Stable tag: @@VersionNumber@@

Import and display your positions from [Personio](https://www.personio.com) directly on your website. Get full control over how they are displayed.

== Description ==

Import and display your positions from [Personio](https://www.personio.com) directly on your website. Get full control over how they are displayed.

Show application forms on your positions and transfer applications from your website to Personio with [Personio Integration Pro](https://laolaweb.com/plugins/personio-wordpress-plugin/).

[youtube https://www.youtube.com/watch?v=0qjFEbKFq3w]

#### Features

✅ manual or automatic import of open positions in German and English (other languages only in [Personio Integration Pro](https://laolaweb.com/plugins/personio-wordpress-plugin/))
✅ positions are indexable by search engines (SEO)
✅ each open position (incl. job description) under its own URL on your website
✅ data protection-friendly, as no applicant data is collected and stored
✅ multiple Blocks for Block Editor, 2 classic widgets and [shortcodes](https://github.com/threadi/wp-personio-integration-light/blob/master/doc/shortcodes.md)
✅ support for classic as well as block themes
✅ optionally group the lists by categories, departments, offices etc.
✅ some [WP CLI commands](https://github.com/threadi/wp-personio-integration-light/blob/master/doc/cli.md) for simplified handling of data
✅ compatible with WCAG
✅ compatible with Content Security Policy settings
✅ Use AI to generate the presentation of your open positions in frontend

#### Requirements

🔌 Personio account with enabled XML interface
🔌 PHP module SimpleXML

#### Hint ####

The output of the positions as a list is limited to a maximum of 10. Only in [Personio Integration Pro](https://laolaweb.com/plugins/personio-wordpress-plugin/) there is no limitation.

#### the Pro license includes:

➕ Native support for following PageBuilders: Avada, Beaver Builder, Bold Page Builder, Breakdance, Bricks, Brizy, Divi 4 & 5, Elementor, Elements in GeneratePress Premium, Fusion, LiveComposer, Oxygen, PageLayer, SiteOrigin (SiteOrigin Widgets Bundle necessary), Themify, WPBakery und ZionBuilder
➕ Also compatible with Avia (from Enfold), Colibri, Kubio, Nimble Builder, SeedProd Pro, Visual Composer
➕ Multiple and customizable application forms incl. export of them via Personio API
➕ Support for multiple form handler like Avada Forms, Contact Form 7, Elementor Forms, Everest Forms, Fluent Forms, Forminator, Ninja Forms and WPForms
➕ Customization of slugs (URLs) for list and detailed views of positions
➕ Supports all languages Personio offers: German, English, French, Spanish, Dutch, Italian, Portuguese, Swedish, Finnish, Polish, Czech
➕ Support for multilingual plugins Bogo, Polylang, WPML, Weglot and TranslatePress
➕ Support for legal entities and other workplaces on positions
➕ Support for salaries for open positions
➕ Use GoogleMaps or OpenStreetMap for show you locations with open positions
➕ Use custom feature image on each position
➕ Assign unlimited custom files for download or videos on each single position
➕ Support for tracking of events with Matomo and Google Analytics 4
➕ Support for Open Graph (Facebook, LinkedIn, WhatsApp ...), Twitter Cards and Dublin Core (optionally configurable for all or single positions)
➕ Support full text search for positions in frontend
➕ Use multiple Personio-accounts in one website
➕ Additional import settings, e.g. intervals and partial import for very large lists of open positions and removing of inline styles from position descriptions
➕ RichSnippets for optimal findability via search engines like Google Jobs
➕ Support to embed positions from your website in other website via oEmbed (optionally configurable for all or single positions)
➕ Shortcode generator for individual views of lists and details
➕ ISO 27001/27002 compliant encryption all sensitive data (e.g., applicant data and API credentials).
➕ ... and much more

🆙 [Get the Pro-Version](https://laolaweb.com/plugins/personio-wordpress-plugin/)

== ClassicPress ==

This plugin is compatible with [ClassicPress](https://www.classicpress.net/).

== Repository, documentation and reliability ==

The development repository is on [GitHub](https://github.com/threadi/wp-personio-integration-light).

We also provide several [hooks](https://github.com/threadi/wp-personio-integration-light/blob/master/doc/hooks.md) as help for developers.

Do you use an AI assistant (e.g. Claude, ChatGPT or Copilot) to manage your website? Give it our [skills for this plugin](https://github.com/threadi/wp-personio-integration-light/tree/master/skills): they explain setup, import, display and troubleshooting - also for Personio Integration Pro. Many assistants can install them with `npx skills add threadi/wp-personio-integration-light`.

The Personio logo as part of all distributed icons is a trademark of [Personio SE & Co. KG](https://www.personio.com).

Each release of this plugin will only be published if it fulfills the following conditions:

✅ Compliance with WordPress Coding Standards
✅ PHPStan check for possible bugs
✅ PHP Unit tests

---

== Installation ==

1. Upload "personio-integration-light" to the "/wp-content/plugins/" directory.
2. Activate the plugin through the "Plugins" menu in WordPress.
3. Enter your Personio URL in the settings.
4. Include one of the different output options for open positions in your company in your website.

== Frequently Asked Questions ==

= Can I use the plugin without a Personio account? =

The plugin can be installed even without a Personio account. However, it is unusable without Personio data.

= Does this plugin use iframes? =

No, no iframe of any kind is used to embed data.

= How can I use a form as an application form and submit the applications to Personio? =

This is supported by the Pro version of the plugin since version 2.0.0. You can find instructions on how to do this [here](https://github.com/threadi/wp-personio-integration-light/blob/master/doc/applications/quickstart.md).

= Does this plugin set any cookies or load data from external? =

No, this plugin does not set cookies, nor does it load data externally within the front end of the website. The exception is when images and videos are embedded in the job descriptions coming from Personio. In this case, please check to what extent this affects the privacy of your own website.

= Can I set the credentials for the Personio API v2 via constants? =

Yes. Set the constants PERSONIO_INTEGRATION_LIGHT_CLIENT_ID and PERSONIO_INTEGRATION_LIGHT_API_SECRET, e.g. in your wp-config.php. You can find more information [here](https://github.com/threadi/wp-personio-integration-light/blob/master/doc/api_constants.md).

= After moving my website, the plugin says the encryption key has changed. What can I do? =

Saved credentials for the Personio API v2 are encrypted with a key, which is usually stored in the wp-config.php. If this file has been replaced, restore the line define( 'PERSONIO_INTEGRATION_LIGHT_HASH', … ); from a backup of your former wp-config.php - or enter the credentials again. Do only one of both. Before a move, check under Tools > Site Health where the key is stored. More information [here](https://github.com/threadi/wp-personio-integration-light/blob/master/doc/encryption.md).

= Is this plugin GPRD-compatible? =

Yes, it is without any further settings.

== Screenshots ==

1. Setup leads you through the first import of your positions from Personio
2. The imported positions in WordPress
3. Main settings for the plugin
4. Your positions from Personio in the frontend of your website

== Changelog ==

= @@VersionNumber@@ =
- Added option to set the Personio API v2 credentials via constants
- Added option to choose the place of the encryption key via constants or filter
- Added check in Site Health, which shows where the encryption key is stored
- Added source of the Personio API v2 credentials to Site Health
- Added hint in the settings if saved API v2 credentials cannot be read anymore
- Added WP CLI command "wp personio rotate_key" to replace the encryption key
- Added skills for AI assistants of site operators
- Better notice if the encryption key has changed, with the ways to solve this
- Fixed PHP warnings in Site Health

[older changes](https://github.com/threadi/wp-personio-integration-light/blob/master/changelog.md)
