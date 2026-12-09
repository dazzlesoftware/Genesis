---
name: genesis-admin-fields
description: "Implements and tests Genesis administrative form field types end to end: the Twig field templates in platforms/common/templates/forms/fields, blueprint options, default values, overridable and inherited values, admin JavaScript field behaviour, server-side Validation type_/filter_ methods, saving, loading, resetting, error display, accessibility and platform-specific field types. Use when adding a field type, fixing a field that renders, saves, resets or inherits incorrectly, or testing every field type."
---
<!-- Generated from .ai/skills/genesis-admin-fields/SKILL.md by .ai/scripts/skills.mjs. Edit the canonical file, then run `npm run skills:sync`. -->

# Genesis admin field types

## When to use

- Adding a new field type, or changing an existing one.
- A field that renders wrongly, loses its value on save, does not reset, ignores inheritance, or shows no
  error.
- Writing tests that cover a field type through its whole lifecycle.

Choosing fields for a particle: `genesis-particles` (blueprint side).

## How a field type is built

| Lifecycle step | Where |
|:--|:--|
| Render | Type `group.type` is rendered by `platforms/common/templates/forms/fields/<group>/<type>.html.twig`, dispatched by `platforms/common/templates/forms/fields.html.twig`. `unknown/unknown.html.twig` is the fallback. Shared wrappers: `forms/field.html.twig`, `forms/input.html.twig`, `forms/override.html.twig` |
| Default value | Blueprint `default`. Blueprint defaults are joined under the stored configuration (`ConfigServiceProvider::load()`) |
| Interaction | `platforms/common/application/fields/` (pickers, selectize, collections, colour, fonts, icons, file and image pickers) |
| Validation and filtering | `src/classes/Genesis/Component/Config/Validation.php`: `type_<A>_<B>()` validates and `filter_<A>_<B>()` normalises. Unknown types fall back to generic handling. Called by `Admin\Validator::validate()` on save |
| Save and load | The admin controllers (outline layout, styles, settings, page, particle dialogs) write YAML in the outline configuration, then reload it through the config cascade |
| Reset and inheritance | `overridable` fields render an override checkbox (`forms/override.html.twig`). `genesis.inherit` and outline inheritance decide whether the value comes from the parent outline or Particle Defaults |
| Errors | `ValidationException` messages are returned in the JSON response and displayed next to the form |
| Platform-only types | Field templates under the platform's admin templates: Joomla `joomla.categories`; WordPress `wordpress.categories`, `wordpress.posts` and `genesis.widget` |

The full list of shared types is in
[../genesis-particles/references/blueprint-fields.md](../genesis-particles/references/blueprint-fields.md).

## Adding a field type

1. Check that no existing type, or an option on one, already does the job. New types are costly: every
   theme, the showcase catalogue and every platform must support them.
2. Create the template by copying the closest existing type, so it keeps the same wrappers, `name` handling,
   override checkbox, labels and `aria-*` attributes.
3. Add `type_`/`filter_` methods to `Validation`, so saved values are validated and normalised on the server.
4. If the field needs behaviour, add a module in `platforms/common/application/fields/`. Rebuild, then update
   the JS inventory (`genesis-javascript`).
5. Check the phpBB admin copy (`platforms/phpbb/genesis/admin/`). Add any strings to the translations.
6. Register the type in the showcase catalogue's known types, because `ShowcaseCatalogueTest` fails on unknown
   field types.

## Testing a field type

- **PHP:** `tests/integration/Fields/` (rendering and validation) and `tests/integration/Admin/` (save and
  load through the controllers). Run with `php bin/test --suite=integration --filter=Fields`.
- **JavaScript:** `tests/js/admin/fields/`, with `npm run test:js`.
- **Browser:** `tests/e2e/specs/admin-mutations.spec.ts` (saves, tagged `@mutating`) and `admin-a11y`.
- **Cover the whole lifecycle:**
  - Render it with its default.
  - Change, save and reload it, and check the value persisted.
  - Reset it to the default.
  - Check the inherited and overridden states.
  - Submit invalid input and check that the error is shown and nothing is saved.
  - Use it with the keyboard only.
  - Run it on every platform where the field exists.

## Common mistakes

- Validating only in JavaScript.
- Saving a value in a different shape than the one the template reads back. That breaks the reload and every
  existing outline.
- Forgetting the override and inherit states, or the field inside `collection.list` and `container.tabs`.
- Hard-coded English labels.

## Related skills

- `genesis-admin`
- `genesis-particles`
- `genesis-configuration`
- `genesis-javascript`
- `genesis-accessibility`
- `genesis-playwright`
