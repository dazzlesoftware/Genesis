<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles;

use PHPUnit\Framework\TestCase;

/**
 * Bootstrap compatibility audit (docs/testing/PARTICLE_SHOWCASE.md, "Bootstrap audit"): Genesis compiles part of
 * Bootstrap 5.3 (engines/common/genesis-core/scss/genesis-core/_bootstrap.scss). A particle template that uses the
 * class of a component Genesis does not compile (alert, badge, card, pagination, ...) gets no Bootstrap styles for it:
 * the engine stylesheet or the theme's own SCSS must style the class, or the class is a reviewed hook only (the
 * particle styles the element through its own classes), listed in HOOKS with the reason.
 */
final class BootstrapComponentCoverageTest extends TestCase
{
    /** Bootstrap components that _bootstrap.scss does not import. */
    private const NOT_COMPILED = [
        'accordion', 'accordion-item', 'accordion-button', 'alert', 'badge', 'breadcrumb', 'breadcrumb-item', 'card',
        'card-body', 'card-title', 'card-img-top', 'card-header', 'card-footer', 'carousel', 'carousel-item', 'list-group',
        'list-group-item', 'page-item', 'page-link', 'pagination', 'placeholder', 'progress', 'progress-bar', 'spinner-border',
        'spinner-grow', 'toast', 'toast-body', 'toast-header',
    ];

    /** Class prefix => Bootstrap partial, where the names differ. */
    private const PARTIALS = ['toast' => 'toasts', 'spinner' => 'spinners', 'placeholder' => 'placeholders', 'list' => 'list-group', 'page' => 'pagination'];

    /** class => reason: classes kept in the markup for compatibility (scripts, site CSS) and styled otherwise. */
    private const HOOKS = [
        'card' => 'Articles Scroller, Genesis Features and Testimonial Card: styled by their g- classes (Bootstrap card markup kept for site CSS).',
        'card-img-top' => 'Articles Scroller: the image is styled by .g-articlesscroller-item img.',
        'page-item' => 'Pulse Component Showcase: the items are styled through .pagination and .page-link of the theme.',
    ];

    public function testTheAuditedComponentsAreNotCompiled(): void
    {
        $scss = (string) file_get_contents(GENESIS_ROOT . '/engines/common/genesis-core/scss/genesis-core/_bootstrap.scss');
        foreach (['accordion', 'alert', 'badge', 'breadcrumb', 'card', 'carousel', 'list-group', 'pagination', 'placeholders', 'progress', 'spinners', 'toasts'] as $component) {
            self::assertDoesNotMatchRegularExpression('#@import\s+"[^"]*/' . $component . '"#', $scss, "{$component} is compiled now: update NOT_COMPILED");
        }
    }

    public function testEveryUncompiledComponentClassIsStyled(): void
    {
        $engineCss = (string) file_get_contents(GENESIS_ROOT . '/engines/common/genesis-core/css-compiled/genesis-core.css');
        $templates = [...(glob(GENESIS_ROOT . '/engines/common/genesis-core/particles/*.html.twig') ?: []), ...(glob(GENESIS_ROOT . '/themes/*/common/particles/*.html.twig') ?: [])];
        $themeScss = [];
        $missing = [];
        $used = 0;
        foreach ($templates as $template) {
            $markup = (string) file_get_contents($template);
            $theme = preg_match('#/themes/([^/]+)/#', str_replace('\\', '/', $template), $m) ? $m[1] : null;
            foreach (self::NOT_COMPILED as $class) {
                if (!preg_match('/class="(?:[^"]* )?' . preg_quote($class, '/') . '[ "]/', $markup)) {
                    continue;
                }
                ++$used;
                if (isset(self::HOOKS[$class])) {
                    continue;
                }
                $rule = '/(?:^|[\s,>&}])\.' . preg_quote($class, '/') . '(?![-\w])/m';
                if (preg_match($rule, $engineCss)) {
                    continue;
                }
                if ($theme !== null) {
                    $themeScss[$theme] ??= self::scss(GENESIS_ROOT . "/themes/{$theme}/common/scss");
                    // The theme styles the class, or compiles the Bootstrap component itself (vendor/bootstrap5/toasts).
                    $partial = self::PARTIALS[explode('-', $class)[0]] ?? explode('-', $class)[0];
                    if (preg_match($rule, $themeScss[$theme]) || preg_match('#@import\s+"[^"]*bootstrap5/' . $partial . '"#', $themeScss[$theme])) {
                        continue;
                    }
                }
                $missing[] = substr($template, \strlen(GENESIS_ROOT) + 1) . ": .{$class}";
            }
        }
        self::assertGreaterThan(0, $used, 'the audit found the templates');
        self::assertSame([], $missing, 'Bootstrap component classes without styles (Genesis does not compile these components)');
    }

    private static function scss(string $dir): string
    {
        $css = '';
        if (is_dir($dir)) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() === 'scss') {
                    $css .= file_get_contents($file->getPathname()) . "\n";
                }
            }
        }

        return $css;
    }
}
