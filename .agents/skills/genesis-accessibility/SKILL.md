---
name: genesis-accessibility
description: "Checks and improves accessibility in Genesis: axe-core WCAG A/AA scans in the admin and showcase Playwright suites, the per-platform a11y baseline, colour-contrast tests of theme menus and particle palettes, keyboard and focus behaviour, ARIA in Twig templates and admin JavaScript. Use when a change touches markup, colours, focus or keyboard handling, when an axe or contrast test fails, or when auditing a particle, theme or admin view for WCAG conformance."
---
<!-- Generated from .ai/skills/genesis-accessibility/SKILL.md by .ai/scripts/skills.mjs. Edit the canonical file, then run `npm run skills:sync`. -->

# Genesis accessibility

## When to use

- New or changed markup in particles, layouts, themes or the admin.
- Colour changes (tokens, theme palettes, particle style presets, admin colour modes).
- Keyboard, focus, menus, modals, off-canvas panels, carousels.
- A failing `@a11y`, `admin-a11y` or contrast test.

## Where accessibility is tested

| Check | Location | Run |
|:--|:--|:--|
| Admin axe scan (WCAG 2.0/2.1 A+AA) | `tests/e2e/specs/admin-a11y.spec.ts` | `bin/e2e -- --grep a11y` |
| Tolerated admin violations | `tests/e2e/support/a11y-baseline.ts` (per platform, area, rule, selector) | |
| Particle axe scan (WCAG 2.0-2.2 AA) | showcase, tag `@a11y` | `npm run showcase -- --grep @a11y` |
| Theme menu contrast | `ThemeMenuContrastTest` (in `tests/integration/Layouts/`) | `php bin/test --suite=themes` |
| Contrast fixtures | `tests/fixtures/color-contrast.json` | |
| phpBB Argon buttons | `tests/php83/PhpbbArgonButtonContrastTest.php` | `php bin/test --suite=php83` |

## Rules

- Fix the violation. Do not extend `a11y-baseline.ts` or the showcase known findings unless the violation
  comes from the CMS itself (not Genesis markup) and you record why.
- Use semantic HTML and Bootstrap 5 components with their ARIA patterns (collapse, dropdown, offcanvas, modal)
  instead of custom widgets.
- Every interactive control is reachable and operable by keyboard. Focus stays visible, and focus moves into
  and back out of dialogs and off-canvas panels.
- Images need meaningful `alt` text (empty for decorative images). Expose `alt` fields in particle blueprints
  where content images are configured.
- Colour: meet 4.5:1 for text. Particle style roles (`accent-text`, `on-accent`) exist for this purpose (see
  `genesis-particle-styles`). Check light and dark `data-bs-theme` modes.
- Motion: respect `prefers-reduced-motion` in carousels (Swiper autoplay) and animations.
- Admin strings for screen readers go through the translator, like visible strings.

## Definition of done

Axe scans for the affected admin views or particles report no new violations, contrast tests pass, and
keyboard behaviour has been checked (by a test where practical).

## Related skills

- `genesis-playwright`
- `genesis-particle-testing`
- `genesis-styles`
- `genesis-admin`
