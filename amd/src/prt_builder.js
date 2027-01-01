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
 * Visual editor for response trees. The trees are saved as JSON in the "prts" text area,
 * which stays the single source of truth: the cards write to it on every change, and
 * changes typed into the JSON are read back.
 *
 * @module     qtype_algebrapro/prt_builder
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/* eslint-disable no-nested-ternary */

import Templates from 'core/templates';
import {getString, getStrings} from 'core/str';
import {add as addToast} from 'core/toast';
import Notification from 'core/notification';

/** @type {RegExp} Valid names of trees. The server takes up to 20 characters. */
const NAME = /^[A-Za-z][A-Za-z0-9_]{0,19}$/;

/**
 * The builder for one form.
 */
class Builder {
    /**
     * @param {HTMLTextAreaElement} textarea
     * @param {Object} config Configuration from the form.
     */
    constructor(textarea, config) {
        this.textarea = textarea;
        this.config = config;
        this.fitem = textarea.closest('.fitem') || textarea.parentElement;
        this.container = document.createElement('div');
        this.container.className = 'qap-prt-builder-host mb-3';
        this.fitem.parentElement.insertBefore(this.container, this.fitem);
        this.serverError = (document.getElementById('id_error_prts')?.textContent || '').trim();
        this.uid = 0;
        this.strings = {};
        this.prts = [];
    }

    /**
     * Load strings, read the JSON and draw.
     */
    async start() {
        const keys = [
            ...this.config.tests.map((t) => 'at_' + t), 'mode_set', 'mode_add', 'mode_subtract', 'stop',
            'truebranch', 'falsebranch', 'showjson', 'hidejson', 'vd_badjson',
            // These are only loaded, so that the messages also come without a connection.
            'vd_badprtname', 'vd_duplicateprt', 'vd_prtweight', 'vd_nofirstnode', 'vd_nodeempty', 'vd_badscore', 'vd_unreachable',
            'nodeadded', 'noderemoved', 'prtadded', 'prtremoved',
        ];
        const param = {prt: '', node: ''};
        const values = await getStrings(keys.map((key) => ({key, component: 'qtype_algebrapro', param})));
        keys.forEach((key, i) => {
            this.strings[key] = values[i];
        });
        this.container.addEventListener('input', (e) => this.onEdit(e));
        this.container.addEventListener('change', (e) => this.onEdit(e));
        this.container.addEventListener('click', (e) => this.onClick(e));
        this.textarea.addEventListener('input', () => this.readJson(true));
        this.textarea.addEventListener('qap:reload', () => this.readJson(true));
        if (!this.readJson(false)) {
            this.showJson(true);
        } else {
            this.showJson(this.serverError !== '');
        }
        await this.render();
    }

    /**
     * Read the trees from the text area.
     *
     * @param {boolean} redraw Draw the cards again when the JSON is valid.
     * @returns {boolean} Whether the JSON was valid.
     */
    readJson(redraw) {
        try {
            const data = JSON.parse(this.textarea.value || '[]');
            if (!Array.isArray(data)) {
                throw new Error('not a list');
            }
            this.prts = data.map((prt) => this.normalisePrt(prt));
            this.jsonError = false;
        } catch (e) {
            this.jsonError = true;
        }
        if (redraw && !this.jsonError) {
            this.render();
        } else if (redraw) {
            this.validate();
        }
        return !this.jsonError;
    }

    /**
     * Fill missing fields, as the server does.
     *
     * @param {Object} prt
     * @returns {Object}
     */
    normalisePrt(prt) {
        const nodes = (Array.isArray(prt.nodes) ? prt.nodes : []).map((node, i) => {
            const branch = (b, score) => ({
                mode: ['=', '+', '-'].includes(b?.mode) ? b.mode : '=',
                score: Number.isFinite(Number(b?.score)) && b?.score !== '' ? Number(b.score) : score,
                feedback: String(b?.feedback ?? ''),
                next: Number.isInteger(Number(b?.next)) ? Number(b.next) : -1,
                note: String(b?.note ?? ''),
            });
            return {
                id: Number.isInteger(Number(node.id)) ? Number(node.id) : i + 1,
                description: String(node.description ?? ''),
                test: this.config.tests.includes(node.test) ? node.test : 'AlgEquiv',
                sans: String(node.sans ?? ''),
                tans: String(node.tans ?? ''),
                options: String(node.options ?? ''),
                quiet: !!node.quiet,
                "true": branch(node.true, 1),
                "false": branch(node.false, 0),
            };
        });
        return {
            name: String(prt.name ?? ''),
            weight: prt.weight === undefined ? 1 : Number(prt.weight),
            feedbackvars: String(prt.feedbackvars ?? ''),
            first: Number.isInteger(Number(prt.first)) ? Number(prt.first) : (nodes[0]?.id ?? 1),
            nodes: nodes,
        };
    }

