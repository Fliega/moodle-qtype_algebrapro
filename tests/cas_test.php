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

namespace qtype_algebrapro;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use qtype_algebrapro\cas\answer_tests;
use qtype_algebrapro\cas\budget;
use qtype_algebrapro\cas\cas_exception;
use qtype_algebrapro\cas\castext;
use qtype_algebrapro\cas\environment;
use qtype_algebrapro\cas\equivalence;
use qtype_algebrapro\cas\evaluator;
use qtype_algebrapro\cas\input_normalizer;
use qtype_algebrapro\cas\number;
use qtype_algebrapro\cas\parser;
use qtype_algebrapro\cas\printer;
use qtype_algebrapro\cas\prt_evaluator;
use qtype_algebrapro\cas\random_variables;
use qtype_algebrapro\cas\simplifier;
use qtype_algebrapro\cas\unit_engine;

#[CoversClass(parser::class)]
#[CoversClass(printer::class)]
#[CoversClass(input_normalizer::class)]
#[CoversClass(answer_tests::class)]
#[CoversClass(budget::class)]
#[CoversClass(random_variables::class)]
#[CoversClass(castext::class)]
#[CoversClass(unit_engine::class)]
#[CoversClass(prt_evaluator::class)]
#[CoversClass(environment::class)]
#[CoversClass(\qtype_algebrapro\local\tolerance::class)]
/**
 * Tests for the algebra engine: parsing, printing, answer tests, random variables and response trees.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_algebrapro\cas\parser
 * @covers     \qtype_algebrapro\cas\printer
 * @covers     \qtype_algebrapro\cas\input_normalizer
 * @covers     \qtype_algebrapro\cas\answer_tests
 * @covers     \qtype_algebrapro\cas\budget
 * @covers     \qtype_algebrapro\cas\random_variables
 * @covers     \qtype_algebrapro\cas\castext
 * @covers     \qtype_algebrapro\cas\unit_engine
 * @covers     \qtype_algebrapro\cas\prt_evaluator
 * @covers     \qtype_algebrapro\cas\environment
 * @covers     \qtype_algebrapro\local\tolerance
 */
final class cas_test extends \advanced_testcase {
    /**
     * Parse a student answer.
     *
     * @param string $text
     * @param string[] $vars
     * @return \qtype_algebrapro\cas\node
     */
    private function student(string $text, array $vars = ['x']): \qtype_algebrapro\cas\node {
        return (new parser(false, $vars))->parse(input_normalizer::normalise($text, true));
    }

    /**
     * Student answers and their plain form.
     *
     * @return array
     */
    public static function parse_provider(): array {
        return [
            ['6x - 1', '6*x-1'],
            ['2xsin(x^2)', '2*x*sin(x^2)'],
            ['sin^2(x)', 'sin(x)^2'],
            ['3,5x', '3.5*x'],
            ['\frac{1}{x}', '1/x'],
            ['x\cdot 2', 'x*2'],
            ['(x+1)(x-1)', '(x+1)*(x-1)'],
            ['$x^{2}+1$', 'x^2+1'],
        ];
    }

    /**
     * Implicit multiplication, LaTeX input and decimal commas.
     *
     * @param string $input
     * @param string $plain
     */
    #[DataProvider('parse_provider')]
    public function test_parse_student(string $input, string $plain): void {
        $this->assertSame($plain, str_replace(' ', '', printer::plain($this->student($input))));
    }

    /**
     * The server and the page (tests/js) read these answers in the same way.
     *
     * @return array
     */
    public static function answers_provider(): array {
        $answers = json_decode(file_get_contents(__DIR__ . '/fixtures/answers.json'), true);
        return array_combine(array_column($answers, 'text'), array_map(fn(array $answer): array => [$answer], $answers));
    }

