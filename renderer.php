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
 * Renderer for AlgebraPro questions.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/type/rendererbase.php');

use qtype_algebrapro\cas\prt_result;
use qtype_algebrapro\local\definition;

/**
 * Generates the output for AlgebraPro questions: inputs, validation and live preview,
 * keypad, inline response tree feedback and the correct answer.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_algebrapro_renderer extends qtype_with_combined_feedback_renderer {
    /** @var question_display_options|null Display options while the feedback of a question is rendered. */
    protected ?question_display_options $feedbackoptions = null;

    #[\Override]
    public function feedback(question_attempt $qa, question_display_options $options) {
        $this->feedbackoptions = $options;
        try {
            return parent::feedback($qa, $options);
        } finally {
            $this->feedbackoptions = null;
        }
    }

    #[\Override]
    public function formulation_and_controls(question_attempt $qa, question_display_options $options) {
        /** @var qtype_algebrapro_question $question */
        $question = $qa->get_question();
        if ($question->broken) {
            return $this->output->notification(get_string('brokenquestion', 'qtype_algebrapro'), 'error', false);
        }
        $out = '';
        $varerror = $question->get_variable_error();
        if ($varerror !== null) {
            $out .= $this->output->notification(get_string('variableerror', 'qtype_algebrapro', $varerror), 'error', false);
        }
        $response = $qa->get_last_qt_data();
        $text = $question->format_questiontext($qa);

        $results = [];
        if ($options->feedback && $question->is_gradable_response($response)) {
            $results = $question->evaluate_prts($response);
        }
        $inputnames = array_column($question->inputs, 'name');
        $replacements = [];
        foreach ($question->inputs as $input) {
            $raw = trim((string)($response[$input['name']] ?? ''));
            $validation = $question->validate_input($input, $raw);
            $inputhtml = $this->input_field($qa, $input, $raw, $validation, $options, $results, $inputnames);
            $validationhtml = $this->validation_area($qa, $input, $validation, $options);
            $validationplaceholder = '[[validation:' . $input['name'] . ']]';
            if (str_contains($text, $validationplaceholder)) {
                $replacements[$validationplaceholder] = $validationhtml;
            } else {
                $inputhtml .= $validationhtml;
            }
            $replacements['[[input:' . $input['name'] . ']]'] = $inputhtml;
        }
        foreach ($question->prts as $prt) {
            $placeholder = '[[feedback:' . $prt['name'] . ']]';
            if (!str_contains($text, $placeholder)) {
                continue;
            }
            $html = '';
            if ($options->feedback && isset($results[$prt['name']])) {
                $html = $this->prt_feedback($qa, $results[$prt['name']], $options);
            }
            $replacements[$placeholder] = $html;
        }
        // All placeholders are replaced in one pass, so that one typed into an answer stays plain text.
        // Placeholders of inputs that no longer exist are removed, so authors' typos do not show.
        $text = preg_replace_callback(
            '/\[\[(?:input|validation|feedback):[A-Za-z0-9_]+\]\]/',
            fn(array $m) => $replacements[$m[0]] ?? '',
            $text
        );
        $out .= html_writer::div($text, 'qtext');

        if ($qa->get_state() == question_state::$invalid) {
            $out .= html_writer::nonempty_tag('div', $question->get_validation_error($response), ['class' => 'validationerror']);
        }
        if (!$options->readonly) {
            $this->page->requires->js_call_amd('qtype_algebrapro/input', 'init', [$qa->get_outer_question_div_unique_id()]);
        }
        return $out;
    }

    /**
     * HTML id derived from a field name.
     *
     * @param string $fieldname
     * @return string
     */
    protected function field_id(string $fieldname): string {
        return preg_replace('/[^A-Za-z0-9_-]/', '_', $fieldname);
    }

    /**
     * The input box, with keypad and matrix builder buttons.
     *
     * @param question_attempt $qa
     * @param array $input
     * @param string $raw
     * @param array $validation
     * @param question_display_options $options
     * @param array $results PRT results (empty when no feedback is shown).
     * @param string[] $inputnames
     * @return string
     */
    protected function input_field(
        question_attempt $qa,
        array $input,
        string $raw,
        array $validation,
        question_display_options $options,
        array $results,
        array $inputnames
    ): string {
        /** @var qtype_algebrapro_question $question */
        $question = $qa->get_question();
        $fieldname = $qa->get_qt_field_name($input['name']);
        $id = $this->field_id($fieldname);

        // Correctness is shown on an input when exactly one response tree reads it.
        $feedbackimage = '';
        $class = '';
        if ($options->correctness && $results) {
            $readers = [];
            foreach ($question->prts as $prt) {
                if (in_array($input['name'], definition::prt_inputs($prt, $inputnames), true)) {
                    $readers[] = $prt['name'];
                }
            }
            if (count($readers) === 1 && ($results[$readers[0]] ?? null) instanceof prt_result) {
                $score = $results[$readers[0]]->score;
                $feedbackimage = $this->feedback_image($score);
                $class = $this->feedback_class($score);
            }
        }
        $context = [
            'id' => $id,
            'name' => $fieldname,
            'value' => $raw,
            'size' => $input['size'],
            'type' => $input['type'],
            'readonly' => $options->readonly,
            'label' => get_string('answerlabel', 'qtype_algebrapro', $input['name']),
            'validationid' => $id . '_validation',
            'invalid' => $validation['status'] === 'invalid',
            'placeholder' => $input['hint'] !== '' ? $input['hint'] : null,
            'keypad' => $question->showkeypad && !$options->readonly,
            'matrix' => $input['type'] === 'matrix' || ($input['type'] === 'algebraic' && $question->showkeypad),
            'decimalcomma' => (bool)$question->allowdecimalcomma,
            'variables' => implode(',', $question->get_student_variables()),
            'feedbackimage' => $feedbackimage,
            'feedbackclass' => $class,
        ];
        return $this->render_from_template('qtype_algebrapro/input', $context);
    }

    /**
     * The validation area: how the last answer was understood, or what is wrong with it.
     *
     * @param question_attempt $qa
     * @param array $input
     * @param array $validation
     * @param question_display_options $options
     * @return string
     */
    protected function validation_area(
        question_attempt $qa,
        array $input,
        array $validation,
        question_display_options $options
    ): string {
        $id = $this->field_id($qa->get_qt_field_name($input['name']));
        /** @var qtype_algebrapro_question $question */
        $question = $qa->get_question();
        // The math goes through the filters, so that the MathJax filter marks it for typesetting and loads
        // MathJax on the page. The live preview reuses the same element.
        $math = '\\(' . ($validation['latex'] !== '' ? $validation['latex'] : '\\,') . '\\)';
        $mathhtml = $question->format_text(s($math), FORMAT_HTML, $qa, 'question', 'questiontext', $question->id);
        $context = [
            'id' => $id . '_validation',
            'inputid' => $id,
            'valid' => $validation['status'] === 'valid',
            'invalid' => $validation['status'] === 'invalid',
            'blank' => $validation['status'] === 'blank',
            'mathhtml' => $mathhtml,
            'plain' => $validation['plain'],
            'error' => $validation['error'],
            'live' => !$options->readonly && (bool)get_config('qtype_algebrapro', 'livepreview'),
        ];
        return $this->render_from_template('qtype_algebrapro/validation', $context);
    }

    /**
     * Feedback of one response tree.
     *
     * @param question_attempt $qa
     * @param prt_result|null $result
     * @param question_display_options $options
     * @return string
     */
    protected function prt_feedback(question_attempt $qa, ?prt_result $result, question_display_options $options): string {
        if ($result === null) {
            return '';
        }
        /** @var qtype_algebrapro_question $question */
        $question = $qa->get_question();
        $context = [
            'feedback' => $question->format_prt_feedback($result, $qa),
            'correct' => $options->correctness && $result->score >= 0.999999,
            'partial' => $options->correctness && $result->score > 0 && $result->score < 0.999999,
            'incorrect' => $options->correctness && $result->score <= 0,
            'image' => $options->correctness ? $this->feedback_image($result->score) : '',
            'score' => $options->marks >= question_display_options::MARK_AND_MAX
                ? format_float($result->score * 100, 0) . '%' : null,
            'notes' => $options->rightanswer && $options->readonly && $result->error !== null
                ? $result->error : null,
        ];
        return $this->render_from_template('qtype_algebrapro/prt_feedback', $context);
    }

    #[\Override]
    public function specific_feedback(question_attempt $qa) {
        /** @var qtype_algebrapro_question $question */
        $question = $qa->get_question();
        $response = $qa->get_last_qt_data();
        $out = '';
        if ($question->is_gradable_response($response)) {
            $results = $question->evaluate_prts($response);
            $options = $this->feedbackoptions;
            if ($options === null) {
                // Without the options of the page, show the texts only.
                $options = new question_display_options();
                $options->hide_all_feedback();
                $options->marks = question_display_options::HIDDEN;
            }
            foreach ($question->prts as $prt) {
                if (str_contains((string)$question->questiontext, '[[feedback:' . $prt['name'] . ']]')) {
                    continue;
                }
                if (isset($results[$prt['name']])) {
                    $out .= $this->prt_feedback($qa, $results[$prt['name']], $options);
                }
            }
        }
        return $out . $this->combined_feedback($qa);
    }

    #[\Override]
    public function correct_response(question_attempt $qa) {
        /** @var qtype_algebrapro_question $question */
        $question = $qa->get_question();
        $items = [];
        foreach ($question->inputs as $input) {
            $math = '\\(' . $question->get_model_answer_latex($input) . '\\)';
            $items[] = [
                'name' => $input['name'],
                'mathhtml' => $question->format_text(s($math), FORMAT_HTML, $qa, 'question', 'questiontext', $question->id),
                'plain' => $question->get_model_answer($input),
            ];
        }
        return $this->render_from_template('qtype_algebrapro/correct_response', ['items' => $items,
            'multiple' => count($items) > 1]);
    }
}
