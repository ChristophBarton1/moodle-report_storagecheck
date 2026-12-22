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

use report_storagecheck\local\categories;
use report_storagecheck\local\collector;
use report_storagecheck\local\sampler;

/**
 * Prepares a snapshot and an estimate for display.
 *
 * @package    report_storagecheck
 * @copyright  2026 BlitzImage <https://blitzimage.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_page implements \renderable, \templatable {
    /** @var string Where the report is described: what it shows and what it does not do. */
    public const DOCSURL = 'https://blitzimage.com/moodle';
    /** @var int The sample size that is preselected. */
    private const DEFAULTSIZE = 50;
    /** @var int The longest edge that is preselected. */
    private const DEFAULTEDGE = 1920;

    /** @var int A list with more rows than this starts short. */
    private const LONG = 10;

    /** @var int The rows a long list shows before it is asked for all of them. */
    private const SHORT = 8;

    /**
     * Constructor.
     *
     * @param \stdClass|null $snapshot The latest snapshot, from collector::latest().
     * @param \stdClass|null $estimate The estimate, from sampler::estimate().
     * @param \stdClass|null $run What the current sample stands for, from sampler::current_run().
     */
    public function __construct(
        /** @var \stdClass|null The latest snapshot. */
        private ?\stdClass $snapshot,
        /** @var \stdClass|null The estimate. */
        private ?\stdClass $estimate,
        /** @var \stdClass|null What the current sample stands for. */
        private ?\stdClass $run
    ) {
    }

    /**
     * The data for the template.
     *
     * @param \renderer_base $output The renderer.
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        $data = [
            'actionurl' => (new \moodle_url('/report/storagecheck/index.php'))->out(false),
            'sesskey' => sesskey(),
            'hassnapshot' => $this->snapshot !== null,
            'docsurl' => self::DOCSURL,
        ];
        if ($this->snapshot === null) {
            return $data;
        }
        $snapshot = $this->snapshot;
        $details = $snapshot->details;

        $data['collected'] = get_string('collected', 'report_storagecheck', [
            'time' => userdate($snapshot->timecreated),
            'seconds' => $snapshot->duration,
        ]);
        $data['total'] = display_size($snapshot->uniquebytes);
        $data['totalnote'] = get_string('summary_total_note', 'report_storagecheck', self::number($snapshot->uniquecount));
        $data['images'] = display_size($snapshot->imagebytes);
        $data['imageshare'] = self::share($snapshot->imagebytes, $snapshot->uniquebytes);
        $data['shared'] = display_size(max(0, $snapshot->logicalbytes - $snapshot->uniquebytes));
        $measured = $this->estimate !== null && $this->estimate->complete && $this->estimate->same !== null;
        $data['parts'] = self::parts(
            (int) $snapshot->uniquebytes,
            (int) $snapshot->imagebytes,
            $measured ? (int) $this->estimate->same['saved'] : null
        );

        $data['types'] = $this->types($details['types'] ?? [], $snapshot->uniquebytes);
        $data['courses'] = self::shortened($this->courses($details['courses'] ?? []));
        $data['morecourses'] = self::more($data['courses']);
        $data['outside'] = [];
        foreach ($details['outside'] ?? [] as $place => $bytes) {
            if ($bytes > 0) {
                $data['outside'][] = [
                    'name' => get_string('outside_' . $place, 'report_storagecheck'),
                    'size' => display_size($bytes),
                ];
            }
        }
        $data['hasoutside'] = !empty($data['outside']);
        $data['areas'] = self::shortened($this->areas($details['areas'] ?? []));
        $data['moreareas'] = self::more($data['areas']);
        $data['largest'] = self::shortened($this->largest($details['images'] ?? []));
        $data['morelargest'] = self::more($data['largest']);
        $data['haslargest'] = !empty($data['largest']);

        return $data + $this->estimate_data($details['eligible'] ?? ['files' => 0, 'bytes' => 0]);
    }

    /**
     * The parts of the bar that shows all storage: what could be saved, the other images, everything else.
     *
     * Each part has its share of the whole in percent as "grow", written with a point as a style sheet needs it.
     *
     * @param int $total All space in use.
     * @param int $images The space images take.
     * @param int|null $saved What a measurement says could be saved, or null before one.
     * @return array[]
     */
    private static function parts(int $total, int $images, ?int $saved): array {
        $images = min($images, $total);
        $sizes = ['images' => $images, 'other' => $total - $images];
        if ($saved !== null) {
            // The numbers can be newer than the measurement, so the saving is kept within the images there are now.
            $saved = max(0, min($saved, $images));
            $sizes = ['saved' => $saved, 'imagesleft' => $images - $saved, 'other' => $total - $images];
        }
        $parts = [];
        foreach ($sizes as $key => $bytes) {
            $parts[] = [
                'key' => $key,
                'name' => get_string('part_' . $key, 'report_storagecheck'),
                'size' => display_size($bytes),
                'grow' => $total > 0 ? round(100 * $bytes / $total, 2) : 0,
            ];
        }
        return $parts;
    }

    /**
     * Mark the rows that a long list holds back until it is asked for all of them.
     *
     * @param array[] $rows The rows of a list, largest first.
     * @return array[] The rows, each with "rest" set.
     */
    private static function shortened(array $rows): array {
        $long = count($rows) > self::LONG;
        foreach ($rows as $index => $row) {
            $rows[$index]['rest'] = $long && $index >= self::SHORT;
        }
        return $rows;
    }

    /**
     * The number of rows in a list that starts short, for the offer to show all of them.
     *
     * @param array[] $rows The rows of a list.
     * @return string|false The number, or false if the list shows all its rows anyway.
     */
    private static function more(array $rows): string|false {
        return count($rows) > self::LONG ? self::number(count($rows)) : false;
    }

    /**
     * Rows for the file types, largest first.
     *
     * @param array[] $types Bytes and files by category.
     * @param int $total All space in use.
     * @return array[]
     */
    private function types(array $types, int $total): array {
        $types = array_filter($types, fn($type) => $type['bytes'] > 0);
        uasort($types, fn($a, $b) => $b['bytes'] <=> $a['bytes']);
        $largest = $types ? reset($types)['bytes'] : 0;
        $rows = [];
        foreach ($types as $category => $type) {
            if (!in_array($category, categories::all(), true)) {
                continue;
            }
            $rows[] = [
                'name' => get_string('type_' . $category, 'report_storagecheck'),
                'size' => display_size($type['bytes']),
                'share' => self::share($type['bytes'], $total),
                'files' => self::number($type['files']),
                'bar' => self::bar($type['bytes'], $largest),
            ];
        }
        return $rows;
    }

    /**
     * Rows for the largest courses.
     *
     * @param array[] $courses Bytes, image bytes and files by course.
     * @return array[]
     */
    private function courses(array $courses): array {
        global $DB;
        $records = $courses ? $DB->get_records_list('course', 'id', array_column($courses, 'courseid'), '', 'id, fullname') : [];
        $largest = $courses ? $courses[0]['bytes'] : 0;
        $rows = [];
        foreach ($courses as $course) {
            $rows[] = self::course_cells($course['courseid'], $records, 'name', 'url') + [
                'size' => display_size($course['bytes']),
                'images' => display_size($course['imagebytes']),
                'files' => self::number($course['files']),
                'bar' => self::bar($course['bytes'], $largest),
            ];
        }
        return $rows;
    }

    /**
     * Rows for the areas.
     *
     * @param array[] $areas Bytes and files by component and file area.
     * @return array[]
     */
    private function areas(array $areas): array {
        $largest = $areas ? max(array_column($areas, 'bytes')) : 0;
        $rows = [];
        foreach ($areas as $area) {
            $rows[] = [
                'name' => $area['component'] === ''
                    ? get_string('area_other', 'report_storagecheck')
                    : self::area_name($area['component'], $area['filearea']),
                'size' => display_size($area['bytes']),
                'files' => self::number($area['files']),
                'bar' => self::bar($area['bytes'], $largest),
            ];
        }
        return $rows;
    }

    /**
     * Rows for the largest images. Names and places are read now, the snapshot holds none.
     *
     * @param array[] $images Content hash, bytes and uses of each image.
     * @return array[]
     */
    private function largest(array $images): array {
        global $DB;
        if (!$images) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_column($images, 'contenthash'), SQL_PARAMS_NAMED);
        $rs = $DB->get_recordset_sql(
            "SELECT f.id, f.contenthash, f.component, f.filearea, f.filename, c.contextlevel, c.instanceid, c.path
               FROM {files} f
          LEFT JOIN {context} c ON c.id = f.contextid
              WHERE f.contenthash $insql
           ORDER BY f.id",
            $params
        );
        // One place per image. A place in a course says more than a draft or a private file.
        $places = [];
        foreach ($rs as $record) {
            $known = $places[$record->contenthash] ?? null;
            if ($known === null || ($known->component === 'user' && $record->component !== 'user')) {
                $places[$record->contenthash] = $record;
            }
        }
        $rs->close();

        $ancestors = [];
        foreach ($places as $place) {
            foreach (explode('/', trim((string) $place->path, '/')) as $contextid) {
                $ancestors[(int) $contextid] = true;
            }
        }
        unset($ancestors[0]);
        $coursecontexts = [];
        if ($ancestors) {
            [$insql, $params] = $DB->get_in_or_equal(array_keys($ancestors), SQL_PARAMS_NAMED);
            $coursecontexts = $DB->get_records_select_menu(
                'context',
                "id $insql AND contextlevel = :level",
                $params + ['level' => CONTEXT_COURSE],
                '',
                'id, instanceid'
            );
        }
        $courseids = [];
        foreach ($places as $contenthash => $place) {
            $courseids[$contenthash] = collector::course_of(
                (int) $place->contextlevel,
                (int) $place->instanceid,
                $place->path,
                $coursecontexts
            );
        }
        $wanted = array_unique(array_filter($courseids));
        $records = $wanted ? $DB->get_records_list('course', 'id', $wanted, '', 'id, fullname') : [];

        $rows = [];
        foreach ($images as $image) {
            $place = $places[$image['contenthash']] ?? null;
            if ($place === null) {
                // Every copy of the image has been deleted since the snapshot.
                continue;
            }
            $courseid = $courseids[$image['contenthash']];
            $cells = ['course' => '', 'courseurl' => ''];
            if ($courseid) {
                $cells = self::course_cells($courseid, $records, 'course', 'courseurl');
            }
            $rows[] = $cells + [
                'filename' => $place->filename,
                'size' => display_size($image['bytes']),
                'location' => self::area_name($place->component, $place->filearea),
                'uses' => (int) $image['uses'],
            ];
        }
        return $rows;
    }

    /**
     * Everything about the estimate: the offer to measure, the controls and the result.
     *
     * @param array $eligible Number and bytes of the large images the estimate is about.
     * @return array
     */
    private function estimate_data(array $eligible): array {
        $estimate = $this->estimate;
        $complete = $estimate !== null && $estimate->complete && $estimate->same !== null;
        $data = [
            'eligiblefiles' => (int) $eligible['files'],
            'canmeasure' => $eligible['files'] > 0,
            'estimateintro' => get_string('estimate_intro', 'report_storagecheck', [
                'size' => display_size($eligible['bytes']),
                'files' => self::number($eligible['files']),
            ]),
            'hasestimate' => $complete,
            'incomplete' => false,
            'samplesizes' => [],
            'maxedges' => [],
        ];
        foreach (sampler::SIZES as $size) {
            $data['samplesizes'][] = ['value' => $size, 'selected' => $size === (int) ($this->run->size ?? self::DEFAULTSIZE)];
        }
        foreach (sampler::EDGES as $edge) {
            $data['maxedges'][] = ['value' => $edge, 'selected' => $edge === (int) ($this->run->maxedge ?? self::DEFAULTEDGE)];
        }
        if ($estimate !== null && !$estimate->complete) {
            $data['incomplete'] = get_string('estimate_incomplete', 'report_storagecheck', [
                'measured' => $estimate->measured,
                'total' => $estimate->total,
            ]);
        }
        if (!$complete) {
            return $data;
        }

        $same = $estimate->same;
        $shares = [
            'share' => self::share($same['saved'], $estimate->popbytes),
            'total' => self::share($same['saved'], $this->snapshot->uniquebytes),
        ];
        $exact = $estimate->census;
        $webp = false;
        if ($estimate->webp !== null) {
            $webp = get_string($exact ? 'estimate_webp_exact' : 'estimate_webp', 'report_storagecheck', [
                'saved' => display_size($estimate->webp['saved']),
                'low' => display_size($estimate->webp['savedlow']),
                'high' => display_size($estimate->webp['savedhigh']),
            ]);
        }
        $data['estimate'] = [
            'saved' => display_size($same['saved']),
            'headline' => get_string(
                $exact ? 'estimate_saved_exact' : 'estimate_saved',
                'report_storagecheck',
                display_size($same['saved'])
            ),
            'range' => get_string($exact ? 'estimate_exact' : 'estimate_range', 'report_storagecheck', $shares + [
                'low' => display_size($same['savedlow']),
                'high' => display_size($same['savedhigh']),
            ]),
            'exact' => $exact,
            'webp' => $webp,
            'webpsaved' => $estimate->webp !== null ? display_size($estimate->webp['saved']) : '',
            'basis' => get_string('estimate_basis', 'report_storagecheck', [
                'time' => userdate($estimate->timecreated),
                'measured' => self::number($estimate->total),
                'files' => self::number($estimate->popcount),
                'maxedge' => $estimate->maxedge,
            ]),
            'failed' => $estimate->failed > 0 ? get_string('estimate_failed', 'report_storagecheck', $estimate->failed) : false,
        ];
        return $data;
    }

    /**
     * Name and address of a course, for a table cell.
     *
     * @param int $courseid The course.
     * @param \stdClass[] $records Course records by id.
     * @param string $namekey The key for the name.
     * @param string $urlkey The key for the address.
     * @return string[]
     */
    private static function course_cells(int $courseid, array $records, string $namekey, string $urlkey): array {
        if (!isset($records[$courseid])) {
            return [$namekey => get_string('course_deleted', 'report_storagecheck', $courseid), $urlkey => ''];
        }
        return [
            $namekey => format_string($records[$courseid]->fullname, true, ['context' => \context_system::instance()]),
            $urlkey => (new \moodle_url('/course/view.php', ['id' => $courseid]))->out(false),
        ];
    }

    /**
     * A readable name for a component and one of its file areas.
     *
     * @param string $component The component, like mod_page.
     * @param string $filearea The file area, like content.
     * @return string
     */
    private static function area_name(string $component, string $filearea): string {
        $name = $component;
        if (get_string_manager()->string_exists('pluginname', $component)) {
            $name = get_string('pluginname', $component) . ' (' . $component . ')';
        }
        return $name . ' / ' . $filearea;
    }

    /**
     * A part of a whole in percent.
     *
     * @param int $part The part.
     * @param int $whole The whole.
     * @return string
     */
    private static function share(int $part, int $whole): string {
        return format_float($whole > 0 ? 100 * $part / $whole : 0, 1) . ' %';
    }

    /**
     * The length of a bar, in percent of the longest one.
     *
     * @param int $bytes The value.
     * @param int $largest The largest value in the table.
     * @return int
     */
    private static function bar(int $bytes, int $largest): int {
        return $largest > 0 ? max(1, (int) round(100 * $bytes / $largest)) : 0;
    }

    /**
     * A whole number with the thousands separator of the current language.
     *
     * @param int $number The number.
     * @return string
     */
    private static function number(int $number): string {
        return number_format($number, 0, get_string('decsep', 'langconfig'), get_string('thousandssep', 'langconfig'));
    }
}
