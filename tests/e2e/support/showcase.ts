import { test as base, expect, type Page, type TestInfo } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

/**
 * Support of the particle showcase browser tests (playwright.showcase.config.ts): the built pages
 * (tests/.showcase/<theme>/manifest.json), the page fixture that records browser problems, and the in-page layout
 * and DOM checks. Findings are attached to every test as showcase-findings.json; the report
 * (scripts/showcase-report.mjs) reads them.
 */

const here = path.dirname(fileURLToPath(import.meta.url));
export const REPO = path.resolve(here, '..', '..', '..');
/** The build to test: tests/.showcase, or SHOWCASE_DIR (a folder under the repository, e.g. a trial build). */
export const SHOWCASE = process.env.SHOWCASE_DIR ? path.resolve(REPO, process.env.SHOWCASE_DIR) : path.join(REPO, 'tests', '.showcase');
const SHOWCASE_URL = '/' + path.relative(REPO, SHOWCASE).split(path.sep).join('/');

export interface Scenario {
  id: string;
  group: string;
  title: string;
}

export interface ShowcasePage {
  theme: string;
  slug: string;
  file: string;
  url: string;
  particle: string;
  name: string;
  title: string;
  type: string;
  origin: string;
  scenarios: Scenario[];
  failed: string[];
  empty: string[];
  interactive: string[];
}

export interface Finding {
  check: string;
  severity: 'error' | 'warning';
  scenario: string | null;
  message: string;
  selector?: string;
}

const list = (name: string): string[] | null => {
  const value = process.env[name];
  return value ? value.split(',').map((v) => v.trim()).filter(Boolean) : null;
};

/**
 * Every built showcase page, filtered by SHOWCASE_THEMES, SHOWCASE_PARTICLES (names or ids), SHOWCASE_PAGES (slugs)
 * and SHOWCASE_MATCH (a regular expression on the page file, e.g. `^theme-page-|--placement` for the full and
 * placement pages of every theme).
 * A missing build is an error, not an empty run (docs: "do not silently skip").
 */
export function showcasePages(): ShowcasePage[] {
  if (!fs.existsSync(SHOWCASE)) {
    throw new Error('No showcase build: run `php bin/showcase build` first (tests/.showcase).');
  }
  const themes = list('SHOWCASE_THEMES');
  const particles = list('SHOWCASE_PARTICLES');
  const slugs = list('SHOWCASE_PAGES');
  const match = process.env.SHOWCASE_MATCH ? new RegExp(process.env.SHOWCASE_MATCH) : null;
  const pages: ShowcasePage[] = [];
  for (const theme of fs.readdirSync(SHOWCASE).sort()) {
    const file = path.join(SHOWCASE, theme, 'manifest.json');
    if (!fs.existsSync(file) || (themes && !themes.includes(theme))) continue;
    const manifest = JSON.parse(fs.readFileSync(file, 'utf8'));
    for (const [slug, page] of Object.entries<any>(manifest.pages)) {
      if (particles && !particles.includes(page.name) && !particles.includes(page.particle)) continue;
      if (slugs && !slugs.includes(slug)) continue;
      for (const pageFile of page.files as string[]) {
        if (match && !match.test(pageFile)) continue;
        pages.push({
          theme,
          slug: page.files.length > 1 ? pageFile.replace(/\.html$/, '') : slug,
          file: pageFile,
          url: `${SHOWCASE_URL}/${theme}/${pageFile}`,
          particle: page.particle,
          name: page.name,
          title: page.title,
          type: page.type,
          origin: page.origin,
          scenarios: page.scenarios,
          failed: page.failed ?? [],
          empty: page.empty ?? [],
          interactive: page.interactive ?? [],
        });
      }
    }
  }
  if (!pages.length) {
    throw new Error('The showcase selection is empty (check SHOWCASE_THEMES / SHOWCASE_PARTICLES / SHOWCASE_PAGES / SHOWCASE_MATCH and the build).');
  }
  return pages;
}

/**
 * Known, accepted findings: tests/showcase/known-findings.json, a list of
 * { "check", "theme"?, "particle"?, "scenario"?, "pattern"?, "reason" }. Every entry needs a reason.
 */
