---
name: genesis-assets
description: "Builds and manages Genesis static assets: the gulp/esbuild/Dart Sass pipeline (css, js, minify, watch tasks), committed compiled CSS and JS outputs, the npm package folders, asset streams (genesis-assets://, genesis-engine://), runtime asset loading through genesis.document and genesis.load, fonts and icon libraries. Use when rebuilding CSS or JS, adding an asset or library, changing how a page loads scripts or styles, or debugging a missing or stale asset."
---
<!-- Generated from .ai/skills/genesis-assets/SKILL.md by .ai/scripts/skills.mjs. Edit the canonical file, then run `npm run skills:sync`. -->

# Genesis assets

## When to use

- Rebuilding compiled CSS or JS after a source change.
- Adding a script, stylesheet, font, icon set or third-party library.
- A missing asset (a 404 in e2e or the showcase), a stale bundle, or an asset loaded twice.

## Build pipeline (root `gulpfile.js`)

```bash
bin/tools/unix/assets-install.sh            # npm install in ., assets/common, platforms/common, engines/common/genesis-core
bin/tools/unix/assets-build.sh all          # css + js + minify   (also: css | js, add --prod for production output)
bin/tools/unix/assets-watch.sh all          # rebuild on change
npx gulp css                                # same tasks directly: css, js, minify, all, watch
```

On Windows, use the matching `bin\tools\windows\*.bat` scripts. Node 20.19+ is required.

- `npx gulp` with no task runs `all`. With `--install` (or `--update`, `--deps`), the default task installs
  the npm dependencies of every package folder instead.
- Development output is expanded, with source maps. `--prod` (`-p`) compresses CSS and minifies JS without
  maps.
- **CSS outputs (committed):**
  - `engines/common/genesis-core/css-compiled/genesis-core.css`;
  - `platforms/common/css-compiled/g-admin.css`;
  - the platform admin CSS (`joomla-g-admin.css`, `wordpress-g-admin.css`, `grav-g-admin.css`);
  - `engines/joomla/genesis-core/css-compiled/joomla.css` and `engines/wordpress/genesis-core/css-compiled/wordpress.css`;
  - `assets/common/css/swiper.css`.
- **JS outputs:** see `genesis-javascript`.
- Theme CSS is not built here. It is compiled at runtime by scssphp (see `genesis-styles`).
- Packages ship the committed outputs; the build does not regenerate them. Commit rebuilt outputs together
  with their source change.

## Runtime loading

- **Streams:** `genesis-assets://` (shared assets), `genesis-engine://` (engine, theme `engine/` first),
  `genesis-theme://` (the theme chain), `genesis-media://`.
- **In templates:**
  - `genesis.document.addScript(url('genesis-assets://js/x.js'), 11, 'footer')`, with priority and location;
  - `{% do genesis.load('bootstrap.5') %}` for registered frameworks;
  - the `{% assets %}`, `{% styles %}` and `{% scripts %}` tags inside particle blocks.
- The document de-duplicates by URL. Load a shared library through `genesis.load` instead of adding its
  file path again.
- Global settings `asset_timestamps` / `asset_timestamps_period` add cache-busting timestamps.

## Fonts and icons

- Theme fonts live in `themes/<theme>/common/fonts` and are declared in `theme.yaml` under
  `configuration.fonts`. Google Fonts data is in `platforms/common/js/google-fonts.json`.
- Icon libraries: Font Awesome 5, 6 and 7, Lucide and Tabler. The admin icon lists are generated PHP data
  files (`src/classes/Genesis/Admin/Controller/Json/Icons/*.php`), built by `node bin/generate-icon-libraries.mjs`
  and `node bin/generate-fontawesome-icons.mjs`. Regenerate them rather than editing them.
- Do not load assets from remote CDNs in particle or engine code. `tests/php83/CompromisedCdnTest.php` and
  the showcase's blocking of remote requests enforce this. Vendor the file and record it in the JS inventory.

## Definition of done

The outputs are rebuilt with the same toolchain versions, the e2e and showcase runs report no missing assets
(HTTP 404) and no duplicate loads, `npm run audit-js` passes, and `tests/php83/AssetReferencesTest.php`
passes.

## Related skills

- `genesis-javascript`
- `genesis-styles`
- `genesis-performance`
- `genesis-dependency-management`
- `genesis-build-release`
