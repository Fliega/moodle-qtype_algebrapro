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
 * Requests of the editing form.
 *
 * The module core/ajax leads to the login page when the session has ended, and everything typed into the form is lost.
 * Here the request fails with a message, and the form stays open.
 *
 * @module     qtype_algebrapro/request
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Config from 'core/config';
import {getString} from 'core/str';

/** @type {Promise<string>} Loaded with the page: when it is needed, there may be no connection. */
const noanswer = getString('noanswer', 'qtype_algebrapro').catch(() => '');

/** Longest wait for a reply, in milliseconds. */
const TIMEOUT = 60000;

/**
 * Calls a web service.
 *
 * @param {String} methodname Name of the function.
 * @param {Object} args Arguments.
 * @returns {Promise<Object>} Result. Fails with a message for the author.
 */
export const request = async(methodname, args) => {
    let result = null;
    const abort = new AbortController();
    const timer = setTimeout(() => abort.abort(), TIMEOUT);
    try {
        const response = await fetch(`${Config.wwwroot}/lib/ajax/service.php?sesskey=${Config.sesskey}&info=${methodname}`, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify([{index: 0, methodname, args}]),
            signal: abort.signal,
        });
        const reply = response.ok ? await response.json() : null;
        result = Array.isArray(reply) ? reply[0] : reply;
    } catch (e) {
        // No connection, no answer in time, or an error page: the same advice for all of them.
        result = null;
    } finally {
        clearTimeout(timer);
    }
    if (!result) {
        throw new Error(await noanswer);
    }
    if (result.error) {
        throw new Error(result.exception?.message ?? await noanswer);
    }
    return result.data;
};
