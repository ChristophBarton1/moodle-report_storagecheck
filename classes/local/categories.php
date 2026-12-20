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
 * Sorts files into the categories the report shows.
 *
 * @package    report_storagecheck
 * @copyright  2026 BlitzImage <https://blitzimage.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class categories {
    /** @var string Images of any kind. */
    public const IMAGE = 'image';
    /** @var string Videos. */
    public const VIDEO = 'video';
    /** @var string Audio. */
    public const AUDIO = 'audio';
    /** @var string PDF documents. */
    public const PDF = 'pdf';
    /** @var string Moodle course and activity backups. */
    public const BACKUP = 'backup';
    /** @var string H5P packages. */
    public const H5P = 'h5p';
    /** @var string Archives, which includes SCORM packages. */
    public const ARCHIVE = 'archive';
    /** @var string Text, spreadsheet and presentation documents. */
    public const OFFICE = 'office';
    /** @var string Everything else. */
    public const OTHER = 'other';

    /** @var string[] Types that are archives. */
    private const ARCHIVES = [
        'application/zip',
        'application/g-zip',
        'application/gzip',
        'application/x-gzip',
        'application/x-tar',
        'application/x-bzip2',
        'application/x-7z-compressed',
        'application/x-rar-compressed',
    ];

    /** @var string[] How the types of office documents begin. */
    private const OFFICE_PREFIXES = [
        'application/msword',
        'application/vnd.ms-word',
        'application/vnd.ms-excel',
        'application/vnd.ms-powerpoint',
        'application/vnd.openxmlformats-officedocument',
        'application/vnd.oasis.opendocument',
        'application/rtf',
        'text/rtf',
    ];

    /**
     * All categories, in a fixed order.
     *
     * @return string[]
     */
    public static function all(): array {
        return [
            self::IMAGE, self::VIDEO, self::AUDIO, self::PDF, self::BACKUP,
            self::H5P, self::ARCHIVE, self::OFFICE, self::OTHER,
        ];
    }

    /**
     * The category a file of the given type belongs to.
     *
     * @param string|null $mimetype The type Moodle stored with the file.
     * @return string One of the category constants.
     */
    public static function from_mimetype(?string $mimetype): string {
        $type = strtolower((string) $mimetype);
        foreach ([self::IMAGE, self::VIDEO, self::AUDIO] as $media) {
            if (str_starts_with($type, $media . '/')) {
                return $media;
            }
        }
        if ($type === 'application/pdf') {
            return self::PDF;
        }
        if ($type === 'application/vnd.moodle.backup') {
            return self::BACKUP;
        }
        if ($type === 'application/zip.h5p') {
            return self::H5P;
        }
        if (in_array($type, self::ARCHIVES, true)) {
            return self::ARCHIVE;
        }
        foreach (self::OFFICE_PREFIXES as $prefix) {
            if (str_starts_with($type, $prefix)) {
                return self::OFFICE;
            }
        }
        return self::OTHER;
    }
}
