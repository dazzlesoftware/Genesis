#!/usr/bin/env node
/**
 * Joomla 6 and later (GENESIS_JOOMLA_TAG) share the Joomla 5 screenshot baselines. For the screenshots that
 * differ, this writes a baseline of their own in <project>/joomla<major>/ next to the shared one
 * (support/baselines.ts), from the actual images of a run's JSON reports. Existing ones are never replaced.
 *
 * Used by scripts/run.mjs (bin/e2e --update-baselines) and bin/e2e-linux-baselines. Command line:
 *   node scripts/joomla-variant-baselines.mjs <os: win32|linux> <results.json> [...]
 * prints the files written and exits with 1 when it wrote any (they need a review).
 */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const e2eDir = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');

export function joomlaMajor() {
  return Number((process.env.GENESIS_JOOMLA_TAG ?? '5').match(/^(\d+)/)?.[1] ?? 5);
}

/** @returns {string[]} the baselines written (paths relative to tests/e2e) */
export function writeJoomlaVariantBaselines(reports, os = process.platform) {
  const major = joomlaMajor();
  if (major === 5) {
    return [];
  }
  const written = [];
  const visit = (suite) => {
    for (const child of suite.suites ?? []) visit(child);
    for (const spec of suite.specs ?? []) {
      for (const test of spec.tests ?? []) {
        if (!/^joomla-/.test(test.projectName ?? '')) continue;
        for (const result of test.results ?? []) {
          for (const actual of (result.attachments ?? []).filter((a) => a.path && /-actual\.png$/.test(a.name))) {
            const name = actual.name.replace(/-actual\.png$/, '.png');
            if (name.includes('/') || name.startsWith(`joomla${major}`)) continue;
            const target = path.join(e2eDir, 'specs', '__screenshots__', os, test.projectName, `joomla${major}`, name);
            if (fs.existsSync(target) || !fs.existsSync(actual.path)) continue;
            fs.mkdirSync(path.dirname(target), { recursive: true });
            fs.copyFileSync(actual.path, target);
            written.push(path.relative(e2eDir, target));
          }
        }
      }
    }
  };
  for (const report of reports) {
    if (fs.existsSync(report)) visit(JSON.parse(fs.readFileSync(report, 'utf8')));
  }
  if (written.length) {
    console.log(`\nJoomla ${major} baselines written (review each image, then run again):\n  ${written.join('\n  ')}`);
  }

  return written;
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  const [os, ...reports] = process.argv.slice(2);
  process.exit(writeJoomlaVariantBaselines(reports, os).length ? 1 : 0);
}
