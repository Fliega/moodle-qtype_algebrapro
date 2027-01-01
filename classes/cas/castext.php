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
 * Substitutes variable values into HTML text (question text, feedback, hints).
 *
 * Two placeholder forms are supported:
 *  - {name} inserts the value of a variable: as LaTeX inside math delimiters,
 *    as plain text outside them.
 *  - {@expression@} evaluates an expression and inserts it typeset; outside math
 *    delimiters it is wrapped in \( ... \).
 *
 * Afterwards the math segments are tidied (clean_math_expression): "1x" becomes "x",
 * "+ -3" becomes "- 3", "x^{1}" becomes "x" and "+ 0" terms are removed.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class castext {
    /** @var string Regular expression for math segments. */
    private const MATH = '/(\\\\\(.*?\\\\\)|\\\\\[.*?\\\\\]|\$\$.*?\$\$|(?<![\\\\$])\$(?!\$)[^$]+?\$)/s';

    /** @var string LaTeX commands that continue a product, so that a coefficient of one in front of them is left out. */
    private const FACTORS = 'left|sqrt|sin|cos|tan|sec|csc|cot|arcsin|arccos|arctan|sinh|cosh|tanh|ln|log|exp|det'
        . '|operatorname|vec|mathbf|hat|bar|overline|partial'
        . '|(?:var)?(?:alpha|beta|gamma|delta|epsilon|zeta|eta|theta|kappa|lambda|mu|nu|xi|pi|rho|sigma|tau|phi|chi|psi|omega)'
        . '|Gamma|Delta|Theta|Lambda|Xi|Pi|Sigma|Phi|Psi|Omega';

    /**
     * Substitute placeholders and tidy math.
     *
     * @param string $text HTML.
     * @param environment $env
     * @return string HTML.
     */
    public static function render(string $text, environment $env): string {
        if (!str_contains($text, '{')) {
            return $text;
        }
        $segments = preg_split(self::MATH, $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        $out = '';
        foreach ($segments as $i => $segment) {
            $inmath = $i % 2 === 1;
            $filled = self::substitute($segment, $env, $inmath);
            // Formulas without values of the question stay as the author wrote them: 1 V is not V.
            $out .= $inmath && $filled !== $segment ? self::clean_math_expression($filled) : $filled;
        }
        return $out;
    }

    /**
     * Replace placeholders in one segment.
     *
     * @param string $segment
     * @param environment $env
     * @param bool $inmath
     * @return string
     */
    private static function substitute(string $segment, environment $env, bool $inmath): string {
        $segment = preg_replace_callback('/\{@(.+?)@\}/s', function (array $m) use ($env, $inmath, $segment) {
            [[$placeholder, $pos], [$expression]] = $m;
            try {
                $value = simplifier::simplify($env->evaluate(html_entity_decode($expression, ENT_QUOTES | ENT_HTML5)));
                $latex = htmlspecialchars(printer::latex($value), ENT_NOQUOTES);
            } catch (cas_exception $e) {
                return $placeholder;
            }
            if (!$inmath) {
                return '\\(' . $latex . '\\)';
            }
            return self::is_argument($segment, $pos) ? '{' . $latex . '}' : $latex;
        }, $segment, -1, $count, PREG_OFFSET_CAPTURE);
        return preg_replace_callback('/\{\s*([A-Za-z][A-Za-z0-9_]*)\s*\}/', function (array $m) use ($env, $inmath, $segment) {
            [[$placeholder, $pos], [$name]] = $m;
            $value = $env->get($name);
            if ($value === null) {
                return $placeholder;
            }
            try {
                $value = simplifier::simplify($value);
            } catch (cas_exception $e) {
                // Too much work: the value is shown as it was entered.
                $value = $env->get($name);
            }
            if (!$inmath) {
                return htmlspecialchars(printer::plain($value), ENT_NOQUOTES);
            }
            $latex = printer::latex($value);
            if (self::is_argument($segment, $pos)) {
                $latex = '{' . $latex . '}';
            } else if (($value->is_op('+') || $value->is_op('-')) && self::is_glued($segment, $pos, strlen($placeholder))) {
                $latex = '\\left(' . $latex . '\\right)';
            }
            return htmlspecialchars($latex, ENT_NOQUOTES);
        }, $segment, -1, $count, PREG_OFFSET_CAPTURE);
    }

    /**
     * Do the braces of a placeholder also hold an argument of LaTeX?
     *
     * In x^{a} or \frac{a}{b} they have to stay: with 12 and 5 the formula is x^{12}, not x^12.
     *
     * @param string $segment
     * @param int $pos Position of the placeholder.
     * @return bool
     */
    private static function is_argument(string $segment, int $pos): bool {
        return (bool)preg_match('/(?:[\^_}]|\\\\[A-Za-z]+)\s*$/', substr($segment, 0, $pos));
    }

    /**
     * Is a placeholder written directly next to a letter, digit, bracket or power sign,
     * so that a sum must be put in brackets?
     *
     * @param string $segment
     * @param int $pos Position of the placeholder.
     * @param int $length Length of the placeholder.
     * @return bool
     */
    private static function is_glued(string $segment, int $pos, int $length): bool {
        $before = $pos > 0 ? $segment[$pos - 1] : ' ';
        $after = $segment[$pos + $length] ?? ' ';
        return (bool)preg_match('/[A-Za-z0-9)^*\/]/', $before) || (bool)preg_match('/[A-Za-z0-9(\\\\^]/', $after);
    }

    /**
     * Tidy a math segment after substitution.
     *
     * @param string $math
     * @return string
     */
    public static function clean_math_expression(string $math): string {
        $rules = [
            // Double signs.
            '/\+\s*-\s*/' => '- ',
            '/-\s*-\s*/' => '+ ',
            '/-\s*\+\s*/' => '- ',
            '/\+\s*\+\s*/' => '+ ',
            // A coefficient of one: 1x, -1x, 1\sin, 1( but not 21x, 1.5x, x_1, or a 1 before \le, \end or a row break.
            '/(?<![\d.}_^])1\s*(?=[A-Za-z(]|\\\\(?:' . self::FACTORS . ')(?![A-Za-z]))/' => '',
            // A power of one.
            '/\^\{\s*1\s*\}|\^1(?![\d.])/' => '',
            // Zero terms: + 0, - 0x, + 0x^{2}, but not + 0.5 or + 10.
            '/(?<![\d.])[+-]\s*0(?![\d.])\s*(?:[A-Za-z](?:\^\{?\d+\}?)?)?(?=\s*(?:[+\-=)]|\\\\right|\\\\\)|\\\\\]|\$|$))/' => '',
            // A leading plus.
            '/(\\\\\(|\\\\\[|\$\$|\(|=)\s*\+\s*/' => '$1',
        ];
        foreach ($rules as $pattern => $replacement) {
            $math = preg_replace($pattern, $replacement, $math);
        }
        return $math;
    }
}
