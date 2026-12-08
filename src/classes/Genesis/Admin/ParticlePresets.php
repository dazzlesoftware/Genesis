<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Admin;

use Genesis\Framework\Genesis;
use Genesis\Framework\ParticleStyle\Preset;
use Genesis\Framework\ParticleStyle\PresetRepository;
use DazzleSoftware\Toolbox\File\YamlFile;
use DazzleSoftware\Toolbox\ResourceLocator\UniformResourceLocator;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * The particle style presets of an outline in the administration (Styles page, "Particle
 * Presets"): what the outline sees (framework, theme, base outline and its own presets) and the
 * changes to its own file, config/<outline>/particle-presets.yaml.
 *
 * Every change is written to the edited outline only:
 *   save       creates a preset or stores the outline's version of an inherited one
 *   duplicate  a new preset with the definition of another one
 *   rename     a new title (the id stays: particles refer to presets by id)
 *   delete     removes the outline's own preset; an inherited preset is hidden (`deleted: true`)
 *   reset      removes the outline's entry: the inherited definition applies again
 *   import     adds presets from YAML; existing presets of the outline are kept unless asked
 * See docs/architecture/particle-design-system.md.
 */
class ParticlePresets
{
    public function __construct(protected Genesis $container, protected string $outline)
    {
    }

    /**
     * The presets the outline uses (all layers). The outline files are read as they are now, not
     * from the compiled configuration (which notices changes by modification time, in seconds).
     */
    public function repository(): PresetRepository
    {
        return $this->layers(self::mergeUser($this->baseUser(), $this->own()));
    }

    /**
     * The presets the outline inherits (all layers but its own file).
     */
    public function inherited(): PresetRepository
    {
        return $this->layers($this->baseUser());
    }

    /**
     * The outline's own entries (its file).
     *
     * @return array<string, array<string, mixed>>
     */
    public function own(): array
    {
        return $this->read($this->outline);
    }

    /**
     * @param array<string, array<string, mixed>> $user
     */
    protected function layers(array $user): PresetRepository
    {
        $repository = PresetRepository::load($this->locator(), null);
        $framework = $theme = [];
        foreach ($repository->all() as $id => $preset) {
            if ($preset->source === Preset::SOURCE_FRAMEWORK) {
                $framework[$id] = $preset->definition;
            } else {
                $theme[$id] = $preset->definition;
            }
        }

        return new PresetRepository($framework, $theme, $user);
    }

    /**
     * The user presets of the base outline (none for the base outline itself).
     *
     * @return array<string, array<string, mixed>>
     */
    protected function baseUser(): array
    {
        return $this->outline !== 'default' ? $this->read('default') : [];
    }

    /**
     * An outline's entries over the base outline's (as the configuration merges them).
     *
     * @param array<string, array<string, mixed>> $base
     * @param array<string, array<string, mixed>> $own
     * @return array<string, array<string, mixed>>
     */
    protected static function mergeUser(array $base, array $own): array
    {
        foreach ($own as $id => $entry) {
            $base[$id] = !empty($entry['deleted']) || !isset($base[$id]) || !empty($base[$id]['deleted'])
                ? $entry
                : array_replace_recursive($base[$id], $entry);
        }

        return $base;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function read(string $outline): array
    {
        $dir = $this->locator()->findResource("genesis-config://{$outline}", true, false);
        $file = \is_string($dir) && $dir !== '' ? $dir . '/' . PresetRepository::CONFIG_KEY . '.yaml' : null;
        if (!$file || !is_file($file)) {
            return [];
        }
        $content = Yaml::parse((string) file_get_contents($file));

        return \is_array($content) ? array_filter($content, 'is_array') : [];
    }
    /**
     * Creates or updates a preset of the outline.
     *
     * @param array<string, mixed> $definition
     * @return string the id
     */
    public function save(string $id, array $definition): string
    {
        $id = PresetRepository::normalizeId($id);
        if ($id === '') {
            throw new \RuntimeException('A preset needs an id (letters, digits, "-" or "_").', 400);
        }
        $definition = self::clean($definition);
        $errors = PresetRepository::validate($definition);
        if ($errors) {
            throw new \RuntimeException('Invalid preset: ' . \implode(' ', $errors), 400);
        }

        $own = $this->own();
        $own[$id] = $definition;
        $this->write($own);

        return $id;
    }

    public function duplicate(string $id, string $newId, ?string $title = null): string
    {
        $preset = $this->repository()->get($id);
        if (!$preset) {
            throw new \RuntimeException("Preset \"{$id}\" not found.", 404);
        }
        $newId = PresetRepository::normalizeId($newId !== '' ? $newId : $id . '-copy');
        if ($this->repository()->has($newId)) {
            throw new \RuntimeException("A preset \"{$newId}\" exists already.", 400);
        }
        $definition = $preset->definition;
        $definition['title'] = $title !== null && $title !== '' ? $title : $preset->title() . ' (Copy)';

        return $this->save($newId, $definition);
    }

    public function rename(string $id, string $title): void
    {
        $preset = $this->repository()->get($id);
        if (!$preset) {
            throw new \RuntimeException("Preset \"{$id}\" not found.", 404);
        }
        $own = $this->own();
        $own[$preset->id] = ['title' => strip_tags($title)] + ($own[$preset->id] ?? []);
        unset($own[$preset->id]['deleted']);
        $this->write($own);
    }

    public function delete(string $id): void
    {
        $id = PresetRepository::normalizeId($id);
        $own = $this->own();
        unset($own[$id]);
        if ($this->inherited()->has($id)) {
            $own[$id] = ['deleted' => true];
        }
        $this->write($own);
    }

    public function reset(string $id): void
    {
        $own = $this->own();
        unset($own[PresetRepository::normalizeId($id)]);
        $this->write($own);
    }

    /**
     * Imports presets (YAML or JSON: id => definition, or one definition with an `id`).
     *
     * @return array{imported: string[], skipped: string[]}
     */
    public function import(string $source, bool $overwrite = false): array
    {
        try {
            $data = Yaml::parse($source);
        } catch (ParseException $e) {
            throw new \RuntimeException('The import is not valid YAML or JSON: ' . $e->getMessage(), 400);
        }
        if (!\is_array($data)) {
            throw new \RuntimeException('Nothing to import.', 400);
        }
        if (isset($data['presets']) && \is_array($data['presets'])) {
            $data = $data['presets'];
        } elseif (isset($data['id']) && \is_string($data['id'])) {
            $data = [$data['id'] => array_diff_key($data, ['id' => true])];
        }

        $own = $this->own();
        $result = ['imported' => [], 'skipped' => []];
        $valid = [];
        foreach ($data as $id => $definition) {
            $id = PresetRepository::normalizeId((string) $id);
            if ($id === '' || !\is_array($definition)) {
                $result['skipped'][] = (string) $id;
                continue;
            }
            $definition = self::clean($definition);
            if (PresetRepository::validate($definition)) {
                $result['skipped'][] = $id;
                continue;
            }
            if (isset($own[$id]) && !$overwrite) {
                $result['skipped'][] = $id;
                continue;
            }
            $valid[$id] = $definition;
            $result['imported'][] = $id;
        }
        if ($valid) {
            $this->write(array_replace($own, $valid));
        }

        return $result;
    }

    /**
     * The presets as YAML: the given ones, or every preset the outline uses.
     *
     * @param string[] $ids
     */
    public function export(array $ids = []): string
    {
        $presets = [];
        foreach ($this->repository()->all() as $id => $preset) {
            if (!$ids || \in_array($id, $ids, true)) {
                $presets[$id] = $preset->definition;
            }
        }

        return "# Genesis particle style presets\n" . Yaml::dump(['presets' => $presets], 6, 2);
    }

    /**
     * A definition as posted by the preset form or imported: unknown keys and empty values
     * removed, numbers as numbers.
     *
     * @param array<string, mixed> $definition
     * @return array<string, mixed>
     */
    public static function clean(array $definition): array
    {
        $clean = [];
        foreach (['title', 'description', 'appearance'] as $key) {
            if (isset($definition[$key]) && is_scalar($definition[$key]) && \trim((string) $definition[$key]) !== '') {
                $clean[$key] = \trim((string) $definition[$key]);
            }
        }
        if (isset($definition['order']) && \is_numeric($definition['order'])) {
            $clean['order'] = (int) $definition['order'];
        }
        if (isset($definition['requires'])) {
            $requires = \is_array($definition['requires']) ? $definition['requires'] : explode(',', (string) $definition['requires']);
            $requires = array_values(array_filter(array_map(static fn ($role): string => \trim((string) $role), $requires)));
            if ($requires) {
                $clean['requires'] = $requires;
            }
        }
        foreach ((array) ($definition['roles'] ?? []) as $role => $value) {
            if (is_scalar($value) && \trim((string) $value) !== '') {
                $clean['roles'][(string) $role] = \is_numeric($value) && !\is_string($value) ? $value : (\is_numeric(\trim((string) $value)) ? 0 + \trim((string) $value) : \trim((string) $value));
            }
        }
        $particles = $definition['particles'] ?? [];
        if (\is_string($particles) && \trim($particles) !== '') {
            try {
                $particles = Yaml::parse($particles);
            } catch (ParseException $e) {
                throw new \RuntimeException('Particle values are not valid YAML: ' . $e->getMessage(), 400);
            }
        }
        if (\is_array($particles) && $particles) {
            $clean['particles'] = $particles;
        }
        if (!empty($definition['deleted'])) {
            $clean['deleted'] = true;
        }

        return $clean;
    }

    /**
     * @param array<string, array<string, mixed>> $presets
     */
    protected function write(array $presets): void
    {
        $file = $this->file(true);
        if (!$file) {
            throw new \RuntimeException('Unable to create the outline configuration folder', 500);
        }
        clearstatcache(true, $file);
        $previous = is_file($file) ? (int) filemtime($file) : null;
        // An outline without presets keeps an empty file: removing and creating it again within a
        // second could leave the compiled configuration of the removed file in use.
        ksort($presets);
        $yaml = YamlFile::instance($file);
        $yaml->save($presets);
        $yaml->free();

        // The compiled configuration notices changes by modification time (seconds): a second
        // change within the same second must still be seen by the next page.
        clearstatcache(true, $file);
        if ($previous !== null && is_file($file) && (int) filemtime($file) <= $previous) {
            touch($file, $previous + 1);
            clearstatcache(true, $file);
        }
    }

    protected function file(bool $create): ?string
    {
        $dir = $this->locator()->findResource("genesis-config://{$this->outline}", true, $create);

        return \is_string($dir) && $dir !== '' ? $dir . '/' . PresetRepository::CONFIG_KEY . '.yaml' : null;
    }

    protected function locator(): UniformResourceLocator
    {
        return $this->container['locator'];
    }
}
