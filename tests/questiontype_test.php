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
use qtype_algebrapro\local\definition;
use qtype_algebrapro\migrator\stack_migrator;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/questionlib.php');
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/question/format.php');
require_once($CFG->dirroot . '/question/format/xml/format.php');
require_once($CFG->dirroot . '/question/type/algebrapro/questiontype.php');
require_once($CFG->dirroot . '/question/type/algebrapro/tests/helper.php');

#[CoversClass(\qtype_algebrapro::class)]
#[CoversClass(stack_migrator::class)]
/**
 * Tests for the question type class: saving, loading, import and export.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_algebrapro
 * @covers     \qtype_algebrapro\migrator\stack_migrator
 */
final class questiontype_test extends \advanced_testcase {
    /**
     * Create a question with the generator.
     *
     * @param string $which
     * @return \stdClass Question data as loaded by the question bank.
     */
    private function create(string $which = 'derivative'): \stdClass {
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        $question = $generator->create_question('algebrapro', $which, ['category' => $category->id]);
        return \question_bank::load_question_data($question->id);
    }

    public function test_basics(): void {
        $qtype = new \qtype_algebrapro();
        $this->assertSame('algebrapro', $qtype->name());
        $this->assertSame(0, $qtype->get_random_guess_score(new \stdClass()));
        $this->assertTrue($qtype->is_real_question_type());
    }

    public function test_save_and_load(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $data = $this->create('twoparts');
        $this->assertSame('algebrapro', $data->qtype);
        $inputs = json_decode($data->options->inputs, true);
        $this->assertSame(['ans1', 'ans2'], array_column($inputs, 'name'));
        $this->assertSame('numeric', $inputs[0]['type']);
        $prts = json_decode($data->options->prts, true);
        $this->assertCount(2, $prts);
        $this->assertSame('f({ans1})', $prts[1]['nodes'][0]['tans']);
        $this->assertCount(2, $data->hints);

        $question = \question_bank::load_question($data->id);
        $this->assertInstanceOf(\qtype_algebrapro_question::class, $question);
    }

