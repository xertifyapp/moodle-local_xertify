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

use local_xertify\local\course_fields;

/**
 * Course custom fields in the certificate dynamic data.
 *
 * @package    local_xertify
 * @copyright  2026 Xertify
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_xertify\local\course_fields
 */
final class course_fields_test extends \basic_testcase {
    /**
     * New keys are added with and without the course_ prefix.
     */
    public function test_new_fields_are_added(): void {
        $result = course_fields::merge(['curso' => 'Moodle name'], ['intensidad' => '40']);
        $this->assertSame('40', $result['intensidad']);
        $this->assertSame('40', $result['course_intensidad']);
        $this->assertSame('Moodle name', $result['curso']);
    }

    /**
     * Automatic and learner profile values are never replaced.
     */
    public function test_existing_values_are_kept(): void {
        $data = ['curso' => 'Moodle name', 'dia' => '11', 'documento' => '123'];
        $result = course_fields::merge($data, ['curso' => 'Other', 'dia' => '1', 'documento' => '999']);
        $this->assertSame('Moodle name', $result['curso']);
        $this->assertSame('11', $result['dia']);
        $this->assertSame('123', $result['documento']);
        $this->assertSame('Other', $result['course_curso']);
        $this->assertSame('1', $result['course_dia']);
    }

    /**
     * Empty values and invalid short names are ignored.
     */
    public function test_empty_and_invalid_are_ignored(): void {
        $result = course_fields::merge([], ['vacio' => '', '1bad' => 'x', 'bad-name' => 'x', 'ok_1' => 'y']);
        $this->assertSame(['ok_1' => 'y', 'course_ok_1' => 'y'], $result);
    }

    /**
     * The start is the enrolment date, never later than completion.
     */
    public function test_pick_start(): void {
        $this->assertSame(100, course_fields::pick_start(100, 500));
        $this->assertSame(500, course_fields::pick_start(0, 500));
        $this->assertSame(500, course_fields::pick_start(900, 500));
    }

    /**
     * Dates are written in Spanish without leading zeros.
     */
    public function test_spanish_date(): void {
        $this->assertSame('3 de noviembre de 2026', course_fields::spanish_date(3, 11, 2026));
        $this->assertSame('28 de enero de 2027', course_fields::spanish_date(28, 1, 2027));
    }
}
