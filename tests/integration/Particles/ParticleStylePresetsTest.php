<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles;

use Genesis\Framework\ParticleStyle\FieldClassifier;
use Genesis\Framework\ParticleStyle\Preset;
use Genesis\Framework\ParticleStyle\PresetRepository;
use Genesis\Framework\ParticleStyle\PresetResolver;
use Genesis\Framework\ParticleStyle\StyleValue;
use Genesis\Framework\ParticleStyles;
use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;
use Symfony\Component\Yaml\Yaml;

/**
 * Particle style presets and the style resolution order (docs/architecture/particle-design-system.md):
 * discovery of the framework, theme and outline presets, the field classification, the values a
 * preset gives each particle, precedence against the Particle Styles, the Particle Defaults and
 * the particle's own values, and the value states (zero, empty, transparent).
 */
final class ParticleStylePresetsTest extends IntegrationTestCase
{
    use RendersAdmin;
    use DrivesAdmin;

    private const ENGINE = GENESIS_ROOT . '/engines/common/genesis-core';

    public function testFrameworkPresetsAreDiscoveredAndValid(): void
    {
        $this->bootTheme();
        $presets = ParticleStyles::forConfig($this->genesis['config'])->presets();

        $ids = array_keys($presets->all());
        foreach (['minimal', 'accent', 'outlined', 'card', 'elevated', 'light', 'dark'] as $id) {
            self::assertContains($id, $ids, "Framework preset {$id}");
            self::assertSame(Preset::SOURCE_FRAMEWORK, $presets->get($id)->source);
        }
        self::assertSame(['minimal', 'accent', 'outlined', 'card', 'elevated', 'light', 'dark'], array_slice($ids, 0, 7), 'Ordered by "order".');

        foreach (glob(self::ENGINE . '/particle-styles/presets/*.yaml') ?: [] as $file) {
            self::assertSame([], PresetRepository::validate(Yaml::parseFile($file)), basename($file));
        }
    }

    public function testEveryStyleFieldOfTheCoreParticlesIsClassified(): void
    {
        $classifier = new FieldClassifier(Yaml::parseFile(self::ENGINE . '/particle-styles/schema.yaml'));
        $sections = $categories = [];
        foreach (glob(self::ENGINE . '/blueprints/styles/particle-*.yaml') ?: [] as $file) {
            $particle = substr(basename($file, '.yaml'), \strlen('particle-'));
            $blueprint = (array) Yaml::parseFile(self::ENGINE . "/particles/{$particle}.yaml")['form']['fields'];
            foreach ($classifier->classifyFields($particle, $blueprint) as $field => $classification) {
                self::assertContains($classification['section'], FieldClassifier::SECTIONS, "{$particle}.{$field}");
                $sections[$classification['section']] = true;
                if ($classification['section'] === 'style') {
                    self::assertContains($classification['category'], FieldClassifier::CATEGORIES, "{$particle}.{$field}");
                    $categories[$classification['category']] = true;
                }
                if ($classification['role'] !== null) {
                    self::assertContains($classification['role'], array_merge(FieldClassifier::COLOR_ROLES, FieldClassifier::VALUE_ROLES), "{$particle}.{$field}");
                }
                // Colour fields always have a role (maybe "other"): presets never guess.
                if (($blueprint[$field]['type'] ?? '') === 'input.colorpicker') {
                    self::assertNotNull($classification['role'], "{$particle}.{$field} colour role");
                }
            }
        }
        self::assertCount(5, $sections, 'Every section is used.');
        self::assertGreaterThanOrEqual(8, \count($categories));

        // Every explicit schema entry names an existing field.
        foreach ((array) Yaml::parseFile(self::ENGINE . '/particle-styles/schema.yaml')['particles'] as $particle => $fields) {
            $blueprint = (array) Yaml::parseFile(self::ENGINE . "/particles/{$particle}.yaml")['form']['fields'];
            foreach (array_keys($fields) as $field) {
                self::assertArrayHasKey($field, $blueprint, "schema.yaml: {$particle}.{$field}");
            }
        }

        // Representative rules.
        $button = (array) Yaml::parseFile(self::ENGINE . '/particles/button.yaml')['form']['fields'];
        $result = $classifier->classifyFields('button', $button);
        self::assertSame('content', $result['text']['section']);
        self::assertSame('content', $result['link']['section']);
        self::assertSame('behavior', $result['target']['section']);
        self::assertSame('layout', $result['alignment']['section']);
        self::assertSame('appearance', $result['stylesource']['section']);
        self::assertSame(['section' => 'style', 'category' => 'backgrounds', 'role' => 'fill'], $result['background']);
        self::assertSame(['section' => 'style', 'category' => 'states', 'role' => 'fill-hover'], $result['hoverbackground']);
        self::assertSame('typography', $result['fontsize']['category']);
        self::assertSame('color-mode', $result['style']['role']);
    }

