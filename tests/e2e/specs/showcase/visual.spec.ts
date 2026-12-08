import { test, expect, showcasePages, openShowcasePage } from '../../support/showcase';

/**
 * Visual regression: a screenshot of the "populated" scenario (every field filled, three items) of every page of the
 * visual themes, compared with its reviewed baseline (specs/showcase/__screenshots__/<platform>/<project>/).
 *
 * The visual themes default to three representative ones (SHOWCASE_VISUAL_THEMES to change). Baselines are never
 * updated on a failing run (updateSnapshots: 'none'): create missing ones deliberately with
 * `--update-snapshots=missing`, look at every new image, and commit them with the reason; a changed one is updated only
 * after the difference is understood (docs/testing/PARTICLE_SHOWCASE.md, "Visual baselines").
 */
/** One baseline set: Chromium at a phone and a desktop width (other browsers and widths render fonts differently). */
const VISUAL_PROJECTS = (process.env.SHOWCASE_VISUAL_PROJECTS ?? 'showcase-chromium-390,showcase-chromium-1440').split(',').map((p) => p.trim());
const VISUAL_THEMES = (process.env.SHOWCASE_VISUAL_THEMES ?? 'argon,nocturne,pulse').split(',').map((t) => t.trim());

for (const showcase of showcasePages().filter((p) => VISUAL_THEMES.includes(p.theme) && p.type !== 'atom')) {
  test(`${showcase.theme}/${showcase.slug}`, { tag: ['@visual', `@${showcase.origin}`] }, async ({ page }, testInfo) => {
    test.skip(!VISUAL_PROJECTS.includes(testInfo.project.name), `Visual baselines are kept for ${VISUAL_PROJECTS.join(', ')} only`);
    const section = page.locator('[data-showcase-scenario-section="populated"], [data-showcase-scenario-section="placement-boxed"]').first();
    await openShowcasePage(page, showcase);
    test.skip(!(await section.count()), 'No populated scenario on this page (it renders nothing with content)');
    // A particle with no visible box of its own (Spacer: empty space) has nothing to compare.
    const box = await section.boundingBox();
    test.skip(!box || box.height < 1 || box.width < 1, 'The populated scenario has no visible size');
    // Moving parts are stopped: autoplay timers, CSS animations (reducedMotion + animations: disabled), video.
    // A paused video still shows whichever frame it reached, so videos go back to their poster (load() without
    // autoplay shows the poster until played): the same image on every run and every platform.
    await page.evaluate(async () => {
      document.querySelectorAll('audio').forEach((m) => m.pause());
      const posters: Promise<void>[] = [];
      document.querySelectorAll('video').forEach((v) => {
        v.pause();
        v.autoplay = false;
        v.removeAttribute('autoplay');
        // video.js plays it again when it scrolls into view (activate()) unless autoplay is off.
        v.dataset.videoAutoplay = 'false';
        v.load();
        // load() drops the queued 'pause' event, so the player (video.js) would still show its playing state.
        v.dispatchEvent(new Event('pause'));
        // Until its metadata is loaded again the video has the default size (300 x 150), which moves the layout.
        posters.push(new Promise<void>((resolve) => {
          if (v.readyState >= 1) return resolve();
          v.addEventListener('loadedmetadata', () => resolve(), { once: true });
          v.addEventListener('error', () => resolve(), { once: true });
          setTimeout(resolve, 5000);
        }));
        if (v.poster) {
          const image = new Image();
          image.src = v.poster;
          posters.push(image.decode().catch(() => undefined));
        }
      });
      await Promise.all(posters);
    });
    await section.scrollIntoViewIfNeeded();
    await expect(section).toHaveScreenshot(`${showcase.theme}-${showcase.slug}.png`, {
      // Maps, embeds and remote media are blocked, and a video player (frame, play / pause state) changes while it
      // autoplays: their frames are masked rather than compared.
      mask: [section.locator('iframe, canvas, video, .g-video, .leaflet-container, .g-gmap-canvas')],
    });
  });
}
