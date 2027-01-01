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
use question_attempt_step;
use question_state;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/question/type/algebrapro/tests/helper.php');

#[CoversClass(\qtype_algebrapro_question::class)]
/**
 * Tests for the question definition class.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_algebrapro_question
 */
final class question_test extends \advanced_testcase {
    /**
     * Start a question with a variant.
     *
     * @param string $which
     * @param int $variant
     * @return \qtype_algebrapro_question
     */
    private function started(string $which, int $variant = 1): \qtype_algebrapro_question {
        $q = \test_question_maker::make_question('algebrapro', $which);
        $q->start_attempt(new question_attempt_step(), $variant);
        return $q;
    }

    public function test_grading_with_partial_credit(): void {
        $q = $this->started('derivative');
        $this->assertEquals([1.0, question_state::$gradedright], $q->grade_response(['ans1' => '6x - 1']));
        $this->assertEquals([1.0, question_state::$gradedright], $q->grade_response(['ans1' => '-1 + 6*x']));
        $this->assertEquals([0.5, question_state::$gradedpartial], $q->grade_response(['ans1' => '6x']));
        $this->assertEquals([0.0, question_state::$gradedwrong], $q->grade_response(['ans1' => '3x^2']));
    }

    public function test_complete_and_gradable(): void {
        $q = $this->started('twoparts');
        $this->assertFalse($q->is_complete_response([]));
        $this->assertFalse($q->is_complete_response(['ans1' => '3']));
        $this->assertTrue($q->is_gradable_response(['ans1' => '3']));
        $this->assertTrue($q->is_complete_response(['ans1' => '3', 'ans2' => '-1']));
        $this->assertFalse($q->is_complete_response(['ans1' => '3', 'ans2' => '(']));
        $this->assertNotEmpty($q->get_validation_error(['ans1' => '3']));
    }

    /**
     * The message names the box and says what is wrong in it.
     */
    public function test_message_for_an_answer_that_cannot_be_read(): void {
        $message = $this->started('twoparts')->get_validation_error(['ans1' => '3', 'ans2' => '(1+2']);
        $this->assertStringContainsString('ans2', $message);
        $this->assertStringContainsString(s(get_string('err_unclosed', 'qtype_algebrapro', '(')), $message);
        $this->assertStringNotContainsString('{$a', $message);
    }

    /**
     * Negative and long exponents of a unit are shown raised.
     */
    public function test_formula_of_a_unit(): void {
        $q = $this->started('derivative');
        $input = ['name' => 'ans1', 'type' => 'units'];
        foreach (['5 m s^-2', '5 m s⁻²', '5 m s^(-2)'] as $answer) {
            $this->assertStringEndsWith('\\mathrm{m s^{-2}}', $q->validate_input($input, $answer)['latex']);
        }
    }

    public function test_follow_through(): void {
        $q = $this->started('twoparts');
        // Wrong in (a) but consistent in (b): half the marks.
        [$fraction] = $q->grade_response(['ans1' => '2', 'ans2' => '1']);
        $this->assertEqualsWithDelta(0.5, $fraction, 1e-9);
        [$fraction] = $q->grade_response(['ans1' => '3', 'ans2' => '-1']);
        $this->assertEqualsWithDelta(1.0, $fraction, 1e-9);
    }

    public function test_validation(): void {
        $q = $this->started('derivative');
        $valid = $q->validate_input($q->get_input('ans1'), '6x-1');
        $this->assertSame('valid', $valid['status']);
        $this->assertSame('6*x-1', str_replace(' ', '', $valid['plain']));
        $invalid = $q->validate_input($q->get_input('ans1'), 'sin x');
        $this->assertSame('invalid', $invalid['status']);
        $this->assertSame(get_string('err_needbrackets', 'qtype_algebrapro', 'sin'), $invalid['error']);
        $this->assertSame('blank', $q->validate_input($q->get_input('ans1'), '  ')['status']);
    }

    public function test_matrix(): void {
        $q = $this->started('matrix');
        $this->assertEquals([1.0, question_state::$gradedright], $q->grade_response(['ans1' => '[[5, 4], [1, 2]]']));
        [$fraction] = $q->grade_response(['ans1' => '[[3, 6], [1, 4]]']);
        $this->assertEqualsWithDelta(0.2, $fraction, 1e-9);
        $this->assertSame('invalid', $q->validate_input($q->get_input('ans1'), 'x')['status']);
    }

