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
 * Numeric evaluation of an AST at a point.
 *
 * Undefined results (division by zero, logarithm of a negative number) are returned
 * as NAN rather than thrown, so that callers probing many points can skip them.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class evaluator {
    /**
     * Evaluate an expression.
     *
     * @param node $node
     * @param float[] $values Values of the free symbols, by name.
     * @return float
     * @throws cas_exception When a symbol has no value or the expression is not a scalar.
     */
    public static function evaluate(node $node, array $values = []): float {
        switch ($node->type) {
            case node::NUM:
                return $node->value;
            case node::SYM:
                if (array_key_exists($node->value, $values)) {
                    return $values[$node->value];
                }
                if (array_key_exists($node->value, functions::CONSTANTS)) {
                    return functions::CONSTANTS[$node->value];
                }
                throw new cas_exception('unbound', $node->value);
            case node::NEG:
                return -self::evaluate($node->args[0], $values);
            case node::OP:
                return self::operator($node, $values);
            case node::FN:
                $args = [];
                foreach ($node->args as $arg) {
                    $args[] = self::evaluate($arg, $values);
                }
                if (
                    in_array($node->value, ['diff', 'subst', 'expand', 'det', 'transpose', 'inv', 'matmul'], true)
                        || in_array($node->value, functions::RANDOM, true)
                ) {
                    throw new cas_exception('notevaluable', $node->value);
                }
                if (functions::arity($node->value, true) === null) {
                    throw new cas_exception('unknownfunction', $node->value);
                }
                return functions::evaluate($node->value, $args);
            case node::EQ:
                // An equation evaluates to its residual lhs - rhs.
                return self::evaluate($node->args[0], $values) - self::evaluate($node->args[1], $values);
            default:
                throw new cas_exception('notscalar');
        }
    }

    /**
     * Evaluate an operator node.
     *
     * @param node $node
     * @param float[] $values
     * @return float
     */
    private static function operator(node $node, array $values): float {
        $op = $node->value;
        $first = self::evaluate($node->args[0], $values);
        $count = count($node->args);
        if ($op === '^') {
            $exp = self::evaluate($node->args[1], $values);
            return self::power($first, $exp);
        }
        $result = $first;
        for ($i = 1; $i < $count; $i++) {
            $v = self::evaluate($node->args[$i], $values);
            switch ($op) {
                case '+':
                    $result += $v;
                    break;
                case '-':
                    $result -= $v;
                    break;
                case '*':
                    $result *= $v;
                    break;
                case '/':
                    if ($v == 0.0) {
                        return NAN;
                    }
                    $result /= $v;
                    break;
            }
        }
        return $result;
    }

    /**
     * Real power, with odd roots of negative numbers defined (cube root of -8 is -2).
     *
     * @param float $base
     * @param float $exp
     * @return float
     */
    public static function power(float $base, float $exp): float {
        if ($base == 0.0 && $exp < 0) {
            return NAN;
        }
        if ($base < 0 && !number::is_int($exp)) {
            // Accept rational exponents with an odd denominator such as 1/3 or 2/3.
            foreach ([3, 5, 7, 9] as $den) {
                $num = $exp * $den;
                if (abs($num - round($num)) < 1e-9) {
                    $root = -(abs($base) ** (1 / $den));
                    return $root ** round($num);
                }
            }
            return NAN;
        }
        return $base ** $exp;
    }

    /**
     * Try to evaluate an expression without free symbols.
     *
     * @param node $node
     * @return float|null Null when the expression is not a number.
     */
    public static function try_constant(node $node): ?float {
        try {
            $v = self::evaluate($node, []);
            return is_finite($v) ? $v : null;
        } catch (cas_exception $e) {
            return null;
        }
    }
}
