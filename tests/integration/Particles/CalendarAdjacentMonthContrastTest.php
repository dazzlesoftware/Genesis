<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles;

use PHPUnit\Framework\TestCase;

/**
 * Calendar particle: the days of the previous and next month are labelled, clickable days, so their text needs 4.5:1
 * (WCAG 1.4.3). A fixed half-transparent grey gave 1.8:1 on white (particle showcase, placement-halves); the colour
 * is muted from the text colour instead, which keeps the contrast on light and dark sections.
 */
final class CalendarAdjacentMonthContrastTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function stylesheets(): iterable
    {
        yield 'engine' => [GENESIS_ROOT . '/engines/common/genesis-core/css-compiled/genesis-core.css'];
        yield 'admin' => [GENESIS_ROOT . '/platforms/common/css-compiled/g-admin.css'];
    }

    /**
     * @dataProvider stylesheets
     */
    public function testAdjacentMonthDaysAreMutedFromTheTextColour(string $file): void
    {
        $css = (string) file_get_contents($file);
        self::assertSame(1, preg_match_all('/\.day\.adjacent-month[^{]*\{([^}]*)\}/', $css, $rules), 'one rule for the adjacent-month days');
        self::assertMatchesRegularExpression('/color:\s*color-mix\(in srgb, currentColor (\d+)%, transparent\)/', $rules[1][0]);
        preg_match('/currentColor (\d+)%/', $rules[1][0], $share);
        // 70% of a 7:1 text colour stays above 4.5:1; less would fail on the themes' body text.
        self::assertGreaterThanOrEqual(70, (int) $share[1]);
    }

    /**
     * The engine and the themes that restyle the calendar (rgba(0, 0, 0, 0.3) gave 2.3:1 in seven themes).
     */
    public function testNoSourceUsesAFixedTranslucentColour(): void
    {
        $files = [GENESIS_ROOT . '/engines/common/genesis-core/scss/genesis-core/particles/_calendar.scss', ...(glob(GENESIS_ROOT . '/themes/*/common/scss/*/particles/_calendar.scss') ?: [])];
        $checked = 0;
        foreach ($files as $file) {
            if (!preg_match_all('/adjacent-month\s*\{([^}]*)\}/', (string) file_get_contents($file), $rules)) {
                continue;
            }
            foreach ($rules[1] as $rule) {
                if (preg_match('/(?<![-\w])color:\s*([^;]+);/', $rule, $color)) {
                    ++$checked;
                    self::assertStringNotContainsString('rgba(', $color[1], substr($file, \strlen(GENESIS_ROOT) + 1));
                }
            }
        }
        self::assertGreaterThanOrEqual(8, $checked);
    }
}
