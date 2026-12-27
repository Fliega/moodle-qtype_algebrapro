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
 * Restore of AlgebraPro questions.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Restores the AlgebraPro options of questions.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_qtype_algebrapro_plugin extends restore_qtype_plugin {
    /**
     * Paths handled at question level.
     *
     * @return restore_path_element[]
     */
    protected function define_question_plugin_structure() {
        return [new restore_path_element('algebrapro', $this->get_pathfor('/algebrapro'))];
    }

    /**
     * Restore the options record of a question created by this restore.
     *
     * @param array $data
     */
    public function process_algebrapro($data) {
        global $DB;
        $data = (object)$data;
        $oldid = $data->id;
        $oldquestionid = $this->get_old_parentid('question');
        $newquestionid = $this->get_new_parentid('question');
        if (!$this->get_mappingid('question_created', $oldquestionid)) {
            // The question existed already on this site: nothing to restore.
            return;
        }
        $data->questionid = $newquestionid;
        // Backups from other builds may lack fields: fill them with the NOT NULL values the table needs.
        foreach (
            ['randomvars' => '', 'variables' => 'x', 'inputs' => '[]', 'prts' => '[]', 'correctfeedback' => '',
                'partiallycorrectfeedback' => '', 'incorrectfeedback' => ''] as $field => $default
        ) {
            if (!isset($data->$field)) {
                $data->$field = $default;
            }
        }
        $newid = $DB->insert_record('qtype_algebrapro_options', $data);
        $this->set_mapping('qtype_algebrapro_options', $oldid, $newid);
    }

    /**
     * Contents with links to decode. The response trees are JSON: a decoded address has no characters that need escaping.
     *
     * @return restore_decode_content[]
     */
    public static function define_decode_contents() {
        return [
            new restore_decode_content(
                'qtype_algebrapro_options',
                ['prts', 'correctfeedback', 'partiallycorrectfeedback', 'incorrectfeedback'],
                'qtype_algebrapro_options'
            ),
        ];
    }
}
