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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/question/type/algebrapro/questiontype.php');

/**
 * Test helper for the AlgebraPro question type.
 *
 * Questions:
 *  - derivative: differentiate 3x^2 - x + 4, with a second node for a missing constant term;
 *  - chainrule: random chain rule question with three nodes;
 *  - twoparts: two answer boxes, the second marked with follow-through on the first;
 *  - matrix: a 2x2 matrix product.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_algebrapro_test_helper extends question_test_helper {
    #[\Override]
    public function get_test_questions() {
        return ['derivative', 'chainrule', 'twoparts', 'matrix'];
    }

    /**
     * Definitions of the test questions.
     *
     * @param string $which
     * @return array
     */
    protected static function definition(string $which): array {
        $node = fn(int $id, string $test, string $sans, string $tans, array $true, array $false, string $options = '') => [
            'id' => $id, 'description' => '', 'test' => $test, 'sans' => $sans, 'tans' => $tans, 'options' => $options,
            'quiet' => false,
            'true' => ['mode' => '=', 'score' => $true[0], 'feedback' => $true[1], 'next' => $true[2] ?? -1, 'note' => ''],
            'false' => ['mode' => '=', 'score' => $false[0], 'feedback' => $false[1], 'next' => $false[2] ?? -1,
                'note' => ''],
        ];
        $input = fn(string $name, string $model, string $type = 'algebraic') =>
            ['name' => $name, 'type' => $type, 'model' => $model, 'size' => 20, 'hint' => ''];
        switch ($which) {
            case 'derivative':
                return [
                    'name' => 'Ableitung eines Polynoms',
                    'questiontext' => '<p>Differentiate \(f(x) = 3x^2 - x + 4\) with respect to \(x\).</p>' .
                        '<p>[[input:ans1]] [[validation:ans1]]</p>',
                    'generalfeedback' => '<p>The derivative is 6x - 1.</p>',
                    'randomvars' => '',
                    'variables' => 'x',
                    'inputs' => [$input('ans1', '6*x - 1')],
                    'prts' => [['name' => 'prt1', 'weight' => 1, 'feedbackvars' => '', 'first' => 1, 'nodes' => [
                        $node(1, 'AlgEquiv', 'ans1', '6*x - 1', [1, 'Correct derivative!'], [0, '', 2]),
                        $node(
                            2,
                            'AlgEquiv',
                            'ans1',
                            '6*x',
                            [0.5, 'Check the derivative of the linear term.'],
                            [0, 'Not quite.']
                        ),
                    ]]],
                    'numvariants' => 1,
                ];
            case 'chainrule':
                return [
                    'name' => 'Kettenregel',
                    'questiontext' => '<p>Differentiate \(\sin({a}x^2)\).</p><p>[[input:ans1]] [[validation:ans1]]</p>',
                    'generalfeedback' => '',
                    'randomvars' => "a = rand_nonzero(-5, 5)\nf = sin(a*x^2)\ndf = diff(f, x)",
                    'variables' => 'x',
                    'inputs' => [$input('ans1', 'df')],
                    'prts' => [['name' => 'prt1', 'weight' => 1, 'feedbackvars' => '', 'first' => 1, 'nodes' => [
                        $node(1, 'AlgEquiv', 'ans1', 'df', [1, 'Correct.'], [0, '', 2]),
                        $node(2, 'AlgEquiv', 'ans1', 'cos({a}*x^2)', [0.4, 'Inner derivative missing.'], [0, '', 3]),
                        $node(3, 'AlgEquiv', 'ans1', '-df', [0.7, 'Check the sign.'], [0, 'Incorrect.']),
                    ]]],
                    'numvariants' => 10,
                ];
            case 'twoparts':
                return [
                    'name' => 'Scheitelpunkt with follow-through',
                    'questiontext' => '<p>Let \(f(t) = {@f(t)@}\).</p>' .
                        '<p>(a) [[input:ans1]] [[validation:ans1]] [[feedback:prt1]]</p>' .
                        '<p>(b) [[input:ans2]] [[validation:ans2]] [[feedback:prt2]]</p>',
                    'generalfeedback' => '',
                    'randomvars' => "a = 2\nb = 3\nc = -1\nf(t) := a*(t - b)^2 + c",
                    'variables' => 'x',
                    'inputs' => [$input('ans1', 'b', 'numeric'), $input('ans2', 'c', 'numeric')],
                    'prts' => [
                        ['name' => 'prt1', 'weight' => 1, 'feedbackvars' => '', 'first' => 1, 'nodes' => [
                            $node(1, 'AlgEquiv', 'ans1', 'b', [1, 'Correct.'], [0, 'Incorrect.']),
                        ]],
                        ['name' => 'prt2', 'weight' => 1, 'feedbackvars' => '', 'first' => 1, 'nodes' => [
                            $node(1, 'AlgEquiv', 'ans2', 'f({ans1})', [1, 'Consistent with (a).'], [0, 'Incorrect.']),
                        ]],
                    ],
                    'numvariants' => 1,
                ];
            case 'matrix':
                return [
                    'name' => 'Matrixprodukt',
                    'questiontext' => '<p>Compute \(AB\) for \(A = {@A@}\) and \(B = {@B@}\).</p>' .
                        '<p>[[input:ans1]] [[validation:ans1]]</p>',
                    'generalfeedback' => '',
                    'randomvars' => "A = [[1, 2], [0, 1]]\nB = [[3, 0], [1, 2]]\nC = matmul(A, B)",
                    'variables' => 'x',
                    'inputs' => [$input('ans1', 'C', 'matrix')],
                    'prts' => [['name' => 'prt1', 'weight' => 1, 'feedbackvars' => '', 'first' => 1, 'nodes' => [
                        $node(1, 'MatrixEquiv', 'ans1', 'C', [1, 'Correct.'], [0, '', 2]),
                        $node(2, 'MatrixEquiv', 'ans1', 'matmul(B, A)', [0.2, 'You computed BA.'], [0, 'Incorrect.']),
                    ]]],
                    'numvariants' => 1,
                ];
        }
        throw new coding_exception('Unknown test question ' . $which);
    }

    /**
     * Build a question object.
     *
     * @param string $which
     * @return qtype_algebrapro_question
     */
    protected static function make(string $which): qtype_algebrapro_question {
        question_bank::load_question_definition_classes('algebrapro');
        $d = self::definition($which);
        $q = new qtype_algebrapro_question();
        test_question_maker::initialise_a_question($q);
        $q->qtype = question_bank::get_qtype('algebrapro');
        $q->name = $d['name'];
        $q->questiontext = $d['questiontext'];
        $q->generalfeedback = $d['generalfeedback'];
        $q->randomvars = $d['randomvars'];
        $q->variables = $d['variables'];
        $q->inputs = $d['inputs'];
        $q->prts = \qtype_algebrapro\local\definition::decode_prts(json_encode($d['prts']));
        $q->tolerance = 0.00001;
        $q->allowdecimalcomma = true;
        $q->showkeypad = true;
        $q->numvariants = $d['numvariants'];
        $q->penalty = 0.1;
        test_question_maker::set_standard_combined_feedback_fields($q);
        $q->hints = [
            new question_hint_with_parts(1, 'Hint 1.', FORMAT_HTML, false, false),
            new question_hint_with_parts(2, 'Hint 2.', FORMAT_HTML, true, true),
        ];
        return $q;
    }

    /**
     * Form data for a question, as the editing form submits it.
     *
     * @param string $which
     * @return stdClass
     */
    protected static function form_data(string $which): stdClass {
        $d = self::definition($which);
        $form = new stdClass();
        $form->name = $d['name'];
        $form->questiontext = ['text' => $d['questiontext'], 'format' => FORMAT_HTML];
        $form->generalfeedback = ['text' => $d['generalfeedback'], 'format' => FORMAT_HTML];
        $form->defaultmark = 1;
        $form->penalty = 0.1;
        $form->randomvars = $d['randomvars'];
        $form->variables = $d['variables'];
        $form->numvariants = $d['numvariants'];
        foreach ($d['inputs'] as $i => $input) {
            $form->inputname[$i] = $input['name'];
            $form->inputtype[$i] = $input['type'];
            $form->inputmodel[$i] = $input['model'];
            $form->inputsize[$i] = $input['size'];
        }
        $form->noinputs = count($d['inputs']);
        $form->prts = json_encode($d['prts']);
        $form->tolerance = 0.00001;
        $form->allowdecimalcomma = 1;
        $form->showkeypad = 1;
        test_question_maker::set_standard_combined_feedback_form_data($form);
        $form->shownumcorrect = 1;
        $form->hint = [
            ['text' => 'Hint 1.', 'format' => FORMAT_HTML],
            ['text' => 'Hint 2.', 'format' => FORMAT_HTML],
        ];
        $form->hintclearwrong = [0, 1];
        $form->hintshownumcorrect = [0, 1];
        $form->status = \core_question\local\bank\question_version_status::QUESTION_STATUS_READY;
        return $form;
    }

    /**
     * Derivative question.
     *
     * @return qtype_algebrapro_question
     */
    public function make_algebrapro_question_derivative(): qtype_algebrapro_question {
        return self::make('derivative');
    }

    /**
     * Chain rule question with random variables.
     *
     * @return qtype_algebrapro_question
     */
    public function make_algebrapro_question_chainrule(): qtype_algebrapro_question {
        return self::make('chainrule');
    }

    /**
     * Two-part question with follow-through marking.
     *
     * @return qtype_algebrapro_question
     */
    public function make_algebrapro_question_twoparts(): qtype_algebrapro_question {
        return self::make('twoparts');
    }

    /**
     * Matrix question.
     *
     * @return qtype_algebrapro_question
     */
    public function make_algebrapro_question_matrix(): qtype_algebrapro_question {
        return self::make('matrix');
    }

    /**
     * Form data of the derivative question.
     *
     * @return stdClass
     */
    public function get_algebrapro_question_form_data_derivative(): stdClass {
        return self::form_data('derivative');
    }

    /**
     * Form data of the chain rule question.
     *
     * @return stdClass
     */
    public function get_algebrapro_question_form_data_chainrule(): stdClass {
        return self::form_data('chainrule');
    }

    /**
     * Form data of the two-part question.
     *
     * @return stdClass
     */
    public function get_algebrapro_question_form_data_twoparts(): stdClass {
        return self::form_data('twoparts');
    }

    /**
     * Form data of the matrix question.
     *
     * @return stdClass
     */
    public function get_algebrapro_question_form_data_matrix(): stdClass {
        return self::form_data('matrix');
    }
}
