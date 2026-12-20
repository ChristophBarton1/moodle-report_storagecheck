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

#[\PHPUnit\Framework\Attributes\CoversClass(sampler::class)]
/**
 * Tests for the sample draw and the estimate.
 *
 * @package    report_storagecheck
 * @category   test
 * @copyright  2026 BlitzImage <https://blitzimage.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_storagecheck\local\sampler
 */
final class sampler_test extends \advanced_testcase {
    /**
     * Store an image of the given size in a page of a new course.
     *
     * @param int $bytes The size.
     * @param string $fill One character that makes the content distinct.
     * @param string $mimetype The type to record.
     * @return \stored_file
     */
    private function add_image(int $bytes, string $fill, string $mimetype = 'image/jpeg'): \stored_file {
        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        return get_file_storage()->create_file_from_string([
            'contextid' => \context_module::instance($page->cmid)->id,
            'component' => 'mod_page',
            'filearea' => 'content',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => $fill . '.jpg',
            'mimetype' => $mimetype,
        ], str_repeat($fill, $bytes));
    }

    /**
     * The draw walks along the sizes in equal steps.
     */
    public function test_pick_walks_in_equal_steps(): void {
        $this->assertSame([0 => 1, 2 => 1], sampler::pick([100, 100, 100, 100], 2, 0.25));
    }

    /**
     * An image larger than one step is picked more than once.
     */
    public function test_pick_hits_a_large_image_twice(): void {
        $this->assertSame([0 => 2], sampler::pick([1000, 10, 10], 2, 0.2));
    }

    /**
     * Whatever the start, the draw picks exactly as many as asked for.
     */
    public function test_pick_always_draws_the_requested_number(): void {
        $sizes = [5, 900, 31, 31, 250, 7, 1200, 44, 3, 610];
        foreach ([0.0, 0.1, 0.37, 0.5, 0.93, 0.999999] as $start) {
            $picked = sampler::pick($sizes, 4, $start);
            $this->assertSame(4, array_sum($picked), 'start ' . $start);
        }
    }

    /**
     * The estimate is the average of the measured ratios, with a range from their spread.
     */
    public function test_summarise_gives_mean_and_range(): void {
        $rows = [];
        for ($i = 0; $i < 15; $i++) {
            $rows[] = ['hits' => 1, 'ratio' => 0.5];
            $rows[] = ['hits' => 1, 'ratio' => 0.3];
        }
        $result = sampler::summarise($rows);
        $this->assertEqualsWithDelta(0.4, $result['ratio'], 0.000001);
        // The range counts the thirty picks and two that nobody made, an image that vanishes and one that stays:
        // 32 picks around 0.40625, with 2.0395 standard errors of 0.028729 to either side.
        $this->assertEqualsWithDelta(0.347657, $result['low'], 0.00001);
        $this->assertEqualsWithDelta(0.464843, $result['high'], 0.00001);
    }

    /**
     * The fewer picks, the wider the range for the same spread. With very many picks the range is the usual one.
     */
    public function test_summarise_is_careful_with_few_picks(): void {
        $few = sampler::summarise([['hits' => 3, 'ratio' => 0.5], ['hits' => 3, 'ratio' => 0.3]]);
        $many = sampler::summarise([['hits' => 300, 'ratio' => 0.5], ['hits' => 300, 'ratio' => 0.3]]);
        $this->assertGreaterThan(0.45, $few['high'] - $few['low']);
        // For 600 picks that differ by a tenth to either side, 1.96 standard errors are 0.0080.
        $this->assertEqualsWithDelta(0.0080, 0.4 - $many['low'], 0.0003);
        $this->assertEqualsWithDelta(0.0080, $many['high'] - 0.4, 0.0008);
    }

    /**
     * Images that all shrink alike do not prove that every image does. The range leaves room for one that does not.
     */
    public function test_summarise_allows_for_what_it_has_not_seen(): void {
        $result = sampler::summarise([['hits' => 30, 'ratio' => 0.2]]);
        $this->assertEqualsWithDelta(0.2, $result['ratio'], 0.000001);
        $this->assertEqualsWithDelta(0.165796, $result['low'], 0.00001);
        $this->assertEqualsWithDelta(0.271704, $result['high'], 0.00001);
    }