interface KnownFinding {
  check: string;
  theme?: string;
  particle?: string;
  scenario?: string;
  pattern?: string;
  reason: string;
}
// known-findings.json: written by hand, one reason per entry. known-findings-baseline.json: the open theme findings
// of the last full run (scripts/showcase-baseline.mjs), scoped to theme, particle, check and, for contrast, the exact
// colour pairs; a new pair or a regression elsewhere still fails. It is only meant to shrink.
const KNOWN: KnownFinding[] = ['known-findings.json', 'known-findings-baseline.json'].flatMap((name) => {
  const file = path.join(REPO, 'tests', 'showcase', name);
  return fs.existsSync(file) ? JSON.parse(fs.readFileSync(file, 'utf8')) : [];
});

export function isKnown(page: ShowcasePage, finding: Finding): KnownFinding | undefined {
  return KNOWN.find((k) => k.check === finding.check
    && (!k.theme || k.theme === page.theme)
    && (!k.particle || k.particle === page.particle || k.particle === page.name)
    && (!k.scenario || k.scenario === finding.scenario)
    && (!k.pattern || new RegExp(k.pattern).test(finding.message)));
}

/** Requests the showcase is allowed to fail: the scenario that points images at a missing file. */
const EXPECTED_404 = /\/showcase\/missing-image\.jpg(\?|$)/;
const ABORTED = /net::ERR_ABORTED|NS_BINDING_ABORTED|cancelled|Load request cancelled|Frame load interrupted/i;

/**
 * Records browser problems of a showcase page. Requests leaving 127.0.0.1 are blocked (the showcase must not depend on
 * remote resources) and recorded as "external-request" warnings.
 */
export class PageProblems {
  readonly findings: Finding[] = [];

  async attach(page: Page): Promise<void> {
    await page.route(/^(?!http:\/\/127\.0\.0\.1[:/]).*/, async (route) => {
      const url = route.request().url();
      if (url.startsWith('data:') || url.startsWith('blob:') || url.startsWith('about:')) {
        await route.continue();
        return;
      }
      this.findings.push({ check: 'external-request', severity: 'warning', scenario: null, message: `${route.request().resourceType()} ${url}` });
      await route.abort('blockedbyclient');
    });
    page.on('console', (msg) => {
      if (msg.type() !== 'error') return;
      const text = msg.text();
      // The blocked external requests and the expected missing image log console errors too.
      if (/ERR_BLOCKED_BY_CLIENT|blockedbyclient|missing-image\.jpg|Failed to load resource: the server responded with a status of 404/.test(text) && this.blockedOrExpected(text, msg.location().url)) return;
      this.findings.push({ check: 'console-error', severity: 'error', scenario: null, message: `${text}${msg.location().url ? ` (${msg.location().url}:${msg.location().lineNumber})` : ''}` });
    });
    page.on('pageerror', (error) => {
      this.findings.push({ check: 'javascript-exception', severity: 'error', scenario: null, message: `${error.name}: ${error.message}` });
    });
    page.on('requestfailed', (request) => {
      const failure = request.failure()?.errorText ?? 'unknown';
      if (ABORTED.test(failure) || /blockedbyclient|BLOCKED_BY_CLIENT/i.test(failure)) return;
      // Remote requests are blocked by the route above (external-request warnings); Firefox reports the aborted
      // ones as NS_ERROR_FAILURE rather than a blocked-by-client error.
      if (!/^http:\/\/127\.0\.0\.1[:/]/.test(request.url())) return;
      this.findings.push({ check: 'failed-request', severity: 'error', scenario: null, message: `${request.method()} ${request.url()} -> ${failure}` });
    });
    page.on('response', (response) => {
      if (response.status() >= 400 && !EXPECTED_404.test(response.url())) {
        this.findings.push({ check: 'http-error', severity: 'error', scenario: null, message: `${response.request().method()} ${response.url()} -> HTTP ${response.status()}` });
      }
    });
  }

  private blockedOrExpected(text: string, url: string | undefined): boolean {
    return /BLOCKED_BY_CLIENT|blockedbyclient/.test(text) || EXPECTED_404.test(url ?? '') || /missing-image\.jpg/.test(text)
      || (/status of 404/.test(text) && EXPECTED_404.test(url ?? ''));
  }
}

/**
 * Opens a showcase page and waits until it settled: load event, web fonts, images that load, and two animation frames.
 * Layout shifts after load are recorded (window.__showcaseShifts).
 */
