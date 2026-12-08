<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Framework;

use Genesis\Component\Config\BlueprintSchema;
use Genesis\Component\Config\Config;
use Genesis\Framework\ParticleStyle\FieldClassifier;
use Genesis\Framework\ParticleStyle\Preset;
use Genesis\Framework\ParticleStyle\PresetRepository;
use Genesis\Framework\ParticleStyle\PresetResolver;

/**
 * Particle Styles: the outline-wide visual defaults of a particle (Styles page, "Particle Styles",
 * blueprint styles/particle-<name>.yaml, values in styles.particle-<name>).
 *
 * A particle has Particle Styles when its blueprint has a Style Source field (stylesource, or the
 * older colorsource) and the active theme has a styles/particle-<name> section sharing at least
 * one field with it. The shared section definitions are in the engine
 * (genesis-engine://blueprints/styles); a theme only overrides their default values
 * (`extends@: parent@`). See docs/architecture/particle-styles.md.
 *
 * Precedence of a style value (apply()):
 *   - Style Source "Override in This Particle" (on the particle or in the Particle Defaults):
 *     the Particle Styles are not used.
 *   - Style Source "Inherit from Particle Styles" chosen on the particle itself: the Particle
 *     Styles win over the values of the particle.
 *   - Otherwise (Style Source not set on the particle, e.g. particles saved before the field
 *     existed): a value set on the particle, or changed from the blueprint default in the
 *     Particle Defaults, is kept; the Particle Styles replace only the defaults.
 *
 * Style presets (docs/architecture/particle-design-system.md): a particle (or the Particle
 * Defaults of its type) that chooses a preset in its Style Preset field (`stylepreset`) gets the
 * preset's values over the Particle Styles; values stored on the particle itself still win
 * (unless it chose "Inherit from Particle Styles", which disables them). The complete order,
 * lowest first: particle and theme defaults, Particle Styles of the outline (Styles page),
 * changed Particle Defaults, the preset, the particle's own values. Presets work for every
 * particle, also those without Particle Styles: the fields are matched by role
 * (ParticleStyle\FieldClassifier).
 */
class ParticleStyles
{
    /** Fields of a particle blueprint that choose between the Particle Styles and its own values. */
    public const SOURCE_FIELDS = ['stylesource', 'colorsource'];

    public const INHERIT = 'inherit';
    public const OVERRIDE = 'override';

    /** The field of a particle that chooses a style preset. */
    public const PRESET_FIELD = 'stylepreset';

    /** Set by resolve(): the appearance of the preset in use (light, dark or accent), if any. */
    public const APPEARANCE_FIELD = 'styleappearance';

    /** @var array<string, string[]> */
    protected array $fields = [];

    /** @var array<string, array<string, mixed>> particle => field definitions */
    protected array $definitions = [];

    protected ?PresetRepository $presets = null;

    protected ?PresetResolver $resolver = null;

    /** @var \WeakMap<Config, self>|null */
    private static ?\WeakMap $instances = null;

    public function __construct(protected Config $config)
    {
    }

    /**
     * The Particle Styles of a configuration (one instance per configuration object, so the
     * style fields of a particle are looked up once per outline).
     */
    public static function forConfig(Config $config): self
    {
        self::$instances ??= new \WeakMap();

        return self::$instances[$config] ??= new self($config);
    }

    /**
     * The style fields of a particle: the fields of the Particle Styles section that the particle
     * has too. Empty when the particle has no Particle Styles in the active theme.
     *
     * @return string[]
     */
    public function fields(string $particle): array
    {
        if (!isset($this->fields[$particle])) {
            $schema = $this->config->blueprint();
            $this->fields[$particle] = $schema instanceof BlueprintSchema ? self::fieldsOf($schema, $particle) : [];
        }

        return $this->fields[$particle];
    }

    /**
     * The style fields of a particle in the compiled blueprints of the theme ($genesis['blueprints'],
     * the same for every outline: the administration uses it without loading an outline).
     *
     * @return string[]
     */
    public static function fieldsOf(BlueprintSchema $schema, string $particle): array
    {
        if ($particle === '') {
            return [];
        }

        $particleFields = $schema->getFieldNames("particles.{$particle}");
        if (!array_intersect(self::SOURCE_FIELDS, $particleFields)) {
            return [];
        }
        $styleFields = $schema->getFieldNames("styles.particle-{$particle}");

        return array_values(array_diff(array_intersect($styleFields, $particleFields), self::SOURCE_FIELDS));
    }

    /**
     * True when the particle has Particle Styles in the active theme (its Style Source field has
     * something to inherit).
     */
    public function has(string $particle): bool
    {
        return $this->fields($particle) !== [];
    }