    /**
     * Raised digits, spaces of other alphabets, decimal commas and units.
     *
     * @param array $answer
     */
    #[DataProvider('answers_provider')]
    public function test_answers_as_typed(array $answer): void {
        global $CFG;
        require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
        $question = \test_question_maker::make_question('algebrapro', 'derivative');
        $question->allowdecimalcomma = $answer['comma'] ?? true;
        $input = ['name' => 'ans1', 'type' => $answer['type'] ?? 'algebraic'];
        $read = fn(string $text): array => $question->validate_input($input, $text);
        $result = $read($answer['text']);
        if (!empty($answer['blank'])) {
            $this->assertSame('blank', $result['status']);
            return;
        }
        $error = $answer['error'] ?? '';
        $this->assertSame($error === '' ? 'valid' : 'invalid', $result['status'], $result['error']);
        if ($error !== '') {
            $start = explode('{$a', get_string_manager()->load_component_strings('qtype_algebrapro', 'en')['err_' . $error])[0];
            $this->assertStringStartsWith($start, $result['error']);
        }
        if (isset($answer['plain'])) {
            $this->assertSame($answer['plain'], str_replace(' ', '', $result['plain']));
        }
        if (isset($answer['same'])) {
            $this->assertSame($read($answer['same'])['plain'], $result['plain']);
        }
    }

    /**
     * Syntax errors come with a language string the student can act on.
     *
     * @return array
     */
    public static function error_provider(): array {
        return [
            ['(x+1', 'unclosed'],
            ['x+)', 'unopened'],
            ['sin x', 'needbrackets'],
            ['x2', 'digitafter'],
            ['z+1', 'unknownname'],
            ['2 3', 'twonumbers'],
            ['x≈2', 'badchar'],
            ['x*', 'unexpectedend'],
            ['*x', 'missingoperand'],
            ['', 'empty'],
        ];
    }

    /**
     * Error codes for invalid answers.
     *
     * @param string $input
     * @param string $code
     */
    #[DataProvider('error_provider')]
    public function test_parse_errors(string $input, string $code): void {
        try {
            $this->student($input);
            $this->fail('No exception for ' . $input);
        } catch (cas_exception $e) {
            $this->assertSame($code, $e->errorcode);
            $this->assertNotEmpty($e->get_text());
            $this->assertStringNotContainsString('[[', $e->get_text());
        }
    }

