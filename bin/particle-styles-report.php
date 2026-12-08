<?php

declare(strict_types=1);

/**
 * Particle styles report: what the style values of every particle of a site come from, and what
 * the `genesis.particle_styles` migration would change (a dry run: nothing is written).
 *
 *   php bin/particle-styles-report.php <outline config folder> [--theme=<name>] [--json]
 *
 *   <outline config folder>  the folder holding the outlines (default/, home/, ...), e.g.
 *                            <site>/templates/<theme>/custom/config (Joomla),
 *                            themes/argon/common/config (a theme's defaults), or a layouts folder
 *   --theme                  the theme whose particle blueprints to use (themes/<name>/common/particles,
 *                            then the engine's particles); default: none (engine particles only)
 *   --json                   machine-readable output
 *
 * For every outline: the Particle Styles saved on the Styles page, the user presets, the Particle
 * Defaults with style values, and for every particle in its layout the Style Source, the style
 * preset (and whether it exists), the style values stored on it (instance overrides) by state
 * (explicit, zero, empty, transparent) and values that are not valid for their field.
 * See docs/architecture/particle-design-system.md ("Migration").
 *
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

use Genesis\Component\Particle\Migration\ParticleMigrationContext;
use Genesis\Component\Particle\Migration\ParticleStylesMigration;
use Genesis\Framework\ParticleStyle\FieldClassifier;
use Genesis\Framework\ParticleStyle\PresetRepository;
use Genesis\Framework\ParticleStyle\StyleValue;
use Symfony\Component\Yaml\Yaml;

$root = dirname(__DIR__);
require_once $root . '/platforms/joomla/lib_genesis/vendor/autoload.php';
spl_autoload_register(static function (string $class) use ($root): void {
    if (str_starts_with($class, 'Genesis\\')) {
        $file = $root . '/src/classes/' . str_replace('\\', '/', $class) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
});

$args = array_slice($argv, 1);
$json = in_array('--json', $args, true);
$theme = null;
$dir = null;
foreach ($args as $arg) {
    if (str_starts_with($arg, '--theme=')) {
        $theme = substr($arg, 8);
    } elseif (!str_starts_with($arg, '--')) {
        $dir = $arg;
    }
}
if (!$dir || !is_dir($dir)) {
    fwrite(STDERR, "Usage: php bin/particle-styles-report.php <outline config folder> [--theme=<name>] [--json]\n");
    exit(2);
}

$schema = Yaml::parseFile($root . '/engines/common/genesis-core/particle-styles/schema.yaml');
if ($theme && is_file("{$root}/themes/{$theme}/common/particle-styles/schema.yaml")) {
    $schema = array_replace_recursive($schema, Yaml::parseFile("{$root}/themes/{$theme}/common/particle-styles/schema.yaml"));
}
$classifier = new FieldClassifier($schema);
$presetIds = [];
foreach (array_merge(glob($root . '/engines/common/genesis-core/particle-styles/presets/*.yaml') ?: [], $theme ? (glob("{$root}/themes/{$theme}/common/particle-styles/presets/*.yaml") ?: []) : []) as $file) {
    $presetIds[basename($file, '.yaml')] = true;
}

/** @return array<string, mixed> */
$blueprint = static function (string $type) use ($root, $theme): array {
    static $cache = [];
    if (!isset($cache[$type])) {
        $candidates = array_merge(
            $theme ? ["{$root}/themes/{$theme}/common/particles/{$type}.yaml"] : [],
            glob("{$root}/engines/*/genesis-core/particles/{$type}.yaml") ?: []
        );
        $cache[$type] = [];
        foreach ($candidates as $file) {
            if (is_file($file)) {
                $cache[$type] = (array) (Yaml::parseFile($file)['form']['fields'] ?? []);
                break;
            }
        }
    }

    return $cache[$type];
};

// The migration with the blueprints read from the files (no site needed).
$migration = new class (new Pimple\Container(), $blueprint) extends ParticleStylesMigration {
    /** @var callable */
    private $blueprint;

    public function __construct(Pimple\Container $container, callable $blueprint)
    {
        parent::__construct($container);
        $this->blueprint = $blueprint;
    }

    protected function fields(string $type): array
    {
        return ($this->blueprint)($type);
    }
};
$context = new ParticleMigrationContext('report', 'layout');

$read = static fn (string $file): array => is_file($file) ? (array) Yaml::parseFile($file) : [];

$outlines = [];
$folders = is_file($dir . '/layout.yaml') ? [$dir] : (glob(rtrim($dir, '/\\') . '/*', GLOB_ONLYDIR) ?: []);
$layoutFiles = [];
foreach ($folders as $folder) {
    if (is_file($folder . '/layout.yaml')) {
        $layoutFiles[basename($folder)] = $folder;
    }
}
// A layouts folder (themes/<theme>/common/layouts): every preset file.
if (!$layoutFiles) {
    foreach (glob(rtrim($dir, '/\\') . '/*.yaml') ?: [] as $file) {
        $layoutFiles[basename($file, '.yaml')] = $file;
    }
}

