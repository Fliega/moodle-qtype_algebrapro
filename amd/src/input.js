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
 * Student answer boxes: live formula preview, syntax hints and the maths keypad.
 *
 * One call per question on the page. Everything is found inside the question's own outer
 * element, so several AlgebraPro questions on one page do not interfere.
 *
 * @module     qtype_algebrapro/input
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Notification from 'core/notification';
import {getString} from 'core/str';
import {notifyFilterContentUpdated} from 'core_filters/events';
import {parse} from 'qtype_algebrapro/mathparser';

/** @type {number} Delay after the last key press before the preview updates, in ms. */
const DELAY = 250;

/**
 * Put text at the cursor. A "|" in the snippet marks where the cursor goes; selected text is
 * placed there, so selecting x+1 and pressing the root key gives sqrt(x+1).
 *
 * @param {HTMLInputElement} field
 * @param {string} snippet
 */
export const insertAtCursor = (field, snippet) => {
    const start = field.selectionStart ?? field.value.length;
    const end = field.selectionEnd ?? field.value.length;
    const selected = field.value.slice(start, end);
    const marker = snippet.indexOf('|');
    const text = snippet.replace('|', () => selected);
    field.value = field.value.slice(0, start) + text + field.value.slice(end);
    const cursor = start + (marker < 0 ? text.length : marker + selected.length);
    field.focus();
    field.setSelectionRange(cursor, cursor);
    field.dispatchEvent(new Event('input', {bubbles: true}));
};

/**
 * Wire up one answer box.
 *
 * @param {HTMLElement} wrapper The .qap-input element.
 * @param {HTMLElement} root The question.
 */
const setupInput = (wrapper, root) => {
    const field = document.getElementById(wrapper.dataset.qapInput);
    if (!field || field.readOnly) {
        return;
    }
    const options = {
        variables: (wrapper.dataset.variables || '').split(',').map((v) => v.trim()).filter((v) => v !== ''),
        decimalComma: wrapper.dataset.decimalcomma === '1',
        type: wrapper.dataset.type || 'algebraic',
    };
    const area = root.querySelector(`[data-qap-validation="${CSS.escape(field.id)}"]`);
    const live = area && area.dataset.live === '1';
    const mathjax = area && area.querySelector('.qap-math .filter_mathjaxloader_equation') !== null;
    let timer = null;
    let lastValue = field.value;

    const show = (el, visible) => el && el.classList.toggle('d-none', !visible);

    const mark = (invalid) => {
        field.classList.toggle('is-invalid', invalid);
        if (invalid) {
            field.setAttribute('aria-invalid', 'true');
        } else {
            field.removeAttribute('aria-invalid');
        }
    };

    const update = async() => {
        const value = field.value;
        if (value === lastValue && !area.dataset.dirty) {
            return;
        }
        lastValue = value;
        area.dataset.dirty = '';
        const result = parse(value, options);
        const ok = area.querySelector('.qap-ok');
        const preview = area.querySelector('.qap-preview');
        const error = area.querySelector('.qap-error');
        show(area, result.status !== 'blank');
        if (result.status === 'valid') {
            const math = area.querySelector('.qap-math');
            if (mathjax) {
                const span = document.createElement('span');
                span.className = 'filter_mathjaxloader_equation';
                span.textContent = '\\(' + result.latex + '\\)';
                math.replaceChildren(span);
                notifyFilterContentUpdated([math]);
            } else {
                math.replaceChildren();
            }
            area.querySelector('.qap-plain code').textContent = result.plain;
            show(ok, true);
            show(preview, true);
            show(error, false);
            mark(false);
        } else if (result.status === 'invalid') {
            // The old preview goes at once: the message may take a moment, or never come without a connection.
            show(ok, false);
            show(preview, false);
            const message = await getString('err_' + result.code, 'qtype_algebrapro', result.a);
            if (field.value !== value) {
                // The student kept typing while the string loaded.
                return;
            }
            area.querySelector('.qap-error-text').textContent = message;
            show(error, true);
        } else {
            show(ok, false);
            show(preview, false);
            show(error, false);
            mark(false);
        }
    };

    if (live) {
        field.addEventListener('input', () => {
            clearTimeout(timer);
            timer = setTimeout(() => update().catch(() => show(area.querySelector('.qap-error'), false)), DELAY);
        });
        // Mark the field invalid only when the student leaves it, so typing is not interrupted.
        field.addEventListener('blur', () => {
            mark(parse(field.value, options).status === 'invalid');
        });
    }

    const toggle = wrapper.querySelector('.qap-keypad-toggle');
    const keypad = toggle ? document.getElementById(toggle.getAttribute('aria-controls')) : null;
    if (toggle && keypad) {
        toggle.addEventListener('click', () => {
            const open = toggle.getAttribute('aria-expanded') !== 'true';
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            keypad.classList.toggle('d-none', !open);
            toggle.querySelector('[aria-hidden]').textContent = open ? '−' : '+';
        });
        // A second click while the dialogue is loading must not open another one.
        let opening = false;
        keypad.addEventListener('click', (e) => {
            const key = e.target.closest('.qap-key');
            if (!key) {
                return;
            }
            e.preventDefault();
            if (key.classList.contains('qap-matrix-open')) {
                if (!opening) {
                    opening = true;
                    import('qtype_algebrapro/matrix_builder').then((builder) => builder.open(field, options, key))
                        .catch(Notification.exception).finally(() => {
                            opening = false;
                        });
                }
                return;
            }
            insertAtCursor(field, key.dataset.insert);
        });
        // Keep the cursor position in the field when a key is pressed with the mouse.
        keypad.addEventListener('mousedown', (e) => {
            if (e.target.closest('.qap-key')) {
                e.preventDefault();
            }
        });
    }
};

/**
 * Initialise the answer boxes of one question.
 *
 * @param {string} rootId Id of the question's outer element.
 */
export const init = (rootId) => {
    const root = document.getElementById(rootId);
    if (!root || root.dataset.qapReady) {
        return;
    }
    root.dataset.qapReady = '1';
    root.querySelectorAll('.qap-input[data-qap-input]').forEach((wrapper) => setupInput(wrapper, root));
};
