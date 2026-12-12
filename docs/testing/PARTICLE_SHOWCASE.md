# Genesis Particle Showcase

The particle catalogue, the generated showcase pages and the Playwright checks that run on them. The history of
the programme that built it (figures, defects found, checklist, final report) is in
[history/particle-showcase-programme.md](history/particle-showcase-programme.md).

## Quick start

```sh
php bin/showcase catalogue                      # tests/.showcase/catalogue.json + summary
php bin/showcase build --mode=quick             # changed particles/themes against origin/master
php bin/showcase build --themes=argon,pulse     # selected themes (one phpunit process per theme)
php bin/showcase build --mode=full --jobs=4     # all 50 themes
php bin/showcase index                          # tests/.showcase/index.html (searchable navigation)
php bin/showcase serve                          # http://127.0.0.1:8090/ (localhost only)

cd tests/e2e
SHOWCASE_THEMES=argon SHOWCASE_VIEWPORTS=390,1440 npm run showcase          # all browser checks
npm run showcase -- --grep @a11y                                            # one kind: @layout @a11y @functional @performance @visual @states
npm run showcase:report                                                     # artifacts/showcase/dashboard.html
```

`npm run showcase` (repository root or `tests/e2e`) runs `playwright test -c playwright.showcase.config.ts`.
Other variables: `SHOWCASE_PARTICLES`, `SHOWCASE_PAGES`, `SHOWCASE_WORKERS` (default half the cores),
`SHOWCASE_PORT`, `SHOWCASE_DIR` (another build folder, e.g. a trial build made with
`SHOWCASE_OUT=… php bin/showcase build …`, which keeps the served build untouched while a run is going on),
`SHOWCASE_MEASURE=1` (performance spec: attach the measurements instead of applying the budgets).

Modes: `quick` = changed particles in the representative themes (argon, base, nocturne, omicron,
pulse, relic); `standard` = every particle in the representative themes; `full` = every theme.
`SHOWCASE_VIEWPORTS`: `standard` (390, 768, 1440), `breakpoints` (each Genesis breakpoint
480/768/960/1200 px and ±1), `full` (320 → 3840) or a comma list. `SHOWCASE_BROWSERS`:
`chromium` (default), `firefox`, `webkit` or a comma list.

The output (`tests/.showcase/`) is git-ignored. The Playwright report goes to
`tests/e2e/artifacts/showcase/` (`html-report`, `results.json`, `junit.xml`).

## Architecture

