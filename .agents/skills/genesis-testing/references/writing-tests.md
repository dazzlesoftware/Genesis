# Writing Genesis tests

## PHP integration tests (`tests/integration`)

- Folders by area: `Admin/`, `Blueprints/`, `Component/`, `Fields/`, `Framework/`, `Grav/`, `Layouts/`,
  `Particles/`, `Security/`, `Showcase/`, `phpBB/`. Read `tests/README.md` ("Layout") for what each holds.
- Extend `Genesis\Tests\Integration\Support\IntegrationTestCase`. It gives each test a fresh container and a
  temporary site in `tests/.sites/<id>`. Write site files with
  `$this->siteFile('theme/config/46/assignments.yaml', $yaml)`.
- Reuse the helpers in `tests/integration/Support/` before writing new ones. They include `AdminRequest`,
  `RendersAdmin`, `DrivesAdmin`, `RendersThemePages`, `FormSubmission`, `CssCascade`, `MenuContrast`,
  `OutlineSite` and `TestTheme`.
- Particle output: `tests/integration/Particles/Output/` has one class per engine particle.
  `ParticleOutputCoverageTest` fails when a particle has no output test. `Output/ParticleOutputTestCase.php`
  holds the escaping policy.
- Group `theme-particles` (the `themes` suite of `bin/test`) renders every particle of every theme, filling
  each field with markers and injection probes.
- The test platform runs in Genesis debug mode, so "Error while rendering" fails a test. Warnings, notices and
  deprecations are converted to exceptions.
- Some tests run in separate processes, because constants such as `GENESIS_DEBUG` can be set only once per
  process.

## Source and version rules (`tests/php83`, `tests/php84`, `tests/php85`)

- `tests/SourceCode.php` is a token-based source scanner, shared by the version checks.
- Platform adapters (`src/platforms/<platform>`) need their CMS to run. Test their shared contracts in
  `tests/integration` and their API use in `tests/php83`: `JoomlaApiCompatibilityTest` and
  `WordPressApiCompatibilityTest`.
- To support a new PHP version (for example 8.6):
  1. Add a `tests/php<NN>/` folder (here `php86`).
  2. Add a `php86` suite to `phpunit.xml.dist`.
  3. Add the suite and the version to `bin/test`.
  4. Add the version to the CI matrix in `.github/workflows/tests.yaml`.

## JavaScript tests (`tests/js`)

Each source file has a matching test file:

| Source | Test |
|:--|:--|
| `platforms/common/application/<path>.js` | `tests/js/admin/<path>.test.js` |
| `assets/common/application/<path>.js` | `tests/js/frontend/<path>.test.js` |
| `platforms/grav/genesis/admin/js/<file>.js` | `tests/js/grav/<file>.test.js` |

- `tests/js/setup.js` sets up the admin globals (`GENESIS_PLATFORM`, `GENESIS_AJAX_URL`, ...) and the browser
  APIs that jsdom lacks.
- `tests/js/helpers.js` provides `mockFetch()`, `jsonResponse()`, `formBody()`, `flush()`, `installAnimate()`,
  `finishModalAnimations()` and `adminContainer()`.
- Only the network and missing browser APIs are mocked. The module under test, and its real dependencies, run
  as they are.
- Assert behaviour: DOM state, serialised data, request URLs and parameters, emitted events.
- Every test file gets its own jsdom window, because modules register delegated listeners on `<body>` when
  they are imported.
- Tooling tests (for example `tests/js/tooling/ai-skills.test.js`) build their fixtures in the system temp
  folder.

## Coverage

- **PHP:** needs Xdebug or PCOV.
  `XDEBUG_MODE=coverage php8.4 tests/phpunit.phar -c phpunit.integration.xml.dist --exclude-group theme-particles --coverage-html coverage/php`.
  `docs/testing/coverage/BRANCH_AUDIT.md` classifies the branches the tests never reach.
- **JavaScript:** `npm run test:js:coverage` writes to `coverage/js`.
- Coverage is evidence, not a target. Add tests for behaviour and for regressions, not to raise a number.

## Regression tests

- Before a fix, write the test and watch it fail for the reported reason.
- `docs/testing/HISTORICAL_REGRESSIONS.md` lists past regressions by area. When a fix guards against a class
  of bug, add an entry there.
