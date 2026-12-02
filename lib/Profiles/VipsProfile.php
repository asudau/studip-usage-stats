<?php

namespace ElanEv\UsageStats\Profiles;

use DBManager;
use ElanEv\UsageStats\DepthCalculator;

/**
 * Steckbrief Aufgaben (Vips), criteria as agreed in docs/messkriterien.md.
 */
class VipsProfile extends ToolProfile
{
    private const STUDENT = "('autor', 'user')";
    private const TYPES = ['practice' => 'Übung', 'selftest' => 'Selbsttest', 'exam' => 'Klausur'];
    private const TASK_TYPES = [
        'SingleChoiceTask'   => 'Single Choice',
        'MultipleChoiceTask' => 'Multiple Choice',
        'MatrixChoiceTask'   => 'Matrix-Auswahl',
        'MatchingTask'       => 'Zuordnung',
        'SequenceTask'       => 'Reihenfolge',
        'ClozeTask'          => 'Lückentext',
        'TextLineTask'       => 'Kurzantwort',
        'TextTask'           => 'Freitext',
    ];

    public function getKey(): string
    {
        return 'vips';
    }

    public function getData(): array
    {
        $stages = $this->calc->getStages('vips');
        $all = count($stages);
        $students = $this->calc->getStudents();
        $order = ['none', 'A', 'B', 'C1', 'C2', 'D'];

        $sheets = $this->loadSheets();
        $tasks = $this->loadTasks($sheets);
        $responses = $this->loadResponses($sheets);

        // per course: sheets by type, open tasks, task types
        $by_course = [];
        $open_courses = [];
        $task_type_courses = [];
        foreach ($sheets as $sheet) {
            $id = $sheet['cid'];
            $by_course[$id][$sheet['type']][] = $sheet;
            foreach ($tasks[$sheet['test_id']] ?? [] as $type => $n) {
                $task_type_courses[$type][$id] = true;
                if ($type === 'TextTask') {
                    $open_courses[$id] = true;
                }
            }
        }

        $type_stages = $this->typeStages($by_course, $responses, $students);
        $profile_counts = $this->taskProfiles($by_course, $tasks);

        $activated = self::atLeast($stages, $order, 'A');
        $provided = count($by_course);
        $reached = self::atLeast($stages, $order, 'C1');
        $broad = self::atLeast($stages, $order, 'C2');
        $intensive = self::atLeast($stages, $order, 'D');

        $work = $this->workStats($by_course, $tasks, $responses, $students);
        $correction = $this->correctionStats($responses);
        $release = $this->releaseStats($sheets);
        $groups = $this->groupStats($sheets, array_keys($by_course));
        $time = $this->timeStats($by_course);

        $popularity = [];
        foreach (self::TASK_TYPES as $type => $label) {
            $popularity[] = ['label' => $label, 'count' => count($task_type_courses[$type] ?? [])];
        }

        return [
            'intro' => _('Aufgabenblätter als Übung, Selbsttest oder Klausur. Gemessen wird, ob Lehrende Blätter bereitstellen, welche Aufgaben sie stellen, wie viele Studierende abgeben und wie Abgaben korrigiert und zurückgemeldet werden.'),
            'total' => $all,
            'kpis' => [
                ['label' => _('aktiviert'), 'value' => self::percent($activated, $all), 'sub' => self::number($activated) . ' LV'],
                ['label' => _('bereitgestellt'), 'value' => self::percent($provided, $all), 'sub' => self::number($provided) . ' LV'],
                ['label' => _('mit offenen Aufgaben'), 'value' => self::percent(count($open_courses), $all),
                 'sub' => sprintf(_('%s der bereitgestellten'), self::percent(count($open_courses), $provided))],
                ['label' => _('erreicht'), 'value' => self::percent($reached, $all), 'sub' => self::number($reached) . ' LV'],
                ['label' => _('intensiv'), 'value' => self::percent($intensive, $all), 'sub' => self::number($intensive) . ' LV'],
            ],
            'stairs' => [
                ['side' => 'Angebot', 'label' => _('aktiviert'), 'count' => $activated, 'stage' => 'A',
                 'rule' => _('Der Reiter Aufgaben ist eingeschaltet.')],
                ['side' => 'Angebot', 'label' => _('bereitgestellt'), 'count' => $provided, 'stage' => 'B',
                 'rule' => _('Mindestens 1 Blatt mit mindestens 1 Aufgabe, das zugänglich war oder ist: aktiv, Start erreicht, nicht in einem ausgeblendeten Block. Ein neues Blatt ist leer und zählt nicht.')],
                ['side' => 'Angebot', 'label' => _('mit offenen Aufgaben'), 'count' => count($open_courses), 'stage' => 'Bplus',
                 'rule' => _('Mindestens 1 bereitgestelltes Blatt mit einer Freitext-Aufgabe. Kurzantworten zählen nicht.')],
                ['side' => 'Nutzung', 'label' => _('erreicht'), 'count' => $reached, 'stage' => 'C1',
                 'rule' => _('Mindestens 1 Studierender hat mindestens 1 Lösung abgegeben. Begonnene Versuche ohne Lösung zählen nicht.')],
                ['side' => 'Nutzung', 'label' => _('in der Breite'), 'count' => $broad, 'stage' => 'C2',
                 'rule' => _('Mindestens 50 % der Studierenden haben mindestens 1 Lösung abgegeben (bei Klausuren: Teilnahmequote).')],
                ['side' => 'Nutzung', 'label' => _('intensiv'), 'count' => $intensive, 'stage' => 'D',
                 'rule' => _('Mindestens 50 % der Studierenden haben jeweils mindestens 50 % der Blätter einer Art bearbeitet.'),
                 'note' => _('Nur ab 3 Blättern einer Art, nicht für Klausuren. Gesamtstufe = höchste Stufe über alle Blattarten.')],
            ],
            'details' => [[
                'title' => _('Welche Aufgaben gelten als offen?'),
                'rows'  => [
                    ['name' => _('Offen'), 'text' => _('Freitext, optional mit Datei-Upload: wird von Hand korrigiert')],
                    ['name' => _('Automatisch'), 'text' => _('Single Choice, Multiple Choice, Matrix-Auswahl, Zuordnung, Reihenfolge, Lückentext, Kurzantwort (nur eindeutige Antworten werden automatisch ausgewertet)')],
                    ['name' => _('Gruppenabgaben'), 'text' => _('Noch nicht berücksichtigt: Es zählt nur die Person, die abgegeben hat, nicht die übrigen Gruppenmitglieder.')],
                ],
            ]],
            'panels' => [
                [
                    'title' => _('Aufgabenprofil'),
                    'sub'   => _('Bereitgestellte Aufgaben nach Art der gestellten Aufgaben'),
                    'how'   => _('Je Veranstaltung über alle bereitgestellten Blätter: nur automatisch auswertbare Aufgaben, gemischt oder nur Freitext-Aufgaben.'),
                    'basis' => $provided,
                    'bars'  => $profile_counts,
                ],
                [
                    'title' => _('Größe'),
                    'sub'   => _('Veranstaltungen nach Zahl der bereitgestellten Blätter'),
                    'how'   => _('Alle Blattarten zusammen. Die Klassengrenzen sind vorläufig und werden an echten Daten festgelegt.'),
                    'basis' => $provided,
                    'bars'  => self::classes(array_map(fn($types) => array_sum(array_map('count', $types)), array_values($by_course)), [
                        _('1–2 Blätter') => [1, 3], _('3–5 Blätter') => [3, 6], _('6–10 Blätter') => [6, 11], _('über 10 Blätter') => [11, PHP_INT_MAX],
                    ]),
                ],
                [
                    'title' => _('Beliebtheit der Aufgabentypen'),
                    'sub'   => _('Veranstaltungen, in denen der Aufgabentyp vorkommt'),
                    'how'   => _('Gezählt wird jede Veranstaltung mit mindestens einer Aufgabe dieses Typs auf einem bereitgestellten Blatt.'),
                    'basis' => $provided,
                    'bars'  => $popularity,
                ],
                [
                    'title' => _('Bearbeitungsquote'),
                    'sub'   => _('Median über die Blätter: Anteil der Studierenden mit Abgabe'),
                    'how'   => _('Je Blatt: Studierende mit mindestens einer Lösung ÷ Studierende der Veranstaltung; je Veranstaltung der Median über ihre Blätter. Nur Veranstaltungen mit mindestens 5 Studierenden.'),
                    'basis' => count($work['rate']),
                    'bars'  => self::classes($work['rate'], self::quarterClasses()),
                ],
                [
                    'title' => _('Vollständigkeit'),
                    'sub'   => _('Median: bearbeitete Aufgaben je abgegebenem Blatt'),
                    'how'   => _('Je abgebender Person und Blatt: bearbeitete Aufgaben ÷ Aufgaben des Blatts; je Veranstaltung der Median. Unterscheidet „alles gelöst“ von „nur angefangen“.'),
                    'basis' => count($work['completeness']),
                    'bars'  => self::classes($work['completeness'], self::quarterClasses()),
                ],
                [
                    'title' => _('Durchhaltequote'),
                    'sub'   => _('Bearbeitungsquote der letzten Blätter im Verhältnis zu den ersten'),
                    'how'   => _('Übungen und Selbsttests ab 3 Blättern einer Art, nach Startzeitpunkt geordnet: mittlere Bearbeitungsquote des letzten Drittels ÷ des ersten Drittels. 50 % heißt: am Ende geben halb so viele ab wie am Anfang.'),
                    'basis' => count($work['persistence']),
                    'bars'  => self::classes($work['persistence'], [
                        _('unter 50 %') => [0, 0.5], _('50–75 %') => [0.5, 0.75], _('75–100 %') => [0.75, 1], _('100 % und mehr') => [1, PHP_INT_MAX],
                    ]),
                ],
                [
                    'title' => _('Freigabe der Ergebnisse'),
                    'sub'   => _('Beendete Übungsblätter nach dem, was Studierende sehen'),
                    'how'   => _('Einstellung am Blatt nach Ende der Bearbeitungszeit. Klausuren und Selbsttests sind ausgenommen.'),
                    'basis' => $release['sheets'],
                    'bars'  => $release['bars'],
                ],
            ],
            'mix' => null,
            'facts' => array_merge($type_stages, [
                [
                    'title' => _('Korrektur und Feedback'),
                    'items' => [
                        ['label' => _('Korrekturquote'), 'value' => self::percent($correction['corrected'], $correction['open']),
                         'def' => _('Als korrigiert markierte Lösungen zu Freitext-Aufgaben ÷ alle Lösungen dazu')],
                        ['label' => _('Feedbackquote'), 'value' => self::percent($correction['feedback'], $correction['corrected']),
                         'def' => _('Korrigierte Lösungen mit Feedback oder Anmerkungen in der Lösung ÷ korrigierte')],
                    ],
                ],
                [
                    'title' => _('Gruppen und Einbindung'),
                    'items' => [
                        ['label' => _('Übungsblätter mit Gruppenabgabe'), 'value' => self::percent($groups['group_sheets'], $groups['practice']),
                         'def' => _('Gruppenabgabe eingeschaltet (Standard) in Veranstaltungen, die Gruppen haben')],
                        ['label' => _('in Courseware eingebunden'), 'value' => self::percent($groups['embedded'], count($sheets)),
                         'def' => _('Blätter, die über einen Test-Block in einer Courseware stecken')],
                    ],
                ],
                [
                    'title' => _('Zeitliche Verteilung'),
                    'items' => [
                        ['label' => _('semesterbegleitend'), 'value' => self::percent($time['spread'], $provided),
                         'def' => _('Blätter starten in mindestens 3 verschiedenen Wochen der Vorlesungszeit')],
                        ['label' => _('aktive Wochen (Median)'), 'value' => $time['weeks'] === null ? '–' : self::number($time['weeks']),
                         'def' => _('Wochen der Vorlesungszeit plus 4 Wochen, in denen mindestens ein Blatt läuft')],
                    ],
                ],
            ]),
            'limits' => [
                ['head' => _('Sichtbarkeit:'), 'text' => _('Ob ein Block früher sichtbar war, ist unbekannt; es zählt die heutige Einstellung.')],
                ['head' => _('Gruppenabgaben:'), 'text' => _('Noch nicht umgesetzt: übrige Gruppenmitglieder zählen bei den Stufen und Quoten nicht mit.')],
                ['head' => _('Persönliche Aufgabensammlung:'), 'text' => _('Blätter ohne Veranstaltung bleiben außen vor.')],
                ['head' => _('Gelöschte Personen:'), 'text' => _('Deren Lösungen fehlen, Quoten alter Semester können leicht sinken.')],
                ['head' => _('Klausuren außerhalb von Stud.IP:'), 'text' => _('Papier- oder Fremdklausuren sind nicht sichtbar. Eine niedrige Klausurquote heißt nicht, dass es keine Klausur gab.')],
                ['head' => _('Korrekturdauer:'), 'text' => _('Bewusst nicht erfasst, weil kein eigener Korrekturzeitpunkt gespeichert wird.')],
            ],
        ];
    }

