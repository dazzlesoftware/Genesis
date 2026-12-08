<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Showcase;

/**
 * Generates the showcase scenarios of a particle from its catalogue entry (ParticleCatalogue): its configuration
 * schema decides what is generated, nothing is written per particle.
 *
 * Scenarios (stable identifiers "<scenario>"; the page identifier adds the theme and particle):
 *
 *   defaults           the blueprint defaults only (no attributes)
 *   populated          every field filled with realistic content; collections with 3 items
 *   empty              text fields empty, collections without items
 *   minimal            required fields only; one item with only its first text field
 *   items-1, items-12  one item, many items (particles with collections)
 *   content-<profile>  long, unicode, rtl, html, short texts (Fixtures::PROFILES)
 *   images-missing     every image points at a file that does not exist
 *   images-portrait, images-square, images-small  one aspect ratio for every image
 *   links-external, links-missing                 links to example.test, or no links
 *   option-<field>-<value>                        every value of every enumerated option except the default, one at
 *                                                 a time on top of "populated" (with the fields its show_when needs)
 *   layouts-<n>        pairwise combinations of the layout-like options (2+ such options), greedy covering array
 *   bounds-min, bounds-max                        every number field at its minimum, its maximum
 *   invalid            unknown option values and out-of-range numbers (what an old or hand-edited configuration has)
 *   security-attributes  every plain text field tries to break out of an HTML attribute (`" data-xss="1`); the
 *                      browser checks fail when any element gets the attribute. HTML fields accept markup by design
 *                      and keep their content; number-like text fields keep their numbers.
 *
 * Excluded, with the reason recorded in the catalogue report (exclusions()):
 *   - Fields of the content/source and content/query imports (CMS content): the showcase uses manual content;
 *     CMS sources are tested on the CMS (tests/e2e).
 *   - Non-numeric text in number fields: PHP 8 throws on arithmetic with it, and the admin's server-side validation
 *     rejects it (ServerValidationTest), so no saved configuration has it.
 *   - Combinations of non-layout options beyond one-at-a-time: every value is still exercised; layouts get pairwise.
 */
final class ScenarioGenerator
{
    /** Every field type of the blueprints and how it is filled. A new type fails ShowcaseCatalogueTest until it is added here. */
    public const FIELD_TYPES = [
        'input.text' => 'text', 'textarea.textarea' => 'html', 'editor.codemirror' => 'html', 'editor.tinymce' => 'html', 'input.editor' => 'html',
        'select.select' => 'enum', 'select.selectize' => 'enum', 'input.radios' => 'enum', 'input.multicheckbox' => 'multi', 'select.date' => 'enum',
        'input.number' => 'number', 'input.checkbox' => 'bool', 'checkbox' => 'bool', 'enable.enable' => 'bool',
        'input.selectize' => 'classes', 'input.imagepicker' => 'image', 'input.videopicker' => 'video', 'input.filepicker' => 'file',
        'input.icon' => 'icon', 'input.colorpicker' => 'color', 'input.fonts' => 'default', 'input.date' => 'date',
        'collection.list' => 'collection', 'collection.keyvalue' => 'keyvalue',
        'separator.note' => 'none', 'separator.separator' => 'none', 'container.tabs' => 'none', 'container.set' => 'none',
        // CMS-bound or menu-bound: blueprint defaults (module, widget, menu and category pickers need the CMS).
        'genesis.module' => 'default', 'genesis.widget' => 'default', 'menu.list' => 'default', 'menu.item' => 'default',
        'joomla.categories' => 'default', 'wordpress.categories' => 'default', 'input.block-variations' => 'default',
        'content.source' => 'manual', 'content.items' => 'default', 'content.terms' => 'default', 'content.fields' => 'default', 'content.ordering' => 'default',
        'input.hidden' => 'default',
    ];

    private const LINK = '/(^|_)(link|url|href|permalink|website|more|readmore_link)$|link|url$/i';
    private const TECHNICAL = '/^(-?\d+(\.\d+)?(px|em|rem|%|s|ms|vh|vw|deg|fr)?(\s+-?\d+(\.\d+)?(px|em|rem|%|s|ms|vh|vw|deg|fr)?)*|#[0-9a-f]{3,8}|rgba?\(.*\)|_self|_blank|_parent|_top|true|false|none|auto|inherit|[#.][A-Za-z_][\w-]*([\s,>+~.#:\[\]="\w-]*)?)$/i';

