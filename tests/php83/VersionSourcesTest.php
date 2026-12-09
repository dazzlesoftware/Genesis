<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Tests\PHP83;

use PHPUnit\Framework\TestCase;

/**
 * One version for Genesis. The builder takes it from the first line of CHANGELOG.md and writes it into the
 * @version@ tokens of the packages (src/RealLoader.php included); the other files that state it must agree.
 *
 * Regression: the version differed in five places (1.0.0, 5.6.2, 5.6.1, 5.4.0, 5.5), and RealLoader.php held a
 * literal version that no build updated.
 */
final class VersionSourcesTest extends TestCase
{
    public function testEveryVersionSourceAgreesWithTheChangelog(): void
    {
        $root = dirname(__DIR__, 2);
        self::assertSame(1, preg_match('/^# (\d+\.\d+\.\d+)\R/', (string) file_get_contents($root . '/CHANGELOG.md'), $m));
        $version = $m[1];

        self::assertSame($version, trim((string) file_get_contents($root . '/VERSION')), 'VERSION');
        foreach (['package.json', 'platforms/phpbb/genesis/composer.json'] as $file) {
            $json = json_decode((string) file_get_contents("{$root}/{$file}"), true, 512, JSON_THROW_ON_ERROR);
            self::assertSame($version, $json['version'] ?? null, $file);
        }
        $lock = json_decode((string) file_get_contents($root . '/package-lock.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame($version, $lock['version'], 'package-lock.json');
        self::assertSame($version, $lock['packages']['']['version'], 'package-lock.json (root package)');
    }

    public function testTheRuntimeVersionIsWrittenByTheBuild(): void
    {
        $root = dirname(__DIR__, 2);
        $loader = (string) file_get_contents($root . '/src/RealLoader.php');
        self::assertStringContainsString("defineRuntimeConstant('GENESIS_VERSION', '@version@')", $loader);
        self::assertStringContainsString("defineRuntimeConstant('GENESIS_VERSION_DATE', '@versiondate@')", $loader);

        // Every platform build copies src/*.php (RealLoader.php) through the token filter.
        foreach (['joomla', 'wordpress', 'grav', 'phpbb'] as $platform) {
            $xml = (string) file_get_contents("{$root}/bin/builder/build-{$platform}.xml");
            self::assertMatchesRegularExpression(
                '#<filterchain refid="filter" />\s*<fileset dir="\$\{path\.src\}">\s*<include name="\*\.php"/>#',
                $xml,
                "build-{$platform}.xml replaces the version tokens in src/*.php"
            );
        }
    }

    public function testThemesRequireAFrameworkVersionThatExists(): void
    {
        $root = dirname(__DIR__, 2);
        preg_match('/^# (\d+\.\d+\.\d+)/', (string) file_get_contents($root . '/CHANGELOG.md'), $m);

        $problems = [];
        $files = array_merge(glob($root . '/themes/*/joomla/install.php') ?: [], glob($root . '/themes/*/wordpress/functions.php') ?: []);
        foreach ($files as $file) {
            if (preg_match("/requiredGenesisVersion = '([^']+)'/", (string) file_get_contents($file), $required)
                && version_compare($required[1], $m[1], '>')) {
                $problems[] = substr(str_replace('\\', '/', $file), strlen($root) + 1) . " requires {$required[1]}";
            }
        }
        self::assertSame([], $problems);
    }
}
