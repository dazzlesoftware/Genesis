<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Framework\ParticleStyle;

/**
 * Classifies the fields of a particle blueprint by responsibility (docs/architecture/particle-design-system.md):
 *
 *   section   content | layout | behavior | appearance | style
 *             ("appearance": the controls that choose a look, such as Style Source, Style Preset and
 *             CSS classes; "style": the presentation values themselves, shown under
 *             "Advanced Style Overrides")
 *   category  for style fields: colors | backgrounds | typography | icons | images | borders |
 *             spacing | effects | states | general
 *   role      the semantic part a style value plays (surface, text, fill, radius...), used by the
 *             style presets: one preset definition applies to every particle through roles.
 *
 * Every particle gets a classification without any change to its blueprint, so third-party and
 * theme particles are covered. Explicit values win, in this order:
 *   1. the field definition itself: `section:`, `style_category:`, `style_role:`;
 *   2. the particle styles schema (particle-styles/schema.yaml of the engine and the theme):
 *      `particles.<type>.<field>: {section, category, role}` or the short form `<field>: <role>`;
 *   3. the name and type rules below.
 * The rules are deterministic: the same field always gets the same classification.
 */
final class FieldClassifier
{
    public const SECTIONS = ['content', 'layout', 'behavior', 'appearance', 'style'];

    public const CATEGORIES = ['colors', 'backgrounds', 'typography', 'icons', 'images', 'borders', 'spacing', 'effects', 'states', 'general'];

    /** Colour roles presets may assign (others, such as brand colours, are never changed by a preset). */
    public const COLOR_ROLES = [
        'surface', 'surface-hover', 'text', 'heading', 'muted', 'border', 'border-hover',
        'fill', 'fill-hover', 'fill-border', 'fill-border-hover', 'on-fill', 'on-fill-hover',
        'accent-text', 'accent-text-hover', 'icon', 'icon-hover', 'icon-surface', 'icon-surface-hover',
        'overlay', 'track', 'brand', 'other',
    ];

    /** Roles of values that are not colours. */
    public const VALUE_ROLES = ['radius', 'border-width', 'padding', 'shadow', 'color-mode'];

    /** Fields that choose a look rather than hold one. */
    private const APPEARANCE_FIELDS = ['stylesource', 'colorsource', 'stylepreset', 'class', 'classes', 'cssclass', 'extra_class'];

    private const CONTENT_TYPES = ['input.icon', 'input.imagepicker', 'input.filepicker', 'input.image', 'input.file', 'input.editor', 'textarea.textarea', 'editor.codemirror', 'input.date', 'input.datetime', 'input.datetime-local', 'input.email', 'input.url'];

    /** Name endings of presentation values. */
    private const STYLE_PATTERN = '/(colou?r|background|bg|font|fontsize|fontweight|weight|size|radius|rounded|border|borderwidth|borderstyle|shadow|padding|margin(top|bottom|left|right)?|opacity|overlay|gradient|letterspacing|lineheight|spacing|gap|shape|style|appearance|thickness|blur|filter|tint|variant)$/';

    /** Names of functional settings. */
    private const BEHAVIOR_PATTERN = '/(autoplay|loop|speed|delay|interval|duration|pause|arrows?$|dots$|pagination|bullets$|indicators$|navigation|^nav$|filter(ing|s)?$|sort|orderby|ordering|limit|offset|total$|count$|trigger$|effect|animation|animated|transition|scroll|lazy|zoom|lightbox|drag|swipe|fitbounds|target$|nofollow|download|ripple|marquee|mode$|toggle|collapse|expand|keyboard|mousewheel|grabcursor|centered|free|fade|easing|threshold|once$|repeat|start$|cache|autoheight|controls|muted$|playsinline|preload|clickable)/';

    /** Names of structural settings. */
    private const LAYOUT_PATTERN = '/(layout|columns?|cols|columns_(mobile|tablet)|alignment|align$|position|placement|direction|order$|width|height|ratio|grid|fullwidth|visibility|visible|^show|^hide|sticky|unit$|perview|slidesper|breakpoint|orientation|stack|wrap$)/';

    /** @var array<string, array<string, array{section?: string, category?: string, role?: string}>> */
    private array $schema;

