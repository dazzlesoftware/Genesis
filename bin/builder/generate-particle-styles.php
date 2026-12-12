<?php

declare(strict_types=1);

/**
 * Writes the shared Particle Styles sections (the fields, with the particle's defaults) into the
 * engine, used by every theme, and adds the Style Source field to the particle blueprints. The
 * default values of each theme are written by bin/builder/generate-theme-particle-styles.php.
 * See docs/architecture/particle-styles.md.
 *
 *   php bin/builder/generate-particle-styles.php [particles folder] [styles folder]
 *
 * The blueprints are read line by line (not parsed) so that their formatting is kept.
 *
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

$root = dirname(__DIR__, 2);
$particlesPath = $argv[1] ?? $root . '/engines/common/genesis-core/particles';
$stylesPath = $argv[2] ?? $root . '/engines/common/genesis-core/blueprints/styles';

const STYLE_TYPES = ['input.colorpicker', 'input.fonts'];
const STYLE_LABELS = '/(color|background|font|size|width|height|padding|margin|gap|space|spacing|border|radius|align|element|opacity|shadow|shape|style|weight|line height|marker|layout|column|drop cap|position|quote|rating|arrow|indicator|icon)/i';
const EXCLUDED_NAMES = ['class', 'title', 'enabled', 'target', 'url', 'link', 'image', 'video', 'items', 'stylesource', 'colorsource'];
const STYLE_SOURCE = '    stylesource: {type: select.select, label: Style Source, default: inherit, description: Inherit the outline defaults from Particle Styles or use the values below., options: {inherit: Inherit from Particle Styles, override: Override in This Particle}}';

/** Case-insensitive membership, as the field names and types were compared. */
function inList(string $value, array $list): bool
{
    return \in_array(strtolower($value), $list, true);
}

function isStyleField(string $type, string $label): bool
{
    return inList($type, STYLE_TYPES) || preg_match(STYLE_LABELS, $label) === 1;
}

/** Index of the first line matching the pattern, or -1. */
function findLine(array $lines, string $pattern): int
{
    foreach ($lines as $index => $line) {
        if (preg_match($pattern, $line)) {
            return $index;
        }
    }

    return -1;
}

/** @return list<string> */
function readLines(string $file): array
{
    $text = (string) file_get_contents($file);
    $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
    $lines = preg_split('/\r\n|\n|\r/', (string) $text);
    if ($lines !== [] && end($lines) === '') {
        array_pop($lines);
    }

    return $lines;
}

function writeLines(string $file, array $lines): void
{
    file_put_contents($file, implode("\n", $lines) . "\n");
}

$files = glob(rtrim($particlesPath, '/\\') . '/*.yaml') ?: [];
sort($files);
$written = 0;

foreach ($files as $file) {
    $source = readLines($file);
    $nameIndex = findLine($source, '/^name:\s*/i');
    $particleName = $nameIndex >= 0 ? trim((string) preg_replace('/^name:\s*/i', '', $source[$nameIndex])) : '';
    $styleFields = [];
    $styleFieldNames = [];

    // Fields on one line: "    name: {type: ..., label: ...}".
    foreach ($source as $line) {
        if (!preg_match('/^    ([A-Za-z0-9_-]+):\s*\{(.+)\}$/i', $line, $match)) {
            continue;
        }
        [, $fieldName, $definition] = $match;
        if (inList($fieldName, EXCLUDED_NAMES)) {
            continue;
        }
        $type = preg_match('/(?:^|,\s*)type:\s*([^,}]+)/i', $definition, $m) ? trim($m[1]) : '';
        $label = preg_match('/(?:^|,\s*)label:\s*([^,}]+)/i', $definition, $m) ? trim($m[1]) : '';
        if (isStyleField($type, $label)) {
            $cleanDefinition = preg_replace('/label:\s*(?:Override\s+)*/i', 'label: ', $definition);
            $styleFields[] = "    {$fieldName}: {{$cleanDefinition}}";
            $styleFieldNames[$fieldName] = true;
        }
    }

    // Multiline field definitions use the same four-space field indentation.
    $count = \count($source);
    for ($index = 0; $index < $count; $index++) {
        if (!preg_match('/^    ([A-Za-z0-9_-]+):\s*$/i', $source[$index], $match)) {
            continue;
        }
        $fieldName = $match[1];
        if (inList($fieldName, EXCLUDED_NAMES)) {
            continue;
        }
        $end = $index + 1;
        while ($end < $count && !preg_match('/^    [A-Za-z0-9_-]+:/i', $source[$end])) {
            $end++;
        }
        $block = \array_slice($source, $index, $end - $index);
        $typeIndex = findLine($block, '/^      type:\s*/i');
        $labelIndex = findLine($block, '/^      label:\s*/i');
        $type = $typeIndex >= 0 ? trim((string) preg_replace('/^      type:\s*/i', '', $block[$typeIndex])) : '';
        $label = $labelIndex >= 0 ? trim((string) preg_replace('/^      label:\s*/i', '', $block[$labelIndex])) : '';
        if (isStyleField($type, $label)) {
            foreach ($block as $blockLine) {
                $styleFields[] = preg_replace('/^      label:\s*(?:Override\s+)*/i', '      label: ', $blockLine);
            }
            $styleFieldNames[$fieldName] = true;
        }
        $index = $end - 1;
    }

    if ($styleFields === []) {
        continue;
    }

    if (findLine($source, '/^    colorsource:/i') < 0) {
        // Reposition this on every run so it can never split a multiline field definition.
        $source = array_values(array_filter($source, static fn (string $line): bool => !preg_match('/^    stylesource:/i', $line)));
        $insertIndex = findLine($source, '/^    title:/i');
        if ($insertIndex < 0) {
            $insertIndex = findLine($source, '/^    class:/i');
        }
        if ($insertIndex < 0) {
            continue;
        }
        array_splice($source, $insertIndex, 0, [STYLE_SOURCE]);
    }

    // The particle's own fields are overrides of the outline's Particle Styles.
    foreach (array_keys($styleFieldNames) as $fieldName) {
        $quoted = preg_quote((string) $fieldName, '/');
        $count = \count($source);
        for ($index = 0; $index < $count; $index++) {
            if (preg_match("/^    {$quoted}:\\s*\\{/i", $source[$index])) {
                $source[$index] = preg_replace('/label:\s*(?:Override\s+)*/i', 'label: Override ', $source[$index]);
                break;
            }
            if (preg_match("/^    {$quoted}:\\s*$/i", $source[$index])) {
                for ($end = $index + 1; $end < $count && !preg_match('/^    [A-Za-z0-9_-]+:/i', $source[$end]); $end++) {
                    if (preg_match('/^      label:\s*/i', $source[$end])) {
                        $source[$end] = preg_replace('/^      label:\s*(?:Override\s+)*/i', '      label: Override ', $source[$end]);
                        break;
                    }
                }
                break;
            }
        }
    }

    writeLines($file, $source);
    writeLines(
        rtrim($stylesPath, '/\\') . '/particle-' . pathinfo($file, PATHINFO_FILENAME) . '.yaml',
        array_merge([
            "name: {$particleName}",
            "description: Shared visual defaults for {$particleName} particles in this outline",
            'type: particle',
            '',
            'form:',
            '  fields:',
        ], $styleFields)
    );
    $written++;
}

echo "Wrote the Particle Styles sections of {$written} particles." . PHP_EOL;
