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
 * Upgrade steps of the AlgebraPro question type.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the plugin.
 *
 * @param int $oldversion Version installed before this upgrade.
 * @return bool
 */
function xmldb_qtype_algebrapro_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026121400) {
        // A site may have an earlier, incompatible build of this component, with tables in another shape.
        // Keep such a table under another name, so that no data is lost, and create the table again.
        $xmldbfile = __DIR__ . '/install.xml';
        $xmldb = new xmldb_file($xmldbfile);
        $xmldb->loadXMLStructure();
        foreach ($xmldb->getStructure()->getTables() as $table) {
            $name = $table->getName();
            if (!$dbman->table_exists($name)) {
                $dbman->install_one_table_from_xmldb_file($xmldbfile, $name);
                continue;
            }
            $expected = array_map(fn($field) => $field->getName(), $table->getFields());
            $actual = array_keys($DB->get_columns($name, false));
            sort($expected);
            sort($actual);
            if ($expected === $actual) {
                continue;
            }
            $oldname = 'qtype_algebrapro_old' . substr($name, strlen('qtype_algebrapro_'), 7);
            if ($dbman->table_exists($oldname)) {
                $dbman->drop_table(new xmldb_table($oldname));
            }
            $dbman->rename_table(new xmldb_table($name), $oldname);
            $dbman->install_one_table_from_xmldb_file($xmldbfile, $name);
        }
        upgrade_plugin_savepoint(true, 2026121400, 'qtype', 'algebrapro');
    }

    if ($oldversion < 2026122601) {
        // Random values below 0.0001 were stored with too few digits.
        \qtype_algebrapro\local\stored_values::repair();
        // The editing form turned answer boxes with units into algebraic ones, which accept no units.
        \qtype_algebrapro\local\unit_boxes::repair();
        upgrade_plugin_savepoint(true, 2026122601, 'qtype', 'algebrapro');
    }

    return true;
}
