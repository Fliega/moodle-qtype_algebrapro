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
 * A node of the abstract syntax tree used by the AlgebraPro CAS.
 *
 * Nodes are immutable value objects. All transformations (simplification,
 * differentiation, substitution) build new trees.
 *
 * Node kinds:
 *  - NUM:  a real number, $value is a float, $raw keeps the digits as typed (for significant figures).
 *  - SYM:  a symbol (variable or constant), $value is its name.
 *  - OP:   an operator, $value is one of + - * / ^, $args holds the operands (+ and * may be n-ary).
 *  - NEG:  unary minus, one argument.
 *  - FN:   a function call, $value is the function name.
 *  - LIST: a list; a list of equally long lists is a matrix.
 *  - EQ:   an equation lhs = rhs.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class node {
    /** @var string Number node. */
    public const NUM = 'num';
    /** @var string Symbol node. */
    public const SYM = 'sym';
    /** @var string Operator node. */
    public const OP = 'op';
    /** @var string Unary minus node. */
    public const NEG = 'neg';
    /** @var string Function call node. */
    public const FN = 'fn';
    /** @var string List or matrix node. */
    public const LIST = 'list';
    /** @var string Equation node. */
    public const EQ = 'eq';

    /**
     * Constructor.
     *
     * @param string $type One of the class constants.
     * @param float|string|null $value Number, symbol name, operator or function name.
     * @param node[] $args Child nodes.
     * @param string|null $raw For numbers: the literal as typed.
     */
    public function __construct(
        /** @var string Node kind. */
        public readonly string $type,
        /** @var float|string|null Payload. */
        public readonly float|string|null $value = null,
        /** @var node[] Children. */
        public readonly array $args = [],
        /** @var string|null Literal text of a number. */
        public readonly ?string $raw = null,
    ) {
    }

    /**
     * Make a number node.
     *
     * @param float|int $value
     * @param string|null $raw
     * @return node
     */
    public static function num(float|int $value, ?string $raw = null): node {
        return new node(self::NUM, (float)$value, [], $raw);
    }

    /**
     * Make a symbol node.
     *
     * @param string $name
     * @return node
     */
    public static function sym(string $name): node {
        return new node(self::SYM, $name);
    }

    /**
     * Make an operator node.
     *
     * @param string $op
     * @param node ...$args
     * @return node
     */
    public static function op(string $op, node ...$args): node {
        return new node(self::OP, $op, $args);
    }

    /**
     * Make a unary minus node.
     *
     * @param node $arg
     * @return node
     */
    public static function neg(node $arg): node {
        return new node(self::NEG, null, [$arg]);
    }

    /**
     * Make a function call node.
     *
     * @param string $name
     * @param node ...$args
     * @return node
     */
    public static function fn(string $name, node ...$args): node {
        return new node(self::FN, $name, $args);
    }

    /**
     * Make a list node.
     *
     * @param node[] $items
     * @return node
     */
    public static function list(array $items): node {
        return new node(self::LIST, null, array_values($items));
    }

    /**
     * Is this a number node?
     *
     * @return bool
     */
    public function is_num(): bool {
        return $this->type === self::NUM;
    }

    /**
     * Is this a number node with the given value?
     *
     * @param float $value
     * @return bool
     */
    public function is_value(float $value): bool {
        return $this->type === self::NUM && $this->value == $value;
    }

    /**
     * Is this node the given operator?
     *
     * @param string $op
     * @return bool
     */
    public function is_op(string $op): bool {
        return $this->type === self::OP && $this->value === $op;
    }

    /**
     * Is this a matrix (a non-empty list of equally long, non-empty lists)?
     *
     * @return bool
     */
    public function is_matrix(): bool {
        if ($this->type !== self::LIST || !$this->args) {
            return false;
        }
        $cols = null;
        foreach ($this->args as $row) {
            if ($row->type !== self::LIST || !$row->args) {
                return false;
            }
            if ($cols !== null && count($row->args) !== $cols) {
                return false;
            }
            $cols = count($row->args);
        }
        return true;
    }

    /**
     * Return a copy of this node with new children.
     *
     * @param node[] $args
     * @return node
     */
    public function with_args(array $args): node {
        return new node($this->type, $this->value, array_values($args), $this->raw);
    }

    /**
     * Collect the names of all free symbols in this tree.
     *
     * @return string[] Names, as keys and values.
     */
    public function symbols(): array {
        $out = [];
        $this->collect_symbols($out);
        return $out;
    }

    /**
     * Recursive helper for {@see symbols()}.
     *
     * @param array $out
     */
    private function collect_symbols(array &$out): void {
        if ($this->type === self::SYM) {
            $out[$this->value] = $this->value;
            return;
        }
        foreach ($this->args as $arg) {
            $arg->collect_symbols($out);
        }
    }

    /**
     * Collect the names of all functions called in this tree.
     *
     * @return string[] Names, as keys and values.
     */
    public function functions(): array {
        $out = [];
        $stack = [$this];
        while ($stack) {
            $n = array_pop($stack);
            if ($n->type === self::FN) {
                $out[$n->value] = $n->value;
            }
            foreach ($n->args as $arg) {
                $stack[] = $arg;
            }
        }
        return $out;
    }

    /**
     * Does the tree contain the given symbol?
     *
     * @param string $name
     * @return bool
     */
    public function depends_on(string $name): bool {
        if ($this->type === self::SYM) {
            return $this->value === $name;
        }
        foreach ($this->args as $arg) {
            if ($arg->depends_on($name)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Structural signature that identifies the tree exactly (used as array key).
     *
     * @return string
     */
    public function signature(): string {
        switch ($this->type) {
            case self::NUM:
                return 'n' . number::format($this->value);
            case self::SYM:
                return 's' . $this->value;
            default:
                $parts = [];
                foreach ($this->args as $arg) {
                    $parts[] = $arg->signature();
                }
                return $this->type . ':' . ($this->value ?? '') . '(' . implode(',', $parts) . ')';
        }
    }

    /**
     * Number of nodes in the tree (used to bound work on hostile input).
     *
     * @return int
     */
    public function size(): int {
        $size = 1;
        foreach ($this->args as $arg) {
            $size += $arg->size();
        }
        return $size;
    }
}
