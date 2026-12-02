<?php
/**
 * UsageStats.php - dashboard about which tools lecturers activate in their courses.
 *
 * Adds the page Admin → Admin-Plugins → Nutzungsstatistik for root.
 *
 * This program is free software; you can redistribute it and/or
 * modify it under the terms of the GNU General Public License as
 * published by the Free Software Foundation; either version 2 of
 * the License, or (at your option) any later version.
 *
 * @license http://www.gnu.org/licenses/gpl-2.0.html GPL version 2
 * @category Stud.IP
 */

/**
 * Administration plugins are only loaded for users with at least admin permission
 * (PluginEngine::loadPlugins) and hook into the area Admin → Admin-Plugins.
 */
class UsageStats extends StudIPPlugin implements AdministrationPlugin
{
    public function __construct()
    {
        parent::__construct();

        // Use the path below PLUGINS_PATH, not __DIR__: a symlinked plugin resolves __DIR__ to the
        // link target, which StudipAutoloader may mangle if it shares a prefix with the Stud.IP path.
        StudipAutoloader::addAutoloadPath(
            Config::get()->PLUGINS_PATH . '/' . $this->plugin_info['path'] . '/lib',
            'ElanEv\\UsageStats'
        );

        if (!$GLOBALS['perm']->have_perm('root') || !Navigation::hasItem('/admin/plugins')) {
            return;
        }

        Navigation::addItem(
            '/admin/plugins/usage_stats',
            new Navigation(_('Werkzeug-Aktivierung'), PluginEngine::getURL($this, [], 'dashboard'))
        );
        Navigation::addItem(
            '/admin/plugins/usage_depth',
            new Navigation(_('Nutzungstiefe'), PluginEngine::getURL($this, [], 'dashboard/depth'))
        );
    }

    /**
     * Path of the snapshot cronjob file relative to the Stud.IP base path, as needed by
     * CronjobScheduler::registerTask().
     */
    public static function getCronjobFilename(string $plugin_path): string
    {
        return studip_relative_path(
            Config::get()->PLUGINS_PATH . '/' . $plugin_path . '/cronjobs/usage_stats_snapshot.php'
        );
    }
}
