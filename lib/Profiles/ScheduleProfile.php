<?php

namespace ElanEv\UsageStats\Profiles;

use DBManager;
use ElanEv\UsageStats\DepthCalculator;

/**
 * Steckbrief Ablaufplan (pure offer), criteria as agreed in docs/messkriterien.md.
 */
class ScheduleProfile extends ToolProfile
{
    private array $provided = [];

    public function getKey(): string
    {
        return 'schedule';
    }

    public function getData(): array
    {
        // courses without session dates are already left out here
        $stages = $this->calc->getStages('schedule');
        $base = count($stages);
        $excluded = $this->calc->getCourseCount() - $base;
        $order = ['none', 'A', 'O1', 'O2', 'O3'];
        $this->provided = array_keys(array_filter($stages, fn($s) => in_array($s, ['O1', 'O2', 'O3'])));

        $activated = self::atLeast($stages, $order, 'A');
        $provided = count($this->provided);
        $planned = self::atLeast($stages, $order, 'O2');
        $detailed = self::atLeast($stages, $order, 'O3');

        $coverage = $this->coverage();
        $topics = $this->topics();
        $links = $this->links($topics);
        $assigned = $this->assignments(array_keys($stages));

        return [
            'intro'  => _('Themen, die Lehrende den Sitzungsterminen zuordnen, und ihre Verknüpfung mit anderen Werkzeugen.'),
            'notice' => _('Warum es hier keine Nutzungsstufen gibt: Studierende können den Ablaufplan nur lesen, und das speichert Stud.IP nicht. Gezeigt wird deshalb, wie gründlich der Plan gepflegt ist.'),
            'stairs_title' => _('Angebotstiefe'),
            'stairs_sub'   => sprintf(
                _('Anzahl Veranstaltungen, die mindestens diese Stufe erreichen (von %1$s mit Sitzungsterminen). %2$s Veranstaltungen ohne Sitzungstermine sind ausgenommen.'),
                self::number($base),
                self::number($excluded)
            ),
            'total' => $base,
            'kpis'  => [
                ['label' => _('aktiviert'), 'value' => self::percent($activated, $base), 'sub' => self::number($activated) . ' LV'],
                ['label' => _('bereitgestellt'), 'value' => self::percent($provided, $base), 'sub' => self::number($provided) . ' LV'],
                ['label' => _('weitgehend geplant'), 'value' => self::percent($planned, $base), 'sub' => self::number($planned) . ' LV'],
                ['label' => _('ausführlich geplant'), 'value' => self::percent($detailed, $base), 'sub' => self::number($detailed) . ' LV'],
            ],
            'stairs' => [
                ['side' => 'Angebot', 'label' => _('aktiviert'), 'count' => $activated, 'stage' => 'A',
                 'rule' => _('Der Reiter Ablaufplan ist eingeschaltet.')],
                ['side' => 'Angebot', 'label' => _('bereitgestellt'), 'count' => $provided, 'stage' => 'O1',
                 'rule' => _('Mindestens 1 Thema ist einem Termin zugeordnet. Themen ohne Termin zählen nicht.')],
                ['side' => 'Angebot', 'label' => _('weitgehend geplant'), 'count' => $planned, 'stage' => 'O2',
                 'rule' => _('Mindestens 75 % der Sitzungstermine haben ein Thema.')],
                ['side' => 'Angebot', 'label' => _('ausführlich geplant'), 'count' => $detailed, 'stage' => 'O3',
                 'rule' => _('Mindestens 75 % der Sitzungstermine haben ein Thema mit Beschreibung (mindestens 200 Zeichen ohne Formatierung).')],
            ],
            'details' => [[
                'title' => _('Was zählt als Sitzungstermin?'),
                'rows'  => [
                    ['name' => _('Sitzungstermine'), 'text' => _('Termine einer Art, die Stud.IP als Sitzung führt (in der Standardkonfiguration „Sitzung“ und „Vorlesung“). Vorbesprechung, Klausur, Exkursion und Ähnliches zählen nicht.')],
                    ['name' => _('Ausgefallene Termine'), 'text' => _('zählen nicht')],
                    ['name' => _('Ohne Sitzungstermine'), 'text' => _('Veranstaltungen ohne Sitzungstermine (Blockveranstaltungen ohne eingetragene Termine, reine Online-Kurse) fallen aus der Auswertung heraus.')],
                ],
            ]],
            'panels' => [
                [
                    'title' => _('Abdeckung'),
                    'sub'   => _('Anteil der Sitzungstermine mit Thema'),
                    'how'   => _('Je Veranstaltung: Sitzungstermine mit mindestens einem zugeordneten Thema ÷ alle Sitzungstermine. Nur Veranstaltungen, in denen der Ablaufplan bereitgestellt ist.'),
                    'basis' => count($coverage),
                    'bars'  => self::classes($coverage, self::quarterClasses()),
                ],
                [
                    'title' => _('Beschreibungen'),
                    'sub'   => _('Median der Zeichen je Themenbeschreibung'),
                    'how'   => _('Länge der Beschreibung ohne Formatierung, je Veranstaltung der Median über ihre Themen. Größenklassen nach Themenzahl bilden wir bewusst nicht, weil sie fast nur an der Zahl der Sitzungen hängt.'),
                    'basis' => count($topics['median']),
                    'bars'  => self::classes($topics['median'], [
                        _('keine') => [0, 1], _('bis 200') => [1, 200], _('200–1.000') => [200, 1000], _('über 1.000') => [1000, PHP_INT_MAX],
                    ]),
                ],
            ],
            'mix'   => null,
            'facts' => [
                [
                    'title' => _('Themen'),
                    'items' => [
                        ['label' => _('Themen gesamt'), 'value' => self::number($topics['count']),
                         'def' => _('Themen in Veranstaltungen mit bereitgestelltem Ablaufplan')],
                        ['label' => _('mit Beschreibung'), 'value' => self::percent($topics['described'], $topics['count']),
                         'def' => _('Beschreibung mit mindestens 200 Zeichen')],
                        ['label' => _('Hausarbeit/Referat'), 'value' => self::percent($links['paper'], $topics['count']),
                         'def' => _('Themen, die als Hausarbeit oder Referat markiert sind')],
                    ],
                ],
                [
                    'title' => _('Verknüpfungen'),
                    'items' => [
                        ['label' => _('mit Themenordner'), 'value' => self::percent($links['folders'], $topics['count']),
                         'def' => sprintf(_('Themen mit eigenem Dateiordner; davon mit Dateien: %s'), self::percent($links['filled'], $links['folders']))],
                        ['label' => _('mit Forum-Thema'), 'value' => self::percent($links['forum'], $topics['count']),
                         'def' => _('Themen, die ein Forum-Thema angelegt haben')],
                        ['label' => _('Courseware aus dem Ablaufplan'), 'value' => sprintf(_('mind. %s'), self::percent($links['courseware'], $provided)),
                         'def' => _('Lernmaterial mit Seiten, die die Thementitel tragen (mindestens 3 oder die Hälfte der Themen). Untergrenze: umbenannte Seiten fallen heraus.')],
                    ],
                ],
                [
                    'title' => _('Termin-Zuordnungen'),
                    'items' => [
                        ['label' => _('Lehrende je Termin'), 'value' => self::percent($assigned['persons'], $base),
                         'def' => _('Veranstaltungen, in denen Termine bestimmten Lehrenden zugeordnet sind')],
                        ['label' => _('Gruppen je Termin'), 'value' => self::percent($assigned['groups'], $base),
                         'def' => _('Veranstaltungen, in denen Termine nur für bestimmte Gruppen gelten')],
                    ],
                ],
            ],
            'limits' => [
                ['head' => _('Lesen ist nicht messbar:'), 'text' => _('Ob Studierende den Ablaufplan nutzen, ist unbekannt. Der Ablaufplan ist ein reines Angebot.')],
                ['head' => _('Kopierte Themen:'), 'text' => _('Themen ohne Zuordnung zu einem Termin zählen nicht.')],
                ['head' => _('Lehrplanung:'), 'text' => _('Wie viele Sitzungen es gibt, bestimmt meist nicht die Lehrperson.')],
                ['head' => _('Ohne Termine:'), 'text' => _('Veranstaltungen ohne Sitzungstermine fallen aus der Auswertung heraus.')],
                ['head' => _('Courseware-Verknüpfung:'), 'text' => _('nur über gleiche Titel erkennbar, deshalb eine Untergrenze. Sie wird vorerst live berechnet, später nur im wöchentlichen Snapshot.')],
                ['head' => _('Bewusst nicht erfasst:'), 'text' => _('ausgefallene Termine und Einzeltermine.')],
            ],
        ];
    }

