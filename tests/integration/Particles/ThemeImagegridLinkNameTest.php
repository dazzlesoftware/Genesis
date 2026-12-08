<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles;

use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Image Grid of 46 themes (themes/<theme>/common/particles/imagegrid.html.twig): the image was the link's only content
 * and its alt was the caption, so an item without a caption was an unnamed link (axe link-name on the full pages of
 * the particle showcase). Cognita's items have no caption field at all (title and subtitle), so every link was unnamed.
 * The name is now the caption, else the title or subtitle; an item without any gets "Image <position>".
 *
 * @group theme-particles
 */
final class ThemeImagegridLinkNameTest extends IntegrationTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function themes(): iterable
    {
        foreach (glob(GENESIS_ROOT . '/themes/*/common/particles/imagegrid.html.twig') ?: [] as $file) {
            yield basename(\dirname($file, 3)) => [basename(\dirname($file, 3))];
        }
    }

    public function testTheThemesHaveTheParticle(): void
    {
        self::assertGreaterThanOrEqual(40, iterator_count(self::themes()));
    }

    /**
     * @dataProvider themes
     */
    public function testEveryImageLinkIsNamed(string $theme): void
    {
        $items = [
            ['image' => 'genesis-media://one.jpg', 'linkto' => 'image', 'caption' => 'Harbour <b>view</b>', 'title' => 'Harbour <b>view</b>'],
            ['image' => 'genesis-media://two.jpg', 'linkto' => 'image'],
        ];
        $renderer = $this->bootTheme('default', $theme);
        $html = $renderer->getContent(
            ['type' => 'particle', 'subtype' => 'imagegrid', 'id' => 'imagegrid-1', 'attributes' => ['enabled' => true, 'imagegriditems' => $items, 'imagegridsets' => [['imagegriditems' => $items]]]],
            ['content' => '']
        )->toString();

        $document = new \DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?>' . $html);
        libxml_clear_errors();
        $links = (new \DOMXPath($document))->query('//a[contains(concat(" ", normalize-space(@class), " "), " g-imagegrid-link ")]');
        self::assertNotFalse($links);
        self::assertGreaterThanOrEqual(2, $links->length, 'Both items are rendered.');

        $names = [];
        foreach ($links as $link) {
            \assert($link instanceof \DOMElement);
            $image = $link->getElementsByTagName('img')->item(0);
            $alt = $image instanceof \DOMElement ? trim($image->getAttribute('alt')) : '';
            $name = trim($link->getAttribute('aria-label')) ?: $alt;
            self::assertNotSame('', $name, 'An image link without a caption has a name.');
            $names[] = $name;
        }
        self::assertSame('Harbour view', $names[0], 'The caption (or title) names the image, as text.');
        self::assertSame('Image 2', $names[1], 'An item without a caption or title gets its position.');
    }
}
