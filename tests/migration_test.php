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
use qtype_algebrapro\local\migration_list;
use qtype_algebrapro\migrator\maxima_translator;
use qtype_algebrapro\migrator\stack_migrator;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/questionlib.php');
require_once($CFG->dirroot . '/question/type/algebrapro/questiontype.php');

#[CoversClass(stack_migrator::class)]
#[CoversClass(migration_list::class)]
#[CoversClass(maxima_translator::class)]
#[CoversClass(output\migration_page::class)]
#[CoversClass(output\migration_report::class)]
/**
 * Tests for the STACK migration: the database path, the list and the copies.
 *
 * The STACK tables are created as temporary tables, so the tests run without qtype_stack.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_algebrapro\migrator\stack_migrator
 * @covers     \qtype_algebrapro\local\migration_list
 * @covers     \qtype_algebrapro\migrator\maxima_translator
 * @covers     \qtype_algebrapro\output\migration_page
 * @covers     \qtype_algebrapro\output\migration_report
 */
final class migration_test extends \advanced_testcase {
    /** @var \xmldb_table[] Temporary tables. */
    private array $tables = [];

    #[\Override]
    protected function tearDown(): void {
        global $DB;
        foreach ($this->tables as $table) {
            if ($DB->get_manager()->table_exists($table)) {
                $DB->get_manager()->drop_table($table);
            }
        }
        $this->tables = [];
        parent::tearDown();
    }

    /**
     * Create the STACK tables that the migrator reads.
     */
    private function create_stack_tables(): void {
        global $DB;
        $text = fn(\xmldb_table $t, string ...$names) => array_map(fn($n) => $t->add_field($n, XMLDB_TYPE_TEXT), $names);
        $char = fn(\xmldb_table $t, string ...$names) => array_map(fn($n) => $t->add_field($n, XMLDB_TYPE_CHAR, '255'), $names);
        $int = fn(\xmldb_table $t, string ...$names) => array_map(fn($n) => $t->add_field(
            $n,
            XMLDB_TYPE_INTEGER,
            '10',
            null,
            XMLDB_NOTNULL,
            null,
            '0'
        ), $names);

        $options = new \xmldb_table('qtype_stack_options');
        $options->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $int(
            $options,
            'questionid',
            'prtcorrectformat',
            'prtpartiallycorrectformat',
            'prtincorrectformat',
            'assumepositive',
            'assumereal'
        );
        $text($options, 'questionvariables', 'specificfeedback', 'prtcorrect', 'prtpartiallycorrect', 'prtincorrect');

        $inputs = new \xmldb_table('qtype_stack_inputs');
        $inputs->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $int($inputs, 'questionid', 'boxsize', 'forbidfloat', 'requirelowestterms');
        $char($inputs, 'name', 'type', 'tans', 'syntaxhint', 'forbidwords', 'allowwords');
        $text($inputs, 'options');

        $prts = new \xmldb_table('qtype_stack_prts');
        $prts->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $int($prts, 'questionid');
        $char($prts, 'name', 'firstnodename');
        $prts->add_field('value', XMLDB_TYPE_NUMBER, '12, 7', null, XMLDB_NOTNULL, null, '1');
        $text($prts, 'feedbackvariables');

        $nodes = new \xmldb_table('qtype_stack_prt_nodes');
        $nodes->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $int($nodes, 'questionid', 'quiet', 'truefeedbackformat', 'falsefeedbackformat');
        $char(
            $nodes,
            'prtname',
            'nodename',
            'description',
            'answertest',
            'sans',
            'tans',
            'testoptions',
            'truescoremode',
            'truescore',
            'truepenalty',
            'truenextnode',
            'trueanswernote',
            'falsescoremode',
            'falsescore',
            'falsepenalty',
            'falsenextnode',
            'falseanswernote'
        );
        $text($nodes, 'truefeedback', 'falsefeedback');

        foreach ([$options, $inputs, $prts, $nodes] as $table) {
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $DB->get_manager()->create_temp_table($table);
            $this->tables[] = $table;
        }
    }

