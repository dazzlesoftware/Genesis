import { test, expect } from '../support/fixtures';
import type { Locator, Page } from '@playwright/test';

/**
 * Content sources on real sites (docs/architecture/content-providers.md): an Articles Scroller per content provider on
 * the "Content Sources" page of each CMS, filled from the CMS content made by the provisioning
 * (docker/testing/provision/joomla-content-sources.sh, wordpress.sh). Opt-in, because the extra outline changes the
 * admin screenshots of the other specs:
 *
 *   GENESIS_E2E_CONTENT_SOURCES=1 [GENESIS_JOOMLA_EXTRAS=<Genesis Joomla repository>] \
 *     node tests/e2e/scripts/run.mjs -- specs/content-sources.spec.ts
 *
 * Joomla: joomla.articles, and academy.posts, blog.posts, codex.posts when those components were installed (their
 * scrollers are only in the layout then). WordPress: wordpress.post, wordpress.page. Grav and phpBB register no content
 * provider: Manual Content only (tests/php83/PlatformIsolationTest, ThemeContentSourceTest).
 *
 * Checked per source: the items come from the CMS in the configured order and limit, link to their own pages (which
 * open), and a title with markup and quotes is text, not markup. Every test also fails on console errors, page errors,
 * failed requests and HTTP >= 400 (fixtures.ts).
 */

interface Source {
  source: string;
  /** Titles in the configured order (orderby title, ASC), exactly the configured limit. */
  titles: (string | RegExp)[];
}

// Joomla titles are text (the provider encodes them; the API strips the tags on save). WordPress titles are HTML,
// sanitised by kses for the Author who wrote this one, and WordPress curls the quotes (wptexturize). Either way no
// element keeps the injected attribute ([data-xss] is checked separately).
const MARKUP_TITLE = /^Genesis (<b data-xss="1">)?Markup(<\/b>)? & ["“]Quotes["”]$/;

const SOURCES: Partial<Record<string, { path: string; sources: Source[] }>> = {
  joomla: {
    path: '/index.php/content-sources',
    sources: [
      { source: 'joomla.articles', titles: [MARKUP_TITLE, 'Genesis Test Article One', 'Genesis Test Article Three', 'Genesis Test Article Two'] },
      ...['academy', 'blog', 'codex'].map((family) => {
        const name = family[0].toUpperCase() + family.slice(1);
        return { source: `${family}.posts`, titles: [`Genesis ${name} Post One`, `Genesis ${name} Post Three`, `Genesis ${name} Post Two`] };
      }),
    ],
  },
  wordpress: {
    path: '/content-sources/',
    sources: [
      { source: 'wordpress.post', titles: [MARKUP_TITLE, 'Genesis Test Post One', 'Genesis Test Post Three', 'Genesis Test Post Two'] },
      // Pages in title order: About, Blog, Content Sources (Home is fourth, beyond the limit of 3).
      { source: 'wordpress.page', titles: ['About', 'Blog', 'Content Sources'] },
    ],
  },
};

async function openSources(page: Page, path: string): Promise<void> {
  const response = await page.goto(path);
  expect(response?.status(), `HTTP status of ${path}`).toBe(200);
  await page.waitForLoadState('networkidle');
  await expect(page.locator('.e2e-content-sources'), 'the Content Sources outline is used (provisioned with GENESIS_E2E_CONTENT_SOURCES=1)').toBeAttached();
}

/** The particle of one source (class e2e-source-<source>), or null when it is not in the layout. */
async function particle(page: Page, source: string): Promise<Locator | null> {
  const locator = page.locator(`.e2e-source-${source.replace('.', '\\.')}`);
  return (await locator.count()) ? locator.first() : null;
}

test.describe('content sources', () => {
  test.beforeEach(async ({ platform }) => {
    test.skip(process.env.GENESIS_E2E_CONTENT_SOURCES !== '1', 'Content source pages not provisioned (GENESIS_E2E_CONTENT_SOURCES=1)');
    test.skip(!SOURCES[platform.name], `${platform.name} registers no content provider (Manual Content only)`);
  });

  test('every source shows its CMS items in order, linked and escaped', async ({ page, platform }) => {
    const { path, sources } = SOURCES[platform.name]!;
    await openSources(page, path);
    let checked = 0;
    for (const { source, titles } of sources) {
      const root = await particle(page, source);
      if (!root) {
        // Academy, Blog and Codex are only in the layout when their packages were installed (GENESIS_JOOMLA_EXTRAS).
        expect(source, 'the CMS core sources are always in the layout').toMatch(/^(academy|blog|codex)\.posts$/);
        test.info().annotations.push({ type: 'skipped-source', description: `${source}: component not installed` });
        continue;
      }
      checked++;
      const links = root.locator('.card-title a');
      await expect(links, `${source}: the configured limit`).toHaveCount(titles.length);
      const texts = (await links.allTextContents()).map((t) => t.trim());
      titles.forEach((title, i) => {
        if (typeof title === 'string') expect(texts[i], `${source}: item ${i + 1}`).toBe(title);
        else expect(texts[i], `${source}: item ${i + 1}`).toMatch(title);
      });
      // Markup in a title is text: no element of it reaches the page.
      await expect(root.locator('[data-xss]'), `${source}: title markup is escaped`).toHaveCount(0);
      for (const href of await links.evaluateAll((as) => as.map((a) => (a as HTMLAnchorElement).href))) {
        expect(new URL(href).origin, `${source}: local link ${href}`).toBe(new URL(page.url()).origin);
      }
    }
    expect(checked, 'sources checked').toBeGreaterThanOrEqual(2);
  });

  test('an item link opens the item page', async ({ page, platform }) => {
    const { path, sources } = SOURCES[platform.name]!;
    await openSources(page, path);
    for (const { source } of sources) {
      const root = await particle(page, source);
      if (!root) continue;
      // The last item: the markup title of the post sources is checked above; this opens a plain one.
      const link = root.locator('.card-title a').last();
      const title = (await link.textContent())!.trim();
      const href = await link.getAttribute('href');
      const response = await page.request.get(href!);
      expect(response.status(), `${source}: ${href}`).toBe(200);
      expect(await response.text(), `${source}: the page of "${title}"`).toContain(title);
    }
  });
});
