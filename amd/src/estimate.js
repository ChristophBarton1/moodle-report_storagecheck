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
 * Calculations behind the sample measurement. They touch neither the page nor the network.
 *
 * @module     report_storagecheck/estimate
 * @copyright  2026 BlitzImage <https://blitzimage.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * The size an image gets when its longer edge may be at most maxEdge. Images are never enlarged.
 *
 * @param {number} width Width in pixels.
 * @param {number} height Height in pixels.
 * @param {number} maxEdge The longest edge allowed.
 * @returns {{width: number, height: number}}
 */
export const targetSize = (width, height, maxEdge) => {
    const longer = Math.max(width, height);
    if (longer <= maxEdge) {
        return {width, height};
    }
    const scale = maxEdge / longer;
    return {
        width: Math.max(1, Math.round(width * scale)),
        height: Math.max(1, Math.round(height * scale)),
    };
};

/**
 * The size that counts for an image: the new one when it is smaller, otherwise the original.
 *
 * @param {number} original Size of the stored file in bytes.
 * @param {number} encoded Size after shrinking in bytes, 0 when it could not be produced.
 * @returns {number}
 */
export const keptBytes = (original, encoded) => (encoded > 0 && encoded < original ? encoded : original);

/**
 * Whether a PNG or WebP file holds an animation. A page can draw only the first picture of an animation, so shrinking
 * one would look like a large saving that is none.
 *
 * @param {Uint8Array} bytes The start of the file. For a PNG, everything before the picture data.
 * @param {string} mimetype The type of the file.
 * @returns {boolean}
 */
export const isAnimated = (bytes, mimetype) => {
    const text = (from, length) => String.fromCharCode(...bytes.subarray(from, from + length));
    if (mimetype === 'image/webp') {
        // An extended WebP file begins with the chunk "VP8X". The second bit of its first byte announces an animation.
        return bytes.length > 20 && text(0, 4) === 'RIFF' && text(8, 4) === 'WEBP' && text(12, 4) === 'VP8X' &&
            Math.floor(bytes[20] / 2) % 2 === 1;
    }
    if (mimetype === 'image/png') {
        // After eight bytes of signature come the chunks: length, type, data and checksum. An animation is announced
        // by the chunk "acTL", which has to come before the picture data.
        let offset = 8;
        while (offset + 8 <= bytes.length) {
            const type = text(offset + 4, 4);
            if (type === 'acTL' || type === 'IDAT') {
                return type === 'acTL';
            }
            const length = bytes[offset] * 16777216 + bytes[offset + 1] * 65536 + bytes[offset + 2] * 256 + bytes[offset + 3];
            offset += 12 + length;
        }
    }
    return false;
};

/**
 * Hand every item to the worker, with at most limit of them in progress at the same time.
 * An item whose worker fails does not stop the others.
 *
 * @param {Array} items The items to work on.
 * @param {number} limit How many may be in progress at once.
 * @param {function(*): Promise} worker Does the work for one item.
 * @returns {Promise<void>}
 */
export const runPool = async(items, limit, worker) => {
    const queue = items.slice();
    const lane = async() => {
        while (queue.length) {
            const item = queue.shift();
            try {
                await worker(item);
            } catch (error) {
                // The worker reports its own failures. The pool only has to keep going.
            }
        }
    };
    await Promise.all(Array.from({length: Math.min(limit, items.length)}, lane));
};
