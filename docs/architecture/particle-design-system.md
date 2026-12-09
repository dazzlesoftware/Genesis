# Particle design system

A shared styling layer for every particle, on every theme and CMS: **design tokens** (CSS custom
properties), **roles** (what a style field does), **presets** (named looks defined once by role),
a fixed **resolution order**, and particle dialogs grouped by responsibility. It builds on
[Particle Styles](particle-styles.md) (the outline-wide per-particle defaults of the Styles page)
and changes neither their data nor their precedence.

Status and open items: [particle-design-system-checklist.md](particle-design-system-checklist.md).

## Overview

| Piece | Where |
| --- | --- |
| Tokens | `engines/common/genesis-core/scss/genesis-core/_tokens.scss` (compiled per outline through `genesis-core-responsive.scss`) |
| Preset surfaces (links, Bootstrap buttons) | `engines/common/genesis-core/scss/genesis-core/_presets.scss` |
| Field classification | `Genesis\Framework\ParticleStyle\FieldClassifier` + `engines/common/genesis-core/particle-styles/schema.yaml` |
| Presets | `Preset`, `PresetRepository`, `PresetResolver` (same namespace); framework presets in `engines/common/genesis-core/particle-styles/presets/*.yaml` |
| Value states and validation | `Genesis\Framework\ParticleStyle\StyleValue` |
| Resolution at render time | `Genesis\Framework\ParticleStyles::resolve()` / `apply()` (Twig `particle_styles()`, `templates/content/particle.html.twig`) |
| Admin: Style Preset field, grouped dialogs | `Genesis\Admin\Particles::getBlueprintForm()`, `platforms/common/templates/forms/particle-fields.html.twig` |
| Admin: preset manager | Styles page > Particle Presets (`Genesis\Admin\Controller\Html\Configurations\Styles`, `Genesis\Admin\ParticlePresets`) |
| Admin: Styles page (sidebar, Particle Styles panels, live preview) | `styles.html.twig`, `particle-panel.html.twig`, `Genesis\Admin\Styles::keyFields()`/`palette()`, `Genesis\Admin\ParticlePreview`, `particle-styles/samples.yaml` (`php bin/showcase samples`), `platforms/common/application/styles/index.js` |
| Migration | `Genesis\Component\Particle\Migration\ParticleStylesMigration` (`genesis.particle_styles` v1) |
| Dry-run report | `php bin/particle-styles-report.php` |
| Tests | `tests/integration/Particles/ParticleStylePresetsTest.php`, `tests/integration/Admin/ParticleDesignAdminTest.php`, showcase preset scenarios |

No particle blueprint was rewritten: sections, categories and roles are worked out at runtime
from field names and types, corrected by `schema.yaml`. Stored keys, validation and the
templates of the ~1,040 particles (84 engine, 955 theme) are unchanged, and theme or third-party particles take part
without changes.

## Design tokens

`_tokens.scss` defines CSS custom properties on `:root, [data-bs-theme="light"]`, with overrides
for `[data-bs-theme="dark"]`. It is compiled with the outline's Styles, so the accent comes from
`accent.color-1` (Pulse: `accent.primary`) and the text colour from `base.text-color`. A theme
without them falls back to Bootstrap's variables. Every selector is `:root`/`[data-bs-theme]`
with no `!important`, so a theme overrides any token by redefining it.