    /** @var array<string, mixed> */
    private array $entry;

    /** @var array<string, array<string, mixed>> */
    private array $fields;

    /**
     * @param array<string, mixed> $entry catalogue entry
     */
    public function __construct(array $entry)
    {
        $this->entry = $entry;
        $this->fields = array_filter($entry['fields'], static fn (array $f): bool => self::kind($f) !== 'none');
    }

    public static function kind(array $field): string
    {
        $type = (string) $field['type'];
        if (!isset(self::FIELD_TYPES[$type])) {
            throw new \UnexpectedValueException("Field type \"{$type}\" ({$field['path']}) is unknown to the showcase scenario generator: add it to ScenarioGenerator::FIELD_TYPES.");
        }

        return self::FIELD_TYPES[$type];
    }

    /**
     * @return list<array{id: string, group: string, title: string, attributes: array<string, mixed>, wrapper?: array<string, string>}>
     */
    public function scenarios(): array
    {
        $scenarios = [];
        $used = [];
        $add = static function (string $id, string $group, string $title, array $attributes, array $wrapper = []) use (&$scenarios, &$used): void {
            // Values that differ only in punctuation ("ddd,dd", "ddd.dd") make the same slug: keep identifiers unique and stable.
            if (isset($used[$id])) {
                $id .= '-' . substr(md5($title), 0, 6);
            }
            $used[$id] = true;
            $scenarios[] = ['id' => $id, 'group' => $group, 'title' => $title, 'attributes' => $attributes] + ($wrapper ? ['wrapper' => $wrapper] : []);
        };

        $collections = array_values(array_filter($this->entry['collections'], fn (string $c): bool => !$this->isImported($c)));
        $hasImages = (bool) $this->fieldsOfKind('image');
        $hasLinks = (bool) array_filter($this->fields, fn (array $f): bool => self::kind($f) === 'text' && preg_match(self::LINK, $f['name']) && !$this->isImported($f['path']));

        $add('defaults', 'content', 'Blueprint defaults (no configuration)', []);
        $add('populated', 'content', 'Every field filled, 3 items', $this->fill('populated', 3));
        $add('empty', 'content', 'Empty text fields, no items', $this->fill('empty', 0));
        $add('minimal', 'content', 'Required fields only, one minimal item', $this->minimal());
        if ($collections) {
            $add('items-1', 'content', 'One item', $this->fill('populated', 1));
            $add('items-12', 'content', 'Twelve items', $this->fill('populated', 12));
        }
        foreach (['long', 'unicode', 'rtl', 'html', 'short'] as $profile) {
            $add("content-{$profile}", 'content', ucfirst($profile) . ' content', $this->fill($profile, 3), $profile === 'rtl' ? ['dir' => 'rtl', 'lang' => 'ar'] : []);
        }
        if ($hasImages) {
            $add('images-missing', 'media', 'Image files that do not exist', $this->fill('populated', 3, ['image' => Fixtures::MISSING_IMAGE]));
            foreach (['portrait', 'square', 'small'] as $ratio) {
                $add("images-{$ratio}", 'media', ucfirst($ratio) . ' images', $this->fill('populated', 3, ['image' => Fixtures::IMAGES[$ratio]]));
            }
        }
        if ($hasLinks) {
            $add('links-external', 'links', 'External links (example.test)', $this->fill('populated', 3, ['link' => 'https://example.test/showcase']));
            $add('links-missing', 'links', 'No links', $this->fill('populated', 3, ['link' => '']));
        }

        foreach ($this->options() as $path => $values) {
            $field = $this->fields[$path];
            foreach ($values as $value) {
                if ($this->isDefault($field, $value)) {
                    continue;
                }
                $attributes = $this->fill('populated', 3);
                $this->setWithConditions($attributes, $path, $value);
                $add('option-' . self::slug($path) . '-' . self::slug((string) $value), 'options', ($field['label'] ?? $path) . ": {$value}", $attributes);
            }
        }

        $layouts = array_filter($this->entry['layouts'], fn (array $values, string $path): bool => isset($this->fields[$path]) && !$this->isImported($path) && !str_contains($path, '[]') && \count($values) <= 10, ARRAY_FILTER_USE_BOTH);
        if (\count($layouts) >= 2) {
            foreach (self::pairwise($layouts) as $i => $combination) {
                $attributes = $this->fill('populated', 3);
                $labels = [];
                foreach ($combination as $path => $value) {
                    $this->setWithConditions($attributes, $path, $value);
                    $labels[] = "{$path}={$value}";
                }
                $add('layouts-' . ($i + 1), 'layouts', 'Layout combination: ' . implode(', ', $labels), $attributes);
            }
        }

        $numbers = array_filter($this->fieldsOfKind('number'), fn (array $f): bool => !$this->isImported($f['path']) && ($f['min'] !== null || $f['max'] !== null));
        if (array_filter($numbers, static fn (array $f): bool => $f['min'] !== null)) {
            $add('bounds-min', 'bounds', 'Number fields at their minimum', $this->fill('populated', 3, ['number' => 'min']));
        }
        if (array_filter($numbers, static fn (array $f): bool => $f['max'] !== null)) {
            $add('bounds-max', 'bounds', 'Number fields at their maximum', $this->fill('populated', 3, ['number' => 'max']));
        }
        // Style presets (docs/architecture/particle-design-system.md): every supported preset, the
        // first one shared by a second instance with its own value (an instance override), and the
        // preset with "Inherit from Particle Styles", which disables the particle's own values.
        $presets = $this->entry['stylePresets']['supported'] ?? [];
        foreach ($presets as $preset) {
            $add('preset-' . self::slug($preset), 'presets', "Style preset: {$preset}", ['stylepreset' => $preset] + $this->fill('populated', 3));
        }
        if ($presets) {
            $roles = $this->entry['stylePresets']['roles'] ?? [];
            $colors = array_keys(array_filter($roles, fn (string $role, string $field): bool => isset($this->fields[$field]) && $this->fields[$field]['type'] === 'input.colorpicker' && !\in_array($role, ['brand', 'other'], true), ARRAY_FILTER_USE_BOTH));
            if ($colors) {
                $override = ['stylepreset' => $presets[0], $colors[0] => '#7a1f5c'] + $this->fill('populated', 3);
                $add('preset-' . self::slug($presets[0]) . '-override', 'presets', "Style preset {$presets[0]} with an instance override ({$colors[0]})", $override);
                if (isset($this->fields['stylesource'])) {
                    $add('preset-' . self::slug($presets[0]) . '-inherit', 'presets', "Style preset {$presets[0]}, Inherit from Particle Styles (the override is disabled)", ['stylesource' => 'inherit'] + $override);
                }
            }
        }

        $add('invalid', 'invalid', 'Unknown option values and out-of-range numbers', $this->fill('populated', 3, ['enum' => 'showcase-invalid', 'number' => 'invalid']));
        $add('security-attributes', 'security', 'Text fields that try to break out of their HTML attribute', $this->fill('populated', 3, ['text' => 'attribute']));

        return $scenarios;
    }

