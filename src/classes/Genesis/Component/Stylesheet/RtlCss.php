<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Component\Stylesheet;

/**
 * Mirrors a left-to-right stylesheet for right-to-left languages, following the conventions of RTLCSS (the tool
 * Bootstrap builds its bootstrap.rtl.css with), so the directives in Bootstrap's SCSS work as intended:
 *
 * - left and right are swapped in property names (margin-left, border-top-left-radius, left) and in the values
 *   of float, clear, text-align, background, transform-origin, transitions and cursors;
 * - four-value margin, padding, inset, border-width/-color/-style and border-radius are mirrored, the x offset
 *   of shadows and the horizontal part of translate, rotate, skew and matrix transforms are negated,
 *   direction is swapped, gradient angles are mirrored and horizontal background-position percentages are
 *   mirrored (30% becomes 70%);
 * - rules whose selectors already name a direction ([dir=rtl], .dir-rtl, :dir(rtl), and the ltr forms) are
 *   kept as they are: they are written for that direction;
 * - directives (also as /*! comments): rtl:ignore and rtl:remove before a rule or declaration,
 *   rtl:begin:ignore/rtl:end:ignore, rtl:begin:remove/rtl:end:remove, rtl:raw:<css>, and in a value
 *   rtl:ignore, rtl:remove, rtl:prepend:<value>, rtl:append:<value> and rtl:<value> (replaces the value).
 *
 * Custom properties are not changed: their values are mirrored where they are used.
 */
final class RtlCss
{
    private const DIRECTION_SELECTOR = '/\[dir\s*=\s*["\']?(?:rtl|ltr)["\']?\s*\]'
        . '|\.dir-(?:rtl|ltr)(?![\w-])|:dir\(\s*(?:rtl|ltr)\s*\)/i';
    private const NUMBER = '/^([+-]?)((?:\d*\.)?\d+(?:e[+-]?\d+)?)([a-z%]*)$/i';

    private string $css = '';
    private int $length = 0;
    private string $out = '';
    /** @var array<int, array{ignore: bool, remove: bool}> */
    private array $stack = [];
    private ?string $pending = null;
    private int $ignoreRange = 0;
    private bool $removeRange = false;

    /**
     * @param string $css      Left-to-right CSS.
     * @param bool   $compact  Also remove the comments (except /*! ones) and the indentation.
     * @return string          Right-to-left CSS.
     */
    public static function flip(string $css, bool $compact = false): string
    {
        $flipped = (new self())->process($css);

        return $compact ? self::compact($flipped) : $flipped;
    }

    /**
     * Removes the comments except /*! ones, and collapses whitespace that spans lines to a line break.
     */
    public static function compact(string $css): string
    {
        $out = '';
        $length = \strlen($css);
        for ($i = 0; $i < $length;) {
            $char = $css[$i];
            if ($char === '/' && ($css[$i + 1] ?? '') === '*') {
                $end = \strpos($css, '*/', $i + 2);
                $end = $end === false ? $length : $end + 2;
                if (($css[$i + 2] ?? '') === '!') {
                    $out .= \substr($css, $i, $end - $i);
                }
                $i = $end;
                continue;
            }
            if ($char === '"' || $char === "'") {
                $end = self::stringEnd($css, $i);
                $out .= \substr($css, $i, $end - $i);
                $i = $end;
                continue;
            }
            if (\ctype_space($char)) {
                $end = $i;
                while ($end < $length && \ctype_space($css[$end])) {
                    $end++;
                }
                $out .= \str_contains(\substr($css, $i, $end - $i), "\n") ? "\n" : ' ';
                $i = $end;
                continue;
            }
            $out .= $char;
            $i++;
        }

        // Lines that held only a comment.
        return \trim((string) \preg_replace('/ *\n[ \n]*/', "\n", $out));
    }

