<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles;

use PHPUnit\Framework\TestCase;

/**
 * Theme particle scripts (themes/<theme>/common/js/*.init.js) converted from jQuery kept leftovers that threw on every
 * page with the particle (particle showcase, layout checks):
 *  - Gryphon Slideshow: container.parents('.fp-slideshow') and addClass() on a DOM element;
 *  - Firecrest Slider: the forEach callback took `root` but its body used `container` ("container is not defined").
 * The data attributes are the strings "true"/"false": `centeredSlides: container.dataset.sliderCentered` centred
 * every slider, "false" included (Aquila, Atelier, Firecrest, Lucida).
 * Nocturne Promo Content built a selector from a setting (testInlineScriptsDoNotBuildSelectorsFromSettings).
 */
final class ThemeInitScriptLeftoversTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function scripts(): iterable
    {
        foreach (glob(GENESIS_ROOT . '/themes/*/common/js/*.init.js') ?: [] as $file) {
            yield basename(\dirname($file, 3)) . '/' . basename($file) => [$file];
        }
    }

    public function testTheThemesHaveTheScripts(): void
    {
        self::assertGreaterThanOrEqual(10, iterator_count(self::scripts()));
    }

    /**
     * @dataProvider scripts
     */
    public function testNoJqueryLeftovers(string $file): void
    {
        $js = (string) file_get_contents($file);

        self::assertDoesNotMatchRegularExpression('#\bcontainer\.(parents|addClass|removeClass|find|attr|data)\(#', $js);
        self::assertDoesNotMatchRegularExpression('#\.closest\([^)]*\)\.addClass\(#', $js);
    }

    /**
     * @dataProvider scripts
     */
    public function testContainerIsDefinedWhereItIsUsed(string $file): void
    {
        $js = (string) file_get_contents($file);
        if (!preg_match('#forEach\(function \(root\b#', $js) || !str_contains($js, 'container.')) {
            $this->expectNotToPerformAssertions();

            return;
        }

        self::assertMatchesRegularExpression('#\b(let|const|var) container = #', $js);
    }

    /**
     * Nocturne Promo Content passed '#' + the "animation element id" setting to querySelector: an id with a space or a
     * leading digit threw. Inline scripts look elements up by id instead of building a selector from a setting.
     */
    public function testInlineScriptsDoNotBuildSelectorsFromSettings(): void
    {
        $templates = array_merge(
            glob(GENESIS_ROOT . '/themes/*/common/particles/*.twig') ?: [],
            glob(GENESIS_ROOT . '/engines/common/genesis-core/particles/*.twig') ?: []
        );
        self::assertNotEmpty($templates);
        foreach ($templates as $file) {
            self::assertDoesNotMatchRegularExpression("#['\"]\\#\\{\\{ ?particle\\.#", (string) file_get_contents($file), $file);
        }
    }

    /**
     * @dataProvider scripts
     */
    public function testBooleanAttributesAreNotStrings(string $file): void
    {
        $js = (string) file_get_contents($file);

        self::assertDoesNotMatchRegularExpression('#let \w+ = container\.dataset\.\w+(Centered|Loop|Thumbnails|Touchmove);#', $js);
    }
}