    /**
     * Answer tests.
     *
     * @return array
     */
    public static function answer_test_provider(): array {
        return [
            ['AlgEquiv', 'sin^2(x)+cos^2(x)', '1', '', true],
            ['AlgEquiv', '(x+1)^2', 'x^2+2*x+1', '', true],
            ['AlgEquiv', '(x+1)^2', 'x^2+2*x+2', '', false],
            ['FacForm', '(x-1)(x+1)', 'x^2-1', 'x', true],
            ['FacForm', 'x^2-1', 'x^2-1', 'x', false],
            ['FacForm', '(2x+2)(x-1)', '2*x^2-2', 'x', false],
            ['Expanded', 'x^2+2x+1', '(x+1)^2', '', true],
            ['Expanded', '(x+1)^2', '(x+1)^2', '', false],
            ['EqualComAss', 'b+a', 'a+b', '', true],
            ['EqualComAss', 'x+x', '2*x', '', false],
            ['Diff', '6x - 3', 'diff(3*x^2-3*x, x)', 'x', true],
            ['Int', 'x^3/3 + c', 'x^3/3', 'x', true],
            ['Int', '2x', 'x^3/3', 'x', false],
            ['SigFigs', '3.14', 'pi', '3', true],
            ['SigFigs', '3.1416', 'pi', '3', false],
            ['Units', '981 cm/s^2', '9.81 m/s^2', '0.001', true],
            ['Units', '9.81 m/s', '9.81 m/s^2', '0.001', false],
            ['UnitsStrict', '1.2 kJ', '1200 J', '', false],
            ['MatrixEquiv', '[[2x,1],[0,x^2]]', '[[2*x,1],[0,x*x]]', '', true],
            ['MatrixEquiv', '[[2x,1]]', '[[2*x,1],[0,x*x]]', '', false],
            ['NumRelative', '3.15', 'pi', '0.01', true],
            ['GT', '5', '3', '', true],
            ['String', 'Hello', 'Hello', '', true],
            // Small numbers are compared relative to their size.
            ['AlgEquiv', '6.62607*10^-34', '6.62607*10^-34', '', true],
            ['AlgEquiv', '0', '6.62607*10^-34', '', false],
            ['AlgEquiv', '9.1*10^-31', '1.6*10^-19', '', false],
            ['AlgEquiv', '2*10^-6*x', '10^-6*x', '', false],
            ['AlgEquiv', '10^-6*(x+x)', '2*10^-6*x', '', true],
            ['AlgEquiv', '10^7*x = 4*10^7', 'x = 3', '', false],
            ['AlgEquiv', '10^7*x = 3*10^7', 'x = 3', '', true],
            // Usual roundings of small numbers count as before, up to a thousandth of the number.
            ['AlgEquiv', '0.01667', '1/60', '', true],
            ['AlgEquiv', '0.0010001', '0.001', '', true],
            ['AlgEquiv', '0.0010011', '0.001', '', false],
            ['AlgEquiv', '0.016667*x', 'x/60', '', true],
            ['AlgEquiv', '0.016667*x + 0.5', 'x/60 + 1/2', '', true],
            ['AlgEquiv', '0.016667*x = 0.5', 'x = 30', '', true],
            ['AlgEquiv', '8.854*10^-12', '8.8541878*10^-12', '', true],
            ['AlgEquiv', '8.8*10^-12', '8.8541878*10^-12', '', false],
            // Rounding noise still counts as zero.
            ['AlgEquiv', '0.1+0.2-0.3', '0', '', true],
            ['AlgEquiv', 'sin(pi)', '0', '', true],
            ['AlgEquiv', 'cos(x)^2+sin(x)^2-1', '0', '', true],
            ['AlgEquiv', 'x-x', '0', '', true],
            ['AlgEquiv', 'sqrt(2)^2-2', '0', '', true],
            ['AlgEquiv', 'exp(-30)', '0', '', false],
            ['SigFigs', '1.23*10^-34', '6.63*10^-34', '3', false],
            ['SigFigs', '6.63*10^-34', '6.62607*10^-34', '3', true],
            // Answers exactly at the tolerance are accepted, the next ones are not.
            ['AlgEquiv', '1.00001', '1', '', true],
            ['AlgEquiv', '0.99999', '1', '', true],
            ['AlgEquiv', '0.99998', '1', '', false],
            ['NumAbsolute', '1.05', '1', '0.05', true],
            ['NumAbsolute', '1.0501', '1', '0.05', false],
            ['NumRelative', '1.1', '1', '0.1', true],
            ['NumRelative', '0.8999', '1', '0.1', false],
            ['Units', '1.01 m', '1 m', '0.01', true],
            ['Units', '9,81 m/s^2', '9.81 m/s^2', '0.001', true],
            ['Units', '9,71 m/s^2', '9.81 m/s^2', '0.001', false],
            // The place of a minus sign does not matter, a sign too many does.
            ['EqualComAss', '-1+x', 'x-1', '', true],
            ['EqualComAss', '-3+2x', '2*x-3', '', true],
            ['EqualComAss', '-2x+3', '3-2*x', '', true],
            ['EqualComAss', '-(x/2)', '-x/2', '', true],
            ['EqualComAss', 'x+1', 'x-1', '', false],
            ['EqualComAss', '1-x', 'x-1', '', false],
            ['EqualComAss', '(-2)*(-x)', '2*x', '', false],
            ['StringSloppy', ' hello  ', 'Hello', '', true],
        ];
    }

    /**
     * Pairs of numbers at the limit of the tolerance.
     *
     * @return array[]
     */
    public static function limit_provider(): array {
        return [
            ['0.475', '0.5', 0.05, true],
            ['0.525', '0.5', 0.05, true],
            ['0.474', '0.5', 0.05, false],
            ['0.19', '0.2', 0.05, true],
            ['0.21', '0.2', 0.05, true],
            ['0.189', '0.2', 0.05, false],
            ['0.099', '0.1', 0.01, true],
            ['0.101', '0.1', 0.01, true],
            ['0.0989', '0.1', 0.01, false],
            ['0.95', '1', 0.05, true],
            ['1.05', '1', 0.05, true],
            ['0.949', '1', 0.05, false],
            ['19', '20', 0.05, true],
            ['0.999', '1', 0.001, true],
            ['0.0999*x', '0.1*x', 0.001, true],
            ['0', '6.6*10^-34', 0.05, false],
            ['0', '6.6*10^-34', 0.00001, false],
        ];
    }

