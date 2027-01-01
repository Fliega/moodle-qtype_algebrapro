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
 * Parser for student answers in the browser, used for the live preview and syntax hints.
 *
 * It follows the rules of the server parser (qtype_algebrapro\cas\parser): implicit
 * multiplication, splitting of known variable names (xy is x*y), decimal commas and the
 * same error codes, so the hints match what the server says after submitting. The server
 * always checks the answer again; this parser only gives faster feedback.
 *
 * @module     qtype_algebrapro/mathparser
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/* eslint-disable complexity */

/** @type {Object<string, number[]>} Functions students may use, with their minimum and maximum arity. */
const FUNCTIONS = {
    sin: [1, 1], cos: [1, 1], tan: [1, 1], sec: [1, 1], csc: [1, 1], cot: [1, 1],
    asin: [1, 1], acos: [1, 1], atan: [1, 1], sinh: [1, 1], cosh: [1, 1], tanh: [1, 1],
    asinh: [1, 1], acosh: [1, 1], atanh: [1, 1], sqrt: [1, 1], ln: [1, 1], log: [1, 2], log10: [1, 1],
    exp: [1, 1], abs: [1, 1],
};

/** @type {Object<string, string>} Alternative function names. */
const ALIASES = {
    arcsin: 'asin', arccos: 'acos', arctan: 'atan', cosec: 'csc', cotan: 'cot', lg: 'log10',
    arsinh: 'asinh', arcosh: 'acosh', artanh: 'atanh',
};

/** @type {string[]} Named constants. */
const CONSTANTS = ['pi', 'e', 'inf'];

/** @type {string[]} Greek letters printed as symbols. */
const GREEK = ['alpha', 'beta', 'gamma', 'delta', 'theta', 'lambda', 'mu', 'omega', 'phi', 'sigma', 'tau', 'rho'];

const MAXLENGTH = 4000;
const MAXDEPTH = 120;

/**
 * Error with a language string id (err_<code>) and its parameter.
 */
class ParseError extends Error {
    /**
     * @param {string} code
     * @param {*} a
     */
    constructor(code, a = null) {
        super(code);
        this.code = code;
        this.a = a;
    }
}

/**
 * Canonical function name, or null.
 *
 * @param {string} name
 * @returns {string|null}
 */
const functionName = (name) => {
    const n = ALIASES[name] || name;
    return FUNCTIONS[n] ? n : null;
};

/** @type {Object<string, string>} Characters that stand for plain syntax, as in the server normaliser. */
const UNICODE = {
    '\u2212': '-', '\u2013': '-', '\u2014': '-', '\u00D7': '*', '\u00B7': '*', '\u22C5': '*', '\u2217': '*',
    '\u00F7': '/', '\u2215': '/', '\u03C0': 'pi', '\u221E': 'inf', '\u2062': '*',
    '\u221A(': 'sqrt(', '\uFF08': '(', '\uFF09': ')', '\uFF0C': ',',
};

/** @type {string} Raised digits, each at the place of its value. */
const RAISED = '\u2070\u00B9\u00B2\u00B3\u2074\u2075\u2076\u2077\u2078\u2079';

/**
 * Write raised digits as a power. Digits next to each other are one exponent: x¹² is x^12.
 *
 * The exponent gets brackets when it is negative, or when the text after it could be read as part of the number.
 *
 * @param {string} text
 * @returns {string}
 */
const superscripts = (text) => text.replace(new RegExp(`([\\u207A\\u207B]?)([${RAISED}]+)(?=([0-9.eE]?))`, 'g'),
    (all, sign, digits, next) => {
        const exponent = (sign === '\u207B' ? '-' : '') + [...digits].map((c) => RAISED.indexOf(c)).join('');
        return sign === '\u207B' || next ? `^(${exponent})` : `^${exponent}`;
    });

/**
 * Position of the bracket that closes the one at a position, or -1.
 *
 * @param {string} t
 * @param {number} pos Position of the opening bracket.
 * @param {string} open
 * @param {string} close
 * @returns {number}
 */
const closing = (t, pos, open, close) => {
    let depth = 0;
    for (let i = pos; i < t.length; i++) {
        if (t[i] === open) {
            depth++;
        } else if (t[i] === close && --depth === 0) {
            return i;
        }
    }
    return -1;
};

