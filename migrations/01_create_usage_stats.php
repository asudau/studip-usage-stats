<?php

/**
 * Creates the snapshot tables, the config entry for the default course types
 * and registers the weekly snapshot cronjob.
 */
class CreateUsageStats extends Migration
{
    public function description()
    {
        return 'creates tables usage_stats_tools and usage_stats_depth, config USAGE_STATS_DEFAULT_TYPES '
             . 'and the weekly snapshot cronjob';
    }

    public function up()
    {
        $db = DBManager::get();

        // One row per snapshot day, semester, course type, faculty, visibility and tool.
        // Contains only counts, no course or person ids.
        $db->exec("CREATE TABLE IF NOT EXISTS `usage_stats_tools` (
            `snapshot_date` DATE NOT NULL,
            `semester_id` CHAR(32) CHARACTER SET latin1 COLLATE latin1_bin NOT NULL,
            `sem_type_id` INT(11) NOT NULL,
            `faculty_id` CHAR(32) CHARACTER SET latin1 COLLATE latin1_bin NOT NULL DEFAULT '',
            `visible` TINYINT(1) UNSIGNED NOT NULL,
            `tool` VARCHAR(255) NOT NULL,
            `courses_total` INT(10) UNSIGNED NOT NULL,
            `courses_activated` INT(10) UNSIGNED NOT NULL,
            `courses_default_on` INT(10) UNSIGNED NOT NULL,
            `courses_default_on_activated` INT(10) UNSIGNED NOT NULL,
            `courses_hidden` INT(10) UNSIGNED NOT NULL,
            `courses_renamed` INT(10) UNSIGNED NOT NULL,
            `mkdate` INT(10) UNSIGNED NOT NULL,
            PRIMARY KEY (`snapshot_date`, `semester_id`, `sem_type_id`, `faculty_id`, `visible`, `tool`),
            KEY `semester_snapshot` (`semester_id`, `snapshot_date`)
        ) ENGINE=InnoDB ROW_FORMAT=DYNAMIC");

        // Distribution of the number of activated (non-sticky) tools per course.
        $db->exec("CREATE TABLE IF NOT EXISTS `usage_stats_depth` (
            `snapshot_date` DATE NOT NULL,
            `semester_id` CHAR(32) CHARACTER SET latin1 COLLATE latin1_bin NOT NULL,
            `sem_type_id` INT(11) NOT NULL,
            `faculty_id` CHAR(32) CHARACTER SET latin1 COLLATE latin1_bin NOT NULL DEFAULT '',
            `visible` TINYINT(1) UNSIGNED NOT NULL,
            `tool_count` SMALLINT(5) UNSIGNED NOT NULL,
            `courses` INT(10) UNSIGNED NOT NULL,
            `mkdate` INT(10) UNSIGNED NOT NULL,
            PRIMARY KEY (`snapshot_date`, `semester_id`, `sem_type_id`, `faculty_id`, `visible`, `tool_count`)
        ) ENGINE=InnoDB ROW_FORMAT=DYNAMIC");

        Config::get()->create('USAGE_STATS_DEFAULT_TYPES', [
            'value'       => '[]',
            'type'        => 'array',
            'range'       => 'global',
            'section'     => 'UsageStats',
            'description' => 'Veranstaltungstypen (sem_types.id), die das Nutzungsstatistik-Dashboard '
                           . 'standardmäßig auswählt. Leer = alle Typen außer Studiengruppen.',
        ]);

        $task_id = CronjobScheduler::getInstance()->registerTask($this->getCronjobFilename());
        // Weekly on Monday, 03:30
        CronjobTask::find($task_id)->schedulePeriodic(30, 3, null, null, 1)->activate();
    }

    public function down()
    {
        $task = CronjobTask::findOneByClass('UsageStatsSnapshotJob');
        if ($task) {
            CronjobScheduler::getInstance()->unregisterTask($task->id);
        }

        Config::get()->delete('USAGE_STATS_DEFAULT_TYPES');

        $db = DBManager::get();
        $db->exec("DROP TABLE IF EXISTS `usage_stats_tools`");
        $db->exec("DROP TABLE IF EXISTS `usage_stats_depth`");
    }

    /**
     * The cronjob file relative to the Stud.IP base path. Resolved via the plugin's
     * registered path, because __DIR__ points to the symlink target in development setups.
     */
    private function getCronjobFilename(): string
    {
        $info = PluginManager::getInstance()->getPluginInfo('UsageStats');
        $path = $info['path'] ?? 'elan-ev/UsageStats';

        return studip_relative_path(
            Config::get()->PLUGINS_PATH . '/' . $path . '/cronjobs/usage_stats_snapshot.php'
        );
    }
}
