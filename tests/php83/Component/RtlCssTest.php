<?php

declare(strict_types=1);

namespace Genesis\Tests\PHP83\Component;

use Genesis\Component\Stylesheet\RtlCss;
use PHPUnit\Framework\TestCase;

/**
 * Mirroring stylesheets for right-to-left languages (RtlCss): the RTLCSS conventions Bootstrap's SCSS is
 * written for, the rules Genesis writes for one direction, and the prebuilt engine copies.
 */
final class RtlCssTest extends TestCase
{
    private static function rule(string $declarations): string
    {
        $css = RtlCss::flip(".a {\n  {$declarations}\n}\n");

        return \trim(\substr($css, 6, -3));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function declarations(): array
    {
        return [
            'property names' => ['margin-left: 1px;', 'margin-right: 1px;'],
            'right to left' => ['padding-right: 2px !important;', 'padding-left: 2px !important;'],
            'position' => ['left: 0;', 'right: 0;'],
            'border side' => ['border-left: 1px solid red;', 'border-right: 1px solid red;'],
            'corner radius' => ['border-top-left-radius: 3px;', 'border-top-right-radius: 3px;'],
            'logical properties are kept' => ['margin-inline-start: 1px;', 'margin-inline-start: 1px;'],
            'float' => ['float: left;', 'float: right;'],
            'clear' => ['clear: right;', 'clear: left;'],
            'text-align' => ['text-align: left;', 'text-align: right;'],
            'text-align start' => ['text-align: start;', 'text-align: start;'],
            'direction' => ['direction: ltr;', 'direction: rtl;'],
            'four values' => ['margin: 1px 2px 3px 4px;', 'margin: 1px 4px 3px 2px;'],
            'four values with functions' => ['padding: 0 calc(1px + 2px) 0 var(--x, 4px);', 'padding: 0 var(--x, 4px) 0 calc(1px + 2px);'],
            'three values' => ['margin: 1px 2px 3px;', 'margin: 1px 2px 3px;'],
            'inset' => ['inset: 0 auto 0 1rem;', 'inset: 0 1rem 0 auto;'],
            'border-width' => ['border-width: 0 1px 0 2px;', 'border-width: 0 2px 0 1px;'],
            'radius 4' => ['border-radius: 1px 2px 3px 4px;', 'border-radius: 2px 1px 4px 3px;'],
            'radius 3' => ['border-radius: 1px 2px 3px;', 'border-radius: 2px 1px 2px 3px;'],
            'radius 2' => ['border-radius: 1px 2px;', 'border-radius: 2px 1px;'],
            'radius elliptical' => ['border-radius: 1px 2px / 3px 4px;', 'border-radius: 2px 1px / 4px 3px;'],
            'box-shadow' => ['box-shadow: inset 2px 1px 0 rgba(0, 0, 0, 0.1), -3px 0 red;', 'box-shadow: inset -2px 1px 0 rgba(0, 0, 0, 0.1), 3px 0 red;'],
            'box-shadow variable' => ['box-shadow: var(--bs-box-shadow);', 'box-shadow: var(--bs-box-shadow);'],
            'box-shadow zero' => ['box-shadow: 0 0 0 0.25rem red;', 'box-shadow: 0 0 0 0.25rem red;'],
            'text-shadow' => ['text-shadow: 1px 1px #000;', 'text-shadow: -1px 1px #000;'],
            'translate' => ['transform: translate(-50%, -50%);', 'transform: translate(50%, -50%);'],
            'translateX' => ['transform: translateX(-100%) scale(2);', 'transform: translateX(100%) scale(2);'],
            'translateX calc' => ['transform: translateX(calc(100% - 1px));', 'transform: translateX(calc(-1 * (100% - 1px)));'],
            'translateX variable' => ['transform: translateX(var(--x));', 'transform: translateX(calc(-1 * var(--x)));'],
            'rotate' => ['transform: rotate(45deg);', 'transform: rotate(-45deg);'],
            'translateY is kept' => ['transform: translateY(-50%);', 'transform: translateY(-50%);'],
            'transition' => ['transition: margin-left 0.3s ease, left 0.2s;', 'transition: margin-right 0.3s ease, right 0.2s;'],
            'background keywords' => ['background: url("left.png") no-repeat left center;', 'background: url("left.png") no-repeat right center;'],
            'background-position' => ['background-position: right 0.75rem center;', 'background-position: left 0.75rem center;'],
            'background-position percentage' => ['background-position: 30% 0;', 'background-position: 70% 0;'],
            'gradient side' => ['background-image: linear-gradient(to right, red, blue);', 'background-image: linear-gradient(to left, red, blue);'],
            'gradient angle' => ['background-image: linear-gradient(90deg, red, blue);', 'background-image: linear-gradient(-90deg, red, blue);'],
            'transform-origin' => ['transform-origin: left top;', 'transform-origin: right top;'],
            'cursor' => ['cursor: nw-resize;', 'cursor: ne-resize;'],
            'cursor both ways' => ['cursor: ew-resize;', 'cursor: ew-resize;'],
            'custom property values' => ['--g-side: left;', '--g-side: left;'],
            'custom property names' => ['padding-left: var(--g-padding-left);', 'padding-right: var(--g-padding-left);'],
            'strings' => ['content: "left";', 'content: "left";'],
        ];
    }

    /**
     * @dataProvider declarations
     */
    public function testDeclarations(string $ltr, string $rtl): void
    {
        self::assertSame($rtl, self::rule($ltr));
    }

    public function testDirectives(): void
    {
        $css = <<<'CSS'
/* rtl:ignore */
.ignored { margin-left: 1px; }
.declaration {
  /* rtl:ignore */
  margin-left: 1px;
  padding-left: 1px;
}
/* rtl:begin:ignore */
.range-1 { left: 0; }
.range-2 { float: left; }
/* rtl:end:ignore */
.after-range { left: 0; }
/*! rtl:remove */
.removed { left: 0; }
/* rtl:begin:remove */
.removed-range { left: 0; }
@media (min-width: 1px) { .removed-media { left: 0; } }
/* rtl:end:remove */
/* rtl:raw:
.raw { direction: ltr; }
*/
.value-ignore { transform: rotate(360deg) /* rtl:ignore */; }
.value-replace { content: "<" /* rtl: ">" */; }
.value-replace-important { content: "<" !important /* rtl: ">" */; }
.value-prepend { font-family: Arial /* rtl:prepend:Tahoma, */; }
.value-append { font-family: Arial /* rtl:append:, Tahoma */; }
.value-remove { left: 0 /* rtl:remove */; right: 1px; }
/* A comment. */
CSS;
        $rtl = RtlCss::flip($css);

        self::assertStringContainsString('.ignored { margin-left: 1px; }', $rtl);
        self::assertStringContainsString("  margin-left: 1px;\n  padding-right: 1px;", $rtl, 'Only the next declaration.');
        self::assertStringContainsString('.range-1 { left: 0; }', $rtl);
        self::assertStringContainsString('.range-2 { float: left; }', $rtl);
        self::assertStringContainsString('.after-range { right: 0; }', $rtl);
        self::assertStringNotContainsString('removed', $rtl);
        self::assertStringContainsString(".raw { direction: ltr; }\n", $rtl);
        self::assertStringContainsString('.value-ignore { transform: rotate(360deg); }', $rtl);
        self::assertStringContainsString('.value-replace { content: ">"; }', $rtl);
        self::assertStringContainsString('.value-replace-important { content: ">" !important; }', $rtl);
        self::assertStringContainsString('.value-prepend { font-family: Tahoma,Arial; }', $rtl);
        self::assertStringContainsString('.value-append { font-family: Arial, Tahoma; }', $rtl);
        self::assertStringContainsString('.value-remove { left: 1px; }', $rtl);
        self::assertStringContainsString('/* A comment. */', $rtl);
        self::assertStringNotContainsString('rtl:', $rtl, 'The directives are removed.');
    }

    public function testRulesForOneDirectionAreKept(): void
    {
        $css = <<<'CSS'
[dir=rtl] .a { right: auto; left: 0; }
[dir="rtl"] .b, .dir-rtl .b { margin-left: 1px; }
.c:dir(rtl) { float: left; }
.dir-ltr .d { padding-left: 1px; }
.dir-rtl-like .e { left: 0; }
[dir=rtl] .f, .g { left: 0; }
.dir-rtl { .nested { left: 0; } }
CSS;
        $rtl = RtlCss::flip($css);

        self::assertStringContainsString('[dir=rtl] .a { right: auto; left: 0; }', $rtl);
        self::assertStringContainsString('[dir="rtl"] .b, .dir-rtl .b { margin-left: 1px; }', $rtl);
        self::assertStringContainsString('.c:dir(rtl) { float: left; }', $rtl);
        self::assertStringContainsString('.dir-ltr .d { padding-left: 1px; }', $rtl);
        self::assertStringContainsString('.dir-rtl-like .e { right: 0; }', $rtl, 'Another class.');
        self::assertStringContainsString('[dir=rtl] .f, .g { right: 0; }', $rtl, 'Also for other selectors: mirrored.');
        self::assertStringContainsString('.dir-rtl { .nested { left: 0; } }', $rtl, 'Nested rules too.');
    }

    public function testAtRulesAndKeyframes(): void
    {
        $css = <<<'CSS'
@charset "UTF-8";
@import url("a;b.css");
@media (min-width: 576px) { .a { margin-left: 1px; } }
@supports (display: grid) { .b { left: 0; } }
@keyframes slide { from { transform: translateX(-100%); } to { transform: translateX(0); } }
@font-face { font-family: "Left"; src: url(left.woff2) format("woff2"); }
.c { background: url(data:image/svg+xml;charset=utf8,left) left; }
CSS;
        $rtl = RtlCss::flip($css);

        self::assertStringStartsWith("@charset \"UTF-8\";\n@import url(\"a;b.css\");\n", $rtl);
        self::assertStringContainsString('@media (min-width: 576px) { .a { margin-right: 1px; } }', $rtl);
        self::assertStringContainsString('@supports (display: grid) { .b { right: 0; } }', $rtl);
        self::assertStringContainsString('from { transform: translateX(100%); } to { transform: translateX(0); }', $rtl);
        self::assertStringContainsString('@font-face { font-family: "Left"; src: url(left.woff2) format("woff2"); }', $rtl);
        self::assertStringContainsString('.c { background: url(data:image/svg+xml;charset=utf8,left) right; }', $rtl);
    }

    public function testCompact(): void
    {
        $css = "/*! Licence */\n.a {\n  margin-left: 1px; /* note */\n  content: \"a  /* b */\";\n}\n\n/* rtl:ignore */\n.b {\n    left: 0;\n}\n";

        self::assertSame("/*! Licence */\n.a {\nmargin-right: 1px;\ncontent: \"a  /* b */\";\n}\n.b {\nleft: 0;\n}", RtlCss::flip($css, true));
    }

    /**
     * Regression: the engine stylesheets were only left to right. Right-to-left pages load the generated
     * copies (genesis-core-rtl.css): they must match the stylesheets (gulp css writes them).
     */
    public function testTheEngineCopiesAreUpToDate(): void
    {
        $root = \dirname(__DIR__, 3);
        $temp = \sys_get_temp_dir() . '/genesis-rtl-' . \bin2hex(\random_bytes(4));
        $files = \glob($root . '/engines/*/genesis-core/css-compiled/*.css') ?: [];
        self::assertNotSame([], $files);

        try {
            foreach ($files as $file) {
                $relative = \substr($file, \strlen($root . '/engines/'));
                if (\str_ends_with($file, '-rtl.css')) {
                    continue;
                }
                @\mkdir(\dirname("{$temp}/{$relative}"), 0777, true);
                \copy($file, "{$temp}/{$relative}");
            }
            \exec(\escapeshellarg(PHP_BINARY) . ' ' . \escapeshellarg($root . '/bin/builder/generate-rtl-css.php') . ' ' . \escapeshellarg($temp) . ' 2>&1', $output, $status);
            self::assertSame(0, $status, \implode("\n", $output));

            foreach ($files as $file) {
                if (\str_ends_with($file, '-rtl.css')) {
                    continue;
                }
                $relative = \substr($file, \strlen($root . '/engines/'), -4) . '-rtl.css';
                self::assertFileExists("{$root}/engines/{$relative}", 'Run: php bin/builder/generate-rtl-css.php');
                self::assertSame(
                    \file_get_contents("{$temp}/{$relative}"),
                    \file_get_contents("{$root}/engines/{$relative}"),
                    "engines/{$relative} is out of date. Run: php bin/builder/generate-rtl-css.php (or gulp css)"
                );
            }

            $engine = (string) \file_get_contents($root . '/engines/common/genesis-core/css-compiled/genesis-core-rtl.css');
            self::assertStringNotContainsString('rtl:', $engine, "Bootstrap's directives are applied.");
            self::assertStringNotContainsString('.text-break', $engine, 'rtl:begin:remove');
            self::assertMatchesRegularExpression('/\[type="tel"\],\s*\[type="url"\],\s*\[type="email"\],\s*\[type="number"\] \{\s*direction: ltr;/', $engine, 'rtl:raw');
            self::assertMatchesRegularExpression('/\.offcanvas\.offcanvas-start \{[^}]*right: 0;[^}]*transform: translateX\(100%\);/', $engine);
        } finally {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($temp, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($iterator as $item) {
                $item->isDir() ? \rmdir($item->getPathname()) : \unlink($item->getPathname());
            }
            @\rmdir($temp);
        }
    }

    /**
     * Theme and particle styles target the reading direction with .dir-rtl/.dir-ltr on <body>; every
     * platform's page adds that class (regression: phpBB added none, so those rules never applied).
     */
    public function testEveryPlatformMarksTheBodyWithTheReadingDirection(): void
    {
        $root = \dirname(__DIR__, 3);
        foreach (['joomla', 'wordpress', 'grav', 'phpbb'] as $platform) {
            $source = (string) \file_get_contents("{$root}/src/platforms/{$platform}/classes/Genesis/Framework/Page.php");
            self::assertMatchesRegularExpression('/function bodyAttributes\b.*?dir-/s', $source, $platform);
        }
    }
}