| Piece | File | Role |
|---|---|---|
| Catalogue | `tests/integration/Showcase/ParticleCatalogue.php` | Discovers every particle blueprint (engine, platform, theme), flattens fields (collections, nested collections, `show_when`, imports), overrides, sources, dependencies |
| Fixtures | `tests/integration/Showcase/Fixtures.php`, `tests/showcase/fixtures/` | Deterministic local media (generated with GD by `fixtures/generate.php`), text profiles (populated, long, unicode, rtl, html, short) |
| Scenarios | `tests/integration/Showcase/ScenarioGenerator.php` | Defaults, populated, empty, minimal, 1/12 items, content profiles, image and link variants, one scenario per option value (with its `show_when` dependencies), pairwise layout combinations, boundary values, invalid input |
| Build | `tests/integration/Showcase/ShowcaseBuildTest.php` (`@group showcase`, excluded from the normal suites) | Renders one page per particle and theme on the integration test platform, one section per scenario; manifest per theme |
| Decoration | `tests/integration/Showcase/ShowcasePage.php` | Labels every scenario (id `<theme>/<particle>#<scenario>`, configuration JSON), records empty output |
| Report data | `tests/integration/Showcase/CatalogueReport.php` | Per particle: schema, scenarios, coverage, exclusions, known issues |
| Catalogue checks | `tests/integration/Showcase/ShowcaseCatalogueTest.php` (normal integration suite) | Every blueprint found, every field type known, every option value exercised, deterministic unique scenarios, pairwise coverage |
| CLI | `bin/showcase` | catalogue / build / index / serve |
| Server | `tests/showcase/router.php` | Static files only, `php -S 127.0.0.1:…` |
| Browser checks | `tests/e2e/playwright.showcase.config.ts`, `support/showcase.ts`, `specs/showcase/*.spec.ts` | Layout checks per page and viewport; remote requests blocked |
| Accessibility | `specs/showcase/a11y.spec.ts` | axe-core, WCAG 2.0–2.2 A/AA, per scenario section; minor impact is a warning |
| Behaviour | `specs/showcase/functional.spec.ts` | Accordion, tabs, modal (focus in, Escape, focus back), carousels, flip box, table search, animated number; a second instance keeps its state (instances that move by themselves are not used for the comparison) |
| Performance | `specs/showcase/performance.spec.ts`, `tests/showcase/performance-budgets.json` | DOM elements per scenario, script and style bytes, requests, duplicate assets |
| Preset states | `specs/showcase/preset-states.spec.ts` (`@states`) | In every `preset-*` scenario, up to 12 links, buttons and tabs hovered and focused from the keyboard: text contrast on the composited background, a visible focus change (2.4.7), no fully transparent text. A failure the theme's own colours also have (populated scenario, or a pair in the theme's accepted palette) is a warning |
| Visual | `specs/showcase/visual.spec.ts`, `specs/showcase/__screenshots__/` | Populated scenario of every page of argon, nocturne and pulse, Chromium 390 and 1440 (see Visual baselines) |
| Placement | `ShowcaseBuildTest::buildPlacementPage()` | `<particle>--placement.html`: the populated scenario in a boxed, a full-width, a 3/9 and a 6/6 section, the header and the footer |
| Full pages | `ShowcaseBuildTest::buildLayoutPages()` | `theme-page-<preset>.html`: every layout preset of the theme (not `_error`, `_offline`, `_body_only`) as a whole page with the theme's own particle settings; each top-level section is checked like a scenario |
| Style presets | `ParticleCatalogue::stylePresets()`, `ScenarioGenerator` `presets` group | Per particle the supported [style presets](../architecture/particle-design-system.md) and its field roles (catalogue `stylePresets`); scenarios `preset-<id>` for every supported preset, `preset-<first>-override` (an instance colour over the preset) and `preset-<first>-inherit` (Style Source Inherit); the layout, a11y and behaviour specs check them like any scenario |
| Security | `ScenarioGenerator` `security-attributes`, `layoutChecks()` | Every text and link field breaks out of its attribute (`" data-xss="1`); any `[data-xss]` element or a set `window.__xss` fails the page (attribute-injection, script-injection); the `html` profile covers element injection |
| Bootstrap audit | `tests/integration/Particles/BootstrapComponentCoverageTest.php` | Every Bootstrap component class a template uses that Genesis does not compile is styled by the engine or the theme, or is a reviewed hook |
| Dashboard | `tests/e2e/scripts/showcase-report.mjs` | Static HTML from `results.json`: totals, per spec and per theme, every finding with filters (theme, spec, check, severity, accepted) |
| CI | `.github/workflows/tests-showcase.yaml` | quick (pull requests), standard (master), full (weekly / manual, Firefox and WebKit too) |
| Accepted findings | `tests/showcase/known-findings.json` | Each with check, particle, pattern and reason; nothing else is accepted |

Layout checks (`layoutChecks()`): render error, horizontal overflow, duplicate id, broken image,
image without alt, zero size, outside its container, grid overlap, invisible control, clipped text,
layout shift; plus console errors, JavaScript exceptions, failed requests, HTTP errors and remote
requests recorded by `PageProblems`.

Security checks (`layoutChecks()`): attribute-injection, script-injection.

Rules: no remote resources (YouTube/Vimeo embeds use placeholder ids and are blocked); visual
baselines are never updated blindly (`updateSnapshots: 'none'`, review every diff); a finding is
fixed with a regression test or listed in `known-findings.json` with a reason.

## Visual baselines

Baselines live in `tests/e2e/specs/showcase/__screenshots__/<platform>/<project>/`, one per page of the visual themes
(`SHOWCASE_VISUAL_THEMES`, default argon, nocturne, pulse) for `showcase-chromium-390` and `showcase-chromium-1440`
(`SHOWCASE_VISUAL_PROJECTS`). The configuration never writes them (`updateSnapshots: 'none'`):

1. Make missing ones deliberately: `npm run showcase:baselines` (`--grep @visual --update-snapshots=missing`).
2. Look at every new image before committing it; commit them with the reason (new particle, new theme, intended change).
3. A failing comparison is a change to explain first: the diff image is in the report. Update a baseline only once the
   change is understood and intended (`--update-snapshots=changed` for that page only, never for a whole run).

