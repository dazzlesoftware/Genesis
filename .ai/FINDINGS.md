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
- `com_genesis` is a legacy, non-namespaced component that uses a `RouterBase` router. It works on Joomla
  6.2.2: the Joomla e2e suite (`GENESIS_JOOMLA_TAG=6-php8.3-apache`) passed except for the items below.
  Modernising it to a namespaced component is still open.
- The e2e screenshot baselines are taken on Joomla 5. On Joomla 6.2.2, `admin-particle-defaults-dark.png`
  differs by 2% in every browser: Joomla 6's admin template puts the first field row of the particle forms
  16px higher. Not a Genesis defect; Joomla 6 needs its own baselines if it is tested routinely.
- *Verified, WebKit only.* `admin-a11y.spec.ts` "block settings open a named dialog": after 40 Tab presses
  stay in the dialog, one Shift+Tab moves the focus out of it, in every WebKit run on Joomla 5 and 6
  (Chromium and Firefox pass). The dialog's focus trap may not handle Shift+Tab the way WebKit reports it.
- WordPress has Router FIXMEs and `MultiLantuageInterface.php` (typo). The theme-update hooks hard-code
  `argon` and `neon`.

## Themes, particles, layouts

- Older test records and CHANGELOG entries say 48 themes; `themes/` has 49 (plus 49 `-child` folders, `base`
  and `neon-demo`). They are dated records, so they were left as written.
- Inert Bootstrap 2 leftovers: scoped `.row-fluid` selectors (`.row-striped .row-fluid`, `.row-fluid
  .thumbnails`, `.row-fluid .row-reveal`) in `engines/joomla/genesis-core/scss/joomla/_typography.scss`
  and 112 theme Joomla stylesheets. No markup uses `.row-fluid`, so they match nothing;
  they can be deleted in a cleanup.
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
