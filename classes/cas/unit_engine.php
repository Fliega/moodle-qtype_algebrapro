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
 * Physical quantities with SI and common metric units.
 *
 * A quantity such as "9.81 m/s^2" or "3.6*10^3 kJ" is split into a numeric part and a
 * unit expression. Units are reduced to a factor and a dimension vector over the
 * SI base units [kg, m, s, A, K, mol, cd], so that compatible units can be compared.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class unit_engine {
    /** @var string[] Names of the base dimensions. */
    public const BASE = ['kg', 'm', 's', 'A', 'K', 'mol', 'cd'];

    /** @var array Units that take SI prefixes: symbol => [factor to SI, dimension vector]. */
    private const PREFIXABLE = [
        'm' => [1, [0, 1, 0, 0, 0, 0, 0]],
        'g' => [0.001, [1, 0, 0, 0, 0, 0, 0]],
        's' => [1, [0, 0, 1, 0, 0, 0, 0]],
        'A' => [1, [0, 0, 0, 1, 0, 0, 0]],
        'K' => [1, [0, 0, 0, 0, 1, 0, 0]],
        'mol' => [1, [0, 0, 0, 0, 0, 1, 0]],
        'cd' => [1, [0, 0, 0, 0, 0, 0, 1]],
        'N' => [1, [1, 1, -2, 0, 0, 0, 0]],
        'J' => [1, [1, 2, -2, 0, 0, 0, 0]],
        'W' => [1, [1, 2, -3, 0, 0, 0, 0]],
        'Pa' => [1, [1, -1, -2, 0, 0, 0, 0]],
        'V' => [1, [1, 2, -3, -1, 0, 0, 0]],
        'C' => [1, [0, 0, 1, 1, 0, 0, 0]],
        'Hz' => [1, [0, 0, -1, 0, 0, 0, 0]],
        'ohm' => [1, [1, 2, -3, -2, 0, 0, 0]],
        'F' => [1, [-1, -2, 4, 2, 0, 0, 0]],
        'T' => [1, [1, 0, -2, -1, 0, 0, 0]],
        'Wb' => [1, [1, 2, -2, -1, 0, 0, 0]],
        'H' => [1, [1, 2, -2, -2, 0, 0, 0]],
        'S' => [1, [-1, -2, 3, 2, 0, 0, 0]],
        'L' => [0.001, [0, 3, 0, 0, 0, 0, 0]],
        'l' => [0.001, [0, 3, 0, 0, 0, 0, 0]],
        'eV' => [1.602176634e-19, [1, 2, -2, 0, 0, 0, 0]],
        'bar' => [100000, [1, -1, -2, 0, 0, 0, 0]],
    ];

    /** @var array Units without prefixes. */
    private const PLAIN = [
        'min' => [60, [0, 0, 1, 0, 0, 0, 0]],
        'h' => [3600, [0, 0, 1, 0, 0, 0, 0]],
        'd' => [86400, [0, 0, 1, 0, 0, 0, 0]],
        't' => [1000, [1, 0, 0, 0, 0, 0, 0]],
        'Wh' => [3600, [1, 2, -2, 0, 0, 0, 0]],
        'kWh' => [3600000, [1, 2, -2, 0, 0, 0, 0]],
        'atm' => [101325, [1, -1, -2, 0, 0, 0, 0]],
        'cal' => [4.184, [1, 2, -2, 0, 0, 0, 0]],
        'kcal' => [4184, [1, 2, -2, 0, 0, 0, 0]],
        'rad' => [1, [0, 0, 0, 0, 0, 0, 0]],
        'deg' => [M_PI / 180, [0, 0, 0, 0, 0, 0, 0]],
        'rpm' => [1 / 60, [0, 0, -1, 0, 0, 0, 0]],
    ];

    /** @var array SI prefixes. */
    private const PREFIXES = [
        'T' => 1e12, 'G' => 1e9, 'M' => 1e6, 'k' => 1e3, 'h' => 1e2, 'da' => 1e1,
        'd' => 1e-1, 'c' => 1e-2, 'm' => 1e-3, 'u' => 1e-6, "\u{00B5}" => 1e-6, "\u{03BC}" => 1e-6,
        'n' => 1e-9, 'p' => 1e-12,
    ];

    /**
     * Look up a single unit symbol, with or without a prefix.
     *
     * @param string $symbol
     * @return array|null [factor, dimension vector]
     */
    public static function lookup(string $symbol): ?array {
        $symbol = str_replace("\u{03A9}", 'ohm', $symbol);
        if (isset(self::PLAIN[$symbol])) {
            return self::PLAIN[$symbol];
        }
        if (isset(self::PREFIXABLE[$symbol])) {
            return self::PREFIXABLE[$symbol];
        }
        foreach (self::PREFIXES as $prefix => $factor) {
            if (str_starts_with($symbol, $prefix)) {
                $rest = substr($symbol, strlen($prefix));
                if (isset(self::PREFIXABLE[$rest])) {
                    return [$factor * self::PREFIXABLE[$rest][0], self::PREFIXABLE[$rest][1]];
                }
            }
        }
        return null;
    }

    /**
     * Parse a unit expression such as "kg*m/s^2", "m s^-1" or "N.m".
     *
     * @param string $text
     * @return array [factor to SI, dimension vector]
     * @throws cas_exception
     */
    public static function parse_unit(string $text): array {
        $text = trim(str_replace(['·', "\u{22C5}", '.'], '*', $text));
        if ($text === '') {
            throw new cas_exception('nounits');
        }
        if (
            !preg_match_all(
                '/([*\/])?\s*([A-Za-z\x{00B5}\x{03BC}\x{03A9}]+)(?:\s*\^\s*\(?\s*(-?\d+)\s*\)?)?\s*/u',
                $text,
                $m,
                PREG_SET_ORDER
            ) || implode('', array_column($m, 0)) !== $text
        ) {
            throw new cas_exception('badunits', $text);
        }
        $factor = 1.0;
        $dims = array_fill(0, count(self::BASE), 0);
        foreach ($m as $part) {
            $unit = self::lookup($part[2]);
            if ($unit === null) {
                throw new cas_exception('unknownunit', $part[2]);
            }
            $exp = isset($part[3]) && $part[3] !== '' ? (int)$part[3] : 1;
            if ($part[1] === '/') {
                $exp = -$exp;
            }
            $factor *= $unit[0] ** $exp;
            foreach ($unit[1] as $i => $d) {
                $dims[$i] += $d * $exp;
            }
        }
        return [$factor, $dims];
    }

    /**
     * Split a quantity into its numeric text and its unit text.
     *
     * @param string $text
     * @return array [numeric text, unit text]
     * @throws cas_exception
     */
    public static function split(string $text): array {
        $text = trim(input_normalizer::normalise($text));
        // The unit part starts at the first letter that begins a valid unit expression.
        $len = strlen($text);
        for ($i = 0; $i < $len; $i++) {
            if (!ctype_alpha($text[$i]) && ord($text[$i]) < 128) {
                continue;
            }
            $unit = trim(substr($text, $i));
            try {
                self::parse_unit($unit);
            } catch (cas_exception $e) {
                continue;
            }
            $number = rtrim(trim(substr($text, 0, $i)), '* ');
            return [$number, $unit];
        }
        throw new cas_exception('nounits');
    }

    /**
     * Turn decimal commas into points. A comma after a backslash is a thin space of LaTeX.
     *
     * @param string $text
     * @return string
     */
    public static function decimal_points(string $text): string {
        return str_replace(['\\,', ','], [' ', '.'], $text);
    }

    /**
     * Parse a quantity into SI magnitude and dimensions.
     *
     * @param string $text
     * @param environment|null $env To resolve variables in the numeric part (author answers).
     * @return array [SI value, dimension vector, numeric literal, unit text, value in the given unit]
     * @throws cas_exception
     */
    public static function quantity(string $text, ?environment $env = null): array {
        [$numtext, $unittext] = self::split($text);
        if ($numtext === '') {
            throw new cas_exception('nonumber');
        }
        try {
            $node = $env ? $env->resolve(parser::parse_author(environment::unbrace($numtext)))
                : (new parser(false, []))->parse($numtext);
        } catch (cas_exception $e) {
            if ($env === null && $e->errorcode === 'unknownname') {
                // The letters belong to units that are not known, such as Nm.
                $text = trim(input_normalizer::normalise($text));
                $number = substr($text, 0, -strlen($unittext));
                throw new cas_exception('badunits', substr($text, (int)strrpos($number, $e->a['name'])));
            }
            throw $e;
        }
        $value = evaluator::try_constant($node);
        if ($value === null) {
            throw new cas_exception('nonumber');
        }
        [$factor, $dims] = self::parse_unit($unittext);
        return [$value * $factor, $dims, $numtext, $unittext, $value];
    }

    /**
     * Human-readable SI form of a dimension vector, such as kg*m/s^2.
     *
     * @param int[] $dims
     * @return string
     */
    public static function describe(array $dims): string {
        $num = [];
        $den = [];
        foreach ($dims as $i => $d) {
            if ($d > 0) {
                $num[] = self::BASE[$i] . ($d > 1 ? '^' . $d : '');
            } else if ($d < 0) {
                $den[] = self::BASE[$i] . ($d < -1 ? '^' . -$d : '');
            }
        }
        $out = $num ? implode('*', $num) : '1';
        return $den ? $out . '/' . implode('/', $den) : $out;
    }
}
