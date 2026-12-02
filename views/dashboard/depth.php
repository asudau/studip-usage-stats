<?php
/**
 * @var DashboardController $controller
 * @var array $classes
 * @var array $faculties
 * @var array $semesters
 * @var int[] $selected_types
 */

$config = [
    'depthUrl' => $controller->url_for('dashboard/depth_data'),
];
?>

<?= $this->render_partial('dashboard/_filter', [
    'config'         => $config,
    'show_snapshot'  => false,
    'return'         => 'depth',
    'classes'        => $classes,
    'faculties'      => $faculties,
    'semesters'      => $semesters,
    'selected_types' => $selected_types,
]) ?>

<div id="usage-depth-board" class="usage-stats-board usage-depth" aria-live="polite">
    <p id="usage-depth-status" class="usage-stats-status"><?= _('Daten werden geladen …') ?></p>

    <div id="usage-depth-content" hidden>
        <h2 class="usage-depth-title"><?= _('Wie tief werden die Werkzeuge genutzt?') ?></h2>
        <p class="usage-depth-lede" id="usage-depth-lede"></p>

        <div class="usage-depth-legend" id="usage-depth-legend"></div>

        <section class="usage-depth-section">
            <div class="usage-depth-row usage-depth-head">
                <span><?= _('Angebot und Nutzung') ?></span>
                <span></span>
                <span class="number"><?= _('bereitgestellt') ?></span>
                <span class="number"><?= _('erreicht') ?></span>
            </div>
            <div id="usage-depth-usage"></div>
        </section>

        <section class="usage-depth-section">
            <div class="usage-depth-row usage-depth-head">
                <span><?= _('Reines Angebot') ?></span>
                <span class="usage-depth-note"><?= _('Lesen ist nicht messbar – gezeigt wird die Tiefe des Angebots') ?></span>
                <span class="number"><?= _('bereitgestellt') ?></span>
                <span></span>
            </div>
            <div id="usage-depth-offer"></div>
            <div class="usage-depth-legend usage-depth-legend-offer" id="usage-depth-legend-offer"></div>
        </section>

        <section class="usage-depth-groups" id="usage-depth-groups"></section>

        <table class="default usage-depth-table" id="usage-depth-table">
            <caption><?= _('Alle Werte als Tabelle (Anzahl Veranstaltungen)') ?></caption>
            <thead></thead>
            <tbody></tbody>
        </table>

        <p class="usage-depth-footnote">
            <?= sprintf(
                _('Stufen nach den Kriterien in docs/messkriterien.md. „In der Breite“ und „intensiv“ nur bei Veranstaltungen mit mindestens %u Studierenden. Live berechnet, ohne Snapshots.'),
                \ElanEv\UsageStats\DepthCalculator::MIN_STUDENTS
            ) ?>
        </p>
    </div>
</div>
