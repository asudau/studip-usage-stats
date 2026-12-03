<?php
/**
 * @var DashboardController $controller
 * @var array $classes
 * @var array $faculties
 * @var array $semesters
 * @var int[] $selected_types
 * @var array $tools
 */

$config = [
    'depthUrl' => $controller->url_for('dashboard/depth_data'),
    'tools'    => $tools,
    'profiles' => $profile_urls,
];
?>

<?= $this->render_partial('dashboard/_filter', [
    'config'         => $config,
    'show_snapshot'  => false,
    'return'         => 'dashboard/depth',
    'classes'        => $classes,
    'faculties'      => $faculties,
    'semesters'      => $semesters,
    'selected_types' => $selected_types,
    'selected_semester' => $selected_semester,
    'selected_faculties' => $selected_faculties,
    'selected_visible'  => $selected_visible,
]) ?>

<div id="usage-depth-board" class="usage-stats-board usage-depth">
    <div id="usage-depth-progress" class="usage-stats-loading" role="status">
        <span class="usage-stats-spinner" aria-hidden="true"></span>
        <div class="usage-stats-loading-text">
            <strong id="usage-depth-progress-label"><?= _('Nutzungstiefe wird berechnet …') ?></strong>
            <progress id="usage-depth-progress-bar" max="1" value="0"></progress>
        </div>
    </div>
    <p id="usage-depth-status" class="usage-stats-status" hidden></p>

    <div id="usage-depth-content">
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
