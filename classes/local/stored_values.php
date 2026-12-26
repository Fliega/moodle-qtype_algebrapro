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

namespace qtype_algebrapro\local;

use qtype_algebrapro\cas\printer;

/**
 * Repairs values of random variables that earlier versions stored with too few digits.
 *
 * Up to version 1.0.4, numbers were printed with 12 decimals, so 6.674*10^-11 was stored as 0.000000000067. The seed of
 * the attempt gives the full value again.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class stored_values {
    /**
     * Repair the stored values of all attempts.
     *
     * A value is only replaced when the full value, printed the old way, gives exactly the stored text.
     *
     * @return int Number of repaired values.
     */
    public static function repair(): int {
        global $CFG, $DB;
        require_once($CFG->libdir . '/questionlib.php');
        require_once($CFG->dirroot . '/question/type/algebrapro/questiontype.php');

        $like = $DB->sql_like('d.value', ':small');
        $rows = $DB->get_recordset_sql(
            "SELECT d.id, d.name, d.value, o.questionid, o.randomvars, o.variables, seed.value AS seed
               FROM {question} q
               JOIN {qtype_algebrapro_options} o ON o.questionid = q.id
               JOIN {question_attempts} qa ON qa.questionid = q.id
               JOIN {question_attempt_steps} s ON s.questionattemptid = qa.id AND s.sequencenumber = 0
               JOIN {question_attempt_step_data} seed ON seed.attemptstepid = s.id AND seed.name = :seedname
               JOIN {question_attempt_step_data} d ON d.attemptstepid = s.id
              WHERE q.qtype = :qtype AND $like
           ORDER BY o.questionid, d.id",
            ['seedname' => '_seed', 'qtype' => 'algebrapro', 'small' => '%0.0000%']
        );
        $repaired = 0;
        $questionid = 0;
        $variants = [];
        foreach ($rows as $row) {
            if (!str_starts_with($row->name, '_var_')) {
                continue;
            }
            if ($questionid !== (int)$row->questionid) {
                $questionid = (int)$row->questionid;
                $variants = [];
            }
            $variants[$row->seed] ??= self::values((string)$row->randomvars, (string)$row->variables, (int)$row->seed);
            $full = $variants[$row->seed][substr($row->name, 5)] ?? null;
            if ($full !== null && $full !== $row->value && self::old_form($full) === self::plain_form($row->value)) {
                $DB->set_field('question_attempt_step_data', 'value', $full, ['id' => $row->id]);
                $repaired++;
            }
        }
        $rows->close();
        return $repaired;
    }

    /**
     * Values of the random variables of one variant.
     *
     * @param string $randomvars
     * @param string $variables
     * @param int $seed
     * @return string[] name => value as text
     */
    private static function values(string $randomvars, string $variables, int $seed): array {
        $question = new \qtype_algebrapro_question();
        $question->randomvars = $randomvars;
        $question->variables = $variables;
        $question->initialise_environment($seed);
        if ($question->get_variable_error() !== null) {
            return [];
        }
        return array_map([printer::class, 'plain'], $question->get_environment()->get_vars());
    }

    /**
     * A text as earlier versions printed it, for a comparison.
     *
     * @param string $text
     * @return string
     */
    private static function old_form(string $text): string {
        $text = preg_replace_callback('/(\d+(?:\.\d+)?)\*10\^(-\d+)/', function (array $m): string {
            $old = rtrim(rtrim(sprintf('%.12F', (float)($m[1] . 'e' . $m[2])), '0'), '.');
            return $old === '0' ? $m[0] : $old;
        }, $text);
        return self::plain_form($text);
    }

    /**
     * A text without brackets, which depend on how the numbers in it are written.
     *
     * @param string $text
     * @return string
     */
    private static function plain_form(string $text): string {
        return str_replace(['(', ')'], '', $text);
    }
}
