<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Admin\Controller\Html\Configurations;

use Genesis\Admin\Events\StylesEvent;
use Genesis\Admin\ParticlePresets;
use Genesis\Admin\ParticlePreview;
use Genesis\Admin\Styles as StyleBlocks;
use Genesis\Admin\Validator;
use Genesis\Component\Admin\HtmlController;
use Genesis\Component\Config\Config;
use Genesis\Component\Response\JsonResponse;
use Genesis\Framework\ParticleStyle\FieldClassifier;
use Genesis\Framework\ParticleStyle\PresetRepository;
use Genesis\Framework\ParticleStyle\PresetResolver;
use Genesis\Framework\ParticleStyles;
use Genesis\Framework\Services\ConfigServiceProvider;
use Genesis\Framework\Theme;
use DazzleSoftware\Toolbox\File\YamlFile;
use DazzleSoftware\Toolbox\ResourceLocator\UniformResourceLocator;

/**
 * Class Styles
 * @package Genesis\Admin\Controller\Html\Configurations
 */
class Styles extends HtmlController
{

    protected array $httpVerbs = [
        'GET' => [
            '/'              => 'index',
            '/blocks'        => 'undefined',
            '/blocks/*'      => 'display',
            '/blocks/*/**'   => 'formfield',
            '/presets'       => 'presets',
            '/presets/export' => 'presetsExport',
            '/preview'       => 'undefined',
            '/preview/*'     => 'preview'
        ],
        'POST' => [
            '/'          => 'save',
            '/presets'   => 'presetsAction',
            '/preview'   => 'undefined',
            '/preview/*' => 'preview',
            '/blocks'    => 'forbidden',
            '/blocks/*'  => 'save',
            '/compile'   => 'compile'
        ],
        'PUT' => [
            '/'         => 'save',
            '/blocks'   => 'forbidden',
            '/blocks/*' => 'save'
        ],
        'PATCH' => [
            '/'         => 'save',
            '/blocks'   => 'forbidden',
            '/blocks/*' => 'save'
        ],
        'DELETE' => [
            '/'         => 'forbidden',
            '/blocks'   => 'forbidden',
            '/blocks/*' => 'reset'
        ]
    ];

    /**
     * @return string
     */
    public function index(): string
    {
        $outline = (string) $this->params['outline'];

        if($outline === 'default') {
            $this->params['overrideable'] = false;
            $this->params['data'] = $this->container['config'];
        } else {
            $this->params['overrideable'] = true;
            $this->params['defaults'] = $this->container['defaults'];
            $this->params['data'] = ConfigServiceProvider::load($this->container, $outline, false, false);
        }

        $this->params['blocks'] = $this->container['styles']->group();
        $this->params['route']  = "configurations.{$outline}.styles";

        return $this->render('@genesis-admin/pages/configurations/styles/styles.html.twig', $this->params);
    }

    /**
     * @param string $id
     * @return string
     */
    public function display(mixed $id): string
    {
        $id = (string) $id;
        $outline = (string) $this->params['outline'];
        $blueprints = $this->container['styles']->getBlueprintForm($id);
        $prefix = 'styles.' . $id;

        if($outline === 'default') {
            $this->params['overrideable'] = false;
            $data = $this->container['config']->get($prefix);
        } else {
            $this->params['overrideable'] = true;
            $this->params['defaults'] = $this->container['defaults']->get($prefix);
            $data = ConfigServiceProvider::load($this->container, $outline, false, false)->get($prefix);
        }
        // reset() shows the defaults: its empty data was overwritten with the saved values.
        $this->params += ['data' => $data];

        $this->params += [
            'block' => $blueprints,
            'id' => $id,
            'parent' => "configurations/{$outline}/styles",
            'route'  => "configurations.{$outline}.styles.{$prefix}",
            'skip' => ['enabled']
        ];

        return $this->render('@genesis-admin/pages/configurations/styles/item.html.twig', $this->params);
    }