    // ------------------------------------------------------------------

    private function p(): array
    {
        return [':ids' => $this->provided ?: ['']];
    }

    private static function textLength(string $column): string
    {
        return "CHAR_LENGTH(REGEXP_REPLACE(COALESCE({$column}, ''), '<[^>]*>', ''))";
    }

    /** Share of session dates with a topic, per provided course. */
    private function coverage(): array
    {
        $db = DBManager::get();
        $params = $this->p() + [':types' => DepthCalculator::getSessionTypes()];
        $sessions = $db->fetchPairs(
            "SELECT `range_id`, COUNT(*) FROM `termine`
             WHERE `range_id` IN (:ids) AND `date_typ` IN (:types) GROUP BY `range_id`",
            $params
        );
        $with_topic = $db->fetchPairs(
            "SELECT t.`range_id`, COUNT(DISTINCT t.`termin_id`)
             FROM `termine` AS t JOIN `themen_termine` AS tt ON tt.`termin_id` = t.`termin_id`
             WHERE t.`range_id` IN (:ids) AND t.`date_typ` IN (:types)
             GROUP BY t.`range_id`",
            $params
        );
        $shares = [];
        foreach ($this->provided as $id) {
            if (!empty($sessions[$id])) {
                $shares[] = min(1, ($with_topic[$id] ?? 0) / $sessions[$id]);
            }
        }
        return $shares;
    }

