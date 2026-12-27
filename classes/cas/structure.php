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
 * Checks on the form of an expression: expanded, factored, and the
 * commutative-associative signature.
 *
 * These checks look at the expression exactly as the student typed it.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class structure {
    /**
     * Is the expression a sum (or difference)?
     *
     * @param node $n
     * @return bool
     */
    private static function is_sum(node $n): bool {
        return $n->is_op('+') || $n->is_op('-');
    }

    /**
     * Does the tree contain a non-constant symbol?
     *
     * @param node $n
     * @return bool
     */
    private static function has_variable(node $n): bool {
        return (bool)array_diff($n->symbols(), array_keys(functions::CONSTANTS));
    }

    /**
     * Is the expression in expanded form?
     *
     * Rejects products with a sum factor, (x+1)^2 and -(x+1). Quotients are checked in
     * the numerator only; (x+1)/2 counts as not expanded.
     *
     * @param node $n
     * @return bool
     */
    public static function is_expanded(node $n): bool {
        if ($n->type === node::NEG && self::is_sum($n->args[0]) && self::has_variable($n->args[0])) {
            return false;
        }
        if ($n->is_op('*')) {
            foreach ($n->args as $f) {
                $inner = $f->type === node::NEG ? $f->args[0] : $f;
                if (self::is_sum($inner) && self::has_variable($inner)) {
                    return false;
                }
            }
        }
        if ($n->is_op('/')) {
            $numerator = $n->args[0];
            if (self::is_sum($numerator) && self::has_variable($numerator) && !self::has_variable($n->args[1])) {
                return false;
            }
        }
        if ($n->is_op('^') && self::is_sum($n->args[0]) && self::has_variable($n->args[0])) {
            $e = evaluator::try_constant($n->args[1]);
            if ($e !== null && number::is_int($e) && $e >= 2) {
                return false;
            }
        }
        foreach ($n->args as $arg) {
            if (!self::is_expanded($arg)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Is the expression in factored form?
     *
     * @param node $n
     * @return string|null Null if factored, otherwise a reason: 'commonfactor', 'reducible' or 'notproduct'.
     */
    public static function factored_problem(node $n): ?string {
        $factors = [];
        self::collect_factors($n, $factors);
        foreach ($factors as $f) {
            $problem = self::factor_problem($f);
            if ($problem !== null) {
                return $problem;
            }
        }
        return null;
    }

    /**
     * Collect the factors of a product, quotient or power.
     *
     * @param node $n
     * @param node[] $out
     */
    private static function collect_factors(node $n, array &$out): void {
        if ($n->type === node::NEG) {
            self::collect_factors($n->args[0], $out);
            return;
        }
        if ($n->is_op('*') || $n->is_op('/')) {
            foreach ($n->args as $a) {
                self::collect_factors($a, $out);
            }
            return;
        }
        if ($n->is_op('^')) {
            $e = evaluator::try_constant($n->args[1]);
            if ($e !== null) {
                self::collect_factors($n->args[0], $out);
                return;
            }
        }
        $out[] = $n;
    }

    /**
     * Check one factor.
     *
     * @param node $f
     * @return string|null
     */
    private static function factor_problem(node $f): ?string {
        if (!self::is_sum($f)) {
            return null;
        }
        $vars = array_values(array_diff($f->symbols(), array_keys(functions::CONSTANTS)));
        if (!$vars) {
            return null;
        }
        $poly = polynomial::from_node($f, $vars);
        if ($poly === null) {
            // Not a polynomial (functions, roots): nothing more can be checked.
            return null;
        }
        $poly = polynomial::integer_coefficients($poly);
        if ($poly === null) {
            return null;
        }
        if (count($poly) <= 1) {
            return null;
        }
        if (polynomial::content($poly) > 1) {
            return 'commonfactor';
        }
        if (polynomial::common_variable($poly, count($vars))) {
            return 'commonfactor';
        }
        if (count($vars) === 1) {
            return polynomial::has_rational_root($poly) ? 'reducible' : null;
        }
        if (polynomial::is_homogeneous($poly)) {
            // A homogeneous polynomial factors exactly when its dehomogenised form does.
            $uni = polynomial::dehomogenise($poly);
            return polynomial::has_rational_root($uni) ? 'reducible' : null;
        }
        return null;
    }

    /**
     * Commutative-associative signature: equal for a+b and b+a, different for x+x and 2x.
     *
     * @param node $n
     * @return string
     */
    public static function comass_signature(node $n): string {
        switch ($n->type) {
            case node::NUM:
                return $n->value < 0 ? 'neg(' . number::format(-$n->value) . ')' : number::format($n->value);
            case node::SYM:
                return $n->value;
            case node::NEG:
                return 'neg(' . self::comass_signature($n->args[0]) . ')';
            case node::OP:
                if ($n->value === '+' || $n->value === '-') {
                    $terms = [];
                    self::flatten_sum($n, false, $terms);
                    sort($terms);
                    return '+(' . implode(',', $terms) . ')';
                }
                if ($n->value === '*' || $n->value === '/') {
                    $factors = [];
                    $signs = self::flatten_product($n, false, $factors);
                    sort($factors);
                    // A sign belongs to the whole product: -2*x, -(2*x) and 2*(-x) differ only in where it is written.
                    return str_repeat('neg(', $signs) . '*(' . implode(',', $factors) . ')' . str_repeat(')', $signs);
                }
                return '^(' . self::comass_signature($n->args[0]) . ',' . self::comass_signature($n->args[1]) . ')';
            default:
                return $n->type . ':' . ($n->value ?? '') . '(' .
                    implode(',', array_map([self::class, 'comass_signature'], $n->args)) . ')';
        }
    }

    /**
     * Flatten a sum into term signatures.
     *
     * @param node $n
     * @param bool $negate
     * @param string[] $out
     */
    private static function flatten_sum(node $n, bool $negate, array &$out): void {
        if ($n->is_op('+') || $n->is_op('-')) {
            foreach ($n->args as $i => $a) {
                self::flatten_sum($a, $negate xor ($n->value === '-' && $i > 0), $out);
            }
            return;
        }
        $sig = self::comass_signature($n);
        $out[] = $negate ? 'neg(' . $sig . ')' : $sig;
    }

    /**
     * Flatten a product into factor signatures.
     *
     * @param node $n
     * @param bool $invert
     * @param string[] $out
     * @return int Number of minus signs taken out of the factors.
     */
    private static function flatten_product(node $n, bool $invert, array &$out): int {
        if ($n->type === node::NEG) {
            return 1 + self::flatten_product($n->args[0], $invert, $out);
        }
        if ($n->is_num() && $n->value < 0) {
            return 1 + self::flatten_product(node::num(-$n->value), $invert, $out);
        }
        if ($n->is_op('*') || $n->is_op('/')) {
            $signs = 0;
            foreach ($n->args as $i => $a) {
                $signs += self::flatten_product($a, $invert xor ($n->value === '/' && $i > 0), $out);
            }
            return $signs;
        }
        $sig = self::comass_signature($n);
        $out[] = $invert ? 'inv(' . $sig . ')' : $sig;
        return 0;
    }
}
