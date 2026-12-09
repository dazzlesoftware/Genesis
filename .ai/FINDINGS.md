# Repository findings (AI skill library audit, 2026-12)

The audit that produced the skill library found the issues below. They are recorded for future work and were
**not** changed by that task. Items marked *verified* were re-checked in the code. Others come from the audit
and should be confirmed before acting on them. Remove an entry when it is resolved, and update the skill that
mentions it.

## Versions and release

- *Verified.* The version is different in four places:

  | Source | Value | Used by |
  |:--|:--|:--|
  | First line of `CHANGELOG.md` | `1.0.0` | `bin/build` |
  | `VERSION` | `5.6.2` | `tests/integration/bootstrap.php` |
  | `src/RealLoader.php` (`GENESIS_VERSION`) | `5.6.1` | runtime |
  | `package.json` | `5.4.0` | npm |
  | `bin/builder/build.xml` (`genesis.version`) | `5.5` | minimum framework version required by themes |
- `Genesis::isDev()` checks for `@version@`, which the source never contains.

## Build and assets

- *Verified.* `gulpfile.js` exports `defaults`, not `default`, so a plain `gulp` call fails. The Phing
  `assets-prod` target, which runs `gulp --prod`, is affected but unused.
- Packages ship the committed development bundles. Their `sourceMappingURL` points at `.map` files, which are
  gitignored.
- *Verified.* `bin/tools/unix/package-build.sh` and `bin/tools/windows/package-build.bat` reject the
  `phpbb-dev` and `phpbb-prod` targets. `php bin/build phpbb-dev` works.
- `bin/tools/*/composer-install-all` installs dev dependencies. `bin/build` then refuses to package until
  `php bin/composer-install` (no-dev) has run.
- There are three partially duplicated gulpfiles. `engines/common/genesis-core/gulpfile.js` still uses
  browserify.
- `hebe.json` names the old template folders `tmpl_*` and appears unused.
- npm lockfiles: root, `assets/common`, `platforms/common` and `engines/common/genesis-core` each have both
  `package-lock.json` and `yarn.lock`. CI uses `npm ci`, so `package-lock.json` is authoritative. Nothing
  keeps the `yarn.lock` files in sync. The yarn scripts in `package.json` are Unix-only.
- `JAVASCRIPT-INVENTORY.json` (`scope.browserBaselineSource`) points at README lines that no longer exist.

## Platforms

- *Verified.* Shared code calls `wp_rand` behind `function_exists` in `HtmlDocument.php`, `Layout.php`,
  `CompactFormat.php`, `Position.php` and `Atoms.php`. `PlatformIsolationTest` does not catch it.
- *Verified.* `Platform::searchForm()` for Joomla submits to `com_search`, which core Joomla 5 and 6 no longer
  include (they use `com_finder`).
- *Verified.* In this checkout, the `platforms/*/*/src` folders are stale copies of `src/`, made by the copy
  fallback of `bin/composer-install` (11 files differ in `platforms/joomla/lib_genesis/src`). Delete them,
  then re-run the install, so they are linked again.
- *Verified.* `platforms/phpbb/genesis/admin/common` and `admin/templates` are tracked copies of the shared
  admin. Some newer templates are missing, and `pages/menu/menu.html.twig` differs.
- No script creates the gitignored `platforms/*/*/{assets,engines}` and `themes/*/*/{common,custom}` links;
  the adapters still detect them as a development setup.
- The Joomla manifests still carry `<extension version="3.9">`. Code still branches on
  `Version::MAJOR_VERSION < 4`.
- `com_genesis` is a legacy, non-namespaced component that uses a `RouterBase` router. Its behaviour on
  Joomla 6 has not been verified.
- WordPress has Router FIXMEs and `MultiLantuageInterface.php` (typo). The theme-update hooks hard-code
  `argon` and `neon`.
