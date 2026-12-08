<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles;

use PHPUnit\Framework\TestCase;

/**
 * The default logo SVG of Castora, Morphos and Relic kept the ids of the drawing program (id="Logo", ...): a page with
 * the logo in the header and the mobile menu had duplicate ids (particle showcase, duplicate-id check). The SVGs do
 * not refer to them; theme logo defaults carry no ids.
 */
final class ThemeLogoSvgIdTest extends TestCase
{
    public function testDefaultLogoSvgsHaveNoIds(): void
    {
        $files = glob(GENESIS_ROOT . '/themes/*/common/config/default/particles/logo.yaml') ?: [];
        self::assertNotEmpty($files);
        foreach ($files as $file) {
            foreach (preg_split('/\R/', (string) file_get_contents($file)) ?: [] as $line) {
                if (str_starts_with($line, 'svg:')) {
                    self::assertDoesNotMatchRegularExpression('#\sid=\\\\?"#', $line, $file);
                }
            }
        }
    }
}
