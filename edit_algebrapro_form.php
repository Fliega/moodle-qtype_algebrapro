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
 * Editing form for AlgebraPro questions.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/type/edit_question_form.php');

use qtype_algebrapro\local\definition;
use qtype_algebrapro\local\templates;
use qtype_algebrapro\local\tolerance;

/**
 * AlgebraPro editing form: starter templates, random variables with a variant simulator,
 * inputs, a visual response tree builder and a stress test.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_algebrapro_edit_form extends question_edit_form {
    /** @var int Number of input rows shown for a new question. */
    private const NEWINPUTS = 1;

    #[\Override]
    protected function definition_inner($mform) {
        global $PAGE, $OUTPUT;

        // Starter templates, applied in the browser.
        $isnew = empty($this->question->id);
        $templates = [];
        $menu = ['' => get_string('templatenone', 'qtype_algebrapro')];
        foreach (templates::get_all() as $key => $template) {
            $menu[$key] = $template['name'];
            $templates[$key] = $template;
        }
        $mform->insertElementBefore($mform->createElement(
            'select',
            'starttemplate',
            get_string('templates', 'qtype_algebrapro'),
            $menu
        ), 'name');
        $mform->addHelpButton('starttemplate', 'templates', 'qtype_algebrapro');
        if (!$isnew) {
            $mform->hardFreeze('starttemplate');
        }

        // Variables.
        $mform->addElement('header', 'variablesheader', get_string('variablesheader', 'qtype_algebrapro'));
        $mform->setExpanded('variablesheader');
        $mform->addElement(
            'textarea',
            'randomvars',
            get_string('randomvars', 'qtype_algebrapro'),
            ['rows' => 6, 'cols' => 70, 'spellcheck' => 'false']
        );
        $mform->setType('randomvars', PARAM_RAW);
        $mform->addHelpButton('randomvars', 'randomvars', 'qtype_algebrapro');

        $mform->addElement('text', 'variables', get_string('variables', 'qtype_algebrapro'), ['size' => 30]);
        $mform->setType('variables', PARAM_RAW_TRIMMED);
        $mform->setDefault('variables', $this->get_default_value('variables', 'x'));
        $mform->addHelpButton('variables', 'variables', 'qtype_algebrapro');

        $mform->addElement('text', 'numvariants', get_string('numvariants', 'qtype_algebrapro'), ['size' => 5]);
        $mform->setType('numvariants', PARAM_INT);
        $mform->setDefault('numvariants', $this->get_default_value(
            'numvariants',
            (int)(get_config('qtype_algebrapro', 'numvariants') ?: 50)
        ));
        $mform->addHelpButton('numvariants', 'numvariants', 'qtype_algebrapro');

        $mform->addElement(
            'static',
            'simulator',
            get_string('simulator', 'qtype_algebrapro'),
            $OUTPUT->render_from_template('qtype_algebrapro/simulator', [])
        );
        $mform->addHelpButton('simulator', 'simulator', 'qtype_algebrapro');

        // Inputs.
        $mform->addElement('header', 'inputsheader', get_string('inputsheader', 'qtype_algebrapro'));
        $mform->setExpanded('inputsheader');
        $mform->addElement('static', 'inputsintro', '', get_string('inputsintro', 'qtype_algebrapro'));
        $count = max(self::NEWINPUTS, count(definition::decode_inputs($this->question->options->inputs ?? '[]')));
        $types = [];
        foreach (definition::INPUTTYPES as $type) {
            $types[$type] = get_string('inputtype_' . $type, 'qtype_algebrapro');
        }
        $group = [
            $mform->createElement(
                'text',
                'inputname',
                get_string('inputname', 'qtype_algebrapro'),
                ['size' => 8, 'placeholder' => 'ans1', 'aria-label' => get_string('inputname', 'qtype_algebrapro')]
            ),
            $mform->createElement('select', 'inputtype', get_string('inputtype', 'qtype_algebrapro'), $types),
            $mform->createElement(
                'text',
                'inputmodel',
                get_string('inputmodel', 'qtype_algebrapro'),
                ['size' => 28,
                    'placeholder' => get_string('inputmodel', 'qtype_algebrapro'),
                'aria-label' => get_string(
                    'inputmodel',
                    'qtype_algebrapro'
                )]
            ),
            $mform->createElement(
                'text',
                'inputsize',
                get_string('inputsize', 'qtype_algebrapro'),
                ['size' => 3, 'aria-label' => get_string('inputsize', 'qtype_algebrapro')]
            ),
        ];
        $repeated = [$mform->createElement(
            'group',
            'inputgroup',
            get_string('inputno', 'qtype_algebrapro', '{no}'),
            $group,
            null,
            false
        ), $mform->createElement('hidden', 'inputhint', '')];
        $repeatoptions = [
            'inputname' => ['type' => PARAM_ALPHANUMEXT],
            'inputtype' => ['type' => PARAM_ALPHA, 'default' => 'algebraic'],
            'inputmodel' => ['type' => PARAM_RAW_TRIMMED],
            'inputsize' => ['type' => PARAM_INT, 'default' => 20],
            'inputhint' => ['type' => PARAM_RAW_TRIMMED],
            'inputgroup' => ['helpbutton' => ['inputgroup', 'qtype_algebrapro']],
        ];
        $this->repeat_elements(
            $repeated,
            $count,
            $repeatoptions,
            'noinputs',
            'addinputs',
            1,
            get_string('addinput', 'qtype_algebrapro'),
            true
        );

        // Response trees.
        $mform->addElement('header', 'prtsheader', get_string('prtsheader', 'qtype_algebrapro'));
        $mform->setExpanded('prtsheader');
        $mform->addElement(
            'textarea',
            'prts',
            get_string('prts', 'qtype_algebrapro'),
            ['rows' => 12, 'cols' => 70, 'spellcheck' => 'false']
        );
        $mform->setType('prts', PARAM_RAW);
        $mform->addHelpButton('prts', 'prts', 'qtype_algebrapro');

        // Marking options.
        $mform->addElement('header', 'markingheader', get_string('markingheader', 'qtype_algebrapro'));
        $mform->addElement('text', 'tolerance', get_string('tolerance', 'qtype_algebrapro'), ['size' => 10]);
        // Plain text, checked in validation(): PARAM_FLOAT would show small values as "1.0E-5".
        $mform->setType('tolerance', PARAM_RAW_TRIMMED);
        $mform->setDefault('tolerance', $this->get_default_value(
            'tolerance',
            tolerance::format(tolerance::parse((string)get_config('qtype_algebrapro', 'tolerance')) ?? tolerance::DEFAULT)
        ));
        $mform->addHelpButton('tolerance', 'tolerance', 'qtype_algebrapro');
        $mform->addElement('selectyesno', 'allowdecimalcomma', get_string('allowdecimalcomma', 'qtype_algebrapro'));
        $mform->setDefault('allowdecimalcomma', $this->get_default_value(
            'allowdecimalcomma',
            (int)get_config('qtype_algebrapro', 'allowdecimalcomma')
        ));
        $mform->addHelpButton('allowdecimalcomma', 'allowdecimalcomma', 'qtype_algebrapro');
        $mform->addElement('selectyesno', 'showkeypad', get_string('showkeypad', 'qtype_algebrapro'));
        $mform->setDefault('showkeypad', $this->get_default_value(
            'showkeypad',
            (int)get_config('qtype_algebrapro', 'showkeypad')
        ));
        $mform->addHelpButton('showkeypad', 'showkeypad', 'qtype_algebrapro');

        // Pre-exam stress test.
        $mform->addElement('header', 'testingheader', get_string('testingheader', 'qtype_algebrapro'));
        $mform->setExpanded('testingheader');
        $mform->addElement(
            'static',
            'stresstest',
            get_string('stresstest', 'qtype_algebrapro'),
            $OUTPUT->render_from_template('qtype_algebrapro/stress_test', [])
        );
        $mform->addHelpButton('stresstest', 'stresstest', 'qtype_algebrapro');

        $this->add_combined_feedback_fields(true);
        $this->add_interactive_settings(true, true);

        // Configuration for the authoring JavaScript goes into a data attribute: js_call_amd arguments must stay small.
        $config = [
            'contextid' => (int)$this->context->id,
            'templates' => $templates,
            'tests' => \qtype_algebrapro\cas\answer_tests::TESTS,
            'optiontests' => \qtype_algebrapro\cas\answer_tests::OPTIONTESTS,
        ];
        $mform->addElement('html', html_writer::div('', 'qap-authoring-config d-none', [
            'data-qap-config' => json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]));
        $PAGE->requires->js_call_amd('qtype_algebrapro/authoring', 'init');
    }

    #[\Override]
    protected function data_preprocessing($question) {
        $question = parent::data_preprocessing($question);
        $question = $this->data_preprocessing_combined_feedback($question, true);
        $question = $this->data_preprocessing_hints($question, true, true);
        if (empty($question->options)) {
            $question->prts = qtype_algebrapro::encode_json([[
                'name' => 'prt1', 'weight' => 1, 'feedbackvars' => '', 'first' => 1,
                'nodes' => [definition::normalise_node(['id' => 1, 'sans' => 'ans1', 'tans' => ''], 'prt1', 1)],
            ]]);
            $question->inputname = ['ans1'];
            if (is_array($question->questiontext ?? null) && trim((string)$question->questiontext['text']) === '') {
                $question->questiontext['text'] = '<p>[[input:ans1]] [[validation:ans1]]</p>';
            }
            return $question;
        }
        $options = $question->options;
        foreach (['randomvars', 'variables', 'tolerance', 'allowdecimalcomma', 'showkeypad', 'numvariants'] as $field) {
            $question->$field = $options->$field;
        }
        $question->tolerance = tolerance::format((float)$options->tolerance);
        $question->prts = json_encode(
            definition::decode_prts($options->prts),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION
        );
        foreach (definition::decode_inputs($options->inputs) as $i => $input) {
            // The defaults of the repeated rows are stored as "inputtype[0]", which would win over the values set here.
            unset($this->_form->_defaultValues["inputtype[$i]"], $this->_form->_defaultValues["inputsize[$i]"]);
            $question->inputname[$i] = $input['name'];
            $question->inputtype[$i] = $input['type'];
            $question->inputmodel[$i] = $input['model'];
            $question->inputsize[$i] = $input['size'];
            // The syntax hint of an imported question has no field of its own, but must not get lost.
            $question->inputhint[$i] = $input['hint'];
        }
        return $question;
    }

    #[\Override]
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $qtype = new qtype_algebrapro();
        $inputs = $qtype->inputs_from_formdata((object)$data);
        $prts = json_decode((string)($data['prts'] ?? ''), true);
        if (!is_array($prts)) {
            $errors['prts'] = get_string('vd_badjson', 'qtype_algebrapro');
            $prts = [];
        }
        $prts = array_map(fn($p) => definition::normalise_prt((array)$p), array_values($prts));
        $result = definition::validate(
            (string)($data['questiontext']['text'] ?? ''),
            (string)($data['randomvars'] ?? ''),
            (string)($data['variables'] ?? ''),
            $inputs,
            $prts,
            (int)($data['numvariants'] ?? 50)
        );

        // Errors that belong to one input row are shown on that row.
        foreach (($data['inputname'] ?? []) as $i => $name) {
            $name = trim((string)$name);
            $model = trim((string)($data['inputmodel'][$i] ?? ''));
            if ($name === '' && $model === '') {
                continue;
            }
            if (!preg_match(definition::NAMEPATTERN, $name)) {
                $errors["inputgroup[$i]"] = get_string('vd_badinputname', 'qtype_algebrapro', s($name));
            } else if ($model === '') {
                $errors["inputgroup[$i]"] = get_string('vd_nomodel', 'qtype_algebrapro', s($name));
            }
        }
        $map = ['questiontext' => 'questiontext', 'randomvars' => 'randomvars', 'variables' => 'variables',
            'prts' => 'prts', 'numvariants' => 'numvariants', 'inputs' => 'inputgroup[0]'];
        foreach ($result as $field => $message) {
            $element = $map[$field] ?? $field;
            if (!isset($errors[$element])) {
                $errors[$element] = $message;
            }
        }
        if (isset($data['tolerance']) && tolerance::parse((string)$data['tolerance']) === null) {
            $errors['tolerance'] = get_string('vd_tolerance', 'qtype_algebrapro');
        }
        return $errors;
    }

    #[\Override]
    public function qtype() {
        return 'algebrapro';
    }
}