    public function testPresetValuesAreFittedToTheFields(): void
    {
        $resolver = new PresetResolver(new FieldClassifier(Yaml::parseFile(self::ENGINE . '/particle-styles/schema.yaml')));
        $presets = new PresetRepository(self::frameworkPresets());
        $button = (array) Yaml::parseFile(self::ENGINE . '/particles/button.yaml')['form']['fields'];
        $pricing = (array) Yaml::parseFile(self::ENGINE . '/particles/pricing.yaml')['form']['fields'];

        $outlined = $resolver->values($presets->get('outlined'), 'button', $button);
        self::assertSame('transparent', $outlined['background']);
        self::assertSame('var(--g-color-accent)', $outlined['bordercolor']);
        self::assertSame('var(--g-page-accent-text)', $outlined['color'], 'No surface: the accent text made for the page.');
        self::assertSame('custom', $outlined['style'], 'The colour mode switches to the custom colours.');
        // No surface of its own: the text follows what the particle sits on (dark sections, dark themes).
        $minimal = $resolver->values($presets->get('minimal'), 'pricing', $pricing);
        self::assertSame('transparent', $minimal['background']);
        self::assertSame('currentColor', $minimal['color']);
        self::assertSame('currentColor', $minimal['titlecolor']);

        // Card needs a surface: not for a button, but for a pricing table.
        self::assertFalse($resolver->supports($presets->get('card'), 'button', $button));
        self::assertTrue($resolver->supports($presets->get('card'), 'pricing', $pricing));
        $card = $resolver->values($presets->get('card'), 'pricing', $pricing);
        self::assertSame('var(--g-surface-raised)', $card['background']);
        self::assertSame(8, $card['radius']);
        self::assertArrayNotHasKey('custombuttonbackground', $card, 'Card does not touch the accent fills.');

        // Numbers go to number fields as numbers, to text fields with a unit; invalid values are skipped.
        $preset = new Preset('x', ['roles' => ['padding' => 12, 'radius' => -5, 'fill' => 'url(x)', 'surface' => 'not a colour']], Preset::SOURCE_USER);
        $values = $resolver->values($preset, 'button', $button);
        self::assertSame('12px', $values['padding']);
        self::assertArrayNotHasKey('radius', $values);
        self::assertArrayNotHasKey('background', $values);

        // Zero is a value.
        $zero = $resolver->values(new Preset('z', ['roles' => ['radius' => 0, 'border-width' => 0]], Preset::SOURCE_USER), 'pricing', $pricing);
        self::assertSame(0, $zero['radius']);
    }

    public function testPrecedence(): void
    {
        $this->siteFile('theme/config/default/styles.yaml', Yaml::dump(['particle-button' => ['background' => '#ff0000', 'fontsize' => 20]]));
        $this->bootTheme();

        // No preset: as before.
        $values = $this->renderParticle('button', []);
        self::assertSame('#ff0000', $values['background']);
        self::assertSame('', $values['stylepreset']);

        // The preset wins over the Particle Styles, values of the particle win over the preset.
        $values = $this->renderParticle('button', ['stylepreset' => 'outlined']);
        self::assertSame('transparent', $values['background']);
        self::assertSame(20, $values['fontsize'], 'Fields the preset does not set keep the Particle Styles.');
        self::assertSame('outlined', $values['stylepreset']);
        $values = $this->renderParticle('button', ['stylepreset' => 'outlined', 'background' => '#00ff00']);
        self::assertSame('#00ff00', $values['background'], 'Instance override.');
        self::assertSame('var(--g-color-accent)', $values['bordercolor']);

        // Inherit from Particle Styles disables the particle's values; Override skips the Particle Styles only.
        $values = $this->renderParticle('button', ['stylepreset' => 'outlined', 'stylesource' => 'inherit', 'background' => '#00ff00']);
        self::assertSame('transparent', $values['background']);
        $values = $this->renderParticle('button', ['stylepreset' => 'outlined', 'stylesource' => 'override']);
        self::assertSame('transparent', $values['background']);
        self::assertSame(16, $values['fontsize'], 'Override: not the Particle Styles.');

        // An unknown preset changes nothing.
        $values = $this->renderParticle('button', ['stylepreset' => 'missing']);
        self::assertSame('#ff0000', $values['background']);
        self::assertSame('', $values['stylepreset']);

        // The trace names the origin of each value.
        $trace = ParticleStyles::forConfig($this->genesis['config'])->resolve('button',
            $this->genesis['config']->getJoined('particles.button', ['stylepreset' => 'outlined', 'color' => '#111111']),
            ['stylepreset' => 'outlined', 'color' => '#111111']);
        self::assertSame('preset:outlined', $trace['sources']['background']);
        self::assertSame('instance', $trace['sources']['color']);
        self::assertSame('particle-styles', $trace['sources']['fontsize']);
    }

