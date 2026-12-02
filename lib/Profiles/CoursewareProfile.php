<?php

namespace ElanEv\UsageStats\Profiles;

use DBManager;
use ElanEv\UsageStats\DepthCalculator;

/**
 * Steckbrief Courseware, criteria as agreed in docs/messkriterien.md.
 */
class CoursewareProfile extends ToolProfile
{
    private const STUDENT = "('autor', 'user')";

    /** Block type groups; folder, audio and iframe are activating only with certain settings. */
    private const GROUPS = [
        'text'     => ['text', 'headline', 'key-point', 'table-of-contents', 'typewriter', 'code', 'date', 'link'],
        'media'    => ['video', 'audio', 'gallery', 'image-map', 'before-after', 'embed', 'iframe', 'chart', 'timeline'],
        'material' => ['folder', 'download', 'document'],
        'active'   => ['test', 'canvas', 'blubber', 'lti'],
        'light'    => ['confirm', 'dialog-cards', 'before-after', 'image-map'],
        'portfolio' => ['biography-achievements', 'biography-career', 'biography-goals', 'biography-personal-information'],
    ];

    private array $provided = [];

    public function getKey(): string
    {
        return 'courseware';
    }

    public function getData(): array
    {
        $stages = $this->calc->getStages('courseware');
        $all = count($stages);
        $this->provided = array_keys(array_filter($stages, fn($s) => in_array($s, ['B', 'C1', 'C2', 'D'])));
        $students = $this->calc->getStudents();

        $blocks = $this->blockStats();
        $tasks = $this->taskStats();
        $activating = [];
        foreach ($this->provided as $id) {
            if (($blocks['active'][$id] ?? 0) > 0 || ($tasks['groups'][$id] ?? 0) > 0) {
                $activating[$id] = true;
            }
        }

        $order = ['none', 'A', 'B', 'C1', 'C2', 'D'];
        $activated = self::atLeast($stages, $order, 'A');
        $provided = count($this->provided);
        $reached = self::atLeast($stages, $order, 'C1');
        $broad = self::atLeast($stages, $order, 'C2');
        $intensive = self::atLeast($stages, $order, 'D');

        $usage = $this->usageStats($students);
        $confirm = $this->confirmStats($students);
        $exchange = $this->exchangeStats($students);

        return [
            'intro' => _('Lernmaterialien aus Seiten und Blöcken. Gemessen wird, ob Lehrende Inhalte anlegen, ob diese aktivierende Elemente enthalten und wie viele Studierende sie ansehen.'),
            'kpis' => [
                ['label' => _('aktiviert'), 'value' => self::percent($activated, $all), 'sub' => self::number($activated) . ' LV'],
                ['label' => _('bereitgestellt'), 'value' => self::percent($provided, $all), 'sub' => self::number($provided) . ' LV'],
                ['label' => _('mit aktivierenden Elementen'), 'value' => self::percent(count($activating), $all),
                 'sub' => sprintf(_('%s der bereitgestellten'), self::percent(count($activating), $provided))],
                ['label' => _('erreicht'), 'value' => self::percent($reached, $all), 'sub' => self::number($reached) . ' LV'],
                ['label' => _('intensiv'), 'value' => self::percent($intensive, $all), 'sub' => self::number($intensive) . ' LV'],
            ],
            'total' => $all,
            'stairs' => [
                ['side' => 'Angebot', 'label' => _('aktiviert'), 'count' => $activated, 'stage' => 'A',
                 'rule' => _('Der Reiter Courseware ist eingeschaltet.')],
                ['side' => 'Angebot', 'label' => _('bereitgestellt'), 'count' => $provided, 'stage' => 'B',
                 'rule' => _('Mindestens 1 Block in einer Seite. Ein neu angelegtes Lernmaterial ist leer und zählt nicht.')],
                ['side' => 'Angebot', 'label' => _('aktivierend'), 'count' => count($activating), 'stage' => 'Bplus',
                 'rule' => _('Mindestens 1 aktivierendes Element (siehe unten) oder eine Courseware-Aufgabe.')],
                ['side' => 'Nutzung', 'label' => _('erreicht'), 'count' => $reached, 'stage' => 'C1',
                 'rule' => _('Mindestens 1 Studierender hat mindestens 1 Block angesehen.')],
                ['side' => 'Nutzung', 'label' => _('in der Breite'), 'count' => $broad, 'stage' => 'C2',
                 'rule' => _('Mindestens 50 % der Studierenden haben mindestens 1 Block angesehen.')],
                ['side' => 'Nutzung', 'label' => _('intensiv'), 'count' => $intensive, 'stage' => 'D',
                 'rule' => _('In mindestens einem Lernmaterial haben 50 % der Studierenden jeweils 50 % von dessen Blöcken angesehen.'),
                 'note' => _('Gerechnet je Lernmaterial, damit viele kleine Lernmaterialien nicht benachteiligt werden.')],
            ],
            'details' => [[
                'title' => _('Welche Blöcke zählen als aktivierend?'),
                'rows'  => [
                    ['name' => _('Aktivierend'), 'text' => _('Test, Leinwand, Blubber, LTI; Ordner nur als Hausaufgabenordner; Audio nur mit Aufnahme durch Teilnehmende; iFrame nur mit Übergabe der Kennung; dazu Courseware-Aufgaben')],
                    ['name' => _('Leicht aktivierend'), 'text' => _('Bestätigung, Lernkarten, Bildvergleich, verweissensitive Grafik')],
                    ['name' => _('Nicht aktivierend'), 'text' => _('alle übrigen, z. B. Text, Überschrift, Video, Galerie, Download, Dokument')],
                    ['name' => _('Unbekannt'), 'text' => $blocks['unknown']
                        ? sprintf(_('Blocktypen aus Plugins zählen als nicht aktivierend; hier: %s'), $blocks['unknown'])
                        : _('Blocktypen aus Plugins zählen als nicht aktivierend; in dieser Auswahl kommen keine vor.')],
                    ['name' => _('Nicht gezählt'), 'text' => _('Fehlerblöcke (Blocktyp „error“)')],
                ],
            ]],
            'panels' => [
                [
                    'title' => _('Größe'),
                    'sub'   => _('Bereitgestellte Coursewares nach Zahl der Seiten'),
                    'how'   => _('Gezählt werden alle Seiten der Veranstaltung ohne leere Startseiten von Lernmaterialien. Die Klassengrenzen sind vorläufig und werden an echten Daten festgelegt.'),
                    'basis' => $provided,
                    'bars'  => self::classes($blocks['pages'], [
                        _('1–2 Seiten') => [1, 3], _('3–10 Seiten') => [3, 11], _('11–30 Seiten') => [11, 31], _('über 30 Seiten') => [31, PHP_INT_MAX],
                    ]),
                ],
                [
                    'title' => _('Reichweite'),
                    'sub'   => _('Anteil der Studierenden, die mindestens einen Block angesehen haben'),
                    'how'   => _('Je Veranstaltung: Studierende mit mindestens einem Fortschrittseintrag ÷ alle Studierenden. Ein Fortschrittseintrag entsteht, sobald ein Block auf dem Bildschirm erscheint. Nur Veranstaltungen mit mindestens 5 Studierenden.'),
                    'basis' => count($usage['reach']),
                    'bars'  => self::classes($usage['reach'], self::quarterClasses()),
                ],
                [
                    'title' => _('Abdeckung'),
                    'sub'   => _('Median der angesehenen Blöcke je Studierender, bestes Lernmaterial'),
                    'how'   => _('Je Studierender und Lernmaterial: angesehene Blöcke ÷ alle Blöcke. Je Veranstaltung zählt das Lernmaterial mit dem höchsten Median über alle Studierenden. Nur Veranstaltungen mit mindestens 5 Studierenden. Sichtbarkeitsregeln sind noch nicht berücksichtigt.'),
                    'basis' => count($usage['coverage']),
                    'bars'  => self::classes($usage['coverage'], self::quarterClasses()),
                ],
                [
                    'title' => _('Aktive Wochen'),
                    'sub'   => _('Median der Wochen mit erstmals angesehenen Blöcken je Studierender'),
                    'how'   => _('Grundlage ist der Zeitpunkt, zu dem ein Block zum ersten Mal angesehen wurde, im Zeitraum Vorlesungsbeginn bis Vorlesungsende plus 4 Wochen. Wiederholtes Ansehen ist nicht gespeichert: gemessen wird „schrittweise erschlossen“, nicht „regelmäßig wiederholt“.'),
                    'basis' => count($usage['weeks']),
                    'bars'  => self::classes($usage['weeks'], [
                        _('1 Woche') => [0, 1.5], _('2 Wochen') => [1.5, 2.5], _('3–5 Wochen') => [2.5, 5.5], _('6 und mehr') => [5.5, PHP_INT_MAX],
                    ]),
                ],
            ],
            'mix' => [
                'title' => _('Elementgruppen'),
                'sub'   => _('Anteil aller Blöcke in bereitgestellten Coursewares, je Gruppe'),
                'parts' => $blocks['mix'],
            ],
            'facts' => [
                [
                    'title' => _('Bestätigungsblöcke'),
                    'items' => [
                        ['label' => _('Verbreitung'), 'value' => self::percent($confirm['courses'], $provided),
                         'def' => _('Bereitgestellte Coursewares mit mindestens einem Bestätigungsblock')],
                        ['label' => _('je Courseware (Median)'), 'value' => $confirm['median'] === null ? '–' : self::number($confirm['median']),
                         'def' => _('Bestätigungsblöcke in Coursewares, die sie nutzen')],
                        ['label' => _('Bestätigungsquote'), 'value' => self::percent($confirm['done'], $confirm['possible']),
                         'def' => _('Angeklickte Bestätigungen ÷ mögliche (Blöcke × Studierende)')],
                    ],
                ],
                [
                    'title' => _('Aufgaben in Courseware'),
                    'items' => [
                        ['label' => _('LV mit Aufgaben'), 'value' => self::percent(count($tasks['groups']), $provided),
                         'def' => _('Bereitgestellte Coursewares mit mindestens einer verteilten Aufgabe')],
                        ['label' => _('Einreichungsquote'), 'value' => self::percent($tasks['submitted'], $tasks['tasks']),
                         'def' => _('Eingereichte ÷ verteilte Aufgaben')],
                        ['label' => _('mit Peer Review'), 'value' => self::percent($tasks['reviews'], $provided),
                         'def' => _('Coursewares mit mindestens einem Peer-Review-Verfahren')],
                    ],
                ],
                [
                    'title' => _('Austausch und Wiederkehr'),
                    'items' => [
                        ['label' => _('Kommentare erlaubt'), 'value' => self::percent($exchange['allowed'], $provided),
                         'def' => _('Bereitgestellte Coursewares mit kommentierbaren Blöcken oder Seiten')],
                        ['label' => _('Studierende mit Kommentar'), 'value' => self::percent($exchange['writers'], $exchange['students']),
                         'def' => _('Nur Coursewares mit erlaubten Kommentaren; Kommentar oder Feedback zu Block oder Seite')],
                        ['label' => _('wiederkehrend genutzt'), 'value' => self::percent($usage['recurring'], count($usage['weeks'])),
                         'def' => _('Die Hälfte der Studierenden mit Fortschritt war in mindestens 3 Wochen aktiv')],
                    ],
                ],
            ],
            'limits' => [
                ['head' => _('Fortschritt heißt angesehen.'), 'text' => _('Nur bei Test, Bestätigung und Download steckt eine echte Handlung dahinter. „Erreicht“ misst Reichweite, nicht Lernerfolg.')],
                ['head' => _('Sichtbarkeit:'), 'text' => _('Noch nicht umgesetzt: für Studierende unsichtbare Seiten zählen bei Abdeckung und „intensiv“ mit und senken die Werte.')],
                ['head' => _('Seitenvorlagen:'), 'text' => _('Blöcke aus Vorlagen sind nicht von selbst angelegten zu unterscheiden.')],
                ['head' => _('Kopien:'), 'text' => _('Neu angelegte und aus Vorsemestern kopierte Inhalte werden nicht unterschieden.')],
                ['head' => _('Arbeitsplätze:'), 'text' => _('Courseware im persönlichen Arbeitsplatz gehört zu keiner Veranstaltung und zählt nicht.')],
                ['head' => _('Plugin-Blocktypen:'), 'text' => _('Unbekannte Typen zählen als nicht aktivierend, bis sie eingeordnet sind.')],
                ['head' => _('Zwei Feedback-Arten:'), 'text' => _('Das eigene Courseware-Feedback zählt hier, Feedback-Elemente des Feedback-Werkzeugs dort.')],
            ],
        ];
    }

