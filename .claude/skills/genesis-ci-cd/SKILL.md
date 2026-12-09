---
name: genesis-ci-cd
description: "Understands and maintains the Genesis GitHub Actions workflows: PHP Tests (8.3/8.4/8.5 matrix, JS inventory, legacy branding, PHPStan, bin/test), JavaScript Tests (Vitest), Particle Showcase (quick/standard/full modes, Linux visual baselines in the Playwright image), End-to-end Tests, Development Builds and Release Builds, plus the AI skill consistency check. Use when a CI job fails, when adding a check or a PHP version to CI, or when changing a workflow."
---
<!-- Generated from .ai/skills/genesis-ci-cd/SKILL.md by .ai/scripts/skills.mjs. Edit the canonical file, then run `npm run skills:sync`. -->

# Genesis CI

## Workflows (`.github/workflows/`)

| Workflow | File | Triggers | Runs |
|:--|:--|:--|:--|
| PHP Tests | `tests.yaml` | push to master, PRs | Matrix 8.3, 8.4, 8.5: `node bin/audit-javascript.mjs --check`, `php bin/check-legacy-branding.php`, `composer build-dev`, PHPStan, `php bin/test --current` (failures become annotations) |
| JavaScript Tests | `tests-js.yaml` | push to master, PRs | Node 22: `npm ci` (root and `assets/common`), the AI skill check (`npm run skills:check`), `npm run test:js:coverage` |
| Particle Showcase | `tests-showcase.yaml` | PRs and pushes touching engines, themes, assets, src or showcase files; manual; weekly | PHP 8.4: `php bin/showcase build` (quick on PRs, standard on master, full weekly or manual), Playwright Chromium, plus Firefox and WebKit in full mode; the `@visual` checks run inside `mcr.microsoft.com/playwright` |
| End-to-end Tests | `tests-e2e.yaml` | manual (`platforms` input), weekly | `bin/e2e` against the Docker CMS sites |
| Development Builds | `ci-builds.yaml` | push to master, manual | `composer build-dev`, uploads `dist/*.zip` |
| Release Builds | `release.yaml` | a GitHub Release is published | `composer build-prod`, uploads the zips to the release |

## Diagnosing a failure

1. Read the job log and annotations first, then download the artifacts (`js-coverage`,
   `showcase-<mode>`, `e2e-artifacts`, `genesis-dev-packages`).
2. Reproduce locally with the same command and PHP or Node version:
   - `php bin/test --php=8.3 --suite=<suite>`;
   - `npm run test:js`;
   - `php bin/showcase build --mode=quick`.
3. Visual differences on CI come from the Linux baselines. Reproduce them with
   `bin/showcase-linux-baselines` or `bin/e2e-linux-baselines` (Docker). Do not regenerate baselines to make
   CI pass (`genesis-playwright`).
4. Environment issues already known (PHP 8.3 OPcache crashes on GitHub runners, WebKit failures) are in
   `docs/testing/KNOWN_ISSUES.md`. Read it before you investigate a "new" flake.
5. Fix the cause, then re-run. Never add `continue-on-error`, skip a step, or loosen an assertion to get a
   green build.

## Changing workflows

- Keep each check runnable locally with the same command. A workflow should call repository scripts, not
  contain logic that exists only in CI.
- Adding a PHP version: update the matrix in `tests.yaml`, the `bin/test` versions, `phpunit.xml.dist` and the
  version test folder (see `genesis-testing`).
- Several workflows still pin older major versions of `actions/checkout` and `actions/cache`. Update them in a
  deliberate change, not as a side effect of another task.
- Workflows must not deploy, publish or push without an explicit maintainer decision. The release workflow
  runs only when a release is published by a person.
- No secrets in workflow files. Use repository secrets (the release workflow uses `GITHUB_TOKEN`).

## Related skills

- `genesis-testing`
- `genesis-playwright`
- `genesis-particle-testing`
- `genesis-build-release`
- `genesis-skill-maintenance`
