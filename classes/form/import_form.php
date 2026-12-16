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

namespace qtype_algebrapro\form;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Upload form for importing STACK questions from a Moodle XML file.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class import_form extends \moodleform {
    #[\Override]
    protected function definition(): void {
        $mform = $this->_form;
        $groups = $this->_customdata['categories'];

        $mform->addElement('hidden', 'action', 'import');
        $mform->setType('action', PARAM_ALPHA);

        $mform->addElement(
            'filepicker',
            'xmlfile',
            get_string('importfile', 'qtype_algebrapro'),
            null,
            ['accepted_types' => ['.xml'], 'maxbytes' => 0]
        );
        $mform->addRule('xmlfile', null, 'required', null, 'client');
        $mform->addHelpButton('xmlfile', 'importfile', 'qtype_algebrapro');

        $mform->addElement('selectgroups', 'categoryid', get_string('importcategory', 'qtype_algebrapro'), $groups);
        $mform->addRule('categoryid', null, 'required', null, 'client');
        $mform->setType('categoryid', PARAM_INT);
        $mform->addHelpButton('categoryid', 'importcategory', 'qtype_algebrapro');

        $this->add_action_buttons(true, get_string('importstack', 'qtype_algebrapro'));
    }

    #[\Override]
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $found = false;
        foreach ($this->_customdata['categories'] as $options) {
            $found = $found || isset($options[(int)($data['categoryid'] ?? 0)]);
        }
        if (!$found) {
            $errors['categoryid'] = get_string('required');
        }
        return $errors;
    }
}