    // ------------------------------------------------------------------

    private function p(): array
    {
        return [':ids' => $this->provided ?: ['']];
    }

    private static function blocksFrom(): string
    {
        return "FROM `cw_structural_elements` AS e
                JOIN `cw_containers` AS c ON c.`structural_element_id` = e.`id`
                JOIN `cw_blocks` AS b ON b.`container_id` = c.`id`
                WHERE e.`range_type` = 'course' AND e.`range_id` IN (:ids) AND b.`block_type` <> 'error'";
    }

    private static function studentJoin(string $course, string $user, string $alias = 'su'): string
    {
        return "JOIN `seminar_user` AS {$alias} ON {$alias}.`Seminar_id` = {$course}
                AND {$alias}.`user_id` = {$user} AND {$alias}.`status` IN " . self::STUDENT;
    }

    private function blockStats(): array
    {
        $json = fn($path) => "IF(JSON_VALID(b.`payload`), JSON_UNQUOTE(JSON_EXTRACT(b.`payload`, '{$path}')), NULL)";
        $rows = DBManager::get()->fetchAll(
            "SELECT e.`range_id` AS cid, b.`block_type` AS type, COUNT(*) AS n,
                    SUM(b.`block_type` = 'folder' AND f.`folder_type` = 'HomeworkFolder') AS homework,
                    SUM(b.`block_type` = 'audio' AND COALESCE({$json('$.recorder_enabled')}, '') IN ('true', '1')) AS recorder,
                    SUM(b.`block_type` = 'iframe' AND COALESCE({$json('$.submit_user_id')}, '') NOT IN ('', 'false', '0')) AS user_id
             FROM `cw_structural_elements` AS e
             JOIN `cw_containers` AS c ON c.`structural_element_id` = e.`id`
             JOIN `cw_blocks` AS b ON b.`container_id` = c.`id`
             LEFT JOIN `folders` AS f ON b.`block_type` = 'folder' AND f.`id` = {$json('$.folder_id')}
             WHERE e.`range_type` = 'course' AND e.`range_id` IN (:ids) AND b.`block_type` <> 'error'
             GROUP BY e.`range_id`, b.`block_type`",
            $this->p()
        );

        $known = array_merge(...array_values(self::GROUPS));
        $group_counts = array_fill_keys(['text', 'media', 'material', 'active', 'light', 'other'], 0);
        $active = [];
        $unknown = [];
        foreach ($rows as $row) {
            $n = (int) $row['n'];
            $type = $row['type'];
            $special = (int) $row['homework'] + (int) $row['recorder'] + (int) $row['user_id'];
            if (in_array($type, self::GROUPS['active'])) {
                $group_counts['active'] += $n;
                $active[$row['cid']] = ($active[$row['cid']] ?? 0) + $n;
            } elseif ($special > 0) {
                $group_counts['active'] += $special;
                $active[$row['cid']] = ($active[$row['cid']] ?? 0) + $special;
                $group_counts[in_array($type, self::GROUPS['material']) ? 'material' : 'media'] += $n - $special;
            } elseif (in_array($type, self::GROUPS['light'])) {
                $group_counts['light'] += $n;
            } elseif (in_array($type, self::GROUPS['text'])) {
                $group_counts['text'] += $n;
            } elseif (in_array($type, self::GROUPS['media'])) {
                $group_counts['media'] += $n;
            } elseif (in_array($type, self::GROUPS['material'])) {
                $group_counts['material'] += $n;
            } else {
                $group_counts['other'] += $n;
                if (!in_array($type, $known)) {
                    $unknown[$type][$row['cid']] = true;
                }
            }
        }

        $total = array_sum($group_counts);
        $labels = [
            'text' => _('Text und Struktur'), 'media' => _('Medien'), 'material' => _('Material'),
            'active' => _('aktivierend'), 'light' => _('leicht aktivierend'), 'other' => _('Portfolio und sonstige'),
        ];
        $mix = [];
        foreach ($group_counts as $key => $n) {
            $mix[] = ['key' => $key, 'label' => $labels[$key], 'share' => $total ? $n / $total : 0];
        }

        $unknown_text = implode(', ', array_map(
            fn($type, $courses) => sprintf('%s (%u LV)', $type, count($courses)),
            array_keys($unknown),
            $unknown
        ));

        // pages: every page except empty start pages of learning materials
        $pages = DBManager::get()->fetchPairs(
            "SELECT e.`range_id`, COUNT(*)
             FROM `cw_structural_elements` AS e
             WHERE e.`range_type` = 'course' AND e.`range_id` IN (:ids)
               AND (e.`parent_id` IS NOT NULL OR EXISTS (
                   SELECT 1 FROM `cw_containers` AS c JOIN `cw_blocks` AS b ON b.`container_id` = c.`id`
                   WHERE c.`structural_element_id` = e.`id`))
             GROUP BY e.`range_id`",
            $this->p()
        );

        return ['mix' => $mix, 'active' => $active, 'unknown' => $unknown_text, 'pages' => array_map('intval', array_values($pages))];
    }