    // ------------------------------------------------------------------

    private static function studentJoin(string $course, string $user): string
    {
        return "JOIN `seminar_user` AS su ON su.`Seminar_id` = {$course}
                AND su.`user_id` = {$user} AND su.`status` IN " . self::STUDENT;
    }

    /** Provided sheets of activated courses (same conditions as DepthCalculator::vips). */
    private function loadSheets(): array
    {
        $ids = $this->calc->getCourseIds();
        if (!$ids) {
            return [];
        }
        $rows = DBManager::get()->fetchAll(
            "SELECT a.`id`, a.`range_id` AS cid, a.`type`, a.`start`, a.`end`, a.`test_id`, a.`options`
             FROM `etask_assignments` AS a
             LEFT JOIN `etask_blocks` AS bl ON bl.`id` = a.`block_id`
             WHERE a.`range_type` = 'course' AND a.`range_id` IN (:ids)
               AND a.`active` = 1 AND a.`start` <= UNIX_TIMESTAMP()
               AND (a.`block_id` IS NULL OR bl.`visible` = 1)
               AND EXISTS (SELECT 1 FROM `etask_test_tasks` AS tt WHERE tt.`test_id` = a.`test_id`)
             ORDER BY a.`start`",
            [':ids' => $ids]
        );
        return array_values(array_filter($rows, fn($row) => $this->calc->isActivated('vips', $row['cid'])));
    }

