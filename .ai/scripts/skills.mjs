#!/usr/bin/env node
/**
 * Genesis AI skill library: validation and synchronisation.
 *
 * The canonical skills live in .ai/skills/<name>/. This tool validates them and generates the
 * agent-discoverable copies for Claude Code (.claude/skills/) and Codex (.agents/skills/).
 *
 *   node .ai/scripts/skills.mjs validate          validate the canonical skills and evaluation scenarios
 *   node .ai/scripts/skills.mjs check             validate, then report drift in the generated copies (CI)
 *   node .ai/scripts/skills.mjs sync [--dry-run]  regenerate the copies (refuses to overwrite hand edits)
 *   node .ai/scripts/skills.mjs sync --force      regenerate, overwriting hand-edited generated files
 *   node .ai/scripts/skills.mjs list              list the canonical skills
 *
 * Options: --root <dir> (repository root, default: two levels above this file), --quiet.
 * Exit codes: 0 success, 1 validation errors or drift, 2 usage error or a sync conflict.
 *
 * No dependencies beyond Node.js (>= 20). Works the same on Windows, Linux and macOS: generated files
 * are plain copies (no symbolic links), and text is compared with line endings normalised to LF.
 */
import { createHash } from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

export const GENERATOR = '.ai/scripts/skills.mjs';
export const CANONICAL_DIR = '.ai/skills';
export const EVALS_FILE = '.ai/evals/skill-selection.json';
export const MANIFEST_NAME = '.genesis-skills.json';
export const PROVIDER_FILE = 'providers.json';

/** Generated copies. `frontmatter` lists the extra SKILL.md keys a provider overlay may add. */
export const TARGETS = {
    claude: {
        dir: '.claude/skills',
        label: 'Claude Code',
        frontmatter: new Set([
            'when_to_use', 'argument-hint', 'disable-model-invocation', 'user-invocable', 'allowed-tools',
            'model', 'effort', 'context', 'agent', 'paths'
        ])
    },
    codex: {
        dir: '.agents/skills',
        label: 'Codex',
        frontmatter: new Set()
    }
};

const CANONICAL_KEYS = new Set(['name', 'description', 'license', 'compatibility']);
const NAME_RE = /^[a-z0-9]+(?:-[a-z0-9]+)*$/;
const MAX_SKILL_LINES = 500;
const DESCRIPTION_MIN = 120;
const DESCRIPTION_MAX = 1024;
const OVERLAP_WARN = 0.6;
const TEXT_EXT = new Set(['.md', '.txt', '.json', '.yaml', '.yml', '.mjs', '.js', '.cjs', '.ts', '.php', '.sh', '.twig', '.scss', '.css', '.html', '.xml', '.csv']);

