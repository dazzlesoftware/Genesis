---
name: genesis-documentation
description: "Writes and maintains Genesis documentation that matches the current implementation: README, CONTRIBUTING, CHANGELOG, docs/architecture, docs/development, docs/testing, platform installation guides, theme docs, test READMEs, code docblocks and migration or upgrade notes. Use when a change needs documentation, when docs and code disagree, or when writing developer, API, user or migration documentation. Documents only implemented behaviour."
---
<!-- Generated from .ai/skills/genesis-documentation/SKILL.md by .ai/scripts/skills.mjs. Edit the canonical file, then run `npm run skills:sync`. -->

# Genesis documentation

## Where documentation lives

| Audience | Files |
|:--|:--|
| Everyone | `README.md` (features, repository layout, building), `CHANGELOG.md`, `SECURITY.md`, `SUPPORT.md` |
| Contributors | `CONTRIBUTING.md`, `.github/PULL_REQUEST_TEMPLATE.md`, `docs/README.md` (index) |
| Architecture (developer and API) | `docs/architecture/` (content providers, Genesis Core, layout manager, outline import/export, particle design system and styles, migrations, admin colour modes) |
| Development guides | `docs/development/particles.md` |
| Testing | `tests/README.md`, `tests/js/README.md`, `tests/e2e/README.md`, `docs/testing/` |
| Site owners (user and installation) | `docs/joomla/README.md`, `docs/wordpress/README.md`, `docs/grav/README.md`, `docs/phpbb/README.md`, `themes/README.md`, `docs/themes/pulse/` |
| Tools | `bin/tools/README.md`, `bin/tools/unix/README.md`, script `--help` texts |
| AI agents | `AGENTS.md`, `CLAUDE.md`, `.ai/README.md`, `.ai/skills/` |

## Rules

- **Implemented behaviour only.** Document what the current code does. Check every command, path, option and
  default against the code before writing it. No planned or aspirational features.
- **Update docs with the code.** A behaviour change updates the doc that describes it, in the same change.
  A user-visible change gets a CHANGELOG entry (`genesis-build-release` describes the format).
- **Fix or record mismatches.** If a doc disagrees with the code, check which is right. Fix the doc when the
  code is right and the fix is in scope; otherwise record the mismatch in `.ai/FINDINGS.md`.
- **Point, don't copy.** Link to the canonical document instead of copying it. Keep README sections short and
  link to `docs/`.
- **Branding.** No legacy branding; use `example.com` placeholders (`genesis-branding`).
- **Style.**
  - Plain, direct sentences.
  - Code, paths and commands in backticks.
  - Commands that run from the repository root.
  - Both Unix and Windows forms where they differ.
  - Tables for reference data.
- **Dated logs.** Reports dated in time (testing progress, audit snapshots) say so in a heading. Do not
  present them as current reference material.

## Kinds of documentation

- **API documentation:** PHP docblocks on public classes and methods (what the code guarantees, not how), and
  the extension points (events, adapter methods, Twig functions) in the matching `docs/architecture/`
  document.
- **Migration and upgrade notes:**
  - in the CHANGELOG, under the release;
  - in `docs/architecture/particle-migrations.md` for settings migrations;
  - state what a site owner must do, if anything.
- **User documentation:** in the platform guides. Describe the admin as it currently appears: names of pages,
  buttons and fields as the translations define them.

## Definition of done

Every command and path in the changed docs was checked against the repository. Links resolve, nothing
unimplemented is described, and the CHANGELOG has an entry for user-visible changes.

## Related skills

- `genesis-build-release`
- `genesis-branding`
- `genesis-skill-maintenance`
- `genesis-architecture`
