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

namespace report_storagecheck;

use core_external\external_api;
use report_storagecheck\external\save_result;
use report_storagecheck\external\start_sample;

/**
 * Tests for the two functions the report page calls.
 *
 * @package    report_storagecheck
 * @category   test
 * @copyright  2026 BlitzImage <https://blitzimage.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_storagecheck\external\start_sample
 * @covers     \report_storagecheck\external\save_result
 */
#[\PHPUnit\Framework\Attributes\CoversClass(start_sample::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(save_result::class)]
final class external_test extends \advanced_testcase {
    /**
     * Store three large images.
     */
    private function add_images(): void {
        $course = $this->getDataGenerator()->create_course();
        foreach (['a' => 210000, 'b' => 300000, 'c' => 450000] as $fill => $bytes) {
            get_file_storage()->create_file_from_string([
                'contextid' => \context_course::instance($course->id)->id,
                'component' => 'course',
                'filearea' => 'overviewfiles',
                'itemid' => 0,
                'filepath' => '/',
                'filename' => $fill . '.jpg',
                'mimetype' => 'image/jpeg',
            ], str_repeat($fill, $bytes));
        }
    }

    /**
     * Only administrators may draw a sample.
     */
    public function test_start_needs_an_administrator(): void {
        $this->resetAfterTest();
        $this->add_images();
        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\required_capability_exception::class);
        start_sample::execute(50, 1920);
    }

    /**
     * Only administrators may store a result.
     */
    public function test_save_needs_an_administrator(): void {
        global $DB;
        $this->resetAfterTest();
        $this->add_images();
        $this->setAdminUser();
        start_sample::execute(50, 1920);
        $id = (int) $DB->get_field_sql('SELECT MIN(id) FROM {report_storagecheck_sample}');

        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\required_capability_exception::class);
        save_result::execute($id, 1000, 900, false);
    }

    /**
     * An administrator gets the list of images to measure and can store results.
     */
    public function test_start_and_save(): void {
        $this->resetAfterTest();
        $this->add_images();
        $this->setAdminUser();

        $started = external_api::clean_returnvalue(start_sample::execute_returns(), start_sample::execute(50, 1920));
        $this->assertSame(3, $started['popcount']);
        $this->assertSame(960000, $started['popbytes']);
        $this->assertSame(1920, $started['maxedge']);
        $this->assertCount(3, $started['files']);
        foreach ($started['files'] as $file) {
            $this->assertStringContainsString('/report/storagecheck/sample.php?id=' . $file['id'], $file['url']);
            $this->assertStringContainsString('sesskey=' . sesskey(), $file['url']);
            $this->assertSame('image/jpeg', $file['mimetype']);
            $this->assertGreaterThanOrEqual(210000, $file['filesize']);
        }

        $saved = external_api::clean_returnvalue(
            save_result::execute_returns(),
            save_result::execute($started['files'][0]['id'], 1000, 900, false)
        );
        $this->assertSame(['measured' => 1, 'total' => 3], $saved);
    }
}