    /**
     * An answer exactly at the limit is accepted on both sides, although the computer cannot store most decimals exactly.
     *
     * @param string $answer
     * @param string $model
     * @param float $tolerance
     * @param bool $expected
     */
    #[DataProvider('limit_provider')]
    public function test_answer_at_the_limit(string $answer, string $model, float $tolerance, bool $expected): void {
        $a = parser::parse_author($answer);
        $b = parser::parse_author($model);
        $this->assertSame($expected, equivalence::equivalent($a, $b, $tolerance));
        $this->assertSame($expected, equivalence::equivalent($b, $a, $tolerance));
    }

    /**
     * Each answer test gives the expected result.
     *
     * @param string $test
     * @param string $sans
     * @param string $tans
     * @param string $options
     * @param bool $expected
     */
    #[DataProvider('answer_test_provider')]
    public function test_answer_tests(string $test, string $sans, string $tans, string $options, bool $expected): void {
        $env = new environment('x');
        $raw = in_array($test, answer_tests::RAWTESTS, true);
        $sn = null;
        try {
            $sn = $this->student($sans, ['x', 'c', 'a', 'b']);
        } catch (cas_exception $e) {
            $this->assertTrue($raw, 'Student answer did not parse: ' . $sans);
        }
        $tn = $raw ? null : $env->evaluate($tans);
        $result = answer_tests::run($test, $sn, $tn, $options, $sans, $tans, $env, 0.00001);
        $this->assertSame($expected, $result->result, "$test: $sans vs $tans ({$result->note})");
        $this->assertFalse($result->error);
    }

    /**
     * Automatic feedback of answer tests is translated.
     */
    public function test_answer_test_feedback(): void {
        $env = new environment('x');
        $result = answer_tests::run(
            'FacForm',
            $this->student('x^2-1'),
            $env->evaluate('x^2-1'),
            'x',
            'x^2-1',
            'x^2-1',
            $env,
            0.00001
        );
        $this->assertFalse($result->result);
        $this->assertSame(get_string('atfb_facformreducible', 'qtype_algebrapro'), $result->feedback_text());
    }

    /**
     * Random variables are the same for the same seed and different across seeds.
     */
    public function test_random_variables(): void {
        $text = "a = rand_nonzero(-5, 5)\nb = rand(2, 6)\nf(t) := a*t^2 + b\nM = [[a, 1], [0, b]]\nD = det(M)";
        $values = [];
        foreach ([1, 1, 2, 3, 4, 5] as $seed) {
            $env = new environment('x');
            random_variables::evaluate($text, $env, $seed, ['x']);
            $a = printer::plain($env->get('a'));
            $this->assertNotSame('0', $a);
            $this->assertSame(
                printer::plain(simplifier::simplify($env->evaluate('a*b'))),
                printer::plain(simplifier::simplify($env->evaluate('D')))
            );
            $values[] = $a . '|' . printer::plain($env->get('b'));
        }
        $this->assertSame($values[0], $values[1]);
        $this->assertGreaterThan(1, count(array_unique($values)));
    }

    /**
     * Random numbers are the same on every PHP version, so a variant looks the same after a PHP update.
     */
    public function test_next_float(): void {
        $random = new \Random\Randomizer(new \Random\Engine\Mt19937(42));
        $values = array_map(fn() => random_variables::next_float($random), range(1, 1000));
        $expected = [0.7965429842878459, 0.1834347878933684, 0.7796909976126611];
        $this->assertEqualsWithDelta($expected, array_slice($values, 0, 3), 1e-15);
        $this->assertGreaterThanOrEqual(0.0, min($values));
        $this->assertLessThan(1.0, max($values));
        if (method_exists($random, 'nextFloat')) {
            $core = new \Random\Randomizer(new \Random\Engine\Mt19937(42));
            $this->assertSame(array_map(fn() => $core->nextFloat(), range(1, 1000)), $values);
        }
    }

    /**
     * Random variables report problems with the line number.
     */
    public function test_random_variable_errors(): void {
        $env = new environment('x');
        try {
            random_variables::evaluate("a = 2\nb = rand(5, 1)", $env, 1, ['x']);
            $this->fail('No exception');
        } catch (cas_exception $e) {
            $this->assertSame('instatement', $e->errorcode);
            $this->assertStringContainsString('2', $e->get_text());
        }
        $this->expectException(cas_exception::class);
        random_variables::evaluate('x = 3', new environment('x'), 1, ['x']);
    }

