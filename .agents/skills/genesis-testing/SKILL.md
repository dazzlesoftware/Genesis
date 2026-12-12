---
name: genesis-testing
description: "Discovers, runs and writes Genesis tests: the PHPUnit suites (php83/php84/php85 source and compatibility rules, integration, theme-particles), Vitest JavaScript tests, static analysis, coverage and regression tests for bug fixes. Use when choosing which tests cover a change, running them on PHP 8.3-8.5, adding a unit, integration or regression test, reading a test failure, or measuring coverage."
---
<!-- Generated from .ai/skills/genesis-testing/SKILL.md by .ai/scripts/skills.mjs. Edit the canonical file, then run `npm run skills:sync`. -->

# Genesis testing

The entry point for every test task. It tells you which suite covers a change, how to run it, and where a
new test goes. Browser testing has its own skills (see Related skills).

## When to use

- Deciding which tests to run before finishing any change.
- Adding a test: behaviour, regression (every bug fix), source rule, PHP-version compatibility.
- Investigating a failing PHPUnit or Vitest test, or a coverage gap.

Not for: Playwright end-to-end or visual tests (`genesis-playwright`), the particle showcase
(`genesis-particle-testing`), Docker environments (`genesis-docker`).

## Suites and commands

Run from the repository root. PHPUnit 9.6 is bundled as `tests/phpunit.phar` (it is not a Composer dependency).

| Suite | What it covers | Command |
|:--|:--|:--|
| `php83` | Source and packaging rules, platform isolation, legacy branding, every PHP file compiles (`tests/php83`) | `php bin/test --suite=php83` |
| `php84`, `php85` | What each PHP version deprecates or removes (`tests/php84`, `tests/php85`) | `php bin/test --suite=php84` |
| `integration` | Real classes on the test platform (`tests/integration`) | `php bin/test --suite=integration` |
| `themes` | Every particle of every theme (group `theme-particles`), one PHP process per theme | `php bin/test --suite=themes` |
| JavaScript | Admin app and frontend scripts (Vitest + jsdom) | `npm run test:js` |

- `php bin/test` runs every suite on PHP 8.3, 8.4 and 8.5. `--php=8.4` (repeatable) picks versions,
  `--current` uses only the running PHP (CI), other options go to PHPUnit (`--filter=Layout`).
- PHP binaries are found through `GENESIS_TEST_PHP_83` / `_84` / `_85`, then `php8.4`/`php84` on PATH.
- Prefer `php bin/test --suite=integration` to a bare `php tests/phpunit.phar -c phpunit.integration.xml.dist`:
  `bin/test` adds the OPcache and `max_input_vars` settings the integration suite needs to stay within its
  memory limit.
- The integration and themes suites need the platform libraries: run `composer build-dev` first.
- JavaScript tests need Node 22.22+ and `npm ci` plus `npm ci --prefix assets/common` (bootstrap, swiper).
  Run one folder with `npx vitest run tests/js/admin/lm`. Coverage: `npm run test:js:coverage`.
- Static analysis: `composer install` then `vendor/bin/phpstan analyse` (level 2 over `src/classes`) and
  `composer phpcs` (PSR-12, `phpcs.xml.dist`).

## Choosing what to run

| You changed | Run at least |
|:--|:--|
| `src/classes`, `src/platforms` | `php83` + `integration` on one PHP version, then `php bin/test` before finishing |
| A particle, blueprint or theme | `integration` with `--filter` on the particle, `themes` for the affected theme, the showcase (`genesis-particle-testing`) |
| Admin or frontend JavaScript | `npm run test:js`, `npm run audit-js` (see `genesis-javascript`) |
| SCSS of a theme | `php bin/validate-joomla-scss.php --strict-warnings` (and wordpress, grav, phpbb); each also compiles the engine entry points |
| Build or packaging | `php83` (`PackageContentsTest` needs packages in `dist/`) |
| Anything user-visible | Also the browser checks of `genesis-playwright` |

## Where a new test goes

Details and examples: [references/writing-tests.md](references/writing-tests.md).

- Behaviour: `tests/integration/<Area>/`, extending `Genesis\Tests\Integration\Support\IntegrationTestCase`
  (fresh container, temporary site in `tests/.sites/<id>`, `$this->siteFile(...)`).
- A source or packaging rule (e.g. "no shared file calls a CMS API"): `tests/php83/`.
- A PHP-version deprecation: `tests/php84/` or `tests/php85/`.
- JavaScript: `tests/js/admin/<path>.test.js` or `tests/js/frontend/<path>.test.js`, mirroring the source.
  Mock only the network and the browser APIs jsdom lacks.
- Every bug fix gets a test that fails without the fix.

## Rules

- Never weaken an assertion, skip, or delete a test to make it pass. Find the cause.
- Warnings, notices and deprecations fail the PHP suites (`failOnWarning`, `convert*ToExceptions`): fix them,
  including deprecations raised inside third-party libraries.
- Known data issues are listed in fixture files named by `tests/README.md`; add to them only with a reason.
- Maintainer-note checks skip when `local-notes/` is absent (`tests/MaintainerNotes.php`): that is expected.

## Definition of done

The suites that cover the change pass on PHP 8.3, 8.4 and 8.5 (`php bin/test`), JavaScript tests pass, and
new behaviour or fixed bugs have tests. Report any suite you could not run and why.

## References

- `tests/README.md`: suites, layout, coverage, skips, writing tests.
- `tests/js/README.md`: JavaScript test conventions.
- `docs/testing/HISTORICAL_REGRESSIONS.md`, `docs/testing/FEATURE_COVERAGE_MATRIX.md`, `docs/testing/KNOWN_ISSUES.md`.

## Related skills

- `genesis-playwright`
- `genesis-particle-testing`
- `genesis-accessibility`
- `genesis-docker`
- `genesis-bug-investigation`
- `genesis-ci-cd`
