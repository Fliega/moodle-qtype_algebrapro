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
 * Prints an AST as plain CAS syntax (which the parser reads back) or as LaTeX.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class printer {
    /** @var int Precedence of an equation. */
    private const P_EQ = 0;
    /** @var int Precedence of a sum. */
    private const P_SUM = 1;
    /** @var int Precedence of a product. */
    private const P_PRODUCT = 2;
    /** @var int Precedence of unary minus. */
    private const P_NEG = 3;
    /** @var int Precedence of a power. */
    private const P_POWER = 4;
    /** @var int Precedence of an atom. */
    private const P_ATOM = 5;

    /** @var array LaTeX names of functions. */
    private const LATEXFN = [
        'sin' => '\\sin', 'cos' => '\\cos', 'tan' => '\\tan', 'sec' => '\\sec', 'csc' => '\\csc', 'cot' => '\\cot',
        'asin' => '\\arcsin', 'acos' => '\\arccos', 'atan' => '\\arctan', 'sinh' => '\\sinh', 'cosh' => '\\cosh',
        'tanh' => '\\tanh', 'ln' => '\\ln', 'log' => '\\ln', 'exp' => '\\exp', 'det' => '\\det',
        'min' => '\\min', 'max' => '\\max', 'gcd' => '\\gcd',
    ];

    /** @var string[] Greek letters printed as LaTeX commands. */
    private const GREEK = ['alpha', 'beta', 'gamma', 'delta', 'epsilon', 'theta', 'lambda', 'mu', 'nu', 'rho',
        'sigma', 'tau', 'phi', 'omega', 'pi', 'Delta', 'Omega', 'Gamma', 'Phi'];

    /**
     * Plain CAS syntax.
     *
     * @param node $node
     * @return string
     */
    public static function plain(node $node): string {
        return self::p($node)[0];
    }

    /**
     * Print with precedence. Returns [text, precedence].
     *
     * @param node $n
     * @return array
     */
    private static function p(node $n): array {
        switch ($n->type) {
            case node::NUM:
                $s = number::format($n->value);
                return [$s, $n->value < 0 ? self::P_NEG : (str_contains($s, '*') ? self::P_PRODUCT : self::P_ATOM)];
            case node::SYM:
                return [$n->value, self::P_ATOM];
            case node::NEG:
                return ['-' . self::wrap($n->args[0], self::P_PRODUCT), self::P_NEG];
            case node::FN:
                return [$n->value . '(' . implode(', ', array_map([self::class, 'plain'], $n->args)) . ')', self::P_ATOM];
            case node::LIST:
                return ['[' . implode(', ', array_map([self::class, 'plain'], $n->args)) . ']', self::P_ATOM];
            case node::EQ:
                return [self::plain($n->args[0]) . ' = ' . self::plain($n->args[1]), self::P_EQ];
            case node::OP:
                return self::p_op($n);
        }
        return ['', self::P_ATOM];
    }

    /**
     * Print an operator node in plain syntax.
     *
     * @param node $n
     * @return array
     */
    private static function p_op(node $n): array {
        switch ($n->value) {
            case '+':
            case '-':
                $out = self::wrap($n->args[0], self::P_SUM);
                for ($i = 1; $i < count($n->args); $i++) {
                    $t = $n->args[$i];
                    if ($n->value === '+' && $t->type === node::NEG) {
                        $out .= '-' . self::wrap($t->args[0], self::P_PRODUCT);
                    } else if ($n->value === '+' && $t->is_num() && $t->value < 0) {
                        $out .= '-' . number::format(-$t->value);
                    } else {
                        $out .= $n->value . self::wrap($t, $n->value === '-' ? self::P_PRODUCT : self::P_SUM);
                    }
                }
                return [$out, self::P_SUM];
            case '*':
                [$num, $den] = self::fraction_parts($n);
                $numtext = $num ? implode('*', array_map(fn($f) => self::wrap($f, self::P_PRODUCT), $num)) : '1';
                if (!$den) {
                    return [$numtext, self::P_PRODUCT];
                }
                $dentext = count($den) === 1 ? self::wrap($den[0], self::P_POWER)
                    : '(' . implode('*', array_map(fn($f) => self::wrap($f, self::P_PRODUCT), $den)) . ')';
                return [$numtext . '/' . $dentext, self::P_PRODUCT];
            case '/':
                $out = self::wrap($n->args[0], self::P_PRODUCT);
                for ($i = 1; $i < count($n->args); $i++) {
                    $out .= '/' . self::wrap($n->args[$i], self::P_POWER);
                }
                return [$out, self::P_PRODUCT];
            case '^':
                $base = self::wrap($n->args[0], self::P_ATOM);
                $exp = self::wrap($n->args[1], self::P_ATOM);
                return [$base . '^' . $exp, self::P_POWER];
        }
        return ['', self::P_ATOM];
    }

    /**
     * Print a child, adding brackets when its precedence is lower than required.
     *
     * @param node $n
     * @param int $required
     * @return string
     */
    private static function wrap(node $n, int $required): string {
        [$s, $prec] = self::p($n);
        return $prec < $required ? '(' . $s . ')' : $s;
    }

    /**
     * Split a product into numerator and denominator factors (x * y^-2 becomes x / y^2).
     *
     * @param node $n
     * @return array [node[] numerator, node[] denominator]
     */
    private static function fraction_parts(node $n): array {
        $num = [];
        $den = [];
        foreach ($n->args as $f) {
            if ($f->is_op('^')) {
                $r = simplifier::rational($f->args[1]);
                if ($r !== null && $r[0] < 0) {
                    $e = [-$r[0], $r[1]];
                    $den[] = ($e[0] == 1.0 && $e[1] == 1.0) ? $f->args[0] : node::op('^', $f->args[0], simplifier::cnode($e));
                    continue;
                }
            }
            if ($f->is_op('/') && simplifier::rational($f) !== null) {
                // A rational coefficient p/q.
                if ($f->args[0]->value != 1.0) {
                    $num[] = $f->args[0];
                }
                $den[] = $f->args[1];
                continue;
            }
            $num[] = $f;
        }
        return [$num, $den];
    }

    /**
     * LaTeX for an expression.
     *
     * @param node $node
     * @return string
     */
    public static function latex(node $node): string {
        return self::l($node)[0];
    }

    /**
     * LaTeX with precedence. Returns [text, precedence].
     *
     * @param node $n
     * @return array
     */
    private static function l(node $n): array {
        switch ($n->type) {
            case node::NUM:
                $s = number::format($n->value);
                if (str_contains($s, '*10^')) {
                    [$m, $e] = explode('*10^', $s);
                    return [$m . ' \\times 10^{' . $e . '}', self::P_PRODUCT];
                }
                return [$s, $n->value < 0 ? self::P_NEG : self::P_ATOM];
            case node::SYM:
                return [self::latex_symbol($n->value), self::P_ATOM];
            case node::NEG:
                return ['-' . self::lwrap($n->args[0], self::P_PRODUCT), self::P_NEG];
            case node::FN:
                return [self::latex_function($n), self::P_ATOM];
            case node::LIST:
                if ($n->is_matrix()) {
                    $rows = [];
                    foreach ($n->args as $row) {
                        $rows[] = implode(' & ', array_map([self::class, 'latex'], $row->args));
                    }
                    return ['\\begin{bmatrix}' . implode(' \\\\ ', $rows) . '\\end{bmatrix}', self::P_ATOM];
                }
                return ['\\left[' . implode(', ', array_map([self::class, 'latex'], $n->args)) . '\\right]', self::P_ATOM];
            case node::EQ:
                return [self::latex($n->args[0]) . ' = ' . self::latex($n->args[1]), self::P_EQ];
            case node::OP:
                return self::l_op($n);
        }
        return ['', self::P_ATOM];
    }

    /**
     * LaTeX for an operator node.
     *
     * @param node $n
     * @return array
     */
    private static function l_op(node $n): array {
        switch ($n->value) {
            case '+':
            case '-':
                $out = self::lwrap($n->args[0], self::P_SUM);
                for ($i = 1; $i < count($n->args); $i++) {
                    $t = $n->args[$i];
                    if ($n->value === '+' && $t->type === node::NEG) {
                        $out .= ' - ' . self::lwrap($t->args[0], self::P_PRODUCT);
                    } else if ($n->value === '+' && $t->is_num() && $t->value < 0) {
                        $out .= ' - ' . number::format(-$t->value);
                    } else {
                        $out .= ' ' . $n->value . ' ' . self::lwrap($t, $n->value === '-' ? self::P_PRODUCT : self::P_SUM);
                    }
                }
                return [$out, self::P_SUM];
            case '*':
                [$num, $den] = self::fraction_parts($n);
                $numtext = $num ? self::latex_product($num) : '1';
                if (!$den) {
                    return [$numtext, self::P_PRODUCT];
                }
                if (count($num) === 1) {
                    $numtext = self::latex($num[0]);
                }
                $dentext = count($den) === 1 ? self::latex($den[0]) : self::latex_product($den);
                return ['\\frac{' . $numtext . '}{' . $dentext . '}', self::P_ATOM];
            case '/':
                $out = self::latex($n->args[0]);
                for ($i = 1; $i < count($n->args); $i++) {
                    $out = '\\frac{' . $out . '}{' . self::latex($n->args[$i]) . '}';
                }
                return [$out, self::P_ATOM];
            case '^':
                $base = $n->args[0];
                $exp = $n->args[1];
                $r = simplifier::rational($exp);
                if ($r !== null && $r[0] == 1.0 && $r[1] == 2.0) {
                    return ['\\sqrt{' . self::latex($base) . '}', self::P_ATOM];
                }
                if (
                    $base->type === node::FN && isset(self::LATEXFN[$base->value]) && $r !== null && $r[1] == 1.0
                        && $r[0] > 0 && count($base->args) === 1
                ) {
                    // A power of sine is written with the exponent after the function name.
                    return [self::LATEXFN[$base->value] . '^{' . self::latex($exp) . '}\\left(' .
                        self::latex($base->args[0]) . '\\right)', self::P_ATOM];
                }
                $basetext = self::lwrap($base, self::P_ATOM);
                if ($base->type === node::FN && !in_array($base->value, ['sqrt', 'abs'], true)) {
                    $basetext = '\\left(' . self::latex($base) . '\\right)';
                }
                return [$basetext . '^{' . self::latex($exp) . '}', self::P_POWER];
        }
        return ['', self::P_ATOM];
    }

    /**
     * LaTeX for a list of factors, written side by side where that is unambiguous.
     *
     * @param node[] $factors
     * @return string
     */
    private static function latex_product(array $factors): string {
        $out = '';
        $previous = null;
        foreach ($factors as $f) {
            $text = self::lwrap($f, self::P_PRODUCT);
            if ($previous !== null) {
                // A number after anything, or anything after a fraction, needs an explicit dot.
                $needsdot = ctype_digit($text[0]) || $text[0] === '.' || $text[0] === '-'
                    || $f->type === node::LIST || str_starts_with($text, '\\frac');
                $out .= $needsdot ? ' \\cdot ' : ' ';
            }
            $out .= $text;
            $previous = $f;
        }
        return $out;
    }

    /**
     * Wrap a child in brackets for LaTeX when needed.
     *
     * @param node $n
     * @param int $required
     * @return string
     */
    private static function lwrap(node $n, int $required): string {
        [$s, $prec] = self::l($n);
        return $prec < $required ? '\\left(' . $s . '\\right)' : $s;
    }

    /**
     * LaTeX for a symbol name.
     *
     * @param string $name
     * @return string
     */
    private static function latex_symbol(string $name): string {
        if ($name === 'inf') {
            return '\\infty';
        }
        if (in_array($name, self::GREEK, true)) {
            return '\\' . $name;
        }
        if (preg_match('/^([A-Za-z])_?(\d+)$/', $name, $m)) {
            return $m[1] . '_{' . $m[2] . '}';
        }
        if (strlen($name) > 1) {
            return '\\mathrm{' . str_replace('_', '\\_', $name) . '}';
        }
        return $name;
    }

    /**
     * LaTeX for a function call.
     *
     * @param node $n
     * @return string
     */
    private static function latex_function(node $n): string {
        $args = array_map([self::class, 'latex'], $n->args);
        switch ($n->value) {
            case 'sqrt':
                return '\\sqrt{' . $args[0] . '}';
            case 'abs':
                return '\\left|' . $args[0] . '\\right|';
            case 'exp':
                return 'e^{' . $args[0] . '}';
            case 'log10':
                return '\\log_{10}\\left(' . $args[0] . '\\right)';
            case 'log':
                if (count($args) === 2) {
                    return '\\log_{' . $args[1] . '}\\left(' . $args[0] . '\\right)';
                }
                break;
            case 'diff':
                $var = $args[1] ?? 'x';
                return '\\frac{d}{d' . $var . '}\\left(' . $args[0] . '\\right)';
            case 'fact':
                return self::lwrap($n->args[0], self::P_ATOM) . '!';
            case 'binomial':
                return '\\binom{' . $args[0] . '}{' . $args[1] . '}';
        }
        $name = self::LATEXFN[$n->value] ?? '\\operatorname{' . str_replace('_', '\\_', $n->value) . '}';
        return $name . '\\left(' . implode(', ', $args) . '\\right)';
    }
}
