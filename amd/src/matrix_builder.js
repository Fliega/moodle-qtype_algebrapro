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
 * Visual matrix grid builder: a dialogue that writes matrix syntax into an answer box.
 *
 * @module     qtype_algebrapro/matrix_builder
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import ModalSaveCancel from 'core/modal_save_cancel';
import ModalEvents from 'core/modal_events';
import Templates from 'core/templates';
import {getString, getStrings} from 'core/str';
import {add as addToast} from 'core/toast';
import {notifyFilterContentUpdated} from 'core_filters/events';
import {parse, toPlain} from 'qtype_algebrapro/mathparser';

/** @type {number} Largest number of rows and columns offered, unless the answer already has more. */
const MAX = 6;

/** @type {number} An answer with more rows or columns is not read into the grid. */
const LARGEST = 12;

/** @type {number} Counter for unique ids. */
let counter = 0;

/**
 * Read the entries of an existing matrix answer, so the builder can edit it.
 *
 * @param {string} value
 * @param {Object} options Parser options.
 * @returns {string[][]|null}
 */
const readMatrix = (value, options) => {
    const result = parse(value, {...options, type: 'matrix'});
    if (result.status !== 'valid') {
        return null;
    }
    const strip = (n) => (n.type === 'group' ? strip(n.args[0]) : n);
    const list = strip(result.tree).args;
    if (Math.max(list.length, strip(list[0]).args.length) > LARGEST) {
        return null;
    }
    return list.map((row) => strip(row).args.map((cell) => toPlain(cell)));
};

/**
 * Text of one entry. A decimal comma becomes a point, because commas separate the entries of the matrix.
 *
 * @param {string} value
 * @param {Object} options Parser options.
 * @returns {string}
 */
const readCell = (value, options) => {
    if (!value.includes(',')) {
        return value;
    }
    const result = parse(value, {...options, type: 'algebraic'});
    return result.status === 'valid' ? result.plain : value;
};

/**
 * Open the builder for an answer box.
 *
 * @param {HTMLInputElement} field The answer box.
 * @param {Object} options Parser options of the answer box.
 * @param {HTMLElement} opener The button that opened the dialogue, focused again on close.
 * @returns {Promise}
 */
