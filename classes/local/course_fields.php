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

namespace local_xertify\local;

/**
 * Adds Moodle course custom fields to the certificate dynamic data.
 *
 * Course custom fields never replace a value that is already present
 * (automatic fields or learner profile fields), so existing integrations
 * behave exactly as before. Course dynamic data, applied afterwards by the
 * issuer, still overrides everything.
 *
 * @package    local_xertify
 * @copyright  2026 Xertify
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class course_fields {
    /** @var array<int, string> Spanish month names. */
    private const MONTHS = [
        1 => 'enero',
        2 => 'febrero',
        3 => 'marzo',
        4 => 'abril',
        5 => 'mayo',
        6 => 'junio',
        7 => 'julio',
        8 => 'agosto',
        9 => 'septiembre',
        10 => 'octubre',
        11 => 'noviembre',
        12 => 'diciembre',
    ];

    /**
     * Merge course custom field values into dynamic data without replacing existing keys.
     *
     * Each field is added as "<shortname>" (only when that key is free) and as
     * "course_<shortname>" (only when that key is free).
     *
     * @param array $data Dynamic data built so far.
     * @param array $fields Course custom fields as shortname => plain text value.
     * @return array
     */
    public static function merge(array $data, array $fields): array {
        foreach ($fields as $shortname => $value) {
            $shortname = (string)$shortname;
            $value = (string)$value;
            if ($value === '' || !preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $shortname)) {
                continue;
            }
            if (!array_key_exists($shortname, $data)) {
                $data[$shortname] = $value;
            }
            if (!array_key_exists('course_' . $shortname, $data)) {
                $data['course_' . $shortname] = $value;
            }
        }
        return $data;
    }

    /**
     * Choose the learner start timestamp: the enrolment date, never later than completion.
     *
     * @param int $enrolment Enrolment start, 0 if unknown.
     * @param int $completion Course completion time.
     * @return int
     */
    public static function pick_start(int $enrolment, int $completion): int {
        if ($enrolment <= 0 || $enrolment > $completion) {
            return $completion;
        }
        return $enrolment;
    }

    /**
     * Format a date as "3 de noviembre de 2026".
     *
     * @param int $day Day of month.
     * @param int $month Month number (1-12).
     * @param int $year Four-digit year.
     * @return string
     */
    public static function spanish_date(int $day, int $month, int $year): string {
        $monthname = self::MONTHS[$month] ?? (string)$month;
        return $day . ' de ' . $monthname . ' de ' . $year;
    }
}