    private function process(string $css): string
    {
        $this->css = $css;
        $this->length = \strlen($css);
        $buffer = '';
        $parens = 0;

        for ($i = 0; $i < $this->length;) {
            $char = $css[$i];

            if ($char === '/' && ($css[$i + 1] ?? '') === '*') {
                $end = \strpos($css, '*/', $i + 2);
                $end = $end === false ? $this->length : $end + 2;
                $comment = \substr($css, $i, $end - $i);
                $i = $end;
                if (\trim($buffer) !== '') {
                    // In a declaration or a selector: handled with it.
                    $buffer .= $comment;
                } else {
                    $this->emit($buffer);
                    $buffer = '';
                    $this->nodeComment($comment);
                }
                continue;
            }
            if ($char === '"' || $char === "'") {
                $end = self::stringEnd($css, $i);
                $buffer .= \substr($css, $i, $end - $i);
                $i = $end;
                continue;
            }
            $i++;
            if ($char === '(') {
                $parens++;
            } elseif ($char === ')' && $parens > 0) {
                $parens--;
            } elseif ($parens === 0 && $char === '{') {
                $this->open($buffer);
                $buffer = '';
                continue;
            } elseif ($parens === 0 && $char === ';') {
                $this->declaration($buffer, ';');
                $buffer = '';
                continue;
            } elseif ($parens === 0 && $char === '}') {
                if (\trim($buffer) !== '') {
                    $this->declaration($buffer, '');
                } else {
                    $this->emit($buffer);
                }
                $buffer = '';
                $this->close();
                continue;
            }
            $buffer .= $char;
        }
        $this->emit($buffer);

        return $this->out;
    }

    private function removing(): bool
    {
        if ($this->removeRange) {
            return true;
        }
        $top = \end($this->stack);

        return $top !== false && $top['remove'];
    }

    private function ignoring(): bool
    {
        if ($this->ignoreRange > 0) {
            return true;
        }
        $top = \end($this->stack);

        return $top !== false && $top['ignore'];
    }

    private function emit(string $text): void
    {
        if (!$this->removing()) {
            $this->out .= $text;
        }
    }

    private function nodeComment(string $comment): void
    {
        $directive = self::directive($comment);
        if ($directive === null) {
            $this->emit($comment);

            return;
        }

        switch (\strtolower($directive)) {
            case 'ignore':
            case 'remove':
                $this->pending = \strtolower($directive);
                return;
            case 'begin:ignore':
                $this->ignoreRange++;
                return;
            case 'end:ignore':
                $this->ignoreRange = \max(0, $this->ignoreRange - 1);
                return;
            case 'begin:remove':
                $this->removeRange = true;
                return;
            case 'end:remove':
                $this->removeRange = false;
                return;
        }
        if (\preg_match('/^raw:(.*)$/is', $directive, $match)) {
            $this->emit($match[1]);
        }
    }

    private function open(string $prelude): void
    {
        $pending = $this->pending;
        $this->pending = null;
        $parent = \end($this->stack) ?: ['ignore' => false, 'remove' => false];

        $selector = \trim($prelude);
        $directional = $selector !== '' && $selector[0] !== '@' && self::isDirectional($selector);

        $this->stack[] = [
            'ignore' => $parent['ignore'] || $pending === 'ignore' || $directional,
            'remove' => $parent['remove'] || $pending === 'remove',
        ];
        $this->emit($prelude . '{');
    }

    private function close(): void
    {
        $this->pending = null;
        $this->emit('}');
        \array_pop($this->stack);
    }

