<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Showcase;

/**
 * The machine-readable particle catalogue (bin/showcase catalogue → tests/.showcase/catalogue.json): every
 * discovered particle with its schema summary, the scenarios generated for it, which enumerated option values the
 * scenarios exercise, what is excluded and why, its test coverage and known issues; plus totals.
 */
final class CatalogueReport
{
    /** Known issues: tests/showcase/known-issues.json ("<particle id>" or "<theme>/<particle id>" => reason). */
    public const KNOWN_ISSUES = GENESIS_ROOT . '/tests/showcase/known-issues.json';

    /**
     * @param array<string, array<string, mixed>> $particles
     * @return array<string, mixed>
     */
    public static function build(array $particles): array
    {
        $known = is_file(self::KNOWN_ISSUES) ? (json_decode((string) file_get_contents(self::KNOWN_ISSUES), true) ?: []) : [];
        $outputTests = self::engineOutputTests();
        $functional = self::functionalTests();

        $entries = [];
        $summary = ['particles' => 0, 'byOrigin' => [], 'byType' => [], 'themes' => \count((new ParticleCatalogue())->themes()), 'fields' => 0, 'enums' => 0, 'enumValues' => 0, 'enumValuesExercised' => 0, 'layoutOptions' => 0, 'scenarios' => 0, 'excludedFields' => 0, 'withParticleStyles' => 0, 'withContentSource' => 0, 'interactive' => 0];
        foreach ($particles as $id => $particle) {
            $generator = new ScenarioGenerator($particle);
            $scenarios = $generator->scenarios();
            $options = $generator->options();
            $exercised = self::exercised($options, $scenarios, $particle);
            $exclusions = $generator->exclusions();

            $valueCount = array_sum(array_map('count', $options));
            $exercisedCount = array_sum(array_map('count', $exercised));
            $summary['particles']++;
            $summary['byOrigin'][$particle['origin']] = ($summary['byOrigin'][$particle['origin']] ?? 0) + 1;
            $summary['byType'][$particle['type']] = ($summary['byType'][$particle['type']] ?? 0) + 1;
            $summary['fields'] += \count($particle['fields']);
            $summary['enums'] += \count($options);
            $summary['enumValues'] += $valueCount;
            $summary['enumValuesExercised'] += $exercisedCount;
            $summary['layoutOptions'] += \count($particle['layouts']);
            $summary['scenarios'] += \count($scenarios);
            $summary['excludedFields'] += \count($exclusions);
            $summary['withParticleStyles'] += $particle['particleStyles']['section'] ? 1 : 0;
            $summary['withStylePresets'] = ($summary['withStylePresets'] ?? 0) + ($particle['stylePresets']['supported'] ? 1 : 0);
            $summary['withContentSource'] += $particle['contentSources'] ? 1 : 0;
            $summary['interactive'] += $particle['interactive'] ? 1 : 0;

            $issues = [];
            foreach ($known as $key => $reason) {
                if ($key === $id || str_ends_with($key, "/{$id}")) {
                    $issues[] = ['key' => $key, 'reason' => $reason];
                }
            }

            $entries[$id] = [
                'id' => $id,
                'name' => $particle['name'],
                'title' => $particle['title'],
                'type' => $particle['type'],
                'category' => $particle['category'],
                'origin' => $particle['origin'],
                'theme' => $particle['theme'],
                'platforms' => $particle['platforms'],
                'themes' => $particle['themes'],
                'overrides' => $particle['overrides'],
                'overriddenBy' => $particle['overriddenBy'],
                'source' => $particle['source'],
                'schema' => array_map(static fn (array $f): array => array_filter([
                    'type' => $f['type'], 'label' => $f['label'], 'default' => $f['default'], 'options' => $f['options'] ? array_keys($f['options']) : null,
                    'min' => $f['min'], 'max' => $f['max'], 'required' => $f['required'] ?: null, 'showWhen' => $f['showWhen'], 'import' => $f['import'],
                ], static fn ($v): bool => $v !== null), $particle['fields']),
                'required' => $particle['required'],
                'layouts' => $particle['layouts'],
                'collections' => $particle['collections'],
                'contentSources' => $particle['contentSources'],
                'particleStyles' => $particle['particleStyles'],
                'stylePresets' => $particle['stylePresets'],
                'dependencies' => $particle['dependencies'],
                'interactive' => $particle['interactive'],
                'scenarios' => array_map(static fn (array $s): string => $s['id'], $scenarios),
                'coverage' => [
                    'renders' => $particle['origin'] === 'platform' ? 'platform (tests/e2e)' : ($particle['origin'] === 'engine' ? 'ParticleRenderingTest' : 'ThemeParticleRenderingTest'),
                    'output' => $particle['origin'] === 'engine' ? ($outputTests[$particle['name']] ?? null) : ($particle['origin'] === 'theme' ? 'ThemeParticleOutputTest, ThemeParticleMarkupTest' : null),
                    'showcase' => $particle['origin'] === 'platform' || !\in_array($particle['type'], ['particle', 'atom', 'system', 'spacer'], true) ? 'needs the CMS' : \count($scenarios) . ' scenarios',
                    'functional' => array_values(array_intersect_key($functional, array_flip($particle['interactive']))) ?: null,
                    'optionValues' => ['total' => $valueCount, 'exercised' => $exercisedCount, 'missing' => self::missing($options, $exercised)],
                ],
                'exclusions' => $exclusions,
                'knownIssues' => $issues,
            ];
        }
        ksort($summary['byOrigin']);
        ksort($summary['byType']);

        return ['generated' => gmdate('c'), 'summary' => $summary, 'particles' => $entries];
    }