/** Top-level repository paths that a backticked path in a skill may start with (checked for existence). */
const REPO_PATH_RE = /^(?:\.ai|\.claude|\.agents|\.github|src|platforms|engines|themes|assets|tests|docs|bin|tools|docker)\/[^\s`]*$/;
/** Root files a skill may name; checked for existence when named. */
const ROOT_FILE_RE = /^(?:[A-Z][A-Z_-]*\.md|AGENTS\.md|CLAUDE\.md|VERSION|composer\.(?:json|lock)|package(?:-lock)?\.json|yarn\.lock|gulpfile\.js|hebe\.json|vitest\.config\.mjs|php(?:cs|stan|unit)[\w.]*\.(?:dist|xml))$/;
/** Paths that are generated, ignored or installed, so they need not exist in a clean checkout. */
const NON_TRACKED_PREFIXES = ['dist/', 'coverage/', 'tests/.showcase', 'tests/.sites', 'tests/integration/.sites',
    'bin/build/', 'bin/builder/tmp', 'bin/builder/package', 'bin/tester/', 'local-notes/', 'tests/e2e/artifacts'];

const SECRET_RES = [
    /\bgh[pousr]_[A-Za-z0-9]{20,}/, /\bgithub_pat_[A-Za-z0-9_]{20,}/, /\bsk-[A-Za-z0-9_-]{20,}/, /\bAKIA[0-9A-Z]{16}\b/,
    /-----BEGIN [A-Z ]*PRIVATE KEY-----/, /\bxox[abpr]-[A-Za-z0-9-]{10,}/
];
const ABSOLUTE_PATH_RES = [/(?<![\w/])[A-Za-z]:[\\/](?![\\/])/, /(?<![\w.])\/(?:Users|home)\/[A-Za-z]/, /\\Users\\/];
const EMAIL_RE = /\b[A-Za-z0-9._%+-]+@(?!example\.(?:com|org|net)\b)[A-Za-z0-9.-]+\.[A-Za-z]{2,}\b/;

// ---------------------------------------------------------------------------------------------
// Small helpers
// ---------------------------------------------------------------------------------------------

export const toPosix = (p) => p.split(path.sep).join('/');
export const normalizeText = (s) => s.replace(/\r\n?/g, '\n');
/** Locale-independent ordering, so generated manifests are identical on every machine. */
export const byCodePoint = (a, b) => (a < b ? -1 : a > b ? 1 : 0);
const isText = (file) => TEXT_EXT.has(path.extname(file).toLowerCase()) || path.basename(file) === 'SKILL.md';

/** Content used for comparison and hashing: text with LF line endings, binary as is. */
export function comparable(file, buffer) {
    return isText(file) ? Buffer.from(normalizeText(buffer.toString('utf8')), 'utf8') : buffer;
}
export const sha256 = (buffer) => createHash('sha256').update(buffer).digest('hex');

function walk(dir, base = dir) {
    const out = [];
    if (!fs.existsSync(dir)) return out;
    for (const entry of fs.readdirSync(dir, { withFileTypes: true }).sort((a, b) => byCodePoint(a.name, b.name))) {
        const full = path.join(dir, entry.name);
        if (entry.isDirectory()) out.push(...walk(full, base));
        else if (entry.isFile()) out.push(toPosix(path.relative(base, full)));
    }
    return out;
}

// ---------------------------------------------------------------------------------------------
// Frontmatter: a deliberately small, strict subset of YAML (one `key: scalar` per line)
// ---------------------------------------------------------------------------------------------

/** Parses `---` frontmatter. Returns { data, body, errors }. */
export function parseFrontmatter(text) {
    const src = normalizeText(text);
    const errors = [];
    if (!src.startsWith('---\n')) return { data: null, body: src, errors: ['SKILL.md must start with a `---` frontmatter line'] };
    const end = src.indexOf('\n---\n', 3);
    if (end === -1) return { data: null, body: src, errors: ['frontmatter has no closing `---` line'] };
    const data = {};
    src.slice(4, end).split('\n').forEach((line, i) => {
        if (!line.trim() || line.trimStart().startsWith('#')) return;
        const m = /^([A-Za-z][\w-]*):(?: (.*))?$/.exec(line);
        if (!m) { errors.push(`frontmatter line ${i + 2}: expected \`key: value\` (nested YAML is not supported here)`); return; }
        const [, key, raw = ''] = m;
        if (key in data) errors.push(`frontmatter: duplicate key \`${key}\``);
        const value = parseScalar(raw.trim());
        if (value instanceof Error) errors.push(`frontmatter \`${key}\`: ${value.message}`);
        else data[key] = value;
    });
    return { data, body: src.slice(end + 5), errors };
}

