---
name: genesis-particles
description: "Creates and changes Genesis particles and atoms: the YAML blueprint (fields, show_when, tabs, caching, content source imports), the Twig template extending @genesis-core/partials/particle.html.twig, particle SCSS and JavaScript, theme overrides of engine particles, platform-only particles and settings migrations. Use when adding a particle or atom, adding or changing particle fields, layouts or content handling, or overriding a core particle in a theme."
---
<!-- Generated from .ai/skills/genesis-particles/SKILL.md by .ai/scripts/skills.mjs. Edit the canonical file, then run `npm run skills:sync`. -->

# Genesis particles

A particle is a configurable block placed by the Layout Manager. An atom is a particle with `type: atom`,
stored in an outline's `page/head.yaml` (`atoms:` list); atoms add non-visual page features such as analytics
or custom assets.

## When to use

- Adding or changing a particle or atom in `engines/` or in a theme.
- Adding fields, layouts, item collections or content sources to a particle.
- Renaming or restructuring stored particle settings, which needs a migration.

Related scopes: the Particle Styles defaults (`genesis-particle-styles`), the content provider APIs
(`genesis-content-providers`), and testing (`genesis-particle-testing`).

## Anatomy

| Piece | Engine particle | Theme particle |
|:--|:--|:--|
| Blueprint | `engines/common/genesis-core/particles/<name>.yaml` | `themes/<theme>/common/particles/<name>.yaml` |
| Template | `engines/common/genesis-core/particles/<name>.html.twig` | `themes/<theme>/common/particles/<name>.html.twig` |
| SCSS | `engines/common/genesis-core/scss/genesis-core/particles/_<name>.scss` | `themes/<theme>/common/scss/<theme>/particles/_<name>.scss` |
| JavaScript | `assets/common/js/<name>.js` | `themes/<theme>/common/js/` |
| Style section | `engines/common/genesis-core/blueprints/styles/particle-<name>.yaml` | generated theme defaults |

- **Discovery:** there is no registration. Stream `genesis-particles://` searches the theme first, then the
  engine, so a theme particle with a core particle's name replaces it for that theme.
- **Platform-only particles:** these live in `engines/<platform>/genesis-core/particles/`. Examples are the
  Joomla `module` and `position` particles and the WordPress `widget` particle.
- **Engine SCSS:** each engine partial must be imported by hand in
  `engines/common/genesis-core/scss/genesis-core.scss`. It is then compiled into the committed
  `engines/common/genesis-core/css-compiled/genesis-core.css` by the asset build (see `genesis-assets`).

## Workflow

1. **Find the closest existing particle and copy its patterns.** Do not invent new structures.
   - Simple example: `engines/common/genesis-core/particles/copyright.yaml`.
   - Complex example (a content source, style source, SCSS, JS and custom properties):
     `engines/common/genesis-core/particles/articlesscroller.yaml`.
2. **Write the blueprint.**
   - Top-level keys: `name`, `description`, `type`, `category`, `icon` (a Font Awesome name), and
     `configuration.caching.type` (`static`, `menu`, `config_matches`, `dynamic` or `none`).
   - Settings go under `form.fields`. Group them with `container.tabs` / `container.set`, and reveal
     dependent fields with `show_when`.
   - Mark fields `overridable` where outline-wide Particle Defaults make sense.
   - Use only the field types listed in [references/blueprint-fields.md](references/blueprint-fields.md).
3. **Write the template.**
   - Extend `@genesis-core/partials/particle.html.twig` and fill `{% block particle %}`.
   - Settings are in `particle.*` and the instance id is in `id`.
   - Load scripts in `{% block javascript_footer %}` with
     `genesis.document.addScript(url('genesis-assets://js/<name>.js'), 11, 'footer')`. Load Bootstrap with
     `{% do genesis.load('bootstrap.5') %}`.
4. **Content:** import `content/source` and read items through `genesis.content.items(...)` (see
   `genesis-content-providers`). Never call a CMS API from a shared particle.
5. **Styling:** use Bootstrap 5 utilities and `--g-*` tokens. Colour fields need conventional names or a
   `style_role` (see `genesis-particle-styles`).
6. **Escaping:** use `|e`, `|e('html_attr')`, `|css_value` and `|css_url`, and `|raw` only for intentional
   HTML. Never print a setting unescaped.
7. **Stored keys:** keep them. A rename or restructure needs a migration (`ParticleMigrator`, see
   `docs/architecture/particle-migrations.md`).
8. **Tests:** add an output test in `tests/integration/Particles/Output/`, then run the showcase for the
   particle (`genesis-particle-testing`).

## Common mistakes

- A shared particle calls `joomla.*` or `wordpress.*`, or branches on `GENESIS_PLATFORM`. Put that code in a
  platform engine or behind a platform capability instead.
- Literal colours, `!important`, the old `breakpoint()` mixin, or `.size-*` / `g-grid` layout classes in new
  code.
- An engine SCSS partial added without its `@import` or a rebuild of `genesis-core.css`.
- Admin JavaScript or particle JavaScript changed without updating the JS inventory (`npm run audit-js`).
- A cache type that is too aggressive for user-specific or dynamic output.

## Definition of done

The blueprint validates (the themes suite and `ShowcaseCatalogueTest` pass), and the output test passes. The
showcase shows no new findings for the particle. If the particle is styleable, its Particle Styles sections are
regenerated. If stored settings changed, a migration exists. The CHANGELOG is updated when users will see the
change.

## References

- `docs/development/particles.md` (entry point), `docs/architecture/particle-design-system.md`,
  `docs/architecture/particle-design-system-checklist.md`, `docs/architecture/particle-migrations.md`,
  `docs/architecture/content-providers.md` ("Writing a content particle").
- [references/blueprint-fields.md](references/blueprint-fields.md): field types and blueprint keys.

## Related skills

- `genesis-particle-styles`
- `genesis-particle-testing`
- `genesis-content-providers`
- `genesis-admin-fields`
- `genesis-twig`
- `genesis-styles`
- `genesis-backward-compatibility`