    /**
     * @param array<string, mixed> $schema the merged particle styles schema (its "particles" key)
     */
    public function __construct(array $schema = [])
    {
        $this->schema = [];
        foreach ((array) ($schema['particles'] ?? []) as $particle => $fields) {
            foreach ((array) $fields as $field => $value) {
                $this->schema[(string) $particle][(string) $field] = \is_array($value) ? $value : ['role' => (string) $value];
            }
        }
    }

    /**
     * @param string $particle the particle type
     * @param string $name the field name
     * @param array<string, mixed> $field the field definition
     * @return array{section: string, category: string|null, role: string|null}
     */
    public function classify(string $particle, string $name, array $field): array
    {
        $explicit = $this->schema[$particle][$name] ?? [];
        $type = (string) ($field['type'] ?? '');
        $key = \strtolower($name);

        $section = $field['section'] ?? $explicit['section'] ?? $this->section($key, $type);
        if (!\in_array($section, self::SECTIONS, true)) {
            $section = $this->section($key, $type);
        }

        $category = null;
        $role = null;
        if ($section === 'style') {
            $category = $field['style_category'] ?? $explicit['category'] ?? $this->category($key, $type);
            $role = $field['style_role'] ?? $explicit['role'] ?? $this->role($key, $type, $field);
        } elseif (isset($field['style_role']) || isset($explicit['role'])) {
            // A layout or behavior field may still take part in presets (e.g. a colour mode select).
            $role = $field['style_role'] ?? $explicit['role'];
        }

        return ['section' => (string) $section, 'category' => $category !== null ? (string) $category : null, 'role' => $role !== null && $role !== '' ? (string) $role : null];
    }

    /**
     * Classifies every top-level field of a particle form.
     *
     * @param array<string, mixed> $fields
     * @return array<string, array{section: string, category: string|null, role: string|null}>
     */
    public function classifyFields(string $particle, array $fields): array
    {
        $result = [];
        $pendingSeparators = [];
        foreach ($fields as $name => $field) {
            if (!\is_array($field)) {
                continue;
            }
            $name = \ltrim((string) $name, '.');
            $type = (string) ($field['type'] ?? '');
            // Separators and notes head the fields that follow them: they take their section.
            if (\str_starts_with($type, 'separator.') && !isset($field['section'])) {
                $pendingSeparators[] = $name;
                continue;
            }
            $result[$name] = $this->classify($particle, $name, $field);
            foreach ($pendingSeparators as $separator) {
                $result[$separator] = ['section' => $result[$name]['section'], 'category' => $result[$name]['category'], 'role' => null];
            }
            $pendingSeparators = [];
        }
        foreach ($pendingSeparators as $separator) {
            $result[$separator] = ['section' => 'content', 'category' => null, 'role' => null];
        }

        return $result;
    }

    private function section(string $name, string $type): string
    {
        if (\in_array($name, self::APPEARANCE_FIELDS, true)) {
            return 'appearance';
        }
        if ($name === 'enabled' || \str_starts_with($type, 'collection.') || \str_starts_with($type, 'content.')
            || \str_starts_with($type, 'container.') || \in_array($type, self::CONTENT_TYPES, true)) {
            return 'content';
        }
        if ($type === 'input.colorpicker' || $type === 'input.fonts') {
            return 'style';
        }
        // Semantic elements (h1-h6, div/section) are content structure, not presentation.
        if (\preg_match('/(^heading$|element$|tag$|headings?level$)/', $name)) {
            return 'content';
        }
        if (\preg_match(self::STYLE_PATTERN, $name) && !\preg_match('/^(show|hide)/', $name)) {
            // "pagesize" and the like are limits, "imagesize" a presentation value.
            if (!\preg_match('/(page|batch|step)size$/', $name)) {
                return 'style';
            }
        }
        if (\preg_match(self::BEHAVIOR_PATTERN, $name)) {
            return 'behavior';
        }
        if (\preg_match(self::LAYOUT_PATTERN, $name)) {
            return 'layout';
        }

        return 'content';
    }

