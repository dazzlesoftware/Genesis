<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Showcase;

use Genesis\Framework\Platform;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersThemePages;
use Symfony\Component\Yaml\Yaml;

/**
 * Builds the Genesis Particle Showcase of one theme (bin/showcase build): one page per particle the theme has
 * (engine particles it does not override, and its own particles), with every generated scenario
 * (ScenarioGenerator) in a section of its own, rendered as a full page of the theme by the real layout,
 * particle and document code, with the theme's stylesheets compiled by the SCSS compiler.
 * Pages go to tests/.showcase/<theme>/ (git-ignored), with a manifest the browser tests and the report read.
 *
 * A page that fails to render is rendered again scenario by scenario: the failing scenarios are recorded in the
 * manifest (and fail this test), the others still make a page.
 *
 * Not part of the integration suite (group "showcase", excluded in phpunit.integration.xml.dist); bin/showcase runs
 * it with SHOWCASE_THEMES / SHOWCASE_PARTICLES / SHOWCASE_OUT.
 *
 * @group showcase
 */
final class ShowcaseBuildTest extends IntegrationTestCase
{
    use RendersThemePages;

    /** Particle types the showcase renders; positions and modules need the CMS (tests/e2e). */
    private const RENDERED_TYPES = ['particle', 'atom', 'system', 'spacer'];

    /**
     * @return iterable<string, array{string}>
     */
    public static function themes(): iterable
    {
        $only = self::listFromEnv('SHOWCASE_THEMES');
        foreach (array_keys((new ParticleCatalogue())->themes()) as $theme) {
            if ($only === null || \in_array($theme, $only, true)) {
                yield $theme => [$theme];
            }
        }
    }

