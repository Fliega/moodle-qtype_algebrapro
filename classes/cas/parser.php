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
 * Tokeniser and recursive-descent parser that turns normalised text into an AST.
 *
 * Grammar (lowest precedence first):
 *   equation := sum [ '=' sum ]
 *   sum      := product { ('+' | '-') product }
 *   product  := unary { ('*' | '/') unary | <implicit> power }
 *   unary    := ('-' | '+') unary | power
 *   power    := primary [ '^' unary ]          (right associative, -x^2 = -(x^2))
 *   primary  := number | name [ '(' args ')' ] | '(' equation ')' | '[' args ']'
 *
 * Implicit multiplication (2x, 3(x+1), (a)(b), x sin(x)) is accepted in both modes.
 * In student mode a word made of declared variables, such as xy, is split into x*y.
 *
 * Input is bounded in length and depth so that hostile responses cannot exhaust the server.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class parser {
    /** @var int Maximum length of an expression in characters. */
    public const MAXLENGTH = 4000;
    /** @var int Maximum nesting depth. */
    private const MAXDEPTH = 120;

    /** @var array Tokens: [type, text, position]. */
    private array $tokens = [];
    /** @var int Current token index. */
    private int $pos = 0;
    /** @var int Current recursion depth. */
    private int $depth = 0;

    /**
     * Constructor.
     *
     * @param bool $author True for question author expressions (author functions allowed, no word splitting).
     * @param string[]|null $symbols Allowed symbol names (student mode), or null to accept any name.
     * @param string[] $userfunctions Names of functions defined by the question author.
     */
    public function __construct(
        /** @var bool Author mode. */
        private readonly bool $author = true,
        /** @var string[]|null Allowed symbols or null. */
        private readonly ?array $symbols = null,
        /** @var string[] User-defined function names. */
        private readonly array $userfunctions = [],
    ) {
    }

    /**
     * Parse an expression in author mode, accepting any symbol.
     *
     * Results are cached for the request, because question text, model answers
     * and PRT nodes are parsed again and again for every response.
     *
     * @param string $text
     * @param string[] $userfunctions
     * @return node
     * @throws cas_exception
     */
    public static function parse_author(string $text, array $userfunctions = []): node {
        static $cache = [];
        $key = $text . '|' . implode(',', $userfunctions);
        if (isset($cache[$key])) {
            return $cache[$key];
        }
        if (count($cache) > 2000) {
            $cache = [];
        }
        $parser = new parser(true, null, $userfunctions);
        return $cache[$key] = $parser->parse($text);
    }

    /**
     * Parse an expression.
     *
     * @param string $text Already normalised text.
     * @param bool $typed False for a value that was calculated and stored, which may be longer than what people type.
     * @return node
     * @throws cas_exception
     */
    public function parse(string $text, bool $typed = true): node {
        $text = trim($text);
        if ($text === '') {
            throw new cas_exception('empty');
        }
        if ($typed && strlen($text) > self::MAXLENGTH) {
            throw new cas_exception('toolong', (string)self::MAXLENGTH);
        }
        $this->check_brackets($text);
        $this->tokens = $this->tokenise($text);
        $this->pos = 0;
        $this->depth = 0;
        $node = $this->parse_equation();
        if ($this->pos < count($this->tokens)) {
            $tok = $this->tokens[$this->pos];
            throw new cas_exception('unexpected', $tok[1]);
        }
        return $node;
    }

    /**
     * Check that brackets are balanced, with a message that names the problem.
     *
     * @param string $text
     * @throws cas_exception
     */
    private function check_brackets(string $text): void {
        $stack = [];
        $pairs = [')' => '(', ']' => '['];
        $len = strlen($text);
        for ($i = 0; $i < $len; $i++) {
            $c = $text[$i];
            if ($c === '(' || $c === '[') {
                $stack[] = $c;
            } else if ($c === ')' || $c === ']') {
                if (!$stack) {
                    throw new cas_exception('unopened', $c);
                }
                $open = array_pop($stack);
                if ($open !== $pairs[$c]) {
                    throw new cas_exception('mismatched', $open . $c);
                }
            }
        }
        if ($stack) {
            throw new cas_exception('unclosed', end($stack));
        }
    }

    /**
     * Split text into tokens.
     *
     * @param string $text
     * @return array
     * @throws cas_exception
     */
    private function tokenise(string $text): array {
        $tokens = [];
        $len = strlen($text);
        $i = 0;
        while ($i < $len) {
            $c = $text[$i];
            if ($c === ' ' || $c === "\t" || $c === "\n" || $c === "\r") {
                $i++;
                continue;
            }
            if (ctype_digit($c) || ($c === '.' && $i + 1 < $len && ctype_digit($text[$i + 1]))) {
                if (!preg_match('/\G(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+(?![A-Za-z_]))?/', $text, $m, 0, $i)) {
                    throw new cas_exception('unexpected', $c);
                }
                $tokens[] = ['num', $m[0], $i];
                $i += strlen($m[0]);
                continue;
            }
            if (ctype_alpha($c) || $c === '_' || $c === '%') {
                preg_match('/\G%?[A-Za-z_][A-Za-z0-9_]*/', $text, $m, 0, $i);
                if (!$m) {
                    throw new cas_exception('unexpected', $c);
                }
                $name = ltrim($m[0], '%');
                $tokens[] = ['id', $name, $i];
                $i += strlen($m[0]);
                continue;
            }
            if ($c === '*' && $i + 1 < $len && $text[$i + 1] === '*') {
                $tokens[] = ['op', '^', $i];
                $i += 2;
                continue;
            }
            if (strpos('+-*/^', $c) !== false) {
                $tokens[] = ['op', $c, $i];
                $i++;
                continue;
            }
            if (strpos('()[],=', $c) !== false) {
                $tokens[] = [$c, $c, $i];
                $i++;
                continue;
            }
            throw new cas_exception('badchar', mb_substr(mb_strcut($text, $i), 0, 1));
        }
        return $this->split_words($tokens);
    }

    /**
     * In student mode, split words such as "xy" or "xsin" into known names.
     *
     * @param array $tokens
     * @return array
     * @throws cas_exception
     */
    private function split_words(array $tokens): array {
        $out = [];
        $count = count($tokens);
        for ($t = 0; $t < $count; $t++) {
            $tok = $tokens[$t];
            if ($tok[0] !== 'id') {
                $out[] = $tok;
                continue;
            }
            $name = $tok[1];
            $nextisparen = ($tokens[$t + 1][0] ?? '') === '(';
            if ($this->is_known_name($name, $nextisparen)) {
                $out[] = $tok;
                continue;
            }
            if ($this->symbols === null) {
                $out[] = $tok;
                continue;
            }
            $parts = $this->split_word($name, $nextisparen);
            if ($parts === null) {
                if (preg_match('/^([A-Za-z]+)(\d+)$/', $name, $m) && $this->is_known_name($m[1], false)) {
                    throw new cas_exception('digitafter', ['name' => $m[1], 'digits' => $m[2]]);
                }
                if (functions::is_function($name, $this->author) || in_array($name, $this->userfunctions, true)) {
                    throw new cas_exception('needbrackets', $name);
                }
                throw new cas_exception('unknownname', ['name' => $name,
                    'allowed' => implode(', ', $this->symbols) ?: '-']);
            }
            foreach ($parts as $part) {
                $out[] = ['id', $part, $tok[2]];
            }
        }
        return $out;
    }

    /**
     * Is a name known as a symbol, constant or (when followed by a bracket) a function?
     *
     * @param string $name
     * @param bool $asfunction
     * @return bool
     */
    private function is_known_name(string $name, bool $asfunction): bool {
        if ($asfunction && (functions::is_function($name, $this->author) || in_array($name, $this->userfunctions, true))) {
            return true;
        }
        if ($this->symbols === null) {
            return true;
        }
        return in_array($name, $this->symbols, true) || array_key_exists($name, functions::CONSTANTS);
    }

    /**
     * Split a word into a sequence of allowed symbols, optionally ending with a function name.
     *
     * @param string $word
     * @param bool $endsasfunction The word is followed by an opening bracket.
     * @return string[]|null
     */
    private function split_word(string $word, bool $endsasfunction): ?array {
        $n = strlen($word);
        $names = array_flip($this->symbols) + functions::CONSTANTS;
        $longest = max(array_map(fn($name) => strlen((string)$name), array_keys($names)));
        // Dynamic programming over prefixes: $count[$i] is the smallest number of parts for the first $i
        // characters, and $from[$i] the position where the last of these parts starts.
        $count = [0 => 0];
        $from = [];
        for ($i = 0; $i < $n; $i++) {
            if (!isset($count[$i])) {
                continue;
            }
            $ends = range($i + 1, min($n, $i + $longest));
            if ($endsasfunction && end($ends) !== $n) {
                $ends[] = $n;
            }
            foreach ($ends as $j) {
                $part = substr($word, $i, $j - $i);
                $ok = isset($names[$part])
                    || ($endsasfunction && $j === $n && functions::is_function($part, $this->author));
                if ($ok && (!isset($count[$j]) || $count[$j] > $count[$i] + 1)) {
                    $count[$j] = $count[$i] + 1;
                    $from[$j] = $i;
                }
            }
        }
        if (!isset($count[$n])) {
            return null;
        }
        $parts = [];
        for ($j = $n; $j > 0; $j = $from[$j]) {
            $parts[] = substr($word, $from[$j], $j - $from[$j]);
        }
        return array_reverse($parts);
    }

    /**
     * Current token or null.
     *
     * @return array|null
     */
    private function peek(): ?array {
        return $this->tokens[$this->pos] ?? null;
    }

    /**
     * Consume a token of the given type.
     *
     * @param string $type
     * @return array
     * @throws cas_exception
     */
    private function expect(string $type): array {
        $tok = $this->peek();
        if ($tok === null) {
            throw new cas_exception('unexpectedend');
        }
        if ($tok[0] !== $type) {
            throw new cas_exception('unexpected', $tok[1]);
        }
        $this->pos++;
        return $tok;
    }

    /**
     * Parse an equation or plain expression.
     *
     * @return node
     */
    private function parse_equation(): node {
        $lhs = $this->parse_sum();
        $tok = $this->peek();
        if ($tok !== null && $tok[0] === '=') {
            $this->pos++;
            $rhs = $this->parse_sum();
            return new node(node::EQ, null, [$lhs, $rhs]);
        }
        return $lhs;
    }

    /**
     * Parse a sum or difference.
     *
     * @return node
     */
    private function parse_sum(): node {
        $left = $this->parse_product();
        while (($tok = $this->peek()) !== null && $tok[0] === 'op' && ($tok[1] === '+' || $tok[1] === '-')) {
            $this->pos++;
            $right = $this->parse_product();
            $left = node::op($tok[1], $left, $right);
        }
        return $left;
    }

    /**
     * Parse a product or quotient, including implicit multiplication.
     *
     * @return node
     */
    private function parse_product(): node {
        $left = $this->parse_unary();
        while (($tok = $this->peek()) !== null) {
            if ($tok[0] === 'op' && ($tok[1] === '*' || $tok[1] === '/')) {
                $this->pos++;
                $right = $this->parse_unary();
                $left = node::op($tok[1], $left, $right);
            } else if ($tok[0] === 'num' || $tok[0] === 'id' || $tok[0] === '(') {
                if ($tok[0] === 'num' && $this->tokens[$this->pos - 1][0] === 'num') {
                    throw new cas_exception('twonumbers', $this->tokens[$this->pos - 1][1] . ' ' . $tok[1]);
                }
                $right = $this->parse_power();
                $left = node::op('*', $left, $right);
            } else {
                break;
            }
        }
        return $left;
    }

    /**
     * Parse unary plus and minus.
     *
     * @return node
     */
    private function parse_unary(): node {
        $tok = $this->peek();
        if ($tok !== null && $tok[0] === 'op' && ($tok[1] === '-' || $tok[1] === '+')) {
            $this->pos++;
            $this->enter();
            $arg = $this->parse_unary();
            $this->depth--;
            return $tok[1] === '-' ? node::neg($arg) : $arg;
        }
        return $this->parse_power();
    }

    /**
     * Parse a power (right associative).
     *
     * @return node
     */
    private function parse_power(): node {
        $base = $this->parse_primary();
        $tok = $this->peek();
        if ($tok !== null && $tok[0] === 'op' && $tok[1] === '^') {
            $this->pos++;
            $this->enter();
            $exp = $this->parse_unary();
            $this->depth--;
            return node::op('^', $base, $exp);
        }
        return $base;
    }

    /**
     * Track recursion depth.
     *
     * @throws cas_exception
     */
    private function enter(): void {
        if (++$this->depth > self::MAXDEPTH) {
            throw new cas_exception('toodeep');
        }
    }

    /**
     * Parse a number, name, function call, bracketed expression or list.
     *
     * @return node
     */
    private function parse_primary(): node {
        $tok = $this->peek();
        if ($tok === null) {
            throw new cas_exception('unexpectedend');
        }
        $this->enter();
        try {
            switch ($tok[0]) {
                case 'num':
                    $this->pos++;
                    return node::num((float)$tok[1], $tok[1]);
                case 'id':
                    $this->pos++;
                    return $this->parse_name($tok[1]);
                case '(':
                    $this->pos++;
                    $inner = $this->parse_equation();
                    $this->expect(')');
                    return $inner;
                case '[':
                    $this->pos++;
                    $items = $this->parse_args(']');
                    return node::list($items);
                case 'op':
                    throw new cas_exception('missingoperand', $tok[1]);
                default:
                    throw new cas_exception('unexpected', $tok[1]);
            }
        } finally {
            $this->depth--;
        }
    }

    /**
     * Parse a name: a function call or a symbol.
     *
     * @param string $name
     * @return node
     */
    private function parse_name(string $name): node {
        $next = $this->peek();
        $canonical = functions::canonical($name);
        $isuser = in_array($name, $this->userfunctions, true);
        $isfunction = $isuser || functions::is_function($name, $this->author);
        if ($next !== null && $next[0] === '(' && $isfunction) {
            $this->pos++;
            $args = $this->parse_args(')');
            if (!$isuser) {
                [$min, $max] = functions::arity($canonical, $this->author);
                if (count($args) < $min || count($args) > $max) {
                    throw new cas_exception('arity', ['name' => $canonical, 'count' => count($args)]);
                }
                $name = $canonical;
            }
            return node::fn($name, ...$args);
        }
        if ($next !== null && $next[0] === '(' && $this->symbols === null && !$isfunction) {
            // In author expressions an unknown name before a bracket is a typo or an unsupported function,
            // never a silent product.
            throw new cas_exception('unknownfunction', $name);
        }
        if ($isfunction && !$isuser && $this->symbols !== null && !in_array($name, $this->symbols, true)) {
            throw new cas_exception('needbrackets', $name);
        }
        return node::sym($name);
    }

    /**
     * Parse a comma-separated argument list up to a closing token.
     *
     * @param string $close
     * @return node[]
     */
    private function parse_args(string $close): array {
        $args = [];
        $tok = $this->peek();
        if ($tok !== null && $tok[0] === $close) {
            $this->pos++;
            return $args;
        }
        while (true) {
            $args[] = $this->parse_equation();
            $tok = $this->peek();
            if ($tok === null) {
                throw new cas_exception('unexpectedend');
            }
            if ($tok[0] === ',') {
                $this->pos++;
                continue;
            }
            $this->expect($close);
            return $args;
        }
    }
}
