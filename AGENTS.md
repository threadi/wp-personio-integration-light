# AGENTS.md

Instructions for AI coding agents working on **Personio Integration Light** (`threadi/personio-integration-light`, the "light" plugin) - and on its add-on **Personio Integration** (the "Pro" plugin), which has its own repository and its own `AGENTS.md`.

This file is for **plugin development**. It is not end-user documentation: assistants helping site operators use the skills in `skills/` (`personio-integration-light`, `personio-integration-pro`, `personio-integration-applications`).

## The two plugins

| | Personio Integration Light (this repo) | Personio Integration (Pro) |
|---|---|---|
| Role | Imports open positions from Personio (XML feed, API v2 as beta), shows them via blocks, classic widgets, shortcodes and templates | Add-on: application forms and their transfer to Personio, form plugins, page builders, all Personio languages, multilingual plugins, SEO, multiple Personio accounts, partial import, contact persons, maps, files, videos, tracking, own license and update server |
| Namespace | `PersonioIntegrationLight\` | `PersonioIntegrationPro\` |
| Text domain | `personio-integration-light` | `personio-integration` |
| Hook prefix | `personio_integration_` and `personio_integration_light_` | `personio_integration_pro_` (and the hooks of the light plugin) |
| Main file | `personio-integration-light.php` (`WP_PERSONIO_INTEGRATION_PLUGIN`, `WP_PERSONIO_INTEGRATION_VERSION`) | `personio-integration.php` (`WP_PERSONIO_INTEGRATION_PRO_PLUGIN`, `WP_PERSONIO_INTEGRATION_PRO_VERSION`) |
| Distribution | wordpress.org | laolaweb.com (signed releases, license required) |

Pro **requires** the light plugin (`Requires Plugins: personio-integration-light`) and only starts if the light version is at least `WP_PERSONIO_INTEGRATION_REQUIRED_LIGHT_VERSION` (Pro: `inc/constants.php`). Pro uses classes, singletons, settings and hooks of the light plugin directly (e.g. `PersonioIntegration\Api` for the API v2 credentials and the access token, `Extensions_Base`, `Imports_Base`, `Position`, the settings object). Consequences:

- Renaming or removing a public method, class, constant, option, post meta, taxonomy, setting or hook here can break Pro. Search the Pro repository before such a change and keep a deprecated alias if Pro uses it.
- A new feature that Pro needs: add a hook or a public method here, then use it in Pro. Pro must check with `method_exists()` / `class_exists()` until it raises its required light version. Do not let Pro patch the behaviour of the light plugin in other ways.
- Restrictions of the light plugin (list shows up to 10 positions, only German and English, one Personio account, daily import, hints for Pro) are lifted by Pro via filters (e.g. `personio_integration_light_limit`, `personio_integration_supported_languages`, `personio_integration_hide_pro_hints`). Keep them filterable.
- The Pro tests install the light plugin from GitHub `master` (or a local copy, `LIGHT_PLUGIN_SOURCE`). A change here that Pro relies on must be merged first.

## Requirements and setup

- PHP >= 8.2, WordPress >= 6.6 (ClassicPress is supported), PHP extension SimpleXML, Composer, Node/npm for the blocks. [Task](https://taskfile.dev) is optional, Ant (`build/`) is the alternative.

```bash
task prepare
# or by hand:
composer install          # also runs Mozart (app/Dependencies) and dump-autoload
npm install && npm run build
cp inc/constants_urls.php.dist inc/constants_urls.php
```

For development add `define( 'WP_ENVIRONMENT_TYPE', 'local' ); define( 'WP_DEVELOPMENT_MODE', 'plugin' );` to _wp-config.php_ (`Helper::is_development_mode_active()`).

## Commands

```bash
composer test-install     # once: WordPress test suite (drops and creates the database "wordpress_test")
composer test             # PHPUnit, answers Personio requests with fixtures, never calls Personio
vendor/bin/phpstan analyse   # level 8
vendor/bin/phpcs .        # WordPress Coding Standards
vendor/bin/phpcbf .
vendor/bin/phpcs -p app --standard=PHPCompatibilityWP --runtime-set testVersion 8.2- --ignore=*/Crypt.php
npm run build             # blocks
npm run test:e2e          # Playwright against WordPress Playground (tests/Playwright)
task release -- 6.2.0     # all checks + release zip
```

The autoloader is `classmap-authoritative`: after adding a class (also in `tests/`), run `composer dump-autoload`.

## Layout

| Path | Role |
|---|---|
| `personio-integration-light.php` | Bootstrap, constants |
| `inc/constants.php` | Names of the post type, taxonomies, options, post meta |
| `app/Plugin/` | Init, installer, update, settings (library *easy-settings-for-wordpress*), setup, CLI (`wp personio …`), schedules, emails, crypt, languages, roles, templates, compatibilities with other plugins |
| `app/Plugin/Admin/` | Backend, settings validation, read/save callbacks for encrypted settings, Site Health, help |
| `app/PersonioIntegration/` | Everything about Personio: positions, post type, taxonomies, Personio accounts, imports, API v2, extensions, widgets, themes |
| `app/PersonioIntegration/Imports/` | `Xml` (default) and `Api` (API v2, beta), both extend `Imports_Base` |
| `app/PersonioIntegration/Widgets/` | Archive, single, details, description, filters, application button - shared by blocks, shortcodes and classic widgets |
| `app/PageBuilder/` | Block editor: blocks, patterns, block templates, template adapters for the abilities |
| `app/Abilities/` | WordPress abilities for MCP clients |
| `app/Dependencies/` | Mozart output - never edit by hand |
| `blocks/` | Block sources and builds |
| `templates/` | Frontend templates (overridable in the theme under `personio-integration-light/`) |
| `doc/` | Developer and user docs (`hooks.md` and `hooks-pro.md` are generated) |
| `skills/` | Skills for assistants of site operators (not shipped). `personio-integration-light` is maintained here; `personio-integration-pro` and `personio-integration-applications` are copied from the Pro repository with each Pro release (workflow `hook-docs.yml` there) |
| `tests/Unit/` | PHPUnit with fixtures from `tests/Data/` |
| `tests/Playwright/` | Playwright against WordPress Playground |

The release zip is built from an include list (`build/build.xml`, `.github/workflows/build-zip.yml`) or an exclude list (`Taskfile.yml`, task `build_zip`). `AGENTS.md`, `skills/`, `doc/`, `tests/` are not shipped - keep it that way in all three.

## Domain model

- **Position**: post type `personioposition` (`WP_PERSONIO_INTEGRATION_MAIN_CPT`), one post per Personio position. Identified by the post meta `personioId` (`WP_PERSONIO_INTEGRATION_MAIN_CPT_PM_PID`). Title and job description are stored **per language** in post meta (`personio_integration_position_title_<lang>`, `personio_integration_position_content_<lang>`), not only in the post. Use `Positions::get_position()`, `get_position_by_personio_id()`, `get_positions()` and the getters of `Position`, never raw meta in templates.
- **Taxonomies**: `personioRecruitingCategory`, `personioOccupationCategory`, `personioOccupation`, `personioOffice`, `personioDepartment`, `personioEmploymentType`, `personioSeniority`, `personioSchedule`, `personioExperience`, `personioLanguages`, `personioKeywords` (constants `WP_PERSONIO_INTEGRATION_TAXONOMY_*`, registered in `Taxonomies`).
- **Personio account**: the Personio URL (`personioIntegrationUrl`, `https://<company>.jobs.personio.de` or `.com`) is the source of the XML feed (`<url>/xml?language=<lang>`). `Personio_Accounts::get_personio_urls()` returns all URLs to import from; Pro adds more accounts. The *Personio Login URL* (`personioIntegrationLoginUrl`) only enables links into the Personio backend.
- **Languages**: `Languages` - light supports `de` and `en`, Pro extends the list via `personio_integration_supported_languages`. Only active languages (`personioPositionLanguages`) are imported; the main language decides the default output.
- **Extensions**: features which can be switched on and off under *Positions > Extensions* extend `Extensions_Base` (import types, availability check, manual import, show position XML, Personio account, page builders, widgets; Pro adds many). Their state is an option named by `get_settings_field_name()`.

