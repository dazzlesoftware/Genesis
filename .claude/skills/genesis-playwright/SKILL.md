---
name: genesis-playwright
description: Runs and writes the Genesis Playwright end-to-end tests against real Joomla, WordPress, Grav 1.7, Grav 2 and phpBB sites in Docker, including console and HTTP error detection, mutating versus read-only phases and screenshot (visual regression) baselines for win32 and linux. Use when an admin, frontend or theme change needs browser verification, when an e2e spec or screenshot comparison fails, or when baselines must be created or reviewed.
---
<!-- Generated from .ai/skills/genesis-playwright/SKILL.md by .ai/scripts/skills.mjs. Edit the canonical file, then run `npm run skills:sync`. -->

# Genesis Playwright end-to-end and visual tests

## When to use

- A change to the administrator, the layout manager, menus, outlines, import/export or frontend rendering.
- A failing spec in `tests/e2e/specs/`, or a screenshot difference.
- Creating screenshot baselines for new pages or projects.

Not for: the particle showcase, which has no CMS and uses its own Playwright config (`genesis-particle-testing`),
or accessibility rules (`genesis-accessibility`).

## Layout

- `tests/e2e/` is its own npm package (Playwright 1.65.1). Run `npm ci` and
  `npx playwright install --with-deps chromium firefox webkit` there.
- `tests/e2e/playwright.config.ts` defines the projects. Each is named `<platform>-<browser>-<viewport>`:
  desktop 1440x900, tablet 768x1024 and mobile 390x844. `admin*.spec.ts` runs at desktop only.
- Specs in `tests/e2e/specs/`: `frontend`, `admin`, `admin-a11y`, `admin-color-modes`, `admin-mutations`,
  `admin-import-export`, `admin-joomla-import`, `admin-layout-manager`, `content-sources`, `pulse`,
  `pulse-platforms`, `phpbb-board`.
- `tests/e2e/support/diagnostics.ts` fails a test on any of these:
  - console errors or `pageerror`;
  - failed requests or HTTP responses of 400 or more;
  - admin AJAX replies that are not JSON, or that report `success:false`.

  Its known-issue list is empty. Keep it empty: fix the cause.
- The test sites come from `docker/testing/compose.yaml` (see `genesis-docker`). They install the packages in
  `dist/`, so build them first.

## Running

```bash
composer build-dev                    # packages the sites install from dist/
bin/e2e                               # whole run: environments up, read-only phase, mutating phase, down
bin/e2e --build                       # build the packages first
npm run test:e2e -- --keep            # same runner from the root; keep the containers afterwards
E2E_PLATFORMS=wordpress E2E_BROWSERS=chromium bin/e2e -- --grep "layout manager"
```

- Read-only specs run 4 workers wide. Specs tagged `@mutating` run afterwards with `--workers=1`. Tag any test
  that saves or changes site state `@mutating`.
- Environment variables:
  - Selection: `E2E_PLATFORMS`, `E2E_BROWSERS`, `E2E_VIEWPORTS`, `E2E_WORKERS`.
  - Theme and packages: `GENESIS_E2E_THEME`, `GENESIS_BUILD_SUFFIX` (default `master`).
  - Content-source tests: `GENESIS_E2E_CONTENT_SOURCES=1`, which needs Joomla 6 (`GENESIS_JOOMLA_TAG`).
- Artifacts are written to `tests/e2e/artifacts/`: HTML reports per phase, `results-*.json`, JUnit files, and
  CMS logs in `artifacts/logs/`. Summarise failures with `node tests/e2e/scripts/summarize.mjs` and the
  `--failures` flag.

## Visual regression baselines

- Baselines live in `tests/e2e/specs/__screenshots__/{win32,linux}/<project>/`. The comparison uses
  `maxDiffPixelRatio` 0.01, animations are disabled, and `updateSnapshots` is `none`, so a missing baseline
  fails.
- `bin/e2e --update-baselines` creates **missing** images only.
- Linux baselines are generated in Docker: run `bin/e2e --only-env`, then `bin/e2e-linux-baselines`. The
  Playwright image tag must match the `@playwright/test` version.
- Never regenerate or accept a changed baseline to make a test pass. First decide whether the difference is
  an intended change or a regression:
  - **Intended:** delete the affected images, regenerate them, inspect the new images, and say so in the
    change.
  - **Regression:** fix the code.

## Writing a spec

- Follow the existing spec of the same area; reuse `tests/e2e/support/` helpers for login, navigation and
  diagnostics.
- Use role and label locators. Wait on observable state (responses, DOM), never fixed sleeps.
- Cover every platform the feature exists on; skip explicitly (with a reason) where a platform lacks it.

## Definition of done

The affected specs pass on every platform they cover, with no new console or HTTP errors. Any baseline change
is justified and was reviewed by eye. If Docker was unavailable, say that the e2e run was not performed.

## References

- `tests/e2e/README.md`. Some of it is out of date (`.ai/FINDINGS.md` lists which parts); the scripts and
  configs are authoritative.
- `docs/testing/KNOWN_ISSUES.md` (baseline policy, environment issues).

## Related skills

- `genesis-docker`
- `genesis-accessibility`
- `genesis-particle-testing`
- `genesis-testing`
- `genesis-admin`
