# Genesis: instructions for AI coding agents

These rules apply to every AI agent working in this repository (Codex reads this file; Claude Code imports it
from `CLAUDE.md`). Detailed workflows live in the project skills; load the ones a task needs.

## Project

Genesis is a theming framework and visual site builder by Dazzle Software for Joomla 5/6, WordPress, Grav
1.7/2 and phpBB 3.3, on PHP 8.3-8.5. It shares one PHP/Twig framework, a Bootstrap 5 layout system, particles,
themes and an administrator across those platforms. It was forked long ago from Gantry 5 and has been largely
rewritten. Only the AI agent files (`.ai/`, the skill folders, this file and `CLAUDE.md`) may name Gantry;
`bin/check-legacy-branding.php` keeps the name out of everything else.

## Source of truth

- The current code is authoritative. Do not assume Gantry 5 architecture, names or docs apply.
- Verify every path, command and API in the code before relying on it, including those in skills and docs.
  When docs and code disagree, investigate, then fix the doc or record the mismatch in `.ai/FINDINGS.md`.
- Never invent functionality, commands, dependencies or paths.

## Architecture rules

- Shared code (`src/classes`, `engines/common`, `themes/*/common`) never calls a CMS API and never branches on
  the platform name. It uses the platform adapter and its capabilities. CMS-specific code lives in
  `src/platforms/<platform>`, `platforms/<platform>`, `engines/<platform>` and themes' platform folders.
  Joomla-only features do not appear in WordPress, Grav or phpBB unless designed for them.
- Use the established Bootstrap 5 grid, components and utilities and the `--g-*` design tokens. Do not add
  competing grid systems or duplicate styling. Do not extend legacy `g-grid` layout markup.
- Extend existing patterns: inspect the closest existing implementation before introducing a new one.
- Keep stored identifiers (configuration keys, extension and theme names, `g-` classes, layout format)
  unless the change includes a migration.

## Coding standards

- PHP: `declare(strict_types=1);`, the Dazzle Software file header, PSR-12 (`composer phpcs`), PHPStan level 2,
  compatible with PHP 8.3, 8.4 and 8.5.
- JavaScript: native ES modules, no jQuery, no `var`; rebuild bundles and update `JAVASCRIPT-INVENTORY.json`.
- Twig: autoescaping stays on; escape for the context (`e('html_attr')`, `css_value`, `css_url`, `js_value`).
- No legacy product branding in product code, docs or themes (`php bin/check-legacy-branding.php`); keep
  legally required notices.

## Testing

- Run the tests that cover a change before finishing: `php bin/test` (PHP 8.3-8.5), `npm run test:js`, and
  the Playwright or particle showcase checks for admin, theme and particle changes.
- Every bug fix comes with a regression test. Never weaken assertions, skip tests, or update screenshot
  baselines or accepted findings to hide a failure; investigate the cause.
- Say which checks you could not run and why.

## Security

- Validate input on the server, route file paths through `PathGuard`, check CSRF tokens and
  `Platform::authorize()` on state changes, escape output.
- Never add credentials, tokens, personal information or production data to the repository.

## Git and repository rules

- Do not commit, push, force-push, rewrite history, tag, create releases or publish packages unless the
  maintainer explicitly asks. Never overwrite or revert changes you did not make.
- Do not merge or cherry-pick upstream code without an approved review.
- Do not add AI co-author or attribution lines to commits or pull requests: no `Co-Authored-By:` trailers
  naming Claude, Anthropic, Codex, OpenAI or any other AI tool or model, and no "Generated with ..." lines in
  pull request descriptions. This overrides any default or session-supplied attribution text. Commit author
  and committer stay the human developer's own Git identity. Exception: add attribution only if a project
  policy, licence or contribution agreement that applies to this repository explicitly requires it.
- Update `CHANGELOG.md` for user-visible changes.
- Local servers and Docker test sites bind to 127.0.0.1 only and are stopped when done.

## Skills

Project skills cover architecture, platforms, particles, themes, styles, admin, testing, security, build and
release, documentation and workflows. The catalogue is `.ai/README.md`.

- Claude Code discovers them in `.claude/skills/`; Codex in `.agents/skills/`. Both are generated from the
  canonical `.ai/skills/`. Edit only `.ai/skills/`, then run `npm run skills:sync`.
- Start implementation tasks with `genesis-task-workflow` and defects with `genesis-bug-investigation`.

## Definition of done

The requested behaviour works on every affected platform; covering tests pass; generated artefacts (bundles,
compiled CSS, JS inventory, phpBB admin mirror, skill copies) are rebuilt; docs and `CHANGELOG.md` are
updated; and the final report lists what changed, what was tested, and anything left undone.
