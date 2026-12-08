import type { Locator, Page } from '@playwright/test';
import { test, expect, showcasePages, openShowcasePage, report, type ShowcasePage } from '../../support/showcase';

/**
 * Interactive particles work, and two instances on one page do not interfere: each behaviour acts on the first
 * instance of the page (a scenario section) and checks that the next instance did not change.
 *
 * A theme can replace a core particle with markup of its own: when the page has no element matching the behaviour's
 * root, the test is skipped with the reason in the report (the layout and a11y specs still cover the page).
 */
interface Behaviour {
  /** The interactive element of one instance. */
  root: string;
  /** Whether an instance has enough content for the behaviour (e.g. two slides); default: yes. */
  usable?: (root: Locator) => Promise<boolean>;
  /** Instances needed (2: isolation is checked). */
  instances?: number;
  /** A snapshot of the state, compared on the other instance before and after acting. */
  state: (root: Locator) => Promise<string>;
  /** Whether an instance changes by itself (autoplay): never the isolation control. */
  autonomous?: (root: Locator) => Promise<boolean>;
  /** Acts on the instance and asserts the result. */
  act: (page: Page, root: Locator) => Promise<void>;
}

const attributes = (root: Locator, selector: string, name: string) =>
  root.locator(selector).evaluateAll((els, n) => els.map((e) => e.getAttribute(n as string) ?? '').join('|'), name);

const atLeast = (selector: string, count: number) => async (root: Locator) => (await root.locator(selector).count()) >= count;

const BEHAVIOURS: Record<string, Behaviour> = {
  accordion: {
    root: '[data-accordion]',
    state: (root) => attributes(root, '[data-accordion-toggle]', 'aria-expanded'),
    act: async (page, root) => {
      const toggle = root.locator('[data-accordion-toggle]').first();
      const before = await toggle.getAttribute('aria-expanded');
      await toggle.click();
      const expanded = before === 'true' ? 'false' : 'true';
      await expect(toggle).toHaveAttribute('aria-expanded', expanded);
      const panel = root.locator('.g-accordion-panel').first();
      await (expanded === 'true' ? expect(panel).toBeVisible() : expect(panel).toBeHidden());
      // Keyboard: Enter on the focused toggle switches it back.
      await toggle.focus();
      await page.keyboard.press('Enter');
      await expect(toggle).toHaveAttribute('aria-expanded', before ?? 'false');
    },
  },
  dynamictabs: {
    root: '[data-dynamic-tabs]',
    usable: atLeast('.nav-link', 2),
    state: (root) => attributes(root, '.nav-link', 'aria-selected'),
    act: async (page, root) => {
      const tabs = root.locator('.nav-link');
      await tabs.nth(1).click();
      await expect(tabs.nth(1)).toHaveAttribute('aria-selected', 'true');
      await expect(tabs.nth(0)).toHaveAttribute('aria-selected', 'false');
      await expect(root.locator('.g-dynamic-tab-panel').nth(1)).toBeVisible();
      await expect(root.locator('.g-dynamic-tab-panel').nth(0)).toBeHidden();
    },
  },
  modal: {
    root: '.g-modal-wrap',
    state: async (root) => String(await root.locator('.modal.show').count()),
    act: async (page, root) => {
      const trigger = root.locator('.g-modal-trigger').first();
      await trigger.click();
      const dialog = page.locator('.modal.show');
      await expect(dialog).toHaveCount(1);
      await expect(dialog).toBeVisible();
      // The dialog is fixed over the page (Bootstrap's modal CSS) and takes the focus.
      expect(await dialog.evaluate((d) => getComputedStyle(d).position)).toBe('fixed');
      await expect.poll(() => dialog.evaluate((d) => d.contains(document.activeElement))).toBe(true);
      await page.keyboard.press('Escape');
      await expect(page.locator('.modal.show')).toHaveCount(0);
      await expect.poll(() => trigger.evaluate((t) => t === document.activeElement)).toBe(true);
    },
  },
  contentcarousel: {
    root: '[data-genesis-carousel]',
    usable: atLeast('.g-genesis-carousel-slide', 2),
    state: (root) => attributes(root, '.g-genesis-carousel-slide', 'aria-hidden'),
    // A 5 s interval by default, longer than the stillness check: under load an autoplaying control slid on.
    autonomous: async (root) => (await root.getAttribute('data-autoplay')) === 'enable',
    act: async (page, root) => {
      const slides = root.locator('.g-genesis-carousel-slide');
      const before = await attributes(root, '.g-genesis-carousel-slide', 'aria-hidden');
      await root.locator('[data-carousel-next]').first().click();
      await expect.poll(() => attributes(root, '.g-genesis-carousel-slide', 'aria-hidden')).not.toBe(before);
      // The visible slide is the only one reachable with the keyboard.
      expect(await slides.evaluateAll((els) => els.filter((e) => e.getAttribute('aria-hidden') === 'false' && !(e as HTMLElement).inert).length)).toBe(1);
    },
  },
  testimonialcarousel: {
    root: '.g-testimonial-carousel',
    // The template only prints the arrows with two or more testimonials.
    usable: async (root) => (await root.locator('.g-testimonial-carousel-item').count()) >= 2 && (await root.locator('.g-testimonial-next').isVisible()),
    state: async (root) => (await root.locator('.g-testimonial-carousel-track').getAttribute('style')) ?? '',
    autonomous: async (root) => (await root.getAttribute('data-autoplay')) === 'enable',
    act: async (page, root) => {
      const next = root.locator('.g-testimonial-next');
      const track = root.locator('.g-testimonial-carousel-track');
      const before = await track.getAttribute('style');
      await next.first().click();
      await expect.poll(() => track.getAttribute('style')).not.toBe(before);
    },
  },
  imagecarousel: {
    root: '.g-imagecarousel .carousel',
    usable: atLeast('.carousel-item', 2),
    state: (root) => root.locator('.carousel-item').evaluateAll((els) => String(els.findIndex((e) => e.classList.contains('active')))),
    // Its interval (4.5 s by default) is longer than the stillness check.
    autonomous: async (root) => (await root.getAttribute('data-bs-ride')) === 'carousel',
    act: async (page, root) => {
      const active = () => root.locator('.carousel-item').evaluateAll((els) => els.findIndex((e) => e.classList.contains('active')));
      const before = await active();
      await root.locator('.carousel-control-next').click();
      await expect.poll(active, { timeout: 5000 }).not.toBe(before);
    },
  },
  advancedtable: {
    root: '[data-advanced-table]',
    usable: async (root) => (await root.locator('[data-table-search]').count()) > 0 && (await root.locator('tbody tr').count()) > 0,
    state: async (root) => String(await root.locator('tbody tr:visible').count()),
    act: async (page, root) => {
      const search = root.locator('[data-table-search]');
      const rows = root.locator('tbody tr:visible');
      const before = await rows.count();
      await search.fill('zz-no-row-matches-this-zz');
      await expect.poll(() => root.locator('tbody tr:visible').evaluateAll((els) => els.filter((e) => !e.querySelector('[colspan]')).length)).toBe(0);
      await search.fill('');
      await expect.poll(() => rows.count()).toBe(before);
    },
  },
  flipbox: {
    root: '[data-flipbox][data-behavior="click"]',
    state: (root) => root.evaluate((e) => String(e.classList.contains('is-flipped'))),
    act: async (page, root) => {
      // A corner of the card: a click on a link in the content follows the link and does not flip (by design).
      await root.click({ position: { x: 4, y: 4 } });
      await expect(root).toHaveClass(/is-flipped/);
      await root.click({ position: { x: 4, y: 4 } });
      await expect(root).not.toHaveClass(/is-flipped/);
    },
  },
  animatednumber: {
    root: '[data-animated-number]',
    instances: 1,
    usable: async (root) => /^\d+$/.test((await root.getAttribute('data-number')) ?? '') && !(await root.getAttribute('data-fraction')),
    state: async () => '',
    act: async (page, root) => {
      const number = await root.getAttribute('data-number');
      await root.scrollIntoViewIfNeeded();
      // It ends on the configured number (digits only: separators are a setting).
      await expect.poll(() => root.locator('.g-animated-number-value').evaluate((e) => (e.textContent ?? '').replace(/\D/g, '')), { timeout: 8000 }).toBe(number);
    },
  },
};

