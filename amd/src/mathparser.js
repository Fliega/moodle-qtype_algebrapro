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
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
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

/**
 * Same clean-up as the server normaliser: unicode operators, simple LaTeX, decimal commas.
 *
 * @param {string} text
 * @param {boolean} decimalComma
 * @returns {string}
 */
export const normalise = (text, decimalComma) => {
    let t = String(text).replace(/[\r\n\t]/g, ' ');
    t = t.replace(/^\s*(?:\$\$?|\\\(|\\\[)(.*?)(?:\$\$?|\\\)|\\\])\s*$/s, '$1');
    t = t.replace(/\\(left|right|big|Big|displaystyle)/g, '');
    t = t.replace(/\\(cdot|times|ast)/g, '*').replace(/\\div/g, '/');
    t = t.replace(/\\frac\s*\{([^{}]*)\}\s*\{([^{}]*)\}/g, '($1)/($2)');
    t = t.replace(/\\sqrt\s*\{([^{}]*)\}/g, 'sqrt($1)');
    t = t.replace(/\\[,;:! ]/g, ' ');
    t = t.replace(/\\(?:mathrm|operatorname|text|mathit)\s*\{([^{}]*)\}/g, '$1');
    t = t.replace(/\\infty/g, 'inf').replace(/\\([a-zA-Z]+)/g, '$1');
    t = t.replace(/[{]/g, '(').replace(/[}]/g, ')');
    const map = {
        '×': '*', '·': '*', '⋅': '*', '∗': '*', '÷': '/', '−': '-', '–': '-',
        '²': '^2', '³': '^3', 'π': 'pi', '∞': 'inf', '√': 'sqrt',
    };
    t = t.replace(/[×·⋅∗÷−–²³π∞√]/g, (c) => map[c]);
    t = t.replace(/\*\*/g, '^');
    if (decimalComma) {
        // A comma between digits is a decimal comma, except inside lists and function arguments.
        const stack = [];
        let out = '';
        for (let i = 0; i < t.length; i++) {
            const c = t[i];
            if (c === '(' || c === '[') {
                const before = out.replace(/\s+$/, '');
                stack.push(c === '[' || /[A-Za-z0-9_]$/.test(before) ? 'args' : 'group');
            } else if (c === ')' || c === ']') {
                stack.pop();
            }
            if (c === ',' && /\d/.test(t[i - 1] || '') && /\d/.test(t[i + 1] || '')
                    && (stack.length === 0 || stack[stack.length - 1] === 'group')) {
                out += '.';
            } else {
                out += c;
            }
        }
        t = out;
    }
    return t.replace(/\s+/g, ' ').trim();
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
    const re = /\s*(?:(\d+\.?\d*(?:[eE][-+]?\d+)?|\.\d+)|([A-Za-z_][A-Za-z0-9_]*)|([-+*/^(),[\]]))/y;
    let pos = 0;
    while (pos < t.length) {
        if (/\s/.test(t[pos])) {
            pos++;
            continue;
        }
        re.lastIndex = pos;
        const m = re.exec(t);
        if (!m) {
            throw new ParseError('badchar', t[pos]);
        }
        if (m[1] !== undefined) {
            tokens.push({type: 'num', value: m[1]});
        } else if (m[2] !== undefined) {
            tokens.push({type: 'id', value: m[2]});
        } else {
            tokens.push({type: 'op', value: m[3]});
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
        this.tokens = tokens;
        this.pos = 0;
        this.depth = 0;
        this.variables = variables;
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
        const node = this.parseSum();
        const t = this.peek();
        if (t) {
            throw new ParseError('unexpected', t.value);
        }
        return node;
    }

    /**
     * @returns {Object}
     */
    parseSum() {
        if (++this.depth > MAXDEPTH) {
            throw new ParseError('toodeep');
        }
        let left = this.parseProduct();
        while (this.isOp('+') || this.isOp('-')) {
            const op = this.peek().value;
            this.pos++;
            this.requireOperand(op);
            const right = this.parseProduct();
            left = {type: op === '+' ? 'add' : 'sub', args: [left, right]};
        }
        this.depth--;
        return left;
    }

    /**
     * Throw "missingoperand" when an operator is not followed by something to work on.
     *
     * @param {string} op
     */
    requireOperand(op) {
        const t = this.peek();
        if (!t) {
            throw new ParseError('unexpectedend');
        }
        if (t.type === 'op' && [')', ']', ',', '*', '/', '^'].includes(t.value)) {
            throw new ParseError('missingoperand', op);
        }
    }

    /**
     * @returns {boolean} Whether the next token starts a factor that multiplies implicitly.
     */
    startsFactor() {
        const t = this.peek();
        if (t === undefined) {
            return false;
        }
        return t.type === 'num' || t.type === 'id' || (t.type === 'op' && (t.value === '(' || t.value === '['));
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
                this.requireOperand(op);
                const right = this.parseUnary();
                left = {type: op === '*' ? 'mul' : 'div', args: [left, right]};
            } else if (this.startsFactor()) {
                const next = this.peek();
                if (next.type === 'num' && (left.type === 'num' || (left.type === 'pow' && left.args[1].type === 'num'))) {
                    throw new ParseError('twonumbers', this.tokens[this.pos - 1].value + ' ' + next.value);
                }
                left = chain(left, this.parsePower());
            } else {
                return left;
            }
        }
    }

    /**
     * @returns {Object}
     */
    parseUnary() {
        if (this.isOp('-')) {
            this.pos++;
            this.requireOperand('-');
            return {type: 'neg', args: [this.parseUnary()]};
        }
        if (this.isOp('+')) {
            this.pos++;
            this.requireOperand('+');
            return this.parseUnary();
        }
        return this.parsePower();
    }

    /**
     * @returns {Object}
     */
    parsePower() {
        const base = this.parsePrimary();
        if (this.isOp('^')) {
            this.pos++;
            this.requireOperand('^');
            const exponent = this.parseUnary();
            return {type: 'pow', args: [base, exponent]};
        }
        return base;
    }

    /**
     * @returns {Object}
     */
    parsePrimary() {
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
            const inner = this.parseSum();
            this.expect(')');
            return {type: 'group', args: [inner]};
        }
        if (t.value === '[') {
            this.pos++;
            const items = [];
            if (!this.isOp(']')) {
                items.push(this.parseSum());
                while (this.isOp(',')) {
                    this.pos++;
                    items.push(this.parseSum());
                }
            }
            this.expect(']');
            return {type: 'list', args: items};
        }
        if (['*', '/', '^'].includes(t.value)) {
            throw new ParseError('missingoperand', t.value);
        }
        throw new ParseError('unexpected', t.value);
    }

    /**
     * A name: function call, constant, variable or several variables written together.
     *
     * @param {string} name
     * @returns {Object}
     */
    parseName(name) {
        const fn = functionName(name);
        if (fn) {
            // Allow sin^2(x) as (sin(x))^2 and sin^-1(x) as asin(x).
            let power = null;
            if (this.isOp('^')) {
                const t1 = this.tokens[this.pos + 1];
                const t2 = this.tokens[this.pos + 2];
                const t3 = this.tokens[this.pos + 3];
                if (t1 && t1.type === 'num' && t2 && t2.value === '(') {
                    power = t1.value;
                    this.pos += 2;
                } else if (t1 && t1.value === '-' && t2 && t2.value === '1' && t3 && t3.value === '(') {
                    power = '-1';
                    this.pos += 3;
                }
            }
            if (!this.isOp('(')) {
                throw new ParseError('needbrackets', name);
            }
            const call = this.parseCall(fn);
            if (power === '-1' && ['sin', 'cos', 'tan'].includes(fn)) {
                return {type: 'func', name: 'a' + fn, args: call.args};
            }
            return power ? {type: 'pow', args: [call, {type: 'num', value: power}]} : call;
        }
        if (this.isKnown(name)) {
            return {type: 'sym', value: name};
        }
        const m = /^([A-Za-z]+)(\d+)$/.exec(name);
        if (m && this.isKnown(m[1])) {
            throw new ParseError('digitafter', {name: m[1], digits: m[2]});
        }
        // Several known names written together, such as xy or xsin(x).
        const parts = this.split(name);
        if (parts) {
            let node = null;
            parts.forEach((part, i) => {
                let factor;
                if (i === parts.length - 1 && functionName(part)) {
                    if (!this.isOp('(')) {
                        throw new ParseError('needbrackets', part);
                    }
                    factor = this.parseCall(functionName(part));
                } else {
                    factor = {type: 'sym', value: part};
                }
                node = node ? {type: 'mul', args: [node, factor], implicit: true} : factor;
            });
            return node;
        }
        throw new ParseError('unknownname', {name: name, allowed: this.variables.join(', ') || '-'});
    }

    /**
     * @param {string} name
     * @returns {boolean}
     */
    isKnown(name) {
        return CONSTANTS.includes(name) || this.variables.includes(name);
    }

    /**
     * Split a name into known variables and constants, ending with an optional function name.
     *
     * @param {string} name
     * @returns {string[]|null}
     */
    split(name) {
        if (name === '') {
            return [];
        }
        if (functionName(name) && this.isOp('(')) {
            return [name];
        }
        const candidates = [...this.variables, ...CONSTANTS].sort((a, b) => b.length - a.length);
        for (const c of candidates) {
            if (c && name.startsWith(c)) {
                const rest = this.split(name.slice(c.length));
                if (rest) {
                    return [c, ...rest];
                }
            }
        }
        return null;
    }

    /**
     * @param {string} fn Canonical function name.
     * @returns {Object}
     */
    parseCall(fn) {
        this.expect('(');
        const args = [];
        if (!this.isOp(')')) {
            args.push(this.parseSum());
            while (this.isOp(',')) {
                this.pos++;
                args.push(this.parseSum());
            }
        }
        this.expect(')');
        const [min, max] = FUNCTIONS[fn];
        if (args.length < min || args.length > max) {
            throw new ParseError('arity', {name: fn, count: args.length});
        }
        return {type: 'func', name: fn, args: args};
    }
}