    public function test_variants_are_stable(): void {
        $q = \test_question_maker::make_question('algebrapro', 'chainrule');
        $this->assertSame(10, $q->get_num_variants());
        $texts = [];
        foreach ([1, 2, 3, 1] as $variant) {
            $q = $this->started('chainrule', $variant);
            $texts[] = $q->get_variable('a') ? \qtype_algebrapro\cas\printer::plain($q->get_variable('a')) : '';
            // The model answer always gets full marks.
            [$fraction] = $q->grade_response($q->get_correct_response());
            $this->assertEqualsWithDelta(1.0, $fraction, 1e-9);
        }
        $this->assertSame($texts[0], $texts[3]);
        $this->assertSame(1, \test_question_maker::make_question('algebrapro', 'derivative')->get_num_variants());
    }

    public function test_attempt_state_is_restored(): void {
        $q = \test_question_maker::make_question('algebrapro', 'chainrule');
        $step = new question_attempt_step();
        $q->start_attempt($step, 4);
        $a = \qtype_algebrapro\cas\printer::plain($q->get_variable('a'));
        $this->assertNotNull($step->get_qt_var('_var_a'));

        // A later change of the random variables does not change running attempts.
        $q2 = \test_question_maker::make_question('algebrapro', 'chainrule');
        $q2->randomvars = "a = 99\nf = sin(a*x^2)\ndf = diff(f, x)";
        $q2->apply_attempt_state($step);
        $this->assertSame($a, \qtype_algebrapro\cas\printer::plain($q2->get_variable('a')));
    }

    /**
     * One question object can be given the state of another attempt: marks of the first one do not stay.
     */
    public function test_marks_follow_the_attempt_state(): void {
        $q = \test_question_maker::make_question('algebrapro', 'twoparts');
        foreach (['2', '7', '2'] as $b) {
            $step = new question_attempt_step();
            $other = \test_question_maker::make_question('algebrapro', 'twoparts');
            $other->randomvars = str_replace('b = 3', 'b = ' . $b, $other->randomvars);
            $other->start_attempt($step, 1);
            $q->apply_attempt_state($step);
            [$fraction] = $q->grade_response(['ans1' => '2', 'ans2' => $b === '2' ? '-1' : '49']);
            $this->assertEqualsWithDelta($b === '2' ? 1.0 : 0.5, $fraction, 1e-9, $b);
        }
    }

    /**
     * The same answer to another variant gets its own mark, although the trees were worked out for it before.
     *
     * Both parts depend on b, so the answer for 3 is wrong everywhere else.
     */
    public function test_same_answer_in_another_variant(): void {
        $q = \test_question_maker::make_question('algebrapro', 'twoparts');
        foreach (['3' => 1.0, '4' => 0.0, '5' => 0.0] as $b => $expected) {
            $step = new question_attempt_step();
            $other = \test_question_maker::make_question('algebrapro', 'twoparts');
            $other->randomvars = str_replace('b = 3', 'b = ' . $b, $other->randomvars);
            $other->start_attempt($step, 1);
            $right = $right ?? $other->get_correct_response();
            $q->apply_attempt_state($step);
            $this->assertEqualsWithDelta($expected, $q->grade_response($right)[0], 1e-9, 'b = ' . $b);
        }
    }

    /**
     * Every value the first page could calculate can be read again on the next one.
     *
     * @param string $randomvars
     */
    #[DataProvider('stored_values_provider')]
    public function test_stored_values_can_be_read_again(string $randomvars): void {
        $q = \test_question_maker::make_question('algebrapro', 'derivative');
        $q->randomvars = $randomvars;
        $q->variables = 'x, y';
        $step = new question_attempt_step();
        $q->start_attempt($step, 1);
        $first = $q->get_variable_error();
        $texts = array_map(fn($value) => \qtype_algebrapro\cas\printer::plain($value), $q->get_environment()->get_vars());
        $q->apply_attempt_state($step);
        $this->assertSame($first, $q->get_variable_error());
        $this->assertSame($texts, array_map(
            fn($value) => \qtype_algebrapro\cas\printer::plain($value),
            $q->get_environment()->get_vars()
        ));
    }

    /**
     * Random variables with long, small, large and nested values.
     *
     * @return array
     */
    public static function stored_values_provider(): array {
        return [
            'long' => ['p = expand((x + y + 123456789)^12)'],
            'very long' => ["f(t) := sin(t)^3\np = f(f(f(f(f(f(x))))))\nq = diff(p, x)\nr = diff(q, x)\ns = diff(r, x)"],
            'small' => ["a = 1.5*10^-20\nb = a^3"],
            'large' => ["a = 10^300\nb = -2^0.5"],
            'negative powers' => ["a = -3\np = (-x)^a\nq = -x^a\nr = a - -a"],
            'matrix' => ["A = [[1, -2], [x^2, sin(x)]]\nB = transpose(A)"],
            'infinity' => ["a = -inf"],
            'nested' => ["p = x\nq = (((x/y)/y)/x)^(1/3)\ns = sqrt(q)"],
        ];
    }