| Group | Tokens |
| --- | --- |
| Brand | `--g-color-accent`, `-hover`, `-text` (4.5:1 on white and on light greys down to #e4e6e9; in dark mode the dark version), `--g-page-accent-text` (4.5:1 on the theme's own page background: base, then body, then main, the first one that is opaque, e.g. Quark's #27292b; used by Minimal and Outlined, which have no surface), `-subtle`, `--g-color-on-accent(-hover)` (white or #212529, whichever passes), `--g-color-accent-solid(-hover)` + `--g-color-on-accent-solid` (the accent darkened until **white** text has 4.5:1), `--g-color-secondary`, `-success`, `-info`, `-warning`, `-danger` |
| Surfaces and text (follow the colour mode) | `--g-surface`, `-raised`, `-sunken`, `-hover`, `--g-text`, `--g-text-heading`, `--g-text-muted`, `--g-border-color(-strong)` |
| Fixed palettes (Light and Dark presets) | `--g-light-*` and `--g-dark-*`: `surface`, `surface-hover`, `text`, `heading`, `muted`, `border`, `accent-text` |
| Typography | `--g-font-body`, `--g-font-heading`, `--g-font-size-{xs,sm,md,lg,xl,2xl}`, `--g-font-weight-*`, `--g-line-height` |
| Spacing, shape, depth | `--g-space-0..5`, `--g-radius-{0,sm,md,lg,xl,pill}`, `--g-shadow-{none,sm,md,lg}` |
| Motion | `--g-duration-{fast,base,slow}` (0 with `prefers-reduced-motion`), `--g-easing` |
| Breakpoints | `--g-breakpoint-<name>` (reference only: media queries cannot use variables) |

Contrast is computed at compile time with Bootstrap's `contrast-ratio()`. Accent text is the
accent darkened (or lightened) until it has 4.5:1 on a reference background: not white or the
dark surface alone, but a light grey (`$genesis-token-light-reference`, #e4e6e9) and a dark grey
(`$genesis-token-dark-reference`, #2e3238), because theme pages and sections are often #e8e8e8 or
#272a2f. When the first direction cannot reach 4.5:1 (a mid-tone page such as Cadence's #6c9ec6),
the other one is tried. The page reference is the base (body) background first, the one behind
every section without a background of its own: with the main background first, Apex (white main,
black base) and Firecrest (transparent main) got accent text for the wrong surface. Sections with
their own background are not measured. For every theme, `testTheTokensCompileForEveryTheme` checks accent text,
page accent text, solid accent and dark accent text on those backgrounds.

## Roles

A role says what a style field does, whatever the particle calls it. Presets are written in
roles, so one preset fits every particle.

- Colour roles: `surface`, `surface-hover`, `text`, `heading`, `muted`, `border`,
  `border-hover`, `fill`, `fill-hover`, `fill-border`, `fill-border-hover`, `on-fill`,
  `on-fill-hover`, `accent-text`, `accent-text-hover`, `icon`, `icon-hover`, `icon-surface`,
  `icon-surface-hover`, `overlay`, `track`, `brand`, `other` (never set by a preset).
- Value roles: `radius`, `border-width`, `padding`, `shadow`, `color-mode` (the select that
  switches a particle to its custom colours, e.g. Button "Color Mode").

A *surface* is the particle's own background (a card, a pricing table). A *fill* is an accent
element on it (a button, a counter badge, an accordion's active header), and `on-fill` is the text
on that fill.

### Classification

`FieldClassifier::classify()` gives every field:

- `section`: `content`, `layout`, `behavior`, `appearance` (Style Source, Style Preset) or `style`;
- `category` (style fields): `colors`, `backgrounds`, `typography`, `icons`, `images`, `borders`,
  `spacing`, `effects`, `states`, `general`;
- `role`.

The first of these that gives an answer wins:

1. `section:`, `style_category:` or `style_role:` declared on the field in the particle blueprint;
2. `particle-styles/schema.yaml`: the engine's, with the theme's (`themes/<theme>/common/particle-styles/schema.yaml`) merged over it;
3. rules on the field name and type (e.g. `*bordercolor` → `border`, `titlecolor` → `heading`).

Separators take the section of the field that follows them. A test checks that every style field
of the 52 core particles with Particle Styles is classified and that every colour field has a
role.

## Presets

```yaml
# engines/common/genesis-core/particle-styles/presets/card.yaml
title: Card
description: A raised surface with a border, rounded corners and a soft shadow.
order: 40                     # position in lists
appearance: any               # any | light | dark | accent: the surface the preset draws
requires: [surface]           # offered only to particles with one of these roles
roles:
  surface: 'var(--g-surface-raised)'
  text: 'var(--g-text)'
  border: 'var(--g-border-color)'
  border-width: 1
  radius: 8
  padding: 24
  shadow: 'var(--g-shadow-sm)'
particles:                    # optional: field values of one particle type (win over roles)
  button: {size: lg}
```

Framework presets: Minimal, Accent, Outlined, Card, Elevated, Light, Dark. Values are tokens, so
a preset follows the theme accent and the colour mode. Minimal and Outlined draw no surface: their
`text`, `heading` and `muted` are `currentColor` (the colour of what the particle sits on), and
their accent text is `--g-page-accent-text`.

**Layers**, merged by preset id (a later layer replaces keys of an earlier one):

1. framework: `genesis-engine://particle-styles/presets/*.yaml`;
2. theme: `genesis-theme://particle-styles/presets/*.yaml` (a theme's own presets, or a changed
   framework preset);
3. outline: config key `particle-presets` (`config/<outline>/particle-presets.yaml`, `presets:`
   map), which inherits from `default` like every outline config. `deleted: true` hides an
   inherited preset.

**Supported presets.** A particle is offered a preset only if it has a field for one of the
preset's `requires` roles and the preset sets at least one value it can take. Example: Button
gets Minimal and Outlined, but not Card (it has no surface).

**Fitting values to fields** (`PresetResolver::values()`): each role value goes to every field
with that role, but only if `StyleValue::validFor()` accepts it for that field (colour pickers
take colours, `var()` and `transparent`; numbers respect min/max; selects their options; text
fields safe CSS). A number given to a text field gets `px` for `padding`, `radius` and
`border-width`. The `color-mode` select is switched only when the preset set a colour.
`particles.<type>` values are applied last. Results are cached per preset and particle for the
request.

**Appearance.** For a preset whose appearance is `light`, `dark` or `accent`, `resolve()` sets
`styleappearance`. The wrapper then gets `g-style-appearance-<x>`, plus `data-bs-theme` for light
and dark, so Bootstrap components in the particle switch colour mode. `_presets.scss` draws the
whole wrapper on that surface in the preset's text colour, and keeps readable what the particle's
own fields do not colour: headings and bold text (themes colour them for the page; `:where()`, so
the particle's fields still win), theme section titles (`.g-title`: Cognita colours them #000,
Meridian fades them to 50 %; the preset's heading colour at full opacity), table cells (Genesis Core and themes paint stripes and headers
for the page; body cells need three classes to win, header cells stay weak so Advanced Table's
header fields win; `g-preset-keep` on a table opts out), inactive tabs, links (0,2,1, above
`.g-<particle> a` rules of themes) and `.btn-primary` / `.btn-outline-primary`. Card and Elevated
(appearance `any`) colour outline buttons with the accent text, since their raised surface can be
a light grey.
The value cannot be stored: `resolve()` always recomputes it from the preset.

**Wrapper class.** A particle with a preset gets `g-style-preset-<id>` on its wrapper, a hook for
theme CSS and the showcase.

### Managing presets

Styles page > **Particle Presets** (`styles/presets`) lists every preset with its source
(framework, theme, outline) and its role swatches. Colours are drawn; token values are shown by
name, because the admin does not load the site's tokens.

| Action | Effect on `particle-presets.yaml` of the outline |
| --- | --- |
| Create / edit | writes the preset (validated: known keys and roles, plain-text title, safe CSS values) |
| Duplicate | copies the merged definition under a new id |
| Rename | changes the **title**; the id stays, so particles that use it keep working |
| Delete | removes an own preset; for an inherited one, writes `deleted: true` |
| Reset | removes the outline's entry: the inherited definition applies again |
| Import | YAML `presets:` map; existing ids are skipped unless "overwrite" is ticked |
| Export | YAML of the chosen presets (download or copy) |

The manager fires `admin.particle_presets.save`. It reads preset files directly rather than the
compiled config, so a change made in the same second as the last one is not hidden by the
compiled-config cache, which works in whole seconds.

## Resolution order

`ParticleStyles::resolve($particle, $values, $attributes)` returns `values` (what the template
renders), `sources` (where each style value came from) and `preset`. `$values` are the Particle
Defaults joined with the instance attributes; `$attributes` are the instance's own.

1. **Framework**: the particle blueprint defaults (in the template's `|default()` and the
   Particle Defaults).
2. **Theme**: the theme's Particle Styles defaults (`themes/<theme>/common/blueprints/styles/particle-<name>.yaml`, `extends@: parent@`) and theme presets.
3. **Outline Particle Styles** (`styles.particle-<name>`), unless the Style Source is
   **Override**. A value saved on the instance, or customised in the Particle Defaults, wins
   unless the instance explicitly chose **Inherit**. This is the [Particle Styles](particle-styles.md)
   precedence, unchanged.
4. **Preset**: the one chosen on the instance or in the Particle Defaults (`stylepreset`), else
   the one the Styles page chose for the particle type (`styles.particle-<name>.stylepreset`),
   which applies only to particles that inherit the Particle Styles (not Style Source
   Override). Its fitted values replace the above. An instance value still wins unless the
   instance explicitly chose Inherit. The Styles page's preset is also tuned by the page
   itself: a Particle Style changed from the theme's default, or a Particle Default changed for
   the type, wins over it. A preset chosen on the particle is not tuned that way.
5. **Instance**: the instance's own values.

`sources[field]` is one of `particle-styles`, `particle-defaults`, `preset:<id>`, `instance`, or
`instance-disabled` (an instance value that Inherit set aside).

An unknown or deleted preset changes nothing, and `stylepreset` then reads `''`. A particle with
neither Particle Styles nor a preset returns immediately. Without a preset the result is the
same as before the design system: `testWithoutAPresetEveryParticleResolvesAsBefore` compares
52 particles × 7 cases with a copy of the old `apply()`.

### Value states

`StyleValue::state()` tells apart:

| State | Example | Meaning |
| --- | --- | --- |
| unset | key missing, `null` | not set: the next level applies |
| empty | `''`, whitespace | set to nothing: the template's own default applies (as before) |
| zero | `0`, `'0'`, `0.0` | a real value (no border, no radius), kept |
| transparent | `transparent`, `rgba(...,0)` | a real colour, kept |
| explicit | anything else | kept |

Only *unset* falls through to the next level. `isColor()` accepts hex, colour functions,
keywords and `var(--x[, fallback])`. `isSafeCss()` follows the `css_value` Twig filter.

### Rendering and caching

`particle.html.twig` calls `particle_styles()` once per particle. The production particle HTML
cache (`ThemeTrait::getContent()`) keys on the **resolved** values, so a change to Particle
Styles or presets is visible without clearing the cache. Before this change, a cached particle
could keep stale Particle Styles. No stylesheet is generated per instance: preset values reach
the particle's existing inline custom properties and classes.

## Styles page

The Styles tab (`pages/configurations/styles/styles.html.twig`) has a sidebar and shows one
panel at a time:

- **Theme**: the theme's colour schemes (the existing swatches).
- **Global Styles** (blocks of type `core`), **Sections** (`section`), **Particle Styles**
  (`particle`), then **Configuration** (`configuration`: breakpoints, menu). The sidebar filter
  narrows the list.
- **Manage Particle Presets** opens the preset library ("Managing presets" below).

Every panel stays inside the one form, so **Save Styles** posts every section as before (same
field names; on an outline, only the overridden fields). `styles/index.js` remembers the open
panel for the session.

A **Particle Styles panel** (`particle-panel.html.twig`) has:

- **Style preset**: radio cards (`forms/fields/input/style-presets.html.twig`) for the presets the
  particle supports, stored as `styles.particle-<name>.stylepreset`. Default means no preset. The
  field is added to the block's form by `Admin\Styles::getBlueprintForm()` and validated like
  the particle's own Style Preset field.
- **Appearance**: up to four key settings picked by role (`Admin\Styles::keyFields()`): the
  accent colour (a fill, accent-text or icon field), the surface colour, the corner radius, an
  icon or text size and the padding. Colours get swatches of the outline's accent and base
  colours (`Admin\Styles::palette()`), numbers get a slider. Both set the normal field.
- **Advanced**: every other setting of the block, collapsed.
- **Live preview**: an iframe showing the particle rendered by `Admin\ParticlePreview`. The
  sample content comes from `particle-styles/samples.yaml`, the engine's with the theme's own
  file over it; `php bin/showcase samples` generates it from the showcase's populated scenario
  without style values. The preview uses the outline's compiled CSS (Genesis Core, the
  responsive layer with the tokens, the theme files) and the panel's values **before they are
  saved**. Every change posts the panel to `styles/preview/<particle>`, which validates and
  renders without saving. Light and Dark switch the preview's colour mode. Changes to the global
  styles show in the preview after saving, because the CSS is compiled from the saved outline.
  The colour mode is posted as `colormode`, not `mode`: phpBB reads its ACP module `mode` from
  POST too, and answered "Module not accessible". The frame is sandboxed with `allow-scripts
  allow-same-origin`: with an opaque (`null`) origin the browser refuses the theme's web fonts
  and Font Awesome (CORS). The content is the admin's own settings; the sandbox still blocks
  navigating the admin, popups and forms.

## Particle dialogs

The layout manager modal, the Particle Defaults page, the menu and position particle editors
render fields through `forms/particle-fields.html.twig`:

- **Content**, **Layout**, **Behavior**, **Appearance** (Style Source, Style Preset);
- **Advanced Style Overrides**: collapsed unless a style field is overridden. The heading counts
  overridden fields, and the fields are sub-grouped by category.

Sections are `<details>` elements around the unchanged field markup: field names, override
checkboxes ("inherited" vs "overridden" on the Particle Defaults page, with reset by unticking)
and admin scripts behave as before. A form with fewer than two sections renders as before.

The **Style Preset** select (`stylepreset`) is added after Style Source to every particle that
supports a preset. Its first option, "Default (Particle Styles)" or "Default (Particle
Settings)", means no preset. A stored id that is no longer offered stays valid, so saving the
dialog does not fail.

## Theme and third-party customisation

- Change a token: redefine it in the theme's CSS (`:root { --g-color-accent: ... }`) or change
  the outline's accent colour.
- Add or change a preset: `themes/<theme>/common/particle-styles/presets/<id>.yaml` (same id as a
  framework preset to change it).
- Correct a classification: `themes/<theme>/common/particle-styles/schema.yaml`, or declare
  `section:`, `style_category:`, `style_role:` on the field in the particle's blueprint.
- Style a preset: `.g-style-preset-<id>`, or `.g-style-appearance-<light|dark|accent>` for every
  preset with that surface.
- A new particle gets presets automatically if its colour fields follow the usual names
  (`background`, `titlecolor`, `bordercolor`, ...) or declare `style_role`.

### CSS conventions

- Particles take preset values through their existing custom properties (`--gbtn-bg`,
  `--gpricing-border`, ...). New particle CSS should read `var(--g-*)` tokens as fallbacks rather
  than literal colours.
- No `!important`. Tokens sit on `:root`/`[data-bs-theme]`. Preset surface rules sit on the
  wrapper classes.

## Migration

`genesis.particle_styles` v1 runs with the other [particle migrations](particle-migrations.md) on
layouts and imports. It is idempotent, and the layout `migrations` marker records it.

- It normalises `stylepreset` to a valid id and drops non-string values.
- It copies `colorsource` (the older name of the Style Source field) to `stylesource` when the
  particle's blueprint has `stylesource` and not `colorsource`.
- Everything else is returned unchanged: no value is removed or rewritten, and particles look
  as before.

Before upgrading a site, run the **dry-run report**:

```sh
php bin/particle-styles-report.php <site>/templates/<theme>/custom/config --theme=<theme> [--json]
```

For each outline it lists the Particle Styles, user presets, Particle Defaults with style values,
and for each particle its Style Source, preset (flagging missing ones), overrides by state,
values not valid for their field, and what the migration would change. Over every theme's
bundled layouts it reports 0 invalid values and 0 migration changes.

**Recovery.** Nothing is deleted. To drop an outline's presets, delete entries (or the file)
`config/<outline>/particle-presets.yaml`. To take a particle back to its earlier look, set its
Style Preset to Default.

## Testing

- `tests/integration/Particles/ParticleStylePresetsTest.php`: discovery and validation of the
  framework presets, classification of all style fields, value fitting, precedence and sources,
  theme and outline layers, supported presets, rendered wrapper (preset class, appearance,
  `data-bs-theme`), value states, legacy equivalence, migration, tokens and contrast for every
  theme.
- `tests/integration/Admin/ParticleStylesPageTest.php`: the Styles page (one panel per sidebar
  entry, the form posts every section, preset cards with unique ids, swatches, sliders, Advanced,
  preview), saving and validating the preset of a particle type, the preview route (saved and
  posted values, nothing saved, validation, 404), samples for every particle with Particle Styles.
- `tests/integration/Admin/ParticleDesignAdminTest.php`: Style Preset field and validation,
  grouped forms (layout modal, Particle Defaults, a particle that is not grouped), the preset
  manager (CRUD, import, export, outline vs `default`).
- Showcase (`docs/testing/PARTICLE_SHOWCASE.md`): the catalogue lists each particle's supported
  presets and roles. The scenario generator adds a `presets` group: `preset-<id>` for each
  supported preset, `preset-<first>-override` (an instance colour over a preset) and
  `preset-<first>-inherit` (Style Source Inherit with a preset). The a11y, layout and functional
  specs run on them.
- `tests/e2e/specs/showcase/preset-states.spec.ts` (`@states`): in every preset scenario, up to 12
  links, buttons and tabs are hovered and focused from the keyboard. Hover and focus text must keep
  4.5:1 (3:1 large) on the composited background, keyboard focus must change something visible
  (WCAG 2.4.7), and no text may be fully transparent at rest.

**Showcase results** (31 particles with presets, 49 themes, 390 / 768 / 1440 px, Chromium; 9957
checks pass). What the runs found and how it was fixed:

| Finding | Fix |
| --- | --- |
| Accent text under 4.5:1 on light grey pages and Card surfaces (~4.2:1) | measured against #e4e6e9, not white (`$genesis-token-light-reference`) |
| Minimal / Outlined accent text on dark-looking themes without dark mode (Quark) and on mid-tone pages (Cadence) | `--g-page-accent-text`, measured against the page; the search tries both directions |
| Page accent text measured against the wrong surface (Apex white main / black base, Firecrest transparent main) | page reference: base, body, then main, opaque only |
| Theme table stripes and headers (#eaeaea, #f2f2f2) on Light / Dark / Accent surfaces | preset table rules (three classes for body cells) |
| Theme headings, bold text, section titles (Cognita `h2.g-title` #000, Meridian opacity .5) | heading colour of the preset surface |
| Pulse tab and outline button colours over the preset | Dynamic Tabs selectors raised; outline buttons set `color` directly |
| Articles Scroller ticker heading and link overflow, target size on mobile | ticker heading on the solid accent; link and heading ellipsis |
| Hover / focus (`@states`): no focus ring on buttons (Bootstrap's focus shadow colour is set by the variants Genesis does not compile) | `--bs-btn-focus-shadow-rgb` defaults to the primary colour in `.btn` |
| Hover / focus: Minimal's hover tint (12 % accent) under accent text, ~3.9:1 (Valora) | `--g-page-accent-text` measured on the page under that tint |
| Hover / focus: Accent preset buttons, solid accent text on the hover grey | `on-fill` / `--g-preset-on-button` use the darker solid accent |
| Hover / focus: themes' link hover colours (often #888888 on white) on plain links in Minimal, Outlined, Card, Elevated | plain text links (and the ticker and Person links) take the surrounding text colour, underlined, on hover and focus (an accent colour is light on dark-looking themes' pages and failed on table cells and hover surfaces) |
| Hover / focus: Articles Scroller ticker arrows under a theme's accent button hover | the arrows stay on the ticker background; focus is an outline |
| Hover / focus: Feature outline button in Minimal kept its rest colour over the hover tint | the button's hover colour on hover and focus |
| Hover / focus: Feature title and text hover colours had no role, so presets kept the defaults' #0b3d91 (unreadable on Apex, Elara, Firecrest, Quark with Minimal) | `titlehovercolor` / `texthovercolor` are `heading` / `text` in `schema.yaml` |
| Hover / focus: hover surfaces under the theme's text colour (Outlined kept Feature's #eef1f6; Card's #e9ecef under light grey theme text) | Outlined `surface-hover: transparent`; Card keeps its raised surface on hover (the accent border shows the hover) |

## Troubleshooting

| Symptom | Check |
| --- | --- |
| A preset is not offered for a particle | `PresetResolver::supports()`: the particle needs a field with a `requires` role. Check the field roles with `FieldClassifier` or the catalogue (`stylePresets.roles`). |
| A preset changes nothing | the instance or Particle Defaults set those fields (instance wins), the Style Source is Override and the values are on the instance, or the value is not valid for the field type (`StyleValue::validFor`). |
| Wrong role for a field | add it to the theme's `particle-styles/schema.yaml` |
| Token is empty | the outline's responsive CSS was not recompiled, or the theme has no accent setting (Bootstrap fallbacks) |
| Links unreadable in a preset | the theme styles them at more than 0,2,1 specificity; add a `.g-style-appearance-<x>` rule |

## Coverage gaps and blockers

- **Preview scripts**: the preview loads the particle's own assets, but not the page-level
  frameworks a theme adds. A carousel that needs a framework script shows its static markup.

- **No preview in the particle dialog** (layout manager): the Styles page has the live preview;
  the preset manager shows role swatches.
- **Shared YAML field schemas were not introduced.** The 52 Particle Styles sections are
  generated from the particle blueprints. A second definition of the same fields would drift, so
  roles serve as the shared vocabulary instead.
- **Rename changes the title only.** Ids are references stored in layouts, so they don't change.
- An outline layer cannot remove a single role from an inherited preset, only replace values or
  delete the whole preset.
- Admin E2E visual baselines (Styles page, colour picker, grouped particle dialog, Particle
  Defaults) are recorded for Joomla and Grav 2 on Windows and Linux, in all three browsers. The
  other platforms run the same admin specs without screenshots.
- Hover and focus are measured by the showcase's `@states` spec (`preset-states.spec.ts`, below), not by
  axe, which sees the page at rest. A state that fails with the theme's own colours (the same text
  colour without a preset, or a colour pair the theme's accepted palette already has at rest) is
  reported as a warning, not as a preset failure.
