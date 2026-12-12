<?php

declare(strict_types=1);

namespace Genesis\Tests\PHP83;

use PHPUnit\Framework\TestCase;

/**
 * Genesis code is GPLv3 (the file headers). Eight classes also had a class docblock saying "@license MIT",
 * contradicting their header; they were removed and must not come back. Third-party code (vendor folders)
 * keeps its own licences.
 */
final class LicenceNoticeTest extends TestCase
{
    public function testGenesisClassesDoNotContradictTheirGplHeader(): void
    {
        $root = dirname(__DIR__, 2);
        $found = [];

        foreach (['src', 'platforms'] as $folder) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $folder, \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                $path = str_replace('\\', '/', $file->getPathname());
                // platforms/<platform>/<package>/src: a git-ignored copy of src/ made by the build.
                if ($file->getExtension() !== 'php' || !$file->isFile()
                    || preg_match('#/(?:vendor|node_modules)/|/platforms/[^/]+/[^/]+/src/#', $path)) {
                    continue;
                }
                $source = (string) file_get_contents($file->getPathname());
                if (str_contains($source, 'GNU/GPLv3') && preg_match('/^\s*\*\s*@license\s+MIT\b/m', $source)) {
                    $found[] = substr($path, \strlen(str_replace('\\', '/', $root)) + 1);
                }
            }
        }

        self::assertSame([], $found);
    }
}
