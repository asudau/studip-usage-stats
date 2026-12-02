<?php

namespace ElanEv\UsageStats\Profiles;

use DBManager;

/**
 * Steckbrief Terminvergabe, criteria as agreed in docs/messkriterien.md (absolute thresholds).
 */
class ConsultationProfile extends ToolProfile
{
    public function getKey(): string
    {
        return 'consultation';
    }

    public function getData(): array
    {
        $sum = $this->stageSummary();
        $active_ids = array_keys(array_filter($sum['stages'], fn($s) => $s !== 'none'));
        $db = DBManager::get();
        $p = self::ids($active_ids);

        $blocks = $db->fetchAll(
            "SELECT b.`block_id`, b.`range_id` AS cid, b.`size`, b.`require_reason`,
                    (SELECT COUNT(*) FROM `consultation_responsibilities` AS r
                     WHERE r.`block_id` = b.`block_id` AND r.`range_type` = 'statusgroup') AS group_responsible,
                    (SELECT COUNT(*) FROM `consultation_slots` AS s WHERE s.`block_id` = b.`block_id`) AS slots
             FROM `consultation_blocks` AS b
             WHERE b.`range_type` = 'course' AND b.`range_id` IN (:ids)",
            $p
        );
        $slots = $db->fetchAll(
            "SELECT b.`range_id` AS cid, s.`start_time`
             FROM `consultation_slots` AS s JOIN `consultation_blocks` AS b ON b.`block_id` = s.`block_id`
             WHERE b.`range_type` = 'course' AND b.`range_id` IN (:ids)",
            $p
        );
        $bookings = $db->fetchAll(
            "SELECT b.`range_id` AS cid, COUNT(*) AS bookings, COUNT(DISTINCT bk.`user_id`) AS persons
             FROM `consultation_bookings` AS bk
             JOIN `consultation_slots` AS s ON s.`slot_id` = bk.`slot_id`
             JOIN `consultation_blocks` AS b ON b.`block_id` = s.`block_id`
             " . self::studentJoin('b.`range_id`', 'bk.`user_id`') . "
             WHERE b.`range_type` = 'course' AND b.`range_id` IN (:ids)
             GROUP BY b.`range_id`",
            $p
        );
        $all_bookings = $db->fetchPairs(
            "SELECT b.`range_id`, COUNT(*)
             FROM `consultation_bookings` AS bk
             JOIN `consultation_slots` AS s ON s.`slot_id` = bk.`slot_id`
             JOIN `consultation_blocks` AS b ON b.`block_id` = s.`block_id`
             WHERE b.`range_type` = 'course' AND b.`range_id` IN (:ids)
             GROUP BY b.`range_id`",
            $p
        );
        $cleanup = (int) $db->fetchColumn(
            "SELECT COUNT(*) FROM `config_values`
             WHERE `field` = 'CONSULTATION_GARBAGE_COLLECT' AND `value` = '1' AND `range_id` IN (:ids)",
            $p
        );

        $places = [];
        $with_slots = array_filter($blocks, fn($b) => $b['slots'] > 0);
        foreach ($with_slots as $b) {
            $places[$b['cid']] = ($places[$b['cid']] ?? 0) + $b['slots'] * max(1, (int) $b['size']);
        }
        $usage = array_column($bookings, null, 'cid');

        $load = [];
        foreach ($places as $id => $n) {
            $load[] = min(1, ($all_bookings[$id] ?? 0) / $n);
        }

        [$start, $end] = $this->calc->getActivityWindow();
        $slot_times = [];
        foreach ($slots as $row) {
            $slot_times[$row['cid']][] = (int) $row['start_time'];
        }
        $weeks = [];
        $spread = $bundled = 0;
        foreach ($slot_times as $id => $times) {
            $w = $this->weeks($times);
            $weeks[] = $w;
            if ($w >= 3) {
                $spread++;
            }
            $all_weeks = array_unique(array_map(fn($t) => intdiv($t - $start, 604800), $times));
            if (count($all_weeks) <= 1) {
                $bundled++;
            }
        }

        $n_blocks = count($with_slots);
        $head = $this->usageHead($sum, [
            'A'  => _('Der Reiter Terminvergabe ist eingeschaltet.'),
            'B'  => _('Mindestens 1 Terminblock mit mindestens 1 buchbaren Termin.'),
            'C1' => _('Mindestens 1 Studierender hat gebucht.'),
            'C2' => _('Mindestens 5 verschiedene Studierende haben gebucht.'),
            'D'  => _('Mindestens 20 Buchungen im Semester.'),
            'notes' => [
                'C2' => _('Absolute Zahlen statt Anteilen: die Nutzung hängt am Zweck (Sprechstunde oder Pflichttermin), nicht an der Größe der Veranstaltung.'),
                'B'  => _('Eine Stufe „aktivierend“ gibt es nicht: ein Terminangebot lädt immer zur Buchung ein.'),
            ],
        ]);

        return $head + [
            'intro'   => _('Buchbare Termine wie Sprechstunden, Referatsbesprechungen oder Prüfungstermine. Gemessen wird, ob Lehrende Termine anbieten, wie sie gestaltet sind und wie viele gebucht werden.'),
            'details' => [[
                'title' => _('Was wird gezählt?'),
                'rows'  => [
                    ['name' => _('Buchungen'), 'text' => _('bestehende Buchungen von Studierenden; abgesagte Buchungen werden gelöscht und fehlen. Reservierungen durch Lehrende zählen wie eigene Buchungen.')],
                    ['name' => _('Nicht gezählt'), 'text' => _('persönliche Sprechstunden außerhalb von Veranstaltungen')],
                ],
            ]],
            'panels' => [
                [
                    'title' => _('Buchende Studierende'),
                    'sub'   => _('Veranstaltungen nach Zahl der verschiedenen buchenden Studierenden'),
                    'how'   => _('Absolute Zahl verschiedener Studierender mit mindestens einer Buchung.'),
                    'basis' => count($places),
                    'bars'  => self::classes(array_map(fn($id) => (int) ($usage[$id]['persons'] ?? 0), array_keys($places)), [
                        _('keine') => [0, 1], _('1–4') => [1, 5], _('5–19') => [5, 20], _('20 und mehr') => [20, PHP_INT_MAX],
                    ]),
                ],
                [
                    'title' => _('Buchungen'),
                    'sub'   => _('Veranstaltungen nach Zahl der Buchungen von Studierenden'),
                    'how'   => _('Absolute Zahl bestehender Buchungen.'),
                    'basis' => count($places),
                    'bars'  => self::classes(array_map(fn($id) => (int) ($usage[$id]['bookings'] ?? 0), array_keys($places)), [
                        _('keine') => [0, 1], _('1–4') => [1, 5], _('5–19') => [5, 20], _('20–49') => [20, 50], _('50 und mehr') => [50, PHP_INT_MAX],
                    ]),
                ],
                [
                    'title' => _('Auslastung'),
                    'sub'   => _('Gebuchte Plätze ÷ angebotene Plätze'),
                    'how'   => _('Plätze = Termine × Personen je Termin. Die einzige Quote hier, weil sie das Angebot beschreibt, nicht die Studierenden.'),
                    'basis' => count($load),
                    'bars'  => self::classes($load, self::quarterClasses()),
                ],
                [
                    'title' => _('Aktive Wochen'),
                    'sub'   => _('Wochen mit angebotenen Terminen'),
                    'how'   => _('Vorlesungszeit plus 4 Wochen, gemessen an den Terminzeitpunkten.'),
                    'basis' => count($weeks),
                    'bars'  => self::classes($weeks, [
                        _('keine') => [0, 1], _('1–2 Wochen') => [1, 3], _('3–5 Wochen') => [3, 6], _('6 und mehr') => [6, PHP_INT_MAX],
                    ]),
                ],
            ],
            'mix'   => null,
            'facts' => [
                [
                    'title' => _('Gestaltung'),
                    'items' => [
                        ['label' => _('Gruppentermine'), 'value' => self::percent(count(array_filter($with_slots, fn($b) => $b['size'] > 1)), $n_blocks), 'def' => _('Blöcke mit mehr als einer Person je Termin')],
                        ['label' => _('Grund verpflichtend'), 'value' => self::percent(count(array_filter($with_slots, fn($b) => $b['require_reason'] === 'yes')), $n_blocks), 'def' => _('Blöcke, bei denen ein Grund angegeben werden muss')],
                        ['label' => _('Gruppe zuständig'), 'value' => self::percent(count(array_filter($with_slots, fn($b) => $b['group_responsible'] > 0)), $n_blocks), 'def' => _('Blöcke mit Zuständigkeit einer Teilnehmendengruppe')],
                    ],
                ],
                [
                    'title' => _('Umfang'),
                    'items' => [
                        ['label' => _('Terminblöcke'), 'value' => self::number($n_blocks), 'def' => _('mit mindestens einem Termin')],
                        ['label' => _('angebotene Plätze'), 'value' => self::number(array_sum($places)), 'def' => _('Termine × Personen je Termin')],
                        ['label' => _('Buchungen / buchende Studierende'), 'value' => self::number(array_sum(array_column($bookings, 'bookings'))) . ' / ' . self::number(array_sum(array_column($bookings, 'persons'))), 'def' => _('Summe über die Veranstaltungen')],
                    ],
                ],
                [
                    'title' => _('Zeit und Aufräumen'),
                    'items' => [
                        ['label' => _('semesterbegleitend'), 'value' => self::number($spread) . ' LV', 'def' => _('Termine in mindestens 3 verschiedenen Wochen')],
                        ['label' => _('einmalig gebündelt'), 'value' => self::number($bundled) . ' LV', 'def' => _('alle Termine in höchstens einer Woche')],
                        ['label' => _('automatisches Aufräumen an'), 'value' => self::number($cleanup) . ' LV', 'def' => _('dort fehlen alte Termine samt Buchungen; für frühere Semester helfen nur Snapshots')],
                    ],
                ],
            ],
            'limits' => array_merge([
                ['head' => _('Automatisches Aufräumen:'), 'text' => _('Ist es eingeschaltet, verschwinden abgelaufene Blöcke samt Buchungen.')],
                ['head' => _('Abgesagte Buchungen:'), 'text' => _('fehlen; gezählt werden bestehende Buchungen.')],
                ['head' => _('Reservierungen durch Lehrende:'), 'text' => _('zählen wie eigene Buchungen.')],
                ['head' => _('Persönliche Sprechstunden:'), 'text' => _('außerhalb von Veranstaltungen zählen nicht.')],
            ], self::generalLimits()),
        ];
    }
}
