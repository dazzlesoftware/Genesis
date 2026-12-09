---
name: genesis-architecture
description: "Maps the Genesis repository and its architectural boundaries: shared PHP framework (src/classes), platform adapters (src/platforms, platforms/), the genesis-core rendering engine (engines/), themes, admin application, assets, tests and packaging, plus how they connect at runtime (Loader, container, streams, platform override). Use when a task spans several areas, when deciding where new code belongs, or when reviewing whether a change respects layer boundaries."
---
<!-- Generated from .ai/skills/genesis-architecture/SKILL.md by .ai/scripts/skills.mjs. Edit the canonical file, then run `npm run skills:sync`. -->

# Genesis architecture

Genesis is a theming framework and visual site builder for Joomla 5/6, WordPress, Grav 1.7/2 and phpBB. It
began as a fork of Gantry 5 (the "upstream" project) and has been largely rewritten. The current code is the
source of truth: never assume that Gantry 5 architecture, naming or documentation still applies. Only the AI
agent files may name the upstream; product code, docs and themes must not (see `genesis-branding`).

## Repository map

| Path | Layer | Notes |
|:--|:--|:--|
| `src/classes/Genesis/` | Shared PHP framework | `Admin/`, `Component/` (subsystems), `Framework/` (`Base/` abstracts, services) |
| `src/platforms/<platform>/classes/Genesis/` | Platform adapters | Same `Genesis\` namespace; these classes override the shared ones |
| `src/Loader.php`, `src/RealLoader.php` | Bootstrap | Detects the CMS, defines `GENESIS_*` constants, sets up autoloading |
| `platforms/<platform>/` | CMS packaging | Joomla extensions, WordPress plugin, Grav plugin, phpBB extension |
| `platforms/common/` | Shared admin UI | Templates, ES module app, admin SCSS, translations |
| `engines/common/genesis-core/` | Rendering engine | Page and layout templates, core particles, blueprints, SCSS, particle styles |
| `engines/<platform>/genesis-core/` | Platform engine additions | Platform-only particles and templates, copied over the common engine |
| `themes/<theme>/` | Themes | `common/` plus one folder per platform |
| `assets/common/` | Frontend assets | Frontend JS core, particle scripts, Swiper, CSS |
| `tests/` | Tests | PHPUnit (php83/84/85, integration), Vitest (`js/`), Playwright (`e2e/`), showcase |
| `bin/` | Tooling | Build, test runner, showcase, generators, validators |
| `docs/` | Documentation | Architecture, testing, platform guides |
| `tools/` | Layout migration | Layout file converters and validator |
| `docker/testing/` | Test sites | CMS containers for end-to-end tests |

## Runtime in one paragraph

A CMS entry point (plugin, extension or theme) calls `Genesis\Loader::setup()`. `RealLoader` detects the CMS
and defines `GENESIS_PLATFORM`, `GENESIS_ROOT` and `GENESIS_LIBRARY`. It then loads the platform package's
Composer autoloader, and prepends `src/platforms/<platform>/classes/Genesis`, so platform classes such as
`Genesis\Framework\Platform` take the place of the shared ones. `Genesis\Framework\Genesis::instance()` is a
Pimple-based container. It registers `config`, `blueprints`, `streams`/`locator`, `platform`, `document`,
`page`, `menu`, `content`, `events` and other services. The theme renders `page.html.twig` from the engine
through Twig, using stream URLs (`genesis-theme://`, `genesis-engine://`, `genesis-particles://`, ...). Those
streams resolve along the theme chain (`custom/`, theme, `common/`, parent theme), then the engine.

## Boundaries (enforced by tests in `tests/php83`)

1. Shared code (`src/classes`, `engines/common`, `themes/*/common`) never calls a CMS API. It goes through
   `$genesis['platform']`, `genesis.platform`, or services such as `genesis.content`, and checks capabilities
   with `platform.has()`, never platform names. See `genesis-cms-integration`.
2. Platform behaviour lives in adapter methods, platform engines and platform template folders.
3. Each distribution package contains only its own platform.
4. Stored identifiers (configuration keys, `g-` classes, extension and theme names) are kept unless a
   migration is included. See `genesis-backward-compatibility`.
5. New layout code uses the Bootstrap 5 grid. Legacy `g-grid` markup stays as it is, but is not extended.

## Where new code belongs

| You are adding | Put it in |
|:--|:--|
| Framework behaviour that is the same on every CMS | `src/classes/Genesis/Component/...` (or `Framework/`) |
| Something that differs per CMS | An adapter method in `Framework/Base/Platform.php` with a neutral default, implemented in `src/platforms/<platform>` |
| A particle every theme can use | `engines/common/genesis-core/particles/` |
| A particle that needs one CMS | `engines/<platform>/genesis-core/particles/` |
| A theme-specific design | `themes/<theme>/common/...` |
| An admin page or endpoint | `src/classes/Genesis/Admin/Controller/` plus `platforms/common/templates/` |
| Admin JavaScript | `platforms/common/application/` |
| Frontend JavaScript | `assets/common/application/` (core) or `assets/common/js/` (particle) |

## Before changing architecture

Read the relevant document in `docs/architecture/` and the code it describes. Prefer extending an existing
pattern to adding a new one. Record the gaps you find in `.ai/FINDINGS.md`; do not silently widen the task.

## Related skills

- `genesis-php`
- `genesis-cms-integration`
- `genesis-configuration`
- `genesis-twig`
- `genesis-particles`
- `genesis-themes`
- `genesis-code-review`
- `genesis-task-workflow`
