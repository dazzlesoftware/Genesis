---
name: genesis-particle-testing
description: Tests Genesis particles across their configuration space with the particle showcase (catalogue, generated scenarios, bin/showcase build, Playwright @layout @a11y @functional @performance @visual @states checks) and the PHP particle output and theme-particles suites. Use when a particle, its blueprint, template, SCSS, JavaScript or style preset changes, when testing layout variations, empty or invalid configurations, breakpoints, alignment, images, typography or colour options, or when a showcase finding must be fixed or explained.
---
<!-- Generated from .ai/skills/genesis-particle-testing/SKILL.md by .ai/scripts/skills.mjs. Edit the canonical file, then run `npm run skills:sync`. -->

# Genesis particle testing

Particles have many option combinations. The showcase generates scenarios from each blueprint, so you rarely
write them by hand. Your job is to run the right scope, read the findings, and fix causes.

## When to use

- A change to anything that a particle renders: its blueprint, Twig template, SCSS, JavaScript, style presets
  or content mapping.
- You need evidence that a particle works across layouts, breakpoints, content sources, empty states, invalid
  input, the light and dark modes and the style presets.
- A showcase CI failure, or a finding in `artifacts/showcase`.

## The layers

1. **PHP output tests.**
   - `tests/integration/Particles/` holds one output class per engine particle, under `Output/`.
     `ParticleOutputCoverageTest` fails if one is missing.
   - The escaping policy is in `Output/ParticleOutputTestCase.php`.
   - Run: `php bin/test --suite=integration --filter=Particles`.
2. **Every theme's particles.**
   - The `themes` suite (group `theme-particles`) fills every field with markers and injection probes, and
     checks balanced markup, unresolved stream URLs and duplicate ids.
   - It also checks that theme settings and layout presets pass the admin's server-side validation.
   - Run: `php bin/test --suite=themes --filter=<theme>/`.
3. **The showcase (no CMS needed).**
   - The catalogue (`tests/integration/Showcase/ParticleCatalogue.php`) flattens every blueprint.
   - `ScenarioGenerator.php` creates these scenarios:
     - defaults, populated, empty and minimal;
     - 1 and 12 items;
     - content profiles: long, unicode, rtl, html and short;
     - image and link variants;
     - one scenario per option value, including its `show_when` dependencies;
     - pairwise layout combinations;
     - boundary values, invalid input and attribute-injection probes;
     - `preset-*` style-preset scenarios.
   - Placement pages put the particle in boxed, full-width, 3/9 and 6/6 sections. Full pages render every
     layout preset of the theme.

## Commands

```bash
composer build-dev                              # libraries the build needs
php bin/showcase catalogue                      # catalogue + coverage summary
php bin/showcase build --mode=quick             # particles/themes changed since origin/master
php bin/showcase build --themes=argon,pulse --particles=accordion
npm run showcase                                # Playwright checks (root or tests/e2e)
SHOWCASE_THEMES=argon SHOWCASE_VIEWPORTS=breakpoints npm run showcase -- --grep @layout
npm run showcase:report                         # HTML dashboard from the results
php bin/showcase serve                          # inspect pages on 127.0.0.1:8090 (stop with Ctrl+C)
```

- **Modes:**
  - `quick` covers the changed particles in the representative themes (argon, base, nocturne, omicron, pulse,
    relic).
  - `standard` covers every particle in those themes.
  - `full` covers every theme.
- **Viewports:** `SHOWCASE_VIEWPORTS` is `standard` (390, 768, 1440), `breakpoints` (each Genesis breakpoint
  ±1 px), `full`, or a comma-separated list.
- **Browsers:** `SHOWCASE_BROWSERS` is `chromium` (the default), `firefox`, `webkit`, or a comma-separated list.
- **Check tags:**
  - `@layout`: overflow, duplicate ids, broken or alt-less images, clipping, layout shift, console and HTTP
    errors, injection.
  - `@a11y`: axe.
  - `@functional`: accordion, tabs, modal focus, carousels, and similar behaviour.
  - `@performance`: budgets in `tests/showcase/performance-budgets.json`.
  - `@states`: preset hover and focus contrast.
  - `@visual`.

## Rules

- **Findings:** fix a finding with a regression test. List it in `tests/showcase/known-findings.json` (with
  check, particle, pattern and reason) only when the maintainer accepts it. `npm --prefix tests/e2e run showcase:accept`
  regenerates the accepted baseline from a results file. Do not run it to silence new findings.
- **Visual baselines** (`tests/e2e/specs/showcase/__screenshots__/{win32,linux}/`, themes argon, nocturne
  and pulse):
  - `npm --prefix tests/e2e run showcase:baselines` creates missing images only.
  - Update a changed image only for one understood, intended change: run
    `bin/showcase-linux-baselines --update-snapshots=changed -g <page>`, then look at the result.
- **No remote resources:** embeds use placeholder ids and remote requests fail.
- **New option values:** when you add an option value or field, check that `ShowcaseCatalogueTest` still
  passes. It requires every field type to be known and every option value to be exercised.

## Definition of done

The affected particles pass their output tests and the themes suite, and a showcase build of the affected
themes passes the browser checks without new findings. Visual differences, if any, were explained and
reviewed. Say which mode and themes you ran.

## References

- `docs/testing/PARTICLE_SHOWCASE.md`: architecture, figures, baseline policy, accepted findings.
- `tests/README.md` ("Particle showcase").

## Related skills

- `genesis-particles`
- `genesis-particle-styles`
- `genesis-playwright`
- `genesis-accessibility`
- `genesis-testing`