function parseScalar(raw) {
    if (raw === '') return new Error('empty value');
    if (raw.startsWith('"')) {
        try { return JSON.parse(raw); } catch { return new Error('invalid double-quoted string'); }
    }
    if (raw.startsWith("'")) {
        if (!/^'(?:[^']|'')*'$/.test(raw)) return new Error('invalid single-quoted string');
        return raw.slice(1, -1).replace(/''/g, "'");
    }
    if (raw === 'true') return true;
    if (raw === 'false') return false;
    if (/^-?\d+(?:\.\d+)?$/.test(raw)) return Number(raw);
    if (/^[[{>|&*!%@`]/.test(raw) || /: |\s#/.test(raw)) {
        return new Error('quote this value (it contains YAML syntax: `: `, ` #`, or a leading indicator character)');
    }
    return raw;
}

/** Emits a YAML scalar: plain when unambiguous, otherwise a JSON (= YAML double-quoted) string. */
export function emitScalar(value) {
    if (typeof value === 'boolean' || typeof value === 'number') return String(value);
    const s = String(value);
    const plain = s !== '' && !/^[\s[\]{}>|&*!%@`'"#,?:-]/.test(s) && !/: |\s#|\s$/.test(s)
        && !/^(?:true|false|null|yes|no|on|off|~|-?\d[\d.]*)$/i.test(s) && !/[\n\t\\]/.test(s);
    return plain ? s : JSON.stringify(s);
}

/** Emits nested maps / arrays of scalars as block YAML (used for Codex agents/openai.yaml). */
export function emitYaml(value, indent = 0) {
    const pad = ' '.repeat(indent);
    if (Array.isArray(value)) {
        return value.map((item) => (item !== null && typeof item === 'object'
            ? `${pad}-\n${emitYaml(item, indent + 2)}`
            : `${pad}- ${emitScalar(item)}\n`)).join('');
    }
    return Object.entries(value).map(([k, v]) => (v !== null && typeof v === 'object'
        ? `${pad}${k}:\n${emitYaml(v, indent + 2)}`
        : `${pad}${k}: ${emitScalar(v)}\n`)).join('');
}

// ---------------------------------------------------------------------------------------------
// Loading canonical skills
// ---------------------------------------------------------------------------------------------

export function loadSkills(root) {
    const dir = path.join(root, CANONICAL_DIR);
    if (!fs.existsSync(dir)) return [];
    return fs.readdirSync(dir, { withFileTypes: true })
        .filter((e) => e.isDirectory())
        .map((e) => e.name)
        .sort()
        .map((name) => {
            const skillDir = path.join(dir, name);
            const skillFile = path.join(skillDir, 'SKILL.md');
            const exists = fs.existsSync(skillFile);
            const text = exists ? fs.readFileSync(skillFile, 'utf8') : '';
            const fm = exists ? parseFrontmatter(text) : { data: null, body: '', errors: ['missing SKILL.md'] };
            let providers = {};
            const providerErrors = [];
            const providerFile = path.join(skillDir, PROVIDER_FILE);
            if (fs.existsSync(providerFile)) {
                try { providers = JSON.parse(fs.readFileSync(providerFile, 'utf8')); } catch (e) { providerErrors.push(`${PROVIDER_FILE}: invalid JSON (${e.message})`); }
            }
            const files = walk(skillDir).filter((f) => f !== PROVIDER_FILE);
            return { dirName: name, dir: skillDir, text: normalizeText(text), ...fm, errors: [...fm.errors, ...providerErrors], providers, files };
        });
}

// ---------------------------------------------------------------------------------------------
// Validation
// ---------------------------------------------------------------------------------------------

function words(s) {
    const stop = new Set(['the', 'a', 'an', 'and', 'or', 'of', 'to', 'in', 'for', 'when', 'use', 'with', 'genesis', 'on', 'is', 'it', 'its', 'this', 'that', 'not', 'any', 'how', 'by', 'as', 'be', 'are', 'from', 'into']);
    return new Set(s.toLowerCase().match(/[a-z0-9]+/g)?.filter((w) => w.length > 2 && !stop.has(w)) ?? []);
}
export function jaccard(a, b) {
    const A = words(a); const B = words(b);
    const inter = [...A].filter((w) => B.has(w)).length;
    return inter / (A.size + B.size - inter || 1);
}

/** Code spans and fenced code lines of a Markdown text, with their line numbers. */
function codeFragments(md) {
    const out = [];
    let fenced = false;
    md.split('\n').forEach((line, i) => {
        if (/^\s*(```|~~~)/.test(line)) { fenced = !fenced; return; }
        if (fenced) { out.push({ text: line, line: i + 1, block: true }); return; }
        for (const m of line.matchAll(/`([^`\n]+)`/g)) out.push({ text: m[1], line: i + 1, block: false });
    });
    return out;
}

function hasPlaceholder(s) { return /[<>{}$*]|\.\.\.|…|\bNN\b|\bXX\b/.test(s); }

function existsInRepo(root, rel) {
    const clean = rel.replace(/[),.;:]+$/, '').replace(/:\d+(?:-\d+)?$/, '').replace(/#.*$/, '').replace(/\/$/, '');
    if (NON_TRACKED_PREFIXES.some((p) => clean === p.replace(/\/$/, '') || clean.startsWith(p))) return true;
    if (/(^|\/)(node_modules|vendor)(\/|$)/.test(clean)) return true;
    // The generated agent folders are produced by sync, so they are valid before the first sync.
    if (Object.values(TARGETS).some(({ dir }) => dir === clean || dir.startsWith(`${clean}/`) || clean.startsWith(`${dir}/`))) return true;
    return fs.existsSync(path.join(root, clean));
}

function readJson(file) { try { return JSON.parse(fs.readFileSync(file, 'utf8')); } catch { return null; } }

/** Checks `npm run x`, `npm --prefix dir run x`, `php|node <script>` references inside code. */
function checkCommand(root, text, report) {
    for (const m of text.matchAll(/\bnpm\s+(?:--prefix\s+(\S+)\s+)?run\s+([\w:.-]+)/g)) {
        const dir = m[1] ?? '.';
        if (hasPlaceholder(dir) || hasPlaceholder(m[2])) continue;
        const pkg = readJson(path.join(root, dir, 'package.json'));
        if (!pkg) report(`\`npm run ${m[2]}\`: no package.json in \`${dir}\``);
        else if (!pkg.scripts?.[m[2]]) report(`\`npm run ${m[2]}\`: no such script in ${toPosix(path.join(dir, 'package.json'))}`);
    }
    for (const m of text.matchAll(/(?:^|[\s;&|(])(?:php|node)\s+((?:-[\w=-]+\s+)*)([^\s;&|)]+)/g)) {
        const script = m[2];
        if (hasPlaceholder(script) || script.startsWith('-') || !/[/.]/.test(script)) continue;
        if (!existsInRepo(root, script)) report(`command runs \`${script}\`, which does not exist`);
    }
    for (const m of text.matchAll(/(?:^|[\s;&|(])((?:bin|tools)\/[^\s;&|)`]+)/g)) {
        if (!hasPlaceholder(m[1]) && !existsInRepo(root, m[1])) report(`command runs \`${m[1]}\`, which does not exist`);
    }
}

/**
 * Validates canonical skills (and evaluation scenarios when present).
 * Returns { errors: string[], warnings: string[], skills }.
 */
export function validate(root) {
    const errors = [];
    const warnings = [];
    const skills = loadSkills(root);
    if (skills.length === 0) errors.push(`no skills found in ${CANONICAL_DIR}/`);
    const names = new Set(skills.map((s) => s.dirName));
    const seen = new Map();

    for (const skill of skills) {
        const where = `${CANONICAL_DIR}/${skill.dirName}`;
        const err = (msg) => errors.push(`${where}: ${msg}`);
        skill.errors.forEach(err);
        if (!NAME_RE.test(skill.dirName) || skill.dirName.length > 64) {
            err('directory name must be 1-64 lowercase letters, digits and single hyphens');
        }
        if (!skill.data) continue;
        const { name, description } = skill.data;
        for (const key of Object.keys(skill.data)) {
            if (!CANONICAL_KEYS.has(key)) err(`frontmatter key \`${key}\` is not portable; put agent-specific keys in ${PROVIDER_FILE}`);
        }
        if (typeof name !== 'string') err('frontmatter `name` is required');
        else {
            if (name !== skill.dirName) err(`\`name\` (${name}) must match the directory name`);
            if (seen.has(name)) err(`duplicate skill name \`${name}\` (also ${seen.get(name)})`);
            seen.set(name, where);
        }
        if (typeof description !== 'string') err('frontmatter `description` is required');
        else {
            if (description.length < DESCRIPTION_MIN) err(`description is too short to select on (${description.length} < ${DESCRIPTION_MIN} characters)`);
            if (description.length > DESCRIPTION_MAX) err(`description exceeds ${DESCRIPTION_MAX} characters (${description.length})`);
            if (!/\bUse (?:it |this skill )?when\b/i.test(description)) err('description must say when to use the skill ("Use when ...")');
            if (/[<>]/.test(description)) err('description must not contain angle brackets');
        }
        const lineCount = skill.text.split('\n').length;
        if (lineCount > MAX_SKILL_LINES) err(`SKILL.md has ${lineCount} lines (limit ${MAX_SKILL_LINES}); move detail into references/`);

        // Provider overlays
        for (const [provider, overlay] of Object.entries(skill.providers)) {
            const target = TARGETS[provider];
            if (!target) { err(`${PROVIDER_FILE}: unknown provider \`${provider}\` (expected ${Object.keys(TARGETS).join(', ')})`); continue; }
            for (const key of Object.keys(overlay)) {
                if (!['frontmatter', 'openai'].includes(key) || (key === 'openai' && provider !== 'codex')) err(`${PROVIDER_FILE}: \`${provider}.${key}\` is not supported`);
            }
            for (const [key, value] of Object.entries(overlay.frontmatter ?? {})) {
                if (!target.frontmatter.has(key)) err(`${PROVIDER_FILE}: \`${provider}.frontmatter.${key}\` is not an allowed ${target.label} key`);
                if (value === null || typeof value === 'object') err(`${PROVIDER_FILE}: \`${provider}.frontmatter.${key}\` must be a scalar`);
            }
            if (overlay.openai !== undefined && (overlay.openai === null || typeof overlay.openai !== 'object' || Array.isArray(overlay.openai))) {
                err(`${PROVIDER_FILE}: \`codex.openai\` must be an object`);
            }
        }

        // Content checks over every text file of the skill
        for (const rel of skill.files) {
            const file = path.join(skill.dir, rel);
            if (!isText(rel)) continue;
            const content = normalizeText(fs.readFileSync(file, 'utf8'));
            const at = (line) => `${rel}:${line}`;
            content.split('\n').forEach((line, i) => {
                if (SECRET_RES.some((re) => re.test(line))) err(`${at(i + 1)}: looks like a credential or token`);
                if (ABSOLUTE_PATH_RES.some((re) => re.test(line))) err(`${at(i + 1)}: machine-specific absolute path`);
                if (EMAIL_RE.test(line)) err(`${at(i + 1)}: e-mail address (personal information does not belong in skills)`);
            });
            if (path.extname(rel) !== '.md') continue;
            // Relative Markdown links must resolve inside the repository.
            content.split('\n').forEach((line, i) => {
                for (const m of line.matchAll(/\]\(([^)\s]+)\)/g)) {
                    const target = m[1].replace(/#.*$/, '');
                    if (!target || /^[a-z]+:/i.test(target)) continue;
                    if (!fs.existsSync(path.resolve(path.dirname(file), target))) err(`${at(i + 1)}: broken link \`${m[1]}\``);
                }
            });
            for (const frag of codeFragments(content)) {
                const report = (msg) => err(`${at(frag.line)}: ${msg}`);
                checkCommand(root, frag.text, report);
                if (frag.block) continue;
                const token = frag.text.trim();
                if (hasPlaceholder(token) || /\s/.test(token)) continue;
                if ((REPO_PATH_RE.test(token) || ROOT_FILE_RE.test(token)) && !existsInRepo(root, token)) {
                    report(`path \`${token}\` does not exist in the repository`);
                }
            }
            // Related skills: every backticked name in a "Related skills" section must be a skill.
            const related = /^## Related skills\s*\n([\s\S]*?)(?=^## |(?![\s\S]))/m.exec(content);
            if (rel === 'SKILL.md' && related) {
                for (const m of related[1].matchAll(/`([a-z0-9-]+)`/g)) {
                    if (!names.has(m[1])) err(`Related skills: \`${m[1]}\` is not a skill`);
                    if (m[1] === skill.dirName) err('Related skills: a skill must not list itself');
                }
            }
        }
    }

    // Descriptions that read alike make selection ambiguous.
    const described = skills.filter((s) => typeof s.data?.description === 'string');
    for (let i = 0; i < described.length; i++) {
        for (let j = i + 1; j < described.length; j++) {
            const score = jaccard(described[i].data.description, described[j].data.description);
            if (score >= OVERLAP_WARN) {
                warnings.push(`descriptions of ${described[i].dirName} and ${described[j].dirName} overlap (${score.toFixed(2)}); make their scopes distinct`);
            }
        }
    }

    validateEvals(root, names, errors);
    validateAgentFiles(root, errors);
    return { errors, warnings, skills };
}

