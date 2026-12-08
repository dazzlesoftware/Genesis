<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Showcase;

/**
 * Deterministic content of the particle showcase: the same values on every run, every machine and every theme.
 * Media are local files (tests/showcase/fixtures/media/showcase, copied to genesis-media://showcase by the build);
 * links never leave the page (#anchors) or point at the reserved example.test domain, which no test requests.
 *
 * Content sets ("profiles") used by the scenarios:
 *   populated  realistic text of normal length
 *   long       very long titles and descriptions, and a long unbroken word
 *   unicode    accented, Greek, Cyrillic, CJK and emoji text
 *   rtl        Arabic and Hebrew text (the page also gets dir="rtl" sections in the RTL scenario)
 *   html       markup and special characters (&, <, >, quotes) in every text field
 *   short      one-word values
 */
final class Fixtures
{
    public const IMAGES = [
        'landscape' => 'genesis-media://showcase/landscape.jpg',
        'portrait' => 'genesis-media://showcase/portrait.jpg',
        'square' => 'genesis-media://showcase/square.jpg',
        'wide' => 'genesis-media://showcase/wide.jpg',
        'tall' => 'genesis-media://showcase/tall.jpg',
        'small' => 'genesis-media://showcase/small.jpg',
        'avatar' => 'genesis-media://showcase/avatar.jpg',
        'logo' => 'genesis-media://showcase/logo.png',
        'svg' => 'genesis-media://showcase/logo.svg',
    ];

    /** An image that does not exist: particles must not break the page (no broken layout; the browser shows nothing). */
    public const MISSING_IMAGE = 'genesis-media://showcase/missing-image.jpg';

    public const VIDEO = 'genesis-media://showcase/video.mp4';
    public const AUDIO = 'genesis-media://showcase/audio.mp3';
    public const DOCUMENT = 'genesis-media://showcase/document.pdf';
    public const STYLESHEET = 'genesis-media://showcase/showcase.css';
    public const SCRIPT = 'genesis-media://showcase/showcase.js';
    public const INLINE_CSS = '.showcase-inline-css { outline: 0; }';
    public const INLINE_JS = 'window.showcaseInlineScript = (window.showcaseInlineScript || 0) + 1;';

    /** Media of the bundled themes, copied into the showcase media folder at build time (not kept twice in the repository). */
    public const THEME_MEDIA = [
        'video.mp4' => 'themes/pulse/common/images/demo/media/live-01.mp4',
        'audio.mp3' => 'themes/relic/common/images/demo/home/audio/sample.mp3',
    ];

