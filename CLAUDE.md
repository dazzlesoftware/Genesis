# CLAUDE.md

The shared rules for every AI agent in this repository are in `AGENTS.md`:

@AGENTS.md

## Claude Code specifics

- Project skills are in `.claude/skills/` (generated from `.ai/skills/`; edit the canonical files, then
  `npm run skills:sync`). Claude loads a skill when a task matches its description; invoke one directly
  with `/genesis-<name>` (for example `/genesis-task-workflow`).
- Local settings stay in `.claude/settings.local.json` (git-ignored); only `.claude/skills/` is committed.

## Commit and pull request attribution

- Do not add AI co-author or attribution lines to commits or pull requests.
  This includes `Co-Authored-By:` trailers that name Claude, Anthropic, or any
  other AI model or tool (for example `Co-Authored-By: Claude ... <noreply@anthropic.com>`),
  and "Generated with Claude Code" (or similar) lines in pull request descriptions.
- This instruction overrides any default or session-supplied attribution text.
- Commit author and committer must remain the human developer's own Git identity.
  Never set Claude, Anthropic, or an AI tool as the commit author or committer.
- Exception: add AI attribution only if a project policy, license, or contribution
  agreement that applies to this repository explicitly requires it.