/** Evaluation scenarios: expected/rejected skills must exist, and every skill needs a positive scenario. */
export function validateEvals(root, names, errors) {
    const file = path.join(root, EVALS_FILE);
    if (!fs.existsSync(file)) { errors.push(`${EVALS_FILE}: missing (every skill needs a selection scenario)`); return; }
    const data = readJson(file);
    if (!data || !Array.isArray(data.scenarios)) { errors.push(`${EVALS_FILE}: expected { "scenarios": [...] }`); return; }
    const covered = new Set();
    const ids = new Set();
    let negatives = 0;
    data.scenarios.forEach((s, i) => {
        const where = `${EVALS_FILE} scenario ${s?.id ?? i}`;
        if (!s || typeof s.id !== 'string' || typeof s.prompt !== 'string' || !Array.isArray(s.expect) || !Array.isArray(s.reject)) {
            errors.push(`${where}: needs string id and prompt, and expect/reject arrays`); return;
        }
        if (ids.has(s.id)) errors.push(`${where}: duplicate id`);
        ids.add(s.id);
        if (s.expect.length === 0) negatives++;
        for (const n of [...s.expect, ...s.reject]) if (!names.has(n)) errors.push(`${where}: unknown skill \`${n}\``);
        for (const n of s.expect) { covered.add(n); if (s.reject.includes(n)) errors.push(`${where}: \`${n}\` is both expected and rejected`); }
    });
    for (const n of names) if (!covered.has(n)) errors.push(`${EVALS_FILE}: no positive scenario selects \`${n}\``);
    if (negatives === 0) errors.push(`${EVALS_FILE}: add at least one negative scenario (a prompt that should select no skill)`);
}

