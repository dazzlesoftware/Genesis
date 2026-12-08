<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Showcase;

/**
 * Adds the showcase chrome to a rendered theme page: a header with the particle, theme and links back to the index;
 * before each scenario's section a label with its stable identifier ("<theme>/<page>#<scenario>"), its group and
 * its configuration (JSON); the right-to-left scenarios get dir/lang on their section. The theme's own markup
 * and styles are not changed. The chrome is in .showcase-* elements, which the browser checks leave out.
 */
final class ShowcasePage
{
    /**
     * @param array<string, mixed> $particle
     * @param list<array<string, mixed>> $scenarios
     * @param array<string, string> $errors scenarios that failed to render
     * @param list<string>|null $empty set to the scenarios that rendered no section (a disabled particle, nothing to show)
     */
    public static function decorate(string $html, string $theme, array $particle, array $scenarios, array $errors, ?array &$empty = null): string
    {
        $empty = [];
        $html = self::freezeClock($html, $scenarios);
        $slug = ShowcaseBuildTest::pageSlug($particle);
        $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        foreach ($scenarios as $i => $scenario) {
            // Placement scenarios name their section (header, footer); the others are showcase-<n>.
            $section = $scenario['section'] ?? 'showcase-' . ($i + 1);
            $id = "{$theme}/{$slug}#{$scenario['id']}";
            $config = json_encode($scenario['attributes'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}';
            $label = '<div class="showcase-label" id="scenario-' . $e($scenario['id']) . '" data-showcase-scenario="' . $e($scenario['id']) . '" data-showcase-group="' . $e($scenario['group']) . '" data-showcase-section="g-' . $section . '">'
                . '<span class="showcase-group">' . $e($scenario['group']) . '</span> '
                . '<strong class="showcase-title">' . $e($scenario['title']) . '</strong> '
                . '<code class="showcase-id">' . $e($id) . '</code>'
                . '<details class="showcase-config"><summary>Configuration</summary><pre>' . $e($config) . '</pre></details>'
                . '</div>';
            $wrapper = '';
            foreach ($scenario['wrapper'] ?? [] as $attribute => $value) {
                $wrapper .= ' ' . $attribute . '="' . $e((string) $value) . '"';
            }
            $count = 0;
            $html = (string) preg_replace_callback(
                '/<(section|div|header|footer|aside|main|nav)\b([^>]*\bid="g-' . preg_quote($section, '/') . '")/',
                static fn (array $m): string => $label . '<' . $m[1] . $wrapper . ' data-showcase-scenario-section="' . $e($scenario['id']) . '"' . $m[2],
                $html,
                1,
                $count
            );
            if ($count === 0) {
                $empty[] = $scenario['id'];
            }
        }

        $failed = '';
        foreach ($errors as $scenario => $message) {
            $failed .= '<li><code>' . $e($scenario) . '</code> ' . $e($message) . '</li>';
        }
        $nothing = '';
        foreach ($empty as $scenario) {
            $nothing .= '<li><code>' . $e($scenario) . '</code></li>';
        }
        $header = '<div class="showcase-header" data-showcase-page="' . $e("{$theme}/{$slug}") . '">'
            . '<a class="showcase-home" href="index.html">' . $e($theme) . '</a> / <a href="../index.html">All themes</a>'
            . '<h1 class="showcase-heading">' . $e($particle['title']) . ' <small>' . $e($particle['id']) . '</small></h1>'
            . '<p class="showcase-meta">' . \count($scenarios) . ' scenarios · ' . $e($particle['source']['blueprint']) . '</p>'
            . ($failed !== '' ? '<ul class="showcase-failures">' . $failed . '</ul>' : '')
            . ($nothing !== '' ? '<p class="showcase-meta">Scenarios that render nothing (no section):</p><ul class="showcase-empty">' . $nothing . '</ul>' : '')
            . '</div>';

        $meta = '<meta name="showcase-theme" content="' . $e($theme) . '"><meta name="showcase-particle" content="' . $e($particle['id']) . '">'
            . '<link rel="stylesheet" href="/tests/showcase/assets/showcase.css">';
        $html = (string) preg_replace('/<\/head>/i', $meta . '</head>', $html, 1);
        $html = (string) preg_replace('/(<body\b[^>]*>)/i', '$1' . $header, $html, 1);

        return $html;
    }

    /** The showcase's fixed "now": Monday 15 June 2026, 12:00 UTC. */
    public const CLOCK = 1781524800;

    /** The Date particle's format options (engines/common/genesis-core/particles/date.yaml). */
    private const DATE_FORMATS = ['l, F d, Y', 'l, d F', 'D, d F', 'F d', 'd F', 'd M', 'D, M d, Y', 'D, M d, y', 'l', 'l j F Y', 'j F Y', 'F d, Y'];

    /**
     * Pages are rendered with the build's current time: the Date particle prints today ('now'|date), Copyright and
     * the Pulse footer note print this year. They get the showcase's fixed time instead, so a page is the same
     * whenever it is built and the visual baselines stay valid. On the Date particle's own page particle date-10NN is
     * scenario NN, so its format is known (even an invalid one that prints the time); elsewhere the text is
     * matched against the format options.
     *
     * @param list<array<string, mixed>> $scenarios
     */
    public static function freezeClock(string $html, array $scenarios): string
    {
        // The particles of a scenario page are numbered in scenario order (date-1001 is the first scenario), also when
        // a scenario renders nothing.
        $formats = [];
        foreach ($scenarios as $scenario) {
            $formats[] = \is_array($scenario['attributes'] ?? null) ? (string) (($scenario['attributes']['date']['formats'] ?? '') ?: 'l, F d, Y') : null;
        }
        $html = (string) preg_replace_callback('#(<div id="date-(\d+)-particle"[^>]*>\s*<div[^>]*>\s*<span>)(.*?)(</span>)#s', static function (array $m) use ($formats): string {
            $format = $formats[(int) $m[2] - 1001] ?? null;
            if ($format === null) {
                $text = html_entity_decode(trim($m[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                foreach (self::DATE_FORMATS as $candidate) {
                    if (date($candidate) === $text) {
                        $format = $candidate;
                        break;
                    }
                }
            }

            return $format === null ? $m[0] : $m[1] . htmlspecialchars(date($format, self::CLOCK), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . $m[4];
        }, $html);

        $year = date('Y');
        $fixed = date('Y', self::CLOCK);

        return $year === $fixed ? $html : (string) preg_replace_callback(
            '#<div class="g-copyright.*?</div>|<p class="pulse-footer-note">.*?</p>#s',
            static fn (array $m): string => preg_replace('/' . $year . '/', $fixed, $m[0]) ?? $m[0],
            $html
        );
    }
}
