# Particle blueprint keys and field types

Source of truth: the existing blueprints (`engines/common/genesis-core/particles/*.yaml`) and the field
templates in `platforms/common/templates/forms/fields/`. A field `type` of `a.b` renders
`forms/fields/a/b.html.twig`. Its server-side validation is the `type_A_B` / `filter_A_B` method in
`src/classes/Genesis/Component/Config/Validation.php`, with a fallback for unknown types.

## Top-level keys

| Key | Meaning |
|:--|:--|
| `name`, `description` | Shown in the Layout Manager particle picker |
| `type` | `particle`, `atom`, `position`, `spacer` or `system` |
| `category` | Picker group (`content`, `general`, `media`, `slider`, `social`, `dynamic-content`, theme-specific) |
| `icon` | Font Awesome icon name (`fa-...`) |
| `configuration.caching.type` | `static` (most), `menu`, `config_matches`, `dynamic` or `none` |
| `dependencies` | Platform restriction, e.g. `platform: joomla` (a string, list or map is accepted) |
| `form.fields` | The settings form |

## Common field keys

`type`, `label`, `description`, `default`, `placeholder`, `options`, `overridable`, `skip`,
`show_when` (`{field: content.source, value: manual}`), `validate`, `section` / `style_category` /
`style_role` (Particle Styles classification).

## Containers and imports

- `container.tabs` with `container.tab` children, and `container.set`.
- Content source: `_content: {import@: {type: content/source, context: genesis-blueprints://}}` imports
  `engines/common/genesis-core/blueprints/content/source.yaml`. Theme content particles use `content/query`.
- Style Source: `stylesource` (`select.select`, default `inherit`, options `inherit` / `override`).
  `colorsource` is its old name, which the `genesis.particle_styles` migration copies to `stylesource`.

## Field types in the shared admin

| Group | Types |
|:--|:--|
| input | `input.text`, `input.number`, `input.checkbox`, `input.colorpicker`, `input.color`, `input.imagepicker`, `input.image`, `input.videopicker`, `input.filepicker`, `input.file`, `input.icon`, `input.fonts`, `input.selectize`, `input.range`, `input.radio`, `input.radios`, `input.multicheckbox`, `input.url`, `input.email`, `input.tel`, `input.password`, `input.search`, `input.date`, `input.datetime`, `input.datetime-local`, `input.month`, `input.week`, `input.time`, `input.hidden`, `input.reset`, `input.submit`, `input.group.group`, `input.block-variations`, `input.section-variations`, `input.style-presets` |
| select | `select.select`, `select.selectize`, `select.date` |
| textarea | `textarea.textarea`, `textarea.editor` |
| collection | `collection.list`, `collection.keyvalue` |
| container | `container.tabs`, `container.set` |
| content | `content.source`, `content.items`, `content.ordering`, `content.terms` |
| genesis | `genesis.particle`, `genesis.particles`, `genesis.atoms`, `genesis.outlines`, `genesis.inherit`, `genesis.module` |
| menu | `menu.item`, `menu.list` |
| separator | `separator.note`, `separator.separator` |
| other | `checkboxes.checkboxes`, `enable.enable`, `key.key`, `toggle.toggle`, `button.button`, `button.dropdown.dropdown`, `button.dropdown.dropdown-separated`, `button.group.group` |

Platform-only field types: `joomla.categories` (Joomla); `wordpress.categories`, `wordpress.posts` and
`genesis.widget` (WordPress). Use these only in particles that live in that platform's engine.

The most used types in core particles are `select.select`, `input.number`, `input.text`, `input.colorpicker`,
`input.checkbox` and `collection.list`. Prefer them. A new field type is an admin change (see
`genesis-admin-fields`).