    private function declaration(string $text, string $terminator): void
    {
        $pending = $this->pending;
        $this->pending = null;
        if ($pending === 'remove') {
            return;
        }

        $body = \ltrim($text);
        $leading = \substr($text, 0, \strlen($text) - \strlen($body));
        $body = \rtrim($body);
        $trailing = \substr(\ltrim($text), \strlen($body));

        if ($body === '' || $body[0] === '@' || !\preg_match('/^([^:]+?)(\s*:\s*)(.*)$/s', $body, $match)) {
            // At-rules without a block (@charset, @import) and anything else that is not a declaration.
            $this->emit($text . $terminator);

            return;
        }
        [, $name, $separator, $value] = $match;

        // Directives in the value.
        $ignore = $pending === 'ignore' || $this->ignoring();
        $replace = null;
        $prepend = '';
        $append = '';
        $directives = static function (array $m) use (&$ignore, &$replace, &$prepend, &$append): string {
            $directive = \trim($m[1]);
            $lower = \strtolower($directive);
            if ($lower === 'ignore') {
                $ignore = true;
            } elseif ($lower === 'remove') {
                $replace = false;
            } elseif (\str_starts_with($lower, 'prepend:')) {
                $prepend = \substr($directive, 8);
            } elseif (\str_starts_with($lower, 'append:')) {
                $append = \substr($directive, 7);
            } elseif (
                !\in_array($lower, ['begin:ignore', 'end:ignore', 'begin:remove', 'end:remove'], true)
                && !\str_starts_with($lower, 'raw:')
            ) {
                $replace = $directive;
            }

            return '';
        };
        $value = (string) \preg_replace_callback('/\s*\/\*!?\s*rtl:(.*?)\*\//is', $directives, $value);

        if ($replace === false) {
            return;
        }

        if (!$ignore) {
            if (\is_string($replace)) {
                $important = \preg_match('/\s*!important\s*$/i', $value, $m) ? $m[0] : '';
                $value = \trim($replace) . (\preg_match('/!important\s*$/i', $replace) ? '' : $important);
            } elseif (!\str_starts_with($name, '--')) {
                [$name, $value] = self::flipDeclaration($name, $value);
            }
            $value = $prepend . $value . $append;
        }

        $this->emit($leading . $name . $separator . $value . $trailing . $terminator);
    }

    /**
     * @return string|null  The directive of an rtl comment ("ignore", "raw:...") or null.
     */
    private static function directive(string $comment): ?string
    {
        if (\preg_match('/^\/\*!?\s*rtl:(.*?)\s*\*\/$/is', $comment, $match)) {
            return \str_starts_with(\strtolower($match[1]), 'raw:') ? $match[1] : \trim($match[1]);
        }

        return null;
    }