    private function category(string $name, string $type): string
    {
        return match (true) {
            \str_contains($name, 'hover') || \str_contains($name, 'active') || \str_contains($name, 'focus') => 'states',
            \str_contains($name, 'icon') => 'icons',
            \str_contains($name, 'image') || \str_contains($name, 'avatar') || \str_contains($name, 'logo') || \str_contains($name, 'photo') => 'images',
            $type === 'input.fonts' || (bool) \preg_match('/(font|weight|letterspacing|lineheight|textshadow|^(title|text|name|label|heading|description|designation|percentage|quote|date|number|numbers|content|subtitle|price|event\w*)size$)/', $name) => 'typography',
            (bool) \preg_match('/(border|radius|rounded|shape|outline)/', $name) => 'borders',
            (bool) \preg_match('/(padding|margin|gap|spacing)/', $name) => 'spacing',
            (bool) \preg_match('/(shadow|opacity|blur|filter|gradient|ripple)/', $name) => 'effects',
            $type === 'input.colorpicker' && (bool) \preg_match('/(background|bg|overlay|surface|track|panel)$/', $name) => 'backgrounds',
            $type === 'input.colorpicker' => 'colors',
            default => 'general',
        };
    }

    /**
     * @param array<string, mixed> $field
     */
    private function role(string $name, string $type, array $field): ?string
    {
        if ($type === 'input.colorpicker') {
            return $this->colorRole($name);
        }
        if ($type === 'input.number' || $type === 'input.text' || $type === 'input.range') {
            return match (true) {
                (bool) \preg_match('/(radius|rounded)$/', $name) => 'radius',
                (bool) \preg_match('/^(border|borderwidth|wrapperborder)$|borderwidth$/', $name) && $type !== 'input.text' => 'border-width',
                $name === 'padding' || $name === 'contentpadding' || $name === 'itempadding' => 'padding',
                (bool) \preg_match('/^(box)?shadow$/', $name) && $type === 'input.text' => 'shadow',
                default => null,
            };
        }
        if ($type === 'select.select') {
            $options = array_map('strval', array_keys((array) ($field['options'] ?? [])));
            // A select that switches between theme styles and the custom colours (Button: style).
            if (\in_array('custom', $options, true) && \preg_match('/^(style|colortype|blockcolor|customcolormode|colormode|button\d?style)$/', $name)) {
                return 'color-mode';
            }
        }

        return null;
    }

    private function colorRole(string $name): string
    {
        // Brand colours (social networks, services) and ratings are never restyled by a preset.
        if (\preg_match('/^(facebook|x|twitter|linkedin|pinterest|reddit|whatsapp|email|telegram|instagram|youtube|soundcloud|rating|unrated|star)/', $name)) {
            return 'brand';
        }
        $hover = \str_contains($name, 'hover');
        $base = \str_replace('hover', '', $name);
        $suffix = $hover ? '-hover' : '';

        $role = match (true) {
            (bool) \preg_match('/^icon(background|bg)$/', $base) => 'icon-surface',
            (bool) \preg_match('/^icon(bordercolor|border)$/', $base) => 'border',
            (bool) \preg_match('/^icon(color)?$/', $base) => 'icon',
            (bool) \preg_match('/overlay/', $base) => 'overlay',
            (bool) \preg_match('/track/', $base) => 'track',
            (bool) \preg_match('/(bordercolor|border|line|separator|divider|outline)(color)?$/', $base) => 'border',
            (bool) \preg_match('/^(background|bg|card(background|bg)|content(background|bg)|item(background|bg)|panel(color)?|popover(background|bg)|wrapper(background|bg)|surface|box(background|bg)|header(background|bg)|body(background|bg)|title(background|bg))$/', $base) => 'surface',
            (bool) \preg_match('/^(title|heading|name|header)(color)?$/', $base) => 'heading',
            (bool) \preg_match('/^(text|content|card|description|body|paneltext|popover|review|quote)?color$/', $base) || $base === 'color' => 'text',
            (bool) \preg_match('/^(subtitle|designation|muted|label|caption|meta|date|secondary)(color)?$/', $base) => 'muted',
            default => 'other',
        };
        if ($role === 'other' || $role === 'brand') {
            return $role;
        }
        if ($hover) {
            return \in_array($role . $suffix, self::COLOR_ROLES, true) ? $role . $suffix : 'other';
        }

        return $role;
    }
}