    /**
     * @dataProvider themes
     */
    public function testBuildTheme(string $theme): void
    {
        $out = (getenv('SHOWCASE_OUT') ?: GENESIS_ROOT . '/tests/.showcase') . "/{$theme}";
        if (!is_dir($out)) {
            mkdir($out, 0777, true);
        }
        $catalogue = ParticleCatalogue::all();
        $onlyParticles = self::listFromEnv('SHOWCASE_PARTICLES');

        $manifest = ['theme' => $theme, 'generated' => gmdate('c'), 'pages' => [], 'skipped' => [], 'errors' => []];
        foreach ($catalogue as $id => $particle) {
            if (!\in_array($theme, $particle['themes'], true) || $particle['origin'] === 'platform') {
                continue;
            }
            if ($onlyParticles !== null && !\in_array($particle['name'], $onlyParticles, true) && !\in_array($id, $onlyParticles, true)) {
                continue;
            }
            if (!\in_array($particle['type'], self::RENDERED_TYPES, true)) {
                $manifest['skipped'][$id] = "type {$particle['type']} needs the CMS (tested in tests/e2e)";
                continue;
            }

            $scenarios = (new ScenarioGenerator($particle))->scenarios();
            $slug = self::pageSlug($particle);
            $started = microtime(true);
            $result = $particle['type'] === 'atom'
                ? $this->buildAtomPages($theme, $particle, $scenarios, $out, $slug)
                : $this->buildParticlePage($theme, $particle, $scenarios, $out, $slug);
            if (\in_array($particle['type'], ['particle', 'system'], true) && !$result['errors']) {
                $placement = $this->buildPlacementPage($theme, $particle, $scenarios, $out, $slug);
                $result['files'] = [...$result['files'], ...$placement['files']];
                $result['errors'] += $placement['errors'];
            }
            $manifest['pages'][$slug] = [
                'particle' => $id,
                'name' => $particle['name'],
                'title' => $particle['title'],
                'type' => $particle['type'],
                'origin' => $particle['origin'],
                'files' => $result['files'],
                'scenarios' => array_map(static fn (array $s): array => ['id' => $s['id'], 'group' => $s['group'], 'title' => $s['title']], $scenarios),
                'failed' => array_keys($result['errors']),
                'empty' => $result['empty'],
                'interactive' => $particle['interactive'],
                'seconds' => round(microtime(true) - $started, 2),
            ];
            foreach ($result['errors'] as $scenario => $message) {
                $manifest['errors']["{$slug}#{$scenario}"] = $message;
            }
        }

        // Full pages: the theme's own layout presets (only in a build of every particle).
        if ($onlyParticles === null) {
            foreach ($this->buildLayoutPages($theme, $out) as $slug => $page) {
                foreach ($page['errors'] as $section => $message) {
                    $manifest['errors']["{$slug}#{$section}"] = $message;
                }
                unset($page['errors']);
                $manifest['pages'][$slug] = $page;
            }
        }

        file_put_contents("{$out}/manifest.json", json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        self::assertNotEmpty($manifest['pages'], "The showcase of {$theme} has pages.");
        self::assertSame([], $manifest['errors'], "Scenarios of {$theme} that failed to render (tests/.showcase/{$theme}/manifest.json).");
    }

    /**
     * @param array<string, mixed> $particle
     * @param list<array<string, mixed>> $scenarios
     * @return array{files: list<string>, errors: array<string, string>, empty: list<string>}
     */
    private function buildParticlePage(string $theme, array $particle, array $scenarios, string $out, string $slug): array
    {
        $errors = [];
        try {
            $html = $this->renderScenarios($theme, $particle, $scenarios);
        } catch (\Throwable $e) {
            // Find the scenarios that fail, then render the page without them.
            $working = [];
            foreach ($scenarios as $scenario) {
                try {
                    $this->renderScenarios($theme, $particle, [$scenario]);
                    $working[] = $scenario;
                } catch (\Throwable $inner) {
                    $errors[$scenario['id']] = self::describe($inner);
                }
            }
            if (!$errors) {
                // Only fails together (an interaction between instances).
                $errors['page'] = self::describe($e);
            }
            $html = $working ? $this->renderScenarios($theme, $particle, $working) : '<!DOCTYPE html><html><body></body></html>';
            $scenarios = $working;
        }

        file_put_contents("{$out}/{$slug}.html", ShowcasePage::decorate($html, $theme, $particle, $scenarios, $errors, $empty));

        return ['files' => ["{$slug}.html"], 'errors' => $errors, 'empty' => $empty];
    }

    /**
     * The populated scenario in the containers of a real layout: boxed and fluid sections, a narrow (3/12) column next
     * to a wide one, two instances side by side, the header and the footer (the theme styles these by id).
     *
     * @param array<string, mixed> $particle
     * @param list<array<string, mixed>> $scenarios
     * @return array{files: list<string>, errors: array<string, string>}
     */
    private function buildPlacementPage(string $theme, array $particle, array $scenarios, string $out, string $slug): array
    {
        $base = null;
        foreach ($scenarios as $scenario) {
            if ($scenario['id'] === 'populated' || ($base === null && $scenario['id'] === 'defaults')) {
                $base = $scenario;
            }
        }
        if ($base === null) {
            return ['files' => [], 'errors' => []];
        }
        // [id, title, section, attributes, column widths (one instance per column)]
        $placements = [
            ['placement-boxed', 'Boxed section', 'showcase-1', ['boxed' => '1'], [12]],
            ['placement-fluid', 'Full-width section, content flush', 'showcase-2', ['boxed' => '2'], [12]],
            ['placement-narrow', 'Narrow column (3/12) next to a wide one (9/12)', 'showcase-3', ['boxed' => ''], [3, 9]],
            ['placement-halves', 'Two instances side by side (6/12 each)', 'showcase-4', ['boxed' => ''], [6, 6]],
            ['placement-header', 'Header section', 'header', ['boxed' => ''], [12]],
            ['placement-footer', 'Footer section', 'footer', ['boxed' => ''], [12]],
        ];
        $layout = ['version' => 3, 'preset' => ['name' => 'showcase', 'timestamp' => 1767225600], 'layout' => [], 'structure' => [], 'content' => []];
        $labels = [];
        $number = 1001;
        foreach ($placements as [$id, $title, $section, $attributes, $columns]) {
            $row = [];
            foreach ($columns as $width) {
                $block = self::blockId($particle, $number++);
                $row[] = $width === 12 ? $block : "{$block} {$width}";
                $layout['content'][$block] = ['title' => $particle['title'], 'attributes' => $base['attributes']];
            }
            $layout['layout']["/{$section}/"] = [$row];
            $structure = ['type' => 'section', 'attributes' => $attributes + ['class' => 'showcase-scenario']];
            if (\in_array($section, ['header', 'footer'], true)) {
                $structure['subtype'] = $section;
            }
            $layout['structure'][$section] = $structure;
            $labels[] = ['id' => $id, 'group' => 'placement', 'title' => $title, 'section' => $section, 'attributes' => $base['attributes'], 'wrapper' => $base['wrapper'] ?? []];
        }

        $file = "{$slug}--placement.html";
        try {
            $this->prepareMedia($theme);
            $html = $this->renderPage($theme, 'default', '<p>Page content of the showcase.</p>', static fn (): string => Yaml::dump($layout, 12, 2));
        } catch (\Throwable $e) {
            return ['files' => [], 'errors' => ['placement' => self::describe($e)]];
        }
        file_put_contents("{$out}/{$file}", ShowcasePage::decorate($html, $theme, $particle, $labels, []));

        return ['files' => [$file], 'errors' => []];
    }

    /**
     * Full-page integration pages: every layout preset of the theme (themes/<theme>/common/layouts, not the system
     * presets _error, _offline, _body_only) rendered as a whole page with the theme's own particle settings, as a
     * site shows it out of the box. Each top-level section is a "scenario" of the page, so the browser checks report
     * per section.
     *
     * @return array<string, array<string, mixed>> slug => manifest page (with 'errors')
     */
    private function buildLayoutPages(string $theme, string $out): array
    {
        $pages = [];
        foreach (glob(GENESIS_ROOT . "/themes/{$theme}/common/layouts/*.yaml") ?: [] as $file) {
            $preset = basename($file, '.yaml');
            if (str_starts_with($preset, '_')) {
                continue;
            }
            $name = 'page-' . ScenarioGenerator::slug($preset);
            $page = ['id' => "layout/{$preset}", 'name' => $name, 'title' => 'Page: ' . ucwords(str_replace(['_-_', '_', '-'], [' – ', ' ', ' '], $preset)), 'origin' => 'theme', 'type' => 'page', 'source' => ['blueprint' => substr($file, \strlen(GENESIS_ROOT) + 1)]];
            $slug = self::pageSlug($page);
            $started = microtime(true);
            $errors = [];
            $labels = [];
            try {
                $this->prepareMedia($theme);
                $html = $this->renderPage($theme, $preset, '<h1>Page content</h1><p>Deterministic page content of the showcase.</p>', self::withoutJoomlaModules(...));
                // Top-level sections of the page only: a nested one (#g-mainbar in #g-container-main) belongs to its
                // parent, and a label inserted before it sat in the parent's flex row and squeezed the section.
                foreach (self::topLevelSections($html) as $section) {
                    $labels[$section] ??= ['id' => $section, 'group' => 'page', 'title' => ucfirst(str_replace('-', ' ', $section)) . ' section', 'section' => $section, 'attributes' => []];
                }
                $labels = array_values($labels);
                file_put_contents("{$out}/{$slug}.html", ShowcasePage::decorate($html, $theme, $page, $labels, [], $empty));
            } catch (\Throwable $e) {
                $errors['render'] = self::describe($e);
                $empty = [];
            }
            $pages[$slug] = [
                'particle' => $page['id'], 'name' => $name, 'title' => $page['title'], 'type' => 'page', 'origin' => 'theme',
                'files' => $errors ? [] : ["{$slug}.html"],
                'scenarios' => array_map(static fn (array $l): array => ['id' => $l['id'], 'group' => $l['group'], 'title' => $l['title']], $labels),
                'failed' => array_keys($errors), 'empty' => $empty, 'interactive' => [],
                'seconds' => round(microtime(true) - $started, 2), 'errors' => $errors,
            ];
        }

        return $pages;
    }

    /**
     * Ids (without "g-") of the layout sections that are not inside another layout section, in document order.
     *
     * @return list<string>
     */
    private static function topLevelSections(string $html): array
    {
        $document = new \DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR);
        libxml_clear_errors();
        $section = "(self::section or self::header or self::footer or self::aside or self::nav) and starts-with(@id, 'g-')";
        $ids = [];
        foreach ((new \DOMXPath($document))->query("//*[{$section}][not(ancestor::*[{$section}])]") ?: [] as $node) {
            if ($node instanceof \DOMElement && preg_match('/^g-([a-z0-9-]+)$/', $node->getAttribute('id'), $m)) {
                $ids[] = $m[1];
            }
        }

        return $ids;
    }