    /** @return array<string, array<string, int>> test id => task type => count */
    private function loadTasks(array $sheets): array
    {
        if (!$sheets) {
            return [];
        }
        $rows = DBManager::get()->fetchAll(
            "SELECT tt.`test_id`, t.`type`, COUNT(*) AS n
             FROM `etask_test_tasks` AS tt JOIN `etask_tasks` AS t ON t.`id` = tt.`task_id`
             WHERE tt.`test_id` IN (:tests)
             GROUP BY tt.`test_id`, t.`type`",
            [':tests' => array_values(array_unique(array_column($sheets, 'test_id')))]
        );
        $tasks = [];
        foreach ($rows as $row) {
            $tasks[$row['test_id']][$row['type']] = (int) $row['n'];
        }
        return $tasks;
    }

    /** Student solutions per sheet and person. */
    private function loadResponses(array $sheets): array
    {
        if (!$sheets) {
            return [];
        }
        return DBManager::get()->fetchAll(
            "SELECT r.`assignment_id` AS aid, a.`range_id` AS cid, r.`user_id`,
                    COUNT(DISTINCT r.`task_id`) AS answered,
                    SUM(t.`type` = 'TextTask') AS open,
                    SUM(t.`type` = 'TextTask' AND r.`state` = 1) AS corrected,
                    SUM(t.`type` = 'TextTask' AND r.`state` = 1
                        AND (COALESCE(r.`feedback`, '') <> '' OR COALESCE(r.`commented_solution`, '') <> '')) AS feedback
             FROM `etask_responses` AS r
             JOIN `etask_assignments` AS a ON a.`id` = r.`assignment_id`
             JOIN `etask_tasks` AS t ON t.`id` = r.`task_id`
             " . self::studentJoin('a.`range_id`', 'r.`user_id`') . "
             WHERE r.`assignment_id` IN (:sheets)
             GROUP BY r.`assignment_id`, a.`range_id`, r.`user_id`",
            [':sheets' => array_column($sheets, 'id')]
        );
    }

