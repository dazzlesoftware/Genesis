<?php

declare(strict_types=1);

namespace Genesis\Tests\PHP83;

use PHPUnit\Framework\TestCase;

/**
 * Regression: on WordPress, Genesis's own Twig environment had no time zone (the code was commented out
 * with a FIXME), so the date filter printed UTC times: WordPress runs PHP in UTC and keeps the site's time
 * zone in its settings. Timber sets it only on its own environment (timber/loader/twig).
 *
 * The WordPress theme class needs WordPress and Timber to load, so the source is checked.
 */
final class WordPressTwigTimezoneTest extends TestCase
{
    public function testGenesisTwigUsesTheSiteTimezone(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/src/platforms/wordpress/classes/Genesis/Framework/Theme.php');
        self::assertIsString($source);

        self::assertSame(1, preg_match('/function extendTwig\(.*?\n    }\n/s', $source, $match));
        $body = preg_replace('#^\s*//.*$#m', '', $match[0]);
        self::assertMatchesRegularExpression('/getExtension\(CoreExtension::class\)/', $body);
        self::assertMatchesRegularExpression('/->setTimezone\(\\\\wp_timezone(?:_string)?\(\)\)/', $body);
        self::assertStringContainsString('use Twig\\Extension\\CoreExtension;', $source);
    }
}