    /**
     * Create a STACK question: a short-answer question turned into a STACK one, with its STACK rows.
     *
     * @param \stdClass $category
     * @param string $name
     * @param string $questionvariables
     * @param string $tans
     * @return int Question id.
     */
    private function create_stack_question(
        \stdClass $category,
        string $name,
        string $questionvariables,
        string $tans
    ): int {
        global $DB;
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $q = $generator->create_question('shortanswer', null, ['category' => $category->id, 'name' => $name,
            'questiontext' => ['text' => '<p>Differentiate \(x^3\).</p><p>[[input:ans1]] [[validation:ans1]]</p>',
                'format' => FORMAT_HTML]]);
        $DB->set_field('question', 'qtype', 'stack', ['id' => $q->id]);
        $DB->insert_record('qtype_stack_options', ['questionid' => $q->id, 'questionvariables' => $questionvariables,
            'specificfeedback' => '<p>[[feedback:prt1]]</p>', 'prtcorrect' => 'Richtig!', 'prtcorrectformat' => 1,
            'prtpartiallycorrect' => '', 'prtpartiallycorrectformat' => 1, 'prtincorrect' => '', 'prtincorrectformat' => 1,
            'assumepositive' => 0, 'assumereal' => 0]);
        $DB->insert_record('qtype_stack_inputs', ['questionid' => $q->id, 'name' => 'ans1', 'type' => 'algebraic',
            'tans' => $tans, 'boxsize' => 15, 'syntaxhint' => '', 'forbidwords' => '', 'allowwords' => '',
            'forbidfloat' => 1, 'requirelowestterms' => 0, 'options' => '']);
        $DB->insert_record('qtype_stack_prts', ['questionid' => $q->id, 'name' => 'prt1', 'value' => 1,
            'feedbackvariables' => '', 'firstnodename' => '0']);
        $DB->insert_record('qtype_stack_prt_nodes', ['questionid' => $q->id, 'prtname' => 'prt1', 'nodename' => '0',
            'description' => '', 'answertest' => 'AlgEquiv', 'sans' => 'ans1', 'tans' => $tans, 'testoptions' => '',
            'quiet' => 0, 'truescoremode' => '=', 'truescore' => '1', 'truepenalty' => '', 'truenextnode' => '-1',
            'trueanswernote' => 'prt1-1-T', 'truefeedback' => '', 'truefeedbackformat' => 1, 'falsescoremode' => '=',
            'falsescore' => '0', 'falsepenalty' => '', 'falsenextnode' => '-1', 'falseanswernote' => 'prt1-1-F',
            'falsefeedback' => '', 'falsefeedbackformat' => 1]);
        return (int)$q->id;
    }

    public function test_translator(): void {
        $tr = new maxima_translator();
        $this->assertSame("a:rand(5)+3;\nb:pi", $tr->translate("a:rand(5)+3;\nb:%pi"));
        $this->assertSame(
            "a = rand(5)+3\nb = pi\nf(x) := x^2\nm = matrix([1, 2], [3, 4])",
            $tr->to_assignments("a:rand(5)+3; b:pi\$\nf(x) := x^2;m:matrix([1, 2], [3, 4]);")
        );
        $this->assertStringContainsString('matmul(A, B)', $tr->translate('C:A.B'));
        $this->assertStringContainsString('[[1, 2], [3, 4]]', str_replace(',', ', ', str_replace(
            ', ',
            ',',
            $tr->translate('M:matrix([1,2],[3,4])')
        )));
        $tr->translate('s:desolve(diff(y(x),x)=y(x),y(x))');
        $this->assertContains('desolve', $tr->unsupported);
        $this->assertSame('{a}', $tr->translate_castext('{#a#}'));
    }

    public function test_without_stack_tables(): void {
        $this->resetAfterTest();
        $this->assertFalse(stack_migrator::stack_tables_exist());
        $this->assertSame([], stack_migrator::read_db([1, 2]));
    }