    /**
     * Enumerated options the scenarios exercise: path => values (collection item options included).
     *
     * @return array<string, list<string>>
     */
    public function options(): array
    {
        $options = [];
        foreach ($this->entry['enums'] as $path => $values) {
            if (!isset($this->fields[$path]) || $this->isImported($path) || $path === 'stylesource' && empty($this->entry['particleStyles']['section'])) {
                continue;
            }
            $options[$path] = array_map('strval', $values);
        }

        return $options;
    }

    /**
     * What the scenarios leave out and why (catalogue report, docs/testing/PARTICLE_SHOWCASE.md).
     *
     * @return array<string, string> path => reason
     */
    public function exclusions(): array
    {
        $excluded = [];
        foreach ($this->entry['fields'] as $path => $field) {
            if ($this->isImported($path) && $path !== 'content.source') {
                $excluded[$path] = 'CMS content source field: tested on the CMS (tests/e2e), the showcase uses manual content';
            } elseif (\in_array(self::FIELD_TYPES[$field['type']] ?? '', ['default'], true) && !$this->isImported($path)) {
                $excluded[$path] = "{$field['type']}: needs the CMS or the menu; blueprint default";
            }
        }

        return $excluded;
    }

    /**
     * @param array<string, string> $overrides kind => value ("image", "link", "number" => min|max|invalid, "enum")
     * @return array<string, mixed>
     */
    private function fill(string $profile, int $items, array $overrides = []): array
    {
        $attributes = [];
        foreach ($this->fields as $path => $field) {
            if ($this->isImported($path) || $field['collection'] !== null) {
                continue;
            }
            $kind = self::kind($field);
            if ($kind === 'collection') {
                $list = [];
                for ($i = 0; $i < $items; $i++) {
                    $list[] = $this->item($path, $profile, $i, $overrides);
                }
                self::set($attributes, $path, $list);
                continue;
            }
            $value = $this->value($field, $profile, 0, $overrides);
            if ($value !== null) {
                self::set($attributes, $path, $value);
            }
        }
        if (isset($this->fields['content.source'])) {
            self::set($attributes, 'content.source', 'manual');
        }

        return $attributes;
    }