    /**
     * Question text with {var} and {@expr@} placeholders.
     */
    public function test_castext(): void {
        $env = new environment('x');
        random_variables::evaluate("a = 3\np = a*x^2 - x", $env, 1, ['x']);
        $html = castext::render('<p>\( f(x) = {@p@} \), a = {a}, derivative {@diff(p, x)@}.</p>', $env);
        $this->assertStringContainsString('3x^{2}', str_replace(' ', '', $html));
        $this->assertStringContainsString('a = 3', $html);
        $this->assertStringContainsString('6', $html);
    }

    /**
     * A coefficient of one is left out in front of a factor only, never where the number itself is meant.
     */
    public function test_castext_keeps_the_number_one(): void {
        $env = new environment('x');
        random_variables::evaluate("a = 1\nA = [[1, 2], [0, 1]]\nM = [[1, 0, 1], [0, 1, 1]]", $env, 1, ['x']);
        $this->assertSame(
            '\(\begin{bmatrix}1 & 2 \\\\ 0 & 1\end{bmatrix}\)',
            str_replace('&amp;', '&', castext::render('\({@A@}\)', $env))
        );
        $this->assertSame(
            '\(\begin{bmatrix}1 & 0 & 1 \\\\ 0 & 1 & 1\end{bmatrix}\)',
            str_replace('&amp;', '&', castext::render('\({@M@}\)', $env))
        );
        foreach (['0 < x \le 1 \le y', '1 \pm x', 'x \neq 1 \quad y', '1 \lnot p', '1\, m', '1 \cdot 2'] as $math) {
            $this->assertSame($math, castext::clean_math_expression($math));
        }
        $this->assertSame('x + \sin(x) + \pi', castext::clean_math_expression('1x + 1 \sin(x) + 1\pi'));
        $this->assertSame('\(\sqrt{2}\)', castext::render('\({a}\sqrt{2}\)', $env));
    }

    /**
     * Formulas the author wrote without values of the question are not changed.
     */
    public function test_castext_leaves_other_formulas_alone(): void {
        $env = new environment('x');
        random_variables::evaluate('a = 1', $env, 1, ['x']);
        foreach (['\(U = 1 V\)', '\(10 - 0 = 10\)', '\(x^1 + 0\)', '$1 m$', '\(\{1 a, 2 b\}\)'] as $math) {
            $this->assertSame($math . ', a = 1', castext::render($math . ', a = {a}', $env));
        }
    }

    /**
     * Values of more than one digit stay together as an exponent, an index or a part of a fraction.
     */
    public function test_castext_keeps_the_braces_of_latex(): void {
        $env = new environment('x');
        random_variables::evaluate("a = 12\nb = 35\nc = -2\ns = x + 1", $env, 1, ['x']);
        foreach (
            [
                '\(x^{a}\)' => '\(x^{12}\)',
                '\(x^{@a@}\)' => '\(x^{12}\)',
                '\(t_{a}\)' => '\(t_{12}\)',
                '\(\frac{a}{b}\)' => '\(\frac{12}{35}\)',
                '\(\frac{@a@}{@b@}\)' => '\(\frac{12}{35}\)',
                '\(\sqrt{a}\)' => '\(\sqrt{12}\)',
                '\({a}x + {c}\)' => '\(12x - 2\)',
                '\(3{s}\)' => '\(3\left(x + 1\right)\)',
                '\({s} = 2{s}\)' => '\(x + 1 = 2\left(x + 1\right)\)',
            ] as $text => $expected
        ) {
            $this->assertSame($expected, castext::render($text, $env));
        }
    }

    /**
     * Units: conversion and incompatible quantities.
     */
    public function test_units(): void {
        [$value, $dims] = unit_engine::quantity('981 cm/s^2');
        [$value2, $dims2] = unit_engine::quantity('9.81 m/s^2');
        $this->assertEqualsWithDelta($value2, $value, 1e-9);
        $this->assertSame($dims2, $dims);
        try {
            unit_engine::quantity('3 Nm');
            $this->fail('Nm is not a unit.');
        } catch (cas_exception $e) {
            $this->assertSame(['badunits', 'Nm'], [$e->errorcode, $e->a]);
        }
        $this->expectException(cas_exception::class);
        unit_engine::quantity('9.81 parsecs per fortnight');
    }

