<?php

namespace ElanEv\UsageStats\Profiles;

use DBManager;
use ElanEv\UsageStats\StatsRepository;

/**
 * Steckbrief Informationen (pure offer), criteria as agreed in docs/messkriterien.md.
 */
class ScmProfile extends ToolProfile
{
    public function getKey(): string
    {
        return 'scm';
    }

    public function getData(): array
    {
        $stages = $this->calc->getStages('scm');
        $base = count($stages);
        $order = ['none', 'A', 'O1'];
        $activated_ids = array_keys(array_filter($stages, fn($s) => $s !== 'none'));
        $activated = count($activated_ids);
        $provided = self::atLeast($stages, $order, 'O1');
        $db = DBManager::get();
        $p = self::ids($activated_ids);

        $pages = $db->fetchAll(
            "SELECT `range_id` AS cid, TRIM(`tab_name`) AS title, " . self::textLength('`content`') . " AS len
             FROM `scm` WHERE `range_id` IN (:ids)",
            $p
        );
        $renamed = (int) $db->fetchColumn(
            "SELECT COUNT(DISTINCT ta.`range_id`)
             FROM `tools_activated` AS ta JOIN `plugins` AS pl ON pl.`pluginid` = ta.`plugin_id`
             WHERE pl.`pluginclassname` = 'CoreScm' AND ta.`range_id` IN (:ids)
               AND JSON_VALID(ta.`metadata`)
               AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(ta.`metadata`, '$.displayname')), '') <> ''",
            $p
        );

        $filled = [];
        $chars = [];
        $titles = [];
        $empty = 0;
        foreach ($pages as $page) {
            if ($page['len'] < 200) {
                $empty++;
                continue;
            }
            $filled[$page['cid']] = ($filled[$page['cid']] ?? 0) + 1;
            $chars[$page['cid']] = ($chars[$page['cid']] ?? 0) + (int) $page['len'];
            $titles[$page['title']][$page['cid']] = true;
        }

        $title_bars = [];
        $other = 0;
        foreach ($titles as $title => $courses) {
            if ($title !== '' && count($courses) >= StatsRepository::MIN_CELL) {
                $title_bars[] = ['label' => $title, 'count' => count($courses)];
            } else {
                $other += count($courses);
            }
        }
        usort($title_bars, fn($a, $b) => $b['count'] <=> $a['count']);
        $title_bars = array_slice($title_bars, 0, 10);
        $title_bars[] = ['label' => _('sonstige'), 'count' => $other];

        return [
            'intro'  => _('Freie Informationsseiten, auf denen Lehrende Texte mit selbst gewähltem Titel anlegen, etwa Literatur, Prüfungsmodalitäten oder Kontakt.'),
            'notice' => _('Warum es hier keine Nutzungsstufen gibt: Studierende können die Seiten nur lesen, und das speichert Stud.IP nicht. Gezeigt wird deshalb, ob und wie umfangreich Informationen bereitgestellt werden.'),
            'stairs_title' => _('Angebot'),
            'stairs_sub'   => sprintf(_('Anzahl Veranstaltungen, die mindestens diese Stufe erreichen (von %s)'), self::number($base)),
            'total' => $base,
            'kpis'  => [
                ['label' => _('aktiviert'), 'value' => self::percent($activated, $base), 'sub' => self::number($activated) . ' LV'],
                ['label' => _('bereitgestellt'), 'value' => self::percent($provided, $base), 'sub' => self::number($provided) . ' LV'],
                ['label' => _('Reiter umbenannt'), 'value' => self::percent($renamed, $activated), 'sub' => self::number($renamed) . ' LV'],
            ],
            'stairs' => [
                ['side' => 'Angebot', 'label' => _('aktiviert'), 'count' => $activated, 'stage' => 'A',
                 'rule' => _('Der Reiter Informationen ist eingeschaltet. Beim Einschalten entsteht keine Seite.')],
                ['side' => 'Angebot', 'label' => _('bereitgestellt'), 'count' => $provided, 'stage' => 'O1',
                 'rule' => _('Mindestens 1 Seite mit mindestens 200 Zeichen Text (ohne Formatierung).'),
                 'note' => _('Weitere Stufen gibt es nicht: für eine Angebotstiefe fehlt eine Bezugsgröße.')],
            ],
            'details' => [[
                'title' => _('Was wird gezählt?'),
                'rows'  => [
                    ['name' => _('Seiten'), 'text' => _('je Seite ein Unterreiter; gezählt werden Seiten mit mindestens 200 Zeichen Text ohne Formatierung')],
                    ['name' => _('Versionen'), 'text' => _('gibt es nicht, nur den aktuellen Stand')],
                ],
            ]],
            'panels' => [
                [
                    'title' => _('Häufige Seitentitel'),
                    'sub'   => _('Veranstaltungen je Seitentitel'),
                    'how'   => _('Titel erst ab 5 Veranstaltungen namentlich, höchstens 10; ähnliche Schreibweisen werden nicht zusammengefasst.'),
                    'basis' => count($filled),
                    'bars'  => $title_bars,
                ],
                [
                    'title' => _('Textumfang'),
                    'sub'   => _('Zeichen über alle Seiten einer Veranstaltung'),
                    'how'   => _('Text ohne Formatierung, nur Seiten mit Inhalt.'),
                    'basis' => count($chars),
                    'bars'  => self::classes(array_values($chars), [
                        _('200–1.000') => [200, 1000], _('1.000–5.000') => [1000, 5000], _('über 5.000') => [5000, PHP_INT_MAX],
                    ]),
                ],
            ],
            'mix'   => null,
            'facts' => [[
                'title' => _('Seiten'),
                'items' => [
                    ['label' => _('Seiten mit Inhalt'), 'value' => self::number(array_sum($filled)), 'def' => _('mindestens 200 Zeichen')],
                    ['label' => _('Seiten je LV (Median)'), 'value' => ($m = self::median(array_values($filled))) === null ? '–' : self::number($m), 'def' => _('Veranstaltungen mit bereitgestellten Informationen')],
                    ['label' => _('leere oder sehr kurze Seiten'), 'value' => self::number($empty), 'def' => _('unter 200 Zeichen, zählen nicht')],
                ],
            ]],
            'limits' => [
                ['head' => _('Lesen ist nicht messbar:'), 'text' => _('Ob Studierende die Seiten lesen, ist unbekannt. Informationen sind ein reines Angebot.')],
                ['head' => _('Keine Versionen:'), 'text' => _('nur der Stand zum Stichtag.')],
                ['head' => _('Kopierte Seiten:'), 'text' => _('werden nicht von neu geschriebenen unterschieden.')],
                ['head' => _('Andere Orte:'), 'text' => _('Ähnliche Informationen stehen oft auch in den Veranstaltungsdetails, im Wiki oder in Courseware.')],
                ['head' => _('Bewusst nicht erfasst:'), 'text' => _('zeitliche Verteilung.')],
            ],
        ];
    }
}
