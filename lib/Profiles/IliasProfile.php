<?php

namespace ElanEv\UsageStats\Profiles;

use Config;
use DBManager;
use ElanEv\UsageStats\DepthCalculator;

/**
 * Steckbrief ILIAS, criteria as agreed in docs/messkriterien.md.
 */
class IliasProfile extends ToolProfile
{
    /** Linkable ILIAS object types (ConnectedIlias::getSupportedModuleTypes). */
    private const TYPES = [
        'lm'   => 'Lernmodul',
        'htlm' => 'HTML-Lernmodul',
        'sahs' => 'SCORM/AICC-Lernmodul',
        'tst'  => 'Test',
        'exc'  => 'Übung',
        'svy'  => 'Umfrage',
        'glo'  => 'Glossar',
        'webr' => 'Weblink',
    ];

    public function getKey(): string
    {
        return 'ilias';
    }

    public function getData(): array
    {
        $sum = $this->stageSummary();
        $students = $this->calc->getStudents();
        $active_ids = array_keys(array_filter($sum['stages'], fn($s) => $s !== 'none'));
        $db = DBManager::get();
        $p = self::ids($active_ids);

        $objects = $db->fetchAll(
            "SELECT `object_id` AS cid, `module_type`, `system_type`
             FROM `object_contentmodules`
             WHERE `object_id` IN (:ids) AND `module_type` <> 'crs'",
            $p
        );
        $results = $db->fetchAll(
            "SELECT d.`id`, d.`course_id` AS cid,
                    (SELECT COUNT(DISTINCT i.`user_id`) FROM `grading_instances` AS i
                     " . self::studentJoin('d.`course_id`', 'i.`user_id`') . "
                     WHERE i.`definition_id` = d.`id`) AS persons
             FROM `grading_definitions` AS d
             WHERE d.`tool` = 'ILIAS' AND d.`course_id` IN (:ids)",
            $p
        );

        $types = [];
        $type_courses = [];
        $systems = [];
        $per_course = [];
        foreach ($objects as $o) {
            $types[$o['module_type']] = ($types[$o['module_type']] ?? 0) + 1;
            $type_courses[$o['module_type']][$o['cid']] = true;
            $systems[$o['system_type']][$o['cid']] = true;
            $per_course[$o['cid']] = ($per_course[$o['cid']] ?? 0) + 1;
        }

        $rates_by_course = [];
        foreach ($results as $r) {
            if (($students[$r['cid']] ?? 0) >= DepthCalculator::MIN_STUDENTS) {
                $rates_by_course[$r['cid']][] = $r['persons'] / $students[$r['cid']];
            }
        }
        $rates = array_values(array_map(fn($list) => self::median($list), $rates_by_course));

        $type_bars = [];
        foreach (self::TYPES as $type => $label) {
            $type_bars[] = ['label' => $label, 'count' => $types[$type] ?? 0];
        }
        $unknown = array_sum(array_diff_key($types, self::TYPES));
        if ($unknown) {
            $type_bars[] = ['label' => _('sonstige'), 'count' => $unknown];
        }

        $names = [];
        foreach ((array) Config::get()->ILIAS_INTERFACE_SETTINGS as $index => $config) {
            $names[$index] = ($config['name'] ?? '') ?: $index;
        }
        $system_bars = [];
        foreach ($systems as $index => $courses) {
            $system_bars[] = ['label' => $names[$index] ?? $index, 'count' => count($courses)];
        }
        usort($system_bars, fn($a, $b) => $b['count'] <=> $a['count']);

        $provided = count($sum['provided']);
        $measurable = $provided - $sum['nm'];
        $tests_courses = count($type_courses['tst'] ?? []);

        $head = $this->usageHead($sum, [
            'A'  => _('Der Reiter ILIAS ist eingeschaltet.'),
            'B'  => _('Mindestens 1 verknüpftes ILIAS-Objekt; der automatisch angelegte ILIAS-Kurs zählt nicht.'),
            'C1' => _('Mindestens 1 Studierender hat ein ILIAS-Ergebnis im Gradebook.'),
            'C2' => _('Mindestens 50 % der Studierenden haben ein ILIAS-Ergebnis.'),
            'D'  => _('Ab 3 ILIAS-Leistungen im Gradebook: mindestens 50 % der Studierenden haben für mindestens 50 % davon ein Ergebnis.'),
            'notes' => [
                'B'  => _('Ohne ILIAS-Leistungen im Gradebook ist die Nutzung nicht messbar; diese Veranstaltungen zählen als „Nutzung nicht messbar“.'),
            ],
        ]);

        return $head + [
            'intro'   => _('Lernmodule, Tests und weitere Objekte aus angebundenen ILIAS-Installationen. Gemessen wird, was verknüpft wird; die Nutzung findet in ILIAS statt und ist nur über ins Gradebook übernommene Testergebnisse sichtbar.'),
            'details' => [[
                'title' => _('Was ist messbar?'),
                'rows'  => [
                    ['name' => _('Verknüpfungen'), 'text' => _('ILIAS-Objekte, die Lehrende mit der Veranstaltung verknüpft haben, nach Objekttyp')],
                    ['name' => _('Ergebnisse'), 'text' => _('nur ILIAS-Tests, deren Ergebnisse ins Gradebook übernommen wurden')],
                    ['name' => _('Nicht erfasst'), 'text' => _('ILIAS-Konten, weil sie an Personen und nicht an Veranstaltungen hängen')],
                ],
            ]],
            'panels' => [
                [
                    'title' => _('Objekttypen'),
                    'sub'   => _('Verknüpfte ILIAS-Objekte nach Typ'),
                    'how'   => _('Alle Verknüpfungen außer dem automatisch angelegten ILIAS-Kurs.'),
                    'basis' => count($objects),
                    'bars'  => $type_bars,
                ],
                [
                    'title' => _('ILIAS-Installationen'),
                    'sub'   => _('Veranstaltungen je angebundener Installation'),
                    'how'   => _('Namen aus der ILIAS-Schnittstellenkonfiguration.'),
                    'basis' => count($per_course),
                    'bars'  => $system_bars,
                ],
                [
                    'title' => _('Ergebnisquote'),
                    'sub'   => _('Median über die ILIAS-Leistungen: Anteil der Studierenden mit Ergebnis'),
                    'how'   => _('Nur Veranstaltungen mit ILIAS-Leistungen im Gradebook und mindestens 5 Studierenden.'),
                    'basis' => count($rates),
                    'bars'  => self::classes($rates, self::quarterClasses()),
                ],
            ],
            'mix'   => null,
            'facts' => [
                [
                    'title' => _('Verknüpfungen'),
                    'items' => [
                        ['label' => _('Objekte gesamt'), 'value' => self::number(count($objects)), 'def' => _('ohne ILIAS-Kurs')],
                        ['label' => _('Objekte je LV (Median)'), 'value' => ($m = self::median(array_values($per_course))) === null ? '–' : self::number($m), 'def' => _('Veranstaltungen mit Verknüpfungen')],
                        ['label' => _('mit Tests'), 'value' => self::number($tests_courses) . ' LV', 'def' => _('mindestens ein verknüpfter ILIAS-Test')],
                    ],
                ],
                [
                    'title' => _('Ergebnisse'),
                    'items' => [
                        ['label' => _('ILIAS-Leistungen im Gradebook'), 'value' => self::number(count($results)), 'def' => _('importierte Tests')],
                        ['label' => _('Tests mit übernommenen Ergebnissen'), 'value' => self::percent(count(array_unique(array_column($results, 'cid'))), $tests_courses), 'def' => _('Anteil der Veranstaltungen mit verknüpften Tests, die Ergebnisse ins Gradebook übernehmen')],
                    ],
                ],
                [
                    'title' => _('Messbarkeit'),
                    'items' => [
                        ['label' => _('Nutzung messbar'), 'value' => self::percent($measurable, $provided), 'def' => _('Anteil der Veranstaltungen mit Verknüpfungen, die ILIAS-Ergebnisse im Gradebook haben')],
                        ['label' => _('nicht messbar'), 'value' => self::number($sum['nm']) . ' LV', 'def' => _('Zahlen zu „erreicht“ gelten nur für den messbaren Teil')],
                    ],
                ],
            ],
            'limits' => array_merge([
                ['head' => _('Nutzung in ILIAS:'), 'text' => _('Aufrufe und Bearbeitungen in ILIAS sind hier nicht sichtbar.')],
                ['head' => _('Verknüpfung heißt nicht Zugriff:'), 'text' => _('ob das Objekt in ILIAS noch existiert oder zugänglich ist, wird nicht geprüft; die Statistik fragt ILIAS nicht live ab.')],
                ['head' => _('Nur übernommene Tests:'), 'text' => _('liefern Ergebnisse; andere Objekttypen nie.')],
                ['head' => _('Gelöschte Verknüpfungen:'), 'text' => _('fehlen.')],
                ['head' => _('Bewusst nicht erfasst:'), 'text' => _('ILIAS-Konten, Größenklassen und zeitliche Verteilung.')],
            ], self::generalLimits()),
        ];
    }
}