    /**
     * Numbers keep their digits when they are printed, stored and read again.
     */
    public function test_number_format(): void {
        $texts = ['0.1', '-2.5', '3', '0.333333333333', '123456.1', '0.0001', '6.674*10^-11', '-0.00000015', '1.38*10^-23',
            '6.022*10^23', '0.000125', '1234567.891'];
        foreach ($texts as $text) {
            $this->assertSame($text, number::format((float)str_replace('*10^', 'e', $text)));
        }
    }

    /**
     * Calculations with physical constants do not collapse to 0.
     */
    public function test_small_constants_in_variables(): void {
        $env = new environment('x');
        $text = "m = 9.1*10^-31\nq = 1.6*10^-19\nk = 3*1.38*10^-23\nr = q/m\nz = 0.1 + 0.2 - 0.3";
        random_variables::evaluate($text, $env, 1, ['x']);
        $value = fn(string $name): float => evaluator::evaluate($env->get_vars()[$name], []);
        $this->assertEqualsWithDelta(1.0, $value('r') / 175824175824.17582, 1e-9);
        $this->assertEqualsWithDelta(1.0, $value('k') / 4.14e-23, 1e-9);
        $this->assertSame('0', printer::plain($env->get_vars()['z']));
    }

    /**
     * An error message names a character of several bytes in full.
     */
    public function test_unknown_character_is_shown_whole(): void {
        foreach (['°', '你', '😀'] as $character) {
            try {
                $this->student('x+' . $character . '+1');
                $this->fail('Accepted ' . $character);
            } catch (cas_exception $e) {
                $this->assertSame($character, $e->a);
            }
        }
    }

    /**
     * A response tree with diagnostic nodes for the chain rule.
     */
    public function test_prt_chain_rule(): void {
        $env = new environment('x');
        random_variables::evaluate("a = 3", $env, 1, ['x']);
        $branch = fn($score, $feedback, $next = -1) => ['mode' => '=', 'score' => $score, 'feedback' => $feedback,
            'next' => $next, 'note' => ''];
        $prt = ['name' => 'prt1', 'weight' => 1, 'first' => 1, 'feedbackvars' => '', 'nodes' => [
            ['id' => 1, 'test' => 'AlgEquiv', 'sans' => 'ans1', 'tans' => '2*a*x*cos(a*x^2)', 'options' => '',
                'quiet' => false, 'true' => $branch(1, 'Correct'), 'false' => $branch(0, '', 2)],
            ['id' => 2, 'test' => 'AlgEquiv', 'sans' => 'ans1', 'tans' => 'cos(a*x^2)', 'options' => '',
                'quiet' => false, 'true' => $branch(0.4, 'Inner'), 'false' => $branch(0, 'Wrong')],
        ]];
        $run = fn(string $answer) => prt_evaluator::evaluate(
            $prt,
            $env,
            ['ans1' => ['node' => $this->student($answer), 'raw' => $answer]],
            0.00001
        );
        $this->assertEqualsWithDelta(1.0, $run('6x cos(3x^2)')->score, 1e-9);
        $inner = $run('cos(3x^2)');
        $this->assertEqualsWithDelta(0.4, $inner->score, 1e-9);
        $this->assertSame(['Inner'], $inner->feedback);
        $this->assertEqualsWithDelta(0.0, $run('x')->score, 1e-9);
    }

    /**
     * A node that cannot run tells the author which node, which field and why.
     */
    public function test_prt_error_names_node_and_field(): void {
        $env = new environment('x');
        random_variables::evaluate("a = 3", $env, 1, ['x']);
        $branch = ['mode' => '=', 'score' => 0, 'feedback' => '', 'next' => -1, 'note' => ''];
        $node = ['id' => 1, 'test' => 'AlgEquiv', 'sans' => 'ans1', 'tans' => '(a*x', 'options' => '',
            'quiet' => false, 'true' => $branch, 'false' => $branch];
        $prt = ['name' => 'prt1', 'weight' => 1, 'first' => 1, 'feedbackvars' => '', 'nodes' => [$node]];
        $inputs = ['ans1' => ['node' => $this->student('x'), 'raw' => 'x']];

        $result = prt_evaluator::evaluate($prt, $env, $inputs, 0.00001);
        $this->assertStringContainsString('Node 1 (AlgEquiv, student answer "ans1", target "(a*x")', $result->error);
        $this->assertStringContainsString('the target could not be evaluated', $result->error);
        $this->assertStringNotContainsString('ATAlgEquiv', $result->error);
        $this->assertStringStartsWith('ATAlgEquiv_error_', $result->testnotes[0]);

        // A blank answer box explains that both expressions are needed.
        $prt['nodes'][0]['tans'] = 'a*x';
        $blank = prt_evaluator::evaluate($prt, $env, ['ans1' => ['node' => null, 'raw' => '']], 0.00001);
        $this->assertStringContainsString('answer box', $blank->error);
    }

