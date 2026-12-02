<?php

namespace ElanEv\UsageStats\Profiles;

use DBManager;
use ElanEv\UsageStats\DepthCalculator;
use ElanEv\UsageStats\StatsRepository;

/**
 * Steckbrief Dateien, criteria as agreed in docs/messkriterien.md.
 */
class FilesProfile extends ToolProfile
{
    /** Known link targets, grouped as services: label => domain patterns. */
    private const SERVICES = [
        'Videoplattformen'   => ['youtube.com', 'youtu.be', 'vimeo.com', 'opencast', 'video'],
        'Videokonferenz'     => ['zoom.us', 'bigbluebutton', 'bbb', 'webex', 'teams.microsoft', 'jitsi'],
        'Cloud-Speicher'     => ['cloud', 'dropbox.com', 'sciebo', 'nextcloud', 'drive.google', 'onedrive', 'sharepoint'],
        'Bibliothek/Verlage' => ['ub.', 'bibliothek', 'library', 'springer', 'elsevier', 'wiley', 'jstor', 'doi.org', 'beck-online', 'ebook'],
    ];

    /** Colour per file kind and whether its label needs white text. */
    private const KIND_COLORS = [
        'documents' => ['#c8dbf3', false], 'slides' => ['#8ab3e6', false], 'sheets' => ['#3f80cf', true],
        'image' => ['#e6c79c', false], 'video' => ['#1b4d93', true], 'audio' => ['#2a7f66', true],
        'archives' => ['#d3d9e2', false], 'other' => ['#eef1f5', false],
    ];

    public function getKey(): string
    {
        return 'files';
    }

