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

namespace report_storagecheck\output;

use report_storagecheck\local\collector;
use report_storagecheck\local\sampler;

#[\PHPUnit\Framework\Attributes\CoversClass(report_page::class)]
/**
 * Tests for what the report page shows.
 *
 * @package    report_storagecheck
 * @category   test
 * @copyright  2026 BlitzImage <https://blitzimage.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_storagecheck\output\report_page
 */
final class report_page_test extends \advanced_testcase {
    /**
     * Create a course with a page that holds two large photos, one of them also used in a second course.
     *
     * @return \stdClass The first course.
     */
    private function biology(): \stdClass {
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Biology & chemistry']);
        $other = $this->getDataGenerator()->create_course(['fullname' => 'Physics']);
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $record = [
            'contextid' => \context_module::instance($page->cmid)->id,
            'component' => 'mod_page',
            'filearea' => 'content',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'cell.jpg',
            'mimetype' => 'image/jpeg',
        ];
        get_file_storage()->create_file_from_string($record, str_repeat('c', 3000000));
        get_file_storage()->create_file_from_string(
            ['filename' => 'leaf.png', 'mimetype' => 'image/png'] + $record,
            str_repeat('l', 1000000)
        );
        get_file_storage()->create_file_from_string([
            'contextid' => \context_course::instance($other->id)->id,
            'component' => 'course',
            'filearea' => 'summary',
            'filename' => 'copy.jpg',
        ] + $record, str_repeat('c', 3000000));
        return $course;
    }

    /**
     * Before the first snapshot the page only offers to calculate.
     */
    public function test_without_snapshot(): void {
        global $PAGE;
        $this->resetAfterTest();
        $data = (new report_page(null, null, null))->export_for_template($PAGE->get_renderer('core'));
        $this->assertFalse($data['hassnapshot']);
        $this->assertArrayHasKey('sesskey', $data);
    }

    /**
     * A snapshot is shown with sizes, shares and names.
     */
    public function test_with_snapshot(): void {
        global $PAGE;
        $this->resetAfterTest();
        $course = $this->biology();
        collector::run();
        $snapshot = collector::latest();

        $data = (new report_page($snapshot, null, null))->export_for_template($PAGE->get_renderer('core'));
        $this->assertTrue($data['hassnapshot']);
        $this->assertSame(display_size($snapshot->uniquebytes), $data['total']);
        $this->assertSame(display_size($snapshot->imagebytes), $data['images']);
        $this->assertSame(display_size($snapshot->logicalbytes - $snapshot->uniquebytes), $data['shared']);

        // File types: largest first, every row with a share of the whole and a bar that reflects it.
        $this->assertSame(get_string('type_image', 'report_storagecheck'), $data['types'][0]['name']);
        $this->assertSame(display_size(4000000), $data['types'][0]['size']);
        $this->assertSame(100, $data['types'][0]['bar']);
        $this->assertStringContainsString('%', $data['types'][0]['share']);

        // Courses: named, linked, with their share of images.
        $first = $data['courses'][0];
        $this->assertSame('Biology &amp; chemistry', $first['name']);
        $this->assertStringContainsString('/course/view.php?id=' . $course->id, $first['url']);
        $this->assertSame(display_size(4000000), $first['size']);
        $this->assertSame(display_size(4000000), $first['images']);
        $this->assertSame(100, $first['bar']);
        $this->assertSame('Physics', $data['courses'][1]['name']);
        $this->assertSame(75, $data['courses'][1]['bar']);

        // Areas: the component is named where Moodle knows a name for it.
        $this->assertStringContainsString('mod_page', $data['areas'][0]['name']);
        $this->assertStringContainsString('content', $data['areas'][0]['name']);

        // Largest images: once each, with a place that uses them.
        $this->assertSame('cell.jpg', $data['largest'][0]['filename']);
        $this->assertSame(display_size(3000000), $data['largest'][0]['size']);
        $this->assertSame(2, $data['largest'][0]['uses']);
        $this->assertSame('Biology &amp; chemistry', $data['largest'][0]['course']);
        $this->assertSame('leaf.png', $data['largest'][1]['filename']);

        // The estimate is offered, not yet shown.
        $this->assertTrue($data['canmeasure']);
        $this->assertFalse($data['hasestimate']);
        $this->assertSame(2, $data['eligiblefiles']);
    }

    /**
     * A finished measurement is shown as the amount that could be saved.
     */
    public function test_with_estimate(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $this->biology();
        collector::run();
        $run = sampler::draw(50, 1920);
        foreach ($DB->get_records('report_storagecheck_sample') as $row) {
            sampler::save_result((int) $row->id, (int) ($row->filesize / 4), (int) ($row->filesize / 10), false);
        }

        $data = (new report_page(collector::latest(), sampler::estimate(), $run))
            ->export_for_template($PAGE->get_renderer('core'));
        $this->assertTrue($data['hasestimate']);
        $this->assertSame(display_size(3000000), $data['estimate']['saved']);
        $this->assertSame(display_size(3600000), $data['estimate']['webpsaved']);
        $this->assertTrue($data['estimate']['exact']);
        $this->assertStringContainsString('1920', $data['estimate']['basis']);
    }

    /**
     * The page points to its own documentation and to nowhere else, and that line names no other product.
     */
    public function test_points_only_to_its_documentation(): void {
        global $CFG, $DB, $PAGE;
        $this->resetAfterTest();
        $this->biology();
        collector::run();
        $run = sampler::draw(50, 1920);
        foreach ($DB->get_records('report_storagecheck_sample') as $row) {
            sampler::save_result((int) $row->id, (int) ($row->filesize / 4), (int) ($row->filesize / 10), false);
        }

        $output = $PAGE->get_renderer('core');
        $data = (new report_page(collector::latest(), sampler::estimate(), $run))->export_for_template($output);
        $html = $output->render_from_template('report_storagecheck/report', $data);

        preg_match_all('~href="(https?://[^"]+)"~', $html, $links);
        $outside = array_values(array_filter($links[1], fn($url) => !str_starts_with($url, $CFG->wwwroot)));
        $this->assertSame([report_page::DOCSURL], $outside);

        $line = get_string('documentation', 'report_storagecheck');
        $this->assertStringContainsString($line, $html);
        $this->assertDoesNotMatchRegularExpression('/plugin|in the works|\\[\\[/i', $line);
    }
}
