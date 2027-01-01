<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

declare(strict_types=1);

namespace qtype_algebrapro\cas;

/**
 * Turns what students type or paste into the strict syntax the parser expects.
 *
 * The steps run in this order:
 *  1. Unicode clean-up (minus signs, multiplication dots, superscripts, pi, infinity).
 *  2. LaTeX translation (\frac, \sqrt, \left( ... \right), \cdot, \pi, \sin ...).
 *  3. Decimal commas (0,5 becomes 0.5) outside lists and the arguments of log, if enabled.
 *  4. Function power shorthand: sin^2(x) becomes (sin(x))^2 and sin^-1(x) becomes asin(x).
 *
 * Implicit multiplication (2x, (x+1)(x-1), 2sin(x), xy) is handled by the parser,
 * which knows the declared variables.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class input_normalizer {
    /** @var string[] Functions that accept the power shorthand. */
    private const POWERFUNCTIONS = ['sin', 'cos', 'tan', 'sec', 'csc', 'cot', 'sinh', 'cosh', 'tanh', 'ln', 'log'];

    /** @var array Unicode replacements. */
    private const UNICODE = [
        "\u{2212}" => '-', "\u{2013}" => '-', "\u{2014}" => '-', "\u{00D7}" => '*', "\u{00B7}" => '*',
        "\u{22C5}" => '*', "\u{2217}" => '*', "\u{00F7}" => '/', "\u{2215}" => '/', "\u{03C0}" => 'pi',
        "\u{221E}" => 'inf', "\u{2062}" => '*',
        // Spaces, as they come along when a formula is copied from a page or typed on some keyboards.
        "\u{00A0}" => ' ', "\u{1680}" => ' ', "\u{2000}" => ' ', "\u{2001}" => ' ', "\u{2002}" => ' ', "\u{2003}" => ' ',
        "\u{2004}" => ' ', "\u{2005}" => ' ', "\u{2006}" => ' ', "\u{2007}" => ' ', "\u{2008}" => ' ', "\u{2009}" => ' ',
        "\u{200A}" => ' ', "\u{2028}" => ' ', "\u{2029}" => ' ', "\u{202F}" => ' ', "\u{205F}" => ' ', "\u{3000}" => ' ',
        // Characters without a width.
        "\u{200B}" => '', "\u{200C}" => '', "\u{200D}" => '', "\u{2060}" => '', "\u{2061}" => '', "\u{FEFF}" => '',
        "\u{221A}(" => 'sqrt(', "\u{FF08}" => '(', "\u{FF09}" => ')', "\u{FF0C}" => ',',
    ];

    /** @var array Raised digits and signs. */
    private const SUPERSCRIPTS = [
        "\u{2070}" => '0', "\u{00B9}" => '1', "\u{00B2}" => '2', "\u{00B3}" => '3', "\u{2074}" => '4', "\u{2075}" => '5',
        "\u{2076}" => '6', "\u{2077}" => '7', "\u{2078}" => '8', "\u{2079}" => '9', "\u{207A}" => '', "\u{207B}" => '-',
    ];

    /**
     * Normalise a response or expression.
     *
     * @param string $text
     * @param bool $decimalcomma Accept 0,5 as 0.5.
     * @return string
     */
    public static function normalise(string $text, bool $decimalcomma = false): string {
        $text = strtr(self::superscripts($text), self::UNICODE);
        $text = str_replace(["\r", "\n", "\t"], ' ', $text);
        if (strpbrk($text, '\\${') !== false) {
            $text = self::latex($text);
        }
        if ($decimalcomma) {
            $text = self::decimal_commas($text);
        }
        $text = self::function_powers($text);
        return trim(preg_replace('/\s+/', ' ', $text));
    }

    /**
     * Write raised digits as a power. Digits next to each other are one exponent: x¹² is x^12.
     *
     * The exponent gets brackets when it is negative, or when the text after it could be read as part of the number.
     *
     * @param string $text
     * @return string
     */
    private static function superscripts(string $text): string {
        $digits = '[\x{2070}\x{00B9}\x{00B2}\x{00B3}\x{2074}-\x{2079}]+';
        return preg_replace_callback('/[\x{207A}\x{207B}]?' . $digits . '(?=([0-9.eE]?))/u', function (array $m): string {
            $exponent = strtr($m[0], self::SUPERSCRIPTS);
            return $exponent[0] === '-' || $m[1] !== '' ? '^(' . $exponent . ')' : '^' . $exponent;
        }, $text) ?? $text;
    }

    /**
     * Translate common LaTeX into plain syntax.
     *
     * @param string $text
     * @return string
     */
    public static function latex(string $text): string {
        // Strip math delimiters around a pasted formula.
        $text = preg_replace('/^\s*(?:\$\$?|\\\\\(|\\\\\[)(.*?)(?:\$\$?|\\\\\)|\\\\\])\s*$/s', '$1', $text);
        $text = str_replace(['\\left', '\\right', '\\big', '\\Big', '\\displaystyle'], '', $text);
        $text = str_replace(['\\cdot', '\\times', '\\ast'], '*', $text);
        $text = str_replace('\\div', '/', $text);
        $text = preg_replace('/\\\\[,;:! ]/', ' ', $text);
        $text = preg_replace('/\\\\(?:mathrm|operatorname|text|mathit)\s*\{([^{}]*)\}/', '$1', $text);
        $text = preg_replace('/\\\\(pi|infty|alpha|beta|gamma|theta|lambda|mu|omega)\b/', '$1', $text);
        $text = str_replace('infty', 'inf', $text);
        // Fractions and roots need brace matching, so they are rewritten from the inside out.
        for ($guard = 0; $guard < 50; $guard++) {
            $changed = false;
            if (preg_match('/\\\\[dt]?frac\s*\{/', $text, $m, PREG_OFFSET_CAPTURE)) {
                $start = $m[0][1];
                $a = self::brace_group($text, $start + strlen($m[0][0]) - 1);
                if ($a !== null) {
                    $b = self::brace_group($text, $a[1] + 1 + self::skip_spaces($text, $a[1] + 1));
                    if ($b !== null) {
                        $text = substr($text, 0, $start) . '((' . $a[0] . ')/(' . $b[0] . '))' . substr($text, $b[1] + 1);
                        $changed = true;
                    }
                }
            }
            if (!$changed && preg_match('/\\\\sqrt\s*(\[[^\]]*\])?\s*\{/', $text, $m, PREG_OFFSET_CAPTURE)) {
                $start = $m[0][1];
                $a = self::brace_group($text, $start + strlen($m[0][0]) - 1);
                if ($a !== null) {
                    $index = isset($m[1]) && $m[1][1] >= 0 ? trim($m[1][0], '[] ') : '';
                    $replacement = $index === '' ? 'sqrt(' . $a[0] . ')' : '((' . $a[0] . ')^(1/(' . $index . ')))';
                    $text = substr($text, 0, $start) . $replacement . substr($text, $a[1] + 1);
                    $changed = true;
                }
            }
            if (!$changed) {
                break;
            }
        }
        // Function names: \sin -> sin.
        $text = preg_replace('/\\\\([a-zA-Z]+)/', '$1', $text);
        return strtr($text, ['{' => '(', '}' => ')']);
    }

    /**
     * Number of spaces at a position.
     *
     * @param string $text
     * @param int $pos
     * @return int
     */
    private static function skip_spaces(string $text, int $pos): int {
        $n = 0;
        while ($pos + $n < strlen($text) && $text[$pos + $n] === ' ') {
            $n++;
        }
        return $n;
    }

    /**
     * Content of a brace group that opens at $pos.
     *
     * @param string $text
     * @param int $pos Position of "{".
     * @return array|null [content, position of the closing brace]
     */
    private static function brace_group(string $text, int $pos): ?array {
        if (($text[$pos] ?? '') !== '{') {
            return null;
        }
        $depth = 0;
        $len = strlen($text);
        for ($i = $pos; $i < $len; $i++) {
            if ($text[$i] === '{') {
                $depth++;
            } else if ($text[$i] === '}') {
                $depth--;
                if ($depth === 0) {
                    return [substr($text, $pos + 1, $i - $pos - 1), $i];
                }
            }
        }
        return null;
    }

    /**
     * Replace decimal commas, but only at bracket depth zero or inside plain grouping brackets.
     *
     * A comma inside [ ] separates matrix entries. Inside f( ) it separates arguments only if the
     * function can have more than one: in log(8,2), but not in sin(0,5) or x(1,5).
     *
     * @param string $text
     * @return string
     */
    public static function decimal_commas(string $text): string {
        $out = '';
        $stack = [];
        $len = strlen($text);
        for ($i = 0; $i < $len; $i++) {
            $c = $text[$i];
            if ($c === '[') {
                $stack[] = 'list';
            } else if ($c === '(') {
                // The power of a function is written before its bracket: log^2(8,2).
                $before = substr($text, max(0, $i - 40), min($i, 40));
                $stack[] = preg_match('/log\s*(\^\s*(\(\s*\d+\s*\)|\d+)\s*)?$/', $before) ? 'call' : 'group';
            } else if ($c === ')' || $c === ']') {
                array_pop($stack);
            } else if ($c === ',' && $i > 0 && $i + 1 < $len && ctype_digit($text[$i - 1]) && ctype_digit($text[$i + 1])) {
                $inside = $stack ? end($stack) : 'group';
                if ($inside === 'group') {
                    $out .= '.';
                    continue;
                }
            }
            $out .= $c;
        }
        return $out;
    }

    /**
     * Rewrite sin^2(x) as (sin(x))^2 and sin^-1(x) as asin(x).
     *
     * @param string $text
     * @return string
     */
    public static function function_powers(string $text): string {
        $names = implode('|', self::POWERFUNCTIONS);
        // Inverse functions first.
        $text = preg_replace('/\b(sin|cos|tan|sinh|cosh|tanh)\s*\^\s*\(?\s*-\s*1\s*\)?\s*(?=\()/', 'a$1', $text);
        for ($guard = 0; $guard < 20; $guard++) {
            if (!preg_match('/\b(' . $names . ')\s*\^\s*(\(\s*\d+\s*\)|\d+)\s*\(/', $text, $m, PREG_OFFSET_CAPTURE)) {
                break;
            }
            $start = $m[0][1];
            $open = $start + strlen($m[0][0]) - 1;
            $close = self::matching_paren($text, $open);
            if ($close === null) {
                break;
            }
            $arg = substr($text, $open, $close - $open + 1);
            $exp = trim($m[2][0], '() ');
            $text = substr($text, 0, $start) . '(' . $m[1][0] . $arg . ')^' . $exp . substr($text, $close + 1);
        }
        return $text;
    }

    /**
     * Position of the bracket that closes the one at $pos.
     *
     * @param string $text
     * @param int $pos
     * @return int|null
     */
    private static function matching_paren(string $text, int $pos): ?int {
        $depth = 0;
        $len = strlen($text);
        for ($i = $pos; $i < $len; $i++) {
            if ($text[$i] === '(') {
                $depth++;
            } else if ($text[$i] === ')') {
                $depth--;
                if ($depth === 0) {
                    return $i;
                }
            }
        }
        return null;
    }
}