    /** Topics of provided courses: count, described, median description length per course, titles. */
    private function topics(): array
    {
        $rows = DBManager::get()->fetchAll(
            "SELECT `issue_id`, `seminar_id` AS cid, `title`, `paper_related`,
                    " . self::textLength('`description`') . " AS len
             FROM `themen` WHERE `seminar_id` IN (:ids)",
            $this->p()
        );
        $lengths = [];
        $described = 0;
        foreach ($rows as $row) {
            $lengths[$row['cid']][] = (int) $row['len'];
            if ($row['len'] >= 200) {
                $described++;
            }
        }
        return [
            'rows'      => $rows,
            'count'     => count($rows),
            'described' => $described,
            'median'    => array_values(array_map(fn($list) => self::median($list), $lengths)),
        ];
    }

    /** Links of the topics to folders, forum and Courseware. */
    private function links(array $topics): array
    {
        $db = DBManager::get();
        $issue_ids = array_column($topics['rows'], 'issue_id') ?: [''];

        $folders = $db->fetchAll(
            "SELECT JSON_UNQUOTE(JSON_EXTRACT(f.`data_content`, '$.topic_id')) AS issue_id,
                    (SELECT COUNT(*) FROM `file_refs` AS fr WHERE fr.`folder_id` = f.`id`) AS files
             FROM `folders` AS f
             WHERE f.`folder_type` = 'CourseTopicFolder' AND f.`range_type` = 'course'
               AND f.`range_id` IN (:ids) AND JSON_VALID(f.`data_content`)",
            $this->p()
        );
        $with_folder = [];
        $filled = [];
        foreach ($folders as $row) {
            $with_folder[$row['issue_id']] = true;
            if ($row['files'] > 0) {
                $filled[$row['issue_id']] = true;
            }
        }

        $forum = (int) $db->fetchColumn(
            "SELECT COUNT(DISTINCT `issue_id`) FROM `forum_topics_issues` WHERE `issue_id` IN (:issues)",
            [':issues' => $issue_ids]
        );

        // Courseware generated from the topics: pages directly below a learning material's start page
        $titles_by_course = [];
        foreach ($topics['rows'] as $row) {
            $titles_by_course[$row['cid']][trim((string) $row['title'])] = true;
        }
        $pages = $db->fetchAll(
            "SELECT u.`range_id` AS cid, u.`structural_element_id` AS root, e.`title`
             FROM `cw_units` AS u
             JOIN `cw_structural_elements` AS e ON e.`parent_id` = u.`structural_element_id`
             WHERE u.`range_type` = 'course' AND u.`range_id` IN (:ids)",
            $this->p()
        );
        $matches = [];
        foreach ($pages as $row) {
            if (isset($titles_by_course[$row['cid']][trim((string) $row['title'])])) {
                $matches[$row['cid']][$row['root']] = ($matches[$row['cid']][$row['root']] ?? 0) + 1;
            }
        }
        $courseware = 0;
        foreach ($matches as $cid => $per_unit) {
            $topic_count = count($titles_by_course[$cid] ?? []);
            foreach ($per_unit as $n) {
                if ($n >= 3 || ($topic_count > 0 && $n >= 0.5 * $topic_count)) {
                    $courseware++;
                    break;
                }
            }
        }

        $paper = count(array_filter($topics['rows'], fn($row) => (int) $row['paper_related'] === 1));

        $topic_ids = array_flip(array_column($topics['rows'], 'issue_id'));
        return [
            'folders'    => count(array_intersect_key($with_folder, $topic_ids)),
            'filled'     => count(array_intersect_key($filled, $topic_ids)),
            'forum'      => $forum,
            'courseware' => $courseware,
            'paper'      => $paper,
        ];
    }

    /** Courses whose dates are assigned to particular lecturers or groups. */
    private function assignments(array $course_ids): array
    {
        if (!$course_ids) {
            return ['persons' => 0, 'groups' => 0];
        }
        $db = DBManager::get();
        $persons = (int) $db->fetchColumn(
            "SELECT COUNT(DISTINCT t.`range_id`)
             FROM `termine` AS t JOIN `termin_related_persons` AS p ON p.`range_id` = t.`termin_id`
             WHERE t.`range_id` IN (:ids)",
            [':ids' => $course_ids]
        );
        $groups = (int) $db->fetchColumn(
            "SELECT COUNT(DISTINCT t.`range_id`)
             FROM `termine` AS t JOIN `termin_related_groups` AS g ON g.`termin_id` = t.`termin_id`
             WHERE t.`range_id` IN (:ids)",
            [':ids' => $course_ids]
        );
        return ['persons' => $persons, 'groups' => $groups];
    }
}