$totals = ['particles' => 0, 'with_overrides' => 0, 'overrides' => 0, 'invalid' => 0, 'presets_missing' => 0, 'migration_changes' => 0];
foreach ($layoutFiles as $outline => $path) {
    $isFolder = is_dir($path);
    $layout = $read($isFolder ? $path . '/layout.yaml' : $path);
    $report = [
        'particle_styles' => array_keys(array_filter((array) ($read($isFolder ? $path . '/styles.yaml' : '')), static fn ($k) => str_starts_with((string) $k, 'particle-'), ARRAY_FILTER_USE_KEY)),
        'user_presets' => $isFolder ? array_keys($read($path . '/particle-presets.yaml')) : [],
        'particle_defaults' => [],
        'particles' => [],
    ];
    foreach ($report['user_presets'] as $id) {
        $presetIds[$id] = true;
    }
    if ($isFolder) {
        foreach (glob($path . '/particles/*.yaml') ?: [] as $file) {
            $type = basename($file, '.yaml');
            $style = styleValues($classifier, $type, $blueprint($type), $read($file));
            if ($style) {
                $report['particle_defaults'][$type] = $style;
            }
        }
    }

    foreach ((array) ($layout['content'] ?? []) as $id => $item) {
        if (!is_array($item)) {
            continue;
        }
        $type = (string) ($item['subtype'] ?? preg_replace('/-\d+$/', '', (string) $id));
        $attributes = (array) ($item['attributes'] ?? []);
        $fields = $blueprint($type);
        if (!$fields) {
            continue;
        }
        $totals['particles']++;
        $style = styleValues($classifier, $type, $fields, $attributes);
        $preset = $attributes['stylepreset'] ?? null;
        $migrated = $migration->migrate($type, $attributes, $context);
        $entry = array_filter([
            'type' => $type,
            'stylesource' => $attributes['stylesource'] ?? $attributes['colorsource'] ?? null,
            'stylepreset' => $preset,
            'preset_missing' => is_string($preset) && $preset !== '' && !isset($presetIds[PresetRepository::normalizeId($preset)]) ? true : null,
            'overrides' => $style['states'] ?? null,
            'invalid' => $style['invalid'] ?? null,
            'migration' => $migrated !== $attributes ? array_diff_assoc(array_map('json_encode', $migrated), array_map('json_encode', $attributes)) : null,
        ], static fn ($v) => $v !== null && $v !== []);
        if (count($entry) > 1) {
            $report['particles'][$id] = $entry;
        }
        if (!empty($style['states'])) {
            $totals['with_overrides']++;
            $totals['overrides'] += array_sum(array_map('count', $style['states']));
        }
        $totals['invalid'] += count($style['invalid'] ?? []);
        $totals['presets_missing'] += isset($entry['preset_missing']) ? 1 : 0;
        $totals['migration_changes'] += isset($entry['migration']) ? 1 : 0;
    }
    $outlines[$outline] = $report;
}

if ($json) {
    echo json_encode(['totals' => $totals, 'outlines' => $outlines], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";
    exit(0);
}

foreach ($outlines as $outline => $report) {
    echo "== {$outline}\n";
    if ($report['particle_styles']) {
        echo '  Particle Styles saved: ', implode(', ', $report['particle_styles']), "\n";
    }
    if ($report['user_presets']) {
        echo '  User presets: ', implode(', ', $report['user_presets']), "\n";
    }
    foreach ($report['particle_defaults'] as $type => $style) {
        echo "  Particle Defaults {$type}: ", summary($style['states'] ?? []), "\n";
    }
    foreach ($report['particles'] as $id => $entry) {
        echo "  {$id}";
        foreach (['stylesource', 'stylepreset'] as $key) {
            if (isset($entry[$key])) {
                echo " {$key}=", is_scalar($entry[$key]) ? $entry[$key] : json_encode($entry[$key]);
            }
        }
        if (!empty($entry['preset_missing'])) {
            echo ' (preset not found: no preset is applied)';
        }
        if (isset($entry['overrides'])) {
            echo ' overrides: ', summary($entry['overrides']);
        }
        if (isset($entry['invalid'])) {
            echo ' invalid: ', implode(', ', $entry['invalid']);
        }
        if (isset($entry['migration'])) {
            echo ' migration would set: ', json_encode($entry['migration'], JSON_UNESCAPED_SLASHES);
        }
        echo "\n";
    }
}
printf(
    "\n%d particles, %d with style overrides (%d values), %d invalid values, %d missing presets, %d particles the migration would change.\n",
    $totals['particles'], $totals['with_overrides'], $totals['overrides'], $totals['invalid'], $totals['presets_missing'], $totals['migration_changes']
);

/**
 * The style values stored in settings, by state, and the invalid ones.
 *
 * @param array<string, mixed> $fields
 * @param array<string, mixed> $settings
 * @return array{states?: array<string, string[]>, invalid?: string[]}
 */
function styleValues(FieldClassifier $classifier, string $type, array $fields, array $settings): array
{
    $result = [];
    foreach ($classifier->classifyFields($type, $fields) as $name => $classification) {
        if ($classification['section'] !== 'style' || !array_key_exists($name, $settings)) {
            continue;
        }
        $value = $settings[$name];
        $result['states'][StyleValue::state($value)][] = $name;
        if ($value !== null && $value !== '' && is_array($fields[$name] ?? null) && !is_array($value)
            && in_array($fields[$name]['type'] ?? '', ['input.colorpicker', 'input.number', 'select.select'], true)
            && !StyleValue::validFor($fields[$name], $value)) {
            $result['invalid'][] = "{$name}=" . (is_scalar($value) ? (string) $value : gettype($value));
        }
    }

    return $result;
}

/**
 * @param array<string, string[]> $states
 */
function summary(array $states): string
{
    $parts = [];
    foreach ($states as $state => $names) {
        $parts[] = $state . ' (' . implode(', ', $names) . ')';
    }

    return implode('; ', $parts);
}
