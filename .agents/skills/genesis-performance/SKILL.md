---
name: genesis-performance
description: "Investigates and improves Genesis performance and caching: compiled YAML/config/blueprint caches, Twig cache, runtime SCSS compilation and production checksums, content query cache, particle caching types, development versus production mode, OPcache, asset size and loading, DOM and request budgets in the particle showcase. Use when pages or the admin are slow, a cache is stale or not used, memory limits are hit, or when optimising PHP rendering or frontend assets without changing behaviour."
---
<!-- Generated from .ai/skills/genesis-performance/SKILL.md by .ai/scripts/skills.mjs. Edit the canonical file, then run `npm run skills:sync`. -->

# Genesis performance and caching

## When to use

- Slow page rendering, slow admin saves, high memory use, or tests hitting memory limits.
- A cache that is stale, not invalidated, or never used.
- Frontend weight: script and style bytes, number of requests, DOM size, duplicate assets.

## Caches

| Cache | Location | Invalidated by |
|:--|:--|:--|
| Compiled YAML | `genesis-cache://theme/compiled/yaml` | modified time, size, checksum of the source |
| Compiled config / blueprints | `genesis-cache://theme/compiled/{config,blueprints}` | checksum of the file list and Genesis version |
| Twig | `<cache>/<theme>/twig`, `<cache>/admin/twig` | `auto_reload` outside production |
| Theme CSS | `genesis-theme://css-compiled` plus SCSS metadata | production: a 36-byte checksum header; development: timestamps, variables and imported files |
| Content queries | Platform `ContentCacheInterface` (Joomla/WordPress); `ContentManager::CACHE_LIFETIME` = 900 s | lifetime |
| Particle output | `configuration.caching.type` in each blueprint (`static`, `menu`, `config_matches`, `dynamic`, `none`) | per type |
| In-request | static `Layout`/`Atoms` instances | `Genesis::restart()` |

Global switches: `production`, `compile_yaml`, `compile_twig`, `asset_timestamps`. The admin
Development/Production toggle is `Json/Devprod`.

## Method

1. **Measure first.**
   - Reproduce on the integration platform or in a Docker site with production mode on.
   - Profile with Xdebug, or time the specific operation.
   - For the frontend, run the showcase performance spec (`npm run showcase -- --grep @performance`).
     `SHOWCASE_MEASURE=1` records measurements instead of enforcing the budgets in
     `tests/showcase/performance-budgets.json`.
2. Find the cause: a cache miss on every request (wrong checksum inputs, an unwritable cache folder),
   repeated config loads, N+1 content queries, SCSS recompiling in production, or a library loaded twice.
3. Fix the cause with the smallest change that keeps behaviour identical. Prefer making an existing cache
   effective to adding a new cache layer.
4. Prove the gain with the same measurement before and after, and prove nothing changed with the existing
   tests.

## PHP rendering

- Load configuration once through the container. Do not re-read YAML in loops.
- Choose a particle cache type that matches the output: `static` only when output depends solely on the
  particle's settings; `none` or `dynamic` for user- or request-specific output.
- Content queries go through providers and their cache. Ask for only the capabilities and fields the particle
  displays.
- The integration suite needs OPcache to stay within memory. `bin/test` sets the flags. A PHP 8.3 OPcache
  crash on GitHub runners is documented in `docs/testing/KNOWN_ISSUES.md`.

## Frontend

- Load scripts in the footer and only when the particle is on the page (from the particle template). Do not
  add them globally.
- Reuse the bundled Bootstrap and frontend core. Do not add another copy or another framework.
- Images: the size attributes come from `imagesize`. Do not add CSS that causes layout shift; the showcase
  checks for it.
- Production asset bundles are not minified by the package build (see `.ai/FINDINGS.md`). Do not change the
  committed bundles' format as a side effect of another task.

## Definition of done

There is a measured improvement, behaviour is unchanged, the performance budgets still pass, and no cache
serves stale data after a configuration save. Before/after numbers are reported.

## Related skills

- `genesis-configuration`
- `genesis-assets`
- `genesis-javascript`
- `genesis-particle-testing`
- `genesis-content-providers`
