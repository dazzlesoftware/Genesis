<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles;

use PHPUnit\Framework\TestCase;

/**
 * Fixed Header atom of 31 themes (themes/<theme>/common/particles/fixedheader.html.twig): its script passed
 * document.querySelector(<section setting>) straight to Headroom, which threw "Cannot read properties of null
 * (reading 'classList')" on every page whose layout has no such section (particle showcase: every page of apex,
 * omicron, ...), and an invalid selector threw a SyntaxError. The script now runs in a function (no globals: a second
 * instance redeclared its consts) and stops when the section is missing or the selector is invalid.
 */
final class ThemeFixedHeaderGuardTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function templates(): iterable
    {
        foreach (glob(GENESIS_ROOT . '/themes/*/common/particles/fixedheader.html.twig') ?: [] as $file) {
            if (str_contains((string) file_get_contents($file), 'new Headroom')) {
                yield basename(\dirname($file, 3)) => [$file];
            }
        }
    }

    public function testTheThemesHaveTheAtom(): void
    {
        self::assertGreaterThanOrEqual(30, iterator_count(self::templates()));
    }

    /**
     * @dataProvider templates
     */
    public function testHeadroomStartsOnlyOnAnExistingSection(string $file): void
    {
        $twig = (string) file_get_contents($file);
        self::assertSame(1, preg_match('#<script>(.*?)</script>#s', substr($twig, (int) strpos($twig, 'javascript_footer')), $m), 'one script');
        $script = $m[1];

        self::assertMatchesRegularExpression('#^\s*(//[^\n]*\n\s*)*\(function \(\) \{#', $script, 'the script runs in a function');
        self::assertMatchesRegularExpression('#\}\)\(\);\s*$#', $script, 'the function is called');
        self::assertMatchesRegularExpression('#try \{\s*myElement = document\.querySelector\(#', $script, 'an invalid selector is caught');
        $guard = strpos($script, 'if (!myElement)');
        self::assertNotFalse($guard, 'a missing section stops the script');
        self::assertLessThan(strpos($script, 'new Headroom'), $guard, 'checked before Headroom starts');
    }
}
