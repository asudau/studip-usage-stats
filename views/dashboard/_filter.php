<?php
/**
 * Filter form shared by the activation and the depth view.
 *
 * @var array $config         JSON config for the page script
 * @var bool  $show_snapshot  whether the snapshot date can be chosen
 * @var array $classes
 * @var array $faculties
 * @var array $semesters
 * @var int[] $selected_types
 * @var string|null $selected_semester
 * @var string[]|null $selected_faculties null = all faculties
 * @var int|null $selected_visible
 */

$selected_semester = $selected_semester ?? '';
$selected_faculties = $selected_faculties ?? null;
$faculty_checked = fn(string $id) => $selected_faculties === null || in_array($id, $selected_faculties, true);
$selected_visible = (int) ($selected_visible ?? 0);
$semester_ids = array_column($semesters, 'id');
$use_selected = $selected_semester !== '' && in_array($selected_semester, $semester_ids, true);
?>
<form class="default usage-stats-filter" method="post" action="<?= $controller->link_for('dashboard/save_defaults') ?>"
      data-usage-stats="<?= htmlReady(json_encode($config)) ?>">
    <?= CSRFProtection::tokenTag() ?>
    <? if (!empty($return)): ?>
        <input type="hidden" name="return" value="<?= htmlReady($return) ?>">
    <? endif; ?>

    <fieldset>
        <legend><?= _('Auswahl') ?></legend>

        <div class="usage-stats-filter-row">
            <label>
                <?= _('Semester') ?>
                <select name="semester" id="usage-stats-semester">
                    <? foreach ($semesters as $semester): ?>
                        <option value="<?= htmlReady($semester['id']) ?>"
                                data-snapshots="<?= htmlReady(json_encode($semester['snapshots'])) ?>"
                                <? if ($use_selected ? $semester['id'] === $selected_semester : $semester['current']) echo 'selected'; ?>>
                            <?= htmlReady($semester['name']) ?>
                            <? if ($semester['current']): ?>(<?= _('aktuell') ?>)<? endif; ?>
                        </option>
                    <? endforeach; ?>
                </select>
            </label>

            <? if ($show_snapshot): ?>
                <label>
                    <?= _('Stichtag') ?>
                    <select name="snapshot" id="usage-stats-snapshot"></select>
                </label>
            <? endif; ?>

            <label>
                <?= _('Sichtbarkeit') ?>
                <select name="visible_only" id="usage-stats-visible">
                    <option value="0"><?= _('Alle Veranstaltungen') ?></option>
                    <option value="1" <? if ($selected_visible === 1) echo 'selected'; ?>><?= _('Nur sichtbare Veranstaltungen') ?></option>
                </select>
            </label>
        </div>

        <details class="usage-stats-types">
            <summary>
                <?= _('Veranstaltungstypen') ?>:
                <span id="usage-stats-type-summary"></span>
            </summary>

            <div class="usage-stats-classes">
                <? foreach ($classes as $class): ?>
                    <div class="usage-stats-class" data-class-id="<?= (int) $class['id'] ?>">
                        <div class="usage-stats-class-head">
                            <strong><?= htmlReady($class['name']) ?></strong>
                            <? if ($class['studygroup']): ?>
                                <span class="usage-stats-hint"><?= _('ohne Semester, daher meist ohne Daten') ?></span>
                            <? endif; ?>
                            <button type="button" class="as-link usage-stats-toggle-class" data-state="1"><?= _('alle') ?></button>
                            <button type="button" class="as-link usage-stats-toggle-class" data-state="0"><?= _('keine') ?></button>
                        </div>
                        <? foreach ($class['types'] as $type): ?>
                            <label class="usage-stats-type">
                                <input type="checkbox" name="types[]" value="<?= (int) $type['id'] ?>"
                                       <? if (in_array($type['id'], $selected_types)) echo 'checked'; ?>>
                                <?= htmlReady($type['name']) ?>
                            </label>
                        <? endforeach; ?>
                    </div>
                <? endforeach; ?>
            </div>
        </details>

        <details class="usage-stats-types">
            <summary>
                <?= _('Fakultäten') ?>:
                <span id="usage-stats-faculty-summary"></span>
            </summary>

            <div class="usage-stats-class usage-stats-faculties">
                <div class="usage-stats-class-head">
                    <button type="button" class="as-link usage-stats-toggle-class" data-state="1"><?= _('alle') ?></button>
                    <button type="button" class="as-link usage-stats-toggle-class" data-state="0"><?= _('keine') ?></button>
                </div>
                <div class="usage-stats-classes">
                    <? foreach ($faculties as $faculty): ?>
                        <label class="usage-stats-type">
                            <input type="checkbox" name="faculties[]" value="<?= htmlReady($faculty['id']) ?>"
                                   <? if ($faculty_checked($faculty['id'])) echo 'checked'; ?>>
                            <?= htmlReady($faculty['name']) ?>
                        </label>
                    <? endforeach; ?>
                    <label class="usage-stats-type">
                        <input type="checkbox" name="faculties[]" value="none" <? if ($faculty_checked('none')) echo 'checked'; ?>>
                        <?= _('ohne Fakultät') ?>
                    </label>
                </div>
            </div>
        </details>
    </fieldset>

    <footer>
        <?= Studip\Button::create(_('Typauswahl als Standard speichern'), 'save', [
            'title' => _('Diese Typen beim nächsten Aufruf vorauswählen'),
        ]) ?>
    </footer>
</form>
