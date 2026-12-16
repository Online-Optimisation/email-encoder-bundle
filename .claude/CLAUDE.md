# Email Encoder (email-encoder-bundle)

A WordPress plugin that hides email addresses and phone numbers from spambots. It ships on WordPress.org as `email-encoder-bundle`. It supports PHP 7.4 and up (Composer's platform is pinned to 7.4.0) and WordPress 4.7 and up. CI runs on PHP 8.4.

## Code map

- `email-encoder-bundle.php`: the plugin header and constants (`EEB_VERSION`, `EEB_PLUGIN_DIR`, `EEB_PLUGIN_URL`). It loads `core/` and the Composer autoloader, and boots the plugin on `plugins_loaded` through `EEB()`.
- `core/class-email-encoder-bundle.php`: the `Legacy\EmailEncoderBundle\Email_Encoder` singleton. It creates the settings, helpers, `Validate`, the encoder form's AJAX handler and the integrations, then `Admin` in wp-admin or `Front` everywhere else.
- `core/includes/classes/`: legacy settings (`Email_Encoder_Settings`: the `WP_Email_Encoder_Bundle_options` option, the email regex, hook names, the `PROTECT_*` constants), helpers and the AJAX endpoint.
- `core/includes/integrations/classes/`: adapters for page builders and other plugins (Divi, Avada, Bricks, Oxygen, WPML, The Events Calendar and more). Each implements `IntegrationInterface`, is listed in `$integrations` in the core class, and can be turned off with the `eeb/integrations/<id>` filter.
- `core/includes/functions/template-tags.php`: the public template functions `eeb_mailto()`, `eeb_protect_content()`, `eeb_protect_emails()`, `eeb_form()` and their deprecated aliases.
- `src/` (PSR-4, namespace `OnlineOptimisation\EmailEncoderBundle\`):
  - `Validate/Filters.php`: content filtering. `filter_page()` takes the whole page, `filter_content()` a fragment; it handles plain emails, mailto and custom href links, input fields, soft attributes, RSS and text-only zones such as `<textarea>` and `<option>`.
  - `Validate/Encoding.php`: the encoding methods (character encoding, the JavaScript methods `encode_ascii` and `encode_escape`, CSS direction, email images) and the builders for protected mailto and href links.
  - `Validate/EncoderForm.php`: the encoder form (`[eeb_form]`), and the post and query-parameter exclusions.
  - `Front/`: `FrontBuffering` (output buffer), `FrontCore` (which hooks get filtered in each protection mode), `FrontEnqueue`, `DisplayEmailImage` (serves the signed `?eeb_mail=…&eeb_hash=…` images) and `Shortcodes/` (one class per shortcode).
  - `Admin/`: the settings page, menu, help tabs, plugin action links and support export.
  - `Traits/PluginHelper.php`: shared accessors (`getSetting()`, `settings()`, `validate()`) and camelCase wrappers around the legacy methods.
- `config/SettingsConfig.php`: every setting, with its id, type, default and label. `config/SafeHtmlConfig.php`: the tags and attributes allowed through `wp_kses`.
- `templates/`: the admin page, help tabs and widgets.
- `assets/`: the JS and CSS the plugin enqueues. `core/includes/assets/` holds copies that some code still loads (see Coding rules).

## How a page gets protected

The `protect` setting picks the mode: 1 is full page, 2 is WordPress filters only, 3 is off. `protect_using` picks the method: `with_javascript`, `without_javascript`, `strong_method` (replace with the protection text) or `char_encode`.

- Full page: `FrontBuffering` starts an output buffer on `init`. When it flushes, it runs the `final_output` filter, where `FrontCore` hooks `Filters::filter_page()`. That protects plain emails in the `<head>` and runs `filter_content()` on the `<body>`.
- Filters only: `FrontCore` hooks `filter_content()` on `the_content`, `widget_text` and the other hooks in its list (filterable with `eeb/frontend/wordpress_filters`).
- Shortcode output is filtered through `do_shortcode_tag` when `protect_shortcode_tags` is on.

Extension hooks start with `eeb/`, for example `eeb/frontend/apply_protection`, `eeb/settings/fields` and `eeb/validate/filter_page_content`.

## Checks

```sh
composer install
composer stan                                # PHPStan level 8 on src/ and core/
vendor/bin/phpcs src/Path/To/Changed.php     # PSR-12 rules in phpcs.xml.dist, src/ only
WP_ROOT=/path/to/wordpress composer test     # the PHPUnit suite
WP_ROOT=/path/to/wordpress vendor/bin/phpunit --filter EncodingTest
```

- CI (`.github/workflows/ci.yml`) runs PHPStan, PHPCS on the changed files in `src/`, PHPUnit on a real WordPress install, and WordPress Plugin Check on the plugin as it ships. All four must pass.
- PHPCS: older files in `src/` still have known issues, so CI lints only the files a change touches. Don't reformat code you aren't changing. `core/` is legacy and isn't linted.
- PHPUnit needs an installed WordPress site with a database: `tests/bootstrap.php` loads `$WP_ROOT/wp-load.php`, then the plugin. `phpunit.xml.dist` defaults `WP_ROOT` to `/var/www/html/public`; set the environment variable, or use a local `phpunit.xml` (gitignored).
- To make a throwaway site, follow the `phpunit` job in `ci.yml`: `wp core download`, `wp config create`, `wp core install`, symlink this checkout into `wp-content/plugins/email-encoder-bundle`, and `wp plugin activate email-encoder-bundle`.
- Where `composer install` can't fetch the dev dependencies, `composer dump-autoload --no-dev` builds the autoloader the plugin needs, and a system PHPUnit 9.6 runs the suite: `WP_ROOT=/path/to/wordpress phpunit -c phpunit.xml.dist`. PHPStan and PHPCS then run only in CI.
- `tests/regression-sweep/sweep.sh` is a manual sweep across themes and plugins on a local DDEV site. It isn't part of CI.

## Writing tests

- PHPUnit 9.6 with yoast/phpunit-polyfills. Tests extend `PHPUnit\Framework\TestCase`, have no namespace, and live in `tests/`, one file per area (`final class EncodingTest`).
- For a bug, write the regression test first and see it fail on `master` for the reported reason, then fix it.
- Tests run against the site's real options. A test that changes plugin settings saves `WP_Email_Encoder_Bundle_options` in `setUp()`, restores it in `tearDown()` and calls `EEB()->settings->reload_settings()` after each change (see `tests/ImageModeMailtoTest.php`).
- To test page-builder markup, feed it through `EEB()->validate->filters->filter_content()` (see `tests/Divi5ReproTest.php`).
- Use `example.com` addresses and 555 phone numbers in tests and fixtures, never real ones.

## Coding rules

- Escape everything you output. Encoded text and attributes end up in HTML and inline JavaScript, and the plugin has shipped XSS fixes. `tests/AttributeEscapingTest.php`, `tests/LinkAttributeSafetyTest.php`, `tests/EncodeMethodSafetyTest.php` and `tests/EncoderFormTest.php` guard them; extend them when you change escaping.
- Request data: `wp_unslash()`, then sanitize. Check the nonce and the capability (`getAdminCap()`) before any write.
- Stay PHP 7.4 compatible: no union types, `match`, named arguments, nullsafe `?->`, enums, `readonly` or constructor promotion.
- New code goes in `src/`, with typed signatures that pass PHPStan level 8. Small fixes in `core/` are fine. After adding a class under `core/`, run `composer dump-autoload` (it is a classmap).
- `assets/js/custom.js`, `assets/js/encoder-form.js` and `assets/css/style.css` have identical copies in `core/includes/assets/`. Change both and compare them with `cmp`. `custom-admin.js` and `style-admin.css` load only from `assets/`.
- User-facing strings go through `__()` or `esc_html__()` with the text domain `email-encoder-bundle`.
- Keep the public API stable, because sites depend on it: the shortcodes (`eeb_mailto`, `eeb_protect_content`, `eeb_protect_emails`, `eeb_form`, and the deprecated `eeb_email` and `eeb_content`), the template functions, the `eeb/` hooks and the setting keys.

## Commits and pull requests

- Commit messages use a lowercase type prefix and a plain summary, for example `fix: keep icon markup intact in protected tel/custom-href links`. Prefixes in use: `fix:`, `ci:`, `build:`, `docs:`, `release:`.
- Commits carry the human author's identity only. Don't add `Co-Authored-By` or other AI trailer lines.
- Branch from `master` and open the pull request against `master`.
- Version numbers (the `Version:` header and `EEB_VERSION` in `email-encoder-bundle.php`, `Stable tag` in `readme.txt`) and the `readme.txt` changelog change only in `release:` commits, not in fix pull requests.
- This repository is public. Keep personal details from support reports (names, email addresses, sites) out of code, tests, commits and pull requests, and don't describe an unreleased security problem in a public issue, commit or pull request.

## Release package

The WordPress.org package leaves out dotfiles and dot-folders (this file is in `.claude/` for that reason), `tests/`, `docs/` and the PHPStan, PHPCS and PHPUnit configs, and ships `vendor/` from `composer install --no-dev --optimize-autoloader`. A new development-only file at the top level must also be excluded in the build step of the Plugin Check job in `ci.yml` and the same step in `release.yml`.

## Releases

Merging a release pull request ships it. A release PR has one `release: X.Y.Z` commit that sets the version in all three places (the `Version:` header and `EEB_VERSION` in `email-encoder-bundle.php`, `Stable tag` in `readme.txt`) and adds a `= X.Y.Z: <Month D, YYYY> =` changelog entry at the top of the changelog in `readme.txt`. When it reaches `master`, `.github/workflows/release.yml` sees a version with no `vX.Y.Z` tag, builds the package, commits it to WordPress.org SVN `trunk` and `tags/X.Y.Z`, then tags the commit `vX.Y.Z` and publishes a GitHub release with that changelog entry. Fix PRs leave the version alone, so merging them ships nothing. On a release PR the same workflow does a dry run and lists the files that SVN `trunk` would gain, change or lose.
