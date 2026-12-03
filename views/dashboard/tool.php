<?php
/**
 * Steckbrief of one tool. The content is loaded as JSON (dashboard/tool_data).
 *
 * @var DashboardController $controller
 * @var array $tool  {key, name, kind}
 * @var array $classes
 * @var array $faculties
 * @var array $semesters
 * @var int[] $selected_types
 * @var string $selected_semester
 * @var string[]|null $selected_faculties
 * @var int $selected_visible
 */

$config = [
    'dataUrl' => $controller->url_for('dashboard/tool_data/' . $tool['key']),
    'tool'    => $tool,
];
?>

<?= $this->render_partial('dashboard/_filter', [
    'config'            => $config,
    'show_snapshot'     => false,
    'return'            => 'dashboard/tool/' . $tool['key'],
    'classes'           => $classes,
    'faculties'         => $faculties,
    'semesters'         => $semesters,
    'selected_types'    => $selected_types,
    'selected_semester' => $selected_semester,
    'selected_faculties' => $selected_faculties,
    'selected_visible'  => $selected_visible,
]) ?>

<div id="usage-tool-board" class="usage-stats-board usage-tool">
    <div id="usage-tool-loading" class="usage-stats-loading" role="status">
        <span class="usage-stats-spinner" aria-hidden="true"></span>
        <div class="usage-stats-loading-text">
            <strong><?= sprintf(_('Steckbrief %s wird berechnet …'), htmlReady($tool['name'])) ?></strong>
        </div>
    </div>
    <p id="usage-tool-status" class="usage-stats-status" hidden></p>

    <div id="usage-tool-content" hidden>
        <h2 class="usage-depth-title"><?= htmlReady($tool['name']) ?></h2>
        <p class="usage-depth-lede" id="usage-tool-intro"></p>
        <p class="usage-tool-notice" id="usage-tool-notice" hidden></p>

        <div class="usage-stats-kpis" id="usage-tool-kpis"></div>

        <section class="contentbox usage-tool-card">
            <header><h1 id="usage-tool-stairs-title"><?= _('Stufentreppe') ?></h1></header>
            <p class="usage-stats-sub" id="usage-tool-stairs-sub"></p>
            <div id="usage-tool-stairs"></div>
            <div id="usage-tool-details"></div>
        </section>

        <section class="contentbox usage-tool-card" id="usage-tool-compare-box">
            <header><h1><?= _('Vergleich') ?></h1></header>
            <div class="usage-tool-compare-head">
                <p class="usage-stats-sub" id="usage-tool-compare-sub"></p>
                <div class="usage-tool-switch" role="group" aria-label="<?= _('Vergleichen nach') ?>">
                    <button type="button" data-compare="types" aria-pressed="true"><?= _('Veranstaltungstypen') ?></button>
                    <button type="button" data-compare="faculties" aria-pressed="false"><?= _('Fakultäten') ?></button>
                </div>
            </div>
            <div id="usage-tool-compare"></div>
            <div class="usage-depth-legend" id="usage-tool-compare-legend"></div>
        </section>

        <section class="contentbox usage-tool-card usage-tool-placeholder" id="usage-tool-trend">
            <header><h1><?= _('Entwicklung über Semester') ?></h1></header>
            <p class="usage-stats-sub"><?= _('Folgt, sobald die Nutzungstiefe in den wöchentlichen Snapshots gespeichert wird.') ?></p>
        </section>

        <div class="usage-stats-grid" id="usage-tool-panels"></div>

        <section class="contentbox usage-tool-card" id="usage-tool-mix-box">
            <header><h1 id="usage-tool-mix-title"></h1></header>
            <p class="usage-stats-sub" id="usage-tool-mix-sub"></p>
            <div class="usage-depth-bar" id="usage-tool-mix"></div>
            <div class="usage-depth-legend" id="usage-tool-mix-legend"></div>
        </section>

        <div class="usage-tool-facts" id="usage-tool-facts"></div>

        <section class="usage-tool-limits">
            <h3><?= _('Grenzen der Messung') ?></h3>
            <ul id="usage-tool-limits"></ul>
            <p class="usage-depth-footnote">
                <?= sprintf(
                    _('Allgemein gilt: Lehrende = Status dozent oder tutor, Studierende = autor oder user, jeweils nach heutigem Stand. „In der Breite“ und „intensiv“ sowie Quoten über Studierende nur bei Veranstaltungen mit mindestens %u Studierenden; Vergleichszeilen mit weniger als 5 Veranstaltungen werden ausgeblendet. Live berechnet.'),
                    \ElanEv\UsageStats\DepthCalculator::MIN_STUDENTS
                ) ?>
            </p>
        </section>
    </div>
</div>
