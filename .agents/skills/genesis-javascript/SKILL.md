---
name: genesis-javascript
description: "Develops Genesis first-party JavaScript: the ES module admin application (platforms/common/application, layout manager, fields, menus, modals), the frontend core (assets/common/application: menu, offcanvas, totop, Swiper), per-particle scripts in assets/common/js, esbuild bundling, the phpBB admin bundle mirror and the JAVASCRIPT-INVENTORY.json audit. Use when writing or fixing admin or frontend JavaScript, adding a particle script, rebuilding bundles, or when audit-js or a Vitest test fails."
---
<!-- Generated from .ai/skills/genesis-javascript/SKILL.md by .ai/scripts/skills.mjs. Edit the canonical file, then run `npm run skills:sync`. -->

# Genesis JavaScript

## When to use

- Changes in `platforms/common/application/` (admin), `assets/common/application/` (frontend core),
  `assets/common/js/*.js` (particle scripts), theme `js/` folders, or `platforms/grav/genesis/admin/js/`.
- A failing `npm run audit-js`, Vitest test, or one of the JavaScript source-rule tests in `tests/php83`.

## Architecture

| Code | Source | Bundle (committed) | Loaded by |
|:--|:--|:--|:--|
| Admin app | `platforms/common/application/main.js` | `platforms/common/js/main.js` | `platforms/common/templates/partials/base.html.twig` (`genesis-admin://assets/js/main.js`) |
| Frontend core | `assets/common/application/main.js` | `assets/common/js/main.js` | `engines/common/genesis-core/templates/page.html.twig` |
| Swiper | `assets/common/application/swiper.js` | `assets/common/js/swiper.js` | `swipercarousel` particle |
| Particle scripts | `assets/common/js/<name>.js` | not bundled | the particle template |

- The sources are native ES modules (no jQuery, MooTools, browserify or CommonJS). The frontend core exposes
  `window.Genesis = {ready, query, queryAll, delegate}` and bundles Bootstrap 5's ESM build.
- esbuild (through the root `gulpfile.js`) produces IIFE bundles for modern evergreen browsers. Internet
  Explorer is not supported.
- Admin modules include `lm/`, `ui/`, `utils/`, `fields/`, `menu/`, `particles/`, `assignments/`,
  `configurations/`, `positions/`, `pagesettings/`, `styles/` and `changelog/`. Reuse `utils/` and `ui/`
  (modals, notifications, DOM helpers) before adding new helpers.
- Particle scripts are standalone strict-mode files, loaded with `genesis.document.addScript(...)` from the
  particle's `javascript_footer` block. Each one initialises every instance on the page, scoped by its
  element, and keeps working when a second instance is present.
- The phpBB admin bundle mirror, `platforms/phpbb/genesis/admin/common/js/main.js`, must be byte-identical
  to `platforms/common/js/main.js` (`PhpbbAdminMirrorTest`).

## Workflow

1. Edit the source module. Never edit a bundle.
2. Rebuild:
   - `npx gulp js`, or `bin/tools/unix/assets-build.sh js` (Windows: `bin\tools\windows\assets-build.bat js`).
   - After an admin change, copy `platforms/common/js/main.js` (and its map) to
     `platforms/phpbb/genesis/admin/common/js/`.
3. Update the inventory with `npm run update-js-inventory`, then verify it with `npm run audit-js`. CI runs the
   check, so any added, removed or changed JS file (or a JS reference in Twig, YAML or PHP) needs an updated
   `JAVASCRIPT-INVENTORY.json`.
4. Test: write or adjust Vitest tests in `tests/js/` (see `genesis-testing`), then run `npm run test:js`. Run
   the PHP source rules with `php bin/test --suite=php83`. They cover ES modules only, no `var`, no silently
   swallowed `catch`, the frontend core modules, theme JS consolidation and asset references.
5. Check the behaviour in a browser: the showcase `@functional` checks for particle scripts, and the e2e admin
   specs for the admin.

## Rules

- `const`/`let`, modules, `addEventListener` and delegated events. No inline handlers, no `var`, no new jQuery,
  no empty or silent `catch`.
- Do not add an npm dependency for something the platform or Bootstrap already provides (see
  `genesis-dependency-management`).
- Admin requests go to the platform AJAX URL with the platform's CSRF token, using the existing request
  helpers. Never build tokens by hand.
- User-visible admin strings come from the translations, not hard-coded English.
- Respect `prefers-reduced-motion` and keyboard access in interactive scripts.

## Definition of done

The bundles are rebuilt and committed, the phpBB mirror is updated, and `npm run audit-js` and
`npm run test:js` pass, as do the php83 JavaScript rules. There are no console errors in the e2e or showcase
runs.

## References

- `tests/js/README.md`, `bin/audit-javascript.mjs` (inventory classification), `gulpfile.js`.

## Related skills

- `genesis-assets`
- `genesis-admin`
- `genesis-testing`
- `genesis-particles`
- `genesis-performance`
