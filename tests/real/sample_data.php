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

/**
 * Questions and answers for the trial with realistic data.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/question/type/algebrapro/questiontype.php');

/**
 * Questions and answers for the trial with realistic data.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_algebrapro_sample_data {
    /**
     * One question with one answer box and one test.
     *
     * @param string $name Name of the question.
     * @param string $text Task.
     * @param string $type Type of the answer box.
     * @param string $test Answer test.
     * @param string $target Model answer and target.
     * @param string $options Options of the test.
     * @return array
     */
    protected function simple(
        string $name,
        string $text,
        string $type,
        string $test,
        string $target,
        string $options = ''
    ): array {
        return [
            'name' => $name,
            'questiontext' => '<p>' . $text . '</p><p>[[input:ans1]] [[validation:ans1]]</p>',
            'randomvars' => '',
            'variables' => 'x, y',
            'inputs' => [['name' => 'ans1', 'type' => $type, 'model' => $target, 'size' => 20]],
            'prts' => [['name' => 'prt1', 'weight' => 1, 'feedbackvars' => '', 'first' => 1, 'nodes' => [
                ['id' => 1, 'test' => $test, 'sans' => 'ans1', 'tans' => $target, 'options' => $options, 'quiet' => false,
                    'true' => ['mode' => '=', 'score' => 1, 'feedback' => 'Right, A &amp; B.', 'next' => -1],
                    'false' => ['mode' => '=', 'score' => 0, 'feedback' => 'Not right (p&lt;0.05).', 'next' => -1]],
            ]]],
            'generalfeedback' => '',
        ];
    }

    /**
     * Form data of the questions: the ten starter templates and five questions of their own.
     *
     * @return stdClass[]
     */
    public function forms(): array {
        $definitions = array_values(\qtype_algebrapro\local\templates::get_all());
        $definitions[] = $this->simple('Planck constant', 'Give \(h\) in J s.', 'numeric', 'AlgEquiv', '6.62607*10^-34');
        $definitions[] = $this->simple('Fall with a decimal comma', 'Give \(g\).', 'units', 'Units', '9.81 m/s^2', '0.01');
        $definitions[] = $this->simple('Order of terms', 'Write \(x\) minus 1.', 'algebraic', 'EqualComAss', 'x - 1');
        $definitions[] = $this->simple('Line through (0, 1)', 'Slope 2.', 'algebraic', 'AlgEquiv', 'y = 2*x + 1');
        $definitions[] = $this->simple('Charge A & B: p<0.05', 'Within 0.05 of 1.', 'numeric', 'NumAbsolute', '1', '0.05');
        $forms = [];
        foreach ($definitions as $definition) {
            $form = (object)[
                'name' => $definition['name'],
                'questiontext' => ['text' => $definition['questiontext'], 'format' => FORMAT_HTML],
                'generalfeedback' => ['text' => $definition['generalfeedback'], 'format' => FORMAT_HTML],
                'defaultmark' => 1,
                'penalty' => 0.25,
                'randomvars' => $definition['randomvars'],
                'variables' => $definition['variables'],
                'numvariants' => 50,
                'prts' => json_encode($definition['prts']),
                'tolerance' => 0.00001,
                'allowdecimalcomma' => 1,
                'showkeypad' => 1,
                'hint' => [
                    ['text' => 'Look at the signs.', 'format' => FORMAT_HTML],
                    ['text' => 'Try it with \(x = 2\).', 'format' => FORMAT_HTML],
                ],
                'hintclearwrong' => [1, 1],
                'hintshownumcorrect' => [1, 1],
                'status' => \core_question\local\bank\question_version_status::QUESTION_STATUS_READY,
            ];
            foreach ($definition['inputs'] as $i => $input) {
                foreach (['name', 'type', 'model', 'size'] as $field) {
                    $form->{'input' . $field}[$i] = $input[$field];
                }
            }
            test_question_maker::set_standard_combined_feedback_form_data($form);
            $form->shownumcorrect = 1;
            $forms[] = $form;
        }
        return $forms;
    }

    /**
     * Answer of one kind to a question.
     *
     * @param qtype_algebrapro_question $question Question of an attempt.
     * @param string $kind One of right, partly, wrong and empty.
     * @return string[]
     */
    public function answer(qtype_algebrapro_question $question, string $kind): array {
        if ($kind === 'empty') {
            return [];
        }
        $response = $question->get_correct_response();
        if ($kind === 'right') {
            return $response;
        }
        $names = array_keys($response);
        foreach ($question->inputs as $input) {
            $name = $input['name'];
            if ($kind === 'partly' && $name === $names[0] && count($names) > 1) {
                continue;
            }
            // Partly right: the right value with the wrong sign or in another form. Wrong: nonsense and broken syntax.
            $response[$name] = match (true) {
                $input['type'] === 'matrix' => $kind === 'partly' ? '[[1, 0], [0, 1]]' : '[[1, 2], [3]]',
                $input['type'] === 'units' => $kind === 'partly' ? '1 km' : '12 foo',
                str_contains($response[$name], '=') => $kind === 'partly' ? 'y = 2x' : '2x + 1',
                default => $kind === 'partly' ? '-(' . $response[$name] . ')' : '((x + 1',
            };
        }
        return $response;
    }
}
