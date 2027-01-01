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
 * The answer box: live preview, keypad and matrix builder, also without a connection.
 *
 * @module     qtype_algebrapro/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {afterEach, beforeEach, mock, test} from 'node:test';
import {choose, load, page, seen, send, settle, stub, template, texts, type} from './kit/moodle.mjs';

beforeEach(() => mock.timers.enable({apis: ['setTimeout', 'setInterval']}));
afterEach(() => mock.timers.reset());

/**
 * Opens a page with one answer box.
 *
 * @param {Object} [options]
 * @param {String} [options.value] What is in the box already
 * @param {String} [options.kind] algebraic, numeric, matrix or units
 * @returns {Promise<Object>}
 */
const open = async({value = '', kind = 'algebraic'} = {}) => {
    page(`<div id="q1">${template('input', {id: 'a1', name: 'a1', label: 'Answer', type: kind, value, variables: 'x', decimalcomma: true,
        size: 20, keypad: true, matrix: kind === 'matrix', validationid: 'v1'})}
        ${template('validation', {id: 'v1', inputid: 'a1', blank: value === '', live: true, valid: value !== '', mathhtml: '', plain: value})}</div>`);
    // As in Moodle, the dialogue has a button to save and tells when its content is there.
    Object.assign(globalThis.stubsOfMoodle('core/modal_save_cancel').default.prototype, {
        getBodyPromise: async() => undefined,
        setFooter() {
            this.root.querySelector('.modal-footer').innerHTML = '<button data-action="save"></button>';
        },
    });
    (await load('input')).init('q1');
    const field = document.getElementById('a1');
    const area = document.getElementById('v1');
    const shown = (name) => !area.classList.contains('d-none') && !area.querySelector(name).classList.contains('d-none');
    return {
        field, area, shown,
        write: async(text) => {
            type(field, text);
            mock.timers.tick(300);
            await settle();
        },
        builder: async() => {
            document.querySelector('.qap-matrix-open').click();
            await settle(30);
            const root = seen.modals.at(-1).root;
            return {
                modal: seen.modals.at(-1),
                cells: () => [...root.querySelectorAll('.qap-mb-cell')],
                values: () => [...root.querySelectorAll('.qap-mb-cell')].map((cell) => cell.value),
                part: (name) => root.querySelector(`.qap-mb-${name}`),
            };
        },
    };
};

test('The preview follows what is typed', async() => {
    const box = await open();
    await box.write('2(1,5+x)');
    assert.ok(box.shown('.qap-preview'));
    assert.equal(box.area.querySelector('code').textContent, '2*(1.5 + x)');
    await box.write('2(1,5+');
    assert.ok(box.shown('.qap-error') && !box.shown('.qap-preview'));
    assert.equal(box.area.querySelector('.qap-error-text').textContent, texts.err_unclosed.replace('{$a}', '('));
});

test('The red frame goes when the box is emptied or put right', async() => {
    const box = await open();
    for (const text of ['', 'x+1']) {
        await box.write('(x');
        send(box.field, 'blur');
        assert.equal(box.field.getAttribute('aria-invalid'), 'true');
        await box.write(text);
        assert.equal(box.field.getAttribute('aria-invalid'), null);
        assert.ok(!box.field.classList.contains('is-invalid'));
    }
    await box.write('(x');
    send(box.field, 'blur');
    type(box.field, '');
    send(box.field, 'blur');
    assert.equal(box.field.getAttribute('aria-invalid'), null);
});

test('A key puts its text around what is selected, whatever that is', async() => {
    const box = await open();
    box.field.value = '$&+1';
    box.field.setSelectionRange(0, 2);
    document.querySelector('[data-insert="sqrt(|)"]').click();
    assert.equal(box.field.value, 'sqrt($&)+1');
});

test('The matrix builder opens with the entries of the answer', async() => {
    const box = await open({kind: 'matrix', value: '[[1, 2x], [3.5, 4]]'});
    const builder = await box.builder();
    assert.deepEqual(builder.values(), ['1', '2*x', '3.5', '4']);
    assert.equal(document.querySelectorAll('.qap-mb-cell')[3].getAttribute('aria-label'), 'Row 2, column 2');
    builder.modal.press('save');
    assert.equal(box.field.value, '[[1, 2*x], [3.5, 4]]');
});

test('Entries come back when the matrix shrinks and grows again', async() => {
    const box = await open({kind: 'matrix', value: '[[1,2,3],[4,5,6]]'});
    const builder = await box.builder();
    choose(builder.part('cols'), '2');
    await settle();
    assert.deepEqual(builder.values(), ['1', '2', '4', '5']);
    type(builder.cells()[1], '9');
    choose(builder.part('cols'), '3');
    assert.deepEqual(builder.values(), ['1', '9', '3', '4', '5', '6']);
    builder.modal.press('save');
    assert.equal(box.field.value, '[[1, 9, 3], [4, 5, 6]]');
});

test('A matrix above the usual size loses nothing, and a huge one does not stop the page', async() => {
    const row = '[1,2,3,4,5,6,7,8]';
    const box = await open({kind: 'matrix', value: `[${row},${row}]`});
    const builder = await box.builder();
    assert.equal(builder.cells().length, 16);
    builder.modal.press('save');
    assert.equal(box.field.value.replaceAll(' ', ''), `[${row},${row}]`);
    const other = await open({kind: 'matrix', value: `[[${Array(1500).fill(1).join(',')}]]`});
    assert.equal((await other.builder()).cells().length, 4);
});

test('A double click opens one matrix builder', async() => {
    const box = await open({kind: 'matrix'});
    const button = document.querySelector('.qap-matrix-open');
    button.click();
    button.click();
    await settle(30);
    assert.equal(seen.modals.length, 1);
    seen.modals[0].hide();
    assert.ok(document.activeElement === button);
    await box.builder();
    assert.equal(seen.modals.length, 2);
});

test('The matrix builder works on when the connection is gone', async() => {
    const box = await open({kind: 'matrix'});
    const strings = globalThis.stubsOfMoodle('core/str');
    let islost = false;
    const {getString} = strings;
    stub('core/str', {...strings, getString: async(...all) => {
        if (islost) {
            throw new TypeError('Failed to fetch');
        }
        return getString(...all);
    }});
    const builder = await box.builder();
    islost = true;
    choose(builder.part('rows'), '1');
    builder.cells().forEach((cell, place) => type(cell, String(place + 1)));
    await settle();
    builder.modal.press('save');
    await settle();
    assert.equal(box.field.value, '[[1, 2]]');
});

test('An empty entry is named and cannot be saved', async() => {
    const box = await open({kind: 'matrix'});
    const builder = await box.builder();
    type(builder.cells()[0], '1,5');
    await settle();
    assert.equal(builder.part('check').textContent, '⚠ 3 empty entries');
    builder.modal.press('save');
    assert.ok(builder.modal.isVisible());
    assert.equal(box.field.value, '');
    builder.cells().slice(1).forEach((cell) => type(cell, 'x'));
    await settle();
    assert.equal(builder.part('check').textContent, '✓ Dimensional check: 2 × 2 matrix');
    builder.modal.press('save');
    assert.equal(box.field.value, '[[1.5, x], [x, x]]');
});
