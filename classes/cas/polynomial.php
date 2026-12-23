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
 * Sparse multivariate polynomials, used by the factored-form test.
 *
 * A polynomial is an array that maps an exponent vector ("2,0" for x^2 in x, y)
 * to a float coefficient.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class polynomial {
    /** @var int Highest degree handled. */
    private const MAXDEGREE = 24;

    /**
     * Convert an expression to a polynomial in the given variables.
     *
     * @param node $n
     * @param string[] $vars
     * @return array|null Null if the expression is not a polynomial.
     */
    public static function from_node(node $n, array $vars): ?array {
        budget::spend();
        $zero = implode(',', array_fill(0, count($vars), 0));
        switch ($n->type) {
            case node::NUM:
                return [$zero => $n->value];
            case node::SYM:
                $i = array_search($n->value, $vars, true);
                if ($i === false) {
                    return null;
                }
                $e = array_fill(0, count($vars), 0);
                $e[$i] = 1;
                return [implode(',', $e) => 1.0];
            case node::NEG:
                $p = self::from_node($n->args[0], $vars);
                return $p === null ? null : self::scale($p, -1.0);
            case node::OP:
                $parts = [];
                foreach ($n->args as $a) {
                    if ($n->value === '^' || $n->value === '/') {
                        break;
                    }
                    $p = self::from_node($a, $vars);
                    if ($p === null) {
                        return null;
                    }
                    $parts[] = $p;
                }
                switch ($n->value) {
                    case '+':
                        return array_reduce(array_slice($parts, 1), [self::class, 'add'], $parts[0]);
                    case '-':
                        $out = $parts[0];
                        foreach (array_slice($parts, 1) as $p) {
                            $out = self::add($out, self::scale($p, -1.0));
                        }
                        return $out;
                    case '*':
                        return array_reduce(array_slice($parts, 1), [self::class, 'mul'], $parts[0]);
                    case '/':
                        $den = evaluator::try_constant($n->args[1]);
                        $num = self::from_node($n->args[0], $vars);
                        if ($den === null || $den == 0.0 || $num === null) {
                            return null;
                        }
                        return self::scale($num, 1 / $den);
                    case '^':
                        $e = evaluator::try_constant($n->args[1]);
                        if ($e === null || !number::is_int($e) || $e < 0 || $e > self::MAXDEGREE) {
                            return null;
                        }
                        $base = self::from_node($n->args[0], $vars);
                        if ($base === null) {
                            return null;
                        }
                        $out = [$zero => 1.0];
                        for ($i = 0; $i < $e; $i++) {
                            $out = self::mul($out, $base);
                        }
                        return $out;
                }
                return null;
        }
        return null;
    }

    /**
     * Sum of two polynomials.
     *
     * @param array $a
     * @param array $b
     * @return array
     */
    public static function add(array $a, array $b): array {
        budget::spend((count($a) >> 3) + count($b));
        foreach ($b as $k => $c) {
            $a[$k] = ($a[$k] ?? 0.0) + $c;
            if (abs($a[$k]) < 1e-12) {
                unset($a[$k]);
            }
        }
        return $a;
    }

    /**
     * Product of two polynomials.
     *
     * @param array $a
     * @param array $b
     * @return array
     */
    public static function mul(array $a, array $b): array {
        $out = [];
        foreach ($a as $ka => $ca) {
            $ea = explode(',', (string)$ka);
            budget::spend(count($b) * (1 + (count($ea) >> 2)));
            foreach ($b as $kb => $cb) {
                $eb = explode(',', (string)$kb);
                $e = [];
                foreach ($ea as $i => $x) {
                    $e[] = (int)$x + (int)$eb[$i];
                }
                $key = implode(',', $e);
                $out[$key] = ($out[$key] ?? 0.0) + $ca * $cb;
            }
        }
        return array_filter($out, fn($c) => abs($c) >= 1e-12);
    }

    /**
     * Multiply by a constant.
     *
     * @param array $p
     * @param float $k
     * @return array
     */
    public static function scale(array $p, float $k): array {
        return array_map(fn($c) => $c * $k, $p);
    }

    /**
     * Scale to integer coefficients, or null if that needs a denominator above 1000.
     *
     * @param array $p
     * @return array|null
     */
    public static function integer_coefficients(array $p): ?array {
        for ($k = 1; $k <= 1000; $k++) {
            $ok = true;
            budget::spend(1 + (count($p) >> 3));
            foreach ($p as $c) {
                $v = $c * $k;
                if (abs($v - round($v)) > 1e-8 || abs($v) > 1e12) {
                    $ok = false;
                    break;
                }
            }
            if ($ok) {
                return array_map(fn($c) => round($c * $k), $p);
            }
        }
        return null;
    }

    /**
     * Greatest common divisor of the integer coefficients.
     *
     * @param array $p
     * @return float
     */
    public static function content(array $p): float {
        $g = 0.0;
        foreach ($p as $c) {
            $g = number::gcd($g, $c);
        }
        return $g;
    }

    /**
     * Does a variable divide every term?
     *
     * @param array $p
     * @param int $nvars
     * @return bool
     */
    public static function common_variable(array $p, int $nvars): bool {
        for ($i = 0; $i < $nvars; $i++) {
            $all = true;
            foreach (array_keys($p) as $k) {
                if ((int)explode(',', (string)$k)[$i] === 0) {
                    $all = false;
                    break;
                }
            }
            if ($all) {
                return true;
            }
        }
        return false;
    }

    /**
     * Do all terms have the same total degree?
     *
     * @param array $p
     * @return bool
     */
    public static function is_homogeneous(array $p): bool {
        $degrees = array_unique(array_map(fn($k) => array_sum(explode(',', (string)$k)), array_keys($p)));
        return count($degrees) === 1;
    }

    /**
     * Set the second variable of a homogeneous two-variable polynomial to 1.
     *
     * @param array $p
     * @return array Univariate polynomial (keys are single exponents).
     */
    public static function dehomogenise(array $p): array {
        $out = [];
        foreach ($p as $k => $c) {
            $e = explode(',', (string)$k);
            if (count($e) !== 2) {
                return [];
            }
            $out[(string)(int)$e[0]] = ($out[(string)(int)$e[0]] ?? 0.0) + $c;
        }
        return $out;
    }

    /**
     * Does a univariate polynomial with integer coefficients of degree 2 or more have a rational root?
     *
     * @param array $p Keys are exponents.
     * @return bool
     */
    public static function has_rational_root(array $p): bool {
        if (!$p) {
            return false;
        }
        $coeffs = [];
        foreach ($p as $k => $c) {
            $coeffs[(int)$k] = $c;
        }
        $degree = max(array_keys($coeffs));
        if ($degree < 2) {
            return false;
        }
        $low = min(array_keys($coeffs));
        if ($low > 0) {
            return true;
        }
        $a0 = abs($coeffs[0]);
        $an = abs($coeffs[$degree]);
        if ($a0 > 1e6 || $an > 1e6) {
            return false;
        }
        foreach (self::divisors($a0) as $num) {
            foreach (self::divisors($an) as $den) {
                budget::spend(1 + ($degree >> 2));
                foreach ([$num / $den, -$num / $den] as $x) {
                    $value = 0.0;
                    $scale = 0.0;
                    for ($d = $degree; $d >= 0; $d--) {
                        $value = $value * $x + ($coeffs[$d] ?? 0.0);
                        $scale = $scale * abs($x) + abs($coeffs[$d] ?? 0.0);
                    }
                    if (abs($value) <= 1e-9 * max(1.0, $scale)) {
                        return true;
                    }
                }
            }
        }
        return false;
    }

    /**
     * Positive divisors of an integer.
     *
     * @param float $n
     * @return float[]
     */
    private static function divisors(float $n): array {
        $out = [];
        for ($i = 1; $i * $i <= $n; $i++) {
            if (fmod($n, $i) == 0.0) {
                $out[] = (float)$i;
                $out[] = $n / $i;
            }
        }
        return array_unique($out);
    }
}
