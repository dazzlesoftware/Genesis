#!/usr/bin/env node
/**
 * Writes tests/showcase/known-findings-baseline.json: the open theme findings of a full showcase run, so a run fails
 * only on what is new. Usage (after the layout and a11y specs of every theme, see docs/testing/PARTICLE_SHOWCASE.md):
 *
 *   node scripts/showcase-baseline.mjs artifacts/showcase/results.json [more results.json ...]
 *
 * Scope of the entries (support/showcase.ts isKnown):
 *  - colour contrast: one entry per theme with the exact foreground/background pairs found (a new pair fails);
 *  - other accessibility rules and horizontal overflow: one entry per theme, particle and check.
 * Script errors, HTTP errors, duplicate ids and render errors are never baselined: they are fixed, or recorded by hand
 * in known-findings.json with a reason. Regenerate only after fixing (the file is meant to shrink), and review the diff.
 */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
const repo = path.resolve(here, '..', '..', '..');
const showcase = process.env.SHOWCASE_DIR ? path.resolve(process.env.SHOWCASE_DIR) : path.join(repo, 'tests', '.showcase');
const output = path.join(repo, 'tests', 'showcase', 'known-findings-baseline.json');
const inputs = process.argv.slice(2);
if (!inputs.length) {
  console.error('Usage: node scripts/showcase-baseline.mjs <results.json> [...]');
  process.exit(1);
}

const BASELINED = (check) => check.startsWith('a11y:') || check === 'horizontal-overflow';
const REASONS = {
  'a11y:color-contrast': 'Theme palette: colour pairs below the WCAG 2.2 AA ratio (4.5:1, 3:1 for large text). Changing them changes the look of the theme: a design decision per theme (docs/testing/PARTICLE_SHOWCASE.md, open findings).',
  'horizontal-overflow': 'Theme particle wider than its column in these scenarios (theme CSS). Open: fix in the theme stylesheet, then regenerate the baseline.',
};
const reason = (check) => REASONS[check] ?? `Theme particle markup or styles fail axe ${check.slice(5)} (theme template). Open: fix in the theme, then regenerate the baseline.`;

// Page file -> particle id, from the manifests of the build.
const particleOf = new Map();
for (const theme of fs.existsSync(showcase) ? fs.readdirSync(showcase) : []) {
  const file = path.join(showcase, theme, 'manifest.json');
  if (!fs.existsSync(file)) continue;
  for (const page of Object.values(JSON.parse(fs.readFileSync(file, 'utf8')).pages ?? {})) {
    for (const pageFile of page.files ?? []) particleOf.set(`${theme}/${pageFile.replace(/\.html$/, '')}`, page.particle);
  }
}

const contrast = new Map(); // theme -> Set of "fg|bg"
const others = new Map(); // theme|particle|check -> entry
const escape = (s) => s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

function onFindings(title, findings) {
  const id = title.split(' ')[0];
  const [theme] = id.split('/');
  const particle = particleOf.get(id) ?? particleOf.get(id.replace(/-\d+$/, ''));
  for (const f of findings) {
    if (f.known || f.severity !== 'error' || !BASELINED(f.check)) continue;
    const pair = /foreground color: (#[0-9a-f]+), background color: (#[0-9a-f]+)/i.exec(f.message ?? '');
    if (f.check === 'a11y:color-contrast' && pair) {
      if (!contrast.has(theme)) contrast.set(theme, new Set());
      contrast.get(theme).add(`${pair[1]}|${pair[2]}`);
      continue;
    }
    if (!particle) continue;
    const key = `${theme}|${particle}|${f.check}`;
    if (!others.has(key)) others.set(key, { check: f.check, theme, particle, status: 'open', reason: reason(f.check) });
  }
}

function walk(suite) {
  (suite.suites ?? []).forEach(walk);
  for (const spec of suite.specs ?? []) {
    for (const test of spec.tests) {
      for (const result of test.results) {
        for (const a of result.attachments ?? []) {
          if (a.name !== 'showcase-findings.json') continue;
          const body = a.body ? Buffer.from(a.body, 'base64').toString() : (a.path && fs.existsSync(a.path) ? fs.readFileSync(a.path, 'utf8') : null);
          if (body) onFindings(spec.title, JSON.parse(body).findings ?? JSON.parse(body));
        }
      }
    }
  }
}
for (const input of inputs) JSON.parse(fs.readFileSync(input, 'utf8')).suites.forEach(walk);

const entries = [];
for (const [theme, pairs] of [...contrast].sort()) {
  const sorted = [...pairs].sort();
  entries.push({
    check: 'a11y:color-contrast',
    theme,
    pattern: sorted.map((p) => { const [fg, bg] = p.split('|'); return escape(`foreground color: ${fg}, background color: ${bg}`); }).join('|'),
    status: 'open',
    reason: `${REASONS['a11y:color-contrast']} ${sorted.length} pair(s).`,
  });
}
entries.push(...[...others.values()].sort((a, b) => `${a.theme}|${a.particle}|${a.check}`.localeCompare(`${b.theme}|${b.particle}|${b.check}`)));

fs.writeFileSync(output, JSON.stringify(entries, null, 2) + '\n');
const count = (check) => entries.filter((e) => e.check === check).length;
console.log(`${path.relative(repo, output)}: ${entries.length} entries (${count('a11y:color-contrast')} theme palettes, ${[...contrast.values()].reduce((n, s) => n + s.size, 0)} colour pairs; ${entries.length - count('a11y:color-contrast')} theme/particle/check)`);
