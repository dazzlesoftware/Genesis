/**
 * Tests for the AI skill library tool (.ai/scripts/skills.mjs): frontmatter parsing, validation, and the
 * synchronisation of the canonical skills into .claude/skills and .agents/skills.
 * Every test builds a throwaway repository in the system temp folder.
 */
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import {
    emitScalar, emitYaml, main, MANIFEST_NAME, parseFrontmatter, validate
} from '../../../.ai/scripts/skills.mjs';

const DESC = 'Builds and checks the example widgets of a test repository, including their fixtures and output. Use when a task changes or adds an example widget.';

let root;
const write = (rel, content) => {
    const file = path.join(root, rel);
    fs.mkdirSync(path.dirname(file), { recursive: true });
    fs.writeFileSync(file, content);
};
const read = (rel) => fs.readFileSync(path.join(root, rel), 'utf8');
const exists = (rel) => fs.existsSync(path.join(root, rel));
const skill = (name, { description = DESC, body = '# Title\n\nBody.\n', extra = '' } = {}) =>
    write(`.ai/skills/${name}/SKILL.md`, `---\nname: ${name}\ndescription: ${JSON.stringify(description)}\n${extra}---\n${body}`);
const evals = (scenarios) => write('.ai/evals/skill-selection.json', JSON.stringify({ scenarios }));
const run = (...args) => {
    const out = []; const err = [];
    const code = main([...args, '--root', root], { log: (m) => out.push(m), error: (m) => err.push(m) });
    return { code, out: out.join('\n'), err: err.join('\n') };
};

/** A valid repository with two skills. */
function baseRepo() {
    write('AGENTS.md', '# Rules\n');
    write('CLAUDE.md', '# Claude\n\n@AGENTS.md\n');
    write('package.json', JSON.stringify({ scripts: { 'test:js': 'vitest run' } }));
    write('docs/guide.md', '# Guide\n');
    skill('alpha-skill', { body: '# Alpha\n\nSee `docs/guide.md` and run `npm run test:js`.\n\n## Related skills\n\n- `beta-skill`\n' });
    skill('beta-skill', { description: 'Reviews the release notes and version numbers of a test repository before a tag is created. Use when preparing a release of the test project.' });
    write('.ai/skills/beta-skill/references/notes.md', '# Notes\n');
    evals([
        { id: 'a', prompt: 'add a widget', expect: ['alpha-skill'], reject: ['beta-skill'] },
        { id: 'b', prompt: 'prepare the release', expect: ['beta-skill'], reject: [] },
        { id: 'none', prompt: 'write a poem', expect: [], reject: ['alpha-skill', 'beta-skill'] }
    ]);
}

beforeEach(() => { root = fs.mkdtempSync(path.join(os.tmpdir(), 'genesis-skills-')); baseRepo(); });
afterEach(() => { fs.rmSync(root, { recursive: true, force: true }); });

describe('frontmatter', () => {
    it('parses plain, quoted and boolean scalars', () => {
        const { data, body, errors } = parseFrontmatter('---\nname: x-y\ndescription: "a: b # c"\nflag: true\nq: \'it\'\'s\'\n---\nBody\n');
        expect(errors).toEqual([]);
        expect(data).toEqual({ name: 'x-y', description: 'a: b # c', flag: true, q: "it's" });
        expect(body).toBe('Body\n');
    });

    it('accepts CRLF files', () => {
        expect(parseFrontmatter('---\r\nname: a\r\n---\r\nB\r\n').data).toEqual({ name: 'a' });
    });

    it('rejects nested YAML, unquoted YAML syntax and missing delimiters', () => {
        expect(parseFrontmatter('---\nmeta:\n  a: b\n---\n').errors.join()).toMatch(/expected `key: value`|empty value/);
        expect(parseFrontmatter('---\ndescription: a: b\n---\n').errors.join()).toMatch(/quote this value/);
        expect(parseFrontmatter('name: a\n').errors.join()).toMatch(/must start/);
        expect(parseFrontmatter('---\nname: a\n').errors.join()).toMatch(/no closing/);
    });

    it('emits scalars that parse back to the same value', () => {
        for (const v of ['plain text', 'a: b', 'true', '123', "it's", '#x', 'ends ', '- dash', true, 7]) {
            const { data, errors } = parseFrontmatter(`---\nk: ${emitScalar(v)}\n---\n`);
            expect(errors).toEqual([]);
            expect(data.k).toEqual(v);
        }
    });

    it('emits nested YAML for Codex metadata', () => {
        expect(emitYaml({ interface: { display_name: 'A: B' }, policy: { allow_implicit_invocation: false } }))
            .toBe('interface:\n  display_name: "A: B"\npolicy:\n  allow_implicit_invocation: false\n');
    });
});

