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

declare(strict_types=1);

namespace qtype_algebrapro\local;

/**
 * Repairs answer boxes with units that lost their type in the editing form.
 *
 * Up to version 1.0.4, the editing form showed the type "algebraic" and the size 20 for every stored answer box. Saving
 * the form made this permanent, and students could not enter units any more.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class unit_boxes {
    /**
     * Repair the answer boxes of all questions.
     *
     * A box is only changed when a test for units reads it and it refuses its own model answer, but would accept it with units.
     *
     * @return int Number of repaired questions.
     */
    public static function repair(): int {
        global $CFG, $DB;
        require_once($CFG->libdir . '/questionlib.php');
        require_once($CFG->dirroot . '/question/type/algebrapro/questiontype.php');

        $rows = $DB->get_recordset_select(
            'qtype_algebrapro_options',
            $DB->sql_like('prts', ':test') . ' AND ' . $DB->sql_like('inputs', ':type'),
            ['test' => '%"Units%', 'type' => '%"algebraic"%'],
            'id'
        );
        $repaired = 0;
        foreach ($rows as $row) {
            $inputs = json_decode((string)$row->inputs, true);
            $prts = definition::decode_prts($row->prts);
            if (!is_array($inputs)) {
                continue;
            }
            $question = new \qtype_algebrapro_question();
            $question->randomvars = (string)$row->randomvars;
            $question->variables = (string)$row->variables;
            $question->initialise_environment(1);
            $changed = false;
            foreach ($inputs as $i => $input) {
                if (is_array($input) && self::lost_units($question, definition::normalise_input($input), $prts)) {
                    $inputs[$i]['type'] = 'units';
                    $changed = true;
                }
            }
            if ($changed) {
                $json = \qtype_algebrapro::encode_json($inputs);
                $DB->set_field('qtype_algebrapro_options', 'inputs', $json, ['id' => $row->id]);
                \question_bank::notify_question_edited($row->questionid);
                $repaired++;
            }
        }
        $rows->close();
        return $repaired;
    }

    /**
     * Has this answer box lost the type "units"?
     *
     * @param \qtype_algebrapro_question $question
     * @param array $input Normalised answer box.
     * @param array[] $prts Normalised response trees.
     * @return bool
     */
    private static function lost_units(\qtype_algebrapro_question $question, array $input, array $prts): bool {
        if ($input['type'] !== 'algebraic') {
            return false;
        }
        $tested = false;
        foreach ($prts as $prt) {
            foreach ($prt['nodes'] as $node) {
                $tested = $tested || (str_starts_with($node['test'], 'Units') && trim($node['sans']) === $input['name']);
            }
        }
        if (!$tested) {
            return false;
        }
        $units = ['type' => 'units', 'name' => 'units ' . $input['name']] + $input;
        return $question->validate_input($input, $question->get_model_answer($input))['status'] === 'invalid'
            && $question->validate_input($units, $question->get_model_answer($units))['status'] === 'valid';
    }
}
