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
require_once($CFG->libdir . '/upgradelib.php');
require_once($CFG->dirroot . '/question/type/algebrapro/db/upgrade.php');

#[CoversClass(event\migration_page_viewed::class)]
#[CoversClass(event\stack_question_duplicated::class)]
#[CoversClass(event\stack_xml_imported::class)]
#[CoversClass(local\unit_boxes::class)]
/**
 * Tests for the database schema, upgrade and events.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_algebrapro\event\migration_page_viewed
 * @covers     \qtype_algebrapro\event\stack_question_duplicated
 * @covers     \qtype_algebrapro\event\stack_xml_imported
 * @covers     \qtype_algebrapro\local\unit_boxes
 */
final class plugin_test extends \advanced_testcase {
    public function test_installed_columns_match_install_xml(): void {
        global $CFG, $DB;
        $xmldb = new \xmldb_file($CFG->dirroot . '/question/type/algebrapro/db/install.xml');
        $xmldb->loadXMLStructure();
        foreach ($xmldb->getStructure()->getTables() as $table) {
            $expected = array_map(fn($f) => $f->getName(), $table->getFields());
            $actual = array_keys($DB->get_columns($table->getName(), false));
            sort($expected);
            sort($actual);
            $this->assertSame($expected, $actual, $table->getName());
            $this->assertLessThanOrEqual(28, strlen($table->getName()));
        }
    }

    public function test_upgrade_keeps_incompatible_table(): void {
        global $DB;
        $this->resetAfterTest();
        $dbman = $DB->get_manager();
        // Simulate an earlier build with another shape: drop a column.
        $table = new \xmldb_table('qtype_algebrapro_options');
        $dbman->drop_field($table, new \xmldb_field('numvariants'));
        // Pretend the old build had an earlier version, as on a real site.
        set_config('version', 2026010100, 'qtype_algebrapro');
        $this->assertTrue(xmldb_qtype_algebrapro_upgrade(2026010100));
        $this->assertTrue($dbman->table_exists('qtype_algebrapro_oldoptions'));
        $this->assertTrue($dbman->field_exists($table, 'numvariants'));
        $dbman->drop_table(new \xmldb_table('qtype_algebrapro_oldoptions'));
    }

    /**
     * Answer boxes that lost the type "units" in the editing form get it back, all others stay.
     */
    public function test_upgrade_repairs_unit_boxes(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        $cases = [
            // Type, model answer, test, student variables, expected type.
            ['algebraic', '9.81 m/s^2', 'Units', 'x', 'units'],
            ['algebraic', '{a} km', 'UnitsStrict', 'x', 'units'],
            ['algebraic', '3*m', 'Units', 'm', 'algebraic'],
            ['algebraic', '9.81 m/s^2', 'AlgEquiv', 'x', 'algebraic'],
            ['numeric', '9.81', 'Units', 'x', 'numeric'],
        ];
        $ids = [];
        foreach ($cases as [$type, $model, $test, $variables, $expected]) {
            $id = $generator->create_question('algebrapro', 'derivative', ['category' => $category->id])->id;
            $options = $DB->get_record('qtype_algebrapro_options', ['questionid' => $id]);
            $inputs = json_decode($options->inputs, true);
            $inputs[0] = ['type' => $type, 'model' => $model] + $inputs[0];
            $options->inputs = json_encode($inputs);
            $options->prts = str_replace('AlgEquiv', $test, $options->prts);
            $options->variables = $variables;
            $options->randomvars = 'a = 5';
            $DB->update_record('qtype_algebrapro_options', $options);
            $ids[$id] = $expected;
        }
        $this->assertSame(2, local\unit_boxes::repair());
        foreach ($ids as $id => $expected) {
            $inputs = json_decode($DB->get_field('qtype_algebrapro_options', 'inputs', ['questionid' => $id]), true);
            $this->assertSame($expected, $inputs[0]['type']);
        }
        $this->assertSame(0, local\unit_boxes::repair());
    }

    public function test_events(): void {
        $this->resetAfterTest();
        $context = \context_system::instance();
        $event = event\migration_page_viewed::create(['context' => $context]);
        $sink = $this->redirectEvents();
        $event->trigger();
        $this->assertCount(1, $sink->get_events());
        $this->assertNotEmpty($event->get_name());
        $this->assertNotEmpty($event->get_description());
        $this->assertInstanceOf(\moodle_url::class, $event->get_url());

        $event = event\stack_question_duplicated::create(['objectid' => 5, 'context' => $context,
            'other' => ['sourcequestionid' => 4, 'status' => 'ready']]);
        $this->assertStringContainsString('4', $event->get_description());
        $this->expectException(\coding_exception::class);
        event\stack_xml_imported::create(['objectid' => 1, 'context' => $context, 'other' => []]);
    }
}
