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
        $output = $PAGE->get_renderer('core');
        $data = (new report_page(null, null, null))->export_for_template($output);
        $this->assertFalse($data['hassnapshot']);
        $this->assertArrayHasKey('sesskey', $data);

        // Nothing has been calculated yet, so the button does not say "again".
        $html = $output->render_from_template('report_storagecheck/report', $data);
        $this->assertStringContainsString(get_string('collect_first', 'report_storagecheck'), $html);
        $this->assertStringNotContainsString(get_string('collect_now', 'report_storagecheck'), $html);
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
     * Store a file that is not an image, so that the storage holds more than images.
     */
    private function handout(): void {
        get_file_storage()->create_file_from_string([
            'contextid' => \context_system::instance()->id,
            'component' => 'course',
            'filearea' => 'summary',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'handout.pdf',
            'mimetype' => 'application/pdf',
        ], str_repeat('h', 2000000));
    }

    /**
     * The bar of all storage has two parts before a measurement: images and everything else.
     */
    public function test_storage_bar_without_estimate(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->biology();
        $this->handout();
        collector::run();
        $snapshot = collector::latest();

        $data = (new report_page($snapshot, null, null))->export_for_template($PAGE->get_renderer('core'));
        $parts = array_column($data['parts'], null, 'key');
        $this->assertSame(['images', 'other'], array_keys($parts));
        $this->assertSame(get_string('part_images', 'report_storagecheck'), $parts['images']['name']);
        $this->assertSame(display_size($snapshot->imagebytes), $parts['images']['size']);
        $this->assertSame(display_size($snapshot->uniquebytes - $snapshot->imagebytes), $parts['other']['size']);
        $this->assertEqualsWithDelta(100 * $snapshot->imagebytes / $snapshot->uniquebytes, $parts['images']['grow'], 0.01);
        $this->assertEqualsWithDelta(100, array_sum(array_column($data['parts'], 'grow')), 0.05);
    }

    /**
     * After a measurement the bar shows what could be saved as a part of the images.
     */
    public function test_storage_bar_with_estimate(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $this->biology();
        $this->handout();
        collector::run();
        $snapshot = collector::latest();
        $run = sampler::draw(50, 1920);
        foreach ($DB->get_records('report_storagecheck_sample') as $row) {
            sampler::save_result((int) $row->id, (int) ($row->filesize / 4), (int) ($row->filesize / 10), false);
        }

        $data = (new report_page($snapshot, sampler::estimate(), $run))->export_for_template($PAGE->get_renderer('core'));
        $parts = array_column($data['parts'], null, 'key');
        $this->assertSame(['saved', 'imagesleft', 'other'], array_keys($parts));
        $this->assertSame(display_size(3000000), $parts['saved']['size']);
        $this->assertSame(display_size($snapshot->imagebytes - 3000000), $parts['imagesleft']['size']);
        $this->assertEqualsWithDelta(100 * 3000000 / $snapshot->uniquebytes, $parts['saved']['grow'], 0.01);
        $this->assertEqualsWithDelta(100, array_sum(array_column($data['parts'], 'grow')), 0.05);
    }

    /**
     * Create courses that each hold one photo of its own.
     *
     * @param int $count How many courses.
     */
    private function courses_with_photos(int $count): void {
        for ($number = 1; $number <= $count; $number++) {
            $course = $this->getDataGenerator()->create_course(['fullname' => 'Course ' . $number]);
            get_file_storage()->create_file_from_string([
                'contextid' => \context_course::instance($course->id)->id,
                'component' => 'course',
                'filearea' => 'summary',
                'itemid' => 0,
                'filepath' => '/',
                'filename' => 'photo' . $number . '.jpg',
                'mimetype' => 'image/jpeg',
            ], str_repeat(chr(64 + $number), 300000 + 1000 * $number));
        }
    }

    /**
     * A long list shows its first eight rows; the others are marked, and the page says how many there are in all.
     */
    public function test_long_lists_start_short(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->courses_with_photos(12);
        collector::run();

        $data = (new report_page(collector::latest(), null, null))->export_for_template($PAGE->get_renderer('core'));
        $this->assertCount(12, $data['courses']);
        $this->assertSame(array_fill(0, 8, false), array_column(array_slice($data['courses'], 0, 8), 'rest'));
        $this->assertSame(array_fill(0, 4, true), array_column(array_slice($data['courses'], 8), 'rest'));
        $this->assertSame('12', $data['morecourses']);
        // The images: the twelve photos and the few pictures a new site brings along.
        $images = count($data['largest']);
        $this->assertGreaterThanOrEqual(12, $images);
        $this->assertNotContains(true, array_column(array_slice($data['largest'], 0, 8), 'rest'));
        $this->assertNotContains(false, array_column(array_slice($data['largest'], 8), 'rest'));
        $this->assertSame((string) $images, $data['morelargest']);
        // The areas are few here, so nothing is held back.
        $this->assertFalse($data['moreareas']);
        $this->assertNotContains(true, array_column($data['areas'], 'rest'));
    }

    /**
     * A list of up to ten rows is shown whole: a switch that reveals one or two more rows would only be in the way.
     */
    public function test_lists_of_ten_stay_whole(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->courses_with_photos(10);
        collector::run();

        $data = (new report_page(collector::latest(), null, null))->export_for_template($PAGE->get_renderer('core'));
        $this->assertCount(10, $data['courses']);
        $this->assertNotContains(true, array_column($data['courses'], 'rest'));
        $this->assertFalse($data['morecourses']);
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
