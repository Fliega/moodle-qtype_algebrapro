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
 * Symbolic evaluation context: variable values, user functions and CAS commands.
 *
 * Values are ASTs, not numbers, so a random variable may hold 3*x^2 - x and later
 * expressions can differentiate it. Resolving an expression substitutes the variables,
 * expands user-defined functions and runs diff, subst, expand and the matrix commands.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class environment {
    /** @var node[] Variable values by name. */
    private array $vars = [];
    /** @var array User functions: name => [string[] params, node body]. */
    private array $functions = [];
    /** @var \Random\Randomizer|null Random source while random variables are evaluated. */
    private ?\Random\Randomizer $random = null;
    /** @var int Recursion depth guard. */
    private int $depth = 0;

    /**
     * Constructor.
     *
     * @param string $mainvariable Default variable for diff() without a variable.
     */
    public function __construct(
        /** @var string Default differentiation variable. */
        private readonly string $mainvariable = 'x',
    ) {
    }

    /**
     * Set the random source (only while random variables are evaluated).
     *
     * @param \Random\Randomizer|null $random
     */
    public function set_random(?\Random\Randomizer $random): void {
        $this->random = $random;
    }

    /**
     * Define or replace a variable.
     *
     * @param string $name
     * @param node $value Already resolved value.
     */
    public function set(string $name, node $value): void {
        $this->vars[$name] = $value;
    }

    /**
     * Value of a variable.
     *
     * @param string $name
     * @return node|null
     */
    public function get(string $name): ?node {
        return $this->vars[$name] ?? null;
    }

    /**
     * All variables.
     *
     * @return node[]
     */
    public function get_vars(): array {
        return $this->vars;
    }

    /**
     * Define a user function f(x, y) := body.
     *
     * @param string $name
     * @param string[] $params
     * @param node $body
     */
    public function define_function(string $name, array $params, node $body): void {
        $this->functions[$name] = [$params, $body];
    }

    /**
     * Names of the user functions.
     *
     * @return string[]
     */
    public function function_names(): array {
        return array_keys($this->functions);
    }

    /**
     * Definitions of the user functions.
     *
     * @return array name => [params, body]
     */
    public function get_functions(): array {
        return $this->functions;
    }

    /**
     * Replace {name} placeholders in an author expression with bracketed names.
     *
     * Authors write 2*{a}*x in model answers, the same way as in the question text.
     *
     * @param string $text
     * @return string
     */
    public static function unbrace(string $text): string {
        return preg_replace('/\{\s*([A-Za-z][A-Za-z0-9_]*)\s*\}/', '($1)', $text);
    }

    /**
     * Parse an author expression in this environment.
     *
     * @param string $text
     * @return node
     * @throws cas_exception
     */
    public function parse(string $text): node {
        return parser::parse_author(input_normalizer::normalise(self::unbrace($text)), $this->function_names());
    }

    /**
     * Parse and resolve an author expression.
     *
     * @param string $text
     * @return node
     * @throws cas_exception
     */
    public function evaluate(string $text): node {
        return $this->resolve($this->parse($text));
    }

    /**
     * Substitute variables, expand user functions and run CAS commands.
     *
     * @param node $n
     * @return node
     * @throws cas_exception
     */
    public function resolve(node $n): node {
        if (++$this->depth > 60) {
            $this->depth = 0;
            throw new cas_exception('toodeep');
        }
        try {
            return $this->do_resolve($n);
        } finally {
            $this->depth--;
        }
    }

    /**
     * Worker for {@see resolve()}.
     *
     * @param node $n
     * @return node
     */
    private function do_resolve(node $n): node {
        switch ($n->type) {
            case node::NUM:
                return $n;
            case node::SYM:
                return $this->vars[$n->value] ?? $n;
            case node::FN:
                return $this->resolve_function($n);
            case node::OP:
                $args = array_map([$this, 'resolve'], $n->args);
                if (array_filter($args, fn(node $a) => $a->type === node::LIST)) {
                    return matrix_engine::arithmetic((string)$n->value, $args);
                }
                return $n->with_args($args);
            case node::NEG:
                $arg = $this->resolve($n->args[0]);
                if ($arg->type === node::LIST) {
                    return matrix_engine::arithmetic('*', [node::num(-1), $arg]);
                }
                return node::neg($arg);
            default:
                return $n->with_args(array_map([$this, 'resolve'], $n->args));
        }
    }

    /**
     * Resolve a function call.
     *
     * @param node $n
     * @return node
     */
    private function resolve_function(node $n): node {
        $name = (string)$n->value;
        if (isset($this->functions[$name])) {
            [$params, $body] = $this->functions[$name];
            if (count($params) !== count($n->args)) {
                throw new cas_exception('arity', ['name' => $name, 'count' => count($n->args)]);
            }
            $map = [];
            foreach ($params as $i => $param) {
                $map[$param] = $this->resolve($n->args[$i]);
            }
            return $this->resolve(self::substitute($body, $map));
        }
        if (in_array($name, functions::RANDOM, true)) {
            return $this->random_value($name, array_map([$this, 'resolve'], $n->args));
        }
        switch ($name) {
            case 'diff':
                $f = $this->resolve($n->args[0]);
                $var = isset($n->args[1]) ? $this->variable_name($n->args[1]) : $this->mainvariable;
                $order = isset($n->args[2]) ? (int)evaluator::evaluate($this->resolve($n->args[2])) : 1;
                if ($f->type === node::LIST) {
                    return $this->map_list($f, fn(node $e) => differentiator::diff($e, $var, $order));
                }
                return differentiator::diff($f, $var, $order);
            case 'subst':
                return $this->resolve_subst($n);
            case 'expand':
                $f = $this->resolve($n->args[0]);
                if ($f->type === node::LIST) {
                    return $this->map_list($f, fn(node $e) => expander::expand($e));
                }
                return expander::expand($f);
            case 'det':
            case 'transpose':
            case 'inv':
            case 'matmul':
                return matrix_engine::command($name, array_map([$this, 'resolve'], $n->args));
        }
        return $n->with_args(array_map([$this, 'resolve'], $n->args));
    }

    /**
     * Apply a function to every entry of a list or matrix.
     *
     * @param node $list
     * @param callable $fn
     * @return node
     */
    private function map_list(node $list, callable $fn): node {
        $items = [];
        foreach ($list->args as $item) {
            $items[] = $item->type === node::LIST ? $this->map_list($item, $fn) : $fn($item);
        }
        return node::list($items);
    }

    /**
     * Name of a variable argument (diff(f, x)).
     *
     * @param node $n
     * @return string
     */
    private function variable_name(node $n): string {
        if ($n->type === node::SYM) {
            // A variable that holds a symbol, such as v: x, is followed once.
            $value = $this->vars[$n->value] ?? null;
            if ($value !== null && $value->type === node::SYM) {
                return (string)$value->value;
            }
            return (string)$n->value;
        }
        throw new cas_exception('notavariable');
    }

    /**
     * Resolve subst(x = a, expr), subst(a, x, expr) or ev(expr, x = a).
     *
     * @param node $n
     * @return node
     */
    private function resolve_subst(node $n): node {
        $args = $n->args;
        if (count($args) === 3) {
            $var = $this->variable_name($args[1]);
            $value = $this->resolve($args[0]);
            $expr = $this->resolve($args[2]);
        } else if ($args[0]->type === node::EQ) {
            $var = $this->variable_name($args[0]->args[0]);
            $value = $this->resolve($args[0]->args[1]);
            $expr = $this->resolve($args[1]);
        } else if ($args[1]->type === node::EQ) {
            $var = $this->variable_name($args[1]->args[0]);
            $value = $this->resolve($args[1]->args[1]);
            $expr = $this->resolve($args[0]);
        } else {
            throw new cas_exception('badsubst');
        }
        return simplifier::simplify(self::substitute($expr, [$var => $value]));
    }

    /**
     * Replace symbols by values in a tree.
     *
     * @param node $n
     * @param node[] $map
     * @return node
     */
    public static function substitute(node $n, array $map): node {
        if ($n->type === node::SYM) {
            return $map[$n->value] ?? $n;
        }
        if (!$n->args) {
            return $n;
        }
        return $n->with_args(array_map(fn(node $a) => self::substitute($a, $map), $n->args));
    }

    /**
     * Evaluate a random function.
     *
     * rand(n) gives an integer from 0 to n-1 (as in Maxima), rand([list]) picks an element,
     * rand(a, b) gives an integer from a to b inclusive.
     *
     * @param string $name
     * @param node[] $args
     * @return node
     */
    private function random_value(string $name, array $args): node {
        if ($this->random === null) {
            throw new cas_exception('randomonlyinvars', $name);
        }
        if ($name === 'rand' && count($args) === 1 && $args[0]->type === node::LIST) {
            if (!$args[0]->args) {
                throw new cas_exception('randempty');
            }
            $index = $this->random->getInt(0, count($args[0]->args) - 1);
            return $args[0]->args[$index];
        }
        $nums = [];
        foreach ($args as $i => $arg) {
            if ($name === 'rand_with_prohib' && $i === 2) {
                break;
            }
            $v = evaluator::try_constant(simplifier::simplify($arg));
            if ($v === null) {
                throw new cas_exception('randnotnumber', $name);
            }
            $nums[] = $v;
        }
        switch ($name) {
            case 'rand':
                if (count($nums) === 1) {
                    if (number::is_int($nums[0]) && $nums[0] >= 1) {
                        return node::num($this->random->getInt(0, (int)$nums[0] - 1));
                    }
                    // Maxima: rand(1.0) gives a float in [0, 1).
                    return node::num(round(random_variables::next_float($this->random) * $nums[0], 6));
                }
                return node::num($this->int_between($nums[0], $nums[1]));
            case 'rand_nonzero':
                return node::num($this->int_between($nums[0], $nums[1], [0.0]));
            case 'rand_with_step':
                [$min, $max, $step] = $nums;
                if ($step <= 0 || $max < $min) {
                    throw new cas_exception('randrange', $name);
                }
                $steps = (int)floor(($max - $min) / $step + 1e-9);
                return node::num(round($min + $step * $this->random->getInt(0, $steps), 10));
            case 'rand_with_prohib':
                $prohibited = [];
                if ($args[2]->type !== node::LIST) {
                    throw new cas_exception('randrange', $name);
                }
                foreach ($args[2]->args as $p) {
                    $pv = evaluator::try_constant(simplifier::simplify($p));
                    if ($pv !== null) {
                        $prohibited[] = $pv;
                    }
                }
                return node::num($this->int_between($nums[0], $nums[1], $prohibited));
        }
        throw new cas_exception('unknownfunction', $name);
    }

    /**
     * Random integer in a range, avoiding some values.
     *
     * @param float $min
     * @param float $max
     * @param float[] $prohibited
     * @return int
     */
    private function int_between(float $min, float $max, array $prohibited = []): int {
        if (!number::is_int($min) || !number::is_int($max) || $max < $min || $max - $min > 1e9) {
            throw new cas_exception('randrange', 'rand');
        }
        $candidates = (int)($max - $min) + 1;
        if ($candidates - count($prohibited) <= 0) {
            throw new cas_exception('randrange', 'rand');
        }
        // Rejection sampling is cheap because prohibited lists are short.
        for ($i = 0; $i < 1000; $i++) {
            $v = $this->random->getInt((int)$min, (int)$max);
            if (!in_array((float)$v, $prohibited, false)) {
                return $v;
            }
        }
        throw new cas_exception('randrange', 'rand');
    }
}