    public function getData(): array
    {
        $sum = $this->stageSummary();
        $students = $this->calc->getStudents();
        $active_ids = array_keys(array_filter($sum['stages'], fn($s) => $s !== 'none'));
        $db = DBManager::get();
        $p = self::ids($active_ids);

        $base = "FROM `file_refs` AS fr
                 JOIN `folders` AS fo ON fo.`id` = fr.`folder_id`
                 JOIN `files` AS f ON f.`id` = fr.`file_id`
                 LEFT JOIN `seminar_user` AS su ON su.`Seminar_id` = fo.`range_id` AND su.`user_id` = fr.`user_id`
                 WHERE fo.`range_type` = 'course' AND fo.`range_id` IN (:ids)";
        $teacher = "su.`status` IN " . self::TEACHER_STATUS;
        $student = "su.`status` IN " . self::STUDENT_STATUS;

        $per_course = $db->fetchAll(
            "SELECT fo.`range_id` AS cid,
                    SUM({$teacher}) AS teacher_files, SUM({$student}) AS student_files,
                    SUM({$teacher} AND f.`filetype` = 'URLFile') AS links,
                    SUM(IF({$teacher} AND f.`filetype` <> 'URLFile', f.`size`, 0)) AS bytes
             {$base} GROUP BY fo.`range_id`",
            $p
        );
        $folders = $db->fetchAll(
            "SELECT `range_id` AS cid, `folder_type`, COUNT(*) AS n
             FROM `folders` WHERE `range_type` = 'course' AND `range_id` IN (:ids)
             GROUP BY `range_id`, `folder_type`",
            $p
        );
        $homework = $db->fetchPairs(
            "SELECT fo.`range_id`, COUNT(DISTINCT fr.`user_id`) {$base} AND fo.`folder_type` = 'HomeworkFolder' AND {$student}
             GROUP BY fo.`range_id`",
            $p
        );
        $other_uploaders = $db->fetchPairs(
            "SELECT fo.`range_id`, COUNT(DISTINCT fr.`user_id`) {$base}
               AND fo.`folder_type` NOT IN ('HomeworkFolder', 'CourseGroupFolder') AND {$student}
             GROUP BY fo.`range_id`",
            $p
        );
        $group_folders_used = (int) $db->fetchColumn(
            "SELECT COUNT(DISTINCT fo.`id`) {$base} AND fo.`folder_type` = 'CourseGroupFolder' AND {$student}",
            $p
        );
        $kinds = $db->fetchAll(
            "SELECT CASE
                        WHEN f.`mime_type` LIKE 'video/%' THEN 'video'
                        WHEN f.`mime_type` LIKE 'audio/%' THEN 'audio'
                        WHEN f.`mime_type` LIKE 'image/%' THEN 'image'
                        WHEN f.`mime_type` LIKE '%presentation%' OR f.`mime_type` LIKE '%powerpoint%' THEN 'slides'
                        WHEN f.`mime_type` LIKE '%spreadsheet%' OR f.`mime_type` LIKE '%excel%' OR f.`mime_type` LIKE '%csv%' THEN 'sheets'
                        WHEN f.`mime_type` IN ('application/pdf', 'application/msword', 'application/rtf', 'text/plain')
                             OR f.`mime_type` LIKE '%wordprocessing%' OR f.`mime_type` LIKE '%opendocument.text%' THEN 'documents'
                        WHEN f.`mime_type` LIKE '%zip%' OR f.`mime_type` LIKE '%rar%' OR f.`mime_type` LIKE '%7z%'
                             OR f.`mime_type` LIKE '%tar%' OR f.`mime_type` LIKE '%gzip%' THEN 'archives'
                        ELSE 'other'
                    END AS kind,
                    COUNT(*) AS n, COUNT(DISTINCT fo.`range_id`) AS courses
             {$base} AND {$teacher} AND f.`filetype` <> 'URLFile'
             GROUP BY kind",
            $p
        );
        $links = $db->fetchAll(
            "SELECT fo.`range_id` AS cid, f.`metadata` {$base} AND f.`filetype` = 'URLFile'",
            $p
        );
        [$start, $end] = $this->calc->getActivityWindow();
        $weeks = $db->fetchPairs(
            "SELECT fo.`range_id`, COUNT(DISTINCT FLOOR((fr.`mkdate` - :start) / 604800)) {$base}
               AND {$teacher} AND fr.`mkdate` BETWEEN :start AND :end
             GROUP BY fo.`range_id`",
            $p + [':start' => $start, ':end' => $end]
        );
        $terms = $db->fetchAll(
            "SELECT COALESCE(t.`name`, fr.`content_terms_of_use_id`, '') AS name, COUNT(*) AS n
             FROM `file_refs` AS fr
             JOIN `folders` AS fo ON fo.`id` = fr.`folder_id`
             JOIN `files` AS f ON f.`id` = fr.`file_id`
             " . self::teacherJoin('fo.`range_id`', 'fr.`user_id`') . "
             LEFT JOIN `content_terms_of_use_entries` AS t ON t.`id` = fr.`content_terms_of_use_id`
             WHERE fo.`range_type` = 'course' AND fo.`range_id` IN (:ids) AND f.`filetype` <> 'URLFile'
             GROUP BY name ORDER BY n DESC",
            $p
        );

        // offer: homework or group folders, structured storage
        $types_of = [];
        foreach ($folders as $row) {
            $types_of[$row['cid']][$row['folder_type']] = (int) $row['n'];
        }
        $provided_set = array_flip($sum['provided']);
        $bplus = $structured = $group_folders = $homework_courses = 0;
        foreach ($types_of as $id => $types) {
            $group_folders += $types['CourseGroupFolder'] ?? 0;
            if (!isset($provided_set[$id])) {
                continue;
            }
            if (!empty($types['HomeworkFolder']) || !empty($types['CourseGroupFolder'])) {
                $bplus++;
            }
            if (!empty($types['CourseTopicFolder']) || !empty($types['CourseDateFolder']) || !empty($types['TimedFolder'])) {
                $structured++;
            }
        }

        // uploads by students
        $homework_rate = $other_rate = [];
        foreach ($types_of as $id => $types) {
            if (!$this->eligible($id, $students)) {
                continue;
            }
            if (!empty($types['HomeworkFolder'])) {
                $homework_courses++;
                $homework_rate[] = ($homework[$id] ?? 0) / $students[$id];
            }
            if (isset($provided_set[$id])) {
                $other_rate[] = ($other_uploaders[$id] ?? 0) / $students[$id];
            }
        }

        $teacher_files = [];
        $totals = ['teacher' => 0, 'student' => 0, 'links' => 0, 'bytes' => 0];
        foreach ($per_course as $row) {
            if ($row['teacher_files'] > 0) {
                $teacher_files[] = (int) $row['teacher_files'] - (int) $row['links'];
            }
            $totals['teacher'] += (int) $row['teacher_files'] - (int) $row['links'];
            $totals['student'] += (int) $row['student_files'];
            $totals['links'] += (int) $row['links'];
            $totals['bytes'] += (int) $row['bytes'];
        }

        $kind_labels = [
            'documents' => _('Text-Dokumente'), 'slides' => _('Präsentationen'), 'sheets' => _('Tabellen'),
            'image' => _('Bilder'), 'video' => _('Video'), 'audio' => _('Audio'), 'archives' => _('Archive'), 'other' => _('Sonstige'),
        ];
        $kind_n = array_column($kinds, 'n', 'kind');
        $kind_courses = array_column($kinds, 'courses', 'kind');
        $kind_total = array_sum($kind_n);

        $semester_long = count(array_filter($weeks, fn($w) => $w >= 3));

        $head = $this->usageHead($sum, [
            'A'  => _('Der Reiter Dateien ist eingeschaltet.'),
            'B'  => _('Mindestens 1 Datei oder 1 Link von Lehrenden, in beliebigem Ordner (auch zeitgesteuert oder ausgeblendet, auch aus der Bibliothek).'),
            'Bplus' => _('Mindestens 1 Hausarbeits- oder Gruppenordner. Dass Studierende in normale Ordner hochladen dürfen, ist Standard und zählt nicht.'),
            'bplus_label' => _('mit Abgabe- oder Gruppenordnern'),
            'bplus_count' => $bplus,
            'C1' => _('Downloads > 0 oder mindestens 1 Datei von Studierenden.'),
            'notes' => ['C1' => _('„In der Breite“ und „intensiv“ entfallen: wie viele verschiedene Studierende herunterladen, speichert Stud.IP nicht.')],
        ]);

        return $head + [
            'intro'   => _('Dateien und Links in den Ordnern der Veranstaltung. Gemessen wird, was Lehrende bereitstellen, welche Art von Material und wie strukturiert, und ob Studierende selbst hochladen.'),
            'details' => [[
                'title' => _('Was lässt sich bei Dateien messen?'),
                'rows'  => [
                    ['name' => _('Downloads'), 'text' => _('Nur ein Gesamtzähler je Datei, ohne Person und Zeitpunkt; eigene Downloads und Hausarbeitsordner zählt er nicht. Er dient nur als Ja/Nein für „erreicht“.')],
                    ['name' => _('Uploads'), 'text' => _('Mit Person und Zeitpunkt gespeichert, also sauber messbar.')],
                    ['name' => _('Strukturierte Ablage'), 'text' => sprintf(_('Themen-, Sitzungs- oder zeitgesteuerte Ordner: %s der bereitgestellten'), self::percent($structured, count($sum['provided'])))],
                ],
            ]],
            'panels' => [
                [
                    'title' => _('Größe'),
                    'sub'   => _('Veranstaltungen nach Zahl der Dateien von Lehrenden'),
                    'how'   => _('Hochgeladene Dateien und Bibliothekseinträge, ohne Links. Die Klassengrenzen sind vorläufig.'),
                    'basis' => count($teacher_files),
                    'bars'  => self::classes($teacher_files, [
                        _('1–5') => [1, 6], _('6–20') => [6, 21], _('21–100') => [21, 101], _('über 100') => [101, PHP_INT_MAX],
                    ]),
                ],
                [
                    'title' => _('Abgabequote in Hausarbeitsordnern'),
                    'sub'   => _('Anteil der Studierenden mit mindestens einer Datei im Hausarbeitsordner'),
                    'how'   => _('Nur Veranstaltungen mit Hausarbeitsordner und mindestens 5 Studierenden.'),
                    'basis' => count($homework_rate),
                    'bars'  => self::classes($homework_rate, self::quarterClasses()),
                ],
                [
                    'title' => _('Uploads in sonstige Ordner'),
                    'sub'   => _('Anteil der Studierenden, die in normale Ordner hochgeladen haben'),
                    'how'   => _('Zeigt, ob Studierende die Ablage selbst nutzen, etwa für Referate oder Protokolle. Veranstaltungen mit bereitgestellten Dateien und mindestens 5 Studierenden.'),
                    'basis' => count($other_rate),
                    'bars'  => self::classes($other_rate, self::quarterClasses()),
                ],
                [
                    'title' => _('Link-Ziele'),
                    'sub'   => _('Links von Lehrenden nach Dienst'),
                    'how'   => _('Nur die Domain der Zieladresse wird ausgewertet, nie die ganze Adresse. Einzelne Domains erscheinen erst ab 5 Veranstaltungen, sonst unter „sonstige“.'),
                    'basis' => count($links),
                    'bars'  => $this->linkTargets($links),
                ],
                [
                    'title' => _('Nutzungsbedingungen'),
                    'sub'   => _('Dateien von Lehrenden nach gewählter Nutzungsbedingung'),
                    'how'   => _('Die Nutzungsbedingung wird beim Hochladen gewählt.'),
                    'basis' => array_sum(array_column($terms, 'n')),
                    'bars'  => array_map(fn($row) => ['label' => $row['name'] === '' ? _('ohne Angabe') : $row['name'], 'count' => (int) $row['n']], $terms),
                ],
                [
                    'title' => _('Aktive Wochen'),
                    'sub'   => _('Wochen mit neuen Dateien von Lehrenden'),
                    'how'   => _('Vorlesungszeit plus 4 Wochen. Kopierte Dateien tragen das Kopierdatum und landen meist in einer Woche.'),
                    'basis' => count($weeks),
                    'bars'  => self::classes(array_map('intval', array_values($weeks)), [
                        _('1 Woche') => [1, 2], _('2 Wochen') => [2, 3], _('3–5 Wochen') => [3, 6], _('6 und mehr') => [6, PHP_INT_MAX],
                    ]),
                ],
            ],
            'mix' => [
                'title' => _('Dateiarten'),
                'sub'   => _('Anteil der Dateien von Lehrenden je Art (ohne Links)'),
                'parts' => array_map(fn($key) => [
                    'key'   => $key,
                    'label' => $kind_labels[$key],
                    'share' => $kind_total ? ($kind_n[$key] ?? 0) / $kind_total : 0,
                    'color' => self::KIND_COLORS[$key][0],
                    'dark'  => self::KIND_COLORS[$key][1],
                ], array_keys($kind_labels)),
            ],
            'facts' => [
                [
                    'title' => _('Inhalt'),
                    'items' => [
                        ['label' => _('Dateien von Lehrenden / Studierenden'), 'value' => self::number($totals['teacher']) . ' / ' . self::number($totals['student']), 'def' => _('ohne Links')],
                        ['label' => _('Links'), 'value' => self::number($totals['links']), 'def' => _('Links von Lehrenden auf externe Adressen')],
                        ['label' => _('Speicher (Lehrende)'), 'value' => self::number($totals['bytes'] / 1048576) . ' MB', 'def' => _('Gesamtgröße der Dateien von Lehrenden')],
                    ],
                ],
                [
                    'title' => _('Medien'),
                    'items' => [
                        ['label' => _('LV mit Video'), 'value' => self::number($kind_courses['video'] ?? 0), 'def' => _('Große Videos liegen oft extern (z. B. Opencast) und erscheinen dann nur als Link.')],
                        ['label' => _('LV mit Audio'), 'value' => self::number($kind_courses['audio'] ?? 0), 'def' => _('Podcasts, Aufnahmen')],
                        ['label' => _('LV mit Präsentationen'), 'value' => self::number($kind_courses['slides'] ?? 0), 'def' => _('Folien im Originalformat')],
                    ],
                ],
                [
                    'title' => _('Ordner und Zeit'),
                    'items' => [
                        ['label' => _('Hausarbeitsordner'), 'value' => self::number($homework_courses) . ' LV', 'def' => _('mit mindestens 5 Studierenden')],
                        ['label' => _('Gruppenordner genutzt'), 'value' => self::percent($group_folders_used, $group_folders), 'def' => _('Gruppenordner mit mindestens einer Datei von Studierenden')],
                        ['label' => _('semesterbegleitend'), 'value' => self::percent($semester_long, count($sum['provided'])), 'def' => _('neue Dateien in mindestens 3 verschiedenen Wochen')],
                    ],
                ],
            ],
            'limits' => array_merge([
                ['head' => _('Downloads:'), 'text' => _('nur ein Gesamtzähler über alle Semester hinweg, ohne Person und Zeitpunkt; nur für das Ja/Nein in „erreicht“ verwendet.')],
                ['head' => _('Kopierte Dateien:'), 'text' => _('gelten als Dateien der Lehrenden.')],
                ['head' => _('Externe Videos:'), 'text' => _('Videos auf Plattformen wie Opencast erscheinen höchstens als Link.')],
                ['head' => _('Gelöschte Dateien:'), 'text' => _('fehlen; bei alten Semestern sinkt die Inhaltsmenge.')],
                ['head' => _('Dateien in Courseware:'), 'text' => _('Dateien, die Courseware-Blöcke anzeigen, zählen auch hier.')],
            ], self::generalLimits()),
        ];
    }

