<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin;

use Genesis\Admin\ParticlePreview;
use Genesis\Tests\Integration\Fields\Support\FormSubmission;
use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;
use Symfony\Component\Yaml\Yaml;

/**
 * The Styles page of the particle design system (docs/architecture/particle-design-system.md, "Styles page"):
 * a sidebar with one panel per style section, the Particle Styles panels (Style Preset of the particle type,
 * key settings, Advanced, live preview) and the preview route.
 */
final class ParticleStylesPageTest extends IntegrationTestCase
{
    use RendersAdmin;
    use DrivesAdmin;

    public function testTheSidebarHasAPanelForEverySection(): void
    {
        $this->nextRequest('default', 'nectarion');
        $html = $this->adminRequest('GET', 'configurations/default/styles')->getContent();
        $form = new FormSubmission($html);
        $xpath = $form->xpath();

        $nav = [];
        foreach ($xpath->query('//a[@data-g-styles-nav]') as $link) {
            $nav[] = $link->getAttribute('data-g-styles-nav');
        }
        $panels = [];
        foreach ($xpath->query('//section[@data-g-styles-panel]') as $panel) {
            $panels[] = $panel->getAttribute('data-g-styles-panel');
        }
        self::assertSame($nav, $panels, 'One panel per sidebar entry, in the same order.');
        self::assertContains('accent', $nav);
        self::assertContains('particle-feature', $nav);
        self::assertLessThan(array_search('particle-feature', $nav, true), array_search('accent', $nav, true), 'Global styles before the Particle Styles.');
        self::assertSame(1, $xpath->query('//section[@data-g-styles-panel][not(@hidden)]')->length, 'One panel shown.');

        // Every section is still in the one form: a save posts what it posted before.
        $pairs = $form->pairs();
        self::assertArrayHasKey('styles[accent][color-1]', $pairs);
        self::assertSame('', $pairs['styles[particle-feature][stylepreset]'] ?? null, 'No preset: Default checked.');
        self::assertArrayHasKey('styles[particle-feature][iconcolor]', $pairs);

        // A Particle Styles panel: preset cards with ids of their own, key settings, Advanced, preview.
        $panel = $xpath->query('//section[@data-g-styles-panel="particle-feature"]')->item(0);
        $radios = $xpath->query('.//input[@type="radio"][@name="styles[particle-feature][stylepreset]"]', $panel);
        self::assertGreaterThan(3, $radios->length);
        $ids = [];
        foreach ($xpath->query('//input[@data-g-style-preset-input]') as $radio) {
            $ids[] = $radio->getAttribute('id');
        }
        self::assertSame(array_unique($ids), $ids, 'Unique ids over all panels.');
        self::assertGreaterThan(0, $xpath->query('.//*[@data-g-style-key="color"]//*[@data-g-style-swatch]', $panel)->length, 'Palette swatches.');
        self::assertGreaterThan(0, $xpath->query('.//*[@data-g-style-key="range"]//input[@data-g-style-range]', $panel)->length, 'Sliders.');
        self::assertSame(1, $xpath->query('.//details[contains(@class, "g-particle-style-advanced")]', $panel)->length);
        self::assertStringContainsString('styles/preview/feature', $xpath->query('.//*[@data-g-preview-url]', $panel)->item(0)->getAttribute('data-g-preview-url'));
        // The frame itself is created by the script on the panel's first preview.
        self::assertSame(1, $xpath->query('.//*[@data-g-preview-slot][@data-title]', $panel)->length);
        self::assertSame(0, $xpath->query('//iframe')->length, 'No iframe in the hidden panels.');
        // Key settings are not repeated in Advanced.
        self::assertSame(1, $xpath->query('//*[@name="styles[particle-feature][iconcolor]"]')->length);
    }

