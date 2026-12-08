<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles;

use PHPUnit\Framework\TestCase;

/**
 * Filter navigation of Latest News, Team and Social Feed (themes/<theme>/common/scss/<theme>/particles/): the nav was
 * `flex: 1 0 auto` (never shrinks) with its items on one line, so many or long filter names widened the page
 * (particle showcase: 99..2666 px in a 1440 px viewport, every scenario of 11 themes). It now shrinks and wraps.
 */
final class ThemeFilterNavWrapTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function navs(): iterable
    {
        foreach (['latestnews', 'team', 'socialfeed'] as $particle) {
            foreach (glob(GENESIS_ROOT . "/themes/*/common/scss/*/particles/_{$particle}.scss") ?: [] as $file) {
                if (str_contains((string) file_get_contents($file), ".g-{$particle}-nav {")) {
                    yield basename(\dirname($file, 5)) . "/{$particle}" => [$file, ".g-{$particle}-nav"];
                }
            }
        }
    }

    public function testTheThemesHaveTheNavs(): void
    {
        self::assertGreaterThanOrEqual(15, iterator_count(self::navs()));
    }

    /**
     * @dataProvider navs
     */
    public function testTheNavShrinksAndWraps(string $file, string $nav): void
    {
        $scss = (string) file_get_contents($file);
        $start = (int) strpos($scss, "{$nav} {");
        $head = substr($scss, $start, 400);

        self::assertStringNotContainsString('flex: 1 0 auto', $head, 'the nav can shrink');
        if (str_contains($head, 'flex: 1 1 auto')) {
            self::assertStringContainsString('min-width: 0', $head, 'below its content width');
            $container = strpos($scss, "{$nav}-container {", $start);
            if ($container !== false && str_contains(substr($scss, $container, 200), 'display: flex;')) {
                self::assertStringContainsString('flex-wrap: wrap', substr($scss, $container, 200), 'its items wrap');
            }
        }
    }
}