    /**
     * A regrade after a correction keeps the random numbers and calculates the rest again.
     */
    public function test_regrade_with_corrected_variables(): void {
        $old = \test_question_maker::make_question('algebrapro', 'chainrule');
        $old->randomvars = "a = rand(2, 9)\nf = sin(a*x^2)\ndf = diff(f, x) + 1";
        $step = new question_attempt_step();
        $old->start_attempt($step, 4);
        $a = $step->get_qt_var('_var_a');

        // The same text leaves everything as it was.
        $same = \test_question_maker::make_question('algebrapro', 'chainrule');
        $same->randomvars = $old->randomvars;
        $this->assertSame($step->get_qt_data(), $same->update_attempt_state_data_for_new_version($step, $old));

        $new = \test_question_maker::make_question('algebrapro', 'chainrule');
        $new->randomvars = "k = rand(1, 3)\na = rand(2, 9)\nf = sin(a*x^2)\ndf = diff(f, x)";
        $data = $new->update_attempt_state_data_for_new_version($step, $old);
        $this->assertSame($a, $data['_var_a']);
        $this->assertArrayHasKey('_var_k', $data);
        $this->assertSame($step->get_qt_var('_seed'), $data['_seed']);
        $new->apply_attempt_state(new question_attempt_step($data));
        $this->assertSame(1.0, round($new->grade_response(['ans1' => "2*$a*x*cos($a*x^2)"])[0], 7));

        // Variables with a mistake in the new version leave the stored values alone.
        $new->randomvars = "a = rand(2, 9)\ndf = diff(";
        $this->assertSame($step->get_qt_data(), $new->update_attempt_state_data_for_new_version($step, $old));
    }

    /**
     * A regrade never replaces a number the student saw by another one.
     *
     * @dataProvider kept_values_provider
     * @param string $before Random variables of the attempt.
     * @param string $after Random variables of the new version.
     * @param string[] $calculated Values of other variables that follow the correction.
     */
    #[DataProvider('kept_values_provider')]
    public function test_regrade_keeps_what_the_student_saw(string $before, string $after, array $calculated = []): void {
        foreach (range(1, 6) as $variant) {
            $old = \test_question_maker::make_question('algebrapro', 'chainrule');
            $old->randomvars = $before;
            $step = new question_attempt_step();
            $old->start_attempt($step, $variant);
            $new = \test_question_maker::make_question('algebrapro', 'chainrule');
            $new->randomvars = $after;
            $data = $new->update_attempt_state_data_for_new_version($step, $old);
            $this->assertSame($step->get_qt_var('_var_a'), $data['_var_a']);
            foreach ($calculated as $name => $value) {
                $this->assertSame($value, $data['_var_' . $name]);
            }
        }
    }

    /**
     * Corrections that must not change the variable a.
     *
     * @return array
     */
    public static function kept_values_provider(): array {
        return [
            'assigned twice' => ["a: rand(9)+1\na: a+1\nb = 1", "a: rand(9)+1\na: a+1\nb = 2"],
            'drawn in a function' => ["f(t) := t + rand(9)\na = f(1)", "k = rand(9)\nf(t) := t + rand(9)\na = f(1)"],
            'assigned twice before' => ["a: rand(9)+1\na: a+1\nb = 1", "a = rand(2, 10)\nb = 2"],
            'other limits' => ["a = rand(2, 9)\nb = 1", "a = rand(20, 90)\nb = 2", ['b' => '2']],
            'no longer random' => ["a = rand(2, 9)\nb = 1", "a = 50\nb = 2", ['b' => '2']],
            'drawn under another name' => ["a = rand(9) + 1\nb = 1", "c = rand(90)\na = c + 1\nb = 2", ['b' => '2']],
        ];
    }

    /**
     * Values that version 1.0.4 stored with fewer digits stay as the student saw them, unless they are corrected.
     */
    public function test_regrade_keeps_rounded_values(): void {
        $old = \test_question_maker::make_question('algebrapro', 'chainrule');
        $old->randomvars = "g = 6.674*10^-11\nb = 2";
        $step = new question_attempt_step();
        $old->start_attempt($step, 1);
        $step->set_qt_var('_var_g', '0.000000000067');
        $new = \test_question_maker::make_question('algebrapro', 'chainrule');
        $new->randomvars = "g = 6.674*10^-11\nb = 3";
        $data = $new->update_attempt_state_data_for_new_version($step, $old);
        $this->assertSame(['0.000000000067', '3'], [$data['_var_g'], $data['_var_b']]);
        $new->randomvars = "g = 6.674*10^-12\nb = 3";
        $this->assertSame('6.674*10^-12', $new->update_attempt_state_data_for_new_version($step, $old)['_var_g']);
    }

