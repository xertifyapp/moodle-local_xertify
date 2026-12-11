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

use local_xertify\api\client;

/**
 * Certificate issuing service for Xertify.
 *
 * @package    local_xertify
 * @copyright  2026 Xertify
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class issuer {
    /**
     * Issue a certificate for a completed course.
     *
     * @param int $courseid Moodle course ID.
     * @param int $userid Moodle user ID.
     * @param int $eventtime Event timestamp.
     * @return void
     */
    public static function issue_for_course_completion(int $courseid, int $userid, int $eventtime): void {
        global $DB;

        $courseconfig = config::get_course_config($courseid);
        if (!$courseconfig || empty($courseconfig->enabled)) {
            return;
        }

        if ($courseconfig->emitrule !== 'course_completed') {
            return;
        }

        if (empty($courseconfig->templateid) || empty($courseconfig->groupid)) {
            self::record_attempt($courseid, $userid, 'failed', '', 0, get_string('missingconfig', 'local_xertify'));
            return;
        }

        $existing = $DB->get_record('local_xertify_issue', ['courseid' => $courseid, 'userid' => $userid]);
        if ($existing && in_array($existing->status, ['issued', 'pending', 'dryrun'], true)) {
            return;
        }

        $course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);
        $user = $DB->get_record('user', ['id' => $userid], '*', MUST_EXIST);
        $participant = self::build_participant($courseconfig, $course, $user, $eventtime);
        $payload = [
            'runNow' => true,
            'participants' => [$participant],
        ];

        $requesthash = hash('sha256', json_encode($payload));

        if (config::is_dry_run()) {
            self::record_attempt($courseid, $userid, 'dryrun', $requesthash, 0, json_encode($payload));
            return;
        }

        $apiurl = config::get_api_url();
        $token = config::get_api_token($courseconfig);
        if ($apiurl === '' || $token === '') {
            self::record_attempt($courseid, $userid, 'failed', $requesthash, 0, get_string('missingconfig', 'local_xertify'));
            return;
        }

        $client = new client($apiurl, $token);
        $response = $client->issue($payload);
        $metadata = self::extract_response_metadata($response['body']);

        self::record_attempt(
            $courseid,
            $userid,
            $response['ok'] ? 'issued' : 'failed',
            $requesthash,
            $response['code'],
            $metadata['body'],
            $metadata['generationid'],
            $metadata['certificatecode'],
            $metadata['certificateurl']
        );
    }

    /**
     * Build a Xertify participant payload.
     *
     * @param \stdClass $courseconfig Xertify course configuration.
     * @param \stdClass $course Moodle course record.
     * @param \stdClass $user Moodle user record.
     * @param int $eventtime Event timestamp.
     * @return array
     */
    private static function build_participant(\stdClass $courseconfig, \stdClass $course, \stdClass $user, int $eventtime): array {
        $profilefields = self::get_profile_fields($user);
        $idnumber = trim((string)($user->idnumber ?? ''));
        if ($idnumber === '' && !empty($profilefields['document'])) {
            $idnumber = (string)$profilefields['document'];
        }
        if ($idnumber === '' && !empty($profilefields['documento'])) {
            $idnumber = (string)$profilefields['documento'];
        }
        if ($idnumber === '' && !empty($profilefields['idnum'])) {
            $idnumber = (string)$profilefields['idnum'];
        }
        if ($idnumber === '' && !empty($profilefields['numdoc'])) {
            $idnumber = (string)$profilefields['numdoc'];
        }
        if ($idnumber === '') {
            $idnumber = (string)$user->id;
        }

        $idtype = !empty($courseconfig->idtype) ? $courseconfig->idtype : config::get_default_idtype();
        if (!empty($profilefields['idtype'])) {
            $idtype = self::normalize_idtype($profilefields['idtype'], $idtype);
        }

        return [
            'automatic' => true,
            'profile' => 'p',
            'branchId' => '',
            'groupId' => $courseconfig->groupid,
            'templateId' => $courseconfig->templateid,
            'universalKey' => self::build_universal_key($course, $user, $eventtime),
            'notifications' => [
                'sms' => !empty($courseconfig->notification_sms) ? 1 : 0,
                'email' => !empty($courseconfig->notification_email) ? 1 : 0,
                'whatsapp' => !empty($courseconfig->notification_whatsapp) ? 1 : 0,
            ],
            'idtype' => $idtype,
            'idnum' => $idnumber,
            'email' => \core_text::strtolower(trim((string)$user->email)),
            'firstname' => trim((string)$user->firstname),
            'lastname' => trim((string)$user->lastname),
            'phone' => trim((string)($user->phone1 ?: $user->phone2)),
            'comments' => 'Moodle course completion user ' . $user->id . ' course ' . $course->id,
            'dynamicData' => self::build_dynamic_data($courseconfig, $course, $user, $eventtime, $profilefields),
        ];
    }

    /**
     * Build dynamic data for the certificate template.
     *
     * @param \stdClass $courseconfig Xertify course configuration.
     * @param \stdClass $course Moodle course record.
     * @param \stdClass $user Moodle user record.
     * @param int $eventtime Event timestamp.
     * @param array $profilefields Custom user profile fields.
     * @return array
     */
    private static function build_dynamic_data(
        \stdClass $courseconfig,
        \stdClass $course,
        \stdClass $user,
        int $eventtime,
        array $profilefields
    ): array {
        $monthnames = [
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

        $data = [
            'curso' => $course->fullname,
            'dia' => userdate($eventtime, '%d'),
            'mes' => $monthnames[(int)userdate($eventtime, '%m')] ?? userdate($eventtime, '%B'),
            'anio' => userdate($eventtime, '%Y'),
            'moodleCourseId' => (string)$course->id,
            'moodleCourseShortname' => $course->shortname,
            'moodleUserId' => (string)$user->id,
            'studentFullname' => fullname($user),
            'studentEmail' => $user->email,
            'completionDate' => userdate($eventtime, get_string('strftimedatefullshort')),
            'completionTimestamp' => (string)$eventtime,
            'fechainicio' => self::spanish_date(self::get_learner_start($course, $user, $eventtime)),
            'fechafin' => self::spanish_date($eventtime),
        ];

        foreach ($profilefields as $key => $value) {
            if ($value !== '') {
                $data[$key] = $value;
                $data['profile_' . $key] = $value;
            }
        }

        $data = course_fields::merge($data, self::get_course_custom_fields($course));

        foreach (self::parse_course_dynamic_data((string)($courseconfig->dynamicdata ?? '')) as $key => $value) {
            $data[$key] = $value;
        }

        return $data;
    }

    /**
     * Parse course-level dynamic data from key=value lines.
     *
     * @param string $rawdata Raw key-value text.
     * @return array
     */
    private static function parse_course_dynamic_data(string $rawdata): array {
        $data = [];
        foreach (preg_split('/\r\n|\r|\n/', $rawdata) as $line) {
            $line = trim($line);
            if ($line === '' || strpos($line, '#') === 0 || strpos($line, '=') === false) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            if (!preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $key)) {
                continue;
            }

            $data[$key] = self::clean_profile_value($value);
        }

        return $data;
    }

    /**
     * Normalize Moodle profile document type values to Xertify IDs.
     *
     * @param string $value Source document type value.
     * @param string $fallback Fallback document type.
     * @return string
     */
    private static function normalize_idtype(string $value, string $fallback): string {
        return idtype::normalize($value, $fallback);
    }

    /**
     * Build an idempotency key for Xertify.
     *
     * @param \stdClass $course Moodle course record.
     * @param \stdClass $user Moodle user record.
     * @param int $eventtime Event timestamp.
     * @return string
     */
    private static function build_universal_key(\stdClass $course, \stdClass $user, int $eventtime): string {
        return sprintf('MOODLE.%s.%s.%s', $course->id, $user->id, $eventtime);
    }

    /**
     * Load custom profile fields for a Moodle user.
     *
     * @param \stdClass $user Moodle user record.
     * @return array
     */
    private static function get_profile_fields(\stdClass $user): array {
        global $CFG;
        require_once($CFG->dirroot . '/user/profile/lib.php');

        profile_load_data($user);
        $fields = [];
        foreach ((array)$user as $key => $value) {
            if (strpos($key, 'profile_field_') === 0 && is_scalar($value)) {
                $fields[substr($key, 14)] = self::clean_profile_value((string)$value);
            }
        }
        return $fields;
    }

    /**
     * Format a timestamp as "3 de noviembre de 2026" in the site's time zone.
     *
     * @param int $timestamp Unix timestamp.
     * @return string
     */
    private static function spanish_date(int $timestamp): string {
        return course_fields::spanish_date(
            (int)userdate($timestamp, '%d'),
            (int)userdate($timestamp, '%m'),
            (int)userdate($timestamp, '%Y')
        );
    }

    /**
     * When the learner started the course: the earliest enrolment in the course.
     *
     * Uses the enrolment start date when set, otherwise the date the enrolment was created.
     *
     * @param \stdClass $course Moodle course record.
     * @param \stdClass $user Moodle user record.
     * @param int $eventtime Course completion time.
     * @return int
     */
    private static function get_learner_start(\stdClass $course, \stdClass $user, int $eventtime): int {
        global $DB;

        $enrolment = 0;
        try {
            $enrolment = (int)$DB->get_field_sql(
                'SELECT MIN(CASE WHEN ue.timestart > 0 THEN ue.timestart ELSE ue.timecreated END)
                   FROM {user_enrolments} ue
                   JOIN {enrol} e ON e.id = ue.enrolid
                  WHERE ue.userid = :userid AND e.courseid = :courseid',
                ['userid' => $user->id, 'courseid' => $course->id]
            );
        } catch (\Throwable $e) {
            debugging('local_xertify: learner start date could not be read: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }

        return course_fields::pick_start($enrolment, $eventtime);
    }

    /**
     * Load the course custom fields (Site administration > Courses > Course custom fields).
     *
     * Date fields are sent as "3 de noviembre de 2026"; other fields as plain text.
     * Any failure is ignored so that issuing never depends on custom fields.
     *
     * @param \stdClass $course Moodle course record.
     * @return array shortname => plain text value
     */
    private static function get_course_custom_fields(\stdClass $course): array {
        $fields = [];
        try {
            $handler = \core_course\customfield\course_handler::create();
            foreach ($handler->get_instance_data((int)$course->id, true) as $instance) {
                $field = $instance->get_field();
                $shortname = (string)$field->get('shortname');
                $value = $instance->get_value();
                if ($shortname === '' || $value === null || $value === '') {
                    continue;
                }

                if ((string)$field->get('type') === 'date') {
                    $timestamp = (int)$value;
                    if ($timestamp <= 0) {
                        continue;
                    }
                    $text = course_fields::spanish_date(
                        (int)userdate($timestamp, '%d'),
                        (int)userdate($timestamp, '%m'),
                        (int)userdate($timestamp, '%Y')
                    );
                } else {
                    $text = self::clean_profile_value((string)$instance->export_value());
                }

                if ($text !== '') {
                    $fields[$shortname] = $text;
                }
            }
        } catch (\Throwable $e) {
            debugging('local_xertify: course custom fields could not be read: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return [];
        }
        return $fields;
    }

    /**
     * Convert profile field content into plain text.
     *
     * @param string $value Raw profile field value.
     * @return string
     */
    private static function clean_profile_value(string $value): string {
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = strip_tags($value);
        return trim(preg_replace('/\s+/', ' ', $value));
    }

    /**
     * Extract certificate metadata and remove PDF Base64 from an API response.
     *
     * @param string $responsebody Raw Xertify API response.
     * @return array
     */
    private static function extract_response_metadata(string $responsebody): array {
        $result = [
            'body' => $responsebody,
            'generationid' => null,
            'certificatecode' => null,
            'certificateurl' => null,
        ];

        $decoded = json_decode($responsebody, true);
        if (!is_array($decoded)) {
            return $result;
        }

        if (!empty($decoded['id']) && is_scalar($decoded['id'])) {
            $result['generationid'] = substr((string)$decoded['id'], 0, 64);
        }

        if (!empty($decoded['certificates']) && is_array($decoded['certificates'])) {
            $first = reset($decoded['certificates']);

            if (is_array($first)) {
                if (!empty($first['codeCertificate'])) {
                    $result['certificatecode'] = substr(
                        (string)$first['codeCertificate'],
                        0,
                        64
                    );
                }

                if (!empty($first['certificateUrl'])) {
                    $result['certificateurl'] = (string)$first['certificateUrl'];
                }
            }

            // Never persist the certificate PDF Base64 in Moodle.
            foreach ($decoded['certificates'] as &$certificate) {
                if (is_array($certificate)) {
                    unset($certificate['file']);
                }
            }
            unset($certificate);
        }

        $sanitized = json_encode(
            $decoded,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );

        if ($sanitized !== false) {
            $result['body'] = $sanitized;
        }

        return $result;
    }

    /**
     * Store or update a local issuing attempt.
     *
     * @param int $courseid Moodle course ID.
     * @param int $userid Moodle user ID.
     * @param string $status Attempt status.
     * @param string $requesthash Request hash.
     * @param int $responsecode HTTP response code.
     * @param string $responsebody API response body.
     * @param string|null $generationid Xertify generation identifier.
     * @param string|null $certificatecode Xertify certificate code.
     * @param string|null $certificateurl Xertify certificate verification URL.
     * @return void
     */
    private static function record_attempt(
        int $courseid,
        int $userid,
        string $status,
        string $requesthash,
        int $responsecode,
        string $responsebody,
        ?string $generationid = null,
        ?string $certificatecode = null,
        ?string $certificateurl = null
    ): void {
        global $DB;

        $now = time();
        $record = $DB->get_record('local_xertify_issue', ['courseid' => $courseid, 'userid' => $userid]);
        if ($record) {
            $record->status = $status;
            $record->requesthash = $requesthash;
            $record->responsecode = $responsecode ?: null;
            $record->responsebody = $responsebody;
            $record->generationid = $generationid;
            $record->certificatecode = $certificatecode;
            $record->certificateurl = $certificateurl;
            $record->timemodified = $now;
            $DB->update_record('local_xertify_issue', $record);
            return;
        }

        $record = (object)[
            'courseid' => $courseid,
            'userid' => $userid,
            'status' => $status,
            'requesthash' => $requesthash,
            'responsecode' => $responsecode ?: null,
            'responsebody' => $responsebody,
            'generationid' => $generationid,
            'certificatecode' => $certificatecode,
            'certificateurl' => $certificateurl,
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        $DB->insert_record('local_xertify_issue', $record);
    }
}
