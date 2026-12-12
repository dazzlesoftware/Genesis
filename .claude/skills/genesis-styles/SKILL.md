---
name: genesis-styles
description: "Writes and reviews Genesis SCSS and CSS: the vendored Bootstrap 5.3 integration, the three-layer stylesheet (static genesis-core.css, per-outline genesis-core-responsive, theme files), design tokens, configurable breakpoints and media-breakpoint mixins, the g- class prefix, runtime scssphp compilation, dark mode and RTL, and the SCSS validators. Use when changing engine, theme or admin styles, responsive behaviour, breakpoints or tokens, or when a theme stylesheet fails to compile."
---
<!-- Generated from .ai/skills/genesis-styles/SKILL.md by .ai/scripts/skills.mjs. Edit the canonical file, then run `npm run skills:sync`. -->

# Genesis styles, Bootstrap and the design system

## When to use

- Any SCSS change in `engines/`, `themes/` or `platforms/common/scss/`.
- Responsive or breakpoint behaviour, design tokens, dark mode, RTL.
- A theme SCSS compile failure at runtime or in the validators.

Particle colour defaults and presets: `genesis-particle-styles`. Building the static CSS: `genesis-assets`.

## Architecture

- **Bootstrap 5.3** is vendored unmodified in `engines/common/genesis-core/scss/vendor/bootstrap5`. Genesis
  customises it only in its own partials:
  - `engines/common/genesis-core/scss/genesis-core/_bootstrap.scss`;
  - `scss/configuration/genesis-core/_layout.scss`, which sets a zero gutter and `$prefix: bs-`.
- **Bootstrap 5 class names only.** Bootstrap 2-4 names (`text-left`/`text-right`, `pull-left`/`pull-right`,
  `sr-only`, `input-group-addon`, `chzn-*`, `input-prepend`, `btn-mini`) have no styles on a Bootstrap 5 page;
  use `text-start`/`text-end`, `float-start`/`float-end` and `visually-hidden` (`lm-visually-hidden` in the
  admin). `tests/php83/LegacyBootstrapClassesTest.php` fails on the common ones. Joomla 5/6 still print
  `control-group`, `controls`, `control-label`, `form-horizontal`, `well`, `thumbnail`, `nav-header` and
  `muted`, so theme rules for those stay. `visible-*`/`hidden-*` (phone, tablet, desktop) are Genesis's own
  visibility classes and are kept. phpBB templates keep prosilver's classes (`panel`, `pull-right`).
- **Three stylesheet layers.** `templates/page_head.html.twig` links them in this order, which must be kept:
  1. `genesis-engine://css-compiled/genesis-core.css`: static, prebuilt by the gulp/Dart Sass asset build and
     committed;
  2. `genesis-core-responsive.scss`: compiled at runtime per outline (breakpoints, containers, utilities,
     tokens, presets);
  3. the theme's `files`/`persistent` SCSS from `theme.yaml`.
- **Runtime compiler.** `src/classes/Genesis/Component/Stylesheet/ScssCompiler.php` (scssphp) compiles in
  development mode and when the Styles page is saved. Each Styles field becomes a `$<section>-<field>`
  variable.
- **Sass version.** The static build pins Sass `1.101.0` with silenced deprecations, so the source stays
  compatible with scssphp. Do not use Dart Sass-only features (`@use` modules, `math.div`) in SCSS that is
  compiled at runtime.

## Conventions

- **Tokens:** use the `--g-*` custom properties from `scss/genesis-core/_tokens.scss` (colour, surface, text,
  border, font, space, radius, shadow, duration). Their dark values are under `[data-bs-theme="dark"]`. The
  admin uses `--g-admin-*`.
- **Class prefix:** Genesis classes use the `g-` prefix (`#g-<section>`, `.g-particle`, `.g-<particle>`,
  `.g-style-preset-*`). Existing sites depend on these names, so keep them. Bootstrap keeps its `bs-` prefix.
- **Breakpoints:** `scss/configuration/genesis-core/_breakpoints.scss` maps the theme's
  `breakpoints-*` settings to Bootstrap's `$grid-breakpoints` (xs, sm, md, lg, xl). Use
  `media-breakpoint-up/down/only`, never the old `breakpoint()` mixin. Theme SCSS must not `@extend`
  responsive classes such as `.col-md-*`.
- **Bootstrap first:** use Bootstrap components, utilities and the grid before writing custom CSS. Do not add
  a second grid system or re-implement a Bootstrap utility.
- **No `!important`** and no literal colours where a token or theme variable exists.
- **RTL:** right-to-left pages (`Page::isRtl()`, from the language on every platform) get mirrored stylesheets.
  `Genesis\Component\Stylesheet\RtlCss` mirrors CSS the RTLCSS way (left/right properties and values,
  four-value shorthands, radii, shadows, transforms) and applies Bootstrap's `/* rtl:... */` directives
  (`rtl:ignore`, `rtl:remove`, `rtl:begin:ignore`, `rtl:raw:`, value replacement). Theme SCSS compiles into
  `<name>-rtl.css` on demand (`Theme::css($name, 'rtl')`, `CssCompiler::setDirection()`); the prebuilt engine
  stylesheets have committed `-rtl.css` copies written by `php bin/builder/generate-rtl-css.php` (`gulp css`
  runs it; `RtlCssTest` fails when they are stale). `HtmlBlock::getStyles()` picks them. Rules whose selectors
  name a direction (`[dir=rtl]`, `.dir-rtl`, `:dir(rtl)`) are kept as written, so do not write RTL overrides
  for what mirroring already does; use `/* rtl:ignore */` for things that must not mirror (icons that point a
  fixed way, positioning computed by JavaScript). Logical properties (`margin-inline-start`) need no mirroring.

## Theme SCSS entry points

- `themes/<theme>/common/scss/<theme>.scss` imports its `_dependencies.scss` (theme configuration, then
  Genesis Core configuration, functions and mixins), then the Genesis Core theme base, then the theme
  partials.
- The platform file is `themes/<theme>/<platform>/scss/<theme>-<platform>.scss`.
- Users' overrides go in `custom.scss` in the site's `custom/` folder, never in theme source.

## Validation

```bash
php bin/validate-joomla-scss.php --strict-warnings
php bin/validate-wordpress-scss.php --strict-warnings
php bin/validate-grav-scss.php --strict-warnings
php bin/validate-phpbb-scss.php --strict-warnings
bin/tools/unix/scss-validate-all.sh          # all four (Windows: bin\tools\windows\scss-validate-all.bat)
```

- The validators compile the engine entry points (`genesis-core.scss`, `genesis-core-responsive.scss`,
  `custom.scss` and the platform stylesheet where it is compiled on its own) and every theme's entry points
  with scssphp. They exit with code 1 on a failure, and with 2 on warnings when `--strict-warnings` is set.
- After changing engine SCSS, also rebuild the compiled CSS with the asset build and check the showcase.

## Definition of done

The validators pass on every platform. The static CSS is rebuilt and committed if engine or admin SCSS
changed. Pages were checked at the breakpoints, in light and dark modes, by the showcase `@layout` and
`@visual` checks.

## References

- `docs/architecture/genesis-core.md` (engine and SCSS architecture), `docs/architecture/particle-design-system.md`,
  `docs/architecture/admin-color-modes.md`.

## Related skills

- `genesis-assets`
- `genesis-particle-styles`
- `genesis-themes`
- `genesis-layout-manager`
- `genesis-accessibility`
