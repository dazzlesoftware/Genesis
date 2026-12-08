<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles;

use PHPUnit\Framework\TestCase;

/**
 * Content Tabs of 20 themes (themes/<theme>/common/particles/contenttabs.html.twig): the script found each panel with
 * tabs.querySelector(link.hash). A tab name with accents or symbols ("Café déjà vu — naïve façade") is percent-encoded
 * in the hash, an invalid selector: "Failed to execute 'querySelector'" stopped the tabs (particle showcase, unicode
 * content). The panel is now the element of the particle whose id is the decoded hash.
 */
final class ThemeContentTabsPanelTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function templates(): iterable
    {
        foreach (glob(GENESIS_ROOT . '/themes/*/common/particles/contenttabs.html.twig') ?: [] as $file) {
            if (str_contains((string) file_get_contents($file), 'g-contenttabs-tab')) {
                yield basename(\dirname($file, 3)) => [$file];
            }
        }
    }

    public function testTheThemesHaveTheParticle(): void
    {
        self::assertGreaterThanOrEqual(20, iterator_count(self::templates()));
    }

    /**
     * @dataProvider templates
     */
    public function testPanelsAreFoundByDecodedId(string $file): void
    {
        $twig = (string) file_get_contents($file);
        if (!str_contains($twig, 'const panels')) {
            self::markTestSkipped('No tab script in this theme.');
        }
        self::assertStringNotContainsString('tabs.querySelector(link.hash)', $twig, 'the hash is not used as a selector');
        self::assertStringContainsString('decodeURIComponent(link.hash.slice(1))', $twig);
        self::assertStringContainsString("[...tabs.querySelectorAll('[id]')].find((el) => el.id === panelId(link))", $twig, 'looked up within the particle');
    }
}
