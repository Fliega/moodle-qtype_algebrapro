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
 * Number helpers: formatting, integer tests and exact rational arithmetic.
 *
 * Rationals are represented as [numerator, denominator] pairs of floats that hold
 * exact integers (|n| < 2^53), with a positive denominator and no common factor.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class number {
    /** @var float Largest integer that floats represent exactly. */
    public const MAXINT = 9007199254740991.0;

    /**
     * Format a float without trailing zeros or exponent noise.
     *
     * @param float $value
     * @return string
     */
    public static function format(float $value): string {
        if (is_nan($value)) {
            return 'NaN';
        }
        if (is_infinite($value)) {
            return $value > 0 ? 'inf' : '-inf';
        }
        if (self::is_int($value) && abs($value) < 1e15) {
            return sprintf('%.0f', $value);
        }
        // Not more than 15 digits: the next ones are rounding noise, such as 123456.100000000006.
        $decimals = max(0, min(12, 14 - (int)floor(log10(abs($value)))));
        $out = sprintf('%.' . $decimals . 'F', $value);
        $out = $decimals > 0 ? rtrim(rtrim($out, '0'), '.') : $out;
        if (abs((float)$out - $value) > 1e-8 * abs($value)) {
            // Small numbers that would lose digits: use scientific notation in CAS syntax.
            $out = str_replace('E', '*10^', sprintf('%.10G', $value));
            $out = preg_replace('/\.?0+\*10/', '*10', $out);
            $out = str_replace('^+', '^', $out);
        }
        if (abs($value) >= 1e15) {
            $out = str_replace('E', '*10^', sprintf('%.12G', $value));
            $out = str_replace('^+', '^', $out);
        }
        return $out;
    }

    /**
     * Is the float an exact integer?
     *
     * @param float $value
     * @return bool
     */
    public static function is_int(float $value): bool {
        return is_finite($value) && floor($value) == $value && abs($value) <= self::MAXINT;
    }

    /**
     * Greatest common divisor of two integers held in floats.
     *
     * @param float $a
     * @param float $b
     * @return float
     */
    public static function gcd(float $a, float $b): float {
        $a = abs($a);
        $b = abs($b);
        while ($b > 0) {
            $t = fmod($a, $b);
            $a = $b;
            $b = $t;
        }
        return $a;
    }

    /**
     * Make a normalised rational, or null when it cannot be represented exactly.
     *
     * @param float $n
     * @param float $d
     * @return array|null
     */
    public static function rat(float $n, float $d = 1.0): ?array {
        if ($d == 0.0 || !self::is_int($n) || !self::is_int($d)) {
            return null;
        }
        if ($d < 0) {
            $n = -$n;
            $d = -$d;
        }
        $g = self::gcd($n, $d);
        if ($g > 1) {
            $n /= $g;
            $d /= $g;
        }
        return [$n + 0.0, $d + 0.0];
    }

    /**
     * Turn a float into a rational if it is an integer.
     *
     * @param float $value
     * @return array|null
     */
    public static function from_float(float $value): ?array {
        return self::is_int($value) ? [$value + 0.0, 1.0] : null;
    }

    /**
     * Add two rationals.
     *
     * @param array $a
     * @param array $b
     * @return array|null Null on overflow.
     */
    public static function add(array $a, array $b): ?array {
        return self::rat($a[0] * $b[1] + $b[0] * $a[1], $a[1] * $b[1]);
    }

    /**
     * Multiply two rationals.
     *
     * @param array $a
     * @param array $b
     * @return array|null Null on overflow.
     */
    public static function mul(array $a, array $b): ?array {
        return self::rat($a[0] * $b[0], $a[1] * $b[1]);
    }

    /**
     * Raise a rational to an integer power.
     *
     * @param array $a
     * @param int $exp
     * @return array|null Null on overflow or division by zero.
     */
    public static function pow(array $a, int $exp): ?array {
        if ($exp < 0) {
            if ($a[0] == 0.0) {
                return null;
            }
            $a = [$a[1], $a[0]];
            $exp = -$exp;
        }
        return self::rat($a[0] ** $exp, $a[1] ** $exp);
    }

    /**
     * Value of a rational as float.
     *
     * @param array $a
     * @return float
     */
    public static function value(array $a): float {
        return $a[0] / $a[1];
    }

    /**
     * Count significant figures in a numeric literal.
     *
     * Returns [min, max]: trailing zeros of an integer without a decimal point
     * are ambiguous ("1200" has 2 to 4 significant figures).
     *
     * @param string $literal
     * @return array|null Null if the literal is not a plain decimal number.
     */
    public static function sigfigs(string $literal): ?array {
        $s = trim($literal);
        $s = ltrim($s, '+-');
        // Strip a scientific exponent: 1.20e3, 1.20*10^3, 1.20E-3.
        $s = preg_replace('/(?:[eE][+-]?\d+|\*\s*10\s*\^\s*\(?[+-]?\d+\)?)$/', '', $s);
        if (!preg_match('/^(\d*)(?:\.(\d*))?$/', $s, $m) || ($m[1] === '' && ($m[2] ?? '') === '')) {
            return null;
        }
        $int = $m[1];
        $frac = $m[2] ?? null;
        if ($frac !== null) {
            $digits = ltrim($int . $frac, '0');
            $n = strlen($digits);
            if ($n === 0) {
                // A literal such as 0.000: count the zeros after the point.
                $n = max(1, strlen($frac));
            }
            return [$n, $n];
        }
        $digits = ltrim($int, '0');
        if ($digits === '') {
            return [1, 1];
        }
        $trimmed = rtrim($digits, '0');
        return [strlen($trimmed), strlen($digits)];
    }

    /**
     * Round a value to the given number of significant figures.
     *
     * @param float $value
     * @param int $figures
     * @return float
     */
    public static function round_sigfigs(float $value, int $figures): float {
        if ($value == 0.0 || $figures < 1) {
            return 0.0;
        }
        $magnitude = (int)floor(log10(abs($value)));
        $decimals = $figures - 1 - $magnitude;
        return round($value, $decimals);
    }
}