    /**
     * The Style Source chosen on the particle itself (null: not set there).
     *
     * @param array<string, mixed> $attributes
     */
    public static function explicitSource(array $attributes): ?string
    {
        foreach (self::SOURCE_FIELDS as $field) {
            if (isset($attributes[$field]) && is_scalar($attributes[$field]) && (string) $attributes[$field] !== '') {
                return (string) $attributes[$field];
            }
        }

        return null;
    }

    /**
     * The settings of a particle with its Particle Styles and its style preset.
     *
     * @param string $particle the particle type (subtype)
     * @param array<string, mixed>|object $values the settings of the particle: blueprint defaults,
     *        Particle Defaults and the attributes of this particle
     * @param array<string, mixed>|object|null $attributes the attributes stored on this particle
     * @return array<string, mixed>
     */
    public function apply(string $particle, array|object $values, array|object|null $attributes = []): array
    {
        return $this->resolve($particle, $values, $attributes)['values'];
    }

    /**
     * apply() with the origin of every value it changed or kept on purpose:
     * "particle-styles", "preset:<id>", "instance" (stored on the particle, wins over the
     * preset), "instance-disabled" (stored on the particle, ignored: Inherit from Particle
     * Styles), "particle-defaults" (changed in the outline's Particle Defaults, wins over the
     * Particle Styles). Fields not listed have their default value.
     *
     * @param array<string, mixed>|object $values
     * @param array<string, mixed>|object|null $attributes
     * @return array{values: array<string, mixed>, sources: array<string, string>, preset: string|null}
     */
    public function resolve(string $particle, array|object $values, array|object|null $attributes = []): array
    {
        $values = self::toArray($values);
        $attributes = self::toArray($attributes ?? []);
        $sources = [];

        $fields = $this->fields($particle);
        $presetId = isset($values[self::PRESET_FIELD]) && is_string($values[self::PRESET_FIELD]) ? \trim($values[self::PRESET_FIELD]) : '';
        if (!$fields && $presetId === '') {
            return ['values' => $values, 'sources' => [], 'preset' => null];
        }

        $explicit = self::explicitSource($attributes);
        $source = $explicit ?? self::explicitSource($values) ?? self::INHERIT;

        // Particle Styles of the outline.
        $styles = $source !== self::OVERRIDE ? $this->config->get("styles.particle-{$particle}") : null;
        if ($fields && is_array($styles)) {
            foreach ($fields as $field) {
                if (!array_key_exists($field, $styles) || $styles[$field] === null) {
                    continue;
                }
                if ($explicit !== self::INHERIT && array_key_exists($field, $attributes)) {
                    $sources[$field] = 'instance';
                    continue;
                }
                if ($explicit !== self::INHERIT && $this->customized($particle, $field)) {
                    $sources[$field] = 'particle-defaults';
                    continue;
                }

                $values[$field] = $styles[$field];
                $sources[$field] = array_key_exists($field, $attributes) ? 'instance-disabled' : 'particle-styles';
            }
        }

        // The style preset (an unknown or removed preset changes nothing): the particle's own
        // (or its Particle Defaults'), else the one the Styles page chose for the particle type
        // (styles.particle-<name>.stylepreset), which the particles inheriting the Particle
        // Styles get.
        $typePreset = false;
        if ($presetId === '' && $source !== self::OVERRIDE && is_array($styles)
            && isset($styles[self::PRESET_FIELD]) && is_string($styles[self::PRESET_FIELD])) {
            $presetId = \trim($styles[self::PRESET_FIELD]);
            $typePreset = $presetId !== '';
        }
        $preset = $presetId !== '' ? $this->presets()->get($presetId) : null;
        if ($preset) {
            foreach ($this->resolver()->values($preset, $particle, $this->definitions($particle)) as $field => $value) {
                if ($explicit !== self::INHERIT && array_key_exists($field, $attributes)) {
                    $sources[$field] = 'instance';
                    continue;
                }
                // The Styles page tunes its preset: a Particle Style changed from the theme's
                // default, or a Particle Default changed for the type, wins over it.
                if ($typePreset && (($sources[$field] ?? null) === 'particle-defaults' || $this->styleCustomized($particle, $field, $styles))) {
                    continue;
                }
                $values[$field] = $value;
                $sources[$field] = array_key_exists($field, $attributes) ? 'instance-disabled' : 'preset:' . $preset->id;
            }
        }
        // Templates and the particle wrapper see the preset that is actually used.
        $values[self::PRESET_FIELD] = $preset ? $preset->id : '';
        // ...and the surface it draws (the wrapper's colour mode, so links and buttons in the
        // particle's content stay readable on it).
        unset($values[self::APPEARANCE_FIELD]);
        if ($preset && $preset->appearance() !== 'any') {
            $values[self::APPEARANCE_FIELD] = $preset->appearance();
        }

        return ['values' => $values, 'sources' => $sources, 'preset' => $preset?->id];
    }