    /**
     * Write the trees to the text area.
     */
    writeJson() {
        this.textarea.value = JSON.stringify(this.prts, null, 4);
        this.jsonError = false;
    }

    /**
     * Template context for the cards.
     *
     * @returns {Object}
     */
    context() {
        const s = this.strings;
        const modes = (current) => [['=', s.mode_set], ['+', s.mode_add], ['-', s.mode_subtract]]
            .map(([value, label]) => ({value, label, selected: value === current}));
        return {
            prts: this.prts.map((prt, p) => ({
                index: p,
                number: p + 1,
                name: prt.name,
                weight: prt.weight,
                feedbackvars: prt.feedbackvars,
                canremove: this.prts.length > 1,
                firsts: prt.nodes.map((n) => ({value: n.id, label: n.id, selected: n.id === prt.first})),
                nodes: prt.nodes.map((node, n) => {
                    const uid = 'q' + (++this.uid);
                    const nexts = (current) => [{value: -1, label: s.stop, selected: current === -1}].concat(
                        prt.nodes.filter((o) => o.id !== node.id)
                            .map((o) => ({value: o.id, label: '→ ' + o.id, selected: o.id === current})));
                    return {
                        index: n,
                        uid: uid,
                        id: node.id,
                        description: node.description,
                        tests: this.config.tests.map((t) => ({value: t, label: s['at_' + t], selected: t === node.test})),
                        sans: node.sans,
                        tans: node.tans,
                        options: node.options,
                        showoptions: this.config.optiontests.includes(node.test),
                        quiet: node.quiet,
                        canremove: prt.nodes.length > 1,
                        branches: ['true', 'false'].map((key) => ({
                            key: key,
                            istrue: key === 'true',
                            label: key === 'true' ? s.truebranch : s.falsebranch,
                            modes: modes(node[key].mode),
                            score: node[key].score,
                            nexts: nexts(node[key].next),
                            feedback: node[key].feedback,
                            note: node[key].note,
                        })),
                    };
                }),
            })),
        };
    }

    /**
     * Draw the cards.
     *
     * @returns {Promise}
     */
    async render() {
        if (this.jsonError) {
            this.validate();
            return;
        }
        const {html, js} = await Templates.renderForPromise('qtype_algebrapro/prt_builder', this.context());
        Templates.replaceNodeContents(this.container, html, js);
        this.container.querySelector('[data-action="toggle-json"]').textContent =
            this.fitem.classList.contains('d-none') ? this.strings.showjson : this.strings.hidejson;
        this.validate();
    }

    /**
     * Show or hide the JSON text area.
     *
     * @param {boolean} visible
     */
    showJson(visible) {
        this.fitem.classList.toggle('d-none', !visible);
        const button = this.container.querySelector('[data-action="toggle-json"]');
        if (button) {
            button.textContent = visible ? this.strings.hidejson : this.strings.showjson;
            button.setAttribute('aria-expanded', visible ? 'true' : 'false');
        }
    }

    /**
     * A field of the cards changed.
     *
     * @param {Event} e
     */
    onEdit(e) {
        const field = e.target.dataset?.field;
        const prtEl = e.target.closest('[data-prt]');
        if (!field || !prtEl) {
            return;
        }
        const prt = this.prts[Number(prtEl.dataset.prt)];
        const nodeEl = e.target.closest('[data-node]');
        const branchEl = e.target.closest('[data-branch]');
        const value = e.target.type === 'checkbox' ? e.target.checked : e.target.value;
        if (!nodeEl) {
            prt[field] = field === 'weight' ? (value === '' ? '' : Number(value))
                : (field === 'first' ? Number(value) : value);
        } else {
            const node = prt.nodes[Number(nodeEl.dataset.node)];
            if (branchEl) {
                const branch = node[branchEl.dataset.branch];
                branch[field] = field === 'score' ? (value === '' ? '' : Number(value))
                    : (field === 'next' ? Number(value) : value);
            } else {
                node[field] = value;
                if (field === 'test') {
                    nodeEl.querySelector('.qap-node-options')
                        .classList.toggle('d-none', !this.config.optiontests.includes(value));
                }
            }
        }
        this.writeJson();
        this.validate();
    }

