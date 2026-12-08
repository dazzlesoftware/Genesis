import type { Locator, Page } from '@playwright/test';
import { test, showcasePages, openShowcasePage, report, isKnown, type Finding } from '../../support/showcase';

/**
 * Hover and focus states of the particle style presets (docs/architecture/particle-design-system.md), which axe does not
 * see: axe measures the page at rest. In every preset scenario (`preset-*`), each link, button and tab is
 *
 * - hovered: its text must keep 4.5:1 (3:1 for large text) on the background behind it, layers and opacity composited;
 * - focused from the keyboard: same contrast, and something visible must change (outline, box shadow, border, background, text colour or
 *   decoration), WCAG 2.4.7;
 * - at rest: its text must not be fully transparent (axe skips such text).
 *
 * A finding a control also has without a preset (the populated scenario: same check, same text colour) comes from the
 * theme's colours, not the preset: it is reported as a warning; so is a colour pair the theme's accepted palette already has
 * at rest (known-findings-baseline.json).
 *
 * Elements on a background image or gradient are not measured (the colour behind the text is unknown).
 *
 *   SHOWCASE_VIEWPORTS=1440 npx playwright test -c playwright.showcase.config.ts --grep @states
 */
const CONTROLS = 'a[href], button, [role="tab"], .btn';
const PER_SCENARIO = 12;

/** Measured in the page: the text contrast of an element in its current state, or null when it cannot be known. */
async function measure(control: Locator): Promise<{ ratio: number; needed: number; colors: string; transparent: boolean } | null> {
  return control.evaluate((el) => {
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = 1;
    const ctx = canvas.getContext('2d', { willReadFrequently: true })!;
    // Any CSS colour (rgb, color(srgb ...), color-mix results) to RGBA through the canvas.
    const rgba = (value: string): number[] => {
      ctx.clearRect(0, 0, 1, 1);
      ctx.fillStyle = '#000';
      ctx.fillStyle = value;
      ctx.fillRect(0, 0, 1, 1);
      const [r, g, b, a] = ctx.getImageData(0, 0, 1, 1).data;
      return [r, g, b, a / 255];
    };
    const over = (top: number[], bottom: number[]): number[] => [0, 1, 2].map((i) => top[i] * top[3] + bottom[i] * (1 - top[3])).concat(1);
    const luminance = (c: number[]): number => {
      const [r, g, b] = c.slice(0, 3).map((v) => {
        const s = v / 255;
        return s <= 0.03928 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4;
      });
      return 0.2126 * r + 0.7152 * g + 0.0722 * b;
    };

    // The text: the element or its first descendant with visible text (an icon button has none: not measured).
    const walker = document.createTreeWalker(el, NodeFilter.SHOW_TEXT, { acceptNode: (n) => (n.textContent?.trim() ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_REJECT) });
    const text = walker.nextNode()?.parentElement;
    if (!text) return null;
    const style = getComputedStyle(text);
    if (style.visibility === 'hidden' || Number.parseFloat(style.fontSize) === 0) return null;

    // Backgrounds from the text up, composited until one is opaque; an image or gradient makes it unknown.
    const layers: number[][] = [];
    let opacity = 1;
    for (let node: Element | null = text; node; node = node.parentElement) {
      const s = getComputedStyle(node);
      opacity *= Number.parseFloat(s.opacity);
      if (s.backgroundImage && s.backgroundImage !== 'none') return null;
      const bg = rgba(s.backgroundColor);
      if (bg[3] > 0) layers.push(bg);
      if (bg[3] >= 1) break;
    }
    let background = [255, 255, 255, 1];
    for (const layer of layers.reverse()) background = over(layer, background);
    const fg = rgba(style.color);
    const foreground = over([fg[0], fg[1], fg[2], fg[3] * opacity], background);
    const [a, b] = [luminance(foreground), luminance(background)].sort((x, y) => y - x);
    const size = Number.parseFloat(style.fontSize);
    const bold = Number.parseInt(style.fontWeight, 10) >= 700;
    const hex = (c: number[]) => '#' + c.slice(0, 3).map((v) => Math.round(v).toString(16).padStart(2, '0')).join('');
    return { ratio: (a + 0.05) / (b + 0.05), needed: size >= 24 || (bold && size >= 18.66) ? 3 : 4.5, colors: `${hex(foreground)} on ${hex(background)}`, transparent: fg[3] * opacity === 0 };
  });
}

/** What a focus indicator can change, for a before / after comparison. */
const look = (control: Locator): Promise<string> => control.evaluate((el) => {
  const s = getComputedStyle(el);
  const outline = s.outlineStyle !== 'none' && Number.parseFloat(s.outlineWidth) > 0 ? `${s.outlineStyle} ${s.outlineWidth} ${s.outlineColor}` : 'none';
  return [outline, s.boxShadow, s.borderColor, s.borderWidth, s.backgroundColor, s.color, s.textDecorationLine].join('|');
});

async function controlsOf(page: Page, scenario: string): Promise<Locator[]> {
  const all = await page.locator(`[data-showcase-scenario-section="${scenario}"]`).locator(CONTROLS).all();
  const visible: Locator[] = [];
  for (const control of all) {
    if (visible.length >= PER_SCENARIO) break;
    // Hidden slides of carousels (inert, aria-hidden) cannot be hovered or focused: not measured.
    if (await control.isVisible() && !(await control.evaluate((el) => !!el.closest('[inert], [aria-hidden="true"]')))) visible.push(control);
  }
  return visible;
}

type Measured = Awaited<ReturnType<typeof measure>>;
interface States { rest: Measured; hover: Measured; focused: boolean; focusChanged: boolean; focus: Measured }

