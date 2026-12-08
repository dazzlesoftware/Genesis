<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles;

use PHPUnit\Framework\TestCase;

/**
 * Parallax of Carmine and Verbatim (themes/<theme>/common/particles/parallax.html.twig): each item names a section, and
 * the script called setAttribute() on document.getElementById() of it, which threw "Cannot read properties of null
 * (reading 'setAttribute')" on every page without that section (particle showcase, layout checks). The script now runs
 * in a function (its helper was a global, redeclared by a second instance) and skips a missing section.
 */
final class ThemeParallaxGuardTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function templates(): iterable
    {
        foreach (glob(GENESIS_ROOT . '/themes/*/common/particles/parallax.html.twig') ?: [] as $file) {
            if (str_contains((string) file_get_contents($file), 'setAttributes(document.getElementById(')) {
                yield basename(\dirname($file, 3)) => [$file];
            }
        }
    }

    public function testTheThemesHaveTheParticle(): void
    {
        self::assertGreaterThanOrEqual(2, iterator_count(self::templates()));
    }

    /**
     * @dataProvider templates
     */
    public function testAMissingSectionIsSkipped(string $file): void
    {
        $twig = (string) file_get_contents($file);
        self::assertSame(1, preg_match('#<script>(.*?)</script>#s', $twig, $m), 'one script');
        $script = $m[1];

        self::assertMatchesRegularExpression('#^\s*(//[^\n]*\n\s*)*\(function \(\) \{#', $script, 'the script runs in a function');
        self::assertMatchesRegularExpression('#\}\)\(\);\s*$#', $script, 'the function is called');
        $guard = strpos($script, 'if (!el)');
        self::assertNotFalse($guard, 'a missing section is skipped');
        self::assertLessThan(strpos($script, 'el.setAttribute('), $guard, 'checked before setAttribute()');
    }
}
