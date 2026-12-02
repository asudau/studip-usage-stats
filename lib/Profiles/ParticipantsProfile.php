<?php

namespace ElanEv\UsageStats\Profiles;

use DBManager;
use ElanEv\UsageStats\DepthCalculator;

/**
 * Steckbrief Teilnehmende: group figures instead of stages,
 * criteria as agreed in docs/messkriterien.md.
 */
class ParticipantsProfile extends ToolProfile
{
    public function getKey(): string
    {
        return 'participants';
    }

    public function hasStages(): bool
    {
        return false;
    }

    public function getData(): array
    {
        $ids = $this->calc->getCourseIds();
        $students = $this->calc->getStudents();
        $base = count($ids);
        $db = DBManager::get();
        $p = self::ids($ids);

        $groups = $db->fetchAll(
            "SELECT g.`statusgruppe_id` AS id, g.`range_id` AS cid, g.`size`, g.`selfassign`,
                    (SELECT COUNT(*) FROM `statusgruppe_user` AS gu WHERE gu.`statusgruppe_id` = g.`statusgruppe_id`) AS members
             FROM `statusgruppen` AS g
             WHERE g.`range_id` IN (:ids)",
            $p
        );
        $covered = $db->fetchPairs(
            "SELECT g.`range_id`, COUNT(DISTINCT gu.`user_id`)
             FROM `statusgruppen` AS g
             JOIN `statusgruppe_user` AS gu ON gu.`statusgruppe_id` = g.`statusgruppe_id`
             " . self::studentJoin('g.`range_id`', 'gu.`user_id`') . "
             WHERE g.`range_id` IN (:ids)
             GROUP BY g.`range_id`",
            $p
        );
        $group_ids = array_column($groups, 'id') ?: [''];
        $g = [':groups' => $group_ids];
        $functions = [
            'folder' => $db->fetchColumn(
                "SELECT DISTINCT JSON_UNQUOTE(JSON_EXTRACT(`data_content`, '$.group')) FROM `folders`
                 WHERE `folder_type` = 'CourseGroupFolder' AND `range_id` IN (:ids) AND JSON_VALID(`data_content`)",
                $p
            ),
            'chat' => $db->fetchColumn(
                "SELECT DISTINCT JSON_UNQUOTE(JSON_EXTRACT(`metadata`, '$.statusgruppe_id')) FROM `blubber_threads`
                 WHERE `display_class` = 'BlubberStatusgruppeThread' AND `context_type` = 'course'
                   AND `context_id` IN (:ids) AND JSON_VALID(`metadata`)",
                $p
            ),
            'wiki' => $db->fetchColumn(
                "SELECT DISTINCT `write_permission` FROM `wiki_pages` WHERE `write_permission` IN (:groups)
                 UNION SELECT DISTINCT `read_permission` FROM `wiki_pages` WHERE `read_permission` IN (:groups)",
                $g
            ),
            'dates' => $db->fetchColumn(
                "SELECT DISTINCT `statusgruppe_id` FROM `termin_related_groups` WHERE `statusgruppe_id` IN (:groups)",
                $g
            ),
        ];
        $functions = array_map(fn($list) => array_flip(array_filter((array) $list)), $functions);

        $c = [];
        $with_function = 0;
        foreach ($groups as $group) {
            $id = $group['cid'];
            $c[$id]['groups'] = ($c[$id]['groups'] ?? 0) + 1;
            $c[$id]['sizes'][] = (int) $group['members'];
            if ((int) $group['selfassign'] > 0) {
                $c[$id]['selfassign'] = true;
            }
            if ((int) $group['size'] > 0) {
                $c[$id]['sized'] = true;
            }
            foreach ($functions as $list) {
                if (isset($list[$group['id']])) {
                    $with_function++;
                    break;
                }
            }
        }
        $with_groups = count($c);
        $selfassign = count(array_filter($c, fn($r) => !empty($r['selfassign'])));
        $sized = count(array_filter($c, fn($r) => !empty($r['sized'])));
        $function_count = fn($key) => count(array_filter($groups, fn($gr) => isset($functions[$key][$gr['id']])));

        $coverage = [];
        foreach (array_keys($c) as $id) {
            if (($students[$id] ?? 0) >= DepthCalculator::MIN_STUDENTS) {
                $coverage[] = min(1, ($covered[$id] ?? 0) / $students[$id]);
            }
        }
        $n_groups = count($groups);

        return [
            'intro'  => _('Teilnehmendengruppen der Veranstaltung. Die Teilnehmendenliste selbst ist Verwaltung; gemessen wird, ob Lehrende Gruppen bilden, wie sie eingerichtet sind und ob sie mit anderen Werkzeugen arbeiten.'),
            'notice' => _('Hier gibt es keine Stufen: Der Reiter ist fast überall eingeschaltet, und Gruppen sind ein Hilfsmittel für andere Werkzeuge. Gezeigt werden Gruppen-Kennzahlen.'),
            'stairs_title' => _('Gruppen-Angebot'),
            'stairs_sub'   => sprintf(_('Anzahl Veranstaltungen (von %s). Die Kennzahlen sind unabhängig voneinander, keine aufeinander aufbauenden Stufen.'), self::number($base)),
            'total' => $base,
            'kpis'  => [
                ['label' => _('mit Gruppen'), 'value' => self::percent($with_groups, $base), 'sub' => self::number($with_groups) . ' LV'],
                ['label' => _('Selbsteintrag erlaubt'), 'value' => self::percent($selfassign, $base), 'sub' => self::number($selfassign) . ' LV'],
                ['label' => _('Abdeckung (Median)'), 'value' => ($m = self::median($coverage)) === null ? '–' : self::percent($m, 1), 'sub' => sprintf(_('Basis %s LV'), self::number(count($coverage)))],
                ['label' => _('Gruppen mit Funktion'), 'value' => self::percent($with_function, $n_groups), 'sub' => self::number($with_function) . ' ' . _('Gruppen')],
            ],
            'stairs' => [
                ['side' => 'Angebot', 'label' => _('mit Gruppen'), 'count' => $with_groups, 'stage' => 'O1',
                 'rule' => _('Mindestens 1 Teilnehmendengruppe.')],
                ['side' => 'Angebot', 'label' => _('mit Selbsteintrag'), 'count' => $selfassign, 'stage' => 'O2',
                 'rule' => _('Mindestens 1 Gruppe, in die sich Studierende selbst eintragen dürfen.'),
                 'note' => _('Messbar ist nur „erlaubt“, nicht ob sich jemand selbst eingetragen hat.')],
                ['side' => 'Angebot', 'label' => _('mit begrenzter Größe'), 'count' => $sized, 'stage' => 'O2',
                 'rule' => _('Mindestens 1 Gruppe mit Höchstgröße.')],
            ],
            'details' => [[
                'title' => _('Was ist eine Gruppe mit Funktion?'),
                'rows'  => [
                    ['name' => _('Gruppenordner'), 'text' => _('Dateiordner, der nur für die Gruppe sichtbar ist')],
                    ['name' => _('Gruppen-Chat'), 'text' => _('Blubber-Chat der Gruppe')],
                    ['name' => _('Wiki'), 'text' => _('Wiki-Seiten, die nur die Gruppe lesen oder bearbeiten darf')],
                    ['name' => _('Termine'), 'text' => _('Termine, die nur für die Gruppe gelten')],
                    ['name' => _('Nicht gezählt'), 'text' => _('Übungsgruppen in Aufgaben; sie sind eine eigene Verwaltung')],
                ],
            ]],
            'panels' => [
                [
                    'title' => _('Abdeckung'),
                    'sub'   => _('Anteil der Studierenden in mindestens einer Gruppe'),
                    'how'   => _('Veranstaltungen mit Gruppen und mindestens 5 Studierenden. Leere, kopierte Gruppen zählen beim Angebot, nicht hier.'),
                    'basis' => count($coverage),
                    'bars'  => self::classes($coverage, self::quarterClasses()),
                ],
                [
                    'title' => _('Gruppen je Veranstaltung'),
                    'sub'   => _('Veranstaltungen nach Zahl der Gruppen'),
                    'how'   => _('Alle Teilnehmendengruppen, auch leere.'),
                    'basis' => $with_groups,
                    'bars'  => self::classes(array_values(array_map(fn($r) => $r['groups'], $c)), [
                        _('1') => [1, 2], _('2–5') => [2, 6], _('6–15') => [6, 16], _('über 15') => [16, PHP_INT_MAX],
                    ]),
                ],
                [
                    'title' => _('Gruppengröße'),
                    'sub'   => _('Median der Mitglieder je Gruppe'),
                    'how'   => _('Je Veranstaltung der Median über ihre Gruppen; alle Mitglieder, auch Lehrende.'),
                    'basis' => $with_groups,
                    'bars'  => self::classes(array_values(array_map(fn($r) => self::median($r['sizes']), $c)), [
                        _('leer') => [0, 1], _('1–5') => [1, 6], _('6–20') => [6, 21], _('über 20') => [21, PHP_INT_MAX],
                    ]),
                ],
            ],
            'mix'   => null,
            'facts' => [
                [
                    'title' => _('Gruppen'),
                    'items' => [
                        ['label' => _('Gruppen gesamt'), 'value' => self::number($n_groups), 'def' => _('in Veranstaltungen der Auswahl')],
                        ['label' => _('Gruppen je LV (Median)'), 'value' => ($m = self::median(array_values(array_map(fn($r) => $r['groups'], $c)))) === null ? '–' : self::number($m), 'def' => _('Veranstaltungen mit Gruppen')],
                        ['label' => _('leere Gruppen'), 'value' => self::percent(count(array_filter($groups, fn($gr) => (int) $gr['members'] === 0)), $n_groups), 'def' => _('ohne Mitglieder, oft kopiert oder nach Semesterende geleert')],
                    ],
                ],
                [
                    'title' => _('Gruppen mit Funktion'),
                    'items' => [
                        ['label' => _('mit Gruppenordner'), 'value' => self::percent($function_count('folder'), $n_groups), 'def' => _('Anteil der Gruppen')],
                        ['label' => _('mit Gruppen-Chat'), 'value' => self::percent($function_count('chat'), $n_groups), 'def' => _('Anteil der Gruppen')],
                        ['label' => _('mit Wiki-Seiten'), 'value' => self::percent($function_count('wiki'), $n_groups), 'def' => _('Anteil der Gruppen')],
                        ['label' => _('mit eigenen Terminen'), 'value' => self::percent($function_count('dates'), $n_groups), 'def' => _('Anteil der Gruppen')],
                    ],
                ],
            ],
            'limits' => array_merge([
                ['head' => _('Selbsteintrag:'), 'text' => _('nur als „erlaubt“ messbar; wer eine Person eingetragen hat, wird nicht gespeichert.')],
                ['head' => _('Gelöschte und geleerte Gruppen:'), 'text' => _('Gruppen werden oft nach Semesterende gelöscht oder geleert; für vergangene Semester helfen nur Snapshots.')],
                ['head' => _('Übungsgruppen in Aufgaben:'), 'text' => _('zählen im Steckbrief Aufgaben.')],
                ['head' => _('Bewusst nicht erfasst:'), 'text' => _('Wartelisten und Anmeldeverfahren, Notizen und Funktionen an Teilnehmenden, Sichtbarkeit in der Liste und Rundmails.')],
            ], self::generalLimits()),
        ];
    }
}