    public function testThePresetOfAParticleTypeIsSavedAndValidated(): void
    {
        $this->nextRequest('default', 'nectarion');
        $this->adminRequest('POST', 'configurations/default/styles', ['styles' => ['particle-feature' => ['stylepreset' => 'card']]]);
        self::assertSame('card', Yaml::parseFile("{$this->site}/theme/config/default/styles.yaml")['particle-feature']['stylepreset']);

        $this->nextRequest('default', 'nectarion');
        $html = $this->adminRequest('GET', 'configurations/default/styles')->getContent();
        self::assertSame('card', (new FormSubmission($html))->pairs()['styles[particle-feature][stylepreset]'] ?? null, 'The saved preset is checked.');

        $this->nextRequest('default', 'nectarion');
        $this->assertAdminError(400, 'POST', 'configurations/default/styles', ['styles' => ['particle-feature' => ['stylepreset' => 'bad value!']]], 'json');
    }

    public function testThePreviewRendersTheParticleWithTheValuesBeingEdited(): void
    {
        $this->nextRequest('default', 'nectarion');
        $html = $this->adminRequest('GET', 'configurations/default/styles/preview/feature')->getContent();
        self::assertStringStartsWith('<!DOCTYPE html>', $html);
        self::assertStringContainsString('g-feature', $html, 'The particle with its sample content.');
        self::assertStringContainsString('Example heading', $html);
        self::assertStringContainsString('genesis-core.css', $html, 'The site stylesheets.');
        self::assertStringNotContainsString('g-style-preset-', $html, 'No preset saved.');
        // Regression: the preview wrapped the particle in the legacy g-grid / g-block size-100 markup, which no
        // page uses any more; it uses the Bootstrap container, row and column of a full-width block.
        self::assertStringContainsString('<div class="container"><div class="row"><div class="col">', $html);
        self::assertDoesNotMatchRegularExpression('/class="[^"]*\\bg-(grid|block)\\b(?!-)/', $html);
        self::assertSame(1, substr_count($html, 'genesis-content g-particle'), 'One particle wrapper.');

        // Posted (unsaved) values: the type's preset and a colour.
        $this->nextRequest('default', 'nectarion');
        $json = $this->adminJson('POST', 'configurations/default/styles/preview/feature', [
            'styles' => ['particle-feature' => ['stylepreset' => 'dark', 'iconcolor' => '#123456']],
            'colormode' => 'dark',
        ]);
        $preview = html_entity_decode($json['html']);
        self::assertStringContainsString('g-style-preset-dark', $preview);
        self::assertStringContainsString('data-bs-theme="dark"', $preview);
        self::assertStringContainsString('#123456', $preview, 'A changed Particle Style wins over the preset.');
        self::assertFileDoesNotExist("{$this->site}/theme/config/default/styles.yaml", 'Nothing saved.');

        // Invalid values are refused; unknown particles are not found.
        $this->nextRequest('default', 'nectarion');
        $this->assertAdminError(400, 'POST', 'configurations/default/styles/preview/feature', ['styles' => ['particle-feature' => ['stylepreset' => 'bad value!']]], 'json');
        $this->nextRequest('default', 'nectarion');
        $this->assertAdminError(404, 'GET', 'configurations/default/styles/preview/no-such-particle');
    }

    public function testSamplesExistForEveryEngineParticleWithParticleStyles(): void
    {
        $this->nextRequest('default', 'nectarion');
        $preview = new ParticlePreview($this->genesis);
        $missing = [];
        foreach (glob(GENESIS_ROOT . '/engines/common/genesis-core/blueprints/styles/particle-*.yaml') ?: [] as $file) {
            $particle = substr(basename($file, '.yaml'), \strlen('particle-'));
            $sample = $preview->sample($particle);
            if (!$sample) {
                $missing[] = $particle;
            }
            foreach (['stylesource', 'stylepreset', 'background', 'color'] as $style) {
                self::assertArrayNotHasKey($style, $sample, "{$particle}: samples hold no style values");
            }
        }
        self::assertSame([], $missing, 'Regenerate with `php bin/showcase samples`.');
    }
}