    public function testTheStylesPageChoosesThePresetOfAParticleType(): void
    {
        // styles.particle-button.stylepreset: the Styles page's preset for every Button inheriting
        // the Particle Styles. A Particle Style changed from the theme's default tunes it.
        $this->siteFile('theme/config/default/styles.yaml', Yaml::dump(['particle-button' => ['stylepreset' => 'outlined', 'fontsize' => 20, 'bordercolor' => '#abcdef']]));
        $this->bootTheme();

        $values = $this->renderParticle('button', []);
        self::assertSame('outlined', $values['stylepreset']);
        self::assertSame('transparent', $values['background'], 'From the preset.');
        self::assertSame('#abcdef', $values['bordercolor'], 'A changed Particle Style wins over the preset of the Styles page.');
        self::assertSame(20, $values['fontsize']);

        // The particle's own choice wins; Override in This Particle leaves out the Particle Styles and their preset.
        self::assertSame('minimal', $this->renderParticle('button', ['stylepreset' => 'minimal'])['stylepreset']);
        self::assertSame('var(--g-color-accent)', $this->renderParticle('button', ['stylepreset' => 'outlined'])['bordercolor'], 'A preset chosen on the particle is not tuned by the Particle Styles.');
        $override = $this->renderParticle('button', ['stylesource' => 'override']);
        self::assertSame('', $override['stylepreset']);
        self::assertSame('#3366ff', $override['background']);
        // A value of the particle wins over the type's preset.
        self::assertSame('#00ff00', $this->renderParticle('button', ['background' => '#00ff00'])['background']);
    }

    public function testParticleDefaultsChooseThePresetOfEveryParticleOfAType(): void
    {
        $this->siteFile('theme/config/default/particles/button.yaml', Yaml::dump(['stylepreset' => 'minimal']));
        $this->bootTheme();

        self::assertSame('transparent', $this->renderParticle('button', [])['background']);
        self::assertSame('var(--g-color-accent)', $this->renderParticle('button', ['stylepreset' => 'outlined'])['bordercolor'], 'A particle can choose another preset.');
        self::assertSame('#3366ff', $this->renderParticle('button', ['stylepreset' => ''])['background'], 'Or none.');
    }

