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
use PHPUnit\Framework\Attributes\DataProvider;
use qtype_algebrapro\local\definition;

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
 * @copyright  2026 Fliega {@link http://fliega.com}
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

    /**
     * Links in the feedback of a response tree lead to the activity of the new course.
     */
    public function test_links_in_the_feedback_of_response_trees(): void {
        global $CFG, $DB, $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category(['contextid' => \context_module::instance($quiz->cmid)->id]);
        $question = $generator->create_question('algebrapro', 'chainrule', ['category' => $category->id]);
        quiz_add_quiz_question($question->id, $quiz);

        $feedback = static fn(int $cmid): string => '<p>Read "A & B", p<0.05, \\(\\frac{1}{2}\\): <a class="btn" href="'
            . $CFG->wwwroot . '/mod/page/view.php?id=' . $cmid . '">Überblick</a> and '
            . '<a href="https://example.com/mod/page/view.php?id=' . $cmid . "\">\nanother site</a></p>";
        $prts = definition::decode_prts($DB->get_field('qtype_algebrapro_options', 'prts', ['questionid' => $question->id]));
        $prts[0]['nodes'][0]['true']['feedback'] = $feedback((int)$page->cmid);
        $DB->set_field('qtype_algebrapro_options', 'prts', \qtype_algebrapro::encode_json($prts), ['questionid' => $question->id]);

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
        $newcourseid = \restore_dbops::create_new_course('Restored', 'R2', $course->category);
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

        $newpages = get_fast_modinfo($newcourseid)->get_instances_of('page');
        $newcmid = (int)reset($newpages)->id;
        $this->assertNotEquals($page->cmid, $newcmid);
        $copy = $DB->get_field_select('qtype_algebrapro_options', 'prts', 'questionid <> ?', [$question->id], MUST_EXIST);
        json_decode($copy, true, 512, JSON_THROW_ON_ERROR);
        $prts[0]['nodes'][0]['true']['feedback'] = str_replace(
            $CFG->wwwroot . '/mod/page/view.php?id=' . $page->cmid,
            $CFG->wwwroot . '/mod/page/view.php?id=' . $newcmid,
            $feedback((int)$page->cmid)
        );
        $this->assertSame($prts, definition::decode_prts($copy));
    }

    /**
     * A quiz restored next to its question bank uses the question that is there, and gets a new one only when it was changed.
     *
     * @param bool $ischanged Somebody changes the question after the backup.
     */
    #[DataProvider('existing_question_provider')]
    public function test_restore_where_the_question_exists(bool $ischanged): void {
        global $DB, $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $bank = $this->getDataGenerator()->create_module('qbank', ['course' => $course->id]);
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category(['contextid' => \context_module::instance($bank->cmid)->id]);
        $question = $generator->create_question('algebrapro', 'twoparts', ['category' => $category->id, 'name' => 'A & B, p<0.05']);
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        quiz_add_quiz_question($question->id, $quiz);

        $bc = new \backup_controller(
            \backup::TYPE_1ACTIVITY,
            $quiz->cmid,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id
        );
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();
        if ($ischanged) {
            $DB->set_field('qtype_algebrapro_options', 'randomvars', 'b = 5', ['questionid' => $question->id]);
        }
        $rc = new \restore_controller(
            $backupid,
            $course->id,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id,
            \backup::TARGET_CURRENT_ADDING
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
        $this->assertSame(2, $DB->count_records('quiz'));
        $expected = $ischanged ? 2 : 1;
        $this->assertSame($expected, $DB->count_records('question', ['qtype' => 'algebrapro']));
        $this->assertSame($expected, $DB->count_records('qtype_algebrapro_options'));
    }

    /**
     * An unchanged and a changed question.
     *
     * @return array
     */
    public static function existing_question_provider(): array {
        return ['unchanged' => [false], 'changed' => [true]];
    }
}
