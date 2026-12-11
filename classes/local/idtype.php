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
 * Maps a learner's profile document type to a Xertify document type ID.
 *
 * Only known values are translated. Any other value keeps the course
 * document type, so free text or a document number typed by mistake
 * never reaches Xertify as a document type.
 *
 * @package    local_xertify
 * @copyright  2026 Xertify
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class idtype {
    /** @var array<string, string> Normalized profile value => Xertify document type ID. */
    private const ALIASES = [
        // Cédula de ciudadanía.
        '1' => '1',
        'cc' => '1',
        'cedula' => '1',
        'cedula de ciudadania' => '1',
        // Pasaporte.
        '2' => '2',
        'pp' => '2',
        'pa' => '2',
        'pas' => '2',
        'pasaporte' => '2',
        'passport' => '2',
        // Cédula de extranjería.
        '3' => '3',
        'ce' => '3',
        'cedula de extranjeria' => '3',
        // Tarjeta de identidad.
        '555' => '555',
        'ti' => '555',
        'tarjeta de identidad' => '555',
        // Registro civil.
        '556' => '556',
        'rc' => '556',
        'registro civil' => '556',
        // Permiso por protección temporal.
        '564' => '564',
        'ppt' => '564',
        'permiso por proteccion temporal' => '564',
        // Permiso especial de permanencia.
        '565' => '565',
        'pep' => '565',
        'permiso especial de permanencia' => '565',
    ];

    /**
     * Translate a profile document type to a Xertify document type ID.
     *
     * @param string $value Profile value, for example "CC", "C.C.", "Pasaporte" or "TI".
     * @param string $fallback Document type to keep when the value is not recognized.
     * @return string
     */
    public static function normalize(string $value, string $fallback): string {
        $key = self::normalize_key($value);
        return self::ALIASES[$key] ?? $fallback;
    }

    /**
     * Lowercase, remove accents and dots, and collapse spaces.
     *
     * @param string $value Raw value.
     * @return string
     */
    private static function normalize_key(string $value): string {
        $key = mb_strtolower(trim($value), 'UTF-8');
        $key = strtr($key, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u']);
        $key = str_replace('.', '', $key);
        $key = preg_replace('/\s+/u', ' ', $key);
        return trim((string)$key);
    }
}
