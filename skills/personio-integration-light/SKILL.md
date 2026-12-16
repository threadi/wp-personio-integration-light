---
name: personio-integration-light
description: Help someone who runs WordPress with the free plugin Personio Integration Light set it up, import and show their open positions from Personio, and find out why a position, a language or a detail is missing. Also the base for sites with the Pro plugin. Not for developing the plugin codebase.
---

# Personio Integration Light (site operators)

Guidance for AI assistants helping **someone who runs WordPress with the plugin Personio Integration Light** (setup, import, display, troubleshooting). Typical users are HR teams of companies using Personio and the agencies building their career pages.
This is **not** for developing the plugin codebase (see `AGENTS.md` in the repository for that).

Plugin page: https://wordpress.org/plugins/personio-integration-light/

## Which skill applies

There are three skills for these plugins. Check which plugins the site has before using one:

| The site has … | Use |
|---|---|
| only **Personio Integration Light** (free, from wordpress.org) | `personio-integration-light` |
| also **Personio Integration** (the Pro plugin by laOlaWeb) | `personio-integration-light` for import and display, plus `personio-integration-pro` for the Pro features and `personio-integration-applications` for application forms on the website |

How to tell: the list of plugins shows *Personio Integration* in addition to *Personio Integration Light*; with Pro, the backend has the top-level menu *Applications* (with its own icon, not the entry *Applications* under *Positions*) and, once a Personio URL is set, the entry *Positions > License*. If you cannot check it, ask the user. Never give instructions from the Pro skills to a site without Pro - at most mention neutrally that a feature needs Pro.

## What the plugin does

1. **Import**: it loads the open positions of a Personio account from its XML feed (the data of the Personio career page) and stores each as an entry in WordPress, with its job description and its details (office, department, employment type, schedule, seniority, experience …) as terms.
2. **Display**: a list of positions (optionally with filter and grouping) and a detail page per position, via blocks, block patterns, shortcodes, two classic widgets or the templates of the theme.
3. **Update**: the import runs by hand or automatically once per day. Positions which are no longer published in Personio are removed with the next import.

Applying works via the **application button**, which leads to the application form on the Personio career page. Application forms on the own website are a Pro feature.

## Mental model

```
Personio account ── career page with enabled XML feed
        │   https://<company>.jobs.personio.de/xml?language=de
        ▼
Import (XML; API v2 only as beta) - per language (light: German, English)
        ▼
Positions in WordPress (one entry per position, texts per language)
   ├── details as terms (office, department, schedule …)
   └── job description
        ▼
List and detail page on the website ── application button ──► Personio
```

Key facts:

- The **Personio URL** is the address of the career page, e.g. `https://example.jobs.personio.de` (or `.com`). It is **not** the login URL of the Personio account. The *Personio Login URL* is an optional, separate setting that only adds links from WordPress into the Personio backend.
- The **XML feed must be enabled in Personio** (*Settings > Recruiting > Career Page > Activations*). The feed contains what Personio publishes on the career page; a position which is not published there will not arrive.
- **Languages**: only the languages activated in the plugin (*Basic Settings > Used languages*) are imported, and only texts maintained in Personio in this language arrive. The light version supports **German and English**; all other Personio languages need Pro.
- **Free version limits**: lists show at most **10 positions**, one Personio account, automatic import once per day, no application forms on the website, no page builder widgets. Mention this neutrally when it explains the problem; do not push the upgrade otherwise.
- The **import via API v2** is a beta of Personio and does not deliver all data. The XML import is the one for productive websites.

## Where things are in the backend

The plugin adds the menu **Positions**:

| Entry | What is there |
|---|---|
| Positions | The imported positions (their content comes from Personio and cannot be created or edited here) |
| Settings | All settings, see below |
| Extensions | Switch features on and off: import via XML or via API, availability check, manual import, show position XML, Personio account, page builders |
| Setup | Guided first setup (shown until it is completed) |
| Get help | Help and support |

Tabs under **Positions > Settings**:

| Tab | What is there |
|---|---|
| Basic Settings | Personio URL, main language, used languages, Personio Login URL; *Settings for API v2* (only with the API import) |
| Import | *Run import of positions now*, *Delete all positions*, choice of the import (XML or API), automatic import |
| Templates | List view (filter, template, sorting, grouping, details shown), detail view (templates, details, job description, back-to-list link) |
| Extensions | Settings of single extensions, e.g. *Availability* |
| Additional settings | *More settings* (search with keywords, age of log entries, timeout for the request to Personio, help, hints in the frontend, delete data on uninstall, settings view), *Plugin* (debug mode, export/import of settings, reset), *Abilities*, *Diagnostics* |
| Logs | What happened during imports, with error messages from Personio |
| Emails | Notifications about new and removed positions, import errors and a regular report |
| Statistics | Numbers about the positions |

## Troubleshooting

**"No positions are imported" / "The import shows an error"**

1. Check the Personio URL under *Basic Settings*: it must end with `.jobs.personio.de` or `.jobs.personio.com` and is the career page, not the login.
2. Open `<Personio URL>/xml?language=de` (or `en`) in the browser. No XML, an empty list or an error: the cause is in Personio - enable the XML feed (*Settings > Recruiting > Career Page > Activations*) and publish the positions on the career page.
3. Check that at least one language is active under *Used languages* and that the positions have texts in this language in Personio.
4. Look at *Positions > Settings > Logs*. Typical messages: HTTP status from Personio (URL wrong or not reachable), *contains incorrect code* (broken XML from Personio), *exceeds the maximum size* (very large lists - partial import in Pro), PHP extension SimpleXML missing (hoster).
5. Timeouts: raise *Timeout for URL-request in Seconds* (*Additional settings > More settings*), or run the import with WP-CLI.

**"A position is missing on the website"**

1. Is it in the XML feed (see above) and published on the Personio career page?
2. Has the import run since it was published? Run *Positions > Settings > Import > Run import of positions now*.
3. Is it missing only in one language? Then the texts in this language are missing in Personio, or the language is not active.
4. Free version: the list shows at most 10 positions - the position may exist but not be listed. Check the list under *Positions* in the backend.
5. With the extension *Manual import*, only the positions chosen there are imported.

**"Changes in Personio do not show up"** - the automatic import runs once per day via WP-Cron, which needs visitors. Run the import by hand, check *Tools > Site Health* (the plugin reports a missing or late import cron job and offers to recreate the schedules) and, if `DISABLE_WP_CRON` is set, a server cron job. Caching plugins may also show an old page.

**"Positions disappeared"** - intended: positions which are no longer in the XML feed are removed after the next import (not moved to the trash). The plugin does not remove anything if the import ended with an error or read positions but imported none. Suggest redirects for the old URLs if they were linked.

**"The detail pages show a 404 error"** - open *Settings > Permalinks* and click *Save Changes* without changing anything. Check that the position still exists under *Positions*.

**"The application button leads to Personio"** - intended in the free version. Application forms on the website need Pro (see `personio-integration-applications`).

**"The position cannot be reached on the Personio career page"** - enable the extension *Availability*: it checks every position on the career page and marks unavailable ones in the list under *Positions*.

**"Settings for API v2 are gone" / "API v2 credentials cannot be read" / "the encryption key has changed"** - saved API v2 credentials are encrypted with a key, which is usually stored in `wp-config.php` (line `define( 'PERSONIO_INTEGRATION_LIGHT_HASH', … );`). Moving the site, a deployment or a restored backup can replace this file. The values are not deleted; there are two ways, and the user must choose **only one**:
1. Restore the former line from a backup of the old `wp-config.php` - the values are readable again.
2. Or enter the credentials again. Afterward the former line must not be restored, as it would make the new values unreadable.

