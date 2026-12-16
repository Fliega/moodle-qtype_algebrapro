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

namespace qtype_algebrapro\local;

use qtype_algebrapro\cas\evaluator;
use qtype_algebrapro\cas\node;
use qtype_algebrapro\cas\printer;
use qtype_algebrapro\cas\prt_result;

/**
 * Checks random variants of a question definition before it is used in an exam.
 *
 * For each variant it evaluates the random variables, checks that no value is undefined
 * (division by zero, square root of a negative number), checks that every model answer
 * can be typed by a student, and marks the model answers with the response trees: each
 * tree must give full marks.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class stress_tester {
    /** @var float Stop after this many seconds and report how far the test came. */
    private const TIMELIMIT = 20.0;

    /** @var \qtype_algebrapro_question Question built from the definition. */
    protected $question;

    /**
     * Constructor.
     *
     * @param string $questiontext
     * @param string $randomvars
     * @param string $variables
     * @param array[] $inputs Normalised inputs.
     * @param array[] $prts Normalised PRTs.
     * @param float $tolerance
     * @param bool $decimalcomma
     */
    public function __construct(
        string $questiontext,
        string $randomvars,
        string $variables,
        array $inputs,
        array $prts,
        float $tolerance,
        bool $decimalcomma = true
    ) {
        global $CFG;
        require_once($CFG->dirroot . '/question/type/algebrapro/question.php');
        $q = new \qtype_algebrapro_question();
        $q->id = 0;
        $q->questiontext = $questiontext;
        $q->questiontextformat = FORMAT_HTML;
        $q->randomvars = $randomvars;
        $q->variables = $variables;
        $q->inputs = $inputs;
        $q->prts = $prts;
        $q->tolerance = $tolerance > 0 ? $tolerance : 0.00001;
        $q->allowdecimalcomma = $decimalcomma;
        $q->penalty = 0;
        $this->question = $q;
    }

    /**
     * The question object, for rendering previews.
     *
     * @return \qtype_algebrapro_question
     */
    public function get_question(): \qtype_algebrapro_question {
        return $this->question;
    }

    /**
     * Check one variant.
     *
     * @param int $seed
     * @return array ['ok' => bool, 'problems' => string[], 'variables' => [name => plain],
     *      'scores' => [prt => score], 'answers' => [input => plain]]
     */
    public function check_variant(int $seed): array {
        $q = $this->question;
        $q->initialise_environment($seed);
        $out = ['ok' => true, 'problems' => [], 'variables' => [], 'scores' => [], 'answers' => []];
        $error = $q->get_variable_error();
        if ($error !== null) {
            $out['ok'] = false;
            $out['problems'][] = $error;
            return $out;
        }
        foreach ($q->get_environment()->get_vars() as $name => $value) {
            $out['variables'][$name] = printer::plain($value);
            if (!$this->is_defined($value)) {
                $out['problems'][] = get_string('st_undefined', 'qtype_algebrapro', ['name' => $name,
                    'value' => printer::plain($value)]);
            }
        }
        $response = $q->get_correct_response();
        foreach ($q->inputs as $input) {
            $raw = $response[$input['name']];
            $out['answers'][$input['name']] = $raw;
            $v = $q->validate_input($input, $raw);
            if ($v['status'] !== 'valid') {
                $out['problems'][] = get_string('st_modelinvalid', 'qtype_algebrapro', ['name' => $input['name'],
                    'value' => $raw, 'error' => $v['error']]);
            }
        }
        foreach ($q->evaluate_prts($response) as $name => $result) {
            if (!$result instanceof prt_result) {
                $out['scores'][$name] = 0.0;
                continue;
            }
            $out['scores'][$name] = $result->score;
            if ($result->error !== null) {
                $out['problems'][] = get_string('st_prterror', 'qtype_algebrapro', ['prt' => $name,
                    'error' => $result->error]);
            } else if ($result->score < 0.999999) {
                $out['problems'][] = get_string('st_modelscore', 'qtype_algebrapro', ['prt' => $name,
                    'score' => format_float($result->score * 100, 0) . '%']);
            }
        }
        $out['ok'] = !$out['problems'];
        return $out;
    }

    /**
     * Is a value defined: a finite number, or an expression that is defined somewhere?
     *
     * @param node $value
     * @return bool
     */
    protected function is_defined(node $value): bool {
        if ($value->type === node::LIST) {
            foreach ($value->args as $item) {
                if (!$this->is_defined($item)) {
                    return false;
                }
            }
            return true;
        }
        $symbols = array_diff($value->symbols(), ['pi', 'e', 'inf']);
        if (!$symbols) {
            return evaluator::try_constant($value) !== null;
        }
        // An expression in the student variables must be defined at some point.
        foreach ([0.7, 1.3, -0.6, 2.2, 3.1] as $x) {
            try {
                $v = evaluator::evaluate($value, array_fill_keys($symbols, $x));
            } catch (\qtype_algebrapro\cas\cas_exception $e) {
                // Functions and other values that do not evaluate numerically are fine.
                return true;
            }
            if (is_finite($v)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Check variants 1 to $count.
     *
     * @param int $count
     * @return array ['total' => int, 'checked' => int, 'passed' => int, 'failures' => list of [seed, message],
     *      'timedout' => bool, 'ms' => float]
     */
    public function run(int $count): array {
        $start = microtime(true);
        $out = ['total' => $count, 'checked' => 0, 'passed' => 0, 'failures' => [], 'timedout' => false, 'ms' => 0.0];
        for ($seed = 1; $seed <= $count; $seed++) {
            if (microtime(true) - $start > self::TIMELIMIT) {
                $out['timedout'] = true;
                break;
            }
            $result = $this->check_variant($seed);
            $out['checked']++;
            if ($result['ok']) {
                $out['passed']++;
            } else if (count($out['failures']) < 50) {
                $out['failures'][] = ['seed' => $seed, 'message' => implode(' ', array_unique($result['problems']))];
            }
        }
        $out['ms'] = round((microtime(true) - $start) * 1000, 1);
        return $out;
    }
}
