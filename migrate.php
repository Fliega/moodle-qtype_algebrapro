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
 * Migrate STACK questions to AlgebraPro: list, preview and test, bulk copy and XML import.
 *
 * STACK questions and their attempts are never changed: the page creates AlgebraPro copies
 * next to them in the same question category.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');
require_once($CFG->libdir . '/questionlib.php');
require_once($CFG->dirroot . '/question/type/algebrapro/questiontype.php');

use qtype_algebrapro\local\migration_list;
use qtype_algebrapro\migrator\stack_migrator;

$action = optional_param('action', '', PARAM_ALPHA);
$contextid = optional_param('contextid', 0, PARAM_INT);
$categoryid = optional_param('categoryid', 0, PARAM_INT);
$status = optional_param('status', '', PARAM_ALPHA);
$search = trim(optional_param('search', '', PARAM_RAW));
$page = optional_param('page', 0, PARAM_INT);

admin_externalpage_setup('qtype_algebrapro_migrate', '', null, new moodle_url('/question/type/algebrapro/migrate.php'));
$syscontext = context_system::instance();
require_capability('qtype/algebrapro:migrate', $syscontext);
$PAGE->set_title(get_string('migratepage', 'qtype_algebrapro'));
$PAGE->set_heading(get_string('migratepage', 'qtype_algebrapro'));
$PAGE->add_body_class('qap-admin');
$baseurl = new moodle_url('/question/type/algebrapro/migrate.php');

/**
 * Add the AlgebraPro folder and the migration page to the breadcrumb of a sub-page.
 *
 * The admin tree only marks the page active on its own URL, so sub-pages such as the report need the trail added.
 *
 * @param moodle_url $baseurl Migration page URL.
 * @return void
 */
function qtype_algebrapro_subpage_navbar(moodle_url $baseurl): void {
    global $PAGE;
    $PAGE->navbar->ignore_active();
    $PAGE->navbar->add(
        get_string('pluginname', 'qtype_algebrapro'),
        new moodle_url('/admin/category.php', ['category' => 'qtypealgebraprofolder'])
    );
    $PAGE->navbar->add(get_string('migratepage', 'qtype_algebrapro'), $baseurl);
}

/**
 * Link to the question bank page of a category.
 *
 * @param stdClass $category
 * @return moodle_url
 */
function qtype_algebrapro_bank_url(stdClass $category): moodle_url {
    $context = context::instance_by_id((int)$category->contextid);
    $params = ['cat' => $category->id . ',' . $category->contextid];
    if ($context->contextlevel == CONTEXT_MODULE) {
        $params['cmid'] = $context->instanceid;
    } else {
        $coursecontext = $context->get_course_context(false);
        $params['courseid'] = $coursecontext ? $coursecontext->instanceid : SITEID;
    }
    return new moodle_url('/question/edit.php', $params);
}

if (!in_array($status, ['', stack_migrator::READY, stack_migrator::REVIEW, stack_migrator::MANUAL], true)) {
    $status = '';
}

// Bulk copy. Each question is checked against the bank it lives in.
if ($action === 'duplicate') {
    require_sesskey();
    $ids = optional_param_array('ids', [], PARAM_INT);
    $done = 0;
    $failed = [];
    $data = stack_migrator::read_db($ids);
    foreach ($ids as $id) {
        $id = (int)$id;
        if (!isset($data[$id])) {
            continue;
        }
        $name = format_string($data[$id]['question']->name, true, ['escape' => false]);
        try {
            $entry = get_question_bank_entry($id);
            $category = $DB->get_record('question_categories', ['id' => $entry->questioncategoryid], '*', MUST_EXIST);
            require_capability('moodle/question:add', context::instance_by_id((int)$category->contextid));
            stack_migrator::duplicate($id, migration_list::SUFFIX);
            $done++;
        } catch (moodle_exception $e) {
            $failed[] = $name . ': ' . $e->getMessage();
        }
    }
    $returnurl = new moodle_url($baseurl, ['contextid' => $contextid, 'categoryid' => $categoryid, 'status' => $status,
        'search' => $search]);
    if ($done) {
        \core\notification::success(get_string('duplicated', 'qtype_algebrapro', $done));
    }
    if ($failed) {
        \core\notification::error(get_string('duplicatefailed', 'qtype_algebrapro', s(implode('; ', $failed))));
    }
    if (!$done && !$failed) {
        \core\notification::info(get_string('nothingselected', 'qtype_algebrapro'));
    }
    redirect($returnurl);
}

