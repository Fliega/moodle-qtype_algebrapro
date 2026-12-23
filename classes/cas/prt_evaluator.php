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

declare(strict_types=1);

namespace qtype_algebrapro\cas;

/**
 * Walks a potential response tree (PRT) and computes score, feedback and answer notes.
 *
 * A PRT is a list of nodes. Each node runs one answer test and follows its true or
 * false branch: the branch changes the score (= sets, + adds, - subtracts), adds
 * feedback and names the next node (or -1 to stop). Student inputs are variables in
 * the node expressions, so a later part can be marked against an earlier answer
 * ({ans1} or ans1), which gives follow-through marking.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class prt_evaluator {
    /**
     * Evaluate a PRT.
     *
     * @param array $prt Normalised PRT definition (see {@see \qtype_algebrapro\local\definition::normalise_prt()}).
     * @param environment $env Environment with the random variables.
     * @param array $inputs name => ['node' => node|null, 'raw' => string].
     * @param float $tolerance
     * @return prt_result
     */
    public static function evaluate(array $prt, environment $env, array $inputs, float $tolerance): prt_result {
        $env = clone $env;
        foreach ($inputs as $name => $input) {
            if ($input['node'] !== null) {
                $env->set($name, $input['node']);
            }
        }
        $result = new prt_result($prt['name']);
        if (trim($prt['feedbackvars'] ?? '') !== '') {
            try {
                budget::run(fn() => random_variables::evaluate($prt['feedbackvars'], $env, null, []));
            } catch (cas_exception $e) {
                $result->error = $e->get_text();
                $result->notes[] = $prt['name'] . '-feedbackvars-error';
                return $result;
            }
        }
        $result->env = $env;

        $nodes = [];
        foreach ($prt['nodes'] as $node) {
            $nodes[(int)$node['id']] = $node;
        }
        $score = 0.0;
        $current = (int)$prt['first'];
        $visited = [];
        while ($current !== -1 && isset($nodes[$current]) && !isset($visited[$current])) {
            $visited[$current] = true;
            $node = $nodes[$current];
            $test = self::run_node($node, $env, $inputs, $tolerance);
            if ($test->error) {
                $result->error = get_string('prt_nodeerror', 'qtype_algebrapro', [
                    'node' => $current,
                    'test' => (string)$node['test'],
                    'sans' => trim((string)$node['sans']),
                    'tans' => trim((string)$node['tans']),
                    'reason' => $test->errortext ?? $test->note,
                ]);
            }
            $branch = $node[$test->result ? 'true' : 'false'];
            $value = (float)$branch['score'];
            switch ($branch['mode']) {
                case '+':
                    $score += $value;
                    break;
                case '-':
                    $score -= $value;
                    break;
                default:
                    $score = $value;
            }
            if (empty($node['quiet'])) {
                $auto = $test->feedback_text();
                if ($auto !== '') {
                    $result->feedback[] = $auto;
                }
            }
            if (trim((string)$branch['feedback']) !== '') {
                $result->feedback[] = (string)$branch['feedback'];
            }
            $result->notes[] = $branch['note'] !== '' ? $branch['note'] : $prt['name'] . '-' . $current .
                ($test->result ? '-T' : '-F');
            $result->testnotes[] = $test->note;
            $current = (int)$branch['next'];
        }
        $result->score = max(0.0, min(1.0, $score));
        return $result;
    }

    /**
     * Run the answer test of one node.
     *
     * @param array $node
     * @param environment $env
     * @param array $inputs
     * @param float $tolerance
     * @return answer_test_result
     */
    private static function run_node(array $node, environment $env, array $inputs, float $tolerance): answer_test_result {
        $test = $node['test'];
        $sanstext = trim((string)$node['sans']);
        $tanstext = trim((string)$node['tans']);
        $bare = trim($sanstext, '{} ');
        $sansraw = isset($inputs[$bare]) ? $inputs[$bare]['raw'] : $sanstext;
        $sans = null;
        $tans = null;
        $field = 'sans';
        try {
            if (!in_array($test, answer_tests::RAWTESTS, true) || isset($inputs[$bare])) {
                $sans = isset($inputs[$bare]) ? $inputs[$bare]['node'] : $env->evaluate($sanstext);
            }
            $field = 'tans';
            if (!in_array($test, ['Units', 'UnitsStrict', 'String', 'StringSloppy'], true)) {
                $tans = $env->evaluate($tanstext);
            }
        } catch (cas_exception $e) {
            $text = get_string('prt_fielderror_' . $field, 'qtype_algebrapro', [
                'expr' => $field === 'sans' ? $sanstext : $tanstext,
                'reason' => $e->get_text(),
            ]);
            return new answer_test_result(false, 'AT' . $test . '_error_' . $e->errorcode, null, null, true, $text);
        }
        return answer_tests::run(
            $test,
            $sans,
            $tans,
            (string)($node['options'] ?? ''),
            $sansraw,
            $tanstext,
            $env,
            $tolerance
        );
    }
}