Font rendering differs between Windows, macOS and Linux, so each platform has its own set. Both are committed:
`win32` (880 images) for local runs on Windows, and `linux` (880 images) for CI. CI compares in Playwright's Linux image
(`mcr.microsoft.com/playwright:v1.65.1-noble`), the one the Linux set was made in, so the browser build and fonts are the
same. Make or update Linux baselines on Windows or macOS with `bin/showcase-linux-baselines` (after
`php bin/showcase build`): the repository is mounted read-only, only the Linux baseline folder and the artifacts are
writable, and the static server runs on 127.0.0.1 inside the container. Without arguments it writes missing images
only; pass Playwright arguments for one intended change, e.g. `--update-snapshots=changed -g pulse-engine-pricing`.
Keep the image tag in step with `@playwright/test`.

## Bootstrap audit

Genesis compiles Bootstrap's reboot, type, images, tables, forms, buttons, transitions, dropdown, button group, nav,
navbar, close, offcanvas, modal, tooltip, popover, helpers, grid and utilities. Accordion, alert, badge, breadcrumb,
card, carousel, list group, pagination, placeholders, progress, spinners and toasts are not compiled. The templates
that use those classes (engine: Alert, Articles Scroller, Genesis Features, Testimonial Card, Image Carousel, Progress
Bar, Advanced Progress Bar, Audio Player; 13 theme accordions; Pulse Component Showcase) style them themselves, or the
theme compiles the component (Pulse imports breadcrumb and toasts). `card`, `card-img-top` and `page-item` are hooks
only. `BootstrapComponentCoverageTest` keeps it so; it also fails when one of these components starts being compiled.

## Accepted baseline

`tests/showcase/known-findings.json` holds findings reviewed one by one, each with its reason. Large families that
need a design decision rather than a code fix (theme palette contrast, target sizes and a few overflow cases in
theme demo content) are recorded in a generated file, `tests/showcase/known-findings-baseline.json`, so that the
suites fail on anything new:

```sh
cd tests/e2e
node scripts/showcase-baseline.mjs artifacts/showcase/results.json [more results.json ...]
```

- Contrast: one entry per theme listing the exact foreground/background pairs found, so a new colour pair fails.
- Other `a11y:*` rules and horizontal overflow: one entry per theme, particle and rule.
- JavaScript exceptions, HTTP errors, duplicate ids and render errors are never baselined.

Every entry is `"status": "open"`. Regenerate only after reading the run's failures, and review the diff of the
file before committing it; an entry that disappears means the finding was fixed.

## Open findings (decisions for the maintainer)

Accepted in `tests/showcase/known-findings.json` with `"status": "open"` so the suites stay green; they are not fixed
(counts as of the 2026-12-07 run):

- **Theme palettes (48 themes, 1,164 colour pairs below 4.5:1 / 3:1):** accent and muted colours of the themes' own
  palettes, e.g. Argon's accent `#4db2b3` with white text (2.51:1). Changing them changes each theme's look: a design
  decision per theme. The exact pairs are in `known-findings-baseline.json` (one entry per theme).
- **Theme templates (744 theme/particle/rule entries, baseline):** mostly icon-only links without a name (Swiper,
  Popup Module, Promo Image, Content List, Grid Content, Carousel, Video Grid, Photo Collage, Profile, Slider, menus),
  images without `alt` (Swiper, Slider, Image Slider, Showcase), carousel arrows and dots under 24 px (Swiper Carousel,
  Articles Scroller, Team Carousel, Strips Slider, Social), and small overflows from negative-margin grids that the page
  wrapper cuts off (Latest News, Featured Videos, Recent Reviews, Promo, Case Studies patterns). Many appear only with
  empty settings (a link without title). Each is a template change per theme; the baseline keeps them from spreading.
- Particles placed in a dark footer (`placement-footer`): the theme's particle colour defaults (titles, headings, set
  inline) suit the content sections, so the text stays dark on the dark footer until the colours are changed; content
  links in the footer keep the theme link colour (Argon `#337677` on `#312f38`, 2.5:1).
- Mailchimp (35 themes): Mailchimp's embed ids, styled by id in 11 themes; two signup forms on a page share them.
- Image Popover: markers at 0 % / 100 % are half outside the image (off the page at 390 px).
- Leviathan Swiper: another target under the pagination in some layouts (target size).
- Argon: testimonial card text `#6f788c` (4.42:1), `.btn-primary` without a background on Flip Box Pro's dark back face.
