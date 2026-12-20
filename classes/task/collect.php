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

namespace report_storagecheck\task;

use report_storagecheck\local\collector;

/**
 * Nightly task that takes a storage snapshot.
 *
 * @package    report_storagecheck
 * @copyright  2026 BlitzImage <https://blitzimage.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class collect extends \core\task\scheduled_task {
    /**
     * The name shown in the list of scheduled tasks.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_collect', 'report_storagecheck');
    }

    /**
     * Take the snapshot.
     */
    public function execute(): void {
        $id = collector::run();
        mtrace('Storage check: snapshot ' . $id . ' stored.');
    }
}
