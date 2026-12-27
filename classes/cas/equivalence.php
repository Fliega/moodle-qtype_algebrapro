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
 * Algebraic equivalence by numerical probing.
 *
 * Both expressions are evaluated at pseudo-random points; points where either side is
 * undefined (isolated singularities, outside the domain of a logarithm) are skipped.
 * The probe points are derived from a hash of the two expressions, so a regrade always
 * gives the same verdict, while different questions are probed at different points.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class equivalence {
    /** @var float Share of a value that is rounding noise: 1.05 is within 0.05 of 1, although 1.05 - 1 > 0.05 for a computer. */
    public const ROUNDING = 1e-12;
    /** @var int Number of agreeing points required. */
    public const PROBES = 16;
    /** @var int Maximum points tried. */
    private const MAXTRIES = 96;
    /** @var int Minimum valid points for a positive verdict. */
    private const MINVALID = 6;

    /**
     * Are two expressions algebraically equivalent?
     *
     * Lists and matrices are compared entry by entry. Equations are equivalent when
     * their residuals (lhs - rhs) are non-zero constant multiples of each other.
     *
     * @param node $a
     * @param node $b
     * @param float $tolerance Relative tolerance.
     * @return bool
     * @throws cas_exception When one side is a list and the other is not.
     */
    public static function equivalent(node $a, node $b, float $tolerance = 1e-5): bool {
        if ($a->type === node::LIST || $b->type === node::LIST) {
            if ($a->type !== node::LIST || $b->type !== node::LIST || count($a->args) !== count($b->args)) {
                return false;
            }
            foreach ($a->args as $i => $item) {
                if (!self::equivalent($item, $b->args[$i], $tolerance)) {
                    return false;
                }
            }
            return true;
        }
        if ($a->type === node::EQ || $b->type === node::EQ) {
            if ($a->type !== node::EQ || $b->type !== node::EQ) {
                return false;
            }
            return self::proportional(
                node::op('-', $a->args[0], $a->args[1]),
                node::op('-', $b->args[0], $b->args[1]),
                $tolerance
            );
        }
        $result = self::compare($a, $b, $tolerance, null);
        return $result;
    }

    /**
     * Are two expressions non-zero constant multiples of each other?
     *
     * @param node $a
     * @param node $b
     * @param float $tolerance
     * @return bool
     */
    public static function proportional(node $a, node $b, float $tolerance): bool {
        return self::compare($a, $b, $tolerance, 'ratio');
    }

    /**
     * Probe two scalar expressions.
     *
     * @param node $a
     * @param node $b
     * @param float $tolerance
     * @param string|null $mode Null for equality, 'ratio' for proportionality.
     * @return bool
     */
    private static function compare(node $a, node $b, float $tolerance, ?string $mode): bool {
        $symbols = array_values(array_diff(
            array_unique(array_merge($a->symbols(), $b->symbols())),
            array_keys(functions::CONSTANTS)
        ));
        sort($symbols);
        $random = new \Random\Randomizer(new \Random\Engine\Mt19937(crc32($a->signature() . '|' . $b->signature())));
        $valid = 0;
        $ratio = null;
        $points = [];
        $difference = 0.0;
        $size = 0.0;
        $tries = $symbols ? self::MAXTRIES : 1;
        // One evaluation visits every node, but is much cheaper than a rewriting step.
        $work = 1 + (($a->size() + $b->size()) >> 3);
        for ($t = 0; $t < $tries && $valid < self::PROBES; $t++) {
            budget::spend($work);
            $point = [];
            foreach ($symbols as $i => $s) {
                $point[$s] = self::probe_value($random, $t + $i);
            }
            try {
                $va = evaluator::evaluate($a, $point);
                $vb = evaluator::evaluate($b, $point);
            } catch (cas_exception $e) {
                return false;
            }
            if (!is_finite($va) || !is_finite($vb)) {
                if (!$symbols) {
                    // Two constants: equal only if both are the same infinity.
                    return $va === $vb && !is_nan($va);
                }
                continue;
            }
            if ($mode === 'ratio') {
                if (abs($va) < 1e-12 && abs($vb) < 1e-12) {
                    continue;
                }
                if (abs($vb) < 1e-12 || abs($va) < 1e-12) {
                    return false;
                }
                $r = $va / $vb;
                if ($ratio === null) {
                    $ratio = $r;
                } else if (abs($r - $ratio) > self::allowed(max(abs($r), abs($ratio)), $tolerance)) {
                    return false;
                }
            } else if (!self::close($va, $vb, $tolerance)) {
                return false;
            } else {
                $points[] = $point;
                $difference = max($difference, abs($va - $vb));
                $size = max($size, abs($va), abs($vb));
            }
            $valid++;
        }
        if ($valid >= self::MINVALID || (!$symbols && $valid === 1)) {
            if ($size >= 1.0 || $difference <= self::allowed($size, $tolerance)) {
                return true;
            }
            // Rounding errors of the calculation count too: they are relative to the largest number that occurs in it.
            // So sin(pi) is 0, but 1.6*10^-19 is neither 0 nor 9.1*10^-31.
            foreach ($points as $point) {
                budget::spend($work);
                $size = max($size, self::magnitude($a, $point), self::magnitude($b, $point));
            }
            return $difference <= ($tolerance + self::ROUNDING) * $size;
        }
        // Too few points in the common domain to decide: fall back to structure.
        return simplifier::simplify($a)->signature() === simplifier::simplify($b)->signature();
    }

    /**
     * Largest number that occurs while an expression is evaluated, where parts can cancel each other.
     *
     * @param node $n
     * @param float[] $point Values of the variables.
     * @return float
     */
    private static function magnitude(node $n, array $point): float {
        $value = abs(evaluator::evaluate($n, $point));
        if (!$n->args) {
            return $value;
        }
        $parts = array_map(fn(node $arg) => self::magnitude($arg, $point), $n->args);
        if ($n->type === node::NEG || $n->is_op('+') || $n->is_op('-')) {
            return max($parts);
        }
        if ($n->is_op('*')) {
            return array_product($parts);
        }
        if ($n->is_op('/')) {
            foreach (array_slice($n->args, 1) as $divisor) {
                $parts[0] /= abs(evaluator::evaluate($divisor, $point));
            }
            return $parts[0];
        }
        if ($n->is_op('^')) {
            $exponent = evaluator::evaluate($n->args[1], $point);
            return $exponent > 0 ? $parts[0] ** $exponent : $value;
        }
        return match ($n->value) {
            'sqrt' => sqrt($parts[0]),
            'sin', 'cos', 'tan', 'cot', 'asin', 'acos', 'atan', 'sinh', 'tanh', 'asinh', 'acosh', 'atanh',
            'ln', 'log', 'log10', 'abs' => max($value, $parts[0]),
            default => $value,
        };
    }

    /**
     * A probe value: alternately small positive and mixed-sign values away from 0 and 1.
     *
     * @param \Random\Randomizer $random
     * @param int $k
     * @return float
     */
    private static function probe_value(\Random\Randomizer $random, int $k): float {
        $u = random_variables::next_float($random);
        if ($k % 3 === 0) {
            return 0.15 + 2.6 * $u;
        }
        if ($k % 3 === 1) {
            return -2.9 + 5.8 * $u;
        }
        return 1.3 + 3.4 * $u;
    }

    /**
     * Largest difference between two numbers that count as equal.
     *
     * The tolerance is relative above 1 and absolute below, but small numbers may differ by at most a thousandth, or by
     * the tolerance if that is more. So 0.01667 is 1/60, but 0 is not 6.6*10^-34.
     *
     * @param float $size Absolute value of the larger number.
     * @param float $tolerance
     * @return float
     */
    private static function allowed(float $size, float $tolerance): float {
        return max($tolerance * $size, min($tolerance, $size / 1000)) + self::ROUNDING * $size;
    }

    /**
     * Are two numbers equal within a relative tolerance (absolute near zero)?
     *
     * @param float $a
     * @param float $b
     * @param float $tolerance
     * @return bool
     */
    public static function close(float $a, float $b, float $tolerance): bool {
        return abs($a - $b) <= ($tolerance + self::ROUNDING) * max(1.0, abs($a), abs($b));
    }
}
