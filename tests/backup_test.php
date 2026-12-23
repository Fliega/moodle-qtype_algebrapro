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

namespace qtype_algebrapro;

use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once($CFG->libdir . '/questionlib.php');

#[CoversClass(\backup_qtype_algebrapro_plugin::class)]
#[CoversClass(\restore_qtype_algebrapro_plugin::class)]
/**
 * Backup and restore of AlgebraPro questions.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \backup_qtype_algebrapro_plugin
 * @covers     \restore_qtype_algebrapro_plugin
 */
final class backup_test extends \advanced_testcase {
    public function test_backup_and_restore_course(): void {
        global $DB, $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Grundlagen der Analysis']);
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category(['contextid' => \context_module::instance($quiz->cmid)->id]);
        $question = $generator->create_question('algebrapro', 'chainrule', ['category' => $category->id]);
        quiz_add_quiz_question($question->id, $quiz);

        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id
        );
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();

        $newcourseid = \restore_dbops::create_new_course('Restored', 'R1', $course->category);
        $rc = new \restore_controller(
            $backupid,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        $original = $DB->get_record('qtype_algebrapro_options', ['questionid' => $question->id]);
        $copies = $DB->get_records_select('qtype_algebrapro_options', 'questionid <> ?', [$question->id]);
        $this->assertCount(1, $copies);
        $copy = reset($copies);
        foreach (['randomvars', 'variables', 'inputs', 'prts', 'numvariants', 'correctfeedback'] as $field) {
            $this->assertEquals($original->$field, $copy->$field, $field);
        }
        $this->assertSame('algebrapro', $DB->get_field('question', 'qtype', ['id' => $copy->questionid]));
    }
}
