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
 * STACK migration page: selection count, select all and filters that apply on change.
 *
 * @module     qtype_algebrapro/migrate
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import Notification from 'core/notification';

/**
 * Initialise the page.
 */
export const init = () => {
    const form = document.querySelector('.qap-mig-form');
    document.querySelectorAll('[data-qap-autosubmit]').forEach((select) => {
        select.addEventListener('change', () => {
            // A new bank has other categories: start with all of them.
            if (select.name === 'contextid') {
                const category = select.form.querySelector('[name="categoryid"]');
                if (category) {
                    category.value = '0';
                }
            }
            select.form.submit();
        });
    });
    if (!form) {
        return;
    }
    const all = form.querySelector('.qap-mig-all');
    const rows = Array.from(form.querySelectorAll('.qap-mig-row'));
    const count = form.querySelector('.qap-mig-count');
    const submit = form.querySelector('.qap-mig-submit');
    const submitCount = form.querySelector('.qap-mig-submitcount');

    const update = async() => {
        const selected = rows.filter((r) => r.checked).length;
        rows.forEach((r) => r.closest('tr').classList.toggle('qap-selected', r.checked));
        if (all) {
            all.checked = selected > 0 && selected === rows.length;
            all.indeterminate = selected > 0 && selected < rows.length;
        }
        submit.disabled = selected === 0;
        submitCount.textContent = String(selected);
        const text = await getString('selectedcount', 'qtype_algebrapro', {selected: selected, total: count.dataset.total})
            .catch(() => '');
        if (selected === rows.filter((r) => r.checked).length) {
            count.textContent = text;
        }
    };

    all?.addEventListener('change', () => {
        rows.forEach((r) => {
            r.checked = all.checked;
        });
        update();
    });
    rows.forEach((r) => r.addEventListener('change', update));

    form.addEventListener('submit', async(e) => {
        const manual = rows.some((r) => r.checked && r.dataset.qapManual);
        if (!manual || form.dataset.confirmed) {
            submit.disabled = true;
            return;
        }
        e.preventDefault();
        try {
            await Notification.saveCancelPromise(
                getString('duplicateselected', 'qtype_algebrapro'),
                getString('duplicatemanual', 'qtype_algebrapro'),
                getString('duplicateselected', 'qtype_algebrapro'),
            );
            form.dataset.confirmed = '1';
            form.requestSubmit(submit);
        } catch (err) {
            // Cancelled: nothing to do.
        }
    });
    // The back button shows the page as it was left: with a locked button.
    window.addEventListener('pageshow', () => {
        delete form.dataset.confirmed;
        update();
    });
    update();
};
