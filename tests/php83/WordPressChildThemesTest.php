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
 * Every WordPress child theme names its parent by the folder the WordPress build installs it in:
 * wp_<theme> (bin/builder/build-wordpress.xml). WordPress reads "Template:" in style.css; Genesis
 * reads theme.parent in genesis/theme.yaml.
 *
 * Regression: argon-child and neon-child named "argon" and "neon", so WordPress reported a missing
 * parent theme and refused to activate them.
 */
final class WordPressChildThemesTest extends TestCase
{
    public function testChildThemesNameTheirPackagedParent(): void
    {
        $themes = dirname(__DIR__, 2) . '/themes';
        $children = glob($themes . '/*-child/wordpress/style.css') ?: [];
        self::assertGreaterThan(40, count($children));

        $problems = [];
        foreach ($children as $style) {
            $child = basename(dirname($style, 2));
            $parent = substr($child, 0, -strlen('-child'));
            $expected = "wp_{$parent}";

            if (!is_dir("{$themes}/{$parent}/wordpress")) {
                $problems[] = "{$child}: no parent theme themes/{$parent}/wordpress";
            }
            $css = (string) file_get_contents($style);
            $template = preg_match('/^Template:\s*(\S+)\s*$/m', $css, $m) ? $m[1] : 'missing';
            if ($template !== $expected) {
                $problems[] = "{$child}: style.css Template is {$template}, expected {$expected}";
            }
            $yaml = (string) file_get_contents(dirname($style) . '/genesis/theme.yaml');
            $parentName = preg_match('/^\s{4}parent:\s*(\S+)\s*$/m', $yaml, $m) ? $m[1] : 'missing';
            if ($parentName !== $expected) {
                $problems[] = "{$child}: genesis/theme.yaml parent is {$parentName}, expected {$expected}";
            }
        }

        self::assertSame([], $problems);
    }
}
