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
 * Genesis markup and styles use Bootstrap 5 class names. Bootstrap 3 and 4 names (text-left, text-right, pull-left,
 * pull-right, sr-only, input-group-addon) have no styles on a Bootstrap 5 page, so markup that prints them does
 * nothing and rules that select them are dead. phpBB's own templates (themes/<theme>/phpbb/template) keep phpBB's
 * prosilver classes, which phpBB styles itself.
 *
 * Regressions: the alignment options of 25 particles (Left, Right) printed text-left and text-right and did not
 * align anything; the admin "Add particle" dialog showed its hidden legend (sr-only, not defined in the admin).
 */
final class LegacyBootstrapClassesTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';

    public function testParticlesPrintBootstrap5TextAlignmentClasses(): void
    {
        $found = [];
        foreach ($this->files(['engines', 'themes'], ['twig']) as $relative => $source) {
            // text-{{ particle.alignment }} prints the stored value (left, right): it goes through text_align.
            if (preg_match_all('/text-\{\{(?![^}]*\|text_align)[^}]*\}\}/', $source, $matches)) {
                foreach ($matches[0] as $match) {
                    $found[] = "{$relative}: {$match}";
                }
            }
        }
        self::assertSame([], $found, 'Stored alignments need |text_align (left -> start, right -> end).');

        // The classes they print exist in the static stylesheet.
        $css = (string) file_get_contents(self::ROOT . '/engines/common/genesis-core/css-compiled/genesis-core.css');
        foreach (['text-start', 'text-end', 'text-center'] as $class) {
            self::assertMatchesRegularExpression('/(?:^|[\s,}])\.' . $class . '\s*[,{]/m', $css, $class);
        }
    }

    public function testNoBootstrap3Or4ClassNamesAreLeft(): void
    {
        $patterns = [
            // Selectors in Genesis stylesheets.
            'scss' => '/\.(?:text-left|text-right|pull-left|pull-right|sr-only|input-group-addon)(?![\w-])/',
            // Classes in Genesis markup and admin JavaScript.
            'markup' => '/class=["\'][^"\']*(?<![\w-])(?:text-left|text-right|pull-left|pull-right|sr-only|input-group-addon)(?![\w-])/',
        ];

        $found = [];
        foreach ($this->files(['engines', 'themes', 'platforms', 'assets'], ['scss', 'twig', 'html', 'js', 'php']) as $relative => $source) {
            $pattern = str_ends_with($relative, '.scss') ? $patterns['scss'] : $patterns['markup'];
            if (preg_match_all($pattern, $source, $matches)) {
                $found[] = "{$relative}: " . implode(', ', array_unique($matches[0]));
            }
        }

        self::assertSame([], $found, 'Use the Bootstrap 5 names: text-start/text-end, float-start/float-end, visually-hidden.');
    }

    /**
     * @param list<string> $folders
     * @param list<string> $extensions
     * @return \Generator<string, string>
     */
    private function files(array $folders, array $extensions): \Generator
    {
        $root = str_replace('\\', '/', (string) realpath(self::ROOT));
        foreach ($folders as $folder) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT . '/' . $folder, \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                $path = str_replace('\\', '/', (string) $file->getRealPath());
                if (!$file->isFile() || !\in_array($file->getExtension(), $extensions, true)
                    // Third-party code, compiled output, and phpBB's own templates (prosilver classes).
                    || preg_match('#/(?:vendor|node_modules|css-compiled|dist)/|\.min\.js$|/phpbb/template/|/bootstrap/scss/#', $path)
                    // platforms/<platform>/<package>/src: a git-ignored copy (or link) made by the build.
                    || preg_match('#/platforms/[^/]+/[^/]+/src/#', $path)
                    || !str_starts_with($path, $root . '/')) {
                    continue;
                }
                yield substr($path, \strlen($root) + 1) => (string) file_get_contents($file->getPathname());
            }
        }
    }
}
