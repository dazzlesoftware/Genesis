<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles;

use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Virelia Product List: the Snipcart "add to cart" links printed the product name, custom id, price and the custom
 * attribute names and values into attributes unescaped (theme templates are not autoescaped), so a quote in a product
 * name broke out of the attribute and could add event handlers (particle showcase, security-attributes scenario).
 * Values are escaped for attributes; an attribute name outside [a-z0-9-] is skipped.
 *
 * @group theme-particles
 */
final class ThemeProductListAttributesTest extends IntegrationTestCase
{
    public function testAddToCartAttributesAreEscaped(): void
    {
        $payload = '" onmouseover="alert(1)" data-xss="1';
        $product = [
            'name' => "Mug {$payload}",
            'customid' => '',
            'brand' => 'Brand',
            'price' => "9.99{$payload}",
            'image' => '',
            'description' => 'A mug.',
            'attributes' => [
                ['name' => 'item-custom1-name', 'value' => "Size {$payload}"],
                ['name' => 'x" onclick="alert(1)', 'value' => 'skipped'],
            ],
        ];
        $renderer = $this->bootTheme('default', 'virelia');
        $html = $renderer->getContent([
            'type' => 'particle',
            'subtype' => 'productlist',
            'id' => 'productlist-1',
            'attributes' => ['enabled' => true, 'categories' => [['name' => 'Kitchen', 'products' => [$product]]]],
        ], ['content' => ''])->toString();

        $document = new \DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?>' . $html);
        libxml_clear_errors();
        $links = (new \DOMXPath($document))->query("//a[contains(@class, 'snipcart-add-item')]");
        self::assertNotFalse($links);
        self::assertGreaterThan(0, $links->length, 'The add to cart links are rendered.');

        foreach ($links as $link) {
            \assert($link instanceof \DOMElement);
            self::assertFalse($link->hasAttribute('onmouseover'), 'No attribute break-out.');
            self::assertFalse($link->hasAttribute('onclick'), 'No attribute break-out from an attribute name.');
            self::assertFalse($link->hasAttribute('data-xss'));
            self::assertSame("Mug {$payload}", $link->getAttribute('data-item-name'));
            self::assertSame("9.99{$payload}", $link->getAttribute('data-item-price'));
            self::assertSame("Size {$payload}", $link->getAttribute('data-item-custom1-name'));
        }
    }
}
