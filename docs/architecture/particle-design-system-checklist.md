# Particle design system: task checklist

Working checklist of the centralized particle styling refactor (spec: GenesisParticleStyling.txt;
architecture: [particle-design-system.md](particle-design-system.md)). `[x]` done, `[ ]` open,
`[~]` partly done / see note.

## 1. Investigation
- [x] Existing Particle Styles (engine sections, per-theme generated defaults, Style Source, `ParticleStyles::apply()`)
- [x] Styles page (filter, collapse, cards), Particle Defaults page, layout manager particle modal
- [x] Blueprint containers (`container.set`, `container.tabs`) and the validator
- [x] Particle migrations framework (`genesis.legacy_content`)
- [x] Token situation: no framework tokens; Pulse has its own (`--pulse-*`); Bootstrap 5.3 root variables
- [x] Particle counts: 84 engine particles (69 shared, 15 platform-only: Joomla 4, WordPress 5, Grav 6), 52 with Particle Styles (651 style fields, 352 names), 955 theme particles (4 with a Style Source)

## 2-3. Responsibilities and classification
- [x] `ParticleStyle\FieldClassifier`: section (content/layout/behavior/appearance/style), style category, preset role
- [x] Explicit corrections: `engines/common/genesis-core/particle-styles/schema.yaml` (theme schema merged over it; field-level `section`/`style_category`/`style_role`)
- [x] Test: every style field of the 52 core particles classified, colour fields always have a role

## 4. Presets
- [x] Framework presets: minimal, accent, outlined, card, elevated, light, dark
- [x] Theme presets (`themes/<theme>/common/particle-styles/presets/*.yaml`), merged by id
- [x] User / outline presets (`config/<outline>/particle-presets.yaml`), `deleted: true`
- [x] Supported presets only (`requires`, at least one value)
- [x] Style Preset field (`stylepreset`) on every particle that supports a preset (admin)
- [x] Preset manager: create, duplicate, rename, delete, import, export, reset to inherited
- [x] Preview: role swatches in the preset manager (colours drawn, tokens by name); the Styles page has a live preview of each particle with the outline's compiled CSS (`Admin\ParticlePreview`, loaded on first use). The layout manager's particle dialog has no preview. The showcase renders every preset on every supporting particle.

## 5. Tokens
- [x] `genesis-core/_tokens.scss` (compiled per outline in genesis-core-responsive.scss)
- [x] Light/dark: tokens follow `[data-bs-theme]` through Bootstrap variables; fixed `--g-light-*` / `--g-dark-*`
- [x] Solid accent (`--g-color-accent-solid`, white text 4.5:1 for any accent) for the Accent preset and hover fills
- [x] Preset appearance (`light` / `dark` / `accent`): wrapper `g-style-appearance-<x>` + `data-bs-theme`; links and Bootstrap buttons in the content follow (`genesis-core/_presets.scss`)

## 6. Inheritance
- [x] `ParticleStyles::resolve()` (values + origin of each value), preset level between Particle Styles / Particle Defaults and the instance
- [x] Value states (`StyleValue`): unset, empty, zero, transparent, explicit; validation
- [x] Documented (particle-design-system.md, "Resolution order")

## 7. Dialogs
- [x] Particle settings grouped: Content, Layout, Behavior, Appearance, Advanced Style Overrides (collapsed) — render-time, no blueprint changes
- [x] Same grouping on the Particle Defaults page
- [x] Inherited / overridden indicators: existing override checkboxes; count of overridden style fields in the Advanced heading
- [x] phpBB mirror and override copies

## 8. Shared definitions
- [x] Roles as the shared style vocabulary; presets defined once by role
- [~] Shared YAML field schemas: not introduced (the 52 sections are generated from the particle blueprints; a second definition would drift). Documented.

## 9-10. Themes and CMS
- [x] All 48 themes: framework presets with no theme files; theme layer optional
- [x] CMS independence: all code in shared classes/templates; config files per outline on every platform
- [x] Theme check: every theme compiles the tokens (test)

## 11. Migration
- [x] `genesis.particle_styles` v1 migration (layouts and imports): `colorsource` mirrored to `stylesource`, invalid `stylepreset` values reported; nothing removed
- [x] Dry-run report CLI: `php bin/particle-styles-report.php`
- [x] Idempotence and legacy precedence tests (existing ParticleStylesTest unchanged and passing)

## 12. Showcase
- [x] Preset scenarios in the scenario generator: every supported preset per particle (`preset-<id>`), an instance override over a preset, Style Source Inherit with a preset
- [x] Showcase a11y (axe), layout and behaviour specs on the preset scenarios (argon, nocturne; button, pricing, feature, flipbox, icon, timeline, accordion, testimonial carousel; 1440 px): first run found Accent (mid-tone accent under dark text, 3.6:1) and Dark (theme link and button colours on the dark surface) failures; fixed with the solid accent and the appearance rules, now 64/64 green
- [x] Preset scenarios on all 49 themes, 390 / 768 / 1440 px: a11y, layout and functional specs, 9957 pass (findings and fixes in particle-design-system.md, "Showcase results")
- [x] Hover / focus states of presets: measured by the showcase `@states` spec (`preset-states.spec.ts`) on all 49 themes
- [x] Catalogue: presets and roles per particle

## 13. Tests
- [x] ParticleStylePresetsTest (integration): incl. rendered wrapper class, appearance and `data-bs-theme`
- [x] Admin: preset manager routes, grouped dialog, Style Preset field
- [x] Tokens compile for every theme; accent text, solid accent and dark accent text have 4.5:1 (all themes)
- [x] Playwright visual baselines (Styles page, colour picker, grouped particle dialog, Particle Defaults): Joomla and Grav 2, win32 and Linux, three browsers; admin specs pass on all five platforms

## 14. Performance
- [x] Presets resolved once per preset/particle per request (cache); no extra stylesheet, no per-instance CSS files
- [x] Particles without presets or Particle Styles take the early return

## 15. Docs
- [x] particle-design-system.md
- [x] particle-styles.md and PARTICLE_SHOWCASE.md cross-links

## 16. Styles page (mockup redesign)
- [x] Sidebar: filter, Theme, Global Styles, Section, Particle Styles, Configuration; one panel shown at a time (remembered per session)
- [x] Particle panel: Style preset cards for the particle type (`styles.particle-<name>.stylepreset`), Appearance key controls (accent swatches from the theme palette, sliders for radius / size / padding), raw fields under a collapsed Advanced
- [x] Type preset in the resolve order: below instance and Particle Default presets; a Particle Style changed from the theme default wins over it
- [x] Live preview: `styles/preview/<particle>` renders the sample content with the unsaved values (POST) in a sandboxed iframe, Light / Dark
- [x] Sample content: `particle-styles/samples.yaml` (52 particles) generated with `php bin/showcase samples`
- [x] Tests: ParticleStylesPageTest, type preset in ParticleStylePresetsTest
- [x] Verified in a logged-in admin on every platform (E2E: panel, presets, key controls, Advanced, live preview POST on Joomla, WordPress, Grav, Grav 2, phpBB); preview frames created on first use

## Blockers / not done
See "Coverage gaps and blockers" at the end of particle-design-system.md.
