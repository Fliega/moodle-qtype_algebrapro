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
 * Symbolic matrices: [[a, b], [c, d]] with expression entries.
 *
 * Provides element-wise arithmetic, scalar multiples, the matrix product (matmul),
 * transpose, determinant (cofactor expansion) and inverse (adjugate / determinant)
 * for matrices up to 6x6.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class matrix_engine {
    /** @var int Largest supported dimension for det and inv. */
    private const MAXDIM = 6;

    /**
     * Rows of a matrix as arrays of nodes.
     *
     * @param node $m
     * @return node[][]
     * @throws cas_exception
     */
    public static function rows(node $m): array {
        if (!$m->is_matrix()) {
            throw new cas_exception('notmatrix');
        }
        return array_map(fn(node $row) => $row->args, $m->args);
    }

    /**
     * Build a matrix node from rows.
     *
     * @param node[][] $rows
     * @return node
     */
    public static function from_rows(array $rows): node {
        return node::list(array_map(fn(array $row) => node::list($row), $rows));
    }

    /**
     * Dimensions [rows, columns] of a matrix.
     *
     * @param node $m
     * @return int[]
     */
    public static function dims(node $m): array {
        $rows = self::rows($m);
        return [count($rows), count($rows[0])];
    }

    /**
     * Arithmetic where at least one operand is a list or matrix.
     *
     * @param string $op
     * @param node[] $args Resolved operands.
     * @return node
     * @throws cas_exception
     */
    public static function arithmetic(string $op, array $args): node {
        if (!budget::active()) {
            return budget::run(fn() => self::arithmetic($op, $args));
        }
        if ($op === '^') {
            [$base, $exp] = $args;
            $e = evaluator::try_constant($exp);
            if ($base->is_matrix() && $e !== null && number::is_int($e)) {
                if ($e == -1.0) {
                    return self::inverse($base);
                }
                if ($e >= 1 && $e <= 10) {
                    $result = $base;
                    for ($i = 1; $i < $e; $i++) {
                        $result = self::product($result, $base);
                    }
                    return $result;
                }
            }
            throw new cas_exception('matrixop', $op);
        }
        $result = array_shift($args);
        foreach ($args as $next) {
            $result = self::pair($op, $result, $next);
        }
        return $result;
    }

    /**
     * Element-wise operation on two operands, broadcasting scalars.
     *
     * @param string $op
     * @param node $a
     * @param node $b
     * @return node
     */
    private static function pair(string $op, node $a, node $b): node {
        if ($a->type === node::LIST && $b->type === node::LIST) {
            if (count($a->args) !== count($b->args)) {
                throw new cas_exception('matrixdims');
            }
            $items = [];
            foreach ($a->args as $i => $item) {
                $items[] = self::pair($op, $item, $b->args[$i]);
            }
            return node::list($items);
        }
        if ($a->type === node::LIST) {
            return node::list(array_map(fn(node $x) => self::pair($op, $x, $b), $a->args));
        }
        if ($b->type === node::LIST) {
            if ($op === '/') {
                throw new cas_exception('matrixop', $op);
            }
            return node::list(array_map(fn(node $x) => self::pair($op, $a, $x), $b->args));
        }
        return simplifier::simplify(node::op($op, $a, $b));
    }

    /**
     * Run a matrix command.
     *
     * @param string $name det, transpose, inv or matmul.
     * @param node[] $args
     * @return node
     */
    public static function command(string $name, array $args): node {
        if (!budget::active()) {
            return budget::run(fn() => self::command($name, $args));
        }
        switch ($name) {
            case 'det':
                return self::determinant($args[0]);
            case 'transpose':
                $rows = self::rows($args[0]);
                $out = [];
                foreach ($rows as $r => $row) {
                    foreach ($row as $c => $entry) {
                        $out[$c][$r] = $entry;
                    }
                }
                return self::from_rows($out);
            case 'inv':
                return self::inverse($args[0]);
            case 'matmul':
                return self::product($args[0], $args[1]);
        }
        throw new cas_exception('unknownfunction', $name);
    }

    /**
     * Matrix product.
     *
     * @param node $a
     * @param node $b
     * @return node
     */
    public static function product(node $a, node $b): node {
        $ra = self::rows($a);
        $rb = self::rows($b);
        if (count($ra[0]) !== count($rb)) {
            throw new cas_exception('matrixdims');
        }
        $out = [];
        foreach ($ra as $i => $row) {
            for ($j = 0; $j < count($rb[0]); $j++) {
                $terms = [];
                foreach ($row as $k => $entry) {
                    $terms[] = node::op('*', $entry, $rb[$k][$j]);
                }
                $out[$i][$j] = simplifier::simplify(node::op('+', ...$terms));
            }
        }
        return self::from_rows($out);
    }

    /**
     * Determinant by cofactor expansion along the first row.
     *
     * @param node $m
     * @return node
     */
    public static function determinant(node $m): node {
        $rows = self::rows($m);
        $n = count($rows);
        if ($n !== count($rows[0])) {
            throw new cas_exception('notsquare');
        }
        if ($n > self::MAXDIM) {
            throw new cas_exception('matrixtoolarge', (string)self::MAXDIM);
        }
        return simplifier::simplify(self::det_rows($rows));
    }

    /**
     * Recursive determinant on rows.
     *
     * @param node[][] $rows
     * @return node
     */
    private static function det_rows(array $rows): node {
        $n = count($rows);
        budget::spend($n);
        if ($n === 1) {
            return $rows[0][0];
        }
        if ($n === 2) {
            return node::op('-', node::op('*', $rows[0][0], $rows[1][1]), node::op('*', $rows[0][1], $rows[1][0]));
        }
        $terms = [];
        for ($j = 0; $j < $n; $j++) {
            $minor = self::minor($rows, 0, $j);
            $term = node::op('*', $rows[0][$j], self::det_rows($minor));
            $terms[] = $j % 2 ? node::neg($term) : $term;
        }
        return node::op('+', ...$terms);
    }

    /**
     * Rows without row $r and column $c.
     *
     * @param node[][] $rows
     * @param int $r
     * @param int $c
     * @return node[][]
     */
    private static function minor(array $rows, int $r, int $c): array {
        $out = [];
        foreach ($rows as $i => $row) {
            if ($i === $r) {
                continue;
            }
            $newrow = [];
            foreach ($row as $j => $entry) {
                if ($j !== $c) {
                    $newrow[] = $entry;
                }
            }
            $out[] = $newrow;
        }
        return $out;
    }

    /**
     * Inverse by the adjugate formula.
     *
     * @param node $m
     * @return node
     */
    public static function inverse(node $m): node {
        $rows = self::rows($m);
        $n = count($rows);
        if ($n !== count($rows[0])) {
            throw new cas_exception('notsquare');
        }
        if ($n > self::MAXDIM) {
            throw new cas_exception('matrixtoolarge', (string)self::MAXDIM);
        }
        $det = self::determinant($m);
        if ($det->is_value(0.0)) {
            throw new cas_exception('singular');
        }
        if ($n === 1) {
            return self::from_rows([[simplifier::simplify(node::op('/', node::num(1), $det))]]);
        }
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            for ($j = 0; $j < $n; $j++) {
                $cof = self::det_rows(self::minor($rows, $j, $i));
                if (($i + $j) % 2) {
                    $cof = node::neg($cof);
                }
                $out[$i][$j] = simplifier::simplify(node::op('/', $cof, $det));
            }
        }
        return self::from_rows($out);
    }
}