    public function testThemeAndOutlinePresets(): void
    {
        // A theme changes a framework preset and adds its own.
        $this->siteFile('theme/particle-styles/presets/card.yaml', Yaml::dump(['roles' => ['radius' => 2]]));
        $this->siteFile('theme/particle-styles/presets/brand.yaml', Yaml::dump(['title' => 'Brand', 'requires' => ['fill'], 'roles' => ['fill' => '#123456', 'color-mode' => 'custom']]));
        // The base outline adds a user preset; an outline changes it and hides Dark.
        $this->siteFile('theme/config/default/particle-presets.yaml', Yaml::dump(['mine' => ['title' => 'Mine', 'roles' => ['fill' => '#aa0000']]]));
        $this->siteFile('theme/config/blog/particle-presets.yaml', Yaml::dump(['mine' => ['roles' => ['fill' => '#00aa00']], 'dark' => ['deleted' => true]]));
        $this->siteFile('theme/config/blog/index.yaml', Yaml::dump(['name' => 'blog', 'preset' => ['name' => 'default']]));
        $this->bootTheme();

        $presets = ParticleStyles::forConfig($this->genesis['config'])->presets();
        self::assertSame(2, $presets->get('card')->roles()['radius']);
        self::assertSame('var(--g-surface-raised)', $presets->get('card')->roles()['surface'], 'Merged with the framework definition.');
        self::assertSame(Preset::SOURCE_FRAMEWORK, $presets->get('card')->source);
        self::assertSame([Preset::SOURCE_FRAMEWORK, Preset::SOURCE_THEME], $presets->get('card')->layers);
        self::assertSame(Preset::SOURCE_THEME, $presets->get('brand')->source);
        self::assertSame(Preset::SOURCE_USER, $presets->get('mine')->source);
        self::assertSame('#123456', $this->renderParticle('button', ['stylepreset' => 'brand'])['background']);
        self::assertSame('#aa0000', $this->renderParticle('button', ['stylepreset' => 'mine'])['background']);
        self::assertTrue($presets->has('dark'));

        $this->nextRequest('blog');
        $presets = ParticleStyles::forConfig($this->genesis['config'])->presets();
        self::assertSame('#00aa00', $this->renderParticle('button', ['stylepreset' => 'mine'])['background'], 'The outline override.');
        self::assertFalse($presets->has('dark'), 'Deleted in this outline.');
    }

    public function testOnlySupportedPresetsAreOffered(): void
    {
        $this->bootTheme();
        $styles = ParticleStyles::forConfig($this->genesis['config']);
        self::assertSame(['minimal', 'outlined'], array_keys($styles->presetsFor('button')));
        self::assertContains('card', array_keys($styles->presetsFor('pricing')));
        self::assertContains('dark', array_keys($styles->presetsFor('pricing')));
        self::assertSame([], $styles->presetsFor('analytics'), 'A particle without style fields.');
    }

    public function testRenderedPresetUsesTokensAndMarksTheWrapper(): void
    {
        $this->bootTheme();
        $html = html_entity_decode($this->genesis['theme']->getContent(['type' => 'particle', 'subtype' => 'button', 'id' => 'b', 'attributes' => ['text' => 'Go', 'stylepreset' => 'outlined']])->toString());
        self::assertStringContainsString('--gbtn-bg:transparent;', $html);
        self::assertStringContainsString('--gbtn-border:var(--g-color-accent);', $html);
        self::assertStringContainsString('g-button-custom', $html, 'Custom colour mode.');
        self::assertStringContainsString('g-style-preset-outlined', $html, 'The particle wrapper names the preset.');

        $html = $this->genesis['theme']->getContent(['type' => 'particle', 'subtype' => 'button', 'id' => 'b', 'attributes' => ['text' => 'Go']])->toString();
        self::assertStringNotContainsString('g-style-preset', $html);
        self::assertStringNotContainsString('data-bs-theme', $html);

        // A preset that draws its own surface sets the colour mode of the wrapper (genesis-core/_presets.scss).
        $html = $this->genesis['theme']->getContent(['type' => 'particle', 'subtype' => 'pricing', 'id' => 'p', 'attributes' => ['stylepreset' => 'dark']])->toString();
        self::assertMatchesRegularExpression('/<div id="p-particle" class="[^"]*g-style-preset-dark g-style-appearance-dark" data-bs-theme="dark">/', $html);
        $html = $this->genesis['theme']->getContent(['type' => 'particle', 'subtype' => 'pricing', 'id' => 'p', 'attributes' => ['stylepreset' => 'accent']])->toString();
        self::assertMatchesRegularExpression('/<div id="p-particle" class="[^"]*g-style-appearance-accent">/', $html, 'No colour mode for the accent surface.');
        // A stored value cannot set the appearance: it comes from the preset.
        $html = $this->genesis['theme']->getContent(['type' => 'particle', 'subtype' => 'pricing', 'id' => 'p', 'attributes' => ['styleappearance' => 'dark']])->toString();
        self::assertStringNotContainsString('g-style-appearance', $html);
    }

