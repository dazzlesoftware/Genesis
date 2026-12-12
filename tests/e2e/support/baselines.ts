import fs from 'node:fs';
import type { TestInfo } from '@playwright/test';

/**
 * The major Joomla version of the test site (GENESIS_JOOMLA_TAG of docker/testing/compose.yaml, default 5).
 */
export const JOOMLA_MAJOR = Number((process.env.GENESIS_JOOMLA_TAG ?? '5').match(/^(\d+)/)?.[1] ?? 5);

/** The folder of the baselines a newer Joomla needs (next to the shared ones), or null. */
export function baselineVariant(testInfo: TestInfo): string | null {
  return testInfo.project.metadata?.platform === 'joomla' && JOOMLA_MAJOR !== 5 ? `joomla${JOOMLA_MAJOR}` : null;
}

/**
 * The name of a screenshot baseline for expect(...).toHaveScreenshot().
 *
 * The baselines are taken on Joomla 5. Where Joomla 6 renders differently (its admin template), the screenshot
 * has a Joomla 6 baseline in joomla6/ next to the shared one, and a Joomla 6 run uses it; the other screenshots
 * share the Joomla 5 baseline. bin/e2e --update-baselines on a Joomla 6 run writes the Joomla 6 baselines of
 * the screenshots that differ (scripts/run.mjs); review them like any baseline.
 */
export function baselineName(testInfo: TestInfo, name: string): string | string[] {
  const variant = baselineVariant(testInfo);
  if (variant && fs.existsSync(testInfo.snapshotPath(variant, name))) {
    return [variant, name];
  }

  return name;
}
