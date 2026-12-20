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
 * Tests for the calculations behind the sample measurement.
 * Run from the plugin folder with: node --test tests/js/estimate.test.mjs
 *
 * @copyright  2026 BlitzImage <https://blitzimage.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import assert from 'node:assert/strict';
import test from 'node:test';
import {isAnimated, keptBytes, runPool, targetSize} from '../../amd/src/estimate.js';

/** The bytes of a text, one per character. */
const ascii = (text) => [...text].map((character) => character.charCodeAt(0));
/** A PNG chunk: length, type, data and four bytes for the checksum. */
const chunk = (type, length) => [0, 0, length >> 8, length & 255, ...ascii(type), ...new Array(length + 4).fill(0)];
const PNG = [137, 80, 78, 71, 13, 10, 26, 10];
/** The start of a WebP file whose first chunk has the given type and first byte. */
const webp = (type, flags) => new Uint8Array([...ascii('RIFF'), 0, 0, 0, 0, ...ascii('WEBP'), ...ascii(type), 10, 0, 0, 0, flags, 0, 0, 0]);

test('a wide photo is scaled so that its longer edge fits', () => {
    assert.deepEqual(targetSize(4000, 3000, 1920), {width: 1920, height: 1440});
});

test('a tall photo is scaled by its height', () => {
    assert.deepEqual(targetSize(3000, 4000, 1920), {width: 1440, height: 1920});
});

test('a photo that already fits keeps its size', () => {
    assert.deepEqual(targetSize(800, 600, 1920), {width: 800, height: 600});
    assert.deepEqual(targetSize(1920, 1080, 1920), {width: 1920, height: 1080});
});

test('a very thin image never loses its last pixel', () => {
    assert.deepEqual(targetSize(10000, 10, 1920), {width: 1920, height: 2});
    assert.deepEqual(targetSize(10000, 1, 1920), {width: 1920, height: 1});
});

test('a result larger than the original counts as the original', () => {
    assert.equal(keptBytes(1000, 400), 400);
    assert.equal(keptBytes(1000, 1500), 1000);
    assert.equal(keptBytes(1000, 0), 1000);
});

test('the pool handles every item and never more than the limit at once', async() => {
    let running = 0;
    let most = 0;
    const done = [];
    await runPool([1, 2, 3, 4, 5], 2, async(item) => {
        running++;
        most = Math.max(most, running);
        await new Promise((resolve) => setTimeout(resolve, 5));
        running--;
        done.push(item);
    });
    assert.equal(most, 2);
    assert.deepEqual(done.sort(), [1, 2, 3, 4, 5]);
});

test('the pool goes on when one item fails', async() => {
    const done = [];
    await runPool([1, 2, 3], 2, async(item) => {
        if (item === 2) {
            throw new Error('unreadable');
        }
        done.push(item);
    });
    assert.deepEqual(done, [1, 3]);
});

test('a PNG with an animation chunk before its picture counts as animated', () => {
    const animated = new Uint8Array([...PNG, ...chunk('IHDR', 13), ...chunk('acTL', 8), ...chunk('IDAT', 300)]);
    assert.equal(isAnimated(animated, 'image/png'), true);
});

test('a plain PNG is not animated, whatever its picture data contains', () => {
    const plain = new Uint8Array([...PNG, ...chunk('IHDR', 13), ...chunk('IDAT', 20), ...ascii('acTL')]);
    assert.equal(isAnimated(plain, 'image/png'), false);
});

test('a WebP that announces an animation counts as animated', () => {
    assert.equal(isAnimated(webp('VP8X', 0b00000010), 'image/webp'), true);
    assert.equal(isAnimated(webp('VP8X', 0b00010000), 'image/webp'), false);
    assert.equal(isAnimated(webp('VP8 ', 0b00000010), 'image/webp'), false);
});

test('a JPEG, or a file cut short, is never animated', () => {
    assert.equal(isAnimated(new Uint8Array([255, 216, 255, ...ascii('acTL')]), 'image/jpeg'), false);
    assert.equal(isAnimated(new Uint8Array([...PNG, 0, 0]), 'image/png'), false);
    assert.equal(isAnimated(new Uint8Array(0), 'image/webp'), false);
});