    /**
     * Answers that are short to type but very long to calculate.
     *
     * @return array
     */
    public static function expensive_answer_provider(): array {
        $product = fn(int $n) => implode('*', array_map(fn($i) => '(x+' . $i . ')', range(1, $n)));
        $nested = 'x^2-2+(' . str_repeat('(', 5) . 'x+1' . str_repeat(')^24', 5) . ')^0';
        return [
            'derivative of a long product' => ['Diff', $product(150), '2*x', 'ATDiff_false'],
            'derivative of a longer product' => ['Diff', $product(400), '2*x', 'ATDiff_false'],
            'integral with a long product' => ['Int', $product(400), 'x^2', 'ATInt_error_toolarge'],
            'model answer of an integral that is a long product' => ['Int', $product(400), $product(400), 'ATInt_true_noconst'],
            'the same product in another order' => ['Int', $product(150) . '*x', 'x*' . $product(150), 'ATInt_true_noconst'],
            'nested powers' => ['FacForm', $nested, 'x^2-1', 'ATFacForm_error_toolarge'],
        ];
    }

    /**
     * The work for an answer is limited, and the test ends with a note instead of an endless calculation.
     *
     * @param string $test
     * @param string $sans
     * @param string $tans
     * @param string $note
     */
    #[DataProvider('expensive_answer_provider')]
    public function test_work_is_limited(string $test, string $sans, string $tans, string $note): void {
        $result = answer_tests::run(
            $test,
            $this->student($sans),
            parser::parse_author($tans),
            'x',
            $sans,
            $tans,
            new environment('x'),
            1e-5
        );
        $this->assertSame($note, $result->note);
        $this->assertFalse(budget::active());
    }

    /**
     * Long answers of the kind that questions really ask for stay far below the limit.
     *
     * @return array
     */
    public static function long_answer_provider(): array {
        $sum = implode('+', array_map(fn($i) => $i . '*x^' . $i . '*sin(' . $i . '*x)', range(1, 40)));
        $product = implode('*', array_map(fn($i) => '(x+' . $i . ')', range(1, 40)));
        $quotient = '((x^2+1)^5*sin(3*x)*exp(-x^2)*sqrt(x^4+2))/((x^3-x+7)^4*(cos(x)+2)^3*ln(x^2+3))';
        $powers = '(x+1)^24*(x^2+x+1)^20*(x-3)^12';
        $terms = fn(array $range) => implode('+', array_map(fn($i) => $i . '*x^' . $i, $range));
        return [
            'integral, sum of 40 terms' => ['Int', $sum . '+5', $sum],
            'integral, product of 40 factors' => ['Int', $product . '-3', $product],
            'integral, quotient' => ['Int', $quotient . '+1', $quotient],
            'derivative, quotient' => ['Diff', $quotient, $quotient],
            'factored, 40 factors' => ['FacForm', $product, $product],
            'factored, high powers' => ['FacForm', $powers, $powers],
            'expanded, 60 terms' => ['Expanded', $terms(range(1, 60)), $terms(range(60, 1))],
        ];
    }

    /**
     * Long but reasonable answers are still accepted.
     *
     * @param string $test
     * @param string $sans
     * @param string $tans
     */
    #[DataProvider('long_answer_provider')]
    public function test_long_answers_keep_their_grade(string $test, string $sans, string $tans): void {
        $result = answer_tests::run(
            $test,
            $this->student($sans),
            parser::parse_author($tans),
            'x',
            $sans,
            $tans,
            new environment('x'),
            1e-5
        );
        $this->assertTrue($result->result, $result->note);
        $this->assertFalse($result->error);
    }