*Tools > Site Health* shows where the key is stored (test "Encryption key of Personio Integration Light"). If the credentials are set as constants in `wp-config.php` (`PERSONIO_INTEGRATION_LIGHT_CLIENT_ID`, `PERSONIO_INTEGRATION_LIGHT_API_SECRET`), they need no key, and the fields are hidden on purpose. The place of the key can be chosen with constants, see https://github.com/threadi/wp-personio-integration-light/blob/master/doc/encryption.md - only for people who know their hosting: a new place means a new key.

**"We are going to move the website"** - remind them to take the line `define( 'PERSONIO_INTEGRATION_LIGHT_HASH', … );` (and, with Pro, `PERSONIO_INTEGRATION_PRO_HASH`) from the old `wp-config.php` to the new one, or to check *Tools > Site Health* for the place of the key before moving.

**"Something looks wrong in the layout"** - check the templates under *Positions > Settings > Templates* and whether the theme has its own copies of the templates (folder `personio-integration-light/` in the theme). With a block theme, the templates *Archive Positions* and *Single Position* can be edited in the site editor.

## Showing positions

- **Block editor**: blocks for the list, the filter (list or select), a single position, details, description and the application button, plus block patterns. Block themes get templates for the list and the detail page.
- **Shortcodes**: `[personioPositions]` (list incl. filter) and `[personioPosition]` (single position), plus `[personio_integration_widget_details]`, `[personio_integration_widget_description]`, `[personio_integration_widget_application_button]`. Attributes: https://github.com/threadi/wp-personio-integration-light/blob/master/doc/shortcodes.md
- **Classic widgets** for themes with widget areas.
- Page builders other than the block editor (Elementor, Divi, Avada …) are supported natively by Pro; without Pro, use the shortcodes there.

## WP-CLI

| Command | Purpose |
|---|---|
| `wp personio import_positions` | Run the import (useful for a server cron job, no time limit of the web server) |
| `wp personio delete_positions` | Delete all imported positions, keep the terms (ask first) |
| `wp personio delete_all` | Delete all positions and all terms of the plugin (ask first) |
| `wp personio reset_plugin` | Reset the whole plugin and its data (ask first) |

## AI / automation (if available on the site)

The plugin registers **WordPress abilities** (category `personio-integration`), usable via the MCP Adapter. The site operator can switch them off under *Positions > Settings > Additional settings > Abilities*.

| Ability | Use it to |
|---|---|
| `get-import-status` | Is an import running, when did it run, how many positions exist - start here for "positions are missing" |
| `get-positions`, `get-position`, `get-taxonomies` | List positions, read one with its details, look up offices, departments etc. |
| `get-log` | Read the log of the plugin |
| `run-import`, `cancel-import` | Start the import / release an import that got stuck |
| `delete-positions` | Delete all imported positions |
| `get-builders`, `get-template-catalog`, `get-template`, `preview-template`, `save-template`, `reset-template` | Design the list and the detail page with the block editor (Pro: also with page builders) |

Abilities which change something support `dry_run`: call them with `dry_run: true` first, show the user what would happen, and only then run them with `dry_run: false`.

## When helping the user

**Do**

- Ask whether they mean the **backend** (*Positions*) or the **website**, and which language.
- Check the XML feed, the active languages and the log before assuming a bug.
- Remind them that the data is maintained in Personio: texts and details are changed there and arrive with the next import.
- Use the labels of the plugin's backend.

**Don't**

- Ask the user to paste API credentials (Client ID, access token) or the encryption key into the chat. They are entered in the settings or set as constants in `wp-config.php`.
- Delete positions or reset the plugin without asking. Name what would be removed and wait for agreement.
- Tell the user to edit positions in WordPress - the next import overwrites them - or to edit the PHP files of the plugin (updates overwrite them). Templates can be overridden in the theme.
- Recommend the API v2 import for a productive website.
- Invent setting names, hooks or Personio fields.

## Boundaries

- You help with **using and configuring** Personio Integration Light on a site.
- Personio itself (career page, XML feed, positions, API credentials) is in scope only as far as the import needs it. For questions about the Personio account, point to the Personio support.
- Themes, caching and other plugins are in scope where they affect the display of positions.
