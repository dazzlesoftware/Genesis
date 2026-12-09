---
name: genesis-task-workflow
description: "The standard Genesis workflow for implementing a feature or change from request to completion report: understand requirements, inspect architecture, select skills, identify affected platforms and systems, implement, test, fix failures, review for regressions, update docs and CHANGELOG, verify requirements and report. Use when starting any Genesis implementation, feature or change request, and to decide when to stop and ask versus continue autonomously."
---
<!-- Generated from .ai/skills/genesis-task-workflow/SKILL.md by .ai/scripts/skills.mjs. Edit the canonical file, then run `npm run skills:sync`. -->

# Genesis task workflow

## When to use

At the start of any implementation task in this repository: a new feature, a change to behaviour, or a
multi-step improvement. For defects, use `genesis-bug-investigation` first, then come back here for the fix.

## Steps

1. **Understand the request.** Restate the goal and the acceptance criteria. Note which platforms and themes
   are in scope. If a requirement is ambiguous and the choice is hard to reverse, ask. Otherwise choose the
   option that matches existing patterns and say which one you chose.
2. **Inspect the architecture.**
   - Read the code you will change and its nearest existing equivalent, plus the matching
     `docs/architecture/` document.
   - Run `git status` first: never overwrite or revert changes you did not make.
3. **Select skills.** Load the skills for the areas you will touch (see `.ai/README.md`). Most tasks need one
   area skill, `genesis-testing`, and `genesis-cms-integration` if more than one platform is involved.
4. **Identify affected systems.** Look at every platform (Joomla, WordPress, Grav 1.7/2, phpBB), the admin,
   the themes that use the code, generated artefacts (bundles, compiled CSS, JS inventory, phpBB mirror,
   Particle Styles, Grav adapters), the docs and the CHANGELOG.
5. **Choose the approach.** Extend existing patterns. Do not add a dependency, a grid system or an
   abstraction that the codebase does not already use. Keep the change as small as the requirement allows.
6. **Implement.** Follow `genesis-php`, `genesis-twig`, `genesis-javascript` and `genesis-styles`. Write the
   tests alongside the code.
7. **Run the relevant tests.** See the table in `genesis-testing`. Before finishing, run `php bin/test` (all
   PHP versions) and `npm run test:js` when JavaScript changed, plus the browser checks for UI changes.
8. **Investigate failures.** Find the root cause. Never weaken assertions, skip tests, or update baselines to
   get a pass.
9. **Review for regressions.** Self-review the diff with the `genesis-code-review` checklist. Remove debug
   code and unrelated edits.
10. **Update documentation.** Update the affected docs, plus a CHANGELOG entry for user-visible changes.
11. **Verify the requirements.** Check each acceptance criterion against what you built and tested.
12. **Report.** Summarise:
    - what changed and where;
    - the tests and checks run, with their results;
    - anything you could not run, and why;
    - follow-ups recorded in `.ai/FINDINGS.md`.

## Autonomy

- When implementation was requested, implement. Do not stop after a plan.
- Do not ask for confirmation on routine, reversible decisions that are within the scope of the task (naming
  that follows conventions, file placement, test structure).
- Stop and ask only for:
  - a genuine blocker;
  - a decision that is the maintainer's to make (scope changes, stored-data renames, dependency additions,
    version bumps);
  - outward or irreversible actions.
- Outward or irreversible actions need explicit approval: commits (unless asked), pushes, force pushes,
  history rewrites, tags, releases, publishing packages, merging upstream code, and changing global agent
  settings.
- Never run hosting-like setups. Local servers (`php bin/showcase serve`, Docker test sites) stay bound to
  127.0.0.1 and are stopped when done.
- Out-of-scope bugs or debt you discover: record them in `.ai/FINDINGS.md` instead of expanding the task.

## Git

- Work on the current branch unless told otherwise. `master` is the main branch.
- Commit messages describe the change and its reason. Do not add AI co-author or attribution trailers (see
  `AGENTS.md`).

## Related skills

- `genesis-bug-investigation`
- `genesis-architecture`
- `genesis-testing`
- `genesis-code-review`
- `genesis-documentation`
- `genesis-skill-maintenance`
