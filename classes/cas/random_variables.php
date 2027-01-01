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
 * Parses and evaluates the question's random variables and feedback variables.
 *
 * Statements are separated by semicolons or new lines:
 *
 *     a = rand_nonzero(-5, 5);
 *     b = rand(2, 6)
 *     p = a*x^2 + b*x
 *     dp = diff(p, x)
 *     f(t) := a*t^2 + b
 *
 * The Maxima forms "a: rand(5)" and "f(x) := ..." are accepted too.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class random_variables {
    /** @var int Maximum number of statements. */
    public const MAXSTATEMENTS = 100;

    /** @var string[] Names that cannot be assigned. */
    private const RESERVED = ['pi', 'e', 'inf', 'i', 'true', 'false'];

    /**
     * Split the text into statements.
     *
     * @param string $text
     * @return array List of ['name' => string, 'params' => string[]|null, 'expr' => string, 'line' => int].
     * @throws cas_exception
     */
    public static function statements(string $text): array {
        // Remove Maxima comments.
        $text = preg_replace('~/\*.*?\*/~s', '', $text);
        $parts = [];
        $depth = 0;
        $current = '';
        $line = 1;
        $startline = 1;
        $len = strlen($text);
        for ($i = 0; $i < $len; $i++) {
            $c = $text[$i];
            if ($c === '(' || $c === '[') {
                $depth++;
            } else if ($c === ')' || $c === ']') {
                $depth--;
            }
            if (($c === ';' || $c === "\n") && $depth <= 0) {
                $parts[] = [$current, $startline];
                $current = '';
                if ($c === "\n") {
                    $line++;
                }
                $startline = $line;
                continue;
            }
            if ($c === "\n") {
                $line++;
            }
            $current .= $c;
        }
        $parts[] = [$current, $startline];

        $out = [];
        foreach ($parts as [$statement, $lineno]) {
            $statement = trim($statement, " \t\r\n$");
            if ($statement === '') {
                continue;
            }
            if (count($out) >= self::MAXSTATEMENTS) {
                throw new cas_exception('toomanystatements', (string)self::MAXSTATEMENTS);
            }
            if (
                preg_match(
                    '/^([A-Za-z][A-Za-z0-9_]*)\s*\(\s*([A-Za-z][A-Za-z0-9_]*(?:\s*,\s*[A-Za-z][A-Za-z0-9_]*)*)\s*\)' .
                        '\s*:?=\s*(.+)$/s',
                    $statement,
                    $m
                )
            ) {
                $params = array_map('trim', explode(',', $m[2]));
                $out[] = ['name' => $m[1], 'params' => $params, 'expr' => trim($m[3]), 'line' => $lineno];
                continue;
            }
            if (preg_match('/^([A-Za-z][A-Za-z0-9_]*)\s*(?::|=)(?!=)\s*(.+)$/s', $statement, $m)) {
                $out[] = ['name' => $m[1], 'params' => null, 'expr' => trim($m[2]), 'line' => $lineno];
                continue;
            }
            throw new cas_exception('badstatement', ['line' => $lineno, 'text' => mb_substr($statement, 0, 60)]);
        }
        return $out;
    }

    /**
     * Check that a name may be assigned.
     *
     * @param string $name
     * @param string[] $studentvars
     * @param int $line
     * @throws cas_exception
     */
    public static function check_name(string $name, array $studentvars, int $line): void {
        if (
            in_array($name, self::RESERVED, true) || functions::is_function($name, true)
                || in_array($name, $studentvars, true)
        ) {
            throw new cas_exception('reservedname', ['line' => $line, 'name' => $name]);
        }
    }

    /**
     * Evaluate the statements into an environment.
     *
     * @param string $text
     * @param environment $env
     * @param int|null $seed Seed for random functions, or null when random functions are not allowed.
     * @param string[] $studentvars Names of the student variables (cannot be assigned).
     * @param string[] $kept name => plain CAS text: values that replace the ones calculated here.
     * @return string[] Names assigned, in order.
     * @throws cas_exception With the line number in the parameter.
     */
    public static function evaluate(
        string $text,
        environment $env,
        ?int $seed,
        array $studentvars,
        array $kept = []
    ): array {
        $names = [];
        $env->set_random($seed === null ? null : new \Random\Randomizer(new \Random\Engine\Mt19937($seed)));
        try {
            foreach (self::statements($text) as $st) {
                self::check_name($st['name'], $studentvars, $st['line']);
                try {
                    if ($st['params'] !== null) {
                        $body = $env->parse($st['expr']);
                        $env->define_function($st['name'], $st['params'], $body);
                        continue;
                    }
                    $value = $env->evaluate($st['expr']);
                    $env->set($st['name'], simplifier::simplify($value));
                    if (isset($kept[$st['name']])) {
                        $env->set($st['name'], parser::parse_author($kept[$st['name']], $env->function_names()));
                    }
                    $names[] = $st['name'];
                } catch (cas_exception $e) {
                    throw new cas_exception('instatement', ['line' => $st['line'], 'name' => $st['name'],
                        'error' => $e->get_text()]);
                }
            }
        } finally {
            $env->set_random(null);
        }
        return $names;
    }

    /**
     * Names of the variables that are drawn at random.
     *
     * @param string $text
     * @return string[]|null Null when the stored value of a variable does not tell what was drawn: when a function draws, or
     *                       when a drawn variable is assigned again.
     * @throws cas_exception
     */
    public static function drawn_names(string $text): ?array {
        $drawn = [];
        $count = [];
        foreach (self::statements($text) as $st) {
            $name = $st['name'];
            $count[$name] = ($count[$name] ?? 0) + 1;
            if (preg_match('/\b(?:' . implode('|', functions::RANDOM) . ')\s*\(/', $st['expr'])) {
                if ($st['params'] !== null) {
                    return null;
                }
                $drawn[$name] = $name;
            }
        }
        foreach ($drawn as $name) {
            if ($count[$name] > 1) {
                return null;
            }
        }
        return array_values($drawn);
    }

    /**
     * Random number from 0 up to, but not including, 1.
     *
     * Gives the same numbers as Randomizer::nextFloat(), which PHP 8.2 does not have, so a question variant does not
     * depend on the PHP version of the server.
     *
     * @param \Random\Randomizer $random
     * @return float
     */
    public static function next_float(\Random\Randomizer $random): float {
        $bits = unpack('P', $random->getBytes(8))[1];
        // The upper 53 bits fill the mantissa. The mask removes the sign that the shift copies.
        return (($bits >> 11) & ((1 << 53) - 1)) / (1 << 53);
    }

    /**
     * Restore saved values (from an attempt step) into an environment.
     *
     * Function definitions are not stored in the step; they come from the question text.
     *
     * @param string $text The random variables text, for the function definitions.
     * @param array $values name => plain CAS text.
     * @param environment $env
     */
    public static function restore(string $text, array $values, environment $env): void {
        foreach (self::statements($text) as $st) {
            if ($st['params'] !== null) {
                $env->define_function($st['name'], $st['params'], $env->parse($st['expr']));
            }
        }
        foreach ($values as $name => $plain) {
            $env->set($name, (new parser(true, null, $env->function_names()))->parse((string)$plain, false));
        }
    }
}