const PAGES = showcasePages().filter((p) => BEHAVIOURS[p.name]);

/** The first visible, usable instance of every scenario section. */
const sectionRoots = async (page: Page, behaviour: Behaviour): Promise<Locator[]> => {
  const sections = page.locator('[data-showcase-scenario-section]');
  const roots: Locator[] = [];
  for (let i = 0; i < (await sections.count()); i++) {
    const root = sections.nth(i).locator(behaviour.root).first();
    if ((await root.count()) && (await root.isVisible()) && (!behaviour.usable || (await behaviour.usable(root)))) roots.push(root);
  }
  return roots;
};

for (const showcase of PAGES) {
  test(`${showcase.theme}/${showcase.slug}`, { tag: ['@functional', `@${showcase.origin}`] }, async ({ page, problems }, testInfo) => {
    const behaviour = BEHAVIOURS[showcase.name];
    await openShowcasePage(page, showcase);
    const roots = await sectionRoots(page, behaviour);
    test.skip(!roots.length, `No usable ${behaviour.root} on the page (no scenario has enough content, or the theme replaces the particle with markup of its own)`);

    // Isolation: the next instance keeps its state while the first one is used.
    // An instance that changes by itself (autoplay) cannot show a leak: the first one that holds still for 1.5 s.
    let other: Locator | undefined;
    let otherBefore = '';
    if ((behaviour.instances ?? 2) > 1) {
      for (const candidate of roots.slice(1)) {
        if (behaviour.autonomous && (await behaviour.autonomous(candidate))) continue;
        const before = await behaviour.state(candidate);
        await page.waitForTimeout(1500);
        if ((await behaviour.state(candidate)) === before) {
          other = candidate;
          otherBefore = before;
          break;
        }
      }
    }
    await behaviour.act(page, roots[0]);
    if (other) {
      expect(await behaviour.state(other), 'Another instance on the page changed').toBe(otherBefore);
    }
    await report(testInfo, showcase as ShowcasePage, problems.findings);
  });
}
