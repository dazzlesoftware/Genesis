---
name: genesis-joomla
description: "Works on the Genesis Joomla 5/6 integration: the pkg_genesis package (system plugin, preset plugin, quickicon, particle module, library, genesis_core engine files, com_genesis component), the Joomla platform adapter classes, template styles as outlines, menu/style assignments, particle modules, Joomla content providers, INI language files, update servers and Joomla template packages. Use when fixing or extending Joomla-specific behaviour, Joomla admin integration, Joomla installation or updates, or a bug that only occurs on Joomla."
---
<!-- Generated from .ai/skills/genesis-joomla/SKILL.md by .ai/scripts/skills.mjs. Edit the canonical file, then run `npm run skills:sync`. -->

# Genesis on Joomla

## When to use

- A bug or feature that exists only on Joomla.
- Changes to `platforms/joomla/`, `src/platforms/joomla/`, `engines/joomla/` or `themes/<theme>/joomla/`.
- Installation, update or package problems with `pkg_genesis` or the `tpl_<theme>` packages.

Keep Joomla code in these places only. Shared code must not call Joomla (see `genesis-cms-integration`).

## Package (`platforms/joomla/pkg_genesis.xml`)

| Extension | Role |
|:--|:--|
| `plg_system_genesis` | Boots Genesis (`services/provider.php`); subscribes to `onAfterRoute`, `onAfterDispatch`, `onAfterRender`, `onRenderModule`, `onAjaxParticle`, `onGenesisGlobalConfig`, `onGenesisSaveConfig`, the content and extension save events and others; redirects template-style editing to Genesis |
| `plg_genesis_preset` | Plugin group `genesis`: `onGenesisThemeInit`, `onGenesisUpdateCss` |
| `plg_quickicon_genesis` | Admin quick icons |
| `mod_genesis_particle` | Renders a particle as a module |
| `lib_genesis` | The framework library (Composer `vendor/`, `src/`) |
| `genesis_core` | Engine files installed to `media/genesis/engines` |
| `com_genesis` | A namespaced component (`DazzleSoftware\Component\Genesis`, `admin/services/provider.php`): the admin UI entry (`admin/src/Dispatcher/Dispatcher.php`, ACL check) and the particle menu item (`site/src/Dispatcher/Dispatcher.php`, `site/src/Service/Router.php`) |

- `platforms/joomla/install.php` requires Joomla 5.0+ and PHP 8.3+.
- Update XML is in `platforms/joomla/updates/`.
- `plg_system_genesis_debugbar` is a development-only plugin and is not in the package.

## Adapter (`src/platforms/joomla/classes/Genesis/`)

- `Framework/`: `Platform`, `Theme`, `Document`, `Page`, `Menu`, `Site`, `Assignments`, `Translator`,
  `Outlines`, `Exporter`, `Importer`, `ThemeInstaller`. `Admin/Router.php` uses `index.php?option=com_genesis`
  with `&format=json` for AJAX, and `Session::checkToken('get')`.
- `Joomla/`: content finders, `StyleHelper`, `TemplateInstaller`, assignments (menu, style), content
  providers, import helpers.
- **Outlines are Joomla template styles.** Assignments are by menu item or style; the `use_assignments`
  plugin parameter turns them on.
- **Features:** `modules` and the outline import of menus, assignments and SQL.
- **Content:** `joomla.articles`, plus the Academy, Blog and Codex providers (`genesis-content-providers`).
  Always filter by authorised view levels and language.
- **Twig:** the `joomla` global, plus a date filter and formats from the Joomla language.

## Joomla-specific files elsewhere

- Engine: `engines/joomla/genesis-core/`, with the `module`, `position`, `contentarray` and `frameworks`
  particles, `twig/` page templates, and `layouts/`.
- Themes: `themes/<theme>/joomla/` holds `templateDetails.xml`, `index.php`, `html/` overrides, the SCSS entry
  and `genesis/theme.yaml`. Packages install as `tpl_<theme>`.
- Language: INI files such as `en-GB.com_genesis.ini`, `en-GB.plg_system_genesis.sys.ini` and
  `en-GB.pkg_genesis.sys.ini`. `bin/language-convert` converts INI to PO for WordPress.

## Rules

- Use the Joomla 5/6 APIs: namespaced classes, the DI container, and `Factory::getApplication()` instead of
  removed legacy calls. `tests/php83/JoomlaApiCompatibilityTest.php` checks API use.
- Keep stored identifiers (extension element names, `tpl_*` names, template style parameters), because
  installed sites depend on them.
- Genesis supports Joomla 5 and 6 only (`platforms/joomla/install.php`): no `Version::MAJOR_VERSION < 4`
  branches, and manifests have no legacy `version` attribute on `<extension>`.
- The site search is Smart Search (`com_finder`, field `q`, GET); `com_search` no longer exists.
- `com_genesis` is namespaced (`<namespace>` in `admin/genesis.xml`); its dispatchers replace the old
  `genesis.php` entry files, which an upgrade removes. The administrator dispatcher overrides `checkAccess()`:
  template and module managers are let in, not only the managers of `com_genesis`. The particle menu item
  type is still read from `site/views/custom/tmpl/default.xml`.

## Testing

- `php bin/test --suite=php83` (Joomla API and identity tests) and `php bin/test --suite=integration`.
- End to end: `E2E_PLATFORMS=joomla bin/e2e`. For the Academy, Blog and Codex content sources, set
  `GENESIS_JOOMLA_TAG` to a Joomla 6 image and `GENESIS_E2E_CONTENT_SOURCES=1`.
- Build: `php bin/build joomla-dev` writes `dist/joomla-pkg_genesis_<suffix>.zip` and the `tpl_` packages.

## References

- `docs/joomla/README.md`, `docs/architecture/content-providers.md`.

## Related skills

- `genesis-cms-integration`
- `genesis-content-providers`
- `genesis-themes`
- `genesis-admin`
- `genesis-build-release`
- `genesis-docker`
