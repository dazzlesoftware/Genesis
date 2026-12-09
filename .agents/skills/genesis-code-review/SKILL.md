---
name: genesis-code-review
description: "Reviews Genesis changes and code quality: correctness, CMS isolation, security and escaping, backward compatibility, tests, Bootstrap and design-system use, branding, plus refactoring safely, architecture reviews, dead-code detection and technical debt triage recorded in .ai/FINDINGS.md. Use when reviewing a diff or pull request, planning or performing a behaviour-preserving refactor, looking for unused code, or assessing technical debt in an area."
---
<!-- Generated from .ai/skills/genesis-code-review/SKILL.md by .ai/scripts/skills.mjs. Edit the canonical file, then run `npm run skills:sync`. -->

# Genesis code review, refactoring and technical debt

## When to use

- Reviewing a diff, a branch or a pull request.
- A refactor that must not change behaviour.
- "Find dead code", "review the architecture of X", "what technical debt is in Y".

## Review checklist

Check in this order. Report findings with file and line, the concrete failure scenario, and a suggested fix.

1. **Correctness.** Does the change do what was asked, on every platform it touches? Trace the data from
   blueprint, through config and template, to output.
2. **Boundaries.** No CMS calls or platform-name checks in shared code (`genesis-cms-integration`). New code
   is in the right layer (`genesis-architecture`).
3. **Security.** Input validated on the server; paths through `PathGuard`; CSRF and `authorize()` on state
   changes; output escaped for its context (`genesis-security`).
4. **Compatibility.** No stored identifier changed without a migration (`genesis-backward-compatibility`).
   PHP 8.3 to 8.5.
5. **Tests.** A bug fix has a regression test that fails without it. No assertion was weakened, and no test
   was skipped or deleted to pass. Screenshot baselines changed only with a stated reason.
6. **Frontend.** Bootstrap 5 components and grid used, tokens instead of literal colours, no `!important`, no
   new `g-grid` layout markup, accessibility kept (`genesis-styles`, `genesis-accessibility`).
7. **Generated artefacts.** Bundles and compiled CSS rebuilt, JS inventory updated, phpBB admin mirror synced,
   Particle Styles regenerated.
8. **Branding and docs.** No legacy branding; CHANGELOG and docs updated for user-visible changes.

Skip pure style preferences that phpcs or the existing code does not enforce.

## Refactoring

- Keep the refactor behaviour-preserving and separate from behaviour changes. If tests do not cover the code,
  add characterisation tests first.
- Small, verifiable steps. Run the covering suites after each step, and all of them at the end
  (`php bin/test`, `npm run test:js`).
- Do not rename public or stored identifiers in a refactor. That is a compatibility change.
- Do not reformat unrelated code. It hides the real diff.

## Dead code

- "Unused" in Genesis may still be reached through Twig names, YAML blueprints (`dynamicData` functions,
  `import@`), streams, events, platform overrides with the same class name, CMS hooks, or theme overrides.
  Search all of `src/`, `platforms/`, `engines/`, `themes/` and `assets/` (PHP, Twig, YAML and JS) before you
  call something unused.
- JavaScript: `JAVASCRIPT-INVENTORY.json` records references. Use it, then confirm.
- Report candidates with evidence. Remove code only when that is the task, with tests passing on every
  platform.

## Architecture review and technical debt

- Compare the code with `docs/architecture/*.md`. Report where they differ, and which one is right.
- Classify each item by impact (security, correctness, maintainability, performance) and effort. Record items
  in `.ai/FINDINGS.md` in its existing format, and remove items you resolved.
- Do not fix debt outside the task's scope without approval. Recording it is the deliverable.

## Related skills

- `genesis-architecture`
- `genesis-security`
- `genesis-backward-compatibility`
- `genesis-testing`
- `genesis-cms-integration`
- `genesis-task-workflow`