    private function taskStats(): array
    {
        $db = DBManager::get();
        $groups = $db->fetchPairs(
            "SELECT `seminar_id`, COUNT(*) FROM `cw_task_groups` WHERE `seminar_id` IN (:ids) GROUP BY `seminar_id`",
            $this->p()
        );
        $row = $db->fetchOne(
            "SELECT COUNT(*) AS tasks, SUM(t.`submitted` = 1) AS submitted
             FROM `cw_tasks` AS t JOIN `cw_task_groups` AS tg ON tg.`id` = t.`task_group_id`
             WHERE tg.`seminar_id` IN (:ids)",
            $this->p()
        );
        $reviews = $db->fetchColumn(
            "SELECT COUNT(DISTINCT tg.`seminar_id`)
             FROM `cw_peer_review_processes` AS pr JOIN `cw_task_groups` AS tg ON tg.`id` = pr.`task_group_id`
             WHERE tg.`seminar_id` IN (:ids)",
            $this->p()
        );
        return [
            'groups'    => $groups,
            'tasks'     => (int) $row['tasks'],
            'submitted' => (int) $row['submitted'],
            'reviews'   => (int) $reviews,
        ];
    }

    /**
     * Reach, coverage (best learning material) and active weeks per course.
     */
    private function usageStats(array $students): array
    {
        $db = DBManager::get();
        $eligible = array_values(array_filter($this->provided, fn($id) => $students[$id] >= DepthCalculator::MIN_STUDENTS));

        $viewers = $db->fetchPairs(
            "SELECT e.`range_id`, COUNT(DISTINCT p.`user_id`)
             FROM `cw_structural_elements` AS e
             JOIN `cw_containers` AS c ON c.`structural_element_id` = e.`id`
             JOIN `cw_blocks` AS b ON b.`container_id` = c.`id`
             JOIN `cw_user_progresses` AS p ON p.`block_id` = b.`id`
             " . self::studentJoin('e.`range_id`', 'p.`user_id`') . "
             WHERE e.`range_type` = 'course' AND e.`range_id` IN (:ids) AND b.`block_type` <> 'error'
             GROUP BY e.`range_id`",
            $this->p()
        );
        $reach = [];
        foreach ($eligible as $id) {
            $reach[$id] = ($viewers[$id] ?? 0) / $students[$id];
        }

        // coverage per learning material and student
        $tree = "WITH RECURSIVE tree AS (
                     SELECT u.`range_id` AS cid, u.`structural_element_id` AS root, u.`structural_element_id` AS id
                     FROM `cw_units` AS u
                     WHERE u.`range_type` = 'course' AND u.`range_id` IN (:ids)
                     UNION ALL
                     SELECT t.cid, t.root, e.`id` FROM `cw_structural_elements` AS e JOIN tree AS t ON e.`parent_id` = t.id
                 ),
                 unit_blocks AS (
                     SELECT t.cid, t.root, b.`id` AS bid
                     FROM tree AS t
                     JOIN `cw_containers` AS c ON c.`structural_element_id` = t.id
                     JOIN `cw_blocks` AS b ON b.`container_id` = c.`id`
                     WHERE b.`block_type` <> 'error'
                 )";
        $sizes = $db->fetchAll("{$tree} SELECT cid, root, COUNT(*) AS n FROM unit_blocks GROUP BY cid, root", $this->p());
        $seen = $db->fetchAll(
            "{$tree} SELECT ub.cid, ub.root, p.`user_id`, COUNT(*) AS v
             FROM unit_blocks AS ub
             JOIN `cw_user_progresses` AS p ON p.`block_id` = ub.bid
             " . self::studentJoin('ub.cid', 'p.`user_id`') . "
             GROUP BY ub.cid, ub.root, p.`user_id`",
            $this->p()
        );
        $per_unit = [];
        foreach ($seen as $row) {
            $per_unit[$row['cid']][$row['root']][] = (int) $row['v'];
        }
        $coverage = [];
        foreach ($sizes as $row) {
            $id = $row['cid'];
            if (!in_array($id, $eligible) || $row['n'] == 0) {
                continue;
            }
            $shares = array_map(fn($v) => $v / $row['n'], $per_unit[$id][$row['root']] ?? []);
            $shares = array_pad($shares, $students[$id], 0.0);
            $coverage[$id] = max($coverage[$id] ?? 0, self::median($shares));
        }

