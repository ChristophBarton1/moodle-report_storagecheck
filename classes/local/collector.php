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
 * Takes a snapshot of what fills the file storage. Reads the file list in the database and changes nothing but its own table.
 *
 * @package    report_storagecheck
 * @copyright  2026 BlitzImage <https://blitzimage.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class collector {
    /** @var int How many snapshots are kept. */
    public const KEEP = 90;
    /** @var int How many courses a snapshot lists. */
    public const COURSES = 20;
    /** @var int How many areas a snapshot lists before the rest is added up. */
    public const AREAS = 15;
    /** @var int How many images a snapshot lists. */
    public const IMAGES = 50;
    /** @var string Hash of empty content. Folders and links to files elsewhere carry it and take up no space. */
    public const EMPTYHASH = 'da39a3ee5e6b4b0d3255bfef95601890afd80709';
    /** @var int How many places are read from the database at a time. */
    public const CHUNK = 2000;

    /**
     * Work out the current numbers without storing them.
     *
     * @param int $chunk How many places are read from the database at a time.
     * @return \stdClass The snapshot, with the breakdowns in the array property "details".
     */
    public static function collect(int $chunk = self::CHUNK): \stdClass {
        global $DB;
        if ($chunk < 1) {
            throw new \coding_exception('A piece holds at least one place.');
        }
        $started = microtime(true);
        $empty = ['empty' => self::EMPTYHASH];

        $logical = $DB->get_record_sql(
            "SELECT COUNT(1) AS files, COALESCE(SUM(filesize), 0) AS bytes
               FROM {files}
              WHERE contenthash <> :empty",
            $empty
        );

        // By file type. Identical content is stored once, so each content hash counts once.
        $types = array_fill_keys(categories::all(), ['bytes' => 0, 'files' => 0]);
        $uniquebytes = 0;
        $uniquecount = 0;
        $rs = $DB->get_recordset_sql(
            "SELECT u.mimetype, COUNT(1) AS files, SUM(u.filesize) AS bytes
               FROM (SELECT contenthash, MAX(filesize) AS filesize, MIN(mimetype) AS mimetype
                       FROM {files}
                      WHERE contenthash <> :empty
                   GROUP BY contenthash) u
           GROUP BY u.mimetype",
            $empty
        );
        foreach ($rs as $row) {
            $category = categories::from_mimetype($row->mimetype);
            $types[$category]['bytes'] += (int) $row->bytes;
            $types[$category]['files'] += (int) $row->files;
            $uniquebytes += (int) $row->bytes;
            $uniquecount += (int) $row->files;
        }
        $rs->close();

        [$courses, $outside] = self::by_course($chunk);
        $eligible = sampler::population();
        $areas = self::by_area();
        $images = self::largest_images();

        return (object) [
            'timecreated' => time(),
            'duration' => (int) round(microtime(true) - $started),
            'uniquebytes' => $uniquebytes,
            'uniquecount' => $uniquecount,
            'logicalbytes' => (int) $logical->bytes,
            'logicalcount' => (int) $logical->files,
            'imagebytes' => $types[categories::IMAGE]['bytes'],
            'details' => [
                'types' => $types,
                'areas' => $areas,
                'courses' => $courses,
                'outside' => $outside,
                'images' => $images,
                'eligible' => ['files' => $eligible->files, 'bytes' => $eligible->bytes],
            ],
        ];
    }

    /**
     * Take a snapshot, store it and drop snapshots that are too old.
     *
     * @return int The id of the new snapshot.
     */
    public static function run(): int {
        global $DB;
        $record = self::collect();
        $record->details = json_encode($record->details);
        $id = (int) $DB->insert_record('report_storagecheck_snap', $record);

        $old = $DB->get_records('report_storagecheck_snap', null, 'timecreated DESC, id DESC', 'id', self::KEEP);
        if ($old) {
            $DB->delete_records_list('report_storagecheck_snap', 'id', array_keys($old));
        }
        return $id;
    }

    /**
     * The most recent snapshot.
     *
     * @return \stdClass|null Null when no snapshot was taken yet.
     */
    public static function latest(): ?\stdClass {
        global $DB;
        $records = $DB->get_records('report_storagecheck_snap', null, 'timecreated DESC, id DESC', '*', 0, 1);
        if (!$records) {
            return null;
        }
        $record = reset($records);
        $numbers = ['id', 'timecreated', 'duration', 'uniquebytes', 'uniquecount', 'logicalbytes', 'logicalcount', 'imagebytes'];
        foreach ($numbers as $field) {
            $record->$field = (int) $record->$field;
        }
        $record->details = json_decode($record->details, true) ?: [];
        return $record;
    }

    /**
     * The course a context belongs to.
     *
     * @param int $contextlevel The level of the context.
     * @param int $instanceid The instance the context stands for.
     * @param string|null $path The path of the context, like /1/3/45.
     * @param array $coursecontexts Course ids, indexed by the id of the course context.
     * @return int|null The course id, or null when the context is not inside a course.
     */
    public static function course_of(int $contextlevel, int $instanceid, ?string $path, array $coursecontexts): ?int {
        if ($contextlevel === CONTEXT_COURSE) {
            return $instanceid;
        }
        foreach (array_reverse(explode('/', trim((string) $path, '/'))) as $ancestor) {
            if (isset($coursecontexts[$ancestor])) {
                return (int) $coursecontexts[$ancestor];
            }
        }
        return null;
    }

    /**
     * Space by component and file area. A file that is used in several places counts at each of them.
     *
     * @return array[] The largest areas first, then one row with an empty component for all the others.
     */
    private static function by_area(): array {
        global $DB;
        $areas = [];
        $rs = $DB->get_recordset_sql(
            "SELECT component, filearea, COUNT(1) AS files, SUM(filesize) AS bytes
               FROM {files}
              WHERE contenthash <> :empty
           GROUP BY component, filearea",
            ['empty' => self::EMPTYHASH]
        );
        foreach ($rs as $row) {
            $areas[] = [
                'component' => $row->component,
                'filearea' => $row->filearea,
                'bytes' => (int) $row->bytes,
                'files' => (int) $row->files,
            ];
        }
        $rs->close();

        usort($areas, fn($a, $b) => [$b['bytes'], $a['component'], $a['filearea']] <=> [$a['bytes'], $b['component'],
            $b['filearea']]);
        $rest = array_splice($areas, self::AREAS);
        if ($rest) {
            $areas[] = [
                'component' => '',
                'filearea' => '',
                'bytes' => array_sum(array_column($rest, 'bytes')),
                'files' => array_sum(array_column($rest, 'files')),
            ];
        }
        return $areas;
    }

    /**
     * Space by course, and space that belongs to no course.
     *
     * @param int $chunk How many places are read from the database at a time.
     * @return array[] The largest courses, and the bytes outside of courses by the kind of place.
     */
    private static function by_course(int $chunk): array {
        global $DB;
        $coursecontexts = $DB->get_records_menu('context', ['contextlevel' => CONTEXT_COURSE], '', 'id, instanceid');
        $places = [
            CONTEXT_USER => 'user',
            CONTEXT_SYSTEM => 'system',
            CONTEXT_COURSECAT => 'category',
        ];
        $courses = [];
        $outside = ['user' => 0, 'system' => 0, 'category' => 0, 'other' => 0];

        $isimage = $DB->sql_like('f.mimetype', ':image');
        $last = 0;
        do {
            // One row for each place that holds files. A large site has millions of places, so they come in pieces.
            // Only the files table is grouped: the database then follows its index and stops at the end of a piece.
            $rows = $DB->get_records_sql(
                "SELECT f.contextid, COUNT(1) AS files, SUM(f.filesize) AS bytes,
                        SUM(CASE WHEN $isimage THEN f.filesize ELSE 0 END) AS imagebytes
                   FROM {files} f
                  WHERE f.contenthash <> :empty AND f.contextid > :last
               GROUP BY f.contextid
               ORDER BY f.contextid",
                ['empty' => self::EMPTYHASH, 'image' => 'image/%', 'last' => $last],
                0,
                $chunk
            );
            $fields = 'id, contextlevel, instanceid, path';
            $contexts = $rows ? $DB->get_records_list('context', 'id', array_keys($rows), '', $fields) : [];
            foreach ($rows as $row) {
                $last = (int) $row->contextid;
                // Files whose place no longer exists belong to no course.
                $context = $contexts[$row->contextid] ?? (object) ['contextlevel' => 0, 'instanceid' => 0, 'path' => ''];
                $level = (int) $context->contextlevel;
                $courseid = self::course_of($level, (int) $context->instanceid, (string) $context->path, $coursecontexts);
                if ($courseid === null) {
                    $outside[$places[$level] ?? 'other'] += (int) $row->bytes;
                    continue;
                }
                $courses[$courseid] ??= ['courseid' => $courseid, 'bytes' => 0, 'imagebytes' => 0, 'files' => 0];
                $courses[$courseid]['bytes'] += (int) $row->bytes;
                $courses[$courseid]['imagebytes'] += (int) $row->imagebytes;
                $courses[$courseid]['files'] += (int) $row->files;
            }
        } while (count($rows) === $chunk);

        usort($courses, fn($a, $b) => [$b['bytes'], $a['courseid']] <=> [$a['bytes'], $b['courseid']]);
        return [array_slice($courses, 0, self::COURSES), $outside];
    }

    /**
     * The largest images, each content once.
     *
     * @return array[] Content hash, size and the number of places that use the image. No file names.
     */
    private static function largest_images(): array {
        global $DB;
        $isimage = $DB->sql_like('mimetype', ':image');
        // Grouped by content, so an image that sits in a thousand places takes one line and not the whole list.
        $rows = $DB->get_records_sql(
            "SELECT contenthash, MAX(filesize) AS bytes, COUNT(1) AS uses
               FROM {files}
              WHERE contenthash <> :empty AND $isimage
           GROUP BY contenthash
           ORDER BY MAX(filesize) DESC, contenthash ASC",
            ['empty' => self::EMPTYHASH, 'image' => 'image/%'],
            0,
            self::IMAGES
        );
        $images = [];
        foreach ($rows as $row) {
            $images[] = ['contenthash' => (string) $row->contenthash, 'bytes' => (int) $row->bytes, 'uses' => (int) $row->uses];
        }
        return $images;
    }
}
