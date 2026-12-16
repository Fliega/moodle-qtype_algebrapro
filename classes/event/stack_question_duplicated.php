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
 * A STACK question was copied as a new AlgebraPro question.
 *
 * The event is triggered in the context of the question bank that holds both questions.
 *
 * @property-read array $other {
 *      - int sourcequestionid: id of the STACK question
 *      - string status: compatibility (ready, review or manual)
 * }
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class stack_question_duplicated extends \core\event\base {
    #[\Override]
    protected function init() {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'question';
    }

    #[\Override]
    public static function get_name() {
        return get_string('eventstackquestionduplicated', 'qtype_algebrapro');
    }

    #[\Override]
    public function get_description() {
        return "The user with id '{$this->userid}' copied the STACK question with id '{$this->other['sourcequestionid']}' " .
            "as the AlgebraPro question with id '{$this->objectid}' (compatibility: {$this->other['status']}).";
    }

    #[\Override]
    public function get_url() {
        return new \moodle_url('/question/bank/previewquestion/preview.php', ['id' => $this->objectid]);
    }

    #[\Override]
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->objectid)) {
            throw new \coding_exception('The objectid must be set.');
        }
        foreach (['sourcequestionid', 'status'] as $key) {
            if (!isset($this->other[$key])) {
                throw new \coding_exception("The '$key' value must be set in other.");
            }
        }
    }

    #[\Override]
    public static function get_objectid_mapping() {
        return ['db' => 'question', 'restore' => 'question'];
    }

    #[\Override]
    public static function get_other_mapping() {
        return ['sourcequestionid' => ['db' => 'question', 'restore' => 'question']];
    }
}
