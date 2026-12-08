<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Showcase;

use PHPUnit\Framework\TestCase;

/**
 * Safeguards of the particle showcase (docs/testing/PARTICLE_SHOWCASE.md): the catalogue finds every particle, the
 * scenario generator knows every field type and exercises every enumerated option value, scenarios are deterministic
 * and uniquely named. A new particle, field type or option is covered automatically or fails here.
 */
final class ShowcaseCatalogueTest extends TestCase
{
    public function testCatalogueFindsEveryParticleBlueprint(): void
    {
        $blueprints = array_merge(
            glob(GENESIS_ROOT . '/engines/*/genesis-core/particles/*.yaml') ?: [],
            // Theme folders without layouts are not themes (neon-demo: demo content).
            array_filter(glob(GENESIS_ROOT . '/themes/*/*/particles/*.yaml') ?: [], static fn (string $f): bool => is_dir(\dirname($f, 3) . '/common/layouts'))
        );
        $sources = array_map(static fn (array $p): string => $p['source']['blueprint'], ParticleCatalogue::all());
        $missing = array_diff(array_map(static fn (string $f): string => ltrim(str_replace('\\', '/', substr($f, \strlen(GENESIS_ROOT))), '/'), $blueprints), $sources);

        self::assertGreaterThan(1000, \count($sources));
        self::assertSame([], array_values($missing), 'Particle blueprints the catalogue does not find.');
    }

    public function testEveryFieldTypeIsKnownToTheScenarioGenerator(): void
    {
        $unknown = [];
        foreach (ParticleCatalogue::all() as $id => $particle) {
            foreach ($particle['fields'] as $path => $field) {
                if (!isset(ScenarioGenerator::FIELD_TYPES[$field['type']])) {
                    $unknown[$field['type']][] = "{$id}: {$path}";
                }
            }
        }

        self::assertSame([], $unknown, 'Field types without a rule in ScenarioGenerator::FIELD_TYPES.');
    }

    public function testEveryEnumeratedOptionValueIsExercised(): void
    {
        $missing = [];
        foreach (ParticleCatalogue::all() as $id => $particle) {
            $generator = new ScenarioGenerator($particle);
            $options = $generator->options();
            $exercised = CatalogueReport::exercised($options, $generator->scenarios(), $particle);
            foreach ($options as $path => $values) {
                $left = array_diff($values, $exercised[$path] ?? []);
                if ($left) {
                    $missing[] = "{$id} {$path}: " . implode(', ', $left);
                }
            }
        }

        self::assertSame([], $missing, 'Option values no showcase scenario sets.');
    }

    public function testScenariosAreDeterministicAndUniquelyNamed(): void
    {
        foreach (ParticleCatalogue::all() as $id => $particle) {
            $first = (new ScenarioGenerator($particle))->scenarios();
            $ids = array_column($first, 'id');
            self::assertSame(array_unique($ids), $ids, "Scenario identifiers of {$id} are unique.");
            self::assertContains('defaults', $ids, $id);
            self::assertContains('populated', $ids, $id);
            self::assertContains('invalid', $ids, $id);
            foreach ($ids as $scenario) {
                self::assertMatchesRegularExpression('/^[a-z0-9-]+$/', $scenario, "{$id}: scenario identifiers are URL fragments.");
            }
        }
        // Generating again gives the same scenarios (no dates, random values or order changes).
        $accordion = ParticleCatalogue::all()['engine/accordion'];
        self::assertSame((new ScenarioGenerator($accordion))->scenarios(), (new ScenarioGenerator($accordion))->scenarios());
    }

    public function testPairwiseCombinationsCoverEveryPair(): void
    {
        $factors = ['layout' => ['a', 'b', 'c'], 'columns' => ['1', '2', '3', '4'], 'align' => ['left', 'right'], 'style' => ['x', 'y', 'z']];
        $rows = ScenarioGenerator::pairwise($factors);
        $names = array_keys($factors);
        foreach ($names as $i => $first) {
            foreach (\array_slice($names, $i + 1) as $second) {
                foreach ($factors[$first] as $x) {
                    foreach ($factors[$second] as $y) {
                        $covered = array_filter($rows, static fn (array $r): bool => $r[$first] === $x && $r[$second] === $y);
                        self::assertNotEmpty($covered, "{$first}={$x} with {$second}={$y}");
                    }
                }
            }
        }
        // Far fewer than all 72 combinations.
        self::assertLessThan(20, \count($rows));
    }

    /**
     * Regression: the Image Grid of seven themes declared its "CSS Classes" field as a checkbox, so no class could be
     * entered and a checked box printed the class "1".
     */
    public function testCssClassFieldsAreTextFields(): void
    {
        $wrong = [];
        foreach (ParticleCatalogue::all() as $id => $particle) {
            foreach ($particle['fields'] as $path => $field) {
                if ($field['name'] === 'class' && $field['collection'] === null && !\in_array($field['type'], ['input.selectize', 'input.text', 'select.select', 'select.selectize'], true)) {
                    $wrong[] = "{$id}: {$path} is {$field['type']}";
                }
            }
        }

        self::assertSame([], $wrong, 'CSS class fields must accept text.');
    }

    public function testPagesUseTheShowcaseClock(): void
    {
        $scenarios = [
            ['id' => 'defaults', 'attributes' => []],
            ['id' => 'empty', 'attributes' => ['date' => ['formats' => 'D, d F']]],
            ['id' => 'invalid', 'attributes' => ['date' => ['formats' => 'Y-m-d H:i:s']]],
        ];
        // date-1002 rendered nothing; date-1003 is the third scenario; date-9001 (a theme layout) is matched by format.
        $html = '<div id="date-1001-particle" class="g-particle"><div class="date"><span>' . date('l, F d, Y') . '</span></div></div>'
            . '<div id="date-1003-particle" class="g-particle"><div class="date"><span>' . date('Y-m-d H:i:s') . '</span></div></div>'
            . '<div id="date-9001-particle" class="g-particle"><div class="date"><span>' . date('d M') . '</span></div></div>'
            . '<div class="g-copyright x">Copyright &copy; 2019 - ' . date('Y') . '</div>';
        $frozen = ShowcasePage::freezeClock($html, $scenarios);

        self::assertStringContainsString('<span>Monday, June 15, 2026</span>', $frozen);
        self::assertStringContainsString('<span>2026-06-15 12:00:00</span>', $frozen);
        self::assertStringContainsString('<span>15 Jun</span>', $frozen);
        self::assertStringContainsString('Copyright &copy; 2019 - 2026', $frozen);
    }
}
