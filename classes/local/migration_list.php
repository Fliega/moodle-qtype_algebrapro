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

namespace qtype_algebrapro\local;

use qtype_algebrapro\migrator\stack_migrator;

/**
 * Lists STACK questions for the migration page, with their compatibility.
 *
 * Only the latest version of each question bank entry is listed. The list is bounded:
 * at most {@see self::MAXSCAN} questions are read and converted per request, so the page
 * stays fast on large sites; narrower filters show the rest.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class migration_list {
    /** @var int Most questions read and converted for one page view. */
    public const MAXSCAN = 500;

    /** @var string Suffix added to the names of copies. */
    public const SUFFIX = ' (AlgebraPro)';

    /**
     * Question banks (contexts) that hold STACK questions.
     *
     * @return array context id => name
     */
    public static function banks(): array {
        global $DB;
        $sql = "SELECT DISTINCT qc.contextid
                  FROM {question} q
                  JOIN {question_versions} qv ON qv.questionid = q.id
                  JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
                  JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                 WHERE q.qtype = :qtype";
        $out = [];
        foreach ($DB->get_fieldset_sql($sql, ['qtype' => 'stack'], 0, self::MAXSCAN) as $contextid) {
            $context = \context::instance_by_id((int)$contextid, IGNORE_MISSING);
            if ($context) {
                $out[(int)$contextid] = $context->get_context_name(true, true, false);
            }
        }
        \core_collator::asort($out);
        return $out;
    }

    /**
     * Question banks the current user can add questions to, for the XML import.
     *
     * @return array context id => name
     */
    public static function import_banks(): array {
        global $DB;
        $out = [];
        $contextids = $DB->get_fieldset_sql("SELECT DISTINCT contextid FROM {question_categories}", [], 0, self::MAXSCAN);
        foreach ($contextids as $contextid) {
            $context = \context::instance_by_id((int)$contextid, IGNORE_MISSING);
            if ($context && has_capability('moodle/question:add', $context)) {
                $out[(int)$contextid] = $context->get_context_name(true, true, false);
            }
        }
        \core_collator::asort($out);
        return $out;
    }

    /**
     * Categories of one question bank, without the hidden top category.
     *
     * @param int $contextid
     * @return array category id => name
     */
    public static function categories(int $contextid): array {
        global $DB;
        $out = [];
        $records = $DB->get_records('question_categories', ['contextid' => $contextid], 'sortorder, name', 'id, name, parent');
        foreach ($records as $category) {
            if ((int)$category->parent === 0) {
                continue;
            }
            $out[(int)$category->id] = format_string(
                $category->name,
                true,
                ['context' => \context::instance_by_id($contextid), 'escape' => false]
            );
        }
        return $out;
    }

    /**
     * STACK questions that match the filters, with their conversion.
     *
     * @param int $contextid Question bank, 0 for all.
     * @param int $categoryid Category, 0 for all.
     * @param string $status Compatibility status, '' for all.
     * @param string $search Text in the question name.
     * @return array ['rows' => list of stdClass, 'truncated' => bool, 'counts' => status => int]
     */
    public static function rows(int $contextid, int $categoryid, string $status, string $search): array {
        global $DB;
        $where = ["q.qtype = :qtype", "q.parent = 0"];
        $params = ['qtype' => 'stack'];
        if ($contextid) {
            $where[] = 'qc.contextid = :contextid';
            $params['contextid'] = $contextid;
        }
        if ($categoryid) {
            $where[] = 'qc.id = :categoryid';
            $params['categoryid'] = $categoryid;
        }
        if ($search !== '') {
            $where[] = $DB->sql_like('q.name', ':search', false, false);
            $params['search'] = '%' . $DB->sql_like_escape($search) . '%';
        }
        $sql = "SELECT q.id, q.name, qc.id AS categoryid, qc.name AS categoryname, qc.contextid, qv.version
                  FROM {question} q
                  JOIN {question_versions} qv ON qv.questionid = q.id
                  JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
                  JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                 WHERE " . implode(' AND ', $where) . "
                   AND qv.version = (SELECT MAX(v.version)
                                       FROM {question_versions} v
                                      WHERE v.questionbankentryid = qbe.id)
              ORDER BY qc.name, q.name, q.id";
        $records = $DB->get_records_sql($sql, $params, 0, self::MAXSCAN + 1);
        $truncated = count($records) > self::MAXSCAN;
        $records = array_slice($records, 0, self::MAXSCAN, true);
        if (!$records) {
            return ['rows' => [], 'truncated' => false, 'counts' => []];
        }

        $data = stack_migrator::read_db(array_keys($records));
        $migrated = self::migrated_names($records);
        $rows = [];
        $counts = [stack_migrator::READY => 0, stack_migrator::REVIEW => 0, stack_migrator::MANUAL => 0];
        foreach ($records as $record) {
            $id = (int)$record->id;
            if (!isset($data[$id])) {
                continue;
            }
            $q = $data[$id]['question'];
            $conversion = stack_migrator::convert(
                $data[$id]['stack'],
                (string)$q->questiontext,
                (string)$q->generalfeedback
            );
            $counts[$conversion->status]++;
            if ($status !== '' && $conversion->status !== $status) {
                continue;
            }
            $record->id = $id;
            $record->categoryid = (int)$record->categoryid;
            $record->contextid = (int)$record->contextid;
            $record->conversion = $conversion;
            $record->migrated = isset(
                $migrated[$record->categoryid][\core_text::substr($record->name . self::SUFFIX, 0, 255)]
            );
            $rows[] = $record;
        }
        return ['rows' => $rows, 'truncated' => $truncated, 'counts' => $counts];
    }

    /**
     * Names of AlgebraPro questions in the categories of the given records.
     *
     * @param \stdClass[] $records
     * @return array category id => [name => true]
     */
    protected static function migrated_names(array $records): array {
        global $DB;
        $categoryids = array_unique(array_map(fn($r) => (int)$r->categoryid, $records));
        [$in, $params] = $DB->get_in_or_equal($categoryids, SQL_PARAMS_NAMED);
        $params['qtype'] = 'algebrapro';
        $sql = "SELECT q.id, q.name, qbe.questioncategoryid
                  FROM {question} q
                  JOIN {question_versions} qv ON qv.questionid = q.id
                  JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
                 WHERE q.qtype = :qtype AND qbe.questioncategoryid $in";
        $out = [];
        $rs = $DB->get_recordset_sql($sql, $params);
        foreach ($rs as $r) {
            $out[(int)$r->questioncategoryid][$r->name] = true;
        }
        $rs->close();
        return $out;
    }
}
