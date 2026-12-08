<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Framework\ParticleStyle;

use Genesis\Component\Config\Config;
use Genesis\Component\File\CompiledYamlFile;
use DazzleSoftware\Toolbox\ResourceLocator\UniformResourceLocator;

/**
 * The particle style presets of an outline, from three layers (lowest first):
 *
 *   framework  genesis-engine://particle-styles/presets/<id>.yaml   (engines/common/genesis-core)
 *   theme      genesis-theme://particle-styles/presets/<id>.yaml    (themes/<theme>/common)
 *   user       the outline configuration `particle-presets` (config/<outline>/particle-presets.yaml,
 *              merged over config/default/particle-presets.yaml like every outline setting)
 *
 * A layer that defines an id the layer below has changes it (the definitions are merged, so a
 * user preset "card" with only `roles: {radius: 4}` keeps everything else of the framework Card).
 * `deleted: true` hides a preset in that outline (and the outlines inheriting it). The particle
 * styles schema (FieldClassifier) is loaded the same way from particle-styles/schema.yaml.
 */
final class PresetRepository
{
    public const CONFIG_KEY = 'particle-presets';

    /** @var array<string, Preset> */
    private array $presets = [];

    /**
     * @param array<string, array<string, mixed>> $framework
     * @param array<string, array<string, mixed>> $theme
     * @param array<string, array<string, mixed>> $user
     */
    public function __construct(array $framework = [], array $theme = [], array $user = [])
    {
        $definitions = [];
        $sources = [];
        foreach ([Preset::SOURCE_FRAMEWORK => $framework, Preset::SOURCE_THEME => $theme, Preset::SOURCE_USER => $user] as $source => $layer) {
            foreach ($layer as $id => $definition) {
                $id = self::normalizeId((string) $id);
                if ($id === '' || !\is_array($definition)) {
                    continue;
                }
                if (!empty($definition['deleted'])) {
                    unset($definitions[$id]);
                    $sources[$id] = [];
                    continue;
                }
                unset($definition['deleted']);
                $definitions[$id] = isset($definitions[$id]) ? self::merge($definitions[$id], $definition) : $definition;
                $sources[$id][] = $source;
            }
        }

        foreach ($definitions as $id => $definition) {
            $this->presets[$id] = new Preset($id, $definition, $sources[$id][0], $sources[$id]);
        }
        uasort($this->presets, static fn (Preset $a, Preset $b): int => [$a->order(), $a->title()] <=> [$b->order(), $b->title()]);
    }

    /**
     * The presets of the active theme and the given outline configuration.
     */
    public static function load(UniformResourceLocator $locator, ?Config $config = null): self
    {
        $user = $config ? (array) $config->get(self::CONFIG_KEY, []) : [];

        return new self(
            self::readDirectories($locator->findResources('genesis-engine://particle-styles/presets')),
            self::readDirectories($locator->findResources('genesis-theme://particle-styles/presets')),
            array_filter($user, 'is_array')
        );
    }

    /**
     * The particle styles schema of the active theme: the engine's, with the theme's merged over it.
     *
     * @return array<string, mixed>
     */
    public static function loadSchema(UniformResourceLocator $locator): array
    {
        $schema = [];
        // Lowest priority last in the stream: read in reverse.
        $files = array_merge(
            array_reverse((array) $locator->findResources('genesis-engine://particle-styles/schema.yaml')),
            array_reverse((array) $locator->findResources('genesis-theme://particle-styles/schema.yaml'))
        );
        foreach ($files as $file) {
            if (\is_string($file) && is_file($file)) {
                $schema = array_replace_recursive($schema, self::read($file));
            }
        }

        return $schema;
    }

    /**
     * @return array<string, Preset>
     */
    public function all(): array
    {
        return $this->presets;
    }

    public function get(string $id): ?Preset
    {
        return $this->presets[self::normalizeId($id)] ?? null;
    }

    public function has(string $id): bool
    {
        return $this->get($id) !== null;
    }

