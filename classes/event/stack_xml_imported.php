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

namespace qtype_algebrapro\event;

/**
 * Questions from a STACK Moodle XML file were imported as AlgebraPro questions.
 *
 * @property-read array $other {
 *      - int categoryid: question category
 *      - int imported: number of questions imported
 *      - int skipped: number of questions skipped
 * }
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class stack_xml_imported extends \core\event\base {
    #[\Override]
    protected function init() {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'question_categories';
    }

    #[\Override]
    public static function get_name() {
        return get_string('eventstackxmlimported', 'qtype_algebrapro');
    }

    #[\Override]
    public function get_description() {
        return "The user with id '{$this->userid}' imported {$this->other['imported']} question(s) from a STACK XML file " .
            "into the question category with id '{$this->objectid}' ({$this->other['skipped']} skipped).";
    }

    #[\Override]
    public function get_url() {
        return new \moodle_url('/question/type/algebrapro/migrate.php', ['category' => $this->objectid]);
    }

    #[\Override]
    protected function validate_data() {
        parent::validate_data();
        foreach (['imported', 'skipped'] as $key) {
            if (!isset($this->other[$key])) {
                throw new \coding_exception("The '$key' value must be set in other.");
            }
        }
    }

    #[\Override]
    public static function get_objectid_mapping() {
        return ['db' => 'question_categories', 'restore' => 'question_category'];
    }

    #[\Override]
    public static function get_other_mapping() {
        return false;
    }
}
