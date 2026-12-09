<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Tests\PHP83;

use PHPUnit\Framework\TestCase;

/**
 * Genesis pages use the Bootstrap 5 grid. The Bootstrap 2 grid of Joomla 3 (.row-fluid, .span1-12, .offset1-12)
 * is gone, and a selector that matches any class containing "span" or "offset" styles unrelated elements.
 *
 * Regression: engines/joomla/.../breakpoints/_bootstrap.scss, imported by the Joomla stylesheet of every theme,
 * set `[class*="span"] { float: left; margin-left: 20px }` between the md breakpoints. It moved the price of the
 * Aquila, Atelier and Meridian pricing tables (g-pricingtable-price-span) on Joomla tablets.
 */
final class JoomlaLegacyBootstrapCssTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';

    public function testTheJoomlaBreakpointsDoNotImportTheBootstrap2Grid(): void
    {
        $base = self::ROOT . '/engines/joomla/genesis-core/scss/joomla/theme/breakpoints';

        self::assertFileDoesNotExist($base . '/_bootstrap.scss');
        self::assertStringNotContainsString('bootstrap', (string) file_get_contents($base . '/_base.scss'));
    }

    public function testNoStylesheetSelectsEveryClassContainingSpanOrOffset(): void
    {
        // A selector (or one part of a selector list) that starts with the substring match, or a bare Bootstrap 2
        // column class. Scoped forms such as `.row-striped .row-fluid [class*="span"]` match nothing on a
        // Bootstrap 5 page and are allowed.
        $pattern = '/^\s*(?:\[class\*=["\']?(?:span|offset)|\.(?:span|offset)\d+\b)/';
        $found = [];

        foreach (['engines', 'themes'] as $folder) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT . '/' . $folder, \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if ($file->getExtension() !== 'scss' || str_contains($file->getPathname(), DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR)) {
                    continue;
                }
                foreach ((array) file($file->getPathname()) as $number => $line) {
                    if (preg_match($pattern, (string) $line)) {
                        $found[] = substr($file->getPathname(), \strlen(self::ROOT) + 1) . ':' . ($number + 1) . ': ' . trim((string) $line);
                    }
                }
            }
        }

        self::assertSame([], $found, 'Unscoped Bootstrap 2 grid selectors style unrelated elements.');
    }
}
