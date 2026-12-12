<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Stylesheet;

use Genesis\Component\Content\Block\HtmlBlock;
use Genesis\Component\Stylesheet\ScssCompiler;
use Genesis\Framework\Base\Page as BasePage;
use Genesis\Framework\Document;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Right-to-left pages (Page::isRtl() on every platform: the language direction) use mirrored stylesheets:
 * the theme SCSS compiles into <name>-rtl.css, and the prebuilt stylesheets have -rtl.css copies.
 * Regression: right-to-left sites got the left-to-right layout (menus, columns, alignments, offcanvas).
 */
final class RtlStylesheetTest extends IntegrationTestCase
{
    private const SCSS = <<<'SCSS'
.a { margin-left: 1rem; padding: 1px 2px 3px 4px; }
/* rtl:ignore */
.b { left: 0; }
.c { transform: translateX(-50%) #{"/* rtl:ignore */"}; }
[dir=rtl] .d { right: 0; }
SCSS;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootTheme();
        new Document();
        mkdir($this->site . '/theme/scss', 0777, true);
    }

    protected function tearDown(): void
    {
        new Document();

        parent::tearDown();
    }

    private function compiler(): ScssCompiler
    {
        return (new ScssCompiler())
            ->setTarget('genesis-media://css-compiled')
            ->setPaths(['genesis-theme://scss'])
            ->setFiles(['test']);
    }

    private function page(string $direction): void
    {
        $page = new class ($this->genesis) extends BasePage {
            public function url(array $args = []): string
            {
                return '';
            }
        };
        $page->direction = $direction;
        unset($this->genesis['page']);
        $this->genesis['page'] = $page;
    }

    public function testTheMirroredCopy(): void
    {
        $this->siteFile('theme/scss/test.scss', self::SCSS);
        $compiler = $this->compiler()->setDirection('rtl');

        self::assertStringEndsWith('/test-rtl.css', $compiler->getCssUrl('test'));
        self::assertTrue($compiler->compileFile('test'));
        $css = (string) file_get_contents($this->site . '/media/css-compiled/test-rtl.css');

        self::assertStringStartsWith('/* GENESIS DEVELOPMENT MODE ENABLED.', $css);
        self::assertStringContainsString("  margin-right: 1rem;\n  padding: 1px 4px 3px 2px;", $css);
        self::assertStringContainsString(".b {\n  left: 0;\n}", $css, 'rtl:ignore');
        self::assertStringContainsString('transform: translateX(-50%);', $css, 'rtl:ignore in a value');
        self::assertStringContainsString("[dir=rtl] .d {\n  right: 0;\n}", $css, 'Written for right to left.');
        self::assertStringNotContainsString('rtl:', $css);
        self::assertStringNotContainsString('sourceMappingURL', $css, 'A source map would not match.');
        self::assertFileDoesNotExist($this->site . '/media/css-compiled/test.css', 'The left-to-right file is separate.');

        // Each direction has its file and meta file.
        self::assertFalse($compiler->needsCompile('test', static fn (): array => []));
        $compiler->setDirection('ltr');
        self::assertTrue($compiler->needsCompile('test', static fn (): array => []));
        self::assertTrue($compiler->compileFile('test'));
        self::assertStringContainsString('margin-left: 1rem;', (string) file_get_contents($this->site . '/media/css-compiled/test.css'));
        self::assertStringContainsString('margin-right: 1rem;', (string) file_get_contents($this->site . '/media/css-compiled/test-rtl.css'));
    }

    public function testTheMirroredCopyInProduction(): void
    {
        $this->genesis['global']->set('production', true);
        $this->siteFile('theme/scss/test.scss', self::SCSS);
        $compiler = $this->compiler()->setDirection('rtl');

        self::assertTrue($compiler->compileFile('test'));
        $css = (string) file_get_contents($this->site . '/media/css-compiled/test-rtl.css');

        self::assertMatchesRegularExpression('#^/\*[0-9a-f]{32}\*/\n#', $css, 'Starts with the checksum.');
        self::assertStringContainsString("margin-right: 1rem;\npadding: 1px 4px 3px 2px;", $css, 'Compact.');
        self::assertStringContainsString("left: 0;", $css, 'The directives are applied before the comments go.');
        self::assertStringNotContainsString('/*', \substr($css, 36), 'No comments.');
        self::assertFalse($compiler->needsCompile('test', static fn (): array => []));
    }

    public function testRightToLeftPagesUseTheMirroredStylesheets(): void
    {
        $this->siteFile('themes/test/genesis/theme.yaml', "details:\n  name: Test\nconfiguration:\n  css:\n    compiler: '\\Genesis\\Component\\Stylesheet\\ScssCompiler'\n    target: 'genesis-media://css-compiled'\n    paths: ['genesis-theme://scss']\n    files: [test]\n");
        $theme = $this->bootTheme();
        $this->siteFile('theme/scss/test.scss', '.a { float: left; }');
        $this->siteFile('theme/css/prebuilt.css', '.p { left: 0; }');
        $this->siteFile('theme/css/prebuilt-rtl.css', '.p { right: 0; }');
        $this->siteFile('theme/css/plain.css', '.q { left: 0; }');

        $block = HtmlBlock::create('styles');
        $block->addStyle('test.scss');
        $block->addStyle('genesis-theme://css/prebuilt.css');
        $block->addStyle('genesis-theme://css/plain.css');
        $block->addStyle('https://cdn.example.com/x.css');

        $this->page('rtl');
        $styles = array_column($block->getStyles(), 'href');
        self::assertCount(4, $styles);
        self::assertStringEndsWith('/test-rtl.css', $styles[0]);
        self::assertStringEndsWith('/css/prebuilt-rtl.css', $styles[1]);
        self::assertStringEndsWith('/css/plain.css', $styles[2], 'No copy: the stylesheet itself.');
        self::assertSame('https://cdn.example.com/x.css', $styles[3]);
        self::assertSame('genesis-media://css-compiled/test-rtl.css', $theme->css('test', 'rtl'));
        self::assertStringContainsString('float: right;', (string) file_get_contents($this->site . '/media/css-compiled/test-rtl.css'));

        $this->page('ltr');
        $styles = array_column($block->getStyles(), 'href');
        self::assertStringEndsWith('/test.css', $styles[0]);
        self::assertStringEndsWith('/css/prebuilt.css', $styles[1]);
    }
}