    /**
     * @param string $id
     * @return string
     */
    public function formfield(string $id, string ...$pathParts): string
    {
        $path = [$id, ...$pathParts];

        $outline = (string) $this->params['outline'];

        // Load blueprints.
        $blueprints = $this->container['styles']->getBlueprintForm($id);

        list($fields, $path, $value) = $blueprints->resolve(array_slice($path, 1), '/');

        if (!$fields) {
            throw new \RuntimeException('Page Not Found', 404);
        }

        $fields['is_current'] = true;

        // Get the prefix.
        $prefix = "styles.{$id}." . \implode('.', $path);
        if ($value !== null) {
            $parent = $fields;
            $fields = ['fields' => $fields['fields']];
            $prefix .= '.' . $value;
        }
        array_pop($path);

        if($outline === 'default') {
            $this->params['overrideable'] = false;
            $this->params['data'] = $this->container['config']->get($prefix);
        } else {
            $this->params['overrideable'] = true;
            $this->params['defaults'] = $this->container['defaults']->get($prefix);
            $this->params['data'] = ConfigServiceProvider::load($this->container, $outline, false, false)->get($prefix);
        }

        $this->params = [
                'blueprints' => $fields,
                'parent' => $path
                    ? "configurations/{$outline}/styles/blocks/{$id}/" . \implode('/', $path)
                    : "configurations/{$outline}/styles/blocks/{$id}",
                // Like the particle settings field: "configurations.<outline>.styles.blocks.<id>.<field>"
                // (regression: "styles." was added to a prefix that already starts with it).
                'route' => "configurations.{$outline}.styles.blocks." . \substr($prefix, \strlen('styles.'))
            ] + $this->params;

        if (isset($parent['key'])) {
            $this->params['key'] = $parent['key'];
        }

        return $this->render('@genesis-admin/pages/configurations/styles/field.html.twig', $this->params);
    }

    /**
     * @param string $id
     * @return string
     */
    public function reset(string $id): string
    {
        $this->params += [
            'data' => [],
        ];

        return $this->display($id);
    }

    /**
     * The live preview of a particle (Styles page): GET renders it with the saved Particle Styles,
     * POST with the posted ones (styles[particle-<name>], validated, not saved) as {html: document}.
     */
    public function preview(string $particle): JsonResponse|string
    {
        $particle = (string) \preg_replace('/[^a-z0-9_-]/i', '', $particle);
        if ($particle === '' || !isset($this->container['particles']->all()[$particle])) {
            throw new \RuntimeException('Particle not found', 404);
        }
        // "colormode", not "mode": phpBB takes its ACP module mode from GET and POST.
        $mode = (string) ($this->request->post->get('colormode') ?? $this->request->get->get('colormode') ?? 'light');
        $preview = new ParticlePreview($this->container);

        if ($this->method === 'POST') {
            $styles = ParticlePreview::postedStyles($this->request->post->getArray(), $particle);
            if ($styles) {
                $this->validateStyles(["particle-{$particle}" => $styles]);
            }

            return new JsonResponse(['html' => $preview->render($particle, $styles, $mode)]);
        }

        return $preview->render($particle, null, $mode);
    }

    /**
     * @return JsonResponse
     */
    public function compile(): JsonResponse
    {
        // Validate only exists for JSON.
        if (empty($this->params['ajax'])) {
            $this->undefined();
        }

        return $this->compiledResponse($this->compileSettings());
    }

    /**
     * @param string|null $id
     * @return JsonResponse|string
     */
    public function save(?string $id = null): JsonResponse|string
    {
        /** @var Config $config */
        $config = $this->container['config'];

        if ($id) {
            $posted = [$id => $this->request->post->getArray()];
            $data = (array) $config->get('styles');
            $data[$id] = $posted[$id];
        } else {
            $data = $posted = $this->request->post->getArray('styles');
        }

        // Validate the posted blocks first: nothing is saved when a value is invalid.
        $this->validateStyles($posted);

        /** @var UniformResourceLocator $locator */
        $locator = $this->container['locator'];

        // Save layout into custom directory for the current theme.
        $outline = (string) $this->params['outline'];
        $save_dir = $locator->findResource("genesis-config://{$outline}", true, true);
        if (!is_string($save_dir) || $save_dir === '') {
            throw new \RuntimeException('Unable to create the outline configuration folder', 500);
        }
        $filename = "{$save_dir}/styles.yaml";

        $file = YamlFile::instance($filename);
        $file->save($data);
        $file->free();

        if ($outline === 'default') {
            // The page shown after an HTML save reads the configuration loaded before the save.
            $config->set('styles', array_replace_recursive((array) $config->get('styles'), $data));
        }

        // Fire save event.
        $event = new StylesEvent();
        $event->genesis = $this->container;
        $event->theme = $this->container['theme'];
        $event->controller = $this;
        $event->data = $data;
        $this->container->fireEvent('admin.styles.save', $event);

        // Compile CSS.
        $warnings = $this->compileSettings();

        if (empty($this->params['ajax'])) {
            // FIXME: HTML request: Output compiler warnings!!
            return $id ? $this->display($id) : $this->index();
        }

        return $this->compiledResponse($warnings);
    }

