# Contributing to Genesis

Issues and pull requests are welcome. Work happens on the `master` branch; open pull requests
against it.

## Setting up

You need PHP 8.3 or newer (with the `zip`, `json` and `mbstring` extensions; `intl` is recommended), Composer and
Node.js 20.19 or newer. From the repository root:

```bash
composer install                     # development tools (PHPUnit runs from tests/phpunit.phar)
php bin/composer-install             # the dependencies of every platform package
npm ci                               # JavaScript tests and tooling
npm ci --prefix assets/common        # front-end asset build
```

To work on a local site (Joomla, WordPress or Grav, on 127.0.0.1) without building packages, install the
Genesis package and a theme once, then link the site to the repository:

```bash
php bin/dev-links wordpress /path/to/site argon      # or joomla, grav; any number of themes
php bin/dev-links wordpress /path/to/site argon --remove
```

The site then loads the engines, assets, platform package and themes from the repository, and the platform
adapters use the development setup (the platform's and the common engine and assets). The folders the links
replace are kept as `<folder>.genesis-backup` and put back by `--remove`. On Windows the links are directory
junctions, so no administrator rights or developer mode are needed. `php bin/dev-links repo` makes only the
links inside the repository (`platforms/*/genesis/{engines,assets}`, `themes/*/*/common`; git-ignored).

## Before you open a pull request

Run the checks that cover your change:

```bash
php tests/phpunit.phar -c phpunit.xml.dist          # unit suite (also checks for legacy branding)
npx vitest run                                       # JavaScript tests
php bin/test --current --suite=integration         # integration suite (adds the OPcache settings it needs)
node bin/audit-javascript.mjs                        # when JavaScript changed: update the inventory,
node bin/audit-javascript.mjs --check                # then verify it (CI runs --check)
php bin/check-legacy-branding.php                    # legacy branding (also part of the unit suite)
```

`php bin/test` runs the static and integration suites on PHP 8.3, 8.4 and 8.5 (see
[tests/README.md](tests/README.md)). For changes to the administration, themes or particles, also
run the end-to-end tests ([tests/e2e/README.md](tests/e2e/README.md)) or the particle showcase
([docs/testing/PARTICLE_SHOWCASE.md](docs/testing/PARTICLE_SHOWCASE.md)).

Update [CHANGELOG.md](CHANGELOG.md) when a change is visible to users.

## Guidelines

- Keep platform code in its platform: Joomla-only features do not go into the WordPress, Grav or
  phpBB integrations, and shared code (`src/classes`, `engines/`) does not call a CMS directly.
  See [CMS platform isolation](docs/architecture/content-providers.md#cms-platform-isolation).
- Keep the identifiers that installed sites store (extension names, paths, configuration keys)
  unless the change includes a migration for existing sites.
- Do not add tests that only pass by being weakened, and do not update visual baselines to hide a
  regression.

## Security

Do not report security issues in public issues or pull requests; see [SECURITY.md](SECURITY.md).

## License

By contributing, you agree that your contribution is distributed under the project's license,
the GNU General Public License version 3 or later ([LICENSE](LICENSE)).
