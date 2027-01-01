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
 * Editing form: starter templates, variant preview, stress test and the response tree editor.
 *
 * @module     qtype_algebrapro/authoring
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Templates from 'core/templates';
import Notification from 'core/notification';
import Pending from 'core/pending';
import {getString, getStrings} from 'core/str';
import {add as addToast} from 'core/toast';
import {notifyFilterContentUpdated} from 'core_filters/events';
import {request} from 'qtype_algebrapro/request';
import * as PrtBuilder from 'qtype_algebrapro/prt_builder';

/** @type {string} Session storage key for a template waiting for more answer box rows. */
const PENDINGKEY = 'qtype_algebrapro_pendingtemplate';

/**
 * Read the HTML of an editor field, whatever editor is in use.
 *
 * @param {string} id Text area id, such as id_questiontext.
 * @returns {Promise<string>}
 */
const getEditorContent = async(id) => {
    try {
        const tiny = await import('editor_tiny/editor');
        const instance = tiny.getInstanceForElementId(id);
        if (instance) {
            return instance.getContent();
        }
    } catch (e) {
        // TinyMCE is not the editor on this site.
    }
    return document.getElementById(id)?.value || '';
};

/**
 * Set the HTML of an editor field, whatever editor is in use.
 *
 * @param {string} id
 * @param {string} html
 */
const setEditorContent = async(id, html) => {
    const textarea = document.getElementById(id);
    if (textarea) {
        textarea.value = html;
    }
    try {
        const tiny = await import('editor_tiny/editor');
        const instance = tiny.getInstanceForElementId(id);
        if (instance) {
            instance.setContent(html);
            return;
        }
    } catch (e) {
        // Not TinyMCE: the text area value above is enough for plain text areas.
    }
    const editable = document.getElementById(id + 'editable');
    if (editable) {
        // Atto keeps a content-editable copy next to the text area.
        editable.innerHTML = html;
    }
};

/**
 * Answer box rows of the form.
 *
 * @returns {HTMLInputElement[]} The name fields, in order.
 */
const inputRows = () => Array.from(document.querySelectorAll('input[name^="inputname["]'))
    .sort((a, b) => Number(a.name.match(/\d+/)[0]) - Number(b.name.match(/\d+/)[0]));

/**
 * The answer boxes as defined on the form.
 *
 * @returns {Object[]}
 */
const collectInputs = () => inputRows().map((nameField) => {
    const i = nameField.name.match(/\d+/)[0];
    const get = (field) => document.querySelector(`[name="${field}[${i}]"]`)?.value ?? '';
    return {name: nameField.value.trim(), type: get('inputtype'), model: get('inputmodel').trim(),
        size: Number(get('inputsize')) || 20, hint: ''};
}).filter((input) => input.name !== '' || input.model !== '');

/**
 * The question definition as it is on the form now.
 *
 * @param {number} contextid
 * @returns {Promise<Object>}
 */
const collectDefinition = async(contextid) => ({
    contextid: contextid,
    questiontext: await getEditorContent('id_questiontext'),
    randomvars: document.getElementById('id_randomvars')?.value || '',
    variables: document.getElementById('id_variables')?.value || '',
    inputs: JSON.stringify(collectInputs()),
    prts: document.querySelector('textarea[name="prts"]')?.value || '[]',
    // The form also takes a decimal comma.
    tolerance: Number(document.getElementById('id_tolerance')?.value.replace(',', '.')) || 0.00001,
});

/**
 * Put a template into the form.
 *
 * @param {Object} template
 * @returns {Promise<boolean>} False when the form must first get more answer box rows.
 */
const applyTemplate = async(template) => {
    const rows = inputRows();
    if (rows.length < template.inputs.length) {
        // More rows are needed: let the form add them (it reloads), then apply the template again.
        sessionStorage.setItem(PENDINGKEY, JSON.stringify(template));
        const add = document.getElementById('id_addinputs');
        if (add) {
            add.click();
            return false;
        }
    }
    await setEditorContent('id_questiontext', template.questiontext);
    if (template.generalfeedback) {
        await setEditorContent('id_generalfeedback', template.generalfeedback);
    }
    const name = document.getElementById('id_name');
    if (name && name.value.trim() === '') {
        name.value = template.name;
    }
    document.getElementById('id_randomvars').value = template.randomvars;
    document.getElementById('id_variables').value = template.variables;
    rows.forEach((field, index) => {
        const i = field.name.match(/\d+/)[0];
        const input = template.inputs[index] || {name: '', type: 'algebraic', model: '', size: 20, hint: ''};
        field.value = input.name;
        document.querySelector(`[name="inputtype[${i}]"]`).value = input.type;
        document.querySelector(`[name="inputmodel[${i}]"]`).value = input.model;
        document.querySelector(`[name="inputsize[${i}]"]`).value = input.size;
        // The syntax hint of the question that was here before does not fit any more.
        document.querySelector(`[name="inputhint[${i}]"]`).value = input.hint ?? '';
    });
    const prts = document.querySelector('textarea[name="prts"]');
    prts.value = JSON.stringify(template.prts, null, 4);
    PrtBuilder.reload();
    addToast(await getString('templateapplied', 'qtype_algebrapro', template.name));
    return true;
};

/**
 * Starter template menu.
 *
 * @param {Object} config
 */
