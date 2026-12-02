<?php

namespace ElanEv\UsageStats\Profiles;

use DBManager;
use ElanEv\UsageStats\DepthCalculator;

/**
 * Steckbrief Wiki, criteria as agreed in docs/messkriterien.md.
 */
class WikiProfile extends ToolProfile
{
    private const ROLE_PERMISSIONS = ['all', 'autor', 'tutor', 'dozent'];

    public function getKey(): string
    {
        return 'wiki';
    }

    public function getData(): array
    {
        $sum = $this->stageSummary();
        $students = $this->calc->getStudents();
        $active_ids = array_keys(array_filter($sum['stages'], fn($s) => $s !== 'none'));
        $db = DBManager::get();
        $p = self::ids($active_ids);

        $pages = $db->fetchAll(
            "SELECT w.`page_id`, w.`range_id` AS cid, w.`user_id`, w.`chdate` AS t, w.`write_permission`, w.`parent_id`,
                    " . self::textLength('w.`content`') . " AS len, su.`status` AS role
             FROM `wiki_pages` AS w
             LEFT JOIN `seminar_user` AS su ON su.`Seminar_id` = w.`range_id` AND su.`user_id` = w.`user_id`
             WHERE w.`range_id` IN (:ids)",
            $p
        );
        $versions = $db->fetchAll(
            "SELECT w.`range_id` AS cid, v.`page_id`, v.`user_id`, v.`mkdate` AS t, su.`status` AS role
             FROM `wiki_versions` AS v
             JOIN `wiki_pages` AS w ON w.`page_id` = v.`page_id`
             LEFT JOIN `seminar_user` AS su ON su.`Seminar_id` = w.`range_id` AND su.`user_id` = v.`user_id`
             WHERE w.`range_id` IN (:ids)",
            $p
        );

        $group_ids = [];
        foreach ($pages as $page) {
            if (!in_array($page['write_permission'], self::ROLE_PERMISSIONS, true)) {
                $group_ids[$page['write_permission']] = true;
            }
        }
        $members = [];
        if ($group_ids) {
            foreach ($db->fetchAll(
                "SELECT `statusgruppe_id`, `user_id` FROM `statusgruppe_user` WHERE `statusgruppe_id` IN (:groups)",
                [':groups' => array_keys($group_ids)]
            ) as $row) {
                $members[$row['statusgruppe_id']][$row['user_id']] = true;
            }
        }

        // all edits = versions + current state of each page
        $edits = [];
        foreach (array_merge($pages, $versions) as $row) {
            $edits[$row['page_id']][] = $row;
        }

        $is_teacher = fn($role) => in_array($role, ['dozent', 'tutor'], true);
        $is_student = fn($role) => in_array($role, ['autor', 'user'], true);

        $c = [];
        $page_mix = ['teacher' => 0, 'student' => 0, 'both' => 0];
        $people_per_page = [];
        $group_pages = $group_pages_used = 0;
        foreach ($pages as $page) {
            $id = $page['cid'];
            $c[$id]['pages_total'] = ($c[$id]['pages_total'] ?? 0) + 1;
            if ($page['len'] >= 200) {
                $c[$id]['pages'] = ($c[$id]['pages'] ?? 0) + 1;
            } elseif ($page['len'] == 0) {
                $c[$id]['placeholders'] = ($c[$id]['placeholders'] ?? 0) + 1;
            }
            $c[$id]['chars'] = ($c[$id]['chars'] ?? 0) + (int) $page['len'];
            if ($page['parent_id']) {
                $c[$id]['structured'] = true;
            }

            $roles = array_column($edits[$page['page_id']], 'role');
            $teacher = (bool) array_filter($roles, $is_teacher);
            $student = (bool) array_filter($roles, $is_student);
            if ($teacher && $student) {
                $page_mix['both']++;
            } elseif ($teacher) {
                $page_mix['teacher']++;
            } elseif ($student) {
                $page_mix['student']++;
            }
            if ($teacher && $page['len'] >= 200) {
                $c[$id]['teacher_provided'] = true;
            }
            $people_per_page[] = count(array_unique(array_column($edits[$page['page_id']], 'user_id')));

            $perm = $page['write_permission'];
            if (in_array($perm, ['tutor', 'dozent'], true)) {
                $c[$id]['teacher_only'] = true;
            } elseif (!in_array($perm, self::ROLE_PERMISSIONS, true)) {
                $c[$id]['group_pages'] = true;
                $group_pages++;
                foreach ($edits[$page['page_id']] as $edit) {
                    if (isset($members[$perm][$edit['user_id']])) {
                        $group_pages_used++;
                        break;
                    }
                }
            }
        }
        foreach (array_merge($pages, $versions) as $row) {
            $c[$row['cid']]['times'][] = (int) $row['t'];
            if ($is_student($row['role'])) {
                $c[$row['cid']]['writers'][$row['user_id']] = ($c[$row['cid']]['writers'][$row['user_id']] ?? 0) + 1;
            }
        }

        $provided_set = array_flip($sum['provided']);
        $profile = ['open' => 0, 'text' => 0, 'groups' => 0];
        $write_rate = $edits_per_writer = $weeks = [];
        $self_used = $semester_long = 0;
        foreach ($active_ids as $id) {
            $stage = $sum['stages'][$id];
            if (isset($provided_set[$id])) {
                $profile[!empty($c[$id]['group_pages']) ? 'groups' : (!empty($c[$id]['teacher_only']) ? 'text' : 'open')]++;
            }
            if (in_array($stage, ['C1', 'C2', 'D']) && empty($c[$id]['teacher_provided'])) {
                $self_used++;
            }
            $writers = $c[$id]['writers'] ?? [];
            if (($students[$id] ?? 0) >= DepthCalculator::MIN_STUDENTS && isset($provided_set[$id])) {
                $write_rate[] = count($writers) / $students[$id];
            }
            if ($writers) {
                $edits_per_writer[] = self::median(array_values($writers));
            }
            if (!empty($c[$id]['times'])) {
                $w = $this->weeks($c[$id]['times']);
                $weeks[] = $w;
                if ($w >= 3) {
                    $semester_long++;
                }
            }
        }
        $content_pages = array_values(array_filter(array_map(fn($row) => $row['pages'] ?? 0, $c)));

        $head = $this->usageHead($sum, [
            'A'  => _('Der Reiter Wiki ist eingeschaltet.'),
            'B'  => _('Lehrende haben mindestens 1 Seite mit mindestens 200 Zeichen Text (ohne Formatierung) angelegt oder bearbeitet.'),
            'Bplus' => _('Mindestens 1 Seite mit Schreibrecht für eine Teilnehmendengruppe. Dass alle schreiben dürfen, ist Standard und zählt nicht.'),
            'bplus_label' => _('mit Gruppenseiten'),
            'bplus_count' => $profile['groups'],
            'C1' => _('Mindestens 1 Studierender hat eine Seite angelegt oder bearbeitet.'),
            'C2' => _('Mindestens 50 % der Studierenden haben mindestens 1 Seite bearbeitet.'),
            'D'  => _('Mindestens 50 % der Studierenden haben in mindestens 3 verschiedenen Wochen bearbeitet.'),
            'notes' => ['B' => _('Bereitgestellt ohne „erreicht“ heißt: Lesen ist nicht messbar, nicht „ungenutzt“.')],
        ]);

        return $head + [
            'intro'   => _('Wiki-Seiten der Veranstaltung. Gemessen wird, ob Lehrende Seiten schreiben und wie sie die Rechte einrichten, wie viele Studierende mitschreiben und ob gemeinsam an Seiten gearbeitet wird.'),
            'details' => [[
                'title' => _('Wie werden Bearbeitungen gezählt?'),
                'rows'  => [
                    ['name' => _('Bearbeitungen'), 'text' => _('Stud.IP legt beim Speichern den vorigen Stand als Version ab, aber nur bei Wechsel der Person oder nach mehr als 30 Minuten. Gezählt werden also Bearbeitungssitzungen.')],
                    ['name' => _('Lesen'), 'text' => _('wird nicht gespeichert')],
                    ['name' => _('Rechte'), 'text' => _('Standard ist, dass alle schreiben dürfen. Bewusste Entscheidungen sind Schreibrecht nur für Lehrende (Lehrtext) oder für eine Gruppe (Gruppenseiten).')],
                ],
            ]],
            'panels' => [
                [
                    'title' => _('Rechteprofil'),
                    'sub'   => _('Bereitgestellte Wikis nach Einrichtung der Schreibrechte'),
                    'how'   => _('offen: nur Standardrechte; als Lehrtext: mindestens eine Seite nur für Lehrende beschreibbar, keine Gruppenseiten; mit Gruppenseiten: mindestens eine Seite mit Schreibrecht für eine Gruppe.'),
                    'basis' => array_sum($profile),
                    'bars'  => [
                        ['label' => _('offen'), 'count' => $profile['open']],
                        ['label' => _('als Lehrtext'), 'count' => $profile['text']],
                        ['label' => _('mit Gruppenseiten'), 'count' => $profile['groups']],
                    ],
                ],
                [
                    'title' => _('Größe'),
                    'sub'   => _('Veranstaltungen nach Zahl der Seiten mit Inhalt'),
                    'how'   => _('Seiten mit mindestens 200 Zeichen. Die Klassengrenzen sind vorläufig.'),
                    'basis' => count($content_pages),
                    'bars'  => self::classes($content_pages, [
                        _('1 Seite') => [1, 2], _('2–5') => [2, 6], _('6–20') => [6, 21], _('über 20') => [21, PHP_INT_MAX],
                    ]),
                ],
                [
                    'title' => _('Seiten nach Beteiligung'),
                    'sub'   => _('Wer hat an den Seiten geschrieben, über alle Bearbeitungen'),
                    'how'   => _('Alle Bearbeitungen einer Seite (Versionen und aktueller Stand). „gemeinsam“ heißt: mindestens eine Bearbeitung von Lehrenden und eine von Studierenden.'),
                    'basis' => array_sum($page_mix),
                    'bars'  => [
                        ['label' => _('nur Lehrende'), 'count' => $page_mix['teacher']],
                        ['label' => _('nur Studierende'), 'count' => $page_mix['student']],
                        ['label' => _('gemeinsam'), 'count' => $page_mix['both']],
                    ],
                ],
                [
                    'title' => _('Schreibquote'),
                    'sub'   => _('Anteil der Studierenden mit mindestens einer Bearbeitung'),
                    'how'   => _('Bereitgestellte Wikis in Veranstaltungen mit mindestens 5 Studierenden.'),
                    'basis' => count($write_rate),
                    'bars'  => self::classes($write_rate, self::quarterClasses()),
                ],
                [
                    'title' => _('Aktive Wochen'),
                    'sub'   => _('Wochen mit mindestens einer Bearbeitung'),
                    'how'   => _('Vorlesungszeit plus 4 Wochen, Bearbeitungen von allen.'),
                    'basis' => count($weeks),
                    'bars'  => self::classes($weeks, [
                        _('keine') => [0, 1], _('1–2 Wochen') => [1, 3], _('3–5 Wochen') => [3, 6], _('6 und mehr') => [6, PHP_INT_MAX],
                    ]),
                ],
            ],
            'mix'   => null,
            'facts' => [
                [
                    'title' => _('Inhalt'),
                    'items' => [
                        ['label' => _('Seiten mit Inhalt'), 'value' => self::number(array_sum($content_pages)), 'def' => _('mindestens 200 Zeichen ohne Formatierung')],
                        ['label' => _('leere Platzhalter'), 'value' => self::number(array_sum(array_map(fn($r) => $r['placeholders'] ?? 0, $c))), 'def' => _('entstehen durch Links auf noch nicht vorhandene Seiten')],
                        ['label' => _('Textumfang'), 'value' => self::number(array_sum(array_map(fn($r) => $r['chars'] ?? 0, $c))) . ' Zeichen', 'def' => _('alle Seiten, ohne Formatierung')],
                        ['label' => _('gegliedert'), 'value' => self::number(count(array_filter($c, fn($r) => !empty($r['structured'])))) . ' LV', 'def' => _('Wikis mit Unterseiten')],
                    ],
                ],
                [
                    'title' => _('Zusammenarbeit'),
                    'items' => [
                        ['label' => _('Bearbeitungen je schreibender Person'), 'value' => ($m = self::median($edits_per_writer)) === null ? '–' : self::number($m), 'def' => _('Median über die Veranstaltungen; 1 heißt „einmal beigetragen“')],
                        ['label' => _('Personen je Seite'), 'value' => ($m = self::median($people_per_page)) === null ? '–' : self::number($m), 'def' => _('Median der verschiedenen Bearbeitenden je Seite')],
                        ['label' => _('Gruppenseiten genutzt'), 'value' => self::percent($group_pages_used, $group_pages), 'def' => _('Gruppenseiten, auf denen ein Gruppenmitglied geschrieben hat')],
                    ],
                ],
                [
                    'title' => _('Nutzungsformen'),
                    'items' => [
                        ['label' => _('von Studierenden selbst genutzt'), 'value' => self::number($self_used) . ' LV', 'def' => _('Studierende schreiben, ohne dass Lehrende Inhalt angelegt haben')],
                        ['label' => _('semesterbegleitend'), 'value' => self::number($semester_long) . ' LV', 'def' => _('Bearbeitungen in mindestens 3 verschiedenen Wochen')],
                    ],
                ],
            ],
            'limits' => array_merge([
                ['head' => _('Lesen ist nicht messbar.'), 'text' => _('Ein reines Lese-Wiki erscheint ohne Nutzung; es ist „bereitgestellt, Lesen nicht messbar“, nicht „ungenutzt“.')],
                ['head' => _('Bearbeitungssitzungen:'), 'text' => _('Speicherungen derselben Person innerhalb von 30 Minuten ergeben eine Bearbeitung.')],
                ['head' => _('Gelöschte Seiten:'), 'text' => _('verschwinden samt ihren Versionen.')],
                ['head' => _('Kopierte Wikis:'), 'text' => _('Bearbeitende ohne Rolle in der Veranstaltung zählen weder als Lehrende noch als Studierende.')],
            ], self::generalLimits()),
        ];
    }
}
