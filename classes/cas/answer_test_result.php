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
 * Outcome of one answer test.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class answer_test_result {
    /**
     * Constructor.
     *
     * @param bool $result Did the test pass?
     * @param string $note Short machine-readable note, such as ATFacForm_notfactored.
     * @param string|null $feedback Language string id (qtype_algebrapro, prefix "atfb_") for automatic feedback.
     * @param string|array|null $a Parameter for the feedback string.
     * @param bool $error The test could not run (invalid teacher answer); the branch is still taken as false.
     * @param string|null $errortext Explanation of the error for the question author, naming the node, field and reason.
     */
    public function __construct(
        /** @var bool Test result. */
        public readonly bool $result,
        /** @var string Answer note. */
        public readonly string $note,
        /** @var string|null Feedback string id. */
        public readonly ?string $feedback = null,
        /** @var string|array|null Feedback parameter. */
        public readonly string|array|null $a = null,
        /** @var bool Error flag. */
        public readonly bool $error = false,
        /** @var string|null Explanation of the error for the question author. */
        public readonly ?string $errortext = null,
    ) {
    }

    /**
     * Localised automatic feedback, or an empty string.
     *
     * @return string
     */
    public function feedback_text(): string {
        if ($this->feedback === null) {
            return '';
        }
        if (function_exists('get_string')) {
            return get_string('atfb_' . $this->feedback, 'qtype_algebrapro', $this->a);
        }
        return $this->feedback;
    }
}