        // active weeks per student with progress
        [$start, $end] = $this->calc->getActivityWindow();
        $weeks_rows = $db->fetchAll(
            "SELECT e.`range_id` AS cid, p.`user_id`,
                    COUNT(DISTINCT CASE WHEN p.`mkdate` BETWEEN :start AND :end
                          THEN FLOOR((p.`mkdate` - :start) / 604800) END) AS weeks
             FROM `cw_structural_elements` AS e
             JOIN `cw_containers` AS c ON c.`structural_element_id` = e.`id`
             JOIN `cw_blocks` AS b ON b.`container_id` = c.`id`
             JOIN `cw_user_progresses` AS p ON p.`block_id` = b.`id`
             " . self::studentJoin('e.`range_id`', 'p.`user_id`') . "
             WHERE e.`range_type` = 'course' AND e.`range_id` IN (:ids)
             GROUP BY e.`range_id`, p.`user_id`",
            $this->p() + [':start' => $start, ':end' => $end]
        );
        $per_course = [];
        foreach ($weeks_rows as $row) {
            if ($row['weeks'] > 0) {
                $per_course[$row['cid']][] = (int) $row['weeks'];
            }
        }
        $weeks = [];
        $recurring = 0;
        foreach ($per_course as $id => $list) {
            $weeks[$id] = self::median($list);
            if (count(array_filter($list, fn($w) => $w >= 3)) >= 0.5 * count($list)) {
                $recurring++;
            }
        }

