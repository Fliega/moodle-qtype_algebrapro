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

use qtype_algebrapro\local\migration_list;
use qtype_algebrapro\migrator\stack_migrator;

/**
 * The STACK migration list: filters, question table and bulk actions.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class migration_page implements \renderable, \templatable {
    /** @var int Rows per page. */
    public const PERPAGE = 50;

    /**
     * Constructor.
     *
     * @param array $filters contextid, categoryid, status, search, page
     * @param array $list Result of {@see migration_list::rows()}.
     * @param array $banks context id => name
     * @param array $categories category id => name (for the selected bank)
     * @param bool $stackinstalled Whether the qtype_stack tables exist.
     */
    public function __construct(
        /** @var array Filters. */
        protected array $filters,
        /** @var array List data. */
        protected array $list,
        /** @var array Banks. */
        protected array $banks,
        /** @var array Categories. */
        protected array $categories,
        /** @var bool STACK tables present. */
        protected bool $stackinstalled,
    ) {
    }

    /**
     * Options for a select, with the current value marked.
     *
     * @param array $options value => label
     * @param mixed $current
     * @return array[]
     */
    protected static function options(array $options, $current): array {
        $out = [];
        foreach ($options as $value => $label) {
            $out[] = ['value' => $value, 'label' => $label, 'selected' => (string)$value === (string)$current];
        }
        return $out;
    }

    #[\Override]
    public function export_for_template(\renderer_base $output): array {
        $f = $this->filters;
        $all = $this->list['rows'];
        $page = max(0, (int)$f['page']);
        $rows = array_slice($all, $page * self::PERPAGE, self::PERPAGE);
        $baseurl = new \moodle_url('/question/type/algebrapro/migrate.php', [
            'contextid' => $f['contextid'], 'categoryid' => $f['categoryid'], 'status' => $f['status'],
            'search' => $f['search'],
        ]);

        $items = [];
        foreach ($rows as $row) {
            $c = $row->conversion;
            $previewurl = new \moodle_url('/question/type/algebrapro/migrate.php', ['action' => 'preview', 'id' => $row->id]);
            $items[] = [
                'id' => $row->id,
                'name' => format_string($row->name, true, ['context' => \context::instance_by_id($row->contextid),
                    'escape' => false]),
                'category' => format_string($row->categoryname, true, ['escape' => false]),
                'version' => (int)$row->version,
                'features' => array_map(fn($label) => ['label' => $label], $c->feature_labels()),
                'ready' => $c->status === stack_migrator::READY,
                'review' => $c->status === stack_migrator::REVIEW,
                'manual' => $c->status === stack_migrator::MANUAL,
                'note' => $c->issues ? \core_text::substr(strip_tags($c->issues[0]), 0, 140) : '',
                'morenotes' => max(0, count($c->issues) - 1),
                'migrated' => $row->migrated,
                'previewurl' => $previewurl->out(false),
            ];
        }

        $counts = $this->list['counts'];
        $statuses = ['' => get_string('allstatuses', 'qtype_algebrapro')];
        foreach ([stack_migrator::READY, stack_migrator::REVIEW, stack_migrator::MANUAL] as $status) {
            $statuses[$status] = get_string('status_' . $status, 'qtype_algebrapro');
        }

        return [
            'stackinstalled' => $this->stackinstalled,
            'actionurl' => (new \moodle_url('/question/type/algebrapro/migrate.php'))->out(false),
            'importurl' => (new \moodle_url('/question/type/algebrapro/migrate.php', ['action' => 'import']))->out(false),
            'sesskey' => sesskey(),
            'banks' => self::options(['0' => get_string('allbanks', 'qtype_algebrapro')] + $this->banks, $f['contextid']),
            'categories' => self::options(
                ['0' => get_string('allcategories', 'qtype_algebrapro')] + $this->categories,
                $f['categoryid']
            ),
            'hascategories' => !empty($this->categories),
            'statuses' => self::options($statuses, $f['status']),
            'search' => $f['search'],
            'filtered' => $f['contextid'] || $f['categoryid'] || $f['status'] !== '' || $f['search'] !== '',
            'reseturl' => (new \moodle_url('/question/type/algebrapro/migrate.php'))->out(false),
            'countready' => $counts[stack_migrator::READY] ?? 0,
            'countreview' => $counts[stack_migrator::REVIEW] ?? 0,
            'countmanual' => $counts[stack_migrator::MANUAL] ?? 0,
            'hasrows' => !empty($items),
            'rows' => $items,
            'truncated' => $this->list['truncated'],
            'maxscan' => migration_list::MAXSCAN,
            'paging' => $output->paging_bar(count($all), $page, self::PERPAGE, $baseurl),
            'total' => count($all),
        ];
    }
}
