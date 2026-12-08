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
  (`php tests/phpunit.phar -c phpunit.integration.xml.dist --filter Particles`).
- The particle showcase renders every particle with every option value on every theme and checks
  layout, accessibility and appearance in a browser: [PARTICLE_SHOWCASE.md](../testing/PARTICLE_SHOWCASE.md).