    /**
     * A preset made for one CMS can hold a particle only that CMS's engine has: a Joomla module instance
     * (position-module-*), Content Array, Search, Login, ... (engines/<platform>/genesis-core/particles, not in
     * engines/common). The neutral test platform renders each as a labelled Custom HTML placeholder in its place.
     */
    private static function withoutJoomlaModules(string $yaml): string
    {
        static $platformOnly = null;
        if ($platformOnly === null) {
            $platformOnly = ['position-module' => 'Joomla module'];
            foreach (glob(GENESIS_ROOT . '/engines/{joomla,wordpress,grav}/genesis-core/particles/*.yaml', GLOB_BRACE) ?: [] as $file) {
                $name = basename($file, '.yaml');
                if (!is_file(GENESIS_ROOT . "/engines/common/genesis-core/particles/{$name}.yaml")) {
                    $platformOnly[$name] = 'platform particle';
                }
            }
        }
        $names = implode('|', array_map(static fn (string $n): string => preg_quote($n, '/'), array_keys($platformOnly)));
        if (!preg_match_all("/(?<![\w-])({$names})-(\d+)\b/", $yaml, $matches, PREG_SET_ORDER)) {
            return $yaml;
        }
        // Ids a preset cannot already use (layout ids are custom-<4 digits>).
        $renamed = [];
        $kinds = [];
        foreach ($matches as $n => [$key, $name, $id]) {
            $renamed[$key] ??= "custom-999{$n}{$id}";
            $kinds[$renamed[$key]] = $platformOnly[$name];
        }
        $data = Yaml::parse(strtr($yaml, $renamed));
        foreach ($renamed as $key) {
            $title = (string) ($data['content'][$key]['title'] ?? 'Particle');
            $data['content'][$key]['attributes'] = ['enabled' => 1, 'html' => '<p class="showcase-module">' . htmlspecialchars($title, ENT_QUOTES) . " ({$kinds[$key]})</p>"];
        }

        return Yaml::dump($data, 20, 2);
    }