    /**
     * @return array<string, array<string, list<string>>>
     */
    private static function sets(): array
    {
        static $sets = null;

        return $sets ??= [
        'populated' => [
            'title' => ['Showcase heading', 'Second item title', 'Third item title', 'Fourth item title'],
            'short' => ['Label', 'Second', 'Third', 'Fourth'],
            'text' => [
                'A deterministic description of normal length, written for the particle showcase.',
                'The second item has a slightly longer description so the items differ in height a little.',
                'Third item text.',
                'Fourth item text with a link-free sentence.',
            ],
            'html' => [
                '<p>A paragraph of <strong>rich</strong> content with an <a href="#showcase-anchor">internal link</a>.</p>',
                '<p>Second item content.</p><ul><li>First point</li><li>Second point</li></ul>',
                '<p>Third item content.</p>',
                '<p>Fourth item content.</p>',
            ],
            'name' => ['Alex Morgan', 'Sam Rivera', 'Jordan Lee', 'Casey Kim'],
            'button' => ['Read more', 'Learn more', 'Get started', 'Contact'],
        ],
        'long' => [
            'title' => [
                'A very long title that keeps going well beyond what a designer expects in this place, to show how the particle wraps, truncates or overflows its container',
                'Another long title, Supercalifragilisticexpialidociousandevenlongerwithoutanyspacesatallsothatitcannotwrap',
            ],
            'short' => ['Averyveryverylonglabelwithoutspaces', 'Second long label that wraps over several lines'],
            'text' => [
                'This description is deliberately very long. ' . str_repeat('It repeats the same sentence so the text is many lines long in a narrow column. ', 12),
                'Unbroken: ' . str_repeat('abcdefghij', 20),
            ],
            'html' => [
                '<p>' . str_repeat('A long paragraph of content that continues for a while. ', 20) . '</p><p>https://example.test/a/very/long/url/that/has/no/spaces/' . str_repeat('segment/', 15) . '</p>',
                '<p>' . str_repeat('x', 300) . '</p>',
            ],
            'name' => ['Maximiliana Alexandra Wolfeschlegelsteinhausenbergerdorff', 'Christopher Bartholomew Montgomery-Smythe'],
            'button' => ['A button label that is much too long for a button', 'Continue reading this very long article'],
        ],
        'unicode' => [
            'title' => ['Café déjà vu — naïve façade', 'Ελληνικά · Русский · 日本語のタイトル', '中文标题 🚀✨', 'Ünïcödé çhäràctérs'],
            'short' => ['Ñandú', 'Ωμέγα', '東京', 'Žluťoučký'],
            'text' => ['Crème brûlée, smörgåsbord, jalapeño and piñata.', 'Съешь же ещё этих мягких французских булок. 敏捷的棕色狐狸 😀', 'Ζαφείρι δέξου πάγκαλο, βαθῶν ψυχῆς τὸ σῆμα.', 'Łódź, Kraków, Gdańsk.'],
            'html' => ['<p>Café — <em>naïve</em> façade · 日本語 · 😀</p>', '<p>Ελληνικά & Русский</p>', '<p>中文内容</p>', '<p>Ünïcödé</p>'],
            'name' => ['Zoë Ångström', 'Søren Kierkegård', '山田 太郎', 'Αλέξανδρος'],
            'button' => ['Lire la suite', 'Подробнее', '続きを読む', 'Más información'],
        ],
        'rtl' => [
            'title' => ['عنوان تجريبي للعرض', 'כותרת לדוגמה', 'العنصر الثالث', 'פריט רביעי'],
            'short' => ['تسمية', 'תווית', 'ثالث', 'רביעי'],
            'text' => ['هذا وصف تجريبي باللغة العربية لعرض اتجاه النص من اليمين إلى اليسار.', 'זהו תיאור לדוגמה בעברית כדי לבדוק כיוון טקסט מימין לשמאל.', 'نص العنصر الثالث مع رقم 123.', 'טקסט הפריט הרביעי.'],
            'html' => ['<p dir="rtl">محتوى <strong>غني</strong> مع <a href="#showcase-anchor">رابط</a>.</p>', '<p dir="rtl">תוכן עשיר.</p>', '<p dir="rtl">محتوى</p>', '<p dir="rtl">תוכן</p>'],
            'name' => ['محمد علي', 'שרה כהן', 'فاطمة', 'דוד'],
            'button' => ['اقرأ المزيد', 'קרא עוד', 'ابدأ', 'צור קשר'],
        ],
        'html' => [
            'title' => ['Title with <em>markup</em> & "quotes" \'single\' <br> break', 'Fish & Chips < 5 > 3', 'Tom &amp; Jerry', '<span class="showcase-span">Span</span> title'],
            'short' => ['A & B', '<b>Bold</b>', '"Quoted"', '1 < 2'],
            'text' => ['Text with <strong>bold</strong>, an &amp; entity, a < sign and "quotes".', 'Line one<br>Line two', '&copy; 2026 &mdash; entities', 'Special: @#$%^*()_+={}[]|\\:;\'",.?/~`'],
            'html' => ['<h4>Heading inside content</h4><p>Paragraph with <code>code</code> &amp; <kbd>kbd</kbd>.</p><table><tr><th>A</th><td>1</td></tr></table>', '<blockquote>A quote</blockquote>', '<p>&lt;not a tag&gt;</p>', '<ol><li>One</li><li>Two</li></ol>'],
            'name' => ['O\'Brien & Sons', 'Dr. "Quotes"', '<b>Name</b>', 'Ann-Marie'],
            'button' => ['Go → next', 'Buy <now>', 'A & B', '"Click"'],
        ],
        'short' => [
            'title' => ['A', 'B', 'C', 'D'],
            'short' => ['A', 'B', 'C', 'D'],
            'text' => ['Short.', 'B.', 'C.', 'D.'],
            'html' => ['<p>Short.</p>', '<p>B.</p>', '<p>C.</p>', '<p>D.</p>'],
            'name' => ['Al', 'Bo', 'Cy', 'Di'],
            'button' => ['Go', 'OK', 'Yes', 'No'],
        ],
    ];
    }

    public const PROFILES = ['populated', 'long', 'unicode', 'rtl', 'html', 'short'];

    /**
     * Text of a kind ("title", "short", "text", "html", "name", "button") for item $index of a profile.
     */
    public static function text(string $profile, string $kind, int $index = 0): string
    {
        $sets = self::sets();
        $set = $sets[$profile][$kind] ?? $sets['populated'][$kind] ?? $sets['populated']['text'];

        return $set[$index % \count($set)];
    }

    /**
     * The image of item $index: items cycle through the aspect ratios, so a collection shows them all.
     */
    public static function image(int $index = 0): string
    {
        $cycle = ['landscape', 'portrait', 'square', 'wide', 'tall', 'avatar'];

        return self::IMAGES[$cycle[$index % \count($cycle)]];
    }
}
