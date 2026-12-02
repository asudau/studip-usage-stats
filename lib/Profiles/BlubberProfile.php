<?php

namespace ElanEv\UsageStats\Profiles;

use DBManager;
use ElanEv\UsageStats\DepthCalculator;

/**
 * Steckbrief Blubber, criteria as agreed in docs/messkriterien.md.
 */
class BlubberProfile extends ToolProfile
{
    public function getKey(): string
    {
        return 'blubber';
    }

    public function getData(): array
    {
        $sum = $this->stageSummary();
        $students = $this->calc->getStudents();
        $active_ids = array_keys(array_filter($sum['stages'], fn($s) => $s !== 'none'));
        $db = DBManager::get();
        $p = self::ids($active_ids);

        $threads = $db->fetchAll(
            "SELECT t.`thread_id`, t.`context_id` AS cid, t.`user_id`, t.`mkdate`,
                    COALESCE(t.`content`, '') <> '' AS has_content,
                    t.`display_class` = 'BlubberStatusgruppeThread' AS group_chat,
                    su.`status` AS role
             FROM `blubber_threads` AS t
             LEFT JOIN `seminar_user` AS su ON su.`Seminar_id` = t.`context_id` AND su.`user_id` = t.`user_id`
             WHERE t.`context_type` = 'course' AND t.`context_id` IN (:ids) AND t.`external_contact` = 0",
            $p
        );
        $comments = $db->fetchAll(
            "SELECT t.`context_id` AS cid, c.`thread_id`, c.`user_id`, c.`mkdate`, su.`status` AS role
             FROM `blubber_comments` AS c
             JOIN `blubber_threads` AS t ON t.`thread_id` = c.`thread_id`
             LEFT JOIN `seminar_user` AS su ON su.`Seminar_id` = t.`context_id` AND su.`user_id` = c.`user_id`
             WHERE t.`context_type` = 'course' AND t.`context_id` IN (:ids) AND c.`external_contact` = 0
             ORDER BY c.`mkdate`",
            $p
        );

        $is_teacher = fn($role) => in_array($role, ['dozent', 'tutor'], true);
        $is_student = fn($role) => in_array($role, ['autor', 'user'], true);

        // messages = comments plus opening texts of own threads, per thread in time order
        $messages = [];
        $c = [];
        $group_chats = $group_chats_used = $teacher_threads = 0;
        foreach ($threads as $t) {
            $id = $t['cid'];
            if ($t['group_chat']) {
                $group_chats++;
                $c[$id]['group_chats'] = true;
            }
            if ($t['has_content']) {
                $messages[$t['thread_id']][] = ['user_id' => $t['user_id'], 'role' => $t['role'], 'mkdate' => (int) $t['mkdate'], 'cid' => $id];
                if ($is_teacher($t['role'])) {
                    $teacher_threads++;
                    $c[$id]['teacher_threads'] = true;
                } elseif ($is_student($t['role'])) {
                    $c[$id]['student_threads'] = ($c[$id]['student_threads'] ?? 0) + 1;
                }
            }
        }
        foreach ($comments as $row) {
            $messages[$row['thread_id']][] = ['user_id' => $row['user_id'], 'role' => $row['role'], 'mkdate' => (int) $row['mkdate'], 'cid' => $row['cid']];
        }
        $group_thread = array_column(array_filter($threads, fn($t) => $t['group_chat']), 'thread_id', 'thread_id');

        $impulse_ok = $impulse_all = $exchange = $threads_with_messages = 0;
        foreach ($messages as $thread_id => $list) {
            usort($list, fn($a, $b) => $a['mkdate'] <=> $b['mkdate']);
            $threads_with_messages++;
            if (isset($group_thread[$thread_id])) {
                $group_chats_used++;
            }
            $first_teacher = null;
            $student_writers = [];
            foreach ($list as $m) {
                $id = $m['cid'];
                $c[$id]['messages'] = ($c[$id]['messages'] ?? 0) + 1;
                $c[$id]['times'][] = $m['mkdate'];
                if ($is_teacher($m['role'])) {
                    $c[$id]['teacher_messages'] = ($c[$id]['teacher_messages'] ?? 0) + 1;
                    $first_teacher ??= $m['mkdate'];
                } elseif ($is_student($m['role'])) {
                    $c[$id]['student_messages'] = ($c[$id]['student_messages'] ?? 0) + 1;
                    $c[$id]['writers'][$m['user_id']] = ($c[$id]['writers'][$m['user_id']] ?? 0) + 1;
                    $student_writers[$m['user_id']] = true;
                }
            }
            if ($first_teacher !== null) {
                $impulse_all++;
                foreach ($list as $m) {
                    if ($is_student($m['role']) && $m['mkdate'] > $first_teacher) {
                        $impulse_ok++;
                        break;
                    }
                }
            }
            if (count($student_writers) >= 2) {
                $exchange++;
            }
        }

        $provided_set = array_flip($sum['provided']);
        $write_rate = $per_writer = $weeks = [];
        $self_used = $semester_long = 0;
        foreach ($active_ids as $id) {
            $writers = $c[$id]['writers'] ?? [];
            if (($students[$id] ?? 0) >= DepthCalculator::MIN_STUDENTS && (isset($provided_set[$id]) || $writers)) {
                $write_rate[] = count($writers) / $students[$id];
            }
            if ($writers) {
                $per_writer[] = self::median(array_values($writers));
                if (empty($c[$id]['teacher_messages'])) {
                    $self_used++;
                }
            }
            if (!empty($c[$id]['times'])) {
                $w = $this->weeks($c[$id]['times']);
                $weeks[] = $w;
                if ($w >= 3) {
                    $semester_long++;
                }
            }
        }
        $message_counts = array_values(array_filter(array_map(fn($r) => $r['messages'] ?? 0, $c)));
        $total = fn($key) => array_sum(array_map(fn($r) => is_array($r[$key] ?? 0) ? 0 : ($r[$key] ?? 0), $c));

        $head = $this->usageHead($sum, [
            'A'  => _('Der Reiter Blubber ist eingeschaltet.'),
            'B'  => _('Lehrende haben mindestens 1 Nachricht geschrieben oder einen eigenen Thread eröffnet. Der automatisch angelegte Standard-Thread zählt nicht.'),
            'C1' => _('Mindestens 1 Studierender hat eine Nachricht geschrieben oder einen Thread eröffnet.'),
            'C2' => _('Mindestens 25 % der Studierenden haben geschrieben.'),
            'D'  => _('Mindestens 25 % der Studierenden haben in mindestens 3 verschiedenen Wochen geschrieben.'),
            'notes' => [
                'C2' => _('25 % statt 50 %: in einem Chat schreibt selten mehr als ein Viertel, und kein messbares Lesen fängt die Breite auf.'),
                'B'  => _('Eine Stufe „aktivierend“ gibt es nicht: Blubber ist von Natur aus dialogisch.'),
            ],
        ]);

        return $head + [
            'intro'   => _('Der Messenger der Veranstaltung. Gemessen wird, ob Lehrende dort schreiben, wie viele Studierende mitschreiben und ob ein Austausch entsteht.'),
            'details' => [[
                'title' => _('Was zählt als Nachricht?'),
                'rows'  => [
                    ['name' => _('Nachrichten'), 'text' => _('Kommentare in Threads und Anfangstexte eigener Threads. Nachrichten externer Kontakte zählen nicht.')],
                    ['name' => _('Standard-Thread'), 'text' => _('entsteht automatisch beim ersten Öffnen und zählt nie als Inhalt, nur seine Nachrichten.')],
                    ['name' => _('Gruppen-Chats'), 'text' => _('schalten Lehrende in der Gruppenverwaltung ein.')],
                ],
            ]],
            'panels' => [
                [
                    'title' => _('Größe'),
                    'sub'   => _('Veranstaltungen nach Zahl der Nachrichten'),
                    'how'   => _('Alle Nachrichten der Veranstaltung. Die Klassengrenzen sind vorläufig.'),
                    'basis' => count($message_counts),
                    'bars'  => self::classes($message_counts, [
                        _('1–10') => [1, 11], _('11–50') => [11, 51], _('51–200') => [51, 201], _('über 200') => [201, PHP_INT_MAX],
                    ]),
                ],
                [
                    'title' => _('Schreibquote'),
                    'sub'   => _('Anteil der Studierenden mit mindestens einer Nachricht'),
                    'how'   => _('Veranstaltungen mit bereitgestelltem oder genutztem Blubber und mindestens 5 Studierenden.'),
                    'basis' => count($write_rate),
                    'bars'  => self::classes($write_rate, self::quarterClasses()),
                ],
                [
                    'title' => _('Aktive Wochen'),
                    'sub'   => _('Wochen mit mindestens einer Nachricht'),
                    'how'   => _('Vorlesungszeit plus 4 Wochen, Nachrichten von allen.'),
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
                        ['label' => _('Nachrichten von Lehrenden / Studierenden'), 'value' => self::number($total('teacher_messages')) . ' / ' . self::number($total('student_messages')), 'def' => _('Kommentare und Anfangstexte')],
                        ['label' => _('eigene Threads von Lehrenden / Studierenden'), 'value' => self::number($teacher_threads) . ' / ' . self::number($total('student_threads')), 'def' => _('Threads mit Anfangstext')],
                        ['label' => _('Nachrichten je schreibender Person'), 'value' => ($m = self::median($per_writer)) === null ? '–' : self::number($m), 'def' => _('Median über die Veranstaltungen')],
                    ],
                ],
                [
                    'title' => _('Dialog'),
                    'items' => [
                        ['label' => _('Impuls funktioniert'), 'value' => self::percent($impulse_ok, $impulse_all), 'def' => _('Threads mit Nachricht von Lehrenden, in denen danach Studierende antworten')],
                        ['label' => _('Austausch unter Studierenden'), 'value' => self::percent($exchange, $threads_with_messages), 'def' => _('Threads mit Nachrichten von mindestens zwei verschiedenen Studierenden')],
                        ['label' => _('von Studierenden selbst genutzt'), 'value' => self::number($self_used) . ' LV', 'def' => _('Studierende schreiben, Lehrende nicht')],
                    ],
                ],
                [
                    'title' => _('Gruppen-Chats und Zeit'),
                    'items' => [
                        ['label' => _('Gruppen-Chats'), 'value' => self::number($group_chats), 'def' => sprintf(_('eingerichtet; davon mit mindestens einer Nachricht: %s'), self::percent($group_chats_used, $group_chats))],
                        ['label' => _('semesterbegleitend'), 'value' => self::number($semester_long) . ' LV', 'def' => _('Nachrichten in mindestens 3 verschiedenen Wochen')],
                    ],
                ],
            ],
            'limits' => array_merge([
                ['head' => _('Lesen ist nicht messbar.'), 'text' => _('Ein Chat, den Studierende nur mitlesen, erscheint ohne Nutzung.')],
                ['head' => _('Gelöschte Gruppen:'), 'text' => _('Wird eine Gruppe gelöscht oder ihr Chat abgeschaltet, verschwinden Thread und Nachrichten.')],
                ['head' => _('Externe Kontakte:'), 'text' => _('zählen weder als Lehrende noch als Studierende.')],
                ['head' => _('Bewusst nicht erfasst:'), 'text' => _('Erwähnungen und Hashtags.')],
            ], self::generalLimits()),
        ];
    }
}
