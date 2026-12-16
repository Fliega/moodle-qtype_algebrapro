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

use core_external\external_api;
use core_external\external_value;
use qtype_algebrapro\local\definition;
use qtype_algebrapro\local\stress_tester;

/**
 * Shared parameters and checks of the web services used on the editing form.
 *
 * The services work on the definition as it is in the form, before it is saved,
 * so they take the definition as parameters instead of a question id.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class editing_base extends external_api {
    /** @var int Longest text accepted for one parameter. */
    protected const MAXTEXT = 200000;

    /**
     * Parameters describing the question definition.
     *
     * @return array
     */
    protected static function definition_parameters(): array {
        return [
            'contextid' => new external_value(PARAM_INT, 'Context of the question category'),
            'questiontext' => new external_value(PARAM_RAW, 'Question text (HTML)'),
            'randomvars' => new external_value(PARAM_RAW, 'Random variables'),
            'variables' => new external_value(PARAM_RAW, 'Student variables, comma-separated'),
            'inputs' => new external_value(PARAM_RAW, 'Inputs as JSON'),
            'prts' => new external_value(PARAM_RAW, 'Response trees as JSON'),
            'tolerance' => new external_value(PARAM_FLOAT, 'Relative tolerance'),
        ];
    }

    /**
     * Check access and build a stress tester from validated parameters.
     *
     * @param array $params Validated parameters.
     * @return array [\context, stress_tester]
     */
    protected static function setup(array $params): array {
        $context = \context::instance_by_id($params['contextid']);
        self::validate_context($context);
        if (!has_any_capability(['moodle/question:add', 'moodle/question:editmine', 'moodle/question:editall'], $context)) {
            throw new \required_capability_exception($context, 'moodle/question:add', 'nopermissions', '');
        }
        foreach (['questiontext', 'randomvars', 'variables', 'inputs', 'prts'] as $field) {
            if (strlen($params[$field]) > self::MAXTEXT) {
                throw new \invalid_parameter_exception($field . ' is too long');
            }
        }
        $inputs = definition::decode_inputs($params['inputs']);
        $prts = definition::decode_prts($params['prts']);
        $tester = new stress_tester(
            $params['questiontext'],
            $params['randomvars'],
            $params['variables'],
            $inputs,
            $prts,
            (float)$params['tolerance']
        );
        return [$context, $tester];
    }
}
