---
name: genesis-cms-integration
description: "Keeps Genesis platform-neutral and cross-platform: the CMS isolation rules (shared code never calls Joomla, WordPress, Grav or phpBB APIs), the Platform adapter and its capabilities (platform.has, features), where platform-specific code goes, how the loader overrides shared classes, per-package isolation, and how to make one feature work on all four CMSs. Use when a change touches more than one platform, adds a platform capability, or when deciding whether code belongs in shared or platform layers."
---
<!-- Generated from .ai/skills/genesis-cms-integration/SKILL.md by .ai/scripts/skills.mjs. Edit the canonical file, then run `npm run skills:sync`. -->

# Genesis CMS integration and cross-platform rules

## When to use

- Any feature that has to work on more than one CMS.
- Adding a capability that each CMS implements differently.
- A review question: "is this CMS-specific code in a shared file?"

CMS-specific details are in `genesis-joomla`, `genesis-wordpress`, `genesis-grav` and `genesis-phpbb`.

## Supported platforms

| Platform | Versions (declared in) | Package |
|:--|:--|:--|
| Joomla | 5.0+ and 6 (`platforms/joomla/install.php`, `platforms/joomla/updates/`) | `pkg_genesis` (plugins, module, library, component, engine files) |
| WordPress | 6.8+, tested to 7.x (`platforms/wordpress/genesis/genesis.php`, `readme.txt`) | `genesis` plugin; themes install as `wp_<theme>` |
| Grav | 1.7.48+ with Admin, and 2.x with Admin2 (`platforms/grav/genesis/blueprints.yaml`) | `genesis` plugin |
| phpBB | 3.3+ (`platforms/phpbb/genesis/ext.php`) | extension `dazzlesoftware/genesis`; styles Argon and Pulse |

PHP 8.3 or newer everywhere.

## Isolation rules

These come from `docs/architecture/content-providers.md` ("CMS platform isolation") and are enforced by
`tests/php83/PlatformIsolationTest.php`.

1. Shared code (`src/classes`, `engines/common`, `themes/*/common`) never calls a CMS API. It uses
   `$genesis['platform']` / `genesis.platform`, or services such as `genesis.content`.
2. Shared code checks capabilities, not platform names. Use `platform.has('<feature>')`. Each adapter
   declares its features in `Platform::$features`, for example `modules` and `widgets`, and
   `outline_import_menus`, `outline_import_widgets` and `outline_import_pages`.
3. To add CMS-specific behaviour:
   - give the method a neutral default in `src/classes/Genesis/Framework/Base/Platform.php`;
   - implement it in `src/platforms/<platform>/classes/Genesis/Framework/Platform.php`.

   Existing examples: `registerContentProviders()`, `getContentCache()`, `storeUploadedFile()`,
   `searchForm()`.
4. Platform-only particles go in `engines/<platform>/genesis-core/particles/`, and may declare
   `dependencies: {platform: ...}`. Platform-only templates go in the theme's platform folder.
5. Each package contains only its own platform: the `bin/builder/build-<platform>.xml` files copy only
   `src/platforms/<platform>`.
6. Something meant for one CMS does not appear in the others unless it is designed for them. For example,
   Joomla-only content components appear only in the Joomla adapter.

## How the platform layer is loaded

- `src/RealLoader.php` detects the CMS and defines `GENESIS_PLATFORM`.
- In development, it prepends `src/platforms/<platform>/classes/Genesis` to the `Genesis\` autoloader.
- Packages copy the platform classes over the shared ones at build time.
- Every platform implements the same adapter set in `src/platforms/<platform>/classes/Genesis/Framework/`:
  `Platform`, `Theme`, `Document`, `Page`, `Menu`, `Site`, `Assignments`, `Translator`, `Genesis`, plus
  `Admin/Router.php`.

## Making a feature cross-platform

1. Design the shared contract first: an adapter method, a capability or a service. Implement the shared part
   once.
2. Implement it, or give it a neutral no-op, on every platform. If a platform cannot support it, it must not
   declare the capability; shared code then hides the feature.
3. Check the admin on each platform. Routing, tokens and permissions differ (see `genesis-admin`).
4. Test:
   - the shared contract in `tests/integration`;
   - the platform API use in `tests/php83` (`JoomlaApiCompatibilityTest`, `WordPressApiCompatibilityTest`);
   - each platform end to end with `E2E_PLATFORMS=joomla,wordpress,grav,grav2,phpbb bin/e2e`.

## Known exceptions (documented; do not add more)

- The Grav-only `taxonomy_categories` Twig function.
- 31 theme `popupmodule` particles still call `joomla.factory('user')`.
- Shared classes must not call WordPress functions, even behind `function_exists()`:
  `PlatformIsolationTest::testSharedPhpDoesNotCallWordPressFunctions` fails on any `wp_*()` call in
  `src/classes`. Use PHP functions (`random_int`, `parse_url`) or the platform adapter.

## Related skills

- `genesis-joomla`
- `genesis-wordpress`
- `genesis-grav`
- `genesis-phpbb`
- `genesis-content-providers`
- `genesis-architecture`