/** CLAUDE.md must import AGENTS.md so both agents share one set of rules. */
function validateAgentFiles(root, errors) {
    const agents = path.join(root, 'AGENTS.md');
    const claude = path.join(root, 'CLAUDE.md');
    if (!fs.existsSync(agents)) { errors.push('AGENTS.md: missing'); return; }
    if (!fs.existsSync(claude)) { errors.push('CLAUDE.md: missing'); return; }
    if (!/^@AGENTS\.md\s*$/m.test(fs.readFileSync(claude, 'utf8'))) errors.push('CLAUDE.md: must import the shared rules with an `@AGENTS.md` line');
}

// ---------------------------------------------------------------------------------------------
// Generation
// ---------------------------------------------------------------------------------------------

/** The files a target should contain: Map<"skill/rel", Buffer>. */
export function expectedFiles(skills, providerKey) {
    const target = TARGETS[providerKey];
    const out = new Map();
    for (const skill of skills) {
        const overlay = skill.providers[providerKey] ?? {};
        for (const rel of skill.files) {
            const key = `${skill.dirName}/${rel}`;
            if (rel !== 'SKILL.md') { out.set(key, comparable(rel, fs.readFileSync(path.join(skill.dir, rel)))); continue; }
            const data = { ...skill.data };
            for (const [k, v] of Object.entries(overlay.frontmatter ?? {})) if (target.frontmatter.has(k)) data[k] = v;
            const header = Object.entries(data).map(([k, v]) => `${k}: ${emitScalar(v)}\n`).join('');
            const notice = `<!-- Generated from ${CANONICAL_DIR}/${skill.dirName}/SKILL.md by ${GENERATOR}. `
                + 'Edit the canonical file, then run `npm run skills:sync`. -->\n';
            out.set(key, Buffer.from(`---\n${header}---\n${notice}${skill.body}`, 'utf8'));
        }
        if (providerKey === 'codex' && overlay.openai) {
            out.set(`${skill.dirName}/agents/openai.yaml`, Buffer.from(`# Generated by ${GENERATOR} from ${CANONICAL_DIR}/${skill.dirName}/${PROVIDER_FILE}\n${emitYaml(overlay.openai)}`, 'utf8'));
        }
    }
    return out;
}