// Import from a Moodle XML file.
if ($action === 'import') {
    $groups = [];
    foreach (migration_list::import_banks() as $bankid => $bankname) {
        if ($categories = migration_list::categories($bankid)) {
            $groups[$bankname] = $categories;
        }
    }
    qtype_algebrapro_subpage_navbar($baseurl);
    $PAGE->navbar->add(get_string('importstack', 'qtype_algebrapro'));
    $form = new \qtype_algebrapro\form\import_form(
        // As text, the address keeps its parameter, which brings people back to this form after they signed in again.
        (new moodle_url($baseurl, ['action' => 'import']))->out(false),
        ['categories' => $groups]
    );
    if ($form->is_cancelled()) {
        redirect($baseurl);
    }
    if ($formdata = $form->get_data()) {
        $category = $DB->get_record('question_categories', ['id' => $formdata->categoryid], '*', MUST_EXIST);
        require_capability('moodle/question:add', context::instance_by_id((int)$category->contextid));
        try {
            $result = stack_migrator::import_file((string)$form->get_file_content('xmlfile'), $category);
        } catch (moodle_exception $e) {
            \core\notification::error($e->getMessage());
            redirect(new moodle_url($baseurl, ['action' => 'import']));
        }
        echo $OUTPUT->header();
        $items = [];
        foreach ($result['imported'] as $item) {
            $items[] = [
                'name' => $item['name'],
                'ready' => $item['status'] === stack_migrator::READY,
                'review' => $item['status'] === stack_migrator::REVIEW,
                'manual' => $item['status'] === stack_migrator::MANUAL,
                'issues' => array_map(fn($i) => ['text' => $i], $item['issues']),
            ];
        }
        echo $OUTPUT->render_from_template('qtype_algebrapro/migrate_import_result', [
            'count' => count($items),
            'skipped' => $result['skipped'],
            'items' => $items,
            'hasitems' => !empty($items),
            'backurl' => $baseurl->out(false),
            'bankurl' => qtype_algebrapro_bank_url($category)->out(false),
        ]);
        echo $OUTPUT->footer();
        exit;
    }
    echo $OUTPUT->header();
    echo $OUTPUT->render_from_template('qtype_algebrapro/migrate_import', [
        'hascategories' => !empty($groups),
        'form' => $groups ? $form->render() : '',
        'backurl' => $baseurl->out(false),
    ]);
    echo $OUTPUT->footer();
    exit;
}

// Preview and test one question.
if ($action === 'preview') {
    $id = required_param('id', PARAM_INT);
    $data = stack_migrator::read_db([$id])[$id] ?? null;
    if ($data === null) {
        throw new moodle_exception('mig_notstack', 'qtype_algebrapro', $baseurl);
    }
    $entry = get_question_bank_entry($id);
    $category = $DB->get_record('question_categories', ['id' => $entry->questioncategoryid], '*', MUST_EXIST);
    $canduplicate = has_capability('moodle/question:add', context::instance_by_id((int)$category->contextid));
    $q = $data['question'];
    $conversion = stack_migrator::convert($data['stack'], (string)$q->questiontext, (string)$q->generalfeedback);
    qtype_algebrapro_subpage_navbar($baseurl);
    $PAGE->navbar->add(format_string($q->name));
    echo $OUTPUT->header();
    echo $OUTPUT->render(new \qtype_algebrapro\output\migration_report($q, $conversion, $canduplicate));
    echo $OUTPUT->footer();
    exit;
}

// The list.
\qtype_algebrapro\event\migration_page_viewed::create(['context' => $syscontext])->trigger();
$stackinstalled = stack_migrator::stack_tables_exist();
$banks = $stackinstalled ? migration_list::banks() : [];
if ($contextid && !isset($banks[$contextid])) {
    $contextid = 0;
}
$categories = $contextid ? migration_list::categories($contextid) : [];
if ($categoryid && !isset($categories[$categoryid])) {
    $categoryid = 0;
}
$list = $stackinstalled ? migration_list::rows($contextid, $categoryid, $status, $search)
    : ['rows' => [], 'truncated' => false, 'counts' => []];
$PAGE->requires->js_call_amd('qtype_algebrapro/migrate', 'init');

echo $OUTPUT->header();
echo $OUTPUT->render(new \qtype_algebrapro\output\migration_page(
    ['contextid' => $contextid, 'categoryid' => $categoryid, 'status' => $status, 'search' => $search, 'page' => $page],
    $list,
    $banks,
    $categories,
    $stackinstalled
));
echo $OUTPUT->footer();