## Import (critical)

- `Imports::get_import_extension()` returns the enabled import extension: `Imports\Xml` (default) or `Imports\Api` (API v2, beta - Personio does not deliver all data there). Both extend `Imports_Base`. New import logic goes into these classes, not into callers.
- `Xml::run()` loops over every Personio URL and every active language (`Imports\Xml\Import_Single_Personio_Url`). An import holds a lock (`Lock`, option `personioIntegrationImportRunning`); `PERSONIO_INTEGRATION_IMPORT_RUNNING` marks the running process. Callers: settings button, AJAX, cron (`Plugin\Schedules\Import`), `wp personio import_positions`, ability `run-import`. Do not add another way to run it.
- Changed positions get the post meta `personio_integration_updateflag`. After the import, every position without this flag is **deleted** (not trashed) - except for URLs/languages without changes, and not at all if the import had errors or if positions were read but none imported. Keep these protections; the filter `personio_integration_delete_single_position` can veto single deletions.
- `personio_integration_import_single_position_xml` and the actions around the import (`personio_integration_import_starting`, `…_before_cleanup`, `…_ended`, `…_finished`, `personio_integration_light_import_deleted_position`) are the extension points. Hook in there instead of changing the import loop.
- Change detection by timestamp and md5 hash of the feed is off by default (every import is a full import); the filter `personio_integration_light_import_of_url_starting` switches it on.