    /**
     * Atoms are page-wide (page settings), not layout blocks: one page per scenario.
     *
     * @param array<string, mixed> $particle
     * @param list<array<string, mixed>> $scenarios
     * @return array{files: list<string>, errors: array<string, string>, empty: list<string>}
     */
    private function buildAtomPages(string $theme, array $particle, array $scenarios, string $out, string $slug): array
    {
        $files = [];
        $errors = [];
        foreach ($scenarios as $scenario) {
            try {
                $html = $this->renderAtom($theme, $particle, $scenario);
            } catch (\Throwable $e) {
                $errors[$scenario['id']] = self::describe($e);
                continue;
            }
            $file = "{$slug}--{$scenario['id']}.html";
            file_put_contents("{$out}/{$file}", ShowcasePage::decorate($html, $theme, $particle, [$scenario], []));
            $files[] = $file;
        }

        return ['files' => $files, 'errors' => $errors, 'empty' => []];
    }

    /**
     * Renders a page whose layout has one section per scenario, each holding one instance of the particle.
     *
     * @param array<string, mixed> $particle
     * @param list<array<string, mixed>> $scenarios
     */
    private function renderScenarios(string $theme, array $particle, array $scenarios): string
    {
        $layout = ['version' => 3, 'preset' => ['name' => 'showcase', 'timestamp' => 1767225600], 'layout' => [], 'structure' => [], 'content' => []];
        foreach ($scenarios as $i => $scenario) {
            $section = 'showcase-' . ($i + 1);
            $block = self::blockId($particle, 1001 + $i);
            $layout['layout']["/{$section}/"] = [[$block]];
            $layout['structure'][$section] = ['type' => 'section', 'attributes' => ['boxed' => '', 'class' => 'showcase-scenario']];
            $layout['content'][$block] = ['title' => $particle['title'], 'attributes' => $scenario['attributes']];
        }

        $this->prepareMedia($theme);

        return $this->renderPage($theme, 'default', '<p>Page content of the showcase.</p>', static fn (): string => Yaml::dump($layout, 12, 2));
    }