        return [
            'reach'     => array_values($reach),
            'coverage'  => array_values($coverage),
            'weeks'     => array_values($weeks),
            'recurring' => $recurring,
        ];
    }

    private function confirmStats(array $students): array
    {
        $db = DBManager::get();
        $blocks = $db->fetchPairs(
            "SELECT e.`range_id`, COUNT(*) " . self::blocksFrom() . " AND b.`block_type` = 'confirm' GROUP BY e.`range_id`",
            $this->p()
        );
        $done = $db->fetchPairs(
            "SELECT e.`range_id`, COUNT(*)
             FROM `cw_structural_elements` AS e
             JOIN `cw_containers` AS c ON c.`structural_element_id` = e.`id`
             JOIN `cw_blocks` AS b ON b.`container_id` = c.`id`
             JOIN `cw_user_progresses` AS p ON p.`block_id` = b.`id` AND p.`grade` >= 1
             " . self::studentJoin('e.`range_id`', 'p.`user_id`') . "
             WHERE e.`range_type` = 'course' AND e.`range_id` IN (:ids) AND b.`block_type` = 'confirm'
             GROUP BY e.`range_id`",
            $this->p()
        );
        $possible = 0;
        foreach ($blocks as $id => $n) {
            $possible += $n * ($students[$id] ?? 0);
        }
        return [
            'courses'  => count($blocks),
            'median'   => self::median(array_map('intval', array_values($blocks))),
            'done'     => array_sum($done),
            'possible' => $possible,
        ];
    }

    private function exchangeStats(array $students): array
    {
        $db = DBManager::get();
        $allowed = $db->fetchPairs(
            "SELECT e.`range_id`, 1
             FROM `cw_structural_elements` AS e
             LEFT JOIN `cw_containers` AS c ON c.`structural_element_id` = e.`id`
             LEFT JOIN `cw_blocks` AS b ON b.`container_id` = c.`id`
             WHERE e.`range_type` = 'course' AND e.`range_id` IN (:ids)
               AND (e.`commentable` = 1 OR b.`commentable` = 1)
             GROUP BY e.`range_id`",
            $this->p()
        );
        $ids = array_keys($allowed);
        if (!$ids) {
            return ['allowed' => 0, 'writers' => 0, 'students' => 0];
        }
        $block = "SELECT e.`range_id` AS cid, x.`user_id`
                  FROM %s AS x
                  JOIN `cw_blocks` AS b ON b.`id` = x.`block_id`
                  JOIN `cw_containers` AS c ON c.`id` = b.`container_id`
                  JOIN `cw_structural_elements` AS e ON e.`id` = c.`structural_element_id`
                  WHERE e.`range_id` IN (:ids)";
        $page = "SELECT e.`range_id` AS cid, x.`user_id`
                 FROM %s AS x
                 JOIN `cw_structural_elements` AS e ON e.`id` = x.`structural_element_id`
                 WHERE e.`range_id` IN (:ids)";
        $writers = $db->fetchColumn(
            "SELECT COUNT(*) FROM (
                 SELECT DISTINCT w.cid, w.user_id FROM (
                     " . sprintf($block, '`cw_block_comments`') . "
                     UNION ALL " . sprintf($block, '`cw_block_feedbacks`') . "
                     UNION ALL " . sprintf($page, '`cw_structural_element_comments`') . "
                     UNION ALL " . sprintf($page, '`cw_structural_element_feedbacks`') . "
                 ) AS w
                 " . self::studentJoin('w.cid', 'w.user_id') . "
             ) AS d",
            [':ids' => $ids]
        );
        $total = 0;
        foreach ($ids as $id) {
            $total += $students[$id] ?? 0;
        }
        return ['allowed' => count($ids), 'writers' => (int) $writers, 'students' => $total];
    }
}