    /**
     * @param array<string, string> $overrides
     * @return array<string, mixed>
     */
    private function item(string $collection, string $profile, int $index, array $overrides): array
    {
        $item = [];
        foreach ($this->fields as $path => $field) {
            if ($field['collection'] !== $collection) {
                continue;
            }
            $key = substr($path, \strlen($collection) + 3);
            if (self::kind($field) === 'collection') {
                // A collection inside an item (e.g. cases[].items[]): two sub-items, or none for "empty".
                $list = [];
                for ($i = 0; $i < ($profile === 'empty' ? 0 : 2); $i++) {
                    $list[] = $this->item($path, $profile, $index * 2 + $i, $overrides);
                }
                self::set($item, $key, $list);
                continue;
            }
            $value = $this->value($field, $profile, $index, $overrides);
            if ($value !== null) {
                self::set($item, $key, $value);
            }
        }

        return $item;
    }

    /**
     * @return array<string, mixed>
     */
    private function minimal(): array
    {
        $attributes = [];
        foreach ($this->fields as $path => $field) {
            if ($field['required'] && $field['collection'] === null && !$this->isImported($path)) {
                self::set($attributes, $path, $this->value($field, 'short', 0, []));
            }
        }
        foreach ($this->entry['collections'] as $collection) {
            if ($this->isImported($collection) || str_contains($collection, '[]')) {
                continue;
            }
            $item = [];
            foreach ($this->fields as $path => $field) {
                if ($field['collection'] === $collection && ($field['required'] || (self::kind($field) === 'text' && !$item))) {
                    self::set($item, substr($path, \strlen($collection) + 3), $this->value($field, 'short', 0, []));
                }
            }
            self::set($attributes, $collection, [$item]);
        }
        if (isset($this->fields['content.source'])) {
            self::set($attributes, 'content.source', 'manual');
        }

        return $attributes;
    }

    /**
     * The value of a field for a profile ("empty" = no text), item $index, with overrides by kind.
     *
     * @param array<string, string> $overrides
     */
    private function value(array $field, string $profile, int $index, array $overrides): mixed
    {
        $kind = self::kind($field);
        $default = $field['default'];
        $name = strtolower($field['name']);

        switch ($kind) {
            case 'enum':
                if (isset($overrides['enum'])) {
                    return $overrides['enum'];
                }
                return $default ?? ($field['options'] ? (string) array_key_first($field['options']) : null);
            case 'multi':
                return $default ?? ($field['options'] ? [(string) array_key_first($field['options'])] : []);
            case 'bool':
                return $default === null ? null : ($default ? '1' : '0');
            case 'number':
                $mode = $overrides['number'] ?? null;
                if ($mode === 'min' && $field['min'] !== null) {
                    return $field['min'];
                }
                if ($mode === 'max' && $field['max'] !== null) {
                    return $field['max'];
                }
                if ($mode === 'invalid') {
                    return $field['max'] !== null ? $field['max'] * 10 + 1 : ($field['min'] !== null ? $field['min'] - 100 : -999);
                }
                return is_numeric($default) ? $default + 0 : self::typicalNumber($name, $field['min'], $field['max']);
            case 'image':
                if ($profile === 'empty') {
                    return '';
                }
                return $overrides['image'] ?? (str_contains($name, 'logo') ? Fixtures::IMAGES['logo'] : (preg_match('/avatar|photo|person|author|thumb/', $name) ? Fixtures::IMAGES['avatar'] : Fixtures::image($index)));
            case 'video':
                return $profile === 'empty' ? '' : Fixtures::VIDEO;
            case 'file':
                if ($profile === 'empty') {
                    return '';
                }
                // The picker's file filter says what the file is (e.g. "\.(css|less|scss|sass)$").
                $hint = strtolower($name . ' ' . ($field['filter'] ?? '') . ' ' . ($field['label'] ?? ''));
                return match (true) {
                    (bool) preg_match('/\bcss\b|scss|less/', $hint) => Fixtures::STYLESHEET,
                    (bool) preg_match('/\bjsx?\b|javascript|script|coffee/', $hint) => Fixtures::SCRIPT,
                    (bool) preg_match('/audio|mp3|ogg|sound|track/', $hint) => Fixtures::AUDIO,
                    (bool) preg_match('/video|mp4|webm/', $hint) => Fixtures::VIDEO,
                    (bool) preg_match('/image|jpe?g|png|svg|gif|webp/', $hint) => Fixtures::image($index),
                    default => Fixtures::DOCUMENT,
                };
            case 'icon':
                return $profile === 'empty' ? '' : (\is_string($default) && $default !== '' ? $default : ['fa fa-star', 'fa fa-heart', 'fa fa-bolt', 'fa fa-check'][$index % 4]);
            case 'color':
                return \is_string($default) && $default !== '' ? $default : self::typicalColor($name);
            case 'date':
                return '2026-01-01';
            case 'classes':
                return \is_string($default) ? $default : '';
            case 'keyvalue':
                return $profile === 'empty' ? [] : [['data-showcase' => 'attribute']];
            case 'manual':
                return 'manual';
            case 'default':
                return null;
            case 'html':
                if ($profile === 'empty') {
                    return '';
                }
                $hint = strtolower($name . ' ' . ($field['label'] ?? ''));
                if (preg_match('/\bcss\b|stylesheet/', $hint)) {
                    return Fixtures::INLINE_CSS;
                }
                if (preg_match('/javascript|\bjs\b|script/', $hint)) {
                    return Fixtures::INLINE_JS;
                }
                return preg_match('/(code|style|embed|svg|json|custom|map)$/', $name) ? null : Fixtures::text($profile, 'html', $index);
            case 'text':
                return $this->textValue($field, $profile, $index, $overrides);
        }

        return null;
    }

