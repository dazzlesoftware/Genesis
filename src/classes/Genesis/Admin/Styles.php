<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Admin;

use Genesis\Component\Config\BlueprintForm;
use Genesis\Component\Config\ConfigFileFinder;
use Genesis\Component\File\CompiledYamlFile;
use Genesis\Framework\Genesis;
use Genesis\Framework\ParticleStyle\FieldClassifier;
use Genesis\Framework\ParticleStyle\PresetRepository;
use Genesis\Framework\ParticleStyle\PresetResolver;
use Genesis\Framework\ParticleStyles;
use Genesis\Framework\Theme as SiteTheme;
use DazzleSoftware\Toolbox\ResourceLocator\UniformResourceLocator;

/**
 * Class Styles
 * @package Genesis\Admin
 */
class Styles
{
    /** @var Genesis */
    protected Genesis $container;
    protected ?array $files = null;
    protected ?array $blocks = null;

    /**
     * Styles constructor.
     * @param Genesis $container
     */
    public function __construct(Genesis $container)
    {
        $this->container = $container;
    }

    /**
     * @return array
     */
    public function all(): array
    {
        if (!$this->blocks)
        {
            $files = $this->locateBlocks();

            $this->blocks = [];
            foreach ($files as $key => $fileArray) {
                $block = $this->load((string) $key, (string) key($fileArray));
                // Particle Styles of a particle the theme does not have, or replaced by its own
                // particle without a Style Source field, would change nothing: not a block.
                if (($block['type'] ?? null) === 'particle' && !$this->isParticleStyleActive((string) $key)) {
                    continue;
                }
                $this->blocks[$key] = $block;
            }
        }

        return $this->blocks;
    }

    /**
     * @return array
     */
    public function group(): array
    {
        $blocks = $this->all();

        $list = [];
        foreach ($blocks as $name => $style) {
            $type = isset($style['type']) ? $style['type'] : 'block';
            $list[$type][$name] = $style;
        }

        return $this->sort($list);
    }

    /**
     * @param string $id
     * @return array
     */
    public function get(string $id): array
    {
        if (isset($this->blocks[$id])) {
            return $this->blocks[$id];
        }

        $files = $this->locateBlocks();

        if (empty($files[$id])) {
            throw new \RuntimeException('Settings not found.', 404);
        }

        $block = $this->load($id, (string) key($files[$id]));
        if (($block['type'] ?? null) === 'particle' && !$this->isParticleStyleActive($id)) {
            throw new \RuntimeException('Settings not found.', 404);
        }

        return $block;
    }

    /**
     * A style block as its file defines it. A theme file extending the block of the engine
     * (`extends@`, e.g. Particle Styles with the theme's default values) is read with it.
     *
     * @param string $id
     * @param string $filename the file of the theme (the first one found)
     * @return array
     */
    protected function load(string $id, string $filename): array
    {
        $file = CompiledYamlFile::instance(GENESIS_ROOT . '/' . $filename);
        $block = (array) $file->content();
        $file->free();

        if (isset($block['extends@']) || isset($block['@extends']) || isset($block['@extends@'])) {
            $block = $this->getBlueprintForm($id)->toArray();
        }

        return $block;
    }

    /**
     * True when a Particle Styles block (particle-<name>) applies to a particle of the theme:
     * the particle exists and has a Style Source field (Genesis\Framework\ParticleStyles).
     *
     * @param string $id
     * @return bool
     */
    protected function isParticleStyleActive(string $id): bool
    {
        if (!\str_starts_with($id, 'particle-')) {
            return true;
        }

        return ParticleStyles::fieldsOf($this->container['blueprints'], \substr($id, \strlen('particle-'))) !== [];
    }

    /**
     * @param string $id
     * @return BlueprintForm
     */
    public function getBlueprintForm(string $id): BlueprintForm
    {
        $blueprint = BlueprintForm::instance($id, 'genesis-blueprints://styles');

        // Particle Styles: the Style Preset of the particle type (styles.particle-<name>.stylepreset),
        // which the particles inheriting the Particle Styles get (docs/architecture/particle-design-system.md).
        if (\str_starts_with($id, 'particle-') && $blueprint->get('form/fields/' . ParticleStyles::PRESET_FIELD, null, '/') === null) {
            // The admin theme registers 'particles'; outside it (e.g. a front-end container) build one.
            $particles = isset($this->container['particles']) ? $this->container['particles'] : new Particles($this->container);
            $presets = $particles->supportedPresets(\substr($id, \strlen('particle-')));
            if ($presets) {
                $field = Particles::presetField($presets, 'Default', 'The look of every particle of this type that inherits the Particle Styles. Changed values below still win.');
                $field['section'] = 'appearance';
                $field['presets'] = ['' => ['description' => 'The Particle Styles below, without a preset.']];
                foreach ($presets as $presetId => $preset) {
                    $field['presets'][$presetId] = ['description' => $preset->description()];
                }
                $fields = (array) $blueprint->get('form/fields', [], '/');
                $blueprint->set('form/fields', [ParticleStyles::PRESET_FIELD => $field] + $fields, '/');
            }
        }

        return $blueprint;
    }

