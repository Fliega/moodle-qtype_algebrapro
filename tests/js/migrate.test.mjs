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
 * The list of STACK questions: selection, filters and the way back from the next page.
 *
 * @module     qtype_algebrapro/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {load, page, seen, send, settle} from './kit/moodle.mjs';

/**
 * Opens the list with two questions, the second one not fully supported.
 *
 * @returns {Promise<Object>}
 */
const open = async() => {
    page(`<form class="filter"><select name="contextid" data-qap-autosubmit><option value="1">A</option></select>
            <select name="categoryid" data-qap-autosubmit><option value="0">All</option><option value="7">B</option></select></form>
        <form class="qap-mig-form"><input type="checkbox" class="qap-mig-all"><table>
            <tr><td><input type="checkbox" name="ids[]" value="1" class="qap-mig-row"></td></tr>
            <tr><td><input type="checkbox" name="ids[]" value="2" class="qap-mig-row" data-qap-manual="1"></td></tr></table>
            <span class="qap-mig-count" data-total="2"></span>
            <button type="submit" class="qap-mig-submit">Copy <span class="qap-mig-submitcount"></span></button></form>`);
    (await load('migrate')).init();
    await settle();
    const rows = [...document.querySelectorAll('.qap-mig-row')];
    return {
        rows, all: document.querySelector('.qap-mig-all'), submit: document.querySelector('.qap-mig-submit'),
        count: document.querySelector('.qap-mig-count'),
        check: async(box, on = true) => {
            box.checked = on;
            send(box, 'change');
            await settle();
        },
    };
};

test('The number of selected questions is shown', async() => {
    const list = await open();
    assert.equal(list.submit.disabled, true);
    await list.check(list.rows[0]);
    assert.equal(list.all.indeterminate, true);
    await list.check(list.all);
    assert.ok(list.rows.every((row) => row.checked));
    assert.match(list.count.textContent, /2.*2/);
    assert.equal(list.submit.disabled, false);
});

test('The button works again after the way back from the next page', async() => {
    const list = await open();
    await list.check(list.rows[0]);
    list.submit.click();
    assert.equal(document.submitted.length, 1);
    assert.equal(list.submit.disabled, true);
    send(window, 'pageshow', {persisted: true});
    await settle();
    assert.equal(list.submit.disabled, false);
});

test('Questions that need work are confirmed each time', async() => {
    const list = await open();
    await list.check(list.rows[1]);
    list.submit.click();
    await settle();
    assert.equal(document.submitted.length, 0);
    seen.questions[0].answer(true);
    await settle();
    assert.equal(document.submitted.length, 1);
    send(window, 'pageshow', {persisted: true});
    await settle();
    list.submit.click();
    await settle();
    assert.equal(seen.questions.length, 2);
});
