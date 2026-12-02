<?php

namespace ElanEv\UsageStats\Profiles;

use DBManager;
use ElanEv\UsageStats\DepthCalculator;

/**
 * Steckbrief Feedback, criteria as agreed in docs/messkriterien.md (25 % thresholds).
 */
class FeedbackProfile extends ToolProfile
{
    /** Objects an element can hang on: range_type pattern => label. */
    private const TARGETS = [
        'Course'                       => 'Veranstaltung',
        'Folder'                       => 'Ordner',
        'FileRef'                      => 'Datei',
        'Courseware\\Unit'             => 'Courseware-Lernmaterial',
        'Courseware\\StructuralElement' => 'Courseware-Seite',
    ];

    public function getKey(): string
    {
        return 'feedback';
    }

    public function getData(): array
    {
        $sum = $this->stageSummary();
        $students = $this->calc->getStudents();
        $active_ids = array_keys(array_filter($sum['stages'], fn($s) => $s !== 'none'));
        $db = DBManager::get();
        $p = self::ids($active_ids);

        $elements = $db->fetchAll(
            "SELECT f.`id`, f.`course_id` AS cid, f.`range_type`, f.`mode`, f.`results_visible`, f.`commentable`,
                    f.`anonymous_entries`,
                    (SELECT COUNT(DISTINCT e.`user_id`) FROM `feedback_entries` AS e
                     " . self::studentJoin('f.`course_id`', 'e.`user_id`') . "
                     WHERE e.`feedback_id` = f.`id`) AS respondents,
                    (SELECT COUNT(*) FROM `feedback_entries` AS e WHERE e.`feedback_id` = f.`id`) AS entries,
                    (SELECT COUNT(*) FROM `feedback_entries` AS e WHERE e.`feedback_id` = f.`id` AND COALESCE(e.`comment`, '') <> '') AS commented,
                    (SELECT COUNT(*) FROM `feedback_entries` AS e WHERE e.`feedback_id` = f.`id` AND e.`anonymous` = 1) AS anonymous
             FROM `feedback` AS f
             WHERE f.`course_id` IN (:ids)",
            $p
        );

        $targets = array_fill_keys(array_keys(self::TARGETS), 0);
        $courses_by_target = [];
        $modes = [0 => 0, 1 => 0, 2 => 0];
        $per_course_rates = [];
        $entries = $commented = $commentable_entries = $anonymous = $anonymous_allowed_entries = 0;
        $visible = $anon_allowed = $comments_allowed = 0;
        foreach ($elements as $e) {
            $type = ltrim($e['range_type'], '\\');
            if (isset($targets[$type])) {
                $targets[$type]++;
                $courses_by_target[$type][$e['cid']] = true;
            }
            $modes[(int) $e['mode']] = ($modes[(int) $e['mode']] ?? 0) + 1;
            $visible += (int) $e['results_visible'] ? 1 : 0;
            $anon_allowed += (int) $e['anonymous_entries'] ? 1 : 0;
            $comments_allowed += (int) $e['commentable'] ? 1 : 0;
            $entries += (int) $e['entries'];
            if ((int) $e['commentable']) {
                $commentable_entries += (int) $e['entries'];
                $commented += (int) $e['commented'];
            }
            if ((int) $e['anonymous_entries']) {
                $anonymous_allowed_entries += (int) $e['entries'];
                $anonymous += (int) $e['anonymous'];
            }
            if (($students[$e['cid']] ?? 0) >= DepthCalculator::MIN_STUDENTS) {
                $per_course_rates[$e['cid']][] = $e['respondents'] / $students[$e['cid']];
            }
        }
        $return_rate = array_values(array_map(fn($list) => self::median($list), $per_course_rates));
        $n = count($elements);

        $cw = $this->calc->getStages('courseware');
        $files = $this->calc->getStages('files');
        $provided = fn($stages) => count(array_filter($stages, fn($s) => !in_array($s, ['none', 'A'])));

        $head = $this->usageHead($sum, [
            'A'  => _('Der Reiter Feedback ist eingeschaltet.'),
            'B'  => _('Mindestens 1 Feedback-Element in der Veranstaltung, egal an welchem Objekt.'),
            'C1' => _('Mindestens 1 Studierender hat eine Rückmeldung gegeben.'),
            'C2' => _('Mindestens 25 % der Studierenden haben zurückgemeldet.'),
            'D'  => _('Ab 3 Elementen: mindestens 25 % der Studierenden haben zu mindestens der Hälfte der Elemente zurückgemeldet.'),
            'notes' => [
                'C2' => _('25 % statt 50 %: Rückmeldungen sind freiwillig, Rücklaufquoten liegen wie bei Umfragen meist deutlich unter der Hälfte.'),
                'B'  => _('Eine Stufe „aktivierend“ gibt es nicht: jedes Feedback-Element ist eine Einladung zur Rückmeldung.'),
            ],
        ]);

        return $head + [
            'intro'   => _('Feedback-Elemente, mit denen Lehrende Rückmeldung zu Inhalten einholen. Gemessen wird, wozu und wie gefragt wird und wie viele Studierende antworten.'),
            'details' => [[
                'title' => _('Was wird gezählt?'),
                'rows'  => [
                    ['name' => _('Rückmeldungen'), 'text' => _('je Person und Element höchstens eine; die Person ist auch bei anonymen Rückmeldungen gespeichert, wird aber nicht ausgewertet.')],
                    ['name' => _('Abgrenzung'), 'text' => _('Das eigene Feedback von Courseware (an Blöcken und Seiten) zählt im Steckbrief Courseware.')],
                ],
            ]],
            'panels' => [
                [
                    'title' => _('Woran Feedback hängt'),
                    'sub'   => _('Feedback-Elemente nach Objekt'),
                    'how'   => _('Zeigt, ob Lehrende zur ganzen Veranstaltung oder zu einzelnen Materialien fragen.'),
                    'basis' => $n,
                    'bars'  => array_map(fn($key, $count) => ['label' => self::TARGETS[$key], 'count' => $count], array_keys($targets), $targets),
                ],
                [
                    'title' => _('Modus'),
                    'sub'   => _('Feedback-Elemente nach Art der Rückmeldung'),
                    'how'   => _('nur Kommentar, 5 Sterne oder 10 Sterne'),
                    'basis' => $n,
                    'bars'  => [
                        ['label' => _('nur Kommentar'), 'count' => $modes[0] ?? 0],
                        ['label' => _('5 Sterne'), 'count' => $modes[1] ?? 0],
                        ['label' => _('10 Sterne'), 'count' => $modes[2] ?? 0],
                    ],
                ],
                [
                    'title' => _('Rücklaufquote'),
                    'sub'   => _('Median über die Elemente: Anteil der Studierenden mit Rückmeldung'),
                    'how'   => _('Je Element: Studierende mit Rückmeldung ÷ Studierende der Veranstaltung; je Veranstaltung der Median. Nur Veranstaltungen mit mindestens 5 Studierenden.'),
                    'basis' => count($return_rate),
                    'bars'  => self::classes($return_rate, self::quarterClasses()),
                ],
            ],
            'mix'   => null,
            'facts' => [
                [
                    'title' => _('Gestaltung'),
                    'items' => [
                        ['label' => _('Ergebnisse für Studierende sichtbar'), 'value' => self::percent($visible, $n), 'def' => _('Anteil der Elemente')],
                        ['label' => _('anonyme Antworten erlaubt'), 'value' => self::percent($anon_allowed, $n), 'def' => _('Anteil der Elemente')],
                        ['label' => _('Kommentare erlaubt'), 'value' => self::percent($comments_allowed, $n), 'def' => _('Anteil der Elemente')],
                    ],
                ],
                [
                    'title' => _('Rückmeldungen'),
                    'items' => [
                        ['label' => _('Rückmeldungen gesamt'), 'value' => self::number($entries), 'def' => _('alle Rückmeldungen zu Elementen der Auswahl')],
                        ['label' => _('mit Kommentar'), 'value' => self::percent($commented, $commentable_entries), 'def' => _('nur Elemente mit erlaubten Kommentaren')],
                        ['label' => _('anonym'), 'value' => self::percent($anonymous, $anonymous_allowed_entries), 'def' => _('nur Elemente, die anonyme Antworten erlauben')],
                    ],
                ],
                [
                    'title' => _('Verbindung zu anderen Werkzeugen'),
                    'items' => [
                        ['label' => _('zu Courseware'), 'value' => self::percent(count(($courses_by_target['Courseware\\Unit'] ?? []) + ($courses_by_target['Courseware\\StructuralElement'] ?? [])), $provided($cw)),
                         'def' => _('Veranstaltungen mit Courseware, in denen Feedback an Lernmaterialien oder Seiten hängt')],
                        ['label' => _('zu Dateien'), 'value' => self::percent(count(($courses_by_target['Folder'] ?? []) + ($courses_by_target['FileRef'] ?? [])), $provided($files)),
                         'def' => _('Veranstaltungen mit Dateien, in denen Feedback an Ordnern oder Dateien hängt')],
                        ['label' => _('zur Veranstaltung'), 'value' => self::number(count($courses_by_target['Course'] ?? [])) . ' LV',
                         'def' => _('Element an der Veranstaltung selbst, eine Art Mini-Evaluation')],
                    ],
                ],
            ],
            'limits' => array_merge([
                ['head' => _('Lesen der Ergebnisse:'), 'text' => _('nicht messbar; gezählt wird nur, ob sie freigegeben sind.')],
                ['head' => _('Eine Rückmeldung je Person und Element:'), 'text' => _('spätere Änderungen überschreiben die erste.')],
                ['head' => _('Gelöschte Objekte:'), 'text' => _('können das Element samt Rückmeldungen mitnehmen.')],
                ['head' => _('Bewusst nicht erfasst:'), 'text' => _('die Bewertungen selbst (Durchschnitt der Sterne), weil das ein Urteil über die Lehre wäre.')],
            ], self::generalLimits()),
        ];
    }
}