export async function openShowcasePage(page: Page, showcase: ShowcasePage): Promise<void> {
  await page.addInitScript(() => {
    (window as any).__showcaseShifts = [];
    try {
      new PerformanceObserver((list) => {
        for (const entry of list.getEntries() as any[]) {
          if (!entry.hadRecentInput) (window as any).__showcaseShifts.push(entry.value);
        }
      }).observe({ type: 'layout-shift', buffered: true });
    } catch {
      // Firefox and WebKit have no layout-shift entries.
    }
  });
  const response = await page.goto(showcase.url, { waitUntil: 'load' });
  expect(response?.status(), `${showcase.url} is served`).toBe(200);
  await page.evaluate(async () => {
    await (document as any).fonts?.ready;
    await Promise.all(Array.from(document.images).filter((img) => !img.complete).map((img) => new Promise((resolve) => {
      img.addEventListener('load', resolve, { once: true });
      img.addEventListener('error', resolve, { once: true });
      setTimeout(resolve, 5000);
    })));
    await new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)));
  });
}

/**
 * Layout and DOM checks run in the page. Returns findings; the showcase chrome (.showcase-*) is left out.
 * Intentional exceptions: elements in an ancestor that clips horizontally (carousels, overflow:hidden wrappers),
 * fixed or sticky elements, hidden and visually hidden (sr-only) elements, aria-hidden decoration.
 */
