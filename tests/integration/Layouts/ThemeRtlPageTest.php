<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Layouts;

use Genesis\Framework\Platform;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersThemePages;
use Symfony\Component\Yaml\Yaml;

/**
 * A theme page in a right-to-left language links the mirrored stylesheets: the prebuilt Genesis Core copy
 * (genesis-core-rtl.css) and the theme stylesheets compiled into -rtl.css files, from the real Argon SCSS.
 * Regression: right-to-left sites got the left-to-right stylesheets.
 */
final class ThemeRtlPageTest extends IntegrationTestCase
{
    use RendersThemePages;

    public function testArgonInARightToLeftLanguage(): void
    {
        $details = self::platformDetails('argon');
        $details['configuration']['css']['target'] = 'genesis-media://css-compiled';
        $this->siteFile('themes/test/genesis/theme.yaml', Yaml::dump($details, 10));
        $this->siteFile('theme/config/default/layout.yaml', (string) file_get_contents(GENESIS_ROOT . '/themes/argon/common/layouts/default.yaml'));
        Platform::$media = 'tests/.sites/.cache/argon/media';
        if (!is_dir(GENESIS_ROOT . '/' . Platform::$media)) {
            mkdir(GENESIS_ROOT . '/' . Platform::$media, 0777, true);
        }
        $theme = $this->bootTheme('default', 'argon');
        $theme->setLayout('default', true);
        $this->genesis['page']->direction = 'rtl';

        $html = $theme->render('index.html.twig', ['page_content' => '<p>محتوى</p>']);

        preg_match_all('/<link rel="stylesheet" href="([^"]+)"/', $html, $links);
        $local = array_values(array_filter($links[1], static fn (string $href): bool => !preg_match('#^(https?:)?//#', $href)));
        $names = array_map(static fn (string $href): string => basename((string) parse_url($href, PHP_URL_PATH)), $local);

        self::assertContains('genesis-core-rtl.css', $names);
        self::assertContains('genesis-core-responsive-rtl.css', $names);
        self::assertContains('argon-rtl.css', $names);
        self::assertNotContains('genesis-core.css', $names);
        self::assertNotContains('argon.css', $names);

        foreach ($local as $href) {
            $path = GENESIS_ROOT . parse_url($href, PHP_URL_PATH);
            self::assertFileExists($path);
            if (str_ends_with($path, '-rtl.css')) {
                self::assertDoesNotMatchRegularExpression('#/\*!?\s*rtl:#', (string) file_get_contents($path), "The directives are applied: {$href}");
            }
        }
        $argon = (string) file_get_contents(GENESIS_ROOT . '/tests/.sites/.cache/argon/media/css-compiled/argon-rtl.css');
        self::assertGreaterThan(1000, strlen($argon));
        $ltr = GENESIS_ROOT . '/tests/.sites/.cache/argon/media/css-compiled/argon.css';
        if (is_file($ltr)) {
            self::assertNotSame((string) file_get_contents($ltr), $argon);
        }
    }
}