    public function testValueStates(): void
    {
        self::assertSame(StyleValue::UNSET, StyleValue::state(null));
        self::assertSame(StyleValue::EMPTY, StyleValue::state(''));
        self::assertSame(StyleValue::ZERO, StyleValue::state(0));
        self::assertSame(StyleValue::ZERO, StyleValue::state('0'));
        self::assertSame(StyleValue::TRANSPARENT, StyleValue::state('transparent'));
        self::assertSame(StyleValue::TRANSPARENT, StyleValue::state('rgba(0, 0, 0, 0)'));
        self::assertSame(StyleValue::TRANSPARENT, StyleValue::state('#ffffff00'));
        self::assertSame(StyleValue::EXPLICIT, StyleValue::state('#ffffff'));
        self::assertTrue(StyleValue::isSet(0));
        self::assertTrue(StyleValue::isSet(''));
        self::assertFalse(StyleValue::isSet(null));

        $color = ['type' => 'input.colorpicker'];
        foreach (['#fff', '#ffffff', '#ffffff80', 'rgba(1, 2, 3, .5)', 'hsl(10 20% 30%)', 'transparent', 'currentColor', 'var(--g-color-accent)', 'var(--x, #fff)'] as $valid) {
            self::assertTrue(StyleValue::validFor($color, $valid), $valid);
        }
        foreach (['', 'red; background: url(x)', 'url(x)', 'var(--x, url(y))', 'expression(alert(1))', '#ggg', '</style>'] as $invalid) {
            self::assertFalse(StyleValue::validFor($color, $invalid), $invalid);
        }
        self::assertTrue(StyleValue::validFor(['type' => 'input.number', 'min' => 0], 0));
        self::assertFalse(StyleValue::validFor(['type' => 'input.number', 'min' => 0], -1));
        self::assertFalse(StyleValue::validFor(['type' => 'select.select', 'options' => ['a' => 'A']], 'b'));
        self::assertFalse(StyleValue::validFor(['type' => 'input.text'], '1px; color: red'));
    }

    /**
     * Existing sites keep their look: without a preset, every core particle with Particle Styles
     * resolves exactly as with the resolver before the design system (a copy of it below), for
     * untouched particles, particles with their own values (zero, empty and transparent too),
     * both Style Source choices, and Particle Defaults that change values.
     */
    public function testWithoutAPresetEveryParticleResolvesAsBefore(): void
    {
        $sections = [];
        foreach (glob(self::ENGINE . '/blueprints/styles/particle-*.yaml') ?: [] as $file) {
            $sections[substr(basename($file, '.yaml'), \strlen('particle-'))] = (array) Yaml::parseFile($file)['form']['fields'];
        }
        // Saved Particle Styles: every field gets a value different from its default.
        $saved = $defaults = [];
        foreach ($sections as $particle => $fields) {
            foreach ($fields as $name => $field) {
                $saved["particle-{$particle}"][$name] = self::otherValue($field);
            }
            $first = array_key_first($fields);
            $defaults[$particle] = [$first => self::otherValue($fields[$first])];
        }
        $this->siteFile('theme/config/default/styles.yaml', Yaml::dump($saved, 10));
        foreach ($defaults as $particle => $values) {
            if (\in_array($particle, ['button', 'pricing', 'feature', 'icon'], true)) {
                $this->siteFile("theme/config/default/particles/{$particle}.yaml", Yaml::dump($values));
            }
        }
        $this->bootTheme();
        $config = $this->genesis['config'];
        $styles = ParticleStyles::forConfig($config);

        $checked = 0;
        foreach ($sections as $particle => $fields) {
            $names = array_keys($fields);
            $source = \in_array('colorsource', array_keys(ParticleStyles::definitionsOf($config->blueprint(), $particle)), true) ? 'colorsource' : 'stylesource';
            $cases = [
                [],
                [$names[0] => self::otherValue($fields[$names[0]])],
                [end($names) => 0],
                [$names[0] => ''],
                [$names[0] => 'transparent', $source => 'inherit'],
                [$names[0] => 'transparent', $source => 'override'],
                [$source => 'override'],
            ];
            foreach ($cases as $attributes) {
                $joined = $config->getJoined("particles.{$particle}", $attributes);
                $after = $styles->apply($particle, $joined, $attributes);
                unset($after['stylepreset']);
                self::assertSame($this->legacyApply($particle, $joined, $attributes), $after, "{$particle} " . json_encode($attributes));
                $checked++;
            }
        }
        self::assertSame(52 * 7, $checked);
    }

