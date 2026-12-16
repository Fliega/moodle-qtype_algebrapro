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
 * Registry of the functions and constants the CAS knows.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class functions {
    /** @var array Functions students may use: name => [min args, max args]. */
    public const STUDENT = [
        'sin' => [1, 1], 'cos' => [1, 1], 'tan' => [1, 1],
        'sec' => [1, 1], 'csc' => [1, 1], 'cot' => [1, 1],
        'asin' => [1, 1], 'acos' => [1, 1], 'atan' => [1, 1],
        'sinh' => [1, 1], 'cosh' => [1, 1], 'tanh' => [1, 1],
        'asinh' => [1, 1], 'acosh' => [1, 1], 'atanh' => [1, 1],
        'sqrt' => [1, 1], 'ln' => [1, 1], 'log' => [1, 2], 'log10' => [1, 1],
        'exp' => [1, 1], 'abs' => [1, 1],
    ];

    /** @var array Additional functions for question authors: name => [min args, max args]. */
    public const AUTHOR = [
        'rand' => [1, 2], 'rand_nonzero' => [2, 2], 'rand_with_step' => [3, 3],
        'rand_with_prohib' => [3, 3],
        'diff' => [1, 3], 'subst' => [2, 3], 'expand' => [1, 1],
        'det' => [1, 1], 'transpose' => [1, 1], 'inv' => [1, 1], 'matmul' => [2, 2],
        'min' => [1, 20], 'max' => [1, 20], 'round' => [1, 2], 'floor' => [1, 1], 'ceil' => [1, 1],
        'sign' => [1, 1], 'mod' => [2, 2], 'gcd' => [2, 2], 'lcm' => [2, 2],
        'fact' => [1, 1], 'binomial' => [2, 2], 'sigfigs' => [2, 2],
    ];

    /** @var array Alternative spellings mapped to the canonical name. */
    public const ALIASES = [
        'arcsin' => 'asin', 'arccos' => 'acos', 'arctan' => 'atan',
        'cosec' => 'csc', 'cotan' => 'cot', 'lg' => 'log10',
        'arsinh' => 'asinh', 'arcosh' => 'acosh', 'artanh' => 'atanh',
        'ev' => 'subst', 'factorial' => 'fact',
    ];

    /** @var array Named constants. */
    public const CONSTANTS = ['pi' => M_PI, 'e' => M_E, 'inf' => INF];

    /** @var string[] Functions whose result is random; they may only appear in random variables. */
    public const RANDOM = ['rand', 'rand_nonzero', 'rand_with_step', 'rand_with_prohib'];

    /**
     * Arity of a function, or null if unknown.
     *
     * @param string $name
     * @param bool $author Include author-only functions.
     * @return array|null [min, max]
     */
    public static function arity(string $name, bool $author): ?array {
        if (isset(self::STUDENT[$name])) {
            return self::STUDENT[$name];
        }
        if ($author && isset(self::AUTHOR[$name])) {
            return self::AUTHOR[$name];
        }
        return null;
    }

    /**
     * Canonical name for an alias.
     *
     * @param string $name
     * @return string
     */
    public static function canonical(string $name): string {
        return self::ALIASES[$name] ?? $name;
    }

    /**
     * Is the name a function of any kind (including aliases)?
     *
     * @param string $name
     * @param bool $author
     * @return bool
     */
    public static function is_function(string $name, bool $author): bool {
        return self::arity(self::canonical($name), $author) !== null;
    }

    /**
     * Evaluate a real function numerically.
     *
     * @param string $name Canonical function name.
     * @param float[] $a Arguments.
     * @return float NAN when undefined at that point.
     */
    public static function evaluate(string $name, array $a): float {
        $x = $a[0] ?? NAN;
        switch ($name) {
            case 'sin':
                return sin($x);
            case 'cos':
                return cos($x);
            case 'tan':
                return abs(cos($x)) < 1e-12 ? NAN : tan($x);
            case 'sec':
                return abs(cos($x)) < 1e-12 ? NAN : 1 / cos($x);
            case 'csc':
                return abs(sin($x)) < 1e-12 ? NAN : 1 / sin($x);
            case 'cot':
                return abs(sin($x)) < 1e-12 ? NAN : cos($x) / sin($x);
            case 'asin':
                return asin($x);
            case 'acos':
                return acos($x);
            case 'atan':
                return atan($x);
            case 'sinh':
                return sinh($x);
            case 'cosh':
                return cosh($x);
            case 'tanh':
                return tanh($x);
            case 'asinh':
                return asinh($x);
            case 'acosh':
                return acosh($x);
            case 'atanh':
                return atanh($x);
            case 'sqrt':
                return $x < 0 ? NAN : sqrt($x);
            case 'ln':
                return $x <= 0 ? NAN : log($x);
            case 'log':
                if (count($a) === 2) {
                    // Logarithm to a base, log(x, b).
                    return ($x <= 0 || $a[1] <= 0 || $a[1] == 1.0) ? NAN : log($x) / log($a[1]);
                }
                return $x <= 0 ? NAN : log($x);
            case 'log10':
                return $x <= 0 ? NAN : log10($x);
            case 'exp':
                return exp($x);
            case 'abs':
                return abs($x);
            case 'sign':
                return $x > 0 ? 1.0 : ($x < 0 ? -1.0 : 0.0);
            case 'floor':
                return floor($x);
            case 'ceil':
                return ceil($x);
            case 'round':
                return round($x, (int)($a[1] ?? 0));
            case 'min':
                return min($a);
            case 'max':
                return max($a);
            case 'mod':
                return $a[1] == 0.0 ? NAN : $x - $a[1] * floor($x / $a[1]);
            case 'gcd':
                return number::is_int($x) && number::is_int($a[1]) ? number::gcd($x, $a[1]) : NAN;
            case 'lcm':
                if (!number::is_int($x) || !number::is_int($a[1]) || $x == 0.0 || $a[1] == 0.0) {
                    return NAN;
                }
                return abs($x * $a[1]) / number::gcd($x, $a[1]);
            case 'fact':
                if (!number::is_int($x) || $x < 0 || $x > 170) {
                    return NAN;
                }
                $r = 1.0;
                for ($i = 2; $i <= $x; $i++) {
                    $r *= $i;
                }
                return $r;
            case 'binomial':
                $n = $x;
                $k = $a[1];
                if (!number::is_int($n) || !number::is_int($k) || $k < 0 || $k > $n || $n > 1000) {
                    return NAN;
                }
                $r = 1.0;
                for ($i = 1; $i <= $k; $i++) {
                    $r = $r * ($n - $k + $i) / $i;
                }
                return round($r);
            case 'sigfigs':
                return number::round_sigfigs($x, (int)$a[1]);
        }
        return NAN;
    }
}