/**
 * Implicit product of two factors, keeping products left-associative so that 2xy prints as 2*x*y.
 *
 * @param {Object} left
 * @param {Object} right
 * @returns {Object}
 */
const chain = (left, right) => {
    if (right.type === 'mul' && right.implicit) {
        return {type: 'mul', args: [chain(left, right.args[0]), right.args[1]], implicit: true};
    }
    return {type: 'mul', args: [left, right], implicit: true};
};

/** Precedence levels for printing. */
const PREC = {add: 1, sub: 1, neg: 2, mul: 3, div: 3, pow: 4, atom: 5};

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
        case 'add':
            return toPlain(n.args[0]) + ' + ' + wrap(n.args[1], PREC.neg);
        case 'sub':
            return toPlain(n.args[0]) + ' - ' + wrap(n.args[1], PREC.mul);
        case 'neg':
            return '-' + wrap(n.args[0], PREC.mul);
        case 'mul':
            return wrap(n.args[0], PREC.mul) + '*' + wrap(n.args[1], PREC.pow);
        case 'div':
            return wrap(n.args[0], PREC.mul) + '/' + wrap(n.args[1], PREC.pow);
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
    const wrap = (child, min) => (prec(child) < min ? paren(toLatex(child)) : toLatex(child));
    switch (n.type) {
        case 'num':
            return n.value;
        case 'sym':
            return latexSymbol(n.value);
        case 'add':
            return toLatex(n.args[0]) + ' + ' + wrap(n.args[1], PREC.neg);
        case 'sub':
            return toLatex(n.args[0]) + ' - ' + wrap(n.args[1], PREC.mul);
        case 'neg':
            return '-' + wrap(n.args[0], PREC.mul);
        case 'mul': {
            const left = wrap(n.args[0], PREC.mul);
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
            const known = ['sin', 'cos', 'tan', 'sec', 'csc', 'cot', 'sinh', 'cosh', 'tanh', 'ln', 'log'];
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
 * LaTeX for units such as m/s^2 or kg*m.
 *
 * @param {string} units
 * @returns {string}
 */
const unitsLatex = (units) => units.trim()
    .replace(/\s*\*\s*/g, '\\cdot ')
    .replace(/\^\(?(-?\d+)\)?/g, '^{$1}')
    .replace(/([A-Za-zµμΩ°]+)/g, '\\mathrm{$1}');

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
            const m = /^([-+]?(?:\d+\.?\d*|\.\d+)(?:[eE][-+]?\d+)?)\s*(.*)$/.exec(text);
            if (!m) {
                throw new ParseError('nonumber');
            }
            if (m[2].trim() === '') {
                throw new ParseError('nounits');
            }
            return {status: 'valid', latex: m[1] + '\\,' + unitsLatex(m[2]), plain: m[1] + ' ' + m[2].trim(),
                code: '', a: null};
        }
        checkBrackets(text);
        const parser = new Parser(tokenise(text), type === 'numeric' ? [] : variables);
        const tree = parser.parseAll();
        if (type === 'matrix' && !isMatrix(tree)) {
            throw new ParseError('notmatrix');
        }
        return {status: 'valid', latex: toLatex(tree), plain: toPlain(tree), code: '', a: null, tree: tree};
    } catch (e) {
        if (e instanceof ParseError) {
            return {status: 'invalid', latex: '', plain: '', code: e.code, a: e.a};
        }
        throw e;
    }
};
