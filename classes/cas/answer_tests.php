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
 * The answer tests used by potential response tree nodes.
 *
 * Every test compares the student expression (sans) with the teacher expression (tans).
 * The tests never throw: a problem with the teacher's expression gives a failed result
 * with the error flag set, so a broken node cannot break an attempt.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class answer_tests {
    /** @var string[] Available tests. */
    public const TESTS = [
        'AlgEquiv', 'EqualComAss', 'CasEqual', 'Expanded', 'FacForm', 'Diff', 'Int',
        'NumRelative', 'NumAbsolute', 'SigFigs', 'GT', 'GTE', 'Units', 'UnitsStrict',
        'MatrixEquiv', 'String', 'StringSloppy',
    ];

    /** @var string[] Tests that read the raw text of the student's answer. */
    public const RAWTESTS = ['SigFigs', 'Units', 'UnitsStrict', 'String', 'StringSloppy'];

    /** @var string[] Tests that take an option. */
    public const OPTIONTESTS = ['Diff', 'Int', 'NumRelative', 'NumAbsolute', 'SigFigs', 'Units', 'UnitsStrict'];

    /** @var float Share of a value that is rounding noise: 1.05 is within 0.05 of 1, although 1.05 - 1 > 0.05 for a computer. */
    private const ROUNDING = 1e-12;

    /**
     * A language string of the plugin, or its id outside Moodle.
     *
     * @param string $id String id.
     * @param mixed $a Parameter.
     * @return string
     */
    private static function text(string $id, $a = null): string {
        return function_exists('get_string') ? get_string($id, 'qtype_algebrapro', $a) : $id;
    }

    /**
     * Run a test.
     *
     * @param string $test Test name from {@see TESTS}.
     * @param node|null $sans Student expression (null for tests on raw text when it does not parse).
     * @param node|null $tans Teacher expression (null for raw tests).
     * @param string $options Test option.
     * @param string $sansraw Raw student text.
     * @param string $tansraw Raw teacher text (with {var} placeholders).
     * @param environment $env Environment for resolving teacher values.
     * @param float $tolerance Question tolerance.
     * @return answer_test_result
     */
    public static function run(
        string $test,
        ?node $sans,
        ?node $tans,
        string $options,
        string $sansraw,
        string $tansraw,
        environment $env,
        float $tolerance
    ): answer_test_result {
        try {
            return budget::run(
                fn() => self::dispatch($test, $sans, $tans, trim($options), $sansraw, $tansraw, $env, $tolerance),
                budget::TESTWORK
            );
        } catch (cas_exception $e) {
            return new answer_test_result(false, 'AT' . $test . '_error_' . $e->errorcode, null, null, true, $e->get_text());
        } catch (\Throwable $e) {
            // Arithmetic errors (overflow, ValueError) must never reach the student. The author gets a plain reason.
            $reason = ($e instanceof \DivisionByZeroError || $e instanceof \ArithmeticError)
                ? 'err_testarithmetic' : 'err_testinternal';
            return new answer_test_result(false, 'AT' . $test . '_error', null, null, true, self::text($reason));
        }
    }

    /**
     * Dispatch to the test implementation.
     *
     * @param string $test
     * @param node|null $sans
     * @param node|null $tans
     * @param string $options
     * @param string $sansraw
     * @param string $tansraw
     * @param environment $env
     * @param float $tolerance
     * @return answer_test_result
     */
    private static function dispatch(
        string $test,
        ?node $sans,
        ?node $tans,
        string $options,
        string $sansraw,
        string $tansraw,
        environment $env,
        float $tolerance
    ): answer_test_result {
        if (!in_array($test, self::RAWTESTS, true) && ($sans === null || $tans === null)) {
            throw new cas_exception('missingexpression');
        }
        switch ($test) {
            case 'AlgEquiv':
                return self::alg_equiv($sans, $tans, $tolerance);
            case 'MatrixEquiv':
                return self::matrix_equiv($sans, $tans, $tolerance);
            case 'EqualComAss':
                $ok = structure::comass_signature($sans) === structure::comass_signature($tans);
                return self::result($ok, $test);
            case 'CasEqual':
                $ok = simplifier::simplify($sans)->signature() === simplifier::simplify($tans)->signature();
                return self::result($ok, $test);
            case 'Expanded':
                if (!equivalence::equivalent($sans, $tans, $tolerance)) {
                    return new answer_test_result(false, 'ATExpanded_notalgequiv');
                }
                if (!structure::is_expanded($sans)) {
                    return new answer_test_result(false, 'ATExpanded_notexpanded', 'notexpanded');
                }
                return self::result(true, $test);
            case 'FacForm':
                if (!equivalence::equivalent($sans, $tans, $tolerance)) {
                    return new answer_test_result(false, 'ATFacForm_notalgequiv');
                }
                $problem = structure::factored_problem($sans);
                if ($problem !== null) {
                    return new answer_test_result(false, 'ATFacForm_' . $problem, 'facform' . $problem);
                }
                return self::result(true, $test);
            case 'Diff':
                return self::diff($sans, $tans, $options, $env, $tolerance);
            case 'Int':
                return self::integral($sans, $tans, $options, $env, $tolerance);
            case 'NumRelative':
            case 'NumAbsolute':
                return self::numeric($test, $sans, $tans, $options);
            case 'GT':
            case 'GTE':
                $a = self::number($sans);
                $b = self::number($tans);
                return self::result($test === 'GT' ? $a > $b : $a >= $b, $test);
            case 'SigFigs':
                return self::sigfigs($sansraw, $tans, $tansraw, $options, $env);
            case 'Units':
            case 'UnitsStrict':
                return self::units($test, $sansraw, $tansraw, $options, $env, $tolerance);
            case 'String':
                return self::result(trim($sansraw) === trim(self::raw_teacher($tansraw, $env)), $test);
            case 'StringSloppy':
                $clean = fn(string $s) => mb_strtolower(preg_replace('/\s+/', '', $s));
                return self::result($clean($sansraw) === $clean(self::raw_teacher($tansraw, $env)), $test);
        }
        throw new cas_exception('unknowntest', $test);
    }

    /**
     * Standard true or false result.
     *
     * @param bool $ok
     * @param string $test
     * @return answer_test_result
     */
    private static function result(bool $ok, string $test): answer_test_result {
        return new answer_test_result($ok, 'AT' . $test . '_' . ($ok ? 'true' : 'false'));
    }

    /**
     * Algebraic equivalence.
     *
     * @param node $sans
     * @param node $tans
     * @param float $tolerance
     * @return answer_test_result
     */
    private static function alg_equiv(node $sans, node $tans, float $tolerance): answer_test_result {
        if (
            ($sans->type === node::LIST) !== ($tans->type === node::LIST)
                || ($sans->type === node::EQ) !== ($tans->type === node::EQ)
        ) {
            return new answer_test_result(false, 'ATAlgEquiv_wrongtype', 'wrongtype');
        }
        if ($sans->is_matrix() && $tans->is_matrix()) {
            return self::matrix_equiv($sans, $tans, $tolerance);
        }
        return self::result(equivalence::equivalent($sans, $tans, $tolerance), 'AlgEquiv');
    }

    /**
     * Matrix equivalence: same dimensions and equivalent entries.
     *
     * @param node $sans
     * @param node $tans
     * @param float $tolerance
     * @return answer_test_result
     */
    private static function matrix_equiv(node $sans, node $tans, float $tolerance): answer_test_result {
        if (!$sans->is_matrix()) {
            return new answer_test_result(false, 'ATMatrixEquiv_notmatrix', 'notmatrix');
        }
        if (!$tans->is_matrix()) {
            throw new cas_exception('notmatrix');
        }
        $ds = matrix_engine::dims($sans);
        $dt = matrix_engine::dims($tans);
        if ($ds !== $dt) {
            return new answer_test_result(
                false,
                'ATMatrixEquiv_dims',
                'matrixdims',
                ['given' => $ds[0] . "\u{00D7}" . $ds[1], 'expected' => $dt[0] . "\u{00D7}" . $dt[1]]
            );
        }
        $wrong = 0;
        foreach ($sans->args as $i => $row) {
            foreach ($row->args as $j => $entry) {
                if (!equivalence::equivalent($entry, $tans->args[$i]->args[$j], $tolerance)) {
                    $wrong++;
                }
            }
        }
        if ($wrong) {
            return new answer_test_result(false, 'ATMatrixEquiv_entries', 'matrixentries', (string)$wrong);
        }
        return self::result(true, 'MatrixEquiv');
    }

    /**
     * The variable for Diff and Int.
     *
     * @param string $options
     * @param environment $env
     * @param node $sans
     * @param node $tans
     * @return string
     */
    private static function variable(string $options, environment $env, node $sans, node $tans): string {
        $var = trim(explode(',', $options)[0]);
        if ($var !== '') {
            $value = $env->get($var);
            return ($value !== null && $value->type === node::SYM) ? (string)$value->value : $var;
        }
        $symbols = array_values(array_diff($tans->symbols(), array_keys(functions::CONSTANTS)));
        return $symbols[0] ?? 'x';
    }

    /**
     * Derivative test: the answers are derivatives; detect an integral instead.
     *
     * @param node $sans
     * @param node $tans
     * @param string $options
     * @param environment $env
     * @param float $tolerance
     * @return answer_test_result
     */
    private static function diff(
        node $sans,
        node $tans,
        string $options,
        environment $env,
        float $tolerance
    ): answer_test_result {
        if (equivalence::equivalent($sans, $tans, $tolerance)) {
            return self::result(true, 'Diff');
        }
        $x = self::variable($options, $env, $sans, $tans);
        $isintegral = $sans->depends_on($x) && budget::attempt(
            fn() => equivalence::equivalent(differentiator::diff($sans, $x, 2), $tans, $tolerance)
        );
        if ($isintegral) {
            return new answer_test_result(false, 'ATDiff_int', 'diffint');
        }
        if (equivalence::equivalent($sans, node::neg($tans), $tolerance)) {
            return new answer_test_result(false, 'ATDiff_sign', 'sign');
        }
        return self::result(false, 'Diff');
    }

    /**
     * Antiderivative test: d/dx of the student's answer equals d/dx of the teacher's.
     *
     * Any constant of integration is accepted, also equivalent forms that differ by a
     * constant (such as sin(x)^2 and -cos(x)^2 / 2).
     *
     * @param node $sans
     * @param node $tans
     * @param string $options
     * @param environment $env
     * @param float $tolerance
     * @return answer_test_result
     */
    private static function integral(
        node $sans,
        node $tans,
        string $options,
        environment $env,
        float $tolerance
    ): answer_test_result {
        $x = self::variable($options, $env, $sans, $tans);
        // The model answer itself stays correct, also when its derivative is too much work.
        $same = $sans->signature() === $tans->signature()
            || budget::attempt(fn() => equivalence::equivalent($sans, $tans, $tolerance));
        try {
            $ds = differentiator::diff($sans, $x);
            $dt = differentiator::diff($tans, $x);
            $correct = equivalence::equivalent($ds, $dt, $tolerance);
        } catch (cas_exception $e) {
            if (!$same || $e->errorcode !== 'toolarge') {
                throw $e;
            }
            $correct = true;
        }
        if ($correct) {
            $constants = array_diff($sans->symbols(), $tans->symbols(), array_keys(functions::CONSTANTS), [$x]);
            return new answer_test_result(true, $constants ? 'ATInt_true' : 'ATInt_true_noconst');
        }
        if (budget::attempt(fn() => equivalence::equivalent($sans, differentiator::diff($dt, $x), $tolerance))) {
            return new answer_test_result(false, 'ATInt_diff', 'intdiff');
        }
        return self::result(false, 'Int');
    }

    /**
     * Numeric value of a constant expression.
     *
     * @param node $n
     * @return float
     */
    private static function number(node $n): float {
        $v = evaluator::try_constant($n);
        if ($v === null) {
            throw new cas_exception('notnumber');
        }
        return $v;
    }

    /**
     * Relative or absolute numerical comparison.
     *
     * @param string $test
     * @param node $sans
     * @param node $tans
     * @param string $options
     * @return answer_test_result
     */
    private static function numeric(string $test, node $sans, node $tans, string $options): answer_test_result {
        $tol = $options === '' ? 0.05 : (float)$options;
        if (!is_finite($tol) || $tol < 0) {
            throw new cas_exception('badoption', $options);
        }
        $a = evaluator::try_constant($sans);
        if ($a === null) {
            return new answer_test_result(false, 'AT' . $test . '_notnumber', 'notnumber');
        }
        $b = self::number($tans);
        $limit = $test === 'NumRelative' ? $tol * abs($b) : $tol;
        $ok = abs($a - $b) <= $limit + self::ROUNDING * max(abs($a), abs($b));
        return self::result($ok, $test);
    }

    /**
     * Teacher text with {var} placeholders replaced by their values.
     *
     * @param string $text
     * @param environment $env
     * @return string
     */
    private static function raw_teacher(string $text, environment $env): string {
        return preg_replace_callback('/\{\s*([A-Za-z][A-Za-z0-9_]*)\s*\}/', function (array $m) use ($env) {
            $value = $env->get($m[1]);
            return $value === null ? $m[0] : printer::plain(simplifier::simplify($value));
        }, $text);
    }

    /**
     * Significant figures: the right number of figures and the right value at that precision.
     *
     * @param string $sansraw
     * @param node|null $tans
     * @param string $tansraw
     * @param string $options Number of figures.
     * @param environment $env
     * @return answer_test_result
     */
    private static function sigfigs(
        string $sansraw,
        ?node $tans,
        string $tansraw,
        string $options,
        environment $env
    ): answer_test_result {
        $n = (int)$options;
        if ($n < 1 || $n > 15) {
            throw new cas_exception('badoption', $options);
        }
        $literal = trim(input_normalizer::normalise($sansraw, true));
        $counts = number::sigfigs($literal);
        if ($counts === null) {
            return new answer_test_result(false, 'ATSigFigs_notnumber', 'notnumber');
        }
        $tans ??= $env->evaluate($tansraw);
        $expected = self::number($tans);
        $value = self::number((new parser(false, []))->parse($literal));
        $okvalue = abs($value - number::round_sigfigs($expected, $n)) <= 1e-9 * abs($expected);
        $okcount = $n >= $counts[0] && $n <= $counts[1];
        if (!$okcount) {
            return new answer_test_result(
                false,
                $okvalue ? 'ATSigFigs_wrongfigures_rightvalue' : 'ATSigFigs_wrongfigures',
                'sigfigs',
                (string)$n
            );
        }
        return self::result($okvalue, 'SigFigs');
    }

    /**
     * Physical quantities with units.
     *
     * @param string $test Units or UnitsStrict.
     * @param string $sansraw
     * @param string $tansraw
     * @param string $options Relative tolerance.
     * @param environment $env
     * @param float $tolerance
     * @return answer_test_result
     */
    private static function units(
        string $test,
        string $sansraw,
        string $tansraw,
        string $options,
        environment $env,
        float $tolerance
    ): answer_test_result {
        $tol = $options === '' ? $tolerance : (float)$options;
        try {
            // A decimal comma is only left here when the question accepts it: else the answer is not valid.
            $s = unit_engine::quantity(unit_engine::decimal_points($sansraw));
        } catch (cas_exception $e) {
            return new answer_test_result(false, 'AT' . $test . '_badunits', 'unitsmissing');
        }
        $t = unit_engine::quantity($tansraw, $env);
        if ($s[1] !== $t[1]) {
            return new answer_test_result(
                false,
                'AT' . $test . '_incompatible',
                'unitsincompatible',
                unit_engine::describe($t[1])
            );
        }
        $ok = abs($s[0] - $t[0]) <= ($tol + self::ROUNDING) * max(abs($t[0]), 1e-300);
        if ($test === 'UnitsStrict' && preg_replace('/\s+/', '', $s[3]) !== preg_replace('/\s+/', '', $t[3])) {
            return new answer_test_result(
                false,
                'ATUnitsStrict_otherunit' . ($ok ? '_rightvalue' : ''),
                'unitsstrict',
                $t[3]
            );
        }
        return self::result($ok, $test);
    }
}
