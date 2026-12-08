#!/usr/bin/env node
/**
 * Particle showcase dashboard: one static HTML file from the build (tests/.showcase/<theme>/manifest.json,
 * tests/.showcase/catalogue.json) and the browser results (artifacts/showcase/results.json).
 *
 *   node scripts/showcase-report.mjs [results.json] [output.html]
 *
 * Default output: artifacts/showcase/dashboard.html. The page needs no server and loads nothing remote: totals per
 * spec and theme, the build, and every finding (filter by text, theme, spec, check, severity, known/unknown).
 */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
const e2e = path.resolve(here, '..');
const repo = path.resolve(e2e, '..', '..');
const showcase = path.join(repo, 'tests', '.showcase');
const resultsFile = path.resolve(process.argv[2] ?? path.join(e2e, 'artifacts', 'showcase', 'results.json'));
const output = path.resolve(process.argv[3] ?? path.join(e2e, 'artifacts', 'showcase', 'dashboard.html'));

const readJson = (file) => (fs.existsSync(file) ? JSON.parse(fs.readFileSync(file, 'utf8')) : null);

// Build: pages, scenarios, failures per theme.
const build = [];
if (fs.existsSync(showcase)) {
  for (const theme of fs.readdirSync(showcase).sort()) {
    const manifest = readJson(path.join(showcase, theme, 'manifest.json'));
    if (!manifest) continue;
    const pages = Object.values(manifest.pages);
    build.push({
      theme,
      pages: pages.reduce((n, p) => n + p.files.length, 0),
      particles: pages.length,
      scenarios: pages.reduce((n, p) => n + p.scenarios.length, 0),
      empty: pages.reduce((n, p) => n + (p.empty?.length ?? 0), 0),
      errors: Object.keys(manifest.errors ?? {}).length,
      skipped: Object.keys(manifest.skipped ?? {}).length,
      generated: manifest.generated,
    });
  }
}
const catalogue = readJson(path.join(showcase, 'catalogue.json'));

// Browser results: tests and findings.
const results = readJson(resultsFile);
const tests = [];
const findings = [];
const attachment = (a) => JSON.parse(a.body ? Buffer.from(a.body, 'base64').toString('utf8') : fs.readFileSync(a.path, 'utf8'));
const walk = (suite, file) => {
  for (const child of suite.suites ?? []) walk(child, child.file ?? file);
  for (const spec of suite.specs ?? []) {
    const specName = path.basename(spec.file ?? file ?? '').replace(/\.spec\.ts$/, '');
    const [theme, page] = spec.title.split('/');
    for (const t of spec.tests) {
      const last = t.results[t.results.length - 1] ?? {};
      tests.push({ spec: specName, theme, page, project: t.projectName, status: t.status, duration: last.duration ?? 0 });
      for (const a of last.attachments ?? []) {
        if (a.name !== 'showcase-findings.json') continue;
        try {
          for (const f of attachment(a).findings) {
            findings.push({ spec: specName, theme, page, project: t.projectName, check: f.check, severity: f.severity, scenario: f.scenario ?? '', selector: f.selector ?? '', message: f.message, known: f.known ?? '' });
          }
        } catch {
          // An attachment that is missing on disk (old run): the test status still counts.
        }
      }
    }
  }
};
if (results) for (const suite of results.suites) walk(suite, suite.file);

const data = {
  generated: new Date().toISOString(),
  results: results ? path.relative(repo, resultsFile).replaceAll('\\', '/') : null,
  stats: results?.stats ?? null,
  catalogue: catalogue?.summary ?? null,
  build,
  tests,
  findings,
};

