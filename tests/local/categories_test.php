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

#[\PHPUnit\Framework\Attributes\CoversClass(categories::class)]
/**
 * Tests for the mapping from a file's type to a storage category.
 *
 * @package    report_storagecheck
 * @category   test
 * @copyright  2026 BlitzImage <https://blitzimage.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_storagecheck\local\categories
 */
final class categories_test extends \basic_testcase {
    /**
     * Known types land in their category, everything else in "other".
     *
     * @dataProvider mimetype_provider
     * @param string|null $mimetype The type stored with the file.
     * @param string $expected The category it belongs to.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('mimetype_provider')]
    public function test_from_mimetype(?string $mimetype, string $expected): void {
        $this->assertSame($expected, categories::from_mimetype($mimetype));
    }

    /**
     * File types and the category each one belongs to.
     *
     * @return array[]
     */
    public static function mimetype_provider(): array {
        return [
            'jpeg' => ['image/jpeg', categories::IMAGE],
            'svg' => ['image/svg+xml', categories::IMAGE],
            'mp4' => ['video/mp4', categories::VIDEO],
            'mp3' => ['audio/mp3', categories::AUDIO],
            'pdf' => ['application/pdf', categories::PDF],
            'course backup' => ['application/vnd.moodle.backup', categories::BACKUP],
            'h5p package' => ['application/zip.h5p', categories::H5P],
            'zip' => ['application/zip', categories::ARCHIVE],
            'gzip' => ['application/g-zip', categories::ARCHIVE],
            'word' => ['application/msword', categories::OFFICE],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', categories::OFFICE],
            'odt' => ['application/vnd.oasis.opendocument.text', categories::OFFICE],
            'powerpoint' => ['application/vnd.ms-powerpoint', categories::OFFICE],
            'plain text' => ['text/plain', categories::OTHER],
            'unknown' => ['document/unknown', categories::OTHER],
            'missing' => [null, categories::OTHER],
        ];
    }

    /**
     * Every category has a name in the language pack.
     */
    public function test_every_category_has_a_name(): void {
        $this->assertSame(
            [
                categories::IMAGE, categories::VIDEO, categories::AUDIO, categories::PDF, categories::BACKUP,
                categories::H5P, categories::ARCHIVE, categories::OFFICE, categories::OTHER,
            ],
            categories::all()
        );
        foreach (categories::all() as $category) {
            $this->assertTrue(get_string_manager()->string_exists('type_' . $category, 'report_storagecheck'), $category);
        }
    }
}