    /**
     * The editing form shows the stored type and size of an answer box, and keeps the syntax hint of an imported question.
     */
    public function test_editing_form_shows_stored_answer_box(): void {
        global $CFG, $DB, $PAGE;
        require_once($CFG->dirroot . '/question/type/edit_question_form.php');
        require_once($CFG->dirroot . '/question/type/algebrapro/edit_algebrapro_form.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $id = $this->create('derivative')->id;
        $inputs = json_decode($DB->get_field('qtype_algebrapro_options', 'inputs', ['questionid' => $id]), true);
        $inputs[0] = ['type' => 'matrix', 'size' => 35, 'hint' => 'a*x + b'] + $inputs[0];
        $DB->set_field('qtype_algebrapro_options', 'inputs', json_encode($inputs), ['questionid' => $id]);
        \question_bank::notify_question_edited($id);
        $question = \question_bank::load_question_data($id);
        $category = $DB->get_record('question_categories', ['id' => $question->category]);
        $question->formoptions = (object)['canedit' => true, 'canmove' => true, 'cansaveasnew' => true, 'repeatelements' => true];
        $question->contextid = $category->contextid;
        $question->beingcopied = false;
        $PAGE->set_url('/question/bank/editquestion/question.php');
        \question_bank::get_qtype('algebrapro')->set_default_options($question);
        $contexts = new \core_question\local\bank\question_edit_contexts(\context::instance_by_id($category->contextid));
        $form = new \qtype_algebrapro_edit_form(new \moodle_url('/'), $question, $category, $contexts, true);
        $form->set_data($question);
        $html = $form->render();
        $this->assertMatchesRegularExpression('/<input[^>]*name="inputhint\[0\]"[^>]*value="a\*x \+ b"/', $html);
        $this->assertMatchesRegularExpression('/<input[^>]*name="inputsize\[0\]"[^>]*value="35"/', $html);
        $this->assertMatchesRegularExpression('/<option value="matrix"[^>]* selected/', $html);
    }

    public function test_every_answer_has_a_declared_response_class(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $data = $this->create('twoparts');
        $question = \question_bank::load_question($data->id);
        $question->start_attempt(new \question_attempt_step(), 1);
        $possible = \question_bank::get_qtype('algebrapro')->get_possible_responses($data);
        $this->assertSame(['prt1', 'prt2'], array_keys($possible));
        foreach ([['3', '-1'], ['3', '0'], ['0', '-1'], ['x', 'n<30'], ['', '']] as [$ans1, $ans2]) {
            foreach ($question->classify_response(['ans1' => $ans1, 'ans2' => $ans2]) as $name => $classified) {
                $this->assertArrayHasKey($classified->responseclassid ?? '', $possible[$name]);
            }
        }
    }

    public function test_response_classes_of_large_trees_stay_few_and_short(): void {
        $nodes = [];
        for ($i = 1; $i <= 12; $i++) {
            $nodes[] = ['id' => $i, 'true' => ['next' => $i + 1], 'false' => ['next' => $i + 1]];
        }
        $prt = definition::normalise_prt(['name' => 'prt1', 'nodes' => $nodes]);
        $classes = definition::prt_classes($prt);
        $this->assertCount(24, $classes);
        $this->assertSame('prt1-12-F', definition::prt_class($classes, ['prt1-1-T', 'prt1-12-F']));

        $long = str_repeat('n', 120);
        $prt = definition::normalise_prt(['name' => 'prt1', 'nodes' => [['id' => 1, 'true' => ['note' => $long]]]]);
        $classes = definition::prt_classes($prt);
        $this->assertSame([100, 8], array_map('strlen', array_keys($classes)));
        $this->assertArrayHasKey(definition::prt_class($classes, [$long]), $classes);
    }

    public function test_missing_options_show_notice(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $data = $this->create();
        $DB->delete_records('qtype_algebrapro_options', ['questionid' => $data->id]);
        \question_bank::notify_question_edited($data->id);
        $question = \question_bank::load_question($data->id);
        $this->assertTrue($question->broken);
    }

    public function test_xml_round_trip(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $data = $this->create('chainrule');

        $exporter = new \qformat_xml();
        $xml = $exporter->writequestion($data);
        $this->assertStringContainsString('<question type="algebrapro">', $xml);
        $this->assertStringContainsString('rand_nonzero', $xml);

        $importer = new \qformat_xml();
        $parsed = class_exists(\core\xml_parser::class)
            ? (new \core\xml_parser())->parse($xml, 0) : xmlize($xml, 0);
        $imported = $importer->try_importing_using_qtypes($parsed['question'], null, null, 'algebrapro');
        $this->assertSame('algebrapro', $imported->qtype);
        $this->assertSame($data->options->randomvars, $imported->randomvars);
        $this->assertEquals(json_decode($data->options->prts, true), json_decode($imported->prts, true));
        $this->assertEquals(json_decode($data->options->inputs, true), json_decode($imported->inputs, true));
        $this->assertEquals((int)$data->options->numvariants, (int)$imported->numvariants);
        $this->assertSame($data->options->correctfeedback, $imported->correctfeedback['text']);
    }

    public function test_import_stack_xml_file(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        $sink = $this->redirectEvents();
        $result = stack_migrator::import_file(file_get_contents(__DIR__ . '/fixtures/stack_questions.xml'), $category);
        $events = $sink->get_events();

        $this->assertSame(1, $result['skipped']);
        $this->assertSame(['ready', 'review', 'manual'], array_column($result['imported'], 'status'));
        $this->assertNotEmpty($result['imported'][2]['issues']);

        $ids = $DB->get_fieldset_sql("SELECT q.id
                                        FROM {question} q
                                        JOIN {question_versions} qv ON qv.questionid = q.id
                                        JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
                                       WHERE qbe.questioncategoryid = ? AND q.qtype = 'algebrapro'
                                    ORDER BY q.id", [$category->id]);
        $this->assertCount(3, $ids);
        $first = \question_bank::load_question($ids[0]);
        $this->assertSame(12, $first->numvariants);
        $this->assertSame('Kettenregel: Ableitung', $first->name);
        $first->start_attempt(new \question_attempt_step(), 1);
        [$fraction] = $first->grade_response($first->get_correct_response());
        $this->assertEqualsWithDelta(1.0, $fraction, 1e-9);
        $this->assertCount(1, $first->hints);

        $imported = array_filter($events, fn($e) => $e instanceof event\stack_xml_imported);
        $this->assertCount(1, $imported);
        $event = reset($imported);
        $this->assertSame(3, $event->other['imported']);
        $this->assertNotEmpty($event->get_description());
        // The link of the log opens the list for this category.
        $this->assertSame((string)$event->objectid, $event->get_url()->get_param('categoryid'));
    }

    public function test_import_bad_file(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $category = $this->getDataGenerator()->get_plugin_generator('core_question')->create_question_category();
        $this->expectException(\moodle_exception::class);
        stack_migrator::import_file('<quiz><question', $category);
    }

    public function test_standard_import_of_stack_question(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $xml = file_get_contents(__DIR__ . '/fixtures/stack_questions.xml');
        $parsed = class_exists(\core\xml_parser::class)
            ? (new \core\xml_parser())->parse($xml, 0) : xmlize($xml, 0);
        $importer = new \qformat_xml();
        $qo = \question_bank::get_qtype('algebrapro')->import_from_xml(
            $parsed['quiz']['#']['question'][0],
            null,
            $importer,
            'stack'
        );
        $this->assertSame('algebrapro', $qo->qtype);
        $this->assertStringContainsString('rand_with_step', $qo->randomvars);
        $this->assertStringContainsString('[[input:ans1]]', $qo->questiontext);
    }

    /**
     * A tolerance of a test may have a decimal comma, also in a file somebody wrote by hand.
     */
    public function test_tolerance_of_a_test_with_a_decimal_comma(): void {
        $q = \test_question_maker::make_question('algebrapro', 'twoparts');
        $prts = $q->prts;
        $prts[0]['nodes'][0] = ['test' => 'NumRelative', 'options' => '0,1'] + $prts[0]['nodes'][0];
        $q->prts = definition::decode_prts(json_encode($prts));
        $this->assertSame('0.1', $q->prts[0]['nodes'][0]['options']);
        $q->start_attempt(new \question_attempt_step(), 1);
        [$fraction] = $q->grade_response(['ans1' => '3,2', 'ans2' => '']);
        $this->assertEqualsWithDelta(0.5, $fraction, 1e-9);
        // The variable of a derivative is no number.
        $node = definition::normalise_prt(['name' => 'prt1', 'nodes' => [['test' => 'Diff', 'options' => 'x,1']]])['nodes'][0];
        $this->assertSame('x,1', $node['options']);
    }

    /**
     * Names and texts with special characters survive an export and an import.
     */
    public function test_xml_round_trip_with_special_characters(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $data = $this->create('twoparts');
        $feedback = '<p>p&lt;0.05 &amp; "A &amp; B" ]]&gt; \\(a < b\\) – ²</p>';
        $prts = json_decode($data->options->prts, true);
        $prts[0]['nodes'][0]['true']['feedback'] = $feedback;
        $prts[0]['nodes'][0]['description'] = 'if x<3 & y>"4"';
        $DB->set_field('qtype_algebrapro_options', 'prts', \qtype_algebrapro::encode_json($prts), ['questionid' => $data->id]);
        $DB->set_field('question', 'name', 'A & B', ['id' => $data->id]);
        \question_bank::notify_question_edited($data->id);
        $data = \question_bank::load_question_data($data->id);
        $xml = (new \qformat_xml())->writequestion($data);
        $parsed = class_exists(\core\xml_parser::class)
            ? (new \core\xml_parser())->parse($xml, 0) : xmlize($xml, 0);
        $imported = (new \qformat_xml())->try_importing_using_qtypes($parsed['question'], null, null, 'algebrapro');
        $this->assertSame('A & B', $imported->name);
        $this->assertSame($prts, json_decode($imported->prts, true));
    }
}
