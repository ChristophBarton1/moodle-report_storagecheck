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
 * The storage check report.
 *
 * @package    report_storagecheck
 * @copyright  2026 BlitzImage <https://blitzimage.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use report_storagecheck\local\collector;
use report_storagecheck\local\sampler;
use report_storagecheck\output\report_page;

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('reportstoragecheck', '', null, '', ['pagelayout' => 'report']);

if (optional_param('collect', 0, PARAM_BOOL)) {
    require_sesskey();
    core_php_time_limit::raise(900);
    raise_memory_limit(MEMORY_EXTRA);
    collector::run();
    redirect(
        $PAGE->url,
        get_string('collect_done', 'report_storagecheck'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

$page = new report_page(collector::latest(), sampler::estimate(), sampler::current_run());
$PAGE->requires->js_call_amd('report_storagecheck/sample', 'init');

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('pluginname', 'report_storagecheck'));
echo $OUTPUT->render_from_template('report_storagecheck/report', $page->export_for_template($OUTPUT));
echo $OUTPUT->footer();
