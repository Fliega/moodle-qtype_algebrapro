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
                } else if (!self::close($r, $ratio, $tolerance)) {
                    return false;
                }
            } else if (!self::close($va, $vb, $tolerance)) {
                return false;
            }
            $valid++;
        }
        if ($valid >= self::MINVALID || (!$symbols && $valid === 1)) {
            return true;
        }
        // Too few points in the common domain to decide: fall back to structure.
        return simplifier::simplify($a)->signature() === simplifier::simplify($b)->signature();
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
     * Are two numbers equal within a relative tolerance (absolute near zero)?
     *
     * @param float $a
     * @param float $b
     * @param float $tolerance
     * @return bool
     */
    public static function close(float $a, float $b, float $tolerance): bool {
        return abs($a - $b) <= $tolerance * max(1.0, abs($a), abs($b));
    }
}
