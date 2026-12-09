---
name: genesis-skill-maintenance
description: "Maintains the Genesis AI skill library shared by Claude Code and Codex: canonical skills in .ai/skills, generated copies in .claude/skills and .agents/skills, the sync/check/validate tool (.ai/scripts/skills.mjs), provider overlays (providers.json), selection evaluation scenarios, AGENTS.md and CLAUDE.md. Use when creating, editing, renaming or removing a skill, when skills:check fails in CI, or when project changes make a skill's instructions outdated."
---
<!-- Generated from .ai/skills/genesis-skill-maintenance/SKILL.md by .ai/scripts/skills.mjs. Edit the canonical file, then run `npm run skills:sync`. -->

# Maintaining the Genesis skill library

## Layout

| Path | Role |
|:--|:--|
| `.ai/skills/<name>/SKILL.md` | **Canonical** skill: the only copy you edit |
| `.ai/skills/<name>/references/`, `scripts/`, `assets/` | Supporting files, copied with the skill |
| `.ai/skills/<name>/providers.json` | Optional agent-specific metadata (not copied) |
| `.ai/evals/skill-selection.json` | Positive and negative skill-selection scenarios |
| `.ai/scripts/skills.mjs` | Validator and generator (Node, no dependencies) |
| `.claude/skills/`, `.agents/skills/` | **Generated** copies for Claude Code and Codex, with a `.genesis-skills.json` manifest each |
| `AGENTS.md` | Shared rules (Codex reads it; `CLAUDE.md` imports it with `@AGENTS.md`) |
| `.ai/README.md` | Catalogue and maintenance guide |

## Commands

```bash
npm run skills:validate     # canonical skills + evaluation scenarios
npm run skills:sync         # regenerate .claude/skills and .agents/skills
npm run skills:check        # validate + report drift (CI); exit 1 when out of date
node .ai/scripts/skills.mjs sync --dry-run
```

The tool's tests are in `tests/js/tooling/ai-skills.test.js` (`npx vitest run tests/js/tooling`).

## Editing a skill

1. Edit `.ai/skills/<name>/`, never the generated copies. `sync` refuses to overwrite hand edits in the
   copies; `--force` discards them.
2. Verify every path, command and fact against the current code. The validator checks this mechanically:
   - backticked repository paths and Markdown links exist;
   - `npm run` scripts exist;
   - `php` and `node` scripts exist;
   - related skills exist;
   - there are no absolute machine paths, e-mail addresses or tokens.
   It cannot check that a statement is true, so that part is your responsibility.
3. Run `npm run skills:sync`, then `npm run skills:check`. Skill files are exempt from
   `php bin/check-legacy-branding.php`, so they may name the upstream project. Keep its name out of anything
   a skill tells an agent to write into product files.
4. Commit the canonical files and the generated copies together.

## Creating a skill

- Create one only for a distinct, recurring area that the existing skills do not cover. Prefer extending a
  skill to adding one that overlaps.
- **Directory and `name`:** lowercase, digits and hyphens, at most 64 characters, prefixed `genesis-`,
  identical to each other.
- **`description`:** at most 1024 characters, no angle brackets. Say what the skill covers, with the project
  terms an agent will see in tasks, and include "Use when ...". Make it distinct from neighbouring skills; the
  validator warns about overlapping descriptions.
- **Frontmatter:** only `name`, `description` (and optionally `license`, `compatibility`). One `key: value` per
  line; quote values that contain `: ` or `#`.
- **Body:** under 500 lines. Usual sections: When to use, Where things live, Workflow, Rules, Definition of
  done, References, Related skills (backticked skill names). Move long reference material into `references/`.
- **Evaluation:** add at least one positive scenario to `.ai/evals/skill-selection.json` (the validator
  requires it), and add negative ones where a neighbouring skill could be confused with it.
- **Catalogue:** add the skill to `.ai/README.md`.

## Agent-specific metadata (`providers.json`)

```json
{
  "claude": { "frontmatter": { "argument-hint": "[remote-or-url] [range]" } },
  "codex": { "openai": { "interface": { "display_name": "Upstream review" }, "policy": { "allow_implicit_invocation": true } } }
}
```

- **Claude Code:** extra frontmatter keys (allowed: `when_to_use`, `argument-hint`,
  `disable-model-invocation`, `user-invocable`, `allowed-tools`, `model`, `effort`, `context`, `agent`,
  `paths`).
- **Codex:** `openai` is written to `agents/openai.yaml` in the Codex copy.
- The core instructions stay identical for both agents.

## Keeping skills current

When a change moves a path, renames a command or changes a workflow, update the skills that mention it in the
same change. `skills:validate` catches moved paths and removed scripts. Review the related skills when you
change an architecture document.

## Related skills

- `genesis-documentation`
- `genesis-ci-cd`
- `genesis-task-workflow`
