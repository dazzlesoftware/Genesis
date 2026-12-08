<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin;

use Genesis\Admin\ParticlePresets;
use Genesis\Admin\Particles;
use Genesis\Framework\ParticleStyles;
use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;
use Symfony\Component\Yaml\Yaml;

/**
 * The particle design system in the administration (docs/architecture/particle-design-system.md):
 * the Style Preset field, the particle forms grouped into Content, Layout, Behavior, Appearance
 * and Advanced Style Overrides, and the Particle Presets page (create, duplicate, rename, delete,
 * reset, import, export) writing config/<outline>/particle-presets.yaml.
 */
final class ParticleDesignAdminTest extends IntegrationTestCase
{
    use RendersAdmin;
    use DrivesAdmin;

    public function testTheStylePresetFieldListsTheSupportedPresets(): void
    {
        $this->nextRequest();
        $form = (new Particles($this->genesis))->getBlueprintForm('button');
        $field = $form->get('form/fields/stylepreset', null, '/');
        self::assertIsArray($field);
        self::assertSame(['', 'minimal', 'outlined'], array_map('strval', array_keys($field['options'])));
        self::assertSame('appearance', $field['section']);
        $names = array_keys((array) $form->get('form/fields', null, '/'));
        self::assertSame(array_search('stylesource', $names, true) + 1, array_search('stylepreset', $names, true), 'After the Style Source.');

        // Sections and categories of the other fields.
        self::assertSame('content', $form->get('form/fields/text/section', null, '/'));
        self::assertSame('layout', $form->get('form/fields/alignment/section', null, '/'));
        self::assertSame('style', $form->get('form/fields/background/section', null, '/'));
        self::assertSame('backgrounds', $form->get('form/fields/background/style_category', null, '/'));

        // Particles without style fields get no field.
        self::assertNull((new Particles($this->genesis))->getBlueprintForm('analytics')->get('form/fields/stylepreset', null, '/'));
    }

    public function testAStoredPresetOfAnyNameStaysValid(): void
    {
        $this->nextRequest();
        $json = $this->adminJson('POST', 'configurations/default/layout/particles/button/validate', [
            'particles' => ['button' => ['stylepreset' => 'removed-preset']],
        ]);
        self::assertTrue($json['success']);
        self::assertSame('removed-preset', $json['data']['options']['stylepreset']);

        $this->nextRequest();
        $this->assertAdminError(400, 'POST', 'configurations/default/layout/particles/button/validate', [
            'particles' => ['button' => ['stylepreset' => 'bad value!']],
        ], 'json');
    }

    public function testTheParticleFormsAreGrouped(): void
    {
        $this->nextRequest('default', 'nectarion');
        $html = $this->adminRequest('POST', 'configurations/default/layout/particle/button-1234', ['subtype' => 'button', 'options' => ['particle' => ['background' => '#ff0000']]])->getContent();
        foreach (['content', 'layout', 'behavior', 'appearance', 'style'] as $section) {
            self::assertStringContainsString('data-g-particle-section="' . $section . '"', $html, $section);
        }
        self::assertMatchesRegularExpression('/<details class="g-particle-section g-particle-section-content"[^>]*\sopen/', $html, 'Content is open.');
        self::assertStringContainsString('particles[button][stylepreset]', $html);
        self::assertStringContainsString('data-g-style-category="colors"', $html);
        self::assertStringContainsString('data-g-style-category="typography"', $html);

        // The Particle Defaults page uses the same groups.
        $this->nextRequest();
        $html = $this->adminRequest('GET', 'configurations/default/settings/particles/button')->getContent();
        self::assertStringContainsString('data-g-particle-section="style"', $html);
        self::assertStringContainsString('particle[stylepreset]', $html);

        // A particle whose fields are all content is not grouped.
        $this->nextRequest();
        $html = $this->adminRequest('GET', 'configurations/default/settings/particles/analytics')->getContent();
        self::assertStringNotContainsString('data-g-particle-section', $html);
    }

