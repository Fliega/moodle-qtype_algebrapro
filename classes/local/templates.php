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

/**
 * Starter templates for new questions.
 *
 * Each template fills the question text, random variables, inputs and response trees,
 * so that authors start from a working question and adapt it.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class templates {
    /**
     * A node definition.
     *
     * @param int $id
     * @param string $test
     * @param string $sans
     * @param string $tans
     * @param array $true [score, feedback, next]
     * @param array $false [score, feedback, next]
     * @param string $options
     * @return array
     */
    private static function node(
        int $id,
        string $test,
        string $sans,
        string $tans,
        array $true,
        array $false,
        string $options = ''
    ): array {
        return [
            'id' => $id, 'test' => $test, 'sans' => $sans, 'tans' => $tans, 'options' => $options, 'quiet' => false,
            'true' => ['mode' => '=', 'score' => $true[0], 'feedback' => $true[1], 'next' => $true[2] ?? -1],
            'false' => ['mode' => '=', 'score' => $false[0], 'feedback' => $false[1], 'next' => $false[2] ?? -1],
        ];
    }

    /**
     * A one-node PRT.
     *
     * @param string $name
     * @param array[] $nodes
     * @param string $feedbackvars
     * @return array
     */
    private static function prt(string $name, array $nodes, string $feedbackvars = ''): array {
        return ['name' => $name, 'weight' => 1, 'feedbackvars' => $feedbackvars, 'first' => $nodes[0]['id'],
            'nodes' => $nodes];
    }

    /**
     * All templates, keyed by id.
     *
     * Feedback and question texts are language strings, so that templates appear in the
     * author's language.
     *
     * @return array id => [name, questiontext, randomvars, variables, inputs, prts, generalfeedback]
     */
    public static function get_all(): array {
        $s = fn(string $id, $a = null) => get_string('tpl_' . $id, 'qtype_algebrapro', $a);
        $in = fn(string $name, string $model, string $type = 'algebraic', int $size = 20) =>
            ['name' => $name, 'type' => $type, 'model' => $model, 'size' => $size, 'hint' => ''];
        return [
            'chainrule' => [
                'name' => $s('chainrule'),
                'questiontext' => $s('chainrule_text'),
                'randomvars' => "a = rand_nonzero(-5, 5)\nf = sin(a*x^2)\ndf = diff(f, x)",
                'variables' => 'x',
                'inputs' => [$in('ans1', 'df', 'algebraic', 30)],
                'prts' => [self::prt('prt1', [
                    self::node(1, 'AlgEquiv', 'ans1', 'df', [1, $s('fb_correct')], [0, '', 2]),
                    self::node(2, 'AlgEquiv', 'ans1', 'cos({a}*x^2)', [0.4, $s('chainrule_fb_inner')], [0, '', 3]),
                    self::node(3, 'AlgEquiv', 'ans1', '-df', [0.7, $s('chainrule_fb_sign')], [0, $s('fb_incorrect')]),
                ])],
                'generalfeedback' => $s('chainrule_general'),
            ],
            'polyderivative' => [
                'name' => $s('polyderivative'),
                'questiontext' => $s('polyderivative_text'),
                'randomvars' => "a = rand(2, 6)\nb = rand_nonzero(-5, 5)\nc = rand(-9, 9)\nf = a*x^2 + b*x + c",
                'variables' => 'x',
                'inputs' => [$in('ans1', 'diff(f, x)')],
                'prts' => [self::prt('prt1', [
                    self::node(1, 'Diff', 'ans1', 'diff(f, x)', [1, $s('fb_correct')], [0, $s('fb_incorrect')], 'x'),
                ])],
                'generalfeedback' => '',
            ],
            'factorise' => [
                'name' => $s('factorise'),
                'questiontext' => $s('factorise_text'),
                'randomvars' => "r1 = rand_nonzero(-6, 6)\nr2 = rand_with_prohib(-6, 6, [0, r1, -r1])\n" .
                    "p = expand((x - r1)*(x - r2))",
                'variables' => 'x',
                'inputs' => [$in('ans1', '(x - r1)*(x - r2)')],
                'prts' => [self::prt('prt1', [
                    self::node(1, 'FacForm', 'ans1', 'p', [1, $s('fb_correct')], [0, '', 2], 'x'),
                    self::node(2, 'AlgEquiv', 'ans1', 'p', [0.5, $s('factorise_fb_equiv')], [0, $s('fb_incorrect')]),
                ])],
                'generalfeedback' => '',
            ],
            'expand' => [
                'name' => $s('expand'),
                'questiontext' => $s('expand_text'),
                'randomvars' => "a = rand(2, 5)\nb = rand_nonzero(-7, 7)\np = (a*x + b)^2",
                'variables' => 'x',
                'inputs' => [$in('ans1', 'expand(p)', 'algebraic', 30)],
                'prts' => [self::prt('prt1', [
                    self::node(1, 'Expanded', 'ans1', 'p', [1, $s('fb_correct')], [0, '', 2]),
                    self::node(2, 'AlgEquiv', 'ans1', 'p', [0.5, $s('expand_fb_equiv')], [0, $s('fb_incorrect')]),
                ])],
                'generalfeedback' => '',
            ],
            'integral' => [
                'name' => $s('integral'),
                'questiontext' => $s('integral_text'),
                'randomvars' => "n = rand(2, 6)\na = rand(2, 9)\nf = a*x^n + cos(x)\nF = a*x^(n+1)/(n+1) + sin(x)",
                'variables' => 'x, c, C, k',
                'inputs' => [$in('ans1', 'F + c', 'algebraic', 30)],
                'prts' => [self::prt('prt1', [
                    self::node(1, 'Int', 'ans1', 'F', [1, $s('fb_correct')], [0, $s('integral_fb_check')], 'x'),
                ])],
                'generalfeedback' => '',
            ],
            'followthrough' => [
                'name' => $s('followthrough'),
                'questiontext' => $s('followthrough_text'),
                'randomvars' => "a = rand(2, 5)\nb = rand_nonzero(-4, 4)\nc = rand(-9, 9)\nf(t) := a*(t - b)^2 + c\n" .
                    "p = expand(f(x))",
                'variables' => 'x',
                'inputs' => [$in('ans1', 'b', 'numeric', 8), $in('ans2', 'c', 'numeric', 8)],
                'prts' => [
                    self::prt('prt1', [self::node(
                        1,
                        'AlgEquiv',
                        'ans1',
                        'b',
                        [1, $s('fb_correct')],
                        [0, $s('fb_incorrect')]
                    )]),
                    self::prt('prt2', [
                        self::node(1, 'AlgEquiv', 'ans2', 'f({ans1})', [1, $s('fb_correct')], [0, $s('fb_incorrect')]),
                    ]),
                ],
                'generalfeedback' => '',
            ],
            'matrix' => [
                'name' => $s('matrix'),
                'questiontext' => $s('matrix_text'),
                'randomvars' => "a = rand(1, 5)\nb = rand_nonzero(-4, 4)\nA = [[a, b], [0, 2]]\nB = [[1, 0], [b, a]]\n" .
                    "C = matmul(A, B)",
                'variables' => 'x',
                'inputs' => [$in('ans1', 'C', 'matrix', 30)],
                'prts' => [self::prt('prt1', [
                    self::node(1, 'MatrixEquiv', 'ans1', 'C', [1, $s('fb_correct')], [0, '', 2]),
                    self::node(
                        2,
                        'MatrixEquiv',
                        'ans1',
                        'matmul(B, A)',
                        [0.2, $s('matrix_fb_order')],
                        [0, $s('fb_incorrect')]
                    ),
                ])],
                'generalfeedback' => '',
            ],
            'units' => [
                'name' => $s('units'),
                'questiontext' => $s('units_text'),
                'randomvars' => "v = rand_with_step(12, 30, 2)\nt = rand(3, 8)\nd = v*t",
                'variables' => '',
                'inputs' => [$in('ans1', '{d} m', 'units', 15)],
                'prts' => [self::prt('prt1', [
                    self::node(1, 'Units', 'ans1', '{d} m', [1, $s('fb_correct')], [0, $s('fb_incorrect')], '0.01'),
                ])],
                'generalfeedback' => '',
            ],
            'sigfigs' => [
                'name' => $s('sigfigs'),
                'questiontext' => $s('sigfigs_text'),
                'randomvars' => "r = rand_with_step(1.2, 9.8, 0.1)\narea = pi*r^2",
                'variables' => '',
                'inputs' => [$in('ans1', 'sigfigs(area, 3)', 'numeric', 10)],
                'prts' => [self::prt('prt1', [
                    self::node(1, 'SigFigs', 'ans1', 'area', [1, $s('fb_correct')], [0, $s('fb_incorrect')], '3'),
                ])],
                'generalfeedback' => '',
            ],
            'ode' => [
                'name' => $s('ode'),
                'questiontext' => $s('ode_text'),
                'randomvars' => "k = rand(2, 5)\nw = k^2",
                'variables' => 'x, A, B',
                'inputs' => [$in('ans1', 'A*cos(k*x) + B*sin(k*x)', 'algebraic', 30)],
                'prts' => [self::prt('prt1', [
                    self::node(1, 'AlgEquiv', 'residual', '0', [0.5, '', 2], [0, $s('ode_fb_residual')]),
                    self::node(2, 'AlgEquiv', 'ans1', '0', [0, $s('ode_fb_zero')], [1, $s('fb_correct')]),
                ], 'residual = diff(ans1, x, 2) + w*ans1')],
                'generalfeedback' => '',
            ],
        ];
    }
}
