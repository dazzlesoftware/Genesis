---
name: genesis-upstream-review
description: "Reviews changes from Gantry 5, the upstream project Genesis was forked from (or another external repository), without merging: fetches into a separate ref, maps upstream paths and names to their Genesis equivalents, checks whether Genesis already replaced the code, and classifies every change as recommended, optional, unnecessary or incompatible, with regressions and architectural conflicts noted. Use when asked to look at upstream commits, releases, security fixes or a diff from another fork. Never merges, cherry-picks or ports without approval."
argument-hint: "[upstream-remote-or-url] [revision-range]"
---
<!-- Generated from .ai/skills/genesis-upstream-review/SKILL.md by .ai/scripts/skills.mjs. Edit the canonical file, then run `npm run skills:sync`. -->

# Reviewing upstream changes

Genesis began as a fork of Gantry 5 (https://github.com/gantry/gantry5), but most of its architecture has
since been replaced: the format 3 Bootstrap
layouts, the `genesis-core` engine, ES module JavaScript, content providers, the container and services, and
the admin. Upstream changes are therefore leads to evaluate, not patches to apply.

## When to use

- "Check what changed upstream since X", "is this upstream security fix relevant to us", or "review this
  fork's commits".

Not for integrating changes. Integration is a separate task, done after the maintainer approves the review.

## Hard rules

- **Read only.** Do not merge, rebase onto, cherry-pick, or copy upstream code into the working tree during
  the review.
- **Separate refs.** Fetch into a separate remote or ref, and inspect with `git log`, `git show` and
  `git diff` between upstream refs.
- **Naming.** The upstream name may appear only in the AI agent files (`.ai/`, the generated skill copies,
  `AGENTS.md`, `CLAUDE.md`), which `bin/check-legacy-branding.php` exempts. Never put it, or upstream
  identifiers, into product code, docs, themes or commit messages. Write the report in your reply, or in an
  untracked file under `local-notes/`.
- **No reintroduction.** Never bring back removed legacy architecture: old layout formats, the old engine,
  jQuery, MooTools or browserify, legacy branding, or platform code in shared layers.

## Procedure

1. **Get the upstream.**
   - The upstream repository is https://github.com/gantry/gantry5, unless the maintainer names another
     repository or fork. Use a configured remote if one exists (`git remote -v`), and ask for the range if
     it was not given.
   - Fetch it, for example `git fetch https://github.com/gantry/gantry5.git develop:refs/upstream/develop`.
     This does not touch the working tree.
2. **List the changes** in the range: `git log --oneline <from>..<to>`. Group them by area (PHP framework,
   admin, JavaScript, particles, themes, platforms, build, security).
3. **Map each change to Genesis** with
   [references/name-mapping.md](references/name-mapping.md).
   - Find the Genesis counterpart with `git log --follow`, by searching for the function or behaviour, and
     with `docs/architecture/`.
   - Many upstream files no longer exist in Genesis because they were replaced. Record which Genesis code
     replaced them.
4. **Classify each change:**

   | Class | Meaning |
   |:--|:--|
   | Recommended | Fixes a bug or vulnerability that also exists in Genesis's current code; low risk |
   | Optional | A useful improvement that Genesis could adopt; needs design work or has trade-offs |
   | Unnecessary | Genesis already fixed or replaced it, or the affected code no longer exists |
   | Incompatible | Conflicts with Genesis architecture, reintroduces removed legacy code, or targets unsupported CMS or PHP versions |

5. **Assess risk.** For recommended and optional items, note the affected Genesis files, the likely
   regressions, the platforms affected, and the tests that would prove the port.
6. **Report and stop.** Present a table (upstream commit, summary, class, Genesis counterpart, risk, effort)
   with the security items first. Ask which items to integrate.

## After approval (a separate task)

Port each approved item as a Genesis-style change. Do not paste code. Re-implement it against current Genesis
code, with tests, a CHANGELOG entry and the usual workflow (`genesis-task-workflow`). Credit the source in the
commit message without legacy names when attribution is required, and keep any licence notices the code
carries.

## Related skills

- `genesis-branding`
- `genesis-architecture`
- `genesis-security`
- `genesis-backward-compatibility`
- `genesis-code-review`