    /**
     * A button of the cards was pressed.
     *
     * @param {Event} e
     */
    async onClick(e) {
        const button = e.target.closest('[data-action]');
        if (!button) {
            return;
        }
        e.preventDefault();
        const action = button.dataset.action;
        const prtEl = button.closest('[data-prt]');
        const p = prtEl ? Number(prtEl.dataset.prt) : -1;
        let message = null;
        let focus = null;
        if (action === 'toggle-json') {
            this.showJson(this.fitem.classList.contains('d-none'));
            return;
        }
        if (action === 'add-node') {
            const prt = this.prts[p];
            const id = Math.max(0, ...prt.nodes.map((n) => n.id)) + 1;
            const last = prt.nodes[prt.nodes.length - 1];
            prt.nodes.push(this.newNode(id, last ? last.sans : this.firstInput()));
            // Link the new node from the false branch of the last node when that branch stops.
            if (last && last.false.next === -1) {
                last.false.next = id;
            }
            message = getString('nodeadded', 'qtype_algebrapro', id);
            focus = `[data-prt="${p}"] [data-node="${prt.nodes.length - 1}"] [data-field="tans"]`;
        } else if (action === 'remove-node') {
            const prt = this.prts[p];
            const n = Number(button.closest('[data-node]').dataset.node);
            const id = prt.nodes[n].id;
            prt.nodes.splice(n, 1);
            prt.nodes.forEach((node) => ['true', 'false'].forEach((k) => {
                if (node[k].next === id) {
                    node[k].next = -1;
                }
            }));
            if (prt.first === id) {
                prt.first = prt.nodes[0].id;
            }
            message = getString('noderemoved', 'qtype_algebrapro', id);
            focus = `[data-prt="${p}"] [data-action="add-node"]`;
        } else if (action === 'add-prt') {
            const used = new Set(this.prts.map((prt) => prt.name));
            let i = this.prts.length + 1;
            while (used.has('prt' + i)) {
                i++;
            }
            this.prts.push({name: 'prt' + i, weight: 1, feedbackvars: '', first: 1,
                nodes: [this.newNode(1, this.firstInput())]});
            message = getString('prtadded', 'qtype_algebrapro', 'prt' + i);
            focus = `[data-prt="${this.prts.length - 1}"] [data-field="tans"]`;
        } else if (action === 'remove-prt') {
            const name = this.prts[p].name;
            this.prts.splice(p, 1);
            message = getString('prtremoved', 'qtype_algebrapro', name);
            focus = '[data-action="add-prt"]';
        } else {
            return;
        }
        this.writeJson();
        await this.render();
        this.container.querySelector(focus)?.focus();
        addToast(await message);
    }

    /**
     * Name of the first answer box on the form.
     *
     * @returns {string}
     */
    firstInput() {
        return document.querySelector('input[name="inputname[0]"]')?.value || 'ans1';
    }

    /**
     * A new node.
     *
     * @param {number} id
     * @param {string} sans
     * @returns {Object}
     */
    newNode(id, sans) {
        return {id: id, description: '', test: 'AlgEquiv', sans: sans, tans: '', options: '', quiet: false,
            "true": {mode: '=', score: 1, feedback: '', next: -1, note: ''},
            "false": {mode: '=', score: 0, feedback: '', next: -1, note: ''}};
    }