    /**
     * The result of compiling the CSS: the compiler warnings by outline, with the title the
     * compiler gave them (__TITLE__) or the default one.
     *
     * @param array $warnings
     * @return JsonResponse
     */
    protected function compiledResponse(array $warnings): JsonResponse
    {
        if ($warnings) {
            $title = $warnings['__TITLE__'] ?? 'CSS Compiled With Warnings';
            unset($warnings['__TITLE__']);
            $this->params += ['warnings' => $warnings];
            return new JsonResponse(
                [
                    'html'    => $this->render('@genesis-admin/layouts/css-warnings.html.twig', $this->params),
                    'warning' => true,
                    'title'   => $title,
                ]
            );
        }

        return new JsonResponse(['html' => 'The CSS was successfully compiled', 'title' => 'CSS Compiled']);
    }

    /**
     * Validates the posted style blocks against their blueprints (the styles form). Fields the
     * outline does not override are not posted: they fall back to the inherited values.
     *
     * @param array $posted
     */
    protected function validateStyles(array $posted): void
    {
        /** @var StyleBlocks $styles */
        $styles = $this->container['styles'];
        $blocks = $styles->all();

        // The base outline's configuration with the blueprint defaults: what an outline inherits,
        // and the stored values of the base outline (the "config" service is not loaded here: the
        // page shown after the save would have the values from before it).
        $inherited = $this->container['defaults'];

        foreach ($posted as $block => $values) {
            // Blocks without a blueprint (removed from the theme) have nothing to validate against.
            if (!is_array($values) || !isset($blocks[$block])) {
                continue;
            }

            $blueprints = $styles->getBlueprintForm((string) $block);
            Validator::validate(
                $blueprints,
                $values,
                (array) $inherited->get("styles.{$block}"),
                sprintf('style "%s"', $blueprints->get('name') ?: $block)
            );
        }
    }

    /**
     * @returns array
     */
    protected function compileSettings(): array
    {
        /** @var Theme $theme */
        $theme = $this->container['theme'];
        $outline = $this->params['outline'];

        if ($outline !== 'default') {
            return $theme->updateCss([$outline => ucfirst($outline)]);
        }

        // Default style changes affect every outline. Compile the active default
        // files immediately, then invalidate derived files so Genesis recompiles
        // each one on demand instead of blocking this request on every outline.
        $warnings = $theme->updateCss(['default' => 'Default']);
        $this->invalidateDerivedCss($theme);

        return $warnings;
    }

    /**
     * Remove compiled files for outlines which inherit from Default.
     *
     * @param Theme $theme
     * @return void
     */
    protected function invalidateDerivedCss(Theme $theme): void
    {
        /** @var UniformResourceLocator $locator */
        $locator = $this->container['locator'];
        // toArray(): an (array) cast of the collection gave its object properties, not the outlines,
        // so the CSS of the other outlines was never invalidated.
        $outlines = $this->container['outlines']->toArray();
        $files = (array) $theme->details()->get('configuration.css.files');
        $compiler = $theme->compiler();

        unset($outlines['default']);

        foreach (array_keys($outlines) as $outline) {
            // Outline ids are array keys: Joomla's numeric ids are ints there.
            $compiler->reset()->setConfiguration((string) $outline);

            foreach ($files as $file) {
                $path = $locator->findResource($compiler->getCssUrl($file));
                if (!$path || !is_file($path)) {
                    continue;
                }

                $map = $path . '.map';
                if (is_file($map)) {
                    @unlink($map);
                }
                @unlink($path);
            }
        }

        clearstatcache();
    }
    /**
     * Particle Presets: the presets of the outline, which particles support them, and the forms
     * to create, change, duplicate, rename, delete, reset, import and export them
     * (Genesis\Admin\ParticlePresets, docs/architecture/particle-design-system.md).
     *
     * @param array<string, mixed> $message
     */
    public function presets(array $message = []): string
    {
        $outline = (string) $this->params['outline'];
        $manager = new ParticlePresets($this->container, $outline);
        $repository = $manager->repository();
        $inherited = $manager->inherited();
        $own = $manager->own();

        // Which particles support each preset (theme particles included).
        $resolver = new PresetResolver(new FieldClassifier(PresetRepository::loadSchema($this->container['locator'])));
        $schema = $this->container['blueprints'];
        $particles = [];
        foreach ($this->container['particles']->all() as $type => $particle) {
            $definitions = ParticleStyles::definitionsOf($schema, (string) $type);
            if ($definitions) {
                $particles[(string) $type] = ['name' => (string) ($particle['name'] ?? $type), 'definitions' => $definitions];
            }
        }
        $support = [];
        foreach ($repository->all() as $id => $preset) {
            $support[$id] = [];
            foreach ($particles as $type => $particle) {
                if ($resolver->supports($preset, $type, $particle['definitions'])) {
                    $support[$id][$type] = $particle['name'];
                }
            }
            asort($support[$id]);
        }

        $this->params += [
            'presets' => $repository->all(),
            'support' => $support,
            'own' => $own,
            'inheritedIds' => array_keys($inherited->all()),
            'hidden' => array_keys(array_filter($own, static fn (array $entry): bool => !empty($entry['deleted']))),
            'roles' => array_merge(FieldClassifier::COLOR_ROLES, FieldClassifier::VALUE_ROLES),
            'message' => $message,
            'route' => "configurations.{$outline}.styles.presets",
        ];

        return $this->render('@genesis-admin/pages/configurations/styles/presets.html.twig', $this->params);
    }