    public function testTheMigrationNormalizesOnlyWhatTheNewFieldsNeed(): void
    {
        $this->bootTheme();
        $migration = new \Genesis\Component\Particle\Migration\ParticleStylesMigration($this->genesis);
        $context = new \Genesis\Component\Particle\Migration\ParticleMigrationContext('default');

        $legacy = ['background' => '#ff0000', 'radius' => 0, 'color' => '', 'bordercolor' => 'transparent', 'stylesource' => 'override', 'class' => 'x'];
        self::assertSame($legacy, $migration->migrate('button', $legacy, $context), 'Style values, zero, empty and transparent are kept as they are.');

        $migrated = $migration->migrate('button', ['stylepreset' => 'Dark Card', 'radius' => 0], $context);
        self::assertSame(['stylepreset' => 'dark-card', 'radius' => 0], $migrated);
        self::assertSame($migrated, $migration->migrate('button', $migrated, $context), 'Idempotent.');
        self::assertSame(['radius' => 0], $migration->migrate('button', ['stylepreset' => ['x'], 'radius' => 0], $context));
        self::assertSame(['stylepreset' => ''], $migration->migrate('button', ['stylepreset' => ''], $context), 'No preset stays no preset.');

        // colorsource: copied only where the blueprint has stylesource and no colorsource.
        self::assertSame(['colorsource' => 'override'], $migration->migrate('advancedprogressbar', ['colorsource' => 'override'], $context));
        self::assertSame(['colorsource' => 'override', 'stylesource' => 'override'], $migration->migrate('button', ['colorsource' => 'override'], $context));
    }

    public function testTheTokensCompileForEveryTheme(): void
    {
        $compiler = new \ScssPhp\ScssPhp\Compiler();
        $compiler->setImportPaths([self::ENGINE . '/scss']);
        $themes = 0;
        foreach (glob(GENESIS_ROOT . '/themes/*/common/blueprints/styles/accent.yaml') ?: [] as $file) {
            $theme = basename(\dirname($file, 4));
            $variables = [];
            // main too: a theme whose main section differs from its page (Apex) must not change the page reference.
            foreach (['accent' => $file, 'base' => \dirname($file) . '/base.yaml', 'main' => \dirname($file) . '/main.yaml'] as $block => $path) {
                foreach ((array) (is_file($path) ? Yaml::parseFile($path)['form']['fields'] ?? [] : []) as $name => $field) {
                    if (\is_array($field) && \is_string($field['default'] ?? null) && preg_match('/^#[0-9a-f]{3,8}$/i', $field['default'])) {
                        $variables["{$block}-{$name}"] = \ScssPhp\ScssPhp\ValueConverter::parseValue($field['default']);
                    }
                }
            }
            $compiler->replaceVariables($variables);
            $css = $compiler->compileString('@import "vendor/bootstrap5/functions"; @import "genesis-core/tokens";')->getCss();
            self::assertMatchesRegularExpression('/--g-color-accent: #[0-9a-f]{6};/', $css, "{$theme}: the theme accent");
            self::assertMatchesRegularExpression('/--g-color-on-accent: #(ffffff|212529);/', $css, $theme);
            self::assertStringContainsString('[data-bs-theme=dark]', $css, $theme);
            // The accent text colour has 4.5:1 on white and on light grey surfaces and pages.
            preg_match('/--g-color-accent-text: (#[0-9a-f]{6});/', $css, $match);
            self::assertGreaterThanOrEqual(4.5, self::contrast($match[1], '#ffffff'), "{$theme}: accent text {$match[1]}");
            self::assertGreaterThanOrEqual(4.5, self::contrast($match[1], '#e4e6e9'), "{$theme}: accent text {$match[1]} on light grey");
            // The page accent text (Minimal, Outlined) has 4.5:1 on the theme's page background.
            // (scssphp writes #ffffff and #000000 as white and black.)
            preg_match('/--g-page-accent-text: (#[0-9a-f]{6}|white|black);/', $css, $match);
            $match[1] = ['white' => '#ffffff', 'black' => '#000000'][$match[1]] ?? $match[1];
            $base = is_file(\dirname($file) . '/base.yaml') ? (array) (Yaml::parseFile(\dirname($file) . '/base.yaml')['form']['fields'] ?? []) : [];
            $page = (string) ($base['background']['default'] ?? '');
            $page = preg_match('/^#[0-9a-f]{6}$/i', $page) ? $page : '#ffffff';
            self::assertGreaterThanOrEqual(4.5, self::contrast($match[1], $page), "{$theme}: page accent text {$match[1]} on {$page}");
            // White text has 4.5:1 on the solid accent (Accent preset); the light accent text on white.
            preg_match('/--g-color-accent-solid: (#[0-9a-f]{6});/', $css, $match);
            self::assertGreaterThanOrEqual(4.5, self::contrast($match[1], '#ffffff'), "{$theme}: solid accent {$match[1]}");
            preg_match('/--g-dark-accent-text: (#[0-9a-f]{6});/', $css, $match);
            self::assertGreaterThanOrEqual(4.5, self::contrast($match[1], '#1c1f24'), "{$theme}: dark accent text {$match[1]}");
            self::assertGreaterThanOrEqual(4.5, self::contrast($match[1], '#2e3238'), "{$theme}: dark accent text {$match[1]} on dark grey");
            $themes++;
        }
        self::assertGreaterThanOrEqual(48, $themes, "Every theme with an accent style.");
    }