    /**
     * A number field without a default: a value a site would use (the minimum gave 1px fonts and 1% widths, which the
     * accessibility checks then reported as the particle's fault). Boundaries have their own scenarios.
     */
    private static function typicalNumber(string $name, int|float|null $min, int|float|null $max): int|float
    {
        $value = match (true) {
            (bool) preg_match('/font|text.*size|title.*size|size$/', $name) => 16,
            (bool) preg_match('/width$/', $name) && !preg_match('/border/', $name) => 100,
            (bool) preg_match('/padding|margin|gap|spacing/', $name) => 10,
            (bool) preg_match('/radius/', $name) => 4,
            (bool) preg_match('/border/', $name) => 1,
            $min !== null && $max !== null => ($min + $max) / 2,
            default => $min ?? 1,
        };
        $value = max($min ?? $value, min($max ?? $value, $value));

        return \is_float($value) && floor($value) == $value ? (int) $value : $value;
    }

    /**
     * A colour field without a default: dark text and icons on light backgrounds (one colour for everything put text
     * on a background of the same colour, which the contrast checks then reported).
     */
    private static function typicalColor(string $name): string
    {
        return match (true) {
            (bool) preg_match('/hover.*(background|bg)|(background|bg).*hover/', $name) => '#eef1f6',
            (bool) preg_match('/background|bg$|track|overlay/', $name) => '#ffffff',
            (bool) preg_match('/border|divider|line|separator/', $name) => '#c4c9d4',
            (bool) preg_match('/accent|active|primary|highlight/', $name) => '#1d4ed8',
            (bool) preg_match('/hover/', $name) => '#0b3d91',
            default => '#1f2933',
        };
    }

