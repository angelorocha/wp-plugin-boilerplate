# WordPress Plugin Boilerplate

This repository serves as a modern boilerplate designed for fast and standardized WordPress plugin development. It comes pre-configured with a clean architecture separating *Admin* and *Public* scopes, dependency management via Composer (with PSR-4/autoloader support), and front-end build automation using Gulp, SASS, and JavaScript/image minification. It provides a solid foundation for building scalable, high-performance plugins ready for production.

## 🚀 Development Environment & Tooling

To ensure code quality and adherence to WordPress standards, the project includes pre-configured testing and static analysis tools:
- **Testing & Quality:** Integrated setup for PHPUnit, PHPStan, and PHP_CodeSniffer (PHPCS tailored to WordPress Coding Standards).
- **Docker Support:** Containerized environment available via `.build/docker-compose.yml` for quick local WordPress setup.
- **CI/CD Pipelines:** Ready-to-use GitHub Actions workflows located in `.github/workflows/` for automated code quality checks and deployment to the official WordPress.org repository.

## 🛠️ Getting Started

1. **Setup:** Clone the repository and run `composer install` and `npm ci` in the root directory to install PHP and Node.js dependencies.
2. **Asset Compilation:** Use the Gulp tasks defined in `tasks/` to compile SASS stylesheets, process JavaScript files, and optimize images from source directories (`src/`).
3. **Production Build:** Run the build script located at `.build/build.sh` (or `.build/build.ps1` on Windows) to package a clean, production-ready release omitting development assets, test files, and source code.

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
| `npm run version:sync` | Synchronize npm versions from the plugin header. |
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

Lint discovers `.js` and `.scss` recursively in the Admin and Public origins declared in `config.json`, including Sass partials. It excludes minified JavaScript sources, generated output directories and unrelated files; symlinked source roots and overlapping output paths are rejected. Browser JavaScript is parsed as classic scripts, with modern syntax, browser and jQuery globals and common WordPress globals (`global_params`, `wp`, `ajaxurl`, and others). Declare additional localized script objects in `eslint.config.js` or with file-level ESLint global declarations when deriving a plugin. Unused variables and `prefer-const` are warnings rather than errors. The starter JavaScript may report an unused-variable warning until its placeholder is used. The default commands analyze frontend sources only; the ESLint configuration also supports inspecting ESM tooling directly in an editor or through the local ESLint CLI.

Stylelint uses the recommended SCSS configuration rather than enforcing an opinionated formatting standard. Consecutive duplicate declarations with different values remain available for browser fallbacks. Existing `.editorconfig` settings remain the formatting authority for tabs, indentation, LF and UTF-8. Configure editor formatting through EditorConfig, not by introducing a mandatory formatter. Review lint exceptions in the local configuration when a derived plugin uses additional syntax or conventions.

When adding or updating development dependencies, run `npm install` to synchronize `package-lock.json`, review the dependency changes and commit the lockfile. After that, use `npm ci` for reproducible installations. Never use `npm audit fix --force` without reviewing the proposed dependency changes and validating the build.
