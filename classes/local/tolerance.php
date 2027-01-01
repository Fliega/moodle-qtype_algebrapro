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
 * Reading and writing numerical tolerances.
 *
 * PHP prints small floats in exponent form (0.00001 becomes "1.0E-5"), which Moodle's PARAM_FLOAT check
 * then reports as changed. Tolerances are therefore always shown in plain decimal form.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class tolerance {
    /** @var float Tolerance used when nothing valid is configured. */
    public const DEFAULT = 0.00001;
    /** @var float Smallest value the database field can hold. */
    public const SMALLEST = 0.00000001;

    /**
     * Plain decimal text for a tolerance, without exponent or trailing zeros.
     *
     * @param float $value Tolerance.
     * @return string Such as "0.00001".
     */
    public static function format(float $value): string {
        $text = rtrim(rtrim(sprintf('%.10F', $value), '0'), '.');
        return $text === '' ? '0' : $text;
    }

    /**
     * Read a tolerance typed by a person.
     *
     * Accepts "0.00001", "1e-5" and a decimal comma ("0,01").
     *
     * @param string $text Typed value.
     * @return float|null The value, or null when it is not a number from SMALLEST to less than 1.
     */
    public static function parse(string $text): ?float {
        $text = str_replace(',', '.', trim($text));
        if (!preg_match('/^\+?(\d+\.?\d*|\.\d+)([eE][-+]?\d+)?$/', $text)) {
            return null;
        }
        $value = (float)$text;
        return ($value >= self::SMALLEST && $value < 1) ? $value : null;
    }
}
