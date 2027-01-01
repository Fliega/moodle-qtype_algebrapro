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

namespace qtype_algebrapro;

use core_external\external_api;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(external\preview_variant::class)]
#[CoversClass(external\stress_test::class)]
#[CoversClass(external\editing_base::class)]
#[CoversClass(local\stress_tester::class)]
/**
 * Tests for the web services of the editing form, called the way the AJAX service calls them.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_algebrapro\external\preview_variant
 * @covers     \qtype_algebrapro\external\stress_test
 * @covers     \qtype_algebrapro\external\editing_base
 * @covers     \qtype_algebrapro\local\stress_tester
 */
final class external_test extends \advanced_testcase {
    /**
     * Arguments for a chain rule question.
     *
     * @param int $contextid
     * @param string $randomvars
     * @return array
     */
    private function args(int $contextid, string $randomvars = "a = rand_nonzero(-5, 5)\nf = sin(a*x^2)\ndf = diff(f, x)"): array {
        $node = ['id' => 1, 'test' => 'AlgEquiv', 'sans' => 'ans1', 'tans' => 'df',
            'true' => ['score' => 1, 'next' => -1], 'false' => ['score' => 0, 'next' => -1]];
        return [
            'contextid' => $contextid,
            'questiontext' => '<p>Differentiate \(\sin({a}x^2)\).</p><p>[[input:ans1]] [[validation:ans1]]</p>',
            'randomvars' => $randomvars,
            'variables' => 'x',
            'inputs' => json_encode([['name' => 'ans1', 'type' => 'algebraic', 'model' => 'df']]),
            'prts' => json_encode([['name' => 'prt1', 'nodes' => [$node]]]),
            'tolerance' => 0.00001,
        ];
    }

    public function test_preview_variant(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $_POST['sesskey'] = sesskey();
        $context = \context_system::instance();
        $response = external_api::call_external_function(
            'qtype_algebrapro_preview_variant',
            $this->args($context->id) + ['seed' => 3],
            true
        );
        $this->assertFalse($response['error'], json_encode($response));
        $data = $response['data'];
        $this->assertTrue($data['ok']);
        $this->assertSame(['a', 'f', 'df'], array_column($data['variables'], 'name'));
        $this->assertEqualsWithDelta(1.0, $data['scores'][0]['score'], 1e-9);
        $this->assertStringContainsString('ans1', $data['questiontext']);
    }

    public function test_stress_test(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $_POST['sesskey'] = sesskey();
        $context = \context_system::instance();
        $response = external_api::call_external_function(
            'qtype_algebrapro_stress_test',
            $this->args($context->id) + ['numvariants' => 50],
            true
        );
        $this->assertFalse($response['error'], json_encode($response));
        $this->assertSame(50, $response['data']['passed']);
        $this->assertSame(50, $response['data']['total']);

        // Division by zero in some variants is reported per variant.
        $response = external_api::call_external_function(
            'qtype_algebrapro_stress_test',
            $this->args($context->id, "a = rand(-2, 2)\nf = sin(x)/a\ndf = diff(f, x)") + ['numvariants' => 30],
            true
        );
        $this->assertFalse($response['error'], json_encode($response));
        $this->assertLessThan(30, $response['data']['passed']);
        $this->assertNotEmpty($response['data']['failures']);
    }

    /**
     * Messages that repeat "a<3" or "A & B" reach the author as they are.
     */
    public function test_messages_with_special_characters(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $_POST['sesskey'] = sesskey();
        foreach (["f = a<3\ndf = 2*x", "df = 2*x & 3"] as $randomvars) {
            $args = $this->args(\context_system::instance()->id, $randomvars);
            $response = external_api::call_external_function('qtype_algebrapro_preview_variant', $args + ['seed' => 1], true);
            $this->assertFalse($response['error'], json_encode($response));
            $this->assertMatchesRegularExpression('/"[<&]"/', implode($response['data']['problems']));
            $response = external_api::call_external_function('qtype_algebrapro_stress_test', $args + ['numvariants' => 2], true);
            $this->assertFalse($response['error'], json_encode($response));
            $this->assertMatchesRegularExpression('/"[<&]"/', $response['data']['failures'][0]['message']);
        }
    }

    public function test_missing_parameter(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $_POST['sesskey'] = sesskey();
        $args = $this->args(\context_system::instance()->id);
        unset($args['prts']);
        $response = external_api::call_external_function('qtype_algebrapro_stress_test', $args + ['numvariants' => 5], true);
        $this->assertTrue($response['error']);
    }

    public function test_requires_capability(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $_POST['sesskey'] = sesskey();
        $response = external_api::call_external_function(
            'qtype_algebrapro_preview_variant',
            $this->args(\context_system::instance()->id) + ['seed' => 1],
            true
        );
        $this->assertTrue($response['error']);
    }
}
