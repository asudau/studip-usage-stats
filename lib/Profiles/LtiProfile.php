<?php

namespace ElanEv\UsageStats\Profiles;

use DBManager;
use ElanEv\UsageStats\DepthCalculator;
use ElanEv\UsageStats\StatsRepository;

/**
 * Steckbrief LTI-Tools, criteria as agreed in docs/messkriterien.md.
 */
class LtiProfile extends ToolProfile
{
    public function getKey(): string
    {
        return 'lti';
    }

    public function getData(): array
    {
        $sum = $this->stageSummary();
        $students = $this->calc->getStudents();
        $active_ids = array_keys(array_filter($sum['stages'], fn($s) => $s !== 'none'));
        $db = DBManager::get();
        $p = self::ids($active_ids);

        $links = $db->fetchAll(
            "SELECT l.`id`, l.`course_id` AS cid, d.`tool_id`, t.`name`, t.`range_id` AS tool_range,
                    COALESCE(NULLIF(l.`launch_url`, ''), t.`launch_url`) AS url
             FROM `lti_resource_links` AS l
             JOIN `lti_deployments` AS d ON d.`id` = l.`deployment_id`
             JOIN `lti_tools` AS t ON t.`id` = d.`tool_id`
             WHERE l.`course_id` IN (:ids)",
            $p
        );
        $graded = $db->fetchPairs(
            "SELECT g.`link_id`, COUNT(DISTINCT g.`user_id`)
             FROM `lti_grade` AS g
             JOIN `lti_resource_links` AS l ON l.`id` = g.`link_id`
             " . self::studentJoin('l.`course_id`', 'g.`user_id`') . "
             WHERE l.`course_id` IN (:ids)
             GROUP BY g.`link_id`",
            $p
        );

        $c = [];
        $central = [];
        $own = [];
        foreach ($links as $link) {
            $id = $link['cid'];
            $c[$id]['links'] = ($c[$id]['links'] ?? 0) + 1;
            $c[$id]['tools'][$link['tool_id']] = true;
            if ($link['tool_range'] === 'global') {
                $c[$id]['central'] = ($c[$id]['central'] ?? 0) + 1;
                $central[$link['name']][$id] = true;
            } else {
                $c[$id]['own'] = ($c[$id]['own'] ?? 0) + 1;
                $host = preg_replace('/^www\./', '', strtolower((string) parse_url((string) $link['url'], PHP_URL_HOST)));
                $own[$host ?: '?'][$id] = true;
            }
            if (isset($graded[$link['id']])) {
                $c[$id]['graded_links'] = ($c[$id]['graded_links'] ?? 0) + 1;
                if (($students[$id] ?? 0) >= DepthCalculator::MIN_STUDENTS) {
                    $c[$id]['rates'][] = $graded[$link['id']] / $students[$id];
                }
            }
        }

        $rates = [];
        foreach ($c as $row) {
            if (!empty($row['rates'])) {
                $rates[] = self::median($row['rates']);
            }
        }
        $tools_per_course = array_values(array_map(fn($row) => count($row['tools']), $c));
        $provided = count($sum['provided']);
        $measurable = $provided - $sum['nm'];

        $tool_bars = [];
        foreach ($central as $name => $courses) {
            $tool_bars[] = ['label' => $name, 'count' => count($courses)];
        }
        usort($tool_bars, fn($a, $b) => $b['count'] <=> $a['count']);
        $other = 0;
        foreach ($own as $host => $courses) {
            if ($host !== '?' && count($courses) >= StatsRepository::MIN_CELL) {
                $tool_bars[] = ['label' => sprintf(_('eigenes Tool: %s'), $host), 'count' => count($courses)];
            } else {
                $other += count($courses);
            }
        }
        $tool_bars[] = ['label' => _('eigene Tools, sonstige'), 'count' => $other];

        $head = $this->usageHead($sum, [
            'A'  => _('Der Reiter LTI-Tools ist eingeschaltet.'),
            'B'  => _('Mindestens 1 Einbindung im LTI-Reiter.'),
            'C1' => _('Mindestens 1 Studierender hat eine Bewertung über eine Einbindung erhalten oder einem veranstaltungseigenen Tool zugestimmt.'),
            'C2' => _('Mindestens 50 % der Studierenden (Bewertung oder Zustimmung wie bei „erreicht“).'),
            'D'  => _('Ab 3 bewertenden Einbindungen: mindestens 50 % der Studierenden haben für mindestens 50 % dieser Einbindungen eine Bewertung.'),
            'notes' => [
                'B'  => _('Ohne bewertende Einbindung und ohne eigenes Tool ist die Nutzung nicht messbar; diese Veranstaltungen zählen als „Nutzung nicht messbar“.'),
                'C1' => _('Zustimmungen zu zentralen Tools zählen nicht, weil sie keiner Veranstaltung zuzuordnen sind.'),
            ],
        ]);

        return $head + [
            'intro'   => _('Externe Lernwerkzeuge, die über den LTI-Standard eingebunden sind. Gemessen wird, welche Tools wie oft eingebunden werden und, soweit möglich, ob Studierende sie nutzen.'),
            'details' => [[
                'title' => _('Was ist messbar?'),
                'rows'  => [
                    ['name' => _('Aufrufe'), 'text' => _('werden nicht gespeichert')],
                    ['name' => _('Bewertungen'), 'text' => _('nur bei Tools, die Ergebnisse an Stud.IP zurückmelden; je Einbindung und Person bleibt das letzte Ergebnis')],
                    ['name' => _('Zustimmung'), 'text' => _('Datenschutz-Zustimmung je Person und Tool; nur bei veranstaltungseigenen Tools einer Veranstaltung zuzuordnen')],
                    ['name' => _('Courseware'), 'text' => _('LTI-Blöcke in Courseware zählen im Steckbrief Courseware')],
                ],
            ]],
            'panels' => [
                [
                    'title' => _('Welche Tools'),
                    'sub'   => _('Veranstaltungen je eingebundenem Tool'),
                    'how'   => _('Zentral eingerichtete Tools mit Namen. Veranstaltungseigene Tools nach Domain der Startadresse, erst ab 5 Veranstaltungen namentlich, sonst unter „sonstige“.'),
                    'basis' => count($c),
                    'bars'  => $tool_bars,
                ],
                [
                    'title' => _('Bewertungsquote'),
                    'sub'   => _('Median über die bewertenden Einbindungen: Anteil der Studierenden mit Bewertung'),
                    'how'   => _('Nur Einbindungen, die Bewertungen zurückmelden, in Veranstaltungen mit mindestens 5 Studierenden.'),
                    'basis' => count($rates),
                    'bars'  => self::classes($rates, self::quarterClasses()),
                ],
            ],
            'mix'   => null,
            'facts' => [
                [
                    'title' => _('Einbindungen'),
                    'items' => [
                        ['label' => _('gesamt'), 'value' => self::number(count($links)), 'def' => _('Einträge im LTI-Reiter')],
                        ['label' => _('zentrale / eigene Tools'), 'value' => self::number(array_sum(array_map(fn($r) => $r['central'] ?? 0, $c))) . ' / ' . self::number(array_sum(array_map(fn($r) => $r['own'] ?? 0, $c))), 'def' => _('Einbindungen nach Art des Tools')],
                        ['label' => _('mit Bewertungsrückmeldung'), 'value' => self::number(array_sum(array_map(fn($r) => $r['graded_links'] ?? 0, $c))), 'def' => _('Einbindungen mit mindestens einer Bewertung')],
                    ],
                ],
                [
                    'title' => _('Veranstaltungen'),
                    'items' => [
                        ['label' => _('verschiedene Tools je LV (Median)'), 'value' => ($m = self::median($tools_per_course)) === null ? '–' : self::number($m), 'def' => _('Veranstaltungen mit Einbindungen')],
                        ['label' => _('mit eigenem Tool'), 'value' => self::number(count(array_filter($c, fn($r) => !empty($r['own'])))) . ' LV', 'def' => _('Lehrende haben selbst ein Tool eingetragen')],
                    ],
                ],
                [
                    'title' => _('Messbarkeit'),
                    'items' => [
                        ['label' => _('Nutzung messbar'), 'value' => self::percent($measurable, $provided), 'def' => _('Anteil der Veranstaltungen mit Einbindungen, in denen Bewertungen oder ein eigenes Tool eine Aussage erlauben')],
                        ['label' => _('nicht messbar'), 'value' => self::number($sum['nm']) . ' LV', 'def' => _('Zahlen zu „erreicht“ gelten nur für den messbaren Teil')],
                    ],
                ],
            ],
            'limits' => array_merge([
                ['head' => _('Aufrufe nicht gespeichert:'), 'text' => _('Nutzung ist nur über Bewertungen und Zustimmungen zu eigenen Tools messbar.')],
                ['head' => _('Bewertungen werden überschrieben:'), 'text' => _('nur das letzte Ergebnis bleibt; für „genutzt ja/nein“ reicht das.')],
                ['head' => _('LTI in Courseware:'), 'text' => _('zählt im Steckbrief Courseware; eine Veranstaltung, die LTI nur dort einbindet, erscheint hier nicht.')],
                ['head' => _('Gelöschte Einbindungen:'), 'text' => _('fehlen samt Bewertungen.')],
                ['head' => _('Bewusst nicht erfasst:'), 'text' => _('Größenklassen und zeitliche Verteilung.')],
            ], self::generalLimits()),
        ];
    }
}
