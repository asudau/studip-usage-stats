<?php

namespace ElanEv\UsageStats;

use DBManager;

/**
 * Display names of course tools, as lecturers know them from the "Werkzeuge" page.
 */
class ToolNames
{
    private static ?array $plugin_names = null;

    public static function get(string $classname): string
    {
        $core = [
            'CoreParticipants'     => _('Teilnehmende'),
            'CoreDocuments'        => _('Dateien'),
            'CoreSchedule'         => _('Ablaufplan'),
            'CoreScm'              => _('Informationen'),
            'CoreWiki'             => _('Wiki'),
            'CoreForum'            => _('Forum'),
            'CoursewareModule'     => _('Courseware'),
            'VipsModule'           => _('Aufgaben'),
            'LtiToolModule'        => _('LTI-Tools'),
            'IliasInterfaceModule' => _('ILIAS'),
            'GradebookModule'      => _('Gradebook'),
            'FeedbackModule'       => _('Feedback'),
            'ConsultationModule'   => _('Terminvergabe'),
            'Blubber'              => _('Blubber'),
        ];

        if (isset($core[$classname])) {
            return $core[$classname];
        }

        if (self::$plugin_names === null) {
            self::$plugin_names = DBManager::get()->fetchPairs(
                'SELECT `pluginclassname`, `pluginname` FROM `plugins`'
            );
        }

        return self::$plugin_names[$classname] ?? $classname;
    }
}
