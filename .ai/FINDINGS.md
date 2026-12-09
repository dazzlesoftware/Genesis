# Repository findings (AI skill library audit, 2026-12)

The audit that produced the skill library found the issues below. They are recorded for future work and were
**not** changed by that task. Items marked *verified* were re-checked in the code. Others come from the audit
and should be confirmed before acting on them. Remove an entry when it is resolved, and update the skill that
mentions it.

## Versions and release


## Build and assets

- `JAVASCRIPT-INVENTORY.json` (`scope.browserBaselineSource`) points at README lines that no longer exist.

## Platforms

- No script creates the gitignored `platforms/*/*/{assets,engines}` and `themes/*/*/{common,custom}` links;
  the adapters still detect them as a development setup.
- `com_genesis` is a legacy, non-namespaced component that uses a `RouterBase` router. Its behaviour on
  Joomla 6 has not been verified (the Docker site runs Joomla 5 unless `GENESIS_JOOMLA_TAG` is set).
- WordPress has Router FIXMEs and `MultiLantuageInterface.php` (typo). The theme-update hooks hard-code
  `argon` and `neon`.

## Themes, particles, layouts

- Older test records and CHANGELOG entries say 48 themes; `themes/` has 49 (plus 49 `-child` folders, `base`
  and `neon-demo`). They are dated records, so they were left as written.
- `engines/joomla/genesis-core/scss/joomla/theme/breakpoints/_bootstrap.scss` (imported by the Joomla
  stylesheet of all 49 themes) keeps Bootstrap 2 / Joomla 3 rules (`.row-fluid`, `.span*`, `.offset*`, old
  navbar classes), and some of them also style Bootstrap 5 classes and bare elements (`.row { margin-left:
  0 }` below `md`, `.container-fluid`, `input`, `textarea`). Removing it changes Joomla pages of every theme:
  do it with a visual comparison on Joomla. (The legacy `.g-grid` / `.g-block` grid itself is gone: no SCSS
  selects it and no template emits it; the earlier count of about 2,600 selectors matched particle class
  names such as `g-gridcontent-*`.)
- `bin/builder/generate-particle-styles.ps1` runs only in PowerShell. `generate-theme-particle-styles.php`
  hard-codes the Joomla vendor autoloader.
- There is no phpBB SCSS validator, and the engine SCSS entry points are not validated by `bin/validate-*`.
- RTL support is limited to scattered rules; there is no RTL build step.
- `docs/development/particles.md` does not say where particle SCSS and JavaScript go, or that engine SCSS needs
  an asset rebuild.

## PHP framework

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