    /**
     * The presets of the outline as YAML (a page with the text and a download link).
     */
    public function presetsExport(): string
    {
        $outline = (string) $this->params['outline'];
        $raw = $this->request->get->get('id');
        $ids = array_values(array_filter(array_map('strval', \is_array($raw) ? $raw : ($raw !== null && $raw !== '' ? [$raw] : []))));
        $this->params += [
            'yaml' => (new ParticlePresets($this->container, $outline))->export($ids),
            'filename' => "particle-presets-{$outline}.yaml",
        ];

        return $this->render('@genesis-admin/pages/configurations/styles/presets-export.html.twig', $this->params);
    }

    /**
     * The preset forms: `action` is save, duplicate, rename, delete, reset or import.
     */
    public function presetsAction(): string
    {
        $outline = (string) $this->params['outline'];
        $manager = new ParticlePresets($this->container, $outline);
        $post = $this->request->post;
        $action = (string) $post->get('action');
        $id = (string) $post->get('id', '');

        try {
            switch ($action) {
                case 'save':
                    $id = $manager->save($id, (array) $post->getArray('preset'));
                    $message = ['type' => 'success', 'text' => "Preset \"{$id}\" saved."];
                    break;
                case 'duplicate':
                    $id = $manager->duplicate($id, (string) $post->get('new_id', ''), (string) $post->get('title', ''));
                    $message = ['type' => 'success', 'text' => "Preset \"{$id}\" created."];
                    break;
                case 'rename':
                    $manager->rename($id, (string) $post->get('title', ''));
                    $message = ['type' => 'success', 'text' => "Preset \"{$id}\" renamed."];
                    break;
                case 'delete':
                    $manager->delete($id);
                    $message = ['type' => 'success', 'text' => "Preset \"{$id}\" deleted in this outline."];
                    break;
                case 'reset':
                    $manager->reset($id);
                    $message = ['type' => 'success', 'text' => "Preset \"{$id}\" reset to the inherited definition."];
                    break;
                case 'import':
                    $result = $manager->import((string) $post->get('source', ''), (bool) $post->get('overwrite', false));
                    $message = ['type' => $result['imported'] ? 'success' : 'warning', 'text' => sprintf(
                        'Imported: %s. Skipped: %s.',
                        $result['imported'] ? \implode(', ', $result['imported']) : 'none',
                        $result['skipped'] ? \implode(', ', $result['skipped']) . ' (existing, or invalid)' : 'none'
                    )];
                    break;
                default:
                    throw new \RuntimeException('Unknown preset action.', 400);
            }
        } catch (\RuntimeException $e) {
            $message = ['type' => 'error', 'text' => $e->getMessage()];
        }

        $this->firePresetsEvent($outline);

        return $this->presets($message);
    }

    /**
     * Rendered particles use the presets: cached particle HTML is keyed by the resolved values
     * (ThemeTrait::getContent()), so no cache needs clearing. Listeners may react to the change.
     */
    protected function firePresetsEvent(string $outline): void
    {
        $event = new StylesEvent();
        $event->genesis = $this->container;
        $event->theme = $this->container['theme'];
        $event->controller = $this;
        $event->data = ['outline' => $outline];
        $this->container->fireEvent('admin.particle_presets.save', $event);
    }
}
