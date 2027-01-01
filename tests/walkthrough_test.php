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
use question_state;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/question/type/algebrapro/tests/helper.php');

#[CoversClass(\qtype_algebrapro_renderer::class)]
#[CoversClass(\qtype_algebrapro_question::class)]
/**
 * Attempts at AlgebraPro questions through the question engine.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_algebrapro_renderer
 * @covers     \qtype_algebrapro_question
 */
final class walkthrough_test extends \qbehaviour_walkthrough_test_base {
    public function test_deferred_feedback(): void {
        $q = \test_question_maker::make_question('algebrapro', 'derivative');
        $this->start_attempt_at_question($q, 'deferredfeedback', 1);
        $this->check_current_state(question_state::$todo);
        $this->check_current_output(
            new \question_contains_tag_with_attributes('input', ['type' => 'text', 'name' => $this->quba->get_field_prefix(
                $this->slot
            ) . 'ans1']),
            $this->get_does_not_contain_feedback_expectation()
        );
        $this->process_submission(['ans1' => '6x']);
        $this->check_current_state(question_state::$complete);
        $this->quba->finish_all_questions();
        $this->check_current_state(question_state::$gradedpartial);
        $this->check_current_mark(0.5);
        $this->render();
        $this->assertStringContainsString('Check the derivative of the linear term.', $this->currentoutput);
    }

    /**
     * As long as the question is open, the page says nothing about the right answer: not in a hidden part or a setting either.
     */
    public function test_open_question_tells_nothing_about_the_right_answer(): void {
        $hidden = ['Correct', 'Consistent with', 'Check the derivative', 'Not quite', '6*x - 1"',
            get_string('correctansweris', 'qtype_algebrapro')];
        foreach (['derivative' => ['ans1' => '6x - 1'], 'twoparts' => ['ans1' => '3', 'ans2' => '-1']] as $which => $response) {
            $q = \test_question_maker::make_question('algebrapro', $which);
            $this->start_attempt_at_question($q, 'deferredfeedback', 1);
            foreach ([[], $response, ['ans1' => '('] + $response] as $submitted) {
                $this->process_submission($submitted);
                $this->displayoptions->rightanswer = \question_display_options::HIDDEN;
                $this->render();
                foreach ($hidden as $text) {
                    $this->assertStringNotContainsString($text, strip_tags($this->currentoutput, '<input><span><div>'), $which);
                }
                foreach (['border-success', 'border-danger', 'grade_'] as $mark) {
                    $this->assertStringNotContainsString($mark, $this->currentoutput, $which);
                }
            }
        }
    }

    public function test_interactive_with_invalid_answer(): void {
        $q = \test_question_maker::make_question('algebrapro', 'derivative');
        $this->start_attempt_at_question($q, 'interactive', 1);
        $this->process_submission(['ans1' => 'sin x', '-submit' => 1]);
        $this->check_current_state(question_state::$invalid);
        $this->render();
        $this->assertStringContainsString(get_string('err_needbrackets', 'qtype_algebrapro', 'sin'), $this->currentoutput);
        $this->process_submission(['ans1' => '6x-1', '-submit' => 1]);
        $this->check_current_state(question_state::$gradedright);
        $this->check_current_mark(1);
    }

    /**
     * "Clear incorrect responses" empties the wrong box and keeps the right one as it was typed.
     */
    public function test_clear_wrong_keeps_right_answers(): void {
        $q = \test_question_maker::make_question('algebrapro', 'twoparts');
        $this->start_attempt_at_question($q, 'interactive', 1);
        $this->process_submission(['ans1' => '2 + 1', 'ans2' => '5', '-submit' => 1]);
        $this->process_submission(['-tryagain' => 1]);
        $this->process_submission(['ans1' => '2 + 1', 'ans2' => '5', '-submit' => 1]);
        $this->render();
        $this->assertMatchesRegularExpression('/type="hidden" name="[^"]*ans1" value="2 \+ 1"/', $this->currentoutput);
        $this->assertMatchesRegularExpression('/type="hidden" name="[^"]*ans2" value=""/', $this->currentoutput);
    }

    public function test_two_parts_inline_feedback(): void {
        $q = \test_question_maker::make_question('algebrapro', 'twoparts');
        $this->start_attempt_at_question($q, 'adaptive', 2);
        $this->process_submission(['ans1' => '2', 'ans2' => '1', '-submit' => 1]);
        $this->render();
        $this->assertStringContainsString('Consistent with (a).', $this->currentoutput);
        $this->assertStringNotContainsString('[[feedback:', $this->currentoutput);
        $this->assertStringNotContainsString('[[input:', $this->currentoutput);
    }

    public function test_review_shows_right_answer(): void {
        $q = \test_question_maker::make_question('algebrapro', 'matrix');
        $this->start_attempt_at_question($q, 'deferredfeedback', 1);
        $this->process_submission(['ans1' => '[[5, 4], [1, 2]]']);
        $this->quba->finish_all_questions();
        $this->check_current_state(question_state::$gradedright);
        $this->displayoptions->rightanswer = \question_display_options::VISIBLE;
        $this->render();
        $this->assertStringContainsString(get_string('correctansweris', 'qtype_algebrapro'), $this->currentoutput);
    }

    public function test_hidden_marks_and_correctness_stay_hidden(): void {
        $q = \test_question_maker::make_question('algebrapro', 'derivative');
        $this->start_attempt_at_question($q, 'deferredfeedback', 1);
        $this->process_submission(['ans1' => '6x']);
        $this->quba->finish_all_questions();

        $this->displayoptions->feedback = \question_display_options::VISIBLE;
        $this->render();
        $this->assertStringContainsString('50%', $this->currentoutput);
        $this->assertStringContainsString('border-warning', $this->currentoutput);

        $this->displayoptions->correctness = \question_display_options::HIDDEN;
        $this->displayoptions->marks = \question_display_options::HIDDEN;
        $this->render();
        $this->assertStringContainsString('Check the derivative of the linear term.', $this->currentoutput);
        $this->assertStringNotContainsString('50%', $this->currentoutput);
        foreach (['border-success', 'border-warning', 'border-danger', 'grade_'] as $mark) {
            $this->assertStringNotContainsString($mark, $this->currentoutput);
        }
    }

    public function test_placeholder_in_an_answer_stays_text(): void {
        $q = \test_question_maker::make_question('algebrapro', 'twoparts');
        $this->start_attempt_at_question($q, 'deferredfeedback', 1);
        $this->process_submission(['ans1' => '[[input:ans2]]', 'ans2' => '']);
        $this->render();
        $this->assertStringContainsString('value="[[input:ans2]]"', $this->currentoutput);
        $name = $this->quba->get_field_prefix($this->slot) . 'ans2';
        $this->assertSame(1, substr_count($this->currentoutput, 'name="' . $name . '"'));
    }
}
