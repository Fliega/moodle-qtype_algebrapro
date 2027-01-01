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

use qtype_algebrapro\cas\answer_tests;
use qtype_algebrapro\cas\cas_exception;
use qtype_algebrapro\cas\environment;
use qtype_algebrapro\cas\evaluator;
use qtype_algebrapro\cas\functions;
use qtype_algebrapro\cas\random_variables;
use qtype_algebrapro\cas\unit_engine;

/**
 * Normalises and validates the definition of an AlgebraPro question.
 *
 * The same checks run in the editing form, on import, in the migration tool and in
 * the web services, so a question can only be saved in a state that works.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class definition {
    /** @var string[] Input types. */
    public const INPUTTYPES = ['algebraic', 'numeric', 'matrix', 'units'];

    /** @var string Pattern for input, PRT and variable names. */
    public const NAMEPATTERN = '/^[A-Za-z][A-Za-z0-9_]{0,23}$/';

    /** @var int Maximum number of inputs. */
    public const MAXINPUTS = 20;

    /** @var int Maximum number of PRTs. */
    public const MAXPRTS = 20;

    /** @var int Maximum number of nodes in one PRT. */
    public const MAXNODES = 50;

    /**
     * Names students may use, from the comma-separated variables setting.
     *
     * @param string $text
     * @return string[]
     */
    public static function parse_variables(string $text): array {
        $names = preg_split('/[\s,;]+/', trim($text), -1, PREG_SPLIT_NO_EMPTY);
        return array_values(array_unique($names));
    }

    /**
     * Decode the inputs JSON into normalised arrays.
     *
     * @param string|null $json
     * @return array[]
     */
    public static function decode_inputs(?string $json): array {
        $data = json_decode((string)$json, true);
        if (!is_array($data)) {
            return [];
        }
        $out = [];
        foreach (array_values($data) as $input) {
            if (is_array($input)) {
                $out[] = self::normalise_input($input);
            }
        }
        return $out;
    }

    /**
     * Normalise one input definition.
     *
     * @param array $input
     * @return array
     */
    public static function normalise_input(array $input): array {
        $type = (string)($input['type'] ?? 'algebraic');
        return [
            'name' => trim((string)($input['name'] ?? '')),
            'type' => in_array($type, self::INPUTTYPES, true) ? $type : 'algebraic',
            'model' => trim((string)($input['model'] ?? '')),
            'size' => max(3, min(80, (int)($input['size'] ?? 20))),
            'hint' => trim((string)($input['hint'] ?? '')),
        ];
    }

    /**
     * Decode the PRT JSON into normalised arrays.
     *
     * @param string|null $json
     * @return array[]
     */
    public static function decode_prts(?string $json): array {
        $data = json_decode((string)$json, true);
        if (!is_array($data)) {
            return [];
        }
        $out = [];
        foreach (array_values($data) as $prt) {
            if (is_array($prt)) {
                $out[] = self::normalise_prt($prt);
            }
        }
        return $out;
    }

    /**
     * Normalise one PRT definition.
     *
     * @param array $prt
     * @return array
     */
    public static function normalise_prt(array $prt): array {
        $name = trim((string)($prt['name'] ?? ''));
        $nodes = [];
        foreach (array_values((array)($prt['nodes'] ?? [])) as $i => $node) {
            if (is_array($node)) {
                $nodes[] = self::normalise_node($node, $name, $i + 1);
            }
        }
        $first = isset($prt['first']) ? (int)$prt['first'] : ($nodes[0]['id'] ?? 1);
        return [
            'name' => $name,
            'weight' => isset($prt['weight']) ? (float)$prt['weight'] : 1.0,
            'feedbackvars' => trim((string)($prt['feedbackvars'] ?? '')),
            'first' => $first,
            'nodes' => $nodes,
        ];
    }

    /** @var int Most paths of a PRT that are told apart in the statistics. */
    public const MAXPATHS = 100;

    /** @var int Longest response class that the question engine can store. */
    private const MAXCLASSLENGTH = 100;

    /**
     * Response classes of a PRT for the quiz statistics.
     *
     * Every path through the nodes is a class. When there are too many paths, or their names are too long to be stored,
     * the answers are grouped by the last note of the path instead.
     *
     * @param array $prt Normalised PRT definition.
     * @return array Class => fraction, or null where paths with different scores share the class.
     */
    public static function prt_classes(array $prt): array {
        $error = $prt['name'] . '-feedbackvars-error';
        $classes = trim($prt['feedbackvars']) === '' ? [] : [$error => 0.0];
        $nodes = array_column($prt['nodes'], null, 'id');
        $open = [[$prt['first'], [], [], 0.0]];
        while ($open) {
            [$current, $visited, $notes, $score] = array_pop($open);
            if ($current === -1 || !isset($nodes[$current]) || isset($visited[$current])) {
                if ($notes) {
                    $classes[implode(' | ', $notes)] = max(0.0, min(1.0, $score));
                }
                if (count($classes) > self::MAXPATHS) {
                    return self::last_note_classes($prt, $classes);
                }
                continue;
            }
            $visited[$current] = true;
            foreach (['false', 'true'] as $key) {
                $branch = $nodes[$current][$key];
                $value = match ($branch['mode']) {
                    '+' => $score + $branch['score'],
                    '-' => $score - $branch['score'],
                    default => $branch['score'],
                };
                $open[] = [$branch['next'], $visited, [...$notes, $branch['note']], $value];
            }
        }
        foreach (array_keys($classes) as $class) {
            if (\core_text::strlen((string)$class) > self::MAXCLASSLENGTH) {
                return self::last_note_classes($prt, $classes);
            }
        }
        return $classes;
    }

    /**
     * Response classes made of the last note of a path only.
     *
     * @param array $prt Normalised PRT definition.
     * @param array $paths Paths found so far, which hold the error class when there is one.
     * @return array Class => null
     */
    private static function last_note_classes(array $prt, array $paths): array {
        $error = $prt['name'] . '-feedbackvars-error';
        $classes = isset($paths[$error]) ? [\core_text::substr($error, 0, self::MAXCLASSLENGTH) => null] : [];
        foreach ($prt['nodes'] as $node) {
            foreach (['true', 'false'] as $key) {
                $classes[\core_text::substr($node[$key]['note'], 0, self::MAXCLASSLENGTH)] = null;
            }
        }
        return $classes;
    }

    /**
     * Response class of the path that an answer took.
     *
     * @param array $classes Classes of the PRT, see {@see prt_classes()}.
     * @param string[] $notes Notes of the path.
     * @return string
     */
    public static function prt_class(array $classes, array $notes): string {
        $path = implode(' | ', $notes);
        return array_key_exists($path, $classes) ? $path : \core_text::substr((string)end($notes), 0, self::MAXCLASSLENGTH);
    }

    /**
     * Normalise one PRT node.
     *
     * @param array $node
     * @param string $prtname
     * @param int $defaultid
     * @return array
     */
    public static function normalise_node(array $node, string $prtname, int $defaultid): array {
        $id = isset($node['id']) ? (int)$node['id'] : $defaultid;
        $branch = function (string $key, float $defaultscore, string $suffix) use ($node, $prtname, $id): array {
            $b = is_array($node[$key] ?? null) ? $node[$key] : [];
            $mode = (string)($b['mode'] ?? '=');
            return [
                'mode' => in_array($mode, ['=', '+', '-'], true) ? $mode : '=',
                'score' => isset($b['score']) && is_numeric($b['score']) ? (float)$b['score'] : $defaultscore,
                'feedback' => (string)($b['feedback'] ?? ''),
                'next' => isset($b['next']) && is_numeric($b['next']) ? (int)$b['next'] : -1,
                'note' => trim((string)($b['note'] ?? '')) ?: $prtname . '-' . $id . '-' . $suffix,
            ];
        };
        return [
            'id' => $id,
            'description' => trim((string)($node['description'] ?? '')),
            'test' => in_array($node['test'] ?? '', answer_tests::TESTS, true) ? $node['test'] : 'AlgEquiv',
            'sans' => trim((string)($node['sans'] ?? '')),
            'tans' => trim((string)($node['tans'] ?? '')),
            // A tolerance may have a decimal comma.
            'options' => preg_replace('/^(\d*),(\d+)$/', '$1.$2', trim((string)($node['options'] ?? ''))),
            'quiet' => !empty($node['quiet']),
            'true' => $branch('true', 1.0, 'T'),
            'false' => $branch('false', 0.0, 'F'),
        ];
    }

    /**
     * Placeholders of one kind in a text, such as [[input:ans1]].
     *
     * @param string $text
     * @param string $kind input, validation or feedback.
     * @return string[] Names in order of appearance (with repeats).
     */
    public static function placeholders(string $text, string $kind): array {
        preg_match_all('/\[\[' . $kind . ':([A-Za-z][A-Za-z0-9_]*)\]\]/', $text, $m);
        return $m[1];
    }

    /**
     * Names of the inputs that a PRT reads.
     *
     * @param array $prt
     * @param string[] $inputnames
     * @return string[]
     */
    public static function prt_inputs(array $prt, array $inputnames): array {
        $text = $prt['feedbackvars'];
        foreach ($prt['nodes'] as $node) {
            $text .= ' ' . $node['sans'] . ' ' . $node['tans'];
        }
        preg_match_all('/[A-Za-z][A-Za-z0-9_]*/', $text, $m);
        return array_values(array_intersect($inputnames, array_unique($m[0])));
    }

    /**
     * Validate a whole definition.
     *
     * @param string $questiontext
     * @param string $randomvars
     * @param string $variables
     * @param array[] $inputs Normalised inputs.
     * @param array[] $prts Normalised PRTs.
     * @param int $numvariants
     * @return array Field name => error message. Fields: questiontext, randomvars, variables, inputs, prts, numvariants.
     */
    public static function validate(
        string $questiontext,
        string $randomvars,
        string $variables,
        array $inputs,
        array $prts,
        int $numvariants = 50
    ): array {
        $errors = [];
        $studentvars = self::parse_variables($variables);
        foreach ($studentvars as $v) {
            if (
                !preg_match(self::NAMEPATTERN, $v) || functions::is_function($v, true)
                    || array_key_exists($v, functions::CONSTANTS)
            ) {
                $errors['variables'] = get_string('vd_badvariable', 'qtype_algebrapro', s($v));
                break;
            }
        }
        if ($numvariants < 1 || $numvariants > 1000) {
            $errors['numvariants'] = get_string('vd_numvariants', 'qtype_algebrapro');
        }

        // Random variables, evaluated with the first seed.
        $env = new environment($studentvars[0] ?? 'x');
        $randomnames = [];
        try {
            $randomnames = random_variables::evaluate($randomvars, $env, 1, $studentvars);
        } catch (cas_exception $e) {
            $errors['randomvars'] = $e->get_text();
        }
        foreach ($randomnames as $name) {
            if (strlen($name) > 24) {
                $errors['randomvars'] = get_string('vd_nametoolong', 'qtype_algebrapro', s($name));
            }
        }

        // Inputs.
        $inputerrors = self::validate_inputs($inputs, $env, $studentvars, $randomnames);
        if ($inputerrors) {
            $errors['inputs'] = implode(' ', $inputerrors);
        }
        $inputnames = array_column($inputs, 'name');

        // Placeholders in the question text.
        $texterrors = [];
        $used = self::placeholders($questiontext, 'input');
        foreach (array_count_values($used) as $name => $count) {
            if (!in_array($name, $inputnames, true)) {
                $texterrors[] = get_string('vd_unknowninput', 'qtype_algebrapro', s($name));
            } else if ($count > 1) {
                $texterrors[] = get_string('vd_inputtwice', 'qtype_algebrapro', s($name));
            }
        }
        foreach ($inputnames as $name) {
            if (!in_array($name, $used, true)) {
                $texterrors[] = get_string('vd_inputnotintext', 'qtype_algebrapro', s($name));
            }
        }
        foreach (self::placeholders($questiontext, 'validation') as $name) {
            if (!in_array($name, $inputnames, true)) {
                $texterrors[] = get_string('vd_unknowninput', 'qtype_algebrapro', s($name));
            }
        }
        $prtnames = array_column($prts, 'name');
        foreach (array_count_values(self::placeholders($questiontext, 'feedback')) as $name => $count) {
            if (!in_array($name, $prtnames, true)) {
                $texterrors[] = get_string('vd_unknownprt', 'qtype_algebrapro', s($name));
            } else if ($count > 1) {
                $texterrors[] = get_string('vd_prttwice', 'qtype_algebrapro', s($name));
            }
        }
        if (!$inputs) {
            $texterrors[] = get_string('vd_noinputs', 'qtype_algebrapro');
        }
        if ($texterrors) {
            $errors['questiontext'] = implode(' ', array_unique($texterrors));
        }

        // Response trees.
        $prterrors = self::validate_prts($prts, $env, $inputnames, $studentvars);
        if ($prterrors) {
            $errors['prts'] = implode(' ', $prterrors);
        }
        return $errors;
    }

    /**
     * Validate the inputs.
     *
     * @param array[] $inputs
     * @param environment $env
     * @param string[] $studentvars
     * @param string[] $randomnames
     * @return string[]
     */
    private static function validate_inputs(array $inputs, environment $env, array $studentvars, array $randomnames): array {
        $errors = [];
        if (count($inputs) > self::MAXINPUTS) {
            $errors[] = get_string('vd_toomanyinputs', 'qtype_algebrapro', self::MAXINPUTS);
        }
        $seen = [];
        foreach ($inputs as $input) {
            $name = $input['name'];
            if (!preg_match(self::NAMEPATTERN, $name) || strlen($name) > 20) {
                $errors[] = get_string('vd_badinputname', 'qtype_algebrapro', s($name));
                continue;
            }
            if (isset($seen[$name])) {
                $errors[] = get_string('vd_duplicateinput', 'qtype_algebrapro', s($name));
            }
            $seen[$name] = true;
            if (
                in_array($name, $studentvars, true) || in_array($name, $randomnames, true)
                    || functions::is_function($name, true) || array_key_exists($name, functions::CONSTANTS)
            ) {
                $errors[] = get_string('vd_inputnameclash', 'qtype_algebrapro', s($name));
            }
            if ($input['model'] === '') {
                $errors[] = get_string('vd_nomodel', 'qtype_algebrapro', s($name));
                continue;
            }
            $error = self::check_model($input, $env);
            if ($error !== null) {
                $errors[] = get_string('vd_badmodel', 'qtype_algebrapro', ['name' => s($name), 'error' => $error]);
            }
        }
        return $errors;
    }

    /**
     * Check that a model answer evaluates for its input type.
     *
     * @param array $input
     * @param environment $env
     * @return string|null Error message.
     */
    public static function check_model(array $input, environment $env): ?string {
        try {
            if ($input['type'] === 'units') {
                unit_engine::quantity($input['model'], $env);
                return null;
            }
            $value = $env->evaluate($input['model']);
            if ($input['type'] === 'numeric' && evaluator::try_constant($value) === null) {
                return get_string('err_notnumber', 'qtype_algebrapro');
            }
            if ($input['type'] === 'matrix' && !$value->is_matrix()) {
                return get_string('err_notmatrix', 'qtype_algebrapro');
            }
        } catch (cas_exception $e) {
            return $e->get_text();
        }
        return null;
    }

    /**
     * Validate the response trees.
     *
     * @param array[] $prts
     * @param environment $env
     * @param string[] $inputnames
     * @param string[] $studentvars
     * @return string[]
     */
    private static function validate_prts(array $prts, environment $env, array $inputnames, array $studentvars): array {
        $errors = [];
        if (!$prts) {
            return [get_string('vd_noprts', 'qtype_algebrapro')];
        }
        if (count($prts) > self::MAXPRTS) {
            $errors[] = get_string('vd_toomanyprts', 'qtype_algebrapro', self::MAXPRTS);
        }
        $seen = [];
        $usedinputs = [];
        // Inputs act as variables in node expressions: give them their model answers for parsing checks.
        $check = clone $env;
        foreach ($inputnames as $name) {
            $check->set($name, \qtype_algebrapro\cas\node::sym($name));
        }
        foreach ($prts as $prt) {
            $name = $prt['name'];
            $a = ['prt' => s($name)];
            if (!preg_match(self::NAMEPATTERN, $name) || strlen($name) > 20) {
                $errors[] = get_string('vd_badprtname', 'qtype_algebrapro', s($name));
                continue;
            }
            if (isset($seen[$name])) {
                $errors[] = get_string('vd_duplicateprt', 'qtype_algebrapro', s($name));
            }
            $seen[$name] = true;
            if (!($prt['weight'] > 0)) {
                $errors[] = get_string('vd_prtweight', 'qtype_algebrapro', $a);
            }
            if (!$prt['nodes']) {
                $errors[] = get_string('vd_prtnonodes', 'qtype_algebrapro', $a);
                continue;
            }
            if (count($prt['nodes']) > self::MAXNODES) {
                $errors[] = get_string('vd_prttoomanynodes', 'qtype_algebrapro', $a + ['max' => self::MAXNODES]);
            }
            $ids = [];
            foreach ($prt['nodes'] as $node) {
                if (isset($ids[$node['id']])) {
                    $errors[] = get_string('vd_duplicatenode', 'qtype_algebrapro', $a + ['node' => $node['id']]);
                }
                $ids[$node['id']] = $node;
            }
            if (!isset($ids[$prt['first']])) {
                $errors[] = get_string('vd_nofirstnode', 'qtype_algebrapro', $a);
            }
            $prtenv = clone $check;
            if ($prt['feedbackvars'] !== '') {
                try {
                    random_variables::evaluate($prt['feedbackvars'], $prtenv, null, $studentvars);
                } catch (cas_exception $e) {
                    $errors[] = get_string('vd_feedbackvars', 'qtype_algebrapro', $a + ['error' => $e->get_text()]);
                }
            }
            foreach ($prt['nodes'] as $node) {
                $errors = array_merge($errors, self::validate_node($node, $ids, $prtenv, $a));
            }
            // Loops and unreachable nodes.
            $reached = [];
            $errors = array_merge($errors, self::walk($ids, (int)$prt['first'], [], $reached, $a));
            foreach (array_keys($ids) as $id) {
                if (!isset($reached[$id]) && isset($ids[$prt['first']])) {
                    $errors[] = get_string('vd_unreachable', 'qtype_algebrapro', $a + ['node' => $id]);
                }
            }
            $reads = self::prt_inputs($prt, $inputnames);
            if (!$reads) {
                $errors[] = get_string('vd_prtnoinputs', 'qtype_algebrapro', $a);
            }
            $usedinputs = array_merge($usedinputs, $reads);
        }
        foreach ($inputnames as $name) {
            if (!in_array($name, $usedinputs, true)) {
                $errors[] = get_string('vd_inputunused', 'qtype_algebrapro', s($name));
            }
        }
        return array_values(array_unique($errors));
    }

    /**
     * Validate one node.
     *
     * @param array $node
     * @param array $ids Nodes by id.
     * @param environment $env
     * @param array $a String parameters with the PRT name.
     * @return string[]
     */
    private static function validate_node(array $node, array $ids, environment $env, array $a): array {
        $errors = [];
        $a['node'] = $node['id'];
        if ($node['sans'] === '' || $node['tans'] === '') {
            $errors[] = get_string('vd_nodeempty', 'qtype_algebrapro', $a);
        }
        foreach (['true', 'false'] as $key) {
            $branch = $node[$key];
            if ($branch['next'] !== -1 && !isset($ids[$branch['next']])) {
                $errors[] = get_string('vd_badnext', 'qtype_algebrapro', $a + ['next' => $branch['next']]);
            }
            if ($branch['score'] < 0 || $branch['score'] > 1) {
                $errors[] = get_string('vd_badscore', 'qtype_algebrapro', $a);
            }
        }
        $rawtans = in_array($node['test'], ['Units', 'UnitsStrict', 'String', 'StringSloppy'], true);
        foreach (['sans', 'tans'] as $field) {
            if ($node[$field] === '' || ($field === 'tans' && $rawtans)) {
                continue;
            }
            try {
                $env->parse($node[$field]);
            } catch (cas_exception $e) {
                $errors[] = get_string('vd_nodeexpr', 'qtype_algebrapro', $a + ['error' => $e->get_text()]);
            }
        }
        if (
            in_array($node['test'], ['NumRelative', 'NumAbsolute', 'Units', 'UnitsStrict'], true)
                && $node['options'] !== '' && !is_numeric($node['options'])
        ) {
            $errors[] = get_string('vd_badoption', 'qtype_algebrapro', $a);
        }
        if ($node['test'] === 'SigFigs' && (!ctype_digit($node['options']) || (int)$node['options'] < 1)) {
            $errors[] = get_string('vd_badoption', 'qtype_algebrapro', $a);
        }
        return $errors;
    }

    /**
     * Depth-first walk that detects loops.
     *
     * @param array $ids
     * @param int $id
     * @param array $path Ids on the current path.
     * @param array $reached Ids reached so far.
     * @param array $a
     * @return string[]
     */
    private static function walk(array $ids, int $id, array $path, array &$reached, array $a): array {
        if ($id === -1 || !isset($ids[$id])) {
            return [];
        }
        if (isset($path[$id])) {
            return [get_string('vd_loop', 'qtype_algebrapro', $a + ['node' => $id])];
        }
        if (isset($reached[$id])) {
            // Everything behind this node was checked when another branch led to it.
            return [];
        }
        $reached[$id] = true;
        $path[$id] = true;
        $errors = [];
        foreach (['true', 'false'] as $key) {
            $errors = array_merge($errors, self::walk($ids, $ids[$id][$key]['next'], $path, $reached, $a));
        }
        return $errors;
    }
}
