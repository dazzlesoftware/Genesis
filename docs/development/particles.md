# Particle development

A particle is a configurable content block that the Layout Manager places on a page. Each one is a
pair of files with the same name:

- `<name>.yaml`, its blueprint: `name`, `description`, `type: particle`, `category`, `icon`,
  `configuration` (for example caching) and the settings `form`;
- `<name>.html.twig`, its markup. It usually extends `@genesis-core/partials/particle.html.twig`
  and fills its `particle` block; the settings are in `particle`.

Genesis Core's particles (available to every theme) are in `engines/common/genesis-core/particles/`.
A theme adds its own in `themes/<theme>/common/particles/`, and a theme particle with the name of a
core particle replaces it for that theme.

## Styles and scripts

- **Engine particle SCSS** goes in `engines/common/genesis-core/scss/genesis-core/particles/_<name>.scss`,
  imported by `engines/common/genesis-core/scss/genesis-core.scss`. That stylesheet is compiled into the
  committed `engines/common/genesis-core/css-compiled/genesis-core.css`: rebuild it with `npx gulp css`
  (repository root) and commit both. Use the `--g-*` design tokens and Bootstrap 5 utilities, not new grid
  rules.
- **Theme particle SCSS** goes in `themes/<theme>/common/scss/<theme>/particles/_<name>.scss`, imported by
  `themes/<theme>/common/scss/<theme>.scss`. Themes are compiled when the site renders, so there is nothing to
  rebuild; check them with `php bin/validate-joomla-scss.php` (and the other platforms' validators).
- **Engine particle scripts** are plain scripts in `assets/common/js/<name>.js` (not bundled), loaded by the
  particle template, for example
  `{% do genesis.document.addScript(url('genesis-assets://js/<name>.js'), 11, 'footer') %}`. Run
  `node bin/audit-javascript.mjs` afterwards to update `JAVASCRIPT-INVENTORY.json`.
- **Theme particle scripts** go in `themes/<theme>/common/js/` and are loaded the same way with
  `genesis-theme://js/<name>.js`.

## Guides

- [Writing a content particle](../architecture/content-providers.md#writing-a-content-particle):
  particles that list CMS content (Joomla articles, WordPress posts, Genesis Academy, Blog and
  Codex) through the content providers, and keeping platform code out of shared particles.
- [Particle design system](../architecture/particle-design-system.md): design tokens, style roles
  and presets shared by every particle.
- [Particle Styles](../architecture/particle-styles.md): the outline-wide defaults on the Styles page.
- [Particle settings migrations](../architecture/particle-migrations.md): changing the settings of
  a particle without breaking the outlines that saved the old ones.

## Testing

- `tests/integration/Particles` renders particles with their settings
  (`php bin/test --current --suite=integration --filter=Particles`).
- The particle showcase renders every particle with every option value on every theme and checks
  layout, accessibility and appearance in a browser: [PARTICLE_SHOWCASE.md](../testing/PARTICLE_SHOWCASE.md).