    public function testThePresetsPageAndItsActions(): void
    {
        $this->nextRequest();
        $html = $this->adminRequest('GET', 'configurations/default/styles')->getContent();
        self::assertStringContainsString('data-g-particle-presets', $html, 'The Styles page links to the presets.');

        $this->nextRequest();
        $html = $this->adminRequest('GET', 'configurations/default/styles/presets')->getContent();
        foreach (['minimal', 'accent', 'outlined', 'card', 'elevated', 'light', 'dark'] as $id) {
            self::assertStringContainsString('data-g-preset="' . $id . '"', $html, $id);
        }
        self::assertStringContainsString('Button', $html, 'Supported particles are listed.');

        // Create.
        $html = $this->post('save', ['id' => 'Brand Card', 'preset' => ['title' => 'Brand Card', 'requires' => 'surface', 'roles' => ['surface' => '#102030', 'text' => '#ffffff', 'radius' => '0', 'border' => '']]]);
        self::assertStringContainsString('data-g-presets-message="success"', $html);
        self::assertStringContainsString('data-g-preset="brand-card"', $html);
        $own = $this->ownPresets();
        self::assertSame(['title' => 'Brand Card', 'requires' => ['surface'], 'roles' => ['surface' => '#102030', 'text' => '#ffffff', 'radius' => 0]], $own['brand-card'], 'Zero kept, empty dropped.');

        // Invalid values are refused and nothing is written.
        $html = $this->post('save', ['id' => 'bad', 'preset' => ['roles' => ['surface' => 'url(javascript:x)']]]);
        self::assertStringContainsString('data-g-presets-message="error"', $html);
        self::assertArrayNotHasKey('bad', $this->ownPresets());

        // Duplicate, rename.
        $this->post('duplicate', ['id' => 'brand-card', 'new_id' => 'brand-card-2']);
        self::assertSame('Brand Card (Copy)', $this->ownPresets()['brand-card-2']['title']);
        $this->post('rename', ['id' => 'brand-card-2', 'title' => 'Second']);
        self::assertSame('Second', $this->ownPresets()['brand-card-2']['title']);
        $html = $this->post('duplicate', ['id' => 'brand-card', 'new_id' => 'card']);
        self::assertStringContainsString('data-g-presets-message="error"', $html, 'An existing id is not replaced.');

        // Rename and reset a framework preset.
        $this->post('rename', ['id' => 'card', 'title' => 'Our Card']);
        self::assertSame(['title' => 'Our Card'], $this->ownPresets()['card']);
        $this->nextRequest();
        self::assertSame('Our Card', ParticleStyles::forConfig($this->genesis['config'])->presets()->get('card')->title());
        $this->post('reset', ['id' => 'card']);
        self::assertArrayNotHasKey('card', $this->ownPresets());

        // Delete: own presets are removed, inherited ones hidden.
        $this->post('delete', ['id' => 'brand-card-2']);
        self::assertArrayNotHasKey('brand-card-2', $this->ownPresets());
        $this->post('delete', ['id' => 'dark']);
        self::assertSame(['deleted' => true], $this->ownPresets()['dark']);
        $this->nextRequest();
        self::assertFalse(ParticleStyles::forConfig($this->genesis['config'])->presets()->has('dark'));
        self::assertNull((new Particles($this->genesis))->getBlueprintForm('pricing')->get('form/fields/stylepreset/options/dark', null, '/'), 'No longer offered.');
        $this->post('reset', ['id' => 'dark']);
        self::assertArrayNotHasKey('dark', $this->ownPresets());

        // Export and import.
        $this->nextRequest();
        $export = $this->adminRequest('GET', 'configurations/default/styles/presets/export')->getContent();
        self::assertStringContainsString('brand-card:', html_entity_decode($export));
        $yaml = (new ParticlePresets($this->genesis, 'default'))->export(['brand-card']);
        $this->post('delete', ['id' => 'brand-card']);
        $html = $this->post('import', ['source' => $yaml]);
        self::assertStringContainsString('Imported: brand-card.', $html);
        self::assertSame('#102030', $this->ownPresets()['brand-card']['roles']['surface']);
        $html = $this->post('import', ['source' => str_replace('#102030', '#000000', $yaml)]);
        self::assertStringContainsString('Skipped: brand-card', $html, 'Existing presets are kept.');
        self::assertSame('#102030', $this->ownPresets()['brand-card']['roles']['surface']);
        $this->post('import', ['source' => str_replace('#102030', '#000000', $yaml), 'overwrite' => '1']);
        self::assertSame('#000000', $this->ownPresets()['brand-card']['roles']['surface']);

        // The particle renders with the user preset.
        $this->nextRequest();
        $html = html_entity_decode($this->genesis['theme']->getContent(['type' => 'particle', 'subtype' => 'pricing', 'id' => 'p', 'attributes' => ['stylepreset' => 'brand-card']])->toString());
        self::assertStringContainsString('--gpricing-bg:#000000;', $html);
        self::assertStringContainsString('--gpricing-radius:0px;', $html, 'Zero radius is a value.');
        self::assertStringContainsString('g-style-preset-brand-card', $html);
    }

    public function testOutlinePresetsOverrideTheBaseOutline(): void
    {
        $this->siteFile('theme/config/default/particle-presets.yaml', Yaml::dump(['mine' => ['title' => 'Mine', 'requires' => ['surface'], 'roles' => ['surface' => '#111111']]]));
        $this->siteFile('theme/config/blog/index.yaml', Yaml::dump(['name' => 'blog', 'preset' => ['name' => 'default']]));
        $this->nextRequest('blog');

        $manager = new ParticlePresets($this->genesis, 'blog');
        self::assertTrue($manager->inherited()->has('mine'));
        $manager->delete('mine');
        self::assertSame(['mine' => ['deleted' => true]], $manager->own(), 'Inherited from the base outline: hidden here only.');
        $manager->reset('mine');
        self::assertSame([], $manager->own());
        self::assertSame([], (array) Yaml::parseFile($this->site . '/theme/config/blog/particle-presets.yaml'), 'Nothing left.');
    }

    /**
     * @param array<string, mixed> $data
     */
    private function post(string $action, array $data): string
    {
        $this->nextRequest();

        return $this->adminRequest('POST', 'configurations/default/styles/presets', ['action' => $action] + $data)->getContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function ownPresets(): array
    {
        $file = $this->site . '/theme/config/default/particle-presets.yaml';

        return is_file($file) ? (array) Yaml::parseFile($file) : [];
    }
}