    public function test_regrade_with_renamed_answer_box(): void {
        $old = \test_question_maker::make_question('algebrapro', 'twoparts');
        $new = \test_question_maker::make_question('algebrapro', 'twoparts');
        $this->assertNull($new->validate_can_regrade_with_other_version($old));
        array_pop($new->inputs);
        $this->assertNull($new->validate_can_regrade_with_other_version($old));
        $new->inputs[0]['name'] = 'slope';
        $this->assertSame(
            get_string('cannotregraderenamed', 'qtype_algebrapro'),
            $new->validate_can_regrade_with_other_version($old)
        );
    }

    /**
     * What the report does: it asks the usage first and then regrades. Both have to come to the same result.
     */
    public function test_regrade_through_the_usage(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $regrade = function (\Closure $before, \Closure $after): ?string {
            $old = \test_question_maker::make_question('algebrapro', 'twoparts');
            $new = \test_question_maker::make_question('algebrapro', 'twoparts');
            $before($old);
            $after($new);
            $quba = \question_engine::make_questions_usage_by_activity('qtype_algebrapro', \context_system::instance());
            $quba->set_preferred_behaviour('deferredfeedback');
            $slot = $quba->add_question($old, 1);
            $quba->start_question($slot);
            $quba->process_action($slot, ['ans1' => '3', 'ans2' => '-1']);
            $quba->finish_question($slot);
            $message = $quba->validate_can_regrade_with_other_version($slot, $new);
            if ($message === null) {
                $quba->regrade_question($slot, true, null, $new);
                $this->assertSame($new, $quba->get_question($slot));
                $this->assertSame('3', $quba->get_question_attempt($slot)->get_last_qt_var('ans1'));
            }
            return $message;
        };
        $same = fn($q) => null;
        $removed = fn($q) => array_pop($q->inputs);
        $renamed = function ($q): void {
            $q->inputs[1]['name'] = 'slope';
        };
        $this->assertNull($regrade($same, $same));
        $this->assertNull($regrade($same, $removed));
        $this->assertNull($regrade($removed, $same));
        $this->assertNotNull($regrade($same, $renamed));
    }

    public function test_summaries(): void {
        $q = $this->started('twoparts');
        $this->assertSame('ans1: 3; ans2: -1', $q->summarise_response(['ans1' => '3', 'ans2' => '-1']));
        $this->assertSame(['ans1' => '3', 'ans2' => '-1'], $q->un_summarise_response('ans1: 3; ans2: -1'));
        $this->assertStringContainsString('3', $q->get_right_answer_summary());
        $this->assertNotEmpty($q->get_question_summary());
        $this->assertSame(['ans1' => '3', 'ans2' => '-1'], array_map('strval', $q->get_correct_response()));
    }

    public function test_classify_and_parts(): void {
        $q = $this->started('twoparts');
        $classified = $q->classify_response(['ans1' => '3', 'ans2' => '0']);
        $this->assertArrayHasKey('prt1', $classified);
        $this->assertEqualsWithDelta(1.0, $classified['prt1']->fraction, 1e-9);
        $this->assertEqualsWithDelta(0.0, $classified['prt2']->fraction, 1e-9);
        $this->assertSame([1, 2], $q->get_num_parts_right(['ans1' => '3', 'ans2' => '0']));
        $this->assertSame(['ans1' => '3', 'ans2' => ''], $q->clear_wrong_from_response(['ans1' => '3', 'ans2' => '0']));
    }

    public function test_same_response(): void {
        $q = $this->started('derivative');
        $this->assertTrue($q->is_same_response(['ans1' => '6x-1'], ['ans1' => '6x-1']));
        $this->assertFalse($q->is_same_response(['ans1' => '6x-1'], ['ans1' => '6x']));
    }

    public function test_start_attempt_writes_nothing(): void {
        global $DB;
        $this->resetAfterTest();
        $before = $DB->perf_get_writes();
        $this->started('chainrule', 3);
        $this->assertSame($before, $DB->perf_get_writes());
    }

    public function test_broken_variables_are_reported(): void {
        $q = \test_question_maker::make_question('algebrapro', 'derivative');
        $q->randomvars = 'a = 1/0';
        $q->start_attempt(new question_attempt_step(), 1);
        $this->assertNotNull($q->get_variable_error());
    }
}
