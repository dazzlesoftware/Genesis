---
name: genesis-phpbb
description: "Works on the Genesis phpBB 3.3 integration: the dazzlesoftware/genesis extension (ext.php, services.yml event listener, ACP module, migrations, language arrays), the phpBB platform adapter and Runtime, the tracked admin copy under platforms/phpbb/genesis/admin, the Argon and Pulse phpBB styles, forum template events and positions. Use when working on phpBB-only bugs or features, the phpBB ACP integration, keeping the phpBB admin mirror in sync, or phpBB packaging."
---
<!-- Generated from .ai/skills/genesis-phpbb/SKILL.md by .ai/scripts/skills.mjs. Edit the canonical file, then run `npm run skills:sync`. -->

# Genesis on phpBB

## When to use

- A bug or feature that exists only on phpBB.
- Changes to `platforms/phpbb/`, `src/platforms/phpbb/`, `engines/phpbb/`, or the phpBB styles in
  `themes/argon/phpbb` and `themes/pulse/phpbb`.
- Shared admin changes, because phpBB carries its own copy of the admin.

Shared code must not call phpBB APIs (see `genesis-cms-integration`).

## Extension (`platforms/phpbb/genesis/`, installed at `ext/dazzlesoftware/genesis`)

- `ext.php` lets the extension be enabled only on phpBB 3.3.0+ with PHP 8.3+. `composer.json` has
  `type: phpbb-extension`.
- `config/services.yml` registers the listener `dazzlesoftware.genesis.listener` (tag `event.listener`).
  `event/listener.php` subscribes to `core.user_setup`, `core.user_setup_after`, `core.page_header` and
  `core.page_footer_after`. Its `boot()` defines the `GENESIS_PHPBB_*` paths and calls `Loader::setup()`.
- `acp/genesis_info.php` and `acp/genesis_module.php` define the ACP module (auth
  `ext_dazzlesoftware/genesis && acl_a_board`). It is added by the migration
  `migrations/genesis_acp_module.php`.
- Language strings are PHP arrays in `language/en/`.
- `autoload.php` deals with phpBB's own older `symfony/yaml`.

## Adapter (`src/platforms/phpbb/classes/Genesis/`)

- The standard adapter set, plus `Request` and `Genesis\phpBB\{Runtime,MenuSource,RenderedPage,ThemeLocator,NullEventDispatcher}`.
- `Admin/Router.php` encodes routes as `adm/index.php?i=<module>&mode=main&genesis_path=...`, uses
  `&genesis_format=json` for AJAX, and checks its own nonce with `hash_equals`.
- Global settings are stored as JSON in the phpBB config key `genesis_settings`.
- **Features:** outline export and import only. There are no content providers. The only assignment type is
  `type`.

## The admin mirror

`platforms/phpbb/genesis/admin/common` and `admin/templates` are tracked copies of the shared admin
(`platforms/common`).
- `tests/php83/PhpbbAdminMirrorTest.php` requires `admin/common/js/main.js` to be byte-identical to
  `platforms/common/js/main.js`. After any admin JavaScript rebuild, copy the bundle and its map.
- `admin/templates` holds only phpBB overrides, loaded before the shared templates; a template missing there
  falls back to the shared one. `PhpbbAdminMirrorTest` allows only the listed overrides
  (`partials/page.html.twig`, `pages/menu/menu.html.twig`) to differ. When you change a shared admin
  template, copy it to `admin/common/templates` and to any `admin/templates` copy that is not an override.

## Styles

- Only `argon` and `pulse` have a `phpbb/` folder. They are packaged as `phpbb-style_argon` and
  `phpbb-style_pulse`.
- `engines/phpbb/genesis-core/templates/` holds the page wrapper templates.
- Contrast and markup are checked by `PhpbbArgonButtonContrastTest` and `PhpbbArgonStyleMarkupTest` in
  `tests/php83/`.
- There is no phpBB SCSS validator. Check phpBB styles in the e2e `phpbb-board` spec.

## Testing

- `tests/integration/phpBB/`, then `php bin/test`.
- End to end: `E2E_PLATFORMS=phpbb bin/e2e` (phpBB 3.3 container).
- Build: `php bin/build phpbb-dev` writes `dist/phpbb-ext_dazzlesoftware_genesis_<suffix>.zip` and the style
  zips. The `package-build` wrapper scripts do not accept the phpBB targets.

## References

- `docs/phpbb/README.md`.

## Related skills

- `genesis-cms-integration`
- `genesis-admin`
- `genesis-javascript`
- `genesis-themes`
- `genesis-build-release`
