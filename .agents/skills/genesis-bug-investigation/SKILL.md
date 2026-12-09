---
name: genesis-bug-investigation
description: "Investigates Genesis defects to their root cause: reproducing on the right platform, theme and outline, isolating shared versus platform code, reading Genesis debug output, caches, PHP warnings and JavaScript console errors, checking known issues and historical regressions, writing a failing regression test before fixing. Use when a bug, crash, warning, wrong output, broken layout, missing asset or failing test is reported, before changing any code."
---
<!-- Generated from .ai/skills/genesis-bug-investigation/SKILL.md by .ai/scripts/skills.mjs. Edit the canonical file, then run `npm run skills:sync`. -->

# Genesis bug investigation

## When to use

Any reported defect, at any layer: a wrong render, an admin error, a save that does not persist, a broken
layout, a missing asset, a PHP warning, a JavaScript exception, a failing test, a CI failure.

## Procedure

1. **Read what is known.**
   - The report, with the exact platform, CMS version, theme, outline and steps.
   - `docs/testing/KNOWN_ISSUES.md` and `docs/testing/HISTORICAL_REGRESSIONS.md`, and `.ai/FINDINGS.md`.
   - `git log` for the area, since the bug may be a recent regression.
2. **Reproduce,** at the smallest level that shows the bug:

   | Symptom | Reproduce with |
   |:--|:--|
   | Particle output | An integration test, or `php bin/showcase build --themes=<theme> --particles=<particle>` |
   | Shared PHP behaviour | An integration test on the test platform (`IntegrationTestCase`) |
   | Admin JavaScript | A Vitest test with jsdom (`tests/js/admin/`) |
   | CMS-specific behaviour | The Docker site for that CMS: `bin/e2e --only-env`, then the browser or a Playwright spec |
   | Visual or responsive | The showcase at `SHOWCASE_VIEWPORTS=breakpoints` |
3. **Turn on diagnostics.**
   - Enable Genesis debug mode, so rendering errors raise instead of being hidden.
   - Check the PHP error log, the browser console and the network panel. In e2e artifacts, look in
     `tests/e2e/artifacts/logs/`.
   - Rule out stale caches (`genesis-cache://theme`, compiled CSS, the Twig cache) before reading code.
4. **Isolate.**
   - Shared or platform: does the bug happen on every platform? If not, compare the adapters
     (`src/platforms/<platform>`).
   - Engine or theme: does it happen in every theme? A theme override of a particle or template may be the
     cause.
   - Data: does it happen with the default outline? Stored settings in an old shape point to a missing
     migration.
5. **Find the root cause.** Explain why the code produces the wrong result. Do not stop at the line that
   throws. Check whether the same cause affects other places: other particles, other platforms, the phpBB
   admin copy.
6. **Write a failing test** that captures the bug for the reported reason.
7. **Fix the cause** in the right layer (`genesis-architecture`), then confirm the test passes and the
   neighbouring suites still pass.
8. **Report** the cause, the fix, the regression test, and any related places fixed or recorded.

## Anti-patterns

- Catching and ignoring the exception, or adding `@` or `?? ''`, to silence a symptom.
- Fixing the output in one theme's template when the engine or provider is wrong.
- Adding a platform check in shared code to work around a single CMS.
- Updating a screenshot baseline or a known-findings list to make the failure disappear.

## Related skills

- `genesis-testing`
- `genesis-playwright`
- `genesis-docker`
- `genesis-particle-testing`
- `genesis-cms-integration`
- `genesis-task-workflow`
