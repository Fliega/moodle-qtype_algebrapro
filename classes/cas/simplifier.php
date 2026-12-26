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
 * Light-weight algebraic simplifier.
 *
 * It folds numeric constants with exact rationals, flattens sums and products,
 * collects like terms and equal bases, and removes neutral elements. Terms keep the
 * order the author wrote them in, so that 3x^2 - x + 4 is not reordered on display.
 *
 * Simplification is used for display and to build derivatives; grading never relies
 * on it, because answer tests compare values numerically or the student's own structure.
 *
 * In the result, a difference a - b is a sum with a NEG term and a quotient a / b is a
 * product with the factor b^-1. Rational constants are '/' nodes of two integers.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class simplifier {
    /** @var string[] Functions with zeros at arguments that are not zero, where a tiny result is rounding noise. */
    private const ROOTFUNCTIONS = ['sin', 'cos', 'tan', 'cot', 'ln', 'log', 'log10', 'acos', 'acosh'];

    /**
     * Simplify a tree.
     *
     * @param node $node
     * @return node
     */
    public static function simplify(node $node): node {
        if (!budget::active()) {
            return budget::run(fn() => self::simplify($node));
        }
        budget::spend();
        switch ($node->type) {
            case node::NUM:
                if ($node->value < 0) {
                    return node::neg(node::num(-$node->value));
                }
                return $node->raw === null ? $node : node::num($node->value);
            case node::SYM:
                return $node;
            case node::NEG:
                return self::mul([node::num(-1), self::simplify($node->args[0])]);
            case node::OP:
                return self::operator($node);
            case node::FN:
                return self::func($node);
            case node::LIST:
            case node::EQ:
                return $node->with_args(array_map([self::class, 'simplify'], $node->args));
        }
        return $node;
    }

    /**
     * Simplify an operator node.
     *
     * @param node $node
     * @return node
     */
    private static function operator(node $node): node {
        $args = array_map([self::class, 'simplify'], $node->args);
        switch ($node->value) {
            case '+':
                return self::add($args);
            case '-':
                $terms = [$args[0]];
                for ($i = 1; $i < count($args); $i++) {
                    $terms[] = self::mul([node::num(-1), $args[$i]]);
                }
                return self::add($terms);
            case '*':
                return self::mul($args);
            case '/':
                $factors = [$args[0]];
                for ($i = 1; $i < count($args); $i++) {
                    $factors[] = self::pow($args[$i], node::num(-1));
                }
                return self::mul($factors);
            case '^':
                return self::pow($args[0], $args[1]);
        }
        return $node->with_args($args);
    }

    /**
     * Rational value of a constant node (integer, -integer, p/q), or null.
     *
     * @param node $node
     * @return array|null
     */
    public static function rational(node $node): ?array {
        if ($node->type === node::NUM) {
            return number::from_float($node->value);
        }
        if ($node->type === node::NEG) {
            $r = self::rational($node->args[0]);
            return $r === null ? null : [-$r[0], $r[1]];
        }
        if ($node->is_op('/') && count($node->args) === 2) {
            $a = self::rational($node->args[0]);
            $b = self::rational($node->args[1]);
            if ($a !== null && $b !== null && $b[0] != 0.0) {
                return number::mul($a, [$b[1], $b[0]]);
            }
        }
        return null;
    }

    /**
     * Coefficient value of a constant node: a rational [p, q] or a float, or null.
     *
     * @param node $node
     * @return array|float|null
     */
    private static function constant(node $node): array|float|null {
        $r = self::rational($node);
        if ($r !== null) {
            return $r;
        }
        if ($node->type === node::NUM) {
            return $node->value;
        }
        if ($node->type === node::NEG && $node->args[0]->type === node::NUM) {
            return -$node->args[0]->value;
        }
        return null;
    }

    /**
     * Multiply two coefficients.
     *
     * @param array|float $a
     * @param array|float $b
     * @return array|float
     */
    private static function cmul(array|float $a, array|float $b): array|float {
        if (is_array($a) && is_array($b)) {
            $r = number::mul($a, $b);
            if ($r !== null) {
                return $r;
            }
        }
        return self::cval($a) * self::cval($b);
    }

    /**
     * Add two coefficients.
     *
     * @param array|float $a
     * @param array|float $b
     * @return array|float
     */
    private static function cadd(array|float $a, array|float $b): array|float {
        if (is_array($a) && is_array($b)) {
            $r = number::add($a, $b);
            if ($r !== null) {
                return $r;
            }
        }
        $x = self::cval($a);
        $y = self::cval($b);
        $sum = $x + $y;
        // What is left of 0.1 + 0.2 - 0.3 is rounding noise.
        return abs($sum) <= 4 * PHP_FLOAT_EPSILON * max(abs($x), abs($y)) ? 0.0 : $sum;
    }

    /**
     * Float value of a coefficient.
     *
     * @param array|float $c
     * @return float
     */
    private static function cval(array|float $c): float {
        return is_array($c) ? $c[0] / $c[1] : $c;
    }

    /**
     * Node for a coefficient (always non-negative output is wrapped by the caller).
     *
     * @param array|float $c
     * @return node
     */
    public static function cnode(array|float $c): node {
        if (is_array($c)) {
            $n = abs($c[0]);
            $node = $c[1] == 1.0 ? node::num($n) : node::op('/', node::num($n), node::num($c[1]));
            return $c[0] < 0 ? node::neg($node) : $node;
        }
        return $c < 0 ? node::neg(node::num(-$c)) : node::num($c);
    }

    /**
     * Split a simplified term into a coefficient and the rest.
     *
     * @param node $term
     * @return array [coefficient, node|null]
     */
    private static function split(node $term): array {
        $c = self::constant($term);
        if ($c !== null) {
            return [$c, null];
        }
        if ($term->type === node::NEG) {
            [$c, $rest] = self::split($term->args[0]);
            return [self::cmul($c, [-1.0, 1.0]), $rest];
        }
        if ($term->is_op('*')) {
            $first = self::constant($term->args[0]);
            if ($first !== null) {
                $rest = array_slice($term->args, 1);
                return [$first, count($rest) === 1 ? $rest[0] : node::op('*', ...$rest)];
            }
        }
        return [[1.0, 1.0], $term];
    }

    /**
     * Build a term from a coefficient and a rest.
     *
     * @param array|float $c
     * @param node|null $rest
     * @return node
     */
    private static function term(array|float $c, ?node $rest): node {
        if ($rest === null) {
            return self::cnode($c);
        }
        $v = self::cval($c);
        if ($v == 1.0) {
            return $rest;
        }
        if ($v == -1.0) {
            return node::neg($rest);
        }
        $abs = is_array($c) ? [abs($c[0]), $c[1]] : abs($c);
        $factors = $rest->is_op('*') ? $rest->args : [$rest];
        $product = node::op('*', self::cnode($abs), ...$factors);
        return $v < 0 ? node::neg($product) : $product;
    }

    /**
     * Simplify a sum of simplified terms.
     *
     * @param node[] $terms
     * @return node
     */
    public static function add(array $terms): node {
        $flat = [];
        foreach ($terms as $t) {
            if ($t->is_op('+')) {
                array_push($flat, ...$t->args);
            } else {
                $flat[] = $t;
            }
        }
        if (array_filter($flat, fn(node $t) => $t->type === node::LIST)) {
            return node::op('+', ...$flat);
        }
        budget::spend(count($flat));
        $groups = [];
        $constant = [0.0, 1.0];
        $hasconstant = false;
        foreach ($flat as $t) {
            [$c, $rest] = self::split($t);
            if ($rest === null) {
                $constant = self::cadd($constant, $c);
                $hasconstant = true;
                continue;
            }
            $key = $rest->signature();
            budget::spend(strlen($key) >> 4);
            if (isset($groups[$key])) {
                $groups[$key][0] = self::cadd($groups[$key][0], $c);
            } else {
                $groups[$key] = [$c, $rest];
            }
        }
        $out = [];
        foreach ($groups as [$c, $rest]) {
            if (self::cval($c) != 0.0) {
                $out[] = self::term($c, $rest);
            }
        }
        if ($hasconstant && self::cval($constant) != 0.0) {
            $out[] = self::cnode($constant);
        }
        if (!$out) {
            return node::num(0);
        }
        return count($out) === 1 ? $out[0] : node::op('+', ...$out);
    }

    /**
     * Simplify a product of simplified factors.
     *
     * @param node[] $factors
     * @return node
     */
    public static function mul(array $factors): node {
        $coeff = [1.0, 1.0];
        $flat = [];
        $stack = array_reverse($factors);
        while ($stack) {
            $f = array_pop($stack);
            if ($f->is_op('*')) {
                array_push($stack, ...array_reverse($f->args));
                continue;
            }
            if ($f->type === node::NEG) {
                $coeff = self::cmul($coeff, [-1.0, 1.0]);
                $stack[] = $f->args[0];
                continue;
            }
            $c = self::constant($f);
            if ($c !== null) {
                $coeff = self::cmul($coeff, $c);
                continue;
            }
            $flat[] = $f;
        }
        budget::spend(count($flat));
        if (self::cval($coeff) == 0.0) {
            return node::num(0);
        }
        if (array_filter($flat, fn(node $f) => $f->type === node::LIST)) {
            // Matrix products are not commutative: keep them as they are.
            $out = self::cval($coeff) == 1.0 ? $flat : array_merge([self::cnode($coeff)], $flat);
            return count($out) === 1 ? $out[0] : node::op('*', ...$out);
        }
        // Combine equal bases: x * x^2 = x^3.
        $bases = [];
        foreach ($flat as $f) {
            if ($f->is_op('^')) {
                $base = $f->args[0];
                $exp = $f->args[1];
            } else {
                $base = $f;
                $exp = node::num(1);
            }
            $key = $base->signature();
            budget::spend(strlen($key) >> 4);
            $ce = self::constant($exp);
            if (isset($bases[$key]) && $ce !== null && $bases[$key][2] !== null) {
                $bases[$key][2] = self::cadd($bases[$key][2], $ce);
                $bases[$key][1] = self::cnode($bases[$key][2]);
            } else if (isset($bases[$key])) {
                $bases[$key . '#' . count($bases)] = [$base, $exp, $ce];
            } else {
                $bases[$key] = [$base, $exp, $ce];
            }
        }
        $out = [];
        foreach ($bases as [$base, $exp, $ce]) {
            $p = self::pow($base, $exp);
            $c = self::constant($p);
            if ($c !== null) {
                $coeff = self::cmul($coeff, $c);
                continue;
            }
            if ($p->is_op('*')) {
                // A distributed power such as (2x)^2 may produce a numeric factor.
                [$pc, $prest] = self::split($p);
                $coeff = self::cmul($coeff, $pc);
                if ($prest !== null) {
                    array_push($out, ...($prest->is_op('*') ? $prest->args : [$prest]));
                }
                continue;
            }
            $out[] = $p;
        }
        if (self::cval($coeff) == 0.0) {
            return node::num(0);
        }
        if (!$out) {
            return self::cnode($coeff);
        }
        $rest = count($out) === 1 ? $out[0] : node::op('*', ...$out);
        return self::term($coeff, $rest);
    }

    /**
     * Simplify a power of simplified operands.
     *
     * @param node $base
     * @param node $exp
     * @return node
     */
    public static function pow(node $base, node $exp): node {
        $e = self::constant($exp);
        $ev = $e === null ? null : self::cval($e);
        if ($ev !== null) {
            if ($ev == 0.0) {
                return node::num(1);
            }
            if ($ev == 1.0) {
                return $base;
            }
        }
        $b = self::rational($base);
        if ($b !== null) {
            if ($b[0] == 1.0 && $b[1] == 1.0) {
                return node::num(1);
            }
            if ($b[0] == 0.0 && $ev !== null && $ev > 0) {
                return node::num(0);
            }
            if ($ev !== null && number::is_int($ev) && abs($ev) <= 64) {
                $r = number::pow($b, (int)$ev);
                if ($r !== null) {
                    return self::cnode($r);
                }
            }
            if ($ev !== null && $b[0] > 0) {
                // Exact roots, such as the square root of 4 or the cube root of 8/27.
                $n = $b[0] ** $ev;
                $d = $b[1] ** $ev;
                if (round($n) >= 1 && round($d) >= 1 && abs($n - round($n)) < 1e-9 && abs($d - round($d)) < 1e-9) {
                    $r = number::rat(round($n), round($d));
                    if ($r !== null) {
                        return self::cnode($r);
                    }
                }
            }
        }
        if ($ev !== null && number::is_int($ev)) {
            if ($base->is_op('^')) {
                $inner = self::constant($base->args[1]);
                $product = self::mul([$base->args[1], $exp]);
                if ($inner !== null || number::is_int($ev)) {
                    return self::pow($base->args[0], $product);
                }
            }
            if ($base->type === node::NEG) {
                $p = self::pow($base->args[0], $exp);
                return fmod(abs($ev), 2.0) == 1.0 ? self::mul([node::num(-1), $p]) : $p;
            }
            if ($base->is_op('*') && abs($ev) <= 16) {
                $factors = [];
                foreach ($base->args as $f) {
                    $factors[] = self::pow($f, $exp);
                }
                return self::mul($factors);
            }
        }
        return node::op('^', $base, $exp);
    }

    /**
     * Simplify a function call: simplify the arguments and fold exact integer results.
     *
     * @param node $node
     * @return node
     */
    private static function func(node $node): node {
        $args = array_map([self::class, 'simplify'], $node->args);
        $node = $node->with_args($args);
        if (
            functions::arity($node->value, false) === null
                && !in_array($node->value, ['sign', 'floor', 'ceil', 'round', 'min', 'max', 'mod', 'gcd', 'lcm',
                    'fact', 'binomial', 'sigfigs'], true)
        ) {
            return $node;
        }
        $values = [];
        foreach ($args as $a) {
            $v = evaluator::try_constant($a);
            if ($v === null) {
                return $node;
            }
            $values[] = $v;
        }
        $v = functions::evaluate($node->value, $values);
        // Close to zero, only sin(pi) and the like are rounding noise; exp(-30), sqrt(10^-26) and sin(10^-13) are values.
        $small = $v != 0.0 && round($v) == 0.0
            && (!in_array($node->value, self::ROOTFUNCTIONS, true) || abs($values[0]) < 1e-6);
        if (is_finite($v) && abs($v - round($v)) < 1e-12 && abs($v) < 1e12 && !$small) {
            return self::cnode([round($v) + 0.0, 1.0]);
        }
        if ($node->value === 'sigfigs' || $node->value === 'round') {
            return self::cnode($v);
        }
        if ($node->value === 'sqrt') {
            $r = self::rational($args[0]);
            if ($r !== null && $r[0] > 0) {
                $n = sqrt($r[0]);
                $d = sqrt($r[1]);
                if (floor($n) == $n && floor($d) == $d) {
                    return self::cnode(number::rat($n, $d));
                }
            }
        }
        return $node;
    }
}
