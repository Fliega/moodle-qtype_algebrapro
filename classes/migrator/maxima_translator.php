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

namespace qtype_algebrapro\migrator;

use qtype_algebrapro\cas\functions;

/**
 * Translates Maxima code used in STACK questions into AlgebraPro syntax.
 *
 * Handles constants (%pi, %e), matrices (matrix([..],[..])), the matrix product A.B,
 * renamed functions (determinant, invert, ceiling, rand_range) and wrappers that have
 * no meaning here (ev(..., simp), float(...)). Calls that AlgebraPro cannot evaluate
 * are reported, so that the migration can flag the question.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class maxima_translator {
    /** @var array Maxima functions with a direct equivalent. */
    private const RENAMES = [
        'determinant' => 'det', 'invert' => 'inv', 'ceiling' => 'ceil', 'rand_range' => 'rand_with_step',
        'signum' => 'sign', 'binom' => 'binomial', 'factorial' => 'fact', 'ratsimp' => '', 'fullratsimp' => '',
        'radcan' => '', 'trigsimp' => '', 'simplify' => '', 'float' => '', 'ev' => 'subst',
        'logbase' => 'log', 'lg' => 'log10', 'dispdp' => 'round',
    ];

    /** @var string[] Maxima calls AlgebraPro cannot evaluate, which need a manual conversion. */
    public const UNSUPPORTED = [
        'desolve', 'ode2', 'ic1', 'ic2', 'bc2', 'taylor', 'powerseries', 'eigenvalues', 'eigenvectors', 'charpoly',
        'integrate', 'limit', 'solve', 'algsys', 'linsolve', 'find_root', 'factor', 'partfrac', 'sum', 'product',
        'makelist', 'map', 'lambda', 'block', 'apply', 'sublist', 'random_permutation', 'rand_selection',
        'rand_selection_with_replacement', 'stack_validate', 'plot', 'plot2d', 'castext', 'sconcat', 'string',
        'is', 'ratnum', 'num', 'denom', 'coeff', 'hipow', 'lopow', 'expandp', 'factorp', 'nounint', 'noundiff',
        'unique', 'sort', 'length', 'first', 'second', 'last', 'rest', 'append', 'setify', 'listify', 'union',
        'intersection', 'cardinality', 'realpart', 'imagpart', 'conjugate', 'cabs', 'carg', 'rectform', 'polarform',
        'stackunits', 'stackunits_make', 'stack_unit_si_declare', 'decimalplaces', 'significantfigures', 'texput',
        'mean', 'median', 'var', 'std', 'normal_pdf', 'binomial_pdf', 'ithprime', 'next_prime', 'primep', 'ifactors',
        'mat_unzip', 'rowswap', 'rowadd', 'rowmul', 'rank', 'echelon', 'triangularize', 'adjoint', 'trace',
    ];

    /** @var string[] Calls whose result AlgebraPro approximates; the question needs a review. */
    public const APPROXIMATED = ['assume', 'declare', 'simp', 'texput', 'ratsimp', 'trigsimp', 'radcan', 'fullratsimp'];

    /** @var string[] Notes collected while translating. */
    public array $unsupported = [];

    /** @var string[] Notes for features that were approximated. */
    public array $approximated = [];

    /**
     * Rewrite translated Maxima statements as AlgebraPro assignments, one per line.
     *
     * "a:rand(5);b:a^2" becomes "a = rand(5)" and "b = a^2" on separate lines, so a teacher who opens the copy
     * sees the syntax the editing form documents. Function definitions ("f(x) := ...") and anything that is
     * not a plain assignment stay as they are.
     *
     * @param string $code Code returned by translate().
     * @return string
     */
    public function to_assignments(string $code): string {
        $statements = [];
        $current = '';
        $depth = 0;
        $len = strlen($code);
        for ($i = 0; $i < $len; $i++) {
            $c = $code[$i];
            if ($c === '(' || $c === '[') {
                $depth++;
            } else if ($c === ')' || $c === ']') {
                $depth--;
            }
            if (($c === ';' || $c === "\n" || $c === '$') && $depth <= 0) {
                $statements[] = $current;
                $current = '';
                continue;
            }
            $current .= $c;
        }
        $statements[] = $current;
        $lines = [];
        foreach ($statements as $statement) {
            $statement = trim($statement);
            if ($statement === '') {
                continue;
            }
            if (preg_match('/^([A-Za-z][A-Za-z0-9_]*)\s*:(?!=)\s*(.+)$/s', $statement, $m)) {
                $statement = $m[1] . ' = ' . trim($m[2]);
            }
            $lines[] = $statement;
        }
        return implode("\n", $lines);
    }

    /**
     * Translate one expression or a block of statements.
     *
     * @param string $code
     * @return string
     */
    public function translate(string $code): string {
        $code = preg_replace('~/\*.*?\*/~s', '', $code);
        $code = str_replace(['%pi', '%e', '%gamma'], ['pi', 'e', '0.5772156649'], $code);
        if (preg_match('/%i\b/', $code)) {
            $this->unsupported['%i'] = '%i';
        }
        if (preg_match('/\bif\b.*\bthen\b/s', $code)) {
            $this->unsupported['if'] = 'if ... then';
        }
        if (preg_match('/"[^"]*"/', $code)) {
            $this->approximated['string'] = 'strings';
        }
        // Statements that only change Maxima settings.
        $code = preg_replace('/(^|[;\n])\s*simp\s*:\s*(true|false)\s*(?=;|\n|$)/i', '$1', $code, -1, $simp);
        if ($simp) {
            $this->approximated['simp'] = 'simp';
        }
        $code = preg_replace('/(^|[;\n])\s*(assume|declare|texput)\s*\([^;\n]*\)\s*(?=;|\n|$)/', '$1', $code, -1, $assume);
        if ($assume) {
            $this->approximated['assume'] = 'assume / declare';
        }
        // Wrappers such as ev with simp or numer flags.
        $code = preg_replace('/,\s*(simp|numer|nouns|expand|ratsimp|trigsimp)\s*(?=\))/', '', $code);
        $code = $this->rewrite_calls($code);
        // Matrix product A.B between names or closing brackets (not decimal points).
        $code = preg_replace_callback('/([A-Za-z_][A-Za-z0-9_]*|\))\s*\.\s*([A-Za-z_][A-Za-z0-9_]*)/', function (array $m) {
            if (ctype_digit($m[2][0])) {
                return $m[0];
            }
            $this->approximated['dot'] = 'A.B';
            return 'matmul(' . $m[1] . ', ' . $m[2] . ')';
        }, $code);
        // Detect remaining unsupported calls.
        if (preg_match_all('/\b([A-Za-z_][A-Za-z0-9_]*)\s*\(/', $code, $m)) {
            foreach (array_unique($m[1]) as $name) {
                if (in_array($name, self::UNSUPPORTED, true)) {
                    $this->unsupported[$name] = $name;
                }
            }
        }
        return $code;
    }

    /**
     * Rewrite function calls: renames, matrix() and dropped wrappers.
     *
     * @param string $code
     * @return string
     */
    private function rewrite_calls(string $code): string {
        for ($guard = 0; $guard < 200; $guard++) {
            if (
                !preg_match(
                    '/\b(matrix|' . implode('|', array_keys(self::RENAMES)) . ')\s*\(/',
                    $code,
                    $m,
                    PREG_OFFSET_CAPTURE
                )
            ) {
                break;
            }
            $name = $m[1][0];
            $start = $m[0][1];
            $open = $start + strlen($m[0][0]) - 1;
            $close = $this->matching($code, $open);
            if ($close === null) {
                break;
            }
            $inner = substr($code, $open + 1, $close - $open - 1);
            if ($name === 'matrix') {
                $replacement = '[' . $inner . ']';
            } else if (self::RENAMES[$name] === '' || ($name === 'ev' && !$this->has_top_level_comma($inner))) {
                $replacement = '(' . $inner . ')';
                if (in_array($name, self::APPROXIMATED, true)) {
                    $this->approximated[$name] = $name;
                }
            } else {
                $replacement = self::RENAMES[$name] . "\u{0001}" . '(' . $inner . ')';
            }
            $code = substr($code, 0, $start) . $replacement . substr($code, $close + 1);
        }
        return str_replace("\u{0001}", '', $code);
    }

    /**
     * Does a text contain a comma outside brackets?
     *
     * @param string $text
     * @return bool
     */
    private function has_top_level_comma(string $text): bool {
        $depth = 0;
        foreach (str_split($text) as $c) {
            if ($c === '(' || $c === '[') {
                $depth++;
            } else if ($c === ')' || $c === ']') {
                $depth--;
            } else if ($c === ',' && $depth === 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * Position of the closing bracket for the one at $pos.
     *
     * @param string $code
     * @param int $pos
     * @return int|null
     */
    private function matching(string $code, int $pos): ?int {
        $depth = 0;
        $len = strlen($code);
        for ($i = $pos; $i < $len; $i++) {
            if ($code[$i] === '(' || $code[$i] === '[') {
                $depth++;
            } else if ($code[$i] === ')' || $code[$i] === ']') {
                $depth--;
                if ($depth === 0) {
                    return $i;
                }
            }
        }
        return null;
    }

    /**
     * Translate STACK castext (question text, feedback) into AlgebraPro text.
     *
     * {@expr@} stays as it is (AlgebraPro evaluates it too), {#expr#} becomes {@expr@},
     * and expressions inside are translated. Block tags such as [[if]] are reported.
     *
     * @param string $text
     * @return string
     */
    public function translate_castext(string $text): string {
        $text = preg_replace_callback('/\{([@#])(.+?)\1\}/s', function (array $m) {
            $expr = trim($this->translate(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5)));
            if ($m[1] === '#' && preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $expr)) {
                return '{' . $expr . '}';
            }
            return '{@' . htmlspecialchars($expr, ENT_NOQUOTES) . '@}';
        }, $text);
        if (
            preg_match_all('/\[\[\s*(if|foreach|define|jsxgraph|geogebra|parsons|comment|todo|facts|escape|' .
                'lang|textdownload|javascript|reveal|style|template|include|adapt\w*|hint|cors)\b/i', $text, $m)
        ) {
            foreach (array_unique(array_map('strtolower', $m[1])) as $block) {
                if ($block === 'comment' || $block === 'todo') {
                    $this->approximated['[[' . $block . ']]'] = '[[' . $block . ']]';
                } else {
                    $this->unsupported['[[' . $block . ']]'] = '[[' . $block . ']]';
                }
            }
        }
        return $text;
    }

    /**
     * Is a name an AlgebraPro function after translation?
     *
     * @param string $name
     * @return bool
     */
    public static function is_known_function(string $name): bool {
        return functions::is_function($name, true);
    }
}
