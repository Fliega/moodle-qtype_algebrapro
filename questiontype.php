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
 * AlgebraPro question type class.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/questionlib.php');
require_once($CFG->dirroot . '/question/type/questiontypebase.php');
require_once($CFG->dirroot . '/question/type/algebrapro/question.php');

use qtype_algebrapro\local\definition;
use qtype_algebrapro\migrator\stack_migrator;

/**
 * The AlgebraPro question type: storage, import and export.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_algebrapro extends question_type {
    /** @var string Options table. */
    public const TABLE = 'qtype_algebrapro_options';

    /** @var string[] Plain option fields stored in the options table and in XML. */
    public const FIELDS = ['randomvars', 'variables', 'inputs', 'prts', 'tolerance', 'allowdecimalcomma', 'showkeypad',
        'numvariants'];

    /**
     * Default option values, from the plugin settings.
     *
     * @return stdClass
     */
    public static function default_options(): stdClass {
        $config = get_config('qtype_algebrapro');
        return (object)[
            'randomvars' => '',
            'variables' => 'x',
            'inputs' => '[]',
            'prts' => '[]',
            'tolerance' => isset($config->tolerance) ? (float)$config->tolerance : 0.00001,
            'allowdecimalcomma' => isset($config->allowdecimalcomma) ? (int)$config->allowdecimalcomma : 1,
            'showkeypad' => isset($config->showkeypad) ? (int)$config->showkeypad : 1,
            'numvariants' => isset($config->numvariants) ? (int)$config->numvariants : 50,
            'correctfeedback' => '',
            'correctfeedbackformat' => FORMAT_HTML,
            'partiallycorrectfeedback' => '',
            'partiallycorrectfeedbackformat' => FORMAT_HTML,
            'incorrectfeedback' => '',
            'incorrectfeedbackformat' => FORMAT_HTML,
            'shownumcorrect' => 0,
        ];
    }

    #[\Override]
    public function get_question_options($question) {
        global $DB;
        parent::get_question_options($question);
        $options = $DB->get_record(self::TABLE, ['questionid' => $question->id]);
        if (!$options) {
            // Saved by an incompatible earlier build (see db/upgrade.php): show a notice instead of failing.
            $options = self::default_options();
            $options->broken = 1;
        }
        $question->options = $options;
        return true;
    }

    #[\Override]
    public function save_question_options($formdata) {
        global $DB;
        $context = $formdata->context;
        $options = $DB->get_record(self::TABLE, ['questionid' => $formdata->id]);
        $isnew = !$options;
        if ($isnew) {
            $options = new stdClass();
            $options->questionid = $formdata->id;
        }
        $defaults = self::default_options();
        foreach (self::FIELDS as $field) {
            $options->$field = $formdata->$field ?? $defaults->$field;
        }
        $options->inputs = self::encode_json($this->inputs_from_formdata($formdata));
        $options->prts = self::encode_json(definition::decode_prts(is_string($formdata->prts ?? null)
            ? $formdata->prts : json_encode($formdata->prts ?? [])));
        $options->randomvars = trim((string)$options->randomvars);
        $options->variables = trim((string)$options->variables) === '' ? 'x' : trim((string)$options->variables);
        $options->tolerance = \qtype_algebrapro\local\tolerance::parse((string)$options->tolerance) ?? $defaults->tolerance;
        $options->allowdecimalcomma = empty($options->allowdecimalcomma) ? 0 : 1;
        $options->showkeypad = empty($options->showkeypad) ? 0 : 1;
        $options->numvariants = max(1, min(1000, (int)$options->numvariants));

        foreach (['correctfeedback', 'partiallycorrectfeedback', 'incorrectfeedback'] as $field) {
            if (!isset($formdata->$field)) {
                $formdata->$field = ['text' => '', 'format' => FORMAT_HTML];
            }
        }
        $options = $this->save_combined_feedback_helper($options, $formdata, $context, true);
        $options->shownumcorrect = empty($options->shownumcorrect) ? 0 : 1;
        if ($isnew) {
            $DB->insert_record(self::TABLE, $options);
        } else {
            $DB->update_record(self::TABLE, $options);
        }
        $this->save_hints($formdata, true);
        return true;
    }

    /**
     * JSON for storage: readable, stable and with unescaped slashes and unicode.
     *
     * @param mixed $value
     * @return string
     */
    public static function encode_json($value): string {
        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * Inputs from form data: either the repeated form fields or a JSON string.
     *
     * @param stdClass $formdata
     * @return array[]
     */
    public function inputs_from_formdata(stdClass $formdata): array {
        if (isset($formdata->inputname) && is_array($formdata->inputname)) {
            $inputs = [];
            foreach ($formdata->inputname as $i => $name) {
                $name = trim((string)$name);
                $model = trim((string)($formdata->inputmodel[$i] ?? ''));
                if ($name === '' && $model === '') {
                    continue;
                }
                $inputs[] = definition::normalise_input([
                    'name' => $name,
                    'type' => $formdata->inputtype[$i] ?? 'algebraic',
                    'model' => $model,
                    'size' => $formdata->inputsize[$i] ?? 20,
                    'hint' => $formdata->inputhint[$i] ?? '',
                ]);
            }
            return $inputs;
        }
        if (isset($formdata->inputs) && is_array($formdata->inputs)) {
            return array_map(fn($i) => definition::normalise_input((array)$i), array_values($formdata->inputs));
        }
        return definition::decode_inputs((string)($formdata->inputs ?? '[]'));
    }

    #[\Override]
    protected function make_hint($hint) {
        return question_hint_with_parts::load_from_record($hint);
    }

    #[\Override]
    protected function initialise_question_instance(question_definition $question, $questiondata) {
        parent::initialise_question_instance($question, $questiondata);
        $options = $questiondata->options;
        $question->randomvars = (string)$options->randomvars;
        $question->variables = (string)$options->variables;
        $question->inputs = definition::decode_inputs($options->inputs);
        $question->prts = definition::decode_prts($options->prts);
        $question->tolerance = (float)$options->tolerance;
        $question->allowdecimalcomma = (bool)$options->allowdecimalcomma;
        $question->showkeypad = (bool)$options->showkeypad;
        $question->numvariants = (int)$options->numvariants;
        $question->broken = !empty($options->broken);
        $this->initialise_combined_feedback($question, $questiondata, true);
    }

    #[\Override]
    public function delete_question($questionid, $contextid) {
        global $DB;
        $DB->delete_records(self::TABLE, ['questionid' => $questionid]);
        parent::delete_question($questionid, $contextid);
    }

    #[\Override]
    public function move_files($questionid, $oldcontextid, $newcontextid) {
        parent::move_files($questionid, $oldcontextid, $newcontextid);
        $this->move_files_in_combined_feedback($questionid, $oldcontextid, $newcontextid);
        $this->move_files_in_hints($questionid, $oldcontextid, $newcontextid);
    }

    #[\Override]
    protected function delete_files($questionid, $contextid) {
        parent::delete_files($questionid, $contextid);
        $this->delete_files_in_combined_feedback($questionid, $contextid);
        $this->delete_files_in_hints($questionid, $contextid);
    }

    #[\Override]
    public function get_random_guess_score($questiondata) {
        return 0;
    }

    #[\Override]
    public function get_possible_responses($questiondata) {
        // Each response tree is analysed separately; its classes are the paths through its nodes.
        $parts = [];
        foreach (definition::decode_prts($questiondata->options->prts) as $prt) {
            $parts[$prt['name']] = [];
            foreach (definition::prt_classes($prt) as $class => $fraction) {
                $parts[$prt['name']][$class] = new question_possible_response((string)$class, $fraction);
            }
            $parts[$prt['name']][''] = question_possible_response::no_response();
        }
        return $parts;
    }

    #[\Override]
    public function save_defaults_for_new_questions(stdClass $fromform): void {
        parent::save_defaults_for_new_questions($fromform);
        foreach (['variables', 'tolerance', 'allowdecimalcomma', 'showkeypad', 'numvariants'] as $field) {
            if (isset($fromform->$field)) {
                $this->set_default_value($field, $fromform->$field);
            }
        }
    }

    #[\Override]
    public function import_from_xml($data, $question, qformat_xml $format, $extra = null) {
        $type = $data['@']['type'] ?? '';
        if ($type === 'stack') {
            // Only reached when qtype_stack is not installed, or when no other plugin took the question.
            return stack_migrator::from_xml_data($data, $format);
        }
        if ($type !== $this->name()) {
            return false;
        }
        $qo = $format->import_headers($data);
        $qo->qtype = $this->name();
        $defaults = self::default_options();
        foreach (self::FIELDS as $field) {
            $path = in_array($field, ['randomvars', 'inputs', 'prts'], true)
                ? ['#', $field, 0, '#', 'text', 0, '#'] : ['#', $field, 0, '#'];
            $qo->$field = $format->getpath($data, $path, $defaults->$field, true);
        }
        $format->import_combined_feedback($qo, $data, true);
        $format->import_hints($qo, $data, true, false, $format->get_format($qo->questiontextformat));
        return $qo;
    }

    #[\Override]
    public function export_to_xml($question, qformat_xml $format, $extra = null) {
        $out = '';
        foreach (self::FIELDS as $field) {
            $value = (string)$question->options->$field;
            if (in_array($field, ['randomvars', 'inputs', 'prts'], true)) {
                $out .= "    <{$field}>\n" . $format->writetext($value, 3) . "    </{$field}>\n";
            } else {
                $out .= "    <{$field}>" . $format->xml_escape($value) . "</{$field}>\n";
            }
        }
        $out .= $format->write_combined_feedback($question->options, $question->id, $question->contextid);
        return $out;
    }
}
