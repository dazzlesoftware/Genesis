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
 * The states and the validation of a style value (docs/architecture/particle-design-system.md,
 * "Values").
 *
 *   unset        null, or the key is missing: the value is inherited
 *   empty        '' (or []): stored on purpose; the template uses its own fallback
 *   zero         0, '0', 0.0: a real value (no padding, no radius), never "missing"
 *   transparent  'transparent' (or a colour with alpha 0): a real colour
 *   explicit     any other valid value
 *
 * Presets only assign valid, non-empty values; anything a preset or an import supplies is
 * validated against the field it is meant for.
 */
final class StyleValue
{
    public const UNSET = 'unset';
    public const EMPTY = 'empty';
    public const ZERO = 'zero';
    public const TRANSPARENT = 'transparent';
    public const EXPLICIT = 'explicit';

    /** CSS named colours accepted in colour fields besides hex, functions and variables. */
    private const KEYWORDS = ['transparent', 'currentcolor', 'inherit', 'initial', 'unset', 'black', 'white', 'red', 'green', 'blue', 'yellow', 'orange', 'purple', 'gray', 'grey', 'silver', 'navy', 'teal', 'maroon', 'olive', 'lime', 'aqua', 'fuchsia', 'pink', 'brown', 'gold'];

    public static function state(mixed $value): string
    {
        return match (true) {
            $value === null => self::UNSET,
            $value === '' || $value === [] => self::EMPTY,
            \is_numeric($value) && (float) $value === 0.0 => self::ZERO,
            \is_string($value) && self::isTransparent($value) => self::TRANSPARENT,
            default => self::EXPLICIT,
        };
    }

    /**
     * True when the value is set (zero, empty and transparent values are set).
     */
    public static function isSet(mixed $value): bool
    {
        return $value !== null;
    }

    public static function isTransparent(string $value): bool
    {
        $value = \strtolower(\trim($value));

        return $value === 'transparent'
            || (bool) \preg_match('/^#[0-9a-f]{6}00$|^#[0-9a-f]{3}0$/', $value)
            || (bool) \preg_match('/^(rgba|hsla)\(.*[,\/]\s*0(\.0+)?\s*\)$/', $value);
    }

    /**
     * A CSS colour: hex, rgb()/hsl() and friends, a keyword, or a custom property reference
     * (var(--name) with an optional fallback colour).
     */
    public static function isColor(string $value): bool
    {
        $value = \trim($value);
        if ($value === '') {
            return false;
        }
        if (\preg_match('/^#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $value)) {
            return true;
        }
        if (\in_array(\strtolower($value), self::KEYWORDS, true)) {
            return true;
        }
        if (\preg_match('/^var\(\s*--[a-z0-9_-]+\s*(?:,\s*(.+))?\)$/i', $value, $match)) {
            return !isset($match[1]) || self::isColor($match[1]);
        }

        return (bool) \preg_match('/^(?:rgba?|hsla?|hwb|lab|lch|oklab|oklch|color-mix)\(\s*[-a-z0-9.,%\s\/#]+\)$/i', $value);
    }

    /**
     * A value safe to print in a CSS declaration (no url(), no expressions, no comments, no
     * declaration or rule breaks): the rule of the Twig `css_value` filter.
     */
    public static function isSafeCss(string $value): bool
    {
        $unquoted = \preg_replace('/"[\p{L}\p{N} \-_.,!+#%]*"|\'[\p{L}\p{N} \-_.,!+#%]*\'/u', '_', $value);

        return $unquoted !== null
            && (bool) \preg_match('/^[\p{L}\p{N} \t#%.,+\-\/*()!_]*$/u', $unquoted)
            && !\preg_match('#/\*|\*/|\b(?:url|expression|image|image-set|element|src|attr)\s*\(#i', $value);
    }

    /**
     * Whether a value is valid for a field definition. Unset values are not "valid": they are
     * nothing to assign.
     *
     * @param array<string, mixed> $field
     */
    public static function validFor(array $field, mixed $value): bool
    {
        if ($value === null || \is_array($value) || \is_object($value)) {
            return false;
        }
        if (\is_bool($value)) {
            return ($field['type'] ?? '') === 'input.checkbox';
        }
        $string = (string) $value;
        if ($string === '') {
            return false;
        }

        switch ($field['type'] ?? '') {
            case 'input.colorpicker':
                return self::isColor($string);
            case 'input.number':
            case 'input.range':
                if (!\is_numeric($string)) {
                    return false;
                }
                if (isset($field['min']) && \is_numeric($field['min']) && (float) $string < (float) $field['min']) {
                    return false;
                }
                if (isset($field['max']) && \is_numeric($field['max']) && (float) $string > (float) $field['max']) {
                    return false;
                }
                return true;
            case 'select.select':
            case 'select.selectize':
            case 'input.radios':
                $options = array_map('strval', array_keys((array) ($field['options'] ?? [])));
                return !$options || \in_array($string, $options, true);
            case 'input.fonts':
            case 'input.text':
            case 'input.selectize':
                return self::isSafeCss($string);
            default:
                return false;
        }
    }

    /**
     * The value as it is stored for the field: numbers for number fields ("16" is 16), the
     * string otherwise. Assumes validFor().
     *
     * @param array<string, mixed> $field
     */
    public static function normalize(array $field, mixed $value): mixed
    {
        if (\in_array($field['type'] ?? '', ['input.number', 'input.range'], true) && \is_numeric($value)) {
            return \str_contains((string) $value, '.') ? (float) $value : (int) $value;
        }

        return \is_string($value) ? \trim($value) : $value;
    }
}
