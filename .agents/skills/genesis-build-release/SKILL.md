---
name: genesis-build-release
description: "Builds, packages, versions and prepares releases of Genesis: composer build-dev/build-prod, bin/build and the Phing targets per platform, package names in dist/ for Joomla, WordPress, Grav and phpBB, version sources (CHANGELOG first line, VERSION, GENESIS_VERSION), CHANGELOG entry format, the GitHub release workflow and local deploy scripts. Use when producing development or release packages, preparing a release, bumping versions, writing changelog entries, or debugging a package build. Never publishes without explicit approval."
---
<!-- Generated from .ai/skills/genesis-build-release/SKILL.md by .ai/scripts/skills.mjs. Edit the canonical file, then run `npm run skills:sync`. -->

# Genesis build, packaging, versioning and release

## When to use

- Building packages for testing or for a release.
- A package build failure, missing or extra files in a package, or a wrong version in a package.
- Writing CHANGELOG entries, or preparing a release.

## Building

```bash
php bin/composer-install          # every platform's Composer dependencies, without dev packages
composer build-dev                # = php bin/composer-install && php bin/build dev
php bin/build joomla-dev          # one platform: joomla|wordpress|grav|phpbb - dev|prod
composer build-prod               # release packages (version from CHANGELOG.md)
```

- `bin/build` runs Phing (`bin/builder/build.xml`, which imports `bin/builder/build-joomla.xml`,
  `build-wordpress.xml`, `build-grav.xml` and `build-phpbb.xml`).
  - The version comes from the first line of `CHANGELOG.md` (`# X.Y.Z`), unless `-Dxml.version=` is given.
  - Development builds append `-dev-<commit>` and the branch suffix (`_master`, or `_dev-<branch>`).
  - On Windows it builds under a short `<drive>\g5build` path, to avoid MAX_PATH problems.
- **Dev dependencies:** the build refuses to run if any `platforms/*/*/vendor` has them installed. Run
  `php bin/composer-install` (or the `bin/tools/*/composer-install-all` wrappers, which call it and then
  install the root development tools). It installs the platform packages without dev packages and links
  each package's `src/` to the shared `src/` (a junction on Windows).
- **Running a site from the repository:** `php bin/dev-links joomla|wordpress|grav <site root> [theme ...]`
  links a local site's Genesis package, engines, assets and themes to the repository (`--remove` puts the
  installed folders back); `php bin/dev-links repo` makes only the repository links. The adapters detect linked
  `engines`/`assets` folders (`Folder::isLink()`, which also sees Windows junctions) and then load the
  platform's and the common engine and assets. Install the packages once first; local sites bind to 127.0.0.1.
- **Wrappers:** `bin/tools/unix/package-build.sh` and `bin\tools\windows\package-build.bat` accept every
  target (`dev`, `prod`, and `joomla-`, `wordpress-`, `grav-`, `phpbb-` with `-dev` or `-prod`).

Package names and contents: [references/packages.md](references/packages.md).

## Versioning

Genesis versions start at 1.0.0. These sources must agree:

| Source | Used for |
|:--|:--|
| First line of `CHANGELOG.md` | Package version (builder) |
| `VERSION` | Test bootstrap (`GENESIS_VERSION` in tests) |
| `GENESIS_VERSION` in `src/RealLoader.php` | The `@version@` token: the build writes the package version; a git checkout reports `@version@` and counts as a development install (`Genesis::isDev()`) |
| `version` in `package.json`, `package-lock.json` and `platforms/phpbb/genesis/composer.json` | npm and the phpBB extension (after changing it, refresh the lock hash: `composer update --lock` in that folder) |

`tests/php83/VersionSourcesTest.php` fails when these disagree.

The minimum framework version themes need is separate, and changes only when themes need a newer framework:
`genesis.version` in `bin/builder/build.xml`, `requiredGenesisVersion` in the themes' Joomla `install.php`
and WordPress `functions.php`, and `$genesis` in the Grav theme classes (from `bin/generate-grav-themes.php`).
`Genesis::isCompatible()` rejects versions below 1.0.

Do not change version numbers unless a release is being prepared and the maintainer has chosen the version.
Then change every source together.

## CHANGELOG

- Update it for every user-visible change (`CONTRIBUTING.md`).
- Sections are headed `## <Topic> (unreleased)`. A released section is headed `## MM/DD/YYYY`.
- Inside a section, there are numbered platform blocks: `1. [Common](#common)`, `2. [Joomla](#joomla)`,
  `3. [WordPress](#wordpress)`, `4. [Grav](#grav)`, `5. [phpBB](#phpbb)`. Each block has a nested `1.` list of
  bullets.
- Each bullet starts with `Fixed`, `Added`, `Removed`, `Updated`, `Changed:` or `Security:`. Describe what
  users see, and why.
- Put the bullet in the existing unreleased section for the topic, or start a new one at the top.

## Release

1. **Prepare.**
   - Make sure every suite passes (`php bin/test`, `npm run test:js`, `npm run audit-js`,
     `php bin/check-legacy-branding.php`), and that the showcase and e2e runs are green.
   - Align the versions, and move the unreleased sections under a dated heading.
2. **Build locally and inspect.**
   - Run `composer build-prod`, and list the zip contents.
   - Check that no package contains another platform's code or dev dependencies
     (`tests/php83/PackageContentsTest.php` checks `dist/`).
3. **Stop and ask.**
   - Publishing a GitHub Release triggers `.github/workflows/release.yaml`, which builds with
     `composer build-prod` and uploads `dist/*.zip` to the release.
   - Creating tags, publishing releases, pushing or uploading packages are outward actions. Do them only with
     the maintainer's explicit approval.

## Local deployment for testing

`bin/tools/{unix,windows}/<platform>-deploy-builds.*` install packages from `dist/` into local development
sites. Docker test sites install from `dist/` automatically (see `genesis-docker`).

## Related skills

- `genesis-ci-cd`
- `genesis-dependency-management`
- `genesis-assets`
- `genesis-documentation`
- `genesis-testing`
