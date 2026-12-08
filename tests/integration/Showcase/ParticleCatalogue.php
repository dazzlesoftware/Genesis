<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Showcase;

use Genesis\Framework\ParticleStyle\FieldClassifier;
use Genesis\Framework\ParticleStyle\PresetRepository;
use Genesis\Framework\ParticleStyle\PresetResolver;
use Genesis\Framework\ParticleStyles;
use Symfony\Component\Yaml\Yaml;

/**
 * Discovers every particle of the framework and the bundled themes from the files themselves (never a
 * hand-kept list): engine particles (engines/common/genesis-core/particles), platform particles
 * (engines/<platform>/genesis-core/particles), theme particles (themes/<theme>/<common|platform>/particles).
 *
 * For each particle: identifier, source files, platforms and themes, configuration schema (flattened fields,
 * with the content/source and content/query imports resolved), enumerated options, layout-like options,
 * collections, Particle Styles, content sources, asset dependencies and which theme particles override it.
 *
 * Used by the catalogue (bin/showcase catalogue), the scenario generator and the showcase build.
 */
final class ParticleCatalogue
{
    public const PLATFORMS = ['joomla', 'wordpress', 'grav', 'phpbb'];

    /** Field names (last segment) of enumerated options that change the particle's layout. */
    private const LAYOUT_NAMES = '/(^|_)(layout|style|mode|view|display|type|columns?|cols|grid|position|align(ment)?|direction|orientation|variant|variation|skin|design|template|placement|size|effect|animation|ratio|stack|order|width)(_|$)|layout|columns|position|align/i';

    /** Field types that hold an enumerated choice. */
    private const ENUM_TYPES = ['select.select', 'select.selectize', 'input.radios', 'input.multicheckbox'];

    /** Field types without a value (labels, separators, containers). */
    public const NON_VALUE_TYPES = ['separator.note', 'separator.separator', 'container.tabs', 'container.set'];

    private static ?array $cache = null;

    /** @var array<string, array<string, mixed>> blueprint imports, by type */
    private array $imports = [];

    public function __construct(private readonly string $root = GENESIS_ROOT)
    {
    }