const html = `<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Genesis particle showcase report</title>
<style>
  :root { color-scheme: light; font: 14px/1.45 system-ui, sans-serif; color: #1f2933; background: #f5f7fa; }
  body { margin: 0 auto; max-width: 1400px; padding: 1.5rem; }
  h1 { margin: 0 0 .25rem; font-size: 1.5rem; } h2 { margin: 2rem 0 .5rem; font-size: 1.15rem; }
  .meta { color: #52606d; margin: 0 0 1rem; }
  .tiles { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: .75rem; }
  .tile { background: #fff; border: 1px solid #d9e2ec; border-radius: 6px; padding: .75rem 1rem; }
  .tile b { display: block; font-size: 1.5rem; } .tile span { color: #52606d; }
  .bad b { color: #b42318; } .good b { color: #1e7b34; }
  table { width: 100%; border-collapse: collapse; background: #fff; border: 1px solid #d9e2ec; }
  th, td { padding: .35rem .5rem; border-bottom: 1px solid #e4e7eb; text-align: left; vertical-align: top; }
  th { background: #eef2f6; position: sticky; top: 0; cursor: pointer; } td.num, th.num { text-align: right; }
  .filters { display: flex; flex-wrap: wrap; gap: .5rem; margin: .5rem 0; align-items: center; }
  input, select { font: inherit; padding: .3rem .4rem; border: 1px solid #9aa5b1; border-radius: 4px; }
  code { font-size: 12px; word-break: break-all; } .msg { max-width: 520px; }
  .error { color: #b42318; font-weight: 600; } .warning { color: #8a5a00; } .known { color: #52606d; }
  a { color: #0b4fa8; }
</style>
</head>
<body>
<h1>Genesis particle showcase</h1>
<p class="meta" id="meta"></p>
<div class="tiles" id="tiles"></div>

<h2>Specs</h2>
<table id="specs"><thead><tr><th>Spec</th><th class="num">Passed</th><th class="num">Failed</th><th class="num">Skipped</th><th class="num">Total</th></tr></thead><tbody></tbody></table>

<h2>Themes</h2>
<table id="themes"><thead><tr><th>Theme</th><th class="num">Pages</th><th class="num">Scenarios</th><th class="num">Build errors</th><th class="num">Tests</th><th class="num">Failed</th><th class="num">Unknown errors</th><th class="num">Known</th></tr></thead><tbody></tbody></table>

<h2>Findings</h2>
<div class="filters">
  <input id="q" type="search" placeholder="Search page, check, message, selector…" size="40" aria-label="Search findings">
  <select id="fTheme" aria-label="Theme"><option value="">All themes</option></select>
  <select id="fSpec" aria-label="Spec"><option value="">All specs</option></select>
  <select id="fCheck" aria-label="Check"><option value="">All checks</option></select>
  <select id="fSeverity" aria-label="Severity"><option value="">Errors and warnings</option><option>error</option><option>warning</option></select>
  <select id="fKnown" aria-label="Known"><option value="unknown">Not accepted</option><option value="">All</option><option value="known">Accepted (known)</option></select>
  <span id="count"></span>
</div>
<table id="findings"><thead><tr><th>Theme</th><th>Page</th><th>Project</th><th>Spec</th><th>Check</th><th>Scenario</th><th>Message</th><th>Selector</th></tr></thead><tbody></tbody></table>

<script>
const DATA = ${JSON.stringify(data).replace(/</g, '\\u003c')};
const $ = (s) => document.querySelector(s);
const esc = (s) => String(s ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
const count = (list, f) => list.filter(f).length;

$('#meta').textContent = 'Generated ' + DATA.generated + (DATA.results ? ' from ' + DATA.results : ' (no browser results yet)');
const failed = count(DATA.tests, (t) => t.status === 'unexpected');
const unknown = count(DATA.findings, (f) => f.severity === 'error' && !f.known);
const tiles = [
  ['Themes', DATA.build.length], ['Pages', DATA.build.reduce((n, b) => n + b.pages, 0)],
  ['Scenarios', DATA.build.reduce((n, b) => n + b.scenarios, 0)],
  ['Build errors', DATA.build.reduce((n, b) => n + b.errors, 0), 'zero'],
  ['Browser tests', DATA.tests.length], ['Failed', failed, 'zero'], ['Unknown errors', unknown, 'zero'],
  ['Accepted findings', count(DATA.findings, (f) => f.known)],
];
if (DATA.catalogue) tiles.unshift(['Particles', DATA.catalogue.particles ?? DATA.catalogue.total ?? '–']);
$('#tiles').innerHTML = tiles.map(([label, value, zero]) => '<div class="tile' + (zero ? (value ? ' bad' : ' good') : '') + '"><b>' + esc(value) + '</b><span>' + esc(label) + '</span></div>').join('');

const specs = [...new Set(DATA.tests.map((t) => t.spec))].sort();
$('#specs tbody').innerHTML = specs.map((s) => { const t = DATA.tests.filter((x) => x.spec === s);
  return '<tr><td>' + esc(s) + '</td><td class="num">' + count(t, (x) => x.status === 'expected') + '</td><td class="num">' + count(t, (x) => x.status === 'unexpected') + '</td><td class="num">' + count(t, (x) => x.status === 'skipped') + '</td><td class="num">' + t.length + '</td></tr>'; }).join('');

const themes = [...new Set([...DATA.build.map((b) => b.theme), ...DATA.tests.map((t) => t.theme)])].sort();
$('#themes tbody').innerHTML = themes.map((theme) => { const b = DATA.build.find((x) => x.theme === theme) ?? {}; const t = DATA.tests.filter((x) => x.theme === theme); const f = DATA.findings.filter((x) => x.theme === theme);
  return '<tr><td><a href="#" data-theme="' + esc(theme) + '">' + esc(theme) + '</a></td><td class="num">' + (b.pages ?? '–') + '</td><td class="num">' + (b.scenarios ?? '–') + '</td><td class="num">' + (b.errors ?? '–') + '</td><td class="num">' + t.length + '</td><td class="num">' + count(t, (x) => x.status === 'unexpected') + '</td><td class="num">' + count(f, (x) => x.severity === 'error' && !x.known) + '</td><td class="num">' + count(f, (x) => x.known) + '</td></tr>'; }).join('');

const fill = (select, values) => values.forEach((v) => select.add(new Option(v, v)));
fill($('#fTheme'), themes); fill($('#fSpec'), specs); fill($('#fCheck'), [...new Set(DATA.findings.map((f) => f.check))].sort());
document.addEventListener('click', (e) => { const a = e.target.closest('[data-theme]'); if (a) { e.preventDefault(); $('#fTheme').value = a.dataset.theme; render(); $('#findings').scrollIntoView(); } });

const LIMIT = 1000;
function render() {
  const q = $('#q').value.toLowerCase(), theme = $('#fTheme').value, spec = $('#fSpec').value, check = $('#fCheck').value, severity = $('#fSeverity').value, known = $('#fKnown').value;
  const rows = DATA.findings.filter((f) => (!theme || f.theme === theme) && (!spec || f.spec === spec) && (!check || f.check === check) && (!severity || f.severity === severity)
    && (!known || (known === 'known' ? !!f.known : !f.known)) && (!q || (f.page + ' ' + f.check + ' ' + f.message + ' ' + f.selector + ' ' + f.scenario).toLowerCase().includes(q)));
  $('#count').textContent = rows.length + ' findings' + (rows.length > LIMIT ? ' (first ' + LIMIT + ' shown)' : '');
  $('#findings tbody').innerHTML = rows.slice(0, LIMIT).map((f) => '<tr><td>' + esc(f.theme) + '</td><td><a href="/tests/.showcase/' + esc(f.theme) + '/' + esc(f.page) + '.html' + (f.scenario ? '#scenario-' + esc(f.scenario) : '') + '">' + esc(f.page) + '</a></td><td>' + esc(f.project.replace('showcase-', '')) + '</td><td>' + esc(f.spec) + '</td><td class="' + (f.known ? 'known' : f.severity) + '">' + esc(f.check) + '</td><td>' + esc(f.scenario) + '</td><td class="msg">' + esc(f.message) + (f.known ? '<br><span class="known">Accepted: ' + esc(f.known) + '</span>' : '') + '</td><td><code>' + esc(f.selector) + '</code></td></tr>').join('');
}
['#q', '#fTheme', '#fSpec', '#fCheck', '#fSeverity', '#fKnown'].forEach((s) => $(s).addEventListener('input', render));
render();
</script>
</body>
</html>
`;

fs.mkdirSync(path.dirname(output), { recursive: true });
fs.writeFileSync(output, html);
console.log(`${path.relative(process.cwd(), output)}: ${tests.length} tests, ${findings.length} findings, ${build.length} themes`);
