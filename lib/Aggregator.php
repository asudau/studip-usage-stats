<?php

namespace ElanEv\UsageStats;

use DBManager;

/**
 * Builds the aggregation queries over tools_activated. Used live by the dashboard
 * and by the snapshot cronjob, which stores their results.
 *
 * Both queries expect the parameters :semester_ids and :tool_ids and return the same
 * columns as the snapshot tables (without snapshot_date and mkdate).
 */
class Aggregator
{
    /**
     * Course tools that are technical or always present and therefore not
     * part of the statistics.
     */
    public const EXCLUDED_TOOLS = [
        'CoreOverview',
        'CoreAdmin',
        'CoreStudygroupAdmin',
        'CoreStudygroupParticipants',
        'CorePersonal',
        'CoreCalendar',
    ];

    /**
     * Tools that can be switched on and off in courses.
     *
     * @return array<int, string> plugin id => plugin class name
     */
    public static function getTools(): array
    {
        $query = "SELECT `pluginid`, `pluginclassname`
                  FROM `plugins`
                  WHERE `enabled` = 'yes'
                    AND (FIND_IN_SET('StudipModule', `plugintype`)
                         OR FIND_IN_SET('StandardPlugin', `plugintype`))
                    AND `pluginclassname` NOT IN (:excluded)";

        return DBManager::get()->fetchPairs($query, [':excluded' => self::EXCLUDED_TOOLS]);
    }

    /**
     * Parameters for the queries of the given semesters.
     *
     * @param string[] $semester_ids
     */
    public static function getParameters(array $semester_ids): array
    {
        return [
            ':semester_ids' => $semester_ids ?: [''],
            // -1 keeps the IN () list valid if no tool exists
            ':tool_ids'    => array_keys(self::getTools()) ?: [-1],
        ];
    }

    /**
     * Counts per semester, course type, faculty, visibility and tool.
     * Columns: semester_id, sem_type_id, faculty_id, visible, tool, courses_total, courses_activated,
     * courses_default_on, courses_default_on_activated, courses_hidden, courses_renamed
     */
    public static function toolsQuery(): string
    {
        $courses = self::coursesQuery();
        $activated = self::classFlag('activated');

        return "SELECT lv.`semester_id`,
                       lv.`type_id` AS sem_type_id,
                       lv.`faculty_id`,
                       lv.`visible`,
                       p.`pluginclassname` AS tool,
                       COUNT(*) AS courses_total,
                       COUNT(ta.`range_id`) AS courses_activated,
                       SUM({$activated}) AS courses_default_on,
                       SUM({$activated} AND ta.`range_id` IS NOT NULL) AS courses_default_on_activated,
                       SUM(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(ta.`metadata`, '$.visibility')), '') = 'tutor')
                           AS courses_hidden,
                       SUM(JSON_EXTRACT(ta.`metadata`, '$.displayname') IS NOT NULL) AS courses_renamed
                FROM ({$courses}) AS lv
                CROSS JOIN `plugins` AS p
                LEFT JOIN `tools_activated` AS ta
                  ON ta.`range_id` = lv.`course_id`
                 AND ta.`plugin_id` = p.`pluginid`
                WHERE p.`pluginid` IN (:tool_ids)
                GROUP BY lv.`semester_id`, lv.`type_id`, lv.`faculty_id`, lv.`visible`,
                         p.`pluginid`, p.`pluginclassname`";
    }

    /**
     * Distribution of the number of activated tools per course, without the tools that
     * are sticky (always on) in the course's class.
     * Columns: semester_id, sem_type_id, faculty_id, visible, tool_count, courses
     */
    public static function depthQuery(): string
    {
        $courses = self::coursesQuery();
        $sticky = self::classFlag('sticky');

        return "SELECT `semester_id`, `type_id` AS sem_type_id, `faculty_id`, `visible`, `tool_count`,
                       COUNT(*) AS courses
                FROM (
                    SELECT lv.`semester_id`, lv.`course_id`, lv.`type_id`, lv.`faculty_id`, lv.`visible`,
                           COUNT(p.`pluginid`) AS tool_count
                    FROM ({$courses}) AS lv
                    LEFT JOIN `tools_activated` AS ta
                      ON ta.`range_id` = lv.`course_id`
                     AND ta.`plugin_id` IN (:tool_ids)
                    LEFT JOIN `plugins` AS p
                      ON p.`pluginid` = ta.`plugin_id`
                     AND NOT {$sticky}
                    GROUP BY lv.`semester_id`, lv.`course_id`, lv.`type_id`, lv.`faculty_id`, lv.`visible`
                ) AS per_course
                GROUP BY `semester_id`, `type_id`, `faculty_id`, `visible`, `tool_count`";
    }

    /**
     * All courses of the semesters :semester_ids, one row per semester and course, of all classes.
     */
    private static function coursesQuery(): string
    {
        return "SELECT sc.`semester_id`,
                       s.`Seminar_id` AS course_id,
                       s.`status` AS type_id,
                       s.`visible`,
                       COALESCE(inst.`fakultaets_id`, '') AS faculty_id,
                       cl.`modules` AS class_modules
                FROM `semester_courses` AS sc
                JOIN `seminare` AS s     ON s.`Seminar_id` = sc.`course_id`
                JOIN `sem_types` AS st   ON st.`id` = s.`status`
                JOIN `sem_classes` AS cl ON cl.`id` = st.`class`
                LEFT JOIN `Institute` AS inst ON inst.`Institut_id` = s.`Institut_id`
                WHERE sc.`semester_id` IN (:semester_ids)";
    }

    /**
     * SQL condition: the class of the course (lv.class_modules) sets the flag for tool p.
     * Plugin class names are the JSON object keys of sem_classes.modules; namespaced class
     * names cannot be used in a JSON path, the IF() guard treats them as "not set".
     */
    private static function classFlag(string $flag): string
    {
        return "COALESCE(IF(p.`pluginclassname` REGEXP '^[A-Za-z0-9_]+$',
                    JSON_UNQUOTE(JSON_EXTRACT(lv.`class_modules`,
                        CONCAT('$.', p.`pluginclassname`, '.{$flag}'))),
                    NULL), '0') = '1'";
    }
}
