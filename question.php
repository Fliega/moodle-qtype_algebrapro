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
 * AlgebraPro question definition class.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/type/questionbase.php');

use qtype_algebrapro\cas\castext;
use qtype_algebrapro\cas\cas_exception;
use qtype_algebrapro\cas\environment;
use qtype_algebrapro\cas\evaluator;
use qtype_algebrapro\cas\input_normalizer;
use qtype_algebrapro\cas\node;
use qtype_algebrapro\cas\parser;
use qtype_algebrapro\cas\printer;
use qtype_algebrapro\cas\prt_evaluator;
use qtype_algebrapro\cas\prt_result;
use qtype_algebrapro\cas\random_variables;
use qtype_algebrapro\cas\simplifier;
use qtype_algebrapro\cas\unit_engine;
use qtype_algebrapro\local\definition;

/**
 * An AlgebraPro question: random variables, one or more math inputs and potential response trees.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_algebrapro_question extends question_graded_automatically implements question_automatically_gradable_with_countback {
    /** @var string Random variable definitions. */
    public $randomvars = '';
    /** @var string Comma-separated student variables. */
    public $variables = 'x';
    /** @var array[] Normalised inputs. */
    public $inputs = [];
    /** @var array[] Normalised PRTs. */
    public $prts = [];
    /** @var float Relative tolerance. */
    public $tolerance = 0.00001;
    /** @var bool Accept decimal commas. */
    public $allowdecimalcomma = true;
    /** @var bool Show the keypad. */
    public $showkeypad = true;
    /** @var int Number of random variants. */
    public $numvariants = 50;
    /** @var bool The question was saved by an incompatible earlier build and cannot be attempted. */
    public $broken = false;

    /** @var string Feedback for a correct response. */
    public $correctfeedback;
    /** @var int Format of that feedback. */
    public $correctfeedbackformat;
    /** @var string Feedback for a partially correct response. */
    public $partiallycorrectfeedback;
    /** @var int Format of that feedback. */
    public $partiallycorrectfeedbackformat;
    /** @var string Feedback for an incorrect response. */
    public $incorrectfeedback;
    /** @var int Format of that feedback. */
    public $incorrectfeedbackformat;
    /** @var bool Show the number of correct parts. */
    public $shownumcorrect;

    /** @var environment|null Random variable values of this attempt. */
    protected $env = null;
    /** @var string|null Error from evaluating the random variables. */
    protected $varerror = null;
    /** @var array Cache of validated inputs, keyed by input name and raw text. */
    protected $validationcache = [];
    /** @var array Cache of PRT results, keyed by a hash of the response. */
    protected $prtcache = [];

    /**
     * Names students may use in algebraic answers.
     *
     * @return string[]
     */
    public function get_student_variables(): array {
        return definition::parse_variables((string)$this->variables);
    }

    #[\Override]
    public function get_num_variants() {
        return trim((string)$this->randomvars) === '' ? 1 : max(1, (int)$this->numvariants);
    }

    #[\Override]
    public function start_attempt(question_attempt_step $step, $variant) {
        $step->set_qt_var('_seed', (int)$variant);
        $this->initialise_environment((int)$variant);
        if ($this->varerror !== null) {
            $step->set_qt_var('_error', '1');
            return;
        }
        foreach ($this->env->get_vars() as $name => $value) {
            $step->set_qt_var('_var_' . $name, printer::plain($value));
        }
    }

    #[\Override]
    public function apply_attempt_state(question_attempt_step $step) {
        $values = [];
        foreach ($step->get_qt_data() as $name => $value) {
            if (str_starts_with($name, '_var_')) {
                $values[substr($name, 5)] = $value;
            }
        }
        if (!$values) {
            $this->initialise_environment((int)($step->get_qt_var('_seed') ?? 1));
            return;
        }
        // Restore the stored values, so that regrades and resumed attempts see exactly the same variant,
        // even if a later version of the plugin evaluates random functions differently.
        $this->env = $this->new_environment();
        $this->varerror = null;
        // What was worked out for other values does not hold any more.
        $this->validationcache = [];
        $this->prtcache = [];
        try {
            random_variables::restore((string)$this->randomvars, $values, $this->env);
            $this->varerror = self::find_undefined($this->env);
        } catch (cas_exception $e) {
            $this->varerror = $e->get_text();
        }
    }

    /**
     * Evaluate the random variables for a seed.
     *
     * @param int $seed
     */
    public function initialise_environment(int $seed): void {
        $this->env = $this->new_environment();
        $this->varerror = null;
        $this->validationcache = [];
        $this->prtcache = [];
        try {
            random_variables::evaluate((string)$this->randomvars, $this->env, $seed, $this->get_student_variables());
        } catch (cas_exception $e) {
            $this->varerror = $e->get_text();
            return;
        }
        $this->varerror = self::find_undefined($this->env);
    }

    #[\Override]
    public function validate_can_regrade_with_other_version(question_definition $otherversion): ?string {
        $message = parent::validate_can_regrade_with_other_version($otherversion);
        if ($message !== null) {
            return $message;
        }
        $old = array_column($otherversion->inputs, 'name');
        $new = array_column($this->inputs, 'name');
        // Answers are stored under the name of the answer box. A box that is only added or removed does no harm.
        if (array_diff($old, $new) && array_diff($new, $old)) {
            return get_string('cannotregraderenamed', 'qtype_algebrapro');
        }
        return null;
    }

    #[\Override]
    public function update_attempt_state_data_for_new_version(
        question_attempt_step $oldstep,
        question_definition $oldquestion
    ) {
        $data = parent::update_attempt_state_data_for_new_version($oldstep, $oldquestion);
        if ((string)$this->randomvars === (string)$oldquestion->randomvars) {
            return $data;
        }
        $stored = [];
        $result = [];
        foreach ($data as $name => $value) {
            if (str_starts_with($name, '_var_')) {
                $stored[substr($name, 5)] = $value;
            } else if ($name !== '_error') {
                $result[$name] = $value;
            }
        }
        try {
            $before = random_variables::drawn_names((string)$oldquestion->randomvars);
            $now = random_variables::drawn_names((string)$this->randomvars);
            if ($before === null || $now === null) {
                return $data;
            }
            // Random numbers stay as the student saw them; everything calculated from them follows the corrected question.
            $drawn = array_intersect_key($stored, array_flip(array_merge($before, $now)));
            $seed = (int)($data['_seed'] ?? 1);
            $old = $oldquestion->calculate_variables($seed, $drawn);
            foreach ($this->calculate_variables($seed, $drawn) as $name => $value) {
                // What the correction does not touch also stays as it was, with the digits the student saw.
                $issame = isset($stored[$name], $old[$name]) && $old[$name] === $value;
                $result['_var_' . $name] = $issame ? $stored[$name] : $value;
            }
        } catch (cas_exception $e) {
            return $data;
        }
        return $result;
    }

    /**
     * Calculate the random variables anew.
     *
     * @param int $seed
     * @param string[] $kept name => plain CAS text: values that are not calculated.
     * @return string[] name => plain CAS text.
     * @throws cas_exception
     */
    private function calculate_variables(int $seed, array $kept): array {
        $env = $this->new_environment();
        random_variables::evaluate((string)$this->randomvars, $env, $seed, $this->get_student_variables(), $kept);
        return array_map([printer::class, 'plain'], $env->get_vars());
    }

    /**
     * Find a random variable with an undefined numerical value, such as 1/0 or ln(0).
     *
     * The stress test finds these before students see the question; this check covers variants
     * that were not tested, so students get a clear notice instead of a meaningless question.
     *
     * @param environment $env
     * @return string|null Message, or null if every value is defined.
     */
    public static function find_undefined(environment $env): ?string {
        foreach ($env->get_vars() as $name => $value) {
            if ($value->type === node::LIST || array_diff($value->symbols(), ['pi', 'e', 'inf'])) {
                continue;
            }
            try {
                $v = evaluator::evaluate($value, []);
            } catch (cas_exception $e) {
                // Not a number (a function or text): nothing to check.
                continue;
            }
            if (!is_finite($v) && printer::plain($value) !== 'inf' && printer::plain($value) !== '-inf') {
                return get_string('st_undefined', 'qtype_algebrapro', ['name' => $name, 'value' => printer::plain($value)]);
            }
        }
        return null;
    }

    /**
     * A new, empty environment.
     *
     * @return environment
     */
    protected function new_environment(): environment {
        return new environment($this->get_student_variables()[0] ?? 'x');
    }

    /**
     * The environment of the current attempt (the first variant if no attempt was started).
     *
     * @return environment
     */
    public function get_environment(): environment {
        if ($this->env === null) {
            $this->initialise_environment(1);
        }
        return $this->env;
    }

    /**
     * Error from evaluating the random variables, if any.
     *
     * @return string|null
     */
    public function get_variable_error(): ?string {
        $this->get_environment();
        return $this->varerror;
    }

    /**
     * Substitute variables into a text and format it.
     *
     * @param string $text
     * @param int $format
     * @param question_attempt $qa
     * @param string $component
     * @param string $filearea
     * @param int $itemid
     * @return string
     */
    public function format_castext($text, $format, $qa, $component, $filearea, $itemid): string {
        $text = castext::render((string)$text, $this->get_environment());
        return $this->format_text($text, $format, $qa, $component, $filearea, $itemid);
    }

    #[\Override]
    public function format_questiontext($qa) {
        return $this->format_castext(
            $this->questiontext,
            $this->questiontextformat,
            $qa,
            'question',
            'questiontext',
            $this->id
        );
    }

    #[\Override]
    public function format_generalfeedback($qa) {
        return $this->format_castext(
            $this->generalfeedback,
            $this->generalfeedbackformat,
            $qa,
            'question',
            'generalfeedback',
            $this->id
        );
    }

    #[\Override]
    public function format_hint(question_hint $hint, question_attempt $qa) {
        return $this->format_castext($hint->hint, $hint->hintformat, $qa, 'question', 'hint', $hint->id);
    }

    #[\Override]
    public function get_question_summary() {
        $text = castext::render((string)$this->questiontext, $this->get_environment());
        $text = preg_replace('/\[\[(?:validation|feedback):[A-Za-z0-9_]+\]\]/', '', $text);
        $text = preg_replace('/\[\[input:[A-Za-z0-9_]+\]\]/', '_____', $text);
        return $this->html_to_text($text, $this->questiontextformat);
    }

    #[\Override]
    public function get_expected_data() {
        $expected = [];
        foreach ($this->inputs as $input) {
            $expected[$input['name']] = PARAM_RAW_TRIMMED;
        }
        return $expected;
    }

    /**
     * Raw text of one input in a response.
     *
     * @param array $response
     * @param string $name
     * @return string
     */
    protected function raw(array $response, string $name): string {
        return trim((string)($response[$name] ?? ''));
    }

    /**
     * Validate one input of a response.
     *
     * @param array $input Input definition.
     * @param string $raw What the student typed.
     * @return array ['status' => blank|valid|invalid, 'node' => node|null, 'latex' => string,
     *      'plain' => string, 'error' => string]
     */
    public function validate_input(array $input, string $raw): array {
        $key = $input['name'] . "\0" . $raw;
        if (isset($this->validationcache[$key])) {
            return $this->validationcache[$key];
        }
        $result = ['status' => 'blank', 'node' => null, 'latex' => '', 'plain' => '', 'error' => ''];
        $raw = trim($raw);
        // A space from another alphabet is no answer either.
        if (core_text::strlen($raw) > parser::MAXLENGTH || input_normalizer::normalise($raw) !== '') {
            try {
                if (core_text::strlen($raw) > parser::MAXLENGTH) {
                    throw new cas_exception('toolong', (string)parser::MAXLENGTH);
                }
                if ($input['type'] === 'units') {
                    [, , $num, $unit] = unit_engine::quantity(
                        $this->allowdecimalcomma ? unit_engine::decimal_points($raw) : $raw
                    );
                    $unitlatex = preg_replace('/\^\s*\(?\s*(-?\d+)\s*\)?/', '^{$1}', str_replace('*', '\\cdot ', $unit));
                    $result['latex'] = printer::latex(parser::parse_author(input_normalizer::normalise($num))) .
                        '\\ \\mathrm{' . $unitlatex . '}';
                    $result['plain'] = $num . ' ' . $unit;
                } else {
                    $symbols = $input['type'] === 'numeric' ? [] : $this->get_student_variables();
                    $parser = new parser(false, $symbols);
                    $node = $parser->parse(input_normalizer::normalise($raw, (bool)$this->allowdecimalcomma));
                    if ($input['type'] === 'numeric' && evaluator::try_constant($node) === null) {
                        throw new cas_exception('notnumber');
                    }
                    if ($input['type'] === 'matrix' && !$node->is_matrix()) {
                        throw new cas_exception('notmatrix');
                    }
                    if ($node->size() > 2000) {
                        throw new cas_exception('toolarge');
                    }
                    $result['node'] = $node;
                    $result['latex'] = printer::latex($node);
                    $result['plain'] = printer::plain($node);
                }
                $result['status'] = 'valid';
            } catch (cas_exception $e) {
                $result['status'] = 'invalid';
                $result['error'] = $e->get_text();
            }
        }
        if (count($this->validationcache) > 200) {
            $this->validationcache = [];
        }
        return $this->validationcache[$key] = $result;
    }

    /**
     * Find an input definition by name.
     *
     * @param string $name
     * @return array|null
     */
    public function get_input(string $name): ?array {
        foreach ($this->inputs as $input) {
            if ($input['name'] === $name) {
                return $input;
            }
        }
        return null;
    }

    #[\Override]
    public function is_complete_response(array $response) {
        if ($this->broken) {
            return false;
        }
        foreach ($this->inputs as $input) {
            if ($this->validate_input($input, $this->raw($response, $input['name']))['status'] !== 'valid') {
                return false;
            }
        }
        return (bool)$this->inputs;
    }

    #[\Override]
    public function is_gradable_response(array $response) {
        foreach ($this->inputs as $input) {
            if ($this->raw($response, $input['name']) !== '') {
                return true;
            }
        }
        return false;
    }

    #[\Override]
    public function get_validation_error(array $response) {
        if ($this->broken) {
            return get_string('brokenquestion', 'qtype_algebrapro');
        }
        foreach ($this->inputs as $input) {
            $v = $this->validate_input($input, $this->raw($response, $input['name']));
            if ($v['status'] === 'invalid') {
                return get_string('invalidinput', 'qtype_algebrapro', ['name' => s($input['name']), 'error' => s($v['error'])]);
            }
        }
        return get_string('pleaseanswerall', 'qtype_algebrapro');
    }

    #[\Override]
    public function is_same_response(array $prevresponse, array $newresponse) {
        foreach ($this->inputs as $input) {
            if (!question_utils::arrays_same_at_key_missing_is_blank($prevresponse, $newresponse, $input['name'])) {
                return false;
            }
        }
        return true;
    }

    #[\Override]
    public function summarise_response(array $response) {
        $parts = [];
        foreach ($this->inputs as $input) {
            $raw = $this->raw($response, $input['name']);
            if ($raw !== '') {
                $parts[] = $input['name'] . ': ' . $raw;
            }
        }
        return $parts ? implode('; ', $parts) : null;
    }

    #[\Override]
    public function un_summarise_response(string $summary) {
        $response = [];
        foreach (explode('; ', $summary) as $part) {
            if (preg_match('/^([A-Za-z][A-Za-z0-9_]*): (.*)$/s', $part, $m) && $this->get_input($m[1]) !== null) {
                $response[$m[1]] = $m[2];
            }
        }
        return $response;
    }

    /**
     * Model answer of an input as students would type it.
     *
     * @param array $input
     * @return string
     */
    public function get_model_answer(array $input): string {
        $env = $this->get_environment();
        try {
            if ($input['type'] === 'units') {
                [$num, $unit] = unit_engine::split(environment::unbrace($input['model']));
                $value = simplifier::simplify($env->resolve(parser::parse_author($num)));
                return printer::plain($value) . ' ' . $unit;
            }
            return printer::plain(simplifier::simplify($env->evaluate($input['model'])));
        } catch (cas_exception $e) {
            return $input['model'];
        }
    }

    /**
     * Model answer of an input as LaTeX.
     *
     * @param array $input
     * @return string
     */
    public function get_model_answer_latex(array $input): string {
        $plain = $this->get_model_answer($input);
        $v = $this->validate_input(['type' => $input['type'], 'name' => "\0model" . $input['name']], $plain);
        if ($v['status'] === 'valid') {
            return $v['latex'];
        }
        try {
            return printer::latex(simplifier::simplify($this->get_environment()->evaluate($input['model'])));
        } catch (cas_exception $e) {
            return '';
        }
    }

    #[\Override]
    public function get_correct_response() {
        $response = [];
        foreach ($this->inputs as $input) {
            $response[$input['name']] = $this->get_model_answer($input);
        }
        return $response;
    }

    #[\Override]
    public function get_right_answer_summary() {
        return $this->summarise_response($this->get_correct_response());
    }

    /**
     * Evaluate every PRT for a response.
     *
     * A PRT is evaluated only when all the inputs it reads are valid; otherwise its result
     * is null (not answered).
     *
     * @param array $response
     * @return array PRT name => prt_result|null
     */
    public function evaluate_prts(array $response): array {
        $inputs = [];
        foreach ($this->inputs as $input) {
            $inputs[$input['name']] = $this->raw($response, $input['name']);
        }
        $key = md5(json_encode($inputs));
        if (isset($this->prtcache[$key])) {
            return $this->prtcache[$key];
        }
        $env = $this->get_environment();
        $valid = [];
        foreach ($this->inputs as $input) {
            $v = $this->validate_input($input, $inputs[$input['name']]);
            if ($v['status'] === 'valid') {
                $valid[$input['name']] = ['node' => $v['node'], 'raw' => $inputs[$input['name']]];
            }
        }
        $inputnames = array_column($this->inputs, 'name');
        $results = [];
        foreach ($this->prts as $prt) {
            $needed = definition::prt_inputs($prt, $inputnames);
            if ($this->varerror !== null || array_diff($needed, array_keys($valid))) {
                $results[$prt['name']] = null;
                continue;
            }
            $results[$prt['name']] = prt_evaluator::evaluate($prt, $env, $valid, (float)$this->tolerance);
        }
        if (count($this->prtcache) > 20) {
            $this->prtcache = [];
        }
        return $this->prtcache[$key] = $results;
    }

    /**
     * Weighted fraction of a set of PRT results.
     *
     * @param array $results
     * @return float
     */
    protected function fraction_from_results(array $results): float {
        $total = 0.0;
        $score = 0.0;
        foreach ($this->prts as $prt) {
            $total += $prt['weight'];
            $result = $results[$prt['name']] ?? null;
            if ($result instanceof prt_result) {
                $score += $prt['weight'] * $result->score;
            }
        }
        return $total > 0 ? $score / $total : 0.0;
    }

    #[\Override]
    public function grade_response(array $response) {
        if ($this->broken) {
            return [0, question_state::$gradedwrong];
        }
        $fraction = $this->fraction_from_results($this->evaluate_prts($response));
        return [$fraction, question_state::graded_state_for_fraction($fraction)];
    }

    #[\Override]
    public function compute_final_grade($responses, $totaltries) {
        // Interactive mode with multiple tries: each PRT keeps the best score it reached,
        // reduced by the penalty for every try before it was reached.
        $best = [];
        foreach ($this->prts as $prt) {
            $best[$prt['name']] = 0.0;
        }
        foreach ($responses as $try => $response) {
            foreach ($this->evaluate_prts($response) as $name => $result) {
                if ($result instanceof prt_result) {
                    $best[$name] = max($best[$name], $result->score - $try * (float)$this->penalty);
                }
            }
        }
        $total = 0.0;
        $score = 0.0;
        foreach ($this->prts as $prt) {
            $total += $prt['weight'];
            $score += $prt['weight'] * max(0.0, $best[$prt['name']]);
        }
        return $total > 0 ? $score / $total : 0.0;
    }

    #[\Override]
    public function classify_response(array $response) {
        $out = [];
        $prts = array_column($this->prts, null, 'name');
        foreach ($this->evaluate_prts($response) as $name => $result) {
            if ($result === null) {
                $out[$name] = question_classified_response::no_response();
                continue;
            }
            $path = $result->path();
            $class = definition::prt_class(definition::prt_classes($prts[$name]), $result->notes);
            $out[$name] = new question_classified_response($class, $path, $result->score);
        }
        return $out;
    }

    /**
     * Number of PRTs with full marks, and the number of PRTs.
     *
     * @param array $response
     * @return array [right, total]
     */
    public function get_num_parts_right(array $response) {
        $right = 0;
        foreach ($this->evaluate_prts($response) as $result) {
            if ($result instanceof prt_result && $result->score >= 0.999999) {
                $right++;
            }
        }
        return [$right, count($this->prts)];
    }

    /**
     * Clear the inputs that are read only by PRTs without full marks.
     *
     * @param array $response
     * @return array
     */
    public function clear_wrong_from_response(array $response) {
        $inputnames = array_column($this->inputs, 'name');
        $keep = [];
        $results = $this->evaluate_prts($response);
        foreach ($this->prts as $prt) {
            $result = $results[$prt['name']] ?? null;
            if ($result instanceof prt_result && $result->score >= 0.999999) {
                $keep = array_merge($keep, definition::prt_inputs($prt, $inputnames));
            }
        }
        foreach ($inputnames as $name) {
            if (!in_array($name, $keep, true)) {
                $response[$name] = '';
            }
        }
        return $response;
    }

    #[\Override]
    public function check_file_access($qa, $options, $component, $filearea, $args, $forcedownload) {
        if (
            $component === 'question' && in_array($filearea, ['correctfeedback', 'partiallycorrectfeedback',
                'incorrectfeedback'], true)
        ) {
            return $this->check_combined_feedback_file_access($qa, $options, $filearea, $args);
        }
        if ($component === 'question' && $filearea === 'hint') {
            return $this->check_hint_file_access($qa, $options, $args);
        }
        return parent::check_file_access($qa, $options, $component, $filearea, $args, $forcedownload);
    }

    /**
     * Render PRT feedback fragments with variable substitution.
     *
     * @param prt_result $result
     * @param question_attempt $qa
     * @return string HTML.
     */
    public function format_prt_feedback(prt_result $result, question_attempt $qa): string {
        $out = [];
        $env = $result->env ?? $this->get_environment();
        foreach ($result->feedback as $fragment) {
            $out[] = $this->format_text(
                castext::render($fragment, $env),
                FORMAT_HTML,
                $qa,
                'qtype_algebrapro',
                'prtfeedback',
                $this->id
            );
        }
        return implode(' ', $out);
    }

    /**
     * Value of a variable for display (used by tests and the renderer).
     *
     * @param string $name
     * @return node|null
     */
    public function get_variable(string $name): ?node {
        return $this->get_environment()->get($name);
    }
}