export const open = async(field, options, opener) => {
    const component = 'qtype_algebrapro';
    const existing = readMatrix(field.value, options);
    let rows = existing ? existing.length : 2;
    let cols = existing ? existing[0].length : 2;
    const max = Math.max(MAX, rows, cols);
    // Entries outside of the chosen size stay here, so that they come back when the matrix grows again.
    const values = Array.from({length: max}, (v, r) => Array.from({length: max}, (w, c) => existing?.[r]?.[c] ?? ''));
    const uid = 'qapmb' + (++counter);
    const range = (selected) => Array.from({length: max}, (v, i) => ({value: i + 1, selected: i + 1 === selected}));

    // All texts are loaded now: later, a click must not wait for them.
    const places = values.flatMap((row, r) => row.map((v, c) => ({row: r + 1, col: c + 1})));
    const [title, saveText, copied, ...labels] = await getStrings([
        {key: 'matrixbuilder', component},
        {key: 'insertintoanswer', component},
        {key: 'copied', component},
        ...places.map((param) => ({key: 'matrixentry', component, param})),
        {key: 'dimcheck', component, param: {rows, cols}},
        {key: 'dimcheckempty', component, param: 1},
        {key: 'matrixinserted', component, param: {rows, cols}},
    ]);
    const modal = await ModalSaveCancel.create({
        title: title,
        body: Templates.render('qtype_algebrapro/matrix_builder', {uid: uid, rows: range(rows), cols: range(cols)}),
        large: true,
        buttons: {save: saveText},
        removeOnClose: true,
    });
    const root = modal.getRoot()[0];
    await modal.getBodyPromise();
    const body = root.querySelector('.qap-matrix-builder');
    const grid = body.querySelector('.qap-mb-grid');
    const rowSelect = body.querySelector('.qap-mb-rows');
    const colSelect = body.querySelector('.qap-mb-cols');
    const raw = body.querySelector('.qap-mb-raw');
    const math = body.querySelector('.qap-mb-math');
    const check = body.querySelector('.qap-mb-check');
    const mathjax = document.querySelector('.filter_mathjaxloader_equation') !== null;
    let valid = false;
    let turn = 0;

    /**
     * Text below the grid.
     *
     * @param {number} empty Number of empty entries.
     * @param {Object|null} result What the parser says about the matrix.
     * @returns {Promise<string>}
     */
    const describe = (empty, result) => {
        if (empty) {
            return getString('dimcheckempty', component, empty);
        }
        return valid ? getString('dimcheck', component, {rows: rows, cols: cols})
            : getString('err_' + result.code, component, result.a);
    };

    const refresh = async() => {
        const own = ++turn;
        grid.querySelectorAll('input').forEach((input) => {
            values[input.dataset.row][input.dataset.col] = input.value;
        });
        const cells = values.slice(0, rows).map((row) => row.slice(0, cols).map((v) => readCell(v.trim(), options)));
        const empty = cells.flat().filter((v) => v === '').length;
        const text = '[' + cells.map((row) => '[' + row.map((v) => v || '?').join(', ') + ']').join(', ') + ']';
        const result = empty ? null : parse(text, {...options, type: 'matrix'});
        valid = result !== null && result.status === 'valid';
        raw.value = valid ? result.plain : text;
        if (valid && mathjax) {
            const span = document.createElement('span');
            span.className = 'filter_mathjaxloader_equation';
            span.textContent = '\\(' + result.latex + '\\)';
            math.replaceChildren(span);
            notifyFilterContentUpdated([math]);
        } else {
            math.textContent = valid ? result.plain : '';
        }
        check.classList.toggle('text-success', valid);
        check.classList.toggle('text-danger', !valid);
        root.querySelector('[data-action="save"]').disabled = !valid;
        body.querySelectorAll('.qap-mb-preset').forEach((b) => {
            b.setAttribute('aria-pressed', Number(b.dataset.rows) === rows && Number(b.dataset.cols) === cols
                ? 'true' : 'false');
        });
        check.textContent = valid ? '✓' : '⚠';
        // Without a connection the sign stays alone.
        const message = await describe(empty, result).catch(() => '');
        if (own === turn) {
            check.textContent += ' ' + message;
        }
    };

    const build = () => {
        grid.style.gridTemplateColumns = `repeat(${cols}, auto)`;
        const inputs = [];
        for (let r = 0; r < rows; r++) {
            for (let c = 0; c < cols; c++) {
                const input = document.createElement('input');
                input.type = 'text';
                input.className = 'form-control qap-mb-cell';
                input.dataset.row = String(r);
                input.dataset.col = String(c);
                input.autocomplete = 'off';
                input.spellcheck = false;
                input.setAttribute('aria-label', labels[r * max + c]);
                input.value = values[r][c];
                inputs.push(input);
            }
        }
        grid.replaceChildren(...inputs);
        rowSelect.value = String(rows);
        colSelect.value = String(cols);
        return refresh();
    };

    grid.addEventListener('input', refresh);
    rowSelect.addEventListener('change', () => {
        rows = Number(rowSelect.value);
        build();
    });
    colSelect.addEventListener('change', () => {
        cols = Number(colSelect.value);
        build();
    });
    body.querySelectorAll('.qap-mb-preset').forEach((button) => button.addEventListener('click', () => {
        rows = Number(button.dataset.rows);
        cols = Number(button.dataset.cols);
        build();
        grid.querySelector('input')?.focus();
    }));
    body.querySelector('.qap-mb-copy').addEventListener('click', async() => {
        try {
            await navigator.clipboard.writeText(raw.value);
        } catch (e) {
            raw.select();
            document.execCommand('copy');
        }
        addToast(copied);
    });

    modal.getRoot().on(ModalEvents.save, (e) => {
        if (!valid) {
            e.preventDefault();
            return;
        }
        field.value = raw.value;
        field.dispatchEvent(new Event('input', {bubbles: true}));
        addToast(getString('matrixinserted', component, {rows: rows, cols: cols}));
    });
    modal.getRoot().on(ModalEvents.hidden, () => {
        (opener || field).focus();
    });
    await build();
    modal.show();
    grid.querySelector('input')?.focus();
};