/**
 * Replace the first fraction whose braces are complete.
 *
 * @param {string} t
 * @returns {string}
 */
const replaceFraction = (t) => {
    const m = /\\[dt]?frac\s*\{/.exec(t);
    if (!m) {
        return t;
    }
    const a = m.index + m[0].length - 1;
    const aEnd = closing(t, a, '{', '}');
    if (aEnd < 0) {
        return t;
    }
    let b = aEnd + 1;
    while (t[b] === ' ') {
        b++;
    }
    const bEnd = t[b] === '{' ? closing(t, b, '{', '}') : -1;
    if (bEnd < 0) {
        return t;
    }
    return t.slice(0, m.index) + '((' + t.slice(a + 1, aEnd) + ')/(' + t.slice(b + 1, bEnd) + '))' + t.slice(bEnd + 1);
};

/**
 * Replace the first root whose braces are complete.
 *
 * @param {string} t
 * @returns {string}
 */
const replaceRoot = (t) => {
    const m = /\\sqrt\s*(\[[^\]]*\])?\s*\{/.exec(t);
    if (!m) {
        return t;
    }
    const a = m.index + m[0].length - 1;
    const end = closing(t, a, '{', '}');
    if (end < 0) {
        return t;
    }
    const index = (m[1] || '').replace(/^[[\] ]+|[[\] ]+$/g, '');
    const inner = t.slice(a + 1, end);
    const root = index === '' ? 'sqrt(' + inner + ')' : '((' + inner + ')^(1/(' + index + ')))';
    return t.slice(0, m.index) + root + t.slice(end + 1);
};

/**
 * Translate common LaTeX into plain syntax.
 *
 * @param {string} text
 * @returns {string}
 */
const fromLatex = (text) => {
    let t = text.replace(/^\s*(?:\$\$?|\\\(|\\\[)(.*?)(?:\$\$?|\\\)|\\\])\s*$/s, '$1');
    t = t.replace(/\\(left|right|big|Big|displaystyle)/g, '');
    t = t.replace(/\\(cdot|times|ast)/g, '*').replace(/\\div/g, '/');
    t = t.replace(/\\[,;:! ]/g, ' ');
    t = t.replace(/\\(?:mathrm|operatorname|text|mathit)\s*\{([^{}]*)\}/g, '$1');
    t = t.replace(/infty/g, 'inf');
    // Fractions and roots can be nested: one is replaced at a time.
    for (let guard = 0; guard < 50; guard++) {
        const before = t;
        t = replaceFraction(t);
        t = t === before ? replaceRoot(t) : t;
        if (t === before) {
            break;
        }
    }
    return t.replace(/\\([a-zA-Z]+)/g, '$1').replace(/\{/g, '(').replace(/\}/g, ')');
};

/**
 * Replace decimal commas, except between list items and function arguments.
 *
 * @param {string} t
 * @returns {string}
 */
const decimalCommas = (t) => {
    const stack = [];
    let out = '';
    for (let i = 0; i < t.length; i++) {
        const c = t[i];
        if (c === '(' || c === '[') {
            // Only log has more than one argument. Its power is written before the bracket: log^2(8,2).
            const call = /log\s*(\^\s*(\(\s*\d+\s*\)|\d+)\s*)?$/.test(t.slice(Math.max(0, i - 40), i));
            stack.push(c === '[' || call ? 'args' : 'group');
        } else if (c === ')' || c === ']') {
            stack.pop();
        }
        const decimal = c === ',' && /\d/.test(t[i - 1] || '') && /\d/.test(t[i + 1] || '')
            && (stack.length === 0 || stack[stack.length - 1] === 'group');
        out += decimal ? '.' : c;
    }
    return out;
};

/**
 * Rewrite sin^2(x) as (sin(x))^2 and sin^-1(x) as asin(x).
 *
 * @param {string} text
 * @returns {string}
 */
const functionPowers = (text) => {
    let t = text.replace(/\b(sin|cos|tan|sinh|cosh|tanh)\s*\^\s*\(?\s*-\s*1\s*\)?\s*(?=\()/g, 'a$1');
    for (let guard = 0; guard < 20; guard++) {
        const m = /\b(sin|cos|tan|sec|csc|cot|sinh|cosh|tanh|ln|log)\s*\^\s*(\(\s*\d+\s*\)|\d+)\s*\(/.exec(t);
        if (!m) {
            break;
        }
        const open = m.index + m[0].length - 1;
        const end = closing(t, open, '(', ')');
        if (end < 0) {
            break;
        }
        t = t.slice(0, m.index) + '(' + m[1] + t.slice(open, end + 1) + ')^' + m[2].replace(/[() ]/g, '') + t.slice(end + 1);
    }
    return t;
};

/**
 * Same clean-up as the server normaliser: unicode operators, simple LaTeX, decimal commas, powers of functions.
 *
 * @param {string} text
 * @param {boolean} decimalComma
 * @returns {string}
 */
export const normalise = (text, decimalComma) => {
    let t = superscripts(String(text)).replace(/\u221A\(|[\u0080-\uFFFF]/g, (c) => (UNICODE[c] === undefined ? c : UNICODE[c]));
    // Characters without a width go, every kind of space becomes a plain one.
    t = t.replace(/[\u200B-\u200D\u2060\u2061\uFEFF]/g, '').replace(/\s/g, ' ');
    if (/[\\${]/.test(t)) {
        t = fromLatex(t);
    }
    if (decimalComma) {
        t = decimalCommas(t);
    }
    return functionPowers(t).replace(/\s+/g, ' ').trim();
};

/**
 * Check that brackets are balanced, with the same messages as the server.
 *
 * @param {string} t
 */
const checkBrackets = (t) => {
    const pairs = {')': '(', ']': '['};
    const stack = [];
    for (const c of t) {
        if (c === '(' || c === '[') {
            stack.push(c);
        } else if (c === ')' || c === ']') {
            if (!stack.length) {
                throw new ParseError('unopened', c);
            }
            const open = stack.pop();
            if (open !== pairs[c]) {
                throw new ParseError('mismatched', open + c);
            }
        }
    }
    if (stack.length) {
        throw new ParseError('unclosed', stack[stack.length - 1]);
    }
};

/**
 * Split text into tokens.
 *
 * @param {string} t
 * @returns {Array<{type: string, value: string}>}
 */
const tokenise = (t) => {
    const tokens = [];
    const re = /(?:((?:\d+\.?\d*|\.\d+)(?:[eE][-+]?\d+(?![A-Za-z_]))?)|%?([A-Za-z_][A-Za-z0-9_]*)|(\*\*|[-+*/^(),=[\]]))/y;
    let pos = 0;
    while (pos < t.length) {
        if (/\s/.test(t[pos])) {
            pos++;
            continue;
        }
        re.lastIndex = pos;
        const m = re.exec(t);
        if (!m) {
            throw new ParseError('badchar', String.fromCodePoint(t.codePointAt(pos)));
        }
        if (m[1] !== undefined) {
            tokens.push({type: 'num', value: m[1]});
        } else if (m[2] !== undefined) {
            tokens.push({type: 'id', value: m[2]});
        } else {
            tokens.push({type: 'op', value: m[3] === '**' ? '^' : m[3]});
        }
        pos = re.lastIndex;
    }
    return tokens;
};

/**
 * Recursive descent parser producing a small tree.
 */
class Parser {
    /**
     * @param {Array} tokens
     * @param {string[]} variables Allowed variable names.
     */
    constructor(tokens, variables) {
        this.variables = variables;
        this.tokens = this.splitWords(tokens);
        this.pos = 0;
        this.depth = 0;
    }

    /**
     * Split words such as "xy" or "xsin" into tokens of their own, so that 2xy^2 is 2*x*y^2.
     *
     * @param {Array} tokens
     * @returns {Array}
     */
    splitWords(tokens) {
        const out = [];
        tokens.forEach((token, i) => {
            const next = tokens[i + 1];
            const call = next !== undefined && next.type === 'op' && next.value === '(';
            const name = token.value;
            if (token.type !== 'id' || this.isKnown(name) || (call && functionName(name))) {
                out.push(token);
                return;
            }
            const parts = this.split(name, call);
            if (!parts) {
                const m = /^([A-Za-z]+)(\d+)$/.exec(name);
                if (m && this.isKnown(m[1])) {
                    throw new ParseError('digitafter', {name: m[1], digits: m[2]});
                }
                if (functionName(name)) {
                    throw new ParseError('needbrackets', name);
                }
                throw new ParseError('unknownname', {name: name, allowed: this.variables.join(', ') || '-'});
            }
            parts.forEach((part) => out.push({type: 'id', value: part}));
        });
        return out;
    }

    /**
     * Split a word into the smallest number of known names, ending with a function name before a bracket.
     *
     * @param {string} word
     * @param {boolean} call Whether an opening bracket follows.
     * @returns {string[]|null}
     */
    split(word, call) {
        const best = [[]];
        for (let i = 0; i < word.length; i++) {
            for (let j = i + 1; best[i] && j <= word.length; j++) {
                const part = word.slice(i, j);
                const known = this.isKnown(part) || (call && j === word.length && functionName(part));
                if (known && (!best[j] || best[j].length > best[i].length + 1)) {
                    best[j] = [...best[i], part];
                }
            }
        }
        return best[word.length] || null;
    }

    /**
     * Track the depth of nesting, with the same limit as the server.
     */
    enter() {
        if (++this.depth > MAXDEPTH) {
            throw new ParseError('toodeep');
        }
    }

    /**
     * @returns {Object|undefined}
     */
    peek() {
        return this.tokens[this.pos];
    }

    /**
     * @param {string} value
     * @returns {boolean}
     */
    isOp(value) {
        const t = this.peek();
        return t !== undefined && t.type === 'op' && t.value === value;
    }

    /**
     * @param {string} value
     */
    expect(value) {
        if (!this.isOp(value)) {
            const t = this.peek();
            throw t ? new ParseError('unexpected', t.value) : new ParseError('unexpectedend');
        }
        this.pos++;
    }

    /**
     * @returns {Object}
     */
    parseAll() {
        if (!this.tokens.length) {
            throw new ParseError('empty');
        }
        const node = this.parseEquation();
        const t = this.peek();
        if (t) {
            throw new ParseError('unexpected', t.value);
        }
        return node;
    }

    /**
     * An equation or a plain expression.
     *
     * @returns {Object}
     */
    parseEquation() {
        const left = this.parseSum();
        if (!this.isOp('=')) {
            return left;
        }
        this.pos++;
        return {type: 'eq', args: [left, this.parseSum()]};
    }

    /**
     * @returns {Object}
     */
    parseSum() {
        let left = this.parseProduct();
        while (this.isOp('+') || this.isOp('-')) {
            const op = this.peek().value;
            this.pos++;
            const right = this.parseProduct();
            left = {type: op === '+' ? 'add' : 'sub', args: [left, right]};
        }
        return left;
    }

    /**
     * @returns {boolean} Whether the next token starts a factor that multiplies implicitly.
     */
    startsFactor() {
        const t = this.peek();
        if (t === undefined) {
            return false;
        }
        return t.type === 'num' || t.type === 'id' || (t.type === 'op' && t.value === '(');
    }

    /**
     * @returns {Object}
     */
    parseProduct() {
        let left = this.parseUnary();
        for (;;) {
            if (this.isOp('*') || this.isOp('/')) {
                const op = this.peek().value;
                this.pos++;
                    const right = this.parseUnary();
                left = {type: op === '*' ? 'mul' : 'div', args: [left, right]};
            } else if (this.startsFactor()) {
                const next = this.peek();
                const previous = this.tokens[this.pos - 1];
                if (next.type === 'num' && previous.type === 'num') {
                    throw new ParseError('twonumbers', previous.value + ' ' + next.value);
                }
                left = {type: 'mul', args: [left, this.parsePower()]};
            } else {
                return left;
            }
        }
    }

    /**
     * @returns {Object}
     */
    parseUnary() {
        if (!this.isOp('-') && !this.isOp('+')) {
            return this.parsePower();
        }
        const op = this.peek().value;
        this.pos++;
        this.enter();
        const arg = this.parseUnary();
        this.depth--;
        return op === '-' ? {type: 'neg', args: [arg]} : arg;
    }

    /**
     * @returns {Object}
     */
    parsePower() {
        const base = this.parsePrimary();
        if (this.isOp('^')) {
            this.pos++;
            this.enter();
            const exponent = this.parseUnary();
            this.depth--;
            return {type: 'pow', args: [base, exponent]};
        }
        return base;
    }

    /**
     * @returns {Object}
     */
    parsePrimary() {
        this.enter();
        const node = this.parseAtom();
        this.depth--;
        return node;
    }

    /**
     * @returns {Object}
     */
    parseAtom() {
        const t = this.peek();
        if (!t) {
            throw new ParseError('unexpectedend');
        }
        if (t.type === 'num') {
            this.pos++;
            return {type: 'num', value: t.value};
        }
        if (t.type === 'id') {
            this.pos++;
            return this.parseName(t.value);
        }
        if (t.value === '(') {
            this.pos++;
            const inner = this.parseEquation();
            this.expect(')');
            return {type: 'group', args: [inner]};
        }
        if (t.value === '[') {
            this.pos++;
            return {type: 'list', args: this.parseArguments(']')};
        }
        if (['*', '/', '^'].includes(t.value)) {
            throw new ParseError('missingoperand', t.value);
        }
        throw new ParseError('unexpected', t.value);
    }

    /**
     * A name: function call, constant or variable.
     *
     * @param {string} name
     * @returns {Object}
     */
    parseName(name) {
        const fn = functionName(name);
        if (fn && this.isOp('(')) {
            this.pos++;
            const args = this.parseArguments(')');
            const [min, max] = FUNCTIONS[fn];
            if (args.length < min || args.length > max) {
                throw new ParseError('arity', {name: fn, count: args.length});
            }
            return {type: 'func', name: fn, args: args};
        }
        if (fn && !this.variables.includes(name)) {
            throw new ParseError('needbrackets', name);
        }
        return {type: 'sym', value: name};
    }

    /**
     * @param {string} name
     * @returns {boolean}
     */
    isKnown(name) {
        return CONSTANTS.includes(name) || this.variables.includes(name);
    }

    /**
     * List items or function arguments up to the closing bracket.
     *
     * @param {string} close
     * @returns {Object[]}
     */
    parseArguments(close) {
        const args = [];
        if (!this.isOp(close)) {
            args.push(this.parseEquation());
            while (this.isOp(',')) {
                this.pos++;
                args.push(this.parseEquation());
            }
        }
        this.expect(close);
        return args;
    }
}

/** Precedence levels for printing. */
const PREC = {eq: 0, add: 1, sub: 1, neg: 2, mul: 3, div: 3, pow: 4, atom: 5};

/**
 * @param {Object} n
 * @returns {number}
 */
const prec = (n) => {
    if (n.type === 'group') {
        return prec(n.args[0]);
    }
    if (n.type === 'num' && n.value.startsWith('-')) {
        return PREC.neg;
    }
    return PREC[n.type] || PREC.atom;
};

/**
 * Remove grouping brackets; the printers add the brackets that are needed.
 *
 * @param {Object} n
 * @returns {Object}
 */
const strip = (n) => (n.type === 'group' ? strip(n.args[0]) : n);

/**
 * Plain text in the syntax students type, with explicit multiplication.
 *
 * @param {Object} node
 * @returns {string}
 */
export const toPlain = (node) => {
    const n = strip(node);
    const wrap = (child, min) => (prec(child) < min ? '(' + toPlain(child) + ')' : toPlain(child));
    switch (n.type) {
        case 'num':
        case 'sym':
            return n.value;
        case 'eq':
            return toPlain(n.args[0]) + ' = ' + toPlain(n.args[1]);
        case 'add':
            return toPlain(n.args[0]) + ' + ' + wrap(n.args[1], PREC.neg);
        case 'sub':
            return toPlain(n.args[0]) + ' - ' + wrap(n.args[1], PREC.mul);
        case 'neg':
            return '-' + wrap(n.args[0], PREC.mul);
        case 'mul':
            return wrap(n.args[0], PREC.neg) + '*' + wrap(n.args[1], PREC.pow);
        case 'div':
            return wrap(n.args[0], PREC.neg) + '/' + wrap(n.args[1], PREC.pow);
        case 'pow':
            return wrap(n.args[0], PREC.atom) + '^' + wrap(n.args[1], PREC.atom);
        case 'func':
            return n.name + '(' + n.args.map(toPlain).join(', ') + ')';
        case 'list':
            return '[' + n.args.map(toPlain).join(', ') + ']';
        default:
            return '';
    }
};

/**
 * LaTeX for a symbol.
 *
 * @param {string} name
 * @returns {string}
 */
const latexSymbol = (name) => {
    if (name === 'pi') {
        return '\\pi';
    }
    if (name === 'inf') {
        return '\\infty';
    }
    if (GREEK.includes(name)) {
        return '\\' + name;
    }
    const m = /^([A-Za-z]+)_?(\d+)$/.exec(name);
    if (m) {
        return latexSymbol(m[1]) + '_{' + m[2] + '}';
    }
    return name.length > 1 ? '\\mathrm{' + name + '}' : name;
};

/**
 * Whether a list is a matrix: a list of rows of equal, non-zero length.
 *
 * @param {Object} n
 * @returns {boolean}
 */
export const isMatrix = (n) => {
    const s = strip(n);
    if (s.type !== 'list' || !s.args.length) {
        return false;
    }
    const rows = s.args.map(strip);
    return rows.every((r) => r.type === 'list' && r.args.length > 0 && r.args.length === rows[0].args.length);
};

/**
 * LaTeX for display.
 *
 * @param {Object} node
 * @returns {string}
 */
export const toLatex = (node) => {
    const n = strip(node);
    const paren = (s) => '\\left(' + s + '\\right)';
    const scientific = (child) => child.type === 'num' && /e/i.test(child.value);
    const wrap = (child, min) => ((scientific(strip(child)) ? PREC.mul : prec(child)) < min
        ? paren(toLatex(child)) : toLatex(child));
    switch (n.type) {
        case 'num':
            return n.value.replace(/e\+?(-?\d+)$/i, ' \\times 10^{$1}');
        case 'sym':
            return latexSymbol(n.value);
        case 'eq':
            return toLatex(n.args[0]) + ' = ' + toLatex(n.args[1]);
        case 'add':
            return toLatex(n.args[0]) + ' + ' + wrap(n.args[1], PREC.neg);
        case 'sub':
            return toLatex(n.args[0]) + ' - ' + wrap(n.args[1], PREC.mul);
        case 'neg':
            return '-' + wrap(n.args[0], PREC.mul);
        case 'mul': {
            const left = wrap(n.args[0], PREC.neg);
            const right = wrap(n.args[1], PREC.pow);
            // Juxtapose unless the right factor starts with a digit (2 \cdot 3, x \cdot 2).
            const rightNode = strip(n.args[1]);
            const leftNode = strip(n.args[0]);
            const needDot = /^[0-9.]/.test(right) || rightNode.type === 'list' || leftNode.type === 'list';
            return left + (needDot ? ' \\cdot ' : ' ') + right;
        }
        case 'div':
            return '\\frac{' + toLatex(n.args[0]) + '}{' + toLatex(n.args[1]) + '}';
        case 'pow': {
            const base = strip(n.args[0]);
            const exp = toLatex(n.args[1]);
            if (base.type === 'func' && !['sqrt', 'abs'].includes(base.name)) {
                return paren(toLatex(base)) + '^{' + exp + '}';
            }
            return wrap(base, PREC.atom) + '^{' + exp + '}';
        }
        case 'func': {
            const args = n.args.map(toLatex);
            if (n.name === 'sqrt') {
                return '\\sqrt{' + args[0] + '}';
            }
            if (n.name === 'abs') {
                return '\\left|' + args[0] + '\\right|';
            }
            if (n.name === 'exp') {
                return 'e^{' + args[0] + '}';
            }
            if (n.name === 'log10') {
                return '\\log_{10}' + paren(args[0]);
            }
            if (n.name === 'log' && args.length === 2) {
                return '\\log_{' + args[1] + '}' + paren(args[0]);
            }
            if (n.name === 'log') {
                // The logarithm without a base is the natural one.
                return '\\ln' + paren(args[0]);
            }
            const known = ['sin', 'cos', 'tan', 'sec', 'csc', 'cot', 'sinh', 'cosh', 'tanh', 'ln'];
            const head = known.includes(n.name) ? '\\' + n.name : '\\operatorname{' + n.name + '}';
            return head + paren(args.join(', '));
        }
        case 'list':
            if (isMatrix(n)) {
                const rows = n.args.map((r) => strip(r).args.map(toLatex).join(' & '));
                return '\\begin{bmatrix}' + rows.join(' \\\\ ') + '\\end{bmatrix}';
            }
            return '\\left[' + n.args.map(toLatex).join(', ') + '\\right]';
        default:
            return '';
    }
};

/**
 * Whether a divisor is too close to zero for a trigonometric function.
 *
 * @param {number} over
 * @param {number} under
 * @returns {number}
 */
const quotient = (over, under) => (Math.abs(under) < 1e-12 ? NaN : over / under);

/** @type {Object<string, Function>} Values of the functions whose names or limits differ from those of Math. */
const VALUES = {
    tan: (x) => quotient(Math.sin(x), Math.cos(x)),
    sec: (x) => quotient(1, Math.cos(x)),
    csc: (x) => quotient(1, Math.sin(x)),
    cot: (x) => quotient(Math.cos(x), Math.sin(x)),
    ln: (x) => (x > 0 ? Math.log(x) : NaN),
    log: (x, base = Math.E) => (x > 0 && base > 0 && base !== 1 ? Math.log(x) / Math.log(base) : NaN),
    log10: (x) => (x > 0 ? Math.log10(x) : NaN),
};

/**
 * Real power. As on the server, roots with an odd index also exist for negative numbers.
 *
 * @param {number} base
 * @param {number} exponent
 * @returns {number}
 */
const power = (base, exponent) => {
    if (base === 0 && exponent < 0) {
        return NaN;
    }
    if (base >= 0 || Math.abs(exponent - Math.round(exponent)) < 1e-9) {
        return base ** exponent;
    }
    const index = [3, 5, 7, 9].find((one) => Math.abs(exponent * one - Math.round(exponent * one)) < 1e-9);
    return index === undefined ? NaN : (-(Math.abs(base) ** (1 / index))) ** Math.round(exponent * index);
};

/**
 * Value of an expression without variables, NaN where it has none, such as 1/0.
 *
 * @param {Object} node
 * @returns {number}
 */
const valueOf = (node) => {
    const n = strip(node);
    if (n.type === 'num') {
        return Number(n.value);
    }
    if (n.type === 'sym') {
        return {pi: Math.PI, e: Math.E, inf: Infinity}[n.value] ?? NaN;
    }
    const args = n.args.map(valueOf);
    switch (n.type) {
        case 'add':
            return args[0] + args[1];
        case 'sub':
            return args[0] - args[1];
        case 'neg':
            return -args[0];
        case 'mul':
            return args[0] * args[1];
        case 'div':
            return args[1] === 0 ? NaN : args[0] / args[1];
        case 'pow':
            return power(args[0], args[1]);
        case 'func':
            return (VALUES[n.name] ?? Math[n.name])(...args);
        default:
            return NaN;
    }
};

/** @type {string[]} Units that take SI prefixes, as in the unit engine of the server. */
const PREFIXABLE = ['m', 'g', 's', 'A', 'K', 'mol', 'cd', 'N', 'J', 'W', 'Pa', 'V', 'C', 'Hz', 'ohm', 'F', 'T', 'Wb', 'H', 'S',
    'L', 'l', 'eV', 'bar'];

/** @type {string[]} Units without prefixes. */
const PLAINUNITS = ['min', 'h', 'd', 't', 'Wh', 'kWh', 'atm', 'cal', 'kcal', 'rad', 'deg', 'rpm'];

/** @type {string[]} SI prefixes. */
const PREFIXES = ['T', 'G', 'M', 'k', 'h', 'da', 'd', 'c', 'm', 'u', '\u00B5', '\u03BC', 'n', 'p'];

/**
 * Whether a unit symbol is known, with or without a prefix.
 *
 * @param {string} symbol
 * @returns {boolean}
 */
const isUnit = (symbol) => {
    const s = symbol.replace(/\u03A9/g, 'ohm');
    return PLAINUNITS.includes(s) || PREFIXABLE.includes(s)
        || PREFIXES.some((prefix) => s.startsWith(prefix) && PREFIXABLE.includes(s.slice(prefix.length)));
};

/**
 * Factors of a unit expression such as "kg*m/s^2", or null when it cannot be read.
 *
 * @param {string} text
 * @returns {Array<{operator: string, symbol: string, exponent: string}>|null}
 */
const parseUnits = (text) => {
    const re = /([*/])?\s*([A-Za-z\u00B5\u03BC\u03A9]+)(?:\s*\^\s*\(?\s*(-?\d+)\s*\)?)?\s*/y;
    const t = text.replace(/\./g, '*').trim();
    const out = [];
    while (re.lastIndex < t.length) {
        const m = re.exec(t);
        if (!m || !isUnit(m[2])) {
            return null;
        }
        out.push({operator: m[1] || '', symbol: m[2], exponent: m[3] || ''});
    }
    return out.length ? out : null;
};

/**
 * Parse a number with units: the units start at the first letter from which the rest is a unit expression.
 *
 * @param {string} text Normalised text.
 * @returns {{latex: string, plain: string}}
 */
const parseQuantity = (text) => {
    for (let i = 0; i < text.length; i++) {
        const units = /[A-Za-z\u0080-\uFFFF]/.test(text[i]) ? parseUnits(text.slice(i)) : null;
        if (!units) {
            continue;
        }
        const number = text.slice(0, i).replace(/[* ]+$/, '');
        if (number === '') {
            throw new ParseError('nonumber');
        }
        checkBrackets(number);
        let tree;
        try {
            tree = new Parser(tokenise(number), []).parseAll();
        } catch (e) {
            if (e instanceof ParseError && e.code === 'unknownname') {
                throw new ParseError('badunits', text.slice(text.lastIndexOf(e.a.name, i)));
            }
            throw e;
        }
        if (!Number.isFinite(valueOf(tree))) {
            throw new ParseError('nonumber');
        }
        const latex = units.map((u) => (u.operator === '/' ? '/' : '\\cdot ') + '\\mathrm{' + u.symbol + '}'
            + (u.exponent === '' ? '' : '^{' + u.exponent + '}')).join('').replace(/^\\cdot /, '');
        return {latex: toLatex(tree) + '\\,' + latex, plain: number + ' ' + text.slice(i).trim()};
    }
    throw new ParseError('nounits');
};

/**
 * Parse a student answer.
 *
 * @param {string} raw The text typed.
 * @param {Object} options
 * @param {string[]} options.variables Allowed variables.
 * @param {boolean} options.decimalComma Accept decimal commas.
 * @param {string} options.type Input type: algebraic, numeric, matrix or units.
 * @returns {{status: string, latex: string, plain: string, code: string, a: *}}
 */
export const parse = (raw, {variables = [], decimalComma = true, type = 'algebraic'} = {}) => {
    const text = normalise(raw, decimalComma);
    if (text === '') {
        return {status: 'blank', latex: '', plain: '', code: '', a: null};
    }
    try {
        if (text.length > MAXLENGTH) {
            throw new ParseError('toolong', String(MAXLENGTH));
        }
        if (type === 'units') {
            return {status: 'valid', ...parseQuantity(text), code: '', a: null};
        }
        checkBrackets(text);
        const parser = new Parser(tokenise(text), type === 'numeric' ? [] : variables);
        const tree = parser.parseAll();
        if (type === 'matrix' && !isMatrix(tree)) {
            throw new ParseError('notmatrix');
        }
        if (type === 'numeric' && !Number.isFinite(valueOf(tree))) {
            throw new ParseError('notnumber');
        }
        return {status: 'valid', latex: toLatex(tree), plain: toPlain(tree), code: '', a: null, tree: tree};
    } catch (e) {
        if (e instanceof ParseError) {
            return {status: 'invalid', latex: '', plain: '', code: e.code, a: e.a};
        }
        throw e;
    }
};
