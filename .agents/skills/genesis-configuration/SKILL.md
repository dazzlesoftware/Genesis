---
name: genesis-configuration
description: "Works with Genesis configuration: the YAML config cascade (blueprint defaults, default outline, outline), outlines and their files (layout.yaml, styles.yaml, page/, particles/, assignments.yaml), blueprints and BlueprintForm, compiled YAML/config/blueprint caches, config locations on each platform, outline inheritance, import/export archives and the global settings. Use when reading or writing settings, adding configuration keys, debugging values that do not persist or inherit, or changing outline import/export."
---
<!-- Generated from .ai/skills/genesis-configuration/SKILL.md by .ai/scripts/skills.mjs. Edit the canonical file, then run `npm run skills:sync`. -->

# Genesis configuration and outlines

## When to use

- Adding a configuration key or a settings blueprint.
- Values that are not saved, not loaded, not inherited, or are cached when they should not be.
- Outline operations: create, duplicate, rename, delete, assign, import, export.

## The cascade (`Framework/Services/ConfigServiceProvider::load()`)

1. Blueprint defaults (`withDefaults`).
2. `genesis-config://default` (the theme's default outline).
3. `genesis-config://<outline>`.

Each YAML file is joined at its relative path, so `page/head.yaml` becomes `page.head` and
`particles/logo.yaml` becomes `particles.logo`. Read values with
`$genesis['config']->get('particles.logo.enabled')`, or in Twig with
`genesis.config.get(...)` / `getJoined(...)`.

## Where configuration lives

- `genesis-config://` resolves to the theme's `config/` folders along the theme chain. Writes go to the first
  (override) location, normally the site's `custom/config/<outline>`. On Grav they go to
  `user://data/genesis/themes/<theme>`.
- The files in an outline:

  | File | Holds |
  |:--|:--|
  | `index.yaml` | Layout index |
  | `layout.yaml` | The layout (format 3) and its migration markers |
  | `styles.yaml` | Styles, including `particle-<name>` sections |
  | `assignments.yaml` | Where the outline applies |
  | `page/*.yaml` | Page settings; `page/head.yaml` holds the atoms |
  | `particles/<particle>.yaml` | Particle Defaults |
  | `particle-presets.yaml` | Outline style presets |
- The system outlines are `default`, `_body_only`, `_error` and `_offline`.
- Theme defaults ship in `themes/<theme>/common/config/default/`.
- Global settings (debug, production mode, `compile_yaml`, `compile_twig`, asset timestamps) come from the
  platform's `loadGlobal()`:
  - Joomla: a plugin event;
  - WordPress: the `genesis_plugin` option;
  - Grav: `plugins.genesis`;
  - phpBB: the JSON in `genesis_settings`.

## Blueprints

- `genesis-blueprints://` searches the theme `blueprints/`, then the engine `blueprints/`, and maps
  particles to `genesis-particles://`.
- `Component/Config/BlueprintForm` supports `import@`, `extends@: parent@`, and `dynamicData()` (a function
  named in a blueprint). Blueprints are therefore trusted code; never build them from user input.
- Validation on save: `Admin\Validator::validate()` with `Component/Config/Validation`.

## Caches

Compiled caches are stored under `genesis-cache://theme/compiled/{yaml,config,blueprints}`:
- each file records a checksum of its sources and the Genesis version;
- each file is locked while it is written;
- all of them are disabled when `compile_yaml` is false.

If a change does not show up, check those caches before changing code. The admin "Clear cache" action deletes
`genesis-cache://theme` and `genesis-cache://admin`.

## Outlines

- `Component/Outline/OutlineCollection`: create, duplicate, rename, delete, and inheritance queries.
- Import and export: `Component/Outline/OutlineArchive`.
  - Limits are 64 MB and 5000 entries; every path goes through `PathGuard`.
  - Imported SQL is limited to a validated INSERT/UPDATE subset (`SqlImportValidator`).
  - Imported menus and assignments are handled per platform feature (`outline_import_*`).
  - See `docs/architecture/outline-import-export.md`.

## Rules

- Never rename or move a stored key without a migration. Existing sites hold their configuration on disk (see
  `genesis-backward-compatibility`).
- Keep defaults in blueprints or in the theme's `config/default`, not hard-coded in templates.
- Write only through the config and controller APIs, never with ad-hoc file writes into theme folders.

## Testing

Run `php bin/test --suite=integration --filter=Config` (and `Outline`). `IntegrationTestCase::siteFile()`
writes outline files into a temporary site. Use the e2e `admin-import-export` and `admin-mutations` specs for
end-to-end persistence.

## Related skills

- `genesis-admin`
- `genesis-admin-fields`
- `genesis-php`
- `genesis-performance`
- `genesis-backward-compatibility`
- `genesis-security`
