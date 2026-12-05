# WordPress Plugin Boilerplate

A generic, GPL-licensed starting point for developing WordPress plugins with a stable Admin/Public architecture, a local PSR-4 autoloader, modern asset tooling, automated quality checks, disposable WordPress testing and a verified distribution builder.

The repository is a development template, not a finished plugin for submission to WordPress.org. Its generic identity is intentional. Derive a separately named plugin, implement its functionality and complete its metadata before publication.

## Contents

- [Requirements and compatibility](#requirements-and-compatibility)
- [Getting started](#getting-started)
- [Repository structure](#repository-structure)
- [Create a plugin from this boilerplate](#create-a-plugin-from-this-boilerplate)
- [Asset pipeline](#asset-pipeline)
- [Frontend code quality](#frontend-code-quality)
- [PHP foundation](#php-foundation)
- [PHP testing environment](#php-testing-environment)
- [Build & distribution](#build--distribution)
- [Continuous integration](#continuous-integration)
- [Validation and release readiness](#validation-and-release-readiness)
- [Troubleshooting](#troubleshooting)
- [Contributing](#contributing)
- [Credits and license](#credits-and-license)

## Requirements and compatibility

| Component | Requirement or scope |
| --- | --- |
| Plugin PHP runtime | PHP 8.1 or later (declared minimum). |
| WordPress runtime | WordPress 6.1 or later (declared minimum). |
| PHP development tools | PHP 8.3 or another compatible maintained version, Composer 2, required PHP extensions. |
| PHP unit tests | CI covers PHP 8.2–8.5; Pest 2 or 4 depending on the host and dependency resolution. |
| Node.js | 24.x (`>=24 <25`). |
| npm | 11.x (`>=11 <12`). |
| Local WordPress tests | Docker Engine or Docker Desktop, Linux containers, Compose v2 with `up --wait` support, network access. |
| Database for disposable tests | MySQL 8.4, provided by Compose. |
| Operating systems | Cross-platform builder; Windows validation and Linux CI have been reported successful. macOS execution has not been established. |

The plugin runtime does not require Node.js, npm, Composer, Docker or development vendor packages on the WordPress host. It does require its packaged `composer.json` for the custom autoloader. The PHP and WordPress minimums are design targets, not claims that every combination of versions has passed integration testing. Use maintained runtime versions. No exact Node/npm patch versions are prescribed. See [Validation and release readiness](#validation-and-release-readiness) for the scope and limits of the validation matrix.

## Getting started

Obtain a local copy of the repository. Run the following commands from its root in a development environment, not a production site:

```bash
php --version
composer --version
node --version
npm --version
composer install
npm ci
npm run build
```

`npm ci` uses the committed `package-lock.json`. Composer resolves development dependencies when no local `composer.lock` is present. The Composer lockfile remains local by design; do not copy it across incompatible PHP platforms or add it to Git. If an existing local lock cannot satisfy the selected PHP version, review and deliberately resolve the dependencies for that environment rather than bypassing platform or security checks.

For daily frontend development, use `npm run dev` (or `npm run watch`). For a disposable WordPress site, run `composer startplugin` after compiling assets. For a verified installable ZIP, run `composer build`. Quality checks are separate: `composer check` and `npm run lint` never need to succeed before an otherwise valid build can run.

## Repository structure

```text
.
├── .build/                 # Distribution builder, Docker launcher and packaging tests
├── .github/                # CI and inactive WordPress.org deployment template
├── .wordpress-org/         # Listing artwork placeholders
├── admin/
│   ├── assets/src/         # Admin Sass, JavaScript and images
│   ├── assets/css/         # Compiled admin CSS and source map
│   ├── assets/js/          # Compiled admin JS and source map
│   ├── classes/            # PluginInit, Template and Admin classes
│   └── templates/          # Admin PHP templates
├── public/
│   ├── assets/src/         # Public Sass, JavaScript and images
│   ├── assets/css/         # Compiled public CSS and source map
│   ├── assets/js/          # Compiled public JS and source map
│   ├── classes/            # Front namespace classes
│   └── templates/          # Public PHP templates
├── lang/                   # Optional bundled translations
├── tools/                  # Generator-only tools
├── tasks/                  # Gulp tasks, lint tooling and Node tests
├── tests/                  # PHP unit, standalone and integration checks
├── autoload.php            # Custom PSR-4 loader
├── plugin-name.php         # Main plugin bootstrap and version authority
├── uninstall.php           # Explicit uninstall extension point
├── composer.json           # PHP namespace map and development commands
├── config.json             # Asset source/destination configuration
├── gulpfile.js             # Asset task orchestration
├── package.json            # Node development commands and dependencies
├── package-lock.json       # Tracked npm dependency lock
├── .distignore             # Installable ZIP exclusions
├── README.md               # Developer documentation
└── readme.txt              # WordPress.org readme template
```

The image tasks create `admin/assets/images/` and `public/assets/images/` as needed. The distribution builder creates `.build/build_test/<slug>/` and `.build/<slug>.zip`; the Docker launcher uses a separate disposable snapshot. Generated CSS/JS are tracked in this template; review and commit the intended generated outputs with their source changes. Never edit generated assets directly.

## Create a plugin from this boilerplate

Generate a new, fully personalized sibling directory using PHP 8.1+ and Composer 2. No dependency installation or WordPress instance is required for this command.

```bash
composer generate FormCraft
composer generate Super Plugin
```

The first example creates `../formcraft/`; the second creates `../super-plugin/`. Quoting a multi-word name is optional. The generator preserves display-name case and accents, and derives lowercase hyphenated slugs, PHP namespaces, prefixes, constants, text domains and localized JavaScript globals. Spaces, underscores and hyphens are accepted; Latin accents are normalized deterministically. Names that cannot produce portable identifiers, reserved names, paths, shell punctuation and existing destinations are rejected. The technical slug starts with a letter and is limited to 50 characters.

The generator copies only the reviewed canonical file manifest. It personalizes runtime PHP, Composer and npm identity (including the npm lock root), tests, lint/static-analysis configuration, Docker environment variables, source maps, distribution and inactive deployment configuration. It does not modify the source checkout, copy Git history, installed dependencies, local lockfiles, secrets, caches or temporary outputs. The generated project does not contain the generator or its CI checks. Existing metadata that cannot be inferred from the name must be reviewed by the plugin author; the Composer vendor defaults to `local`, actual author/repository details are intentionally not invented, and the original template credit and GPL license are retained. Listing artwork remains placeholder artwork until replaced. The deployment workflow remains disabled.

For direct execution without Composer: `php tools/generate-plugin.php Super Plugin`. After generation, enter the new directory, install dependencies (`composer install`, `npm ci`), run `npm run build`, and run the normal quality and test commands. No automatic installation, Git initialization, push, tag, release or publication occurs. A failed operation cleans up only the newly reserved destination; an interrupted process may require manual removal of its incomplete directory. A generated project is a development starting point, not a publication-ready plugin.

For maintainers, `tools/generator/manifest.json` enumerates the exact files copied and their identity transformation rules. Update it and the generator regression checks when adding or renaming canonical template files. Run `composer test:generator` (or the dependency-free PHP test directly); the existing CI executes these checks across PHP 8.1–8.5 and additionally exercises actual Composer argument forwarding and generated Node regression tests. After `composer install`, run `composer test:generator -- --phpcs` to lint generated fixtures with the installed WordPress Coding Standards; the PHP quality CI job also runs this check. The manual customization reference below remains useful for further identity changes.

Choose a unique lowercase hyphenated plugin slug, a PHP namespace, an identifier prefix and a display name. Start from a separate working copy and repository; do not install multiple unrenamed copies of this template into one WordPress site. The example below uses `example-plugin` and `ExamplePlugin`.

| Identity | Boilerplate | Example |
| --- | --- | --- |
| Main file, slug, text domain | `plugin-name.php`, `plugin-name` | `example-plugin.php`, `example-plugin` |
| PHP root namespace | `BoilerplatePluginName` | `ExamplePlugin` |
| Composer name | `boilerplate/plugin-boilerplate` | `your-vendor/example-plugin` |
| Constants | `BOILERPLATE_DIR_PATH`, `BOILERPLATE_DIR_URL`, `BOILERPLATE_MAIN_FILE` | `EXAMPLE_PLUGIN_DIR_PATH`, `EXAMPLE_PLUGIN_DIR_URL`, `EXAMPLE_PLUGIN_MAIN_FILE` |
| Autoload function | `boilerplate_autoload` | `example_plugin_autoload` |
| JS localized object | `plugin_name_global_params` | `example_plugin_global_params` |
| Nonce action | `boilerplate-nonce` | `example-plugin-nonce` |
| Option names | `boilerplate_flush_rewrite`, `boilerplate_plugin_version` | `example_plugin_flush_rewrite`, `example_plugin_plugin_version` |
| Custom filters | `boilerplate_enqueue_admin_assets`, `boilerplate_enqueue_public_assets`, `boilerplate_sanitize_output` | `example_plugin_enqueue_admin_assets`, `example_plugin_enqueue_public_assets`, `example_plugin_sanitize_output` |

1. Rename the root plugin file. Complete the plugin header, author, description, URI, license, slug and text domain. Keep one root PHP file with a plugin header. Change `Version` there when needed; it is the version authority.
2. Rename namespaces and every corresponding `use` statement, class reference, constant, loader function, nonce action, option and custom filter. Keep both PSR-4 entries in `composer.json`, with `ExamplePlugin\Admin\` mapped to `admin/classes/` and `ExamplePlugin\Front\` mapped to `public/classes/`. Do not replace the custom autoloader or merge the two scopes.
3. Update `PluginInit`'s prefix and localized object, the `Template` text domain, both browser JavaScript sources, and the ESLint global declaration. Update `phpcs.xml.dist` with the new main filename, text domain and global prefix; include the root PHP namespace as an additional allowed prefix when it differs case-insensitively (for example, `example_plugin` and `ExamplePlugin`). Update `phpstan.neon`, the PHP test bootstrap, tests, fixture references and identity-specific assertions in the Node tests and Docker smoke checks. Review the test launcher translation fixture and any hard-coded names. Keep the generic test cases meaningful for the new plugin; do not delete failing assertions simply to pass CI.
4. Update Composer and npm identity, support, author and repository metadata; update `package-lock.json` using `npm install --package-lock-only` after an intentional package identity change, review the diff, then run `npm ci`. Do not use a global search-and-replace on third-party packages, binaries or generated assets. Keep `config.json` paths and compiled bundle names unless there is a specific reason to change them.
5. Replace the `readme.txt` template with the derived plugin's actual description, installation instructions, contributors, changelog, public source URL, and verified WordPress compatibility. Replace listing artwork in `.wordpress-org/` as appropriate and review `.github/FUNDING.yml`. Keep the publication template disabled until explicitly configured for an approved listing.
6. Extend the existing classes and hooks with the actual business logic. Put Admin and Front classes in their respective PSR-4 directories. Implement activation, migrations, deactivation and uninstall behavior according to the plugin's needs; the boilerplate does not invent a data removal policy.
7. Run `npm run build`, validate the identity and check for stale placeholders in the tracked source, run the quality/test commands and install the resulting distribution in a disposable site. Review all Git changes before committing. See the [validation checklist](#validation-and-release-readiness).

The two example PSR-4 entries in the new plugin's JSON would be:

```json
{
  "autoload": {
    "psr-4": {
      "ExamplePlugin\\Admin\\": "admin/classes/",
      "ExamplePlugin\\Front\\": "public/classes/"
    }
  }
}
```

## Asset Pipeline

The build tools require Node.js 24.x and npm 11.x, without pinning minor or patch releases. Install the locked dependencies with `npm ci`. Use `npm install` when intentionally updating dependencies, and commit the resulting `package-lock.json`.

| Command | Description |
| --- | --- |
| `npm run build` | Synchronize the plugin version and build all assets. |
| `npm run dev` / `npm run watch` | Build and watch both asset scopes. |
| `npm run watch:admin` / `npm run watch:public` | Build and watch one scope. |
| `npm run build:admin` / `npm run build:public` | Build one scope and exit. |
| `npm run build:css` / `npm run build:js` / `npm run build:images` | Build one asset type in both scopes. |
| `npm run clean` | Remove known CSS/JS bundles, source maps and unchanged, tracked image outputs. |
| `npm run rebuild` | Explicitly clean generated assets and then build. |
| `npm run version:sync` | Synchronize npm versions and the readme stable tag from the plugin header. |
| `npm run test:build` | Run dependency-independent pipeline unit tests. |
| `npm run test:assets` | Test real Sass, JavaScript and image processing. |
| `npm run test:watch` | Test recovery from real compiler errors in an isolated temporary project. |

The original Gulp tasks remain available, including `npx gulp watch`, `sass-compile`, `sass-compile-admin`, `js-compile`, `js-compile-admin`, `imagemin`, `imagemin-admin` and `sync-version`. Linting is independent of asset compilation. Build commands fail on actual compilation errors; watch mode reports compiler errors and retries on subsequent changes without deleting the last successful output. `clean` and `rebuild` explicitly remove generated assets, so use an ordinary build or watch to retain the previous output if compilation fails. Do not run clean or a separate build concurrently with a watcher.

### Styles and JavaScript

Sass compiles only `admin.scss` and `public.scss`, using their `@use` and `@forward` dependencies. CSS and JavaScript bundles include relative source maps with embedded sources. JavaScript files are discovered recursively and ordered by their relative paths. To prioritize exact files, optionally add the following properties to `config.json` (only list files that actually exist):

```json
{
  "adminJSOrder": ["utilities.js", "admin.js"],
  "publicJSOrder": ["utilities.js", "public.js"]
}
```

Unlisted files follow in deterministic order. Duplicate or unknown entries produce a compilation error. These are classic browser scripts, not ES module bundles; minification does not transpile syntax for older browsers. Restart the watcher after editing `config.json`.

### Images and generated files

JPG/JPEG, PNG, GIF, WebP, AVIF and SVG assets retain their names and relative subdirectories. JPEG uses quality 80 with orientation correction; PNG and static WebP use lossless compression where supported. Re-encoded raster files replace their input copy only when smaller. GIF, animated PNG/WebP and AVIF are copied without re-encoding to protect animation, timing and format features. SVG optimization is deliberately conservative to preserve IDs, viewBox, accessibility and references; advanced SVGs with scripts, foreign objects, document types or XML stylesheets are copied unchanged. Unsupported files, including PHP placeholders, are not copied.

Image ownership is recorded locally in `.build/asset-cache/` (ignored by Git). When a source is removed, the next successful image build deletes its previously generated output only if the output has not been modified manually. Untracked images, including legacy outputs from before ownership tracking, are left untouched. Keep image originals in the source directory; do not edit generated copies. Asset paths remain configurable inside their respective `admin/assets/` and `public/assets/` directories, must be disjoint, and cannot traverse symbolic links or junctions below the project root.


## Frontend Code Quality

ESLint 10 and Stylelint 17 are optional development diagnostics, not compilation requirements. They use their local project installations and ESM configuration files. No global CLI, formatter, Git hook, framework or transpiler is required.

| Command | Description |
| --- | --- |
| `npm run lint` | Analyze JavaScript and SCSS; always run both checks. |
| `npm run lint:js` | Analyze JavaScript only. |
| `npm run lint:css` | Analyze SCSS only. |
| `npm run lint:fix` | Explicitly apply supported fixes to both source types. |
| `npm run lint:js:fix` | Explicitly apply JavaScript fixes. |
| `npm run lint:css:fix` | Explicitly apply SCSS fixes. |
| `npm run check` | Alias for the read-only frontend quality checks. |
| `npm run test:lint-policy` | Test source discovery, scope safety and isolation from build commands without external lint libraries. |
| `npm run test:lint` | Test real ESLint/Stylelint diagnostics, explicit fixes, build and watch independence in temporary projects. |

### Lint and compilation are independent

`build`, `dev`, `watch`, scope-specific builds, `clean`, `rebuild` and the original Gulp tasks never invoke lint or autofix. A lint failure, missing linter or invalid lint configuration cannot prevent an otherwise valid asset build or watch. A real compiler error remains a compilation error. Lint-only commands exit with status 1 when errors or tool failures are reported, and status 0 when there are only warnings or no diagnostics. Combined checks report both languages even if the first check fails. They do not call the build. Source files are read-only unless a `:fix` command is requested; review the resulting Git diff before committing.

### Source scope and conventions

Lint discovers `.js` and `.scss` recursively in the Admin and Public origins declared in `config.json`, including Sass partials. It excludes minified JavaScript sources, generated output directories and unrelated files; symlinked source roots and overlapping output paths are rejected. Browser JavaScript is parsed as classic scripts, with modern syntax, browser and jQuery globals and common WordPress globals (`plugin_name_global_params`, `wp`, `ajaxurl`, and others; `global_params` remains recognized for legacy code). Declare additional localized script objects in `eslint.config.js` or with file-level ESLint global declarations when deriving a plugin. Unused variables and `prefer-const` are warnings rather than errors. The starter JavaScript may report an unused-variable warning until its placeholder is used. The default commands analyze frontend sources only; the ESLint configuration also supports inspecting ESM tooling directly in an editor or through the local ESLint CLI.

Stylelint uses the recommended SCSS configuration rather than enforcing an opinionated formatting standard. Consecutive duplicate declarations with different values remain available for browser fallbacks. Existing `.editorconfig` settings remain the formatting authority for tabs, indentation, LF and UTF-8. Configure editor formatting through EditorConfig, not by introducing a mandatory formatter. Review lint exceptions in the local configuration when a derived plugin uses additional syntax or conventions.

When adding or updating development dependencies, run `npm install` to synchronize `package-lock.json`, review the dependency changes and commit the lockfile. After that, use `npm ci` for reproducible installations. Never use `npm audit fix --force` without reviewing the proposed dependency changes and validating the build.

## PHP Foundation

The plugin runtime targets PHP 8.1 or later and WordPress 6.1 or later. These are compatibility targets, not a recommendation to run an unsupported PHP release. Use a maintained PHP version for development and production. The plugin header, WordPress.org readme and Composer PHP requirement use the same minimum. Development dependencies have their own platform requirements.

### Namespaces and autoloading

The Composer PSR-4 mapping remains the authoritative definition of the two namespaces:

```json
{
  "autoload": {
    "psr-4": {
      "BoilerplatePluginName\\Admin\\": "admin/classes/",
      "BoilerplatePluginName\\Front\\": "public/classes/"
    }
  }
}
```

The custom `boilerplate_autoload()` reads the packaged `composer.json` from the requested local plugin directory. It registers one loader per canonical directory, checks the most specific namespace first, supports multiple relative class directories and stops at the first matching readable file. It rejects invalid class names and class paths escaping their configured local directories. No WordPress Filesystem initialization or Composer `vendor/` is required for these plugin classes. Keep `composer.json` in the production package. If a derived plugin requires third-party runtime Composer packages, its developer must explicitly load the Composer autoloader and include the required production dependencies in the distribution.

### Initialization, translations and assets

`PluginInit::get_instance()` remains the singleton entry point registered on `plugins_loaded`. It registers translations on `init` using the plugin's root `lang/` directory. The template uses `plugin-name` as the text domain and slug placeholder consistently; replace these when deriving a plugin. WordPress.org translations are managed by WordPress; the local directory supports bundled translations when appropriate.

The existing Admin/Public asset handles, filenames, jQuery dependency and footer loading are preserved. Missing files are not enqueued. Asset versions follow the `Version` header in the main plugin file. If `SCRIPT_DEBUG` is enabled, each existing asset uses its file modification time instead for development cache busting. `assets_exists()` accepts safe relative names within the relevant CSS/JS directory.

The default behavior still loads assets across the selected Admin or Public scope. To limit loading, use the optional filters in the derived plugin:

```php
add_filter( 'boilerplate_enqueue_admin_assets', static function ( bool $enabled, string $hook_suffix ): bool {
	return $enabled && 'settings_page_plugin-name' === $hook_suffix;
}, 10, 2 );

add_filter( 'boilerplate_enqueue_public_assets', static function ( bool $enabled ): bool {
	return $enabled && is_page( 'example' );
} );
```

Localized script data is available as `plugin_name_global_params` rather than the generic `global_params` object. The `ajax_url`, `home_url` and `nonce` keys are unchanged; the nonce is prepared at enqueue time. When deriving a plugin, use a unique JavaScript identifier and update the PHP object name, both JavaScript entrypoints and the ESLint globals declaration consistently. Do not keep a shared legacy global alias. Run `npm run build` after renaming.

`PluginInit::ajax_check_referer()` preserves the existing nonce action and field. Administrative requests must also have `manage_options`; public requests still validate the nonce. A nonce is not a substitute for authorization, so derived actions must enforce the capabilities and ownership checks appropriate to their functionality. Activation continues to schedule a one-time admin rewrite flush and records the initial installed version. The rewrite flush runs at `init` priority 99. Deactivation and migration methods remain extension points; update the stored version only after successful migrations.

### Rendering templates

The existing template interface and `boilerplate_sanitize_output` filter remain available:

```php
use BoilerplatePluginName\Admin\Template;

Template::render( [
	'template' => 'components/example.php',
	'args'     => [ 'title' => 'Example' ],
], false );
```

The second argument selects `admin/templates/` when true and `public/templates/` otherwise. Template paths must be relative, end in `.php` and resolve to readable files in the selected template directory. Absolute paths, traversal segments, stream wrappers and escaping symlinks are rejected; missing or invalid templates display the translated fallback. Keep template directories as regular directories inside the plugin. Template arguments remain available as `$template['args']`. Escape dynamic values within templates according to their output context. Output is filtered with WordPress KSES and the existing allowlist extension hook; semantic HTML, common ARIA attributes, `data-*` attributes and additional form controls are supported. Inline event handlers such as `onchange` are not allowed by default; register JavaScript listeners instead. Only trusted plugin code should extend the allowlist or execute as a PHP template.

### Foundation smoke checks

```bash
php tests/foundation-check.php
# Equivalent Composer command:
composer test:foundation
```

These checks require only PHP CLI; they exercise the actual plugin classes with small WordPress API doubles and temporary fixtures. They validate the namespace mapping, bootstrap hooks, class resolution, template containment, the KSES allowlist contract, asset loading/versioning, nonce calls and activation behavior. Symlink-specific assertions are skipped when the host does not permit symlink creation. They do not replace real WordPress integration, Plugin Check, PHPStan or PHPCS. Use the disposable WordPress environment below to verify actual rendering, translations, enqueues and activation. The foundation checks do not modify the real plugin assets or database.

## PHP Testing Environment

The test environment is independent of frontend compilation and production distribution. The plugin runtime still supports PHP 8.1+ and WordPress 6.1+ as compatibility targets. Development tools can have higher requirements: use PHP 8.3 or another maintained compatible version, Composer 2, and the extensions required by the selected development packages (including DOM/XML, mbstring and tokenizer). Pest 2 uses PHPUnit 10; recent Pest 2 releases require PHP 8.2 or later. The development dependency also permits Pest 4 (PHP 8.3+), which uses PHPUnit 12 and allows a PHP 8.5-compatible ParaTest release. The PHP 8.2 runner can still resolve Pest 2; on PHP 8.3 or later Composer may select Pest 4. The runtime minimum remains PHP 8.1. Composer resolves packages for the host PHP platform; `composer.lock` retains the existing unversioned policy. Do not bypass security advisories or platform requirements if dependency resolution fails. For coverage, enable Xdebug in coverage mode or PCOV. PHPStan analyzes against PHP 8.1 using the WordPress extension and a small constants-only bootstrap; it does not load a real WordPress site or run plugin initialization hooks.

```bash
composer validate --no-check-publish
composer install
composer audit
composer test:foundation
composer test:environment
composer test
composer phpcs
composer phpstan
```

| Command | Purpose |
| --- | --- |
| `composer test` | Run the Pest unit suite with Brain Monkey and the actual PHP classes. No database required. |
| `composer test:foundation` | Run dependency-free foundation checks with WordPress API doubles. |
| `composer test:environment` | Run dependency-free process, snapshot and launcher checks; Compose commands are simulated. |
| `composer generate Super Plugin` | Generate a personalized sibling plugin without dependencies. |
| `composer test:generator` | Run dependency-free generator checks; use `-- --composer --node` for optional integration checks. |
| `composer test:coverage` | Run Pest with coverage for the Admin/Public classes and custom autoloader. Requires Xdebug or PCOV. |
| `composer phpcs` | Report WordPress Coding Standards diagnostics without modifying source files. |
| `composer phpcbf` | Explicitly apply supported PHP coding-standard fixes. Review the diff before committing. |
| `composer phpstan` | Run static analysis with WordPress stubs. |
| `composer check` | Run PHPCS followed by PHPStan, stopping on the first failure. Unlike the previous implementation, it never invokes PHPCBF. |
| `composer startplugin` | Create a disposable WordPress site, activate the plugin and Plugin Check, run smoke checks and follow logs until interrupted. |
| `composer test:wordpress` | Run the same real WordPress smoke checks non-interactively, then clean up. |
| `composer test:plugin-check` | Run real WordPress smoke checks and Plugin Check diagnostics, then clean up and return the command status. |
| `composer build` | Compile assets and create a verified distribution ZIP; packaging remains separate from the testing environment. |
| `composer test:distribution` | Run the Node-based distribution regression suite in temporary projects. |

### Local WordPress with Docker

Install Docker Engine or Docker Desktop with Compose v2 supporting `up --wait` and `--wait-timeout`. Use a local Docker engine with access to the checkout and Linux containers. The default services are `wordpress:php8.3-apache`, `wordpress:cli-php8.3` and `mysql:8.4` (MySQL LTS). The CLI image already contains WP-CLI; it shares WordPress files and database settings with the Apache container and uses UID/GID 33 for the Debian-based WordPress image. No WP-CLI download into the plugin is needed. The images use configurable tags rather than requiring a particular patch version. The database uses a dedicated non-root WordPress account. All credentials are disposable local test credentials; never reuse them for production. The site is exposed on IPv4 loopback only; the database has no published port. Internet access is needed to obtain Docker images and install Plugin Check from WordPress.org.

From the repository root:

```bash
npm ci
npm run build
composer startplugin
```

The launcher identifies the single root PHP file with a `Plugin Name` header and uses its lowercase filename as the plugin slug. The checkout directory may have a different name. It makes a disposable snapshot under `.build/test-runs/wpbb-<random-id>/`, including the Composer manifest, runtime classes and compiled assets but excluding development tools, source assets and caches. It does not rebuild assets automatically: run the asset build again before starting a new session if source files changed. Changes to the real checkout are not live-mounted. The host snapshot is mounted read-only at `/tmp/plugin-source` and copied into the disposable named WordPress volume with ownership `33:33` (the web server and WP-CLI user). Both WordPress and WP-CLI use that writable installed copy, so plugins can be installed, updated or deleted through WordPress without changing the host checkout. The snapshot is for testing, **not** a production distribution artifact. If a derived plugin needs production Composer dependencies, explicitly adapt its test snapshot to include the required runtime vendor files and load its production autoloader; this generic boilerplate has none.

The runner validates Compose configuration, waits for the database's authenticated health query and the WordPress HTTP listener, installs WordPress via WP-CLI, activates both plugins, and checks their activation and real WordPress behavior. It verifies the installed version, translation hook and a temporary MO catalog, Admin/Public assets and localized data, template output with KSES and traversal rejection, actual nonce and capability checks, deactivation/reactivation and the pending rewrite flag. The smoke checks also verify writable installed plugin directories and delete a separate disposable plugin with nested files using the WordPress plugin deletion API. The two temporary template fixtures and translation catalog are removed from both the installed copy and the host snapshot before Plugin Check or interactive use. The integration checks use the generic boilerplate identity and contracts; adapt them alongside the identity when deriving a plugin.

When the startup checks succeed, open `http://localhost:8181/wp-admin/` with the test username `root` and password `root`. The launcher tries to open the browser automatically, then follows Compose logs. Press Ctrl+C to stop the session and delete only its own containers, network and named data volumes. Wait for `Isolated environment removed.` before closing the terminal. On Windows, Docker subprocesses use their own process group so the PHP launcher can handle console interrupts and run scoped cleanup. Each run uses a unique project name; no global Docker pruning occurs. WordPress uses `WP_DEBUG`, `SCRIPT_DEBUG`, debug logging, and the local environment type. The plugin's WordPress data is discarded when the session is cleaned up.

### Configuration overrides

All settings are optional environment variables. Override the WordPress and CLI images together when changing the PHP version; the Apache image must remain Debian-based and expose port 80, and the CLI image must be compatible with it. The default database image uses MySQL 8.4's current authentication mechanism. Use an explicit supported WordPress tag when testing a specific release; using the default PHP-tagged image does not prove compatibility with every WordPress version.

| Variable | Default |
| --- | --- |
| `WPBB_TEST_PORT` | `8181` |
| `WPBB_TEST_WORDPRESS_IMAGE` | `wordpress:php8.3-apache` |
| `WPBB_TEST_CLI_IMAGE` | `wordpress:cli-php8.3` |
| `WPBB_TEST_MYSQL_IMAGE` | `mysql:8.4` |
| `WPBB_TEST_OPEN_BROWSER` | Enabled; set `0` to disable |

PowerShell example:

```powershell
$env:WPBB_TEST_PORT = '8182'
$env:WPBB_TEST_OPEN_BROWSER = '0'
composer startplugin
```

Bash example:

```bash
WPBB_TEST_PORT=8182 WPBB_TEST_OPEN_BROWSER=0 composer startplugin
```

For an unattended check that cleans itself up:

```bash
composer test:wordpress
composer test:plugin-check
```

Plugin Check uses its documented CLI bootstrap (`--require` pointing to `plugin-check/cli.php`) to include runtime checks supported by the installed version. Its diagnostics are independent of compilation; the boilerplate's placeholder plugin header/readme and unfinished distribution metadata may still produce findings. Investigate the real output; do not ignore findings or claim WordPress.org readiness based on a mock run. Use `composer startplugin` for interactive inspection regardless of Plugin Check diagnostics. For manual testing, open Plugin Check under WordPress Tools and choose the test plugin.

### Troubleshooting and cleanup

- `docker compose version` must succeed. Start Docker Desktop or the Docker daemon before running the launcher. Upgrade Compose if it does not support `--wait`.
- If the port is already occupied, set `WPBB_TEST_PORT` to a different local port. The database and other Docker projects are not removed.
- If image pulls or WordPress installation fail, check Docker networking, the registry and WordPress.org access. Startup waits are bounded; command failures exit nonzero, print recent logs when possible and attempt cleanup.
- If an asset check fails, run `npm run build` and verify both CSS and JS outputs exist in their usual directories. No lint command is required for asset compilation.
- PHP source files use LF line endings on every platform. The `.gitattributes` rule keeps PHP checkouts consistent with WordPress Coding Standards, including on Windows.
- Use `composer test:coverage` only with an enabled coverage driver (for Xdebug, set `XDEBUG_MODE=coverage`). Run `composer phpcs` and `composer phpstan` individually if the combined check stops at PHPCS. Do not apply fixes automatically.
- A normal Ctrl+C requests cleanup and may return exit status 130. If a Windows terminal or Composer wrapper intercepts Ctrl+C, use `php .build/build.php startplugin` to launch directly from the repository root on the next run. Closing the terminal window or forcibly terminating its processes is not a graceful stop. If the process is forcibly killed, signal handling is unavailable, or Docker cleanup fails, copy the session-specific recovery command printed at startup. It includes the random Compose project name and exact session configuration. After successful manual `down --volumes --remove-orphans`, delete only that session's directory. Do not run `docker system prune` or remove another project's containers/volumes. No global Docker cleanup is performed by this launcher.

The official [WordPress container images](https://hub.docker.com/_/wordpress), [MySQL images](https://hub.docker.com/_/mysql), [Docker Compose startup reference](https://docs.docker.com/reference/cli/docker/compose/up/), [Plugin Check CLI documentation](https://github.com/WordPress/plugin-check/blob/trunk/docs/CLI.md) and [PHPStan WordPress extension](https://github.com/szepeviktor/phpstan-wordpress) describe the underlying tools. Unit tests, dependency-free checks and actual WordPress integration are distinct validation layers; run them all before asserting compatibility.


## Build & Distribution

The local distribution builder is shared by Windows, Linux and macOS. It uses the project's Node.js 24.x runtime, the existing Gulp installation and Node standard-library ZIP primitives. No global `zip`, `rsync`, Bash, PowerShell or additional PHP extension is needed for `composer build`. The legacy Bash and PowerShell entrypoints are still available and delegate to exactly the same builder.

### Commands

```bash
npm ci
composer build
composer test:distribution
```

`composer build` compiles the assets through the installed Gulp CLI, synchronizes version metadata, collects the distribution files, writes and verifies a ZIP, and replaces the previous successful staging tree and archive. It never executes lint, autofix, Docker, dependency installation, Git commands, deployment or release publication. Compilation errors produce a nonzero exit status before an archive is published. `composer test:distribution` exercises the packaging implementation using temporary projects, including a simulated local compiler process; it requires Node.js but no Docker or frontend dependencies.

All supported distribution entrypoints use the same code and output paths:

| Command | Purpose |
| --- | --- |
| `composer build` | Preferred cross-platform command. |
| `node .build/distribution.js` | Direct equivalent without Composer. |
| `bash .build/build.sh` | Legacy Unix entrypoint. |
| `powershell -File .build/build.ps1` | Legacy Windows entrypoint; use `pwsh` if appropriate. |

The plugin slug comes from the single root PHP file with a WordPress plugin header, not from the checkout directory. With `plugin-name.php`, the generated files are:

```text
.build/
├── build_test/
│   └── plugin-name/
│       ├── plugin-name.php
│       ├── composer.json
│       └── ...
└── plugin-name.zip
```

The ZIP has one top-level plugin directory and contains regular files only. Its staging tree contains the same bytes as the archived files. A successful build prints the version, file count and SHA-256 checksum. Entries are sorted, use fixed ZIP timestamps and regular-file permissions, and use DEFLATE where beneficial. Identical input bytes and equivalent compression implementations produce identical archives; line-ending conversions, source-map changes or different compression implementations can change bytes. Classic ZIP is limited to fewer than 65,535 files and this in-memory builder limits total input to 256 MiB; larger projects must adapt the packaging mechanism rather than silently generate a partial archive.

The archive is reopened and checked against the expected names, sizes, CRC-32 values and original bytes. Compilation, validation or packaging failure leaves an earlier successful archive untouched. Replacing the archive and staging directory uses rollback on ordinary errors. Do not run a watcher or modify the checkout during packaging. A lock prevents concurrent distribution builds. If a process was forcibly terminated, inspect `.build/distribution.lock/` and `.build/distribution-*/` and confirm that no builder is active before manually clearing a stale lock; retain any recovery backups until the earlier artifact is restored. Do not use a global cleanup command.

### Distribution policy

The ZIP for the repository and the installable ZIP are different artifacts. The repository retains readable frontend source, build tooling, tests, GitHub workflows, documentation and the NPM lockfile. The installable ZIP retains the runtime PHP classes and templates, plugin bootstrap, `autoload.php`, `composer.json` (required by the existing autoloader), `LICENSE`, `readme.txt`, translations, compiled CSS/JavaScript, source maps and generated images. WordPress.org listing assets in `.wordpress-org/` belong to the listing, not the installable ZIP.

`.distignore` controls development exclusions. The builder accepts blank lines, comments beginning with `#`, literal path or basename rules, and `*`/`?` wildcards within a path component. Paths use forward slashes, optional leading/trailing slashes and case-insensitive matching; a slashless unanchored rule matches basenames at any depth, and a slash-containing rule is relative to the project root. Negation, bracket expressions, `**` and path traversal are rejected rather than interpreted differently across platforms. The configured source origins and safety exclusions (such as `.build`, `.git`, `node_modules`, `.env*` matching `.env` or `.env.*`, and temporary archives) are additionally excluded. Review project-specific runtime files and secrets before distributing any derived plugin. Included symbolic links and junctions are rejected.

Frontend source directories and developer tools are intentionally excluded from the installable ZIP. Before any WordPress.org submission of a derived plugin, replace the development placeholder in `readme.txt` with the actual maintained public development repository URL, including access to the exact release's readable source and build tools/instructions. Source maps are helpful for debugging but do not replace that public access requirement. See [WordPress.org Detailed Plugin Guidelines, guideline 4](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/#4-code-must-be-mostly-human-readable). This generic boilerplate has placeholder metadata and is not a ready-to-publish plugin; a locally verified ZIP is not WordPress.org approval.

### Composer runtime packages

The generic boilerplate has no runtime Composer libraries: only `php` is required, so `vendor/` is excluded even when development dependencies are installed. The existing `composer.lock` policy is unchanged (local and ignored by Git); the NPM lockfile remains versioned. The distribution builder never resolves or updates dependencies.

If a derived plugin introduces runtime Composer packages, explicitly load the production `vendor/autoload.php` in the plugin bootstrap as needed, and prepare a clean production-only vendor directory in a separate working copy. Run `composer validate`, `composer install --no-dev --prefer-dist --no-interaction` and check the platform requirements before packaging. Set `WPBB_BUILD_INCLUDE_VENDOR=1` only for that derived plugin, then run `composer build`. On PowerShell use `$env:WPBB_BUILD_INCLUDE_VENDOR = '1'`; on Bash use `WPBB_BUILD_INCLUDE_VENDOR=1 composer build`. The builder requires actual runtime requirements, `composer.lock`, `vendor/autoload.php`, and installed Composer metadata with `dev: false` and production package names/versions matching the lockfile. This is a metadata guard, not a replacement for a clean production install, auditing or runtime testing. Do not include stale files in vendor. No development vendor is bundled by default. The CI distribution job uses this same builder. A future WordPress.org deployment must explicitly follow this same runtime-vendor policy.

### Version synchronization

Change the plugin header `Version` to the intended release version. `npm run version:sync` and the asset/distribution build synchronize `package.json`, the root and top-level versions in `package-lock.json` when present, and the single `Stable tag` in `readme.txt` when present. Distribution requires the lockfile and readme and verifies that their versions match the plugin header. When already synchronized, the files are not rewritten. Dependency ranges and resolutions, Composer lockfile, WordPress compatibility declarations and historical changelog entries are not modified. Update the actual changelog and public release metadata deliberately; do not invent a compatibility claim or publish solely because a ZIP was built.


## Continuous Integration

The active `.github/workflows/code-quality.yml` workflow runs on branch pushes (including feature branches), pull requests and manual dispatch once the workflow is available on the default branch. Tag pushes do not trigger CI. Jobs run independently on GitHub-hosted Linux runners with read-only repository permissions; checkout does not retain Git credentials. There is no autofix, automatic commit, tag, GitHub release or WordPress.org publication. A newer run for the same event and ref cancels an older one. Failed checks remain failures, and matrix jobs do not cancel one another on failure.

| Job | Environment | Checks |
| --- | --- | --- |
| PHP foundation | PHP 8.1–8.5 | Syntax of tracked PHP files, standalone foundation and environment checks. |
| PHP quality | PHP 8.3, Composer 2 | Manifest validation, fresh development dependencies, Composer audit, PHPCS and PHPStan. |
| PHP unit tests | PHP 8.2–8.5, Composer 2 | Pest 2 or 4 with development dependencies resolved for each PHP version; PHP 8.5 requires a compatible Pest 4 dependency set. |
| Frontend quality | Node 24.x, npm 11.x | `npm ci`, `npm audit`, ESLint and Stylelint. |
| Frontend and build tooling tests | Node 24.x, npm 11.x | Pipeline, real asset compilation, watch recovery, lint policy and real lint tooling tests. |
| Build and distribution | Node 24.x, npm 11.x, PHP 8.3 | `composer build`, distribution regression suite, repeated-build SHA-256 check and artifact upload. |
| WordPress and Plugin Check | Current official WordPress and WP-CLI images for PHP 8.2–8.5, MySQL 8.4 | Asset compilation and `composer test:plugin-check`, including the real smoke checks and isolated cleanup. |

The foundation matrix includes PHP 8.1 as the declared runtime floor, without installing Pest or other development packages there. The development matrix is separate from runtime support. The WordPress matrix uses the existing disposable Docker launcher, and the smoke output records the actual WordPress and PHP versions. Floating container tags test the WordPress versions supplied by those images, not every historical release. In particular, the current Plugin Check requires WordPress 6.3 or later; this CI matrix does not establish a real WordPress 6.1 integration result. The declared minimum is unchanged and needs its own compatibility validation. The configured CI matrix has been reported successful, including PHP 8.5 after allowing Pest 4. A successful run records the checks for that commit and the resolved environment, not every possible dependency or WordPress version. Linux CI does not replace local Windows or macOS validation.

### Dependency policy

The setup actions use `.nvmrc` and check the Node/npm major versions. Node 24 ships npm 11; a mismatch is reported as an error rather than silently accepting an unsupported runtime. All NPM jobs use the tracked `package-lock.json` with `npm ci`. The setup-node cache is the package download cache, not `node_modules`. The generic project intentionally does not track `composer.lock`; each PHP development job resolves dependencies on its own runner using `composer install`. Therefore PHP development resolution is not lockfile-reproducible across runs. Do not restore a vendor directory across PHP versions or commit the CI-generated Composer lockfile. Do not bypass security or platform requirements to force a passing job. Audit failures are surfaced for review.

### Build artifacts and failures

The distribution job has no dependency on lint or other test jobs. It invokes the existing `composer build` command rather than introducing another packager, executes the distribution test suite and checks that a second build produces the same SHA-256. A successful distribution job uploads the installable ZIP and `SHA256SUMS` as the `plugin-distribution` Actions artifact for 14 days. It is a test artifact, not a release or a deployment authorization. Download it from the workflow run, extract the Actions artifact wrapper, verify the inner ZIP with `sha256sum --check SHA256SUMS` (or compare its hash with PowerShell `Get-FileHash -Algorithm SHA256`), and install the inner ZIP in an isolated WordPress site. The checksum verifies artifact bytes, not the authenticity of an untrusted workflow.

A lint or audit failure does not prevent other quality checks after a successful dependency install, and cannot suppress the independent build job. A failed compilation, distribution test or repeat-build verification prevents artifact upload. Inspect the individual failed job and reproduce its existing Composer/NPM command locally. Do not use autofix or change dependency ranges merely to make CI green. The workflow never pushes generated files back into the repository.

### WordPress.org deployment is inactive

`.github/workflows/wporg-plugin-deploy.yml.disabled` is a non-executable template. GitHub only recognizes `.yml` and `.yaml` workflow files, so the final `.disabled` suffix is deliberate. Remove any older `wporg-plugin-deploy.disabled.yml` file when upgrading; that name still ends in `.yml` and is an executable workflow. The template has no push or tag trigger and no GitHub release step.

Do not enable it for the generic boilerplate. For a derived plugin with an approved WordPress.org listing, reviewed metadata, readable public source, valid distribution and explicit publication authorization, configure a protected `wordpress-org-publication` GitHub environment with required reviewers, restricted release tags and environment-scoped `SVN_USERNAME` / `SVN_PASSWORD` secrets. Set `WPORG_PLUGIN_SLUG` to the approved plugin slug. Confirm successful CI for the exact commit to publish and review the template and current 10up action before enabling it. Only then rename the template to `.yml`, commit the authorized configuration, and manually dispatch against an existing matching `vX.Y.Z` release tag with publication confirmation. Manual dispatch requires the workflow on the default branch; the selected ref must contain the enabled workflow. The template rejects a generic or mismatched slug, requires a matching tag/version, runs the verified builder, and passes its staging directory to 10up via `BUILD_DIR`. It explicitly disables 10up's independent ZIP generation, and uses the listing assets from `.wordpress-org/`. For a plugin with runtime Composer dependencies, adapt the build step to the documented production-vendor policy before activation. The template does not create a tag or a GitHub release. Environment protections must be configured in GitHub; naming an environment in YAML does not create reviewer protection. Never treat the CI artifact upload as permission to publish.

References: [GitHub workflow syntax](https://docs.github.com/en/actions/reference/workflows-and-actions/workflow-syntax), [checkout](https://github.com/actions/checkout), [setup-node](https://github.com/actions/setup-node), [setup-php](https://github.com/shivammathur/setup-php), [upload-artifact](https://github.com/actions/upload-artifact), [official WordPress images](https://github.com/docker-library/docs/blob/master/wordpress/README.md), [Plugin Check](https://wordpress.org/plugins/plugin-check/) and [10up WordPress.org deployment](https://github.com/10up/action-wordpress-plugin-deploy).


## Validation and release readiness

### Compatibility evidence

| Validation layer | Coverage and limitations |
| --- | --- |
| Standalone PHP checks | CI PHP 8.1–8.5; WordPress API doubles and simulated environment commands, not a real WordPress installation. |
| PHP unit and static checks | CI Pest on PHP 8.2–8.5; PHPCS/PHPStan on PHP 8.3. Composer resolution is platform-dependent. |
| Frontend tooling | Linux CI with Node 24/npm 11, locked npm packages, actual Sass/JS/image tests, watch recovery and lint diagnostics. |
| Real WordPress | CI on the official PHP 8.2–8.5 WordPress/CLI image pairs; exact WordPress versions are reported in smoke logs. This is not an explicit historical WordPress version matrix. |
| Distribution | Windows build and PowerShell wrapper, installation from the ZIP and repeat-build checksum have been reported successful; Linux CI also exercises the builder and artifact. |
| Additional platforms and minimum versions | Native macOS execution and real WordPress 6.1 integration (including PHP 8.1) have not been established by these checks. |

For exact compatibility evidence, record the tested commit, run URL, WordPress/PHP versions from each smoke log, Node/npm versions and the distribution SHA-256. Preserve the configured PHP 8.1 and WordPress 6.1 minimums; verify the actual minimum combination in a separate disposable WordPress installation before making a release compatibility claim. The normal Docker launcher always activates the current Plugin Check, which requires WordPress 6.3 or later. It therefore cannot provide the WordPress 6.1 test simply by changing the image tag. Use a separate isolated historical test site without current Plugin Check for that purpose, install the ZIP and exercise activation, translation, both asset scopes, template rendering, nonce/capability checks and deactivation. Run Plugin Check separately on a supported WordPress version. Do not use historical runtime versions on a public site just to verify a compatibility floor.

The generic `readme.txt` retains `Tested up to: 7.1` as an inherited **template value**, not a verified compatibility statement. Replace or confirm it from actual WordPress integration results before treating the metadata as release-ready. Plugin Check expects a valid `Tested up to` header; deleting the header or substituting a non-version placeholder can fail its checks. Do not infer a WordPress version from a PHP-tagged Docker image or a green check alone. Follow the [WordPress readme specification](https://developer.wordpress.org/plugins/wordpress-org/how-your-readme-txt-works/) and review the [Plugin Check requirements](https://wordpress.org/plugins/plugin-check/).

### Local regression checklist

Run the commands independently so a failed quality check does not prevent the build or conceal subsequent checks. Resolve failures before accepting a final release candidate.

```bash
composer validate --no-check-publish
composer install
composer audit
composer test:foundation
composer test:environment
composer test
composer check
npm ci
npm audit
npm run lint
npm run test:build
npm run test:assets
npm run test:watch
npm run test:lint-policy
npm run test:lint
composer test:distribution
composer build
composer test:plugin-check
```

For the real WordPress checks, start Docker and ensure Compose is available. Use `composer test:wordpress` when you need to repeat the smoke checks separately (it still installs Plugin Check). `composer startplugin` additionally enables interactive inspection. On Windows, use `powershell -File .build/build.ps1` from the same checkout to verify the legacy wrapper; on Linux/macOS, use `bash .build/build.sh` if available. All entrypoints use the same builder.

Before accepting a distribution:

- Confirm the PHP header version, `package.json`, both npm lockfile version fields and `readme.txt` stable tag agree.
- Build twice from identical inputs and compare SHA-256 on the same environment. Use `sha256sum .build/plugin-name.zip` on Bash or `Get-FileHash .build/plugin-name.zip -Algorithm SHA256` in PowerShell. Across different operating systems or compression implementations, compare extracted file contents when appropriate; byte-for-byte equivalence is not assumed across platforms.
- Inspect the ZIP for a single slug directory, `composer.json`, PHP runtime files, translations and compiled assets. Confirm the absence of development dependencies, source assets, test files and secrets. Do not install the repository source ZIP as the distribution artifact.
- Install and activate the actual distribution ZIP in an isolated WordPress site. Exercise runtime behavior and Plugin Check where supported. Record exact WordPress versions and update the derived readme from evidence.
- Review the CI run for the exact candidate commit, including independent build, quality, all matrix jobs and the downloadable `plugin-distribution` artifact. Compare its checksum with `SHA256SUMS`.
- Review `git status` and the diff for unintended source modifications, generated files, dependency changes or credentials. Preserve the tracked npm lockfile, local Composer lockfile policy and inactive publication workflow.

A successful build or CI run does not create a release, approve publication or replace a review of the derived plugin's functionality and metadata. Complete the [WordPress.org submission guidance](https://developer.wordpress.org/plugins/wordpress-org/planning-submitting-and-maintaining-plugins/) before any authorized publication.

## Troubleshooting

| Symptom | Action |
| --- | --- |
| `npm ci` rejects the lockfile | Check Node/npm requirements and manifest/lock consistency. For intentional dependency changes, use `npm install`, review and commit the resulting lockfile. |
| Composer cannot resolve Pest or PHPUnit | Check the PHP CLI used by Composer, the local lockfile and the security advisory. The manifest permits Pest 2 and 4. Resolve for a supported development platform; do not ignore platform requirements or disable security blocking. |
| PHP class is not found without `vendor/` | Check both PSR-4 entries, exact class/file case, bootstrap constants and the packaged `composer.json`. Third-party runtime packages need their own production Composer autoloader. |
| CSS or JS is stale | Check the entrypoints, `config.json`, generated files and `SCRIPT_DEBUG`; run the relevant build. Restart watch after changing configuration. |
| Lint fails or reports unused starter variables | Run the affected lint command for diagnostics; use explicit fix commands only when wanted. Lint is not a compiler gate. |
| Docker fails to start or clean up | See [Troubleshooting and cleanup](#troubleshooting-and-cleanup); use the session-specific recovery command, never global pruning. |
| Distribution is missing or unchanged | Inspect compiler and distribution errors, check for an active build lock, and verify the expected `.build/<slug>.zip`. An older valid ZIP can remain after a failed build. |
| WordPress.org deployment is not listed in Actions | Expected: the `.disabled` suffix is deliberate. Do not enable the workflow just to test CI. |
| CI is green but a local check fails | Compare actual runtimes, lockfiles, source bytes and platform-specific conditions. Reproduce the relevant individual command. |

## Contributing

Keep changes focused and compatible with the existing Admin/Front architecture. Use English for source code, comments and public documentation. Follow `.editorconfig`, WordPress Coding Standards and the existing JavaScript/SCSS configuration. Add regression tests for behavior changes and update the affected documentation. Do not couple lint or autofix to compilation, introduce a second packager, change runtime requirements or update dependencies without a concrete reason. Review diffs and run the relevant validation commands before opening a pull request. Keep credentials, local Composer lockfiles, development vendor packages, temporary ZIPs and caches out of Git. Publication configuration requires separate review and authorization.

## Credits and license

Repository maintainer: [angelorocha](https://github.com/angelorocha), as identified by the repository funding configuration. The WordPress.org contributor identifier in the generic readme is `angelorocha`; derived plugins should credit their actual contributors.

This project is licensed under the GNU General Public License, version 3 or later (GPL-3.0-or-later). See [LICENSE](LICENSE) for the full license. WordPress, Composer, Gulp and other development tools retain their respective licenses. Review the licenses of any dependencies and artwork added to a derived plugin.