    /**
     * On a site where a few images do not shrink at all, a sample often holds none of them. The range has to hold
     * all the same: over the samples of this invented site it contains the exact value in at least 95 of 100.
     */
    public function test_range_holds_when_few_images_do_not_shrink(): void {
        mt_srand(20261220);
        $sizes = [];
        $ratios = [];
        $total = 0;
        $kept = 0.0;
        for ($i = 0; $i < 2000; $i++) {
            $sizes[$i] = 300000 + mt_rand(0, 4000000);
            // One image in twenty is small enough already and stays as it is. The others shrink to a tenth or less.
            $ratios[$i] = mt_rand(1, 20) === 1 ? 0.95 : mt_rand(30, 120) / 1000;
            $total += $sizes[$i];
            $kept += $sizes[$i] * $ratios[$i];
        }
        $exact = $kept / $total;

        $draws = 1000;
        $held = 0;
        for ($draw = 0; $draw < $draws; $draw++) {
            $sample = [];
            foreach (sampler::pick($sizes, 30, $draw / $draws) as $index => $hits) {
                $sample[] = ['hits' => $hits, 'ratio' => $ratios[$index]];
            }
            $result = sampler::summarise($sample);
            $held += ($result['low'] <= $exact && $exact <= $result['high']) ? 1 : 0;
        }
        $this->assertGreaterThanOrEqual(950, $held, 'the range held in ' . $held . ' of ' . $draws . ' samples');
    }

    /**
     * An image that was picked twice weighs twice, and the range stays between nothing and everything.
     */
    public function test_summarise_weighs_by_hits_and_clamps(): void {
        $result = sampler::summarise([['hits' => 2, 'ratio' => 1.0], ['hits' => 1, 'ratio' => 0.1]]);
        $this->assertEqualsWithDelta(0.7, $result['ratio'], 0.000001);
        $this->assertSame(1.0, $result['high']);
        $this->assertGreaterThanOrEqual(0.0, $result['low']);
    }

    /**
     * Without any measurement there is no estimate.
     */
    public function test_summarise_needs_measurements(): void {
        $this->assertNull(sampler::summarise([]));
    }

    /**
     * A draw stores the picked images and remembers what they stand for.
     */
    public function test_draw_stores_the_sample(): void {
        global $DB;
        $this->resetAfterTest();
        foreach (['a' => 210000, 'b' => 300000, 'c' => 450000, 'd' => 700000, 'e' => 990000] as $fill => $bytes) {
            $this->add_image($bytes, $fill);
        }
        $this->add_image(1000, 'f');

        $run = sampler::draw(3, 1920);
        $this->assertSame(5, $run->popcount);
        $this->assertSame(2650000, $run->popbytes);
        $this->assertFalse($run->census);
        $this->assertSame(1920, $run->maxedge);
        $this->assertSame(3, (int) $DB->get_field_sql('SELECT SUM(hits) FROM {report_storagecheck_sample}'));
        foreach ($DB->get_records('report_storagecheck_sample') as $row) {
            $file = get_file_storage()->get_file_by_id($row->fileid);
            $this->assertSame((int) $row->filesize, (int) $file->get_filesize());
            $this->assertSame(sampler::STATUS_WAITING, (int) $row->status);
        }
        $this->assertEquals($run, sampler::current_run());
    }

    /**
     * When there are fewer images than asked for, all of them are measured.
     */
    public function test_draw_takes_everything_when_there_is_little(): void {
        global $DB;
        $this->resetAfterTest();
        $this->add_image(210000, 'a');
        $this->add_image(300000, 'b');

        $run = sampler::draw(50, 1280);
        $this->assertTrue($run->census);
        $this->assertSame(2, $DB->count_records('report_storagecheck_sample', ['hits' => 1]));
    }

    /**
     * A new draw replaces the old sample.
     */
    public function test_draw_replaces_the_previous_sample(): void {
        global $DB;
        $this->resetAfterTest();
        $this->add_image(210000, 'a');
        sampler::draw(50, 1920);
        $this->add_image(300000, 'b');
        sampler::draw(50, 1920);
        $this->assertSame(2, $DB->count_records('report_storagecheck_sample'));
    }

