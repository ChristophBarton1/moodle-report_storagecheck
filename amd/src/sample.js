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
 * Measures the sample: loads each image from this site, shrinks it in the browser and reports the new sizes.
 * The images themselves go nowhere.
 *
 * @module     report_storagecheck/sample
 * @copyright  2026 BlitzImage <https://blitzimage.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Notification from 'core/notification';
import {getString} from 'core/str';
import {isAnimated, keptBytes, runPool, targetSize} from 'report_storagecheck/estimate';

/** Quality for JPEG and WebP, on the scale from 0 to 1. */
const QUALITY = 0.82;

/** How many images are loaded and shrunk at the same time. */
const PARALLEL = 2;

/** How many bytes from the start of a file are looked at to tell an animation. */
const HEAD = 262144;

/**
 * Whether the browser hands back the pixels that were drawn. Some browsers return altered pixels to pages, as a
 * protection against tracking. The sizes measured in such a browser say nothing about the images.
 *
 * @returns {boolean}
 */
const canvasIsHonest = () => {
    const colours = [[200, 30, 60], [20, 160, 90], [40, 70, 220], [250, 250, 250]];
    const stripe = 4;
    const canvas = document.createElement('canvas');
    canvas.width = colours.length * stripe;
    canvas.height = stripe;
    const context = canvas.getContext('2d');
    if (!context) {
        return false;
    }
    colours.forEach(([red, green, blue], index) => {
        context.fillStyle = `rgb(${red}, ${green}, ${blue})`;
        context.fillRect(index * stripe, 0, stripe, stripe);
    });
    const pixels = context.getImageData(0, 0, canvas.width, canvas.height).data;
    for (let pixel = 0; pixel < pixels.length / 4; pixel++) {
        const expected = [...colours[Math.floor((pixel % canvas.width) / stripe)], 255];
        if (expected.some((value, channel) => pixels[pixel * 4 + channel] !== value)) {
            return false;
        }
    }
    return true;
};

/**
 * Encode what is on the canvas.
 *
 * @param {HTMLCanvasElement} canvas The canvas.
 * @param {string} type The file type wanted.
 * @returns {Promise<?Blob>}
 */
const encode = (canvas, type) => new Promise((resolve) => {
    canvas.toBlob(resolve, type, QUALITY);
});

/**
 * Shrink one image and return the sizes that result.
 *
 * @param {{url: string, filesize: number, mimetype: string}} file The image to measure.
 * @param {number} maxEdge The longest edge allowed.
 * @returns {Promise<{samebytes: number, webpbytes: number}>} webpbytes is 0 when the browser cannot write WebP.
 */
const measure = async(file, maxEdge) => {
    const response = await fetch(file.url, {credentials: 'same-origin'});
    if (!response.ok) {
        throw new Error('HTTP ' + response.status);
    }
    const blob = await response.blob();
    if (isAnimated(new Uint8Array(await blob.slice(0, HEAD).arrayBuffer()), file.mimetype)) {
        // Only the first picture of an animation could be drawn. An animation counts as unchanged.
        return {samebytes: file.filesize, webpbytes: file.filesize};
    }
    const bitmap = await createImageBitmap(blob);
    const size = targetSize(bitmap.width, bitmap.height, maxEdge);
    const canvas = document.createElement('canvas');
    canvas.width = size.width;
    canvas.height = size.height;
    const context = canvas.getContext('2d');
    context.imageSmoothingEnabled = true;
    context.imageSmoothingQuality = 'high';
    context.drawImage(bitmap, 0, 0, size.width, size.height);
    bitmap.close();

    const same = await encode(canvas, file.mimetype);
    const webp = await encode(canvas, 'image/webp');
    // Give the memory back before the next image.
    canvas.width = 0;
    canvas.height = 0;

    return {
        samebytes: same && same.type === file.mimetype ? keptBytes(file.filesize, same.size) : file.filesize,
        webpbytes: webp && webp.type === 'image/webp' ? keptBytes(file.filesize, webp.size) : 0,
    };
};

/**
 * Store the result for one image.
 *
 * @param {number} id The image's place in the sample.
 * @param {number} samebytes Size in the same file type.
 * @param {number} webpbytes Size as WebP, 0 when unknown.
 * @param {boolean} failed Whether the image could not be read.
 * @returns {Promise}
 */
const save = (id, samebytes, webpbytes, failed) => Ajax.call([{
    methodname: 'report_storagecheck_save_result',
    args: {id, samebytes, webpbytes, failed},
}])[0];

/**
 * Run a whole measurement.
 *
 * @param {HTMLElement} root The report.
 */
const run = async(root) => {
    const button = root.querySelector('[data-action="measure"]');
    const progress = root.querySelector('[data-region="progress"]');
    const meter = progress.querySelector('progress');
    const text = progress.querySelector('[role="status"]');
    const controls = root.querySelector('[data-region="measure"]');

    if (typeof createImageBitmap !== 'function' || !HTMLCanvasElement.prototype.toBlob) {
        Notification.alert('', await getString('measure_unsupported', 'report_storagecheck'));
        return;
    }
    if (!canvasIsHonest()) {
        Notification.alert('', await getString('measure_blocked', 'report_storagecheck'));
        return;
    }

    button.disabled = true;
    progress.hidden = false;
    try {
        const started = await Ajax.call([{
            methodname: 'report_storagecheck_start_sample',
            args: {
                samplesize: Number(root.querySelector('[data-field="samplesize"]').value),
                maxedge: Number(root.querySelector('[data-field="maxedge"]').value),
            },
        }])[0];

        const total = started.files.length;
        let done = 0;
        const show = async() => {
            meter.max = Math.max(total, 1);
            meter.value = done;
            text.textContent = await getString('measuring', 'report_storagecheck', {done: Math.min(done + 1, total), total});
        };
        await show();

        let lost = 0;
        await runPool(started.files, PARALLEL, async(file) => {
            let result = null;
            try {
                result = await measure(file, started.maxedge);
            } catch (error) {
                // An image the browser cannot read counts as unchanged. The server keeps the count.
                result = null;
            }
            try {
                if (result) {
                    await save(file.id, result.samebytes, result.webpbytes, false);
                } else {
                    await save(file.id, 0, 0, true);
                }
            } catch (error) {
                lost++;
            }
            done++;
            await show();
        });

        if (lost > 0) {
            throw new Error('Results not stored: ' + lost);
        }
        window.location.assign(controls.dataset.returnurl);
    } catch (error) {
        button.disabled = false;
        progress.hidden = true;
        Notification.alert('', await getString('measure_failed', 'report_storagecheck'));
    }
};

/**
 * Wire up the button that starts a measurement.
 */
export const init = () => {
    const root = document.querySelector('[data-region="report-storagecheck"]');
    const button = root ? root.querySelector('[data-action="measure"]') : null;
    if (!button) {
        return;
    }
    button.addEventListener('click', () => {
        run(root);
    });
};