    /**
     * @param array<string, string> $overrides
     */
    private function textValue(array $field, string $profile, int $index, array $overrides): ?string
    {
        $name = strtolower($field['name']);
        $default = $field['default'];
        $label = strtolower((string) ($field['label'] ?? ''));
        $technical = \is_scalar($default) && $default !== '' && preg_match(self::TECHNICAL, trim((string) $default));

        // Attribute break-out: escaped, the value stays text; unescaped in an attribute, the element gets data-xss.
        // Links, classes, targets and ids included; numbers, coordinates and code fields keep their values.
        if (($overrides['text'] ?? null) === 'attribute'
            && !preg_match('/(count|number|value|percent|progress|speed|delay|duration|interval|height|width|size|padding|margin|radius|gap|offset|limit|opacity|columns|rate|step|stars|rating|amount|start|end|from|to|lat|lng|latitude|longitude|zoom|ratio|unit|format|easing|code|script|svg|css|json)$/', $name)
            && !preg_match('/aria/', $name)) {
            return preg_match(self::LINK, $name) ? '#showcase-xss" data-xss="1' : 'Showcase" data-xss="1';
        }
        // Embedded players (iframe src): an external embed URL, which the browser tests block and record.
        if (preg_match('/video|embed|iframe|youtube|vimeo/', $name . ' ' . $label) && !preg_match('/(title|text|label|caption|button)$/', $name)) {
            return $profile === 'empty' ? '' : 'https://www.youtube-nocookie.com/embed/showcase' . ($index + 1);
        }
        if (preg_match(self::LINK, $name) || preg_match('/\burl\b|\blink\b|\bhref\b/', $label)) {
            if (isset($overrides['link'])) {
                return $overrides['link'];
            }
            return $profile === 'empty' ? '' : '#showcase-anchor-' . ($index + 1);
        }
        if ($technical || preg_match('/(^|_)(target|class|classes|css|id|anchor|key|attr|attributes|rel|format|ratio|easing|selector|token|api|lat|lng|latitude|longitude|zoom|embed|code|script|svg|hash|unit)$/', $name)) {
            return \is_scalar($default) ? (string) $default : null;
        }
        // ARIA label overrides stay at their default: filled with other text than the visible text they would hide it
        // (WCAG 2.5.3), a configuration error the accessibility checks would report on every content scenario.
        if (preg_match('/aria/', $name)) {
            return \is_scalar($default) ? (string) $default : null;
        }
        // CSS values: a realistic one, not prose (a shadow of "A deterministic description…").
        if (preg_match('/shadow$/', $name)) {
            return \is_scalar($default) && $default !== '' ? (string) $default : '0 2px 8px rgba(0, 0, 0, 0.15)';
        }
        if (preg_match('/(count|number|value|percent|progress|speed|delay|duration|interval|height|width|size|padding|margin|radius|gap|offset|limit|opacity|columns|rate|step|stars|rating|amount|start|end|from|to)$/', $name)) {
            return \is_scalar($default) && $default !== '' ? (string) $default : '10';
        }
        if ($profile === 'empty') {
            return '';
        }
        if (str_contains($name, 'icon')) {
            return 'fa fa-star';
        }
        if (str_contains($name, 'email') || str_contains($name, 'mail')) {
            return 'showcase@example.test';
        }
        if (str_contains($name, 'phone') || str_contains($name, 'tel')) {
            return '+1 555 0100';
        }
        if (preg_match('/date|time|year/', $name)) {
            return '2026-01-01';
        }
        if (preg_match('/price|cost/', $name)) {
            return '$' . (19 + $index * 10);
        }
        if (preg_match('/alt$|imagealt|alttext/', $name)) {
            return 'Showcase image ' . ($index + 1);
        }
        if (preg_match('/button|btn|linktext|readmore|cta|more$/', $name)) {
            return Fixtures::text($profile, 'button', $index);
        }
        if (preg_match('/(^|_)(name|author|person|client|member|by)$/', $name)) {
            return Fixtures::text($profile, 'name', $index);
        }
        if (preg_match('/label|tag|badge|role|job|position|subtitle|meta|caption|prefix|suffix/', $name)) {
            return Fixtures::text($profile, 'short', $index);
        }
        if (preg_match('/title|heading|headline|header|name/', $name)) {
            return Fixtures::text($profile, 'title', $index);
        }

        return Fixtures::text($profile, 'text', $index);
    }

    /**
     * Sets a value and the values its show_when needs (one level), so the option is shown by the template.
     *
     * @param array<string, mixed> $attributes
     */
    private function setWithConditions(array &$attributes, string $path, string $value): void
    {
        $field = $this->fields[$path];
        $when = $field['showWhen'];
        if (\is_array($when) && isset($when['field']) && \is_string($when['field']) && isset($this->fields[$when['field']])) {
            $need = $when['value'] ?? null;
            if (\is_array($need)) {
                $need = reset($need);
            }
            if (\is_scalar($need)) {
                $this->setPath($attributes, $when['field'], (string) $need);
            }
        }
        $this->setPath($attributes, $path, $value);
    }

