<?php

namespace Genesis\Tests\PHP83;

use PHPUnit\Framework\TestCase;

/**
 * No legacy upstream branding in the repository (bin/check-legacy-branding.php), and the checker
 * finds what it should.
 */
final class LegacyBrandingTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 2) . '/bin/check-legacy-branding.php';
    }

    public function testTheRepositoryHasNoLegacyBranding(): void
    {
        $findings = genesis_branding_findings(dirname(__DIR__, 2));

        self::assertSame([], $findings, "Legacy branding found:\n" . implode("\n", $findings));
    }

    public function testTheCheckerFindsContentsAndFileNames(): void
    {
        $root = sys_get_temp_dir() . '/genesis-branding-' . bin2hex(random_bytes(4));
        mkdir($root . '/platforms/grav/genesis', 0777, true);
        mkdir($root . '/themes/x/images', 0777, true);
        try {
            file_put_contents($root . '/readme.md', "Built on Gantry 5\nok\n");
            file_put_contents($root . '/themes/x/a.yaml', "link: https://twitter.com/Rocket-Theme\n");
            file_put_contents($root . '/themes/x/images/rockettheme.png', 'PNG');
            file_put_contents($root . '/platforms/grav/genesis/genesis.php', "use RocketTheme\\Toolbox\\Event\\Event;\n// gantry\n");
            file_put_contents($root . '/vendor.php', "url: https://genesis.org\n");

            $findings = genesis_branding_findings($root);
            sort($findings);

            self::assertSame([
                'platforms/grav/genesis/genesis.php:2: // gantry (gantry)',
                'readme.md:1: Built on Gantry 5 (gantry)',
                'themes/x/a.yaml:1: link: https://twitter.com/Rocket-Theme (rockettheme)',
                'themes/x/images/rockettheme.png: file name (rockettheme)',
                'vendor.php:1: url: https://genesis.org (upstream site)',
            ], $findings, 'Grav\'s RocketTheme\\Toolbox is allowed; nothing else.');
        } finally {
            $remove = static function (string $path) use (&$remove): void {
                if (is_dir($path)) {
                    foreach (scandir($path) ?: [] as $name) {
                        if ($name !== '.' && $name !== '..') {
                            $remove("{$path}/{$name}");
                        }
                    }
                    rmdir($path);
                } else {
                    unlink($path);
                }
            };
            $remove($root);
        }
    }
}
