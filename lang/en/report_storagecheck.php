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

/**
 * Strings for the storage check, English.
 *
 * @package    report_storagecheck
 * @copyright  2026 BlitzImage <https://blitzimage.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['area_other'] = 'All other areas';
$string['areas_heading'] = 'By area';
$string['areas_note'] = 'A file that is used in several places counts at each of them here.';
$string['col_area'] = 'Area';
$string['col_course'] = 'Course';
$string['col_file'] = 'File';
$string['col_files'] = 'Files';
$string['col_images'] = 'Of that, images';
$string['col_share'] = 'Share';
$string['col_size'] = 'Size';
$string['col_type'] = 'File type';
$string['col_uses'] = 'Places';
$string['collect_done'] = 'The numbers are up to date.';
$string['collect_first'] = 'Calculate now';
$string['collect_now'] = 'Recalculate now';
$string['collected'] = 'As of {$a->time}. Calculated in {$a->seconds} s.';
$string['course_deleted'] = 'Course {$a} (no longer exists)';
$string['courses_heading'] = 'Largest courses';
$string['courses_note'] = 'Files of each course and its activities. A file that is used in two courses counts in both.';
$string['documentation'] = 'What this report shows and what it does not do:';
$string['estimate_basis'] = 'Measured on {$a->time} with {$a->measured} of {$a->files} large images, shrunk to at most {$a->maxedge} px on the longer edge at quality 82. Each image keeps its file type.';
$string['estimate_exact'] = 'All large images were measured, so this is not a projection. It is {$a->share} of the large images and {$a->total} of all storage.';
$string['estimate_failed'] = 'Images the browser could not read: {$a}. They count as unchanged.';
$string['estimate_heading'] = 'What images could save';
$string['estimate_incomplete'] = 'The last measurement stopped after {$a->measured} of {$a->total} images. Measure again to get a result.';
$string['estimate_intro'] = '{$a->size} are in {$a->files} large images: JPEG, PNG and WebP from 200 KB, outside of work handed in for assignments, workshops and quizzes, private files, backups and packages. How much of that can go is measured, not guessed. Your browser shrinks a sample of these images and the result is projected onto all of them. The images stay in your browser, and nothing on the server is changed.';
$string['estimate_none'] = 'There are no large images outside of submissions and private files, so there is nothing to measure.';
$string['estimate_range'] = 'Between {$a->low} and {$a->high}. That is {$a->share} of the large images and {$a->total} of all storage.';
$string['estimate_saved'] = 'About {$a} less';
$string['estimate_saved_exact'] = '{$a} less';
$string['estimate_webp'] = 'Stored as WebP instead: about {$a->saved} less ({$a->low} to {$a->high}).';
$string['estimate_webp_exact'] = 'Stored as WebP instead: {$a->saved} less.';
$string['footer_readonly'] = 'This report reads the list of files in the database. For a measurement, your browser also loads the images of the sample from this site. No file is changed and nothing is sent to other servers.';
$string['images_heading'] = 'Largest images';
$string['images_note'] = 'Each image once, with one of the places that use it.';
$string['maxedge'] = 'Longest edge';
$string['measure'] = 'Measure a sample';
$string['measure_again'] = 'Measure again';
$string['measure_blocked'] = 'This browser hides the real content of images from web pages, as a protection against tracking. A measurement would give wrong numbers. Switch that protection off for this site, or use another browser.';
$string['measure_busy'] = 'Another measurement is being started right now. Try again in a moment.';
$string['measure_failed'] = 'The measurement could not be completed. Reload the page and try again.';
$string['measure_unsupported'] = 'This browser cannot shrink images. Use a current version of Chrome, Edge, Firefox or Safari.';
$string['measuring'] = 'Measuring image {$a->done} of {$a->total}';
$string['nosnapshot'] = 'There are no numbers yet. The storage check calculates them every night. You can also calculate them now.';
$string['outside'] = 'Outside of courses';
$string['outside_category'] = 'Course categories';
$string['outside_other'] = 'Other places';
$string['outside_system'] = 'Site-wide';
$string['outside_user'] = 'User areas (private files, drafts, profiles)';
$string['part_images'] = 'Images';
$string['part_imagesleft'] = 'Images that remain';
$string['part_other'] = 'Everything else';
$string['part_saved'] = 'Could be saved';
$string['pluginname'] = 'Storage check';
$string['privacy:metadata'] = 'The storage check stores sums and file identifiers only. It does not store personal data.';
$string['samplesize'] = 'Images in the sample';
$string['show_all'] = 'Show all {$a}';
$string['show_fewer'] = 'Show fewer';
$string['summary_images'] = 'Of that, images';
$string['summary_missing'] = 'Not included: temporary folders and caches in the Moodle data directory.';
$string['summary_shared'] = 'Saved by sharing';
$string['summary_shared_note'] = 'Moodle stores identical files once.';
$string['summary_total'] = 'Storage in use';
$string['summary_total_note'] = '{$a} different files. Each one counts once, however often it is used.';
$string['task_collect'] = 'Take a storage snapshot';
$string['type_archive'] = 'Archives';
$string['type_audio'] = 'Audio';
$string['type_backup'] = 'Course backups';
$string['type_h5p'] = 'H5P packages';
$string['type_image'] = 'Images';
$string['type_office'] = 'Office documents';
$string['type_other'] = 'Other files';
$string['type_pdf'] = 'PDF';
$string['type_video'] = 'Videos';
$string['types_heading'] = 'By file type';
$string['types_note'] = 'Each file counts once, however often it is used.';
