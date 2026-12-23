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
 * Limits the work one calculation may cause.
 *
 * The length of an answer says little about the effort it takes to differentiate or expand it.
 * The algebra classes therefore report what they do in units of about one processed tree node,
 * and the calculation ends with the error "toolarge" when the budget is used up. Units are counted
 * instead of seconds, so that the grade of an answer does not depend on the load of the server.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class budget {
    /** @var int Units for one calculation, enough for the inverse of a 6x6 matrix of polynomials. */
    public const MAXWORK = 2000000;

    /** @var int Units for one answer test. Answers with several hundred nodes stay far below. */
    public const TESTWORK = 400000;

    /** @var int|null Units left, or null when no calculation is running. */
    private static ?int $left = null;

    /**
     * Is a calculation with a budget running?
     *
     * @return bool
     */
    public static function active(): bool {
        return self::$left !== null;
    }

    /**
     * Run a calculation with a budget. A calculation inside another one shares the budget of the outer one.
     *
     * @param callable $calculation
     * @param int $units Units of work allowed.
     * @return mixed Result of the calculation.
     * @throws cas_exception
     */
    public static function run(callable $calculation, int $units = self::MAXWORK): mixed {
        if (self::$left !== null) {
            return $calculation();
        }
        self::$left = $units;
        try {
            return $calculation();
        } finally {
            self::$left = null;
        }
    }

    /**
     * Report work. Does nothing outside a calculation.
     *
     * @param int $units
     * @throws cas_exception When the budget is used up.
     */
    public static function spend(int $units = 1): void {
        if (self::$left === null) {
            return;
        }
        self::$left -= $units;
        if (self::$left < 0) {
            throw new cas_exception('toolarge');
        }
    }

    /**
     * Run an optional part of a calculation, such as the search for a more helpful feedback text.
     *
     * The part may use half of the units that are left, so that the rest of the calculation can still finish.
     *
     * @param callable $part
     * @return mixed Result of the part, or null if it was too much work.
     * @throws cas_exception
     */
    public static function attempt(callable $part): mixed {
        $before = self::$left ?? self::MAXWORK;
        $share = intdiv($before, 2);
        $running = self::active();
        self::$left = $share;
        try {
            return $part();
        } catch (cas_exception $e) {
            if ($e->errorcode !== 'toolarge') {
                throw $e;
            }
            return null;
        } finally {
            self::$left = $running ? $before - $share + max(0, self::$left) : null;
        }
    }
}
