<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles;

use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Relic Mini Player: the quote of data-miniplayer-audio-track closed only for a "local" or "external" source, so any
 * other value left the attribute open and the following markup became part of a URL the browser requested (particle
 * showcase, invalid-input scenarios); the URL, artist and title were not escaped.
 *
 * @group theme-particles
 */
final class ThemeMiniplayerMarkupTest extends IntegrationTestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function sources(): iterable
    {
        yield 'no source' => ['', ''];
        yield 'unknown source' => ['ftp', ''];
        yield 'external with a quote' => ['external', 'https://example.test/a.mp3?x=" onclick="alert(1)'];
    }

    /**
     * @dataProvider sources
     */
    public function testItemMarkupStaysWellFormed(string $source, string $expectedTrack): void
    {
        $item = [
            'source' => $source,
            'externalurl' => 'https://example.test/a.mp3?x=" onclick="alert(1)',
            'localurl' => '',
            'cover' => '',
            'artist' => 'Band " onmouseover="alert(1)',
            'tracktitle' => 'Song',
        ];
        $renderer = $this->bootTheme('default', 'relic');
        $html = $renderer->getContent([
            'type' => 'particle',
            'subtype' => 'miniplayer',
            'id' => 'miniplayer-1',
            'attributes' => ['enabled' => true, 'items' => [$item]],
        ], ['content' => ''])->toString();

        $document = new \DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?>' . $html);
        libxml_clear_errors();
        $xpath = new \DOMXPath($document);
        $items = $xpath->query("//div[contains(concat(' ', normalize-space(@class), ' '), ' g-miniplayer-item ')]");
        self::assertNotFalse($items);
        self::assertSame(1, $items->length);
        $element = $items->item(0);
        \assert($element instanceof \DOMElement);

        self::assertSame($expectedTrack, $element->getAttribute('data-miniplayer-audio-track'));
        self::assertFalse($element->hasAttribute('onclick'));
        self::assertFalse($element->hasAttribute('onmouseover'));
        // The artwork image is a child of the item, not swallowed by an open attribute.
        self::assertSame(1, $xpath->query(".//img[contains(@class, 'g-miniplayer-artwork')]", $element)?->length);
        if ($source === 'external') {
            self::assertSame('Band " onmouseover="alert(1)', $element->getAttribute('data-miniplayer-audio-artist'));
        }
    }
}
