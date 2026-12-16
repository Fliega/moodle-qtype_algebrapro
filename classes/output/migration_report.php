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

namespace qtype_algebrapro\output;

use qtype_algebrapro\local\stress_tester;
use qtype_algebrapro\migrator\conversion;
use qtype_algebrapro\migrator\stack_migrator;

/**
 * Preview of one STACK question converted to AlgebraPro, with a stress test of the result.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class migration_report implements \renderable, \templatable {
    /**
     * Constructor.
     *
     * @param \stdClass $question The STACK question record.
     * @param conversion $conversion
     * @param bool $canduplicate Whether the user may create the copy.
     */
    public function __construct(
        /** @var \stdClass STACK question. */
        protected \stdClass $question,
        /** @var conversion Conversion. */
        protected conversion $conversion,
        /** @var bool Copy allowed. */
        protected bool $canduplicate,
    ) {
    }

    #[\Override]
    public function export_for_template(\renderer_base $output): array {
        $c = $this->conversion;
        $stress = null;
        if ($c->status !== stack_migrator::MANUAL) {
            $tester = new stress_tester(
                $c->questiontext,
                $c->randomvars,
                $c->variables,
                $c->inputs,
                $c->prts,
                (float)\qtype_algebrapro::default_options()->tolerance
            );
            $result = $tester->run(trim($c->randomvars) === '' ? 1 : min(50, $c->numvariants));
            $stress = [
                'passed' => $result['passed'],
                'checked' => $result['checked'],
                'allpassed' => $result['passed'] === $result['checked'] && !$result['timedout'],
                'failures' => array_slice($result['failures'], 0, 5),
                'ms' => format_float($result['ms'], 0),
            ];
        }
        $inputs = [];
        foreach ($c->inputs as $input) {
            $inputs[] = ['name' => $input['name'], 'type' => get_string('inputtype_' . $input['type'], 'qtype_algebrapro'),
                'model' => $input['model']];
        }
        $prts = [];
        foreach ($c->prts as $prt) {
            $nodes = [];
            foreach ($prt['nodes'] as $node) {
                $nodes[] = ['id' => $node['id'], 'test' => $node['test'], 'sans' => $node['sans'], 'tans' => $node['tans']];
            }
            $prts[] = ['name' => $prt['name'], 'weight' => format_float((float)$prt['weight'], 2, true, true),
                'nodes' => $nodes];
        }
        return [
            'id' => (int)$this->question->id,
            'name' => format_string($this->question->name, true, ['escape' => false]),
            'ready' => $c->status === stack_migrator::READY,
            'review' => $c->status === stack_migrator::REVIEW,
            'manual' => $c->status === stack_migrator::MANUAL,
            'issues' => array_map(fn($i) => ['text' => strip_tags($i)], $c->issues),
            'hasissues' => !empty($c->issues),
            'features' => array_map(fn($label) => ['label' => $label], $c->feature_labels()),
            'randomvars' => $c->randomvars,
            'variables' => $c->variables,
            'numvariants' => $c->numvariants,
            'inputs' => $inputs,
            'prts' => $prts,
            'questiontext' => html_to_text($c->questiontext, 0, false),
            'stress' => $stress,
            'canduplicate' => $this->canduplicate,
            'sesskey' => sesskey(),
            'actionurl' => (new \moodle_url('/question/type/algebrapro/migrate.php'))->out(false),
            'backurl' => (new \moodle_url('/question/type/algebrapro/migrate.php'))->out(false),
        ];
    }
}
