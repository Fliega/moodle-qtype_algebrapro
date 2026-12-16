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
 * Backup of AlgebraPro questions.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Adds the AlgebraPro options to question backups.
 *
 * The question type keeps no data of its own about attempts: random variable values and
 * responses are question attempt step data, which core backs up with the attempts.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_qtype_algebrapro_plugin extends backup_qtype_plugin {
    /** @var string[] Fields of the options table, except id and questionid. */
    public const FIELDS = ['randomvars', 'variables', 'inputs', 'prts', 'tolerance', 'allowdecimalcomma', 'showkeypad',
        'numvariants', 'correctfeedback', 'correctfeedbackformat', 'partiallycorrectfeedback',
        'partiallycorrectfeedbackformat', 'incorrectfeedback', 'incorrectfeedbackformat', 'shownumcorrect'];

    /**
     * Structure of the question plugin element.
     *
     * @return backup_plugin_element
     */
    protected function define_question_plugin_structure() {
        $plugin = $this->get_plugin_element(null, '../../qtype', 'algebrapro');
        $pluginwrapper = new backup_nested_element($this->get_recommended_name());
        $plugin->add_child($pluginwrapper);

        $options = new backup_nested_element('algebrapro', ['id'], self::FIELDS);
        $pluginwrapper->add_child($options);
        $options->set_source_table('qtype_algebrapro_options', ['questionid' => backup::VAR_PARENTID]);

        return $plugin;
    }
}