/** A control at rest, hovered, and focused from the keyboard; null when it cannot be hovered as it stands. */
async function statesOf(page: Page, control: Locator): Promise<States | null> {
  try {
    await control.scrollIntoViewIfNeeded({ timeout: 2000 });
    // Covered at its centre (a slide under another, an off-canvas panel): it cannot be hovered, and waiting for it
    // to become hoverable only times out.
    const reachable = await control.evaluate((el) => {
      const r = el.getBoundingClientRect();
      const hit = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2);
      return r.width > 0 && r.height > 0 && !!hit && (el === hit || el.contains(hit));
    });
    if (!reachable) return null;
    await page.mouse.move(0, 0);
    const rest = await measure(control);
    await control.hover({ timeout: 2000 });
    const hover = await measure(control);
    // Keyboard focus (focus-visible): Tab from a focused point just before the control.
    await page.mouse.move(0, 0);
    const before = await look(control);
    await control.evaluate((el) => {
      const anchor = document.createElement('span');
      anchor.tabIndex = -1;
      anchor.dataset.statesAnchor = '';
      el.before(anchor);
      anchor.focus();
    });
    await page.keyboard.press('Tab');
    const focused = await control.evaluate((el) => el === document.activeElement || el.contains(document.activeElement));
    const focusChanged = focused && (await look(control)) !== before;
    const focus = focused ? await measure(control) : null;
    return { rest, hover, focused, focusChanged, focus };
  } catch {
    return null; // covered, off-canvas or moving
  } finally {
    await page.evaluate(() => {
      document.querySelectorAll('[data-states-anchor]').forEach((a) => a.remove());
      (document.activeElement as HTMLElement | null)?.blur();
    });
  }
}

const fails = (m: Measured): m is NonNullable<Measured> => !!m && m.ratio + 0.005 < m.needed;

/** What fails in one state, as finding text (check, message), comparable between scenarios. */
function problemsOf(states: States): Array<[string, string]> {
  const out: Array<[string, string]> = [];
  // At rest, axe measures contrast; it skips fully transparent text, so only that is checked here.
  if (states.rest && states.rest.transparent) out.push(['state:invisible-text', 'the text is fully transparent at rest']);
  if (fails(states.hover)) out.push(['state:hover-contrast', `hover text ${states.hover.colors} is ${states.hover.ratio.toFixed(2)}:1 (needs ${states.hover.needed}:1)`]);
  if (states.focused && !states.focusChanged) out.push(['state:focus-visible', 'keyboard focus changes nothing visible (outline, shadow, border, background, colour, underline)']);
  if (fails(states.focus)) out.push(['state:focus-contrast', `focus text ${states.focus.colors} is ${states.focus.ratio.toFixed(2)}:1 (needs ${states.focus.needed}:1)`]);
  return out;
}

for (const showcase of showcasePages().filter((p) => p.scenarios.some((s) => s.id.startsWith('preset-')))) {
  test(`${showcase.theme}/${showcase.slug}`, { tag: ['@states', `@${showcase.origin}`] }, async ({ page }, testInfo) => {
    // Up to 12 controls in each preset scenario, three states each: more than one page load's worth of time.
    test.setTimeout(300_000);
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await openShowcasePage(page, showcase);
    // The state is measured as soon as it applies, not halfway through a transition.
    await page.addStyleTag({ content: '*, *::before, *::after { transition: none !important; animation: none !important; }' });

    // Without a preset (populated scenario), measured once: a finding is the theme's colours (its palette or Particle
    // Styles defaults), reported as a warning, not the preset's, when a populated control fails the same check with
    // the same text colour (a theme link hover colour fails on the page background as on a preset's surface).
    let themeFindings: Promise<Array<[string, string]>> | undefined;
    const themeProblems = (): Promise<Array<[string, string]>> => (themeFindings ??= (async () => {
      if (!(await page.locator('[data-showcase-scenario-section="populated"]').count())) return [];
      const out: Array<[string, string]> = [];
      for (const control of await controlsOf(page, 'populated')) {
        const states = await statesOf(page, control);
        if (states) out.push(...problemsOf(states));
      }
      return out;
    })());
    // The same colours already accepted at rest for this theme (its palette in known-findings-baseline.json, Vortex's
    // purple page): the theme's, not the preset's.
    const palettePair = (message: string): boolean => {
      const [, fg, bg] = message.match(/text (#[0-9a-f]{6}) on (#[0-9a-f]{6})/) ?? [];
      return !!fg && !!isKnown(showcase, { check: 'a11y:color-contrast', severity: 'error', scenario: 'populated', selector: '', message: `foreground color: ${fg}, background color: ${bg}` });
    };
    const textColour = (message: string): string => message.match(/text (#[0-9a-f]{6}) on/)?.[1] ?? message;
    const labelOf = async (control: Locator): Promise<string> => ((await control.textContent()) ?? '').trim().replace(/\s+/g, ' ').slice(0, 40) || (await control.getAttribute('aria-label')) || 'control';

    const findings: Finding[] = [];
    for (const scenario of showcase.scenarios.filter((s) => s.id.startsWith('preset-'))) {
      const controls = await controlsOf(page, scenario.id);
      for (const control of controls) {
        const label = await labelOf(control);
        const states = await statesOf(page, control);
        if (!states) continue;
        for (const [check, message] of problemsOf(states)) {
          const shared = (await themeProblems()).some(([c, m]) => c === check && (m === message || textColour(m) === textColour(message)))
            || palettePair(message);
          findings.push({ check, severity: shared ? 'warning' : 'error', scenario: scenario.id, selector: label, message: shared ? `${message} (also without a preset: the theme's colours)` : message });
        }
      }
    }
    await report(testInfo, showcase, findings);
  });
}
