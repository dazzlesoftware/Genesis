# Genesis AI skill library

Project skills that give Claude Code and Codex a working knowledge of Genesis: its architecture, platforms,
particles, themes, admin, testing, security, build and release, and development workflows.

## Structure

```text
.ai/
  skills/<name>/SKILL.md        canonical skills (edit these)
  skills/<name>/references/     supporting reference files, loaded only when needed
  skills/<name>/providers.json  optional agent-specific metadata
  evals/skill-selection.json    positive and negative skill-selection scenarios
  scripts/skills.mjs            validate, sync and check (Node, no dependencies)
  FINDINGS.md                   repository issues found by audits, for future work
  README.md                     this catalogue
.claude/skills/<name>/          generated for Claude Code   (+ .genesis-skills.json manifest)
.agents/skills/<name>/          generated for Codex         (+ .genesis-skills.json manifest, agents/openai.yaml)
AGENTS.md                       shared agent rules (Codex reads it directly)
CLAUDE.md                       imports AGENTS.md with @AGENTS.md, plus Claude Code specifics
```

There is one canonical copy. The agent folders are plain generated copies, not symbolic links, so they work
identically on Windows, Linux and macOS, and they are available as soon as the repository is cloned.

## Catalogue

| Skill | Use for | Also covers | References |
|:--|:--|:--|:--|
| `genesis-task-workflow` | Any implementation task, from request to completion report; when to ask | feature development, planning, completion | |
| `genesis-bug-investigation` | Reproducing and root-causing defects before fixing | regression analysis | |
| `genesis-architecture` | Repository map, runtime, layer boundaries, where code belongs | | |
| `genesis-php` | PHP standards, container and services, events, PHP 8.3-8.5 | development, dependency injection | |
| `genesis-configuration` | Config cascade, outlines, blueprints, compiled caches, import/export | | |
| `genesis-twig` | Templates, namespaces, filters, functions, tags, escaping | | |
| `genesis-javascript` | Admin and frontend ES modules, bundles, JS inventory | | |
| `genesis-styles` | SCSS, Bootstrap 5, tokens, breakpoints, dark mode, validators | bootstrap, design system, responsive design, admin styles | |
| `genesis-assets` | gulp/esbuild/Sass build, compiled outputs, asset loading, fonts, icons | frontend asset pipeline | |
| `genesis-performance` | Caches, rendering speed, frontend weight, budgets | caching, PHP and frontend optimisation | |
| `genesis-cms-integration` | Isolation rules, platform adapter, cross-platform features | cross-platform | |
| `genesis-joomla` | Joomla 5/6 package, adapter, outlines as template styles | | |
| `genesis-wordpress` | WordPress plugin, Timber, widgets, wp_ themes | | |
| `genesis-grav` | Grav 1.7 + Admin and Grav 2 + Admin2, generated Grav themes | | |
| `genesis-phpbb` | phpBB extension, ACP, admin mirror, Argon/Pulse styles | | |
| `genesis-content-providers` | Content sources, providers, access levels, Academy/Blog/Codex | particle content | |
| `genesis-particles` | Particle and atom anatomy, blueprints, templates, migrations | particle fields, particle layouts | `references/blueprint-fields.md` |
| `genesis-particle-styles` | Particle Styles, Style Source, presets, roles, tokens | | |
| `genesis-particle-testing` | Particle showcase, scenarios, output and theme suites | | |
| `genesis-themes` | Theme structure, theme.yaml, inheritance, generators | theme compatibility | |
| `genesis-layout-manager` | Format 3 layouts, layout rendering, Layout Manager, legacy grid status | | |
| `genesis-admin` | Admin routing, controllers, pages, colour modes, saving | admin navigation, admin styles, admin validation | |
| `genesis-admin-fields` | Field types through render, save, load, reset, inherit, test | admin testing (fields) | |
| `genesis-testing` | PHPUnit and Vitest suites, writing tests, coverage | unit, integration, regression, coverage | `references/writing-tests.md` |
| `genesis-playwright` | End-to-end specs, diagnostics, screenshot baselines | visual regression, admin testing (browser) | |
| `genesis-accessibility` | axe scans, contrast, keyboard and ARIA | | |
| `genesis-docker` | CMS test containers and provisioning | | |
| `genesis-security` | CSRF, permissions, PathGuard, uploads, escaping | | |
| `genesis-dependency-management` | Composer and npm dependencies, lockfiles, vendored files | | |
| `genesis-code-review` | Reviews, refactoring, dead code, technical debt | refactoring, architecture review, dead-code review, technical debt | |
| `genesis-backward-compatibility` | Stored identifiers, migrations, deprecations | | |
| `genesis-upstream-review` | Classifying Gantry 5 (upstream) changes without merging | | `references/name-mapping.md` |
| `genesis-branding` | Legacy branding check, names, headers, licences | | |
| `genesis-build-release` | Builds, packages, versions, CHANGELOG, releases | packaging, release, versioning | `references/packages.md` |
| `genesis-ci-cd` | GitHub Actions workflows and CI failures | | |
| `genesis-documentation` | Keeping docs accurate; developer, API, user and migration docs | developer, API, user and migration documentation | |
| `genesis-skill-maintenance` | This library: editing, creating and syncing skills | | |