    /**
     * The presets of the outline (framework, theme, then the outline's own presets).
     */
    public function presets(): PresetRepository
    {
        return $this->presets ??= PresetRepository::load(Genesis::instance()['locator'], $this->config);
    }

    public function resolver(): PresetResolver
    {
        return $this->resolver ??= new PresetResolver(new FieldClassifier(PresetRepository::loadSchema(Genesis::instance()['locator'])));
    }

    /**
     * Replaces the presets and the resolver (tests, previews of unsaved presets).
     */
    public function setPresets(PresetRepository $presets, ?PresetResolver $resolver = null): static
    {
        $this->presets = $presets;
        if ($resolver) {
            $this->resolver = $resolver;
        }

        return $this;
    }

    /**
     * The presets a particle supports, in order.
     *
     * @return array<string, Preset>
     */
    public function presetsFor(string $particle): array
    {
        return self::supportedPresets($this->presets(), $this->resolver(), $particle, $this->definitions($particle));
    }

    /**
     * @param array<string, mixed> $definitions the field definitions of the particle
     * @return array<string, Preset>
     */
    public static function supportedPresets(PresetRepository $presets, PresetResolver $resolver, string $particle, array $definitions): array
    {
        $supported = [];
        foreach ($presets->all() as $id => $preset) {
            if ($resolver->supports($preset, $particle, $definitions)) {
                $supported[$id] = $preset;
            }
        }

        return $supported;
    }

    /**
     * The top-level field definitions of a particle in the compiled blueprints.
     *
     * @return array<string, mixed>
     */
    public function definitions(string $particle): array
    {
        if (!isset($this->definitions[$particle])) {
            $schema = $this->config->blueprint();
            $this->definitions[$particle] = $schema instanceof BlueprintSchema ? self::definitionsOf($schema, $particle) : [];
        }

        return $this->definitions[$particle];
    }

    /**
     * @return array<string, mixed>
     */
    public static function definitionsOf(BlueprintSchema $schema, string $particle): array
    {
        $definitions = [];
        foreach ($schema->getFieldNames("particles.{$particle}") as $field) {
            $definition = $schema->get("particles.{$particle}.{$field}");
            if (is_array($definition) && isset($definition['type'])) {
                $definitions[$field] = $definition;
            }
        }

        return $definitions;
    }

    /**
     * True when the Particle Defaults of the outline change the blueprint default of a field.
     */
    /**
     * True when the Styles page changed a Particle Style from the theme's default (the
     * blueprint styles/particle-<name>.yaml).
     *
     * @param array<string, mixed> $styles
     */
    protected function styleCustomized(string $particle, string $field, array $styles): bool
    {
        if (!array_key_exists($field, $styles) || !\in_array($field, $this->fields($particle), true)) {
            return false;
        }
        $definition = $this->config->blueprint()->get("styles.particle-{$particle}.{$field}");
        $default = is_array($definition) ? ($definition['default'] ?? null) : null;

        return !self::same($styles[$field], $default);
    }

    protected function customized(string $particle, string $field): bool
    {
        $schema = $this->config->blueprint();
        $definition = $schema->get("particles.{$particle}.{$field}");
        $default = is_array($definition) ? ($definition['default'] ?? null) : null;

        return !self::same($this->config->get("particles.{$particle}.{$field}"), $default);
    }

    /**
     * Compares stored values the way they are entered: YAML and posted forms store numbers as
     * numbers or strings ('400' and 400 are the same weight), an empty value is no value.
     */
    protected static function same(mixed $a, mixed $b): bool
    {
        if ($a === '' || $a === []) {
            $a = null;
        }
        if ($b === '' || $b === []) {
            $b = null;
        }
        if ($a === null || $b === null) {
            return $a === $b;
        }
        if (is_scalar($a) && is_scalar($b)) {
            return (string) $a === (string) $b;
        }

        return $a == $b;
    }

    /**
     * @param array<string, mixed>|object $value
     * @return array<string, mixed>
     */
    protected static function toArray(array|object $value): array
    {
        if (is_object($value)) {
            $value = method_exists($value, 'toArray') ? $value->toArray() : get_object_vars($value);
        }

        return (array) $value;
    }
}
