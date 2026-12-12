---
name: genesis-twig
description: "Writes and debugs Genesis Twig templates and extensions: the environment set up by AbstractTheme (autoescape html, cache, debug), loader namespaces (@genesis-core, @particles, @genesis-admin) and override order, the genesis global, TwigExtension filters and functions (css_value, css_url, js_value, particle_styles, markdown), custom tags (assets, scripts, styles, pageblock, try, switch, markdown) and platform Twig globals. Use when editing .html.twig files, adding a filter, function or tag, or fixing template lookup and escaping issues."
---
<!-- Generated from .ai/skills/genesis-twig/SKILL.md by .ai/scripts/skills.mjs. Edit the canonical file, then run `npm run skills:sync`. -->

# Genesis Twig

## When to use

- Editing any `.html.twig` file in engines, themes, platforms or the admin.
- Adding a Twig filter, function or tag, or changing the environment.
- A template that is not found, is overridden unexpectedly, or escapes output wrongly.

## Environment

- `Component/Theme/AbstractTheme::renderer()` creates the environment with these settings:
  - `autoescape: html`;
  - a file cache in `<cache>/<theme>/twig` (none when `compile_twig` is off);
  - `debug` follows Genesis debug mode;
  - `auto_reload` is on outside production mode.
- Extensions: `Component/Twig/TwigExtension` (shared), `DebugExtension` in debug mode, then the platform's
  `extendTwig()`.

## Namespaces and lookup order

| Namespace | Resolves to |
|:--|:--|
| `@genesis-core` | `genesis-engine://templates`, which searches the theme's `engine/` folder before the engine |
| `@particles` | `genesis-particles://`, the theme's `particles/` before the engine's |
| main namespace | Joomla: `genesis-theme://twig`, then `genesis-engine://twig`. WordPress: `genesis-theme://views`, then `genesis-engine://views`. phpBB: its own paths |
| `@genesis-admin` | `genesis-admin://templates` (admin) |

Particle templates are resolved by `templates/content/particle.html.twig` in this order:
`particles/<type>.html.twig`, then `@particles/<type>.html.twig`, then `content/missing.html.twig`.

## Globals, filters, functions and tags

- **Globals:**
  - `genesis` is the container: `genesis.config`, `genesis.document`, `genesis.platform`, `genesis.content`,
    `genesis.theme`, `genesis.load()`.
  - Platform globals exist only in platform templates: `joomla` on Joomla, `wordpress` on WordPress, and the
    Grav page context.
- **Escaping filters:** `css_value`, `css_url`, `js_value`, plus Twig's `e('html_attr')` and `attribute_array`.
- **Other filters:** `trans`, `markdown` (outputs HTML), `text_align` (a stored left/right alignment as
  Bootstrap 5's `start`/`end`: `text-{{ particle.alignment|text_align|e }}`), `truncate_text`, `truncate_html`, `nicetime`,
  `imagesize`, `json_decode`, `base64`, and the casts `string`, `int`, `bool`, `float`, `array`.
- **Functions:** `particle_styles()`, `colorContrast()`, `url()`, `parse_assets()`, `nested()`,
  `is_selected()`, `preg_match()`, `get_cookie()`.
- **Tags:**
  - `{% assets %}`, `{% styles %}` and `{% scripts %}` collect assets into the document.
  - `{% pageblock %}`, `{% try %}...{% catch %}`, `{% switch %}`, `{% markdown %}`, `{% throw %}`.
- Implementation: `src/classes/Genesis/Component/Twig/` (`TwigExtension.php`, `TokenParser/`, `Node/`).

## Rules

- Autoescape is on: do not add `|raw` unless the value is intentionally HTML (the output of a rich-text editor
  field, for example), and never apply it to plain settings.
- Use the escaper for the context:
  - HTML attributes: `|e('html_attr')`;
  - inline CSS values: `|css_value`;
  - CSS `url()`: `|css_url`;
  - JavaScript values: `|js_value` or `|json_encode`.
- `markdown` produces raw HTML and keeps HTML and Twig in its input. Use it as it is only on trusted content;
  pass `{safe: true}` for anything else (`markdown(true, {safe: true})`).
- Shared templates (engine, theme `common/`) must not use the `joomla` or `wordpress` globals. Use
  `genesis.platform` capabilities instead (`genesis-cms-integration`).
- Override, don't fork:
  - A theme overrides an engine template in `themes/<theme>/common/engine/templates/...`.
  - A theme overrides a particle with a file of the same name in `themes/<theme>/common/particles/`.
- A new filter, function or tag goes in `TwigExtension` (shared), or in a platform's `extendTwig()` when it
  needs the CMS. Add tests in `tests/integration/` (helpers are in `Support/twig/`).

## Debugging

Turn on Genesis debug mode, so rendering errors raise instead of being hidden; the integration tests do the
same. A stale template usually means a stale cache: clear `genesis-cache://theme`, or turn on development mode.

## Related skills

- `genesis-particles`
- `genesis-themes`
- `genesis-security`
- `genesis-assets`
- `genesis-cms-integration`
