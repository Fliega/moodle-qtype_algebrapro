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
 * The editing form: preview of a variant, stress test, response trees, and a server that does not answer.
 *
 * @module     qtype_algebrapro/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {mock, test} from 'node:test';
import {key, load, page, refusal, seen, server, settle, stub, template, texts, type} from './kit/moodle.mjs';

const PREVIEW = {ok: false, problems: ['Random variable "a": the character "<" cannot be used & more.'], variables: [{name: 'a', value: '<b>3</b>'}],
    questiontext: '<p>Text</p>', models: [{name: 'ans1', value: '2*x'}], scores: [{name: 'prt1', score: 0.5}]};
const STRESS = {total: 50, checked: 50, passed: 49, failures: [{seed: 7, message: 'a<3 & b'}], timedout: false, ms: 1};
const node = (id, next = -1) => ({id, test: 'AlgEquiv', sans: 'ans1', tans: 'x', options: '', quiet: false,
    "true": {mode: '=', score: 1, feedback: '', next: -1, note: ''}, "false": {mode: '=', score: 0, feedback: '', next, note: ''}});

/**
 * Opens the editing form with two response trees.
 *
 * @param {String} [tolerance]
 * @returns {Promise<Object>}
 */
const open = async(tolerance = '0.01') => {
    page(`<form id="mform1"><input id="id_name"><textarea id="id_questiontext"></textarea><textarea id="id_randomvars"></textarea>
        <input id="id_variables" value="x"><input name="inputname[0]" value="ans1"><select name="inputtype[0]"><option>algebraic</option></select>
        <input name="inputmodel[0]" value="2*x"><input name="inputsize[0]" value="20"><input name="inputhint[0]">
        <input id="id_tolerance" value="${tolerance}"><input id="id_numvariants" value="50">
        <div class="qap-authoring-config"></div>${template('simulator')}${template('stress_test')}
        <div><div class="fitem"><textarea name="prts"></textarea></div></div><button type="submit">Save</button></form>`);
    stub('editor_tiny/editor', {getInstanceForElementId: () => null});
    document.querySelector('.qap-authoring-config').dataset.qapConfig = JSON.stringify({contextid: 5, templates: {},
        tests: ['AlgEquiv', 'NumRelative'], optiontests: ['NumRelative']});
    document.querySelector('[name="prts"]').value = JSON.stringify([{name: 'prt1', weight: 1, first: 1, nodes: [node(1, 2), node(2)]},
        {name: 'prt2', weight: 1, first: 1, nodes: [node(1)]}]);
    server.answers({'qtype_algebrapro_preview_variant': PREVIEW, 'qtype_algebrapro_stress_test': STRESS});
    (await load('authoring')).init();
    await settle(30);
    const find = (selector) => document.querySelector(selector);
    return {find, trees: () => JSON.parse(find('[name="prts"]').value), problems: () => find('.qap-prt-problems').textContent};
};

test('A variant is shown with its problems, as text', async() => {
    const {find} = await open();
    find('.qap-sim-next').click();
    await settle(30);
    assert.equal(server.named('preview_variant')[0].args.seed, 2);
    assert.ok(find('.qap-sim-result').textContent.includes(PREVIEW.problems[0]));
    assert.ok(find('.qap-sim-result').textContent.includes('<b>3</b>'));
    assert.equal(find('.qap-sim-run').disabled, false);
    assert.equal(seen.pending.length, 0);
});

test('The tolerance counts with a decimal comma too', async() => {
    const {find} = await open('0,01');
    find('.qap-sim-run').click();
    await settle(30);
    assert.equal(server.named('preview_variant')[0].args.tolerance, 0.01);
});

test('The return key in the number of the variant shows it and does not save the question', async() => {
    const {find} = await open();
    type(find('.qap-sim-seed'), '4');
    assert.equal(key(find('.qap-sim-seed'), 'Enter'), false);
    key(find('.qap-sim-seed'), 'Enter');
    await settle(30);
    assert.deepEqual(server.named('preview_variant').map((one) => one.args.seed), [4]);
});