    /**
     * ParticleStyles::apply() before the design system (commit 773595843), the reference of
     * testWithoutAPresetEveryParticleResolvesAsBefore().
     *
     * @param array<string, mixed> $values
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    private function legacyApply(string $particle, array $values, array $attributes): array
    {
        $config = $this->genesis['config'];
        $fields = ParticleStyles::fieldsOf($config->blueprint(), $particle);
        if (!$fields) {
            return $values;
        }
        $explicit = ParticleStyles::explicitSource($attributes);
        $source = $explicit ?? ParticleStyles::explicitSource($values) ?? 'inherit';
        if ($source === 'override') {
            return $values;
        }
        $styles = $config->get("styles.particle-{$particle}");
        if (!\is_array($styles)) {
            return $values;
        }
        foreach ($fields as $field) {
            if (!\array_key_exists($field, $styles) || $styles[$field] === null) {
                continue;
            }
            $definition = $config->blueprint()->get("particles.{$particle}.{$field}");
            $default = \is_array($definition) ? ($definition['default'] ?? null) : null;
            $stored = $config->get("particles.{$particle}.{$field}");
            $customized = !(($stored === '' ? null : $stored) === null ? ($default === '' ? null : $default) === null : (string) $stored === (string) $default);
            if ($explicit !== 'inherit' && (\array_key_exists($field, $attributes) || $customized)) {
                continue;
            }
            $values[$field] = $styles[$field];
        }

        return $values;
    }

    /**
     * @param array<string, mixed> $field
     */
    private static function otherValue(array $field): mixed
    {
        return match ($field['type'] ?? '') {
            'input.colorpicker' => '#123456',
            'input.number' => (int) ($field['default'] ?? 0) + 3,
            'select.select' => (string) (array_keys((array) ($field['options'] ?? ['x' => 1]))[1] ?? array_key_first((array) $field['options'])),
            default => 'other',
        };
    }

    private static function contrast(string $a, string $b): float
    {
        $luminance = static function (string $hex): float {
            $channels = array_map(static fn (string $c): float => hexdec($c) / 255, str_split(ltrim($hex, '#'), 2));
            $channels = array_map(static fn (float $c): float => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4, $channels);

            return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
        };
        $l = [$luminance($a), $luminance($b)];

        return (max($l) + 0.05) / (min($l) + 0.05);
    }
    /**
     * @return array<string, array<string, mixed>>
     */
    private static function frameworkPresets(): array
    {
        $presets = [];
        foreach (glob(self::ENGINE . '/particle-styles/presets/*.yaml') ?: [] as $file) {
            $presets[basename($file, '.yaml')] = Yaml::parseFile($file);
        }

        return $presets;
    }

    /**
     * The settings a particle template gets (the particle wrapper's Twig function).
     *
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    private function renderParticle(string $particle, array $attributes): array
    {
        $config = $this->genesis['config'];
        $joined = $config->getJoined("particles.{$particle}", $attributes);
        $template = $this->genesis['theme']->compile('{{ particle_styles(subtype, particle, attributes)|json_encode|raw }}', [
            'subtype' => $particle, 'particle' => $joined, 'attributes' => $attributes,
        ]);

        return json_decode($template, true, 512, JSON_THROW_ON_ERROR);
    }
}
