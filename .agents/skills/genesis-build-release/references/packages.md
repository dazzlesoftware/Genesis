# Genesis packages

The builder writes every package to `dist/`, which git ignores. In the names below, `<sfx>` is:
- `_master` for development builds of `master`;
- `_dev-<branch>` for development builds of any other branch;
- `_v<version>` for production builds.

| Platform | Framework package | Theme packages |
|:--|:--|:--|
| Joomla | `joomla-pkg_genesis<sfx>.zip` (system, preset and quickicon plugins, particle module, library, `genesis_core` engine files, `com_genesis`) | `joomla-tpl_<theme><sfx>.zip` |
| WordPress | `wordpress-pkg_genesis<sfx>.zip` (the `genesis` plugin) | `wordpress-tpl_<theme><sfx>.zip` (installs as `wp_<theme>`) |
| Grav | `grav-pkg_genesis<sfx>.zip` (the `genesis` plugin) | `grav-tpl_<theme><sfx>.zip` |
| phpBB | `phpbb-ext_dazzlesoftware_genesis<sfx>.zip` | `phpbb-style_argon<sfx>.zip`, `phpbb-style_pulse<sfx>.zip` |

- Development builds also write `dist/map.json` (Phing `create-map` target).
- Checksums are produced by `bin/builder/generate-checksums.php`.

## How a platform package is assembled

See `bin/builder/build-<platform>.xml`.

1. Copy the shared `src/` into the package, then copy `src/platforms/<platform>` over it. This flattens the
   adapter into the package. Other platforms' adapters are not included (`PlatformIsolationTest` checks the
   build files).
2. Copy `engines/common/genesis-core`, then `engines/<platform>/genesis-core` over it. Platform engine files
   win.
3. Copy the shared admin (`platforms/common`) and the platform's own files.
4. For themes:
   - copy `themes/<theme>/common`, except `custom/`;
   - then copy the platform folder;
   - WordPress child themes are not packaged.

## Phing targets (`bin/builder/build.xml`)

- `dev` runs preflight, info, mkdir, the four platforms, `create-map`, cleanup and postflight.
- `prod` is the same without `create-map`.
- Per platform: `joomla-dev`, `joomla-prod`, `wordpress-dev`, `wordpress-prod`, `grav-dev`, `grav-prod`,
  `phpbb-dev`, `phpbb-prod`.
- Helpers:
  - `archive`, `checksum`, `reset-git`;
  - `prod-versions`, which runs only with `-Dupdate_versions=true` and downloads release zips to compute
    checksums;
  - `assets-prod`, which runs `gulp --prod`; no package target calls it.
- The shared `archive` target strips source map comments from the packaged CSS and JavaScript: the `.map` files
  are not committed or packaged.
- `bin/builder/build.ini` sets the package prefix (`pkg_`), `cfg.versionprefix=v` and related options.
