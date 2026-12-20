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
use core_external\external_single_structure;
use core_external\external_value;
use report_storagecheck\local\sampler;

/**
 * Stores the sizes the browser measured for one image of the sample.
 *
 * @package    report_storagecheck
 * @copyright  2026 BlitzImage <https://blitzimage.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_result extends external_api {
    /**
     * The parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'id' => new external_value(PARAM_INT, 'Place in the sample'),
            'samebytes' => new external_value(PARAM_INT, 'Size after shrinking in the same file type, in bytes'),
            'webpbytes' => new external_value(PARAM_INT, 'Size after shrinking as WebP in bytes, 0 when unknown'),
            'failed' => new external_value(PARAM_BOOL, 'Whether the browser could not read the image'),
        ]);
    }

    /**
     * Store the result.
     *
     * @param int $id Place in the sample.
     * @param int $samebytes Size after shrinking in the same file type.
     * @param int $webpbytes Size after shrinking as WebP, 0 when unknown.
     * @param bool $failed Whether the browser could not read the image.
     * @return int[] How many images are done and how many the sample has.
     */
    public static function execute(int $id, int $samebytes, int $webpbytes, bool $failed): array {
        $params = self::validate_parameters(
            self::execute_parameters(),
            ['id' => $id, 'samebytes' => $samebytes, 'webpbytes' => $webpbytes, 'failed' => $failed]
        );
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('moodle/site:config', $context);

        sampler::save_result($params['id'], $params['samebytes'], $params['webpbytes'], $params['failed']);
        [$measured, $total] = sampler::progress();
        return ['measured' => $measured, 'total' => $total];
    }

    /**
     * The result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'measured' => new external_value(PARAM_INT, 'Images that are done'),
            'total' => new external_value(PARAM_INT, 'Images in the sample'),
        ]);
    }
}
