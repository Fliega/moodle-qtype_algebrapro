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
 * Expands products and integer powers of sums: (x+1)^2 becomes x^2 + 2x + 1.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class expander {
    /** @var int Largest number of terms an expansion may produce. */
    private const MAXTERMS = 2000;

    /**
     * Expand an expression.
     *
     * @param node $n
     * @return node
     * @throws cas_exception When the expansion would be too large.
     */
    public static function expand(node $n): node {
        return budget::run(fn() => simplifier::simplify(self::e(simplifier::simplify($n))));
    }

    /**
     * Recursive worker on a simplified tree.
     *
     * @param node $n
     * @return node
     */
    private static function e(node $n): node {
        if (!$n->args) {
            return $n;
        }
        $args = array_map([self::class, 'e'], $n->args);
        $n = $n->with_args($args);
        if ($n->type === node::NEG) {
            return self::product([node::num(-1), $args[0]]);
        }
        if ($n->is_op('*')) {
            return self::product($args);
        }
        if ($n->is_op('^')) {
            [$base, $exp] = $args;
            $r = simplifier::rational($exp);
            if ($r !== null && $r[1] == 1.0 && $r[0] >= 2 && $r[0] <= 12 && ($base->is_op('+') || $base->is_op('-'))) {
                return self::product(array_fill(0, (int)$r[0], $base));
            }
        }
        return $n;
    }

    /**
     * Multiply out a list of factors.
     *
     * @param node[] $factors
     * @return node
     */
    private static function product(array $factors): node {
        $terms = [[]];
        foreach ($factors as $f) {
            $f = simplifier::simplify($f);
            $summands = $f->is_op('+') ? $f->args : [$f];
            if (count($terms) * count($summands) > self::MAXTERMS) {
                throw new cas_exception('toolarge');
            }
            $next = [];
            foreach ($terms as $t) {
                budget::spend(count($summands) * (1 + (count($t) >> 4)));
                foreach ($summands as $s) {
                    $next[] = array_merge($t, [$s]);
                }
            }
            $terms = $next;
        }
        $sum = [];
        foreach ($terms as $t) {
            $sum[] = simplifier::mul($t);
        }
        return simplifier::add($sum);
    }
}