function readManifest(targetDir) {
    const data = readJson(path.join(targetDir, MANIFEST_NAME));
    return data && typeof data.files === 'object' ? data : { files: {} };
}

/**
 * Compares a target with what the canonical skills produce.
 * Returns the planned actions and problems; nothing is written.
 */
export function plan(root, skills, providerKey) {
    const target = TARGETS[providerKey];
    const targetDir = path.join(root, target.dir);
    const expected = expectedFiles(skills, providerKey);
    const manifest = readManifest(targetDir);
    const managedSkills = new Set([...Object.keys(manifest.files), ...expected.keys()].map((k) => k.split('/')[0]));
    const result = { provider: providerKey, targetDir: target.dir, write: [], remove: [], missing: [], outdated: [], modified: [], unexpected: [], conflicts: [], preserved: [], expected, manifestStale: false };

    // A same-named skill folder that this tool never generated belongs to someone else: never touch it.
    const recordedSkills = new Set(Object.keys(manifest.files).map((k) => k.split('/')[0]));
    for (const skill of new Set([...expected.keys()].map((k) => k.split('/')[0]))) {
        if (!recordedSkills.has(skill) && fs.existsSync(path.join(targetDir, skill))) result.conflicts.push(skill);
    }
    for (const [key, content] of expected) {
        const file = path.join(targetDir, key);
        if (result.conflicts.includes(key.split('/')[0])) continue;
        if (!fs.existsSync(file)) { result.missing.push(key); result.write.push(key); continue; }
        const actual = comparable(key, fs.readFileSync(file));
        if (actual.equals(content)) continue;
        const recorded = manifest.files[key];
        if (recorded && sha256(actual) === recorded) result.outdated.push(key);
        else result.modified.push(key);
        result.write.push(key);
    }
    // Files that are no longer generated.
    for (const [key, hash] of Object.entries(manifest.files)) {
        if (expected.has(key)) continue;
        const file = path.join(targetDir, key);
        if (!fs.existsSync(file)) continue;
        if (sha256(comparable(key, fs.readFileSync(file))) === hash) result.remove.push(key);
        else result.modified.push(key);
    }
    // Unknown files inside managed skill folders, and skills that are not ours (preserved).
    if (fs.existsSync(targetDir)) {
        for (const entry of fs.readdirSync(targetDir, { withFileTypes: true })) {
            if (!entry.isDirectory()) continue;
            if (!managedSkills.has(entry.name)) { result.preserved.push(entry.name); continue; }
            if (result.conflicts.includes(entry.name)) continue;
            for (const rel of walk(path.join(targetDir, entry.name))) {
                const key = `${entry.name}/${rel}`;
                if (!expected.has(key) && !(key in manifest.files)) result.unexpected.push(key);
            }
        }
    }
    const wanted = Object.fromEntries([...expected].map(([k, v]) => [k, sha256(v)]).sort(([a], [b]) => byCodePoint(a, b)));
    result.manifest = { generator: GENERATOR, source: CANONICAL_DIR, files: wanted };
    result.manifestStale = JSON.stringify(manifest.files) !== JSON.stringify(wanted);
    return result;
}

