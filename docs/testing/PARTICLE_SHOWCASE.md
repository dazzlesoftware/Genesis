# Genesis Particle Showcase – architecture and checklist

Working document for `GenesisParticles.txt` (particle catalogue, showcase, exhaustive particle tests).
Kept in the repository so the work can resume in any session. Update it as items complete.

Legend: `[x]` done · `[~]` in progress · `[ ]` not started · `[!]` blocked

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

## Figures (2026-12-06)

- 1,039 particles: 69 engine, 15 platform, 955 theme (50 themes; child themes inherit)
- 20,038 fields, 18,478 option values, 100 % exercised; about 30,500 scenarios (generation ≈ 3 s)
- Full build of 49 themes ≈ 11 min (6 jobs); all themes: layout 25,964 tests (390, 1440 px, 31 min), a11y 12,982 tests (1440 px, 54 min), behaviour 1,516, performance 12,982
- Accepted baseline: 48 theme palettes (1,164 colour pairs below AA) and 744 theme/particle/rule entries

## Defects found and fixed

| Defect | Fix | Regression test |
|---|---|---|
| Imagegrid `class` field was a checkbox in 7 themes (akari, alchemy, apogee, gryphon, kovana, lucida, pelagia), so the CSS class saved as `1` | `input.selectize` | `ShowcaseCatalogueTest` (CSS class fields are text) |
| Video particle: source "preset" without a style preset read `presets[null]` | Preset video resolved only when a preset is set, else `styles.slideshow.video` | `VideoOutputTest::testPresetSourceWithoutAStylePresetRendersNoPlayer` |
| Image particle: missing image files gave `srcset` with empty URLs | `srcset` only when both 1x and 2x resolve | `ImageOutputTest::testMissingImageFilesGiveNoSrcsetWithEmptyUrls` |
| Single Page Nav: an invalid selector in the settings threw in the browser | `query()` / `matches()` helpers with try/catch | layout checks (javascript-exception) |
| To Top: `id="g-totop"` duplicated with two instances; only the first worked | `class="g-totop-link"` (the script still accepts `#g-totop`), theme SCSS updated (aeonix, altairis, mosaic) | `TotopOutputTest`, `tests/js/frontend/totop/index.test.js` |
| **Bootstrap audit:** the bundled Bootstrap JavaScript drives modals, tooltips and popovers (`data-bs-toggle`), but their CSS was never compiled: the Modal particle's dialog sat in the page as invisible, focusable blank space and opened without overlay | Bootstrap `modal`, `tooltip`, `popover` partials in `genesis-core/_bootstrap.scss` | a11y spec (aria-hidden-focus), layout checks |
| Carousels (Articles Scroller, Content Carousel/Pro, Team, Clients): hidden slides were `aria-hidden` but their links stayed focusable | hidden slides also `inert` | a11y spec (aria-hidden-focus) |
| Animated Heading marquee: the repeated copy kept focusable links | copy is `inert` | `AnimatedHeadingOutputTest::testMarqueeCopyIsInert` |
| Advanced Progress Bar: `role="progressbar"` without a name | `aria-labelledby` the visible label | `AdvancedprogressbarOutputTest::testProgressBarIsNamedByItsLabel` |
| Testimonial Carousel: `aria-label` on a `div` without a role | `role="img"` | `TestimonialcarouselOutputTest` |
| Button, Social, To Top, Logo, Swiper navigation: `aria-label` hid the visible text (WCAG 2.5.3); an empty button was an unnamed link | aria-label only for icon-only content; the logo is named by its content; a button without text is named "Button"; Swiper's a11y labels follow the button text | `ButtonOutputTest`, `SocialOutputTest`, `TotopOutputTest`, `LogoAccessibleNameTest`, `SwipercarouselOutputTest`, `tests/js/frontend/swiper.test.js` |
| Feature: an icon without a title was `role="img"` with an empty name | decorative (`aria-hidden`) | `FeatureOutputTest::testIconWithoutTitleIsDecorative` |
| Carousel dots and indicators 10px (WCAG 2.2 target size 2.5.8) | 24px buttons, transparent borders keep the visible dot | a11y spec (target-size) |
| Default colours below 4.5:1: Team designation `#777777`, Articles Scroller accent, Price List tag and Feature custom buttons `#e91e63`; Price List old price at 60% opacity | `#767676`, `#d81b60`; old price in the text colour | a11y spec (color-contrast), output tests |
| Simple Counter in 49 themes: number text chosen for the theme accent, on Bootstrap's primary blue (3.4:1) | `bin/builder/generate-theme-particle-styles.php`: Block Color defaults to Custom (the accent) | a11y spec |
| 10 themes' Lists, Accordion Slider, Simple Menu, Flipping Cards: 0 or text "per row" threw (`array_chunk()`, `ceil()`) | `batch(max(1, …|int))` | `ThemeParticleInvalidInputTest` |
| 5 themes' Swiper Carousel: an unknown layout included a missing template | falls back to `standard` | `ThemeParticleInvalidInputTest` |
| Krypton Chartist: `</…` in the chart data ended the inline script and failed the page | `</` escaped in the script data | `ThemeParticleInvalidInputTest` |
| Testimonial Carousel: arrows and dots shown with no or one testimonial | only with two or more shown testimonials | `TestimonialcarouselOutputTest::testDefaults` |
| Calendar: adjacent-month days `rgba(127,127,127,.5)` (1.8:1) in the engine, `rgba(0,0,0,.3)` (2.3:1) in 7 themes (aetheria, bastion, cadence, mythara, omicron, summit, vortex) | muted from the text colour (`color-mix(in srgb, currentColor 70%, transparent)`) | `CalendarAdjacentMonthContrastTest` |
| Argon Swiper pagination bullets: 10px targets (found on the full home page too) | 24px buttons, the 10px dot kept in the padding box | a11y spec (target-size; the open finding is removed) |
| Fixed Header atom of 31 themes: `new Headroom(document.querySelector(section))` threw on every page without that section (apex, omicron, ... all pages), an invalid selector threw, and its globals clashed with a second instance | in a function, stops when the section is missing or the selector invalid | `ThemeFixedHeaderGuardTest`, layout checks (javascript-exception) |
| Long words and URLs (long content profile) widened the page from buttons, headings, tabs, alerts, flip boxes, block numbers, tabbed cards, testimonial cards and theme particles; themes with `overflow-x: hidden` on `#g-page-surround` cut the text off instead (Argon) | `.g-particle { overflow-wrap: anywhere }` (not tables or code), `.g-heading { max-width: 100% }` | layout checks (horizontal-overflow now also reports content cut off by the page wrapper) |
| Clients grid: the carousel's negative margins stuck out of the column (and the page in a full-width section) | `column-gap` in grid mode | layout checks |
| Image Carousel in a full-width section: the arrows were half off the page | inside the carousel in `.g-flushed` sections | layout checks (placement-fluid) |
| Pulse: Sidebar Nav, Media Grid, Media Featured, Category Cards added 0 to number settings (`string + int` TypeError for text) | `|int` | `ThemeParticleInvalidInputTest` (pulse cases), found by the security-attributes scenario |
| Pulse: `.btn` and action buttons never wrapped, chips and media-card menus overflowed | buttons wrap (`max-width: 100%`), action labels and chips end with an ellipsis, action rows wrap, no negative margin on the card menu | layout checks |
| Aetheria Swiper and Slideshow: Swiper 3.1.2 and its CSS from cdnjs (blocked by CSP-minded sites, a 2015 library), selectors shared by every instance, `window.onload` overwritten; Leviathan Swiper: Swiper 3 options with Swiper 14 (pagination and arrows did nothing) and Swiper 3 CSS from cdnjs | the bundled Swiper (`genesis-assets://js/swiper.js`, `css/swiper.css`), per-instance roots, Swiper 14 options; arrows named by their text | layout checks (javascript-exception, remote requests), a11y spec |
| Leviathan Swiper bullets 15px, 23px apart (2.5.8) | 25px apart | a11y spec |
| Placement pages: the theme's header image (`genesis-media://header/img01.jpg`) was missing on the test platform | the build copies the theme images into the media folder | layout checks (http-error) |
| 19 themes' Horizontal Menu, 4 Simple Menus: items without text were empty, unnamed links | skipped | `ThemeParticleInvalidInputTest::testMenuItemsWithoutTextAreSkipped` |
| E2E content-source fixtures: the Joomla outline was written to `templates/<theme>` instead of the style's template folder (`tpl_<theme>`), so the Content Sources page used the default outline; family categories were created through `v1/<family>/categories`, which the Academy/Blog/Codex packages route to a controller they do not ship (HTTP 500) | Folder from `#__template_styles.template`; posts go into the category the family installs; Joomla 6 image via `GENESIS_JOOMLA_TAG` (the packages need it) | `content-sources.spec.ts` (Docker) |
| Full pages: Mosaic's "Coming soon" preset holds a Joomla module instance, a particle only the Joomla engine has | The neutral page build renders it as a labelled placeholder (`ShowcaseBuildTest::withoutJoomlaModules`) | `ShowcaseBuildTest` (mosaic) |
| Full pages (axe link-name): empty link overlays stretched over cards in 115 theme templates (Latest News, Latest Blogs, Case Studies, Team, Swiper, Media Quotes, Recent Reviews, Activities) | `aria-label` from the item title, else "Read more" | `ThemeLinkNameTest` |
| Full pages: Image Grid links of 46 themes were named only by the caption; Cognita's items have no caption field, so every link was unnamed | Caption, else title or subtitle; "Image <n>" without any | `ThemeImagegridLinkNameTest` |
| Full pages: the Newsletter submit link of 8 themes showed only its icon without button text | `aria-label="Subscribe"` when the button text is empty | `ThemeLinkNameTest` |
| Full pages: To Top with an icon-only HTML content (Aetheria's demo) was unnamed | `aria-label` whenever the link has no visible text | `TotopOutputTest::testIconOnlyContentIsNamed` |
| Full pages: a logo with text `" "` and a blank SVG (Omicron, Valora "Coming soon") was an empty link titled `" "` | Text and SVG trimmed before use | `LogoOutputTest::testWhitespaceTextAndSvgAreNoContent` |
| Behaviour spec: the isolation control could be an autoplaying Image Carousel (4.5 s interval, longer than the stillness check); flip boxes were clicked in the middle, on a content link, which by design does not flip | Autoplaying instances are never the control; the flip box is clicked in a corner | `functional.spec.ts` |
| Carmine and Verbatim Parallax: the script ran `querySelector(...)` on every page and threw without the element | in a function, stops when the element is missing | `ThemeParallaxGuardTest` |
| Aquila and Atelier sliders (and Atelier comments): Swiper's `thumbs` option needs the Thumbs module, which the bundled Swiper 14 does not include, so every slider with thumbnails threw | thumbnails kept in step by `slideChange` and click handlers; only when the thumbnail element exists | `ThemeSliderThumbsTest` |
| Content Tabs in 20 themes: `querySelector(link.hash)` threw for tab ids with non-ASCII or leading digits | panel found by comparing the decoded id | `ThemeContentTabsPanelTest`, `tests/js/frontend/theme-contenttabs.test.js` |
| Gryphon Slideshow and Firecrest Slider: jQuery leftovers (`container.parents()`, `addClass()`) and a callback that used an undefined `container` threw on every page with the particle; Gryphon's thumbnails used the missing Thumbs module | plain DOM; the thumbnails kept in step by hand | `ThemeInitScriptLeftoversTest`, `ThemeSliderThumbsTest` |
| Sliders of Aquila, Atelier, Firecrest and Lucida: `centeredSlides` got the string `"false"`, so every slider was centred | the data attribute compared with `'true'` | `ThemeInitScriptLeftoversTest` |
| Shared `tabs.js` (Header, Link, Feature, Showcase, News and Article Tabs): `querySelector(link.hash)` threw for a bare `#` link (Cognita News Tabs and Article Tabs) or an id that is not a valid selector, and the tab set was never set up | panels found by id | `tests/js/frontend/tabs.test.js` |
| **Security:** Virelia Product List printed the product name, custom id, price and custom attribute names and values into the Snipcart link attributes unescaped (attribute break-out, event handlers) | values escaped for attributes, attribute names limited to `[a-z0-9-]` | `ThemeProductListAttributesTest` |
| Relic Mini Player: the quote of `data-miniplayer-audio-track` closed only for a local or external source, so other values swallowed the following markup into a requested URL; URL, artist and title unescaped; an empty source made `new Audio('')` request the page | the attribute always closes, values escaped, no player without a source | `ThemeMiniplayerMarkupTest` |
| Nocturne Promo Content: `querySelector('#' + setting)` threw for an element id with spaces or a leading digit | `getElementById` | `ThemeInitScriptLeftoversTest::testInlineScriptsDoNotBuildSelectorsFromSettings` |
| Shared `native-grid.js` (Latest News, Team, Social Feed of 9+ themes): items were made `position: absolute` without `left`/`top`, so the translation was added to their static position and the right-hand columns sat off the grid at desktop widths | items anchored at `0, 0` | `tests/js/frontend/native-grid.test.js` |
| Omicron home preset: SVG images at `templates/genesis_omicron/images/...` (a Joomla folder, and `xlink:href`, which the `|html` filter does not resolve) | `href="genesis-theme://images/..."` | `ThemeLayoutPortablePathsTest` |
| Nectarion particle test presets: the video URL and button font fields held the sample sentence (HTTP 404 for a video named after it) | emptied | layout checks (http-error) |
| Castora, Morphos, Relic default logo SVG: ids from the drawing program, duplicated when the logo appears twice | removed | `ThemeLogoSvgIdTest` |
| Pinnacle: titles had `white-space: nowrap` and ran off the page at phone widths | wrap within the column | layout checks |
| Shared `tabs.js`: the list items between the tablist and its tabs kept the `listitem` role (axe aria-required-children, aria-required-parent, listitem in Header, Link, Showcase, Feature, News and Article Tabs) | presentation, as in Content Tabs | `tests/js/frontend/tabs.test.js` |
| Newsletter and Mailchimp of 37 themes: the email field's label was `display: none`, so the field had no name | `aria-label` from the placeholder setting, else "Email address" | `ThemeNewsletterInputLabelTest` |
| Showcase server: theme data files (`themes/<theme>/common/json/`, Axiom's particles.js presets) were refused (HTTP 404) | the router serves them (still no package or composer files) | layout checks (http-error) |
| `particlesJS.load()` was missing from the bundled particles.js, so themes calling it threw | `load(id, path, callback)` fetches the JSON and warns on failure | `tests/js/frontend/particles.test.js` |
| Latest News, Team and Social Feed filter bars of 15 themes never wrapped (overflow at 390 px); Social links of 4 themes had `white-space: nowrap` | nav `flex: 1 1 auto; min-width: 0`, rows wrap | `ThemeFilterNavWrapTest`, layout checks |
| Popup Grid (altairis, apex, krypton, nuclide): its script was added once per instance | added once per page | `ThemeScriptOncePerPageTest` |
| Newsletter submit button with a long label overflowed narrow columns | `max-width: 100%`, wraps | layout checks |
| Full-page builds: labels were inserted inside nested sections (flex rows), squeezing coming-soon pages; theme images referenced by CSS as `../images/...` were missing | labels only before top-level `g-` sections; images also copied to `media/images/` | `ShowcaseBuildTest` |
| Responsive (320 px): the showcase's own scenario note (`p.showcase-meta`, configuration JSON) did not wrap, most of the 128 overflow findings | `overflow-wrap: anywhere` in `tests/showcase/assets/showcase.css` | layout checks (`SHOWCASE_VIEWPORTS=full`) |
| Testimonial Card at 320 px: the author row (avatar, name, role) never wrapped | row wraps, avatar `max-width: 100%`, text `min-width: 0` | layout checks |
| Relic: the top-level menu never wrapped (overflow from 320 to 414 px); Mailchimp stacked layout: the inline input box was reported far right of its input in WebKit, and the input was wider than a 320 px column | menu wraps; input box `display: block`, input `max-width: 100%` | layout checks (WebKit, 320 px) |
| Price List tag on Minimal and Outlined: theme tag colours on a transparent preset (Firefox / WebKit contrast); Omicron (RTL) tag placed with `left` | the solid accent and its text colour; `inset-inline-start` | a11y spec, layout checks (RTL) |
| Articles Scroller ticker: link line box 23.3 px (target size in Firefox) | `line-height: 1.5rem` | a11y spec (target-size) |
| Pulse with the Light / Dark / Accent presets: Pulse's own tokens (`--pulse-text`, `-muted`, `-surface-bg`, ...) kept the page colours inside a preset surface | `pulse/components/_presets.scss` maps them to the preset variables | a11y spec, `@states` |
| Autoplay ignored reduced motion (Content Carousel/Pro, Articles Scroller, Clients, Team Carousel, Testimonial Carousel, Slideshow, Testimonials, Swiper, Stories, Flip Cards); Animated Number counted up | no autoplay and no counting with `prefers-reduced-motion: reduce` (WCAG 2.2.2, 2.3.3) | visual spec (stable screenshots) |
| No keyboard focus ring on buttons and bare `<button>`s: Bootstrap sets the focus shadow colour in the button variants Genesis does not compile | `--bs-btn-focus-shadow-rgb` defaults to the primary colour in `.btn` | `@states` (focus-visible) |
| Content Carousel: fixed height, so taller slide content (Firefox / WebKit at 390 px) ran under the dots, which covered its button | the height is a minimum (Pro keeps the fixed height its layout needs) | a11y spec (target-size, Firefox / WebKit) |
| Preset hover / focus (Minimal hover tint under accent text, Accent buttons, theme link hover greys, ticker arrows, Feature outline button) | see [the design system](../architecture/particle-design-system.md), Showcase results | `@states` |
| Visual spec: Spacer (no visible box) failed the screenshot; the Video player changed between runs (autoplaying frame, play / pause state) | skipped when the scenario has no size; the player is masked | visual spec (three identical runs) |
| Visual spec on Linux: Date pages changed with the build day (Date prints today, Copyright and the Pulse footer note this year); a paused video kept the frame it reached and its playing state | pages are built with a fixed clock, Monday 15 June 2026 12:00 UTC (`ShowcasePage::freezeClock`); videos go back to their poster, paused, with their metadata loaded | visual spec, Windows and Linux |
| a11y spec: axe in Firefox and WebKit ran past two minutes on the largest carousel and slider pages | `test.slow()` outside Chromium | a11y spec |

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

Accepted in `tests/showcase/known-findings.json` with `"status": "open"` so the suites stay green; they are not fixed:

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

## Checklist

1. [x] Machine-readable particle catalogue, auto-discovered (`bin/showcase catalogue`)
2. [x] Deterministic fixtures (local media, text profiles, no remote resources)
3. [x] Scenario generator: every option value, `show_when` dependencies, pairwise layouts, boundaries, invalid input
4. [x] Showcase build per theme with manifest; failing scenarios re-rendered one by one
5. [x] Showcase index with search, origin and status filters, preview at a chosen width
6. [x] Layout checks in Chromium (Argon clean)
7. [x] All 49 themes build without errors (neon-demo is demo content, not a theme); layout (390, 1440 px) and a11y (1440 px) checks run on every theme: green with the reviewed `known-findings.json` and the generated baseline
8. [x] Responsive: breakpoints ±1 and 320 → 3840 on the representative themes (`SHOWCASE_VIEWPORTS=full`: 25 widths; argon, nocturne, omicron, pulse, relic)
9. [x] Firefox and WebKit runs (layout, a11y, behaviour at 390 and 1440 px on the representative themes)
10. [x] Accessibility: axe (WCAG 2.2 AA) per scenario (`specs/showcase/a11y.spec.ts`) on every theme; what remains is recorded as open (theme palettes, theme template names and targets: see Open findings)
11. [x] Functional specs: accordion, tabs, carousel, modal, counter, dropdown, media; multiple instances isolated
12. [x] Visual regression with reviewed baselines (argon, nocturne, pulse; Chromium 390 and 1440 px; Windows and Linux: 880 images each, three identical runs on Windows, a second identical run on Linux)
13. [x] Performance budgets: DOM size, requests, duplicate assets (layout shift in the layout checks)
14. [x] Container placement: boxed / fluid / narrow / sidebar / header / footer
15. [x] Bootstrap compatibility audit: modal/tooltip/popover CSS added; the other uncompiled components are styled by the particles or themes (`BootstrapComponentCoverageTest`)
16. [x] CMS content sources: `tests/e2e/specs/content-sources.spec.ts` with opt-in fixtures (`GENESIS_E2E_CONTENT_SOURCES=1`, `GENESIS_JOOMLA_EXTRAS` for Academy/Blog/Codex, which need Joomla 6: `GENESIS_JOOMLA_TAG=6-php8.3-apache`); Grav and phpBB have no provider (Manual Content only, `PlatformIsolationTest`, `ThemeContentSourceTest`). Passed in Docker: Joomla 6 (`joomla.articles`, `academy.posts`, `blog.posts`, `codex.posts`) and WordPress (`wordpress.post`, `wordpress.page`)
17. [x] Admin lifecycle: `admin-layout-manager.spec.ts` particle lifecycle (add Custom HTML, configure, save, frontend, remove, gone); with the existing add / move / settings / save tests. Passed in Docker on Joomla, WordPress, Grav 1.7, Grav 2 and phpBB (35 tests)
18. [x] Security / escaping: `html` profile (elements) and `security-attributes` (attribute break-out) on every text and link field
19. [x] HTML report / dashboard (`tests/e2e/scripts/showcase-report.mjs`)
20. [x] CI: quick on pull requests, standard on master, full weekly and on demand
21. [x] Full-page integration pages per theme (`theme-page-<preset>`; the layout, a11y and performance specs check them)
22. [x] Final consolidated report (below)
23. [x] Hover and focus states of the style presets (`@states`, all 49 themes)

## Final report (2026-12-07)

Every run on a Windows workstation, showcase built from the full mode (49 themes; `base` is a skeleton without pages).

| Run | Scope | Result |
|---|---|---|
| Layout, a11y, behaviour, performance | all 49 themes, 390 / 1440 px (a11y 1440) | green with `known-findings.json` and the baseline (figures above) |
| Style presets | 31 particles with presets, 49 themes, 390 / 768 / 1440 px | 9,957 passed, 39 skipped |
| Hover and focus (`@states`) | the same pages, 1440 px, 1,505 tests | first run 320 failing pages; after the fixes 1,505 passed: 3,676 warnings on 239 pages are the themes' own colours (the same text colour without a preset, or a pair of the theme's accepted palette), 7 findings accepted in `known-findings.json` (Vortex's purple page, unstyled Pricing buttons of Aeonix / Alchemy / Omicron, Valora's table row hover) |
| Responsive (`full`: 25 widths, 320 → 3,840 px and breakpoints ±1) | argon, nocturne, omicron, pulse, relic | 31,200 tests; 128 failures fixed (harness note, Testimonial Card, Relic menu and Mailchimp); the failing pages rerun green |
| Firefox and WebKit | the representative themes, 390 / 1440 px, layout, a11y, behaviour | 10,344 tests; 42 failures fixed or classified (Price List tag, ticker line height, Pulse tokens, Relic Mailchimp, Content Carousel dots, axe time); Omicron slider and content-tab pairs seen only there added to its palette entry |
| Visual | argon, nocturne, pulse, Chromium 390 / 1440 px | 880 baselines per platform (Windows, Linux) reviewed; repeated runs identical (Animated Number and Video made stable); CI compares the Linux set |
| Content Carousel after the height change | all 49 themes, 390 / 768 / 1440 px | 441 passed |

What stays open is listed under Open findings: theme palettes, theme template names and targets, and the
decisions they need.