    private static function isDirectional(string $selector): bool
    {
        foreach (self::splitTopLevel($selector, ',') as $part) {
            if (!\preg_match(self::DIRECTION_SELECTOR, $part)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array{string, string}
     */
    public static function flipDeclaration(string $name, string $value): array
    {
        $important = '';
        if (\preg_match('/\s*!important\s*$/i', $value, $match)) {
            $important = $match[0];
            $value = \substr($value, 0, -\strlen($important));
        }

        $property = (string) \preg_replace('/^-(?:webkit|moz|ms|o)-/', '', \strtolower(\trim($name)));
        $name = self::swapWords($name, 'left', 'right');

        switch ($property) {
            case 'float':
            case 'clear':
            case 'text-align':
            case 'text-align-last':
                $value = self::swapWords($value, 'left', 'right');
                break;
            case 'direction':
                $value = self::swapWords($value, 'ltr', 'rtl');
                break;
            case 'margin':
            case 'padding':
            case 'inset':
            case 'border-width':
            case 'border-color':
            case 'border-style':
            case 'scroll-margin':
            case 'scroll-padding':
                $parts = self::splitTopLevel($value, ' ');
                if (\count($parts) === 4) {
                    $value = \implode(' ', [$parts[0], $parts[3], $parts[2], $parts[1]]);
                }
                break;
            case 'border-radius':
                $groups = [];
                foreach (self::splitTopLevel($value, '/') as $group) {
                    $groups[] = self::flipRadius($group);
                }
                $value = \implode(' / ', $groups);
                break;
            case 'box-shadow':
            case 'text-shadow':
                $shadows = [];
                foreach (self::splitTopLevel($value, ',') as $shadow) {
                    $parts = self::splitTopLevel($shadow, ' ');
                    // A shadow has two offsets at least; var(--shadow) alone is a whole shadow.
                    foreach (\count($parts) >= 2 ? $parts : [] as $index => $part) {
                        if (self::isLength($part)) {
                            $parts[$index] = self::negate($part);
                            break;
                        }
                    }
                    $shadows[] = \implode(' ', $parts);
                }
                $value = \implode(', ', $shadows);
                break;
            case 'transform':
                $value = self::flipTransform($value);
                break;
            case 'transition':
            case 'transition-property':
            case 'will-change':
                $value = self::swapWords($value, 'left', 'right');
                break;
            case 'background':
            case 'background-image':
                $value = self::flipGradients(self::swapWords($value, 'left', 'right'));
                break;
            case 'background-position':
            case 'background-position-x':
            case 'object-position':
            case 'transform-origin':
            case 'perspective-origin':
            case 'mask-position':
                $positions = [];
                foreach (self::splitTopLevel($value, ',') as $position) {
                    $parts = self::splitTopLevel(self::swapWords($position, 'left', 'right'), ' ');
                    if (isset($parts[0]) && \preg_match('/^((?:\d*\.)?\d+)%$/', $parts[0], $match)) {
                        $parts[0] = self::number(100 - (float) $match[1]) . '%';
                    }
                    $positions[] = \implode(' ', $parts);
                }
                $value = \implode(', ', $positions);
                break;
            case 'cursor':
                $value = (string) \preg_replace_callback(
                    '/(?<![\w-])(n|s)?(e|w)-resize\b/i',
                    static fn (array $m): string => $m[1] . (\strtolower($m[2]) === 'e' ? 'w' : 'e') . '-resize',
                    $value
                );
                break;
        }

        return [$name, $value . $important];
    }

    private static function flipRadius(string $group): string
    {
        $parts = self::splitTopLevel($group, ' ');

        return match (\count($parts)) {
            2 => "{$parts[1]} {$parts[0]}",
            3 => "{$parts[1]} {$parts[0]} {$parts[1]} {$parts[2]}",
            4 => "{$parts[1]} {$parts[0]} {$parts[3]} {$parts[2]}",
            default => \trim($group),
        };
    }

    private static function flipTransform(string $value): string
    {
        return self::mapFunctions($value, static function (string $function, array $arguments): array {
            switch (\strtolower($function)) {
                case 'translatex':
                case 'translate':
                case 'translate3d':
                case 'rotate':
                case 'rotatez':
                case 'skewx':
                    $arguments[0] = self::negate($arguments[0]);
                    break;
                case 'skew':
                    foreach ($arguments as $index => $argument) {
                        $arguments[$index] = self::negate($argument);
                    }
                    break;
                case 'matrix':
                    if (\count($arguments) === 6) {
                        foreach ([1, 2, 4] as $index) {
                            $arguments[$index] = self::negate($arguments[$index]);
                        }
                    }
                    break;
            }

            return $arguments;
        });
    }

    private static function flipGradients(string $value): string
    {
        return self::mapFunctions($value, static function (string $function, array $arguments): array {
            $function = \strtolower($function);
            if (
                ($function === 'linear-gradient' || $function === 'repeating-linear-gradient')
                && isset($arguments[0]) && \preg_match('/^[+-]?(?:\d*\.)?\d+(?:deg|grad|rad|turn)$/i', $arguments[0])
            ) {
                $arguments[0] = self::negate($arguments[0]);
            }

            return $arguments;
        });
    }

    /**
     * Applies $callback(name, arguments) to the top-level functions of a value; the other functions (url()
     * and the arguments of var() and calc()) are kept.
     *
     * @param callable(string, array<int, string>): array<int, string> $callback
     */
    private static function mapFunctions(string $value, callable $callback): string
    {
        $out = '';
        $length = \strlen($value);
        for ($i = 0; $i < $length;) {
            if (\preg_match('/\G([a-z][\w-]*)\(/i', $value, $match, 0, $i)) {
                $start = $i + \strlen($match[0]);
                $end = self::closingParen($value, $start - 1);
                $inner = \substr($value, $start, $end - $start);
                if (\in_array(\strtolower($match[1]), ['url', 'var', 'calc', 'env', 'attr', 'format', 'local'], true)) {
                    $out .= \substr($value, $i, $end + 1 - $i);
                } else {
                    $arguments = \array_map('trim', self::splitTopLevel($inner, ','));
                    $out .= $match[1] . '(' . \implode(', ', $callback($match[1], $arguments)) . ')';
                }
                $i = $end + 1;
                continue;
            }
            if ($value[$i] === '"' || $value[$i] === "'") {
                $end = self::stringEnd($value, $i);
                $out .= \substr($value, $i, $end - $i);
                $i = $end;
                continue;
            }
            $out .= $value[$i];
            $i++;
        }

        return $out;
    }

    /**
     * Swaps two words where they are whole words or parts of hyphenated names (margin-left), outside strings,
     * url() and var() (a custom property keeps its name: it is defined with it).
     */
    private static function swapWords(string $value, string $a, string $b): string
    {
        $swap = static fn (string $text): string => (string) \preg_replace_callback(
            '/(?<![a-z0-9_])(' . $a . '|' . $b . ')(?![a-z0-9_])/i',
            static function (array $m) use ($a, $b): string {
                $word = \strtolower($m[1]) === $a ? $b : $a;

                return \ctype_upper($m[1][0]) ? \ucfirst($word) : $word;
            },
            $text
        );

        $out = '';
        $length = \strlen($value);
        $plain = '';
        for ($i = 0; $i < $length;) {
            $char = $value[$i];
            if ($char === '"' || $char === "'") {
                $end = self::stringEnd($value, $i);
            } elseif (\preg_match('/\G(?:url|var)\(/i', $value, $match, 0, $i)) {
                $end = self::closingParen($value, $i + 3) + 1;
            } else {
                $plain .= $char;
                $i++;
                continue;
            }
            $out .= $swap($plain) . \substr($value, $i, $end - $i);
            $plain = '';
            $i = $end;
        }

        return $out . $swap($plain);
    }

    private static function isLength(string $value): bool
    {
        // Not var(): it can hold a colour as well as an offset.
        return \preg_match(self::NUMBER, $value) === 1 || \preg_match('/^(?:calc|min|max|clamp)\(/i', $value) === 1;
    }

    private static function negate(string $value): string
    {
        $value = \trim($value);
        if (\preg_match(self::NUMBER, $value, $match)) {
            if ((float) $match[2] === 0.0) {
                return $value;
            }

            return ($match[1] === '-' ? '' : '-') . $match[2] . $match[3];
        }
        if (\preg_match('/^calc\((.*)\)$/is', $value, $match)) {
            return 'calc(-1 * (' . $match[1] . '))';
        }

        return 'calc(-1 * ' . $value . ')';
    }

    private static function number(float $value): string
    {
        return \rtrim(\rtrim(\number_format($value, 4, '.', ''), '0'), '.');
    }

    /**
     * Splits at a separator outside parentheses and strings; a space separator splits at any whitespace.
     *
     * @return array<int, string>
     */
    private static function splitTopLevel(string $value, string $separator): array
    {
        $parts = [];
        $current = '';
        $depth = 0;
        $length = \strlen($value);
        for ($i = 0; $i < $length;) {
            $char = $value[$i];
            if ($char === '"' || $char === "'") {
                $end = self::stringEnd($value, $i);
                $current .= \substr($value, $i, $end - $i);
                $i = $end;
                continue;
            }
            if ($char === '(') {
                $depth++;
            } elseif ($char === ')') {
                $depth = \max(0, $depth - 1);
            } elseif ($depth === 0 && ($separator === ' ' ? \ctype_space($char) : $char === $separator)) {
                if (\trim($current) !== '' || $separator !== ' ') {
                    $parts[] = \trim($current);
                }
                $current = '';
                $i++;
                continue;
            }
            $current .= $char;
            $i++;
        }
        if (\trim($current) !== '' || ($separator !== ' ' && $parts)) {
            $parts[] = \trim($current);
        }

        return $parts;
    }

    private static function stringEnd(string $css, int $start): int
    {
        $quote = $css[$start];
        $length = \strlen($css);
        for ($i = $start + 1; $i < $length; $i++) {
            if ($css[$i] === '\\') {
                $i++;
            } elseif ($css[$i] === $quote) {
                return $i + 1;
            }
        }

        return $length;
    }

    private static function closingParen(string $value, int $open): int
    {
        $depth = 0;
        $length = \strlen($value);
        for ($i = $open; $i < $length; $i++) {
            $char = $value[$i];
            if ($char === '"' || $char === "'") {
                $i = self::stringEnd($value, $i) - 1;
            } elseif ($char === '(') {
                $depth++;
            } elseif ($char === ')' && --$depth === 0) {
                return $i;
            }
        }

        return $length - 1;
    }
}
