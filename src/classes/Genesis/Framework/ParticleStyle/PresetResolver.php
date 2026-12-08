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
 * The field values a preset gives a particle type.
 *
 * For every field of the particle that has a role (FieldClassifier), the preset's value for that
 * role is used when it is valid for the field (StyleValue::validFor(); a colour for a colour
 * field, a number in range for a number field, an option of a select). The preset's values for
 * the particle itself (`particles.<type>`) are applied last. A colour-mode select (Button
 * "style": primary / ... / custom) is only switched when the preset gave the particle a colour,
 * so the custom colours are actually drawn.
 *
 * A preset is supported by a particle when the particle has at least one of the roles the preset
 * requires and the preset gives it at least one value.
 */
final class PresetResolver
{
    /** @var array<string, array<string, mixed>> cache: "<preset>|<particle>" => values */
    private array $cache = [];

    /** @var array<string, array<string, array{section: string, category: string|null, role: string|null}>> */
    private array $classified = [];

    public function __construct(private readonly FieldClassifier $classifier)
    {
    }

    public function classifier(): FieldClassifier
    {
        return $this->classifier;
    }

    /**
     * @param array<string, mixed> $fields the field definitions of the particle (name => definition)
     * @return array<string, array{section: string, category: string|null, role: string|null}>
     */
    public function classify(string $particle, array $fields): array
    {
        return $this->classified[$particle] ??= $this->classifier->classifyFields($particle, $fields);
    }

    /**
     * @param array<string, mixed> $fields the field definitions of the particle
     * @return array<string, mixed> field => value
     */
    public function values(Preset $preset, string $particle, array $fields): array
    {
        $key = $preset->id . '|' . $particle . '|' . md5(serialize($preset->definition));
        if (isset($this->cache[$key])) {
            return $this->cache[$key];
        }

        $roles = $preset->roles();
        $values = [];
        $modeFields = [];
        $colors = false;
        foreach ($this->classify($particle, $fields) as $name => $classification) {
            $role = $classification['role'];
            $definition = $fields[$name] ?? null;
            if ($role === null || !\is_array($definition)) {
                continue;
            }
            if ($role === 'color-mode') {
                $modeFields[] = $name;
                continue;
            }
            if (!\array_key_exists($role, $roles)) {
                continue;
            }
            $value = $this->fit($definition, $roles[$role], $role);
            if ($value !== null) {
                $values[$name] = $value;
                $colors = $colors || ($definition['type'] ?? '') === 'input.colorpicker';
            }
        }

        if ($colors && \array_key_exists('color-mode', $roles)) {
            foreach ($modeFields as $name) {
                $value = $this->fit((array) $fields[$name], $roles['color-mode'], 'color-mode');
                if ($value !== null) {
                    $values[$name] = $value;
                }
            }
        }

        foreach ($preset->particle($particle) as $name => $value) {
            $definition = $fields[$name] ?? null;
            if (\is_array($definition) && StyleValue::validFor($definition, $value)) {
                $values[$name] = StyleValue::normalize($definition, $value);
            }
        }

        return $this->cache[$key] = $values;
    }

    /**
     * @param array<string, mixed> $fields
     */
    public function supports(Preset $preset, string $particle, array $fields): bool
    {
        $required = $preset->requires();
        if ($required) {
            $roles = array_filter(array_column($this->classify($particle, $fields), 'role'));
            if (!array_intersect($required, $roles)) {
                return false;
            }
        }

        return $this->values($preset, $particle, $fields) !== [];
    }

    /**
     * The roles of a particle's fields, for documentation and the showcase.
     *
     * @param array<string, mixed> $fields
     * @return array<string, string> field => role
     */
    public function roles(string $particle, array $fields): array
    {
        $roles = [];
        foreach ($this->classify($particle, $fields) as $name => $classification) {
            if ($classification['role'] !== null) {
                $roles[$name] = $classification['role'];
            }
        }

        return $roles;
    }

    /**
     * A role value fitted to a field: numbers given to text fields (Custom Padding "8px 22px")
     * get "px"; invalid values give null.
     *
     * @param array<string, mixed> $field
     */
    private function fit(array $field, mixed $value, string $role): mixed
    {
        if (($field['type'] ?? '') === 'input.text' && \is_numeric($value) && \in_array($role, ['padding', 'radius', 'border-width'], true)) {
            $value = ((float) $value === 0.0) ? '0' : $value . 'px';
        }

        return StyleValue::validFor($field, $value) ? StyleValue::normalize($field, $value) : null;
    }
}
