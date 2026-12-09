---
name: genesis-layout-manager
description: "Works on Genesis layouts and the Layout Manager: layout format 3 files (Bootstrap 1-12 column spans, sections, containers, grids, blocks, offcanvas, atoms), layout presets, the layout Twig templates, LayoutReader/Layout save and migrations, the admin lm JavaScript (structure, operations, editor, history) and legacy grid code. Use when editing layout presets or layout rendering, changing Layout Manager behaviour, migrating or validating layout files, or assessing remaining legacy g-grid layout code."
---
<!-- Generated from .ai/skills/genesis-layout-manager/SKILL.md by .ai/scripts/skills.mjs. Edit the canonical file, then run `npm run skills:sync`. -->

# Genesis layouts and the Layout Manager

## When to use

- Changing how sections, containers, grids or blocks render (`templates/layout/*.html.twig`).
- Editing or generating a theme's layout presets (`themes/<theme>/common/layouts/*.yaml`).
- Changing the admin Layout Manager (`platforms/common/application/lm/`).
- Validating or migrating layout files, or auditing legacy grid code.

## Layout format 3 (the only supported format)

- `LayoutReader` throws "Only Bootstrap layout format 3 is supported." for anything else. The format class is
  `src/classes/Genesis/Component/Layout/Version/Format3.php` (extends `CompactFormat`).
- Keys: `version: 3`, `preset` (`name`, `image`, `timestamp`), `layout` (a compact tree such as
  `/footer/: [[ 'copyright-1736 4', ... ]]`, where the number is a Bootstrap span from 1 to 12),
  `structure` (types and attributes), `content`, `migrations` (particle migration markers).
- All theme layouts and the Joomla engine layouts are format 3.
- An outline's own layout is stored in `layout.yaml`, with an index in `index.yaml`.

## Rendering (`engines/common/genesis-core/templates/layout/`)

- `grid` renders `.row` with `gx-*` / `gy-*`, `justify-content-*` and `align-items-*`.
- `block` renders `.col` with `col-{bp}-N`, auto or fill widths, and `offset-*`, `order-*` and `align-self-*`.
  A span below 12 with no sm or md setting stacks below md.
- Section `boxed` 0, 1 or 2 adds a `.container` wrapper. A value of 2 also adds `g-flushed`.
- There are also templates for `section`, `container`, `div`, `offcanvas`, `atoms` and `wrapper`.

## Layout Manager (admin)

- Modules in `platforms/common/application/lm/`:
  - `structure.js`: `plan()`, `destinations()`.
  - `operations.js`: `LayoutOperations`, the only code that mutates the layout.
  - `editor.js`, `builder.js`, `history.js`.
- Items are placed and moved with dialogs and keyboard-accessible operations, not drag and drop.
- `Layout::save()` validates every item and runs the particle migrations (`ParticleMigrator`).
- Its design, from both the user's and the code's point of view, is in
  `docs/architecture/layout-manager.md`.

## Tools (`tools/`)

- `php tools/validate-layout-format3.php themes` parses every layout and checks each block's `columns.xs`
  (1 to 12). It uses a platform package's autoloader, so run `php bin/composer-install` first.
- `php tools/migrate-layouts-to-format3.php <folder>` converts format 2 layouts (percentage `size-*`) to
  format 3 text in place. Every layout in the repository is already format 3, and the runtime loads no other
  format (`LayoutReader::version()` throws).

## Legacy layout code: current status (do not remove as part of unrelated work)

- The layout templates emit only Bootstrap `row`, `col` and `container`.
- No SCSS selects the legacy `.g-grid` / `.g-block` classes, and no template emits them; the admin particle
  preview uses `container` / `row` / `col` too. Classes such as `g-gridcontent-*`, `g-blockcontent-*` or
  `g-block-divider` are particle and theme class names, not the legacy grid.
- The Bootstrap 2 grid of Joomla 3 (`.row-fluid`, `.span*`, `.offset*`) is gone from the Joomla breakpoint
  styles. `JoomlaLegacyBootstrapCssTest` fails on an unscoped `[class*="span"]` / `[class*="offset"]` or bare
  `.spanN` / `.offsetN` selector, which would style any class containing those letters. A few scoped
  `.row-fluid` selectors remain in Joomla typography SCSS; they match nothing on a Bootstrap 5 page.
- New code uses Bootstrap grid classes and must not add `g-grid` / `g-block` layout markup or `.size-*`
  classes. Cleaning up the existing usage is separate, approved work.

## Workflow

1. Change the template, the format code or the JavaScript, following the existing module boundaries:
   mutations go through `LayoutOperations`.
2. Run `php bin/test --suite=integration --filter=Layout`.
3. Run `npx vitest run tests/js/admin/lm`.
4. For rendering changes, run the themes suite and the showcase full-page checks (`theme-page-<preset>.html`).
5. For admin changes, run `tests/e2e/specs/admin-layout-manager.spec.ts`.
6. For layout files, run the format 3 validator.

## Related skills

- `genesis-themes`
- `genesis-styles`
- `genesis-admin`
- `genesis-javascript`
- `genesis-particles`
- `genesis-backward-compatibility`