const setupTemplates = (config) => {
    const select = document.getElementById('id_starttemplate');
    const pending = sessionStorage.getItem(PENDINGKEY);
    if (pending) {
        sessionStorage.removeItem(PENDINGKEY);
        try {
            const template = JSON.parse(pending);
            applyTemplate(template).then(() => {
                document.getElementById('id_randomvars')?.scrollIntoView({block: 'center'});
                return null;
            }).catch(Notification.exception);
        } catch (e) {
            // Ignore a damaged stored template.
        }
    }
    if (!select || select.disabled) {
        return;
    }
    select.addEventListener('change', async() => {
        const template = config.templates[select.value];
        if (!template) {
            return;
        }
        try {
            await Notification.saveCancelPromise(
                getString('templateconfirmtitle', 'qtype_algebrapro'),
                getString('templateconfirm', 'qtype_algebrapro'),
                getString('apply', 'qtype_algebrapro'),
            );
        } catch (e) {
            select.value = '';
            return;
        }
        applyTemplate(template).catch(Notification.exception);
    });
};

/**
 * Load the texts of the buttons with the page, so that none of them has to wait for the server.
 *
 * @returns {Promise}
 */
const preload = () => getStrings([
    ...['previewloading', 'templateconfirmtitle', 'templateconfirm', 'apply'].map((key) => ({key})),
    ...['stresstestrunning', 'stressvariant', 'templateapplied'].map((key) => ({key, param: ''})),
    ...['stresstimedout', 'stresspassed', 'stressfailed'].map((key) => ({key, param: {passed: 0, total: 0, checked: 0}})),
].map((one) => ({...one, component: 'qtype_algebrapro'}))).catch(() => []);

/**
 * Variant preview.
 *
 * @param {Object} config
 */
const setupSimulator = (config) => {
    const root = document.querySelector('.qap-simulator');
    if (!root) {
        return;
    }
    const seed = root.querySelector('.qap-sim-seed');
    const result = root.querySelector('.qap-sim-result');
    const buttons = root.querySelectorAll('button');
    const run = async() => {
        if (buttons[0].disabled) {
            return;
        }
        const pending = new Pending('qtype_algebrapro/simulator');
        buttons.forEach((b) => {
            b.disabled = true;
        });
        try {
            result.textContent = await getString('previewloading', 'qtype_algebrapro');
            const args = await collectDefinition(config.contextid);
            args.seed = Math.max(1, Math.min(1000, Number(seed.value) || 1));
            const data = await request('qtype_algebrapro_preview_variant', args);
            const {html, js} = await Templates.renderForPromise('qtype_algebrapro/simulator_result', {
                seed: args.seed,
                ok: data.ok,
                problems: data.problems,
                hasproblems: data.problems.length > 0,
                variables: data.variables,
                hasvariables: data.variables.length > 0,
                questiontext: data.questiontext,
                models: data.models,
                scores: data.scores.map((s) => ({name: s.name, percent: Math.round(s.score * 1000) / 10,
                    full: s.score >= 0.9999})),
            });
            Templates.replaceNodeContents(result, html, js);
            notifyFilterContentUpdated([result]);
        } catch (e) {
            result.textContent = e.message;
        } finally {
            buttons.forEach((b) => {
                b.disabled = false;
            });
            pending.resolve();
        }
    };
    root.querySelector('.qap-sim-run').addEventListener('click', run);
    seed.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            // The key would save the question.
            e.preventDefault();
            run();
        }
    });
    root.querySelector('.qap-sim-next').addEventListener('click', () => {
        const max = Number(document.getElementById('id_numvariants')?.value) || 50;
        seed.value = String((Number(seed.value) || 0) % max + 1);
        run();
    });
};

/**
 * Stress test.
 *
 * @param {Object} config
 */
const setupStressTest = (config) => {
    const root = document.querySelector('.qap-stress');
    if (!root) {
        return;
    }
    const button = root.querySelector('.qap-stress-run');
    const box = root.querySelector('.qap-stress-box');
    const status = root.querySelector('.qap-stress-result');
    const list = root.querySelector('.qap-stress-failures');
    button.addEventListener('click', async() => {
        const pending = new Pending('qtype_algebrapro/stresstest');
        const numvariants = Math.max(1, Math.min(1000, Number(document.getElementById('id_numvariants')?.value) || 50));
        button.disabled = true;
        list.replaceChildren();
        box.classList.remove('qap-stress-fail');
        try {
            status.textContent = await getString('stresstestrunning', 'qtype_algebrapro', numvariants);
            const args = await collectDefinition(config.contextid);
            args.numvariants = numvariants;
            const data = await request('qtype_algebrapro_stress_test', args);
            const a = {passed: data.passed, total: data.total, checked: data.checked};
            const allpassed = data.passed === data.total;
            let text;
            if (data.timedout) {
                text = await getString('stresstimedout', 'qtype_algebrapro', a);
            } else {
                text = await getString(allpassed ? 'stresspassed' : 'stressfailed', 'qtype_algebrapro', a);
            }
            status.textContent = (allpassed ? '✓ ' : '⚠ ') + text;
            box.classList.toggle('qap-stress-fail', !allpassed);
            const label = await getString('stressvariant', 'qtype_algebrapro', '{seed}');
            list.replaceChildren(...data.failures.map((f) => {
                const li = document.createElement('li');
                const strong = document.createElement('strong');
                strong.textContent = label.replace('{seed}', f.seed) + ': ';
                li.append(strong, document.createTextNode(f.message));
                return li;
            }));
            addToast(text, {type: allpassed ? 'success' : 'warning'});
        } catch (e) {
            status.textContent = '⚠ ' + e.message;
            box.classList.add('qap-stress-fail');
        } finally {
            button.disabled = false;
            pending.resolve();
        }
    });
};

/**
 * Initialise the editing form.
 */
export const init = () => {
    const holder = document.querySelector('.qap-authoring-config');
    if (!holder) {
        return;
    }
    const config = JSON.parse(holder.dataset.qapConfig);
    preload();
    PrtBuilder.init(config);
    setupTemplates(config);
    setupSimulator(config);
    setupStressTest(config);
};