    /**
     * Option values the scenarios exercise: the default (every scenario that leaves it) and each value set by a scenario.
     *
     * @param array<string, list<string>> $options
     * @param list<array<string, mixed>> $scenarios
     * @param array<string, mixed> $particle
     * @return array<string, list<string>>
     */
    public static function exercised(array $options, array $scenarios, array $particle): array
    {
        $seen = [];
        foreach ($options as $path => $values) {
            foreach ($scenarios as $scenario) {
                foreach (self::valuesAt($scenario['attributes'], $path) as $value) {
                    if (\in_array($value, $values, true)) {
                        $seen[$path][$value] = true;
                    }
                }
            }
            // The default is what renders when the option is not set ("defaults" scenario).
            $default = $particle['fields'][$path]['default'] ?? null;
            if ($default === null && \in_array($particle['fields'][$path]['type'] ?? '', ['input.checkbox', 'checkbox', 'enable.enable'], true)) {
                $default = false;
            }
            if (\is_bool($default)) {
                $default = $default ? '1' : '0';
            }
            if (\is_scalar($default) && \in_array((string) $default, $values, true)) {
                $seen[$path][(string) $default] = true;
            }
        }

        return array_map(static fn (array $v): array => array_keys($v), $seen);
    }

    /**
     * @param array<string, list<string>> $options
     * @param array<string, list<string>> $exercised
     * @return array<string, list<string>>
     */
    private static function missing(array $options, array $exercised): array
    {
        $missing = [];
        foreach ($options as $path => $values) {
            $left = array_values(array_diff($values, array_map('strval', $exercised[$path] ?? [])));
            if ($left) {
                $missing[$path] = $left;
            }
        }

        return $missing;
    }

    /**
     * @param array<string, mixed> $attributes
     * @return list<string>
     */
    private static function valuesAt(array $attributes, string $path): array
    {
        if (preg_match('/^(.+?)\[\]\.(.+)$/', $path, $m)) {
            $values = [];
            foreach ((array) self::get($attributes, $m[1]) as $item) {
                if (\is_array($item)) {
                    $values = array_merge($values, self::valuesAt($item, $m[2]));
                }
            }

            return $values;
        }
        $value = self::get($attributes, $path);
        if (\is_array($value)) {
            return array_map('strval', array_filter($value, 'is_scalar'));
        }

        return \is_scalar($value) ? [\is_bool($value) ? ($value ? '1' : '0') : (string) $value] : [];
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

    /**
     * @return array<string, string> engine particle => output test class
     */
    private static function engineOutputTests(): array
    {
        $tests = [];
        foreach (glob(GENESIS_ROOT . '/tests/integration/Particles/Output/*OutputTest.php') ?: [] as $file) {
            $source = (string) file_get_contents($file);
            if (preg_match_all("/'type'\s*=>\s*'particle',\s*'subtype'\s*=>\s*'([a-z0-9-]+)'|PARTICLE\s*=\s*'([a-z0-9-]+)'|render(?:Particle)?\(\s*'([a-z0-9-]+)'/", $source, $m)) {
                foreach (array_filter(array_merge($m[1], $m[2], $m[3])) as $name) {
                    $tests[$name] ??= basename($file, '.php');
                }
            }
        }

        return $tests;
    }

    /**
     * Functional browser tests of the showcase, by interaction kind (tests/e2e/specs/showcase/functional.spec.ts).
     *
     * @return array<string, string>
     */
    private static function functionalTests(): array
    {
        $spec = GENESIS_ROOT . '/tests/e2e/specs/showcase/functional.spec.ts';
        if (!is_file($spec)) {
            return [];
        }
        preg_match_all("/kind:\s*'([a-z]+)'/", (string) file_get_contents($spec), $m);

        return array_fill_keys(array_unique($m[1]), 'showcase/functional.spec.ts');
    }
}
