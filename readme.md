# Personio Integration Light

## About

This repository provides the features for the Light version of the WordPress plugin _Personio Integration_. The repository is used as a basis for deploying the plugin to the WordPress repository. It is not intended to run as a plugin as it is, even if that is possible for development.

## AI assistants

* `AGENTS.md` contains the instructions for AI coding agents working on this plugin.
* `skills/` contains the skills for AI assistants of site operators. They are not part of the release zip.
    * `personio-integration-light` is maintained in this repository.
    * `personio-integration-pro` and `personio-integration-applications` are maintained in the repository of Personio Integration Pro and copied here with each Pro release. Do not edit them here.
* Install them in an assistant, e.g.: `npx skills add threadi/wp-personio-integration-light`

## Responsive Disclosure

We take security seriously. If you notice anything that could affect security, please send us a confidential message at [security@laolaweb.com](mailto:security@laolaweb.com).

## Preparations

Add this in your _wp-config.php_ for development:

```
define( 'WP_ENVIRONMENT_TYPE', 'local' );
define( 'WP_DEVELOPMENT_MODE', 'plugin' );
```

You need to install:
* composer
* npm
* nvm

## Usage

After checkout go through the following steps:

### By hand

1. `composer install`
2. `npm i`
3. `npm run build`
4. after that, the plugin can be activated in WordPress.

### Using ant

1. copy _build/build.properties.dist_ to _build/build.properties_.
2. modify the build/build.properties file - note the comments in the file.
3. execute the command in _build/_: `ant init`
4. after that the plugin can be activated in WordPress

### Using Taskfile

1. Run this command: `task prepare`
2. after that, the plugin can be activated in WordPress.

## Release

### From a local environment by hand

1. `composer install`
2. `npm i`
3. `npm run build`
4. `composer test-install`
5. `composer test`
6. `vendor/bin/phpstan analyse`
7. `vendor/bin/phpcbf .`
8. `vendor/bin/phpcs .`
9. Set version nummer in _readme.txt_ and _personio-integration-light.php_.
10. Create the release ZIP with all necessary folders and files.

### From a local environment with ant

1. increase the version number in _build/build.properties_.
2. execute the following command in _build/_: `ant build`
3. after that you will have a zip file in the release directory which could be used in WordPress to install it.

### From a local environment with Taskfile

1. execute the following command in the main directory: `task release -- 5.4.0` - adjust the version number.
2. after that you will find a zip file in the release directory, which could be used in WordPress to install it.

### On GitHub

1. Create a new tag with the new version number.
2. The release zip will be created by a GitHub action. It is only published if the Playwright tests (see below) succeed.

## End-to-end tests with Playwright

The tests in `tests/Playwright` start a WordPress Playground with this plugin and check setup, settings, import and frontend. They need no database and no Personio account: requests to the test Personio URL are answered with `tests/Data/positions.xml`.

### Preparations

1. `composer install`
2. `npm ci && npm run build && npm run global-styles`
3. `npx playwright install chromium` (once)

### Run

`npx playwright test` (or `npm run test:e2e`)

Optional environment variables:

* `PLAYGROUND_WP`: WordPress version, e.g. `6.8`, or the URL of a WordPress zip (default: `latest`)
* `PLAYGROUND_PHP`: PHP version (default: `8.3`)
* `PLAYGROUND_HOME`: where Playground keeps the downloaded WordPress (default: `node_modules/.cache/playground-home`)

Each test fails if the plugin causes a PHP error, warning, notice or deprecation.

## Translations

Translations are managed in the WordPress repository: https://translate.wordpress.org/projects/wp-plugins/personio-integration-light/

For local tests I recommend using [PoEdit](https://poedit.net/) to translate texts for this plugin. But first run `npm run build` to
generate the optimized block build files.

### generate pot-file

Run in the main directory:

`wp i18n make-pot . languages/personio-integration-light.pot --exclude=blocks/show/src/,blocks/list/src/,blocks/filter-list/src/,blocks/filter-select/src/,blocks/application-button/src/,blocks/details/src/,blocks/description/src/,blocks/setup/src/,svn/,deprecated/`

### update translation-file

1. Open .po-file of the language in PoEdit.
2. Go to "Translate" > "Update from POT-file".
3. After this the new entries are added to the language-file.

### export translation-file

1. Open .po-file of the language in PoEdit.
2. Go to "File" > "Save".
3. Upload the generated .mo-file and the .po-file to the plugin-folder languages/

### generate json-translation-files

Run in the main directory:

`wp i18n make-json languages`

OR use ant in build/-directory: `ant json-translations`

### generate optimized PHP file

`wp i18n make-php languages`

## Check for WordPress Coding Standards

### Initialize

`composer install`

### Run

`vendor/bin/phpcs .`

### Repair

`vendor/bin/phpcbf .`

## Check for WordPress VIP Coding Standards

Hint: this check runs against the VIP-GO platform, which is not our target for this plugin. Many warnings can be ignored.

### Run

`vendor/bin/phpcs --extensions=php --ignore=*/vendor/*,*/build/*,*/node_modules/*,*/blocks/*,*/svn/*,*/example/*,*/deprecated/*,*/tests/* --standard=WordPress-VIP-Go .`

## Generate documentation

`vendor/bin/wp-documentor parse app --format=markdown --output=doc/hooks.md --prefix=personio_integration --exclude=Section.php --exclude=Tab.php --exclude=Import.php --exclude=Export.php --exclude=Field_Base.php --exclude=Settings.php --exclude=Page.php --exclude=Widget_Base.php --exclude=Transients.php`

## Analyze with PHPStan

`vendor/bin/phpstan analyse`

## Check PHP compatibility

`vendor/bin/phpcs -p app --standard=PHPCompatibilityWP`

## Check with plugin "Plugin Check"

This runs the plugin check as the plugin check in the WordPress repository does on every plugin update. It should result in no errors.

Hint: do not run this in the development environment, it would also check all dependencies, which is not necessary.
Use a normal WordPress installation with an installed PCP plugin.

`wp plugin check --error-severity=7 --warning-severity=6 --include-low-severity-errors --categories=plugin_repo --format=json --slug=personio-integration-light .`

## PHP Unit tests

### Preparation

Be sure to have run `composer install` or `composer update` before.

Then: `composer test-install`

### Run

`composer test`

## Playwright

See: https://wordpress.github.io/wordpress-playground/guides/e2e-testing-with-playwright/

### Prepare

```
npm install
npx playwright install chromium
```

### Run

`npx playwright test`