    /**
     * A preset id: lower case letters, digits, "-" and "_".
     */
    public static function normalizeId(string $id): string
    {
        $id = \strtolower(\trim($id));
        $id = (string) \preg_replace('/[^a-z0-9_-]+/', '-', $id);

        return \trim($id, '-');
    }

    /**
     * Problems of a preset definition (empty when it is valid). Values of roles are checked for
     * CSS safety here; whether they fit a particular field is decided when they are applied.
     *
     * @param array<string, mixed> $definition
     * @return string[]
     */
    public static function validate(array $definition): array
    {
        $errors = [];
        $allowed = ['title', 'description', 'order', 'appearance', 'requires', 'roles', 'particles', 'deleted'];
        foreach (array_keys($definition) as $key) {
            if (!\in_array($key, $allowed, true)) {
                $errors[] = "Unknown key \"{$key}\".";
            }
        }
        foreach (['title', 'description'] as $key) {
            if (isset($definition[$key]) && (!\is_string($definition[$key]) || $definition[$key] !== strip_tags($definition[$key]))) {
                $errors[] = "\"{$key}\" must be plain text.";
            }
        }
        if (isset($definition['appearance']) && !\in_array($definition['appearance'], Preset::APPEARANCES, true)) {
            $errors[] = '"appearance" must be any, light, dark or accent.';
        }
        $roles = array_merge(FieldClassifier::COLOR_ROLES, FieldClassifier::VALUE_ROLES);
        foreach ((array) ($definition['requires'] ?? []) as $role) {
            if (!\in_array($role, $roles, true)) {
                $errors[] = "Unknown required role \"{$role}\".";
            }
        }
        if (isset($definition['roles']) && !\is_array($definition['roles'])) {
            $errors[] = '"roles" must be a map.';
        }
        foreach ((array) ($definition['roles'] ?? []) as $role => $value) {
            if (!\in_array($role, $roles, true)) {
                $errors[] = "Unknown role \"{$role}\".";
            } elseif (!is_scalar($value) || !StyleValue::isSafeCss((string) $value)) {
                $errors[] = "Role \"{$role}\" has an invalid value.";
            }
        }
        if (isset($definition['particles']) && !\is_array($definition['particles'])) {
            $errors[] = '"particles" must be a map.';
        }
        foreach ((array) ($definition['particles'] ?? []) as $type => $fields) {
            if (!\preg_match('/^[a-z0-9_-]+$/i', (string) $type) || !\is_array($fields)) {
                $errors[] = "Invalid particle \"{$type}\".";
                continue;
            }
            foreach ($fields as $field => $value) {
                if (!\preg_match('/^[a-z0-9_-]+$/i', (string) $field) || !is_scalar($value) || !StyleValue::isSafeCss((string) $value)) {
                    $errors[] = "Invalid value of {$type}.{$field}.";
                }
            }
        }

        return $errors;
    }

    /**
     * @param array<string, mixed> $base
     * @param array<string, mixed> $override
     * @return array<string, mixed>
     */
    private static function merge(array $base, array $override): array
    {
        foreach ($override as $key => $value) {
            if (\is_array($value) && \is_array($base[$key] ?? null) && $key !== 'requires') {
                $base[$key] = self::merge($base[$key], $value);
            } else {
                $base[$key] = $value;
            }
        }

        return $base;
    }

    /**
     * Presets of the given directories; a directory found earlier has priority.
     *
     * @param array<int, string|false> $directories
     * @return array<string, array<string, mixed>>
     */
    private static function readDirectories(array $directories): array
    {
        $presets = [];
        foreach (array_reverse($directories) as $directory) {
            if (!\is_string($directory) || !is_dir($directory)) {
                continue;
            }
            foreach (glob($directory . '/*.yaml') ?: [] as $file) {
                $id = basename($file, '.yaml');
                $presets[$id] = isset($presets[$id]) ? self::merge($presets[$id], self::read($file)) : self::read($file);
            }
        }

        return $presets;
    }

    /**
     * @return array<string, mixed>
     */
    private static function read(string $file): array
    {
        $yaml = CompiledYamlFile::instance($file);
        $content = (array) $yaml->content();
        $yaml->free();

        return $content;
    }
}
