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

namespace report_storagecheck\local;

/**
 * Tests for the storage snapshot.
 *
 * @package    report_storagecheck
 * @category   test
 * @copyright  2026 BlitzImage <https://blitzimage.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_storagecheck\local\collector
 */
#[\PHPUnit\Framework\Attributes\CoversClass(collector::class)]
final class collector_test extends \advanced_testcase {
    /**
     * Store a file with the given content.
     *
     * @param \context $context Where the file lives.
     * @param string $component The owning component.
     * @param string $filearea The file area.
     * @param string $filename The file name.
     * @param string $content The content.
     * @param string $mimetype The type to record.
     * @return \stored_file
     */
    private function add_file(
        \context $context,
        string $component,
        string $filearea,
        string $filename,
        string $content,
        string $mimetype
    ): \stored_file {
        return get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => $component,
            'filearea' => $filearea,
            'itemid' => 0,
            'filepath' => '/',
            'filename' => $filename,
            'mimetype' => $mimetype,
        ], $content);
    }

    /**
     * The same content in two places takes up space once.
     */
    public function test_shared_content_counts_once(): void {
        $this->resetAfterTest();
        $before = collector::collect();

        $one = \context_course::instance($this->getDataGenerator()->create_course()->id);
        $two = \context_course::instance($this->getDataGenerator()->create_course()->id);
        $picture = str_repeat('p', 1000);
        $this->add_file($one, 'course', 'summary', 'a.png', $picture, 'image/png');
        $this->add_file($two, 'course', 'summary', 'a.png', $picture, 'image/png');
        $this->add_file($one, 'course', 'summary', 'b.pdf', str_repeat('d', 500), 'application/pdf');

        $after = collector::collect();
        $this->assertSame(1500, $after->uniquebytes - $before->uniquebytes);
        $this->assertSame(2, $after->uniquecount - $before->uniquecount);
        $this->assertSame(2500, $after->logicalbytes - $before->logicalbytes);
        $this->assertSame(3, $after->logicalcount - $before->logicalcount);
        $this->assertSame(1000, $after->imagebytes - $before->imagebytes);
    }

    /**
     * Space is split by file type, each content counted once.
     */
    public function test_types(): void {
        $this->resetAfterTest();
        $before = collector::collect()->details['types'];

        $course = \context_course::instance($this->getDataGenerator()->create_course()->id);
        $this->add_file($course, 'course', 'summary', 'a.png', str_repeat('p', 1000), 'image/png');
        $this->add_file($course, 'course', 'overviewfiles', 'a.png', str_repeat('p', 1000), 'image/png');
        $this->add_file($course, 'course', 'summary', 'b.pdf', str_repeat('d', 500), 'application/pdf');
        $this->add_file($course, 'backup', 'course', 'c.mbz', str_repeat('b', 4000), 'application/vnd.moodle.backup');

        $after = collector::collect()->details['types'];
        $this->assertSame(categories::all(), array_keys($after));
        $this->assertSame(1000, $after[categories::IMAGE]['bytes'] - $before[categories::IMAGE]['bytes']);
        $this->assertSame(1, $after[categories::IMAGE]['files'] - $before[categories::IMAGE]['files']);
        $this->assertSame(500, $after[categories::PDF]['bytes'] - $before[categories::PDF]['bytes']);
        $this->assertSame(4000, $after[categories::BACKUP]['bytes'] - $before[categories::BACKUP]['bytes']);
        $this->assertSame(0, $after[categories::VIDEO]['bytes'] - $before[categories::VIDEO]['bytes']);
    }

    /**
     * Files of a course and of its activities add up under that course.
     */
    public function test_courses(): void {
        $this->resetAfterTest();
        $one = $this->getDataGenerator()->create_course();
        $two = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $one->id]);

        $picture = str_repeat('p', 1000);
        $this->add_file(\context_course::instance($one->id), 'course', 'summary', 'a.png', $picture, 'image/png');
        $this->add_file(\context_course::instance($one->id), 'course', 'summary', 'b.pdf', str_repeat('d', 500), 'application/pdf');
        $this->add_file(\context_module::instance($page->cmid), 'mod_page', 'content', 'c.jpg', str_repeat('j', 700), 'image/jpeg');
        $this->add_file(\context_course::instance($two->id), 'course', 'summary', 'a.png', $picture, 'image/png');

        $courses = array_column(collector::collect()->details['courses'], null, 'courseid');
        $this->assertSame(2200, $courses[$one->id]['bytes']);
        $this->assertSame(1700, $courses[$one->id]['imagebytes']);
        $this->assertSame(3, $courses[$one->id]['files']);
        $this->assertSame(1000, $courses[$two->id]['bytes']);
        $this->assertSame(1000, $courses[$two->id]['imagebytes']);
    }

    /**
     * The course list is sorted by size and limited.
     */
    public function test_courses_are_sorted_and_limited(): void {
        $this->resetAfterTest();
        for ($i = 1; $i <= collector::COURSES + 2; $i++) {
            $course = $this->getDataGenerator()->create_course();
            $this->add_file(
                \context_course::instance($course->id),
                'course',
                'summary',
                'a.pdf',
                str_repeat('d', 100 * $i),
                'application/pdf'
            );
        }

        $courses = collector::collect()->details['courses'];
        $this->assertCount(collector::COURSES, $courses);
        $this->assertSame(100 * (collector::COURSES + 2), $courses[0]['bytes']);
        $this->assertGreaterThan($courses[1]['bytes'], $courses[0]['bytes']);
    }

    /**
     * Files that belong to no course are reported by where they live.
     */
    public function test_outside_of_courses(): void {
        $this->resetAfterTest();
        $before = collector::collect()->details['outside'];

        $user = $this->getDataGenerator()->create_user();
        $this->add_file(\context_user::instance($user->id), 'user', 'private', 'a.pdf', str_repeat('d', 300), 'application/pdf');
        $this->add_file(
            \context_system::instance(),
            'core',
            'documentconversion',
            'b.pdf',
            str_repeat('e', 200),
            'application/pdf'
        );

        $after = collector::collect()->details['outside'];
        $this->assertSame(300, $after['user'] - $before['user']);
        $this->assertSame(200, $after['system'] - $before['system']);
    }

    /**
     * Space is listed by component and file area, largest first.
     */
    public function test_areas(): void {
        $this->resetAfterTest();
        $course = \context_course::instance($this->getDataGenerator()->create_course()->id);
        $this->add_file($course, 'backup', 'automated', 'a.mbz', str_repeat('b', 900000), 'application/vnd.moodle.backup');
        $this->add_file($course, 'backup', 'automated', 'b.mbz', str_repeat('c', 800000), 'application/vnd.moodle.backup');

        $areas = collector::collect()->details['areas'];
        $this->assertSame('backup', $areas[0]['component']);
        $this->assertSame('automated', $areas[0]['filearea']);
        $this->assertSame(1700000, $areas[0]['bytes']);
        $this->assertSame(2, $areas[0]['files']);
        $this->assertLessThanOrEqual(collector::AREAS + 1, count($areas));
    }

    /**
     * The largest images are listed once each, with the number of places that use them.
     */
    public function test_largest_images(): void {
        $this->resetAfterTest();
        $one = \context_course::instance($this->getDataGenerator()->create_course()->id);
        $two = \context_course::instance($this->getDataGenerator()->create_course()->id);
        $large = str_repeat('l', 5000000);
        $this->add_file($one, 'course', 'summary', 'large.jpg', $large, 'image/jpeg');
        $this->add_file($two, 'course', 'summary', 'large.jpg', $large, 'image/jpeg');
        $this->add_file($one, 'course', 'summary', 'medium.png', str_repeat('m', 3000000), 'image/png');
        $this->add_file($one, 'course', 'summary', 'huge.pdf', str_repeat('d', 9000000), 'application/pdf');

        $images = collector::collect()->details['images'];
        $this->assertSame(['contenthash' => sha1($large), 'bytes' => 5000000, 'uses' => 2], $images[0]);
        $this->assertSame(3000000, $images[1]['bytes']);
        $this->assertSame(1, $images[1]['uses']);
        $this->assertNotContains(sha1(str_repeat('d', 9000000)), array_column($images, 'contenthash'));
        $this->assertLessThanOrEqual(collector::IMAGES, count($images));
    }

    /**
     * An image that is used in very many places does not push the other images off the list.
     */
    public function test_largest_images_with_one_used_everywhere(): void {
        $this->resetAfterTest();
        $context = \context_course::instance($this->getDataGenerator()->create_course()->id);
        $places = collector::IMAGES * 8 + 1;
        for ($i = 0; $i < $places; $i++) {
            $this->add_file($context, 'course', 'summary', "copy$i.jpg", str_repeat('l', 300000), 'image/jpeg');
        }
        $this->add_file($context, 'course', 'summary', 'medium.png', str_repeat('m', 200000), 'image/png');
        $this->add_file($context, 'course', 'summary', 'small.png', str_repeat('s', 100000), 'image/png');

        // A new site brings a few small pictures of its own. They come after these three.
        $images = collector::collect()->details['images'];
        $this->assertSame([300000, 200000, 100000], array_slice(array_column($images, 'bytes'), 0, 3));
        $this->assertSame($places, $images[0]['uses']);
    }

    /**
     * Only large photos outside of submissions and private areas count towards the estimate.
     */
    public function test_eligible_images(): void {
        $this->resetAfterTest();
        $before = collector::collect()->details['eligible'];

        $course = $this->getDataGenerator()->create_course();
        $coursecontext = \context_course::instance($course->id);
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $pagecontext = \context_module::instance($page->cmid);
        $user = $this->getDataGenerator()->create_user();

        $photo = str_repeat('a', 250000);
        $this->add_file($pagecontext, 'mod_page', 'content', 'photo.jpg', $photo, 'image/jpeg');
        // The same photo in a draft area: still one photo.
        $this->add_file(\context_user::instance($user->id), 'user', 'draft', 'photo.jpg', $photo, 'image/jpeg');
        // A learner's submission.
        $this->add_file($pagecontext, 'assignsubmission_file', 'submission_files', 's.jpg', str_repeat('s', 260000), 'image/jpeg');
        // Too small to matter.
        $this->add_file($pagecontext, 'mod_page', 'content', 'icon.jpg', str_repeat('i', 1000), 'image/jpeg');
        // A type that is left alone.
        $this->add_file($pagecontext, 'mod_page', 'content', 'anim.gif', str_repeat('g', 300000), 'image/gif');
        // A second photo, as PNG.
        $this->add_file($coursecontext, 'course', 'overviewfiles', 'cover.png', str_repeat('c', 400000), 'image/png');

        $after = collector::collect()->details['eligible'];
        $this->assertSame(2, $after['files'] - $before['files']);
        $this->assertSame(650000, $after['bytes'] - $before['bytes']);
    }

    /**
     * A run stores a snapshot and keeps only the most recent ones.
     */
    public function test_run_stores_and_prunes(): void {
        global $DB;
        $this->resetAfterTest();
        $this->assertNull(collector::latest());

        for ($i = 1; $i <= collector::KEEP + 5; $i++) {
            $DB->insert_record('report_storagecheck_snap', [
                'timecreated' => 1000 + $i, 'duration' => 0, 'uniquebytes' => $i, 'uniquecount' => 0, 'logicalbytes' => 0,
                'logicalcount' => 0, 'imagebytes' => 0, 'details' => '{}',
            ]);
        }
        $course = \context_course::instance($this->getDataGenerator()->create_course()->id);
        $this->add_file($course, 'course', 'summary', 'a.png', str_repeat('p', 1000), 'image/png');

        $id = collector::run();
        $this->assertSame(collector::KEEP, $DB->count_records('report_storagecheck_snap'));
        $latest = collector::latest();
        $this->assertSame($id, $latest->id);
        $this->assertGreaterThanOrEqual(1000, $latest->uniquebytes);
        $this->assertSame(categories::all(), array_keys($latest->details['types']));
        $this->assertFalse($DB->record_exists('report_storagecheck_snap', ['timecreated' => 1001]));
    }

    /**
     * A large site has too many places to read at once. Reading them piece by piece gives the same numbers.
     */
    public function test_courses_are_read_piece_by_piece(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        for ($number = 1; $number <= 3; $number++) {
            $course = $generator->create_course();
            $page = $generator->create_module('page', ['course' => $course->id]);
            $coursecontext = \context_course::instance($course->id);
            $pagecontext = \context_module::instance($page->cmid);
            $this->add_file($coursecontext, 'course', 'summary', 'a.png', str_repeat('p', 100 * $number), 'image/png');
            $this->add_file($pagecontext, 'mod_page', 'content', 'b.pdf', str_repeat('d', 1000 * $number), 'application/pdf');
        }
        $user = \context_user::instance($generator->create_user()->id);
        $this->add_file($user, 'user', 'private', 'c.png', str_repeat('u', 700), 'image/png');

        $whole = collector::collect()->details;
        $this->assertSame(3300, $whole['courses'][0]['bytes']);
        foreach ([1, 2, 3] as $chunk) {
            $pieces = collector::collect($chunk)->details;
            $this->assertSame($whole['courses'], $pieces['courses'], 'pieces of ' . $chunk);
            $this->assertSame($whole['outside'], $pieces['outside'], 'pieces of ' . $chunk);
        }
    }

    /**
     * A piece holds at least one place.
     */
    public function test_pieces_need_a_size(): void {
        $this->resetAfterTest();
        $this->expectException(\coding_exception::class);
        collector::collect(0);
    }
}
