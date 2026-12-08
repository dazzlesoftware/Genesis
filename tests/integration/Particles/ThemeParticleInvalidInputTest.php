<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles;

use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Theme particles render settings outside their blueprint's range instead of failing the page. Found by the particle
 * showcase ("invalid" and "populated" scenarios, docs/testing/PARTICLE_SHOWCASE.md):
 *
 * - Lists, Accordion Slider, Simple Menu, Flipping Cards: "items per row" of 0 or text made |batch() throw
 *   (array_chunk() length 0, ceil() of a string);
 * - Swiper Carousel: an unknown layout included a missing template;
 * - Chartist: chart data containing "</…" ended the inline script, and the page failed to render.
 *
 * @group theme-particles
 */
final class ThemeParticleInvalidInputTest extends IntegrationTestCase
{
    /**
     * @return iterable<string, array{string, string, array<string, mixed>}>
     */
    public static function invalidSettings(): iterable
    {
        $items = [['title' => 'One', 'text' => 'One'], ['title' => 'Two', 'text' => 'Two'], ['title' => 'Three', 'text' => 'Three']];
        foreach (['aeonix', 'carmine', 'elara', 'mosaic', 'mythara', 'nectarion', 'omicron', 'quark', 'valora', 'verbatim'] as $theme) {
            yield "{$theme}/lists, 0 per row" => [$theme, 'lists', ['displayitems' => 0, 'items' => $items]];
        }
        yield 'castora/accordionslider, 0 per row' => ['castora', 'accordionslider', ['displayitems' => 0, 'items' => $items]];
        foreach (['bastion', 'citrine', 'relic', 'umber'] as $theme) {
            yield "{$theme}/simplemenu, text columns" => [$theme, 'simplemenu', ['cols' => 'abc', 'items' => $items]];
        }
        yield 'axiom/flippingcards, text columns' => ['axiom', 'flippingcards', ['cols' => 'abc', 'items' => $items]];
        foreach (['bastion', 'citrine', 'morphos', 'relic', 'umber'] as $theme) {
            yield "{$theme}/swipercarousel, unknown layout" => [$theme, 'swipercarousel', ['layout' => 'unknown', 'items' => $items]];
        }
        // Pulse added 0 to number settings ("string + int" TypeError for text): now |int.
        yield 'pulse/sidebarnav, text levels' => ['pulse', 'sidebarnav', ['source' => 'manual', 'startLevel' => 'abc', 'maxLevels' => 'x', 'visible' => 'y', 'items' => $items]];
        yield 'pulse/mediagrid, text columns and rows' => ['pulse', 'mediagrid', ['maxcolumns' => 'abc', 'rows' => 'x', 'items' => $items]];
        yield 'pulse/mediafeatured, text up next' => ['pulse', 'mediafeatured', ['upnext' => 'abc', 'items' => $items]];
        yield 'pulse/categorycards, text columns' => ['pulse', 'categorycards', ['maxcolumns' => 'abc', 'items' => $items]];
        yield 'krypton/chartist, closing tag in the data' => ['krypton', 'chartist', ['labelsData' => "'Mon', '</script><b>x</b>'", 'seriesData' => '[1, 2]']];
    }

    /**
     * @dataProvider invalidSettings
     * @param array<string, mixed> $attributes
     */
    public function testInvalidSettingsStillRender(string $theme, string $particle, array $attributes): void
    {
        $renderer = $this->bootTheme('default', $theme);
        $block = $renderer->getContent(['type' => 'particle', 'subtype' => $particle, 'id' => "{$particle}-1", 'attributes' => $attributes + ['enabled' => true]], ['content' => '']);
        $html = $block->toString();

        self::assertStringNotContainsString('while rendering', $html);
        self::assertStringContainsString("{$particle}-1", $html, 'The particle is on the page.');
        // Chartist: the inline script goes to the footer assets, whose HTML parser failed on "</b>" in a script.
    }

    /** Particle showcase (axe link-name): menu items without text were empty, unnamed links. */
    public function testMenuItemsWithoutTextAreSkipped(): void
    {
        foreach (['argon' => 'horizontalmenu', 'relic' => 'simplemenu'] as $theme => $particle) {
            $html = $this->bootTheme('default', $theme)->getContent(['type' => 'particle', 'subtype' => $particle, 'id' => "{$particle}-1", 'attributes' => ['enabled' => true, 'cols' => 1, 'items' => [['text' => '', 'link' => '/empty'], ['text' => 'Shown', 'link' => '/shown']]]], ['content' => ''])->toString();

            self::assertStringNotContainsString('/empty', $html, "{$theme}/{$particle}");
            self::assertStringContainsString('/shown', $html, "{$theme}/{$particle}");

            $none = $this->bootTheme('default', $theme)->getContent(['type' => 'particle', 'subtype' => $particle, 'id' => "{$particle}-2", 'attributes' => ['enabled' => true]], ['content' => ''])->toString();
            self::assertStringNotContainsString('while rendering', $none, "{$theme}/{$particle} without items");
        }
    }
}
