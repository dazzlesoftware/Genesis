<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles;

use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Newsletter and Mailchimp particles of 37 themes: the email field's only label was hidden with display:none, so the
 * field had no accessible name, none at all with an empty placeholder (particle showcase, axe label). The field is
 * named by the placeholder setting, else "Email address".
 *
 * @group theme-particles
 */
final class ThemeNewsletterInputLabelTest extends IntegrationTestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function templates(): iterable
    {
        foreach (['newsletter', 'mailchimp'] as $particle) {
            foreach (glob(GENESIS_ROOT . "/themes/*/common/particles/{$particle}.html.twig") ?: [] as $file) {
                if (str_contains((string) file_get_contents($file), 'type="email"')) {
                    yield basename(\dirname($file, 3)) . "/{$particle}" => [basename(\dirname($file, 3)), $particle];
                }
            }
        }
    }

    public function testTheThemesHaveTheParticles(): void
    {
        self::assertGreaterThanOrEqual(30, iterator_count(self::templates()));
    }

    /**
     * @dataProvider templates
     */
    public function testEmailFieldIsNamed(string $theme, string $particle): void
    {
        $renderer = $this->bootTheme('default', $theme);
        foreach (['' => 'Email address', 'Your <b>email</b>' => 'Your email'] as $placeholder => $name) {
            $html = $renderer->getContent([
                'type' => 'particle',
                'subtype' => $particle,
                'id' => "{$particle}-1",
                'attributes' => ['enabled' => true, 'inputboxtext' => $placeholder, 'buttontext' => 'Join'],
            ], ['content' => ''])->toString();

            $document = new \DOMDocument();
            libxml_use_internal_errors(true);
            $document->loadHTML('<?xml encoding="utf-8"?>' . $html);
            libxml_clear_errors();
            $inputs = (new \DOMXPath($document))->query('//input[@type="email"]');
            self::assertNotFalse($inputs);
            self::assertGreaterThan(0, $inputs->length, 'The email field is rendered.');
            foreach ($inputs as $input) {
                \assert($input instanceof \DOMElement);
                self::assertSame($name, $input->getAttribute('aria-label'));
            }
        }
    }
}
