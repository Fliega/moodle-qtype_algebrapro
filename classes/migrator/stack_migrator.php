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

use qtype_algebrapro\cas\cas_exception;
use qtype_algebrapro\cas\environment;
use qtype_algebrapro\cas\functions;
use qtype_algebrapro\cas\random_variables;
use qtype_algebrapro\local\definition;

/**
 * Converts STACK questions (from Moodle XML or from the qtype_stack tables) into AlgebraPro questions.
 *
 * The STACK question is first read into a plain array with the same shape for both sources,
 * then converted. The conversion reports a compatibility status:
 *  - ready: everything has an AlgebraPro equivalent;
 *  - review: the question works, but something was approximated and should be checked;
 *  - manual: the question uses features AlgebraPro cannot evaluate (desolve, [[if]] blocks,
 *    unsupported answer tests or input types) and needs a manual conversion.
 *
 * Original STACK questions and their attempts are never changed.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class stack_migrator {
    /** @var string Status: nothing to check. */
    public const READY = 'ready';
    /** @var string Status: works, check the approximations. */
    public const REVIEW = 'review';
    /** @var string Status: needs manual conversion. */
    public const MANUAL = 'manual';

    /** @var array STACK answer tests => AlgebraPro test (null: unsupported). */
    public const TESTMAP = [
        'AlgEquiv' => 'AlgEquiv', 'AlgEquivNouns' => 'AlgEquiv', 'EqualComAss' => 'EqualComAss',
        'EqualComAssRules' => 'EqualComAss', 'CasEqual' => 'CasEqual', 'Expanded' => 'Expanded', 'FacForm' => 'FacForm',
        'Diff' => 'Diff', 'Int' => 'Int', 'GT' => 'GT', 'GTE' => 'GTE', 'NumRelative' => 'NumRelative',
        'NumAbsolute' => 'NumAbsolute', 'NumSigFigs' => 'SigFigs', 'SigFigsStrict' => 'SigFigs', 'Units' => 'Units',
        'UnitsStrict' => 'UnitsStrict', 'UnitsRelative' => 'Units', 'UnitsStrictRelative' => 'UnitsStrict',
        'UnitsAbsolute' => 'Units', 'UnitsStrictAbsolute' => 'UnitsStrict', 'String' => 'String',
        'StringSloppy' => 'StringSloppy', 'SameType' => null, 'SubstEquiv' => null, 'SysEquiv' => null, 'Sets' => null,
        'PartFrac' => null, 'SingleFrac' => null, 'CompSquare' => null, 'NumDecPlaces' => null,
        'NumDecPlacesWrong' => null, 'Levenshtein' => null, 'SRegExp' => null, 'Regex' => null, 'Equiv' => null,
        'EquivFirst' => null, 'LowestTerms' => null, 'Validator' => null, 'PropLogic' => null,
    ];

    /** @var array STACK input types => AlgebraPro input type (null: unsupported). */
    public const INPUTMAP = [
        'algebraic' => 'algebraic', 'numerical' => 'numeric', 'units' => 'units', 'matrix' => 'matrix',
        'varmatrix' => 'matrix', 'singlechar' => null, 'string' => 'algebraic', 'boolean' => null, 'dropdown' => null,
        'checkbox' => null, 'radio' => null, 'textarea' => null, 'equiv' => null, 'notes' => null, 'geogebra' => null,
        'parsons' => null, 'json' => null,
    ];

    /** @var string[] Tests whose option is a variable name. */
    private const VARIABLEOPTION = ['Diff', 'Int', 'FacForm'];

    /**
     * Read a STACK question from Moodle XML data (as parsed by qformat_xml).
     *
     * @param array $xml
     * @param \qformat_xml $format
     * @return array Normalised STACK question.
     */
    public static function read_xml(array $xml, \qformat_xml $format): array {
        $text = fn(string $field, string $default = '') =>
            (string)$format->getpath($xml, ['#', $field, 0, '#', 'text', 0, '#'], $default);
        $value = fn(string $field, string $default = '') => (string)$format->getpath($xml, ['#', $field, 0, '#'], $default);
        $fmt = fn(string $field) => $format->trans_format((string)$format->getpath(
            $xml,
            ['#', $field, 0, '@', 'format'],
            'html'
        ));
        $stack = [
            'questionvariables' => $text('questionvariables'),
            'specificfeedback' => $text('specificfeedback'),
            'prtcorrect' => $text('prtcorrect'), 'prtcorrectformat' => $fmt('prtcorrect'),
            'prtpartiallycorrect' => $text('prtpartiallycorrect'), 'prtpartiallycorrectformat' => $fmt('prtpartiallycorrect'),
            'prtincorrect' => $text('prtincorrect'), 'prtincorrectformat' => $fmt('prtincorrect'),
            'assumepositive' => (int)$value('assumepositive', '0'),
            'assumereal' => (int)$value('assumereal', '0'),
            'deployedseeds' => count($xml['#']['deployedseed'] ?? []),
            'inputs' => [],
            'prts' => [],
        ];
        foreach ($xml['#']['input'] ?? [] as $inputxml) {
            $get = fn(string $f, string $d = '') => (string)$format->getpath($inputxml, ['#', $f, 0, '#'], $d);
            $stack['inputs'][] = [
                'name' => trim($get('name')), 'type' => trim($get('type', 'algebraic')), 'tans' => $get('tans'),
                'boxsize' => (int)$get('boxsize', '15'), 'syntaxhint' => $get('syntaxhint'),
                'forbidwords' => $get('forbidwords'), 'allowwords' => $get('allowwords'),
                'forbidfloat' => (int)$get('forbidfloat', '0'), 'requirelowestterms' => (int)$get('requirelowestterms', '0'),
                'options' => $get('options'),
            ];
        }
        foreach ($xml['#']['prt'] ?? [] as $prtxml) {
            $get = fn(array $x, string $f, string $d = '') => (string)$format->getpath($x, ['#', $f, 0, '#'], $d);
            $gettext = fn(array $x, string $f) => (string)$format->getpath($x, ['#', $f, 0, '#', 'text', 0, '#'], '');
            $prt = [
                'name' => trim($get($prtxml, 'name')), 'value' => (float)$get($prtxml, 'value', '1'),
                'feedbackvariables' => $gettext($prtxml, 'feedbackvariables'),
                'firstnodename' => trim($get($prtxml, 'firstnodename', '')), 'nodes' => [],
            ];
            foreach ($prtxml['#']['node'] ?? [] as $nodexml) {
                $node = ['nodename' => trim($get($nodexml, 'name'))];
                foreach (
                    ['description', 'answertest', 'sans', 'tans', 'testoptions', 'quiet', 'truescoremode', 'truescore',
                        'truepenalty', 'truenextnode', 'trueanswernote', 'falsescoremode', 'falsescore', 'falsepenalty',
                        'falsenextnode', 'falseanswernote'] as $field
                ) {
                    $node[$field] = $get($nodexml, $field);
                }
                $node['truefeedback'] = $gettext($nodexml, 'truefeedback');
                $node['falsefeedback'] = $gettext($nodexml, 'falsefeedback');
                $prt['nodes'][] = $node;
            }
            if ($prt['firstnodename'] === '' && $prt['nodes']) {
                $prt['firstnodename'] = $prt['nodes'][0]['nodename'];
            }
            $stack['prts'][] = $prt;
        }
        return $stack;
    }

    /**
     * Is qtype_stack data present in the database?
     *
     * @return bool
     */
    public static function stack_tables_exist(): bool {
        global $DB;
        $dbman = $DB->get_manager();
        foreach (['qtype_stack_options', 'qtype_stack_inputs', 'qtype_stack_prts', 'qtype_stack_prt_nodes'] as $table) {
            if (!$dbman->table_exists($table)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Read STACK questions from the qtype_stack tables, in a fixed number of queries.
     *
     * @param int[] $questionids
     * @return array question id => ['question' => stdClass, 'stack' => normalised STACK question]
     */
    public static function read_db(array $questionids): array {
        global $DB;
        if (!$questionids || !self::stack_tables_exist()) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal(array_map('intval', $questionids), SQL_PARAMS_NAMED);
        $questions = $DB->get_records_select('question', "id $in AND qtype = 'stack'", $params);
        $options = [];
        foreach ($DB->get_records_select('qtype_stack_options', "questionid $in", $params) as $o) {
            $options[(int)$o->questionid] = $o;
        }
        $inputs = [];
        foreach ($DB->get_records_select('qtype_stack_inputs', "questionid $in", $params, 'questionid, name') as $i) {
            $inputs[(int)$i->questionid][] = [
                'name' => $i->name, 'type' => $i->type, 'tans' => (string)$i->tans, 'boxsize' => (int)$i->boxsize,
                'syntaxhint' => (string)$i->syntaxhint, 'forbidwords' => (string)$i->forbidwords,
                'allowwords' => (string)$i->allowwords, 'forbidfloat' => (int)$i->forbidfloat,
                'requirelowestterms' => (int)$i->requirelowestterms, 'options' => (string)($i->options ?? ''),
            ];
        }
        $nodes = [];
        foreach (
            $DB->get_records_select(
                'qtype_stack_prt_nodes',
                "questionid $in",
                $params,
                'questionid, prtname, id'
            ) as $n
        ) {
            $node = (array)$n;
            unset($node['id'], $node['questionid'], $node['prtname']);
            $nodes[(int)$n->questionid][$n->prtname][] = array_map(fn($v) => (string)$v, $node);
        }
        $prts = [];
        foreach ($DB->get_records_select('qtype_stack_prts', "questionid $in", $params, 'questionid, name') as $p) {
            $prts[(int)$p->questionid][] = [
                'name' => $p->name, 'value' => (float)$p->value, 'feedbackvariables' => (string)$p->feedbackvariables,
                'firstnodename' => (string)$p->firstnodename, 'nodes' => $nodes[(int)$p->questionid][$p->name] ?? [],
            ];
        }
        $seeds = [];
        if ($DB->get_manager()->table_exists('qtype_stack_deployed_seeds')) {
            $seeds = $DB->get_records_sql_menu("SELECT questionid, COUNT(1)
                                                  FROM {qtype_stack_deployed_seeds}
                                                 WHERE questionid $in
                                              GROUP BY questionid", $params);
        }
        $out = [];
        foreach ($questions as $q) {
            $id = (int)$q->id;
            $o = $options[$id] ?? null;
            $out[$id] = [
                'question' => $q,
                'stack' => [
                    'questionvariables' => (string)($o->questionvariables ?? ''),
                    'specificfeedback' => (string)($o->specificfeedback ?? ''),
                    'prtcorrect' => (string)($o->prtcorrect ?? ''),
                    'prtcorrectformat' => (int)($o->prtcorrectformat ?? FORMAT_HTML),
                    'prtpartiallycorrect' => (string)($o->prtpartiallycorrect ?? ''),
                    'prtpartiallycorrectformat' => (int)($o->prtpartiallycorrectformat ?? FORMAT_HTML),
                    'prtincorrect' => (string)($o->prtincorrect ?? ''),
                    'prtincorrectformat' => (int)($o->prtincorrectformat ?? FORMAT_HTML),
                    'assumepositive' => (int)($o->assumepositive ?? 0),
                    'assumereal' => (int)($o->assumereal ?? 0),
                    'deployedseeds' => (int)($seeds[$id] ?? 0),
                    'inputs' => $inputs[$id] ?? [],
                    'prts' => $prts[$id] ?? [],
                    'missingoptions' => $o === null,
                ],
            ];
        }
        return $out;
    }

    /**
     * Convert a normalised STACK question.
     *
     * @param array $stack
     * @param string $questiontext
     * @param string $generalfeedback
     * @return conversion
     */
    public static function convert(array $stack, string $questiontext, string $generalfeedback): conversion {
        $c = new conversion();
        $tr = new maxima_translator();
        if (!empty($stack['missingoptions'])) {
            $c->issues[] = get_string('mig_missingoptions', 'qtype_algebrapro');
            $c->manual = true;
        }

        $c->randomvars = $tr->to_assignments($tr->translate($stack['questionvariables']));
        foreach (functions::RANDOM as $fn) {
            if (preg_match('/\b' . $fn . '\s*\(/', $stack['questionvariables'] . ' ' . $c->randomvars)) {
                $c->features[$fn . '()'] = $fn . '()';
            }
        }
        if (preg_match('/\brand_range\s*\(/', $stack['questionvariables'])) {
            $c->features['rand_range()'] = 'rand_range()';
        }
        $c->questiontext = $tr->translate_castext($questiontext);
        $c->generalfeedback = $tr->translate_castext($generalfeedback);
        $extra = trim(strip_tags(preg_replace('/\[\[feedback:[A-Za-z0-9_]+\]\]/', '', $stack['specificfeedback'])));
        if ($extra !== '') {
            $c->generalfeedback .= $tr->translate_castext(preg_replace(
                '/\[\[feedback:[A-Za-z0-9_]+\]\]/',
                '',
                $stack['specificfeedback']
            ));
            $c->issues[] = get_string('mig_specificfeedback', 'qtype_algebrapro');
            $c->review = true;
        }
        foreach (
            ['prtcorrect' => 'correctfeedback', 'prtpartiallycorrect' => 'partiallycorrectfeedback',
                'prtincorrect' => 'incorrectfeedback'] as $from => $to
        ) {
            $c->combined[$to] = ['text' => $tr->translate_castext($stack[$from]),
                'format' => (int)($stack[$from . 'format'] ?? FORMAT_HTML)];
        }
        if (!empty($stack['assumepositive']) || !empty($stack['assumereal'])) {
            $c->issues[] = get_string('mig_assume', 'qtype_algebrapro');
            $c->review = true;
        }
        $c->numvariants = $stack['deployedseeds'] > 0 ? min(1000, max(1, $stack['deployedseeds'])) :
            (int)(get_config('qtype_algebrapro', 'numvariants') ?: 50);

        self::convert_inputs($stack, $c, $tr);
        self::convert_prts($stack, $c, $tr);
        $c->variables = self::infer_variables($c);

        foreach ($tr->unsupported as $name) {
            $c->features[$name] = $name;
            $c->manual = true;
            $key = 'mig_unsupported_' . preg_replace('/[^a-z0-9]/', '', strtolower($name));
            $c->issues[] = get_string_manager()->string_exists($key, 'qtype_algebrapro')
                ? get_string($key, 'qtype_algebrapro')
                : get_string('mig_unsupported', 'qtype_algebrapro', $name);
        }
        if ($tr->approximated) {
            $c->review = true;
            $c->issues[] = get_string('mig_approximated', 'qtype_algebrapro', implode(', ', $tr->approximated));
        }

        // The converted definition must pass the same checks as the editing form.
        if (!$c->manual) {
            $errors = definition::validate(
                $c->questiontext,
                $c->randomvars,
                $c->variables,
                $c->inputs,
                $c->prts,
                $c->numvariants
            );
            foreach ($errors as $error) {
                $c->issues[] = $error;
                $c->manual = true;
            }
        }
        $c->status = $c->manual ? self::MANUAL : ($c->review ? self::REVIEW : self::READY);
        $c->issues = array_values(array_unique($c->issues));
        return $c;
    }

    /**
     * Convert the inputs.
     *
     * @param array $stack
     * @param conversion $c
     * @param maxima_translator $tr
     */
    private static function convert_inputs(array $stack, conversion $c, maxima_translator $tr): void {
        foreach ($stack['inputs'] as $input) {
            $type = self::INPUTMAP[$input['type']] ?? null;
            if ($type === null) {
                $c->manual = true;
                $c->features['input:' . $input['type']] = $input['type'];
                $c->issues[] = get_string('mig_inputtype', 'qtype_algebrapro', ['name' => $input['name'],
                    'type' => $input['type']]);
                $type = 'algebraic';
            }
            if ($input['type'] === 'string') {
                $c->review = true;
                $c->issues[] = get_string('mig_stringinput', 'qtype_algebrapro', $input['name']);
            }
            // Forbidding floats is STACK's default and changes nothing for exact answers, so it is not reported.
            if (
                trim($input['forbidwords']) !== '' || trim($input['allowwords']) !== ''
                    || !empty($input['requirelowestterms'])
            ) {
                $c->review = true;
                $c->issues[] = get_string('mig_inputoptions', 'qtype_algebrapro', $input['name']);
            }
            $c->inputs[] = definition::normalise_input([
                'name' => $input['name'],
                'type' => $type,
                'model' => trim($tr->translate($input['tans'])),
                'size' => max(5, min(80, (int)$input['boxsize'] + 5)),
                'hint' => trim($tr->translate($input['syntaxhint'] ?? '')),
            ]);
        }
    }

    /**
     * Convert the response trees.
     *
     * @param array $stack
     * @param conversion $c
     * @param maxima_translator $tr
     */
    private static function convert_prts(array $stack, conversion $c, maxima_translator $tr): void {
        foreach ($stack['prts'] as $prt) {
            $ids = [];
            foreach (array_values($prt['nodes']) as $i => $node) {
                $name = (string)$node['nodename'];
                $ids[$name] = ctype_digit($name) ? (int)$name + 1 : $i + 1;
            }
            $nodes = [];
            foreach ($prt['nodes'] as $node) {
                $stacktest = trim((string)$node['answertest']);
                $test = self::TESTMAP[$stacktest] ?? null;
                $c->features[$stacktest] = $stacktest;
                if ($test === null) {
                    $c->manual = true;
                    $c->issues[] = get_string('mig_answertest', 'qtype_algebrapro', $stacktest);
                    $test = 'AlgEquiv';
                }
                $options = trim($tr->translate((string)$node['testoptions']));
                if (in_array($test, self::VARIABLEOPTION, true)) {
                    $options = preg_match('/[A-Za-z][A-Za-z0-9_]*/', $options, $m) ? $m[0] : '';
                } else if ($test === 'SigFigs') {
                    $options = preg_match('/\d+/', $options, $m) ? $m[0] : '3';
                } else if (in_array($test, ['Units', 'UnitsStrict'], true)) {
                    if (str_contains($stacktest, 'Relative') || str_contains($stacktest, 'Absolute')) {
                        $options = is_numeric($options) ? $options : '0.05';
                    } else {
                        // STACK's units tests compare significant figures; use the matching relative tolerance.
                        $figures = preg_match('/\d+/', $options, $m) ? (int)$m[0] : 3;
                        $options = (string)(5 * 10 ** (-$figures));
                        $c->review = true;
                        $c->issues[] = get_string('mig_unitsfigures', 'qtype_algebrapro');
                    }
                } else if (!in_array($test, ['NumRelative', 'NumAbsolute'], true)) {
                    $options = '';
                }
                foreach (['true', 'false'] as $branch) {
                    if (trim((string)$node[$branch . 'penalty']) !== '') {
                        $c->review = true;
                        $c->issues[] = get_string('mig_penalty', 'qtype_algebrapro');
                    }
                }
                $branch = function (string $key) use ($node, $ids, $tr): array {
                    $next = trim((string)$node[$key . 'nextnode']);
                    return [
                        'mode' => in_array($node[$key . 'scoremode'], ['=', '+', '-'], true) ? $node[$key . 'scoremode'] : '=',
                        'score' => (float)$node[$key . 'score'],
                        'feedback' => $tr->translate_castext((string)$node[$key . 'feedback']),
                        'next' => ($next === '' || $next === '-1' || !isset($ids[$next])) ? -1 : $ids[$next],
                        'note' => trim((string)$node[$key . 'answernote']),
                    ];
                };
                $nodes[] = [
                    'id' => $ids[(string)$node['nodename']],
                    'description' => (string)$node['description'],
                    'test' => $test,
                    'sans' => trim($tr->translate((string)$node['sans'])),
                    'tans' => trim($tr->translate((string)$node['tans'])),
                    'options' => $options,
                    'quiet' => !empty($node['quiet']),
                    'true' => $branch('true'),
                    'false' => $branch('false'),
                ];
            }
            $first = $ids[(string)$prt['firstnodename']] ?? ($nodes[0]['id'] ?? 1);
            $c->prts[] = definition::normalise_prt([
                'name' => $prt['name'], 'weight' => $prt['value'] > 0 ? $prt['value'] : 1,
                'feedbackvars' => trim($tr->translate($prt['feedbackvariables'])), 'first' => $first, 'nodes' => $nodes,
            ]);
            $c->features['PRT'] = ($c->features['PRT'] ?? 0) + count($nodes);
        }
    }

    /**
     * Work out the student variables from the free symbols of the model answers.
     *
     * @param conversion $c
     * @return string
     */
    private static function infer_variables(conversion $c): string {
        $env = new environment('x');
        $names = [];
        try {
            $names = random_variables::evaluate($c->randomvars, $env, 1, []);
        } catch (cas_exception $e) {
            return 'x';
        }
        $symbols = [];
        foreach ($c->inputs as $input) {
            if ($input['type'] === 'units' || $input['type'] === 'numeric') {
                continue;
            }
            try {
                $value = $env->evaluate($input['model']);
            } catch (cas_exception $e) {
                continue;
            }
            foreach ($value->symbols() as $s) {
                if (!array_key_exists($s, functions::CONSTANTS) && !in_array($s, $names, true)) {
                    $symbols[$s] = $s;
                }
            }
        }
        if (!$symbols) {
            return 'x';
        }
        ksort($symbols);
        return implode(', ', $symbols);
    }

    /**
     * Import path: convert a STACK question found in a Moodle XML file.
     *
     * Called by {@see \qtype_algebrapro::import_from_xml()} when no installed plugin handles
     * type="stack" questions. Problems are reported to the person importing.
     *
     * @param array $xml
     * @param \qformat_xml $format
     * @return \stdClass Question object for the importer.
     */
    public static function from_xml_data(array $xml, \qformat_xml $format): \stdClass {
        global $OUTPUT;
        $qo = $format->import_headers($xml);
        $qo->qtype = 'algebrapro';
        $stack = self::read_xml($xml, $format);
        $c = self::convert($stack, (string)$qo->questiontext, (string)$qo->generalfeedback);
        $qo->questiontext = $c->questiontext;
        $qo->generalfeedback = $c->generalfeedback;
        foreach ($c->options() as $field => $value) {
            $qo->$field = $value;
        }
        foreach ($c->combined as $field => $value) {
            $qo->$field = $value;
        }
        $qo->shownumcorrect = 0;
        $format->import_hints($qo, $xml, true, false, $format->get_format($qo->questiontextformat));
        if ($c->status !== self::READY && !(defined('PHPUNIT_TEST') && PHPUNIT_TEST)) {
            echo $OUTPUT->notification(get_string('mig_importnotice', 'qtype_algebrapro', [
                'name' => s($qo->name),
                'status' => get_string('status_' . $c->status, 'qtype_algebrapro'),
                'issues' => s(implode(' ', $c->issues)),
            ]), $c->status === self::MANUAL ? 'error' : 'warning');
        }
        return $qo;
    }

    /**
     * Copy a STACK question as a new AlgebraPro question in the same category.
     *
     * The STACK question, its versions and attempts are not changed.
     *
     * @param int $questionid STACK question id.
     * @param string $suffix Text added to the name, such as " (AlgebraPro)".
     * @return array ['questionid' => new id, 'status' => compatibility]
     */
    public static function duplicate(int $questionid, string $suffix): array {
        global $CFG, $DB;
        require_once($CFG->libdir . '/questionlib.php');
        $data = self::read_db([$questionid])[$questionid] ?? null;
        if ($data === null) {
            throw new \moodle_exception('mig_notstack', 'qtype_algebrapro');
        }
        $q = $data['question'];
        $entry = get_question_bank_entry($q->id);
        $category = $DB->get_record('question_categories', ['id' => $entry->questioncategoryid], '*', MUST_EXIST);
        $c = self::convert($data['stack'], (string)$q->questiontext, (string)$q->generalfeedback);

        $form = (object)[
            'category' => $category->id . ',' . $category->contextid,
            'name' => \core_text::substr($q->name . $suffix, 0, 255),
            'questiontext' => ['text' => $c->questiontext, 'format' => (int)$q->questiontextformat],
            'generalfeedback' => ['text' => $c->generalfeedback, 'format' => (int)$q->generalfeedbackformat],
            'defaultmark' => $q->defaultmark,
            'penalty' => $q->penalty,
            'status' => \core_question\local\bank\question_version_status::QUESTION_STATUS_READY,
            'shownumcorrect' => 0,
            'hint' => [], 'hintshownumcorrect' => [], 'hintclearwrong' => [],
        ];
        foreach ($c->options() as $field => $value) {
            $form->$field = $value;
        }
        foreach ($c->combined as $field => $value) {
            $form->$field = $value;
        }
        foreach ($DB->get_records('question_hints', ['questionid' => $q->id], 'id') as $hint) {
            $form->hint[] = ['text' => $hint->hint, 'format' => (int)$hint->hintformat];
            $form->hintshownumcorrect[] = (int)$hint->shownumcorrect;
            $form->hintclearwrong[] = (int)$hint->clearwrong;
        }
        $question = (object)['qtype' => 'algebrapro', 'category' => $category->id];

        $transaction = $DB->start_delegated_transaction();
        $new = \question_bank::get_qtype('algebrapro')->save_question($question, $form);
        // Files of the question text and general feedback stay in the same context.
        $fs = get_file_storage();
        foreach (['questiontext', 'generalfeedback'] as $area) {
            foreach ($fs->get_area_files($category->contextid, 'question', $area, $q->id, 'id', false) as $file) {
                $fs->create_file_from_storedfile(['itemid' => $new->id], $file);
            }
        }
        $transaction->allow_commit();

        \qtype_algebrapro\event\stack_question_duplicated::create([
            'objectid' => $new->id,
            'context' => \context::instance_by_id($category->contextid),
            'other' => ['sourcequestionid' => (int)$q->id, 'status' => $c->status],
        ])->trigger();
        return ['questionid' => (int)$new->id, 'status' => $c->status];
    }

    /**
     * Import the STACK questions of a Moodle XML file as AlgebraPro questions into a category.
     *
     * Questions of other types in the file are skipped; use the standard import for them.
     *
     * @param string $content File content.
     * @param \stdClass $category Question category record.
     * @return array ['imported' => list of [name, status, issues], 'skipped' => int]
     */
    public static function import_file(string $content, \stdClass $category): array {
        global $CFG, $DB;
        require_once($CFG->libdir . '/questionlib.php');
        require_once($CFG->dirroot . '/question/format.php');
        require_once($CFG->dirroot . '/question/format/xml/format.php');

        try {
            $xml = self::parse_xml($content);
        } catch (\Throwable $e) {
            throw new \moodle_exception('mig_badxml', 'qtype_algebrapro');
        }
        if (!$xml || !isset($xml['quiz']['#']['question'])) {
            throw new \moodle_exception('mig_badxml', 'qtype_algebrapro');
        }
        $context = \context::instance_by_id($category->contextid);
        $format = new \qformat_xml();
        $format->setCategory($category);
        $format->set_display_progress(false);
        $result = ['imported' => [], 'skipped' => 0];
        $qtype = \question_bank::get_qtype('algebrapro');
        foreach ($xml['quiz']['#']['question'] as $questionxml) {
            if (($questionxml['@']['type'] ?? '') !== 'stack') {
                $result['skipped']++;
                continue;
            }
            $qo = $format->import_headers($questionxml);
            $c = self::convert(
                self::read_xml($questionxml, $format),
                (string)$qo->questiontext,
                (string)$qo->generalfeedback
            );
            $form = (object)[
                'category' => $category->id . ',' . $category->contextid,
                'name' => $qo->name,
                'questiontext' => ['text' => $c->questiontext, 'format' => $qo->questiontextformat,
                    'itemid' => $qo->questiontextitemid ?? null],
                'generalfeedback' => ['text' => $c->generalfeedback, 'format' => $qo->generalfeedbackformat,
                    'itemid' => $qo->generalfeedbackitemid ?? null],
                'defaultmark' => $qo->defaultmark,
                'penalty' => $qo->penalty,
                'status' => \core_question\local\bank\question_version_status::QUESTION_STATUS_READY,
                'shownumcorrect' => 0,
            ];
            foreach ($c->options() as $field => $value) {
                $form->$field = $value;
            }
            foreach ($c->combined as $field => $value) {
                $form->$field = $value;
            }
            $format->import_hints($form, $questionxml, true, false, $format->get_format($qo->questiontextformat));
            $transaction = $DB->start_delegated_transaction();
            $qtype->save_question((object)['qtype' => 'algebrapro', 'category' => $category->id], $form);
            $transaction->allow_commit();
            $result['imported'][] = ['name' => $qo->name, 'status' => $c->status, 'issues' => $c->issues];
        }
        \qtype_algebrapro\event\stack_xml_imported::create([
            'objectid' => $category->id,
            'context' => $context,
            'other' => ['imported' => count($result['imported']), 'skipped' => $result['skipped']],
        ])->trigger();
        return $result;
    }

    /**
     * Parse XML into the array structure qformat_xml works with.
     *
     * Moodle 5.1 replaced xmlize() by \core\xml_parser; 5.0 only has xmlize().
     *
     * @param string $content
     * @return array
     */
    protected static function parse_xml(string $content): array {
        global $CFG;
        if (class_exists(\core\xml_parser::class)) {
            return (new \core\xml_parser())->parse($content, 0, 'UTF-8', true);
        }
        require_once($CFG->libdir . '/xmlize.php');
        return xmlize($content, 0, 'UTF-8', true);
    }
}
