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
use qtype_algebrapro\cas\cas_exception;
use qtype_algebrapro\cas\castext;
use qtype_algebrapro\cas\environment;
use qtype_algebrapro\cas\input_normalizer;
use qtype_algebrapro\cas\parser;
use qtype_algebrapro\cas\printer;
use qtype_algebrapro\cas\prt_evaluator;
use qtype_algebrapro\cas\random_variables;
use qtype_algebrapro\cas\simplifier;
use qtype_algebrapro\cas\unit_engine;

/**
 * Tests for the algebra engine: parsing, printing, answer tests, random variables and response trees.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(parser::class)]
#[CoversClass(printer::class)]
#[CoversClass(input_normalizer::class)]
#[CoversClass(answer_tests::class)]
#[CoversClass(random_variables::class)]
#[CoversClass(castext::class)]
#[CoversClass(unit_engine::class)]
#[CoversClass(prt_evaluator::class)]
#[CoversClass(environment::class)]
#[CoversClass(\qtype_algebrapro\local\tolerance::class)]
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
            ['StringSloppy', ' hello  ', 'Hello', '', true],
        ];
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
     * Units: conversion and incompatible quantities.
     */
    public function test_units(): void {
        [$value, $dims] = unit_engine::quantity('981 cm/s^2');
        [$value2, $dims2] = unit_engine::quantity('9.81 m/s^2');
        $this->assertEqualsWithDelta($value2, $value, 1e-9);
        $this->assertSame($dims2, $dims);
        $this->expectException(cas_exception::class);
        unit_engine::quantity('9.81 parsecs per fortnight');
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
