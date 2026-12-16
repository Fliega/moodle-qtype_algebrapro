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
 * Error raised by the CAS: a parse error, an unknown name or an invalid operation.
 *
 * The exception carries a language string id of qtype_algebrapro and its parameter,
 * so that the message can be shown to students and teachers in their language.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cas_exception extends \Exception {
    /**
     * Constructor.
     *
     * @param string $errorcode Language string id in qtype_algebrapro (without the "err_" prefix).
     * @param string|array|null $a Parameter for the language string.
     */
    public function __construct(
        /** @var string Language string id without prefix. */
        public readonly string $errorcode,
        /** @var string|array|null Language string parameter. */
        public readonly string|array|null $a = null,
    ) {
        parent::__construct($errorcode . ($a === null ? '' : ': ' . (is_array($a) ? json_encode($a) : $a)));
    }

    /**
     * Localised, human-readable message.
     *
     * @return string
     */
    public function get_text(): string {
        if (function_exists('get_string')) {
            return get_string('err_' . $this->errorcode, 'qtype_algebrapro', $this->a);
        }
        return $this->getMessage();
    }
}
