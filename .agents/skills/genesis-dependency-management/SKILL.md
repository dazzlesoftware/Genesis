---
name: genesis-dependency-management
description: "Manages Genesis third-party dependencies: the per-platform Composer packages (twig, symfony, pimple, scssphp, whoops, dazzlesoftware/toolbox, timber) installed by bin/composer-install, the root dev tools, the npm packages in the root, assets/common, platforms/common, engines/common/genesis-core and tests/e2e, lockfiles, vendored frontend libraries and the JS inventory. Use when adding, updating, auditing or removing a PHP or JavaScript dependency, fixing a lockfile, or responding to a dependency vulnerability."
---
<!-- Generated from .ai/skills/genesis-dependency-management/SKILL.md by .ai/scripts/skills.mjs. Edit the canonical file, then run `npm run skills:sync`. -->

# Genesis dependency management

## Where the dependencies are

| Set | Manifest | Installed by |
|:--|:--|:--|
| Runtime PHP, per platform | `platforms/joomla/lib_genesis/composer.json`, `platforms/wordpress/genesis/composer.json`, `platforms/grav/genesis/composer.json`, `platforms/phpbb/genesis/composer.json` | `php bin/composer-install` (no dev packages; `php bin/composer-update` to update) |
| Builder (Phing) | `bin/builder/composer.json` | `php bin/composer-install` |
| Development tools (phpcs, PHPStan) | root `composer.json` (metapackage) | `composer install` |
| PHPUnit | `tests/phpunit.phar` (bundled 9.6) | — |
| Build and test JS tools | root `package.json` | `npm ci` |
| Frontend libraries (Bootstrap, Swiper) | `assets/common/package.json` | `npm ci --prefix assets/common` |
| Admin and engine build | `platforms/common/package.json`, `engines/common/genesis-core/package.json` | `bin/tools/*/assets-install` |
| Playwright | `tests/e2e/package.json` | `npm ci --prefix tests/e2e` |

- Shared runtime libraries: `twig/twig`, `symfony/yaml`, `symfony/event-dispatcher`, `pimple/pimple`,
  `scssphp/scssphp`, `filp/whoops`, `erusev/parsedown-extra` and `dazzlesoftware/toolbox`. WordPress adds
  `timber/timber`. They must stay in step across the four platform manifests.
- npm only: `package-lock.json` is the lockfile in each package folder (CI uses `npm ci`). Yarn is not used:
  do not add yarn lockfiles (`npm install` also rewrites a yarn lockfile it finds).
- Vendored files: Bootstrap SCSS in `engines/common/genesis-core/scss/vendor/`; minified libraries in
  `assets/common/js/` (Font Awesome, headroom, particles). They are recorded in `JAVASCRIPT-INVENTORY.json`.

## Rules

- **Prefer no new dependency.** Use the platform, Bootstrap, the existing libraries or a few lines of code
  first. A new runtime dependency is shipped in four packages and must support PHP 8.3-8.5 and every CMS.
- **Same version everywhere.** Update a shared PHP library in all four platform manifests together, then
  `php bin/composer-update`, and commit the lockfiles.
- **Keep the PHP floor.** `config.platform.php` (8.3.0) keeps the lockfiles installable on the minimum PHP.
  Do not raise it.
- **Runtime-compiled SCSS.** It must stay compatible with scssphp. Sass is pinned for the static build for the
  same reason (`genesis-styles`).
- **phpBB clash.** phpBB bundles an older `symfony/yaml`; `platforms/phpbb/genesis/autoload.php` handles the
  clash. Test phpBB after any Symfony update.
- **No CDNs.** Vendor the file, record it in the JS inventory, and keep its licence notice.
- **Licences.** A dependency must be compatible with GPL-3.0-or-later.

## Workflow for an update

1. Read the library's changelog for breaking changes and the PHP version it requires.
2. Update the manifests and lockfiles: Composer per platform; `npm install <pkg>@<version>` in the right
   folder.
3. Rebuild if needed (assets), and update the JS inventory for vendored JavaScript.
4. Run every suite on PHP 8.3, 8.4 and 8.5 (`php bin/test`), then `npm run test:js` and the browser checks
   affected.
5. Vulnerabilities: check whether the vulnerable code path is used, update to a fixed version, and record the
   update in `CHANGELOG.md` with a `Security:` entry.

## Related skills

- `genesis-build-release`
- `genesis-assets`
- `genesis-security`
- `genesis-php`
- `genesis-ci-cd`