    private function eligible(string $id, array $students): bool
    {
        return ($students[$id] ?? 0) >= DepthCalculator::MIN_STUDENTS;
    }

    /** Link domains grouped as services; single domains only from MIN_CELL courses on. */
    private function linkTargets(array $links): array
    {
        $services = array_fill_keys(array_keys(self::SERVICES), 0);
        $domains = [];
        $other = 0;
        foreach ($links as $row) {
            $meta = json_decode((string) $row['metadata'], true) ?: [];
            $host = strtolower((string) parse_url((string) ($meta['url'] ?? ''), PHP_URL_HOST));
            $host = preg_replace('/^www\./', '', $host);
            $matched = false;
            foreach (self::SERVICES as $service => $patterns) {
                foreach ($patterns as $pattern) {
                    if ($host !== '' && str_contains($host, $pattern)) {
                        $services[$service]++;
                        $matched = true;
                        break 2;
                    }
                }
            }
            if (!$matched) {
                $domains[$host ?: '?'][$row['cid']] = ($domains[$host ?: '?'][$row['cid']] ?? 0) + 1;
            }
        }
        $bars = [];
        foreach ($services as $service => $n) {
            $bars[] = ['label' => $service, 'count' => $n];
        }
        foreach ($domains as $host => $courses) {
            if ($host !== '?' && count($courses) >= StatsRepository::MIN_CELL) {
                $bars[] = ['label' => $host, 'count' => array_sum($courses)];
            } else {
                $other += array_sum($courses);
            }
        }
        $bars[] = ['label' => _('sonstige'), 'count' => $other];
        return $bars;
    }
}