    /**
     * @param array<string, mixed> $particle
     * @param array<string, mixed> $scenario
     */
    private function renderAtom(string $theme, array $particle, array $scenario): string
    {
        // The theme's own atoms (Bootstrap and other frameworks), then the showcased atom.
        $head = GENESIS_ROOT . "/themes/{$theme}/common/config/default/page/head.yaml";
        $config = is_file($head) ? (Yaml::parseFile($head) ?: []) : [];
        $config['atoms'] = array_values(array_filter((array) ($config['atoms'] ?? []), static fn ($atom): bool => \is_array($atom) && ($atom['type'] ?? '') !== $particle['name']));
        $config['atoms'][] = ['type' => $particle['name'], 'title' => $particle['title'], 'id' => "{$particle['name']}-1001", 'attributes' => $scenario['attributes'] + ['enabled' => '1']];
        $this->siteFile('theme/config/default/page/head.yaml', Yaml::dump($config, 12, 2));

        $this->prepareMedia($theme);
        $layout = ['version' => 3, 'preset' => ['name' => 'showcase', 'timestamp' => 1767225600], 'layout' => ['/showcase-1/' => [['system-content-1001']]], 'structure' => ['showcase-1' => ['type' => 'section', 'attributes' => ['boxed' => '', 'class' => 'showcase-scenario']]], 'content' => []];

        try {
            return $this->renderPage($theme, 'default', '<p>Atoms add scripts, styles or markup to the page: see the page source.</p>', static fn (): string => Yaml::dump($layout, 12, 2));
        } finally {
            // The page settings of this atom must not reach the pages built after it.
            @unlink($this->site . '/theme/config/default/page/head.yaml');
        }
    }

    /**
     * The showcase media in the theme's shared media folder (genesis-media://showcase).
     */
    private function prepareMedia(string $theme): void
    {
        static $done = [];
        if (isset($done[$theme])) {
            return;
        }
        $target = GENESIS_ROOT . "/tests/.sites/.cache/{$theme}/media/showcase";
        if (!is_dir($target)) {
            mkdir($target, 0777, true);
        }
        $sources = [];
        foreach (glob(GENESIS_ROOT . '/tests/showcase/fixtures/media/showcase/*') ?: [] as $file) {
            $sources[basename($file)] = $file;
        }
        foreach (Fixtures::THEME_MEDIA as $name => $source) {
            $sources[$name] = GENESIS_ROOT . '/' . $source;
        }
        // Copy new and changed fixtures (a fixture added later must reach the existing media folders).
        foreach ($sources as $name => $source) {
            $copy = "{$target}/{$name}";
            if (!is_file($copy) || filesize($copy) !== filesize($source) || filemtime($copy) < filemtime($source)) {
                copy($source, $copy);
            }
        }
        // The theme's own images (genesis-media://header/img01.jpg in the presets and section styles): a real site
        // finds them in the theme's images folder, the test platform only in the media folder. Also under images/:
        // the theme CSS refers to them relative to its compiled CSS (url(../images/patterns/noise.png)), which the
        // showcase compiles into media/css-compiled.
        $images = GENESIS_ROOT . "/themes/{$theme}/common/images";
        if (is_dir($images)) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($images, \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($images) + 1));
                foreach ([dirname($target) . "/{$relative}", dirname($target) . "/images/{$relative}"] as $copy) {
                    if (!is_file($copy) || filesize($copy) !== $file->getSize()) {
                        @mkdir(dirname($copy), 0777, true);
                        copy($file->getPathname(), $copy);
                    }
                }
            }
        }
        $done[$theme] = true;
    }

    /**
     * @param array<string, mixed> $particle
     */
    private static function blockId(array $particle, int $number): string
    {
        return match ($particle['type']) {
            'system' => "system-{$particle['name']}-{$number}",
            'spacer' => "spacer-{$number}",
            default => "{$particle['name']}-{$number}",
        };
    }

    /**
     * @param array<string, mixed> $particle
     */
    public static function pageSlug(array $particle): string
    {
        return ($particle['origin'] === 'theme' ? 'theme-' : 'engine-') . ScenarioGenerator::slug($particle['name']);
    }

    private static function describe(\Throwable $e): string
    {
        $previous = $e->getPrevious();
        $message = \get_class($e) . ': ' . $e->getMessage();
        if ($previous !== null) {
            $message .= ' <- ' . \get_class($previous) . ': ' . $previous->getMessage();
        }

        return $message;
    }

    /**
     * @return list<string>|null
     */
    private static function listFromEnv(string $name): ?array
    {
        $value = getenv($name);
        if ($value === false || trim($value) === '') {
            return null;
        }

        return array_values(array_filter(array_map('trim', explode(',', $value))));
    }
}
