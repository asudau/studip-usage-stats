<?php

namespace ElanEv\UsageStats\Profiles;

use DBManager;
use ElanEv\UsageStats\DepthCalculator;

/**
 * Steckbrief Gradebook (tool of the lecturers, offer stages only),
 * criteria as agreed in docs/messkriterien.md.
 */
class GradebookProfile extends ToolProfile
{
    private const ORIGINS = [
        'manual' => 'im Gradebook angelegt',
        'vips'   => 'Aufgabenblatt übernommen',
        'ilias'  => 'ILIAS-Test importiert',
        'lti'    => 'von LTI-Tool angelegt',
    ];

    public function getKey(): string
    {
        return 'gradebook';
    }

    public function getData(): array
    {
        $stages = $this->calc->getStages('gradebook');
        $students = $this->calc->getStudents();
        $base = count($stages);
        $order = ['none', 'A', 'O1', 'O2', 'O3'];
        $activated = self::atLeast($stages, $order, 'A');
        $provided = self::atLeast($stages, $order, 'O1');
        $rated = self::atLeast($stages, $order, 'O2');
        $overall = self::atLeast($stages, $order, 'O3');
        $provided_ids = array_keys(array_filter($stages, fn($s) => in_array($s, ['O1', 'O2', 'O3'])));
        $db = DBManager::get();
        $all = [':ids' => array_keys($stages) ?: ['']];

        $vips_items = $db->fetchPairs(
            "SELECT JSON_UNQUOTE(JSON_EXTRACT(`options`, '$.gradebook_id')), `range_id`
             FROM `etask_assignments`
             WHERE `range_type` = 'course' AND `range_id` IN (:ids) AND JSON_VALID(`options`)
               AND JSON_EXTRACT(`options`, '$.gradebook_id') IS NOT NULL",
            $all
        );
        $definitions = $db->fetchAll(
            "SELECT d.`id`, d.`course_id` AS cid, d.`tool`, d.`weight`,
                    (SELECT COUNT(*) FROM `grading_instances` AS i
                     " . self::studentJoin('d.`course_id`', 'i.`user_id`') . "
                     WHERE i.`definition_id` = d.`id`) AS rated,
                    (SELECT COUNT(*) FROM `grading_instances` AS i
                     " . self::studentJoin('d.`course_id`', 'i.`user_id`') . "
                     WHERE i.`definition_id` = d.`id` AND COALESCE(i.`feedback`, '') <> '') AS with_feedback,
                    (SELECT COUNT(*) FROM `grading_instances` AS i
                     WHERE i.`definition_id` = d.`id` AND i.`passed` = 1) AS passed
             FROM `grading_definitions` AS d
             WHERE d.`course_id` IN (:ids)",
            $all
        );
        $covered = $db->fetchPairs(
            "SELECT d.`course_id`, COUNT(DISTINCT i.`user_id`)
             FROM `grading_definitions` AS d
             JOIN `grading_instances` AS i ON i.`definition_id` = d.`id`
             " . self::studentJoin('d.`course_id`', 'i.`user_id`') . "
             WHERE d.`course_id` IN (:ids) AND d.`tool` NOT LIKE 'lti-%'
             GROUP BY d.`course_id`",
            [':ids' => $provided_ids ?: ['']]
        );

        $provided_set = array_flip($provided_ids);
        $origins = array_fill_keys(array_keys(self::ORIGINS), 0);
        $origin_courses = [];
        $background = [];
        $n_rated = $n_feedback = $n_passed = 0;
        $n_items = 0;
        foreach ($definitions as $d) {
            $origin = $this->origin($d, $vips_items);
            $origin_courses[$origin][$d['cid']] = true;
            if ($stages[$d['cid']] === 'none') {
                $background[$d['cid']] = true;
                continue;
            }
            $origins[$origin]++;
            if ($origin === 'lti' || !isset($provided_set[$d['cid']])) {
                continue;
            }
            $n_items++;
            $n_rated += (int) $d['rated'];
            $n_feedback += (int) $d['with_feedback'];
            $n_passed += (int) $d['passed'] > 0 ? 1 : 0;
        }

        $coverage = [];
        foreach ($provided_ids as $id) {
            if (($students[$id] ?? 0) >= DepthCalculator::MIN_STUDENTS) {
                $coverage[] = min(1, ($covered[$id] ?? 0) / $students[$id]);
            }
        }

        $vips = $this->calc->getStages('vips');
        $vips_provided = array_keys(array_filter($vips, fn($s) => !in_array($s, ['none', 'A'])));
        $vips_to_gradebook = count(array_intersect($vips_provided, array_unique(array_values($vips_items))));

        return [
            'intro'  => _('Die Leistungsübersicht, in der Lehrende Leistungen anlegen, bewerten und gewichten. Gemessen wird, woher die Leistungen kommen und wie gründlich bewertet wird.'),
            'notice' => _('Warum es hier keine Nutzungsstufen gibt: Studierende sehen im Gradebook nur ihre eigenen Ergebnisse, und das speichert Stud.IP nicht. Es ist ein Werkzeug der Lehrenden; gezeigt wird die Tiefe des Angebots.'),
            'stairs_title' => _('Angebotstiefe'),
            'stairs_sub'   => sprintf(_('Anzahl Veranstaltungen, die mindestens diese Stufe erreichen (von %s)'), self::number($base)),
            'total' => $base,
            'kpis'  => [
                ['label' => _('aktiviert'), 'value' => self::percent($activated, $base), 'sub' => self::number($activated) . ' LV'],
                ['label' => _('bereitgestellt'), 'value' => self::percent($provided, $base), 'sub' => self::number($provided) . ' LV'],
                ['label' => _('mit Bewertungen'), 'value' => self::percent($rated, $base), 'sub' => self::number($rated) . ' LV'],
                ['label' => _('als Gesamtbewertung'), 'value' => self::percent($overall, $base), 'sub' => self::number($overall) . ' LV'],
            ],
            'stairs' => [
                ['side' => 'Angebot', 'label' => _('aktiviert'), 'count' => $activated, 'stage' => 'A',
                 'rule' => _('Der Reiter Gradebook ist eingeschaltet.')],
                ['side' => 'Angebot', 'label' => _('bereitgestellt'), 'count' => $provided, 'stage' => 'O1',
                 'rule' => _('Mindestens 1 bewusst angelegte Leistung: im Gradebook angelegt, Aufgabenblatt übernommen oder ILIAS-Test importiert.'),
                 'note' => _('Leistungen, die ein LTI-Tool selbst anlegt, zählen nicht.')],
                ['side' => 'Angebot', 'label' => _('mit Bewertungen'), 'count' => $rated, 'stage' => 'O2',
                 'rule' => _('Für mindestens 1 dieser Leistungen sind Bewertungen für Studierende eingetragen.')],
                ['side' => 'Angebot', 'label' => _('als Gesamtbewertung'), 'count' => $overall, 'stage' => 'O3',
                 'rule' => _('Mindestens 3 bewertete Leistungen mit Gewichtung.')],
            ],
            'details' => [[
                'title' => _('Woher kommen Leistungen?'),
                'rows'  => [
                    ['name' => _('Gradebook'), 'text' => _('Lehrende legen Leistungen direkt an und tragen Bewertungen ein.')],
                    ['name' => _('Aufgaben'), 'text' => _('Ein Aufgabenblatt wird bewusst ins Gradebook übernommen.')],
                    ['name' => _('ILIAS'), 'text' => _('Testergebnisse werden regelmäßig importiert.')],
                    ['name' => _('LTI'), 'text' => _('Ein Tool, das Bewertungen sendet, legt die Leistung selbst an.')],
                ],
            ]],
            'panels' => [
                [
                    'title' => _('Herkunft der Leistungen'),
                    'sub'   => _('Leistungen in Veranstaltungen mit aktiviertem Gradebook'),
                    'how'   => _('Aufgabenblätter werden über die Verknüpfung am Blatt erkannt, sonst über die gespeicherte Herkunft.'),
                    'basis' => array_sum($origins),
                    'bars'  => array_map(fn($key) => ['label' => _(self::ORIGINS[$key]), 'count' => $origins[$key]], array_keys(self::ORIGINS)),
                ],
                [
                    'title' => _('Bewertungsabdeckung'),
                    'sub'   => _('Anteil der Studierenden mit mindestens einer Bewertung'),
                    'how'   => _('Bewusst angelegte Leistungen, Veranstaltungen mit bereitgestelltem Gradebook und mindestens 5 Studierenden.'),
                    'basis' => count($coverage),
                    'bars'  => self::classes($coverage, self::quarterClasses()),
                ],
            ],
            'mix'   => null,
            'facts' => [
                [
                    'title' => _('Bewertungen'),
                    'items' => [
                        ['label' => _('mit Feedback-Text'), 'value' => self::percent($n_feedback, $n_rated), 'def' => _('Anteil der Bewertungen von Studierenden')],
                        ['label' => _('„bestanden“ gepflegt'), 'value' => self::percent($n_passed, $n_items), 'def' => _('Leistungen, bei denen mindestens eine Bewertung als bestanden markiert ist')],
                    ],
                ],
                [
                    'title' => _('Zuflüsse aus anderen Werkzeugen'),
                    'items' => [
                        ['label' => _('Aufgaben → Gradebook'), 'value' => self::percent($vips_to_gradebook, count($vips_provided)), 'def' => _('Veranstaltungen mit bereitgestellten Aufgabenblättern, die mindestens ein Blatt übernommen haben')],
                        ['label' => _('ILIAS → Gradebook'), 'value' => self::number(count($origin_courses['ilias'] ?? [])) . ' LV', 'def' => _('Veranstaltungen mit importierten ILIAS-Tests')],
                        ['label' => _('LTI → Gradebook'), 'value' => self::number(count($origin_courses['lti'] ?? [])) . ' LV', 'def' => _('Veranstaltungen mit Leistungen von LTI-Tools')],
                    ],
                ],
                [
                    'title' => _('Im Hintergrund befüllt'),
                    'items' => [
                        ['label' => _('ohne aktivierten Reiter'), 'value' => self::number(count($background)) . ' LV', 'def' => _('Leistungen vorhanden, aber das Gradebook ist ausgeschaltet; zählen nicht als bereitgestellt')],
                    ],
                ],
            ],
            'limits' => array_merge([
                ['head' => _('Lesen ist nicht messbar:'), 'text' => _('Ob Studierende ihre Ergebnisse ansehen, ist unbekannt.')],
                ['head' => _('Im Hintergrund befüllt:'), 'text' => _('LTI-Tools legen Leistungen auch bei ausgeschaltetem Reiter an; übernommene Aufgabenblätter bleiben stehen, wenn der Reiter später ausgeschaltet wird.')],
                ['head' => _('Herkunft „Aufgaben“:'), 'text' => _('ist als übersetzter Text gespeichert; erkannt wird sie deshalb über die Verknüpfung am Aufgabenblatt.')],
                ['head' => _('Gelöschte Leistungen:'), 'text' => _('fehlen samt Bewertungen.')],
                ['head' => _('Bewusst nicht erfasst:'), 'text' => _('die Ergebnisse selbst (Durchschnittsnoten, Bestehensquoten), Größenklassen und zeitliche Verteilung.')],
            ], self::generalLimits()),
        ];
    }

    private function origin(array $definition, array $vips_items): string
    {
        if (isset($vips_items[$definition['id']])) {
            return 'vips';
        }
        if ($definition['tool'] === 'ILIAS') {
            return 'ilias';
        }
        if (str_starts_with($definition['tool'], 'lti-')) {
            return 'lti';
        }
        return $definition['tool'] === 'manual' || $definition['tool'] === '' ? 'manual' : 'vips';
    }
}