    /**
     * Check the trees and mark the problems next to their fields, as the server would on saving.
     */
    async validate() {
        const problems = [];
        const box = this.container.querySelector('.qap-prt-problems');
        this.container.querySelectorAll('.is-invalid').forEach((el) => {
            el.classList.remove('is-invalid');
            el.removeAttribute('aria-invalid');
        });
        const flag = (selector, key, a) => {
            const el = selector ? this.container.querySelector(selector) : null;
            if (el) {
                el.classList.add('is-invalid');
                el.setAttribute('aria-invalid', 'true');
            }
            problems.push({text: getString(key, 'qtype_algebrapro', a), selector: selector});
        };
        if (this.jsonError) {
            problems.push({text: Promise.resolve(this.strings.vd_badjson), selector: null});
        } else {
            const names = new Set();
            this.prts.forEach((prt, p) => {
                const at = (rest) => `[data-prt="${p}"] ${rest}`;
                const a = {prt: prt.name};
                if (!NAME.test(prt.name)) {
                    flag(at('[data-field="name"]'), 'vd_badprtname', prt.name);
                } else if (names.has(prt.name)) {
                    flag(at('[data-field="name"]'), 'vd_duplicateprt', prt.name);
                }
                names.add(prt.name);
                if (!(Number(prt.weight) > 0)) {
                    flag(at('[data-field="weight"]'), 'vd_prtweight', a);
                }
                const ids = prt.nodes.map((n) => n.id);
                if (!ids.includes(prt.first)) {
                    flag(at('[data-field="first"]'), 'vd_nofirstnode', a);
                }
                prt.nodes.forEach((node, n) => {
                    const nat = (rest) => at(`[data-node="${n}"] ${rest}`);
                    const na = {prt: prt.name, node: node.id};
                    if (node.sans.trim() === '') {
                        flag(nat('[data-field="sans"]'), 'vd_nodeempty', na);
                    }
                    if (node.tans.trim() === '') {
                        flag(nat('[data-field="tans"]'), 'vd_nodeempty', na);
                    }
                    ['true', 'false'].forEach((k) => {
                        const score = node[k].score;
                        if (score === '' || !(Number(score) >= 0 && Number(score) <= 1)) {
                            flag(nat(`[data-branch="${k}"] [data-field="score"]`), 'vd_badscore', na);
                        }
                    });
                });
                // Nodes that cannot be reached from the first node.
                const seen = new Set();
                const walk = (id) => {
                    const node = prt.nodes.find((x) => x.id === id);
                    if (!node || seen.has(id)) {
                        return;
                    }
                    seen.add(id);
                    walk(node.true.next);
                    walk(node.false.next);
                };
                walk(prt.first);
                prt.nodes.forEach((node, n) => {
                    if (!seen.has(node.id) && ids.includes(prt.first)) {
                        flag(at(`[data-node="${n}"] .qap-node-header`), 'vd_unreachable', {prt: prt.name, node: node.id});
                    }
                });
            });
        }
        if (this.serverError) {
            problems.push({text: Promise.resolve(this.serverError), selector: null});
        }
        if (!box) {
            return;
        }
        const own = this.turn = (this.turn ?? 0) + 1;
        const texts = await Promise.all(problems.map((pr) => pr.text));
        if (own !== this.turn) {
            // Something was changed while the texts were loading.
            return;
        }
        const list = box.querySelector('.qap-prt-problemlist');
        list.replaceChildren(...texts.map((text, i) => {
            const li = document.createElement('li');
            const selector = problems[i].selector;
            if (selector && this.container.querySelector(selector)) {
                const link = document.createElement('a');
                link.href = '#';
                link.textContent = text;
                link.addEventListener('click', (e) => {
                    e.preventDefault();
                    const target = this.container.querySelector(selector);
                    (target.matches('input, select, textarea') ? target : target.querySelector('input'))?.focus();
                });
                li.append(link);
            } else {
                li.textContent = text;
            }
            return li;
        }));
        box.classList.toggle('d-none', texts.length === 0);
    }
}

/** @type {Builder|null} The builder of this page. */
let builder = null;

/**
 * Start the builder.
 *
 * @param {Object} config Configuration from the form.
 * @returns {Promise<Builder|null>}
 */
export const init = async(config) => {
    const textarea = document.querySelector('textarea[name="prts"]');
    if (!textarea || builder) {
        return builder;
    }
    builder = new Builder(textarea, config);
    try {
        await builder.start();
    } catch (e) {
        Notification.exception(e);
    }
    return builder;
};

/**
 * Read the JSON again after another module changed it, such as a starter template.
 */
export const reload = () => {
    if (builder) {
        builder.readJson(true);
    }
};