- `docs/architecture/content-providers.md`:
  - It mentions `has('admin_color_mode')`, which no adapter declares.
  - It says theme search particles use Joomla search APIs; they use `genesis.platform.searchForm()`.
  - It cites the sources of the Academy, Blog and Codex components at a path outside this repository.

## Themes, particles, layouts

- *Verified.* `README.md` calls the Layout Manager "drag-and-drop". It has no drag and drop by design
  (`docs/architecture/layout-manager.md`, `platforms/common/application/lm/editor.js`).
- *Verified.* The README says "50 themes", but `themes/` has 49 themes (plus 49 `-child` folders, `base` and
  `neon-demo`). Other documents say 48 or 49.
- The particle counts in the design-system docs (135, ~1,090) do not match the code: 69 engine blueprints,
  19 platform-engine blueprints and 955 theme blueprints.
- *Verified.* The WordPress child themes `argon-child` and `neon-child` declare `Template: argon` / `neon`,
  but the parents are installed as `wp_argon` / `wp_neon`. The other children use `wp_<name>`.
- Legacy layout code is still present but not removed:
  - The layout templates emit Bootstrap `row` / `col` / `container`.
  - Theme SCSS still targets `.g-grid` / `.g-block` (about 2,600 selectors), and 53 theme Twig files emit
    `g-grid` markup.
  - `engines/joomla/genesis-core/scss/joomla/theme/breakpoints/_bootstrap.scss` keeps Bootstrap 2 rules
    (`.row-fluid`, `span*`).
- `tools/upgrade-all-layouts-to-format3.php` calls `LayoutReader::data()` on pre-format-3 layouts, which
  throws. `tools/migrate-expanded-layout-columns.php` targets format 0, which the runtime no longer loads.
- `bin/builder/generate-particle-styles.ps1` runs only in PowerShell. `generate-theme-particle-styles.php`
  hard-codes the Joomla vendor autoloader.
- There is no phpBB SCSS validator, and the engine SCSS entry points are not validated by `bin/validate-*`.
- RTL support is limited to scattered rules; there is no RTL build step.
- `docs/development/particles.md` does not say where particle SCSS and JavaScript go, or that engine SCSS needs
  an asset rebuild.

## PHP framework

- `Platform::authorize()` in `Framework/Base/Platform.php` returns `true`, and each platform overrides it.
- Clearing the cache (`Admin/Controller/Html/Cache`) is a GET request with no token.
- The `markdown` Twig filter is `is_safe: html`, and Parsedown `escape_markup` is off.
- `BlueprintForm::dynamicData()` calls functions named in blueprints, so blueprints must be trusted.
- `TwigCacheFilesystem` is dead code.
- The service providers implement two different `ServiceProviderInterface`s.
- The `Framework/Base/Platform` docblock says `@license MIT`.
- `phpcs.xml.dist` excludes a folder that does not exist (`Component/FontAwesome`). The PHPUnit configs use
  schema 9.3.
- Typos in names: `AssigmentsEvent`, `$patform`, `Depredated`.

## Tests and documentation

- README, CONTRIBUTING and the PR template run the integration suite without the OPcache flags that
  `php bin/test` adds.
- `tests/e2e/README.md`:
  - Its spec table is missing `admin-a11y`, `admin-joomla-import`, `pulse` and `pulse-platforms`.
  - Its baseline counts are out of date.
  - `npm run report` opens `artifacts/html-report`, but the runs write `html-report-readonly` and
    `html-report-mutating`.
- `tests/README.md` lists only Joomla, WordPress and Grav for end-to-end tests; Grav 2 and phpBB are also
  covered.
- The known-issue fixture lists named in `tests/README.md` (`fixtures/presets-with-invalid-settings.txt`,
  `fixtures/layout-presets-rejected-on-save.txt`) were not found under `tests/fixtures/`.
- `bin/tools/README.md` calls `unix/` "reserved", but that folder is fully populated.
- `docs/testing/CHECKLIST.md`, `TESTING_PROGRESS.md` and parts of `PARTICLE_SHOWCASE.md` read as work logs,
  not reference documents.
