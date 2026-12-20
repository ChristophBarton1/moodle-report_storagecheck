<?php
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
 * Hands one image of the current sample to the administrator's browser, which measures it.
 * Serves nothing but the images the server itself drew for the sample.
 *
 * @package    report_storagecheck
 * @copyright  2026 BlitzImage <https://blitzimage.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use report_storagecheck\local\sampler;

// An image must not begin with a debugging message.
define('NO_DEBUG_DISPLAY', true);

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/filelib.php');

$id = required_param('id', PARAM_INT);

require_login(null, false);
require_capability('moodle/site:config', context_system::instance());
require_sesskey();

try {
    $file = sampler::sample_file($id);
} catch (\moodle_exception $e) {
    // The sample was replaced, or the image deleted, after the page asked for it. The page counts the image as unreadable.
    send_header_404();
    die();
}

// Several images are loaded at once. Do not let them queue up behind the session.
\core\session\manager::write_close();
send_stored_file($file, 0, 0, false);
