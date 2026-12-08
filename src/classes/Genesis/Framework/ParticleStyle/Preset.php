<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Framework\ParticleStyle;

/**
 * A named particle style preset: values by role (any particle) and by particle field.
 *
 * Definition (YAML), see docs/architecture/particle-design-system.md ("Presets"):
 *
 *   title: Card
 *   description: ...
 *   order: 40                 position in lists
 *   appearance: any           any | light | dark | accent (the surface it draws: the particle wrapper gets
 *                             g-style-appearance-<x>, and data-bs-theme for light and dark)
 *   requires: [surface]       the particle needs at least one of these roles
 *   roles: {surface: 'var(--g-surface-raised)', radius: 8, ...}
 *   particles: {button: {size: lg}, ...}   field values of one particle type (win over roles)
 */
final class Preset
{
    public const SOURCE_FRAMEWORK = 'framework';
    public const SOURCE_THEME = 'theme';
    public const SOURCE_USER = 'user';

    /** The surfaces a preset can draw (`appearance`). */
    public const APPEARANCES = ['any', 'light', 'dark', 'accent'];

    /**
     * @param string $id
     * @param array<string, mixed> $definition the merged definition
     * @param string $source where the preset was first defined (framework, theme, user)
     * @param string[] $layers every source that defined or changed it, lowest first
     */
    public function __construct(
        public readonly string $id,
        public readonly array $definition,
        public readonly string $source,
        public readonly array $layers = []
    ) {
    }

    public function title(): string
    {
        $title = $this->definition['title'] ?? null;

        return \is_string($title) && $title !== '' ? $title : ucwords(\str_replace(['-', '_'], ' ', $this->id));
    }

    public function description(): string
    {
        return (string) ($this->definition['description'] ?? '');
    }

    public function order(): int
    {
        return (int) ($this->definition['order'] ?? 100);
    }

    public function appearance(): string
    {
        $appearance = (string) ($this->definition['appearance'] ?? 'any');

        return \in_array($appearance, self::APPEARANCES, true) ? $appearance : 'any';
    }

    /**
     * @return string[]
     */
    public function requires(): array
    {
        return array_values(array_map('strval', (array) ($this->definition['requires'] ?? [])));
    }

    /**
     * @return array<string, mixed>
     */
    public function roles(): array
    {
        return (array) ($this->definition['roles'] ?? []);
    }

    /**
     * @return array<string, mixed>
     */
    public function particle(string $type): array
    {
        $particles = (array) ($this->definition['particles'] ?? []);

        return (array) ($particles[$type] ?? []);
    }

    /**
     * True when an outline or the user changed a preset that the framework or the theme
     * provides (it can be reset to the inherited definition).
     */
    public function isCustomized(): bool
    {
        return $this->source !== self::SOURCE_USER && \in_array(self::SOURCE_USER, $this->layers, true);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->definition;
    }
}
