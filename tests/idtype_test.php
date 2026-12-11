<?php
// This file is part of Moodle - http://moodle.org/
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

namespace local_xertify;

use local_xertify\local\idtype;

/**
 * Profile document type translation to Xertify document type IDs.
 *
 * @package    local_xertify
 * @copyright  2026 Xertify
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_xertify\local\idtype
 */
final class idtype_test extends \basic_testcase {
    /**
     * Known values are translated regardless of case, accents, dots and spaces.
     *
     * @dataProvider known_provider
     * @param string $value Profile value.
     * @param string $expected Xertify document type ID.
     */
    public function test_known_values(string $value, string $expected): void {
        $this->assertSame($expected, idtype::normalize($value, '99'));
    }

    /**
     * Known profile values.
     *
     * @return array
     */
    public static function known_provider(): array {
        return [
            'cc' => ['CC', '1'],
            'c.c.' => ['C.C.', '1'],
            'cedula accents' => ['Cédula de Ciudadanía', '1'],
            'cedula upper accents' => ['CÉDULA DE CIUDADANÍA', '1'],
            'one' => ['1', '1'],
            'pp' => ['PP', '2'],
            'pasaporte' => ['Pasaporte', '2'],
            'passport' => [' passport ', '2'],
            'two' => ['2', '2'],
            'ce' => ['CE', '3'],
            'c.e.' => ['c.e.', '3'],
            'cedula extranjeria' => ['Cédula de  extranjería', '3'],
            'ti' => ['TI', '555'],
            't.i.' => ['T.I.', '555'],
            'tarjeta' => ['Tarjeta de Identidad', '555'],
            'rc' => ['RC', '556'],
            'ppt' => ['PPT', '564'],
            'pep' => ['PEP', '565'],
        ];
    }

    /**
     * Unknown values, including document numbers typed in the wrong field, keep the course type.
     *
     * @dataProvider unknown_provider
     * @param string $value Profile value.
     */
    public function test_unknown_values_keep_fallback(string $value): void {
        $this->assertSame('1', idtype::normalize($value, '1'));
    }

    /**
     * Unknown profile values.
     *
     * @return array
     */
    public static function unknown_provider(): array {
        return [
            'document number' => ['6200187'],
            'letter' => ['p'],
            'empty' => [''],
            'nit' => ['NIT'],
            'other' => ['Licencia de conducción'],
        ];
    }
}
