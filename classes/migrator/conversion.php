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

namespace qtype_algebrapro\migrator;

/**
 * Result of converting one STACK question.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class conversion {
    /** @var string Compatibility: ready, review or manual. */
    public $status = stack_migrator::READY;
    /** @var bool Something was approximated. */
    public $review = false;
    /** @var bool Something could not be converted. */
    public $manual = false;
    /** @var string[] Messages for the teacher. */
    public $issues = [];
    /** @var array Features found, for display (name => label; PRT => node count). */
    public $features = [];
    /** @var string Translated question text. */
    public $questiontext = '';
    /** @var string Translated general feedback. */
    public $generalfeedback = '';
    /** @var string Random variables. */
    public $randomvars = '';
    /** @var string Student variables. */
    public $variables = 'x';
    /** @var array[] Inputs. */
    public $inputs = [];
    /** @var array[] Response trees. */
    public $prts = [];
    /** @var int Number of variants. */
    public $numvariants = 50;
    /** @var array Combined feedback: field => ['text' => ..., 'format' => ...]. */
    public $combined = [];

    /**
     * AlgebraPro option fields as they are saved.
     *
     * @return array
     */
    public function options(): array {
        global $CFG;
        require_once($CFG->dirroot . '/question/type/algebrapro/questiontype.php');
        $defaults = \qtype_algebrapro::default_options();
        return [
            'randomvars' => $this->randomvars,
            'variables' => $this->variables,
            'inputs' => \qtype_algebrapro::encode_json($this->inputs),
            'prts' => \qtype_algebrapro::encode_json($this->prts),
            'tolerance' => $defaults->tolerance,
            'allowdecimalcomma' => $defaults->allowdecimalcomma,
            'showkeypad' => $defaults->showkeypad,
            'numvariants' => $this->numvariants,
        ];
    }

    /**
     * Feature labels for display, such as "PRT (3 nodes)".
     *
     * @return string[]
     */
    public function feature_labels(): array {
        $out = [];
        foreach ($this->features as $key => $value) {
            $out[] = $key === 'PRT' ? get_string('prtnodes', 'qtype_algebrapro', $value) : (string)$value;
        }
        return $out;
    }
}
