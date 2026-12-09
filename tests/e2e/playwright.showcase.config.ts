import { defineConfig, devices, type Project } from '@playwright/test';

/**
 * Genesis Particle Showcase browser tests (docs/testing/PARTICLE_SHOWCASE.md). No CMS, no Docker: the static pages of
 * `php bin/showcase build` (tests/.showcase) are served by PHP's built-in server on 127.0.0.1 (tests/showcase/router.php),
 * started and stopped by Playwright.
 *
 * Projects: showcase-<browser>-<viewport>. Selection by environment:
 *   SHOWCASE_BROWSERS   chromium,firefox,webkit                  (default chromium)
 *   SHOWCASE_VIEWPORTS  standard | full | breakpoints | 390,1440  (default standard: 390, 768, 1440)
 *   SHOWCASE_THEMES, SHOWCASE_PARTICLES, SHOWCASE_PAGES, SHOWCASE_MATCH  which built pages to test (support/showcase.ts)
 *   SHOWCASE_PORT       (default 18090)    SHOWCASE_PHP  php binary (default php)
 */

const port = Number(process.env.SHOWCASE_PORT ?? 18090);
const browsers = { chromium: devices['Desktop Chrome'], firefox: devices['Desktop Firefox'], webkit: devices['Desktop Safari'] } as const;

/** Widths named in the brief, and every Genesis grid breakpoint (30/48/60/75 rem) minus one, at and plus one pixel. */
const FULL = [320, 375, 390, 414, 576, 768, 820, 992, 1024, 1200, 1280, 1440, 1920, 2560, 3840];
const BREAKPOINTS = [479, 480, 481, 767, 768, 769, 959, 960, 961, 1199, 1200, 1201];

function widths(): number[] {
  const value = process.env.SHOWCASE_VIEWPORTS ?? 'standard';
  if (value === 'standard') return [390, 768, 1440];
  if (value === 'full') return [...new Set([...FULL, ...BREAKPOINTS])].sort((a, b) => a - b);
  if (value === 'breakpoints') return BREAKPOINTS;
  return value.split(',').map((v) => Number(v.trim())).filter((v) => v > 0);
}

const onlyBrowsers = (process.env.SHOWCASE_BROWSERS ?? 'chromium').split(',').map((v) => v.trim());
const projects: Project[] = [];
for (const [browser, device] of Object.entries(browsers)) {
  if (!onlyBrowsers.includes(browser)) continue;
  for (const width of widths()) {
    const mobile = width < 768;
    const height = width < 768 ? 844 : width < 1200 ? 1024 : 900;
    projects.push({
      name: `showcase-${browser}-${width}`,
      metadata: { browser, width },
      use: {
        ...device,
        viewport: { width, height },
        deviceScaleFactor: 1,
        // Firefox does not support isMobile.
        isMobile: mobile && browser !== 'firefox',
        hasTouch: mobile,
      },
    });
  }
}

export default defineConfig({
  testDir: './specs/showcase',
  outputDir: './artifacts/showcase/test-results',
  snapshotPathTemplate: '{testDir}/__screenshots__/{platform}/{projectName}/{arg}{ext}',
  // Baselines are created deliberately (npm run showcase -- --update-snapshots=missing) and reviewed, never on a failing run.
  updateSnapshots: 'none',
  fullyParallel: true,
  forbidOnly: !!process.env.CI,
  retries: 0,
  workers: process.env.SHOWCASE_WORKERS ? Number(process.env.SHOWCASE_WORKERS) : '50%',
  timeout: 120_000,
  expect: {
    timeout: 15_000,
    toHaveScreenshot: { maxDiffPixelRatio: 0.01, animations: 'disabled', caret: 'hide', scale: 'css' },
  },
  reporter: [
    ['list'],
    ['html', { outputFolder: './artifacts/showcase/html-report', open: 'never' }],
    ['json', { outputFile: './artifacts/showcase/results.json' }],
    ['junit', { outputFile: './artifacts/showcase/junit.xml' }],
  ],
  use: {
    baseURL: `http://127.0.0.1:${port}`,
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
    // Same rendering everywhere: no motion, light scheme, fixed locale and time zone.
    reducedMotion: 'reduce',
    colorScheme: 'light',
    locale: 'en-US',
    timezoneId: 'UTC',
  },
  webServer: {
    // 127.0.0.1 only; static files only (router.php), stopped when the run ends.
    command: `${process.env.SHOWCASE_PHP ?? 'php'} -S 127.0.0.1:${port} tests/showcase/router.php`,
    cwd: '../..',
    url: `http://127.0.0.1:${port}/tests/.showcase/index.html`,
    // One PHP process serves one request at a time: pages with hundreds of images (Omicron Mosaic: 248) and several
    // test workers had their requests reset on CI. PHP runs worker processes on Linux and macOS (not on Windows).
    env: { PHP_CLI_SERVER_WORKERS: process.env.PHP_CLI_SERVER_WORKERS ?? '8' },
    reuseExistingServer: !process.env.CI,
    timeout: 30_000,
  },
  projects,
});
