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

namespace report_storagecheck\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use report_storagecheck\local\sampler;

/**
 * Draws a sample of large images and tells the page where to load them.
 *
 * @package    report_storagecheck
 * @copyright  2026 BlitzImage <https://blitzimage.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class start_sample extends external_api {
    /**
     * The parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'samplesize' => new external_value(PARAM_INT, 'How many images to draw'),
            'maxedge' => new external_value(PARAM_INT, 'The longest edge the images are shrunk to, in pixels'),
        ]);
    }

    /**
     * Draw the sample.
     *
     * @param int $samplesize How many images to draw.
     * @param int $maxedge The longest edge the images are shrunk to.
     * @return array What the sample stands for and the images to measure.
     */
    public static function execute(int $samplesize, int $maxedge): array {
        global $DB;
        ['samplesize' => $samplesize, 'maxedge' => $maxedge] = self::validate_parameters(
            self::execute_parameters(),
            ['samplesize' => $samplesize, 'maxedge' => $maxedge]
        );
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('moodle/site:config', $context);
        if (!in_array($samplesize, sampler::SIZES, true) || !in_array($maxedge, sampler::EDGES, true)) {
            throw new \invalid_parameter_exception('Unknown sample size or edge length.');
        }
        // Drawing reads the list of all large images, which takes its time on a large site.
        \core_php_time_limit::raise(300);

        // One draw at a time, so that the images handed out here belong to this draw and to no other.
        $lock = \core\lock\lock_config::get_lock_factory('report_storagecheck')->get_lock('draw', 30);
        if (!$lock) {
            throw new \moodle_exception('measure_busy', 'report_storagecheck');
        }
        try {
            $run = sampler::draw($samplesize, $maxedge);
            $rows = $DB->get_records_sql(
                "SELECT s.id, s.filesize, f.mimetype
                   FROM {report_storagecheck_sample} s
                   JOIN {files} f ON f.id = s.fileid
               ORDER BY s.id"
            );
        } finally {
            $lock->release();
        }
        $files = [];
        foreach ($rows as $row) {
            $url = new \moodle_url('/report/storagecheck/sample.php', ['id' => $row->id, 'sesskey' => sesskey()]);
            $files[] = [
                'id' => (int) $row->id,
                'filesize' => (int) $row->filesize,
                'mimetype' => $row->mimetype,
                'url' => $url->out(false),
            ];
        }
        return [
            'popcount' => $run->popcount,
            'popbytes' => $run->popbytes,
            'maxedge' => $run->maxedge,
            'files' => $files,
        ];
    }

    /**
     * The result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'popcount' => new external_value(PARAM_INT, 'Number of large images on the site'),
            'popbytes' => new external_value(PARAM_INT, 'Space these images take, in bytes'),
            'maxedge' => new external_value(PARAM_INT, 'The longest edge to shrink to, in pixels'),
            'files' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Place in the sample'),
                'filesize' => new external_value(PARAM_INT, 'Size of the stored image in bytes'),
                'mimetype' => new external_value(PARAM_RAW, 'File type of the stored image'),
                'url' => new external_value(PARAM_URL, 'Where the page loads the image'),
            ])),
        ]);
    }
}