    /**
     * Every particle, keyed by identifier: "engine/<name>", "<platform>/<name>" (platform particles) or
     * "theme/<theme>/<name>" (theme particles; platform folders of a theme: "theme/<theme>/<platform>/<name>").
     *
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        return self::$cache ??= (new self())->discover();
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function discover(): array
    {
        $particles = [];
        $themes = $this->themes();

        foreach ($this->blueprints($this->root . '/engines/common/genesis-core/particles') as $name => $file) {
            $particles["engine/{$name}"] = $this->entry("engine/{$name}", $name, $file, 'engine', null, null, ['joomla', 'wordpress', 'grav', 'phpbb'], array_keys($themes));
        }
        foreach (self::PLATFORMS as $platform) {
            foreach ($this->blueprints($this->root . "/engines/{$platform}/genesis-core/particles") as $name => $file) {
                $themesOfPlatform = array_keys(array_filter($themes, static fn (array $t): bool => \in_array($platform, $t['platforms'], true)));
                $particles["{$platform}/{$name}"] = $this->entry("{$platform}/{$name}", $name, $file, 'platform', $platform, null, [$platform], $themesOfPlatform);
            }
        }
        foreach ($themes as $theme => $details) {
            foreach (array_merge(['common'], self::PLATFORMS) as $folder) {
                foreach ($this->blueprints($this->root . "/themes/{$theme}/{$folder}/particles") as $name => $file) {
                    $id = $folder === 'common' ? "theme/{$theme}/{$name}" : "theme/{$theme}/{$folder}/{$name}";
                    $platforms = $folder === 'common' ? $details['platforms'] : [$folder];
                    $particles[$id] = $this->entry($id, $name, $file, 'theme', $folder === 'common' ? null : $folder, $theme, $platforms, [$theme]);
                }
            }
        }

        // A theme particle with the name of an engine particle replaces it in that theme.
        foreach ($particles as $id => $particle) {
            if ($particle['origin'] !== 'theme') {
                continue;
            }
            $engine = "engine/{$particle['name']}";
            if (isset($particles[$engine])) {
                $particles[$id]['overrides'] = $engine;
                $particles[$engine]['overriddenBy'][] = $particle['theme'];
                $particles[$engine]['themes'] = array_values(array_diff($particles[$engine]['themes'], [$particle['theme']]));
            }
        }

        ksort($particles);

        return $particles;
    }

    /**
     * Bundled themes (child themes are WordPress shells without particles) and the platforms each supports.
     *
     * @return array<string, array{platforms: list<string>}>
     */
    public function themes(): array
    {
        $themes = [];
        foreach (glob($this->root . '/themes/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $theme = basename($dir);
            // A theme has layouts; neon-demo is demo content (Grav pages and two particles of the Neon theme).
            if (!is_dir($dir . '/common/layouts')) {
                continue;
            }
            $platforms = array_values(array_filter(self::PLATFORMS, static fn (string $p): bool => is_dir("{$dir}/{$p}")));
            $themes[$theme] = ['platforms' => $platforms];
        }
        ksort($themes);

        return $themes;
    }

    /**
     * @return array<string, string> name => blueprint file
     */
    private function blueprints(string $dir): array
    {
        $files = [];
        foreach (glob($dir . '/*.yaml') ?: [] as $file) {
            $files[basename($file, '.yaml')] = $file;
        }
        ksort($files);

        return $files;
    }

    /**
     * @param list<string> $platforms
     * @param list<string> $themes
     * @return array<string, mixed>
     */
    private function entry(string $id, string $name, string $file, string $origin, ?string $platform, ?string $theme, array $platforms, array $themes): array
    {
        $blueprint = Yaml::parseFile($file) ?: [];
        $fields = $this->flatten($blueprint['form']['fields'] ?? []);
        $template = \dirname($file) . "/{$name}.html.twig";
        $twig = is_file($template) ? (string) file_get_contents($template) : '';

        $enums = [];
        $layouts = [];
        $collections = [];
        foreach ($fields as $path => $field) {
            if ($field['options'] !== null) {
                $enums[$path] = array_map('strval', array_keys($field['options']));
                if (preg_match(self::LAYOUT_NAMES, $field['name'])) {
                    $layouts[$path] = array_map('strval', array_keys($field['options']));
                }
            }
            if ($field['type'] === 'collection.list') {
                $collections[] = $path;
            }
        }

        $sources = [];
        if (isset($fields['content.source'])) {
            $sources[] = 'content/source';
        }
        if (array_filter($fields, static fn (array $f): bool => ($f['import'] ?? null) === 'content/query')) {
            $sources[] = 'content/query';
        }

        return [
            'id' => $id,
            'name' => $name,
            'title' => (string) ($blueprint['name'] ?? $name),
            'type' => (string) ($blueprint['type'] ?? 'particle'),
            'category' => isset($blueprint['category']) ? (string) $blueprint['category'] : null,
            'description' => isset($blueprint['description']) ? trim((string) $blueprint['description']) : null,
            'origin' => $origin,
            'platform' => $platform,
            'theme' => $theme,
            'platforms' => $platforms,
            'themes' => $themes,
            'overrides' => null,
            'overriddenBy' => [],
            'source' => [
                'blueprint' => $this->relative($file),
                'template' => is_file($template) ? $this->relative($template) : null,
                'scss' => $this->scss($name, $origin, $theme),
                // Templates the particle includes for one CMS (e.g. swiper-joomla.html.twig), without a blueprint of their own.
                'partials' => array_values(array_map(fn (string $p): string => $this->relative($p), array_filter(glob(\dirname($file) . "/{$name}-*.html.twig") ?: [], static fn (string $p): bool => !is_file(substr($p, 0, -10) . '.yaml')))),
            ],
            'caching' => $blueprint['configuration']['caching']['type'] ?? null,
            'fields' => $fields,
            'required' => array_keys(array_filter($fields, static fn (array $f): bool => $f['required'])),
            'enums' => $enums,
            'layouts' => $layouts,
            'collections' => $collections,
            'contentSources' => $sources,
            'particleStyles' => $this->particleStyles($name, $theme, $fields),
            'stylePresets' => $this->stylePresets($name, $theme, $fields),
            'dependencies' => $this->dependencies($twig),
            'interactive' => $this->interactive($twig),
        ];
    }

    /**
     * Fields of a blueprint, flattened to their configuration paths. Container fields (tabs, sets, "_" names) add
     * nothing to the path; collection item fields are listed under "<collection>[].<field>".
     *
     * @param array<mixed> $definitions
     * @return array<string, array<string, mixed>>
     */
    public function flatten(array $definitions, string $prefix = '', ?string $collection = null, ?string $import = null): array
    {
        $fields = [];
        foreach ($definitions as $key => $field) {
            if (!\is_array($field)) {
                continue;
            }
            $key = (string) $key;

            if (isset($field['import@'])) {
                $type = (string) ($field['import@']['type'] ?? '');
                $imported = $this->import($type);
                $fields += $this->flatten($imported['form']['fields'] ?? [], $prefix, $collection, $type);
                continue;
            }

            $type = (string) ($field['type'] ?? '');
            $isContainer = \in_array($type, ['container.tabs', 'container.set'], true) || ($type === '' && isset($field['fields']));
            if ($isContainer || (str_starts_with($key, '_') && isset($field['fields']))) {
                // Like the blueprint schema: "_" containers add nothing to the path, other containers nest their fields.
                $fields += $this->flatten($field['fields'] ?? [], str_starts_with($key, '_') ? $prefix : $prefix . $key . '.', $collection, $import);
                continue;
            }

            $name = ltrim($key, '.');
            $path = $collection !== null ? "{$collection}[].{$name}" : $prefix . $name;

            $options = null;
            if (\in_array($type, self::ENUM_TYPES, true) && isset($field['options']) && \is_array($field['options'])) {
                $options = [];
                foreach ($field['options'] as $value => $label) {
                    $options[(string) $value] = \is_scalar($label) ? (string) $label : (string) $value;
                }
            } elseif (\in_array($type, ['input.checkbox', 'checkbox', 'enable.enable'], true)) {
                $options = ['1' => 'On', '0' => 'Off'];
            }

            $fields[$path] = [
                'path' => $path,
                'name' => self::lastSegment($name),
                'type' => $type,
                'label' => isset($field['label']) && \is_scalar($field['label']) ? (string) $field['label'] : null,
                'default' => $field['default'] ?? null,
                'options' => $options,
                'min' => isset($field['min']) && is_numeric($field['min']) ? $field['min'] + 0 : null,
                'max' => isset($field['max']) && is_numeric($field['max']) ? $field['max'] + 0 : null,
                'required' => !empty($field['required']) || !empty($field['validate']['required']),
                'showWhen' => $field['show_when'] ?? null,
                'filter' => isset($field['filter']) && \is_string($field['filter']) ? $field['filter'] : null,
                'collection' => $collection,
                'import' => $import,
            ];

            if ($type === 'collection.list' && isset($field['fields']) && \is_array($field['fields'])) {
                $fields += $this->flatten($field['fields'], '', $path, $import);
            }
        }

        return $fields;
    }

    /**
     * @return array<string, mixed>
     */
    private function import(string $type): array
    {
        if (!isset($this->imports[$type])) {
            $file = $this->root . "/engines/common/genesis-core/blueprints/{$type}.yaml";
            $this->imports[$type] = is_file($file) ? (Yaml::parseFile($file) ?: []) : [];
        }

        return $this->imports[$type];
    }

    /**
     * @return list<string>
     */
    private function scss(string $name, string $origin, ?string $theme): array
    {
        $candidates = $origin === 'theme'
            ? ["themes/{$theme}/common/scss/{$theme}/particles/_{$name}.scss", "themes/{$theme}/common/scss/particles/_{$name}.scss"]
            : ["engines/common/genesis-core/scss/genesis-core/particles/_{$name}.scss"];

        return array_values(array_filter($candidates, fn (string $file): bool => is_file($this->root . '/' . $file)));
    }

    /**
     * Particle Styles: the engine section (engines/common/genesis-core/blueprints/styles/particle-<name>.yaml) or the
     * theme's own section, and whether the particle has a Style Source field.
     *
     * @param array<string, array<string, mixed>> $fields
     * @return array{section: string|null, stylesource: bool}
     */
    private function particleStyles(string $name, ?string $theme, array $fields): array
    {
        $section = null;
        $engine = "engines/common/genesis-core/blueprints/styles/particle-{$name}.yaml";
        $own = $theme !== null ? "themes/{$theme}/common/blueprints/styles/particle-{$name}.yaml" : null;
        if ($own !== null && is_file($this->root . '/' . $own)) {
            $section = $own;
        } elseif (is_file($this->root . '/' . $engine)) {
            $section = $engine;
        }

        return ['section' => $section, 'stylesource' => isset($fields['stylesource'])];
    }

    /**
     * The style presets the particle supports and the preset roles of its fields
     * (docs/architecture/particle-design-system.md): the framework presets with the theme's own
     * presets and schema merged over them, as Genesis\Framework\ParticleStyles resolves them.
     *
     * @param array<string, array<string, mixed>> $fields
     * @return array{supported: list<string>, roles: array<string, string>}
     */
    private function stylePresets(string $name, ?string $theme, array $fields): array
    {
        $engine = $this->root . '/engines/common/genesis-core/particle-styles';
        $themeDir = $theme !== null ? "{$this->root}/themes/{$theme}/common/particle-styles" : null;
        $schema = Yaml::parseFile($engine . '/schema.yaml');
        if ($themeDir && is_file($themeDir . '/schema.yaml')) {
            $schema = array_replace_recursive($schema, (array) Yaml::parseFile($themeDir . '/schema.yaml'));
        }
        $read = static function (?string $dir): array {
            $presets = [];
            foreach ($dir ? (glob($dir . '/presets/*.yaml') ?: []) : [] as $file) {
                $presets[basename($file, '.yaml')] = (array) Yaml::parseFile($file);
            }

            return $presets;
        };
        $repository = new PresetRepository($read($engine), $read($themeDir));
        $resolver = new PresetResolver(new FieldClassifier($schema));

        // Top-level fields as blueprint definitions.
        $definitions = [];
        foreach ($fields as $path => $field) {
            if ($field['collection'] === null && !str_contains($path, '.')) {
                $definitions[$path] = array_filter(['type' => $field['type'], 'options' => $field['options'], 'min' => $field['min'], 'max' => $field['max'], 'default' => $field['default']], static fn ($v) => $v !== null);
            }
        }

        return [
            'supported' => array_keys(ParticleStyles::supportedPresets($repository, $resolver, $name, $definitions)),
            'roles' => $resolver->roles($name, $definitions),
        ];
    }
    /**
     * Assets the template loads.
     *
     * @return array{scripts: list<string>, styles: list<string>, libraries: list<string>, inline: array{scripts: bool, styles: bool}}
     */
    private function dependencies(string $twig): array
    {
        preg_match_all("#url\\(\\s*['\"]([^'\"]+)['\"]#", $twig, $urls);
        $scripts = [];
        $styles = [];
        foreach (array_unique($urls[1]) as $url) {
            if (preg_match('/\.m?js(\?|$)/', $url)) {
                $scripts[] = $url;
            } elseif (preg_match('/\.css(\?|$)/', $url)) {
                $styles[] = $url;
            }
        }
        sort($scripts);
        sort($styles);

        $libraries = [];
        foreach (['bootstrap' => '/\bbootstrap\b/i', 'swiper' => '/swiper/i', 'lightcase' => '/lightcase/i', 'aos' => '/\baos\b/i', 'leaflet' => '/leaflet/i', 'google-maps' => '/maps\.googleapis/i', 'chart' => '/chart\.js|new Chart/i'] as $library => $pattern) {
            if (preg_match($pattern, $twig)) {
                $libraries[] = $library;
            }
        }

        return [
            'scripts' => $scripts,
            'styles' => $styles,
            'libraries' => $libraries,
            'inline' => [
                'scripts' => (bool) preg_match('/{%\s*(scripts|script)\b/', $twig),
                'styles' => (bool) preg_match('/{%\s*(styles|style)\b/', $twig),
            ],
        ];
    }

    /**
     * Interactive behaviour the template has (used to pick the functional browser tests).
     *
     * @return list<string>
     */
    private function interactive(string $twig): array
    {
        $kinds = [];
        $patterns = [
            'accordion' => '/accordion|data-bs-toggle="collapse"|aria-expanded/i',
            'tabs' => '/role="tab"|data-bs-toggle="(tab|pill)"|tablist/i',
            'carousel' => '/carousel|swiper|slider|slideshow/i',
            'modal' => '/modal|lightcase|lightbox|popup/i',
            'dropdown' => '/dropdown/i',
            'tooltip' => '/tooltip|popover/i',
            'form' => '/<form\b|<input\b|<select\b|<textarea\b/i',
            'media' => '/<video\b|<audio\b|<iframe\b/i',
            'counter' => '/counter|countup|data-count/i',
        ];
        foreach ($patterns as $kind => $pattern) {
            if (preg_match($pattern, $twig)) {
                $kinds[] = $kind;
            }
        }

        return $kinds;
    }

    private function relative(string $file): string
    {
        return ltrim(str_replace('\\', '/', substr($file, \strlen($this->root))), '/');
    }

    private static function lastSegment(string $path): string
    {
        $parts = explode('.', $path);

        return (string) end($parts);
    }
}