export async function layoutChecks(page: Page, showcase: ShowcasePage): Promise<Finding[]> {
  return page.evaluate(({ empty }) => {
    const findings: { check: string; severity: 'error' | 'warning'; scenario: string | null; message: string; selector?: string }[] = [];
    const viewport = document.documentElement.clientWidth;
    const isChrome = (el: Element) => !!el.closest('.showcase-header, .showcase-label');

    const describe = (el: Element): string => {
      const parts: string[] = [];
      let node: Element | null = el;
      for (let i = 0; node && i < 4 && node !== document.body; i++, node = node.parentElement) {
        let part = node.tagName.toLowerCase();
        if (node.id) part += `#${node.id}`;
        const classes = Array.from(node.classList).filter((c) => !c.startsWith('showcase')).slice(0, 3);
        if (classes.length) part += `.${classes.join('.')}`;
        parts.unshift(part);
      }
      return parts.join(' > ');
    };
    const scenarioOf = (el: Element): string | null => (el.closest('[data-showcase-scenario-section]') as HTMLElement | null)?.dataset.showcaseScenarioSection ?? null;
    const style = (el: Element) => getComputedStyle(el);
    const hidden = (el: Element): boolean => {
      for (let node: Element | null = el; node; node = node.parentElement) {
        const s = style(node);
        if (s.display === 'none' || s.visibility === 'hidden' || node.hasAttribute('hidden') || node.getAttribute('aria-hidden') === 'true') return true;
        if (s.opacity === '0') return true;
      }
      return false;
    };
    const visuallyHidden = (el: Element): boolean => {
      const s = style(el);
      return (s.position === 'absolute' && (s.clip === 'rect(0px, 0px, 0px, 0px)' || s.clipPath === 'inset(50%)')) || el.classList.contains('sr-only') || el.classList.contains('visually-hidden');
    };
    // Themes that hide overflow on the page wrapper (#g-page-surround) cut content off instead of scrolling: that is
    // not a deliberate clip (a carousel viewport, a scroll container), so it does not excuse an element.
    const pageWrapper = (node: Element): boolean => node.id === 'g-page-surround';
    const clippedHorizontally = (el: Element): boolean => {
      for (let node = el.parentElement; node && node !== document.body; node = node.parentElement) {
        if (pageWrapper(node)) continue;
        const s = style(node);
        if (['hidden', 'clip', 'auto', 'scroll'].includes(s.overflowX)) return true;
        if (s.position === 'fixed' || s.position === 'sticky') return true;
      }
      const own = style(el);
      return own.position === 'fixed' || own.position === 'sticky';
    };

    // 1. Rendering errors printed into the page.
    const text = document.body.innerText;
    for (const pattern of [/Error\s+while rendering/i, /Missing content:/i, /\{\{|\{%/]) {
      if (pattern.test(text)) findings.push({ check: 'render-error', severity: 'error', scenario: null, message: `Page text matches ${pattern}` });
    }

    // 1b. Attribute injection: the security-attributes scenario fills text fields with `" data-xss="1`; an element with
    // the attribute printed a value into an attribute without escaping it.
    for (const el of Array.from(document.querySelectorAll('[data-xss]'))) {
      findings.push({ check: 'attribute-injection', severity: 'error', scenario: scenarioOf(el), selector: describe(el), message: `A text field broke out of an attribute of <${el.tagName.toLowerCase()}> (unescaped value)` });
    }
    if ((window as unknown as { __xss?: unknown }).__xss !== undefined) {
      findings.push({ check: 'script-injection', severity: 'error', scenario: null, message: 'window.__xss was set by injected markup' });
    }

    // 2. Horizontal overflow: elements past the viewport edge, whether the page scrolls sideways or the page wrapper
    // cuts them off (overflow-x: hidden on #g-page-surround hides the defect, it does not fix it).
    {
      const scrolls = document.documentElement.scrollWidth > viewport + 1;
      const offenders = Array.from(document.body.querySelectorAll('*')).filter((el) => {
        if (isChrome(el) || hidden(el) || visuallyHidden(el) || clippedHorizontally(el)) return false;
        const r = el.getBoundingClientRect();
        return r.width > 0 && r.height > 0 && (r.right > viewport + 1 || r.left < -1);
      });
      // Report the outermost offenders only.
      const outermost = offenders.filter((el) => !offenders.some((o) => o !== el && o.contains(el)));
      for (const el of outermost.slice(0, 10)) {
        const r = el.getBoundingClientRect();
        const how = scrolls ? `page width ${document.documentElement.scrollWidth} px` : 'cut off by the page wrapper';
        findings.push({ check: 'horizontal-overflow', severity: 'error', scenario: scenarioOf(el), selector: describe(el), message: `Extends to ${Math.round(r.left)}..${Math.round(r.right)} px in a ${viewport} px viewport (${how})` });
      }
      if (scrolls && !outermost.length) {
        findings.push({ check: 'horizontal-overflow', severity: 'error', scenario: null, message: `Page is ${document.documentElement.scrollWidth} px wide in a ${viewport} px viewport` });
      }
    }

    // 3. Duplicate ids (every scenario is an instance of the same particle: ids must differ per instance).
    const ids = new Map<string, number>();
    for (const el of Array.from(document.querySelectorAll('[id]'))) {
      if (isChrome(el)) continue;
      ids.set(el.id, (ids.get(el.id) ?? 0) + 1);
    }
    for (const [id, count] of ids) {
      if (count > 1) {
        const first = document.getElementById(id)!;
        findings.push({ check: 'duplicate-id', severity: 'error', scenario: scenarioOf(first), selector: describe(first), message: `id="${id}" is used ${count} times` });
      }
    }

    // 4. Broken images (except where the scenario points them at a missing file on purpose).
    for (const img of Array.from(document.images)) {
      if (isChrome(img) || hidden(img) || img.loading === 'lazy' && !img.complete) continue;
      const scenario = scenarioOf(img);
      // External images are blocked on purpose (recorded as external-request warnings).
      const source = img.currentSrc || img.src;
      if (source && !source.startsWith(location.origin)) continue;
      if (img.complete && img.naturalWidth === 0 && img.getAttribute('src') && scenario !== 'images-missing') {
        findings.push({ check: 'broken-image', severity: 'error', scenario, selector: describe(img), message: `Image does not load: ${img.getAttribute('src')}` });
      }
    }

    // 5. Missing alternative text attribute (decorative images must have alt="").
    for (const img of Array.from(document.images)) {
      if (!isChrome(img) && !img.hasAttribute('alt') && img.getAttribute('role') !== 'presentation' && img.getAttribute('aria-hidden') !== 'true') {
        findings.push({ check: 'image-without-alt', severity: 'warning', scenario: scenarioOf(img), selector: describe(img), message: `No alt attribute: ${img.getAttribute('src')}` });
      }
    }

    // 6. Scenario sections: zero-size content, elements extending outside, overlapping grid columns.
    for (const section of Array.from(document.querySelectorAll<HTMLElement>('[data-showcase-scenario-section]'))) {
      const scenario = section.dataset.showcaseScenarioSection!;
      const rect = section.getBoundingClientRect();
      const content = section.querySelector('.g-content');
      const contentRect = content?.getBoundingClientRect();
      if (!empty.includes(scenario) && ['populated', 'items-1', 'items-12'].includes(scenario) && content && contentRect && contentRect.height < 1 && content.textContent!.trim() !== '') {
        findings.push({ check: 'zero-size', severity: 'warning', scenario, selector: describe(content), message: 'The particle has content but no height' });
      }
      for (const el of Array.from(section.querySelectorAll('*'))) {
        if (hidden(el) || visuallyHidden(el) || clippedHorizontally(el)) continue;
        const r = el.getBoundingClientRect();
        if (r.width > 0 && r.height > 0 && (r.right > rect.right + 2 || r.left < rect.left - 2) && r.right > viewport + 1) {
          findings.push({ check: 'outside-container', severity: 'warning', scenario, selector: describe(el), message: `Extends outside its section (${Math.round(r.left)}..${Math.round(r.right)} px, section ${Math.round(rect.left)}..${Math.round(rect.right)} px)` });
          break;
        }
      }
      for (const grid of Array.from(section.querySelectorAll('.g-grid'))) {
        const blocks = Array.from(grid.children).filter((b) => !hidden(b)).map((b) => ({ b, r: b.getBoundingClientRect() })).filter(({ r }) => r.width > 0 && r.height > 0);
        for (let i = 0; i < blocks.length; i++) {
          for (let j = i + 1; j < blocks.length; j++) {
            const a = blocks[i].r;
            const c = blocks[j].r;
            const overlapX = Math.min(a.right, c.right) - Math.max(a.left, c.left);
            const overlapY = Math.min(a.bottom, c.bottom) - Math.max(a.top, c.top);
            if (overlapX > 2 && overlapY > 2) {
              findings.push({ check: 'grid-overlap', severity: 'error', scenario, selector: describe(blocks[j].b), message: `Grid columns overlap by ${Math.round(overlapX)}x${Math.round(overlapY)} px` });
            }
          }
        }
      }
    }

    // 7. Interactive controls that are in the layout but cannot be seen or hit.
    for (const el of Array.from(document.querySelectorAll<HTMLElement>('a[href], button, input:not([type=hidden]), select, textarea, [tabindex]:not([tabindex="-1"])'))) {
      if (isChrome(el) || hidden(el) || visuallyHidden(el) || el.closest('[inert]')) continue;
      const r = el.getBoundingClientRect();
      if ((r.width < 1 || r.height < 1) && el.getClientRects().length > 0 && !el.querySelector('img, svg, i, span')) {
        findings.push({ check: 'invisible-control', severity: 'warning', scenario: scenarioOf(el), selector: describe(el), message: `${el.tagName.toLowerCase()} is ${Math.round(r.width)}x${Math.round(r.height)} px` });
      }
    }

    // 8. Text clipped without an ellipsis (headings, buttons, links).
    for (const el of Array.from(document.querySelectorAll<HTMLElement>('h1, h2, h3, h4, h5, h6, button, .button, .btn'))) {
      if (isChrome(el) || hidden(el)) continue;
      const s = style(el);
      if (['hidden', 'clip'].includes(s.overflowX) && s.textOverflow !== 'ellipsis' && el.scrollWidth > el.clientWidth + 1) {
        findings.push({ check: 'clipped-text', severity: 'warning', scenario: scenarioOf(el), selector: describe(el), message: `Text is ${el.scrollWidth} px wide in ${el.clientWidth} px and cut off` });
      }
    }

    // 9. Layout shifts after load (Chromium only).
    const shifts: number[] = (window as any).__showcaseShifts ?? [];
    const cls = shifts.reduce((a, b) => a + b, 0);
    if (cls > 0.1) findings.push({ check: 'layout-shift', severity: 'warning', scenario: null, message: `Cumulative layout shift ${cls.toFixed(3)}` });

    return findings;
  }, { empty: showcase.empty });
}

/**
 * Attaches the findings and fails on errors that are not known (tests/showcase/known-findings.json).
 */
export async function report(testInfo: TestInfo, showcase: ShowcasePage, findings: Finding[]): Promise<void> {
  const annotated = findings.map((f) => {
    const known = isKnown(showcase, f);
    return { ...f, known: known ? known.reason : undefined };
  });
  await testInfo.attach('showcase-findings.json', {
    body: JSON.stringify({ page: { theme: showcase.theme, slug: showcase.slug, particle: showcase.particle, url: showcase.url }, project: testInfo.project.name, findings: annotated }, null, 2),
    contentType: 'application/json',
  });
  const errors = annotated.filter((f) => f.severity === 'error' && !f.known);
  expect(errors.map((f) => `[${f.check}]${f.scenario ? ` #${f.scenario}` : ''} ${f.selector ? `${f.selector}: ` : ''}${f.message}`), `${showcase.theme}/${showcase.slug} (${showcase.url})`).toEqual([]);
}

export const test = base.extend<{ problems: PageProblems }>({
  problems: async ({ page }, use) => {
    const problems = new PageProblems();
    await problems.attach(page);
    await use(problems);
  },
});
export { expect };
