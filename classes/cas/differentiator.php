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
 * Exact symbolic differentiation of an AST.
 *
 * Implements the sum, product, quotient, power and chain rules for every function
 * the CAS knows. The result is simplified.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class differentiator {
    /**
     * Differentiate an expression.
     *
     * @param node $f
     * @param string $x Variable name.
     * @param int $order Order of the derivative (1 to 10).
     * @return node
     * @throws cas_exception
     */
    public static function diff(node $f, string $x, int $order = 1): node {
        if ($order < 0 || $order > 10) {
            throw new cas_exception('difforder');
        }
        return budget::run(function () use ($f, $x, $order): node {
            for ($i = 0; $i < $order; $i++) {
                $f = simplifier::simplify(self::d($f, $x));
            }
            return $f;
        });
    }

    /**
     * Derivative without final simplification.
     *
     * @param node $f
     * @param string $x
     * @return node
     */
    private static function d(node $f, string $x): node {
        budget::spend();
        if (!$f->depends_on($x)) {
            return node::num(0);
        }
        switch ($f->type) {
            case node::SYM:
                return node::num(1);
            case node::NEG:
                return node::neg(self::d($f->args[0], $x));
            case node::LIST:
            case node::EQ:
                return $f->with_args(array_map(fn(node $a) => self::d($a, $x), $f->args));
            case node::OP:
                return self::d_op($f, $x);
            case node::FN:
                return self::d_fn($f, $x);
        }
        return node::num(0);
    }

    /**
     * Derivative of an operator node.
     *
     * @param node $f
     * @param string $x
     * @return node
     */
    private static function d_op(node $f, string $x): node {
        $a = $f->args;
        switch ($f->value) {
            case '+':
            case '-':
                return node::op($f->value, ...array_map(fn(node $t) => self::d($t, $x), $a));
            case '*':
                // Product rule for n factors: sum over i of (f_i' * product of the others).
                $terms = [];
                foreach ($a as $i => $factor) {
                    if (!$factor->depends_on($x)) {
                        continue;
                    }
                    budget::spend(count($a));
                    $others = $a;
                    $others[$i] = self::d($factor, $x);
                    $terms[] = node::op('*', ...$others);
                }
                return count($terms) === 1 ? $terms[0] : node::op('+', ...$terms);
            case '/':
                $u = $a[0];
                $v = count($a) === 2 ? $a[1] : node::op('*', ...array_slice($a, 1));
                return node::op(
                    '/',
                    node::op('-', node::op('*', self::d($u, $x), $v), node::op('*', $u, self::d($v, $x))),
                    node::op('^', $v, node::num(2))
                );
            case '^':
                [$u, $v] = $a;
                if (!$v->depends_on($x)) {
                    // Power rule with chain rule: v * u^(v-1) * u'.
                    return node::op('*', $v, node::op('^', $u, node::op('-', $v, node::num(1))), self::d($u, $x));
                }
                if (!$u->depends_on($x)) {
                    // Exponential: u^v * ln(u) * v'.
                    $lnu = ($u->type === node::SYM && $u->value === 'e') ? node::num(1) : node::fn('ln', $u);
                    return node::op('*', $f, $lnu, self::d($v, $x));
                }
                // General case: u^v * (v' ln(u) + v u'/u).
                return node::op('*', $f, node::op(
                    '+',
                    node::op('*', self::d($v, $x), node::fn('ln', $u)),
                    node::op('/', node::op('*', $v, self::d($u, $x)), $u)
                ));
        }
        throw new cas_exception('nodiff', (string)$f->value);
    }

    /**
     * Derivative of a function call (chain rule).
     *
     * @param node $f
     * @param string $x
     * @return node
     */
    private static function d_fn(node $f, string $x): node {
        $u = $f->args[0] ?? node::num(0);
        $du = self::d($u, $x);
        $two = node::num(2);
        $one = node::num(1);
        switch ($f->value) {
            case 'sin':
                $outer = node::fn('cos', $u);
                break;
            case 'cos':
                $outer = node::neg(node::fn('sin', $u));
                break;
            case 'tan':
                $outer = node::op('^', node::fn('sec', $u), $two);
                break;
            case 'sec':
                $outer = node::op('*', node::fn('sec', $u), node::fn('tan', $u));
                break;
            case 'csc':
                $outer = node::neg(node::op('*', node::fn('csc', $u), node::fn('cot', $u)));
                break;
            case 'cot':
                $outer = node::neg(node::op('^', node::fn('csc', $u), $two));
                break;
            case 'asin':
                $outer = node::op('/', $one, node::fn('sqrt', node::op('-', $one, node::op('^', $u, $two))));
                break;
            case 'acos':
                $outer = node::neg(node::op('/', $one, node::fn('sqrt', node::op('-', $one, node::op('^', $u, $two)))));
                break;
            case 'atan':
                $outer = node::op('/', $one, node::op('+', $one, node::op('^', $u, $two)));
                break;
            case 'sinh':
                $outer = node::fn('cosh', $u);
                break;
            case 'cosh':
                $outer = node::fn('sinh', $u);
                break;
            case 'tanh':
                $outer = node::op('-', $one, node::op('^', node::fn('tanh', $u), $two));
                break;
            case 'asinh':
                $outer = node::op('/', $one, node::fn('sqrt', node::op('+', node::op('^', $u, $two), $one)));
                break;
            case 'acosh':
                $outer = node::op('/', $one, node::fn('sqrt', node::op('-', node::op('^', $u, $two), $one)));
                break;
            case 'atanh':
                $outer = node::op('/', $one, node::op('-', $one, node::op('^', $u, $two)));
                break;
            case 'sqrt':
                $outer = node::op('/', $one, node::op('*', $two, node::fn('sqrt', $u)));
                break;
            case 'ln':
                $outer = node::op('/', $one, $u);
                break;
            case 'log':
                if (count($f->args) === 2) {
                    if ($f->args[1]->depends_on($x)) {
                        throw new cas_exception('nodiff', 'log');
                    }
                    $outer = node::op('/', $one, node::op('*', $u, node::fn('ln', $f->args[1])));
                } else {
                    $outer = node::op('/', $one, $u);
                }
                break;
            case 'log10':
                $outer = node::op('/', $one, node::op('*', $u, node::fn('ln', node::num(10))));
                break;
            case 'exp':
                $outer = $f;
                break;
            case 'abs':
                $outer = node::fn('sign', $u);
                break;
            default:
                throw new cas_exception('nodiff', (string)$f->value);
        }
        return node::op('*', $outer, $du);
    }
}