describe('validate', () => {
    const errorsOf = () => validate(root).errors.join('\n');

    it('passes a valid repository', () => {
        expect(validate(root).errors).toEqual([]);
        expect(run('validate').code).toBe(0);
    });

    it('requires the name to match the directory and be unique-format', () => {
        write('.ai/skills/alpha-skill/SKILL.md', `---\nname: other\ndescription: ${JSON.stringify(DESC)}\n---\nx\n`);
        expect(errorsOf()).toMatch(/must match the directory name/);
        fs.mkdirSync(path.join(root, '.ai/skills/Bad_Name'));
        expect(errorsOf()).toMatch(/Bad_Name: missing SKILL.md/);
        expect(errorsOf()).toMatch(/Bad_Name: directory name must be/);
    });

    it('requires a specific description that says when to use the skill', () => {
        skill('alpha-skill', { description: 'Too short. Use when needed.' });
        expect(errorsOf()).toMatch(/too short/);
        skill('alpha-skill', { description: DESC.replace('Use when', 'Applies if') });
        expect(errorsOf()).toMatch(/"Use when/);
        skill('alpha-skill', { description: `${DESC} ${'x'.repeat(1024)}` });
        expect(errorsOf()).toMatch(/exceeds 1024/);
    });

    it('rejects agent-specific keys in the canonical frontmatter', () => {
        skill('alpha-skill', { extra: 'allowed-tools: Bash\n' });
        expect(errorsOf()).toMatch(/`allowed-tools` is not portable/);
    });

    it('checks referenced paths, links, commands and related skills', () => {
        skill('alpha-skill', {
            body: '# A\n\n`docs/missing.md` [x](references/none.md)\n\n```bash\nnpm run nope\nphp bin/absent.php\n```\n\n## Related skills\n\n- `ghost-skill`\n'
        });
        const errors = errorsOf();
        expect(errors).toMatch(/path `docs\/missing.md` does not exist/);
        expect(errors).toMatch(/broken link `references\/none.md`/);
        expect(errors).toMatch(/`npm run nope`: no such script/);
        expect(errors).toMatch(/`bin\/absent.php`, which does not exist/);
        expect(errors).toMatch(/`ghost-skill` is not a skill/);
    });

    it('accepts the generated agent folders before the first sync', () => {
        skill('alpha-skill', { body: '# A\n\nCopies: `.claude/skills/` and `.agents/skills/alpha-skill/SKILL.md`.\n' });
        expect(validate(root).errors).toEqual([]);
    });

    it('ignores placeholders and generated paths', () => {
        skill('alpha-skill', { body: '# A\n\n`docs/<name>.md` `dist/genesis.zip` `tests/.showcase/x` `tests/e2e/artifacts/logs/` `platforms/*/x`\n' });
        expect(validate(root).errors).toEqual([]);
    });

    it('rejects secrets, absolute paths and e-mail addresses', () => {
        skill('alpha-skill', { body: '# A\n\ntoken ghp_abcdefghijklmnopqrstuvwxyz123456\nC:\\Users\\me\\repo\n/home/me/repo\nmail someone@company.com\nok user@example.com\n' });
        const errors = errorsOf();
        expect(errors).toMatch(/credential or token/);
        expect(errors.match(/absolute path/g)).toHaveLength(2);
        expect(errors.match(/e-mail address/g)).toHaveLength(1);
    });

    it('requires evaluation coverage and a negative scenario', () => {
        evals([{ id: 'a', prompt: 'x', expect: ['alpha-skill', 'ghost'], reject: [] }]);
        const errors = errorsOf();
        expect(errors).toMatch(/unknown skill `ghost`/);
        expect(errors).toMatch(/no positive scenario selects `beta-skill`/);
        expect(errors).toMatch(/at least one negative scenario/);
    });

    it('requires CLAUDE.md to import AGENTS.md', () => {
        write('CLAUDE.md', '# Claude only\n');
        expect(errorsOf()).toMatch(/@AGENTS\.md/);
    });

    it('validates provider overlays', () => {
        write('.ai/skills/alpha-skill/providers.json', JSON.stringify({ claude: { frontmatter: { 'argument-hint': '[x]', bogus: 1 } }, codex: { frontmatter: { model: 'x' } }, other: {} }));
        const errors = errorsOf();
        expect(errors).toMatch(/claude\.frontmatter\.bogus/);
        expect(errors).toMatch(/codex\.frontmatter\.model/);
        expect(errors).toMatch(/unknown provider `other`/);
        expect(errors).not.toMatch(/argument-hint/);
    });

    it('warns about descriptions that overlap', () => {
        skill('beta-skill');
        expect(validate(root).warnings.join()).toMatch(/alpha-skill and beta-skill overlap/);
    });

    it('fails the CLI with exit code 1 on errors', () => {
        skill('alpha-skill', { description: 'short' });
        expect(run('validate').code).toBe(1);
        expect(run('sync').code).toBe(1);
        expect(exists('.claude/skills')).toBe(false);
    });
});

describe('sync and check', () => {
    it('generates both agent folders with a generated-file notice and a manifest', () => {
        expect(run('check').code).toBe(1);
        expect(run('sync').code).toBe(0);
        for (const dir of ['.claude/skills', '.agents/skills']) {
            expect(read(`${dir}/alpha-skill/SKILL.md`)).toMatch(/^---\nname: alpha-skill\ndescription: .*\n---\n<!-- Generated from \.ai\/skills\/alpha-skill\/SKILL\.md/);
            expect(read(`${dir}/beta-skill/references/notes.md`)).toBe('# Notes\n');
            expect(Object.keys(JSON.parse(read(`${dir}/${MANIFEST_NAME}`)).files)).toEqual([
                'alpha-skill/SKILL.md', 'beta-skill/SKILL.md', 'beta-skill/references/notes.md'
            ]);
        }
        expect(run('check').code).toBe(0);
    });

    it('applies provider overlays only to their provider', () => {
        write('.ai/skills/alpha-skill/providers.json', JSON.stringify({
            claude: { frontmatter: { 'argument-hint': '[ref]' } },
            codex: { openai: { policy: { allow_implicit_invocation: false } } }
        }));
        expect(run('sync').code).toBe(0);
        expect(read('.claude/skills/alpha-skill/SKILL.md')).toMatch(/\nargument-hint: "\[ref\]"\n/);
        expect(read('.agents/skills/alpha-skill/SKILL.md')).not.toMatch(/argument-hint/);
        expect(read('.agents/skills/alpha-skill/agents/openai.yaml')).toMatch(/policy:\n {2}allow_implicit_invocation: false\n/);
        expect(exists('.claude/skills/alpha-skill/agents')).toBe(false);
        expect(exists('.claude/skills/alpha-skill/providers.json')).toBe(false);
    });

    it('reports outdated copies after a canonical change and updates them', () => {
        run('sync');
        skill('alpha-skill', { body: '# Changed\n' });
        const check = run('check');
        expect(check.code).toBe(1);
        expect(check.out).toMatch(/outdated\s+\.claude\/skills\/alpha-skill\/SKILL\.md/);
        expect(run('sync').code).toBe(0);
        expect(read('.agents/skills/alpha-skill/SKILL.md')).toMatch(/# Changed/);
    });

    it('detects hand edits and refuses to overwrite them without --force', () => {
        run('sync');
        write('.claude/skills/alpha-skill/SKILL.md', 'edited by hand\n');
        expect(run('check').out).toMatch(/modified\s+\.claude\/skills\/alpha-skill\/SKILL\.md/);
        expect(run('sync').code).toBe(2);
        expect(read('.claude/skills/alpha-skill/SKILL.md')).toBe('edited by hand\n');
        expect(run('sync', '--force').code).toBe(0);
        expect(read('.claude/skills/alpha-skill/SKILL.md')).toMatch(/^---\nname: alpha-skill/);
    });

    it('treats CRLF checkouts of generated files as up to date', () => {
        run('sync');
        const rel = '.agents/skills/alpha-skill/SKILL.md';
        write(rel, read(rel).replace(/\n/g, '\r\n'));
        expect(run('check').code).toBe(0);
    });

    it('removes the copies of a deleted skill', () => {
        run('sync');
        fs.rmSync(path.join(root, '.ai/skills/beta-skill'), { recursive: true });
        skill('alpha-skill');
        evals([{ id: 'a', prompt: 'x', expect: ['alpha-skill'], reject: [] }, { id: 'n', prompt: 'y', expect: [], reject: [] }]);
        expect(run('check').out).toMatch(/stale\s+\.claude\/skills\/beta-skill\/SKILL\.md/);
        expect(run('sync').code).toBe(0);
        expect(exists('.claude/skills/beta-skill')).toBe(false);
        expect(exists('.agents/skills/beta-skill')).toBe(false);
    });

    it('preserves skills and settings it did not generate', () => {
        write('.claude/skills/personal-skill/SKILL.md', 'mine\n');
        write('.claude/settings.json', '{}\n');
        expect(run('sync').code).toBe(0);
        expect(read('.claude/skills/personal-skill/SKILL.md')).toBe('mine\n');
        expect(read('.claude/settings.json')).toBe('{}\n');
        expect(run('check').out).toMatch(/preserved: personal-skill/);
    });

    it('refuses to take over a same-named skill it did not generate', () => {
        write('.agents/skills/alpha-skill/SKILL.md', 'someone else\n');
        const result = run('sync');
        expect(result.code).toBe(2);
        expect(result.err).toMatch(/conflict\s+\.agents\/skills\/alpha-skill\//);
        expect(read('.agents/skills/alpha-skill/SKILL.md')).toBe('someone else\n');
    });

    it('reports unknown files inside generated skill folders', () => {
        run('sync');
        write('.claude/skills/alpha-skill/extra.md', 'x\n');
        expect(run('check').out).toMatch(/unexpected\s+\.claude\/skills\/alpha-skill\/extra\.md/);
        expect(run('sync').code).toBe(2);
        expect(exists('.claude/skills/alpha-skill/extra.md')).toBe(true);
    });

    it('writes nothing on --dry-run', () => {
        const result = run('sync', '--dry-run');
        expect(result.code).toBe(0);
        expect(result.out).toMatch(/would change/);
        expect(exists('.claude/skills')).toBe(false);
    });

    it('returns 2 for usage errors', () => {
        expect(run('bogus').code).toBe(2);
        expect(run('check', 'extra').code).toBe(2);
        expect(main([], { log: () => {}, error: () => {} })).toBe(2);
    });
});
