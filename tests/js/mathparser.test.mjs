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
 * The page reads an answer as the server does: both use the list in tests/fixtures/answers.json.
 *
 * @module     qtype_algebrapro/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {test} from 'node:test';
import {load, modules, page} from './kit/moodle.mjs';

const answers = JSON.parse(readFileSync(new URL('../fixtures/answers.json', import.meta.url), 'utf8'));

for (const name of modules()) {
    test(`${name} loads and exports something`, async() => {
        page();
        assert.ok(Object.keys(await load(name)).length);
    });
}

for (const answer of answers) {
    test(`${answer.type ?? 'algebraic'}: ${JSON.stringify(answer.text)}`, async() => {
        page();
        const {parse} = await load('mathparser');
        const read = (text) => parse(text, {variables: ['x'], decimalComma: answer.comma ?? true, type: answer.type ?? 'algebraic'});
        const result = read(answer.text);
        if (answer.blank) {
            assert.equal(result.status, 'blank');
            return;
        }
        assert.equal(result.code, answer.error ?? '');
        assert.equal(result.status, answer.error ? 'invalid' : 'valid');
        if (answer.plain) {
            assert.equal(result.plain.replaceAll(' ', ''), answer.plain);
        }
        if (answer.same) {
            assert.equal(result.plain, read(answer.same).plain);
        }
    });
}

test('A number with many letters that are no units is read at once', async() => {
    page();
    const {parse} = await load('mathparser');
    const start = performance.now();
    const result = parse('3 ' + 'm '.repeat(1990) + 'zz', {type: 'units'});
    assert.equal(result.status, 'invalid');
    // A generous limit, because the test also runs on slow and busy machines.
    assert.ok(performance.now() - start < 10000, `${performance.now() - start} ms`);
});