    /**
     * The few settings a Particle Styles panel shows above its Advanced section (Styles page):
     * its accent colour (a fill, accent text or icon colour), its surface colour, its corner
     * radius, its icon or text size and its padding, as far as the particle has them (by role,
     * ParticleStyle\FieldClassifier), at most four. Colours get the palette swatches, numbers a
     * slider (`kind`: color or range, with `min`, `max` and `step`).
     *
     * @return array<string, array{kind: string, min?: int, max?: int, step?: int}>
     */
    public function keyFields(string $id): array
    {
        $particle = self::particleOf($id);
        if ($particle === null) {
            return [];
        }
        $fields = array_filter(
            (array) $this->getBlueprintForm($id)->get('form/fields', [], '/'),
            static fn ($field, $name): bool => \is_array($field) && isset($field['type']) && $name !== ParticleStyles::PRESET_FIELD && !\str_starts_with((string) $field['type'], 'separator') && !\str_starts_with((string) $field['type'], 'container'),
            ARRAY_FILTER_USE_BOTH
        );
        $resolver = new PresetResolver(new FieldClassifier(PresetRepository::loadSchema($this->container['locator'])));
        $classes = $resolver->classify($particle, $fields);

        $pick = static function (callable $test) use ($fields, $classes): ?string {
            foreach ($fields as $name => $field) {
                if ($test((string) $name, $field, $classes[$name]['role'] ?? null)) {
                    return (string) $name;
                }
            }

            return null;
        };
        $isColor = static fn (array $field): bool => \in_array($field['type'], ['input.colorpicker', 'input.color'], true);
        $isNumber = static fn (array $field): bool => \in_array($field['type'], ['input.number', 'input.text', 'input.range'], true);

        $keys = [];
        $accent = $pick(static fn ($name, $field, $role): bool => $isColor($field) && \in_array($role, ['fill', 'accent-text', 'icon'], true));
        $surface = $pick(static fn ($name, $field, $role): bool => $isColor($field) && $role === 'surface');
        $radius = $pick(static fn ($name, $field, $role): bool => $isNumber($field) && $role === 'radius');
        $size = $pick(static fn ($name, $field, $role): bool => $isNumber($field) && (bool) \preg_match('/^(icon|title|number|price)?(size|fontsize)$/', $name));
        $padding = $pick(static fn ($name, $field, $role): bool => $isNumber($field) && $role === 'padding');
        $candidates = [
            [$accent, ['kind' => 'color']],
            [$surface, ['kind' => 'color']],
            [$radius, ['kind' => 'range', 'min' => 0, 'max' => 48, 'step' => 1]],
            [$size, ['kind' => 'range', 'min' => 8, 'max' => 120, 'step' => 1]],
            [$padding, ['kind' => 'range', 'min' => 0, 'max' => 96, 'step' => 1]],
        ];
        foreach ($candidates as [$name, $control]) {
            if ($name === null || isset($keys[$name]) || \count($keys) >= 4) {
                continue;
            }
            $field = $fields[$name];
            if ($control['kind'] === 'range') {
                $control['min'] = isset($field['min']) && \is_numeric($field['min']) ? (int) $field['min'] : $control['min'];
                $control['max'] = isset($field['max']) && \is_numeric($field['max']) ? (int) $field['max'] : $control['max'];
            }
            $keys[$name] = $control;
        }

        return $keys;
    }

    /**
     * The colours of the outline's global styles (accent and base colours), for the swatches of
     * the Particle Styles panels: at most eight, in the order of the Styles page.
     *
     * @return string[]
     */
    public function palette(): array
    {
        try {
            $styles = (array) $this->container['config']->get('styles');
        } catch (\Throwable) {
            return [];
        }
        $colors = [];
        foreach (['accent', 'base'] as $block) {
            foreach ((array) ($styles[$block] ?? []) as $value) {
                if (\is_string($value) && \preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $value)) {
                    $colors[\strtolower($value)] = \strtolower($value);
                }
            }
        }

        return \array_slice(array_values($colors), 0, 8);
    }

    /**
     * The particle type of a Particle Styles block (particle-<name>), or null.
     */
    public static function particleOf(string $id): ?string
    {
        return \str_starts_with($id, 'particle-') ? \substr($id, \strlen('particle-')) : null;
    }

    /**
     * @param array $blocks
     * @return array
     */
    protected function sort(array $blocks): array
    {
        $list = [];

        /** @var SiteTheme $theme */
        $theme = $this->container['theme'];
        $ordering = (array) $theme->details()['admin.styles'];

        ksort($blocks);

        foreach ($ordering as $name => $order) {
            if (isset($blocks[$name])) {
                $list[$name] = $this->sortItems($blocks[$name], (array) $order);
            }
        }
        $list += $blocks;

        return $list;
    }

    /**
     * @param array $items
     * @param array $ordering
     * @return array
     */
    protected function sortItems(array $items, array $ordering): array
    {
        $list = [];

        ksort($items);

        foreach ($ordering as $name) {
            if (isset($items[$name])) {
                $list[$name] = $items[$name];
            }
        }
        $list += $items;

        return $list;
    }

    /**
     * @return array
     */
    protected function locateBlocks(): array
    {
        if (!$this->files) {
            /** @var UniformResourceLocator $locator */
            $locator = $this->container['locator'];
            $paths = $locator->findResources('genesis-blueprints://styles');

            $this->files = (new ConfigFileFinder)->listFiles($paths);
        }

        return $this->files;
    }
}