for (const state of ['refused', 'down', 'garbage']) {
    test(`Without a proper answer (${state}) the author gets advice and can try again`, async() => {
        const {find} = await open();
        server.state = state;
        find('.qap-sim-run').click();
        find('.qap-stress-run').click();
        await settle(30);
        assert.equal(find('.qap-sim-result').textContent, texts.noanswer);
        assert.equal(find('.qap-stress-result').textContent, `⚠ ${texts.noanswer}`);
        assert.equal(seen.exceptions.length, 0);
        assert.equal(seen.pending.length, 0);
        server.state = 'ok';
        find('.qap-stress-run').click();
        await settle(30);
        assert.match(find('.qap-stress-result').textContent, /49\/50/);
        assert.equal(find('.qap-stress-failures').textContent, 'Variant 7: a<3 & b');
    });
}

test('A server that hangs is given up after a minute', async() => {
    const {find} = await open();
    mock.timers.enable({apis: ['setTimeout']});
    server.state = 'hanging';
    find('.qap-stress-run').click();
    await settle();
    assert.equal(find('.qap-stress-run').disabled, true);
    mock.timers.tick(61000);
    await settle();
    mock.timers.reset();
    assert.equal(find('.qap-stress-run').disabled, false);
    assert.ok(find('.qap-stress-result').textContent.includes(texts.noanswer));
});

test('A refusal is shown in the words of the server', async() => {
    const {find} = await open();
    server.answers({'qtype_algebrapro_preview_variant': refusal('nopermissions', 'You may not do that.')});
    find('.qap-sim-run').click();
    await settle(30);
    assert.equal(find('.qap-sim-result').textContent, 'You may not do that.');
});

test('The buttons work when texts cannot be loaded', async() => {
    const {find} = await open();
    Object.assign(server, {state: 'refused'});
    const strings = globalThis.stubsOfMoodle('core/str');
    stub('core/str', {...strings, getString: async() => {
        throw new TypeError('Failed to fetch');
    }});
    for (const selector of ['.qap-sim-run', '.qap-stress-run']) {
        find(selector).click();
        await settle(30);
        assert.equal(find(selector).disabled, false);
    }
    assert.equal(seen.pending.length, 0);
});

test('Renaming a tree keeps its field, so that the next key or click is not lost', async() => {
    const {find, trees, problems} = await open();
    const field = find('#qap-prt-0-name');
    const button = find('[data-prt="1"] [data-action="add-node"]');
    type(field, 'prt2');
    field.dispatchEvent(new window.Event('change', {bubbles: true}));
    await settle(30);
    assert.ok(field.isConnected && button.isConnected);
    assert.ok(problems().includes(texts.vd_duplicateprt.replace('{$a}', 'prt2')));
    // The server takes names of up to 20 characters.
    type(field, 'abcdefghijklmnopqrstu');
    await settle(30);
    assert.ok(problems().includes(texts.vd_badprtname.replace('{$a}', 'abcdefghijklmnopqrstu')));
    type(field, 'first');
    await settle(30);
    assert.ok(find('.qap-prt-problems').classList.contains('d-none'));
    button.click();
    await settle(30);
    assert.deepEqual(trees().map((tree) => [tree.name, tree.nodes.length]), [['first', 2], ['prt2', 2]]);
    assert.ok(document.activeElement === find('[data-prt="1"] [data-node="1"] [data-field="tans"]'));
});

test('A removed node leaves no branch that leads to it', async() => {
    const {find, trees} = await open();
    find('[data-prt="0"] [data-node="1"] [data-action="remove-node"]').click();
    await settle(30);
    assert.deepEqual(trees()[0].nodes.map((one) => [one.id, one.false.next]), [[1, -1]]);
});