    /** One fact card per sheet type with its stage counts. */
    private function typeStages(array $by_course, array $responses, array $students): array
    {
        $done = [];
        foreach ($responses as $row) {
            $done[$row['aid']][$row['user_id']] = true;
        }
        $cards = [];
        foreach (self::TYPES as $type => $label) {
            $provided = $reached = $broad = $intensive = 0;
            foreach ($by_course as $id => $types) {
                if (empty($types[$type])) {
                    continue;
                }
                $provided++;
                $per_student = [];
                foreach ($types[$type] as $sheet) {
                    foreach (array_keys($done[$sheet['id']] ?? []) as $user) {
                        $per_student[$user] = ($per_student[$user] ?? 0) + 1;
                    }
                }
                if (!$per_student) {
                    continue;
                }
                $reached++;
                $n = $students[$id];
                if ($n >= DepthCalculator::MIN_STUDENTS && count($per_student) / $n >= 0.5) {
                    $broad++;
                    $count = count($types[$type]);
                    if ($type !== 'exam' && $count >= 3) {
                        $deep = count(array_filter($per_student, fn($k) => $k >= 0.5 * $count));
                        if ($deep / $n >= 0.5) {
                            $intensive++;
                        }
                    }
                }
            }
            $cards[] = [
                'title' => sprintf(_('Blattart %s'), $label),
                'items' => [
                    ['label' => _('bereitgestellt'), 'value' => self::number($provided) . ' LV', 'def' => _('Veranstaltungen mit mindestens einem Blatt dieser Art')],
                    ['label' => _('erreicht'), 'value' => self::number($reached) . ' LV', 'def' => _('mindestens 1 Abgabe')],
                    ['label' => $type === 'exam' ? _('Teilnahmequote ≥ 50 %') : _('in der Breite'), 'value' => self::number($broad) . ' LV',
                     'def' => _('mindestens 50 % der Studierenden haben abgegeben')],
                    ['label' => _('intensiv'), 'value' => $type === 'exam' ? '–' : self::number($intensive) . ' LV',
                     'def' => $type === 'exam' ? _('für Klausuren nicht vorgesehen') : _('ab 3 Blättern: 50 % der Studierenden bearbeiten 50 % der Blätter')],
                ],
            ];
        }
        return $cards;
    }