    /**
     * Sets a top-level path, or the field of every item of a collection ("items[].visual").
     *
     * @param array<string, mixed> $attributes
     */
    private function setPath(array &$attributes, string $path, mixed $value): void
    {
        if (preg_match('/^(.+?)\[\]\.(.+)$/', $path, $m)) {
            $items = self::get($attributes, $m[1]);
            if (!\is_array($items)) {
                return;
            }
            foreach ($items as $i => $item) {
                if (\is_array($item)) {
                    // The rest may hold another collection level ("items[].layout").
                    $this->setPath($items[$i], $m[2], $value);
                }
            }
            self::set($attributes, $m[1], $items);

            return;
        }
        self::set($attributes, $path, $value);
    }

    private function isDefault(array $field, string $value): bool
    {
        $default = $field['default'];
        if (\is_bool($default)) {
            $default = $default ? '1' : '0';
        }
        if ($default === null && $field['options']) {
            // An unchecked checkbox without a default is off; a select without one shows its first option.
            $default = self::kind($field) === 'bool' ? '0' : (string) array_key_first($field['options']);
        }

        return \is_scalar($default) && (string) $default === $value;
    }

    private function isImported(string $path): bool
    {
        $base = preg_replace('/\[\].*$/', '', $path);

        return ($this->entry['fields'][$path]['import'] ?? null) !== null || ($this->entry['fields'][$base]['import'] ?? null) !== null;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function fieldsOfKind(string $kind): array
    {
        return array_filter($this->fields, static fn (array $f): bool => self::kind($f) === $kind);
    }

    /**
     * A greedy pairwise covering array: every pair of values of every two fields appears in at least one combination.
     *
     * @param array<string, list<string>> $factors
     * @return list<array<string, string>>
     */
    public static function pairwise(array $factors): array
    {
        $names = array_keys($factors);
        $uncovered = [];
        foreach ($names as $a => $first) {
            foreach (\array_slice($names, $a + 1) as $second) {
                foreach ($factors[$first] as $x) {
                    foreach ($factors[$second] as $y) {
                        $uncovered["{$first}\0{$x}\0{$second}\0{$y}"] = true;
                    }
                }
            }
        }

        $rows = [];
        while ($uncovered) {
            // Start from the first uncovered pair, then pick for every other field the value covering the most pairs.
            [$f1, $v1, $f2, $v2] = explode("\0", (string) array_key_first($uncovered));
            $row = [$f1 => $v1, $f2 => $v2];
            foreach ($names as $name) {
                if (isset($row[$name])) {
                    continue;
                }
                $best = $factors[$name][0];
                $bestScore = -1;
                foreach ($factors[$name] as $value) {
                    $score = 0;
                    foreach ($row as $other => $chosen) {
                        $key = array_search($other, $names, true) < array_search($name, $names, true) ? "{$other}\0{$chosen}\0{$name}\0{$value}" : "{$name}\0{$value}\0{$other}\0{$chosen}";
                        $score += isset($uncovered[$key]) ? 1 : 0;
                    }
                    if ($score > $bestScore) {
                        [$best, $bestScore] = [$value, $score];
                    }
                }
                $row[$name] = $best;
            }
            foreach ($names as $a => $first) {
                foreach (\array_slice($names, $a + 1) as $second) {
                    unset($uncovered["{$first}\0{$row[$first]}\0{$second}\0{$row[$second]}"]);
                }
            }
            $ordered = [];
            foreach ($names as $name) {
                $ordered[$name] = $row[$name];
            }
            $rows[] = $ordered;
        }

        return $rows;
    }

    public static function slug(string $value): string
    {
        $slug = strtolower(trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', $value), '-'));

        return $slug !== '' ? $slug : 'x' . substr(md5($value), 0, 6);
    }

    /**
     * @param array<string, mixed> $array
     */
    private static function set(array &$array, string $path, mixed $value): void
    {
        $node = &$array;
        foreach (explode('.', $path) as $key) {
            if (!isset($node[$key]) || !\is_array($node[$key])) {
                $node[$key] = [];
            }
            $node = &$node[$key];
        }
        $node = $value;
    }

    /**
     * @param array<string, mixed> $array
     */
    private static function get(array $array, string $path): mixed
    {
        foreach (explode('.', $path) as $key) {
            if (!\is_array($array) || !\array_key_exists($key, $array)) {
                return null;
            }
            $array = $array[$key];
        }

        return $array;
    }
}