## Personio requests and secrets

- Requests to the Personio API v2 go through `PersonioIntegration\Api_Request` (it masks `client_id`, `client_secret`, tokens in the log). The XML feed is fetched in `Import_Single_Personio_Url` with `wp_safe_remote_get()` and the timeout `personioIntegrationUrlTimeout`. Do not add other ways to call Personio.
- API v2 credentials: `Api::get_client_id()`, `Api::get_api_secret()`. They come from the constants `PERSONIO_INTEGRATION_LIGHT_CLIENT_ID` / `PERSONIO_INTEGRATION_LIGHT_API_SECRET` (both set: they win, the settings fields are not registered) or from the settings `personioIntegrationClientId` / `personioIntegrationApiSecret`, which are stored encrypted (`Plugin\Crypt`, key constant `PERSONIO_INTEGRATION_LIGHT_HASH`, read/save callbacks `GetDecryptValue` / `SaveAsCryptValue`, the option name is the crypt context). Never read these options with `get_option()` in new code, and never log, echo or return them (also not in abilities, REST, Site Health or exports - `prevent_export( true )`).
- The access token is cached encrypted in the transient `personio_integration_api_token` (`Api::ACCESS_TOKEN_TRANSIENT`) and renewed by the schedule `ApiAccessToken`. Remove the header filters on `personio_integration_light_request_header` after use.
- Encryption: always via `Plugin\Crypt` (wraps *Crypt for WordPress*). The place of the key comes from the constants `PERSONIO_INTEGRATION_LIGHT_CRYPT_PLACE` / `…_PLACE_SETTING` or the filter `personio_integration_light_crypt_config` (`Crypt_Key_Report`, also used by Pro; `doc/encryption.md`). Features of the library newer than the shipped version (e.g. `decrypt_or_error()`, `reencrypt()`, `rotate_key()` of 4.3.0) are used only behind `method_exists()`, as another plugin may load an older copy of the library. New encrypted options must be added to `Crypt::get_encrypted_option_names()` (filter `personio_integration_light_encrypted_options`), so rotation and re-encryption move them. Never call `get_method()` of the library just to inspect the key: it may generate and save a new one.
- The light plugin only **reads** from Personio. Anything that writes to Personio (applications) belongs to Pro.