    private function taskProfiles(array $by_course, array $tasks): array
    {
        $counts = ['auto' => 0, 'mixed' => 0, 'open' => 0];
        foreach ($by_course as $types) {
            $open = $auto = 0;
            foreach ($types as $sheets) {
                foreach ($sheets as $sheet) {
                    foreach ($tasks[$sheet['test_id']] ?? [] as $type => $n) {
                        if ($type === 'TextTask') {
                            $open += $n;
                        } else {
                            $auto += $n;
                        }
                    }
                }
            }
            $counts[$open && $auto ? 'mixed' : ($open ? 'open' : 'auto')]++;
        }
        return [
            ['label' => _('nur automatisch'), 'count' => $counts['auto']],
            ['label' => _('gemischt'), 'count' => $counts['mixed']],
            ['label' => _('nur offen'), 'count' => $counts['open']],
        ];
    }

    private function workStats(array $by_course, array $tasks, array $responses, array $students): array
    {
        $submitters = [];
        $completeness = [];
        foreach ($responses as $row) {
            $submitters[$row['aid']] = ($submitters[$row['aid']] ?? 0) + 1;
            $completeness[$row['cid']][$row['aid']][] = (int) $row['answered'];
        }

        $rate = $complete = $persistence = [];
        foreach ($by_course as $id => $types) {
            $n = $students[$id];
            $all_sheets = array_merge(...array_values($types));

            if ($n >= DepthCalculator::MIN_STUDENTS) {
                $rate[] = self::median(array_map(fn($s) => min(1, ($submitters[$s['id']] ?? 0) / $n), $all_sheets));

                foreach (['practice', 'selftest'] as $type) {
                    $list = $types[$type] ?? [];
                    if (count($list) < 3) {
                        continue;
                    }
                    $k = (int) ceil(count($list) / 3);
                    $rates = array_map(fn($s) => ($submitters[$s['id']] ?? 0) / $n, $list);
                    $first = array_sum(array_slice($rates, 0, $k)) / $k;
                    $last = array_sum(array_slice($rates, -$k)) / $k;
                    if ($first > 0) {
                        $persistence[] = $last / $first;
                    }
                }
            }

            $shares = [];
            foreach ($all_sheets as $sheet) {
                $size = array_sum($tasks[$sheet['test_id']] ?? []);
                foreach ($completeness[$id][$sheet['id']] ?? [] as $answered) {
                    $shares[] = $size ? min(1, $answered / $size) : 0;
                }
            }
            if ($shares) {
                $complete[] = self::median($shares);
            }
        }
        return ['rate' => $rate, 'completeness' => $complete, 'persistence' => $persistence];
    }

