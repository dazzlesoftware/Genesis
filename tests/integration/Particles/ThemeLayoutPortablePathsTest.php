<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles;

use PHPUnit\Framework\TestCase;

/**
 * Omicron's home layout referenced its images as "templates/genesis_omicron/images/..." in SVG xlink:href: a Joomla
 * folder, so the images were missing on WordPress, Grav and phpBB, and on any Joomla page below the site root (full
 * pages of the particle showcase, HTTP 404). Layout presets use theme streams; the |html filter resolves them in src
 * and href (not in xlink:href, so the SVG images use the SVG 2 href attribute).
 */
final class ThemeLayoutPortablePathsTest extends TestCase
{
    public function testLayoutPresetsUseNoPlatformTemplateFolders(): void
    {
        $layouts = glob(GENESIS_ROOT . '/themes/*/common/layouts/*.yaml') ?: [];
        self::assertNotEmpty($layouts);
        foreach ($layouts as $file) {
            $yaml = (string) file_get_contents($file);
            self::assertDoesNotMatchRegularExpression('#(src|href)=\\\\?"(/)?templates/#', $yaml, $file);
            self::assertDoesNotMatchRegularExpression('#xlink:href=\\\\?"(?!\\#)#', $yaml, $file . ': xlink:href is not resolved by the |html filter');
        }
    }
}