    /**
     * A calculation inside another one shares its budget, and an optional part leaves enough for the rest.
     */
    public function test_budget(): void {
        $this->assertSame('done', budget::run(function (): string {
            budget::spend(10);
            $this->assertNull(budget::attempt(fn() => budget::spend(1000)));
            budget::run(fn() => budget::spend(40), 1000);
            return 'done';
        }, 100));
        try {
            budget::run(fn() => budget::run(fn() => budget::spend(101), 1000), 100);
            $this->fail('The inner calculation must not get a budget of its own.');
        } catch (cas_exception $e) {
            $this->assertSame('toolarge', $e->errorcode);
        }
        $this->assertFalse(budget::active());
    }

    /**
     * Long words are split into known names with little memory.
     */
    public function test_long_words_are_split(): void {
        $before = memory_get_usage();
        memory_reset_peak_usage();
        $node = $this->student(str_repeat('xy', 1900), ['x', 'y']);
        $this->assertSame(3800 * 2 - 1, $node->size());
        $this->assertLessThan(40 * 1024 * 1024, memory_get_peak_usage() - $before);
        // The split with the fewest parts wins, and a word may end with a function name.
        $this->assertSame('xy*x', printer::plain($this->student('xyx', ['x', 'y', 'xy'])));
        $this->assertSame('x*sin(x)', printer::plain($this->student('xsin(x)')));
    }

    /**
     * A response tree whose branches meet again and again is checked once per node.
     */
    public function test_tree_with_shared_branches(): void {
        $ids = [];
        for ($i = 1; $i <= 60; $i++) {
            $branch = ['next' => $i < 60 ? $i + 1 : -1];
            $ids[$i] = ['true' => $branch, 'false' => $branch];
        }
        $walk = new \ReflectionMethod(\qtype_algebrapro\local\definition::class, 'walk');
        $reached = [];
        $this->assertSame([], $walk->invokeArgs(null, [$ids, 1, [], &$reached, ['prt' => 'prt1']]));
        $this->assertCount(60, $reached);
        // A loop is still found.
        $ids[60]['false']['next'] = 3;
        $reached = [];
        $this->assertCount(1, $walk->invokeArgs(null, [$ids, 1, [], &$reached, ['prt' => 'prt1']]));
    }

    /**
     * Tolerances are read in several notations and always shown as plain decimals.
     */
    public function test_tolerance_parse_and_format(): void {
        $this->assertSame(0.00001, \qtype_algebrapro\local\tolerance::parse('0.00001'));
        $this->assertSame(0.00001, \qtype_algebrapro\local\tolerance::parse('1e-5'));
        $this->assertSame(0.01, \qtype_algebrapro\local\tolerance::parse(' 0,01 '));
        $this->assertNull(\qtype_algebrapro\local\tolerance::parse('0'));
        $this->assertNull(\qtype_algebrapro\local\tolerance::parse('1'));
        $this->assertNull(\qtype_algebrapro\local\tolerance::parse('abc'));
        $this->assertSame('0.00001', \qtype_algebrapro\local\tolerance::format(1.0E-5));
        $this->assertSame('0.25', \qtype_algebrapro\local\tolerance::format(0.25));
        // The database stores eight decimals: anything smaller would be 0 there.
        $smallest = \qtype_algebrapro\local\tolerance::parse('1e-8');
        $this->assertSame('0.00000001', \qtype_algebrapro\local\tolerance::format($smallest));
        $this->assertNull(\qtype_algebrapro\local\tolerance::parse('1e-9'));
    }

    /**
     * The admin setting accepts the default value that the core float check rejected, and the values parse() reads.
     */
    public function test_tolerance_setting(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $page = admin_get_root(true, true)->locate('qtypesettingalgebrapro');
        $found = array_filter((array)$page->settings, fn($s) => $s->plugin === 'qtype_algebrapro' && $s->name === 'tolerance');
        $this->assertCount(1, $found);
        $setting = reset($found);
        foreach (['0.00001', '1e-5', '0,01', '.5', '2.5E-3'] as $value) {
            $this->assertTrue($setting->validate($value), $value);
            $this->assertNotNull(\qtype_algebrapro\local\tolerance::parse($value), $value);
        }
        foreach (['0', '1', '2', 'abc', '1e5', '-0.1'] as $value) {
            $this->assertIsString($setting->validate($value), $value);
        }
        $this->assertSame('', $setting->write_setting('0.00001'));
        $this->assertSame('0.00001', get_config('qtype_algebrapro', 'tolerance'));
    }
}
