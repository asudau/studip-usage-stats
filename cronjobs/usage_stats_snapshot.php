<?php
/**
 * usage_stats_snapshot.php - Stores aggregated snapshots of the tool
 * activation in courses (tools_activated), so that the usage can be compared
 * over time even after tools have been deactivated again.
 *
 * Only counts are stored, grouped by semester, course type, faculty of the
 * home institute, visibility and tool. No course or person ids are stored.
 * Courses of all classes and types are included; which of them count as
 * "official" courses is decided in the dashboard.
 */

require_once 'lib/classes/CronJob.php';

use ElanEv\UsageStats\Aggregator;

// In the web context the plugin's autoloader provides the class (via the symlinked
// plugin path); the cronjob worker has no such autoloader.
if (!class_exists(Aggregator::class)) {
    require_once __DIR__ . '/../lib/Aggregator.php';
}

class UsageStatsSnapshotJob extends CronJob
{
    public static function getName()
    {
        return _('Nutzungsstatistik der Veranstaltungswerkzeuge erfassen');
    }

    public static function getDescription()
    {
        return _('Speichert anonymisierte Summen darüber, welche Werkzeuge in Veranstaltungen aktiviert sind, '
               . 'getrennt nach Semester, Veranstaltungstyp und Fakultät (Plugin UsageStats).');
    }

    public static function getParameters()
    {
        return [
            'semesters' => [
                'type'        => 'select',
                'values'      => ['current', 'current_next', 'all'],
                'default'     => 'current_next',
                'status'      => 'optional',
                'description' => _('Für welche Semester soll ein Snapshot erstellt werden '
                                 . '(current = aktuelles, current_next = aktuelles und nächstes, all = alle)'),
            ],
            'verbose' => [
                'type'        => 'boolean',
                'default'     => false,
                'status'      => 'optional',
                'description' => _('Anzahl geschriebener Zeilen je Semester ausgeben'),
            ],
        ];
    }

    public function execute($last_result, $parameters = [])
    {
        $snapshot_date = date('Y-m-d');

        foreach (static::getSemesters($parameters['semesters'] ?? 'current_next') as $semester) {
            $rows = $this->snapshotSemester($snapshot_date, $semester->id);

            if (!empty($parameters['verbose'])) {
                printf("%s: %d Werkzeug-Zeilen, %d Verteilungs-Zeilen\n", $semester->name, $rows[0], $rows[1]);
            }
        }
    }

    /**
     * Writes the snapshot of one semester. A repeated run on the same day
     * replaces the rows written before.
     *
     * @return int[] number of rows written to usage_stats_tools and usage_stats_depth
     */
    public function snapshotSemester(string $snapshot_date, string $semester_id): array
    {
        $db = DBManager::get();
        $db->beginTransaction();

        try {
            $keys = [':date' => $snapshot_date, ':semester_id' => $semester_id];
            $params = [':date' => $snapshot_date] + Aggregator::getParameters([$semester_id]);

            $db->execute(
                "DELETE FROM `usage_stats_tools` WHERE `snapshot_date` = :date AND `semester_id` = :semester_id",
                $keys
            );
            $db->execute(
                "DELETE FROM `usage_stats_depth` WHERE `snapshot_date` = :date AND `semester_id` = :semester_id",
                $keys
            );

            $tool_rows = $db->execute(
                "INSERT INTO `usage_stats_tools`
                    (`snapshot_date`, `semester_id`, `sem_type_id`, `faculty_id`, `visible`, `tool`,
                     `courses_total`, `courses_activated`, `courses_default_on`, `courses_default_on_activated`,
                     `courses_hidden`, `courses_renamed`, `mkdate`)
                 SELECT :date, a.`semester_id`, a.`sem_type_id`, a.`faculty_id`, a.`visible`, a.`tool`,
                        a.`courses_total`, a.`courses_activated`, a.`courses_default_on`,
                        a.`courses_default_on_activated`, a.`courses_hidden`, a.`courses_renamed`,
                        UNIX_TIMESTAMP()
                 FROM (" . Aggregator::toolsQuery() . ") AS a",
                $params
            );

            $depth_rows = $db->execute(
                "INSERT INTO `usage_stats_depth`
                    (`snapshot_date`, `semester_id`, `sem_type_id`, `faculty_id`, `visible`,
                     `tool_count`, `courses`, `mkdate`)
                 SELECT :date, a.`semester_id`, a.`sem_type_id`, a.`faculty_id`, a.`visible`,
                        a.`tool_count`, a.`courses`, UNIX_TIMESTAMP()
                 FROM (" . Aggregator::depthQuery() . ") AS a",
                $params
            );

            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }

        return [$tool_rows, $depth_rows];
    }

    /**
     * @return Semester[]
     */
    public static function getSemesters(string $mode): array
    {
        if ($mode === 'all') {
            return array_values(Semester::getAll());
        }

        $semesters = [Semester::findCurrent()];
        if ($mode === 'current_next') {
            $semesters[] = Semester::findNext();
        }

        return array_values(array_filter($semesters));
    }
}
