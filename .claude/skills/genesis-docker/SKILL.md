---
name: genesis-docker
description: "Operates the Genesis Docker test environments in docker/testing: the Joomla, WordPress, Grav 1.7, Grav 2 and phpBB services with MariaDB, provisioning scripts, ports bound to 127.0.0.1, package mounting from dist/ and the optional Academy/Blog/Codex extras. Use when starting, debugging or extending the CMS containers used by e2e tests, adding provisioning steps, or reproducing a platform bug in a disposable site."
---
<!-- Generated from .ai/skills/genesis-docker/SKILL.md by .ai/scripts/skills.mjs. Edit the canonical file, then run `npm run skills:sync`. -->

# Genesis Docker test environments

## When to use

- Starting the test sites, or debugging them (provisioning failures, a container that is not healthy, a port
  that is already in use).
- Changing `docker/testing/compose.yaml`, a Dockerfile or a provisioning script.
- Reproducing a CMS-specific bug on a clean, throwaway site.

Not for: writing Playwright specs (`genesis-playwright`). Not for hosting: these environments are for
local testing only.

## Services

`docker/testing/compose.yaml` defines the Compose project `genesis-e2e`:

| Service | Image / build | Port | Notes |
|:--|:--|:--|:--|
| `joomla` | `joomla:${GENESIS_JOOMLA_TAG:-5-php8.3-apache}` | 18081 | MariaDB `joomla-db` |
| `wordpress` | `wordpress:6-php8.3-apache` | 18082 | MariaDB `wordpress-db`; `wpcli` under profile `tools` |
| `grav` | `docker/testing/grav/Dockerfile` | 18083 | Grav 1.7 + Admin |
| `grav2` | `docker/testing/grav2/Dockerfile` | 18084 | Grav 2 + Admin2 |
| `phpbb` | `docker/testing/phpbb/Dockerfile` | 18085 | MariaDB |

- `dist/` is mounted read-only at `/packages`, so build the packages first (`composer build-dev`).
- Provisioning scripts are in `docker/testing/provision/`:
  - `joomla.sh`, `joomla-sql.php`, `joomla-theme-pulse.sh`
  - `joomla-content-sources.sh`, which installs the Academy, Blog and Codex components from the extras when
    present; see `docker/testing/extras/README.md`
  - `wordpress.sh`
  - `grav.sh`
  - `phpbb.sh`, `phpbb-sql.php`

## Commands

```bash
bin/e2e --only-env                     # build, start and provision the sites, then stop (containers stay up)
npm --prefix tests/e2e run env:down    # stop and delete containers and volumes
docker compose -f docker/testing/compose.yaml ps
docker compose -f docker/testing/compose.yaml logs joomla
```

Normally `bin/e2e` (via `tests/e2e/scripts/run.mjs`) runs `down -v`, `up -d --build --wait`, provisioning, the
tests, log collection and `down -v`. Change ports with `E2E_*_PORT` and isolate parallel runs with
`COMPOSE_PROJECT_NAME`.

## Rules

- Keep every published port bound to `127.0.0.1` and every service on `restart: "no"`. The environments are
  disposable development sites. Never expose them on a network, make them start automatically, or reuse them
  as hosting.
- The admin credentials in the compose file are fixed test values. Do not reuse them anywhere else, and do not
  add real credentials or production data.
- Provisioning must stay idempotent and non-interactive. It installs only from `/packages`, so a test always
  exercises the built package.
- Keep CMS versions in step with what the platforms declare they support (see `genesis-cms-integration`).
  Joomla 6 is needed for the content-source extras.

## Definition of done

`bin/e2e --only-env` brings every affected service up healthy and provisioned, and `env:down` removes it
cleanly.

## Related skills

- `genesis-playwright`
- `genesis-cms-integration`
- `genesis-build-release`
