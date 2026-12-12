<?php

declare(strict_types=1);

namespace Genesis\Tests\PHP83;

use PHPUnit\Framework\TestCase;

/**
 * The WordPress plugin keeps the custom/ and config/ folders of a Genesis theme when WordPress updates
 * it (platforms/wordpress/genesis/genesis.php). Regression: only themes named "argon" and "neon" were
 * recognised, so updating any other Genesis theme lost its settings.
 *
 * The plugin functions are loaded into a test namespace with the WordPress functions they call stubbed.
 */
final class WordPressThemeUpdatesTest extends TestCase
{
    private const NS = 'Genesis\\Tests\\PHP83\\WordPressThemeUpdatesStubs';

    private static string $root;

    public static function setUpBeforeClass(): void
    {
        self::$root = sys_get_temp_dir() . '/genesis-wp-themes-' . bin2hex(random_bytes(4));
        foreach (['aeonix', 'aeonix-child', 'twentytwentyfive'] as $theme) {
            mkdir(self::$root . "/{$theme}", 0777, true);
        }
        foreach (['aeonix', 'aeonix-child'] as $theme) {
            mkdir(self::$root . "/{$theme}/genesis");
            file_put_contents(self::$root . "/{$theme}/genesis/theme.yaml", "details:\n  name: x\n");
        }

        if (!\function_exists(self::NS . '\\genesis_is_managed_theme_update')) {
            $source = file_get_contents(dirname(__DIR__, 2) . '/platforms/wordpress/genesis/genesis.php');
            self::assertIsString($source);
            $code = 'namespace ' . self::NS . ";\n"
                . 'function get_theme_root($slug = null) { return \\' . self::class . "::root(); }\n"
                . 'function wp_get_themes() { return \\' . self::class . "::themes(); }\n";
            foreach (['genesis_has_installed_theme_updates', 'genesis_is_genesis_theme', 'genesis_is_managed_theme_update'] as $name) {
                self::assertSame(1, preg_match('/^function ' . $name . '\b.*?^}$/ms', $source, $match), $name);
                $code .= $match[0] . "\n";
            }
            eval($code);
        }
    }

    public static function tearDownAfterClass(): void
    {
        foreach (['aeonix', 'aeonix-child'] as $theme) {
            unlink(self::$root . "/{$theme}/genesis/theme.yaml");
            rmdir(self::$root . "/{$theme}/genesis");
        }
        foreach (['aeonix', 'aeonix-child', 'twentytwentyfive'] as $theme) {
            rmdir(self::$root . "/{$theme}");
        }
        rmdir(self::$root);
    }

    /** @var array<string, bool> */
    public static array $installed = [];

    public static function root(): string
    {
        return self::$root;
    }

    public static function themes(): array
    {
        return self::$installed;
    }

    public function testEveryGenesisThemeIsManaged(): void
    {
        $managed = self::NS . '\\genesis_is_managed_theme_update';

        self::assertTrue($managed(['theme' => 'aeonix']), 'Any Genesis theme, not only argon and neon.');
        self::assertTrue($managed(['theme' => 'aeonix-child']), 'Genesis child themes keep their settings too.');
        self::assertFalse($managed(['theme' => 'twentytwentyfive']), 'Other themes are left alone.');
        self::assertFalse($managed(['theme' => 'argon']), 'A theme that is not installed.');
        self::assertFalse($managed(['theme' => '../aeonix']), 'Theme names are folder names.');
        self::assertFalse($managed([]));
        self::assertFalse($managed(['plugin' => 'genesis/genesis.php']));
    }

    public function testUpdateChecksRunWhenAnyGenesisThemeIsInstalled(): void
    {
        $installed = self::NS . '\\genesis_has_installed_theme_updates';

        self::$installed = ['twentytwentyfive' => true];
        self::assertFalse($installed());

        self::$installed = ['twentytwentyfive' => true, 'aeonix' => true];
        self::assertTrue($installed());
    }
}
