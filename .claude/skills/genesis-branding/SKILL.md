---
name: genesis-branding
description: "Keeps Genesis branding consistent and free of historical product branding: the bin/check-legacy-branding.php patterns and its single Grav exception, which legacy identifiers are deliberately kept (g- classes, stored keys, toolbox library), Dazzle Software headers, copyright and licence notices that must be preserved, and naming for new features, packages and text. Use when naming anything, writing user-facing text, docs or sample content, touching file headers or licences, or when the legacy branding check fails."
---
<!-- Generated from .ai/skills/genesis-branding/SKILL.md by .ai/scripts/skills.mjs. Edit the canonical file, then run `npm run skills:sync`. -->

# Genesis branding

## When to use

- Naming a new class, package, stream, setting, CSS class, particle, theme or document.
- Writing user-facing strings, sample content, documentation or commit text.
- `LegacyBrandingTest` or `php bin/check-legacy-branding.php` fails.
- Changing file headers, licences or copyright notices.

## The check

`php bin/check-legacy-branding.php` runs in the unit suite (`tests/php83/LegacyBrandingTest.php`) and in CI.
- It scans the contents, file names and folder names of every tracked and untracked (non-ignored) file.
- The forbidden patterns are listed at the top of the script: the upstream product name (Gantry), its
  original vendor's name, and the upstream website and chat addresses.
- Exceptions:
  - **AI agent files** (`EXEMPT_PATHS`): `.ai/`, `.claude/skills/`, `.agents/skills/`, `AGENTS.md` and
    `CLAUDE.md` may name the upstream, so agents can map and review upstream changes. They are not shipped.
    Use the name there only where it helps an agent; never copy it from there into product files.
  - **Grav's toolbox:** Grav's own toolbox library is allowed in `platforms/grav/` and `src/platforms/grav/`.
- Never weaken the patterns or add exceptions to make a change pass. Rename or reword instead.

## Kept on purpose (not branding problems)

- The `g-` CSS class prefix and `--g-*` custom properties; `GENESISADMIN_PATH` next to `GENESIS_ADMIN_PATH`.
- Stored identifiers: configuration keys, extension element names, theme folder names, outline ids. Sites
  depend on them (`genesis-backward-compatibility`).
- `DazzleSoftware\Toolbox`, the maintained fork of the original toolbox library.
- Legal notices: third-party licence and copyright notices in vendored code, and the original authors'
  copyright where the licence requires it. Never remove a legally required notice. If one matches a pattern,
  stop and ask the maintainer.

## Conventions for new work

- **Names:** product "Genesis", vendor "Dazzle Software" (`Dazzle Software, LLC` in copyrights), namespace
  `Genesis\`, streams `genesis-*://`, CSS prefix `g-`, package prefix `genesis`.
- **PHP header:** `@package Genesis`, `@author Dazzle Software https://dazzlesoftware.org`,
  `@copyright Copyright (C) 2026 Dazzle Software, LLC`, `@license GNU/GPLv3 and later`. The project licence is
  GPL-3.0-or-later (`LICENSE`).
- **Links:** use the project's own domains and repository. Never link the upstream project's sites or
  services.
- **Sample content:** use neutral placeholder names and `example.com` addresses. No real people, no
  third-party product endorsements.

## Related skills

- `genesis-upstream-review`
- `genesis-documentation`
- `genesis-backward-compatibility`
- `genesis-themes`
