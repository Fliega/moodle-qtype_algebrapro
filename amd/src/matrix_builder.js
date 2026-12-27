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
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import ModalSaveCancel from 'core/modal_save_cancel';
import ModalEvents from 'core/modal_events';
import Templates from 'core/templates';
import Notification from 'core/notification';
import {getString} from 'core/str';
import {add as addToast} from 'core/toast';
import {notifyFilterContentUpdated} from 'core_filters/events';
import {parse, toPlain} from 'qtype_algebrapro/mathparser';

/** @type {number} Largest number of rows and columns offered. */
const MAX = 6;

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
    return strip(result.tree).args.map((row) => strip(row).args.map((cell) => toPlain(cell)));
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
    const existing = readMatrix(field.value, options);
    let rows = existing ? Math.min(MAX, existing.length) : 2;
    let cols = existing ? Math.min(MAX, existing[0].length) : 2;
    let values = existing || [];
    const uid = 'qapmb' + (++counter);
    const range = (selected) => Array.from({length: MAX}, (v, i) => ({value: i + 1, selected: i + 1 === selected}));

    const [title, saveText] = await Promise.all([
        getString('matrixbuilder', 'qtype_algebrapro'),
        getString('insertintoanswer', 'qtype_algebrapro'),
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

    const collect = () => {
        values = [];
        grid.querySelectorAll('input').forEach((input) => {
            const r = Number(input.dataset.row);
            values[r] = values[r] || [];
            values[r][Number(input.dataset.col)] = input.value;
        });
    };

    const refresh = async() => {
        collect();
        const cells = values.map((row) => row.map((v) => readCell(v.trim(), options)));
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
        let message;
        if (empty) {
            message = await getString('dimcheckempty', 'qtype_algebrapro', empty);
        } else if (!valid) {
            message = await getString('err_' + result.code, 'qtype_algebrapro', result.a);
        } else {
            message = await getString('dimcheck', 'qtype_algebrapro', {rows: rows, cols: cols});
        }
        check.textContent = (valid ? '✓ ' : '⚠ ') + message;
        check.classList.toggle('text-success', valid);
        check.classList.toggle('text-danger', !valid);
        root.querySelector('[data-action="save"]').disabled = !valid;
        body.querySelectorAll('.qap-mb-preset').forEach((b) => {
            b.setAttribute('aria-pressed', Number(b.dataset.rows) === rows && Number(b.dataset.cols) === cols
                ? 'true' : 'false');
        });
    };

    const build = async() => {
        collect();
        grid.style.gridTemplateColumns = `repeat(${cols}, auto)`;
        const labels = [];
        for (let r = 0; r < rows; r++) {
            for (let c = 0; c < cols; c++) {
                labels.push(getString('matrixentry', 'qtype_algebrapro', {row: r + 1, col: c + 1}));
            }
        }
        const texts = await Promise.all(labels);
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
                input.setAttribute('aria-label', texts[r * cols + c]);
                input.value = (values[r] && values[r][c]) || '';
                inputs.push(input);
            }
        }
        grid.replaceChildren(...inputs);
        rowSelect.value = String(rows);
        colSelect.value = String(cols);
        await refresh();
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
        build().then(() => grid.querySelector('input')?.focus()).catch(Notification.exception);
    }));
    body.querySelector('.qap-mb-copy').addEventListener('click', async() => {
        try {
            await navigator.clipboard.writeText(raw.value);
        } catch (e) {
            raw.select();
            document.execCommand('copy');
        }
        addToast(await getString('copied', 'qtype_algebrapro'));
    });

    modal.getRoot().on(ModalEvents.save, async(e) => {
        if (!valid) {
            e.preventDefault();
            return;
        }
        field.value = raw.value;
        field.dispatchEvent(new Event('input', {bubbles: true}));
        addToast(await getString('matrixinserted', 'qtype_algebrapro', {rows: rows, cols: cols}));
    });
    modal.getRoot().on(ModalEvents.hidden, () => {
        (opener || field).focus();
    });
    await build();
    modal.show();
    grid.querySelector('input')?.focus();
};
