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
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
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
            $segment = self::substitute($segment, $env, $inmath);
            $out .= $inmath ? self::clean_math_expression($segment) : $segment;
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
        $segment = preg_replace_callback('/\{@(.+?)@\}/s', function (array $m) use ($env, $inmath) {
            try {
                $value = simplifier::simplify($env->evaluate(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5)));
                $latex = htmlspecialchars(printer::latex($value), ENT_NOQUOTES);
            } catch (cas_exception $e) {
                return $m[0];
            }
            return $inmath ? $latex : '\\(' . $latex . '\\)';
        }, $segment);
        return preg_replace_callback('/\{\s*([A-Za-z][A-Za-z0-9_]*)\s*\}/', function (array $m) use ($env, $inmath, $segment) {
            $value = $env->get($m[1]);
            if ($value === null) {
                return $m[0];
            }
            try {
                $value = simplifier::simplify($value);
            } catch (cas_exception $e) {
                // Too much work: the value is shown as it was entered.
                $value = $env->get($m[1]);
            }
            if (!$inmath) {
                return htmlspecialchars(printer::plain($value), ENT_NOQUOTES);
            }
            $latex = printer::latex($value);
            if (($value->is_op('+') || $value->is_op('-')) && self::is_glued($segment, $m[0])) {
                $latex = '\\left(' . $latex . '\\right)';
            }
            return htmlspecialchars($latex, ENT_NOQUOTES);
        }, $segment);
    }

    /**
     * Is a placeholder written directly next to a letter, digit, bracket or power sign,
     * so that a sum must be put in brackets?
     *
     * @param string $segment
     * @param string $placeholder
     * @return bool
     */
    private static function is_glued(string $segment, string $placeholder): bool {
        $pos = strpos($segment, $placeholder);
        if ($pos === false) {
            return false;
        }
        $before = $pos > 0 ? $segment[$pos - 1] : ' ';
        $after = $segment[$pos + strlen($placeholder)] ?? ' ';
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