    /**
     * Measured sizes turn into an estimate for all large images.
     */
    public function test_estimate_after_measuring(): void {
        global $DB;
        $this->resetAfterTest();
        $this->add_image(210000, 'a');
        $this->add_image(400000, 'b', 'image/png');
        sampler::draw(50, 1920);
        $this->assertNull(sampler::estimate());

        $rows = array_column($DB->get_records('report_storagecheck_sample'), null, 'filesize');
        sampler::save_result((int) $rows[210000]->id, 50000, 40000, false);
        $half = sampler::estimate();
        $this->assertSame(1, $half->measured);
        $this->assertSame(2, $half->total);
        $this->assertFalse($half->complete);

        sampler::save_result((int) $rows[400000]->id, 250000, 80000, false);
        $estimate = sampler::estimate();
        $this->assertTrue($estimate->complete);
        $this->assertSame(610000, $estimate->popbytes);
        // All images were measured, so the result is exact: 300000 of 610000 bytes remain.
        $this->assertEqualsWithDelta(300000 / 610000, $estimate->same['ratio'], 0.000001);
        $this->assertSame(310000, $estimate->same['saved']);
        $this->assertSame(310000, $estimate->same['savedlow']);
        $this->assertSame(310000, $estimate->same['savedhigh']);
        $this->assertEqualsWithDelta(120000 / 610000, $estimate->webp['ratio'], 0.000001);
        $this->assertSame(490000, $estimate->webp['saved']);
    }

    /**
     * A result can never claim that shrinking made the image larger, and an unreadable image saves nothing.
     */
    public function test_results_are_kept_honest(): void {
        global $DB;
        $this->resetAfterTest();
        $this->add_image(210000, 'a');
        $this->add_image(400000, 'b');
        sampler::draw(50, 1920);
        $rows = array_column($DB->get_records('report_storagecheck_sample'), null, 'filesize');

        sampler::save_result((int) $rows[210000]->id, 900000, 0, false);
        sampler::save_result((int) $rows[400000]->id, 0, 0, true);

        $this->assertSame(210000, (int) $DB->get_field('report_storagecheck_sample', 'samebytes', ['id' => $rows[210000]->id]));
        $this->assertNull($DB->get_field('report_storagecheck_sample', 'webpbytes', ['id' => $rows[210000]->id]));
        $this->assertSame(sampler::STATUS_FAILED, (int) $DB->get_field(
            'report_storagecheck_sample',
            'status',
            ['id' => $rows[400000]->id]
        ));
        $estimate = sampler::estimate();
        $this->assertEqualsWithDelta(1.0, $estimate->same['ratio'], 0.000001);
        $this->assertSame(0, $estimate->same['saved']);
        $this->assertNull($estimate->webp);
        $this->assertSame(1, $estimate->failed);
    }

    /**
     * A result for an image that is not in the sample is refused.
     */
    public function test_unknown_image_is_refused(): void {
        $this->resetAfterTest();
        $this->add_image(210000, 'a');
        sampler::draw(50, 1920);
        $this->expectException(\dml_missing_record_exception::class);
        sampler::save_result(999999, 100, 100, false);
    }

    /**
     * The page may load the images of the sample, and nothing else.
     */
    public function test_sample_file_serves_only_the_sample(): void {
        global $DB;
        $this->resetAfterTest();
        $stored = $this->add_image(210000, 'a');
        sampler::draw(50, 1920);
        $id = (int) $DB->get_field('report_storagecheck_sample', 'id', ['fileid' => $stored->get_id()]);

        $this->assertSame($stored->get_contenthash(), sampler::sample_file($id)->get_contenthash());
        $this->expectException(\dml_missing_record_exception::class);
        sampler::sample_file($id + 1000);
    }

