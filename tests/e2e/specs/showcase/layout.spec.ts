import { test, showcasePages, openShowcasePage, layoutChecks, report } from '../../support/showcase';

/**
 * Every built showcase page (every particle × scenario of the selected themes), at every selected viewport: rendering
 * errors, console errors, JavaScript exceptions, failed requests, HTTP errors, external requests, horizontal overflow,
 * duplicate ids, broken images, overlapping grid columns, elements outside their section, invisible controls, clipped
 * text and layout shifts (support/showcase.ts, layoutChecks()).
 */
for (const showcase of showcasePages()) {
  test(`${showcase.theme}/${showcase.slug}`, { tag: ['@layout', `@${showcase.origin}`] }, async ({ page, problems }, testInfo) => {
    await openShowcasePage(page, showcase);
    const findings = [...problems.findings, ...(await layoutChecks(page, showcase))];
    // Scenarios that failed to render at build time are reported by the build; repeat them here so the report has them.
    for (const scenario of showcase.failed) {
      findings.push({ check: 'build-failure', severity: 'error', scenario, message: 'The scenario failed to render (see the page header and manifest.json)' });
    }
    await report(testInfo, showcase, findings);
  });
}
