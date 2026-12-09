# Mapping Gantry 5 names to Genesis

Use this table to find the Genesis counterpart of an upstream change. It is a starting point: confirm each
mapping in the current code (`git log --follow`, a search for the behaviour) before you rely on it. Many
upstream files have no counterpart, because Genesis replaced the subsystem.

| Gantry 5 | Genesis |
|:--|:--|
| PHP namespace `Gantry\` | `Genesis\` (`src/classes/Genesis/`; platform classes in `src/platforms/<platform>/classes/Genesis/`) |
| `RocketTheme\Toolbox` | `DazzleSoftware\Toolbox` (maintained fork). Grav itself still uses the original package |
| Constants `GANTRY5_PLATFORM`, `GANTRY5_ROOT`, `GANTRY5_LIBRARY`, ... | `GENESIS_PLATFORM`, `GENESIS_ROOT`, `GENESIS_LIBRARY`, ... |
| Streams `gantry-theme://`, `gantry-engine://`, `gantry-particles://`, ... | `genesis-theme://`, `genesis-engine://`, `genesis-particles://`, ... |
| Nucleus engine (`engines/*/nucleus`, Twig `@nucleus`) | `engines/*/genesis-core`, Twig `@genesis-core` (see `docs/architecture/genesis-core.md`, which describes the replacement) |
| Layouts with percentage sizes | Layout format 3 only, with Bootstrap 1-12 spans (`genesis-layout-manager`) |
| The upstream's own grid (`g-grid`, `g-block`, `size-*`) | The Bootstrap 5 grid (`row`, `col-*`); `g-*` classes are kept only as styling hooks |
| Admin JavaScript (jQuery and MooTools-era modules, browserify) | Native ES modules in `platforms/common/application/`, bundled with esbuild |
| Joomla `com_gantry5`, `plg_system_gantry5`, `lib_gantry5`, `mod_gantry5_particle` | `com_genesis`, `plg_system_genesis`, `lib_genesis`, `mod_genesis_particle` (`platforms/joomla/`) |
| WordPress and Grav plugin `gantry5` | The `genesis` plugin (`platforms/wordpress/genesis/`, `platforms/grav/genesis/`) |
| Content in particles via `joomla.finder()` / `wordpress.query_posts()` | Content providers and `genesis.content` (`genesis-content-providers`); the old APIs remain only for compatibility |
| No phpBB support | `platforms/phpbb/` (Genesis only) |

The `g-` CSS class prefix is the same in both projects. Genesis kept it because sites depend on it.
