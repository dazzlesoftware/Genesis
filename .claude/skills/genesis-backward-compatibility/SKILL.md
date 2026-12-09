---
name: genesis-backward-compatibility
description: "Protects existing Genesis sites when code changes: stored identifiers (configuration keys, extension and theme names, outline ids, g- classes, layout format), particle settings migrations (ParticleMigrator, migration chains, layout.yaml markers), legacy content shapes, deprecated services and Twig APIs that must keep working, PHP 8.3 minimum and CMS version support. Use when renaming or restructuring stored data, removing or deprecating an API, changing defaults that alter existing sites, or reviewing a change for upgrade breakage."
---
<!-- Generated from .ai/skills/genesis-backward-compatibility/SKILL.md by .ai/scripts/skills.mjs. Edit the canonical file, then run `npm run skills:sync`. -->

# Genesis backward compatibility

Genesis is installed on live sites. Their outlines, layouts, particle settings and custom overrides sit on
disk, so a release must load them unchanged or migrate them.

## When to use

- Renaming, moving or restructuring any stored setting, a particle field, or a layout or configuration file.
- Removing or changing a public PHP API, Twig function, stream, event or CSS class.
- Changing a default value that existing sites inherit.

## What existing sites depend on

- Configuration keys and file layout in outline folders (`genesis-configuration`).
- Particle field names and value shapes, including `stylesource` / `stylepreset`.
- Layout format 3 files (`layout.yaml`), with their `migrations` markers.
- Extension and package identifiers: Joomla element names and `tpl_<theme>`, WordPress `wp_<theme>` and
  option names, the Grav plugin name, the phpBB `dazzlesoftware/genesis` extension.
- `g-*` CSS classes and `--g-*` properties that sites' `custom.scss` files target.
- Template override paths in `custom/`, and the theme `includes/genesis.php` hooks.
- APIs kept for compatibility: the `configurations` service (deprecated), `genesis.content.migrate()`, the
  `joomla.finder()` and `wordpress.query_posts()` Twig APIs, and the `GENESISADMIN_PATH` constant.

## Migrations

- Particle settings: `src/classes/Genesis/Component/Particle/Migration/`.
  - `ParticleMigrator` (the `particle_migrations` service) runs on `Layout::save()` and on outline import.
  - Chains are versioned, and record a marker in `layout.yaml` (`migrations: {genesis.legacy_content: 1}`).
  - Built-in chains: `genesis.legacy_content` and `genesis.particle_styles`. The `genesis.*` ids are reserved.
  - Third parties register a `CallbackParticleMigration` through the `particles.migrations` event.
- Migration steps must be idempotent, and must return the input unchanged when they do not apply.
- Read-time compatibility: content particles read legacy shapes through `genesis.content.migrate()`, so sites
  that have not re-saved still render.
- Dry run on real data: `php bin/particle-styles-report.php <custom/config> --theme=<theme>`.
- Design rules: `docs/architecture/particle-migrations.md`.

## Rules

- Prefer additive changes. Add a field or key and keep reading the old one, rather than renaming it.
- If a rename is necessary, include a migration and a test that loads old data. Cover both the read-time path
  (an unsaved site) and the save-time path (a migrated layout).
- Deprecate before removing: keep the old API working, mark it in a docblock and the CHANGELOG, and remove it
  only in a release the maintainer designates.
- Changing a default changes every site that never overrode it. Treat that as a user-visible change, with a
  CHANGELOG entry.
- Minimum versions (PHP 8.3, Joomla 5, WordPress 6.8, Grav 1.7.48, phpBB 3.3) are raised only by an explicit
  maintainer decision.

## Review checklist

- [ ] Does any stored key, name, file path or value shape change? If so, is there a migration and a test with
      old data?
- [ ] Do the theme layouts and presets still load? (`php bin/test --suite=themes`)
- [ ] Do the import of old outline archives and Joomla imports still work? (e2e `admin-import-export`,
      `admin-joomla-import`)
- [ ] Is the change recorded in the CHANGELOG, with upgrade notes if users must act?

## Related skills

- `genesis-configuration`
- `genesis-particles`
- `genesis-layout-manager`
- `genesis-code-review`
- `genesis-documentation`
