<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles;

use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Theme particle links whose only content is an icon or an image had no accessible name (axe link-name on the full
 * pages of the particle showcase, docs/testing/PARTICLE_SHOWCASE.md). Each case renders the particle with the
 * settings of the theme's demo and checks every matching link has a name: aria-label, text, or an image alt.
 *
 * - Newsletter (8 themes): the submit link without button text showed only its icon; now "Subscribe".
 * - Link overlays (115 links in Latest News, Latest Blogs, Case Studies, Team, Swiper, Media Quotes, Recent Reviews,
 *   Activities): an empty <a> stretched over a card; now named by the item's title, else "Read more".
 *
 * @group theme-particles
 */
final class ThemeLinkNameTest extends IntegrationTestCase
{
    /**
     * @return iterable<string, array{string, string, array<string, mixed>, string}>
     */
    public static function links(): iterable
    {
        foreach (glob(GENESIS_ROOT . '/themes/*/common/particles/newsletter.html.twig') ?: [] as $file) {
            $twig = (string) file_get_contents($file);
            // The link variant (the others submit with a <button>, or show the link only with button text).
            if (str_contains($twig, '<a class="g-newsletter-button-submit') && !str_contains($twig, '{% if particle.buttontext %}')) {
                $theme = basename(\dirname($file, 3));
                yield "{$theme}/newsletter, icon-only submit" => [$theme, 'newsletter', ['buttontext' => '', 'buttonicon' => 'fa fa-paper-plane'], 'g-newsletter-button-submit'];
            }
        }
        $news = ['items' => [['title' => 'Harbour <b>news</b>', 'url' => '#harbour', 'image' => ''], ['title' => '', 'url' => '#untitled', 'image' => '']]];
        yield 'akari/latestnews, link overlays' => ['akari', 'latestnews', ['cases' => [['title' => 'All'] + $news]], 'g-latestnews-link-overlay'];
        yield 'alchemy/latestblogs, link overlays' => ['alchemy', 'latestblogs', $news, 'g-latestblogs-link-overlay'];
    }

    /**
     * Every empty link overlay of every theme template is named (the rendered cases above cover the expression).
     */
    public function testEveryEmptyLinkOverlayIsNamed(): void
    {
        $overlays = 0;
        foreach (glob(GENESIS_ROOT . '/themes/*/common/particles/*.twig') ?: [] as $file) {
            preg_match_all('#<a\s[^>]*-link-overlay"[^>]*></a>#', (string) file_get_contents($file), $matches);
            foreach ($matches[0] as $link) {
                $overlays++;
                self::assertStringContainsString('aria-label="', $link, basename(\dirname($file, 3)) . '/' . basename($file) . ': ' . $link);
            }
        }
        self::assertGreaterThanOrEqual(100, $overlays);
    }

    /**
     * @dataProvider links
     * @param array<string, mixed> $attributes
     */
    public function testLinksAreNamed(string $theme, string $particle, array $attributes, string $class): void
    {
        $renderer = $this->bootTheme('default', $theme);
        $html = $renderer->getContent(['type' => 'particle', 'subtype' => $particle, 'id' => "{$particle}-1", 'attributes' => $attributes + ['enabled' => true]], ['content' => ''])->toString();

        $document = new \DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?>' . $html);
        libxml_clear_errors();
        $links = (new \DOMXPath($document))->query("//a[contains(concat(' ', normalize-space(@class), ' '), ' {$class} ')]");
        self::assertNotFalse($links);
        self::assertGreaterThan(0, $links->length, "The {$class} link is rendered.");
        foreach ($links as $link) {
            \assert($link instanceof \DOMElement);
            self::assertNotSame('', self::name($link), "{$class}: the link has an accessible name.");
        }
    }

    /** aria-label, else the text, else the alt of its images (the parts of the name axe computes for these links). */
    private static function name(\DOMElement $link): string
    {
        $name = trim($link->getAttribute('aria-label')) ?: trim($link->getAttribute('title')) ?: trim($link->textContent);
        foreach ($name === '' ? $link->getElementsByTagName('img') : [] as $image) {
            \assert($image instanceof \DOMElement);
            $name .= trim($image->getAttribute('alt'));
        }

        return $name;
    }
}
