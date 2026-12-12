<?php

declare(strict_types=1);

namespace Genesis\Tests\PHP83;

use PHPUnit\Framework\TestCase;

/**
 * bin/dev-links creates the development links the platform adapters detect (Platform::getEnginesPaths(),
 * getAssetsPaths(): linked engines/assets folders) and links a local site to the repository. Regression: no
 * script created them, so the adapters' development setup could not be used.
 *
 * Runs on a temporary repository structure and a temporary WordPress site.
 */
final class DevLinksTest extends TestCase
{
    private string $temp;

    protected function setUp(): void
    {
        $this->temp = str_replace('\\', '/', sys_get_temp_dir()) . '/genesis-dev-links-' . bin2hex(random_bytes(4));
        foreach ([
            'repo/engines/wordpress/genesis-core', 'repo/engines/common/genesis-core', 'repo/assets/common',
            'repo/platforms/wordpress/genesis', 'repo/platforms/grav/genesis',
            'repo/themes/argon/common', 'repo/themes/argon/wordpress/genesis', 'repo/themes/argon/joomla/genesis',
            'site/wp-includes', 'site/wp-content/plugins/genesis', 'site/wp-content/themes',
        ] as $folder) {
            mkdir($this->temp . '/' . $folder, 0777, true);
        }
        touch($this->temp . '/repo/themes/argon/wordpress/genesis/theme.yaml');
        touch($this->temp . '/repo/themes/argon/joomla/genesis/theme.yaml');
        touch($this->temp . '/site/wp-includes/version.php');
        // The installed plugin, replaced by the link and put back afterwards.
        file_put_contents($this->temp . '/site/wp-content/plugins/genesis/installed.txt', 'installed');
    }

    protected function tearDown(): void
    {
        $this->devLinks(['wordpress', $this->temp . '/site', 'argon', '--remove']);
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->temp, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $item) {
            if (self::isLink($item->getPathname())) {
                PHP_OS_FAMILY === 'Windows' ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
            } elseif ($item->isDir()) {
                rmdir($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }
        rmdir($this->temp);
    }

    /** @return array{int, string} */
    private function devLinks(array $arguments): array
    {
        $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__, 2) . '/bin/dev-links');
        foreach ($arguments as $argument) {
            $command .= ' ' . escapeshellarg($argument);
        }
        $previous = getenv('GENESIS_DEV_LINKS_ROOT');
        putenv('GENESIS_DEV_LINKS_ROOT=' . $this->temp . '/repo');
        exec($command . ' 2>&1', $output, $status);
        putenv($previous === false ? 'GENESIS_DEV_LINKS_ROOT' : 'GENESIS_DEV_LINKS_ROOT=' . $previous);
        // The script changed links in another process: forget this process's cached paths.
        clearstatcache(true);

        return [$status, implode("\n", $output)];
    }

    /** A symbolic link, or a junction on Windows (PHP's is_link() is false for junctions there). */
    private static function isLink(string $path): bool
    {
        if (PHP_OS_FAMILY !== 'Windows' || !is_dir($path)) {
            return is_link($path);
        }
        $stat = @lstat($path);
        clearstatcache(true, $path);

        return is_link($path) || ($stat !== false && ($stat['mode'] & 0170000) === 0);
    }

    private function assertLink(string $link, string $target): void
    {
        // The script ran in another process: setUp() left the replaced folders in this one's realpath cache.
        clearstatcache(true);
        self::assertTrue(self::isLink($this->temp . '/' . $link), "{$link} is a link");
        self::assertSame(realpath($this->temp . '/' . $target), realpath($this->temp . '/' . $link), $link);
    }

    public function testLinksTheRepositoryAndASiteAndRemovesThem(): void
    {
        [$status, $output] = $this->devLinks(['wordpress', $this->temp . '/site', 'argon']);
        self::assertSame(0, $status, $output);

        // In the repository: what the adapters detect as a development setup, and the themes' shared files.
        $this->assertLink('repo/platforms/wordpress/genesis/engines', 'repo/engines');
        $this->assertLink('repo/platforms/wordpress/genesis/assets', 'repo/assets');
        $this->assertLink('repo/platforms/grav/genesis/engines', 'repo/engines');
        $this->assertLink('repo/themes/argon/wordpress/common', 'repo/themes/argon/common');
        $this->assertLink('repo/themes/argon/joomla/common', 'repo/themes/argon/common');
        self::assertFileExists($this->temp . '/repo/platforms/wordpress/genesis/engines/wordpress/genesis-core', 'Platform::getEnginesPaths() of the development setup');

        // In the site: the plugin and the theme, the installed plugin kept.
        $this->assertLink('site/wp-content/plugins/genesis', 'repo/platforms/wordpress/genesis');
        $this->assertLink('site/wp-content/themes/argon', 'repo/themes/argon/wordpress');
        self::assertFileExists($this->temp . '/site/wp-content/plugins/genesis.genesis-backup/installed.txt');

        // Again: nothing changes.
        [$status, $output] = $this->devLinks(['wordpress', $this->temp . '/site', 'argon']);
        self::assertSame(0, $status, $output);
        $this->assertLink('site/wp-content/plugins/genesis', 'repo/platforms/wordpress/genesis');

        [$status, $output] = $this->devLinks(['wordpress', $this->temp . '/site', 'argon', '--remove']);
        self::assertSame(0, $status, $output);
        self::assertFalse(self::isLink($this->temp . '/site/wp-content/plugins/genesis'));
        self::assertFileExists($this->temp . '/site/wp-content/plugins/genesis/installed.txt', 'The installed plugin is put back.');
        self::assertFileDoesNotExist($this->temp . '/site/wp-content/themes/argon');
        self::assertFileDoesNotExist($this->temp . '/repo/platforms/wordpress/genesis/engines');
        self::assertFileDoesNotExist($this->temp . '/repo/themes/argon/wordpress/common');
        self::assertDirectoryExists($this->temp . '/repo/engines/wordpress/genesis-core', 'Link targets are never deleted.');
        self::assertDirectoryExists($this->temp . '/repo/themes/argon/common');
    }

    public function testRefusesAFolderThatIsNotTheSite(): void
    {
        [$status, $output] = $this->devLinks(['joomla', $this->temp . '/site']);
        self::assertSame(1, $status);
        self::assertStringContainsString('is not a joomla site', $output);

        [$status] = $this->devLinks(['wordpress', $this->temp . '/site', '../evil']);
        self::assertSame(1, $status);
    }
}
