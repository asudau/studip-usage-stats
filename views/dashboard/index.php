<?php
/**
 * @var DashboardController $controller
 * @var array $classes
 * @var array $faculties
 * @var array $semesters
 * @var int[] $selected_types
 */

$type_names = [];
foreach ($classes as $class) {
    foreach ($class['types'] as $type) {
        $type_names[$type['id']] = $type['name'];
    }
}
$current_index = 0;
foreach (array_reverse($semesters) as $i => $semester) {
    if ($semester['current']) {
        $current_index = $i;
    }
}
$config = [
    'dataUrl'   => $controller->url_for('dashboard/data'),
    'trendUrl'  => $controller->url_for('dashboard/trend'),
    'providedUrl' => $controller->url_for('dashboard/provided_data'),
    // oldest first, for the range selection of the trend
    'semesters' => array_map(
        fn($semester) => ['id' => $semester['id'], 'name' => $semester['name']],
        array_reverse($semesters)
    ),
    'currentSemesterIndex' => $current_index,
    'exportUrl' => $controller->url_for('dashboard/export'),
    'typeNames' => $type_names,
];
?>

<?= $this->render_partial('dashboard/_filter', [
    'config'         => $config,
    'show_snapshot'  => true,
    'classes'        => $classes,
    'faculties'      => $faculties,
    'semesters'      => $semesters,
    'selected_types' => $selected_types,
    'selected_semester' => $selected_semester,
    'selected_faculties' => $selected_faculties,
    'selected_visible'  => $selected_visible,
]) ?>

<div id="usage-stats-board" class="usage-stats-board" aria-live="polite">
    <p id="usage-stats-status" class="usage-stats-status"><?= _('Daten werden geladen …') ?></p>

    <div class="usage-stats-kpis" id="usage-stats-kpis"></div>

    <div class="usage-stats-grid">
        <section class="contentbox usage-stats-card">
            <header><h1><?= _('Aktivierungsquote je Werkzeug') ?></h1></header>
            <p class="usage-stats-sub"><?= _('Anteil der Veranstaltungen, in denen das Werkzeug aktiviert ist, mit Veränderung zum Vorsemester. Der hellblaue Teil ist aktiviert, aber leer.') ?></p>
            <div class="usage-stats-chart" id="usage-stats-bars"></div>
            <div class="usage-stats-legend" id="usage-stats-bars-legend"></div>
        </section>

        <section class="contentbox usage-stats-card">
            <header><h1><?= _('Entwicklung über Semester') ?></h1></header>
            <p class="usage-stats-sub">
                <?= _('Laufende und künftige Semester live, vergangene Semester mit ihrem letzten Snapshot. Bis zu acht Werkzeuge wählbar.') ?>
            </p>
            <div class="usage-stats-range">
                <label>
                    <?= _('Von') ?>
                    <select id="usage-stats-trend-from"></select>
                </label>
                <label>
                    <?= _('Bis') ?>
                    <select id="usage-stats-trend-to"></select>
                </label>
            </div>
            <div class="usage-stats-picker" id="usage-stats-trend-picker"></div>
            <div class="usage-stats-chart" id="usage-stats-trend"></div>
            <div class="usage-stats-legend" id="usage-stats-trend-legend"></div>
            <p class="usage-stats-sub" id="usage-stats-trend-note" hidden>
                <?= _('Hohle Punkte: vergangenes Semester ohne Snapshot, berechnet aus dem heutigen Stand seiner Veranstaltungen. Seitdem abgeschaltete Werkzeuge fehlen dort.') ?>
            </p>
        </section>

        <section class="contentbox usage-stats-card usage-stats-wide">
            <header><h1><?= _('Werkzeug × Veranstaltungstyp') ?></h1></header>
            <p class="usage-stats-sub" id="usage-stats-heat-sub"></p>
            <div class="usage-stats-chart usage-stats-scroll" id="usage-stats-heat"></div>
        </section>

        <section class="contentbox usage-stats-card">
            <header><h1><?= _('Abweichung von der Voreinstellung') ?></h1></header>
            <p class="usage-stats-sub"><?= _('Wird ein voreingestelltes Werkzeug abgeschaltet oder ein anderes zugeschaltet?') ?></p>
            <div class="usage-stats-chart" id="usage-stats-defaults"></div>
            <div class="usage-stats-legend">
                <span><i class="usage-stats-sw usage-stats-c1"></i><?= _('voreingestellt und aktiv') ?></span>
                <span><i class="usage-stats-sw usage-stats-c2"></i><?= _('zugeschaltet') ?></span>
                <span><i class="usage-stats-sw usage-stats-neutral"></i><?= _('voreingestellt, aber abgeschaltet') ?></span>
            </div>
        </section>

        <section class="contentbox usage-stats-card">
            <header><h1><?= _('Ausstattungstiefe') ?></h1></header>
            <p class="usage-stats-sub"><?= _('Anzahl aktivierter Werkzeuge je Veranstaltung, ohne Pflicht-Reiter der Kategorie') ?></p>
            <div class="usage-stats-chart" id="usage-stats-depth"></div>
        </section>
    </div>

    <table class="default usage-stats-table" id="usage-stats-table">
        <caption><?= _('Alle Werte je Werkzeug') ?></caption>
        <thead>
            <tr>
                <th><?= _('Werkzeug') ?></th>
                <th class="number"><?= _('aktiviert') ?></th>
                <th class="number"><?= _('Quote') ?></th>
                <th class="number"><?= _('davon mit Inhalten') ?></th>
                <th class="number"><?= _('Δ Vorsemester') ?></th>
                <th class="number"><?= _('voreingestellt') ?></th>
                <th class="number"><?= _('abgeschaltet') ?></th>
                <th class="number"><?= _('zugeschaltet') ?></th>
                <th class="number"><?= _('nur Lehrende') ?></th>
                <th class="number"><?= _('umbenannt') ?></th>
            </tr>
        </thead>
        <tbody></tbody>
    </table>
</div>
