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
 * Web service functions of the AlgebraPro question type (session-based AJAX only).
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'qtype_algebrapro_preview_variant' => [
        'classname' => \qtype_algebrapro\external\preview_variant::class,
        'description' => 'Evaluate one random variant of a question that is being edited and mark its model answers.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'qtype_algebrapro_stress_test' => [
        'classname' => \qtype_algebrapro\external\stress_test::class,
        'description' => 'Evaluate every random variant of a question that is being edited and report problems.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
    ],
];