    /**
     * A file that only points to a file elsewhere is left out: reading it could ask another server, or update the record.
     */
    public function test_linked_files_are_left_out(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/repository/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $fs = get_file_storage();
        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        // The original sits in a private area, which the estimate leaves alone. Only the link is in the course.
        $original = [
            'contextid' => \context_user::instance(get_admin()->id)->id,
            'component' => 'user',
            'filearea' => 'private',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'photo.jpg',
        ];
        $fs->create_file_from_string($original, str_repeat('a', 210000));
        $repositories = \repository::get_instances(['type' => 'user']);
        $link = $fs->create_file_from_reference([
            'contextid' => \context_module::instance($page->cmid)->id,
            'component' => 'mod_page',
            'filearea' => 'content',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'photo.jpg',
        ], reset($repositories)->id, $fs->pack_reference($original));
        // Moodle fills in the size and the content of a link when the link is first read.
        $this->assertSame(210000, (int) $link->get_filesize());
        $record = $DB->get_record('files', ['id' => $link->get_id()]);
        $this->assertSame('image/jpeg', $record->mimetype);
        $this->assertSame(210000, (int) $record->filesize);
        $this->assertNotEmpty($record->referencefileid);

        $this->assertSame(0, sampler::population()->files);
        sampler::draw(50, 1920);
        $this->assertSame(0, $DB->count_records('report_storagecheck_sample'));
    }

    /**
     * A file that became a link after the draw is not served.
     */
    public function test_sample_file_refuses_a_link(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/repository/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $fs = get_file_storage();
        $stored = $this->add_image(210000, 'a');
        sampler::draw(50, 1920);
        $id = (int) $DB->get_field('report_storagecheck_sample', 'id', ['fileid' => $stored->get_id()]);

        $original = [
            'contextid' => \context_user::instance(get_admin()->id)->id,
            'component' => 'user',
            'filearea' => 'private',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'photo.jpg',
        ];
        $fs->create_file_from_string($original, str_repeat('a', 210000));
        $repositories = \repository::get_instances(['type' => 'user']);
        $link = $fs->create_file_from_reference([
            'contextid' => $stored->get_contextid(),
            'component' => 'mod_page',
            'filearea' => 'content',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'link.jpg',
        ], reset($repositories)->id, $fs->pack_reference($original));
        $DB->set_field('report_storagecheck_sample', 'fileid', $link->get_id(), ['id' => $id]);

        $this->expectException(\moodle_exception::class);
        sampler::sample_file($id);
    }

    /**
     * An image that was deleted after the draw is reported as missing.
     */
    public function test_sample_file_that_is_gone(): void {
        global $DB;
        $this->resetAfterTest();
        $stored = $this->add_image(210000, 'a');
        sampler::draw(50, 1920);
        $id = (int) $DB->get_field('report_storagecheck_sample', 'id', ['fileid' => $stored->get_id()]);
        $stored->delete();

        $this->expectException(\moodle_exception::class);
        sampler::sample_file($id);
    }

    /**
     * Only the offered edge lengths are accepted.
     */
    public function test_draw_refuses_another_edge(): void {
        $this->resetAfterTest();
        $this->expectException(\coding_exception::class);
        sampler::draw(50, 123);
    }

    /**
     * A sample needs at least one image and has an upper limit.
     *
     * @dataProvider size_provider
     * @param int $size The sample size asked for.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('size_provider')]
    public function test_draw_refuses_a_senseless_size(int $size): void {
        $this->resetAfterTest();
        $this->expectException(\coding_exception::class);
        sampler::draw($size, 1920);
    }

    /**
     * Sample sizes that make no sense.
     *
     * @return array[]
     */
    public static function size_provider(): array {
        return ['none' => [0], 'negative' => [-5], 'too many' => [max(sampler::SIZES) + 1]];
    }

    /**
     * A large site has too many images to read at once. Reading them piece by piece draws just as well.
     */
    public function test_draw_reads_piece_by_piece(): void {
        global $DB;
        $this->resetAfterTest();
        foreach (['a' => 210000, 'b' => 300000, 'c' => 450000, 'd' => 700000, 'e' => 990000] as $fill => $bytes) {
            $this->add_image($bytes, $fill);
        }

        // All five, two at a time.
        sampler::draw(200, 1920, 2);
        $this->assertSame(5, $DB->count_records('report_storagecheck_sample'));
        // Three picks, one image at a time.
        sampler::draw(3, 1920, 1);
        $this->assertSame(3, (int) $DB->get_field_sql('SELECT SUM(hits) FROM {report_storagecheck_sample}'));
    }

    /**
     * A piece holds at least one image.
     */
    public function test_draw_pieces_need_a_size(): void {
        $this->resetAfterTest();
        $this->expectException(\coding_exception::class);
        sampler::draw(3, 1920, 0);
    }
}
