---
name: genesis-php
description: "Writes Genesis PHP the project's way: PHP 8.3-8.5 compatibility, strict_types and the Dazzle Software file header, PSR-12 via phpcs, PHPStan level 2, the Genesis namespace and platform class override, the Pimple-based container, service providers and service keys, Symfony events, and PHP-version deprecation tests. Use when writing or refactoring PHP in src/, registering a service, adding an event, or fixing phpcs, PHPStan or PHP-version compatibility failures."
---
<!-- Generated from .ai/skills/genesis-php/SKILL.md by .ai/scripts/skills.mjs. Edit the canonical file, then run `npm run skills:sync`. -->

# Genesis PHP and dependency injection

## When to use

- Writing or changing PHP in `src/classes`, `src/platforms`, `bin/` or `tools/`.
- Adding a service, a service provider or an event.
- phpcs or PHPStan failures, or the php83/php84/php85 compatibility tests failing.

## Conventions

- **Versions:** PHP 8.3 is the minimum, and the code must also run on 8.4 and 8.5. `bin/test` runs every suite
  on all three.
- **File start:** `declare(strict_types=1);` first, then the standard header:

  ```php
  /**
   * @package   Genesis
   * @author    Dazzle Software https://dazzlesoftware.org
   * @copyright Copyright (C) 2026 Dazzle Software, LLC
   * @license   GNU/GPLv3 and later
   */
  ```

  Keep the existing licence and copyright notices on files you edit. Third-party files keep their own.
- **Standards:** PSR-12 (`composer phpcs`, `composer phpcbf`; ruleset `phpcs.xml.dist`) and PHPStan level 2
  over `src/classes` (`vendor/bin/phpstan analyse` after `composer install`).
- **Namespaces:** everything is under `Genesis\`. Shared code is in `src/classes/Genesis/{Admin,Component,Framework}`.
  A platform class with the same fully qualified name in `src/platforms/<platform>/classes/Genesis/` replaces
  the shared one; the autoloader prepends the platform path. Concrete platform classes extend
  `Framework/Base/*`.
- **Types:** use typed properties, parameter and return types, and `readonly` where it fits. Avoid dynamic
  properties; they are deprecated.
- **Naming:**
  - Admin controller classes are named from the route segment with `ucfirst` (`Json\Filepicker`).
  - Service keys are lower case with dots (`admin.theme`, `theme.path`).
  - Event names are dotted (`admin.layout.save`).
- **Deprecated misspelled names:** `AssigmentsEvent` and `MultiLantuageInterface` are kept as deprecated
  subtypes of `AssignmentsEvent` and `MultiLanguageInterface`, for code that type-hints the old names. Use the
  new names; do not remove the old ones without a deprecation period.

## Container and services

- `Genesis\Framework\Genesis::instance()` returns the container, a Pimple-based
  `DazzleSoftware\Toolbox\DI\Container`. `Framework/Base/Genesis::init()` registers the core services:
  `config`, `blueprints`, `locator`, `streams`, `request`, `events`, `platform`, `translator`, `site`, `menu`,
  `page`, `document`, `content`, `particle_migrations`, `global`, and the factories `outlines` and
  `positions`.
- Service providers live in `src/classes/Genesis/Framework/Services/` (`ConfigServiceProvider`,
  `StreamsServiceProvider`, `ErrorServiceProvider`). Follow `ConfigServiceProvider` when you add one.
- Some services are added later: by the theme (`Admin\Theme::init()` adds `particles`, `styles`, `defaults`)
  and by the admin router (`admin.theme`).
- Get services from the container you are given (`$genesis['config']`). Do not create a second instance of a
  service, and do not use a global where the container is available.
- `Genesis::restart()` clears static caches. Tests use it; production code should not need it.

## Events

- Symfony `EventDispatcher` as `$genesis['events']`. The event class is `Genesis\Component\Event\Event`; admin
  events are in `src/classes/Genesis/Admin/Events/`.
- Fire events with `$genesis->fireEvent('name', $event)`. Platform listeners (`Genesis\Admin\EventListener`
  in each platform) persist admin saves.
- Extension points for third parties: `content.providers`, `particles.migrations`, and the `admin.*.save`
  events.

## Rules

- No CMS calls in shared code (`genesis-cms-integration`).
- Never swallow exceptions silently. In debug mode, errors render through Whoops only when
  `Platform::canViewErrorDetails()` allows it.
- PHP-version behaviour: if a construct is deprecated in 8.4 or 8.5, fix the code, then add a rule to
  `tests/php84` or `tests/php85`.
- Paths, uploads and other user input go through the security helpers (`genesis-security`).

## Validation

```bash
php bin/test --suite=php83            # source rules and syntax of every PHP file
php bin/test                          # every suite on PHP 8.3, 8.4, 8.5
composer phpcs
vendor/bin/phpstan analyse
```

## Related skills

- `genesis-architecture`
- `genesis-configuration`
- `genesis-security`
- `genesis-testing`
- `genesis-code-review`
- `genesis-cms-integration`
