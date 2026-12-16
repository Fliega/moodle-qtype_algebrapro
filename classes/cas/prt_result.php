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
 * Outcome of evaluating one potential response tree.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class prt_result {
    /** @var float Score between 0 and 1. */
    public float $score = 0.0;
    /** @var string[] Feedback fragments (HTML with {var} placeholders). */
    public array $feedback = [];
    /** @var string[] Answer notes of the branches taken. */
    public array $notes = [];
    /** @var string[] Notes of the answer tests run. */
    public array $testnotes = [];
    /** @var string|null Error message, for teachers. */
    public ?string $error = null;
    /** @var environment|null Environment after the feedback variables, for substituting placeholders. */
    public ?environment $env = null;

    /**
     * Constructor.
     *
     * @param string $name PRT name.
     */
    public function __construct(
        /** @var string PRT name. */
        public readonly string $name,
    ) {
    }

    /**
     * Summary of the path through the tree, used to classify responses.
     *
     * @return string
     */
    public function path(): string {
        return implode(' | ', $this->notes);
    }
}
