import AxeBuilder from '@axe-core/playwright';
import { test, showcasePages, openShowcasePage, report, type Finding } from '../../support/showcase';

/**
 * axe-core (WCAG 2.0/2.1/2.2 A and AA) on every scenario of every showcase page. Only the particle output is scanned
 * (the showcase labels and header are excluded); each violation node is attributed to its scenario. Accepted violations
 * go in tests/showcase/known-findings.json with check "a11y:<rule id>" and a reason.
 *
 * Run it at one viewport: SHOWCASE_VIEWPORTS=1440 npx playwright test -c playwright.showcase.config.ts --grep @a11y
 */
const TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];

for (const showcase of showcasePages()) {
  test(`${showcase.theme}/${showcase.slug}`, { tag: ['@a11y', `@${showcase.origin}`] }, async ({ page, problems, browserName }, testInfo) => {
    // axe in Firefox and WebKit takes several times as long as in Chromium: the largest pages (carousels with every
    // scenario, theme sliders) went past the two minutes.
    if (browserName !== 'chromium') test.slow();
    // axe's time grows with the page: Omicron's Slideshow (220 scenarios, 2.5 MB) needs about two minutes alone in
    // Chromium on a fast workstation, more on CI. Allow 3 s per scenario above the two-minute default.
    test.setTimeout(Math.max(testInfo.timeout, showcase.scenarios.length * 3_000 * (browserName === 'chromium' ? 1 : 3)));
    await openShowcasePage(page, showcase);
    // A particle that renders nothing in every scenario (e.g. Messages without messages) has nothing to scan.
    if (!(await page.locator('[data-showcase-scenario-section]').count())) {
      await report(testInfo, showcase, problems.findings.filter((f) => f.check === 'external-request'));
      return;
    }
    const results = await new AxeBuilder({ page })
      .withTags(TAGS)
      .include('[data-showcase-scenario-section]')
      .exclude('.showcase-label')
      .exclude('.showcase-header')
      .analyze();

    const findings: Finding[] = [];
    for (const violation of results.violations) {
      for (const node of violation.nodes) {
        const selector = node.target.map(String).join(' >>> ');
        const scenario = await page.evaluate((target) => {
          try {
            const el = document.querySelector(target);
            return (el?.closest('[data-showcase-scenario-section]') as HTMLElement | null)?.dataset.showcaseScenarioSection ?? null;
          } catch {
            return null;
          }
        }, String(node.target[0]));
        findings.push({
          check: `a11y:${violation.id}`,
          // "minor" axe impacts are warnings; WCAG A/AA failures of higher impact fail the test.
          severity: violation.impact === 'minor' ? 'warning' : 'error',
          scenario,
          selector,
          message: `${violation.help} (${violation.impact}; ${node.failureSummary?.split('\n').slice(1).join(' ').trim() ?? ''})`,
        });
      }
    }
    // Problems of the page itself (console errors, failed requests) are the layout spec's; keep only external requests.
    findings.push(...problems.findings.filter((f) => f.check === 'external-request'));
    await report(testInfo, showcase, findings);
  });
}
