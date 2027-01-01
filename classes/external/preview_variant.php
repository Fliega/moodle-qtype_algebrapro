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

namespace qtype_algebrapro\external;

use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use qtype_algebrapro\cas\castext;

/**
 * Evaluate one variant of a question that is being edited (the variant simulator).
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class preview_variant extends editing_base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters(self::definition_parameters() + [
            'seed' => new external_value(PARAM_INT, 'Variant number, 1 or more'),
        ]);
    }

    /**
     * Evaluate the variant.
     *
     * @param int $contextid
     * @param string $questiontext
     * @param string $randomvars
     * @param string $variables
     * @param string $inputs
     * @param string $prts
     * @param float $tolerance
     * @param int $seed
     * @return array
     */
    public static function execute(
        int $contextid,
        string $questiontext,
        string $randomvars,
        string $variables,
        string $inputs,
        string $prts,
        float $tolerance,
        int $seed
    ): array {
        $params = self::validate_parameters(self::execute_parameters(), compact(
            'contextid',
            'questiontext',
            'randomvars',
            'variables',
            'inputs',
            'prts',
            'tolerance',
            'seed'
        ));
        [$context, $tester] = self::setup($params);
        $seed = max(1, min(1000, $params['seed']));
        $result = $tester->check_variant($seed);

        $question = $tester->get_question();
        $text = '';
        if ($question->get_variable_error() === null) {
            $text = castext::render($params['questiontext'], $question->get_environment());
            $text = preg_replace_callback('/\[\[input:([A-Za-z0-9_]+)\]\]/', fn($m) =>
                '<span class="badge text-bg-light border font-monospace">' . s($m[1]) . '</span>', $text);
            $text = preg_replace('/\[\[(?:validation|feedback):[A-Za-z0-9_]+\]\]/', '', $text);
            $text = format_text($text, FORMAT_HTML, ['context' => $context, 'noclean' => false]);
        }
        $variables = [];
        foreach ($result['variables'] as $name => $value) {
            $variables[] = ['name' => $name, 'value' => $value];
        }
        $answers = [];
        foreach ($result['scores'] as $name => $score) {
            $answers[] = ['name' => $name, 'score' => $score];
        }
        $models = [];
        foreach ($result['answers'] as $name => $value) {
            $models[] = ['name' => $name, 'value' => $value];
        }
        return [
            'ok' => $result['ok'],
            'problems' => array_values(array_unique($result['problems'])),
            'variables' => $variables,
            'questiontext' => $text,
            'scores' => $answers,
            'models' => $models,
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'ok' => new external_value(PARAM_BOOL, 'The variant has no problems'),
            'problems' => new external_multiple_structure(new external_value(PARAM_RAW, 'Problem, plain text')),
            'variables' => new external_multiple_structure(new external_single_structure([
                'name' => new external_value(PARAM_ALPHANUMEXT, 'Variable name'),
                'value' => new external_value(PARAM_RAW, 'Value in CAS syntax'),
            ])),
            'questiontext' => new external_value(PARAM_RAW, 'Question text of the variant (HTML)'),
            'scores' => new external_multiple_structure(new external_single_structure([
                'name' => new external_value(PARAM_ALPHANUMEXT, 'Response tree name'),
                'score' => new external_value(PARAM_FLOAT, 'Score of the model answers, 0 to 1'),
            ])),
            'models' => new external_multiple_structure(new external_single_structure([
                'name' => new external_value(PARAM_ALPHANUMEXT, 'Input name'),
                'value' => new external_value(PARAM_RAW, 'Model answer'),
            ])),
        ]);
    }
}