    private function correctionStats(array $responses): array
    {
        $open = $corrected = $feedback = 0;
        foreach ($responses as $row) {
            $open += (int) $row['open'];
            $corrected += (int) $row['corrected'];
            $feedback += (int) $row['feedback'];
        }
        return ['open' => $open, 'corrected' => $corrected, 'feedback' => $feedback];
    }

    private function releaseStats(array $sheets): array
    {
        $levels = [0, 0, 0, 0, 0];
        $count = 0;
        foreach ($sheets as $sheet) {
            if ($sheet['type'] !== 'practice' || !$sheet['end'] || $sheet['end'] > time()) {
                continue;
            }
            $options = json_decode((string) $sheet['options'], true) ?: [];
            $level = max(0, min(4, (int) ($options['released'] ?? 0)));
            $levels[$level]++;
            $count++;
        }
        $labels = [_('nichts'), _('nur Punkte'), _('mit Kommentaren'), _('mit Korrekturen'), _('mit Musterlösung')];
        return [
            'sheets' => $count,
            'bars'   => array_map(fn($label, $n) => ['label' => $label, 'count' => $n], $labels, $levels),
        ];
    }

    private function groupStats(array $sheets, array $course_ids): array
    {
        $db = DBManager::get();
        $with_groups = $course_ids ? $db->fetchPairs(
            "SELECT `range_id`, 1 FROM `statusgruppen` WHERE `range_id` IN (:ids) GROUP BY `range_id`",
            [':ids' => $course_ids]
        ) : [];
        $embedded = $sheets ? array_flip($db->fetchFirst(
            "SELECT DISTINCT JSON_UNQUOTE(JSON_EXTRACT(`payload`, '$.assignment'))
             FROM `cw_blocks` WHERE `block_type` = 'test' AND JSON_VALID(`payload`)"
        )) : [];

        $practice = $group_sheets = $embedded_count = 0;
        foreach ($sheets as $sheet) {
            if (isset($embedded[(string) $sheet['id']])) {
                $embedded_count++;
            }
            if ($sheet['type'] !== 'practice') {
                continue;
            }
            $practice++;
            $options = json_decode((string) $sheet['options'], true) ?: [];
            if (($options['use_groups'] ?? 1) !== 0 && isset($with_groups[$sheet['cid']])) {
                $group_sheets++;
            }
        }
        return ['practice' => $practice, 'group_sheets' => $group_sheets, 'embedded' => $embedded_count];
    }

    private function timeStats(array $by_course): array
    {
        [$start, $end] = $this->calc->getActivityWindow();
        $lecture_end = $end - 28 * 86400;
        $spread = 0;
        $weeks = [];
        foreach ($by_course as $types) {
            $start_weeks = [];
            $active = [];
            foreach (array_merge(...array_values($types)) as $sheet) {
                if ($sheet['start'] >= $start && $sheet['start'] <= $lecture_end) {
                    $start_weeks[intdiv($sheet['start'] - $start, 604800)] = true;
                }
                $from = max((int) $sheet['start'], $start);
                $to = min($sheet['end'] ? (int) $sheet['end'] : $end, $end);
                for ($t = $from; $t <= $to; $t += 604800) {
                    $active[intdiv($t - $start, 604800)] = true;
                }
            }
            if (count($start_weeks) >= 3) {
                $spread++;
            }
            $weeks[] = count($active);
        }
        return ['spread' => $spread, 'weeks' => self::median($weeks)];
    }
}