export function isClean(p) {
    return !p.write.length && !p.remove.length && !p.modified.length && !p.unexpected.length && !p.conflicts.length && !p.manifestStale;
}

/** Applies a plan. Refuses (returns false) on conflicts, unexpected files, or hand edits without force. */
export function apply(root, p, { force = false } = {}) {
    if (p.conflicts.length || p.unexpected.length || (p.modified.length && !force)) return false;
    const targetDir = path.join(root, p.targetDir);
    for (const key of p.write) {
        const file = path.join(targetDir, key);
        fs.mkdirSync(path.dirname(file), { recursive: true });
        fs.writeFileSync(file, p.expected.get(key));
    }
    for (const key of [...p.remove, ...(force ? p.modified.filter((k) => !p.expected.has(k)) : [])]) {
        const file = path.join(targetDir, key);
        fs.rmSync(file, { force: true });
        // Remove folders left empty, up to the target root.
        let dir = path.dirname(file);
        while (dir.startsWith(targetDir) && dir !== targetDir && fs.existsSync(dir) && fs.readdirSync(dir).length === 0) {
            fs.rmdirSync(dir); dir = path.dirname(dir);
        }
    }
    fs.mkdirSync(targetDir, { recursive: true });
    fs.writeFileSync(path.join(targetDir, MANIFEST_NAME), `${JSON.stringify(p.manifest, null, 2)}\n`);
    return true;
}