    public function test_list_and_duplicate(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->create_stack_tables();
        $category = $this->getDataGenerator()->get_plugin_generator('core_question')->create_question_category();
        $ready = $this->create_stack_question($category, 'Ableitung von x^3', 'p:x^3;', '3*x^2');
        $manual = $this->create_stack_question($category, 'Taylorreihe', 't:taylor(sin(x),x,0,3);', 't');

        $banks = migration_list::banks();
        $this->assertArrayHasKey((int)$category->contextid, $banks);
        $list = migration_list::rows((int)$category->contextid, 0, '', '');
        $this->assertCount(2, $list['rows']);
        $this->assertSame(1, $list['counts']['ready']);
        $this->assertSame(1, $list['counts']['manual']);
        $this->assertCount(1, migration_list::rows(0, 0, 'manual', '')['rows']);
        $this->assertCount(1, migration_list::rows(0, 0, '', 'Taylor')['rows']);

        // The list and the report render with their templates.
        $PAGE->set_url('/question/type/algebrapro/migrate.php');
        $renderer = $PAGE->get_renderer('core');
        $html = $renderer->render(new output\migration_page(['contextid' => 0, 'categoryid' => 0, 'status' => '',
            'search' => '', 'page' => 0], $list, $banks, [], true));
        $this->assertStringContainsString('Ableitung von x^3', $html);
        $this->assertStringContainsString(get_string('status_manual', 'qtype_algebrapro'), $html);
        $data = stack_migrator::read_db([$ready])[$ready];
        $conversion = stack_migrator::convert($data['stack'], (string)$data['question']->questiontext, '');
        $report = $renderer->render(new output\migration_report($data['question'], $conversion, true));
        $this->assertMatchesRegularExpression('~(\d+)/\1 ~', $report);

        $sink = $this->redirectEvents();
        $result = stack_migrator::duplicate($ready, migration_list::SUFFIX);
        $events = array_values(array_filter($sink->get_events(), fn($e) => $e instanceof event\stack_question_duplicated));
        $this->assertSame('ready', $result['status']);
        $copy = \question_bank::load_question($result['questionid']);
        $this->assertSame('algebrapro', $copy->qtype->name());
        $this->assertSame('Ableitung von x^3 (AlgebraPro)', $copy->name);
        $this->assertSame('stack', $DB->get_field('question', 'qtype', ['id' => $ready]));
        $copy->start_attempt(new \question_attempt_step(), 1);
        $this->assertEquals([1.0, \question_state::$gradedright], $copy->grade_response(['ans1' => '3x^2']));
        $this->assertCount(1, $events);
        $this->assertSame($ready, $events[0]->other['sourcequestionid']);
        $this->assertSame((int)$result['questionid'], (int)$events[0]->objectid);
        $this->assertNotEmpty($events[0]->get_description());

        // The copy is recognised on the list.
        $rows = migration_list::rows(0, 0, 'ready', '')['rows'];
        $this->assertTrue($rows[0]->migrated);
    }

    /**
     * A question with the longest possible name is recognised as copied too. Its issues and its name keep their signs.
     */
    public function test_long_name_and_signs(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->create_stack_tables();
        $category = $this->getDataGenerator()->get_plugin_generator('core_question')->create_question_category();
        $name = 'A & B, p < 0.05 ' . str_repeat('ä', 239);
        $id = $this->create_stack_question($category, $name, 'p:x^3;', '3*x^2');
        stack_migrator::duplicate($id, migration_list::SUFFIX);
        $rows = migration_list::rows(0, 0, '', 'p < 0.05')['rows'];
        $this->assertCount(1, $rows);
        $this->assertTrue($rows[0]->migrated);

        $rows[0]->conversion->issues = ['if a<b then c: no such function'];
        $PAGE->set_url('/question/type/algebrapro/migrate.php');
        $html = $PAGE->get_renderer('core')->render(new output\migration_page(['contextid' => 0, 'categoryid' => 0, 'status' => '',
            'search' => 'p < 0.05', 'page' => 0], ['rows' => $rows, 'truncated' => false, 'counts' => ['ready' => 0,
            'review' => 0, 'manual' => 1]], [], [], true));
        $this->assertStringContainsString('if a&lt;b then c: no such function', $html);
    }
}
