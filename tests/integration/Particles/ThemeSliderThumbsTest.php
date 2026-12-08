<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles;

use PHPUnit\Framework\TestCase;

/**
 * Slider (Aquila, Atelier) and Comments (Atelier) scripts: thumbsSwiper was declared with `let` inside
 * `if (thumbs) { ... }` and used after it in the slider options, so every slider threw "thumbsSwiper is not defined"
 * and never started (particle showcase, layout checks). `thumbs` was the string "true"/"false", always truthy. The
 * bundled Swiper (genesis-assets://js/swiper.js) has no Thumbs module: the thumbnails are kept in step by hand.
 */
final class ThemeSliderThumbsTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function scripts(): iterable
    {
        foreach (glob(GENESIS_ROOT . '/themes/*/common/js/*.init.js') ?: [] as $file) {
            if (str_contains((string) file_get_contents($file), 'thumbsSwiper')) {
                yield basename(\dirname($file, 3)) . '/' . basename($file) => [$file];
            }
        }
    }

    public function testTheThemesHaveTheScripts(): void
    {
        self::assertGreaterThanOrEqual(3, iterator_count(self::scripts()));
    }

    /**
     * @dataProvider scripts
     */
    public function testThumbsSwiperIsInScopeAndSyncedByHand(string $file): void
    {
        $js = str_replace("\r\n", "\n", (string) file_get_contents($file));

        self::assertDoesNotMatchRegularExpression('#\blet thumbsSwiper = new Swiper#', $js, 'not declared inside the if');
        self::assertMatchesRegularExpression('#let thumbsSwiper = null;\s*\n\s*let thumbsEl = [^\n]+;\s*\n\s*if \(thumbs && thumbsEl\)#', $js, 'declared before the if');
        self::assertMatchesRegularExpression("#let thumbs = container\\.dataset\\.\\w+ === 'true';#", $js, 'the "false" string is off');
        self::assertDoesNotMatchRegularExpression('#thumbs:\s*\{\s*swiper:#', $js, 'no Thumbs module option (not in the bundled Swiper)');
        self::assertStringContainsString("slideSwiper.on('slideChange', function () { thumbsSwiper.slideTo(slideSwiper.realIndex); });", $js);
    }
}
