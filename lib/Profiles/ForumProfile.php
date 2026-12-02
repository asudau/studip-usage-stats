<?php

namespace ElanEv\UsageStats\Profiles;

use DBManager;
use ElanEv\UsageStats\DepthCalculator;

/**
 * Steckbrief Forum (new forum since 6.1), criteria as agreed in docs/messkriterien.md.
 */
class ForumProfile extends ToolProfile
{
    private const IMPULSE_TYPES = ['Fragen', 'Aufgaben', 'Ideen', 'Vorstellung'];

    public function getKey(): string
    {
        return 'forum';
    }

    public function getData(): array
    {
        $sum = $this->stageSummary();
        $students = $this->calc->getStudents();
        $active_ids = array_keys(array_filter($sum['stages'], fn($s) => $s !== 'none'));
        $db = DBManager::get();
        $p = self::ids($active_ids);

        // discussions with opener role and type
        $discussions = $db->fetchAll(
            "SELECT d.`discussion_id`, t.`range_id` AS cid, d.`user_id`, d.`mkdate`,
                    COALESCE(dt.`name`, '') AS type,
                    su.`status` AS role
             FROM `forum_discussions` AS d
             JOIN `forum_topics` AS t ON t.`topic_id` = d.`topic_id`
             LEFT JOIN `forum_discussion_types` AS dt ON dt.`type_id` = d.`type_id`
             LEFT JOIN `seminar_user` AS su ON su.`Seminar_id` = t.`range_id` AND su.`user_id` = d.`user_id`
             WHERE t.`range_id` IN (:ids)",
            $p
        );
        $postings = $db->fetchAll(
            "SELECT p.`range_id` AS cid, p.`discussion_id`, p.`user_id`, p.`mkdate`, su.`status` AS role
             FROM `forum_postings` AS p
             LEFT JOIN `seminar_user` AS su ON su.`Seminar_id` = p.`range_id` AND su.`user_id` = p.`user_id`
             WHERE p.`range_id` IN (:ids)",
            $p
        );
        $readers = $db->fetchPairs(
            "SELECT t.`range_id`, COUNT(DISTINCT r.`user_id`)
             FROM `forum_posting_reads` AS r
             JOIN `forum_discussions` AS d ON d.`discussion_id` = r.`discussion_id`
             JOIN `forum_topics` AS t ON t.`topic_id` = d.`topic_id`
             " . self::studentJoin('t.`range_id`', 'r.`user_id`') . "
             WHERE t.`range_id` IN (:ids)
             GROUP BY t.`range_id`",
            $p
        );
        $reactors = $db->fetchPairs(
            "SELECT p.`range_id`, COUNT(DISTINCT re.`user_id`)
             FROM `forum_posting_reactions` AS re
             JOIN `forum_postings` AS p ON p.`posting_id` = re.`posting_id`
             " . self::studentJoin('p.`range_id`', 're.`user_id`') . "
             WHERE p.`range_id` IN (:ids)
             GROUP BY p.`range_id`",
            $p
        );
        $subscribers = $db->fetchPairs(
            "SELECT s.`range_id`, COUNT(DISTINCT s.`user_id`)
             FROM `forum_subscriptions` AS s
             " . self::studentJoin('s.`range_id`', 's.`user_id`') . "
             WHERE s.`range_id` IN (:ids)
             GROUP BY s.`range_id`",
            $p
        );
        $categories = $db->fetchPairs(
            "SELECT `range_id`, COUNT(*) FROM `forum_categories` WHERE `range_id` IN (:ids) GROUP BY `range_id`",
            $p
        );
        $topics = $db->fetchAll(
            "SELECT t.`topic_id`, t.`range_id` AS cid,
                    (SELECT COUNT(*) FROM `forum_topics_issues` AS i WHERE i.`topic_id` = t.`topic_id`) AS linked,
                    (SELECT COUNT(*) FROM `forum_discussions` AS d WHERE d.`topic_id` = t.`topic_id`) AS discussions
             FROM `forum_topics` AS t WHERE t.`range_id` IN (:ids)",
            $p
        );

        $is_teacher = fn($role) => in_array($role, ['dozent', 'tutor'], true);
        $is_student = fn($role) => in_array($role, ['autor', 'user'], true);

        // per course
        $c = [];
        $opener = [];
        foreach ($discussions as $d) {
            $id = $d['cid'];
            $opener[$d['discussion_id']] = $d;
            $c[$id]['discussions'] = ($c[$id]['discussions'] ?? 0) + 1;
            if ($is_teacher($d['role'])) {
                $c[$id]['teacher_discussions'] = ($c[$id]['teacher_discussions'] ?? 0) + 1;
                if (in_array($d['type'], self::IMPULSE_TYPES, true)) {
                    $c[$id]['impulses'] = true;
                }
            } elseif ($is_student($d['role'])) {
                $c[$id]['student_discussions'] = ($c[$id]['student_discussions'] ?? 0) + 1;
            }
        }
        $per_discussion = [];
        foreach ($postings as $row) {
            $id = $row['cid'];
            $c[$id]['postings'] = ($c[$id]['postings'] ?? 0) + 1;
            $c[$id]['times'][] = (int) $row['mkdate'];
            if ($is_teacher($row['role'])) {
                $c[$id]['teacher_postings'] = ($c[$id]['teacher_postings'] ?? 0) + 1;
            } elseif ($is_student($row['role'])) {
                $c[$id]['student_postings'] = ($c[$id]['student_postings'] ?? 0) + 1;
                $c[$id]['writers'][$row['user_id']] = true;
            }
            $per_discussion[$row['discussion_id']][] = $row;
        }

        // dialog per discussion
        $answered = $exchange = $impulse_ok = $teacher_opened = 0;
        $posts_per_discussion = [];
        foreach ($opener as $did => $d) {
            $rows = $per_discussion[$did] ?? [];
            $posts_per_discussion[] = count($rows);
            $others = array_filter($rows, fn($r) => $r['user_id'] !== $d['user_id']);
            if ($others) {
                $answered++;
            }
            $student_writers = array_unique(array_column(array_filter($rows, fn($r) => $is_student($r['role'])), 'user_id'));
            if (count($student_writers) >= 2) {
                $exchange++;
            }
            if ($is_teacher($d['role'])) {
                $teacher_opened++;
                if (array_filter($others, fn($r) => $is_student($r['role']))) {
                    $impulse_ok++;
                }
            }
        }

        // provided by lecturers (same rule as the stage B): discussion, category or hand-made topic
        $manual_topics = [];
        foreach ($topics as $t) {
            if (!$t['linked']) {
                $manual_topics[$t['cid']] = true;
            }
        }
        $teacher_provided = [];
        foreach ($active_ids as $id) {
            if (!empty($c[$id]['teacher_discussions']) || !empty($categories[$id]) || isset($manual_topics[$id])) {
                $teacher_provided[$id] = true;
            }
        }

        $impulses = count(array_filter($sum['provided'], fn($id) => !empty($c[$id]['impulses'])));
        $only_reading = $writing = $self_used = 0;
        $write_rate = $weeks = [];
        $react_n = $subscribe_n = $student_total = 0;
        $semester_long = 0;
        foreach ($active_ids as $id) {
            $stage = $sum['stages'][$id];
            $writers = count($c[$id]['writers'] ?? []);
            if (in_array($stage, ['C1', 'C2', 'D'])) {
                if ($writers > 0) {
                    $writing++;
                } else {
                    $only_reading++;
                }
                if (!isset($teacher_provided[$id])) {
                    $self_used++;
                }
            }
            if (!empty($c[$id]['postings'])) {
                $w = $this->weeks($c[$id]['times']);
                $weeks[] = $w;
                if ($w >= 3) {
                    $semester_long++;
                }
            }
            if ($students[$id] >= DepthCalculator::MIN_STUDENTS && in_array($stage, ['B', 'C1', 'C2', 'D'])) {
                $write_rate[] = $writers / $students[$id];
                $react_n += (int) ($reactors[$id] ?? 0);
                $subscribe_n += (int) ($subscribers[$id] ?? 0);
                $student_total += $students[$id];
            }
        }

        $type_counts = [];
        foreach (array_merge(self::IMPULSE_TYPES, ['Organisation', 'Regeln', '']) as $name) {
            $type_counts[$name] = 0;
        }
        foreach ($discussions as $d) {
            $type_counts[$d['type']] = ($type_counts[$d['type']] ?? 0) + 1;
        }

        $linked_topics = array_filter($topics, fn($t) => $t['linked'] > 0);
        $linked_courses = count(array_unique(array_column($linked_topics, 'cid')));
        $linked_used = count(array_filter($linked_topics, fn($t) => $t['discussions'] > 0));

        $posting_counts = array_values(array_filter(array_map(fn($row) => $row['postings'] ?? 0, $c)));
        $sum_of = fn($key) => array_sum(array_map(fn($row) => $row[$key] ?? 0, $c));

        $head = $this->usageHead($sum, [
            'A'  => _('Der Reiter Forum ist eingeschaltet.'),
            'B'  => _('Lehrende haben mindestens eine Diskussion eröffnet, eine Kategorie angelegt oder ein Thema von Hand angelegt (nicht aus dem Ablaufplan, nicht zusammen mit der Diskussion eines Studierenden entstanden).'),
            'Bplus' => _('Lehrende haben mindestens eine Diskussion vom Typ Fragen, Aufgaben, Ideen oder Vorstellung eröffnet.'),
            'bplus_label' => _('mit Diskussionsimpulsen'),
            'bplus_count' => $impulses,
            'C1' => _('Mindestens 1 Studierender hat eine Diskussion gelesen (geöffnet) oder etwas geschrieben.'),
            'C2' => _('Mindestens 50 % der Studierenden haben gelesen oder geschrieben.'),
            'D'  => _('Ab 3 Diskussionen: mindestens 50 % der Studierenden haben je mindestens 50 % der Diskussionen geöffnet, oder mindestens 25 % der Studierenden haben geschrieben.'),
            'notes' => ['C1' => _('Erreicht ohne Bereitstellung heißt: von Studierenden selbst genutzt.')],
        ]);

        return $head + [
            'intro'   => _('Diskussionen in Themen und Kategorien. Gemessen wird, ob Lehrende das Forum gestalten und Impulse geben, wie viele Studierende lesen und schreiben und ob ein Austausch entsteht.'),
            'details' => [[
                'title' => _('Was zählt als Lesen und Schreiben?'),
                'rows'  => [
                    ['name' => _('Lesen'), 'text' => _('Stud.IP speichert je Person und Diskussion, bis zu welchem Beitrag gelesen wurde. „Gelesen“ heißt hier: die Diskussion wurde geöffnet.')],
                    ['name' => _('Schreiben'), 'text' => _('Diskussion eröffnet oder Beitrag geschrieben. Anonyme Beiträge zählen als studentisch, wenn die Person Studierende ist.')],
                    ['name' => _('Diskussionsimpulse'), 'text' => _('Diskussionstypen Fragen, Aufgaben, Ideen und Vorstellung. Organisation, Regeln und Diskussionen ohne Typ zählen nicht.')],
                ],
            ]],
            'panels' => [
                [
                    'title' => _('Größe'),
                    'sub'   => _('Veranstaltungen nach Zahl der Beiträge'),
                    'how'   => _('Alle Beiträge der Veranstaltung, von Lehrenden und Studierenden. Die Klassengrenzen sind vorläufig.'),
                    'basis' => count($posting_counts),
                    'bars'  => self::classes($posting_counts, [
                        _('1–10') => [1, 11], _('11–50') => [11, 51], _('51–200') => [51, 201], _('über 200') => [201, PHP_INT_MAX],
                    ]),
                ],
                [
                    'title' => _('Schreibquote'),
                    'sub'   => _('Anteil der Studierenden mit mindestens einem Beitrag'),
                    'how'   => _('Je Veranstaltung mit bereitgestelltem oder genutztem Forum und mindestens 5 Studierenden. Typisch sind eher 10–30 %.'),
                    'basis' => count($write_rate),
                    'bars'  => self::classes($write_rate, self::quarterClasses()),
                ],
                [
                    'title' => _('Diskussionstypen'),
                    'sub'   => _('Alle Diskussionen nach ihrem Typ'),
                    'how'   => _('Der Typ ist beim Eröffnen optional. „ohne Typ“ heißt: keine Angabe.'),
                    'basis' => count($discussions),
                    'bars'  => array_map(fn($name, $n) => ['label' => $name === '' ? _('ohne Typ') : $name, 'count' => $n], array_keys($type_counts), $type_counts),
                ],
                [
                    'title' => _('Aktive Wochen'),
                    'sub'   => _('Wochen mit mindestens einem neuen Beitrag'),
                    'how'   => _('Vorlesungszeit plus 4 Wochen. Gemessen am Schreiben; beim Lesen speichert Stud.IP nur den letzten Zeitpunkt.'),
                    'basis' => count($weeks),
                    'bars'  => self::classes($weeks, [
                        _('keine') => [0, 1], _('1–2 Wochen') => [1, 3], _('3–5 Wochen') => [3, 6], _('6 und mehr') => [6, PHP_INT_MAX],
                    ]),
                ],
            ],
            'mix'   => null,
            'facts' => [
                [
                    'title' => _('Nutzungsformen'),
                    'items' => [
                        ['label' => _('Studierende schreiben'), 'value' => self::number($writing) . ' LV', 'def' => _('erreicht, mit mindestens einem Beitrag von Studierenden')],
                        ['label' => _('nur mitgelesen'), 'value' => self::number($only_reading) . ' LV', 'def' => _('erreicht, aber kein Beitrag von Studierenden')],
                        ['label' => _('von Studierenden selbst genutzt'), 'value' => self::number($self_used) . ' LV', 'def' => _('erreicht, ohne dass Lehrende etwas angelegt haben')],
                        ['label' => _('semesterbegleitend'), 'value' => self::number($semester_long) . ' LV', 'def' => _('Beiträge in mindestens 3 verschiedenen Wochen')],
                    ],
                ],
                [
                    'title' => _('Inhalt'),
                    'items' => [
                        ['label' => _('Diskussionen von Lehrenden / Studierenden'), 'value' => self::number($sum_of('teacher_discussions')) . ' / ' . self::number($sum_of('student_discussions')),
                         'def' => _('eröffnete Diskussionen')],
                        ['label' => _('Beiträge von Lehrenden / Studierenden'), 'value' => self::number($sum_of('teacher_postings')) . ' / ' . self::number($sum_of('student_postings')),
                         'def' => _('einschließlich der Eröffnungsbeiträge')],
                        ['label' => _('Beiträge je Diskussion (Median)'), 'value' => ($m = self::median($posts_per_discussion)) === null ? '–' : self::number($m),
                         'def' => _('entstehen Diskussionen oder bleibt es bei Einzelfragen?')],
                        ['label' => _('Kategorien / Themen von Hand'), 'value' => self::number(array_sum($categories)) . ' / ' . self::number(count(array_filter($topics, fn($t) => !$t['linked']))),
                         'def' => _('Struktur, die Lehrende anlegen')],
                    ],
                ],
                [
                    'title' => _('Dialog'),
                    'items' => [
                        ['label' => _('Antwortquote'), 'value' => self::percent($answered, count($discussions)), 'def' => _('Diskussionen mit mindestens einer Antwort einer anderen Person')],
                        ['label' => _('Austausch unter Studierenden'), 'value' => self::percent($exchange, count($discussions)), 'def' => _('Diskussionen mit mindestens zwei verschiedenen schreibenden Studierenden')],
                        ['label' => _('Impuls funktioniert'), 'value' => self::percent($impulse_ok, $teacher_opened), 'def' => _('von Lehrenden eröffnete Diskussionen, auf die Studierende geantwortet haben')],
                    ],
                ],
                [
                    'title' => _('Beteiligung'),
                    'items' => [
                        ['label' => _('Studierende mit Reaktion'), 'value' => self::percent($react_n, $student_total), 'def' => _('mindestens eine Emoji-Reaktion; Veranstaltungen mit mindestens 5 Studierenden')],
                        ['label' => _('Studierende mit Abonnement'), 'value' => self::percent($subscribe_n, $student_total), 'def' => _('Forum, Thema oder Diskussion abonniert')],
                        ['label' => _('Lesende Studierende'), 'value' => self::number(array_sum($readers)), 'def' => _('Personen, die mindestens eine Diskussion geöffnet haben')],
                    ],
                ],
                [
                    'title' => _('Verknüpfung mit dem Ablaufplan'),
                    'items' => [
                        ['label' => _('LV mit Themen aus dem Ablaufplan'), 'value' => self::number($linked_courses), 'def' => _('Forum enthält automatisch angelegte Sitzungsthemen')],
                        ['label' => _('davon genutzt'), 'value' => self::percent($linked_used, count($linked_topics)), 'def' => _('verknüpfte Themen mit mindestens einer Diskussion')],
                    ],
                ],
            ],
            'limits' => array_merge([
                ['head' => _('Aufrufzähler:'), 'text' => _('wird nicht verwendet: ohne Person, inklusive Lehrende und Mehrfachaufrufe.')],
                ['head' => _('„Gelesen“ heißt geöffnet.'), 'text' => _('Ob jemand wirklich gelesen hat, ist unbekannt.')],
                ['head' => _('Ersteller von Themen:'), 'text' => _('Themen speichern keine Ersteller; das wird indirekt erschlossen.')],
                ['head' => _('Altes Forum:'), 'text' => _('Für Semester vor der Umstellung auf 6.1 hängt das Ergebnis von der Datenmigration ab.')],
                ['head' => _('Bewusst nicht erfasst:'), 'text' => _('Betreuungsquote und Antwortzeit der Lehrenden.')],
            ], self::generalLimits()),
        ];
    }
}
