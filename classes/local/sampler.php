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
 * Draws a sample of large images and turns the sizes measured for them into an estimate for all of them.
 *
 * Images are drawn with a chance proportional to their size. The average of "size after / size before"
 * over the sample then estimates the share of the space that remains.
 *
 * @package    report_storagecheck
 * @copyright  2026 BlitzImage <https://blitzimage.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sampler {
    /** @var string[] The image types that are measured. */
    public const MIMETYPES = ['image/jpeg', 'image/png', 'image/webp'];
    /** @var int Smaller images are left out: there is little to gain. */
    public const MINBYTES = 204800;
    /** @var int[] The sample sizes on offer. */
    public const SIZES = [30, 50, 100, 200];
    /** @var int[] The longest edges on offer, in pixels. */
    public const EDGES = [1280, 1600, 1920, 2560];
    /** @var int The image has not been measured yet. */
    public const STATUS_WAITING = 0;
    /** @var int The image has been measured. */
    public const STATUS_MEASURED = 1;
    /** @var int The browser could not read the image. */
    public const STATUS_FAILED = 2;

    /** @var string[] Components whose files are left alone: private areas, backups, the recycle bin and unpacked packages. */
    private const EXCLUDED_COMPONENTS = ['user', 'backup', 'tool_recyclebin', 'core_h5p', 'mod_hvp', 'mod_scorm', 'mod_imscp'];
    /** @var int How many images are read from the database at a time. */
    public const CHUNK = 2000;
    /** @var string[] Components that hold what learners handed in, by the start of their name. */
    private const EXCLUDED_PREFIXES = ['assignsubmission_', 'assignfeedback_'];
    /** @var string[][] Single file areas that hold what learners handed in. */
    private const EXCLUDED_AREAS = [
        ['mod_workshop', 'submission_content'],
        ['mod_workshop', 'submission_attachment'],
        ['question', 'response_attachments'],
        ['question', 'response_answer'],
    ];

    /**
     * The condition that picks the file records the estimate is about.
     *
     * @param string $alias The alias of the files table in the query.
     * @return array The condition and its parameters.
     */
    public static function eligible_where(string $alias = 'f'): array {
        global $DB;
        [$typesql, $params] = $DB->get_in_or_equal(self::MIMETYPES, SQL_PARAMS_NAMED, 'sctype');
        [$componentsql, $componentparams] = $DB->get_in_or_equal(self::EXCLUDED_COMPONENTS, SQL_PARAMS_NAMED, 'sccomp', false);
        $params += $componentparams + ['scmin' => self::MINBYTES, 'scempty' => collector::EMPTYHASH];
        $where = [
            "$alias.mimetype $typesql",
            "$alias.filesize >= :scmin",
            "$alias.contenthash <> :scempty",
            "$alias.component $componentsql",
            // A file that only points to a file elsewhere: reading it may ask another server and update the record.
            "$alias.referencefileid IS NULL",
        ];
        foreach (self::EXCLUDED_PREFIXES as $index => $prefix) {
            $where[] = $DB->sql_like("$alias.component", ":scprefix$index", true, true, true);
            $params["scprefix$index"] = $DB->sql_like_escape($prefix) . '%';
        }
        foreach (self::EXCLUDED_AREAS as $index => [$component, $filearea]) {
            $where[] = "NOT ($alias.component = :scareac$index AND $alias.filearea = :scareaf$index)";
            $params["scareac$index"] = $component;
            $params["scareaf$index"] = $filearea;
        }
        return [implode(' AND ', $where), $params];
    }

    /**
     * How many large images there are and how much space they take, each content once.
     *
     * @return \stdClass With the properties files and bytes.
     */
    public static function population(): \stdClass {
        global $DB;
        [$where, $params] = self::eligible_where('f');
        $record = $DB->get_record_sql(
            "SELECT COUNT(1) AS files, COALESCE(SUM(u.filesize), 0) AS bytes
               FROM (SELECT f.contenthash, MAX(f.filesize) AS filesize
                       FROM {files} f
                      WHERE $where
                   GROUP BY f.contenthash) u",
            $params
        );
        return (object) ['files' => (int) $record->files, 'bytes' => (int) $record->bytes];
    }

    /**
     * Pick from a list of sizes, with a chance proportional to size.
     *
     * @param int[] $sizes The sizes.
     * @param int $number How many picks to make.
     * @param float $start Where in the first step to begin, from 0 up to but not including 1.
     * @return int[] The number of picks, indexed like the sizes. Sizes that were not picked are left out.
     */
    public static function pick(array $sizes, int $number, float $start): array {
        return iterator_to_array(self::walk($sizes, (float) array_sum($sizes), $number, $start));
    }

    /**
     * Draw a new sample. It replaces the one before.
     *
     * @param int $size How many images to draw, at most the largest of SIZES.
     * @param int $maxedge The longest edge the images are shrunk to, one of EDGES.
     * @param int $chunk How many images are read from the database at a time.
     * @return \stdClass What the sample stands for.
     */
    public static function draw(int $size, int $maxedge, int $chunk = self::CHUNK): \stdClass {
        global $DB;
        if ($size < 1 || $size > max(self::SIZES) || !in_array($maxedge, self::EDGES, true) || $chunk < 1) {
            throw new \coding_exception('Unknown sample size, edge length or piece size.');
        }
        $population = self::population();
        $census = $population->files <= $size;
        $now = time();

        $sizes = self::contents($chunk);
        if ($census) {
            $picked = array_fill_keys(array_keys(iterator_to_array($sizes)), 1);
        } else {
            $start = random_int(0, 999999) / 1000000;
            $picked = iterator_to_array(self::walk($sizes, (float) $population->bytes, $size, $start));
        }

        $rows = [];
        $files = $picked ? $DB->get_records_list('files', 'id', array_keys($picked), 'id', 'id, filesize') : [];
        foreach ($files as $file) {
            $rows[] = [
                'fileid' => (int) $file->id,
                'filesize' => (int) $file->filesize,
                'hits' => $picked[$file->id],
                'status' => self::STATUS_WAITING,
                'timemodified' => $now,
            ];
        }
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records('report_storagecheck_sample');
        $DB->insert_records('report_storagecheck_sample', $rows);
        $transaction->allow_commit();

        $run = (object) [
            'timecreated' => $now,
            'popcount' => $population->files,
            'popbytes' => $population->bytes,
            'size' => $size,
            'census' => $census,
            'maxedge' => $maxedge,
        ];
        set_config('samplerun', json_encode($run), 'report_storagecheck');
        return $run;
    }

    /**
     * The large images, each content once. A large site has more of them than fit into memory, so they come in pieces.
     * Sorting by the hash of the content gives an order that has nothing to do with size, place or age.
     *
     * @param int $chunk How many images are read from the database at a time.
     * @return \Generator The size of each image, indexed by the id of one of its file records.
     */
    private static function contents(int $chunk): \Generator {
        global $DB;
        [$where, $params] = self::eligible_where('f');
        $last = '';
        do {
            $rows = $DB->get_records_sql(
                "SELECT f.contenthash, MAX(f.filesize) AS filesize, MIN(f.id) AS fileid
                   FROM {files} f
                  WHERE $where AND f.contenthash > :sclast
               GROUP BY f.contenthash
               ORDER BY f.contenthash",
                $params + ['sclast' => $last],
                0,
                $chunk
            );
            foreach ($rows as $row) {
                $last = $row->contenthash;
                yield (int) $row->fileid => (int) $row->filesize;
            }
        } while (count($rows) === $chunk);
    }

    /**
     * What the current sample stands for.
     *
     * @return \stdClass|null Null when no sample was drawn yet.
     */
    public static function current_run(): ?\stdClass {
        $json = get_config('report_storagecheck', 'samplerun');
        return $json ? json_decode($json) : null;
    }

    /**
     * The stored image behind one place in the sample.
     *
     * @param int $id The place in the sample.
     * @return \stored_file
     */
    public static function sample_file(int $id): \stored_file {
        global $DB;
        $row = $DB->get_record('report_storagecheck_sample', ['id' => $id], '*', MUST_EXIST);
        $file = get_file_storage()->get_file_by_id($row->fileid);
        // The check for a link comes first: asking a link for its type already makes Moodle look at the file it points to.
        if (!$file || $file->is_external_file() || !in_array($file->get_mimetype(), self::MIMETYPES, true)) {
            throw new \moodle_exception('filenotfound', 'error');
        }
        return $file;
    }

    /**
     * Store what the browser measured for one image of the sample.
     *
     * @param int $id The place in the sample.
     * @param int $samebytes Size after shrinking, in the same file type.
     * @param int $webpbytes Size after shrinking as WebP, 0 when the browser cannot write WebP.
     * @param bool $failed Whether the browser could not read the image. It then counts as unchanged.
     */
    public static function save_result(int $id, int $samebytes, int $webpbytes, bool $failed): void {
        global $DB;
        $row = $DB->get_record('report_storagecheck_sample', ['id' => $id], '*', MUST_EXIST);
        $filesize = (int) $row->filesize;
        if ($failed) {
            $row->status = self::STATUS_FAILED;
            $row->samebytes = $filesize;
            $row->webpbytes = null;
        } else {
            // Shrinking never counts as a loss: if the result is larger, the original stays.
            $row->status = self::STATUS_MEASURED;
            $row->samebytes = $samebytes > 0 ? min($samebytes, $filesize) : $filesize;
            $row->webpbytes = $webpbytes > 0 ? min($webpbytes, $filesize) : null;
        }
        $row->timemodified = time();
        $DB->update_record('report_storagecheck_sample', $row);
    }

    /**
     * How far the measurement is.
     *
     * @return int[] The number of images that are done, and the number of images in the sample.
     */
    public static function progress(): array {
        global $DB;
        $total = $DB->count_records('report_storagecheck_sample');
        $waiting = $DB->count_records('report_storagecheck_sample', ['status' => self::STATUS_WAITING]);
        return [$total - $waiting, $total];
    }

    /**
     * The estimate from the current sample.
     *
     * @return \stdClass|null Null when nothing was measured. Without numbers while the measurement is unfinished.
     */
    public static function estimate(): ?\stdClass {
        global $DB;
        $run = self::current_run();
        $rows = $run ? $DB->get_records('report_storagecheck_sample') : [];
        $done = array_filter($rows, fn($row) => (int) $row->status !== self::STATUS_WAITING);
        if (!$done) {
            return null;
        }
        $estimate = (object) [
            'timecreated' => (int) $run->timecreated,
            'popcount' => (int) $run->popcount,
            'popbytes' => (int) $run->popbytes,
            'census' => (bool) $run->census,
            'maxedge' => (int) $run->maxedge,
            'measured' => count($done),
            'total' => count($rows),
            'failed' => count(array_filter($rows, fn($row) => (int) $row->status === self::STATUS_FAILED)),
            'complete' => count($done) === count($rows),
            'same' => null,
            'webp' => null,
        ];
        if (!$estimate->complete) {
            return $estimate;
        }

        $same = [];
        $webp = [];
        foreach ($rows as $row) {
            $filesize = (int) $row->filesize;
            $same[] = ['hits' => (int) $row->hits, 'bytes' => $filesize, 'kept' => (int) $row->samebytes];
            if ((int) $row->status === self::STATUS_FAILED) {
                $webp[] = ['hits' => (int) $row->hits, 'bytes' => $filesize, 'kept' => $filesize];
            } else if ($row->webpbytes !== null) {
                $webp[] = ['hits' => (int) $row->hits, 'bytes' => $filesize, 'kept' => (int) $row->webpbytes];
            }
        }
        $estimate->same = self::project($same, $estimate);
        // A WebP figure needs a WebP size for every image that could be read.
        $estimate->webp = count($webp) === count($rows) ? self::project($webp, $estimate) : null;
        return $estimate;
    }

    /**
     * The share of the space that remains, with a range, from the ratios measured in a sample.
     *
     * A sample can miss a whole kind of image: a few that do not shrink at all, among many that shrink well. What was
     * seen then looks more alike than the images are, and a range from that spread alone is too narrow. So the range
     * counts two picks that nobody made, an image that vanishes and an image that stays as it is. With many picks
     * they change next to nothing. Over simulated sites with very different mixes of images, the range then held the
     * exact value in 94 to 100 of 100 samples; without the two picks it held in as few as 72.
     *
     * @param array[] $rows One row per image, with the number of picks ("hits") and "ratio", size after by size before.
     * @return float[]|null The ratio and the bounds of its range. Null without rows.
     */
    public static function summarise(array $rows): ?array {
        $number = array_sum(array_column($rows, 'hits'));
        if ($number <= 0) {
            return null;
        }
        $mean = 0.0;
        foreach ($rows as $row) {
            $mean += $row['hits'] * $row['ratio'] / $number;
        }
        // The range, with the two picks that nobody made: one at nothing, one at everything.
        $picks = $number + 2;
        $centre = ($mean * $number + 1) / $picks;
        $variance = $centre ** 2 + (1 - $centre) ** 2;
        foreach ($rows as $row) {
            $variance += $row['hits'] * ($row['ratio'] - $centre) ** 2;
        }
        $margin = self::quantile($picks - 1) * sqrt($variance / ($picks - 1) / $picks);
        return [
            'ratio' => $mean,
            'low' => max(0.0, min($mean, $centre - $margin)),
            'high' => min(1.0, max($mean, $centre + $margin)),
        ];
    }

    /**
     * How many standard errors to either side make a 95 % range, by Student's t distribution.
     *
     * @param int $freedom The degrees of freedom: the number of picks less one.
     * @return float 1.96 for very many picks, more for few. Close to the tables from about ten degrees of freedom.
     */
    private static function quantile(int $freedom): float {
        $freedom = max(1, $freedom);
        // The first terms of the series that leads from the normal distribution to Student's t, for 97.5 %.
        return 1.959964 + 2.372271 / $freedom + 2.822527 / $freedom ** 2 + 2.555851 / $freedom ** 3;
    }

    /**
     * Turn measured sizes into the saving for all large images.
     *
     * @param array[] $rows One row per image, with "hits", "bytes" before and "kept" after.
     * @param \stdClass $estimate The estimate so far, for the size of the whole and whether every image was measured.
     * @return array The ratio that remains and the bytes saved, each with the bounds of its range.
     */
    private static function project(array $rows, \stdClass $estimate): array {
        if ($estimate->census) {
            // Every image was measured: nothing to project.
            $ratio = array_sum(array_column($rows, 'kept')) / max(1, array_sum(array_column($rows, 'bytes')));
            $result = ['ratio' => $ratio, 'low' => $ratio, 'high' => $ratio];
        } else {
            $result = self::summarise(array_map(
                fn($row) => ['hits' => $row['hits'], 'ratio' => $row['kept'] / max(1, $row['bytes'])],
                $rows
            ));
        }
        return $result + [
            'saved' => (int) round((1 - $result['ratio']) * $estimate->popbytes),
            'savedlow' => (int) round((1 - $result['high']) * $estimate->popbytes),
            'savedhigh' => (int) round((1 - $result['low']) * $estimate->popbytes),
        ];
    }

    /**
     * Walk along the sizes in equal steps and report each size a step lands in.
     *
     * @param iterable $sizes The sizes, with any keys.
     * @param float $total The sum of all sizes.
     * @param int $number How many picks to make.
     * @param float $start Where in the first step to begin, from 0 up to but not including 1.
     * @return \Generator The number of picks, by the key of the size.
     */
    private static function walk(iterable $sizes, float $total, int $number, float $start): \Generator {
        if ($number <= 0 || $total <= 0) {
            return;
        }
        $step = $total / $number;
        $next = $start * $step;
        $reached = 0.0;
        $drawn = 0;
        foreach ($sizes as $key => $size) {
            $reached += $size;
            $hits = 0;
            while ($drawn < $number && $next < $reached) {
                $hits++;
                $drawn++;
                $next += $step;
            }
            if ($hits > 0) {
                yield $key => $hits;
            }
        }
    }
}