// ---------------------------------------------------------------------------------------------
// CLI
// ---------------------------------------------------------------------------------------------

function describePlan(p, log) {
    const t = TARGETS[p.provider];
    const list = (label, items) => items.forEach((k) => log(`  ${label.padEnd(10)} ${t.dir}/${k}`));
    list('missing', p.missing);
    list('outdated', p.outdated);
    list('modified', p.modified.map((k) => `${k}  (edited by hand: edit ${CANONICAL_DIR} instead, or sync --force)`));
    list('stale', p.remove);
    list('unexpected', p.unexpected.map((k) => `${k}  (not generated: move it to ${CANONICAL_DIR}/${k} or delete it)`));
    p.conflicts.forEach((s) => log(`  conflict   ${t.dir}/${s}/ exists but was not generated by this tool; rename the canonical skill or remove the folder`));
    if (p.manifestStale && !p.write.length && !p.remove.length) log(`  manifest   ${t.dir}/${MANIFEST_NAME} is out of date`);
}

export function main(argv, { log = console.log, error = console.error } = {}) {
    const args = [...argv];
    const take = (flag) => { const i = args.indexOf(flag); if (i === -1) return false; args.splice(i, 1); return true; };
    const value = (flag) => { const i = args.indexOf(flag); if (i === -1) return null; const v = args[i + 1]; args.splice(i, 2); return v; };
    const rootArg = value('--root');
    const root = path.resolve(rootArg ?? path.join(path.dirname(fileURLToPath(import.meta.url)), '..', '..'));
    const dryRun = take('--dry-run');
    const force = take('--force');
    const quiet = take('--quiet');
    const info = quiet ? () => {} : log;
    const [command, ...rest] = args;
    if (rest.length) { error(`Unknown arguments: ${rest.join(' ')}`); return 2; }

    if (!command || command === 'help' || command === '--help') {
        log('Usage: node .ai/scripts/skills.mjs <validate|check|sync|list> [--dry-run] [--force] [--root <dir>] [--quiet]');
        return command ? 0 : 2;
    }
    if (!['validate', 'check', 'sync', 'list'].includes(command)) { error(`Unknown command: ${command}`); return 2; }

    const { errors, warnings, skills } = validate(root);
    if (command === 'list') {
        skills.forEach((s) => log(`${s.dirName.padEnd(36)} ${(s.data?.description ?? '').slice(0, 100)}`));
        return 0;
    }
    warnings.forEach((w) => info(`warning: ${w}`));
    if (errors.length) {
        errors.forEach((e) => error(`error: ${e}`));
        error(`${errors.length} validation error(s) in ${skills.length} skill(s).`);
        return 1;
    }
    info(`Validated ${skills.length} skills.`);
    if (command === 'validate') return 0;

    let status = 0;
    for (const key of Object.keys(TARGETS)) {
        const p = plan(root, skills, key);
        const t = TARGETS[key];
        if (isClean(p)) { info(`${t.label}: ${t.dir} is up to date${p.preserved.length ? ` (preserved: ${p.preserved.join(', ')})` : ''}.`); continue; }
        if (command === 'check' || dryRun) {
            info(`${t.label}: ${t.dir} ${command === 'check' ? 'is out of date' : 'would change'}:`);
            describePlan(p, info);
            if (command === 'check' || p.conflicts.length || p.unexpected.length || (p.modified.length && !force)) status = Math.max(status, 1);
            continue;
        }
        if (!apply(root, p, { force })) {
            error(`${t.label}: not synchronised:`);
            describePlan(p, error);
            status = 2;
            continue;
        }
        info(`${t.label}: wrote ${p.write.length}, removed ${p.remove.length} file(s) in ${t.dir}.`);
    }
    if (command === 'check' && status) error(`Run \`npm run skills:sync\` (edit ${CANONICAL_DIR}, never the generated copies).`);
    return status;
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    process.exitCode = main(process.argv.slice(2));
}