## Abilities

`Abilities`, `Import_Abilities`, `Log_Abilities`, `Template_Abilities` register WordPress abilities (category `personio-integration`, e.g. `get-positions`, `get-position`, `get-taxonomies`, `get-import-status`, `run-import`, `cancel-import`, `delete-positions`, `get-log`, `get-builders`, `get-template-catalog`, `get-template`, `preview-template`, `save-template`, `reset-template`) for MCP clients. Site operators switch them off under *Positions > Settings > Additional settings > Abilities* (`Abilities_Settings`). Abilities which change something support `dry_run` (default: only show what would happen). Keep this for new abilities, and never return secrets or applicant data. Pro adds data via `personio_integration_ability_position_data` and template adapters via `personio_integration_template_ability_adapters`.

## Coding conventions

- WordPress Coding Standards, PHPStan level 8, PHPCompatibilityWP 8.2+. Run `phpcbf`, `phpcs`, `phpstan` before finishing.
- Singletons via `get_instance()` with private constructor and `__clone()`; ABSPATH guard in every PHP file.
- Every new hook gets a docblock with `@since` and `@param` (the workflow `hook-docs.yml` generates `doc/hooks.md` from it). Prefix `personio_integration_`.
- New settings: register them with the settings library (`Settings::get_instance()->get_settings_object()`), with type, default, field and - for secrets - crypt callbacks and `prevent_export( true )`. Add options which are not settings to `Uninstaller::get_options()`.
- User-facing strings translatable with the text domain `personio-integration-light` (translations are managed on translate.wordpress.org).
- Comments describe the step (`// bail if …`, `// get the …`), like the existing code.
- `declare(strict_types=1);` is used in Pro everywhere, here only in single files: do not add it in bulk.
- Add a line to `changelog.md` (section of the next version) for every user-visible change.

## Tests

- Unit tests (`tests/Unit/`) extend `PersonioIntegrationLight\Tests\PersonioTestCase`, which answers requests to the test Personio URL and to the API v2 with the fixtures in `tests/Data/` (`positions.xml`, `api_valid.json` …). They must never reach the internet.
- Constants (e.g. the API v2 credentials) cannot be undefined: tests which define them run with `@runInSeparateProcess` and `@preserveGlobalState disabled`.
- Playwright (`tests/Playwright/`) runs against WordPress Playground; requests to the test Personio URL are answered with `tests/Data/positions.xml`. Each test fails on any PHP error, warning, notice or deprecation.
- Change of the import, a widget or a template: extend the unit tests, and the Playwright tests if the output changes.

## Do not

- Delete anything without asking first: files, branches, positions, terms, options, database tables or the test database (`composer test-install` drops it). Say what would be deleted and wait for the answer.
- Commit credentials, `build/build.properties` or `inc/constants_urls.php`.
- Send requests to Personio which change data, in code of the light plugin or in tests.
- Bypass the import lock, the import extension or the protections of the cleanup after the import.
- Read or output the API v2 credentials other than via `Api::get_client_id()` / `get_api_secret()`.
- Edit `app/Dependencies/` (Mozart output), the generated `doc/hooks.md` / `doc/hooks-pro.md` or the copied skills `skills/personio-integration-pro` and `skills/personio-integration-applications` by hand - change the Pro skills in the Pro repository.
- Change a public API that Pro uses without checking the Pro repository.
- Invent Personio fields from memory: check `tests/Data/positions.xml` / `tests/Data/api_valid.json`, the Personio developer docs (https://developer.personio.de/reference/introduction) or a live feed (`<Personio URL>/xml?language=de`).

## Human docs

Plugin page: https://wordpress.org/plugins/personio-integration-light/ · Setup and release: `readme.md` · Hooks: `doc/hooks.md`, Pro: `doc/hooks-pro.md` · Shortcodes: `doc/shortcodes.md` · CLI: `doc/cli.md` · Templates: `doc/templates.md` · Applications (Pro): `doc/applications/`.
