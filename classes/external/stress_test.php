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

/**
 * Check every random variant of a question that is being edited.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class stress_test extends editing_base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters(self::definition_parameters() + [
            'numvariants' => new external_value(PARAM_INT, 'Number of variants to check (1 to 1000)'),
        ]);
    }

    /**
     * Run the stress test.
     *
     * @param int $contextid
     * @param string $questiontext
     * @param string $randomvars
     * @param string $variables
     * @param string $inputs
     * @param string $prts
     * @param float $tolerance
     * @param int $numvariants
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
        int $numvariants
    ): array {
        $params = self::validate_parameters(self::execute_parameters(), compact(
            'contextid',
            'questiontext',
            'randomvars',
            'variables',
            'inputs',
            'prts',
            'tolerance',
            'numvariants'
        ));
        [, $tester] = self::setup($params);
        $count = trim($params['randomvars']) === '' ? 1 : max(1, min(1000, $params['numvariants']));
        // One request evaluates many variants: release the session so other requests of this user are not blocked.
        \core\session\manager::write_close();
        return $tester->run($count);
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'total' => new external_value(PARAM_INT, 'Variants to check'),
            'checked' => new external_value(PARAM_INT, 'Variants checked'),
            'passed' => new external_value(PARAM_INT, 'Variants without problems'),
            'failures' => new external_multiple_structure(new external_single_structure([
                'seed' => new external_value(PARAM_INT, 'Variant number'),
                'message' => new external_value(PARAM_RAW, 'Problems found, plain text'),
            ])),
            'timedout' => new external_value(PARAM_BOOL, 'The time limit was reached'),
            'ms' => new external_value(PARAM_FLOAT, 'Duration in milliseconds'),
        ]);
    }
}
