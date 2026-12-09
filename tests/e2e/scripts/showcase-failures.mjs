// Prints the failed tests of Playwright JSON results as GitHub error annotations (one per file), so a CI failure
// can be read on the run page without downloading the artifacts.
//
//   node scripts/showcase-failures.mjs artifacts/showcase/results*.json artifacts/showcase-visual/results.json
import fs from 'node:fs';
import path from 'node:path';

const LIMIT = 60;

const failures = (suite, trail = []) => {
  const found = [];
  const names = suite.title ? [...trail, suite.title] : trail;
  for (const spec of suite.specs ?? []) {
    for (const test of spec.tests ?? []) {
      const results = test.results ?? [];
      const last = results[results.length - 1];
      if (test.status === 'unexpected' || test.status === 'flaky') {
        const error = (last?.error?.message ?? last?.errors?.[0]?.message ?? '').replace(/\u001b\[[0-9;]*m/g, '');
        // The first two lines, then the findings of a toEqual([]) diff ("+   ..."): the lines that say what failed.
        const lines = error.split('\n').filter((line) => line.trim() !== '');
        const findings = lines.filter((line) => /^\s*\+\s{2,}\S/.test(line)).map((line) => line.trim().replace(/^\+\s+/, ''));
        const firstLines = [...lines.slice(0, 2), ...findings.slice(0, 6)].join(' | ');
        found.push(`${test.status === 'flaky' ? 'FLAKY ' : ''}[${test.projectName}] ${[...names.slice(1), spec.title].join(' > ')}: ${firstLines}`);
      }
    }
  }
  for (const child of suite.suites ?? []) {
    found.push(...failures(child, names));
  }
  return found;
};

const escape = (text) => text.replace(/%/g, '%25').replace(/\r/g, '%0D').replace(/\n/g, '%0A');

for (const file of process.argv.slice(2)) {
  if (!fs.existsSync(file)) {
    continue;
  }
  const report = JSON.parse(fs.readFileSync(file, 'utf8'));
  const found = (report.suites ?? []).flatMap((suite) => failures(suite));
  const stats = report.stats ?? {};
  const header = `${found.length} failed or flaky (expected ${stats.expected ?? '?'}, unexpected ${stats.unexpected ?? '?'}, flaky ${stats.flaky ?? '?'}, skipped ${stats.skipped ?? '?'})`;
  if (!found.length && !stats.unexpected) {
    continue;
  }
  const lines = [header, ...found.slice(0, LIMIT), ...(found.length > LIMIT ? [`... and ${found.length - LIMIT} more`] : [])];
  console.log(`::error title=${path.basename(file)}::${escape(lines.join('\n')).slice(0, 12000)}`);
}