Each skill's `description` (in its `SKILL.md` frontmatter) says exactly when it should activate. Each skill
also ends with a list of its related skills.

### Consolidated skills

The library was designed from a longer list of requested skills. Where two of them would have repeated the
same instructions, they became one skill. The "Also covers" column shows where each requested topic lives.
`genesis-phpbb` exists because phpBB is a supported platform.

## Using the skills

### Claude Code

- Skills load automatically when a task matches their description.
- Invoke one directly with `/genesis-<name>`, for example `/genesis-upstream-review origin/main..upstream/main`.
- `/skills` lists the skills that are available.

### Codex

- Skills in `.agents/skills/` are discovered from the repository. They are chosen automatically when a task
  matches their description.
- Invoke one explicitly with `$genesis-<name>`, or pick it from `/skills`.

## Maintaining the library

```bash
npm run skills:validate     # check canonical skills and evaluation scenarios
npm run skills:sync         # regenerate .claude/skills and .agents/skills
npm run skills:check        # validate + detect missing, outdated, hand-edited or unexpected generated files (CI)
node .ai/scripts/skills.mjs sync --dry-run    # show what sync would change
node .ai/scripts/skills.mjs sync --force      # overwrite hand edits in the generated copies
node .ai/scripts/skills.mjs list
```

Exit codes:
- `0`: success.
- `1`: validation errors or drift.
- `2`: a usage error, or a sync that was refused.

`sync` refuses to overwrite generated files that were edited by hand, to take over a skill folder it did not
create, or to delete files it does not manage. Skills in the agent folders that the tool did not generate
(for example a personal skill) are left alone.

### What the validator checks

- **Frontmatter:** valid; the name is unique, matches the directory, and has at most 64 characters.
- **Description:** between 120 and 1024 characters, includes "Use when", and has no angle brackets. Skills
  with overlapping descriptions produce a warning.
- **Length:** `SKILL.md` is under 500 lines.
- **References:**
  - backticked repository paths, Markdown links and related skills must exist;
  - `npm run` scripts must exist in the named `package.json`;
  - `php`, `node`, `bin/` and `tools/` commands must point at existing files.
- **Safety:** no absolute machine paths, e-mail addresses or credentials.
- **Agent files:** `AGENTS.md` exists, and `CLAUDE.md` imports it.
- **Evaluations:** every skill has a positive scenario, and at least one negative scenario exists.

The validator cannot check that a statement about the code is true. Reviewers and agents must verify facts
against the code (see `genesis-skill-maintenance`). The AI agent files are exempt from the legacy branding
check (`EXEMPT_PATHS` in `bin/check-legacy-branding.php`), so they may name the upstream project, Gantry 5.

The tool's own tests are in `tests/js/tooling/ai-skills.test.js`. CI runs `npm run skills:check` in the
JavaScript Tests workflow.

### Creating or changing a skill

Follow `genesis-skill-maintenance`. In short:
1. Edit or create the skill in `.ai/skills/<name>/`.
2. Add evaluation scenarios.
3. Add the skill to the catalogue above.
4. Run `npm run skills:sync` and `npm run skills:check`.
5. Commit the canonical and generated files together.

### Selection evaluations

`.ai/evals/skill-selection.json` lists prompts with the skills that should and should not activate. Its
structure is checked automatically. To evaluate real selection behaviour, give each prompt to the agent in a
fresh session and compare the skills it loads with `expect` and `reject`.
- **Claude Code:** the skills used are shown in the transcript.
- **Codex:** use the session log.

Re-run the scenarios after changing descriptions.

### Keeping the library current as Genesis evolves

- A change that moves a path, renames a script or alters a workflow updates the skills that mention it, in
  the same change. `npm run skills:check` in CI catches moved paths and removed scripts.
- New subsystems get a skill only when they are distinct and recurring. Otherwise extend the closest skill.
- Record issues found while working in `FINDINGS.md`, and remove them when they are fixed.
