<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Component\Particle\Migration;

use Genesis\Framework\ParticleStyle\PresetRepository;
use Genesis\Framework\ParticleStyles;
use Pimple\Container;

/**
 * `genesis.particle_styles` v1: particle settings for the particle design system
 * (docs/architecture/particle-design-system.md, "Migration").
 *
 * The design system keeps the storage of particle styles: a style value stored on a particle is
 * its instance override, the Particle Styles stay in styles.yaml, the Particle Defaults in
 * particles/<type>.yaml. So existing particles keep their look without conversion, and this step
 * only normalizes what the new fields need:
 *
 *   - `stylepreset`: a preset id as the field stores it (lower case, "-" for spaces; "Dark Card"
 *     becomes "dark-card"); not a string: removed (no preset, as before).
 *   - `colorsource` (the older name of the Style Source field) copied to `stylesource` when the
 *     particle's blueprint now has a `stylesource` field and not `colorsource`, so a particle that
 *     chose "Override" keeps it. The old key is kept.
 *
 * It never moves a particle's own values into a shared definition (Particle Styles, presets),
 * never removes a style value, and keeps zero, empty and transparent values as they are. It is
 * idempotent: migrated settings are returned unchanged (the same array).
 */
class ParticleStylesMigration implements ParticleMigrationInterface
{
    public const ID = 'genesis.particle_styles';

    public function __construct(protected Container $container)
    {
    }

    public function id(): string
    {
        return self::ID;
    }

    public function version(): int
    {
        return 1;
    }

    public function particles(): array
    {
        return [self::ANY];
    }

    public function migrate(string $type, array $settings, ParticleMigrationContext $context): array
    {
        $migrated = $settings;

        if (\array_key_exists(ParticleStyles::PRESET_FIELD, $migrated)) {
            $preset = $migrated[ParticleStyles::PRESET_FIELD];
            if (!\is_string($preset)) {
                unset($migrated[ParticleStyles::PRESET_FIELD]);
            } elseif ($preset !== '' && PresetRepository::normalizeId($preset) !== $preset) {
                $migrated[ParticleStyles::PRESET_FIELD] = PresetRepository::normalizeId($preset);
            }
        }

        if (isset($migrated['colorsource']) && !isset($migrated['stylesource']) && \is_string($migrated['colorsource'])) {
            $fields = $this->fields($type);
            if (isset($fields['stylesource']) && !isset($fields['colorsource'])) {
                $migrated['stylesource'] = $migrated['colorsource'];
            }
        }

        return $migrated === $settings ? $settings : $migrated;
    }

    /**
     * @return array<string, mixed>
     */
    protected function fields(string $type): array
    {
        try {
            return ParticleStyles::definitionsOf($this->container['blueprints'], $type);
        } catch (\Throwable) {
            return [];
        }
    }
}
