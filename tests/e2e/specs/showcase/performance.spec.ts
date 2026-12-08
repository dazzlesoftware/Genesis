import fs from 'node:fs';
import path from 'node:path';
import { test, showcasePages, openShowcasePage, report, REPO, type Finding } from '../../support/showcase';

/**
 * Performance budgets of every showcase page (tests/showcase/performance-budgets.json):
 *
 * - dom-size: elements of one scenario (one particle instance with its section; a layout section of a full page);
 * - duplicate-asset: the same script or stylesheet URL loaded twice;
 * - page-weight: JavaScript and CSS bytes of the page (the particle's assets plus the theme's);
 * - requests: requests of the page.
 *
 * Layout shift is measured by the layout spec. Set SHOWCASE_MEASURE=1 to attach the measurements without budgets
 * (used to set them).
 */
interface Budgets {
  domPerScenario: number;
  domPerPageSection: number;
  scriptBytes: number;
  styleBytes: number;
  requests: number;
}
const BUDGETS: Budgets = JSON.parse(fs.readFileSync(path.join(REPO, 'tests', 'showcase', 'performance-budgets.json'), 'utf8'));

for (const showcase of showcasePages()) {
  test(`${showcase.theme}/${showcase.slug}`, { tag: ['@performance', `@${showcase.origin}`] }, async ({ page, problems }, testInfo) => {
    await openShowcasePage(page, showcase);
    const measured = await page.evaluate(() => {
      const resources = performance.getEntriesByType('resource') as PerformanceResourceTiming[];
      const bytes = (type: string) => resources.filter((r) => r.initiatorType === type || (type === 'link' && /\.css(\?|$)/.test(r.name)))
        .reduce((sum, r) => sum + (r.encodedBodySize || r.transferSize || 0), 0);
      const urls = [...document.querySelectorAll('script[src], link[rel="stylesheet"][href]')]
        .map((e) => (e as HTMLScriptElement).src || (e as HTMLLinkElement).href)
        .filter((u) => !/\/tests\/showcase\/assets\//.test(u));
      const seen = new Set<string>();
      const duplicates = [...new Set(urls.filter((u) => (seen.has(u) ? true : (seen.add(u), false))))];
      const sections = [...document.querySelectorAll<HTMLElement>('[data-showcase-scenario-section]')]
        .map((s) => ({ scenario: s.dataset.showcaseScenarioSection ?? null, elements: s.querySelectorAll('*').length }));
      return { scripts: bytes('script'), styles: bytes('link'), requests: resources.length + 1, duplicates, sections };
    });

    const findings: Finding[] = [];
    if (process.env.SHOWCASE_MEASURE) {
      await testInfo.attach('performance.json', { body: JSON.stringify(measured, null, 2), contentType: 'application/json' });
    } else {
      // A section of a full page is a layout section with many particles, not one particle instance.
      const domBudget = showcase.type === 'page' ? BUDGETS.domPerPageSection : BUDGETS.domPerScenario;
      for (const section of measured.sections) {
        if (section.elements > domBudget) {
          findings.push({ check: 'dom-size', severity: 'error', scenario: section.scenario, message: `${section.elements} elements (budget ${domBudget})` });
        }
      }
      for (const url of measured.duplicates) {
        findings.push({ check: 'duplicate-asset', severity: 'error', scenario: null, message: `Loaded twice: ${url}` });
      }
      if (measured.scripts > BUDGETS.scriptBytes) {
        findings.push({ check: 'page-weight', severity: 'error', scenario: null, message: `JavaScript ${measured.scripts} bytes (budget ${BUDGETS.scriptBytes})` });
      }
      if (measured.styles > BUDGETS.styleBytes) {
        findings.push({ check: 'page-weight', severity: 'error', scenario: null, message: `CSS ${measured.styles} bytes (budget ${BUDGETS.styleBytes})` });
      }
      if (measured.requests > BUDGETS.requests) {
        findings.push({ check: 'requests', severity: 'error', scenario: null, message: `${measured.requests} requests (budget ${BUDGETS.requests})` });
      }
    }
    await report(testInfo, showcase, [...findings, ...problems.findings.filter((f) => f.check === 'external-request')]);
  });
}
